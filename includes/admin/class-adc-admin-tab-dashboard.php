<?php
/**
 * Dashboard tab of the Adcelerum Commerce Hub admin shell + the shared analytics view layer.
 *
 * The statistics half of the operational analytics UI (KPI figures, charts,
 * ranked tables, reconciliation, warnings, CSV export links and report filters)
 * lives here, in `ADC_Admin_Tab_Dashboard`. The operational settings (collection
 * gates, paid statuses, retention, privacy threshold, legal draft) stay in
 * `ADC_Admin_Tab_Analytics`, which consumes the same presentation layer through
 * the `ADC_Admin_Analytics_Stats` trait declared below — no duplicated adapters.
 *
 * The trait is declared in this file (and required by the Analytics tab) because
 * the plugin autoloader resolves `ADC_*` symbols only to class/interface files.
 * It keeps every adapter private so both tabs drive them through their own
 * instance, which also keeps the report links pointing at the tab that renders
 * them (`tab_url()` uses `$this->slug()`).
 *
 * Presentation only: it reads through the `ADC_Analytics_Reports` façade, never
 * writes settings from the dashboard, contains no SQL, no order identifiers and
 * no collection code.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The long help copy lives in a trait; the plugin autoloader resolves only classes
// and interfaces, so the file is required explicitly (same reason as this file).
require_once __DIR__ . '/trait-adc-admin-help-content.php';

/**
 * Shared operational-analytics presentation layer (statistics + assets).
 */
trait ADC_Admin_Analytics_Stats {

	/**
	 * Catalog of long help texts shared with the other admin tabs. Every analytics
	 * section pulls its modal body from these methods.
	 */
	use ADC_Admin_Help_Content;

	/** Template that carries both halves of the analytics UI. */
	private const TEMPLATE = 'admin/analytics-dashboard.php';

	/**
	 * Section break inside that template: statistics before it, settings after it.
	 */
	private const SECTION_BREAK = '<hr class="adc-an-rule" />';

	/** Wrapper element that scopes the analytics stylesheet and the filter script. */
	private const WRAPPER_PATTERN = '/<div\b[^>]*data-adc-analytics[^>]*>/';

	/** Closing tag of that wrapper (appended to the statistics half). */
	private const WRAPPER_CLOSE = '</div>';

	/** Tab slug that owns the operational settings. */
	private const SETTINGS_TAB_SLUG = 'analytics';

	/** Tab slug that owns the statistics. */
	private const REPORTS_TAB_SLUG = 'dashboard';

	/** Style handle (assets/css/admin-analytics.css). */
	private const STYLE_HANDLE = 'adc-admin-analytics';

	/** Script handle (assets/js/admin-analytics.js). */
	private const SCRIPT_HANDLE = 'adc-admin-analytics';

	/** admin-post action of the CSV export (ADC_Analytics_Csv). */
	private const CSV_ACTION = 'adc_analytics_export';

	/** Nonce action + query arg used by the CSV export. */
	private const CSV_NONCE = 'adc_analytics_export_nonce';

	/** Panel export slots mapped to the CSV allowlist (ADC_Analytics_Csv::REPORTS). */
	private const CSV_REPORTS = array(
		'traffic'  => 'traffic_series',
		'channels' => 'channel_distribution',
		'pages'    => 'top_pages',
		'products' => 'top_products',
		'orders'   => 'commerce_series',
		'revenue'  => 'kpis',
	);

	/** Channel taxonomy of ADC_Analytics_Traffic::channel_from_referer(). */
	private const CHANNELS = array( 'direct', 'search', 'social', 'referral', 'internal', 'unknown' );

	/** Page taxonomy of ADC_Analytics_Traffic::page_dimension(). */
	private const PAGE_TYPES = array( 'home', 'blog', 'post', 'page', 'product', 'product_cat', 'product_tag', 'category', 'tag', 'shop', 'archive', 'other' );

	/** Range presets offered as plain links. */
	private const RANGES = array( '7' => 7, '30' => 30, '90' => 90 );

	/** Statuses selectable as "paid" (mirrors ADC_Analytics_Settings allowlist). */
	private const PAID_STATUSES = array( 'processing', 'completed' );

	/** Chart canvas geometry (CSS pixels; scaled responsively by the stylesheet). */
	private const CHART_W = 760;
	private const CHART_H = 220;
	private const CHART_PAD_L = 46;
	private const CHART_PAD_R = 46;
	private const CHART_PAD_T = 12;
	private const CHART_PAD_B = 26;

	/**
	 * Whether boot() already registered its hooks.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Boot the tab module: enqueue admin-only assets on the plugin page.
	 *
	 * Idempotent, same convention as ADC_Admin_Tab_Banner / ADC_Admin_Tab_Logs.
	 * When the bootstrap seam (ADC_Operational_Analytics) is not wired yet,
	 * render_assets_guard() still delivers the stylesheet.
	 */
	public static function boot(): void {
		if (self::$booted) {
			return;
		}
		self::$booted = true;

		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue_assets' ) );
	}

