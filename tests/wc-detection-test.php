<?php
/**
 * Offline regression test for WooCommerce detection (F4).
 *
 * adc_marketing_check_woocommerce() must detect WooCommerce both in the
 * regular active_plugins list and network-wide on multisite (same model as
 * ADC_Conflict_Detector::active_plugin_files()), without fatals on unexpected
 * option shapes.
 *
 * Usage: php tests/wc-detection-test.php
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

$GLOBALS['adc_test_active_plugins'] = array();
$GLOBALS['adc_test_network_plugins'] = array();
$GLOBALS['adc_test_multisite'] = false;

function plugin_dir_path(string $file): string { return dirname($file) . '/'; }
function plugin_dir_url(string $file): string { return 'https://example.test/wp-content/plugins/adc-marketing/'; }
function plugin_basename(string $file): string { return 'adc-marketing/' . basename($file); }
function add_action(...$args): bool { return true; }
function register_activation_hook(...$args): void {}
function register_deactivation_hook(...$args): void {}
function apply_filters(string $hook, mixed $value, mixed ...$args): mixed { return $value; }
function is_multisite(): bool { return (bool) $GLOBALS['adc_test_multisite']; }
function get_option(string $name, mixed $default = false): mixed
{
    return 'active_plugins' === $name ? $GLOBALS['adc_test_active_plugins'] : $default;
}
function get_site_option(string $name, mixed $default = false): mixed
{
    return 'active_sitewide_plugins' === $name ? $GLOBALS['adc_test_network_plugins'] : $default;
}

require __DIR__ . '/../adc-marketing.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function world(mixed $active, mixed $network = array(), bool $multisite = false): void
{
    $GLOBALS['adc_test_active_plugins'] = $active;
    $GLOBALS['adc_test_network_plugins'] = $network;
    $GLOBALS['adc_test_multisite'] = $multisite;
}

// Single site: regular activation.
world(array('woocommerce/woocommerce.php'));
check(true === adc_marketing_check_woocommerce(), 'single site: active_plugins WooCommerce detected');

world(array('other/other.php'));
check(false === adc_marketing_check_woocommerce(), 'single site: other plugin only not detected');

world(array());
check(false === adc_marketing_check_woocommerce(), 'single site: empty plugins not detected');

// Network-wide array is ignored on non-multisite installs.
world(array(), array('woocommerce/woocommerce.php' => 1700000000), false);
check(false === adc_marketing_check_woocommerce(), 'single site: network option ignored');

// Multisite: network-wide activation counts as active.
world(array(), array('woocommerce/woocommerce.php' => 1700000000), true);
check(true === adc_marketing_check_woocommerce(), 'multisite: network-active WooCommerce detected');

world(array(), array('other/other.php' => 1700000000), true);
check(false === adc_marketing_check_woocommerce(), 'multisite: other network plugin not detected');

world(array('woocommerce/woocommerce.php'), array(), true);
check(true === adc_marketing_check_woocommerce(), 'multisite: site-active WooCommerce detected');

world(array('other/other.php'), array('woocommerce/woocommerce.php' => 1700000000), true);
check(true === adc_marketing_check_woocommerce(), 'multisite: network-active WooCommerce detected alongside site plugins');

// Unexpected option shapes never fatal or false-positive.
world(false, false, false);
check(false === adc_marketing_check_woocommerce(), 'non-array active_plugins treated as empty');

world(false, false, true);
check(false === adc_marketing_check_woocommerce(), 'non-array active_plugins + network option treated as empty');

world(array(), 'not-an-array', true);
check(false === adc_marketing_check_woocommerce(), 'non-array network option treated as empty');

echo "PASS: WooCommerce detection (single site + multisite network-wide)\n";
exit(0);
