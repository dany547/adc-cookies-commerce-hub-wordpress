<?php
/**
 * Offline checks for ADC_Admin_UI (docs/design/COMPONENTS.md §5).
 *
 * The WordPress escaping functions are stubbed with real HTML escaping so the
 * assertions below can prove that hostile input never reaches the markup, and
 * the expected class names come from assets/css/adc-hub-components.css.
 *
 * Usage: php tests/admin-ui-test.php
 */

declare(strict_types=1);

define('ABSPATH', '/x/');

// Escaping stubs behave like the WordPress originals for the cases under test.
function esc_html(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_attr(string $text): string { return htmlspecialchars($text, ENT_QUOTES, 'UTF-8'); }
function esc_url(string $url): string { return htmlspecialchars($url, ENT_QUOTES, 'UTF-8'); }

$ui_path = dirname(__DIR__) . '/includes/admin/class-adc-admin-ui.php';
require $ui_path;

$failed = 0;
function check(bool $ok, string $label): void
{
    global $failed;
    echo ($ok ? 'OK   ' : 'FAIL ') . $label . "\n";
    $failed += $ok ? 0 : 1;
}

function has(string $haystack, string $needle): bool
{
    return str_contains($haystack, $needle);
}

/** Hostile payload used for every string parameter. */
$xss = '<script>alert("x")</script>';
$xss_escaped = '&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;';

// --- Wiring: autoloader convention + final class + no output -------------
$class = new ReflectionClass('ADC_Admin_UI');
$expected_file = 'class-adc-' . str_replace('_', '-', strtolower(substr('ADC_Admin_UI', 4))) . '.php';
check($class->isFinal(), 'ADC_Admin_UI is final');
check($expected_file === basename($ui_path), 'file name matches the autoloader convention (' . $expected_file . ')');
check(!str_contains((string) file_get_contents($ui_path), 'echo '), 'the helper never echoes (all methods return strings)');

// --- Button --------------------------------------------------------------
$btn = ADC_Admin_UI::button('Salvează modificările');
check(has($btn, 'class="adc-btn"') && !has($btn, 'adc-btn--'), 'button(): secondary is the default variant');
check(has($btn, 'type="button"'), 'button(): renders a type="button" element');
check(has(ADC_Admin_UI::button('X', 'primary'), 'class="adc-btn adc-btn--primary"'), 'button(): primary modifier');
check(has(ADC_Admin_UI::button('X', 'ghost'), 'adc-btn adc-btn--ghost'), 'button(): ghost modifier');
check(has(ADC_Admin_UI::button('X', 'danger'), 'adc-btn adc-btn--danger'), 'button(): danger modifier');
check(!has(ADC_Admin_UI::button('X', 'bogus'), 'adc-btn--'), 'button(): unknown variant falls back to secondary');

$link = ADC_Admin_UI::button('Vezi detalii', 'ghost', array(), 'https://shop.test/a?b=1<java&c="2"');
check(has($link, '<a class="adc-btn adc-btn--ghost"') && has($link, 'href="https://shop.test/a'), 'button(href): renders an anchor');
check(!has($link, '<java') && !has($link, 'c="2"'), 'button(href): href is escaped through esc_url()');

$danger = ADC_Admin_UI::button($xss, 'danger', array(
    'data-confirm' => 'Șterge "tot"',
    'disabled'     => true,
    'aria-describedby' => 'why',
    'aria-hidden'  => false,
));
check(!has($danger, '<script>') && has($danger, $xss_escaped), 'button(): the label escapes <script> and quotes');
check(has($danger, 'data-confirm="Șterge &quot;tot&quot;"'), 'button(): attribute values are escaped (quotes)');
check(has($danger, ' disabled') && has($danger, 'aria-describedby="why"'), 'button(): boolean-true attrs render, string attrs render');
check(!has($danger, 'aria-hidden'), 'button(): boolean-false attrs are omitted');

$submit = ADC_Admin_UI::button('Trimite', 'primary', array('type' => 'submit'));
check(has($submit, 'type="submit"') && !has($submit, 'type="button"'), 'button(): attrs["type"] overrides the default type');

// --- Loading button ------------------------------------------------------
$loading = ADC_Admin_UI::button_loading('Se salvează…', 'secondary', array('name' => 'save'));
check(has($loading, 'aria-busy="true"'), 'button_loading(): aria-busy="true"');
check(has($loading, ' disabled') && has($loading, 'name="save"'), 'button_loading(): disabled by default, caller attrs kept');
check(has($loading, 'class="adc-btn__spinner" aria-hidden="true"') && has($loading, 'Se salvează…'), 'button_loading(): spinner plus loading text');
check(has(ADC_Admin_UI::button_loading('X'), 'adc-btn--primary'), 'button_loading(): primary by default');

// --- Field ---------------------------------------------------------------
$field = ADC_Admin_UI::field('adc-gtm-id', 'gtm_id', 'ID container', 'GTM-ABC123', 'text', 'Ajutor', 'Valoare invalidă');
check(has($field, 'class="adc-field"') && has($field, 'class="adc-field__label" for="adc-gtm-id"'), 'field(): base + label markup');
check(has($field, 'class="adc-field__control"') && has($field, 'value="GTM-ABC123"'), 'field(): input with the control class and value');
check(has($field, 'aria-describedby="adc-gtm-id-help adc-gtm-id-err"'), 'field(): aria-describedby lists help then error');
check(has($field, 'aria-invalid="true"'), 'field(): aria-invalid="true" when an error is present');
check(has($field, 'id="adc-gtm-id-help" class="adc-field__help"') && has($field, 'id="adc-gtm-id-err" class="adc-field__error"'), 'field(): help and error paragraphs are addressable');

$plain = ADC_Admin_UI::field('f', 'f', 'Etichetă', 'v');
check(!has($plain, 'aria-describedby') && !has($plain, 'aria-invalid'), 'field(): no help/error means no aria-describedby/aria-invalid');

$hostile = ADC_Admin_UI::field('f', 'f', $xss, '"><script>', 'text', $xss, $xss);
check(!has($hostile, '<script>') && has($hostile, $xss_escaped), 'field(): label/help/error escape hostile input');
check(has($hostile, 'value="&quot;&gt;&lt;script&gt;"'), 'field(): value is escaped in the attribute context');

$secret = ADC_Admin_UI::field('api-key', 'api_key', 'Cheie API', '', 'password');
check(has($secret, 'type="password"'), 'field(): password type is preserved (secrets are never echoed)');
check(has(ADC_Admin_UI::field('bad', 'bad', 'X', '', 'bogus'), 'type="text"'), 'field(): unknown type falls back to text');

$select = ADC_Admin_UI::field('mode', 'mode', 'Mod', 'gtm', 'select', null, null, array(
    'direct' => 'Direct',
    'gtm'    => 'Prin GTM',
));
check(has($select, '<select') && has($select, 'class="adc-field__control"'), 'field(select): renders a select with the control class');
check(has($select, '<option value="gtm" selected>Prin GTM</option>'), 'field(select): the current value is selected');
check(has($select, '<option value="direct">Direct</option>') && !has($select, '<option value="direct" selected>'), 'field(select): other options stay unselected');

$textarea = ADC_Admin_UI::field('msg', 'msg', 'Mesaj', '</textarea><script>x</script>', 'textarea');
check(has($textarea, '<textarea') && has($textarea, '&lt;/textarea&gt;&lt;script&gt;'), 'field(textarea): closing tags are escaped inside the element');

// --- Checkbox / switch / segmented --------------------------------------
$check_box = ADC_Admin_UI::checkbox('consent', 'consent', 'Accept', true);
check(has($check_box, 'class="adc-check"') && has($check_box, 'class="adc-check__input"'), 'checkbox(): label + input classes');
check(has($check_box, 'class="adc-check__label">Accept</span>'), 'checkbox(): label span');
check(has($check_box, 'type="checkbox"') && has($check_box, 'value="1"') && has($check_box, ' checked'), 'checkbox(): checked state and value');
check(!has(ADC_Admin_UI::checkbox('c', 'c', 'X', false), ' checked'), 'checkbox(): unchecked omits the checked attribute');
check(!has(ADC_Admin_UI::checkbox('c', 'c', $xss), '<script>'), 'checkbox(): the label is escaped');

$switch = ADC_Admin_UI::switch_control('show', 'show', 'Afișează bifa', true);
check(has($switch, 'class="adc-switch-wrap"') && has($switch, 'role="switch"') && has($switch, 'class="adc-switch"'), 'switch_control(): switch role inside the wrap');
check(has($switch, ' checked') && !has(ADC_Admin_UI::switch_control('s', 's', 'X', false), ' checked'), 'switch_control(): checked follows $on');
check(!has(ADC_Admin_UI::switch_control('s', 's', $xss, false), '<script>'), 'switch_control(): the label is escaped');

$seg = ADC_Admin_UI::segmented('Interval', array('7' => '7 zile', '30' => '30 de zile'), '7');
check(has($seg, 'class="adc-segmented" role="group" aria-label="Interval"'), 'segmented(): group role and aria-label');
check(has($seg, '<button class="adc-segmented__option" type="button" aria-pressed="true">7 zile'), 'segmented(): the current option is aria-pressed="true"');
check(has($seg, 'aria-pressed="false">30 de zile'), 'segmented(): the other option is aria-pressed="false"');
check(!has($seg, 'name='), 'segmented(no name): buttons are type="button" without a name');

$seg_form = ADC_Admin_UI::segmented('Temă interfață', array('light' => 'Luminos', 'dark' => 'Întunecat'), 'dark', 'theme');
check(has($seg_form, 'type="submit" name="theme" value="light" aria-pressed="false"'), 'segmented(name): submit buttons carry name/value');
check(has($seg_form, 'type="submit" name="theme" value="dark" aria-pressed="true"'), 'segmented(name): the current value is pressed');
check(!has(ADC_Admin_UI::segmented($xss, array('a' => 'A'), 'a'), '<script>'), 'segmented(): aria-label is escaped');

// --- Settings row / section --------------------------------------------
$row = ADC_Admin_UI::settings_row('Checkout', '<input class="adc-field__control" type="text">', 'O linie de descriere.', false, 'r1');
check(has($row, '<li class="adc-row">') && has($row, 'class="adc-rows"') === false, 'settings_row(): plain row list item');
check(has($row, '<p class="adc-row__title" id="r1">Checkout</p>'), 'settings_row(): title with the id used by aria-labelledby');
check(has($row, '<p class="adc-row__desc">O linie de descriere.</p>'), 'settings_row(): description');
check(has($row, '<div class="adc-row__control"><input class="adc-field__control" type="text"></div>'), 'settings_row(): pre-escaped control HTML passes through untouched');
check(has(ADC_Admin_UI::settings_row('T', ''), '<li class="adc-row">'), 'settings_row(): no description means no description paragraph');
check(has(ADC_Admin_UI::settings_row('T', '', null, true), 'class="adc-row adc-row--stacked"'), 'settings_row(): stacked modifier');
check(!has(ADC_Admin_UI::settings_row($xss, '', $xss, false, 'r'), '<script>'), 'settings_row(): title and description are escaped');

$section = ADC_Admin_UI::section('Checkout', array($row), 'Descriere secțiune', 's1');
check(has($section, '<section class="adc-section" aria-labelledby="s1">'), 'section(): section element wired to its heading');
check(has($section, '<h2 class="adc-section__title" id="s1">Checkout</h2>'), 'section(): heading class and id');
check(has($section, '<p class="adc-section__desc">Descriere secțiune</p>'), 'section(): description paragraph');
check(has($section, '<ul class="adc-rows" role="list"><li class="adc-row">'), 'section(): rows are wrapped in the rows list');
check(has(ADC_Admin_UI::section('T', array()), '<section class="adc-section">'), 'section(): no id means no aria-labelledby');
check(!has(ADC_Admin_UI::section($xss, array(), $xss), '<script>'), 'section(): title and description are escaped');

// --- KPI ----------------------------------------------------------------
$zero = ADC_Admin_UI::kpi('Comenzi', '0', 'comenzi', 'Ultimele 30 de zile · WooCommerce');
check(has($zero, 'class="adc-stat"') && !has($zero, 'adc-stat--'), 'kpi(0): a confirmed zero keeps the plain variant');
check(has($zero, '<p class="adc-stat__value">0<span class="adc-stat__unit">comenzi</span></p>'), 'kpi(): value with unit span');
check(has($zero, '<p class="adc-stat__label">Comenzi</p>'), 'kpi(): label paragraph');
check(has($zero, 'class="adc-stat__meta">Ultimele 30 de zile · WooCommerce</p>'), 'kpi(): meta line');

$null = ADC_Admin_UI::kpi('Venit', null);
check(has($null, '<p class="adc-stat__value">-</p>') && has($null, 'class="adc-stat"') === true, 'kpi(null): no value renders a hyphen without a modifier');

$unavailable = ADC_Admin_UI::kpi('Venit', '128', null, 'Nedisponibil', 'unavailable');
check(has($unavailable, 'class="adc-stat adc-stat--unavailable"'), 'kpi(unavailable): modifier class');
check(has($unavailable, '<p class="adc-stat__value">-</p>') && !has($unavailable, '128'), 'kpi(unavailable): the hyphen wins over the passed value');

$unconfigured = ADC_Admin_UI::kpi('Conversii', null, null, null, 'unconfigured');
check(has($unconfigured, 'class="adc-stat adc-stat--unconfigured"'), 'kpi(unconfigured): modifier class');
check(has($unconfigured, '<p class="adc-stat__value">Neconectat</p>'), 'kpi(unconfigured): Romanian "Neconectat"');

$error = ADC_Admin_UI::kpi('Conversii', null, null, 'Eroare API', 'error');
check(has($error, 'class="adc-stat adc-stat--error"'), 'kpi(error): modifier class');
check(has($error, '<p class="adc-stat__value">Eșuat</p>'), 'kpi(error): "Eșuat" when no value is known');
check(has(ADC_Admin_UI::kpi('X', '5', null, null, 'error'), '<p class="adc-stat__value">5</p>'), 'kpi(error): a known value is still shown');
check(has(ADC_Admin_UI::kpi('X', '1', null, null, 'bogus'), 'class="adc-stat"'), 'kpi(): unknown state falls back to ok');
check(!has(ADC_Admin_UI::kpi($xss, $xss, $xss, $xss), '<script>'), 'kpi(): label/value/unit/meta are escaped');

$kpis = ADC_Admin_UI::kpi_row(array($zero, $null, $unavailable, $unconfigured, $error));
check(has($kpis, '<ul class="adc-stats" role="list">'), 'kpi_row(): stats list markup');
check(4 === substr_count($kpis, 'class="adc-stat__label"'), 'kpi_row(): at most four KPIs are rendered');

// --- Table --------------------------------------------------------------
$columns = array(
    array('label' => 'Platformă'),
    array('label' => 'Produse', 'num' => true),
    array('label' => 'Acțiuni', 'sr_only' => true, 'actions' => true),
);
$table = ADC_Admin_UI::table($columns, array(
    array('Google', '1 204', '<a class="adc-btn adc-btn--ghost" href="#">Vezi</a>'),
), 'Sincronizare', 'Nu există date.');
check(has($table, '<div class="adc-table-wrap">') && has($table, '<table class="adc-table">'), 'table(): wrapper and table classes');
check(has($table, '<caption>Sincronizare</caption>'), 'table(): caption');
check(has($table, '<th scope="col">Platformă</th>'), 'table(): plain column heading');
check(has($table, '<th scope="col" class="adc-table__num">Produse</th>'), 'table(): numeric column heading');
check(has($table, '<th scope="col"><span class="adc-sr-only">Acțiuni</span></th>'), 'table(): screen-reader-only heading');
check(has($table, '<tr><th scope="row">Google</th><td class="adc-table__num">1 204</td><td class="adc-table__actions"><a class="adc-btn adc-btn--ghost" href="#">Vezi</a></td></tr>'), 'table(): row header, numeric cell and pre-escaped actions cell');
check(!has(ADC_Admin_UI::table($columns, array(), $xss), '<script>'), 'table(): the caption is escaped');

$empty = ADC_Admin_UI::table($columns, array(), null, 'Nu există date.');
check(has($empty, '<tbody><tr><td colspan="3">'), 'table(empty): a single row spans every column');
check(has($empty, 'class="adc-notice adc-notice--empty" role="status"'), 'table(empty): reuses the empty notice variant');
check(has($empty, '<p class="adc-notice__body">Nu există date.</p>'), 'table(empty): shows the message');
check(has(ADC_Admin_UI::table($columns, array()), 'Nu există date.'), 'table(empty): Romanian default message');
check(!has(ADC_Admin_UI::table($columns, array(), null, $xss), '<script>'), 'table(empty): the empty message is escaped');

// --- Notice -------------------------------------------------------------
$notice = ADC_Admin_UI::notice('warning', 'Ce s-a întâmplat.', 'Necesită configurare', '<a class="adc-btn" href="#">Configurează</a>');
check(has($notice, 'class="adc-notice adc-notice--warning" role="status"'), 'notice(warning): modifier and polite role');
check(has($notice, '<p class="adc-notice__title">Necesită configurare</p>'), 'notice(): title paragraph');
check(has($notice, '<p class="adc-notice__body">Ce s-a întâmplat.</p>'), 'notice(): body paragraph');
check(has($notice, '<div class="adc-notice__actions"><a class="adc-btn" href="#">Configurează</a></div>'), 'notice(): pre-escaped actions pass through');

$alert = ADC_Admin_UI::notice('error', 'A eșuat.', 'Eroare', '', 'abc123');
check(has($alert, 'class="adc-notice adc-notice--error" role="alert"'), 'notice(error): assertive role="alert"');
check(has($alert, '<span class="adc-notice__ref">ref: abc123</span>'), 'notice(): support reference');
check(has(ADC_Admin_UI::notice('info', 'Info'), '<div class="adc-notice" role="status">'), 'notice(info): the base variant has no modifier');
check(has(ADC_Admin_UI::notice('success', 'OK'), 'adc-notice--success'), 'notice(success): modifier');
check(has(ADC_Admin_UI::notice('empty', 'Gol'), 'adc-notice--empty'), 'notice(empty): modifier');
check(has(ADC_Admin_UI::notice('bogus', 'X'), 'class="adc-notice" role="status"'), 'notice(): unknown type falls back to info');
check(!has(ADC_Admin_UI::notice('warning', $xss, $xss, '', $xss), '<script>'), 'notice(): body/title/ref are escaped');

// --- State --------------------------------------------------------------
check(has(ADC_Admin_UI::state('Activ', 'on'), 'class="adc-state adc-state--on"'), 'state(on): success modifier');
check(has(ADC_Admin_UI::state('În curs', 'warning'), 'adc-state--warning'), 'state(warning): warning modifier');
check(has(ADC_Admin_UI::state('Eșuat', 'error'), 'adc-state--error'), 'state(error): error modifier');
check('<span class="adc-state">Inactiv</span>' === ADC_Admin_UI::state('Inactiv'), 'state(off): the default is the muted base class only');
check(!has(ADC_Admin_UI::state('X', 'bogus'), 'adc-state--'), 'state(): unknown tone falls back to off');
check(!has(ADC_Admin_UI::state($xss), '<script>'), 'state(): the label is escaped');

// --- Modal --------------------------------------------------------------
$modal = ADC_Admin_UI::modal('m1', 'Titlu', '<p>Corp</p>', '<button type="button" class="adc-btn">Anulează</button>');
check(has($modal, '<dialog class="adc-modal" data-adc-modal="m1" aria-labelledby="m1" aria-modal="true">'), 'modal(): dialog with aria-modal and labelledby');
check(has($modal, '<h2 class="adc-modal__title" id="m1">Titlu</h2>'), 'modal(): title carries the labelledby id');
check(has($modal, 'class="adc-btn adc-btn--ghost adc-modal__close">Închide</button>'), 'modal(): default close label is Romanian (Închide)');
check(has($modal, '<div class="adc-modal__header">') && has($modal, '<div class="adc-modal__body"><p>Corp</p></div>'), 'modal(): header and pre-escaped body');
check(has($modal, '<div class="adc-modal__footer"><button type="button" class="adc-btn">Anulează</button></div>'), 'modal(): footer markup');
check(!has(ADC_Admin_UI::modal('m2', 'T', 'B'), 'adc-modal__footer'), 'modal(): no footer without footer HTML');
check(has(ADC_Admin_UI::modal('m3', 'T', 'B', '', 'Renunță'), 'adc-modal__close">Renunță'), 'modal(): close label is overridable');
check(!has(ADC_Admin_UI::modal('m4', $xss, 'B', '', $xss), '<script>'), 'modal(): title and close label are escaped');

// --- Cross-cutting: no inline styles, no colour literals ----------------
$samples = array($btn, $loading, $field, $check_box, $switch, $seg, $seg_form, $row, $section, $zero, $kpis, $table, $empty, $notice, $alert, $modal);
$style_ok = true;
$hex_ok = true;
foreach ($samples as $html) {
    if (has($html, 'style="')) {
        $style_ok = false;
    }
    if (1 === preg_match('/#[0-9a-fA-F]{3,8}\b/', $html)) {
        $hex_ok = false;
    }
}
check($style_ok, 'no helper emits an inline style attribute');
check($hex_ok, 'no helper emits a colour literal');

exit($failed > 0 ? 1 : 0);
