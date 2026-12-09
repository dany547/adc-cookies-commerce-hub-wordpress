<?php
/**
 * Product-page bundle box and the [adc_bundle] shortcode (docs/OFFERS-BUNDLES.md §6).
 *
 * Renders the "Pachet recomandat" card for a main product: the primary row always,
 * the secondary (compact) row when the setting allows it and a second bundle resolves.
 * The class self-enqueues its stylesheet and its variation-sync script only when a box
 * actually renders, so products without bundles pay nothing.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Renders the bundle box on the product page and through the shortcode.
 */
final class ADC_Offers_Bundles_Render
{
    /** Frontend stylesheet handle owned by this feature. */
    public const STYLE_HANDLE = 'adc-offers-bundles';

    /** Frontend stylesheet path relative to the plugin root. */
    public const STYLE_PATH = 'assets/css/offers-bundles.css';

    /** Frontend script handle owned by this feature. */
    public const SCRIPT_HANDLE = 'adc-offers-bundles';

    /** Frontend script path relative to the plugin root. */
    public const SCRIPT_PATH = 'assets/js/offers-bundles.js';

    /** Shortcode tag registered by this class. */
    private const SHORTCODE = 'adc_bundle';

    /** Whether boot() already ran in this request. */
    private static bool $booted = false;

    /** Whether the stylesheet/script were already enqueued in this request. */
    private static bool $assets_enqueued = false;

    /** Whether a shortcode rendered a box in this request (forces the assets later). */
    private static bool $shortcode_rendered = false;

    /**
     * Product ids whose hook-rendered box was already printed.
     *
     * @var array<int,bool>
     */
    private static array $printed = array();

    /**
     * Register hooks, the shortcode and the add-to-cart handler.
     *
     * Idempotent: safe to call from the Offers module boot more than once.
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        add_action('woocommerce_after_add_to_cart_form', array(self::class, 'maybe_render'), 15);
        add_action('woocommerce_after_single_product_summary', array(self::class, 'maybe_render'), 5);
        add_action('wp_enqueue_scripts', array(self::class, 'enqueue_assets'), 20);
        add_shortcode(self::SHORTCODE, array(self::class, 'shortcode'));

        if (class_exists('ADC_Offers_Bundles_Add')) {
            ADC_Offers_Bundles_Add::boot();
        }
    }

    /**
     * Print the hook-placed box, honouring the configured placement.
     *
     * The box prints once per product per request even when both hooks fire (a theme
     * may run the add-to-cart form and the summary on the same page).
     */
    public static function maybe_render(): void
    {
        if (!class_exists('ADC_Offers_Bundles')) {
            return;
        }

        $settings = ADC_Offers_Bundles::settings();
        if (empty($settings['enabled'])) {
            return;
        }

        $placements = array(
            'woocommerce_after_add_to_cart_form'        => 'after_add_to_cart',
            'woocommerce_after_single_product_summary'  => 'after_summary',
        );
        $hook = (string) current_filter();
        if (!isset($placements[$hook]) || $placements[$hook] !== (string) $settings['placement']) {
            return;
        }

        $product_id = self::current_product_id();
        if ($product_id <= 0 || isset(self::$printed[$product_id])) {
            return;
        }

        // Primary row, then the optional compact secondary row.
        $html = self::render_html($product_id, 0);
        if ('' === $html) {
            return;
        }
        if (!empty($settings['show_secondary'])) {
            $html .= self::render_html($product_id, 1);
        }

        self::$printed[$product_id] = true;
        echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- template renders and escapes its own output.
    }

    /**
     * Render the box through the [adc_bundle] shortcode.
     *
     * @param array|string $atts Shortcode attributes: product_id, bundle.
     * @return string Box HTML, '' when nothing renders.
     */
    public static function shortcode(array|string $atts = array()): string
    {
        if (!class_exists('ADC_Offers_Bundles')) {
            return '';
        }

        $settings = ADC_Offers_Bundles::settings();
        if (empty($settings['enabled'])) {
            return '';
        }

        $atts = shortcode_atts(
            array(
                'product_id' => 0,
                'bundle'     => 0,
            ),
            is_array($atts) ? $atts : array(),
            self::SHORTCODE
        );

        $product_id = absint($atts['product_id']);
        if ($product_id <= 0) {
            $product_id = self::current_product_id();
        }
        if ($product_id <= 0) {
            return '';
        }

        $index = absint($atts['bundle']) > 0 ? 1 : 0;
        $html  = self::render_html($product_id, $index);
        if ('' === $html) {
            return '';
        }

        self::$shortcode_rendered = true;
        self::enqueue_bundle_assets();

        return $html;
    }

