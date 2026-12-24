<?php
/**
 * Marketing consent service for the My Account preferences and checkout.
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Channel consent wrapper and single writer (docs/ARCHITECTURE.md §7, item 7).
 *
 * Handles the per-channel e-mail/SMS preferences and the derived main consent.
 * It is the writer for checkout and My Account; the legacy admin profile
 * writer stays independent until the evidence log ships. Cookie consent never
 * touches `_adc_marketing_*` and these preferences never change cookie consent.
 */
final class ADC_Channel_Consent
{
    /**
     * User meta key for e-mail marketing preference.
     */
    private const META_EMAIL = '_adc_marketing_email_consent';

    /**
     * User meta key for e-mail consent timestamp.
     */
    private const META_EMAIL_DATE = '_adc_marketing_email_consent_date';

    /**
     * User meta key for SMS marketing preference.
     */
    private const META_SMS = '_adc_marketing_sms_consent';

    /**
     * User meta key for SMS consent timestamp.
     */
    private const META_SMS_DATE = '_adc_marketing_sms_consent_date';

    /**
     * User meta key for the derived main marketing consent.
     */
    private const META_MAIN = '_adc_marketing_consent';

    /**
     * User meta key for the main consent timestamp.
     */
    private const META_MAIN_DATE = '_adc_marketing_consent_date';

    /**
     * User meta key for the consent source.
     */
    private const META_MAIN_SOURCE = '_adc_marketing_consent_source';

    /**
     * Whether a registered user opted in to a marketing channel.
     *
     * @param int    $user_id User ID (0 or negative means guest: returns false).
     * @param string $channel 'email' or 'sms'.
     * @return bool
     */
    public static function has(int $user_id, string $channel): bool
    {
        if ($user_id <= 0) {
            return false;
        }

        $meta_key = match ($channel) {
            'email' => self::META_EMAIL,
            'sms'   => self::META_SMS,
            default => '',
        };

        if ('' === $meta_key) {
            return false;
        }

        return 'yes' === get_user_meta($user_id, $meta_key, true);
    }

    /**
     * Whether the user has any marketing consent (channel or legacy main).
     *
     * @param int $user_id User ID.
     * @return bool
     */
    public static function has_any(int $user_id): bool
    {
        return 'yes' === self::main_status($user_id);
    }

    /**
     * Effective main consent status, deriving from channels when present and
     * falling back to the legacy main meta when channel meta is missing.
     *
     * @param int $user_id User ID.
     * @return string 'yes' or 'no'.
     */
    public static function main_status(int $user_id): string
    {
        if ($user_id <= 0) {
            return 'no';
        }

        $email = (string) get_user_meta($user_id, self::META_EMAIL, true);
        $sms = (string) get_user_meta($user_id, self::META_SMS, true);

        // Legacy rows written before channel meta existed carry only the main flag.
        if ('' === $email && '' === $sms) {
            return 'yes' === get_user_meta($user_id, self::META_MAIN, true) ? 'yes' : 'no';
        }

        return ('yes' === $email || 'yes' === $sms) ? 'yes' : 'no';
    }

    /**
     * Persist the channel preferences and the derived main consent.
     *
     * Timestamps are only refreshed when the value changes (or was missing), so
     * yes -> no records the withdrawal date while no -> no keeps the old date.
     *
     * @param int    $user_id User ID.
     * @param string $email   E-mail preference ('yes' or 'no').
     * @param string $sms     SMS preference ('yes' or 'no').
     * @param string $source  Consent source ('checkout' or 'account').
     * @return void
     */
    public static function save(int $user_id, string $email, string $sms, string $source): void
    {
        if ($user_id <= 0) {
            return;
        }

        $email = 'yes' === $email ? 'yes' : 'no';
        $sms = 'yes' === $sms ? 'yes' : 'no';
        $now = time();

        self::save_channel($user_id, self::META_EMAIL, self::META_EMAIL_DATE, $email, $now);
        self::save_channel($user_id, self::META_SMS, self::META_SMS_DATE, $sms, $now);

        // Main consent follows the channels: yes when at least one is checked.
        $main_consent = ('yes' === $email || 'yes' === $sms) ? 'yes' : 'no';
        $previous_main = (string) get_user_meta($user_id, self::META_MAIN, true);

        update_user_meta($user_id, self::META_MAIN, $main_consent);
        if ($previous_main !== $main_consent) {
            update_user_meta($user_id, self::META_MAIN_DATE, $now);
        }
        update_user_meta($user_id, self::META_MAIN_SOURCE, $source);
    }

    /**
     * Write one channel preference and refresh its timestamp only on change.
     *
     * @param int    $user_id  User ID.
     * @param string $meta_key Preference meta key.
     * @param string $date_key Timestamp meta key.
     * @param string $value    'yes' or 'no'.
     * @param int    $now      Current timestamp.
     * @return void
     */
    private static function save_channel(int $user_id, string $meta_key, string $date_key, string $value, int $now): void
    {
        $previous = (string) get_user_meta($user_id, $meta_key, true);

        update_user_meta($user_id, $meta_key, $value);
        if ($previous !== $value) {
            update_user_meta($user_id, $date_key, $now);
        }
    }
}
