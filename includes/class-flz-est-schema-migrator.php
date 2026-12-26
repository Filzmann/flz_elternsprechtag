<?php

defined('ABSPATH') || exit;

// Exception-Texte sind interne Diagnosedaten; Escaping erfolgt erst an der UI-Grenze.
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Additiver, idempotenter Upgradepfad für das Elternsprechtagsschema.
 */
final class FlzestSchemaMigrator
{
	public static function maybe_upgrade(): void
	{
		$current_version = (string) get_option('flzest_db_version', '0');
		if (version_compare($current_version, \flzest\FLZEST_DB_VERSION, '>=')) {
			return;
		}

		if (version_compare($current_version, '2.6.0', '<')) {
			self::add_record_uuids();
		}
		// Legacy-Präfix-Rename zuerst: bevor create_table() neue flzest_*-
		// Tabellen anlegt, müssen vorhandene flz_est_*-Tabellen umbenannt werden.
		if (version_compare($current_version, '2.8.0', '<')) {
			self::rename_legacy_prefix_tables();
			self::rename_legacy_capability();
			self::rename_legacy_role_in_usermeta();
		}
		FlzestSetting::create_table();
		FlzestSetting::ensure_defaults();
		FlzestTeacher::create_table();
		FlzestParent::create_table();
		FlzestAppointment::create_table();
		// Idempotentes Sicherheitsnetz: falls das Rename der Warteliste nicht
		// greifen konnte (z. B. Upgrade von >= 2.7.0), fehlt die Tabelle sonst.
		FlzestWaitlist::create_table();

		if (version_compare($current_version, '2.0.0', '<')) {
			self::migrate_legacy_tables();
		}
		if (version_compare($current_version, '2.5.1', '<')) {
			self::reset_parent_mail_template();
		}
		if (version_compare($current_version, '2.6.0', '<')) {
			self::add_record_uuids();
		}
		if (version_compare($current_version, '2.7.0', '<')) {
			self::add_waitlist_support();
		}
		update_option('flzest_db_version', \flzest\FLZEST_DB_VERSION, false);
	}