    /**
     * Build and render one row of the box.
     *
     * A single call renders a single row: index 0 is the primary row, index 1 the
     * secondary one (returned only when the setting allows it and a second bundle
     * resolves). maybe_render() calls this twice to print both rows.
     *
     * @param int $product_id Main product id.
     * @param int $index Row index: 0 primary, 1 secondary.
     * @return string Box HTML, '' when the row does not render.
     */
    public static function render_html(int $product_id, int $index = 0): string
    {
        $product_id = max(0, $product_id);
        $index      = $index > 0 ? 1 : 0;

        if ($product_id <= 0
            || !class_exists('ADC_Offers_Bundles')
            || !class_exists('ADC_Offers_Bundles_Pricing')
            || !class_exists('ADC_Template')
            || !class_exists('WC_Product')
        ) {
            return '';
        }

        $settings = ADC_Offers_Bundles::settings();
        if (empty($settings['enabled'])) {
            return '';
        }

        $rows = ADC_Offers_Bundles::resolve_for_product($product_id);
        if (!isset($rows[$index]) || !is_array($rows[$index])) {
            return '';
        }

        $row = $rows[$index];
        if (1 === $index && (empty($row['secondary']) || empty($settings['show_secondary']))) {
            return '';
        }

        $args = self::row_args($row, $settings);
        if (null === $args) {
            return '';
        }

        $html = ADC_Template::render('offers/bundle-box.php', $args, false);
        if ('' === $html) {
            return '';
        }

        self::enqueue_bundle_assets();

        return $html;
    }

    /**
     * Enqueue the feature assets on product pages that actually render a box.
     */
    public static function enqueue_assets(): void
    {
        if (!class_exists('ADC_Offers_Bundles')) {
            return;
        }

        $settings = ADC_Offers_Bundles::settings();
        if (empty($settings['enabled'])) {
            return;
        }

        $is_product = function_exists('is_product') && is_product();
        if (!$is_product && !self::$shortcode_rendered) {
            return;
        }

        if ($is_product) {
            $product_id = self::current_product_id();
            if ($product_id <= 0 || array() === ADC_Offers_Bundles::resolve_for_product($product_id)) {
                return;
            }
        }

        self::enqueue_bundle_assets();
    }

    /**
     * Build the template arguments for one resolved row.
     *
     * Prices come from WooCommerce's display helpers so the box shows exactly what the
     * cart will charge (tax display setting included); the pair discount uses the same
     * formula as the cart fee (docs/OFFERS-BUNDLES.md §1, §5).
     *
     * @param array<string,mixed> $row      Resolved row from ADC_Offers_Bundles::resolve_for_product().
     * @param array<string,mixed> $settings Feature settings.
     * @return array<string,mixed>|null Template args, null when the row is not renderable.
     */
    private static function row_args(array $row, array $settings): ?array
    {
        $main_id  = (int) ($row['main_id'] ?? 0);
        $extra_id = (int) ($row['extra_id'] ?? 0);
        if ($main_id <= 0 || $extra_id <= 0) {
            return null;
        }

        $decimals     = function_exists('wc_get_price_decimals') ? (int) wc_get_price_decimals() : 2;
        $main         = wc_get_product($main_id);
        $extra_parent = wc_get_product($extra_id);
        $extra_var    = (int) ($row['extra_variation_id'] ?? 0);
        $extra        = $extra_var > 0 ? wc_get_product($extra_var) : $extra_parent;

        if (!($main instanceof WC_Product) || !($extra instanceof WC_Product)) {
            return null;
        }
        if (!$main->is_purchasable() || !$extra->is_purchasable()) {
            return null;
        }

        $main_price  = (float) wc_get_price_to_display($main);
        $extra_price = (float) wc_get_price_to_display($extra);
        $total       = $main_price + $extra_price;
        $discount    = ADC_Offers_Bundles_Pricing::pair_discount(
            $main_price,
            $extra_price,
            1,
            (string) ($row['discount_type'] ?? 'percent'),
            (float) ($row['discount_value'] ?? 0.0),
            $decimals
        );
        $total_after = max(0.0, $total - $discount);

        $label = self::discount_label((string) ($row['discount_type'] ?? 'percent'), (float) ($row['discount_value'] ?? 0.0));
        $badge = '-' . $label;

        $is_variable   = $main->is_type('variable');
        $variation_map = $is_variable ? self::variation_map($main, $extra_price, $row, $decimals) : array();
        if ($is_variable && array() === $variation_map) {
            // Nothing to choose from: the box would offer a dead button.
            return null;
        }

        return array(
            'bundle'        => $row,
            'settings'      => $settings,
            'main'          => $main,
            'extra'         => $extra,
            'main_price'    => $main_price,
            'extra_price'   => $extra_price,
            'total'         => $total,
            'total_after'   => $total_after,
            'discount'      => $discount,
            'badge'         => $badge,
            'percent_label' => $label,
            'is_variable'   => $is_variable,
            'variation_map' => $variation_map,
            'secondary'     => !empty($row['secondary']),
            'qty'           => min(max(1, (int) ($settings['max_qty'] ?? 1)), 5),
            'form_action'   => admin_url('admin-post.php'),
        );
    }

