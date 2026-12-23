<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$root = dirname(__DIR__);
$files = array(
	'model'      => $root . '/classes/FlzestWaitlist.php',
	'waitlist'   => $root . '/includes/waitlist.php',
	'appointment'=> $root . '/classes/FlzestAppointment.php',
	'migrator'   => $root . '/includes/class-flz-est-schema-migrator.php',
	'frontend'   => $root . '/frontend/frontend.php',
	'bootstrap'  => $root . '/flz_elternsprechtag.php',
);
$src = array();
foreach ($files as $key => $path) {
	if (!is_file($path)) {
		throw new RuntimeException("Datei fehlt: $path");
	}
	$src[$key] = file_get_contents($path);
}

// Schema: DB 2.7.0 mit Wartelisten-Migration und cancelToken-Spalte.
if (!str_contains($src['bootstrap'], "const FLZEST_DB_VERSION = '2.8.0'")) {
	throw new RuntimeException('DB-Version 2.7.0 fehlt in der Hauptdatei.');
}
if (!str_contains($src['migrator'], "'2.7.0'") || !str_contains($src['migrator'], 'add_waitlist_support')) {
	throw new RuntimeException('Migrator enthält keinen 2.7.0-Zweig für die Warteliste.');
}
if (!str_contains($src['migrator'], 'cancelToken')) {
	throw new RuntimeException('Migrator ergänzt die cancelToken-Spalte nicht.');
}
if (!str_contains($src['appointment'], 'cancelToken VARCHAR(255) NULL')) {
	throw new RuntimeException('cancelToken fehlt im Termin-Schema.');
}

// Modell: eigene Tabelle mit Eindeutigkeit pro Lehrkraft+Elternteil.
if (!str_contains($src['model'], 'UNIQUE KEY teacher_parent (teacher_id, parent_id)')) {
	throw new RuntimeException('Wartelisten-Modell ohne Eindeutigkeitsschlüssel.');
}
if (!str_contains($src['bootstrap'], 'classes/FlzestWaitlist.php') || !str_contains($src['bootstrap'], 'includes/waitlist.php')) {
	throw new RuntimeException('Wartelisten-Dateien werden nicht im Bootstrap geladen.');
}

// Sicherheit: Storno nur mit hash_equals gegen gespeichertes Token, alle Schreibzugriffe transaktional.
if (!str_contains($src['appointment'], 'hash_equals( $this->cancelToken, $token )')) {
	throw new RuntimeException('can_cancel() vergleicht das Token nicht per hash_equals.');
}
foreach (array('flzest_join_waitlist', 'flzest_promote_waitlist_for_teacher', 'flzest_cancel_appointment') as $fn) {
	if (!preg_match('/function ' . $fn . '\b.*FlzlibDbTransaction::run/s', $src['waitlist'])) {
		throw new RuntimeException($fn . ' läuft nicht in einer Transaktion.');
	}
}

// Sicherheit: Warteliste und Eltern-Formular dürfen nur neue Elterndatensätze
// anlegen; ein persistierter Datensatz (z. B. aus einem gebuchten Termin)
// darf nie per UPDATE überschrieben werden (wordpress.org-Review).
if (!str_contains($src['waitlist'], 'new_record_copy')) {
	throw new RuntimeException('flzest_join_waitlist() erzwingt keine Neuanlage des Elterndatensatzes.');
}
if (!preg_match('/function flzest_set_parent\b.*instanceof FlzestParent.*\(int\) \$parent->id > 0/s', $src['frontend'])) {
	throw new RuntimeException('flzest_set_parent() darf ein persistiertes Eltern-Objekt nicht übernehmen.');
}

// Öffentlicher Storno-Endpunkt im Frontend vorhanden.
if (!str_contains($src['frontend'], "flzest_cancel") || !str_contains($src['frontend'], 'flzest_cancel_appointment')) {
	throw new RuntimeException('Öffentlicher Storno-Endpunkt fehlt im Frontend.');
}

// Logs dürfen keine Tokenwerte enthalten.
if (preg_match('/log_error\([^)]*token/i', $src['waitlist'])) {
	throw new RuntimeException('Wartelisten-Code protokolliert möglicherweise Token.');
}

echo "OK: flz_elternsprechtag waitlist contract smoke\n";
