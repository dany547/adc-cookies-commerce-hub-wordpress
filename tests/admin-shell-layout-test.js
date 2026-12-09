'use strict';
// Structure checks for the admin shell nav + spacing system (no browser needed).
const fs = require('fs');
const path = require('path');
const css = (f) => fs.readFileSync(path.join(__dirname, '..', 'assets', 'css', f), 'utf8');
const shell = css('admin-shell.css');
let failed = 0;
function ok(cond, msg) { if (!cond) { failed++; console.error('FAIL ' + msg); } }

ok(/container:\s*adc-nav\s*\/\s*inline-size/.test(shell), 'nav is a size container');
ok(/@container adc-nav \(max-width: 640px\)/.test(shell), 'mid-width container query');
ok(/@container adc-nav \(max-width: 520px\)[\s\S]*overflow-x: auto/.test(shell), 'narrow scrollable line');
ok(/min-height: 44px/.test(shell), '44px touch targets');
ok(/\.adc-admin-group a:focus-visible/.test(shell), 'group pills have visible focus');
ok(/--adc-space-0: 4px/.test(shell) && /--adc-space-4: 32px/.test(shell), 'spacing tokens declared');
ok(/\.adc-advanced__body\) > :where\(:not\(input\[type="hidden"\]\)\) ~ \* \{\s*margin-block-start: 16px/.test(shell), 'owl rule on flow containers, leading hidden inputs ignored');

