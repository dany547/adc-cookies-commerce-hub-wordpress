<?php
/**
 * Offline tests for the mass campaign presentation layer:
 * cart-mode notices, sale badge, banner shortcode and the anonymous
 * aggregate banner click counter.
 *
 * Run: php tests/offers-promotions-test.php
 * No WordPress, WooCommerce, database or HTTP is required: every WP/WC surface
 * the class touches is stubbed below.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('ABSPATH', '/fixture/');
define('ADC_MARKETING_VERSION', '0.0.0-test');
define('ADC_MARKETING_PLUGIN_URL', 'https://example.test/wp-content/plugins/adc-marketing/');

// ── WordPress / WooCommerce stubs ────────────────────────────────────────────

$GLOBALS['adc_promo'] = array(
    'status'       => 'active',
    'mode'         => 'cart',
    'settings'     => array(),
    'cart_saving'  => 0.0,
    'options'      => array(),
    'attachments'  => array(),
    'products'     => array(),
    'nonce_valid'  => false,
    'is_admin'     => false,
    'queried_id'   => 0,
    'hooks'        => array('action' => array(), 'filter' => array(), 'shortcode' => array()),
    'styles'       => array(),
    'scripts'      => array(),
    'inline'       => array(),
    'last_autoload' => null,
    'wc_price_html' => null,
    'kses_calls'   => array(),
);

function __(string $text, string $domain = ''): string
{
    unset($domain);

    return $text;
}

function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['adc_promo']['hooks']['action'][$hook][] = array($callback, $priority, $accepted_args);

    return true;
}

function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['adc_promo']['hooks']['filter'][$hook][] = array($callback, $priority, $accepted_args);

    return true;
}

function add_shortcode(string $tag, callable $callback): void
{
    $GLOBALS['adc_promo']['hooks']['shortcode'][$tag] = $callback;
}

function sanitize_key(string $value): string
{
    return (string) preg_replace('/[^a-z0-9_\-]/', '', strtolower($value));
}

function sanitize_text_field(mixed $value): string
{
    return is_scalar($value) ? trim(strip_tags((string) $value)) : '';
}

function absint(mixed $value): int
{
    return abs((int) $value);
}

function esc_html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function esc_attr(string $value): string
{
    return esc_html($value);
}

function esc_url(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function wp_parse_url(string $url, int $component = -1): array|string|int|false|null
{
    return parse_url($url, $component);
}

function home_url(string $path = ''): string
{
    return 'https://example.test' . $path;
}

function rest_url(string $path = ''): string
{
    return 'https://example.test/wp-json/' . $path;
}

/** WordPress-compatible add_query_arg: keeps existing query and fragment. */
function add_query_arg(array $args, string $url): string
{
    $parts = parse_url($url);
    if (!is_array($parts) || empty($parts['host'])) {
        return $url;
    }
    $query = array();
    if (isset($parts['query']) && '' !== $parts['query']) {
        parse_str((string) $parts['query'], $query);
    }
    foreach ($args as $key => $value) {
        $query[(string) $key] = (string) $value;
    }
    $out = (isset($parts['scheme']) ? (string) $parts['scheme'] : 'https') . '://' . (string) $parts['host'];
    if (isset($parts['port'])) {
        $out .= ':' . (int) $parts['port'];
    }
    $out .= isset($parts['path']) ? (string) $parts['path'] : '';
    if (array() !== $query) {
        $out .= '?' . http_build_query($query);
    }
    if (isset($parts['fragment']) && '' !== $parts['fragment']) {
        $out .= '#' . (string) $parts['fragment'];
    }

    return $out;
}

function get_option(string $key, mixed $default = false): mixed
{
    return array_key_exists($key, $GLOBALS['adc_promo']['options'])
        ? $GLOBALS['adc_promo']['options'][$key]
        : $default;
}

function update_option(string $key, mixed $value, mixed $autoload = null): bool
{
    $GLOBALS['adc_promo']['options'][$key] = $value;
    $GLOBALS['adc_promo']['last_autoload'] = $autoload;

    return true;
}

function wp_verify_nonce(mixed $nonce, string $action): bool
{
    $GLOBALS['adc_promo']['nonce_action'] = $action;

    return true === $GLOBALS['adc_promo']['nonce_valid'] && 'good' === $nonce;
}

function wp_create_nonce(string $action): string
{
    return 'nonce-' . $action;
}

function wp_json_encode(mixed $value, int $flags = 0): string|false
{
    return json_encode($value, $flags);
}

function wp_enqueue_style(mixed ...$args): void
{
    $GLOBALS['adc_promo']['styles'][] = $args;
}

function wp_enqueue_script(mixed ...$args): void
{
    $GLOBALS['adc_promo']['scripts'][] = $args;
}

function wp_add_inline_script(mixed ...$args): bool
{
    $GLOBALS['adc_promo']['inline'][] = $args;

    return true;
}

function is_admin(): bool
{
    return true === $GLOBALS['adc_promo']['is_admin'];
}

function is_product(): bool
{
    return $GLOBALS['adc_promo']['queried_id'] > 0;
}