	/**
	 * Enqueue the dashboard stylesheet and the admin-only enhancer script.
	 *
	 * Both are local plugin assets, admin-only, capability-gated, with no
	 * dependency, no CDN and no data passed to the page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( 'toplevel_page_' . ADC_Admin_Shell::PAGE_SLUG !== $hook_suffix || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Only the dashboard tab renders the report this stylesheet/script enhances.
		if ( 'dashboard' !== ADC_Admin_Shell::current_tab_slug() ) {
			return;
		}

		$base = self::asset_url( '' );
		if ( '' === $base ) {
			return;
		}

		self::register_assets( $base );

		wp_enqueue_style( self::STYLE_HANDLE );
		wp_enqueue_script( self::SCRIPT_HANDLE );

		// UI copy is supplied by PHP so admin-analytics.js stays translation-free.
		wp_localize_script(
			self::SCRIPT_HANDLE,
			'adcAnalyticsI18n',
			array(
				'dirtyHint' => __('Filtre modificate: activați „Aplică filtrele” pentru a reîncărca raportul.', 'adc-marketing'),
			)
		);
	}

	/**
	 * Register (without enqueuing) the two tab assets.
	 *
	 * @param string $base Asset base URL, trailing slash included.
	 */
	private static function register_assets( string $base ): void {
		$version = defined( 'ADC_MARKETING_VERSION' ) ? (string) ADC_MARKETING_VERSION : null;

		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style( self::STYLE_HANDLE, $base . 'css/admin-analytics.css', array( 'adc-admin-shell' ), $version );
		}

		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'registered' ) ) {
			wp_register_script(
				self::SCRIPT_HANDLE,
				$base . 'js/admin-analytics.js',
				array(),
				$version,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
		}
	}

	/**
	 * Plugin asset URL helper (same fallback chain as ADC_Admin_Shell).
	 *
	 * @param string $relative Path relative to assets/.
	 * @return string
	 */
	private static function asset_url( string $relative ): string {
		if ( defined( 'ADC_MARKETING_PLUGIN_URL' ) ) {
			return rtrim( ADC_MARKETING_PLUGIN_URL, '/' ) . '/assets/' . ltrim( $relative, '/' );
		}

		return plugin_dir_url( dirname( __DIR__, 2 ) . '/adc-marketing.php' ) . 'assets/' . ltrim( $relative, '/' );
	}
	/**
	 * Make sure the tab CSS/JS reach the page even when the bootstrap seam has
	 * not run yet. WordPress prints styles enqueued after wp_head in the footer,
	 * so the plain enqueue is enough; the handle keeps output idempotent (no
	 * duplicate stylesheet).
	 */
	private function guard_assets(): void {
		$base = self::asset_url( '' );
		if ( '' === $base ) {
			return;
		}

		self::register_assets( $base );

		if ( ! wp_style_is( self::STYLE_HANDLE, 'enqueued' ) && ! wp_style_is( self::STYLE_HANDLE, 'done' ) ) {
			wp_enqueue_style( self::STYLE_HANDLE ); // Late enqueue: WP prints footer styles, no raw <link> needed.
		}

		if ( ! wp_script_is( self::SCRIPT_HANDLE, 'enqueued' ) && ! wp_script_is( self::SCRIPT_HANDLE, 'done' ) ) {
			// Footer scripts are printed after the page callback, so late enqueue works.
			wp_enqueue_script( self::SCRIPT_HANDLE );
		}
	}

	/* --------------------------------------------------------------------- *
	 * Template split (statistics half / settings half)
	 * --------------------------------------------------------------------- */

	/**
	 * Render the shared analytics template once and split it into its two halves.
	 *
	 * `templates/admin/analytics-dashboard.php` is one document that prints the
	 * report panels first and the settings form after an `<hr class="adc-an-rule" />`
	 * break. Rather than duplicating that markup, each tab keeps its own half of
	 * the rendered output: the Dashboard prints the statistics half, the Analytics
	 * tab prints the settings half. Both halves get the `.adc-an` wrapper back so
	 * the stylesheet scopes and the filter script keep working, and the in-page
	 * settings anchors are retargeted to the tab that now holds them.
	 *
	 * @param array<string,mixed> $view View data handed to the template.
	 * @return array{stats:string,settings:string}
	 */
	private function render_sections( array $view ): array {
		$html = ADC_Template::render( self::TEMPLATE, array( 'view' => $view ), false );

		$position = strpos( $html, self::SECTION_BREAK );
		if ( false === $position ) {
			// Theme override without the known break: render the template whole.
			return array(
				'stats'    => $html,
				'settings' => $html,
			);
		}

		$stats    = rtrim( substr( $html, 0, $position ) );
		$settings = ltrim( substr( $html, $position + strlen( self::SECTION_BREAK ) ) );

		$wrapper = preg_match( self::WRAPPER_PATTERN, $html, $matches ) ? (string) $matches[0] : '';
		if ( '' !== $wrapper ) {
			// Close only what the statistics half left open: the template already
			// closes `.adc-an` before the break, and an extra </div> here would end
			// #wpbody-content early and push #wpfooter outside #wpwrap.
			$unclosed = (int) preg_match_all( '/<div\b/i', $stats ) - (int) preg_match_all( '/<\/div>/i', $stats );
			if ( $unclosed > 0 ) {
				$stats .= "\n" . str_repeat( self::WRAPPER_CLOSE, $unclosed );
			}
			$settings = $wrapper . "\n" . $settings;
			$unclosed = (int) preg_match_all( '/<div\b/i', $settings ) - (int) preg_match_all( '/<\/div>/i', $settings );
			if ( $unclosed > 0 ) {
				$settings .= "\n" . str_repeat( self::WRAPPER_CLOSE, $unclosed );
			}
		}

		return array(
			'stats'    => $this->retarget_settings_links( $stats ),
			'settings' => $settings,
		);
	}

	/**
	 * Point the "deschide setările" links of the statistics half at the settings tab.
	 *
	 * @param string $html Statistics half of the rendered template.
	 * @return string
	 */
	private function retarget_settings_links( string $html ): string {
		$base = $this->settings_url();

		foreach ( array( '#adc-an-settings', '#adc-an-settings-commerce', '#adc-an-settings-traffic' ) as $fragment ) {
			$html = str_replace( '"' . $fragment . '"', '"' . esc_url( $base . $fragment ) . '"', $html );
		}

		return $html;
	}

	/**
	 * Admin URL of the settings tab (Analytics).
	 *
	 * @return string
	 */
	private function settings_url(): string {
		return admin_url( 'admin.php?page=' . ADC_Admin_Shell::PAGE_SLUG . '&tab=' . self::SETTINGS_TAB_SLUG );
	}

	/**
	 * Admin URL of the statistics tab (Dashboard).
	 *
	 * @return string
	 */
	private function reports_url(): string {
		return admin_url( 'admin.php?page=' . ADC_Admin_Shell::PAGE_SLUG . '&tab=' . self::REPORTS_TAB_SLUG );
	}
	/* --------------------------------------------------------------------- *
	 * Help copy for the info-icon modals
	 * --------------------------------------------------------------------- */

	/**
	 * Long help texts for the statistics panels, keyed by template slot.
	 *
	 * The template renders each entry through ADC_Admin_Help::icon(); keeping the
	 * strings in PHP is what makes them translatable — nothing is hard-coded in JS.
	 *
	 * @return array<string,string>
	 */
	private function stats_help_bodies(): array {
		return array(
			'gates'          => $this->help_analytics_gates(),
			'filters'        => $this->help_analytics_filters(),
			'figures'        => $this->help_analytics_figures(),
			'reconciliation' => $this->help_analytics_reconciliation(),
			'warnings'       => $this->help_analytics_warnings(),
		);
	}

	/**
	 * Render a help icon only when the help component exists; the panel must stay
	 * readable without it.
	 *
	 * @param string $id    Unique content id on the page.
	 * @param string $title Modal title (plain, translated).
	 * @param string $body  Long help HTML from ADC_Admin_Help_Content.
	 * @return string
	 */
	protected function help_icon( string $id, string $title, string $body ): string {
		if ( '' === $body || ! class_exists( 'ADC_Admin_Help' ) ) {
			return '';
		}

		return ADC_Admin_Help::icon( $id, $title, $body );
	}

	/**
	 * Assemble the statistics half: filters, gates, KPI figures, charts, tables,
	 * warnings, comparison and the CSV export links. The settings values are built
	 * by ADC_Admin_Tab_Analytics::build_settings_view() instead.
	 *
	 * @return array<string,mixed>
	 */
	private function build_stats_view(): array {
		$filters    = $this->filters();
		$reports    = $this->reports_ready();
		$range      = $reports ? $this->range_for( $filters ) : $this->local_range( $filters );
		$currency   = $this->currency_for( $filters, $reports );
		$threshold  = ADC_Analytics_Settings::min_cell_count();
		$commerce   = ADC_Analytics_Settings::commerce_enabled();
		$traffic    = ADC_Analytics_Settings::traffic_enabled();
		$gates      = $this->gate_rows( $commerce, $traffic );

		$currencies = $this->currencies( $reports );
		$report_filters = array_filter(
			array(
				'channel'    => (string) $filters['channel'],
				'page_type'  => (string) $filters['page_type'],
				'product_id' => (int) $filters['product'],
			),
			static fn ( $value ): bool => '' !== $value && 0 !== $value
		);
		$kpis_raw   = $reports ? self::normalize_kpis( (array) $this->report_call( 'kpis', array( $range, $currency, $report_filters ), array() ) ) : array();
		$series   = $reports ? $this->commerce_chart( $range, $currency ) : array();
		$traffic_chart = $reports ? $this->traffic_chart( $range, $filters ) : array();
		$channels = $reports ? $this->channel_rows( $range, $filters ) : array();
		$pages    = $reports ? $this->page_rows( $range, $filters, $threshold ) : array();
		$products = $reports ? $this->product_rows( $range, $currency, $filters, $threshold ) : array();
		$statuses = $reports ? $this->status_rows() : array();
		$recon    = $reports ? $this->reconciliation_rows( $range, $currency ) : array( 'rows' => array(), 'available' => false, 'reason' => '' );
		$warnings = $this->warning_rows( $range, $reports, (array) $recon['rows'], $series, $traffic_chart );

		return array(
			'range_label'   => sprintf(
				/* translators: 1: start date, 2: end date. */
				__( 'Interval: %1$s → %2$s', 'adc-marketing' ),
				$range['from'],
				$range['to']
			),
			'filters'       => $filters,
			'range'         => $range,
			'currency'      => $currency,
			'currencies'    => $currencies,
			'commerce'      => $commerce,
			'traffic'       => $traffic,
			'nav'           => $this->nav_rows( $filters, $currencies ),
			'threshold'     => $threshold,
			'gates'         => $gates,
			'reports_ready' => $reports,
			'csv_reports'   => $this->csv_reports(),
			'export_links'  => $this->export_links( $filters, $range, $currency ),
			'kpis'          => $kpis_raw,
			'series'        => $series,
			'traffic_chart' => $traffic_chart,
			'channels'      => $channels,
			'pages'         => $pages,
			'products'      => $products,
			'statuses'      => $statuses,
			'reconciliation' => $recon,
			'warnings'      => $warnings,
			'channel_statuses' => $this->channel_statuses(),
			'compare'       => $this->compare_summary( $range, $kpis_raw, $reports, $currency ),
			'figures'       => $this->kpi_figures( $kpis_raw, $currency, $traffic ),
			'unavailable'   => $this->unavailable_rows(),
			'help'          => $this->stats_help_bodies(),
			'filter_help'   => array(
				'range'     => __( 'Interval', 'adc-marketing' ),
				'from'      => __( 'Data început', 'adc-marketing' ),
				'to'        => __( 'Data sfârșit', 'adc-marketing' ),
				'currency'  => __( 'Monedă', 'adc-marketing' ),
				'channel'   => __( 'Canal', 'adc-marketing' ),
				'page_type' => __( 'Tip pagină', 'adc-marketing' ),
				'product'   => __( 'Produs', 'adc-marketing' ),
			),
		);
	}
	/**
	 * Build channel health rows from local settings only; no network checks are made.
	 *
	 * @return array<int,array{label:string,state:string,text:string,url:string}>
	 */
	private function channel_statuses(): array {
		$rows = array(
			array( 'label' => __( 'GTM web', 'adc-marketing' ), 'group' => 'gtm', 'slug' => $this->available_tab_slug( 'gtm', 'events' ), 'enabled' => array( 'enabled', 'gtm_enabled', 'web_enabled' ), 'required' => array( 'container_id', 'gtm_id', 'id' ) ),
			array( 'label' => __( 'Server GTM', 'adc-marketing' ), 'group' => 'sgtm', 'slug' => $this->available_tab_slug( 'sgtm', 'gtm' ), 'enabled' => array( 'enabled' ), 'required' => array( 'server_url', 'url' ) ),
			array( 'label' => __( 'Meta', 'adc-marketing' ), 'group' => 'meta', 'slug' => 'meta', 'enabled' => array( 'enabled' ), 'required' => array( 'pixel_id', 'access_token' ) ),
			array( 'label' => __( 'GA4', 'adc-marketing' ), 'group' => 'ga4', 'slug' => 'ga4', 'enabled' => array( 'enabled' ), 'required' => array( 'measurement_id' ) ),
			array( 'label' => __( 'TikTok', 'adc-marketing' ), 'group' => 'tiktok', 'slug' => 'tiktok', 'enabled' => array( 'enabled' ), 'required' => array( 'pixel_id', 'access_token' ) ),
			array( 'label' => __( 'Potrivire avansată', 'adc-marketing' ), 'group' => 'matching', 'slug' => 'matching', 'enabled' => array( 'enabled' ), 'required' => array() ),
		);
		$out = array();
		foreach ( $rows as $row ) {
			$settings = ADC_Settings::all( $row['group'] );
			$enabled = false;
			foreach ( $row['enabled'] as $key ) {
				if ( ! empty( $settings[ $key ] ) && in_array( $settings[ $key ], array( true, 1, '1', 'yes', 'on' ), true ) ) { $enabled = true; break; }
			}
			$missing = array_filter( $row['required'], static fn ( string $key ): bool => empty( $settings[ $key ] ) );
			$state = ! $enabled ? 'off' : ( $missing ? 'incomplete' : 'on' );
			$text = 'off' === $state ? __( 'Dezactivat', 'adc-marketing' ) : ( 'on' === $state ? __( 'Activ și configurat', 'adc-marketing' ) : __( 'Activ, configurare incompletă', 'adc-marketing' ) );
			$out[] = array( 'label' => $row['label'], 'state' => $state, 'text' => $text, 'url' => admin_url( 'admin.php?page=' . ADC_Admin_Shell::PAGE_SLUG . '&tab=' . $row['slug'] ) );
		}
		return $out;
	}

	/** Select the preferred tab slug only when that tab is registered. */
	private function available_tab_slug( string $preferred, string $fallback ): string {
		if ( class_exists( 'ADC_Admin_Shell' ) && method_exists( 'ADC_Admin_Shell', 'registered_tab_slugs' ) ) {
			$slugs = ADC_Admin_Shell::registered_tab_slugs();
			return in_array( $preferred, $slugs, true ) ? $preferred : $fallback;
		}
		return $fallback;
	}

	/**
	 * Read and sanitize the GET filter state (read-only navigation, no nonce).
	 *
	 * @return array<string,mixed>
	 */
	private function filters(): array {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only report filters.
		$raw = isset( $_GET ) && is_array( $_GET ) ? wp_unslash( $_GET ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$range = isset( $raw['range'] ) ? strtolower( trim( (string) $raw['range'] ) ) : '';
		if ( ! isset( self::RANGES[ $range ] ) && 'custom' !== $range ) {
			$range = '30';
		}

		$from = self::valid_date( isset( $raw['from'] ) ? (string) $raw['from'] : '' );
		$to   = self::valid_date( isset( $raw['to'] ) ? (string) $raw['to'] : '' );

		if ( 'custom' === $range && ( '' === $from || '' === $to ) ) {
			// A custom range without both ends is not usable: fall back to the preset.
			$range = '30';
			$from  = '';
			$to    = '';
		}

		$currency = strtoupper( preg_replace( '/[^A-Za-z]/', '', isset( $raw['currency'] ) ? (string) $raw['currency'] : '' ) );
		$currency = 3 === strlen( $currency ) ? $currency : '';

		$channel = isset( $raw['channel'] ) ? sanitize_key( (string) $raw['channel'] ) : '';
		$channel = in_array( $channel, self::CHANNELS, true ) ? $channel : '';

		$page_type = isset( $raw['page_type'] ) ? sanitize_key( (string) $raw['page_type'] ) : '';
		$page_type = in_array( $page_type, self::PAGE_TYPES, true ) ? $page_type : '';

		$product = isset( $raw['product'] ) ? absint( $raw['product'] ) : 0;

		$top = isset( $raw['top'] ) ? (int) $raw['top'] : 10;
		$top = in_array( $top, array( 5, 10, 20, 50 ), true ) ? $top : 10;

		return array(
			'range'     => $range,
			'from'      => $from,
			'to'        => $to,
			'currency'  => $currency,
			'channel'   => $channel,
			'page_type' => $page_type,
			'product'   => $product,
			'top'       => $top,
		);
	}

	/**
	 * Base admin URL of this tab (used to rebuild filter links).
	 *
	 * @return string
	 */
	private function tab_url(): string {
		return admin_url( 'admin.php?page=' . ADC_Admin_Shell::PAGE_SLUG . '&tab=' . $this->slug() );
	}

	/**
	 * Build a filter link preserving every active filter.
	 *
	 * @param array<string,mixed> $overrides Changed parameters.
	 * @return string
	 */
	private function filter_url( array $overrides ): string {
		$params = array_merge( $this->filters(), $overrides );
		$params = array_filter(
			$params,
			static fn ( $value ): bool => ( is_string( $value ) && '' !== $value ) || ( is_int( $value ) && $value > 0 )
		);

		return add_query_arg( array_map( 'strval', $params ), $this->tab_url() );
	}

	/**
	 * Reset link: the tab without any report filter.
	 *
	 * @return string
	 */
	private function reset_url(): string {
		return $this->tab_url();
	}

	/* --------------------------------------------------------------------- *
	 * Backend compatibility
	 * --------------------------------------------------------------------- */

	/**
	 * Whether the reporting façade is present (chunk F4).
	 */
	private function reports_ready(): bool {
		return class_exists( 'ADC_Analytics_Reports' );
	}

	/**
	 * Call a Reports method defensively; unknown or missing methods yield $fallback.
	 *
	 * @param string $method   Method name from the §11.3 contract.
	 * @param array  $args     Positional arguments.
	 * @param mixed  $fallback Value returned when the method is unavailable.
	 * @return mixed
	 */
	private function report_call( string $method, array $args, mixed $fallback ): mixed {
		if ( ! class_exists( 'ADC_Analytics_Reports' ) || ! method_exists( 'ADC_Analytics_Reports', $method ) ) {
			return $fallback;
		}

		$result = call_user_func_array( array( 'ADC_Analytics_Reports', $method ), $args );

		return null === $result ? $fallback : $result;
	}

	/**
	 * Report range resolved by the backend, with a local fallback so that the
	 * dashboard never invents dates that the CSV export would not accept.
	 *
	 * @param array<string,mixed> $filters Filter state.
	 * @return array{from:string,to:string,prev_from:string,prev_to:string}
	 */
	private function range_for( array $filters ): array {
		$range = $this->report_call(
			'range',
			array( $filters['range'], $filters['from'], $filters['to'] ),
			array()
		);

		if ( is_array( $range ) && isset( $range['from'], $range['to'] ) ) {
			return array(
				'from'      => self::valid_date( (string) $range['from'] ) ?: $this->local_range( $filters )['from'],
				'to'        => self::valid_date( (string) $range['to'] ) ?: $this->local_range( $filters )['to'],
				'prev_from' => self::valid_date( (string) ( $range['prev_from'] ?? '' ) ),
				'prev_to'   => self::valid_date( (string) ( $range['prev_to'] ?? '' ) ),
			);
		}

		return $this->local_range( $filters );
	}

	/**
	 * Local range mirror (Y-m-d, site timezone) used when Reports is absent and
	 * as a sanity fallback for malformed backend values.
	 *
	 * @param array<string,mixed> $filters Filter state.
	 * @return array{from:string,to:string,prev_from:string,prev_to:string}
	 */
	private function local_range( array $filters ): array {
		$today = (string) current_time( 'Y-m-d' );

		if ( 'custom' === $filters['range'] && '' !== $filters['from'] && '' !== $filters['to'] ) {
			$from = $filters['from'];
			$to   = $filters['to'];
			if ( $from > $to ) {
				[ $from, $to ] = array( $to, $from );
			}
		} else {
			$days = self::RANGES[ $filters['range'] ] ?? 30;
			$to   = $today;
			$from = gmdate( 'Y-m-d', strtotime( $today . ' -' . ( $days - 1 ) . ' days' ) );
		}

		$span  = max( 1, (int) ( ( strtotime( $to ) - strtotime( $from ) ) / 86400 ) + 1 );
		$prev_to   = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
		$prev_from = gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . ( $span - 1 ) . ' days' ) );

		return array(
			'from'      => $from,
			'to'        => $to,
			'prev_from' => $prev_from,
			'prev_to'   => $prev_to,
		);
	}

	/**
	 * Active currency: explicit filter, then shop currency, then the first
	 * currency that actually has rows. Never a cross-currency total.
	 *
	 * @param array<string,mixed> $filters Filter state.
	 * @param bool                $reports Whether the reporting façade is available.
	 */
	private function currency_for( array $filters, bool $reports ): string {
		if ( '' !== $filters['currency'] ) {
			return $filters['currency'];
		}

		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$shop = strtoupper( (string) get_woocommerce_currency() );
			if ( 3 === strlen( $shop ) ) {
				return $shop;
			}
		}

		$list = $this->currencies( $reports );

		return (string) ( $list[0] ?? '' );
	}

	/**
	 * Currencies that exist in the aggregated data.
	 *
	 * @param bool $reports Whether the reporting façade is available.
	 * @return string[]
	 */
	private function currencies( bool $reports ): array {
		if ( ! $reports ) {
			return array();
		}

		$raw = $this->report_call( 'available_currencies', array(), array() );

		if ( ! is_array( $raw ) ) {
			return array();
		}

		// Envelope shape: {available, reason, base, currencies[], ...}. The
		// `currencies` list is authoritative; a legacy flat list still works.
		$list = isset( $raw['currencies'] ) && is_array( $raw['currencies'] ) ? $raw['currencies'] : $raw;

		$out = array();
		foreach ( $list as $value ) {
			$code = strtoupper( preg_replace( '/[^A-Za-z]/', '', is_string( $value ) ? $value : (string) $value ) );
			if ( 3 === strlen( $code ) ) {
				$out[ $code ] = $code;
			}
		}

		return array_values( $out );
	}

	/* --------------------------------------------------------------------- *
	 * Normalization of backend payloads
	 * --------------------------------------------------------------------- */

	/**
	 * First non-null value among candidate keys (row shapes may vary).
	 *
	 * @param array<string,mixed> $row  Report row.
	 * @param string[]            $keys Candidate keys, in order.
	 */
	private static function pick( array $row, array $keys ): mixed {
		foreach ( $keys as $key ) {
			if ( isset( $row[ $key ] ) && '' !== $row[ $key ] && null !== $row[ $key ] ) {
				return $row[ $key ];
			}
		}

		return null;
	}

	/**
	 * Numeric read of a candidate key.
	 *
	 * Deprecated adapter shim: business values must never be re-derived in the
	 * UI, and null (suppressed/unavailable) must never collapse to 0. Series and
	 * ranking adapters read the exact backend fields and preserve null.
	 *
	 * @param array<string,mixed> $row       Report row.
	 * @param string[]            $keys      Candidate keys.
	 * @param float               $fallback  Returned when nothing numeric is found.
	 * @return float|null Null when the value is missing/null (caller must not plot zero).
	 */
	private static function num( array $row, array $keys, float $fallback = 0.0 ): ?float {
		$value = self::pick( $row, $keys );

		return is_numeric( $value ) ? (float) $value : null;
	}

	/**
	 * Coerce an unknown backend payload into a list of associative rows.
	 *
	 * Handles list-of-rows, map-of-rows (key => row, e.g. date => totals) and
	 * metric maps (key => scalar).
	 *
	 * @param mixed  $payload Raw Reports value.
	 * @param string $key_name Column to inject from a map key when absent.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows_of( mixed $payload, string $key_name = 'key' ): array {
		if ( ! is_array( $payload ) || $payload === array() ) {
			return array();
		}

		$rows = array();
		foreach ( $payload as $key => $value ) {
			if ( is_array( $value ) ) {
				$row  = array();
				foreach ( $value as $k => $v ) {
					$row[ is_string( $k ) ? $k : 'value' ] = $v;
				}
				if ( ! is_string( $key ) ) {
					$rows[] = $row;
					continue;
				}
				$col = in_array( $key_name, array( 'key', 'date' ), true ) ? $key_name : $key_name;
				if ( ! isset( $row[ $col ] ) ) {
					$row[ $col ] = $key;
				}
				$rows[] = $row;
				continue;
			}

			if ( is_string( $key ) ) {
				$rows[] = array(
					$key_name => $key,
					'value'   => $value,
				);
			}
		}

		return $rows;
	}

	/**
	 * Unwrap a Reports envelope ({available, reason, rows[], ...}) into its rows
	 * plus availability metadata. A plain row list passes through untouched; an
	 * unavailable envelope surfaces the backend reason instead of empty rows
	 * that would read as "no data".
	 *
	 * @param mixed  $payload  Raw Reports payload.
	 * @param string $rows_key Envelope key that carries the rows.
	 * @return array{rows:array<int,array<string,mixed>>,available:bool,reason:string}
	 */
	private static function envelope_rows( mixed $payload, string $rows_key = 'rows' ): array {
		if ( ! is_array( $payload ) || $payload === array() ) {
			return array( 'rows' => array(), 'available' => false, 'reason' => '' );
		}

		if ( array_key_exists( $rows_key, $payload ) ) {
			$rows             = is_array( $payload[ $rows_key ] ) ? array_values( $payload[ $rows_key ] ) : array();
			$available        = ! empty( $payload['available'] );
			return array(
				'rows'     => array_values( array_filter( $rows, 'is_array' ) ),
				'available' => $available,
				'reason'   => (string) ( $payload['reason'] ?? '' ),
			);
		}

		// Plain list of rows (e.g. warnings) passes through.
		$all_rows = true;
		foreach ( $payload as $value ) {
			if ( ! is_array( $value ) ) {
				$all_rows = false;
				break;
			}
		}
		if ( $all_rows && array_is_list( $payload ) ) {
			return array( 'rows' => array_values( $payload ), 'available' => true, 'reason' => '' );
		}

		return array( 'rows' => array(), 'available' => false, 'reason' => '' );
	}

	/**
	 * KPI map from whatever the backend returns (map, list of label/value, or
	 * nested ['kpis' => …] wrapper).
	 *
	 * @param mixed $payload Raw KPI payload.
	 * @return array<string,float>
	 */
	private static function normalize_kpis( mixed $payload ): array {
		if ( is_array( $payload ) && isset( $payload['kpis'] ) && is_array( $payload['kpis'] ) ) {
			$payload = $payload['kpis'];
		}

		$out = array();

		foreach ( self::rows_of( $payload, 'label' ) as $row ) {
			$label = strtolower( trim( (string) self::pick( $row, array( 'label', 'key', 'metric', 'name', 'code' ) ) ) );
			$value = self::pick( $row, array( 'value', 'total', 'count', 'amount', 'display' ) );

			if ( '' === $label || ! is_numeric( $value ) ) {
				continue;
			}

			$out[ $label ] = (float) $value;
		}

		// Flat map: metric => scalar.
		if ( is_array( $payload ) ) {
			foreach ( $payload as $key => $value ) {
				if ( is_string( $key ) && is_numeric( $value ) ) {
					$out[ strtolower( $key ) ] = (float) $value;
				}
			}
		}

		return $out;
	}

	/**
	 * Value of a KPI, tolerant to the aliases the reporting façade may expose.
	 *
	 * @param array<string,float> $kpis   Normalized KPI map.
	 * @param string[]            $aliases Candidate keys.
	 */
	private static function kpi( array $kpis, array $aliases ): ?float {
		foreach ( $aliases as $alias ) {
			if ( isset( $kpis[ $alias ] ) ) {
				return (float) $kpis[ $alias ];
			}
		}

		return null;
	}

	/* --------------------------------------------------------------------- *
	 * Sections
	 * --------------------------------------------------------------------- */

	/**
	 * Gate status rows shown at the top of the dashboard.
	 *
	 * @param bool $commerce Commerce gate state (for the label only).
	 * @param bool $traffic  Traffic gate state.
	 * @return array<int,array<string,string>>
	 */
	private function gate_rows( bool $commerce, bool $traffic ): array {
		unset( $commerce );

		$features = array(
			'commerce'       => __( 'Rapoarte financiare din comenzi', 'adc-marketing' ),
			'traffic'        => __( 'Numărare trafic (estimativă)', 'adc-marketing' ),
			'utm'            => __( 'Parametri UTM', 'adc-marketing' ),
			'add_to_cart'    => __( 'Eveniment „adăugare în coș”', 'adc-marketing' ),
			'begin_checkout' => __( 'Eveniment „începere finalizare”', 'adc-marketing' ),
		);

		$rows = array();
		foreach ( $features as $feature => $label ) {
			$status = ADC_Analytics_Settings::legal_gate_status( $feature );
			$rows[] = array(
				'feature' => $feature,
				'label'   => $label,
				'state'   => $status['enabled'] ? 'on' : 'off',
				'text'    => $status['enabled']
					? __( 'Activ', 'adc-marketing' )
					: ( 'begin_checkout' === $feature ? __( 'Indisponibil', 'adc-marketing' ) : __( 'Oprit', 'adc-marketing' ) ),
				'reason'  => $status['reason'],
			);
		}

		unset( $traffic );

		return $rows;
	}

	/**
	 * Metrics that cannot be produced by design (§7.1), shown as a fact list.
	 *
	 * @return array<int,array{label:string,text:string}>
	 */
	private function unavailable_rows(): array {
		return array(
			array(
				'label' => __( 'Vizitatori unici', 'adc-marketing' ),
				'text'  => __( 'Indisponibil: identificatorii sunt interziși în acest modul.', 'adc-marketing' ),
			),
			array(
				'label' => __( 'Rată de conversie', 'adc-marketing' ),
				'text'  => __( 'Indisponibil: cererile estimate și comenzile nu pot fi împărțite una la alta.', 'adc-marketing' ),
			),
			array(
				'label' => __( 'Attribution (primul/ultimul contact)', 'adc-marketing' ),
				'text'  => __( 'Indisponibil: canalul din referer este orientativ, nu o atribuire.', 'adc-marketing' ),
			),
			array(
				'label' => __( 'Abandon de coș', 'adc-marketing' ),
				'text'  => __( 'Indisponibil: nu există eveniment de începere a finalizării verificat pe server.', 'adc-marketing' ),
			),
			array(
				'label' => __( 'Durată vizită / sesiuni', 'adc-marketing' ),
				'text'  => __( 'Indisponibil: fără JavaScript de urmărire.', 'adc-marketing' ),
			),
		);
	}

	/**
	 * Traffic line chart (estimated). Renders only when the backend reports an
	 * available envelope; suppressed days keep their x position but are never
	 * plotted as zero.
	 *
	 * @param array<string,string> $range   Report range.
	 * @param array<string,mixed>  $filters Active filters.
	 * @return array<string,mixed>
	 */
	private function traffic_chart( array $range, array $filters ): array {
		$args = array(
			$range,
			array_filter(
				array(
					'channel'   => (string) $filters['channel'],
					'page_type' => (string) $filters['page_type'],
				),
				static fn ( string $v ): bool => '' !== $v
			),
		);

		$env = self::envelope_rows( $this->report_call( 'traffic_series', $args, array() ) );
		if ( ! $env['available'] || $env['rows'] === array() ) {
			return array();
		}

		$points    = array();
		$suppressed = 0;
		foreach ( $env['rows'] as $row ) {
			// Exact backend field: `views` is nulled for suppressed rows.
			$is_suppressed = ! empty( $row['suppressed'] ) || ! isset( $row['views'] ) || ! is_numeric( $row['views'] );
			$points[]  = array(
				'date'       => (string) ( $row['date'] ?? '' ),
				'value'      => $is_suppressed ? null : (float) $row['views'],
				'suppressed' => $is_suppressed,
			);
			$suppressed += $is_suppressed ? 1 : 0;
		}

		$chart = $this->line_chart( $points, __( 'cereri estimate', 'adc-marketing' ) );

		$chart['suppressed'] = $suppressed;

		return $chart;
	}

	/**
	 * Orders (bars) + gross revenue (line) per day.
	 *
	 * @param array<string,string> $range    Report range.
	 * @param string               $currency Active currency.
	 * @return array<string,mixed>
	 */
	private function commerce_chart( array $range, string $currency ): array {
		$env = self::envelope_rows( $this->report_call( 'commerce_series', array( $range, $currency ), array() ) );
		if ( ! $env['available'] || $env['rows'] === array() ) {
			return array();
		}

		$dates     = array();
		$orders    = array();
		$revenue   = array();
		$suppressed = 0;

		foreach ( $env['rows'] as $row ) {
			// Exact backend fields; suppressed rows carry null on these keys.
			$is_suppressed = ! empty( $row['suppressed'] );
			$orders_value  = ( ! $is_suppressed && isset( $row['orders_paid'] ) && is_numeric( $row['orders_paid'] ) ) ? (float) $row['orders_paid'] : null;
			$revenue_value = ( ! $is_suppressed && isset( $row['gross_revenue'] ) && is_numeric( $row['gross_revenue'] ) ) ? (float) $row['gross_revenue'] : null;

			if ( $is_suppressed || null === $orders_value || null === $revenue_value ) {
				$suppressed++;
			}

			$dates[]    = (string) ( $row['date'] ?? '' );
			$orders[]   = $orders_value;
			$revenue[]  = $revenue_value;
		}

		$chart = $this->combo_chart( $dates, $orders, $revenue, $currency );

		$chart['suppressed'] = $suppressed;

		return $chart;
	}

	/**
	 * Channel distribution rows with CSS bars.
	 *
	 * @param array<string,string> $range     Report range.
	 * @param array<string,mixed>  $filters   Active filters.
	 * @return array<string,mixed>
	 */
	private function channel_rows( array $range, array $filters ): array {
		$args = array_filter(
			array(
				'channel'   => (string) $filters['channel'],
				'page_type' => (string) $filters['page_type'],
			),
			static fn ( string $v ): bool => '' !== $v
		);

		$env = self::envelope_rows( $this->report_call( 'channel_distribution', array( $range, $args ), array() ) );

		return $this->ranked_rows(
			$env,
			'label',
			'views',
			null,
			''
		);
	}

	/**
	 * Top pages rows with resolved titles.
	 *
	 * @param array<string,string> $range     Report range.
	 * @param array<string,mixed>  $filters   Active filters.
	 * @param int                  $threshold Suppression floor (unused: Reports owns suppression).
	 * @return array<string,mixed>
	 */
	private function page_rows( array $range, array $filters, int $threshold ): array {
		unset( $threshold ); // Suppression flag comes from the backend only.

		$args = array_filter(
			array(
				'channel'   => (string) $filters['channel'],
				'page_type' => (string) $filters['page_type'],
			),
			static fn ( string $v ): bool => '' !== $v
		);

		$env = self::envelope_rows( $this->report_call( 'top_pages', array( $range, $args, (int) $filters['top'] ), array() ) );

		return $this->ranked_rows(
			$env,
			'label',
			'views',
			static function ( array $row, string $label ): string {
				if ( '' !== $label ) {
					return $label; // Backend safe identifier (never a raw URL).
				}

				// Titles are resolved at render time and never stored (§9.6).
				$id    = (int) ( $row['object_id'] ?? 0 );
				$title = $id > 0 && function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '';

				if ( '' !== $title ) {
					return $title;
				}

				return $id > 0
					? sprintf(
						/* translators: %d: identifier of a deleted object. */
						__( 'Obiect șters (ID %d)', 'adc-marketing' ),
						$id
					)
					: __( 'Pagină fără identificator', 'adc-marketing' );
			},
			''
		);
	}

	/**
	 * Top products rows, narrowed by the product filter (backend-side filter,
	 * identical to the CSV export).
	 *
	 * @param array<string,string> $range     Report range.
	 * @param string               $currency  Active currency.
	 * @param array<string,mixed>  $filters   Active filters.
	 * @param int                  $threshold Suppression floor (unused: Reports owns suppression).
	 * @return array<string,mixed>
	 */
	private function product_rows( array $range, string $currency, array $filters, int $threshold ): array {
		unset( $threshold ); // Suppression flag comes from the backend only.

		$args = array();
		if ( (int) $filters['product'] > 0 ) {
			$args['product_id'] = (int) $filters['product'];
		}

		$env = self::envelope_rows( $this->report_call( 'top_products', array( $range, $currency, (int) $filters['top'], $args ), array() ) );

		return $this->ranked_rows(
			$env,
			'label',
			'units',
			static function ( array $row, string $label ): string {
				if ( '' !== $label ) {
					return $label;
				}

				$id    = (int) ( $row['product_id'] ?? 0 );
				$title = $id > 0 && function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '';

				if ( '' !== $title ) {
					return $title;
				}

				return $id > 0
					? sprintf(
						/* translators: %d: product id. */
						__( 'Produs șters (ID %d)', 'adc-marketing' ),
						$id
					)
					: __( 'Produs nesemnalat', 'adc-marketing' );
			},
			'net',
			$currency
		);
	}

	/**
	 * Shared shaping for ranked lists (label + measure + bar).
	 *
	 * The backend (Reports::suppress_rows) owns suppression, including the
	 * complementary rule; suppressed rows carry `suppressed => true` and null
	 * values. This adapter NEVER re-judges a value against the local threshold
	 * (that would unsuppress complementary cells or invent its own floor).
	 *
	 * @param array{rows:array<int,array<string,mixed>>,available:bool,reason:string} $env       Unwrapped envelope.
	 * @param string                                                                   $label_key Exact label field.
	 * @param string                                                                   $value_key Exact measure field.
	 * @param callable|null                                                            $label_fn  fn(array $row, string $label): string — render-time label resolution.
	 * @param string                                                                   $money_key Optional exact money field rendered as a second column.
	 * @param string                                                                   $currency  Currency for the money column.
	 * @return array{rows:array<int,array<string,mixed>>,total:float,max:float,hidden:int}
	 */
	private function ranked_rows( array $env, string $label_key, string $value_key, ?callable $label_fn = null, string $money_key = '', string $currency = '' ): array {
		$items  = array();
		$max    = 0.0;
		$total  = 0.0;
		$hidden = 0;

		foreach ( (array) $env['rows'] as $row ) {
			$suppressed = ! empty( $row['suppressed'] );
			$raw_value  = $row[ $value_key ] ?? null;
			$value      = is_numeric( $raw_value ) ? (float) $raw_value : null;

			// Suppressed (small or complementary) and unavailable cells are never
			// plotted or printed — and never reported as zero.
			if ( $suppressed || null === $value ) {
				$hidden++;
				continue;
			}

			$label = trim( (string) ( $row[ $label_key ] ?? '' ) );

			if ( null !== $label_fn ) {
				$label = (string) $label_fn( $row, $label );
			}

			if ( '' === $label ) {
				$hidden++;
				continue;
			}

			$id = (int) ( $row['object_id'] ?? $row['product_id'] ?? 0 );

			$max   = max( $max, $value );
			$total += $value;

			$item = array(
				'label' => $label,
				'id'    => $id,
				'value' => $value,
				'money' => '',
			);

			if ( '' !== $money_key && isset( $row[ $money_key ] ) && is_numeric( $row[ $money_key ] ) ) {
				$item['money'] = self::money( (float) $row[ $money_key ], $currency );
			}

			$items[] = $item;
		}

		foreach ( $items as &$item ) {
			$item['pct'] = $max > 0.0 ? (int) round( ( $item['value'] / $max ) * 100 ) : 0;
		}
		unset( $item );

		usort(
			$items,
			static fn ( array $a, array $b ): int => ( $b['value'] <=> $a['value'] ) ?: strcmp( (string) $a['label'], (string) $b['label'] )
		);

		return array(
			'rows'   => $items,
			'total'  => $total,
			'max'    => $max,
			'hidden' => $hidden,
		);
	}

	/**
	 * Current orders per status (live snapshot) + status_reached facts.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function status_rows(): array {
		// Exact envelope: {available, reason, counts:{status:count}, statuses[], ...}.
		$raw    = $this->report_call( 'current_order_counts', array(), array() );
		$counts = array();

		if ( is_array( $raw ) && isset( $raw['counts'] ) && is_array( $raw['counts'] ) ) {
			foreach ( $raw['counts'] as $status => $count ) {
				$status = strtolower( trim( (string) $status ) );
				if ( '' !== $status && is_numeric( $count ) ) {
					$counts[ $status ] = (float) $count;
				}
			}
		}

		$rows = array();
		foreach ( $counts as $status => $count ) {
			$rows[] = array(
				'status' => $status,
				'label'  => function_exists( 'wc_get_order_status_name' ) ? (string) wc_get_order_status_name( $status ) : $status,
				'count'  => $count,
				'paid'   => in_array( $status, ADC_Analytics_Settings::paid_statuses(), true ),
			);
		}

		usort(
			$rows,
			static fn ( array $a, array $b ): int => ( $b['count'] <=> $a['count'] ) ?: strcmp( (string) $a['status'], (string) $b['status'] )
		);

		return $rows;
	}

	/**
	 * Aggregate-vs-orders differences (§9.4), reported not silently fixed.
	 *
	 * @param array<string,string> $range    Report range.
	 * @param string               $currency Active currency.
	 * @return array<int,array<string,mixed>>
	 */
	private function reconciliation_rows( array $range, string $currency ): array {
		// Exact envelope: {available, reason, days:[{date, diff:{metric:float}, warn}], ...}.
		$raw = $this->report_call( 'reconciliation', array( $range, $currency ), array() );

		if ( ! is_array( $raw ) ) {
			return array( 'rows' => array(), 'available' => false, 'reason' => '' );
		}

		$rows = array();
		foreach ( (array) ( $raw['days'] ?? array() ) as $day ) {
			if ( ! is_array( $day ) ) {
				continue;
			}
			$date = (string) ( $day['date'] ?? '' );
			foreach ( (array) ( $day['diff'] ?? array() ) as $metric => $diff ) {
				if ( ! is_string( $metric ) || '' === $metric || ! is_numeric( $diff ) ) {
					continue;
				}
				$rows[] = array(
					'metric' => $metric,
					'date'   => $date,
					'diff'   => (float) $diff,
					'label'  => self::metric_label( $metric ),
					'show'   => self::is_money_metric( $metric ),
					'notify' => abs( (float) $diff ) > 0.01,
				);
			}
		}

		return array(
			'rows'      => $rows,
			'available' => ! empty( $raw['available'] ),
			'reason'    => (string) ( $raw['reason'] ?? '' ),
		);
	}

	/**
	 * Warning list: backend warnings + the fixed privacy/precision caveats.
	 *
	 * @param array<string,string>  $range   Report range.
	 * @param bool                  $reports Whether the reporting façade is available.
	 * @param array<int,array>      $recon   Reconciliation rows.
	 * @param array<string,mixed>   $series  Commerce chart payload.
	 * @param array<string,mixed>   $traffic Traffic chart payload.
	 * @return array<int,array{tone:string,text:string}>
	 */
	private function warning_rows( array $range, bool $reports, array $recon, array $series, array $traffic ): array {
		$out = array();

		// Tracking conflicts with other plugins (cached report of the Conflicte
		// tab; never triggers a scan here).
		if ( class_exists( 'ADC_Conflict_Detector' ) ) {
			$conflict_report = ADC_Conflict_Detector::cached();
			$conflicts       = (int) ( $conflict_report['summary'][ ADC_Conflict_Detector::CONFLICT ] ?? 0 );
			if ( $conflicts > 0 ) {
				$out[] = array(
					'tone' => 'warning',
					'text' => sprintf(
						/* translators: %d: number of detected tracking conflicts. */
						_n( '%d conflict de tracking cu alte pluginuri: evenimentele pot fi dublate. Verificați tabul Conflicte.', '%d conflicte de tracking cu alte pluginuri: evenimentele pot fi dublate. Verificați tabul Conflicte.', $conflicts, 'adc-marketing' ),
						$conflicts
					),
				);
			}
		}

		if ( ! $reports ) {
			$out[] = array(
				'tone' => 'info',
				'text' => __( 'Motorul de rapoarte nu este disponibil în această instalare: se afișează doar setările. Cifrele nu sunt estimate manual.', 'adc-marketing' ),
			);

			return $out;
		}

		foreach ( self::rows_of( $this->report_call( 'warnings', array( $range ), array() ), 'message' ) as $row ) {
			$text = trim( (string) ( self::pick( $row, array( 'message', 'text', 'warning', 'key', 'value' ) ) ?? '' ) );
			if ( '' !== $text && ! is_numeric( $text ) ) {
				$out[] = array(
					'tone' => 'warning',
					'text' => $text,
				);
			}
		}

		// Completeness of the interval: today is not finished yet.
		$today = (string) current_time( 'Y-m-d' );
		if ( $range['to'] >= $today ) {
			$out[] = array(
				'tone' => 'info',
				'text' => __( 'Ultima zi din interval nu este încheiată; comparația cu intervalul anterior este afișată doar când ambele intervale sunt complete.', 'adc-marketing' ),
			);
		}

		foreach ( $recon as $row ) {
			if ( ! empty( $row['notify'] ) ) {
				// 'recon' marks the row as reconciliation-derived: the admin
				// template filters its general-warnings disclosure by this
				// key instead of matching rendered text (design review F2).
				$out[] = array(
					'tone'  => 'warning',
					'recon' => true,
					/* translators: %s: metric label. */
					'text'  => sprintf( __( 'Diferență de recalculare pentru „%s”: agregatul nu corespunde cu totalul direct din comenzi. Verificați manual.', 'adc-marketing' ), $row['label'] ),
				);
			}
		}

		$suppressed = (int) ( $series['suppressed'] ?? 0 ) + (int) ( $traffic['suppressed'] ?? 0 );
		if ( $suppressed > 0 ) {
			$out[] = array(
				'tone' => 'info',
				/* translators: %d: number of suppressed cells. */
				'text'  => sprintf( __( '%d celulă (celule) sub pragul de %d valori au fost ascunse pentru a evita identificarea indirectă.', 'adc-marketing' ), $suppressed, ADC_Analytics_Settings::min_cell_count() ),
			);
		}

		$out[] = array(
			'tone' => 'info',
			'text' => __( 'Cererile de pagină sunt estimative: cache/CDN nu înregistrează toate vizitele, iar roboții pot fi filtrați parțial.', 'adc-marketing' ),
		);

		return $out;
	}

	/**
	 * Previous-period comparison, only when both ranges are complete.
	 *
	 * @param array<string,string>  $range    Report range.
	 * @param array<string,float>   $kpis     Normalized KPI map.
	 * @param bool                  $reports  Whether the reporting façade is available.
	 * @param string                $currency Active currency for the previous period.
	 * @return array<string,mixed>
	 */
	private function compare_summary( array $range, array $kpis, bool $reports, string $currency = '' ): array {
		if ( ! $reports ) {
			return array( 'available' => false, 'text' => __( 'Comparație indisponibilă: motorul de rapoarte lipsește.', 'adc-marketing' ), 'rows' => array() );
		}

		$complete = '' !== $range['prev_from'] && '' !== $range['prev_to'] && $range['prev_to'] < (string) current_time( 'Y-m-d' ) && $range['to'] < (string) current_time( 'Y-m-d' );

		if ( ! $complete ) {
			return array(
				'available' => false,
				'text'      => __( 'Interval incomplet: comparația cu perioada anterioară nu este afișată.', 'adc-marketing' ),
				'rows'      => array(),
			);
		}

		$prev = self::normalize_kpis( (array) $this->report_call( 'kpis', array( array( 'from' => $range['prev_from'], 'to' => $range['prev_to'] ), $currency ), array() ) );

		$rows = array();
		foreach ( array(
			'orders_paid'   => __( 'Comenzi plătite', 'adc-marketing' ),
			'gross_revenue' => __( 'Venit brut', 'adc-marketing' ),
			'net_revenue'   => __( 'Venit net', 'adc-marketing' ),
			'refunds'       => __( 'Rambursări', 'adc-marketing' ),
		) as $key => $label ) {
			$now  = self::kpi( $kpis, array( $key, str_replace( '_', '', $key ), $key . '_total' ) );
			$before = self::kpi( $prev, array( $key, str_replace( '_', '', $key ), $key . '_total' ) );

			if ( null === $now || null === $before || 0.0 === $before ) {
				continue;
			}

			$delta = ( ( $now - $before ) / abs( $before ) ) * 100;

			$rows[] = array(
				'label'  => $label,
				'delta'  => $delta,
				'text'   => ( $delta >= 0 ? '+' : '−' ) . number_format_i18n( abs( $delta ), 1 ) . ' %',
				'tone'   => $delta >= 0 ? 'up' : 'down',
				'before' => $before,
				'now'    => $now,
				'money'  => 0 !== strpos( $key, 'orders' ),
			);
		}

		return array(
			'available' => $rows !== array(),
			'text'      => $rows === array() ? __( 'Fără date comparabile pentru intervalul anterior.', 'adc-marketing' ) : '',
			'rows'      => $rows,
			'range'     => $range['prev_from'] . ' → ' . $range['prev_to'],
		);
	}

	/* --------------------------------------------------------------------- *
	 * Chart geometry
	 * --------------------------------------------------------------------- */

	/**
	 * Single-series line chart (traffic estimate).
	 *
	 * Suppressed points (backend flag, null value) keep their x spacing but are
	 * never plotted — no fabricated zero, no threshold re-judgement here.
	 *
	 * @param array<int,array{date:string,value:?float,suppressed:bool}> $points Series points.
	 * @param string                                                     $unit   Axis unit label.
	 * @return array<string,mixed>
	 */
	private function line_chart( array $points, string $unit ): array {
		$visible = array_filter(
			array_map( static fn ( array $point ): ?float => empty( $point['suppressed'] ) && null !== $point['value'] ? (float) $point['value'] : null, $points ),
			static fn ( ?float $value ): bool => null !== $value
		);
		$max    = $visible ? max( $visible ) : 0.0;
		$axis   = $this->nice_max( (float) $max );
		$plot   = $this->plot_box();

		$path  = '';
		$area  = '';
		$marks = array();

		$last_visible_index = -2;
		$first_mark = null;
		$last_mark  = null;

		foreach ( $points as $i => $point ) {
			if ( ! empty( $point['suppressed'] ) || null === $point['value'] ) {
				continue; // Suppressed cell: no point, no zero, no path segment.
			}

			$x = $this->x_at( (int) $i, count( $points ), $plot );
			$y = $this->y_at( (float) $point['value'], $axis, $plot );

			// A gap (suppressed neighbour) starts a new subpath instead of a
			// misleading straight line across the hidden cell.
			$path .= ( $last_visible_index + 1 === (int) $i ? 'L' : 'M' ) . round( $x, 1 ) . ' ' . round( $y, 1 ) . ' ';
			$marks[] = array(
				'cx'        => round( $x, 1 ),
				'cy'        => round( $y, 1 ),
				'date'      => (string) $point['date'],
				'label'     => $this->date_label( (string) $point['date'] ),
				'value'     => number_format_i18n( (float) $point['value'], 0 ),
				'suppressed' => false,
			);
			$last_visible_index = (int) $i;
			$first_mark ??= $marks[0];
			$last_mark  = $marks[ count( $marks ) - 1 ];
		}

		if ( null !== $first_mark && null !== $last_mark && count( $marks ) > 1 ) {
			$area = sprintf( 'M%s %s L%s %s L%s %s L%s %s Z', $first_mark['cx'], $plot['bottom'], $first_mark['cx'], $first_mark['cy'], $last_mark['cx'], $last_mark['cy'], $last_mark['cx'], $plot['bottom'] );
		}

		$summary = '';
		if ( $marks !== array() ) {
			$peak = max( $visible );
			$peak_date = '';
			foreach ( $points as $point ) {
				if ( empty( $point['suppressed'] ) && null !== $point['value'] && (float) $point['value'] === $peak ) {
					$peak_date = (string) $point['date'];
					break;
				}
			}
			$summary = sprintf(
				/* translators: 1: total, 2: peak value, 3: peak day. */
				__( '%1$s în total · maxim %2$s în ziua de %3$s', 'adc-marketing' ),
				number_format_i18n( array_sum( $visible ), 0 ),
				number_format_i18n( $peak, 0 ),
				$this->date_label( $peak_date )
			);
		}

		return array(
			'kind'      => 'line',
			'view_box'  => '0 0 ' . self::CHART_W . ' ' . self::CHART_H,
			'path'      => trim( $path ),
			'area'      => $area,
			'marks'     => $marks,
			'grid'      => $this->grid( $axis, $plot, static fn ( float $v ): string => number_format_i18n( $v, 0 ) ),
			'xlabels'   => $this->x_labels( array_map( static fn ( array $p ): array => array( 'date' => (string) $p['date'] ), $points ), $plot, $this->x_steps( count( $points ) ) ),
			'rows'      => $marks,
			'unit'      => $unit,
			'max'       => $axis,
			'summary'   => $summary,
			'has_data'  => $marks !== array(),
			'suppressed' => 0,
		);
	}

	/**
	 * Bars (orders) + line (gross revenue) on a second scale.
	 *
	 * Suppressed days (null orders/revenue, backend flag) are never plotted and
	 * never render as zero; the table shows the "under threshold" marker and
	 * the chart reports the hidden-cell count.
	 *
	 * @param string[] $dates     Day keys.
	 * @param array<int,?float> $orders   Paid orders per day (null = suppressed).
	 * @param array<int,?float> $revenue  Gross revenue per day (null = suppressed).
	 * @param string   $currency  Active currency.
	 * @return array<string,mixed>
	 */
	private function combo_chart( array $dates, array $orders, array $revenue, string $currency ): array {
		$visible_orders  = array_values( array_filter( $orders, static fn ( $v ): bool => null !== $v ) );
		$visible_revenue = array_values( array_filter( $revenue, static fn ( $v ): bool => null !== $v ) );
		$axis_money  = $this->nice_max( $visible_revenue ? (float) max( $visible_revenue ) : 0.0 );
		$axis_count  = $this->nice_max( $visible_orders ? (float) max( $visible_orders ) : 0.0 );
		$plot        = $this->plot_box();
		$steps       = $this->x_steps( count( $dates ) );

		$bars = array();
		$path = '';
		$line = array();
		$rows = array();
		$n    = count( $dates );

		$band    = $n > 0 ? ( $plot['right'] - $plot['left'] ) / $n : 0.0;
		$bar_w   = max( 2.0, min( 22.0, $band * 0.55 ) );

		$last_visible_index = -2;

		foreach ( $dates as $i => $date ) {
			$orders_v = $orders[ $i ] ?? null;
			$money_v  = $revenue[ $i ] ?? null;
			$hidden   = null === $orders_v || null === $money_v;

			if ( ! $hidden ) {
				$x       = $this->x_at( (int) $i, $n, $plot );
				$bar_top = $this->y_at( (float) $orders_v, $axis_count, $plot );
				$line_y  = $this->y_at( (float) $money_v, $axis_money, $plot );

				$bars[] = array(
					'x'      => round( $x - $bar_w / 2, 1 ),
					'y'      => round( $bar_top, 1 ),
					'w'      => round( $bar_w, 1 ),
					'h'      => round( max( 0.0, $plot['bottom'] - $bar_top ), 1 ),
					'small'  => false, // Real suppression is decided by the backend only.
				);

				$path .= ( $last_visible_index + 1 === (int) $i ? 'L' : 'M' ) . round( $x, 1 ) . ' ' . round( $line_y, 1 ) . ' ';
				$line[] = array(
					'cx'    => round( $x, 1 ),
					'cy'    => round( $line_y, 1 ),
					'value' => self::money( (float) $money_v, $currency ),
					'date'  => $this->date_label( (string) $date ),
				);

				$last_visible_index = (int) $i;
			}

			$rows[] = array(
				'date'   => (string) $date,
				'label'  => $this->date_label( (string) $date ),
				'orders' => null === $orders_v ? '' : number_format_i18n( (float) $orders_v, 0 ),
				'money'  => null === $money_v ? '' : self::money( (float) $money_v, $currency ),
				'small'  => $hidden, // Rendered as the "sub pragă" marker, not as zero.
			);
		}

		$summary = '';
		if ( $visible_orders !== array() || $visible_revenue !== array() ) {
			$orders_total = array_sum( array_map( 'floatval', $visible_orders ) );
			$money_total  = array_sum( array_map( 'floatval', $visible_revenue ) );
			$peak = $visible_revenue ? max( $visible_revenue ) : 0.0;
			$peak_index = null !== $peak ? array_search( $peak, $revenue, true ) : false;

			$summary = sprintf(
				/* translators: 1: order count, 2: revenue, 3: best day. */
				__( '%1$s comenzi plătite · %2$s venit brut · cea mai bună zi: %3$s', 'adc-marketing' ),
				number_format_i18n( $orders_total, 0 ),
				self::money( (float) $money_total, $currency ),
				$this->date_label( false !== $peak_index ? (string) $dates[ $peak_index ] : '' )
			);
		}

		return array(
			'kind'      => 'combo',
			'view_box'  => '0 0 ' . self::CHART_W . ' ' . self::CHART_H,
			'path'      => trim( $path ),
			'area'      => '',
			'bars'      => $bars,
			'marks'     => $line,
			'grid'      => $this->grid(
				$axis_money,
				$plot,
				static fn ( float $v ): string => self::compact_money( $v )
			),
			'right_axis' => $this->grid(
				$axis_count,
				$plot,
				static fn ( float $v ): string => number_format_i18n( $v, 0 ),
				'right'
			),
			'xlabels'   => $this->x_labels( array_map( static fn ( string $d ): array => array( 'date' => $d ), $dates ), $plot, $steps ),
			'rows'      => $rows,
			'unit'      => $currency,
			'max'       => $axis_money,
			'summary'   => $summary,
			'has_data'  => $visible_orders !== array() || $visible_revenue !== array(),
			'suppressed' => 0,
		);
	}

	/**
	 * Drawable area of the SVG canvas.
	 *
	 * @return array{left:float,right:float,top:float,bottom:float}
	 */
	private function plot_box(): array {
		return array(
			'left'   => (float) self::CHART_PAD_L,
			'right'  => (float) ( self::CHART_W - self::CHART_PAD_R ),
			'top'    => (float) self::CHART_PAD_T,
			'bottom' => (float) ( self::CHART_H - self::CHART_PAD_B ),
		);
	}

	/**
	 * X coordinate for point $i of $count.
	 */
	private function x_at( int $i, int $count, array $plot ): float {
		if ( $count < 1 ) {
			return $plot['left'];
		}
		if ( 1 === $count ) {
			return ( $plot['left'] + $plot['right'] ) / 2;
		}

		return $plot['left'] + ( ( $plot['right'] - $plot['left'] ) * ( $i / ( $count - 1 ) ) );
	}

	/**
	 * Y coordinate for a value against a maximum.
	 */
	private function y_at( float $value, float $max, array $plot ): float {
		if ( $max <= 0.0 ) {
			return $plot['bottom'];
		}

		$ratio = max( 0.0, min( 1.0, $value / $max ) );

		return $plot['bottom'] - ( $ratio * ( $plot['bottom'] - $plot['top'] ) );
	}

	/**
	 * Round the axis maximum up to a readable step (1/2/2.5/5 × 10ⁿ, four steps).
	 *
	 * @param float $max Largest value in the series.
	 */
	private function nice_max( float $max ): float {
		if ( $max <= 0.0 || ! is_finite( $max ) ) {
			return 1.0;
		}

		$rough     = $max / 4;
		$magnitude = (float) pow( 10, floor( log10( $rough ) ) );
		$normal    = $rough / $magnitude;

		$step = match ( true ) {
			$normal <= 1   => 1,
			$normal <= 2   => 2,
			$normal <= 2.5 => 2.5,
			$normal <= 5   => 5,
			default        => 10,
		};

		return $step * $magnitude * 4;
	}

	/**
	 * Four horizontal gridlines with axis labels.
	 *
	 * @param float    $max    Scale maximum.
	 * @param array    $plot   Plot box.
	 * @param callable $format Value formatter.
	 * @param string   $axis   'left' or 'right'.
	 * @return array<int,array<string,mixed>>
	 */
	private function grid( float $max, array $plot, callable $format, string $axis = 'left' ): array {
		$lines = array();
		for ( $step = 0; $step <= 4; $step++ ) {
			$value = $max * ( $step / 4 );
			$y     = $this->y_at( $value, $max > 0.0 ? $max : 1.0, $plot );

			$lines[] = array(
				'y'     => round( $y, 1 ),
				'label' => (string) $format( (float) $value ),
				'x'     => 'right' === $axis ? (float) ( self::CHART_W - self::CHART_PAD_R + 8 ) : (float) ( self::CHART_PAD_L - 8 ),
				'anchor' => 'right' === $axis ? 'start' : 'end',
			);
		}

		return $lines;
	}

	/**
	 * Sparse x-axis labels (first, last and every $step-th day).
	 *
	 * @param array<int,array<string,mixed>> $points Series points.
	 * @param array                          $plot   Plot box.
	 * @param int                            $steps  Label every N points.
	 * @return array<int,array<string,mixed>>
	 */
	private function x_labels( array $points, array $plot, int $steps ): array {
		$count = count( $points );
		$out   = array();

		foreach ( $points as $i => $point ) {
			if ( 0 !== $i % $steps && $i !== $count - 1 ) {
				continue;
			}

			$out[] = array(
				'x'     => round( $this->x_at( (int) $i, $count, $plot ), 1 ),
				// Percentage of the plot width: the SVG stretches horizontally, so the
				// HTML axis labels are positioned in the same normalized space.
				'left'  => round( ( $this->x_at( (int) $i, $count, $plot ) / self::CHART_W ) * 100, 2 ),
				'y'     => $plot['bottom'] + 16,
				'anchor' => 0 === $i ? 'start' : ( $i === $count - 1 ? 'end' : 'center' ),
				'label' => $this->date_label( (string) ( $point['date'] ?? '' ) ),
			);
		}

		return $out;
	}

	/**
	 * Label density for the x axis.
	 */
	private function x_steps( int $count ): int {
		return match ( true ) {
			$count <= 10 => 1,
			$count <= 31 => 3,
			$count <= 62 => 7,
			default      => 14,
		};
	}

	/* --------------------------------------------------------------------- *
	 * Formatting helpers
	 * --------------------------------------------------------------------- */

	/**
	 * Validate a Y-m-d string.
	 */
	private static function valid_date( string $value ): string {
		$date = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );

		return ( $date && $date->format( 'Y-m-d' ) === $value ) ? $value : '';
	}

	/**
	 * Short Romanian day label (d. M).
	 */
	private function date_label( string $date ): string {
		if ( '' === $date ) {
			return '';
		}

		$ts = strtotime( $date . ' 12:00:00' );
		if ( false === $ts ) {
			return $date;
		}

		$label = function_exists( 'wp_date' ) ? wp_date( 'j M', $ts ) : gmdate( 'j M', $ts );

		return (string) $label;
	}

	/**
	 * WooCommerce money formatting with a plain fallback.
	 *
	 * @param float  $value    Amount.
	 * @param string $currency Three-letter code.
	 */
	private static function money( float $value, string $currency ): string {
		if ( $currency === '' ) {
			return number_format_i18n( $value, 2 );
		}

		if ( function_exists( 'wc_price' ) ) {
			return (string) wp_kses_post(
				wc_price(
					$value,
					array( 'currency' => $currency )
				)
			);
		}

		return number_format_i18n( $value, 2 ) . ' ' . $currency;
	}

	/**
	 * Axis money label: compact, no decimals when not needed.
	 */
	private static function compact_money( float $value ): string {
		if ( $value >= 1000000 ) {
			return number_format_i18n( $value / 1000000, 1 ) . 'M';
		}
		if ( $value >= 1000 ) {
			return number_format_i18n( $value / 1000, 1 ) . 'k';
		}

		return number_format_i18n( $value, 0 );
	}

	/**
	 * Human label for a stored metric key.
	 */
	private static function metric_label( string $metric ): string {
		return (string) match ( $metric ) {
			'orders_paid'          => __( 'Comenzi plătite', 'adc-marketing' ),
			'orders_created'       => __( 'Comenzi create', 'adc-marketing' ),
			'order_total'          => __( 'Valoarea comenzilor', 'adc-marketing' ),
			'tax_total'            => __( 'Taxe', 'adc-marketing' ),
			'shipping_total'       => __( 'Transport', 'adc-marketing' ),
			'shipping_tax'         => __( 'Taxă transport', 'adc-marketing' ),
			'discount_total'       => __( 'Reduceri', 'adc-marketing' ),
			'discount_tax'         => __( 'Taxă reduceri', 'adc-marketing' ),
			'refund_total'         => __( 'Rambursări', 'adc-marketing' ),
			'items_net'            => __( 'Produse (fără taxă)', 'adc-marketing' ),
			'items_tax'            => __( 'Taxa produselor', 'adc-marketing' ),
			'units'                => __( 'Bucăți', 'adc-marketing' ),
			'status_reached'       => __( 'Stări atinse', 'adc-marketing' ),
			'gross_revenue'        => __( 'Venit brut', 'adc-marketing' ),
			'net_revenue'          => __( 'Venit net', 'adc-marketing' ),
			'refunds'              => __( 'Rambursări', 'adc-marketing' ),
			default               => ucwords( str_replace( array( '_', '-' ), ' ', $metric ) ),
		};
	}

	/**
	 * Whether a metric should be printed as money rather than a count.
	 */
	private static function is_money_metric( string $metric ): bool {
		$money = array(
			'order_total',
			'tax_total',
			'shipping_total',
			'shipping_tax',
			'discount_total',
			'discount_tax',
			'refund_total',
			'items_net',
			'items_tax',
			'gross_revenue',
			'net_revenue',
			'refunds',
		);

		return in_array( $metric, $money, true );
	}

	/**
	 * KPI figures for the summary panel.
	 *
	 * @param array<string,float> $kpis     Normalized KPI map.
	 * @param string              $currency Active currency.
	 * @param bool                $traffic  Traffic gate state (switch + confirmation).
	 * @return array<int,array<string,mixed>>
	 */
	private function kpi_figures( array $kpis, string $currency, bool $traffic ): array {

		$gross    = self::kpi( $kpis, array( 'gross_revenue', 'gross', 'order_total', 'revenue' ) );
		$net      = self::kpi( $kpis, array( 'net_revenue', 'net' ) );
		$refunds  = self::kpi( $kpis, array( 'refunds', 'refund_total' ) );
		$orders   = self::kpi( $kpis, array( 'orders_paid', 'paid_orders', 'paid' ) );
		$created  = self::kpi( $kpis, array( 'orders_created', 'created_orders', 'created' ) );
		$aov      = self::kpi( $kpis, array( 'aov', 'avg_order_value', 'average_order_value' ) );
		$views    = self::kpi( $kpis, array( 'views', 'pageviews', 'page_views', 'requests', 'traffic_views' ) );
		$units    = self::kpi( $kpis, array( 'units', 'items' ) );

		if ( null === $aov && null !== $gross && null !== $orders && $orders > 0 ) {
			$aov = $gross / $orders;
		}

		$figures = array(
			array(
				'label'  => __( 'Cereri de pagină estimate', 'adc-marketing' ),
				'number' => $views,
				'note'   => $traffic
					? __( 'Estimativ: cache/CDN și roboții afectează precizia', 'adc-marketing' )
					: __( 'Indisponibil: colectarea este oprită', 'adc-marketing' ),
				'tone'   => $traffic ? '' : 'blocked',
			),
			array(
				'label'  => __( 'Comenzi plătite', 'adc-marketing' ),
				'number' => $orders,
				'note'   => __( 'Din comenzi WooCommerce', 'adc-marketing' ),
			),
			array(
				'label'  => __( 'Comenzi create', 'adc-marketing' ),
				'number' => $created,
				'note'   => __( 'Include stări neplătite', 'adc-marketing' ),
			),
			array(
				'label'  => __( 'Venit brut', 'adc-marketing' ),
				'money'  => $gross,
				'note'   => __( 'Suma valorilor comenzilor plătite', 'adc-marketing' ),
			),
			array(
				'label'  => __( 'Venit net', 'adc-marketing' ),
				'money'  => $net,
				'note'   => __( 'Brut minus rambursări', 'adc-marketing' ),
			),
			array(
				'label'  => __( 'Valoare medie comandă', 'adc-marketing' ),
				'money'  => $aov,
				'note'   => __( 'Brut / comenzi plătite', 'adc-marketing' ),
			),
			array(
				'label'  => __( 'Rambursări', 'adc-marketing' ),
				'money'  => $refunds,
				'note'   => __( 'Nu scad numărul de comenzi plătite', 'adc-marketing' ),
			),
			array(
				'label'  => __( 'Bucăți vândute', 'adc-marketing' ),
				'number' => $units,
				'note'   => __( 'Brute, din comenzile plătite; rambursările nu scad', 'adc-marketing' ),
			),
		);

		foreach ( $figures as &$figure ) {
			if ( isset( $figure['number'] ) ) {
				$figure['display'] = null === $figure['number'] ? '—' : number_format_i18n( (float) $figure['number'], 0 );
				unset( $figure['number'] );
			}
			if ( isset( $figure['money'] ) ) {
				$figure['display'] = null === $figure['money'] ? '—' : self::money( (float) $figure['money'], $currency );
				$figure['money']   = (float) ( $figure['money'] ?? 0 );
				$figure['is_money'] = true;
			}
		}
		unset( $figure );

		return $figures;
	}

	/**
	 * Export links (only for reports the CSV backend actually allows).
	 *
	 * Currency parity: the RESOLVED effective currency is always sent — an empty
	 * UI filter means "shop/effective currency" on the page, and sending it raw
	 * made the CSV resolve a different (empty) context with zero KPIs.
	 *
	 * @param array<string,mixed>  $filters  Active filters, carried into the CSV.
	 * @param array<string,string> $range    Resolved range (exported dates win over presets).
	 * @param string               $currency Resolved effective currency of the view.
	 * @return array<string,string> panel slot => URL
	 */
	private function export_links( array $filters, array $range, string $currency = '' ): array {
		$allowed = $this->csv_reports();
		if ( $allowed === array() || ! class_exists( 'ADC_Analytics_Csv' ) || ! method_exists( 'ADC_Analytics_Csv', 'export_url' ) ) {
			return array();
		}

		// Filter parity with the CSV backend: it reads preset/from/to/currency/
		// page_type/channel/product_id — not the UI's range/product names. The
		// resolved dates win over the preset so the export matches the view.
		$args = array(
			'preset'     => 'custom' === (string) $filters['range'] ? '' : (string) $filters['range'],
			'from'       => (string) $range['from'],
			'to'         => (string) $range['to'],
			'currency'   => '' !== $currency ? $currency : (string) $filters['currency'],
			'page_type'  => (string) $filters['page_type'],
			'channel'    => (string) $filters['channel'],
			'product_id' => (int) $filters['product'],
		);

		$links = array();
		foreach ( $allowed as $panel ) {
			$report = (string) ( self::CSV_REPORTS[ $panel ] ?? '' );
			if ( '' === $report ) {
				continue;
			}
			$url = (string) ADC_Analytics_Csv::export_url( $report, $args );
			if ( '' !== $url ) {
				$links[ $panel ] = $url;
			}
		}

		return $links;
	}

	/**
	 * Report slugs accepted by the CSV export.
	 *
	 * @return string[]
	 */
	private function csv_reports(): array {
		if ( ! class_exists( 'ADC_Analytics_Csv' ) ) {
			return array();
		}

		$allowed = method_exists( 'ADC_Analytics_Csv', 'allowed_reports' )
			? array_values( array_filter( array_map( 'strval', (array) ADC_Analytics_Csv::allowed_reports() ) ) )
			: array_values( self::CSV_REPORTS );

		// Panel slots exported only when the mapped backend report is allowlisted.
		$out = array();
		foreach ( self::CSV_REPORTS as $panel => $report ) {
			if ( in_array( $report, $allowed, true ) ) {
				$out[] = (string) $panel;
			}
		}

		return $out;
	}

	/**
	 * Romanian label for a stored traffic channel.
	 *
	 * @param string $channel Channel slug.
	 */
	private static function channel_label( string $channel ): string {
		return (string) match ( $channel ) {
			'direct'   => __( 'Direct (fără referer)', 'adc-marketing' ),
			'search'   => __( 'Căutare', 'adc-marketing' ),
			'social'   => __( 'Rețele sociale', 'adc-marketing' ),
			'referral' => __( 'Trimis de alt site', 'adc-marketing' ),
			'internal' => __( 'Intern', 'adc-marketing' ),
			default    => __( 'Necunoscut', 'adc-marketing' ),
		};
	}

	/**
	 * Romanian label for a page dimension.
	 *
	 * @param string $page_type Page type slug.
	 */
	private static function page_type_label( string $page_type ): string {
		return (string) match ( $page_type ) {
			'home'        => __( 'Acasă', 'adc-marketing' ),
			'blog'        => __( 'Listă articole', 'adc-marketing' ),
			'post'        => __( 'Articol', 'adc-marketing' ),
			'page'        => __( 'Pagină', 'adc-marketing' ),
			'product'     => __( 'Produs', 'adc-marketing' ),
			'product_cat' => __( 'Categorie produse', 'adc-marketing' ),
			'product_tag' => __( 'Etichetă produse', 'adc-marketing' ),
			'category'    => __( 'Categorie articole', 'adc-marketing' ),
			'tag'         => __( 'Etichetă articole', 'adc-marketing' ),
			'shop'        => __( 'Magazin', 'adc-marketing' ),
			'archive'     => __( 'Arhivă', 'adc-marketing' ),
			default       => __( 'Altele', 'adc-marketing' ),
		};
	}
	/**
	 * Filter navigation rows rendered as plain GET links (usable without JavaScript).
	 *
	 * @param array<string,mixed> $filters    Active filters.
	 * @param string[]            $currencies Currencies found in the data.
	 * @return array<string,mixed>
	 */
	private function nav_rows( array $filters, array $currencies ): array {
		$presets = array();
		foreach ( array( '7' => 7, '30' => 30, '90' => 90 ) as $slug => $days ) {
			$presets[] = array(
				'url'    => $this->filter_url( array( 'range' => $slug, 'from' => '', 'to' => '' ) ),
				'label'  => sprintf(
					/* translators: %d: number of days. */
					__( '%d zile', 'adc-marketing' ),
					$days
				),
				'active' => $filters['range'] === $slug,
			);
		}

		$channels = array(
			array(
				'url'    => $this->filter_url( array( 'channel' => '' ) ),
				'label'  => __( 'Toate canalele', 'adc-marketing' ),
				'active' => '' === $filters['channel'],
			),
		);
		foreach ( self::CHANNELS as $channel ) {
			$channels[] = array(
				'url'    => $this->filter_url( array( 'channel' => $channel ) ),
				'label'  => self::channel_label( $channel ),
				'active' => $filters['channel'] === $channel,
			);
		}

		$currency_links = array();
		if ( count( $currencies ) > 1 ) {
			$currency_links[] = array(
				'url'    => $this->filter_url( array( 'currency' => '' ) ),
				'label'  => __( 'Moneda implicită', 'adc-marketing' ),
				'active' => '' === $filters['currency'],
			);
			foreach ( $currencies as $code ) {
				$currency_links[] = array(
					'url'    => $this->filter_url( array( 'currency' => $code ) ),
					'label'  => $code,
					'active' => $filters['currency'] === $code,
				);
			}
		}

		$page_types = array(
			array(
				'value'  => '',
				'label'  => __( 'Toate tipurile de pagină', 'adc-marketing' ),
				'active' => '' === $filters['page_type'],
			),
		);
		foreach ( self::PAGE_TYPES as $type ) {
			$page_types[] = array(
				'value'  => $type,
				'label'  => self::page_type_label( $type ),
				'active' => $filters['page_type'] === $type,
			);
		}

		$tops = array();
		foreach ( array( 5, 10, 20, 50 ) as $top ) {
			$tops[] = array(
				'value'  => (string) $top,
				'label'  => sprintf(
					/* translators: %d: number of list rows. */
					__( 'Top %d', 'adc-marketing' ),
					$top
				),
				'active' => (int) $filters['top'] === $top,
			);
		}

		return array(
			'presets'    => $presets,
			'channels'   => $channels,
			'currencies' => $currency_links,
			'page_types' => $page_types,
			'tops'       => $tops,
			'reset'      => $this->reset_url(),
			'apply'      => $this->filter_url( array() ),
			'custom'     => array(
				'label'  => __( 'Interval personalizat', 'adc-marketing' ),
				'active' => 'custom' === $filters['range'],
			),
		);
	}

}