// Shared chrome must not read the colliding --adc-space-* names (v3 vs legacy values).
const bare = shell.replace(/\/\*[\s\S]*?\*\//g, '');
const rules = bare.match(/[^{}]+\{[^{}]*\}/g) || [];
const chrome = rules.filter((r) => /\.adc-(admin-tab-content|admin-save-bar|promo|admin-shell-inner)|:where\(:not\(input/.test(r.split('{')[0]) && !/\.adc-help-options/.test(r.split('{')[0]));
ok(chrome.length > 20, 'chrome rules found');
for (const r of chrome) {
  const sel = r.split('{')[0].trim();
  ok(!/var\(--adc-space-/.test(r), 'shared chrome uses no --adc-space-* token: ' + sel);
}
ok(/--adc-shell-gap: 24px;\s*--adc-shell-card-pad: 24px;/.test(shell), '24px desktop rhythm');
ok(/@media \(max-width: 767px\) \{\s*\.adc-admin-shell \{\s*--adc-shell-gap: 16px;\s*--adc-shell-card-pad: 16px;/.test(shell), '16px mobile rhythm');
const block = (sel) => { const r = rules.find((x) => x.split('{')[0].trim() === sel); return r ? r.split('{')[1] : ''; };
ok(/padding: var\(--adc-shell-card-pad\)/.test(block('.adc-admin-tab-content')), 'card padding follows the shell rhythm');
ok(/padding: 0;\s*border: 0;[\s\S]*background: transparent/.test(block('.adc-hub .adc-hub-content .adc-admin-tab-content')), 'v3 zone has no card around the tab');
ok(/border-color: var\(--adc-border-soft\)/.test(block('.adc-hub .adc-hub-legacy .adc-admin-tab-content')), 'legacy card uses the soft border');
const bar = block('.adc-admin-save-bar');
ok(/background: var\(--adc-selected-bg\)/.test(bar) && /border: 1px solid var\(--adc-border-strong\)/.test(bar), 'save bar has its own fill and full border');
ok(!/data-theme="dark"\][^{]*\.adc-admin-save-bar/.test(bare), 'dark bridge does not repaint the save bar');
ok(/scroll-margin-block-end: 96px/.test(shell), 'focused fields clear the save bar');
ok((bare.match(/:not\(\.adc-tabs__link\)/g) || []).length === 3, 'dark link bridge skips section tab links');
const promoCss = rules.filter((r) => /\.adc-promo/.test(r.split('{')[0])).join('\n');
ok(!/gradient\(|blur\(|translateY|box-shadow:\s*(?!none)\S|#[0-9a-fA-F]{3,8}\b|rgba?\(/.test(promoCss), 'promo is flat and token-only');
const buttons = rules.filter((r) => /\.adc-admin-shell \.button/.test(r.split('{')[0])).join('\n');
ok(/min-height: var\(--adc-control-h\)/.test(buttons) && /var\(--adc-action-bg\)/.test(buttons) && !/var\(--adc-accent/.test(buttons), 'legacy buttons use v3 action tokens and control height');
ok(/@media \(max-width: 600px\) \{\s*\.adc-admin-shell :is\(\.button,[^{]*\{[^}]*white-space: normal/.test(bare), 'long actions can wrap on narrow screens');
ok(!/\.adc-secret-replace\):focus,/.test(bare) && /\.adc-secret-replace\):focus-visible/.test(bare), 'button ring is keyboard-only');
ok(!/text-transform:\s*uppercase/.test(css('admin-conflicts.css')), 'no uppercase group heads in the settings index');
for (const f of ['admin-help.css', 'admin-banner.css', 'admin-settings.css']) {
  ok(!/\.adc-settings-section \{\s*margin-top/.test(css(f)), f + ' has no ad-hoc .adc-settings-section margin');
}
const inner = shell.match(/\.adc-admin-shell-inner \{[^}]*\}/);
ok(inner && !/max-width:\s*\d/.test(inner[0]), 'shell-inner has no fixed max-width');
ok(inner && /container:\s*adc-shell\s*\/\s*inline-size/.test(inner[0]) && /width:\s*100%/.test(inner[0]), 'shell-inner is a fluid size container');
ok(/@container adc-shell/.test(shell), 'container query on adc-shell');
const gtm = css('admin-gtm.css');
ok(/\.adc-gtm-card \{[^}]*min-width:\s*0/.test(gtm), 'gtm cards min-width:0');
ok(/\.adc-gtm-cards \{[^}]*grid-template-columns:[^;]*minmax\(min\(100%/.test(gtm), 'gtm cards fluid grid');
ok(/\.adc-admin-tagline \{[^}]*min-width:\s*0/.test(shell) && /\.adc-admin-tagline \{[^}]*flex:\s*1 1/.test(shell), 'tagline is flexible');
ok(/\.adc-sr-only \{/.test(shell), 'sr-only helper present');
ok(/> :is\(\.adc-admin-header, \.adc-promo, \.adc-admin-nav[^)]*\)[\s\S]{0,200}width:\s*100%/.test(shell), 'header/promo/nav/content share the fluid width');
const shellPhp = fs.readFileSync(path.join(__dirname, '..', 'includes', 'admin', 'class-adc-admin-shell.php'), 'utf8');
ok((shellPhp.match(/<h1 /g) || []).length === 2, 'one visible h1 per render branch (tab / no-tab)');
ok(/<h1 class="adc-hub-head__title">/.test(shellPhp) && !/<h1 class="adc-admin-title"/.test(shellPhp), 'visible page H1 is the v3 page head title');
ok(/class="wrap adc-admin-shell adc-hub" data-theme=/.test(shellPhp), 'root keeps legacy class and carries v3 root + data-theme');
ok(/adcelerum-commerce-hub-dark\.svg/.test(shellPhp) && /adcelerum-commerce-hub-white\.svg/.test(shellPhp), 'topbar uses both real logos (light + dark)');
ok(/aria-pressed=/.test(shellPhp) && /THEME_META_KEY = 'adc_hub_admin_theme'/.test(shellPhp) && /check|wp_verify_nonce\(\$nonce, self::THEME_NONCE\)/.test(shellPhp) && /current_user_can\('manage_options'\)/.test(shellPhp), 'theme toggle is aria-pressed, persisted per admin behind nonce + capability');
ok(/admin_footer_text/.test(shellPhp) && /update_footer/.test(shellPhp), 'footer text filters scoped to plugin screen');
ok(/wp-header-end/.test(fs.readFileSync(path.join(__dirname, '..', 'includes', 'admin', 'class-adc-admin-shell.php'), 'utf8')), 'header ends notice zone');
for (const f of fs.readdirSync(path.join(__dirname, '..', 'assets', 'css')).filter((n) => /^admin-/.test(n))) {
  ok(!/(^|[^(\w-])max-width:\s*(1[0-9]{3}|[2-9][0-9]{3})px/m.test(css(f).replace(/@(media|container)[^{]*\{/g, '')), f + ' has no page-level fixed max-width');
}
const js = fs.readFileSync(path.join(__dirname, '..', 'assets', 'js', 'admin-shell.js'), 'utf8');
ok(/initThemeToggle/.test(js) && /adc-tabs__list/.test(js), 'theme toggle + v3 tab row scroll hint wired');
const hubCss = css('adc-hub-components.css').replace(/\/\*[\s\S]*?\*\//g, '');
ok(!/#[0-9a-fA-F]{3,8}\b/.test(hubCss), 'adc-hub-components.css has no hex literal');
ok(!/box-shadow:\s*(?!\s|none)/.test(hubCss), 'adc-hub-components.css has no box-shadow');
ok(!/gradient\(/.test(hubCss), 'adc-hub-components.css has no gradient');
ok(!/!important/.test(hubCss), 'adc-hub-components.css has no !important');
ok(/\.adc-tabs__list \{[^}]*margin: 0 -4px;\s*padding: var\(--adc-space-2\) 4px/.test(hubCss), 'tab lists leave room for the end focus ring');
ok(/initNavScroll/.test(js) && /has-more-end/.test(js), 'nav scroll/fade script present');
if (failed) { process.exit(1); }
console.log('admin-shell layout structure OK');
