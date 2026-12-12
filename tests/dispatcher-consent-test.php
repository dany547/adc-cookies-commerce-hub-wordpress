<?php
/**
 * Rule-level consent_category enforcement at send time + withdrawal.
 * Stubs only: no WordPress, DB or HTTP. Uses real ADC_Event/ADC_Send_Result.
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never { throw new ErrorException($message, 0, $severity, $file, $line); });
define('ABSPATH', '/offline/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    if ('adc_integrations' === $hook) {
        return array(Fake_GA4::class);
    }
    return $value;
}
function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool { return true; }
function wp_doing_cron(): bool { return true; }
function wp_doing_ajax(): bool { return false; }
function wp_schedule_single_event(int $timestamp, string $hook, array $args = array()): bool { return true; }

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

    public static function get(int $id): ?ADC_Outbox_Job { return self::$jobs[$id] ?? null; }
    /** Atomic claim stub: one worker wins by default (claim behaviour is covered by outbox-claim-test.php). */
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
    public static function schedule_retry(int $id, int $when, string $error, int $http_code): void {}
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
    public static function id(): string { return 'ga4'; }
    public function label(): string { return 'Fake GA4'; }
    public function required_category(): string { return 'statistics'; }
    public function is_enabled(): bool { return true; }
    public function supports(string $event_name): bool { return true; }
    public function supersedes(): array { return array(); }
    public function send(ADC_Event $event, ADC_Consent_State $consent): ADC_Send_Result
    {
        self::$send_count++;
        return ADC_Send_Result::sent(200);
    }
    public function test(): ADC_Send_Result { return ADC_Send_Result::sent(200); }
    public function browser_config(): array { return array(); }
}

function check(bool $ok, string $message): void { if (!$ok) { throw new RuntimeException($message); } }

function consent_state(bool $statistics, bool $marketing, string $cid): ADC_Consent_State
{
    return new ADC_Consent_State(false, $statistics, $marketing, true, time(), 1, $cid, 'banner');
}

function make_job(int $id, string $cid, array $params, bool $with_params = true): ADC_Outbox_Job
{
    $event = new ADC_Event(
        name: 'custom_phone_click',
        event_id: 'evt-' . $id . '-abcdef',
        time: time(),
        origin: 'browser',
        cid: $cid,
        consent: consent_state(true, true, $cid)->to_array(),
        params: $with_params ? $params : array(),
    );
    $payload = $event->to_array();
    if (!$with_params) {
        unset($payload['params']);
    }
    return new ADC_Outbox_Job($id, $event->event_id, 'ga4', $event->name, 0, $cid, 'pending', 0, $payload);
}

function reset_state(): void
{
    ADC_Outbox::$jobs = array();
    ADC_Outbox::$marks = array();
    Fake_GA4::$send_count = 0;
}

$cid = '11111111-1111-4111-8111-111111111111';

// (a) GA4 (statistics) + rule category marketing, consent only statistics -> skipped at send time, no send().
reset_state();
$GLOBALS['effective_consent'] = consent_state(true, false, $cid);
ADC_Outbox::$jobs[1] = make_job(1, $cid, array('consent_category' => 'marketing'));
ADC_Dispatcher::process_job(1);
check(0 === Fake_GA4::$send_count, '(a) send() must not be called when rule consent revoked');
check(array(array(1, 'skipped_no_consent', 0, 'rule_consent_revoked_at_send_time')) === ADC_Outbox::$marks, '(a) expected skipped_no_consent/rule_consent_revoked_at_send_time, got ' . json_encode(ADC_Outbox::$marks));

// (b) Same job with marketing granted -> send() called once.
reset_state();
$GLOBALS['effective_consent'] = consent_state(true, true, $cid);
ADC_Outbox::$jobs[2] = make_job(2, $cid, array('consent_category' => 'marketing'));
ADC_Dispatcher::process_job(2);
check(1 === Fake_GA4::$send_count, '(b) send() must be called once when both categories granted');
check(array(array(2, 'sent', 200, '')) === ADC_Outbox::$marks, '(b) expected sent mark, got ' . json_encode(ADC_Outbox::$marks));

// (c) cancel_pending(['marketing']): cancels GA4 job with rule marketing, not job without consent_category.
reset_state();
$GLOBALS['effective_consent'] = consent_state(true, true, $cid);
ADC_Outbox::$jobs[3] = make_job(3, $cid, array('consent_category' => 'marketing'));
ADC_Outbox::$jobs[4] = make_job(4, $cid, array());
$cancelled = ADC_Dispatcher::cancel_pending($cid, array('marketing'));
check(1 === $cancelled, '(c) exactly one job must be cancelled, got ' . $cancelled);
check(array(array(3, 'skipped_no_consent', 0, 'consent_withdrawn')) === ADC_Outbox::$marks, '(c) only job 3 must be marked consent_withdrawn, got ' . json_encode(ADC_Outbox::$marks));
check('pending' === ADC_Outbox::$jobs[4]->status, '(c) job without consent_category must stay pending');

// (d) Payload without params -> old behaviour, no exceptions (sends when statistics granted).
reset_state();
$GLOBALS['effective_consent'] = consent_state(true, false, $cid);
ADC_Outbox::$jobs[5] = make_job(5, $cid, array(), false);
ADC_Dispatcher::process_job(5);
check(1 === Fake_GA4::$send_count, '(d) payload without params must keep old behaviour (send on statistics)');
ADC_Outbox::$jobs[6] = make_job(6, $cid, array(), false);
$cancelled_d = ADC_Dispatcher::cancel_pending($cid, array('marketing'));
check(0 === $cancelled_d, '(d) cancel_pending on payload without params must not cancel on marketing revoke');

echo "Dispatcher consent tests passed.\n";
