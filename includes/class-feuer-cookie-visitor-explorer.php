<?php
/**
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 */
/**
 * Group consented analytics events into pseudonymous visitor sessions.
 * Does not convert anonymous aggregate traffic into identifiable profiles.
 */
if (! defined('ABSPATH')) { exit; }

final class Feuer_Cookie_Visitor_Explorer {
    private string $table;

    public function __construct() {
        global $wpdb;
        $this->table = $wpdb->prefix . 'feu-cookie_events';
    }

    private function table_sql(): string {
        return '`' . str_replace('`', '``', $this->table) . '`';
    }

    public function enqueue_admin_assets($hook): void {
        if (current_user_can('manage_options') && str_contains((string) $hook, 'feuer-cookie-visitors')) {
            wp_enqueue_style('feuer-cookie-visitor-explorer', FEUER_COOKIE_URL . 'assets/css/visitor-explorer.css', array(), FEUER_COOKIE_VERSION);
        }
    }

    private function authorized(): void {
        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
        }
    }

    private function days(): int {
        $requested = (int) ($_GET['days'] ?? 30);
        return in_array($requested, array(7, 30, 90), true) ? $requested : 30;
    }

    private function country(): string {
        $value = strtoupper(sanitize_text_field((string) wp_unslash($_GET['country'] ?? '')));
        return preg_match('/^[A-Z]{2}$/D', $value) ? $value : '';
    }

    private function page(): int {
        return max(1, min(10000, (int) ($_GET['paged'] ?? 1)));
    }

    private function session(): string {
        $session = sanitize_text_field((string) wp_unslash($_GET['session'] ?? ''));
        return preg_match('/^[a-f0-9]{64}$/D', $session) ? $session : '';
    }

    private function session_url(string $session): string {
        $args = array('page' => 'feuer-cookie-visitors', 'session' => $session, 'days' => $this->days());
        if ($this->country()) { $args['country'] = $this->country(); }
        return wp_nonce_url(add_query_arg($args, admin_url('admin.php')), 'feuer_cookie_view_visitor_' . $session);
    }

    private function list_url(array $changes = array()): string {
        $args = array('page' => 'feuer-cookie-visitors', 'days' => $this->days());
        if ($this->country()) { $args['country'] = $this->country(); }
        return add_query_arg(array_merge($args, $changes), admin_url('admin.php'));
    }

    private function human_duration(int $seconds): string {
        $seconds = max(0, $seconds);
        if ($seconds < 60) { return $seconds . ' s'; }
        if ($seconds < 3600) { return intdiv($seconds, 60) . ' min ' . ($seconds % 60) . ' s'; }
        return intdiv($seconds, 3600) . ' h ' . intdiv($seconds % 3600, 60) . ' min';
    }

    private function get_sessions(): array {
        global $wpdb;
        $table = $this->table_sql();
        $days = $this->days();
        $country = $this->country();
        $since = wp_date('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS);
        $where = "request_type = 'page_view' AND consent_state = 'configured' AND is_robot = 0 AND session_token <> '' AND created_at >= %s";
        $params = array($since);
        if ($country) {
            $where .= ' AND country_code = %s';
            $params[] = $country;
        }
        $count_sql = "SELECT COUNT(DISTINCT session_token) FROM {$table} WHERE {$where}";
        $total = (int) $wpdb->get_var($wpdb->prepare($count_sql, $params));
        $params[] = 50;
        $params[] = 50 * ($this->page() - 1);
        // One row per pseudonymous session, with only already consented fields.
        $sql = "SELECT session_token, MIN(created_at) AS first_seen, MAX(created_at) AS last_seen,
                COUNT(*) AS page_views, MAX(country_code) AS country_code,
                MAX(country_name) AS country_name, MAX(city) AS city,
                MAX(ip_address) AS ip_address, MAX(device_type) AS device_type,
                MAX(browser_name) AS browser_name, MAX(os_name) AS os_name,
                MAX(traffic_source) AS traffic_source, MAX(traffic_channel) AS traffic_channel
                FROM {$table} WHERE {$where}
                GROUP BY session_token ORDER BY last_seen DESC LIMIT %d OFFSET %d";
        $rows = (array) $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
        // Enrich the 50 displayed sessions in two bounded queries rather than N+1 queries.
        $tokens = array_values(array_filter(array_column($rows, 'session_token'), static fn($token) => is_string($token) && preg_match('/^[a-f0-9]{64}$/', $token)));
        if ($tokens) {
            $placeholders = implode(',', array_fill(0, count($tokens), '%s'));
            $last_page_events = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT session_token, request_path, id FROM {$table} WHERE request_type='page_view' AND session_token IN ({$placeholders}) ORDER BY id DESC LIMIT 2500",
                ...$tokens
            ), ARRAY_A);
            $last_page_by_session = array();
            foreach ($last_page_events as $event) {
                $token = (string) ($event['session_token'] ?? '');
                if (! isset($last_page_by_session[$token])) { $last_page_by_session[$token] = (string) ($event['request_path'] ?? ''); }
            }
            $event_totals = (array) $wpdb->get_results($wpdb->prepare(
                "SELECT session_token, request_type, meta_json FROM {$table}
                 WHERE session_token IN ({$placeholders}) AND request_type IN ('page_engagement','link_click')
                 AND created_at >= %s ORDER BY id DESC LIMIT 5000",
                ...array_merge($tokens, array($since))
            ), ARRAY_A);
            $stats = array();
            foreach ($event_totals as $event) {
                $token = (string) ($event['session_token'] ?? '');
                if (! isset($stats[$token])) { $stats[$token] = array('seconds' => 0, 'clicks' => 0); }
                if ($event['request_type'] === 'link_click') {
                    $stats[$token]['clicks']++;
                } else {
                    $meta = json_decode((string) ($event['meta_json'] ?? ''), true);
                    $stats[$token]['seconds'] += max(0, min(3600, (int) (is_array($meta) ? ($meta['active_seconds'] ?? 0) : 0)));
                }
            }
            foreach ($rows as &$row) {
                $token = (string) $row['session_token'];
                $row['last_page'] = $last_page_by_session[$token] ?? '';
                $row['active_seconds'] = (int) ($stats[$token]['seconds'] ?? 0);
                $row['clicks'] = (int) ($stats[$token]['clicks'] ?? 0);
            }
            unset($row);
        }
        return array($total, $rows);
    }

    private function get_session_events(string $session): array {
        global $wpdb;
        $table = $this->table_sql();
        $sql = "SELECT id, session_token, request_type, request_path, created_at, country_code,
                country_name, city, ip_address, device_type, browser_name, os_name,
                traffic_source, traffic_channel, traffic_campaign, referrer_path, meta_json
                FROM {$table} WHERE session_token = %s AND consent_state = 'configured'
                AND is_robot = 0
                AND request_type IN ('page_view','page_engagement','link_click','heartbeat')
                ORDER BY id DESC LIMIT 1000";
        return array_reverse((array) $wpdb->get_results($wpdb->prepare($sql, $session), ARRAY_A));
    }

    private function render_summary(): void {
        global $wpdb;
        $table = $this->table_sql();
        $since = wp_date('Y-m-d H:i:s', time() - $this->days() * DAY_IN_SECONDS);
        $summary = (array) $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS views, COUNT(DISTINCT session_token) AS sessions
             FROM {$table} WHERE request_type='page_view' AND consent_state='configured'
             AND is_robot=0 AND created_at >= %s", $since
        ), ARRAY_A);
        $online_since = wp_date('Y-m-d H:i:s', time() - 120);
        $online = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT session_token) FROM {$table}
             WHERE request_type IN ('page_view','heartbeat','link_click') AND consent_state='configured'
             AND is_robot=0 AND created_at >= %s", $online_since
        ));
        $traffic = '`' . str_replace('`', '``', $wpdb->prefix . 'feu-cookie_traffic_daily') . '`';
        $counts = (array) $wpdb->get_results($wpdb->prepare(
            "SELECT visitor_type, SUM(views) AS hits FROM {$traffic} WHERE day >= %s GROUP BY visitor_type",
            wp_date('Y-m-d', time() - $this->days() * DAY_IN_SECONDS)
        ), ARRAY_A);
        $browser_requests = 0;
        $robot_requests = 0;
        foreach ($counts as $row) {
            if ((string) ($row['visitor_type'] ?? '') === 'browser') { $browser_requests += (int) ($row['hits'] ?? 0); }
            if ((string) ($row['visitor_type'] ?? '') === 'robot') { $robot_requests += (int) ($row['hits'] ?? 0); }
        }
        echo '<div class="fc-ve-metrics">';
        foreach (array(
            array('Browser-Aufrufe · anonym', $browser_requests),
            array('Robot-Anfragen · aggregiert', $robot_requests),
            array('Einwilligungsbasierte Sitzungen', (int) ($summary['sessions'] ?? 0)),
            array('Seitenaufrufe mit Einwilligung', (int) ($summary['views'] ?? 0)),
            array('Aktiv · 2 Minuten', $online),
        ) as $item) {
            echo '<div class="fc-ve-metric"><span>' . esc_html($item[0]) . '</span><strong>' . esc_html(number_format_i18n($item[1])) . '</strong></div>';
        }
        echo '</div>';
    }

    private function event_description(array $event): string {
        $type = (string) ($event['request_type'] ?? '');
        $meta = json_decode((string) ($event['meta_json'] ?? ''), true);
        if (! is_array($meta)) { $meta = array(); }
        switch ($type) {
            case 'page_view': return 'Seite geöffnet';
            case 'page_engagement':
                return $this->human_duration(max(0, min(3600, (int) ($meta['active_seconds'] ?? 0)))) . ' aktive Zeit · Scrolltiefe ' . max(0, min(100, (int) ($meta['scroll_depth'] ?? 0))) . '%';
            case 'link_click':
                $kind = (string) ($meta['target_type'] ?? '') === 'external' ? 'Externe Domain: ' : 'Interner Pfad: ';
                return $kind . substr(sanitize_text_field((string) ($meta['target'] ?? '')), 0, 191);
            case 'heartbeat': return 'Aktive Registerkarte';
            default: return $type;
        }
    }

    private function render_detail(string $session): void {
        $nonce = (string) wp_unslash($_GET['_wpnonce'] ?? '');
        if (! wp_verify_nonce($nonce, 'feuer_cookie_view_visitor_' . $session)) {
            wp_die(esc_html__('Die Sicherheitsprüfung ist fehlgeschlagen.', 'feuer-cookie'));
        }
        $events = $this->get_session_events($session);
        echo '<div class="fc-ve-head"><a class="button" href="' . esc_url($this->list_url(array('session' => null, '_wpnonce' => null))) . '">← Zur Besucherübersicht</a></div>';
        if (! $events) {
            echo '<div class="notice notice-warning inline"><p>Keine freigegebenen Sitzungsereignisse verfügbar oder Aufbewahrungsfrist abgelaufen.</p></div>';
            return;
        }
        $profile = array(); $views = 0; $active_seconds = 0; $clicks = 0;
        foreach ($events as $event) {
            if ('page_view' === $event['request_type']) {
                ++$views;
                if (!$profile) { $profile = $event; }
            } elseif ('page_engagement' === $event['request_type']) {
                $meta = json_decode((string) $event['meta_json'], true);
                $active_seconds += max(0, min(3600, (int) ($meta['active_seconds'] ?? 0)));
            } elseif ('link_click' === $event['request_type']) { ++$clicks; }
        }
        if (!$profile) { $profile = $events[0]; }
        $first = $events[0]; $last = end($events);
        echo '<div class="fc-ve-panel"><h2>Sitzung <code>' . esc_html(substr($session, 0, 12)) . '…</code></h2>';
        echo '<div class="fc-ve-profile">';
        $fields = array(
            'Erster Kontakt' => $first['created_at'] ?? '–',
            'Letzte Aktivität' => $last['created_at'] ?? '–',
            'Land' => trim((string) ($profile['country_name'] ?? '')) ?: (trim((string) ($profile['country_code'] ?? '')) ?: 'Nicht ermittelt (GeoIP prüfen)'),
            'IP' => trim((string) ($profile['ip_address'] ?? '')) ?: 'Nicht gespeichert',
            'Gerät' => trim((string) ($profile['device_type'] ?? '')) ?: 'Unbekannt',
            'Browser' => trim((string) ($profile['browser_name'] ?? '')) ?: 'Unbekannt',
            'System' => trim((string) ($profile['os_name'] ?? '')) ?: 'Unbekannt',
            'Quelle' => trim((string) ($profile['traffic_source'] ?? '')) ?: (trim((string) ($profile['traffic_channel'] ?? '')) ?: 'Direkt / unbekannt'),
            'Kampagne' => trim((string) ($profile['traffic_campaign'] ?? '')) ?: '–',
            'Seitenaufrufe' => (string) $views,
            'Link-Klicks' => (string) $clicks,
            'Aktive Zeit' => $this->human_duration($active_seconds),
        );
        foreach ($fields as $label => $value) {
            echo '<div><span>' . esc_html($label) . '</span><strong>' . esc_html((string) $value) . '</strong></div>';
        }
        echo '</div></div>';
        echo '<div class="fc-ve-panel"><h2>Besuchsverlauf</h2><p class="description">Gespeicherte Ereignisse (bis zu 1.000 jüngste Einträge). Keine Eingaben in Formulare oder URL-Parameter.</p>';
        echo '<p class="fc-ve-scroll-hint">Auf kleinen Bildschirmen die Tabelle seitlich verschieben ↔</p><div class="fc-ve-table-wrap"><table class="widefat striped"><thead><tr><th>Zeit</th><th>Aktion</th><th>Seite</th><th>Details</th></tr></thead><tbody>';
        foreach ($events as $event) {
            $type = (string) $event['request_type'];
            $labels = array('page_view' => 'Seitenaufruf','page_engagement' => 'Aktivität','link_click' => 'Link-Klick','heartbeat' => 'Online');
            $path = (string) ($event['request_path'] ?? '/');
            echo '<tr><td>' . esc_html((string) $event['created_at']) . '</td><td>' . esc_html($labels[$type] ?? $type) . '</td><td><code>' . esc_html($path) . '</code></td><td>' . esc_html($this->event_description($event)) . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }

    public function render(): void {
        $this->authorized();
        echo '<div class="wrap fc-ve-wrap"><h1>Besucher & Sitzungsverlauf</h1>';
        echo '<p class="description">Einzelne Sitzungen werden ausschließlich nach Freigabe von Feuer-Cookie Statistik aufgezeichnet. Besuche ohne Einwilligung und Robot-Aufrufe erscheinen nur in getrennten, aggregierten Statistiken. Eine Sitzung ist keine eindeutig identifizierte Person.</p>';
        $session = $this->session();
        if ($session) { $this->render_detail($session); echo '</div>'; return; }
        $this->render_summary();
        $settings = get_option('feuer_cookie_settings', array());
        echo '<div class="fc-ve-notice"><strong>Datenschutz:</strong> IP-Speicherung: <strong>' . esc_html(array('none' => 'keine', 'masked' => 'gekürzt', 'full' => 'vollständig')[(string) ($settings['visitor_ip_mode'] ?? 'masked')] ?? 'gekürzt') . '</strong>. Vollständige IPs nur nach bewusster Freigabe durch den Betreiber und informierter Statistik-Einwilligung. Land nur mit korrekt eingerichtetem lokalen GeoIP. <a href="' . esc_url(admin_url('admin.php?page=feuer-cookie-settings&tab=privacy')) . '">Datenschutz-Einstellungen</a></div>';
        echo '<div class="fc-ve-panel">';
        echo '<form class="fc-ve-filters" method="get" action="' . esc_url(admin_url('admin.php')) . '"><input type="hidden" name="page" value="feuer-cookie-visitors">';
        echo '<label>Zeitraum <select name="days">';
        foreach (array(7, 30, 90) as $days) { echo '<option value="' . esc_attr((string) $days) . '"' . selected($this->days(), $days, false) . '>' . esc_html((string) $days) . ' Tage</option>'; }
        echo '</select></label><label>Land (ISO-2) <input type="text" name="country" maxlength="2" placeholder="DE" value="' . esc_attr($this->country()) . '" pattern="[A-Za-z]{2}" class="small-text"></label><button class="button button-primary">Filtern</button>';
        echo '<a class="button" href="' . esc_url(admin_url('admin.php?page=feuer-cookie-visitors')) . '">Zurücksetzen</a><a class="button" href="' . esc_url(admin_url('admin.php?page=feuer-cookie-live')) . '">Live Traffic</a><a class="button" href="' . esc_url($this->list_url(array('view' => 'raw'))) . '">Rohereignisse</a></form>';
        list($total, $rows) = $this->get_sessions();
        echo '<h2>Erfasste Sitzungen <span class="fc-ve-count">' . esc_html(number_format_i18n($total)) . '</span></h2>';
        if (!$rows) {
            echo '<div class="notice notice-info inline"><p>Keine Sitzungen mit Statistik-Einwilligung gefunden. Prüfen Sie in Status → Live-Diagnose die Aufzeichnung von <code>feuer_cookie_page_view</code> und den Consent-Status. Browser ohne Einwilligung erscheinen hier absichtlich nicht.</p></div>';
        } else {
            echo '<p class="fc-ve-scroll-hint">Tabelle auf Mobilgeräten seitlich scrollen ↔</p><div class="fc-ve-table-wrap"><table class="widefat striped"><thead><tr><th>Letzter Besuch</th><th>Sitzung</th><th>Land</th><th>IP</th><th>Gerät</th><th>Browser / OS</th><th>Quelle</th><th>Seiten</th><th>Aktivzeit</th><th>Klicks</th><th>Letzte Seite</th><th></th></tr></thead><tbody>';
            foreach ($rows as $row) {
                $token = (string) $row['session_token'];
                $country = (string) ($row['country_name'] ?: ($row['country_code'] ?: 'Unbekannt'));
                $ip = (string) ($row['ip_address'] ?: 'Nicht gespeichert');
                $source = (string) ($row['traffic_source'] ?: ($row['traffic_channel'] ?: 'Direkt / unbekannt'));
                echo '<tr><td>' . esc_html((string) $row['last_seen']) . '</td>';
                echo '<td><code>' . esc_html(substr($token, 0, 12)) . '…</code></td>';
                echo '<td>' . esc_html($country) . '</td><td><code>' . esc_html($ip) . '</code></td>';
                echo '<td>' . esc_html((string) ($row['device_type'] ?: 'Unbekannt')) . '</td>';
                echo '<td>' . esc_html((string) ($row['browser_name'] ?: 'Unbekannt')) . ' / ' . esc_html((string) ($row['os_name'] ?: 'Unbekannt')) . '</td>';
                echo '<td>' . esc_html($source) . '</td><td>' . esc_html((string) $row['page_views']) . '</td>';
                echo '<td>' . esc_html($this->human_duration((int) ($row['active_seconds'] ?? 0))) . '</td><td>' . esc_html((string) ($row['clicks'] ?? 0)) . '</td>';
                echo '<td><code>' . esc_html((string) ($row['last_page'] ?? '–')) . '</code></td>';
                echo '<td><a class="button" href="' . esc_url($this->session_url($token)) . '">Verlauf ansehen</a></td></tr>';
            }
            echo '</tbody></table></div>';
        }
        $pages = (int) ceil($total / 50);
        if ($pages > 1) {
            echo '<nav class="fc-ve-pagination" aria-label="Seiten"><span>Seite ' . esc_html((string) $this->page()) . ' von ' . esc_html((string) $pages) . '</span>';
            if ($this->page() > 1) { echo '<a class="button" href="' . esc_url($this->list_url(array('paged' => $this->page() - 1))) . '">← Zurück</a>'; }
            if ($this->page() < $pages) { echo '<a class="button" href="' . esc_url($this->list_url(array('paged' => $this->page() + 1))) . '">Weiter →</a>'; }
            echo '</nav>';
        }
        echo '</div></div>';
    }
}
