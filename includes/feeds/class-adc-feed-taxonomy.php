<?php
declare(strict_types=1);

/** Pure parser and in-memory helpers for the bundled Google product taxonomy. */
final class ADC_Feed_Taxonomy
{
    private const MAX_BYTES = 2097152;
    private const MAX_ROWS = 10000;
    private const MAX_PATH_LENGTH = 750;
    private const MAX_SEARCH_RESULTS = 50;

    /** @var array<string, array<string, mixed>> */
    private static array $bundled_cache = array();

    /** @var array<string, true> */
    private static array $valid_ids = array();

    /** @var bool */
    private static bool $id_set_loaded = false;

    /** @var array<string, array<int, array{pathWords: list<string>, leafWords: list<string>}>> */
    private static array $search_words_cache = array();

    /** Parse a complete taxonomy text file; any invalid row rejects the complete input. */
    public static function parse(string $input): array
    {
        if (strlen($input) > self::MAX_BYTES) {
            return self::failure('input_too_large');
        }
        if (1 !== preg_match('//u', $input)) {
            return self::failure('invalid_utf8');
        }

        $lines = preg_split('/\r?\n/', $input);
        if (!is_array($lines) || empty($lines)) {
            return self::failure('invalid_header');
        }
        if (end($lines) === '') {
            array_pop($lines);
        }
        $header = array_shift($lines);
        if (is_string($header) && str_starts_with($header, "\xEF\xBB\xBF")) {
            $header = substr($header, 3);
        }
        if (!is_string($header) || 1 !== preg_match('/^# Google_Product_Taxonomy_Version: (\d{4})-(\d{2})-(\d{2})$/D', $header, $version_parts)
            || !checkdate((int) $version_parts[2], (int) $version_parts[3], (int) $version_parts[1])) {
            return self::failure('invalid_header');
        }

        $version = $version_parts[1] . '-' . $version_parts[2] . '-' . $version_parts[3];
        $items = array();
        foreach ($lines as $line) {
            if ('' === $line) {
                return self::failure('invalid_row');
            }
            if (count($items) >= self::MAX_ROWS) {
                return self::failure('too_many_rows');
            }
            if (1 !== preg_match('/^(0|[1-9]\d*) - (.+)$/uD', $line, $matches)) {
                return self::failure('invalid_row');
            }
            $id = $matches[1];
            $path = $matches[2];
            if (isset($items[$id])) {
                return self::failure('duplicate_id');
            }
            if ('' === trim($path) || preg_match('/\p{Cc}/u', $path)) {
                return self::failure('invalid_path');
            }
            preg_match_all('/./us', $path, $characters);
            if (count($characters[0]) > self::MAX_PATH_LENGTH) {
                return self::failure('path_too_long');
            }
            $items[$id] = array('id' => $id, 'path' => $path);
        }

        return array('ok' => true, 'version' => $version, 'items' => array_values($items));
    }

    /** Search parsed paths by folded word prefixes, returning at most 50 rows. */
    public static function search(array $parsed, string $query, int $limit = self::MAX_SEARCH_RESULTS): array
    {
        if (empty($parsed['ok']) || !is_array($parsed['items'] ?? null) || '' === trim($query)) {
            return array();
        }
        $items = $parsed['items'];
        $limit = max(0, min(self::MAX_SEARCH_RESULTS, $limit));
        if (0 === $limit) {
            return array();
        }

        $needle = self::fold(trim($query));
        if (ctype_digit($needle)) {
            foreach ($items as $item) {
                if (is_array($item) && ($item['id'] ?? null) === $needle) {
                    return array($item);
                }
            }
            return array();
        }

        $query_words = self::words($needle);
        if (empty($query_words)) {
            return array();
        }
        $cache_key = (string) ($parsed['version'] ?? '') . '|' . (string) ($parsed['locale'] ?? '') . '|' . count($items);
        if (!isset(self::$search_words_cache[$cache_key])) {
            $word_rows = array();
            foreach ($items as $item) {
                $path = is_array($item) && is_string($item['path'] ?? null) ? $item['path'] : '';
                $segments = explode(' > ', $path);
                $leaf = (string) end($segments);
                $word_rows[] = array(
                    'pathWords' => self::words(self::fold($path)),
                    'leafWords' => self::words(self::fold($leaf)),
                );
            }
            self::$search_words_cache[$cache_key] = $word_rows;
        }

        $ranked = array();
        foreach ($items as $index => $item) {
            if (!is_array($item) || !is_string($item['path'] ?? null)) {
                continue;
            }
            $word_row = self::$search_words_cache[$cache_key][$index] ?? array('pathWords' => array(), 'leafWords' => array());
            $path_words = $word_row['pathWords'];
            $leaf_words = $word_row['leafWords'];
            $matches_path = true;
            foreach ($query_words as $query_word) {
                if (!self::matches_any_word($query_word, $path_words)) {
                    $matches_path = false;
                    break;
                }
            }
            if (!$matches_path) {
                continue;
            }

            $rank = 3;
            $segments = explode(' > ', $item['path']);
            $leaf = (string) end($segments);
            if (self::fold($leaf) === $needle) {
                $rank = 0;
            } elseif (count($query_words) <= count($leaf_words) && self::matches_words_by_position($query_words, $leaf_words)) {
                $rank = 1;
            } elseif (self::matches_all_words($query_words, $leaf_words)) {
                $rank = 2;
            }
            $ranked[] = array('rank' => $rank, 'index' => $index, 'item' => $item);
        }

        usort($ranked, static function (array $left, array $right): int {
            return ($left['rank'] <=> $right['rank']) ?: ($left['index'] <=> $right['index']);
        });
        return array_slice(array_column($ranked, 'item'), 0, $limit);
    }

