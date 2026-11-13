<?php

declare(strict_types=1);

// Standalone pagination test for the DSAR privacy exporter/eraser (C5a).
// Covers: ADC_Consent_Store::for_user() offset pagination (prepared SQL
// captured through a stub $wpdb), export_personal_data() log/order windows
// with the user meta only on page 1 and `done` only when BOTH groups are
// exhausted, and erase_personal_data() one-shot log/meta wipe plus paged
// order-meta erasure. No WordPress, no database — in-memory stubs only.

define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A'); // wpdb result mode

interface ADC_Module_Interface {}

// ---------------------------------------------------------------------------
// WordPress / WooCommerce stubs
// ---------------------------------------------------------------------------

final class WP_User
{
    public function __construct(public int $ID) {}
}

final class WC_Order
{
    public function __construct(public int $id) {}

    public function get_meta(string $key, bool $single = false): string
    {
        return (string) ($GLOBALS['adc_test_orders'][$this->id]['meta'][$key] ?? '');
    }

    public function delete_meta_data(string $key): void
    {
        unset($GLOBALS['adc_test_orders'][$this->id]['meta'][$key]);
    }

    public function save(): void {}
}

/**
 * Minimal $wpdb: prepare() substitutes %d/%s like the real one and stores
 * the final SQL, get_results()/query() implement only the exact statements
 * ADC_Consent_Store uses (user_id windowed SELECT, user_id DELETE).
 */
final class FakeWPDB
{
    public string $prefix = 'wp_';
    public int $insert_id = 0;
    public string $last_sql = '';

    public function prepare(string $query, mixed ...$args): string
    {
        if (1 === count($args) && is_array($args[0])) {
            $args = $args[0];
        }
        $i = 0;
        $this->last_sql = (string) preg_replace_callback(
            '/%[dsf]/',
            function (array $m) use (&$args, &$i): string {
                $v = $args[$i++] ?? null;
                if ('%d' === $m[0]) {
                    return (string) (int) $v;
                }
                if ('%f' === $m[0]) {
                    return (string) (float) $v;
                }
                return "'" . addslashes((string) $v) . "'";
            },
            $query
        );
        return $this->last_sql;
    }

    public function get_results(string $sql, ?string $mode = null): array
    {
        if (!preg_match('/WHERE user_id = (\d+)/', $sql, $u)) {
            return array();
        }
        preg_match('/LIMIT (\d+)/', $sql, $l);
        preg_match('/OFFSET (\d+)/', $sql, $o);
        $limit  = isset($l[1]) ? (int) $l[1] : PHP_INT_MAX;
        $offset = isset($o[1]) ? (int) $o[1] : 0;
        $rows   = array_values(array_filter(
            $GLOBALS['adc_test_log'],
            static fn(array $r): bool => $r['user_id'] === (int) $u[1]
        ));
        usort($rows, static fn(array $a, array $b): int => $b['id'] <=> $a['id']);
        return array_slice($rows, $offset, $limit);
    }

    public function get_row(string $sql, ?string $mode = null): ?array
    {
        return null;
    }

    public function query(string $sql): int|false
    {
        if (preg_match('/^DELETE FROM (\S+) WHERE user_id = (\d+)$/', $sql, $m)) {
            $GLOBALS['adc_test_log_delete_count']++;
            $before = count($GLOBALS['adc_test_log']);
            $GLOBALS['adc_test_log'] = array_values(array_filter(
                $GLOBALS['adc_test_log'],
                static fn(array $r): bool => $r['user_id'] !== (int) $m[2]
            ));
            return $before - count($GLOBALS['adc_test_log']);
        }
        return 0;
    }
}

function __($text, $domain = null): string { return $text; }
function sanitize_email(string $email): string { return trim($email); }
function get_option(string $name, $default = false) { return $default; }
function wp_json_encode($value, int $flags = 0): string|false { return json_encode($value, $flags); }

