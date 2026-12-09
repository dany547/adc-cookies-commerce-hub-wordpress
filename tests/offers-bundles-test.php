<?php
/**
 * Offline tests for the bundle feature core (rules, settings, resolution) and the
 * cart pricing engine.
 *
 * Run: php tests/offers-bundles-test.php (no WordPress, no database, no network).
 *
 * The production classes are loaded for real (ADC_Offers_Bundles and
 * ADC_Offers_Bundles_Pricing); only WordPress/WooCommerce functions and product
 * objects are stubbed.
 *
 * Covers: pair_discount() math, cart pairing (quantity limits, several bundles on one
 * line, contested extras), fee shape, cart notices, order persistence meta, settings
 * and rule sanitation, slot resolution and the automatic/extra-variation pickers.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', '/fixture/');

// ---- WordPress / WooCommerce function stubs -------------------------------------------

/** Settings stub: the sanitized bundle group the classes read. */
final class ADC_Settings
{
    /** @var array<string,mixed> */
    public static array $values = array();

    /**
     * @return array<string,mixed>
     */
    public static function all(string $group): array
    {
        unset($group);

        return self::$values;
    }
}

function __(string $text, string $domain = ''): string
{
    unset($domain);

    return $text;
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function sanitize_text_field(string $value): string
{
    return trim((string) preg_replace('/\s+/', ' ', strip_tags($value)));
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function wp_strip_all_tags(string $text): string
{
    return strip_tags($text);
}

function wc_price(float $price): string
{
    return number_format($price, 2, '.', '') . ' lei';
}

function wc_get_price_decimals(): int
{
    return 2;
}

function wc_format_decimal(mixed $value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, '.', '');
}

function number_format_i18n(float $number, int $decimals = 0): string
{
    return number_format($number, $decimals, '.', '');
}

function is_admin(): bool
{
    return false;
}

/** @var array<string,array<int,mixed>> */
function add_action(string $hook, mixed $callback, int $priority = 10, int $arguments = 1): void
{
    $GLOBALS['adc_hooks'][$hook][] = array($callback, $priority, $arguments);
}

/** Filters are recorded exactly like actions. */
function add_filter(string $hook, mixed $callback, int $priority = 10, int $arguments = 1): void
{
    add_action($hook, $callback, $priority, $arguments);
}

// ---- Catalog / meta stubs -------------------------------------------------------------

/** Fixture product covering every accessor the bundle classes duck-type. */
final class ADC_Test_Product
{
    /** @var int[] */
    public array $children;

    /**
     * @param int[] $children
     */
    public function __construct(
        public int $id,
        public float $price = 100.0,
        public string $type = 'simple',
        array $children = array(),
        public string $status = 'publish',
        public bool $purchasable = true,
        public bool $visible = true,
        public bool $in_stock = true,
        public bool $on_sale = false,
        public int $sales = 0,
        public int $created = 1000,
        public int $menu_order = 0,
        public array $cross_sells = array()
    ) {
        $this->children = $children;
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_status(): string
    {
        return $this->status;
    }

    public function is_type(string $type): bool
    {
        return $type === $this->type;
    }

    public function is_purchasable(): bool
    {
        return $this->purchasable;
    }

    public function is_visible(): bool
    {
        return $this->visible;
    }

    public function is_in_stock(): bool
    {
        return $this->in_stock;
    }

    public function is_on_sale(): bool
    {
        return $this->on_sale;
    }

    public function get_price(): string
    {
        return (string) $this->price;
    }

    /**
     * @return int[]
     */
    public function get_children(): array
    {
        return $this->children;
    }

    /**
     * @return int[]
     */
    public function get_cross_sell_ids(): array
    {
        return $this->cross_sells;
    }

    public function get_total_sales(): int
    {
        return $this->sales;
    }

    public function get_date_created(): object
    {
        return new class ($this->created) {
            public function __construct(private int $timestamp)
            {
            }

            public function getTimestamp(): int
            {
                return $this->timestamp;
            }
        };
    }

    public function get_menu_order(): int
    {
        return $this->menu_order;
    }
}

/** Cart line product: only what the pricing engine reads. */
final class ADC_Test_Cart_Product
{
    public function __construct(
        private string $name,
        private float $price,
        private string $tax_class = 'standard'
    ) {
    }

    public function get_name(): string
    {
        return $this->name;
    }

    public function get_price(): float
    {
        return $this->price;
    }

    public function get_tax_class(): string
    {
        return $this->tax_class;
    }
}

/** Fake cart capturing the fees WooCommerce would receive. */
class WC_Cart
{
    /** @var array<string,array<string,mixed>> */
    public array $items = array();

    /** @var array<int,array{name:string,amount:float,taxable:bool,tax_class:string}> */
    public array $fees = array();

    /**
     * @param array<string,array<string,mixed>> $items
     */
    public function __construct(array $items = array())
    {
        $this->items = $items;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    public function get_cart(): array
    {
        return $this->items;
    }

    public function add_fee(string $name, float $amount, bool $taxable = true, string $tax_class = ''): void
    {
        $this->fees[] = array(
            'name'      => $name,
            'amount'    => $amount,
            'taxable'   => $taxable,
            'tax_class' => $tax_class,
        );
    }
}

/** WC() container used by the notice/persistence paths. */
final class ADC_Test_WC_Container
{
    public ?WC_Cart $cart = null;
}

/** WooCommerce exposes the cart through the WC() helper function, not a class. */
function WC(): ADC_Test_WC_Container
{
    static $container = null;
    $container ??= new ADC_Test_WC_Container();
    $container->cart = $GLOBALS['adc_cart'] ?? null;

    return $container;
}

/** @var array<int,ADC_Test_Product> */
$GLOBALS['adc_products'] = array();

/** @var array<int,array<string,mixed>> */
$GLOBALS['adc_meta'] = array();

/** @var array<int,int[]> */
$GLOBALS['adc_related'] = array();

/** @var array<string,array<int,bool>> */
$GLOBALS['adc_has_term'] = array();

/** @var array<int,array<string,mixed>> */
$GLOBALS['adc_auto_queries'] = array();

$GLOBALS['adc_cart'] = null;
$GLOBALS['adc_hooks'] = array();

function get_post_meta(int $post_id, string $key, bool $single = false): mixed
{
    unset($single);

    return $GLOBALS['adc_meta'][$post_id][$key] ?? '';
}

function wc_get_product(int $product_id): mixed
{
    return $GLOBALS['adc_products'][$product_id] ?? false;
}

function wc_get_price_to_display(mixed $product): float
{
    return is_object($product) && method_exists($product, 'get_price') ? (float) $product->get_price() : 0.0;
}

/**
 * @param array<string,mixed> $args
 * @return int[]
 */
function wc_get_products(array $args): array
{
    $GLOBALS['adc_auto_queries'][] = $args;

    $excluded = array_map('intval', (array) ($args['exclude'] ?? array()));
    $limit    = (int) ($args['limit'] ?? 20);
    $ids      = array();

    foreach ($GLOBALS['adc_products'] as $id => $product) {
        if ('simple' !== $product->type || 'publish' !== $product->status || !$product->in_stock) {
            continue;
        }
        if (in_array((int) $id, $excluded, true)) {
            continue;
        }
        $ids[] = (int) $id;
    }

    return array_slice($ids, 0, $limit);
}

/**
 * @return int[]
 */
function wc_get_related_products(int $product_id, int $limit = 5): array
{
    return array_slice($GLOBALS['adc_related'][$product_id] ?? array(), 0, $limit);
}

/**
 * @param int[] $terms
 */
function has_term(array $terms, string $taxonomy, int $product_id): bool
{
    return (bool) ($GLOBALS['adc_has_term'][$taxonomy][$product_id] ?? false);
}

/**
 * @return int[]
 */
function wc_get_product_term_ids(int $product_id, string $taxonomy): array
{
    return 'product_cat' === $taxonomy ? array(7) : array();
}

function get_term(int $term_id, string $taxonomy): object
{
    unset($taxonomy);

    return (object) array('slug' => 'cat-' . $term_id);
}

require_once dirname(__DIR__) . '/includes/class-adc-offers-bundles.php';
require_once dirname(__DIR__) . '/includes/class-adc-offers-bundles-pricing.php';

use ADC_Offers_Bundles as Bundles;
use ADC_Offers_Bundles_Pricing as Pricing;

// ---- Harness --------------------------------------------------------------------------

$failures = 0;
$checks   = 0;

function check(bool $ok, string $label): void
{
    global $failures, $checks;
    $checks++;
    if (!$ok) {
        $failures++;
        fwrite(STDERR, "FAIL $label\n");

        return;
    }
    echo "PASS $label\n";
}

function check_same(mixed $actual, mixed $expected, string $label): void
{
    $ok = is_float($expected)
        ? is_numeric($actual) && abs((float) $actual - $expected) < 0.00001
        : $actual === $expected;
    $detail = is_float($expected) || is_float($actual)
        ? ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')'
        : ($ok ? '' : ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
    check($ok, $label . $detail);
}

function capture(callable $callback): string
{
    ob_start();
    $callback();

    return (string) ob_get_clean();
}

/** Reset the private "notice already printed" flag between notice scenarios. */
function reset_notice_flag(): void
{
    $property = new ReflectionProperty(Pricing::class, 'notice_printed');
    $property->setAccessible(true);
    $property->setValue(null, false);
}

/**
 * Register a fixture product.
 */
function product(int $id, float $price = 100.0, string $type = 'simple', array $children = array(), array $options = array()): ADC_Test_Product
{
    $product = new ADC_Test_Product(
        id: $id,
        price: $price,
        type: $type,
        children: $children,
        status: (string) ($options['status'] ?? 'publish'),
        purchasable: (bool) ($options['purchasable'] ?? true),
        visible: (bool) ($options['visible'] ?? true),
        in_stock: (bool) ($options['stock'] ?? true),
        on_sale: (bool) ($options['sale'] ?? false),
        sales: (int) ($options['sales'] ?? 0),
        created: (int) ($options['created'] ?? 1000),
        menu_order: (int) ($options['menu_order'] ?? 0),
        cross_sells: array_map('intval', (array) ($options['cross_sells'] ?? array()))
    );

    $GLOBALS['adc_products'][$id] = $product;

    return $product;
}

/**
 * Store the rule list of a main product.
 *
 * @param array<int,array<string,mixed>> $rows
 */
function rules(int $main_id, array $rows): void
{
    $GLOBALS['adc_meta'][$main_id][Bundles::META_KEY] = $rows;
}

/**
 * One manual rule row.
 *
 * @return array<string,mixed>
 */
function manual_rule(int $extra_id, array $options = array()): array
{
    return array_merge(
        array('enabled' => true, 'mode' => 'manual', 'extra_id' => $extra_id),
        $options
    );
}

/**
 * One cart line.
 *
 * @return array<string,mixed>
 */
function line(int $product_id, int $quantity, float $unit_price, string $name = '', int $variation_id = 0, string $tax_class = 'standard'): array
{
    return array(
        'product_id'   => $product_id,
        'variation_id' => $variation_id,
        'quantity'     => $quantity,
        'data'         => new ADC_Test_Cart_Product('' !== $name ? $name : 'Produs ' . $product_id, $unit_price, $tax_class),
    );
}

/**
 * Enable the feature with the given overrides.
 *
 * @param array<string,mixed> $overrides
 */
function enable(array $overrides = array()): void
{
    ADC_Settings::$values = array_merge(
        array('enabled' => true, 'discount_type' => 'percent', 'discount_value' => 5.0, 'max_qty' => 1),
        $overrides
    );
}

// =======================================================================================
// 1. pair_discount(): the pure math
// =======================================================================================

check_same(Pricing::pair_discount(100.0, 80.0, 1, 'percent', 5.0), 9.00, 'pair_discount: 100 + 80 at 5% is 9.00');
check_same(Pricing::pair_discount(100.0, 50.0, 3, 'percent', 5.0), 22.50, 'pair_discount: percent applies to the 3-pair subtotal');
check_same(Pricing::pair_discount(10.0, 10.0, 3, 'fixed', 15.0), 45.00, 'pair_discount: fixed value is charged per pair');
check_same(Pricing::pair_discount(10.0, 10.0, 1, 'fixed', 999.0), 20.00, 'pair_discount: fixed per pair is capped at the pair base');
check_same(Pricing::pair_discount(10.0, 10.0, 0, 'percent', 5.0), 0.0, 'pair_discount: zero pairs yields no discount');
check_same(Pricing::pair_discount(0.0, 0.0, 3, 'percent', 5.0), 0.0, 'pair_discount: zero-priced units yield no discount');
check_same(Pricing::pair_discount(-5.0, 10.0, 1, 'percent', 5.0), 0.0, 'pair_discount: negative unit price yields no discount');
check_same(Pricing::pair_discount(10.0, 10.0, 1, 'percent', 150.0), 20.00, 'pair_discount: percent above 100 is capped at the base');
check_same(Pricing::pair_discount(10.0, 10.0, 1, 'percent', -5.0), 0.0, 'pair_discount: negative percent yields no discount');
check_same(Pricing::pair_discount(10.0, 10.0, 1, 'fixed', -5.0), 0.0, 'pair_discount: negative fixed value yields no discount');
check_same(Pricing::pair_discount(9.99, 4.99, 1, 'percent', 5.0), 0.75, 'pair_discount: 2-decimal rounding (14.98 * 5% = 0.749 -> 0.75)');
check_same(Pricing::pair_discount(9.99, 4.99, 1, 'percent', 5.0, 3), 0.749, 'pair_discount: 3-decimal rounding is honoured');
check_same(Pricing::pair_discount(9.99, 4.99, 1, 'percent', 5.0, 0), 1.0, 'pair_discount: 0 decimals rounds to the unit');
check_same(Pricing::pair_discount(0.01, 0.01, 1, 'percent', 90.0), 0.02, 'pair_discount: tiny base never exceeds the base');
check_same(Pricing::pair_discount(0.01, 0.01, 1, 'fixed', 1000.0), 0.02, 'pair_discount: tiny base caps the fixed value too');

// =======================================================================================
// 2. Settings and rule sanitation
// =======================================================================================

$defaults = Bundles::defaults();
check_same(count($defaults), 19, 'defaults() exposes the 19 flat setting keys');
check_same($defaults['enabled'] ?? null, false, 'defaults(): feature off by default');
check_same($defaults['discount_type'] ?? null, 'percent', 'defaults(): percent discount');
check_same($defaults['discount_value'] ?? null, 5.0, 'defaults(): 5 percent');
check_same($defaults['max_qty'] ?? null, 1, 'defaults(): one unit per click');
check_same($defaults['placement'] ?? null, 'after_add_to_cart', 'defaults(): placement after the add-to-cart form');
check_same($defaults['rules_fallback'] ?? null, 'cross_sells', 'defaults(): cross-sell fallback');
check(str_contains((string) ($defaults['cart_notice'] ?? ''), '{main}'), 'defaults(): cart notice keeps the {main} placeholder');
check(str_contains((string) ($defaults['added_notice'] ?? ''), '{discount}'), 'defaults(): added notice keeps the {discount} placeholder');

ADC_Settings::$values = array();
$settings = Bundles::settings();
check_same($settings['enabled'], false, 'settings(): empty store normalizes to the defaults');
check_same($settings['rules_price_min_ratio'], 50, 'settings(): default min price ratio is 50');
check_same($settings['rules_price_max_ratio'], 150, 'settings(): default max price ratio is 150');

ADC_Settings::$values = array(
    'enabled'        => true,
    'discount_type'  => 'nope',
    'discount_value' => 500,
    'max_qty'        => 99,
    'rules_orderby'  => 'bad',
);
$settings = Bundles::settings();
check_same($settings['enabled'], true, 'settings(): stored master switch is read');
check_same($settings['discount_type'], 'percent', 'settings(): unknown discount type falls back to percent');
check_same($settings['discount_value'], 90.0, 'settings(): percent value is clamped to 90');
check_same($settings['max_qty'], 5, 'settings(): max_qty is clamped to 5');
check_same($settings['rules_orderby'], 'popularity', 'settings(): unknown ordering falls back to popularity');

$current = array(
    'enabled'                 => true,
    'discount_type'           => 'fixed',
    'discount_value'          => 25.0,
    'cart_notice'             => 'Text curent',
    'rules_exclude_products'  => array(4, 4, 9),
);
$clean = Bundles::sanitize_settings(array('max_qty' => '3'), $current);
check_same($clean['enabled'], true, 'sanitize_settings(): an absent key keeps the stored switch');
check_same($clean['discount_type'], 'fixed', 'sanitize_settings(): an absent key keeps the stored discount type');
check_same($clean['discount_value'], 25.0, 'sanitize_settings(): an absent key keeps the stored discount value');
check_same($clean['max_qty'], 3, 'sanitize_settings(): the submitted max_qty is applied');
check_same($clean['cart_notice'], 'Text curent', 'sanitize_settings(): a custom notice survives a partial save');
check_same($clean['rules_exclude_products'], array(4, 9), 'sanitize_settings(): id lists keep unique positive ids only');

$clean = Bundles::sanitize_settings(array('enabled' => '0', 'cart_notice' => '   '), $current);
check_same($clean['enabled'], false, 'sanitize_settings(): an explicit 0 clears the master switch');
check_same($clean['cart_notice'], $defaults['cart_notice'], 'sanitize_settings(): a blank notice falls back to the default');

$clean = Bundles::sanitize_settings(array('rules_exclude_tags' => '12, 13 13'), $current);
check_same($clean['rules_exclude_tags'], array(12, 13), 'sanitize_settings(): a separated id string is parsed and deduplicated');

$clean = Bundles::sanitize_settings(array('rules_exclude_categories' => array(0, 'x', '', '7', '7')), $current);
check_same($clean['rules_exclude_categories'], array(7), 'sanitize_settings(): invalid ids are dropped, absints kept once');

$clean = Bundles::sanitize_settings(array('rules_price_min_ratio' => 400, 'rules_price_max_ratio' => 20), $current);
check_same($clean['rules_price_min_ratio'], 20, 'sanitize_settings(): an inverted ratio window is swapped (min)');
check_same($clean['rules_price_max_ratio'], 400, 'sanitize_settings(): an inverted ratio window is swapped (max)');

$clean = Bundles::sanitize_settings(array('discount_type' => 'percent', 'discount_value' => 0.001), $current);
check_same($clean['discount_value'], 0.01, 'sanitize_settings(): percent floor is 0.01');

$clean = Bundles::sanitize_settings(array('discount_type' => 'fixed', 'discount_value' => 9999999), $current);
check_same($clean['discount_value'], 1000000.0, 'sanitize_settings(): fixed discount is capped at 1 000 000');

$clean = Bundles::sanitize_settings(array('discount_type' => 'fixed', 'discount_value' => -40), $current);
check_same($clean['discount_value'], 0.0, 'sanitize_settings(): fixed discount never goes negative');

$clean = Bundles::sanitize_settings(array('discount_type' => 'FIXED', 'max_qty' => 0), $current);
check_same($clean['discount_type'], 'fixed', 'sanitize_settings(): the discount type is lower-cased');
check_same($clean['max_qty'], 1, 'sanitize_settings(): max_qty floor is 1');

$clean = Bundles::sanitize_settings(array('placement' => 'nope', 'rules_source' => 'nope', 'rules_fallback' => 'nope'), $current);
check_same($clean['placement'], 'after_add_to_cart', 'sanitize_settings(): unknown placement falls back');
check_same($clean['rules_source'], 'auto', 'sanitize_settings(): unknown rule source falls back to auto');
check_same($clean['rules_fallback'], 'cross_sells', 'sanitize_settings(): unknown fallback falls back to cross-sells');

$clean = Bundles::sanitize_settings(
    array('enabled' => 'yes', 'show_secondary' => 'on', 'show_savings' => 0, 'added_notice' => str_repeat('a', 400)),
    $current
);
check_same($clean['enabled'], true, 'sanitize_settings(): "yes" enables the feature');
check_same($clean['show_secondary'], true, 'sanitize_settings(): "on" enables the secondary row');
check_same($clean['show_savings'], false, 'sanitize_settings(): 0 disables the savings line');
check_same(strlen($clean['added_notice']), 300, 'sanitize_settings(): notice text is capped at 300 characters');

// ---- get_rules(): corrupt meta and row normalization ---------------------------------

$GLOBALS['adc_meta'][120][Bundles::META_KEY] = 'corrupt';
check_same(Bundles::get_rules(120), array(), 'get_rules(): corrupt meta yields no rules (no fatal)');
check_same(Bundles::get_rules(0), array(), 'get_rules(): a non-product id yields no rules');

product(20, 120.0);
product(30, 0.0, 'variable', array(301, 302));
product(301, 40.0, 'variation');
product(302, 60.0, 'variation');
product(40, 70.0);
product(50, 500.0);

rules(121, array(
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 20, 'discount_type' => 'fixed', 'discount_value' => 10, 'junk' => 'x'),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 30, 'variation_pick' => 'cheapest', 'secondary' => true),
    array('enabled' => true, 'mode' => 'auto', 'extra_id' => 40),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 50),
));
$rows = Bundles::get_rules(121);
check_same(count($rows), Bundles::MAX_RULES, 'get_rules(): the rule list is capped at MAX_RULES');
check_same($rows[0]['discount_type'], 'fixed', 'get_rules(): a per-rule discount override survives');
check_same($rows[0]['discount_value'], 10.0, 'get_rules(): the per-rule discount value survives');
check_same(array_key_exists('junk', $rows[0]), false, 'get_rules(): unknown row keys are dropped');
check_same($rows[1]['discount_value'], null, 'get_rules(): an absent override stays null (inherits the global value)');
check_same($rows[1]['discount_type'], '', 'get_rules(): an absent override type stays empty');
check_same($rows[2]['mode'], 'auto', 'get_rules(): the auto row is kept');
check_same($rows[2]['extra_id'], 0, 'get_rules(): an auto row never carries an extra id');

// ---- sanitize_bundles() -------------------------------------------------------------

$clean = Bundles::sanitize_bundles(array(
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 121),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 20),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 20),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 20, 'variation_id' => 5, 'variation_pick' => 'cheapest'),
    array('enabled' => true, 'mode' => 'auto'),
    array('enabled' => true, 'mode' => 'auto'),
    array('enabled' => false, 'mode' => 'manual', 'extra_id' => 999),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 0),
    'not-a-row',
), 121);
check_same(array_map(static fn (array $row): string => 'auto' === $row['mode'] ? 'auto' : (string) $row['extra_id'], $clean), array('20', 'auto'), 'sanitize_bundles(): self-reference, duplicates, invalid and repeated auto rows are dropped');
check_same($clean[0]['enabled'], true, 'sanitize_bundles(): the kept manual row stays enabled');

