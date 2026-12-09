<?php
/**
 * Add-both-to-cart handler for the bundle box ("Pachete de produse").
 *
 * Handles the non-JS POST from templates/offers/bundle-box.php, validates both products
 * server-side (never trusting the posted ids beyond the configured rules) and adds the
 * pair atomically: when the second add fails, the first line is restored to the quantity
 * it had before the click (docs/OFFERS-BUNDLES.md §7).
 *
 * No nonce in v1, on purpose: adding to cart is not a privileged action and WooCommerce's
 * own `?add-to-cart=` GET has the same trust model. A nonce would also break full-page
 * caches, since a cached nonce fails for anonymous visitors. Every id is validated below.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validates and applies one bundle click.
 */
final class ADC_Offers_Bundles_Add
{
    /** admin-post action name. */
    public const ACTION = 'adc_bundle_add';

    /** Whether boot() already ran in this request. */
    private static bool $booted = false;

    /** Register the admin-post handlers (idempotent). */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        add_action('admin_post_' . self::ACTION, array(self::class, 'handle'));
        add_action('admin_post_nopriv_' . self::ACTION, array(self::class, 'handle'));
    }

    /**
     * Validate the posted pair and add both products to the cart.
     */
    public static function handle(): void
    {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- public cart action, see the file header.
        if (!class_exists('ADC_Offers_Bundles') || !function_exists('WC')) {
            self::fail(0, __('Pachetul nu este disponibil.', 'adc-marketing'));
        }

        $settings = ADC_Offers_Bundles::settings();
        if (empty($settings['enabled'])) {
            self::fail(0, __('Pachetul nu este disponibil.', 'adc-marketing'));
        }

        // admin-post.php does not run the frontend bootstrap, so WC()->cart is still empty
        // here: load the cart and its session for this request before reading it. Without
        // this the click always fails on a live site (the box posts to admin-post.php).
        $wc = WC();
        if (function_exists('wc_load_cart') && !(($wc->cart ?? null) instanceof WC_Cart)) {
            wc_load_cart();
        }

        $cart = WC()->cart ?? null;
        if (!($cart instanceof WC_Cart)) {
            self::fail(0, __('Coșul nu este disponibil.', 'adc-marketing'));
        }

        $main_id          = isset($_POST['main_id']) ? absint(wp_unslash((string) $_POST['main_id'])) : 0;
        $posted_var       = isset($_POST['variation_id']) ? absint(wp_unslash((string) $_POST['variation_id'])) : 0;
        $extra_id         = isset($_POST['extra_id']) ? absint(wp_unslash((string) $_POST['extra_id'])) : 0;
        $posted_extra_var = isset($_POST['extra_variation_id']) ? absint(wp_unslash((string) $_POST['extra_variation_id'])) : 0;
        $posted_qty       = isset($_POST['qty']) ? absint(wp_unslash((string) $_POST['qty'])) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        if ($main_id <= 0 || $extra_id <= 0) {
            self::fail($main_id, __('Pachetul nu a putut fi adăugat. Încearcă din nou.', 'adc-marketing'));
        }

        $max_qty = max(1, min(5, (int) ($settings['max_qty'] ?? 1)));
        $qty     = min($max_qty, max(1, $posted_qty));

        // Never trust the posted pair: it must come from the resolved rules of this product.
        $rule = self::match_rule($main_id, $extra_id, $posted_extra_var);
        if (null === $rule) {
            self::fail($main_id, __('Pachetul nu mai este disponibil pentru acest produs.', 'adc-marketing'));
        }

        // ── Main product ────────────────────────────────────────────────────
        $main = wc_get_product($main_id);
        if (!($main instanceof WC_Product) || !$main->is_purchasable() || !$main->is_in_stock()) {
            self::fail($main_id, __('Produsul principal nu mai este disponibil.', 'adc-marketing'));
        }

        $variation_id  = 0;
        $main_for_copy = $main;

        if ($main->is_type('variable')) {
            if ($posted_var <= 0) {
                self::fail($main_id, __('Alege o variantă pentru a adăuga pachetul în coș.', 'adc-marketing'));
            }
            $variation = wc_get_product($posted_var);
            if (!($variation instanceof WC_Product) || (int) $variation->get_parent_id() !== $main_id) {
                self::fail($main_id, __('Varianta aleasă nu aparține acestui produs.', 'adc-marketing'));
            }
            if (!$variation->is_purchasable() || !$variation->is_in_stock() || !$variation->has_enough_stock($qty)) {
                self::fail($main_id, __('Varianta aleasă nu este disponibilă în cantitatea cerută.', 'adc-marketing'));
            }
            $variation_id  = (int) $variation->get_id();
            $main_for_copy = $variation;
        } elseif (!$main->has_enough_stock($qty)) {
            self::fail($main_id, __('Produsul principal nu este disponibil în cantitatea cerută.', 'adc-marketing'));
        }

        // ── Recommended product ─────────────────────────────────────────────
        // The variation is re-resolved from the rule: only the rule's current pair is added,
        // so a stale posted variation cannot break or skew the click.
        $rule_extra_id  = (int) $rule['extra_id'];
        $rule_extra_var = (int) $rule['extra_variation_id'];
        $extra          = wc_get_product($rule_extra_var > 0 ? $rule_extra_var : $rule_extra_id);

        if (!($extra instanceof WC_Product) || !$extra->is_purchasable()) {
            self::fail($main_id, __('Produsul recomandat nu mai este disponibil.', 'adc-marketing'));
        }
        if ($rule_extra_var > 0 && (int) $extra->get_parent_id() !== $rule_extra_id) {
            self::fail($main_id, __('Produsul recomandat nu mai este disponibil.', 'adc-marketing'));
        }
        if (!$extra->is_in_stock() || !$extra->has_enough_stock($qty)) {
            self::fail($main_id, __('Produsul recomandat nu mai este în stoc în cantitatea cerută.', 'adc-marketing'));
        }

        // ── Atomic add ──────────────────────────────────────────────────────
        $before = self::find_line($cart, $main_id, $variation_id);

        try {
            $added_main = $cart->add_to_cart($main_id, $qty, $variation_id);
        } catch (Throwable) {
            self::fail($main_id, __('Pachetul nu a putut fi adăugat. Încearcă din nou.', 'adc-marketing'));
        }

        if (empty($added_main)) {
            self::fail($main_id, __('Produsul principal nu a putut fi adăugat în coș.', 'adc-marketing'));
        }

        try {
            $added_extra = $cart->add_to_cart($rule_extra_id, $qty, $rule_extra_var);
        } catch (Throwable) {
            $added_extra = false;
        }

        if (empty($added_extra)) {
            // Roll the main line back to the quantity it had before the click.
            self::restore_line($cart, $main_id, $variation_id, $before);
            self::fail($main_id, __('Produsul recomandat nu a putut fi adăugat, astfel că pachetul nu a fost inclus în coș.', 'adc-marketing'));
        }

        wc_add_notice(self::success_message($settings, $main_for_copy, $extra, $rule), 'success');
        wp_safe_redirect(wc_get_cart_url());
        exit;
    }

    /**
     * Find the configured rule of `$main_id` that offers `$extra_id`.
     *
     * The posted variation is only a preference: the rule's own resolved variation wins,
     * which is how a cheapest/expensive binding survives a stock change between render
     * and submit.
     *
     * @param int $main_id             Main product id.
     * @param int $extra_id            Posted recommended product id.
     * @param int $posted_extra_var_id Posted recommended variation id (0 for none).
     * @return array<string,mixed>|null Matched rule, null when the pair is not configured.
     */
    private static function match_rule(int $main_id, int $extra_id, int $posted_extra_var_id): ?array
    {
        if (!class_exists('ADC_Offers_Bundles')) {
            return null;
        }

        $fallback = null;

        foreach (ADC_Offers_Bundles::resolved_rules($main_id) as $rule) {
            if ((int) ($rule['extra_id'] ?? 0) !== $extra_id) {
                continue;
            }
            if ($posted_extra_var_id > 0 && (int) ($rule['extra_variation_id'] ?? 0) === $posted_extra_var_id) {
                return $rule;
            }
            if (null === $fallback) {
                $fallback = $rule;
            }
        }

        return $fallback;
    }

    /**
     * Cart line of the given product + variation, with its current quantity.
     *
     * @param WC_Cart $cart         Cart instance.
     * @param int     $product_id   Product id.
     * @param int     $variation_id Variation id (0 for a simple product).
     * @return array{key:string,qty:int}|null Line, null when the product is not in the cart.
     */
    private static function find_line(WC_Cart $cart, int $product_id, int $variation_id): ?array
    {
        foreach ($cart->get_cart() as $key => $item) {
            if (!is_array($item)) {
                continue;
            }
            if ((int) ($item['product_id'] ?? 0) !== $product_id) {
                continue;
            }
            if ((int) ($item['variation_id'] ?? 0) !== $variation_id) {
                continue;
            }

            return array(
                'key' => (string) $key,
                'qty' => (int) ($item['quantity'] ?? 0),
            );
        }

        return null;
    }

    /**
     * Restore the main line to its pre-click quantity (remove it when it was absent).
     *
     * @param WC_Cart                   $cart         Cart instance.
     * @param int                       $product_id   Main product id.
     * @param int                       $variation_id Main variation id (0 for simple).
     * @param array{key:string,qty:int}|null $before  Line state before the click.
     */
    private static function restore_line(WC_Cart $cart, int $product_id, int $variation_id, ?array $before): void
    {
        $current = self::find_line($cart, $product_id, $variation_id);
        if (null === $current) {
            return;
        }

        $previous = null !== $before ? (int) $before['qty'] : 0;
        if ($previous <= 0) {
            $cart->remove_cart_item($current['key']);
            return;
        }

        $cart->set_quantity($current['key'], $previous, true);
    }

    /**
     * Success notice text from the `added_notice` setting.
     *
     * @param array<string,mixed> $settings Feature settings.
     * @param WC_Product          $main     Main product (or its variation).
     * @param WC_Product          $extra    Recommended product (or its variation).
     * @param array<string,mixed> $rule     Matched rule.
     */
    private static function success_message(array $settings, WC_Product $main, WC_Product $extra, array $rule): string
    {
        $type  = (string) ($rule['discount_type'] ?? 'percent');
        $value = max(0.0, (float) ($rule['discount_value'] ?? 0.0));

        $discount = 'fixed' === $type
            ? html_entity_decode(wp_strip_all_tags(wc_price($value)), ENT_QUOTES, 'UTF-8')
            : number_format_i18n($value, floor($value) === $value ? 0 : 2) . '%';

        $message = trim(strtr(
            (string) ($settings['added_notice'] ?? ''),
            array(
                '{discount}' => $discount,
                '{main}'     => (string) $main->get_name(),
                '{extra}'    => (string) $extra->get_name(),
            )
        ));

        if ('' === $message) {
            $message = sprintf(
                /* translators: %s: discount label (percentage or amount). */
                __('Pachetul a fost adăugat. Reducerea de %s se aplică automat în coș.', 'adc-marketing'),
                $discount
            );
        }

        return $message;
    }

    /**
     * Show an error notice and redirect back to the product page.
     *
     * @param int    $main_id Main product id used for the permalink fallback.
     * @param string $message Error message, '' to redirect silently.
     */
    private static function fail(int $main_id, string $message): never
    {
        if ('' !== $message && function_exists('wc_add_notice')) {
            wc_add_notice($message, 'error');
        }

        $referer = function_exists('wp_get_referer') ? wp_get_referer() : false;
        if (is_string($referer) && '' !== $referer) {
            $target = $referer;
        } elseif ($main_id > 0 && function_exists('get_permalink')) {
            $target = (string) get_permalink($main_id);
        } else {
            $target = home_url('/');
        }

        wp_safe_redirect($target);
        exit;
    }
}
