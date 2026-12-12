<?php
/**
 * Standalone regression tests for ADC_Attribution (non-order attribution).
 *
 * Contract: only consent-permitted keys are emitted, cookie/query values are
 * format-validated and malformed values are dropped silently (never throw).
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('ABSPATH', '/adc-attribution-test-no-wordpress/');

function wp_unslash(mixed $value): mixed
{
    return is_string($value) ? stripslashes($value) : $value;
}

function sanitize_text_field(mixed $value): string
{
    return is_scalar($value) ? trim((string) preg_replace('/<[^>]*>/', '', (string) $value)) : '';
}

require __DIR__ . '/../includes/consent/class-adc-consent-state.php';
require __DIR__ . '/../includes/tracking/class-adc-attribution.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

/**
 * Reset the superglobals to a browser-like baseline.
 *
 * @param array<string, string> $cookies Cookie jar.
 * @param array<string, string> $get     Query args.
 */
function reset_request(array $cookies = array(), array $get = array()): void
{
    $_COOKIE = $cookies;
    $_GET    = $get;
    $_SERVER = array(
        'REMOTE_ADDR'     => '203.0.113.7',
        'HTTP_USER_AGENT' => 'Mozilla/5.0 (Test Browser)',
    );
}

function state(bool $statistics, bool $marketing, bool $decided = true): ADC_Consent_State
{
    return new ADC_Consent_State(false, $statistics, $marketing, $decided, 1700000000, 1, '11111111-1111-4111-8111-111111111111', 'banner');
}

/**
 * Persistent cookies a returning visitor carries.
 *
 * @return array<string, string>
 */
function attribution_cookies(): array
{
    return array(
        '_ga'  => 'GA1.1.123456789.1700000000',
        '_fbp' => 'fb.1.1700000000000.1234567890',
        '_fbc' => 'fb.1.1700000000000.AbCdEf123',
        '_ttp' => '2AbC-_dEf.1700000000',
    );
}

// (a) statistics only: GA client id, no marketing identifiers, no raw IP/UA.
reset_request(attribution_cookies());
$attr = ADC_Attribution::from_request(state(true, false));
check(array('ga_client_id' => '123456789.1700000000') === $attr, 'statistics-only emits ga_client_id only: ' . json_encode($attr));
check(!isset($attr['fbp'], $attr['fbc'], $attr['ttp'], $attr['client_ip'], $attr['user_agent']), 'statistics-only never emits marketing fields');

// (b) marketing: curated cookies + raw IP/UA, no statistics key.
reset_request(attribution_cookies());
$attr = ADC_Attribution::from_request(state(false, true));
check('fb.1.1700000000000.1234567890' === ($attr['fbp'] ?? null), 'marketing emits fbp');
check('fb.1.1700000000000.AbCdEf123' === ($attr['fbc'] ?? null), 'marketing emits fbc');
check('2AbC-_dEf.1700000000' === ($attr['ttp'] ?? null), 'marketing emits ttp');
check('203.0.113.7' === ($attr['client_ip'] ?? null), 'marketing emits client_ip');
check('Mozilla/5.0 (Test Browser)' === ($attr['user_agent'] ?? null), 'marketing emits user_agent');
check(!isset($attr['ga_client_id']), 'marketing-only does not emit ga_client_id');
check(array('fbp', 'fbc', 'ttp', 'client_ip', 'user_agent') === array_keys($attr), 'marketing emits exactly the whitelisted keys: ' . json_encode(array_keys($attr)));

// (c) no consent (or undecided): nothing at all.
reset_request(attribution_cookies(), array('ttclid' => 'TtClId123'));
check(array() === ADC_Attribution::from_request(state(false, false)), 'granted-nothing emits an empty array');
check(array() === ADC_Attribution::from_request(state(true, true, false)), 'undecided state emits an empty array');

// (d) malformed `_ga`: no ga_client_id, no exception.
reset_request(array('_ga' => 'GA1.1.abc'));
check(!isset(ADC_Attribution::from_request(state(true, true))['ga_client_id']), 'malformed _ga is discarded without throwing');
reset_request(array('_ga' => 'GA1.1.abc.'));
check(!isset(ADC_Attribution::from_request(state(true, true))['ga_client_id']), 'trailing-dot _ga is discarded');
reset_request(array('_ga' => 'G-ABC123'));
check(!isset(ADC_Attribution::from_request(state(true, true))['ga_client_id']), 'measurement-id-shaped _ga is discarded');
reset_request(array('_ga' => 'GA1.2.111222333.1444444444.1666666666'));
check('1444444444.1666666666' === (ADC_Attribution::from_request(state(true, true))['ga_client_id'] ?? null), 'multi-segment _ga keeps the last two segments');

// (e) forbidden characters in `_fbp`: dropped (marketing consent is not enough).
reset_request(array('_fbp' => '<script>alert(1)</script>'));
check(!isset(ADC_Attribution::from_request(state(true, true))['fbp']), 'marketing cookie with forbidden characters is dropped');
reset_request(array('_fbp' => str_repeat('a', 201)));
check(200 === strlen((string) (ADC_Attribution::from_request(state(true, true))['fbp'] ?? '')), 'over-long marketing cookie is clamped to 200 characters');

// (f) ttclid from the URL: marketing only, sanitised, capped.
reset_request(attribution_cookies(), array('ttclid' => 'TtClId_123-abc.9'));
$attr = ADC_Attribution::from_request(state(false, true));
check('TtClId_123-abc.9' === ($attr['ttclid'] ?? null), 'marketing emits ttclid from the query string');
reset_request(attribution_cookies(), array('ttclid' => 'TtClId123'));
check(!isset(ADC_Attribution::from_request(state(true, false))['ttclid']), 'statistics-only does not emit ttclid');
reset_request(array(), array('ttclid' => '<b>TtClId123</b>'));
check('TtClId123' === (ADC_Attribution::from_request(state(true, true))['ttclid'] ?? null), 'ttclid is sanitised before validation');
reset_request(array(), array('ttclid' => 'TtClId 123!@#'));
check(!isset(ADC_Attribution::from_request(state(true, true))['ttclid']), 'ttclid with forbidden characters is dropped');

// No raw request reads leak through: an empty cookie jar/query keeps only IP+UA.
reset_request(array(), array());
check(array('client_ip', 'user_agent') === array_keys(ADC_Attribution::from_request(state(true, true))), 'empty request emits only the server-side pair');

echo "PASS attribution tests\n";
