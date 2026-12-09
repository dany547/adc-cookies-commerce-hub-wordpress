<?php
/**
 * Offline tests for the bundle box rendering (template, shortcode) and the
 * add-both-to-cart handler.
 *
 * Run: php tests/offers-bundles-render-test.php (no WordPress, no database, no network).
 *
 * The production classes are loaded for real (ADC_Offers_Bundles, ADC_Offers_Bundles_Pricing,
 * ADC_Offers_Bundles_Render, ADC_Offers_Bundles_Add) plus the real template
 * templates/offers/bundle-box.php through ADC_Template; only WordPress/WooCommerce
 * functions and product objects are stubbed. wp_safe_redirect throws a sentinel
 * exception so the handler's `exit` never runs.
 *
 * Covers: box markup (primary and secondary), the variable-main state, escaping/kses,
 * the [adc_bundle] shortcode, placement, the master switch, unavailable extras and every
 * validation/rollback path of the POST handler.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', '/fixture/');
define('ADC_MARKETING_PLUGIN_DIR', dirname(__DIR__));
define('ADC_MARKETING_PLUGIN_URL', 'https://example.test/wp-content/plugins/adc-marketing/');
define('ADC_MARKETING_VERSION', '9.9.9');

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

function esc_html__(string $text, string $domain = ''): string
{
    unset($domain);

    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_html_e(string $text, string $domain = ''): void
{
    echo esc_html__($text, $domain);
}

function esc_html(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_attr(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

function esc_url(string $url): string
{
    return htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
}

/**
 * Minimal kses stand-in: drops <script> blocks and inline event handlers.
 */
function wp_kses_post(string $html): string
{
    $GLOBALS['adc_kses_calls'] = (int) ($GLOBALS['adc_kses_calls'] ?? 0) + 1;
    $html = (string) preg_replace('#<script\b[^>]*>.*?</script>#is', '', $html);

    return (string) preg_replace('/\son\w+="[^"]*"/i', '', $html);
}

function wp_strip_all_tags(string $text): string
{
    return strip_tags($text);
}

function wp_json_encode(mixed $value): string
{
    return (string) json_encode($value);
}

function wp_trim_words(string $text, int $num_words = 5, string $more = '…'): string
{
    $words = (array) preg_split('/\s+/', trim($text));
    if (count($words) <= $num_words) {
        return $text;
    }

    return implode(' ', array_slice($words, 0, $num_words)) . $more;
}