$clean = Bundles::sanitize_bundles(array(
    array('enabled' => false, 'mode' => 'manual', 'extra_id' => 20),
), 122);
check_same(count($clean), 1, 'sanitize_bundles(): a disabled row is kept');
check_same($clean[0]['enabled'], false, 'sanitize_bundles(): a disabled row keeps enabled=false');

$clean = Bundles::sanitize_bundles(array(
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 30, 'variation_pick' => 'specific', 'variation_id' => 301),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 30, 'variation_pick' => 'specific', 'variation_id' => 999, 'secondary' => true),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 30, 'variation_pick' => 'expensive', 'secondary' => true),
), 123);
check_same(count($clean), 2, 'sanitize_bundles(): a foreign variation is rejected, the usable row kept');
check_same($clean[0]['variation_id'], 301, 'sanitize_bundles(): a specific variation owned by the parent is kept');
check_same($clean[0]['secondary'], false, 'sanitize_bundles(): the first row is not secondary');
check_same($clean[1]['secondary'], true, 'sanitize_bundles(): only one row keeps the secondary flag');
check_same($clean[1]['variation_pick'], 'expensive', 'sanitize_bundles(): the second row keeps its own variation pick');

$clean = Bundles::sanitize_bundles(array(
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 30, 'variation_pick' => 'cheapest', 'variation_id' => 301),
), 124);
check_same($clean[0]['variation_id'], 0, 'sanitize_bundles(): a cheapest pick drops the stored variation id');

