<?php
/**
 * Feed module bootstrap and settings registration.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/** Bootstraps the WooCommerce-dependent feed foundation. */
final class ADC_Feed_Module implements ADC_Module_Interface
{
    /** Action Scheduler group reserved for feed generation jobs. */
    public const AS_GROUP = 'adc-feeds';

    /** WP-Cron hook that refreshes the cached storage probe result once a day. */
    public const STORAGE_PROBE_HOOK = 'adc_feed_storage_probe';

    /** Determine whether WooCommerce has loaded. */
    public static function woocommerce_active(): bool
    {
        return class_exists('WooCommerce');
    }

    /**
     * Report XML runtime, storage writeability, and the cached informational HTTP probe status.
     *
     * The HTTP probe itself never runs here: this method is called on every render of the
     * Logs and Feeds tabs, so it only reads the transient written by the daily cron job.
     */
    public static function requirements(): array
    {
        // Passive checks only: rendering a tab must never create or write the storage directory.
        $directory = class_exists('ADC_Feed_Store') ? ADC_Feed_Store::inspect_storage_directory() : '';
        $storage_path = class_exists('ADC_Feed_Store') ? ADC_Feed_Store::storage_directory() : '';
        $storage_exists = '' !== $storage_path && is_dir($storage_path);
        $storage_ready = '' !== $directory;
        // Existing, writable directory that inspection rejected: the guard file is missing or invalid.
        $storage_guard_invalid = !$storage_ready && $storage_exists && is_writable($storage_path);
        $storage_preparable = !$storage_ready && !$storage_exists && class_exists('ADC_Feed_Store') && ADC_Feed_Store::storage_can_be_prepared();
        // Not prepared yet is neutral (ok): the cron probe or the first generation creates it.
        // An existing directory with a missing or invalid index.php is blocking: prepare never overwrites it.
        $storage_label = match (true) {
            $storage_ready => __('Directorul persistent adc-feeds poate fi scris.', 'adc-marketing'),
            $storage_preparable => __('Directorul persistent adc-feeds nu este încă pregătit. Va fi creat automat la verificarea zilnică sau la prima generare.', 'adc-marketing'),
            $storage_guard_invalid => __('Directorul adc-feeds există, dar fișierul de gardă index.php lipsește sau nu începe cu <?php. Generarea nu poate scrie fișiere acolo; verifică sau șterge manual index.php.', 'adc-marketing'),
            default => __('Directorul persistent adc-feeds nu poate fi creat sau scris. Verifică permisiunile directorului de uploads.', 'adc-marketing'),
        };
        $probe = class_exists('ADC_Feed_Store')
            ? self::cached_storage_probe()
            : array('status' => 'storage_unavailable', 'ok' => false, 'warning' => true, 'exposed' => false);

        $probe_label = match ($probe['status'] ?? '') {
            'storage_exposed' => __('Verificare informativă: testul HTTP a returnat tokenul; protecția snapshot-urilor nu este confirmată.', 'adc-marketing'),
            'storage_guard_executed' => __('Verificare informativă: testul HTTP nu a returnat tokenul; protecția nu este confirmată complet.', 'adc-marketing'),
            'storage_probe_unavailable' => __('Verificare informativă, neconfirmată: testul HTTP nu a putut fi finalizat.', 'adc-marketing'),
            default => __('Verificare informativă, neconfirmată: testul HTTP nu este disponibil.', 'adc-marketing'),
        };

        $wc_version = defined('WC_VERSION') ? (string) WC_VERSION : '';
        if ('' === $wc_version && isset($GLOBALS['woocommerce']) && is_object($GLOBALS['woocommerce'])) {
            $wc_version = (string) ($GLOBALS['woocommerce']->version ?? '');
        }

        return array(
            array('code' => 'woocommerce_active', 'label' => __('WooCommerce este activ.', 'adc-marketing'), 'ok' => self::woocommerce_active()),
            array('code' => 'woocommerce_version', 'label' => __('WooCommerce 9.5 sau o versiune mai nouă este disponibil.', 'adc-marketing'), 'ok' => '' !== $wc_version && version_compare($wc_version, '9.5', '>=')),
            array('code' => 'xmlreader', 'label' => __('Extensia PHP XMLReader este disponibilă.', 'adc-marketing'), 'ok' => class_exists('XMLReader')), 
            array('code' => 'xmlwriter', 'label' => __('Extensia PHP XMLWriter este disponibilă.', 'adc-marketing'), 'ok' => class_exists('XMLWriter')),
            array('code' => 'storage_writable', 'label' => $storage_label, 'ok' => $storage_ready || $storage_preparable),
            array(
                'code' => 'storage_autotest',
                'status' => (string) ($probe['status'] ?? 'storage_probe_unavailable'),
                'label' => $probe_label,
                'ok' => true,
                'warning' => (bool) ($probe['warning'] ?? false),
            ),
        );
    }