function get_user_by(string $field, string $value): ?WP_User
{
    if ('email' !== $field) {
        return null;
    }
    $id = (int) ($GLOBALS['adc_test_users'][$value] ?? 0);
    return $id > 0 ? new WP_User($id) : null;
}

function get_user_meta(int $user_id, string $key, bool $single = false): string
{
    return (string) ($GLOBALS['adc_test_user_meta'][$user_id][$key] ?? '');
}

function metadata_exists(string $type, int $id, string $key): bool
{
    return isset($GLOBALS['adc_test_user_meta'][$id][$key]);
}

function delete_user_meta(int $id, string $key): void
{
    if (isset($GLOBALS['adc_test_user_meta'][$id][$key])) {
        unset($GLOBALS['adc_test_user_meta'][$id][$key]);
        $GLOBALS['adc_test_user_meta_delete_count']++;
    }
}

/** Only supports the arg set the plugin sends: customer_id, limit, offset. */
function wc_get_orders(array $args): array
{
    $GLOBALS['adc_test_last_wc_get_orders'] = $args;
    $ids = array();
    foreach ($GLOBALS['adc_test_orders'] as $id => $order) {
        if ((int) $order['customer_id'] === (int) ($args['customer_id'] ?? 0)) {
            $ids[] = (int) $id;
        }
    }
    rsort($ids);
    return array_slice($ids, (int) ($args['offset'] ?? 0), (int) ($args['limit'] ?? -1));
}

function wc_get_order(int|false $order_id): ?WC_Order
{
    $id = (int) $order_id;
    return isset($GLOBALS['adc_test_orders'][$id]) ? new WC_Order($id) : null;
}

require __DIR__ . '/../includes/consent/class-adc-consent-store.php';
require __DIR__ . '/../includes/consent/class-adc-consent-privacy.php';

// ---------------------------------------------------------------------------
// Test world
// ---------------------------------------------------------------------------

function reset_world(): void
{
    $GLOBALS['adc_test_log'] = array();
    $GLOBALS['adc_test_orders'] = array();
    $GLOBALS['adc_test_users'] = array();
    $GLOBALS['adc_test_user_meta'] = array();
    $GLOBALS['adc_test_log_delete_count'] = 0;
    $GLOBALS['adc_test_user_meta_delete_count'] = 0;
    $GLOBALS['adc_test_last_wc_get_orders'] = array();
    $GLOBALS['wpdb'] = new FakeWPDB();
}

function add_log_rows(int $user_id, int $count): void
{
    for ($i = 1; $i <= $count; $i++) {
        $GLOBALS['adc_test_log'][] = array(
            'id' => $i,
            'user_id' => $user_id,
            'cid' => 'cid-' . $i,
            'order_id' => 0,
            'action' => 'update',
            'cat_preferences' => 1,
            'cat_statistics' => 1,
            'cat_marketing' => 0,
            'policy_version' => 1,
            'text_hash' => '',
            'source' => 'banner',
            'gpc' => 0,
            'ip_hash' => '',
            'ua_hash' => '',
            'created_at' => '2026-01-01 00:00:01',
        );
    }
}

function add_orders(int $user_id, int $count, bool $with_meta = true): void
{
    for ($i = 1; $i <= $count; $i++) {
        $GLOBALS['adc_test_orders'][$i] = array(
            'customer_id' => $user_id,
            'meta' => $with_meta ? array(
                '_adc_consent_snapshot' => '{"m":1}',
                '_adc_consent_cid' => 'cid-' . $i,
            ) : array(),
        );
    }
}

function add_user(string $email, int $user_id, string $cookie_meta = ''): void
{
    $GLOBALS['adc_test_users'][$email] = $user_id;
    if ('' !== $cookie_meta) {
        $GLOBALS['adc_test_user_meta'][$user_id][ADC_Consent_Privacy::USER_META] = $cookie_meta;
    }
}