product(125, 100.0);
product(126, 90.0, 'simple', array(), array('visible' => false));
product(127, 0.0, 'variable', array(1271), array('visible' => false));
product(1271, 30.0, 'variation');
$clean = Bundles::sanitize_bundles(array(
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 126),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 127, 'variation_pick' => 'cheapest'),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 20),
), 125);
check_same(count($clean), 1, 'sanitize_bundles(): catalog-hidden extras are rejected');
check_same($clean[0]['extra_id'], 20, 'sanitize_bundles(): the catalog-visible extra is kept');

$clean = Bundles::sanitize_bundles(array(
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 20),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 30),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 40),
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 50),
), 128);
check_same(count($clean), 3, 'sanitize_bundles(): at most three rules are stored');

product(129, 100.0);
product(1291, 55.0, 'simple', array(), array('purchasable' => false));
$clean = Bundles::sanitize_bundles(array(
    array('enabled' => true, 'mode' => 'manual', 'extra_id' => 1291),
), 129);
check_same($clean, array(), 'sanitize_bundles(): a non-purchasable extra is rejected');

// =======================================================================================
// 3. resolve_for_product(): slots, gating, fallback
// =======================================================================================

enable(array('enabled' => false));
product(130, 100.0);
rules(130, array(manual_rule(20)));
check_same(Bundles::resolve_for_product(130), array(), 'resolve_for_product(): the master switch off yields no rows');
check_same(Bundles::resolved_rules(130), array(), 'resolved_rules(): the master switch off yields no pricing rows');

