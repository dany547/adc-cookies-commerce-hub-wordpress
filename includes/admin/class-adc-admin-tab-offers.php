<?php
/**
 * Admin settings tab for the independently switchable WooCommerce offers.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Quantity and sitewide campaign settings for the Offers area.
 */
final class ADC_Admin_Tab_Offers implements ADC_Admin_Tab_Interface
{
    /** Offers tab URL slug. */
    public function slug(): string
    {
        return 'offers';
    }

    /** Romanian navigation label. */
    public function label(): string
    {
        return __('Oferte', 'adc-marketing');
    }

    /** Top-level area; navigation placement is defined by ADC_Admin_Shell. */
    public function group(): string
    {
        return '';
    }

    /** Sort position among tabs; navigation group order is independent. */
    public function order(): int
    {
        return 80;
    }

    /** Whether any offer engine has been enabled. */
    public function page_status(): bool
    {
        $quantity = ADC_Settings::all(ADC_Offers_Module::QUANTITY_GROUP);
        $mass = ADC_Settings::all(ADC_Offers_Module::MASS_GROUP);

        return !empty($quantity['enabled']) || !empty($mass['enabled']);
    }

    /** Romanian status labels for the shared page header. */
    public function page_status_labels(): array
    {
        return array(
            __('Activă', 'adc-marketing'),
            __('Dezactivată', 'adc-marketing'),
        );
    }

