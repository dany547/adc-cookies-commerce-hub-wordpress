<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
interface ADC_Module_Interface { public static function boot(): void; }
$GLOBALS['feed_module_hooks'] = array();
$GLOBALS['feed_module_settings'] = null;
$GLOBALS['feed_module_transients'] = array();
$GLOBALS['feed_module_scheduled'] = array();
$GLOBALS['feed_module_scheduled_events'] = array();
$GLOBALS['feed_module_probe_calls'] = 0;
$GLOBALS['feed_module_prepare_calls'] = 0;
$GLOBALS['feed_module_storage_inspect'] = '';
$GLOBALS['feed_module_can_prepare'] = false;
$GLOBALS['feed_module_storage_path'] = '';
function add_action(string $hook, callable|array|string $callback, int $priority = 10, int $accepted_args = 1): void
{
    $GLOBALS['feed_module_hooks'][] = array($hook, $callback, $priority, $accepted_args);
}
function add_filter(string $hook, callable|array|string $callback, int $priority = 10, int $accepted_args = 1): void
{
    $GLOBALS['feed_module_hooks'][] = array($hook, $callback, $priority, $accepted_args);
}
function __(string $text, string $domain = ''): string { return $text; }
function get_transient(string $key): mixed { return $GLOBALS['feed_module_transients'][$key] ?? false; }
function wp_next_scheduled(string $hook): int|false { return $GLOBALS['feed_module_scheduled'][$hook] ?? false; }
function wp_schedule_event(int $timestamp, string $recurrence, string $hook): bool
{
    $GLOBALS['feed_module_scheduled_events'][] = array($timestamp, $recurrence, $hook);
    $GLOBALS['feed_module_scheduled'][$hook] = $timestamp;
    return true;
}
final class ADC_Feed_Store
{
    public const STORAGE_PROBE_TRANSIENT = 'adc_feed_storage_probe';
    /** Stub: counts calls so the test can prove requirements() never prepares storage. */
    public static function prepare_storage_directory(): string
    {
        $GLOBALS['feed_module_prepare_calls']++;
        return sys_get_temp_dir();
    }
    /** Stub: passive inspection result controlled by the test ('' means storage is not ready). */
    public static function inspect_storage_directory(): string
    {
        $path = $GLOBALS['feed_module_storage_inspect'] ?? '';
        return is_string($path) ? $path : '';
    }
    /** Stub: resolved storage path controlled by the test ('' means no uploads base). */
    public static function storage_directory(): string
    {
        $path = $GLOBALS['feed_module_storage_path'] ?? '';
        return is_string($path) ? $path : '';
    }
    /** Stub: passive "can be prepared later" result controlled by the test. */
    public static function storage_can_be_prepared(): bool
    {
        return (bool) ($GLOBALS['feed_module_can_prepare'] ?? false);
    }
    /** Stub: counts calls so the test can prove requirements() never runs the live HTTP probe. */
    public static function storage_autotest(): array
    {
        $GLOBALS['feed_module_probe_calls']++;
        return array('status' => 'storage_guard_executed', 'ok' => true, 'warning' => false, 'exposed' => false);
    }
    public static function refresh_storage_probe(): array { return self::storage_autotest(); }
}
final class ADC_Settings
{
    public static function register_group(string $group, array $defaults, callable $sanitize, array $secret_keys = array()): void
    {
        $GLOBALS['feed_module_settings'] = compact('group', 'defaults', 'sanitize');
    }
}
require_once __DIR__ . '/../includes/feeds/class-adc-feed-module.php';
require_once __DIR__ . '/../includes/feeds/class-adc-feed-rest.php';
require_once __DIR__ . '/../includes/feeds/class-adc-feed-scheduler.php';
require_once __DIR__ . '/../includes/feeds/class-adc-feed-delivery.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: $message\n");
        exit(1);
    }
}

$probe_key = ADC_Feed_Store::STORAGE_PROBE_TRANSIENT;

// No cached probe: requirements() must report "unverified" and must not run the HTTP probe.
$requirements = ADC_Feed_Module::requirements();
check(count($requirements) === 6 && array_column($requirements, 'code') === array('woocommerce_active', 'woocommerce_version', 'xmlreader', 'xmlwriter', 'storage_writable', 'storage_autotest'), 'requirements expose WooCommerce, runtime, writable storage, and informational autotest');
check(!$requirements[0]['ok'] && !$requirements[1]['ok'], 'WooCommerce active and minimum version are reported separately when absent');
check($requirements[2]['ok'] === class_exists('XMLReader'), 'XMLReader requirement reports missing extension separately');
check($requirements[3]['ok'] === class_exists('XMLWriter'), 'XMLWriter requirement reports missing extension separately');
check($GLOBALS['feed_module_probe_calls'] === 0, 'requirements() never runs storage_autotest() when the transient is missing');
check($requirements[5]['status'] === 'storage_probe_unavailable' && $requirements[5]['ok'] && $requirements[5]['warning']
    && str_contains($requirements[5]['label'], 'neconfirmată'), 'missing transient is reported as unverified, non-blocking');