/**
 * Rapoarte view (DESIGN-v3 §7): the statistics rendered with ADC_Admin_UI and
 * the v3 classes, from the ADC_Admin_Analytics_Stats view model. Hosted by
 * ADC_Admin_Tab_Analytics (canonical top tab "Rapoarte"); its helpers (panel,
 * block, disclosure…) are shared with the Prezentare tab.
 *
 * Inside the shell's POST form: filters are plain GET links plus controls
 * without `name` (data-adc-an-filter, read by admin-analytics.js), so nothing
 * here can pollute a settings save.
 */
trait ADC_Admin_Analytics_Report {

	/** Ranked lists longer than this start collapsed behind a disclosure. */
	private const RANK_COLLAPSE = 12;

	/** Headline KPIs of Rapoarte (§7: venituri, comenzi, valoare medie). */
	private function report_headline(): array {
		return array( __( 'Venit brut', 'adc-marketing' ), __( 'Comenzi plătite', 'adc-marketing' ), __( 'Valoare medie comandă', 'adc-marketing' ) );
	}

	/**
	 * The whole report: notice (engine missing), 3 KPIs, filters, other figures,
	 * daily trends, breakdowns, data checks, collection state.
	 *
	 * @param array<string,mixed> $v build_stats_view().
	 * @return string Escaped HTML (one .adc-stack with data-adc-analytics).
	 */
	private function render_report( array $v ): string {
		$parts = array();

		if ( empty( $v['reports_ready'] ) ) {
			$parts[] = ADC_Admin_UI::notice(
				'info',
				__( 'Motorul de agregare (ADC_Analytics_Reports) nu este încă încărcat. Setările de mai jos se pot salva; cifrele nu sunt simulate nicăieri în pagină.', 'adc-marketing' ),
				__( 'Rapoartele nu sunt disponibile în această instalare', 'adc-marketing' )
			);
		}

		$parts[] = $this->report_kpis( $v );
		$parts[] = $this->filters_section( $v );
		$parts[] = $this->figures_section( $v );
		$parts[] = $this->trends_section( $v );
		$parts[] = $this->breakdowns_section( $v );
		$parts[] = $this->verification_section( $v );
		$parts[] = $this->collection_section( $v );

		if ( array() === (array) $v['export_links'] ) {
			$parts[] = '<p class="adc-meta">' . esc_html__( 'Exportul CSV nu este disponibil în această instalare (motorul de export lipsește).', 'adc-marketing' ) . '</p>';
		}

		return '<div class="adc-stack" data-adc-analytics>' . implode( '', array_filter( $parts ) ) . '</div>';
	}

