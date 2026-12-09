<?php
/**
 * Offline render test of the migrated Prezentare tab (ADC_Admin_Tab_Dashboard::render()).
 *
 * Run: php tests/admin-dashboard-render-test.php
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 1);
define('ADC_MARKETING_VERSION', '9.9.9');
define('ADC_MARKETING_PLUGIN_URL', 'http://example.test/wp-content/plugins/adc-marketing/');
define('MINUTE_IN_SECONDS', 60);

interface ADC_Module_Interface { public static function boot(): void; }
interface ADC_Admin_Tab_Interface {
	public function slug(): string;
	public function label(): string;
	public function group(): string;
	public function order(): int;
	public function render(): void;
	public function save( array $post ): array;
}

/** Global flag: simulate a checkout page that uses the Checkout block. */
$GLOBALS['adc_test_blocks_checkout'] = false;

final class FakeBannerTab implements ADC_Admin_Tab_Interface
{
	public function slug(): string { return 'banner'; }
	public function label(): string { return 'Banner'; }
	public function group(): string { return 'cookies'; }
	public function order(): int { return 1; }
	public function render(): void {}
	public function save( array $post ): array { return array(); }
}

final class ADC_Admin_Shell
{
	public const PAGE_SLUG = 'adc-marketing';

	public static function tabs(): array { return array(); }

	public static function canonical_navigation( array $tabs ): array {
		unset( $tabs );
		return array(
			'overview' => array( 'tabs' => array( new ADC_Admin_Tab_Dashboard() ) ),
			'cookies'  => array( 'tabs' => array( new FakeBannerTab() ) ),
		);
	}

	public static function canonical_label( string $key ): string { return 'cookies' === $key ? 'Cookie-uri' : $key; }
	public static function page_intro( string $slug ): string { return 'Intro ' . $slug; }
	public static function registered_tab_slugs(): array { return array( 'dashboard', 'banner' ); }
}

final class ADC_Settings
{
	/** @var array<string,mixed> */
	public static array $values = array();

	public static function get( string $group, string $key, mixed $default = null ): mixed {
		unset( $group );
		return self::$values[ $key ] ?? $default;
	}

	public static function all( string $group ): array {
		unset( $group );
		return self::$values;
	}
}

