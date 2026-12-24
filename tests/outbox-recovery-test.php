<?php
/**
 * Offline recovery tests for F1: client event_id collision guard (P1.1)
 * and orphaned pending outbox rows (P1.3).
 *
 * Covers: ADC_Event_Id::is_client_valid(), handle_event wiring
 * (purchase.1234 -> 400, no outbox row), ADC_Outbox::overdue_pending()
 * (200 cap, ASC), purge keyed on scheduled_at for pending, the
 * 15-minute sweep (no duplicate when an action is already scheduled,
 * future retries untouched, scheduled_at untouched, just-reclaimed
 * ids excluded) and schedule_job() failure handling on both branches.
 * Action Scheduler is unverified ([NV]) — both branches are exercised
 * with stubs; the AS branch runs in child processes of this same file
 * (`--as-zero` / `--as-throws` / `--as-ok`) because a process cannot
 * undefine the ActionScheduler class for the WP-Cron branch.
 *
 * @package ADC_Marketing
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
define('ABSPATH', '/offline/');
define('DAY_IN_SECONDS', 86400);
define('HOUR_IN_SECONDS', 3600);
define('MINUTE_IN_SECONDS', 60);
define('WEEK_IN_SECONDS', 604800);
define('ARRAY_A', 'ARRAY_A');

$GLOBALS['adc_mode'] = $argv[1] ?? '';
$GLOBALS['doing_cron'] = true;
$GLOBALS['doing_ajax'] = false;
$GLOBALS['wp_scheduled'] = array();   // wp_schedule_single_event successes/attempts: [ts, hook, args, wp_error]
$GLOBALS['wp_recurring'] = array();   // wp_schedule_event args lists
$GLOBALS['wp_attempts'] = array();    // every wp_schedule_single_event call
$GLOBALS['wpcron_mode'] = 'ok';       // ok|duplicate|error|false
$GLOBALS['as_scheduled'] = array();   // [ts, hook, args, group]
$GLOBALS['registrations'] = array();
$GLOBALS['tracked_events'] = array();
$GLOBALS['transients'] = array();
$GLOBALS['effective_consent'] = null;

if (str_starts_with((string) $GLOBALS['adc_mode'], '--as-')) {
    eval('class ActionScheduler {}');
}

// ---------------------------------------------------------------------------
// WordPress / plugin stubs
// ---------------------------------------------------------------------------
function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    if ('adc_integrations' === $hook) {
        return array(Fake_GA4::class);
    }

    return $value;
}
function add_action(string $hook, callable|array|string $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['registrations'][] = array('action', $hook, $callback);

    return true;
}
function add_filter(string $hook, callable|array|string $callback, int $priority = 10, int $accepted_args = 1): bool
{
    $GLOBALS['registrations'][] = array('filter', $hook, $callback);

    return true;
}
function do_action(string $hook, mixed ...$args): void
{
    if ('adc_track_event' === $hook) {
        $GLOBALS['tracked_events'][] = $args[0] ?? null;
    }
}
function wp_doing_cron(): bool { return (bool) ($GLOBALS['doing_cron'] ?? true); }
function wp_doing_ajax(): bool { return (bool) ($GLOBALS['doing_ajax'] ?? false); }
function sanitize_key(string $key): string { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $key) ?? ''); }
function sanitize_text_field(string $value): string { return trim($value); }
function __($text, $domain = '') { return $text; }
function wp_salt(string $scheme = 'auth'): string { return 'test-salt'; }
function get_transient(string $key): mixed { return $GLOBALS['transients'][$key] ?? false; }
function set_transient(string $key, mixed $value, int $ttl = 0): bool { $GLOBALS['transients'][$key] = $value; return true; }
function rest_ensure_response(mixed $data): Recovery_Test_Response { return new Recovery_Test_Response(); }
function is_wp_error(mixed $thing): bool { return $thing instanceof WP_Error; }
function wp_json_encode(mixed $value): string { return (string) json_encode($value); }
function get_user_by(string $field, mixed $value): bool { return false; }

function wp_schedule_single_event(mixed $timestamp = 0, mixed $hook = '', mixed $args = array(), mixed $wp_error = false): mixed
{
    $GLOBALS['wp_attempts'][] = array($timestamp, $hook, $args, $wp_error);

    switch ($GLOBALS['wpcron_mode'] ?? 'ok') {
        case 'duplicate':
            return new WP_Error('duplicate', 'duplicate');
        case 'error':
            return new WP_Error('schedule_failed', 'schedule_failed');
        case 'false':
            return false;
        default:
            $GLOBALS['wp_scheduled'][] = array($timestamp, $hook, $args, $wp_error);

            return true;
    }
}

function wp_next_scheduled(mixed $hook = '', mixed $args = array()): mixed
{
    foreach ($GLOBALS['wp_scheduled'] as $entry) {
        if ($entry[1] === $hook && (array() === $args || $args === $entry[2])) {
            return $entry[0];
        }
    }
    foreach ($GLOBALS['wp_recurring'] as $entry) {
        if (($entry[2] ?? null) === $hook && array() === $args) {
            return $entry[0];
        }
    }

    return false;
}

function wp_schedule_event(mixed ...$args): bool
{
    $GLOBALS['wp_recurring'][] = $args;

    return true;
}

function as_schedule_single_action(mixed $timestamp, mixed $hook, mixed $args = array(), mixed $group = '', mixed $unique = false): mixed
{
    if ('--as-throws' === ($GLOBALS['adc_mode'] ?? '')) {
        throw new RuntimeException('AS unavailable (stub)');
    }
    if ('--as-zero' === ($GLOBALS['adc_mode'] ?? '')) {
        return 0;
    }
    $GLOBALS['as_scheduled'][] = array($timestamp, $hook, $args, $group);

    return 1000 + count($GLOBALS['as_scheduled']);
}

function as_next_scheduled_action(mixed $hook, mixed $args = array(), mixed $group = ''): mixed
{
    foreach ($GLOBALS['as_scheduled'] as $entry) {
        if ($entry[1] === $hook && $entry[2] === $args) {
            return $entry[0];
        }
    }

    return false;
}

final class WP_Error
{
    public function __construct(private string $code, private string $message = '', private array $data = array()) {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
    public function get_error_data(): array { return $this->data; }
}

final class Recovery_Test_Response
{
    public int $status = 200;
    public array $headers = array();
    public function set_status(int $status): void { $this->status = $status; }
    public function header(string $key, string $value): void { $this->headers[$key] = $value; }
}

final class WP_REST_Request
{
    public function __construct(private string $body, private array $headers = array()) {}
    public function get_body(): string { return $this->body; }
    public function get_header(string $name): ?string { return $this->headers[$name] ?? null; }
}

final class ADC_Settings
{
    public static function get(string $group, string $key, mixed $default = null): mixed { return $default; }
}

final class ADC_Logger
{
    /** @var array<int, array{0:string,1:string,2:array}> */
    public static array $logs = array();

    public static function log(string $level, string $message, array $context = array()): void
    {
        self::$logs[] = array($level, $message, $context);
    }

    public static function scrub(string $message): string { return $message; }
}

