<?php
/**
 * Offline contract test for the bundled Google product taxonomy data (C1).
 *
 * Checks the pre-processed JSON files in data/ against the official fixtures,
 * the parser in ADC_Feed_Taxonomy, and the deterministic builder bin/taxonomy-build.py.
 *
 * Run: php tests/feed-taxonomy-data-test.php
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

require_once dirname(__DIR__) . '/includes/feeds/class-adc-feed-taxonomy.php';

const TAXDATA_ROOT = __DIR__ . '/..';
const TAXDATA_FIXTURE_DIR = __DIR__ . '/fixtures/google-taxonomy';
const TAXDATA_LOCALES = array(
    'ro-RO' => 'taxonomy-with-ids.ro-RO.txt',
    'en-US' => 'taxonomy-with-ids.en-US.txt',
);

function taxdata_check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: $message\n");
        exit(1);
    }
}

/** @return array{version:string,locale:string,count:int,items:array<int,array{0:int,1:int,2:string}>} */
function taxdata_load_json(string $path): array
{
    taxdata_check(is_file($path), "missing data file $path");
    $decoded = json_decode((string) file_get_contents($path), true);
    taxdata_check(is_array($decoded), "invalid JSON in $path");
    return $decoded;
}

/** Rebuild the full path of each item from its leaf chain, in source order. */
function taxdata_paths(array $items): array
{
    $leaf_by_id = array();
    $parent_by_id = array();
    foreach ($items as $item) {
        $leaf_by_id[$item[0]] = $item[2];
        $parent_by_id[$item[0]] = $item[1];
    }
    $paths = array();
    foreach ($items as $item) {
        $segments = array();
        $current = $item[0];
        $guard = 0;
        while ($current !== 0 && $guard++ < 20) {
            array_unshift($segments, $leaf_by_id[$current]);
            $current = $parent_by_id[$current];
        }
        $paths[] = array((string) $item[0], implode(' > ', $segments));
    }
    return $paths;
}

$parsed_ids = array();
$data = array();

foreach (TAXDATA_LOCALES as $locale => $fixture_name) {
    $json = taxdata_load_json(TAXDATA_ROOT . '/data/google-product-taxonomy.' . $locale . '.json');
    $data[$locale] = $json;
    $items = $json['items'];

    taxdata_check($json['version'] === '2021-09-21', "$locale version");
    taxdata_check($json['locale'] === $locale, "$locale locale field");
    taxdata_check($json['count'] === 5595, "$locale count field");
    taxdata_check(count($items) === 5595, "$locale item count");

    $roots = 0;
    $seen = array();
    foreach ($items as $index => $item) {
        taxdata_check(is_int($item[0]) && is_int($item[1]) && is_string($item[2]), "$locale item $index shape");
        if ($item[1] === 0) {
            $roots++;
        } else {
            taxdata_check(isset($seen[$item[1]]), "$locale parent {$item[1]} must appear before child {$item[0]}");
        }
        $seen[$item[0]] = true;
    }
    taxdata_check($roots === 21, "$locale expected 21 roots, got $roots");

    $fixture = (string) file_get_contents(TAXDATA_FIXTURE_DIR . '/' . $fixture_name);
    $expected = ADC_Feed_Taxonomy::parse($fixture);
    taxdata_check(true === $expected['ok'], "$locale fixture parse failed: " . ($expected['error'] ?? ''));
    taxdata_check($expected['version'] === $json['version'], "$locale version differs from fixture");
    taxdata_check(count($expected['items']) === count($items), "$locale fixture row count");

    $rebuilt = taxdata_paths($items);
    foreach ($expected['items'] as $index => $row) {
        taxdata_check($rebuilt[$index][0] === $row['id'], "$locale id mismatch at $index");
        taxdata_check($rebuilt[$index][1] === $row['path'], "$locale path mismatch for id {$row['id']}");
    }

    $ids = array();
    foreach ($items as $item) {
        $ids[$item[0]] = true;
    }
    $parsed_ids[$locale] = $ids;
}

$ro_ids = array_keys($parsed_ids['ro-RO']);
$en_ids = array_keys($parsed_ids['en-US']);
sort($ro_ids);
sort($en_ids);
taxdata_check($ro_ids === $en_ids, 'ro-RO and en-US ID sets differ');

$dress = array_values(array_filter($data['ro-RO']['items'], static fn (array $item): bool => $item[0] === 2271));
taxdata_check(count($dress) === 1 && $dress[0][2] === 'Rochii', '2271 leaf must be Rochii (ro-RO)');
$dress_en = array_values(array_filter($data['en-US']['items'], static fn (array $item): bool => $item[0] === 2271));
taxdata_check(count($dress_en) === 1 && $dress_en[0][2] === 'Dresses', '2271 leaf must be Dresses (en-US)');

// Builder: rerunning it on the fixture must reproduce the shipped files byte for byte.
$tmp_dir = sys_get_temp_dir() . '/adc-taxdata-test-' . bin2hex(random_bytes(6));
taxdata_check(mkdir($tmp_dir, 0700, true), 'cannot create temp dir');
$python = 'python3';
foreach (TAXDATA_LOCALES as $locale => $fixture_name) {
    $out = $tmp_dir . '/' . $locale . '.json';
    $cmd = sprintf(
        '%s -I %s %s %s %s 2>&1',
        escapeshellarg($python),
        escapeshellarg(TAXDATA_ROOT . '/bin/taxonomy-build.py'),
        escapeshellarg(TAXDATA_FIXTURE_DIR . '/' . $fixture_name),
        escapeshellarg($locale),
        escapeshellarg($out)
    );
    $output = array();
    $status = 0;
    exec($cmd, $output, $status);
    taxdata_check(0 === $status, "builder failed for $locale: " . implode(' ', $output));
    taxdata_check(
        (string) file_get_contents($out) === (string) file_get_contents(TAXDATA_ROOT . '/data/google-product-taxonomy.' . $locale . '.json'),
        "builder output for $locale is not byte-identical to data/"
    );
    unlink($out);
}
rmdir($tmp_dir);

echo "feed-taxonomy-data-test: PASS\n";
