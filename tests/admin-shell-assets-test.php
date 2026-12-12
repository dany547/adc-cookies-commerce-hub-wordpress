<?php
/**
 * Tab-scoped admin assets: every tab stylesheet/script must be enqueued only on
 * the tab that renders it, while the shared shell assets (admin-shell,
 * adc-hub-tokens, adc-hub-components, admin-help) stay global.
 *
 * The real `admin_enqueue_scripts` callbacks of the hub page are run once per
 * tab with the WordPress functions they touch stubbed, and the resulting handle
 * lists are compared.
 *
 * Usage: php tests/admin-shell-assets-test.php
 */

declare(strict_types=1);

define('ABSPATH', '/x/');
define('ADC_MARKETING_PLUGIN_DIR', dirname(__DIR__) . '/');
define('ADC_MARKETING_PLUGIN_URL', 'https://shop.test/wp-content/plugins/adc-marketing/');
define('ADC_MARKETING_VERSION', '0.0.0-test');

$GLOBALS['adc_styles']             = array();
$GLOBALS['adc_scripts']            = array();
$GLOBALS['adc_registered_scripts'] = array();
$GLOBALS['adc_script_deps']        = array();

// --- WordPress stubs (record enqueues, never touch a database) -----------
function current_user_can(mixed $cap): bool
{
    return true;
}

function wp_enqueue_style(string $handle, string $src = '', array $deps = array(), mixed $ver = false, string $media = 'all'): void
{
    $GLOBALS['adc_styles'][] = $handle;
}

function wp_register_style(string $handle, string $src = '', array $deps = array(), mixed $ver = false, string $media = 'all'): void
{
    $GLOBALS['adc_registered_styles'][] = $handle;
}

function wp_enqueue_script(string $handle, string $src = '', array $deps = array(), mixed $ver = false, array $args = array()): void
{
    $GLOBALS['adc_scripts'][]                   = $handle;
    $GLOBALS['adc_registered_scripts'][$handle] = $deps;
    $GLOBALS['adc_script_deps'][$handle]        = $deps;
}

function wp_register_script(string $handle, string $src = '', array $deps = array(), mixed $ver = false, array $args = array()): void
{
    $GLOBALS['adc_registered_scripts'][$handle] = $deps;
}

function wp_script_is(string $handle, string $state = 'enqueued'): bool
{
    return isset($GLOBALS['adc_registered_scripts'][$handle]);
}

function wp_style_is(string $handle, string $state = 'enqueued'): bool
{
    return in_array($handle, $GLOBALS['adc_styles'], true);
}

function wp_localize_script(string $handle, string $name, array $data = array()): bool
{
    return true;
}

function wp_add_inline_script(string $handle, string $data, string $position = 'after'): bool
{
    return true;
}

function wp_json_encode(mixed $value, int $flags = 0): string
{
    $json = json_encode($value, $flags);

    return is_string($json) ? $json : '';
}

function admin_url(string $path = '', string $scheme = 'admin'): string
{
    return 'https://shop.test/wp-admin/' . $path;
}

function home_url(string $path = ''): string
{
    return 'https://shop.test/' . ltrim($path, '/');
}

function plugin_dir_url(string $file = ''): string
{
    return ADC_MARKETING_PLUGIN_URL;
}

function add_action(mixed ...$args): bool
{
    return true;
}

function add_filter(mixed ...$args): bool
{
    return true;
}

function do_action(mixed ...$args): void
{
}

function apply_filters(string $tag, mixed $value): mixed
{
    return $value;
}

function sanitize_key(mixed $key): string
{
    return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key));
}

function sanitize_hex_color(mixed $color): ?string
{
    if (!is_string($color) || 1 !== preg_match('/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', $color)) {
        return null;
    }

    return $color;
}

function wp_unslash(mixed $value): mixed
{
    return $value;
}

function get_option(string $name, mixed $default = false): mixed
{
    return $default;
}

function wp_parse_args(mixed $args, array $defaults = array()): array
{
    return array_merge($defaults, is_array($args) ? $args : array());
}

function wp_parse_url(string $url, int $component = -1): mixed
{
    return parse_url($url, $component);
}

function wp_create_nonce(string $action = '-1'): string
{
    return 'test-nonce';
}

function __(string $text, string $domain = 'default'): string
{
    return $text;
}

function esc_html(mixed $text): string
{
    return (string) $text;
}

function esc_attr(mixed $text): string
{
    return (string) $text;
}

function esc_url(mixed $url): string
{
    return (string) $url;
}

function esc_html__(string $text, string $domain = 'default'): string
{
    return $text;
}

function absint(mixed $value): int
{
    return (int) $value;
}

