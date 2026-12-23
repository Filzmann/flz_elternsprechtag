<?php
/**
 * Warteliste und Self-Service-Stornierung für Elternsprechtagstermine.
 */

defined( 'ABSPATH' ) || exit;

// Exception-Texte sind interne Diagnosedaten; Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

function flzest_waitlist_enabled(): bool {
	return '1' === FlzestSetting::get_value_by_name( 'WaitlistEnabled' );
}

/**
 * Trägt einen Elterndatensatz auf die Warteliste einer Lehrkraft ein.
 *
 * @return bool true bei Neuanlage, false bei bereits vorhandenem Eintrag.
 */
function flzest_join_waitlist( int $teacher_id, FlzestParent $parent ): bool {
	return flzlib_db_objects\FlzlibDbTransaction::run(
		static function () use ( $teacher_id, $parent ): bool {
			// Defense in depth: Die Warteliste speichert ausschließlich einen neuen
			// Elterndatensatz; ein persistierter Datensatz (z. B. aus einem gebuchten
			// Termin) darf niemals per UPDATE überschrieben werden.
			if ( (int) $parent->id > 0 ) {
				$parent = $parent->new_record_copy();
			}
			$parent->save();

			return FlzestWaitlist::add( $teacher_id, (int) $parent->id );
		},
		'Anlegen eines Wartelisteneintrags'
	);
}

function flzest_send_waitlist_mail( FlzestTeacher $teacher, FlzestParent $parent ): void {
	$to = sanitize_email( (string) $parent->email );
	if ( ! is_email( $to ) ) {
		throw new UnexpectedValueException( 'Die Empfängeradresse der Wartelisten-Mail ist ungültig.' );
	}
	if ( intval( FlzestSetting::get_value_by_name( 'TestMode' ) ) ) {
		$to = 'private-test@example.test';
	}
	$from_email = sanitize_email( FlzestSetting::get_value_by_name( 'MailFrom' ) );
	if ( ! is_email( $from_email ) ) {
		throw new UnexpectedValueException( 'Die konfigurierte Absenderadresse ist ungültig.' );
	}
	$subject = __( 'Sie stehen auf der Warteliste', 'flz-elternsprechtag' );
	$body    = wpautop( esc_html( sprintf(
		/* translators: 1: teacher name, 2: site name */
		__( 'Hallo, Sie stehen auf der Warteliste für einen Termin bei %1$s. Sobald ein Termin frei wird, erhalten Sie automatisch eine Buchungsmail mit Bestätigungslink. Beste Grüße, %2$s', 'flz-elternsprechtag' ),
		trim( (string) $teacher->firstName . ' ' . (string) $teacher->name ),
		sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) )
	) ) );
	$headers = array(
		'From: ' . sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ) . ' <' . $from_email . '>',
		'MIME-Version: 1.0',
		'Content-Type: text/html; charset=UTF-8',
	);
	if ( ! flzest_send_html_mail_with_plaintext_fallback( $to, $subject, $body, $headers ) ) {
		throw flzest_operation_error(
			new RuntimeException( 'wp_mail() meldete einen Fehler für die Wartelisten-Mail' ),
			'Senden der Wartelisten-Mail'
		);
	}
}

/**
 * Befördert den ältesten Wartelisteneintrag einer Lehrkraft auf den frühesten freien Termin.
 *
 * Muss nach dem Freigeben eines Termins aufgerufen werden. Liefert eine Mail-Snapshot-Kopie
 * des beförderten Termins oder null.
 */
function flzest_promote_waitlist_for_teacher( int $teacher_id ): ?FlzestAppointment {
	return flzlib_db_objects\FlzlibDbTransaction::run(
		static function () use ( $teacher_id ): ?FlzestAppointment {
			$entry = FlzestWaitlist::first_for_teacher( $teacher_id );
			if ( ! $entry instanceof FlzestWaitlist ) {
				return null;
			}
			$parent = FlzestParent::get_by_id( (int) $entry->parent_id );
			if ( ! $parent instanceof FlzestParent ) {
				$entry->delete();

				return null;
			}
			$slots = FlzestAppointment::get_all_by( array( 'teacher_id' => $teacher_id ), 'start', 'ASC' );
			foreach ( $slots as $slot ) {
				if ( ! $slot instanceof FlzestAppointment || null !== $slot->parent ) {
					continue;
				}
				$slot->lock_for_update();
				$slot->parent                = $parent;
				$slot->isConfirmed           = false;
				$slot->confirmationToken     = wp_generate_password( 48, false, false );
				$slot->confirmationExpiration = time() + flzest_unconfirmed_booking_release_hours() * HOUR_IN_SECONDS;
				$slot->confirmationWarningSentAt = 0;
				$slot->issue_cancel_token();
				try {
					// Atomares Claim: schlägt fehl, wenn der Slot inzwischen belegt wurde.
					$slot->claim_for_parent_if_available();
				} catch ( FlzestAppointmentUnavailableException $unavailable ) {
					continue;
				}
				$entry->delete();

				return clone $slot;
			}

			return null;
		},
		'Befördern eines Wartelisteneintrags auf einen freien Termin'
	);
}

/**
 * Storniert einen Termin per signiertem Link und befördert anschließend die Warteliste.
 *
 * @return array{cancelled:bool,promoted:?FlzestAppointment}
 */
function flzest_cancel_appointment( int $appointment_id, string $token ): array {
	$promoted = null;
	$cancelled = flzlib_db_objects\FlzlibDbTransaction::run(
		static function () use ( $appointment_id, $token, &$promoted ): bool {
			$appointment = FlzestAppointment::get_by_id_for_update( $appointment_id );
			if ( ! $appointment instanceof FlzestAppointment || ! $appointment->can_cancel( $token ) ) {
				return false;
			}
			$teacher_id = null;
			if ( $appointment->getTeacher() instanceof FlzestTeacher ) {
				$teacher_id = (int) $appointment->getTeacher()->id;
			}
			$parent = $appointment->getParent();
			$appointment->cancel_booking();
			$appointment->save();
			if ( $parent instanceof FlzestParent && null === FlzestAppointment::get_by_fields( array( 'parent_id' => (int) $parent->id ) ) ) {
				$parent->delete();
			}
			if ( null !== $teacher_id && flzest_waitlist_enabled() ) {
				$promoted = flzest_promote_waitlist_for_teacher( $teacher_id );
			}

			return true;
		},
		'Stornieren einer Elternsprechtagsbuchung per signiertem Link'
	);

	return array( 'cancelled' => $cancelled, 'promoted' => $promoted );
}

function flzest_render_cancellation_confirmation( bool $cancelled ): string {
	$message = $cancelled
		? __( 'Ihr Termin wurde storniert. Falls eine Warteliste geführt wird, wurde der Termin automatisch an die nächste wartende Person vergeben.', 'flz-elternsprechtag' )
		: __( 'Der Stornierungslink ist ungültig oder wurde bereits verwendet.', 'flz-elternsprechtag' );
	$class   = $cancelled ? 'flz-est-notice' : 'flz-est-error';

	return '<p class="' . esc_attr( $class ) . '">' . esc_html( $message ) . '</p>';
}