function __( string $text, string $domain = 'default' ): string { unset( $domain ); return $text; }
function esc_html__( string $t, string $d = 'default' ): string { unset( $d ); return htmlspecialchars( $t, ENT_QUOTES ); }
function esc_attr__( string $t, string $d = 'default' ): string { unset( $d ); return htmlspecialchars( $t, ENT_QUOTES ); }
function esc_html_e( string $t, string $d = 'default' ): void { unset( $d ); echo htmlspecialchars( $t, ENT_QUOTES ); }
function esc_attr_e( string $t, string $d = 'default' ): void { unset( $d ); echo htmlspecialchars( $t, ENT_QUOTES ); }
function esc_html( mixed $t ): string { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( mixed $t ): string { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url( mixed $t ): string { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function wp_kses_post( mixed $t ): string { return (string) $t; }
function wp_strip_all_tags( string $t ): string { return trim( strip_tags( $t ) ); }
function _n( string $single, string $plural, int $n, string $d = 'default' ): string { unset( $d ); return 1 === $n ? $single : $plural; }
function selected( mixed $a, mixed $b = true, bool $echo = true ): string { $r = (string) $a === (string) $b ? ' selected="selected"' : ''; if ( $echo ) { echo $r; } return $r; }
function checked( mixed $a, mixed $b = true, bool $echo = true ): string { $r = (string) $a === (string) $b ? ' checked="checked"' : ''; if ( $echo ) { echo $r; } return $r; }
function current_user_can( string $cap ): bool { unset( $cap ); return true; }
function get_edit_post_link( int $id, string $ctx = 'display' ): string { unset( $ctx ); return 'http://example.test/wp-admin/post.php?post=' . $id . '&action=edit'; }
function has_block( string $block, int $id ): bool { unset( $block, $id ); return (bool) $GLOBALS['adc_test_blocks_checkout']; }
function wc_get_page_id( string $page ): int { unset( $page ); return $GLOBALS['adc_test_blocks_checkout'] ? 42 : 0; }
function wp_style_is( string $h, string $l = 'enqueued' ): bool { unset( $h, $l ); return true; }
function wp_script_is( string $h, string $l = 'enqueued' ): bool { unset( $h, $l ); return true; }
function wp_enqueue_style( string $h ): void { unset( $h ); }
function wp_enqueue_script( string $h ): void { unset( $h ); }
function wp_register_style( string $h, string $s = '', array $d = array(), mixed $v = null ): bool { unset( $h, $s, $d, $v ); return true; }
function wp_register_script( string $h, string $s = '', array $d = array(), mixed $v = null, mixed $a = array() ): bool { unset( $h, $s, $d, $v, $a ); return true; }
function plugin_dir_url( string $f ): string { unset( $f ); return 'http://example.test/wp-content/plugins/adc-marketing/'; }
function number_format_i18n( float|int $v, int $decimals = 0 ): string { return number_format( (float) $v, $decimals, '.', '' ); }
function current_time( string $format ): string { return '2024-05-10' === $format ? '2024-05-10' : gmdate( $format, 1715294400 ); }
function wp_date( string $format, ?int $ts = null, ?DateTimeZone $tz = null ): string {
	$date = new DateTimeImmutable( '@' . ( $ts ?? 1715294400 ) );
	return $date->setTimezone( $tz ?? new DateTimeZone( 'Europe/Bucharest' ) )->format( $format );
}
function sanitize_key( string $key ): string { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $key ) ); }
function absint( mixed $value ): int { return abs( (int) $value ); }
function wp_unslash( mixed $value ): mixed { return $value; }
function admin_url( string $path = '' ): string { return 'http://example.test/wp-admin/' . $path; }
function add_query_arg( array $args, string $url ): string {
	$sep = str_contains( $url, '?' ) ? '&' : '?';
	return $url . $sep . http_build_query( $args );
}
function wp_nonce_url( string $url, string $action ): string { unset( $action ); return $url . '&_wpnonce=testnonce'; }
function get_woocommerce_currency(): string { return 'RON'; }
function sanitize_text_field( mixed $value ): string { return trim( strip_tags( (string) $value ) ); }

// Real analytics settings (fail-closed gates).
require_once __DIR__ . '/../includes/analytics/class-adc-analytics-settings.php';

/* ---------------------------------------------------------------------------
 * Fake Reports façade: exact envelope shapes, argument recording
 * ------------------------------------------------------------------------- */

final class FakeReportsLog
{
	/** @var array<string,array<int,mixed>> */
	public static array $calls = array();

	public static function record( string $method, array $args ): void {
		self::$calls[ $method ][] = $args;
	}

	/** @return array<int,mixed>|null */
	public static function last( string $method ): ?array {
		return self::$calls[ $method ][ count( self::$calls[ $method ] ) - 1 ] ?? null;
	}
}

final class ADC_Analytics_Reports
{
	public const TRAFFIC_ENVELOPE = array(
		'available' => true,
		'reason'    => '',
		'rows'      => array(
			array( 'date' => '2024-05-08', 'views' => 120, 'suppressed' => false ),
			// Suppressed day: Reports nulls the value keys and flags the row.
			array( 'date' => '2024-05-09', 'views' => null, 'suppressed' => true ),
			array( 'date' => '2024-05-10', 'views' => 250, 'suppressed' => false ),
		),
		'suppressed_count' => 1,
		'complementary'    => false,
		'views_total'      => 370,
	);

	public const COMMERCE_ENVELOPE = array(
		'available'      => true,
		'reason'         => '',
		'currency'       => 'RON',
		'currency_valid' => true,
		'rows'           => array(
			array(
				'date' => '2024-05-08', 'orders_created' => 9, 'orders_paid' => 6,
				'gross_revenue' => 600.5, 'refunds' => 10.0, 'net_revenue' => 590.5, 'suppressed' => false,
			),
			// Complementary-suppressed day: nulls across the board.
			array(
				'date' => '2024-05-09', 'orders_created' => null, 'orders_paid' => null,
				'gross_revenue' => null, 'refunds' => null, 'net_revenue' => null, 'suppressed' => true,
			),
			array(
				'date' => '2024-05-10', 'orders_created' => 4, 'orders_paid' => 3,
				'gross_revenue' => 300.25, 'refunds' => 0.0, 'net_revenue' => 300.25, 'suppressed' => false,
			),
		),
		'totals' => array(),
	);

	public const CHANNELS_ENVELOPE = array(
		'available' => true,
		'reason'    => '',
		'rows'      => array(
			// Value 2 WITHOUT the flag: the backend decided it is publishable —
			// the UI must never re-suppress it with its own local threshold.
			array( 'channel' => 'referral', 'label' => 'Trimis de alt site', 'views' => 2, 'share' => 0.005, 'suppressed' => false ),
			// Complementary-suppressed row: flagged, values nulled.
			array( 'channel' => 'internal', 'label' => 'Intern', 'views' => null, 'share' => null, 'suppressed' => true ),
			array( 'channel' => 'search', 'label' => 'Căutare', 'views' => 368, 'share' => 0.995, 'suppressed' => false ),
		),
	);

	public const PRODUCTS_ENVELOPE = array(
		'available' => true,
		'reason'    => '',
		'rows'      => array(
			array(
				'product_id' => 77, 'label' => 'Produs existent', 'units' => 14, 'net' => 420.0,
				'tax' => 88.2, 'refund_units' => 1, 'refund_net' => 30.0, 'suppressed' => false,
			),
			array(
				'product_id' => 91, 'label' => '', 'units' => null, 'net' => null,
				'tax' => null, 'refund_units' => null, 'refund_net' => null, 'suppressed' => true,
			),
		),
	);

	public static function range( string $preset, string $from = '', string $to = '' ): array {
		FakeReportsLog::record( 'range', array( $preset, $from, $to ) );
		return array( 'from' => '2024-04-11', 'to' => '2024-05-10', 'prev_from' => '2024-03-12', 'prev_to' => '2024-04-10', 'days' => 30 );
	}

	public static function kpis( array $range, string $currency, array $filters = array() ): array {
		FakeReportsLog::record( 'kpis', array( $range, $currency, $filters ) );
		return array(
			'orders_paid' => 9, 'orders_created' => 13, 'gross_revenue' => 900.75,
			'net_revenue' => 890.75, 'refunds' => 10.0, 'tax' => 100.0, 'shipping' => 5.0,
			'discounts' => 2.0, 'aov' => 100.08, 'traffic_views' => null, 'small_sample' => false,
		);
	}

	public static function traffic_series( array $range, array $filters = array() ): array {
		FakeReportsLog::record( 'traffic_series', array( $range, $filters ) );
		return self::TRAFFIC_ENVELOPE;
	}

	public static function top_pages( array $range, array $filters = array(), int $limit = 20 ): array {
		FakeReportsLog::record( 'top_pages', array( $range, $filters, $limit ) );
		return array(
			'available' => true,
			'reason'    => '',
			'rows'      => array(
				array( 'page_type' => 'product', 'object_id' => 77, 'label' => 'product:77', 'views' => 210, 'suppressed' => false ),
				array( 'page_type' => 'home', 'object_id' => 0, 'label' => 'home:0', 'views' => 160, 'suppressed' => false ),
			),
		);
	}

	public static function channel_distribution( array $range, array $filters = array() ): array {
		FakeReportsLog::record( 'channel_distribution', array( $range, $filters ) );
		return self::CHANNELS_ENVELOPE;
	}

	public static function commerce_series( array $range, string $currency ): array {
		FakeReportsLog::record( 'commerce_series', array( $range, $currency ) );
		return self::COMMERCE_ENVELOPE;
	}

	public static function top_products( array $range, string $currency, int $limit = 20, array $filters = array() ): array {
		FakeReportsLog::record( 'top_products', array( $range, $currency, $limit, $filters ) );
		return self::PRODUCTS_ENVELOPE;
	}

	public static function current_order_counts(): array {
		FakeReportsLog::record( 'current_order_counts', array() );
		return array(
			'available' => true,
			'reason'    => '',
			'counts'    => array( 'processing' => 4, 'completed' => 5, 'pending' => 1 ),
			'total'     => 10,
			'statuses'  => array( 'processing', 'completed', 'pending' ),
		);
	}

	public static function reconciliation( array $range, string $currency ): array {
		FakeReportsLog::record( 'reconciliation', array( $range, $currency ) );
		return array(
			'available' => true,
			'reason'    => '',
			'days'      => array(
				array( 'date' => '2024-05-08', 'diff' => array( 'order_total' => 0.5, 'orders_paid' => 0.0 ), 'warn' => true ),
			),
			'max_diff'  => 0.5,
			'warn'      => true,
		);
	}

	public static function available_currencies(): array {
		FakeReportsLog::record( 'available_currencies', array() );
		return array( 'available' => true, 'reason' => '', 'base' => 'RON', 'currencies' => array( 'RON', 'EUR' ), 'partial' => true );
	}

	public static function warnings( array $range ): array {
		FakeReportsLog::record( 'warnings', array( $range ) );
		return array(
			array( 'code' => 'cache', 'severity' => 'info', 'text' => 'Avertisment din backend.' ),
		);
	}
}

final class ADC_Analytics_Csv
{
	public const NONCE = 'adc_analytics_export_nonce';
	public const ACTION = 'adc_analytics_export';

	/** @return string[] */
	public static function allowed_reports(): array {
		return array( 'kpis', 'traffic_series', 'top_pages', 'channel_distribution', 'commerce_series', 'top_products', 'current_counts', 'reconciliation' );
	}

	public static function export_url( string $report, array $args = array() ): string {
		FakeReportsLog::record( 'export_url', array( $report, $args ) );
		$query = array( 'action' => self::ACTION, 'report' => $report );
		foreach ( array( 'from', 'to', 'currency', 'page_type', 'channel', 'product_id', 'preset' ) as $key ) {
			if ( isset( $args[ $key ] ) && '' !== $args[ $key ] && 0 !== $args[ $key ] ) {
				$query[ $key ] = (string) $args[ $key ];
			}
		}
		return wp_nonce_url( add_query_arg( $query, admin_url( 'admin-post.php' ) ), self::NONCE );
	}
}

/* ---------------------------------------------------------------------------
 * Stubs for the settings half and the dashboard KPIs
 * ------------------------------------------------------------------------- */

final class ADC_Product_Stats
{
	public static function privacy_policy_text(): string { return 'Text confidențialitate.'; }
}

final class ADC_Template
{
	public static function render( string $tpl, array $args = array(), bool $echo = true ): string {
		unset( $tpl, $args, $echo );
		return '<div class="adc-an" data-adc-analytics><p>stats</p></div>' . "\n" . '<hr class="adc-an-rule" />' . "\n"
			. '<div class="adc-box adc-box--light" id="adc-an-settings-commerce"><input name="analytics[enabled_commerce]" type="checkbox"></div>';
	}
}

/** Per-run controls for the dashboard KPI stubs. */
$GLOBALS['adc_test_conflict_report'] = null;
$GLOBALS['adc_test_cookies']         = array();
$GLOBALS['adc_test_cookies_new']     = 0;

final class ADC_Conflict_Detector
{
	public const CONFLICT = 'conflict';
	public const WARNING  = 'warning';

	public static function cached(): ?array { return $GLOBALS['adc_test_conflict_report']; }
}

final class ADC_Cookie_Scanner
{
	public static function detected(): array { return $GLOBALS['adc_test_cookies']; }
	public static function unclassified_count(): int { return (int) $GLOBALS['adc_test_cookies_new']; }
}

/**
 * Consent counts for the overview donut + KPI. The WP_User_Query stub maps the
 * meta_query key/value to these totals so the dashboard renders real figures.
 */
$GLOBALS['adc_test_consent_counts'] = array( 'decided' => 10, 'yes' => 6, 'email' => 5, 'sms' => 4 );

function get_transient( string $key ): mixed { unset( $key ); return false; }
function set_transient( string $key, mixed $value, int $ttl ): bool { unset( $key, $value, $ttl ); return true; }

final class WP_User_Query
{
	/** @var array<string,mixed> */
	public array $query_vars;

	/** @param array<string,mixed> $args Query args. */
	public function __construct( array $args ) { $this->query_vars = $args; }

	public function get_total(): int {
		$clause = $this->query_vars['meta_query'][0] ?? array();
		$key    = (string) ( $clause['key'] ?? '' );
		$counts = $GLOBALS['adc_test_consent_counts'];

		return match ( $key ) {
			'_adc_marketing_consent'       => isset( $clause['value'] ) && 'yes' === $clause['value'] ? (int) $counts['yes'] : (int) $counts['decided'],
			'_adc_marketing_email_consent' => (int) $counts['email'],
			'_adc_marketing_sms_consent'   => (int) $counts['sms'],
			default                        => 0,
		};
	}
}

/* ---------------------------------------------------------------------------
 * Real UI helpers + real tabs
 * ------------------------------------------------------------------------- */

require_once __DIR__ . '/../includes/admin/class-adc-admin-ui.php';
require_once __DIR__ . '/../includes/admin/class-adc-admin-tab-dashboard.php';
require_once __DIR__ . '/../includes/admin/class-adc-admin-tab-analytics.php';

$failures = 0;
function check( bool $condition, string $message ): void {
	global $failures;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: $message\n" );
		++$failures;
	}
}