/** Controllable effective consent (send-time re-check). */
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

/**
 * Fake $wpdb: in-memory outbox rows; applies the plugin's prepared
 * UPDATE/DELETE/SELECT(col) statements (prepare() inlines placeholders).
 */
final class RecoveryFakeWpdb
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public int $insert_id = 0;

    /** @var array<int, array<string, mixed>> */
    public array $rows = array();
    /** @var string[] */
    public array $queries = array();
    public bool $claims_win = true;

    public function prepare(string $sql, mixed ...$args): string
    {
        if (1 === count($args) && is_array($args[0])) {
            $args = array_values($args[0]);
        }

        $out = '';
        $i   = 0;
        $len = strlen($sql);
        for ($p = 0; $p < $len; $p++) {
            if ('%' === $sql[$p] && $p + 1 < $len) {
                $type  = $sql[$p + 1];
                $value = $args[$i++] ?? null;
                if ('d' === $type) {
                    $out .= (string) (int) $value;
                    $p++;
                    continue;
                }
                if ('s' === $type) {
                    $out .= "'" . str_replace("'", "''", (string) $value) . "'";
                    $p++;
                    continue;
                }
                if ('f' === $type) {
                    $out .= (string) (float) $value;
                    $p++;
                    continue;
                }
            }
            $out .= $sql[$p];
        }

        return $out;
    }

    public function query(string $sql): int
    {
        $this->queries[] = $sql;

        // claim(): pending -> processing guarded by status='pending'.
        if (preg_match("/^UPDATE \S+ SET status = 'processing', scheduled_at = '[^']*' WHERE id = (\d+) AND status = 'pending'$/s", $sql, $m)) {
            $id = (int) $m[1];
            if (!$this->claims_win || 'pending' !== ($this->rows[$id]['status'] ?? '')) {
                return 0;
            }
            $this->rows[$id]['status']       = 'processing';
            $this->rows[$id]['scheduled_at'] = gmdate('Y-m-d H:i:s');

            return 1;
        }

        // reclaim_stale(): processing older than cutoff -> pending.
        if (preg_match("/^UPDATE \S+ SET status = 'pending' WHERE status = 'processing' AND scheduled_at < '([^']+)'$/s", $sql, $m)) {
            $affected = 0;
            foreach ($this->rows as $id => $row) {
                if ('processing' === ($row['status'] ?? '') && strcmp((string) $row['scheduled_at'], $m[1]) < 0) {
                    $this->rows[$id]['status'] = 'pending';
                    $affected++;
                }
            }

            return $affected;
        }

        // purge(): sent(created_at) / terminal(created_at) / pending(scheduled_at).
        if (str_contains($sql, 'DELETE FROM')) {
            preg_match_all("/\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}/", $sql, $dm);
            $cuts       = $dm[0];
            $sent_cut   = $cuts[0] ?? '';
            $dead_cut   = $cuts[1] ?? '';
            $pend_cut   = $cuts[2] ?? $dead_cut;
            $deleted    = 0;
            foreach ($this->rows as $id => $row) {
                $status = (string) ($row['status'] ?? '');
                $hit    = ('sent' === $status && strcmp((string) ($row['created_at'] ?? ''), $sent_cut) < 0)
                    || (in_array($status, array('dead', 'skipped', 'skipped_no_consent', 'skipped_disabled'), true) && strcmp((string) ($row['created_at'] ?? ''), $dead_cut) < 0)
                    || ('pending' === $status && str_contains($sql, "status = 'pending' AND scheduled_at <") && strcmp((string) ($row['scheduled_at'] ?? ''), $pend_cut) < 0);
                if ($hit) {
                    unset($this->rows[$id]);
                    $deleted++;
                }
            }

            return $deleted;
        }

        if (str_contains($sql, 'INSERT INTO')) {
            $this->insert_id = count($this->rows) + 1000;

            return 1;
        }

        // mark() / schedule_retry(): generic UPDATE ... WHERE id = N.
        if (preg_match("/^UPDATE\s+\S+\s+SET\s+status = '([a-z_]+)'/s", $sql, $m) && preg_match("/WHERE (?:.* )?id = (\d+)$/s", $sql, $row_match)) {
            $id = (int) $row_match[1];
            if (!isset($this->rows[$id])) {
                return 0;
            }
            $this->rows[$id]['status'] = $m[1];
            if (str_contains($sql, 'attempts = attempts + 1') || str_contains($sql, 'attempts + 1')) {
                $this->rows[$id]['attempts'] = (int) ($this->rows[$id]['attempts'] ?? 0) + 1;
            }
            if (preg_match("/scheduled_at = '([^']+)'/", $sql, $sm)) {
                $this->rows[$id]['scheduled_at'] = $sm[1];
            }
            if (str_contains($sql, 'payload = NULL')) {
                $this->rows[$id]['payload'] = null;
            }
            if ('sent' === $m[1]) {
                $this->rows[$id]['sent_at'] = gmdate('Y-m-d H:i:s');
            }

            return 1;
        }

        return 0;
    }

    public function get_row(string $sql, string $output = 'OBJECT'): ?array
    {
        if (preg_match('/WHERE id = (\d+)/', $sql, $m)) {
            return $this->rows[(int) $m[1]] ?? null;
        }

        return null;
    }

    /** @return string[] */
    public function get_col(string $sql): array
    {
        $this->queries[] = $sql;

        if (preg_match("/^SELECT id FROM \S+ WHERE status = 'pending' AND scheduled_at < '([^']+)' ORDER BY id ASC LIMIT 200$/s", $sql, $m)) {
            $ids = array();
            foreach ($this->rows as $id => $row) {
                if ('pending' === ($row['status'] ?? '') && strcmp((string) $row['scheduled_at'], $m[1]) < 0) {
                    $ids[] = (int) $id;
                }
            }
            sort($ids, SORT_NUMERIC);
            $ids = array_slice($ids, 0, 200);

            return array_map('strval', $ids);
        }

        if (preg_match("/^SELECT id FROM \S+ WHERE status = 'processing' AND scheduled_at < '([^']+)'$/s", $sql, $m)) {
            $ids = array();
            foreach ($this->rows as $id => $row) {
                if ('processing' === ($row['status'] ?? '') && strcmp((string) $row['scheduled_at'], $m[1]) < 0) {
                    $ids[] = (string) $id;
                }
            }

            return $ids;
        }

        return array();
    }

    /** @return array<int, array<string, mixed>> */
    public function get_results(string $sql, string $output = 'OBJECT'): array { return array(); }
}

