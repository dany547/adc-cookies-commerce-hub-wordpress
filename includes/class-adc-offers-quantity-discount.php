<?php
/**
 * Per-product quantity discount engine and the legacy [discount_table] shortcode.
 *
 * Semantics inherited from the source QI plugin:
 * - every cart line qualifies independently at `min_qty`;
 * - the discount is capped at `min_qty` units on that line (3 units at threshold 2
 *   still discount only 2 units);
 * - one single, non-taxable negative fee carries the whole cart discount;
 * - shipping is never discounted.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Applies the QI quantity rule: each qualifying cart line discounts at most min_qty units.
 */
final class ADC_Offers_Quantity_Discount
{
    /** Frontend stylesheet handle owned by this feature. */
    public const STYLE_HANDLE = 'adc-offers-quantity';

    /** Frontend stylesheet path relative to the plugin root. */
    public const STYLE_PATH = 'assets/css/offers-quantity.css';

    /** Upper bound accepted from the shortcode `qty` attribute. */
    private const MAX_QTY = 1000;

    private static bool $booted = false;

    /** Register WooCommerce hooks and the backwards-compatible product table shortcode. */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        add_action('woocommerce_cart_calculate_fees', array(self::class, 'apply_cart_discount'));
        add_action('woocommerce_before_cart', array(self::class, 'render_cart_notice'));
        add_action('woocommerce_before_checkout_form', array(self::class, 'render_cart_notice'));
        add_action('wp_enqueue_scripts', array(self::class, 'enqueue_assets'));
        add_shortcode('discount_table', array(self::class, 'render_discount_table'));
    }

    /**
     * Resolve the quantity group settings into the values the engine actually uses.
     *
     * @return array{enabled:bool,min_qty:int,discount_percent:float}
     */
    public static function settings(): array
    {
        $settings = ADC_Settings::all(ADC_Offers_Module::QUANTITY_GROUP);

        return array(
            'enabled'          => !empty($settings['enabled']),
            'min_qty'          => max(2, (int) ($settings['min_qty'] ?? 2)),
            'discount_percent' => min(100.0, max(0.01, (float) ($settings['discount_percent'] ?? 10.0))),
        );
    }

    /**
     * Calculate the discount for one cart line, preserving the source plugin's cap.
     *
     * @param float $unit_price Current unit price excluding tax.
     * @param int $quantity Line quantity.
     * @param int $min_qty Threshold and maximum discounted quantity per line.
     * @param float $discount_percent Discount percentage.
     */
    public static function line_discount(float $unit_price, int $quantity, int $min_qty, float $discount_percent): float
    {
        $min_qty = max(2, $min_qty);
        if ($unit_price <= 0 || $quantity < $min_qty || $discount_percent <= 0) {
            return 0.0;
        }

        return $unit_price * min($quantity, $min_qty) * min(100.0, $discount_percent) / 100.0;
    }

    /**
     * Calculate the summed discount for cart lines with supplied prices.
     *
     * @param array<int,array{quantity?:mixed,unit_price?:mixed}> $lines Cart line data.
     */
    public static function cart_discount(array $lines, int $min_qty, float $discount_percent): float
    {
        $total = 0.0;
        foreach ($lines as $line) {
            if (!is_array($line)) {
                continue;
            }
            $quantity = is_numeric($line['quantity'] ?? null) ? (int) $line['quantity'] : 0;
            $unit_price = is_numeric($line['unit_price'] ?? null) ? (float) $line['unit_price'] : 0.0;
            $total += self::line_discount($unit_price, $quantity, $min_qty, $discount_percent);
        }

        return round($total, function_exists('wc_get_price_decimals') ? wc_get_price_decimals() : 2);
    }

    /** Add one non-taxable fee for all qualifying cart lines. */
    public static function apply_cart_discount(mixed $cart): void
    {
        if (!($cart instanceof WC_Cart) || (is_admin() && !(defined('DOING_AJAX') && DOING_AJAX))) {
            return;
        }

        $settings = self::settings();
        if (!$settings['enabled']) {
            return;
        }

        $lines = array();
        foreach ($cart->get_cart() as $cart_item) {
            $product = $cart_item['data'] ?? null;
            if (!is_object($product) || !method_exists($product, 'get_price')) {
                continue;
            }
            $lines[] = array(
                'quantity'   => (int) ($cart_item['quantity'] ?? 0),
                'unit_price' => (float) wc_get_price_excluding_tax($product),
            );
        }

        $discount = self::cart_discount($lines, $settings['min_qty'], $settings['discount_percent']);
        if ($discount <= 0) {
            return;
        }

        $cart->add_fee(self::fee_label($settings['discount_percent'], $settings['min_qty']), -$discount, false);
    }

    /** Enqueue the feature stylesheet on classic cart and checkout pages. */
    public static function enqueue_assets(): void
    {
        if (!function_exists('is_cart') || !function_exists('is_checkout')) {
            return;
        }
        if (!is_cart() && !is_checkout()) {
            return;
        }

        $settings = self::settings();
        if (!$settings['enabled']) {
            return;
        }

        self::enqueue_style();
    }

    /** Render a concise encouragement/applied message on classic cart and checkout pages. */
    public static function render_cart_notice(): void
    {
        $settings = self::settings();
        if (!$settings['enabled'] || !function_exists('WC') || !WC()->cart) {
            return;
        }

        $min_qty = $settings['min_qty'];
        $qualifies = false;
        $near_threshold = false;
        foreach (WC()->cart->get_cart() as $cart_item) {
            $quantity = (int) ($cart_item['quantity'] ?? 0);
            $qualifies = $qualifies || $quantity >= $min_qty;
            $near_threshold = $near_threshold || ($quantity > 0 && $quantity < $min_qty);
        }

        if (!$qualifies && !$near_threshold) {
            return;
        }

        $percent_label = self::percent_label($settings['discount_percent']);
        $message = $qualifies
            ? sprintf(
                /* translators: 1: discount percentage, 2: maximum number of discounted units per product. */
                __('Reducerea de %1$s%% este aplicată automat la maximum %2$d bucăți din fiecare produs eligibil.', 'adc-marketing'),
                $percent_label,
                $min_qty
            )
            : sprintf(
                /* translators: 1: number of units required, 2: discount percentage. */
                __('Adaugă cel puțin %1$d bucăți din același produs pentru a primi %2$s%% reducere la maximum %1$d bucăți.', 'adc-marketing'),
                $min_qty,
                $percent_label
            );
        echo '<div class="woocommerce-info adc-offers-notice adc-offers-quantity-notice" role="status">' . esc_html($message) . '</div>';
    }

    /**
     * Render the legacy [discount_table] on product pages and page-builder templates.
     *
     * @param array|string $attributes Shortcode attributes.
     */
    public static function render_discount_table(array|string $attributes = array()): string
    {
        $settings = self::settings();
        if (!$settings['enabled']) {
            return '';
        }

        $attributes = shortcode_atts(array('product_id' => 0, 'qty' => 0), $attributes, 'discount_table');
        $product_id = absint($attributes['product_id']);
        if ($product_id <= 0) {
            $product_id = self::current_product_id();
        }
        $product = $product_id > 0 ? wc_get_product($product_id) : null;
        if (!($product instanceof WC_Product) || !$product->is_purchasable()) {
            return '';
        }

        $min_qty = $settings['min_qty'];
        $percent = $settings['discount_percent'];
        $quantity = is_numeric($attributes['qty']) && (int) $attributes['qty'] > 0
            ? min(self::MAX_QTY, max($min_qty, (int) $attributes['qty']))
            : $min_qty;

        // Use the current WooCommerce display price (sale price, tax display setting included).
        $unit_price = (float) wc_get_price_to_display($product);
        $total = $unit_price * $quantity;
        $discount = self::line_discount($unit_price, $quantity, $min_qty, $percent);
        $discounted = max(0.0, $total - $discount);
        $discounted_units = min($quantity, $min_qty);

        self::enqueue_style();

        ob_start();
        ?>
        <div class="adc-offers-quantity-table qi-discount-table" data-product-id="<?php echo esc_attr((string) $product->get_id()); ?>">
            <table class="adc-offers-quantity-table__table qi-discount-table__table">
                <tbody>
                    <tr>
                        <th scope="row"><?php
                            printf(
                                esc_html(_n('%d bucată', '%d bucăți', $quantity, 'adc-marketing')),
                                $quantity
                            );
                        ?></th>
                        <td><span class="adc-offers-quantity-table__sale"><?php echo wp_kses_post(wc_price($discounted)); ?></span>
                            <del class="adc-offers-quantity-table__regular"><?php echo wp_kses_post(wc_price($total)); ?></del></td>
                        <td><span class="adc-offers-quantity-table__badge">-<?php echo esc_html(self::percent_label($percent)); ?>%</span></td>
                    </tr>
                </tbody>
            </table>
            <?php if ($discounted_units < $quantity) : ?>
                <p class="adc-offers-quantity-table__cap"><?php
                    printf(
                        /* translators: 1: number of discounted units, 2: total units in the table row. */
                        esc_html__('Reducerea acoperă %1$d din %2$d bucăți; restul se plătesc la preț întreg.', 'adc-marketing'),
                        $discounted_units,
                        $quantity
                    );
                ?></p>
            <?php endif; ?>
            <p class="adc-offers-quantity-table__hint"><?php
                printf(
                    /* translators: 1: minimum quantity, 2: maximum discounted quantity. */
                    esc_html__('Reducerea se aplică automat în coș de la %1$d bucăți identice și acoperă maximum %2$d bucăți.', 'adc-marketing'),
                    $min_qty,
                    $min_qty
                );
            ?></p>
        </div>
        <?php
        return (string) ob_get_clean();
    }

    /** Enqueue the feature stylesheet once, with a filemtime-based version. */
    private static function enqueue_style(): void
    {
        if (!function_exists('wp_enqueue_style') || !defined('ADC_MARKETING_PLUGIN_URL')) {
            return;
        }

        wp_enqueue_style(
            self::STYLE_HANDLE,
            ADC_MARKETING_PLUGIN_URL . self::STYLE_PATH,
            array(),
            ADC_Admin_Shell::asset_version(
                self::STYLE_PATH,
                defined('ADC_MARKETING_VERSION') ? (string) ADC_MARKETING_VERSION : null
            )
        );
    }

    /** Fee label shared by the cart fee and the admin-facing copy. */
    private static function fee_label(float $percent, int $min_qty): string
    {
        return sprintf(
            /* translators: 1: discount percentage, 2: maximum number of discounted units per product. */
            __('Reducere %1$s%% (maximum %2$d buc./produs)', 'adc-marketing'),
            self::percent_label($percent),
            $min_qty
        );
    }

    /** Format a percentage without trailing zeros. */
    private static function percent_label(float $percent): string
    {
        return number_format_i18n($percent, floor($percent) === $percent ? 0 : 2);
    }

    /** Resolve the product ID in standard and page-builder preview contexts. */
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