function get_queried_object(): object
{
    $object = new stdClass();
    $object->ID = (int) $GLOBALS['adc_promo']['queried_id'];

    return $object;
}

/** Attachment fixtures: id => status|image|mime|alt. */
function get_post(int $id): object|null
{
    if (!isset($GLOBALS['adc_promo']['attachments'][$id])) {
        return null;
    }
    $fixture = $GLOBALS['adc_promo']['attachments'][$id];
    $post = new stdClass();
    $post->ID = $id;
    $post->post_type = 'attachment';
    $post->post_status = (string) $fixture['status'];

    return $post;
}

function wp_attachment_is_image(int $id): bool
{
    return !empty($GLOBALS['adc_promo']['attachments'][$id]['image']);
}

function get_post_mime_type(int $id): string|false
{
    return $GLOBALS['adc_promo']['attachments'][$id]['mime'] ?? false;
}

function get_post_meta(int $id, string $key, bool $single = false): mixed
{
    unset($single);

    return '_wp_attachment_image_alt' === $key ? (string) ($GLOBALS['adc_promo']['attachments'][$id]['alt'] ?? '') : '';
}

function wp_get_attachment_image_url(int $id, mixed $size = 'thumbnail'): string|false
{
    unset($size);

    return wp_attachment_is_image($id) ? 'https://example.test/uploads/' . $id . '.png' : false;
}

function wp_get_attachment_image(int $id, mixed $size = 'thumbnail', bool $icon = false, array $attr = array()): string
{
    unset($size, $icon);
    if (!wp_attachment_is_image($id)) {
        return '';
    }
    $class = isset($attr['class']) ? (string) $attr['class'] : 'attachment';
    $alt = isset($attr['alt']) ? (string) $attr['alt'] : '';

    return '<img class="' . esc_attr($class) . '" src="https://example.test/uploads/' . $id . '.png" alt="' . esc_attr($alt) . '" />';
}

function wc_get_product(mixed $id): object|false
{
    $key = (int) $id;

    return $GLOBALS['adc_promo']['products'][$key] ?? false;
}

function wc_price(float $value, array $args = array()): string
{
    unset($args);
    if (is_string($GLOBALS['adc_promo']['wc_price_html'] ?? null)) {
        return (string) $GLOBALS['adc_promo']['wc_price_html'];
    }

    return '<span class="woocommerce-Price-amount">' . number_format_i18n($value, 2) . ' lei</span>';
}

/**
 * Minimal kses stand-in mirroring wp_kses_post(): the standard Woo price markup
 * survives, script/style/iframe blocks and inline handlers are dropped.
 */
