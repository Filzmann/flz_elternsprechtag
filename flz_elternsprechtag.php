<?php
/*
Plugin Name: FLZ Elternsprechtag
Description: Schulunabhängige Terminverwaltung für Elternsprechtage mit synthetischen Demodaten
Version: 1.2.5
Author: Filzmann
License: GPLv2 or later
Text Domain: flz-elternsprechtag
Requires at least: 6.5
Requires PHP: 8.1
*/
namespace flzest;

defined( 'ABSPATH' ) || exit;

// Vendored Shared-Libraries (flzlib_db_objects, flzlib_ui_components) aus lib/ laden,
// sofern nicht bereits eine andere Kopie aktiv ist. Self-contained: kein
// Requires-Plugins-Header nötig, die Slugs werden nie im Verzeichnis freigegeben.
require_once __DIR__ . '/lib/loader.php';

const FLZEST_VERSION = '1.2.5';
const FLZEST_DB_VERSION = '2.7.0';
const FLZEST_MIN_DB_OBJECTS_VERSION = '2.1.0';
const FLZEST_MIN_UI_COMPONENTS_VERSION = '0.2.1-rc.3';

function flzest_dependencies_available(): bool {
	return defined( 'FLZLIB_DB_OBJECTS_VERSION' )
		&& version_compare( FLZLIB_DB_OBJECTS_VERSION, FLZEST_MIN_DB_OBJECTS_VERSION, '>=' )
		&& class_exists( 'flzlib_db_objects\\FlzlibDbObject' )
		&& defined( 'FLZLIB_UI_COMPONENTS_VERSION' )
		&& version_compare( FLZLIB_UI_COMPONENTS_VERSION, FLZEST_MIN_UI_COMPONENTS_VERSION, '>=' )
		&& function_exists( 'flzlib_ui' );
}

function flzest_dependency_notice(): void {
	echo '<div class="notice notice-error"><p>'
		. esc_html__( 'flz_elternsprechtag benötigt aktuelle, aktive Versionen von flzlib_db_objects und flzlib_ui_components.', 'flz-elternsprechtag' )
		. '</p></div>';
}

// Hinweis: Die Übersetzungsfunktion aus WP 4.6 wird bewusst nicht aufgerufen —
// für im wordpress.org-Directory gehostete Plugins lädt WordPress die
// Übersetzungen automatisch über den Plugin-Slug (Text Domain: flz-elternsprechtag).

function flzest_bootstrap(): bool {
	static $loaded = false;

	if ( $loaded ) {
		return true;
	}
	if ( ! flzest_dependencies_available() ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\\flzest_dependency_notice' );
		return false;
	}

	require_once plugin_dir_path( __FILE__ ) . 'error-handling.php';
	require_once plugin_dir_path( __FILE__ ) . 'classes/FlzEstWaitlist.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/waitlist.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/admin-tables.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/csv-contract.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/mail-templates.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/unconfirmed-booking-release.php';
	require_once plugin_dir_path( __FILE__ ) . 'activate-deactivate.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-flz-est-schema-migrator.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/privacy.php';
	require_once plugin_dir_path( __FILE__ ) . 'includes/rest.php';
	require_once plugin_dir_path( __FILE__ ) . 'backend/backend.php';
	require_once plugin_dir_path( __FILE__ ) . 'frontend/frontend.php';
	\FlzEstSchemaMigrator::maybe_upgrade();
	$loaded = true;

	return true;
}

function flzest_activate(): void {
	if ( ! flzest_bootstrap() ) {
		wp_die( esc_html__( 'Aktivierung abgebrochen: Erforderliche FLZ-Plugins fehlen oder sind zu alt.', 'flz-elternsprechtag' ) );
	}
	\flzest_elternsprechtag_activate();
}

function flzest_deactivate(): void {
	if ( flzest_bootstrap() ) {
		\flzest_elternsprechtag_deactivate();
	}
}

register_activation_hook( __FILE__, __NAMESPACE__ . '\\flzest_activate' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\flzest_deactivate' );
add_action( 'plugins_loaded', __NAMESPACE__ . '\\flzest_bootstrap', 20 );

if ( did_action( 'plugins_loaded' ) ) {
	flzest_bootstrap();
}