// Gates ON for commerce + traffic. Integration keys (enabled/gtm_enabled/...) stay
// unset, so the integrations count is a confirmed zero.
ADC_Settings::$values = array(
	'enabled_commerce' => true,
	'commerce_ack'     => true,
	'enabled_traffic'  => true,
	'traffic_ack'      => true,
);
check( ADC_Analytics_Settings::commerce_enabled() && ADC_Analytics_Settings::traffic_enabled(), 'harness: analytics gates are on' );

function render_tab( ADC_Admin_Tab_Interface $tab ): string {
	ob_start();
	$tab->render();
	return (string) ob_get_clean();
}

/** Extract one <li class="adc-stat..."> item by its label. */
function stat_item( string $html, string $label ): string {
	return preg_match( '/<li class="adc-stat[^"]*">(?:(?!<\/li>).)*?' . preg_quote( $label, '/' ) . '.*?<\/li>/s', $html, $m ) ? $m[0] : '';
}

/* ===========================================================================
 * DASHBOARD (Prezentare)
 * ========================================================================= */

$dash = new ADC_Admin_Tab_Dashboard();
FakeReportsLog::$calls = array();
$dout = render_tab( $dash );

check( true === $dash->uses_hub_ui(), 'D1: dashboard uses_hub_ui() is true' );
check( false === $dash->shows_save_button(), 'D1: dashboard shows_save_button() is false' );
foreach ( array( 'Pe scurt', 'Statistici', 'Module', 'Integrări' ) as $title ) {
	check( str_contains( $dout, $title ), "D1: dashboard section \"$title\" present" );
}
$dstats = substr_count( $dout, '<li class="adc-stat' );
check( 4 === $dstats, "D1: dashboard has exactly 4 adc-stat items (got $dstats)" );
$integrations = stat_item( $dout, 'Integrări externe active' );
check( '' !== $integrations && (bool) preg_match( '/adc-stat__value">0</', $integrations ) && ! str_contains( $integrations, 'adc-stat--unavailable' ), 'D1: "Integrări externe active" has value 0 (confirmed zero, not unavailable)' );
$consent_rate = stat_item( $dout, 'Rată consimțământ' );
check( '' !== $consent_rate && str_contains( $consent_rate, '60%' ), 'D1: consent-rate KPI shows 60% (6 of 10)' );
check( str_contains( $dout, 'adc-donut' ) && str_contains( $dout, 'Consimțământ marketing' ), 'D1: consent donut block present' );
check( str_contains( $dout, 'adc-chart' ), 'D1: store-activity chart present (traffic collected)' );
check( substr_count( $dout, 'adc-notice' ) <= 1, 'D1: at most one adc-notice in the main run' );
check( ! str_contains( $dout, 'adc-notice--warning' ), 'D1: no warning notice in the main run' );

