<?php
/**
 * Offline tests for the outbox claim protocol (no double send).
 *
 * Stubs only: WordPress functions, $wpdb and the integrations list. The real
 * ADC_Outbox (claim/reclaim/mark SQL), ADC_Dispatcher::process_job() and
 * ADC_Retention::reclaim_stale_claims() are exercised against a fake wpdb that
 * applies the UPDATE statements to an in-memory row set, so affected-row
 * counting, the `status='pending'` guard and the 15-minute recovery cutoff are
 * all really evaluated.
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
define('ARRAY_A', 'ARRAY_A');

// ---------------------------------------------------------------------------
// WordPress / plugin stubs
// ---------------------------------------------------------------------------
$GLOBALS['doing_cron'] = true;
$GLOBALS['doing_ajax'] = false;
$GLOBALS['scheduled_events'] = array();
$GLOBALS['effective_consent'] = null;

function apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    if ('adc_integrations' === $hook) {
        return array(Fake_GA4::class);
    }

    return $value;
}
function add_action(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool { return true; }
function add_filter(string $hook, callable $callback, int $priority = 10, int $accepted_args = 1): bool { return true; }
function wp_doing_cron(): bool { return (bool) ($GLOBALS['doing_cron'] ?? true); }
function wp_doing_ajax(): bool { return (bool) ($GLOBALS['doing_ajax'] ?? false); }
function wp_schedule_single_event(int $timestamp, string $hook, array $args = array()): bool
{
    $GLOBALS['scheduled_events'][] = array($timestamp, $hook, $args);

    return true;
}
function wp_next_scheduled(string $hook): bool { return false; }
function wp_schedule_event(int $timestamp, string $recurrence, string $hook): bool { return true; }
function sanitize_key(string $key): string { return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', $key) ?? ''); }
function get_user_by(string $field, mixed $value): bool { return false; }
function __(string $text, string $domain = ''): string { return $text; }
function _n(string $single, string $plural, int $number, string $domain = ''): string { return 1 === $number ? $single : $plural; }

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
 * Fake $wpdb: keeps an in-memory outbox row set and applies the plugin's
 * UPDATE/SELECT statements to it. prepare() inlines the placeholders so the
 * assertions can read the real SQL, exactly like the real query log would.
 */
final class ClaimFakeWpdb
{
    public string $prefix = 'wp_';
    public string $last_error = '';
    public int $insert_id = 0;

    /** @var array<int, array<string, mixed>> Rows keyed by id. */
    public array $rows = array();
    /** @var string[] Every prepared/executed query, in order. */
    public array $queries = array();
    /** Simulates losing the claim race (another worker already owns the row). */
    public bool $claims_win = true;

    public function prepare(string $sql, mixed ...$args): string
    {
        // Mirrors WP: a single array argument is the placeholder value list.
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

        // claim(): pending -> processing, guarded by `status = 'pending'`.
        if (preg_match("/^UPDATE \S+ SET status = 'processing', scheduled_at = '[^']*' WHERE id = (\d+) AND status = 'pending'$/s", $sql, $m)) {
            $id = (int) $m[1];
            if (!$this->claims_win || 'pending' !== ($this->rows[$id]['status'] ?? '')) {
                return 0;
            }

            $this->rows[$id]['status']       = 'processing';
            $this->rows[$id]['scheduled_at'] = gmdate('Y-m-d H:i:s');

            return 1;
        }

        // reclaim_stale(): processing older than the cutoff -> pending.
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

        // mark() / schedule_retry(): apply the target status to the addressed row.
        if (preg_match("/^UPDATE \S+ SET status = '([a-z_]+)'/s", $sql, $m)) {
            $status = $m[1];
            if (!preg_match("/WHERE (?:.* )?id = (\d+)$/s", $sql, $row_match)) {
                return 0;
            }

            $id = (int) $row_match[1];
            if (!isset($this->rows[$id])) {
                return 0;
            }

            $this->rows[$id]['status'] = $status;
            if ('sent' === $status) {
                $this->rows[$id]['sent_at'] = gmdate('Y-m-d H:i:s');
            }

            return 1;
        }

        return 0;
    }

    /** @return array<string, mixed>|null */
    public function get_row(string $sql, string $output = 'OBJECT'): ?array
    {
        if (preg_match('/WHERE id = (\d+)$/s', $sql, $m)) {
            return $this->rows[(int) $m[1]] ?? null;
        }

        return null;
    }