function sanitize_text_field(string $value): string
{
    return trim((string) preg_replace('/\s+/', ' ', strip_tags($value)));
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function wp_unslash(mixed $value): mixed
{
    return is_string($value) ? stripslashes($value) : $value;
}

function number_format_i18n(float $number, int $decimals = 0): string
{
    return number_format($number, $decimals, '.', '');
}

function wc_price(float $price): string
{
    return '<span class="woocommerce-Price-amount">' . number_format($price, 2, '.', '') . ' lei</span>';
}

function wc_get_price_decimals(): int
{
    return 2;
}

function wc_format_decimal(mixed $value, int $decimals = 2): string
{
    return number_format((float) $value, $decimals, '.', '');
}

function wc_get_price_to_display(mixed $product): float
{
    return is_object($product) && method_exists($product, 'get_price') ? (float) $product->get_price() : 0.0;
}

function wc_get_formatted_variation(mixed $product, bool $flat = false, bool $include_names = true, bool $skip_attributes = false): string
{
    unset($product, $flat, $include_names, $skip_attributes);

    return 'Alb';
}

function admin_url(string $path = '', string $scheme = 'admin'): string
{
    unset($scheme);

    return 'https://example.test/wp-admin/' . $path;
}

function home_url(string $path = ''): string
{
    return 'https://example.test' . $path;
}

function wc_get_cart_url(): string
{
    return 'https://example.test/cos/';
}

function get_permalink(int $post_id): string
{
    return 'https://example.test/produs/' . $post_id . '/';
}

function wp_get_referer(): mixed
{
    return $GLOBALS['adc_referer'] ?? false;
}

function wp_enqueue_style(string $handle, string $src = '', array $deps = array(), mixed $version = false, string $media = 'all'): void
{
    unset($media);
    $GLOBALS['adc_styles'][] = array('handle' => $handle, 'src' => $src, 'deps' => $deps, 'version' => $version);
}

function wp_enqueue_script(string $handle, string $src = '', array $deps = array(), mixed $version = false, array|bool $args = array()): void
{
    $GLOBALS['adc_scripts'][] = array('handle' => $handle, 'src' => $src, 'deps' => $deps, 'version' => $version, 'args' => $args);
}

/** @var array<string,array<int,mixed>> */
function add_action(string $hook, mixed $callback, int $priority = 10, int $arguments = 1): void
{
    $GLOBALS['adc_hooks'][$hook][] = array($callback, $priority, $arguments);
}

/** Filters are recorded exactly like actions: the test calls the callback itself. */
function add_filter(string $hook, mixed $callback, int $priority = 10, int $arguments = 1): void
{
    add_action($hook, $callback, $priority, $arguments);
}

/** @var array<string,mixed> */
function add_shortcode(string $tag, mixed $callback): void
{
    $GLOBALS['adc_shortcodes'][$tag] = $callback;
}

function shortcode_atts(array $pairs, array|string $attributes, string $shortcode = ''): array
{
    unset($shortcode);
    $attributes = is_array($attributes) ? $attributes : array();
    $out = array();
    foreach ($pairs as $name => $default) {
        $out[$name] = array_key_exists($name, $attributes) ? $attributes[$name] : $default;
    }

    return $out;
}

/** Records the notice WooCommerce would show. */
function wc_add_notice(string $message, string $type = 'success', array $data = array()): void
{
    $GLOBALS['adc_notices'][] = array('message' => $message, 'type' => $type, 'data' => $data);
}

/** Sentinel: the handler redirects and then exits; the test intercepts the redirect. */
final class ADC_Test_Redirect extends Exception
{
    public function __construct(public readonly string $target)
    {
        parent::__construct('redirect to ' . $target);
    }
}

function wp_safe_redirect(string $url, int $status = 302): void
{
    unset($status);

    throw new ADC_Test_Redirect($url);
}

function current_filter(): string
{
    return (string) ($GLOBALS['adc_current_filter'] ?? '');
}

function get_stylesheet_directory(): string
{
    return '/fixture/theme-child';
}

function get_template_directory(): string
{
    return '/fixture/theme';
}

function is_product(): bool
{
    return (bool) ($GLOBALS['adc_is_product'] ?? false);
}

function get_queried_object(): mixed
{
    return $GLOBALS['adc_queried_object'] ?? null;
}

function get_post_type(mixed $post = null): string
{
    unset($post);

    return (string) ($GLOBALS['adc_post_type'] ?? '');
}

/** Minimal post object used by the current-product lookup. */
class WP_Post
{
    public function __construct(public int $ID)
    {
    }
}

/** @var array<int,WC_Product> */
$GLOBALS['adc_products'] = array();

/** @var array<int,array<string,mixed>> */
$GLOBALS['adc_meta'] = array();

/** @var array<int,int[]> */
$GLOBALS['adc_related'] = array();

$GLOBALS['adc_cart'] = null;
$GLOBALS['adc_notices'] = array();
$GLOBALS['adc_hooks'] = array();
$GLOBALS['adc_shortcodes'] = array();
$GLOBALS['adc_styles'] = array();
$GLOBALS['adc_scripts'] = array();
$GLOBALS['adc_kses_calls'] = 0;

function get_post_meta(int $post_id, string $key, bool $single = false): mixed
{
    unset($single);

    return $GLOBALS['adc_meta'][$post_id][$key] ?? '';
}

function wc_get_product(int $product_id): mixed
{
    return $GLOBALS['adc_products'][$product_id] ?? false;
}

/**
 * @return int[]
 */
function wc_get_related_products(int $product_id, int $limit = 5): array
{
    return array_slice($GLOBALS['adc_related'][$product_id] ?? array(), 0, $limit);
}

/** Product stub: the render path checks `instanceof WC_Product`. */
class WC_Product
{
    /** @var int[] */
    public array $children = array();

    public string $image = '';

    public string $description = '';

    /**
     * @param int[] $children
     */
    public function __construct(
        public int $id,
        public string $name = 'Produs',
        public float $price = 0.0,
        public string $type = 'simple',
        public int $parent = 0,
        public bool $purchasable = true,
        public bool $in_stock = true,
        public int $stock_qty = 100,
        public string $status = 'publish',
        public bool $visible = true
    ) {
        $this->children = array();
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_name(): string
    {
        return $this->name;
    }

    public function get_price(): float
    {
        return $this->price;
    }

    public function get_parent_id(): int
    {
        return $this->parent;
    }

    /**
     * @return int[]
     */
    public function get_children(): array
    {
        return $this->children;
    }

    public function is_type(string $type): bool
    {
        return $type === $this->type;
    }

    public function is_purchasable(): bool
    {
        return $this->purchasable;
    }

    public function is_in_stock(): bool
    {
        return $this->in_stock;
    }

    public function has_enough_stock(int $quantity): bool
    {
        return $this->in_stock && $this->stock_qty >= $quantity;
    }

    public function get_status(): string
    {
        return $this->status;
    }

    public function is_visible(): bool
    {
        return $this->visible;
    }

    public function is_on_sale(): bool
    {
        return false;
    }

    public function get_image(string $size = ''): string
    {
        unset($size);

        return '' !== $this->image ? $this->image : '<img src="/uploads/img-' . $this->id . '.jpg" alt="" />';
    }

    public function get_description(): string
    {
        return $this->description;
    }

    /**
     * @return int[]
     */
    public function get_cross_sell_ids(): array
    {
        return array();
    }

    public function get_total_sales(): int
    {
        return 0;
    }

    public function get_menu_order(): int
    {
        return 0;
    }
}

/** Fake cart used by the POST handler (add / set_quantity / remove). */
class WC_Cart
{
    /** @var array<string,array<string,mixed>> */
    public array $items = array();

    /** @var array<int,bool> Product ids whose add_to_cart must fail. */
    public array $fail_add = array();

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

    public function add_to_cart(int $product_id, int $quantity = 1, int $variation_id = 0, array $variation = array()): mixed
    {
        unset($variation);

        if (!empty($this->fail_add[$product_id])) {
            return false;
        }

        foreach ($this->items as $key => $item) {
            if ((int) ($item['product_id'] ?? 0) === $product_id && (int) ($item['variation_id'] ?? 0) === $variation_id) {
                $this->items[$key]['quantity'] = (int) ($item['quantity'] ?? 0) + $quantity;

                return $key;
            }
        }

        $key = 'line-' . $product_id . '-' . $variation_id;
        $this->items[$key] = array(
            'product_id'   => $product_id,
            'variation_id' => $variation_id,
            'quantity'     => $quantity,
        );

        return $key;
    }

    public function set_quantity(string $key, int $quantity, bool $refresh = true): bool
    {
        unset($refresh);
        if (!isset($this->items[$key])) {
            return false;
        }
        $this->items[$key]['quantity'] = $quantity;

        return true;
    }

    public function remove_cart_item(string $key): bool
    {
        if (!isset($this->items[$key])) {
            return false;
        }
        unset($this->items[$key]);

        return true;
    }
}

/** WC() container: the handler reads WC()->cart. */
final class ADC_Test_WC_Container
{
    public ?WC_Cart $cart = null;
}

function WC(): ADC_Test_WC_Container
{
    static $container = null;
    $container ??= new ADC_Test_WC_Container();
    $container->cart = $GLOBALS['adc_cart'] ?? null;

    return $container;
}

/**
 * WooCommerce cart loader, as called by ADC_Offers_Bundles_Add::handle() on admin-post.
 *
 * On a live site it boots the session and the cart; here it installs the cart prepared
 * by run_add_admin_post() so the scenario stays the same as a real request.
 */
function wc_load_cart(): void
{
    $GLOBALS['adc_load_cart_calls'] = (int) ($GLOBALS['adc_load_cart_calls'] ?? 0) + 1;

    if (!(($GLOBALS['adc_cart'] ?? null) instanceof WC_Cart)) {
        $stub = $GLOBALS['adc_cart_stub'] ?? null;
        $GLOBALS['adc_cart'] = $stub instanceof WC_Cart ? $stub : new WC_Cart();
    }
}

require_once ADC_MARKETING_PLUGIN_DIR . '/includes/class-adc-offers-bundles.php';
require_once ADC_MARKETING_PLUGIN_DIR . '/includes/class-adc-offers-bundles-pricing.php';
require_once ADC_MARKETING_PLUGIN_DIR . '/includes/core/class-adc-template.php';
require_once ADC_MARKETING_PLUGIN_DIR . '/includes/class-adc-offers-bundles-add.php';
require_once ADC_MARKETING_PLUGIN_DIR . '/includes/class-adc-offers-bundles-render.php';

use ADC_Offers_Bundles as Bundles;
use ADC_Offers_Bundles_Add as Add;
use ADC_Offers_Bundles_Pricing as Pricing;
use ADC_Offers_Bundles_Render as Render;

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
    $ok       = is_float($expected)
        ? is_numeric($actual) && abs((float) $actual - $expected) < 0.00001
        : $actual === $expected;
    $expected = var_export($expected, true);
    $actual   = var_export($actual, true);
    check($ok, $ok ? $label : $label . ' (expected ' . $expected . ', got ' . $actual . ')');
}

/**
 * Register a fixture product.
 *
 * @param array<string,mixed> $options
 */
function product(int $id, string $name, float $price, string $type = 'simple', array $children = array(), array $options = array()): WC_Product
{
    $product = new WC_Product(
        id: $id,
        name: $name,
        price: $price,
        type: $type,
        parent: (int) ($options['parent'] ?? 0),
        purchasable: (bool) ($options['purchasable'] ?? true),
        in_stock: (bool) ($options['stock'] ?? true),
        stock_qty: (int) ($options['stock_qty'] ?? 100),
        status: (string) ($options['status'] ?? 'publish'),
        visible: (bool) ($options['visible'] ?? true)
    );
    $product->children    = array_map('intval', $children);
    $product->image       = (string) ($options['image'] ?? '');
    $product->description = (string) ($options['description'] ?? '');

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
 * @param array<string,mixed> $options
 * @return array<string,mixed>
 */
function manual_rule(int $extra_id, array $options = array()): array
{
    return array_merge(array('enabled' => true, 'mode' => 'manual', 'extra_id' => $extra_id), $options);
}

/**
 * Enable the feature with the given overrides.
 *
 * @param array<string,mixed> $overrides
 */
function enable(array $overrides = array()): void
{
    ADC_Settings::$values = array_merge(
        array(
            'enabled'          => true,
            'discount_type'    => 'percent',
            'discount_value'   => 5.0,
            'max_qty'          => 2,
            'show_secondary'   => true,
            'show_savings'     => true,
            'placement'        => 'after_add_to_cart',
            'added_notice'     => 'Pachetul {main} + {extra} a fost adăugat. Reducerea de {discount} se aplică în coș.',
            'cart_notice'      => 'Pachet {main} + {extra}: {discount} reducere aplicată.',
        ),
        $overrides
    );
}

function capture(callable $callback): string
{
    ob_start();
    $callback();

    return (string) ob_get_clean();
}

/**
 * Decode the variation map carried by data-adc-variations.
 *
 * @return array<string,mixed>
 */
function variation_map(string $html): array
{
    if (!preg_match('/data-adc-variations="([^"]*)"/', $html, $match)) {
        return array();
    }

    $decoded = json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true);

    return is_array($decoded) ? $decoded : array();
}

/**
 * Run the POST handler, catching the redirect sentinel.
 *
 * @param array<string,mixed>              $post    Posted fields.
 * @param array<string,array<string,mixed>> $prefill Existing cart lines.
 * @param array<int,bool>                  $fail    Product ids whose add must fail.
 * @return array{redirect:?string,notices:array<int,array<string,mixed>>,cart:WC_Cart}
 */
function run_add(array $post, array $prefill = array(), array $fail = array()): array
{
    $cart            = new WC_Cart($prefill);
    $cart->fail_add  = $fail;
    $GLOBALS['adc_cart']    = $cart;
    $GLOBALS['adc_notices'] = array();
    $_POST                  = $post;

    $redirect = null;
    try {
        Add::handle();
    } catch (ADC_Test_Redirect $redirect_sentinel) {
        $redirect = $redirect_sentinel->target;
    }

    return array('redirect' => $redirect, 'notices' => $GLOBALS['adc_notices'], 'cart' => $cart);
}

/**
 * Cart quantities keyed by "product/variation".
 *
 * @return array<string,int>
 */
function cart_quantities(WC_Cart $cart): array
{
    $out = array();
    foreach ($cart->get_cart() as $item) {
        if (!is_array($item)) {
            continue;
        }
        $key       = (int) ($item['product_id'] ?? 0) . '/' . (int) ($item['variation_id'] ?? 0);
        $out[$key] = (int) ($item['quantity'] ?? 0);
    }

    return $out;
}

/**
 * Run the POST handler the way admin-post.php does it: with no cart loaded yet.
 *
 * @param array<string,mixed>               $post    Posted fields.
 * @param array<string,array<string,mixed>> $prefill Existing cart lines.
 * @param array<int,bool>                   $fail    Product ids whose add must fail.
 * @return array{redirect:?string,notices:array<int,array<string,mixed>>,cart:WC_Cart,load_cart_calls:int}
 */
function run_add_admin_post(array $post, array $prefill = array(), array $fail = array()): array
{
    $cart           = new WC_Cart($prefill);
    $cart->fail_add = $fail;

    // admin-post.php: WooCommerce has not booted the cart/session, WC()->cart is empty.
    $GLOBALS['adc_cart']            = null;
    $GLOBALS['adc_cart_stub']       = $cart;
    $GLOBALS['adc_load_cart_calls'] = 0;
    $GLOBALS['adc_notices']         = array();
    $_POST                          = $post;

    $redirect = null;
    try {
        Add::handle();
    } catch (ADC_Test_Redirect $redirect_sentinel) {
        $redirect = $redirect_sentinel->target;
    }

    return array(
        'redirect'        => $redirect,
        'notices'         => $GLOBALS['adc_notices'],
        'cart'            => $cart,
        'load_cart_calls' => (int) $GLOBALS['adc_load_cart_calls'],
    );
}

/**
 * Cart whose lines carry their product object, as WC_Cart::get_cart() does.
 *
 * @param array<string,array{product_id:int,variation_id?:int,quantity?:int}> $lines
 */
function seed_cart(array $lines): WC_Cart
{
    $items = array();

    foreach ($lines as $key => $line) {
        $product_id   = (int) ($line['product_id'] ?? 0);
        $variation_id = (int) ($line['variation_id'] ?? 0);

        $items[$key] = array(
            'product_id'   => $product_id,
            'variation_id' => $variation_id,
            'quantity'     => (int) ($line['quantity'] ?? 1),
            'data'         => $GLOBALS['adc_products'][$variation_id > 0 ? $variation_id : $product_id] ?? null,
            'key'          => $key,
        );
    }

    return new WC_Cart($items);
}

/**
 * First notice of a handler run.
 *
 * @param array{notices:array<int,array<string,mixed>>} $result
 * @return array<string,mixed>
 */
function first_notice(array $result): array
{
    return $result['notices'][0] ?? array('message' => '', 'type' => '');
}

/**
 * Posted fields for a bundle click.
 *
 * @return array<string,mixed>
 */
function bundle_post(int $main_id, int $extra_id, int $quantity = 1, int $variation_id = 0, int $extra_variation_id = 0): array
{
    return array(
        'main_id'            => (string) $main_id,
        'variation_id'       => (string) $variation_id,
        'extra_id'           => (string) $extra_id,
        'extra_variation_id' => (string) $extra_variation_id,
        'qty'                => (string) $quantity,
    );
}

// ---- Fixtures -------------------------------------------------------------------------

product(10, 'Ceașcă ceramică', 100.0);
product(22, 'Farfurie desert', 80.0);
product(33, 'Neconfigurat', 50.0);
product(99, 'Alt produs', 40.0);
product(11, 'Set de ceai', 100.0);

product(12, 'Tricou', 90.0, 'variable', array(77, 78, 79));
product(77, 'Tricou — Alb', 100.0, 'variation', array(), array('parent' => 12));
product(78, 'Tricou — Negru', 120.0, 'variation', array(), array('parent' => 12));
product(79, 'Tricou — Epuizat', 90.0, 'variation', array(), array('parent' => 12, 'stock' => false));

product(14, 'Set cadou', 60.0, 'variable', array(141));
product(141, 'Set cadou — Mare', 70.0, 'variation', array(), array('parent' => 14));
product(34, 'Ceașcă set', 40.0, 'variable', array(341, 342));
product(341, 'Ceașcă set Alb', 40.0, 'variation', array(), array('parent' => 34));
product(342, 'Ceașcă set — Negru', 60.0, 'variation', array(), array('parent' => 34));

product(23, 'Farfurie epuizată', 30.0, 'simple', array(), array('stock' => false));
product(15, 'Produs cu pachet', 100.0);
product(16, 'Produs cu extra epuizat', 100.0);
product(17, 'Produs dezactivat', 100.0);
product(
    18,
    'Ceașcă "de lux" <script>alert(1)</script>',
    100.0,
    'simple',
    array(),
    array('image' => '<img src="/uploads/ok.jpg" alt="" /><script>bad()</script>')
);

rules(10, array(manual_rule(22)));
rules(11, array(manual_rule(22), manual_rule(33, array('secondary' => true))));
rules(12, array(manual_rule(22)));
rules(14, array(manual_rule(34, array('variation_pick' => 'cheapest'))));
rules(15, array(manual_rule(22)));
rules(16, array(manual_rule(23)));
rules(17, array(manual_rule(22)));
rules(18, array(manual_rule(22)));

enable();

// =======================================================================================
// 1. Primary box markup
// =======================================================================================

$html = Render::render_html(10, 0);

check(str_contains($html, '<section class="adc-bundle"'), 'markup: the box is a section.adc-bundle');
check(str_contains($html, 'data-adc-bundle'), 'markup: the box carries data-adc-bundle');
check(str_contains($html, 'data-main-variable="0"'), 'markup: a simple main product is flagged as non-variable');
check(str_contains($html, 'aria-labelledby="adc-bundle-title-10-0"'), 'markup: the section is labelled by its own heading');
check(str_contains($html, 'class="adc-bundle__eyebrow">Pachet recomandat'), 'markup: the eyebrow reads "Pachet recomandat"');
check(str_contains($html, 'adc-bundle__item--main') && str_contains($html, 'adc-bundle__item--extra'), 'markup: both items are rendered');
check(preg_match('/class="adc-bundle__op" aria-hidden="true">\+</', $html) === 1, 'markup: the plus glyph is decorative');
check(preg_match('/class="adc-bundle__eq" aria-hidden="true">=</', $html) === 1, 'markup: the equals glyph is decorative');
check(str_contains($html, '<span class="adc-bundle__badge">-5%</span>'), 'markup: the badge states the discount');
check(str_contains($html, 'Economisești') && str_contains($html, '9.00 lei'), 'markup: the savings line shows the real amount');
check(str_contains($html, 'Reducerea se aplică automat în coș.'), 'markup: the note explains the automatic discount');

// Hidden inputs of the POST form.
check(str_contains($html, '<form class="adc-bundle__form" method="post"'), 'markup: the form posts back to admin-post');
check(str_contains($html, 'action="https://example.test/wp-admin/admin-post.php"'), 'markup: the form action is admin-post.php');
check(str_contains($html, 'name="action" value="adc_bundle_add"'), 'markup: the form posts the adc_bundle_add action');
check(str_contains($html, 'name="main_id" value="10"'), 'markup: the hidden main_id is set');
check(str_contains($html, 'name="variation_id" value="0"'), 'markup: the hidden variation_id defaults to 0');
check(str_contains($html, 'name="extra_id" value="22"'), 'markup: the hidden extra_id is set');
check(str_contains($html, 'name="extra_variation_id" value="0"'), 'markup: the hidden extra_variation_id defaults to 0');
check(str_contains($html, 'name="qty" value="2"'), 'markup: the hidden qty honours max_qty');
check(str_contains($html, 'class="button alt adc-bundle__cta" data-adc-cta>'), 'markup: the CTA is a normal enabled button');
check(str_contains($html, 'Adaugă ambele în coș'), 'markup: the primary CTA label is shown');

// Prices come from the display helpers.
check(str_contains($html, '100.00 lei'), 'markup: the main product price is rendered');
check(str_contains($html, '80.00 lei'), 'markup: the extra product price is rendered');
check(str_contains($html, '180.00 lei'), 'markup: the crossed-out pair total is rendered');
check(str_contains($html, '171.00 lei'), 'markup: the discounted pair total is rendered');
check(!str_contains($html, ' hidden'), 'markup: a simple main product hides nothing');
check(preg_match('/\sstyle\s*=/i', $html) !== 1, 'markup: no inline styles are emitted');
check(str_contains($html, 'Pachet: Ceașcă ceramică plus Farfurie desert'), 'markup: the screen-reader sentence describes the pair');
check((int) ($GLOBALS['adc_kses_calls'] ?? 0) > 0, 'markup: the image HTML is passed through wp_kses_post');

// ---- secondary row -------------------------------------------------------------------

$secondary = Render::render_html(11, 1);
check(str_contains($secondary, 'adc-bundle adc-bundle--secondary'), 'markup: the secondary row uses its own modifier class');
check(str_contains($secondary, 'A doua recomandare'), 'markup: the secondary eyebrow is different');
check(str_contains($secondary, 'Adaugă și acesta'), 'markup: the secondary CTA label is shorter');
check(str_contains($secondary, 'aria-labelledby="adc-bundle-title-11-1"'), 'markup: the secondary heading id is distinct');
check_same(Render::render_html(11, 0) !== $secondary, true, 'markup: the primary and secondary rows differ');

enable(array('show_savings' => false));
check(!str_contains(Render::render_html(11, 0), 'Economisești'), 'markup: the savings line is hidden when show_savings is off');
enable();

// =======================================================================================
// 2. Variable main product// =======================================================================================

$variable = Render::render_html(12, 0);
check(str_contains($variable, 'data-main-variable="1"'), 'variable: the main product is flagged as variable');
check(str_contains($variable, 'disabled="disabled"'), 'variable: the CTA is disabled until a variation is chosen');
check(preg_match('/data-adc-math[^>]*hidden/', $variable) === 1, 'variable: the price math is hidden');
check(preg_match('/data-adc-save[^>]*hidden/', $variable) === 1, 'variable: the savings line is hidden');
check(str_contains($variable, 'data-adc-hint'), 'variable: the hint is rendered');
check(str_contains($variable, 'Alege o variantă pentru a vedea prețul pachetului.'), 'variable: the hint explains what to do');
check(str_contains($variable, 'de la <span class="woocommerce-Price-amount">90.00 lei'), 'variable: the main price is shown as "de la"');

$map = variation_map($variable);
check_same(array_map('strval', array_keys($map)), array('77', '78'), 'variable: the variation map holds only purchasable in-stock variations');
check_same(array_key_exists('79', $map), false, 'variable: an out-of-stock variation is left out of the map');
check_same(array_key_exists('22', $map), false, 'variable: the extra product never leaks into the variation map');
check_same(array_key_exists('341', $map), false, 'variable: an extra variation never leaks into the variation map');
check_same($map['78']['variation_id'] ?? null, 78, 'variable: map entries carry the variation id');
check(str_contains((string) ($map['78']['total_html'] ?? ''), '200.00 lei'), 'variable: the map total includes the extra price');
check(str_contains((string) ($map['78']['total_now_html'] ?? ''), '190.00 lei'), 'variable: the map total applies the pair discount');
check(str_contains((string) ($map['78']['save_html'] ?? ''), '10.00 lei'), 'variable: the map exposes the saving');
check(str_contains((string) ($map['78']['image'] ?? ''), '<img'), 'variable: the map carries the variation thumbnail');

// A variable main without a single purchasable variation renders nothing.
product(19, 'Tricou epuizat', 50.0, 'variable', array(191));
product(191, 'Tricou epuizat — S', 50.0, 'variation', array(), array('parent' => 19, 'stock' => false));
rules(19, array(manual_rule(22)));
check_same(Render::render_html(19, 0), '', 'variable: a main product without a usable variation renders nothing');

// ---- extra variation binding ---------------------------------------------------------

$variation_extra = Render::render_html(14, 0);
check(str_contains($variation_extra, 'name="extra_id" value="34"'), 'extra variation: the parent id is posted as extra_id');
check(str_contains($variation_extra, 'name="extra_variation_id" value="341"'), 'extra variation: the resolved variation id is posted');
check(str_contains($variation_extra, 'Ceașcă set Alb (Alb)'), 'extra variation: the attribute summary is parenthesised after the name');
check_same(array_map('strval', array_keys(variation_map($variation_extra))), array('141'), 'extra variation: only the main product variations are mapped');

// =======================================================================================
// 3. Escaping
// =======================================================================================

$escaped = Render::render_html(18, 0);
check(!str_contains($escaped, '<script'), 'escaping: a script tag in the product name never reaches the markup');
check(str_contains($escaped, '&lt;script&gt;'), 'escaping: the product name is HTML-escaped');
check(str_contains($escaped, '&quot;de lux&quot;'), 'escaping: quotes in the product name are escaped');
check(str_contains($escaped, '<img src="/uploads/ok.jpg"'), 'escaping: allowed image markup from get_image is kept');
check(!str_contains($escaped, 'bad()'), 'escaping: the script inside the image HTML is stripped by kses');

// =======================================================================================
// 4. Placement and shortcode
// =======================================================================================

$GLOBALS['adc_hooks']      = array();
$GLOBALS['adc_shortcodes'] = array();
Render::boot();
Render::boot();
check(isset($GLOBALS['adc_shortcodes']['adc_bundle']), 'boot: the [adc_bundle] shortcode is registered');
check(isset($GLOBALS['adc_hooks']['woocommerce_after_add_to_cart_form']), 'boot: the after-add-to-cart placement is hooked');
check(isset($GLOBALS['adc_hooks']['woocommerce_after_single_product_summary']), 'boot: the after-summary placement is hooked');
check(isset($GLOBALS['adc_hooks']['admin_post_adc_bundle_add']), 'boot: the POST handler is hooked');
check(isset($GLOBALS['adc_hooks']['admin_post_nopriv_adc_bundle_add']), 'boot: the POST handler is hooked for guests too');
check_same(count($GLOBALS['adc_hooks']['woocommerce_after_add_to_cart_form']), 1, 'boot: booting twice does not duplicate hooks');

$GLOBALS['adc_current_filter'] = 'woocommerce_after_add_to_cart_form';
$GLOBALS['post']                = new WP_Post(11);
$GLOBALS['adc_post_type']       = 'product';
$placed = capture(static fn () => Render::maybe_render());
check(str_contains($placed, '<section class="adc-bundle"'), 'placement: maybe_render prints the primary box on its hook');
check(str_contains($placed, 'adc-bundle--secondary'), 'placement: maybe_render prints the secondary row when enabled');
check_same(capture(static fn () => Render::maybe_render()), '', 'placement: the box prints once per product per request');

$GLOBALS['adc_current_filter'] = 'woocommerce_after_single_product_summary';
check_same(capture(static fn () => Render::maybe_render()), '', 'placement: the non-configured hook prints nothing');
$GLOBALS['adc_current_filter'] = '';

// ---- shortcode -----------------------------------------------------------------------

$by_id = Render::shortcode(array('product_id' => 10));
check(str_contains($by_id, '<section class="adc-bundle"'), 'shortcode: the product_id attribute renders a box');
check(!str_contains($by_id, 'adc-bundle--secondary'), 'shortcode: the default bundle attribute renders the primary row only');

$GLOBALS['adc_is_product']     = false;
$GLOBALS['adc_post_type']      = 'product';
$GLOBALS['adc_queried_object'] = null;
$GLOBALS['post']               = new WP_Post(10);
$current                       = Render::shortcode(array());
check(str_contains($current, 'name="main_id" value="10"'), 'shortcode: the current product is used when product_id is missing');

$GLOBALS['adc_is_product']     = true;
$GLOBALS['adc_queried_object'] = new WP_Post(10);
$queried                       = Render::shortcode(array());
check(str_contains($queried, 'name="main_id" value="10"'), 'shortcode: the queried object is used on a product page');
$GLOBALS['adc_is_product'] = false;

$second = Render::shortcode(array('product_id' => 11, 'bundle' => '1'));
check(str_contains($second, 'adc-bundle--secondary'), 'shortcode: bundle="1" returns the secondary row');
check_same(substr_count($second, '<section class="adc-bundle'), 1, 'shortcode: bundle="1" returns a single row');
check(str_contains($second, 'name="extra_id" value="33"'), 'shortcode: the secondary row posts its own extra id');

check_same(Render::shortcode(array('product_id' => 99)), '', 'shortcode: a product without rules renders nothing');
check_same(Render::shortcode(array('product_id' => 16)), '', 'shortcode: an out-of-stock extra renders nothing');
check_same(Render::render_html(16, 0), '', 'render_html: an out-of-stock extra renders nothing');
check_same(Render::render_html(0, 0), '', 'render_html: a zero product id renders nothing');
check_same(Render::render_html(999, 0), '', 'render_html: an unknown product renders nothing');
check_same(Render::render_html(10, 1), '', 'render_html: an absent secondary row renders nothing');

$GLOBALS['adc_is_product']     = false;
$GLOBALS['adc_queried_object'] = null;
$GLOBALS['post']               = null;
check_same(Render::shortcode(array()), '', 'shortcode: no current product means no markup');

// ---- master switch --------------------------------------------------------------------

enable(array('enabled' => false));
check_same(Render::render_html(15, 0), '', 'master switch: no markup while the feature is off');
check_same(Render::shortcode(array('product_id' => 15)), '', 'master switch: the shortcode renders nothing while off');
$GLOBALS['adc_current_filter'] = 'woocommerce_after_add_to_cart_form';
check_same(capture(static fn () => Render::maybe_render()), '', 'master switch: maybe_render prints nothing while off');
$GLOBALS['adc_current_filter'] = '';
enable();

// =======================================================================================
// 5. Add-to-cart handler
// =======================================================================================

// ---- happy path: both products, qty clamped ------------------------------------------
$result = run_add(bundle_post(10, 22, 9));
check_same(cart_quantities($result['cart']), array('10/0' => 2, '22/0' => 2), 'add: both products are added with qty clamped to max_qty');
check_same($result['redirect'], wc_get_cart_url(), 'add: a successful click redirects to the cart');
check_same(first_notice($result)['type'] ?? '', 'success', 'add: a success notice is queued');
check_same(
    first_notice($result)['message'] ?? '',
    'Pachetul Ceașcă ceramică + Farfurie desert a fost adăugat. Reducerea de 5% se aplică în coș.',
    'add: the success notice fills the added_notice placeholders'
);

$result = run_add(bundle_post(10, 22, 0));
check_same(cart_quantities($result['cart']), array('10/0' => 1, '22/0' => 1), 'add: a zero quantity is clamped to one unit');

// ---- admin-post context: no cart loaded yet ------------------------------------------
// Live bug: on admin-post.php WooCommerce has not initialised WC()->cart, so the click
// used to fail with "Coșul nu este disponibil." instead of adding the bundle.
$admin = run_add_admin_post(bundle_post(10, 22, 1));
check_same($admin['load_cart_calls'], 1, 'admin-post: the handler loads the WooCommerce cart itself');
check_same(cart_quantities($admin['cart']), array('10/0' => 1, '22/0' => 1), 'admin-post: both products are added once the cart is loaded');
check_same($admin['redirect'], wc_get_cart_url(), 'admin-post: the click redirects to the cart instead of failing');
check_same(first_notice($admin)['type'] ?? '', 'success', 'admin-post: a success notice is queued');
check_same(first_notice($admin)['message'] ?? '', 'Pachetul Ceașcă ceramică + Farfurie desert a fost adăugat. Reducerea de 5% se aplică în coș.', 'admin-post: the success notice is the usual one');

// A cart that is already loaded must not be reloaded (no wc_load_cart() on the frontend).
$result = run_add(bundle_post(10, 22, 1));
check_same($GLOBALS['adc_load_cart_calls'] ?? 0, 1, 'admin-post: an already loaded cart is never reloaded');
check_same(cart_quantities($result['cart']), array('10/0' => 1, '22/0' => 1), 'admin-post: the frontend path still adds both products');

// ---- variable main product -----------------------------------------------------------
$result = run_add(bundle_post(12, 22, 1, 78));
check_same(cart_quantities($result['cart']), array('12/78' => 1, '22/0' => 1), 'add: a variable main product is added with the chosen variation');
check_same(first_notice($result)['type'] ?? '', 'success', 'add: the variable-main click succeeds');

$result = run_add(bundle_post(12, 22, 1, 0));
check_same(first_notice($result)['message'] ?? '', 'Alege o variantă pentru a adăuga pachetul în coș.', 'add: a variable main product without a variation is refused');
check_same(cart_quantities($result['cart']), array(), 'add: nothing is added without a variation');
check_same($result['redirect'], 'https://example.test/produs/12/', 'add: a failure without a referer redirects to the product permalink');

$GLOBALS['adc_referer'] = 'https://example.test/produs/12/?variation=78';
$result                 = run_add(bundle_post(12, 22, 1, 0));
check_same($result['redirect'], 'https://example.test/produs/12/?variation=78', 'add: a failure redirects back to the referring page');
$GLOBALS['adc_referer'] = false;

$result = run_add(bundle_post(12, 22, 1, 341));
check_same(first_notice($result)['message'] ?? '', 'Varianta aleasă nu aparține acestui produs.', 'add: a variation of another product is refused');
check_same(cart_quantities($result['cart']), array(), 'add: a foreign variation adds nothing');

// ---- pair validation ------------------------------------------------------------------
$result = run_add(bundle_post(10, 33));
check_same(first_notice($result)['message'] ?? '', 'Pachetul nu mai este disponibil pentru acest produs.', 'add: an unconfigured pair is refused');
check_same(cart_quantities($result['cart']), array(), 'add: an unconfigured pair adds nothing');

$result = run_add(array('main_id' => '10', 'variation_id' => '0', 'extra_id' => '0', 'extra_variation_id' => '0', 'qty' => '1'));
check_same(first_notice($result)['message'] ?? '', 'Pachetul nu a putut fi adăugat. Încearcă din nou.', 'add: missing ids are refused');
check_same(cart_quantities($result['cart']), array(), 'add: missing ids add nothing');

// ---- stale variation is re-resolved ---------------------------------------------------
$result = run_add(bundle_post(14, 34, 1, 141, 999));
check_same(cart_quantities($result['cart']), array('14/141' => 1, '34/341' => 1), 'add: a stale extra variation is re-resolved from the rule');
check_same(first_notice($result)['type'] ?? '', 'success', 'add: the stale-variation click still succeeds');

$result = run_add(bundle_post(14, 34, 1, 141, 342));
check_same(cart_quantities($result['cart']), array('14/141' => 1, '34/341' => 1), 'add: the rule binding wins over a posted extra variation');

// ---- second add fails: rollback -------------------------------------------------------
$prefilled = array('line-10-0' => array('product_id' => 10, 'variation_id' => 0, 'quantity' => 3));
$result    = run_add(bundle_post(10, 22, 1), $prefilled, array(22 => true));
check_same(first_notice($result)['message'] ?? '', 'Produsul recomandat nu a putut fi adăugat, astfel că pachetul nu a fost inclus în coș.', 'add: a failed second add reports the bundle was not added');
check_same(first_notice($result)['type'] ?? '', 'error', 'add: the rollback notice is an error');
check_same(cart_quantities($result['cart']), array('10/0' => 3), 'add: the main line is restored to its previous quantity');
check_same($result['redirect'], 'https://example.test/produs/10/', 'add: a rollback redirects back to the product page');

$result = run_add(bundle_post(10, 22, 1), array(), array(22 => true));
check_same(cart_quantities($result['cart']), array(), 'add: a main line created by the click is removed on rollback');

// ---- main add fails -------------------------------------------------------------------
$result = run_add(bundle_post(10, 22, 1), array(), array(10 => true));
check_same(first_notice($result)['message'] ?? '', 'Produsul principal nu a putut fi adăugat în coș.', 'add: a failed main add is reported');
check_same(cart_quantities($result['cart']), array(), 'add: a failed main add leaves the cart untouched');

// ---- master switch --------------------------------------------------------------------
enable(array('enabled' => false));
$result = run_add(bundle_post(17, 22, 1));
check_same(first_notice($result)['message'] ?? '', 'Pachetul nu este disponibil.', 'add: the master switch off refuses the click');
check_same(cart_quantities($result['cart']), array(), 'add: the master switch off adds nothing');
check_same($result['redirect'], 'https://example.test/', 'add: the disabled path still redirects (home fallback)');
enable();

// =======================================================================================
// 6. Block-cart item data (woocommerce_get_item_data)
// =======================================================================================

$GLOBALS['adc_hooks'] = array();
Pricing::boot();
Pricing::boot();
check(isset($GLOBALS['adc_hooks']['woocommerce_get_item_data']), 'item data: the woocommerce_get_item_data filter is hooked');
check_same($GLOBALS['adc_hooks']['woocommerce_get_item_data'][0][1] ?? null, 20, 'item data: the filter runs at priority 20');
check_same($GLOBALS['adc_hooks']['woocommerce_get_item_data'][0][2] ?? null, 2, 'item data: the filter accepts the row list and the cart item');
check_same(count($GLOBALS['adc_hooks']['woocommerce_get_item_data']), 1, 'item data: booting twice does not duplicate the filter');

// One bundle first (10 + 22), so both of its lines are asserted on their own.
$GLOBALS['adc_cart'] = seed_cart(
    array(
        'k10' => array('product_id' => 10, 'quantity' => 1),
        'k22' => array('product_id' => 22, 'quantity' => 1),
    )
);

/**
 * Item data rows of one seeded cart line.
 *
 * @return array<int,array<string,mixed>>
 */
function item_rows(string $key, int $product_id): array
{
    $rows = Pricing::item_data(array(), array(
        'key'          => $key,
        'product_id'   => $product_id,
        'variation_id' => 0,
        'data'         => $GLOBALS['adc_products'][$product_id] ?? null,
    ));

    return is_array($rows) ? $rows : array();
}

$main_rows = item_rows('k10', 10);
check_same(count($main_rows), 1, 'item data: the main line of a bundle gets one "Pachet" row');
check_same($main_rows[0]['key'] ?? '', 'Pachet', 'item data: the row label is "Pachet"');
check(str_contains((string) ($main_rows[0]['value'] ?? ''), 'Ceașcă ceramică'), 'item data: the value names the bundle products');
check(str_contains((string) ($main_rows[0]['value'] ?? ''), '−5%'), 'item data: the value states the discount');
check(str_contains((string) ($main_rows[0]['value'] ?? ''), 'Farfurie desert'), 'item data: the value names the extra product');
check_same(
    $main_rows[0]['value'] ?? '',
    'Ceașcă ceramică + Farfurie desert (−5%)',
    'item data: the value drops the "Pachet: " prefix the row label already states'
);
check(!str_starts_with((string) ($main_rows[0]['value'] ?? ''), 'Pachet:'), 'item data: the value never repeats the label prefix');

$extra_rows = item_rows('k22', 22);
check_same(count($extra_rows), 1, 'item data: the extra line of one bundle gets one "Pachet" row');
check_same($extra_rows[0]['key'] ?? '', 'Pachet', 'item data: the extra line row is labelled "Pachet" too');

// 10 + 22 and 11 + 22 are two bundles: the 22 line belongs to both, the 33 line to none
// (its rule never pairs).
$GLOBALS['adc_cart'] = seed_cart(
    array(
        'k10' => array('product_id' => 10, 'quantity' => 1),
        'k11' => array('product_id' => 11, 'quantity' => 1),
        'k22' => array('product_id' => 22, 'quantity' => 2),
        'k33' => array('product_id' => 33, 'quantity' => 1),
    )
);

$both_rows = item_rows('k22', 22);
check_same(count($both_rows), 2, 'item data: a line in two bundles gets two rows');
$both_values = implode(' | ', array_map(static fn (array $row): string => (string) ($row['value'] ?? ''), $both_rows));
check(str_contains($both_values, 'Ceașcă ceramică'), 'item data: the first of the two rows describes the 10 + 22 bundle');
check(str_contains($both_values, 'Set de ceai'), 'item data: the second of the two rows describes the 11 + 22 bundle');
check_same(item_rows('k33', 33), array(), 'item data: a line in no bundle gets no row');

check_same(Pricing::item_data(array(), array('product_id' => 10)), array(), 'item data: a cart item without its key is left untouched');
check_same(Pricing::item_data('unchanged', array('key' => 'k10')), 'unchanged', 'item data: non-array input is passed through');
check_same(Pricing::item_data(array('Color' => 'Blue'), array('key' => 'k33')), array('Color' => 'Blue'), 'item data: existing rows are preserved');

enable(array('enabled' => false));
check_same(item_rows('k10', 10), array(), 'item data: the master switch off adds no row');
enable();

$GLOBALS['adc_cart'] = null;

// ---- Result ---------------------------------------------------------------------------

if ($failures > 0) {
    fwrite(STDERR, "\n$failures of $checks check(s) failed\n");
    exit(1);
}

echo "\nAll $checks offers-bundles render/add checks passed\n";
