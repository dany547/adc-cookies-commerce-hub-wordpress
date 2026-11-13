<?php
/** Standalone authenticated-encryption regression tests. */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message, string $file, int $line): never { throw new ErrorException($message, 0, $severity, $file, $line); });
define('ABSPATH', '/offline/');
function wp_salt(string $scheme = 'auth'): string { return 'offline-test-salt'; }
require dirname(__DIR__) . '/includes/core/class-adc-secrets.php';
function check(bool $condition, string $message): void { if (!$condition) { throw new RuntimeException($message); } }

check('' === ADC_Secrets::seal(''), 'empty string remains empty');
check('plain passthrough' === ADC_Secrets::open('plain passthrough'), 'unprefixed passthrough');
if (function_exists('sodium_crypto_secretbox')) {
    $sealed = ADC_Secrets::seal('sodium-roundtrip');
    check(str_starts_with($sealed, 'enc2:s'), 'sodium format selected');
    check('sodium-roundtrip' === ADC_Secrets::open($sealed), 'sodium round trip');
    $raw = base64_decode(substr($sealed, 6), true);
    $raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);
    check('' === ADC_Secrets::open('enc2:s' . base64_encode($raw)), 'tampered sodium ciphertext rejected');
    $key = hash('sha256', wp_salt('auth'), true);
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $legacy = 'enc1:' . base64_encode($nonce . sodium_crypto_secretbox('legacy sodium', $nonce, $key));
    check('legacy sodium' === ADC_Secrets::open($legacy), 'legacy sodium opens');
    $wrong_key = hash('sha256', 'different-test-salt', true);
    $wrong_nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $wrong_ciphertext = sodium_crypto_secretbox('wrong key fixture', $wrong_nonce, $wrong_key);
    check('' === ADC_Secrets::open('enc1:' . base64_encode($wrong_nonce . $wrong_ciphertext)), 'wrong-key legacy sodium rejected');
    $tampered = $raw;
    $tampered[0] = chr(ord($tampered[0]) ^ 1);
    check('' === ADC_Secrets::open('enc1:' . base64_encode($tampered)), 'tampered legacy sodium rejected');
}
if (function_exists('openssl_encrypt')) {
    $key = hash('sha256', wp_salt('auth'), true);
    $nonce = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt('openssl-fixture', 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
    check(false !== $ciphertext, 'OpenSSL fixture generated');
    $fixture = 'enc2:o' . base64_encode($nonce . $tag . $ciphertext);
    check('openssl-fixture' === ADC_Secrets::open($fixture), 'OpenSSL fixture opens');
    $raw = base64_decode(substr($fixture, 6), true);
    $raw[12] = chr(ord($raw[12]) ^ 1);
    check('' === ADC_Secrets::open('enc2:o' . base64_encode($raw)), 'tampered GCM tag rejected');
}
check('legacy base64' === ADC_Secrets::open('enc1:' . base64_encode('legacy base64')), 'legacy base64 uses one decode');
check('' === ADC_Secrets::open('enc1:' . base64_encode("\xFF\x00invalid")), 'non-printable legacy payload rejected');
$sealed = ADC_Secrets::seal('no-fallback-check');
check(str_starts_with($sealed, 'enc2:s') || str_starts_with($sealed, 'enc2:o'), 'seal never emits plaintext Base64');
echo "PASS secrets security tests\n";