enable();
product(131, 100.0);
rules(131, array(manual_rule(20)));
$rows = Bundles::resolve_for_product(131);
check_same(count($rows), 1, 'resolve_for_product(): a manual rule resolves one row');
check_same($rows[0], array(
    'rule_index'         => 0,
    'secondary'          => false,
    'main_id'            => 131,
    'variation_id'       => 0,
    'extra_id'           => 20,
    'extra_variation_id' => 0,
    'discount_type'      => 'percent',
    'discount_value'     => 5.0,
), 'resolve_for_product(): the resolved row shape matches the contract');
check_same(Bundles::resolved_rules(131), array(
    array('extra_id' => 20, 'extra_variation_id' => 0, 'discount_type' => 'percent', 'discount_value' => 5.0),
), 'resolved_rules(): the pricing shape matches the contract');

product(132, 100.0);
rules(132, array(manual_rule(30, array('variation_pick' => 'cheapest'))));
$rows = Bundles::resolve_for_product(132);
check_same($rows[0]['extra_id'] ?? 0, 30, 'resolve_for_product(): a variable extra keeps its parent id');
check_same($rows[0]['extra_variation_id'] ?? 0, 301, 'resolve_for_product(): the cheapest variation is resolved');

product(133, 100.0);
rules(133, array(manual_rule(30, array('variation_pick' => 'specific', 'variation_id' => 302))));
$rows = Bundles::resolve_for_product(133);
check_same($rows[0]['extra_variation_id'] ?? 0, 302, 'resolve_for_product(): a specific variation is honoured');

