<?php
/**
 * Standalone regression test: every login gets its own event_id.
 *
 * `login` used ADC_Event_Id::for_order($user->ID, 'login') → "login.{id}", a
 * constant per user, so every later login was dropped by ADC_Event_Hooks::
 * already_emitted() as a duplicate. Ids must be unique per authentication while
 * the per-request dedup guard stays in place.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

interface ADC_Module_Interface
{
}

$GLOBALS['adc_test_settings'] = array();
$GLOBALS['adc_test_pushed']   = array();
$GLOBALS['adc_test_actions']  = array();

function add_action(...$args): void
{
}

function add_filter(...$args): void
{
}

function do_action(string $hook, ...$args): void
{
    $GLOBALS['adc_test_actions'][] = $hook;
}

function sanitize_key(string $value): string
{
    return preg_replace('/[^a-z0-9_-]/', '', strtolower($value)) ?? '';
}

function sanitize_text_field(string $value): string
{
    return $value;
}

function wc_get_price_decimals(): int
{
    return 2;
}

function get_userdata(int $user_id): ?WP_User
{
    return new WP_User($user_id, array('customer'));
}

function get_woocommerce_currency(): string
{
    return 'RON';
}

final class WP_User
{
    public array $roles;

    public function __construct(public int $ID, array $roles = array())
    {
        $this->roles = $roles;
    }
}

final class ADC_Settings
{
    public static function get(string $group, string $key, $default = null)
    {
        $bucket = $GLOBALS['adc_test_settings'][$group] ?? array();

        return array_key_exists($key, $bucket) ? $bucket[$key] : $default;
    }
}

final class ADC_Pending_Events
{
    public static function push($event): void
    {
        $GLOBALS['adc_test_pushed'][] = $event;
    }
}

require __DIR__ . '/../includes/core/class-adc-event-id.php';
require __DIR__ . '/../includes/core/class-adc-event.php';
require __DIR__ . '/../includes/tracking/class-adc-event-builder.php';
require __DIR__ . '/../includes/tracking/class-adc-event-hooks.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$user = new WP_User(7, array('customer'));

ADC_Event_Hooks::on_wp_login('client', $user);
ADC_Event_Hooks::on_wp_login('client', $user);

$events = array_values(array_filter(
    $GLOBALS['adc_test_pushed'],
    static fn($event): bool => $event instanceof ADC_Event && 'login' === $event->name
));

check(2 === count($events), 'both authentications emit a login event (the second was dropped before)');
check($events[0]->event_id !== $events[1]->event_id, 'each authentication has its own event_id');
check(!str_starts_with($events[0]->event_id, 'login.'), 'login ids are no longer the constant "login.{user_id}"');
check(ADC_Event_Id::is_valid($events[0]->event_id) && ADC_Event_Id::is_valid($events[1]->event_id), 'login ids stay ADC_Event_Id-valid');
check(7 === $user->ID, 'the user is untouched');

echo "OK login-event-id-test\n";