// --- Bootstrap ----------------------------------------------------------
require ADC_MARKETING_PLUGIN_DIR . 'includes/core/class-adc-autoloader.php';
ADC_Autoloader::register();

if (!interface_exists('ADC_Module_Interface')) {
    eval('interface ADC_Module_Interface {}');
}

$failed = 0;

function check(bool $ok, string $label): void
{
    global $failed;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
}

/**
 * Run every `admin_enqueue_scripts` callback the hub page registers, with the
 * given tab open (mirrors WordPress: the shell first, then the tab handlers).
 *
 * @param string $tab Tab slug put in ?tab=.
 * @return array{styles: string[], scripts: string[], registered: array<string, string[]>}
 */
function adc_enqueue_pass(string $tab): array
{
    $GLOBALS['adc_styles']             = array();
    $GLOBALS['adc_scripts']            = array();
    $GLOBALS['adc_registered_scripts'] = array();
    $GLOBALS['adc_script_deps']        = array();

    $_GET['tab'] = $tab;
    $hook        = 'toplevel_page_' . ADC_Admin_Shell::PAGE_SLUG;

    ADC_Admin_Shell::enqueue_assets($hook);
    ADC_Admin_Tab_Dashboard::enqueue_assets($hook);
    ADC_Admin_Tab_Banner::enqueue_assets($hook);
    ADC_Admin_Tab_Cookies::enqueue_assets($hook);
    ADC_Admin_Tab_Logs::enqueue_assets($hook);
    ADC_Admin_Tab_Meta::enqueue_assets($hook);
    ADC_Admin_Tab_Ga4::enqueue_assets($hook);
    ADC_Admin_Tab_Tiktok::enqueue_assets($hook);
    ADC_Admin_Tab_Sgtm::enqueue_assets($hook);
    ADC_Admin_Tab_Custom_Events::enqueue_assets($hook);

    // The consent admin class only registers admin_post handlers in its
    // constructor; enqueue_admin_assets() itself needs no instance state.
    $consent_admin = (new ReflectionClass('ADC_Consent_Admin'))->newInstanceWithoutConstructor();
    $consent_admin->enqueue_admin_assets($hook);

    return array(
        'styles'     => array_values(array_unique($GLOBALS['adc_styles'])),
        'scripts'    => array_values(array_unique($GLOBALS['adc_scripts'])),
        'registered' => $GLOBALS['adc_registered_scripts'],
    );
}

function pass_has(array $pass, string $kind, string $handle): bool
{
    return in_array($handle, $pass[$kind], true);
}

/** Global shell assets every tab needs. */
$global_styles  = array('adc-admin-shell', 'adc-hub-tokens', 'adc-hub-components', 'adc-admin-help');
$global_scripts = array('adc-admin-help', 'adc-admin-shell');

/** Stylesheet/script handles that belong to exactly one tab. */
$tab_assets = array(
    'adc-admin-gtm',        // gtm
    'adc-admin-platforms',  // platforms
    'adc-admin-conflicts',  // conflicts + settings
    'adc-admin-feeds',      // feeds
    'adc-admin-logs',       // logs
    'adc-admin-cookies',    // cookies
    'adc-admin-analytics',  // dashboard
    'adc-admin-banner',     // banner
    'adc-marketing-admin',  // marketing (admin-settings.css / admin-export.js)
    'wp-color-picker',      // banner
);

$tab_slugs = array(
    'dashboard', 'settings', 'banner', 'cookies', 'gtm', 'events', 'custom-events',
    'meta', 'ga4', 'tiktok', 'platforms', 'matching', 'marketing', 'feeds', 'logs', 'conflicts',
);

$passes = array();
foreach ($tab_slugs as $slug) {
    $passes[$slug] = adc_enqueue_pass($slug);
}

// --- (e) the shared shell assets load on every tab -----------------------
foreach ($tab_slugs as $slug) {
    $missing = array();
    foreach ($global_styles as $handle) {
        if (!pass_has($passes[$slug], 'styles', $handle)) {
            $missing[] = $handle . ' (style)';
        }
    }
    foreach ($global_scripts as $handle) {
        if (!pass_has($passes[$slug], 'scripts', $handle)) {
            $missing[] = $handle . ' (script)';
        }
    }
    check(array() === $missing, 'globals kept on tab "' . $slug . '"' . (array() === $missing ? '' : ': missing ' . implode(', ', $missing)));
}

