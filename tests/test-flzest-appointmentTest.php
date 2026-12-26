<?php

namespace {

	require_once dirname( __DIR__ ) . '/includes/csv-contract.php';
	require_once dirname( __DIR__ ) . '/classes/FlzestSetting.php';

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
	if ( ! function_exists( 'is_email' ) ) {
		function is_email( $email ) {
			return is_string( $email ) && (bool) filter_var( $email, FILTER_VALIDATE_EMAIL );
		}
	}
	if ( ! function_exists( 'wp_generate_uuid4' ) ) {
		function wp_generate_uuid4() {
			return '00000000-0000-4000-8000-000000000000';
		}
	}
	if ( ! function_exists( 'esc_attr' ) ) {
		function esc_attr( $text ) {
			return htmlspecialchars( (string) $text, ENT_QUOTES );
		}
	}
	if ( ! function_exists( 'wp_kses_post' ) ) {
		function wp_kses_post( $content ) {
			return (string) $content;
		}
	}
	if ( ! function_exists( 'wp_register_style' ) ) {
		function wp_register_style() {}
	}
	if ( ! function_exists( 'wp_register_script' ) ) {
		function wp_register_script() {}
	}
	if ( ! function_exists( 'wp_enqueue_style' ) ) {
		function wp_enqueue_style() {}
	}
	if ( ! function_exists( 'wp_enqueue_script' ) ) {
		function wp_enqueue_script() {}
	}
}

namespace flz_elternsprechtag\classes {

	use FlzestAppointment;
	use FlzestParent;
	use FlzestTeacher;
	use PHPUnit\Framework\TestCase;

	/**
	 * Minimaler wpdb-Ersatz, der Schreibzugriffe protokolliert.
	 */
	class AppointmentFakeWpdb {
		public string $prefix = 'wp_';
		public string $last_error = '';
		public int $insert_id = 0;
		/** @var array<int,array{op:string,table:string,data:array,where:array}> */
		public array $writes = array();

		public function query( $sql ) {
			return 1;
		}
		public function prepare( $query, ...$args ) {
			if ( count( $args ) === 1 && is_array( $args[0] ) ) {
				$args = $args[0];
			}
			foreach ( $args as $arg ) {
				$query = preg_replace( '/%[sdi]/', "'" . $arg . "'", (string) $query, 1 );
			}
			return $query;
		}
		public function get_results( $query ) {
			if ( str_contains( (string) $query, 'flzest_settings' ) ) {
				return $this->setting_rows;
			}
			if ( str_contains( (string) $query, 'flzest_teachers' ) ) {
				return $this->teacher_rows;
			}
			if ( str_contains( (string) $query, 'flzest_appointments' ) ) {
				return $this->appointment_rows;
			}
			return array();
		}
		public function get_var( $query ) {
			return null;
		}
		public function get_row( $query ) {
			return null;
		}
		public function insert( $table, $data, $format = null ) {
			$this->writes[] = array( 'op' => 'insert', 'table' => (string) $table, 'data' => $data, 'where' => array() );
			$this->insert_id = 100;
			return 1;
		}
		public int|false $update_result = 1;
		/** @var array<int,object> Zeilen je nach Tabellennamen im Query */
		public array $setting_rows = array();
		public array $teacher_rows = array();
		public array $appointment_rows = array();

		public function update( $table, $data, $where, $format = null, $where_format = null ) {
			$this->writes[] = array( 'op' => 'update', 'table' => (string) $table, 'data' => $data, 'where' => $where );
			return $this->update_result;
		}
	}

	class FlzestAppointmentTest extends TestCase {

		private AppointmentFakeWpdb $wpdb_fake;

		protected function setUp(): void {
			parent::setUp();
			$this->wpdb_fake = new AppointmentFakeWpdb();
			$GLOBALS['wpdb'] = $this->wpdb_fake;
		}

		protected function tearDown(): void {
			unset( $GLOBALS['wpdb'] );
			parent::tearDown();
		}

		private function make_teacher( int $id = 1 ): FlzestTeacher {
			return new FlzestTeacher( array(
				'id'        => $id,
				'name'      => 'Mustermann',
				'firstName' => 'Max',
				'gender'    => 'm',
				'email'     => 'max@example.org',
			) );
		}

		private function make_parent( array $override = array() ): FlzestParent {
			return new FlzestParent( array_merge( array(
				'id'           => 7,
				'name'         => 'Elternteil',
				'firstName'    => 'Erika',
				'gender'       => 'f',
				'email'        => 'erika@example.org',
				'studentName'  => 'Kind',
				'studentClass' => '5a',
				'gdprChecked'  => '1',
			), $override ) );
		}