// Storage is only inspected: a missing directory is never created by requirements().
$missing_dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'adc-feed-missing-' . bin2hex(random_bytes(8));
check(!is_dir($missing_dir), 'temporary storage path starts absent');
$GLOBALS['feed_module_storage_inspect'] = '';
$not_ready = ADC_Feed_Module::requirements();
check(!is_dir($missing_dir), 'requirements() does not create the storage directory');
check($GLOBALS['feed_module_prepare_calls'] === 0, 'requirements() never calls prepare_storage_directory()');
check(!$not_ready[4]['ok'], 'storage_writable is false when inspect reports storage is not prepared');

// Not prepared yet but preparable: neutral and non-blocking (ok), no "critical" wording.
$GLOBALS['feed_module_can_prepare'] = true;
$preparable_item = ADC_Feed_Module::requirements()[4];
check($preparable_item['code'] === 'storage_writable' && $preparable_item['ok'] === true, 'unprepared but preparable storage is not a blocking requirement');
check(str_contains($preparable_item['label'], 'nu este încă pregătit') && str_contains($preparable_item['label'], 'verificarea zilnică'), 'unprepared storage label is neutral and names the automatic creation');
// Not preparable: blocking.
$GLOBALS['feed_module_can_prepare'] = false;
$blocked_item = ADC_Feed_Module::requirements()[4];
check($blocked_item['code'] === 'storage_writable' && $blocked_item['ok'] === false, 'storage that cannot be prepared or written is blocking');
check(str_contains($blocked_item['label'], 'nu poate fi creat sau scris'), 'blocking storage label describes the write failure');

// Existing writable directory whose index.php guard is missing or invalid: blocking, and the label names index.php.
$guard_dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'adc-feed-guard-' . bin2hex(random_bytes(8));
mkdir($guard_dir, 0775);
$GLOBALS['feed_module_storage_path'] = $guard_dir;
$GLOBALS['feed_module_can_prepare'] = true;
$guard_item = ADC_Feed_Module::requirements()[4];
check($guard_item['code'] === 'storage_writable' && $guard_item['ok'] === false, 'existing directory with invalid guard is blocking');
check(str_contains($guard_item['label'], 'index.php'), 'invalid guard label names index.php');
check(!is_file($guard_dir . '/index.php') && $GLOBALS['feed_module_prepare_calls'] === 0, 'guard case neither writes index.php nor calls prepare');
rmdir($guard_dir);
$GLOBALS['feed_module_storage_path'] = '';
$GLOBALS['feed_module_can_prepare'] = false;

// An existing writable directory reported by inspect makes storage_writable true.
$GLOBALS['feed_module_storage_inspect'] = sys_get_temp_dir();
check(ADC_Feed_Module::requirements()[4]['ok'] === true, 'storage_writable is true when inspect returns an existing writable directory');
check($GLOBALS['feed_module_prepare_calls'] === 0, 'storage_writable check stays passive');
$GLOBALS['feed_module_storage_inspect'] = '';

// Cached exposed result is read as-is.
$GLOBALS['feed_module_transients'][$probe_key] = array('status' => 'storage_exposed', 'ok' => true, 'warning' => true, 'exposed' => true, 'checked_at' => 1);
$exposed_requirements = ADC_Feed_Module::requirements();
check($exposed_requirements[5]['code'] === 'storage_autotest' && $exposed_requirements[5]['ok']
    && $exposed_requirements[5]['warning'] && $exposed_requirements[5]['status'] === 'storage_exposed'
    && str_contains($exposed_requirements[5]['label'], 'Verificare informativă'), 'exposed PHP content is an explicitly informational warning with a stable UI contract');
check($GLOBALS['feed_module_probe_calls'] === 0, 'cached exposed result is used without running the probe');

// Cached guard-executed result is read as-is.
$GLOBALS['feed_module_transients'][$probe_key] = array('status' => 'storage_guard_executed', 'ok' => true, 'warning' => false, 'exposed' => false, 'checked_at' => 2);
$guard_requirements = ADC_Feed_Module::requirements();
check($guard_requirements[5]['status'] === 'storage_guard_executed' && !$guard_requirements[5]['warning']
    && str_contains($guard_requirements[5]['label'], 'nu a returnat tokenul'), 'cached guard-executed result is used without running the probe');
check($GLOBALS['feed_module_probe_calls'] === 0, 'requirements() stays free of HTTP and probe writes with a populated transient');