// --- (a) feeds: no other tab's assets -----------------------------------
$feeds = $passes['feeds'];
check(pass_has($feeds, 'styles', 'adc-admin-feeds') && pass_has($feeds, 'scripts', 'adc-admin-feeds'), 'feeds: its own CSS + JS still load');
$leaks = array();
foreach ($tab_assets as $handle) {
    if (pass_has($feeds, 'styles', $handle) || pass_has($feeds, 'scripts', $handle)) {
        $leaks[] = $handle;
    }
}
foreach (array('adc-admin-feeds', 'adc-admin-integration-test') as $handle) {
    if (in_array($handle, $leaks, true)) {
        unset($leaks[array_search($handle, $leaks, true)]);
    }
}
check(array() === $leaks, 'feeds: no tab-scoped asset leaked' . (array() === $leaks ? '' : ' (' . implode(', ', $leaks) . ')'));
check(!isset($feeds['registered']['adc-admin-integration-test']), 'feeds: admin-integration-test.js is not registered');

// --- (b) platforms: its matrix only, no GTM schema ----------------------
check(pass_has($passes['platforms'], 'styles', 'adc-admin-platforms'), 'platforms: admin-platforms.css loads');
check(!pass_has($passes['platforms'], 'styles', 'adc-admin-gtm'), 'platforms: admin-gtm.css does not load');
check(!pass_has($passes['platforms'], 'styles', 'adc-admin-conflicts'), 'platforms: admin-conflicts.css does not load');

// --- (c) gtm: its schema, no matrix ------------------------------------
check(pass_has($passes['gtm'], 'styles', 'adc-admin-gtm'), 'gtm: admin-gtm.css loads');
check(!pass_has($passes['gtm'], 'styles', 'adc-admin-platforms'), 'gtm: admin-platforms.css does not load');
check(isset($passes['gtm']['registered']['adc-admin-integration-test']), 'gtm: legacy sGTM test handler is registered');

// --- (d) logs: its own stylesheet, not the Marketing/export one --------
check(pass_has($passes['logs'], 'styles', 'adc-admin-logs') && pass_has($passes['logs'], 'scripts', 'adc-admin-logs'), 'logs: admin-logs CSS + JS load');
check(!pass_has($passes['logs'], 'styles', 'adc-marketing-admin') && !pass_has($passes['logs'], 'scripts', 'adc-marketing-admin'), 'logs: admin-settings.css / admin-export.js do not load');

// --- Other tabs load exactly what they render --------------------------
check(pass_has($passes['settings'], 'styles', 'adc-admin-conflicts'), 'settings: admin-conflicts.css (index table) loads');
check(!pass_has($passes['settings'], 'styles', 'adc-admin-logs'), 'settings: admin-logs.css does not load');
check(pass_has($passes['conflicts'], 'styles', 'adc-admin-conflicts'), 'conflicts: admin-conflicts.css loads');
check(pass_has($passes['dashboard'], 'styles', 'adc-admin-analytics') && pass_has($passes['dashboard'], 'scripts', 'adc-admin-analytics'), 'dashboard: admin-analytics CSS + JS load');
check(!pass_has($passes['dashboard'], 'styles', 'adc-admin-gtm'), 'dashboard: admin-gtm.css does not load');
check(pass_has($passes['banner'], 'styles', 'wp-color-picker'), 'banner: wp-color-picker loads');
check(pass_has($passes['banner'], 'styles', 'adc-admin-banner') && pass_has($passes['banner'], 'scripts', 'adc-admin-banner'), 'banner: banner CSS + JS load');
check(!pass_has($passes['cookies'], 'styles', 'adc-admin-banner'), 'cookies: banner assets do not load');
check(pass_has($passes['marketing'], 'styles', 'adc-marketing-admin') && pass_has($passes['marketing'], 'scripts', 'adc-marketing-admin'), 'marketing: export CSS + JS load');
check(!pass_has($passes['marketing'], 'styles', 'wp-color-picker'), 'marketing: wp-color-picker does not load');

// --- Integration tabs keep the shared test handler as a shell dependency -
foreach (array('meta', 'ga4', 'tiktok', 'gtm') as $slug) {
    $deps = $passes[$slug]['registered']['adc-admin-shell'] ?? array();
    check(in_array('adc-admin-integration-test', $deps, true), $slug . ': admin-integration-test.js is a dependency of the shell script');
}
foreach (array('dashboard', 'logs', 'feeds', 'banner', 'marketing') as $slug) {
    $deps = $passes[$slug]['registered']['adc-admin-shell'] ?? array();
    check(!in_array('adc-admin-integration-test', $deps, true), $slug . ': no integration-test dependency on the shell script');
}

// --- Nothing tab-scoped is registered globally by the shell -------------
$shell_only = adc_enqueue_pass('feeds');
check(array() === array_diff($shell_only['styles'], array_merge($global_styles, array('adc-admin-feeds'))), 'shell on feeds enqueues only global styles + feeds');

echo "\n" . (0 === $failed ? 'PASS' : $failed . ' FAILED') . "\n";
exit($failed > 0 ? 1 : 0);
