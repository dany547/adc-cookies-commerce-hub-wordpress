/* Regression: WordPress prints ALL 'before' configs before ANY 'after' handlers.
 * Run: node tests/admin-integration-buttons-test.js
 * Uses actual PHP enqueue callbacks; no network or real credentials.
 *
 * Also guards the connection-test payload: every "Testează conexiunea" button
 * must send the CURRENT (unsaved) values of its own tab fields as a JSON
 * `fields` object — allowlisted per platform, and a secret left empty in the
 * form must be omitted so the saved secret is used.
 */
'use strict';
const assert = require('node:assert/strict');
const { spawnSync } = require('node:child_process');
const vm = require('node:vm');
const path = require('node:path');
const fs = require('node:fs');

const fixture = `<?php
 define('ABSPATH', '/fixture/');
 define('ADC_MARKETING_PLUGIN_DIR', getcwd() . '/');
 require 'includes/core/class-adc-autoloader.php';
 ADC_Autoloader::register();
 function current_user_can($cap) { return true; }
 function wp_script_is($handle, $state) { return true; }
 function admin_url($path) { return 'https://example.invalid/' . $path; }
 function wp_create_nonce($action) { return 'fixture-nonce'; }
 function __($text, $domain) { return $text; }
 function wp_json_encode($value, $flags = 0) { return json_encode($value, $flags); }
 function apply_filters($tag, $value) { return $value; }
 function sanitize_key($key) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $key)); }
 function wp_unslash($value) { return $value; }
 $scripts = ['before' => [], 'after' => []];
 function wp_add_inline_script($handle, $script, $position = 'after') {
     $GLOBALS['scripts'][$position][] = $script;
 }
 // Each integration tab only wires its own test button ($_GET['tab']).
 $tab_map = ['Meta' => 'meta', 'Tiktok' => 'tiktok', 'Ga4' => 'ga4', 'Sgtm' => 'gtm'];
 foreach ($tab_map as $name => $tab) {
     $_GET['tab'] = $tab;
     $class = 'ADC_Admin_Tab_' . $name;
     $class::enqueue_assets('toplevel_page_adc-marketing');
 }
 echo json_encode($scripts);
`;
const php = spawnSync('php', [], {
    cwd: path.resolve(__dirname, '..'), input: fixture, encoding: 'utf8'
});
assert.equal(php.status, 0, php.stderr);
const scripts = JSON.parse(php.stdout);
assert.ok(scripts.before.length >= 4, 'all integration configs must be enqueued');

// Form field element ids per platform + the values the admin has typed (unsaved).
const platforms = {
    meta: {
        filled: {
            'adc-meta-pixel-id': '112233445566778',
            'adc-meta-test-code': 'TEST12345',
            'adc-meta-access-token': 'EAAB-secret-token'
        },
        empty: { 'adc-meta-access-token': '' },
        expected: {
            pixel_id: '112233445566778',
            test_event_code: 'TEST12345',
            access_token: 'EAAB-secret-token'
        },
        secret: 'access_token'
    },
    ga4: {
        filled: {
            'adc-ga4-measurement-id': 'G-ABC123XYZ',
            'adc-ga4-api-secret': 'ga4-api-secret'
        },
        empty: { 'adc-ga4-api-secret': '' },
        expected: { measurement_id: 'G-ABC123XYZ', api_secret: 'ga4-api-secret' },
        secret: 'api_secret'
    },
    tiktok: {
        filled: {
            'adc-tiktok-pixel-code': 'CABC123DEF',
            'adc-tiktok-test-code': 'TEST98765',
            'adc-tiktok-access-token': 'tt-access-token'
        },
        empty: { 'adc-tiktok-access-token': '' },
        expected: {
            pixel_code: 'CABC123DEF',
            test_event_code: 'TEST98765',
            access_token: 'tt-access-token'
        },
        secret: 'access_token'
    },
    sgtm: {
        filled: {
            'adc-sgtm-url': 'https://analytics.example.ro',
            'adc-sgtm-measurement-id': 'G-SGTM12345',
            'adc-sgtm-mode': 'mp_forward',
            'adc-sgtm-api-secret': 'sgtm-api-secret'
        },
        empty: { 'adc-sgtm-api-secret': '' },
        expected: {
            server_container_url: 'https://analytics.example.ro',
            measurement_id: 'G-SGTM12345',
            mode: 'mp_forward',
            api_secret: 'sgtm-api-secret'
        },
        secret: 'api_secret'
    }
};

