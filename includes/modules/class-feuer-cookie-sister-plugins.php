<?php
/**
 * Feuer-Cookie 2.0.4 – Abstimmung mit den Schwester-Plugins
 * Feuer-Einsatzberichte, Feuer-Kontaktformular und Feuer-Mannschaft.
 *
 * Die Schwester-Plugins fragen die Einwilligung über Funktionen und ein
 * JavaScript-Objekt ab, die aus dem früheren „Feuer-Cookie-Analytics“
 * stammen (feuer_cookie_analytics_consent_allows(), window.FeuerCookieConsent).
 * Feuer-Cookie 2.0 bot diese Schnittstellen nicht mehr an. Folge:
 * Turnstile/reCAPTCHA im Kontaktformular wurden nie geladen und die Karte
 * der Einsatzberichte reagierte erst nach einem Neuladen der Seite.
 * Dieses Modul stellt die Schnittstellen wieder bereit und ordnet die
 * Ressourcen den Diensten von Feuer-Cookie zu.
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Schnittstellen für die Schwester-Plugins.
 */
final class Feuer_Cookie_Sister_Plugins {

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Sister_Plugins|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Sister_Plugins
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
		add_filter('feuer_cookie_registered_services', array($this, 'register_services'), 5);
		// 2.0.7: Einwilligung zur Datenverarbeitung im Kontaktformular mit im Consent-Nachweis führen.
		add_action('feuer_kontaktform_ticket_created', array($this, 'record_kontaktform_consent'), 20, 1);
		// 2.0.8: Feuer-Kontaktform (ab 3.10.1) fragt den Datenschutz-Link über diesen Filter ab.
		add_filter('feuer_cookie_privacy_url', array($this, 'provide_privacy_url'));
	}

	/**
	 * Feste Zuordnung: Plugin + Ressource => Dienst (Vendor) und Kategorie.
	 *
	 * @return array<string,array<string,array<string,string>>>
	 */
	public static function resource_map() {
		$map = array(
			'feuer-einsatzberichte' => array(
				'openstreetmap-tiles' => array('vendor' => 'leaflet_osm', 'category' => 'maps'),
			),
			'feuer-kontaktform'     => array(
				'cloudflare-turnstile' => array('vendor' => 'cloudflare_turnstile', 'category' => 'external_media'),
				'google-recaptcha'     => array('vendor' => 'google_recaptcha', 'category' => 'external_media'),
			),
			'feuer-mannschaft'      => array(),
		);

		/**
		 * Weitere Ressourcen, die ein Schwester-Plugin selbst anmeldet
		 * (Format aus Feuer-Cookie-Analytics: name, resources[domain, category]).
		 */
		$integrations = apply_filters('feuer_cookie_analytics_feuer_plugin_integrations', array());
		if (is_array($integrations)) {
			foreach ($integrations as $plugin => $definition) {
				$plugin = sanitize_key((string) $plugin);
				if ('' === $plugin || ! is_array($definition) || empty($definition['resources']) || ! is_array($definition['resources'])) {
					continue;
				}
				foreach ($definition['resources'] as $resource => $info) {
					$resource = sanitize_key((string) $resource);
					if ('' === $resource || isset($map[ $plugin ][ $resource ]) || ! is_array($info)) {
						continue;
					}
					$vendor = '';
					if (! empty($info['domain'])) {
						$vendor = Feuer_Cookie_Plugin::instance()->match_vendor_slug_from_url('https://' . ltrim((string) $info['domain'], '/') . '/');
					}
					$map[ $plugin ][ $resource ] = array(
						'vendor'   => (string) $vendor,
						'category' => '' === $vendor ? 'external_media' : '',
					);
				}
			}
		}

		return $map;
	}

	/**
	 * Zuordnung für frontend.js (ohne Besucherdaten, cache-sicher).
	 *
	 * @return array<string,array<string,array<string,string>>>
	 */
	public static function js_resource_map() {
		return self::resource_map();
	}

	/**
	 * Prüft die Einwilligung für eine Ressource eines Schwester-Plugins.
	 *
	 * @param string $plugin   Plugin-Slug.
	 * @param string $resource Ressourcen-Slug.
	 * @return bool
	 */
	public static function allows($plugin, $resource) {
		$plugin   = sanitize_key((string) $plugin);
		$resource = sanitize_key((string) $resource);
		$map      = self::resource_map();
		$core     = Feuer_Cookie_Plugin::instance();

		if (! isset($map[ $plugin ][ $resource ])) {
			// Unbekannte Ressource: ohne Zuordnung nichts Externes freigeben.
			return false;
		}

		$entry = $map[ $plugin ][ $resource ];
		if (! empty($entry['vendor'])) {
			return $core->has_vendor_consent((string) $entry['vendor']);
		}
		if ('necessary' === ($entry['category'] ?? '')) {
			return true;
		}

		return ! empty($entry['category']) && $core->has_category_consent((string) $entry['category']);
	}

	/**
	 * Dienste der Schwester-Plugins im Einstellungsdialog anzeigen, damit
	 * Besucher sie erlauben können (sonst bliebe z. B. reCAPTCHA immer gesperrt).
	 *
	 * @param array<string,array<string,mixed>> $services Dienste.
	 * @return array<string,array<string,mixed>>
	 */
	public function register_services($services) {
		if (! is_array($services)) {
			return $services;
		}
		$kontakt = self::kontaktform_settings();
		if (! empty($kontakt['turnstile_enabled']) && ! isset($services['cloudflare_turnstile'])) {
			$services['cloudflare_turnstile'] = array(
				'label'          => 'Cloudflare Turnstile',
				'category'       => 'external_media',
				'provider'       => 'Cloudflare, Inc.',
				'purpose'        => 'Schutz des Kontaktformulars vor automatisierten Anfragen.',
				'privacy_url'    => 'https://www.cloudflare.com/de-de/privacypolicy/',
				'domains'        => array('challenges.cloudflare.com'),
				'cookies'        => array(),
				'required'       => false,
				'always_visible' => true,
			);
		}
		if (! empty($kontakt['recaptcha_enabled']) && empty($kontakt['turnstile_enabled']) && isset($services['google_recaptcha'])) {
			$services['google_recaptcha']['always_visible'] = true;
		}
		if (defined('FEU_EINSATZ_VERSION') && isset($services['leaflet_osm'])) {
			$services['leaflet_osm']['always_visible'] = true;
		}
		return $services;
	}

	/**
	 * 2.0.7: Hat ein Absender im Kontaktformular der Verarbeitung seiner Daten
	 * zugestimmt, wird das im Consent-Nachweis von Feuer-Cookie festgehalten.
	 * Gelesen wird die gespeicherte Anfrage (nicht das Formular). Formularinhalte,
	 * Name, E-Mail und Telefon werden nicht übernommen. Die Cookie-Einwilligung
	 * wird dabei weder gelesen noch verändert, außer der Consent-ID zur Verknüpfung.
	 *
	 * @param int $ticket_id ID der Anfrage in Feuer-Kontaktform.
	 * @return void
	 */
	public function record_kontaktform_consent($ticket_id) {
		global $wpdb;

		$ticket_id = absint($ticket_id);
		if ($ticket_id <= 0) {
			return;
		}
		$table = $wpdb->prefix . 'feuer_kontaktform_tickets';
		$row   = $wpdb->get_row($wpdb->prepare("SELECT ticket_code, origin, privacy_required, privacy_accepted, privacy_version, privacy_url, consent_text FROM {$table} WHERE id = %d", $ticket_id), ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if (! is_array($row) || 'web_form' !== (string) ($row['origin'] ?? 'web_form') || empty($row['privacy_required']) || empty($row['privacy_accepted'])) {
			return;
		}

		$core   = Feuer_Cookie_Plugin::instance();
		$record = 'configured' === $core->get_consent_state() ? (array) $core->get_saved_consent_record() : array();
		$text   = (string) ($row['consent_text'] ?? '');
		$meta   = array(
			'source'          => 'feuer-kontaktform',
			'purpose'         => 'Bearbeitung der Anfrage',
			'ticket'          => sanitize_text_field((string) ($row['ticket_code'] ?? '')),
			'privacy_version' => sanitize_text_field((string) ($row['privacy_version'] ?? '')),
			'privacy_url'     => esc_url_raw((string) ($row['privacy_url'] ?? '')),
			'text'            => function_exists('mb_substr') ? mb_substr($text, 0, 1000) : substr($text, 0, 1000),
			'text_hash'       => substr(hash('sha256', $text), 0, 16),
			// Verknüpfung mit der Cookie-Einwilligung desselben Browsers (falls vorhanden).
			'signature'       => (string) ($record['signature'] ?? ''),
		);
		$path = $core->safe_public_tracking_path((string) wp_get_referer());
		$core->log_form_consent($meta, $path);
	}

	/**
	 * 2.0.8: Datenschutz-Link liefern, solange kein anderer Filter einen gesetzt hat.
	 *
	 * @param mixed $url Bisheriger Wert.
	 * @return string
	 */
	public function provide_privacy_url($url) {
		return is_string($url) && '' !== $url ? $url : feuer_cookie_get_privacy_url();
	}

	/**
	 * 2.0.7: Stand des Kontaktformulars für den Consent-Nachweis.
	 *
	 * @return array<string,mixed> Leer, wenn Feuer-Kontaktform nicht aktiv ist.
	 */
	public static function kontaktform_privacy_status() {
		if (! class_exists('Feuer_Kontaktform_Support_DB')) {
			return array();
		}
		$settings = self::kontaktform_settings();
		// 2.0.8: Ab Feuer-Kontaktform 3.10.1 gilt der wirksame Link, nicht nur der eigene.
		$url = method_exists('Feuer_Kontaktform_Support_DB', 'privacy_url')
			? Feuer_Kontaktform_Support_DB::privacy_url($settings)
			: (string) ($settings['privacy_url'] ?? '');
		return array(
			'enabled' => ! array_key_exists('privacy_enabled', $settings) || ! empty($settings['privacy_enabled']),
			'url'     => (string) $url,
			'version' => (string) ($settings['privacy_version'] ?? ''),
		);
	}

	/**
	 * Einstellungen des Kontaktformulars (nur lesen).
	 *
	 * @return array<string,mixed>
	 */
	private static function kontaktform_settings() {
		if (! class_exists('Feuer_Kontaktform_Support_DB') || ! defined('Feuer_Kontaktform_Support_DB::OPTION_SETTINGS')) {
			return array();
		}
		$settings = get_option(Feuer_Kontaktform_Support_DB::OPTION_SETTINGS, array());
		return is_array($settings) ? $settings : array();
	}
}

