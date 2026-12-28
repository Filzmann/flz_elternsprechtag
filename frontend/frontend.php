<?php

// Exception-Texte sind interne Logdaten; HTML-Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

defined( 'ABSPATH' ) || exit;
// Alle POST-Pfade laufen durch die zentrale Nonce-Prüfung in flzest_handle_booking_post(); der Sniff erkennt sie nicht.
// phpcs:disable WordPress.Security.NonceVerification.Missing
use JetBrains\PhpStorm\NoReturn;

/**
 * @throws ReflectionException
 */
/**
 * Verarbeitet die Absage per GET-Link und rendert die Bestätigung.
 */
function flzest_handle_cancel_request(): ?string {
	if ( ! isset( $_GET['flzest_cancel'], $_GET['appointment_id'], $_GET['token'] ) ) {
		return null;
	}
	$cancel_result = flzest_cancel_appointment(
		absint( wp_unslash( $_GET['appointment_id'] ) ),
		sanitize_text_field( wp_unslash( $_GET['token'] ) )
	);
	if ( $cancel_result['cancelled'] && $cancel_result['promoted'] instanceof FlzestAppointment ) {
		try {
			flzest_send_mails( $cancel_result['promoted'] );
		} catch ( Throwable $mail_error ) {
			flzest_log_error( $mail_error, 'Versenden der Mails nach Wartelisten-Beförderung' );
		}
	}

	return flzest_render_cancellation_confirmation( $cancel_result['cancelled'] );
}

/**
 * Verarbeitet die Aktivierung per GET-Link und rendert die Bestätigung.
 */
function flzest_handle_activation_request(): ?string {
	if ( ! isset( $_GET['appointment_id'] ) && ! isset( $_GET['token'] ) ) {
		return null;
	}
	$activation_success = false;
	if ( isset( $_GET['appointment_id'], $_GET['token'] ) ) {
		$appointment = FlzestAppointment::get_by_id( absint( wp_unslash( $_GET['appointment_id'] ) ) );
		$token = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		if ( $appointment instanceof FlzestAppointment ) {
			$activation_success = $appointment->activate_if_valid( $token );
		}
	}

	return flzest_render_activation_confirmation( $activation_success );
}

/**
 * Verarbeitet die Buchung per POST; null bedeutet „ reguläres Formular rendern“.
 *
 * @param array<string,mixed> $atts Shortcode-Attribute.
 */
function flzest_handle_booking_post( array $atts ): ?string {
	$request_method = isset( $_SERVER['REQUEST_METHOD'] )
		? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) )
		: '';
	if ( 'post' !== $request_method ) {
		return null;
	}
	if (
		! isset( $_POST['flzest_nonce'] )
		|| ! wp_verify_nonce(
			sanitize_text_field( wp_unslash( $_POST['flzest_nonce'] ) ),
			'flzest_book_appointment'
		)
	) {
		throw new RuntimeException( 'Die Nonce-Prüfung der Elternsprechtagsbuchung ist fehlgeschlagen.' );
	}

	$flzest_selected = flzest_read_booking_post();
	// Für den Wartelisten-Fallback im Catch-Block der aufrufenden Funktion.
	$GLOBALS['flzest_selected'] = $flzest_selected;

	if ( empty( $flzest_selected->errors() ) ) {
		$flzest_selected->confirmationToken = wp_generate_password( 48, false, false );
		$flzest_selected->issue_cancel_token();
		$flzest_selected->confirmationExpiration = time() + flzest_unconfirmed_booking_release_hours() * HOUR_IN_SECONDS;
		$flzest_selected->confirmationWarningSentAt = 0;
		flzest_persist_booking( $flzest_selected );

		try {
			flzest_send_mails( $flzest_selected );
			flzest_redirect_to_thank_you_page( $atts );
		} catch ( Throwable $mail_error ) {
			flzest_log_error( $mail_error, 'Versenden der Buchungs-E-Mails nach gespeicherter Terminbuchung' );
			return '<p class="flz-est-error">Der Termin wurde gespeichert, aber mindestens eine E-Mail konnte nicht versendet werden. Bitte kontaktieren Sie die Schule.</p>';
		}
	}

	return null;
}

/**
 * Liest und validiert die POST-Daten der Terminbuchung.
 */