$wpdb = new RecoveryFakeWpdb();
$GLOBALS['wpdb'] = $wpdb;

require dirname(__DIR__) . '/includes/core/interface-adc-module.php';
require dirname(__DIR__) . '/includes/core/interface-adc-integration.php';
require dirname(__DIR__) . '/includes/consent/class-adc-consent-state.php';
require dirname(__DIR__) . '/includes/core/class-adc-user-data.php';
require dirname(__DIR__) . '/includes/core/class-adc-event.php';
require dirname(__DIR__) . '/includes/core/class-adc-event-id.php';
require dirname(__DIR__) . '/includes/core/class-adc-send-result.php';
require dirname(__DIR__) . '/includes/core/class-adc-outbox-job.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-outbox.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-dispatcher.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-retention.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-tracking-rest.php';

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

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function grant_consent(string $cid): ADC_Consent_State
{
    return new ADC_Consent_State(false, true, true, true, time(), 1, $cid, 'banner');
}

function seed_row(int $id, string $status, string $scheduled_at, ?string $created_at = null, ?array $payload = null): void
{
    $wpdb = $GLOBALS['wpdb'];
    $wpdb->rows[$id] = array(
        'id'           => $id,
        'event_id'     => 'evt-rec-' . $id,
        'platform'     => 'ga4',
        'event_name'   => 'page_view',
        'order_id'     => 0,
        'cid'          => '11111111-1111-4111-8111-111111111111',
        'status'       => $status,
        'attempts'     => 0,
        'payload'      => null === $payload ? '' : (string) json_encode($payload),
        'http_code'    => 0,
        'last_error'   => '',
        'scheduled_at' => $scheduled_at,
        'sent_at'      => 'sent' === $status ? $scheduled_at : null,
        'created_at'   => $created_at ?? $scheduled_at,
    );
}