	/**
	 * Interval control (7/30/90 days) + the three headline KPIs with their sources.
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return string
	 */
	private function report_kpis( array $v ): string {
		$figures = $this->figures_by_label( (array) $v['figures'] );
		$kpis    = array();
		foreach ( $this->report_headline() as $label ) {
			if ( isset( $figures[ $label ] ) ) {
				$kpis[] = $this->figure_kpi( $figures[ $label ], $v );
			}
		}

		$compare = (array) $v['compare'];
		$desc    = $this->range_meta( $v );
		if ( ! empty( $compare['available'] ) ) {
			/* translators: %s: previous date range. */
			$desc .= ' · ' . sprintf( __( 'Față de intervalul anterior: %s', 'adc-marketing' ), (string) ( $compare['range'] ?? '' ) );
		} elseif ( '' !== (string) ( $compare['text'] ?? '' ) ) {
			$desc .= ' · ' . (string) $compare['text'];
		}

		return $this->panel(
			'adc-an-figures-h',
			__( 'Cifre cheie', 'adc-marketing' ),
			ADC_Admin_UI::kpi_row( $kpis ) . $this->help_disclosure( 'figures', __( 'Cifre cheie', 'adc-marketing' ) ),
			$desc,
			$this->link_group( __( 'Interval de timp', 'adc-marketing' ), (array) ( $v['nav']['presets'] ?? array() ) )
		);
	}