function wp_kses_post(string $html): string
{
    $GLOBALS['adc_promo']['kses_calls'][] = $html;

    $clean = (string) preg_replace('#<(script|style|iframe)\b[^>]*>.*?</\1>#is', '', $html);
    $clean = (string) preg_replace('#</?(script|style|iframe)\b[^>]*>#is', '', $clean);
    $clean = (string) preg_replace('/\son\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);

    return $clean;
}

function wp_strip_all_tags(string $value): string
{
    return strip_tags($value);
}

function number_format_i18n(float $number, int $decimals = 0): string
{
    return number_format($number, $decimals, ',', '.');
}

function register_rest_route(string $namespace, string $route, array $args): bool
{
    $GLOBALS['adc_promo']['routes'][$namespace . $route] = $args;

    return true;
}

function __return_true(): bool
{
    return true;
}

final class WP_Error
{
    public function __construct(
        public string $code = '',
        public string $message = '',
        public mixed $data = null
    ) {
    }
}

final class WP_REST_Response
{
    public function __construct(public mixed $data = null, public int $status = 200)
    {
    }
}

/** Minimal WP_REST_Request stand-in. */
final class ADC_Test_Promo_Request
{
    public function __construct(
        private array $params = array(),
        private array $headers = array(),
        private string $method = 'POST'
    ) {
    }

    public function get_param(string $name): mixed
    {
        return $this->params[$name] ?? null;
    }

    public function get_header(string $name): string
    {
        return (string) ($this->headers[strtolower($name)] ?? '');
    }

    public function get_method(): string
    {
        return $this->method;
    }
}

/** Mass campaign engine stand-in with the real public API and semantics. */
final class ADC_Offers_Mass_Discount
{
    public static function is_active(): bool
    {
        return 'active' === $GLOBALS['adc_promo']['status'];
    }

    public static function settings(): array
    {
        return $GLOBALS['adc_promo']['settings'];
    }

    public static function display_mode(): string
    {
        return 'cart' === $GLOBALS['adc_promo']['mode'] ? 'cart' : 'prices';
    }

    public static function discounted_price(float $regular): float
    {
        if ($regular <= 0) {
            return 0.0;
        }
        $settings = self::settings();
        $value = max(0.0, (float) ($settings['value'] ?? 0));
        if ($value <= 0.0) {
            return $regular;
        }
        $discounted = ('fixed' === ($settings['type'] ?? 'percentage'))
            ? $regular - $value
            : $regular * (1 - min(100.0, $value) / 100);

        return round(max(0.0, $discounted), 2);
    }

    public static function product_saving(object $product, int $quantity = 1): float
    {
        if (!self::is_active() || !method_exists($product, 'get_regular_price')) {
            return 0.0;
        }
        $regular = (float) $product->get_regular_price('edit');
        if ($regular <= 0) {
            return 0.0;
        }
        $sale = method_exists($product, 'get_sale_price') ? (float) $product->get_sale_price('edit') : 0.0;
        $base = ($sale > 0 && $sale < $regular) ? $sale : $regular;
        $target = min($base, self::discounted_price($regular));

        return round(max(0.0, $base - $target) * max(0, $quantity), 2);
    }

    public static function cart_saving(?object $cart = null): float
    {
        unset($cart);

        return self::is_active() ? (float) $GLOBALS['adc_promo']['cart_saving'] : 0.0;
    }
}

/** Banner slot / UTM registry stand-in. */
final class ADC_Offers_Module
{
    public static function banner_slots(): array
    {
        return array('header', 'homepage', 'sidebar', 'footer');
    }

    public static function utm_keys(): array
    {
        return array('utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id');
    }
}

/** Product fixture with the stored prices the engine reads. */
final class ADC_Test_Offer_Product
{
    public function __construct(
        private int $id,
        private float $regular,
        private float $sale = 0.0
    ) {
    }

    public function get_id(): int
    {
        return $this->id;
    }

    public function get_regular_price(string $context = 'view'): string
    {
        unset($context);

        return (string) $this->regular;
    }

    public function get_sale_price(string $context = 'view'): string
    {
        unset($context);

        return $this->sale > 0 ? (string) $this->sale : '';
    }
}

// ── Helpers ──────────────────────────────────────────────────────────────────

function adc_promo_default_settings(): array
{
    $banners = array();
    foreach (array('header', 'homepage', 'sidebar', 'footer') as $slot) {
        $banners[$slot] = array(
            'enabled'    => false,
            'image_id'   => 0,
            'link_url'   => '',
            'alt'        => '',
            'alignment'  => 'center',
            'utm_source' => '',
            'utm_medium' => '',
            'utm_campaign' => '',
            'utm_term'   => '',
            'utm_content' => '',
            'utm_id'     => '',
        );
    }

    return array(
        'enabled'                => true,
        'type'                   => 'percentage',
        'value'                  => 15.0,
        'display_mode'           => 'cart',
        'cart_notice_enabled'    => true,
        'cart_notice_text'       => 'Reducerea {discount} a fost aplicată automat în coș.',
        'product_notice_enabled' => true,
        'product_notice_text'    => 'Reducerea {discount} se aplică automat în coș.',
        'badge_image_id'         => 0,
        'badge_image_width'      => 100,
        'badge_position'         => 'theme',
        'badge_offset_x'         => 8,
        'badge_offset_y'         => 8,
        'banners'                => $banners,
    );
}

function adc_promo_reset(): void
{
    $GLOBALS['adc_promo']['status'] = 'active';
    $GLOBALS['adc_promo']['mode'] = 'cart';
    $GLOBALS['adc_promo']['settings'] = adc_promo_default_settings();
    $GLOBALS['adc_promo']['cart_saving'] = 0.0;
    $GLOBALS['adc_promo']['styles'] = array();
    $GLOBALS['adc_promo']['scripts'] = array();
    $GLOBALS['adc_promo']['inline'] = array();
    $GLOBALS['adc_promo']['kses_calls'] = array();
    $GLOBALS['product'] = null;
}

function adc_promo_set_slot(string $slot, array $overrides): void
{
    $GLOBALS['adc_promo']['settings']['banners'][$slot] = array_merge(
        $GLOBALS['adc_promo']['settings']['banners'][$slot],
        $overrides
    );
}

function adc_promo_hook(string $type, string $hook): callable
{
    $registered = $GLOBALS['adc_promo']['hooks'][$type][$hook] ?? array();
    if (array() === $registered) {
        throw new RuntimeException('Hook not registered: ' . $hook);
    }

    return $registered[0][0];
}

function adc_promo_apply_filter(string $hook, mixed $value, mixed ...$args): mixed
{
    foreach ($GLOBALS['adc_promo']['hooks']['filter'][$hook] ?? array() as [$callback]) {
        $value = $callback($value, ...$args);
    }

    return $value;
}

function adc_promo_do_action(string $hook, mixed ...$args): string
{
    ob_start();
    foreach ($GLOBALS['adc_promo']['hooks']['action'][$hook] ?? array() as [$callback, , $accepted]) {
        $callback(...array_slice($args, 0, $accepted));
    }

    return (string) ob_get_clean();
}

$failed = 0;
function check(bool $ok, string $label): void
{
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
}

// ── Fixtures ─────────────────────────────────────────────────────────────────

$GLOBALS['adc_promo']['attachments'] = array(
    10 => array('status' => 'publish', 'image' => true, 'mime' => 'image/png', 'alt' => 'Reducere 15%'),
    11 => array('status' => 'draft', 'image' => true, 'mime' => 'image/png', 'alt' => 'Ciornă'),
    12 => array('status' => 'publish', 'image' => false, 'mime' => 'image/svg+xml', 'alt' => 'Vector'),
);
$eligible = new ADC_Test_Offer_Product(101, 100.0);
$manual_sale = new ADC_Test_Offer_Product(102, 100.0, 80.0);
$second_eligible = new ADC_Test_Offer_Product(103, 50.0);
$GLOBALS['adc_promo']['products'] = array(101 => $eligible, 102 => $manual_sale, 103 => $second_eligible);

adc_promo_reset();

require dirname(__DIR__) . '/includes/class-adc-offers-promotions.php';

// ── 1. Boot ─────────────────────────────────────────────────────────────────

ADC_Offers_Promotions::boot();
ADC_Offers_Promotions::boot();
check(1 === count($GLOBALS['adc_promo']['hooks']['action']['woocommerce_single_product_summary'] ?? array()), 'product notice hook is registered once');
check(1 === count($GLOBALS['adc_promo']['hooks']['action']['woocommerce_before_cart'] ?? array()), 'cart notice hook is registered once');
check(1 === count($GLOBALS['adc_promo']['hooks']['action']['woocommerce_before_checkout_form'] ?? array()), 'checkout cart notice hook is registered once');
check(1 === count($GLOBALS['adc_promo']['hooks']['filter']['woocommerce_sale_flash'] ?? array()), 'sale flash filter is registered once');
check(1 === count($GLOBALS['adc_promo']['hooks']['action']['wp_enqueue_scripts'] ?? array()), 'frontend asset hook is registered once');
check(1 === count($GLOBALS['adc_promo']['hooks']['action']['rest_api_init'] ?? array()), 'REST registration hook is registered once');
check(isset($GLOBALS['adc_promo']['hooks']['shortcode']['adc_offers_notice']), 'manual notice shortcode is registered');
check(isset($GLOBALS['adc_promo']['hooks']['shortcode']['adc_offers_banner']), 'banner shortcode is registered');

// REST registration provides the public POST endpoint shape.
adc_promo_do_action('rest_api_init', null);
$route = $GLOBALS['adc_promo']['routes']['adc/v1/offers/banner-click'] ?? array();
check('POST' === ($route['methods'] ?? ''), 'click endpoint accepts POST only');
check(isset($route['permission_callback']) && is_callable($route['permission_callback']), 'click endpoint is public (anonymous visitors)');
check(isset($route['args']['slot'], $route['args']['nonce']), 'click endpoint declares slot and nonce arguments');

// ── 2. Inactive / scheduled / expired campaign ──────────────────────────────

$GLOBALS['adc_promo']['cart_saving'] = 25.0;
foreach (array('inactive', 'scheduled', 'expired') as $status) {
    $GLOBALS['adc_promo']['status'] = $status;
    check('' === ADC_Offers_Promotions::product_notice_html($eligible), $status . ' campaign renders no product notice');
    check('' === ADC_Offers_Promotions::cart_notice_html(), $status . ' campaign renders no cart notice');
    check('<span class="onsale">Reducere</span>' === adc_promo_apply_filter('woocommerce_sale_flash', '<span class="onsale">Reducere</span>', null, $eligible), $status . ' campaign keeps the theme sale flash');
    check(str_contains(ADC_Offers_Promotions::banner_shortcode(array('slot' => 'header')), 'adc-offers-banner-placeholder'), $status . ' campaign renders the banner placeholder');
}

adc_promo_reset();
$GLOBALS['adc_promo']['mode'] = 'prices';
$GLOBALS['adc_promo']['cart_saving'] = 25.0;
check('' === ADC_Offers_Promotions::cart_notice_html(), 'cart notice requires cart mode');

// ── 3. Cart-mode notices ────────────────────────────────────────────────────

adc_promo_reset();
$notice = ADC_Offers_Promotions::product_notice_html($eligible);
check(str_contains($notice, 'Reducerea 15% se aplică automat în coș.'), 'product notice uses the Romanian default copy with {discount} replaced');
check(str_contains($notice, 'adc-offers-notice--product'), 'product notice carries its own prefixed class');

$GLOBALS['adc_promo']['settings']['product_notice_text'] = 'Preț redus: {pret-redus}, economisești {pret-discount} ({discount})';
$notice = ADC_Offers_Promotions::product_notice_html($eligible);
check(str_contains($notice, '85,00 lei'), '{pret-redus} resolves to the campaign price');
check(str_contains($notice, '15,00 lei'), '{pret-discount} resolves to the saving');
check(str_contains($notice, '(15%)'), '{discount} resolves to the campaign rate');
check(str_contains($notice, 'adc-offers-notice__amount'), 'price tokens are wrapped in a styled amount span');

// Regression: wc_price() runs through a filter, so its HTML must be sanitized.
adc_promo_reset();
$GLOBALS['adc_promo']['settings']['product_notice_text'] = '{pret-redus} / {pret-discount}';
$GLOBALS['adc_promo']['wc_price_html'] = '<span class="woocommerce-Price-amount" onclick="steal()">85,00 lei</span><script>alert("xss")</script>';
$sanitized = ADC_Offers_Promotions::product_notice_html($eligible);
$GLOBALS['adc_promo']['wc_price_html'] = null;
check(!str_contains($sanitized, '<script'), 'script markup from a malicious wc_price filter never reaches the notice');
check(!str_contains($sanitized, 'alert('), 'script body from a filtered wc_price is dropped');
check(!str_contains(strtolower($sanitized), 'onclick'), 'inline event handlers from a filtered wc_price are dropped');
check(str_contains($sanitized, '<span class="woocommerce-Price-amount">85,00 lei</span>'), 'standard Woo price markup survives sanitization');
check(str_contains($sanitized, 'adc-offers-notice__amount'), 'sanitized price stays inside the notice amount wrapper');
$kses_price_calls = array_filter(
    $GLOBALS['adc_promo']['kses_calls'],
    static fn (string $html): bool => str_contains($html, 'woocommerce-Price-amount')
);
check(array() !== $kses_price_calls, 'filterable wc_price output is routed through wp_kses_post');

adc_promo_reset();
$GLOBALS['adc_promo']['settings']['product_notice_text'] = '<script>alert(1)</script> {discount}';
check(!str_contains(ADC_Offers_Promotions::product_notice_html($eligible), '<script>'), 'notice template is escaped before token replacement');

adc_promo_reset();
$GLOBALS['adc_promo']['settings']['product_notice_enabled'] = false;
check('' === ADC_Offers_Promotions::product_notice_html($eligible), 'disabled product notice renders nothing');

adc_promo_reset();
$GLOBALS['adc_promo']['mode'] = 'prices';
check('' === ADC_Offers_Promotions::product_notice_html($eligible), 'notices are cart-mode only');

adc_promo_reset();
check('' === ADC_Offers_Promotions::product_notice_html($manual_sale), 'manual sale lower than the campaign price gets no notice');

// ── 4. Notice hooks, shortcode and de-duplication ───────────────────────────

adc_promo_reset();
$GLOBALS['product'] = $eligible;
$printed = adc_promo_do_action('woocommerce_single_product_summary');
check(str_contains($printed, 'Reducerea 15% se aplică automat în coș.'), 'product notice prints on woocommerce_single_product_summary');
check('' === adc_promo_do_action('woocommerce_single_product_summary'), 'product notice hook never prints the same product twice');
check('' === ADC_Offers_Promotions::notice_shortcode(array('type' => 'product')), 'shortcode and hook share the de-duplication key');
check(str_contains(ADC_Offers_Promotions::notice_shortcode(array('type' => 'product', 'product_id' => '103')), 'adc-offers-notice'), 'shortcode resolves a numeric product id');

adc_promo_reset();
$GLOBALS['adc_promo']['cart_saving'] = 0.0;
check('' === ADC_Offers_Promotions::cart_notice_html(), 'cart notice requires a positive cart saving');

$GLOBALS['adc_promo']['cart_saving'] = 25.0;
$cart_notice = ADC_Offers_Promotions::cart_notice_html();
check(str_contains($cart_notice, 'Reducerea 15% a fost aplicată automat în coș.'), 'cart notice uses the Romanian default copy');
check(str_contains($cart_notice, 'adc-offers-notice--cart'), 'cart notice carries its own prefixed class');
check(str_contains(adc_promo_do_action('woocommerce_before_cart'), 'adc-offers-notice--cart'), 'cart notice prints on woocommerce_before_cart');
check('' === adc_promo_do_action('woocommerce_before_checkout_form', new stdClass()), 'cart notice does not print twice on cart + checkout');
check('' === ADC_Offers_Promotions::notice_shortcode(array('type' => 'cart')), 'cart shortcode never reprints the hook output');

$GLOBALS['adc_promo']['settings']['cart_notice_enabled'] = false;
adc_promo_reset();
$GLOBALS['adc_promo']['settings']['cart_notice_enabled'] = false;
$GLOBALS['adc_promo']['cart_saving'] = 25.0;
check('' === ADC_Offers_Promotions::cart_notice_html(), 'disabled cart notice renders nothing');

// ── 5. Sale badge and manual-sale precedence ────────────────────────────────

adc_promo_reset();
$GLOBALS['adc_promo']['mode'] = 'prices';
$theme_html = '<span class="onsale">Reducere</span>';
$label = adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible);
check(str_contains($label, 'adc-offers-sale-flash') && str_contains($label, '-15%'), 'prices mode shows the neutral campaign rate label');
check(!str_contains($label, 'onsale">Reducere'), 'label replaces the theme text only for a campaign reduction');
check($theme_html === adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $manual_sale), 'manual sale lower than the campaign keeps the theme badge');
check($theme_html === adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, null), 'missing product keeps the theme badge');

