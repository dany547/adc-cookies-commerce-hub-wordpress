#!/usr/bin/env bash
# Adcelerum Commerce Hub smoke harness (docs/ARCHITECTURE.md §5).
#
# Usage:
#   bin/smoke.sh              Offline runtime tests, php -l over all *.php,
#                              node --check over all *.js, phpcs if available.
#   bin/smoke.sh <wp_path>    Additionally runs the wp-cli C1 smoke checks
#                              (plugin activate, tables, db version, settings,
#                              ADC_Event final). The plugin must be present in
#                              <wp_path>/wp-content/plugins/adc-marketing.
set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || exit 1

FAIL=0

echo "== php -l =="
while IFS= read -r -d '' f; do
    if OUT=$(php -l "$f" 2>&1); then
        echo "OK   $f"
    else
        echo "FAIL $f"
        echo "$OUT"
        FAIL=1
    fi
done < <(find . -path './.local' -prune -o -type f -name '*.php' \
    -not -path './vendor/*' \
    -not -path './node_modules/*' \
    -not -path './.git/*' \
    -print0 | sort -z)

echo "== node --check =="
JS_COUNT=0
while IFS= read -r -d '' f; do
    JS_COUNT=$((JS_COUNT + 1))
    if command -v node >/dev/null 2>&1; then
        if OUT=$(node --check "$f" 2>&1); then
            echo "OK   $f"
        else
            echo "FAIL $f"
            echo "$OUT"
            FAIL=1
        fi
    else
        echo "FAIL $f (node not found)"
        FAIL=1
    fi
done < <(find . -path './.local' -prune -o -type f -name '*.js' \
    -not -path './vendor/*' \
    -not -path './node_modules/*' \
    -not -path './.git/*' \
    -print0 | sort -z)
if [ "$JS_COUNT" -eq 0 ]; then
    echo "(no .js files found)"
fi

echo "== offline runtime tests =="
for t in tests/product-stats-test.php tests/product-stats-collect-test.php tests/product-stats-schema-test.php tests/installer-rewrite-test.php tests/admin-tabs-load-test.php tests/hook-signatures-test.php tests/cookie-scanner-test.php tests/banner-settings-test.php tests/gtm-consent-test.php tests/consent-gpc-test.php tests/settings-partial-write-test.php tests/admin-checkbox-state-test.php tests/admin-platforms-test.php tests/admin-menu-test.php tests/admin-settings-tab-test.php tests/offers-module-test.php tests/offers-admin-tab-test.php tests/offers-quantity-test.php tests/offers-bundles-test.php tests/offers-bundles-render-test.php tests/offers-mass-pricing-test.php tests/offers-promotions-test.php tests/admin-promo-test.php tests/i18n-complete-test.php tests/admin-logs-catalog-requirements-test.php tests/feed-english-scan-test.php tests/feed-schema-test.php tests/feed-field-registry-test.php tests/feed-params-test.php tests/feed-smart-test.php tests/feed-scheduler-test.php tests/feed-module-test.php tests/feed-store-test.php tests/feed-catalog-test.php tests/feed-writer-test.php tests/feed-platform-writer-test.php tests/feed-validator-meta-test.php tests/feed-validator-tiktok-test.php tests/feed-delivery-test.php tests/feed-generator-test.php tests/feed-rest-test.php tests/feed-validator-google-test.php tests/admin-feeds-tab-test.php tests/conflict-detector-test.php tests/custom-event-rule-test.php tests/custom-events-rest-test.php tests/admin-tab-custom-events-test.php tests/picker-token-test.php tests/admin-ui-test.php tests/admin-dashboard-render-test.php tests/secrets-security-test.php tests/tracking-source-security-test.php tests/attribution-test.php tests/dispatcher-send-test.php tests/outbox-claim-test.php tests/integration-payload-test.php tests/event-builder-merge-test.php tests/event-builder-price-test.php tests/gtm-datalayer-name-test.php tests/login-event-id-test.php tests/feed-taxonomy-test.php tests/feed-taxonomy-data-test.php tests/consent-privacy-pagination-test.php tests/consent-shortcode-contract-test.php tests/lifecycle-retention-test.php tests/updater-test.php tests/analytics/storage-test.php tests/admin-shell-assets-test.php tests/dispatcher-consent-test.php tests/frontend-config-test.php tests/matching-gate-test.php tests/outbox-recovery-test.php tests/consent-checkout-sync-test.php tests/marketing-export-pagination-test.php tests/consent-policy-cap-test.php tests/wc-detection-test.php; do
    if php "$t"; then
        echo "OK   $t"
    else
        echo "FAIL $t"
        FAIL=1
    fi