		private function make_appointment( array $override = array() ): FlzestAppointment {
			return new FlzestAppointment( array_merge( array(
				'id'        => 5,
				'start'     => 1000,
				'end'       => 1100,
				'teacher'   => $this->make_teacher(),
				'parent'    => $this->make_parent(),
			), $override ) );
		}

		public function test__construct() {
			$teacher = $this->make_teacher();
			$parent  = $this->make_parent();
			$appt    = new FlzestAppointment( array(
				'id'                       => 42,
				'record_uuid'              => 'uuid-1',
				'start'                    => 1000,
				'end'                      => 1100,
				'teacher'                  => $teacher,
				'parent'                   => $parent,
				'isConfirmed'              => true,
				'confirmationExpiration'   => 2000,
				'confirmationToken'        => 'tok',
				'cancelToken'              => 'cancel',
				'confirmationWarningSentAt' => 55,
			) );

			$this->assertSame( 42, $appt->id );
			$this->assertSame( 'uuid-1', $appt->record_uuid );
			$this->assertSame( 1000, $appt->start );
			$this->assertSame( 1100, $appt->end );
			$this->assertSame( $teacher, $appt->teacher );
			$this->assertSame( $parent, $appt->parent );
			$this->assertTrue( $appt->isConfirmed );
			$this->assertSame( 2000, $appt->confirmationExpiration );
			$this->assertSame( 'tok', $appt->confirmationToken );
			$this->assertSame( 'cancel', $appt->cancelToken );
			$this->assertSame( 55, $appt->confirmationWarningSentAt );

			$empty = new FlzestAppointment();
			$this->assertNull( $empty->id );
			$this->assertNull( $empty->start );
			$this->assertNull( $empty->end );
			$this->assertNull( $empty->teacher );
			$this->assertNull( $empty->parent );
			$this->assertFalse( $empty->isConfirmed );
			$this->assertSame( 0, $empty->confirmationExpiration );
			$this->assertNull( $empty->confirmationToken );
			$this->assertNull( $empty->cancelToken );
			$this->assertSame( 0, $empty->confirmationWarningSentAt );
		}

		public function testGetTeacher() {
			$appt   = new FlzestAppointment();
			$this->assertNull( $appt->getTeacher() );

			$teacher = $this->make_teacher();
			$appt->setTeacher( $teacher );
			$this->assertSame( $teacher, $appt->getTeacher() );
		}

		public function testSetTeacher() {
			$appt     = new FlzestAppointment();
			$teacher  = $this->make_teacher( 9 );
			$appt->setTeacher( $teacher );
			$this->assertSame( $teacher, $appt->teacher );
			$this->assertSame( 9, $appt->getTeacher()->id );
		}

		public function testGetParent() {
			$appt = new FlzestAppointment();
			$this->assertNull( $appt->getParent() );

			$parent = $this->make_parent();
			$appt->setParent( $parent );
			$this->assertSame( $parent, $appt->getParent() );
		}

		public function testSetParent() {
			$appt = new FlzestAppointment();
			$appt->setParent( $this->make_parent() );
			$this->assertInstanceOf( FlzestParent::class, $appt->getParent() );

			$appt->setParent( null );
			$this->assertNull( $appt->getParent() );
		}

		public function testErrors() {
			$empty = new FlzestAppointment();
			$errors = $empty->errors();
			$this->assertContains( 'NO_START', $errors );
			$this->assertContains( 'NO_END', $errors );
			$this->assertContains( 'NO_TEACHER', $errors );
			$this->assertContains( 'NO_PARENT', $errors );

			$with_relations = $this->make_appointment( array(
				'parent' => new FlzestParent( array() ),
			) );
			$errors = $with_relations->errors();
			$this->assertNotContains( 'NO_START', $errors );
			$this->assertNotContains( 'NO_END', $errors );
			$this->assertNotContains( 'NO_TEACHER', $errors );
			$this->assertNotContains( 'NO_PARENT', $errors );
			// Ungültiger Elterndatensatz: dessen Fehler werden übernommen.
			$this->assertContains( 'NO_NAME', $errors );
			$this->assertContains( 'NO_EMAIL', $errors );

			$valid = $this->make_appointment();
			$this->assertSame( array(), $valid->errors() );
		}