// D2. Compact stats only: the full report machinery stays in Rapoarte.
foreach ( array( 'data-adc-analytics', 'adc-an-apply', 'data-adc-an-filter', 'admin-post.php?action=adc_analytics_export', 'Filtre raport', 'Tendințe pe zile', 'Defalcări și topuri', 'Verificarea datelor', '<table' ) as $needle ) {
	check( ! str_contains( html_entity_decode( $dout, ENT_QUOTES ), $needle ), "D2: dashboard has no \"$needle\"" );
}
check( isset( FakeReportsLog::$calls['traffic_series'] ) && 1 === count( FakeReportsLog::$calls['traffic_series'] ), 'D2: dashboard ran exactly one traffic_series() query for the activity chart' );
check( isset( FakeReportsLog::$calls['kpis'] ) && 1 === count( FakeReportsLog::$calls['kpis'] ), 'D2: dashboard ran exactly one kpis() query for the commerce summary' );

// D3. Checkout-Blocks warning.
$GLOBALS['adc_test_blocks_checkout'] = true;
$blocks = render_tab( $dash );
$GLOBALS['adc_test_blocks_checkout'] = false;
check( 1 === substr_count( $blocks, 'class="adc-notice adc-notice--warning"' ), 'D3: exactly one warning notice with blocks checkout (got ' . substr_count( $blocks, 'class="adc-notice adc-notice--warning"' ) . ')' );
check( str_contains( $blocks, 'Checkbox-ul de marketing este disponibil doar în checkout-ul clasic în versiunea ' . ADC_MARKETING_VERSION ), 'D3: warning names the plugin version' );

