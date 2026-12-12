<?php
/**
 * Offline checks for the `account` identify transport (D3).
 *
 * The public REST route /adc/v1/identify cannot authenticate a logged-in user
 * (identify.js sends X-ADC-Token but no WP nonce, so get_current_user_id() is
 * 0 and `source:'account'` always answered 400 not_logged_in). The account
 * source therefore moved to the cookied wp_ajax_adc_identify_account action.
 *
 * This test stubs WP's JSON responders, the option/transient layer and the
 * advanced-matching module, then asserts: authentication, token, same-origin,
 * consent and matching gates, and that only an accepted request reaches
 * ADC_Advanced_Matching::remember(). It checks the calls, never raw PII.
 */
declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('ABSPATH', '/offline/');
define('MINUTE_IN_SECONDS', 60);
define('WEEK_IN_SECONDS', 604800);

interface ADC_Module_Interface {}

$GLOBALS['test_home']       = 'https://shop.example.test';
$GLOBALS['test_salt']       = 'offline-test-salt';
$GLOBALS['test_logged_in']  = false;
$GLOBALS['test_user_id']    = 42;
$GLOBALS['matching_enabled'] = true;
$GLOBALS['consent_on']      = true;
$GLOBALS['consent_cid']     = '0b6f7a52-1111-4111-8111-aaaaaaaaaaaa';
$GLOBALS['remembered']      = array();
$GLOBALS['from_user_calls'] = array();
$GLOBALS['cid_used']        = null;
$GLOBALS['transients']      = array();
$GLOBALS['hooks']           = array();

/**
 * Carries a wp_send_json_* call out of the handler (which normally exits).
 */
final class Test_Json extends Exception
{
    /**
     * @param bool  $ok     success flag.
     * @param mixed $data   JSON payload.
     * @param int   $status HTTP status.
     */
    public function __construct(public bool $ok, public mixed $data, public int $status)
    {
        parent::__construct('json');
    }
}

/* -------------------------------------------------------------------------
 * WordPress + WooCommerce stubs.
 * ---------------------------------------------------------------------- */

function add_action(string $hook, callable|array|string $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['hooks'][$hook][] = $callback;

    return true;
}

function home_url(string $path = '/'): string
{
    return rtrim($GLOBALS['test_home'], '/') . $path;
}

function wp_parse_url(string $url, int $component = -1): mixed
{
    return -1 === $component ? parse_url($url) : parse_url($url, $component);
}

function wp_salt(string $scheme = 'auth'): string
{
    return $GLOBALS['test_salt'];
}

function get_transient(string $key): mixed
{
    return $GLOBALS['transients'][$key] ?? false;
}

function set_transient(string $key, mixed $value, int $ttl = 0): bool
{
    $GLOBALS['transients'][$key] = $value;

    return true;
}

function is_user_logged_in(): bool
{
    return $GLOBALS['test_logged_in'];
}

function get_current_user_id(): int
{
    return $GLOBALS['test_logged_in'] ? (int) $GLOBALS['test_user_id'] : 0;
}

function wp_send_json_error(mixed $data = null, ?int $status_code = null, int $options = 0): never
{
    throw new Test_Json(false, $data, (int) ($status_code ?? 400));
}

function wp_send_json_success(mixed $data = null, ?int $status_code = null, int $options = 0): never
{
    throw new Test_Json(true, $data, (int) ($status_code ?? 200));
}

/* -------------------------------------------------------------------------
 * Module stubs (the real classes are exercised elsewhere).
 * ---------------------------------------------------------------------- */

final class ADC_Consent_State
{
    public function __construct(public string $cid = '')
    {
    }

    public function allows(string $category): bool
    {
        return 'marketing' === $category;
    }
}

final class ADC_Consent
{
    public static function current(): ?ADC_Consent_State
    {
        return $GLOBALS['consent_on'] ? new ADC_Consent_State((string) $GLOBALS['consent_cid']) : null;
    }
}

final class ADC_User_Data
{
    /**
     * @param array<string, string> $fields Hashed fields.
     */
    public function __construct(public ?string $external_id = null, public array $fields = array())
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function to_array(): array
    {
        return array('external_id' => $this->external_id) + $this->fields;
    }

    public function is_empty(): bool
    {
        return null === $this->external_id && array() === $this->fields;
    }
}

final class ADC_Advanced_Matching
{
    public static function enabled(): bool
    {
        return (bool) $GLOBALS['matching_enabled'];
    }

