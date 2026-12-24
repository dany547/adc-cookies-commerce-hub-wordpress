<?php
/**
 * Offline regression test for the REST `policy` argument cap (F4).
 *
 * The consent endpoint must reject policy versions above the current
 * ADC_Consent::policy_version() (the REST layer maps validate_callback=false
 * to HTTP 400) while accepting lower and equal versions.
 *
 * Usage: php tests/consent-policy-cap-test.php
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');

$GLOBALS['adc_test_policy_version'] = 3;

final class ADC_Consent
{
    public static function policy_version(): int
    {
        return max(1, (int) $GLOBALS['adc_test_policy_version']);
    }
}

final class ADC_Consent_State
{
    public const SOURCES = array('banner', 'modal', 'api', 'gpc', 'account', 'checkout');
}

require __DIR__ . '/../includes/consent/class-adc-consent-rest.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$method = new ReflectionMethod('ADC_Consent_Rest', 'post_args');
$method->setAccessible(true);
$args = $method->invoke(null);

check(isset($args['policy']['validate_callback']) && is_callable($args['policy']['validate_callback']), 'policy validate_callback exists');
$validate = $args['policy']['validate_callback'];

// Current policy version = 3.
check(true === $validate(0), 'policy 0 accepted');
check(true === $validate(2), 'policy lower than cap accepted');
check(true === $validate(3), 'policy equal to cap accepted');
check(true === $validate('2'), 'numeric string lower than cap accepted');
check(true === $validate('3'), 'numeric string equal to cap accepted');
check(false === $validate(4), 'policy above cap rejected (REST 400)');
check(false === $validate('4'), 'numeric string above cap rejected (REST 400)');
check(false === $validate(-1), 'negative policy rejected');
check(false === $validate('abc'), 'non-numeric policy rejected');
check(false === $validate(null), 'null policy rejected');

// Cap follows the live policy version, not a hard-coded number.
$GLOBALS['adc_test_policy_version'] = 7;
check(true === $validate(7), 'equal to updated cap accepted');
check(false === $validate(8), 'above updated cap rejected');
check(true === $validate(6), 'below updated cap accepted');

echo "PASS: consent REST policy capped at ADC_Consent::policy_version()\n";
exit(0);
