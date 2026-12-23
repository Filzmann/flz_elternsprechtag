<?php

if (PHP_SAPI !== 'cli') {
	http_response_code(404);
	exit;
}

// Test-Exceptions werden ausschließlich von der CLI ausgewertet.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

$root = dirname(__DIR__);
$bootstrap = file_get_contents($root . '/flz_elternsprechtag.php');
$activation = file_get_contents($root . '/activate-deactivate.php');
$appointment = file_get_contents($root . '/classes/FlzestAppointment.php');
$migration_file = $root . '/includes/class-flz-est-schema-migrator.php';

if (false === $bootstrap || false === $activation || false === $appointment) {
	throw new RuntimeException('Die Elternsprechtag-Schemaquellen konnten nicht gelesen werden.');
}
if (!is_file($migration_file)) {
	throw new RuntimeException('Der versionierte Elternsprechtag-Schema-Migrator fehlt.');
}
$migration = file_get_contents($migration_file);

preg_match('/^Version:\s*(\S+)/m', $bootstrap, $header_version);
preg_match("/const FLZEST_VERSION = '([^']+)'/", $bootstrap, $constant_version);
if (empty($header_version[1]) || ($constant_version[1] ?? null) !== $header_version[1]) {
	throw new RuntimeException('Pluginheader und Versionskonstante stimmen nicht überein.');
}

foreach (
	array(
		"const FLZEST_DB_VERSION = '2.8.0'" => $bootstrap,
		'FlzestSetting::ensure_defaults()' => $migration,
		'self::reset_parent_mail_template()' => $migration,
		'version_compare($current_version, \'2.5.1\', \'<\')' => $migration,
		"'MailParentBody'" => $migration,
		'FlzestSchemaMigrator::maybe_upgrade()' => $activation,
		'self::rename_legacy_prefix_tables()' => $migration,
		"'flz_est_appointments'" => $migration,
		"'flzest_appointments'" => $migration,
		'self::rename_legacy_capability()' => $migration,
		"'flz_est'" => $migration,
		"get_option('flzest_db_version'" => $migration,
		"update_option('flzest_db_version'" => $migration,
		"'flzestteachers'" => $migration,
		"'flzestparents'" => $migration,
		"'flzestappointments'" => $migration,
		"'flzestsettings'" => $migration,
		"'confirmationWarningSentAt' => 0" => $migration,
	) as $needle => $source
) {
	if (!is_string($source) || !str_contains($source, $needle)) {
		throw new RuntimeException('Der additive Elternsprechtag-Migrationsvertrag fehlt: ' . $needle);
	}
}

if (str_contains((string) $migration, 'DROP TABLE') || str_contains((string) $migration, 'delete_table')) {
	throw new RuntimeException('Der Elternsprechtag-Migrator entfernt den Legacy-Rückbaupfad.');
}
if (str_contains($appointment, 'FOREIGN KEY')) {
	throw new RuntimeException('Das portable dbDelta-Schema enthält weiterhin nicht zuverlässig aktualisierbare Fremdschlüssel.');
}

echo "OK: flz_elternsprechtag schema migration smoke test\n";
