<?php
/**
 * Feuer-Cookie 2.0.2/2.0.3: einheitliche Admin-Oberfläche.
 *
 * Fasst die Unterseiten zu sieben Bereichen im Menü zusammen, zeigt innerhalb
 * eines Bereichs Reiter und lädt eine gemeinsame Stilschicht für Felder,
 * Knöpfe, Tabellen, Abstände und Überschriften. Alle bisherigen Seitenadressen
 * bleiben erreichbar.
 *
 * @package FeuerCookie
 * @author  Walter Färber · wdmin.com
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Menüstruktur und gemeinsame Stile.
 */
final class Feuer_Cookie_Admin_Ui {

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Admin_Ui|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Admin_Ui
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
		add_action('admin_menu', array($this, 'group_menu'), 999);
		add_filter('submenu_file', array($this, 'submenu_file'), 10, 2);
		add_filter('admin_body_class', array($this, 'body_class'));
		add_action('admin_notices', array($this, 'render_section_bar'), 1);
		add_action('admin_enqueue_scripts', array($this, 'enqueue'), 100);
		add_action('admin_head', array($this, 'menu_css'));
	}

	/**
	 * Ausgeblendete Reiter-Seiten im Menü verbergen (auf allen Admin-Seiten).
	 *
	 * @return void
	 */
	public function menu_css() {
		echo '<style id="feuer-cookie-menu">#adminmenu .fc-menu-hidden{display:none!important}</style>';
	}

	/**
	 * Bereiche: Hauptseite => Bezeichnung und Reiter.
	 *
	 * @return array<string,array{label:string,tabs:array<string,string>}>
	 */
	public static function groups() {
		return array(
			'feuer-cookie'           => array(
				'label' => 'Übersicht',
				'tabs'  => array('feuer-cookie' => 'Übersicht'),
			),
			'feuer-cookie-analytics' => array(
				'label' => 'Statistik',
				'tabs'  => array(
					'feuer-cookie-analytics' => 'Statistik',
					'feuer-cookie-visitors'  => 'Besucher',
					'feuer-cookie-live'      => 'Live',
					'feuer-cookie-world'     => 'Weltkarte',
					'feuer-cookie-analysis'  => 'Analyse',
				),
			),
			'feuer-cookie-consent-log' => array(
				'label' => 'Einwilligungen',
				'tabs'  => array(
					'feuer-cookie-consent-log'     => 'Consent-Nachweis',
					'feuer-cookie-cookie-scanner'  => 'Cookie-Scanner',
				),
			),
			'feuer-cookie-seo-audit' => array(
				'label' => 'SEO',
				'tabs'  => array(
					'feuer-cookie-seo-audit' => 'SEO-Audit',
					'feuer-cookie-seo-tools' => 'Suchmaschinen',
					'feuer-cookie-indexing'  => 'Indexierung',
				),
			),
			'feuer-cookie-reports'   => array(
				'label' => 'Wartung',
				'tabs'  => array(
					'feuer-cookie-reports'     => 'Berichte & Wartung',
					'feuer-cookie-status'      => 'Status',
					'feuer-cookie-diagnostics' => 'Diagnose',
					'feuer-cookie-blocklist'   => 'IP-Sperrliste',
				),
			),
			'feuer-cookie-settings'  => array(
				'label' => 'Einstellungen',
				// 2.0.6: Reiter „Einsatzberichte“ nur, wenn das Plugin aktiv ist.
				'tabs'  => defined('FEU_EINSATZ_VERSION')
					? array('feuer-cookie-settings' => 'Einstellungen', 'feuer-cookie-einsatzberichte' => 'Einsatzberichte')
					: array('feuer-cookie-settings' => 'Einstellungen'),
			),
			'feuer-cookie-docs'      => array(
				'label' => 'Hilfe',
				'tabs'  => array(
					'feuer-cookie-docs'      => 'Dokumentation',
					'feuer-cookie-changelog' => 'Änderungen',
				),
			),
		);
	}

	/**
	 * Reiter der Einstellungsseite (2.0.3: drei statt fünf).
	 *
	 * @return array<string,string>
	 */
	public static function settings_tabs() {
		return array(
			'general'  => 'Banner & Texte',
			'services' => 'Dienste',
			'privacy'  => 'Datenschutz & Betrieb',
		);
	}

	/**
	 * Aktuelle Seite.
	 *
	 * @return string
	 */
	private function current_page() {
		return sanitize_key((string) wp_unslash($_GET['page'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Bereich der aktuellen Seite.
	 *
	 * @param string $page Seite.
	 * @return string Hauptseite des Bereichs oder ''.
	 */
	public static function group_of($page) {
		foreach (self::groups() as $head => $group) {
			if (isset($group['tabs'][ $page ])) {
				return $head;
			}
		}
		return '';
	}

	/**
	 * Menü auf die Bereiche reduzieren. Die Seiten bleiben registriert und erreichbar.
	 *
	 * @return void
	 */
	public function group_menu() {
		global $submenu;
		if (empty($submenu['feuer-cookie']) || ! is_array($submenu['feuer-cookie'])) {
			return;
		}
		$by_slug = array();
		foreach ($submenu['feuer-cookie'] as $item) {
			$by_slug[ (string) $item[2] ] = $item;
		}
		$known = array();
		$menu  = array();
		foreach (self::groups() as $head => $group) {
			foreach (array_keys($group['tabs']) as $slug) {
				$known[ $slug ] = $head;
			}
			if (! isset($by_slug[ $head ])) {
				continue;
			}
			$item    = $by_slug[ $head ];
			$item[0] = $group['label'];
			$menu[]  = $item;
		}
		// Unbekannte Seiten (z. B. aus Erweiterungen) bleiben sichtbar.
		foreach ($by_slug as $slug => $item) {
			if (! isset($known[ $slug ])) {
				$menu[] = $item;
			}
		}
		// Reiter-Seiten bleiben im Menü registriert (WordPress prüft den Zugriff
		// über das Menü), werden aber per CSS-Klasse ausgeblendet.
		foreach ($by_slug as $slug => $item) {
			if (isset($known[ $slug ]) && $known[ $slug ] !== $slug) {
				$item[3] = $item[3] ?? $item[0];
				$item[4] = trim(($item[4] ?? '') . ' fc-menu-hidden');
				$menu[]  = $item;
			}
		}
		$submenu['feuer-cookie'] = $menu; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Menüpunkt des Bereichs hervorheben.
	 *
	 * @param string|null $submenu_file Aktueller Eintrag.
	 * @param string      $parent_file  Elternmenü.
	 * @return string|null
	 */
	public function submenu_file($submenu_file, $parent_file) {
		if ('feuer-cookie' !== $parent_file) {
			return $submenu_file;
		}
		$head = self::group_of($this->current_page());
		return '' !== $head ? $head : $submenu_file;
	}

	/**
	 * Body-Klasse für alle Plugin-Seiten.
	 *
	 * @param string $classes Klassen.
	 * @return string
	 */
	public function body_class($classes) {
		if (0 === strpos($this->current_page(), 'feuer-cookie')) {
			$classes .= ' fc-admin';
		}
		return $classes;
	}

	/**
	 * Reiter des Bereichs oberhalb der Seite.
	 *
	 * @return void
	 */
	public function render_section_bar() {
		$page = $this->current_page();
		$head = self::group_of($page);
		if ('' === $head || ! current_user_can('manage_options')) {
			return;
		}
		$group = self::groups()[ $head ];
		echo '<nav class="fc-section" aria-label="' . esc_attr('Bereich ' . $group['label']) . '">';
		echo '<span class="fc-section__label">Feuer-Cookie · ' . esc_html($group['label']) . '</span>';
		if ('feuer-cookie-settings' === $page) {
			// 2.0.3: Reiter der Einstellungen in derselben Leiste wie alle anderen Bereiche.
			$tab = sanitize_key((string) wp_unslash($_GET['tab'] ?? 'general')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$old = array('banner' => 'general', 'export' => 'privacy');
			$tab = $old[ $tab ] ?? $tab;
			$tabs = self::settings_tabs();
			if (! isset($tabs[ $tab ])) {
				$tab = 'general';
			}
			echo '<span class="fc-section__tabs">';
			foreach ($tabs as $slug => $label) {
				$current = $slug === $tab;
				echo '<a class="fc-section__tab' . ($current ? ' is-current' : '') . '" href="' . esc_url(admin_url('admin.php?page=feuer-cookie-settings&tab=' . $slug)) . '"' . ($current ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
			}
			echo '</span>';
		} elseif (count($group['tabs']) > 1) {
			echo '<span class="fc-section__tabs">';
			foreach ($group['tabs'] as $slug => $label) {
				$current = $slug === $page;
				echo '<a class="fc-section__tab' . ($current ? ' is-current' : '') . '" href="' . esc_url(admin_url('admin.php?page=' . $slug)) . '"' . ($current ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
			}
			echo '</span>';
		}
		echo '</nav>';
	}

	/**
	 * Gemeinsame Stile und Tabellen-Hilfe zuletzt laden.
	 *
	 * @param string $hook Admin-Hook.
	 * @return void
	 */
	public function enqueue($hook) {
		if (0 !== strpos($this->current_page(), 'feuer-cookie') && false === strpos((string) $hook, 'feuer-cookie')) {
			return;
		}
		wp_enqueue_style('feuer-cookie-admin-unified', FEUER_COOKIE_URL . 'assets/css/admin-unified.css', array(), FEUER_COOKIE_VERSION);
		wp_enqueue_script('feuer-cookie-admin-unified', FEUER_COOKIE_URL . 'assets/js/admin-unified.js', array(), FEUER_COOKIE_VERSION, true);
	}
}