product(19, 110.0, 'simple', array(), array('stock' => false));
product(134, 100.0, 'simple', array(), array('cross_sells' => array(40)));
rules(134, array(manual_rule(19)));
$rows = Bundles::resolve_for_product(134);
check_same($rows[0]['extra_id'] ?? 0, 40, 'resolve_for_product(): an unavailable manual pick falls back to a cross-sell');

enable(array('rules_fallback' => 'none'));
product(135, 100.0, 'simple', array(), array('cross_sells' => array(40)));
rules(135, array(manual_rule(19)));
check_same(Bundles::resolve_for_product(135), array(), 'resolve_for_product(): rules_fallback=none disables the whole chain');

enable(array('show_secondary' => false));
product(136, 100.0);
rules(136, array(
    manual_rule(20),
    manual_rule(40, array('secondary' => true)),
));
check_same(count(Bundles::resolve_for_product(136)), 1, 'resolve_for_product(): the secondary row is gated by show_secondary');
check_same(count(Bundles::resolved_rules(136)), 2, 'resolved_rules(): pricing still sees both enabled rules');

enable(array('show_secondary' => true, 'discount_value' => 5.0));
product(137, 100.0);
rules(137, array(
    manual_rule(40, array('secondary' => true)),
    manual_rule(20),
));
$rows = Bundles::resolve_for_product(137);
check_same(count($rows), 2, 'resolve_for_product(): a secondary rule stored first still renders two rows');
check_same($rows[0]['extra_id'], 20, 'resolve_for_product(): the primary slot comes from the secondary=false rule');
check_same($rows[0]['rule_index'], 1, 'resolve_for_product(): the primary row keeps its own rule index');
check_same($rows[0]['secondary'], false, 'resolve_for_product(): the primary row is flagged as primary');
check_same($rows[1]['extra_id'], 40, 'resolve_for_product(): the secondary row keeps the secondary rule');
check_same($rows[1]['secondary'], true, 'resolve_for_product(): the secondary row is flagged as secondary');

product(138, 100.0);
rules(138, array(manual_rule(40, array('secondary' => true))));
$rows = Bundles::resolve_for_product(138);
check_same(count($rows), 1, 'resolve_for_product(): a lone secondary rule still renders');
check_same($rows[0]['secondary'], true, 'resolve_for_product(): a lone secondary rule stays in the secondary slot');

enable();
product(139, 100.0);
rules(139, array(
    manual_rule(20),
    manual_rule(20, array('secondary' => true)),
));
check_same(count(Bundles::resolve_for_product(139)), 1, 'resolve_for_product(): the same extra is never used twice');

product(140, 100.0, 'simple', array(), array('purchasable' => false));
rules(140, array(manual_rule(20)));
check_same(Bundles::resolve_for_product(140), array(), 'resolve_for_product(): a non-purchasable main product renders nothing');

enable();
product(142, 100.0);
rules(142, array(manual_rule(19)));
$GLOBALS['adc_related'][142] = array(50);
$rows = Bundles::resolve_for_product(142);
check_same($rows[0]['extra_id'] ?? 0, 50, 'resolve_for_product(): a related product is used when no cross-sell exists');

enable(array('show_secondary' => true));
product(141, 100.0);
rules(141, array(
    manual_rule(20, array('discount_type' => 'percent', 'discount_value' => 12)),
    manual_rule(40, array('secondary' => true)),
    manual_rule(30, array('secondary' => true)),
));
$rows = Bundles::resolve_for_product(141);
check_same(count($rows), Bundles::MAX_RENDERED, 'resolve_for_product(): at most two boxes are rendered');
check_same($rows[0]['discount_value'], 12.0, 'resolve_for_product(): a per-rule discount override wins over the global value');

// =======================================================================================
// 4. find_extra_variation() and pick_auto_extra()
// =======================================================================================

check_same(Bundles::find_extra_variation(30, 'cheapest'), 301, 'find_extra_variation(): cheapest in-stock variation');
check_same(Bundles::find_extra_variation(30, 'expensive'), 302, 'find_extra_variation(): most expensive in-stock variation');
check_same(Bundles::find_extra_variation(30, 'specific'), 0, 'find_extra_variation(): specific is resolved by the caller');
check_same(Bundles::find_extra_variation(20, 'cheapest'), 0, 'find_extra_variation(): a simple product yields 0');
check_same(Bundles::find_extra_variation(0, 'cheapest'), 0, 'find_extra_variation(): id 0 yields 0');

product(303, 40.0, 'variation');
$GLOBALS['adc_products'][30]->children = array(303, 301);
check_same(Bundles::find_extra_variation(30, 'cheapest'), 301, 'find_extra_variation(): a price tie picks the lowest variation id');

product(150, 0.0, 'variable', array(1501, 1502, 1503));
product(1501, 0.0, 'variation');
product(1502, 50.0, 'variation', array(), array('stock' => false));
product(1503, 70.0, 'variation');
check_same(Bundles::find_extra_variation(150, 'cheapest'), 1503, 'find_extra_variation(): free and out-of-stock variations are skipped');

// ---- automatic picker ---------------------------------------------------------------

$GLOBALS['adc_products'] = array();

product(160, 100.0);
product(161, 105.0, 'simple', array(), array('sales' => 3));
product(162, 95.0, 'simple', array(), array('sales' => 40));
enable(array('rules_same_category' => false, 'rules_price_min_ratio' => 50, 'rules_price_max_ratio' => 150));
check_same(Bundles::pick_auto_extra(160), 162, 'pick_auto_extra(): popularity ranking picks the best seller');

// Every pick is cached per main product, so each settings scenario gets its own id.
$GLOBALS['adc_products'] = array();
product(163, 100.0);
product(164, 101.0, 'simple', array(), array('sales' => 1));
product(165, 95.0, 'simple', array(), array('sales' => 30));
enable(array('rules_same_category' => false, 'rules_orderby' => 'price_close'));
check_same(Bundles::pick_auto_extra(163), 164, 'pick_auto_extra(): price_close ranking picks the closest price');

product(166, 100.0);
enable(array('rules_same_category' => false, 'rules_orderby' => 'popularity', 'rules_price_min_ratio' => 10, 'rules_price_max_ratio' => 20));
check_same(Bundles::pick_auto_extra(166), 0, 'pick_auto_extra(): no candidate inside the ratio window yields 0');

$GLOBALS['adc_products'] = array();
product(170, 100.0);
product(171, 101.0, 'simple', array(), array('sale' => true, 'sales' => 500));
product(172, 102.0, 'simple', array(), array('sales' => 10));
enable(array('rules_same_category' => false, 'rules_exclude_sale' => true, 'rules_orderby' => 'popularity'));
check_same(Bundles::pick_auto_extra(170), 172, 'pick_auto_extra(): on-sale candidates are excluded when asked');