    /** Render both offer settings groups; the shared shell owns the form and nonce. */
    public function render(): void
    {
        $quantity = ADC_Settings::all(ADC_Offers_Module::QUANTITY_GROUP);
        $mass = ADC_Settings::all(ADC_Offers_Module::MASS_GROUP);

        ADC_Admin_Help::section(
            __('Reducere în funcție de cantitate', 'adc-marketing'),
            __('Acordă automat o reducere pentru fiecare linie de produs care atinge cantitatea minimă.', 'adc-marketing')
        );
        echo '<div class="adc-help-options">';
        ADC_Admin_Help::row(
            __('Activare', 'adc-marketing'),
            '<label><input type="checkbox" name="' . esc_attr(ADC_Offers_Module::QUANTITY_GROUP) . '[enabled]" value="1" ' . checked(!empty($quantity['enabled']), true, false) . ' /> ' . esc_html__('Activează reducerea la cantitate', 'adc-marketing') . '</label>',
            __('Reducerea este dezactivată implicit și nu afectează comenzile până când o activezi.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Cantitate minimă', 'adc-marketing'),
            '<input type="number" name="' . esc_attr(ADC_Offers_Module::QUANTITY_GROUP) . '[min_qty]" min="2" max="100" step="1" value="' . esc_attr((string) ($quantity['min_qty'] ?? 2)) . '" class="small-text" />',
            __('Cantitatea maximă de unități reduse din fiecare linie eligibilă.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Reducere procentuală', 'adc-marketing'),
            '<input type="number" name="' . esc_attr(ADC_Offers_Module::QUANTITY_GROUP) . '[discount_percent]" min="0.01" max="100" step="0.01" value="' . esc_attr((string) ($quantity['discount_percent'] ?? 10)) . '" class="small-text" /> <span aria-hidden="true">%</span>',
            __('Procentul se aplică la cel mult numărul de unități stabilit mai sus.', 'adc-marketing')
        );
        echo '</div>';

        echo '<hr />';
        ADC_Admin_Help::section(
            __('Campanie de discount', 'adc-marketing'),
            __('Configurează o reducere globală, opțional programată, independentă de reducerea la cantitate.', 'adc-marketing')
        );

        $campaign_status = ADC_Offers_Module::campaign_status($mass);
        $status_label = match ($campaign_status) {
            true => __('Campanie activă', 'adc-marketing'),
            'scheduled' => __('Campanie programată', 'adc-marketing'),
            'expired' => __('Campanie expirată', 'adc-marketing'),
            'invalid' => __('Intervalul campaniei nu este valid', 'adc-marketing'),
            default => !empty($mass['enabled'])
                ? __('Introdu o valoare mai mare decât zero pentru a activa campania.', 'adc-marketing')
                : __('Campanie oprită', 'adc-marketing'),
        };
        echo '<p class="description adc-offers-campaign-status" role="status">' . esc_html($status_label) . '</p>';

        echo '<div class="adc-help-options">';
        ADC_Admin_Help::row(
            __('Activare', 'adc-marketing'),
            '<label><input type="checkbox" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[enabled]" value="1" ' . checked(!empty($mass['enabled']), true, false) . ' /> ' . esc_html__('Activează campania', 'adc-marketing') . '</label>',
            __('Campania este dezactivată implicit; datele și regulile rămân salvate când o oprești.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Tip reducere', 'adc-marketing'),
            '<select name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[type]">'
                . '<option value="percentage" ' . selected(($mass['type'] ?? 'percentage') === 'percentage', true, false) . '>' . esc_html__('Procentuală', 'adc-marketing') . '</option>'
                . '<option value="fixed" ' . selected(($mass['type'] ?? '') === 'fixed', true, false) . '>' . esc_html__('Sumă fixă', 'adc-marketing') . '</option>'
            . '</select>',
            __('Alege un procent din prețul normal sau o sumă fixă scăzută din acesta.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Valoare reducere', 'adc-marketing'),
            '<input type="number" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[value]" min="0" step="0.01" value="' . esc_attr((string) ($mass['value'] ?? 0)) . '" class="small-text" />',
            __('Pentru reducerea procentuală, valoarea maximă acceptată este 100.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Data de început', 'adc-marketing'),
            '<input type="date" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[start_date]" value="' . esc_attr((string) ($mass['start_date'] ?? '')) . '" />',
            __('Lasă câmpul gol pentru a începe campania imediat ce este activată.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Data de sfârșit', 'adc-marketing'),
            '<input type="date" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[end_date]" value="' . esc_attr((string) ($mass['end_date'] ?? '')) . '" />',
            __('Ziua aleasă este inclusă până la ora 23:59, în fusul orar al site-ului.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Aplicare reducere', 'adc-marketing'),
            '<select name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[display_mode]">'
                . '<option value="prices" ' . selected(($mass['display_mode'] ?? 'prices') === 'prices', true, false) . '>' . esc_html__('În prețurile produselor', 'adc-marketing') . '</option>'
                . '<option value="cart" ' . selected(($mass['display_mode'] ?? '') === 'cart', true, false) . '>' . esc_html__('La recalcularea coșului', 'adc-marketing') . '</option>'
            . '</select>',
            __('Alege dacă reducerea apare direct în prețurile catalogului sau se aplică pe liniile coșului.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Afișare economie', 'adc-marketing'),
            '<label><input type="checkbox" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[show_savings_row]" value="1" ' . checked(!empty($mass['show_savings_row']), true, false) . ' /> ' . esc_html__('Afișează economia în totalurile coșului și checkoutului clasic', 'adc-marketing') . '</label>',
            __('Rândul informează despre economia estimată și nu scade încă o dată reducerea din total.', 'adc-marketing')
        );
        ADC_Admin_Help::row(
            __('Etichetă pentru economie', 'adc-marketing'),
            '<input type="text" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[savings_label]" maxlength="100" value="' . esc_attr((string) ($mass['savings_label'] ?? __('Economisești', 'adc-marketing'))) . '" class="regular-text" />',
            __('Textul afișat lângă valoarea economisită.', 'adc-marketing')
        );
        echo '</div>';

        $this->render_notice_settings($mass);
        $this->render_badge_settings($mass);
        $this->render_banner_settings($mass);
        $this->render_shortcode_guide();
        $this->render_click_stats();
    }

