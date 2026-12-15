<?php
/**
 * Feuer-Cookie 2.0.6 – Abstimmung mit Feuer-Einsatzberichte.
 *
 * Bündelt an einer Stelle, was beide Plugins gemeinsam betrifft:
 * - Karten: Die Live-Karten der Einsatzberichte laden OpenStreetMap erst nach
 *   Einwilligung in den Dienst „Leaflet / OpenStreetMap“. Die Darstellung der
 *   Karten (Live-Karte, nur Kartenbild, keine Karte) lässt sich hier ändern.
 * - Daten in den Beiträgen: Namen der Einsatzkräfte, Beschreibung und
 *   Canonical der Berichte. Feuer-Cookie gibt auf Berichtsseiten keine zweite
 *   Beschreibung aus, das SEO-Audit erkennt die Angaben der Einsatzberichte,
 *   Diagnose und Cookie-Scanner prüfen auch Berichte.
 *
 * Gespeichert wird in den Optionen von Feuer-Einsatzberichte, mit dessen
 * eigenen Prüffunktionen. Ist das Plugin nicht aktiv, tut dieses Modul nichts.
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Feuer-Einsatzberichte.
 */
final class Feuer_Cookie_Einsatzberichte {

	const PAGE_SLUG = 'feuer-cookie-einsatzberichte';
	const POST_TYPE = 'einsatzbericht';

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Einsatzberichte|null
	 */
	private static $instance = null;

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Einsatzberichte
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
		add_action('plugins_loaded', array($this, 'boot'), 20);
	}

	/**
	 * Ist Feuer-Einsatzberichte aktiv?
	 *
	 * @return bool
	 */
	public static function active() {
		return defined('FEU_EINSATZ_VERSION') && class_exists('FEU_Einsatz_Template_Helpers');
	}

	/**
	 * Hooks erst setzen, wenn alle Plugins geladen sind.
	 *
	 * @return void
	 */
	public function boot() {
		if (! self::active()) {
			return;
		}
		add_action('feuer_cookie_admin_menu', array($this, 'register_page'), 9);
		add_action('admin_post_feuer_cookie_einsatz_save', array($this, 'handle_save'));
		add_filter('feuer_cookie_registered_services', array($this, 'describe_map_service'), 6);
		add_filter('feuer_cookie_diagnostics_content_post_types', array($this, 'add_post_type'));
		add_filter('feuer_cookie_seo_default_post_types', array($this, 'add_post_type'));
		add_filter('feuer_cookie_seo_output_description', array($this, 'filter_seo_output_description'), 10, 2);
		add_filter('feuer_cookie_seo_audit_description', array($this, 'filter_audit_description'), 10, 2);
		add_filter('feuer_cookie_seo_audit_canonical', array($this, 'filter_audit_canonical'), 10, 2);
	}

	/**
	 * Untermenü (als Reiter im Bereich „Einstellungen“).
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page('feuer-cookie', 'Einsatzberichte', 'Einsatzberichte', 'manage_options', self::PAGE_SLUG, array($this, 'render_page'));
	}

	/**
	 * Beitragstyp der Berichte ergänzen.
	 *
	 * @param array<int,string> $types Beitragstypen.
	 * @return array<int,string>
	 */
	public function add_post_type($types) {
		$types = (array) $types;
		if (post_type_exists(self::POST_TYPE) && ! in_array(self::POST_TYPE, $types, true)) {
			$types[] = self::POST_TYPE;
		}
		return $types;
	}

	/**
	 * Text des Kartendienstes im Banner um die Einsatzkarten ergänzen.
	 *
	 * @param array<string,array<string,mixed>> $services Dienste.
	 * @return array<string,array<string,mixed>>
	 */
	public function describe_map_service($services) {
		if (is_array($services) && isset($services['leaflet_osm']) && is_array($services['leaflet_osm'])) {
			$services['leaflet_osm']['purpose']     = 'Interaktive Karten, zum Beispiel der Einsatzort in den Einsatzberichten.';
			$services['leaflet_osm']['description'] = 'Erst nach Ihrer Freigabe werden Kartenkacheln von OpenStreetMap geladen; dabei wird Ihre IP-Adresse an OpenStreetMap übertragen. Ohne Freigabe zeigen die Einsatzberichte ein gespeichertes Kartenbild von dieser Website.';
		}
		return $services;
	}

	/**
	 * Ist der Beitrag ein Einsatzbericht?
	 *
	 * @param WP_Post|int $post Beitrag.
	 * @return bool
	 */
	public static function is_report($post) {
		$post = $post instanceof WP_Post ? $post : get_post($post);
		if (! $post instanceof WP_Post) {
			return false;
		}
		if (self::POST_TYPE === $post->post_type) {
			return true;
		}
		if (class_exists('FEU_Einsatz_Report_Post_Type') && method_exists('FEU_Einsatz_Report_Post_Type', 'is_marked_report')) {
			return (bool) FEU_Einsatz_Report_Post_Type::is_marked_report($post);
		}
		return '1' === (string) get_post_meta($post->ID, '_feu_einsatz_einsatzbericht', true);
	}

	/**
	 * Gibt Feuer-Einsatzberichte Beschreibung und Social-Media-Tags aus?
	 *
	 * @return bool
	 */
	private static function report_meta_enabled() {
		return 1 === (int) get_option('feu_einsatz_social_meta_enabled', 1);
	}

	/**
	 * Kein zweites description-Tag auf Berichtsseiten.
	 *
	 * @param bool $output  Ausgeben?
	 * @param int  $post_id Beitrag.
	 * @return bool
	 */
	public function filter_seo_output_description($output, $post_id) {
		if ($output && self::report_meta_enabled() && self::is_report((int) $post_id)) {
			return false;
		}
		return $output;
	}

	/**
	 * SEO-Audit: Beschreibung, die die Einsatzberichte ausgeben.
	 *
	 * @param string  $value Bisheriger Wert.
	 * @param WP_Post $post  Beitrag.
	 * @return string
	 */
	public function filter_audit_description($value, $post) {
		if ('' !== (string) $value || ! self::report_meta_enabled() || ! self::is_report($post)) {
			return (string) $value;
		}
		$text = has_excerpt($post) ? (string) $post->post_excerpt : (string) $post->post_content;
		$text = trim(preg_replace('/\s+/u', ' ', wp_strip_all_tags(strip_shortcodes($text))));
		if ('' === $text) {
			$text = (string) get_the_title($post);
		}
		return wp_html_excerpt($text, 160, '…');
	}

	/**
	 * SEO-Audit: Canonical, das die Einsatzberichte ausgeben.
	 *
	 * @param string  $value Bisheriger Wert.
	 * @param WP_Post $post  Beitrag.
	 * @return string
	 */
	public function filter_audit_canonical($value, $post) {
		if ('' !== (string) $value || ! self::report_meta_enabled() || 1 !== (int) get_option('feu_einsatz_social_meta_canonical_enabled', 1) || ! self::is_report($post)) {
			return (string) $value;
		}
		return (string) get_permalink($post);
	}

	/**
	 * Auswahlwerte der Karten-Einstellungen.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private static function map_fields() {
		return array(
			'feu_einsatz_single_map_display_mode' => array(
				'label'     => 'Karte im Einsatzbericht',
				'default'   => 'live',
				'normalize' => 'normalize_single_map_display_mode',
				'options'   => array(
					'live'     => 'Live-Karte nach Einwilligung, vorher gespeichertes Kartenbild',
					'image'    => 'Nur gespeichertes Kartenbild, nie OpenStreetMap laden',
					'disabled' => 'Keine Karte anzeigen',
				),
			),
			'feu_einsatz_overview_map_mode'       => array(
				'label'     => 'Kartenbilder in der Übersicht',
				'default'   => 'all',
				'normalize' => 'normalize_overview_map_mode',
				'options'   => array(
					'all'    => 'Bei allen Berichten',
					'latest' => 'Nur beim neuesten Bericht',
					'none'   => 'Keine Kartenbilder',
				),
			),
		);
	}

	/**
	 * Wert über die Prüffunktion der Einsatzberichte normalisieren.
	 *
	 * @param string $method  Methode in FEU_Einsatz_Template_Helpers.
	 * @param string $value   Wert.
	 * @param array  $options Erlaubte Werte.
	 * @param string $default Standard.
	 * @return string
	 */
	private static function normalize($method, $value, $options, $default) {
		if (method_exists('FEU_Einsatz_Template_Helpers', $method)) {
			$value = (string) call_user_func(array('FEU_Einsatz_Template_Helpers', $method), $value);
		}
		$value = sanitize_key((string) $value);
		return isset($options[ $value ]) ? $value : $default;
	}

	/**
	 * Speichern.
	 *
	 * @return void
	 */
	public function handle_save() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_einsatz_save');

		foreach (self::map_fields() as $option => $field) {
			if (! isset($_POST[ $option ])) {
				continue;
			}
			$value = self::normalize($field['normalize'], (string) wp_unslash($_POST[ $option ]), $field['options'], $field['default']);
			update_option($option, $value);
		}

		// Wie in Feuer-Einsatzberichte (Einsatz-Zentrale) gespeichert: ohne Autoload.
		update_option('feu_einsatz_public_participant_names', empty($_POST['feu_einsatz_public_participant_names']) ? 0 : 1, false);

		wp_safe_redirect(add_query_arg(array('page' => self::PAGE_SLUG, 'fc2_notice' => 'einsatz_saved'), admin_url('admin.php')));
		exit;
	}

	/**
	 * Anzahl veröffentlichter Berichte.
	 *
	 * @return int
	 */
	private static function report_count() {
		if (! post_type_exists(self::POST_TYPE)) {
			return 0;
		}
		$counts = wp_count_posts(self::POST_TYPE);
		return (int) ($counts->publish ?? 0);
	}

	/**
	 * Eine Statuszeile.
	 *
	 * @param string $state ok|warn|bad.
	 * @param string $label Bezeichnung.
	 * @param string $text  Text.
	 * @return void
	 */
	private static function check($state, $label, $text) {
		$badge = array('ok' => 'In Ordnung', 'warn' => 'Hinweis', 'bad' => 'Problem');
		echo '<li><span class="fc2-badge fc2-badge--' . esc_attr($state) . '">' . esc_html($badge[ $state ] ?? 'Hinweis') . '</span><span><strong>' . esc_html($label) . ':</strong> ' . esc_html($text) . '</span></li>';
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
		$visible  = $plugin->get_visible_vendor_definitions();
		$cats     = $plugin->get_category_definitions();
		$map_on   = isset($visible['leaflet_osm']);
		$cat      = $map_on ? (string) ($cats[ $visible['leaflet_osm']['category'] ?? 'maps' ]['label'] ?? 'Karten') : '';
		$meta_on  = self::report_meta_enabled();
		$names_on = 1 === (int) get_option('feu_einsatz_public_participant_names', 1);
		$seo_set  = get_option('feuer_cookie_seo_tools_settings', array());
		$seo_set  = is_array($seo_set) ? $seo_set : array();
		$sitemap  = ! empty($seo_set['control_sitemap']);
		$in_map   = in_array(self::POST_TYPE, (array) ($seo_set['post_types'] ?? $this->add_post_type(array('post', 'page'))), true);
		$einsatz_settings = admin_url('admin.php?page=feu-einsatz-einstellungen');

		$plugin->render_admin_header('Einsatzberichte', 'Abstimmung mit Feuer-Einsatzberichte ' . FEU_EINSATZ_VERSION . ': wie Karten gezeigt werden und was mit den Daten in den Berichten geschieht.');
		if ('einsatz_saved' === sanitize_key((string) wp_unslash($_GET['fc2_notice'] ?? ''))) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html('Gespeichert. Die Einstellungen gelten auch in Feuer-Einsatzberichte.') . '</p></div>';
		}
		?>
		<div class="fc2">
			<section class="fc2-panel">
				<h2>Zusammenspiel</h2>
				<ul class="fc2-checks">
					<?php
					self::check('ok', 'Verbindung', 'Feuer-Einsatzberichte ' . FEU_EINSATZ_VERSION . ' fragt die Einwilligung bei Feuer-Cookie ab. ' . sprintf(1 === self::report_count() ? '%d veröffentlichter Bericht.' : '%d veröffentlichte Berichte.', self::report_count()));
					self::check($map_on ? 'ok' : 'bad', 'Karten im Banner', $map_on ? 'Dienst „Leaflet / OpenStreetMap“ in der Kategorie „' . $cat . '“. Live-Karten laden erst nach dieser Einwilligung.' : 'Der Kartendienst fehlt im Banner. Besucher können Live-Karten dann nie freigeben.');
					self::check('ok', 'Datenschutz-Verhalten der Karte', 'Wird durch Feuer-Cookie ersetzt: Ohne Einwilligung zeigt der Bericht das gespeicherte Kartenbild und einen Knopf zu den Cookie-Einstellungen. Die Auswahl in Feuer-Einsatzberichte hat dann keine Wirkung.');
					self::check($meta_on ? 'ok' : 'warn', 'Beschreibung und Vorschau beim Teilen', $meta_on ? 'Feuer-Einsatzberichte gibt Beschreibung, Canonical und Vorschaubild der Berichte aus. Feuer-Cookie gibt dort keine zweite Beschreibung aus; das SEO-Audit zählt diese Angaben mit.' : 'In Feuer-Einsatzberichte ausgeschaltet. Dann gilt die SEO-Beschreibung aus Feuer-Cookie, falls im Bericht eingetragen.');
					if ($sitemap) {
						self::check($in_map ? 'ok' : 'warn', 'Sitemap', $in_map ? 'Einsatzberichte stehen in der Sitemap.' : 'Die Sitemap wird von Feuer-Cookie gesteuert, Einsatzberichte sind dort nicht ausgewählt (SEO → Suchmaschinen).');
					}
					self::check('ok', 'Diagnose und Cookie-Scanner', 'Prüfen jetzt auch die Inhalte der Einsatzberichte, nicht nur Seiten und Beiträge.');
					?>
				</ul>
			</section>

			<form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
				<?php wp_nonce_field('feuer_cookie_einsatz_save'); ?>
				<input type="hidden" name="action" value="feuer_cookie_einsatz_save">
				<section class="fc2-panel">
					<h2>Karten</h2>
					<p class="fc2-sub">Gespeichert in Feuer-Einsatzberichte; dort sind dieselben Einstellungen unter Einstellungen → Einzelbeitrag und Übersicht zu finden.</p>
					<table class="form-table fc2-form-table" role="presentation">
						<?php foreach (self::map_fields() as $option => $field) : $current = self::normalize($field['normalize'], (string) get_option($option, $field['default']), $field['options'], $field['default']); ?>
							<tr>
								<th scope="row"><label for="<?php echo esc_attr($option); ?>"><?php echo esc_html($field['label']); ?></label></th>
								<td><select id="<?php echo esc_attr($option); ?>" name="<?php echo esc_attr($option); ?>">
									<?php foreach ($field['options'] as $value => $label) : ?>
										<option value="<?php echo esc_attr($value); ?>" <?php selected($current, $value); ?>><?php echo esc_html($label); ?></option>
									<?php endforeach; ?>
								</select></td>
							</tr>
						<?php endforeach; ?>
					</table>
				</section>

				<section class="fc2-panel">
					<h2>Daten in den Berichten</h2>
					<table class="form-table fc2-form-table" role="presentation">
						<tr>
							<th scope="row">Einsatzkräfte</th>
							<td><label><input type="checkbox" name="feu_einsatz_public_participant_names" value="1" <?php checked($names_on); ?>> Namen der Einsatzkräfte öffentlich im Bericht zeigen</label>
							<p class="description">Ausgeschaltet zeigt der Bericht nur Anzahl und Funktionen, keine Namen.</p></td>
						</tr>
					</table>
				</section>

				<p class="fc2-actions">
					<button type="submit" class="button button-primary button-large">Einstellungen speichern</button>
					<a class="button" href="<?php echo esc_url($einsatz_settings); ?>">Alle Einstellungen der Einsatzberichte</a>
				</p>
			</form>
		</div>
		<?php
		$plugin->render_admin_footer();
	}
}

Feuer_Cookie_Einsatzberichte::instance();