	/**
	 * One report figure as a KPI (state follows the real value).
	 *
	 * @param array<string,mixed> $figure One kpi_figures() row.
	 * @param array<string,mixed> $v      Stats view.
	 * @return string
	 */
	private function figure_kpi( array $figure, array $v ): string {
		$display = self::plain( (string) ( $figure['display'] ?? '—' ) );
		$label   = (string) ( $figure['label'] ?? '' );
		$missing = '' === $display || '—' === $display;

		return ADC_Admin_UI::kpi(
			$label,
			$missing ? null : $display,
			null,
			$this->figure_meta( $figure, $v, $missing ),
			$missing ? 'unavailable' : 'ok'
		);
	}

	/**
	 * Meta line of a figure: source/note, why it is missing, delta vs. previous.
	 *
	 * @param array<string,mixed> $figure  Figure row.
	 * @param array<string,mixed> $v       Stats view.
	 * @param bool                $missing Value unavailable.
	 * @return string
	 */
	private function figure_meta( array $figure, array $v, bool $missing ): string {
		$note = (string) ( $figure['note'] ?? '' );

		if ( $missing && empty( $v['reports_ready'] ) ) {
			return __( 'Nedisponibil: motorul de rapoarte lipsește', 'adc-marketing' );
		}
		if ( $missing && ! empty( $figure['is_money'] ) && empty( $v['commerce'] ) ) {
			return __( 'Nedisponibil: raportarea financiară este oprită', 'adc-marketing' );
		}

		$delta = $this->delta_text( $v, (string) ( $figure['label'] ?? '' ) );

		return '' !== $delta ? $note . ' · ' . $delta : $note;
	}

	/**
	 * "creștere 8,2 % față de intervalul anterior" (direction in words, not colour).
	 *
	 * @param array<string,mixed> $v     Stats view.
	 * @param string              $label Figure label.
	 * @return string
	 */
	private function delta_text( array $v, string $label ): string {
		foreach ( (array) ( $v['compare']['rows'] ?? array() ) as $row ) {
			if ( (string) ( $row['label'] ?? '' ) !== $label ) {
				continue;
			}
			$value = (string) preg_replace( '/^[+−\s]+/u', '', (string) ( $row['text'] ?? '' ) );
			if ( '' === $value ) {
				return '';
			}

			return 'up' === ( $row['tone'] ?? '' )
				/* translators: %s: percentage change. */
				? sprintf( __( '↑ creștere %s față de intervalul anterior', 'adc-marketing' ), $value )
				/* translators: %s: percentage change. */
				: sprintf( __( '↓ scădere %s față de intervalul anterior', 'adc-marketing' ), $value );
		}

		return '';
	}

	/**
	 * Report filters: plain GET links (presets, channels, currencies) and the
	 * advanced controls without `name` (admin-analytics.js rebuilds the URL).
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return string
	 */
	private function filters_section( array $v ): string {
		$nav     = (array) $v['nav'];
		$filters = (array) $v['filters'];

		$rows = array(
			ADC_Admin_UI::settings_row( __( 'Canale', 'adc-marketing' ), $this->link_group( __( 'Canal de proveniență', 'adc-marketing' ), (array) ( $nav['channels'] ?? array() ) ), null, true ),
		);
		if ( array() !== (array) ( $nav['currencies'] ?? array() ) ) {
			$rows[] = ADC_Admin_UI::settings_row( __( 'Monedă', 'adc-marketing' ), $this->link_group( __( 'Monedă pentru cifre financiare', 'adc-marketing' ), (array) $nav['currencies'] ) );
		}

		$chips = $this->active_chips( $v );

		$advanced = '<div class="adc-grid-2">'
			. ADC_Admin_UI::field( 'adc-an-page-type', '', __( 'Tip pagină', 'adc-marketing' ), (string) ( $filters['page_type'] ?? '' ), 'select', __( 'Filtrează cifrele de trafic pe un singur tip de pagină.', 'adc-marketing' ), null, $this->options_of( (array) ( $nav['page_types'] ?? array() ) ), array( 'name' => false, 'data-adc-an-filter' => 'page_type' ) )
			. ADC_Admin_UI::field( 'adc-an-top', '', __( 'Lista', 'adc-marketing' ), (string) ( $filters['top'] ?? '10' ), 'select', __( 'Câte rânduri se afișează în clasamente.', 'adc-marketing' ), null, $this->options_of( (array) ( $nav['tops'] ?? array() ) ), array( 'name' => false, 'data-adc-an-filter' => 'top' ) )
			. $this->date_field( 'adc-an-from', 'from', __( 'Data început', 'adc-marketing' ), (string) ( $filters['from'] ?? '' ), __( 'Se folosește doar împreună cu data de sfârșit.', 'adc-marketing' ) )
			. $this->date_field( 'adc-an-to', 'to', __( 'Data sfârșit', 'adc-marketing' ), (string) ( $filters['to'] ?? '' ), __( 'Capătul intervalului personalizat.', 'adc-marketing' ) )
			. ADC_Admin_UI::field( 'adc-an-product', '', __( 'Produs (ID)', 'adc-marketing' ), ( (int) ( $filters['product'] ?? 0 ) ) > 0 ? (string) (int) $filters['product'] : '', 'number', __( 'Limitează produsele și listele la un singur produs.', 'adc-marketing' ), null, array(), array( 'name' => false, 'min' => '0', 'step' => '1', 'data-adc-an-filter' => 'product' ) )
			. '</div>'
			. '<p class="adc-meta">' . esc_html__( 'Intervalul personalizat și filtrele de tip pagină, listă sau produs se aplică prin linkul de mai sus (navigare prin URL). Fără JavaScript, folosiți intervalele prestabilite și editați parametrii din URL: range, from, to, currency, channel, page_type, top, product.', 'adc-marketing' ) . '</p>'
			. '<noscript><p class="adc-meta">' . esc_html__( 'JavaScript este dezactivat: filtrele de tip pagină, listă, produs și intervalul personalizat nu pot fi aplicate din formularele de mai sus; folosiți linkurile de interval și parametrii din URL.', 'adc-marketing' ) . '</p></noscript>';

		$summary = esc_html__( 'Filtre avansate', 'adc-marketing' );
		if ( array() !== $chips ) {
			$summary .= ' <span class="adc-disclosure__count">' . esc_html( number_format_i18n( count( $chips ) ) ) . '</span>';
		}

		$body = '<ul class="adc-rows" role="list">' . implode( '', $rows ) . '</ul>'
			. $this->disclosure( $summary, $advanced, array() !== $chips );

		if ( array() !== $chips ) {
			$parts = array_map( static fn ( array $chip ): string => $chip['label'] . ': ' . $chip['value'], $chips );
			/* translators: %s: list of active filters. */
			$body .= '<p class="adc-meta">' . esc_html( sprintf( __( 'Filtre active: %s', 'adc-marketing' ), implode( ' · ', $parts ) ) ) . '</p>';
		}

		// Apply link: the dirty hint span is read by admin-analytics.js.
		$body .= '<div class="adc-btn-group">'
			. '<a class="adc-btn adc-btn--primary" id="adc-an-apply" href="' . esc_url( (string) ( $nav['apply'] ?? '' ) ) . '">'
			. esc_html__( 'Aplică filtrele', 'adc-marketing' )
			. '<span class="adc-sr-only adc-an-dirty-hint" aria-live="polite"></span></a>'
			. ADC_Admin_UI::button( __( 'Resetați filtrele', 'adc-marketing' ), 'ghost', array(), (string) ( $nav['reset'] ?? '' ) )
			. '</div>'
			. $this->help_disclosure( 'filters', __( 'Filtre raport', 'adc-marketing' ) );

		return $this->panel( 'adc-an-filters-h', __( 'Filtre raport', 'adc-marketing' ), $body, __( 'Intervalul se alege la „Cifre cheie”; aici canalul, moneda și filtrele avansate.', 'adc-marketing' ) );
	}

	/**
	 * The figures that are not in the KPI row, with their comparison.
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return string
	 */
	private function figures_section( array $v ): string {
		$headline = $this->report_headline();
		$rows     = array();
		foreach ( (array) $v['figures'] as $figure ) {
			$label = (string) ( $figure['label'] ?? '' );
			if ( in_array( $label, $headline, true ) ) {
				continue;
			}
			$display = self::plain( (string) ( $figure['display'] ?? '—' ) );
			$missing = '' === $display || '—' === $display;
			$delta   = $this->delta_text( $v, $label );
			$note    = $missing && ( empty( $v['reports_ready'] ) || ( ! empty( $figure['is_money'] ) && empty( $v['commerce'] ) ) )
				? $this->figure_meta( $figure, $v, true )
				: (string) ( $figure['note'] ?? '' );
			$rows[]  = array(
				esc_html( $label ),
				esc_html( $missing ? '—' : $display ),
				esc_html( '' !== $delta ? $delta : '—' ),
				esc_html( $note ),
			);
		}

		if ( array() === $rows ) {
			return '';
		}

		return $this->panel(
			'adc-an-support-h',
			__( 'Alte cifre ale intervalului', 'adc-marketing' ),
			ADC_Admin_UI::table(
				array(
					array( 'label' => __( 'Indicator', 'adc-marketing' ) ),
					array( 'label' => __( 'Valoare', 'adc-marketing' ), 'num' => true ),
					array( 'label' => __( 'Față de intervalul anterior', 'adc-marketing' ) ),
					array( 'label' => __( 'Notă', 'adc-marketing' ) ),
				),
				$rows
			),
			__( 'Valorile intervalului selectat, pe cele două registre separate.', 'adc-marketing' ),
			ADC_Admin_UI::state( __( 'Din comenzi WooCommerce', 'adc-marketing' ) )
		);
	}

