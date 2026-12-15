<?php
/**
 * Plugin Name: Feuer-Cookie
 * Plugin URI: https://wdmin.com/
 * Description: Konfigurierbarer Cookie-Consent-Banner mit Dienst-Blocking, Diagnose und Datenschutzfunktionen für WordPress.
 * Version: 2.0.8
 * Author: Walter Färber
 * Author URI: https://wdmin.com
 * License: Proprietary - personal permission required
 * Copyright: 2026 Walter Färber, wdmin.com
 * Update URI: https://wdmin.com/
 * Text Domain: feuer-cookie
 * Requires at least: 7.1.5
 * Requires PHP: 8.3
 */

if (! defined('ABSPATH')) {
	exit;
}

define('FEUER_COOKIE_VERSION', '2.0.8');
define('FEUER_COOKIE_MIN_WP_VERSION', '7.1.5');
define('FEUER_COOKIE_MIN_PHP_VERSION', '8.3');
define('FEUER_COOKIE_FILE', __FILE__);
define('FEUER_COOKIE_PATH', plugin_dir_path(__FILE__));
define('FEUER_COOKIE_URL', plugin_dir_url(__FILE__));
define('FEUER_COOKIE_SLUG', 'feuer-cookie');
define('FEUER_COOKIE_HOME_URL', 'https://wdmin.com/');
define('FEUER_COOKIE_AUTHOR_URL', 'https://wdmin.com');
define('FEUER_COOKIE_AUTHOR', 'Walter Färber');
define('FEUER_COOKIE_UPDATE_CACHE_KEY', 'feuer_cookie_update_manifest');

require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-diagnostics.php';
require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-seo-audit.php';
require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-attribution.php';
require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-plugin.php';
require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-live-traffic.php';
require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-visitor-explorer.php';
require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-seo-tools.php';
require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-gsc.php';
require_once FEUER_COOKIE_PATH . 'includes/class-feuer-cookie-updater.php';
// 2.0.0: Zusatzmodule.
foreach (array('options', 'rollup', 'period', 'stats-dashboard', 'report-mail', 'indexing', 'maintenance', 'cache-compat', 'whats-new', 'consent-proof', 'cookie-scanner', 'admin-ui', 'sister-plugins', 'einsatzberichte') as $feuer_cookie_module) {
	require_once FEUER_COOKIE_PATH . 'includes/modules/class-feuer-cookie-' . $feuer_cookie_module . '.php';
}
unset($feuer_cookie_module);

register_activation_hook(FEUER_COOKIE_FILE, array('Feuer_Cookie_Plugin', 'activate'));
register_deactivation_hook(FEUER_COOKIE_FILE, array('Feuer_Cookie_Plugin', 'deactivate'));
register_deactivation_hook(FEUER_COOKIE_FILE, array('Feuer_Cookie_GSC', 'deactivate'));

Feuer_Cookie_Plugin::instance();
Feuer_Cookie_Live_Traffic::instance();
add_action('admin_enqueue_scripts', array(new Feuer_Cookie_Visitor_Explorer(), 'enqueue_admin_assets'));
new Feuer_Cookie_SEO_Tools();
Feuer_Cookie_GSC::instance();
new Feuer_Cookie_Updater(FEUER_COOKIE_FILE);
Feuer_Cookie_Rollup::instance();
Feuer_Cookie_Stats_Dashboard::instance();
Feuer_Cookie_Report_Mail::instance();
Feuer_Cookie_Indexing::instance();
Feuer_Cookie_Maintenance::instance();
Feuer_Cookie_Cache_Compat::instance();
Feuer_Cookie_Whats_New::instance();
Feuer_Cookie_Consent_Proof::instance();
Feuer_Cookie_Cookie_Scanner::instance();
Feuer_Cookie_Admin_Ui::instance();
Feuer_Cookie_Sister_Plugins::instance();
register_deactivation_hook(FEUER_COOKIE_FILE, 'feuer_cookie_v2_deactivate');

