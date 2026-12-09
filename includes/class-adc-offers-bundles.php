<?php
/**
 * Rules, settings and resolution core for the product-bundle feature ("Pachete de produse").
 *
 * Owns three things only (docs/OFFERS-BUNDLES.md §2, §3, §4):
 * - the `offers_bundles` settings group defaults and sanitiser;
 * - the per-product rule list stored in post meta `_adc_bundles`;
 * - the deterministic, page-cache-safe resolution of a main product to concrete
 *   extra product/variation ids (manual pick, cross-sells, related, automatic rules).
 *
 * Rendering, assets, cart fees and order meta live in their own classes. Every value
 * here is derived from the catalog and the settings: no randomness, no per-user data.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Bundle settings, per-product rules and extra-product resolution.
 */
final class ADC_Offers_Bundles
{
    /** Settings group name in ADC_Settings (option `adc_settings_offers_bundles`). */
    public const GROUP = 'offers_bundles';

    /** Product meta key holding the rule list of a main product. */
    public const META_KEY = '_adc_bundles';

    /** Maximum number of stored rules per main product. */
    public const MAX_RULES = 3;

    /** Maximum number of bundles rendered for one main product (1 primary + 1 secondary). */
    public const MAX_RENDERED = 2;

    /** Accepted discount types. */
    private const DISCOUNT_TYPES = array('percent', 'fixed');

    /** Accepted box placements. */
    private const PLACEMENTS = array('after_add_to_cart', 'after_summary', 'shortcode_only');

    /** Accepted rule modes. */
    private const RULE_MODES = array('manual', 'auto');

    /** Accepted variation picks for a variable extra. */
    private const VARIATION_PICKS = array('cheapest', 'expensive', 'specific');

    /** Accepted default modes for new rows. */
    private const RULE_SOURCES = array('auto', 'manual');

    /** Accepted automatic-rule orderings. */
    private const RULE_ORDERINGS = array('popularity', 'price_close', 'newest', 'menu_order');

    /** Accepted fallback chains. */
    private const RULE_FALLBACKS = array('cross_sells', 'related', 'none');

    /** Hard cap for the two notice texts (characters). */
    private const NOTE_MAX_LENGTH = 300;

    /** Upper bound of the automatic candidate window. */
    private const CANDIDATE_LIMIT = 20;

    /** Number of related products requested per resolution. */
    private const RELATED_LIMIT = 5;

    /** Whether boot() already ran in this request. */
    private static bool $booted = false;

    /** Request cache: main product id => normalized rule rows. */
    private static array $rules_cache = array();

    /** Request cache: main product id => rendered rows. */
    private static array $resolve_cache = array();

    /** Request cache: main product id => pricing rows. */
    private static array $resolved_rows_cache = array();

    /** Request cache: main product id => automatic pick. */
    private static array $auto_cache = array();