function flzest_read_booking_post(): FlzestAppointment {
	$selected_id = isset( $_POST['selected'] ) ? absint( wp_unslash( $_POST['selected'] ) ) : 0;
	$flzest_selected = $selected_id > 0
		? FlzestAppointment::get_by_id( $selected_id )
		: new FlzestAppointment( array() );
	if ( ! $flzest_selected instanceof FlzestAppointment ) {
		throw new UnexpectedValueException( 'Der ausgewählte Elternsprechtagstermin wurde nicht gefunden.' );
	}

	if ( isset( $_POST['teacher'] ) ) {
		$teacher = FlzestTeacher::get_by_id( absint( wp_unslash( $_POST['teacher'] ) ) );
		if ( ! $teacher instanceof FlzestTeacher ) {
			throw new UnexpectedValueException( 'Die ausgewählte Lehrkraft wurde nicht gefunden.' );
		}
		$flzest_selected->teacher = $teacher;
	}

	if ( isset( $_POST['appointment'] ) ) {
		$flzest_selected = flzest_set_appointment( $flzest_selected, absint( wp_unslash( $_POST['appointment'] ) ) );
	}
	if ( isset( $_POST['parent'] ) ) {
		$parent_data = map_deep( wp_unslash( $_POST['parent'] ), 'sanitize_text_field' );
		if ( ! is_array( $parent_data ) ) {
			throw new UnexpectedValueException( 'Die Elternangaben besitzen kein gültiges Array-Format.' );
		}
		$flzest_selected = flzest_set_parent( $flzest_selected, $parent_data );
	}

	return $flzest_selected;
}

/**
 * Rendert die Fehlerseite einer Buchung inkl. Wartelisten-Fallback.
 */
function flzest_render_booking_failure( Throwable $error ): string {
	$flzest_selected = $GLOBALS['flzest_selected'] ?? null;
	if ( flzest_has_appointment_unavailable_cause( $error ) ) {
		if (
			flzest_waitlist_enabled()
			&& $flzest_selected instanceof FlzestAppointment
			&& $flzest_selected->teacher instanceof FlzestTeacher
			&& $flzest_selected->parent instanceof FlzestParent
			&& empty( $flzest_selected->parent->errors() )
		) {
			try {
				if ( flzest_join_waitlist( (int) $flzest_selected->teacher->id, $flzest_selected->parent ) ) {
					flzest_send_waitlist_mail( $flzest_selected->teacher, $flzest_selected->parent );

					return '<p class="flz-est-notice">' . esc_html__( 'Dieser Termin ist bereits belegt. Sie wurden auf die Warteliste gesetzt und erhalten automatisch eine Buchungsmail, sobald ein Termin frei wird.', 'flz-elternsprechtag' ) . '</p>';
				}

				return '<p class="flz-est-notice">' . esc_html__( 'Sie stehen bereits auf der Warteliste für diese Lehrkraft.', 'flz-elternsprechtag' ) . '</p>';
			} catch ( Throwable $waitlist_error ) {
				flzest_log_error( $waitlist_error, 'Anlegen eines Wartelisteneintrags' );
			}
		}

		return '<p class="flz-est-error">Dieser Termin wurde zwischenzeitlich gebucht. Bitte wählen Sie einen anderen Termin.</p>';
	}
	flzest_log_error( $error, 'Verarbeiten der öffentlichen Elternsprechtagsseite' );

	return '<p class="flz-est-error">Die Anfrage konnte wegen eines technischen Fehlers nicht verarbeitet werden. Bitte später erneut versuchen.</p>';
}

/**
 * Speichert Elternangaben und reserviert den Termin in derselben Transaktion.
 */
function flzest_persist_booking( FlzestAppointment $selected ): void {
	flzlib_db_objects\FlzlibDbTransaction::run(
		static function () use ( $selected ): void {
			$selected->parent->save();
			$selected->claim_for_parent_if_available();
		},
		'Speichern einer Elternsprechtagsbuchung mit Elternangaben'
	);
}

/**
 * Erkennt den fachlichen Konflikt auch durch die Transaktions-Exceptionkette.
 */
function flzest_has_appointment_unavailable_cause( Throwable $error ): bool {
	$current = $error;
	do {
		if ( $current instanceof FlzestAppointmentUnavailableException ) {
			return true;
		}
		$current = $current->getPrevious();
	} while ( $current instanceof Throwable );

	return false;
}