    /**
     * Editable product and cart notices of the campaign.
     *
     * @param array<string,mixed> $mass Mass campaign settings.
     */
    private function render_notice_settings(array $mass): void
    {
        echo '<hr />';
        ADC_Admin_Help::section(
            __('Mesaje despre reducere', 'adc-marketing'),
            __('Mesajele apar doar când campania este activă și doar pentru produsele sau coșurile cărora li se aplică reducerea.', 'adc-marketing')
        );
        echo '<div class="adc-help-options">';

        $notices = array(
            array(
                'product_notice_enabled',
                'product_notice_text',
                'adc-offers-product-notice-text',
                __('Mesaj pe pagina produsului', 'adc-marketing'),
                __('Apare sub preț, înainte de adăugarea în coș. Poți folosi substituentul {discount}.', 'adc-marketing'),
            ),
            array(
                'cart_notice_enabled',
                'cart_notice_text',
                'adc-offers-cart-notice-text',
                __('Mesaj în coș și checkout', 'adc-marketing'),
                __('Apare deasupra coșului și a checkoutului clasic. Poți folosi substituentul {discount}.', 'adc-marketing'),
            ),
        );

        foreach ($notices as [$enabled_key, $text_key, $text_id, $label, $desc]) {
            $control = '<label><input type="checkbox" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP . '[' . $enabled_key . ']') . '" value="1" ' . checked(!empty($mass[$enabled_key]), true, false) . ' /> ' . esc_html__('Afișează mesajul', 'adc-marketing') . '</label>';
            $control .= '<textarea id="' . esc_attr($text_id) . '" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP . '[' . $text_key . ']') . '" rows="2" maxlength="300" class="large-text">' . esc_textarea((string) ($mass[$text_key] ?? '')) . '</textarea>';

            ADC_Admin_Help::row($label, $control, $desc, $text_id);
        }

        echo '</div>';
    }

    /**
     * Sale badge image, size and placement.
     *
     * @param array<string,mixed> $mass Mass campaign settings.
     */
    private function render_badge_settings(array $mass): void
    {
        echo '<hr />';
        ADC_Admin_Help::section(
            __('Etichetă de reducere', 'adc-marketing'),
            __('Imaginea opțională afișată peste produsele reduse, în locul etichetei implicite a temei.', 'adc-marketing')
        );
        echo '<div class="adc-help-options">';

        ADC_Admin_Help::row(
            __('Imaginea etichetei', 'adc-marketing'),
            self::media_picker(
                'adc-offers-badge-image',
                ADC_Offers_Module::MASS_GROUP . '[badge_image_id]',
                (int) ($mass['badge_image_id'] ?? 0),
                __('imaginea etichetei de reducere', 'adc-marketing')
            ),
            __('Sunt acceptate doar imagini raster publicate: JPG, PNG, GIF sau WebP.', 'adc-marketing'),
            'adc-offers-badge-image'
        );
        ADC_Admin_Help::row(
            __('Lățime maximă', 'adc-marketing'),
            '<input type="number" id="adc-offers-badge-width" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[badge_image_width]" min="24" max="400" step="1" value="' . esc_attr((string) ($mass['badge_image_width'] ?? 100)) . '" class="small-text" /> <span aria-hidden="true">px</span>',
            __('Între 24 și 400 de pixeli; imaginea își păstrează proporțiile.', 'adc-marketing'),
            'adc-offers-badge-width'
        );
        ADC_Admin_Help::row(
            __('Poziție', 'adc-marketing'),
            '<select id="adc-offers-badge-position" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[badge_position]">' . self::badge_position_options((string) ($mass['badge_position'] ?? 'theme')) . '</select>',
            __('Poziția implicită este cea oferită de tema site-ului.', 'adc-marketing'),
            'adc-offers-badge-position'
        );
        ADC_Admin_Help::row(
            __('Decalaj orizontal', 'adc-marketing'),
            '<input type="number" id="adc-offers-badge-offset-x" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[badge_offset_x]" min="0" max="200" step="1" value="' . esc_attr((string) ($mass['badge_offset_x'] ?? 8)) . '" class="small-text" /> <span aria-hidden="true">px</span>',
            __('Distanța față de marginea laterală, între 0 și 200 de pixeli.', 'adc-marketing'),
            'adc-offers-badge-offset-x'
        );
        ADC_Admin_Help::row(
            __('Decalaj vertical', 'adc-marketing'),
            '<input type="number" id="adc-offers-badge-offset-y" name="' . esc_attr(ADC_Offers_Module::MASS_GROUP) . '[badge_offset_y]" min="0" max="200" step="1" value="' . esc_attr((string) ($mass['badge_offset_y'] ?? 8)) . '" class="small-text" /> <span aria-hidden="true">px</span>',
            __('Distanța față de marginea de sus sau de jos, între 0 și 200 de pixeli.', 'adc-marketing'),
            'adc-offers-badge-offset-y'
        );

        echo '</div>';
    }