function valid_payload(int $id): array
{
    $cid   = '11111111-1111-4111-8111-111111111111';
    $event = new ADC_Event(
        name: 'page_view',
        event_id: 'evt-rec-' . $id,
        time: time(),
        origin: 'server',
        cid: $cid,
        consent: grant_consent($cid)->to_array(),
        params: array(),
    );

    return $event->to_array();
}

function reset_state(): void
{
    $wpdb                    = $GLOBALS['wpdb'];
    $wpdb->rows              = array();
    $wpdb->queries           = array();
    $wpdb->claims_win        = true;
    Fake_GA4::$send_count    = 0;
    Fake_GA4::$next_result   = null;
    ADC_Logger::$logs        = array();
    $GLOBALS['wp_scheduled'] = array();
    $GLOBALS['wp_attempts']  = array();
    $GLOBALS['wp_recurring'] = array();
    $GLOBALS['wpcron_mode']  = 'ok';
    $GLOBALS['as_scheduled'] = array();
    $GLOBALS['registrations'] = array();
    $GLOBALS['tracked_events'] = array();
    $GLOBALS['transients']   = array();
    $GLOBALS['doing_cron']   = true;
    $GLOBALS['doing_ajax']   = false;
    $GLOBALS['effective_consent'] = grant_consent('11111111-1111-4111-8111-111111111111');
}

/** @return array<int, array{0:string,1:string,2:array}> */
function error_logs(): array
{
    return array_values(array_filter(ADC_Logger::$logs, static fn (array $e): bool => 'error' === $e[0]));
}

function run_retry_case(int $id): void
{
    seed_row($id, 'pending', gmdate('Y-m-d H:i:s'), null, valid_payload($id));
    Fake_GA4::$next_result = ADC_Send_Result::retry(500, 'boom');
    ADC_Dispatcher::process_job($id);
}

