<?php
/**
 * Offers feature registry and grouped settings for independent promotion modules.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Boots the extensible Offers area and registers its independently switchable features.
 */
final class ADC_Offers_Module implements ADC_Module_Interface
{
    public const QUANTITY_GROUP = 'offers_quantity';
    public const MASS_GROUP = 'offers_mass';

    private static bool $booted = false;

    /** Register settings, engines, promotion shortcodes and admin-only media assets. */
    public static function boot(): void
    {
        if (self::$booted) {
            return;
        }
        self::$booted = true;

        add_action('adc_register_settings', array(self::class, 'register_settings'));
        add_action('admin_enqueue_scripts', array(self::class, 'enqueue_admin_assets'));
        add_filter('adc_admin_tabs', array(self::class, 'register_admin_tab'));

        ADC_Offers_Quantity_Discount::boot();
        ADC_Offers_Mass_Discount::boot();
        if (class_exists('ADC_Offers_Promotions')) {
            ADC_Offers_Promotions::boot();
        }
        if (class_exists('ADC_Offers_Bundles')) {
            ADC_Offers_Bundles::boot();
        }
        if (class_exists('ADC_Offers_Bundles_Pricing')) {
            ADC_Offers_Bundles_Pricing::boot();
        }
        if (class_exists('ADC_Offers_Bundles_Render')) {
            ADC_Offers_Bundles_Render::boot();
        }
    }

    /** Add the Offers settings tab without editing the shell's default tab list. */
    public static function register_admin_tab(mixed $tabs): array
    {
        $tabs = is_array($tabs) ? $tabs : array();
        if (!in_array('ADC_Admin_Tab_Offers', $tabs, true)) {
            $tabs[] = 'ADC_Admin_Tab_Offers';
        }

        return $tabs;
    }

    /** Register the two feature groups with conservative, opt-in defaults. */
    public static function register_settings(): void
    {
        ADC_Settings::register_group(
            self::QUANTITY_GROUP,
            array(
                'enabled'          => false,
                'discount_percent' => 10.0,
                'min_qty'          => 2,
            ),
            array(self::class, 'sanitize_quantity_settings')
        );

        ADC_Settings::register_group(
            self::MASS_GROUP,
            self::mass_defaults(),
            array(self::class, 'sanitize_mass_settings')
        );

        if (class_exists('ADC_Offers_Bundles')) {
            ADC_Settings::register_group(
                ADC_Offers_Bundles::GROUP,
                ADC_Offers_Bundles::defaults(),
                array(ADC_Offers_Bundles::class, 'sanitize_settings')
            );
        }
    }

    /**
     * Sanitize the quantity-discount settings while retaining omitted values.
     *
     * @param array<string,mixed> $input Raw submitted values.
     * @param array<string,mixed> $current Current settings.
     * @return array{enabled:bool,discount_percent:float,min_qty:int}
     */
    public static function sanitize_quantity_settings(array $input, array $current): array
    {
        $values = array_merge(
            array('enabled' => false, 'discount_percent' => 10.0, 'min_qty' => 2),
            $current,
            $input
        );
        $percent = is_numeric($values['discount_percent']) ? (float) $values['discount_percent'] : 10.0;
        $quantity = filter_var($values['min_qty'], FILTER_VALIDATE_INT);

        return array(
            'enabled'          => self::to_bool($values['enabled']),
            'discount_percent' => min(100.0, max(0.01, $percent)),
            'min_qty'          => false === $quantity ? 2 : max(2, min(100, $quantity)),
        );
    }

