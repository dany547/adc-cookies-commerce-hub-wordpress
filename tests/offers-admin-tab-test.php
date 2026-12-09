<?php
/**
 * Offline tests for the Offers admin tab's rendering and partial-save behavior.
 *
 * Run: php tests/offers-admin-tab-test.php
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', '/fixture/');

function __(string $text, string $domain = ''): string { return $text; }
function _n(string $single, string $plural, int $number, string $domain = ''): string { return 1 === $number ? $single : $plural; }
function esc_html__(string $text, string $domain = ''): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_attr(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function checked(mixed $checked, mixed $current = true, bool $echo = true): string
{
    unset($echo);
    return $checked === $current ? 'checked="checked"' : '';
}
function selected(mixed $selected, mixed $current = true, bool $echo = true): string
{
    unset($echo);
    return $selected === $current ? 'selected="selected"' : '';
}
function esc_textarea(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function wp_kses_post(string $content): string { return $content; }
function number_format_i18n(float $number, int $decimals = 0): string { return number_format($number, $decimals); }
function esc_attr__(string $text, string $domain = ''): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function sanitize_key(string $key): string
{
    return strtolower((string) preg_replace('/[^a-z0-9_\-]/i', '', $key));
}
function wp_unslash(mixed $value): mixed
{
    return is_string($value) ? stripslashes($value) : $value;
}
function admin_url(string $path = ''): string
{
    return 'https://example.test/wp-admin/' . ltrim($path, '/');
}

/** @param array<string,string> $args */
function add_query_arg(array $args, string $url): string
{
    $separator = str_contains($url, '?') ? '&' : '?';
    return $url . $separator . http_build_query($args);
}
function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }
function absint(mixed $value): int { return abs((int) $value); }
function wp_timezone(): DateTimeZone { return new DateTimeZone('Europe/Bucharest'); }
function wp_date(string $format, ?int $timestamp = null, ?DateTimeZone $timezone = null): string
{
    return (new DateTimeImmutable('@' . ($timestamp ?? time())))->setTimezone($timezone ?? wp_timezone())->format($format);
}
function get_option(string $name, mixed $default = false): mixed
{
    return 'date_format' === $name ? 'd.m.Y' : $default;
}
function get_posts(array $args = array()): array
{
    unset($args);
    return $GLOBALS['adc_bundle_products'];
}
function get_the_title(int $post_id): string { return 'Produs ' . $post_id; }
function update_post_meta(int $post_id, string $key, mixed $value): bool
{
    $GLOBALS['adc_post_meta'][$post_id][$key] = $value;
    return true;
}
function delete_post_meta(int $post_id, string $key): bool
{
    unset($GLOBALS['adc_post_meta'][$post_id][$key]);
    $GLOBALS['adc_meta_deletions'][] = $post_id . ':' . $key;
    return true;
}
function wp_get_attachment_image(int $attachment_id, string $size = 'thumbnail', bool $icon = false, array $attr = array()): string
{
    unset($size, $icon, $attr);
    return $attachment_id > 0 ? '<img src="/uploads/image-' . $attachment_id . '.jpg" alt="" />' : '';
}

interface ADC_Admin_Tab_Interface
{
    public function slug(): string;
    public function label(): string;
    public function group(): string;
    public function order(): int;
    public function render(): void;
    public function save(array $post): array;
}

final class ADC_Admin_Shell
{
    public const PAGE_SLUG = 'adc-marketing';
}

final class ADC_Admin_UI
{
    /**
     * Minimal stand-in for the shared switch: keeps the real field name/id and
     * the data attribute the quick-toggle script looks for.
     *
     * @param array<string,string|bool> $attrs Extra attributes.
     */
    public static function switch_control(string $id, string $name, string $label, bool $on, array $attrs = array()): string
    {
        $attribute_html = '';
        foreach ($attrs as $attr_name => $value) {
            if (true === $value) {
                $attribute_html .= ' ' . $attr_name;
                continue;
            }
            if (false === $value || null === $value) {
                continue;
            }
            $attribute_html .= ' ' . $attr_name . '="' . esc_attr((string) $value) . '"';
        }

        return '<label class="adc-switch-wrap"><input type="checkbox" role="switch" class="adc-switch" id="' . esc_attr($id)
            . '" name="' . esc_attr($name) . '" value="1" ' . ($on ? 'checked="checked"' : '') . $attribute_html
            . ' /><span>' . esc_html($label) . '</span></label>';
    }

    public static function state(string $label, string $tone = 'off'): string
    {
        $class = 'adc-state';
        if (in_array($tone, array('on', 'warning', 'error'), true)) {
            $class .= ' adc-state--' . $tone;
        }

        return '<span class="' . esc_attr($class) . '">' . esc_html($label) . '</span>';
    }
}

final class ADC_Offers_Module
{
    public const QUANTITY_GROUP = 'offers_quantity';
    public const MASS_GROUP = 'offers_mass';

    /** @return string[] */
    public static function banner_slots(): array
    {
        return array('header', 'homepage', 'sidebar', 'footer');
    }

    /** @return string[] */
    public static function utm_keys(): array
    {
        return array('utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id');
    }

    public static function campaign_status(array $settings): bool|string
    {
        unset($settings);
        return $GLOBALS['adc_campaign_status'];
    }
}

final class ADC_Offers_Promotions
{
    /** @return array<string,int> */
    public static function click_counts(): array
    {
        return $GLOBALS['adc_click_counts'];
    }
}

final class ADC_Offers_Bundles
{
    public const GROUP = 'offers_bundles';
    public const META_KEY = '_adc_bundles';
    public const MAX_RULES = 3;

    /** @var array<string,mixed> */
    public static array $settings = array(
        'enabled' => true,
        'discount_type' => 'fixed',
        'discount_value' => 12.5,
        'placement' => 'after_summary',
        'max_qty' => 2,
        'show_secondary' => true,
        'show_savings' => false,
        'added_notice' => 'Pachet adăugat, reducere {discount}.',
        'cart_notice' => 'Pachet {main} + {extra}: {amount}.',
        'rules_source' => 'manual',
        'rules_same_category' => false,
        'rules_price_min_ratio' => 40,
        'rules_price_max_ratio' => 160,
        'rules_exclude_sale' => true,
        'rules_orderby' => 'price_close',
        'rules_exclude_categories' => array(5, 6),
        'rules_exclude_tags' => array(),
        'rules_exclude_products' => array(),
        'rules_fallback' => 'related',
    );

    /** @var array<int,array<int,array<string,mixed>>> */
    public static array $rules = array(
        12 => array(
            array(
                'enabled' => true,
                'mode' => 'auto',
                'extra_id' => 0,
                'variation_id' => 0,
                'variation_pick' => 'expensive',
                'secondary' => true,
                'discount_type' => 'percent',
                'discount_value' => 7.5,
            ),
        ),
    );

    /** @return array<string,mixed> */
    public static function settings(): array
    {
        // Mirrors the real class: the stored group wins, the fixture provides defaults.
        return array_merge(self::$settings, ADC_Settings::all(self::GROUP));
    }

