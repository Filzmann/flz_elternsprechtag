<?php

namespace {

	require_once dirname( __DIR__ ) . '/includes/csv-contract.php';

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

	use PHPUnit\Framework\TestCase;

	class FlzestCsvContractTest extends TestCase {

		private const UUID = '123e4567-e89b-42d3-a456-426614174000';

		private function teacher_rows( array $data_rows ): array {
			return array_merge( array( flzest_teacher_csv_header() ), $data_rows );
		}

		public function test_csv_cell_strips_formula_prefix_only_when_quoted(): void {
			// Führendes Hochkomma wird entfernt, das Formelzeichen bleibt als Text stehen.
			$this->assertSame( '=cmd', flzest_csv_cell( "'=cmd" ) );
			$this->assertSame( '+cmd', flzest_csv_cell( "'+cmd" ) );
			$this->assertSame( '-cmd', flzest_csv_cell( "'-cmd" ) );
			$this->assertSame( '@cmd', flzest_csv_cell( "'@cmd" ) );
			// Ungequotete Formel bleibt erhalten (reiner Text, kein Prefix-Diebstahl).
			$this->assertSame( '=cmd', flzest_csv_cell( '=cmd' ) );
			$this->assertSame( "'normal", flzest_csv_cell( "'normal" ) );
			$this->assertSame( 'wert', flzest_csv_cell( '  wert  ' ) );
		}

		public function test_assert_csv_header_accepts_exact_and_bom(): void {
			flzest_assert_csv_header( flzest_teacher_csv_header(), flzest_teacher_csv_header() );
			$bom = flzest_teacher_csv_header();
			$bom[0] = "\xEF\xBB\xBF" . $bom[0];
			flzest_assert_csv_header( $bom, flzest_teacher_csv_header() );
			$this->assertTrue( true );
		}

		public function test_assert_csv_header_rejects_mismatch(): void {
			$this->expectException( \UnexpectedValueException::class );
			flzest_assert_csv_header( array( 'falsch' ), flzest_teacher_csv_header() );
		}

		public function test_metadata_offset_detects_all_three_contracts(): void {
			$current = flzest_teacher_csv_header();
			$legacy  = flzest_legacy_teacher_csv_header();
			$this->assertSame( 1, flzest_csv_metadata_offset( $current, $current, $legacy ) );
			$this->assertSame( 0, flzest_csv_metadata_offset( array_slice( $current, 1 ), $current, $legacy ) );
			$this->assertSame( 2, flzest_csv_metadata_offset( $legacy, $current, $legacy ) );
		}

		public function test_metadata_offset_rejects_garbage_header(): void {
			$this->expectException( \UnexpectedValueException::class );
			flzest_csv_metadata_offset( array( 'a', 'b' ), flzest_teacher_csv_header(), flzest_legacy_teacher_csv_header() );
		}

		public function test_record_uuid_validation(): void {
			$this->assertSame( '', flzest_csv_record_uuid( array( 'x' ), 0, 2 ) );
			$this->assertSame( self::UUID, flzest_csv_record_uuid( array( strtoupper( self::UUID ) ), 1, 2 ) );
			$this->expectException( \UnexpectedValueException::class );
			flzest_csv_record_uuid( array( 'not-a-uuid' ), 1, 2 );
		}

		public function test_parse_teacher_csv_happy_path_current_contract(): void {
			$rows = $this->teacher_rows( array(
				array( self::UUID, 'f', 'Mustermann', ' Erika ', 'ERIKA@Example.COM' ),
			) );
			$result = flzest_parse_teacher_csv( $rows );
			$this->assertCount( 1, $result );
			$this->assertSame( self::UUID, $result[0]['record_uuid'] );
			$this->assertSame( 'f', $result[0]['gender'] );
			$this->assertSame( 'Mustermann', $result[0]['name'] );
			$this->assertSame( 'Erika', $result[0]['firstName'] );
			$this->assertSame( 'erika@example.com', $result[0]['email'] );
		}

		public function test_parse_teacher_csv_accepts_legacy_contract(): void {
			$rows = array_merge(
				array( flzest_legacy_teacher_csv_header() ),
				array( array( '1', 'teacher', 'm', 'Muster', 'Max', 'max@example.com' ) )
			);
			$result = flzest_parse_teacher_csv( $rows );
			$this->assertSame( '', $result[0]['record_uuid'] );
			$this->assertSame( 'max@example.com', $result[0]['email'] );
		}

