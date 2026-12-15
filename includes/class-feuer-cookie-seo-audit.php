<?php
/**
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 */
/**
 * Local SEO audit for published WordPress content.
 *
 * @package Feuer_Cookie
 */

if (! defined('ABSPATH')) {
	exit;
}

class Feuer_Cookie_SEO_Audit {

	/** @var bool Whether the scan hit the safety cap for very large sites. */
	private $scan_truncated = false;

	/**
	 * Run the on-page SEO audit.
	 *
	 * @param string $events_table Events table name.
	 * @return array<string,mixed>
	 */
	public function scan($events_table = '') {
		$posts     = $this->get_public_posts();
		$traffic   = $this->get_page_view_map($events_table, 30);
		$rows      = array();
		$totals    = array(
			'pages'      => 0,
			'critical'   => 0,
			'warnings'   => 0,
			'opportunity'=> 0,
			'traffic'    => 0,
		);

		foreach ($posts as $post) {
			$row = $this->audit_post($post, $traffic);
			$rows[] = $row;

			$totals['pages']++;
			$totals['critical'] += (int) ('critical' === $row['severity']);
			$totals['warnings'] += (int) ('warning' === $row['severity']);
			$totals['opportunity'] += (int) ('opportunity' === $row['severity']);
			$totals['traffic'] += (int) $row['views_30d'];
		}

		// Duplicate titles and descriptions within the scanned set are actionable
		// on-page risks, but not a guarantee of search-engine duplication.
		$title_map = array();
		$description_map = array();
		foreach ($rows as $idx => $row) {
			$title_key = function_exists('mb_strtolower') ? mb_strtolower(trim((string) ($row['seo_title'] ?? '')), 'UTF-8') : strtolower(trim((string) ($row['seo_title'] ?? '')));
			$desc_key = function_exists('mb_strtolower') ? mb_strtolower(trim((string) ($row['description'] ?? '')), 'UTF-8') : strtolower(trim((string) ($row['description'] ?? '')));
			if ('' !== $title_key) { $title_map[$title_key][] = $idx; }
			if ('' !== $desc_key) { $description_map[$desc_key][] = $idx; }
		}
		foreach (array($title_map, $description_map) as $map_idx => $map) {
			foreach ($map as $matches) {
				if (count($matches) < 2) { continue; }
				foreach ($matches as $idx) {
					$rows[$idx]['score'] = max(0, (int) $rows[$idx]['score'] - 7);
					$rows[$idx]['issues'][] = 0 === $map_idx ? 'SEO-Titel mehrfach verwendet' : 'Meta-Beschreibung mehrfach verwendet';
					$rows[$idx]['actions'][] = 0 === $map_idx ? 'Eindeutigen Seitentitel vergeben' : 'Individuelle Seitenbeschreibung verfassen';
					$rows[$idx]['severity'] = $this->severity_for($rows[$idx]['score'], $rows[$idx]['views_30d']);
				}
			}
		}
		$totals['critical'] = 0;
		$totals['warnings'] = 0;
		$totals['opportunity'] = 0;
		foreach ($rows as $row) {
			$totals['critical'] += (int) ('critical' === $row['severity']);
			$totals['warnings'] += (int) ('warning' === $row['severity']);
			$totals['opportunity'] += (int) ('opportunity' === $row['severity']);
		}

		usort(
			$rows,
			static function ($a, $b) {
				if ((int) $a['score'] === (int) $b['score']) {
					return (int) $b['views_30d'] <=> (int) $a['views_30d'];
				}

				return (int) $a['score'] <=> (int) $b['score'];
			}
		);

		return array(
			'generated_at' => current_time('mysql'),
			'source'       => 'local_wordpress_content',
			'lookback_days'=> 30,
			'truncated'   => $this->scan_truncated,
			'limit'       => 3000,
			'totals'       => $totals,
			'rows'         => $rows,
			'recommendations' => $this->build_recommendations($rows),
		);
	}

