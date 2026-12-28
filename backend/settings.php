<?php

defined( 'ABSPATH' ) || exit;
require_once __DIR__ . '/../includes/demo-lifecycle.php';
require_once __DIR__ . '/../includes/mail-templates.php';

// Alle POST-Pfade laufen durch flzest_assert_admin_request(); der Sniff erkennt die zentrale Nonce-Prüfung nicht.
// phpcs:disable WordPress.Security.NonceVerification.Missing
// Domain exception messages are escaped in flzest_settings_page().
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

function flzest_settings_page(): void
{
	try {
		flzest_settings_page_content();
	} catch ( Throwable $error ) {
		$cause = $error;
		do {
			if ($cause instanceof FlzestDemoConflict) {
				echo '<div class="notice notice-error"><p>' . esc_html($cause->getMessage()) . '</p></div>';
				return;
			}
			$cause = $cause->getPrevious();
		} while ($cause instanceof Throwable);
		flzest_render_admin_error( $error, 'Anzeigen der Elternsprechtags-Einstellungen' );
	}
}

function flzest_settings_page_content(): void
{
	flzest_assert_admin_request();
	$flzest_settings_notice = '';
	if ((isset($_POST['flzest_install_demo']) || isset($_POST['flzest_remove_demo'])) &&
		(isset($_POST['settings']) || isset($_POST['flzest_privacy_settings']) || (isset($_POST['flzest_install_demo']) && isset($_POST['flzest_remove_demo'])))) {
		throw new FlzestDemoConflict(__('Bitte führen Sie jeweils nur eine Demo-Aktion aus.', 'flz-elternsprechtag'));
	}
	if (isset($_POST['flzest_remove_demo'])) {
		if (!isset($_POST['flzest_confirm_remove_demo']) || sanitize_text_field(wp_unslash($_POST['flzest_confirm_remove_demo'])) !== '1') {
			throw new FlzestDemoConflict(__('Bitte bestätigen Sie die Entfernung der Demo-Daten.', 'flz-elternsprechtag'));
		}
		$removed = flzest_remove_demo_content();
		$flzest_settings_notice = sprintf(
			// translators: %1$d: number of teachers, %2$d: number of parents, %3$d: number of appointments.
			__('Demo-Daten entfernt: %1$d Lehrkräfte, %2$d Elternteile, %3$d Termine.', 'flz-elternsprechtag'),
			$removed['teachers'], $removed['parents'], $removed['appointments']
		);
	}
	if ( isset( $_POST['settings'] ) )
	{
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Jeder Wert wird nach Zuordnung zur persistierten Einstellung einzeln validiert.
			$posted_settings = wp_unslash( $_POST['settings'] );
			if ( ! is_array( $posted_settings ) ) {
				throw new UnexpectedValueException( 'Die Einstellungen besitzen kein gültiges Array-Format.' );
			}
			flzest_validate_unconfirmed_booking_release_settings( $posted_settings );
			flzlib_db_objects\FlzlibDbTransaction::run(
			static function () use ( $posted_settings ): void {
					foreach ( $posted_settings as $id => $value ) {
						$flzest_setting = FlzestSetting::get_by_id( absint( $id ) );
						if ( ! $flzest_setting instanceof FlzestSetting ) {
							throw new UnexpectedValueException( 'Eine zu speichernde Einstellung wurde nicht gefunden.' );
						}
						$flzest_setting->value = flzest_validate_setting_value($flzest_setting->name, is_scalar( $value ) ? (string) $value : '');
						$flzest_setting->save();
					}
				},
				'Speichern der Elternsprechtags-Einstellungen'
			);
			flzest_unconfirmed_booking_release_enabled()
				? flzest_schedule_unconfirmed_booking_release()
				: flzest_unschedule_unconfirmed_booking_release();
			$flzest_settings_notice = 'Einstellungen gespeichert.';
	}
	if (isset($_POST['flzest_privacy_settings'])) {
		$flzest_retention_enabled = isset($_POST['flzest_retention_enabled']) ? 1 : 0;
		$flzest_retention_months = isset($_POST['flzest_retention_months'])
			? max(1, min(120, absint(wp_unslash($_POST['flzest_retention_months']))))
			: 24;
		$flzest_retention_enabled ? flzest_schedule_privacy_cleanup() : flzest_unschedule_privacy_cleanup();
		update_option('flzest_retention_enabled', $flzest_retention_enabled, false);
		update_option('flzest_retention_months', $flzest_retention_months, false);
		$flzest_settings_notice = 'Datenschutz- und Aufbewahrungseinstellungen gespeichert.';
	}
	if ( isset( $_POST['flzest_install_demo'] ) ) {
		$created = flzest_install_demo_content();
		$flzest_settings_notice = sprintf(
			'Demo-Daten angelegt/aktualisiert: %d Lehrkräfte, %d Beispielbuchungen.',
			$created['teachers'],
			$created['appointments']
		);
	}
	$flzest_settings = FlzestSetting::get_all_by();
	$flzest_retention_enabled = (bool) get_option('flzest_retention_enabled', 0);
	$flzest_retention_months = flzest_retention_months();
	$flzest_privacy_deleted = isset($_GET['privacy_deleted']) ? absint(wp_unslash($_GET['privacy_deleted'])) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only \$_GET (Filter/Status) bzw. signierter Token-Link; Schreibzugriffe erfordern POST + Nonce.
	include( plugin_dir_path( __FILE__ ) . '../templates/settings.php' );
}

