<?php
/**
 * Offline tests: window.adcConfig is printed once and every consumer depends on
 * it; pixel loaders are enqueued only in 'direct' browser mode.
 *
 * Usage: php tests/frontend-config-test.php
 */

declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('ABSPATH', __DIR__ . '/');
define('ADC_MARKETING_VERSION', '0.0.0-test');
define('ADC_MARKETING_PLUGIN_URL', 'https://example.invalid/plugin/');

// ---------------------------------------------------------------------------
// Script registry stubs. Like WP, inline data on an unknown handle is rejected.
// ---------------------------------------------------------------------------

final class ADC_Test_Scripts
{
    /** @var array<string, object> */
    public array $registered = array();
    /** @var array<string, bool> */
    public array $queue = array();
    /** @var array<int, array{handle: string, data: string, position: string}> */
    public array $inline = array();
}

function wp_scripts(): ADC_Test_Scripts
{
    return $GLOBALS['adc_scripts'] ??= new ADC_Test_Scripts();
}

function wp_register_script(string $handle, string $src, array $deps = array(), mixed $ver = false, mixed $args = false): bool
{
    if (isset(wp_scripts()->registered[$handle])) {
        return false;
    }
    wp_scripts()->registered[$handle] = (object) array('src' => $src, 'deps' => $deps);
    return true;
}

function wp_enqueue_script(string $handle, string $src = '', array $deps = array(), mixed $ver = false, mixed $args = false): void
{
    if ('' !== $src) {
        wp_register_script($handle, $src, $deps);
    }
    wp_scripts()->queue[$handle] = true;
}

function wp_add_inline_script(string $handle, string $data, string $position = 'after'): bool
{
    if (!isset(wp_scripts()->registered[$handle])) {
        return false;
    }
    wp_scripts()->inline[] = array('handle' => $handle, 'data' => $data, 'position' => $position);
    return true;
}

function wp_script_is(string $handle, string $status = 'enqueued'): bool
{
    return 'registered' === $status ? isset(wp_scripts()->registered[$handle]) : isset(wp_scripts()->queue[$handle]);
}

// ---------------------------------------------------------------------------
// Minimal WP / plugin stubs.
// ---------------------------------------------------------------------------

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed { return $value; }
function esc_url_raw(string $url): string { return $url; }
function rest_url(string $path = ''): string { return 'https://example.invalid/wp-json/' . $path; }
function get_locale(): string { return 'ro_RO'; }
function wp_json_encode(mixed $data, int $options = 0): string|false { return json_encode($data, $options); }

final class ADC_Settings
{
    public static string $mode = 'off';

    public static function get(string $group, string $key, mixed $default = null): mixed
    {
        return 'browser_mode' === $key ? self::$mode : $default;
    }
}

interface ADC_Module_Interface {}
interface ADC_Integration_Interface {}

$root = dirname(__DIR__);
require_once $root . '/includes/core/class-adc-frontend-config.php';
require_once $root . '/includes/integrations/class-adc-integration-ga4.php';
require_once $root . '/includes/integrations/class-adc-integration-meta.php';
require_once $root . '/includes/integrations/class-adc-integration-tiktok.php';

$failures = 0;

function check(bool $ok, string $label): void
{
    global $failures;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
    $failures += $ok ? 0 : 1;
}

function reset_scripts(): void
{
    $GLOBALS['adc_scripts'] = new ADC_Test_Scripts();
    (new ReflectionProperty(ADC_Frontend_Config::class, 'printed'))->setValue(null, false);
}

/** Number of inline scripts, on any handle, that assign window.adcConfig. */
function config_prints(): int
{
    return count(array_filter(
        wp_scripts()->inline,
        static fn (array $row): bool => str_contains($row['data'], 'window.adcConfig')
    ));
}

$consumers = array('adc-consent', 'adc-identify', 'adc-pixel-ga4', 'adc-pixel-meta', 'adc-pixel-tiktok');

echo "single print, shared dependency\n";
reset_scripts();
foreach ($consumers as $handle) {
    wp_register_script($handle, $handle . '.js', array('other'));
    ADC_Frontend_Config::attach($handle);
    ADC_Frontend_Config::attach($handle);
}
check(1 === config_prints(), '5 handles print the config exactly once');
check('adc-frontend-config' === (wp_scripts()->inline[0]['handle'] ?? ''), 'config lives on adc-frontend-config');
check(wp_script_is('adc-frontend-config'), 'config handle is enqueued');
foreach ($consumers as $handle) {
    check(
        array('other', 'adc-frontend-config') === wp_scripts()->registered[$handle]->deps,
        $handle . ' depends on the config once and keeps its own deps'
    );
}

echo "unregistered handle\n";
reset_scripts();
ADC_Frontend_Config::attach('adc-late');
ADC_Frontend_Config::attach('adc-late');
check(1 === config_prints(), 'config printed once although the handle is unknown');
wp_register_script('adc-late', 'late.js');
ADC_Frontend_Config::attach('adc-late');
check(1 === config_prints(), 'no second print after late registration');
check(array('adc-frontend-config') === wp_scripts()->registered['adc-late']->deps, 'late call adds the dependency');

$pixels = array(
    'adc-pixel-ga4'    => ADC_Integration_Ga4::class,
    'adc-pixel-meta'   => ADC_Integration_Meta::class,
    'adc-pixel-tiktok' => ADC_Integration_Tiktok::class,
);
foreach (array('off' => false, 'gtm' => false, 'direct' => true) as $mode => $expected) {
    echo "pixel loaders, browser_mode={$mode}\n";
    ADC_Settings::$mode = $mode;
    foreach ($pixels as $handle => $class) {
        reset_scripts();
        $class::enqueue_assets();
        check($expected === wp_script_is($handle, 'registered'), $handle . ($expected ? ' enqueued' : ' skipped'));
    }
}

if ($failures > 0) {
    echo "frontend-config: {$failures} FAIL\n";
    exit(1);
}
echo "frontend-config: PASS\n";