	/**
	 * Real HTTP/HTML check of the site's homepage only. Triggered by admins and
	 * never dispatched as a background scan or to arbitrary visitor-provided URLs.
	 */
	public function check_frontend($url) {
		$report = array('checked_at' => current_time('mysql'), 'url' => home_url('/'), 'status' => '-', 'checks' => array());
		if (untrailingslashit((string) $url) !== untrailingslashit(home_url('/'))) {
			$report['checks'][] = 'Nur die konfigurierte Startseite kann geprüft werden.';
			return $report;
		}
		$response = wp_safe_remote_get(home_url('/'), array(
			'timeout' => 6,
			'redirection' => 0,
			'limit_response_size' => 524288,
			'user-agent' => 'Feuer-Cookie-Website-Audit/' . (defined('FEUER_COOKIE_VERSION') ? FEUER_COOKIE_VERSION : '1'),
			'headers' => array('Cache-Control' => 'no-cache'),
		));
		if (is_wp_error($response)) {
			$report['checks'][] = 'HTTP-Abfrage fehlgeschlagen: ' . $response->get_error_message();
			return $report;
		}
		$code = (int) wp_remote_retrieve_response_code($response);
		$report['status'] = $code;
		$report['checks'][] = $code >= 200 && $code < 300 ? 'HTTP-Antwort erfolgreich (' . $code . ')' : 'HTTP-Antwort prüfen: ' . $code . ' (möglicherweise Weiterleitung/Fehler)';
		$body = (string) wp_remote_retrieve_body($response);
		if ('' === $body) { $report['checks'][] = 'Keine HTML-Antwort erhalten.'; return $report; }
		$title = '';
		if (preg_match('~<title\b[^>]*>(.*?)</title>~is', $body, $m)) { $title = trim(html_entity_decode(wp_strip_all_tags($m[1]), ENT_QUOTES, 'UTF-8')); }
		$report['checks'][] = '' !== $title ? 'HTML-Title vorhanden (' . (function_exists('mb_strlen') ? mb_strlen($title) : strlen($title)) . ' Zeichen)' : 'HTML-Title fehlt';
		$h1_count = preg_match_all('~<h1\b~i', $body, $dummy);
		$report['checks'][] = 'H1-Überschriften im HTML: ' . (int) $h1_count . ((int) $h1_count !== 1 ? ' (manuell prüfen)' : '');
		$head = preg_match('~<head\b[^>]*>(.*?)</head>~is', $body, $hm) ? $hm[1] : '';
		$meta_tags = array();
		preg_match_all('~<meta\b[^>]*>~i', $head, $found);
		foreach ($found[0] as $tag) {
			if (preg_match('~\bname\s*=\s*["\x27]description["\x27]~i', $tag)) { $meta_tags[] = $tag; }
		}
		$report['checks'][] = count($meta_tags) > 0 ? 'Meta-Description im HTML gefunden' : 'Meta-Description im HTML nicht gefunden';
		$canonical_found = false;
		preg_match_all('~<link\b[^>]*>~i', $head, $links);
		foreach ($links[0] as $link) {
			if (preg_match('~\brel\s*=\s*["\x27]canonical["\x27]~i', $link)) { $canonical_found = true; break; }
		}
		$report['checks'][] = $canonical_found ? 'Canonical-Link gefunden' : 'Kein Canonical-Link im HTML gefunden';
		$robots_header = (string) wp_remote_retrieve_header($response, 'x-robots-tag');
		$robots_meta = '';
		foreach ($found[0] as $tag) {
			if (preg_match('~\bname\s*=\s*["\x27]robots["\x27]~i', $tag)) { $robots_meta .= ' ' . $tag; }
		}
		$report['checks'][] = preg_match('/noindex/i', $robots_header . $robots_meta) ? 'Achtung: noindex im HTTP-Header oder Robots-Meta erkannt' : 'Kein noindex im geprüften HTML/HTTP-Header erkannt';
		if (preg_match_all('~<img\b[^>]*>~i', $body, $imgs)) {
			$missing = $this->count_images_without_alt($body);
			$report['checks'][] = 'Bilder im HTML: ' . count($imgs[0]) . ', ohne Alt-Attribut: ' . $missing . ' (dekorative Bilder können absichtlich leere Alt-Texte haben)';
		}
		$report['checks'][] = 'Core Web Vitals, echte Browser-Performance und Google-Indexierung: nicht gemessen.';
		return $report;
	}

