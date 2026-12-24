<?php
/**
 * Retention & privacy (docs/ARCHITECTURE.md §1.5, §6):
 * - daily cron `adc_outbox_cleanup`: purge sent rows after events.outbox_sent_days,
 *   dead/skipped rows after events.outbox_dead_days;
 * - order `_adc_attribution` meta removed 30 days after capture;
 * - WP privacy exporter + eraser for `_adc_attribution` on the user's orders.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Outbox purge, attribution expiry and privacy eraser.
 */
final class ADC_Retention implements ADC_Module_Interface
{
    /**
     * Daily cron hook (§2.5 hooks catalogue).
     */
    public const CRON_HOOK = 'adc_outbox_cleanup';

    /**
     * 15-minute sweep hook: reclaims stuck claims and reschedules
     * orphaned pending rows (scheduling failed / action never ran).
     */
    public const SWEEP_HOOK = 'adc_outbox_sweep';

    /**
     * Single-order erasure hook (Action Scheduler / WP-Cron).
     */
    public const ERASE_HOOK = 'adc_erase_attribution';

    /**
     * Privacy exporter/eraser identifier.
     */
    public const PRIVACY_KEY = 'adc-marketing-attribution';

    /**
     * A `processing` outbox row whose claim is older than 15 minutes was
     * abandoned by a dead worker and is returned to `pending`.
     */
    public const RECLAIM_AFTER_SECONDS = 900;

