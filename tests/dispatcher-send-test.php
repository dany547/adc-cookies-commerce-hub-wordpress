<?php
/**
 * Offline tests for ADC_Dispatcher::process_job() — every branch.
 * Stubs only (extended from dispatcher-consent-test.php): no WordPress, DB or HTTP.
 * Uses the real ADC_Event / ADC_Send_Result / ADC_Outbox_Job / ADC_Dispatcher.
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never { throw new ErrorException($message, 0, $severity, $file, $line); });
define('ABSPATH', '/offline/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);

// Controllable globals (defaults set in reset_state()).
$GLOBALS['doing_cron'] = true;
$GLOBALS['doing_ajax'] = false;
$GLOBALS['integrations_list'] = null; // null => [Fake_GA4::class]
$GLOBALS['scheduled_events'] = array();

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    if ('adc_integrations' === $hook) {
        return $GLOBALS['integrations_list'] ?? array(Fake_GA4::class);
    }
    return $value;
}
function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool { return true; }
function wp_doing_cron(): bool { return (bool) ($GLOBALS['doing_cron'] ?? true); }
function wp_doing_ajax(): bool { return (bool) ($GLOBALS['doing_ajax'] ?? false); }
function wp_schedule_single_event(int $timestamp, string $hook, array $args = array()): bool
{
    $GLOBALS['scheduled_events'][] = array($timestamp, $hook, $args);
    return true;
}

final class ADC_Settings
{
    public static function get(string $group, string $key, mixed $default = null): mixed { return $default; }
}

final class ADC_Logger
{
    public static function log(string $level, string $message, array $context = array()): void {}
    public static function scrub(string $message): string { return $message; }
}

/** Controllable effective consent: set $GLOBALS['effective_consent']. */
final class ADC_Consent
{
    public static function effective(string $cid, ?ADC_Consent_State $fallback = null): ADC_Consent_State
    {
        return $GLOBALS['effective_consent'] ?? ($fallback ?? ADC_Consent_State::denied());
    }
    public static function allows(string $category, ?ADC_Consent_State $state = null): bool
    {
        return ($state ?? self::effective(''))->allows($category);
    }
    public static function current(): ADC_Consent_State { return $GLOBALS['effective_consent'] ?? ADC_Consent_State::denied(); }
}

final class ADC_Outbox
{
    /** @var array<int, ADC_Outbox_Job> */
    public static array $jobs = array();
    /** @var array<int, array{0:int,1:string,2:int,3:string}> */
    public static array $marks = array();
    /** @var array<int, array{0:int,1:int,2:string,3:int}> */
    public static array $retries = array();

    public static function get(int $id): ?ADC_Outbox_Job { return self::$jobs[$id] ?? null; }
    /** Atomic claim stub: the calling worker wins by default; claim contention is tested in outbox-claim-test.php. */
    public static function claim(int $id): bool { return true; }
    public static function mark(int $id, string $status, int $http_code = 0, string $error = '', bool $clear_payload = false): void
    {
        self::$marks[] = array($id, $status, $http_code, $error);
        $job = self::$jobs[$id] ?? null;
        if (null !== $job) {
            self::$jobs[$id] = new ADC_Outbox_Job(
                $job->id, $job->event_id, $job->platform, $job->event_name, $job->order_id,
                $job->cid, $status, $job->attempts, $clear_payload ? null : $job->payload,
                $http_code, $error, $job->scheduled_at, $job->sent_at, $job->created_at
            );
        }
    }
    /** @return ADC_Outbox_Job[] */
    public static function pending_for_cid(string $cid): array
    {
        return array_values(array_filter(self::$jobs, static fn (ADC_Outbox_Job $j): bool => $j->cid === $cid && 'pending' === $j->status));
    }
    public static function schedule_retry(int $id, int $when, string $error, int $http_code): void
    {
        self::$retries[] = array($id, $when, $error, $http_code);
        $job = self::$jobs[$id] ?? null;
        if (null !== $job) {
            // Mirrors the real implementation: stays pending, attempts + 1.
            self::$jobs[$id] = new ADC_Outbox_Job(
                $job->id, $job->event_id, $job->platform, $job->event_name, $job->order_id,
                $job->cid, 'pending', $job->attempts + 1, $job->payload,
                $http_code, $error, self::mysql_datetime($when), $job->sent_at, $job->created_at
            );
        }
    }
    private static function mysql_datetime(int $timestamp): string { return gmdate('Y-m-d H:i:s', $timestamp); }
    public static function insert(ADC_Event $event, string $platform, int $scheduled): int { return 0; }
}