    /** @return int[] */
    public function get_col(string $sql): array
    {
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

$wpdb = new ClaimFakeWpdb();
$GLOBALS['wpdb'] = $wpdb;

require dirname(__DIR__) . '/includes/core/interface-adc-module.php';
require dirname(__DIR__) . '/includes/core/interface-adc-integration.php';
require dirname(__DIR__) . '/includes/consent/class-adc-consent-state.php';
require dirname(__DIR__) . '/includes/core/class-adc-user-data.php';
require dirname(__DIR__) . '/includes/core/class-adc-event.php';
require dirname(__DIR__) . '/includes/core/class-adc-send-result.php';
require dirname(__DIR__) . '/includes/core/class-adc-outbox-job.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-outbox.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-dispatcher.php';
require dirname(__DIR__) . '/includes/tracking/class-adc-retention.php';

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

function check(bool $ok, string $message): void
{
    if (!$ok) {
        throw new RuntimeException($message);
    }
}

function claim_consent(string $cid): ADC_Consent_State
{
    return new ADC_Consent_State(false, true, true, true, time(), 1, $cid, 'banner');
}

function seed_row(ClaimFakeWpdb $wpdb, int $id, string $status, string $scheduled_at, ?array $payload = null): void
{
    $wpdb->rows[$id] = array(
        'id'           => $id,
        'event_id'     => 'evt-claim-' . $id,
        'platform'     => 'ga4',
        'event_name'   => 'page_view',
        'order_id'     => 0,
        'cid'          => '11111111-1111-4111-8111-111111111111',
        'status'       => $status,
        'attempts'     => 0,
        'payload'      => null === $payload ? '' : wp_json_encode_stub($payload),
        'http_code'    => 0,
        'last_error'   => '',
        'scheduled_at' => $scheduled_at,
        'sent_at'      => 'sent' === $status ? $scheduled_at : null,
        'created_at'   => $scheduled_at,
    );
}

/** json_encode without the WP function (same payload format ADC_Outbox::insert writes). */
function wp_json_encode_stub(mixed $value): string
{
    return (string) json_encode($value);
}

function valid_payload(): array
{
    $cid   = '11111111-1111-4111-8111-111111111111';
    $event = new ADC_Event(
        name: 'page_view',
        event_id: 'evt-claim-test',
        time: time(),
        origin: 'server',
        cid: $cid,
        consent: claim_consent($cid)->to_array(),
        params: array(),
    );

    return $event->to_array();
}

function reset_state(): void
{
    $wpdb                   = $GLOBALS['wpdb'];
    $wpdb->rows             = array();
    $wpdb->queries          = array();
    $wpdb->claims_win       = true;
    Fake_GA4::$send_count   = 0;
    ADC_Logger::$logs       = array();
    $GLOBALS['scheduled_events'] = array();
    $GLOBALS['doing_cron']  = true;
    $GLOBALS['effective_consent'] = claim_consent('11111111-1111-4111-8111-111111111111');
}

$cid = '11111111-1111-4111-8111-111111111111';

// (a) claim() on a pending row that it wins -> true (exactly 1 affected row).
function test_a_claim_wins(): void
{
    reset_state();
    $wpdb = $GLOBALS['wpdb'];
    seed_row($wpdb, 10, 'pending', gmdate('Y-m-d H:i:s'));

    check(true === ADC_Outbox::claim(10), '(a) claim() must return true when the UPDATE affects one row');
    check('processing' === $wpdb->rows[10]['status'], '(a) the row must be in processing after the claim');
    check(array() === $GLOBALS['scheduled_events'], '(a) claim() must not schedule anything');
}

// (b) claim() on a pending row already taken by another worker -> false.
function test_b_claim_lost(): void
{
    reset_state();
    $wpdb           = $GLOBALS['wpdb'];
    $wpdb->claims_win = false;
    seed_row($wpdb, 11, 'pending', gmdate('Y-m-d H:i:s'));

    check(false === ADC_Outbox::claim(11), '(b) claim() must return false when 0 rows are affected');
    check('pending' === $wpdb->rows[11]['status'], '(b) the row must stay pending when the claim is lost');
}

// (c) claim() on a terminal row -> false, and the UPDATE really guards on status='pending'.
function test_c_claim_only_pending(): void
{
    reset_state();
    $wpdb = $GLOBALS['wpdb'];
    seed_row($wpdb, 12, 'sent', gmdate('Y-m-d H:i:s'));

    check(false === ADC_Outbox::claim(12), '(c) claim() on a sent row must return false');
    check('sent' === $wpdb->rows[12]['status'], '(c) a sent row must not be touched by claim()');

    $claim_sql = $wpdb->queries[0] ?? '';
    check(str_contains($claim_sql, "status = 'pending'"), "(c) the claim UPDATE must be guarded by status = 'pending', got: {$claim_sql}");
    check(str_contains($claim_sql, "SET status = 'processing'"), "(c) the claim UPDATE must set status = 'processing', got: {$claim_sql}");
}

// (d) process_job() with a lost claim -> no HTTP, no status transition.
function test_d_process_job_claim_lost(): void
{
    reset_state();
    $wpdb           = $GLOBALS['wpdb'];
    $wpdb->claims_win = false;
    seed_row($wpdb, 13, 'pending', gmdate('Y-m-d H:i:s'), valid_payload());

    ADC_Dispatcher::process_job(13);

    check(0 === Fake_GA4::$send_count, '(d) send() must not be called when the claim is lost, got ' . Fake_GA4::$send_count);
    check('pending' === $wpdb->rows[13]['status'], '(d) the row must keep the status set by the winning worker');
    $marked = array_values(array_filter($wpdb->queries, static fn (string $sql): bool => str_contains($sql, 'SET status =') && !str_contains($sql, "SET status = 'processing'")));
    check(array() === $marked, '(d) no mark() may run after a lost claim, got ' . json_encode($marked));
    check(array() === $GLOBALS['scheduled_events'], '(d) nothing may be scheduled after a lost claim');
}

// (e) process_job() with a won claim -> exactly one send and mark('sent').
function test_e_process_job_claim_won(): void
{
    reset_state();
    $wpdb = $GLOBALS['wpdb'];
    seed_row($wpdb, 14, 'pending', gmdate('Y-m-d H:i:s'), valid_payload());

    ADC_Dispatcher::process_job(14);

    check(1 === Fake_GA4::$send_count, '(e) send() must be called exactly once, got ' . Fake_GA4::$send_count);
    check('sent' === $wpdb->rows[14]['status'], '(e) the claimed row must end as sent, got ' . $wpdb->rows[14]['status']);

    $transitions = array_values(array_filter(
        $wpdb->queries,
        static fn (string $sql): bool => preg_match("/^UPDATE \S+ SET status = '/", $sql) === 1
    ));
    check(2 === count($transitions), '(e) expected exactly two status UPDATEs (claim then mark), got ' . count($transitions));
    check(str_contains($transitions[0], "SET status = 'processing'"), '(e) the first transition must be the claim, got: ' . $transitions[0]);
    check(str_contains($transitions[1], "SET status = 'sent'"), '(e) the second transition must be mark(sent), got: ' . $transitions[1]);
}

// (f) recovery: only processing rows older than 15 minutes go back to pending.
function test_f_reclaim_stale(): void
{
    reset_state();
    $wpdb = $GLOBALS['wpdb'];

    $stuck   = gmdate('Y-m-d H:i:s', time() - 20 * MINUTE_IN_SECONDS);
    $in_air  = gmdate('Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS);
    $old_pnd = gmdate('Y-m-d H:i:s', time() - 3 * HOUR_IN_SECONDS);

    seed_row($wpdb, 20, 'processing', $stuck);
    seed_row($wpdb, 21, 'processing', $in_air);
    seed_row($wpdb, 22, 'pending', $old_pnd);

    $recovered = ADC_Retention::reclaim_stale_claims();

    check(1 === $recovered, '(f) exactly one stuck claim must be recovered, got ' . $recovered);
    check('pending' === $wpdb->rows[20]['status'], '(f) the 20-minute-old processing row must be pending again');
    check('processing' === $wpdb->rows[21]['status'], '(f) a 5-minute-old claim is still in flight and must stay processing');
    check('pending' === $wpdb->rows[22]['status'], '(f) an already pending row must be left alone');

    $warnings = array_values(array_filter(ADC_Logger::$logs, static fn (array $entry): bool => 'warning' === $entry[0]));
    check(1 === count($warnings), '(f) recovery must log exactly one warning, got ' . json_encode(ADC_Logger::$logs));
    check(1 === (int) ($warnings[0][2]['count'] ?? 0), '(f) the warning must carry the recovered count');

    check(1 === count($GLOBALS['scheduled_events']), '(f) a recovered row must get exactly one dispatch job, got ' . json_encode($GLOBALS['scheduled_events']));
    $event = $GLOBALS['scheduled_events'][0];
    check(ADC_Dispatcher::JOB_HOOK === $event[1] && array('job_id' => 20) === $event[2], '(f) the recovered row 20 must be re-dispatched, got ' . json_encode($event));

    // Nothing older than the cutoff exists -> a second sweep is a no-op.
    $GLOBALS['scheduled_events'] = array();
    check(0 === ADC_Retention::reclaim_stale_claims(), '(f) a second sweep must recover nothing');
    check(array() === $GLOBALS['scheduled_events'], '(f) a no-op sweep must not schedule anything');
}

$tests = array(
    'a claim wins (1 row) -> true' => 'test_a_claim_wins',
    'b claim lost (0 rows) -> false' => 'test_b_claim_lost',
    'c claim on sent -> false, guarded by status=pending' => 'test_c_claim_only_pending',
    'd process_job with lost claim -> no send, no mark' => 'test_d_process_job_claim_lost',
    'e process_job with won claim -> one send, mark(sent)' => 'test_e_process_job_claim_won',
    'f reclaim stale processing > 15 min' => 'test_f_reclaim_stale',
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

echo "Outbox claim tests: {$passed} passed, {$failed} failed.\n";
exit($failed > 0 ? 1 : 0);
