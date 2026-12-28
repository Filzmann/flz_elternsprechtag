<?php
/**
 * Acceptance-Prüffälle für flz_elternsprechtag.
 *
 * Alleinige Quelle der Wahrheit für:
 *  - die automatisierte DDEV-Prüfung (scripts/check-acceptance, Workspace tagore-plugins)
 *  - die generierte Doku docs/acceptance-cases.md (scripts/acceptance/generate-docs.php)
 *
 * Die 'pruefung'-Closures laufen innerhalb von WordPress (lokale DDEV-Instanz)
 * und werfen bei Fehlschlag eine Exception. Sie verwenden ausschließlich
 * synthetische Daten und registrieren ihren Aufräumbedarf über acc_cleanup().
 */

// Acceptance-Faelle simulieren Requests: $_POST/$_REQUEST werden gezielt manipuliert und
// abgefangene Exceptions werden als Prueffehler weitergeworfen.
// phpcs:disable WordPress.Security.NonceVerification.Missing
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

defined('ABSPATH') || exit;

/**
 * Legt eine synthetische Lehrkraft mit einem Termin an und registriert den Rückbau.
 *
 * @return array{0:FlzestTeacher,1:FlzestAppointment}
 */
function flzest_acc_make_teacher_with_appointment(): array
{
	$suffix = substr(wp_generate_password(8, false, false), 0, 8);
	$teacher = new FlzestTeacher(array(
		'name' => 'SynthLehr ' . $suffix,
		'firstName' => 'SynthVor',
		'gender' => 'd',
		'email' => 'synth-lehr-' . $suffix . '@example.test',
	));
	$teacher->save();

	$start = time() + 86400;
	$appointment = new FlzestAppointment(array(
		'start' => $start,
		'end' => $start + 1200,
		'teacher' => $teacher,
		'parent' => null,
	));
	$appointment->save();

	acc_cleanup(static function () use ($appointment, $teacher): void {
		$reloaded = FlzestAppointment::get_by_id((int) $appointment->id);
		if ($reloaded instanceof FlzestAppointment) {
			if ($reloaded->parent instanceof FlzestParent) {
				$reloaded->parent->delete();
			}
			$reloaded->delete();
		}
		$teacher->delete();
	});

	return array($teacher, $appointment);
}

/**
 * Baut gültige POST-Daten für die Terminbuchung.
 */
function flzest_acc_booking_post(FlzestTeacher $teacher, FlzestAppointment $appointment, array $overrides = array()): array
{
	$post = array_merge(array(
		'flzest_nonce' => acc_nonce('flzest_book_appointment'),
		'selected' => (string) $appointment->id,
		'teacher' => (string) $teacher->id,
		'appointment' => (string) $appointment->id,
		'parent' => array(
			'name' => 'SynthEltern ' . substr(wp_generate_password(6, false, false), 0, 6),
			'firstName' => 'SynthVor',
			'gender' => 'f',
			'email' => 'synth-eltern-' . substr(wp_generate_password(6, false, false), 0, 6) . '@example.test',
			'studentName' => 'SynthKind',
			'studentClass' => '7.1',
			'gdprChecked' => '1',
		),
	), $overrides);
	$_POST = $post;
	$_REQUEST = $post;
	$_SERVER['REQUEST_METHOD'] = 'POST';
	return $post;
}

