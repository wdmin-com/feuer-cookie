<?php
/**
 * Feuer-Cookie 2.0 – „Was ist neu“ und Änderungsprotokoll im Plugin.
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Neuigkeiten nach einem Update und vollständiges Änderungsprotokoll.
 */
final class Feuer_Cookie_Whats_New {

	const USER_META = 'feuer_cookie_news_seen';
	const PAGE_SLUG = 'feuer-cookie-changelog';

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Whats_New|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Whats_New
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
		add_action('admin_notices', array($this, 'render_card'), 5);
		add_action('wp_ajax_feuer_cookie_news_seen', array($this, 'ajax_seen'));
		add_action('feuer_cookie_admin_menu', array($this, 'register_page'), 20);
	}

	/**
	 * Höchstens fünf Punkte zur aktuellen Version.
	 *
	 * @return array<int,string>
	 */
	public static function highlights() {
		return array(
			'2.0.8: Feuer-Kontaktform (ab 3.10.1) kann den Datenschutz-Link von Feuer-Cookie übernehmen.',
			'2.0.7: Einwilligungen aus dem Kontaktformular (Feuer-Kontaktform) erscheinen im Consent-Nachweis, auffindbar über die Anfrage-Nr.',
			'2.0.7: Neuer Reiter „Einsatzberichte“ unter Einstellungen: Karten und Namen der Einsatzkräfte steuern; Berichte ohne doppelte Beschreibung, im SEO-Audit und in der Diagnose.',
			'2.0.6: Der Cookie-Banner nennt nur noch Dienste, die Besucher wirklich laden. Fehltreffer wie PayPal aus Verwaltungsseiten anderer Plugins entfallen.',
			'2.0.5: Eigenes Design für jeden Knopf im Cookie-Banner (gefüllt, umrandet, hell, grau, dunkel oder Link), dazu Form und Schrift.',
			'2.0.4: Banner mit Abstand zu den Rändern, Einstellung „Seite abdecken“ oder „Unten andocken“, Kontaktformular-Schutz und Einsatzkarte arbeiten wieder mit Feuer-Cookie zusammen.',
			'2.0.3: Einstellungen mit drei statt fünf Reitern, Einstellungsdialog im Banner so schlicht wie die Leiste.',
			'2.0.2: Aufgeräumte Verwaltung mit sieben Bereichen im Menü und Reitern innerhalb der Bereiche; einheitliche Felder, Knöpfe und Tabellen.',
		);
	}

	/**
	 * Untermenü.
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page('feuer-cookie', 'Änderungen', 'Änderungen', 'manage_options', self::PAGE_SLUG, array($this, 'render_page'));
	}

	/**
	 * Karte nach einem Update.
	 *
	 * @return void
	 */
	public function render_card() {
		if (! current_user_can('manage_options')) {
			return;
		}
		$screen = function_exists('get_current_screen') ? get_current_screen() : null;
		$id     = $screen ? (string) $screen->id : '';
		if (! Feuer_Cookie_Maintenance::is_plugin_screen() && ! in_array($id, array('dashboard', 'plugins'), true)) {
			return;
		}
		if (self::PAGE_SLUG === sanitize_key((string) wp_unslash($_GET['page'] ?? ''))) {
			return;
		}
		if ((string) get_user_meta(get_current_user_id(), self::USER_META, true) === FEUER_COOKIE_VERSION) {
			return;
		}
		?>
		<div class="fc2-news" data-fc2-news role="region" aria-label="Neu in Feuer-Cookie <?php echo esc_attr(FEUER_COOKIE_VERSION); ?>">
			<button type="button" class="fc2-news__close" data-fc2-news-close aria-label="Hinweis schließen">&times;</button>
			<h2>Neu in Feuer-Cookie <?php echo esc_html(FEUER_COOKIE_VERSION); ?></h2>
			<ul>
				<?php foreach (self::highlights() as $item) : ?>
					<li><?php echo esc_html($item); ?></li>
				<?php endforeach; ?>
			</ul>
			<p><a href="<?php echo esc_url(admin_url('admin.php?page=' . self::PAGE_SLUG)); ?>">Alle Änderungen ansehen</a></p>
		</div>
		<?php
	}

	/**
	 * Karte ausblenden.
	 *
	 * @return void
	 */
	public function ajax_seen() {
		check_ajax_referer('feuer_cookie_news', 'nonce');
		if (! current_user_can('manage_options')) {
			wp_send_json_error(null, 403);
		}
		update_user_meta(get_current_user_id(), self::USER_META, FEUER_COOKIE_VERSION);
		wp_send_json_success();
	}

	/**
	 * Seite „Änderungen“: CHANGELOG.md aus dem Plugin.
	 *
	 * @return void
	 */
	public function render_page() {
		if (! current_user_can('manage_options')) {
			return;
		}
		update_user_meta(get_current_user_id(), self::USER_META, FEUER_COOKIE_VERSION);
		$plugin = Feuer_Cookie_Plugin::instance();
		$plugin->render_admin_header('Änderungen', 'Vollständiges Änderungsprotokoll von Feuer-Cookie. Die Datei CHANGELOG.md liegt auch im Plugin-Ordner.');
		$file = FEUER_COOKIE_PATH . 'CHANGELOG.md';
		echo '<div class="fc2"><div class="fc2-panel fc2-changelog">';
		if (is_readable($file)) {
			echo self::markdown((string) file_get_contents($file)); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- escaped in markdown().
		} else {
			echo '<p>CHANGELOG.md fehlt im Plugin-Ordner.</p>';
		}
		echo '</div></div>';
		$plugin->render_admin_footer();
	}

	/**
	 * Einfaches Markdown (Überschriften, Listen, fett, Code, Links) sicher in HTML.
	 *
	 * @param string $md Markdown.
	 * @return string
	 */
	public static function markdown($md) {
		$html    = '';
		$in_list = false;
		$inline  = static function ($text) {
			$text = esc_html($text);
			$text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
			$text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text);
			$text = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/', static function ($m) {
				return '<a href="' . esc_url(html_entity_decode($m[2])) . '" target="_blank" rel="noopener">' . $m[1] . '</a>';
			}, $text);
			return $text;
		};
		foreach (preg_split('/\r?\n/', $md) as $line) {
			$trim = trim($line);
			if (preg_match('/^[-*]\s+(.*)$/', $trim, $m)) {
				if (! $in_list) {
					$html   .= '<ul>';
					$in_list = true;
				}
				$html .= '<li>' . $inline($m[1]) . '</li>';
				continue;
			}
			if ($in_list) {
				$html   .= '</ul>';
				$in_list = false;
			}
			if ('' === $trim) {
				continue;
			}
			if (preg_match('/^(#{1,4})\s+(.*)$/', $trim, $m)) {
				$level = strlen($m[1]);
				if (1 === $level) {
					continue; // Dokumenttitel steht schon in der Seitenüberschrift.
				}
				$html .= '<h' . $level . '>' . $inline($m[2]) . '</h' . $level . '>';
				continue;
			}
			$html .= '<p>' . $inline($trim) . '</p>';
		}
		if ($in_list) {
			$html .= '</ul>';
		}
		return $html;
	}
}
