<?php
/**
 * Offline test for the QI quantity discount engine and the [discount_table] shortcode.
 *
 * Run: php tests/offers-quantity-test.php (no WordPress, no database).
 *
 * Covers: below-threshold, exact-threshold, over-threshold cap, multiple cart lines,
 * disabled behaviour, fee shape (single non-taxable negative fee, shipping excluded),
 * cart notices and shortcode price math.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', '/fixture/');
define('ADC_MARKETING_PLUGIN_URL', 'https://example.test/wp-content/plugins/adc-marketing/');
define('ADC_MARKETING_VERSION', '9.9.9');

/** Settings stub: the quantity group values the engine reads. */
final class ADC_Settings
{
    /** @var array<string,mixed> */
    public static array $values = array('enabled' => false, 'discount_percent' => 10.0, 'min_qty' => 2);

    /** Cart exposed to the WC() helper for notice rendering. */
    public static ?WC_Cart $cart = null;

    public static function all(string $group): array
    {
        return self::$values;
    }
}

/** Only the constant is needed from the module scaffold. */
final class ADC_Offers_Module
{
    public const QUANTITY_GROUP = 'offers_quantity';
}

/** Asset version helper stub. */
final class ADC_Admin_Shell
{
    public static function asset_version(string $relative, ?string $fallback): ?string
    {
        return $fallback;
    }
}

/** Fake product so the shortcode's `instanceof WC_Product` check passes. */
class WC_Product
{
    public function __construct(public float $price = 0.0, private int $id = 0, public bool $purchasable = true)
    {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_price(): float
    {
        return $this->price;
    }

    public function is_purchasable(): bool
    {
        return $this->purchasable;
    }
}

/** Fake cart capturing the fees WooCommerce would receive. */
class WC_Cart
{
    /** @var array<int,array<string,mixed>> */
    public array $items = array();

    /** @var array<int,array{name:string,amount:float,taxable:bool}> */
    public array $fees = array();

    /** @param array<int,array<string,mixed>> $items */
    public function __construct(array $items = array())
    {
        $this->items = $items;
    }

    /** @return array<int,array<string,mixed>> */
    public function get_cart(): array
    {
        return $this->items;
    }