    /** @return array<int,array<string,mixed>> */
    public static function get_rules(int $main_id): array
    {
        return self::$rules[$main_id] ?? array();
    }

    /**
     * Minimal stand-in for the real sanitizer: keeps rows that carry an extra id.
     *
     * @param array<int,mixed> $rows
     * @return array<int,array<string,mixed>>
     */
    public static function sanitize_bundles(array $rows, int $main_id): array
    {
        unset($main_id);
        return array_values(array_filter(
            $rows,
            static fn (mixed $row): bool => is_array($row) && !empty($row['extra_id'])
        ));
    }
}

final class ADC_Settings
{
    /** @var array<string,array<string,mixed>> */
    public static array $values = array();
    /** @var array<string,array<string,mixed>> */
    public static array $updates = array();

    public static function all(string $group): array
    {
        return self::$values[$group] ?? array();
    }

    public static function update(string $group, array $input): array
    {
        self::$updates[$group] = $input;
        self::$values[$group] = array_merge(self::$values[$group] ?? array(), $input);
        return self::$values[$group];
    }
}

final class ADC_Admin_Help
{
    public static function section(string $title, string $intro, ?string $help_id = null, ?string $help_body = null): void
    {
        unset($help_id, $help_body);
        echo '<section><h2>' . esc_html($title) . '</h2><p>' . esc_html($intro) . '</p>';
    }

    public static function row(string $label, string $control, string $desc = '', ?string $for = null, ?string $help_id = null, ?string $help_body = null): void
    {
        unset($for, $help_id, $help_body);
        echo '<div class="row"><span>' . esc_html($label) . '</span>' . $control . '<p>' . esc_html($desc) . '</p></div>';
    }

    public static function advanced_start(string $summary = '', string $hint = '', bool $open = false): void
    {
        echo '<details class="adc-advanced"' . ($open ? ' open' : '') . '><summary>' . esc_html($summary) . ' ' . esc_html($hint) . '</summary><div class="adc-advanced__body">';
    }

    public static function advanced_end(): void
    {
        echo '</div></details>';
    }
}

require_once dirname(__DIR__) . '/includes/admin/interface-adc-admin-tab-subnav.php';
require dirname(__DIR__) . '/includes/admin/class-adc-admin-tab-offers.php';

$failed = 0;
function check(bool $ok, string $label): void
{
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
}

$GLOBALS['adc_campaign_status'] = false;
$GLOBALS['adc_click_counts'] = array('header' => 3, 'homepage' => 0, 'sidebar' => 12, 'footer' => 0);
$GLOBALS['adc_bundle_products'] = array(12);
$GLOBALS['adc_post_meta'] = array();
$GLOBALS['adc_meta_deletions'] = array();
ADC_Settings::$values = array(
    'offers_quantity' => array('enabled' => false, 'min_qty' => 2, 'discount_percent' => 10.0),
    'offers_mass' => array(
        'enabled' => false,
        'type' => 'percentage',
        'value' => 20.0,
        'start_date' => '',
        'end_date' => '',
        'display_mode' => 'prices',
        'show_savings_row' => true,
        'savings_label' => '</input><script>',
        'cart_notice_enabled' => true,
        'cart_notice_text' => 'Reducerea {discount} este activă în coș.',
        'product_notice_enabled' => true,
        'product_notice_text' => 'Reducerea {discount} se aplică automat.',
        'badge_image_id' => 21,
        'badge_image_width' => 120,
        'badge_position' => 'top-right',
        'badge_offset_x' => 6,
        'badge_offset_y' => 7,
        'banners' => array(
            'header' => array(
                'enabled' => true,
                'image_id' => 31,
                'link_url' => 'https://example.com/oferta',
                'alt' => 'Banner principal',
                'alignment' => 'right',
                'utm_source' => 'newsletter',
                'utm_medium' => 'email',
                'utm_campaign' => 'toamna',
                'utm_term' => 'termen',
                'utm_content' => 'cta',
                'utm_id' => 'camp-1',
            ),
            'homepage' => array('enabled' => false),
            'sidebar' => array(
                'enabled' => false,
                'alt' => '" onmouseover="alert(1)',
                'utm_source' => '" onfocus="alert(1)',
            ),
            'footer' => array('enabled' => false, 'alt' => 'Text alternativ existent'),
        ),
    ),
);

$tab = new ADC_Admin_Tab_Offers();
check('offers' === $tab->slug(), 'tab slug is offers');
check('Oferte' === $tab->label(), 'tab label is Romanian');
check('' === $tab->group(), 'tab uses a top-level navigation group');
check(!method_exists($tab, 'page_status') && !method_exists($tab, 'page_status_labels'), 'no H1 status badge: the sub-nav badges carry each offer state');

/** Render one offers view; null renders the default view. */
function render_offers_view(?string $view): string
{
    unset($_GET['view']);
    if (null !== $view) {
        $_GET['view'] = $view;
    }

    ob_start();
    (new ADC_Admin_Tab_Offers())->render();

    return (string) ob_get_clean();
}

/** Render the top offers navigation for one view; null requests the default view. */
function render_offers_subnav(?string $view): string
{
    unset($_GET['view']);
    if (null !== $view) {
        $_GET['view'] = $view;
    }

    ob_start();
    (new ADC_Admin_Tab_Offers())->render_subnav();

    return (string) ob_get_clean();
}

/** Markup of one navigation row, identified by its modifier class; '' when absent. */
function offers_nav(string $html, string $class): string
{
    return 1 === preg_match('~<nav class="adc-tabs adc-tabs--sub ' . preg_quote($class, '~') . '".*?</nav>~s', $html, $match) ? $match[0] : '';
}

/** @return string[] The `view=` slugs linked from one navigation row, in order. */
function offers_nav_views(string $nav): array
{
    preg_match_all('~view=([a-z]+)"~', $nav, $matches);
    return $matches[1];
}

/** The head switch: one per render, posting only the current offer's flag. */
function check_head_switch(string $html, string $group, string $context): void
{
    check(1 === substr_count($html, 'data-adc-offer-toggle="1"'), $context . ': exactly one engine switch is rendered');
    check(
        str_contains($html, '<div class="adc-offers-head__toggle"><input type="hidden" name="' . $group . '[enabled]" value="0" /><label class="adc-switch-wrap"><input type="checkbox" role="switch"'),
        $context . ': the switch sits in the offer header after its explicit off state'
    );
    check(str_contains($html, '<span>Activează oferta</span>') && !str_contains($html, 'Ofertă activă'), $context . ': the switch has a visible, state-neutral action label');
    foreach (array('offers_quantity', 'offers_mass', 'offers_bundles') as $other) {
        if ($other !== $group) {
            check(!str_contains($html, 'name="' . $other . '[enabled]"'), $context . ': does not post ' . $other . '[enabled]');
        }
    }
    check(1 === substr_count($html, 'name="_adc_view"'), $context . ': the view is posted exactly once');
}

