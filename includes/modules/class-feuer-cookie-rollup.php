<?php
/**
 * Feuer-Cookie 2.0 – Tagessummen (Rollup) und Zeitraumdaten.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * Rohdaten (Ereignisse mit Sitzungskennung) werden nach Ablauf der
 * Speicherfrist gelöscht. Vorher verdichtet dieses Modul jeden
 * abgeschlossenen Tag zu Summen ohne Sitzungskennung oder IP. Die
 * Statistik liest abgeschlossene Tage aus den Summen und nur den
 * heutigen Tag aus den Rohdaten. Dadurch bleibt die Ereignistabelle
 * klein und auch ein Jahr lädt schnell.
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Rollup und Datenabfrage für beliebige Zeiträume.
 */
final class Feuer_Cookie_Rollup {

	const CURSOR_OPTION  = 'feuer_cookie_rollup_cursor';
	const CACHE_VERSION  = 'feuer_cookie_rollup_cache_version';
	const CRON_HOOK      = 'feuer_cookie_rollup_daily';

	/**
	 * Dimensionen mit Ranglisten.
	 *
	 * @var array<int,string>
	 */
	const RANK_DIMS = array('page', 'channel', 'source', 'campaign', 'landing', 'referrer', 'device', 'browser', 'os', 'country', 'engage', 'scroll', 'robot');

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Rollup|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Rollup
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
		add_action('feuer_cookie_before_cleanup', array($this, 'run_before_cleanup'));
		add_action(self::CRON_HOOK, array($this, 'run_cron'));
		add_action('init', array($this, 'maybe_schedule'));
	}

	/**
	 * Täglichen Lauf kurz nach Mitternacht planen.
	 *
	 * @return void
	 */
	public function maybe_schedule() {
		if (! wp_next_scheduled(self::CRON_HOOK)) {
			$next = new DateTimeImmutable('tomorrow 00:20', wp_timezone());
			wp_schedule_event($next->getTimestamp(), 'daily', self::CRON_HOOK);
		}
	}

	/**
	 * Cron-Lauf: bis zu 90 Tage nachtragen, alte Summen löschen.
	 *
	 * @return void
	 */
	public function run_cron() {
		$this->ensure(90);
		$this->purge_old();
	}

	/**
	 * Vor dem Löschen der Rohdaten alle offenen Tage verdichten.
	 *
	 * @return void
	 */
	public function run_before_cleanup() {
		$this->ensure(400);
		$this->purge_old();
	}

	/**
	 * Plugin-Instanz.
	 *
	 * @return Feuer_Cookie_Plugin
	 */
	private function plugin() {
		return Feuer_Cookie_Plugin::instance();
	}

	/**
	 * Heutiges Datum (Website-Zeitzone).
	 *
	 * @return string
	 */
	public static function today() {
		return current_time('Y-m-d');
	}

	/**
	 * Datum verschieben.
	 *
	 * @param string $day    Y-m-d.
	 * @param string $modify z. B. "+1 day".
	 * @return string
	 */
	public static function shift($day, $modify) {
		return (new DateTimeImmutable($day, wp_timezone()))->modify($modify)->format('Y-m-d');
	}

	/**
	 * Fehlende abgeschlossene Tage verdichten.
	 *
	 * @param int $max_days Höchstens so viele Tage in diesem Lauf.
	 * @return int Anzahl verdichteter Tage.
	 */
	public function ensure($max_days = 31) {
		$plugin = $this->plugin();
		if (! $plugin->table_exists('rollup') || ! $plugin->table_exists('events')) {
			return 0;
		}
		$yesterday = self::shift(self::today(), '-1 day');
		$cursor    = (string) get_option(self::CURSOR_OPTION, '');
		if ('' !== $cursor) {
			global $wpdb;
			$rollup_table = $plugin->table_sql('rollup');
			// Tabelle neu angelegt oder geleert: von vorn verdichten.
			if (! $wpdb->get_var("SELECT 1 FROM {$rollup_table} LIMIT 1")) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$cursor = '';
			}
		}
		if ('' === $cursor) {
			$first = $this->oldest_raw_day();
			if ('' === $first) {
				update_option(self::CURSOR_OPTION, $yesterday, false);
				return 0;
			}
			$cursor = self::shift($first, '-1 day');
		}
		$done = 0;
		$day  = self::shift($cursor, '+1 day');
		while ($day <= $yesterday && $done < max(1, (int) $max_days)) {
			$this->store_day($day);
			update_option(self::CURSOR_OPTION, $day, false);
			$day = self::shift($day, '+1 day');
			$done++;
		}
		if ($done > 0) {
			update_option(self::CACHE_VERSION, (int) get_option(self::CACHE_VERSION, 0) + 1, false);
		}
		return $done;
	}

	/**
	 * Ältester Tag mit Rohdaten.
	 *
	 * @return string
	 */
	private function oldest_raw_day() {
		global $wpdb;
		$plugin = $this->plugin();
		$days   = array();
		$events = $plugin->table_sql('events');
		$days[] = (string) $wpdb->get_var("SELECT DATE(MIN(created_at)) FROM {$events}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ($plugin->table_exists('daily_stats')) {
			$stats  = $plugin->table_sql('daily_stats');
			$days[] = (string) $wpdb->get_var("SELECT MIN(day) FROM {$stats}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		if ($plugin->table_exists('traffic')) {
			$traffic = $plugin->table_sql('traffic');
			$days[]  = (string) $wpdb->get_var("SELECT MIN(day) FROM {$traffic}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$days = array_filter($days, static function ($d) {
			return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $d);
		});
		return $days ? min($days) : '';
	}

	/**
	 * Einen Tag neu berechnen und speichern.
	 *
	 * @param string $day Y-m-d.
	 * @return void
	 */
	public function store_day($day) {
		global $wpdb;
		$table = $this->plugin()->table_sql('rollup');
		$rows  = $this->compute_day($day);
		$wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE day = %s", $day)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows[] = array('meta', 'done', 1, 0);
		foreach (array_chunk($rows, 200) as $chunk) {
			$values = array();
			$args   = array();
			foreach ($chunk as $row) {
				$values[] = '(%s, %s, %s, %d, %d)';
				array_push($args, $day, substr((string) $row[0], 0, 16), mb_substr((string) $row[1], 0, 191), max(0, (int) $row[2]), max(0, (int) $row[3]));
			}
			$sql = "INSERT INTO {$table} (day, dim, label, views, sessions) VALUES " . implode(',', $values)
				. ' ON DUPLICATE KEY UPDATE views = views + VALUES(views), sessions = sessions + VALUES(sessions)';
			$wpdb->query($wpdb->prepare($sql, $args)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
	}

	/**
	 * Summen eines Tages aus den Rohdaten berechnen.
	 *
	 * @param string $day Y-m-d.
	 * @return array<int,array{0:string,1:string,2:int,3:int}>
	 */
	public function compute_day($day) {
		global $wpdb;
		$plugin = $this->plugin();
		$events = $plugin->table_sql('events');
		$from   = $day . ' 00:00:00';
		$to     = self::shift($day, '+1 day') . ' 00:00:00';
		$out    = array();
		$pv     = "request_type = 'page_view' AND created_at >= %s AND created_at < %s";

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) AS v, COUNT(DISTINCT session_token) AS s FROM {$events} WHERE {$pv}", $from, $to), ARRAY_A);
		if ((int) ($total['v'] ?? 0) > 0) {
			$out[] = array('total', '', (int) $total['v'], (int) $total['s']);
			$bounce = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM (SELECT session_token FROM {$events} WHERE {$pv} GROUP BY session_token HAVING COUNT(*) = 1) AS b", $from, $to));
			$out[] = array('bounce', '', 0, $bounce);

			foreach (array('page' => 'request_path', 'device' => 'device_type', 'browser' => 'browser_name', 'os' => 'os_name', 'country' => 'country_code') as $dim => $column) {
				$rows = (array) $wpdb->get_results($wpdb->prepare("SELECT {$column} AS l, COUNT(*) AS v, COUNT(DISTINCT session_token) AS s FROM {$events} WHERE {$pv} AND {$column} IS NOT NULL AND {$column} <> '' GROUP BY {$column}", $from, $to), ARRAY_A);
				foreach ($rows as $row) {
					$out[] = array($dim, (string) $row['l'], (int) $row['v'], (int) $row['s']);
				}
			}

			// Erster Seitenaufruf je Sitzung an diesem Tag: Herkunft und Einstieg.
			$first = (array) $wpdb->get_results($wpdb->prepare(
				"SELECT e.request_path, e.referrer_path, e.traffic_channel, e.traffic_source, e.traffic_campaign
				FROM {$events} e JOIN (SELECT MIN(id) AS id FROM {$events} WHERE {$pv} GROUP BY session_token) f ON f.id = e.id",
				$from,
				$to
			), ARRAY_A);
			$counts = array();
			foreach ($first as $row) {
				$pairs = array(
					'landing'  => (string) ($row['request_path'] ?? ''),
					'referrer' => (string) ($row['referrer_path'] ?? ''),
					'channel'  => (string) ($row['traffic_channel'] ?? ''),
					'source'   => (string) ($row['traffic_source'] ?? ''),
					'campaign' => (string) ($row['traffic_campaign'] ?? ''),
				);
				if ('' === $pairs['channel']) {
					$pairs['channel'] = '' !== $pairs['referrer'] ? 'referral' : 'direct';
				}
				foreach ($pairs as $dim => $label) {
					if ('' === $label) {
						continue;
					}
					$counts[ $dim ][ $label ] = ($counts[ $dim ][ $label ] ?? 0) + 1;
				}
			}
			foreach ($counts as $dim => $labels) {
				foreach ($labels as $label => $n) {
					$out[] = array($dim, (string) $label, (int) $n, (int) $n);
				}
			}
		}

		// Aktivität und Scrolltiefe je Seite.
		$eng = (array) $wpdb->get_results($wpdb->prepare("SELECT request_path, meta_json FROM {$events} WHERE request_type = 'page_engagement' AND is_robot = 0 AND created_at >= %s AND created_at < %s", $from, $to), ARRAY_A);
		$agg = array();
		foreach ($eng as $row) {
			$meta = json_decode((string) ($row['meta_json'] ?? ''), true);
			if (! is_array($meta)) {
				continue;
			}
			$path = (string) ($row['request_path'] ?? '/');
			$agg[ $path ]['a'] = ($agg[ $path ]['a'] ?? 0) + max(0, min(3600, (int) ($meta['active_seconds'] ?? 0)));
			$agg[ $path ]['s'] = ($agg[ $path ]['s'] ?? 0) + max(0, min(100, (int) ($meta['scroll_depth'] ?? 0)));
			$agg[ $path ]['n'] = ($agg[ $path ]['n'] ?? 0) + 1;
		}
		foreach ($agg as $path => $a) {
			$out[] = array('engage', (string) $path, (int) $a['a'], (int) $a['n']);
			$out[] = array('scroll', (string) $path, (int) $a['s'], (int) $a['n']);
		}

		// Einwilligungen.
		$consents = (array) $wpdb->get_results($wpdb->prepare("SELECT request_type, COUNT(*) AS n FROM {$events} WHERE request_type LIKE %s AND created_at >= %s AND created_at < %s GROUP BY request_type", 'consent\_%', $from, $to), ARRAY_A);
		foreach ($consents as $row) {
			$out[] = array('consent', substr((string) $row['request_type'], 8), (int) $row['n'], 0);
		}

		// Bannereinblendungen.
		if ($plugin->table_exists('daily_stats')) {
			$stats  = $plugin->table_sql('daily_stats');
			$banner = (int) $wpdb->get_var($wpdb->prepare("SELECT COALESCE(SUM(banner_views), 0) FROM {$stats} WHERE day = %s", $day));
			if ($banner > 0) {
				$out[] = array('banner', '', $banner, 0);
			}
		}

		// Anonyme Aufrufe und Suchroboter.
		if ($plugin->table_exists('traffic')) {
			$traffic = $plugin->table_sql('traffic');
			$rows    = (array) $wpdb->get_results($wpdb->prepare("SELECT visitor_type, bot_name, SUM(views) AS v FROM {$traffic} WHERE day = %s GROUP BY visitor_type, bot_name", $day), ARRAY_A);
			foreach ($rows as $row) {
				if ('browser' === (string) $row['visitor_type']) {
					$out[] = array('anon', '', (int) $row['v'], 0);
				} elseif ('' !== (string) $row['bot_name']) {
					$out[] = array('robot', (string) $row['bot_name'], (int) $row['v'], 0);
				}
			}
		}
		// phpcs:enable

		// Gleiche Schlüssel zusammenfassen (z. B. mehrere anon-Zeilen).
		$merged = array();
		foreach ($out as $row) {
			$key = $row[0] . "\0" . $row[1];
			if (isset($merged[ $key ])) {
				$merged[ $key ][2] += $row[2];
				$merged[ $key ][3] += $row[3];
			} else {
				$merged[ $key ] = $row;
			}
		}
		return array_values($merged);
	}

	/**
	 * Summen älter als die eingestellte Frist löschen.
	 *
	 * @return void
	 */
	public function purge_old() {
		global $wpdb;
		if (! $this->plugin()->table_exists('rollup')) {
			return;
		}
		$months = max(13, min(120, (int) Feuer_Cookie_Options::value('rollup_months', 25)));
		$cutoff = self::shift(self::today(), '-' . $months . ' months');
		$table  = $this->plugin()->table_sql('rollup');
		$wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE day < %s", $cutoff)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Alle Werte für einen Zeitraum (inklusive beider Tage).
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<string,mixed>
	 */
	public function range($from, $to) {
		$today = self::today();
		if ($to > $today) {
			$to = $today;
		}
		if ($from > $to) {
			$from = $to;
		}
		$version = (int) get_option(self::CACHE_VERSION, 0);
		$key     = 'feuer_cookie_rng_' . md5($from . '|' . $to . '|' . $version);
		$cached  = get_transient($key);
		if (is_array($cached)) {
			return $cached;
		}
		// Offene Tage vor dem Lesen nachtragen (höchstens 31 pro Aufruf).
		if ($this->ensure(31) > 0) {
			$version = (int) get_option(self::CACHE_VERSION, 0);
			$key     = 'feuer_cookie_rng_' . md5($from . '|' . $to . '|' . $version);
		}

		$data = $this->empty_range($from, $to);
		$past_to = min($to, self::shift($today, '-1 day'));
		if ($from <= $past_to) {
			$this->add_rollup_rows($data, $from, $past_to);
		}
		if ($to === $today) {
			$live_key = 'feuer_cookie_today_' . $today;
			$live     = get_transient($live_key);
			if (! is_array($live)) {
				$live = $this->compute_day($today);
				set_transient($live_key, $live, 5 * MINUTE_IN_SECONDS);
			}
			foreach ($live as $row) {
				$this->add_row($data, $today, (string) $row[0], (string) $row[1], (int) $row[2], (int) $row[3]);
			}
		}
		$this->finish($data);
		set_transient($key, $data, $to === $today ? 10 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS);
		return $data;
	}

	/**
	 * Leere Struktur.
	 *
	 * @param string $from Von.
	 * @param string $to   Bis.
	 * @return array<string,mixed>
	 */
	private function empty_range($from, $to) {
		$days = array();
		for ($d = $from; $d <= $to; $d = self::shift($d, '+1 day')) {
			$days[ $d ] = array('views' => 0, 'sessions' => 0, 'banner' => 0, 'consent_yes' => 0, 'consent_no' => 0, 'anon' => 0);
		}
		return array(
			'from'   => $from,
			'to'     => $to,
			'days'   => $days,
			'totals' => array(
				'views' => 0, 'sessions' => 0, 'bounce' => 0, 'banner' => 0, 'anon' => 0,
				'active' => 0, 'active_reports' => 0,
				'accept_all' => 0, 'custom' => 0, 'necessary' => 0, 'service_allow' => 0, 'deleted' => 0,
			),
			'dims'   => array(),
		);
	}

	/**
	 * Summen aus der Rollup-Tabelle addieren.
	 *
	 * @param array<string,mixed> $data Ziel.
	 * @param string              $from Von.
	 * @param string              $to   Bis.
	 * @return void
	 */
	private function add_rollup_rows(&$data, $from, $to) {
		global $wpdb;
		$table = $this->plugin()->table_sql('rollup');
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$daily = (array) $wpdb->get_results($wpdb->prepare(
			"SELECT day, dim, label, views, sessions FROM {$table} WHERE day BETWEEN %s AND %s AND dim IN ('total','bounce','banner','anon','consent')",
			$from,
			$to
		), ARRAY_A);
		foreach ($daily as $row) {
			$this->add_row($data, (string) $row['day'], (string) $row['dim'], (string) $row['label'], (int) $row['views'], (int) $row['sessions']);
		}
		$ranked = (array) $wpdb->get_results($wpdb->prepare(
			"SELECT dim, label, SUM(views) AS views, SUM(sessions) AS sessions FROM {$table} WHERE day BETWEEN %s AND %s AND dim IN ('" . implode("','", self::RANK_DIMS) . "') GROUP BY dim, label",
			$from,
			$to
		), ARRAY_A);
		// phpcs:enable
		foreach ($ranked as $row) {
			$this->add_dim($data, (string) $row['dim'], (string) $row['label'], (int) $row['views'], (int) $row['sessions']);
		}
	}

	/**
	 * Eine Zeile einrechnen.
	 *
	 * @param array<string,mixed> $data     Ziel.
	 * @param string              $day      Tag.
	 * @param string              $dim      Dimension.
	 * @param string              $label    Label.
	 * @param int                 $views    Wert 1.
	 * @param int                 $sessions Wert 2.
	 * @return void
	 */
	private function add_row(&$data, $day, $dim, $label, $views, $sessions) {
		if (! isset($data['days'][ $day ])) {
			return;
		}
		switch ($dim) {
			case 'total':
				$data['days'][ $day ]['views']    += $views;
				$data['days'][ $day ]['sessions'] += $sessions;
				$data['totals']['views']          += $views;
				$data['totals']['sessions']       += $sessions;
				return;
			case 'bounce':
				$data['totals']['bounce'] += $sessions;
				return;
			case 'banner':
				$data['days'][ $day ]['banner'] += $views;
				$data['totals']['banner']       += $views;
				return;
			case 'anon':
				$data['days'][ $day ]['anon'] += $views;
				$data['totals']['anon']       += $views;
				return;
			case 'consent':
				if (isset($data['totals'][ $label ])) {
					$data['totals'][ $label ] += $views;
				}
				if (in_array($label, array('accept_all', 'custom', 'service_allow'), true)) {
					$data['days'][ $day ]['consent_yes'] += $views;
				} elseif ('necessary' === $label) {
					$data['days'][ $day ]['consent_no'] += $views;
				}
				return;
			case 'meta':
				return;
			default:
				$this->add_dim($data, $dim, $label, $views, $sessions);
		}
	}

	/**
	 * Ranglistenwert addieren.
	 *
	 * @param array<string,mixed> $data     Ziel.
	 * @param string              $dim      Dimension.
	 * @param string              $label    Label.
	 * @param int                 $views    Wert 1.
	 * @param int                 $sessions Wert 2.
	 * @return void
	 */
	private function add_dim(&$data, $dim, $label, $views, $sessions) {
		if (! isset($data['dims'][ $dim ][ $label ])) {
			$data['dims'][ $dim ][ $label ] = array('views' => 0, 'sessions' => 0);
		}
		$data['dims'][ $dim ][ $label ]['views']    += $views;
		$data['dims'][ $dim ][ $label ]['sessions'] += $sessions;
	}

	/**
	 * Abschließende Kennzahlen.
	 *
	 * @param array<string,mixed> $data Ziel.
	 * @return void
	 */
	private function finish(&$data) {
		foreach ((array) ($data['dims']['engage'] ?? array()) as $row) {
			$data['totals']['active']         += (int) $row['views'];
			$data['totals']['active_reports'] += (int) $row['sessions'];
		}
		foreach ($data['dims'] as $dim => $rows) {
			$sort = in_array($dim, array('page', 'engage', 'scroll', 'robot'), true) ? 'views' : 'sessions';
			uasort($rows, static function ($a, $b) use ($sort) {
				return (int) $b[ $sort ] <=> (int) $a[ $sort ];
			});
			$data['dims'][ $dim ] = array_slice($rows, 0, 50, true);
		}
	}

	/**
	 * Werte nach Tag, Woche oder Monat bündeln.
	 *
	 * @param array<string,array<string,int>> $days        Tageswerte.
	 * @param string                          $granularity day|week|month.
	 * @return array<int,array<string,mixed>>
	 */
	public static function bucket($days, $granularity) {
		$months  = array('', 'Jan', 'Feb', 'Mär', 'Apr', 'Mai', 'Jun', 'Jul', 'Aug', 'Sep', 'Okt', 'Nov', 'Dez');
		$buckets = array();
		foreach ($days as $day => $values) {
			$date = new DateTimeImmutable($day, wp_timezone());
			if ('week' === $granularity) {
				$key   = $date->format('o-\WW');
				$label = 'KW ' . (int) $date->format('W');
				$long  = 'KW ' . (int) $date->format('W') . ' / ' . $date->format('o');
			} elseif ('month' === $granularity) {
				$key   = $date->format('Y-m');
				$label = $months[ (int) $date->format('n') ] . ' ' . $date->format('y');
				$long  = $months[ (int) $date->format('n') ] . ' ' . $date->format('Y');
			} else {
				$key   = $day;
				$label = $date->format('d.m.');
				$long  = $date->format('d.m.Y');
			}
			if (! isset($buckets[ $key ])) {
				$buckets[ $key ] = array('key' => $key, 'label' => $label, 'long' => $long, 'values' => array());
			}
			foreach ($values as $metric => $value) {
				$buckets[ $key ]['values'][ $metric ] = ($buckets[ $key ]['values'][ $metric ] ?? 0) + (int) $value;
			}
		}
		return array_values($buckets);
	}
}