    public function add_fee(string $name, float $amount, bool $taxable = true): void
    {
        $this->fees[] = array('name' => $name, 'amount' => $amount, 'taxable' => $taxable);
    }
}

/** Minimal WooCommerce frontend container used by render_cart_notice(). */
final class ADC_Test_WC_Container
{
    public ?WC_Cart $cart = null;
}

/** WordPress exposes the cart through the WC() helper function, not a class. */
function WC(): ADC_Test_WC_Container
{
    static $container = null;
    $container ??= new ADC_Test_WC_Container();
    $container->cart = ADC_Settings::$cart;
    return $container;
}

// ---- WordPress / WooCommerce function stubs -------------------------------------------

$GLOBALS['adc_test_is_admin'] = false;
$GLOBALS['adc_test_is_cart'] = false;
$GLOBALS['adc_test_is_checkout'] = false;
$GLOBALS['adc_test_actions'] = array();
$GLOBALS['adc_test_shortcodes'] = array();
$GLOBALS['adc_test_styles'] = array();
$GLOBALS['adc_test_products'] = array();

function add_action(string $hook, mixed $callback, int $priority = 10, int $args = 1): void
{
    $GLOBALS['adc_test_actions'][$hook][] = $callback;
}

function add_shortcode(string $tag, mixed $callback): void
{
    $GLOBALS['adc_test_shortcodes'][$tag] = $callback;
}

function is_admin(): bool
{
    return (bool) $GLOBALS['adc_test_is_admin'];
}

function is_cart(): bool
{
    return (bool) $GLOBALS['adc_test_is_cart'];
}

function is_checkout(): bool
{
    return (bool) $GLOBALS['adc_test_is_checkout'];
}

function is_product(): bool
{
    return false;
}

function get_post_type(mixed $post = null): string
{
    return '';
}

function __(string $text, string $domain = ''): string
{
    return $text;
}

function esc_html__(string $text, string $domain = ''): string
{
    return $text;
}

function esc_html(string $text): string
{
    return $text;
}

function esc_attr(string $text): string
{
    return $text;
}

function wp_kses_post(string $value): string
{
    return $value;
}

function _n(string $single, string $plural, int $number, string $domain = ''): string
{
    return 1 === $number ? $single : $plural;
}

function number_format_i18n(float $number, int $decimals = 0): string
{
    return number_format($number, $decimals, '.', '');
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function shortcode_atts(array $defaults, array|string $attributes, string $shortcode = ''): array
{
    $attributes = is_array($attributes) ? $attributes : array();
    $out = array();
    foreach ($defaults as $name => $default) {
        $out[$name] = array_key_exists($name, $attributes) ? $attributes[$name] : $default;
    }
    return $out;
}

function wc_get_price_decimals(): int
{
    return 2;
}

function wc_get_price_excluding_tax(mixed $product, array $args = array()): float
{
    return $product instanceof WC_Product ? $product->get_price() : 0.0;
}

function wc_get_price_to_display(mixed $product, array $args = array()): float
{
    return $product instanceof WC_Product ? $product->get_price() : 0.0;
}

function wc_get_product(int $product_id): mixed
{
    return $GLOBALS['adc_test_products'][$product_id] ?? false;
}

function wc_price(float $price, array $args = array()): string
{
    return number_format($price, 2, '.', '') . ' RON';
}

function wp_enqueue_style(string $handle, string $src = '', array $deps = array(), mixed $ver = false): void
{
    $GLOBALS['adc_test_styles'][] = array('handle' => $handle, 'src' => $src, 'deps' => $deps, 'ver' => $ver);
}

require dirname(__DIR__) . '/includes/class-adc-offers-quantity-discount.php';

// ---- Harness --------------------------------------------------------------------------

$failures = 0;

function check(bool $ok, string $label): void
{
    global $failures;
    if (!$ok) {
        $failures++;
        fwrite(STDERR, "FAIL $label\n");
        return;
    }
    echo "PASS $label\n";
}

function check_same(mixed $actual, mixed $expected, string $label): void
{
    $ok = is_float($expected) ? abs((float) $actual - $expected) < 0.00001 : $actual === $expected;
    check($ok, $label . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
}

function quantity_settings(bool $enabled, float $percent = 10.0, int $min_qty = 2): void
{
    ADC_Settings::$values = array('enabled' => $enabled, 'discount_percent' => $percent, 'min_qty' => $min_qty);
}

function cart_line(int $quantity, float $unit_price): array
{
    return array('quantity' => $quantity, 'unit_price' => $unit_price);
}

function product_item(int $quantity, float $unit_price): array
{
    return array('quantity' => $quantity, 'data' => new WC_Product($unit_price));
}

function capture(callable $callback): string
{
    ob_start();
    $callback();
    return (string) ob_get_clean();
}

$engine = ADC_Offers_Quantity_Discount::class;

// ---- 1. Per-line math: threshold and cap ---------------------------------------------

check_same($engine::line_discount(10.0, 1, 2, 10.0), 0.0, 'below threshold: 1 unit at min_qty 2 yields no discount');
check_same($engine::line_discount(10.0, 2, 2, 10.0), 2.0, 'exact threshold: 2 units at min_qty 2 discount 2 units');
check_same($engine::line_discount(10.0, 3, 2, 10.0), 2.0, 'over threshold: 3 units at min_qty 2 discount only 2 units');
check_same($engine::line_discount(10.0, 7, 2, 10.0), 2.0, 'cap holds for 7 units at min_qty 2');
check_same($engine::line_discount(10.0, 4, 3, 10.0), 3.0, 'cap holds for 4 units at min_qty 3 (3 discounted)');
check_same($engine::line_discount(10.0, 1, 1, 10.0), 0.0, 'min_qty below 2 is clamped to 2');
check_same($engine::line_discount(10.0, 2, 2, 150.0), 20.0, 'percent above 100 is clamped to 100');
check_same($engine::line_discount(0.0, 5, 2, 10.0), 0.0, 'free product yields no discount');
check_same($engine::line_discount(10.0, 2, 2, 0.0), 0.0, 'zero percent yields no discount');

// ---- 2. Cart aggregation across independent lines ------------------------------------

check_same(
    $engine::cart_discount(array(cart_line(3, 10.0), cart_line(1, 5.0), cart_line(5, 2.0)), 2, 10.0),
    2.40,
    'multiple lines: qualifying lines sum independently, below-threshold line ignored'
);
check_same(
    $engine::cart_discount(array(cart_line(2, 10.0), cart_line(2, 10.0)), 2, 10.0),
    4.00,
    'two identical qualifying lines are discounted separately'
);
check_same(
    $engine::cart_discount(array(cart_line(3, 9.99)), 2, 10.0),
    2.00,
    'cart total is rounded to the store price decimals'
);
check_same($engine::cart_discount(array(), 2, 10.0), 0.0, 'empty cart yields no discount');
check_same(
    $engine::cart_discount(array(cart_line(4, 25.0)), 3, 15.0),
    11.25,
    'cart aggregation honours min_qty 3 cap (3 of 4 units at 15%)'
);

// ---- 3. Fee application: enabled / disabled / admin guard ----------------------------

quantity_settings(false);
$disabled_cart = new WC_Cart(array(product_item(5, 10.0)));
$engine::apply_cart_discount($disabled_cart);
check_same(count($disabled_cart->fees), 0, 'disabled setting adds no cart fee');

quantity_settings(true, 10.0, 2);
$cart = new WC_Cart(array(product_item(3, 10.0)));
$engine::apply_cart_discount($cart);
check_same(count($cart->fees), 1, 'enabled setting adds exactly one fee for all qualifying lines');
check_same($cart->fees[0]['amount'] ?? null, -2.0, 'fee is a single negative amount capped at min_qty units');
check_same($cart->fees[0]['taxable'] ?? null, false, 'fee is non-taxable');
check(str_contains($cart->fees[0]['name'] ?? '', 'Reducere 10%'), 'fee label states the percentage');
check(str_contains($cart->fees[0]['name'] ?? '', 'maximum 2'), 'fee label states the per-product cap');

$below = new WC_Cart(array(product_item(1, 10.0)));
$engine::apply_cart_discount($below);
check_same(count($below->fees), 0, 'below-threshold cart adds no fee');

$multi = new WC_Cart(array(product_item(3, 10.0), product_item(1, 5.0), product_item(5, 2.0)));
$engine::apply_cart_discount($multi);
check_same(count($multi->fees), 1, 'multiple qualifying lines still produce one fee');
check_same($multi->fees[0]['amount'] ?? null, -2.40, 'multiple-line fee equals the summed line discounts');

// Shipping is not part of the fee math: only cart contents are read.
$shipping_cart = new WC_Cart(array(product_item(2, 10.0)));
$engine::apply_cart_discount($shipping_cart);
check_same($shipping_cart->fees[0]['amount'] ?? null, -2.0, 'fee depends only on line contents, shipping excluded');

$GLOBALS['adc_test_is_admin'] = true;
$admin_cart = new WC_Cart(array(product_item(3, 10.0)));
$engine::apply_cart_discount($admin_cart);
check_same(count($admin_cart->fees), 0, 'admin screens outside AJAX are left untouched');
$GLOBALS['adc_test_is_admin'] = false;

$engine::apply_cart_discount(new stdClass());
check(true, 'non-cart argument is ignored without errors');

// ---- 4. Cart / checkout notice -------------------------------------------------------

quantity_settings(false);
ADC_Settings::$cart = new WC_Cart(array(product_item(5, 10.0)));
check_same(capture(array($engine, 'render_cart_notice')), '', 'disabled setting renders no notice');

quantity_settings(true, 10.0, 2);
ADC_Settings::$cart = new WC_Cart(array(product_item(3, 10.0)));
$qualifying = capture(array($engine, 'render_cart_notice'));
check(str_contains($qualifying, 'woocommerce-info'), 'qualifying cart notice uses the standard WooCommerce notice class');
check(str_contains($qualifying, 'Reducerea de 10%'), 'qualifying notice states the applied percentage');
check(str_contains($qualifying, 'maximum 2'), 'qualifying notice states the cap accurately');

ADC_Settings::$cart = new WC_Cart(array(product_item(1, 10.0)));
$encouraging = capture(array($engine, 'render_cart_notice'));
check(str_contains($encouraging, 'cel puțin 2'), 'below-threshold notice asks for the remaining units');

ADC_Settings::$cart = new WC_Cart(array());
check_same(capture(array($engine, 'render_cart_notice')), '', 'empty cart renders no notice');

// ---- 5. [discount_table] shortcode ---------------------------------------------------

quantity_settings(false);
$GLOBALS['adc_test_products'] = array(7 => new WC_Product(50.0, 7));
check_same($engine::render_discount_table(array('product_id' => 7)), '', 'shortcode renders nothing while the feature is disabled');

quantity_settings(true, 10.0, 2);
$GLOBALS['adc_test_styles'] = array();
$table = $engine::render_discount_table(array('product_id' => 7, 'qty' => 5));

check(str_contains($table, 'adc-offers-quantity-table'), 'shortcode renders the quantity table wrapper');
check(str_contains($table, 'data-product-id="7"'), 'shortcode honours the product_id attribute');
check(str_contains($table, '240.00 RON'), 'over-threshold row shows 5 x 50 with only 2 discounted (240.00)');
check(str_contains($table, '250.00 RON'), 'regular price for 5 units is shown crossed out (250.00)');
check(str_contains($table, '-10%'), 'badge shows the configured percentage');
check(str_contains($table, 'Reducerea acoperă 2 din 5'), 'cap is explained when qty exceeds min_qty');
check(str_contains($table, 'maximum 2 bucăți'), 'hint states the per-product cap');
check(str_contains($table, '5 bucăți'), 'row header shows the requested quantity');

$enqueued = end($GLOBALS['adc_test_styles']) ?: array();
check_same($enqueued['handle'] ?? '', 'adc-offers-quantity', 'shortcode enqueues the offers-quantity stylesheet handle');
check(
    str_ends_with((string) ($enqueued['src'] ?? ''), 'assets/css/offers-quantity.css'),
    'shortcode enqueues assets/css/offers-quantity.css'
);
check_same($enqueued['deps'] ?? null, array(), 'stylesheet has no jQuery/other dependencies');

$exact = $engine::render_discount_table(array('product_id' => 7, 'qty' => 2));
check(str_contains($exact, '90.00 RON'), 'exact-threshold row shows 2 x 50 minus 10% (90.00)');
check(!str_contains($exact, 'Reducerea acoperă'), 'no cap note when the row equals the threshold');

$clamped = $engine::render_discount_table(array('product_id' => 7, 'qty' => 1));
check(str_contains($clamped, '100.00 RON'), 'qty below the threshold is clamped to min_qty (2 x 50)');
check(str_contains($clamped, '90.00 RON'), 'clamped row applies the discount to min_qty units');

$default = $engine::render_discount_table(array('product_id' => 7));
check(str_contains($default, '2 bucăți'), 'missing qty attribute defaults to min_qty');
check(str_contains($default, '90.00 RON'), 'default row price math uses the display price');

quantity_settings(true, 100.0, 2);
$free = $engine::render_discount_table(array('product_id' => 7, 'qty' => 2));
check(str_contains($free, '0.00 RON'), '100% discount never produces a negative price');

quantity_settings(true, 10.0, 2);
$GLOBALS['adc_test_products'][8] = new WC_Product(50.0, 8, false);
check_same($engine::render_discount_table(array('product_id' => 8)), '', 'non-purchasable product renders nothing');
check_same($engine::render_discount_table(array('product_id' => 999)), '', 'unknown product renders nothing');

// ---- 6. Boot registration ------------------------------------------------------------

$GLOBALS['adc_test_actions'] = array();
$GLOBALS['adc_test_shortcodes'] = array();
$engine::boot();
check(isset($GLOBALS['adc_test_actions']['woocommerce_cart_calculate_fees']), 'boot registers the cart fee hook');
check(isset($GLOBALS['adc_test_actions']['woocommerce_before_cart']), 'boot registers the cart notice hook');
check(isset($GLOBALS['adc_test_actions']['woocommerce_before_checkout_form']), 'boot registers the checkout notice hook');
check(isset($GLOBALS['adc_test_actions']['wp_enqueue_scripts']), 'boot registers frontend asset enqueueing');
check(isset($GLOBALS['adc_test_shortcodes']['discount_table']), 'boot registers the [discount_table] shortcode');

$GLOBALS['adc_test_is_cart'] = true;
$GLOBALS['adc_test_styles'] = array();
quantity_settings(false);
$engine::enqueue_assets();
check_same(count($GLOBALS['adc_test_styles']), 0, 'cart page enqueues nothing while disabled');
quantity_settings(true);
$engine::enqueue_assets();
check_same(count($GLOBALS['adc_test_styles']), 1, 'cart page enqueues the stylesheet when enabled');
$GLOBALS['adc_test_is_cart'] = false;

$GLOBALS['adc_test_styles'] = array();
$engine::enqueue_assets();
check_same(count($GLOBALS['adc_test_styles']), 0, 'non cart/checkout pages enqueue nothing');

// ---- Result --------------------------------------------------------------------------

if ($failures > 0) {
    fwrite(STDERR, "\n$failures check(s) failed\n");
    exit(1);
}

echo "\nAll offers-quantity checks passed\n";