// Minimal element model: enough for the shared helper (createElement /
// appendChild / setAttribute) and for sGTM's inline script (textContent=).
function makeElement(tag) {
    const el = {
        tagName: tag, className: '', children: [], attributes: {}, focusCalls: 0,
        appendChild(child) { this.children.push(child); return child; },
        setAttribute(name, value) { this.attributes[name] = String(value); },
        removeAttribute(name) { delete this.attributes[name]; },
        getAttribute(name) {
            return Object.prototype.hasOwnProperty.call(this.attributes, name) ? this.attributes[name] : null;
        },
        focus() { this.focusCalls += 1; },
        get textContent() {
            return this.children.map(c => (typeof c.text === 'string' ? c.text : c.textContent)).join('');
        },
        set textContent(value) {
            this.children = '' === value ? [] : [{ text: String(value) }];
        }
    };
    return el;
}

function find(el, cls) {
    const out = [];
    (el.children || []).forEach(c => {
        if (typeof c.className === 'string' && c.className.split(' ').includes(cls)) out.push(c);
        out.push(...find(c, cls));
    });
    return out;
}

const helperSource = fs.readFileSync(
    path.resolve(__dirname, '..', 'assets/js/admin-integration-test.js'), 'utf8');

// Responder: (n) => Promise for the n-th fetch (0-based). Default: success.
function setup(platform, values, responder) {
    const handlers = [];
    const requests = [];
    const result = makeElement('span');
    const button = makeElement('button');
    button.disabled = false;
    button.addEventListener = (name, fn) => { assert.equal(name, 'click'); handlers.push(fn); };
    const inputs = Object.assign({}, values);
    const context = {
        window: {},
        document: {
            getElementById: (id) => {
                if (id === `adc-${platform}-test`) return button;
                if (id === `adc-${platform}-test-result`) return result;
                if (Object.prototype.hasOwnProperty.call(inputs, id)) return { value: inputs[id] };
                return null;
            },
            createElement: makeElement,
            createTextNode: (text) => ({ text: String(text) })
        },
        FormData,
        fetch: (url, options) => {
            requests.push({ url, options });
            return responder(requests.length - 1);
        }
    };
    vm.createContext(context);
    for (const script of scripts.before) vm.runInContext(script, context);
    vm.runInContext(helperSource, context);
    for (const script of scripts.after) vm.runInContext(script, context);
    assert.equal(handlers.length, 1, `${platform}: exactly one click handler`);
    const click = () => { handlers[0](); return new Promise(r => setImmediate(r)); };
    return { handlers, requests, result, button, click };
}

// Fetch Response double: `ok`/`status` mirror the real HTTP status, because the
// helper must not report a server error body as a network failure.
const reply = (json, status = 200) => Promise.resolve({
    ok: status >= 200 && status < 300,
    status,
    json: async () => json
});

function runPlatform(platform, values, fromForm) {
    const env = setup(platform, values, () => reply({ success: true, data: { status: 'sent', from_form: fromForm } }));
    return env.click().then(() => env);
}