	/**
	 * Get published public posts and pages.
	 *
	 * @return array<int,WP_Post>
	 */
	private function get_public_posts() {
		$post_types = get_post_types(array('public' => true), 'names');
		unset($post_types['attachment']);

		// Process batches to avoid silently restricting the audit to 150 posts.
		// A documented upper bound prevents memory exhaustion on huge installs.
		$all_posts = array();
		$this->scan_truncated = false;
		$page = 1;
		$batch_size = 150;
		$limit = 3000;
		do {
			$batch = get_posts(array(
				'post_type'              => array_values($post_types),
				'post_status'            => 'publish',
				'posts_per_page'         => $batch_size,
				'paged'                  => $page,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'suppress_filters'       => false,
				'ignore_sticky_posts'    => true,
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			));
			if (! $batch) { break; }
			foreach ($batch as $post) { $all_posts[] = $post; }
			$page++;
		} while (count($batch) === $batch_size && count($all_posts) < $limit);
		if (count($all_posts) >= $limit) {
			$next = get_posts(array('post_type' => array_values($post_types), 'post_status' => 'publish', 'posts_per_page' => 1, 'paged' => $page, 'fields' => 'ids', 'no_found_rows' => true));
			$this->scan_truncated = ! empty($next);
		}
		return $all_posts;
	}

