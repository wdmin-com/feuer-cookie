<?php
/**
 * Feuer-Cookie 2.0 – Einstellungen der Zusatzmodule.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Gemeinsame Option für Berichte, Indexierung, Datenpflege und Scanner.
 * Getrennt von den Consent-Einstellungen, damit Änderungen hier keine
 * neue Einwilligung der Besucher auslösen.
 */
final class Feuer_Cookie_Options {

	const OPTION = 'feuer_cookie_v2_settings';

	/**
	 * Standardwerte.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return array(
			'report_enabled'    => 0,
			'report_recipients' => (string) get_option('admin_email'),
			'report_frequency'  => 'weekly',
			'report_weekday'    => 1,
			'report_hour'       => 7,
			'rollup_months'     => 25,
			'indexnow_enabled'  => 0,
			'indexnow_key'      => '',
			'notfound_tracking' => 1,
			'integrity_check'   => 1,
			'cache_compat'      => 1,
		);
	}

	/**
	 * Aktuelle Werte.
	 *
	 * @return array<string,mixed>
	 */
	public static function get() {
		$stored = get_option(self::OPTION, array());
		return array_merge(self::defaults(), is_array($stored) ? $stored : array());
	}

	/**
	 * Einen Wert lesen.
	 *
	 * @param string $key     Schlüssel.
	 * @param mixed  $default Fallback.
	 * @return mixed
	 */
	public static function value($key, $default = null) {
		$all = self::get();
		return array_key_exists($key, $all) ? $all[ $key ] : $default;
	}

	/**
	 * Werte zusammenführen und speichern.
	 *
	 * @param array<string,mixed> $values Neue Werte.
	 * @return void
	 */
	public static function update($values) {
		update_option(self::OPTION, array_merge(self::get(), (array) $values), false);
	}

	/**
	 * Empfängerliste prüfen (Komma, Semikolon oder Zeilenumbruch).
	 *
	 * @param string $raw Eingabe.
	 * @return array<int,string>
	 */
	public static function parse_recipients($raw) {
		$list = preg_split('/[\s,;]+/', (string) $raw);
		$out  = array();
		foreach ((array) $list as $mail) {
			$mail = sanitize_email($mail);
			if ($mail && is_email($mail)) {
				$out[] = $mail;
			}
		}
		return array_values(array_unique(array_slice($out, 0, 10)));
	}
}
