<?php
// Test-Stubs für die Shared-Lib-Delegates (in Produktion lädt lib/loader.php die echten flzlib-Implementierungen).
if (!function_exists('flzlib_log_error')) {
	function flzlib_log_error(Throwable $e, string $slug, string $ctx): void {
		if (class_exists('flzlib_db_objects\\FlzlibDbObjectsException')) {
			flzlib_db_objects\FlzlibDbObjectsException::log_error($e, $slug, $ctx);
		}
	}
}
if (!function_exists('flzlib_operation_error')) {
	function flzlib_operation_error(Throwable $e, string $op, string $slug): Throwable {
		if (class_exists('flzlib_db_objects\\FlzlibDbObjectsException') && method_exists('flzlib_db_objects\\FlzlibDbObjectsException', 'operation')) {
			return flzlib_db_objects\FlzlibDbObjectsException::operation($op, 'Plugin ' . $slug, $e);
		}
		return $e;
	}
}
if (!function_exists('flzlib_dependencies_available')) {
	function flzlib_dependencies_available(string $min_db, string $min_ui): bool {
		return defined('FLZLIB_DB_OBJECTS_VERSION')
			&& version_compare(FLZLIB_DB_OBJECTS_VERSION, $min_db, '>=')
			&& class_exists('flzlib_db_objects\\FlzlibDbObject')
			&& defined('FLZLIB_UI_COMPONENTS_VERSION')
			&& version_compare(FLZLIB_UI_COMPONENTS_VERSION, $min_ui, '>=')
			&& function_exists('flzlib_ui');
	}
}
if (!function_exists('flzlib_clamp_int')) { function flzlib_clamp_int(int $v, int $min, int $max): int { return max($min, min($max, $v)); } }
if (!function_exists('flzlib_clamped_int_option')) { function flzlib_clamped_int_option(string $o, int $d, int $min, int $max): int { return flzlib_clamp_int(absint(get_option($o, $d)), $min, $max); } }
if (!function_exists('flzlib_ui_assert_admin_request')) { function flzlib_ui_assert_admin_request(string $cap, string $td, string $nonce): void { if (!current_user_can($cap)) { wp_die('Keine Berechtigung.'); } $m = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : ''; if ('post' === $m) { check_admin_referer($nonce); } } }
if (!function_exists('flzlib_ui_assert_csv_export_request')) { function flzlib_ui_assert_csv_export_request(string $cap, string $td, string $nonce): void { if (!current_user_can($cap)) { wp_die('Keine Berechtigung.'); } check_admin_referer($nonce); } }
if (!function_exists('flzlib_ui_render_admin_error')) {
	function flzlib_ui_render_admin_error(Throwable $e, string $slug, string $ctx, string $td): void {
		flzlib_log_error($e, $slug, $ctx);
		$msg = 'Die Daten konnten nicht verarbeitet werden. Details stehen im Serverprotokoll.';
		$flzlib_msg = function_exists('esc_html__') ? esc_html__($msg, $td) : $msg;
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Test-Stub: esc_html() ist je nach Test nicht definiert.
		echo '<div class="notice notice-error"><p>' . (function_exists('esc_html') ? esc_html($flzlib_msg) : htmlspecialchars($flzlib_msg, ENT_QUOTES)) . '</p></div>';
	}
}