// Default view: quantity and campaign are stored as off, so it shows the offer
// navigation and the quantity header, but no fields.
$default_html = render_offers_view(null);
$default_nav = render_offers_subnav(null);
check($tab instanceof ADC_Admin_Tab_Subnav_Interface, 'the tab provides its own sub-navigation');
check(str_starts_with($default_nav, '<nav class="adc-tabs adc-tabs--sub" aria-label="Secțiuni" data-adc-offers-nav><ul class="adc-tabs__list" role="list">') && str_ends_with($default_nav, '</ul></nav>'), 'offer navigation uses the shared sub-nav markup, with no wrapper');
check(3 === substr_count($default_nav, 'class="adc-tabs__link"'), 'the navigation holds exactly the three offers');
check(array('quantity', 'campaign', 'bundles') === offers_nav_views($default_nav), 'offer links go to quantity, campaign and bundles, in order');
check(3 === substr_count($default_nav, 'class="adc-state'), 'every offer link carries one state badge');
check(!str_contains($default_nav, '<input'), 'the navigation holds no form control');
check(str_contains($default_nav, 'view=quantity" aria-current="page"><span class="adc-offers-nav__label">Reduceri</span> <span class="adc-state">Oprită</span></a>'), 'quantity is current by default and its name includes the state');
check(str_contains($default_nav, '<span class="adc-offers-nav__label">Pachete</span> <span class="adc-state adc-state--on">Activă</span>'), 'enabled bundles are badged as active');
check(str_contains($default_html, 'name="_adc_view" value="quantity"'), 'default view posts its own view in the hidden field');
check(str_starts_with($default_html, '<input type="hidden" name="_adc_view"'), 'the view body starts with the hidden view field');
check_head_switch($default_html, 'offers_quantity', 'default view');

// Every leaf wraps its body once; the view field stays outside.
foreach (array('quantity', 'campaign', 'messages', 'banners', 'bundles') as $leaf) {
    $wrapped = render_offers_view($leaf);
    check(!str_contains($wrapped, 'data-adc-offers-nav') && !str_contains($wrapped, 'adc-offers-nav__label'), $leaf . ' render() emits no top navigation');
    check(1 === substr_count($wrapped, '<div class="adc-offers-view">'), $leaf . ' has one view wrapper');
    check(str_contains($wrapped, 'name="_adc_view" value="' . $leaf . '" /><div class="adc-offers-view"><div class="adc-offers-head">'), $leaf . ' wrapper starts right after the view field, with the offer header');
    check(str_ends_with($wrapped, '</div>') && !str_contains($wrapped, '<form'), $leaf . ' wrapper closes the output and adds no form');
}
check(0 === substr_count($default_html, 'checked="checked"'), 'the switch of a disabled engine is unchecked');
check('' === offers_nav($default_html, 'adc-offers-sections'), 'quantity has no section row');
check(!str_contains($default_html, 'offers_quantity[min_qty]'), 'disabled quantity engine renders no fields');
check(!str_contains($default_html, 'offers_quantity[discount_percent]'), 'disabled quantity engine renders no percentage field');
check(str_contains($default_html, 'Oferta este oprită. Activează comutatorul pentru a o configura.'), 'disabled engine explains how to enable it');
check(!str_contains($default_html, 'offers_bundles_rules[0][main_id]'), 'default view does not render the bundle table');
check(!str_contains($default_html, 'offers_bundles[placement]'), 'default view does not render the bundle settings');
check(!str_contains($default_html, 'offers_mass[banners][header][image_id]'), 'default view does not render the banner fields');
check(!str_contains($default_html, 'offers_mass[cart_notice_text]'), 'default view does not render the campaign copy fields');

// Every leaf of a disabled campaign keeps only the header and the note.
foreach (array('campaign', 'messages', 'banners') as $leaf) {
    $off_html = render_offers_view($leaf);
    $context = 'disabled campaign, ' . $leaf;
    check_head_switch($off_html, 'offers_mass', $context);
    check(str_contains($off_html, 'name="_adc_view" value="' . $leaf . '"'), $context . ': keeps its leaf view');
    check(str_contains($off_html, 'Campanie de discount'), $context . ': shows the offer heading');
    check(str_contains($off_html, 'Oferta este oprită. Activează comutatorul pentru a o configura.'), $context . ': explains how to enable it');
    check('' === offers_nav($off_html, 'adc-offers-sections'), $context . ': renders no section row');
    check(!str_contains($off_html, 'offers_mass[display_mode]') && !str_contains($off_html, 'offers_mass[cart_notice_text]') && !str_contains($off_html, 'offers_mass[banners]'), $context . ': renders no fields');
    check(!str_contains($off_html, 'adc-copy-btn') && !str_contains($off_html, 'adc-offers-campaign-status'), $context . ': renders no shortcode help or status line');

    // Saving such a leaf posts only the hidden zero.
    $stored_before = ADC_Settings::$values;
    ADC_Settings::$updates = array();
    $tab->save(array('_adc_view' => $leaf, 'offers_mass' => array('enabled' => '0')));
    check(array('offers_mass' => array('enabled' => false)) === ADC_Settings::$updates, $context . ': saving writes only the campaign flag');
    ADC_Settings::$values = $stored_before;
}

// The quick toggle posts only `enabled`; the group sanitizer keeps the rest.
$toggle_notices = $tab->save(array('offers_quantity' => array('enabled' => '1')));
check('success' === ($toggle_notices[0]['type'] ?? ''), 'quick toggle save returns a success notice');
check(true === ADC_Settings::$updates['offers_quantity']['enabled'], 'quick toggle saves the engine as enabled');
check(!array_key_exists('min_qty', ADC_Settings::$updates['offers_quantity']), 'quick toggle keeps the stored minimum quantity');
check(!array_key_exists('discount_percent', ADC_Settings::$updates['offers_quantity']), 'quick toggle keeps the stored percentage');

// From here on both engines are enabled so every field is in the DOM.
ADC_Settings::$values['offers_quantity']['enabled'] = true;
ADC_Settings::$values['offers_mass']['enabled'] = true;

$quantity_html = render_offers_view('quantity');
check(str_contains($quantity_html, 'offers_quantity[min_qty]'), 'enabled quantity engine renders the minimum quantity');
check(str_contains($quantity_html, 'offers_quantity[discount_percent]'), 'enabled quantity engine renders the percentage');
check(1 === substr_count($quantity_html, 'checked="checked"'), 'the header switch of an enabled engine is checked');
check_head_switch($quantity_html, 'offers_quantity', 'quantity view');
check(3 === substr_count($quantity_html, 'class="button adc-copy-btn"'), 'quantity view has three copy buttons');
check(str_contains($quantity_html, '<details class="adc-advanced"><summary>Shortcode-uri Afișează tabelul de reduceri în pagini</summary>'), 'quantity shortcode help is collapsed');
check(str_contains($quantity_html, '[discount_table]</code>'), 'current-product discount shortcode is documented');
check(str_contains($quantity_html, '[discount_table product_id=&quot;123&quot;]'), 'specific-product discount shortcode is documented');
check(str_contains($quantity_html, '[discount_table product_id=&quot;123&quot; qty=&quot;5&quot;]'), 'quantity-limited discount shortcode is documented');
check(str_contains($quantity_html, 'Atributul qty este opțional'), 'the qty attribute is explained');
check(!str_contains($quantity_html, 'data-adc-offers-media-select'), 'quantity view does not render the media picker');
check(str_ends_with($quantity_html, '</div></details></div>'), 'the view wrapper closes after the last block of an enabled view');

