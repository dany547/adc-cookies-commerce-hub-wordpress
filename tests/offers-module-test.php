<?php
/**
 * Offline tests for Offers module boot, settings defaults and sanitization.
 *
 * Run: php tests/offers-module-test.php
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', '/fixture/');
define('ADC_MARKETING_PLUGIN_DIR', dirname(__DIR__) . '/');
define('ADC_MARKETING_PLUGIN_URL', 'https://example.invalid/wp-content/plugins/adc-marketing/');
define('WC_PLUGIN_FILE', '/fixture/wp-content/plugins/woocommerce/woocommerce.php');
define('WC_VERSION', '9.5.0');

function __(string $text, string $domain = ''): string { return $text; }
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function absint(mixed $value): int { return abs((int) $value); }

$GLOBALS['adc_actions'] = array();
$GLOBALS['adc_filters'] = array();
$GLOBALS['adc_campaign_status'] = false;
function add_action(string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1): void
{
    $GLOBALS['adc_actions'][$hook][] = array($callback, $priority, $accepted_args);
}
function add_filter(string $hook, mixed $callback, int $priority = 10, int $accepted_args = 1): void
{
    $GLOBALS['adc_filters'][$hook][] = array($callback, $priority, $accepted_args);
}

require dirname(__DIR__) . '/includes/core/interface-adc-module.php';

final class ADC_Settings
{
    /** @var array<string,array{defaults:array,sanitize:callable}> */
    public static array $groups = array();

    public static function register_group(string $group, array $defaults, callable $sanitize, array $secret_keys = array()): void
    {
        unset($secret_keys);
        self::$groups[$group] = array('defaults' => $defaults, 'sanitize' => $sanitize);
    }

    public static function option_name(string $group): string
    {
        return 'adc_settings_' . $group;
    }
}

final class ADC_Offers_Quantity_Discount
{
    public static int $boots = 0;
    public static function boot(): void { self::$boots++; }
}

final class ADC_Offers_Mass_Discount
{
    public static int $boots = 0;
    public static function boot(): void { self::$boots++; }
}

require dirname(__DIR__) . '/includes/class-adc-offers-module.php';

$failed = 0;
function check(bool $ok, string $label): void
{
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
}

ADC_Offers_Module::boot();
ADC_Offers_Module::boot();
check(is_subclass_of(ADC_Offers_Module::class, ADC_Module_Interface::class), 'Offers module implements the shared module contract');
$bootstrap = file_get_contents(dirname(__DIR__) . '/includes/class-adc-marketing.php');
check(is_string($bootstrap) && str_contains($bootstrap, "'ADC_Offers_Module'"), 'main plugin registry includes the Offers module');
check(1 === ADC_Offers_Quantity_Discount::$boots, 'quantity engine boots once');
check(1 === ADC_Offers_Mass_Discount::$boots, 'mass engine boots once');
check(1 === count($GLOBALS['adc_actions']['adc_register_settings'] ?? array()), 'settings registration hook is attached once');
check(1 === count($GLOBALS['adc_filters']['adc_admin_tabs'] ?? array()), 'Offers admin tab filter is attached once');

$registered = array();
foreach ($GLOBALS['adc_actions']['adc_register_settings'] as [$callback]) {
    $callback();
}
$registered = ADC_Settings::$groups;
check(isset($registered['offers_quantity'], $registered['offers_mass']), 'both independent settings groups are registered');
check(false === $registered['offers_quantity']['defaults']['enabled'], 'quantity discounts default to off');
check(false === $registered['offers_mass']['defaults']['enabled'], 'mass campaign defaults to off');
check(2 === $registered['offers_quantity']['defaults']['min_qty'], 'quantity default threshold is two');

$quantity_sanitize = $registered['offers_quantity']['sanitize'];
$quantity = $quantity_sanitize(
    array('enabled' => '0', 'min_qty' => 1, 'discount_percent' => 140),
    $registered['offers_quantity']['defaults']
);
check(false === $quantity['enabled'], 'quantity checkbox value is normalized to false');
check(2 === $quantity['min_qty'], 'quantity threshold is clamped to at least two');
check(100.0 === $quantity['discount_percent'], 'quantity percentage is capped at 100');

$mass_sanitize = $registered['offers_mass']['sanitize'];
$mass = $mass_sanitize(
    array('enabled' => '1', 'type' => 'unknown', 'value' => 150, 'display_mode' => 'unknown', 'start_date' => '2026-02-31'),
    $registered['offers_mass']['defaults']
);
check(true === $mass['enabled'], 'mass campaign checkbox is normalized to true');
check('percentage' === $mass['type'], 'invalid mass discount type falls back to percentage');
check(100.0 === $mass['value'], 'percentage value is capped at 100');
check('prices' === $mass['display_mode'], 'invalid display mode falls back to prices');
check('' === $mass['start_date'], 'invalid campaign date is discarded');
check(array('header', 'homepage', 'sidebar', 'footer') === array_keys($mass['banners']), 'four banner slots remain independently defined');

