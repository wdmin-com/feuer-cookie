<?php
/**
 * Feuer-Cookie 2.0 – Indexierung: IndexNow, Sitemap/robots.txt, noindex, 404.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Indexierung.
 */
final class Feuer_Cookie_Indexing {

	const PAGE_SLUG   = 'feuer-cookie-indexing';
	const QUEUE       = 'feuer_cookie_indexnow_queue';
	const LOG         = 'feuer_cookie_indexnow_log';
	const SEND_HOOK   = 'feuer_cookie_indexnow_send';
	const ENDPOINT    = 'https://api.indexnow.org/indexnow';
	const CHECK_CACHE = 'feuer_cookie_index_checks';

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Indexing|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Indexing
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
		add_action('init', array($this, 'maybe_serve_key'), 0);
		add_action('transition_post_status', array($this, 'on_transition'), 10, 3);
		add_action(self::SEND_HOOK, array($this, 'send_queue'));
		add_action('template_redirect', array($this, 'count_notfound'), 99);
		add_action('feuer_cookie_before_cleanup', array($this, 'cleanup'));
		add_action('feuer_cookie_admin_menu', array($this, 'register_page'), 6);
		add_action('admin_post_feuer_cookie_indexing_save', array($this, 'handle_save'));
		add_action('admin_post_feuer_cookie_indexnow_submit', array($this, 'handle_submit'));
		add_action('admin_post_feuer_cookie_index_recheck', array($this, 'handle_recheck'));
	}

	/**
	 * Untermenü.
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page('feuer-cookie', 'Indexierung', 'Indexierung', 'manage_options', self::PAGE_SLUG, array($this, 'render_page'));
	}

	/**
	 * IndexNow-Schlüssel (wird bei Bedarf erzeugt).
	 *
	 * @return string
	 */
	public function key() {
		$key = (string) Feuer_Cookie_Options::value('indexnow_key', '');
		if (! preg_match('/^[a-f0-9]{32}$/', $key)) {
			$key = bin2hex(random_bytes(16));
			Feuer_Cookie_Options::update(array('indexnow_key' => $key));
		}
		return $key;
	}

	/**
	 * Adresse der Schlüsseldatei.
	 *
	 * @return string
	 */
	public function key_url() {
		return home_url('/' . $this->key() . '.txt');
	}

	/**
	 * Schlüsseldatei ausliefern, wenn sie angefragt wird.
	 *
	 * @return void
	 */
	public function maybe_serve_key() {
		if (empty(Feuer_Cookie_Options::value('indexnow_enabled')) || is_admin()) {
			return;
		}
		$key  = (string) Feuer_Cookie_Options::value('indexnow_key', '');
		$path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
		$home = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
		if (preg_match('/^[a-f0-9]{32}$/', $key) && $path === $home . '/' . $key . '.txt') {
			status_header(200);
			header('Content-Type: text/plain; charset=utf-8');
			header('X-Robots-Tag: noindex');
			echo esc_html($key);
			exit;
		}
	}

	/**
	 * Veröffentlichte oder geänderte öffentliche Inhalte vormerken.
	 *
	 * @param string  $new  Neuer Status.
	 * @param string  $old  Alter Status.
	 * @param WP_Post $post Beitrag.
	 * @return void
	 */
	public function on_transition($new, $old, $post) {
		if (empty(Feuer_Cookie_Options::value('indexnow_enabled')) || ! $post instanceof WP_Post) {
			return;
		}
		if ('publish' !== $new && 'publish' !== $old) {
			return;
		}
		if (wp_is_post_revision($post) || wp_is_post_autosave($post) || '' !== (string) $post->post_password) {
			return;
		}
		$type = get_post_type_object($post->post_type);
		if (! $type || empty($type->public)) {
			return;
		}
		$url = get_permalink($post);
		if ($url) {
			$this->queue(array($url));
		}
	}

	/**
	 * Adressen in die Warteschlange.
	 *
	 * @param array<int,string> $urls Adressen.
	 * @return void
	 */
	public function queue($urls) {
		$host  = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
		$queue = (array) get_option(self::QUEUE, array());
		foreach ($urls as $url) {
			$url = esc_url_raw((string) $url);
			if ($url && strtolower((string) wp_parse_url($url, PHP_URL_HOST)) === $host) {
				$queue[] = $url;
			}
		}
		update_option(self::QUEUE, array_slice(array_values(array_unique($queue)), -500), false);
		if (! wp_next_scheduled(self::SEND_HOOK)) {
			wp_schedule_single_event(time() + 60, self::SEND_HOOK);
		}
	}

	/**
	 * Warteschlange an IndexNow senden.
	 *
	 * @return array{code:int,count:int,message:string}
	 */
	public function send_queue() {
		$queue = array_values(array_unique((array) get_option(self::QUEUE, array())));
		if (! $queue) {
			return array('code' => 0, 'count' => 0, 'message' => 'Keine Adressen in der Warteschlange.');
		}
		delete_option(self::QUEUE);
		$host     = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
		$response = wp_remote_post(self::ENDPOINT, array(
			'timeout' => 15,
			'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
			'body'    => wp_json_encode(array(
				'host'        => $host,
				'key'         => $this->key(),
				'keyLocation' => $this->key_url(),
				'urlList'     => array_slice($queue, 0, 10000),
			)),
		));
		$code    = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
		$message = is_wp_error($response) ? $response->get_error_message() : self::code_text($code);
		$log     = (array) get_option(self::LOG, array());
		array_unshift($log, array('at' => current_time('mysql'), 'code' => $code, 'message' => $message, 'count' => count($queue), 'first' => (string) $queue[0]));
		update_option(self::LOG, array_slice($log, 0, 20), false);
		return array('code' => $code, 'count' => count($queue), 'message' => $message);
	}

	/**
	 * Antwortcode erklären.
	 *
	 * @param int $code HTTP-Code.
	 * @return string
	 */
	public static function code_text($code) {
		$map = array(
			200 => 'Angenommen',
			202 => 'Angenommen, Schlüssel wird noch geprüft',
			400 => 'Ungültige Anfrage',
			403 => 'Schlüssel ungültig oder Schlüsseldatei nicht erreichbar',
			422 => 'Adressen passen nicht zur Domain oder zum Schlüssel',
			429 => 'Zu viele Anfragen',
		);
		return $map[ $code ] ?? ('HTTP ' . $code);
	}

	/**
	 * 404-Aufruf anonym zählen.
	 *
	 * @return void
	 */
	public function count_notfound() {
		if (! is_404() || is_admin() || is_user_logged_in() || empty(Feuer_Cookie_Options::value('notfound_tracking', 1))) {
			return;
		}
		$plugin = Feuer_Cookie_Plugin::instance();
		if ($plugin->is_robot_request() || ! $plugin->table_exists('notfound')) {
			return;
		}
		$path = (string) wp_parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
		$path = '/' . ltrim(sanitize_text_field(rawurldecode($path)), '/');
		// Offensichtliche Angriffs- und Dateiscans nicht speichern.
		if (preg_match('#\.(php|env|ini|log|sql|bak|zip|gz|tar|git)(/|$)|/wp-(admin|includes)/|/\.#i', $path) || strlen($path) > 190) {
			return;
		}
		global $wpdb;
		$table = $plugin->table_sql('notfound');
		$wpdb->query($wpdb->prepare("INSERT INTO {$table} (day, request_path, hits) VALUES (%s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1", current_time('Y-m-d'), $path)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Häufigste 404-Pfade.
	 *
	 * @param string $from  Von.
	 * @param string $to    Bis.
	 * @param int    $limit Anzahl.
	 * @return array<int,array<string,mixed>>
	 */
	public function top_notfound($from, $to, $limit = 20) {
		global $wpdb;
		$plugin = Feuer_Cookie_Plugin::instance();
		if (! $plugin->table_exists('notfound')) {
			return array();
		}
		$table = $plugin->table_sql('notfound');
		return (array) $wpdb->get_results($wpdb->prepare("SELECT request_path, SUM(hits) AS hits, MAX(day) AS last_day FROM {$table} WHERE day BETWEEN %s AND %s GROUP BY request_path ORDER BY hits DESC LIMIT %d", $from, $to, max(1, (int) $limit)), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Alte 404-Zähler löschen.
	 *
	 * @return void
	 */
	public function cleanup() {
		global $wpdb;
		$plugin = Feuer_Cookie_Plugin::instance();
		if ($plugin->table_exists('notfound')) {
			$table = $plugin->table_sql('notfound');
			$wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE day < %s", wp_date('Y-m-d', time() - 90 * DAY_IN_SECONDS))); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
	}

	/**
	 * Prüfungen (1 Stunde zwischengespeichert).
	 *
	 * @param bool $fresh Neu prüfen.
	 * @return array<int,array<string,string>>
	 */
	public function checks($fresh = false) {
		$cached = get_transient(self::CHECK_CACHE);
		if (! $fresh && is_array($cached)) {
			return $cached;
		}
		$checks = array();

		$public = (bool) get_option('blog_public', 1);
		$checks[] = array('label' => 'Suchmaschinen', 'state' => $public ? 'ok' : 'bad', 'text' => $public ? 'Die Website darf indexiert werden.' : 'Einstellungen → Lesen: „Suchmaschinen davon abhalten“ ist aktiv. Die ganze Website wird nicht indexiert.');

		$sitemap_url = $this->sitemap_url();
		$res         = wp_remote_get($sitemap_url, array('timeout' => 8, 'redirection' => 3, 'sslverify' => apply_filters('https_local_ssl_verify', false)));
		$code        = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
		$body        = is_wp_error($res) ? '' : (string) wp_remote_retrieve_body($res);
		$is_xml      = false !== stripos($body, '<urlset') || false !== stripos($body, '<sitemapindex');
		$checks[]    = array(
			'label' => 'Sitemap',
			'state' => 200 === $code && $is_xml ? 'ok' : 'bad',
			'text'  => 200 === $code && $is_xml ? 'Erreichbar: ' . $sitemap_url : ('Nicht erreichbar (' . ($code ? 'HTTP ' . $code : (is_wp_error($res) ? $res->get_error_message() : 'keine Antwort')) . '): ' . $sitemap_url),
		);

		$robots_url = home_url('/robots.txt');
		$res        = wp_remote_get($robots_url, array('timeout' => 8, 'redirection' => 3, 'sslverify' => apply_filters('https_local_ssl_verify', false)));
		$code       = is_wp_error($res) ? 0 : (int) wp_remote_retrieve_response_code($res);
		$robots     = is_wp_error($res) ? '' : (string) wp_remote_retrieve_body($res);
		if (200 !== $code) {
			$checks[] = array('label' => 'robots.txt', 'state' => 'warn', 'text' => 'Nicht erreichbar (' . ($code ? 'HTTP ' . $code : 'keine Antwort') . ').');
		} else {
			$blocks_all = self::robots_blocks_all($robots);
			$has_map    = (bool) preg_match('/^\s*Sitemap:/mi', $robots);
			$checks[]   = array(
				'label' => 'robots.txt',
				'state' => $blocks_all ? 'bad' : ($has_map ? 'ok' : 'warn'),
				'text'  => $blocks_all ? '„Disallow: /“ sperrt alle Suchmaschinen aus.' : ($has_map ? 'Erreichbar, Sitemap ist eingetragen.' : 'Erreichbar, aber ohne „Sitemap:“-Zeile.'),
			);
		}

		$checks[] = array(
			'label' => 'IndexNow',
			'state' => Feuer_Cookie_Options::value('indexnow_enabled') ? 'ok' : 'warn',
			'text'  => Feuer_Cookie_Options::value('indexnow_enabled') ? 'Aktiv. Neue und geänderte Seiten werden an Bing, Yandex, Seznam und Naver gemeldet.' : 'Aus. Neue Seiten werden erst beim nächsten Besuch der Suchmaschine gefunden.',
		);
		set_transient(self::CHECK_CACHE, $checks, HOUR_IN_SECONDS);
		return $checks;
	}

	/**
	 * Sperrt robots.txt alle Crawler komplett aus („User-agent: *“ mit „Disallow: /“)?
	 *
	 * @param string $robots Inhalt.
	 * @return bool
	 */
	public static function robots_blocks_all($robots) {
		$agents   = array();
		$in_rules = false;
		foreach (preg_split('/\r?\n/', (string) $robots) as $line) {
			$line = trim(preg_replace('/#.*$/', '', $line));
			if ('' === $line || false === strpos($line, ':')) {
				continue;
			}
			list($field, $value) = array_map('trim', explode(':', $line, 2));
			$field = strtolower($field);
			if ('user-agent' === $field) {
				if ($in_rules) {
					$agents   = array();
					$in_rules = false;
				}
				$agents[] = $value;
			} elseif (in_array($field, array('disallow', 'allow'), true)) {
				$in_rules = true;
				if ('disallow' === $field && '/' === $value && in_array('*', $agents, true)) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Wahrscheinliche Sitemap-Adresse.
	 *
	 * @return string
	 */
	public function sitemap_url() {
		if (defined('WPSEO_VERSION')) {
			return home_url('/sitemap_index.xml');
		}
		if (defined('RANK_MATH_VERSION')) {
			return home_url('/sitemap_index.xml');
		}
		if (defined('SEOPRESS_VERSION')) {
			return home_url('/sitemaps.xml');
		}
		return function_exists('get_sitemap_url') && get_sitemap_url('index') ? (string) get_sitemap_url('index') : home_url('/wp-sitemap.xml');
	}

	/**
	 * Öffentliche Inhalte mit noindex (Yoast, Rank Math, SEOPress).
	 *
	 * @return array<int,WP_Post>
	 */
	public function noindex_posts() {
		$types = array_values(get_post_types(array('public' => true)));
		$query = new WP_Query(array(
			'post_type'      => $types,
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'no_found_rows'  => true,
			'meta_query'     => array(
				'relation' => 'OR',
				array('key' => '_yoast_wpseo_meta-robots-noindex', 'value' => '1'),
				array('key' => 'rank_math_robots', 'value' => 'noindex', 'compare' => 'LIKE'),
				array('key' => '_seopress_robots_index', 'value' => 'yes'),
			),
		));
		return (array) $query->posts;
	}

	/**
	 * Einstellungen speichern.
	 *
	 * @return void
	 */
	public function handle_save() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_indexing_save');
		$values = array('indexnow_enabled' => empty($_POST['indexnow_enabled']) ? 0 : 1);
		if (! empty($_POST['indexnow_new_key'])) {
			$values['indexnow_key'] = bin2hex(random_bytes(16));
		}
		Feuer_Cookie_Options::update($values);
		$this->key();
		delete_transient(self::CHECK_CACHE);
		wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => 'index_saved'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Adressen sofort senden.
	 *
	 * @return void
	 */
	public function handle_submit() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_indexnow_submit');
		$raw  = (string) wp_unslash($_POST['urls'] ?? '');
		$urls = array_filter(array_map('trim', preg_split('/\s+/', $raw)));
		if (! empty($_POST['all_recent'])) {
			$recent = get_posts(array('post_type' => array_values(get_post_types(array('public' => true))), 'post_status' => 'publish', 'posts_per_page' => 50, 'orderby' => 'modified', 'has_password' => false));
			foreach ($recent as $post) {
				$urls[] = (string) get_permalink($post);
			}
			$urls[] = home_url('/');
		}
		$notice = 'index_nothing';
		if ($urls && Feuer_Cookie_Options::value('indexnow_enabled')) {
			$this->queue($urls);
			$result = $this->send_queue();
			$notice = in_array($result['code'], array(200, 202), true) ? 'index_sent' : 'index_failed';
		} elseif (! Feuer_Cookie_Options::value('indexnow_enabled')) {
			$notice = 'index_disabled';
		}
		wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => $notice), admin_url('admin.php')));
		exit;
	}

	/**
	 * Prüfungen neu ausführen.
	 *
	 * @return void
	 */
	public function handle_recheck() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_index_recheck');
		$this->checks(true);
		wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => 'index_checked'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Seite „Indexierung“.
	 *
	 * @return void
	 */
	public function render_page() {
		if (! current_user_can('manage_options')) {
			return;
		}
		$plugin  = Feuer_Cookie_Plugin::instance();
		$enabled = (bool) Feuer_Cookie_Options::value('indexnow_enabled');
		$checks  = $this->checks();
		$log     = (array) get_option(self::LOG, array());
		$queue   = (array) get_option(self::QUEUE, array());
		$today   = Feuer_Cookie_Rollup::today();
		$missing = $this->top_notfound(Feuer_Cookie_Rollup::shift($today, '-29 days'), $today, 20);
		$noindex = $this->noindex_posts();
		$notices = array(
			'index_saved'    => array('success', 'Einstellungen gespeichert.'),
			'index_sent'     => array('success', 'Adressen wurden an IndexNow gesendet.'),
			'index_failed'   => array('error', 'IndexNow hat die Adressen nicht angenommen. Details im Protokoll unten.'),
			'index_disabled' => array('warning', 'IndexNow ist ausgeschaltet. Bitte zuerst aktivieren und speichern.'),
			'index_nothing'  => array('warning', 'Keine Adressen angegeben.'),
			'index_checked'  => array('success', 'Prüfung abgeschlossen.'),
		);
		$plugin->render_admin_header('Indexierung', 'Neue Inhalte schneller in Suchmaschinen bringen und Indexierungsprobleme finden.');
		$code = sanitize_key((string) wp_unslash($_GET['fc2_notice'] ?? ''));
		if (isset($notices[ $code ])) {
			echo '<div class="notice notice-' . esc_attr($notices[ $code ][0]) . ' is-dismissible"><p>' . esc_html($notices[ $code ][1]) . '</p></div>';
		}
		?>
		<div class="fc2">
		<div class="fc2-grid fc2-grid--2">
			<section class="fc2-panel">
				<h2>Prüfungen</h2>
				<ul class="fc2-checks">
					<?php foreach ($checks as $check) : ?>
						<li><span class="fc2-badge fc2-badge--<?php echo esc_attr($check['state']); ?>"><?php echo esc_html('ok' === $check['state'] ? 'In Ordnung' : ('bad' === $check['state'] ? 'Problem' : 'Hinweis')); ?></span><span><strong><?php echo esc_html($check['label']); ?>:</strong> <?php echo esc_html($check['text']); ?></span></li>
					<?php endforeach; ?>
				</ul>
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="margin-top:12px"><?php wp_nonce_field('feuer_cookie_index_recheck'); ?><input type="hidden" name="action" value="feuer_cookie_index_recheck"><button class="button">Erneut prüfen</button></form>
			</section>

			<section class="fc2-panel">
				<h2>IndexNow</h2>
				<p class="fc2-sub">Meldet neue und geänderte Seiten sofort an Bing, Yandex, Seznam und Naver. Google nutzt IndexNow nicht; dafür bleibt die Sitemap zuständig.</p>
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
					<?php wp_nonce_field('feuer_cookie_indexing_save'); ?>
					<input type="hidden" name="action" value="feuer_cookie_indexing_save">
					<p><label><input type="checkbox" name="indexnow_enabled" value="1" <?php checked($enabled); ?>> IndexNow aktivieren (automatisch beim Veröffentlichen und Aktualisieren)</label></p>
					<p>Schlüsseldatei: <a class="fc2-mono" href="<?php echo esc_url($this->key_url()); ?>" target="_blank" rel="noopener"><?php echo esc_html($this->key_url()); ?></a></p>
					<p class="fc2-actions"><button class="button button-primary">Speichern</button> <label><input type="checkbox" name="indexnow_new_key" value="1"> Neuen Schlüssel erzeugen</label></p>
				</form>
				<hr>
				<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
					<?php wp_nonce_field('feuer_cookie_indexnow_submit'); ?>
					<input type="hidden" name="action" value="feuer_cookie_indexnow_submit">
					<label for="fc2-urls"><strong>Adressen jetzt senden</strong> (eine pro Zeile)</label>
					<textarea id="fc2-urls" name="urls" rows="3" class="large-text fc2-mono" placeholder="<?php echo esc_attr(home_url('/')); ?>"></textarea>
					<p class="fc2-actions"><button class="button">Senden</button> <label><input type="checkbox" name="all_recent" value="1"> Startseite und 50 zuletzt geänderte Inhalte mitsenden</label></p>
				</form>
				<?php if ($queue) : ?><p class="description"><?php echo esc_html(count($queue)); ?> Adressen warten auf den Versand (innerhalb einer Minute).</p><?php endif; ?>
			</section>
		</div>

		<section class="fc2-panel">
			<h2>IndexNow-Protokoll</h2>
			<?php if (! $log) : ?>
				<div class="fc2-empty">Noch nichts gesendet.</div>
			<?php else : ?>
				<div class="fc2-table-wrap"><table class="fc2-table"><thead><tr><th>Zeit</th><th>Ergebnis</th><th class="num">Adressen</th><th>Erste Adresse</th></tr></thead><tbody>
					<?php foreach ($log as $row) : ?>
						<tr><td><?php echo esc_html((string) $row['at']); ?></td><td><span class="fc2-badge fc2-badge--<?php echo in_array((int) $row['code'], array(200, 202), true) ? 'ok' : 'bad'; ?>"><?php echo esc_html((int) $row['code'] ? (string) $row['code'] : '–'); ?></span> <?php echo esc_html((string) $row['message']); ?></td><td class="num"><?php echo esc_html((string) $row['count']); ?></td><td class="fc2-mono"><?php echo esc_html((string) $row['first']); ?></td></tr>
					<?php endforeach; ?>
				</tbody></table></div>
			<?php endif; ?>
		</section>

		<div class="fc2-grid fc2-grid--2">
			<section class="fc2-panel">
				<h2>Seiten nicht gefunden (404) · 30 Tage</h2>
				<p class="fc2-sub">Anonym gezählt, ohne Cookie und IP. Häufige Treffer deuten auf alte Links hin; dafür lohnt sich eine Weiterleitung.</p>
				<?php if (! $missing) : ?>
					<div class="fc2-empty">Keine 404-Aufrufe gezählt.</div>
				<?php else : ?>
					<div class="fc2-table-wrap"><table class="fc2-table"><thead><tr><th>Pfad</th><th class="num">Aufrufe</th><th class="num">Zuletzt</th></tr></thead><tbody>
						<?php foreach ($missing as $row) : ?>
							<tr><td class="fc2-mono"><?php echo esc_html((string) $row['request_path']); ?></td><td class="num"><?php echo esc_html(number_format_i18n((int) $row['hits'])); ?></td><td class="num"><?php echo esc_html(wp_date('d.m.', strtotime((string) $row['last_day']))); ?></td></tr>
						<?php endforeach; ?>
					</tbody></table></div>
				<?php endif; ?>
			</section>
			<section class="fc2-panel">
				<h2>Inhalte mit „noindex“</h2>
				<p class="fc2-sub">Veröffentlichte Seiten, die laut Yoast SEO, Rank Math oder SEOPress nicht in Suchmaschinen erscheinen sollen.</p>
				<?php if (! $noindex) : ?>
					<div class="fc2-empty">Keine veröffentlichten Inhalte mit „noindex“ gefunden.</div>
				<?php else : ?>
					<ul class="fc2-rank">
						<?php foreach ($noindex as $post) : ?>
							<li><div class="fc2-rank__row"><a href="<?php echo esc_url((string) get_edit_post_link($post)); ?>"><?php echo esc_html(get_the_title($post) ?: '(ohne Titel)'); ?></a><span class="fc2-mono"><?php echo esc_html((string) wp_parse_url((string) get_permalink($post), PHP_URL_PATH)); ?></span></div></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			</section>
		</div>
		</div>
		<?php
		$plugin->render_admin_footer();
	}
}