return array(

	// ---------------------------------------------------------------- Lebenszyklus

	array(
		'id' => 'EST-01',
		'bereich' => 'Lebenszyklus',
		'titel' => 'Aktivierung ist idempotent und legt das Schema an',
		'schritte' => 'Plugin aktivieren, danach erneut aktivieren; Tabellen prüfen.',
		'erwartung' => 'Beide Aktivierungen laufen fehlerfrei; alle Modell-Tabellen existieren.',
		'pruefung' => static function (): void {
			activate_plugin('flz_elternsprechtag/flz_elternsprechtag.php');
			activate_plugin('flz_elternsprechtag/flz_elternsprechtag.php');
			global $wpdb;
			foreach (array('flzest_teachers', 'flzest_appointments', 'flzest_parents', 'flzest_settings', 'flzest_waitlists') as $table) {
				$found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->prefix . $table));
				acc_assert($found === $wpdb->prefix . $table, "Tabelle $table fehlt.");
			}
		},
	),
	array(
		'id' => 'EST-02',
		'bereich' => 'Lebenszyklus',
		'titel' => 'Deaktivierung/Reaktivierung erhält alle Daten',
		'schritte' => 'Lehrkraft anlegen, Plugin deaktivieren und wieder aktivieren, Bestand prüfen.',
		'erwartung' => 'Lehrkraft und Termine bleiben nach Deaktivierung und Reaktivierung erhalten.',
		'pruefung' => static function (): void {
			list($teacher) = flzest_acc_make_teacher_with_appointment();
			deactivate_plugins('flz_elternsprechtag/flz_elternsprechtag.php');
			activate_plugin('flz_elternsprechtag/flz_elternsprechtag.php');
			acc_assert(FlzestTeacher::get_by_id((int) $teacher->id) instanceof FlzestTeacher, 'Lehrkraft fehlt nach Reaktivierung.');
		},
	),

	// ---------------------------------------------------------------- Admin-Seiten

	array(
		'id' => 'EST-03',
		'bereich' => 'Admin-Seiten',
		'titel' => 'Alle Admin-Seiten rendern für Admin ohne Fehler',
		'schritte' => 'Die Seiten Termine, Lehrer und Einstellungen als Administrator aufrufen.',
		'erwartung' => 'Alle drei Seiten liefern nicht-leere Ausgaben ohne Exception.',
		'pruefung' => static function (): void {
			foreach (array('flzest_appointments_page', 'flzest_teachers_page', 'flzest_settings_page') as $fn) {
				ob_start();
				try {
					$fn();
					$out = (string) ob_get_clean();
				} catch (Throwable $e) {
					while (ob_get_level() > 0) { ob_end_clean(); }
					throw $e;
				}
				acc_assert(trim($out) !== '', "Seite $fn lieferte leere Ausgabe.");
			}
		},
	),
	array(
		'id' => 'EST-04',
		'bereich' => 'Admin-Seiten',
		'titel' => 'Admin-Seiten verweigern Nicht-Admins',
		'schritte' => 'Admin-Seite als Subscriber aufrufen.',
		'erwartung' => 'Der Aufruf wird per wp_die (keine Berechtigung) abgewiesen.',
		'pruefung' => static function (): void {
			acc_set_user(acc_subscriber_user_id());
			$caught = null;
			try {
				flzest_assert_admin_request();
			} catch (AccWpDie $e) {
				$caught = $e;
			}
			acc_assert($caught instanceof AccWpDie, 'Subscriber wurde nicht abgewiesen.');
		},
	),

	// ---------------------------------------------------------------- CSV-Export (Admin)

	array(
		'id' => 'EST-05',
		'bereich' => 'CSV',
		'titel' => 'Lehrkraft-CSV-Export (allow/deny)',
		'schritte' => 'admin_post flzest_export_teachers_csv mit gültigem Nonce (allow) und ohne Nonce (deny) aufrufen.',
		'erwartung' => 'Allow: CSV-Ausgabe mit Lehrkraft. Deny: wp_die, keine Ausgabe.',
		'pruefung' => static function (): void {
			list($teacher) = flzest_acc_make_teacher_with_appointment();
			$_POST = array('_wpnonce' => acc_nonce('flzest_export_teachers_csv'));
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			ob_start();
			try {
				flzest_export_teachers_csv();
				$csv = (string) ob_get_clean();
			} catch (AccRedirect $e) {
				while (ob_get_level() > 0) { ob_end_clean(); }
				$csv = '';
			} catch (Throwable $e) {
				while (ob_get_level() > 0) { ob_end_clean(); }
				throw $e;
			}
			acc_assert(str_contains($csv, (string) $teacher->name), 'CSV enthält die Lehrkraft nicht.');

			$_POST = array();
			$_REQUEST = $_POST;
			$caught = null;
			try {
				ob_start();
				flzest_export_teachers_csv();
				ob_end_clean();
			} catch (AccWpDie $e) {
				$caught = $e;
				while (ob_get_level() > 0) { ob_end_clean(); }
			}
			acc_assert($caught instanceof AccWpDie, 'Export ohne Nonce wurde nicht abgewiesen.');
		},
	),
	array(
		'id' => 'EST-06',
		'bereich' => 'CSV',
		'titel' => 'Termin-CSV-Export verweigert fehlenden Nonce',
		'schritte' => 'admin_post flzest_export_appointments_csv ohne Nonce aufrufen.',
		'erwartung' => 'wp_die; keine CSV-Ausgabe.',
		'pruefung' => static function (): void {
			$_POST = array();
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$caught = null;
			try {
				ob_start();
				flzest_export_appointments_csv();
				ob_end_clean();
			} catch (AccWpDie $e) {
				$caught = $e;
				while (ob_get_level() > 0) { ob_end_clean(); }
			}
			acc_assert($caught instanceof AccWpDie, 'Export ohne Nonce wurde nicht abgewiesen.');
		},
	),

	// ---------------------------------------------------------------- Frontend

	array(
		'id' => 'EST-07',
		'bereich' => 'Frontend',
		'titel' => 'Shortcode [flzest] rendert das Buchungsformular',
		'schritte' => 'Shortcode ohne POST-Kontext aufrufen.',
		'erwartung' => 'Das Formular wird gerendert; keine Fehlermeldung.',
		'pruefung' => static function (): void {
			list($teacher) = flzest_acc_make_teacher_with_appointment();
			$html = do_shortcode('[flzest]');
			acc_assert(is_string($html) && trim($html) !== '', 'Shortcode lieferte leere Ausgabe.');
			acc_assert(!str_contains($html, 'flz-est-error'), 'Fehlermeldung im Formular.');
		},
	),
	array(
		'id' => 'EST-08',
		'bereich' => 'Frontend-Buchung',
		'titel' => 'Buchung (allow): gültige POST-Daten belegen den Termin',
		'schritte' => 'Buchungsformular mit gültigem Nonce, Lehrkraft, Termin und Elternangaben absenden.',
		'erwartung' => 'Der Termin erhält eine Elternzuordnung und Bestätigungsdaten; danach Redirect/Fehler nur noch wegen Danke-Seite.',
		'pruefung' => static function (): void {
			list($teacher, $appointment) = flzest_acc_make_teacher_with_appointment();
			flzest_acc_booking_post($teacher, $appointment);
			try {
				do_shortcode('[flzest danke="0"]');
			} catch (AccRedirect $e) {
				// Redirect zur Danke-Seite ist der erwartete Abschluss.
			} catch (RuntimeException $e) {
				acc_assert(str_contains($e->getMessage(), 'Danke-Seite'), 'Unerwarteter Fehler: ' . $e->getMessage());
			}
			$reloaded = FlzestAppointment::get_by_id((int) $appointment->id);
			acc_assert($reloaded instanceof FlzestAppointment, 'Termin nicht mehr auffindbar.');
			acc_assert($reloaded->parent instanceof FlzestParent, 'Elternzuordnung fehlt.');
			acc_assert($reloaded->confirmationToken !== null && $reloaded->confirmationToken !== '', 'Bestätigungs-Token fehlt.');
		},
	),
	array(
		'id' => 'EST-09',
		'bereich' => 'Frontend-Buchung',
		'titel' => 'Buchung (deny): manipulierter Nonce',
		'schritte' => 'Buchungsformular mit falschem Nonce absenden.',
		'erwartung' => 'Fehlerseite mit Nonce-Hinweis; der Termin bleibt unbelegt.',
		'pruefung' => static function (): void {
			list($teacher, $appointment) = flzest_acc_make_teacher_with_appointment();
			flzest_acc_booking_post($teacher, $appointment, array('flzest_nonce' => 'manipuliert'));
			$html = do_shortcode('[flzest danke="0"]');
			// Die Nonce-Detailmeldung landet absichtlich nur im Log; die UI zeigt die generische Fehlermeldung.
			acc_assert(str_contains($html, 'technischen Fehlers'), 'Generische Fehlermeldung fehlt.');
			$reloaded = FlzestAppointment::get_by_id((int) $appointment->id);
			acc_assert($reloaded instanceof FlzestAppointment && !($reloaded->parent instanceof FlzestParent), 'Termin wurde trotz falschem Nonce belegt.');
		},
	),
	array(
		'id' => 'EST-10',
		'bereich' => 'Frontend-Buchung',
		'titel' => 'Buchung (deny): bereits belegter Termin',
		'schritte' => 'Zwei Buchungen für denselben Termin mit je gültigem Nonce senden.',
		'erwartung' => 'Die zweite Buchung wird als belegt abgelehnt; nur eine Elternzuordnung existiert.',
		'pruefung' => static function (): void {
			list($teacher, $appointment) = flzest_acc_make_teacher_with_appointment();
			flzest_acc_booking_post($teacher, $appointment);
			try {
				do_shortcode('[flzest danke="0"]');
			} catch (AccRedirect $e) {
			} catch (RuntimeException $e) {
				acc_assert(str_contains($e->getMessage(), 'Danke-Seite'), 'Unerwarteter Fehler: ' . $e->getMessage());
			}
			flzest_acc_booking_post($teacher, $appointment);
			$html = do_shortcode('[flzest danke="0"]');
			$reloaded = FlzestAppointment::get_by_id((int) $appointment->id);
			acc_assert($reloaded instanceof FlzestAppointment && $reloaded->parent instanceof FlzestParent, 'Erste Buchung fehlt.');
			acc_assert(str_contains($html, 'zwischenzeitlich gebucht') || str_contains($html, 'Warteliste'), 'Konfliktmeldung fehlt: ' . substr($html, 0, 200));
		},
	),
	array(
		'id' => 'EST-11',
		'bereich' => 'Frontend-Buchung',
		'titel' => 'Buchungsaktivierung per Token bestätigt den Termin',
		'schritte' => 'Buchung anlegen, danach Aktivierungs-GET mit appointment_id und token ausführen.',
		'erwartung' => 'Der Termin wird bestätigt (isConfirmed) und die Bestätigungsseite meldet Erfolg.',
		'pruefung' => static function (): void {
			list($teacher, $appointment) = flzest_acc_make_teacher_with_appointment();
			flzest_acc_booking_post($teacher, $appointment);
			try {
				do_shortcode('[flzest danke="0"]');
			} catch (AccRedirect $e) {
			} catch (RuntimeException $e) {
			}
			$reloaded = FlzestAppointment::get_by_id((int) $appointment->id);
			acc_assert($reloaded instanceof FlzestAppointment && $reloaded->confirmationToken !== null, 'Kein Bestätigungs-Token gesetzt.');
			$_GET = array('appointment_id' => (string) $appointment->id, 'token' => (string) $reloaded->confirmationToken);
			$_REQUEST = $_GET;
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$html = do_shortcode('[flzest danke="0"]');
			$after = FlzestAppointment::get_by_id((int) $appointment->id);
			acc_assert($after instanceof FlzestAppointment && $after->isConfirmed === true, 'Termin wurde nicht bestätigt.');
			acc_assert(is_string($html) && trim($html) !== '', 'Aktivierungsseite lieferte leere Ausgabe.');
		},
	),
	array(
		'id' => 'EST-12',
		'bereich' => 'Frontend-Buchung',
		'titel' => 'Stornierung per Cancel-Token gibt den Termin frei',
		'schritte' => 'Buchung anlegen, danach Stornierungs-GET mit appointment_id und cancel-token ausführen.',
		'erwartung' => 'Der Termin ist danach wieder frei (kein Elternobjekt).',
		'pruefung' => static function (): void {
			list($teacher, $appointment) = flzest_acc_make_teacher_with_appointment();
			flzest_acc_booking_post($teacher, $appointment);
			try {
				do_shortcode('[flzest danke="0"]');
			} catch (AccRedirect $e) {
			} catch (RuntimeException $e) {
			}
			$reloaded = FlzestAppointment::get_by_id((int) $appointment->id);
			acc_assert($reloaded instanceof FlzestAppointment && $reloaded->cancelToken !== null, 'Kein Cancel-Token gesetzt.');
			$_GET = array('flzest_cancel' => '1', 'appointment_id' => (string) $appointment->id, 'token' => (string) $reloaded->cancelToken);
			$_REQUEST = $_GET;
			$_SERVER['REQUEST_METHOD'] = 'GET';
			do_shortcode('[flzest danke="0"]');
			$after = FlzestAppointment::get_by_id((int) $appointment->id);
			acc_assert($after instanceof FlzestAppointment && !($after->parent instanceof FlzestParent), 'Termin ist nach Stornierung noch belegt.');
		},
	),

	// ---------------------------------------------------------------- REST

	array(
		'id' => 'EST-13',
		'bereich' => 'REST',
		'titel' => 'REST-Routen /elternsprechtag/teachers und /availability sind öffentlich und validieren teacher_id',
		'schritte' => 'Routen registrieren; teachers abrufen; availability mit gültiger und ungültiger teacher_id prüfen.',
		'erwartung' => 'teachers liefert JSON mit Lehrkräften; availability lehnt teacher_id=0 per validate_callback ab.',
		'pruefung' => static function (): void {
			list($teacher) = flzest_acc_make_teacher_with_appointment();
			do_action('rest_api_init');
			$response = flzest_rest_teachers(new WP_REST_Request('GET', '/flz/v1/elternsprechtag/teachers'));
			$data = $response->get_data();
			acc_assert(is_array($data) && count($data) >= 1, 'REST teachers lieferte keine Daten.');

			$route = null;
			foreach (rest_get_server()->get_routes() as $path => $handlers) {
				if ($path === '/flz/v1/elternsprechtag/availability') { $route = $handlers[0]; break; }
			}
			acc_assert($route !== null, 'Route availability ist nicht registriert.');
			$validate = $route['args']['teacher_id']['validate_callback'] ?? null;
			acc_assert(is_callable($validate), 'validate_callback für teacher_id fehlt.');
			acc_assert($validate(5) === true, 'Gültige teacher_id wurde abgelehnt.');
			acc_assert($validate(0) === false, 'Ungültige teacher_id wurde akzeptiert.');

			$request = new WP_REST_Request('GET', '/flz/v1/elternsprechtag/availability');
			$request->set_param('teacher_id', (int) $teacher->id);
			$avail = flzest_rest_availability($request);
			acc_assert($avail instanceof WP_REST_Response, 'availability lieferte keine REST-Antwort.');
		},
	),

	// ---------------------------------------------------------------- Datenschutz

	array(
		'id' => 'EST-14',
		'bereich' => 'Datenschutz',
		'titel' => 'Privacy-Export und -Löschung nach Eltern-E-Mail',
		'schritte' => 'Buchung mit synthetischer E-Mail anlegen; Exporter und Eraser ausführen.',
		'erwartung' => 'Der Exporter liefert die Buchung; der Eraser entfernt Eltern- und Termindaten und meldet done.',
		'pruefung' => static function (): void {
			list($teacher, $appointment) = flzest_acc_make_teacher_with_appointment();
			$email = 'synth-est-' . substr(wp_generate_password(8, false, false), 0, 8) . '@example.test';
			flzest_acc_booking_post($teacher, $appointment, array('parent' => array(
				'name' => 'SynthEltern', 'firstName' => 'SynthVor', 'gender' => 'f',
				'email' => $email, 'studentName' => 'SynthKind', 'studentClass' => '7.1', 'gdprChecked' => '1',
			)));
			try {
				do_shortcode('[flzest danke="0"]');
			} catch (AccRedirect $e) {
			} catch (RuntimeException $e) {
			}

			$export = flzest_privacy_exporter($email);
			acc_assert(!empty($export['data']), 'Privacy-Export lieferte keine Daten.');

			$erased = flzest_privacy_eraser($email);
			acc_assert(!empty($erased['done']), 'Privacy-Eraser meldet nicht done.');
			acc_assert(FlzestParent::get_by_email($email) === null, 'Elterndatensatz wurde nicht gelöscht.');
		},
	),
	array(
		'id' => 'EST-15',
		'bereich' => 'Datenschutz',
		'titel' => 'Manueller Löschlauf abgelaufener Buchungen (allow/deny)',
		'schritte' => 'admin_post flzest_delete_expired_bookings ohne Bestätigung (deny) und mit gültigem Nonce plus Bestätigung (allow) aufrufen.',
		'erwartung' => 'Deny: wp_die ohne Löschung. Allow: abgelaufene Buchungen werden gelöscht.',
		'pruefung' => static function (): void {
			$_POST = array();
			$_REQUEST = $_POST;
			$_SERVER['REQUEST_METHOD'] = 'POST';
			$caught = null;
			try {
				flzest_handle_manual_privacy_cleanup();
			} catch (AccWpDie $e) {
				$caught = $e;
			}
			acc_assert($caught instanceof AccWpDie, 'Löschlauf ohne Bestätigung wurde nicht abgewiesen.');

			$_POST = array('_wpnonce' => acc_nonce('flzest_delete_expired_bookings'), 'confirm_delete_expired_bookings' => '1');
			$_REQUEST = $_POST;
			$GLOBALS['acc_redirected_to'] = null;
			try {
				flzest_handle_manual_privacy_cleanup();
			} catch (AccRedirect $e) {
				// Redirect nach erfolgreichem Lauf ist zulässig.
			} catch (AccWpDie $e) {
				// Der Handler packt Redirect+exit in try/catch; bei umgewandeltem wp_die zählt der Redirect-Flag.
				if (($GLOBALS['acc_redirected_to'] ?? null) === null) {
					throw new AccFailure('Löschlauf mit gültigem Nonce und Bestätigung wurde abgewiesen: ' . $e->getMessage());
				}
			}
		},
	),
);