$GLOBALS['adc_promo']['settings']['type'] = 'fixed';
$GLOBALS['adc_promo']['settings']['value'] = 20.0;
$fixed = adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible);
check(str_contains($fixed, '-20,00 lei'), 'fixed campaign shows a neutral formatted amount');

adc_promo_reset();
$GLOBALS['adc_promo']['mode'] = 'cart';
check($theme_html === adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible), 'cart mode never forces a text sale flash');

// Valid published raster badge.
$GLOBALS['adc_promo']['settings']['badge_image_id'] = 10;
$GLOBALS['adc_promo']['settings']['badge_image_width'] = 999;
$badge = adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible);
check(str_contains($badge, 'adc-offers-sale-badge'), 'cart mode badges an eligible product with the configured image');
check(str_contains($badge, 'data-adc-offers-badge="400"'), 'badge width is clamped to the settings maximum');
check(str_contains($badge, 'alt="Reducere 15%"'), 'badge alt text comes from the attachment');
check(!str_contains($badge, 'class="onsale"'), 'image badge replaces the text flash instead of duplicating it');

$GLOBALS['adc_promo']['settings']['badge_position'] = 'bottom-right';
$GLOBALS['adc_promo']['settings']['badge_offset_x'] = 500;
$positioned = adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible);
check(str_contains($positioned, 'bottom:8px') && str_contains($positioned, 'right:200px'), 'badge corner offsets are clamped and positioned');