product(173, 100.0);
enable(array('rules_same_category' => false, 'rules_exclude_sale' => false));
check_same(Bundles::pick_auto_extra(173), 171, 'pick_auto_extra(): on-sale candidates win when the exclusion is off');

$GLOBALS['adc_products'] = array();
product(180, 100.0);
product(181, 100.0, 'simple', array(), array('sales' => 30));
product(182, 100.0, 'simple', array(), array('sales' => 20));
$GLOBALS['adc_has_term'] = array('product_cat' => array(181 => true));
enable(array('rules_same_category' => false, 'rules_exclude_categories' => array(7), 'rules_orderby' => 'popularity'));
check_same(Bundles::pick_auto_extra(180), 182, 'pick_auto_extra(): an excluded category removes the candidate');

$GLOBALS['adc_has_term'] = array();
product(183, 100.0);
enable(array('rules_same_category' => false, 'rules_orderby' => 'popularity', 'rules_exclude_products' => array(181)));
check_same(Bundles::pick_auto_extra(183), 182, 'pick_auto_extra(): excluded product ids are skipped');

product(184, 100.0);
enable(array('rules_same_category' => true, 'rules_orderby' => 'popularity'));
$GLOBALS['adc_auto_queries'] = array();
Bundles::pick_auto_extra(184);
$query = $GLOBALS['adc_auto_queries'][0] ?? array();
check_same($query['category'] ?? null, array('cat-7'), 'pick_auto_extra(): the automatic query is scoped to the main category');
check_same($query['status'] ?? null, 'publish', 'pick_auto_extra(): only published products are queried');
check_same($query['stock_status'] ?? null, 'instock', 'pick_auto_extra(): only in-stock products are queried');
check(in_array(184, (array) ($query['exclude'] ?? array()), true), 'pick_auto_extra(): the main product is excluded from its own candidates');
check_same($query['orderby'] ?? null, 'popularity', 'pick_auto_extra(): the popularity ordering is passed to the query');
check_same($query['order'] ?? null, 'DESC', 'pick_auto_extra(): the popularity ordering runs descending');

check_same(Bundles::pick_auto_extra(0), 0, 'pick_auto_extra(): id 0 yields 0');
check_same(Bundles::pick_auto_extra(9999), 0, 'pick_auto_extra(): an unknown product yields 0');

$GLOBALS['adc_products'] = array();
product(190, 100.0);
rules(190, array(array('enabled' => true, 'mode' => 'auto')));
product(191, 100.0, 'simple', array(), array('sales' => 9));
enable(array('rules_same_category' => false, 'rules_orderby' => 'popularity'));
$rows = Bundles::resolve_for_product(190);
check_same($rows[0]['extra_id'] ?? 0, 191, 'resolve_for_product(): an auto rule picks the best automatic candidate');

// =======================================================================================
// 5. Cart pairing: quantities, contests and several bundles per line
// =======================================================================================

$GLOBALS['adc_products'] = array();
$GLOBALS['adc_meta'] = array();
$GLOBALS['adc_cart'] = null;

product(100, 100.0);
product(200, 80.0);
rules(100, array(manual_rule(200)));
enable();

$cart = new WC_Cart(array(
    'main'  => line(100, 3, 100.0, 'Produs A'),
    'extra' => line(200, 1, 80.0, 'Produs B'),
));
$lines = Pricing::bundle_lines($cart);
check_same($lines['main']['pairs'], 1, 'pairing: 3 mains + 1 extra earns exactly 1 pair');
check_same($lines['main']['discount'], 5.0, 'pairing: the main share is proportional to its paired subtotal');
check_same($lines['extra']['discount'], 4.0, 'pairing: the extra share closes the 9.00 pair discount');
check_same($lines['main']['bundles'][0]['fee_key'] ?? '', '100:200:0', 'pairing: the fee key is main:extra:extra_variation');
check_same($lines['main']['bundles'][0]['role'] ?? '', 'main', 'pairing: the main line is flagged as main');
check_same($lines['extra']['bundles'][0]['role'] ?? '', 'extra', 'pairing: the extra line is flagged as extra');

$cart = new WC_Cart(array(
    'main'  => line(101, 1, 100.0, 'Produs A'),
    'extra' => line(201, 3, 80.0, 'Produs B'),
));
product(101, 100.0);
product(201, 80.0);
rules(101, array(manual_rule(201)));
$lines = Pricing::bundle_lines($cart);
check_same($lines['main']['pairs'], 1, 'pairing: pairs are capped by the smaller side, so 1 main + 3 extras earns 1 pair');
check_same($lines['main']['discount'], 5.0, 'pairing: the surplus extra units are not discounted');

// Two rules sharing one main product: no unit may be discounted twice.
product(102, 100.0);
product(202, 50.0);
product(203, 50.0);
rules(102, array(manual_rule(202), manual_rule(203)));
$cart = new WC_Cart(array(
    'main'  => line(102, 1, 100.0, 'Produs A'),
    'e1'    => line(202, 1, 50.0, 'Produs B'),
    'e2'    => line(203, 1, 50.0, 'Produs C'),
));
$lines = Pricing::bundle_lines($cart);
check_same($lines['main']['pairs'], 1, 'pairing: one main unit is discounted once even with two matching rules');
check_same(count($lines['main']['bundles']), 1, 'pairing: the second rule gets no pair from the already-consumed unit');
check_same($lines['e2']['bundles'], array(), 'pairing: the second extra line stays out of the bundle');
Pricing::apply_cart_fee($cart);
check_same(count($cart->fees), 1, 'pairing: only one fee is added for the single live pair');

// Two main products contesting one extra unit: the lower main id wins.
product(103, 100.0);
product(104, 100.0);
product(204, 50.0);
rules(103, array(manual_rule(204)));
rules(104, array(manual_rule(204)));
$cart = new WC_Cart(array(
    'high'  => line(104, 1, 100.0, 'Produs D'),
    'extra' => line(204, 1, 50.0, 'Produs E'),
    'low'   => line(103, 1, 100.0, 'Produs C'),
));
$lines = Pricing::bundle_lines($cart);
check_same($lines['low']['pairs'], 1, 'pairing: the ascending main id wins a contested extra unit');
check_same($lines['high']['bundles'], array(), 'pairing: the higher main id gets no bundle');
Pricing::apply_cart_fee($cart);
check_same(count($cart->fees), 1, 'pairing: the contested extra produces a single fee');
check(str_contains($cart->fees[0]['name'] ?? '', 'Produs C'), 'pairing: the fee belongs to the winning main product');

