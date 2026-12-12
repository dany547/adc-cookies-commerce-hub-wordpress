/**
 * Shared "Testează conexiunea" handler for the Meta / GA4 / TikTok tabs.
 *
 * Each tab prints its config (`window.adc<Platform>Test`) as a `before` inline
 * script and binds its own button with one `after` call:
 *   window.adcIntegrationTest(window.adcMetaTest, "adc-meta-test", "adc-meta-test-result");
 *
 * AJAX contract (unchanged): action=adc_test_integration, platform, nonce and
 * an optional JSON `fields` object with the CURRENT (unsaved) form values; a
 * secret left empty is omitted so the saved one is used.
 *
 * Result markup (inside the aria-live="polite" `.adc-test-result` span):
 *   <span class="adc-status adc-status--busy|--on|--error">
 *     <span class="dashicons dashicons-update|yes-alt|warning" aria-hidden="true"></span>label
 *   </span>
 *   <span class="adc-test-result__detail">server message (form note)</span>
 * Nodes are built with textContent only (server text is never parsed as HTML);
 * focus is never moved. Each run replaces the previous state.
 *
 * HTTP 4xx/5xx still carry a JSON body ({data:{message}}) from wp_send_json_*,
 * so they are read and reported with the server message (or the HTTP status
 * when it has none); only a rejected fetch is a network error.
 */
(function () {
    'use strict';

    var STATES = {
        busy: { pill: 'adc-status--busy', icon: 'dashicons-update', legacy: '' },
        ok: { pill: 'adc-status--on', icon: 'dashicons-yes-alt', legacy: 'adc-test-ok' },
        fail: { pill: 'adc-status--error', icon: 'dashicons-warning', legacy: 'adc-test-fail' }
    };

    function fieldValue(el) {
        return el && typeof el.value === 'string' ? el.value : '';
    }

    function render(out, state, label, detail) {
        var spec = STATES[state];
        var pill = document.createElement('span');
        var icon = document.createElement('span');

        out.textContent = '';
        out.className = 'adc-test-result adc-test-result--' + state + (spec.legacy ? ' ' + spec.legacy : '');

        pill.className = 'adc-status ' + spec.pill;
        icon.className = 'dashicons ' + spec.icon;
        icon.setAttribute('aria-hidden', 'true');
        pill.appendChild(icon);
        pill.appendChild(document.createTextNode(label));
        out.appendChild(pill);

        if (detail) {
            var line = document.createElement('span');
            line.className = 'adc-test-result__detail';
            line.textContent = detail;
            out.appendChild(line);
        }
    }

    function collect(c) {
        var payload = {};
        var count = 0;
        var key;
        var spec;
        var val;

        for (key in c.fields) {
            if (!Object.prototype.hasOwnProperty.call(c.fields, key)) {
                continue;
            }
            spec = c.fields[key];
            val = fieldValue(document.getElementById(spec.id));
            if ('' === val && spec.secret) {
                continue;
            }
            payload[key] = val;
            count = count + 1;
        }

        return count > 0 ? payload : null;
    }

    window.adcIntegrationTest = function (c, buttonId, resultId) {
        var b = document.getElementById(buttonId);
        var o = document.getElementById(resultId);

        if (!b || !o || !c || !c.i18n) {
            return;
        }

        var i = c.i18n;

        b.addEventListener('click', function () {
            var f = new FormData();
            var payload = collect(c);

            b.disabled = true;
            b.setAttribute('aria-busy', 'true');
            render(o, 'busy', i.testing, '');

            f.append('action', 'adc_test_integration');
            f.append('platform', c.platform);
            f.append('nonce', c.nonce);
            if (payload) {
                f.append('fields', JSON.stringify(payload));
            }

            fetch(c.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: f })
                .then(function (r) {
                    return r.json().catch(function () {
                        return null;
                    }).then(function (j) {
                        return { ok: r.ok, status: r.status, body: j };
                    });
                })
                .then(function (res) {
                    var j = res.body;
                    var d = j && j.data ? j.data : {};
                    var ok = !!res.ok && !!(j && j.success && d.status === 'sent');
                    var parts = [];

                    if (d.message) {
                        parts.push(String(d.message));
                    } else if (!res.ok) {
                        // wp_send_json_error body unreadable/missing: keep the code.
                        parts.push('HTTP ' + res.status);
                    } else if (!j) {
                        parts.push(i.error);
                    }
                    if (d.from_form) {
                        parts.push('(' + i.fromForm + ')');
                    }
                    render(o, ok ? 'ok' : 'fail', ok ? i.ok : i.failed, parts.join(' '));
                })
                .catch(function () {
                    render(o, 'fail', i.failed, i.error);
                })
                .finally(function () {
                    b.disabled = false;
                    b.removeAttribute('aria-busy');
                });
        });
    };
})();
