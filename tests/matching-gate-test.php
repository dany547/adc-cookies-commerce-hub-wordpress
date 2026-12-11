<?php
/**
 * Matching gate: matching.enabled=false strips PII fields (external_id
 * stays governed by use_external_id alone), matching.send_to strips
 * user per platform (sgtm inherits ga4 — D4), and GA4 never rebuilds
 * user_data from the order for a stripped/absent user (D1).
 *
 * Usage: php tests/matching-gate-test.php
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('WEEK_IN_SECONDS', 604800);

// --- WordPress / WooCommerce stubs (same model as admin-platforms-test). ---
$GLOBALS['adc_test_settings'] = array();

function add_action(...$args): void {}
function add_filter(...$args): void {}
function apply_filters(string $tag, mixed $value, mixed ...$args): mixed
{
    unset($tag, $args);
    return $value;
}
function sanitize_text_field(string $value): string
{
    return trim($value);
}
function sanitize_key(string $value): string
{
    return strtolower((string) preg_replace('/[^a-zA-Z0-9_\-]/', '', $value));
}
function get_userdata(int $user_id): mixed
{
    return null;
}
function get_user_meta(int $user_id, string $key, bool $single = false): mixed
{
    unset($user_id, $key, $single);
    return '';
}
function wc_get_order(int $id): mixed
{
    unset($id);
    return $GLOBALS['adc_test_fake_order'] ?? false;
}

class WP_User {}
class WC_Session {}

final class ADC_Settings
{
    public static function get(string $group, string $key, mixed $default = null): mixed
    {
        $value = $GLOBALS['adc_test_settings'][$group][$key] ?? null;
        return null === $value ? $default : $value;
    }

    public static function secret(string $group, string $key): string
    {
        return (string) ($GLOBALS['adc_test_settings'][$group][$key] ?? '');
    }

    public static function register_group(...$args): void {}
}

final class WC_Order_Fake_Data
{
    public function __construct(private array $billing = array()) {}

    public function get(string $key): string
    {
        return (string) ($this->billing[$key] ?? '');
    }
}

class WC_Order
{
    public function get_billing_email(): string { return 'Ana.Example+tag@gmail.com'; }
    public function get_billing_phone(): string { return '0722000111'; }
    public function get_billing_first_name(): string { return 'Ana'; }
    public function get_billing_last_name(): string { return 'Popescu'; }
    public function get_billing_city(): string { return 'București'; }
    public function get_billing_state(): string { return 'B'; }
    public function get_billing_postcode(): string { return '010101'; }
    public function get_billing_country(): string { return 'RO'; }
    public function get_customer_id(): int { return 42; }
    public function get_meta(string $key): string { return 'cid-guest-1' === $key ? '' : ''; }
}

$GLOBALS['adc_test_fake_order'] = new WC_Order();

// --- Real plugin classes under test. ---
require __DIR__ . '/../includes/core/interface-adc-module.php';
require __DIR__ . '/../includes/core/interface-adc-integration.php';
require __DIR__ . '/../includes/core/class-adc-user-data.php';
require __DIR__ . '/../includes/core/class-adc-event.php';
require __DIR__ . '/../includes/core/class-adc-send-result.php';
require __DIR__ . '/../includes/consent/class-adc-consent-state.php';
require __DIR__ . '/../includes/tracking/class-adc-advanced-matching.php';
require __DIR__ . '/../includes/tracking/class-adc-dispatcher.php';
require __DIR__ . '/../includes/integrations/class-adc-integration-ga4.php';
require __DIR__ . '/../includes/integrations/class-adc-integration-meta.php';
require __DIR__ . '/../includes/integrations/class-adc-integration-tiktok.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function set_matching(array $overrides): void
{
    $GLOBALS['adc_test_settings']['matching'] = array_merge(
        array('enabled' => true, 'use_external_id' => true, 'send_to' => array('meta', 'tiktok', 'ga4'), 'calling_code' => '40'),
        $overrides
    );
}

function payload_for(string $platform, ADC_Event $event): ADC_Event
{
    $method = new ReflectionMethod('ADC_Dispatcher', 'payload_for_platform');
    $method->setAccessible(true);
    $result = $method->invoke(null, $event, $platform);
    check($result instanceof ADC_Event, "payload_for_platform({$platform}) returns ADC_Event");
    return $result;
}

$order = new WC_Order();
$hashed_user = new ADC_User_Data(
    em: hash('sha256', 'ana@example.com'),
    ph: hash('sha256', '40722000111'),
    fn: hash('sha256', 'ana'),
    ln: hash('sha256', 'popescu'),
    external_id: hash('sha256', '42')
);
$event = new ADC_Event(
    name: 'purchase',
    event_id: 'evt-matching-gate',
    time: time(),
    origin: 'server',
    order_id: 123,
    user: $hashed_user,
    attribution: array('ga_client_id' => '123456789.1234567890'),
);

// (a) enabled=false -> no PII from order; external_id only if use_external_id.
set_matching(array('enabled' => false, 'use_external_id' => true));
$stripped = ADC_Advanced_Matching::from_order($order);
check(null === $stripped->em, '(a) disabled: em is null');
check(null === $stripped->ph, '(a) disabled: ph is null');
check(null === $stripped->fn, '(a) disabled: fn is null');
check(null === $stripped->ln, '(a) disabled: ln is null');
check(null === $stripped->ct && null === $stripped->st && null === $stripped->zp && null === $stripped->country, '(a) disabled: ct/st/zp/country are null');
check(hash('sha256', '42') === $stripped->external_id, '(a) disabled + use_external_id: external_id present');

set_matching(array('enabled' => false, 'use_external_id' => false));
$stripped = ADC_Advanced_Matching::from_order($order);
check(null === $stripped->external_id, '(a) disabled + !use_external_id: external_id is null');
check($stripped->is_empty(), '(a) disabled + !use_external_id: identity is empty');

set_matching(array('enabled' => true, 'use_external_id' => true));
$full = ADC_Advanced_Matching::from_order($order);
check(null !== $full->em && null !== $full->ph && null !== $full->fn && null !== $full->ln, '(a) enabled sanity: PII fields populated');
check(hash('sha256', '42') === $full->external_id, '(a) enabled sanity: external_id present');

// (b) enabled=true, send_to=['meta'] -> meta keeps user; ga4/sgtm stripped.
set_matching(array('enabled' => true, 'send_to' => array('meta')));
check(null !== payload_for('meta', $event)->user, "(b) send_to=[meta]: meta keeps user");
check(null === payload_for('ga4', $event)->user, "(b) send_to=[meta]: ga4 user is null");
check(null === payload_for('sgtm', $event)->user, "(b) send_to=[meta]: sgtm user is null (ga4 not allowed)");

// (c) enabled=true, send_to=['ga4'] -> sgtm inherits ga4; meta stripped.
set_matching(array('enabled' => true, 'send_to' => array('ga4')));
check(null !== payload_for('sgtm', $event)->user, "(c) send_to=[ga4]: sgtm inherits user");
check(null !== payload_for('ga4', $event)->user, "(c) send_to=[ga4]: ga4 keeps user");
check(null === payload_for('meta', $event)->user, "(c) send_to=[ga4]: meta user is null");

// (d) GA4 payload with user===null -> no user_id/user_data even with
// order_id>0 and marketing consent; event still built (client_id present).
set_matching(array('enabled' => true, 'send_to' => array('meta')));
$stripped_event = payload_for('ga4', $event);
check(null === $stripped_event->user && $stripped_event->order_id > 0, '(d) precondition: user stripped, order_id>0');

$consent = new ADC_Consent_State(
    preferences: false,
    statistics: true,
    marketing: true,
    decided: true,
    ts: time(),
    policy: 1,
    cid: 'cid-test',
    source: 'banner'
);
$ga4 = new ADC_Integration_Ga4();
$body = $ga4->build_mp_payload($stripped_event, $consent);
check(null !== $body, '(d) GA4 body built despite stripped user (client_id present)');
check(!array_key_exists('user_id', $body), '(d) GA4 body has no user_id');
check(!array_key_exists('user_data', $body), '(d) GA4 body has no user_data');

echo "OK matching-gate: (a)-(d) passed\n";
exit(0);