    /**
     * Sanitize the global campaign and its optional presentation settings.
     *
     * @param array<string,mixed> $input Raw submitted values.
     * @param array<string,mixed> $current Current settings.
     * @return array<string,mixed>
     */
    public static function sanitize_mass_settings(array $input, array $current): array
    {
        $values = array_merge(self::mass_defaults(), $current, $input);
        $type = in_array($values['type'], array('percentage', 'fixed'), true) ? $values['type'] : 'percentage';
        $mode = in_array($values['display_mode'], array('prices', 'cart'), true) ? $values['display_mode'] : 'prices';
        $raw_value = is_numeric($values['value']) ? (float) $values['value'] : 0.0;
        $value = 'percentage' === $type ? min(100.0, max(0.0, $raw_value)) : min(1000000.0, max(0.0, $raw_value));
        $position = in_array($values['badge_position'], array('theme', 'top-left', 'top-right', 'bottom-left', 'bottom-right'), true)
            ? $values['badge_position']
            : 'theme';

        $clean = array(
            'enabled'               => self::to_bool($values['enabled']),
            'type'                  => $type,
            'value'                 => $value,
            'start_date'            => self::sanitize_date($values['start_date']),
            'end_date'              => self::sanitize_date($values['end_date']),
            'display_mode'          => $mode,
            'show_savings_row'      => self::to_bool($values['show_savings_row']),
            'savings_label'         => self::limit_text($values['savings_label'], 100, __('Economisești', 'adc-marketing')),
            'cart_discount_label'   => self::limit_text($values['cart_discount_label'], 100, __('Reducere ({discount})', 'adc-marketing')),
            'cart_notice_enabled'   => self::to_bool($values['cart_notice_enabled']),
            'cart_notice_text'      => self::limit_text($values['cart_notice_text'], 300, __('Reducerea {discount} a fost aplicată automat în coș.', 'adc-marketing')),
            'product_notice_enabled'=> self::to_bool($values['product_notice_enabled']),
            'product_notice_text'   => self::limit_text($values['product_notice_text'], 300, __('Reducerea {discount} se aplică automat în coș.', 'adc-marketing')),
            'badge_image_id'        => self::sanitize_image_id($values['badge_image_id']),
            'badge_image_width'     => self::clamp_int($values['badge_image_width'], 24, 400, 100),
            'badge_position'        => $position,
            'badge_offset_x'        => self::clamp_int($values['badge_offset_x'], 0, 200, 8),
            'badge_offset_y'        => self::clamp_int($values['badge_offset_y'], 0, 200, 8),
            'banners'               => array(),
        );

        $raw_banners = is_array($values['banners']) ? $values['banners'] : array();
        foreach (self::banner_slots() as $slot) {
            $raw = isset($raw_banners[$slot]) && is_array($raw_banners[$slot]) ? $raw_banners[$slot] : array();
            $url = is_scalar($raw['link_url'] ?? '') ? trim((string) $raw['link_url']) : '';
            $scheme = '' !== $url ? wp_parse_url($url, PHP_URL_SCHEME) : '';
            $url = is_string($scheme) && in_array(strtolower($scheme), array('http', 'https'), true)
                ? esc_url_raw($url, array('http', 'https'))
                : '';
            $alignment = in_array($raw['alignment'] ?? 'center', array('left', 'center', 'right'), true)
                ? (string) $raw['alignment']
                : 'center';
            $banner = array(
                'enabled'   => self::to_bool($raw['enabled'] ?? false),
                'image_id'  => self::sanitize_image_id($raw['image_id'] ?? 0),
                'link_url'  => $url,
                'alt'       => self::limit_text($raw['alt'] ?? '', 200, ''),
                'alignment' => $alignment,
            );
            foreach (self::utm_keys() as $key) {
                $banner[$key] = self::limit_text($raw[$key] ?? '', 200, '');
            }
            $clean['banners'][$slot] = $banner;
        }

        return $clean;
    }

    /** Default settings for the mass campaign and all four banner slots. */
    public static function mass_defaults(): array
    {
        $banners = array();
        foreach (self::banner_slots() as $slot) {
            $banners[$slot] = array(
                'enabled' => false,
                'image_id' => 0,
                'link_url' => '',
                'alt' => '',
                'alignment' => 'center',
                'utm_source' => '',
                'utm_medium' => '',
                'utm_campaign' => '',
                'utm_term' => '',
                'utm_content' => '',
                'utm_id' => '',
            );
        }

        return array(
            'enabled' => false,
            'type' => 'percentage',
            'value' => 0.0,
            'start_date' => '',
            'end_date' => '',
            'display_mode' => 'prices',
            'show_savings_row' => true,
            'savings_label' => __('Economisești', 'adc-marketing'),
            'cart_discount_label' => __('Reducere ({discount})', 'adc-marketing'),
            'cart_notice_enabled' => true,
            'cart_notice_text' => __('Reducerea {discount} a fost aplicată automat în coș.', 'adc-marketing'),
            'product_notice_enabled' => true,
            'product_notice_text' => __('Reducerea {discount} se aplică automat în coș.', 'adc-marketing'),
            'badge_image_id' => 0,
            'badge_image_width' => 100,
            'badge_position' => 'theme',
            'badge_offset_x' => 8,
            'badge_offset_y' => 8,
            'banners' => $banners,
        );
    }

