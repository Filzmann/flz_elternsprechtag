<?php

namespace {

	require_once dirname( __DIR__ ) . '/classes/FlzestParent.php';
	require_once dirname( __DIR__ ) . '/classes/FlzestWaitlist.php';
	require_once dirname( __DIR__ ) . '/includes/waitlist.php';

	if ( ! function_exists( 'esc_sql' ) ) {
		function esc_sql( $data ) {
			return $data;
		}
	}
	if ( ! function_exists( 'sanitize_text_field' ) ) {
		function sanitize_text_field( $value ) {
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		}
	}
	if ( ! function_exists( 'sanitize_email' ) ) {
		function sanitize_email( $value ) {
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		}
	}
	if ( ! function_exists( 'wp_generate_uuid4' ) ) {
		function wp_generate_uuid4() {
			return '00000000-0000-4000-8000-000000000000';
		}
	}
	if ( ! function_exists( 'add_shortcode' ) ) {
		function add_shortcode() {}
	}
	if ( ! function_exists( 'wp_unslash' ) ) {
		function wp_unslash( $value ) {
			return $value;
		}
	}

	require_once dirname( __DIR__ ) . '/frontend/frontend.php';
}

namespace flz_elternsprechtag\tests {

	use FlzestAppointment;
	use FlzestParent;
	use PHPUnit\Framework\TestCase;

	/**
	 * Minimaler wpdb-Ersatz, der Schreibzugriffe protokolliert.
	 */
	class FakeWpdb {
		public string $prefix = 'wp_';
		public string $last_error = '';
		public int $insert_id = 0;
		/** @var array<int,array{op:string,table:string,data:array}> */
		public array $writes = array();
		/** @var array<string,int> zuletzt vergebene Insert-ID pro Tabelle */
		public array $inserted_ids = array();
		private int $auto_increment = 100;

		public function query( $sql ) {
			return 1;
		}
		public function prepare( $query, ...$args ) {
			return $query;
		}
		public function get_results( $query ) {
			return array();
		}
		public function get_var( $query ) {
			return null;
		}
		public function get_row( $query ) {
			return null;
		}
		public function insert( $table, $data ) {
			$this->writes[] = array( 'op' => 'insert', 'table' => (string) $table, 'data' => $data );
			$this->insert_id = ++$this->auto_increment;
			$this->inserted_ids[ (string) $table ] = $this->insert_id;

			return 1;
		}
		public function update( $table, $data, $where ) {
			$this->writes[] = array( 'op' => 'update', 'table' => (string) $table, 'data' => $data + array( '_where' => $where ) );

			return 1;
		}
		public function delete( $table, $where ) {
			$this->writes[] = array( 'op' => 'delete', 'table' => (string) $table, 'data' => $where );

			return 1;
		}

		public function writes_on( string $table_fragment ): array {
			return array_values( array_filter(
				$this->writes,
				static fn( $write ) => str_contains( $write['table'], $table_fragment )
			) );
		}
	}

	/**
	 * Sicherheitsinvariante aus dem wordpress.org-Review: Der Wartelisten-Pfad
	 * darf niemals einen bereits persistierten Elterndatensatz (z. B. den eines
	 * gebuchten Termins) per UPDATE überschreiben.
	 */
	class WaitlistParentIsolationTest extends TestCase {

		private FakeWpdb $wpdb;

		protected function setUp(): void {
			$this->wpdb = new FakeWpdb();
			$GLOBALS['wpdb'] = $this->wpdb;
		}

		protected function tearDown(): void {
			unset( $GLOBALS['wpdb'] );
		}

		private function booked_parent(): FlzestParent {
			return new FlzestParent( array(
				'id'            => 5,
				'name'          => 'Opfer',
				'firstName'     => 'Existing',
				'gender'        => 'f',
				'email'         => 'victim@example.test',
				'studentName'   => 'Kind',
				'studentClass'  => '7a',
				'gdprChecked'   => '1',
			) );
		}

		public function test_join_waitlist_must_insert_new_parent_not_update_existing(): void {
			$parent = $this->booked_parent();

			$result = \flzest_join_waitlist( 9, $parent );

			$this->assertTrue( $result );
			$parent_writes = $this->wpdb->writes_on( 'parent' );
			$this->assertCount( 1, $parent_writes, 'Eltern-Tabelle darf genau einen Schreibzugriff erhalten.' );
			$this->assertSame( 'insert', $parent_writes[0]['op'], 'Ein persistierter Elterndatensatz darf nicht per UPDATE überschrieben werden.' );
			$waitlist_writes = $this->wpdb->writes_on( 'waitlist' );
			$this->assertCount( 1, $waitlist_writes );
			$this->assertSame( 'insert', $waitlist_writes[0]['op'] );
			$parents_table = $parent_writes[0]['table'];
			$this->assertSame( $this->wpdb->inserted_ids[ $parents_table ], $waitlist_writes[0]['data']['parent_id'], 'Wartelisteneintrag muss auf die neu angelegte Eltern-ID zeigen.' );
			$this->assertNotSame( 5, $waitlist_writes[0]['data']['parent_id'], 'Wartelisteneintrag darf nicht auf die fremde Eltern-ID des gebuchten Termins zeigen.' );
		}

		public function test_set_parent_must_not_reuse_persisted_parent_of_booked_appointment(): void {
			$selected = new FlzestAppointment( array() );
			$selected->parent = $this->booked_parent();

			$selected = \flzest_set_parent( $selected, array(
				'name'          => 'Angreifer',
				'firstName'     => 'Neu',
				'gender'        => 'm',
				'email'         => 'attacker@example.test',
				'studentName'   => 'Kind2',
				'studentClass'  => '8b',
				'gdprChecked'   => '1',
			) );

			$this->assertInstanceOf( FlzestParent::class, $selected->parent );
			$this->assertEmpty( $selected->parent->id, 'Formulardaten dürfen keine bestehende Eltern-ID übernehmen.' );
			$this->assertSame( 'Angreifer', $selected->parent->name );
		}

		public function test_set_parent_keeps_fresh_parent_for_multi_step_form(): void {
			$selected = new FlzestAppointment( array() );
			$fresh = new FlzestParent( array( 'name' => 'Zwischenstand' ) );
			$selected->parent = $fresh;

			$selected = \flzest_set_parent( $selected, array( 'name' => 'Final' ) );

			$this->assertSame( $fresh, $selected->parent, 'Ein noch nicht persistierter Eltern-Datensatz darf für Mehrschritt-Formulare erhalten bleiben.' );
			$this->assertSame( 'Final', $selected->parent->name );
		}
	}
}
