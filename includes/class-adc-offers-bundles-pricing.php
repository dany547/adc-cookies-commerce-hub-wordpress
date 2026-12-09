<?php
/**
 * Cart pricing engine for the product-bundle feature ("Pachete de produse").
 *
 * Pure math lives in pair_discount(); bundle_lines() is the single shared computation
 * used by the cart fee, the customer notice and the order persistence hooks. Every
 * bundle discount is derived from the live cart (docs/OFFERS-BUNDLES.md §1, §5): one
 * unit is discounted at most once, fees are taxable and carry the extra product's
 * tax class.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Computes and applies the bundle-pair discount for the current cart.
 */
final class ADC_Offers_Bundles_Pricing
{
    /** Meta key: bundle signature ({main_id}:{extra_id}:{extra_variation_id}). */
    public const META_BUNDLE_ID = '_adc_bundle_id';

    /** Meta key: role of the line inside the bundle (main|extra). */
    public const META_BUNDLE_ROLE = '_adc_bundle_role';

    /** Meta key: this line's share of the bundle discount. */
    public const META_BUNDLE_DISCOUNT = '_adc_bundle_discount';

    /** Meta key: order-level sum of every bundle discount. */
    public const META_BUNDLE_TOTAL = '_adc_bundle_discount_total';

    private static bool $booted = false;

    /** Whether a bundle notice was already printed in this request. */
    private static bool $notice_printed = false;

