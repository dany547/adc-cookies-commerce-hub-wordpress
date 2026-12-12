<?php
/**
 * Request-scoped attribution for NON-order events (docs/ARCHITECTURE.md §2.5, §9.2).
 *
 * Order events read the frozen snapshot written at checkout by
 * ADC_Order_Context (`_adc_attribution` meta). Non-order events (cart,
 * search, sign_up/login, browser mirror) have no order, so the same
 * whitelist is read live from the request:
 *
 *   statistics ⇒ ga_client_id
 *   marketing  ⇒ fbp, fbc, ttp, ttclid, client_ip, user_agent
 *
 * Nothing is stored: this is a per-request projection of cookie/query values
 * that the current consent state permits. Raw IP/UA stay the documented CAPI
 * exception and require marketing consent (§9.3 C5).
 *
 * @package ADC_Marketing
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Builds the permitted attribution array for the current request.
 */
final class ADC_Attribution
{
    /**
     * Cookie name per marketing attribution key.
     *
     * @var array<string, string>
     */
    private const MARKETING_COOKIES = array(
        'fbp' => '_fbp',
        'fbc' => '_fbc',
        'ttp' => '_ttp',
    );

    /**
     * Allowed attribution keys are a fixed contract: nothing else is emitted.
     *
     * @param ADC_Consent_State $consent Current consent state (GPC-aware).
     * @return array<string, string> Only the keys the consent allows.
     */
    public static function from_request(ADC_Consent_State $consent): array
    {
        $attr = array();

        // statistics ⇒ GA4 client id (no PII, but still category-gated).
        if ($consent->allows('statistics')) {
            $ga_client_id = self::ga_client_id();
            if ('' !== $ga_client_id) {
                $attr['ga_client_id'] = $ga_client_id;
            }
        }

        if (!$consent->allows('marketing')) {
            return $attr;
        }

        foreach (self::MARKETING_COOKIES as $key => $cookie) {
            $value = self::cookie_token($cookie);
            if ('' !== $value) {
                $attr[$key] = $value;
            }
        }

        $ttclid = self::ttclid();
        if ('' !== $ttclid) {
            $attr['ttclid'] = $ttclid;
        }

        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if ('' !== $ip) {
            $attr['client_ip'] = substr($ip, 0, 45);
        }

        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ('' !== $ua) {
            $attr['user_agent'] = self::clamp($ua, 500);
        }

        return $attr;
    }

    /**
     * GA4 client id parsed from the `_ga` cookie (`GA1.<n>.<cid>.<ts>`).
     *
     * @return string `<cid>.<ts>` or '' when absent/malformed.
     */
    private static function ga_client_id(): string
    {
        $ga = self::cookie_raw('_ga');
        if ('' === $ga) {
            return '';
        }

        // GA1.1.<cid>.<ts>; newer formats may carry extra segments, so the
        // last two are always the client id and its timestamp.
        $parts = explode('.', $ga);
        if (count($parts) < 2) {
            return '';
        }

        $candidate = $parts[count($parts) - 2] . '.' . $parts[count($parts) - 1];

        return 1 === preg_match('/^[0-9]{1,20}\.[0-9]{1,20}$/', $candidate) ? $candidate : '';
    }

    /**
     * Marketing token cookie: capped at 200 characters, restricted charset.
     *
     * @param string $name Cookie name.
     * @return string Accepted value or '' (malformed values are discarded).
     */
    private static function cookie_token(string $name): string
    {
        $raw = self::cookie_raw($name);

        return 1 === preg_match('/^[A-Za-z0-9._-]{1,200}$/', $raw) ? $raw : '';
    }

    /**
     * Raw cookie value (unslashed, trimmed, capped at 200) — never emitted
     * as-is: callers validate the format first.
     *
     * @param string $name Cookie name.
     * @return string
     */
    private static function cookie_raw(string $name): string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- format-validated by the caller.
        $raw = isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? wp_unslash($_COOKIE[$name]) : '';

        return trim(substr($raw, 0, 200));
    }

    /**
     * TikTok click id from the landing URL (marketing only).
     *
     * @return string
     */
    private static function ttclid(): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- passive attribution read, no state change.
        $raw = isset($_GET['ttclid']) && is_string($_GET['ttclid']) ? wp_unslash($_GET['ttclid']) : '';
        $raw = substr(sanitize_text_field(trim($raw)), 0, 200);

        return 1 === preg_match('/^[A-Za-z0-9._-]{1,200}$/', $raw) ? $raw : '';
    }

    /**
     * Length-capped string, counted in characters when mbstring is available.
     *
     * @param string $value Raw value.
     * @param int    $max   Max length.
     * @return string Capped value.
     */
    private static function clamp(string $value, int $max): string
    {
        return function_exists('mb_substr') ? mb_substr($value, 0, $max) : substr($value, 0, $max);
    }
}