// ---------------------------------------------------------------------------
// Child mode (Action Scheduler branch) — spawned by the parent run.
// ---------------------------------------------------------------------------
function child_tests(): int
{
    $mode = (string) ($GLOBALS['adc_mode'] ?? '');
    $passed = 0;
    $failed = 0;
    $run = static function (string $name, callable $fn) use (&$passed, &$failed): void {
        try {
            $fn();
            $passed++;
            echo "PASS [child {$name}]\n";
        } catch (Throwable $e) {
            $failed++;
            echo "FAIL [child {$name}] — {$e->getMessage()} @ {$e->getFile()}:{$e->getLine()}\n";
        }
    };

    if ('--as-zero' === $mode || '--as-throws' === $mode) {
        $run('schedule failure via retry is logged, not thrown', static function (): void {
            reset_state();
            run_retry_case(700);
            $errors = error_logs();
            check(array() !== $errors, 'AS failure must log an error');
            check(700 === (int) ($errors[0][2]['job_id'] ?? 0), 'error log must carry job_id, got ' . json_encode($errors));
            $wpdb = $GLOBALS['wpdb'];
            check('pending' === $wpdb->rows[700]['status'], 'row must stay pending after retry scheduling failure');
            check(1 === (int) $wpdb->rows[700]['attempts'], 'schedule_retry must have been applied');
        });
        $run('sweep returns 0 when AS scheduling fails', static function (): void {
            reset_state();
            seed_row(701, 'pending', gmdate('Y-m-d H:i:s', time() - 3600));
            check(0 === ADC_Retention::sweep_overdue_pending(), 'sweep must report 0 rescheduled on AS failure');
            check(array() !== error_logs(), 'sweep AS failure must log an error');
        });
    }

    if ('--as-ok' === $mode) {
        $run('schedule success via retry: no error log', static function (): void {
            reset_state();
            run_retry_case(710);
            check(array() === error_logs(), 'AS success must not log errors, got ' . json_encode(error_logs()));
            check(1 === count($GLOBALS['as_scheduled']), 'exactly one AS action must be scheduled');
            $action = $GLOBALS['as_scheduled'][0];
            check(ADC_Dispatcher::JOB_HOOK === $action[1] && array('job_id' => 710) === $action[2] && ADC_Dispatcher::GROUP === $action[3], 'AS action must be the dispatch job for 710, got ' . json_encode($action));
        });
        $run('sweep: existing AS action blocks duplicate, second sweep no-op', static function (): void {
            reset_state();
            $old = gmdate('Y-m-d H:i:s', time() - 3600);
            seed_row(711, 'pending', $old);
            seed_row(712, 'pending', $old);
            $GLOBALS['as_scheduled'][] = array(time() - 60, ADC_Dispatcher::JOB_HOOK, array('job_id' => 711), ADC_Dispatcher::GROUP);
            check(1 === ADC_Retention::sweep_overdue_pending(), 'only the row without an action must be rescheduled');
            check(2 === count($GLOBALS['as_scheduled']), '711 must keep its pre-existing action, 712 gets one');
            check(0 === ADC_Retention::sweep_overdue_pending(), 'second sweep must schedule nothing (actions pending)');
            check(2 === count($GLOBALS['as_scheduled']), 'no duplicate AS actions may accumulate');
            check($old === $GLOBALS['wpdb']->rows[712]['scheduled_at'], 'sweep must not move scheduled_at');
        });
    }

    echo "Child {$mode}: {$passed} passed, {$failed} failed.\n";

    return $failed > 0 ? 1 : 0;
}

if (str_starts_with((string) ($GLOBALS['adc_mode'] ?? ''), '--as-')) {
    exit(child_tests());
}

// ---------------------------------------------------------------------------
// Main (WP-Cron branch) tests
// ---------------------------------------------------------------------------
function test_is_client_valid(): void
{
    check(!ADC_Event_Id::is_client_valid('purchase.1234'), 'purchase.1234 must be rejected for clients (dot reserved for server)');
    check(!ADC_Event_Id::is_client_valid('refund.1'), 'refund.1 must be rejected for clients');
    check(!ADC_Event_Id::is_client_valid('sign_up.42'), 'sign_up.42 must be rejected for clients');
    check(!ADC_Event_Id::is_client_valid("adc_0123456789abcdef\n"), 'trailing newline must be rejected (\\z anchor)');
    check(!ADC_Event_Id::is_client_valid('short12'), 'ids under 8 chars must be rejected');
    check(!ADC_Event_Id::is_client_valid('has space12345'), 'spaces must be rejected');
    check(ADC_Event_Id::is_client_valid('adc_0123456789abcdef'), 'adc_ + 16 hex must be accepted');
    check(ADC_Event_Id::is_client_valid('evt-abcdef123456'), 'evt-... browser id must be accepted');
    check(ADC_Event_Id::is_valid('purchase.1234'), 'is_valid() must stay unchanged (server ids still valid)');
}