		public function test_parse_teacher_csv_denies_invalid_rows(): void {
			$base = array( self::UUID, 'f', 'Mustermann', 'Erika', 'erika@example.com' );

			$cases = array(
				'Spaltenzahl'   => array( array( self::UUID, 'f', 'Mustermann' ) ),
				'Geschlecht'    => array( array( self::UUID, 'x', 'Mustermann', 'Erika', 'erika@example.com' ) ),
				'Nachname leer' => array( array( self::UUID, 'f', ' ', 'Erika', 'erika@example.com' ) ),
				'E-Mail kaputt' => array( array( self::UUID, 'f', 'Mustermann', 'Erika', 'keine-mail' ) ),
				'doppelte ID'   => array( $base, $base ),
				'doppelte Mail' => array( $base, array( self::UUID, 'f', 'Zwei', 'Zwo', 'erika@example.com' ) ),
			);
			foreach ( $cases as $label => $data_rows ) {
				try {
					flzest_parse_teacher_csv( $this->teacher_rows( $data_rows ) );
					$this->fail( 'Kein Fehler bei: ' . $label );
				} catch ( \UnexpectedValueException $e ) {
					$this->assertStringContainsString( 'CSV', $e->getMessage() );
				}
			}
		}

		public function test_parse_teacher_csv_denies_legacy_wrong_version_or_type(): void {
			$header = flzest_legacy_teacher_csv_header();
			try {
				flzest_parse_teacher_csv( array( $header, array( '2', 'teacher', 'm', 'Muster', 'Max', 'max@example.com' ) ) );
				$this->fail( 'Falsche Format-Version akzeptiert.' );
			} catch ( \UnexpectedValueException $e ) {
				$this->assertStringContainsString( 'Format-Version', $e->getMessage() );
			}
			try {
				flzest_parse_teacher_csv( array( $header, array( '1', 'parent', 'm', 'Muster', 'Max', 'max@example.com' ) ) );
				$this->fail( 'Falscher Datensatztyp akzeptiert.' );
			} catch ( \UnexpectedValueException $e ) {
				$this->assertStringContainsString( 'Datensatztyp', $e->getMessage() );
			}
		}

		private function appointment_row( array $overrides = array() ): array {
			return array_replace( array(
				self::UUID,
				'lehrer@example.com',
				'1800000000',
				'1800001200',
				'f', 'Eltern', 'Elternteil', 'eltern@example.com',
				'Kind', '5a', 'yes', '1',
			), $overrides );
		}

		private function appointment_rows( array $data_rows ): array {
			return array_merge( array( flzest_appointment_csv_header() ), $data_rows );
		}

		public function test_parse_appointment_csv_booked_confirmed(): void {
			$result = flzest_parse_appointment_csv( $this->appointment_rows( array( $this->appointment_row() ) ) );
			$this->assertTrue( $result[0]['booked'] );
			$this->assertTrue( $result[0]['confirmed'] );
			$this->assertSame( 1800000000, $result[0]['start'] );
			$this->assertSame( 'eltern@example.com', $result[0]['parent']['email'] );
		}

		public function test_parse_appointment_csv_free_unconfirmed(): void {
			$row = $this->appointment_row( array(
				4 => '', 5 => '', 6 => '', 7 => '', 8 => '', 9 => '', 10 => '', 11 => '0',
			) );
			$result = flzest_parse_appointment_csv( $this->appointment_rows( array( $row ) ) );
			$this->assertFalse( $result[0]['booked'] );
			$this->assertFalse( $result[0]['confirmed'] );
			$this->assertNull( $result[0]['parent'] );
		}

		public function test_parse_appointment_csv_denies_invalid_rows(): void {
			$cases = array(
				'Ende vor Beginn'      => array( $this->appointment_row( array( 2 => '1800000000', 3 => '1799999999' ) ) ),
				'Zeitstempel kaputt'   => array( $this->appointment_row( array( 2 => 'morgen' ) ) ),
				'Termin doppelt'       => array( $this->appointment_row(), $this->appointment_row( array( 0 => '123e4567-e89b-42d3-a456-426614174001' ) ) ),
				'Bestätigt-Feld kaputt' => array( $this->appointment_row( array( 11 => '2' ) ) ),
				'frei aber bestätigt'  => array( $this->appointment_row( array( 4 => '', 5 => '', 6 => '', 7 => '', 8 => '', 9 => '', 10 => '', 11 => '1' ) ) ),
				'DSGVO nicht yes'      => array( $this->appointment_row( array( 10 => 'no' ) ) ),
				'Elternname fehlt'     => array( $this->appointment_row( array( 5 => '' ) ) ),
				'Schülername fehlt'    => array( $this->appointment_row( array( 8 => '' ) ) ),
			);
			foreach ( $cases as $label => $data_rows ) {
				try {
					flzest_parse_appointment_csv( $this->appointment_rows( $data_rows ) );
					$this->fail( 'Kein Fehler bei: ' . $label );
				} catch ( \UnexpectedValueException $e ) {
					$this->assertStringContainsString( 'CSV', $e->getMessage() );
				}
			}
		}

		public function test_parse_appointment_csv_denies_empty_input(): void {
			$this->expectException( \UnexpectedValueException::class );
			flzest_parse_appointment_csv( array() );
		}
	}
}
