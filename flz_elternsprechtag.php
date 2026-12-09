<?php
/*
Plugin Name: FLZ Elternsprechtag
Description: Schulunabhängige Terminverwaltung für Elternsprechtage mit synthetischen Demodaten
Version: 1.2.1
Author: Filzmann
License: GPLv2 or later
Text Domain: flz-elternsprechtag
Requires at least: 6.5
Requires PHP: 8.1
*/
namespace flz_est;

defined( 'ABSPATH' ) || exit;

// Vendored Shared-Libraries (flz_db_objects, flz_ui_components) aus lib/ laden,
// sofern nicht bereits eine andere Kopie aktiv ist. Self-contained: kein
// Requires-Plugins-Header nötig, die Slugs werden nie im Verzeichnis freigegeben.
require_once __DIR__ . '/lib/loader.php';

const FLZ_EST_VERSION = '1.2.1';
const FLZ_EST_DB_VERSION = '2.7.0';
const FLZ_EST_MIN_DB_OBJECTS_VERSION = '2.1.0';
const FLZ_EST_MIN_UI_COMPONENTS_VERSION = '0.2.1-rc.3';

function flz_est_dependencies_available(): bool {
	return defined( 'FLZ_DB_OBJECTS_VERSION' )
		&& version_compare( FLZ_DB_OBJECTS_VERSION, FLZ_EST_MIN_DB_OBJECTS_VERSION, '>=' )
		&& class_exists( 'flz_db_objects\\FlzDbObject' )
		&& defined( 'FLZ_UI_COMPONENTS_VERSION' )
		&& version_compare( FLZ_UI_COMPONENTS_VERSION, FLZ_EST_MIN_UI_COMPONENTS_VERSION, '>=' )
		&& function_exists( 'flz_ui' );
}

function flz_est_dependency_notice(): void {
	echo '<div class="notice notice-error"><p>'
		. esc_html__( 'flz_elternsprechtag benötigt aktuelle, aktive Versionen von flz_db_objects und flz_ui_components.', 'flz-elternsprechtag' )
		. '</p></div>';
}

function flz_est_load_textdomain(): void {
	load_plugin_textdomain( 'flz-elternsprechtag', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', __NAMESPACE__ . '\\flz_est_load_textdomain', 1 );

function flz_est_bootstrap(): bool {
	static $loaded = false;

	if ( $loaded ) {
		return true;
	}
	if ( ! flz_est_dependencies_available() ) {
		add_action( 'admin_notices', __NAMESPACE__ . '\\flz_est_dependency_notice' );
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

function flz_est_activate(): void {
	if ( ! flz_est_bootstrap() ) {
		wp_die( esc_html__( 'Aktivierung abgebrochen: Erforderliche FLZ-Plugins fehlen oder sind zu alt.', 'flz-elternsprechtag' ) );
	}
	\flz_est_elternsprechtag_activate();
}

function flz_est_deactivate(): void {
	if ( flz_est_bootstrap() ) {
		\flz_est_elternsprechtag_deactivate();
	}
}

register_activation_hook( __FILE__, __NAMESPACE__ . '\\flz_est_activate' );
register_deactivation_hook( __FILE__, __NAMESPACE__ . '\\flz_est_deactivate' );
add_action( 'plugins_loaded', __NAMESPACE__ . '\\flz_est_bootstrap', 20 );

if ( did_action( 'plugins_loaded' ) ) {
	flz_est_bootstrap();
}