require dirname(__DIR__) . '/includes/core/interface-adc-module.php';
require dirname(__DIR__) . '/includes/core/interface-adc-integration.php';
require dirname(__DIR__) . '/includes/consent/class-adc-consent-state.php';
require dirname(__DIR__) . '/includes/core/class-adc-user-data.php';
require dirname(__DIR__) . '/includes/core/class-adc-event.php';
require dirname(__DIR__) . '/includes/core/class-adc-send-result.php';
require dirname(__DIR__) . '/includes/core/class-adc-outbox-job.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-dispatcher.php';

final class Fake_GA4 implements ADC_Integration_Interface
{
    public static int $send_count = 0;
    public static ?ADC_Send_Result $next_result = null;
    public static function id(): string { return 'ga4'; }
    public function label(): string { return 'Fake GA4'; }
    public function required_category(): string { return 'statistics'; }
    public function is_enabled(): bool { return true; }
    public function supports(string $event_name): bool { return true; }
    public function supersedes(): array { return array(); }
    public function send(ADC_Event $event, ADC_Consent_State $consent): ADC_Send_Result
    {
        self::$send_count++;
        return self::$next_result ?? ADC_Send_Result::sent(200);
    }
    public function test(): ADC_Send_Result { return ADC_Send_Result::sent(200); }
    public function browser_config(): array { return array(); }
}

final class Skip_Test extends RuntimeException {}

function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

function consent_state(bool $statistics, bool $marketing, string $cid): ADC_Consent_State
{
    return new ADC_Consent_State(false, $statistics, $marketing, true, time(), 1, $cid, 'banner');
}

function grant_all(string $cid): void
{
    $GLOBALS['effective_consent'] = consent_state(true, true, $cid);
}

/** @return array<string, mixed> Serialised ADC_Event payload. */
function valid_payload(string $cid, int $event_time): array
{
    $event = new ADC_Event(
        name: 'page_view',
        event_id: 'evt-send-test-' . $event_time,
        time: $event_time,
        origin: 'server',
        cid: $cid,
        consent: consent_state(true, true, $cid)->to_array(),
        params: array(),
    );
    return $event->to_array();
}

function make_job(int $id, string $platform, ?array $payload, int $attempts, string $cid, string $event_id = 'evt-send-test'): ADC_Outbox_Job
{
    return new ADC_Outbox_Job(
        id: $id,
        event_id: $event_id,
        platform: $platform,
        event_name: 'page_view',
        order_id: 0,
        cid: $cid,
        status: 'pending',
        attempts: $attempts,
        payload: $payload,
    );
}

function enqueue_job(ADC_Outbox_Job $job): void
{
    ADC_Outbox::$jobs[$job->id] = $job;
}

function reset_state(): void
{
    ADC_Outbox::$jobs = array();
    ADC_Outbox::$marks = array();
    ADC_Outbox::$retries = array();
    Fake_GA4::$send_count = 0;
    Fake_GA4::$next_result = null;
    $GLOBALS['doing_cron'] = true;
    $GLOBALS['doing_ajax'] = false;
    $GLOBALS['integrations_list'] = null;
    $GLOBALS['scheduled_events'] = array();
    unset($GLOBALS['effective_consent']);
}

$cid = '11111111-1111-4111-8111-111111111111';

// (1) Not a runner context: process_job() must touch nothing.
// Note: is_runner_context() checks wp_doing_cron()/wp_doing_ajax()/WP_CLI/REST_REQUEST
// only — it never consults PHP_SAPI — so flipping the two stubs to false (with
// WP_CLI/REST_REQUEST undefined in this offline process) is a faithful simulation.
function test01_not_runner_context(): void
{
    global $cid;
    reset_state();
    grant_all($cid);
    $GLOBALS['doing_cron'] = false;
    $GLOBALS['doing_ajax'] = false;
    check(!defined('WP_CLI') && !defined('REST_REQUEST'), '(1) offline process must not define WP_CLI/REST_REQUEST');
    enqueue_job(make_job(1, 'ga4', valid_payload($cid, time()), 0, $cid));
    ADC_Dispatcher::process_job(1);
    check(array() === ADC_Outbox::$marks, '(1) no mark() expected outside runner context, got ' . json_encode(ADC_Outbox::$marks));
    check(array() === ADC_Outbox::$retries, '(1) no schedule_retry() expected outside runner context');
    check(array() === $GLOBALS['scheduled_events'], '(1) no wp_schedule_single_event() expected outside runner context');
    check(0 === Fake_GA4::$send_count, '(1) send() must not be called outside runner context');
    check('pending' === ADC_Outbox::$jobs[1]->status, '(1) job must stay pending outside runner context');
}