function test_handle_event_rejects_server_id(): void
{
    reset_state();
    $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
    $token   = hash_hmac('sha256', (string) (int) floor(time() / WEEK_IN_SECONDS), wp_salt('nonce'));
    $body    = (string) json_encode(array('event_id' => 'purchase.1234', 'name' => 'purchase', 'items' => array(), 'params' => array()));
    $request = new WP_REST_Request($body, array('X-ADC-Token' => $token));

    $result = ADC_Tracking_Rest::handle_event($request);

    check($result instanceof WP_Error, 'handle_event with purchase.1234 must return WP_Error, got ' . var_export($result, true));
    check('invalid_event_id' === $result->get_error_code(), 'error code must be invalid_event_id, got ' . $result->get_error_code());
    check(400 === (int) ($result->get_error_data()['status'] ?? 0), 'status must be 400');
    check(array() === $GLOBALS['tracked_events'], 'no adc_track_event may fire for a rejected client id');
    $wpdb = $GLOBALS['wpdb'];
    check(array() === $wpdb->rows, 'no outbox row may be created for a rejected client id');
    $inserts = array_values(array_filter($wpdb->queries, static fn (string $q): bool => str_contains($q, 'INSERT INTO')));
    check(array() === $inserts, 'no outbox INSERT may run, got ' . json_encode($inserts));
}

function test_overdue_pending_limit_and_order(): void
{
    reset_state();
    $overdue = gmdate('Y-m-d H:i:s', time() - 3600);
    for ($id = 1000; $id < 1205; $id++) {
        seed_row($id, 'pending', $overdue);
    }
    seed_row(2001, 'pending', gmdate('Y-m-d H:i:s', time() + 3600));   // retry in the future
    seed_row(2002, 'pending', gmdate('Y-m-d H:i:s', time() - 30));     // inside the 60s floor
    seed_row(2003, 'processing', $overdue);
    seed_row(2004, 'sent', $overdue);

    $ids = ADC_Outbox::overdue_pending();

    check(200 === count($ids), 'overdue_pending must cap at 200, got ' . count($ids));
    check(1000 === $ids[0] && 1199 === $ids[199], 'oldest ids first in ASC order, got first=' . $ids[0] . ' last=' . $ids[199]);
    $sorted = $ids;
    sort($sorted, SORT_NUMERIC);
    check($sorted === $ids, 'ids must be sorted ASC');
    check(!in_array(2001, $ids, true) && !in_array(2002, $ids, true) && !in_array(2003, $ids, true) && !in_array(2004, $ids, true), 'future/insufficiently-old/processing/sent rows must be excluded');

    $wpdb  = $GLOBALS['wpdb'];
    $sql   = end($wpdb->queries);
    check(str_contains((string) $sql, 'LIMIT 200') && str_contains((string) $sql, 'ORDER BY id ASC'), 'SQL must carry ORDER BY id ASC LIMIT 200, got: ' . $sql);
}

function test_purge_pending_by_scheduled_at(): void
{
    reset_state();
    $now = time();
    seed_row(301, 'pending', gmdate('Y-m-d H:i:s', $now - 40 * DAY_IN_SECONDS)); // old scheduled -> purged
    seed_row(302, 'pending', gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $now - 40 * DAY_IN_SECONDS)); // manually retried: fresh scheduled -> kept
    seed_row(303, 'pending', gmdate('Y-m-d H:i:s', $now + 3600), gmdate('Y-m-d H:i:s', $now - 40 * DAY_IN_SECONDS)); // future retry -> kept
    seed_row(304, 'sent', gmdate('Y-m-d H:i:s', $now - 20 * DAY_IN_SECONDS)); // old sent -> purged
    seed_row(305, 'sent', gmdate('Y-m-d H:i:s', $now - 2 * DAY_IN_SECONDS)); // recent sent -> kept
    seed_row(306, 'dead', gmdate('Y-m-d H:i:s', $now - 40 * DAY_IN_SECONDS)); // old dead -> purged
    seed_row(307, 'dead', gmdate('Y-m-d H:i:s', $now - 2 * DAY_IN_SECONDS)); // recent dead -> kept

    check(3 === ADC_Outbox::purge(14, 30), 'purge must delete exactly pending-old + sent-old + dead-old');
    $wpdb = $GLOBALS['wpdb'];
    check(!isset($wpdb->rows[301]) && !isset($wpdb->rows[304]) && !isset($wpdb->rows[306]), 'old pending/sent/dead rows must be gone');
    check(isset($wpdb->rows[302]) && isset($wpdb->rows[303]) && isset($wpdb->rows[305]) && isset($wpdb->rows[307]), 'freshly rescheduled pending and recent rows must survive');

    $sql = end($wpdb->queries);
    check(str_contains((string) $sql, "status = 'pending' AND scheduled_at <"), 'purge SQL must key pending on scheduled_at, got: ' . $sql);
}

