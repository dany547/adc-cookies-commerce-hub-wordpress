<?php
/**
 * Standalone regression test: the GTM head snippet must load gtm.js with the
 * configured dataLayer name (`&l=<name>`).
 *
 * The snippet built `dl = l !== "dataLayer" ? "&l=" + l : ""` and never used
 * it, so a custom dataLayer name was silently ignored and GTM started with its
 * default `dataLayer` while the plugin pushed elsewhere.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

interface ADC_Module_Interface
{
}

$GLOBALS['adc_test_settings'] = array();

function add_action(...$args): void
{
}

function add_filter(...$args): void
{
}

function sanitize_text_field(string $value): string
{
    return $value;
}

function sanitize_key(string $value): string
{
    return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)) ?? '';
}

function esc_url_raw(string $value): string
{
    return $value;
}

function wp_http_validate_url(string $value): bool
{
    return true;
}

function wp_json_encode($value, int $flags = 0): string|false
{
    return json_encode($value, $flags);
}

function wp_print_inline_script_tag(string $js): void
{
    echo '<script>' . $js . '</script>';
}

function esc_url(string $value): string
{
    return $value;
}

function is_user_logged_in(): bool
{
    return false;
}

function current_user_can(string $capability): bool
{
    return false;
}

function esc_attr__(string $value, string $domain): string
{
    return $value;
}

function __(string $value, string $domain): string
{
    return $value;
}

final class ADC_Settings
{
    public static function get(string $group, string $key, $default = null)
    {
        $bucket = $GLOBALS['adc_test_settings'][$group] ?? array();

        return array_key_exists($key, $bucket) ? $bucket[$key] : $default;
    }
}

require __DIR__ . '/../includes/tracking/class-adc-gtm.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$GLOBALS['adc_test_settings'] = array(
    'gtm' => array(
        'web_enabled'    => true,
        'container_id'   => 'GTM-ABC123',
        'mode'           => ADC_Gtm::MODE_ALWAYS,
        'datalayer_name' => 'adcLayer',
    ),
);

ob_start();
ADC_Gtm::print_snippet();
// wp_json_encode escapes slashes (\/): normalise before matching the URL.
$snippet = str_replace('\\/', '/', (string) ob_get_clean());

check('' !== $snippet, 'always mode prints the head snippet');
check(
    str_contains($snippet, 'dl=l!=="dataLayer"?"&l="+l:""'),
    'snippet still computes the dataLayer query suffix'
);
check(
    str_contains($snippet, 'j.src="https://www.googletagmanager.com/gtm.js?id=GTM-ABC123"+dl;'),
    'j.src appends the dataLayer suffix (regression: dl was built but never used)'
);
check(!str_contains($snippet, ';j.src="https://www.googletagmanager.com/gtm.js?id=GTM-ABC123";'), 'the bare src without dl is gone');
check(str_contains($snippet, '"adcLayer"'), 'the configured dataLayer name is still passed to the loader');

// Default name: dl resolves to '' at runtime, so the URL must stay untouched.
$GLOBALS['adc_test_settings']['gtm']['datalayer_name'] = 'dataLayer';
ob_start();
ADC_Gtm::print_snippet();
$default_snippet = str_replace('\\/', '/', (string) ob_get_clean());
check(str_contains($default_snippet, '+dl;'), 'default dataLayer name keeps the same (runtime-empty) suffix');

echo "OK gtm-datalayer-name-test\n";
