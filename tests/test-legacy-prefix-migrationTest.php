<?php

namespace {

	require_once dirname( __DIR__ ) . '/includes/class-flz-est-schema-migrator.php';

	if ( ! function_exists( 'get_option' ) ) {
		function get_option( $name, $default = false ) {
			return $GLOBALS['test_options'][ $name ] ?? $default;
		}
	}
	if ( ! function_exists( 'update_option' ) ) {
		function update_option( $name, $value ) {
			$GLOBALS['test_options'][ $name ] = $value;
			return true;
		}
	}
	if ( ! function_exists( 'esc_sql' ) ) {
		function esc_sql( $data ) {
			return $data;
		}
	}
	if ( ! function_exists( 'wp_roles' ) ) {
		function wp_roles() {
			return $GLOBALS['test_wp_roles'];
		}
	}
}

namespace flz_elternsprechtag\tests {

	use PHPUnit\Framework\TestCase;

	/**
	 * wpdb-Fake mit echtem Tabellenbestand für RENAME-Migrationen.
	 */
	class MigrationFakeWpdb {
		public string $prefix = 'wp_';
		public string $last_error = '';
		public int $insert_id = 0;
		/** @var array<string,true> vorhandene Tabellen */
		public array $tables = array();
		/** @var array<int,string> ausgeführte Queries */
		public array $queries = array();

		public function query( $sql ) {
			$this->queries[] = (string) $sql;
			if ( preg_match( '/^RENAME TABLE [`\']?([A-Za-z0-9_]+)[`\']? TO [`\']?([A-Za-z0-9_]+)[`\']?/i', (string) $sql, $m ) ) {
				if ( ! isset( $this->tables[ $m[1] ] ) || isset( $this->tables[ $m[2] ] ) ) {
					return false;
				}
				unset( $this->tables[ $m[1] ] );
				$this->tables[ $m[2] ] = true;
			}
			return 1;
		}
		public function prepare( $query, ...$args ) {
			foreach ( $args as $arg ) {
				$query = preg_replace( '/%[sdi]/', "'" . $arg . "'", (string) $query, 1 );
			}
			return $query;
		}
		public function get_var( $query ) {
			if ( preg_match( '/SHOW TABLES LIKE \'([^\']+)\'/i', (string) $query, $m ) ) {
				$name = str_replace( array( '\\_', '\\%' ), array( '_', '%' ), $m[1] );
				return isset( $this->tables[ $name ] ) ? $name : null;
			}
			return null;
		}
		public function get_results( $query ) {
			return array();
		}
		public function get_col( $query ) {
			return array();
		}
	}

	class FakeWpRoles {
		/** @var array simuliert den gepufferten Rollen-Cache von WP_Roles */
		public array $roles = array();
		public int $for_site_calls = 0;
		public function for_site( $site_id = null ) {
			++$this->for_site_calls;
			$this->roles = $GLOBALS['test_options']['wp_user_roles'] ?? array();
		}
	}

	class LegacyPrefixMigrationTest extends TestCase {

		private MigrationFakeWpdb $wpdb;

		protected function setUp(): void {
			$this->wpdb = new MigrationFakeWpdb();
			$GLOBALS['wpdb'] = $this->wpdb;
			$GLOBALS['test_options'] = array(
				'wp_user_roles' => array(
					'administrator' => array( 'capabilities' => array( 'manage_options' => true, 'flz_est' => true ) ),
					'flz_est_editor' => array( 'capabilities' => array( 'flz_est' => true ) ),
				),
			);
			// Stale cache: WP_Roles haelt noch den Stand vor der Migration.
			$GLOBALS['test_wp_roles'] = new FakeWpRoles();
		}

		protected function tearDown(): void {
			unset( $GLOBALS['wpdb'], $GLOBALS['test_options'], $GLOBALS['test_wp_roles'] );
		}

		private function invoke( string $method ): void {
			$ref = new \ReflectionMethod( \FlzestSchemaMigrator::class, $method );
			$ref->setAccessible( true );
			$ref->invoke( null );
		}

		public function test_legacy_tables_are_renamed_and_data_preserved(): void {
			$this->wpdb->tables = array(
				'wp_flz_est_settings' => true,
				'wp_flz_est_teachers' => true,
				'wp_flz_est_parents' => true,
				'wp_flz_est_appointments' => true,
				'wp_flz_est_waitlists' => true,
			);

			$this->invoke( 'rename_legacy_prefix_tables' );

			$this->assertArrayNotHasKey( 'wp_flz_est_appointments', $this->wpdb->tables );
			$this->assertArrayHasKey( 'wp_flzest_appointments', $this->wpdb->tables );
			$this->assertArrayHasKey( 'wp_flzest_waitlists', $this->wpdb->tables );
			// Idempotenz: zweiter Lauf ohne Alt-Tabellen darf nichts werfen/ändern.
			$before = $this->wpdb->tables;
			$this->invoke( 'rename_legacy_prefix_tables' );
			$this->assertSame( $before, $this->wpdb->tables );
		}

		public function test_existing_target_table_is_not_overwritten(): void {
			$this->wpdb->tables = array(
				'wp_flz_est_teachers' => true,
				'wp_flzest_teachers' => true,
			);

			$this->invoke( 'rename_legacy_prefix_tables' );

			$this->assertArrayHasKey( 'wp_flz_est_teachers', $this->wpdb->tables, 'Bei vorhandener Zieltabelle darf nicht umbenannt werden.' );
			$this->assertArrayHasKey( 'wp_flzest_teachers', $this->wpdb->tables );
		}

		public function test_legacy_capability_is_renamed_in_all_roles(): void {
			$this->invoke( 'rename_legacy_capability' );

			$roles = $GLOBALS['test_options']['wp_user_roles'];
			$this->assertArrayHasKey( 'flzest', $roles['administrator']['capabilities'] );
			$this->assertArrayNotHasKey( 'flz_est', $roles['administrator']['capabilities'] );
			$this->assertArrayHasKey( 'flzest_editor', $roles, 'Der Rollen-Slug flz_est_editor muss auf flzest_editor umbenannt werden.' );
			$this->assertArrayNotHasKey( 'flz_est_editor', $roles );
			// Der gepufferte WP_Roles-Cache muss nach der Migration neu geladen
			// werden, sonst ueberschreiben add_role()/add_cap() die Migration.
			$this->assertSame( 1, $GLOBALS['test_wp_roles']->for_site_calls, 'wp_roles()->for_site() muss nach update_option() aufgerufen werden.' );
			$this->assertArrayHasKey( 'flzest', $GLOBALS['test_wp_roles']->roles['administrator']['capabilities'], 'Der Rollen-Cache muss den migrierten Stand enthalten.' );
		}
	}
}
