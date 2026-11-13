<?php
/**
 * Offline lifecycle tests: scheduled-event cleanup on deactivation/uninstall and
 * outbox retention that must never delete pending rows. No database is touched.
 */
declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);

interface ADC_Module_Interface { public static function boot(): void; }

// Recorded scheduler calls. Each as_unschedule entry keeps the group argument count,
// so tests can tell "no group passed" apart from "empty group passed".
$GLOBALS['lc_cleared'] = array();
$GLOBALS['lc_unscheduled'] = array();
$GLOBALS['lc_flushes'] = 0;

function wp_clear_scheduled_hook(string $hook): int
{
    $GLOBALS['lc_cleared'][] = $hook;
    return 0;
}

function as_unschedule_all_actions(string $hook, ?array $args = null, string $group = ''): int
{
    $GLOBALS['lc_unscheduled'][] = array(
        'hook' => $hook,
        'args' => $args,
        'group' => $group,
        'argc' => func_num_args(),
    );
    return 1;
}

function flush_rewrite_rules(): void
{
    ++$GLOBALS['lc_flushes'];
}

final class ADC_Feed_Module
{
    public const AS_GROUP = 'adc-feeds';
}

/** Minimal $wpdb: records prepared arguments and executed SQL. */
final class LifecycleFakeWpdb
{
    public string $prefix = 'wp_';
    public array $queries = array();
    public array $prepared = array();

    public function prepare(string $sql, mixed ...$args): string
    {
        $this->prepared[] = $args;
        return $sql;
    }

    public function query(string $sql): int
    {
        $this->queries[] = $sql;
        return 0;
    }
}
$GLOBALS['wpdb'] = new LifecycleFakeWpdb();

require __DIR__ . '/../includes/core/class-adc-installer.php';
require __DIR__ . '/../includes/feeds/class-adc-feed-scheduler.php';
require __DIR__ . '/../includes/tracking/class-adc-outbox.php';

function lifecycle_check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: $message\n");
        exit(1);
    }
}

function lifecycle_reset(): void
{
    $GLOBALS['lc_cleared'] = array();
    $GLOBALS['lc_unscheduled'] = array();
    $GLOBALS['lc_flushes'] = 0;
}

/** Return the recorded unschedule entries for one hook. */
function lifecycle_entries_for(string $hook): array
{
    return array_values(array_filter(
        $GLOBALS['lc_unscheduled'],
        static fn (array $entry): bool => $entry['hook'] === $hook
    ));
}

// 1. The private hook list includes the new hooks and the existing ones.
$cron_hooks = (new ReflectionClassConstant(ADC_Installer::class, 'CRON_HOOKS'))->getValue();
foreach (array('adc_feed_generate', 'adc_feed_scheduled_refresh', 'adc_feed_storage_probe', 'adc_product_stats_retry_purchase', 'adc_consent_cleanup', 'adc_outbox_cleanup') as $hook) {
    lifecycle_check(in_array($hook, $cron_hooks, true), "CRON_HOOKS includes $hook");
}

// 2. clear_scheduled_events() clears every hook in the list through WP-Cron.
lifecycle_reset();
ADC_Installer::clear_scheduled_events();
foreach ($cron_hooks as $hook) {
    lifecycle_check(in_array($hook, $GLOBALS['lc_cleared'], true), "wp_clear_scheduled_hook called for $hook");
}

// 3. Product-stats retry is cancelled without a group, because it may sit in any AS group.
$product_stats = lifecycle_entries_for('adc_product_stats_retry_purchase');
lifecycle_check(count($product_stats) === 1 && $product_stats[0]['argc'] === 1, 'product-stats retry is unscheduled with no group argument');

// 4. Feed hooks are cancelled inside the feed group, never without a group.
foreach (array('adc_feed_generate', 'adc_feed_scheduled_refresh') as $hook) {
    $entries = lifecycle_entries_for($hook);
    lifecycle_check(count($entries) >= 1, "$hook is unscheduled through Action Scheduler");
    foreach ($entries as $entry) {
        lifecycle_check($entry['group'] === ADC_Feed_Module::AS_GROUP && $entry['args'] === null, "$hook is cancelled only in the adc-feeds group");
    }
}

// 5. ADC_Feed_Scheduler::cancel_all() cancels both feed hooks in the feed group.
lifecycle_check(count(lifecycle_entries_for('adc_feed_generate')) >= 2, 'cancel_all adds a generation cancellation on top of the installer loop');
lifecycle_reset();
ADC_Feed_Scheduler::cancel_all();
lifecycle_check(
    $GLOBALS['lc_unscheduled'] === array(
        array('hook' => 'adc_feed_generate', 'args' => null, 'group' => 'adc-feeds', 'argc' => 3),
        array('hook' => 'adc_feed_scheduled_refresh', 'args' => null, 'group' => 'adc-feeds', 'argc' => 3),
    ),
    'cancel_all cancels generation and refresh hooks in the feed group'
);
lifecycle_check(in_array('adc_feed_generate', $GLOBALS['lc_cleared'], true), 'cancel_all clears the WP-Cron single-event fallback');

// 6. Deactivation keeps queued one-off generation jobs; only refresh recurrences are cancelled.
lifecycle_reset();
ADC_Installer::deactivate();
lifecycle_check(count($GLOBALS['lc_unscheduled']) === 1 && $GLOBALS['lc_unscheduled'][0]['hook'] === 'adc_feed_scheduled_refresh', 'deactivation cancels only feed refresh recurrences');
lifecycle_check($GLOBALS['lc_flushes'] === 1, 'deactivation flushes rewrite rules once');

// 7. Outbox purge never deletes pending rows: the SQL names only terminal statuses.
$wpdb = $GLOBALS['wpdb'];
$wpdb->queries = array();
$wpdb->prepared = array();
$deleted = ADC_Outbox::purge(30, 90);
lifecycle_check($deleted === 0, 'purge returns the stubbed affected-row count');
lifecycle_check(count($wpdb->queries) === 1, 'purge issues exactly one DELETE');
$purge_sql = $wpdb->queries[0];
lifecycle_check(str_starts_with($purge_sql, 'DELETE FROM wp_adc_event_outbox'), 'purge deletes only from the outbox table');
lifecycle_check(!str_contains($purge_sql, 'pending'), 'purge SQL never mentions pending rows');
lifecycle_check(str_contains($purge_sql, "status = 'sent'") && str_contains($purge_sql, "'dead','skipped','skipped_no_consent','skipped_disabled'"), 'purge keeps the documented sent and terminal-status rules');
lifecycle_check(count($wpdb->prepared[0]) === 2, 'purge binds exactly the two retention cutoffs');

echo "lifecycle-retention-test: PASS\n";