function test_sweep_wpcron_no_duplicate_and_future_untouched(): void
{
    reset_state();
    $old = gmdate('Y-m-d H:i:s', time() - 3600);
    seed_row(50, 'pending', $old);
    seed_row(51, 'pending', gmdate('Y-m-d H:i:s', time() + 3600));
    seed_row(52, 'pending', $old);
    $GLOBALS['wp_scheduled'][] = array(time() - 10, ADC_Dispatcher::JOB_HOOK, array('job_id' => 52), true);

    check(1 === ADC_Retention::sweep_overdue_pending(), 'only the orphaned row without a scheduled action is rescheduled');
    check(2 === count($GLOBALS['wp_scheduled']), 'job 50 gets exactly one new action (52 already had one)');
    $last = end($GLOBALS['wp_scheduled']);
    check(ADC_Dispatcher::JOB_HOOK === $last[1] && array('job_id' => 50) === $last[2] && true === $last[3], 'sweep must schedule via WP-Cron with $wp_error=true, got ' . json_encode($last));
    check($old === $GLOBALS['wpdb']->rows[50]['scheduled_at'], 'sweep must not move scheduled_at');
    check('pending' === $GLOBALS['wpdb']->rows[51]['status'], 'future retry row must be untouched');

    check(0 === ADC_Retention::sweep_overdue_pending(), 'a second consecutive sweep must schedule nothing');
    check(2 === count($GLOBALS['wp_scheduled']), 'no duplicate action may be added by the second sweep');
}

function test_sweep_excludes_given_ids(): void
{
    reset_state();
    seed_row(62, 'pending', gmdate('Y-m-d H:i:s', time() - 3600));

    check(0 === ADC_Retention::sweep_overdue_pending(array(62)), 'excluded ids must be skipped');
    check(array() === $GLOBALS['wp_scheduled'], 'nothing may be scheduled for excluded ids');
    check(1 === ADC_Retention::sweep_overdue_pending(), 'the same row is swept when not excluded');
}

function test_handle_outbox_sweep_combined(): void
{
    reset_state();
    seed_row(60, 'processing', gmdate('Y-m-d H:i:s', time() - 2000)); // stuck claim
    seed_row(61, 'pending', gmdate('Y-m-d H:i:s', time() - 3600));    // orphaned pending

    ADC_Retention::handle_outbox_sweep();

    $wpdb = $GLOBALS['wpdb'];
    check('pending' === $wpdb->rows[60]['status'], 'stuck claim must be back to pending');
    $for60 = array_values(array_filter($GLOBALS['wp_scheduled'], static fn (array $e): bool => array('job_id' => 60) === $e[2]));
    $for61 = array_values(array_filter($GLOBALS['wp_scheduled'], static fn (array $e): bool => array('job_id' => 61) === $e[2]));
    check(1 === count($for60), 'reclaimed row must get exactly one dispatch, got ' . count($for60));
    check(1 === count($for61), 'orphaned pending row must get exactly one dispatch, got ' . count($for61));
}

