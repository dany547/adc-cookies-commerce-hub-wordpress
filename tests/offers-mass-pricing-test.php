<?php
/**
 * Offline tests for the mass discount pricing engine.
 *
 * Run: php tests/offers-mass-pricing-test.php
 * No WordPress, WooCommerce or database is required: the HTTP/WP surface is stubbed.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', '/fixture/');

// ── WordPress / WooCommerce stubs ────────────────────────────────────────────

function __(string $text, string $domain = ''): string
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
    return (string) $value;
}

function sanitize_text_field(string $text): string
{
    return strip_tags($text);
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['adc_hooks']['action'][$hook][] = array($callback, $priority);

    return true;
}

function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['adc_hooks']['filter'][$hook][] = array($callback, $priority);

    return true;
}

function do_action(string $hook, mixed ...$args): void
{
}

function get_option(string $key, mixed $default = false): mixed
{
    return $GLOBALS['adc_options'][$key] ?? $default;
}

function update_option(string $key, mixed $value, bool $autoload = true): bool
{
    $GLOBALS['adc_options'][$key] = $value;

    return true;
}

function wp_timezone(): DateTimeZone
{
    return new DateTimeZone($GLOBALS['adc_timezone'] ?? 'UTC');
}

function current_time(string $type, bool $gmt = false): int
{
    return (int) ($GLOBALS['adc_now'] ?? time());
}

function wc_get_price_decimals(): int
{
    return (int) ($GLOBALS['adc_decimals'] ?? 2);
}

function wc_price(float $value, array $args = array()): string
{
    return '<span class="amount">' . number_format($value, 2, '.', '') . ' RON</span>';
}

function wc_format_sale_price(mixed $regular, mixed $sale): string
{
    return '<del>' . $regular . '</del> <ins>' . $sale . '</ins>';
}

function wc_get_price_to_display(mixed $product, array $args = array()): float
{
    $price = isset($args['price']) ? (float) $args['price'] : (float) $product->get_price();
    $quantity = isset($args['qty']) ? (int) $args['qty'] : 1;

    return $price * $quantity;
}

function WC(): object
{
    return $GLOBALS['adc_test_wc'];
}

/** Minimal settings repository standing in for ADC_Settings. */
final class ADC_Settings
{
    public static function option_name(string $group): string
    {
        return 'adc_settings_' . $group;
    }

    public static function all(string $group): array
    {
        return array_merge(self::defaults(), $GLOBALS['adc_test_settings'] ?? array());
    }

    public static function get(string $group, string $key, mixed $default = null): mixed
    {
        return self::all($group)[$key] ?? $default;
    }

    /** Campaign defaults mirroring ADC_Offers_Module::mass_defaults(). */
    public static function defaults(): array
    {
        return array(
            'enabled' => false,
            'type' => 'percentage',
            'value' => 0.0,
            'start_date' => '',
            'end_date' => '',
            'display_mode' => 'prices',
            'show_savings_row' => true,
            'savings_label' => 'Economisești',
        );
    }
}

/** Fake product/variation with the price accessors the engine reads. */
final class ADC_Test_Product
{
    public function __construct(
        public string $regular = '',
        public string $sale = '',
        public float $price = 0.0
    ) {
    }

    public function get_regular_price(string $context = 'view'): string
    {
        unset($context);
        return $this->regular;
    }

    public function get_sale_price(string $context = 'view'): string
    {
        if ('edit' === $context || !class_exists('ADC_Offers_Mass_Discount')) {
            return $this->sale;
        }

        // Mimic WC_Data::get_prop(): view context applies the registered price filter.
        return (string) ADC_Offers_Mass_Discount::filter_sale_price($this->sale, $this);
    }

    public function get_price(): float
    {
        return $this->price > 0 ? $this->price : (float) ('' !== $this->sale ? $this->sale : $this->regular);
    }

    public function set_price(float $price): void
    {
        $this->price = $price;
    }

    public function get_price_suffix(): string
    {
        return '';
    }
}

