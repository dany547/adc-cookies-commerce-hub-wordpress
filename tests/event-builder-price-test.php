<?php
/**
 * Standalone regression test for GA4 price/value/discount semantics in
 * ADC_Event_Builder (docs/ARCHITECTURE.md §2.4, §3.4).
 *
 * Covers:
 *  1. items[].price is the UNIT price; value = unit × qty (was qty× and qty²×).
 *  2. incl_tax discount is (subtotal+subtotal_tax) - (total+total_tax), so the
 *     tax of a non-discounted line no longer reads as a discount.
 *
 * Stubs mimic the WooCommerce helpers faithfully: wc_get_price_*_tax() returns
 * the LINE total when a 'qty' argument is passed, which is the exact
 * behaviour that caused the double multiplication.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

$GLOBALS['adc_test_settings']    = array();
$GLOBALS['adc_test_price_calls'] = array();

function sanitize_key(string $value): string
{
    return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)) ?? '';
}

function taxonomy_exists(string $taxonomy): bool
{
    return false; // Brand taxonomy absent: keeps the item array minimal.
}

function apply_filters(string $hook, $value, ...$args)
{
    return $value;
}

function wc_get_price_decimals(): int
{
    return 2;
}

/**
 * WooCommerce returns the line total when 'qty' is present.
 */
function wc_get_price_excluding_tax($product, array $args = array()): float
{
    $GLOBALS['adc_test_price_calls'][] = $args;

    return $product->unit_excl() * (int) ($args['qty'] ?? 1);
}

function wc_get_price_including_tax($product, array $args = array()): float
{
    $GLOBALS['adc_test_price_calls'][] = $args;

    return $product->unit_incl() * (int) ($args['qty'] ?? 1);
}

final class ADC_Settings
{
    public static function get(string $group, string $key, $default = null)
    {
        $bucket = $GLOBALS['adc_test_settings'][$group] ?? array();

        return array_key_exists($key, $bucket) ? $bucket[$key] : $default;
    }

    public static function update(string $group, array $value): array
    {
        $GLOBALS['adc_test_settings'][$group] = array_merge($GLOBALS['adc_test_settings'][$group] ?? array(), $value);

        return $GLOBALS['adc_test_settings'][$group];
    }
}

class WC_Product
{
    public function __construct(
        private int $id,
        private string $name,
        private float $price_excl,
        private float $price_incl
    ) {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_name(): string
    {
        return $this->name;
    }

    public function get_parent_id(): int
    {
        return 0;
    }

    public function get_category_ids(): array
    {
        return array();
    }

    public function unit_excl(): float
    {
        return $this->price_excl;
    }

    public function unit_incl(): float
    {
        return $this->price_incl;
    }
}

class WC_Order_Item_Product
{
    public function __construct(
        private int $qty,
        private float $subtotal,
        private float $subtotal_tax,
        private float $total,
        private float $total_tax,
        private WC_Product $product
    ) {
    }

    public function get_quantity(): int
    {
        return $this->qty;
    }

    public function get_subtotal(): float
    {
        return $this->subtotal;
    }

    public function get_subtotal_tax(): float
    {
        return $this->subtotal_tax;
    }

    public function get_total(): float
    {
        return $this->total;
    }

    public function get_total_tax(): float
    {
        return $this->total_tax;
    }

    public function get_product(): WC_Product
    {
        return $this->product;
    }

    public function get_name(): string
    {
        return $this->product->get_name();
    }
}

class WC_Order
{
    /**
     * @param array<int, WC_Order_Item_Product> $items Order lines.
     */
    public function __construct(private array $items, private array $coupons = array())
    {
    }

    public function get_items(): array
    {
        return $this->items;
    }

    public function get_coupon_codes(): array
    {
        return $this->coupons;
    }
}

require __DIR__ . '/../includes/tracking/class-adc-event-builder.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function set_mode(string $mode): void
{
    $GLOBALS['adc_test_settings']['events'] = array('value_mode' => $mode);
}

// --- Bug 1: unit price, value = unit × qty --------------------------------
$product = new WC_Product(42, 'Produs test', 10.0, 12.3);

set_mode('excl_tax_excl_shipping');
$GLOBALS['adc_test_price_calls'] = array();
$item = ADC_Event_Builder::product_to_item($product, array('qty' => 3));
check(10.0 === (float) $item['price'], 'excl_tax: items[].price is the UNIT price (10.0), not the line total (30.0)');
check(3 === $item['quantity'], 'excl_tax: quantity stays 3');
check(30.0 === (float) $item['price'] * 3, 'excl_tax: line value = unit × qty = 30.0');
foreach ($GLOBALS['adc_test_price_calls'] as $args) {
    check(!isset($args['qty']), "excl_tax: the price helper must not receive 'qty' (line total)");
}

set_mode('incl_tax');
$GLOBALS['adc_test_price_calls'] = array();
$item = ADC_Event_Builder::product_to_item($product, array('qty' => 3));
check(12.3 === (float) $item['price'], 'incl_tax: items[].price is the UNIT price incl. tax (12.3), not 36.9');
check(36.9 === round((float) $item['price'] * 3, 2), 'incl_tax: line value = 12.3 × 3 = 36.9');
foreach ($GLOBALS['adc_test_price_calls'] as $args) {
    check(!isset($args['qty']), "incl_tax: the price helper must not receive 'qty' (line total)");
}

// Single-unit context is unchanged (qty=1 must not regress).
$single = ADC_Event_Builder::product_to_item($product);
check(12.3 === (float) $single['price'] && 1 === $single['quantity'], 'default context keeps qty=1 / unit price');

// --- Bug 2: incl_tax discount ---------------------------------------------
set_mode('incl_tax');

// No reduction: subtotal == total, subtotal_tax == total_tax → discount 0.
$plain = new WC_Order(array(
    new WC_Order_Item_Product(3, 30.0, 5.7, 30.0, 5.7, $product),
));
$items = ADC_Event_Builder::items_from_order($plain);
check(1 === count($items), 'items_from_order keeps one entry');
check(!isset($items[0]['discount']), 'incl_tax: no discount on a full-price line (tax is not a discount)');
check(11.9 === round((float) $items[0]['price'], 2), 'incl_tax: order line price is unit incl. tax (35.7 / 3)');

// Real reduction: subtotal 30 + 5.70 tax vs total 24 + 4.56 tax → 7.14.
$discounted = new WC_Order(array(
    new WC_Order_Item_Product(3, 30.0, 5.7, 24.0, 4.56, $product),
));
$items = ADC_Event_Builder::items_from_order($discounted);
check(isset($items[0]['discount']), 'incl_tax: a real reduction emits items[].discount');
check(7.14 === round((float) $items[0]['discount'], 2), 'incl_tax: discount = (30+5.70) - (24+4.56) = 7.14, not 6.00');
check(9.52 === round((float) $items[0]['price'], 2), 'incl_tax: discounted line price is unit incl. tax (28.56 / 3)');

// ex-tax path unchanged: discount is the ex-tax difference only.
set_mode('excl_tax_excl_shipping');
$items = ADC_Event_Builder::items_from_order($discounted);
check(6.0 === round((float) $items[0]['discount'], 2), 'excl_tax: discount stays (30 - 24) = 6.00');

$items = ADC_Event_Builder::items_from_order($plain);
check(!isset($items[0]['discount']), 'excl_tax: no discount on a full-price line');

echo "OK event-builder-price-test\n";