function flzest_render_activation_confirmation( bool $activation_success ): string {
	$target = FlzestSetting::get_value_by_name( 'ActivationRedirectTarget' );
	$target = in_array( $target, array( 'form', 'home' ), true ) ? $target : 'form';
	$form_url = get_permalink();
	$form_url = is_string( $form_url ) && '' !== $form_url ? $form_url : home_url( '/' );
	$redirect_url = 'home' === $target ? home_url( '/' ) : $form_url;
	$activation_message = trim( FlzestSetting::get_value_by_name( 'ActivationConfirmationMessage' ) );
	if ( '' === $activation_message ) {
		$activation_message = flzest_activation_confirmation_message_default();
	}

	return flzest_get_frontend_template(
		'frontend-confirmation',
		array(
			'flzest_activation_success' => $activation_success,
			'flzest_activation_message' => $activation_message,
			'flzest_redirect_url' => $redirect_url,
			'flzest_redirect_label' => 'home' === $target
				? __( 'Zur Startseite', 'flz-elternsprechtag' )
				: __( 'Zum Elternsprechtag', 'flz-elternsprechtag' ),
		)
	);
}

/**
 * Sends an HTML message with a separate plaintext alternative.
 *
 * Fluent SMTP forwards multipart messages to API providers as distinct HTML
 * and text fields. Supplying a pre-serialized MIME body makes that text field
 * unavailable to providers such as Brevo.
 *
 * @param array<int,string> $headers
 */
function flzest_send_html_mail_with_plaintext_fallback( string $to, string $subject, string $html, array $headers ): bool {
	$set_plaintext_fallback = static function ( $phpmailer ) use ( $html ): void {
		$phpmailer->isHTML( true );
		$phpmailer->AltBody     = flzest_mail_plaintext_fallback( $html );
		$phpmailer->ContentType = 'multipart/alternative';
	};

	add_action( 'phpmailer_init', $set_plaintext_fallback, PHP_INT_MAX );
	try {
		return wp_mail( $to, $subject, $html, $headers );
	} finally {
		remove_action( 'phpmailer_init', $set_plaintext_fallback, PHP_INT_MAX );
	}
}