    /** Register the WooCommerce hooks owned by the pricing engine (idempotent). */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        add_action('woocommerce_cart_calculate_fees', array(self::class, 'apply_cart_fee'), 20);
        add_action('woocommerce_before_cart', array(self::class, 'cart_notice'), 25);
        add_action('woocommerce_before_checkout_form', array(self::class, 'cart_notice'), 25);
        add_filter('woocommerce_get_item_data', array(self::class, 'item_data'), 20, 2);
        add_action('woocommerce_checkout_create_order_line_item', array(self::class, 'add_order_line_meta'), 10, 4);
        add_action('woocommerce_checkout_create_order', array(self::class, 'add_order_meta'), 10, 2);
    }

    /**
     * Calculate the discount earned by a number of complete pairs.
     *
     * Percent is applied to the pair subtotal; a fixed value is per pair and capped at
     * the subtotal. The result is rounded and never exceeds the base or drops below zero.
     *
     * @param float $main_unit Main product unit price excluding tax.
     * @param float $extra_unit Extra product unit price excluding tax.
     * @param int $pairs Number of complete pairs.
     * @param string $type Discount type: `percent` or `fixed`.
     * @param float $value Percentage (0-100) or fixed amount per pair.
     * @param int $decimals Price decimals used for rounding.
     */
    public static function pair_discount(
        float $main_unit,
        float $extra_unit,
        int $pairs,
        string $type,
        float $value,
        int $decimals = 2
    ): float {
        if ($pairs < 1 || $main_unit < 0.0 || $extra_unit < 0.0) {
            return 0.0;
        }

        $base = ($main_unit + $extra_unit) * $pairs;
        if ($base <= 0.0) {
            return 0.0;
        }

        $value = max(0.0, $value);
        $discount = 'fixed' === $type
            ? min($base, $value * $pairs)
            : $base * min(100.0, $value) / 100.0;

        $discount = round($discount, max(0, min(8, $decimals)));

        return max(0.0, min($base, $discount));
    }

    /**
     * Resolve every live bundle pair in the cart.
     *
     * Returns a map of cart item key => row. A line may take part in several bundles
     * (same main product with two rules, or main in one pair and extra in another), so
     * every participation is kept in the `bundles` list instead of a single key:
     *
     *     array(
     *         'discount' => 7.5,   // summed share of all bundles on this line, rounded
     *         'pairs'    => 2,     // total pairs this line took part in
     *         'bundles'  => array(
     *             array(
     *                 'fee_key'   => '12:34:0',          // main:extra:extra_variation
     *                 'fee_label' => 'Pachet: A + B (−5%)',
     *                 'role'      => 'main',             // main|extra
     *                 'discount'  => 5.0,                // this line's share in this bundle
     *                 'tax_class' => 'standard',         // the extra product's class
     *             ),
     *         ),
     *     )
     *
     * Lines that take part in no pair keep the default row (`discount` 0, empty list).
     *
     * @param object|null $cart Cart object exposing get_cart(); defaults to WC()->cart.
     * @return array<string,array{discount:float,pairs:int,bundles:array<int,array{fee_key:string,fee_label:string,role:string,discount:float,tax_class:string}>}>
     */
    public static function bundle_lines(?object $cart = null): array
    {
        $cart = self::resolve_cart($cart);
        if (null === $cart) {
            return array();
        }

        $items = $cart->get_cart();
        if (!is_array($items) || array() === $items) {
            return array();
        }

        $decimals = self::decimals();
        $remaining = array();
        $lines = array();
        $out = array();
        $by_parent = array();

        foreach ($items as $raw_key => $item) {
            if (!is_array($item)) {
                continue;
            }

            $key = (string) $raw_key;
            $product_id = self::to_int($item['product_id'] ?? 0);
            $variation_id = self::to_int($item['variation_id'] ?? 0);
            $quantity = max(0, self::to_int($item['quantity'] ?? 0));

            $lines[$key] = array(
                'product_id'   => $product_id,
                'variation_id' => $variation_id,
                'unit_price'   => self::unit_price($item),
                'name'         => self::item_name($item),
                'tax_class'    => self::item_tax_class($item),
            );
            $remaining[$key] = $quantity;
            $out[$key] = self::default_row();

            if ($product_id > 0) {
                $by_parent[$product_id][] = $key;
            }
        }

        if (array() === $by_parent) {
            return $out;
        }

        // Stable order: pairs are always evaluated by ascending main product id.
        ksort($by_parent, SORT_NUMERIC);

        foreach ($by_parent as $main_id => $main_keys) {
            $main_id = (int) $main_id;
            if ($main_id <= 0) {
                continue;
            }

            $rules = self::normalize_rules(self::resolved_rules($main_id));
            if (array() === $rules) {
                continue;
            }

            foreach ($main_keys as $main_key) {
                foreach ($rules as $rule) {
                    $extra_keys = $by_parent[$rule['extra_id']] ?? array();
                    if (array() === $extra_keys) {
                        continue;
                    }

                    foreach ($extra_keys as $extra_key) {
                        if ($extra_key === $main_key) {
                            continue;
                        }
                        if ($rule['extra_variation_id'] > 0
                            && $lines[$extra_key]['variation_id'] !== $rule['extra_variation_id']
                        ) {
                            continue;
                        }

                        $pairs = min($remaining[$main_key], $remaining[$extra_key]);
                        if ($pairs < 1) {
                            continue;
                        }

                        $main_unit = $lines[$main_key]['unit_price'];
                        $extra_unit = $lines[$extra_key]['unit_price'];
                        $discount = self::pair_discount(
                            $main_unit,
                            $extra_unit,
                            $pairs,
                            $rule['discount_type'],
                            $rule['discount_value'],
                            $decimals
                        );

                        // Split the discount proportionally to each side's paired subtotal;
                        // the remainder goes to the extra line so both shares add up exactly.
                        $main_subtotal = $main_unit * $pairs;
                        $extra_subtotal = $extra_unit * $pairs;
                        $pair_base = $main_subtotal + $extra_subtotal;
                        $main_share = $pair_base > 0.0
                            ? round($discount * $main_subtotal / $pair_base, $decimals)
                            : round($discount / 2, $decimals);
                        $main_share = max(0.0, min($discount, $main_share));
                        $extra_share = max(0.0, $discount - $main_share);

                        $fee_key = $main_id . ':' . $rule['extra_id'] . ':' . $rule['extra_variation_id'];
                        $fee_label = self::fee_label(
                            $lines[$main_key]['name'],
                            $lines[$extra_key]['name'],
                            $rule['discount_type'],
                            $rule['discount_value']
                        );

                        $out[$main_key]['pairs'] += $pairs;
                        $out[$main_key]['discount'] += $main_share;
                        $out[$main_key]['bundles'][] = array(
                            'fee_key'   => $fee_key,
                            'fee_label' => $fee_label,
                            'role'      => 'main',
                            'discount'  => $main_share,
                            'tax_class' => $lines[$extra_key]['tax_class'],
                        );

                        $out[$extra_key]['pairs'] += $pairs;
                        $out[$extra_key]['discount'] += $extra_share;
                        $out[$extra_key]['bundles'][] = array(
                            'fee_key'   => $fee_key,
                            'fee_label' => $fee_label,
                            'role'      => 'extra',
                            'discount'  => $extra_share,
                            'tax_class' => $lines[$extra_key]['tax_class'],
                        );

                        $remaining[$main_key] -= $pairs;
                        $remaining[$extra_key] -= $pairs;
                    }
                }
            }
        }

        foreach ($out as $key => $row) {
            $out[$key]['discount'] = max(0.0, round($row['discount'], $decimals));
        }

        return $out;
    }

    /**
     * Add one taxable negative fee per live bundle.
     *
     * Hooked to `woocommerce_cart_calculate_fees` so the fee is part of the totals on
     * every recalculation (cart, checkout, order review).
     *
     * @param mixed $cart Cart passed by WooCommerce.
     */
    public static function apply_cart_fee(mixed $cart): void
    {
        $in_admin = function_exists('is_admin')
            && is_admin()
            && !(defined('DOING_AJAX') && DOING_AJAX);

        if (!($cart instanceof WC_Cart) || $in_admin || !method_exists($cart, 'add_fee')) {
            return;
        }

        $settings = self::settings();
        if (empty($settings['enabled'])) {
            return;
        }

        $decimals = self::decimals();
        $fees = array();

        foreach (self::bundle_lines($cart) as $row) {
            foreach (self::participations($row) as $participation) {
                $fee_key = $participation['fee_key'];
                $amount = (float) $participation['discount'];
                if ('' === $fee_key || $amount <= 0.0) {
                    continue;
                }

                if (!isset($fees[$fee_key])) {
                    $fees[$fee_key] = array(
                        'amount'    => 0.0,
                        'label'     => $participation['fee_label'],
                        'tax_class' => $participation['tax_class'],
                    );
                }

                $fees[$fee_key]['amount'] += $amount;
            }
        }

        foreach ($fees as $fee) {
            $amount = round($fee['amount'], $decimals);
            if ($amount <= 0.0) {
                continue;
            }

            // Taxable, so VAT drops together with the price; the fee carries the extra
            // product's tax class.
            $cart->add_fee($fee['label'], -$amount, true, $fee['tax_class']);
        }
    }

    /** Print one notice per live bundle above the cart totals, once per request. */
    public static function cart_notice(): void
    {
        if (self::$notice_printed) {
            return;
        }

        $settings = self::settings();
        if (empty($settings['enabled'])) {
            return;
        }

        $cart = self::resolve_cart();
        if (null === $cart) {
            return;
        }

        $decimals = self::decimals();
        $bundles = array();

        foreach (self::bundle_lines($cart) as $row) {
            foreach (self::participations($row) as $participation) {
                $fee_key = $participation['fee_key'];
                $amount = (float) $participation['discount'];
                if ('' === $fee_key || $amount <= 0.0) {
                    continue;
                }

                if (!isset($bundles[$fee_key])) {
                    $bundles[$fee_key] = 0.0;
                }

                $bundles[$fee_key] += $amount;
            }
        }

        if (array() === $bundles) {
            return;
        }

        $template = isset($settings['cart_notice']) ? trim((string) $settings['cart_notice']) : '';
        if ('' === $template) {
            $template = __('Pachet {main} + {extra}: {discount} reducere aplicată.', 'adc-marketing');
        }

        $items = $cart->get_cart();
        $names = self::cart_item_names(is_array($items) ? $items : array());

        self::$notice_printed = true;

        foreach ($bundles as $fee_key => $total) {
            $total = round($total, $decimals);
            if ($total <= 0.0) {
                continue;
            }

            $ids = self::parse_fee_key((string) $fee_key);
            $main_name = self::name_for($names, $ids['main_id']);
            $extra_name = self::name_for($names, $ids['extra_id'], $ids['extra_variation_id']);
            $amount_text = self::format_amount($total);
            $discount_text = self::bundle_discount_text($ids['main_id'], $ids['extra_id'], $ids['extra_variation_id'], $settings);

            $message = str_replace(
                array('{main}', '{extra}', '{discount}', '{amount}'),
                array($main_name, $extra_name, $discount_text, $amount_text),
                $template
            );

            // Keep the real saved amount visible even with a template that omits it.
            if (!str_contains($template, '{amount}')
                || !str_contains($template, '{main}')
                || !str_contains($template, '{extra}')
            ) {
                $message = trim($message . ' ' . sprintf(
                    /* translators: %s: amount saved by the bundle discount. */
                    __('Economisești %s.', 'adc-marketing'),
                    $amount_text
                ));
            }

            echo '<div class="woocommerce-info adc-offers-notice adc-offers-bundle-notice" role="status">'
                . self::escape($message) . '</div>';
        }
    }

    /**
     * Show the bundle and its discount under every cart line that takes part in one.
     *
     * `woocommerce_before_cart` (used by cart_notice()) never fires in the block cart
     * (wc-block-cart), so the notice above the totals is invisible there. Item data is
     * rendered by both cart types (classic templates and the Store API), exactly like
     * the variation row ("Color: Blue"), so the customer always sees the bundle.
     *
     * @param mixed $item_data Item data rows of one cart line.
     * @param mixed $cart_item Cart item the rows belong to.
     * @return mixed The untouched rows when the line takes part in no bundle.
     */
    public static function item_data(mixed $item_data, mixed $cart_item = null): mixed
    {
        if (!class_exists('ADC_Offers_Bundles_Pricing') || !is_array($item_data) || !is_array($cart_item)) {
            return $item_data;
        }

        $settings = self::settings();
        if (empty($settings['enabled'])) {
            return $item_data;
        }

        $key = isset($cart_item['key']) ? (string) $cart_item['key'] : '';
        if ('' === $key) {
            return $item_data;
        }

        $rows = self::bundle_lines();
        if (!isset($rows[$key]) || !is_array($rows[$key])) {
            return $item_data;
        }

        $label = __('Pachet', 'adc-marketing');

        foreach (self::participations($rows[$key]) as $participation) {
            if ((float) $participation['discount'] <= 0.0) {
                continue;
            }

            $value = trim($participation['fee_label']);

            // The row is already labelled "Pachet", so drop the same prefix from the value
            // ("Pachet: Pachet: A + B (−5%)" otherwise). Derived from the format string so a
            // translation that moves the prefix still works.
            $format = __('Pachet: %1$s + %2$s (−%3$s)', 'adc-marketing');
            $prefix = (string) substr($format, 0, (int) strpos($format, '%1$s'));
            if ('' !== $prefix && str_starts_with($value, $prefix)) {
                $value = ltrim(substr($value, strlen($prefix)));
            }

            if ('' === $value) {
                $ids = self::parse_fee_key($participation['fee_key']);
                $value = self::bundle_discount_text(
                    $ids['main_id'],
                    $ids['extra_id'],
                    $ids['extra_variation_id'],
                    $settings
                );
            }

            // One row per participation: a line in two bundles shows two rows.
            $item_data[] = array(
                'key'   => $label,
                'value' => $value,
            );
        }

        return $item_data;
    }

    /**
     * Persist the bundle share on the order line (HPOS-safe, never saved here).
     *
     * @param mixed $item Order line item.
     * @param mixed $cart_item_key Cart item key the line was created from.
     * @param mixed $values Cart item values.
     * @param mixed $order Order being built.
     */
    public static function add_order_line_meta(mixed $item, mixed $cart_item_key, mixed $values, mixed $order): void
    {
        if (!is_object($item) || !method_exists($item, 'add_meta_data')) {
            return;
        }

        $key = is_scalar($cart_item_key) ? (string) $cart_item_key : '';
        if ('' === $key) {
            return;
        }

        $rows = self::bundle_lines();
        if (!isset($rows[$key])) {
            return;
        }

        $row = $rows[$key];
        $discount = (float) $row['discount'];
        if ($discount <= 0.0) {
            return;
        }

        $fee_keys = array();
        $labels = array();
        $roles = array();

        foreach (self::participations($row) as $participation) {
            if ('' !== $participation['fee_key'] && !in_array($participation['fee_key'], $fee_keys, true)) {
                $fee_keys[] = $participation['fee_key'];
            }
            if ('' !== $participation['fee_label'] && !in_array($participation['fee_label'], $labels, true)) {
                $labels[] = $participation['fee_label'];
            }
            if ('main' === $participation['role'] || 'extra' === $participation['role']) {
                $roles[$participation['role']] = $participation['role'];
            }
        }

        if (array() === $fee_keys) {
            return;
        }

        // A line can belong to more than one bundle: keep every key, and advertise the
        // role only when it is unambiguous (main, extra or main,extra).
        $role_label = array();
        if (isset($roles['main'])) {
            $role_label[] = 'main';
        }
        if (isset($roles['extra'])) {
            $role_label[] = 'extra';
        }

        $decimals = self::decimals();
        $item->add_meta_data(self::META_BUNDLE_ID, implode(',', $fee_keys), true);
        $item->add_meta_data(self::META_BUNDLE_ROLE, implode(',', $role_label), true);
        $item->add_meta_data(self::META_BUNDLE_DISCOUNT, self::format_decimal($discount, $decimals), true);
        // Visible row (WooCommerce hides keys starting with "_"): what the merchant sees.
        $item->add_meta_data(__('Pachet', 'adc-marketing'), implode(', ', $labels), true);
    }

    /**
     * Store the order-level bundle discount total (HPOS-safe, never saved here).
     *
     * @param mixed $order Order being built.
     * @param mixed $data Posted checkout data.
     */
    public static function add_order_meta(mixed $order, mixed $data): void
    {
        if (!is_object($order) || !method_exists($order, 'update_meta_data')) {
            return;
        }

        $totals = array();
        foreach (self::bundle_lines() as $row) {
            foreach (self::participations($row) as $participation) {
                $fee_key = $participation['fee_key'];
                $amount = (float) $participation['discount'];
                if ('' === $fee_key || $amount <= 0.0) {
                    continue;
                }

                $totals[$fee_key] = ($totals[$fee_key] ?? 0.0) + $amount;
            }
        }

        $total = array_sum($totals);

        $decimals = self::decimals();
        $total = round((float) $total, $decimals);
        if ($total <= 0.0) {
            return;
        }

        $order->update_meta_data(self::META_BUNDLE_TOTAL, self::format_decimal($total, $decimals));
    }

    /**
     * Default row returned for every cart line before any pair is matched.
     *
     * @return array{discount:float,pairs:int,bundles:array<int,array<string,mixed>>}
     */
    private static function default_row(): array
    {
        return array(
            'discount' => 0.0,
            'pairs'    => 0,
            'bundles'  => array(),
        );
    }

    /**
     * Normalized bundle participations of one row (empty when the line has no pair).
     *
     * @param array<string,mixed> $row Row returned by bundle_lines().
     * @return array<int,array{fee_key:string,fee_label:string,role:string,discount:float,tax_class:string}>
     */
    private static function participations(array $row): array
    {
        $bundles = $row['bundles'] ?? array();
        if (!is_array($bundles) || array() === $bundles) {
            return array();
        }

        $out = array();
        foreach ($bundles as $bundle) {
            if (!is_array($bundle)) {
                continue;
            }

            $out[] = array(
                'fee_key'   => isset($bundle['fee_key']) ? (string) $bundle['fee_key'] : '',
                'fee_label' => isset($bundle['fee_label']) ? (string) $bundle['fee_label'] : '',
                'role'      => isset($bundle['role']) && 'extra' === $bundle['role'] ? 'extra' : 'main',
                'discount'  => isset($bundle['discount']) && is_numeric($bundle['discount']) ? (float) $bundle['discount'] : 0.0,
                'tax_class' => isset($bundle['tax_class']) ? (string) $bundle['tax_class'] : '',
            );
        }

        return $out;
    }

    /** Resolve the cart object: given one, otherwise WC()->cart, otherwise null. */
    private static function resolve_cart(?object $cart = null): ?object
    {
        if (is_object($cart) && method_exists($cart, 'get_cart')) {
            return $cart;
        }

        if (!function_exists('WC')) {
            return null;
        }

        $wc = WC();
        if (!is_object($wc) || !isset($wc->cart) || !is_object($wc->cart)) {
            return null;
        }

        return method_exists($wc->cart, 'get_cart') ? $wc->cart : null;
    }

    /**
     * Normalized global settings with a safe disabled fallback for offline loads.
     *
     * @return array<string,mixed>
     */
    private static function settings(): array
    {
        if (class_exists('ADC_Offers_Bundles') && method_exists('ADC_Offers_Bundles', 'settings')) {
            $settings = ADC_Offers_Bundles::settings();
            if (is_array($settings)) {
                return $settings;
            }
        }

        return array(
            'enabled'        => false,
            'discount_type'  => 'percent',
            'discount_value' => 5.0,
            'cart_notice'    => '',
        );
    }

    /**
     * Enabled rules resolved for a main product, guarded for offline loads.
     *
     * @return array<int,array<string,mixed>>
     */
    private static function resolved_rules(int $main_id): array
    {
        if ($main_id <= 0
            || !class_exists('ADC_Offers_Bundles')
            || !method_exists('ADC_Offers_Bundles', 'resolved_rules')
        ) {
            return array();
        }

        $rules = ADC_Offers_Bundles::resolved_rules($main_id);

        return is_array($rules) ? $rules : array();
    }

    /**
     * Normalize and dedupe rule rows (a duplicate main+extra pair must never double up).
     *
     * @param array<int,mixed> $rules Raw rules from ADC_Offers_Bundles::resolved_rules().
     * @return array<int,array{extra_id:int,extra_variation_id:int,discount_type:string,discount_value:float}>
     */
    private static function normalize_rules(array $rules): array
    {
        $unique = array();

        foreach ($rules as $rule) {
            if (!is_array($rule)) {
                continue;
            }

            $extra_id = self::to_int($rule['extra_id'] ?? 0);
            if ($extra_id <= 0) {
                continue;
            }

            $variation_id = max(0, self::to_int($rule['extra_variation_id'] ?? 0));
            $signature = $extra_id . ':' . $variation_id;
            if (isset($unique[$signature])) {
                continue;
            }

            $unique[$signature] = array(
                'extra_id'           => $extra_id,
                'extra_variation_id' => $variation_id,
                'discount_type'      => isset($rule['discount_type']) && 'fixed' === $rule['discount_type'] ? 'fixed' : 'percent',
                'discount_value'     => isset($rule['discount_value']) && is_numeric($rule['discount_value'])
                    ? max(0.0, (float) $rule['discount_value'])
                    : 0.0,
            );
        }

        return array_values($unique);
    }

    /**
     * Fee and meta label for one bundle.
     *
     * @param string $main_name Main product name.
     * @param string $extra_name Extra product name.
     * @param string $type Discount type.
     * @param float $value Percentage or fixed amount.
     */
    private static function fee_label(string $main_name, string $extra_name, string $type, float $value): string
    {
        $suffix = 'fixed' === $type
            ? self::format_amount($value)
            : self::percent_label($value) . '%';

        return sprintf(
            /* translators: 1: main product name, 2: recommended product name, 3: discount (percentage or amount). */
            __('Pachet: %1$s + %2$s (−%3$s)', 'adc-marketing'),
            $main_name,
            $extra_name,
            $suffix
        );
    }

    /**
     * Discount placeholder text for the cart notice: percent label or "-amount".
     *
     * @param array<string,mixed> $settings Normalized global settings.
     */
    private static function bundle_discount_text(int $main_id, int $extra_id, int $extra_variation_id, array $settings): string
    {
        foreach (self::normalize_rules(self::resolved_rules($main_id)) as $rule) {
            if ($rule['extra_id'] !== $extra_id || $rule['extra_variation_id'] !== $extra_variation_id) {
                continue;
            }

            return 'fixed' === $rule['discount_type']
                ? '-' . self::format_amount($rule['discount_value'])
                : self::percent_label($rule['discount_value']) . '%';
        }

        $type = isset($settings['discount_type']) && 'fixed' === $settings['discount_type'] ? 'fixed' : 'percent';
        $value = isset($settings['discount_value']) && is_numeric($settings['discount_value'])
            ? (float) $settings['discount_value']
            : 0.0;

        return 'fixed' === $type ? '-' . self::format_amount($value) : self::percent_label($value) . '%';
    }

    /**
     * Map cart product ids (and parent:variation) to names for notice placeholders.
     *
     * @param array<mixed> $items Cart items.
     * @return array<string,string>
     */
    private static function cart_item_names(array $items): array
    {
        $names = array();

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $product_id = self::to_int($item['product_id'] ?? 0);
            if ($product_id <= 0) {
                continue;
            }

            $name = self::item_name($item);
            if ('' === $name) {
                continue;
            }

            if (!isset($names[(string) $product_id])) {
                $names[(string) $product_id] = $name;
            }

            $variation_id = self::to_int($item['variation_id'] ?? 0);
            if ($variation_id > 0) {
                $names[$product_id . ':' . $variation_id] = $name;
            }
        }

        return $names;
    }

    /**
     * Product name for a fee-key component, with a catalog fallback.
     *
     * @param array<string,string> $names Map produced by cart_item_names().
     */
    private static function name_for(array $names, int $product_id, int $variation_id = 0): string
    {
        if ($variation_id > 0 && isset($names[$product_id . ':' . $variation_id])) {
            return $names[$product_id . ':' . $variation_id];
        }

        if (isset($names[(string) $product_id])) {
            return $names[(string) $product_id];
        }

        if ($product_id <= 0 || !function_exists('wc_get_product')) {
            return '';
        }

        $product = wc_get_product($variation_id > 0 ? $variation_id : $product_id);
        if (is_object($product) && method_exists($product, 'get_name')) {
            return (string) $product->get_name();
        }

        return '';
    }

    /**
     * Parse a fee key back into its ids.
     *
     * @return array{main_id:int,extra_id:int,extra_variation_id:int}
     */
    private static function parse_fee_key(string $fee_key): array
    {
        $parts = explode(':', $fee_key);

        return array(
            'main_id'            => self::to_int($parts[0] ?? 0),
            'extra_id'           => self::to_int($parts[1] ?? 0),
            'extra_variation_id' => self::to_int($parts[2] ?? 0),
        );
    }

    /**
     * Current cart line unit price excluding tax (already filtered by the campaign).
     *
     * @param array<string,mixed> $item Cart item.
     */
    private static function unit_price(array $item): float
    {
        $product = $item['data'] ?? null;
        if (!is_object($product) || !method_exists($product, 'get_price')) {
            return 0.0;
        }

        return max(0.0, (float) $product->get_price());
    }

    /**
     * Current cart line product name.
     *
     * @param array<string,mixed> $item Cart item.
     */
    private static function item_name(array $item): string
    {
        $product = $item['data'] ?? null;
        if (is_object($product) && method_exists($product, 'get_name')) {
            return (string) $product->get_name();
        }

        return '';
    }

    /**
     * Tax class of the cart line product.
     *
     * @param array<string,mixed> $item Cart item.
     */
    private static function item_tax_class(array $item): string
    {
        $product = $item['data'] ?? null;
        if (is_object($product) && method_exists($product, 'get_tax_class')) {
            return (string) $product->get_tax_class();
        }

        return '';
    }

    /** Price decimals from WooCommerce, falling back to 2 offline. */
    private static function decimals(): int
    {
        if (function_exists('wc_get_price_decimals')) {
            $decimals = (int) wc_get_price_decimals();

            return $decimals >= 0 && $decimals <= 8 ? $decimals : 2;
        }

        return 2;
    }

    /** Plain-text price for labels and notices (no tags, no entities markup). */
    private static function format_amount(float $amount): string
    {
        if (function_exists('wc_price') && function_exists('wp_strip_all_tags')) {
            return trim(wp_strip_all_tags(wc_price($amount)));
        }

        return function_exists('number_format_i18n')
            ? number_format_i18n($amount, 2)
            : number_format($amount, 2, '.', '');
    }

    /** Decimal string stored in order meta. */
    private static function format_decimal(float $value, int $decimals): string
    {
        if (function_exists('wc_format_decimal')) {
            return (string) wc_format_decimal($value, $decimals);
        }

        return number_format($value, max(0, $decimals), '.', '');
    }

    /** Percentage without trailing zeros. */
    private static function percent_label(float $value): string
    {
        $decimals = floor($value) === $value ? 0 : 2;

        return function_exists('number_format_i18n')
            ? number_format_i18n($value, $decimals)
            : number_format($value, $decimals, '.', '');
    }

    /** Escape plain text for the notice output, with an offline fallback. */
    private static function escape(string $text): string
    {
        return function_exists('esc_html')
            ? esc_html($text)
            : htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }

    /** Cast a mixed cart/meta value to a non-negative integer. */
    private static function to_int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