$GLOBALS['adc_promo']['settings']['badge_image_id'] = 10;
check($theme_html === adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $manual_sale), 'manual sale product never receives the campaign badge');

$GLOBALS['adc_promo']['settings']['badge_image_id'] = 11;
check($theme_html === adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible), 'draft attachment is rejected');

$GLOBALS['adc_promo']['settings']['badge_image_id'] = 12;
check($theme_html === adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible), 'non-raster (SVG) attachment is rejected');

$GLOBALS['adc_promo']['settings']['badge_image_id'] = 999;
check($theme_html === adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible), 'unknown attachment is rejected');

$GLOBALS['adc_promo']['settings']['badge_image_id'] = 10;
$GLOBALS['adc_promo']['status'] = 'expired';
check($theme_html === adc_promo_apply_filter('woocommerce_sale_flash', $theme_html, null, $eligible), 'expired campaign removes the image badge');

// ── 6. Banner shortcode and URL/UTM validation ──────────────────────────────

adc_promo_reset();
adc_promo_set_slot('header', array(
    'enabled'      => true,
    'image_id'     => 10,
    'link_url'     => 'https://shop.test/oferta?ref=abc#frag',
    'alt'          => 'Ofertă "specială"',
    'alignment'    => 'right',
    'utm_source'   => 'newsletter',
    'utm_campaign' => 'vara-2026',
    'utm_medium'   => '',
));
$banner = ADC_Offers_Promotions::banner_shortcode(array('slot' => 'header'));
check(str_contains($banner, 'adc-offers-banner--header'), 'banner renders the requested slot');
check(str_contains($banner, 'adc-offers-banner--align-right'), 'banner renders the configured alignment');
check(str_contains($banner, 'data-adc-offers-banner="header"'), 'linked banner is marked for the click counter');
check(str_contains($banner, 'utm_source=newsletter') && str_contains($banner, 'utm_campaign=vara-2026'), 'banner merges the configured UTM keys');
check(str_contains($banner, 'ref=abc'), 'banner keeps the existing query parameters');
check(str_contains($banner, '#frag'), 'banner keeps the URL fragment');
check(str_contains($banner, 'alt="Ofertă &quot;specială&quot;"'), 'banner alt text is escaped');