    /** Register feed hooks only when WooCommerce is available. */
    public static function boot(): void
    {
        if (!self::woocommerce_active()) {
            return;
        }

        add_action('adc_register_settings', array(self::class, 'register_settings'));
        add_action('plugins_loaded', array(ADC_Feed_Schema::class, 'maybe_upgrade'), 25);
        if (class_exists('ADC_Feed_Catalog')) {
            ADC_Feed_Catalog::boot();
        }
        ADC_Feed_Scheduler::boot();
        if (class_exists('ADC_Feed_Rest')) {
            ADC_Feed_Rest::boot();
        }
        ADC_Feed_Delivery::boot();
        add_action(self::STORAGE_PROBE_HOOK, array(ADC_Feed_Store::class, 'refresh_storage_probe'));
        self::schedule_storage_probe();
    }

    /**
     * Read the cached storage probe result; when missing or expired, report it as unverified.
     *
     * @return array{status:string,ok:bool,warning:bool,exposed:bool,checked_at?:int}
     */
    private static function cached_storage_probe(): array
    {
        $cached = function_exists('get_transient') ? get_transient(ADC_Feed_Store::STORAGE_PROBE_TRANSIENT) : false;
        if (!is_array($cached) || !is_string($cached['status'] ?? null)) {
            return array('status' => 'storage_probe_unavailable', 'ok' => true, 'warning' => true, 'exposed' => false);
        }

        return $cached;
    }

    /** Schedule the daily storage probe once; idempotent across requests. */
    private static function schedule_storage_probe(): void
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_event')) {
            return;
        }
        if (false === wp_next_scheduled(self::STORAGE_PROBE_HOOK)) {
            // First run a minute from now so the probe does not compete with the activation request.
            wp_schedule_event(time() + 60, 'daily', self::STORAGE_PROBE_HOOK);
        }
    }

    /** Register the opt-in feed settings group. */
    public static function register_settings(): void
    {
        ADC_Settings::register_group(
            'feeds',
            array(
                'enabled'    => false,
                'chunk_size' => 200,
            ),
            array(self::class, 'sanitize_settings')
        );
    }

    /**
     * Sanitize the complete settings group.
     *
     * @param array<string,mixed> $input Raw group values.
     * @param array<string,mixed> $current Current complete values.
     * @return array{enabled:bool,chunk_size:int}
     */
    public static function sanitize_settings(array $input, array $current): array
    {
        $merged = array_merge(
            array('enabled' => false, 'chunk_size' => 200),
            $current,
            $input
        );
        $enabled = in_array($merged['enabled'], array(true, 1, '1', 'yes', 'on'), true);
        $chunk_size = filter_var($merged['chunk_size'], FILTER_VALIDATE_INT);
        $chunk_size = false === $chunk_size ? 200 : max(100, min(500, $chunk_size));

        return array(
            'enabled'    => $enabled,
            'chunk_size' => $chunk_size,
        );
    }
}