	/**
	 * Ergänzt das Stornierungs-Token und die Wartelistentabelle (additiv, idempotent).
	 */
	private static function add_waitlist_support(): void
	{
		global $wpdb;
		$table = self::identifier($wpdb->prefix . 'flzest_appointments');
		if (self::table_exists($table)
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
			&& null === $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'cancelToken'))
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
			&& false === $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD cancelToken varchar(255) NULL', $table))) {
			throw new RuntimeException('Das Stornierungs-Token konnte nicht ergänzt werden.');
		}
		FlzestWaitlist::create_table();
	}

	private static function add_record_uuids(): void
	{
		global $wpdb;
		foreach (array(self::identifier($wpdb->prefix . 'flzest_teachers'), self::identifier($wpdb->prefix . 'flzest_appointments')) as $table) {
			if (!self::table_exists($table)) { continue; }
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
			if (null === $wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $table, 'record_uuid')) && false === $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD record_uuid char(36) NULL', $table))) {
				throw new RuntimeException('Die portable Datensatz-ID konnte nicht ergänzt werden.');
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
			$rows = $wpdb->get_results($wpdb->prepare("SELECT id FROM %i WHERE record_uuid IS NULL OR record_uuid = '' ORDER BY id ASC", $table));
			if (!is_array($rows)) { throw new RuntimeException('Datensätze für die UUID-Migration konnten nicht gelesen werden.'); }
			foreach ($rows as $row) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
				if (false === $wpdb->query($wpdb->prepare("UPDATE %i SET record_uuid = %s WHERE id = %d AND (record_uuid IS NULL OR record_uuid = '')", $table, wp_generate_uuid4(), (int) $row->id))) { throw new RuntimeException('Eine portable Datensatz-ID konnte nicht gespeichert werden.'); }
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
			if (null === $wpdb->get_var($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'record_uuid')) && false === $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD UNIQUE KEY record_uuid (record_uuid)', $table))) {
				throw new RuntimeException('Die portable Datensatz-ID konnte nicht eindeutig abgesichert werden.');
			}
		}
	}

	/**
	 * Replaces the parent confirmation template with its agreed robust default.
	 */
	private static function reset_parent_mail_template(): void
	{
		$setting = FlzestSetting::get_by_fields(array('name' => 'MailParentBody'));
		$defaults = flzest_mail_template_defaults();
		if (!$setting instanceof FlzestSetting || !isset($defaults['MailParentBody'])) {
			throw new RuntimeException('Die Eltern-Bestätigungsvorlage konnte nicht aktualisiert werden.');
		}

		$setting->value = $defaults['MailParentBody'];
		$setting->save();
	}

	/**
	 * Benennt die Legacy-Tabellen (Präfix flz_est_*) auf das neue Präfix
	 * flzest_* um. Idempotent: vorhandene Zieltabelle bleibt unberührt.
	 */
	private static function rename_legacy_prefix_tables(): void
	{
		global $wpdb;

		$renames = array(
			'flz_est_settings'     => 'flzest_settings',
			'flz_est_teachers'     => 'flzest_teachers',
			'flz_est_parents'      => 'flzest_parents',
			'flz_est_appointments' => 'flzest_appointments',
			'flz_est_waitlists'    => 'flzest_waitlists',
		);

		flzlib_db_objects\FlzlibDbTransaction::run(
			static function () use ($renames, $wpdb): void {
				foreach ($renames as $legacy_suffix => $current_suffix) {
					$legacy = self::identifier($wpdb->prefix . $legacy_suffix);
					$current = self::identifier($wpdb->prefix . $current_suffix);
					if (!self::table_exists($legacy) || self::table_exists($current)) {
						continue;
					}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL auf intern validierten Tabellennamen.
					if (false === $wpdb->query($wpdb->prepare('RENAME TABLE %i TO %i', $legacy, $current))) {
						throw new RuntimeException('Die Legacy-Tabelle ' . $legacy_suffix . ' konnte nicht umbenannt werden.');
					}
				}
			},
			'Umbenennen der Elternsprechtag-Legacy-Tabellen (flz_est_* -> flzest_*)'
		);
	}

	/**
	 * Benennt die Legacy-Capability flz_est in allen Rollen in flzest um.
	 */
	private static function rename_legacy_capability(): void
	{
		global $wpdb;

		$roles_option = $wpdb->prefix . 'user_roles';
		$roles = get_option($roles_option);
		if (!is_array($roles)) {
			return;
		}
		$changed = false;
		$renamed = array();
		foreach ($roles as $role_slug => $role) {
			$new_slug = 'flz_est_editor' === $role_slug ? 'flzest_editor' : $role_slug;
			if (is_array($role) && isset($role['capabilities']) && is_array($role['capabilities'])
				&& array_key_exists('flz_est', $role['capabilities'])) {
				$role['capabilities']['flzest'] = $role['capabilities']['flz_est'];
				unset($role['capabilities']['flz_est']);
			}
			if ($new_slug !== $role_slug) {
				$changed = true;
			}
			$renamed[$new_slug] = $role;
		}
		if ($changed) {
			update_option($roles_option, $renamed);
			// WordPress puffert die Rollen in wp_roles(); ohne Neuladen wuerden
			// die anschliessenden add_role()/add_cap()-Aufrufe bei der Aktivierung
			// die Migration mit dem veralteten Cache ueberschreiben.
			if (function_exists('wp_roles')) {
				wp_roles()->for_site();
			}
		}
	}


	/**
	 * Benennt die Rolle flz_est_editor in den User-Meta (capabilities) um.
	 */
	private static function rename_legacy_role_in_usermeta(): void
	{
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Migration: meta_key ist ein validierter konstanter Name.
		// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.DB.DirectDatabaseQuery -- einmalige Migration: meta_value lesen/schreiben auf festem meta_key (capabilities), kein Request-Bezug.
		$rows = $wpdb->get_results($wpdb->prepare("SELECT umeta_id, meta_value FROM " . $wpdb->usermeta . " WHERE meta_key = %s", $wpdb->prefix . 'capabilities'));
		if (!is_array($rows)) {
			return;
		}
		foreach ($rows as $row) {
			$caps = maybe_unserialize($row->meta_value);
			if (!is_array($caps) || !array_key_exists('flz_est_editor', $caps)) {
				continue;
			}
			$caps['flzest_editor'] = $caps['flz_est_editor'];
			unset($caps['flz_est_editor']);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- einmalige Migration: Update auf umeta_id, meta_value ist hier der serialisierte Capabilities-Wert.
			$wpdb->update($wpdb->usermeta, array('meta_value' => maybe_serialize($caps)), array('umeta_id' => (int) $row->umeta_id));
		}
	}

	private static function migrate_legacy_tables(): void
	{
		global $wpdb;

		$legacy = array(
			'teachers' => self::identifier($wpdb->prefix . 'flzestteachers'),
			'parents' => self::identifier($wpdb->prefix . 'flzestparents'),
			'appointments' => self::identifier($wpdb->prefix . 'flzestappointments'),
			'settings' => self::identifier($wpdb->prefix . 'flzestsettings'),
		);
		if (!self::table_exists($legacy['appointments'])) {
			return;
		}
		foreach ($legacy as $table) {
			if (!self::table_exists($table)) {
				throw new RuntimeException('Das Legacy-Schema des Elternsprechtags ist unvollständig; die Migration wurde abgebrochen.');
			}
		}

		$current = array(
			'teachers' => self::identifier($wpdb->prefix . 'flzest_teachers'),
			'parents' => self::identifier($wpdb->prefix . 'flzest_parents'),
			'appointments' => self::identifier($wpdb->prefix . 'flzest_appointments'),
			'settings' => self::identifier($wpdb->prefix . 'flzest_settings'),
		);

		flzlib_db_objects\FlzlibDbTransaction::run(
			static function () use ($legacy, $current): void {
				self::migrate_settings($legacy['settings'], $current['settings']);
				$teacher_map = self::migrate_people(
					$legacy['teachers'],
					$current['teachers'],
					array('name', 'firstName', 'gender', 'email')
				);
				$parent_map = self::migrate_people(
					$legacy['parents'],
					$current['parents'],
					array('name', 'firstName', 'gender', 'email', 'studentName', 'studentClass', 'gdprChecked')
				);
				self::migrate_appointments(
					$legacy['appointments'],
					$current['appointments'],
					$teacher_map,
					$parent_map
				);
			},
			'Migrieren des Elternsprechtag-Legacyschemas'
		);
	}

	private static function migrate_settings(string $legacy_table, string $current_table): void
	{
		global $wpdb;

		$legacy_table = esc_sql( $legacy_table );
		$current_table = esc_sql( $current_table );

		foreach (self::rows($legacy_table) as $row) {
			if (!isset($row->name, $row->value)) {
				throw new RuntimeException('Eine Legacy-Einstellung besitzt ein ungültiges Format.');
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Interner Tabellenname wurde validiert.
			$id = $wpdb->get_var($wpdb->prepare("SELECT id FROM $current_table WHERE name = %s", (string) $row->name));
			$result = $id
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
				? $wpdb->update($current_table, array('value' => (string) $row->value), array('id' => (int) $id))
				: $wpdb->insert($current_table, array('name' => (string) $row->name, 'value' => (string) $row->value));
			if (false === $result) {
				throw new RuntimeException('Eine Legacy-Einstellung konnte nicht vollständig übernommen werden.');
			}
		}
	}

	/**
	 * @param array<int,string> $fields
	 * @return array<int,int> Legacy-ID zu aktueller ID.
	 */
	private static function migrate_people(string $legacy_table, string $current_table, array $fields): array
	{
		global $wpdb;

		$legacy_table = esc_sql( $legacy_table );
		$current_table = esc_sql( $current_table );

		$available = array();
		foreach (self::rows($current_table) as $row) {
			$key = self::identity($row, $fields);
			$available[$key][] = (int) $row->id;
		}

		$map = array();
		foreach (self::rows($legacy_table) as $row) {
			if (!isset($row->id)) {
				throw new RuntimeException('Ein Legacy-Personendatensatz besitzt keine ID.');
			}
			$key = self::identity($row, $fields);
			if (!empty($available[$key])) {
				$map[(int) $row->id] = (int) array_shift($available[$key]);
				continue;
			}

			$data = array();
			foreach ($fields as $field) {
				if (!property_exists($row, $field)) {
					throw new RuntimeException('Ein Legacy-Personendatensatz besitzt ein ungültiges Format.');
				}
				$data[$field] = (string) $row->{$field};
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
			if (false === $wpdb->insert($current_table, $data) || (int) $wpdb->insert_id <= 0) {
				throw new RuntimeException('Ein Legacy-Personendatensatz konnte nicht übernommen werden.');
			}
			$map[(int) $row->id] = (int) $wpdb->insert_id;
		}

		return $map;
	}

	/** @param array<int,int> $teacher_map @param array<int,int> $parent_map */
	private static function migrate_appointments(
		string $legacy_table,
		string $current_table,
		array $teacher_map,
		array $parent_map
	): void {
		global $wpdb;

		$legacy_table = esc_sql( $legacy_table );
		$current_table = esc_sql( $current_table );

		$available = array();
		foreach (self::rows($current_table) as $row) {
			$key = self::appointment_identity((int) $row->teacher_id, (int) $row->start, (int) $row->end);
			$available[$key][] = $row;
		}

		foreach (self::rows($legacy_table) as $row) {
			$legacy_teacher_id = isset($row->teacher_id) ? (int) $row->teacher_id : 0;
			if (!isset($teacher_map[$legacy_teacher_id], $row->start, $row->end)) {
				throw new RuntimeException('Ein Legacy-Termin verweist auf keine auflösbare Lehrkraft.');
			}
			$teacher_id = $teacher_map[$legacy_teacher_id];
			$parent_id = null;
			if (isset($row->parent_id) && null !== $row->parent_id) {
				$legacy_parent_id = (int) $row->parent_id;
				if (!isset($parent_map[$legacy_parent_id])) {
					throw new RuntimeException('Ein Legacy-Termin verweist auf keinen auflösbaren Elterndatensatz.');
				}
				$parent_id = $parent_map[$legacy_parent_id];
			}

			$data = array(
				'start' => (int) $row->start,
				'end' => (int) $row->end,
				'isConfirmed' => (int) ($row->isConfirmed ?? 0),
				'confirmationExpiration' => (int) ($row->confirmationExpiration ?? 0),
				'confirmationToken' => isset($row->confirmationToken) ? (string) $row->confirmationToken : null,
				'confirmationWarningSentAt' => 0,
				'teacher_id' => $teacher_id,
				'parent_id' => $parent_id,
			);
			$key = self::appointment_identity($teacher_id, $data['start'], $data['end']);
			$current = !empty($available[$key]) ? array_shift($available[$key]) : null;
			if (is_object($current)) {
				$current_parent = isset($current->parent_id) && null !== $current->parent_id ? (int) $current->parent_id : null;
				if (null !== $current_parent && null !== $parent_id && $current_parent !== $parent_id) {
					throw new RuntimeException('Legacy- und aktueller Termin enthalten widersprüchliche Buchungen.');
				}
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
				if (null === $current_parent && null !== $parent_id && false === $wpdb->update($current_table, $data, array('id' => (int) $current->id))) {
					throw new RuntimeException('Eine Legacy-Buchung konnte nicht in den vorhandenen Termin übernommen werden.');
				}
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
			if (false === $wpdb->insert($current_table, $data)) {
				throw new RuntimeException('Ein Legacy-Termin konnte nicht übernommen werden.');
			}
		}
	}

	/** @return array<int,object> */
	private static function rows(string $table): array
	{
		global $wpdb;

		$table = esc_sql( $table );

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Interner Tabellenname wurde validiert.
		$rows = $wpdb->get_results("SELECT * FROM $table ORDER BY id ASC");
		if (!is_array($rows)) {
			throw new RuntimeException('Eine Tabelle konnte für die Legacy-Migration nicht gelesen werden.');
		}

		return $rows;
	}

	/** @param array<int,string> $fields */
	private static function identity(object $row, array $fields): string
	{
		$values = array();
		foreach ($fields as $field) {
			if (!property_exists($row, $field)) {
				throw new RuntimeException('Ein Legacy-Personendatensatz besitzt ein ungültiges Format.');
			}
			$value = (string) $row->{$field};
			$values[] = 'email' === $field ? strtolower(trim($value)) : $value;
		}

		return hash('sha256', serialize($values));
	}

	private static function appointment_identity(int $teacher_id, int $start, int $end): string
	{
		return $teacher_id . '|' . $start . '|' . $end;
	}

	private static function table_exists(string $table): bool
	{
		global $wpdb;

		$pattern = method_exists($wpdb, 'esc_like') ? $wpdb->esc_like($table) : $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Schema-Migration: DDL/DML auf intern validierten Tabellennamen, Werte per prepare().
		return $table === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $pattern));
	}

	private static function identifier(string $identifier): string
	{
		if (1 !== preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $identifier)) {
			throw new InvalidArgumentException('Ein interner Elternsprechtag-Tabellenname ist ungültig.');
		}

		return esc_sql( $identifier );
	}
}