function flzest_send_mails( FlzestAppointment $selected ): void {
	if (!$selected->teacher instanceof FlzestTeacher || !$selected->parent instanceof FlzestParent) {
		throw new UnexpectedValueException('Für den E-Mail-Versand fehlen Lehrkraft oder Elterndatensatz.');
	}
	$teacher_email = sanitize_email( (string) $selected->teacher->email );
	$parent_email = sanitize_email( (string) $selected->parent->email );
	if ( ! is_email( $teacher_email ) || ! is_email( $parent_email ) ) {
		throw new UnexpectedValueException('Eine Empfängeradresse der Elternsprechtags-E-Mails ist ungültig.');
	}

	if ( intval( FlzestSetting::get_value_by_name( 'TestMode' ) ) ) {
		$teacher_email = 'private-test@example.test';
		$parent_email = 'private-test@example.test';
	}

	$from_email = sanitize_email( FlzestSetting::get_value_by_name( 'MailFrom' ) );
	if (!is_email($from_email)) {
		throw new UnexpectedValueException('Die konfigurierte Absenderadresse ist ungültig.');
	}
	$permalink = get_permalink();
	if (!is_string($permalink) || '' === $permalink) {
		throw new RuntimeException('Die URL der Elternsprechtagsseite konnte nicht bestimmt werden.');
	}
	$confirmation_url = esc_url_raw( add_query_arg( array( 'appointment_id' => (int) $selected->id, 'token' => (string) $selected->confirmationToken ), $permalink ) );
	$cancel_url       = esc_url_raw( add_query_arg( array( 'flzest_cancel' => '1', 'appointment_id' => (int) $selected->id, 'token' => (string) $selected->cancelToken ), $permalink ) );
	$site_name = sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	$context = array(
		'teacher_salutation' => esc_html( (string) $selected->teacher->get_gender_as_anrede() ),
		'teacher_name'       => esc_html( trim( (string) $selected->teacher->firstName . ' ' . (string) $selected->teacher->name ) ),
		'parent_salutation'  => esc_html( (string) $selected->parent->get_gender_as_anrede() ),
		'parent_name'        => esc_html( trim( (string) $selected->parent->firstName . ' ' . (string) $selected->parent->name ) ),
		'student_name'       => esc_html( (string) $selected->parent->studentName ),
		'student_class'      => esc_html( (string) $selected->parent->studentClass ),
		'appointment_date'   => esc_html( wp_date( 'd.m.y', $selected->start ) ),
		'start_time'         => esc_html( wp_date( 'H:i', $selected->start ) ),
		'end_time'           => esc_html( wp_date( 'H:i', $selected->end ) ),
		...flzest_confirmation_mail_placeholder_context( $confirmation_url ),
		'cancel_url'         => esc_url( $cancel_url ),
		'cancel_link'        => '<a href="' . esc_url( $cancel_url ) . '">' . esc_html__( 'Termin stornieren', 'flz-elternsprechtag' ) . '</a>',
		'site_name'          => esc_html( $site_name ),
	);
	$headers = array(
		'From: ' . $site_name . ' <' . $from_email . '>',
		'MIME-Version: 1.0',
		'Content-Type: text/html; charset=UTF-8',
	);
	$teacher_subject = flzest_render_mail_template( FlzestSetting::get_value_by_name( 'MailTeacherSubject' ), $context );
	$teacher_message = wpautop( flzest_render_mail_template( FlzestSetting::get_value_by_name( 'MailTeacherBody' ), $context ) );
	$parent_subject = flzest_render_mail_template( FlzestSetting::get_value_by_name( 'MailParentSubject' ), $context );
	$parent_message = wpautop( flzest_render_mail_template( FlzestSetting::get_value_by_name( 'MailParentBody' ), $context ) );
	if ( '' === trim( $teacher_subject ) || '' === trim( $teacher_message ) || '' === trim( $parent_subject ) || '' === trim( $parent_message ) ) {
		throw new UnexpectedValueException( 'Eine konfigurierte Mailvorlage ist leer.' );
	}

	$teacher_mail_sent = flzest_send_html_mail_with_plaintext_fallback( $teacher_email, $teacher_subject, $teacher_message, $headers );
	$parent_mail_sent  = flzest_send_html_mail_with_plaintext_fallback( $parent_email, $parent_subject, $parent_message, $headers );
	if ( ! $teacher_mail_sent || ! $parent_mail_sent ) {
		$failed = array();
		if ( ! $teacher_mail_sent ) {
			$failed[] = 'Lehrkraft';
		}
		if ( ! $parent_mail_sent ) {
			$failed[] = 'Elternteil';
		}
		throw flzest_operation_error(
			new RuntimeException( 'wp_mail() meldete einen Fehler für: ' . implode( ', ', $failed ) ),
			'Senden der Elternsprechtags-E-Mails für Termin-ID ' . (string) $selected->id
		);
	}
}