    /**
     * Variation payload consumed by the frontend sync (same variation ids WooCommerce uses).
     *
     * @param WC_Product          $main        Variable main product.
     * @param float               $extra_price Display price of the recommended product.
     * @param array<string,mixed> $row         Resolved bundle row.
     * @param int                 $decimals    Price decimals.
     * @return array<string,array<string,mixed>> Variation id => display data.
     */
    private static function variation_map(WC_Product $main, float $extra_price, array $row, int $decimals): array
    {
        $map = array();

        foreach ($main->get_children() as $variation_id) {
            $variation = wc_get_product((int) $variation_id);
            if (!($variation instanceof WC_Product) || !$variation->is_purchasable() || !$variation->is_in_stock()) {
                continue;
            }

            $price    = (float) wc_get_price_to_display($variation);
            $discount = ADC_Offers_Bundles_Pricing::pair_discount(
                $price,
                $extra_price,
                1,
                (string) ($row['discount_type'] ?? 'percent'),
                (float) ($row['discount_value'] ?? 0.0),
                $decimals
            );

            $map[(string) $variation->get_id()] = array(
                'variation_id'          => (int) $variation->get_id(),
                'price_html'            => wc_price($price),
                'total_html'            => wc_price($price + $extra_price),
                'total_now_html'        => wc_price(max(0.0, $price + $extra_price - $discount)),
                'save_html'             => wc_price($discount),
                'image'                 => $variation->get_image('woocommerce_thumbnail'),
                'variation_description' => $variation->get_description(),
            );
        }

        return $map;
    }

    /** Human label for the discount: `5%` for percent, the formatted amount for fixed. */
    private static function discount_label(string $type, float $value): string
    {
        if ('fixed' === $type) {
            // Decode the price entities (&nbsp; and friends): the caller escapes it again.
            return html_entity_decode(wp_strip_all_tags(wc_price(max(0.0, $value))), ENT_QUOTES, 'UTF-8');
        }

        $decimals = floor($value) === $value ? 0 : 2;

        return number_format_i18n($value, $decimals) . '%';
    }

    /** Enqueue the stylesheet and the variation-sync script once, non-blocking. */
    private static function enqueue_bundle_assets(): void
    {
        if (self::$assets_enqueued) {
            return;
        }
        if (!function_exists('wp_enqueue_style') || !function_exists('wp_enqueue_script') || !defined('ADC_MARKETING_PLUGIN_URL')) {
            return;
        }

        self::$assets_enqueued = true;

        wp_enqueue_style(
            self::STYLE_HANDLE,
            ADC_MARKETING_PLUGIN_URL . self::STYLE_PATH,
            array(),
            self::asset_version(self::STYLE_PATH)
        );

        wp_enqueue_script(
            self::SCRIPT_HANDLE,
            ADC_MARKETING_PLUGIN_URL . self::SCRIPT_PATH,
            array(),
            self::asset_version(self::SCRIPT_PATH),
            array(
                'in_footer' => true,
                'strategy'  => 'defer',
            )
        );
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

    /** Product id of the product being viewed, or 0 outside a single-product context. */
    private static function current_product_id(): int
    {
        if (function_exists('is_product') && is_product() && function_exists('get_queried_object')) {
            $object = get_queried_object();
            if ($object instanceof WP_Post) {
                return (int) $object->ID;
            }
        }

        global $post;

        return $post instanceof WP_Post && 'product' === get_post_type($post) ? (int) $post->ID : 0;
    }
}