$campaign_html = render_offers_view('campaign');
check(str_contains($campaign_html, 'offers_mass[display_mode]'), 'mass display mode is rendered');
check(str_contains($campaign_html, 'offers_mass[show_savings_row]'), 'savings row toggle is rendered');
check(str_contains($campaign_html, 'offers_mass[savings_label]'), 'savings label is rendered');
check(str_contains($campaign_html, 'Introdu o valoare mai mare decât zero pentru a activa campania.'), 'campaign without a value explains what is missing');
check(str_contains($campaign_html, '&lt;/input&gt;&lt;script&gt;'), 'saved labels are escaped in attributes');
check(!str_contains($campaign_html, 'value="</input><script>"'), 'saved label cannot inject markup');
check(!str_contains($campaign_html, 'offers_mass[banners][header][image_id]'), 'campaign view does not render the banners');
check_head_switch($campaign_html, 'offers_mass', 'campaign view');
check(str_contains(render_offers_subnav('campaign'), 'view=campaign" aria-current="page"><span class="adc-offers-nav__label">Campanie</span>'), 'the campaign link is the current page on its own leaf');
$sections_nav = offers_nav($campaign_html, 'adc-offers-sections');
check(str_contains($sections_nav, 'aria-label="Secțiuni campanie"'), 'the section row is labelled');
check(array('campaign', 'messages', 'banners') === offers_nav_views($sections_nav), 'the section row links the three campaign leaves');
check(str_contains($sections_nav, 'view=campaign" aria-current="page">Reducere și perioadă</a>'), 'the first section is current');
check(1 === substr_count($sections_nav, 'aria-current'), 'only one section is current');
check(strpos($campaign_html, 'adc-offers-head') < strpos($campaign_html, 'adc-offers-campaign-status') && strpos($campaign_html, 'adc-offers-campaign-status') < strpos($campaign_html, 'adc-offers-sections'), 'order is header, status, section row');
check(str_contains($campaign_html, '>Reducere și perioadă</h3>'), 'campaign section has its heading');
check(!str_contains($campaign_html, 'adc-copy-btn'), 'the discount section has no shortcode help');

// Presentation settings: notices, badge image, banners, shortcode guide, click stats.
$messages_html = render_offers_view('messages');
/** Section assertions shared by the two child leaves of the campaign. */
function check_child_section(string $html, string $leaf, string $title): void
{
    check_head_switch($html, 'offers_mass', $leaf . ' view');
    check(str_contains(render_offers_subnav($leaf), 'view=campaign" aria-current="true"><span class="adc-offers-nav__label">Campanie</span>'), $leaf . ' view marks Campanie as the current parent');
    check(str_contains(offers_nav($html, 'adc-offers-sections'), 'view=' . $leaf . '" aria-current="page">' . $title . '</a>'), $leaf . ' view marks its section as the current page');
    check(str_contains($html, '>' . $title . '</h3>'), $leaf . ' view has its section heading');
    check(!str_contains($html, 'Deschide campania'), $leaf . ' view has no dependency link');
}

check_child_section($messages_html, 'messages', 'Mesaje și etichetă');
check(2 === substr_count($messages_html, 'class="button adc-copy-btn"'), 'messages view has two copy buttons');
check(str_contains($messages_html, '[adc_offers_notice type=&quot;product&quot;]') && str_contains($messages_html, '[adc_offers_notice type=&quot;cart&quot;]'), 'both notice shortcodes are documented');
check(str_contains($messages_html, 'offers_mass[cart_notice_enabled]'), 'cart notice toggle is rendered');
check(str_contains($messages_html, 'offers_mass[cart_notice_text]'), 'cart notice copy is rendered');
check(str_contains($messages_html, 'offers_mass[product_notice_enabled]'), 'product notice toggle is rendered');
check(str_contains($messages_html, 'offers_mass[product_notice_text]'), 'product notice copy is rendered');
check(str_contains($messages_html, 'Reducerea {discount} este activă în coș.'), 'saved cart notice text is shown');
check(str_contains($messages_html, 'offers_mass[badge_image_id]'), 'badge image hidden input is rendered');
check(str_contains($messages_html, 'value="21" data-adc-offers-media-input'), 'badge image id is preselected');
check(str_contains($messages_html, '/uploads/image-21.jpg'), 'badge attachment preview is rendered');
check(str_contains($messages_html, 'data-adc-offers-media-select'), 'media picker trigger is rendered');
check(str_contains($messages_html, 'data-adc-offers-media-status'), 'media picker live status is rendered');
check(str_contains($messages_html, 'offers_mass[badge_image_width]'), 'badge width is rendered');
check(str_contains($messages_html, 'offers_mass[badge_position]'), 'badge position is rendered');
check(str_contains($messages_html, 'offers_mass[badge_offset_x]'), 'badge horizontal offset is rendered');
check(str_contains($messages_html, 'offers_mass[badge_offset_y]'), 'badge vertical offset is rendered');
check(str_contains($messages_html, '<option value="top-right" selected="selected">'), 'saved badge position is selected');
check(!str_contains($messages_html, 'offers_mass[banners][header][image_id]'), 'messages view does not render the banners');

$banners_html = render_offers_view('banners');
check_child_section($banners_html, 'banners', 'Bannere');
check(4 === substr_count($banners_html, 'class="button adc-copy-btn"'), 'banners view has four copy buttons');
foreach (ADC_Offers_Module::banner_slots() as $slot) {
    check(str_contains($banners_html, '[adc_offers_banner slot=&quot;' . $slot . '&quot;]'), 'banner shortcode for ' . $slot . ' is documented');
}
check(str_contains($banners_html, 'Bannerele apar numai cu slotul activat'), 'banner rendering rules are documented');
check(strpos($banners_html, 'Clicuri pe bannere') < strpos($banners_html, '[adc_offers_banner'), 'click stats come before the shortcode help');
foreach (ADC_Offers_Module::banner_slots() as $slot) {
    foreach (array('enabled', 'image_id', 'link_url', 'alt', 'alignment') as $field) {
        check(
            str_contains($banners_html, 'offers_mass[banners][' . $slot . '][' . $field . ']'),
            'banner ' . $slot . ' renders the ' . $field . ' field'
        );
    }
    foreach (ADC_Offers_Module::utm_keys() as $utm) {
        check(
            str_contains($banners_html, 'offers_mass[banners][' . $slot . '][' . $utm . ']'),
            'banner ' . $slot . ' renders ' . $utm
        );
    }
}
check(str_contains($banners_html, 'value="newsletter"'), 'saved UTM source is shown');
check(str_contains($banners_html, '<option value="right" selected="selected">'), 'saved banner alignment is selected');
check(str_contains($banners_html, '&quot; onmouseover=&quot;alert(1)'), 'banner alt is escaped');
check(!str_contains($banners_html, 'value="" onmouseover="'), 'banner alt cannot break out of the attribute');
check(!str_contains($banners_html, 'value="" onfocus="'), 'banner UTM value cannot break out of the attribute');
check(str_contains($banners_html, 'Clicuri (aproximativ)'), 'click stats are labelled as approximate');
check(str_contains($banners_html, 'fără date personale'), 'click stats make no personal-data claim');
check(str_contains($banners_html, 'Antet (header)</th><td>3</td>'), 'header click total is rendered');
check(str_contains($banners_html, 'Bară laterală</th><td>12</td>'), 'sidebar click total is rendered');

