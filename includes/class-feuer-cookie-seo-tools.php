<?php
/**
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 */
/**
 * SEO configuration and native WordPress sitemap integration.
 * No extra sitemap endpoint, no automatic remote submissions.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class Feuer_Cookie_SEO_Tools {
    private const OPTION = 'feuer_cookie_seo_tools_settings';
    private const DIAGNOSTIC = 'feuer_cookie_seo_tools_diagnostic';

    public function __construct() {
        add_action('admin_menu', array($this, 'admin_menu'), 15);
        add_action('admin_post_feuer_cookie_seo_save', array($this, 'save_settings'));
        add_action('admin_post_feuer_cookie_seo_check', array($this, 'run_diagnostic'));
        add_filter('wp_sitemaps_post_types', array($this, 'filter_post_types'), 90);
        add_filter('wp_sitemaps_taxonomies', array($this, 'filter_taxonomies'), 90);
        add_filter('wp_sitemaps_add_provider', array($this, 'filter_provider'), 90, 2);
        add_filter('wp_sitemaps_posts_query_args', array($this, 'filter_posts_query'), 90, 2);
        add_filter('wp_sitemaps_posts_entry', array($this, 'add_lastmod'), 90, 3);
        add_filter('robots_txt', array($this, 'robots_sitemap'), 90, 2);
        add_action('wp_head', array($this, 'output_site_metadata'), 3);
        add_action('add_meta_boxes', array($this, 'register_page_seo_box'));
        add_action('save_post', array($this, 'save_page_seo_box'));
        add_filter('pre_get_document_title', array($this, 'seo_page_title'), 20);
        add_filter('wp_robots', array($this, 'seo_page_robots'), 20);
    }

    public function admin_menu() {
        add_submenu_page('feuer-cookie', 'SEO & Suchmaschinen', 'SEO & Suche', 'manage_options', 'feuer-cookie-seo-tools', array($this, 'render_page'));
    }

    public function settings(): array {
        $defaults = array(
            'control_sitemap' => false,
            // 2.0.6: Schwester-Plugins ergänzen eigene Beitragstypen (z. B. Einsatzberichte).
            'post_types' => array_values(array_unique((array) apply_filters('feuer_cookie_seo_default_post_types', array('post', 'page')))),
            'taxonomies' => array(),
            'authors' => false,
            'exclude_ids' => array(),
            'add_robots_sitemap' => true,
            'google_verification' => '',
            'bing_verification' => '',
            'organization_schema' => false,
        );
        $current = get_option(self::OPTION, array());
        return wp_parse_args(is_array($current) ? $current : array(), $defaults);
    }

    private function seo_plugin_detected(): array {
        $plugins = array();
        if (defined('WPSEO_VERSION') || class_exists('WPSEO_Options')) {
            $plugins[] = 'Yoast SEO';
        }
        if (defined('RANK_MATH_VERSION') || class_exists('RankMath')) {
            $plugins[] = 'Rank Math';
        }
        if (defined('AIOSEO_VERSION') || class_exists('AIOSEO\\Plugin\\AIOSEO')) {
            $plugins[] = 'All in One SEO';
        }
        if (defined('SEOPRESS_VERSION') || function_exists('seopress_init')) {
            $plugins[] = 'SEOPress';
        }
        return $plugins;
    }

    private function should_manage_sitemap(): bool {
        $settings = $this->settings();
        return !empty($settings['control_sitemap']) && empty($this->seo_plugin_detected()) && (bool) get_option('blog_public');
    }

    public function filter_post_types($types) {
        if (!$this->should_manage_sitemap()) {
            return $types;
        }
        $allowed = $this->settings()['post_types'];
        return array_filter($types, static function($type) use ($allowed) {
            return in_array($type->name, $allowed, true);
        });
    }

    public function filter_taxonomies($taxonomies) {
        if (!$this->should_manage_sitemap()) {
            return $taxonomies;
        }
        $allowed = $this->settings()['taxonomies'];
        return array_filter($taxonomies, static function($tax) use ($allowed) {
            return in_array($tax->name, $allowed, true);
        });
    }

    public function filter_provider($provider, $name) {
        if ($this->should_manage_sitemap() && 'users' === $name && empty($this->settings()['authors'])) {
            return false;
        }
        return $provider;
    }

    public function filter_posts_query($args, $post_type) {
        if (!$this->seo_plugin_detected() && get_option('feuer_cookie_seo_has_noindex')) {
            $meta_query = (array) ($args['meta_query'] ?? array());
            $meta_query[] = array(
                'relation' => 'OR',
                array('key' => '_fcseo_noindex', 'compare' => 'NOT EXISTS'),
                array('key' => '_fcseo_noindex', 'value' => '1', 'compare' => '!='),
            );
            $args['meta_query'] = $meta_query;
        }
        if (!$this->should_manage_sitemap() || !in_array($post_type, $this->settings()['post_types'], true)) {
            return $args;
        }
        $exclude = array_map('absint', (array) $this->settings()['exclude_ids']);
        if ($exclude) {
            $args['post__not_in'] = array_values(array_unique(array_merge((array) ($args['post__not_in'] ?? array()), $exclude)));
        }
        return $args;
    }

    public function add_lastmod($entry, $post, $post_type) {
        if (!$this->should_manage_sitemap() || !($post instanceof WP_Post)) {
            return $entry;
        }
        $modified = get_post_modified_time('c', true, $post);
        if (is_string($modified) && $modified) {
            $entry['lastmod'] = $modified;
        }
        return $entry;
    }

    public function robots_sitemap($robots, $public) {
        if (!$public || !empty($this->seo_plugin_detected()) || empty($this->settings()['add_robots_sitemap'])) {
            return $robots;
        }
        // Core WordPress sitemap may have been disabled independently.
        if (function_exists('wp_sitemaps_get_server')) {
            $server = wp_sitemaps_get_server();
            if (is_object($server) && method_exists($server, 'sitemaps_enabled') && !$server->sitemaps_enabled()) {
                return $robots;
            }
        }
        $url = home_url('/wp-sitemap.xml');
        // Do not add a second sitemap directive if WordPress or a plugin already did.
        if (!preg_match('/^\s*Sitemap\s*:/mi', (string) $robots)) {
            $robots .= "\nSitemap: " . esc_url_raw($url) . "\n";
        }
        return $robots;
    }

    /** Optional meta fields on public posts/pages when no other SEO plugin manages them. */
    public function register_page_seo_box(): void {
        if ($this->seo_plugin_detected()) {
            return;
        }
        foreach (get_post_types(array('public' => true), 'names') as $type) {
            if ('attachment' !== $type) {
                add_meta_box('feuer-cookie-page-seo', 'Feuer-Cookie · SEO', array($this, 'render_page_seo_box'), $type, 'normal', 'default');
            }
        }
    }

    public function render_page_seo_box($post): void {
        wp_nonce_field('feuer_cookie_page_seo_' . $post->ID, 'feuer_cookie_page_seo_nonce');
        $title = (string) get_post_meta($post->ID, '_fcseo_title', true);
        $description = (string) get_post_meta($post->ID, '_fcseo_description', true);
        $noindex = (string) get_post_meta($post->ID, '_fcseo_noindex', true);
        echo '<p><label for="fcseo-title"><strong>SEO-Titel</strong></label><br><input id="fcseo-title" class="widefat" maxlength="180" name="fcseo_title" value="' . esc_attr($title) . '"></p>';
        echo '<p><label for="fcseo-desc"><strong>Meta-Beschreibung</strong></label><br><textarea id="fcseo-desc" class="widefat" rows="3" maxlength="500" name="fcseo_description">' . esc_textarea($description) . '</textarea></p>';
        echo '<p><label><input type="checkbox" name="fcseo_noindex" value="1" ' . checked('1' === $noindex, true, false) . '> Diese Seite von der Indexierung ausschließen (noindex; aus nativer Sitemap entfernen)</label></p>';
        echo '<p class="description">Keine automatischen Schlüsselwort- oder Titelmanipulationen. Lassen Sie SEO-Titel und Beschreibung leer, um die WordPress-/Theme-Ausgabe nicht zu verändern. Bei anderem SEO-Plugin werden diese Felder ausgeblendet.</p>';
    }

    public function save_page_seo_box($post_id): void {
        if ($this->seo_plugin_detected() || !isset($_POST['feuer_cookie_page_seo_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['feuer_cookie_page_seo_nonce'])), 'feuer_cookie_page_seo_' . $post_id) ||
            (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id) || !current_user_can('edit_post', $post_id)) {
            return;
        }
        $title = substr(sanitize_text_field(wp_unslash($_POST['fcseo_title'] ?? '')), 0, 180);
        $description = substr(sanitize_textarea_field(wp_unslash($_POST['fcseo_description'] ?? '')), 0, 500);
        if ($title) { update_post_meta($post_id, '_fcseo_title', $title); } else { delete_post_meta($post_id, '_fcseo_title'); }
        if ($description) { update_post_meta($post_id, '_fcseo_description', $description); } else { delete_post_meta($post_id, '_fcseo_description'); }
        $noindex = !empty($_POST['fcseo_noindex']);
        update_post_meta($post_id, '_fcseo_noindex', $noindex ? '1' : '0');
        if ($noindex) { update_option('feuer_cookie_seo_has_noindex', 1, false); }
    }

    public function seo_page_title($title) {
        if ($this->seo_plugin_detected() || !is_singular()) {
            return $title;
        }
        $custom = trim((string) get_post_meta(get_queried_object_id(), '_fcseo_title', true));
        return $custom ?: $title;
    }

    public function seo_page_robots($robots) {
        if (!$this->seo_plugin_detected() && is_singular() && '1' === (string) get_post_meta(get_queried_object_id(), '_fcseo_noindex', true)) {
            unset($robots['index']);
            $robots['noindex'] = true;
        }
        return $robots;
    }

    /**
     * Verification tags are emitted only when explicitly configured. No network call occurs.
     * A minimal Organization JSON-LD graph is optional and suppressed with a known SEO plugin.
     */
    public function output_site_metadata(): void {
        if (is_admin()) {
            return;
        }
        $settings = $this->settings();
        // 2.0.6: Kein zweites description-Tag, wenn ein Schwester-Plugin (z. B. Einsatzberichte) es schon ausgibt.
        if (is_singular() && !$this->seo_plugin_detected() && apply_filters('feuer_cookie_seo_output_description', true, get_queried_object_id())) {
            $description = trim((string) get_post_meta(get_queried_object_id(), '_fcseo_description', true));
            if ($description) {
                echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
            }
        }
        foreach (array('google_verification' => 'google-site-verification', 'bing_verification' => 'msvalidate.01') as $key => $name) {
            $token = (string) ($settings[$key] ?? '');
            if ('' !== $token) {
                echo '<meta name="' . esc_attr($name) . '" content="' . esc_attr($token) . '">' . "\n";
            }
        }
        if (empty($settings['organization_schema']) || !empty($this->seo_plugin_detected()) || !is_front_page()) {
            return;
        }
        $name = trim((string) get_bloginfo('name'));
        if ('' === $name) {
            return;
        }
        $schema = array('@context' => 'https://schema.org', '@type' => 'Organization',
            'name' => $name, 'url' => home_url('/'),
        );
        if (function_exists('get_theme_mod') && function_exists('wp_get_attachment_image_url')) {
            $logo_id = absint(get_theme_mod('custom_logo'));
            $logo = $logo_id ? wp_get_attachment_image_url($logo_id, 'full') : false;
            if ($logo) {
                $schema['logo'] = esc_url_raw($logo);
            }
        }
        echo '<script type="application/ld+json">' . wp_json_encode($schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . '</script>' . "\n";
    }

    private function admin_url(string $tab = 'overview', string $notice = ''): string {
        $args = array('page' => 'feuer-cookie-seo-tools', 'tab' => $tab);
        if ($notice) {
            $args['notice'] = $notice;
        }
        return add_query_arg($args, admin_url('admin.php'));
    }

    public function save_settings() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
        }
        check_admin_referer('feuer_cookie_seo_save');
        $public_types = get_post_types(array('public' => true), 'names');
        $public_taxonomies = get_taxonomies(array('public' => true), 'names');
        $post_types = array_values(array_intersect(array_map('sanitize_key', (array) wp_unslash($_POST['post_types'] ?? array())), $public_types));
        $taxonomies = array_values(array_intersect(array_map('sanitize_key', (array) wp_unslash($_POST['taxonomies'] ?? array())), $public_taxonomies));
        $raw_ids = sanitize_text_field(wp_unslash($_POST['exclude_ids'] ?? ''));
        $ids = array_slice(array_values(array_unique(array_filter(array_map('absint', preg_split('/[^0-9]+/', $raw_ids))))), 0, 500);
        $settings = array(
            'control_sitemap' => !empty($_POST['control_sitemap']),
            'post_types' => $post_types,
            'taxonomies' => $taxonomies,
            'authors' => !empty($_POST['authors']),
            'exclude_ids' => $ids,
            'add_robots_sitemap' => !empty($_POST['add_robots_sitemap']),
            'google_verification' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) wp_unslash($_POST['google_verification'] ?? '')), 0, 200),
            'bing_verification' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) wp_unslash($_POST['bing_verification'] ?? '')), 0, 200),
            'organization_schema' => !empty($_POST['organization_schema']),
        );
        // Avoid accidentally publishing an empty sitemap by disabling every post type.
        if ($settings['control_sitemap'] && !$post_types) {
            wp_safe_redirect($this->admin_url('sitemap', 'types_required'));
            exit;
        }
        update_option(self::OPTION, $settings, false);
        wp_safe_redirect($this->admin_url('sitemap', 'saved'));
        exit;
    }

    /** Remote checks execute only when an administrator explicitly requests them. */
    public function run_diagnostic() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
        }
        check_admin_referer('feuer_cookie_seo_check');
        $results = array('at' => current_time('mysql'), 'checks' => array());
        foreach (array('sitemap' => home_url('/wp-sitemap.xml'), 'robots' => home_url('/robots.txt'), 'home' => home_url('/')) as $key => $url) {
            $response = wp_safe_remote_get($url, array(
                'timeout' => 8, 'redirection' => 2, 'limit_response_size' => 250000,
                'headers' => array('User-Agent' => 'Feuer-Cookie-SEO-Diagnostic/' . FEUER_COOKIE_VERSION),
            ));
            if (is_wp_error($response)) {
                $results['checks'][$key] = array('status' => 0, 'error' => $response->get_error_message());
                continue;
            }
            $body = (string) wp_remote_retrieve_body($response);
            $status = (int) wp_remote_retrieve_response_code($response);
            $results['checks'][$key] = array('status' => $status, 'error' => '', 'type' => (string) wp_remote_retrieve_header($response, 'content-type'));
            if ('sitemap' === $key && 200 === $status) {
                $results['checks'][$key]['has_index'] = false !== strpos($body, '<sitemapindex') || false !== strpos($body, '<urlset');
            }
            if ('robots' === $key && 200 === $status) {
                $results['checks'][$key]['sitemap_mentioned'] = (bool) preg_match('/^\s*Sitemap\s*:/mi', $body);
                $results['checks'][$key]['disallow_all'] = (bool) preg_match('/^\s*Disallow\s*:\s*\/\s*$/mi', $body);
            }
            if ('home' === $key && 200 === $status) {
                $results['checks'][$key]['noindex'] = (bool) preg_match('/<meta[^>]+name=["\']robots["\'][^>]+content=["\'][^"\']*noindex/i', $body) || false !== stripos((string) wp_remote_retrieve_header($response, 'x-robots-tag'), 'noindex');
                $results['checks'][$key]['canonical'] = (bool) preg_match('/<link[^>]+rel=["\']canonical["\']/i', $body);
            }
        }
        update_option(self::DIAGNOSTIC, $results, false);
        wp_safe_redirect($this->admin_url('audit', 'checked'));
        exit;
    }

    public function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $tabs = array('overview' => 'Überblick', 'sitemap' => 'XML Sitemap', 'search-console' => 'Google Search Console', 'audit' => 'Indexierung & Diagnose');
        $tab = sanitize_key(wp_unslash($_GET['tab'] ?? 'overview'));
        if (!isset($tabs[$tab])) {
            $tab = 'overview';
        }
        $settings = $this->settings();
        echo '<div class="wrap feuer-cookie-seo"><h1>Suchmaschinen</h1><p class="description">XML-Sitemap, technischer Indexierungsstatus und echte Suchleistungsdaten. Keine künstlichen Ranking-Scores.</p><nav class="nav-tab-wrapper">';
        foreach ($tabs as $slug => $label) {
            echo '<a class="nav-tab ' . ($slug === $tab ? 'nav-tab-active' : '') . '" href="' . esc_url($this->admin_url($slug)) . '">' . esc_html($label) . '</a>';
        }
        echo '</nav>';
        $notice = sanitize_key(wp_unslash($_GET['notice'] ?? ''));
        $notices = array('saved' => 'Sitemap-Einstellungen gespeichert.', 'checked' => 'Die technischen Prüfungen wurden ausgeführt.', 'types_required' => 'Mindestens einen Inhaltstyp auswählen. Einstellungen wurden nicht verändert.');
        if (isset($notices[$notice])) {
            echo '<div class="notice notice-' . ('types_required' === $notice ? 'error' : 'success') . '"><p>' . esc_html($notices[$notice]) . '</p></div>';
        }
        if ('sitemap' === $tab) {
            $this->render_sitemap($settings);
        } elseif ('search-console' === $tab) {
            if (class_exists('Feuer_Cookie_GSC')) {
                Feuer_Cookie_GSC::instance()->render_panel();
            }
        } elseif ('audit' === $tab) {
            $this->render_audit();
        } else {
            $this->render_overview($settings);
        }
        echo '</div>';
    }

    private function render_overview($settings) {
        $gsc = class_exists('Feuer_Cookie_GSC') ? Feuer_Cookie_GSC::instance()->status() : array();
        $diagnostic = get_option(self::DIAGNOSTIC, array());
        echo '<div class="feuer-cookie-seo-section"><h2>SEO-Grundlagen</h2><table class="widefat striped"><tbody>';
        $rows = array(
            'Sichtbarkeit für Suchmaschinen' => get_option('blog_public') ? 'Erlaubt in WordPress' : 'WARNUNG: WordPress blockiert Indexierung',
            'WordPress XML Sitemap' => home_url('/wp-sitemap.xml'),
            'SEO-Sitemap-Steuerung' => !empty($settings['control_sitemap']) ? 'Aktiv' : 'WordPress-Standard',
            'Anderes SEO-Plugin' => $this->seo_plugin_detected() ? implode(', ', $this->seo_plugin_detected()) : 'Nicht erkannt',
            'Google Search Console' => !empty($gsc['connected']) ? 'Verbunden · ' . (string) ($gsc['property'] ?? 'Eigenschaft auswählen') : 'Nicht verbunden',
            'Letzte technische Prüfung' => !empty($diagnostic['at']) ? $diagnostic['at'] : 'Noch nicht ausgeführt',
        );
        foreach ($rows as $label => $value) {
            echo '<tr><th scope="row">' . esc_html($label) . '</th><td>' . esc_html($value) . '</td></tr>';
        }
        echo '</tbody></table><p><a class="button button-primary" href="' . esc_url($this->admin_url('sitemap')) . '">Sitemap verwalten</a> <a class="button" href="' . esc_url($this->admin_url('search-console')) . '">Search Console öffnen</a> <a class="button" href="' . esc_url($this->admin_url('audit')) . '">Diagnose</a></p>';
        echo '<h3>Was die Reichweite wirklich verbessert</h3><p>Veröffentlichen Sie eigenständige, hilfreiche Inhalte für Lurup und Hamburg, prüfen Sie Suchanfragen mit Impressionen und schwacher Klickrate, verbessern Sie interne Links und beheben Sie Indexierungsfehler. Diese Tools liefern Daten und Prüfungen; sie garantieren keine Platzierungen.</p></div>';
    }

    private function render_sitemap($settings) {
        $posts = get_post_types(array('public' => true), 'objects');
        $taxonomies = get_taxonomies(array('public' => true), 'objects');
        echo '<div class="feuer-cookie-seo-section"><h2>Automatische XML Sitemap</h2><p>WordPress generiert die Sitemap automatisch bei <a href="' . esc_url(home_url('/wp-sitemap.xml')) . '" target="_blank" rel="noopener">' . esc_html(home_url('/wp-sitemap.xml')) . '</a>. Diese Erweiterung verwendet das native System, erstellt keinen zweiten XML-Endpunkt und muss keine Datei auf dem Server schreiben.</p>';
        if ($this->seo_plugin_detected()) {
            echo '<div class="notice notice-warning inline"><p>SEO-Plugin erkannt: ' . esc_html(implode(', ', $this->seo_plugin_detected())) . '. Feuer-Cookie überschreibt dessen Sitemap nicht. Verwenden Sie dessen Sitemap-Konfiguration.</p></div>';
        }
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('feuer_cookie_seo_save');
        echo '<input type="hidden" name="action" value="feuer_cookie_seo_save"><p><label><input type="checkbox" name="control_sitemap" value="1" ' . checked(!empty($settings['control_sitemap']), true, false) . '> Eigene Auswahl für die WordPress-Sitemap verwenden</label></p>';
        echo '<h3>Inhaltstypen</h3><fieldset>';
        foreach ($posts as $key => $type) {
            echo '<label style="display:inline-block;margin:0 18px 10px 0;"><input type="checkbox" name="post_types[]" value="' . esc_attr($key) . '" ' . checked(in_array($key, (array) $settings['post_types'], true), true, false) . '> ' . esc_html($type->labels->name) . '</label>';
        }
        echo '</fieldset><h3>Taxonomien</h3><fieldset>';
        foreach ($taxonomies as $key => $tax) {
            echo '<label style="display:inline-block;margin:0 18px 10px 0;"><input type="checkbox" name="taxonomies[]" value="' . esc_attr($key) . '" ' . checked(in_array($key, (array) $settings['taxonomies'], true), true, false) . '> ' . esc_html($tax->labels->name) . '</label>';
        }
        echo '</fieldset><p><label><input type="checkbox" name="authors" value="1" ' . checked(!empty($settings['authors']), true, false) . '> Autorenarchive aufnehmen</label></p>';
        echo '<p><label for="feuer-exclusions">WordPress-IDs ausschließen (kommagetrennt)</label><br><input class="regular-text" type="text" id="feuer-exclusions" name="exclude_ids" value="' . esc_attr(implode(', ', (array) $settings['exclude_ids'])) . '"></p>';
        echo '<p><label><input type="checkbox" name="add_robots_sitemap" value="1" ' . checked(!empty($settings['add_robots_sitemap']), true, false) . '> Sitemap-Adresse zur virtuellen robots.txt hinzufügen, falls keine vorhanden ist</label></p>';
        echo '<p class="description">Eine physische robots.txt-Datei oder ein Cache kann die virtuelle WordPress-Ausgabe übersteuern. Ausschlüsse entfernen nur Einträge aus der Sitemap, sie setzen kein noindex. Bereits existierende Seiten bleiben erreichbar.</p>';
        echo '<h3>Bestätigung bei Suchmaschinen</h3><p>Prüf-Codes von Google/Bing – nur den Content-Wert des Meta-Tags eintragen, nicht das komplette HTML. Bei DNS-Verifizierung nicht nötig.</p>';
        echo '<p><label for="fc-google-code">Google Verification</label><br><input id="fc-google-code" name="google_verification" class="regular-text" value="' . esc_attr((string) $settings['google_verification']) . '"></p>';
        echo '<p><label for="fc-bing-code">Bing Verification</label><br><input id="fc-bing-code" name="bing_verification" class="regular-text" value="' . esc_attr((string) $settings['bing_verification']) . '"></p>';
        echo '<h3>Strukturierte Daten</h3>';
        echo '<p><label><input type="checkbox" name="organization_schema" value="1" ' . checked(!empty($settings['organization_schema']), true, false) . '> Einfache Organization JSON-LD auf der Startseite ausgeben (Website-Name, URL und vorhandenes WordPress-Logo)</label></p>';
        echo '<p class="description">Bei erkanntem SEO-Plugin wird diese zusätzliche Organization-Ausgabe automatisch deaktiviert, um Duplikate zu vermeiden. Keine erfundenen Bewertungen oder Kontaktdaten.</p>';

        submit_button('Sitemap-Einstellungen speichern');
        echo '</form></div>';
    }

    private function render_audit() {
        $data = get_option(self::DIAGNOSTIC, array());
        echo '<div class="feuer-cookie-seo-section"><h2>Technische Indexierungsprüfung</h2><p>Nur auf Knopfdruck: öffentliche Startseite, Sitemap und robots.txt werden per HTTP geprüft. Ein HTTP-Status 200 bedeutet nicht, dass Google die Seite indexiert hat.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('feuer_cookie_seo_check');
        echo '<input type="hidden" name="action" value="feuer_cookie_seo_check">';
        submit_button('Technische Prüfung starten', 'primary', 'submit', false);
        echo '</form>';
        if (!$data) {
            echo '<p>Noch kein Prüfergebnis.</p></div>';
            return;
        }
        echo '<p>Letzte Prüfung: <strong>' . esc_html($data['at'] ?? '') . '</strong></p><table class="widefat striped"><thead><tr><th>Ressource</th><th>HTTP</th><th>Ergebnis</th></tr></thead><tbody>';
        foreach ((array) ($data['checks'] ?? array()) as $name => $result) {
            $messages = array();
            foreach (array('has_index' => 'XML-Struktur erkennbar', 'sitemap_mentioned' => 'Sitemap-Direktive vorhanden', 'disallow_all' => 'WARNUNG: Disallow: /', 'noindex' => 'WARNUNG: noindex gefunden', 'canonical' => 'Canonical gefunden') as $key => $label) {
                if (isset($result[$key]) && $result[$key]) {
                    $messages[] = $label;
                }
            }
            if (!empty($result['error'])) {
                $messages[] = 'Fehler: ' . (string) $result['error'];
            }
            echo '<tr><td>' . esc_html($name) . '</td><td>' . esc_html((string) ($result['status'] ?? '-')) . '</td><td>' . esc_html($messages ? implode(' · ', $messages) : 'Manuell prüfen') . '</td></tr>';
        }
        echo '</tbody></table><p class="description">Zusätzliche Checks: Google Search Console → URL-Prüfung, Seitenindexierung und Core Web Vitals. Diese Werte werden hier nicht ohne Google-Daten behauptet.</p></div>';
    }
}