function test_wpcron_schedule_outcomes(): void
{
    // ok
    reset_state();
    $GLOBALS['wpcron_mode'] = 'ok';
    run_retry_case(401);
    check(array() === error_logs(), 'WP-Cron ok must not log errors, got ' . json_encode(error_logs()));
    check(!empty(wp_next_scheduled(ADC_Dispatcher::JOB_HOOK, array('job_id' => 401))), 'WP-Cron ok must leave a scheduled event');
    $attempt = $GLOBALS['wp_attempts'][0] ?? null;
    check(null !== $attempt && true === $attempt[3], 'wp_schedule_single_event must be called with $wp_error=true');

    // duplicate WP_Error is benign
    reset_state();
    $GLOBALS['wpcron_mode'] = 'duplicate';
    run_retry_case(402);
    check(array() === error_logs(), 'WP-Cron duplicate must not be logged as error, got ' . json_encode(error_logs()));
    check('pending' === $GLOBALS['wpdb']->rows[402]['status'], 'row stays pending on duplicate');

    // other WP_Error is a failure
    reset_state();
    $GLOBALS['wpcron_mode'] = 'error';
    run_retry_case(403);
    $errors = error_logs();
    check(array() !== $errors && 403 === (int) ($errors[0][2]['job_id'] ?? 0), 'WP-Cron WP_Error must log error with job_id, got ' . json_encode($errors));

    // false is a failure
    reset_state();
    $GLOBALS['wpcron_mode'] = 'false';
    run_retry_case(404);
    $errors = error_logs();
    check(array() !== $errors && 404 === (int) ($errors[0][2]['job_id'] ?? 0), 'WP-Cron false must log error with job_id, got ' . json_encode($errors));
}

function test_cron_registration(): void
{
    reset_state();
    $schedules = ADC_Retention::cron_schedules(array('hourly' => array('interval' => 3600)));
    check(900 === (int) ($schedules['adc_fifteen_minutes']['interval'] ?? 0), 'adc_fifteen_minutes must be 900s');
    check(isset($schedules['hourly']), 'existing schedules must be preserved');

    ADC_Retention::boot();
    $hooks = array_map(static fn (array $r): string => $r[1], $GLOBALS['registrations']);
    check(in_array(ADC_Retention::SWEEP_HOOK, $hooks, true), 'boot must register the adc_outbox_sweep action');
    check(in_array('cron_schedules', $hooks, true), 'boot must register the cron_schedules filter');

    reset_state();
    ADC_Retention::schedule_cron();
    check(2 === count($GLOBALS['wp_recurring']), 'schedule_cron must schedule daily cleanup + 15-min sweep, got ' . json_encode($GLOBALS['wp_recurring']));
    $recurrences = array_map(static fn (array $e): string => (string) ($e[1] ?? ''), $GLOBALS['wp_recurring']);
    check(in_array('adc_fifteen_minutes', $recurrences, true), 'sweep must use the adc_fifteen_minutes recurrence');
    ADC_Retention::schedule_cron();
    check(2 === count($GLOBALS['wp_recurring']), 'schedule_cron must be idempotent');
}

function test_as_child_modes(): void
{
    foreach (array('--as-zero', '--as-throws', '--as-ok') as $mode) {
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__FILE__) . ' ' . escapeshellarg($mode) . ' 2>&1';
        $out = array();
        $code = 0;
        exec($cmd, $out, $code);
        $text = implode("\n", $out);
        check(0 === $code, "child {$mode} must exit 0, got {$code}: {$text}");
        check(str_contains($text, '0 failed'), "child {$mode} must report 0 failures: {$text}");
    }
}

$tests = array(
    'is_client_valid rejects server ids, accepts browser ids' => 'test_is_client_valid',
    'handle_event purchase.1234 -> 400 invalid_event_id, no outbox row' => 'test_handle_event_rejects_server_id',
    'overdue_pending caps at 200, ASC, excludes future/processing/sent' => 'test_overdue_pending_limit_and_order',
    'purge deletes old pending by scheduled_at, keeps retried pending' => 'test_purge_pending_by_scheduled_at',
    'sweep WP-Cron: no duplicate with pending action, future untouched' => 'test_sweep_wpcron_no_duplicate_and_future_untouched',
    'sweep excludes just-reclaimed ids' => 'test_sweep_excludes_given_ids',
    'handle_outbox_sweep: reclaim + sweep, one dispatch each' => 'test_handle_outbox_sweep_combined',
    'schedule_job WP-Cron: ok/duplicate benign, WP_Error/false logged' => 'test_wpcron_schedule_outcomes',
    'cron: adc_fifteen_minutes + sweep registration + idempotent schedule' => 'test_cron_registration',
    'AS branch children (zero/throws/ok)' => 'test_as_child_modes',
);

$passed = 0;
$failed = 0;
foreach ($tests as $name => $fn) {
    try {
        $fn();
        $passed++;
        echo "PASS {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL {$name} — {$e->getMessage()} @ {$e->getFile()}:{$e->getLine()}\n";
    }
}

echo "Outbox recovery tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