    /** Return the stable banner slot identifiers used by settings and shortcodes. */
    public static function banner_slots(): array
    {
        return array('header', 'homepage', 'sidebar', 'footer');
    }

    /** Return the accepted campaign URL parameters. */
    public static function utm_keys(): array
    {
        return array('utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'utm_id');
    }

    /**
     * Determine campaign state using the WordPress site timezone.
     *
     * @param array<string,mixed>|null $settings Optional settings for deterministic tests.
     * @param int|null $now UTC timestamp for deterministic tests.
     * @return bool|string true when active; false, scheduled, expired or invalid otherwise.
     */
    public static function campaign_status(?array $settings = null, ?int $now = null): bool|string
    {
        $settings = $settings ?? ADC_Settings::all(self::MASS_GROUP);
        if (!self::to_bool($settings['enabled'] ?? false) || (float) ($settings['value'] ?? 0) <= 0) {
            return false;
        }

        $start_date = self::sanitize_date($settings['start_date'] ?? '');
        $end_date = self::sanitize_date($settings['end_date'] ?? '');
        if ('' !== $start_date && '' !== $end_date && $start_date > $end_date) {
            return 'invalid';
        }

        $now = $now ?? (int) current_time('timestamp', true);
        try {
            $start = '' !== $start_date ? (new DateTimeImmutable($start_date . ' 00:00:00', wp_timezone()))->getTimestamp() : null;
            $end = '' !== $end_date ? (new DateTimeImmutable($end_date . ' 23:59:59', wp_timezone()))->getTimestamp() : null;
        } catch (Throwable) {
            return 'invalid';
        }

        if (null !== $start && $start > $now) {
            return 'scheduled';
        }
        if (null !== $end && $end < $now) {
            return 'expired';
        }

        return true;
    }

    /** Enqueue WordPress' native media picker only on the Offers tab. */
    public static function enqueue_admin_assets(string $hook_suffix): void
    {
        if ('toplevel_page_adc-marketing' !== $hook_suffix || !current_user_can('manage_options')) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin tab selection.
        $tab = isset($_GET['tab']) ? sanitize_key((string) wp_unslash($_GET['tab'])) : 'dashboard';
        if ('offers' !== $tab) {
            return;
        }

        $version = defined('ADC_MARKETING_VERSION') ? (string) ADC_MARKETING_VERSION : null;

        // Local view navigation layout and the one-click engine switch. Neither
        // depends on the media library, so they load even without the promotion
        // click counter class.
        $views_css = 'assets/css/admin-offers.css';
        if (defined('ADC_MARKETING_PLUGIN_DIR') && is_readable(ADC_MARKETING_PLUGIN_DIR . $views_css)) {
            wp_enqueue_style(
                'adc-admin-offers',
                ADC_MARKETING_PLUGIN_URL . $views_css,
                array(),
                ADC_Admin_Shell::asset_version($views_css, $version)
            );
        }

        $views_js = 'assets/js/admin-offers.js';
        if (defined('ADC_MARKETING_PLUGIN_DIR') && is_readable(ADC_MARKETING_PLUGIN_DIR . $views_js)) {
            wp_enqueue_script(
                'adc-admin-offers',
                ADC_MARKETING_PLUGIN_URL . $views_js,
                array(),
                ADC_Admin_Shell::asset_version($views_js, $version),
                array('in_footer' => true, 'strategy' => 'defer')
            );
        }

        if (!class_exists('ADC_Offers_Promotions')) {
            return;
        }

        $path = 'assets/js/admin-offers-media.js';
        if (!defined('ADC_MARKETING_PLUGIN_DIR') || !is_readable(ADC_MARKETING_PLUGIN_DIR . $path)) {
            return;
        }

        wp_enqueue_media();
        wp_enqueue_script(
            'adc-admin-offers-media',
            ADC_MARKETING_PLUGIN_URL . $path,
            array('media-editor'),
            ADC_Admin_Shell::asset_version($path, $version),
            array('in_footer' => true, 'strategy' => 'defer')
        );
        wp_localize_script('adc-admin-offers-media', 'adcOffersMediaI18n', array(
            'title' => __('Alege o imagine pentru ofertă', 'adc-marketing'),
            'button' => __('Folosește imaginea', 'adc-marketing'),
        ));

        // Product search fields of the bundle rule rows (WooCommerce enhanced select).
        wp_enqueue_script('wc-enhanced-select');
        // WooCommerce's admin script reads its `woocommerce_admin` localisation object at
        // load time and throws "woocommerce_admin is not defined" when WooCommerce did not
        // print it on this screen, so only load it when that data is really attached.
        $admin_script_data = function_exists('wp_scripts') ? wp_scripts()->get_data('woocommerce_admin', 'data') : '';
        if (wp_script_is('woocommerce_admin', 'registered') && !empty($admin_script_data)) {
            wp_enqueue_script('woocommerce_admin');
        }
        self::enqueue_select2_style();

        // select2 resolves its width from the hidden <select>, which is still 1px wide
        // before WooCommerce's admin stylesheet applies, so an empty picker collapses to
        // its placeholder (~58px, unreadable). Stretch the rule-row pickers to the cell.
        if (wp_style_is('adc-admin-offers', 'enqueued')) {
            wp_add_inline_style(
                'adc-admin-offers',
                '.adc-offers-rules-wrap .select2-container{width:100%!important;min-width:170px}'
            );
        }
    }

    /**
     * Enqueue the select2 stylesheet the enhanced-select fields render with.
     *
     * `wc-enhanced-select` builds the `.select2-container` markup on every screen, but
     * WooCommerce registers its admin stylesheet only on its own pages. On this
     * top-level plugin page neither handle exists, which left the product pickers as an
     * unstyled 15px box whose dropdown never opened. Prefer the dedicated `select2`
     * handle, then WooCommerce's admin stylesheet, and only then load WooCommerce's own
     * copy of the file so the bundle rule rows always get the real select2 theme.
     */
    private static function enqueue_select2_style(): void
    {
        if (wp_style_is('select2', 'registered')) {
            wp_enqueue_style('select2');
            return;
        }

        if (wp_style_is('woocommerce_admin_styles', 'registered')) {
            wp_enqueue_style('woocommerce_admin_styles');
            return;
        }

        $relative = '/assets/css/select2.css';
        $src = '';
        $file = '';
        if (function_exists('WC')) {
            $woocommerce = WC();
            if (is_object($woocommerce) && method_exists($woocommerce, 'plugin_url')) {
                $src = rtrim((string) $woocommerce->plugin_url(), '/') . $relative;
            }
            if (is_object($woocommerce) && method_exists($woocommerce, 'plugin_path')) {
                $file = rtrim((string) $woocommerce->plugin_path(), '/') . $relative;
            }
        }
        if ('' === $src && defined('WC_PLUGIN_FILE')) {
            $src = plugins_url(ltrim($relative, '/'), WC_PLUGIN_FILE);
        }
        if ('' === $src || ('' !== $file && !is_readable($file))) {
            return;
        }

        wp_enqueue_style('adc-wc-select2', $src, array(), defined('WC_VERSION') ? (string) WC_VERSION : null);
    }

    /** Normalize common HTML checkbox values. */
    private static function to_bool(mixed $value): bool
    {
        return in_array($value, array(true, 1, '1', 'yes', 'on'), true);
    }

    /** Clamp a numeric input to an integer range. */
    private static function clamp_int(mixed $value, int $min, int $max, int $default): int
    {
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        return false === $integer ? $default : max($min, min($max, $integer));
    }

    /** Return a valid ISO calendar date or an empty string. */
    private static function sanitize_date(mixed $value): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        $date = trim((string) $value);
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts)) {
            return '';
        }
        return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]) ? $date : '';
    }

    /** Sanitize a bounded text value without allowing markup. */
    private static function limit_text(mixed $value, int $max, string $fallback): string
    {
        if (!is_scalar($value)) {
            return $fallback;
        }
        $text = trim(sanitize_text_field((string) $value));
        if (function_exists('mb_substr')) {
            return mb_substr($text, 0, $max);
        }
        return substr($text, 0, $max);
    }

    /** Accept only published image attachments from the allowed raster formats. */
    private static function sanitize_image_id(mixed $value): int
    {
        $id = is_numeric($value) ? absint($value) : 0;
        if ($id <= 0 || !function_exists('get_post') || !function_exists('wp_attachment_is_image')) {
            return 0;
        }
        $post = get_post($id);
        if (!$post || 'attachment' !== $post->post_type || !in_array($post->post_status, array('publish', 'inherit'), true) || !wp_attachment_is_image($id)) {
            return 0;
        }
        $mime = get_post_mime_type($id);
        return in_array($mime, array('image/jpeg', 'image/png', 'image/gif', 'image/webp'), true) ? $id : 0;
    }
}