(async () => {
    for (const platform of ['meta', 'tiktok', 'ga4', 'sgtm']) {
        const spec = platforms[platform];
        const { requests, result, button } = await runPlatform(platform, spec.filled, true);

        assert.equal(requests.length, 1);
        const body = requests[0].options.body;
        assert.equal(body.get('platform'), platform,
            `${platform}: button must not test another integration`);
        assert.equal(body.get('action'), 'adc_test_integration');
        assert.equal(body.get('nonce'), 'fixture-nonce');

        const raw = body.get('fields');
        assert.ok(raw, `${platform}: unsaved form values must be sent`);
        const fields = JSON.parse(raw);
        assert.deepEqual(fields, spec.expected, `${platform}: current form values only`);
        assert.equal(button.disabled, false);
        assert.match(result.className, /adc-test-ok/);
        assert.match(result.textContent, /formular, fără salvare/,
            `${platform}: result must say the form values were used`);
        console.log(`PASS ${platform}: own platform, nonce, current form values, result and recovery`);

        // A secret left empty in the form is omitted → the saved secret is used.
        const emptyRun = await runPlatform(platform, spec.empty, true);
        const emptyFields = JSON.parse(emptyRun.requests[0].options.body.get('fields'));
        assert.equal(Object.prototype.hasOwnProperty.call(emptyFields, spec.secret), false,
            `${platform}: empty secret field must not override the saved secret`);
        assert.equal(emptyRun.requests[0].options.body.get('fields').includes('""'),
            true, `${platform}: non-secret empty values still mirror the form`);
        console.log(`PASS ${platform}: empty secret field keeps the saved secret`);

        // Server without form overrides: no "form values" note.
        const savedRun = await runPlatform(platform, spec.empty, false);
        assert.equal(savedRun.result.textContent.includes('formular, fără salvare'), false,
            `${platform}: no form-values note when the saved settings were tested`);
        console.log(`PASS ${platform}: result distinguishes saved settings from form values`);
    }

    // ---- Visual result states (shared helper: Meta / GA4 / TikTok / sGTM) ----
    const tabSource = {};
    for (const platform of ['meta', 'ga4', 'tiktok', 'sgtm']) {
        tabSource[platform] = fs.readFileSync(path.resolve(__dirname, '..',
            `includes/admin/class-adc-admin-tab-${platform}.php`), 'utf8');
        const src = tabSource[platform];
        const htmlSrc = platform === 'sgtm'
            ? fs.readFileSync(path.resolve(__dirname, '..', 'includes/admin/class-adc-admin-tab-gtm.php'), 'utf8')
            : src;
        assert.match(htmlSrc, new RegExp(`<span class="adc-test-result" id="adc-${platform}-test-result" aria-live="polite"></span>`),
            `${platform}: result region must stay aria-live="polite"`);
        assert.match(src, new RegExp(`window\\.adcIntegrationTest\\(window\\.adc\\w+Test,"adc-${platform}-test","adc-${platform}-test-result"\\)`),
            `${platform}: binds the shared helper`);
        assert.equal(/adc-test-ok"|o\.textContent=/.test(src), false,
            `${platform}: no private copy of the click handler left`);

        let release;
        const pending = [
            () => new Promise(r => { release = r; }),
            () => reply({ success: true, data: { status: 'sent', message: 'Eveniment acceptat', from_form: true } }),
            () => Promise.reject(new Error('offline'))
        ];
        const env = setup(platform, platforms[platform].filled, (n) => pending[n]());
        const { result, button } = env;

        // 1) In progress: busy pill, button disabled + aria-busy, no focus move.
        env.handlers[0]();
        assert.equal(button.disabled, true, `${platform}: button disabled while testing`);
        assert.equal(button.getAttribute('aria-busy'), 'true');
        assert.match(result.className, /\badc-test-result--busy\b/);
        let pills = find(result, 'adc-status');
        assert.equal(pills.length, 1);
        assert.match(pills[0].className, /\badc-status--busy\b/);
        assert.equal(find(pills[0], 'dashicons-update').length, 1, `${platform}: progress icon`);
        assert.equal(find(pills[0], 'dashicons')[0].getAttribute('aria-hidden'), 'true');
        assert.equal(result.textContent, 'Se testează conexiunea…');
        console.log(`PASS ${platform}: in-progress state (busy pill, disabled button)`);

        // 2) Connection failure from the server: error pill + muted detail line.
        release(reply({ success: false, data: { status: 'failed', message: 'Token invalid' } }));
        await new Promise(r => setImmediate(r));
        assert.equal(button.disabled, false, `${platform}: button re-enabled after failure`);
        assert.equal(button.getAttribute('aria-busy'), null);
        assert.match(result.className, /\badc-test-result--fail\b/);
        assert.match(result.className, /\badc-test-fail\b/);
        pills = find(result, 'adc-status');
        assert.equal(pills.length, 1);
        assert.match(pills[0].className, /\badc-status--error\b/);
        assert.equal(find(pills[0], 'dashicons-warning').length, 1);
        assert.equal(pills[0].textContent, 'Conexiunea a eșuat');
        let detail = find(result, 'adc-test-result__detail');
        assert.equal(detail.length, 1);
        assert.equal(detail[0].textContent, 'Token invalid');
        console.log(`PASS ${platform}: failure state (error pill, detail line, button re-enabled)`);

        // 3) Rerun resets the previous state: success pill only, no error left.
        await env.click();
        pills = find(result, 'adc-status');
        assert.equal(pills.length, 1, `${platform}: rerun replaces the previous pill`);
        assert.match(pills[0].className, /\badc-status--on\b/);
        assert.equal(/adc-status--error|adc-status--busy/.test(pills[0].className), false);
        assert.equal(/adc-test-fail|--fail/.test(result.className), false);
        assert.match(result.className, /\badc-test-result--ok\b/);
        assert.match(result.className, /\badc-test-ok\b/);
        assert.equal(find(pills[0], 'dashicons-yes-alt').length, 1);
        assert.equal(pills[0].textContent, 'Conexiune reușită');
        detail = find(result, 'adc-test-result__detail');
        assert.equal(detail.length, 1);
        assert.equal(detail[0].textContent,
            'Eveniment acceptat (s-au folosit valorile curente din formular, fără salvare)');
        assert.equal(button.disabled, false);
        console.log(`PASS ${platform}: success state after rerun (reset, yes-alt pill, detail)`);

        // 4) Network error: error pill with the network message as detail.
        await env.click();
        pills = find(result, 'adc-status');
        assert.equal(pills.length, 1);
        assert.match(pills[0].className, /\badc-status--error\b/);
        assert.equal(find(result, 'adc-test-result__detail')[0].textContent, 'Eroare de rețea. Încearcă din nou.');
        assert.equal(button.disabled, false);
        assert.equal(button.focusCalls + result.focusCalls, 0, `${platform}: focus never moved`);
        assert.equal(/[—–]/.test(result.textContent), false, `${platform}: no dashes in the result`);
        console.log(`PASS ${platform}: network error state, no focus move, no dashes`);

        // 5) HTTP error status with a JSON body: the server message is shown,
        //    NOT the network error ("Eroare de rețea").
        const httpEnv = setup(platform, platforms[platform].filled,
            () => reply({ success: false, data: { message: 'Acces refuzat de platformă' } }, 403));
        await httpEnv.click();
        pills = find(httpEnv.result, 'adc-status');
        assert.equal(pills.length, 1);
        assert.match(pills[0].className, /\badc-status--error\b/);
        assert.equal(pills[0].textContent, 'Conexiunea a eșuat');
        assert.equal(find(httpEnv.result, 'adc-test-result__detail')[0].textContent,
            'Acces refuzat de platformă', `${platform}: HTTP 403 shows the server message`);
        assert.equal(httpEnv.result.textContent.includes('Eroare de rețea'), false,
            `${platform}: HTTP 403 is not reported as a network error`);
        assert.equal(httpEnv.button.disabled, false, `${platform}: button re-enabled after HTTP 403`);
        console.log(`PASS ${platform}: HTTP 403 reported with the server message, not as a network error`);

        // 6) HTTP error without a server message: the status code is shown, and
        //    an error status always wins over a success-looking body.
        const bareEnv = setup(platform, platforms[platform].filled, () => reply({ success: false }, 500));
        await bareEnv.click();
        assert.equal(find(bareEnv.result, 'adc-test-result__detail')[0].textContent, 'HTTP 500',
            `${platform}: missing message falls back to the HTTP status`);
        const lyingEnv = setup(platform, platforms[platform].filled,
            () => reply({ success: true, data: { status: 'sent', message: 'Eveniment acceptat' } }, 403));
        await lyingEnv.click();
        pills = find(lyingEnv.result, 'adc-status');
        assert.match(pills[0].className, /\badc-status--error\b/,
            `${platform}: an HTTP error status beats a success body`);
        console.log(`PASS ${platform}: HTTP status fallback and error-status precedence`);
    }

    // CSS exists for the result states (no longer unstyled text).
    const css = fs.readFileSync(path.resolve(__dirname, '..', 'assets/css/admin-help.css'), 'utf8');
    for (const sel of ['.adc-status--busy', '.adc-status--error', '.adc-test-result--busy',
        '.adc-test-result--ok', '.adc-test-result--fail', '.adc-test-result__detail']) {
        assert.ok(css.includes(sel), `admin-help.css styles ${sel}`);
    }
    assert.match(css, /prefers-reduced-motion[\s\S]*adc-status--busy/);
    console.log('PASS css: result state selectors styled in admin-help.css');
})().catch(error => { console.error(error.message); process.exitCode = 1; });