// D4. Conflict / cookie KPI variants.
$GLOBALS['adc_test_conflict_report'] = null;
$GLOBALS['adc_test_cookies']         = array();
$unavail = render_tab( $dash );
foreach ( array( 'Conflicte de tracking', 'Cookie-uri neclasificate' ) as $label ) {
	$item = stat_item( $unavail, $label );
	check( '' !== $item && str_contains( $item, 'adc-stat--unavailable' ) && str_contains( $item, 'adc-stat__value">-' ), "D4: \"$label\" is unavailable with a hyphen value when no data" );
}

$GLOBALS['adc_test_conflict_report'] = array( 'findings' => array(), 'summary' => array( 'conflict' => 0, 'warning' => 2 ), 'generated' => 1715294400 );
$GLOBALS['adc_test_cookies']         = array( array( 'name' => 'a' ), array( 'name' => 'b' ), array( 'name' => 'c' ) );
$GLOBALS['adc_test_cookies_new']     = 0;
$known    = render_tab( $dash );
$conflict = stat_item( $known, 'Conflicte de tracking' );
check( '' !== $conflict && (bool) preg_match( '/adc-stat__value">0</', $conflict ) && ! str_contains( $conflict, 'adc-stat--unavailable' ), 'D4: conflict KPI shows plain 0' );
$cookie = stat_item( $known, 'Cookie-uri neclasificate' );
check( '' !== $cookie && (bool) preg_match( '/adc-stat__value">0</', $cookie ) && ! str_contains( $cookie, 'adc-stat--unavailable' ), 'D4: cookie KPI shows plain 0' );
check( str_contains( $cookie, 'din 3' ), 'D4: cookie KPI unit is "din 3"' );
check( 4 === substr_count( $known, '<li class="adc-stat' ), 'D4: still exactly 4 KPIs' );
$GLOBALS['adc_test_conflict_report'] = null;
$GLOBALS['adc_test_cookies']         = array();

