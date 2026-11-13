<?php
/**
 * Secret sealing at rest with authenticated encryption.
 *
 * Current formats: enc2:s (sodium secretbox) and enc2:o (OpenSSL AES-256-GCM).
 * Legacy enc1 values remain readable for migration compatibility.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Encrypt/decrypt small secrets (API tokens) stored in options.
 */
final class ADC_Secrets
{
    /**
     * Ciphertext prefix stored in the database.
     */
    private const PREFIX = 'enc2:';

    /** Legacy ciphertext prefix. */
    private const LEGACY_PREFIX = 'enc1:';

    /**
     * sodium_crypto_secretbox nonce length in bytes (fixed by the
     * XChaCha20-Poly1305 spec; the SODIUM_CRYPTO_SECRETBOX_NONCE_BYTES
     * constant is not available on every build).
     */
    private const NONCE_BYTES = 24;

    /** Cached raw key bytes. */
    private static ?string $key = null;

    /** Check whether a value uses a recognized sealed format. */
    public static function is_sealed(string $value): bool
    {
        return str_starts_with($value, self::PREFIX) || str_starts_with($value, self::LEGACY_PREFIX);
    }

    /**
     * Seal (encrypt) a plaintext secret. '' stays ''.
     *
     * @param string $plain Plaintext secret.
     * @return string Sealed value (prefix enc1:).
     */
    public static function seal(string $plain): string
    {
        if ('' === $plain) {
            return '';
        }

        $key = self::key();
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(self::NONCE_BYTES);
            return self::PREFIX . 's' . base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
        }

        if (function_exists('openssl_encrypt')) {
            $nonce = random_bytes(12);
            $tag = '';
            $ciphertext = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
            if (false !== $ciphertext && 16 === strlen($tag)) {
                return self::PREFIX . 'o' . base64_encode($nonce . $tag . $ciphertext);
            }
        }

        throw new RuntimeException('No supported authenticated encryption method is available.');
    }

    /**
     * Open (decrypt) a sealed value. Values without the prefix (legacy
     * plaintext or constant overrides) are returned unchanged.
     *
     * @param string $sealed Sealed value.
     * @return string Plaintext ('' when it cannot be decrypted).
     */
    public static function open(string $sealed): string
    {
        if ('' === $sealed) {
            return '';
        }

        if (str_starts_with($sealed, self::PREFIX)) {
            $method = $sealed[strlen(self::PREFIX)] ?? '';
            $raw = base64_decode(substr($sealed, strlen(self::PREFIX) + 1), true);
            if (false === $raw) {
                return '';
            }

            $key = self::key();
            if ('s' === $method && function_exists('sodium_crypto_secretbox_open') && strlen($raw) > self::NONCE_BYTES) {
                $plain = sodium_crypto_secretbox_open(substr($raw, self::NONCE_BYTES), substr($raw, 0, self::NONCE_BYTES), $key);
                return false === $plain ? '' : $plain;
            }
            if ('o' === $method && function_exists('openssl_decrypt') && strlen($raw) > 28) {
                $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
                return false === $plain ? '' : $plain;
            }
            return '';
        }

        if (str_starts_with($sealed, self::LEGACY_PREFIX)) {
            $raw = base64_decode(substr($sealed, strlen(self::LEGACY_PREFIX)), true);
            if (false === $raw) {
                return '';
            }
            $key = self::key();
            if (function_exists('sodium_crypto_secretbox_open') && strlen($raw) > self::NONCE_BYTES) {
                $plain = sodium_crypto_secretbox_open(substr($raw, self::NONCE_BYTES), substr($raw, 0, self::NONCE_BYTES), $key);
                if (false !== $plain) {
                    return $plain;
                }
            }
            return 1 === preg_match('/\\A[\\P{C}\\t\\r\\n]*\\z/u', $raw) ? $raw : '';
        }

        return $sealed;
    }

    /** Return the 32-byte site-specific encryption key. */
    private static function key(): string
    {
        if (null === self::$key) {
            self::$key = hash('sha256', wp_salt('auth'), true);
        }
        return self::$key;
    }
}
