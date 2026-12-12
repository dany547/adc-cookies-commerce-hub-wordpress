<?php
/**
 * Front-end configuration bootstrap (window.adcConfig).
 *
 * The base payload is cache-safe: identical HTML for all visitors (no nonces,
 * no user-specific data). Modules extend it via the `adc_frontend_config` filter.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Builds and attaches window.adcConfig.
 */
final class ADC_Frontend_Config
{
    /**
     * Source-less handle that carries the single inline config.
     */
    private const HANDLE = 'adc-frontend-config';

    /**
     * Whether the inline config was already added to the shared handle.
     */
    private static bool $printed = false;

    /**
     * Build the base configuration and apply the adc_frontend_config filter.
     *
     * @return array
     */
    public static function build(): array
    {
        $base = array(
            'version' => defined('ADC_MARKETING_VERSION') ? (string) ADC_MARKETING_VERSION : '',
            'restUrl' => esc_url_raw(rest_url('adc/v1/')),
            'locale'   => get_locale(),
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'RON',
        );

        $filtered = apply_filters('adc_frontend_config', $base);

        return is_array($filtered) ? $filtered : $base;
    }

    /**
     * Make a script depend on the shared `window.adcConfig` handle. Idempotent.
     *
     * The config is printed once, and WordPress prints a dependency before its
     * dependents (hoisting it to the head when a head script needs it).
     *
     * @param string $script_handle Registered WP script handle.
     */
    public static function attach(string $script_handle): void
    {
        if (!self::ensure_config_handle()) {
            return;
        }

        // Not registered yet: the config is already queued, and a later call
        // can still add the dependency.
        if (!wp_script_is($script_handle, 'registered')) {
            return;
        }

        $script = wp_scripts()->registered[$script_handle] ?? null;
        if (null !== $script && !in_array(self::HANDLE, $script->deps, true)) {
            $script->deps[] = self::HANDLE;
        }
    }

    /**
     * Register, fill and enqueue the shared config handle.
     *
     * @return bool False when the config could not be encoded.
     */
    private static function ensure_config_handle(): bool
    {
        if (self::$printed) {
            return true;
        }

        $json = wp_json_encode(self::build(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
        if (!is_string($json) || '' === $json) {
            return false;
        }

        $version = defined('ADC_MARKETING_VERSION') ? (string) ADC_MARKETING_VERSION : null;
        wp_register_script(self::HANDLE, '', array(), $version, true);
        wp_add_inline_script(self::HANDLE, 'window.adcConfig = ' . $json . ';', 'after');
        wp_enqueue_script(self::HANDLE);
        self::$printed = true;

        return true;
    }
}