function flzest_validate_setting_value(string $name, string $value): string
{
	$value = trim($value);
	if ('SlotLength' === $name) {
		return flzest_validate_minutes_range($value, 5, 120, 'Die Terminlänge muss zwischen 5 und 120 Minuten liegen.');
	}
	if (in_array($name, array('ParentsDayBegin', 'ParentsDayEnd'), true)) {
		return flzest_validate_hhmm($value);
	}
	if ('NextParentsDay' === $name) {
		return flzest_validate_next_parents_day($value);
	}
	if ('TestMode' === $name) {
		return flzest_validate_flag($value, 'Der Testmodus muss 0 oder 1 sein.');
	}
	if ('UnconfirmedBookingReleaseEnabled' === $name || 'WaitlistEnabled' === $name) {
		return flzest_validate_flag($value, 'Die Einstellung muss ein- oder ausgeschaltet sein.');
	}
	if ('UnconfirmedBookingReleaseHours' === $name) {
		return flzest_validate_minutes_range($value, 1, 720, 'Der Freigabezeitraum muss zwischen 1 und 720 Stunden liegen.');
	}
	if ('UnconfirmedBookingWarningHours' === $name) {
		return flzest_validate_minutes_range($value, 0, 719, 'Der Warnabstand muss zwischen 0 und 719 Stunden liegen.');
	}
	if ('MailFrom' === $name) {
		$email = sanitize_email($value);
		if (!is_email($email)) {
			throw new UnexpectedValueException('Die Absenderadresse ist ungültig.');
		}
		return $email;
	}
	if ('BookingConfirmationNotice' === $name) {
		return flzest_validate_nonempty_kses($value, 'Der Hinweis zur Bestätigungsmail darf nicht leer sein.');
	}
	if ('ActivationConfirmationMessage' === $name) {
		return flzest_validate_nonempty_kses($value, 'Der Aktivierungshinweis darf nicht leer sein.');
	}
	if ('ActivationRedirectTarget' === $name) {
		if (!in_array($value, array('form', 'home'), true)) {
			throw new UnexpectedValueException('Das Ziel nach der Aktivierung ist ungültig.');
		}
		return $value;
	}
	if (flzest_is_mail_template_setting($name)) {
		return flzest_validate_mail_template($name, $value);
	}

	return sanitize_text_field($value);
}

/**
 * Validiert eine Ganzzahl in Minuten/Stunden innerhalb eines Bereichs.
 */
function flzest_validate_minutes_range(string $value, int $min, int $max, string $message): string
{
	if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
		throw new UnexpectedValueException($message);
	}
	return (string) (int) $value;
}

/**
 * Validiert eine Uhrzeit im Format HH:MM.
 */
function flzest_validate_hhmm(string $value): string
{
	$date = DateTimeImmutable::createFromFormat('!H:i', $value);
	if (!$date || $date->format('H:i') !== $value) {
		throw new UnexpectedValueException('Beginn und Ende müssen im Format HH:MM angegeben werden.');
	}
	return $value;
}

/**
 * Validiert das Datum des nächsten Elternsprechtags (TT.MM.JJ oder TT.MM.JJJJ) und gibt TT.MM.JJ zurück.
 */