$tools_html = render_offers_view('tools');
check(str_contains($tools_html, 'name="_adc_view" value="quantity"'), 'the removed tools view falls back to the quantity view');
check(str_contains($tools_html, 'offers_quantity[min_qty]'), 'the fallback renders the quantity fields');
check(!str_contains($tools_html, 'view=tools'), 'nothing links to a tools view');

// Product bundles: global settings, automatic rules and the three fixed rule rows.
$bundles_html = render_offers_view('bundles');
check(str_contains($bundles_html, 'name="_adc_view" value="bundles"'), 'bundles view posts its own view in the hidden field');
check(str_contains(render_offers_subnav('bundles'), 'view=bundles" aria-current="page"><span class="adc-offers-nav__label">Pachete</span>'), 'bundles view is marked current in the sub-navigation');
check_head_switch($bundles_html, 'offers_bundles', 'bundles view');
check('' === offers_nav($bundles_html, 'adc-offers-sections'), 'bundles has no section row');
check(2 === substr_count($bundles_html, 'class="button adc-copy-btn"'), 'bundles view has two copy buttons');
check(str_contains($bundles_html, '[adc_bundle]</code>'), 'bundle shortcode is documented');
check(str_contains($bundles_html, '[adc_bundle product_id=&quot;123&quot; bundle=&quot;1&quot;]'), 'second bundle shortcode is documented');
check(str_contains($bundles_html, 'name="offers_bundles[enabled]"'), 'bundle switch posts the enabled field');
check(str_contains($bundles_html, 'Pachete de produse'), 'bundle section is rendered');
check(str_contains($bundles_html, 'offers_bundles[placement]'), 'bundle placement is rendered');
check(str_contains($bundles_html, 'offers_bundles[rules_exclude_categories]'), 'bundle rule settings are rendered');
check(str_contains($bundles_html, 'Substituenți disponibili: {main}, {extra}, {discount}, {amount}.'), 'bundle notice placeholders are documented');
check(6 === substr_count($bundles_html, 'class="wc-product-search"'), 'three rule rows render six product search fields');
check(str_contains($bundles_html, 'offers_bundles_rules[0][main_id]'), 'first rule row renders a main product field');
check(str_contains($bundles_html, '<option value="12" selected="selected">Produs 12</option>'), 'stored rule selects its main product');
check(str_contains($bundles_html, 'offers_bundles_rules[1][main_id]'), 'empty slots are still rendered');
check(str_contains($bundles_html, 'value="5, 6"'), 'excluded category ids are shown as a list');
check(str_contains($bundles_html, 'name="offers_bundles_rules[0][original_main_id]" value="12"'), 'stored row remembers its original main product');
check(str_contains($bundles_html, '<option value="specific" '), 'specific variation pick is exposed in the admin');
check(str_contains($bundles_html, 'offers_bundles_rules[0][variation_id]'), 'rule row renders a variation id input');
check(str_contains($bundles_html, 'ID variantă doar pentru Specifică'), 'variation id hint is shown next to the picker');
check(1 === preg_match('~<div class="adc-table-wrap adc-offers-rules-wrap" role="region" tabindex="0" aria-label="Reguli de pachete de produse"><table class="widefat striped">.*?offers_bundles_rules\[2\]\[enabled\].*?</tbody></table></div>~s', $bundles_html), 'the rules table sits in a focusable horizontal scroll region');
check(!str_contains($bundles_html, 'offers_quantity[min_qty]'), 'bundles view does not render the quantity fields');
check(!str_contains($bundles_html, 'offers_mass[banners][header][image_id]'), 'bundles view does not render the banner fields');

// An unknown or missing view falls back to the default one.
$unknown_html = render_offers_view('does-not-exist');
check(str_contains($unknown_html, 'name="_adc_view" value="quantity"'), 'unknown view falls back to the quantity view');
check(str_contains(render_offers_subnav('does-not-exist'), 'view=quantity" aria-current="page"><span class="adc-offers-nav__label">Reduceri</span>'), 'fallback keeps the quantity link current');

// Bundles view with the engine off: header with its switch, no rule table.
ADC_Settings::$values['offers_bundles'] = array('enabled' => false);
$bundles_off_html = render_offers_view('bundles');
check(str_contains($bundles_off_html, 'Pachete de produse'), 'disabled bundles view keeps its heading');
check_head_switch($bundles_off_html, 'offers_bundles', 'disabled bundles view');
check(str_contains(render_offers_subnav('bundles'), '<span class="adc-offers-nav__label">Pachete</span> <span class="adc-state">Oprită</span>'), 'disabled bundles are badged as off');
check(!str_contains($bundles_off_html, 'adc-copy-btn'), 'disabled bundles view renders no shortcode help');
check(str_contains($bundles_off_html, 'Oferta este oprită. Activează comutatorul pentru a o configura.'), 'disabled bundles view explains how to enable it');
check(!str_contains($bundles_off_html, 'offers_bundles_rules[0][main_id]'), 'disabled bundles view renders no rule table');
check(!str_contains($bundles_off_html, 'offers_bundles[discount_type]'), 'disabled bundles view renders no bundle fields');
ADC_Settings::$values['offers_bundles'] = array();

// State matrix: badge on every view, status line on the campaign leaves.
$matrix = array(
    'running' => array(true, '<span class="adc-state adc-state--on">Activă</span>', 'Campanie activă.'),
    'incomplete' => array(false, '<span class="adc-state adc-state--warning">Incompletă</span>', 'Introdu o valoare mai mare decât zero pentru a activa campania.'),
    'scheduled' => array('scheduled', '<span class="adc-state">Programată</span>', 'Campanie programată: pornește la 01.12.2030.'),
    'expired' => array('expired', '<span class="adc-state adc-state--warning">Expirată</span>', 'Campania a expirat. Schimbă data de sfârșit sau oprește oferta.'),
    'invalid' => array('invalid', '<span class="adc-state adc-state--error">Invalidă</span>', 'Intervalul campaniei nu este valid: data de început este după data de sfârșit.'),
);
$stored_start = ADC_Settings::$values['offers_mass']['start_date'] ?? '';
ADC_Settings::$values['offers_mass']['start_date'] = '2030-12-01';
foreach ($matrix as $case => [$status, $badge, $line]) {
    $GLOBALS['adc_campaign_status'] = $status;
    $expected = '<span class="adc-offers-nav__label">Campanie</span> ' . $badge;
    check(str_contains(render_offers_subnav(null), $expected), $case . ' campaign badge is shown from another offer');
    $leaf_html = render_offers_view('campaign');
    check(str_contains($leaf_html, '<p class="description adc-offers-campaign-status" role="status">' . $line . '</p>'), $case . ' campaign status line');
    check(1 === substr_count($leaf_html, 'checked="checked" data-adc-offer-toggle="1"') && !str_contains($leaf_html, 'disabled'), $case . ' campaign switch stays on and usable');
}
ADC_Settings::$values['offers_mass']['start_date'] = '';
$GLOBALS['adc_campaign_status'] = 'scheduled';
check(str_contains(render_offers_view('campaign'), 'role="status">Campanie programată.</p>'), 'a scheduled campaign without a readable date keeps the short line');
ADC_Settings::$values['offers_mass']['start_date'] = $stored_start;

