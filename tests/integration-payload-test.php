<?php
/**
 * Offline payload-construction tests for the Meta / GA4 / TikTok / sGTM
 * integrations. Stubs wp_remote_post() (records url + body, returns a fake
 * 200/'{}' success) and the minimal WP/Woo surface, then calls the real
 * send() on each integration and inspects the JSON body actually sent.
 * No WordPress, no DB, no real HTTP.
 *
 * Usage: php tests/integration-payload-test.php
 */

declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);

// ---------------------------------------------------------------------------
// Recording HTTP stub.
// ---------------------------------------------------------------------------

/** @var array<int, array{url: string, args: array}> */
$GLOBALS['http_calls'] = array();

function wp_remote_post(string $url, array $args = array()): array
{
    $GLOBALS['http_calls'][] = array('url' => $url, 'args' => $args);
    return array('response' => array('code' => 200), 'body' => '{}');
}

function wp_remote_retrieve_response_code(array $response): int
{
    return (int) ($response['response']['code'] ?? 0);
}

function wp_remote_retrieve_body(array $response): string
{
    return (string) ($response['body'] ?? '');
}

function is_wp_error(mixed $response): bool
{
    return $response instanceof WP_Error;
}

class WP_Error
{
    public function get_error_message(): string
    {
        return 'stub error';
    }
}

// ---------------------------------------------------------------------------
// Minimal WP / Woo stubs.
// ---------------------------------------------------------------------------

$GLOBALS['adc_test_settings'] = array();
$GLOBALS['adc_test_fake_order'] = null;

function add_action(string $hook, mixed $callback, int $priority = 10, int $acceptedArgs = 1): bool { return true; }
function add_filter(string $hook, mixed $callback, int $priority = 10, int $acceptedArgs = 1): bool { return true; }
function apply_filters(string $hook, mixed $value, mixed ...$args): mixed { return $value; }
function __($text, $domain = null) { return $text; }
function sanitize_text_field(string $value): string { return trim($value); }
function esc_url_raw(string $value): string { return $value; }
function wp_http_validate_url(string $value): bool { return true; }
function wp_json_encode($value, int $flags = 0): string|false { return json_encode($value, $flags); }
function wp_check_invalid_utf8(string $value, bool $strip = false): string { return $value; }
function home_url(string $path = ''): string { return 'https://example.test' . $path; }
function get_woocommerce_currency(): string { return 'RON'; }
function wc_get_order(int $id): mixed
{
    unset($id);
    return $GLOBALS['adc_test_fake_order'] ?? false;
}

final class ADC_Settings
{
    public static function get(string $group, string $key, mixed $default = null): mixed
    {
        $value = $GLOBALS['adc_test_settings'][$group][$key] ?? null;
        return null === $value ? $default : $value;
    }

    /** @return array<string, mixed> */
    public static function all(string $group): array
    {
        return $GLOBALS['adc_test_settings'][$group] ?? array();
    }

    public static function secret(string $group, string $key): string
    {
        return (string) ($GLOBALS['adc_test_settings'][$group][$key] ?? '');
    }

    public static function register_group(...$args): void {}
}

final class ADC_Logger
{
    public static function log(string $level, string $message, array $context = array()): void {}
    public static function scrub(string $message): string { return $message; }
}

/** Fake order for TikTok's E.164 phone recompute (and GA4's user_data branch). */
class WC_Order
{
    public function __construct(
        private string $billingPhone = '0722000111',
        private string $billingCountry = 'RO',
    ) {}
    public function get_billing_phone(): string { return $this->billingPhone; }
    public function get_billing_country(): string { return $this->billingCountry; }
    public function get_billing_email(): string { return 'buyer@example.com'; }
    public function get_billing_first_name(): string { return 'Ana'; }
    public function get_billing_last_name(): string { return 'Popescu'; }
    public function get_billing_city(): string { return 'București'; }
    public function get_billing_state(): string { return 'B'; }
    public function get_billing_postcode(): string { return '010101'; }
    public function get_customer_id(): int { return 42; }
}

