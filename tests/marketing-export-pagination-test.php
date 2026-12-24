<?php
/**
 * Offline regression test for marketing consent CSV export pagination (F2 / E3).
 *
 * Runs the real ADC_Marketing_Export::export_users() in a child PHP process
 * (it streams to php://output and exits) against an in-memory get_users()
 * stub for 0, 500 and 501 users, with and without the consent date filter.
 * Checks: BOM, header, ';' separator, no duplicates/omissions, stable order,
 * batched queries of 500 with paged increasing and count_total disabled.
 *
 * Usage: php tests/marketing-export-pagination-test.php
 */

declare(strict_types=1);

if (($argv[1] ?? '') === 'child') {
    define('ABSPATH', __DIR__ . '/');

    $count = (int) ($argv[2] ?? 0);
    $in_count = (int) ($argv[3] ?? 0);
    $start_date = (string) ($argv[4] ?? '');
    $end_date = (string) ($argv[5] ?? '');
    $log_path = (string) ($argv[6] ?? '');

    $GLOBALS['adc_export_users'] = array();
    $GLOBALS['adc_export_meta'] = array();
    $GLOBALS['adc_export_queries'] = array();

    for ($id = 1; $id <= $count; $id++) {
        $date = $id <= $in_count
            ? strtotime('2026-01-15 12:00:00 UTC')
            : strtotime('2025-12-15 12:00:00 UTC');

        $user = new stdClass();
        $user->ID = $id;
        $user->user_email = 'user' . $id . '@example.test';
        $GLOBALS['adc_export_users'][] = $user;
        $GLOBALS['adc_export_meta'][$id] = array(
            '_adc_marketing_consent' => 'yes',
            '_adc_marketing_consent_date' => $date,
            'billing_phone' => '0711000' . str_pad((string) $id, 3, '0', STR_PAD_LEFT),
            'billing_first_name' => 'Prenume' . $id,
            'billing_last_name' => 'Nume' . $id,
        );
    }

    function add_action(...$args): void {}
    function wp_timezone(): DateTimeZone { return new DateTimeZone('UTC'); }
    function wp_date(string $format, ?int $timestamp = null): string { return gmdate($format, $timestamp ?? time()); }
    function wp_cache_delete(int|string $key, string $group = ''): bool { return true; }

    function get_user_meta(int $user_id, string $key, bool $single = false): mixed
    {
        return $GLOBALS['adc_export_meta'][$user_id][$key] ?? '';
    }

    function get_users(array $args = array()): array
    {
        $GLOBALS['adc_export_queries'][] = array(
            'number' => $args['number'] ?? null,
            'paged' => $args['paged'] ?? null,
            'orderby' => $args['orderby'] ?? null,
            'order' => $args['order'] ?? null,
            'count_total' => $args['count_total'] ?? null,
            'meta_key' => $args['meta_key'] ?? null,
            'meta_value' => $args['meta_value'] ?? null,
            'meta_query' => $args['meta_query'] ?? null,
        );

        $rows = array();
        foreach ($GLOBALS['adc_export_users'] as $user) {
            $meta = $GLOBALS['adc_export_meta'][$user->ID] ?? array();

            if (isset($args['meta_key']) && ($meta[$args['meta_key']] ?? null) !== ($args['meta_value'] ?? null)) {
                continue;
            }

            if (isset($args['meta_query']) && is_array($args['meta_query'])) {
                $matches = true;
                foreach ($args['meta_query'] as $clause) {
                    if (!is_array($clause) || !isset($clause['key'])) {
                        continue;
                    }
                    $value = $meta[$clause['key']] ?? null;
                    if ('>=' === ($clause['compare'] ?? '') && !((int) $value >= (int) ($clause['value'] ?? 0))) {
                        $matches = false;
                    }
                    if ('<=' === ($clause['compare'] ?? '') && !((int) $value <= (int) ($clause['value'] ?? 0))) {
                        $matches = false;
                    }
                }
                if (!$matches) {
                    continue;
                }
            }

            $rows[] = $user;
        }

        usort($rows, static fn(stdClass $a, stdClass $b): int => $a->ID <=> $b->ID);

        $number = (int) ($args['number'] ?? -1);
        $paged = max(1, (int) ($args['paged'] ?? 1));
        if ($number > 0) {
            return array_slice($rows, ($paged - 1) * $number, $number);
        }

        return $rows;
    }

    register_shutdown_function(static function () use ($log_path): void {
        if ('' !== $log_path) {
            file_put_contents($log_path, (string) json_encode($GLOBALS['adc_export_queries']));
        }
    });

    require __DIR__ . '/../includes/class-adc-marketing-export.php';

    $reflection = new ReflectionClass('ADC_Marketing_Export');
    $instance = $reflection->newInstanceWithoutConstructor();
    $method = $reflection->getMethod('export_users');
    $method->setAccessible(true);
    $method->invoke($instance, 'yes', $start_date, $end_date, 'utilizatori-consimtamant');
    exit(0);
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

/**
 * @return array{csv: string, queries: array, code: int, stderr: string}
 */
function run_export_scenario(int $count, int $in_count, string $start_date, string $end_date): array
{
    $log_path = (string) tempnam(sys_get_temp_dir(), 'adc-export-');
    $command = array(
        PHP_BINARY,
        __FILE__,
        'child',
        (string) $count,
        (string) $in_count,
        $start_date,
        $end_date,
        $log_path,
    );
    $descriptors = array(
        0 => array('pipe', 'r'),
        1 => array('pipe', 'w'),
        2 => array('pipe', 'w'),
    );
    $process = proc_open($command, $descriptors, $pipes);
    check(is_resource($process), 'proc_open child');
    fclose($pipes[0]);
    $stdout = (string) stream_get_contents($pipes[1]);
    $stderr = (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($process);

    $queries_raw = (string) file_get_contents($log_path);
    unlink($log_path);
    $queries = json_decode($queries_raw, true);
    check(is_array($queries), 'child query log is valid JSON');

    return array('csv' => $stdout, 'queries' => $queries, 'code' => $code, 'stderr' => $stderr);
}

function scenario_label(string $label, int $count, int $in_count, string $start_date, string $end_date): void
{
    $result = run_export_scenario($count, $in_count, $start_date, $end_date);
    check(0 === $result['code'], "{$label}: child exits 0 (got {$result['code']})");
    check('' === $result['stderr'], "{$label}: no stderr ({$result['stderr']})");

    $csv = $result['csv'];
    check(str_starts_with($csv, "\xEF\xBB\xBF"), "{$label}: CSV starts with UTF-8 BOM");

    $body = substr($csv, 3);
    $lines = explode("\n", rtrim($body, "\n"));
    check('Email;Telefon;Nume;Prenume' === ($lines[0] ?? ''), "{$label}: header row and ';' separator preserved");

    $has_filter = '' !== $start_date || '' !== $end_date;
    $expected_ids = array();
    $limit = $has_filter ? min($count, $in_count) : $count;
    for ($id = 1; $id <= $limit; $id++) {
        $expected_ids[] = $id;
    }

    $data_lines = array_slice($lines, 1);
    check(count($data_lines) === count($expected_ids), "{$label}: exported rows " . count($data_lines) . ' expected ' . count($expected_ids));

    $seen_emails = array();
    foreach ($data_lines as $index => $line) {
        $columns = str_getcsv($line, ';', '"', '');
        check(4 === count($columns), "{$label}: row {$index} has 4 columns");
        $expected_id = $expected_ids[$index];
        check('user' . $expected_id . '@example.test' === $columns[0], "{$label}: row {$index} email matches ID {$expected_id}");
        check('0711000' . str_pad((string) $expected_id, 3, '0', STR_PAD_LEFT) === $columns[1], "{$label}: row {$index} phone matches ID {$expected_id}");
        check('Nume' . $expected_id === $columns[2], "{$label}: row {$index} last name matches ID {$expected_id}");
        check('Prenume' . $expected_id === $columns[3], "{$label}: row {$index} first name matches ID {$expected_id}");
        $seen_emails[] = $columns[0];
    }
    check(count($seen_emails) === count(array_unique($seen_emails)), "{$label}: no duplicate rows");

    $queries = $result['queries'];
    check(count($queries) >= 1, "{$label}: get_users called at least once");
    $expected_pages = array();
    foreach ($queries as $index => $query) {
        $expected_paged = $index + 1;
        $expected_pages[] = $expected_paged;
        check(500 === $query['number'], "{$label}: query {$index} uses number=500");
        check($expected_paged === $query['paged'], "{$label}: query {$index} uses paged={$expected_paged}");
        check('ID' === $query['orderby'], "{$label}: query {$index} orderby ID");
        check(false === $query['count_total'], "{$label}: query {$index} count_total=false");
        check('_adc_marketing_consent' === $query['meta_key'] && 'yes' === $query['meta_value'], "{$label}: query {$index} filters main consent yes");
        if ($has_filter) {
            check(is_array($query['meta_query']), "{$label}: query {$index} carries date meta_query");
            $date_clauses = 0;
            foreach ($query['meta_query'] as $clause) {
                if (is_array($clause) && '_adc_marketing_consent_date' === ($clause['key'] ?? '')) {
                    $date_clauses++;
                }
            }
            $expected_clauses = ('' !== $start_date ? 1 : 0) + ('' !== $end_date ? 1 : 0);
            check($date_clauses === $expected_clauses, "{$label}: query {$index} has {$expected_clauses} date clauses");
        } else {
            check(null === $query['meta_query'], "{$label}: query {$index} has no meta_query without date filter");
        }
    }
    check($expected_pages === array_values(array_unique($expected_pages)), "{$label}: paged increments without repeats");
    if ($limit > 500) {
        check(count($queries) >= 2, "{$label}: more than 500 rows requires multiple batches");
    }
    if ($limit < 500 && count($expected_ids) < 500) {
        check(1 === count($queries), "{$label}: fewer than 500 rows stops after one batch");
    }
}

scenario_label('0 users no filter', 0, 0, '', '');
scenario_label('0 users with filter', 0, 0, '2026-01-01', '2026-01-31');
scenario_label('500 users no filter', 500, 500, '', '');
scenario_label('500 users with filter (250 in range)', 500, 250, '2026-01-01', '2026-01-31');
scenario_label('501 users no filter', 501, 501, '', '');
scenario_label('501 users with filter (300 in range)', 501, 300, '2026-01-01', '2026-01-31');
scenario_label('501 users with filter (all in range)', 501, 501, '2026-01-01', '2026-01-31');

echo "PASS: marketing export pagination (0/500/501 users, with and without date filter)\n";
exit(0);