// The enabled flag is checked first: a disabled campaign is simply off.
ADC_Settings::$values['offers_mass']['enabled'] = false;
$GLOBALS['adc_campaign_status'] = 'expired';
check(str_contains(render_offers_subnav(null), '<span class="adc-offers-nav__label">Campanie</span> <span class="adc-state">Oprită</span>'), 'a disabled campaign is badged as off, whatever its dates');
ADC_Settings::$values['offers_mass']['enabled'] = true;
$GLOBALS['adc_campaign_status'] = false;

$notices = $tab->save(array(
    'offers_quantity' => array(
        'min_qty' => array('invalid'),
        'discount_percent' => '15.5',
    ),
    'offers_mass' => array(
        'enabled' => '1',
        'value' => array('invalid'),
        'start_date' => '2026-05-01',
    ),
));
check('success' === ($notices[0]['type'] ?? ''), 'valid settings groups return a success notice');
check(false === ADC_Settings::$updates['offers_quantity']['enabled'], 'unchecked quantity checkbox is saved as false');
check(!array_key_exists('min_qty', ADC_Settings::$updates['offers_quantity']), 'nested quantity input is ignored');
check('15.5' === ADC_Settings::$updates['offers_quantity']['discount_percent'], 'scalar quantity input is preserved for the group sanitizer');
check(true === ADC_Settings::$updates['offers_mass']['enabled'], 'checked campaign toggle is saved');
check(false === ADC_Settings::$updates['offers_mass']['show_savings_row'], 'unchecked savings checkbox is saved as false');
check(!array_key_exists('value', ADC_Settings::$updates['offers_mass']), 'nested mass input is ignored');
check('2026-05-01' === ADC_Settings::$updates['offers_mass']['start_date'], 'scalar campaign date is passed to the group sanitizer');

// Presentation settings are saved through the same group sanitizer.
$presentation_notices = $tab->save(array(
    'offers_mass' => array(
        'enabled' => '1',
        'cart_notice_enabled' => '1',
        'cart_notice_text' => 'Text coș',
        'badge_image_id' => '33',
        'banners' => array(
            'header' => array(
                'enabled' => '1',
                'image_id' => '31',
                'link_url' => 'https://example.com/link',
                'alt' => 'Alt banner',
                'alignment' => 'left',
                'utm_source' => 'src',
                'utm_medium' => 'med',
                'utm_campaign' => 'camp',
                'utm_term' => 'term',
                'utm_content' => 'cont',
                'utm_id' => 'id-1',
            ),
            'footer' => array(
                'image_id' => array('nested'),
                'utm_source' => array('nested'),
            ),
        ),
    ),
));
check('success' === ($presentation_notices[0]['type'] ?? ''), 'presentation settings save returns a success notice');
check('33' === ADC_Settings::$updates['offers_mass']['badge_image_id'], 'badge image id is passed to the group sanitizer');
check('Text coș' === ADC_Settings::$updates['offers_mass']['cart_notice_text'], 'cart notice text is passed to the group sanitizer');
check(false === ADC_Settings::$updates['offers_mass']['product_notice_enabled'], 'unchecked notice toggle is saved as false');

$banners = ADC_Settings::$updates['offers_mass']['banners'] ?? array();
check(array('header', 'homepage', 'sidebar', 'footer') === array_keys($banners), 'all four banner slots are submitted');
check(true === ($banners['header']['enabled'] ?? null), 'checked banner slot is saved as true');
check('31' === ($banners['header']['image_id'] ?? null), 'banner image id is passed to the group sanitizer');
check('id-1' === ($banners['header']['utm_id'] ?? null), 'all six UTM fields are passed to the group sanitizer');
check('left' === ($banners['header']['alignment'] ?? null), 'banner alignment is passed to the group sanitizer');
check(false === ($banners['footer']['enabled'] ?? null), 'banner slot without a checked toggle is saved as false');
check(!is_array($banners['footer']['image_id'] ?? null), 'nested banner image input is not passed through');
check(!is_array($banners['footer']['utm_source'] ?? null), 'nested UTM input is not passed through');
check('Text alternativ existent' === ($banners['footer']['alt'] ?? null), 'partial slot submission keeps the stored banner fields');

// A save that never submits the banners key must not clear the stored slots.
$tab->save(array('offers_mass' => array('enabled' => '1')));
check(!array_key_exists('banners', ADC_Settings::$updates['offers_mass']), 'missing banners key is left to the group sanitizer');

$empty_notices = $tab->save(array());
check('error' === ($empty_notices[0]['type'] ?? ''), 'empty form payload is rejected');

// Bundle settings and per-product rules share the same save path.
$bundle_notices = $tab->save(array(
    'offers_bundles' => array(
        'enabled' => '1',
        'discount_type' => 'percent',
        'discount_value' => '8',
        'max_qty' => '9',
        'rules_exclude_categories' => '5, 6 6',
        'rules_exclude_products' => array('nested'),
        'cart_notice' => 'Text coș pachet',
    ),
    'offers_bundles_rules' => array(
        array('main_id' => '12', 'extra_id' => '34', 'enabled' => '1'),
        array('main_id' => '', 'extra_id' => '40'),
        array('main_id' => '12', 'extra_id' => ''),
    ),
));
check('success' === ($bundle_notices[0]['type'] ?? ''), 'bundle save returns a success notice');
check(true === ADC_Settings::$updates['offers_bundles']['enabled'], 'bundle master switch is saved as a boolean');
check(false === ADC_Settings::$updates['offers_bundles']['show_savings'], 'unchecked bundle checkbox is saved as false');
check('9' === ADC_Settings::$updates['offers_bundles']['max_qty'], 'bundle numbers are passed to the group sanitizer');
check(array(5, 6) === ADC_Settings::$updates['offers_bundles']['rules_exclude_categories'], 'comma list is normalized to unique ids');
check(array() === ADC_Settings::$updates['offers_bundles']['rules_exclude_products'], 'nested id list is not passed through');
check(isset($GLOBALS['adc_post_meta'][12]['_adc_bundles']), 'rule rows are written to product meta');
check(1 === count($GLOBALS['adc_post_meta'][12]['_adc_bundles'] ?? array()), 'only sanitized rows are persisted');
check('warning' === ($bundle_notices[1]['type'] ?? ''), 'dropped rules are reported as a warning');
check(!isset($GLOBALS['adc_post_meta'][0]), 'rows without a main product are ignored');

