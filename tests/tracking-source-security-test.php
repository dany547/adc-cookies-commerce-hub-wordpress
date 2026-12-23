<?php
/**
 * Standalone regression tests for tracking source URL, item quantity and event settings guards.
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never { throw new ErrorException($message, 0, $severity, $file, $line); });
define('ABSPATH', '/offline/');

interface ADC_Module_Interface {}
interface ADC_Integration_Interface {}

$GLOBALS['test_home'] = 'https://shop.example.test';
$GLOBALS['test_settings'] = array();
$GLOBALS['event_enabled_calls'] = array();
function wp_http_validate_url(string $url): string|false { return filter_var($url, FILTER_VALIDATE_URL) ? $url : false; }
function home_url(string $path = '/'): string { return $GLOBALS['test_home'] . $path; }
function wp_parse_url(string $url): array|false { return parse_url($url); }
function esc_url_raw(string $url): string { return $url; }
function absint(mixed $value): int { return abs((int) $value); }
function taxonomy_exists(string $taxonomy): bool { return false; }
function get_the_terms(int $id, string $taxonomy): array|false { return false; }
if (!function_exists('mb_substr')) {
    function mb_substr(string $value, int $start, ?int $length = null, ?string $encoding = null): string { return substr($value, $start, $length); }
}
function wc_get_product(int $id): WC_Product|false { return new WC_Product($id); }
function wc_get_price_excluding_tax(WC_Product $product): float { return 2.5; }
function wc_get_price_including_tax(WC_Product $product): float { return 3.0; }
function apply_filters(string $hook, mixed $value, mixed ...$args): mixed { return $value; }

final class ADC_Settings
{
    public static function get(string $group, string $key, mixed $default = null): mixed { return $GLOBALS['test_settings'][$group][$key] ?? $default; }
}
final class ADC_Event_Builder
{
    public static function event_enabled(string $name): bool { $GLOBALS['event_enabled_calls'][] = $name; return false; }
}
final class ADC_Consent_State
{
    public function __construct(...$args) {}
    public function allows(string $category): bool { return true; }
}
final class ADC_Event
{
    public function __construct(public string $name, public array $consent = array(), public string $cid = '') {}
}
final class WC_Product
{
    public function __construct(private int $id) {}
    public function get_id(): int { return $this->id; }
    public function get_sku(): string { return ''; }
    public function get_name(): string { return 'Item'; }
}

require dirname(__DIR__) . '/includes/tracking/class-adc-tracking-rest.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-dispatcher.php';

function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }
function invoke_private(string $class, string $method, array $args): mixed
{
    $reflection = new ReflectionMethod($class, $method);
    $reflection->setAccessible(true);
    return $reflection->invokeArgs(null, $args);
}

$source = static fn (string $url): string => (string) invoke_private(ADC_Tracking_Rest::class, 'source_url', array($url));
check('https://shop.example.test/product' === $source('https://shop.example.test/product?utm_source=x#details'), 'exact origin accepted and query/fragment discarded');
check('' === $source('https://site.evil.example/product'), 'look-alike host rejected');
check('' === $source('https://shop.example.test:8443/product'), 'different port rejected');
check('' === $source('http://shop.example.test/product'), 'different scheme rejected');
check('' === $source('https://user:pass@shop.example.test/product'), 'userinfo rejected');
check('https://shop.example.test/product' === $source('https://shop.example.test:443/product'), 'explicit default https port accepted and omitted in output');
check('' === $source('https://shop.example.test:80/product'), 'wrong default port for https rejected');
$GLOBALS['test_home'] = 'https://shop.example.test:443';
check('https://shop.example.test:443/product' === $source('https://shop.example.test/product'), 'implicit client https port accepted and explicit home port retained');
$GLOBALS['test_home'] = 'https://shop.example.test';
check('' === $source('https://shop.example.test:8443/product'), 'non-default https port rejected');
check('' === $source('http://shop.example.test/product'), 'scheme mismatch against https rejected');
$GLOBALS['test_home'] = 'http://shop.example.test';
check('http://shop.example.test/product' === $source('http://shop.example.test:80/product'), 'explicit default http port accepted and omitted in output');
$GLOBALS['test_home'] = 'https://shop.example.test';

$GLOBALS['test_settings'] = array('events' => array('item_id_source' => 'id'));
$items = invoke_private(ADC_Tracking_Rest::class, 'rebuild_items', array(array(array('id' => 7, 'qty' => -20), array('id' => 8, 'qty' => 999999999))));
check(1 === $items[0]['quantity'], 'negative quantity is floored to one');
check(10000 === $items[1]['quantity'], 'oversized quantity is capped at 10000');

$disabled = ADC_Dispatcher::enqueue(new ADC_Event('view_item'));
check(array() === $disabled, 'disabled canonical event is not enqueued');
check(array('view_item') === $GLOBALS['event_enabled_calls'], 'canonical event setting is checked');
$before = count($GLOBALS['event_enabled_calls']);
ADC_Dispatcher::enqueue(new ADC_Event('custom_special'));
check($before === count($GLOBALS['event_enabled_calls']), 'custom_* bypasses canonical event_enabled check');

echo "PASS tracking source security tests\n";