    /**
     * Boot the module: cron scheduling, per-order erasure hook, privacy tools.
     */
    public static function boot(): void
    {
        add_action(self::CRON_HOOK, array(self::class, 'run_cleanup'));
        add_action(self::SWEEP_HOOK, array(self::class, 'handle_outbox_sweep'));
        add_filter('cron_schedules', array(self::class, 'cron_schedules'));
        add_action(self::ERASE_HOOK, array(self::class, 'erase_attribution'), 10, 1);

        add_action('init', array(self::class, 'schedule_cron'));
        add_action('woocommerce_new_order', array(self::class, 'schedule_attribution_erase'), 10, 1);

        add_filter('wp_privacy_personal_data_exporters', array(self::class, 'register_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array(self::class, 'register_eraser'));
    }

    /**
     * Schedule the daily cleanup cron (idempotent).
     */
    public static function schedule_cron(): void
    {
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', self::CRON_HOOK);
        }

        if (!wp_next_scheduled(self::SWEEP_HOOK)) {
            wp_schedule_event(time() + 900, 'adc_fifteen_minutes', self::SWEEP_HOOK);
        }
    }

    /**
     * Register the 15-minute recurrence used by the outbox sweep.
     *
     * @param array $schedules Existing cron schedules.
     * @return array
     */
    public static function cron_schedules(array $schedules = array()): array
    {
        if (!is_array($schedules)) {
            $schedules = array();
        }

        $schedules['adc_fifteen_minutes'] = array(
            'interval' => 900,
            'display'  => 'La fiecare 15 minute',
        );

        return $schedules;
    }

    /**
     * Daily cleanup: outbox purge + reclaimed stuck claims + expired
     * attribution removal (sweep covers orders whose scheduled erasure never
     * ran, e.g. failed cron).
     */
    public static function run_cleanup(): void
    {
        $sent_days = max(1, (int) ADC_Settings::get('events', 'outbox_sent_days', 14));
        $dead_days = max(1, (int) ADC_Settings::get('events', 'outbox_dead_days', 30));

        $purged           = ADC_Outbox::purge($sent_days, $dead_days);
        $recovered_ids    = self::reclaim_stale_claim_ids();
        $recovered        = count($recovered_ids);
        $swept            = self::sweep_overdue_pending($recovered_ids);

        $erased = self::erase_expired_attribution();

        ADC_Logger::log('info', 'Retention cleanup finished.', array('outbox_purged' => $purged, 'outbox_recovered' => $recovered, 'outbox_swept' => $swept, 'attribution_erased' => $erased));
    }

    /**
     * Recovery sweep for stuck claims: rows left in `processing` (worker died
     * mid-send, fatal, timeout) go back to `pending` and get a fresh dispatch
     * job, otherwise nothing would ever pick them up again.
     *
     * @param int $older_than Seconds a claim may stay in flight before recovery.
     * @return int Recovered rows.
     */
    public static function reclaim_stale_claims(int $older_than = self::RECLAIM_AFTER_SECONDS): int
    {
        return count(self::reclaim_stale_claim_ids($older_than));
    }

    /**
     * Recover stuck claims and return their ids (so a sweep in the same
     * run can exclude rows that were just rescheduled here).
     *
     * @param int $older_than Seconds a claim may stay in flight.
     * @return int[] Reclaimed row ids.
     */
    private static function reclaim_stale_claim_ids(int $older_than = self::RECLAIM_AFTER_SECONDS): array
    {
        $ids = ADC_Outbox::reclaim_stale($older_than);

        foreach ($ids as $id) {
            if (class_exists('ActionScheduler')) {
                as_schedule_single_action(time(), ADC_Dispatcher::JOB_HOOK, array('job_id' => $id), ADC_Dispatcher::GROUP);
                continue;
            }

            wp_schedule_single_event(time(), ADC_Dispatcher::JOB_HOOK, array('job_id' => $id));
        }

        if (array() !== $ids) {
            ADC_Logger::log(
                'warning',
                'Recovered outbox rows stuck in processing; back to pending.',
                array('count' => count($ids), 'job_ids' => $ids, 'older_than' => $older_than)
            );
        }

        return $ids;
    }

    /**
     * 15-minute sweep callback (`adc_outbox_sweep`): reclaim stuck
     * claims, then reschedule orphaned pending rows excluding the
     * just-reclaimed ids (already scheduled above).
     */
    public static function handle_outbox_sweep(): void
    {
        $reclaimed_ids = self::reclaim_stale_claim_ids();
        $swept         = self::sweep_overdue_pending($reclaimed_ids);

        if ($swept > 0) {
            ADC_Logger::log('info', 'Rescheduled overdue pending outbox rows.', array('count' => $swept));
        }
    }

    /**
     * Reschedule pending rows whose scheduled time passed without a
     * dispatch (failed scheduling or a lost scheduled action).
     *
     * A row that already has a pending scheduled action is left alone
     * (otherwise a blocked queue would accumulate one action per sweep
     * per row); `scheduled_at` is never moved here, so the purge
     * condition on scheduled_at keeps working. Rows with a retry in
     * the future are not overdue and are untouched.
     *
     * @param int[] $exclude_ids Row ids to skip (just reclaimed in this run).
     * @return int Rescheduled rows.
     */
    public static function sweep_overdue_pending(array $exclude_ids = array()): int
    {
        $exclude = array_fill_keys(array_map('intval', $exclude_ids), true);
        $now     = time();
        $count   = 0;

        foreach (ADC_Outbox::overdue_pending() as $id) {
            if (isset($exclude[$id]) || self::has_pending_schedule($id)) {
                continue;
            }

            if (ADC_Dispatcher::schedule_job($id, $now)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Whether an outbox row already has a pending dispatch action.
     * Action Scheduler / WP-Cron APIs are unverified ([NV]): the
     * schedule check is best-effort and a throwing lookup is treated
     * as "nothing scheduled" so the row still gets a job.
     *
     * @param int $id Outbox row id.
     * @return bool
     */
    private static function has_pending_schedule(int $id): bool
    {
        $args = array('job_id' => $id);

        if (class_exists('ActionScheduler') && function_exists('as_next_scheduled_action')) {
            try {
                $next = as_next_scheduled_action(ADC_Dispatcher::JOB_HOOK, $args, ADC_Dispatcher::GROUP);
            } catch (Throwable $e) {
                return false;
            }

            return !empty($next);
        }

        if (function_exists('wp_next_scheduled')) {
            try {
                return !empty(wp_next_scheduled(ADC_Dispatcher::JOB_HOOK, $args));
            } catch (Throwable $e) {
                return false;
            }
        }

        return false;
    }

    /**
     * Schedule the per-order attribution erasure (30 days after capture).
     * Public because ADC_Order_Context fires after order creation.
     *
     * @param int $order_id Order id.
     */
    public static function schedule_attribution_erase(int $order_id): void
    {
        if ($order_id <= 0) {
            return;
        }

        $when = time() + self::retention_window();

        if (class_exists('ActionScheduler')) {
            as_schedule_single_action($when, self::ERASE_HOOK, array('order_id' => $order_id), ADC_Dispatcher::GROUP);

            return;
        }

        wp_schedule_single_event($when, self::ERASE_HOOK, array('order_id' => $order_id));
    }

    /**
     * Erase `_adc_attribution` from one order (hook callback).
     *
     * @param int $order_id Order id.
     */
    public static function erase_attribution(int $order_id): void
    {
        $order = self::order($order_id);
        if (null === $order) {
            return;
        }

        if ('' === (string) $order->get_meta(ADC_Order_Context::META_KEY)) {
            return;
        }

        $order->delete_meta_data(ADC_Order_Context::META_KEY);
        $order->save_meta_data();
    }

    /**
     * Sweep: erase attribution from orders older than 30 days (HPOS-safe CRUD).
     *
     * @return int Erased orders.
     */
    private static function erase_expired_attribution(): int
    {
        if (!function_exists('wc_get_orders')) {
            return 0;
        }

        $cutoff = gmdate('Y-m-d H:i:s', time() - self::retention_window());

        $orders = wc_get_orders(
            array(
                'limit'      => 100,
                'status'     => array('completed', 'processing', 'on-hold', 'cancelled', 'refunded', 'failed'),
                'date_created' => '<' . $cutoff,
                'meta_query' => array(array('key' => ADC_Order_Context::META_KEY, 'compare' => 'EXISTS')),
                'orderby'    => 'date',
                'order'      => 'ASC',
                'return'     => 'objects',
            )
        );

        if (!is_array($orders)) {
            return 0;
        }

        $erased = 0;
        foreach ($orders as $order) {
            if (!$order instanceof WC_Order) {
                continue;
            }

            if ('' === (string) $order->get_meta(ADC_Order_Context::META_KEY)) {
                continue;
            }

            $order->delete_meta_data(ADC_Order_Context::META_KEY);
            $order->save_meta_data();
            $erased++;
        }

        return $erased;
    }

    /**
     * Attribution retention window in seconds (§6: 30 days).
     *
     * @return int
     */
    private static function retention_window(): int
    {
        return ADC_Order_Context::RETENTION_DAYS * DAY_IN_SECONDS;
    }

    /* ---------------------------------------------------------------------
     * WP privacy tools (§6: exporter + eraser for _adc_attribution).
     * ------------------------------------------------------------------- */

    /**
     * Register the privacy exporter.
     *
     * @param array $exporters Existing exporters.
     * @return array
     */
    public static function register_exporter(array $exporters): array
    {
        $exporters[self::PRIVACY_KEY] = array(
            'exporter_friendly_name' => __('Adcelerum Commerce Hub: date de atribuire', 'adc-marketing'),
            'callback'               => array(self::class, 'export_data'),
        );

        return $exporters;
    }

    /**
     * Register the privacy eraser.
     *
     * @param array $erasers Existing erasers.
     * @return array
     */
    public static function register_eraser(array $erasers): array
    {
        $erasers[self::PRIVACY_KEY] = array(
            'eraser_friendly_name' => __('Adcelerum Commerce Hub: date de atribuire', 'adc-marketing'),
            'callback'             => array(self::class, 'erase_data'),
        );

        return $erasers;
    }

    /**
     * Orders belonging to the given user id.
     *
     * @param int $user_id User id.
     * @return int[] Order ids.
     */
    private static function order_ids_for_user(int $user_id): array
    {
        if ($user_id <= 0 || !function_exists('wc_get_orders')) {
            return array();
        }

        $orders = wc_get_orders(
            array(
                'limit'      => -1,
                'customer_id' => $user_id,
                'return'     => 'ids',
            )
        );

        return is_array($orders) ? array_map('intval', $orders) : array();
    }

    /**
     * Export attribution data for one user.
     *
     * @param string $email_address User e-mail.
     * @param int    $page          Pagination page.
     * @return array
     */
    public static function export_data(string $email_address, int $page = 1): array
    {
        $user = get_user_by('email', $email_address);
        if (!$user instanceof WP_User) {
            return array('data' => array(), 'done' => true);
        }

        $export_items = array();
        foreach (self::order_ids_for_user((int) $user->ID) as $order_id) {
            $order = self::order($order_id);
            if (null === $order) {
                continue;
            }

            $attr = ADC_Order_Context::read($order);
            if (array() === $attr) {
                continue;
            }

            $fields = array();
            foreach ($attr as $key => $value) {
                $fields[] = array('name' => $key, 'value' => $value);
            }

            $export_items[] = array(
                'group_id'    => 'adc_attribution',
                'group_label' => sprintf(__('Atribuire marketing (comandă #%s)', 'adc-marketing'), (string) $order_id),
                'item_id'     => 'adc-attribution-' . $order_id,
                'data'        => $fields,
            );
        }

        return array(
            'data' => $export_items,
            'done' => true,
        );
    }

    /**
     * Erase attribution data for one user.
     *
     * @param string $email_address User e-mail.
     * @param int    $page          Pagination page.
     * @return array
     */
    public static function erase_data(string $email_address, int $page = 1): array
    {
        $user = get_user_by('email', $email_address);
        $removed = 0;
        $retained = array();

        if ($user instanceof WP_User) {
            foreach (self::order_ids_for_user((int) $user->ID) as $order_id) {
                $order = self::order($order_id);
                if (null === $order || '' === (string) $order->get_meta(ADC_Order_Context::META_KEY)) {
                    continue;
                }

                $order->delete_meta_data(ADC_Order_Context::META_KEY);
                $order->save_meta_data();
                $removed++;
            }
        }

        // Consent snapshots (_adc_consent_snapshot/_adc_consent_cid) are kept as
        // proof of consent — reported, not deleted (§6).
        if ($user instanceof WP_User) {
            $retained = array_map(
                static fn (int $id): string => sprintf(__('Dovada consimțământului este păstrată pentru comanda #%s', 'adc-marketing'), (string) $id),
                self::order_ids_for_user((int) $user->ID)
            );
        }

        return array(
            'items_removed'  => $removed,
            'items_retained' => $retained,
            'messages'       => array(),
            'done'           => true,
        );
    }

    /**
     * HPOS-safe order lookup.
     *
     * @param int $order_id Order id.
     * @return WC_Order|null
     */
    private static function order(int $order_id): ?WC_Order
    {
        if ($order_id <= 0 || !function_exists('wc_get_order')) {
            return null;
        }

        $order = wc_get_order($order_id);

        return ($order instanceof WC_Order) ? $order : null;
    }
}