// Deleting a rule: clearing the main product field removes the stored meta.
$GLOBALS['adc_meta_deletions'] = array();
$GLOBALS['adc_post_meta'] = array(
    21 => array('_adc_bundles' => array(array('extra_id' => 34))),
);
$tab->save(array('offers_bundles_rules' => array(
    array('main_id' => '', 'extra_id' => '34', 'original_main_id' => '21'),
)));
check(!isset($GLOBALS['adc_post_meta'][21]['_adc_bundles']), 'cleared main product deletes its stored rule');
check(in_array('21:_adc_bundles', $GLOBALS['adc_meta_deletions'], true), 'clearing a main product targets its stored meta key');

// Moving a row to another main product deletes the old product's rule.
$GLOBALS['adc_meta_deletions'] = array();
$GLOBALS['adc_post_meta'] = array(
    21 => array('_adc_bundles' => array(array('extra_id' => 34))),
    22 => array('_adc_bundles' => array(array('extra_id' => 40))),
);
$tab->save(array('offers_bundles_rules' => array(
    array('main_id' => '22', 'extra_id' => '34', 'original_main_id' => '21'),
)));
check(!isset($GLOBALS['adc_post_meta'][21]['_adc_bundles']), 'moved rule deletes the old product meta');
check(isset($GLOBALS['adc_post_meta'][22]['_adc_bundles']), 'moved rule is stored under the new product');

// The old product keeps its rule when another submitted row still uses it.
$GLOBALS['adc_meta_deletions'] = array();
$GLOBALS['adc_post_meta'] = array(
    21 => array('_adc_bundles' => array(array('extra_id' => 34))),
);
$tab->save(array('offers_bundles_rules' => array(
    array('main_id' => '22', 'extra_id' => '34', 'original_main_id' => '21'),
    array('main_id' => '21', 'extra_id' => '35', 'original_main_id' => '21'),
)));
$kept = $GLOBALS['adc_post_meta'][21]['_adc_bundles'] ?? array();
check(1 === count($kept) && '35' === (string) ($kept[0]['extra_id'] ?? ''), 'a product still used by another row keeps only the submitted rule');
check(!in_array('21:_adc_bundles', $GLOBALS['adc_meta_deletions'], true), 'a product still used by another row is not deleted');

// An empty row stays a no-op and deletes nothing.
$GLOBALS['adc_meta_deletions'] = array();
$GLOBALS['adc_post_meta'] = array(
    23 => array('_adc_bundles' => array(array('extra_id' => 34))),
);
$tab->save(array('offers_bundles_rules' => array(
    array('main_id' => '', 'extra_id' => '', 'original_main_id' => '0'),
)));
check(isset($GLOBALS['adc_post_meta'][23]['_adc_bundles']), 'an empty row leaves stored rules untouched');
check(array() === $GLOBALS['adc_meta_deletions'], 'an empty row is a no-op');

// A specific variation pick with its id survives the roundtrip unchanged.
$GLOBALS['adc_meta_deletions'] = array();
$GLOBALS['adc_post_meta'] = array();
$tab->save(array('offers_bundles_rules' => array(
    array(
        'main_id' => '12',
        'extra_id' => '34',
        'variation_pick' => 'specific',
        'variation_id' => '99',
        'original_main_id' => '0',
        'enabled' => '1',
    ),
)));
$specific = $GLOBALS['adc_post_meta'][12]['_adc_bundles'][0] ?? array();
check('specific' === ($specific['variation_pick'] ?? ''), 'specific variation pick reaches the sanitizer');
check('99' === (string) ($specific['variation_id'] ?? ''), 'variation id reaches the sanitizer');
check(!array_key_exists('original_main_id', $specific), 'the original main id is not persisted with the rule');

// A posted hidden zero turns an engine off without any of its other fields;
// save() keeps this guarantee even for a payload carrying all three flags.
ADC_Settings::$values['offers_quantity'] = array('enabled' => true, 'min_qty' => 4, 'discount_percent' => 15.0);
ADC_Settings::$values['offers_mass'] = array('enabled' => true, 'type' => 'percentage', 'value' => 20.0);
ADC_Settings::$values['offers_bundles'] = array('enabled' => true, 'placement' => 'after_summary');

$menu_off = $tab->save(array(
    '_adc_view' => 'messages',
    'offers_quantity' => array('enabled' => '0'),
    'offers_mass' => array('enabled' => '0'),
    'offers_bundles' => array('enabled' => '0'),
));
check('success' === ($menu_off[0]['type'] ?? ''), 'menu toggles save without any other engine field');
check(false === ADC_Settings::$updates['offers_quantity']['enabled'], 'menu toggle turns the quantity engine off');
check(false === ADC_Settings::$updates['offers_mass']['enabled'], 'menu toggle turns the campaign off');
check(false === ADC_Settings::$updates['offers_bundles']['enabled'], 'menu toggle turns the bundles off');
check(!array_key_exists('min_qty', ADC_Settings::$updates['offers_quantity']), 'menu toggle keeps the stored minimum quantity');
check(!array_key_exists('discount_percent', ADC_Settings::$updates['offers_quantity']), 'menu toggle keeps the stored quantity percentage');
check(!array_key_exists('value', ADC_Settings::$updates['offers_mass']), 'menu toggle keeps the stored campaign value');
check(!array_key_exists('placement', ADC_Settings::$updates['offers_bundles']), 'menu toggle keeps the stored bundle placement');

// The saved state comes back as an unchecked header switch and an off badge.
foreach (array('quantity' => 'offers_quantity', 'campaign' => 'offers_mass', 'bundles' => 'offers_bundles') as $leaf => $group) {
    $after_off_html = render_offers_view($leaf);
    check(0 === substr_count($after_off_html, 'checked="checked"'), $leaf . ' switch is unchecked after the engine is turned off');
    check_head_switch($after_off_html, $group, $leaf . ' after off');
    check(3 === substr_count(render_offers_subnav($leaf), '<span class="adc-state">Oprită</span>'), $leaf . ' view badges all three offers as off');
}

// What each header switch really posts: its own flag only, so the other two
// engines are neither written nor changed.
$all_on = array(
    'offers_quantity' => array('enabled' => true, 'min_qty' => 4),
    'offers_mass' => array('enabled' => true, 'value' => 20.0),
    'offers_bundles' => array('enabled' => true, 'placement' => 'after_summary'),
);
foreach (array(
    'quantity' => 'offers_quantity',
    'campaign' => 'offers_mass',
    'messages' => 'offers_mass',
    'banners' => 'offers_mass',
    'bundles' => 'offers_bundles',
) as $leaf => $group) {
    ADC_Settings::$values = array_merge(ADC_Settings::$values, $all_on);
    ADC_Settings::$updates = array();
    $tab->save(array('_adc_view' => $leaf, $group => array('enabled' => '0')));
    check(array($group => array('enabled' => false)) === ADC_Settings::$updates, $leaf . ' switch writes only its own flag');
    foreach (array_diff(array_keys($all_on), array($group)) as $other) {
        check($all_on[$other] === ADC_Settings::$values[$other], $leaf . ' switch leaves ' . $other . ' unchanged');
    }
}

// A full campaign form leaves the other engines alone as well.
ADC_Settings::$updates = array();
$tab->save(array('_adc_view' => 'campaign', 'offers_mass' => array('enabled' => '1', 'type' => 'percentage', 'value' => '10')));
check(array('offers_mass') === array_keys(ADC_Settings::$updates), 'campaign form writes only the campaign group');