function flzest_validate_next_parents_day(string $value): string
{
	foreach (array('!Y-m-d', '!d.m.y', '!d.m.Y') as $format) {
		$date = DateTimeImmutable::createFromFormat($format, $value);
		if ($date && $date->format(substr($format, 1)) === $value) {
			return $date->format('d.m.y');
		}
	}
	throw new UnexpectedValueException('Der Elternsprechtag muss als TT.MM.JJ oder TT.MM.JJJJ angegeben werden.');
}

/**
 * Validiert einen 0/1-Schalter.
 */
function flzest_validate_flag(string $value, string $message): string
{
	if (!in_array($value, array('0', '1'), true)) {
		throw new UnexpectedValueException($message);
	}
	return $value;
}

/**
 * Validiert einen nicht leeren, per wp_kses_post bereinigten Text.
 */
function flzest_validate_nonempty_kses(string $value, string $message): string
{
	$value = wp_kses_post($value);
	if ('' === $value) {
		throw new UnexpectedValueException($message);
	}
	return $value;
}

/**
 * Validiert eine Mailvorlage (Betreff oder Text) inkl. Platzhalter-Prüfung.
 */
function flzest_validate_mail_template(string $name, string $value): string
{
	if (str_ends_with($name, 'Subject')) {
		$value = sanitize_text_field($value);
	} else {
		$value = wp_kses_post($value);
	}
	if ('' === $value) {
		throw new UnexpectedValueException('Mailbetreff und Mailtext dürfen nicht leer sein.');
	}
	if (flzest_mail_template_has_unknown_placeholder($value)) {
		throw new UnexpectedValueException('Die Mailvorlage enthält einen unbekannten Platzhalter.');
	}
	return $value;
}

/**
 * @param array<array-key,mixed> $posted_settings
 */
function flzest_validate_unconfirmed_booking_release_settings( array $posted_settings ): void
{
	$release_hours = flzest_unconfirmed_booking_release_hours();
	$warning_hours = flzest_unconfirmed_booking_warning_hours();
	foreach ( $posted_settings as $id => $value ) {
		$setting = FlzestSetting::get_by_id( absint( $id ) );
		if ( ! $setting instanceof FlzestSetting || ! is_scalar( $value ) ) {
			continue;
		}
		if ( 'UnconfirmedBookingReleaseHours' === $setting->name ) {
			$release_hours = (int) flzest_validate_setting_value( $setting->name, (string) $value );
		}
		if ( 'UnconfirmedBookingWarningHours' === $setting->name ) {
			$warning_hours = (int) flzest_validate_setting_value( $setting->name, (string) $value );
		}
	}
	if ( $warning_hours >= $release_hours ) {
		throw new UnexpectedValueException( 'Die Warnung muss vor dem Freigabezeitpunkt liegen.' );
	}
}

/**
 * Converts the established stored date format into the ISO value required by
 * an HTML date input. Invalid legacy values are left empty so they cannot be
 * submitted as a different date without an explicit correction.
 */
function flzest_date_input_value(string $value): string
{
	foreach (array('!d.m.y', '!d.m.Y') as $format) {
		$date = DateTimeImmutable::createFromFormat($format, $value);
		if ($date && $date->format(substr($format, 1)) === $value) {
			return $date->format('Y-m-d');
		}
	}

	return '';
}

/**
 * Returns the UI Components field contract for a persisted plugin setting.
 *
 * @return array<string,mixed>
 */
function flzest_setting_input_args(string $name, string $value): array
{
	switch ($name) {
		case 'NextParentsDay':
			return array(
				'type'        => 'date',
				'value'       => flzest_date_input_value($value),
				'description' => 'Datum auswählen.',
			);
		case 'SlotLength':
			return flzest_number_input_args($value, 5, 120);
		case 'ParentsDayBegin':
		case 'ParentsDayEnd':
			return array(
				'type'  => 'time',
				'value' => $value,
			);
		case 'TestMode':
		case 'UnconfirmedBookingReleaseEnabled':
		case 'WaitlistEnabled':
			return flzest_checkbox_input_args($value);
		case 'UnconfirmedBookingReleaseHours':
			return flzest_number_input_args($value, 1, 720);
		case 'UnconfirmedBookingWarningHours':
			return flzest_number_input_args($value, 0, 719);
		case 'MailFrom':
			return array(
				'type'         => 'email',
				'value'        => $value,
				'autocomplete' => 'email',
			);
		case 'MailTeacherSubject':
		case 'MailParentSubject':
			return array(
				'type'  => 'text',
				'value' => $value,
			);
		case 'MailTeacherBody':
		case 'MailParentBody':
			return flzest_textarea_input_args($value, 10, 'large-text code');
		case 'BookingConfirmationNotice':
		case 'ActivationConfirmationMessage':
			return flzest_textarea_input_args($value, 4, 'large-text');
		case 'ActivationRedirectTarget':
			return array(
				'type'    => 'select',
				'value'   => $value,
				'options' => array(
					'form' => 'Zum Elternsprechtag-Formular',
					'home' => 'Zur Startseite',
				),
			);
		default:
			return array(
				'type'  => 'text',
				'value' => $value,
			);
	}
}