if (! function_exists('feuer_cookie_analytics_consent_allows')) {
	/**
	 * Kompatibel zu Feuer-Cookie-Analytics: Einwilligung für eine Ressource.
	 *
	 * @param string $plugin   Plugin-Slug, z. B. feuer-kontaktform.
	 * @param string $resource Ressource, z. B. google-recaptcha.
	 * @return bool
	 */
	function feuer_cookie_analytics_consent_allows($plugin, $resource) {
		return Feuer_Cookie_Sister_Plugins::allows((string) $plugin, (string) $resource);
	}
}

if (! function_exists('feuer_cookie_analytics_analytics_track_event')) {
	/**
	 * Kompatibel zu Feuer-Cookie-Analytics: Ereignis zählen (nur mit
	 * Statistik-Einwilligung, ohne Formularinhalte).
	 *
	 * @param string              $event Ereignis, z. B. contact_form_submitted.
	 * @param string              $label Bereich, z. B. kontaktformular.
	 * @param array<string,mixed> $args  path = allgemeiner Pfad.
	 * @return bool
	 */
	function feuer_cookie_analytics_analytics_track_event($event, $label = '', $args = array()) {
		return Feuer_Cookie_Plugin::instance()->track_integration_event((string) $event, (string) $label, is_array($args) ? $args : array());
	}
}