// One cart line in two bundles: two participations, two fees, summed shares.
product(105, 100.0);
product(205, 50.0);
product(206, 50.0);
rules(105, array(manual_rule(205), manual_rule(206)));
$cart = new WC_Cart(array(
    'main' => line(105, 2, 100.0, 'Produs A'),
    'e1'   => line(205, 1, 50.0, 'Produs B'),
    'e2'   => line(206, 1, 50.0, 'Produs C'),
));
$lines = Pricing::bundle_lines($cart);
check_same(count($lines['main']['bundles']), 2, 'multi-bundle: the shared main line lists both participations');
check_same(array_column($lines['main']['bundles'], 'fee_key'), array('105:205:0', '105:206:0'), 'multi-bundle: both fee keys are kept');
check_same($lines['main']['discount'], 10.0, 'multi-bundle: the shared line sums its two shares');
check_same($lines['main']['pairs'], 2, 'multi-bundle: the shared line counts both pairs');
Pricing::apply_cart_fee($cart);
check_same(count($cart->fees), 2, 'multi-bundle: one fee per live bundle');
check_same($cart->fees[0]['amount'] ?? null, -7.5, 'multi-bundle: the first fee carries its own bundle amount');
check_same($cart->fees[1]['amount'] ?? null, -7.5, 'multi-bundle: the second fee carries its own bundle amount');
check($cart->fees[0]['name'] !== $cart->fees[1]['name'], 'multi-bundle: the two fees carry distinct labels');

// A line that is the extra in one bundle and the main in another.
product(106, 100.0);
product(107, 50.0);
product(207, 200.0);
rules(106, array(manual_rule(107)));
rules(107, array(manual_rule(207)));
$cart = new WC_Cart(array(
    'a' => line(106, 1, 100.0, 'Produs A'),
    'b' => line(107, 2, 50.0, 'Produs B'),
    'c' => line(207, 1, 200.0, 'Produs C'),
));
$lines = Pricing::bundle_lines($cart);
check_same(array_column($lines['b']['bundles'], 'role'), array('extra', 'main'), 'multi-role: the middle line is extra in one bundle and main in another');
check_same(array_column($lines['b']['bundles'], 'fee_key'), array('106:107:0', '107:207:0'), 'multi-role: both fee keys are recorded on the line');
check_same($lines['b']['discount'], 5.0, 'multi-role: the line sums its extra share and its main share');
check_same($lines['b']['pairs'], 2, 'multi-role: the line counts both of its pairs');
Pricing::apply_cart_fee($cart);
check_same(count($cart->fees), 2, 'multi-role: both bundles become fees');
check_same(array_sum(array_column($cart->fees, 'amount')), -20.0, 'multi-role: the fee total equals both bundle discounts');

// =======================================================================================
// 6. Cart fee shape
// =======================================================================================

product(109, 100.0);
product(209, 50.0);
rules(109, array(manual_rule(209, array('discount_type' => 'percent', 'discount_value' => 10))));
enable(array('discount_type' => 'percent', 'discount_value' => 5.0));
$cart = new WC_Cart(array(
    'main'  => line(109, 2, 100.0, 'Produs A'),
    'extra' => line(209, 2, 50.0, 'Produs B', 0, 'redus'),
));
Pricing::apply_cart_fee($cart);
check_same(count($cart->fees), 1, 'fee: exactly one fee per live bundle');
check_same($cart->fees[0]['amount'] ?? null, -30.0, 'fee: the amount is the sum of every participation of the bundle');
check_same($cart->fees[0]['taxable'] ?? null, true, 'fee: the bundle fee is taxable');
check_same($cart->fees[0]['tax_class'] ?? null, 'redus', 'fee: the fee carries the extra product tax class');
check(str_contains($cart->fees[0]['name'] ?? '', '10%'), 'fee: the label states the applied percentage');

enable(array('discount_type' => 'fixed', 'discount_value' => 12.0));
product(110, 100.0);
product(210, 50.0);
rules(110, array(manual_rule(210)));
$cart = new WC_Cart(array(
    'main'  => line(110, 1, 100.0, 'Produs A'),
    'extra' => line(210, 1, 50.0, 'Produs B'),
));
Pricing::apply_cart_fee($cart);
check_same($cart->fees[0]['amount'] ?? null, -12.0, 'fee: a fixed rule applies its amount per pair');
check(str_contains($cart->fees[0]['name'] ?? '', '12.00 lei'), 'fee: a fixed rule states the amount in the label');

enable(array('enabled' => false));
product(111, 100.0);
product(211, 50.0);
rules(111, array(manual_rule(211)));
$cart = new WC_Cart(array(
    'main'  => line(111, 1, 100.0, 'Produs A'),
    'extra' => line(211, 1, 50.0, 'Produs B'),
));
Pricing::apply_cart_fee($cart);
check_same($cart->fees, array(), 'fee: the master switch off adds no fee');

$GLOBALS['adc_cart'] = $cart;
reset_notice_flag();
check_same(capture(static fn () => Pricing::cart_notice()), '', 'notice: the master switch off prints no notice');

enable();
$cart = new WC_Cart(array());
Pricing::apply_cart_fee($cart);
check_same($cart->fees, array(), 'fee: an empty cart adds no fee');
check_same(Pricing::bundle_lines($cart), array(), 'bundle_lines(): an empty cart yields no rows');

Pricing::apply_cart_fee(new stdClass());
check(true, 'fee: a non-cart argument is ignored without errors');

// =======================================================================================
// 7. Cart notice
// =======================================================================================

product(112, 100.0);
product(212, 50.0);
product(213, 50.0);
rules(112, array(manual_rule(212), manual_rule(213)));
enable(array('cart_notice' => 'Pachet {main} + {extra}: {discount} reducere ({amount})'));
$cart = new WC_Cart(array(
    'main' => line(112, 2, 100.0, 'Produs A'),
    'e1'   => line(212, 1, 50.0, 'Produs B'),
    'e2'   => line(213, 1, 50.0, '<b>Produs C</b>'),
));
$GLOBALS['adc_cart'] = $cart;
reset_notice_flag();
$notice = capture(static fn () => Pricing::cart_notice());

check_same(substr_count($notice, 'adc-offers-bundle-notice'), 2, 'notice: one notice per live bundle');
check(str_contains($notice, 'woocommerce-info'), 'notice: the notice uses the WooCommerce info class');
check(str_contains($notice, 'role="status"'), 'notice: the notice is announced as a status message');
check(str_contains($notice, 'Pachet Produs A + Produs B'), 'notice: {main} and {extra} are replaced by the product names');
check(str_contains($notice, '5%'), 'notice: {discount} is replaced by the percentage label');
check(str_contains($notice, '7.50 lei'), 'notice: {amount} is replaced by the real saved amount');
check(str_contains($notice, '&lt;b&gt;Produs C&lt;/b&gt;'), 'notice: product names are escaped in the notice');
check(!str_contains($notice, '<b>Produs C</b>'), 'notice: raw product markup never reaches the notice');

