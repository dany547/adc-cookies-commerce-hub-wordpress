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
check(false === $tab->page_status(), 'page status is off when both engines are disabled');
check(array('Activă', 'Dezactivată') === $tab->page_status_labels(), 'page status labels are Romanian');

ob_start();
$tab->render();
$html = (string) ob_get_clean();
check(str_contains($html, 'offers_quantity[enabled]'), 'quantity enable checkbox is rendered');
check(str_contains($html, 'offers_mass[enabled]'), 'mass campaign enable checkbox is rendered');
check(str_contains($html, 'offers_mass[display_mode]'), 'mass display mode is rendered');
check(str_contains($html, 'Campanie oprită'), 'inactive campaign status is shown');
check(str_contains($html, '&lt;/input&gt;&lt;script&gt;'), 'saved labels are escaped in attributes');
check(!str_contains($html, 'value="</input><script>"'), 'saved label cannot inject markup');

// Presentation settings: notices, badge image, banners, shortcode guide, click stats.
check(str_contains($html, 'offers_mass[cart_notice_enabled]'), 'cart notice toggle is rendered');
check(str_contains($html, 'offers_mass[cart_notice_text]'), 'cart notice copy is rendered');
check(str_contains($html, 'offers_mass[product_notice_enabled]'), 'product notice toggle is rendered');
check(str_contains($html, 'offers_mass[product_notice_text]'), 'product notice copy is rendered');
check(str_contains($html, 'Reducerea {discount} este activă în coș.'), 'saved cart notice text is shown');
check(str_contains($html, 'offers_mass[badge_image_id]'), 'badge image hidden input is rendered');
check(str_contains($html, 'value="21" data-adc-offers-media-input'), 'badge image id is preselected');
check(str_contains($html, '/uploads/image-21.jpg'), 'badge attachment preview is rendered');
check(str_contains($html, 'data-adc-offers-media-select'), 'media picker trigger is rendered');
check(str_contains($html, 'data-adc-offers-media-status'), 'media picker live status is rendered');
check(str_contains($html, 'offers_mass[badge_image_width]'), 'badge width is rendered');
check(str_contains($html, 'offers_mass[badge_position]'), 'badge position is rendered');
check(str_contains($html, 'offers_mass[badge_offset_x]'), 'badge horizontal offset is rendered');
check(str_contains($html, 'offers_mass[badge_offset_y]'), 'badge vertical offset is rendered');
check(str_contains($html, '<option value="top-right" selected="selected">'), 'saved badge position is selected');

foreach (ADC_Offers_Module::banner_slots() as $slot) {
    foreach (array('enabled', 'image_id', 'link_url', 'alt', 'alignment') as $field) {
        check(
            str_contains($html, 'offers_mass[banners][' . $slot . '][' . $field . ']'),
            'banner ' . $slot . ' renders the ' . $field . ' field'
        );
    }
    foreach (ADC_Offers_Module::utm_keys() as $utm) {
        check(
            str_contains($html, 'offers_mass[banners][' . $slot . '][' . $utm . ']'),
            'banner ' . $slot . ' renders ' . $utm
        );
    }
}
check(str_contains($html, 'value="newsletter"'), 'saved UTM source is shown');
check(str_contains($html, '<option value="right" selected="selected">'), 'saved banner alignment is selected');
check(str_contains($html, '&quot; onmouseover=&quot;alert(1)'), 'banner alt is escaped');
check(!str_contains($html, 'value="" onmouseover="'), 'banner alt cannot break out of the attribute');
check(!str_contains($html, 'value="" onfocus="'), 'banner UTM value cannot break out of the attribute');

check(str_contains($html, '[discount_table]</code>'), 'current-product discount shortcode is documented');
check(str_contains($html, '[discount_table product_id=&quot;123&quot;]'), 'specific-product discount shortcode is documented');
check(str_contains($html, '[discount_table product_id=&quot;123&quot; qty=&quot;5&quot;]'), 'quantity-limited discount shortcode is documented');
check(str_contains($html, '[adc_offers_notice type='), 'notice shortcode is documented');
check(9 === substr_count($html, 'class="button adc-copy-btn"'), 'every shortcode example has a copy button');
foreach (ADC_Offers_Module::banner_slots() as $slot) {
    check(
        str_contains($html, '[adc_offers_banner slot=&quot;' . $slot . '&quot;]'),
        'banner shortcode for ' . $slot . ' is documented'
    );
}
check(str_contains($html, 'campanii active'), 'banner rendering rules are documented');
check(str_contains($html, 'Clicuri (aproximativ)'), 'click stats are labelled as approximate');
check(str_contains($html, 'fără date personale'), 'click stats make no personal-data claim');
check(str_contains($html, 'Antet (header)</th><td>3</td>'), 'header click total is rendered');
check(str_contains($html, 'Bară laterală</th><td>12</td>'), 'sidebar click total is rendered');

$GLOBALS['adc_campaign_status'] = 'scheduled';
ob_start();
$tab->render();
$scheduled_html = (string) ob_get_clean();
check(str_contains($scheduled_html, 'Campanie programată'), 'scheduled campaign status is shown');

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

exit($failed > 0 ? 1 : 0);
