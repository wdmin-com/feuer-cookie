<?php
/**
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 */
/**
 * Consent-based live traffic and safe link-navigation reporting.
 * All visitor actions require an explicit local-statistics opt-in.
 */
if (! defined('ABSPATH')) { exit; }

final class Feuer_Cookie_Live_Traffic {
	private static ?self $instance = null;
	private string $table;
	private Feuer_Cookie_Plugin $plugin;

	public static function instance(): self {
		if (null === self::$instance) { self::$instance = new self(); }
		return self::$instance;
	}

	private function __construct() {
		global $wpdb;
		$this->table = $wpdb->prefix . 'feu-cookie_events';
		$this->plugin = Feuer_Cookie_Plugin::instance();
		add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
		add_action('wp_ajax_feuer_cookie_live_event', array($this, 'receive_event'));
		add_action('wp_ajax_nopriv_feuer_cookie_live_event', array($this, 'receive_event'));
		add_action('wp_ajax_feuer_cookie_live_snapshot', array($this, 'snapshot_ajax'));
		add_action('wp_ajax_feuer_cookie_live_timeline', array($this, 'timeline_ajax'));
	}

	private function sql_table(): string { return '`' . str_replace('`', '``', $this->table) . '`'; }

	/** Store only aggregate-safe, normalized paths/hostnames, never URL parameters. */
	public function receive_event(): void {
		if (! $this->plugin->live_request_allowed()) {
			wp_send_json_error(array('message' => 'Ungültige Herkunft.'), 403);
		}
		$session = $this->plugin->live_consented_session();
		if (! $session) { wp_send_json_success(array('recorded' => false, 'reason' => 'consent_required')); }
		$kind = sanitize_key((string) wp_unslash($_POST['kind'] ?? ''));
		if (! in_array($kind, array('heartbeat', 'link_click'), true)) {
			wp_send_json_error(array('message' => 'Ungültiges Ereignis.'), 400);
		}
		$raw = wp_unslash($_POST['page_url'] ?? '');
		$path = $this->plugin->live_safe_page(is_string($raw) ? $raw : '');
		if (! $path) { wp_send_json_error(array('message' => 'Kein öffentlicher Pfad.'), 400); }

		global $wpdb;
		$table = $this->sql_table();
		$since = wp_date('Y-m-d H:i:s', time() - 90);
		// Hard cap expensive event volumes from open tabs. Session token is already a
		// consented, 30-minute pseudonym, not a new fingerprint or visitor ID.
		$count = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE session_token = %s AND request_type = %s AND created_at >= %s",
			$session, $kind, wp_date('Y-m-d H:i:s', time() - DAY_IN_SECONDS)
		));
		if ($count >= ('heartbeat' === $kind ? 2880 : 250)) {
			wp_send_json_success(array('recorded' => false, 'reason' => 'limit'));
		}
		$meta = array();
		if ('heartbeat' === $kind) {
			$latest = (string) $wpdb->get_var($wpdb->prepare(
				"SELECT created_at FROM {$table} WHERE session_token = %s AND request_type = 'heartbeat' ORDER BY id DESC LIMIT 1",
				$session
			));
			if ($latest && $latest >= $since) {
				wp_send_json_success(array('recorded' => false, 'reason' => 'duplicate_heartbeat'));
			}
		} else {
			$target = wp_unslash($_POST['target_url'] ?? '');
			if (! is_string($target) || strlen($target) > 2048) {
				wp_send_json_error(array('message' => 'Ungültiger Link.'), 400);
			}
			$site_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
			$host = strtolower((string) wp_parse_url($target, PHP_URL_HOST));
			$scheme = strtolower((string) wp_parse_url($target, PHP_URL_SCHEME));
			if (! in_array($scheme, array('http', 'https'), true) || ! $host) {
				wp_send_json_success(array('recorded' => false, 'reason' => 'not_http_link'));
			}
			if ($host === $site_host) {
				$destination = $this->plugin->live_safe_page($target);
				if (! $destination) { wp_send_json_success(array('recorded' => false, 'reason' => 'not_public_link')); }
				$meta = array('target_type' => 'internal', 'target' => $destination);
			} else {
				$hostname = Feuer_Cookie_Attribution::hostname($host);
				if (! $hostname || ! preg_match('/^[a-z0-9.-]{1,191}$/', $hostname) || filter_var($hostname, FILTER_VALIDATE_IP)) {
					wp_send_json_success(array('recorded' => false, 'reason' => 'invalid_hostname'));
				}
				$meta = array('target_type' => 'external', 'target' => $hostname);
			}
		}
		$location = $this->plugin->get_analytics_country_location();
		$values = array(
			'session_token' => $session, 'consent_state' => 'configured',
			'request_type' => $kind, 'request_url' => '', 'request_path' => $path,
			'referrer_url' => '', 'referrer_path' => '', 'page_title' => '',
			'ip_address' => '', 'ip_hash' => '', 'user_agent' => '',
			'browser_lang' => '', 'country_code' => $location['country_code'], 'country_name' => $location['country_name'],
			'city' => '', 'device_type' => '', 'browser_name' => '', 'os_name' => '',
			'is_robot' => 0, 'meta_json' => wp_json_encode($meta), 'created_at' => current_time('mysql'),
		);
		if ('heartbeat' === $kind) {
			// One heartbeat row per session and page: refresh its time instead of
			// adding a new row every 90 seconds.
			$existing = (int) $wpdb->get_var($wpdb->prepare(
				"SELECT id FROM {$table} WHERE session_token = %s AND request_type = 'heartbeat' AND request_path = %s AND created_at >= %s ORDER BY id DESC LIMIT 1",
				$session, $path, wp_date('Y-m-d H:i:s', time() - 1800)
			));
			if ($existing > 0) {
				$ok = $wpdb->update($this->table, array('created_at' => current_time('mysql')), array('id' => $existing), array('%s'), array('%d'));
				if (false === $ok) {
					wp_send_json_error(array('message' => 'Live-Ereignis konnte nicht gespeichert werden.'), 500);
				}
				wp_send_json_success(array('recorded' => true, 'updated' => true));
			}
		}
		$ok = $wpdb->insert($this->table, $values);
		if (false === $ok) {
			wp_send_json_error(array('message' => 'Live-Ereignis konnte nicht gespeichert werden.'), 500);
		}
		wp_send_json_success(array('recorded' => true));
	}

	public function enqueue_admin_assets($hook): void {
		if (! str_contains((string) $hook, 'feuer-cookie-live') || ! current_user_can('manage_options')) { return; }
		wp_enqueue_style('feuer-cookie-live', FEUER_COOKIE_URL . 'assets/css/live-admin.css', array(), FEUER_COOKIE_VERSION);
		wp_enqueue_script('feuer-cookie-live', FEUER_COOKIE_URL . 'assets/js/live-admin.js', array(), FEUER_COOKIE_VERSION, true);
		wp_localize_script('feuer-cookie-live', 'FeuerCookieLive', array(
			'ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('feuer_cookie_live_admin'),
		));
	}

	private function authorize_admin(): void {
		if (! current_user_can('manage_options') || ! check_ajax_referer('feuer_cookie_live_admin', 'nonce', false)) {
			wp_send_json_error(array('message' => 'Keine Berechtigung.'), 403);
		}
	}

	/** Snapshot: most recent opted-in session activity in the past 120 seconds. */
	private function snapshot_data(): array {
		global $wpdb;
		$table = $this->sql_table();
		$now = time();
		$since = wp_date('Y-m-d H:i:s', $now - 120);
		$half_hour = wp_date('Y-m-d H:i:s', $now - 1800);
		$sessions = (array) $wpdb->get_results($wpdb->prepare(
			"SELECT session_token, MAX(id) AS latest_id, MAX(created_at) AS last_seen
			FROM {$table} WHERE request_type IN ('page_view', 'heartbeat', 'link_click')
			AND created_at >= %s AND consent_state = 'configured'
			GROUP BY session_token ORDER BY last_seen DESC LIMIT 40",
			$since
		), ARRAY_A);
		$active_count = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(DISTINCT session_token) FROM {$table}
			WHERE request_type IN ('page_view','heartbeat','link_click')
			AND consent_state = 'configured' AND created_at >= %s", $since
		));
		$last_ids = array_map(static fn($s): int => (int) $s['latest_id'], $sessions);
		$latest_by_id = array();
		if ($last_ids) {
			$placeholders = implode(',', array_fill(0, count($last_ids), '%d'));
			foreach ((array) $wpdb->get_results($wpdb->prepare("SELECT id, request_path, request_type FROM {$table} WHERE id IN ({$placeholders})", ...$last_ids), ARRAY_A) as $r) {
				$latest_by_id[(int) $r['id']] = $r;
			}
		}
		$tokens = array_column($sessions, 'session_token');
		$seconds_by_session = array();
		$views_by_session = array();
		$source_by_session = array();
		$profile_by_session = array();
		if ($tokens) {
			$ph = implode(',', array_fill(0, count($tokens), '%s'));
			foreach ((array) $wpdb->get_results($wpdb->prepare(
				"SELECT session_token, request_type, meta_json, traffic_source, traffic_channel, country_name, country_code, ip_address, device_type, browser_name, os_name FROM {$table}
				WHERE session_token IN ({$ph}) AND created_at >= %s
				AND request_type IN ('page_view','page_engagement') ORDER BY id DESC LIMIT 4000",
				...array_merge($tokens, array($half_hour))
			), ARRAY_A) as $r) {
				$t = (string) $r['session_token'];
				if ('page_view' === $r['request_type']) {
					$views_by_session[$t] = ($views_by_session[$t] ?? 0) + 1;
					if (! isset($source_by_session[$t])) { $source_by_session[$t] = (string) ($r['traffic_source'] ?: $r['traffic_channel'] ?: 'Unbekannt'); }
					if (! isset($profile_by_session[$t])) { $profile_by_session[$t] = $r; }
				} else {
					$meta = json_decode((string) $r['meta_json'], true);
					$seconds_by_session[$t] = ($seconds_by_session[$t] ?? 0) + min(90, max(0, (int) ($meta['active_seconds'] ?? 0)));
				}
			}
		}
		$rows = array();
		foreach ($sessions as $entry) {
			$token = (string) $entry['session_token'];
			$event = $latest_by_id[(int) $entry['latest_id']] ?? array();
			$rows[] = array(
				'session' => $token,
				'page' => (string) ($event['request_path'] ?? '/'),
				'lastSeen' => (string) $entry['last_seen'],
				'activeSeconds' => (int) ($seconds_by_session[$token] ?? 0),
				'pageViews' => (int) ($views_by_session[$token] ?? 0),
				'source' => (string) ($source_by_session[$token] ?? 'Unbekannt'),
				'country' => (string) (($profile_by_session[$token]['country_name'] ?? '') ?: ($profile_by_session[$token]['country_code'] ?? '') ?: 'Unbekannt'),
				'ip' => (string) (($profile_by_session[$token]['ip_address'] ?? '') ?: 'Nicht gespeichert'),
				'device' => (string) (($profile_by_session[$token]['device_type'] ?? '') ?: 'Unbekannt'),
				'browser' => (string) (($profile_by_session[$token]['browser_name'] ?? '') ?: 'Unbekannt'),
				'os' => (string) (($profile_by_session[$token]['os_name'] ?? '') ?: 'Unbekannt'),
				'detailUrl' => wp_nonce_url(add_query_arg(array('page' => 'feuer-cookie-visitors', 'session' => $token), admin_url('admin.php')), 'feuer_cookie_view_visitor_' . $token),
			);
		}
		$today = current_time('Y-m-d') . ' 00:00:00';
		$today_page_views = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(*) FROM {$table} WHERE request_type = 'page_view' AND created_at >= %s", $today
		));
		$today_sessions = (int) $wpdb->get_var($wpdb->prepare(
			"SELECT COUNT(DISTINCT session_token) FROM {$table} WHERE request_type = 'page_view' AND created_at >= %s", $today
		));
		return array(
			'active' => $active_count, 'todayPageViews' => $today_page_views,
			'todaySessions' => $today_sessions, 'sessions' => $rows,
			'sampled' => count($rows) < $active_count,
			'timestamp' => current_time('mysql'),
		);
	}

	public function snapshot_ajax(): void {
		$this->authorize_admin();
		global $wpdb;
		if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $this->table)) !== $this->table) {
			wp_send_json_error(array('message' => 'Feuer-Cookie Event-Tabelle fehlt. Datenbankschema prüfen.'), 500);
		}
		wp_send_json_success($this->snapshot_data());
	}

	public function timeline_ajax(): void {
		$this->authorize_admin();
		$session = sanitize_text_field((string) wp_unslash($_POST['session'] ?? ''));
		if (! preg_match('/^[a-f0-9]{64}$/', $session)) {
			wp_send_json_error(array('message' => 'Unbekannte Sitzung.'), 400);
		}
		global $wpdb;
		$table = $this->sql_table();
		$since = wp_date('Y-m-d H:i:s', time() - DAY_IN_SECONDS);
		$events = (array) $wpdb->get_results($wpdb->prepare(
			"SELECT request_type, request_path, meta_json, created_at FROM {$table}
			WHERE session_token = %s AND created_at >= %s
			AND request_type IN ('page_view','page_engagement','link_click')
			ORDER BY id DESC LIMIT 75", $session, $since
		), ARRAY_A);
		$result = array();
		foreach (array_reverse($events) as $event) {
			$kind = (string) $event['request_type'];
			$meta = json_decode((string) $event['meta_json'], true);
			$detail = '';
			if ('link_click' === $kind && is_array($meta)) {
				$detail = ((string) ($meta['target_type'] ?? '') === 'external' ? 'Extern: ' : 'Intern: ') . (string) ($meta['target'] ?? '');
			} elseif ('page_engagement' === $kind && is_array($meta)) {
				$detail = min(90, max(0, (int) ($meta['active_seconds'] ?? 0))) . ' s aktiv';
			}
			$result[] = array(
				'type' => $kind, 'page' => (string) $event['request_path'],
				'detail' => $detail, 'time' => (string) $event['created_at'],
			);
		}
		wp_send_json_success(array('events' => $result));
	}

	public function render_admin_page(): void {
		if (! current_user_can('manage_options')) { wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie')); }
		?>
		<div class="wrap feuer-live-wrap">
			<h1>Live Traffic</h1>
			<p class="description">Aktive, einwilligungsbasierte Sitzungen (letzte 2 Minuten). Daten werden alle 15 Sekunden aktualisiert. Kein Tracking ohne Statistik-Freigabe.</p>
			<div class="feuer-live-metrics" aria-live="polite">
				<div class="feuer-live-card"><span>Jetzt aktiv</span><strong data-fc-live="active">–</strong><small>Sitzungen, keine Personen</small></div>
				<div class="feuer-live-card"><span>Seitenaufrufe heute</span><strong data-fc-live="todayPageViews">–</strong><small>Mit Einwilligung</small></div>
				<div class="feuer-live-card"><span>Sitzungen heute</span><strong data-fc-live="todaySessions">–</strong><small>30-Minuten-Sitzungsmodell</small></div>
			</div>
			<div class="feuer-live-layout">
				<section class="feuer-live-box" aria-label="Aktive Sitzungen"><div class="feuer-live-box-head"><h2>Aktive Sitzungen</h2><span data-fc-live-status>Wird geladen …</span></div>
					<div class="feuer-live-scroll"><table class="widefat striped"><thead><tr><th>Sitzung</th><th>Aktuelle Seite</th><th>Quelle</th><th>Land</th><th>IP</th><th>Gerät</th><th>Browser / OS</th><th>Aktivzeit</th><th>Seitenaufrufe</th><th>Zuletzt</th><th>Details</th></tr></thead><tbody data-fc-live-sessions><tr><td colspan="11">Wird geladen …</td></tr></tbody></table></div>
				</section>
				<section class="feuer-live-box" aria-label="Besuchsverlauf"><div class="feuer-live-box-head"><h2>Besuchsverlauf</h2></div>
					<p class="feuer-live-help">Eine aktive Sitzung auswählen, um Seiten und angeklickte Links zu sehen.</p><ol class="feuer-live-timeline" data-fc-live-timeline><li>Noch keine Sitzung ausgewählt.</li></ol></section>
			</div>
			<p class="description">Zeiten beruhen auf sichtbaren, aktiven Seiten; sie sind keine exakte Verweildauer. IP-Informationen werden entsprechend den Einstellungen unter Datenschutz nur nach Statistik-Einwilligung gespeichert; vollständige URLs, Formulareingaben und Link-Query-Parameter werden nicht erfasst. Browser ohne Einwilligung erscheinen nicht in dieser Liste. Caches und blockierte AJAX-Anfragen können Lücken verursachen.</p>
		</div>
		<?php
	}
}