/** Fake cart exposing the two methods the engine touches. */
final class ADC_Test_Cart
{
    /** @param array<int,array{data:object,quantity:int}> $items */
    public function __construct(public array $items)
    {
    }

    public function get_cart(): array
    {
        return $this->items;
    }
}

// ── Load the code under test ─────────────────────────────────────────────────

require dirname(__DIR__) . '/includes/core/interface-adc-module.php';
require dirname(__DIR__) . '/includes/class-adc-offers-module.php';
require dirname(__DIR__) . '/includes/class-adc-offers-mass-discount.php';

$GLOBALS['adc_options'] = array();
$GLOBALS['adc_test_settings'] = array();
$GLOBALS['adc_timezone'] = 'UTC';
$GLOBALS['adc_now'] = time();
$GLOBALS['adc_test_wc'] = new stdClass();
$GLOBALS['adc_test_wc']->cart = null;

ADC_Offers_Mass_Discount::boot();

function check(bool $ok, string $label): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL $label\n");
        exit(1);
    }
    echo "PASS $label\n";
}

function settings(array $overrides): void
{
    $GLOBALS['adc_test_settings'] = array_merge(
        array('enabled' => true, 'type' => 'percentage', 'value' => 20.0, 'display_mode' => 'prices'),
        $overrides
    );
    ADC_Offers_Mass_Discount::reset_cache();
}

function hook_callback(string $kind, string $hook): callable
{
    $registered = $GLOBALS['adc_hooks'][$kind][$hook] ?? array();
    if (array() === $registered) {
        fwrite(STDERR, "FAIL missing $kind hook: $hook\n");
        exit(1);
    }

    return $registered[0][0];
}

function filter(string $hook, mixed ...$args): mixed
{
    return (hook_callback('filter', $hook))(...$args);
}

// ── 1. Percentage / fixed math and the zero floor ────────────────────────────

settings(array('type' => 'percentage', 'value' => 20.0));
check(80.0 === ADC_Offers_Mass_Discount::discounted_price(100.0), 'percentage: 20% off 100 is 80');
check(15.99 === ADC_Offers_Mass_Discount::discounted_price(19.99), 'percentage: rounds 15.992 to 15.99');
check(0.0 === ADC_Offers_Mass_Discount::discounted_price(0.0), 'percentage: zero regular price stays zero');
check(-5.0 !== ADC_Offers_Mass_Discount::discounted_price(-5.0), 'percentage: negative regular price never mirrored');

settings(array('type' => 'percentage', 'value' => 100.0));
check(0.0 === ADC_Offers_Mass_Discount::discounted_price(49.99), 'percentage: 100% off floors at zero');

settings(array('type' => 'percentage', 'value' => 150.0));
check(0.0 === ADC_Offers_Mass_Discount::discounted_price(80.0), 'percentage: value clamped to 100');

settings(array('type' => 'fixed', 'value' => 15.0));
check(85.0 === ADC_Offers_Mass_Discount::discounted_price(100.0), 'fixed: 15 off 100 is 85');
check(0.0 === ADC_Offers_Mass_Discount::discounted_price(10.0), 'fixed: markdown above the price floors at zero');

settings(array('type' => 'fixed', 'value' => 0.0));
check(100.0 === ADC_Offers_Mass_Discount::discounted_price(100.0), 'fixed: zero value returns the regular price');

$GLOBALS['adc_decimals'] = 0;
settings(array('type' => 'percentage', 'value' => 33.0));
check(67.0 === ADC_Offers_Mass_Discount::discounted_price(100.0), 'store decimals: rounds to configured precision');
$GLOBALS['adc_decimals'] = 2;

// ── 2. Active state, scheduling, expiry and timezone boundaries ──────────────

settings(array('enabled' => false, 'value' => 20.0));
check(false === ADC_Offers_Mass_Discount::is_active(), 'disabled campaign is inactive');

settings(array('enabled' => true, 'value' => 0.0));
check(false === ADC_Offers_Mass_Discount::is_active(), 'zero value campaign is inactive');

