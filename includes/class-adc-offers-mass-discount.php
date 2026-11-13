<?php
/**
 * Sitewide mass discount pricing engine (adapted from "Mass Discount for WooCommerce").
 *
 * Applies one campaign-wide markdown per product either inside the displayed
 * prices ("prices" mode) or by re-pricing cart line items during totals
 * ("cart" mode). A lower manually set sale price always wins, the campaign is
 * bounded by optional local-timezone dates and the discount can never make a
 * price negative.
 *
 * Presentation concerns (banners, badges, UTM links, notices) and the admin UI
 * live outside this class.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Campaign pricing rules and the WooCommerce price/cart integrations they need.
 */
final class ADC_Offers_Mass_Discount
{
    private static bool $booted = false;

    /** Request-scoped memo of the campaign state, invalidated by reset_cache(). */
    private static ?bool $active = null;

    /** Register the price, variation and cart hooks of the mass campaign. */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        // "prices" mode: rewrite the active and sale price at the data layer.
        add_filter('woocommerce_product_get_sale_price', array(self::class, 'filter_sale_price'), 20, 2);
        add_filter('woocommerce_product_get_price', array(self::class, 'filter_active_price'), 20, 2);
        add_filter('woocommerce_product_variation_get_sale_price', array(self::class, 'filter_sale_price'), 20, 2);
        add_filter('woocommerce_product_variation_get_price', array(self::class, 'filter_active_price'), 20, 2);

        // "prices" mode: the cached variation range and the AJAX variation payload.
        add_filter('woocommerce_variation_prices', array(self::class, 'filter_variation_prices'), 20, 3);
        add_filter('woocommerce_available_variation', array(self::class, 'filter_available_variation'), 20, 3);

        // Classic cart line markup: strike the natural price next to the campaign price.
        add_filter('woocommerce_cart_item_price', array(self::class, 'filter_cart_item_price'), 20, 3);
        add_filter('woocommerce_cart_item_subtotal', array(self::class, 'filter_cart_item_subtotal'), 20, 3);

        // "cart" mode: re-price the cart lines instead of adding a negative fee.
        add_action('woocommerce_before_calculate_totals', array(self::class, 'apply_cart_prices'), 20);

        // Informational savings row in the classic cart and checkout totals tables.
        add_action('woocommerce_cart_totals_before_order_total', array(self::class, 'render_savings_row'), 20);
        add_action('woocommerce_review_order_before_order_total', array(self::class, 'render_savings_row'), 20);

