<?php
/**
 * Mass campaign presentation: cart-mode notices, sale badge, banner shortcode
 * and the anonymous aggregate banner click counter.
 *
 * Presentation only. Pricing stays in ADC_Offers_Mass_Discount, admin controls
 * stay in the Offers admin tab. Every setting read here already exists in the
 * MASS_GROUP settings registered by ADC_Offers_Module, so this class never
 * writes options and never adds admin UI.
 *
 * Privacy: the click counter stores one integer option per banner slot. No IP
 * address, user ID, user agent, referrer, cookie, UTM event or personal data is
 * ever written, and nothing is sent to an external service.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Frontend rendering for the mass campaign: notices, badge, banners, counters.
 */
final class ADC_Offers_Promotions
{
    /** Stylesheet handle owned by this feature. */
    public const STYLE_HANDLE = 'adc-offers-promotions';

    /** Script handle owned by this feature (badge fallback + click counter). */
    public const SCRIPT_HANDLE = 'adc-offers-promotions';

    /** Stylesheet path relative to the plugin root. */
    public const STYLE_PATH = 'assets/css/offers-promotions.css';

    /** Script path relative to the plugin root. */
    public const SCRIPT_PATH = 'assets/js/offers-promotions.js';

    /** Option-name prefix of the per-slot aggregate counters. */
    public const CLICK_OPTION_PREFIX = 'adc_offers_banner_clicks_';

    /** Nonce action of the public click endpoint. */
    public const CLICK_NONCE_ACTION = 'adc_offers_banner_click';

    /** REST namespace of the public click endpoint. */
    public const REST_NAMESPACE = 'adc/v1';

    /** REST route of the public click endpoint. */
    public const REST_ROUTE = '/offers/banner-click';

    /** Hard upper bound of a stored counter (32-bit signed maximum). */
    private const MAX_CLICKS = 2147483647;

    /** Badge width bounds in pixels, matching the settings sanitizer. */
    private const MIN_BADGE_WIDTH = 24;
    private const MAX_BADGE_WIDTH = 400;

    /** Badge corner offset bound in pixels. */
    private const MAX_BADGE_OFFSET = 200;

    /** Accepted campaign URL parameter names. */
    private const UTM_KEYS = array('utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id');

    /** Banner slot identifiers. */
    private const BANNER_SLOTS = array('header', 'homepage', 'sidebar', 'footer');

    /** Accepted raster mime types for badge and banner imagery. */
    private const RASTER_MIMES = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');

    /** Badge corner positions accepted by the settings sanitizer. */
    private const BADGE_POSITIONS = array('theme', 'top-left', 'top-right', 'bottom-left', 'bottom-right');

    /** Banner alignments accepted by the settings sanitizer. */
    private const ALIGNMENTS = array('left', 'center', 'right');

    private static bool $booted = false;

    /** Accumulated frontend configuration printed once per request. */
    private static array $config = array();

    /** Register the WooCommerce presentation hooks and the two public shortcodes. */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        add_action('woocommerce_single_product_summary', array(self::class, 'render_product_notice'), 11);
        add_action('woocommerce_before_cart', array(self::class, 'render_cart_notice'), 15);
        add_action('woocommerce_before_checkout_form', array(self::class, 'render_cart_notice'), 15, 1);
        add_filter('woocommerce_sale_flash', array(self::class, 'sale_flash'), 20, 3);
        add_action('wp_enqueue_scripts', array(self::class, 'enqueue_assets'), 20);
        add_action('rest_api_init', array(self::class, 'register_click_endpoint'), 10, 1);