	/**
	 * Daily trends: chart beside its table, or the gate/empty state.
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return string
	 */
	private function trends_section( array $v ): string {
		$settings = $this->settings_url();
		$traffic  = (array) $v['traffic_chart'];
		$series   = (array) $v['series'];
		$blocks   = array();

		if ( ! empty( $v['traffic'] ) ) {
			$blocks[] = $this->chart_pair(
				'traffic',
				__( 'Cereri de pagină pe zi', 'adc-marketing' ),
				__( 'Cereri de pagină estimate pe zi', 'adc-marketing' ),
				$traffic,
				array( __( 'Cereri estimate', 'adc-marketing' ) ),
				'est',
				array( 'traffic' => __( 'Export CSV: trafic', 'adc-marketing' ) ),
				$v,
				__( 'Fără date de trafic pentru acest interval', 'adc-marketing' ),
				__( 'Colectarea este activă, dar nu a fost înregistrată nicio celulă de trafic între datele selectate.', 'adc-marketing' )
			);
		} else {
			$gate     = $this->gate( $v, 'traffic' );
			$blocks[] = $this->block(
				__( 'Trafic (estimativ)', 'adc-marketing' ),
				ADC_Admin_UI::notice( 'empty', (string) $gate['reason'], __( 'Numărătoarea traficului este oprită', 'adc-marketing' ), ADC_Admin_UI::button( __( 'Vezi secțiunea de trafic', 'adc-marketing' ), 'secondary', array(), $settings . '#adc-an-settings-traffic' ) ),
				ADC_Admin_UI::state( (string) $gate['text'] ),
				'traffic'
			);
		}

		if ( ! empty( $v['reports_ready'] ) ) {
			if ( ! empty( $v['commerce'] ) ) {
				$blocks[] = $this->chart_pair(
					'orders',
					__( 'Comenzi și venit pe zi', 'adc-marketing' ),
					__( 'Comenzi plătite (bare) și venit brut (linie), pe zi', 'adc-marketing' ),
					$series,
					array( __( 'Venit brut (linie)', 'adc-marketing' ), __( 'Comenzi plătite (bare)', 'adc-marketing' ) ),
					'fin',
					array(
						'orders'  => __( 'Export CSV: comenzi', 'adc-marketing' ),
						'revenue' => __( 'Export CSV: venit', 'adc-marketing' ),
					),
					$v,
					__( 'Fără comenzi înregistrate în acest interval', 'adc-marketing' ),
					__( 'Agregatele financiare sunt goale pentru datele selectate. Comenzile existente în alte monede nu sunt incluse; alegeți moneda corectă de mai sus.', 'adc-marketing' )
				);
			} else {
				$gate     = $this->gate( $v, 'commerce' );
				$blocks[] = $this->block(
					__( 'Comenzi și venit', 'adc-marketing' ),
					ADC_Admin_UI::notice( 'empty', (string) $gate['reason'], __( 'Raportarea financiară nu este activă', 'adc-marketing' ), ADC_Admin_UI::button( __( 'Deschideți setările financiare', 'adc-marketing' ), 'secondary', array(), $settings . '#adc-an-settings-commerce' ) ),
					ADC_Admin_UI::state( (string) $gate['text'] ),
					'orders'
				);
			}
		}

		return $this->panel(
			'adc-an-trends-h',
			__( 'Tendințe pe zile', 'adc-marketing' ),
			'<div class="adc-stack adc-stack--tight">' . implode( '', $blocks ) . '</div>',
			__( 'Graficul alături de valorile pe zile: aceeași poveste, două forme.', 'adc-marketing' )
		);
	}

	/**
	 * Chart block + its equivalent table block (2 columns, 1 on narrow screens).
	 *
	 * @param string                $id      DOM id prefix (kept from the old anchors).
	 * @param string                $title   Chart block title.
	 * @param string                $caption Chart caption (accessible name).
	 * @param array<string,mixed>   $chart   Chart payload.
	 * @param string[]              $legend  Series names, chart order.
	 * @param string                $unit    'est' | 'fin'.
	 * @param array<string,string>  $exports Export slot => link label.
	 * @param array<string,mixed>   $v       Stats view.
	 * @param string                $empty_title Empty-state title.
	 * @param string                $empty_body  Empty-state body.
	 * @return string
	 */
	private function chart_pair( string $id, string $title, string $caption, array $chart, array $legend, string $unit, array $exports, array $v, string $empty_title, string $empty_body ): string {
		$has  = array() !== $chart && ! empty( $chart['has_data'] );
		$prov = $this->provenance( $unit );

		$chart_block = $this->block(
			$title,
			$has ? $this->chart( $chart, 'adc-an-' . $id . '-chart', $caption, $legend ) : ADC_Admin_UI::notice( 'empty', $empty_body, $empty_title ),
			$prov,
			$id
		);

		$links = '';
		if ( $has ) {
			foreach ( $exports as $slot => $label ) {
				$links .= $this->export_link( $v, $slot, $label );
			}
		}

		$data_block = $this->block(
			'traffic' === $id ? __( 'Cereri pe zile (valori)', 'adc-marketing' ) : __( 'Comenzi și venit pe zile (valori)', 'adc-marketing' ),
			$has ? $this->chart_table( $chart ) : '<p class="adc-meta">' . esc_html__( 'Fără celule deasupra pragului de confidențialitate pentru acest interval.', 'adc-marketing' ) . '</p>',
			$prov . $links
		);

		return '<div class="adc-grid-2">' . $chart_block . $data_block . '</div>';
	}

	/**
	 * Inline SVG chart (geometry from line_chart()/combo_chart()); axis labels are
	 * HTML text so they stay readable at any width. aria-hidden labels: the
	 * equivalent table carries the exact values.
	 *
	 * @param array<string,mixed> $chart   Chart payload.
	 * @param string              $id      DOM id.
	 * @param string              $caption Caption / accessible name.
	 * @param string[]            $legend  Series names.
	 * @return string
	 */
	private function chart( array $chart, string $id, string $caption, array $legend ): string {
		$svg = '';
		foreach ( (array) ( $chart['grid'] ?? array() ) as $line ) {
			$y    = esc_attr( (string) ( $line['y'] ?? 0 ) );
			$svg .= '<line class="adc-chart__grid" x1="0" x2="100%" y1="' . $y . '" y2="' . $y . '" />';
		}
		if ( '' !== (string) ( $chart['area'] ?? '' ) ) {
			$svg .= '<path class="adc-chart__area" d="' . esc_attr( (string) $chart['area'] ) . '" />';
		}
		foreach ( (array) ( $chart['bars'] ?? array() ) as $bar ) {
			$svg .= '<rect class="adc-chart__bar' . ( ! empty( $bar['small'] ) ? ' is-small' : '' ) . '" x="' . esc_attr( (string) $bar['x'] ) . '" y="' . esc_attr( (string) $bar['y'] ) . '" width="' . esc_attr( (string) $bar['w'] ) . '" height="' . esc_attr( (string) $bar['h'] ) . '" />';
		}
		if ( '' !== (string) ( $chart['path'] ?? '' ) ) {
			$svg .= '<path class="adc-chart__line" d="' . esc_attr( (string) $chart['path'] ) . '" />';
		}
		foreach ( (array) ( $chart['marks'] ?? array() ) as $mark ) {
			if ( ! isset( $mark['cx'], $mark['cy'] ) ) {
				continue;
			}
			$svg .= '<circle class="adc-chart__dot' . ( ! empty( $mark['suppressed'] ) ? ' is-suppressed' : '' ) . '" cx="' . esc_attr( (string) $mark['cx'] ) . '" cy="' . esc_attr( (string) $mark['cy'] ) . '" r="2.5" />';
		}

		$axis = static function ( array $lines, string $side ): string {
			if ( array() === $lines ) {
				return '';
			}
			$out = '';
			foreach ( array_reverse( $lines ) as $line ) {
				$out .= '<span>' . esc_html( (string) ( $line['label'] ?? '' ) ) . '</span>';
			}

			return '<div class="adc-chart__y adc-chart__y--' . $side . '" aria-hidden="true"><div class="adc-chart__ticks">' . $out . '</div></div>';
		};

		$x = '';
		foreach ( (array) ( $chart['xlabels'] ?? array() ) as $label ) {
			$x .= '<span>' . esc_html( (string) ( $label['label'] ?? '' ) ) . '</span>';
		}

		$keys = '';
		foreach ( array_values( $legend ) as $i => $name ) {
			$keys .= '<li class="adc-chart__key adc-chart__key--' . ( 0 === $i ? 'line' : 'bar' ) . '">' . esc_html( $name ) . '</li>';
		}
		// Single-series charts: the one key describes the line.

		$summary = (string) ( $chart['summary'] ?? '' );

		return '<figure class="adc-chart" id="' . esc_attr( $id ) . '">'
			. '<figcaption class="adc-chart__caption" id="' . esc_attr( $id ) . '-cap">' . esc_html( $caption )
			. ( '' !== $summary ? ' <span class="adc-meta">' . wp_kses_post( $summary ) . '</span>' : '' )
			. '</figcaption>'
			. '<div class="adc-chart__frame">'
			. $axis( (array) ( $chart['grid'] ?? array() ), 'left' )
			. '<div class="adc-chart__plot"><svg class="adc-chart__svg" viewBox="' . esc_attr( (string) ( $chart['view_box'] ?? '0 0 760 220' ) ) . '" preserveAspectRatio="none" role="img" aria-labelledby="' . esc_attr( $id ) . '-cap" focusable="false">' . $svg . '</svg></div>'
			. $axis( (array) ( $chart['right_axis'] ?? array() ), 'right' )
			. '<div class="adc-chart__x" aria-hidden="true">' . $x . '</div>'
			. '</div>'
			. ( '' !== $keys ? '<ul class="adc-chart__legend" role="list">' . $keys . '</ul>' : '' )
			. '</figure>';
	}

