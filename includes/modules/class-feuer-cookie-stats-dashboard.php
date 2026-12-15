<?php
/**
 * Feuer-Cookie 2.0 – Statistikseite (neues Design).
 *
 * Feuer-Cookie · Entwickler: Walter Färber · https://wdmin.com
 *
 * Zeitraum frei wählbar (Voreinstellungen oder eigene Daten), Gruppierung
 * nach Tagen, Wochen oder Monaten, Vergleich mit Vorzeitraum oder Vorjahr.
 *
 * @package FeuerCookie
 */

if (! defined('ABSPATH')) {
	exit;
}

/**
 * Statistik-Dashboard.
 */
final class Feuer_Cookie_Stats_Dashboard {

	/**
	 * Einzelinstanz.
	 *
	 * @var Feuer_Cookie_Stats_Dashboard|null
	 */
	private static $instance = null;

	/**
	 * Diagrammkennzahlen.
	 *
	 * @var array<string,string>
	 */
	const METRICS = array(
		'views'       => 'Seitenaufrufe',
		'sessions'    => 'Sitzungen',
		'anon'        => 'Anonyme Aufrufe',
		'banner'      => 'Banner angezeigt',
		'consent_yes' => 'Zustimmungen',
	);

	/**
	 * Instanz.
	 *
	 * @return Feuer_Cookie_Stats_Dashboard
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
		add_action('admin_post_feuer_cookie_export_range', array($this, 'handle_export'));
	}

	/**
	 * Plugin.
	 *
	 * @return Feuer_Cookie_Plugin
	 */
	private function plugin() {
		return Feuer_Cookie_Plugin::instance();
	}

	/**
	 * Daten für Zeitraum und Vergleich.
	 *
	 * @param array<string,mixed> $period Zeitraum.
	 * @return array{0:array<string,mixed>,1:array<string,mixed>|null}
	 */
	public function load($period) {
		$rollup  = Feuer_Cookie_Rollup::instance();
		$current = $rollup->range((string) $period['from'], (string) $period['to']);
		$compare = null;
		if ('' !== (string) $period['cmp_from']) {
			$compare = $rollup->range((string) $period['cmp_from'], (string) $period['cmp_to']);
		}
		return array($current, $compare);
	}

	/**
	 * Kennzahlen aus Summen ableiten.
	 *
	 * @param array<string,mixed>|null $data Daten.
	 * @return array<string,float|int>
	 */
	public static function kpis($data) {
		$t         = (array) ($data['totals'] ?? array());
		$sessions  = (int) ($t['sessions'] ?? 0);
		$decisions = (int) ($t['accept_all'] ?? 0) + (int) ($t['custom'] ?? 0) + (int) ($t['service_allow'] ?? 0) + (int) ($t['necessary'] ?? 0);
		$yes       = (int) ($t['accept_all'] ?? 0) + (int) ($t['custom'] ?? 0) + (int) ($t['service_allow'] ?? 0);
		$reports   = (int) ($t['active_reports'] ?? 0);
		return array(
			'views'       => (int) ($t['views'] ?? 0),
			'sessions'    => $sessions,
			'bounce'      => $sessions > 0 ? round(100 * (int) ($t['bounce'] ?? 0) / $sessions, 1) : -1,
			'consent'     => $decisions > 0 ? round(100 * $yes / $decisions, 1) : -1,
			'active'      => $reports > 0 ? (int) round((int) ($t['active'] ?? 0) / $reports) : -1,
			'anon'        => (int) ($t['anon'] ?? 0),
			'banner'      => (int) ($t['banner'] ?? 0),
			'decisions'   => $decisions,
			'pages_per'   => $sessions > 0 ? round((int) ($t['views'] ?? 0) / $sessions, 1) : -1,
		);
	}

	/**
	 * Veränderung als Text und Richtung.
	 *
	 * @param float|int $current  Aktuell.
	 * @param float|int $previous Vorher.
	 * @param bool      $invert   Kleiner ist besser.
	 * @param bool      $points   Prozentpunkte statt Prozent.
	 * @return array{text:string,class:string}
	 */
	public static function delta($current, $previous, $invert = false, $points = false) {
		if ($current < 0 || $previous < 0) {
			return array('text' => '–', 'class' => 'flat', 'dir' => 'flat');
		}
		if ($points) {
			$diff = round($current - $previous, 1);
			$text = ($diff > 0 ? '+' : '') . number_format_i18n($diff, 1) . ' Pp.';
		} else {
			if (0 == $previous) {
				return $current > 0 ? array('text' => 'neu', 'class' => $invert ? 'down' : 'up', 'dir' => 'up') : array('text' => '±0 %', 'class' => 'flat', 'dir' => 'flat');
			}
			$diff = round(100 * ($current - $previous) / $previous, 1);
			$text = ($diff > 0 ? '+' : '') . number_format_i18n($diff, 1) . ' %';
		}
		if (abs($diff) < 0.05) {
			return array('text' => '±0', 'class' => 'flat', 'dir' => 'flat');
		}
		$good = $invert ? $diff < 0 : $diff > 0;
		// Pfeil folgt dem Vorzeichen, die Farbe der Bewertung (gut/schlecht).
		return array('text' => $text, 'class' => $good ? 'up' : 'down', 'dir' => $diff > 0 ? 'up' : 'down');
	}

