<?php
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
function sanitize_text_field(string $value): string { return trim(strip_tags($value)); }
function sanitize_key(string $value): string { return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', $value)); }
function wc_get_price_to_display(object $product, array $args): float { return (float) $args['price'] * (float) ($GLOBALS['tax_multiplier'] ?? 1); }
function wc_get_price_decimals(): int { return 2; }
function taxonomy_exists(string $taxonomy): bool { return true; }
function get_term(int $id, string $taxonomy): object|false { return $GLOBALS['catalog_terms'][$taxonomy . ':' . $id] ?? false; }
function get_term_by(string $field, string $value, string $taxonomy): object|false { return $GLOBALS['catalog_term_slugs'][$taxonomy . ':' . $value] ?? false; }
function get_woocommerce_currency(): string { return 'RON'; }
function _prime_post_caches(array $ids, bool $update_term_cache = true, bool $update_meta_cache = true): void
{
    $GLOBALS['catalog_primed'][] = array($ids, $update_term_cache, $update_meta_cache);
}
function wp_get_attachment_image_url(int $id, string $size = 'full'): string
{
    $GLOBALS['catalog_image_log'][] = array($id, count($GLOBALS['catalog_primed']));
    return 'https://shop.example/uploads/' . $id . '.jpg';
}
function add_filter(string $hook, callable $callback, int $priority = 10, int $args = 1): bool { $GLOBALS['catalog_filters'][$hook] = $callback; $GLOBALS['catalog_filter_registrations'][$hook] = ($GLOBALS['catalog_filter_registrations'][$hook] ?? 0) + 1; return true; }
function remove_filter(string $hook, callable $callback, int $priority = 10): bool { unset($GLOBALS['catalog_filters'][$hook]); return true; }
$GLOBALS['catalog_primed'] = array();
$GLOBALS['catalog_image_log'] = array();
$GLOBALS['catalog_filters'] = array();
$GLOBALS['catalog_filter_registrations'] = array();
$GLOBALS['catalog_last_query_var_cleared'] = null;
$GLOBALS['catalog_sql'] = array();
$GLOBALS['catalog_keyset_ids'] = null;
$GLOBALS['wpdb'] = new class {
    public string $posts = 'wp_posts';
    public function prepare(string $query, int $value): string { return str_replace('%d', (string) $value, $query); }
};
function wc_get_product(int $id): mixed
{
    ++$GLOBALS['catalog_parent_calls'];
    return $GLOBALS['catalog_parents'][$id] ?? null;
}
final class ADC_Settings
{
    public static function get(string $group, string $key, mixed $default = null): mixed
    {
        return 'events' === $group && 'item_id_source' === $key ? 'sku' : $default;
    }
}
class CatalogTestProduct
{
    public static int $price_calls = 0;
    public static bool $on_sale = false;
    public function get_id(): int { return 43; }
    public function get_parent_id(): int { return 0; }
    public function get_category_ids(): array { return array(8, 9); }
    public function get_status(): string { return 'publish'; }
    public function get_catalog_visibility(): string { return 'visible'; }
    public function is_type(mixed $type): bool { return false; }
    public function get_price(): string { return self::$on_sale ? '20.00' : '25.50'; }
    public function get_name(): string { return '<strong>Ceai & cafea</strong>'; }
    public function get_sku(): string { return str_repeat('SKU', 20); }
    public function get_meta(string $key, bool $single = true): string { return (string) ($GLOBALS['catalog_meta'][$key] ?? ''); }
    public function get_short_description(): string { return '<p>Ceai <em>natural</em> &amp; aromat</p>'; }
    public function get_description(): string { return 'Long description'; }
    public function get_permalink(): string { return 'https://shop.example/product/43'; }
    public function get_image_id(): int { return 0; }
    public function get_gallery_image_ids(): array { return array(); }
    public function get_regular_price(): string { return '25.50'; }
    public function get_sale_price(): string { return '20.00'; }
    public function is_on_sale(): bool { return self::$on_sale; }
    public function get_date_on_sale_from(): null { return null; }
    public function get_date_on_sale_to(): null { return null; }
    public function get_stock_status(): string { return 'instock'; }
    public function is_on_backorder(int $quantity = 1): bool { return false; }
    public function get_weight(): string { return '0.5'; }
    public function get_attributes(): array { return (array) ($GLOBALS['catalog_attributes'] ?? array()); }
    public function get_variation_attributes(): array { return (array) ($GLOBALS['catalog_variation_attributes'] ?? array()); }
}
final class CatalogVariationTestProduct extends CatalogTestProduct
{
    public function __construct(private int $product_id, private int $parent_id) {}
    public function get_id(): int { return $this->product_id; }
    public function get_parent_id(): int { return $this->parent_id; }
}
final class CatalogHiddenParentTestProduct extends CatalogTestProduct
{
    public function get_catalog_visibility(): string { return 'hidden'; }
}
final class CatalogVariableTestProduct extends CatalogTestProduct
{
    public function get_id(): int { return 90; }
    public function is_type(mixed $type): bool { return in_array('variable', (array) $type, true); }
    public function get_price(): string { return '10.00'; }
    public function get_sku(): string { return 'PARENT-SKU'; }
    public function get_children(): array { return array(901, 902, 903); }
    public function get_variation_price(string $which = 'min', bool $display = false): string { ++self::$price_calls; return $which === 'max' ? '40.00' : '10.00'; }
    public function get_variation_regular_price(string $which = 'min', bool $display = false): string { return $which === 'max' ? '40.00' : '15.00'; }
    public function get_variation_sale_price(string $which = 'min', bool $display = false): string { return $which === 'max' ? '' : '10.00'; }
    public function get_variation_attributes(): array { return array('pa_color' => array('rosu', 'albastru')); }
}
final class CatalogImageProduct extends CatalogTestProduct
{
    public function get_image_id(): int { return 70; }
    public function get_gallery_image_ids(): array { return array(71, 0, 70, 72); }
}
final class CatalogNumberedProduct extends CatalogTestProduct
{
    public function __construct(private int $product_id) {}
    public function get_id(): int { return $this->product_id; }
    public function get_sku(): string { return 'N-' . $this->product_id; }
}
final class CatalogStockVariation extends CatalogTestProduct
{
    public function __construct(private string $stock) {}
    public function get_stock_status(): string { return $this->stock; }
}
final class CatalogNoPriceVariableProduct extends CatalogTestProduct
{
    public function get_id(): int { return 91; }
    public function is_type(mixed $type): bool { return in_array('variable', (array) $type, true); }
    public function get_variation_price(string $which = 'min', bool $display = false): string { return ''; }
}
function get_ancestors(int $object_id, string $object_type, string $resource_type = ''): array
{
    $GLOBALS['catalog_ancestor_calls'][$object_id] = ($GLOBALS['catalog_ancestor_calls'][$object_id] ?? 0) + 1;
    return $GLOBALS['catalog_ancestors'][$object_id] ?? array();
}
$GLOBALS['catalog_ancestors'] = array();
$GLOBALS['catalog_ancestor_calls'] = array();
$GLOBALS['catalog_query'] = array();
$GLOBALS['catalog_calls'] = 0;
$GLOBALS['catalog_parent_calls'] = 0;
$GLOBALS['catalog_parents'] = array();
$GLOBALS['catalog_products'] = null;
$GLOBALS['catalog_meta'] = array();
$GLOBALS['catalog_attributes'] = array();
$GLOBALS['catalog_variation_attributes'] = array();
$GLOBALS['catalog_terms'] = array();
$GLOBALS['catalog_term_slugs'] = array();
$GLOBALS['tax_multiplier'] = 1.0;
function wc_get_products(array $query): object
{
    $GLOBALS['catalog_query'] = $query;
    ++$GLOBALS['catalog_calls'];
    if (is_array($GLOBALS['catalog_keyset_ids'])) {
        // Stand-in for WP_Query: apply posts_where and record the SQL it would run.
        $where = '1=1';
        if (isset($GLOBALS['catalog_filters']['posts_where'])) {
            $fake_query = new class($query) {
                public function __construct(private array $vars) {}
                public function get(string $key): mixed { return $this->vars[$key] ?? ''; }
                public function set(string $key, mixed $value): void { $this->vars[$key] = $value; }
            };
            $where = $GLOBALS['catalog_filters']['posts_where']($where, $fake_query);
            $GLOBALS['catalog_last_query_var_cleared'] = empty($fake_query->get('adc_feed_after_id'));
        }
        $offset = (int) ($query['offset'] ?? 0);
        $GLOBALS['catalog_sql'][] = "SELECT ID FROM wp_posts WHERE $where ORDER BY wp_posts.ID ASC LIMIT $offset, {$query['limit']}";
        $after = preg_match('/wp_posts\.ID > (\d+)/', $where, $match) ? (int) $match[1] : 0;
        $remaining = array_values(array_filter($GLOBALS['catalog_keyset_ids'], static fn(int $id): bool => $id > $after));
        $page = array_slice($remaining, $offset, (int) $query['limit']);
        return (object) array('products' => array_map(static fn(int $id): object => new CatalogNumberedProduct($id), $page), 'total' => count($remaining));
    }
    $products = is_array($GLOBALS['catalog_products']) ? $GLOBALS['catalog_products'] : array(new CatalogTestProduct());
    return (object) array('products' => $products, 'total' => count($products));
}
require_once __DIR__ . '/../includes/feeds/class-adc-feed-catalog.php';
function catalog_check(bool $condition, string $message): void
{
    if (!$condition) { fwrite(STDERR, "FAIL: $message\n"); exit(1); }
}

$items = ADC_Feed_Catalog::items(array('scope' => 'filtered', 'categories' => array('tea'), 'in_stock_only' => true), 0, 100);
catalog_check(count($items) === 1, 'published eligible WooCommerce item is normalized');
catalog_check(strlen($items[0]['feed_item_id']) === 60 && strlen($items[0]['tracking_item_id']) === 60
    && $items[0]['sku_id'] === str_repeat('SKU', 20), 'raw feed ID, tracking ID, and channel-specific TikTok SKU ID are retained for channel validation');
catalog_check($items[0]['title'] === 'Ceai & cafea', 'product title is plain text');
catalog_check($items[0]['description'] === 'Ceai natural & aromat', 'short description is stripped of markup');
catalog_check($items[0]['price'] === 25.5 && $items[0]['currency'] === 'RON', 'price and store currency are normalized');
catalog_check($items[0]['availability'] === 'in_stock', 'WooCommerce stock state is mapped');
catalog_check($GLOBALS['catalog_query']['category'] === array('tea') && $GLOBALS['catalog_query']['stock_status'] === 'instock', 'wizard scope filters are passed to the WooCommerce CRUD query');
catalog_check(ADC_Feed_Catalog::last_examined() === 1 && !ADC_Feed_Catalog::has_more(), 'pagination metadata is retained for chunked generation');

CatalogTestProduct::$on_sale = false;
$GLOBALS['tax_multiplier'] = 1.2;
$regular = ADC_Feed_Catalog::items(array('scope' => 'all', 'categories' => array()), 0, 100)[0];
catalog_check($regular['sale_price'] === null && $regular['price'] === 30.6, 'inactive/scheduled sale is omitted and regular price uses display tax context');
CatalogTestProduct::$on_sale = true;
$active_sale = ADC_Feed_Catalog::items(array('scope' => 'all', 'categories' => array()), 0, 100)[0];
catalog_check($active_sale['price'] === 30.6 && $active_sale['sale_price'] === 24.0, 'active sale uses regular and sale prices in the same display/tax context');
$before_filtered_empty = $GLOBALS['catalog_calls'];
$empty_filtered = ADC_Feed_Catalog::items(array('scope' => 'filtered', 'categories' => array()), 0, 100);
catalog_check($empty_filtered === array() && $GLOBALS['catalog_calls'] === $before_filtered_empty, 'filtered scope without categories never queries all products');
$GLOBALS['catalog_meta'] = array();
$default_category = ADC_Feed_Catalog::items(array('scope' => 'all', 'default_category' => '2271'), 0, 100)[0];
catalog_check($default_category['google_product_category'] === '2271', 'default category is used without artificial product metadata');
$mapped_category = ADC_Feed_Catalog::items(array('scope' => 'all', 'category_map' => array('8' => '1234', '9' => '5678'), 'default_category' => '2271'), 0, 100)[0];
catalog_check($mapped_category['google_product_category'] === '1234', 'category map is used before default category in product term order');
$GLOBALS['catalog_meta'] = array('_adc_feed_google_product_category' => '9876');
$meta_category = ADC_Feed_Catalog::items(array('scope' => 'all', 'category_map' => array('8' => '1234'), 'default_category' => '2271'), 0, 100)[0];
catalog_check($meta_category['google_product_category'] === '9876', 'product metadata category takes precedence over configured mappings');
$parent = new CatalogTestProduct();
$GLOBALS['catalog_parents'][70] = $parent;
$GLOBALS['catalog_parent_calls'] = 0;
ADC_Feed_Catalog::reset_parent_cache();
$GLOBALS['catalog_products'] = array(new CatalogVariationTestProduct(71, 70));
$first_variation = ADC_Feed_Catalog::items(array('scope' => 'all'), 0, 100);
$GLOBALS['catalog_products'] = array(new CatalogVariationTestProduct(72, 70));
$second_variation = ADC_Feed_Catalog::items(array('scope' => 'all'), 1, 100);
catalog_check(count($first_variation) === 1 && count($second_variation) === 1 && $GLOBALS['catalog_parent_calls'] === 1,
    'variation parent is fetched once across catalog pages within a generation run');
$GLOBALS['catalog_products'] = array(new CatalogVariationTestProduct(73, 70));
ADC_Feed_Catalog::reset_parent_cache();
$GLOBALS['catalog_parents'][70] = new CatalogHiddenParentTestProduct();
$GLOBALS['catalog_parent_calls'] = 0;
$hidden_parent_items = ADC_Feed_Catalog::items(array('scope' => 'all'), 0, 100);
catalog_check($hidden_parent_items === array() && $GLOBALS['catalog_parent_calls'] === 1,
    'memoized hidden parent still excludes its variations');
$GLOBALS['catalog_parents'] = array();
$GLOBALS['catalog_parent_calls'] = 0;
ADC_Feed_Catalog::reset_parent_cache();
$GLOBALS['catalog_meta'] = array(
    '_adc_feed_certification_required' => 'yes',
    '_adc_feed_unit_pricing_required' => 'yes',
);
$conditional = ADC_Feed_Catalog::items(array('scope' => 'all', 'categories' => array()), 0, 100)[0];
require_once __DIR__ . '/../includes/feeds/class-adc-feed-profile-google.php';
$conditional_warnings = ADC_Feed_Profile_Google::diagnostics($conditional);
catalog_check(in_array('certification_required_but_missing', $conditional_warnings, true)
    && in_array('unit_pricing_required_but_missing', $conditional_warnings, true), 'conditional EU product requirements produce diagnostics without making unrelated items invalid');
$GLOBALS['catalog_terms']['pa_color:41'] = (object) array('name' => 'Verde');
$GLOBALS['catalog_term_slugs']['pa_color:albastru'] = (object) array('name' => 'Albastru');
$GLOBALS['catalog_attributes'] = array('pa_color' => new class {
    public function get_name(): string { return 'pa_color'; }
    public function get_options(): array { return array(41); }
});
$GLOBALS['catalog_variation_attributes'] = array('attribute_pa_color' => 'albastru');
$term_attributes = ADC_Feed_Catalog::items(array('scope' => 'all'), 0, 100)[0]['attributes'];
catalog_check($term_attributes['pa_color'] === 'Albastru', 'taxonomy attribute slugs resolve to term names rather than exposing term IDs or slugs');
$GLOBALS['catalog_attributes'] = array();
$GLOBALS['catalog_variation_attributes'] = array();
$GLOBALS['catalog_meta'] = array(
    '_adc_feed_certification_required' => 'yes',
    '_adc_feed_eprel_code' => 'EC:EPREL:123456',
    '_adc_feed_unit_measure' => '500 ml',
    '_adc_feed_unit_base_measure' => '1 l',
    '_adc_feed_unit_pricing_required' => 'yes',
);
$european = ADC_Feed_Catalog::items(array('scope' => 'all', 'categories' => array()), 0, 100)[0];
$mapped_european = ADC_Feed_Profile_Google::map_item($european);
catalog_check(($mapped_european['certification']['certification_authority'] ?? '') === 'EC'
    && ($mapped_european['certification']['certification_name'] ?? '') === 'EPREL'
    && ($mapped_european['certification']['certification_code'] ?? '') === 'EC:EPREL:123456'
    && ($mapped_european['unit_pricing_measure'] ?? '') === '500 ml'
    && ($mapped_european['unit_pricing_base_measure'] ?? '') === '1 l'
    && ADC_Feed_Profile_Google::diagnostics($european) === array(), 'EPREL and unit-price meta map to Google fields only for products carrying those values');

// C3b: inherited category mapping. The test product sits in terms 8 and 9.
function catalog_category_for(array $map, array $config = array()): string
{
    $GLOBALS['catalog_products'] = null;
    $GLOBALS['catalog_meta'] = array();
    ADC_Feed_Catalog::reset_parent_cache();
    return ADC_Feed_Catalog::items(array('scope' => 'all', 'category_map' => $map) + $config, 0, 100)[0]['google_product_category'];
}
$GLOBALS['catalog_ancestors'] = array(8 => array(5), 9 => array());
catalog_check(catalog_category_for(array('5' => '1111')) === '1111',
    'unmapped child inherits the ID of its mapped parent');
catalog_check(catalog_category_for(array('8' => '2222', '5' => '1111')) === '2222',
    'own mapping of the category takes precedence over the mapped parent');
$GLOBALS['catalog_ancestors'] = array(8 => array(5, 4), 9 => array());
catalog_check(catalog_category_for(array('4' => '3333')) === '3333',
    'unmapped parent is skipped and the mapped grandparent is inherited');
catalog_check(catalog_category_for(array('4' => '3333', '5' => '1111')) === '1111',
    'the nearest mapped ancestor wins over a more distant one');
$GLOBALS['catalog_ancestors'] = array(8 => array(5), 9 => array());
catalog_check(catalog_category_for(array('77' => '4444'), array('default_category' => '2271')) === '2271',
    'with no own or inherited mapping the default category is used');
catalog_check(catalog_category_for(array(), array('default_category' => '2271')) === '2271',
    'an empty map falls back to the default category');
$GLOBALS['catalog_products'] = null;
$GLOBALS['catalog_meta'] = array('_adc_feed_google_product_category' => '9876');
ADC_Feed_Catalog::reset_parent_cache();
$meta_over_inherited = ADC_Feed_Catalog::items(array('scope' => 'all', 'category_map' => array('5' => '1111'), 'default_category' => '2271'), 0, 100)[0];
catalog_check($meta_over_inherited['google_product_category'] === '9876',
    'product metadata takes precedence over inherited mappings');
$GLOBALS['catalog_meta'] = array();
$GLOBALS['catalog_ancestors'] = array(8 => array(5), 9 => array(5));
$GLOBALS['catalog_ancestor_calls'] = array();
ADC_Feed_Catalog::reset_parent_cache();
// Map matches nothing, so both terms walk their ancestors on every page.
ADC_Feed_Catalog::items(array('scope' => 'all', 'category_map' => array('77' => '1111')), 0, 100);
ADC_Feed_Catalog::items(array('scope' => 'all', 'category_map' => array('77' => '1111')), 1, 100);
catalog_check(($GLOBALS['catalog_ancestor_calls'][8] ?? 0) === 1 && ($GLOBALS['catalog_ancestor_calls'][9] ?? 0) === 1,
    'ancestor lookup runs at most once per term within a generation run, across pages');
ADC_Feed_Catalog::reset_parent_cache();
ADC_Feed_Catalog::items(array('scope' => 'all', 'category_map' => array('77' => '1111')), 0, 100);
catalog_check(($GLOBALS['catalog_ancestor_calls'][8] ?? 0) === 2,
    'reset_parent_cache() starts a new run and clears the ancestor memo');


// --- variants = parent: one row per variable parent, priced from its variations -------------------
$GLOBALS['catalog_meta'] = array();
$GLOBALS['tax_multiplier'] = 1.0;
$GLOBALS['catalog_parents'] = array(901 => new CatalogStockVariation('outofstock'), 902 => new CatalogStockVariation('onbackorder'), 903 => new CatalogStockVariation('outofstock'));
$GLOBALS['catalog_products'] = array(new CatalogVariableTestProduct());
ADC_Feed_Catalog::reset_parent_cache();
$all_mode = ADC_Feed_Catalog::items(array('scope' => 'all'), 0, 100);
catalog_check($all_mode === array(), 'variable parent stays ineligible with variants=all');
catalog_check($GLOBALS['catalog_query']['type'] === array('simple', 'variation', 'external'), 'variants=all queries variations, never variable parents');
$min_rows = ADC_Feed_Catalog::items(array('scope' => 'all', 'variants' => 'parent', 'parent_price' => 'min'), 0, 100);
catalog_check($GLOBALS['catalog_query']['type'] === array('simple', 'variable', 'external'), 'variants=parent queries variable parents and excludes variations');
catalog_check(count($min_rows) === 1 && $min_rows[0]['product_id'] === 90 && $min_rows[0]['item_group_id'] === '', 'variable parent becomes a single row with an empty item_group_id');
catalog_check($min_rows[0]['sku_id'] === 'PARENT-SKU' && $min_rows[0]['attributes'] === array(), 'parent row keeps the parent SKU and invents no variation attributes');
catalog_check($min_rows[0]['price'] === 15.0 && $min_rows[0]['sale_price'] === 10.0, 'parent_price=min uses the minimum variation regular/sale prices from one source');
catalog_check($min_rows[0]['availability'] === 'backorder', 'parent availability falls back to backorder when no variation is in stock');
$max_rows = ADC_Feed_Catalog::items(array('scope' => 'all', 'variants' => 'parent', 'parent_price' => 'max'), 0, 100);
catalog_check($max_rows[0]['price'] === 40.0 && $max_rows[0]['sale_price'] === null, 'parent_price=max uses the maximum variation price without a sale');
$GLOBALS['catalog_parents'][902] = new CatalogStockVariation('instock');
ADC_Feed_Catalog::reset_parent_cache();
catalog_check(ADC_Feed_Catalog::items(array('scope' => 'all', 'variants' => 'parent'), 0, 100)[0]['availability'] === 'in_stock', 'one in-stock variation makes the parent in stock');
$GLOBALS['catalog_parents'] = array(901 => new CatalogStockVariation('outofstock'), 902 => new CatalogStockVariation('outofstock'), 903 => new CatalogStockVariation('outofstock'));
ADC_Feed_Catalog::reset_parent_cache();
catalog_check(ADC_Feed_Catalog::items(array('scope' => 'all', 'variants' => 'parent'), 0, 100)[0]['availability'] === 'out_of_stock', 'all variations out of stock makes the parent out of stock');
$GLOBALS['catalog_products'] = array(new CatalogNoPriceVariableProduct());
catalog_check(ADC_Feed_Catalog::items(array('scope' => 'all', 'variants' => 'parent'), 0, 100) === array(), 'variable parent without a variation price is ineligible');
$GLOBALS['catalog_products'] = null;
$GLOBALS['catalog_parents'] = array();


// --- count(): the progress-bar total uses the same query as items() --------------------------------
$GLOBALS['catalog_products'] = array(new CatalogTestProduct(), new CatalogTestProduct(), new CatalogTestProduct());
$examined_before = ADC_Feed_Catalog::last_examined();
$calls_before = $GLOBALS['catalog_calls'];
catalog_check(ADC_Feed_Catalog::count(array('scope' => 'all')) === 3, 'count() returns the WooCommerce total for the same query');
catalog_check($GLOBALS['catalog_calls'] === $calls_before + 1 && ADC_Feed_Catalog::last_examined() === $examined_before, 'count() issues one query and leaves items() pagination state alone');
catalog_check($GLOBALS['catalog_query']['limit'] === 1 && $GLOBALS['catalog_query']['paginate'] === true && $GLOBALS['catalog_query']['return'] === 'ids', 'count() reads one cheap paginated page of IDs');
ADC_Feed_Catalog::count(array('scope' => 'filtered', 'categories' => array('tea'), 'in_stock_only' => true, 'variants' => 'parent'));
catalog_check($GLOBALS['catalog_query']['category'] === array('tea') && $GLOBALS['catalog_query']['stock_status'] === 'instock'
    && $GLOBALS['catalog_query']['type'] === array('simple', 'variable', 'external'), 'count() applies scope, categories, stock and variants like items()');
$calls_before = $GLOBALS['catalog_calls'];
catalog_check(ADC_Feed_Catalog::count(array('scope' => 'filtered', 'categories' => array())) === 0 && $GLOBALS['catalog_calls'] === $calls_before, 'count() of a filtered feed without categories is 0 and never queries');
catalog_check(ADC_Feed_Catalog::count(array('scope' => 'smart', 'smart_product_ids' => array())) === 0 && $GLOBALS['catalog_calls'] === $calls_before, 'count() of an empty smart selection is 0 and never queries');
ADC_Feed_Catalog::count(array('scope' => 'smart', 'smart_product_ids' => array(5, '5', 0, 9)));
catalog_check($GLOBALS['catalog_query']['include'] === array(5, 9), 'count() of a smart selection counts the valid unique IDs');
$GLOBALS['catalog_products'] = null;

// --- parent availability stops at the first in-stock variation --------------------------------------
$GLOBALS['catalog_meta'] = array();
$GLOBALS['catalog_parents'] = array(901 => new CatalogStockVariation('outofstock'), 902 => new CatalogStockVariation('instock'), 903 => new CatalogStockVariation('outofstock'));
$GLOBALS['catalog_products'] = array(new CatalogVariableTestProduct());
ADC_Feed_Catalog::reset_parent_cache();
$GLOBALS['catalog_parent_calls'] = 0;
CatalogTestProduct::$price_calls = 0;
$short_circuit = ADC_Feed_Catalog::items(array('scope' => 'all', 'variants' => 'parent'), 0, 100);
catalog_check($short_circuit[0]['availability'] === 'in_stock' && $GLOBALS['catalog_parent_calls'] === 2,
    'variations are loaded once each, only up to the first in-stock one');
// eligible() and normalize() both need the parent prices.
catalog_check(CatalogTestProduct::$price_calls === 1, 'parent prices are read once per product per page');
ADC_Feed_Catalog::items(array('scope' => 'all', 'variants' => 'parent'), 0, 100);
catalog_check(CatalogTestProduct::$price_calls === 2, 'a new page reads parent prices again');
$GLOBALS['catalog_parents'] = array();

// --- attachment caches are primed once, before the URL lookups ---------------------------------------
$GLOBALS['catalog_products'] = array(new CatalogImageProduct());
$GLOBALS['catalog_primed'] = array();
$GLOBALS['catalog_image_log'] = array();
$with_images = ADC_Feed_Catalog::items(array('scope' => 'all'), 0, 100)[0];
catalog_check($GLOBALS['catalog_primed'] === array(array(array(70, 71, 72), false, true)), 'unique non-zero attachment IDs are primed in one call, with their meta');
catalog_check($GLOBALS['catalog_image_log'] === array(array(70, 1), array(71, 1), array(72, 1)), 'URL lookups follow the priming and never ask for ID 0');
catalog_check($with_images['image_link'] === 'https://shop.example/uploads/70.jpg' && count($with_images['additional_image_links']) === 2, 'image fields are unchanged');

// --- keyset pagination: 5 products, pages of 2 -------------------------------------------------------
$GLOBALS['catalog_products'] = null;
$GLOBALS['catalog_keyset_ids'] = array(3, 4, 8, 15, 16);
ADC_Feed_Catalog::boot();
ADC_Feed_Catalog::boot();
ADC_Feed_Catalog::reset_parent_cache();
$seen = array();
$more = array();
$after_id = 0;
do {
    foreach (ADC_Feed_Catalog::items(array('scope' => 'all'), 0, 2, $after_id) as $item) {
        $seen[] = $item['product_id'];
    }
    $after_id = ADC_Feed_Catalog::last_id();
    $more[] = ADC_Feed_Catalog::has_more();
} while (ADC_Feed_Catalog::has_more() && count($more) < 10);
catalog_check($seen === array(3, 4, 8, 15, 16) && $more === array(true, true, false), 'keyset pages cover every product once, in ID order');
catalog_check($GLOBALS['catalog_sql'] === array(
    'SELECT ID FROM wp_posts WHERE 1=1 ORDER BY wp_posts.ID ASC LIMIT 0, 2',
    'SELECT ID FROM wp_posts WHERE 1=1 AND wp_posts.ID > 4 ORDER BY wp_posts.ID ASC LIMIT 0, 2',
    'SELECT ID FROM wp_posts WHERE 1=1 AND wp_posts.ID > 15 ORDER BY wp_posts.ID ASC LIMIT 0, 2',
), 'later pages filter by ID instead of using an offset');
catalog_check(!array_key_exists('offset', $GLOBALS['catalog_query']) && ($GLOBALS['catalog_filter_registrations']['posts_where'] ?? 0) === 1 && isset($GLOBALS['catalog_filters']['posts_where']), 'the cursor query carries no offset and the filter is registered once at boot');
catalog_check($GLOBALS['catalog_last_query_var_cleared'] === true, 'the keyset callback consumes the query var after use');
$GLOBALS['catalog_keyset_ids'] = null;

echo "feed-catalog-test: PASS\n";