	/**
	 * Build a 30-day traffic map by request path.
	 *
	 * @param string $events_table Events table name.
	 * @param int    $days Lookback days.
	 * @return array<string,int>
	 */
	private function get_page_view_map($events_table, $days) {
		global $wpdb;

		$map = array();
		$table = (string) $events_table;

		if ('' === $table || ! $this->table_exists($table)) {
			return $map;
		}

		$table_sql = '`' . str_replace('`', '``', $table) . '`';
		$since = wp_date('Y-m-d H:i:s', time() - (max(1, (int) $days) * DAY_IN_SECONDS));
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT request_path, COUNT(*) AS hits
				FROM {$table_sql}
				WHERE request_type = 'page_view' AND is_robot = 0 AND created_at >= %s
				GROUP BY request_path",
				$since
			),
			ARRAY_A
		);

		foreach ((array) $rows as $row) {
			$path = $this->normalize_path((string) ($row['request_path'] ?? ''));
			$map[ $path ] = (int) ($row['hits'] ?? 0);
		}

		return $map;
	}

	/**
	 * Check if a table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private function table_exists($table) {
		global $wpdb;

		return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
	}

	/**
	 * Audit one post.
	 *
	 * @param WP_Post           $post Post object.
	 * @param array<string,int> $traffic Traffic map.
	 * @return array<string,mixed>
	 */
	private function audit_post($post, $traffic) {
		$url          = get_permalink($post);
		$path         = $this->normalize_path((string) wp_parse_url($url, PHP_URL_PATH));
		$title        = $this->get_seo_title($post);
		$description  = $this->get_meta_description($post);
		$canonical    = $this->get_canonical_url($post, $url);
		$content      = (string) $post->post_content;
		$plain_text   = trim(wp_strip_all_tags(strip_shortcodes($content)));
		$word_count = preg_match_all('/[\p{L}\p{N}][\p{L}\p{N}\p{M}’\x27-]*/u', $plain_text, $word_matches) ?: 0;
		$issues       = array();
		$actions      = array();
		$score        = 100;
		$views_30d    = (int) ($traffic[ $path ] ?? 0);
		$image_count  = $this->count_images($content);
		$internal_links = $this->count_internal_links($content);

		$this->score_title($title, $issues, $actions, $score);
		$this->score_description($description, $issues, $actions, $score);
		$this->score_canonical($canonical, $url, $issues, $actions, $score);
		$this->score_indexing($post, $issues, $actions, $score);
		$this->score_content($word_count, $issues, $actions, $score);
		$this->score_links_and_media($internal_links, $image_count, $issues, $actions, $score);
		$missing_alt = $this->count_images_without_alt($content);
		if ($missing_alt > 0) {
			$issues[] = $missing_alt . ' Bild(er) mit fehlendem Alt-Attribut im Beitragstext';
			$actions[] = 'Bild-Alternativtexte in der WordPress-Bearbeitung prüfen (dekorative Bilder ausnehmen)';
			$score -= min(12, 3 * $missing_alt);
		}
		if ((int) get_option('blog_public', 1) === 0) {
			$issues[] = 'WordPress-Sichtbarkeit für Suchmaschinen deaktiviert';
			$actions[] = 'Einstellungen → Lesen → Sichtbarkeit für Suchmaschinen prüfen';
			$score -= 35;
		}

		$score = max(0, min(100, $score));

		return array(
			'post_id'        => (int) $post->ID,
			'post_type'      => (string) $post->post_type,
			'title'          => get_the_title($post),
			'url'            => $url,
			'path'           => $path,
			'seo_title'      => $title,
			'description'    => $description,
			'canonical'      => $canonical,
			'word_count'     => $word_count,
			'image_count'    => $image_count,
			'images_without_alt' => $missing_alt,
			'internal_links' => $internal_links,
			'views_30d'      => $views_30d,
			'html_meta_verified' => false, // Post-data audit; HTML only via separate frontend check.

			'score'          => $score,
			'severity'       => $this->severity_for($score, $views_30d),
			'issues'         => array_values(array_unique($issues)),
			'actions'        => array_values(array_unique($actions)),
			'edit_url'       => get_edit_post_link($post->ID, 'raw'),
		);
	}

	/**
	 * Get SEO title from common SEO plugins or fallback to WP title.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function get_seo_title($post) {
		$candidates = array(
			get_post_meta($post->ID, '_yoast_wpseo_title', true),
			get_post_meta($post->ID, 'rank_math_title', true),
			get_post_meta($post->ID, '_aioseo_title', true),
			get_post_meta($post->ID, '_fcseo_title', true),
			get_the_title($post),
		);

		foreach ($candidates as $candidate) {
			$candidate = trim(wp_strip_all_tags((string) $candidate));

			if ('' !== $candidate) {
				return $this->replace_title_tokens($candidate, $post);
			}
		}

		return '';
	}

	/**
	 * Get meta description from common SEO plugins or fallback to excerpt.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function get_meta_description($post) {
		$candidates = array(
			get_post_meta($post->ID, '_yoast_wpseo_metadesc', true),
			get_post_meta($post->ID, 'rank_math_description', true),
			get_post_meta($post->ID, '_aioseo_description', true),
			get_post_meta($post->ID, '_fcseo_description', true),
			// 2.0.6: Beschreibung, die ein Schwester-Plugin selbst ausgibt (Einsatzberichte).
			(string) apply_filters('feuer_cookie_seo_audit_description', '', $post),
			// Excerpt is content, not proof that the theme prints a meta description.
		);

		foreach ($candidates as $candidate) {
			$candidate = trim(wp_strip_all_tags((string) $candidate));

			if ('' !== $candidate) {
				return $this->replace_title_tokens($candidate, $post);
			}
		}

		return '';
	}

	/**
	 * Replace common SEO plugin title tokens.
	 *
	 * @param string  $value Raw value.
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	private function replace_title_tokens($value, $post) {
		$replacements = array(
			'%%title%%'    => get_the_title($post),
			'%title%'      => get_the_title($post),
			'%%sitename%%' => get_bloginfo('name'),
			'%sitename%'   => get_bloginfo('name'),
			'%sep%'        => '-',
			'%%sep%%'      => '-',
		);

		return trim(strtr($value, $replacements));
	}

	/**
	 * Get canonical URL from common SEO plugins or permalink fallback.
	 *
	 * @param WP_Post $post Post object.
	 * @param string  $fallback Fallback URL.
	 * @return string
	 */
	private function get_canonical_url($post, $fallback) {
		$candidates = array(
			get_post_meta($post->ID, '_yoast_wpseo_canonical', true),
			get_post_meta($post->ID, 'rank_math_canonical_url', true),
			get_post_meta($post->ID, '_aioseo_canonical_url', true),
			// 2.0.6: Canonical, das ein Schwester-Plugin selbst ausgibt (Einsatzberichte).
			(string) apply_filters('feuer_cookie_seo_audit_canonical', '', $post),
			// A permalink is not proof of an emitted canonical link.
		);

		foreach ($candidates as $candidate) {
			$candidate = esc_url_raw((string) $candidate);

			if ('' !== $candidate) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * Score title signals.
	 *
	 * @param string           $title SEO title.
	 * @param array<int,string> $issues Issues.
	 * @param array<int,string> $actions Actions.
	 * @param int              $score Score.
	 * @return void
	 */
	private function score_title($title, &$issues, &$actions, &$score) {
		$length = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);

		if ('' === $title) {
			$issues[] = 'SEO-Titel fehlt.';
			$actions[] = 'Einen eindeutigen Titel mit Hauptthema und Orts-/Leistungsbezug setzen.';
			$score -= 22;
			return;
		}

		if ($length < 30 || $length > 65) {
			$issues[] = 'SEO-Titel außerhalb des empfohlenen Bereichs.';
			$actions[] = 'Titel auf etwa 30 bis 65 Zeichen bringen.';
			$score -= 10;
		}
	}

	/**
	 * Score meta description.
	 *
	 * @param string           $description Meta description.
	 * @param array<int,string> $issues Issues.
	 * @param array<int,string> $actions Actions.
	 * @param int              $score Score.
	 * @return void
	 */
	private function score_description($description, &$issues, &$actions, &$score) {
		$length = function_exists('mb_strlen') ? mb_strlen($description, 'UTF-8') : strlen($description);

		if ('' === $description) {
			$issues[] = 'Meta-Beschreibung fehlt.';
			$actions[] = 'Eine konkrete Meta-Beschreibung mit Nutzenversprechen ergänzen.';
			$score -= 18;
			return;
		}

		if ($length < 80 || $length > 160) {
			$issues[] = 'Meta-Beschreibung hat keine optimale Länge.';
			$actions[] = 'Beschreibung auf etwa 80 bis 160 Zeichen verdichten.';
			$score -= 8;
		}
	}

	/**
	 * Score canonical URL.
	 *
	 * @param string           $canonical Canonical URL.
	 * @param string           $url Current URL.
	 * @param array<int,string> $issues Issues.
	 * @param array<int,string> $actions Actions.
	 * @param int              $score Score.
	 * @return void
	 */
	private function score_canonical($canonical, $url, &$issues, &$actions, &$score) {
		if ('' === $canonical) {
			$issues[] = 'Canonical im HTML nicht bestätigt (kein explizites SEO-Feld).';
			$actions[] = 'Im ausgelieferten HTML prüfen, ob WordPress oder das SEO-Plugin ein Canonical-Link ausgibt.';
			return;
		}

		if ($this->normalize_path((string) wp_parse_url($canonical, PHP_URL_PATH)) !== $this->normalize_path((string) wp_parse_url($url, PHP_URL_PATH))) {
			$issues[] = 'Canonical zeigt auf eine andere URL.';
			$actions[] = 'Prüfen, ob die Seite wirklich konsolidiert werden soll.';
			$score -= 12;
		}
	}

	/**
	 * Score indexability.
	 *
	 * @param WP_Post          $post Post object.
	 * @param array<int,string> $issues Issues.
	 * @param array<int,string> $actions Actions.
	 * @param int              $score Score.
	 * @return void
	 */
	private function score_indexing($post, &$issues, &$actions, &$score) {
		$robots = array(
			get_post_meta($post->ID, '_fcseo_noindex', true),
			get_post_meta($post->ID, '_yoast_wpseo_meta-robots-noindex', true),
			get_post_meta($post->ID, 'rank_math_robots', true),
			get_post_meta($post->ID, '_aioseo_robots_noindex', true),
		);
		$robots_text = strtolower(wp_json_encode($robots));

		if (false !== strpos($robots_text, 'noindex') || false !== strpos($robots_text, '"1"')) {
			$issues[] = 'Noindex-Signal gefunden.';
			$actions[] = 'Indexierung prüfen, wenn diese Seite organischen Traffic bringen soll.';
			$score -= 24;
		}
	}

	/**
	 * Score content depth.
	 *
	 * @param int              $word_count Word count.
	 * @param array<int,string> $issues Issues.
	 * @param array<int,string> $actions Actions.
	 * @param int              $score Score.
	 * @return void
	 */
	private function score_content($word_count, &$issues, &$actions, &$score) {
		if ($word_count < 120) {
			$issues[] = 'Sehr wenig indexierbarer Text.';
			$actions[] = 'Suchintention mit klaren Abschnitten, Fakten und internen Links abdecken.';
			$score -= 14;
		}
	}

	/**
	 * Score links and media.
	 *
	 * @param int              $internal_links Internal link count.
	 * @param int              $image_count Image count.
	 * @param array<int,string> $issues Issues.
	 * @param array<int,string> $actions Actions.
	 * @param int              $score Score.
	 * @return void
	 */
	private function score_links_and_media($internal_links, $image_count, &$issues, &$actions, &$score) {
		if ($internal_links < 1) {
			$issues[] = 'Keine internen Links im Inhalt erkannt.';
			$actions[] = 'Mindestens einen passenden internen Link zu verwandten Inhalten setzen.';
			$score -= 8;
		}

	}

	/**
	 * Count images without an alt attribute in stored post HTML.
	 * Note: an empty alt on decorative imagery may be intentional.
	 */
	private function count_images_without_alt($content) {
		if (! preg_match_all('/<img\b[^>]*>/i', (string) $content, $images)) { return 0; }
		$missing = 0;
		foreach ($images[0] as $html) {
			if (! preg_match('/\balt\s*=\s*(["\x27]).*?\1/is', $html)) { $missing++; }
		}
		return $missing;
	}

	/** Count image tags in stored post HTML. */
	private function count_images($content) {
		return preg_match_all('/<img\b/i', $content);
	}

	/**
	 * Count internal links in post content.
	 *
	 * @param string $content Post content.
	 * @return int
	 */
	private function count_internal_links($content) {
		$home_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
		$count = 0;

		if (! preg_match_all('/<a\b[^>]*href=["\']([^"\']+)["\']/i', $content, $matches)) {
			return 0;
		}

		foreach ($matches[1] as $href) {
			$href = trim((string) $href);

			if (0 === strpos($href, '/') && 0 !== strpos($href, '//')) {
				$count++;
				continue;
			}

			$host = strtolower((string) wp_parse_url($href, PHP_URL_HOST));

			if ($host && $host === $home_host) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Normalize URL path.
	 *
	 * @param string $path URL path.
	 * @return string
	 */
	private function normalize_path($path) {
		$path = '/' . trim((string) $path, '/');

		return '/' === $path ? '/' : trailingslashit($path);
	}

	/**
	 * Determine severity by score and traffic.
	 *
	 * @param int $score Score.
	 * @param int $views Views.
	 * @return string
	 */
	private function severity_for($score, $views) {
		if ($score < 60) {
			return 'critical';
		}

		if ($score < 82) {
			return 'warning';
		}

		if ($views > 20) {
			return 'opportunity';
		}

		return 'ok';
	}

	/**
	 * Build top-level recommendations.
	 *
	 * @param array<int,array<string,mixed>> $rows Audit rows.
	 * @return array<int,string>
	 */
	private function build_recommendations($rows) {
		$recommendations = array();
		$missing_desc = 0;
		$short_content = 0;
		$hot_issues = 0;

		foreach ($rows as $row) {
			$issues = (array) ($row['issues'] ?? array());

			if (in_array('Meta-Beschreibung fehlt.', $issues, true)) {
				$missing_desc++;
			}

			if (in_array('Sehr wenig indexierbarer Text.', $issues, true)) {
				$short_content++;
			}

			if ((int) ($row['views_30d'] ?? 0) > 20 && (int) ($row['score'] ?? 100) < 82) {
				$hot_issues++;
			}
		}

		if ($hot_issues > 0) {
			$recommendations[] = 'Zuerst Seiten mit Traffic und Score unter 82 optimieren, weil dort Wirkung schneller sichtbar wird.';
		}

		if ($missing_desc > 0) {
			$recommendations[] = 'Fehlende Meta-Beschreibungen nachtragen und mit klarer Handlungsabsicht formulieren.';
		}

		if ($short_content > 0) {
			$recommendations[] = 'Dünne Seiten prüfen: ausbauen, zusammenlegen oder bewusst aus der Suche nehmen.';
		}

		if (empty($recommendations)) {
			$recommendations[] = 'Die wichtigsten Basis-Signale sind gepflegt. Nächster Schritt: Keyword-Cluster je Seite und interne Links gezielt ausbauen.';
		}

		return $recommendations;
	}
}