	/**
	 * Sekunden kurz formatieren.
	 *
	 * @param int $seconds Sekunden.
	 * @return string
	 */
	public static function seconds($seconds) {
		$seconds = max(0, (int) $seconds);
		if ($seconds < 60) {
			return $seconds . ' s';
		}
		return floor($seconds / 60) . ' min ' . str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT) . ' s';
	}

	/**
	 * Lesbare Bezeichnung einer Dimension.
	 *
	 * @param string $dim   Dimension.
	 * @param string $label Wert.
	 * @return string
	 */
	public function label($dim, $label) {
		switch ($dim) {
			case 'channel':
				return Feuer_Cookie_Attribution::channel_label($label);
			case 'country':
				$name = $this->plugin()->country_name_from_code($label);
				return $name ? $name : $label;
			case 'device':
				$map = array('desktop' => 'Desktop', 'mobile' => 'Smartphone', 'tablet' => 'Tablet');
				return $map[ strtolower($label) ] ?? ucfirst($label);
			default:
				return $label;
		}
	}

	/**
	 * Seite ausgeben.
	 *
	 * @return void
	 */
	public function render_page() {
		if (! current_user_can('manage_options')) {
			return;
		}
		$plugin = $this->plugin();
		$period = Feuer_Cookie_Period::from_request();
		list($data, $cmp) = $this->load($period);
		$kpi    = self::kpis($data);
		$prev   = $cmp ? self::kpis($cmp) : null;
		$base   = admin_url('admin.php');

		$plugin->render_admin_header('Statistik', 'Einwilligungsbasierte Reichweitenmessung mit frei wählbarem Zeitraum, Vergleich und Langzeit-Tagessummen.');
		?>
		<div class="fc2">
		<?php $this->render_toolbar($period); ?>

		<section class="fc2-kpis" aria-label="Kennzahlen">
			<?php
			$this->kpi_tile('Seitenaufrufe', number_format_i18n($kpi['views']), $prev ? self::delta($kpi['views'], $prev['views']) : null, $prev ? number_format_i18n($prev['views']) : '', 'Nur nach Statistik-Einwilligung');
			$this->kpi_tile('Sitzungen', number_format_i18n($kpi['sessions']), $prev ? self::delta($kpi['sessions'], $prev['sessions']) : null, $prev ? number_format_i18n($prev['sessions']) : '', $kpi['pages_per'] >= 0 ? number_format_i18n($kpi['pages_per'], 1) . ' Seiten je Sitzung' : '30-Minuten-Sitzungen');
			$this->kpi_tile('Absprungrate', $kpi['bounce'] >= 0 ? number_format_i18n($kpi['bounce'], 1) . ' %' : '–', $prev ? self::delta($kpi['bounce'], $prev['bounce'], true, true) : null, $prev && $prev['bounce'] >= 0 ? number_format_i18n($prev['bounce'], 1) . ' %' : '', 'Sitzungen mit nur einer Seite');
			$this->kpi_tile('Zustimmungsquote', $kpi['consent'] >= 0 ? number_format_i18n($kpi['consent'], 1) . ' %' : '–', $prev ? self::delta($kpi['consent'], $prev['consent'], false, true) : null, $prev && $prev['consent'] >= 0 ? number_format_i18n($prev['consent'], 1) . ' %' : '', number_format_i18n($kpi['decisions']) . ' Entscheidungen');
			$this->kpi_tile('Ø aktive Zeit je Seite', $kpi['active'] >= 0 ? self::seconds($kpi['active']) : '–', $prev ? self::delta($kpi['active'], $prev['active']) : null, $prev && $prev['active'] >= 0 ? self::seconds($prev['active']) : '', 'Sichtbare, aktive Zeit');
			?>
		</section>

		<?php $this->render_chart_panel($period, $data, $cmp); ?>

		<div class="fc2-grid fc2-grid--2">
			<?php $this->render_funnel($data, $cmp); ?>
			<?php $this->render_gsc_panel(); ?>
		</div>

		<div class="fc2-grid fc2-grid--3">
			<?php
			$this->render_pages_table($data);
			$this->rank_panel('Herkunftskanäle', 'channel', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('Quellen', 'source', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('UTM-Kampagnen', 'campaign', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('Einstiegsseiten', 'landing', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('Verweisende Websites', 'referrer', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('Geräte', 'device', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('Browser', 'browser', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('Betriebssysteme', 'os', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('Länder', 'country', $data, $cmp, 'sessions', 'Sitzungen');
			$this->rank_panel('Suchroboter', 'robot', $data, $cmp, 'views', 'Abrufe');
			?>
		</div>
		</div>
		<?php
		$days = max(1, min(365, (int) $period['days']));
		$plugin->render_link_clicks_report($days);
		$this->render_utm_builder();
		$this->render_privacy_notes();
		$plugin->render_admin_footer();
	}

	/**
	 * Werkzeugleiste mit Zeitraum, Gruppierung und Vergleich.
	 *
	 * @param array<string,mixed> $period Zeitraum.
	 * @return void
	 */
	private function render_toolbar($period) {
		$base       = admin_url('admin.php');
		$export_url = wp_nonce_url(add_query_arg(array_merge(array('action' => 'feuer_cookie_export_range'), Feuer_Cookie_Period::query_args($period)), admin_url('admin-post.php')), 'feuer_cookie_export_range');
		?>
		<div class="fc2-toolbar">
			<nav class="fc2-segment" aria-label="Zeitraum">
				<?php foreach (Feuer_Cookie_Period::presets() as $key => $label) : ?>
					<a class="<?php echo (string) $period['range'] === (string) $key ? 'is-active' : ''; ?>" <?php echo (string) $period['range'] === (string) $key ? 'aria-current="true"' : ''; ?> href="<?php echo esc_url(add_query_arg(array_merge(array('page' => 'feuer-cookie-analytics'), Feuer_Cookie_Period::query_args($period, array('range' => (string) $key))), $base)); ?>"><?php echo esc_html($label); ?></a>
				<?php endforeach; ?>
			</nav>
			<form class="fc2-filter" method="get" action="<?php echo esc_url($base); ?>">
				<input type="hidden" name="page" value="feuer-cookie-analytics">
				<input type="hidden" name="range" value="custom">
				<label><span>Von</span><input type="date" name="from" value="<?php echo esc_attr((string) $period['from']); ?>" max="<?php echo esc_attr(Feuer_Cookie_Rollup::today()); ?>" required></label>
				<label><span>Bis</span><input type="date" name="to" value="<?php echo esc_attr((string) $period['to']); ?>" max="<?php echo esc_attr(Feuer_Cookie_Rollup::today()); ?>" required></label>
				<label><span>Gruppierung</span><select name="group">
					<?php foreach (Feuer_Cookie_Period::groups() as $key => $label) : ?>
						<option value="<?php echo esc_attr($key); ?>" <?php selected((string) $period['group'], $key); ?>><?php echo esc_html($label); ?></option>
					<?php endforeach; ?>
				</select></label>
				<label><span>Vergleich</span><select name="compare">
					<?php foreach (Feuer_Cookie_Period::compares() as $key => $label) : ?>
						<option value="<?php echo esc_attr($key); ?>" <?php selected((string) $period['compare'], $key); ?>><?php echo esc_html($label); ?></option>
					<?php endforeach; ?>
				</select></label>
				<button type="submit" class="button button-primary">Anwenden</button>
			</form>
			<div class="fc2-toolbar__meta">
				<strong><?php echo esc_html(wp_date('d.m.Y', strtotime((string) $period['from'])) . ' – ' . wp_date('d.m.Y', strtotime((string) $period['to']))); ?></strong>
				<?php if ('' !== (string) $period['cmp_from']) : ?>
					<span>verglichen mit <?php echo esc_html(wp_date('d.m.Y', strtotime((string) $period['cmp_from'])) . ' – ' . wp_date('d.m.Y', strtotime((string) $period['cmp_to']))); ?></span>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url($export_url); ?>">CSV herunterladen</a>
				<a class="button" href="<?php echo esc_url(admin_url('admin.php?page=feuer-cookie-world&days=' . (in_array((int) $period['days'], array(7, 30, 90), true) ? (int) $period['days'] : 30))); ?>"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span> Weltkarte</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Eine Kennzahlkachel.
	 *
	 * @param string                           $label Titel.
	 * @param string                           $value Wert.
	 * @param array{text:string,class:string}|null $delta Veränderung.
	 * @param string                           $prev  Vergleichswert.
	 * @param string                           $hint  Hinweis.
	 * @return void
	 */
	private function kpi_tile($label, $value, $delta, $prev, $hint) {
		?>
		<div class="fc2-kpi">
			<p class="fc2-kpi__label"><?php echo esc_html($label); ?></p>
			<p class="fc2-kpi__value"><?php echo esc_html($value); ?></p>
			<p class="fc2-kpi__foot">
				<?php if ($delta) : ?>
					<span class="fc2-delta fc2-delta--<?php echo esc_attr($delta['class']); ?>"><?php $dir = $delta['dir'] ?? $delta['class']; echo 'up' === $dir ? '▲' : ('down' === $dir ? '▼' : '•'); ?> <?php echo esc_html($delta['text']); ?></span>
					<?php if ('' !== $prev) : ?><span class="fc2-kpi__prev">vorher <?php echo esc_html($prev); ?></span><?php endif; ?>
				<?php else : ?>
					<span class="fc2-kpi__prev"><?php echo esc_html($hint); ?></span>
				<?php endif; ?>
			</p>
			<?php if ($delta) : ?><p class="fc2-kpi__hint"><?php echo esc_html($hint); ?></p><?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Diagramm mit umschaltbarer Kennzahl.
	 *
	 * @param array<string,mixed>      $period Zeitraum.
	 * @param array<string,mixed>      $data   Daten.
	 * @param array<string,mixed>|null $cmp    Vergleich.
	 * @return void
	 */
	private function render_chart_panel($period, $data, $cmp) {
		$buckets     = Feuer_Cookie_Rollup::bucket((array) $data['days'], (string) $period['granularity']);
		$cmp_buckets = $cmp ? Feuer_Cookie_Rollup::bucket((array) $cmp['days'], (string) $period['granularity']) : array();
		$gran_label  = array('day' => 'pro Tag', 'week' => 'pro Woche', 'month' => 'pro Monat');
		?>
		<section class="fc2-panel fc2-chart" data-fc2-chart>
			<header class="fc2-chart__head">
				<div>
					<p class="fc2-eyebrow">Verlauf <?php echo esc_html($gran_label[ (string) $period['granularity'] ] ?? ''); ?></p>
					<div class="fc2-tabs" role="tablist" aria-label="Kennzahl im Diagramm">
						<?php $i = 0; foreach (self::METRICS as $key => $label) : ?>
							<button type="button" role="tab" id="fc2-tab-<?php echo esc_attr($key); ?>" aria-controls="fc2-pane-<?php echo esc_attr($key); ?>" aria-selected="<?php echo 0 === $i ? 'true' : 'false'; ?>" tabindex="<?php echo 0 === $i ? '0' : '-1'; ?>" data-fc2-tab="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></button>
						<?php $i++; endforeach; ?>
					</div>
				</div>
				<div class="fc2-legend">
					<span class="fc2-legend__item"><i class="fc2-legend__line"></i><?php echo esc_html(wp_date('d.m.', strtotime((string) $period['from'])) . '–' . wp_date('d.m.Y', strtotime((string) $period['to']))); ?></span>
					<?php if ($cmp) : ?><span class="fc2-legend__item"><i class="fc2-legend__line fc2-legend__line--cmp"></i><?php echo esc_html(Feuer_Cookie_Period::compares()[ (string) $period['compare'] ]); ?></span><?php endif; ?>
				</div>
			</header>
			<?php $i = 0; foreach (self::METRICS as $key => $label) : ?>
				<div role="tabpanel" id="fc2-pane-<?php echo esc_attr($key); ?>" aria-labelledby="fc2-tab-<?php echo esc_attr($key); ?>" data-fc2-pane="<?php echo esc_attr($key); ?>" <?php echo 0 === $i ? '' : 'hidden'; ?>>
					<?php $this->render_svg($buckets, $cmp_buckets, $key, $label); ?>
				</div>
			<?php $i++; endforeach; ?>
		</section>
		<?php
	}

	/**
	 * SVG-Flächendiagramm mit gestrichelter Vergleichslinie.
	 *
	 * @param array<int,array<string,mixed>> $buckets     Werte.
	 * @param array<int,array<string,mixed>> $cmp_buckets Vergleich.
	 * @param string                         $metric      Kennzahl.
	 * @param string                         $label       Name.
	 * @return void
	 */
	private function render_svg($buckets, $cmp_buckets, $metric, $label) {
		$values = array();
		foreach ($buckets as $b) {
			$values[] = (int) ($b['values'][ $metric ] ?? 0);
		}
		$cmp_values = array();
		foreach ($cmp_buckets as $b) {
			$cmp_values[] = (int) ($b['values'][ $metric ] ?? 0);
		}
		$sum = array_sum($values);
		if (! $values || (0 === $sum && 0 === array_sum($cmp_values))) {
			echo '<div class="fc2-empty">Für diesen Zeitraum gibt es noch keine Werte für „' . esc_html($label) . '“.</div>';
			return;
		}
		$w = 1000; $h = 280; $pl = 52; $pr = 16; $pt = 16; $pb = 36;
		$pw = $w - $pl - $pr; $ph = $h - $pt - $pb;
		$n  = count($values);
		$max = max(1, max($values), $cmp_values ? max($cmp_values) : 0);
		$step = $max <= 4 ? 1 : pow(10, floor(log10($max / 4)));
		foreach (array(1, 2, 2.5, 5, 10) as $m) {
			if ($max / ($step * $m) <= 4) {
				$step *= $m;
				break;
			}
		}
		$scale = max($step * 4, $step * ceil($max / $step));
		$x = static function ($i) use ($n, $pl, $pw) {
			return 1 === $n ? $pl + $pw / 2 : $pl + $i * $pw / ($n - 1);
		};
		$y = static function ($v) use ($pt, $ph, $scale) {
			return $pt + $ph - ($v / $scale) * $ph;
		};
		$line = '';
		foreach ($values as $i => $v) {
			$line .= (0 === $i ? 'M' : ' L') . round($x($i), 1) . ' ' . round($y($v), 1);
		}
		$area = $line . ' L' . round($x($n - 1), 1) . ' ' . ($pt + $ph) . ' L' . round($x(0), 1) . ' ' . ($pt + $ph) . ' Z';
		$cmp_line = '';
		foreach (array_slice($cmp_values, 0, $n) as $i => $v) {
			$cmp_line .= (0 === $i ? 'M' : ' L') . round($x($i), 1) . ' ' . round($y($v), 1);
		}
		$tick_step = max(1, (int) ceil(($n - 1) / 8));
		$ticks     = range(0, $n - 1, $tick_step);
		if (end($ticks) !== $n - 1 && ($n - 1) - end($ticks) >= $tick_step / 2) {
			$ticks[] = $n - 1;
		}
		?>
		<svg class="fc2-svg" viewBox="0 0 <?php echo (int) $w; ?> <?php echo (int) $h; ?>" role="img" aria-label="<?php echo esc_attr($label . ': ' . number_format_i18n($sum) . ' im Zeitraum'); ?>">
			<?php for ($g = 0; $g <= $scale; $g += $step) : $gy = round($y($g), 1); ?>
				<line class="fc2-svg__grid" x1="<?php echo (int) $pl; ?>" x2="<?php echo (int) ($w - $pr); ?>" y1="<?php echo esc_attr((string) $gy); ?>" y2="<?php echo esc_attr((string) $gy); ?>"></line>
				<text class="fc2-svg__axis" x="<?php echo (int) ($pl - 8); ?>" y="<?php echo esc_attr((string) ($gy + 4)); ?>" text-anchor="end"><?php echo esc_html(number_format_i18n($g)); ?></text>
			<?php endfor; ?>
			<path class="fc2-svg__area" d="<?php echo esc_attr($area); ?>"></path>
			<?php if ($cmp_line) : ?><path class="fc2-svg__cmp" d="<?php echo esc_attr($cmp_line); ?>"></path><?php endif; ?>
			<path class="fc2-svg__line" d="<?php echo esc_attr($line); ?>"></path>
			<?php foreach ($values as $i => $v) : ?>
				<?php
				$tip = (string) $buckets[ $i ]['long'] . ': ' . number_format_i18n($v) . ' ' . $label;
				if (isset($cmp_values[ $i ], $cmp_buckets[ $i ])) {
					$tip .= ' · Vergleich (' . (string) $cmp_buckets[ $i ]['long'] . '): ' . number_format_i18n($cmp_values[ $i ]);
				}
				$slot = $n > 1 ? $pw / ($n - 1) : $pw;
				?>
				<g class="fc2-svg__hit">
					<rect x="<?php echo esc_attr((string) round($x($i) - $slot / 2, 1)); ?>" y="<?php echo (int) $pt; ?>" width="<?php echo esc_attr((string) round(max(4, $slot), 1)); ?>" height="<?php echo (int) $ph; ?>"><title><?php echo esc_html($tip); ?></title></rect>
					<circle cx="<?php echo esc_attr((string) round($x($i), 1)); ?>" cy="<?php echo esc_attr((string) round($y($v), 1)); ?>" r="<?php echo $n > 60 ? 2 : 3.5; ?>"></circle>
				</g>
			<?php endforeach; ?>
			<?php foreach ($ticks as $i) : if (! isset($buckets[ $i ])) { continue; } ?>
				<text class="fc2-svg__axis" x="<?php echo esc_attr((string) round($x($i), 1)); ?>" y="<?php echo (int) ($h - 10); ?>" text-anchor="<?php echo $n > 1 && 0 === $i ? 'start' : ($n > 1 && $n - 1 === $i ? 'end' : 'middle'); ?>"><?php echo esc_html((string) $buckets[ $i ]['label']); ?></text>
			<?php endforeach; ?>
		</svg>
		<p class="fc2-chart__sum"><?php echo esc_html('Summe: ' . number_format_i18n($sum) . ($cmp_values ? ' · Vergleich: ' . number_format_i18n(array_sum($cmp_values)) : '')); ?></p>
		<?php
	}

	/**
	 * Consent-Trichter.
	 *
	 * @param array<string,mixed>      $data Daten.
	 * @param array<string,mixed>|null $cmp  Vergleich.
	 * @return void
	 */
	private function render_funnel($data, $cmp) {
		$t        = (array) $data['totals'];
		$shown    = (int) $t['banner'];
		$custom   = (int) $t['custom'] + (int) $t['service_allow'];
		$decided  = (int) $t['accept_all'] + $custom + (int) $t['necessary'];
		$steps    = array(
			array('Banner angezeigt', $shown, 'base'),
			array('Alle akzeptiert', (int) $t['accept_all'], 'yes'),
			array('Eigene Auswahl', $custom, 'mid'),
			array('Nur notwendige', (int) $t['necessary'], 'no'),
			array('Ohne Entscheidung', max(0, $shown - $decided), 'none'),
		);
		$max = max(1, $shown, $decided);
		$kpi = self::kpis($data);
		?>
		<section class="fc2-panel">
			<h2>Einwilligungen</h2>
			<p class="fc2-sub">Bannereinblendungen werden anonym als Tagessumme gezählt. Zustimmungsquote: <strong><?php echo esc_html($kpi['consent'] >= 0 ? number_format_i18n($kpi['consent'], 1) . ' %' : '–'); ?></strong> der Entscheidungen.</p>
			<ul class="fc2-funnel">
				<?php foreach ($steps as $step) : ?>
					<li class="fc2-funnel__row fc2-funnel__row--<?php echo esc_attr($step[2]); ?>">
						<span class="fc2-funnel__label"><?php echo esc_html($step[0]); ?></span>
						<span class="fc2-funnel__track"><span style="width: <?php echo esc_attr((string) max(1, round(100 * $step[1] / $max))); ?>%"></span></span>
						<strong><?php echo esc_html(number_format_i18n($step[1])); ?></strong>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * Google-Suche aus dem letzten Search-Console-Abgleich.
	 *
	 * @return void
	 */
	private function render_gsc_panel() {
		$report = get_option('feuer_cookie_gsc_report', array());
		$rows   = is_array($report) ? (array) ($report['data']['query'] ?? array()) : array();
		usort($rows, static function ($a, $b) {
			return (float) ($b['clicks'] ?? 0) <=> (float) ($a['clicks'] ?? 0) ?: (float) ($b['impressions'] ?? 0) <=> (float) ($a['impressions'] ?? 0);
		});
		$seo_url = admin_url('admin.php?page=feuer-cookie-seo-audit');
		?>
		<section class="fc2-panel">
			<h2>Google-Suche</h2>
			<?php if (! $rows) : ?>
				<p class="fc2-sub">Noch keine Daten aus der Google Search Console. Verbinden Sie die Search Console unter <a href="<?php echo esc_url($seo_url); ?>">SEO-Audit</a>; danach erscheinen hier Suchbegriffe, Klicks, Impressionen, Klickrate und Position.</p>
			<?php else : ?>
				<?php
				$clicks = array_sum(array_map(static function ($r) { return (float) ($r['clicks'] ?? 0); }, $rows));
				$impr   = array_sum(array_map(static function ($r) { return (float) ($r['impressions'] ?? 0); }, $rows));
				?>
				<p class="fc2-sub">Zeitraum <?php echo esc_html((string) ($report['from'] ?? '') . ' – ' . (string) ($report['to'] ?? '')); ?> · Abgleich <?php echo esc_html((string) ($report['synced_at'] ?? '')); ?> · <?php echo esc_html(number_format_i18n($clicks)); ?> Klicks aus <?php echo esc_html(number_format_i18n($impr)); ?> Impressionen</p>
				<div class="fc2-table-wrap"><table class="fc2-table">
					<thead><tr><th>Suchbegriff</th><th class="num">Klicks</th><th class="num">Impr.</th><th class="num">CTR</th><th class="num">Pos.</th></tr></thead>
					<tbody>
						<?php foreach (array_slice($rows, 0, 10) as $row) : ?>
							<tr><td><?php echo esc_html((string) ($row['key'] ?? '')); ?></td><td class="num"><?php echo esc_html(number_format_i18n((float) ($row['clicks'] ?? 0))); ?></td><td class="num"><?php echo esc_html(number_format_i18n((float) ($row['impressions'] ?? 0))); ?></td><td class="num"><?php echo esc_html(number_format_i18n(100 * (float) ($row['ctr'] ?? 0), 1)); ?> %</td><td class="num"><?php echo esc_html(number_format_i18n((float) ($row['position'] ?? 0), 1)); ?></td></tr>
						<?php endforeach; ?>
					</tbody>
				</table></div>
				<p><a href="<?php echo esc_url($seo_url); ?>">Alle Suchdaten ansehen</a></p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Tabelle beliebter Seiten mit Aktivität.
	 *
	 * @param array<string,mixed> $data Daten.
	 * @return void
	 */
	private function render_pages_table($data) {
		$pages  = (array) ($data['dims']['page'] ?? array());
		$engage = (array) ($data['dims']['engage'] ?? array());
		$scroll = (array) ($data['dims']['scroll'] ?? array());
		?>
		<section class="fc2-panel fc2-span-2">
			<h2>Beliebte Seiten</h2>
			<?php if (! $pages) : ?>
				<div class="fc2-empty">Noch keine Seitenaufrufe mit Statistik-Einwilligung in diesem Zeitraum.</div>
			<?php else : ?>
				<div class="fc2-table-wrap"><table class="fc2-table">
					<thead><tr><th>Seite</th><th class="num">Aufrufe</th><th class="num">Sitzungen</th><th class="num">Ø aktive Zeit</th><th class="num">Ø Scrolltiefe</th></tr></thead>
					<tbody>
						<?php foreach (array_slice($pages, 0, 12, true) as $path => $row) : ?>
							<?php
							$e = $engage[ $path ] ?? null;
							$s = $scroll[ $path ] ?? null;
							?>
							<tr>
								<td><a href="<?php echo esc_url(home_url((string) $path)); ?>" target="_blank" rel="noopener"><?php echo esc_html((string) $path); ?></a></td>
								<td class="num"><?php echo esc_html(number_format_i18n((int) $row['views'])); ?></td>
								<td class="num"><?php echo esc_html(number_format_i18n((int) $row['sessions'])); ?></td>
								<td class="num"><?php echo esc_html($e && $e['sessions'] > 0 ? self::seconds((int) round($e['views'] / $e['sessions'])) : '–'); ?></td>
								<td class="num"><?php echo esc_html($s && $s['sessions'] > 0 ? round($s['views'] / $s['sessions']) . ' %' : '–'); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table></div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Rangliste mit Balken und Veränderung.
	 *
	 * @param string                   $title Titel.
	 * @param string                   $dim   Dimension.
	 * @param array<string,mixed>      $data  Daten.
	 * @param array<string,mixed>|null $cmp   Vergleich.
	 * @param string                   $field views|sessions.
	 * @param string                   $unit  Einheit.
	 * @return void
	 */
	private function rank_panel($title, $dim, $data, $cmp, $field, $unit) {
		$rows = array_slice((array) ($data['dims'][ $dim ] ?? array()), 0, 8, true);
		$prev = (array) ($cmp['dims'][ $dim ] ?? array());
		$max  = 1;
		foreach ($rows as $row) {
			$max = max($max, (int) $row[ $field ]);
		}
		?>
		<section class="fc2-panel">
			<h2><?php echo esc_html($title); ?></h2>
			<?php if (! $rows) : ?>
				<div class="fc2-empty">Keine Werte im Zeitraum.</div>
			<?php else : ?>
				<ol class="fc2-rank">
					<?php foreach ($rows as $label => $row) : ?>
						<?php
						$value = (int) $row[ $field ];
						$delta = $cmp ? self::delta($value, (int) ($prev[ $label ][ $field ] ?? 0)) : null;
						?>
						<li>
							<div class="fc2-rank__row">
								<span class="fc2-rank__label" title="<?php echo esc_attr((string) $label); ?>"><?php echo esc_html($this->label($dim, (string) $label)); ?></span>
								<span class="fc2-rank__value"><?php echo esc_html(number_format_i18n($value)); ?><?php if ($delta) : ?> <small class="fc2-delta fc2-delta--<?php echo esc_attr($delta['class']); ?>"><?php echo esc_html($delta['text']); ?></small><?php endif; ?></span>
							</div>
							<span class="fc2-rank__bar" aria-hidden="true"><span style="width: <?php echo esc_attr((string) max(2, round(100 * $value / $max))); ?>%"></span></span>
						</li>
					<?php endforeach; ?>
				</ol>
				<p class="fc2-unit"><?php echo esc_html($unit); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * UTM-Linkgenerator (aus 1.27 übernommen).
	 *
	 * @return void
	 */
	private function render_utm_builder() {
		?>
		<div class="feuer-cookie-panel feuer-cookie-utm-builder" data-feuer-utm-builder>
			<h2>UTM-Kampagnenlink erstellen</h2>
			<p>Verwenden Sie solche Links in Instagram-Bio, Stories, Beiträgen oder Flyern. Die Auswertung erfolgt ausschließlich nach Statistik-Einwilligung. Es werden keine personenbezogenen Parameter erzeugt.</p>
			<div class="feuer-cookie-utm-builder__fields">
				<label><strong>Zielseite</strong>
					<select data-feuer-utm-page>
						<option value="<?php echo esc_url(home_url('/mitglied-werden/')); ?>">Mitglied werden</option>
						<option value="<?php echo esc_url(home_url('/jugendfeuerwehr/')); ?>">Jugendfeuerwehr</option>
						<option value="<?php echo esc_url(home_url('/minifeuerwehr/')); ?>">Minifeuerwehr</option>
						<option value="<?php echo esc_url(home_url('/foerderverein/')); ?>">Förderverein</option>
						<option value="<?php echo esc_url(home_url('/')); ?>">Startseite</option>
					</select>
				</label>
				<label><strong>Quelle (utm_source)</strong><input type="text" data-feuer-utm-source value="instagram" maxlength="64" autocapitalize="off" spellcheck="false"></label>
				<label><strong>Medium (utm_medium)</strong><input type="text" data-feuer-utm-medium value="social" maxlength="48" autocapitalize="off" spellcheck="false"></label>
				<label><strong>Kampagne (utm_campaign)</strong><input type="text" data-feuer-utm-campaign value="mitglied_werden_2026" maxlength="96" autocapitalize="off" spellcheck="false"></label>
			</div>
			<p><button class="button button-primary" type="button" data-feuer-utm-generate>Link erstellen</button></p>
			<label><strong>Fertiger Link</strong><input type="text" class="large-text" readonly data-feuer-utm-result aria-label="UTM-Kampagnenlink"></label>
			<p><button class="button" type="button" data-feuer-utm-copy>Link kopieren</button> <span data-feuer-utm-status role="status" aria-live="polite"></span></p>
		</div>
		<?php
	}

	/**
	 * Datenschutzhinweise.
	 *
	 * @return void
	 */
	private function render_privacy_notes() {
		$settings = $this->plugin()->get_settings();
		$mode     = (string) ($settings['visitor_ip_mode'] ?? 'masked');
		$months   = max(13, (int) Feuer_Cookie_Options::value('rollup_months', 25));
		if ('full' === $mode) {
			$ip = 'IP-Adresse: vollständig, nur nach Statistik-Einwilligung, Entfernung aus den Ereignissen nach sieben Tagen.';
		} elseif ('masked' === $mode) {
			$ip = 'IP-Adresse: gekürzt (/24 IPv4, /48 IPv6), nur nach Statistik-Einwilligung, Entfernung aus den Ereignissen nach sieben Tagen.';
		} else {
			$ip = 'IP-Adresse: wird weder in Statistik-Ereignissen noch im Consent-Protokoll gespeichert.';
		}
		?>
		<div class="feuer-cookie-panel feuer-cookie-analytics-privacy">
			<h2>Datensparsame Erfassung</h2>
			<ul class="feuer-cookie-notes">
				<li>Individuelle Sitzungen und Engagement nur nach Statistik-Freigabe; anonyme Gesamt-Aufrufzähler laufen getrennt ohne Cookie oder Sitzungskennung.</li>
				<li>Eingeloggte Nutzer und erkannte Bots werden nicht als Besucher gezählt.</li>
				<li><?php echo esc_html($ip); ?> Keine vollständigen URLs, Query-Parameter oder rohen Browser-Kennungen.</li>
				<li>Rohdaten werden nach <?php echo esc_html((string) max(30, min(365, (int) ($settings['analytics_retention_days'] ?? 90)))); ?> Tagen gelöscht. Vorher werden sie zu Tagessummen ohne Sitzungskennung und ohne IP verdichtet; diese Summen bleiben <?php echo esc_html((string) $months); ?> Monate erhalten.</li>
				<li>Sitzungen über mehrere Tage werden als Summe der Tageswerte gezählt; eine Sitzung über Mitternacht zählt dabei doppelt.</li>
				<li>Fehlender Referer bedeutet nicht zwingend einen direkten Aufruf: Browser und Apps können die Herkunft unterdrücken.</li>
			</ul>
		</div>
		<?php
	}

	/**
	 * CSV-Export des gewählten Zeitraums.
	 *
	 * @return void
	 */
	public function handle_export() {
		if (! current_user_can('manage_options')) {
			wp_die(esc_html__('Keine Berechtigung.', 'feuer-cookie'));
		}
		check_admin_referer('feuer_cookie_export_range');
		$period = Feuer_Cookie_Period::from_request();
		list($data) = $this->load($period);
		$buckets = Feuer_Cookie_Rollup::bucket((array) $data['days'], (string) $period['granularity']);
		nocache_headers();
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="feuer-cookie-statistik-' . $period['from'] . '-' . $period['to'] . '.csv"');
		$out = fopen('php://output', 'w');
		fwrite($out, "\xEF\xBB\xBF");
		fputcsv($out, array('Zeitraum', 'Seitenaufrufe', 'Sitzungen', 'Anonyme Aufrufe', 'Banner angezeigt', 'Zustimmungen', 'Nur notwendige'), ';');
		foreach ($buckets as $b) {
			$v = $b['values'];
			fputcsv($out, array($b['long'], (int) ($v['views'] ?? 0), (int) ($v['sessions'] ?? 0), (int) ($v['anon'] ?? 0), (int) ($v['banner'] ?? 0), (int) ($v['consent_yes'] ?? 0), (int) ($v['consent_no'] ?? 0)), ';');
		}
		$names = array('page' => 'Seite', 'channel' => 'Kanal', 'source' => 'Quelle', 'campaign' => 'Kampagne', 'landing' => 'Einstiegsseite', 'referrer' => 'Verweisende Website', 'device' => 'Gerät', 'browser' => 'Browser', 'os' => 'Betriebssystem', 'country' => 'Land');
		foreach ($names as $dim => $name) {
			fputcsv($out, array(), ';');
			fputcsv($out, array($name, 'Aufrufe', 'Sitzungen'), ';');
			foreach ((array) ($data['dims'][ $dim ] ?? array()) as $label => $row) {
				fputcsv($out, array($this->label($dim, (string) $label), (int) $row['views'], (int) $row['sessions']), ';');
			}
		}
		fclose($out);
		exit;
	}
}