/** Items of one group from an export result. */
function group_items(array $result, string $group_id): array
{
    return array_values(array_filter(
        $result['items'],
        static fn(array $i): bool => $i['group_id'] === $group_id
    ));
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

// ---------------------------------------------------------------------------
// 1. Export: 250 log rows -> 100/100/50, done false/false/true, no dupes
// ---------------------------------------------------------------------------

reset_world();
add_user('u1@test.ro', 1, '{"marketing":1}');
add_log_rows(1, 250);

$all_log_item_ids = array();
$data_counts = array();
$done_flags = array();
$log_counts = array();
foreach (array(1, 2, 3, 4) as $page) {
    $result = ADC_Consent_Privacy::export_personal_data('u1@test.ro', $page);
    $log = group_items($result, 'adc-consent-log');
    $log_counts[] = count($log);
    $done_flags[] = $result['done'];
    $data_counts[] = count($result['data']);
    foreach ($log as $item) {
        $all_log_item_ids[] = $item['item_id'];
    }
}
check(array(100, 100, 50, 0) === $log_counts, 'log pages 1/2/3/4 return 100/100/50/0 rows');
check(array(false, false, true, true) === $done_flags, 'export done is false/false/true/true for 250 log rows');
check(250 === count($all_log_item_ids), 'all 250 log rows exported exactly once');
check(250 === count(array_unique($all_log_item_ids)), 'no duplicate log item_ids across pages');
check($all_log_item_ids === array_map(static fn($i): string => 'adc-consent-log-' . $i, range(250, 1)), 'log item_ids stable (adc-consent-log-<id>, id DESC)');
check(array(1, 0, 0, 0) === $data_counts, 'cookie-consent user meta exported on page 1 only');
$page_zero = ADC_Consent_Privacy::export_personal_data('u1@test.ro', 0);
check(100 === count(group_items($page_zero, 'adc-consent-log')) && 1 === count($page_zero['data']), 'page 0 is clamped to page 1');

// ---------------------------------------------------------------------------
// 2. Export: 250 orders -> snapshots 100/100/50, done false/false/true
// ---------------------------------------------------------------------------

reset_world();
add_user('u2@test.ro', 2);
add_orders(2, 250);

$all_order_item_ids = array();
$done_flags = array();
$order_counts = array();
foreach (array(1, 2, 3, 4) as $page) {
    $result = ADC_Consent_Privacy::export_personal_data('u2@test.ro', $page);
    $orders = group_items($result, 'adc-consent-orders');
    $order_counts[] = count($orders);
    $done_flags[] = $result['done'];
    foreach ($orders as $item) {
        $all_order_item_ids[] = $item['item_id'];
    }
}
check(array(100, 100, 50, 0) === $order_counts, 'order pages 1/2/3/4 return 100/100/50/0 snapshots');
check(array(false, false, true, true) === $done_flags, 'export done stays false while orders remain (log group already exhausted on page 1)');
check(250 === count($all_order_item_ids) && 250 === count(array_unique($all_order_item_ids)), 'all 250 order snapshots exported once, no duplicates');
check('adc-consent-order-250' === $all_order_item_ids[0], 'order item_id stable (adc-consent-order-<id>, id DESC)');
check(100 === (int) $GLOBALS['adc_test_last_wc_get_orders']['limit'] && 300 === (int) $GLOBALS['adc_test_last_wc_get_orders']['offset'], 'page 4 order query uses limit=100 offset=300 (windows advance by PAGE_SIZE)');
check('ids' === $GLOBALS['adc_test_last_wc_get_orders']['return'] && 'DESC' === $GLOBALS['adc_test_last_wc_get_orders']['order'], 'order query keeps id DESC ids return');

// ---------------------------------------------------------------------------
// 3. Eraser: log + user meta wiped once; order metas paged 100/100/50
// ---------------------------------------------------------------------------

reset_world();
add_user('u3@test.ro', 3, '{"marketing":1}');
add_log_rows(3, 300);
add_orders(3, 250);

$removed_per_page = array();
$done_flags = array();
foreach (array(1, 2, 3, 4) as $page) {
    $result = ADC_Consent_Privacy::erase_personal_data('u3@test.ro', $page);
    $removed_per_page[] = $result['items_removed'];
    $done_flags[] = $result['done'];
}
check(array(501, 200, 100, 0) === $removed_per_page, 'eraser removes 501/200/100/0 per page (300 log + 1 meta + 200 order metas, then 200, 100, 0)');
check(array(false, false, true, true) === $done_flags, 'eraser done false/false/true/true for 250 orders');
check(1 === $GLOBALS['adc_test_log_delete_count'], 'consent log wiped exactly once (page 1)');
check(1 === $GLOBALS['adc_test_user_meta_delete_count'], 'cookie-consent user meta wiped exactly once');
check(0 === count(array_filter($GLOBALS['adc_test_log'], static fn(array $r): bool => $r['user_id'] === 3)), 'all log rows of user 3 gone');
$leftover = array_filter($GLOBALS['adc_test_orders'], static fn(array $o): bool => isset($o['meta']['_adc_consent_snapshot']) || isset($o['meta']['_adc_consent_cid']));
check(array() === $leftover, 'all order snapshot/cid metas erased');
check(250 === count($GLOBALS['adc_test_orders']), 'orders themselves are NOT deleted');
check(0 === (int) ADC_Consent_Privacy::erase_personal_data('u3@test.ro', 1)['items_removed'], 'eraser is idempotent: second full pass removes nothing');

// ---------------------------------------------------------------------------
// 4. Nonexistent user: exporter/eraser return done=true with no errors
// ---------------------------------------------------------------------------

reset_world();
$export = ADC_Consent_Privacy::export_personal_data('ghost@test.ro', 1);
check(true === $export['done'] && array() === $export['items'] && array() === $export['data'], 'export: unknown user -> done=true, items=[], data=[]');
$erase = ADC_Consent_Privacy::erase_personal_data('ghost@test.ro', 1);
check(true === $erase['done'] && 0 === $erase['items_removed'], 'erase: unknown user -> done=true, items_removed=0');

// ---------------------------------------------------------------------------
// 5. for_user(): offset reaches the prepared SQL, clamps applied
// ---------------------------------------------------------------------------

reset_world();
add_log_rows(4, 250);

$rows = ADC_Consent_Store::for_user(4, 100, 100);
check(100 === count($rows) && 150 === (int) $rows[0]['id'], 'for_user(4, 100, 100) returns ids 150..51 (newest first)');
check(false !== strpos($GLOBALS['wpdb']->last_sql, 'LIMIT 100 OFFSET 100'), 'prepared SQL carries LIMIT 100 OFFSET 100: ' . $GLOBALS['wpdb']->last_sql);
check(false !== strpos($GLOBALS['wpdb']->last_sql, 'WHERE user_id = 4'), 'prepared SQL is scoped to user_id');

$rows = ADC_Consent_Store::for_user(4, -5, -10);
check(1 === count($rows) && 250 === (int) $rows[0]['id'], 'negative limit/offset clamped to LIMIT 1 OFFSET 0');
check(false !== strpos($GLOBALS['wpdb']->last_sql, 'LIMIT 1 OFFSET 0'), 'clamped SQL: ' . $GLOBALS['wpdb']->last_sql);

$rows = ADC_Consent_Store::for_user(4);
check(100 === count($rows) && 250 === (int) $rows[0]['id'], 'legacy two-arg call still works (default offset 0)');
check(false !== strpos($GLOBALS['wpdb']->last_sql, 'LIMIT 100 OFFSET 0'), 'default SQL: ' . $GLOBALS['wpdb']->last_sql);

check(array() === ADC_Consent_Store::for_user(0, 100, 50), 'for_user(0, ...) returns empty array');

fwrite(STDOUT, "Privacy pagination: all checks passed\n");
exit(0);