    /** Split a folded string into Unicode letters and number words. */
    private static function words(string $value): array
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
        return is_array($words) ? $words : array();
    }

    /** Return whether one query word matches any indexed word by tolerant prefix. */
    private static function matches_any_word(string $query_word, array $words): bool
    {
        $stem = self::stem($query_word);
        foreach ($words as $word) {
            if (str_starts_with($word, $stem)) {
                return true;
            }
        }
        return false;
    }

    /** Return whether every query word matches a word in the candidate leaf. */
    private static function matches_all_words(array $query_words, array $candidate_words): bool
    {
        foreach ($query_words as $query_word) {
            if (!self::matches_any_word($query_word, $candidate_words)) {
                return false;
            }
        }
        return true;
    }

    /** Compare corresponding query and leaf words using tolerant prefix matching. */
    private static function matches_words_by_position(array $query_words, array $leaf_words): bool
    {
        foreach ($query_words as $index => $query_word) {
            if (!isset($leaf_words[$index]) || !str_starts_with($leaf_words[$index], self::stem($query_word))) {
                return false;
            }
        }
        return true;
    }

    /** Remove a short inflection ending from a folded query word. */
    private static function stem(string $word): string
    {
        $length = function_exists('mb_strlen') ? mb_strlen($word, 'UTF-8') : strlen($word);
        $remove = $length <= 4 ? 0 : ($length <= 7 ? 1 : 2);
        if (0 === $remove) {
            return $word;
        }
        return function_exists('mb_substr')
            ? mb_substr($word, 0, -$remove, 'UTF-8')
            : substr($word, 0, -$remove);
    }

    /** Resolve a WordPress locale to the bundled taxonomy locale. */
    public static function locale_for(string $wp_locale): string
    {
        return str_starts_with($wp_locale, 'ro_') || 'ro' === $wp_locale ? 'ro-RO' : 'en-US';
    }

    /** Load bundled taxonomy paths, falling back to en-US and caching per request. */
    public static function bundled(string $locale = 'en-US'): array
    {
        $locale = 'ro-RO' === $locale ? 'ro-RO' : 'en-US';
        if (isset(self::$bundled_cache[$locale])) {
            return self::$bundled_cache[$locale];
        }

        $result = self::read_bundle($locale);
        if (empty($result['ok']) && 'en-US' !== $locale) {
            $result = self::read_bundle('en-US');
        }
        self::$bundled_cache[$locale] = $result;
        return $result;
    }

    /** Check whether an ID is canonical and exists in the included taxonomy. */
    public static function is_valid_id(string $id): bool
    {
        if (1 !== preg_match('/^[1-9]\d*$/D', $id)) {
            return false;
        }
        self::load_id_set();
        return isset(self::$valid_ids[$id]);
    }

    /** Return the complete taxonomy path for an ID, or null when unavailable. */
    public static function path(string $id, string $locale = 'en-US'): ?string
    {
        if (!self::is_valid_id($id)) {
            return null;
        }
        $taxonomy = self::bundled($locale);
        foreach ($taxonomy['items'] as $item) {
            if ($item['id'] === $id) {
                return $item['path'];
            }
        }
        return null;
    }

    /** Return the absolute path to a bundled taxonomy JSON file. */
    public static function data_file(string $locale): string
    {
        $locale = 'ro-RO' === $locale ? 'ro-RO' : 'en-US';
        $directory = dirname(__DIR__, 2) . '/data';
        if (function_exists('apply_filters')) {
            $directory = (string) apply_filters('adc_feed_taxonomy_dir', $directory);
        }
        return rtrim($directory, '/\\') . '/google-product-taxonomy.' . $locale . '.json';
    }

    /** Delete the obsolete manually imported taxonomy option. */
    public static function delete_legacy_option(): void
    {
        delete_option('adc_feed_google_taxonomy');
    }

    /** Fold case and common Latin diacritics consistently, even without intl. */
    public static function fold(string $value): string
    {
        $value = strtr($value, array(
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ñ' => 'n', 'ç' => 'c', 'ý' => 'y', 'ÿ' => 'y',
            'Á' => 'a', 'À' => 'a', 'Â' => 'a', 'Ä' => 'a', 'Ã' => 'a', 'Å' => 'a',
            'É' => 'e', 'È' => 'e', 'Ê' => 'e', 'Ë' => 'e',
            'Í' => 'i', 'Ì' => 'i', 'Î' => 'i', 'Ï' => 'i',
            'Ó' => 'o', 'Ò' => 'o', 'Ô' => 'o', 'Ö' => 'o', 'Õ' => 'o',
            'Ú' => 'u', 'Ù' => 'u', 'Û' => 'u', 'Ü' => 'u', 'Ñ' => 'n', 'Ç' => 'c', 'Ý' => 'y', 'Ÿ' => 'y',
            'ă' => 'a', 'Ă' => 'a', 'â' => 'a', 'Â' => 'a', 'î' => 'i', 'Î' => 'i',
            'ș' => 's', 'Ș' => 's', 'ş' => 's', 'Ş' => 's', 'ț' => 't', 'Ț' => 't', 'ţ' => 't', 'Ţ' => 't',
        ));
        if (function_exists('mb_strtolower')) {
            $value = mb_strtolower($value, 'UTF-8');
        } else {
            $value = strtolower($value);
        }
        if (class_exists('Normalizer')) {
            $normalized = Normalizer::normalize($value, Normalizer::FORM_D);
            if (is_string($normalized)) {
                $value = preg_replace('/\p{Mn}+/u', '', $normalized) ?? $normalized;
            }
        }
        return preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
    }

    /** Load and validate one compact taxonomy JSON file. */
    private static function read_bundle(string $locale): array
    {
        $path = self::data_file($locale);
        if (!is_file($path) || !is_readable($path)) {
            return self::bundle_failure($locale);
        }
        $json = file_get_contents($path);
        if (!is_string($json)) {
            return self::bundle_failure($locale);
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || !is_string($decoded['version'] ?? null)
            || ($decoded['locale'] ?? null) !== $locale || !is_array($decoded['items'] ?? null)) {
            return self::bundle_failure($locale);
        }

        $paths = array();
        $leaves = array();
        foreach ($decoded['items'] as $row) {
            if (!is_array($row) || count($row) !== 3 || !is_int($row[0] ?? null)
                || !is_int($row[1] ?? null) || !is_string($row[2] ?? null) || $row[0] < 1) {
                return self::bundle_failure($locale);
            }
            $id = (string) $row[0];
            $parent = $row[1];
            if (isset($paths[$id]) || ($parent > 0 && !isset($paths[(string) $parent]))) {
                return self::bundle_failure($locale);
            }
            $paths[$id] = $parent > 0 ? $paths[(string) $parent] . ' > ' . $row[2] : $row[2];
            $leaves[] = array('id' => $id, 'path' => $paths[$id]);
        }
        if (count($leaves) !== ($decoded['count'] ?? -1)) {
            return self::bundle_failure($locale);
        }

        return array('ok' => true, 'version' => $decoded['version'], 'locale' => $locale, 'items' => $leaves);
    }

    /** Populate the ID lookup once, preferring Romanian and falling back to English. */
    private static function load_id_set(): void
    {
        if (self::$id_set_loaded) {
            return;
        }
        $taxonomy = self::bundled('ro-RO');
        if (empty($taxonomy['ok'])) {
            $taxonomy = self::bundled('en-US');
        }
        if (!empty($taxonomy['ok'])) {
            foreach ($taxonomy['items'] as $item) {
                self::$valid_ids[$item['id']] = true;
            }
        }
        self::$id_set_loaded = true;
    }

    /** Return an empty bundled-taxonomy response. */
    private static function bundle_failure(string $locale): array
    {
        return array('ok' => false, 'version' => null, 'locale' => $locale, 'items' => array());
    }

    /** Return a structured parser failure without partially accepted rows. */
    private static function failure(string $code): array
    {
        return array('ok' => false, 'error' => $code, 'version' => null, 'items' => array());
    }
}
