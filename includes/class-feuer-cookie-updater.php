<?php
/**
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 */
/**
 * Plugin update integration for the developer-hosted release server.
 *
 * The admin shows only the host (wdmin.com); requests carry no site address
 * or local plugin path.
 *
 * @package Feuer_Cookie
 */

if (! defined('ABSPATH')) {
	exit;
}

class Feuer_Cookie_Updater {

	const PACKAGE_HASH_ALGORITHM = 'sha256';
	const RELEASE_HOST = 'wdmin.com';

	/**
	 * Site transient cache key for the remote manifest.
	 *
	 * @var string
	 */
	private $cache_key = FEUER_COOKIE_UPDATE_CACHE_KEY;

	/**
	 * Cache lifetime in seconds.
	 *
	 * @var int
	 */
	private $cache_ttl = 21600;

	/**
	 * Main plugin file.
	 *
	 * @var string
	 */
	private $plugin_file = '';

	/**
	 * WordPress plugin basename.
	 *
	 * @var string
	 */
	private $plugin_basename = '';

	/**
	 * Plugin slug.
	 *
	 * @var string
	 */
	private $slug = FEUER_COOKIE_SLUG;

	/**
	 * Remote JSON manifest URL.
	 *
	 * @var string
	 */
	private $manifest_url = '';

	/**
	 * Constructor.
	 *
	 * @param string $plugin_file Absolute plugin bootstrap path.
	 */
	public function __construct($plugin_file) {
		$this->plugin_file     = (string) $plugin_file;
		$this->plugin_basename = plugin_basename($plugin_file);
		$this->manifest_url    = $this->sanitize_release_url(self::base_url() . 'update.json');

		add_filter('pre_set_site_transient_update_plugins', array($this, 'inject_update_metadata'));
		add_filter('plugins_api', array($this, 'inject_plugin_information'), 20, 3);
		add_filter('auto_update_plugin', array($this, 'maybe_enable_auto_update'), 20, 2);
		add_filter('upgrader_pre_download', array($this, 'verify_package'), 10, 4);
		add_filter('upgrader_source_selection', array($this, 'normalize_source_directory'), 1, 3);
		add_action('upgrader_process_complete', array($this, 'purge_manifest_cache'), 10, 2);
		add_action('delete_site_transient_update_plugins', array($this, 'delete_manifest_cache'));
		add_filter('http_request_args', array($this, 'anonymize_release_request'), 10, 2);
	}

	/**
	 * Requests to the release server carry no site address, no plugin path and
	 * no installation details: only a neutral client name with the version.
	 * WordPress would otherwise send "WordPress/x.y; https://<site>" as User-Agent.
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return array
	 */
	public function anonymize_release_request($args, $url) {
		if (! is_array($args) || '' === $this->sanitize_release_url((string) $url)) {
			return $args;
		}

		$args['user-agent'] = 'Feuer-Cookie/' . FEUER_COOKIE_VERSION;
		$headers = isset($args['headers']) && is_array($args['headers']) ? $args['headers'] : array();

		foreach (array_keys($headers) as $name) {
			if (in_array(strtolower((string) $name), array('referer', 'user-agent', 'cookie', 'authorization', 'wp_site_url', 'x-wp-site'), true)) {
				unset($headers[ $name ]);
			}
		}

		$args['headers'] = $headers;
		$args['cookies'] = array();

		return $args;
	}

	/**
	 * Update address, assembled at runtime. Staging servers can be set with the
	 * constant FEUER_COOKIE_UPDATE_BASE or the filter below (https only).
	 *
	 * @return string
	 */
	private static function base_url() {
		$default = 'https://' . implode('/', array(self::RELEASE_HOST, 'projekt', 'plugins', FEUER_COOKIE_SLUG));
		$base    = defined('FEUER_COOKIE_UPDATE_BASE') ? (string) constant('FEUER_COOKIE_UPDATE_BASE') : $default;
		$base    = (string) apply_filters('feuer_cookie_update_base_url', $base);

		return trailingslashit(0 === strpos($base, 'https://') ? $base : $default);
	}