    /**
     * One collapsible block per banner slot with its image, link and UTM tags.
     *
     * @param array<string,mixed> $mass Mass campaign settings.
     */
    private function render_banner_settings(array $mass): void
    {
        $banners = is_array($mass['banners'] ?? null) ? $mass['banners'] : array();
        $labels = self::slot_labels();

        echo '<hr />';
        ADC_Admin_Help::section(
            __('Bannere de campanie', 'adc-marketing'),
            __('Un banner se afișează doar când slotul este activat, campania este activă și imaginea aleasă este o imagine raster validă.', 'adc-marketing')
        );

        foreach (ADC_Offers_Module::banner_slots() as $slot) {
            $banner = is_array($banners[$slot] ?? null) ? $banners[$slot] : array();
            $prefix = ADC_Offers_Module::MASS_GROUP . '[banners][' . $slot . ']';
            $id_prefix = 'adc-offers-banner-' . $slot;

            ADC_Admin_Help::advanced_start(
                $labels[$slot] ?? $slot,
                !empty($banner['enabled']) ? __('Activat', 'adc-marketing') : __('Dezactivat', 'adc-marketing')
            );
            echo '<div class="adc-help-options">';

            ADC_Admin_Help::row(
                __('Activare slot', 'adc-marketing'),
                '<label><input type="checkbox" id="' . esc_attr($id_prefix . '-enabled') . '" name="' . esc_attr($prefix . '[enabled]') . '" value="1" ' . checked(!empty($banner['enabled']), true, false) . ' /> ' . esc_html__('Afișează bannerul în acest slot', 'adc-marketing') . '</label>',
                __('Slotul este oprit implicit; datele rămân salvate când îl dezactivezi.', 'adc-marketing'),
                $id_prefix . '-enabled'
            );
            ADC_Admin_Help::row(
                __('Imaginea bannerului', 'adc-marketing'),
                self::media_picker($id_prefix . '-image', $prefix . '[image_id]', (int) ($banner['image_id'] ?? 0), sprintf(__('imaginea bannerului %s', 'adc-marketing'), $labels[$slot] ?? $slot)),
                __('Sunt acceptate doar imagini raster publicate: JPG, PNG, GIF sau WebP.', 'adc-marketing'),
                $id_prefix . '-image'
            );
            ADC_Admin_Help::row(
                __('Link', 'adc-marketing'),
                '<input type="url" id="' . esc_attr($id_prefix . '-link') . '" name="' . esc_attr($prefix . '[link_url]') . '" maxlength="2000" value="' . esc_attr((string) ($banner['link_url'] ?? '')) . '" class="regular-text" placeholder="https://" />',
                __('Lasă gol pentru un banner fără link. Sunt acceptate doar adresele http și https.', 'adc-marketing'),
                $id_prefix . '-link'
            );
            ADC_Admin_Help::row(
                __('Text alternativ', 'adc-marketing'),
                '<input type="text" id="' . esc_attr($id_prefix . '-alt') . '" name="' . esc_attr($prefix . '[alt]') . '" maxlength="200" value="' . esc_attr((string) ($banner['alt'] ?? '')) . '" class="regular-text" />',
                __('Descrie imaginea pentru cititoarele de ecran; dacă rămâne gol, se folosește textul alternativ al fișierului.', 'adc-marketing'),
                $id_prefix . '-alt'
            );
            ADC_Admin_Help::row(
                __('Aliniere', 'adc-marketing'),
                '<select id="' . esc_attr($id_prefix . '-alignment') . '" name="' . esc_attr($prefix . '[alignment]') . '">' . self::alignment_options((string) ($banner['alignment'] ?? 'center')) . '</select>',
                __('Alinierea imaginii în interiorul slotului.', 'adc-marketing'),
                $id_prefix . '-alignment'
            );

            foreach (self::utm_labels() as $key => $utm_label) {
                ADC_Admin_Help::row(
                    $utm_label,
                    '<input type="text" id="' . esc_attr($id_prefix . '-' . str_replace('_', '-', $key)) . '" name="' . esc_attr($prefix . '[' . $key . ']') . '" maxlength="200" value="' . esc_attr((string) ($banner[$key] ?? '')) . '" class="regular-text" />',
                    __('Se adaugă la linkul bannerului, dacă linkul este completat.', 'adc-marketing'),
                    $id_prefix . '-' . str_replace('_', '-', $key)
                );
            }

            echo '</div>';
            ADC_Admin_Help::advanced_end();
        }
    }

