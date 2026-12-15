<?php
/**
 * Feuer-Cookie 2.0 – Cookie-Scanner.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * Der Scan läuft im Browser des Administrators: Die Website wird in
 * unsichtbaren Rahmen (gleiche Domain) geladen, danach werden Cookie-Namen,
 * Namen im lokalen Speicher und externe Hosts gelesen. Werte von Cookies
 * werden nie gelesen oder gespeichert. Unbekannte Hosts lassen sich mit einem
 * Klick als blockierter Dienst anlegen.
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Cookie-Scanner.
 */
final class Feuer_Cookie_Cookie_Scanner {

	const PAGE_SLUG = 'feuer-cookie-cookie-scanner';
	const RESULT    = 'feuer_cookie_scan_result';
	const SERVICES  = 'feuer_cookie_scanner_services';

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Cookie_Scanner|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Cookie_Scanner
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
		add_action('feuer_cookie_admin_menu', array($this, 'register_page'), 8);
		add_action('wp_ajax_feuer_cookie_scan_save', array($this, 'ajax_save'));
		add_action('admin_post_feuer_cookie_scan_add_service', array($this, 'handle_add_service'));
		add_action('admin_post_feuer_cookie_scan_remove_service', array($this, 'handle_remove_service'));
		add_filter('feuer_cookie_services', array($this, 'filter_services'));
	}

	/**
	 * Untermenü.
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page('feuer-cookie', 'Cookie-Scanner', 'Cookie-Scanner', 'manage_options', self::PAGE_SLUG, array($this, 'render_page'));
	}

	/**
	 * Bekannte Cookies: Muster => [Dienst, Kategorie].
	 *
	 * @return array<string,array{0:string,1:string}>
	 */
	public static function known_cookies() {
		return array(
			'/^feuer_cookie/'                 => array('Feuer-Cookie', 'necessary'),
			'/^(wordpress_|wp-settings|wp_lang|wordpress_test_cookie|comment_author)/' => array('WordPress', 'necessary'),
			'/^(PHPSESSID|woocommerce_|wp_woocommerce_session_)/' => array('Website-Sitzung', 'necessary'),
			'/^(__cf_bm|cf_clearance|__cflb|_cfuvid)$/' => array('Cloudflare', 'necessary'),
			'/^(_ga|_ga_.*|_gid|_gat.*|__utm.)$/'  => array('Google Analytics', 'statistics'),
			'/^(_gcl_.*|IDE|test_cookie|NID|1P_JAR)$/' => array('Google Ads / Google', 'marketing'),
			'/^(_fbp|_fbc|fr)$/'               => array('Meta Pixel', 'marketing'),
			'/^(YSC|VISITOR_INFO1_LIVE|VISITOR_PRIVACY_METADATA|yt-.*)$/' => array('YouTube', 'external_media'),
			'/^(_pk_.*|MATOMO_SESSID|mtm_.*)$/'  => array('Matomo', 'statistics'),
			'/^(_hj.*)$/'                       => array('Hotjar', 'statistics'),
			'/^(_clck|_clsk|CLID|MUID)$/'       => array('Microsoft Clarity / Bing', 'statistics'),
			'/^(__hs.*|hubspotutk)$/'           => array('HubSpot', 'marketing'),
			'/^(_pin_unauth|_pinterest_.*)$/'   => array('Pinterest', 'marketing'),
			'/^(li_.*|lidc|bcookie|UserMatchHistory)$/' => array('LinkedIn', 'marketing'),
			'/^(vuid)$/'                        => array('Vimeo', 'external_media'),
			'/^(_tt_.*|_ttp)$/'                 => array('TikTok', 'marketing'),
		);
	}

	/**
	 * Cookie einem Dienst zuordnen.
	 *
	 * @param string $name Name.
	 * @return array{0:string,1:string}|null
	 */
	public static function classify($name) {
		foreach (self::known_cookies() as $pattern => $info) {
			if (preg_match($pattern, $name)) {
				return $info;
			}
		}
		return null;
	}

	/**
	 * Ergebnis speichern.
	 *
	 * @return void
	 */
	public function ajax_save() {
		check_ajax_referer('feuer_cookie_scan', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error(null, 403);
		}
		$payload = json_decode((string) wp_unslash($_POST['payload'] ?? ''), true);
		$payload = is_array($payload) ? $payload : array();
		$clean   = static function ($list, $pattern) {
			$out = array();
			foreach (array_slice((array) $list, 0, 300) as $item) {
				$item = trim((string) $item);
				if ('' !== $item && strlen($item) <= 120 && preg_match($pattern, $item)) {
					$out[] = $item;
				}
			}
			return array_values(array_unique($out));
		};
		$home_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
		$hosts     = array_filter($clean($payload['hosts'] ?? array(), '/^[a-z0-9.-]+\.[a-z]{2,}$/i'), static function ($h) use ($home_host) {
			return strtolower($h) !== $home_host;
		});
		$result = array(
			'at'      => current_time('mysql'),
			'pages'   => max(0, min(20, (int) ($payload['pages'] ?? 0))),
			'cookies' => $clean($payload['cookies'] ?? array(), '/^[A-Za-z0-9_\-.%$!*+~]+$/'),
			'storage' => $clean($payload['storage'] ?? array(), '/^[\x20-\x7E]+$/'),
			'hosts'   => array_values(array_map('strtolower', $hosts)),
		);
		update_option(self::RESULT, $result, false);
		wp_send_json_success(array('cookies' => count($result['cookies']), 'hosts' => count($result['hosts'])));
	}

	/**
	 * Vom Scanner angelegte Dienste in die Dienstliste aufnehmen.
	 *
	 * @param array<string,mixed> $services Dienste.
	 * @return array<string,mixed>
	 */
	public function filter_services($services) {
		foreach ((array) get_option(self::SERVICES, array()) as $slug => $service) {
			if (is_array($service) && ! isset($services[ $slug ])) {
				$services[ $slug ] = $service;
			}
		}
		return $services;
	}

	/**
	 * Dienst anlegen.
	 *
	 * @return void
	 */
	public function handle_add_service() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_scan_add_service');
		$host     = strtolower(sanitize_text_field((string) wp_unslash($_POST['host'] ?? '')));
		$label    = sanitize_text_field((string) wp_unslash($_POST['label'] ?? ''));
		$category = sanitize_key((string) wp_unslash($_POST['category'] ?? 'external_media'));
		$cats     = Feuer_Cookie_Plugin::instance()->get_category_definitions();
		if (! preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $host) || ! isset($cats[ $category ]) || 'necessary' === $category) {
			wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => 'scan_invalid'), admin_url('admin.php')));
			exit;
		}
		$slug     = 'scan_' . substr(sanitize_key(str_replace('.', '_', $host)), 0, 40);
		$services = (array) get_option(self::SERVICES, array());
		$services[ $slug ] = array(
			'service_id'               => $slug,
			'label'                    => $label ? $label : $host,
			'name'                     => $label ? $label : $host,
			'category'                 => $category,
			'provider'                 => $host,
			'purpose'                  => 'Abruf von Inhalten oder Skripten von ' . $host . '.',
			'legal_basis'              => '§ 25 Abs. 1 TDDDG, Art. 6 Abs. 1 lit. a DSGVO',
			'description'              => 'Vom Cookie-Scanner erkannt. Bleibt bis zur Einwilligung blockiert.',
			'privacy_url'              => '',
			'cookies'                  => array(),
			'loads_external_resources' => true,
			'required'                 => false,
			'domains'                  => array($host),
		);
		update_option(self::SERVICES, $services, false);
		wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => 'scan_added'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Dienst entfernen.
	 *
	 * @return void
	 */
	public function handle_remove_service() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_scan_remove_service');
		$slug     = sanitize_key((string) wp_unslash($_POST['slug'] ?? ''));
		$services = (array) get_option(self::SERVICES, array());
		unset($services[ $slug ]);
		update_option(self::SERVICES, $services, false);
		wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => 'scan_removed'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Zu scannende Adressen.
	 *
	 * @return array<int,string>
	 */
	private function scan_urls() {
		$urls  = array(home_url('/'));
		// 2.0.6: Beitragstypen der Schwester-Plugins (z. B. Einsatzberichte mit Karte) mitprüfen.
		$types = array_values(array_unique(array_filter(array_map('sanitize_key', (array) apply_filters('feuer_cookie_diagnostics_content_post_types', array('page', 'post'))))));
		$posts = get_posts(array('post_type' => $types, 'post_status' => 'publish', 'posts_per_page' => 6, 'orderby' => 'modified', 'has_password' => false));
		foreach ($posts as $post) {
			$urls[] = (string) get_permalink($post);
		}
		return array_slice(array_values(array_unique($urls)), 0, 6);
	}

	/**
	 * Seite.
	 *
	 * @return void
	 */
	public function render_page() {
		if (! current_user_can('manage_options')) {
			return;
		}
		$plugin   = Feuer_Cookie_Plugin::instance();
		$result   = (array) get_option(self::RESULT, array());
		$added    = (array) get_option(self::SERVICES, array());
		$cats     = $plugin->get_category_definitions();
		$notices  = array(
			'scan_added'   => array('success', 'Dienst angelegt. Er bleibt bis zur Einwilligung blockiert. Weil sich die Dienstliste geändert hat, fragt der Banner alle Besucher erneut.'),
			'scan_removed' => array('success', 'Dienst entfernt.'),
			'scan_invalid' => array('error', 'Ungültiger Host oder ungültige Kategorie.'),
		);
		$plugin->render_admin_header('Cookie-Scanner', 'Findet Cookies, lokalen Speicher und externe Dienste auf Ihrer Website und schlägt neue Dienste für den Banner vor.');
		$code = sanitize_key((string) wp_unslash($_GET['fc2_notice'] ?? ''));
		if (isset($notices[ $code ])) {
			echo '<div class="notice notice-' . esc_attr($notices[ $code ][0]) . ' is-dismissible"><p>' . esc_html($notices[ $code ][1]) . '</p></div>';
		}
		?>
		<div class="fc2">
			<section class="fc2-panel" data-fc2-scanner data-urls="<?php echo esc_attr(wp_json_encode($this->scan_urls())); ?>">
				<h2>Scan</h2>
				<p class="fc2-sub">Lädt die Startseite und bis zu fünf aktuelle Seiten unsichtbar in diesem Browser. Als Administrator sehen Sie dabei alle Dienste, auch die sonst blockierten. Es werden nur Namen gelesen, keine Werte.</p>
				<p class="fc2-actions"><button type="button" class="button button-primary" data-fc2-scan-start>Scan starten</button> <span data-fc2-scan-status role="status" aria-live="polite"><?php echo $result ? esc_html('Letzter Scan: ' . (string) $result['at'] . ' · ' . (int) $result['pages'] . ' Seiten') : 'Noch kein Scan.'; ?></span></p>
				<div data-fc2-scan-frames hidden></div>
			</section>

			<?php if ($result) : ?>
			<div class="fc2-grid fc2-grid--2">
				<section class="fc2-panel">
					<h2>Cookies (<?php echo esc_html((string) count((array) $result['cookies'])); ?>)</h2>
					<?php if (empty($result['cookies'])) : ?>
						<div class="fc2-empty">Keine per JavaScript lesbaren Cookies gefunden.</div>
					<?php else : ?>
						<div class="fc2-table-wrap"><table class="fc2-table"><thead><tr><th>Name</th><th>Dienst</th><th>Kategorie</th></tr></thead><tbody>
							<?php foreach ((array) $result['cookies'] as $name) : $info = self::classify((string) $name); ?>
								<tr><td class="fc2-mono"><?php echo esc_html((string) $name); ?></td><td><?php echo $info ? esc_html($info[0]) : '<span class="fc2-badge fc2-badge--warn">Unbekannt</span>'; ?></td><td><?php echo esc_html($info ? (string) ($cats[ $info[1] ]['label'] ?? $info[1]) : '–'); ?></td></tr>
							<?php endforeach; ?>
						</tbody></table></div>
						<p class="description">HttpOnly-Cookies (z. B. die Anmeldung bei WordPress und die Feuer-Cookie-Einwilligung) sind im Browser nicht lesbar und fehlen hier.</p>
					<?php endif; ?>
					<?php if (! empty($result['storage'])) : ?>
						<h3>Lokaler Speicher</h3>
						<p class="fc2-mono"><?php echo esc_html(implode(', ', (array) $result['storage'])); ?></p>
					<?php endif; ?>
				</section>
				<section class="fc2-panel">
					<h2>Externe Hosts (<?php echo esc_html((string) count((array) $result['hosts'])); ?>)</h2>
					<?php if (empty($result['hosts'])) : ?>
						<div class="fc2-empty">Keine externen Anfragen gefunden.</div>
					<?php else : ?>
						<div class="fc2-table-wrap"><table class="fc2-table"><thead><tr><th>Host</th><th>Zuordnung</th></tr></thead><tbody>
							<?php foreach ((array) $result['hosts'] as $host) : $slug = $plugin->match_vendor_slug_from_url('https://' . $host . '/'); ?>
								<tr>
									<td class="fc2-mono"><?php echo esc_html((string) $host); ?></td>
									<td>
										<?php if ($slug) : ?>
											<span class="fc2-badge fc2-badge--ok">Dienst: <?php echo esc_html($slug); ?></span>
										<?php else : ?>
											<form class="fc2-actions" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
												<?php wp_nonce_field('feuer_cookie_scan_add_service'); ?>
												<input type="hidden" name="action" value="feuer_cookie_scan_add_service">
												<input type="hidden" name="host" value="<?php echo esc_attr((string) $host); ?>">
												<label class="screen-reader-text" for="fc2-l-<?php echo esc_attr(md5((string) $host)); ?>">Name des Dienstes</label>
												<input id="fc2-l-<?php echo esc_attr(md5((string) $host)); ?>" type="text" name="label" placeholder="Name" value="<?php echo esc_attr((string) $host); ?>" style="width:140px">
												<label class="screen-reader-text" for="fc2-c-<?php echo esc_attr(md5((string) $host)); ?>">Kategorie</label>
												<select id="fc2-c-<?php echo esc_attr(md5((string) $host)); ?>" name="category">
													<?php foreach ($cats as $key => $cat) : if ('necessary' === $key) { continue; } ?>
														<option value="<?php echo esc_attr($key); ?>"><?php echo esc_html((string) $cat['label']); ?></option>
													<?php endforeach; ?>
												</select>
												<button class="button">Als Dienst hinzufügen</button>
											</form>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody></table></div>
					<?php endif; ?>
				</section>
			</div>
			<?php endif; ?>

			<?php $code_only = method_exists($plugin, 'get_code_only_detected_domains') ? $plugin->get_code_only_detected_domains() : array(); ?>
			<?php if ($code_only) : ?>
			<section class="fc2-panel">
				<h2>Nur im Quelltext gefunden – nicht im Banner (<?php echo esc_html((string) count($code_only)); ?>)</h2>
				<p class="fc2-sub">Diese Adressen stehen nur in Dateien von Plugins oder Themes, etwa ein Spendenknopf in einer Verwaltungsseite. Auf den geprüften Seiten wurden sie nicht geladen, deshalb fragt der Banner Besucher nicht danach. Lädt eine Seite sie doch, erkennt der Scan oben das, und Sie können sie als Dienst hinzufügen.</p>
				<div class="fc2-table-wrap"><table class="fc2-table"><thead><tr><th>Domain</th><th>Fundstelle</th></tr></thead><tbody>
					<?php foreach ($code_only as $domain => $locations) : ?>
						<tr><td class="fc2-mono"><?php echo esc_html((string) $domain); ?></td><td><?php echo esc_html(implode(' · ', array_slice((array) $locations, 0, 3)) . (count((array) $locations) > 3 ? ' · …' : '')); ?></td></tr>
					<?php endforeach; ?>
				</tbody></table></div>
			</section>
			<?php endif; ?>

			<section class="fc2-panel">
				<h2>Vom Scanner angelegte Dienste</h2>
				<?php if (! $added) : ?>
					<div class="fc2-empty">Noch keine.</div>
				<?php else : ?>
					<div class="fc2-table-wrap"><table class="fc2-table"><thead><tr><th>Dienst</th><th>Host</th><th>Kategorie</th><th></th></tr></thead><tbody>
						<?php foreach ($added as $slug => $service) : ?>
							<tr><td><?php echo esc_html((string) ($service['label'] ?? $slug)); ?></td><td class="fc2-mono"><?php echo esc_html(implode(', ', (array) ($service['domains'] ?? array()))); ?></td><td><?php echo esc_html((string) ($cats[ $service['category'] ?? '' ]['label'] ?? '')); ?></td><td><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('feuer_cookie_scan_remove_service'); ?><input type="hidden" name="action" value="feuer_cookie_scan_remove_service"><input type="hidden" name="slug" value="<?php echo esc_attr((string) $slug); ?>"><button class="button-link button-link-delete">Entfernen</button></form></td></tr>
						<?php endforeach; ?>
					</tbody></table></div>
				<?php endif; ?>
			</section>
		</div>
		<?php
		$plugin->render_admin_footer();
	}
}