	/**
	 * Add developer-hosted update information to the WordPress update transient.
	 *
	 * @param object $transient Core update transient.
	 * @return object
	 */
	public function inject_update_metadata($transient) {
		if (! is_object($transient)) {
			$transient = new stdClass();
		}

		$manifest = $this->get_manifest();

		if (empty($manifest)) {
			return $transient;
		}

		$update = $this->build_update_payload($manifest);

		if (version_compare(FEUER_COOKIE_VERSION, (string) $manifest['version'], '<')) {
			if (! isset($transient->response) || ! is_array($transient->response)) {
				$transient->response = array();
			}

			$transient->response[ $this->plugin_basename ] = $update;
			return $transient;
		}

		if (! isset($transient->no_update) || ! is_array($transient->no_update)) {
			$transient->no_update = array();
		}

		$transient->no_update[ $this->plugin_basename ] = $update;

		return $transient;
	}

	/**
	 * Provide plugin information for the details modal.
	 *
	 * @param mixed  $result Current result.
	 * @param string $action API action.
	 * @param object $args   Request arguments.
	 * @return mixed
	 */
	public function inject_plugin_information($result, $action, $args) {
		$slug = is_object($args) && ! empty($args->slug) ? sanitize_key((string) $args->slug) : '';

		if ('plugin_information' !== $action || $this->slug !== $slug) {
			return $result;
		}

		$manifest = $this->get_manifest();

		if (empty($manifest)) {
			return $result;
		}

		return (object) array(
			'name'          => (string) $manifest['name'],
			'slug'          => $this->slug,
			'version'       => (string) $manifest['version'],
			'author'        => sprintf(
				'<a href="%s">%s</a>',
				esc_url((string) $manifest['author_homepage']),
				esc_html((string) $manifest['author'])
			),
			'author_profile' => (string) $manifest['author_homepage'],
			'homepage'      => FEUER_COOKIE_HOME_URL,
			'requires'      => (string) $manifest['requires'],
			'tested'        => (string) $manifest['tested'],
			'requires_php'  => (string) $manifest['requires_php'],
			'last_updated'  => (string) $manifest['last_updated'],
			'download_link' => '',
			'sections'      => (array) $manifest['sections'],
			'banners'       => (array) $manifest['banners'],
			'icons'         => (array) $manifest['icons'],
			'external'      => true,
		);
	}

	/**
	 * Enable background auto-updates when the remote manifest requests it.
	 *
	 * @param bool  $update Current auto-update decision.
	 * @param mixed $item   Plugin update object.
	 * @return bool
	 */
	public function maybe_enable_auto_update($update, $item) {
		// A remote update manifest must never override the site owner's selection.
		return $update;
	}

	/**
	 * Clear cached manifest after this plugin has been upgraded.
	 *
	 * @param WP_Upgrader $upgrader   Upgrader instance.
	 * @param array       $hook_extra Context data.
	 * @return void
	 */
	public function purge_manifest_cache($upgrader, $hook_extra) {
		$plugins = isset($hook_extra['plugins']) && is_array($hook_extra['plugins']) ? $hook_extra['plugins'] : array();

		if ('update' !== ($hook_extra['action'] ?? '') || 'plugin' !== ($hook_extra['type'] ?? '')) {
			return;
		}

		if (in_array($this->plugin_basename, $plugins, true)) {
			$this->delete_manifest_cache();
		}
	}

	/**
	 * Delete the cached manifest.
	 *
	 * @return void
	 */
	public function delete_manifest_cache() {
		delete_site_transient($this->cache_key);
	}