$GLOBALS['adc_timezone'] = 'Europe/Bucharest';
$GLOBALS['adc_now'] = strtotime('2025-12-31T21:59:59Z');
settings(array('start_date' => '2026-01-01', 'end_date' => '2026-01-01'));
check(false === ADC_Offers_Mass_Discount::is_active(), 'scheduling: 1s before local midnight is not active');
check('scheduled' === ADC_Offers_Module::campaign_status(ADC_Offers_Mass_Discount::settings(), $GLOBALS['adc_now']), 'scheduling: reports scheduled');

$GLOBALS['adc_now'] = strtotime('2025-12-31T22:00:00Z');
ADC_Offers_Mass_Discount::reset_cache();
check(true === ADC_Offers_Mass_Discount::is_active(), 'scheduling: active from local midnight (UTC+2)');

$GLOBALS['adc_now'] = strtotime('2026-01-01T21:59:59Z');
ADC_Offers_Mass_Discount::reset_cache();
check(true === ADC_Offers_Mass_Discount::is_active(), 'expiry: active until local 23:59:59 (UTC+2)');

$GLOBALS['adc_now'] = strtotime('2026-01-01T22:00:00Z');
ADC_Offers_Mass_Discount::reset_cache();
check(false === ADC_Offers_Mass_Discount::is_active(), 'expiry: inactive right after local end of day');
check('expired' === ADC_Offers_Module::campaign_status(ADC_Offers_Mass_Discount::settings(), $GLOBALS['adc_now']), 'expiry: reports expired');

$GLOBALS['adc_timezone'] = 'UTC';
$GLOBALS['adc_now'] = strtotime('2025-12-31T23:59:59Z');
settings(array('start_date' => '2026-01-01', 'end_date' => ''));
ADC_Offers_Mass_Discount::reset_cache();
check(false === ADC_Offers_Mass_Discount::is_active(), 'timezone: same UTC instant is scheduled in UTC');
$GLOBALS['adc_now'] = strtotime('2026-01-01T00:00:00Z');
ADC_Offers_Mass_Discount::reset_cache();
check(true === ADC_Offers_Mass_Discount::is_active(), 'timezone: UTC local midnight starts the campaign');

settings(array('start_date' => '2026-02-01', 'end_date' => '2026-01-01'));
check(false === ADC_Offers_Mass_Discount::is_active(), 'dates: reversed range is not active');
check('invalid' === ADC_Offers_Module::campaign_status(ADC_Offers_Mass_Discount::settings(), $GLOBALS['adc_now']), 'dates: reversed range is invalid');

settings(array('start_date' => '', 'end_date' => ''));
check(true === ADC_Offers_Mass_Discount::is_active(), 'dates: blank bounds mean always on');

// ── 3. Display mode normalisation ────────────────────────────────────────────

settings(array('display_mode' => 'cart'));
check('cart' === ADC_Offers_Mass_Discount::display_mode(), 'mode: cart is preserved');
settings(array('display_mode' => 'bogus'));
check('prices' === ADC_Offers_Mass_Discount::display_mode(), 'mode: unknown value falls back to prices');

// ── 4. Manual sale precedence in the price filters ───────────────────────────

settings(array('type' => 'percentage', 'value' => 20.0, 'display_mode' => 'prices'));
$plain = new ADC_Test_Product('100', '', 100.0);
$manual = new ADC_Test_Product('100', '70', 70.0);

check(80.0 === filter('woocommerce_product_get_price', '100', $plain), 'prices: active price becomes the campaign price');
check(80.0 === filter('woocommerce_product_get_sale_price', '', $plain), 'prices: sale price becomes the campaign price');
check('70' === filter('woocommerce_product_get_sale_price', '70', $manual), 'prices: lower manual sale price wins the sale filter');
check('70' === filter('woocommerce_product_get_price', '70', $manual), 'prices: lower manual sale price wins the price filter');

$high_manual = new ADC_Test_Product('100', '90', 90.0);
check(80.0 === filter('woocommerce_product_get_price', '90', $high_manual), 'prices: campaign beats a higher manual sale price');