/** Sends a lifecycle message to the parent without exposing tokens in logs. */
function flzest_send_unconfirmed_booking_lifecycle_mail( FlzestAppointment $appointment, string $subject_setting, string $body_setting ): void {
	if ( ! $appointment->teacher instanceof FlzestTeacher || ! $appointment->parent instanceof FlzestParent ) {
		throw new UnexpectedValueException( 'Für die Benachrichtigung über eine unbestätigte Buchung fehlen Termin- oder Elterndaten.' );
	}
	$parent_email = sanitize_email( (string) $appointment->parent->email );
	if ( ! is_email( $parent_email ) ) {
		throw new UnexpectedValueException( 'Die Empfängeradresse der Buchungsbenachrichtigung ist ungültig.' );
	}
	if ( intval( FlzestSetting::get_value_by_name( 'TestMode' ) ) ) {
		$parent_email = 'private-test@example.test';
	}
	$from_email = sanitize_email( FlzestSetting::get_value_by_name( 'MailFrom' ) );
	if ( ! is_email( $from_email ) ) {
		throw new UnexpectedValueException( 'Die konfigurierte Absenderadresse ist ungültig.' );
	}
	$site_name = sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
	$context = array(
		'teacher_salutation' => esc_html( (string) $appointment->teacher->get_gender_as_anrede() ),
		'teacher_name'       => esc_html( trim( (string) $appointment->teacher->firstName . ' ' . (string) $appointment->teacher->name ) ),
		'parent_salutation'  => esc_html( (string) $appointment->parent->get_gender_as_anrede() ),
		'parent_name'        => esc_html( trim( (string) $appointment->parent->firstName . ' ' . (string) $appointment->parent->name ) ),
		'student_name'       => esc_html( (string) $appointment->parent->studentName ),
		'student_class'      => esc_html( (string) $appointment->parent->studentClass ),
		'appointment_date'   => esc_html( wp_date( 'd.m.y', $appointment->start ) ),
		'start_time'         => esc_html( wp_date( 'H:i', $appointment->start ) ),
		'end_time'           => esc_html( wp_date( 'H:i', $appointment->end ) ),
		...flzest_confirmation_mail_placeholder_context( '' ),
		'site_name'          => esc_html( $site_name ),
	);
	$subject = flzest_render_mail_template( FlzestSetting::get_value_by_name( $subject_setting ), $context );
	$message = wpautop( flzest_render_mail_template( FlzestSetting::get_value_by_name( $body_setting ), $context ) );
	if ( '' === trim( $subject ) || '' === trim( $message ) ) {
		throw new UnexpectedValueException( 'Eine Mailvorlage für die Buchungsfreigabe ist leer.' );
	}
	$sent = flzest_send_html_mail_with_plaintext_fallback(
		$parent_email,
		$subject,
		$message,
		array(
			'From: ' . $site_name . ' <' . $from_email . '>',
			'MIME-Version: 1.0',
			'Content-Type: text/html; charset=UTF-8',
		)
	);
	if ( ! $sent ) {
		throw flzest_operation_error( new RuntimeException( 'wp_mail() meldete einen Fehler.' ), 'Senden einer Buchungsfreigabe-Benachrichtigung' );
	}
}

/**
 * @throws ReflectionException
 */
function flzest_get_unbooked_appointments_by_teacher_id($teacher_id): array {
	return FlzestAppointment::get_all_by(
		[
			'teacher_id' => absint( $teacher_id ),
			'parent_id'  => null,
		]
	);
}
/**
 * @throws ReflectionException
 */
function flzest_set_appointment( $selected, int $selected_appointment_id ): FlzestAppointment {

	// if change of teacher or appointment after parent data is already given
	$parent=$selected->parent??null;
	$selected  = FlzestAppointment::get_by_id( $selected_appointment_id );
	if ( ! $selected instanceof FlzestAppointment ) {
		throw new UnexpectedValueException( 'Der ausgewählte Elternsprechtagstermin wurde nicht gefunden.' );
	}
	$selected->parent=$parent;
	return $selected;
}


function flzest_set_parent( $selected, array $parent_data ): FlzestAppointment {
	$parent=$selected->parent??null;
	// Formulardaten beschreiben immer einen neuen Elterndatensatz. Ein aus einem
	// gebuchten Termin geladenes, bereits persistiertes Eltern-Objekt darf nicht
	// übernommen und später überschrieben werden.
	if ( ! $parent instanceof FlzestParent || (int) $parent->id > 0 ) {
		$parent = new FlzestParent();
	}
	$parent->assignPostData(
		$parent_data,
		[ 'name', 'firstName', 'gender', 'email', 'studentName', 'studentClass', 'gdprChecked' ]
	);
	$selected->parent=$parent;
	return $selected;
}

#[NoReturn] function flzest_redirect_to_thank_you_page( $atts ): void {
	$thank_you_page_id  = intval( $atts['danke'] );
	$thank_you_page_url = get_permalink( $thank_you_page_id );
	if ( ! is_string( $thank_you_page_url ) || ! wp_safe_redirect( $thank_you_page_url ) ) {
		throw new RuntimeException( 'Die Weiterleitung zur Danke-Seite ist fehlgeschlagen.' );
	}
	exit;
}
/**
 * Rendert ein Elternsprechtags-Frontend-Template als String.
 *
 * @param array<string,mixed> $vars Template-Variablen.
 */