$GLOBALS['adc_promo']['settings']['banners']['header']['alignment'] = 'middle';
check(str_contains(ADC_Offers_Promotions::banner_shortcode(array('slot' => 'header')), 'align-center'), 'invalid alignment falls back to center');

$GLOBALS['adc_promo']['settings']['banners']['header']['link_url'] = 'javascript:alert(1)';
$unlinked = ADC_Offers_Promotions::banner_shortcode(array('slot' => 'header'));
check(!str_contains($unlinked, '<a '), 'non-http(s) banner link renders the image unlinked');
check(str_contains($unlinked, 'adc-offers-banner__img'), 'unlinked banner still renders its image');

$GLOBALS['adc_promo']['settings']['banners']['header']['link_url'] = 'https://shop.test/oferta';
$GLOBALS['adc_promo']['settings']['banners']['header']['image_id'] = 12;
check(str_contains(ADC_Offers_Promotions::banner_shortcode(array('slot' => 'header')), 'adc-offers-banner-placeholder'), 'non-raster banner image renders the placeholder');

$GLOBALS['adc_promo']['settings']['banners']['header']['image_id'] = 11;
check(str_contains(ADC_Offers_Promotions::banner_shortcode(array('slot' => 'header')), 'adc-offers-banner-placeholder'), 'unpublished banner image renders the placeholder');

$GLOBALS['adc_promo']['settings']['banners']['header']['image_id'] = 10;
check(str_contains(ADC_Offers_Promotions::banner_shortcode(array('slot' => 'sidebar')), 'adc-offers-banner-placeholder'), 'disabled slot renders the placeholder');
check(str_contains(ADC_Offers_Promotions::banner_shortcode(array('slot' => 'nope')), 'adc-offers-banner-placeholder'), 'unknown slot renders the placeholder');
check(str_contains(ADC_Offers_Promotions::banner_shortcode(array()), 'adc-offers-banner--header'), 'missing slot attribute falls back to header');

