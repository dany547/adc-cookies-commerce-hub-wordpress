<?php
/**
 * "Testează conexiunea" — `from_form` must mean "unsaved values were used".
 *
 * The integration tabs send EVERY non-secret field on each run, so a non-empty
 * override set is not evidence of unsaved changes: the endpoint has to compare
 * the submitted values with the saved ones and only then flag the response.
 *
 * Usage: php tests/test-connection-fields-test.php
 */

declare(strict_types=1);

error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});

define('ABSPATH', '/offline/');
define('ADC_MARKETING_PLUGIN_DIR', dirname(__DIR__) . '/');
require ADC_MARKETING_PLUGIN_DIR . 'includes/core/class-adc-autoloader.php';
ADC_Autoloader::register();

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$differ = new ReflectionMethod(ADC_Admin_Tab_Logs::class, 'fields_differ');

$case = static function (array $overrides, array $stored, bool $expected, string $label) use ($differ): void {
    $actual = $differ->invoke(null, $overrides, $stored);
    check(is_bool($actual), $label . ': fields_differ must return bool');
    check($actual === $expected, $label . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    echo 'OK   ' . $label . "\n";
};

// Stored settings of the `meta` group (subset the test overrides).
$stored = array(
    'pixel_id'        => '112233445566778',
    'test_event_code' => 'TEST12345',
    'access_token'    => 'sealed-secret',
    'enabled'         => true,
);

// Nothing sent at all: the test ran on saved settings.
$case(array(), $stored, false, 'no overrides, saved settings used');

// The whole form resent unchanged (the just-saved case that used to lie).
$case(array(
    'pixel_id'        => '112233445566778',
    'test_event_code' => 'TEST12345',
), $stored, false, 'form mirroring the saved values is not a change');

// A secret left empty is dropped before comparison; the rest is unchanged.
$case(array(
    'pixel_id'        => '112233445566778',
    'test_event_code' => 'TEST12345',
    'access_token'    => 'sealed-secret',
), $stored, false, 'unchanged secret does not count as a change');

// A single edited field is a real unsaved change.
$case(array(
    'pixel_id'        => '999888777666555',
    'test_event_code' => 'TEST12345',
), $stored, true, 'edited pixel id is reported as a form value');

// An edited secret counts too (it is never echoed back, but it does differ).
$case(array('access_token' => 'another-secret'), $stored, true, 'edited secret is reported as a form value');

// Stored values may be typed; the form always sends strings.
$case(array('enabled' => '1'), array('enabled' => true), false, 'boolean/string equivalence is not a change');
$case(array('pixel_id' => '112233445566778'), array('pixel_id' => 112233445566778), false,
    'integer/string equivalence is not a change');

// A key the saved group does not have is by definition unsaved.
$case(array('new_field' => 'x'), $stored, true, 'unknown saved key is a change');

// Trailing whitespace already stripped by the sanitiser: still equal.
$case(array('test_event_code' => 'TEST12345'), $stored, false, 'whitespace-insensitive equal value');

// The endpoint must compute the flag BEFORE the in-memory override and return
// it as a boolean (contract unchanged).
$src = (string) file_get_contents(ADC_MARKETING_PLUGIN_DIR . 'includes/admin/class-adc-admin-tab-logs.php');
$diff_pos = strpos($src, '$from_form = self::fields_differ(');
$override_pos = strpos($src, 'ADC_Settings::override_group($group, $overrides)');
$response_pos = strpos($src, "'from_form' => \$from_form");
check(false !== $diff_pos, 'ajax_test_integration computes $from_form through fields_differ()');
check(false !== $override_pos && $diff_pos < $override_pos,
    '$from_form is computed before the override is applied');
check(false !== $response_pos && $override_pos < $response_pos,
    'the response returns the computed $from_form');
check(false === strpos($src, "'from_form' => array() !== \$overrides"),
    'the response no longer infers from_form from a non-empty override set');
echo "OK   ajax_test_integration wires the computed flag in order\n";

echo "PASS connection-test fields (from_form) tests\n";
