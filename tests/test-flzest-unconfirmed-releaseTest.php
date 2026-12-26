<?php

namespace {

	if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
		define( 'HOUR_IN_SECONDS', 3600 );
	}

	require_once dirname( __DIR__ ) . '/classes/FlzestParent.php';
	require_once dirname( __DIR__ ) . '/classes/FlzestSetting.php';
	require_once dirname( __DIR__ ) . '/includes/unconfirmed-booking-release.php';

	if ( ! function_exists( 'absint' ) ) {
		function absint( $value ) {
			return abs( (int) $value );
		}
	}
	if ( ! function_exists( 'sanitize_text_field' ) ) {
		function sanitize_text_field( $value ) {
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		}
	}

	use PHPUnit\Framework\TestCase;

	class UnconfirmedReleaseFakeWpdb {
		public string $prefix = 'wp_';
		public string $last_error = '';
		public array $setting_rows = array();

		public function prepare( $query, ...$args ) {
			if ( count( $args ) === 1 && is_array( $args[0] ) ) {
				$args = $args[0];
			}
			foreach ( $args as $arg ) {
				$query = preg_replace( '/%[sd]/', "'" . $arg . "'", (string) $query, 1 );
			}
			return $query;
		}

		public function get_results( $query ) {
			if ( str_contains( (string) $query, 'flzest_settings' )
				&& preg_match( "/name` = '([^']+)'/", (string) $query, $m ) ) {
				$rows = array();
				foreach ( $this->setting_rows as $row ) {
					if ( $row->name === $m[1] ) {
						$rows[] = $row;
					}
				}
				return $rows;
			}
			return array();
		}
		public function get_var( $query ) { return null; }
		public function get_row( $query ) { return null; }
		public function query( $sql ) { return 1; }
	}

	class FlzestUnconfirmedReleaseTest extends TestCase {

		private const NOW = 1800000000;

		protected function setUp(): void {
			parent::setUp();
			$fake = new UnconfirmedReleaseFakeWpdb();
			$fake->setting_rows = array(
				(object) array( 'id' => 1, 'name' => 'UnconfirmedBookingReleaseEnabled', 'value' => '1' ),
				(object) array( 'id' => 2, 'name' => 'UnconfirmedBookingReleaseHours', 'value' => '48' ),
				(object) array( 'id' => 3, 'name' => 'UnconfirmedBookingWarningHours', 'value' => '24' ),
			);
			$GLOBALS['wpdb'] = $fake;
		}

		protected function tearDown(): void {
			unset( $GLOBALS['wpdb'] );
			parent::tearDown();
		}

		private function appointment( array $overrides = array() ): \FlzestAppointment {
			$parent = new \FlzestParent( array(
				'id' => 5, 'name' => 'Eltern', 'firstName' => 'E', 'gender' => 'f',
				'email' => 'eltern@example.com', 'studentName' => 'Kind', 'studentClass' => '5a', 'gdprChecked' => 'yes',
			) );
			return new \FlzestAppointment( array_merge( array(
				'id' => 9,
				'parent' => $parent,
				'isConfirmed' => false,
				'confirmationExpiration' => self::NOW + 12 * HOUR_IN_SECONDS,
				'confirmationWarningSentAt' => 0,
			), $overrides ) );
		}

		public function test_release_hours_are_clamped(): void {
			$this->assertSame( 48, flzest_unconfirmed_booking_release_hours() );
			$this->assertSame( 24, flzest_unconfirmed_booking_warning_hours() );
		}

		public function test_should_warn_allow_and_deny(): void {
			// Allow: unbestätigt, noch keine Warnung, Ablauf innerhalb der Warnfrist.
			$this->assertTrue( flzest_unconfirmed_booking_should_warn( $this->appointment(), self::NOW ) );

			$deny = array(
				'bestätigt'        => array( 'isConfirmed' => true ),
				'Warnung schon gesendet' => array( 'confirmationWarningSentAt' => self::NOW - 10 ),
				'abgelaufen'       => array( 'confirmationExpiration' => self::NOW - 1 ),
				'Ablauf zu fern'    => array( 'confirmationExpiration' => self::NOW + 48 * HOUR_IN_SECONDS ),
				'kein Elternteil'  => array( 'parent' => null ),
			);
			foreach ( $deny as $label => $overrides ) {
				$this->assertFalse(
					flzest_unconfirmed_booking_should_warn( $this->appointment( $overrides ), self::NOW ),
					'Warnen fälschlich erlaubt: ' . $label
				);
			}
		}

		public function test_should_release_allow_and_deny(): void {
			$this->assertTrue( flzest_unconfirmed_booking_should_release(
				$this->appointment( array( 'confirmationExpiration' => self::NOW ) ),
				self::NOW
			) );
			$this->assertTrue( flzest_unconfirmed_booking_should_release(
				$this->appointment( array( 'confirmationExpiration' => self::NOW - 100 ) ),
				self::NOW
			) );

			$deny = array(
				'bestätigt'          => array( 'isConfirmed' => true ),
				'kein Ablauf gesetzt' => array( 'confirmationExpiration' => 0 ),
				'noch nicht fällig'  => array( 'confirmationExpiration' => self::NOW + 3600 ),
				'kein Elternteil'    => array( 'parent' => null ),
			);
			foreach ( $deny as $label => $overrides ) {
				$this->assertFalse(
					flzest_unconfirmed_booking_should_release( $this->appointment( $overrides ), self::NOW ),
					'Freigabe fälschlich erlaubt: ' . $label
				);
			}
		}
	}
}