		public function testActivate() {
			$appt = $this->make_appointment( array(
				'isConfirmed'            => false,
				'confirmationToken'      => 'tok',
				'confirmationExpiration' => time() + 600,
			) );

			// Falscher Token: Fehler-Notice, kein Schreibzugriff, Zustand unverändert.
			$result = $appt->activate( 'falsch' );
			$this->assertIsString( $result );
			$this->assertStringContainsString( 'Fehler', $result );
			$this->assertFalse( $appt->isConfirmed );
			$this->assertSame( 'tok', $appt->confirmationToken );
			$this->assertSame( array(), $this->wpdb_fake->writes );

			// Korrekter Token: Erfolgs-Notice, bestätigt, Token geleert, UPDATE geschrieben.
			$result = $appt->activate( 'tok' );
			$this->assertStringContainsString( 'bestätigt', $result );
			$this->assertTrue( $appt->isConfirmed );
			$this->assertNull( $appt->confirmationToken );
			$this->assertSame( 0, $appt->confirmationExpiration );
			$this->assertCount( 1, $this->wpdb_fake->writes );
			$write = $this->wpdb_fake->writes[0];
			$this->assertSame( 'update', $write['op'] );
			$this->assertSame( array( 'id' => 5 ), $write['where'] );
			$this->assertTrue( $write['data']['isConfirmed'] );
			$this->assertNull( $write['data']['confirmationToken'] );
		}

		public function testCanActivateDenyCases() {
			$appt = $this->make_appointment( array(
				'confirmationToken'      => 'tok',
				'confirmationExpiration' => time() + 600,
			) );
			// Allow: korrekter, frischer Token.
			$this->assertTrue( $appt->can_activate( 'tok' ) );
			// Deny: falscher Token.
			$this->assertFalse( $appt->can_activate( 'falsch' ) );
			// Deny: abgelaufener Token.
			$expired = $this->make_appointment( array(
				'confirmationToken'      => 'tok',
				'confirmationExpiration' => time() - 1,
			) );
			$this->assertFalse( $expired->can_activate( 'tok' ) );
			// Deny: nicht-string Token und fehlender Token.
			$this->assertFalse( $appt->can_activate( null ) );
			$this->assertFalse( $appt->can_activate( 123 ) );
			$no_token = $this->make_appointment( array( 'confirmationToken' => null ) );
			$this->assertFalse( $no_token->can_activate( 'tok' ) );
		}

		public function testCanCancelAllowDeny() {
			$appt = $this->make_appointment( array( 'cancelToken' => 'geheim' ) );
			// Allow: korrekter Token mit Elternteil.
			$this->assertTrue( $appt->can_cancel( 'geheim' ) );
			// Deny: falscher Token.
			$this->assertFalse( $appt->can_cancel( 'falsch' ) );
			// Deny: leerer Token (hash_equals gegen leeren String darf nicht matchen).
			$this->assertFalse( $appt->can_cancel( '' ) );
			// Deny: kein cancelToken gesetzt.
			$without = $this->make_appointment( array( 'cancelToken' => null ) );
			$this->assertFalse( $without->can_cancel( 'geheim' ) );
			// Deny: kein Elternteil am Termin.
			$orphan = $this->make_appointment( array( 'parent' => null, 'cancelToken' => 'geheim' ) );
			$this->assertFalse( $orphan->can_cancel( 'geheim' ) );
		}

		public function testSaveRequiresTeacherStartEnd() {
			// Deny: unvollständiges Modell darf nicht gespeichert werden und
			// keinen Datenbank-Schreibzugriff auslösen.
			$incomplete = new FlzestAppointment( array( 'id' => 5, 'start' => 1000, 'end' => 1100 ) );
			try {
				$incomplete->save();
				$this->fail( 'save() ohne Lehrkraft muss eine Exception werfen.' );
			} catch ( \flzlib_db_objects\FlzlibDbObjectsException $e ) {
				$this->assertStringContainsString( 'Lehrkraft', $e->getMessage() );
			}
			$this->assertSame( array(), $this->wpdb_fake->writes );

			// Allow: vollständiges Modell schreibt genau einmal.
			$complete = $this->make_appointment();
			$this->assertSame( 1, $complete->save() );
			$this->assertCount( 1, $this->wpdb_fake->writes );
		}