$unpriced = new ADC_Test_Product('', '', 0.0);
check('' === filter('woocommerce_product_get_price', '', $unpriced), 'prices: products without a regular price are untouched');

settings(array('display_mode' => 'cart'));
check('100' === filter('woocommerce_product_get_price', '100', $plain), 'cart mode: product prices stay untouched');
check('' === filter('woocommerce_product_get_sale_price', '', $plain), 'cart mode: sale prices stay untouched');

// ── 5. Variation price cache and available-variation payload ─────────────────

settings(array('display_mode' => 'prices'));
$cache = array(
    'price' => array(11 => 100.0, 22 => 70.0),
    'regular_price' => array(11 => 100.0, 22 => 100.0),
    'sale_price' => array(11 => '', 22 => 70.0),
);
$filtered = filter('woocommerce_variation_prices', $cache, $plain);
check(80.0 === $filtered['price'][11], 'variations: cached price discounted');
check(80.0 === $filtered['sale_price'][11], 'variations: cached sale price discounted');
check(70.0 === $filtered['price'][22], 'variations: lower manual variation sale price preserved');
check(70.0 === $filtered['sale_price'][22], 'variations: manual variation sale never raised');
check(100.0 === $filtered['regular_price'][11], 'variations: regular price untouched');

$variation = new ADC_Test_Product('100', '', 100.0);
$payload = filter('woocommerce_available_variation', array('display_price' => 100.0, 'display_regular_price' => 100.0, 'price_html' => 'x'), $plain, $variation);
check(80.0 === $payload['display_price'], 'variations: available payload display price discounted');
check(100.0 === $payload['display_regular_price'], 'variations: available payload keeps the regular price');
check(str_contains($payload['price_html'], '<del>'), 'variations: available payload price html shows both prices');

$sale_variation = new ADC_Test_Product('100', '70', 70.0);
$sale_payload = array('display_price' => 70.0, 'display_regular_price' => 100.0, 'price_html' => 'x');
check(
    $sale_payload === filter('woocommerce_available_variation', $sale_payload, $plain, $sale_variation),
    'variations: available payload untouched when a manual sale price is lower'
);

// ── 6. Per-product saving (manual sale precedence) ───────────────────────────

settings(array('type' => 'percentage', 'value' => 20.0, 'display_mode' => 'prices'));
check(20.0 === ADC_Offers_Mass_Discount::product_saving($plain), 'saving: one unit at 20% off 100');
check(60.0 === ADC_Offers_Mass_Discount::product_saving($plain, 3), 'saving: three units');
check(0.0 === ADC_Offers_Mass_Discount::product_saving($plain, 0), 'saving: zero quantity is zero');
check(0.0 === ADC_Offers_Mass_Discount::product_saving($manual, 2), 'saving: lower manual sale price means no campaign saving');
check(20.0 === ADC_Offers_Mass_Discount::product_saving($high_manual, 2), 'saving: campaign saving measured against the sale price');
check(0.0 === ADC_Offers_Mass_Discount::product_saving($unpriced), 'saving: products without a regular price have no saving');

// ── 7. Cart-mode re-pricing through cart item lines ──────────────────────────

settings(array('type' => 'percentage', 'value' => 20.0, 'display_mode' => 'cart'));
$campaign_item = new ADC_Test_Product('100', '', 100.0);
$sale_item = new ADC_Test_Product('100', '50', 50.0);
$cart = new ADC_Test_Cart(array(
    array('data' => $campaign_item, 'quantity' => 2),
    array('data' => $sale_item, 'quantity' => 1),
));

ADC_Offers_Mass_Discount::apply_cart_prices($cart);
check(80.0 === $campaign_item->get_price(), 'cart mode: campaign line re-priced to 80');
check(50.0 === $sale_item->get_price(), 'cart mode: lower manual sale line keeps 50');
check(40.0 === ADC_Offers_Mass_Discount::cart_saving($cart), 'cart mode: cart saving is read from stored prices');