// Defect 1: saving one view must not clear the checkboxes of another view.
ADC_Settings::$values['offers_mass'] = array(
    'enabled' => true,
    'show_savings_row' => true,
    'cart_notice_enabled' => false,
    'product_notice_enabled' => false,
    'type' => 'percentage',
    'value' => 25.0,
);

// Real browser: an unchecked checkbox is not posted at all, so the messages
// view arrives with `product_notice_enabled` missing from the payload.
ADC_Settings::$updates = array();
$messages_save = $tab->save(array(
    '_adc_view' => 'messages',
    'offers_mass' => array(
        'enabled' => '1',
        'cart_notice_enabled' => '1',
        'cart_notice_text' => 'Text coș nou',
        'badge_image_id' => '21',
    ),
));
$messages_update = ADC_Settings::$updates['offers_mass'] ?? array();
check('success' === ($messages_save[0]['type'] ?? ''), 'messages view save returns a success notice');
check(true === ($messages_update['enabled'] ?? null), 'messages save keeps the campaign engine on');
check(!array_key_exists('show_savings_row', $messages_update), 'messages save leaves the savings row toggle untouched');
check(true === ($messages_update['cart_notice_enabled'] ?? null), 'messages save writes the checked cart notice toggle');
check(false === ($messages_update['product_notice_enabled'] ?? null), 'messages save stores a missing (unchecked) product notice toggle as false');
check('Text coș nou' === ($messages_update['cart_notice_text'] ?? null), 'messages save writes the notice text');
check(!array_key_exists('type', $messages_update), 'messages save does not write the campaign type');

// The same checkbox, posted as checked, is stored as true.
ADC_Settings::$updates = array();
$tab->save(array(
    '_adc_view' => 'messages',
    'offers_mass' => array(
        'enabled' => '1',
        'cart_notice_enabled' => '1',
        'product_notice_enabled' => '1',
        'cart_notice_text' => 'Text coș nou',
        'product_notice_text' => 'Text produs nou',
    ),
));
check(true === (ADC_Settings::$updates['offers_mass']['product_notice_enabled'] ?? null), 'messages save stores a checked product notice toggle as true');

// Defect 1: the campaign view must not clear the notice toggles.
ADC_Settings::$values['offers_mass'] = array(
    'enabled' => true,
    'show_savings_row' => true,
    'cart_notice_enabled' => true,
    'product_notice_enabled' => true,
    'type' => 'percentage',
    'value' => 25.0,
);
ADC_Settings::$updates = array();
$campaign_save = $tab->save(array(
    '_adc_view' => 'campaign',
    'offers_mass' => array(
        'enabled' => '1',
        'show_savings_row' => '1',
        'type' => 'percentage',
        'value' => '30',
        'start_date' => '2026-12-01',
    ),
));
$campaign_update = ADC_Settings::$updates['offers_mass'] ?? array();
check('success' === ($campaign_save[0]['type'] ?? ''), 'campaign view save returns a success notice');
check(!array_key_exists('cart_notice_enabled', $campaign_update), 'campaign save leaves the cart notice toggle untouched');
check(!array_key_exists('product_notice_enabled', $campaign_update), 'campaign save leaves the product notice toggle untouched');
check('30' === ($campaign_update['value'] ?? null), 'campaign save writes the campaign value');
check('2026-12-01' === ($campaign_update['start_date'] ?? null), 'campaign save writes the start date');

// The campaign view with the savings row unchecked: the key is absent from the
// post and must be stored as false, not silently left at true.
ADC_Settings::$updates = array();
$tab->save(array(
    '_adc_view' => 'campaign',
    'offers_mass' => array(
        'enabled' => '1',
        'type' => 'percentage',
        'value' => '30',
    ),
));
check(false === (ADC_Settings::$updates['offers_mass']['show_savings_row'] ?? null), 'campaign save stores a missing (unchecked) savings row as false');
check(!array_key_exists('cart_notice_enabled', ADC_Settings::$updates['offers_mass'] ?? array()), 'campaign save still leaves the notice toggles untouched');

// Quick-toggling the campaign posts `enabled` alone, so nothing else is written.
ADC_Settings::$updates = array();
$tab->save(array('_adc_view' => 'campaign', 'offers_mass' => array('enabled' => '0')));
check(array('enabled' => false) === (ADC_Settings::$updates['offers_mass'] ?? null), 'campaign quick toggle writes only the enabled flag');

// Defect 2: turning the bundles back on from the menu keeps every stored option.
ADC_Settings::$values['offers_bundles'] = array('enabled' => false, 'placement' => 'after_summary');
ADC_Settings::$updates = array();
$bundle_toggle = $tab->save(array('_adc_view' => 'bundles', 'offers_bundles' => array('enabled' => '1')));
$bundle_update = ADC_Settings::$updates['offers_bundles'] ?? array();
check('success' === ($bundle_toggle[0]['type'] ?? ''), 'bundle quick toggle save returns a success notice');
check(true === ($bundle_update['enabled'] ?? null), 'bundle quick toggle turns the engine on');
foreach (array(
    'show_secondary',
    'show_savings',
    'rules_same_category',
    'rules_exclude_sale',
    'rules_exclude_categories',
    'rules_exclude_tags',
    'rules_exclude_products',
) as $bundle_key) {
    check(!array_key_exists($bundle_key, $bundle_update), 'bundle quick toggle keeps ' . $bundle_key);
}

// The rendered bundles form with every toggle unchecked: the four keys are
// absent from the post and must be stored as false, not kept at true.
ADC_Settings::$updates = array();
$tab->save(array(
    '_adc_view' => 'bundles',
    'offers_bundles' => array(
        'enabled' => '1',
        'discount_type' => 'percent',
        'discount_value' => '8',
        'placement' => 'after_summary',
        'max_qty' => '2',
        'rules_exclude_categories' => '',
        'rules_exclude_tags' => '',
        'rules_exclude_products' => '',
    ),
));
$bundles_unchecked = ADC_Settings::$updates['offers_bundles'] ?? array();
foreach (array('show_secondary', 'show_savings', 'rules_same_category', 'rules_exclude_sale') as $bundle_flag) {
    check(false === ($bundles_unchecked[$bundle_flag] ?? null), 'bundles save stores a missing (unchecked) ' . $bundle_flag . ' as false');
}
foreach (array('rules_exclude_categories', 'rules_exclude_tags', 'rules_exclude_products') as $bundle_list) {
    check(array() === ($bundles_unchecked[$bundle_list] ?? null), 'bundles save stores an empty ' . $bundle_list . ' list');
}
check('8' === ($bundles_unchecked['discount_value'] ?? null), 'bundles save still writes the discount value');

// Not covered here: the `_adc_view` sanitization inside ADC_Admin_Shell::handle_save().
// It needs the real shell plus current_user_can(), wp_verify_nonce(), wp_safe_redirect()
// and an `exit`, while this harness stubs the shell down to PAGE_SLUG; the redirect value
// is a single sanitize_key() over the posted field and the shell is outside this change.

exit($failed > 0 ? 1 : 0);
