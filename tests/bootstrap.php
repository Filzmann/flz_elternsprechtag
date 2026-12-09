<?php
/**
 * PHPUnit-Bootstrap: lädt die vendored Shared-Libraries (lib/loader.php) und
 * die Plugin-Klassen ohne laufende WordPress-Instanz. Die WP-Funktionen, die
 * die Libraries beim Laden registrieren, werden als no-op-Stubs definiert.
 *
 * @package flz_elternsprechtag
 */

// Deprecations der Dev-Runtime (z. B. PHP 8.5) sollen das Laden der Klassen
// nicht als Testfehler werten; produktiv ist das Plugin ab PHP 8.1 freigegeben.
error_reporting( E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/tmp/' );
}

function register_activation_hook(): void {}
function register_deactivation_hook(): void {}
function add_action(): void {}
function add_filter(): void {}
function plugin_dir_path( string $file ): string {
	return dirname( $file ) . '/';
}
function plugin_dir_url( string $file ): string {
	return 'https://example.test/plugins/' . basename( dirname( $file ) ) . '/';
}
function plugins_url( string $path = '', string $plugin = '' ): string {
	$base = 'https://example.test/plugins/';
	if ( '' !== $plugin ) {
		$base .= basename( dirname( $plugin ) ) . '/';
	}
	return $base . ltrim( $path, '/' );
}

require_once dirname( __DIR__ ) . '/lib/loader.php';
require_once dirname( __DIR__ ) . '/classes/FlzEstAppointment.php';