        add_shortcode('adc_offers_notice', array(self::class, 'notice_shortcode'));
        add_shortcode('adc_offers_banner', array(self::class, 'banner_shortcode'));
    }

    // ── Campaign state ───────────────────────────────────────────────────────

    /** Whether the campaign is live right now. */
    private static function is_active(): bool
    {
        return ADC_Offers_Mass_Discount::is_active();
    }

    /** Whether notices and the cart-only badge rules apply (active campaign in cart mode). */
    private static function cart_mode(): bool
    {
        return self::is_active() && 'cart' === ADC_Offers_Mass_Discount::display_mode();
    }

    /** Current MASS_GROUP settings. */
    private static function settings(): array
    {
        $settings = ADC_Offers_Mass_Discount::settings();

        return is_array($settings) ? $settings : array();
    }

    /** Supported banner slots, shared with the settings sanitizer. */
    private static function slots(): array
    {
        if (class_exists('ADC_Offers_Module')) {
            $slots = ADC_Offers_Module::banner_slots();
            if (is_array($slots) && array() !== $slots) {
                return array_values($slots);
            }
        }

        return self::BANNER_SLOTS;
    }

    /** Supported campaign URL parameter names. */
    private static function utm_keys(): array
    {
        if (class_exists('ADC_Offers_Module')) {
            $keys = ADC_Offers_Module::utm_keys();
            if (is_array($keys) && array() !== $keys) {
                return array_values($keys);
            }
        }

        return self::UTM_KEYS;
    }

    /**
     * Whether the campaign actually reduces this product.
     *
     * ADC_Offers_Mass_Discount::product_saving() already implements the
     * manual-sale precedence, so a product with a lower manual sale price
     * reports a zero saving and keeps its original theme markup.
     */
    private static function receives_campaign_saving(mixed $product): bool
    {
        if (!self::is_active() || !is_object($product)) {
            return false;
        }

        return ADC_Offers_Mass_Discount::product_saving($product, 1) > 0;
    }

    // ── Notices ──────────────────────────────────────────────────────────────

    /** Print the single-product notice where the theme runs the product summary hook. */
    public static function render_product_notice(): void
    {
        self::print_html(self::notice_print('product'));
    }

    /** Print the cart notice on the cart and (classic) checkout pages. */
    public static function render_cart_notice(mixed $checkout = null): void
    {
        unset($checkout);
        self::print_html(self::notice_print('cart'));
    }

    /**
     * [adc_offers_notice type="product|cart" product_id="0"]
     *
     * Manual placement for page-builder layouts that never run the WooCommerce
     * template hooks. The manual switch on the settings page still applies and
     * the same notice is never printed twice on one request.
     */
    public static function notice_shortcode(array|string $atts = array()): string
    {
        $atts = is_array($atts) ? $atts : array();
        $raw_type = $atts['type'] ?? 'product';
        $type = is_scalar($raw_type) ? sanitize_key((string) $raw_type) : 'product';

        if ('cart' === $type) {
            return self::notice_print('cart');
        }

        $raw_id = $atts['product_id'] ?? 0;
        $product_id = is_scalar($raw_id) ? absint($raw_id) : 0;

        return self::notice_print('product', $product_id > 0 ? $product_id : null);
    }

    /** Product notice HTML, or '' when it must not render. */
    public static function product_notice_html(mixed $product = null): string
    {
        if (!self::cart_mode() || !self::notice_enabled('product_notice_enabled')) {
            return '';
        }

        $product = self::resolve_product($product);
        if (!self::receives_campaign_saving($product)) {
            return '';
        }

        $text = self::notice_text(
            'product_notice_text',
            __('Reducerea {discount} se aplică automat în coș.', 'adc-marketing'),
            $product
        );

        return '' === $text ? '' : self::notice_markup($text, 'product');
    }

    /** Cart notice HTML, or '' when the cart holds nothing the campaign reduces. */
    public static function cart_notice_html(): string
    {
        if (!self::cart_mode() || !self::notice_enabled('cart_notice_enabled')) {
            return '';
        }

        $saving = ADC_Offers_Mass_Discount::cart_saving(null);
        if ($saving <= 0) {
            return '';
        }

        $text = self::notice_text(
            'cart_notice_text',
            __('Reducerea {discount} a fost aplicată automat în coș.', 'adc-marketing'),
            null
        );

        return '' === $text ? '' : self::notice_markup($text, 'cart');
    }

    /**
     * Notice HTML at most once per product (or once for the cart) per request,
     * so the automatic hook and the shortcode can coexist on one page.
     */
    public static function notice_print(string $type = 'product', mixed $product = null): string
    {
        static $printed = array();

        $type = 'cart' === $type ? 'cart' : 'product';
        if ('cart' === $type) {
            $key = 'cart';
            $html = self::cart_notice_html();
        } else {
            $resolved = self::resolve_product($product);
            $key = 'product:' . self::product_key($resolved);
            $html = self::product_notice_html($resolved);
        }

        if ('' === $html || isset($printed[$key])) {
            return '';
        }

        $printed[$key] = true;

        return $html;
    }

    /** Whether one cart-mode notice switch is on. */
    private static function notice_enabled(string $key): bool
    {
        $settings = self::settings();
        if (!array_key_exists($key, $settings)) {
            return true;
        }

        return in_array($settings[$key], array(true, 1, '1', 'yes', 'on'), true);
    }

    /**
     * Notice text with its tokens replaced and the visible copy escaped first.
     *
     * The template is escaped before the token markup is inserted, so an
     * administrator-entered text can never inject markup of its own.
     */
    private static function notice_text(string $key, string $default, mixed $product): string
    {
        $settings = self::settings();
        $raw = isset($settings[$key]) && is_scalar($settings[$key]) ? trim((string) $settings[$key]) : '';
        if ('' === $raw) {
            $raw = $default;
        }

        $tokens = self::notice_tokens($product);

        return str_replace(array_keys($tokens), array_values($tokens), esc_html($raw));
    }

    /**
     * Token replacements for a notice text.
     *
     * {discount} is the campaign rate label, {pret-redus} the campaign price and
     * {pret-discount} the saving — for the product when one is supplied and for
     * the whole cart otherwise.
     *
     * @return array<string,string>
     */
    private static function notice_tokens(mixed $product): array
    {
        $final = 0.0;
        $saving = 0.0;

        if (is_object($product)) {
            $regular = self::regular_price($product);
            if ($regular > 0) {
                $final = ADC_Offers_Mass_Discount::discounted_price($regular);
                $saving = max(0.0, $regular - $final);
            }
        } else {
            $saving = ADC_Offers_Mass_Discount::cart_saving(null);
            if (function_exists('WC') && WC()->cart && method_exists(WC()->cart, 'get_subtotal')) {
                $final = (float) WC()->cart->get_subtotal();
            }
        }

        $amount = static function (float $value): string {
            $price = function_exists('wc_price') ? self::sanitize_price_html((string) wc_price($value)) : esc_html(self::format_number($value));

            return '<span class="adc-offers-notice__amount">' . $price . '</span>';
        };

        return array(
            '{discount}'       => esc_html(self::discount_label()),
            '{pret-redus}'     => $final > 0 ? $amount($final) : '',
            '{pret-discount}'  => $saving > 0 ? $amount($saving) : '',
        );
    }

    /**
     * Sanitize filterable wc_price() markup before it enters echoed notice HTML.
     *
     * wc_price() runs through the wc_price filter, which any plugin or theme can
     * hook. The output therefore uses the post-content allowlist: the standard
     * Woo price markup (<span class="woocommerce-Price-amount">, <del>, <ins>,
     * <bdi>) survives, scripts and inline handlers do not.
     */
    private static function sanitize_price_html(string $html): string
    {
        if (function_exists('wp_kses_post')) {
            return (string) wp_kses_post($html);
        }

        return function_exists('wp_strip_all_tags') ? wp_strip_all_tags($html) : '';
    }

    /** Notice wrapper: own prefixed classes, no theme toast classes. */
    private static function notice_markup(string $text, string $type): string
    {
        self::enqueue_style();

        return '<div class="adc-offers-notice adc-offers-notice--' . esc_attr($type) . '" role="status">'
            . '<span class="adc-offers-notice__text">' . $text . '</span>'
            . '</div>';
    }

    /** Echo already-escaped notice markup. */
    private static function print_html(string $html): void
    {
        if ('' === $html) {
            return;
        }

        // Escaped in notice_text() / notice_tokens(): template text via esc_html(),
        // token markup built here from WC price HTML only.
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    /** Stable de-duplication key of a product. */
    private static function product_key(mixed $product): string
    {
        if (is_object($product) && method_exists($product, 'get_id')) {
            return (string) (int) $product->get_id();
        }

        return is_object($product) ? 'obj-' . spl_object_id($product) : 'none';
    }

    /** Resolve a product argument, the global product or the queried product. */
    private static function resolve_product(mixed $product = null): mixed
    {
        if (is_object($product)) {
            return $product;
        }
        if (is_numeric($product)) {
            return function_exists('wc_get_product') ? wc_get_product((int) $product) : null;
        }

        global $product;
        if (is_object($product)) {
            return $product;
        }

        if (function_exists('wc_get_product') && function_exists('get_the_ID')) {
            return wc_get_product((int) get_the_ID());
        }

        return null;
    }

    /** Stored regular price, with the variation-minimum fallback. */
    private static function regular_price(mixed $product, bool $allow_fallback = true): float
    {
        if (!is_object($product) || !method_exists($product, 'get_regular_price')) {
            return 0.0;
        }

        // Read the stored value: the "view" context may already carry campaign prices.
        $regular = (float) $product->get_regular_price('edit');
        if ($regular > 0 || !$allow_fallback || !method_exists($product, 'get_variation_regular_price')) {
            return max(0.0, $regular);
        }

        return max(0.0, (float) $product->get_variation_regular_price('min', true));
    }

    // ── Sale badge and sale flash ────────────────────────────────────────────

    /**
     * Replace the native WooCommerce sale flash with the configured image badge,
     * or — in "prices" mode only — with a neutral campaign rate label.
     *
     * Products the campaign does not reduce (inactive campaign, higher campaign
     * price than the manual sale price, no campaign saving) keep the theme's own
     * markup untouched, so unrelated or manual-sale badges are never replaced.
     *
     * @param mixed $html    Theme/Core sale-flash markup.
     * @param mixed $post    Post object (unused).
     * @param mixed $product Product the flash belongs to.
     * @return mixed Original markup or campaign markup.
     */
    public static function sale_flash(mixed $html, mixed $post = null, mixed $product = null): mixed
    {
        unset($post);

        if (!self::is_active()) {
            return $html;
        }

        $badge = self::sale_badge_html($product);
        if ('' !== $badge) {
            return $badge;
        }

        // Cart mode never forces a text badge: the price on the page is unchanged.
        if ('prices' !== ADC_Offers_Mass_Discount::display_mode()) {
            return $html;
        }

        if (!self::receives_campaign_saving($product)) {
            return $html;
        }

        return '<span class="onsale adc-offers-sale-flash">-' . esc_html(self::discount_label()) . '</span>';
    }

    /** Image badge markup for an eligible product, or '' when it does not apply. */
    public static function sale_badge_html(mixed $product = null): string
    {
        $config = self::badge_config();
        if (array() === $config || !self::receives_campaign_saving($product)) {
            return '';
        }

        $width = (int) $config['width'];
        $wrap_style = sprintf(
            'display:inline-block;vertical-align:middle;width:%1$dpx;max-width:100%%;height:auto;'
            . 'margin:0;padding:0;border:0;border-radius:0;background:none;box-shadow:none;'
            . 'line-height:normal;text-indent:0;color:inherit;',
            $width
        );
        if ('theme' !== $config['position']) {
            $edges = explode('-', (string) $config['position']);
            if (2 === count($edges)) {
                $wrap_style .= 'position:absolute;top:auto;right:auto;bottom:auto;left:auto;'
                    . $edges[0] . ':' . (int) $config['offset_y'] . 'px;'
                    . $edges[1] . ':' . (int) $config['offset_x'] . 'px;';
            }
        }

        $image = function_exists('wp_get_attachment_image')
            ? wp_get_attachment_image(
                (int) $config['id'],
                array($width, $width),
                false,
                array(
                    'class'    => 'adc-offers-sale-badge__img',
                    'style'    => 'display:block;width:100%;height:auto;border-radius:0;box-shadow:none;',
                    'alt'      => (string) $config['alt'],
                    'decoding' => 'async',
                )
            )
            : '';

        if (!is_string($image) || '' === $image) {
            return '';
        }

        self::enqueue_style();

        return sprintf(
            '<span class="adc-offers-sale-badge" style="%1$s" data-adc-offers-badge="%2$d" data-adc-offers-position="%3$s">%4$s</span>',
            esc_attr($wrap_style),
            $width,
            esc_attr((string) $config['position']),
            $image
        );
    }

    /**
     * Validated badge configuration, or an empty array when no usable badge is
     * configured (inactive campaign, missing/unsupported image).
     *
     * @return array<string,mixed>
     */
    private static function badge_config(): array
    {
        if (!self::is_active()) {
            return array();
        }

        $settings = self::settings();
        $image_id = self::validate_image_id($settings['badge_image_id'] ?? 0);
        if ($image_id <= 0) {
            return array();
        }

        $url = function_exists('wp_get_attachment_image_url') ? wp_get_attachment_image_url($image_id, 'full') : '';
        if (!is_string($url) || '' === $url || !self::is_http_url($url)) {
            return array();
        }

        $width = is_numeric($settings['badge_image_width'] ?? null) ? (int) $settings['badge_image_width'] : 100;
        $width = max(self::MIN_BADGE_WIDTH, min(self::MAX_BADGE_WIDTH, $width));

        $position = in_array($settings['badge_position'] ?? 'theme', self::BADGE_POSITIONS, true)
            ? (string) $settings['badge_position']
            : 'theme';

        $alt = function_exists('get_post_meta') ? trim((string) get_post_meta($image_id, '_wp_attachment_image_alt', true)) : '';

        return array(
            'id'       => $image_id,
            'url'      => $url,
            'width'    => $width,
            'alt'      => $alt,
            'position' => $position,
            'offset_x' => self::clamp_offset($settings['badge_offset_x'] ?? 8),
            'offset_y' => self::clamp_offset($settings['badge_offset_y'] ?? 8),
        );
    }

    // ── Banner shortcode ─────────────────────────────────────────────────────

    /**
     * [adc_offers_banner slot="header|homepage|sidebar|footer"]
     *
     * Renders a responsive, optionally linked image for an active campaign and
     * an enabled slot with a valid published raster image. Every other state
     * returns an invisible spacer, so the shortcode never leaks raw text.
     */
    public static function banner_shortcode(array|string $atts = array()): string
    {
        $atts = is_array($atts) ? $atts : array();
        $raw_slot = $atts['slot'] ?? $atts['id'] ?? 'header';
        $slot = is_scalar($raw_slot) ? sanitize_key((string) $raw_slot) : 'header';

        $banner = self::banner_slot($slot);
        if (array() === $banner) {
            return self::banner_placeholder();
        }

        $image = function_exists('wp_get_attachment_image')
            ? wp_get_attachment_image(
                (int) $banner['image_id'],
                'full',
                false,
                array(
                    'class'    => 'adc-offers-banner__img',
                    'alt'      => (string) $banner['alt'],
                    'decoding' => 'async',
                    'loading'  => 'lazy',
                )
            )
            : '';

        if (!is_string($image) || '' === $image) {
            return self::banner_placeholder();
        }

        self::enqueue_style();

        $inner = $image;
        if ('' !== $banner['link_url']) {
            self::enqueue_banner_tracking();
            $inner = sprintf(
                '<a href="%1$s" class="adc-offers-banner__link" data-adc-offers-banner="%2$s" rel="noopener">%3$s</a>',
                esc_url((string) $banner['link_url']),
                esc_attr($slot),
                $image
            );
        }

        return sprintf(
            '<div class="adc-offers-banner adc-offers-banner--%1$s adc-offers-banner--align-%2$s">%3$s</div>',
            esc_attr($slot),
            esc_attr((string) $banner['alignment']),
            $inner
        );
    }

    /**
     * Validated banner slot, or an empty array when the slot must not render.
     *
     * @return array<string,mixed>
     */
    private static function banner_slot(string $slot): array
    {
        if (!in_array($slot, self::slots(), true) || !self::is_active()) {
            return array();
        }

        $settings = self::settings();
        $banners = is_array($settings['banners'] ?? null) ? $settings['banners'] : array();
        $raw = isset($banners[$slot]) && is_array($banners[$slot]) ? $banners[$slot] : array();

        if (!in_array($raw['enabled'] ?? false, array(true, 1, '1', 'yes', 'on'), true)) {
            return array();
        }

        $image_id = self::validate_image_id($raw['image_id'] ?? 0);
        if ($image_id <= 0) {
            return array();
        }

        $alignment = in_array($raw['alignment'] ?? 'center', self::ALIGNMENTS, true)
            ? (string) $raw['alignment']
            : 'center';

        $alt = isset($raw['alt']) && is_scalar($raw['alt']) ? sanitize_text_field((string) $raw['alt']) : '';
        if ('' === $alt && function_exists('get_post_meta')) {
            $alt = trim((string) get_post_meta($image_id, '_wp_attachment_image_alt', true));
        }

        $raw_link = isset($raw['link_url']) && is_scalar($raw['link_url']) ? (string) $raw['link_url'] : '';

        return array(
            'slot'      => $slot,
            'image_id'  => $image_id,
            'link_url'  => self::banner_url($raw_link, $raw),
            'alt'       => $alt,
            'alignment' => $alignment,
        );
    }

    /**
     * Merge the configured UTM fields into an http(s) banner URL.
     *
     * Existing query parameters and the fragment are preserved, and an empty or
     * non-http(s) link yields '' so the banner renders unlinked instead.
     *
     * @param array<string,mixed> $banner Slot configuration (UTM fields read).
     */
    public static function banner_url(string $url, array $banner = array()): string
    {
        $url = trim($url);
        if ('' === $url || !self::is_http_url($url)) {
            return '';
        }

        $args = array();
        foreach (self::utm_keys() as $key) {
            if (!isset($banner[$key]) || !is_scalar($banner[$key])) {
                continue;
            }
            $value = sanitize_text_field((string) $banner[$key]);
            $value = function_exists('mb_substr')
                ? mb_substr($value, 0, 200)
                : substr($value, 0, 200);
            if ('' !== $value) {
                $args[$key] = $value;
            }
        }

        if (array() === $args || !function_exists('add_query_arg')) {
            return $url;
        }

        return (string) add_query_arg($args, $url);
    }

    /** 1x1 transparent spacer used when a slot must not render. */
    private static function banner_placeholder(): string
    {
        return '<span class="adc-offers-banner-placeholder" aria-hidden="true" style="display:inline-block;width:1px;height:1px;line-height:0;font-size:0;"></span>';
    }

    // ── Anonymous aggregate click counters ───────────────────────────────────

    /** Public read API for the (future) admin reporting UI. */
    public static function click_counts(): array
    {
        $counts = array();
        foreach (self::slots() as $slot) {
            $counts[$slot] = self::click_count($slot);
        }

        return $counts;
    }

    /** Stored aggregate clicks of one slot, bounded and normalized. */
    public static function click_count(string $slot): int
    {
        if (!in_array($slot, self::slots(), true)) {
            return 0;
        }

        $value = get_option(self::CLICK_OPTION_PREFIX . $slot, 0);

        return is_numeric($value) ? max(0, min(self::MAX_CLICKS, (int) $value)) : 0;
    }

    /**
     * Increase one slot counter through the options API (never a direct query).
     *
     * Counters are aggregate and best effort: a simultaneous pair of clicks may
     * collapse into one increment, which is acceptable for a display statistic.
     */
    public static function increment_click(string $slot): bool
    {
        if (!in_array($slot, self::slots(), true)) {
            return false;
        }

        $current = self::click_count($slot);
        if ($current >= self::MAX_CLICKS) {
            return true;
        }

        return (bool) update_option(self::CLICK_OPTION_PREFIX . $slot, $current + 1, false);
    }

    /** Register the public POST endpoint used by the banner links. */
    public static function register_click_endpoint(mixed $server = null): void
    {
        unset($server);

        if (!function_exists('register_rest_route')) {
            return;
        }

        register_rest_route(
            self::REST_NAMESPACE,
            self::REST_ROUTE,
            array(
                'methods'             => 'POST',
                'callback'            => array(self::class, 'record_click'),
                'permission_callback' => '__return_true',
                'args'                => array(
                    'slot'  => array('type' => 'string', 'required' => true),
                    'nonce' => array('type' => 'string', 'required' => true),
                ),
            )
        );
    }

    /**
     * Record one anonymous click for a linked, active banner.
     *
     * Rejects every method other than POST, unknown slots, missing/invalid
     * nonces, cross-origin submissions and slots that are not currently linked.
     * Only the integer counter is written.
     *
     * @param mixed $request WP_REST_Request.
     * @return mixed WP_REST_Response on success, WP_Error otherwise.
     */
    public static function record_click(mixed $request = null): mixed
    {
        $method = (is_object($request) && method_exists($request, 'get_method'))
            ? strtoupper((string) $request->get_method())
            : 'POST';
        if ('POST' !== $method) {
            return new WP_Error(
                'adc_offers_banner_click_method',
                __('Metodă neacceptată.', 'adc-marketing'),
                array('status' => 405)
            );
        }

        $slot = sanitize_key(self::request_param($request, 'slot'));
        $nonce = self::request_param($request, 'nonce');

        if (!self::click_allowed($slot, $nonce, $request)) {
            return new WP_Error(
                'adc_offers_banner_click_forbidden',
                __('Cerere invalidă.', 'adc-marketing'),
                array('status' => 403)
            );
        }

        if (!self::increment_click($slot)) {
            return new WP_Error(
                'adc_offers_banner_click_unavailable',
                __('Contorul nu este disponibil.', 'adc-marketing'),
                array('status' => 503)
            );
        }

        return new WP_REST_Response(array('success' => true), 200);
    }

    /**
     * Full allowlist of the public endpoint: known slot, currently renderable
     * link, valid nonce and a same-origin browser context.
     */
    private static function click_allowed(string $slot, string $nonce, mixed $request): bool
    {
        if ('' === $slot || '' === $nonce || !in_array($slot, self::slots(), true)) {
            return false;
        }
        if (!self::request_is_same_origin($request)) {
            return false;
        }
        if (!function_exists('wp_verify_nonce') || false === wp_verify_nonce($nonce, self::CLICK_NONCE_ACTION)) {
            return false;
        }

        $banner = self::banner_slot($slot);

        return array() !== $banner && '' !== (string) $banner['link_url'];
    }

    /** Read one request parameter, falling back to the parsed form body. */
    private static function request_param(mixed $request, string $key): string
    {
        if (is_object($request) && method_exists($request, 'get_param')) {
            $value = $request->get_param($key);
            if (null !== $value) {
                return is_scalar($value) ? (string) $value : '';
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the REST nonce is verified in click_allowed().
        return isset($_POST[$key]) && is_scalar($_POST[$key]) ? (string) wp_unslash($_POST[$key]) : '';
    }

    /**
     * Same-origin guard for the public endpoint.
     *
     * Only the origin/referer origin is compared; nothing from these headers is
     * persisted. Browsers and privacy tools that omit both headers fall back to
     * the nonce requirement.
     */
    private static function request_is_same_origin(mixed $request): bool
    {
        $source = self::request_header($request, 'origin');
        if ('' === $source) {
            $source = self::request_header($request, 'referer');
        }
        if ('' === $source) {
            return true;
        }

        $origin = wp_parse_url($source);
        $home = wp_parse_url(home_url('/'));
        if (!is_array($origin) || !is_array($home) || empty($origin['scheme']) || empty($origin['host']) || empty($home['scheme']) || empty($home['host'])) {
            return false;
        }

        $origin_port = isset($origin['port']) ? (int) $origin['port'] : ('https' === strtolower((string) $origin['scheme']) ? 443 : 80);
        $home_port = isset($home['port']) ? (int) $home['port'] : ('https' === strtolower((string) $home['scheme']) ? 443 : 80);

        return strtolower((string) $origin['scheme']) === strtolower((string) $home['scheme'])
            && strtolower((string) $origin['host']) === strtolower((string) $home['host'])
            && $origin_port === $home_port;
    }

    /** Read one request header without storing it. */
    private static function request_header(mixed $request, string $name): string
    {
        if (is_object($request) && method_exists($request, 'get_header')) {
            $header = $request->get_header($name);
            if (is_string($header) && '' !== $header) {
                return $header;
            }
        }

        $key = 'HTTP_' . strtoupper($name);
        if (isset($_SERVER[$key]) && is_string($_SERVER[$key])) {
            return $_SERVER[$key];
        }

        return '';
    }

    // ── Assets ───────────────────────────────────────────────────────────────

    /** Enqueue frontend assets only when the campaign can actually render something. */
    public static function enqueue_assets(): void
    {
        if (function_exists('is_admin') && is_admin()) {
            return;
        }

        if (array() !== self::badge_config()) {
            self::enqueue_style();
            self::enqueue_badge_script();
            return;
        }

        if (self::cart_mode()) {
            self::enqueue_style();
        }
    }

    /** Enqueue the badge fallback, bounded to the product actually being viewed. */
    private static function enqueue_badge_script(): void
    {
        $config = self::badge_config();
        if (array() === $config || !self::enqueue_script_asset()) {
            return;
        }

        $product_id = self::current_product_id();
        if ($product_id <= 0) {
            return;
        }
        $product = self::resolve_product($product_id);
        if (!self::receives_campaign_saving($product)) {
            return;
        }

        self::add_config(
            array(
                'badge' => array(
                    'url'       => (string) $config['url'],
                    'width'     => (int) $config['width'],
                    'alt'       => (string) $config['alt'],
                    'position'  => (string) $config['position'],
                    'offsetX'   => (int) $config['offset_x'],
                    'offsetY'   => (int) $config['offset_y'],
                    'productId' => $product_id,
                ),
            )
        );
    }

    /** Enqueue the click counter and hand it the endpoint plus its short-lived nonce. */
    private static function enqueue_banner_tracking(): void
    {
        if (!self::enqueue_script_asset() || !function_exists('rest_url') || !function_exists('wp_create_nonce')) {
            return;
        }

        self::add_config(
            array(
                'tracking' => array(
                    'endpoint' => rest_url(self::REST_NAMESPACE . self::REST_ROUTE),
                    'nonce'    => wp_create_nonce(self::CLICK_NONCE_ACTION),
                    'slots'    => self::slots(),
                ),
            )
        );
    }

    /** Enqueue the feature script once, non-blocking. */
    private static function enqueue_script_asset(): bool
    {
        if (!function_exists('wp_enqueue_script') || !defined('ADC_MARKETING_PLUGIN_URL')) {
            return false;
        }

        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            ADC_MARKETING_PLUGIN_URL . self::SCRIPT_PATH,
            array(),
            self::asset_version(self::SCRIPT_PATH),
            array('in_footer' => true, 'strategy' => 'defer')
        );

        return true;
    }

    /** Enqueue the feature stylesheet once. */
    private static function enqueue_style(): void
    {
        if (!function_exists('wp_enqueue_style') || !defined('ADC_MARKETING_PLUGIN_URL')) {
            return;
        }

        wp_enqueue_style(
            self::STYLE_HANDLE,
            ADC_MARKETING_PLUGIN_URL . self::STYLE_PATH,
            array(),
            self::asset_version(self::STYLE_PATH)
        );
    }

    /** Print the accumulated frontend configuration once per request. */
    private static function add_config(array $config): void
    {
        self::$config = array_merge(self::$config, $config);

        if (!function_exists('wp_add_inline_script') || !function_exists('wp_json_encode')) {
            return;
        }

        $json = wp_json_encode(
            self::$config,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if (!is_string($json)) {
            return;
        }

        wp_add_inline_script(self::SCRIPT_HANDLE, 'window.ADC_OFFERS_PROMO=' . $json . ';', 'before');
    }

    /** filemtime-based asset version, matching the plugin's other features. */
    private static function asset_version(string $path): ?string
    {
        $fallback = defined('ADC_MARKETING_VERSION') ? (string) ADC_MARKETING_VERSION : null;
        if (class_exists('ADC_Admin_Shell') && method_exists('ADC_Admin_Shell', 'asset_version')) {
            return ADC_Admin_Shell::asset_version($path, $fallback);
        }

        return $fallback;
    }

    // ── Shared helpers ───────────────────────────────────────────────────────

    /** Product ID of the product being viewed, or 0 outside a product context. */
    private static function current_product_id(): int
    {
        if (function_exists('is_product') && is_product() && function_exists('get_queried_object')) {
            $object = get_queried_object();
            if (is_object($object) && isset($object->ID)) {
                return (int) $object->ID;
            }
        }

        global $post;
        if (is_object($post) && isset($post->ID) && function_exists('get_post_type') && 'product' === get_post_type($post)) {
            return (int) $post->ID;
        }

        return 0;
    }

    /**
     * Validate an image attachment: published (or inherited) raster image only.
     *
     * SVG and every other non-raster format is rejected, so the badge and banner
     * never inline a scriptable image.
     */
    private static function validate_image_id(mixed $value): int
    {
        $id = is_numeric($value) ? absint($value) : 0;
        if ($id <= 0 || !function_exists('get_post') || !function_exists('wp_attachment_is_image')) {
            return 0;
        }

        $post = get_post($id);
        if (!is_object($post) || 'attachment' !== ($post->post_type ?? '')) {
            return 0;
        }
        if (!in_array($post->post_status ?? '', array('publish', 'inherit'), true)) {
            return 0;
        }
        if (!wp_attachment_is_image($id)) {
            return 0;
        }

        $mime = function_exists('get_post_mime_type') ? (string) get_post_mime_type($id) : '';

        return in_array($mime, self::RASTER_MIMES, true) ? $id : 0;
    }

    /** Whether a string is an absolute http(s) URL. */
    private static function is_http_url(string $url): bool
    {
        $parts = wp_parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return false;
        }

        return in_array(strtolower((string) $parts['scheme']), array('http', 'https'), true);
    }

    /** Clamp a badge corner offset. */
    private static function clamp_offset(mixed $value): int
    {
        $offset = is_numeric($value) ? (int) $value : 8;

        return max(0, min(self::MAX_BADGE_OFFSET, $offset));
    }

    /** Campaign rate as customers read it: "15%" or a formatted fixed amount. */
    private static function discount_label(): string
    {
        $settings = self::settings();
        $value = max(0.0, (float) ($settings['value'] ?? 0));

        if ('fixed' === ($settings['type'] ?? 'percentage')) {
            if (function_exists('wc_price') && function_exists('wp_strip_all_tags')) {
                return wp_strip_all_tags(wc_price($value));
            }

            return self::format_number($value);
        }

        return self::format_number($value) . '%';
    }

    /** Localized number without pointless trailing decimals. */
    private static function format_number(float $value): string
    {
        $decimals = abs($value - round($value)) < 0.005 ? 0 : 2;
        $number = function_exists('number_format_i18n')
            ? (string) number_format_i18n($value, $decimals)
            : number_format($value, $decimals, '.', '');

        return $decimals > 0 ? rtrim(rtrim($number, '0'), '.,') : $number;
    }
}
