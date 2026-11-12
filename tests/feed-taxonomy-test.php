<?php
declare(strict_types=1);

$GLOBALS['taxonomy_test_directory'] = sys_get_temp_dir() . '/adc-taxonomy-' . bin2hex(random_bytes(8));
mkdir($GLOBALS['taxonomy_test_directory']);
$GLOBALS['taxonomy_deleted_option'] = null;

function apply_filters(string $hook, mixed $value): mixed
{
    if ('adc_feed_taxonomy_dir' !== $hook || !empty($GLOBALS['taxonomy_use_real_data'])) {
        return $value;
    }
    return $GLOBALS['taxonomy_test_directory'];
}
function delete_option(string $option): bool
{
    $GLOBALS['taxonomy_deleted_option'] = $option;
    return true;
}

require __DIR__ . '/../includes/feeds/class-adc-feed-taxonomy.php';

function taxonomy_check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: $message\n");
        exit(1);
    }
}

// An inline English fixture exercises Romanian fallback without relying on C1's data files.
$bundle = array(
    'version' => '2021-09-21',
    'locale' => 'en-US',
    'count' => 3,
    'items' => array(
        array(100, 0, 'Îmbrăcăminte'),
        array(200, 100, 'Haine'),
        array(2271, 200, 'Rochii'),
    ),
);
file_put_contents($GLOBALS['taxonomy_test_directory'] . '/google-product-taxonomy.en-US.json', json_encode($bundle));

$valid = "# Google_Product_Taxonomy_Version: 2025-01-06\n"
    . "1 - Îmbrăcăminte și accesorii > Îmbrăcăminte\n"
    . "2 - Script <script>alert(1)</script> ca text\n";
$parsed = ADC_Feed_Taxonomy::parse($valid);
taxonomy_check($parsed['ok'] && $parsed['version'] === '2025-01-06'
    && $parsed['items'][0] === array('id' => '1', 'path' => 'Îmbrăcăminte și accesorii > Îmbrăcăminte'),
    'valid Romanian fixture returns its version and validated paths');
taxonomy_check($parsed['items'][1]['path'] === 'Script <script>alert(1)</script> ca text',
    'script-like path is preserved as text without any HTML emission');
$bom_parsed = ADC_Feed_Taxonomy::parse("\xEF\xBB\xBF" . $valid);
taxonomy_check($bom_parsed['ok'] && $bom_parsed['version'] === '2025-01-06', 'UTF-8 BOM is accepted only before the file header');
taxonomy_check(ADC_Feed_Taxonomy::search($parsed, 'ÎMBRĂCĂMINTE')[0]['id'] === '1',
    'search is case-insensitive for Romanian diacritics');

$bad_header = ADC_Feed_Taxonomy::parse("# wrong version\n1 - Path\n");
taxonomy_check(!$bad_header['ok'] && $bad_header['error'] === 'invalid_header' && $bad_header['items'] === array(),
    'malformed header returns a structured error and no partial items');
$duplicate = ADC_Feed_Taxonomy::parse("# Google_Product_Taxonomy_Version: 2025-01-06\n1 - First\n1 - Second\n");
taxonomy_check(!$duplicate['ok'] && $duplicate['error'] === 'duplicate_id' && $duplicate['items'] === array(),
    'duplicate IDs reject the full input without partial data');
$leading_zero = ADC_Feed_Taxonomy::parse("# Google_Product_Taxonomy_Version: 2025-01-06\n1 - First\n01 - Alias\n");
taxonomy_check(!$leading_zero['ok'] && $leading_zero['error'] === 'invalid_row' && $leading_zero['items'] === array(),
    'leading-zero numeric IDs are rejected to prevent duplicate aliases');
$invalid_utf8 = ADC_Feed_Taxonomy::parse("# Google_Product_Taxonomy_Version: 2025-01-06\n1 - \xC3\x28\n");
taxonomy_check(!$invalid_utf8['ok'] && $invalid_utf8['error'] === 'invalid_utf8', 'malformed UTF-8 is rejected');
$oversized = ADC_Feed_Taxonomy::parse(str_repeat('x', 2097153));
taxonomy_check(!$oversized['ok'] && $oversized['error'] === 'input_too_large', 'input above 2 MiB is rejected');
$too_many = "# Google_Product_Taxonomy_Version: 2025-01-06\n";
for ($index = 1; $index <= 10001; ++$index) {
    $too_many .= $index . " - Path " . $index . "\n";
}
$too_many_result = ADC_Feed_Taxonomy::parse($too_many);
taxonomy_check(!$too_many_result['ok'] && $too_many_result['error'] === 'too_many_rows'
    && $too_many_result['items'] === array(), 'more than 10000 rows reject the input without partial acceptance');
$search_input = "# Google_Product_Taxonomy_Version: 2025-01-06\n";
for ($index = 1; $index <= 60; ++$index) {
    $search_input .= $index . " - Categorie test " . $index . "\n";
}
$search_result = ADC_Feed_Taxonomy::search(ADC_Feed_Taxonomy::parse($search_input), 'CATEGORIE TEST', 60);
taxonomy_check(count($search_result) === 50 && $search_result[0]['id'] === '1' && $search_result[49]['id'] === '50',
    'search is case-insensitive and capped at 50 results');

$search_fixture = ADC_Feed_Taxonomy::parse("# Google_Product_Taxonomy_Version: 2025-01-06\n"
    . "212 - Haine > Cămăși și tricouri\n"
    . "5513 - Haine > Cămăși de noapte\n"
    . "300 - Haine > Rochii\n"
    . "2271 - Haine > Rochii elegante\n");