        // Saving the campaign must drop the cached variation price range.
        add_action(
            'update_option_' . ADC_Settings::option_name(ADC_Offers_Module::MASS_GROUP),
            array(self::class, 'reset_cache'),
            10,
            0
        );
    }

    /**
     * Current campaign settings, defaults included.
     *
     * @return array<string,mixed>
     */
    public static function settings(): array
    {
        return ADC_Settings::all(ADC_Offers_Module::MASS_GROUP);
    }

    /**
     * Whether the campaign is live right now (enabled, priced and inside its date window).
     */
    public static function is_active(): bool
    {
        if (null === self::$active) {
            self::$active = true === ADC_Offers_Module::campaign_status(self::settings());
        }

        return self::$active;
    }

    /**
     * Normalised display mode: "prices" (default) or "cart".
     */
    public static function display_mode(): string
    {
        $mode = self::settings()['display_mode'] ?? 'prices';

        return (is_string($mode) && 'cart' === $mode) ? 'cart' : 'prices';
    }

    /**
     * Campaign price for a regular price: pure math, independent of the campaign state.
     *
     * @param float $regular Regular (list) price.
     * @return float Markdown applied, rounded to the store decimals, never negative.
     */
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

        return max(0.0, self::round_price($discounted));
    }

    /**
     * Campaign saving for one product line, based on stored prices only.
     *
     * Uses the regular and manual sale price instead of the price currently on
     * the object, because in "cart" mode that object price is already re-priced.
     *
     * @param object $product  WC_Product or variation.
     * @param int    $quantity Units in the line.
     * @return float Total saving for the line, never negative.
     */
    public static function product_saving(object $product, int $quantity = 1): float
    {
        $quantity = max(0, $quantity);
        if ($quantity <= 0) {
            return 0.0;
        }

        $regular = self::regular_price($product);
        if ($regular <= 0) {
            return 0.0;
        }

        $base = self::base_price($product, $regular);
        $target = min($base, self::discounted_price($regular));

        return self::round_price(max(0.0, $base - $target) * $quantity);
    }

    /**
     * Total campaign saving across a cart (display only — the discount itself is
     * already inside the line prices or the cart line price).
     *
     * @param object|null $cart Optional cart for deterministic tests.
     */
    public static function cart_saving(?object $cart = null): float
    {
        if (null === $cart) {
            $cart = (function_exists('WC') && WC()->cart) ? WC()->cart : null;
        }
        if (!is_object($cart) || !method_exists($cart, 'get_cart') || !self::is_active()) {
            return 0.0;
        }

        $total = 0.0;
        foreach ($cart->get_cart() as $cart_item) {
            if (!is_array($cart_item) || !isset($cart_item['data']) || !is_object($cart_item['data'])) {
                continue;
            }
            $quantity = isset($cart_item['quantity']) ? (int) $cart_item['quantity'] : 1;
            $total += self::product_saving($cart_item['data'], $quantity);
        }

        return self::round_price(max(0.0, $total));
    }

    /**
     * Drop the request-scoped campaign state and the cached variation price range.
     */
    public static function reset_cache(): void
    {
        self::$active = null;

        if (class_exists('WC_Cache_Helper') && method_exists('WC_Cache_Helper', 'get_transient_version')) {
            WC_Cache_Helper::get_transient_version('product', true);
        }
    }

    /**
     * Filter the sale price so WooCommerce displays and charges the campaign price.
     *
     * @param mixed $price   Current sale price ('' when absent).
     * @param mixed $product WC_Product or variation.
     * @return mixed
     */
    public static function filter_sale_price(mixed $price, mixed $product): mixed
    {
        if (!self::prices_discounted() || !is_object($product) || !method_exists($product, 'get_regular_price')) {
            return $price;
        }

        $regular = self::regular_price($product);
        if ($regular <= 0) {
            return $price;
        }

        $discounted = self::discounted_price($regular);

        // A lower manual sale price always wins.
        if (is_numeric($price) && (float) $price > 0 && (float) $price < $discounted) {
            return $price;
        }

        return $discounted;
    }

    /**
     * Filter the active price, keeping any lower manual sale price untouched.
     *
     * @param mixed $price   Current active price.
     * @param mixed $product WC_Product or variation.
     * @return mixed
     */
    public static function filter_active_price(mixed $price, mixed $product): mixed
    {
        if (!self::prices_discounted() || !is_object($product) || !method_exists($product, 'get_regular_price')) {
            return $price;
        }

        $regular = self::regular_price($product);
        if ($regular <= 0) {
            return $price;
        }

        $discounted = self::discounted_price($regular);

        return ($discounted < (float) $price) ? $discounted : $price;
    }

    /**
     * Rewrite WooCommerce's cached variation min/max price range.
     *
     * @param mixed $prices  price|regular_price|sale_price => variation_id => price.
     * @param mixed $product Parent product (unused).
     * @return mixed
     */
    public static function filter_variation_prices(mixed $prices, mixed $product = null): mixed
    {
        if (!self::prices_discounted() || !is_array($prices)) {
            return $prices;
        }

        foreach (array('price', 'sale_price') as $key) {
            if (!isset($prices[$key]) || !is_array($prices[$key])) {
                continue;
            }
            foreach ($prices[$key] as $variation_id => $value) {
                $regular = isset($prices['regular_price'][$variation_id])
                    ? (float) $prices['regular_price'][$variation_id]
                    : (float) $value;
                if ($regular <= 0) {
                    continue;
                }

                $discounted = self::discounted_price($regular);
                $current = is_numeric($value) ? (float) $value : 0.0;

                // A lower manual sale price always wins.
                if ($current > 0 && $current < $discounted) {
                    continue;
                }

                $prices[$key][$variation_id] = $discounted;
            }
        }

        return $prices;
    }

    /**
     * Rewrite the AJAX payload sent when a variation is selected.
     *
     * @param mixed $data      Available-variation data.
     * @param mixed $product   Parent product (unused).
     * @param mixed $variation Selected variation.
     * @return mixed
     */
    public static function filter_available_variation(mixed $data, mixed $product = null, mixed $variation = null): mixed
    {
        if (!self::prices_discounted() || !is_array($data) || !is_object($variation) || !method_exists($variation, 'get_regular_price')) {
            return $data;
        }

        $regular = self::regular_price($variation);
        if ($regular <= 0 || !function_exists('wc_get_price_to_display')) {
            return $data;
        }

        $base = self::base_price($variation, $regular);
        $target = min($base, self::discounted_price($regular));
        if ($target >= $base) {
            return $data;
        }

        $display_base = (float) wc_get_price_to_display($variation, array('price' => $base));
        $display_target = (float) wc_get_price_to_display($variation, array('price' => $target));

        $data['display_regular_price'] = $display_base;
        $data['display_price'] = $display_target;

        if (function_exists('wc_price') && function_exists('wc_format_sale_price')) {
            $suffix = method_exists($variation, 'get_price_suffix') ? (string) $variation->get_price_suffix() : '';
            $data['price_html'] = wc_format_sale_price(wc_price($display_base), wc_price($display_target)) . $suffix;
        }

        return $data;
    }

    /**
     * Strike the natural unit price next to the campaign price in the classic cart.
     *
     * @param mixed $html      Rendered price HTML.
     * @param mixed $cart_item Cart item array.
     * @param mixed $cart_key  Cart item key (unused).
     * @return mixed
     */
    public static function filter_cart_item_price(mixed $html, mixed $cart_item = null, mixed $cart_key = null): mixed
    {
        return self::render_sale_strike($html, $cart_item, 1);
    }

    /**
     * Strike the natural line subtotal next to the campaign subtotal in the classic cart.
     *
     * @param mixed $html      Rendered subtotal HTML.
     * @param mixed $cart_item Cart item array.
     * @param mixed $cart_key  Cart item key (unused).
     * @return mixed
     */
    public static function filter_cart_item_subtotal(mixed $html, mixed $cart_item = null, mixed $cart_key = null): mixed
    {
        $quantity = (is_array($cart_item) && isset($cart_item['quantity'])) ? (int) $cart_item['quantity'] : 1;

        return self::render_sale_strike($html, $cart_item, max(1, $quantity));
    }

    /**
     * Re-price cart lines for "cart" mode, or restore their natural price when the
     * campaign is inactive, expired or the mode changed — never a negative fee.
     *
     * @param mixed $cart WC_Cart.
     */
    public static function apply_cart_prices(mixed $cart): void
    {
        if ('cart' !== self::display_mode()) {
            return;
        }
        if (!is_object($cart) || !method_exists($cart, 'get_cart')) {
            return;
        }

        $active = self::is_active();

        foreach ($cart->get_cart() as $cart_item) {
            $product = (is_array($cart_item) && isset($cart_item['data'])) ? $cart_item['data'] : null;
            if (!is_object($product) || !method_exists($product, 'set_price') || !method_exists($product, 'get_regular_price')) {
                continue;
            }

            $regular = self::regular_price($product);
            if ($regular <= 0) {
                continue;
            }

            $base = self::base_price($product, $regular);
            $product->set_price($active ? min($base, self::discounted_price($regular)) : $base);
        }
    }

    /**
     * Print the informational "savings" row inside the classic cart/checkout totals.
     *
     * The discount is already part of the line prices, so this row never changes
     * the order total — it only states what the customer saves.
     */
    public static function render_savings_row(): void
    {
        $settings = self::settings();
        if (!self::is_active() || empty($settings['show_savings_row'])) {
            return;
        }

        $saving = self::cart_saving();
        if ($saving <= 0) {
            return;
        }

        $label = isset($settings['savings_label']) && is_string($settings['savings_label']) && '' !== trim($settings['savings_label'])
            ? $settings['savings_label']
            : __('Economisești', 'adc-marketing');

        echo '<tr class="order-discount adc-offers-mass-savings">';
        echo '<th>' . esc_html($label) . '</th>';
        echo '<td data-title="' . esc_attr($label) . '">' . wp_kses_post(wc_price($saving)) . '</td>';
        echo '</tr>';
    }

    /** True when the campaign rewrites displayed prices ("prices" mode). */
    private static function prices_discounted(): bool
    {
        return self::is_active() && 'prices' === self::display_mode();
    }

    /**
     * Shared strike-through markup for cart price and subtotal filters.
     *
     * @param mixed $html      Rendered HTML.
     * @param mixed $cart_item Cart item array.
     * @param int   $quantity  Units to multiply the prices by.
     * @return mixed
     */
    private static function render_sale_strike(mixed $html, mixed $cart_item, int $quantity): mixed
    {
        if (!self::is_active() || !is_string($html) || !is_array($cart_item)) {
            return $html;
        }
        $product = $cart_item['data'] ?? null;
        if (!is_object($product) || !method_exists($product, 'get_regular_price')
            || !function_exists('wc_get_price_to_display') || !function_exists('wc_price') || !function_exists('wc_format_sale_price')) {
            return $html;
        }

        $regular = self::regular_price($product);
        $base = self::base_price($product, $regular);
        $current = method_exists($product, 'get_price') ? (float) $product->get_price() : $base;
        if ($base <= 0 || $current >= $base || str_contains($html, '<del')) {
            return $html;
        }

        $display_base = (float) wc_get_price_to_display($product, array('price' => $base, 'qty' => $quantity));
        $display_current = (float) wc_get_price_to_display($product, array('price' => $current, 'qty' => $quantity));

        return wc_format_sale_price(wc_price($display_base), wc_price($display_current));
    }

    /**
     * Regular price of a product, with the variation min fallback used by
     * variable parents that carry an empty regular price.
     *
     * @param object $product WC_Product.
     */
    private static function regular_price(object $product): float
    {
        if (!method_exists($product, 'get_regular_price')) {
            return 0.0;
        }
        // Read the stored value: the default "view" context may apply this campaign's price filters.
        $regular = (float) $product->get_regular_price('edit');
        if ($regular > 0) {
            return $regular;
        }
        if (method_exists($product, 'get_variation_regular_price')) {
            return max(0.0, (float) $product->get_variation_regular_price('min', true));
        }

        return 0.0;
    }

    /**
     * Natural selling price: a lower manual sale price, otherwise the regular price.
     *
     * @param object   $product WC_Product.
     * @param float    $regular Pre-resolved regular price.
     */
    private static function base_price(object $product, float $regular): float
    {
        if ($regular <= 0) {
            return 0.0;
        }
        // The "view" sale price is filtered to the campaign price in prices mode.
        $sale = method_exists($product, 'get_sale_price') ? (float) $product->get_sale_price('edit') : 0.0;

        return ($sale > 0 && $sale < $regular) ? $sale : $regular;
    }

    /** Round a money value to the store's price decimals. */
    private static function round_price(float $value): float
    {
        $decimals = function_exists('wc_get_price_decimals') ? (int) wc_get_price_decimals() : 2;

        return (float) round($value, $decimals);
    }
}