// (2) payload = null -> dead / payload_missing.
function test02_payload_missing(): void
{
    global $cid;
    reset_state();
    grant_all($cid);
    enqueue_job(make_job(2, 'ga4', null, 0, $cid));
    ADC_Dispatcher::process_job(2);
    check(array(array(2, 'dead', 0, 'payload_missing')) === ADC_Outbox::$marks, '(2) expected dead/payload_missing, got ' . json_encode(ADC_Outbox::$marks));
    check(0 === Fake_GA4::$send_count, '(2) send() must not be called for payload_missing');
}

// (3) Payload without event_id -> dead / payload_invalid.
function test03_payload_invalid(): void
{
    global $cid;
    reset_state();
    grant_all($cid);
    $payload = valid_payload($cid, time());
    unset($payload['event_id']);
    enqueue_job(make_job(3, 'ga4', $payload, 0, $cid));
    ADC_Dispatcher::process_job(3);
    check(array(array(3, 'dead', 0, 'payload_invalid')) === ADC_Outbox::$marks, '(3) expected dead/payload_invalid, got ' . json_encode(ADC_Outbox::$marks));
    check(0 === Fake_GA4::$send_count, '(3) send() must not be called for payload_invalid');
}

// (4) Platform with no integration in adc_integrations -> skipped_disabled.
function test04_integration_missing(): void
{
    global $cid;
    reset_state();
    grant_all($cid); // Only Fake_GA4 is registered; the job targets platform "meta".
    enqueue_job(make_job(4, 'meta', valid_payload($cid, time()), 0, $cid));
    ADC_Dispatcher::process_job(4);
    check(array(array(4, 'skipped_disabled', 0, 'integration_disabled_or_gone')) === ADC_Outbox::$marks, '(4) expected skipped_disabled, got ' . json_encode(ADC_Outbox::$marks));
    check(0 === Fake_GA4::$send_count, '(4) send() must not be called for a missing integration');
}

// (5) Event 8 days old on ga4 (MAX_EVENT_AGE = 72h) -> dead / event_too_old, no send.
function test05_event_too_old(): void
{
    global $cid;
    reset_state();
    grant_all($cid);
    enqueue_job(make_job(5, 'ga4', valid_payload($cid, time() - 8 * DAY_IN_SECONDS), 0, $cid));
    ADC_Dispatcher::process_job(5);
    check(array(array(5, 'dead', 0, 'event_too_old')) === ADC_Outbox::$marks, '(5) expected dead/event_too_old, got ' . json_encode(ADC_Outbox::$marks));
    check(0 === Fake_GA4::$send_count, '(5) send() must not be called for event_too_old');
}

// (6) Integration returns sent(200) -> mark sent/200, send() exactly once.
function test06_sent(): void
{
    global $cid;
    reset_state();
    grant_all($cid);
    Fake_GA4::$next_result = ADC_Send_Result::sent(200);
    enqueue_job(make_job(6, 'ga4', valid_payload($cid, time()), 0, $cid));
    ADC_Dispatcher::process_job(6);
    check(1 === Fake_GA4::$send_count, '(6) send() must be called exactly once, got ' . Fake_GA4::$send_count);
    check(array(array(6, 'sent', 200, '')) === ADC_Outbox::$marks, '(6) expected sent/200 mark, got ' . json_encode(ADC_Outbox::$marks));
}

// (7) retry(500) with attempts=0 -> schedule_retry once, no dead mark, job scheduled.
function test07_retry_rescheduled(): void
{
    global $cid;
    reset_state();
    grant_all($cid);
    Fake_GA4::$next_result = ADC_Send_Result::retry(500, 'boom');
    enqueue_job(make_job(7, 'ga4', valid_payload($cid, time()), 0, $cid));
    $before = time();
    ADC_Dispatcher::process_job(7);
    check(1 === Fake_GA4::$send_count, '(7) send() must be called once, got ' . Fake_GA4::$send_count);
    check(1 === count(ADC_Outbox::$retries), '(7) schedule_retry() must be called exactly once, got ' . json_encode(ADC_Outbox::$retries));
    $retry = ADC_Outbox::$retries[0];
    check(7 === $retry[0] && $retry[1] >= $before + 60 && 'boom' === $retry[2] && 500 === $retry[3], '(7) schedule_retry args must be (7, ~now+60, boom, 500), got ' . json_encode($retry));
    $dead_marks = array_values(array_filter(ADC_Outbox::$marks, static fn (array $m): bool => 'dead' === $m[1]));
    check(array() === $dead_marks, '(7) mark() must NOT be called with dead on a rescheduled retry, got ' . json_encode(ADC_Outbox::$marks));
    check(1 === count($GLOBALS['scheduled_events']), '(7) schedule_job must schedule exactly one event, got ' . json_encode($GLOBALS['scheduled_events']));
    $scheduled = $GLOBALS['scheduled_events'][0];
    check(ADC_Dispatcher::JOB_HOOK === $scheduled[1] && array('job_id' => 7) === $scheduled[2] && $scheduled[0] === $retry[1], '(7) scheduled event must be adc_dispatch_job for job 7 at the retry time, got ' . json_encode($scheduled));
    check('pending' === ADC_Outbox::$jobs[7]->status && 1 === ADC_Outbox::$jobs[7]->attempts, '(7) job must stay pending with attempts incremented by schedule_retry');
}

