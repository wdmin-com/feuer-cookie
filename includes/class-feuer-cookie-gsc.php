<?php
/**
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 */
/**
 * Google Search Console read-only OAuth connector.
 * Admin-only, opt-in, encrypted credential storage, scheduled performance sync.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class Feuer_Cookie_GSC {
    private const SETTINGS = 'feuer_cookie_gsc_settings';
    private const TOKEN = 'feuer_cookie_gsc_token';
    private const REPORT = 'feuer_cookie_gsc_report';
    private const LAST_ERROR = 'feuer_cookie_gsc_last_error';
    private const SYNC_HOOK = 'feuer_cookie_gsc_sync';
    private const CHUNK_HOOK = 'feuer_cookie_gsc_sync_chunk';
    private const PROGRESS = 'feuer_cookie_gsc_sync_progress';
    private static ?self $instance = null;

    public static function instance(): self {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action('admin_post_feuer_cookie_gsc_save', array($this, 'save_credentials'));
        add_action('admin_post_feuer_cookie_gsc_connect', array($this, 'start_oauth'));
        add_action('admin_post_feuer_cookie_gsc_callback', array($this, 'oauth_callback'));
        add_action('admin_post_feuer_cookie_gsc_property', array($this, 'save_property'));
        add_action('admin_post_feuer_cookie_gsc_sync', array($this, 'manual_sync'));
        add_action('admin_post_feuer_cookie_gsc_disconnect', array($this, 'disconnect'));
        add_action(self::SYNC_HOOK, array($this, 'scheduled_sync'));
        add_action(self::CHUNK_HOOK, array($this, 'process_sync_chunk'), 10, 2);
        add_action('init', array($this, 'maybe_schedule'));
    }

    private function settings(): array {
        $data = get_option(self::SETTINGS, array());
        return wp_parse_args(is_array($data) ? $data : array(), array(
            'client_id' => '', 'encrypted_secret' => '', 'property' => '', 'auto_sync' => true,
        ));
    }

    private function redirect(string $notice): void {
        wp_safe_redirect(add_query_arg(array('page' => 'feuer-cookie-seo-tools', 'tab' => 'search-console', 'gsc_notice' => $notice), admin_url('admin.php')));
        exit;
    }

    private function authorize_admin(): void {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'), '', array('response' => 403));
        }
    }

    private function encrypt(string $value): string {
        if ('' === $value || !function_exists('openssl_encrypt')) {
            return '';
        }
        $nonce = random_bytes(12);
        $tag = '';
        $key = hash('sha256', wp_salt('auth') . wp_salt('secure_auth'), true);
        $ciphertext = openssl_encrypt($value, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        return false === $ciphertext ? '' : base64_encode($nonce . $tag . $ciphertext);
    }

    private function decrypt(string $encoded): string {
        if ('' === $encoded || !function_exists('openssl_decrypt')) {
            return '';
        }
        $payload = base64_decode($encoded, true);
        if (false === $payload || strlen($payload) < 29) {
            return '';
        }
        $key = hash('sha256', wp_salt('auth') . wp_salt('secure_auth'), true);
        $plaintext = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($payload, 0, 12), substr($payload, 12, 16));
        return false === $plaintext ? '' : $plaintext;
    }

    private function credentials(): array {
        $settings = $this->settings();
        $config_id = defined('FEUER_COOKIE_GSC_CLIENT_ID') ? (string) FEUER_COOKIE_GSC_CLIENT_ID : '';
        $config_secret = defined('FEUER_COOKIE_GSC_CLIENT_SECRET') ? (string) FEUER_COOKIE_GSC_CLIENT_SECRET : '';
        return array(
            'id' => '' !== $config_id ? $config_id : (string) $settings['client_id'],
            'secret' => '' !== $config_secret ? $config_secret : $this->decrypt((string) $settings['encrypted_secret']),
        );
    }

    public function status(): array {
        $token = (array) get_option(self::TOKEN, array());
        $settings = $this->settings();
        return array(
            'connected' => !empty($token['refresh_token']) && '' !== $this->decrypt((string) $token['refresh_token']),
            'property' => (string) $settings['property'],
            'auto_sync' => !empty($settings['auto_sync']),
            'last_sync' => (string) (((array) get_option(self::REPORT, array()))['synced_at'] ?? ''),
            'sync_progress' => (array) get_option(self::PROGRESS, array()),
        );
    }

    private function callback_url(): string {
        return admin_url('admin-post.php?action=feuer_cookie_gsc_callback', 'https');
    }

    public function save_credentials(): void {
        $this->authorize_admin();
        check_admin_referer('feuer_cookie_gsc_save');
        $current = $this->settings();
        if (!defined('FEUER_COOKIE_GSC_CLIENT_ID')) {
            $new_id = trim(sanitize_text_field(wp_unslash($_POST['client_id'] ?? '')));
            if ($new_id !== (string) $current['client_id']) {
                // Credentials are tied to one Google Cloud OAuth client.
                delete_option(self::TOKEN);
                delete_option(self::REPORT);
                delete_option(self::PROGRESS);
                $current['property'] = '';
            }
            $current['client_id'] = $new_id;
        }
        if (!defined('FEUER_COOKIE_GSC_CLIENT_SECRET')) {
            $secret = trim((string) wp_unslash($_POST['client_secret'] ?? ''));
            if ('' !== $secret) {
                $current['encrypted_secret'] = $this->encrypt($secret);
            }
        }
        $current['auto_sync'] = !empty($_POST['auto_sync']);
        update_option(self::SETTINGS, $current, false);
        $this->redirect('credentials_saved');
    }

    public function start_oauth(): void {
        $this->authorize_admin();
        check_admin_referer('feuer_cookie_gsc_connect');
        $creds = $this->credentials();
        if ('' === $creds['id'] || '' === $creds['secret']) {
            $this->redirect('missing_credentials');
        }
        $state = bin2hex(random_bytes(32));
        set_transient('feuer_cookie_gsc_state_' . get_current_user_id(), hash('sha256', $state), 10 * MINUTE_IN_SECONDS);
        $url = add_query_arg(array(
            'client_id' => $creds['id'],
            'redirect_uri' => $this->callback_url(),
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ), 'https://accounts.google.com/o/oauth2/v2/auth');
        wp_redirect($url, 302, 'Feuer-Cookie'); // Fixed Google authorization endpoint, no user URL accepted.
        exit;
    }

    public function oauth_callback(): void {
        $this->authorize_admin();
        nocache_headers();
        $user_id = get_current_user_id();
        $expected = get_transient('feuer_cookie_gsc_state_' . $user_id);
        delete_transient('feuer_cookie_gsc_state_' . $user_id);
        $state = sanitize_text_field(wp_unslash($_GET['state'] ?? ''));
        if (!$expected || !hash_equals((string) $expected, hash('sha256', $state))) {
            $this->redirect('invalid_state');
        }
        if (!empty($_GET['error'])) {
            $this->redirect('access_denied');
        }
        $code = sanitize_text_field(wp_unslash($_GET['code'] ?? ''));
        if ('' === $code || strlen($code) > 4096) {
            $this->redirect('invalid_code');
        }
        $credentials = $this->credentials();
        $response = wp_remote_post('https://oauth2.googleapis.com/token', array(
            'timeout' => 15, 'redirection' => 0,
            'body' => array(
                'code' => $code, 'client_id' => $credentials['id'], 'client_secret' => $credentials['secret'],
                'redirect_uri' => $this->callback_url(), 'grant_type' => 'authorization_code',
            ),
        ));
        if (is_wp_error($response) || 200 !== (int) wp_remote_retrieve_response_code($response)) {
            $this->set_error('Google OAuth: Token-Austausch fehlgeschlagen. Bitte Client und Redirect-URI prüfen.');
            $this->redirect('token_failed');
        }
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if (!is_array($data) || empty($data['refresh_token']) || empty($data['access_token'])) {
            $this->redirect('no_refresh_token');
        }
        $token = array(
            'refresh_token' => $this->encrypt((string) $data['refresh_token']),
            'access_token' => $this->encrypt((string) $data['access_token']),
            'expires_at' => time() + max(60, (int) ($data['expires_in'] ?? 3600)) - 90,
        );
        update_option(self::TOKEN, $token, false);
        $this->set_error('');
        $this->redirect('connected');
    }

    private function set_error(string $message): void {
        update_option(self::LAST_ERROR, array('at' => current_time('mysql'), 'message' => $message), false);
    }

    private function access_token() {
        $token = get_option(self::TOKEN, array());
        if (!is_array($token) || empty($token['refresh_token'])) {
            return new WP_Error('not_connected', 'Google Search Console ist nicht verbunden.');
        }
        $saved_token = $this->decrypt((string) ($token['access_token'] ?? ''));
        if ($saved_token && (int) ($token['expires_at'] ?? 0) > time() + 60) {
            return $saved_token;
        }
        $creds = $this->credentials();
        $refresh = $this->decrypt((string) $token['refresh_token']);
        if (!$refresh || !$creds['id'] || !$creds['secret']) {
            return new WP_Error('missing_oauth', 'OAuth-Zugangsdaten fehlen oder konnten nicht entschlüsselt werden.');
        }
        $response = wp_remote_post('https://oauth2.googleapis.com/token', array(
            'timeout' => 15, 'redirection' => 0,
            'body' => array(
                'refresh_token' => $refresh, 'client_id' => $creds['id'], 'client_secret' => $creds['secret'],
                'grant_type' => 'refresh_token',
            ),
        ));
        if (is_wp_error($response)) {
            return $response;
        }
        $data = json_decode((string) wp_remote_retrieve_body($response), true);
        if (200 !== (int) wp_remote_retrieve_response_code($response) || !is_array($data) || empty($data['access_token'])) {
            return new WP_Error('refresh_failed', 'Google-Zugang muss möglicherweise erneut verbunden werden (Token abgelaufen oder widerrufen).');
        }
        $token['access_token'] = $this->encrypt((string) $data['access_token']);
        $token['expires_at'] = time() + max(60, (int) ($data['expires_in'] ?? 3600)) - 90;
        update_option(self::TOKEN, $token, false);
        return (string) $data['access_token'];
    }

    /** The URL is always assembled from a fixed Google API host, never from user input. */
    private function api(string $route, ?array $payload = null) {
        $token = $this->access_token();
        if (is_wp_error($token)) {
            return $token;
        }
        $endpoint = 'https://www.googleapis.com/webmasters/v3/' . ltrim($route, '/');
        $args = array(
            'timeout' => 12, 'redirection' => 0,
            'headers' => array('Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'),
            'limit_response_size' => 1250000,
        );
        if (null === $payload) {
            $response = wp_remote_get($endpoint, $args);
        } else {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($payload);
            $response = wp_remote_post($endpoint, $args);
        }
        if (is_wp_error($response)) {
            return $response;
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status < 200 || $status >= 300) {
            return new WP_Error('gsc_http_' . $status, 'Google API: HTTP ' . $status . '. Zugriffsrechte, Kontingent und Verbindung prüfen.');
        }
        $parsed = json_decode((string) wp_remote_retrieve_body($response), true);
        return is_array($parsed) ? $parsed : new WP_Error('gsc_json', 'Die Google API lieferte keine gültigen JSON-Daten.');
    }

    private function properties() {
        $token = (array) get_option(self::TOKEN, array());
        $cache_key = 'fc_gsc_sites_' . substr(hash('sha256', (string) ($token['refresh_token'] ?? '')), 0, 15);
        $cached = get_transient($cache_key);
        if (is_array($cached)) {
            return $cached;
        }
        $response = $this->api('sites');
        if (is_wp_error($response)) {
            return $response;
        }
        $sites = array_values(array_filter((array) ($response['siteEntry'] ?? array()), static function($entry) {
            return is_array($entry) && !empty($entry['siteUrl']) && 'siteUnverifiedUser' !== ($entry['permissionLevel'] ?? '');
        }));
        set_transient($cache_key, $sites, 30 * MINUTE_IN_SECONDS);
        return $sites;
    }

    /** Avoid accidental selection of another unrelated website in a Google account. */
    private function property_matches_site(string $property): bool {
        $site = home_url('/');
        $host = strtolower(rtrim((string) wp_parse_url($site, PHP_URL_HOST), '.'));
        $host = preg_replace('/^www\./', '', $host);
        if (str_starts_with($property, 'sc-domain:')) {
            return strtolower(rtrim(substr($property, 10), '.')) === $host;
        }
        // URL-prefix properties are not interchangeable with a different scheme,
        // hostname, subdirectory, or a partial path of the same site.
        $site_parts = wp_parse_url($site);
        $property_parts = wp_parse_url($property);
        if (!is_array($site_parts) || !is_array($property_parts)) { return false; }
        return strtolower((string) ($site_parts['scheme'] ?? '')) === strtolower((string) ($property_parts['scheme'] ?? ''))
            && strtolower((string) ($site_parts['host'] ?? '')) === strtolower((string) ($property_parts['host'] ?? ''))
            && (int) ($site_parts['port'] ?? (('https' === ($site_parts['scheme'] ?? '')) ? 443 : 80))
                === (int) ($property_parts['port'] ?? (('https' === ($property_parts['scheme'] ?? '')) ? 443 : 80))
            && trailingslashit((string) ($site_parts['path'] ?? '/')) === trailingslashit((string) ($property_parts['path'] ?? '/'));
    }

    public function save_property(): void {
        $this->authorize_admin();
        check_admin_referer('feuer_cookie_gsc_property');
        $site = trim(sanitize_text_field(wp_unslash($_POST['property'] ?? '')));
        $properties = $this->properties();
        if (is_wp_error($properties)) {
            $this->set_error($properties->get_error_message());
            $this->redirect('property_failed');
        }
        $known = array_map(static fn($p) => (string) $p['siteUrl'], $properties);
        if (!in_array($site, $known, true) || !$this->property_matches_site($site)) {
            $this->redirect('invalid_property');
        }
        $settings = $this->settings();
        $settings['property'] = $site;
        update_option(self::SETTINGS, $settings, false);
        delete_option(self::REPORT);
        delete_option(self::PROGRESS);
        $this->redirect('property_saved');
    }

    public function maybe_schedule(): void {
        if (!wp_next_scheduled(self::SYNC_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'twicedaily', self::SYNC_HOOK);
        }
    }

    public static function deactivate(): void {
        wp_clear_scheduled_hook(self::SYNC_HOOK);
        wp_clear_scheduled_hook(self::CHUNK_HOOK);
    }

    public function manual_sync(): void {
        $this->authorize_admin();
        check_admin_referer('feuer_cookie_gsc_sync');
        $result = $this->sync();
        if (is_wp_error($result)) {
            $this->redirect('sync_failed');
        }
        $this->redirect('synced');
    }

    public function scheduled_sync(): void {
        $settings = $this->settings();
        if (!empty($settings['auto_sync']) && $this->status()['connected'] && $settings['property']) {
            $this->sync();
        }
    }

    /**
     * Queue a staged synchronization. No admin request performs a string of long API calls.
     * Last successful report is retained until all stages finish.
     */
    public function sync() {
        $settings = $this->settings();
        $property = (string) $settings['property'];
        if ('' === $property || !$this->status()['connected']) {
            return new WP_Error('not_ready', 'Google Search Console ist nicht vollständig eingerichtet.');
        }
        $progress = (array) get_option(self::PROGRESS, array());
        if (!empty($progress['started']) && (int) $progress['started'] > time() - 30 * MINUTE_IN_SECONDS) {
            return new WP_Error('busy', 'Eine GSC-Synchronisierung ist bereits geplant oder läuft.');
        }
        // Old interrupted runs must not block future synchronization indefinitely.
        $end = (new DateTimeImmutable('now', new DateTimeZone('America/Los_Angeles')))->modify('-3 days');
        $start = $end->modify('-27 days');
        $run_id = wp_generate_uuid4();
        $progress = array(
            'id' => $run_id,
            'property' => $property,
            'started' => time(),
            'from' => $start->format('Y-m-d'),
            'to' => $end->format('Y-m-d'),
            'step' => 0,
            'offset' => 0,
            'partial' => array(),
            'data' => array(),
        );
        update_option(self::PROGRESS, $progress, false);
        if (!wp_schedule_single_event(time() + 10, self::CHUNK_HOOK, array($run_id, 0))) {
            delete_option(self::PROGRESS);
            return new WP_Error('cron_failed', 'WP-Cron konnte die Google-Synchronisierung nicht planen.');
        }
        return array('queued' => true, 'started' => current_time('mysql'));
    }

    /** One bounded Search Console API call per scheduled step. */
    public function process_sync_chunk(string $run_id, int $step): void {
        $progress = (array) get_option(self::PROGRESS, array());
        if (empty($progress['id']) || $progress['id'] !== $run_id
            || (int) ($progress['step'] ?? -1) !== $step) { return; }
        if (!$this->status()['connected']) { $this->set_error('OAuth-Verbindung fehlt.'); delete_option(self::PROGRESS); return; }
        $dimensions = array('query' => 1000, 'page' => 1000, 'date' => 40, 'device' => 10);
        $keys = array_keys($dimensions);
        $property = (string) $progress['property'];
        if ($step < count($keys)) {
            $dimension = $keys[$step];
            $response = $this->api('sites/' . rawurlencode($property) . '/searchAnalytics/query', array(
                'startDate' => (string) $progress['from'],
                'endDate' => (string) $progress['to'],
                'dimensions' => array($dimension),
                'type' => 'web', 'rowLimit' => $dimensions[$dimension],
                'startRow' => (int) ($progress['offset'] ?? 0),
            ));
            if (is_wp_error($response)) {
                $this->set_error('GSC ' . $dimension . ': ' . $response->get_error_message());
                delete_option(self::PROGRESS);
                return;
            }
            $rows = array();
            foreach ((array) ($response['rows'] ?? array()) as $row) {
                if (!is_array($row) || empty($row['keys'][0])) { continue; }
                $rows[] = array(
                    'key' => sanitize_text_field((string) $row['keys'][0]),
                    'clicks' => max(0, (float) ($row['clicks'] ?? 0)),
                    'impressions' => max(0, (float) ($row['impressions'] ?? 0)),
                    'ctr' => max(0, min(1, (float) ($row['ctr'] ?? 0))),
                    'position' => max(0, (float) ($row['position'] ?? 0)),
                );
            }
            $progress['data'][$dimension] = array_merge((array) ($progress['data'][$dimension] ?? array()), $rows);
            $offset = (int) ($progress['offset'] ?? 0);
            $max_rows = in_array($dimension, array('query','page'), true) ? 5000 : $dimensions[$dimension];
            if (count($rows) >= $dimensions[$dimension] && $offset + count($rows) < $max_rows) {
                $progress['offset'] = $offset + count($rows);
                update_option(self::PROGRESS, $progress, false);
                if (!wp_schedule_single_event(time() + 15, self::CHUNK_HOOK, array($run_id, $step))) {
                    $this->set_error('WP-Cron konnte die GSC-Folgeseite nicht planen.');
                    delete_option(self::PROGRESS);
                }
                return;
            }
            if (count($rows) >= $dimensions[$dimension] && $offset + count($rows) >= $max_rows) {
                $progress['partial'][$dimension] = true;
            }
            $progress['offset'] = 0;
        } else {
            $response = $this->api('sites/' . rawurlencode($property) . '/sitemaps');
            $progress['sitemaps'] = array();
            $progress['sitemaps_error'] = is_wp_error($response) ? $response->get_error_message() : '';
            if (!is_wp_error($response)) {
                foreach (array_slice((array) ($response['sitemap'] ?? array()), 0, 50) as $item) {
                    if (!is_array($item)) { continue; }
                    $progress['sitemaps'][] = array(
                        'path' => esc_url_raw((string) ($item['path'] ?? '')),
                        'lastSubmitted' => sanitize_text_field((string) ($item['lastSubmitted'] ?? '')),
                        'lastDownloaded' => sanitize_text_field((string) ($item['lastDownloaded'] ?? '')),
                        'isPending' => !empty($item['isPending']),
                        'warnings' => absint($item['warnings'] ?? 0),
                        'errors' => absint($item['errors'] ?? 0),
                    );
                }
            }
        }
        if ($step < 4) {
            $progress['step'] = $step + 1;
            update_option(self::PROGRESS, $progress, false);
            if (!wp_schedule_single_event(time() + 15, self::CHUNK_HOOK, array($run_id, $step + 1))) {
                $this->set_error('WP-Cron konnte den nächsten GSC-Schritt nicht planen.');
                delete_option(self::PROGRESS);
            }
            return;
        }
        // Commit all dimensions together; never display a half-completed report.
        $current = $this->settings();
        if ((string) $current['property'] !== $property) { delete_option(self::PROGRESS); return; }
        update_option(self::REPORT, array(
            'sitemaps' => (array) ($progress['sitemaps'] ?? array()),
            'sitemaps_error' => (string) ($progress['sitemaps_error'] ?? ''),
            'property' => $property,
            'from' => (string) $progress['from'],
            'to' => (string) $progress['to'],
            'synced_at' => current_time('mysql'),
            'data' => (array) ($progress['data'] ?? array()),
            'partial' => (array) ($progress['partial'] ?? array()),
        ), false);
        delete_option(self::PROGRESS);
        $this->set_error('');
    }

    public function disconnect(): void {
        $this->authorize_admin();
        check_admin_referer('feuer_cookie_gsc_disconnect');
        delete_option(self::TOKEN);
        delete_option(self::REPORT);
        delete_option(self::PROGRESS);
        delete_option(self::LAST_ERROR);
        $settings = $this->settings();
        $settings['property'] = '';
        update_option(self::SETTINGS, $settings, false);
        $this->redirect('disconnected');
    }

    private function notices() {
        $notices = array(
            'credentials_saved' => 'OAuth-Zugangsdaten wurden gespeichert.',
            'missing_credentials' => 'Zuerst OAuth-Client-ID und Client-Secret speichern.',
            'invalid_state' => 'Ungültige oder abgelaufene OAuth-Anfrage. Verbindung erneut starten.',
            'access_denied' => 'Google-Zugriff wurde abgelehnt.',
            'invalid_code' => 'Ungültiger OAuth-Code.',
            'token_failed' => 'Google-Token konnte nicht abgerufen werden.',
            'no_refresh_token' => 'Kein Refresh-Token erhalten. Bitte erneut verbinden und Offline-Zugriff bestätigen.',
            'connected' => 'Google verbunden. Bitte eine bestätigte Website-Eigenschaft auswählen.',
            'property_failed' => 'Google-Eigenschaften konnten nicht geladen werden.',
            'invalid_property' => 'Eigenschaft ist nicht verifiziert oder gehört nicht zu dieser Website.',
            'property_saved' => 'Search Console-Eigenschaft ausgewählt.',
            'sync_failed' => 'Synchronisierung fehlgeschlagen. Siehe Fehlerhinweis.',
            'synced' => 'GSC-Synchronisierung geplant. Die Ergebnisse erscheinen nach Abschluss der WP-Cron-Schritte.',
            'disconnected' => 'Google getrennt. Gespeicherte Berichte und Tokens entfernt.',
        );
        $notice = sanitize_key(wp_unslash($_GET['gsc_notice'] ?? ''));
        if (isset($notices[$notice])) {
            echo '<div class="notice notice-' . (in_array($notice, array('connected', 'synced', 'credentials_saved', 'property_saved', 'disconnected'), true) ? 'success' : 'warning') . ' inline"><p>' . esc_html($notices[$notice]) . '</p></div>';
        }
    }

    private function post_form(string $action, string $label, string $style = 'secondary'): void {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline-block;margin:6px 8px 6px 0;">';
        wp_nonce_field('feuer_cookie_gsc_' . str_replace('feuer_cookie_gsc_', '', $action));
        echo '<input type="hidden" name="action" value="' . esc_attr($action) . '"><button class="button ' . ('primary' === $style ? 'button-primary' : '') . '" type="submit">' . esc_html($label) . '</button></form>';
    }

    public function render_panel(): void {
        $settings = $this->settings();
        $creds = $this->credentials();
        $status = $this->status();
        $report = get_option(self::REPORT, array());
        $this->notices();
        echo '<div class="feuer-cookie-seo-section"><h2>Google Search Console · Suchanfragen & Leistung</h2><p>Offizieller Google Search Console API-Zugriff (nur Lesen). Es werden keine Passwörter oder Besucher-Cookies an Google gesendet. Die Synchronisierung beginnt erst nach Ihrer Anmeldung und Auswahl der eigenen Property.</p>';
        echo '<p><strong>OAuth-Redirect-URI:</strong> <code>' . esc_html($this->callback_url()) . '</code></p>';
        echo '<p class="description">Ein Google Cloud-Projekt mit aktivierter Search Console API und einem OAuth-Webclient ist nötig. Die Redirect-URI muss im Google-Cloud-Client identisch eingetragen sein. Google kann eine OAuth-Consent-Screen-Konfiguration verlangen.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('feuer_cookie_gsc_save');
        echo '<input type="hidden" name="action" value="feuer_cookie_gsc_save"><table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="fc-gsc-client">OAuth Client ID</label></th><td><input class="regular-text" id="fc-gsc-client" name="client_id" value="' . esc_attr($creds['id']) . '" ' . (defined('FEUER_COOKIE_GSC_CLIENT_ID') ? 'readonly' : '') . '></td></tr>';
        echo '<tr><th scope="row"><label for="fc-gsc-secret">OAuth Client Secret</label></th><td><input class="regular-text" id="fc-gsc-secret" type="password" name="client_secret" value="" placeholder="' . esc_attr($creds['secret'] ? 'Bereits gespeichert · nur für Änderung ausfüllen' : 'Client-Secret eingeben') . '" autocomplete="off" ' . (defined('FEUER_COOKIE_GSC_CLIENT_SECRET') ? 'readonly' : '') . '></td></tr>';
        echo '<tr><th scope="row">Automatische Synchronisierung</th><td><label><input type="checkbox" name="auto_sync" value="1" ' . checked($settings['auto_sync'], true, false) . '> Zweimal täglich mit WP-Cron (bei verfügbarer Ausführung)</label></td></tr>';
        echo '</tbody></table>';
        submit_button('Verbindungseinstellungen speichern', 'secondary');
        echo '</form>';
        if ($creds['id'] && $creds['secret']) {
            $this->post_form('feuer_cookie_gsc_connect', $status['connected'] ? 'Google erneut verbinden' : 'Mit Google verbinden', 'primary');
        }
        if ($status['connected']) {
            $this->post_form('feuer_cookie_gsc_disconnect', 'Google-Verbindung trennen & Berichte löschen');
            echo '<h3>Eigenschaft auswählen</h3>';
            $properties = $this->properties();
            if (is_wp_error($properties)) {
                echo '<p class="notice notice-warning inline">' . esc_html($properties->get_error_message()) . '</p>';
            } else {
                echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
                wp_nonce_field('feuer_cookie_gsc_property');
                echo '<input type="hidden" name="action" value="feuer_cookie_gsc_property"><select name="property" aria-label="Google Search Console Property">';
                $matches = 0;
                foreach ($properties as $property) {
                    $url = (string) $property['siteUrl'];
                    if (!$this->property_matches_site($url)) {
                        continue;
                    }
                    $matches++;
                    echo '<option value="' . esc_attr($url) . '" ' . selected($settings['property'], $url, false) . '>' . esc_html($url) . '</option>';
                }
                echo '</select> ';
                echo '<button class="button" type="submit" ' . (!$matches ? 'disabled' : '') . '>Eigenschaft speichern</button></form>';
                if (!$matches) {
                    echo '<p>Keine verifizierte Eigenschaft für diese Domain gefunden. Website zuerst in Google Search Console bestätigen.</p>';
                }
            }
        }
        $error = (array) get_option(self::LAST_ERROR, array());
        if (!empty($error['message'])) {
            echo '<p class="notice notice-error inline"><strong>Letzter API-Fehler:</strong> ' . esc_html($error['message']) . ' (' . esc_html((string) ($error['at'] ?? '')) . ')</p>';
        }
        if ($status['connected'] && $status['property']) {
            echo '<h3>Suchleistungsdaten</h3><p>Eigenschaft: <strong>' . esc_html($status['property']) . '</strong></p>';
            $sync_progress = (array) get_option(self::PROGRESS, array());
            if (!empty($sync_progress['started']) && (int) $sync_progress['started'] > time() - 30 * MINUTE_IN_SECONDS) {
                echo '<p class="notice notice-info inline">GSC-Synchronisierung läuft: Schritt ' . esc_html((string) ((int) ($sync_progress['step'] ?? 0) + 1)) . '/5 · WP-Cron muss erreichbar sein. Letzter kompletter Bericht bleibt sichtbar.</p>';
            } else {
                if (!empty($sync_progress['started'])) {
                    echo '<p class="notice notice-warning inline">Letzter GSC-Job ist abgelaufen oder WP-Cron läuft nicht. Synchronisierung erneut starten und Cron-Konfiguration prüfen.</p>';
                }
                $this->post_form('feuer_cookie_gsc_sync', 'Jetzt synchronisieren', 'primary');
            }
            $this->render_report(is_array($report) ? $report : array());
        } else {
            echo '<p>Erst nach Verbindung werden echte Suchanfragen und Leistungsdaten angezeigt.</p>';
        }
        echo '</div>';
    }

    private function render_report(array $report): void {
        if (!$report || empty($report['data'])) {
            echo '<p>Noch keine synchronisierten Suchdaten vorhanden.</p>';
            return;
        }
        echo '<p>Zeitraum: <strong>' . esc_html($report['from'] ?? '') . ' – ' . esc_html($report['to'] ?? '') . '</strong> · Letzter Sync: ' . esc_html($report['synced_at'] ?? '') . '</p>';
        if (!empty($report['partial'])) {
            echo '<p class="notice notice-warning inline">Suchanfragen oder Seiten wurden bis zum API-Limit synchronisiert (max. 5.000 pro Dimension). Die Detailtabellen sind möglicherweise unvollständig; Tageswerte werden separat berechnet.</p>';
        }

        $dates = (array) ($report['data']['date'] ?? array());
        $clicks = 0;
        $impressions = 0;
        $weighted_position = 0.0;
        foreach ($dates as $row) {
            $clicks += (float) ($row['clicks'] ?? 0);
            $impressions += (float) ($row['impressions'] ?? 0);
            $weighted_position += (float) ($row['position'] ?? 0) * (float) ($row['impressions'] ?? 0);
        }
        echo '<div class="feuer-cookie-seo-metrics"><div><span>Klicks (Google)</span><strong>' . esc_html(number_format_i18n($clicks)) . '</strong></div><div><span>Impressionen</span><strong>' . esc_html(number_format_i18n($impressions)) . '</strong></div><div><span>CTR</span><strong>' . esc_html($impressions > 0 ? number_format_i18n(100 * $clicks / $impressions, 2) . '%' : '-') . '</strong></div><div><span>Position (Ø)</span><strong>' . esc_html($impressions > 0 ? number_format_i18n($weighted_position / $impressions, 1) : '-') . '</strong></div></div>';
        $opportunities = array_values(array_filter((array) ($report['data']['query'] ?? array()), static function($row) {
            // Indicators, not promises: visible queries ranking on result pages 1–3 with low CTR.
            return (float) ($row['impressions'] ?? 0) >= 20
                && (float) ($row['position'] ?? 0) >= 4
                && (float) ($row['position'] ?? 0) <= 30
                && (float) ($row['ctr'] ?? 0) <= 0.06;
        }));
        usort($opportunities, static fn($a, $b) => (float) $b['impressions'] <=> (float) $a['impressions']);
        echo '<h3>SEO-Chancen nach Suchdaten</h3><p>Suchanfragen mit mindestens 20 Impressionen, durchschnittlicher Position 4–30 und höchstens 6 % CTR. Bitte zuerst Suchintention, Zielseite und Suchergebnis-Snippet manuell prüfen. Dies sind keine automatischen Ranking-Prognosen.</p>';
        if ($opportunities) {
            echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Suchanfrage</th><th>Impressionen</th><th>CTR</th><th>Position</th><th>Empfohlene Prüfung</th></tr></thead><tbody>';
            foreach (array_slice($opportunities, 0, 25) as $row) {
                echo '<tr><td>' . esc_html((string) $row['key']) . '</td><td>' . esc_html(number_format_i18n((float) $row['impressions'], 0)) . '</td><td>' . esc_html(number_format_i18n((float) $row['ctr'] * 100, 2)) . '%</td><td>' . esc_html(number_format_i18n((float) $row['position'], 1)) . '</td><td>Titel, Beschreibung, Inhalte und interne Links prüfen</td></tr>';
            }
            echo '</tbody></table></div>';
        } else {
            echo '<p>Im aktuellen Datenfenster keine Suchanfragen nach diesen Kriterien gefunden.</p>';
        }
        if (!empty($report['sitemaps'])) {
            echo '<h3>Von Google registrierte Sitemaps</h3><div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Sitemap</th><th>Letzter Abruf</th><th>Fehler</th><th>Warnungen</th></tr></thead><tbody>';
            foreach ((array) $report['sitemaps'] as $entry) {
                echo '<tr><td>' . esc_html((string) ($entry['path'] ?? '')) . '</td><td>' . esc_html((string) ($entry['lastDownloaded'] ?? '-')) . '</td><td>' . esc_html((string) ($entry['errors'] ?? 0)) . '</td><td>' . esc_html((string) ($entry['warnings'] ?? 0)) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        } elseif (!empty($report['sitemaps_error'])) {
            echo '<p>Google-Sitemap-Status konnte nicht geladen werden: ' . esc_html((string) $report['sitemaps_error']) . '</p>';
        }
        foreach (array('query' => 'Suchanfragen', 'page' => 'Suchseiten', 'device' => 'Geräte') as $dimension => $title) {
            echo '<h3>' . esc_html($title) . '</h3>';
            $rows = array_slice((array) ($report['data'][$dimension] ?? array()), 0, 50);
            if (!$rows) {
                echo '<p>Keine Daten.</p>';
                continue;
            }
            echo '<div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>' . esc_html($title) . '</th><th>Klicks</th><th>Impressionen</th><th>CTR</th><th>Position</th></tr></thead><tbody>';
            foreach ($rows as $row) {
                $value = (string) ($row['key'] ?? '');
                echo '<tr><td>' . esc_html($value) . '</td><td>' . esc_html(number_format_i18n((float) ($row['clicks'] ?? 0), 0)) . '</td><td>' . esc_html(number_format_i18n((float) ($row['impressions'] ?? 0), 0)) . '</td><td>' . esc_html(number_format_i18n((float) ($row['ctr'] ?? 0) * 100, 2)) . '%</td><td>' . esc_html(number_format_i18n((float) ($row['position'] ?? 0), 1)) . '</td></tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '<p class="description">Die Gesamtwerte basieren auf Tageszeilen, nicht auf der Summe der Suchanfragen. Anonymisierte Suchanfragen und API-Limits können Tabellenwerte unvollständig machen. Google-Daten sind keine lokalen Sitzungen.</p>';
    }
}