settings(array('type' => 'percentage', 'value' => 20.0, 'enabled' => false, 'display_mode' => 'cart'));
ADC_Offers_Mass_Discount::apply_cart_prices($cart);
check(100.0 === $campaign_item->get_price(), 'cart mode: switching the campaign off restores the natural price');
check(50.0 === $sale_item->get_price(), 'cart mode: switching the campaign off keeps the manual sale price');

settings(array('type' => 'fixed', 'value' => 15.0, 'display_mode' => 'prices'));
ADC_Offers_Mass_Discount::apply_cart_prices($cart);
check(100.0 === $campaign_item->get_price(), 'prices mode: cart line prices are never re-priced');

// ── 8. Savings row: informational only, never a second subtraction ──────────

settings(array('type' => 'percentage', 'value' => 20.0, 'display_mode' => 'prices'));
$row_cart = new ADC_Test_Cart(array(array('data' => new ADC_Test_Product('100', '', 100.0), 'quantity' => 2)));
$GLOBALS['adc_test_wc']->cart = $row_cart;

ob_start();
hook_callback('action', 'woocommerce_cart_totals_before_order_total')();
$row = (string) ob_get_clean();
check(str_contains($row, 'Economisești'), 'savings row: renders the configured label');
check(str_contains($row, '40.00'), 'savings row: shows the 2 x 20.00 saving');
check(!str_contains($row, '-40'), 'savings row: never renders a negative amount');
check(100.0 === $row_cart->items[0]['data']->get_price(), 'savings row: leaves cart line prices untouched');

settings(array('type' => 'percentage', 'value' => 20.0, 'display_mode' => 'cart', 'show_savings_row' => false));
ob_start();
hook_callback('action', 'woocommerce_review_order_before_order_total')();
check('' === (string) ob_get_clean(), 'savings row: honour the show_savings_row setting');

settings(array('type' => 'percentage', 'value' => 20.0, 'display_mode' => 'cart'));
ob_start();
hook_callback('action', 'woocommerce_review_order_before_order_total')();
$cart_row = (string) ob_get_clean();
check(str_contains($cart_row, '40.00'), 'savings row: still informational in cart mode');

settings(array('type' => 'percentage', 'value' => 20.0, 'display_mode' => 'prices', 'enabled' => false));
ob_start();
hook_callback('action', 'woocommerce_cart_totals_before_order_total')();
check('' === (string) ob_get_clean(), 'savings row: nothing when the campaign is inactive');

// ── 9. Cart line strike-through markup ──────────────────────────────────────

settings(array('type' => 'percentage', 'value' => 20.0, 'display_mode' => 'prices'));
$line_product = new ADC_Test_Product('100', '', 80.0);
$line = array('data' => $line_product, 'quantity' => 2);
$price_html = filter('woocommerce_cart_item_price', '80.00', $line, 'key');
check(str_contains((string) $price_html, '<del>'), 'cart line: campaign price struck against the regular price');
$subtotal_html = filter('woocommerce_cart_item_subtotal', '160.00', $line, 'key');
check(str_contains((string) $subtotal_html, '200.00'), 'cart line: subtotal struck against 2 x regular price');
check('custom' === filter('woocommerce_cart_item_price', 'custom', array('data' => $manual, 'quantity' => 1), 'k'), 'cart line: manual sale line left as rendered');

// ── 10. Hook registration ───────────────────────────────────────────────────

foreach (array('woocommerce_product_get_price', 'woocommerce_product_get_sale_price', 'woocommerce_variation_prices', 'woocommerce_available_variation') as $hook) {
    check(isset($GLOBALS['adc_hooks']['filter'][$hook]), "hooks: $hook registered");
}
foreach (array('woocommerce_before_calculate_totals', 'woocommerce_cart_totals_before_order_total', 'woocommerce_review_order_before_order_total') as $hook) {
    check(isset($GLOBALS['adc_hooks']['action'][$hook]), "hooks: $hook registered");
}
check(
    isset($GLOBALS['adc_hooks']['action']['update_option_' . ADC_Settings::option_name(ADC_Offers_Module::MASS_GROUP)]),
    'hooks: saving the campaign clears the cached variation prices'
);

echo "\nAll mass discount pricing tests passed.\n";