$GLOBALS['adc_promo']['status'] = 'scheduled';
check(str_contains(ADC_Offers_Promotions::banner_shortcode(array('slot' => 'header')), 'adc-offers-banner-placeholder'), 'scheduled campaign renders the placeholder');

adc_promo_reset();
check(str_contains(ADC_Offers_Promotions::banner_shortcode(array()), 'adc-offers-banner-placeholder'), 'unconfigured default slot renders the placeholder');
check('https://shop.test/oferta?ref=abc#frag' === ADC_Offers_Promotions::banner_url('https://shop.test/oferta?ref=abc#frag', array()), 'banner URL without UTM values is untouched');
check('' === ADC_Offers_Promotions::banner_url('javascript:alert(1)', array('utm_source' => 'x')), 'non-http(s) banner URL is rejected');
check('' === ADC_Offers_Promotions::banner_url('ftp://shop.test/file', array()), 'non-http scheme is rejected');
check('' === ADC_Offers_Promotions::banner_url('/relative', array()), 'relative banner URL is rejected');
check('' === ADC_Offers_Promotions::banner_url('', array('utm_source' => 'x')), 'empty banner URL is rejected');
$utm = ADC_Offers_Promotions::banner_url('https://shop.test/oferta', array('utm_source' => 'news', 'utm_id' => '', 'utm_medium' => 'email'));
check(str_contains($utm, 'utm_source=news') && str_contains($utm, 'utm_medium=email') && !str_contains($utm, 'utm_id='), 'only non-empty UTM values are merged');

// ── 7. Aggregated counters (privacy-safe, bounded) ──────────────────────────

adc_promo_reset();
check(array('header', 'homepage', 'sidebar', 'footer') === array_keys(ADC_Offers_Promotions::click_counts()), 'read API exposes one counter per slot');
check(array(0, 0, 0, 0) === array_values(ADC_Offers_Promotions::click_counts()), 'counters start at zero');

check(true === ADC_Offers_Promotions::increment_click('header'), 'known slot increments');
check(1 === ADC_Offers_Promotions::click_count('header'), 'increment is stored');
check(1 === $GLOBALS['adc_promo']['options']['adc_offers_banner_clicks_header'], 'counter is stored as an integer option');
check(false === $GLOBALS['adc_promo']['last_autoload'], 'counter option is never autoloaded');
check(false === ADC_Offers_Promotions::increment_click('nope'), 'unknown slot cannot be incremented');
check(!isset($GLOBALS['adc_promo']['options']['adc_offers_banner_clicks_nope']), 'unknown slot creates no option');

$GLOBALS['adc_promo']['options']['adc_offers_banner_clicks_footer'] = 2147483647;
check(true === ADC_Offers_Promotions::increment_click('footer'), 'counter at the bound stays usable');
check(2147483647 === ADC_Offers_Promotions::click_count('footer'), 'counter is capped at the stored maximum');

$GLOBALS['adc_promo']['options']['adc_offers_banner_clicks_sidebar'] = 'not-a-number';
check(0 === ADC_Offers_Promotions::click_count('sidebar'), 'non-numeric stored value normalizes to zero');

// ── 8. Public click endpoint ────────────────────────────────────────────────

adc_promo_reset();
$GLOBALS['adc_promo']['options'] = array();
adc_promo_set_slot('header', array(
    'enabled'  => true,
    'image_id' => 10,
    'link_url' => 'https://shop.test/oferta',
));
$GLOBALS['adc_promo']['nonce_valid'] = true;

$method = ADC_Offers_Promotions::record_click(new ADC_Test_Promo_Request(array('slot' => 'header', 'nonce' => 'good'), array(), 'GET'));
check($method instanceof WP_Error && 405 === $method->data['status'], 'GET is rejected with 405');

$unknown = ADC_Offers_Promotions::record_click(new ADC_Test_Promo_Request(array('slot' => 'nope', 'nonce' => 'good')));
check($unknown instanceof WP_Error && 403 === $unknown->data['status'], 'unknown slot is rejected');

$missing = ADC_Offers_Promotions::record_click(new ADC_Test_Promo_Request(array('slot' => 'header', 'nonce' => '')));
check($missing instanceof WP_Error && 403 === $missing->data['status'], 'missing nonce is rejected');

$invalid = ADC_Offers_Promotions::record_click(new ADC_Test_Promo_Request(array('slot' => 'header', 'nonce' => 'bad')));
check($invalid instanceof WP_Error && 403 === $invalid->data['status'], 'invalid nonce is rejected');
check('adc_offers_banner_click' === ($GLOBALS['adc_promo']['nonce_action'] ?? ''), 'nonce is verified against the banner-click action');

$cross = ADC_Offers_Promotions::record_click(new ADC_Test_Promo_Request(
    array('slot' => 'header', 'nonce' => 'good'),
    array('origin' => 'https://evil.test')
));
check($cross instanceof WP_Error && 403 === $cross->data['status'], 'cross-origin submission is rejected');

$unlinked = ADC_Offers_Promotions::record_click(new ADC_Test_Promo_Request(array('slot' => 'footer', 'nonce' => 'good')));
check($unlinked instanceof WP_Error && 403 === $unlinked->data['status'], 'slot without an active linked banner is rejected');

