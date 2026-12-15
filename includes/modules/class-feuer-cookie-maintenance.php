<?php
/**
 * Feuer-Cookie 2.0 – Wartung: Admin-Dateien, Cache, Dateiprüfung.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Wartung und Sicherheit.
 */
final class Feuer_Cookie_Maintenance {

	const INTEGRITY_HOOK   = 'feuer_cookie_integrity_check';
	const INTEGRITY_RESULT = 'feuer_cookie_integrity_result';
	const CHECKSUM_FILE    = 'checksums.json';

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Maintenance|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Maintenance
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
		add_action('admin_enqueue_scripts', array($this, 'enqueue'), 20);
		add_action('admin_init', array($this, 'disable_emoji_images'));
		add_action('init', array($this, 'maybe_schedule'));
		add_action(self::INTEGRITY_HOOK, array($this, 'run_integrity'));
		add_action('admin_post_feuer_cookie_rollup_now', array($this, 'handle_rollup'));
		add_action('admin_post_feuer_cookie_flush_cache', array($this, 'handle_flush'));
		add_action('admin_post_feuer_cookie_integrity_now', array($this, 'handle_integrity'));
		add_action('admin_notices', array($this, 'integrity_notice'));
	}

	/**
	 * Ist die aktuelle Admin-Seite eine Feuer-Cookie-Seite?
	 *
	 * @return bool
	 */
	public static function is_plugin_screen() {
		$page = sanitize_key((string) wp_unslash($_GET['page'] ?? ''));
		return 0 === strpos($page, 'feuer-cookie');
	}

	/**
	 * Stile und Skript der 2.0-Seiten.
	 *
	 * @param string $hook Admin-Hook.
	 * @return void
	 */
	public function enqueue($hook) {
		if (false === strpos((string) $hook, 'feuer-cookie') && 'index.php' !== $hook && 'plugins.php' !== $hook) {
			return;
		}
		wp_enqueue_style('feuer-cookie-admin-v2', FEUER_COOKIE_URL . 'assets/css/admin-v2.css', array(), FEUER_COOKIE_VERSION);
		wp_enqueue_script('feuer-cookie-admin-v2', FEUER_COOKIE_URL . 'assets/js/admin-v2.js', array(), FEUER_COOKIE_VERSION, true);
		wp_localize_script('feuer-cookie-admin-v2', 'FeuerCookieAdminV2', array(
			'ajaxUrl'     => admin_url('admin-ajax.php'),
			'newsNonce'   => wp_create_nonce('feuer_cookie_news'),
			'scanNonce'   => wp_create_nonce('feuer_cookie_scan'),
			'homeUrl'     => home_url('/'),
		));
	}

	/**
	 * Auf Feuer-Cookie-Seiten Emojis nicht durch Bilder von s.w.org ersetzen:
	 * keine externe Anfrage und keine kaputten Bilder ohne Internetzugang.
	 *
	 * @return void
	 */
	public function disable_emoji_images() {
		if (self::is_plugin_screen()) {
			remove_action('admin_print_scripts', 'print_emoji_detection_script');
			remove_action('admin_print_styles', 'print_emoji_styles');
		}
	}

	/**
	 * Wöchentliche Dateiprüfung planen.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		if (! wp_next_scheduled(self::INTEGRITY_HOOK)) {
			wp_schedule_event(time() + DAY_IN_SECONDS, 'weekly', self::INTEGRITY_HOOK);
		}
	}

	/**
	 * Berichts-Cache leeren.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		update_option(Feuer_Cookie_Rollup::CACHE_VERSION, (int) get_option(Feuer_Cookie_Rollup::CACHE_VERSION, 0) + 1, false);
		delete_transient('feuer_cookie_today_' . Feuer_Cookie_Rollup::today());
	}

	/**
	 * Dateiprüfung gegen checksums.json aus dem Release.
	 *
	 * @return array<string,mixed>
	 */
	public function run_integrity() {
		if (empty(Feuer_Cookie_Options::value('integrity_check', 1)) && ! doing_action('admin_post_feuer_cookie_integrity_now')) {
			return array();
		}
		$file   = FEUER_COOKIE_PATH . self::CHECKSUM_FILE;
		$result = array('at' => current_time('mysql'), 'state' => 'unknown', 'changed' => array(), 'missing' => array(), 'extra' => array(), 'version' => FEUER_COOKIE_VERSION);
		if (! is_readable($file)) {
			$result['state'] = 'no_manifest';
			update_option(self::INTEGRITY_RESULT, $result, false);
			return $result;
		}
		$manifest = json_decode((string) file_get_contents($file), true); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$files    = is_array($manifest) ? (array) ($manifest['files'] ?? array()) : array();
		if (! $files || (string) ($manifest['version'] ?? '') !== FEUER_COOKIE_VERSION) {
			$result['state'] = 'no_manifest';
			update_option(self::INTEGRITY_RESULT, $result, false);
			return $result;
		}
		foreach ($files as $rel => $hash) {
			$rel  = ltrim(str_replace('\\', '/', (string) $rel), '/');
			if (false !== strpos($rel, '..')) {
				continue;
			}
			$path = FEUER_COOKIE_PATH . $rel;
			if (! is_file($path)) {
				$result['missing'][] = $rel;
			} elseif (! hash_equals((string) $hash, (string) hash_file('sha256', $path))) {
				$result['changed'][] = $rel;
			}
		}
		// Zusätzliche ausführbare Dateien sind verdächtig.
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(FEUER_COOKIE_PATH, FilesystemIterator::SKIP_DOTS));
		foreach ($iterator as $item) {
			$rel = ltrim(str_replace('\\', '/', substr((string) $item->getPathname(), strlen(FEUER_COOKIE_PATH))), '/');
			if (preg_match('/\.(php|phtml|phar|js)$/i', $rel) && ! isset($files[ $rel ])) {
				$result['extra'][] = $rel;
			}
		}
		$result['state'] = ($result['changed'] || $result['missing'] || $result['extra']) ? 'changed' : 'ok';
		update_option(self::INTEGRITY_RESULT, $result, false);
		return $result;
	}

	/**
	 * Hinweis im Admin bei veränderten Dateien.
	 *
	 * @return void
	 */
	public function integrity_notice() {
		if (! current_user_can('manage_options') || ! self::is_plugin_screen()) {
			return;
		}
		$result = (array) get_option(self::INTEGRITY_RESULT, array());
		if ('changed' !== ($result['state'] ?? '') || (string) ($result['version'] ?? '') !== FEUER_COOKIE_VERSION) {
			return;
		}
		echo '<div class="notice notice-error"><p><strong>Feuer-Cookie:</strong> Plugin-Dateien weichen vom Release ab (' . esc_html((string) (count($result['changed']) + count($result['missing']) + count($result['extra']))) . ' Dateien). <a href="' . esc_url(admin_url('admin.php?page=feuer-cookie-reports')) . '">Details ansehen</a>. Wenn Sie die Dateien nicht selbst geändert haben, installieren Sie das Plugin neu.</p></div>';
	}

	/**
	 * Status der Dateiprüfung.
	 *
	 * @return void
	 */
	public function render_integrity_status() {
		$r = (array) get_option(self::INTEGRITY_RESULT, array());
		if (! $r || (string) ($r['version'] ?? '') !== FEUER_COOKIE_VERSION) {
			echo '<p class="description">Noch nicht geprüft.</p>';
			return;
		}
		$labels = array('ok' => array('ok', 'Alle Dateien unverändert'), 'changed' => array('bad', 'Abweichungen gefunden'), 'no_manifest' => array('warn', 'Keine Prüfsummendatei (Entwicklungsversion)'), 'unknown' => array('warn', 'Unbekannt'));
		$l = $labels[ (string) $r['state'] ] ?? $labels['unknown'];
		echo '<p><span class="fc2-badge fc2-badge--' . esc_attr($l[0]) . '">' . esc_html($l[1]) . '</span> <span class="description">Stand ' . esc_html((string) $r['at']) . '</span></p>';
		foreach (array('changed' => 'Geändert', 'missing' => 'Fehlt', 'extra' => 'Zusätzlich') as $key => $label) {
			if (! empty($r[ $key ])) {
				echo '<p class="description">' . esc_html($label) . ': <span class="fc2-mono">' . esc_html(implode(', ', array_slice((array) $r[ $key ], 0, 15))) . '</span></p>';
			}
		}
	}

	/**
	 * Werkzeug-Schaltflächen.
	 *
	 * @return void
	 */
	public function render_tool_buttons() {
		foreach (array(
			'feuer_cookie_rollup_now'     => 'Tagessummen jetzt aktualisieren',
			'feuer_cookie_flush_cache'    => 'Berichts-Cache leeren',
			'feuer_cookie_integrity_now'  => 'Dateien jetzt prüfen',
		) as $action => $label) {
			echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
			wp_nonce_field($action);
			echo '<input type="hidden" name="action" value="' . esc_attr($action) . '"><button class="button">' . esc_html($label) . '</button></form>';
		}
	}

	/**
	 * Berechtigung und Nonce prüfen.
	 *
	 * @param string $action Aktion.
	 * @return void
	 */
	private function guard($action) {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer($action);
	}

	/**
	 * Zurück zur Berichtsseite.
	 *
	 * @param string $notice Hinweis.
	 * @return void
	 */
	private function back($notice) {
		wp_safe_redirect(add_query_arg(array('page' => 'feuer-cookie-reports', 'fc2_notice' => $notice), admin_url('admin.php')));
		exit;
	}

	/**
	 * Tagessummen sofort.
	 *
	 * @return void
	 */
	public function handle_rollup() {
		$this->guard('feuer_cookie_rollup_now');
		Feuer_Cookie_Rollup::instance()->ensure(400);
		self::flush_cache();
		$this->back('rollup_done');
	}

	/**
	 * Cache leeren.
	 *
	 * @return void
	 */
	public function handle_flush() {
		$this->guard('feuer_cookie_flush_cache');
		self::flush_cache();
		$this->back('cache_flushed');
	}

	/**
	 * Dateiprüfung sofort.
	 *
	 * @return void
	 */
	public function handle_integrity() {
		$this->guard('feuer_cookie_integrity_now');
		$this->run_integrity();
		$this->back('integrity_done');
	}
}