done

# Newer suites kept on their own line so the list above stays stable.
for t in tests/identify-account-test.php tests/test-connection-fields-test.php; do
    if php "$t"; then
        echo "OK   $t"
    else
        echo "FAIL $t"
        FAIL=1
    fi
done

echo "== i18n build check =="
if python3 bin/i18n-build.py check; then
    echo "OK   bin/i18n-build.py check"
else
    echo "FAIL bin/i18n-build.py check"
    FAIL=1
fi

echo "== offline JS runtime tests =="
for t in tests/admin-integration-buttons-test.js tests/consent-cleanup-test.js tests/admin-unsaved-test.js tests/admin-shell-layout-test.js tests/admin-feeds-wizard-test.js tests/admin-feeds-render-test.js tests/feed-js-i18n-scan-test.js tests/product-stats-transport-test.js tests/custom-events-runtime-test.js tests/admin-custom-events-test.js tests/picker-frame-test.js tests/admin-picker-test.js tests/picker-selector-test.js tests/picker-protocol-test.js tests/admin-feeds-category-test.js; do
    if node "$t"; then
        echo "OK   $t"
    else
        echo "FAIL $t"
        FAIL=1
    fi
done

echo "== phpcs =="
PHPCS=""
if [ -x "$ROOT/vendor/bin/phpcs" ]; then
    PHPCS="$ROOT/vendor/bin/phpcs"
elif command -v phpcs >/dev/null 2>&1; then
    PHPCS="phpcs"
fi
if [ -n "$PHPCS" ]; then
    if ! "$PHPCS" --standard=phpcs.xml.dist; then
        echo "FAIL phpcs reported violations"
        FAIL=1
    fi
else
    echo "phpcs unavailable"
fi

# --- wp-cli checks (only when a WordPress path argument is given) ---
WP="${1:-}"
if [ -n "$WP" ]; then
    echo "== wp-cli ($WP) =="
    if ! command -v wp >/dev/null 2>&1; then
        echo "FAIL wp-cli (wp) not found in PATH"
        FAIL=1
    else
        wp --path="$WP" plugin activate adc-marketing || FAIL=1

        TABLES=$(wp --path="$WP" db query "SHOW TABLES LIKE '%adc_%'" --skip-column-names 2>/dev/null || true)
        echo "$TABLES" | grep -q "adc_consent_log"   || { echo "FAIL missing table adc_consent_log";   FAIL=1; }
        echo "$TABLES" | grep -q "adc_event_outbox"  || { echo "FAIL missing table adc_event_outbox";  FAIL=1; }

        DBVER=$(wp --path="$WP" option get adc_db_version 2>/dev/null || true)
        [ "$DBVER" = "2" ] || { echo "FAIL adc_db_version = '$DBVER' (expected '2')"; FAIL=1; }

        # Requires the consent group registered by C2 (int(180) once built).
        COOKIE_DAYS=$(wp --path="$WP" eval 'echo var_export(ADC_Settings::get("consent", "cookie_days"), true);' 2>/dev/null || true)
        echo "ADC_Settings::get('consent','cookie_days') = $COOKIE_DAYS (expected int(180) after C2)"

        IS_FINAL=$(wp --path="$WP" eval 'echo var_export((new ReflectionClass("ADC_Event"))->isFinal(), true);' 2>/dev/null || true)
        [ "$IS_FINAL" = "true" ] || { echo "FAIL ADC_Event is not final"; FAIL=1; }
    fi
fi

echo "== result =="
if [ "$FAIL" -ne 0 ]; then
    echo "FAIL"
    exit 1
fi
echo "PASS"
exit 0
