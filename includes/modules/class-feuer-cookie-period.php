<?php
/**
 * Feuer-Cookie 2.0 – Zeitraum, Gruppierung und Vergleich.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Zeitraum aus der Anfrage auflösen.
 */
final class Feuer_Cookie_Period {

	/**
	 * Vordefinierte Zeiträume.
	 *
	 * @return array<string,string>
	 */
	public static function presets() {
		return array(
			'today'     => 'Heute',
			'7'         => '7 Tage',
			'30'        => '30 Tage',
			'90'        => '90 Tage',
			'365'       => '12 Monate',
			'month'     => 'Dieser Monat',
			'lastmonth' => 'Letzter Monat',
			'year'      => 'Dieses Jahr',
		);
	}

	/**
	 * Gruppierungen.
	 *
	 * @return array<string,string>
	 */
	public static function groups() {
		return array(
			'auto'  => 'Automatisch',
			'day'   => 'Tage',
			'week'  => 'Wochen',
			'month' => 'Monate',
		);
	}

	/**
	 * Vergleichsarten.
	 *
	 * @return array<string,string>
	 */
	public static function compares() {
		return array(
			'prev' => 'Vorzeitraum',
			'year' => 'Vorjahr',
			'none' => 'Kein Vergleich',
		);
	}

	/**
	 * Zeitraum aus GET-Parametern.
	 *
	 * @return array<string,mixed>
	 */
	public static function from_request() {
		$range   = sanitize_key((string) wp_unslash($_GET['range'] ?? ''));
		$legacy  = absint(wp_unslash($_GET['days'] ?? 0));
		if ('' === $range && in_array($legacy, array(7, 30, 90, 365), true)) {
			$range = (string) $legacy;
		}
		$from    = self::sanitize_day((string) wp_unslash($_GET['from'] ?? ''));
		$to      = self::sanitize_day((string) wp_unslash($_GET['to'] ?? ''));
		$group   = sanitize_key((string) wp_unslash($_GET['group'] ?? 'auto'));
		$compare = sanitize_key((string) wp_unslash($_GET['compare'] ?? 'prev'));
		return self::resolve($range, $from, $to, $group, $compare);
	}

	/**
	 * Datum prüfen.
	 *
	 * @param string $day Eingabe.
	 * @return string
	 */
	public static function sanitize_day($day) {
		if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)) {
			return '';
		}
		$parts = array_map('intval', explode('-', $day));
		return checkdate($parts[1], $parts[2], $parts[0]) ? $day : '';
	}

	/**
	 * Zeitraum berechnen.
	 *
	 * @param string $range   Voreinstellung oder "custom".
	 * @param string $from    Eigener Beginn.
	 * @param string $to      Eigenes Ende.
	 * @param string $group   auto|day|week|month.
	 * @param string $compare prev|year|none.
	 * @return array<string,mixed>
	 */
	public static function resolve($range, $from = '', $to = '', $group = 'auto', $compare = 'prev') {
		$today = Feuer_Cookie_Rollup::today();
		$tz    = wp_timezone();
		$now   = new DateTimeImmutable($today, $tz);

		if ('custom' === $range && $from && $to) {
			if ($from > $to) {
				list($from, $to) = array($to, $from);
			}
			if ($to > $today) {
				$to = $today;
			}
			// Höchstens drei Jahre auf einmal.
			$min = $now->modify('-3 years')->format('Y-m-d');
			if ($from < $min) {
				$from = $min;
			}
			$label = wp_date('d.m.Y', strtotime($from)) . ' – ' . wp_date('d.m.Y', strtotime($to));
		} else {
			if (! isset(self::presets()[ $range ])) {
				$range = '30';
			}
			switch ($range) {
				case 'today':
					$from = $today;
					$to   = $today;
					break;
				case 'month':
					$from = $now->modify('first day of this month')->format('Y-m-d');
					$to   = $today;
					break;
				case 'lastmonth':
					$from = $now->modify('first day of last month')->format('Y-m-d');
					$to   = $now->modify('last day of last month')->format('Y-m-d');
					break;
				case 'year':
					$from = $now->format('Y') . '-01-01';
					$to   = $today;
					break;
				default:
					$n    = (int) $range;
					$from = $now->modify('-' . ($n - 1) . ' days')->format('Y-m-d');
					$to   = $today;
			}
			$label = self::presets()[ $range ];
		}

		$days = (int) round(((new DateTimeImmutable($to, $tz))->getTimestamp() - (new DateTimeImmutable($from, $tz))->getTimestamp()) / DAY_IN_SECONDS) + 1;

		if (! isset(self::groups()[ $group ])) {
			$group = 'auto';
		}
		$granularity = $group;
		if ('auto' === $group) {
			$granularity = $days <= 45 ? 'day' : ($days <= 200 ? 'week' : 'month');
		}

		if (! isset(self::compares()[ $compare ])) {
			$compare = 'prev';
		}
		$cmp_from = '';
		$cmp_to   = '';
		if ('prev' === $compare) {
			$cmp_to   = (new DateTimeImmutable($from, $tz))->modify('-1 day')->format('Y-m-d');
			$cmp_from = (new DateTimeImmutable($cmp_to, $tz))->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
		} elseif ('year' === $compare) {
			$cmp_from = (new DateTimeImmutable($from, $tz))->modify('-1 year')->format('Y-m-d');
			$cmp_to   = (new DateTimeImmutable($to, $tz))->modify('-1 year')->format('Y-m-d');
		}

		return array(
			'range'       => 'custom' === $range ? 'custom' : $range,
			'from'        => $from,
			'to'          => $to,
			'days'        => max(1, $days),
			'label'       => $label,
			'group'       => $group,
			'granularity' => $granularity,
			'compare'     => $compare,
			'cmp_from'    => $cmp_from,
			'cmp_to'      => $cmp_to,
		);
	}

	/**
	 * URL-Parameter für einen Zeitraum.
	 *
	 * @param array<string,mixed> $period   Zeitraum.
	 * @param array<string,mixed> $override Änderungen.
	 * @return array<string,string>
	 */
	public static function query_args($period, $override = array()) {
		$args = array(
			'range'   => (string) $period['range'],
			'group'   => (string) $period['group'],
			'compare' => (string) $period['compare'],
		);
		if ('custom' === $period['range']) {
			$args['from'] = (string) $period['from'];
			$args['to']   = (string) $period['to'];
		}
		$args = array_merge($args, $override);
		if ('custom' !== ($args['range'] ?? '')) {
			unset($args['from'], $args['to']);
		}
		return $args;
	}
}