$success = ADC_Offers_Promotions::record_click(new ADC_Test_Promo_Request(
    array('slot' => 'header', 'nonce' => 'good'),
    array('origin' => 'https://example.test')
));
check($success instanceof WP_REST_Response && 200 === $success->status, 'valid same-origin click is accepted');
check(1 === ADC_Offers_Promotions::click_count('header'), 'accepted click increments exactly one counter');
check(0 === ADC_Offers_Promotions::click_count('homepage'), 'no other slot counter changes');

$GLOBALS['adc_promo']['nonce_valid'] = false;
$rejected = ADC_Offers_Promotions::record_click(new ADC_Test_Promo_Request(array('slot' => 'header', 'nonce' => 'good')));
check($rejected instanceof WP_Error && 403 === $rejected->data['status'], 'rejected request never increments');
check(1 === ADC_Offers_Promotions::click_count('header'), 'rejected request leaves the counter untouched');

// ── 9. Asset enqueueing ─────────────────────────────────────────────────────

adc_promo_reset();
$GLOBALS['adc_promo']['status'] = 'inactive';
adc_promo_do_action('wp_enqueue_scripts');
check(array() === $GLOBALS['adc_promo']['scripts'], 'inactive campaign enqueues nothing');
check(array() === $GLOBALS['adc_promo']['styles'], 'inactive campaign enqueues no stylesheet');

adc_promo_reset();
$GLOBALS['adc_promo']['settings']['badge_image_id'] = 10;
$GLOBALS['adc_promo']['queried_id'] = 101;
adc_promo_do_action('wp_enqueue_scripts');
check(1 === count($GLOBALS['adc_promo']['styles']), 'badge campaign enqueues the frontend stylesheet');
check(1 === count($GLOBALS['adc_promo']['scripts']), 'badge campaign enqueues the frontend script');
check(str_contains((string) ($GLOBALS['adc_promo']['inline'][0][1] ?? ''), 'ADC_OFFERS_PROMO'), 'script configuration is printed for the current product');
check(str_contains((string) ($GLOBALS['adc_promo']['inline'][0][1] ?? ''), '"productId":101'), 'badge fallback configuration is product-specific');

adc_promo_reset();
$GLOBALS['adc_promo']['settings']['badge_image_id'] = 10;
$GLOBALS['adc_promo']['queried_id'] = 102;
adc_promo_do_action('wp_enqueue_scripts');
check(array() === $GLOBALS['adc_promo']['inline'], 'manual-sale product gets no badge fallback configuration');

adc_promo_reset();
adc_promo_set_slot('header', array('enabled' => true, 'image_id' => 10, 'link_url' => 'https://shop.test/oferta'));
ADC_Offers_Promotions::banner_shortcode(array('slot' => 'header'));
check(1 === count($GLOBALS['adc_promo']['scripts']), 'linked banner enqueues the tracking script');
$inline_raw = (string) ($GLOBALS['adc_promo']['inline'][0][1] ?? '');
preg_match('/^window\.ADC_OFFERS_PROMO=(.+);$/', $inline_raw, $inline_parts);
$tracking = json_decode((string) ($inline_parts[1] ?? ''), true);
check(is_array($tracking) && str_contains((string) ($tracking['tracking']['endpoint'] ?? ''), 'adc/v1/offers/banner-click'), 'tracking configuration points at the plugin endpoint');
check(is_array($tracking) && 'nonce-adc_offers_banner_click' === ($tracking['tracking']['nonce'] ?? ''), 'tracking configuration carries the banner-click nonce');

// ── 10. Privacy and security guards in the implementation ──────────────────

$source = (string) file_get_contents(dirname(__DIR__) . '/includes/class-adc-offers-promotions.php');
check(!str_contains($source, '$wpdb'), 'no direct database access');
check(!str_contains($source, 'REMOTE_ADDR'), 'no IP address is read');
check(!str_contains($source, 'HTTP_USER_AGENT'), 'no user agent is read');
check(!str_contains($source, 'update_user_meta'), 'no user meta is written');
check(!str_contains($source, 'wp_remote_'), 'no external HTTP request');
check(!str_contains($source, 'curl_'), 'no raw curl call');
check(str_contains($source, 'get_option(') && str_contains($source, 'update_option('), 'counters use the WordPress options API');

$stored_ok = array();
$GLOBALS['adc_promo']['options'] = array();
ADC_Offers_Promotions::increment_click('header');
ADC_Offers_Promotions::increment_click('header');
ADC_Offers_Promotions::increment_click('homepage');
$stored = $GLOBALS['adc_promo']['options'];
foreach ($stored as $key => $value) {
    $stored_ok[] = str_starts_with((string) $key, 'adc_offers_banner_clicks_') && is_int($value);
}
check(array() !== $stored && !in_array(false, $stored_ok, true), 'only integer per-slot counters are persisted');
check(array('adc_offers_banner_clicks_header', 'adc_offers_banner_clicks_homepage') === array_keys($stored), 'no per-visitor, referrer or UTM data is stored');

exit($failed > 0 ? 1 : 0);