	/**
	 * The chart's equivalent table (every chart ships with its data).
	 *
	 * @param array<string,mixed> $chart Chart payload.
	 * @return string
	 */
	private function chart_table( array $chart ): string {
		$combo = 'combo' === (string) ( $chart['kind'] ?? '' );
		$below = esc_html__( 'sub pragă', 'adc-marketing' );
		$rows  = array();

		foreach ( (array) ( $chart['rows'] ?? array() ) as $row ) {
			$date = esc_html( (string) ( $row['label'] ?? $row['date'] ?? '' ) );
			if ( $combo ) {
				$rows[] = array(
					$date,
					! empty( $row['small'] ) ? $below : esc_html( (string) ( $row['orders'] ?? '' ) ),
					wp_kses_post( (string) ( $row['money'] ?? '' ) ),
				);
			} else {
				$rows[] = array(
					$date,
					! empty( $row['suppressed'] ) ? $below : esc_html( (string) ( $row['value'] ?? '' ) ),
				);
			}
		}

		$columns = $combo
			? array(
				array( 'label' => __( 'Data', 'adc-marketing' ) ),
				array( 'label' => __( 'Comenzi plătite', 'adc-marketing' ), 'num' => true ),
				array( 'label' => __( 'Venit brut', 'adc-marketing' ), 'num' => true ),
			)
			: array(
				array( 'label' => __( 'Data', 'adc-marketing' ) ),
				array( 'label' => __( 'Cereri estimate', 'adc-marketing' ), 'num' => true ),
			);

		/* translators: %d: number of days. */
		$count = sprintf( _n( '%d zi', '%d zile', count( $rows ), 'adc-marketing' ), count( $rows ) );

		return $this->disclosure(
			esc_html__( 'Datele graficului (tabel)', 'adc-marketing' ) . ' <span class="adc-disclosure__count">' . esc_html( $count ) . '</span>',
			'<div class="adc-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Tabel de date pe zile, derulabil', 'adc-marketing' ) . '">' . ADC_Admin_UI::table( $columns, $rows ) . '</div>',
			true
		);
	}

	/**
	 * Breakdowns: channels, pages, products and the order-status snapshot.
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return string
	 */
	private function breakdowns_section( array $v ): string {
		if ( empty( $v['reports_ready'] ) || ( empty( $v['traffic'] ) && empty( $v['commerce'] ) ) ) {
			return '';
		}

		$blocks = array();
		if ( ! empty( $v['traffic'] ) ) {
			$blocks[] = '<div class="adc-grid-2">'
				. $this->ranking( $v, (array) $v['channels'], 'channels', __( 'Canale de proveniență (orientativ)', 'adc-marketing' ), __( 'Cereri estimate', 'adc-marketing' ), false, 'est', __( 'Export CSV: canale', 'adc-marketing' ) )
				. $this->ranking( $v, (array) $v['pages'], 'pages', __( 'Top pagini', 'adc-marketing' ), __( 'Cereri estimate', 'adc-marketing' ), false, 'est', __( 'Export CSV: pagini', 'adc-marketing' ) )
				. '</div>';
		}

		if ( ! empty( $v['commerce'] ) ) {
			$status_block = '';
			$statuses     = (array) $v['statuses'];
			if ( array() !== $statuses ) {
				$rows = array();
				foreach ( $statuses as $status ) {
					$rows[] = array(
						esc_html( (string) ( $status['label'] ?? $status['status'] ?? '' ) ) . ( ! empty( $status['paid'] ) ? ' ' . ADC_Admin_UI::state( __( 'plătită', 'adc-marketing' ), 'on' ) : '' ),
						esc_html( number_format_i18n( (float) ( $status['count'] ?? 0 ), 0 ) ),
					);
				}
				$status_block = $this->block(
					__( 'Comenzi pe stare (instantaneu)', 'adc-marketing' ),
					ADC_Admin_UI::table(
						array(
							array( 'label' => __( 'Stare', 'adc-marketing' ) ),
							array( 'label' => __( 'Comenzi', 'adc-marketing' ), 'num' => true ),
						),
						$rows
					) . '<p class="adc-meta">' . esc_html__( 'Numărul curent pe stare se citește direct din comenzi și nu face parte din agregatele pe zile.', 'adc-marketing' ) . '</p>',
					'',
					'statuses'
				);
			}

			$blocks[] = '<div class="adc-grid-2">'
				. $this->ranking( $v, (array) $v['products'], 'products', __( 'Top produse', 'adc-marketing' ), __( 'Bucăți', 'adc-marketing' ), true, 'fin', __( 'Export CSV: produse', 'adc-marketing' ) )
				. $status_block
				. '</div>';
		}

		return $this->panel(
			'adc-an-breakdown-h',
			__( 'Defalcări și topuri', 'adc-marketing' ),
			'<div class="adc-stack adc-stack--tight">' . implode( '', $blocks ) . '</div>',
			__( 'Detaliile pe surse: liste ordonate, fiecare cu exportul ei.', 'adc-marketing' )
		);
	}

	/**
	 * One ranked list: label + measure + relative meter (+ money).
	 *
	 * @param array<string,mixed> $v            Stats view.
	 * @param array<string,mixed> $list         Ranked payload.
	 * @param string              $id           DOM id / export slot.
	 * @param string              $title        Block title.
	 * @param string              $col_label    Measure column heading.
	 * @param bool                $money        Show the money column.
	 * @param string              $unit         'est' | 'fin'.
	 * @param string              $export_label Distinct CSV link text.
	 * @return string
	 */
	private function ranking( array $v, array $list, string $id, string $title, string $col_label, bool $money, string $unit, string $export_label ): string {
		$rows = array();
		foreach ( (array) ( $list['rows'] ?? array() ) as $row ) {
			$pct   = max( 0, min( 100, (int) ( $row['pct'] ?? 0 ) ) );
			$cells = array(
				esc_html( (string) ( $row['label'] ?? '' ) ),
				esc_html( number_format_i18n( (float) ( $row['value'] ?? 0 ), 0 ) ),
				'<meter class="adc-meter" min="0" max="100" value="' . esc_attr( (string) $pct ) . '" aria-hidden="true"></meter>',
			);
			if ( $money ) {
				$cells[] = wp_kses_post( (string) ( $row['money'] ?? '' ) );
			}
			$rows[] = $cells;
		}

		$columns = array(
			array( 'label' => __( 'Element', 'adc-marketing' ) ),
			array( 'label' => $col_label, 'num' => true ),
			array( 'label' => __( 'Reprezentare grafică relativă', 'adc-marketing' ), 'sr_only' => true ),
		);
		if ( $money ) {
			$columns[] = array( 'label' => __( 'Valoare (fără taxă)', 'adc-marketing' ), 'num' => true );
		}

		if ( array() === $rows ) {
			$body = '<p class="adc-meta">' . esc_html__( 'Fără celule deasupra pragului de confidențialitate pentru acest interval.', 'adc-marketing' ) . '</p>';
		} else {
			$table = ADC_Admin_UI::table( $columns, $rows );
			if ( count( $rows ) > self::RANK_COLLAPSE ) {
				/* translators: %d: number of rows. */
				$count = sprintf( _n( '%d rând', '%d rânduri', count( $rows ), 'adc-marketing' ), count( $rows ) );
				$table = $this->disclosure(
					esc_html__( 'Clasamentul complet', 'adc-marketing' ) . ' <span class="adc-disclosure__count">' . esc_html( $count ) . '</span>',
					'<div class="adc-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Clasament, tabel derulabil', 'adc-marketing' ) . '">' . $table . '</div>',
					false
				);
			}
			$body = $table;
		}

		$hidden = (int) ( $list['hidden'] ?? 0 );
		if ( $hidden > 0 ) {
			/* translators: %d: number of hidden cells. */
			$body .= '<p class="adc-meta">' . esc_html( sprintf( __( '%d rânduri sub prag au fost ascunse.', 'adc-marketing' ), $hidden ) ) . '</p>';
		}

		return $this->block( $title, $body, $this->provenance( $unit ) . $this->export_link( $v, $id, $export_label ), $id );
	}

	/**
	 * Data verification: reconciliation table (row-bound warnings) + interactions.
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return string
	 */
	private function verification_section( array $v ): string {
		if ( empty( $v['reports_ready'] ) ) {
			return '';
		}

		$recon    = (array) $v['reconciliation'];
		$rows_raw = (array) ( $recon['rows'] ?? array() );
		$currency = (string) $v['currency'];
		$blocks   = array();
		$help     = $this->help_disclosure( 'reconciliation', __( 'Recalculare (agregate vs. comenzi)', 'adc-marketing' ) );

		if ( array() !== $rows_raw ) {
			$rows   = array();
			$notify = false;
			foreach ( $rows_raw as $row ) {
				$label = (string) ( $row['label'] ?? '' );
				$head  = esc_html( $label );
				if ( '' !== (string) ( $row['date'] ?? '' ) ) {
					$head .= ' <span class="adc-meta">' . esc_html( (string) $row['date'] ) . '</span>';
				}
				if ( ! empty( $row['notify'] ) ) {
					$notify = true;
					/* translators: %s: metric label. */
					$head .= '<p class="adc-field__error">' . esc_html( sprintf( __( 'Diferență de recalculare pentru „%s”: agregatul nu corespunde cu totalul direct din comenzi. Verificați manual.', 'adc-marketing' ), $label ) ) . '</p>';
				}
				$value = ( ! empty( $row['show'] ) && '' !== $currency && function_exists( 'wc_price' ) )
					? wp_kses_post( wc_price( (float) $row['diff'], array( 'currency' => $currency ) ) )
					: esc_html( number_format_i18n( (float) ( $row['diff'] ?? 0 ), 2 ) );
				$rows[] = array( $head, $value );
			}

			/* translators: %d: number of rows. */
			$count    = sprintf( _n( '%d rând', '%d rânduri', count( $rows ), 'adc-marketing' ), count( $rows ) );
			$blocks[] = $this->block(
				__( 'Recalculare (agregate vs. comenzi)', 'adc-marketing' ),
				$this->disclosure(
					esc_html__( 'Detaliile recalculării (tabel)', 'adc-marketing' ) . ' <span class="adc-disclosure__count">' . esc_html( $count ) . '</span>',
					'<div class="adc-scroll" tabindex="0" role="region" aria-label="' . esc_attr__( 'Tabel de recalculare, derulabil', 'adc-marketing' ) . '">'
					. ADC_Admin_UI::table(
						array(
							array( 'label' => __( 'Metric', 'adc-marketing' ) ),
							array( 'label' => __( 'Diferență', 'adc-marketing' ), 'num' => true ),
						),
						$rows
					) . '</div>',
					$notify
				) . $help,
				'',
				'reconciliation'
			);
		} elseif ( ! empty( $recon['reason'] ) ) {
			$blocks[] = $this->block( __( 'Recalculare (agregate vs. comenzi)', 'adc-marketing' ), '<p class="adc-meta">' . esc_html( (string) $recon['reason'] ) . '</p>' . $help, '', 'reconciliation' );
		}

		$cart     = $this->gate( $v, 'add_to_cart' );
		$utm      = $this->gate( $v, 'utm' );
		$blocks[] = $this->block(
			__( 'Interacțiuni', 'adc-marketing' ),
			'<p class="adc-prose">' . esc_html( (string) $cart['reason'] ) . '</p><p class="adc-meta">' . esc_html( (string) $utm['reason'] ) . '</p>',
			ADC_Admin_UI::state( (string) $cart['text'] ),
			'interactions'
		);

		return $this->panel(
			'adc-an-check-h',
			__( 'Verificarea datelor', 'adc-marketing' ),
			'<div class="adc-grid-2">' . implode( '', $blocks ) . '</div>',
			__( 'Diferențele se raportează, nu se corectează automat.', 'adc-marketing' )
		);
	}

	/**
	 * Collection state, the two registers, warnings and the impossible metrics.
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return string
	 */
	private function collection_section( array $v ): string {
		$gate_rows = array();
		foreach ( (array) $v['gates'] as $gate ) {
			$gate_rows[] = array(
				esc_html( (string) ( $gate['label'] ?? '' ) ),
				ADC_Admin_UI::state( (string) ( $gate['text'] ?? '' ), 'on' === ( $gate['state'] ?? '' ) ? 'on' : 'off' ),
				esc_html( (string) ( $gate['reason'] ?? '' ) ),
			);
		}
		$gates = $this->block(
			__( 'Stare colectare', 'adc-marketing' ),
			ADC_Admin_UI::table(
				array(
					array( 'label' => __( 'Funcție', 'adc-marketing' ) ),
					array( 'label' => __( 'Stare', 'adc-marketing' ) ),
					array( 'label' => __( 'Motiv', 'adc-marketing' ) ),
				),
				$gate_rows
			) . $this->help_disclosure( 'gates', __( 'Stare colectare și note', 'adc-marketing' ) )
		);

		$registers = $this->block(
			__( 'Cele două registre', 'adc-marketing' ),
			'<p class="adc-prose">' . esc_html__( 'Două registre separate: cererile de pagină sunt stimate din logările serverului, iar cifrele financiare provin din comenzile WooCommerce. Ele nu se împart una la alta: acest modul nu calculează rată de conversie, vizitatori unici sau atribuire.', 'adc-marketing' ) . '</p>'
		);

		$blocks = array( '<div class="adc-grid-2">' . $gates . $registers . '</div>' );

		$general = array_values( array_filter( (array) $v['warnings'], static fn ( $w ): bool => ! is_array( $w ) || empty( $w['recon'] ) ) );
		$second  = '';
		if ( array() !== $general ) {
			$items = '';
			foreach ( $general as $warning ) {
				$tone   = is_array( $warning ) ? (string) ( $warning['tone'] ?? 'info' ) : 'info';
				$text   = is_array( $warning ) ? (string) ( $warning['text'] ?? '' ) : (string) $warning;
				$items .= '<li>' . ADC_Admin_UI::state( 'warning' === $tone ? __( 'Atenție', 'adc-marketing' ) : __( 'Info', 'adc-marketing' ), 'warning' === $tone ? 'warning' : 'off' ) . ' ' . esc_html( $text ) . '</li>';
			}
			$second .= $this->block(
				__( 'Atenționări și precizii', 'adc-marketing' ),
				$this->disclosure(
					/* translators: %d: number of warnings. */
					esc_html( sprintf( __( 'Avertismente (%d)', 'adc-marketing' ), count( $general ) ) ),
					'<ul class="adc-list" role="list">' . $items . '</ul>' . $this->help_disclosure( 'warnings', __( 'Atenționări și precizii', 'adc-marketing' ) ),
					false
				)
			);
		}

		$unavailable = (array) $v['unavailable'];
		if ( array() !== $unavailable ) {
			$rows = array();
			foreach ( $unavailable as $item ) {
				$rows[] = array(
					esc_html( (string) ( $item['label'] ?? '' ) ) . ' ' . ADC_Admin_UI::state( __( 'indisponibil', 'adc-marketing' ) ),
					esc_html( (string) ( $item['text'] ?? '' ) ),
				);
			}
			$second .= $this->block(
				__( 'Ce nu poate determina acest modul', 'adc-marketing' ),
				ADC_Admin_UI::table(
					array(
						array( 'label' => __( 'Metric', 'adc-marketing' ) ),
						array( 'label' => __( 'Motiv', 'adc-marketing' ) ),
					),
					$rows
				)
			);
		}

		if ( '' !== $second ) {
			$blocks[] = '<div class="adc-grid-2">' . $second . '</div>';
		}

		return $this->panel(
			'adc-an-status-h',
			__( 'Stare colectare și note', 'adc-marketing' ),
			'<div class="adc-stack adc-stack--tight">' . implode( '', $blocks ) . '</div>',
			__( 'Ce colectează modulul acum și ce nu poate determina din principiile lui.', 'adc-marketing' )
		);
	}

	/**
	 * Top-level section with an arbitrary body (section() only takes rows).
	 *
	 * @param string $id    Heading id.
	 * @param string $title Heading text.
	 * @param string $body  Pre-escaped body.
	 * @param string $desc  Optional description (plain text).
	 * @param string $aside Optional pre-escaped head aside (provenance, links).
	 * @return string
	 */
	private function panel( string $id, string $title, string $body, string $desc = '', string $aside = '' ): string {
		return '<section class="adc-section" aria-labelledby="' . esc_attr( $id ) . '">'
			. '<div class="adc-section__head adc-block__head">'
			. '<div><h2 class="adc-section__title" id="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</h2>'
			. ( '' !== $desc ? '<p class="adc-section__desc">' . esc_html( $desc ) . '</p>' : '' ) . '</div>'
			. ( '' !== $aside ? '<div class="adc-block__aside">' . $aside . '</div>' : '' )
			. '</div>'
			. $body
			. '</section>';
	}

	/**
	 * Sub-block inside a section: h3 title, aside (state/exports), body.
	 *
	 * @param string $title Title.
	 * @param string $body  Pre-escaped body.
	 * @param string $aside Pre-escaped aside.
	 * @param string $id    Optional anchor id (keeps the old #traffic, #orders… anchors).
	 * @return string
	 */
	private function block( string $title, string $body, string $aside = '', string $id = '' ): string {
		$hid = '' !== $id ? $id . '-h' : '';

		return '<section class="adc-block"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '" aria-labelledby="' . esc_attr( $hid ) . '"' : '' ) . '>'
			. '<div class="adc-block__head"><h3 class="adc-block__title"' . ( '' !== $hid ? ' id="' . esc_attr( $hid ) . '"' : '' ) . '>' . esc_html( $title ) . '</h3>'
			. ( '' !== $aside ? '<div class="adc-block__aside">' . $aside . '</div>' : '' ) . '</div>'
			. $body
			. '</section>';
	}

	/**
	 * Native disclosure (progressive disclosure, no JS).
	 *
	 * @param string $summary_html Pre-escaped summary.
	 * @param string $body         Pre-escaped body.
	 * @param bool   $open         Open by default.
	 * @return string
	 */
	private function disclosure( string $summary_html, string $body, bool $open ): string {
		return '<details class="adc-disclosure"' . ( $open ? ' open' : '' ) . '>'
			. '<summary class="adc-disclosure__summary">' . $summary_html . '</summary>'
			. '<div class="adc-disclosure__body">' . $body . '</div>'
			. '</details>';
	}

	/**
	 * Long help copy (previously the info-icon modal) as an inline disclosure.
	 *
	 * @param string $slot  stats_help_bodies() key.
	 * @param string $title Topic.
	 * @return string
	 */
	private function help_disclosure( string $slot, string $title ): string {
		$body = trim( (string) ( $this->stats_help_bodies()[ $slot ] ?? '' ) );
		if ( '' === $body ) {
			return '';
		}

		/* translators: %s: help topic. */
		return $this->disclosure( esc_html( sprintf( __( 'Despre: %s', 'adc-marketing' ), $title ) ), '<div class="adc-prose">' . wp_kses_post( $body ) . '</div>', false );
	}

	/**
	 * Date filter control (ADC_Admin_UI::field() has no `date` type yet), same
	 * v3 field markup; no `name`, read by admin-analytics.js.
	 *
	 * @param string $id     Control id.
	 * @param string $filter data-adc-an-filter key.
	 * @param string $label  Label.
	 * @param string $value  Y-m-d value.
	 * @param string $help   Help text.
	 * @return string
	 */
	private function date_field( string $id, string $filter, string $label, string $value, string $help ): string {
		return '<div class="adc-field">'
			. '<label class="adc-field__label" for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>'
			. '<input type="date" id="' . esc_attr( $id ) . '" class="adc-field__control" data-adc-an-filter="' . esc_attr( $filter ) . '" value="' . esc_attr( $value ) . '" aria-describedby="' . esc_attr( $id . '-help' ) . '">'
			. '<p id="' . esc_attr( $id . '-help' ) . '" class="adc-field__help">' . esc_html( $help ) . '</p>'
			. '</div>';
	}

	/**
	 * Row of GET links styled as buttons; the active one has aria-current.
	 *
	 * @param string                         $aria  Group name.
	 * @param array<int,array<string,mixed>> $links nav_rows() entries.
	 * @return string
	 */
	private function link_group( string $aria, array $links ): string {
		$out = '';
		foreach ( $links as $link ) {
			$out .= ADC_Admin_UI::button(
				(string) ( $link['label'] ?? '' ),
				'secondary',
				! empty( $link['active'] ) ? array( 'aria-current' => 'true' ) : array(),
				(string) ( $link['url'] ?? '' )
			);
		}

		return '<div class="adc-btn-group" role="group" aria-label="' . esc_attr( $aria ) . '">' . $out . '</div>';
	}

	/**
	 * CSV export link for one panel slot (only when the backend allows it).
	 *
	 * @param array<string,mixed> $v     Stats view.
	 * @param string              $slot  export_links() key.
	 * @param string              $label Distinct link text.
	 * @return string
	 */
	private function export_link( array $v, string $slot, string $label ): string {
		$url = (string) ( ( (array) $v['export_links'] )[ $slot ] ?? '' );
		if ( '' === $url ) {
			return '';
		}

		return ADC_Admin_UI::button( $label, 'ghost', array( 'aria-label' => $label . ' (' . __( 'cu filtrele și intervalul active', 'adc-marketing' ) . ')' ), $url );
	}

	/**
	 * Provenance label: which register a figure comes from.
	 *
	 * @param string $unit 'est' | 'fin'.
	 * @return string
	 */
	private function provenance( string $unit ): string {
		return ADC_Admin_UI::state( 'fin' === $unit ? __( 'Din comenzi WooCommerce', 'adc-marketing' ) : __( 'Estimativ', 'adc-marketing' ) );
	}

	/**
	 * Gate row for one feature (same fallback as the old template).
	 *
	 * @param array<string,mixed> $v       Stats view.
	 * @param string              $feature Feature key.
	 * @return array<string,mixed>
	 */
	private function gate( array $v, string $feature ): array {
		foreach ( (array) $v['gates'] as $gate ) {
			if ( (string) ( $gate['feature'] ?? '' ) === $feature ) {
				return (array) $gate;
			}
		}

		return array( 'feature' => $feature, 'label' => $feature, 'state' => 'off', 'text' => __( 'Oprit', 'adc-marketing' ), 'reason' => '' );
	}

	/**
	 * Active filters that are not visible in a link group.
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return array<int,array{label:string,value:string}>
	 */
	private function active_chips( array $v ): array {
		$filters = (array) $v['filters'];
		$range   = (array) $v['range'];
		$chips   = array();

		if ( 'custom' === (string) ( $filters['range'] ?? '' ) ) {
			$chips[] = array( 'label' => __( 'Interval personalizat', 'adc-marketing' ), 'value' => trim( (string) ( $range['from'] ?? '' ) . ' → ' . (string) ( $range['to'] ?? '' ), ' →' ) );
		}
		if ( '' !== (string) ( $filters['page_type'] ?? '' ) ) {
			$value = __( 'Tip pagină', 'adc-marketing' );
			foreach ( (array) ( $v['nav']['page_types'] ?? array() ) as $type ) {
				if ( ! empty( $type['active'] ) ) {
					$value = (string) $type['label'];
					break;
				}
			}
			$chips[] = array( 'label' => __( 'Tip pagină', 'adc-marketing' ), 'value' => $value );
		}
		if ( 10 !== (int) ( $filters['top'] ?? 10 ) ) {
			/* translators: %d: number of list rows. */
			$chips[] = array( 'label' => __( 'Lista', 'adc-marketing' ), 'value' => sprintf( __( 'Top %d', 'adc-marketing' ), (int) $filters['top'] ) );
		}
		if ( (int) ( $filters['product'] ?? 0 ) > 0 ) {
			$chips[] = array( 'label' => __( 'Produs (ID)', 'adc-marketing' ), 'value' => (string) (int) $filters['product'] );
		}

		return $chips;
	}

	/**
	 * "Interval: a → b · RON · Prag minim: 5".
	 *
	 * @param array<string,mixed> $v Stats view.
	 * @return string
	 */
	private function range_meta( array $v ): string {
		$parts = array( (string) $v['range_label'] );
		if ( '' !== (string) $v['currency'] ) {
			$parts[] = (string) $v['currency'];
		}
		/* translators: %d: minimum cell value. */
		$parts[] = sprintf( __( 'Prag minim: %d', 'adc-marketing' ), (int) $v['threshold'] );

		return implode( ' · ', $parts );
	}

	/**
	 * select options (value => label) from nav_rows() entries.
	 *
	 * @param array<int,array<string,mixed>> $rows Entries with value/label.
	 * @return array<string,string>
	 */
	private function options_of( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$out[ (string) ( $row['value'] ?? '' ) ] = (string) ( $row['label'] ?? '' );
		}

		return $out;
	}

	/**
	 * Figures keyed by label.
	 *
	 * @param array<int,array<string,mixed>> $figures kpi_figures().
	 * @return array<string,array<string,mixed>>
	 */
	private function figures_by_label( array $figures ): array {
		$out = array();
		foreach ( $figures as $figure ) {
			$out[ (string) ( $figure['label'] ?? '' ) ] = (array) $figure;
		}

		return $out;
	}

	/**
	 * Plain text of a formatted value (wc_price() HTML → "1.234,00 lei").
	 *
	 * @param string $html Formatted value.
	 * @return string
	 */
	private static function plain( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}
}

/**
 * Prezentare tab (slug `dashboard`): compact overview, read-only.
 *
 * DESIGN-v3 (docs/design/COMPONENTS.md §7): at most one notice, three KPIs from
 * local state (integrations, cached conflict report, cookie scan), the "Module"
 * and "Integrări" rows. All report statistics live in Rapoarte
 * (ADC_Admin_Tab_Analytics, ADC_Admin_Analytics_Report::render_report()); this
 * tab runs no report query.
 */
final class ADC_Admin_Tab_Dashboard implements ADC_Admin_Tab_Interface {

	use ADC_Admin_Analytics_Stats;
	use ADC_Admin_Analytics_Report;

	/** Tab slugs of channel_statuses() rows that are a feature, not an external integration. */
	private const NON_INTEGRATIONS = array( 'matching' );

