<?php
/**
 * Feuer-Cookie 2.0 – Kompatibilität mit Seiten-Cache und CDN.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * Banner und Einstellungsbutton sind schon seit 1.27 cache-sicher: Das HTML
 * ist für alle gleich, der Zustand kommt per ungecachtem AJAX. Externe
 * Inhalte (YouTube, Karten …) werden aber serverseitig erst nach Einwilligung
 * freigegeben. Würde ein Seiten-Cache eine solche freigegebene Seite speichern,
 * bekämen auch Besucher ohne Einwilligung die externen Inhalte. Deshalb werden
 * Antworten für Besucher mit Einwilligungs-Cookie nicht gecacht; gecacht wird
 * nur die gesperrte Standardfassung.
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Cache-Kompatibilität.
 */
final class Feuer_Cookie_Cache_Compat {

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Cache_Compat|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Cache_Compat
	 */
	public static function instance() {
		if (null === self::$instance) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		add_action('template_redirect', array($this, 'maybe_disable_page_cache'), 1);
		add_filter('rocket_cache_reject_cookies', array($this, 'wp_rocket_reject_cookies'));
		add_action('admin_init', array($this, 'maybe_refresh_wp_rocket'));
	}

	/**
	 * Aktiv?
	 *
	 * @return bool
	 */
	private function enabled() {
		return ! empty(Feuer_Cookie_Options::value('cache_compat', 1));
	}

	/**
	 * Name des Einwilligungs-Cookies.
	 *
	 * @return string
	 */
	public function consent_cookie() {
		return Feuer_Cookie_Plugin::instance()->get_cookie_name('consent');
	}

	/**
	 * Besucher mit Einwilligung: Seite nicht cachen.
	 *
	 * @return void
	 */
	public function maybe_disable_page_cache() {
		if (! $this->enabled() || is_admin() || ! isset($_COOKIE[ $this->consent_cookie() ])) {
			return;
		}
		if (! defined('DONOTCACHEPAGE')) {
			define('DONOTCACHEPAGE', true); // WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache u. a.
		}
		do_action('litespeed_control_set_nocache', 'Feuer-Cookie: Seite mit Einwilligung'); // LiteSpeed Cache.
		if (! headers_sent()) {
			header('Cache-Control: private, no-cache, max-age=0');
			header('X-LiteSpeed-Cache-Control: no-cache');
		}
	}

	/**
	 * WP Rocket: Seiten mit Einwilligungs-Cookie nie aus dem Cache liefern.
	 *
	 * @param array<int,string> $cookies Cookies.
	 * @return array<int,string>
	 */
	public function wp_rocket_reject_cookies($cookies) {
		if ($this->enabled()) {
			$cookies[] = $this->consent_cookie();
		}
		return array_values(array_unique((array) $cookies));
	}

	/**
	 * WP Rocket schreibt Cookie-Regeln in seine Konfiguration; nach einer
	 * Änderung einmal neu erzeugen.
	 *
	 * @return void
	 */
	public function maybe_refresh_wp_rocket() {
		if (! function_exists('rocket_generate_config_file') || ! current_user_can('manage_options')) {
			return;
		}
		$state = ($this->enabled() ? '1' : '0') . '|' . $this->consent_cookie() . '|' . FEUER_COOKIE_VERSION;
		if (get_option('feuer_cookie_rocket_state') !== $state) {
			rocket_generate_config_file();
			if (function_exists('rocket_clean_domain')) {
				rocket_clean_domain();
			}
			update_option('feuer_cookie_rocket_state', $state, false);
		}
	}

	/**
	 * Erkannte Cache-Lösungen.
	 *
	 * @return array<int,string>
	 */
	public function detected() {
		$found = array();
		if (defined('WP_ROCKET_VERSION')) {
			$found[] = 'WP Rocket';
		}
		if (defined('LSCWP_V')) {
			$found[] = 'LiteSpeed Cache';
		}
		if (defined('W3TC')) {
			$found[] = 'W3 Total Cache';
		}
		if (defined('WPCACHEHOME')) {
			$found[] = 'WP Super Cache';
		}
		if (class_exists('WpFastestCache')) {
			$found[] = 'WP Fastest Cache';
		}
		if (defined('CLOUDFLARE_PLUGIN_DIR') || ! empty($_SERVER['HTTP_CF_RAY'])) {
			$found[] = 'Cloudflare';
		}
		return $found;
	}

	/**
	 * Statusanzeige.
	 *
	 * @return void
	 */
	public function render_status() {
		$found = $this->detected();
		echo '<p class="description">Erkannt: ' . esc_html($found ? implode(', ', $found) : 'kein bekanntes Cache-Plugin') . '. Cookie: <code>' . esc_html($this->consent_cookie()) . '</code></p>';
		if (in_array('Cloudflare', $found, true)) {
			echo '<p class="description">Cloudflare: HTML wird standardmäßig nicht gecacht. Bei APO oder einer Regel „Cache Everything“ eine Ausnahme für das Cookie <code>' . esc_html($this->consent_cookie()) . '</code> anlegen (Cache-Regel „Bypass cache on cookie“).</p>';
		}
		echo '<p class="description">Banner und Button laden ihren Zustand per AJAX und sind immer cache-sicher. Diese Option schützt zusätzlich serverseitig freigegebene externe Inhalte.</p>';
	}
}
