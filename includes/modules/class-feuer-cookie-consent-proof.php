<?php
/**
 * Feuer-Cookie 2.0 – Consent-Nachweis: Suche nach Consent-ID und CSV-Export.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * Besucher sehen ihre Consent-ID im Einstellungsdialog. Mit dieser ID lässt
 * sich ihre Entscheidung bei einer Auskunftsanfrage finden; der CSV-Export
 * dient als Nachweis gegenüber einer Aufsichtsbehörde (Art. 7 Abs. 1 DSGVO).
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Consent-Nachweis.
 */
final class Feuer_Cookie_Consent_Proof {

	const PAGE_SLUG = 'feuer-cookie-consent-log';

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Consent_Proof|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Consent_Proof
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
		add_action('feuer_cookie_admin_menu', array($this, 'register_page'), 7);
		add_action('admin_post_feuer_cookie_consent_export', array($this, 'handle_export'));
	}

	/**
	 * Untermenü.
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page('feuer-cookie', 'Consent-Nachweis', 'Consent-Nachweis', 'manage_options', self::PAGE_SLUG, array($this, 'render_page'));
	}

	/**
	 * Entscheidung lesbar.
	 *
	 * @param string $type request_type.
	 * @return string
	 */
	public static function decision_label($type) {
		$map = array(
			'consent_accept_all'    => 'Alle akzeptiert',
			'consent_custom'        => 'Eigene Auswahl',
			'consent_necessary'     => 'Nur notwendige',
			'consent_service_allow' => 'Einzelner Dienst erlaubt',
			'consent_deleted'       => 'Einwilligung gelöscht',
			'consent_form'          => 'Kontaktformular: Datenverarbeitung erlaubt',
		);
		return $map[ $type ] ?? $type;
	}

	/**
	 * ID normalisieren: 10 Hex-Zeichen, Kleinbuchstaben.
	 *
	 * @param string $raw Eingabe.
	 * @return string
	 */
	public static function normalize_id($raw) {
		$raw = trim((string) $raw);
		if (preg_match('/^[0-9]{8}$/', $raw)) {
			// 2.0.7: Anfrage-Nr. aus Feuer-Kontaktform.
			return $raw;
		}
		$hex = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string) $raw));
		return 10 === strlen($hex) ? $hex : '';
	}

	/**
	 * Zeile in lesbare Felder umwandeln.
	 *
	 * @param array<string,mixed> $row Ereignis.
	 * @return array<string,string>
	 */
	public static function describe($row) {
		$meta       = json_decode((string) ($row['meta_json'] ?? ''), true);
		$meta       = is_array($meta) ? $meta : array();
		$categories = array();
		$vendors    = array();
		$plugin     = Feuer_Cookie_Plugin::instance();
		foreach ((array) ($meta['preferences']['categories'] ?? array()) as $slug => $allowed) {
			if ($allowed) {
				$categories[] = $plugin->category_label((string) $slug);
			}
		}
		foreach ((array) ($meta['preferences']['vendors'] ?? array()) as $slug => $allowed) {
			if ($allowed) {
				$vendors[] = (string) $slug;
			}
		}
		if ('consent_form' === (string) ($row['request_type'] ?? '')) {
			// 2.0.7: Formular-Einwilligung: statt Kategorien die Anfrage-Nr. und Version.
			$categories = array_filter(array(
				! empty($meta['ticket']) ? 'Anfrage Nr. ' . (string) $meta['ticket'] : '',
				! empty($meta['privacy_version']) ? 'Datenschutz-Version ' . (string) $meta['privacy_version'] : '',
			));
			$meta['revision'] = 'Formular';
		}
		return array(
			'created_at' => (string) ($row['created_at'] ?? ''),
			'id'         => Feuer_Cookie_Plugin::consent_id_from_record($meta),
			'decision'   => self::decision_label((string) ($row['request_type'] ?? '')),
			'categories' => implode(', ', $categories),
			'vendors'    => implode(', ', $vendors),
			'revision'   => (string) ($meta['revision'] ?? ''),
			'path'       => (string) ($row['request_path'] ?? ''),
			'ip'         => (string) ($row['ip_address'] ?? ''),
		);
	}

	/**
	 * Ereignisse abfragen.
	 *
	 * @param string $id    Consent-ID (normalisiert) oder leer.
	 * @param string $from  Von (Y-m-d).
	 * @param string $to    Bis (Y-m-d).
	 * @param int    $limit Anzahl.
	 * @return array<int,array<string,mixed>>
	 */
	public function query($id, $from, $to, $limit) {
		global $wpdb;
		$plugin = Feuer_Cookie_Plugin::instance();
		if (! $plugin->table_exists('events')) {
			return array();
		}
		$table = $plugin->table_sql('events');
		$where = 'request_type LIKE %s AND created_at >= %s AND created_at < %s';
		$args  = array('consent\\_%', $from . ' 00:00:00', Feuer_Cookie_Rollup::shift($to, '+1 day') . ' 00:00:00');
		if ('' !== $id && preg_match('/^[0-9]{8}$/', $id)) {
			// 2.0.7: Anfrage-Nr. aus Feuer-Kontaktform (8 Ziffern).
			$where .= ' AND request_type = %s AND meta_json LIKE %s';
			$args[] = 'consent_form';
			$args[] = '%"ticket":"' . $wpdb->esc_like($id) . '"%';
		} elseif ('' !== $id) {
			$where .= ' AND meta_json LIKE %s';
			$args[] = '%"signature":"' . $wpdb->esc_like($id) . '%';
		}
		$args[] = max(1, (int) $limit);
		return (array) $wpdb->get_results($wpdb->prepare("SELECT created_at, request_type, request_path, ip_address, meta_json FROM {$table} WHERE {$where} ORDER BY created_at DESC LIMIT %d", $args), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * CSV-Export.
	 *
	 * @return void
	 */
	public function handle_export() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_consent_export');
		$today = Feuer_Cookie_Rollup::today();
		$from  = Feuer_Cookie_Period::sanitize_day((string) wp_unslash($_GET['from'] ?? '')) ?: Feuer_Cookie_Rollup::shift($today, '-1 year');
		$to    = Feuer_Cookie_Period::sanitize_day((string) wp_unslash($_GET['to'] ?? '')) ?: $today;
		$id    = self::normalize_id((string) wp_unslash($_GET['consent_id'] ?? ''));
		$rows  = $this->query($id, $from, $to, 50000);
		nocache_headers();
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="feuer-cookie-consent-nachweis-' . $from . '-' . $to . '.csv"');
		$out = fopen('php://output', 'w');
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, array('Zeitpunkt', 'Consent-ID', 'Entscheidung', 'Erlaubte Kategorien', 'Erlaubte Dienste', 'Revision', 'Seite', 'IP (gekürzt)'), ';');
		foreach ($rows as $row) {
			fputcsv($out, array_values(self::describe($row)), ';');
		}
		fclose($out);
		exit;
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
		global $wpdb;
		$plugin   = Feuer_Cookie_Plugin::instance();
		$settings = $plugin->get_settings();
		$today    = Feuer_Cookie_Rollup::today();
		$raw_id   = (string) wp_unslash($_GET['consent_id'] ?? '');
		$id       = self::normalize_id($raw_id);
		$from     = Feuer_Cookie_Period::sanitize_day((string) wp_unslash($_GET['from'] ?? '')) ?: Feuer_Cookie_Rollup::shift($today, '-1 year');
		$to       = Feuer_Cookie_Period::sanitize_day((string) wp_unslash($_GET['to'] ?? '')) ?: $today;
		$rows     = ('' !== $raw_id && '' === $id) ? array() : $this->query($id, $from, $to, '' !== $id ? 50 : 25);
		$total    = 0;
		if ($plugin->table_exists('events')) {
			$table = $plugin->table_sql('events');
			$total = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE request_type LIKE 'consent\\_%'"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$kontakt = Feuer_Cookie_Sister_Plugins::kontaktform_privacy_status();
		$export = wp_nonce_url(add_query_arg(array('action' => 'feuer_cookie_consent_export', 'from' => $from, 'to' => $to, 'consent_id' => $id ? $raw_id : ''), admin_url('admin-post.php')), 'feuer_cookie_consent_export');
		$plugin->render_admin_header('Consent-Nachweis', 'Einwilligungen nachweisen und Auskunftsanfragen beantworten.');
		?>
		<div class="fc2">
			<section class="fc2-panel">
				<h2>Einwilligung suchen</h2>
				<p class="fc2-sub">Besucher sehen ihre Consent-ID im Fenster „Cookie-Einstellungen“ (z. B. <code>3F9A1-C07B2</code>).<?php if ($kontakt) : ?> Einwilligungen aus dem Kontaktformular finden Sie auch über die Anfrage-Nr. (8 Ziffern).<?php endif; ?> Gespeichert sind <?php echo esc_html(number_format_i18n($total)); ?> Einträge; Aufbewahrung <?php echo esc_html((string) max(30, (int) ($settings['consent_event_retention_days'] ?? 365))); ?> Tage, Gültigkeit einer Einwilligung <?php echo esc_html((string) (int) ($settings['consent_cookie_days'] ?? 365)); ?> Tage.</p>
				<form class="fc2-filter" method="get" action="<?php echo esc_url(admin_url('admin.php')); ?>">
					<input type="hidden" name="page" value="<?php echo esc_attr(self::PAGE_SLUG); ?>">
					<label><span><?php echo esc_html($kontakt ? 'Consent-ID oder Anfrage-Nr.' : 'Consent-ID'); ?></span><input type="text" name="consent_id" value="<?php echo esc_attr($raw_id); ?>" placeholder="XXXXX-XXXXX" maxlength="16" class="fc2-mono" autocomplete="off"></label>
					<label><span>Von</span><input type="date" name="from" value="<?php echo esc_attr($from); ?>" max="<?php echo esc_attr($today); ?>"></label>
					<label><span>Bis</span><input type="date" name="to" value="<?php echo esc_attr($to); ?>" max="<?php echo esc_attr($today); ?>"></label>
					<button class="button button-primary">Suchen</button>
					<a class="button" href="<?php echo esc_url($export); ?>">CSV-Nachweis herunterladen</a>
				</form>
				<?php if ('' !== $raw_id && '' === $id) : ?>
					<p class="notice-inline" style="color:#b32d2e">Eine Consent-ID hat 10 Zeichen aus 0–9 und A–F, z. B. 3F9A1-C07B2.<?php if ($kontakt) : ?> Eine Anfrage-Nr. hat 8 Ziffern.<?php endif; ?></p>
				<?php endif; ?>
			</section>
			<?php if ($kontakt) : ?>
				<?php
				$fc_privacy = (string) ($settings['privacy_url'] ?? '');
				$same_url   = '' !== $kontakt['url'] && untrailingslashit($kontakt['url']) === untrailingslashit($fc_privacy);
				?>
				<section class="fc2-panel">
					<h2>Kontaktformular (Feuer-Kontaktform)</h2>
					<?php if (! $kontakt['enabled']) : ?>
						<p class="notice-inline" style="color:#b32d2e"><strong>Einwilligungsschritt ist ausgeschaltet.</strong> Anfragen werden ohne Zustimmung zur Datenverarbeitung angenommen und hier nicht nachgewiesen. Einschalten unter Kontaktform → Einstellungen → Datenschutz.</p>
					<?php else : ?>
						<p class="fc2-sub">Stimmt ein Absender der Verarbeitung seiner Angaben zu, steht das hier als „Kontaktformular: Datenverarbeitung erlaubt“ mit Anfrage-Nr., Text und Version der Einwilligung. Formularinhalte, Name und E-Mail werden nicht übernommen. Die Zustimmung im Formular ist unabhängig vom Cookie-Banner: „Nur notwendige“ verhindert keine Anfrage, und eine Cookie-Zustimmung ersetzt nicht das Häkchen im Formular.</p>
						<p>Datenschutz-Version im Formular: <strong><?php echo esc_html('' !== $kontakt['version'] ? $kontakt['version'] : '–'); ?></strong>
						<?php if ('' === $kontakt['url']) : ?>
							· <span style="color:#b32d2e">Im Formular ist keine Datenschutzerklärung verlinkt.</span>
						<?php elseif (! $same_url && '' !== $fc_privacy) : ?>
							· <span style="color:#b32d2e">Formular und Cookie-Banner verlinken verschiedene Datenschutzerklärungen</span> (<a href="<?php echo esc_url($kontakt['url']); ?>" target="_blank" rel="noopener">Formular</a>, <a href="<?php echo esc_url($fc_privacy); ?>" target="_blank" rel="noopener">Banner</a>).
						<?php else : ?>
							· Formular und Cookie-Banner verlinken dieselbe Datenschutzerklärung.
						<?php endif; ?></p>
					<?php endif; ?>
				</section>
			<?php endif; ?>
			<section class="fc2-panel">
				<h2><?php echo esc_html('' !== $id ? 'Treffer für ' . (8 === strlen($id) ? 'Anfrage Nr. ' . $id : strtoupper(substr($id, 0, 5) . '-' . substr($id, 5))) : 'Letzte Entscheidungen'); ?></h2>
				<?php if (! $rows) : ?>
					<div class="fc2-empty"><?php echo esc_html('' !== $id ? 'Keine Einwilligung mit dieser ID im gewählten Zeitraum.' : 'Keine Einwilligungen im gewählten Zeitraum.'); ?></div>
				<?php else : ?>
					<div class="fc2-table-wrap"><table class="fc2-table"><thead><tr><th>Zeitpunkt</th><th>Consent-ID</th><th>Entscheidung</th><th>Erlaubte Kategorien</th><th>Revision</th><th>Seite</th><th>IP</th></tr></thead><tbody>
						<?php foreach ($rows as $row) : $d = self::describe($row); ?>
							<tr><td><?php echo esc_html($d['created_at']); ?></td><td class="fc2-mono"><?php echo esc_html($d['id'] ?: '–'); ?></td><td><?php echo esc_html($d['decision']); ?></td><td><?php echo esc_html($d['categories'] ?: '–'); ?></td><td><?php echo esc_html($d['revision']); ?></td><td class="fc2-mono"><?php echo esc_html($d['path']); ?></td><td class="fc2-mono"><?php echo esc_html($d['ip'] ?: '–'); ?></td></tr>
						<?php endforeach; ?>
					</tbody></table></div>
				<?php endif; ?>
			</section>
		</div>
		<?php
		$plugin->render_admin_footer();
	}
}
