<?php

namespace {

	require_once dirname( __DIR__ ) . '/includes/time-slots.php';
	require_once dirname( __DIR__ ) . '/includes/admin-tables.php';

	use PHPUnit\Framework\TestCase;

	class FlzestTimeSlotsTest extends TestCase {

		private \DateTimeZone $berlin;

		protected function setUp(): void {
			parent::setUp();
			$this->berlin = new \DateTimeZone( 'Europe/Berlin' );
		}

		public function test_local_timestamp_uses_given_timezone(): void {
			$expected = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', '2027-03-15 16:00', $this->berlin )->getTimestamp();
			$this->assertSame( $expected, flzest_local_appointment_timestamp( '15.03.2027', '16:00', $this->berlin ) );
		}

		public function test_local_timestamp_denies_invalid_date_and_time(): void {
			$cases = array(
				array( '32.13.2027', '16:00' ),
				array( '15.03.2027', '25:00' ),
				array( '2027-03-15', '16:00' ),
				// Nicht gepolstert (d.m. statt dd.mm.) wird vom strikten Parser abgelehnt.
				array( '15.3.27', '16:00' ),
			);
			foreach ( $cases as $case ) {
				try {
					flzest_local_appointment_timestamp( $case[0], $case[1], $this->berlin );
					$this->fail( 'Ungültige Eingabe akzeptiert: ' . implode( ' ', $case ) );
				} catch ( \UnexpectedValueException $e ) {
					$this->assertInstanceOf( \UnexpectedValueException::class, $e );
				}
			}
		}

		public function test_local_timestamp_denies_dst_ambiguous_time(): void {
			// 27.10.2024 02:30 existiert in Europe/Berlin zweimal (Sommerzeit-Ende).
			$this->expectException( \UnexpectedValueException::class );
			flzest_local_appointment_timestamp( '27.10.2024', '02:30', $this->berlin );
		}

		public function test_is_future_parents_day(): void {
			$now = new \DateTimeImmutable( '2026-12-27 12:00', $this->berlin );
			$this->assertTrue( flzest_is_future_parents_day( '15.03.2027', $now, $this->berlin ) );
			$this->assertTrue( flzest_is_future_parents_day( '28.12.26', $now, $this->berlin ) );
			$this->assertFalse( flzest_is_future_parents_day( '27.12.2026', $now, $this->berlin ) );
			$this->assertFalse( flzest_is_future_parents_day( '01.01.2020', $now, $this->berlin ) );
			$this->assertFalse( flzest_is_future_parents_day( 'kaputt', $now, $this->berlin ) );
		}

		public function test_build_slots_allow(): void {
			$slots = flzest_build_appointment_slots( '15.03.2027', '16:00', '17:00', 20, $this->berlin );
			$this->assertCount( 3, $slots );
			$start = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', '2027-03-15 16:00', $this->berlin )->getTimestamp();
			$this->assertSame( $start, $slots[0]['start'] );
			$this->assertSame( $start + 1200, $slots[0]['end'] );
			$this->assertSame( $start + 2400, $slots[2]['start'] );
		}

		public function test_build_slots_denies_invalid_configuration(): void {
			foreach ( array(
				array( '15.03.2027', '16:00', '17:00', 4 ),    // Slot zu kurz
				array( '15.03.2027', '16:00', '17:00', 121 ),  // Slot zu lang
				array( '15.03.2027', '17:00', '16:00', 20 ),   // Ende vor Beginn
				array( '15.03.2027', '16:00', '16:10', 20 ),   // Fenster kürzer als Slot
			) as $case ) {
				try {
					flzest_build_appointment_slots( $case[0], $case[1], $case[2], $case[3], $this->berlin );
					$this->fail( 'Ungültige Slot-Konfiguration akzeptiert: ' . implode( ' ', $case ) );
				} catch ( \UnexpectedValueException $e ) {
					$this->assertInstanceOf( \UnexpectedValueException::class, $e );
				}
			}
		}
	}

	class FlzestAdminTablesTest extends TestCase {

		public function test_search_matches_case_insensitive_substring(): void {
			$this->assertTrue( flzest_admin_table_matches_search( 'muster', array( 'Mustermann', 'x' ) ) );
			$this->assertTrue( flzest_admin_table_matches_search( '', array( 'egal' ) ) );
			$this->assertFalse( flzest_admin_table_matches_search( 'fehlt', array( 'Mustermann', null, 5 ) ) );
		}

		public function test_confirmation_filter_normalizes(): void {
			$this->assertSame( 'all', flzest_admin_table_confirmation_filter( 'all' ) );
			$this->assertSame( 'confirmed', flzest_admin_table_confirmation_filter( 'confirmed' ) );
			$this->assertSame( 'unconfirmed', flzest_admin_table_confirmation_filter( 'unconfirmed' ) );
			$this->assertSame( 'all', flzest_admin_table_confirmation_filter( 'DROP TABLE' ) );
			$this->assertSame( 'all', flzest_admin_table_confirmation_filter( '' ) );
		}

		public function test_confirmation_filter_match_matrix(): void {
			$this->assertTrue( flzest_admin_table_matches_confirmation_filter( 'confirmed', true, true ) );
			$this->assertFalse( flzest_admin_table_matches_confirmation_filter( 'confirmed', true, false ) );
			$this->assertFalse( flzest_admin_table_matches_confirmation_filter( 'confirmed', false, false ) );
			$this->assertTrue( flzest_admin_table_matches_confirmation_filter( 'unconfirmed', true, false ) );
			$this->assertFalse( flzest_admin_table_matches_confirmation_filter( 'unconfirmed', true, true ) );
			// Freie Termine haben keinen Bestätigungsstatus.
			$this->assertFalse( flzest_admin_table_matches_confirmation_filter( 'unconfirmed', false, false ) );
			$this->assertTrue( flzest_admin_table_matches_confirmation_filter( 'all', false, false ) );
		}
	}
}
