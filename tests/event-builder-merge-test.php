<?php
/**
 * Standalone regression test: order billing data wins over session data.
 *
 * ADC_User_Data::merge($other) lets `$other` win, so `$order_user->merge(
 * $session_user)` made the visitor session override the order's billing data —
 * the opposite of docs/ARCHITECTURE.md §3.4.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

$GLOBALS['adc_test_settings'] = array();

function sanitize_key(string $value): string
{
    return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)) ?? '';
}

function taxonomy_exists(string $taxonomy): bool
{
    return false;
}

function apply_filters(string $hook, $value, ...$args)
{
    return $value;
}

function wc_get_price_decimals(): int
{
    return 2;
}

function wc_get_checkout_url(): string
{
    return 'https://exemplu.ro/finalizare-comanda/';
}

function get_woocommerce_currency(): string
{
    return 'RON';
}

final class ADC_Settings
{
    public static function get(string $group, string $key, $default = null)
    {
        $bucket = $GLOBALS['adc_test_settings'][$group] ?? array();

        return array_key_exists($key, $bucket) ? $bucket[$key] : $default;
    }
}

final class ADC_Consent_State
{
    public string $cid = 'cid-test';

    public function allows(string $need): bool
    {
        return true;
    }

    public function to_array(): array
    {
        return array('marketing' => true);
    }
}

final class ADC_Consent
{
    public static function for_order($order): ?ADC_Consent_State
    {
        return new ADC_Consent_State();
    }
}

final class ADC_Advanced_Matching
{
    /** Order (billing) data — must win. */
    public static function from_order($order): ADC_User_Data
    {
        return new ADC_User_Data(em: str_repeat('a', 64), fn: str_repeat('b', 64));
    }

    /** Session data — fills the gaps only. */
    public static function from_session(): ?ADC_User_Data
    {
        return new ADC_User_Data(em: str_repeat('c', 64), ph: str_repeat('d', 64));
    }
}

class WC_Order
{
    public function get_id(): int
    {
        return 991;
    }

    public function get_currency(): string
    {
        return 'RON';
    }

    public function get_items(): array
    {
        return array();
    }

    public function get_coupon_codes(): array
    {
        return array();
    }

    public function get_total(): float
    {
        return 0.0;
    }

    public function get_total_tax(): float
    {
        return 0.0;
    }

    public function get_shipping_total(): float
    {
        return 0.0;
    }

    public function get_meta(string $key, bool $single = true)
    {
        return '';
    }

    public function get_checkout_order_received_url(): string
    {
        return 'https://exemplu.ro/comanda-primita/?key=secret';
    }
}

require __DIR__ . '/../includes/core/class-adc-event-id.php';
require __DIR__ . '/../includes/core/class-adc-user-data.php';
require __DIR__ . '/../includes/core/class-adc-event.php';
require __DIR__ . '/../includes/tracking/class-adc-event-builder.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$event = ADC_Event_Builder::from_order(new WC_Order(), 'server');
check(null !== $event, 'from_order builds an event');
check(null !== $event->user, 'marketing consent exposes matching data');
check(str_repeat('a', 64) === $event->user->em, 'order billing e-mail wins over the session e-mail (§3.4)');
check(str_repeat('b', 64) === $event->user->fn, 'order billing first name is kept');
check(str_repeat('d', 64) === $event->user->ph, 'session-only fields still fill the gaps');

echo "OK event-builder-merge-test\n";