// (8) retry(500) with attempts=5 (default ladder exhausted) -> mark dead/500.
function test08_retry_exhausted(): void
{
    global $cid;
    reset_state();
    grant_all($cid);
    Fake_GA4::$next_result = ADC_Send_Result::retry(500, 'boom');
    enqueue_job(make_job(8, 'ga4', valid_payload($cid, time()), 5, $cid));
    ADC_Dispatcher::process_job(8);
    check(1 === Fake_GA4::$send_count, '(8) send() must be called once, got ' . Fake_GA4::$send_count);
    check(array(array(8, 'dead', 500, 'boom')) === ADC_Outbox::$marks, '(8) expected dead/500/boom mark, got ' . json_encode(ADC_Outbox::$marks));
    check(array() === ADC_Outbox::$retries, '(8) schedule_retry() must not be called once the ladder is exhausted');
    check(array() === $GLOBALS['scheduled_events'], '(8) no event must be scheduled once the ladder is exhausted');
}

// (9) Integration returns skipped('nope') -> mark skipped with message nope.
function test09_skipped_result(): void
{
    global $cid;
    reset_state();
    grant_all($cid);
    Fake_GA4::$next_result = ADC_Send_Result::skipped('nope');
    enqueue_job(make_job(9, 'ga4', valid_payload($cid, time()), 0, $cid));
    ADC_Dispatcher::process_job(9);
    check(1 === Fake_GA4::$send_count, '(9) send() must be called once, got ' . Fake_GA4::$send_count);
    check(array(array(9, 'skipped', 0, 'nope')) === ADC_Outbox::$marks, '(9) expected skipped/nope mark, got ' . json_encode(ADC_Outbox::$marks));
}

// (10) Integration returning null instead of ADC_Send_Result -> dead / invalid_send_result.
// IMPOSSIBLE to exercise literally: ADC_Integration_Interface::send() is typed
// `: ADC_Send_Result` and ADC_Send_Result is final, so a fake returning null
// (or widening the return type to mixed/no type) fatals at declaration time —
// verified offline against the real interface ("Declaration ... must be
// compatible ... : ADC_Send_Result"). The instanceof branch in process_job()
// is therefore unreachable through a contract-conforming integration; a rogue
// untyped integration would raise an uncaught TypeError instead of reaching it.
function test10_invalid_send_result(): void
{
    throw new Skip_Test('(10) SKIP: null/non-ADC_Send_Result return is impossible — send() is typed : ADC_Send_Result and the class is final (declaration fatals)');
}

$tests = array(
    '01 not runner context -> untouched' => 'test01_not_runner_context',
    '02 payload null -> dead/payload_missing' => 'test02_payload_missing',
    '03 payload without event_id -> dead/payload_invalid' => 'test03_payload_invalid',
    '04 missing integration -> skipped_disabled' => 'test04_integration_missing',
    '05 event 8d old (ga4) -> dead/event_too_old' => 'test05_event_too_old',
    '06 sent(200) -> mark sent/200, one send' => 'test06_sent',
    '07 retry(500) attempts=0 -> rescheduled' => 'test07_retry_rescheduled',
    '08 retry(500) attempts=5 -> mark dead/500' => 'test08_retry_exhausted',
    '09 skipped(nope) -> mark skipped/nope' => 'test09_skipped_result',
    '10 null result -> dead/invalid_send_result' => 'test10_invalid_send_result',
);

$passed = 0;
$skipped = 0;
$failed = 0;
foreach ($tests as $name => $fn) {
    try {
        $fn();
        $passed++;
        echo "PASS {$name}\n";
    } catch (Skip_Test $e) {
        $skipped++;
        echo "SKIP {$name} — {$e->getMessage()}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL {$name} — {$e->getMessage()}\n";
    }
}

echo "Dispatcher send tests: {$passed} passed, {$skipped} skipped, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
