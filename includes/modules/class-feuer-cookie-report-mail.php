<?php
/**
 * Feuer-Cookie 2.0 – Statistikbericht per E-Mail und Seite „Berichte & Wartung“.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * Der Bericht enthält nur Summen: keine IP-Adressen, keine Sitzungskennungen,
 * keine einzelnen Besucher.
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * E-Mail-Bericht.
 */
final class Feuer_Cookie_Report_Mail {

	const TICK_HOOK   = 'feuer_cookie_report_tick';
	const LAST_SENT   = 'feuer_cookie_report_last';
	const GSC_SEEN    = 'feuer_cookie_report_gsc_seen';
	const PAGE_SLUG   = 'feuer-cookie-reports';

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Report_Mail|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Report_Mail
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
		add_action('init', array($this, 'maybe_schedule'));
		add_action(self::TICK_HOOK, array($this, 'tick'));
		add_action('feuer_cookie_admin_menu', array($this, 'register_page'), 5);
		add_action('admin_post_feuer_cookie_reports_save', array($this, 'handle_save'));
		add_action('admin_post_feuer_cookie_report_test', array($this, 'handle_test'));
		add_action('admin_post_feuer_cookie_report_preview', array($this, 'handle_preview'));
	}

	/**
	 * Stündliche Prüfung planen.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		if (! wp_next_scheduled(self::TICK_HOOK)) {
			wp_schedule_event(time() + 300, 'hourly', self::TICK_HOOK);
		}
	}

	/**
	 * Untermenü.
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page('feuer-cookie', 'Berichte & Wartung', 'Berichte & Wartung', 'manage_options', self::PAGE_SLUG, array($this, 'render_page'));
	}

	/**
	 * Zeitraum des nächsten bzw. aktuellen Berichts.
	 *
	 * @param string $frequency weekly|monthly.
	 * @return array{key:string,period:array<string,mixed>,title:string}
	 */
	public static function report_period($frequency) {
		$today = new DateTimeImmutable(Feuer_Cookie_Rollup::today(), wp_timezone());
		if ('monthly' === $frequency) {
			$from = $today->modify('first day of last month')->format('Y-m-d');
			$to   = $today->modify('last day of last month')->format('Y-m-d');
			$key  = $today->format('Y-m');
			$months = array('', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember');
			$title  = 'Monatsbericht ' . $months[ (int) $today->modify('first day of last month')->format('n') ] . ' ' . $today->modify('first day of last month')->format('Y');
		} else {
			$to    = $today->modify('-1 day')->format('Y-m-d');
			$from  = $today->modify('-7 days')->format('Y-m-d');
			$key   = $today->format('o-W');
			$title = 'Wochenbericht KW ' . (int) $today->modify('-1 day')->format('W');
		}
		$period = Feuer_Cookie_Period::resolve('custom', $from, $to, 'day', 'prev');
		return array('key' => $key, 'period' => $period, 'title' => $title);
	}

	/**
	 * Stündlich: zum eingestellten Zeitpunkt senden.
	 *
	 * @return void
	 */
	public function tick() {
		$o = Feuer_Cookie_Options::get();
		if (empty($o['report_enabled'])) {
			return;
		}
		$now  = new DateTimeImmutable('now', wp_timezone());
		$freq = 'monthly' === $o['report_frequency'] ? 'monthly' : 'weekly';
		if ((int) $now->format('G') < (int) $o['report_hour']) {
			return;
		}
		if ('weekly' === $freq && (int) $now->format('N') !== (int) $o['report_weekday']) {
			return;
		}
		if ('monthly' === $freq && 1 !== (int) $now->format('j')) {
			return;
		}
		$info = self::report_period($freq);
		$last = (string) get_option(self::LAST_SENT, '');
		if ($last === $freq . ':' . $info['key']) {
			return;
		}
		// Vor dem Senden sperren, damit parallele Cron-Läufe nicht doppelt senden.
		update_option(self::LAST_SENT, $freq . ':' . $info['key'], false);
		$this->send($freq, false);
	}

	/**
	 * Bericht senden.
	 *
	 * @param string $frequency weekly|monthly.
	 * @param bool   $is_test   Testversand.
	 * @return bool
	 */
	public function send($frequency, $is_test) {
		$recipients = Feuer_Cookie_Options::parse_recipients((string) Feuer_Cookie_Options::value('report_recipients', ''));
		if (! $recipients) {
			return false;
		}
		$info    = self::report_period($frequency);
		$html    = $this->build_html($info, $frequency, ! $is_test);
		$subject = ($is_test ? '[Test] ' : '') . 'Feuer-Cookie ' . $info['title'] . ' · ' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
		$headers = array('Content-Type: text/html; charset=UTF-8');
		$sent    = wp_mail($recipients, $subject, $html, $headers);
		update_option('feuer_cookie_report_last_result', array('at' => current_time('mysql'), 'ok' => (bool) $sent, 'test' => (bool) $is_test, 'to' => count($recipients)), false);
		return (bool) $sent;
	}

	/**
	 * Neue Suchbegriffe seit dem letzten Bericht.
	 *
	 * @param array<int,array<string,mixed>> $rows        Aktuelle Suchbegriffe.
	 * @param bool                           $remember    Merken.
	 * @return array<int,array<string,mixed>>
	 */
	private function new_queries($rows, $remember) {
		$seen    = (array) get_option(self::GSC_SEEN, array());
		$current = array();
		$new     = array();
		foreach ($rows as $row) {
			$key = md5(strtolower((string) ($row['key'] ?? '')));
			$current[] = $key;
			if ($seen && ! in_array($key, $seen, true)) {
				$new[] = $row;
			}
		}
		if ($remember && $current) {
			update_option(self::GSC_SEEN, array_slice(array_values(array_unique(array_merge($current, $seen))), 0, 5000), false);
		}
		return $new;
	}

	/**
	 * HTML des Berichts.
	 *
	 * @param array<string,mixed> $info      Zeitraum.
	 * @param string              $frequency weekly|monthly.
	 * @param bool                $remember  Suchbegriffe merken.
	 * @return string
	 */
	public function build_html($info, $frequency, $remember = false) {
		$period = $info['period'];
		list($data, $cmp) = Feuer_Cookie_Stats_Dashboard::instance()->load($period);
		$k   = Feuer_Cookie_Stats_Dashboard::kpis($data);
		$p   = $cmp ? Feuer_Cookie_Stats_Dashboard::kpis($cmp) : null;
		$t   = (array) $data['totals'];
		$dash = Feuer_Cookie_Stats_Dashboard::instance();
		$site = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
		$range = wp_date('d.m.Y', strtotime((string) $period['from'])) . ' – ' . wp_date('d.m.Y', strtotime((string) $period['to']));
		$cmp_label = 'monthly' === $frequency ? 'Vormonat' : 'Vorwoche';
		$link = add_query_arg(array('page' => 'feuer-cookie-analytics', 'range' => 'custom', 'from' => $period['from'], 'to' => $period['to']), admin_url('admin.php'));

		$e = static function ($s) {
			return esc_html((string) $s);
		};
		$delta = static function ($cur, $prev, $invert = false, $points = false) {
			$d = Feuer_Cookie_Stats_Dashboard::delta($cur, $prev, $invert, $points);
			$color = 'up' === $d['class'] ? '#00733a' : ('down' === $d['class'] ? '#b32d2e' : '#646970');
			return '<span style="color:' . $color . ';font-weight:600">' . esc_html($d['text']) . '</span>';
		};
		$pct = static function ($v) {
			return $v >= 0 ? number_format_i18n($v, 1) . ' %' : '–';
		};

		$rows = array(
			array('Seitenaufrufe', number_format_i18n($k['views']), $p ? number_format_i18n($p['views']) : '–', $p ? $delta($k['views'], $p['views']) : ''),
			array('Sitzungen', number_format_i18n($k['sessions']), $p ? number_format_i18n($p['sessions']) : '–', $p ? $delta($k['sessions'], $p['sessions']) : ''),
			array('Anonyme Aufrufe', number_format_i18n($k['anon']), $p ? number_format_i18n($p['anon']) : '–', $p ? $delta($k['anon'], $p['anon']) : ''),
			array('Absprungrate', $pct($k['bounce']), $p ? $pct($p['bounce']) : '–', $p ? $delta($k['bounce'], $p['bounce'], true, true) : ''),
			array('Zustimmungsquote', $pct($k['consent']), $p ? $pct($p['consent']) : '–', $p ? $delta($k['consent'], $p['consent'], false, true) : ''),
			array('Ø aktive Zeit je Seite', $k['active'] >= 0 ? Feuer_Cookie_Stats_Dashboard::seconds($k['active']) : '–', $p && $p['active'] >= 0 ? Feuer_Cookie_Stats_Dashboard::seconds($p['active']) : '–', $p ? $delta($k['active'], $p['active']) : ''),
		);

		$td  = 'padding:8px 10px;border-bottom:1px solid #eee;font-size:14px;';
		$th  = 'padding:6px 10px;border-bottom:1px solid #ddd;font-size:12px;color:#646970;text-align:left;font-weight:600;';
		$h2  = 'margin:28px 0 8px;font-size:16px;color:#1d2327;';
		$out = '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . $e($info['title']) . '</title></head>';
		$out .= '<body style="margin:0;padding:0;background:#f0f0f1;font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#1d2327">';
		$out .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f0f0f1"><tr><td align="center" style="padding:24px 12px">';
		$out .= '<table role="presentation" width="640" cellpadding="0" cellspacing="0" style="max-width:640px;width:100%;background:#fff;border-radius:12px;overflow:hidden">';
		$out .= '<tr><td style="background:#c62828;padding:20px 24px;color:#fff"><div style="font-size:12px;letter-spacing:.08em;text-transform:uppercase;opacity:.85">Feuer-Cookie · ' . $e($site) . '</div><div style="font-size:22px;font-weight:600;margin-top:4px">' . $e($info['title']) . '</div><div style="font-size:14px;opacity:.9;margin-top:2px">' . $e($range) . ' · Vergleich mit ' . $e($cmp_label) . '</div></td></tr>';
		$out .= '<tr><td style="padding:8px 24px 24px">';

		$out .= '<h2 style="' . $h2 . '">Kennzahlen</h2><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><th style="' . $th . '">Kennzahl</th><th style="' . $th . 'text-align:right">Aktuell</th><th style="' . $th . 'text-align:right">' . $e($cmp_label) . '</th><th style="' . $th . 'text-align:right">Veränderung</th></tr>';
		foreach ($rows as $r) {
			$out .= '<tr><td style="' . $td . '">' . $e($r[0]) . '</td><td style="' . $td . 'text-align:right;font-weight:600">' . $e($r[1]) . '</td><td style="' . $td . 'text-align:right;color:#646970">' . $e($r[2]) . '</td><td style="' . $td . 'text-align:right">' . $r[3] . '</td></tr>';
		}
		$out .= '</table>';

		$lists = array(
			array('Beliebte Seiten', 'page', 'views', 'Aufrufe'),
			array('Herkunftskanäle', 'channel', 'sessions', 'Sitzungen'),
			array('UTM-Kampagnen', 'campaign', 'sessions', 'Sitzungen'),
		);
		foreach ($lists as $list) {
			$items = array_slice((array) ($data['dims'][ $list[1] ] ?? array()), 0, 5, true);
			if (! $items) {
				continue;
			}
			$out .= '<h2 style="' . $h2 . '">' . $e($list[0]) . '</h2><table role="presentation" width="100%" cellpadding="0" cellspacing="0">';
			foreach ($items as $label => $row) {
				$out .= '<tr><td style="' . $td . '">' . $e($dash->label($list[1], (string) $label)) . '</td><td style="' . $td . 'text-align:right;font-weight:600">' . $e(number_format_i18n((int) $row[ $list[2] ])) . ' <span style="font-weight:400;color:#646970">' . $e($list[3]) . '</span></td></tr>';
			}
			$out .= '</table>';
		}

		$custom = (int) $t['custom'] + (int) $t['service_allow'];
		$out .= '<h2 style="' . $h2 . '">Einwilligungen</h2><table role="presentation" width="100%" cellpadding="0" cellspacing="0">';
		foreach (array(array('Banner angezeigt', (int) $t['banner']), array('Alle akzeptiert', (int) $t['accept_all']), array('Eigene Auswahl', $custom), array('Nur notwendige', (int) $t['necessary'])) as $r) {
			$out .= '<tr><td style="' . $td . '">' . $e($r[0]) . '</td><td style="' . $td . 'text-align:right;font-weight:600">' . $e(number_format_i18n($r[1])) . '</td></tr>';
		}
		$out .= '</table>';

		$report = get_option('feuer_cookie_gsc_report', array());
		$gsc    = is_array($report) ? (array) ($report['data']['query'] ?? array()) : array();
		if ($gsc) {
			usort($gsc, static function ($a, $b) {
				return (float) ($b['clicks'] ?? 0) <=> (float) ($a['clicks'] ?? 0);
			});
			$new = $this->new_queries($gsc, $remember);
			$out .= '<h2 style="' . $h2 . '">Google-Suche</h2><p style="margin:0 0 6px;color:#646970;font-size:13px">Search Console ' . $e((string) ($report['from'] ?? '')) . ' – ' . $e((string) ($report['to'] ?? '')) . '</p><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><th style="' . $th . '">Suchbegriff</th><th style="' . $th . 'text-align:right">Klicks</th><th style="' . $th . 'text-align:right">Pos.</th></tr>';
			foreach (array_slice($gsc, 0, 5) as $q) {
				$out .= '<tr><td style="' . $td . '">' . $e($q['key'] ?? '') . '</td><td style="' . $td . 'text-align:right">' . $e(number_format_i18n((float) ($q['clicks'] ?? 0))) . '</td><td style="' . $td . 'text-align:right">' . $e(number_format_i18n((float) ($q['position'] ?? 0), 1)) . '</td></tr>';
			}
			$out .= '</table>';
			if ($new) {
				$out .= '<p style="margin:12px 0 4px;font-size:14px"><strong>Neue Suchbegriffe seit dem letzten Bericht:</strong> ' . $e(implode(', ', array_map(static function ($q) { return (string) ($q['key'] ?? ''); }, array_slice($new, 0, 10)))) . '</p>';
			}
		}

		$notfound = class_exists('Feuer_Cookie_Indexing') ? Feuer_Cookie_Indexing::instance()->top_notfound((string) $period['from'], (string) $period['to'], 5) : array();
		if ($notfound) {
			$out .= '<h2 style="' . $h2 . '">Seiten nicht gefunden (404)</h2><table role="presentation" width="100%" cellpadding="0" cellspacing="0">';
			foreach ($notfound as $row) {
				$out .= '<tr><td style="' . $td . '">' . $e($row['request_path']) . '</td><td style="' . $td . 'text-align:right;font-weight:600">' . $e(number_format_i18n((int) $row['hits'])) . '</td></tr>';
			}
			$out .= '</table>';
		}

		$out .= '<p style="margin:28px 0 0"><a href="' . esc_url($link) . '" style="display:inline-block;background:#1d2327;color:#fff;text-decoration:none;padding:10px 16px;border-radius:8px;font-weight:600">Statistik öffnen</a></p>';
		$out .= '<p style="margin:20px 0 0;color:#646970;font-size:12px;line-height:1.5">Der Bericht enthält nur Summen ohne IP-Adressen oder Sitzungskennungen. Werte nach Statistik-Einwilligung; anonyme Aufrufe ohne Cookie. Empfänger und Rhythmus ändern Sie unter Feuer-Cookie → Berichte &amp; Wartung.</p>';
		$out .= '</td></tr><tr><td style="padding:14px 24px;background:#f6f7f7;color:#646970;font-size:12px">Feuer-Cookie ' . $e(FEUER_COOKIE_VERSION) . ' · Entwickler: ' . $e(FEUER_COOKIE_AUTHOR) . ' · <a href="' . esc_url(FEUER_COOKIE_AUTHOR_URL) . '" style="color:#646970">wdmin.com</a></td></tr>';
		$out .= '</table></td></tr></table></body></html>';
		return $out;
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
		check_admin_referer('feuer_cookie_reports_save');
		$recipients = Feuer_Cookie_Options::parse_recipients((string) wp_unslash($_POST['report_recipients'] ?? ''));
		$freq       = sanitize_key((string) wp_unslash($_POST['report_frequency'] ?? 'weekly'));
		Feuer_Cookie_Options::update(array(
			'report_enabled'    => ! empty($_POST['report_enabled']) && $recipients ? 1 : 0,
			'report_recipients' => implode(', ', $recipients),
			'report_frequency'  => in_array($freq, array('weekly', 'monthly'), true) ? $freq : 'weekly',
			'report_weekday'    => max(1, min(7, absint($_POST['report_weekday'] ?? 1))),
			'report_hour'       => max(0, min(23, absint($_POST['report_hour'] ?? 7))),
			'rollup_months'     => max(13, min(120, absint($_POST['rollup_months'] ?? 25))),
			'notfound_tracking' => empty($_POST['notfound_tracking']) ? 0 : 1,
			'integrity_check'   => empty($_POST['integrity_check']) ? 0 : 1,
			'cache_compat'      => empty($_POST['cache_compat']) ? 0 : 1,
		));
		$notice = (! empty($_POST['report_enabled']) && ! $recipients) ? 'report_no_recipient' : 'report_saved';
		wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => $notice), admin_url('admin.php')));
		exit;
	}

	/**
	 * Testbericht senden.
	 *
	 * @return void
	 */
	public function handle_test() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_report_test');
		$freq = 'monthly' === Feuer_Cookie_Options::value('report_frequency') ? 'monthly' : 'weekly';
		$ok   = $this->send($freq, true);
		wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => $ok ? 'report_test_ok' : 'report_test_fail'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Vorschau im Browser.
	 *
	 * @return void
	 */
	public function handle_preview() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_report_preview');
		$freq = 'monthly' === sanitize_key((string) wp_unslash($_GET['frequency'] ?? '')) ? 'monthly' : ('monthly' === Feuer_Cookie_Options::value('report_frequency') ? 'monthly' : 'weekly');
		nocache_headers();
		header('Content-Type: text/html; charset=utf-8');
		echo $this->build_html(self::report_period($freq), $freq, false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with escaping above.
		exit;
	}

	/**
	 * Hinweistext.
	 *
	 * @param string $code Kennung.
	 * @return array{0:string,1:string}|null
	 */
	public static function notice($code) {
		$map = array(
			'report_saved'        => array('success', 'Einstellungen gespeichert.'),
			'report_no_recipient' => array('error', 'Bitte mindestens eine gültige E-Mail-Adresse eintragen. Der Bericht bleibt ausgeschaltet.'),
			'report_test_ok'      => array('success', 'Testbericht wurde an WordPress zum Versand übergeben.'),
			'report_test_fail'    => array('error', 'Testbericht konnte nicht gesendet werden. Prüfen Sie Empfänger und den E-Mail-Versand von WordPress (z. B. SMTP-Plugin).'),
			'rollup_done'         => array('success', 'Tagessummen wurden aktualisiert.'),
			'cache_flushed'       => array('success', 'Berichts-Cache wurde geleert.'),
			'integrity_done'      => array('success', 'Dateiprüfung abgeschlossen.'),
		);
		return $map[ $code ] ?? null;
	}

	/**
	 * Seite „Berichte & Wartung“.
	 *
	 * @return void
	 */
	public function render_page() {
		if (! current_user_can('manage_options')) {
			return;
		}
		$plugin = Feuer_Cookie_Plugin::instance();
		$o      = Feuer_Cookie_Options::get();
		$last   = (array) get_option('feuer_cookie_report_last_result', array());
		$next   = wp_next_scheduled(self::TICK_HOOK);
		$days   = array(1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag', 7 => 'Sonntag');
		$plugin->render_admin_header('Berichte & Wartung', 'Statistikbericht per E-Mail, Langzeit-Tagessummen, Cache, Dateiprüfung und Kompatibilität mit Cache-Plugins.');
		$notice = self::notice(sanitize_key((string) wp_unslash($_GET['fc2_notice'] ?? '')));
		if ($notice) {
			echo '<div class="notice notice-' . esc_attr($notice[0]) . ' is-dismissible"><p>' . esc_html($notice[1]) . '</p></div>';
		}
		$preview_week  = wp_nonce_url(add_query_arg(array('action' => 'feuer_cookie_report_preview', 'frequency' => 'weekly'), admin_url('admin-post.php')), 'feuer_cookie_report_preview');
		$preview_month = wp_nonce_url(add_query_arg(array('action' => 'feuer_cookie_report_preview', 'frequency' => 'monthly'), admin_url('admin-post.php')), 'feuer_cookie_report_preview');
		?>
		<div class="fc2">
		<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
			<?php wp_nonce_field('feuer_cookie_reports_save'); ?>
			<input type="hidden" name="action" value="feuer_cookie_reports_save">
			<section class="fc2-panel">
				<h2>Statistikbericht per E-Mail</h2>
				<p class="fc2-sub">Kennzahlen, beliebte Seiten, Herkunft, Einwilligungen, Google-Suche und 404-Fehler im Vergleich zur Vorwoche bzw. zum Vormonat. Nur Summen, keine personenbezogenen Daten.</p>
				<table class="form-table fc2-form-table" role="presentation">
					<tr><th scope="row">Bericht senden</th><td><label><input type="checkbox" name="report_enabled" value="1" <?php checked((int) $o['report_enabled'], 1); ?>> Automatisch versenden</label></td></tr>
					<tr><th scope="row"><label for="fc2-recipients">Empfänger</label></th><td><input type="text" class="regular-text" id="fc2-recipients" name="report_recipients" value="<?php echo esc_attr((string) $o['report_recipients']); ?>" autocomplete="off"><p class="description">Bis zu 10 Adressen, durch Komma getrennt.</p></td></tr>
					<tr><th scope="row"><label for="fc2-frequency">Rhythmus</label></th><td><select id="fc2-frequency" name="report_frequency"><option value="weekly" <?php selected($o['report_frequency'], 'weekly'); ?>>Wöchentlich (letzte 7 Tage)</option><option value="monthly" <?php selected($o['report_frequency'], 'monthly'); ?>>Monatlich (am 1., Vormonat)</option></select></td></tr>
					<tr><th scope="row"><label for="fc2-weekday">Wochentag</label></th><td><select id="fc2-weekday" name="report_weekday"><?php foreach ($days as $n => $name) : ?><option value="<?php echo (int) $n; ?>" <?php selected((int) $o['report_weekday'], $n); ?>><?php echo esc_html($name); ?></option><?php endforeach; ?></select> <label for="fc2-hour">ab</label> <select id="fc2-hour" name="report_hour"><?php for ($h = 0; $h < 24; $h++) : ?><option value="<?php echo (int) $h; ?>" <?php selected((int) $o['report_hour'], $h); ?>><?php echo esc_html(str_pad((string) $h, 2, '0', STR_PAD_LEFT) . ':00 Uhr'); ?></option><?php endfor; ?></select><p class="description">Der Versand läuft über WP-Cron. Auf Websites mit wenigen Besuchern kann die E-Mail später ankommen, wenn kein Server-Cron eingerichtet ist.</p></td></tr>
					<tr><th scope="row">Letzter Versand</th><td><?php echo $last ? esc_html(($last['test'] ? 'Test · ' : '') . $last['at'] . ' · ' . ($last['ok'] ? 'übergeben' : 'fehlgeschlagen') . ' · ' . (int) $last['to'] . ' Empfänger') : 'Noch nicht gesendet.'; ?><?php if ($next) : ?><br><span class="description">Nächste Prüfung: <?php echo esc_html(wp_date('d.m.Y H:i', $next)); ?></span><?php endif; ?></td></tr>
				</table>
				<p class="fc2-actions">
					<a class="button" href="<?php echo esc_url($preview_week); ?>" target="_blank" rel="noopener">Vorschau Wochenbericht</a>
					<a class="button" href="<?php echo esc_url($preview_month); ?>" target="_blank" rel="noopener">Vorschau Monatsbericht</a>
					<button type="submit" class="button" form="fc2-report-test">Testbericht senden</button>
				</p>
			</section>

			<section class="fc2-panel">
				<h2>Datenpflege</h2>
				<p class="fc2-sub">Rohdaten werden nach <?php echo esc_html((string) max(30, min(365, (int) ($plugin->get_settings()['analytics_retention_days'] ?? 90)))); ?> Tagen gelöscht (Einstellungen → Speicherung &amp; Betrieb). Vorher werden sie zu Tagessummen ohne Sitzungskennung und IP verdichtet.</p>
				<table class="form-table fc2-form-table" role="presentation">
					<tr><th scope="row"><label for="fc2-rollup">Tagessummen aufbewahren</label></th><td><input type="number" id="fc2-rollup" name="rollup_months" min="13" max="120" value="<?php echo esc_attr((string) $o['rollup_months']); ?>"> Monate <p class="description">Mindestens 13 Monate, damit der Vorjahresvergleich funktioniert.</p></td></tr>
					<tr><th scope="row">Stand</th><td><?php echo esc_html($this->rollup_status()); ?></td></tr>
					<tr><th scope="row">404-Zähler</th><td><label><input type="checkbox" name="notfound_tracking" value="1" <?php checked((int) $o['notfound_tracking'], 1); ?>> Nicht gefundene Seiten anonym zählen (Pfad und Anzahl je Tag, ohne Cookie und IP)</label></td></tr>
				</table>
			</section>

			<section class="fc2-panel">
				<h2>Sicherheit und Kompatibilität</h2>
				<table class="form-table fc2-form-table" role="presentation">
					<tr><th scope="row">Dateiprüfung</th><td><label><input type="checkbox" name="integrity_check" value="1" <?php checked((int) $o['integrity_check'], 1); ?>> Wöchentlich prüfen, ob Plugin-Dateien verändert wurden</label><?php Feuer_Cookie_Maintenance::instance()->render_integrity_status(); ?></td></tr>
					<tr><th scope="row">Cache-Plugins und CDN</th><td><label><input type="checkbox" name="cache_compat" value="1" <?php checked((int) $o['cache_compat'], 1); ?>> Seiten von Besuchern mit Einwilligung nicht im Seiten-Cache speichern</label><?php Feuer_Cookie_Cache_Compat::instance()->render_status(); ?></td></tr>
				</table>
			</section>
			<p><button type="submit" class="button button-primary button-large">Einstellungen speichern</button></p>
		</form>
		<form id="fc2-report-test" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('feuer_cookie_report_test'); ?><input type="hidden" name="action" value="feuer_cookie_report_test"></form>
		<section class="fc2-panel">
			<h2>Werkzeuge</h2>
			<div class="fc2-actions">
				<?php Feuer_Cookie_Maintenance::instance()->render_tool_buttons(); ?>
			</div>
		</section>
		</div>
		<?php
		$plugin->render_admin_footer();
	}

	/**
	 * Stand der Tagessummen.
	 *
	 * @return string
	 */
	private function rollup_status() {
		global $wpdb;
		$plugin = Feuer_Cookie_Plugin::instance();
		if (! $plugin->table_exists('rollup')) {
			return 'Tabelle fehlt. Bitte Statusseite öffnen und Datenbank reparieren.';
		}
		$table = $plugin->table_sql('rollup');
		$row   = $wpdb->get_row("SELECT MIN(day) AS a, MAX(day) AS b, COUNT(DISTINCT day) AS n FROM {$table} WHERE dim = 'meta'", ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (empty($row['n'])) {
			return 'Noch keine Tagessummen. Sie entstehen jede Nacht und beim Öffnen der Statistik.';
		}
		return number_format_i18n((int) $row['n']) . ' Tage verdichtet, ' . wp_date('d.m.Y', strtotime((string) $row['a'])) . ' bis ' . wp_date('d.m.Y', strtotime((string) $row['b'])) . '.';
	}
}