reset_notice_flag();
enable(array('cart_notice' => 'Pachet {main} + {extra} ({discount})'));
$notice = capture(static fn () => Pricing::cart_notice());
check_same(substr_count($notice, 'Economisești 7.50 lei.'), 2, 'notice: the real amount is appended when the template omits it');
check_same(capture(static fn () => Pricing::cart_notice()), '', 'notice: the notice prints once per request');

reset_notice_flag();
enable(array('cart_notice' => 'Fără locuri'));
$first = capture(static fn () => Pricing::cart_notice());
check(str_contains($first, 'Fără locuri'), 'notice: the saved template text is used verbatim');
check_same(capture(static fn () => Pricing::cart_notice()), '', 'notice: a second call in the same request stays silent');

reset_notice_flag();
enable();
$GLOBALS['adc_cart'] = new WC_Cart(array('main' => line(112, 2, 100.0, 'Produs A')));
check_same(capture(static fn () => Pricing::cart_notice()), '', 'notice: a broken pair prints nothing');

// =======================================================================================
// 8. Order persistence
// =======================================================================================

/** Order line stub: records meta and fails loudly if save() is ever called. */
final class ADC_Test_Item
{
    /** @var array<string,string> */
    public array $meta = array();

    public int $save_calls = 0;

    public function add_meta_data(string $key, string $value, bool $unique = false): void
    {
        unset($unique);
        $this->meta[$key] = $value;
    }

    public function save(): void
    {
        $this->save_calls++;
    }
}

/** Order stub: records meta and fails loudly if save() is ever called. */
final class ADC_Test_Order
{
    /** @var array<string,string> */
    public array $meta = array();

    public int $save_calls = 0;

    public function update_meta_data(string $key, string $value): void
    {
        $this->meta[$key] = $value;
    }

    public function save(): void
    {
        $this->save_calls++;
    }
}

enable(array('discount_type' => 'percent', 'discount_value' => 5.0));
$GLOBALS['adc_cart'] = $cart = new WC_Cart(array(
    'a' => line(106, 1, 100.0, 'Produs A'),
    'b' => line(107, 2, 50.0, 'Produs B'),
    'c' => line(207, 1, 200.0, 'Produs C'),
));

$item_b = new ADC_Test_Item();
Pricing::add_order_line_meta($item_b, 'b', array(), new ADC_Test_Order());
check_same($item_b->meta[Pricing::META_BUNDLE_ID] ?? null, '106:107:0,107:207:0', 'order line: _adc_bundle_id joins the unique fee keys');
check_same($item_b->meta[Pricing::META_BUNDLE_ROLE] ?? null, 'main,extra', 'order line: _adc_bundle_role lists both roles');
check_same($item_b->meta[Pricing::META_BUNDLE_DISCOUNT] ?? null, '5.00', 'order line: _adc_bundle_discount holds the summed share');
check(str_contains($item_b->meta['Pachet'] ?? '', 'Pachet:'), 'order line: the visible "Pachet" meta carries the bundle labels');
check_same(substr_count($item_b->meta['Pachet'] ?? '', 'Pachet:'), 2, 'order line: the visible meta carries one label per bundle');
check_same($item_b->save_calls, 0, 'order line: add_order_line_meta never calls save()');

$item_a = new ADC_Test_Item();
Pricing::add_order_line_meta($item_a, 'a', array(), new ADC_Test_Order());
check_same($item_a->meta[Pricing::META_BUNDLE_ID] ?? null, '106:107:0', 'order line: a single-bundle main line keeps one fee key');
check_same($item_a->meta[Pricing::META_BUNDLE_ROLE] ?? null, 'main', 'order line: a single-bundle main line is flagged main');
check_same($item_a->meta[Pricing::META_BUNDLE_DISCOUNT] ?? null, '5.00', 'order line: the main share is stored');

$item_c = new ADC_Test_Item();
Pricing::add_order_line_meta($item_c, 'c', array(), new ADC_Test_Order());
check_same($item_c->meta[Pricing::META_BUNDLE_ROLE] ?? null, 'extra', 'order line: an extra-only line is flagged extra');

$item_unbundled = new ADC_Test_Item();
Pricing::add_order_line_meta($item_unbundled, 'missing-key', array(), new ADC_Test_Order());
check_same($item_unbundled->meta, array(), 'order line: a line outside every bundle gets no meta');
Pricing::add_order_line_meta($item_unbundled, '', array(), new ADC_Test_Order());
check_same($item_unbundled->meta, array(), 'order line: an empty cart key gets no meta');
Pricing::add_order_line_meta(new stdClass(), 'a', array(), new ADC_Test_Order());
check(true, 'order line: a non-item argument is ignored');

$order = new ADC_Test_Order();
Pricing::add_order_meta($order, array());
check_same($order->meta[Pricing::META_BUNDLE_TOTAL] ?? null, '20.00', 'order meta: _adc_bundle_discount_total sums every bundle fee');
check((float) ($order->meta[Pricing::META_BUNDLE_TOTAL] ?? 0) > 0.0, 'order meta: the stored total is a positive number');
check_same($order->save_calls, 0, 'order meta: add_order_meta never calls save()');
check_same(array_keys($order->meta), array(Pricing::META_BUNDLE_TOTAL), 'order meta: only the bundle total is written');

$empty_order = new ADC_Test_Order();
$GLOBALS['adc_cart'] = new WC_Cart(array('a' => line(106, 1, 100.0, 'Produs A')));
Pricing::add_order_meta($empty_order, array());
check_same($empty_order->meta, array(), 'order meta: a cart without live bundles stores nothing');

// ---- hook registration ---------------------------------------------------------------

$GLOBALS['adc_hooks'] = array();
Pricing::boot();
Pricing::boot();
check(isset($GLOBALS['adc_hooks']['woocommerce_cart_calculate_fees']), 'boot(): the cart fee hook is registered');
check(isset($GLOBALS['adc_hooks']['woocommerce_before_cart']), 'boot(): the cart notice hook is registered');
check(isset($GLOBALS['adc_hooks']['woocommerce_before_checkout_form']), 'boot(): the checkout notice hook is registered');
check(isset($GLOBALS['adc_hooks']['woocommerce_checkout_create_order_line_item']), 'boot(): the order line persistence hook is registered');
check(isset($GLOBALS['adc_hooks']['woocommerce_checkout_create_order']), 'boot(): the order persistence hook is registered');
check_same(count($GLOBALS['adc_hooks']['woocommerce_before_cart']), 1, 'boot(): booting twice does not duplicate hooks');

$GLOBALS['adc_hooks'] = array();
Bundles::boot();
Bundles::boot();
check_same($GLOBALS['adc_hooks'], array(), 'boot(): the bundle core registers no hooks of its own');

// ---- Result --------------------------------------------------------------------------

if ($failures > 0) {
    fwrite(STDERR, "\n$failures of $checks check(s) failed\n");
    exit(1);
}

echo "\nAll $checks offers-bundles checks passed\n";