/**
 * Checkbox-Feldvertrag für 0/1-Einstellungen.
 */
function flzest_checkbox_input_args(string $value): array
{
	return array(
		'type'           => 'checkbox',
		'checkbox_value' => '1',
		'checked'        => '1' === $value,
	);
}

/**
 * Nummern-Feldvertrag mit Min-/Max-Grenzen.
 */
function flzest_number_input_args(string $value, int $min, int $max): array
{
	return array(
		'type'  => 'number',
		'value' => $value,
		'min'   => $min,
		'max'   => $max,
	);
}

/**
 * Textarea-Feldvertrag.
 */
function flzest_textarea_input_args(string $value, int $rows, string $input_class): array
{
	return array(
		'type'        => 'textarea',
		'value'       => $value,
		'rows'        => $rows,
		'input_class' => $input_class,
	);
}

function flzest_setting_label( string $name ): string
{
	$labels = array(
		'MailTeacherSubject' => 'Betreff: Mail an Lehrkraft',
		'MailTeacherBody'    => 'Text: Mail an Lehrkraft',
		'MailParentSubject'  => 'Betreff: Mail an Elternteil',
		'MailParentBody'     => 'Text: Mail an Elternteil',
		'MailUnconfirmedBookingWarningSubject' => 'Betreff: Warnung vor Terminfreigabe',
		'MailUnconfirmedBookingWarningBody' => 'Text: Warnung vor Terminfreigabe',
		'MailUnconfirmedBookingReleasedSubject' => 'Betreff: Terminfreigabe',
		'MailUnconfirmedBookingReleasedBody' => 'Text: Terminfreigabe',
		'UnconfirmedBookingReleaseEnabled' => 'Automatische Freigabe unbestätigter Buchungen',
		'WaitlistEnabled' => 'Warteliste bei belegten Terminen anbieten',
		'UnconfirmedBookingReleaseHours' => 'Freigabe nach Stunden',
		'UnconfirmedBookingWarningHours' => 'Warnung vor Freigabe nach Stunden',
		'BookingConfirmationNotice' => 'Hinweis zur Bestätigungsmail auf der Buchungsseite',
		'ActivationConfirmationMessage' => 'Text nach erfolgreicher Aktivierung',
		'ActivationRedirectTarget' => 'Buttonziel nach erfolgreicher Aktivierung',
	);

	return $labels[ $name ] ?? $name;
}

/**
 * Legt kleine, klar erkennbare Demo-Daten für lokale Tests an.
 *
 * Interner Erzeuger; Transaktion, Wiederholbarkeit und Herkunftsnachweis
 * liegen ausschließlich in flzest_demo_lifecycle().
 *
 * @return array{teachers:int,appointments:int}
 */
function flzest_create_demo_records(): array
{
	$result = array(
		'teachers'     => 0,
		'appointments' => 0,
	);

	// Called only inside flzest_demo_lifecycle() and its transaction.
	flzest_save_setting_value( 'NextParentsDay', wp_date( 'd.m.y', time() + 30 * DAY_IN_SECONDS ) );
	flzest_save_setting_value( 'SlotLength', '20' );
	flzest_save_setting_value( 'ParentsDayBegin', '16:00' );
	flzest_save_setting_value( 'ParentsDayEnd', '18:00' );
	flzest_save_setting_value( 'TestMode', '1' );
	flzest_save_setting_value( 'MailFrom', 'demo.elternsprechtag@example.test' );

	$demo_teachers = array(
		array( 'gender' => 'f', 'name' => 'Demo-Beispiel', 'firstName' => 'Anna', 'email' => 'demo.elternsprechtag.anna@example.test' ),
		array( 'gender' => 'm', 'name' => 'Demo-Muster', 'firstName' => 'Bernd', 'email' => 'demo.elternsprechtag.bernd@example.test' ),
		array( 'gender' => 'f', 'name' => 'Demo-Test', 'firstName' => 'Clara', 'email' => 'demo.elternsprechtag.clara@example.test' ),
	);

	foreach ( $demo_teachers as $index => $teacher_data ) {
		$teacher = flzest_ensure_demo_teacher( $teacher_data );
		if ( $teacher_data['created'] ?? false ) {
			$result['teachers']++;
		}
		flzest_ensure_teacher_slots( $teacher );
		if ( $index < 2 && flzest_book_first_free_demo_slot( $teacher, $index ) ) {
			$result['appointments']++;
		}
	}

	return $result;
}