	/**
	 * Fetch and normalise the release manifest.
	 *
	 * @return array<string,mixed>
	 */
	private function get_manifest($force = false) {
		$cached = $force ? false : get_site_transient($this->cache_key);

		if (is_array($cached) && ! empty($cached['version'])) {
			return $cached;
		}

		if (! $this->manifest_url) {
			return array();
		}

		$response = wp_safe_remote_get(
			$this->manifest_url,
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept' => 'application/json',
				),
			)
		);

		if (is_wp_error($response)) {
			return array();
		}

		$status = (int) wp_remote_retrieve_response_code($response);

		if (200 !== $status) {
			return array();
		}

		$decoded = json_decode((string) wp_remote_retrieve_body($response), true);

		if (! is_array($decoded)) {
			return array();
		}

		$manifest = $this->normalize_manifest($decoded);

		if (empty($manifest)) {
			return array();
		}

		set_site_transient($this->cache_key, $manifest, $this->cache_ttl);

		return $manifest;
	}

	/**
	 * Validate manifest data and fill fallback values.
	 *
	 * @param array<string,mixed> $manifest Raw manifest.
	 * @return array<string,mixed>
	 */
	private function normalize_manifest($manifest) {
		$slug    = sanitize_key((string) ($manifest['slug'] ?? ''));
		$version = sanitize_text_field((string) ($manifest['version'] ?? ''));
		$package_url = $this->sanitize_release_url((string) ($manifest['package_url'] ?? ''));
		$hash = strtolower(preg_replace('/[^a-fA-F0-9]/', '', (string) ($manifest['package_hash'] ?? '')));
		$algorithm = sanitize_key((string) ($manifest['package_hash_algorithm'] ?? ''));

		if ($this->slug !== $slug || '' === $version || ! $package_url || self::PACKAGE_HASH_ALGORITHM !== $algorithm || 64 !== strlen($hash)) {
			return array();
		}

		// A stale remote manifest must never lower the hard requirements in this release.
		$manifest_requires_wp = sanitize_text_field((string) ($manifest['requires'] ?? FEUER_COOKIE_MIN_WP_VERSION));
		$manifest_requires_php = sanitize_text_field((string) ($manifest['requires_php'] ?? FEUER_COOKIE_MIN_PHP_VERSION));
		$requires_wp = version_compare($manifest_requires_wp, FEUER_COOKIE_MIN_WP_VERSION, '<') ? FEUER_COOKIE_MIN_WP_VERSION : $manifest_requires_wp;
		$requires_php = version_compare($manifest_requires_php, FEUER_COOKIE_MIN_PHP_VERSION, '<') ? FEUER_COOKIE_MIN_PHP_VERSION : $manifest_requires_php;

		$sections = array();

		foreach ((array) ($manifest['sections'] ?? array()) as $section_key => $section_value) {
			$key = sanitize_key((string) $section_key);

			if ('' === $key) {
				continue;
			}

			$sections[ $key ] = wp_kses_post((string) $section_value);
		}

		return array(
			'name'            => sanitize_text_field((string) ($manifest['name'] ?? 'Feuer-Cookie')),
			'version'         => $version,
			'homepage'        => $this->sanitize_release_url((string) ($manifest['homepage'] ?? FEUER_COOKIE_HOME_URL)) ?: FEUER_COOKIE_HOME_URL,
			'details_url'     => $this->sanitize_release_url((string) ($manifest['details_url'] ?? FEUER_COOKIE_HOME_URL)) ?: FEUER_COOKIE_HOME_URL,
			'download_url'    => $package_url,
			'package_url'     => $package_url,
			'package_hash'    => $hash,
			'package_hash_algorithm' => $algorithm,
			'author'          => sanitize_text_field((string) ($manifest['author'] ?? 'Walter Färber')),
			'author_homepage' => $this->sanitize_release_url((string) ($manifest['author_homepage'] ?? FEUER_COOKIE_AUTHOR_URL)) ?: FEUER_COOKIE_AUTHOR_URL,
			'requires'        => $requires_wp,
			'tested'          => sanitize_text_field((string) ($manifest['tested'] ?? FEUER_COOKIE_MIN_WP_VERSION)),
			'requires_php'    => $requires_php,
			'last_updated'    => sanitize_text_field((string) ($manifest['last_updated'] ?? gmdate('Y-m-d H:i:s'))),
			'autoupdate'      => ! empty($manifest['autoupdate']),
			'sections'        => $sections,
			'banners'         => $this->normalize_image_map((array) ($manifest['banners'] ?? array())),
			'icons'           => $this->normalize_image_map((array) ($manifest['icons'] ?? array())),
		);
	}

	/**
	 * Sanitize icon or banner URL maps.
	 *
	 * @param array<string,mixed> $images Raw image map.
	 * @return array<string,string>
	 */
	private function normalize_image_map($images) {
		$normalized = array();

		foreach ($images as $size => $url) {
			$key = sanitize_key((string) $size);
			$src = $this->sanitize_release_url((string) $url);

			if ($key && $src) {
				$normalized[ $key ] = $src;
			}
		}

		return $normalized;
	}

	/**
	 * Download the package ourselves so its checksum is verified before WordPress
	 * extracts it. The manifest and archive must both remain on wdmin.com.
	 *
	 * @param mixed       $reply Existing pre-download response.
	 * @param string      $package Package URL.
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @param array       $hook_extra Update context.
	 * @return mixed
	 */
	public function verify_package($reply, $package, $upgrader, $hook_extra) {
		if (false !== $reply && null !== $reply) {
			return $reply;
		}

		$plugin  = is_array($hook_extra) ? (string) ($hook_extra['plugin'] ?? '') : '';
		$plugins = is_array($hook_extra) ? array_map('strval', (array) ($hook_extra['plugins'] ?? array())) : array();

		if ($this->plugin_basename !== $plugin && ! in_array($this->plugin_basename, $plugins, true)) {
			return $reply;
		}

		$package_url = $this->sanitize_release_url($package);
		$manifest    = $this->get_manifest(true);

		if (! $package_url || empty($manifest) || ! hash_equals((string) $manifest['package_url'], $package_url)) {
			return new WP_Error('feuer_cookie_update_manifest', 'Das Update wurde blockiert: Das Paket stimmt nicht mit dem freigegebenen Manifest überein.');
		}

		if (self::PACKAGE_HASH_ALGORITHM !== ($manifest['package_hash_algorithm'] ?? '') || 64 !== strlen((string) ($manifest['package_hash'] ?? ''))) {
			return new WP_Error('feuer_cookie_update_hash_missing', 'Das Update wurde blockiert: Die SHA-256-Prüfsumme fehlt.');
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		$downloaded_file = download_url($package_url, 300);

		if (is_wp_error($downloaded_file)) {
			return new WP_Error('feuer_cookie_update_download', 'Update-Server nicht erreichbar. Bitte später erneut versuchen.');
		}

		$actual_hash = hash_file(self::PACKAGE_HASH_ALGORITHM, $downloaded_file);

		if (! is_string($actual_hash) || ! hash_equals((string) $manifest['package_hash'], strtolower($actual_hash))) {
			wp_delete_file($downloaded_file);
			return new WP_Error('feuer_cookie_update_hash_mismatch', 'Das Update wurde blockiert: Die SHA-256-Prüfsumme stimmt nicht.');
		}

		return $downloaded_file;
	}

	/**
	 * Ensure the archive is installed into the stable plugin directory.
	 *
	 * @param string      $source Extracted source directory.
	 * @param string      $remote_source Temporary extraction root.
	 * @param WP_Upgrader $upgrader Upgrader instance.
	 * @return string
	 */
	public function normalize_source_directory($source, $remote_source, $upgrader) {
		global $wp_filesystem;

		if (! $wp_filesystem instanceof WP_Filesystem_Base) {
			return $source;
		}

		$options = isset($upgrader->skin->options) && is_array($upgrader->skin->options) ? $upgrader->skin->options : array();
		$plugin  = (string) ($options['plugin'] ?? '');

		if ($plugin && $this->plugin_basename !== $plugin) {
			return $source;
		}

		if (! $wp_filesystem->exists(trailingslashit($source) . basename($this->plugin_file))) {
			return $source;
		}

		$correct_source = trailingslashit($remote_source) . $this->slug . '/';

		if (trailingslashit($source) === $correct_source) {
			return $source;
		}

		return $wp_filesystem->move($source, $correct_source) ? $correct_source : $source;
	}

	/**
	 * Restrict release resources to the official HTTPS origin.
	 *
	 * @param string $url Candidate URL.
	 * @return string
	 */
	private function sanitize_release_url($url) {
		$url   = esc_url_raw(trim((string) $url));
		$parts = wp_parse_url($url);
		$host  = strtolower((string) ($parts['host'] ?? ''));

		if ('https' !== strtolower((string) ($parts['scheme'] ?? ''))) {
			return '';
		}

		$allowed = array(self::RELEASE_HOST, 'www.' . self::RELEASE_HOST, strtolower((string) wp_parse_url(self::base_url(), PHP_URL_HOST)));
		if (! in_array($host, $allowed, true)) {
			return '';
		}

		if (! empty($parts['user']) || ! empty($parts['pass']) || (isset($parts['port']) && 443 !== (int) $parts['port'])) {
			return '';
		}

		return $url;
	}

	/**
	 * Build the update response payload expected by WordPress core.
	 *
	 * @param array<string,mixed> $manifest Release manifest.
	 * @return object
	 */
	private function build_update_payload($manifest) {
		return (object) array(
			'id'           => $this->slug,
			'slug'         => $this->slug,
			'plugin'       => $this->plugin_basename,
			'new_version'  => (string) $manifest['version'],
			'url'          => FEUER_COOKIE_HOME_URL,
			'package'      => (string) $manifest['package_url'],
			'icons'        => (array) $manifest['icons'],
			'banners'      => (array) $manifest['banners'],
			'requires'     => (string) $manifest['requires'],
			'tested'       => (string) $manifest['tested'],
			'requires_php' => (string) $manifest['requires_php'],
			'autoupdate'   => ! empty($manifest['autoupdate']),
		);
	}
}