	/**
	 * {@inheritDoc}
	 */
	public function slug(): string {
		return 'dashboard';
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Prezentare generală', 'adc-marketing' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function group(): string {
		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function order(): int {
		return 5;
	}

	/**
	 * Optional shell hook: this tab renders with the v3 components.
	 */
	public function uses_hub_ui(): bool {
		return true;
	}

	/**
	 * Render the compact overview.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			echo ADC_Admin_UI::notice( 'error', __( 'Acces limitat la administratori.', 'adc-marketing' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- ADC_Admin_UI escapes.
			return;
		}

		$statuses = $this->channel_statuses();

		$parts = array(
			$this->major_notice(),
			$this->overview_kpis( $statuses ),
			$this->stats_section(),
			$this->modules_section(),
			$this->integrations_section( $statuses ),
		);

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part is built from ADC_Admin_UI / escaped values.
		echo '<div class="adc-stack">' . implode( '', array_filter( $parts ) ) . '</div>';
	}

	/**
	 * Nothing to persist here: the settings live in the Analytics tab.
	 *
	 * @param array $post wp_unslash($_POST).
	 * @return array<int, array{type: string, message: string}>
	 */
	public function save( array $post ): array {
		unset( $post );

		return array();
	}

	/**
	 * Optional shell hook: a read-only tab prints no "Salvează setările" button.
	 */
	public function shows_save_button(): bool {
		return false;
	}

	/* --------------------------------------------------------------------- *
	 * Overview (DESIGN-v3 §7 Prezentare)
	 * --------------------------------------------------------------------- */

	/**
	 * At most one major notice: a verifiable blocker (Checkout Blocks on the
	 * checkout page). The missing-reports-engine notice lives in Rapoarte.
	 *
	 * @return string
	 */
	private function major_notice(): string {
		$checkout_id = $this->checkout_blocks_page();
		if ( $checkout_id <= 0 ) {
			return '';
		}

		$version = defined( 'ADC_MARKETING_VERSION' ) ? (string) ADC_MARKETING_VERSION : '';
		$edit    = (string) get_edit_post_link( $checkout_id, 'raw' );

		return ADC_Admin_UI::notice(
			'warning',
			sprintf(
				/* translators: %s: installed plugin version. */
				__( 'Checkbox-ul de marketing este disponibil doar în checkout-ul clasic în versiunea %s.', 'adc-marketing' ),
				$version
			) . ' ' . __( 'Pagina de checkout folosește blocul WooCommerce Checkout, deci bifa nu apare clienților. Nimic nu s-a schimbat în setări.', 'adc-marketing' ),
			__( 'Checkout cu blocuri detectat', 'adc-marketing' ),
			'' !== $edit ? ADC_Admin_UI::button( __( 'Editează pagina de checkout', 'adc-marketing' ), 'secondary', array(), $edit ) : ''
		);
	}

	/**
	 * Checkout page id when it renders the WooCommerce Checkout block (0 otherwise).
	 *
	 * @return int
	 */
	private function checkout_blocks_page(): int {
		if ( ! function_exists( 'wc_get_page_id' ) || ! function_exists( 'has_block' ) ) {
			return 0;
		}

		$id = (int) wc_get_page_id( 'checkout' );

		return $id > 0 && has_block( 'woocommerce/checkout', $id ) ? $id : 0;
	}

	/**
	 * Three KPIs from local state only (no report query, no network):
	 * active external integrations, tracking conflicts from the cached report,
	 * cookies awaiting classification. 0 = confirmed zero, — = not available yet.
	 *
	 * @param array<int,array<string,mixed>> $statuses channel_statuses().
	 * @return string
	 */
	private function overview_kpis( array $statuses ): string {
		$integrations = array_values(
			array_filter(
				$statuses,
				static function ( array $row ): bool {
					foreach ( self::NON_INTEGRATIONS as $slug ) {
						if ( str_ends_with( (string) ( $row['url'] ?? '' ), '&tab=' . $slug ) ) {
							return false;
						}
					}

					return true;
				}
			)
		);
		$on         = count( array_filter( $integrations, static fn ( array $row ): bool => 'on' === ( $row['state'] ?? '' ) ) );
		$incomplete = count( array_filter( $integrations, static fn ( array $row ): bool => 'incomplete' === ( $row['state'] ?? '' ) ) );

		$kpis = array(
			$this->consent_rate_kpi(),
			ADC_Admin_UI::kpi(
				__( 'Integrări externe active', 'adc-marketing' ),
				number_format_i18n( $on ),
				/* translators: %d: number of external integrations. */
				sprintf( __( 'din %d', 'adc-marketing' ), count( $integrations ) ),
				$incomplete > 0
					/* translators: %d: integrations switched on with missing settings. */
					? sprintf( _n( '%d pornită, cu configurare incompletă', '%d pornite, cu configurare incompletă', $incomplete, 'adc-marketing' ), $incomplete )
					: __( 'Pornite și cu ID-urile completate; conexiunea se verifică în tabul fiecărei integrări', 'adc-marketing' )
			),
			$this->conflicts_kpi(),
			$this->cookies_kpi(),
		);

		return $this->panel( 'adc-dash-kpis', __( 'Pe scurt', 'adc-marketing' ), ADC_Admin_UI::kpi_row( $kpis ) );
	}

	/**
	 * Consent-rate KPI: share of recorded decisions that are 'yes'. A real 0%
	 * is a confirmed zero; with no decisions yet it shows "—" (unavailable).
	 *
	 * @return string
	 */
	private function consent_rate_kpi(): string {
		$label = __( 'Rată consimțământ', 'adc-marketing' );
		$stats = $this->consent_stats();

		if ( 0 === (int) $stats['decided'] ) {
			return ADC_Admin_UI::kpi( $label, null, null, __( 'Nicio decizie înregistrată încă', 'adc-marketing' ), 'unavailable' );
		}

		$pct = (int) round( (int) $stats['yes'] / (int) $stats['decided'] * 100 );

		return ADC_Admin_UI::kpi(
			$label,
			$pct . '%',
			null,
			sprintf(
				/* translators: 1: consented count, 2: total decisions. */
				__( '%1$d din %2$d decizii · preferințe utilizatori', 'adc-marketing' ),
				number_format_i18n( (int) $stats['yes'] ),
				number_format_i18n( (int) $stats['decided'] )
			)
		);
	}

	/**
	 * Tracking conflicts from the cached Conflicte report (never scans here).
	 *
	 * @return string
	 */
	private function conflicts_kpi(): string {
		$label  = __( 'Conflicte de tracking', 'adc-marketing' );
		$report = class_exists( 'ADC_Conflict_Detector' ) ? ADC_Conflict_Detector::cached() : null;
		if ( ! is_array( $report ) ) {
			return ADC_Admin_UI::kpi( $label, null, null, __( 'Nicio scanare salvată: pornește „Rescanează” din Instrumente → Conflicte', 'adc-marketing' ), 'unavailable' );
		}

		$summary  = (array) ( $report['summary'] ?? array() );
		$conflict = (int) ( $summary[ ADC_Conflict_Detector::CONFLICT ] ?? 0 );
		$warning  = (int) ( $summary[ ADC_Conflict_Detector::WARNING ] ?? 0 );
		$when     = isset( $report['generated'] ) ? wp_date( 'j M Y, H:i', (int) $report['generated'] ) : '';

		/* translators: 1: number of warnings, 2: scan date. */
		$meta = sprintf( _n( '%1$d avertisment · scanat %2$s', '%1$d avertismente · scanat %2$s', $warning, 'adc-marketing' ), $warning, (string) $when );

		return ADC_Admin_UI::kpi( $label, number_format_i18n( $conflict ), null, $meta, $conflict > 0 ? 'error' : 'ok' );
	}

	/**
	 * Cookies detected by the scanner that still wait for a category.
	 *
	 * @return string
	 */
	private function cookies_kpi(): string {
		$label    = __( 'Cookie-uri neclasificate', 'adc-marketing' );
		$detected = class_exists( 'ADC_Cookie_Scanner' ) ? ADC_Cookie_Scanner::detected() : array();
		if ( array() === $detected ) {
			return ADC_Admin_UI::kpi( $label, null, null, __( 'Nicio cookie detectată încă: rulează scanerul din Instrumente', 'adc-marketing' ), 'unavailable' );
		}

		$new = ADC_Cookie_Scanner::unclassified_count();

		return ADC_Admin_UI::kpi(
			$label,
			number_format_i18n( $new ),
			/* translators: %d: number of detected cookies. */
			sprintf( __( 'din %d', 'adc-marketing' ), count( $detected ) ),
			__( 'Clasificarea se face în Instrumente → Scanner cookie-uri', 'adc-marketing' )
		);
	}

	/**
	 * "Module": one row per canonical top tab, with its real deep link.
	 *
	 * @return string
	 */
	private function modules_section(): string {
		if ( ! class_exists( 'ADC_Admin_Shell' ) || ! method_exists( 'ADC_Admin_Shell', 'canonical_navigation' ) ) {
			return '';
		}

		$rows = array();
		foreach ( ADC_Admin_Shell::canonical_navigation( ADC_Admin_Shell::tabs() ) as $key => $group ) {
			$first = $group['tabs'][0] ?? null;
			if ( 'overview' === $key || ! $first instanceof ADC_Admin_Tab_Interface ) {
				continue;
			}
			$label = ADC_Admin_Shell::canonical_label( (string) $key );
			$rows[] = ADC_Admin_UI::settings_row(
				$label,
				ADC_Admin_UI::button(
					__( 'Deschide', 'adc-marketing' ),
					'secondary',
					/* translators: %s: module name. */
					array( 'aria-label' => sprintf( __( 'Deschide %s', 'adc-marketing' ), $label ) ),
					$this->tab_link( $first->slug() )
				),
				ADC_Admin_Shell::page_intro( $first->slug() )
			);
		}

		return array() === $rows ? '' : ADC_Admin_UI::section( __( 'Module', 'adc-marketing' ), $rows, null, 'adc-dash-modules' );
	}

	/**
	 * "Integrări": local configuration state of each channel (no network check).
	 *
	 * @param array<int,array<string,mixed>> $statuses channel_statuses().
	 * @return string
	 */
	private function integrations_section( array $statuses ): string {
		if ( array() === $statuses ) {
			return '';
		}

		$rows = array();
		foreach ( $statuses as $row ) {
			$state = (string) ( $row['state'] ?? 'off' );
			$tone  = 'on' === $state ? 'on' : ( 'incomplete' === $state ? 'warning' : 'off' );
			$label = (string) ( $row['label'] ?? '' );
			$rows[] = ADC_Admin_UI::settings_row(
				$label,
				ADC_Admin_UI::state( (string) ( $row['text'] ?? '' ), $tone )
				. ADC_Admin_UI::button(
					__( 'Configurează', 'adc-marketing' ),
					'secondary',
					/* translators: %s: integration name. */
					array( 'aria-label' => sprintf( __( 'Configurează %s', 'adc-marketing' ), $label ) ),
					(string) ( $row['url'] ?? '' )
				)
			);
		}

		return ADC_Admin_UI::section(
			__( 'Integrări', 'adc-marketing' ),
			$rows,
			__( 'Starea din setările locale; „Activ și configurat” nu înseamnă conexiune verificată. Activarea integrării nu înlocuiește verificarea consimțământului.', 'adc-marketing' ),
			'adc-dash-integrations'
		);
	}


























	/**
	 * Deep link to a tab of the plugin page.
	 *
	 * @param string $slug Tab slug.
	 * @return string
	 */
	private function tab_link( string $slug ): string {
		return admin_url( 'admin.php?page=' . ADC_Admin_Shell::PAGE_SLUG . '&tab=' . $slug );
	}

	/* --------------------------------------------------------------------- *
	 * Quick statistics (DESIGN-v3 §7 Prezentare — graphs)
	 * --------------------------------------------------------------------- */

	/**
	 * Consent counts from user meta, cached 5 minutes so the overview stays
	 * cheap on high-volume stores. Read-only WP_User_Query aggregates (no row
	 * hydration): decided = any recorded decision, yes / email / sms = 'yes'.
	 *
	 * @return array{decided:int,yes:int,no:int,email:int,sms:int}
	 */
	private function consent_stats(): array {
		$zero = array( 'decided' => 0, 'yes' => 0, 'no' => 0, 'email' => 0, 'sms' => 0 );

		// Outside a full WordPress load (offline render tests) the user API is
		// absent: report a confirmed "no data yet" rather than fataling.
		if ( ! class_exists( 'WP_User_Query' ) ) {
			return $zero;
		}

		if ( function_exists( 'get_transient' ) ) {
			$cache = get_transient( 'adc_dash_consent_stats' );
			if ( is_array( $cache ) && isset( $cache['decided'], $cache['yes'], $cache['email'], $cache['sms'] ) ) {
				return $cache;
			}
		}

		$count = static function ( array $meta_query ): int {
			$query = new WP_User_Query(
				array(
					'fields'      => 'ID',
					'number'      => 1,
					'count_total' => true,
					'meta_query'  => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- cached aggregate count.
				)
			);

			return (int) $query->get_total();
		};

		$decided = $count( array( array( 'key' => '_adc_marketing_consent', 'compare' => 'EXISTS' ) ) );
		$yes     = $count( array( array( 'key' => '_adc_marketing_consent', 'value' => 'yes' ) ) );
		$email   = $count( array( array( 'key' => '_adc_marketing_email_consent', 'value' => 'yes' ) ) );
		$sms     = $count( array( array( 'key' => '_adc_marketing_sms_consent', 'value' => 'yes' ) ) );

		$stats = array(
			'decided' => $decided,
			'yes'     => $yes,
			'no'      => max( 0, $decided - $yes ),
			'email'   => $email,
			'sms'     => $sms,
		);

		if ( function_exists( 'set_transient' ) ) {
			$ttl = defined( 'MINUTE_IN_SECONDS' ) ? 5 * MINUTE_IN_SECONDS : 300;
			set_transient( 'adc_dash_consent_stats', $stats, $ttl );
		}

		return $stats;
	}

	/**
	 * "Statistici" panel: a consent donut + channel breakdown (always available,
	 * the plugin's own data) beside a store-activity chart (traffic line, or the
	 * orders/revenue combo when only commerce is collected). Every figure keeps
	 * its real source; nothing is estimated here.
	 *
	 * @return string
	 */
	private function stats_section(): string {
		$stats = $this->consent_stats();

		$consent_body = $this->consent_donut( $stats ) . $this->consent_breakdown( $stats );
		$consent      = $this->block(
			__( 'Consimțământ marketing', 'adc-marketing' ),
			$consent_body,
			ADC_Admin_UI::state( __( 'Din preferințele utilizatorilor', 'adc-marketing' ), 'off' ),
			'adc-dash-consent'
		);

		$activity = $this->activity_block();

		$body = '<div class="adc-grid-2">' . $consent . $activity . '</div>';

		return $this->panel(
			'adc-dash-stats',
			__( 'Statistici', 'adc-marketing' ),
			$body,
			__( 'Pe scurt, din datele colectate local. Detaliile complete sunt în Rapoarte.', 'adc-marketing' ),
			ADC_Admin_UI::button( __( 'Deschide Rapoarte', 'adc-marketing' ), 'secondary', array(), $this->tab_link( 'analytics' ) )
		);
	}

	/**
	 * Consent donut: proportion of recorded decisions that are 'yes', with the
	 * percentage in the centre and a two-entry legend. SVG geometry only; the
	 * colours come from tokens so it reads in both themes.
	 *
	 * @param array{decided:int,yes:int,no:int,email:int,sms:int} $stats Consent counts.
	 * @return string
	 */
	private function consent_donut( array $stats ): string {
		$decided = (int) $stats['decided'];
		$yes     = (int) $stats['yes'];
		$no      = (int) $stats['no'];
		$pct     = $decided > 0 ? (int) round( $yes / $decided * 100 ) : 0;

		if ( 0 === $decided ) {
			return '<div class="adc-donut-wrap">'
				. '<div class="adc-notice adc-notice--empty"><p class="adc-notice__body">'
				. esc_html__( 'Nicio decizie de consimțământ înregistrată încă. Bifa din checkout și pagina „Marketing” din contul clientului populatează aceste date.', 'adc-marketing' )
				. '</p></div></div>';
		}

		$label = sprintf(
			/* translators: 1: consented share percent, 2: consented count, 3: total decisions. */
			__( '%1$d%% consimțit (%2$d din %3$d decizii)', 'adc-marketing' ),
			$pct,
			$yes,
			$decided
		);

		$svg = '<svg class="adc-donut__svg" viewBox="0 0 42 42" aria-hidden="true" focusable="false">'
			. '<circle class="adc-donut__track" cx="21" cy="21" r="15.915" />'
			. '<circle class="adc-donut__value" cx="21" cy="21" r="15.915" stroke-dasharray="' . esc_attr( $pct . ' ' . ( 100 - $pct ) ) . '" stroke-dashoffset="25" />'
			. '</svg>';

		$figure = '<figure class="adc-donut" role="img" aria-label="' . esc_attr( $label ) . '">'
			. $svg
			. '<div class="adc-donut__center"><span class="adc-donut__pct">' . esc_html( $pct . '%' ) . '</span>'
			. '<span class="adc-donut__cap">' . esc_html__( 'consimțit', 'adc-marketing' ) . '</span></div>'
			. '</figure>';

		$legend = '<ul class="adc-donut__legend" role="list">'
			. '<li><span class="adc-donut__key adc-donut__key--yes" aria-hidden="true"></span>'
			. '<span class="adc-donut__name">' . esc_html__( 'Consimțit', 'adc-marketing' ) . '</span>'
			. '<strong>' . esc_html( number_format_i18n( $yes ) ) . '</strong></li>'
			. '<li><span class="adc-donut__key adc-donut__key--no" aria-hidden="true"></span>'
			. '<span class="adc-donut__name">' . esc_html__( 'Neconsimțit', 'adc-marketing' ) . '</span>'
			. '<strong>' . esc_html( number_format_i18n( $no ) ) . '</strong></li>'
			. '</ul>';

		return '<div class="adc-donut-wrap">' . $figure . $legend . '</div>';
	}

	/**
	 * Email / SMS preference breakdown under the donut: one meter per channel,
	 * scaled to the number of recorded decisions (never an estimate).
	 *
	 * @param array{decided:int,yes:int,no:int,email:int,sms:int} $stats Consent counts.
	 * @return string
	 */
	private function consent_breakdown( array $stats ): string {
		$decided = (int) $stats['decided'];
		if ( 0 === $decided ) {
			return '';
		}

		$rows = '';
		foreach ( array( 'email' => __( 'E-mail', 'adc-marketing' ), 'sms' => __( 'SMS', 'adc-marketing' ) ) as $key => $label ) {
			$value = (int) $stats[ $key ];
			$rows .= '<li class="adc-breakdown__row">'
				. '<div class="adc-breakdown__head"><span>' . esc_html( $label ) . '</span>'
				. '<strong>' . esc_html( number_format_i18n( $value ) ) . '</strong></div>'
				. '<meter class="adc-meter" min="0" max="' . esc_attr( (string) $decided ) . '" value="' . esc_attr( (string) $value ) . '" '
				. 'aria-label="' . esc_attr( sprintf( /* translators: 1: channel, 2: count, 3: total. */ __( '%1$s: %2$d din %3$d', 'adc-marketing' ), $label, $value, $decided ) ) . '"></meter>'
				. '</li>';
		}

		return '<div class="adc-breakdown">'
			. '<p class="adc-breakdown__title">' . esc_html__( 'Preferințe pe canal', 'adc-marketing' ) . '</p>'
			. '<ul class="adc-breakdown__list" role="list">' . $rows . '</ul>'
			. '<p class="adc-meta">' . esc_html( sprintf( /* translators: %d: total decisions. */ __( 'Din %d decizii înregistrate', 'adc-marketing' ), $decided ) ) . '</p>'
			. '</div>';
	}

	/**
	 * Store-activity block: the traffic line chart when traffic is collected,
	 * otherwise the orders/revenue combo when only commerce is collected, else
	 * an honest empty state pointing at Rapoarte. Reuses the report chart layer.
	 *
	 * @return string
	 */
	private function activity_block(): string {
		$aside = ADC_Admin_UI::state( __( 'Ultimele 30 de zile', 'adc-marketing' ), 'off' );

		if ( ! $this->reports_ready() ) {
			return $this->block(
				__( 'Activitate magazin', 'adc-marketing' ),
				'<div class="adc-notice adc-notice--empty"><p class="adc-notice__body">'
				. esc_html__( 'Modulul de rapoarte nu este disponibil. Activează colectarea din Rapoarte pentru a vedea traficul și comenzile aici.', 'adc-marketing' )
				. '</p></div>',
				$aside,
				'adc-dash-activity'
			);
		}

		$filters = $this->filters();
		$filters['range'] = '30';
		$filters['from']  = '';
		$filters['to']    = '';
		$range    = $this->range_for( $filters );
		$currency = $this->currency_for( $filters, true );

		$traffic  = ADC_Analytics_Settings::traffic_enabled() ? $this->traffic_chart( $range, $filters ) : array();
		$commerce = ADC_Analytics_Settings::commerce_enabled() ? $this->commerce_chart( $range, $currency ) : array();

		if ( array() !== $traffic ) {
			$body = $this->chart( $traffic, 'adc-dash-traffic', __( 'Cereri estimate pe zi', 'adc-marketing' ), array( __( 'Cereri estimate', 'adc-marketing' ) ) );
			$body .= $this->commerce_summary( $range, $currency );

			return $this->block( __( 'Activitate magazin', 'adc-marketing' ), $body, $aside, 'adc-dash-activity' );
		}

		if ( array() !== $commerce ) {
			$body = $this->chart( $commerce, 'adc-dash-commerce', __( 'Comenzi plătite și venit brut pe zi', 'adc-marketing' ), array( __( 'Venit brut', 'adc-marketing' ), __( 'Comenzi plătite', 'adc-marketing' ) ) );

			return $this->block( __( 'Activitate magazin', 'adc-marketing' ), $body, $aside, 'adc-dash-activity' );
		}

		return $this->block(
			__( 'Activitate magazin', 'adc-marketing' ),
			'<div class="adc-notice adc-notice--empty"><p class="adc-notice__body">'
			. esc_html__( 'Nicio dată colectată în ultimele 30 de zile. Pornește colectarea traficului sau a comenzilor din Rapoarte.', 'adc-marketing' )
			. '</p></div>',
			$aside,
			'adc-dash-activity'
		);
	}

	/**
	 * One-line commerce summary under the traffic chart (paid orders + gross
	 * revenue for the range), only when commerce actually has figures.
	 *
	 * @param array<string,string> $range    Report range.
	 * @param string               $currency Active currency.
	 * @return string
	 */
	private function commerce_summary( array $range, string $currency ): string {
		if ( ! ADC_Analytics_Settings::commerce_enabled() ) {
			return '';
		}

		$kpis    = self::normalize_kpis( $this->report_call( 'kpis', array( $range, $currency ), array() ) );
		$orders  = self::kpi( $kpis, array( 'orders_paid', 'paid_orders', 'orders' ) );
		$revenue = self::kpi( $kpis, array( 'gross_revenue', 'revenue' ) );

		if ( null === $orders && null === $revenue ) {
			return '';
		}

		$parts = array();
		if ( null !== $orders ) {
			$parts[] = sprintf( /* translators: %s: paid orders count. */ __( 'Comenzi plătite: %s', 'adc-marketing' ), number_format_i18n( $orders, 0 ) );
		}
		if ( null !== $revenue ) {
			$parts[] = sprintf( /* translators: %s: gross revenue amount. */ __( 'Venit brut: %s', 'adc-marketing' ), wp_strip_all_tags( self::money( $revenue, $currency ) ) );
		}

		return '<p class="adc-meta adc-dash-activity__summary">' . esc_html( implode( ' · ', $parts ) ) . '</p>';
	}

}