function flzest_save_setting_value( string $name, string $value ): void
{
	$setting = FlzestSetting::get_by_fields( array( 'name' => sanitize_text_field( $name ) ) );
	if ( ! $setting instanceof FlzestSetting ) {
		$setting = new FlzestSetting( array( 'name' => $name, 'value' => $value ) );
	} else {
		$setting->value = $value;
	}
	$setting->save();
}

/**
 * @param array{gender:string,name:string,firstName:string,email:string} $teacher_data
 */
function flzest_ensure_demo_teacher( array &$teacher_data ): FlzestTeacher
{
	$teacher = FlzestTeacher::get_by_email( $teacher_data['email'] );
	if ( $teacher instanceof FlzestTeacher ) {
		throw new FlzestDemoConflict(__('Eine Demo-Lehrkraftadresse ist bereits ohne Herkunftsnachweis vorhanden. Es wurden keine Demo-Daten angelegt. Verwenden Sie eine leere Demo-Installation.', 'flz-elternsprechtag'));
	}

	$teacher_data['created'] = true;
	$teacher = new FlzestTeacher( $teacher_data );
	$teacher->save();

	return $teacher;
}

function flzest_ensure_teacher_slots( FlzestTeacher $teacher ): void
{
	foreach ( flzest_get_appointments_slots() as $slot ) {
		if ( FlzestAppointment::get_by_fields( array( 'teacher_id' => (int) $teacher->id, 'start' => (int) $slot['start'] ) ) instanceof FlzestAppointment ) {
			continue;
		}

		( new FlzestAppointment(
			array(
				'start'   => (int) $slot['start'],
				'end'     => (int) $slot['end'],
				'teacher' => $teacher,
				'parent'  => null,
			)
		) )->save();
	}
}

function flzest_book_first_free_demo_slot( FlzestTeacher $teacher, int $index ): bool
{
	$slots = flzest_get_appointments_slots();
	if ( empty( $slots ) ) {
		return false;
	}

	$appointment = FlzestAppointment::get_by_fields( array( 'teacher_id' => (int) $teacher->id, 'start' => (int) $slots[0]['start'] ) );
	if ( ! $appointment instanceof FlzestAppointment || $appointment->parent instanceof FlzestParent ) {
		return false;
	}

	$parent = flzest_ensure_demo_parent( $index );
	$appointment->parent = $parent;
	$appointment->isConfirmed = true;
	$appointment->confirmationExpiration = 0;
	$appointment->confirmationToken = null;
	$appointment->save();

	return true;
}

function flzest_ensure_demo_parent( int $index ): FlzestParent
{
	$parents = array(
		array( 'gender' => 'f', 'name' => 'Demo-Elternteil', 'firstName' => 'Eva', 'email' => 'demo.elternsprechtag.eltern1@example.test', 'studentName' => 'Mia Demo', 'studentClass' => '7.1', 'gdprChecked' => 'yes' ),
		array( 'gender' => 'm', 'name' => 'Demo-Sorgeberechtigt', 'firstName' => 'Max', 'email' => 'demo.elternsprechtag.eltern2@example.test', 'studentName' => 'Noah Demo', 'studentClass' => '8.2', 'gdprChecked' => 'yes' ),
	);
	$data = $parents[ $index % count( $parents ) ];
	$parent = FlzestParent::get_by_email( $data['email'] );
	if ( $parent instanceof FlzestParent ) {
		throw new FlzestDemoConflict(__('Eine Demo-Elternadresse ist bereits ohne Herkunftsnachweis vorhanden. Es wurden keine Demo-Daten angelegt. Verwenden Sie eine leere Demo-Installation.', 'flz-elternsprechtag'));
	}

	$parent = new FlzestParent( $data );
	$parent->save();

	return $parent;
}