    /** Romanian guide for the shortcodes the offers frontend exposes. */
    private function render_shortcode_guide(): void
    {
        echo '<hr />';
        ADC_Admin_Help::section(
            __('Shortcode-uri disponibile', 'adc-marketing'),
            __('Plasează aceste shortcode-uri în pagini, articole sau șabloanele constructorului de pagini.', 'adc-marketing')
        );

        $examples = array(
            __('Tabelul de reduceri pentru produsul afișat', 'adc-marketing') => '[discount_table]',
            __('Tabelul de reduceri pentru un produs ales', 'adc-marketing') => '[discount_table product_id="123"]',
            __('Tabel cu maximum cinci cantități', 'adc-marketing') => '[discount_table product_id="123" qty="5"]',
            __('Mesaj pe pagina unui produs', 'adc-marketing') => '[adc_offers_notice type="product"]',
            __('Mesaj în coș', 'adc-marketing') => '[adc_offers_notice type="cart"]',
        );
        foreach (self::slot_labels() as $slot => $label) {
            /* translators: %s: banner slot name. */
            $examples[sprintf(__('Banner în slotul %s', 'adc-marketing'), $label)] = '[adc_offers_banner slot="' . $slot . '"]';
        }

        echo '<dl class="adc-help-options">';
        foreach ($examples as $label => $shortcode) {
            echo '<dt>' . esc_html($label) . '</dt><dd><code>' . esc_html($shortcode) . '</code> ';
            echo '<button type="button" class="button adc-copy-btn" data-adc-copy="' . esc_attr($shortcode) . '" aria-label="' . esc_attr(sprintf(__('Copiază shortcode-ul: %s', 'adc-marketing'), $shortcode)) . '">' . esc_html__('Copiază', 'adc-marketing') . '</button></dd>';
        }
        echo '</dl>';

        echo '<p class="description">' . esc_html__('Atributul qty este opțional și limitează cantitatea afișată în tabel. Bannerele se afișează numai pentru campanii active, cu slotul activat și cu o imagine raster validă; în orice altă situație shortcode-ul afișează un spațiu invizibil.', 'adc-marketing') . '</p>';
    }

    /** Read-only aggregate banner clicks, one row per slot. */
    private function render_click_stats(): void
    {
        $counts = array();
        if (class_exists('ADC_Offers_Promotions') && method_exists('ADC_Offers_Promotions', 'click_counts')) {
            $counts = ADC_Offers_Promotions::click_counts();
        }
        $counts = is_array($counts) ? $counts : array();
        $labels = self::slot_labels();

        echo '<hr />';
        ADC_Admin_Help::section(
            __('Clicuri pe bannere', 'adc-marketing'),
            __('Totaluri agregate pe slot, fără date personale. Cifrele sunt aproximative: clicurile simultane pot fi numărate o singură dată.', 'adc-marketing')
        );

        echo '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__('Clicuri înregistrate pe fiecare slot de banner', 'adc-marketing') . '</caption>';
        echo '<thead><tr><th scope="col">' . esc_html__('Slot', 'adc-marketing') . '</th><th scope="col">' . esc_html__('Clicuri (aproximativ)', 'adc-marketing') . '</th></tr></thead><tbody>';
        foreach (ADC_Offers_Module::banner_slots() as $slot) {
            echo '<tr><th scope="row">' . esc_html($labels[$slot] ?? $slot) . '</th><td>' . esc_html(number_format_i18n((int) ($counts[$slot] ?? 0))) . '</td></tr>';
        }
        echo '</tbody></table>';
    }