function flzest_get_frontend_template( string $template, array $vars = array() ): string {
	$template = trim( str_replace( array( '..', '\\' ), '', $template ), '/' );
	$file     = plugin_dir_path( __FILE__ ) . '../templates/' . $template . '.php';
	if ( ! is_readable( $file ) ) {
		throw new RuntimeException( 'Das Elternsprechtags-Template "' . $template . '" wurde nicht gefunden.' );
	}

	ob_start();
	extract( $vars, EXTR_SKIP );
	include $file;

	return (string) ob_get_clean();
}

/**
 * @param array<int,FlzestTeacher> $teachers
 * @return array<string,string>
 */
function flzest_teacher_options( array $teachers ): array {
	$options = array();
	foreach ( $teachers as $teacher ) {
		if ( $teacher instanceof FlzestTeacher && ! empty( $teacher->id ) ) {
			$options[ (string) $teacher->id ] = $teacher->get_gender_as_anrede() . ' ' . $teacher->name;
		}
	}

	return $options;
}

function flzest_render_step1( FlzestAppointment $selected ): string {
	return flzest_get_frontend_template(
		'frontend-step1',
		array(
			'flzest_selected' => $selected,
			'flzest_teachers' => FlzestTeacher::get_all_by(),
		)
	);
}

function flzest_render_step2( FlzestAppointment $selected ): string {
	return flzest_get_frontend_template(
		'frontend-step2',
		array(
			'flzest_selected' => $selected,
			'flzest_appointments' => flzest_get_unbooked_appointments_by_teacher_id( $selected->teacher->id ),
		)
	);
}

function flzest_render_step3( FlzestAppointment $selected ): string {
	return flzest_get_frontend_template(
		'frontend-step3',
		array(
			'flzest_selected' => $selected,
			'flzest_errors' => $selected->errors() ?? array(),
		)
	);
}
// Hinzufügen des Formulars im Frontend
add_shortcode( 'flzest', 'flzest_probeunterricht_form' );

/**
 * Registriert den Gutenberg-Block für das Elternsprechtagsformular.
 */
function flzest_register_blocks(): void {
	if ( ! function_exists( 'flzlib_ui_register_shortcode_block' ) ) {
		return;
	}

	flzlib_ui_register_shortcode_block( array(
		'name'        => 'flz/elternsprechtag',
		'shortcode'   => 'flzest',
		'title'       => 'FLZ Elternsprechtag',
		'description' => 'Buchungsformular für den Elternsprechtag.',
		'icon'        => 'calendar-alt',
		'keywords'    => array( 'elternsprechtag', 'termin', 'flz' ),
		'attributes'  => array(
			'danke' => array(
				'type'    => 'string',
				'default' => '',
			),
		),
		'fields'      => array(
			'danke' => array(
				'label'       => 'Danke-Seite-ID',
				'description' => 'Optional: WordPress-Seiten-ID für die Weiterleitung nach erfolgreicher Buchung.',
			),
		),
	) );
}

add_action( 'init', 'flzest_register_blocks' );
add_action('wp_enqueue_scripts', 'flzest_maybe_enqueue_frontend_ui_assets');

function flzest_maybe_enqueue_frontend_ui_assets(): void
{
	global $post;

	$content = is_object($post) && isset($post->post_content) ? (string) $post->post_content : '';
	if (
		(has_shortcode($content, 'flzest') || has_block('flz/elternsprechtag', $content))
		&& function_exists('flzlib_ui_components_enqueue_assets')
	) {
		flzlib_ui_components_enqueue_assets();
	}
}

function flzest_probeunterricht_form( $atts ): false|string {
	try {
		$flzest_nextEST = FlzestSetting::get_value_by_name( 'NextParentsDay' );

		$cancel_html = flzest_handle_cancel_request();
		if ( null !== $cancel_html ) {
			return $cancel_html;
		}

		$activation_html = flzest_handle_activation_request();
		if ( null !== $activation_html ) {
			return $activation_html;
		}

		$booking_html = flzest_handle_booking_post( $atts );
		if ( null !== $booking_html ) {
			return $booking_html;
		}
	} catch ( Throwable $error ) {
		return flzest_render_booking_failure( $error );
	}

	$flzest_selected = $GLOBALS['flzest_selected'] ?? new FlzestAppointment( array() );
	ob_start();
	include plugin_dir_path( __FILE__ ) . '../templates/frontend-form.php';

	return (string) ob_get_clean();
}