$camasa_matches = ADC_Feed_Taxonomy::search($search_fixture, 'camasa');
taxonomy_check(array_column($camasa_matches, 'id') === array('212', '5513'),
    'folded singular search matches plural word beginnings');
taxonomy_check(array_column(ADC_Feed_Taxonomy::search($search_fixture, 'rochie'), 'id') === array('300', '2271'),
    'all query words match independently and equal-rank results retain source order');
taxonomy_check(ADC_Feed_Taxonomy::search($search_fixture, 'xyzzy') === array(), 'unmatched words return no results');
taxonomy_check(array_column(ADC_Feed_Taxonomy::search($search_fixture, '2271'), 'id') === array('2271'),
    'numeric searches return only the exact ID');
taxonomy_check(ADC_Feed_Taxonomy::fold('piñata') === 'pinata', 'extended Latin fold works without intl');

taxonomy_check(ADC_Feed_Taxonomy::locale_for('ro_RO') === 'ro-RO'
    && ADC_Feed_Taxonomy::locale_for('ro') === 'ro-RO'
    && ADC_Feed_Taxonomy::locale_for('en_GB') === 'en-US'
    && ADC_Feed_Taxonomy::locale_for('de_DE') === 'en-US', 'WordPress locales map to supported bundled locales');
taxonomy_check(str_ends_with(ADC_Feed_Taxonomy::data_file('ro-RO'), '/google-product-taxonomy.ro-RO.json'),
    'data_file returns the locale-specific absolute JSON path');
$romanian = ADC_Feed_Taxonomy::bundled('ro-RO');
taxonomy_check($romanian['ok'] && $romanian['locale'] === 'en-US' && $romanian['version'] === '2021-09-21',
    'missing Romanian data falls back to the English bundle');
taxonomy_check(ADC_Feed_Taxonomy::is_valid_id('2271') && !ADC_Feed_Taxonomy::is_valid_id('0')
    && !ADC_Feed_Taxonomy::is_valid_id('02271') && !ADC_Feed_Taxonomy::is_valid_id('999999999'),
    'ID validation requires canonical IDs present in the included bundle');
taxonomy_check(ADC_Feed_Taxonomy::path('2271', 'ro-RO') === 'Îmbrăcăminte > Haine > Rochii'
    && ADC_Feed_Taxonomy::path('02271') === null, 'path resolves valid IDs and rejects aliases');
taxonomy_check(count(ADC_Feed_Taxonomy::search($romanian, 'rochii')) === 1
    && ADC_Feed_Taxonomy::search($romanian, 'ROCHII')[0]['id'] === '2271', 'bundled results retain parse/search item shape');
taxonomy_check(ADC_Feed_Taxonomy::fold('CĂMAȘĂ') === ADC_Feed_Taxonomy::fold('camasa'),
    'fold removes Romanian diacritics and normalizes case');
ADC_Feed_Taxonomy::delete_legacy_option();
taxonomy_check($GLOBALS['taxonomy_deleted_option'] === 'adc_feed_google_taxonomy', 'legacy option deletion uses the expected key');

$GLOBALS['taxonomy_use_real_data'] = true;
$cache_property = new ReflectionProperty(ADC_Feed_Taxonomy::class, 'bundled_cache');
$cache_property->setValue(null, array());
$ro_taxonomy = ADC_Feed_Taxonomy::bundled('ro-RO');
$en_taxonomy = ADC_Feed_Taxonomy::bundled('en-US');
taxonomy_check($ro_taxonomy['ok'] && $ro_taxonomy['locale'] === 'ro-RO'
    && $en_taxonomy['ok'] && $en_taxonomy['locale'] === 'en-US', 'real Romanian and English bundled taxonomies load');
$ro_camasa = ADC_Feed_Taxonomy::search($ro_taxonomy, 'camasa');
$ro_camasă = ADC_Feed_Taxonomy::search($ro_taxonomy, 'cămașă');
taxonomy_check(array_column($ro_camasa, 'id') === array('212', '5513', '6984')
    && array_column($ro_camasă, 'id') === array_column($ro_camasa, 'id'),
    'real Romanian plain and accented camasa vectors return the normative three IDs');
foreach (array('rochie', 'rochii') as $dress_query) {
    $dress_matches = ADC_Feed_Taxonomy::search($ro_taxonomy, $dress_query);
    taxonomy_check(count($dress_matches) === 8 && $dress_matches[0]['id'] === '2271',
        'real Romanian singular and plural dress queries return eight results with 2271 first');
}
$cafea_matches = ADC_Feed_Taxonomy::search($ro_taxonomy, 'cafea');
taxonomy_check(count($cafea_matches) === 26 && $cafea_matches[0]['id'] === '1868'
    && ADC_Feed_Taxonomy::search($ro_taxonomy, 'xyzzy') === array()
    && array_column(ADC_Feed_Taxonomy::search($ro_taxonomy, '212'), 'id') === array('212'),
    'real Romanian coffee, no-match, and exact-ID vectors');
$dress_matches = ADC_Feed_Taxonomy::search($en_taxonomy, 'dress');
$dresses_matches = ADC_Feed_Taxonomy::search($en_taxonomy, 'dresses');
taxonomy_check(count($dress_matches) === 12 && $dress_matches[0]['id'] === '2271'
    && count($dresses_matches) === 8 && $dresses_matches[0]['id'] === '2271',
    'real English dress singular and plural vectors return the expected ranked results');

echo "feed-taxonomy-test: PASS\n";