    /**
     * Boot the feature core.
     *
     * Idempotent. This chunk registers no hooks: rendering, assets, the cart fee and
     * order persistence are owned by other classes and booted by the Offers module.
     */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;
    }

    /**
     * Group defaults, exactly as stored/sanitized.
     *
     * @return array{
     *     enabled:bool,
     *     discount_type:string,
     *     discount_value:float,
     *     placement:string,
     *     show_secondary:bool,
     *     max_qty:int,
     *     show_savings:bool,
     *     added_notice:string,
     *     cart_notice:string,
     *     rules_source:string,
     *     rules_same_category:bool,
     *     rules_price_min_ratio:int,
     *     rules_price_max_ratio:int,
     *     rules_exclude_sale:bool,
     *     rules_orderby:string,
     *     rules_exclude_categories:int[],
     *     rules_exclude_tags:int[],
     *     rules_exclude_products:int[],
     *     rules_fallback:string
     * }
     */
    public static function defaults(): array
    {
        return array(
            'enabled'                 => false,
            'discount_type'           => 'percent',
            'discount_value'          => 5.0,
            'placement'               => 'after_add_to_cart',
            'show_secondary'          => false,
            'max_qty'                 => 1,
            'show_savings'            => true,
            'added_notice'            => __('Pachetul a fost adăugat. Reducerea de {discount} se aplică automat în coș.', 'adc-marketing'),
            'cart_notice'             => __('Pachet {main} + {extra}: {discount} reducere aplicată.', 'adc-marketing'),
            'rules_source'            => 'auto',
            'rules_same_category'     => true,
            'rules_price_min_ratio'   => 50,
            'rules_price_max_ratio'   => 150,
            'rules_exclude_sale'      => false,
            'rules_orderby'           => 'popularity',
            'rules_exclude_categories' => array(),
            'rules_exclude_tags'      => array(),
            'rules_exclude_products'  => array(),
            'rules_fallback'          => 'cross_sells',
        );
    }

    /**
     * Complete, normalized settings read from ADC_Settings (never written here).
     *
     * @return array{
     *     enabled:bool,
     *     discount_type:string,
     *     discount_value:float,
     *     placement:string,
     *     show_secondary:bool,
     *     max_qty:int,
     *     show_savings:bool,
     *     added_notice:string,
     *     cart_notice:string,
     *     rules_source:string,
     *     rules_same_category:bool,
     *     rules_price_min_ratio:int,
     *     rules_price_max_ratio:int,
     *     rules_exclude_sale:bool,
     *     rules_orderby:string,
     *     rules_exclude_categories:int[],
     *     rules_exclude_tags:int[],
     *     rules_exclude_products:int[],
     *     rules_fallback:string
     * }
     */
    public static function settings(): array
    {
        $stored = array();

        if (class_exists('ADC_Settings') && method_exists('ADC_Settings', 'all')) {
            $all = ADC_Settings::all(self::GROUP);
            $stored = is_array($all) ? $all : array();
        }

        return self::sanitize_settings(array(), $stored);
    }

    /**
     * Sanitize the whole settings group.
     *
     * Contract (ADC_Settings::register_group): a key absent from `$input` keeps the value
     * from `$current`; only an explicit ''/0/false coming from the form may clear it.
     *
     * @param array<string,mixed> $input   Raw submitted values.
     * @param array<string,mixed> $current Values currently stored (may be partial).
     * @return array{
     *     enabled:bool,
     *     discount_type:string,
     *     discount_value:float,
     *     placement:string,
     *     show_secondary:bool,
     *     max_qty:int,
     *     show_savings:bool,
     *     added_notice:string,
     *     cart_notice:string,
     *     rules_source:string,
     *     rules_same_category:bool,
     *     rules_price_min_ratio:int,
     *     rules_price_max_ratio:int,
     *     rules_exclude_sale:bool,
     *     rules_orderby:string,
     *     rules_exclude_categories:int[],
     *     rules_exclude_tags:int[],
     *     rules_exclude_products:int[],
     *     rules_fallback:string
     * }
     */
    public static function sanitize_settings(array $input, array $current): array
    {
        $defaults = self::defaults();
        $values   = array_merge(
            $defaults,
            self::without_nulls($current),
            self::without_nulls($input)
        );

        $type = self::enum($values['discount_type'] ?? 'percent', self::DISCOUNT_TYPES, 'percent');

        $min_ratio = self::int_range($values['rules_price_min_ratio'] ?? 50, 1, 500, 50);
        $max_ratio = self::int_range($values['rules_price_max_ratio'] ?? 150, 1, 500, 150);
        if ($min_ratio > $max_ratio) {
            // An inverted range would filter out every candidate; swap it into a usable window.
            [$min_ratio, $max_ratio] = array($max_ratio, $min_ratio);
        }

        return array(
            'enabled'                  => self::to_bool($values['enabled'] ?? false),
            'discount_type'            => $type,
            'discount_value'           => self::clamp_discount(
                self::to_float($values['discount_value'] ?? 5.0, 5.0),
                $type
            ),
            'placement'                => self::enum($values['placement'] ?? 'after_add_to_cart', self::PLACEMENTS, 'after_add_to_cart'),
            'show_secondary'           => self::to_bool($values['show_secondary'] ?? false),
            'max_qty'                  => self::int_range($values['max_qty'] ?? 1, 1, 5, 1),
            'show_savings'             => self::to_bool($values['show_savings'] ?? true),
            'added_notice'             => self::notice_text($values['added_notice'] ?? '', $defaults['added_notice']),
            'cart_notice'              => self::notice_text($values['cart_notice'] ?? '', $defaults['cart_notice']),
            'rules_source'             => self::enum($values['rules_source'] ?? 'auto', self::RULE_SOURCES, 'auto'),
            'rules_same_category'      => self::to_bool($values['rules_same_category'] ?? true),
            'rules_price_min_ratio'    => $min_ratio,
            'rules_price_max_ratio'    => $max_ratio,
            'rules_exclude_sale'       => self::to_bool($values['rules_exclude_sale'] ?? false),
            'rules_orderby'            => self::enum($values['rules_orderby'] ?? 'popularity', self::RULE_ORDERINGS, 'popularity'),
            'rules_exclude_categories' => self::id_list($values['rules_exclude_categories'] ?? array()),
            'rules_exclude_tags'       => self::id_list($values['rules_exclude_tags'] ?? array()),
            'rules_exclude_products'   => self::id_list($values['rules_exclude_products'] ?? array()),
            'rules_fallback'           => self::enum($values['rules_fallback'] ?? 'cross_sells', self::RULE_FALLBACKS, 'cross_sells'),
        );
    }

    /**
     * Normalized rule rows stored on a main product (max MAX_RULES, corrupt meta tolerated).
     *
     * No WooCommerce calls: this is a pure meta read, safe on any request.
     *
     * @param int $main_id Main product id.
     * @return array<int,array{
     *     enabled:bool,
     *     mode:string,
     *     extra_id:int,
     *     variation_id:int,
     *     variation_pick:string,
     *     secondary:bool,
     *     discount_type:string,
     *     discount_value:float|null
     * }>
     */
    public static function get_rules(int $main_id): array
    {
        $main_id = max(0, $main_id);
        if ($main_id <= 0) {
            return array();
        }

        if (array_key_exists($main_id, self::$rules_cache)) {
            return self::$rules_cache[$main_id];
        }

        $rules = array();

        if (function_exists('get_post_meta')) {
            $raw = get_post_meta($main_id, self::META_KEY, true);
            if (is_array($raw)) {
                foreach ($raw as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $rule = self::normalize_rule($row);
                    if (null === $rule) {
                        continue;
                    }
                    $rules[] = $rule;
                    if (count($rules) >= self::MAX_RULES) {
                        break;
                    }
                }
            }
        }

        self::$rules_cache[$main_id] = $rules;

        return $rules;
    }

    /**
     * Validate and normalize a rule list before it is stored on a main product.
     *
     * Drops self-references, duplicates and unusable manual extras; keeps disabled rows;
     * honours only the first `secondary` flag and only one `auto` row; caps at MAX_RULES.
     *
     * @param array<int,mixed> $rows    Candidate rows (shape of one `_adc_bundles` entry).
     * @param int              $main_id Main product the rules belong to.
     * @return array<int,array{
     *     enabled:bool,
     *     mode:string,
     *     extra_id:int,
     *     variation_id:int,
     *     variation_pick:string,
     *     secondary:bool,
     *     discount_type:string,
     *     discount_value:float|null
     * }>
     */
    public static function sanitize_bundles(array $rows, int $main_id): array
    {
        $main_id    = max(0, $main_id);
        $can_check  = function_exists('wc_get_product');
        $clean      = array();
        $seen       = array();
        $auto_taken = false;
        $secondary_taken = false;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (count($clean) >= self::MAX_RULES) {
                break;
            }

            $rule = self::normalize_rule($row);
            if (null === $rule) {
                continue;
            }

            if ('auto' === $rule['mode']) {
                if ($auto_taken) {
                    continue;
                }
                $signature = 'auto';
            } else {
                if ($rule['extra_id'] <= 0) {
                    continue;
                }
                if ($main_id > 0 && $rule['extra_id'] === $main_id) {
                    // The main product cannot be its own extra.
                    continue;
                }
                if ($can_check && !self::manual_rule_is_valid($rule)) {
                    continue;
                }
                $signature = $rule['extra_id'] . ':' . $rule['variation_id'];
            }

            if (isset($seen[$signature])) {
                continue;
            }
            $seen[$signature] = true;

            if ($rule['secondary']) {
                if ($secondary_taken) {
                    $rule['secondary'] = false;
                } else {
                    $secondary_taken = true;
                }
            }

            if ('auto' === $rule['mode']) {
                $auto_taken = true;
            }

            $clean[] = $rule;
        }

        return array_values($clean);
    }

    /**
     * Rendered bundles for one main product (0..MAX_RENDERED rows).
     *
     * Slot one holds the first rule resolved with `secondary=false`, slot two the first
     * rule resolved with `secondary=true` while `show_secondary` is on. Slots are filled
     * independently of row order, so a secondary rule stored first never swallows the
     * primary slot, and a rule can only ever fill the slot its own flag selects. Empty
     * when the master switch is off or the main product is not sellable.
     *
     * @param int $main_id Main product id.
     * @return array<int,array{
     *     rule_index:int,
     *     secondary:bool,
     *     main_id:int,
     *     variation_id:int,
     *     extra_id:int,
     *     extra_variation_id:int,
     *     discount_type:string,
     *     discount_value:float
     * }>
     */
    public static function resolve_for_product(int $main_id): array
    {
        $main_id = max(0, $main_id);
        if ($main_id <= 0) {
            return array();
        }

        if (array_key_exists($main_id, self::$resolve_cache)) {
            return self::$resolve_cache[$main_id];
        }

        $rows     = array();
        $settings = self::settings();
        $main     = $settings['enabled'] ? self::load_product($main_id) : null;

        if (null !== $main && self::main_is_available($main)) {
            // A product can never be paired with itself or be used twice.
            $used      = array($main_id => true);
            $primary   = null;
            $secondary = null;

            foreach (self::get_rules($main_id) as $index => $rule) {
                // Stop as soon as no further rule could fill an empty slot.
                if (null !== $primary && (null !== $secondary || !$settings['show_secondary'])) {
                    break;
                }
                if (empty($rule['enabled'])) {
                    continue;
                }

                // Slots are assigned by the rule flag, never by rule order: a secondary
                // rule can never take the primary slot and vice versa.
                $targets_secondary = !empty($rule['secondary']);
                if ($targets_secondary) {
                    if (empty($settings['show_secondary']) || null !== $secondary) {
                        continue;
                    }
                } elseif (null !== $primary) {
                    continue;
                }

                $resolved = self::resolve_rule($main_id, $rule, $settings, $used);
                if (null === $resolved) {
                    continue;
                }

                $used[$resolved['extra_id']] = true;
                $row = array(
                    'rule_index'         => (int) $index,
                    'secondary'          => $targets_secondary,
                    'main_id'            => $main_id,
                    'variation_id'       => 0,
                    'extra_id'           => $resolved['extra_id'],
                    'extra_variation_id' => $resolved['extra_variation_id'],
                    'discount_type'      => $resolved['discount_type'],
                    'discount_value'     => $resolved['discount_value'],
                );

                if ($targets_secondary) {
                    $secondary = $row;
                } else {
                    $primary = $row;
                }
            }

            // The primary box always renders first, the secondary one second.
            if (null !== $primary) {
                $rows[] = $primary;
            }
            if (null !== $secondary) {
                $rows[] = $secondary;
            }
        }

        self::$resolve_cache[$main_id] = $rows;

        return $rows;
    }

    /**
     * Every enabled rule of a main product resolved to concrete ids, for cart pricing.
     *
     * No render cap and no `secondary` filtering: the cart fee must see all live pairs.
     * Rows that cannot be resolved to an available product are skipped.
     *
     * @param int $main_id Main product id.
     * @return array<int,array{extra_id:int,extra_variation_id:int,discount_type:string,discount_value:float}>
     */
    public static function resolved_rules(int $main_id): array
    {
        $main_id = max(0, $main_id);
        if ($main_id <= 0) {
            return array();
        }

        if (array_key_exists($main_id, self::$resolved_rows_cache)) {
            return self::$resolved_rows_cache[$main_id];
        }

        $rows     = array();
        $settings = self::settings();

        if ($settings['enabled'] && null !== self::load_product($main_id)) {
            $used = array($main_id => true);
            $seen = array();

            foreach (self::get_rules($main_id) as $rule) {
                if (empty($rule['enabled'])) {
                    continue;
                }

                $resolved = self::resolve_rule($main_id, $rule, $settings, $used);
                if (null === $resolved) {
                    continue;
                }

                $signature = $resolved['extra_id'] . ':' . $resolved['extra_variation_id'];
                if (isset($seen[$signature])) {
                    continue;
                }
                $seen[$signature] = true;
                $used[$resolved['extra_id']] = true;

                $rows[] = array(
                    'extra_id'           => $resolved['extra_id'],
                    'extra_variation_id' => $resolved['extra_variation_id'],
                    'discount_type'      => $resolved['discount_type'],
                    'discount_value'     => $resolved['discount_value'],
                );
            }
        }

        self::$resolved_rows_cache[$main_id] = $rows;

        return $rows;
    }

    /**
     * First product the automatic rule engine suggests for a main product.
     *
     * Deterministic and cache-safe: one `wc_get_products()` window plus a PHP post-filter
     * (purchasable, visible, in stock, priced, ratio window, sale/category/tag/product
     * exclusions) and a PHP ranking. No randomness, no per-user data, no transients.
     *
     * @param int $main_id Main product id.
     * @return int Candidate product id, 0 when nothing qualifies.
     */
    public static function pick_auto_extra(int $main_id): int
    {
        $main_id = max(0, $main_id);
        if ($main_id <= 0) {
            return 0;
        }

        if (array_key_exists($main_id, self::$auto_cache)) {
            return self::$auto_cache[$main_id];
        }

        $pick     = 0;
        $settings = self::settings();
        $main     = self::load_product($main_id);

        if (null !== $main && function_exists('wc_get_products')) {
            $pick = self::query_candidates($main, $main_id, $settings);
        }

        self::$auto_cache[$main_id] = $pick;

        return $pick;
    }

    /**
     * Cheapest or most expensive in-stock, purchasable variation of a variable product.
     *
     * `specific` is resolved by the caller (it owns the stored variation id). Ties pick
     * the lowest variation id.
     *
     * @param int    $extra_id Variable parent product id.
     * @param string $pick     `cheapest` or `expensive`.
     * @return int Variation id, 0 when the parent is not variable or has no usable child.
     */
    public static function find_extra_variation(int $extra_id, string $pick): int
    {
        if ($extra_id <= 0 || ('cheapest' !== $pick && 'expensive' !== $pick)) {
            return 0;
        }

        $parent = self::load_product($extra_id);
        if (null === $parent || !self::is_variable($parent)) {
            return 0;
        }

        $children = method_exists($parent, 'get_children') ? (array) $parent->get_children() : array();
        $children = array_values(array_filter(array_map('intval', $children), static fn (int $id): bool => $id > 0));
        sort($children);

        $best_id    = 0;
        $best_price = null;

        foreach ($children as $child_id) {
            $variation = self::load_product($child_id);
            if (null === $variation) {
                continue;
            }
            if (!self::is_purchasable($variation) || !self::is_in_stock($variation)) {
                continue;
            }

            $price = self::product_price($variation);
            if ($price <= 0.0) {
                continue;
            }

            $better = null === $best_price
                || ('cheapest' === $pick && $price < $best_price)
                || ('expensive' === $pick && $price > $best_price);

            if ($better) {
                $best_id    = $child_id;
                $best_price = $price;
            }
        }

        return $best_id;
    }

    /**
     * Normalize one raw rule row into the canonical shape.
     *
     * Unknown keys are dropped; an `auto` row never carries an extra id and only a
     * `specific` pick keeps a variation id.
     *
     * @param array<string,mixed> $row Raw meta row.
     * @return array{
     *     enabled:bool,
     *     mode:string,
     *     extra_id:int,
     *     variation_id:int,
     *     variation_pick:string,
     *     secondary:bool,
     *     discount_type:string,
     *     discount_value:float|null
     * }|null
     */
    private static function normalize_rule(array $row): ?array
    {
        $mode       = self::enum($row['mode'] ?? 'manual', self::RULE_MODES, 'manual');
        $pick       = self::enum($row['variation_pick'] ?? 'cheapest', self::VARIATION_PICKS, 'cheapest');
        $extra_id   = self::to_absint($row['extra_id'] ?? 0);
        $variation  = self::to_absint($row['variation_id'] ?? 0);

        if ('auto' === $mode) {
            $extra_id = 0;
        }
        if ('specific' !== $pick) {
            $variation = 0;
        }

        $raw_type  = $row['discount_type'] ?? '';
        $type      = is_string($raw_type) ? strtolower(trim($raw_type)) : '';
        $type      = in_array($type, self::DISCOUNT_TYPES, true) ? $type : '';

        $raw_value = $row['discount_value'] ?? null;
        $value     = null;
        if (null !== $raw_value && '' !== $raw_value && is_numeric($raw_value)) {
            // Clamped again at resolution time against the effective (possibly inherited) type.
            $value = min(1000000.0, max(0.0, round((float) $raw_value, 2)));
        }

        return array(
            'enabled'        => self::to_bool($row['enabled'] ?? false),
            'mode'           => $mode,
            'extra_id'       => $extra_id,
            'variation_id'   => $variation,
            'variation_pick' => $pick,
            'secondary'      => self::to_bool($row['secondary'] ?? false),
            'discount_type'  => $type,
            'discount_value' => $value,
        );
    }

    /**
     * Whether a manual rule points at a usable extra product.
     *
     * The extra must be published, catalog-visible, purchasable with a price (spec §3).
     * A variable extra must additionally have a usable binding: the stored `specific`
     * variation, or a purchasable in-stock child for `cheapest`/`expensive`.
     *
     * @param array{
     *     enabled:bool,
     *     mode:string,
     *     extra_id:int,
     *     variation_id:int,
     *     variation_pick:string,
     *     secondary:bool,
     *     discount_type:string,
     *     discount_value:float|null
     * } $rule Normalized rule.
     */
    private static function manual_rule_is_valid(array $rule): bool
    {
        $extra = self::load_product($rule['extra_id']);
        if (null === $extra || !self::is_published($extra) || !self::is_visible_product($extra)) {
            return false;
        }

        if (!self::is_variable($extra)) {
            return self::is_purchasable($extra) && self::product_price($extra) > 0.0;
        }

        if ('specific' !== $rule['variation_pick']) {
            return self::find_extra_variation($rule['extra_id'], $rule['variation_pick']) > 0;
        }

        if ($rule['variation_id'] <= 0) {
            return false;
        }

        $children = method_exists($extra, 'get_children') ? (array) $extra->get_children() : array();
        $children = array_map('intval', $children);
        if (!in_array($rule['variation_id'], $children, true)) {
            return false;
        }

        $variation = self::load_product($rule['variation_id']);
        if (null === $variation) {
            return false;
        }

        return self::is_purchasable($variation) && self::product_price($variation) > 0.0;
    }

    /**
     * Resolve one rule to a concrete, available extra.
     *
     * Candidate order: the manual pick (or the automatic pick for `auto` rows), then the
     * configured fallback chain (cross-sells → related → automatic pick).
     *
     * @param int   $main_id  Main product id.
     * @param array{
     *     enabled:bool,
     *     mode:string,
     *     extra_id:int,
     *     variation_id:int,
     *     variation_pick:string,
     *     secondary:bool,
     *     discount_type:string,
     *     discount_value:float|null
     * } $rule     Normalized rule.
     * @param array<string,mixed> $settings Normalized settings.
     * @param array<int,bool>     $used     Extra parent ids already used in this resolution.
     * @return array{extra_id:int,extra_variation_id:int,discount_type:string,discount_value:float}|null
     */
    private static function resolve_rule(int $main_id, array $rule, array $settings, array $used): ?array
    {
        foreach (self::candidate_ids($main_id, $rule, $settings) as $candidate_id) {
            if ($candidate_id <= 0 || $candidate_id === $main_id || isset($used[$candidate_id])) {
                continue;
            }

            $resolved = self::resolve_candidate($candidate_id, $rule['variation_pick'], $rule['variation_id']);
            if (null === $resolved) {
                continue;
            }

            return self::apply_discount($resolved, $rule, $settings);
        }

        return null;
    }

    /**
     * Ordered, de-duplicated candidate product ids for one rule.
     *
     * @param int   $main_id  Main product id.
     * @param array{
     *     enabled:bool,
     *     mode:string,
     *     extra_id:int,
     *     variation_id:int,
     *     variation_pick:string,
     *     secondary:bool,
     *     discount_type:string,
     *     discount_value:float|null
     * } $rule     Normalized rule.
     * @param array<string,mixed> $settings Normalized settings.
     * @return int[]
     */
    private static function candidate_ids(int $main_id, array $rule, array $settings): array
    {
        $ids = array();

        if ('manual' === $rule['mode']) {
            if ($rule['extra_id'] > 0) {
                $ids[] = $rule['extra_id'];
            }
        } else {
            $auto = self::pick_auto_extra($main_id);
            if ($auto > 0) {
                $ids[] = $auto;
            }
        }

        $fallback = (string) ($settings['rules_fallback'] ?? 'cross_sells');
        if ('none' !== $fallback) {
            if ('cross_sells' === $fallback) {
                $ids = array_merge($ids, self::cross_sell_ids($main_id));
            }
            $ids = array_merge($ids, self::related_ids($main_id));

            $auto = self::pick_auto_extra($main_id);
            if ($auto > 0) {
                $ids[] = $auto;
            }
        }

        $ids = array_map('intval', $ids);

        return array_values(array_unique($ids));
    }

    /**
     * Concrete extra ids for a candidate parent, or null when it is not usable.
     *
     * Simple product → itself. Variable parent → the stored specific variation, or the
     * cheapest / most expensive in-stock variation.
     *
     * @param int    $product_id          Candidate parent product id.
     * @param string $pick                Variation pick of the rule.
     * @param int    $stored_variation_id Variation id stored on the rule.
     * @return array{extra_id:int,extra_variation_id:int}|null
     */
    private static function resolve_candidate(int $product_id, string $pick, int $stored_variation_id = 0): ?array
    {
        $product = self::load_product($product_id);
        if (null === $product || !self::is_published($product) || !self::is_visible_product($product)) {
            return null;
        }

        if (!self::is_variable($product)) {
            if (!self::is_purchasable($product) || !self::is_in_stock($product) || self::product_price($product) <= 0.0) {
                return null;
            }

            return array('extra_id' => $product_id, 'extra_variation_id' => 0);
        }

        $variation_id = 0;

        if ('specific' === $pick) {
            if ($stored_variation_id <= 0) {
                return null;
            }
            $children = method_exists($product, 'get_children') ? array_map('intval', (array) $product->get_children()) : array();
            if (!in_array($stored_variation_id, $children, true)) {
                return null;
            }
            $variation_id = $stored_variation_id;
        } else {
            $variation_id = self::find_extra_variation($product_id, $pick);
        }

        if ($variation_id <= 0) {
            return null;
        }

        $variation = self::load_product($variation_id);
        if (null === $variation
            || !self::is_purchasable($variation)
            || !self::is_in_stock($variation)
            || self::product_price($variation) <= 0.0
        ) {
            return null;
        }

        return array('extra_id' => $product_id, 'extra_variation_id' => $variation_id);
    }

    /**
     * Attach the effective discount (rule override or inherited global value).
     *
     * @param array{extra_id:int,extra_variation_id:int} $resolved Resolved ids.
     * @param array{
     *     enabled:bool,
     *     mode:string,
     *     extra_id:int,
     *     variation_id:int,
     *     variation_pick:string,
     *     secondary:bool,
     *     discount_type:string,
     *     discount_value:float|null
     * } $rule     Normalized rule.
     * @param array<string,mixed> $settings Normalized settings.
     * @return array{extra_id:int,extra_variation_id:int,discount_type:string,discount_value:float}
     */
    private static function apply_discount(array $resolved, array $rule, array $settings): array
    {
        $type = in_array($rule['discount_type'], self::DISCOUNT_TYPES, true)
            ? (string) $rule['discount_type']
            : (string) $settings['discount_type'];

        $value = null !== $rule['discount_value']
            ? (float) $rule['discount_value']
            : (float) $settings['discount_value'];

        return array(
            'extra_id'           => (int) $resolved['extra_id'],
            'extra_variation_id' => (int) $resolved['extra_variation_id'],
            'discount_type'      => $type,
            'discount_value'     => self::clamp_discount($value, $type),
        );
    }

    /**
     * Run the automatic rule query and rank its candidates, returning the best id.
     *
     * @param object              $main     Main product object.
     * @param int                 $main_id  Main product id.
     * @param array<string,mixed> $settings Normalized settings.
     */
    private static function query_candidates(object $main, int $main_id, array $settings): int
    {
        $excluded = array_merge(array($main_id), self::id_list($settings['rules_exclude_products'] ?? array()));
        $excluded = array_values(array_unique(array_map('intval', $excluded)));

        $orderby = (string) ($settings['rules_orderby'] ?? 'popularity');

        $args = array(
            'status'       => 'publish',
            'type'         => 'simple',
            'stock_status' => 'instock',
            'limit'        => self::CANDIDATE_LIMIT,
            'return'       => 'ids',
            'exclude'      => $excluded,
            'orderby'      => self::query_orderby($orderby),
            'order'        => self::query_order($orderby),
        );

        if (!empty($settings['rules_same_category'])) {
            $slugs = self::category_slugs($main_id);
            if (array() !== $slugs) {
                $args['category'] = $slugs;
            }
        }

        $ids = wc_get_products($args);
        if (!is_array($ids)) {
            return 0;
        }

        $main_price   = self::display_price($main);
        $min_ratio    = (int) ($settings['rules_price_min_ratio'] ?? 50);
        $max_ratio    = (int) ($settings['rules_price_max_ratio'] ?? 150);
        $skip_on_sale = !empty($settings['rules_exclude_sale']);
        $exclude_cats = self::id_list($settings['rules_exclude_categories'] ?? array());
        $exclude_tags = self::id_list($settings['rules_exclude_tags'] ?? array());

        $candidates = array();

        foreach ($ids as $raw_id) {
            $id = (int) $raw_id;
            if ($id <= 0 || $id === $main_id || in_array($id, $excluded, true)) {
                continue;
            }

            $product = self::load_product($id);
            if (null === $product) {
                continue;
            }
            if (!self::is_published($product)
                || !self::is_purchasable($product)
                || !self::is_visible_product($product)
                || !self::is_in_stock($product)
                || self::product_price($product) <= 0.0
            ) {
                continue;
            }

            $price = self::display_price($product);
            if ($price <= 0.0) {
                $price = self::product_price($product);
            }

            if ($main_price > 0.0) {
                $ratio = $price * 100.0 / $main_price;
                if ($ratio < (float) $min_ratio || $ratio > (float) $max_ratio) {
                    continue;
                }
            }

            if ($skip_on_sale && self::is_on_sale($product)) {
                continue;
            }
            if (self::in_terms($id, 'product_cat', $exclude_cats)) {
                continue;
            }
            if (self::in_terms($id, 'product_tag', $exclude_tags)) {
                continue;
            }

            $candidates[] = array(
                'id'    => $id,
                'price' => $price,
                'sales' => self::total_sales($product),
                'date'  => self::date_created($product),
                'order' => self::menu_order($product),
            );
        }

        if (array() === $candidates) {
            return 0;
        }

        usort(
            $candidates,
            static fn (array $a, array $b): int => self::compare_candidates($a, $b, $orderby, $main_price)
        );

        return (int) $candidates[0]['id'];
    }

    /**
     * Total ordering between two automatic candidates.
     *
     * @param array{id:int,price:float,sales:int,date:int,order:int} $a        Candidate.
     * @param array{id:int,price:float,sales:int,date:int,order:int} $b        Candidate.
     * @param string $orderby     Requested ordering.
     * @param float  $main_price  Main product display price.
     */
    private static function compare_candidates(array $a, array $b, string $orderby, float $main_price): int
    {
        switch ($orderby) {
            case 'price_close':
                $cmp = abs($a['price'] - $main_price) <=> abs($b['price'] - $main_price);
                if (0 !== $cmp) {
                    return $cmp;
                }
                $cmp = $b['sales'] <=> $a['sales'];
                break;
            case 'newest':
                $cmp = $b['date'] <=> $a['date'];
                break;
            case 'menu_order':
                $cmp = $a['order'] <=> $b['order'];
                break;
            case 'popularity':
            default:
                $cmp = $b['sales'] <=> $a['sales'];
                break;
        }

        return 0 !== $cmp ? $cmp : ($a['id'] <=> $b['id']);
    }

    /**
     * Map the settings ordering to the `wc_get_products()` orderby argument.
     *
     * @param string $orderby `popularity`|`price_close`|`newest`|`menu_order`.
     */
    private static function query_orderby(string $orderby): string
    {
        return match ($orderby) {
            'price_close' => 'price',
            'newest'      => 'date',
            'menu_order'  => 'menu_order',
            default       => 'popularity',
        };
    }

    /**
     * Query direction matching the settings ordering.
     *
     * @param string $orderby `popularity`|`price_close`|`newest`|`menu_order`.
     */
    private static function query_order(string $orderby): string
    {
        return in_array($orderby, array('price_close', 'menu_order'), true) ? 'ASC' : 'DESC';
    }

    /**
     * Cross-sell ids of a product (empty when unavailable).
     *
     * @param int $main_id Main product id.
     * @return int[]
     */
    private static function cross_sell_ids(int $main_id): array
    {
        $product = self::load_product($main_id);
        if (null === $product) {
            return array();
        }

        $ids = method_exists($product, 'get_cross_sell_ids') ? (array) $product->get_cross_sell_ids() : array();

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /**
     * Related product ids of a product (empty when WooCommerce is unavailable).
     *
     * @param int $main_id Main product id.
     * @return int[]
     */
    private static function related_ids(int $main_id): array
    {
        if (!function_exists('wc_get_related_products')) {
            return array();
        }

        $ids = wc_get_related_products($main_id, self::RELATED_LIMIT);

        return is_array($ids) ? array_values(array_unique(array_map('intval', $ids))) : array();
    }

    /**
     * Product category slugs of a product (used by the automatic query).
     *
     * @param int $product_id Product id.
     * @return string[]
     */
    private static function category_slugs(int $product_id): array
    {
        $term_ids = array();

        if (function_exists('wc_get_product_term_ids')) {
            $term_ids = (array) wc_get_product_term_ids($product_id, 'product_cat');
        } elseif (function_exists('wp_get_post_terms')) {
            $term_ids = (array) wp_get_post_terms($product_id, 'product_cat', array('fields' => 'ids'));
        }

        if (array() === $term_ids || !function_exists('get_term')) {
            return array();
        }

        $slugs = array();
        foreach ($term_ids as $term_id) {
            $term = get_term((int) $term_id, 'product_cat');
            if (is_object($term) && isset($term->slug) && is_string($term->slug) && '' !== $term->slug) {
                $slugs[] = $term->slug;
            }
        }

        return array_values(array_unique($slugs));
    }

    /**
     * Whether a product belongs to any of the given term ids (no-op for an empty list).
     *
     * @param int    $product_id Product id.
     * @param string $taxonomy   Taxonomy name.
     * @param int[]  $term_ids   Excluded term ids.
     */
    private static function in_terms(int $product_id, string $taxonomy, array $term_ids): bool
    {
        if (array() === $term_ids || !function_exists('has_term')) {
            return false;
        }

        return (bool) has_term($term_ids, $taxonomy, $product_id);
    }

    /**
     * Load a product object, null when WooCommerce or the product is unavailable.
     *
     * @param int $product_id Product or variation id.
     */
    private static function load_product(int $product_id): ?object
    {
        if ($product_id <= 0 || !function_exists('wc_get_product')) {
            return null;
        }

        $product = wc_get_product($product_id);

        return is_object($product) ? $product : null;
    }

    /**
     * Main product must be published, purchasable and visible to show a box at all.
     *
     * @param mixed $product Product object.
     */
    private static function main_is_available(mixed $product): bool
    {
        return self::is_published($product)
            && self::is_purchasable($product)
            && self::is_visible_product($product);
    }

    /**
     * Whether the object is a variable product.
     *
     * @param mixed $product Product object.
     */
    private static function is_variable(mixed $product): bool
    {
        return is_object($product) && method_exists($product, 'is_type') && (bool) $product->is_type('variable');
    }

    /**
     * Whether the product status is `publish`.
     *
     * @param mixed $product Product object.
     */
    private static function is_published(mixed $product): bool
    {
        if (!is_object($product) || !method_exists($product, 'get_status')) {
            return false;
        }

        return 'publish' === $product->get_status();
    }

    /**
     * Whether the product can be purchased.
     *
     * @param mixed $product Product object.
     */
    private static function is_purchasable(mixed $product): bool
    {
        if (!is_object($product) || !method_exists($product, 'is_purchasable')) {
            return false;
        }

        return (bool) $product->is_purchasable();
    }

    /**
     * Whether the product is catalog-visible (treated as visible when the API is absent).
     *
     * @param mixed $product Product object.
     */
    private static function is_visible_product(mixed $product): bool
    {
        if (!is_object($product) || !method_exists($product, 'is_visible')) {
            return is_object($product);
        }

        return (bool) $product->is_visible();
    }

    /**
     * Whether the product is in stock (conservatively true when the API is absent).
     *
     * @param mixed $product Product object.
     */
    private static function is_in_stock(mixed $product): bool
    {
        if (!is_object($product) || !method_exists($product, 'is_in_stock')) {
            return is_object($product);
        }

        return (bool) $product->is_in_stock();
    }

    /**
     * Whether the product is currently on sale.
     *
     * @param mixed $product Product object.
     */
    private static function is_on_sale(mixed $product): bool
    {
        if (!is_object($product) || !method_exists($product, 'is_on_sale')) {
            return false;
        }

        return (bool) $product->is_on_sale();
    }

    /**
     * Raw product price (`get_price()`), 0.0 when unavailable.
     *
     * @param mixed $product Product object.
     */
    private static function product_price(mixed $product): float
    {
        if (!is_object($product) || !method_exists($product, 'get_price')) {
            return 0.0;
        }

        $price = $product->get_price();

        return is_numeric($price) ? (float) $price : 0.0;
    }

    /**
     * Effective display price (`wc_get_price_to_display()`), falling back to `get_price()`.
     *
     * @param mixed $product Product object.
     */
    private static function display_price(mixed $product): float
    {
        if (!is_object($product)) {
            return 0.0;
        }

        if (function_exists('wc_get_price_to_display')) {
            $price = wc_get_price_to_display($product);
            if (is_numeric($price)) {
                return (float) $price;
            }
        }

        return self::product_price($product);
    }

    /**
     * Total sales count used by the popularity ranking.
     *
     * @param mixed $product Product object.
     */
    private static function total_sales(mixed $product): int
    {
        if (!is_object($product) || !method_exists($product, 'get_total_sales')) {
            return 0;
        }

        return max(0, (int) $product->get_total_sales());
    }

    /**
     * Creation timestamp used by the newest ranking (0 when unknown).
     *
     * @param mixed $product Product object.
     */
    private static function date_created(mixed $product): int
    {
        if (!is_object($product) || !method_exists($product, 'get_date_created')) {
            return 0;
        }

        $date = $product->get_date_created();
        if (!is_object($date) || !method_exists($date, 'getTimestamp')) {
            return 0;
        }

        return (int) $date->getTimestamp();
    }

    /**
     * Menu order used by the menu_order ranking.
     *
     * @param mixed $product Product object.
     */
    private static function menu_order(mixed $product): int
    {
        if (!is_object($product) || !method_exists($product, 'get_menu_order')) {
            return 0;
        }

        return (int) $product->get_menu_order();
    }

    /**
     * Clamp a discount value to the range of its type.
     *
     * @param float  $value Raw value.
     * @param string $type  `percent` or `fixed`.
     */
    private static function clamp_discount(float $value, string $type): float
    {
        if ('fixed' === $type) {
            return round(min(1000000.0, max(0.0, $value)), 2);
        }

        return round(min(90.0, max(0.01, $value)), 2);
    }

    /**
     * Drop null/false-only placeholder values so they cannot override stored ones.
     *
     * @param array<string,mixed> $values Raw values.
     * @return array<string,mixed>
     */
    private static function without_nulls(array $values): array
    {
        return array_filter($values, static fn (mixed $value): bool => null !== $value);
    }

    /**
     * Normalize a boolean-ish form value.
     *
     * @param mixed $value Raw value.
     */
    private static function to_bool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return 0 !== (int) $value;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), array('1', 'true', 'yes', 'on'), true);
        }

        return false;
    }

    /**
     * Numeric float with a fallback.
     *
     * @param mixed $value    Raw value.
     * @param float $fallback Value used when the input is not numeric.
     */
    private static function to_float(mixed $value, float $fallback): float
    {
        return is_numeric($value) ? (float) $value : $fallback;
    }

    /**
     * Positive integer from any scalar (0 for empty, negative, boolean or non-numeric input).
     *
     * @param mixed $value Raw value.
     */
    private static function to_absint(mixed $value): int
    {
        if (null === $value || is_bool($value) || '' === $value || !is_numeric($value)) {
            return 0;
        }

        return function_exists('absint') ? absint($value) : abs((int) $value);
    }

    /**
     * Integer clamped into a range.
     *
     * @param mixed $value    Raw value.
     * @param int   $min      Lower bound.
     * @param int   $max      Upper bound.
     * @param int   $fallback Value used when the input is not numeric.
     */
    private static function int_range(mixed $value, int $min, int $max, int $fallback): int
    {
        if (null === $value || is_bool($value) || !is_numeric($value)) {
            return $fallback;
        }

        return max($min, min($max, (int) round((float) $value)));
    }

    /**
     * Deduplicated list of positive ids from an array or a comma/space separated string.
     *
     * @param mixed $value Raw value.
     * @return int[]
     */
    private static function id_list(mixed $value): array
    {
        if (is_string($value)) {
            $parts = preg_split('/[^0-9]+/', $value);
            $value = is_array($parts) ? $parts : array();
        }

        if (!is_array($value)) {
            return array();
        }

        $ids = array();
        foreach ($value as $item) {
            $id = self::to_absint($item);
            if ($id > 0 && !in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * Pick a value from an allow-list, falling back for anything unknown.
     *
     * @param mixed    $value    Raw value.
     * @param string[] $allowed  Allowed values.
     * @param string   $fallback Value used when the input is not allowed.
     */
    private static function enum(mixed $value, array $allowed, string $fallback): string
    {
        $candidate = is_string($value) ? strtolower(trim($value)) : '';

        return in_array($candidate, $allowed, true) ? $candidate : $fallback;
    }

    /**
     * Single-line notice text capped at NOTE_MAX_LENGTH, falling back to the default.
     *
     * @param mixed  $value   Raw value.
     * @param string $default Default text (already translated).
     */
    private static function notice_text(mixed $value, string $default): string
    {
        if (!is_string($value)) {
            return $default;
        }

        $clean = function_exists('sanitize_text_field')
            ? (string) sanitize_text_field($value)
            : trim((string) preg_replace('/\s+/', ' ', strip_tags($value)));
        $clean = trim($clean);

        if ('' === $clean) {
            return $default;
        }

        $clean = function_exists('mb_substr')
            ? (string) mb_substr($clean, 0, self::NOTE_MAX_LENGTH)
            : substr($clean, 0, self::NOTE_MAX_LENGTH);

        return '' === $clean ? $default : $clean;
    }
}