// Cached unavailable result stays non-blocking.
$GLOBALS['feed_module_transients'][$probe_key] = array('status' => 'storage_probe_unavailable', 'ok' => true, 'warning' => true, 'exposed' => false, 'checked_at' => 3);
$unavailable_requirements = ADC_Feed_Module::requirements();
check($unavailable_requirements[5]['ok'] && $unavailable_requirements[5]['warning']
    && $unavailable_requirements[5]['status'] === 'storage_probe_unavailable'
    && str_contains($unavailable_requirements[5]['label'], 'neconfirmată'), 'nonconclusive probe warnings are explicitly unverified and do not block generation');

// A malformed transient falls back to the unverified state.
$GLOBALS['feed_module_transients'][$probe_key] = 'corrupt';
check(ADC_Feed_Module::requirements()[5]['status'] === 'storage_probe_unavailable', 'malformed transient falls back to unverified');
unset($GLOBALS['feed_module_transients'][$probe_key]);

check(!ADC_Feed_Module::woocommerce_active(), 'WooCommerce is absent in isolated test');
ADC_Feed_Module::boot();
check($GLOBALS['feed_module_hooks'] === array(), 'boot registers no hooks without WooCommerce');
check($GLOBALS['feed_module_scheduled_events'] === array(), 'boot schedules no storage probe without WooCommerce');
eval('class WooCommerce {}');
check(ADC_Feed_Module::woocommerce_active(), 'WooCommerce class enables the module');
$GLOBALS['woocommerce'] = (object) array('version' => '9.5.0');
$wc_ready = ADC_Feed_Module::requirements();
check($wc_ready[0]['ok'] && $wc_ready[1]['ok'], 'requirements accept active WooCommerce 9.5');
$GLOBALS['woocommerce']->version = '9.4.9';
check(!ADC_Feed_Module::requirements()[1]['ok'], 'requirements reject WooCommerce versions below 9.5');
ADC_Feed_Module::boot();
check(count($GLOBALS['feed_module_hooks']) === 14, 'active module registers settings, schema, scheduler, REST, delivery and storage probe hooks');
check($GLOBALS['feed_module_hooks'][0][0] === 'adc_register_settings', 'settings registration hook');
check($GLOBALS['feed_module_hooks'][1][0] === 'plugins_loaded', 'schema upgrade hook');
check((bool) array_filter($GLOBALS['feed_module_hooks'], static fn(array $hook): bool => 'rest_api_init' === $hook[0]), 'feed REST routes hook is registered');
check((bool) array_filter($GLOBALS['feed_module_hooks'], static fn(array $hook): bool => ADC_Feed_Scheduler::JOB_HOOK === $hook[0]), 'feed generation job hook is registered');
check((bool) array_filter($GLOBALS['feed_module_hooks'], static fn(array $hook): bool => 'template_redirect' === $hook[0]), 'public feed delivery hook is registered');
check((bool) array_filter($GLOBALS['feed_module_hooks'], static fn(array $hook): bool => ADC_Feed_Module::STORAGE_PROBE_HOOK === $hook[0]), 'storage probe cron hook is registered');

// Daily probe is scheduled once and stays idempotent across repeated boots.
check(count($GLOBALS['feed_module_scheduled_events']) === 1
    && $GLOBALS['feed_module_scheduled_events'][0][1] === 'daily'
    && $GLOBALS['feed_module_scheduled_events'][0][2] === ADC_Feed_Module::STORAGE_PROBE_HOOK, 'storage probe is scheduled daily on first boot');
ADC_Feed_Module::boot();
check(count($GLOBALS['feed_module_scheduled_events']) === 1, 'repeated boot does not reschedule the storage probe');
check($GLOBALS['feed_module_probe_calls'] === 0, 'boot does not run the storage probe');

ADC_Feed_Module::register_settings();
$registered = $GLOBALS['feed_module_settings'];
check($registered['group'] === 'feeds', 'registers feeds settings group');
check($registered['defaults'] === array('enabled' => false, 'chunk_size' => 200), 'safe defaults');
$sanitize = $registered['sanitize'];
check($sanitize(array('enabled' => '1', 'chunk_size' => '1000'), array()) === array('enabled' => true, 'chunk_size' => 500), 'boolean and upper chunk bound sanitized');
check($sanitize(array('enabled' => 'false', 'chunk_size' => '50'), array()) === array('enabled' => false, 'chunk_size' => 100), 'false-like input and lower chunk bound sanitized');
check($sanitize(array('enabled' => true, 'chunk_size' => 'invalid'), array()) === array('enabled' => true, 'chunk_size' => 200), 'invalid chunk value falls back to default');

echo "feed-module-test: PASS\n";
