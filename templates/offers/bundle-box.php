<?php
/**
 * Product-page bundle box ("Pachet recomandat").
 *
 * Override-ready: copy to {theme}/adc-marketing/offers/bundle-box.php.
 * The `+` and `=` glyphs are decorative; a visually hidden sentence describes the offer.
 *
 * @package ADC_Marketing
 *
 * @var array<string,mixed> $bundle        Resolved row (main_id, extra_id, extra_variation_id, secondary, discount_type, discount_value).
 * @var array<string,mixed> $settings      Feature settings.
 * @var WC_Product          $main          Main product.
 * @var WC_Product          $extra         Recommended product or variation.
 * @var float               $main_price    Main display price.
 * @var float               $extra_price   Recommended display price.
 * @var float               $total         Pair total (main + recommended).
 * @var float               $total_after   Pair total after the discount.
 * @var float               $discount      Discount amount for one pair.
 * @var string              $badge         Discount badge, e.g. `-5%`.
 * @var string              $percent_label Discount label, e.g. `5%`.
 * @var bool                $is_variable   Main product is variable (CTA waits for a variation).
 * @var array               $variation_map Variation id => display data for the frontend sync.
 * @var bool                $secondary     This is the compact secondary row.
 * @var int                 $qty           Units added by one click.
 * @var string              $form_action   admin-post.php URL.
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

if (!isset($main) || !isset($extra) || !($main instanceof WC_Product) || !($extra instanceof WC_Product)) {
    return;
}

$bundle        = isset($bundle) && is_array($bundle) ? $bundle : array();
$settings      = isset($settings) && is_array($settings) ? $settings : array();
$variation_map = isset($variation_map) && is_array($variation_map) ? $variation_map : array();

$is_secondary = !empty($secondary);
$is_variable  = !empty($is_variable);
$show_savings = !array_key_exists('show_savings', $settings) || !empty($settings['show_savings']);

$main_id        = (int) $main->get_id();
$extra_parent   = (int) ($bundle['extra_id'] ?? 0);
$extra_var_id   = (int) ($bundle['extra_variation_id'] ?? 0);
if ($extra_parent <= 0) {
    $extra_parent = (int) ($extra->get_parent_id() ?: $extra->get_id());
}
if ($extra_var_id <= 0 && $extra->is_type('variation')) {
    $extra_var_id = (int) $extra->get_id();
}

$qty          = isset($qty) ? max(1, min(5, (int) $qty)) : 1;
$form_action  = isset($form_action) && '' !== (string) $form_action ? (string) $form_action : admin_url('admin-post.php');
$total        = isset($total) ? (float) $total : (float) wc_get_price_to_display($main) + (float) wc_get_price_to_display($extra);
$total_after  = isset($total_after) ? (float) $total_after : $total;
$discount     = isset($discount) ? (float) $discount : max(0.0, $total - $total_after);
$percent_lbl  = isset($percent_label) ? (string) $percent_label : '';
$badge        = isset($badge) ? (string) $badge : '-' . $percent_lbl;

$title_id  = 'adc-bundle-title-' . $main_id . '-' . ($is_secondary ? '1' : '0');
$eyebrow   = $is_secondary
    ? __('A doua recomandare', 'adc-marketing')
    : __('Pachet recomandat', 'adc-marketing');
$cta_label = $is_secondary
    ? __('Adaugă și acesta', 'adc-marketing')
    : __('Adaugă ambele în coș', 'adc-marketing');
$saving_lbl = __('Economisești', 'adc-marketing');

$main_name  = (string) $main->get_name();
$extra_name = (string) $extra->get_name();
if ($extra->is_type('variation') && function_exists('wc_get_formatted_variation')) {
    $attributes = wp_strip_all_tags((string) wc_get_formatted_variation($extra, true, false, false));
    if ('' !== trim($attributes)) {
        $extra_name .= ' (' . $attributes . ')';
    }
}
// The secondary row repeats the same main product: keep a short label instead of the full title.
$main_label = $is_secondary ? wp_trim_words($main_name, 4, '…') : $main_name;

$main_price_html = $is_variable
    ? sprintf(
        /* translators: %s: main product display price. */
        __('de la %s', 'adc-marketing'),
        wc_price((float) wc_get_price_to_display($main))
    )
    : wc_price((float) ($main_price ?? wc_get_price_to_display($main)));

$total_html = wc_price($total);
$now_html   = wc_price($total_after);
$save_html  = wc_price($discount);

// Plain-text forms for the visually hidden sentence (entities decoded, spaces normalised).
$total_text    = html_entity_decode(wp_strip_all_tags($total_html), ENT_QUOTES, 'UTF-8');
$discount_text = '' !== $percent_lbl
    ? $percent_lbl
    : html_entity_decode(wp_strip_all_tags($save_html), ENT_QUOTES, 'UTF-8');