/* ===========================================================================
 * ANALYTICS (Rapoarte)
 * ========================================================================= */

$tab = new ADC_Admin_Tab_Analytics();
$out = render_tab( $tab );

check( 'Rapoarte' === $tab->label(), 'A1: label() is Rapoarte' );
check( true === $tab->uses_hub_ui(), 'A1: analytics uses_hub_ui() is true' );
check( ! method_exists( $tab, 'shows_save_button' ) || true === $tab->shows_save_button(), 'A1: analytics shows the save button' );

// Split report / settings zone.
$settings_pos = strpos( $out, '<details class="adc-disclosure" id="adc-an-settings"' );
check( false !== $settings_pos, 'A2: settings disclosure present' );
$settings_pos = (int) $settings_pos;
$report_part  = substr( $out, 0, $settings_pos );
$settings_part = substr( $out, $settings_pos );
$outside      = $report_part; // Everything outside the legacy settings zone.

// 2. Analytics wrapper + apply button + dirty hint.
check( str_contains( $out, 'data-adc-analytics' ), '2: data-adc-analytics wrapper present' );
check( str_contains( $out, 'id="adc-an-apply"' ), '2: id="adc-an-apply" present' );
check( str_contains( $out, 'adc-an-dirty-hint' ), '2: adc-an-dirty-hint present' );

// 3. Filter controls present, without a name attribute.
foreach ( array( 'page_type', 'top', 'from', 'to', 'product' ) as $filter ) {
	$found = preg_match_all( '/<(?:input|select)\b[^>]*data-adc-an-filter="' . $filter . '"[^>]*>/', $out, $m );
	check( $found >= 1, "3: control data-adc-an-filter=\"$filter\" is present" );
	foreach ( $m[0] as $tag ) {
		check( ! preg_match( '/\sname=/', $tag ), "3: filter control $filter has no name attribute: $tag" );
	}
}