    /**
     * Romanian labels of the four banner slots.
     *
     * @return array<string,string>
     */
    private static function slot_labels(): array
    {
        return array(
            'header' => __('Antet (header)', 'adc-marketing'),
            'homepage' => __('Prima pagină', 'adc-marketing'),
            'sidebar' => __('Bară laterală', 'adc-marketing'),
            'footer' => __('Subsol (footer)', 'adc-marketing'),
        );
    }

    /**
     * Romanian labels of the accepted campaign URL parameters.
     *
     * @return array<string,string>
     */
    private static function utm_labels(): array
    {
        return array(
            'utm_source' => __('Sursă campanie (utm_source)', 'adc-marketing'),
            'utm_medium' => __('Mediu campanie (utm_medium)', 'adc-marketing'),
            'utm_campaign' => __('Nume campanie (utm_campaign)', 'adc-marketing'),
            'utm_term' => __('Termen campanie (utm_term)', 'adc-marketing'),
            'utm_content' => __('Conținut campanie (utm_content)', 'adc-marketing'),
            'utm_id' => __('Identificator campanie (utm_id)', 'adc-marketing'),
        );
    }

    /** Badge position options, matching the module sanitizer. */
    private static function badge_position_options(string $current): string
    {
        $options = array(
            'theme' => __('Tema site-ului (implicit)', 'adc-marketing'),
            'top-left' => __('Stânga sus', 'adc-marketing'),
            'top-right' => __('Dreapta sus', 'adc-marketing'),
            'bottom-left' => __('Stânga jos', 'adc-marketing'),
            'bottom-right' => __('Dreapta jos', 'adc-marketing'),
        );

        $html = '';
        foreach ($options as $value => $label) {
            $html .= '<option value="' . esc_attr($value) . '" ' . selected($current, $value, false) . '>' . esc_html($label) . '</option>';
        }

        return $html;
    }

    /** Banner alignment options, matching the module sanitizer. */
    private static function alignment_options(string $current): string
    {
        $options = array(
            'left' => __('Stânga', 'adc-marketing'),
            'center' => __('Centru', 'adc-marketing'),
            'right' => __('Dreapta', 'adc-marketing'),
        );

        $html = '';
        foreach ($options as $value => $label) {
            $html .= '<option value="' . esc_attr($value) . '" ' . selected($current, $value, false) . '>' . esc_html($label) . '</option>';
        }

        return $html;
    }

    /**
     * Native WordPress media picker control; assets/js/admin-offers-media.js drives it.
     *
     * @param string $id       Unique control id (also anchors the status element).
     * @param string $name     Setting name, e.g. offers_mass[banners][header][image_id].
     * @param int    $image_id Currently selected attachment id.
     * @param string $label    Accessible description of the picked image.
     */
    private static function media_picker(string $id, string $name, int $image_id, string $label): string
    {
        $preview = '';
        if ($image_id > 0 && function_exists('wp_get_attachment_image')) {
            $preview = (string) wp_get_attachment_image(
                $image_id,
                'thumbnail',
                false,
                array('alt' => '', 'style' => 'max-width:120px;height:auto;')
            );
        }
        $has_preview = '' !== $preview;
        $status_id = $id . '-status';

        $html = '<div class="adc-offers-media" data-adc-offers-media>';
        $html .= '<input type="hidden" id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" value="' . esc_attr((string) max(0, $image_id)) . '" data-adc-offers-media-input />';
        $html .= '<span class="adc-offers-media__preview" data-adc-offers-media-preview' . ($has_preview ? '' : ' hidden') . '>' . wp_kses_post($preview) . '</span>';
        $html .= '<button type="button" class="button" data-adc-offers-media-select aria-describedby="' . esc_attr($status_id) . '" aria-label="' . esc_attr(sprintf(__('Selectează %s din biblioteca media', 'adc-marketing'), $label)) . '">' . esc_html__('Selectează imaginea', 'adc-marketing') . '</button> ';
        $html .= '<button type="button" class="button-link" data-adc-offers-media-clear' . ($has_preview ? '' : ' hidden') . '>' . esc_html__('Elimină imaginea', 'adc-marketing') . '</button>';
        $html .= '<span class="description" id="' . esc_attr($status_id) . '" role="status" aria-live="polite" data-adc-offers-media-status></span>';
        $html .= '</div>';

        return $html;
    }