if (! function_exists('feuer_cookie_v2_deactivate')) {
	/**
	 * 2.0.0: Geplante Aufgaben der Zusatzmodule entfernen.
	 *
	 * @return void
	 */
	function feuer_cookie_v2_deactivate() {
		foreach (array('feuer_cookie_rollup_daily', 'feuer_cookie_report_tick', 'feuer_cookie_integrity_check', 'feuer_cookie_indexnow_send') as $hook) {
			wp_clear_scheduled_hook($hook);
		}
	}
}

if (! function_exists('feuer_cookie_header_macro')) {
	/**
	 * Gibt das Feuer-Cookie-Header-Makro für Theme-Dateien aus.
	 *
	 * @return void
	 */
	function feuer_cookie_header_macro() {
		echo Feuer_Cookie_Plugin::instance()->get_template_macro_markup('header'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

if (! function_exists('feuer_cookie_footer_macro')) {
	/**
	 * Gibt das Feuer-Cookie-Footer-Makro für Theme-Dateien aus.
	 *
	 * @return void
	 */
	function feuer_cookie_footer_macro() {
		echo Feuer_Cookie_Plugin::instance()->get_template_macro_markup('footer'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}

if (! function_exists('feuer_cookie_has_category_consent')) {
	/**
	 * Prüft die Einwilligung für eine Consent-Kategorie.
	 *
	 * @param string $category Kategorie-Slug.
	 * @return bool
	 */
	function feuer_cookie_has_category_consent($category) {
		return Feuer_Cookie_Plugin::instance()->has_category_consent((string) $category);
	}
}

if (! function_exists('feuer_cookie_has_vendor_consent')) {
	/**
	 * Prüft die Einwilligung für einen konkreten Empfänger.
	 *
	 * @param string $vendor Vendor-Slug.
	 * @return bool
	 */
	function feuer_cookie_has_vendor_consent($vendor) {
		return Feuer_Cookie_Plugin::instance()->has_vendor_consent((string) $vendor);
	}
}

if (! function_exists('feuer_cookie_get_privacy_url')) {
	/**
	 * 2.0.8: Datenschutz-Link aus den Einstellungen, auch für Schwester-Plugins.
	 *
	 * @return string
	 */
	function feuer_cookie_get_privacy_url() {
		return esc_url_raw((string) (Feuer_Cookie_Plugin::instance()->get_settings()['privacy_url'] ?? ''));
	}
}

if (! function_exists('ff_cookie_has_consent')) {
	/**
	 * Backward-compatible helper for service-based consent checks.
	 *
	 * @param string $service_id Service identifier.
	 * @return bool
	 */
	function ff_cookie_has_consent($service_id) {
		return Feuer_Cookie_Plugin::instance()->has_service_consent((string) $service_id);
	}
}

if (! function_exists('feuer_cookie_get_consent_report')) {
	/**
	 * Return aggregated consent metrics without exposing visitor-level data.
	 *
	 * @param string $service_id Service identifier.
	 * @param int    $days       Number of completed/current days to include.
	 * @return array<string,int|string|bool>
	 */
	function feuer_cookie_get_consent_report($service_id, $days = 30) {
		return Feuer_Cookie_Plugin::instance()->get_consent_report((string) $service_id, (int) $days);
	}
}

if (! function_exists('feuer_cookie_render_service_gate')) {
	/**
	 * Render content only after consent for a specific service.
	 *
	 * @param string $service_id Service identifier.
	 * @param string $content    Protected markup.
	 * @param array  $args       Optional placeholder arguments.
	 * @return string
	 */
	function feuer_cookie_render_service_gate($service_id, $content = '', $args = array()) {
		return Feuer_Cookie_Plugin::instance()->render_service_gate((string) $service_id, (string) $content, (array) $args);
	}
}