// Real classes under test (consent state, event, user data, matching, integrations).
require dirname(__DIR__) . '/includes/core/interface-adc-module.php';
require dirname(__DIR__) . '/includes/core/interface-adc-integration.php';
require dirname(__DIR__) . '/includes/consent/class-adc-consent-state.php';
require dirname(__DIR__) . '/includes/core/class-adc-user-data.php';
require dirname(__DIR__) . '/includes/core/class-adc-event.php';
require dirname(__DIR__) . '/includes/core/class-adc-send-result.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-advanced-matching.php';
require dirname(__DIR__) . '/includes/integrations/class-adc-integration-meta.php';
require dirname(__DIR__) . '/includes/integrations/class-adc-integration-ga4.php';
require dirname(__DIR__) . '/includes/integrations/class-adc-integration-tiktok.php';
require dirname(__DIR__) . '/includes/integrations/class-adc-integration-sgtm.php';

// ---------------------------------------------------------------------------
// Helpers.
// ---------------------------------------------------------------------------

function check(bool $ok, string $message): void
{
    if (!$ok) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function reset_state(array $settings): void
{
    $GLOBALS['adc_test_settings'] = $settings;
    $GLOBALS['http_calls'] = array();
    $GLOBALS['adc_test_fake_order'] = null;
}

function consent(bool $statistics, bool $marketing): ADC_Consent_State
{
    return new ADC_Consent_State(false, $statistics, $marketing, true, time(), 1, '11111111-1111-4111-8111-111111111111', 'banner');
}

function make_event(array $overrides = array()): ADC_Event
{
    return new ADC_Event(
        name: $overrides['name'] ?? 'purchase',
        event_id: $overrides['event_id'] ?? 'evt-payload-test-1',
        time: $overrides['time'] ?? time(),
        origin: $overrides['origin'] ?? 'server',
        source_url: $overrides['source_url'] ?? 'https://example.test/checkout/',
        currency: $overrides['currency'] ?? 'RON',
        value: $overrides['value'] ?? 119.0,
        items: $overrides['items'] ?? array(array('item_id' => 'sku-1', 'item_name' => 'Produs', 'quantity' => 1, 'price' => 119.0)),
        order_id: $overrides['order_id'] ?? 0,
        user: $overrides['user'] ?? null,
        attribution: $overrides['attribution'] ?? array(),
        cid: $overrides['cid'] ?? '11111111-1111-4111-8111-111111111111',
        consent: array(),
        params: $overrides['params'] ?? array(),
    );
}

/** Matching on: real ADC_Advanced_Matching::enabled() gates Meta/TikTok/GA4 user fields. */
function matching_settings(array $extra = array()): array
{
    return array_merge(
        array('matching' => array('enabled' => true, 'calling_code' => '40', 'use_external_id' => true)),
        $extra
    );
}

function last_call(): array
{
    check(1 === count($GLOBALS['http_calls']), 'expected exactly one wp_remote_post call, got ' . count($GLOBALS['http_calls']));
    return $GLOBALS['http_calls'][0];
}

// Distinctive secret values: assertions search for these strings verbatim.
$meta_token = 'META-TOKEN-SECRET-001';
$ga4_secret = 'GA4-SECRET-002';
$tiktok_token = 'TIKTOK-TOKEN-SECRET-003';
$sgtm_secret = 'SGTM-SECRET-004';

// ===========================================================================
// 1. Meta: payload shape, hashed e-mail, no plaintext e-mail in the body.
//    Note: Meta posts form-encoded; the JSON events array is the `data` field.
// ===========================================================================
$raw_email = 'ana.popescu@example.test';
$em_hash = hash('sha256', $raw_email);
reset_state(matching_settings(array(
    'meta' => array(
        'enabled_server' => true,
        'browser_mode' => 'direct',
        'pixel_id' => '123456789012345',
        'access_token' => $meta_token,
        'api_version' => 'v26.0',
    ),
)));

$meta_event = make_event(array(
    'name' => 'purchase',
    'order_id' => 777,
    'user' => new ADC_User_Data(em: $em_hash, external_id: hash('sha256', '42')),
    'params' => array('order_total' => 119.0),
));
$meta_result = (new ADC_Integration_Meta())->send($meta_event, consent(true, true));
check('sent' === $meta_result->status, '1. Meta send() should succeed, got ' . $meta_result->status . '/' . $meta_result->message);
$call = last_call();
check(str_contains($call['url'], '123456789012345'), '1. Meta URL should carry the pixel id');
$raw_body = (string) ($call['args']['body'] ?? '');
check(!str_contains($raw_body, $raw_email), '1. Meta body must not contain the plaintext e-mail');
check(!str_contains($raw_body, urlencode($raw_email)), '1. Meta body must not contain the urlencoded plaintext e-mail');
parse_str($raw_body, $fields);
check($meta_token === ($fields['access_token'] ?? ''), '1. Meta access_token travels as the form field');
$data = json_decode((string) ($fields['data'] ?? ''), true);
check(is_array($data) && isset($data[0]), '1. Meta data field must decode to a non-empty events array');
check('Purchase' === ($data[0]['event_name'] ?? ''), '1. Meta data[0].event_name should be Purchase');
check(is_int($data[0]['event_time'] ?? null), '1. Meta data[0].event_time must be int');
check('website' === ($data[0]['action_source'] ?? ''), '1. Meta data[0].action_source should be website');
check(isset($data[0]['user_data']['em']) && 1 === preg_match('/^[0-9a-f]{64}$/', (string) $data[0]['user_data']['em']), '1. Meta user_data.em must be 64 hex');
check($em_hash === $data[0]['user_data']['em'], '1. Meta user_data.em should be the supplied sha256');
echo "PASS 1: Meta payload (event_name/event_time/action_source/em 64-hex, no plaintext e-mail)\n";

// ===========================================================================
// 2. Meta: browser_config() exposes no access_token (key or value).
// ===========================================================================
$meta_config = (new ADC_Integration_Meta())->browser_config();
$meta_config_json = (string) json_encode($meta_config);
check(!array_key_exists('access_token', $meta_config), '2. Meta browser_config must not have an access_token key');
check(!str_contains($meta_config_json, $meta_token), '2. Meta browser_config must not contain the token value');
check(!str_contains($meta_config_json, 'access_token'), '2. Meta browser_config JSON must not mention access_token at all');
echo "PASS 2: Meta browser_config has no access_token\n";

// ===========================================================================
// 3. GA4: purchase on the browser channel is skipped, zero HTTP.
// ===========================================================================
reset_state(matching_settings(array(
    'ga4' => array(
        'enabled_server' => true,
        'browser_mode' => 'direct',
        'measurement_id' => 'G-TEST123456',
        'api_secret' => $ga4_secret,
        'purchase_channel' => 'browser',
    ),
)));
$browser_purchase = make_event(array(
    'name' => 'purchase',
    'order_id' => 501,
    'attribution' => array('ga_client_id' => '123456789.1234567890'),
    'params' => array('order_total' => 119.0),
));
$ga4 = new ADC_Integration_Ga4();
$result3 = $ga4->send($browser_purchase, consent(true, true));
check('skipped' === $result3->status, '3. GA4 browser-channel purchase must be skipped, got ' . $result3->status);
check('purchase_browser_channel' === $result3->message, '3. GA4 skip message must be purchase_browser_channel, got ' . $result3->message);
check(0 === count($GLOBALS['http_calls']), '3. GA4 browser-channel purchase must make zero HTTP calls');
echo "PASS 3: GA4 purchase/browser => skipped/purchase_browser_channel, zero HTTP\n";

// ===========================================================================
// 4. GA4: non-order event without client_id => skipped/no_client_id, zero HTTP.
// ===========================================================================
reset_state(matching_settings(array(
    'ga4' => array(
        'enabled_server' => true,
        'browser_mode' => 'off',
        'measurement_id' => 'G-TEST123456',
        'api_secret' => $ga4_secret,
        'purchase_channel' => 'server',
        'fallback_client_id' => false,
    ),
)));
$no_client_event = make_event(array(
    'name' => 'view_item',
    'attribution' => array(), // no ga_client_id, fallback off
));
$result4 = $ga4->send($no_client_event, consent(true, true));
check('skipped' === $result4->status, '4. GA4 event without client_id must be skipped, got ' . $result4->status);
check('no_client_id' === $result4->message, '4. GA4 skip message must be no_client_id, got ' . $result4->message);
check(0 === count($GLOBALS['http_calls']), '4. GA4 event without client_id must make zero HTTP calls');
echo "PASS 4: GA4 no client_id => skipped/no_client_id, zero HTTP\n";

// ===========================================================================
// 5. GA4: server-channel purchase with client_id; consent block tracks
//    marketing consent both ways.
// ===========================================================================
$server_purchase = make_event(array(
    'name' => 'purchase',
    'order_id' => 502,
    'attribution' => array('ga_client_id' => '123456789.1234567890'),
    'params' => array('order_total' => 119.0),
));

// 5a. Marketing granted => ad_user_data GRANTED.
reset_state(matching_settings(array(
    'ga4' => array(
        'enabled_server' => true,
        'browser_mode' => 'direct',
        'measurement_id' => 'G-TEST123456',
        'api_secret' => $ga4_secret,
        'purchase_channel' => 'server',
    ),
)));
$result5a = $ga4->send($server_purchase, consent(true, true));
check('sent' === $result5a->status, '5a. GA4 server purchase (marketing) should be sent, got ' . $result5a->status . '/' . $result5a->message);
$body5a = json_decode((string) (last_call()['args']['body'] ?? ''), true);
check(is_array($body5a), '5a. GA4 body must decode as JSON');
check('123456789.1234567890' === ($body5a['client_id'] ?? ''), '5a. GA4 body client_id mismatch');
check('purchase' === ($body5a['events'][0]['name'] ?? ''), '5a. GA4 events[0].name should be purchase');
check('502' === (string) ($body5a['events'][0]['params']['transaction_id'] ?? ''), '5a. GA4 transaction_id should be the order id');
check('GRANTED' === ($body5a['consent']['ad_user_data'] ?? ''), '5a. ad_user_data must be GRANTED when marketing is granted');

// 5b. Marketing denied (statistics granted, so send() still runs) => DENIED.
$GLOBALS['http_calls'] = array();
$result5b = $ga4->send($server_purchase, consent(true, false));
check('sent' === $result5b->status, '5b. GA4 server purchase (no marketing) should still be sent, got ' . $result5b->status . '/' . $result5b->message);
$body5b = json_decode((string) (last_call()['args']['body'] ?? ''), true);
check(is_array($body5b), '5b. GA4 body must decode as JSON');
check('123456789.1234567890' === ($body5b['client_id'] ?? ''), '5b. GA4 body client_id mismatch');
check('purchase' === ($body5b['events'][0]['name'] ?? ''), '5b. GA4 events[0].name should be purchase');
check('502' === (string) ($body5b['events'][0]['params']['transaction_id'] ?? ''), '5b. GA4 transaction_id should be the order id');
check('DENIED' === ($body5b['consent']['ad_user_data'] ?? ''), '5b. ad_user_data must be DENIED when marketing is not granted');
echo "PASS 5: GA4 server purchase (client_id/transaction_id; ad_user_data GRANTED and DENIED cases)\n";

// ===========================================================================
// 6. TikTok: event_source/event_source_id/data[0].event; phone is the
//    sha256 of the +E.164 number, never plaintext.
//    Note: ADC_User_Data has no ph_e164 field in production; TikTok
//    recomputes the +E.164 hash from the order's raw billing phone when
//    advanced matching is enabled. This test exercises that real path.
// ===========================================================================
reset_state(matching_settings(array(
    'tiktok' => array(
        'enabled_server' => true,
        'browser_mode' => 'direct',
        'pixel_code' => 'TIKTOKPIXEL01',
        'access_token' => $tiktok_token,
    ),
)));
$GLOBALS['adc_test_fake_order'] = new WC_Order('0722000111', 'RO');
$tiktok_event = make_event(array(
    'name' => 'purchase',
    'order_id' => 601,
    'user' => new ADC_User_Data(
        em: $em_hash,
        ph: hash('sha256', '40722000111'), // Meta-variant hash carried on the event; must NOT be what TikTok sends.
        external_id: hash('sha256', '42'),
    ),
    'params' => array('order_total' => 119.0),
));
(new ADC_Integration_Tiktok())->send($tiktok_event, consent(true, true));
$call6 = last_call();
check(str_contains($call6['url'], 'business-api.tiktok.com'), '6. TikTok must post to the Events API endpoint');
check(($call6['args']['headers']['Access-Token'] ?? '') === $tiktok_token, '6. TikTok access token travels in the Access-Token header');
$raw6 = (string) ($call6['args']['body'] ?? '');
$body6 = json_decode($raw6, true);
check(is_array($body6), '6. TikTok body must decode as JSON');
check('web' === ($body6['event_source'] ?? ''), '6. TikTok event_source should be web');
check('TIKTOKPIXEL01' === ($body6['event_source_id'] ?? ''), '6. TikTok event_source_id should be the pixel code');
check('Purchase' === ($body6['data'][0]['event'] ?? ''), '6. TikTok data[0].event should be Purchase');
$expected_phone_hash = hash('sha256', '+40722000111');
check(isset($body6['data'][0]['user']['phone']), '6. TikTok user.phone must be present when an order phone exists');
check(1 === preg_match('/^[0-9a-f]{64}$/', (string) $body6['data'][0]['user']['phone']), '6. TikTok user.phone must be 64 hex');
check($expected_phone_hash === $body6['data'][0]['user']['phone'], '6. TikTok user.phone must be sha256 of the +E.164 number');
check(!str_contains($raw6, '0722000111'), '6. TikTok body must not contain the plaintext phone');
check(!str_contains($raw6, '+40722000111'), '6. TikTok body must not contain the plaintext E.164 phone');
echo "PASS 6: TikTok payload (event_source/event_source_id/event; phone = sha256(+E.164), no plaintext)\n";

// ===========================================================================
// 7. sGTM (mp_forward): body identical to GA4::build_mp_payload(), and no
//    env_auth/env_preview anywhere in the body.
//    The container URL uses a public IP literal so the send-time SSRF
//    re-check short-circuits without DNS.
// ===========================================================================
$sgtm_settings = matching_settings(array(
    'ga4' => array(
        'enabled_server' => true,
        'browser_mode' => 'off',
        'measurement_id' => 'G-TEST123456',
        'api_secret' => $ga4_secret,
        'purchase_channel' => 'server',
    ),
    'sgtm' => array(
        'enabled' => true,
        'server_container_url' => 'https://8.8.8.8',
        'mode' => 'mp_forward',
        'api_secret' => $sgtm_secret,
        'measurement_id' => 'G-TEST123456',
        'env_auth' => 'ENV-AUTH-SHOULD-NOT-LEAK',
        'env_preview' => 'env-SHOULD-NOT-LEAK',
    ),
));
reset_state($sgtm_settings);
$sgtm_consent = consent(true, true);
$sgtm_event = make_event(array(
    'name' => 'view_item',
    'order_id' => 0,
    'attribution' => array('ga_client_id' => '123456789.1234567890'),
));
$sgtm_result = (new ADC_Integration_Sgtm())->send($sgtm_event, $sgtm_consent);
check('sent' === $sgtm_result->status, '7. sGTM mp_forward send() should succeed, got ' . $sgtm_result->status . '/' . $sgtm_result->message);
$raw7 = (string) (last_call()['args']['body'] ?? '');
$body7 = json_decode($raw7, true);
$expected7 = (new ADC_Integration_Ga4())->build_mp_payload($sgtm_event, $sgtm_consent);
check(is_array($body7) && is_array($expected7), '7. sGTM body and GA4 build_mp_payload() must both be arrays');
check($body7 == $expected7, '7. sGTM body must equal GA4::build_mp_payload() for the same event');
check(!str_contains($raw7, 'env_auth') && !str_contains($raw7, 'env_preview'), '7. sGTM body must not contain env_auth/env_preview keys');
check(!str_contains($raw7, 'ENV-AUTH-SHOULD-NOT-LEAK') && !str_contains($raw7, 'env-SHOULD-NOT-LEAK'), '7. sGTM body must not contain preview credential values');
echo "PASS 7: sGTM mp_forward body == GA4::build_mp_payload(), no env_auth/env_preview\n";

// ===========================================================================
// 8. browser_config() for ga4/tiktok/sgtm: no api_secret/access_token
//    (neither the key nor the secret value).
// ===========================================================================
reset_state(matching_settings(array(
    'ga4' => array(
        'enabled_server' => true,
        'browser_mode' => 'direct',
        'measurement_id' => 'G-TEST123456',
        'api_secret' => $ga4_secret,
        'purchase_channel' => 'server',
    ),
    'tiktok' => array(
        'enabled_server' => true,
        'browser_mode' => 'direct',
        'pixel_code' => 'TIKTOKPIXEL01',
        'access_token' => $tiktok_token,
    ),
    'sgtm' => array(
        'enabled' => true,
        'server_container_url' => 'https://8.8.8.8',
        'mode' => 'mp_forward',
        'api_secret' => $sgtm_secret,
        'measurement_id' => 'G-TEST123456',
    ),
)));
$configs = array(
    'ga4' => (new ADC_Integration_Ga4())->browser_config(),
    'tiktok' => (new ADC_Integration_Tiktok())->browser_config(),
    'sgtm' => (new ADC_Integration_Sgtm())->browser_config(),
);
$secrets = array(
    'ga4' => $ga4_secret,
    'tiktok' => $tiktok_token,
    'sgtm' => $sgtm_secret,
);
foreach ($configs as $id => $config) {
    $json = (string) json_encode($config);
    // Sanity: direct/mp_forward modes must actually expose a config worth checking.
    check(('off' !== ($config['mode'] ?? '')) || 'sgtm' === $id, "8. {$id} browser_config should be active for this test");
    check(!array_key_exists('api_secret', $config), "8. {$id} browser_config must not have an api_secret key");
    check(!array_key_exists('access_token', $config), "8. {$id} browser_config must not have an access_token key");
    check(!str_contains($json, 'api_secret'), "8. {$id} browser_config JSON must not mention api_secret");
    check(!str_contains($json, 'access_token'), "8. {$id} browser_config JSON must not mention access_token");
    check(!str_contains($json, $secrets[$id]), "8. {$id} browser_config must not contain its secret value");
    // Cross-check: no platform's secret leaks into another's config either.
    foreach ($secrets as $other_secret) {
        check(!str_contains($json, $other_secret), "8. {$id} browser_config must not contain any platform secret");
    }
}
echo "PASS 8: ga4/tiktok/sgtm browser_config() carry no api_secret/access_token\n";

// ===========================================================================
// 9. D2=A: browser-first events belong to the browser channel when
//    ga4.browser_mode is gtm|direct (GA4 and sGTM alike).
// ===========================================================================
$d2_settings = static function (string $browser_mode) use ($ga4_secret, $sgtm_secret): array {
    return matching_settings(array(
        'ga4' => array(
            'enabled_server' => true,
            'browser_mode' => $browser_mode,
            'measurement_id' => 'G-TEST123456',
            'api_secret' => $ga4_secret,
            'purchase_channel' => 'server',
        ),
        'sgtm' => array(
            'enabled' => true,
            'server_container_url' => 'https://8.8.8.8',
            'mode' => 'mp_forward',
            'api_secret' => $sgtm_secret,
            'measurement_id' => 'G-TEST123456',
        ),
    ));
};
$d2_event = make_event(array(
    'name' => 'view_item',
    'attribution' => array('ga_client_id' => '123456789.1234567890'),
));

foreach (array('direct', 'gtm') as $mode) {
    reset_state($d2_settings($mode));
    foreach (array('ga4' => new ADC_Integration_Ga4(), 'sgtm' => new ADC_Integration_Sgtm()) as $id => $integration) {
        check(false === $integration->supports('view_item'), "9. {$id}/{$mode} must not support view_item");
        $result9 = $integration->send($d2_event, consent(true, true));
        check('skipped' === $result9->status, "9. {$id}/{$mode} view_item must be skipped, got " . $result9->status);
        check('browser_channel_owns_event' === $result9->message, "9. {$id}/{$mode} unexpected skip message " . $result9->message);
        check(true === $integration->supports('purchase'), "9. {$id}/{$mode} server purchase must stay supported");
        check(true === $integration->supports('refund'), "9. {$id}/{$mode} refund must stay supported");
    }
    check(0 === count($GLOBALS['http_calls']), "9. {$mode}: browser-owned events must make zero HTTP calls");
}

reset_state($d2_settings('off'));
foreach (array('ga4' => new ADC_Integration_Ga4(), 'sgtm' => new ADC_Integration_Sgtm()) as $id => $integration) {
    $GLOBALS['http_calls'] = array();
    check(true === $integration->supports('view_item'), "9. {$id}/off must support view_item");
    $result9 = $integration->send($d2_event, consent(true, true));
    check('sent' === $result9->status, "9. {$id}/off view_item should be sent, got " . $result9->status . '/' . $result9->message);
    last_call();
}
echo "PASS 9: browser-first events owned by the browser channel (ga4 + sGTM); off unchanged\n";

echo "PASS: integration payload tests (9/9)\n";