    /**
     * Save both settings groups through their registered sanitizers.
     *
     * @param array<string,mixed> $post Unslashed POST data from ADC_Admin_Shell.
     * @return array<int,array{type:string,message:string}> Romanian notices.
     */
    public function save(array $post): array
    {
        $saved = false;
        $quantity = $post[ADC_Offers_Module::QUANTITY_GROUP] ?? null;
        if (is_array($quantity)) {
            $input = array('enabled' => !empty($quantity['enabled']));
            self::copy_scalar($quantity, $input, 'min_qty');
            self::copy_scalar($quantity, $input, 'discount_percent');
            ADC_Settings::update(ADC_Offers_Module::QUANTITY_GROUP, $input);
            $saved = true;
        }

        $mass = $post[ADC_Offers_Module::MASS_GROUP] ?? null;
        if (is_array($mass)) {
            $input = array(
                'enabled' => !empty($mass['enabled']),
                'show_savings_row' => !empty($mass['show_savings_row']),
                'cart_notice_enabled' => !empty($mass['cart_notice_enabled']),
                'product_notice_enabled' => !empty($mass['product_notice_enabled']),
            );
            $scalars = array(
                'type',
                'value',
                'start_date',
                'end_date',
                'display_mode',
                'savings_label',
                'cart_notice_text',
                'product_notice_text',
                'badge_image_id',
                'badge_image_width',
                'badge_position',
                'badge_offset_x',
                'badge_offset_y',
            );
            foreach ($scalars as $key) {
                self::copy_scalar($mass, $input, $key);
            }
            if (isset($mass['banners']) && is_array($mass['banners'])) {
                $input['banners'] = self::copy_banners($mass['banners']);
            }
            ADC_Settings::update(ADC_Offers_Module::MASS_GROUP, $input);
            $saved = true;
        }

        if (!$saved) {
            return array(
                array(
                    'type' => 'error',
                    'message' => __('Nu au fost primite setări valide pentru oferte.', 'adc-marketing'),
                ),
            );
        }

        return array(
            array(
                'type' => 'success',
                'message' => __('Setările ofertelor au fost salvate.', 'adc-marketing'),
            ),
        );
    }

    /**
     * Flatten the submitted banner slots into the shape the group sanitizer expects.
     *
     * Every slot is sent in full, because the sanitizer replaces the `banners` key
     * as a whole: a field missing from the form keeps its stored value instead of
     * falling back to the default. Unchecked slots are submitted explicitly as false.
     *
     * @param array<string,mixed> $submitted Raw `offers_mass[banners]` payload.
     * @return array<string,array<string,mixed>>
     */
    private static function copy_banners(array $submitted): array
    {
        $stored = ADC_Settings::all(ADC_Offers_Module::MASS_GROUP);
        $stored_banners = is_array($stored['banners'] ?? null) ? $stored['banners'] : array();
        $keys = array_merge(
            array('image_id', 'link_url', 'alt', 'alignment'),
            ADC_Offers_Module::utm_keys()
        );

        $banners = array();
        foreach (ADC_Offers_Module::banner_slots() as $slot) {
            $raw = is_array($submitted[$slot] ?? null) ? $submitted[$slot] : array();
            $previous = is_array($stored_banners[$slot] ?? null) ? $stored_banners[$slot] : array();
            $banner = array('enabled' => !empty($raw['enabled']));
            foreach ($keys as $key) {
                if (isset($raw[$key]) && is_scalar($raw[$key])) {
                    $banner[$key] = (string) $raw[$key];
                } elseif (isset($previous[$key]) && is_scalar($previous[$key])) {
                    $banner[$key] = (string) $previous[$key];
                }
            }
            $banners[$slot] = $banner;
        }

        return $banners;
    }

    /** Copy a submitted scalar without accepting nested arrays or objects. */
    private static function copy_scalar(array $source, array &$target, string $key): void
    {
        if (isset($source[$key]) && is_scalar($source[$key])) {
            $target[$key] = (string) $source[$key];
        }
    }
}
