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
final class ADC_Admin_Tab_Offers implements ADC_Admin_Tab_Interface, ADC_Admin_Tab_Subnav_Interface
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

    /** Leaf views of the Offers tab, in navigation order. */
    private const VIEWS = array('quantity', 'campaign', 'messages', 'banners', 'bundles');

    /** The three offers; each slug is also the first leaf of that offer. */
    private const OFFERS = array('quantity', 'campaign', 'bundles');

    /** Offer that owns each leaf view. */
    private const VIEW_PARENT = array(
        'quantity' => 'quantity',
        'campaign' => 'campaign',
        'messages' => 'campaign',
        'banners' => 'campaign',
        'bundles' => 'bundles',
    );

    /** Default sub-view: the quantity discount, first in navigation order. */
    private const DEFAULT_VIEW = 'quantity';

    /**
     * Render one focused view of the offers settings.
     *
     * The shared shell owns the form and the nonce. The view travels in a
     * hidden field so a save keeps the user on the section they edited, and in
     * ?view= so it survives a reload and can be linked to.
     */
    public function render(): void
    {
        $view = self::current_view();
        $quantity = ADC_Settings::all(ADC_Offers_Module::QUANTITY_GROUP);
        $mass = ADC_Settings::all(ADC_Offers_Module::MASS_GROUP);

        echo '<input type="hidden" name="_adc_view" value="' . esc_attr($view) . '" />';

        // Scopes the offer's own heading scale and spacing in admin-offers.css.
        echo '<div class="adc-offers-view">';
        if ('campaign' === self::VIEW_PARENT[$view]) {
            $this->render_campaign_offer($view, $mass);
        } elseif ('bundles' === $view) {
            $this->render_bundles_view();
        } else {
            $this->render_quantity_view($quantity);
        }
        echo '</div>';
    }

    /** Requested leaf view, falling back to the default one. */
    private static function current_view(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selection.
        $view = isset($_GET['view']) ? sanitize_key(wp_unslash((string) $_GET['view'])) : self::DEFAULT_VIEW;

        return in_array($view, self::VIEWS, true) ? $view : self::DEFAULT_VIEW;
    }

    /**
     * Offers navigation: one link per offer, each with its state as text.
     *
     * The shell prints it outside the form, in the shared sub-nav position. The
     * links carry no form control; the engine switch lives in the header of the
     * offer it belongs to.
     */
    public function render_subnav(): void
    {
        $view = self::current_view();
        $quantity = ADC_Settings::all(ADC_Offers_Module::QUANTITY_GROUP);
        $mass = ADC_Settings::all(ADC_Offers_Module::MASS_GROUP);
        $bundles = class_exists('ADC_Offers_Bundles') ? ADC_Offers_Bundles::settings() : array();

        $labels = array(
            'quantity' => __('Reduceri', 'adc-marketing'),
            'campaign' => __('Campanie', 'adc-marketing'),
            'bundles' => __('Pachete', 'adc-marketing'),
        );
        $states = array(
            'quantity' => self::engine_state(!empty($quantity['enabled'])),
            'campaign' => self::campaign_state($mass),
            'bundles' => class_exists('ADC_Offers_Bundles')
                ? self::engine_state(!empty($bundles['enabled']))
                : array(__('Indisponibilă', 'adc-marketing'), 'error'),
        );

        echo '<nav class="adc-tabs adc-tabs--sub" aria-label="' . esc_attr__('Secțiuni', 'adc-marketing') . '" data-adc-offers-nav><ul class="adc-tabs__list" role="list">';
        foreach (self::OFFERS as $offer) {
            $current = '';
            if ($offer === $view) {
                $current = ' aria-current="page"';
            } elseif (self::VIEW_PARENT[$view] === $offer) {
                $current = ' aria-current="true"';
            }

            echo '<li class="adc-tabs__item">';
            echo '<a class="adc-tabs__link" href="' . esc_url(self::view_url($offer)) . '"' . $current . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $current is a static attribute.
            // The space keeps the accessible name readable: "label state".
            echo '<span class="adc-offers-nav__label">' . esc_html($labels[$offer]) . '</span> ';
            echo ADC_Admin_UI::state($states[$offer][0], $states[$offer][1]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- state() escapes its own output.
            echo '</a></li>';
        }
        echo '</ul></nav>';
    }

    /**
     * Badge of an engine that is simply on or off.
     *
     * @return array{0:string,1:string} Label and tone.
     */
    private static function engine_state(bool $enabled): array
    {
        return $enabled
            ? array(__('Activă', 'adc-marketing'), 'on')
            : array(__('Oprită', 'adc-marketing'), 'off');
    }

    /**
     * Badge of the campaign: an enabled campaign is not necessarily live.
     *
     * @param array<string,mixed> $mass Campaign settings.
     * @return array{0:string,1:string} Label and tone.
     */
    private static function campaign_state(array $mass): array
    {
        if (empty($mass['enabled'])) {
            return self::engine_state(false);
        }

        return match (ADC_Offers_Module::campaign_status($mass)) {
            true => self::engine_state(true),
            'scheduled' => array(__('Programată', 'adc-marketing'), 'off'),
            'expired' => array(__('Expirată', 'adc-marketing'), 'warning'),
            'invalid' => array(__('Invalidă', 'adc-marketing'), 'error'),
            default => array(__('Incompletă', 'adc-marketing'), 'warning'),
        };
    }

    /**
     * Status sentence shown under the header of an enabled campaign.
     *
     * @param array<string,mixed> $mass Campaign settings.
     */
    private static function campaign_status_line(array $mass): string
    {
        return match (ADC_Offers_Module::campaign_status($mass)) {
            true => __('Campanie activă.', 'adc-marketing'),
            'scheduled' => self::scheduled_status_line((string) ($mass['start_date'] ?? '')),
            'expired' => __('Campania a expirat. Schimbă data de sfârșit sau oprește oferta.', 'adc-marketing'),
            'invalid' => __('Intervalul campaniei nu este valid: data de început este după data de sfârșit.', 'adc-marketing'),
            default => __('Introdu o valoare mai mare decât zero pentru a activa campania.', 'adc-marketing'),
        };
    }

    /** Scheduled sentence, with the start date in the site format when it parses. */
    private static function scheduled_status_line(string $start_date): string
    {
        $timezone = wp_timezone();
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $start_date, $timezone);
        if (false === $start) {
            return __('Campanie programată.', 'adc-marketing');
        }

        return sprintf(
            /* translators: %s: campaign start date. */
            __('Campanie programată: pornește la %s.', 'adc-marketing'),
            (string) wp_date((string) get_option('date_format'), $start->getTimestamp(), $timezone)
        );
    }

    /**
     * Offer header shared by every leaf: title, intro and the engine switch.
     *
     * Only the current offer's `enabled` field is posted. The hidden zero
     * travels with the checkbox, because an unchecked box posts nothing; the
     * group sanitizer merges the stored values.
     *
     * @param string $offer   Offer slug, one of self::OFFERS.
     * @param bool   $enabled Stored engine flag.
     */
    private function render_offer_head(string $offer, bool $enabled): void
    {
        [$title, $intro, $group] = match ($offer) {
            'campaign' => array(
                __('Campanie de discount', 'adc-marketing'),
                __('Configurează o reducere globală, opțional programată, independentă de reducerea la cantitate.', 'adc-marketing'),
                ADC_Offers_Module::MASS_GROUP,
            ),
            'bundles' => array(
                __('Pachete de produse', 'adc-marketing'),
                __('Vinde două produse împreună și aplică automat o reducere asupra perechii, direct în coș.', 'adc-marketing'),
                ADC_Offers_Bundles::GROUP,
            ),
            default => array(
                __('Reducere în funcție de cantitate', 'adc-marketing'),
                __('Acordă automat o reducere pentru fiecare linie de produs care atinge cantitatea minimă.', 'adc-marketing'),
                ADC_Offers_Module::QUANTITY_GROUP,
            ),
        };

        echo '<div class="adc-offers-head">';
        echo '<div class="adc-offers-head__text"><h2>' . esc_html($title) . '</h2><p>' . esc_html($intro) . '</p></div>';
        echo '<div class="adc-offers-head__toggle"><input type="hidden" name="' . esc_attr($group) . '[enabled]" value="0" />';
        echo ADC_Admin_UI::switch_control( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- switch_control() escapes its own output.
            'adc-offers-' . $offer . '-enabled',
            $group . '[enabled]',
            __('Activează oferta', 'adc-marketing'),
            $enabled,
            array('data-adc-offer-toggle' => '1')
        );
        echo '</div></div>';
    }

    /** Explanation shown instead of the fields of a disabled engine. */
    private function render_engine_off_note(): void
    {
        echo '<p class="description">' . esc_html__('Oferta este oprită. Activează comutatorul pentru a o configura.', 'adc-marketing') . '</p>';
    }

    /** Second navigation row: the three sections of the campaign. */
    private function render_campaign_sections_nav(string $view): void
    {
        $sections = array(
            'campaign' => __('Reducere și perioadă', 'adc-marketing'),
            'messages' => __('Mesaje și etichetă', 'adc-marketing'),
            'banners' => __('Bannere', 'adc-marketing'),
        );

        echo '<nav class="adc-tabs adc-tabs--sub adc-offers-sections" aria-label="' . esc_attr__('Secțiuni campanie', 'adc-marketing') . '"><ul class="adc-tabs__list" role="list">';
        foreach ($sections as $slug => $label) {
            echo '<li class="adc-tabs__item"><a class="adc-tabs__link adc-offers-sections__link" href="' . esc_url(self::view_url($slug)) . '"'
                . ($slug === $view ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</a></li>';
        }
        echo '</ul></nav>';
    }

    /** Title and one-line intro of a campaign section. */
    private function render_section_title(string $title, string $intro): void
    {
        echo '<h3 class="adc-offers-section-title">' . esc_html($title) . '</h3>';
        echo '<p class="description">' . esc_html($intro) . '</p>';
    }

    /**
     * Campaign offer: header, status, section navigation and the open section.
     *
     * @param string              $view Leaf view: campaign, messages or banners.
     * @param array<string,mixed> $mass Campaign settings.
     */
    private function render_campaign_offer(string $view, array $mass): void
    {
        $enabled = !empty($mass['enabled']);

        $this->render_offer_head('campaign', $enabled);

        if (!$enabled) {
            $this->render_engine_off_note();
            return;
        }

        echo '<p class="description adc-offers-campaign-status" role="status">' . esc_html(self::campaign_status_line($mass)) . '</p>';
        $this->render_campaign_sections_nav($view);

        if ('messages' === $view) {
            $this->render_messages_view($mass);
            return;
        }
        if ('banners' === $view) {
            $this->render_banners_view($mass);
            return;
        }

        $this->render_campaign_view($mass);
    }

    /** Address of one offers view inside the shared admin page. */
    private static function view_url(string $view): string
    {
        return add_query_arg(
            array(
                'page' => ADC_Admin_Shell::PAGE_SLUG,
                'tab' => 'offers',
                'view' => $view,
            ),
            admin_url('admin.php')
        );
    }

    /**
     * Quantity discount: minimum quantity and the percentage applied per line.
     *
     * @param array<string,mixed> $quantity Quantity settings.
     */
    private function render_quantity_view(array $quantity): void
    {
        $enabled = !empty($quantity['enabled']);

        $this->render_offer_head('quantity', $enabled);

        if (!$enabled) {
            $this->render_engine_off_note();
            return;
        }

        echo '<div class="adc-help-options">';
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

        $this->render_shortcodes(
            array(
                __('Tabelul de reduceri pentru produsul afișat', 'adc-marketing') => '[discount_table]',
                __('Tabelul de reduceri pentru un produs ales', 'adc-marketing') => '[discount_table product_id="123"]',
                __('Tabel cu maximum cinci cantități', 'adc-marketing') => '[discount_table product_id="123" qty="5"]',
            ),
            __('Afișează tabelul de reduceri în pagini', 'adc-marketing'),
            __('Atributul qty este opțional și limitează cantitatea afișată în tabel.', 'adc-marketing')
        );
    }

    /**
     * Sitewide campaign: value, interval, display mode and savings row.
     *
     * @param array<string,mixed> $mass Campaign settings.
     */
    private function render_campaign_view(array $mass): void
    {
        $this->render_section_title(
            __('Reducere și perioadă', 'adc-marketing'),
            __('Valoarea reducerii, perioada și modul în care apare în magazin.', 'adc-marketing')
        );

        echo '<div class="adc-help-options">';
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
    }

    /**
     * Campaign copy and the sale badge.
     *
     * @param array<string,mixed> $mass Campaign settings.
     */
    private function render_messages_view(array $mass): void
    {
        $this->render_section_title(
            __('Mesaje și etichetă', 'adc-marketing'),
            __('Mesajele afișate pe produs și în coș și eticheta de pe imaginea produsului.', 'adc-marketing')
        );
        $this->render_notice_settings($mass);
        $this->render_badge_settings($mass);
        $this->render_shortcodes(array(
            __('Mesaj pe pagina unui produs', 'adc-marketing') => '[adc_offers_notice type="product"]',
            __('Mesaj în coș', 'adc-marketing') => '[adc_offers_notice type="cart"]',
        ));
    }

    /**
     * Campaign banners and their click totals.
     *
     * @param array<string,mixed> $mass Campaign settings.
     */
    private function render_banners_view(array $mass): void
    {
        $this->render_section_title(
            __('Bannere', 'adc-marketing'),
            __('Imagini promoționale în patru zone ale site-ului, afișate doar cât timp campania este activă.', 'adc-marketing')
        );
        $this->render_banner_settings($mass);
        $this->render_click_stats();

        $examples = array();
        foreach (self::slot_labels() as $slot => $label) {
            /* translators: %s: banner slot name. */
            $examples[sprintf(__('Banner în slotul %s', 'adc-marketing'), $label)] = '[adc_offers_banner slot="' . $slot . '"]';
        }
        $this->render_shortcodes(
            $examples,
            '',
            __('Bannerele apar numai cu slotul activat și o imagine validă; altfel shortcode-ul nu afișează nimic.', 'adc-marketing')
        );
    }

    /**
     * Editable product and cart notices of the campaign.
     *
     * @param array<string,mixed> $mass Mass campaign settings.
     */
    private function render_notice_settings(array $mass): void
    {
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

    /**
     * Product-bundle settings, automatic recommendation rules and the three rule rows.
     *
     * The fixed rows are always rendered and an empty row is a no-op on save;
     * the quick switch only posts the same `enabled` field as before. Product
     * pickers reuse WooCommerce's own product search field.
     */
    private function render_bundles_view(): void
    {
        if (!class_exists('ADC_Offers_Bundles')) {
            return;
        }

        $settings = ADC_Offers_Bundles::settings();
        $group = ADC_Offers_Bundles::GROUP;
        $name = static fn (string $key): string => esc_attr($group . '[' . $key . ']');
        $enabled = !empty($settings['enabled']);

        $this->render_offer_head('bundles', $enabled);

        if (!$enabled) {
            $this->render_engine_off_note();
            return;
        }

        echo '<div class="adc-help-options">';
        ADC_Admin_Help::row(
            __('Tip reducere', 'adc-marketing'),
            '<select id="adc-offers-bundles-type" name="' . $name('discount_type') . '">'
                . '<option value="percent" ' . selected($settings['discount_type'], 'percent', false) . '>' . esc_html__('Procentuală', 'adc-marketing') . '</option>'
                . '<option value="fixed" ' . selected($settings['discount_type'], 'fixed', false) . '>' . esc_html__('Sumă fixă', 'adc-marketing') . '</option>'
            . '</select>',
            __('Reducerea se aplică asupra prețului total al perechii, nu asupra unui singur produs.', 'adc-marketing'),
            'adc-offers-bundles-type'
        );
        ADC_Admin_Help::row(
            __('Valoare reducere', 'adc-marketing'),
            '<input type="number" id="adc-offers-bundles-value" name="' . $name('discount_value') . '" min="0" step="0.01" value="' . esc_attr((string) ($settings['discount_value'] ?? 0)) . '" class="small-text" />',
            __('Procent între 0,01 și 90 sau sumă fixă în moneda magazinului; un rând poate avea propria valoare.', 'adc-marketing'),
            'adc-offers-bundles-value'
        );
        ADC_Admin_Help::row(
            __('Amplasare', 'adc-marketing'),
            '<select id="adc-offers-bundles-placement" name="' . $name('placement') . '">'
                . '<option value="after_add_to_cart" ' . selected($settings['placement'], 'after_add_to_cart', false) . '>' . esc_html__('Sub butonul de adăugare în coș', 'adc-marketing') . '</option>'
                . '<option value="after_summary" ' . selected($settings['placement'], 'after_summary', false) . '>' . esc_html__('După rezumatul produsului', 'adc-marketing') . '</option>'
                . '<option value="shortcode_only" ' . selected($settings['placement'], 'shortcode_only', false) . '>' . esc_html__('Doar prin shortcode', 'adc-marketing') . '</option>'
            . '</select>',
            __('Poziția casetei pe pagina produsului; varianta cu shortcode nu afișează nimic automat.', 'adc-marketing'),
            'adc-offers-bundles-placement'
        );
        ADC_Admin_Help::row(
            __('Cantitate adăugată', 'adc-marketing'),
            '<input type="number" id="adc-offers-bundles-max-qty" name="' . $name('max_qty') . '" min="1" max="5" step="1" value="' . esc_attr((string) ($settings['max_qty'] ?? 1)) . '" class="small-text" />',
            __('Numărul de unități adăugate din fiecare produs la un singur clic, între 1 și 5.', 'adc-marketing'),
            'adc-offers-bundles-max-qty'
        );
        ADC_Admin_Help::row(
            __('Al doilea pachet', 'adc-marketing'),
            '<label><input type="checkbox" id="adc-offers-bundles-secondary" name="' . $name('show_secondary') . '" value="1" ' . checked(!empty($settings['show_secondary']), true, false) . ' /> ' . esc_html__('Afișează și un al doilea pachet, compact', 'adc-marketing') . '</label>',
            __('Se afișează cel mult două pachete per produs; rândurile marcate „Secundar” apar aici.', 'adc-marketing'),
            'adc-offers-bundles-secondary'
        );
        ADC_Admin_Help::row(
            __('Economie afișată', 'adc-marketing'),
            '<label><input type="checkbox" id="adc-offers-bundles-savings" name="' . $name('show_savings') . '" value="1" ' . checked(!empty($settings['show_savings']), true, false) . ' /> ' . esc_html__('Afișează rândul „Economisești”', 'adc-marketing') . '</label>',
            __('Rândul arată suma economisită, calculată cu aceeași formulă folosită în coș.', 'adc-marketing'),
            'adc-offers-bundles-savings'
        );

        $notices = array(
            array(
                'added_notice',
                'adc-offers-bundles-added-notice',
                __('Mesaj după adăugarea pachetului', 'adc-marketing'),
                __('Apare după ce clientul adaugă ambele produse în coș.', 'adc-marketing'),
            ),
            array(
                'cart_notice',
                'adc-offers-bundles-cart-notice',
                __('Mesaj în coș', 'adc-marketing'),
                __('Apare o singură dată, deasupra totalurilor coșului, cât timp un pachet este activ.', 'adc-marketing'),
            ),
        );
        foreach ($notices as [$key, $id, $label, $desc]) {
            $control = '<textarea id="' . esc_attr($id) . '" name="' . $name($key) . '" rows="2" maxlength="300" class="large-text">' . esc_textarea((string) ($settings[$key] ?? '')) . '</textarea>';
            $control .= '<p class="description">' . esc_html__('Substituenți disponibili: {main}, {extra}, {discount}, {amount}.', 'adc-marketing') . '</p>';

            ADC_Admin_Help::row($label, $control, $desc, $id);
        }
        echo '</div>';

        echo '<hr />';
        ADC_Admin_Help::section(
            __('Reguli de recomandare automată', 'adc-marketing'),
            __('Regulile aleg singure produsul recomandat pentru rândurile lăsate pe modul automat.', 'adc-marketing')
        );
        echo '<div class="adc-help-options">';
        ADC_Admin_Help::row(
            __('Mod implicit', 'adc-marketing'),
            '<select id="adc-offers-bundles-source" name="' . $name('rules_source') . '">'
                . '<option value="auto" ' . selected($settings['rules_source'], 'auto', false) . '>' . esc_html__('Automat (reguli)', 'adc-marketing') . '</option>'
                . '<option value="manual" ' . selected($settings['rules_source'], 'manual', false) . '>' . esc_html__('Manual (aleg eu produsul)', 'adc-marketing') . '</option>'
            . '</select>',
            __('Modul propus pentru rândurile noi din tabelul de mai jos.', 'adc-marketing'),
            'adc-offers-bundles-source'
        );
        ADC_Admin_Help::row(
            __('Aceeași categorie', 'adc-marketing'),
            '<label><input type="checkbox" id="adc-offers-bundles-same-category" name="' . $name('rules_same_category') . '" value="1" ' . checked(!empty($settings['rules_same_category']), true, false) . ' /> ' . esc_html__('Recomandă doar produse din aceeași categorie', 'adc-marketing') . '</label>',
            __('Produsul recomandat trebuie să împartă cel puțin o categorie cu produsul principal.', 'adc-marketing'),
            'adc-offers-bundles-same-category'
        );
        ADC_Admin_Help::row(
            __('Preț minim', 'adc-marketing'),
            '<input type="number" id="adc-offers-bundles-min-ratio" name="' . $name('rules_price_min_ratio') . '" min="1" max="500" step="1" value="' . esc_attr((string) ($settings['rules_price_min_ratio'] ?? 50)) . '" class="small-text" /> <span aria-hidden="true">%</span>',
            __('Prețul produsului recomandat, ca procent din prețul produsului principal, între 1 și 500.', 'adc-marketing'),
            'adc-offers-bundles-min-ratio'
        );
        ADC_Admin_Help::row(
            __('Preț maxim', 'adc-marketing'),
            '<input type="number" id="adc-offers-bundles-max-ratio" name="' . $name('rules_price_max_ratio') . '" min="1" max="500" step="1" value="' . esc_attr((string) ($settings['rules_price_max_ratio'] ?? 150)) . '" class="small-text" /> <span aria-hidden="true">%</span>',
            __('Dacă intervalul este completat invers, valorile sunt schimbate automat la salvare, ca regulile să aibă candidați.', 'adc-marketing'),
            'adc-offers-bundles-max-ratio'
        );
        ADC_Admin_Help::row(
            __('Fără produse reduse', 'adc-marketing'),
            '<label><input type="checkbox" id="adc-offers-bundles-exclude-sale" name="' . $name('rules_exclude_sale') . '" value="1" ' . checked(!empty($settings['rules_exclude_sale']), true, false) . ' /> ' . esc_html__('Ignoră produsele aflate în promoție', 'adc-marketing') . '</label>',
            __('Produsele cu preț redus nu sunt propuse automat, ca să nu suprapui două reduceri.', 'adc-marketing'),
            'adc-offers-bundles-exclude-sale'
        );
        ADC_Admin_Help::row(
            __('Ordine de alegere', 'adc-marketing'),
            '<select id="adc-offers-bundles-orderby" name="' . $name('rules_orderby') . '">'
                . '<option value="popularity" ' . selected($settings['rules_orderby'], 'popularity', false) . '>' . esc_html__('Cele mai vândute', 'adc-marketing') . '</option>'
                . '<option value="price_close" ' . selected($settings['rules_orderby'], 'price_close', false) . '>' . esc_html__('Preț apropiat', 'adc-marketing') . '</option>'
                . '<option value="newest" ' . selected($settings['rules_orderby'], 'newest', false) . '>' . esc_html__('Cele mai noi', 'adc-marketing') . '</option>'
                . '<option value="menu_order" ' . selected($settings['rules_orderby'], 'menu_order', false) . '>' . esc_html__('Ordinea din catalog', 'adc-marketing') . '</option>'
            . '</select>',
            __('Criteriul după care se alege produsul recomandat dintre candidații validi.', 'adc-marketing'),
            'adc-offers-bundles-orderby'
        );
        ADC_Admin_Help::row(
            __('Rezervă', 'adc-marketing'),
            '<select id="adc-offers-bundles-fallback" name="' . $name('rules_fallback') . '">'
                . '<option value="cross_sells" ' . selected($settings['rules_fallback'], 'cross_sells', false) . '>' . esc_html__('Produsele similare configurate, apoi regulile', 'adc-marketing') . '</option>'
                . '<option value="related" ' . selected($settings['rules_fallback'], 'related', false) . '>' . esc_html__('Doar produsele înrudite, apoi regulile', 'adc-marketing') . '</option>'
                . '<option value="none" ' . selected($settings['rules_fallback'], 'none', false) . '>' . esc_html__('Fără rezervă', 'adc-marketing') . '</option>'
            . '</select>',
            __('Ce se încearcă atunci când produsul ales manual nu mai este disponibil.', 'adc-marketing'),
            'adc-offers-bundles-fallback'
        );

        $excluded_lists = array(
            'rules_exclude_categories' => array(
                'adc-offers-bundles-exclude-categories',
                __('Categorii excluse', 'adc-marketing'),
                __('Categoriile ale căror produse nu pot fi recomandate automat.', 'adc-marketing'),
            ),
            'rules_exclude_tags' => array(
                'adc-offers-bundles-exclude-tags',
                __('Etichete excluse', 'adc-marketing'),
                __('Etichetele ale căror produse nu pot fi recomandate automat.', 'adc-marketing'),
            ),
            'rules_exclude_products' => array(
                'adc-offers-bundles-exclude-products',
                __('Produse excluse', 'adc-marketing'),
                __('Produsele care nu trebuie propuse niciodată ca recomandare.', 'adc-marketing'),
            ),
        );
        foreach ($excluded_lists as $key => [$id, $label, $desc]) {
            $value = is_array($settings[$key] ?? null) ? implode(', ', array_map('intval', $settings[$key])) : '';
            ADC_Admin_Help::row(
                $label,
                '<input type="text" id="' . esc_attr($id) . '" name="' . $name($key) . '" value="' . esc_attr($value) . '" class="regular-text" />',
                $desc . ' ' . __('ID-uri separate prin virgulă.', 'adc-marketing'),
                $id
            );
        }
        echo '</div>';

        echo '<hr />';
        ADC_Admin_Help::section(
            __('Pachete pe produs', 'adc-marketing'),
            __('Fiecare rând leagă un produs principal de un produs recomandat; sunt disponibile trei rânduri.', 'adc-marketing')
        );

        $rows = self::bundle_rule_rows();
        // Focusable region: keyboard users can scroll the wide table.
        echo '<div class="adc-table-wrap adc-offers-rules-wrap" role="region" tabindex="0" aria-label="' . esc_attr__('Reguli de pachete de produse', 'adc-marketing') . '">';
        echo '<table class="widefat striped"><caption class="screen-reader-text">' . esc_html__('Reguli de pachete de produse', 'adc-marketing') . '</caption>';
        echo '<thead><tr>';
        foreach (array(
            __('Produs principal', 'adc-marketing'),
            __('Produs recomandat', 'adc-marketing'),
            __('Mod', 'adc-marketing'),
            __('Variantă', 'adc-marketing'),
            __('Reducere', 'adc-marketing'),
            __('Secundar', 'adc-marketing'),
            __('Activ', 'adc-marketing'),
        ) as $heading) {
            echo '<th scope="col">' . esc_html($heading) . '</th>';
        }
        echo '</tr></thead><tbody>';
        for ($index = 0; $index < ADC_Offers_Bundles::MAX_RULES; $index++) {
            self::render_bundle_rule_row($index, $rows[$index] ?? array());
        }
        echo '</tbody></table></div>';
        echo '<p class="description">' . esc_html__('Golirea câmpului „Produs principal” șterge regula stocată pentru acel produs. Un rând gol este ignorat; un rând completat este salvat pentru produsul principal ales. Varianta „Cea mai ieftină/scumpă” este recalculată la fiecare afișare, după stoc și preț.', 'adc-marketing') . '</p>';

        $this->render_shortcodes(array(
            __('Pachetul recomandat pentru produsul afișat', 'adc-marketing') => '[adc_bundle]',
            __('A doua recomandare a unui produs ales', 'adc-marketing') => '[adc_bundle product_id="123" bundle="1"]',
        ));
    }

    /**
     * Flatten the stored bundle rules of the most recently edited products into three rows.
     *
     * @return array<int,array{main_id:int,rule:array<string,mixed>}>
     */
    private static function bundle_rule_rows(): array
    {
        if (!function_exists('get_posts')) {
            return array();
        }

        $main_ids = get_posts(array(
            'post_type' => 'product',
            'post_status' => 'publish',
            'meta_key' => ADC_Offers_Bundles::META_KEY,
            'fields' => 'ids',
            'posts_per_page' => 200,
            'orderby' => 'ID',
            'order' => 'ASC',
        ));
        if (!is_array($main_ids)) {
            return array();
        }

        $rows = array();
        foreach ($main_ids as $main_id) {
            $main_id = (int) $main_id;
            if ($main_id <= 0) {
                continue;
            }
            foreach (ADC_Offers_Bundles::get_rules($main_id) as $rule) {
                if (count($rows) >= ADC_Offers_Bundles::MAX_RULES) {
                    return $rows;
                }
                $rows[] = array('main_id' => $main_id, 'rule' => $rule);
            }
        }

        return $rows;
    }

    /**
     * One editable rule row of the bundles table.
     *
     * @param int   $index Zero-based row index.
     * @param array{main_id?:int,rule?:array<string,mixed>} $row Stored row; empty for a new slot.
     */
    private static function render_bundle_rule_row(int $index, array $row): void
    {
        $main_id = (int) ($row['main_id'] ?? 0);
        $rule = is_array($row['rule'] ?? null) ? $row['rule'] : array();
        $name = 'offers_bundles_rules[' . $index . ']';
        $id_prefix = 'adc-offers-bundle-' . $index;

        $mode = (string) ($rule['mode'] ?? 'manual');
        $pick = (string) ($rule['variation_pick'] ?? 'cheapest');
        $type = (string) ($rule['discount_type'] ?? '');
        $value = $rule['discount_value'] ?? null;
        $value = is_numeric($value) ? (string) $value : '';
        $variation_id = $rule['variation_id'] ?? null;
        $variation_id = is_numeric($variation_id) ? (string) (int) $variation_id : '';
        // A new row starts enabled so a freshly filled row is saved as active.
        $enabled = array() === $rule ? true : !empty($rule['enabled']);
        $secondary = !empty($rule['secondary']);

        echo '<tr>';
        // Remembers which product stored this row, so a cleared or moved row deletes stale meta.
        echo '<td><input type="hidden" id="' . esc_attr($id_prefix . '-original-main') . '" name="' . esc_attr($name . '[original_main_id]') . '" value="' . esc_attr((string) $main_id) . '" />'
            . self::bundle_product_field(
                $id_prefix . '-main',
                $name . '[main_id]',
                $main_id,
                __('Produsul principal al pachetului', 'adc-marketing')
            ) . '</td>';
        echo '<td>' . self::bundle_product_field(
            $id_prefix . '-extra',
            $name . '[extra_id]',
            (int) ($rule['extra_id'] ?? 0),
            __('Produsul recomandat al pachetului', 'adc-marketing')
        ) . '</td>';
        echo '<td><select id="' . esc_attr($id_prefix . '-mode') . '" name="' . esc_attr($name . '[mode]') . '" aria-label="' . esc_attr__('Modul regulii', 'adc-marketing') . '">'
            . '<option value="manual" ' . selected($mode, 'manual', false) . '>' . esc_html__('Manual', 'adc-marketing') . '</option>'
            . '<option value="auto" ' . selected($mode, 'auto', false) . '>' . esc_html__('Automat', 'adc-marketing') . '</option>'
            . '</select></td>';
        echo '<td><select id="' . esc_attr($id_prefix . '-variation') . '" name="' . esc_attr($name . '[variation_pick]') . '" aria-label="' . esc_attr__('Varianta recomandată', 'adc-marketing') . '">'
            . '<option value="cheapest" ' . selected($pick, 'cheapest', false) . '>' . esc_html__('Cea mai ieftină', 'adc-marketing') . '</option>'
            . '<option value="expensive" ' . selected($pick, 'expensive', false) . '>' . esc_html__('Cea mai scumpă', 'adc-marketing') . '</option>'
            . '<option value="specific" ' . selected($pick, 'specific', false) . '>' . esc_html__('Specifică', 'adc-marketing') . '</option>'
            . '</select> '
            . '<input type="number" id="' . esc_attr($id_prefix . '-variation-id') . '" name="' . esc_attr($name . '[variation_id]') . '" min="0" step="1" value="' . esc_attr($variation_id) . '" class="small-text" placeholder="' . esc_attr__('ID variantă', 'adc-marketing') . '" aria-label="' . esc_attr__('ID-ul variantei recomandate', 'adc-marketing') . '" />'
            . ' <span class="description">' . esc_html__('ID variantă doar pentru Specifică', 'adc-marketing') . '</span></td>';
        echo '<td><select id="' . esc_attr($id_prefix . '-discount-type') . '" name="' . esc_attr($name . '[discount_type]') . '" aria-label="' . esc_attr__('Tipul reducerii rândului', 'adc-marketing') . '">'
            . '<option value="" ' . selected($type, '', false) . '>' . esc_html__('Globală', 'adc-marketing') . '</option>'
            . '<option value="percent" ' . selected($type, 'percent', false) . '>' . esc_html__('Procentuală', 'adc-marketing') . '</option>'
            . '<option value="fixed" ' . selected($type, 'fixed', false) . '>' . esc_html__('Sumă fixă', 'adc-marketing') . '</option>'
            . '</select> <input type="number" id="' . esc_attr($id_prefix . '-discount-value') . '" name="' . esc_attr($name . '[discount_value]') . '" min="0" step="0.01" value="' . esc_attr($value) . '" class="small-text" aria-label="' . esc_attr__('Valoarea reducerii rândului', 'adc-marketing') . '" /></td>';
        echo '<td><label><input type="checkbox" id="' . esc_attr($id_prefix . '-secondary') . '" name="' . esc_attr($name . '[secondary]') . '" value="1" ' . checked($secondary, true, false) . ' /> <span class="screen-reader-text">' . esc_html__('Afișează rândul ca pachet secundar', 'adc-marketing') . '</span></label></td>';
        echo '<td><label><input type="checkbox" id="' . esc_attr($id_prefix . '-enabled') . '" name="' . esc_attr($name . '[enabled]') . '" value="1" ' . checked($enabled, true, false) . ' /> <span class="screen-reader-text">' . esc_html__('Activează rândul', 'adc-marketing') . '</span></label></td>';
        echo '</tr>';
    }

    /**
     * WooCommerce product search control used by the rule rows.
     *
     * @param string $id         Unique control id.
     * @param string $name       Field name, e.g. offers_bundles_rules[0][main_id].
     * @param int    $product_id Currently selected product id.
     * @param string $label      Accessible description of the field.
     */
    private static function bundle_product_field(string $id, string $name, int $product_id, string $label): string
    {
        $html = '<select id="' . esc_attr($id) . '" name="' . esc_attr($name) . '" class="wc-product-search" data-action="woocommerce_json_search_products" data-allow_clear="true" data-placeholder="' . esc_attr__('Caută un produs…', 'adc-marketing') . '" aria-label="' . esc_attr($label) . '">';

        if ($product_id > 0) {
            $title = function_exists('get_the_title') ? trim((string) get_the_title($product_id)) : '';
            // Fall back to the raw id so a deleted product still shows something usable.
            $title = '' !== $title ? $title : '#' . $product_id;
            $html .= '<option value="' . esc_attr((string) $product_id) . '" selected="selected">' . esc_html($title) . '</option>';
        }

        return $html . '</select>';
    }

    /**
     * Collapsed shortcode help of one view, with a copy button per example.
     *
     * @param array<string,string> $examples Description => shortcode.
     * @param string               $hint     Short text next to the summary.
     * @param string               $note     Optional sentence after the list.
     */
    private function render_shortcodes(array $examples, string $hint = '', string $note = ''): void
    {
        ADC_Admin_Help::advanced_start(__('Shortcode-uri', 'adc-marketing'), $hint);

        echo '<dl class="adc-help-options">';
        foreach ($examples as $label => $shortcode) {
            echo '<dt>' . esc_html($label) . '</dt><dd><code>' . esc_html($shortcode) . '</code> ';
            echo '<button type="button" class="button adc-copy-btn" data-adc-copy="' . esc_attr($shortcode) . '" aria-label="' . esc_attr(sprintf(__('Copiază shortcode-ul: %s', 'adc-marketing'), $shortcode)) . '">' . esc_html__('Copiază', 'adc-marketing') . '</button></dd>';
        }
        echo '</dl>';

        if ('' !== $note) {
            echo '<p class="description">' . esc_html($note) . '</p>';
        }

        ADC_Admin_Help::advanced_end();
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
        $dropped_rules = 0;

        // Which offers view submitted the form; '' means a legacy/full form (no
        // local navigation), which keeps the original write-everything behaviour.
        $view = isset($post['_adc_view']) && is_scalar($post['_adc_view'])
            ? sanitize_key((string) $post['_adc_view'])
            : '';

        $quantity = $post[ADC_Offers_Module::QUANTITY_GROUP] ?? null;
        if (is_array($quantity)) {
            $input = array();
            if ('' === $view || array_key_exists('enabled', $quantity)) {
                $input['enabled'] = !empty($quantity['enabled']);
            }
            self::copy_scalar($quantity, $input, 'min_qty');
            self::copy_scalar($quantity, $input, 'discount_percent');
            ADC_Settings::update(ADC_Offers_Module::QUANTITY_GROUP, $input);
            $saved = true;
        }

        $mass = $post[ADC_Offers_Module::MASS_GROUP] ?? null;
        if (is_array($mass)) {
            $input = array();

            // The campaign checkboxes are spread over its sections: `enabled` is in
            // the offer header, `show_savings_row` in Reducere și perioadă, the two
            // notice toggles in Mesaje și etichetă. Key presence cannot decide whether a view's
            // checkboxes were rendered — an unchecked box is simply absent from
            // $_POST — so each view's rendered form is detected by its sentinel
            // field (`type` for Campanie, `cart_notice_text` for Mesaje).
            $campaign_form = '' === $view || ('campaign' === $view && array_key_exists('type', $mass));
            $messages_form = '' === $view || ('messages' === $view && array_key_exists('cart_notice_text', $mass));

            // The engine switch sits in the offer header, so it is posted on every
            // campaign section and carries an explicit 0/1 (hidden companion).
            // When a view is off, only this flag is written and the stored
            // values survive through the scalars copied below.
            if ('' === $view || array_key_exists('enabled', $mass)) {
                $input['enabled'] = !empty($mass['enabled']);
            }
            if ($campaign_form) {
                $input['show_savings_row'] = !empty($mass['show_savings_row']);
            }
            if ($messages_form) {
                $input['cart_notice_enabled'] = !empty($mass['cart_notice_enabled']);
                $input['product_notice_enabled'] = !empty($mass['product_notice_enabled']);
            }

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

        $bundles = class_exists('ADC_Offers_Bundles') ? ($post[ADC_Offers_Bundles::GROUP] ?? null) : null;
        if (class_exists('ADC_Offers_Bundles') && is_array($bundles)) {
            $input = array();

            // Same rule as the campaign: the bundles form exists only while the
            // engine is on, so `discount_type` is the sentinel of a rendered form.
            // Without it (quick toggle off/on) only `enabled` is written, and the
            // stored options survive. With it, an unchecked box is stored as false.
            $bundles_form = '' === $view || ('bundles' === $view && array_key_exists('discount_type', $bundles));

            if ('' === $view || array_key_exists('enabled', $bundles)) {
                $input['enabled'] = !empty($bundles['enabled']);
            }
            if ($bundles_form) {
                foreach (array('show_secondary', 'show_savings', 'rules_same_category', 'rules_exclude_sale') as $flag) {
                    $input[$flag] = !empty($bundles[$flag]);
                }
            }

            $scalars = array(
                'discount_type',
                'discount_value',
                'placement',
                'max_qty',
                'added_notice',
                'cart_notice',
                'rules_source',
                'rules_price_min_ratio',
                'rules_price_max_ratio',
                'rules_orderby',
                'rules_fallback',
            );
            foreach ($scalars as $key) {
                self::copy_scalar($bundles, $input, $key);
            }
            foreach (array('rules_exclude_categories', 'rules_exclude_tags', 'rules_exclude_products') as $key) {
                if (!$bundles_form) {
                    continue;
                }
                $raw = $bundles[$key] ?? '';
                $input[$key] = is_scalar($raw)
                    ? self::id_list((string) $raw)
                    : array();
            }
            ADC_Settings::update(ADC_Offers_Bundles::GROUP, $input);
            $saved = true;
        }

        $posted_rules = $post['offers_bundles_rules'] ?? null;
        if (class_exists('ADC_Offers_Bundles') && is_array($posted_rules)) {
            $grouped = array();
            $submitted = 0;
            $original_mains = array();
            $submitted_mains = array();
            foreach ($posted_rules as $raw_row) {
                if (!is_array($raw_row)) {
                    continue;
                }
                $original_main_id = isset($raw_row['original_main_id']) && is_scalar($raw_row['original_main_id'])
                    ? absint($raw_row['original_main_id'])
                    : 0;
                if ($original_main_id > 0) {
                    $original_mains[$original_main_id] = true;
                }
                // The bookkeeping field is not part of the stored rule payload.
                unset($raw_row['original_main_id']);
                $main_id = isset($raw_row['main_id']) && is_scalar($raw_row['main_id']) ? absint($raw_row['main_id']) : 0;
                if ($main_id <= 0) {
                    // An empty row is a no-op, not a rejection.
                    continue;
                }
                $submitted++;
                $submitted_mains[$main_id] = true;
                $grouped[$main_id][] = $raw_row;
            }

            $persisted = 0;
            foreach ($grouped as $main_id => $rows) {
                $clean = ADC_Offers_Bundles::sanitize_bundles($rows, (int) $main_id);
                if (array() === $clean) {
                    delete_post_meta((int) $main_id, ADC_Offers_Bundles::META_KEY);
                    continue;
                }
                update_post_meta((int) $main_id, ADC_Offers_Bundles::META_KEY, $clean);
                $persisted += count($clean);
            }

            // A row cleared or moved away leaves no rule behind, unless another row still uses that product.
            foreach (array_keys($original_mains) as $original_main_id) {
                if (isset($submitted_mains[$original_main_id])) {
                    continue;
                }
                delete_post_meta((int) $original_main_id, ADC_Offers_Bundles::META_KEY);
            }

            $dropped_rules = max(0, $submitted - $persisted);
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
            ...($dropped_rules > 0 ? array(
                array(
                    'type' => 'warning',
                    'message' => sprintf(
                        /* translators: %d: number of bundle rules that were not saved. */
                        _n('%d regulă de pachet nu a fost salvată: lipsește un produs valid, produsul este deja folosit sau rândul este incomplet.', '%d reguli de pachet nu au fost salvate: lipsește un produs valid, produsul este deja folosit sau rândul este incomplet.', $dropped_rules, 'adc-marketing'),
                        $dropped_rules
                    ),
                ),
            ) : array()),
        );
    }

    /**
     * Comma or space separated list of ids, unique and without empty entries.
     *
     * @param string $raw Raw form value.
     * @return int[]
     */
    private static function id_list(string $raw): array
    {
        $parts = preg_split('/[,\s]+/', $raw);
        if (!is_array($parts)) {
            return array();
        }

        return array_values(array_unique(array_filter(array_map('absint', $parts))));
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