$register_tab = $GLOBALS['adc_filters']['adc_admin_tabs'][0][0];
$tabs = $register_tab(array('ADC_Admin_Tab_Dashboard'));
check(in_array('ADC_Admin_Tab_Offers', $tabs, true), 'Offers tab is appended through the existing filter');
check(2 === count($register_tab($tabs)), 'Offers tab registration is idempotent');

// Admin assets: the enhanced-select product pickers need select2 CSS on this
// top-level page, where WooCommerce registers neither `select2` nor its own
// admin stylesheet (regression: unstyled 15px .select2-container).
$GLOBALS['adc_styles'] = array();
$GLOBALS['adc_scripts'] = array();
$GLOBALS['adc_registered_styles'] = array();

function current_user_can(string $capability): bool { unset($capability); return true; }
function sanitize_key(string $key): string { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $key) ?? ''); }
function wp_unslash(mixed $value): mixed { return $value; }
function plugins_url(string $path = '', string $plugin = ''): string
{
    return 'https://example.invalid/wp-content/plugins/' . basename(dirname($plugin)) . '/' . ltrim($path, '/');
}
function wp_style_is(string $handle, string $status = 'enqueued'): bool
{
    if ('enqueued' === $status) {
        return array_key_exists($handle, $GLOBALS['adc_styles']);
    }
    return in_array($handle, $GLOBALS['adc_registered_styles'], true);
}
function wp_script_is(string $handle, string $status = 'enqueued'): bool { unset($handle, $status); return false; }
function wp_enqueue_style(string $handle, string $src = '', array $deps = array(), mixed $ver = false): void
{
    $GLOBALS['adc_styles'][$handle] = array('src' => $src, 'version' => $ver);
}
function wp_enqueue_script(string $handle, string $src = '', array $deps = array(), mixed $ver = false, mixed $args = array()): void
{
    unset($src, $deps, $ver, $args);
    $GLOBALS['adc_scripts'][] = $handle;
}
function wp_enqueue_media(array $args = array()): void { unset($args); }
function wp_add_inline_style(string $handle, string $css): bool
{
    $GLOBALS['adc_inline_styles'][$handle][] = $css;
    return true;
}
function wp_localize_script(string $handle, string $name, array $data): bool { unset($handle, $name, $data); return true; }

final class ADC_Admin_Shell
{
    public static function asset_version(string $relative, ?string $fallback): ?string { unset($relative); return $fallback; }
}

final class ADC_Offers_Promotions
{
    public static function boot(): void {}
}

$_GET['tab'] = 'offers';
ADC_Offers_Module::enqueue_admin_assets('toplevel_page_adc-marketing');
check(in_array('wc-enhanced-select', $GLOBALS['adc_scripts'], true), 'offers tab keeps the WooCommerce enhanced-select script');
check(isset($GLOBALS['adc_styles']['adc-wc-select2']), 'select2 CSS is enqueued when WooCommerce registers no select2 handle');
check(
    str_ends_with((string) ($GLOBALS['adc_styles']['adc-wc-select2']['src'] ?? ''), '/woocommerce/assets/css/select2.css'),
    'select2 fallback resolves WooCommerce assets/css/select2.css instead of a hardcoded URL'
);

$GLOBALS['adc_styles'] = array();
$GLOBALS['adc_styles'] = array();
$GLOBALS['adc_inline_styles'] = array();
$GLOBALS['adc_registered_styles'] = array('select2');
ADC_Offers_Module::enqueue_admin_assets('toplevel_page_adc-marketing');
check(isset($GLOBALS['adc_styles']['select2']), 'registered select2 handle is preferred over the file fallback');
check(
    (bool) preg_grep('/\.adc-offers-rules-wrap \.select2-container\{width:100%/', $GLOBALS['adc_inline_styles']['adc-admin-offers'] ?? array()),
    'rule-row select2 pickers are stretched to the cell instead of collapsing to the placeholder width'
);
check(!isset($GLOBALS['adc_styles']['adc-wc-select2']), 'the file fallback is skipped when select2 is registered');
check(!isset($GLOBALS['adc_styles']['woocommerce_admin_styles']), 'the full WooCommerce admin stylesheet is not forced when select2 alone exists');

exit($failed > 0 ? 1 : 0);