$main_thumb  = $main->get_image('woocommerce_thumbnail');
$extra_thumb = $extra->get_image('woocommerce_thumbnail');

$bundle_classes = 'adc-bundle' . ($is_secondary ? ' adc-bundle--secondary' : '');
?>
<section class="<?php echo esc_attr($bundle_classes); ?>"
        data-adc-bundle
        data-main-variable="<?php echo $is_variable ? '1' : '0'; ?>"
        data-adc-variations="<?php echo esc_attr((string) wp_json_encode($variation_map)); ?>"
        aria-labelledby="<?php echo esc_attr($title_id); ?>">
    <h2 id="<?php echo esc_attr($title_id); ?>" class="screen-reader-text"><?php echo esc_html($eyebrow); ?></h2>
    <p class="adc-bundle__eyebrow"><?php echo esc_html($eyebrow); ?></p>

    <div class="adc-bundle__items">
        <figure class="adc-bundle__item adc-bundle__item--main">
            <span class="adc-bundle__thumb" data-adc-thumb><?php echo wp_kses_post($main_thumb); ?></span>
            <figcaption class="adc-bundle__caption">
                <span class="adc-bundle__name"><?php echo esc_html($main_label); ?></span>
                <?php if (!$is_secondary) : ?>
                    <span class="adc-bundle__price"><?php echo wp_kses_post($main_price_html); ?></span>
                <?php endif; ?>
            </figcaption>
        </figure>

        <span class="adc-bundle__op" aria-hidden="true">+</span>

        <figure class="adc-bundle__item adc-bundle__item--extra">
            <span class="adc-bundle__thumb"><?php echo wp_kses_post($extra_thumb); ?></span>
            <figcaption class="adc-bundle__caption">
                <span class="adc-bundle__name"><?php echo esc_html($extra_name); ?></span>
                <?php if (!$is_secondary) : ?>
                    <span class="adc-bundle__price"><?php echo wp_kses_post(wc_price((float) ($extra_price ?? wc_get_price_to_display($extra)))); ?></span>
                <?php endif; ?>
            </figcaption>
        </figure>
    </div>

    <p class="adc-bundle__math" data-adc-math<?php if ($is_variable) : ?> hidden<?php endif; ?>>
        <s class="adc-bundle__was" data-adc-total-was><?php echo wp_kses_post($total_html); ?></s>
        <span class="adc-bundle__eq" aria-hidden="true">=</span>
        <strong class="adc-bundle__now" data-adc-total-now><?php echo wp_kses_post($now_html); ?></strong>
        <span class="adc-bundle__badge"><?php echo esc_html($badge); ?></span>
    </p>

    <?php if ($show_savings) : ?>
        <p class="adc-bundle__saving"
           data-adc-save
           data-adc-save-label="<?php echo esc_attr($saving_lbl); ?>"<?php if ($is_variable) : ?> hidden<?php endif; ?>>
            <?php echo esc_html($saving_lbl . ' '); ?><?php echo wp_kses_post($save_html); ?>
        </p>
    <?php endif; ?>

    <?php if ($is_variable) : ?>
        <p class="adc-bundle__hint" data-adc-hint><?php esc_html_e('Alege o variantă pentru a vedea prețul pachetului.', 'adc-marketing'); ?></p>
    <?php endif; ?>

    <form class="adc-bundle__form" method="post" action="<?php echo esc_url($form_action); ?>">
        <input type="hidden" name="action" value="adc_bundle_add" />
        <input type="hidden" name="main_id" value="<?php echo esc_attr((string) $main_id); ?>" />
        <input type="hidden" name="variation_id" value="0" />
        <input type="hidden" name="extra_id" value="<?php echo esc_attr((string) $extra_parent); ?>" />
        <input type="hidden" name="extra_variation_id" value="<?php echo esc_attr((string) $extra_var_id); ?>" />
        <input type="hidden" name="qty" value="<?php echo esc_attr((string) $qty); ?>" />
        <button type="submit" class="button alt adc-bundle__cta" data-adc-cta<?php if ($is_variable) : ?> disabled="disabled"<?php endif; ?>>
            <?php echo esc_html($cta_label); ?>
        </button>
    </form>

    <p class="adc-bundle__note"><?php esc_html_e('Reducerea se aplică automat în coș.', 'adc-marketing'); ?></p>

    <span class="screen-reader-text">
        <?php
        printf(
            /* translators: 1: main product name, 2: recommended product name, 3: pair total, 4: discount. */
            esc_html__('Pachet: %1$s plus %2$s, preț total %3$s, cu reducere %4$s.', 'adc-marketing'),
            esc_html($main_name),
            esc_html($extra_name),
            esc_html($total_text),
            esc_html($discount_text)
        );
        ?>
    </span>
</section>
