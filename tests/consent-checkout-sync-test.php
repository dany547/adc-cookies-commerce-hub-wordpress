<?php
/**
 * Offline regression test for checkout / My Account consent synchronization (F2 / P1.2).
 *
 * Covers D1: an unchecked checkout box never withdraws an existing consent;
 * checkout and account both go through ADC_Channel_Consent::save();
 * per-channel and main timestamps only move when the value changes;
 * guests only touch order meta.
 *
 * Usage: php tests/consent-checkout-sync-test.php
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

$GLOBALS['adc_test_user_meta'] = array();
$GLOBALS['adc_test_user_meta_writes'] = array();
$GLOBALS['adc_test_orders'] = array();
$GLOBALS['adc_test_current_user'] = 0;

function add_action(...$args): void {}
function add_filter(...$args): void {}
function __(string $text, string $domain = 'default'): string { return $text; }
function sanitize_text_field(string $value): string { return trim($value); }
function wp_unslash($value) { return is_array($value) ? array_map('wp_unslash', $value) : stripslashes((string) $value); }
function apply_filters(string $tag, mixed $value, mixed ...$args): mixed { return $value; }
function get_option(string $name, mixed $default = false): mixed { return $default; }
function get_current_user_id(): int { return (int) $GLOBALS['adc_test_current_user']; }
function wp_verify_nonce(string $nonce, string $action): bool { return 'valid-nonce' === $nonce; }
function wc_add_notice(...$args): void {}
function wc_get_endpoint_url(...$args): string { return 'https://shop.test/my-account/marketing-consent/'; }
function wc_get_page_permalink(...$args): string { return 'https://shop.test/my-account/'; }

final class ADCTestRedirect extends RuntimeException {}

function wp_safe_redirect(string $location): void
{
    throw new ADCTestRedirect($location);
}

function adc_marketing_get_default_consent_message(): string
{
    return 'Mesaj implicit de consimțământ.';
}

function get_user_meta(int $user_id, string $key, bool $single = false): mixed
{
    return $GLOBALS['adc_test_user_meta'][$user_id][$key] ?? '';
}

function update_user_meta(int $user_id, string $key, mixed $value): bool
{
    $GLOBALS['adc_test_user_meta'][$user_id][$key] = $value;
    $GLOBALS['adc_test_user_meta_writes'][] = array($user_id, $key);
    return true;
}

final class ADCFakeOrder
{
    public array $meta = array();

    public function __construct(public int $user_id) {}

    public function get_user_id(): int { return $this->user_id; }
    public function update_meta_data(string $key, mixed $value): void { $this->meta[$key] = $value; }
    public function get_meta(string $key, bool $single = true): mixed { return $this->meta[$key] ?? ''; }
    public function save(): void {}
}

function wc_get_order(int $order_id): mixed
{
    return $GLOBALS['adc_test_orders'][$order_id] ?? false;
}

require __DIR__ . '/../includes/class-adc-channel-consent.php';
require __DIR__ . '/../includes/class-adc-consent-checkout.php';
require __DIR__ . '/../includes/class-adc-myaccount-marketing.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function reset_world(): void
{
    $GLOBALS['adc_test_user_meta'] = array();
    $GLOBALS['adc_test_user_meta_writes'] = array();
    $GLOBALS['adc_test_orders'] = array();
    $GLOBALS['adc_test_current_user'] = 0;
    $_POST = array();
    $_SERVER = array();
}

function random_order(int $user_id = 1): ADCFakeOrder
{
    $order = new ADCFakeOrder($user_id);
    $GLOBALS['adc_test_orders'][100] = $order;
    return $order;
}

function checkout_submit(int $user_id, bool $checked): ADCFakeOrder
{
    $_POST = array();
    if ($checked) {
        $_POST['adc_marketing_consent'] = '1';
    }
    $order = random_order($user_id);
    ADC_Consent_Checkout::get_instance()->save_user_consent(100);
    return $order;
}

function account_save(int $user_id, bool $email, bool $sms): void
{
    $GLOBALS['adc_test_current_user'] = $user_id;
    $_POST = array(
        'adc_save_marketing_preferences' => '1',
        'adc_marketing_preferences_nonce' => 'valid-nonce',
    );
    if ($email) {
        $_POST['adc_marketing_email_consent'] = 'yes';
    }
    if ($sms) {
        $_POST['adc_marketing_sms_consent'] = 'yes';
    }

    try {
        ADC_MyAccount_Marketing::get_instance()->save_preferences();
        check(false, 'account save must redirect after saving');
    } catch (ADCTestRedirect $redirect) {
        check(str_contains($redirect->getMessage(), 'updated=1'), 'account save redirects with updated=1');
    }
}

function user_meta(int $user_id): array
{
    return $GLOBALS['adc_test_user_meta'][$user_id] ?? array();
}

// ---------------------------------------------------------------------------
// 1. Checkout "no" on users with an existing consent never changes user meta.
// ---------------------------------------------------------------------------

// 1a. Main=yes with channels yes (normal checkout yes), then unchecked checkout.
reset_world();
checkout_submit(10, true);
$snapshot = user_meta(10);
checkout_submit(10, false);
check('yes' === user_meta(10)['_adc_marketing_consent'], 'checkout yes then no keeps main yes');
check($snapshot === user_meta(10), 'checkout no leaves all meta untouched when channels are yes');

// 1b. Legacy main=yes without channel meta.
reset_world();
$GLOBALS['adc_test_user_meta'][11] = array(
    '_adc_marketing_consent' => 'yes',
    '_adc_marketing_consent_date' => 1000,
    '_adc_marketing_consent_source' => 'account',
);
$snapshot = user_meta(11);
checkout_submit(11, false);
check($snapshot === user_meta(11), 'checkout no keeps legacy main=yes untouched (no channel meta created)');

// 1c. Already affected state: main=no with channels yes.
reset_world();
$GLOBALS['adc_test_user_meta'][12] = array(
    '_adc_marketing_consent' => 'no',
    '_adc_marketing_consent_date' => 1000,
    '_adc_marketing_consent_source' => 'checkout',
    '_adc_marketing_email_consent' => 'yes',
    '_adc_marketing_email_consent_date' => 1100,
    '_adc_marketing_sms_consent' => 'yes',
    '_adc_marketing_sms_consent_date' => 1200,
);
$snapshot = user_meta(12);
checkout_submit(12, false);
check($snapshot === user_meta(12), 'checkout no leaves main=no + channels yes untouched');

// 1d. Virgin user + unchecked checkout -> main-only no, date, source.
reset_world();
$before = time();
checkout_submit(13, false);
$after = time();
$meta = user_meta(13);
check('no' === ($meta['_adc_marketing_consent'] ?? null), 'virgin checkout no stores main=no');
check(isset($meta['_adc_marketing_consent_date']) && (int) $meta['_adc_marketing_consent_date'] >= $before && (int) $meta['_adc_marketing_consent_date'] <= $after, 'virgin checkout no stores current date');
check('checkout' === ($meta['_adc_marketing_consent_source'] ?? null), 'virgin checkout no stores source=checkout');
check(!array_key_exists('_adc_marketing_email_consent', $meta), 'virgin checkout no does not create email channel meta');
check(!array_key_exists('_adc_marketing_sms_consent', $meta), 'virgin checkout no does not create sms channel meta');

// 1e. Virgin user + checked checkout -> channels + derived main yes.
reset_world();
$before = time();
checkout_submit(14, true);
$after = time();
$meta = user_meta(14);
check('yes' === ($meta['_adc_marketing_email_consent'] ?? null), 'checkout yes stores email=yes');
check('yes' === ($meta['_adc_marketing_sms_consent'] ?? null), 'checkout yes stores sms=yes');
check('yes' === ($meta['_adc_marketing_consent'] ?? null), 'checkout yes stores main=yes');
check('checkout' === ($meta['_adc_marketing_consent_source'] ?? null), 'checkout yes stores source=checkout');
foreach (array('_adc_marketing_email_consent_date', '_adc_marketing_sms_consent_date', '_adc_marketing_consent_date') as $date_key) {
    check(isset($meta[$date_key]) && (int) $meta[$date_key] >= $before && (int) $meta[$date_key] <= $after, "checkout yes stores {$date_key}");
}

// ---------------------------------------------------------------------------
// 2. My Account saves through the same service: derived main, dates on change.
// ---------------------------------------------------------------------------

// 2a. Both channels checked from a clean user.
reset_world();
$before = time();
account_save(20, true, true);
$after = time();
$meta = user_meta(20);
check('yes' === $meta['_adc_marketing_email_consent'] && 'yes' === $meta['_adc_marketing_sms_consent'], 'account both -> channels yes');
check('yes' === $meta['_adc_marketing_consent'], 'account both -> main yes');
check('account' === $meta['_adc_marketing_consent_source'], 'account save stores source=account');
foreach (array('_adc_marketing_email_consent_date', '_adc_marketing_sms_consent_date', '_adc_marketing_consent_date') as $date_key) {
    check(isset($meta[$date_key]) && (int) $meta[$date_key] >= $before && (int) $meta[$date_key] <= $after, "account both stores {$date_key}");
}
check(ADC_Channel_Consent::has(20, 'email') && ADC_Channel_Consent::has(20, 'sms'), 'has() reflects saved channels');
check(ADC_Channel_Consent::has_any(20) && 'yes' === ADC_Channel_Consent::main_status(20), 'has_any()/main_status() reflect saved yes');

// 2b. Only one channel checked from a clean user -> main yes.
reset_world();
account_save(21, true, false);
$meta = user_meta(21);
check('yes' === $meta['_adc_marketing_email_consent'] && 'no' === $meta['_adc_marketing_sms_consent'], 'account one -> channels yes/no');
check('yes' === $meta['_adc_marketing_consent'], 'account one -> main yes');
check('account' === $meta['_adc_marketing_consent_source'], 'account one -> source account');

// 2c. Neither checked from a clean user -> main no.
reset_world();
account_save(22, false, false);
$meta = user_meta(22);
check('no' === $meta['_adc_marketing_email_consent'] && 'no' === $meta['_adc_marketing_sms_consent'], 'account none -> channels no/no');
check('no' === $meta['_adc_marketing_consent'], 'account none -> main no');
check('account' === $meta['_adc_marketing_consent_source'], 'account none -> source account');

// 2d. yes -> no writes the date; no -> no keeps it.
reset_world();
$GLOBALS['adc_test_user_meta'][23] = array(
    '_adc_marketing_email_consent' => 'yes',
    '_adc_marketing_email_consent_date' => 1000,
    '_adc_marketing_sms_consent' => 'no',
    '_adc_marketing_sms_consent_date' => 1000,
    '_adc_marketing_consent' => 'yes',
    '_adc_marketing_consent_date' => 1000,
    '_adc_marketing_consent_source' => 'checkout',
);
$before = time();
account_save(23, false, false);
$after = time();
$meta = user_meta(23);
check('no' === $meta['_adc_marketing_email_consent'] && 'no' === $meta['_adc_marketing_sms_consent'], 'withdraw -> channels no/no');
check('no' === $meta['_adc_marketing_consent'], 'withdraw -> main no');
check('account' === $meta['_adc_marketing_consent_source'], 'withdraw -> source account');
check((int) $meta['_adc_marketing_email_consent_date'] >= $before && (int) $meta['_adc_marketing_email_consent_date'] <= $after, 'yes->no updates email date');
check(1000 === (int) $meta['_adc_marketing_sms_consent_date'], 'no->no keeps sms date');
check((int) $meta['_adc_marketing_consent_date'] >= $before && (int) $meta['_adc_marketing_consent_date'] <= $after, 'yes->no updates main date');
check(!ADC_Channel_Consent::has_any(23) && 'no' === ADC_Channel_Consent::main_status(23), 'has_any()/main_status() reflect withdrawal');

// 2e. Re-saving identical values (no/no) rewrites no dates and keeps main date.
$before = time();
$GLOBALS['adc_test_user_meta'][24] = array(
    '_adc_marketing_email_consent' => 'no',
    '_adc_marketing_email_consent_date' => 1000,
    '_adc_marketing_sms_consent' => 'no',
    '_adc_marketing_sms_consent_date' => 1000,
    '_adc_marketing_consent' => 'no',
    '_adc_marketing_consent_date' => 1000,
    '_adc_marketing_consent_source' => 'checkout',
);
account_save(24, false, false);
$meta = user_meta(24);
check(1000 === (int) $meta['_adc_marketing_email_consent_date'], 'identical no/no keeps email date');
check(1000 === (int) $meta['_adc_marketing_sms_consent_date'], 'identical no/no keeps sms date');
check(1000 === (int) $meta['_adc_marketing_consent_date'], 'identical main no keeps main date');
check('account' === $meta['_adc_marketing_consent_source'], 'identical save still records source=account');

// 2f. Re-saving identical yes/yes also keeps all timestamps.
reset_world();
$GLOBALS['adc_test_user_meta'][25] = array(
    '_adc_marketing_email_consent' => 'yes',
    '_adc_marketing_email_consent_date' => 1500,
    '_adc_marketing_sms_consent' => 'yes',
    '_adc_marketing_sms_consent_date' => 1500,
    '_adc_marketing_consent' => 'yes',
    '_adc_marketing_consent_date' => 1500,
    '_adc_marketing_consent_source' => 'checkout',
);
account_save(25, true, true);
$meta = user_meta(25);
check(1500 === (int) $meta['_adc_marketing_email_consent_date'], 'identical yes/yes keeps email date');
check(1500 === (int) $meta['_adc_marketing_sms_consent_date'], 'identical yes/yes keeps sms date');
check(1500 === (int) $meta['_adc_marketing_consent_date'], 'identical yes/yes keeps main date');

// 2g. Legacy main=yes without channel meta is read as yes, and saving channels
// derives the new main and writes the missing channel dates.
reset_world();
$GLOBALS['adc_test_user_meta'][26] = array(
    '_adc_marketing_consent' => 'yes',
    '_adc_marketing_consent_date' => 1000,
);
check('yes' === ADC_Channel_Consent::main_status(26), 'main_status falls back to legacy main meta');
check(ADC_Channel_Consent::has_any(26), 'has_any sees legacy main=yes');
account_save(26, false, false);
$meta = user_meta(26);
check('no' === $meta['_adc_marketing_consent'], 'legacy main yes -> derived main no when both channels off');
check(isset($meta['_adc_marketing_email_consent_date']) && (int) $meta['_adc_marketing_email_consent_date'] > 1000, 'legacy save writes missing email date');
check(isset($meta['_adc_marketing_sms_consent_date']) && (int) $meta['_adc_marketing_sms_consent_date'] > 1000, 'legacy save writes missing sms date');
check((int) $meta['_adc_marketing_consent_date'] > 1000, 'legacy main yes -> no updates main date');
check(!ADC_Channel_Consent::has_any(26), 'has_any false after withdrawal');
check('no' === ADC_Channel_Consent::main_status(26), 'main_status no after withdrawal');

// ---------------------------------------------------------------------------
// 3. Guest checkout only writes order meta, never user meta.
// ---------------------------------------------------------------------------

reset_world();
$GLOBALS['adc_test_orders'][200] = new ADCFakeOrder(0);
$_POST = array('adc_marketing_consent' => '1');
ADC_Consent_Checkout::get_instance()->save_user_consent(200);
ADC_Consent_Checkout::get_instance()->save_order_consent(200);
$order = $GLOBALS['adc_test_orders'][200];
check('yes' === ($order->meta['_adc_marketing_consent'] ?? null), 'guest checked stores order meta yes');
check(isset($order->meta['_adc_marketing_consent_date']), 'guest checked stores order consent date');
check(array() === $GLOBALS['adc_test_user_meta'], 'guest checkout writes no user meta');

$GLOBALS['adc_test_orders'][201] = new ADCFakeOrder(0);
$_POST = array();
ADC_Consent_Checkout::get_instance()->save_user_consent(201);
ADC_Consent_Checkout::get_instance()->save_order_consent(201);
$order = $GLOBALS['adc_test_orders'][201];
check('no' === ($order->meta['_adc_marketing_consent'] ?? null), 'guest unchecked stores order meta no');
check(array() === $GLOBALS['adc_test_user_meta'], 'guest unchecked writes no user meta');

echo "PASS: consent checkout sync (checkout, account, guest)\n";
exit(0);