// 4. CSV export links.
$decoded = html_entity_decode( $out, ENT_QUOTES );
$exports = preg_match_all( '/href="[^"]*admin-post\.php\?action=adc_analytics_export/', $decoded );
check( $exports >= 6, "4: at least 6 export links (got $exports)" );

// 5. No inline style (whole output); no hex colours outside href/id (report zone only).
check( ! preg_match( '/\sstyle=/', $out ), '5: no inline style attribute' );
$stripped = (string) preg_replace( '/\s(?:href|id)="[^"]*"/', '', $outside );
$hex      = preg_match( '/#[0-9a-fA-F]{3,6}\b/', $stripped, $hm );
check( ! $hex, '5: no hex colour literal outside href/id in the report zone (found ' . ( $hm[0] ?? '' ) . ')' );

// 6. No legacy classes (report zone only).
preg_match_all( '/\sclass="([^"]*)"/', $outside, $cm );
$legacy = array();
foreach ( $cm[1] as $classes ) {
	foreach ( preg_split( '/\s+/', trim( $classes ) ) ?: array() as $token ) {
		if ( in_array( $token, array( 'adc-box', 'adc-kpi', 'widefat' ), true ) || ( str_starts_with( $token, 'adc-an-' ) && 'adc-an-dirty-hint' !== $token ) ) {
			$legacy[] = $token;
		}
	}
}
check( array() === $legacy, '6: no legacy class tokens in the report zone (found ' . implode( ',', array_unique( $legacy ) ) . ')' );

// 7. adc-stats; exactly 3 KPIs in "Cifre cheie"; KPI values.
check( str_contains( $report_part, 'class="adc-stats"' ), '7: class="adc-stats" present' );
$astats = substr_count( $report_part, '<li class="adc-stat' );
check( 3 === $astats, "7: exactly 3 adc-stat items in the report part (got $astats)" );
foreach ( array( 'Venit brut', 'Comenzi plătite', 'Valoare medie comandă' ) as $label ) {
	check( '' !== stat_item( $report_part, $label ), "7: KPI \"$label\" present" );
}
$paid = stat_item( $report_part, 'Comenzi plătite' );
check( '' !== $paid && (bool) preg_match( '/adc-stat__value">9</', $paid ) && ! str_contains( $paid, 'adc-stat--unavailable' ), '8: "Comenzi plătite" renders value 9 inside an adc-stat' );

// 9. Section titles.
foreach ( array( 'Cifre cheie', 'Filtre raport', 'Alte cifre ale intervalului', 'Tendințe pe zile', 'Defalcări și topuri', 'Verificarea datelor', 'Stare colectare și note', 'Setări rapoarte' ) as $title ) {
	check( str_contains( $out, $title ), "9: section title \"$title\" present" );
}

// 9b. Interval link group with aria-current on the active preset.
check( (bool) preg_match( '/<[^>]*aria-current="[^"]*"[^>]*>/', $report_part ), '9b: interval link group has an aria-current element' );

// 12. Settings disclosure: closed, legacy zone, stub markup, after the report.
check( (bool) preg_match( '/<details class="adc-disclosure" id="adc-an-settings"\s*>/', $out ), '12: settings details has no open attribute' );
check( str_contains( $settings_part, 'class="adc-hub-legacy"' ), '12: settings sit in .adc-hub-legacy' );
check( str_contains( $settings_part, 'analytics[enabled_commerce]' ), '12: stub settings markup rendered' );
check( strpos( $out, 'Cifre cheie' ) < $settings_pos && strpos( $out, 'Stare colectare și note' ) < $settings_pos, '12: settings disclosure comes after the report' );

// 10. Balanced tags over the whole output (both tabs).
foreach ( array( 'dashboard' => $dout, 'analytics' => $out ) as $name => $html ) {
	foreach ( array( 'div', 'section', 'details', 'ul' ) as $el ) {
		$open  = preg_match_all( '/<' . $el . '\b/', $html );
		$close = preg_match_all( '/<\/' . $el . '>/', $html );
		check( $open === $close, "10: $name <$el> balanced ($open open vs $close close)" );
	}
}

if ( $failures > 0 ) {
	fwrite( STDERR, "admin-dashboard-render-test: $failures failure(s)\n" );
	exit( 1 );
}

echo "admin-dashboard-render-test: PASS\n";