		public function testClaimForParentIfAvailable() {
			// Deny: ungespeicherter Termin oder ungespeicherter Elternteil.
			$unsaved = $this->make_appointment( array( 'id' => null ) );
			try {
				$unsaved->claim_for_parent_if_available();
				$this->fail( 'claim ohne Termin-ID muss eine Exception werfen.' );
			} catch ( \flzlib_db_objects\FlzlibDbObjectsException $e ) {
				// erwartet
			}

			// Allow: Slot frei, atomares UPDATE betrifft genau eine Zeile.
			$free = $this->make_appointment();
			$this->wpdb_fake->update_result = 1;
			$free->claim_for_parent_if_available();
			$this->assertCount( 1, $this->wpdb_fake->writes );
			$this->assertSame(
				array( 'id' => 5, 'parent_id' => null ),
				$this->wpdb_fake->writes[0]['where']
			);

			// Deny: Slot inzwischen belegt (0 betroffene Zeilen).
			$taken = $this->make_appointment();
			$this->wpdb_fake->update_result = 0;
			try {
				$taken->claim_for_parent_if_available();
				$this->fail( 'claim auf belegtem Slot muss FlzestAppointmentUnavailableException werfen.' );
			} catch ( \FlzestAppointmentUnavailableException $e ) {
				$this->assertStringContainsString( 'nicht mehr frei', $e->getMessage() );
			}

			// Deny: Datenbankfehler (false) wird als Datenbank-Exception gekapselt.
			$broken = $this->make_appointment();
			$this->wpdb_fake->update_result = false;
			$this->wpdb_fake->last_error = 'simulierter DB-Fehler';
			try {
				$broken->claim_for_parent_if_available();
				$this->fail( 'claim bei DB-Fehler muss eine Exception werfen.' );
			} catch ( \flzlib_db_objects\FlzlibDbObjectsException $e ) {
				$this->assertStringContainsString( 'Reservieren', $e->getMessage() );
			}
		}

		public function testGet_by_teacher_and_start() {
			// Deny: ohne Lehrkraft wird null geliefert, ohne die Datenbank zu bemühen.
			$this->assertNull( FlzestAppointment::get_by_teacher_and_start( null, '10:00' ) );
			$this->assertSame( array(), $this->wpdb_fake->writes );

			// Allow: Datum aus den Einstellungen + Startzeit werden in einen
			// Zeitstempel aufgelöst und der passende Termin geliefert.
			$expected_ts = flzest_local_appointment_timestamp(
				'17.11.2026',
				'10:00',
				new \DateTimeZone( date_default_timezone_get() )
			);
			$this->wpdb_fake->setting_rows = array(
				(object) array( 'id' => 1, 'name' => 'NextParentsDay', 'value' => '17.11.2026' ),
			);
			$this->wpdb_fake->teacher_rows = array(
				(object) array(
					'id' => 1, 'name' => 'Mustermann', 'firstName' => 'Max',
					'gender' => 'm', 'email' => 'max@example.org',
					'registration_note' => null, 'record_uuid' => null,
				),
			);
			$this->wpdb_fake->appointment_rows = array(
				(object) array(
					'id' => 5, 'start' => $expected_ts, 'end' => $expected_ts + 1200,
					'isConfirmed' => 0, 'confirmationExpiration' => 0,
					'confirmationToken' => null, 'cancelToken' => null,
					'confirmationWarningSentAt' => 0, 'teacher_id' => 1,
					'parent_id' => null, 'record_uuid' => 'uuid-5',
				),
			);

			$found = FlzestAppointment::get_by_teacher_and_start( $this->make_teacher( 1 ), '10:00' );
			$this->assertInstanceOf( FlzestAppointment::class, $found );
			$this->assertSame( 5, $found->id );
			$this->assertSame( $expected_ts, $found->start );
			$this->assertInstanceOf( FlzestTeacher::class, $found->getTeacher() );
			$this->assertSame( 1, $found->getTeacher()->id );

			// Deny: ungültiges Datum in den Einstellungen wird als
			// Modell-Exception gekapselt, nicht als rohe UnexpectedValueException.
			$this->wpdb_fake->setting_rows = array(
				(object) array( 'id' => 1, 'name' => 'NextParentsDay', 'value' => '32.13.2026' ),
			);
			try {
				FlzestAppointment::get_by_teacher_and_start( $this->make_teacher( 1 ), '10:00' );
				$this->fail( 'ungültiges Datum muss eine Exception werfen.' );
			} catch ( \flzlib_db_objects\FlzlibDbObjectsException $e ) {
				$this->assertStringContainsString( 'Zeitstempel', $e->getMessage() );
			}
		}

		public function testAppointmentCsvContract() {
			// getCsvLine() wurde im Refactor 1851c2b entfernt; der CSV-Vertrag
			// liegt jetzt in flzest_appointment_csv_header(). Der Test sichert,
			// dass der Header exakt die 12 Spalten des Exports in
			// flzest_export_appointments_csv() beschreibt.
			$header = flzest_appointment_csv_header();
			$this->assertCount( 12, $header );
			$this->assertSame(
				array(
					'Datensatz-ID', 'teacher_email', 'start_timestamp', 'end_timestamp',
					'parent_gender', 'parent_last_name', 'parent_first_name', 'parent_email',
					'student_name', 'student_class', 'gdpr_checked', 'confirmed',
				),
				$header
			);

			$legacy = flzest_legacy_appointment_csv_header();
			$this->assertSame( 'format_version', $legacy[0] );
			$this->assertSame( 'record_type', $legacy[1] );
			$this->assertSame( array_slice( $header, 1 ), array_slice( $legacy, 2 ) );
		}
	}
}