    public static function from_user(int $user_id): ADC_User_Data
    {
        $GLOBALS['from_user_calls'][] = $user_id;

        return new ADC_User_Data('ext-' . $user_id, array('em' => 'hash-em-' . $user_id));
    }

    public static function with_cid_external_id(ADC_User_Data $u, string $cid): ADC_User_Data
    {
        $GLOBALS['cid_used'] = $cid;

        return $u;
    }

    public static function remember(ADC_User_Data $u): void
    {
        $GLOBALS['remembered'][] = $u->to_array();
    }
}

require dirname(__DIR__) . '/includes/tracking/class-adc-tracking-rest.php';

/* -------------------------------------------------------------------------
 * Helpers.
 * ---------------------------------------------------------------------- */

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function valid_token(): string
{
    return hash_hmac('sha256', (string) floor(time() / WEEK_IN_SECONDS), $GLOBALS['test_salt']);
}

/**
 * Run the handler once, capturing the JSON response it would have emitted.
 *
 * @return array{ok: bool, data: mixed, status: int}
 */
function run_handler(): array
{
    try {
        ADC_Tracking_Rest::handle_identify_account_ajax();
    } catch (Test_Json $json) {
        return array('ok' => $json->ok, 'data' => $json->data, 'status' => $json->status);
    }

    throw new RuntimeException('handler returned without emitting JSON');
}

/**
 * Reset per-case state: no session write may leak between cases.
 *
 * @param array<string, string> $server Extra $_SERVER entries.
 */
function reset_state(array $server = array()): void
{
    $GLOBALS['remembered']      = array();
    $GLOBALS['from_user_calls'] = array();
    $GLOBALS['cid_used']        = null;
    $GLOBALS['transients']      = array();

    $_SERVER = array_merge(array('REMOTE_ADDR' => '203.0.113.7', 'REQUEST_METHOD' => 'POST'), $server);
}

/**
 * @param array{ok: bool, data: mixed, status: int} $response Response.
 * @return string Error code ('' when the response is a success).
 */
function error_code(array $response): string
{
    return $response['ok'] || !is_array($response['data']) ? '' : (string) ($response['data']['code'] ?? '');
}

/* -------------------------------------------------------------------------
 * Registration: authenticated action only.
 * ---------------------------------------------------------------------- */

ADC_Tracking_Rest::boot();

check(
    isset($GLOBALS['hooks']['wp_ajax_adc_identify_account']),
    'boot registers the authenticated wp_ajax adc_identify_account action'
);
check(
    !isset($GLOBALS['hooks']['wp_ajax_nopriv_adc_identify_account']),
    'no nopriv twin: the endpoint must never run for anonymous visitors'
);
check(
    in_array(array('ADC_Tracking_Rest', 'handle_identify_account_ajax'), $GLOBALS['hooks']['wp_ajax_adc_identify_account'], true),
    'wp_ajax action is mapped to handle_identify_account_ajax'
);

/* -------------------------------------------------------------------------
 * (a) Not logged in → rejected before anything else, no session write.
 * ---------------------------------------------------------------------- */

$GLOBALS['test_logged_in'] = false;
reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_ORIGIN'      => 'https://shop.example.test',
    )
);
$response = run_handler();
check(false === $response['ok'], '(a) anonymous request is an error');
check(401 === $response['status'], '(a) anonymous request answers 401, got ' . $response['status']);
check('not_logged_in' === error_code($response), '(a) error code is not_logged_in');
check(array() === $GLOBALS['remembered'], '(a) no identity is stored without login');
check(array() === $GLOBALS['from_user_calls'], '(a) the user record is never read without login');

/* -------------------------------------------------------------------------
 * (b) Logged in + invalid token → rejected.
 * ---------------------------------------------------------------------- */

$GLOBALS['test_logged_in'] = true;
reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => 'not-a-valid-weekly-token',
        'HTTP_ORIGIN'      => 'https://shop.example.test',
    )
);
$response = run_handler();
check(false === $response['ok'], '(b) invalid token is an error');
check(403 === $response['status'], '(b) invalid token answers 403, got ' . $response['status']);
check('invalid_token' === error_code($response), '(b) error code is invalid_token');
check(array() === $GLOBALS['remembered'], '(b) no identity is stored with an invalid token');

reset_state(array('HTTP_ORIGIN' => 'https://shop.example.test'));
$response = run_handler();
check('invalid_token' === error_code($response), '(b) a missing token is rejected like an invalid one');

/* -------------------------------------------------------------------------
 * (c)/(e) Logged in + valid token + foreign or missing Origin → 403 bad_origin.
 * ---------------------------------------------------------------------- */

reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_ORIGIN'      => 'https://evil.example',
    )
);
$response = run_handler();
check(false === $response['ok'], '(c) foreign origin is an error');
check(403 === $response['status'], '(c) foreign origin answers 403, got ' . $response['status']);
check('bad_origin' === error_code($response), '(c) error code is bad_origin');
check(array() === $GLOBALS['remembered'], '(c) foreign origin stores nothing');

reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_REFERER'     => 'https://evil.example/my-account/',
    )
);
$response = run_handler();
check('bad_origin' === error_code($response), '(c) foreign referer is rejected too');

reset_state(array('HTTP_X_ADC_TOKEN' => valid_token()));
$response = run_handler();
check('bad_origin' === error_code($response), '(e) no origin and no referer fails closed');

/* -------------------------------------------------------------------------
 * (d) Logged in + valid token + own origin → success, normalised identity
 *     handed to the session layer.
 * ---------------------------------------------------------------------- */

reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_ORIGIN'      => 'https://shop.example.test',
    )
);
$response = run_handler();
check(true === $response['ok'], '(d) same-origin request succeeds');
check(200 === $response['status'], '(d) success answers 200, got ' . $response['status']);
check('ok' === ($response['data']['status'] ?? ''), '(d) payload reports status ok');
check(is_array($response['data']['user_data'] ?? null), '(d) payload carries user_data like the REST route');
check('ext-42' === ($response['data']['user_data']['external_id'] ?? null), '(d) identity comes from the logged-in user');
check(array(42) === $GLOBALS['from_user_calls'], '(d) user 42 is resolved, not a body-supplied id');
check((string) $GLOBALS['consent_cid'] === $GLOBALS['cid_used'], '(d) consent cid is passed to the identity helper');
check(1 === count($GLOBALS['remembered']), '(d) exactly one identity write reaches the session layer');
check(
    array('external_id' => 'ext-42', 'em' => 'hash-em-42') === $GLOBALS['remembered'][0],
    '(d) the session receives the normalised/hashed record only'
);

/* Referer-only, same origin, is accepted (headers stripped down to Referer). */
reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_REFERER'     => 'https://shop.example.test/my-account/',
    )
);
$response = run_handler();
check(true === $response['ok'], '(d) same-origin referer without origin is accepted');

/* Non-POST requests never reach the identity write. */
reset_state(
    array(
        'REQUEST_METHOD'   => 'GET',
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_ORIGIN'      => 'https://shop.example.test',
    )
);
$response = run_handler();
check(405 === $response['status'], 'a non-POST request answers 405, got ' . $response['status']);
check(array() === $GLOBALS['remembered'], 'a non-POST request stores nothing');

/* -------------------------------------------------------------------------
 * Consent / matching gates: rejected requests never touch the session.
 * ---------------------------------------------------------------------- */

$GLOBALS['consent_on'] = false;
reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_ORIGIN'      => 'https://shop.example.test',
    )
);
$response = run_handler();
check(403 === $response['status'], 'consent gate answers 403, got ' . $response['status']);
check('consent_required' === error_code($response), 'consent withdrawal blocks the account identify');
check(array() === $GLOBALS['remembered'], 'no identity is stored without marketing consent');
$GLOBALS['consent_on'] = true;

$GLOBALS['matching_enabled'] = false;
reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_ORIGIN'      => 'https://shop.example.test',
    )
);
$response = run_handler();
check(400 === $response['status'], 'disabled matching answers 400, got ' . $response['status']);
check('matching_disabled' === error_code($response), 'disabled matching blocks the account identify');
check(array() === $GLOBALS['remembered'], 'no identity is stored while matching is disabled');
$GLOBALS['matching_enabled'] = true;

/* Rate limit still applies to this transport. */
reset_state(
    array(
        'HTTP_X_ADC_TOKEN' => valid_token(),
        'HTTP_ORIGIN'      => 'https://shop.example.test',
    )
);
$key = 'adc_rl_' . hash('sha256', '203.0.113.7|identify_account');
$GLOBALS['transients'][$key] = 30;
$response = run_handler();
check(429 === $response['status'], 'rate limit answers 429, got ' . $response['status']);
check('rate_limited' === error_code($response), 'rate limit is shared with the REST guards');
check(array() === $GLOBALS['remembered'], 'a rate-limited request stores nothing');

echo "PASS identify-account (wp_ajax_adc_identify_account: auth, token, origin, consent, matching, rate limit)\n";
