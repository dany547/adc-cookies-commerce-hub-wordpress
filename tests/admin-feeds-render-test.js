'use strict';

const assert = require('assert');
const feeds = require('../assets/js/admin-feeds.js');

class Node {
  constructor(tag, text) {
    this.tagName = tag.toUpperCase();
    this.attributes = {};
    this.children = [];
    this.listeners = {};
    this.parentNode = null;
    this._text = text || '';
    this.value = '';
    this.checked = false;
  }
  set textContent(value) { this.children = []; this._text = String(value); }
  get textContent() { return this._text + this.children.map((child) => child.textContent).join(''); }
  set className(value) { this.setAttribute('class', value); }
  get className() { return this.getAttribute('class') || ''; }
  setAttribute(key, value) {
    this.attributes[key] = String(value);
    if (key === 'value') this.value = String(value);
    if (key === 'checked') this.checked = true;
  }
  getAttribute(key) { return Object.prototype.hasOwnProperty.call(this.attributes, key) ? this.attributes[key] : null; }
  removeAttribute(key) { delete this.attributes[key]; }
  addEventListener(type, callback) { (this.listeners[type] ||= []).push(callback); }
  appendChild(child) { if (child.parentNode) child.parentNode.removeChild(child); child.parentNode = this; this.children.push(child); return child; }
  removeChild(child) { this.children = this.children.filter((item) => item !== child); child.parentNode = null; return child; }
  focus() {}
  querySelector(selector) {
    if (selector.charAt(0) === '#') return this.find((node) => node.getAttribute('id') === selector.slice(1));
    return null;
  }
  find(predicate) {
    for (const child of this.children) {
      if (predicate(child)) return child;
      const nested = child.find(predicate);
      if (nested) return nested;
    }
    return null;
  }
  all(predicate, out = []) {
    for (const child of this.children) {
      if (predicate(child)) out.push(child);
      child.all(predicate, out);
    }
    return out;
  }
  change(value) {
    this.value = value;
    for (const callback of this.listeners.change || []) callback({ target: this });
  }
  click() { for (const callback of this.listeners.click || []) callback({ target: this }); }
}

const documentStub = {
  createElement: (tag) => new Node(tag),
  createTextNode: (text) => new Node('#text', text)
};
const root = new Node('div');
for (const [key, value] of Object.entries({
  'data-rest-url': '/wp-json/adc/v1/feeds',
  'data-nonce': 'test-nonce',
  'data-channels': JSON.stringify([
    { id: 'google', label: 'Google', formats: ['xml'], available: true }
  ]),
  'data-stats-enabled': '1',
  'data-stats-settings-url': '/wp-admin/admin.php?page=adc-marketing&tab=analytics'
})) root.setAttribute(key, value);

global.document = documentStub;
global.window = {
  fetch: async () => ({ ok: true, status: 200, json: async () => ({ items: [] }) }),
  setTimeout: (fn) => setImmediate(fn),
  clearTimeout: (id) => clearImmediate(id)
};

const by = (predicate) => root.find(predicate);
const all = (predicate) => root.all(predicate);
const button = (label) => by((node) => node.tagName === 'BUTTON' && node.textContent === label);
const input = (name, value) => all((node) => node.tagName === 'INPUT' && node.getAttribute('name') === name && (value === undefined || node.getAttribute('value') === value))[0];
const select = (name) => by((node) => node.tagName === 'SELECT' && node.getAttribute('name') === name);

const english = {
  feed_ui_096: ' · in-stock only', feed_ui_097: ' · strict validation',
  feed_ui_127: 'All published products', feed_ui_152: 'Categories: ',
  feed_ui_153: ' · exclude invalid products', feed_ui_170: 'Manual',
  feed_ui_172: 'Daily', feed_ui_174: 'Purchases', feed_ui_175: 'Views',
  feed_ui_176: 'Add to cart', feed_ui_177: 'Checkout started',
  feed_ui_179: 'Top products', feed_ui_180: 'Minimum value',
  feed_ui_181: 'Low conversion (maximum 2%)',
  feed_ui_197: 'Smart: %s · %s · %s days · refresh %s',
  feed_ui_198: 'categories: %s'
};
const en = (key) => english[key] || key;
const scopes = [
  { scope: 'all', state: { scope: 'all' }, ro: 'Toate produsele publicate', en: 'All published products' },
  { scope: 'categories', state: { scope: 'filtered', categories: 'rochii, pantofi' }, ro: 'Categorii: rochii, pantofi', en: 'Categories: rochii, pantofi' },
  { scope: 'smart', state: { scope: 'smart', smartMetric: 'views', smartMode: 'top_n', smartDays: 30, smartLimit: 50, refresh: 'daily', categories: 'incaltaminte, accesorii' }, ro: 'Smart: Vizualizări · Top produse · 30 zile · reîmprospătare Zilnic · categorii: incaltaminte, accesorii', en: 'Smart: Views · Top products · 30 days · refresh Daily · categories: incaltaminte, accesorii' }
];
for (const scope of scopes) {
  const normalized = feeds.normalize(scope.state);
  assert(feeds.productSummary(normalized).startsWith(scope.ro), scope.scope + ' summary renders in Romanian');
  assert(feeds.productSummary(normalized, en).startsWith(scope.en), scope.scope + ' summary renders in English');
}

// --- Static CSS invariants (assets/css/admin-feeds.css) -----------------------------
{
  const fs = require('fs');
  const path = require('path');
  const css = fs.readFileSync(path.join(__dirname, '../assets/css/admin-feeds.css'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '');
  // Flat rule list with the @media/@container context of each rule; @keyframes are skipped.
  const rules = [];
  const parse = (text, context) => {
    let i = 0;
    while (i < text.length) {
      const open = text.indexOf('{', i);
      if (open === -1) break;
      const head = text.slice(i, open).replace(/[}\s]+$/, '').replace(/^[\s}]+/, '').replace(/\s+/g, ' ').trim();
      let depth = 1; let j = open + 1;
      while (depth && j < text.length) { if (text[j] === '{') depth++; else if (text[j] === '}') depth--; j++; }
      const body = text.slice(open + 1, j - 1);
      if (/^@(media|container|supports)/.test(head)) parse(body, context ? context + ' | ' + head : head);
      else if (!/^@keyframes/.test(head)) rules.push({ context, selectors: head.split(',').map((x) => x.trim()), body });
      i = j;
    }
  };
  parse(css, '');
  const decl = (rule, prop) => { const m = rule.body.match(new RegExp('(?:^|;|\\s)' + prop + '\\s*:\\s*([^;]+)')); return m ? m[1].trim() : null; };

  // 1. Category header and rows share one grid template, declared once.
  const gridRules = rules.filter((r) => !r.context && decl(r, 'grid-template-columns') && r.selectors.some((x) => x === '.adc-feeds-cat__head' || x === '.adc-feeds-cat__row'));
  assert.strictEqual(gridRules.length, 1, 'category head and row get their column template from one rule');
  assert(gridRules[0].selectors.includes('.adc-feeds-cat__head') && gridRules[0].selectors.includes('.adc-feeds-cat__row'), 'head and row share the same grid-template-columns');

  // 2. Every step uses one field grid: fields and fieldsets share it; options use the same minimum.
  const fieldGrid = rules.filter((r) => !r.context && decl(r, 'grid-template-columns') && r.selectors.includes('.adc-feeds__fields'));
  assert.strictEqual(fieldGrid.length, 1, 'one root rule sets the field grid');
  assert(fieldGrid[0].selectors.includes('.adc-feeds__fieldset'), 'fieldsets use the same column model as field grids');
  assert(decl(fieldGrid[0], 'grid-template-columns').includes('var(--adc-feeds-field-min)'), 'field columns use the shared minimum token');
  // auto-fill keeps empty tracks, so a lone field (Meta/TikTok condition, one format) is one column wide, not the whole card.
  assert(decl(fieldGrid[0], 'grid-template-columns').startsWith('repeat(auto-fill,'), 'field grid uses auto-fill');
  const optionGrid = rules.find((r) => !r.context && r.selectors.includes('.adc-feeds__options') && decl(r, 'grid-template-columns'));
  assert(decl(optionGrid, 'grid-template-columns') === decl(fieldGrid[0], 'grid-template-columns'), 'option cards use exactly the field column template');

  // 3. A selector written alone is declared once per context (grouped shared rules are allowed).
  const seen = new Map();
  for (const rule of rules) {
    if (rule.selectors.length !== 1) continue;
    const key = rule.context + ' :: ' + rule.selectors[0];
    assert(!seen.has(key), 'standalone selector declared twice: ' + key);
    seen.set(key, true);
  }

  // 4. Spacing uses the scale: tokens, 0, or literal 4/8/16/24/32px only (var() fallbacks excluded).
  for (const rule of rules) {
    for (const m of rule.body.matchAll(/(?:^|;)\s*((?:margin|padding|gap|row-gap|column-gap|inset)[\w-]*)\s*:\s*([^;]+)/g)) {
      const value = m[2].replace(/var\([^()]*\)/g, '');
      const off = Array.from(value.matchAll(/(?<![\w.-])(\d+(?:\.\d+)?)px/g)).map((x) => x[1]).filter((n) => !['0', '4', '8', '16', '24', '32'].includes(n));
      assert.deepStrictEqual(off, [], 'off-scale spacing in ' + rule.selectors.join(', ') + ' { ' + m[1] + ': ' + m[2].trim() + ' }');
    }
  }

  // 5. Breakpoints: one-column layout under 900px, the phone tweak under 480px; nothing else.
  const widths = new Set(Array.from(css.matchAll(/@media[^{]*max-width:\s*(\d+)px/g)).map((m) => m[1]));
  assert.deepStrictEqual(Array.from(widths).sort(), ['480', '900'], 'media breakpoints are 480px and 900px only');
  const oneColumn = rules.filter((r) => r.context === '@media (max-width: 900px)' && decl(r, 'grid-template-columns') === 'minmax(0, 1fr)').flatMap((r) => r.selectors);
  for (const sel of ['.adc-feeds__fields', '.adc-feeds__fieldset', '.adc-feeds__options', '.adc-feeds__summary', '.adc-feeds-cat__row']) {
    assert(oneColumn.includes(sel), sel + ' collapses to one column under 900px');
  }

  // 6. Gap-driven containers own the rhythm: their children carry no block margin.
  const reset = rules.find((r) => !r.context && decl(r, 'margin-block') === '0' && r.selectors.includes('.adc-feeds__stack > *'));
  assert(reset, 'margin reset for gap containers exists');
  for (const sel of ['.adc-feeds__item > *', '.adc-feeds__run > *', '.adc-feeds__fields > *', '.adc-feeds__field > *', '.adc-feeds__run-line > *', '.adc-feeds__actions > *']) {
    assert(reset.selectors.includes(sel), 'margin reset covers ' + sel);
  }

  // 7. Status is never colour only: every notice tone and status badge tone has a glyph.
  const contentOf = (needle) => rules.some((r) => r.selectors.some((x) => x.includes(needle) && x.endsWith('::before')) && /content:\s*"[^"]+"/.test(r.body));
  for (const tone of ['notice', 'notice--success', 'notice--warning', 'notice--error']) assert(contentOf('.adc-feeds__' + tone + '::before'), tone + ' has an icon');
  for (const tone of ['ok', 'active', 'error', 'warning', 'neutral', 'disabled']) assert(contentOf('.adc-feeds__badge--' + tone + '::before'), 'badge ' + tone + ' has an icon');
  assert(contentOf('.adc-feeds__run-details--error summary::before') && contentOf('.adc-feeds__run-details--warning summary::before'), 'run error/warning disclosures have icons');

  // 8a. Controls that share a row share one height.
  const rowControls = rules.find((r) => !r.context && r.selectors.includes('.adc-feeds__inline .button') && r.selectors.includes('.adc-feeds__inline select'));
  assert(rowControls && decl(rowControls, 'min-height') === 'var(--adc-control-h, 36px)', 'row buttons and selects use the control height');

  // 8. Chips share one height token; no new !important, uppercase or gradients.
  const chip = rules.find((r) => !r.context && r.selectors.includes('.adc-feeds__badge') && r.selectors.includes('.adc-feeds-cat__badge'));
  assert(chip && decl(chip, 'height') === 'var(--adc-feeds-chip-h)', 'all badges share the chip height token');
  assert.strictEqual((css.match(/!important/g) || []).length, 0, 'no !important');
  assert(!/text-transform:\s*uppercase/.test(css), 'no uppercase');
  assert.strictEqual((css.match(/gradient\(/g) || []).length, 0, 'no gradients');
}

(async () => {
  feeds.mount(root);
  await new Promise((resolve) => setImmediate(resolve));
  const empty = by((node) => node.className === 'adc-feeds__empty');
  assert(empty && empty.children.length === 2, 'empty list renders its text and note inside one spacing wrapper');
  button('Feed nou').click();
  const name = input('name');
  name.value = 'Smart feed test';
  name.listeners.input[0]({ target: name });
  button('Continuă').click();
  input('adc-feeds-scope', 'smart').change('smart');
  assert(root.children.length > 0, 'switching to Smart keeps the root mounted');

  // Variable products: the price select exists only while the parent-only box is checked.
  const parentBox = all((node) => node.tagName === 'INPUT' && node.getAttribute('type') === 'checkbox'
    && node.parentNode && node.parentNode.textContent === 'Include doar produsul principal (fără variabile)')[0];
  assert(parentBox, 'parent-only checkbox rendered in step 2');
  assert.strictEqual(select('parentPrice'), null, 'price select hidden while the box is unchecked');
  parentBox.checked = true;
  parentBox.listeners.change[0]({ target: parentBox });
  assert(select('parentPrice'), 'price select appears when the box is checked');
  assert.deepStrictEqual(select('parentPrice').children.map((node) => node.textContent), ['Cel mai mic', 'Cel mai mare'], 'price select offers lowest and highest');
  select('parentPrice').change('max');
  assert.strictEqual(feeds.buildPayload({ name: 'x', channel: 'google', format: 'xml', scope: 'all', parentOnly: true, parentPrice: 'max', country: 'RO', price: '0', service: 's', condition: 'new' }).config.parent_price, 'max', 'chosen price reaches the payload');
  const unchecked = all((node) => node.tagName === 'INPUT' && node.getAttribute('type') === 'checkbox'
    && node.parentNode && node.parentNode.textContent === 'Include doar produsul principal (fără variabile)')[0];
  unchecked.checked = false;
  unchecked.listeners.change[0]({ target: unchecked });
  assert.strictEqual(select('parentPrice'), null, 'price select disappears when the box is cleared');

  const metric = select('smartMetric');
  assert(metric, 'metric select rendered');
  for (const value of ['purchases', 'views', 'add_to_cart', 'begin_checkout']) {
    metric.change(value);
    assert(root.children.length > 0 && select('smartMetric'), 'metric ' + value + ' renders without clearing the wizard');
  }
  for (const value of ['7', '14', '30', '90']) {
    select('smartDays').change(value);
    assert(root.children.length > 0 && select('smartDays'), 'period ' + value + ' renders without clearing the wizard');
  }
  for (const value of ['top_n', 'min_value', 'low_conversion']) {
    select('smartMode').change(value);
    assert(root.children.length > 0 && select('smartMode'), 'mode ' + value + ' renders without clearing the wizard');
  }
  // --- Bundled taxonomy picker and WooCommerce category mapping ---------------
  const flushAll = async () => { for (let i = 0; i < 6; i++) await new Promise((resolve) => setImmediate(resolve)); };
  const fetchCalls = [];
  const taxonomyRoot = new Node('div');
  for (const [key, value] of Object.entries({
    'data-rest-url': '/wp-json/adc/v1/feeds',
    'data-nonce': 'test-nonce',
    'data-channels': JSON.stringify([{ id: 'google', label: 'Google', formats: ['xml'], available: true }]),
    'data-categories-url': '/wp-json/adc/v1/feeds/categories',
    'data-taxonomy-url': '/data/taxonomy-ro.json',
    'data-taxonomy-fallback-url': '/data/taxonomy-en.json',
    'data-stats-enabled': '1',
    'data-stats-settings-url': '/wp-admin/admin.php?page=adc-marketing&tab=analytics'
  })) taxonomyRoot.setAttribute(key, value);
  const taxonomyData = { version: '2021-09-21', items: [['212', '0', 'Cămăși și tricouri'], ['3917', '0', '<img src=x onerror=alert(1)>']] };
  global.window.fetch = async (url, init) => {
    fetchCalls.push({ url, init });
    if (url.includes('/feeds/categories')) {
      assert.strictEqual(init && init.headers && init.headers['X-WP-Nonce'], 'test-nonce', 'categories request carries the X-WP-Nonce header');
      assert(!url.includes('_wpnonce'), 'nonce is not placed in the query string');
      if (global.__categoriesStatus) return { ok: false, status: global.__categoriesStatus, json: async () => ({ code: 'adc_feed_bad_nonce' }) };
    }
    const body = url.includes('taxonomy-') ? taxonomyData : { items: [{ id: 15, parent: 0, name: 'Tricouri', count: 2 }, { id: 16, parent: 15, name: 'Bluze', count: 1 }] };
    return { ok: true, status: 200, json: async () => body };
  };
  const byId = (id) => taxonomyRoot.find((node) => node.getAttribute('id') === id);
  const buttonNamed = (label) => taxonomyRoot.find((node) => node.tagName === 'BUTTON' && node.textContent === label);
  feeds.mount(taxonomyRoot);
  await flushAll();
  buttonNamed('Feed nou').click();
  const taxName = taxonomyRoot.find((node) => node.tagName === 'INPUT' && node.getAttribute('name') === 'name');
  taxName.value = 'Category mapping test';
  taxName.listeners.input[0]({ target: taxName });
  buttonNamed('Continuă').click();
  await flushAll();
  buttonNamed('Continuă').click();
  await flushAll();
  await flushAll();

  const mappedInput = byId('adc-feeds-cat-input-15');
  assert(mappedInput, 'WooCommerce category row renders');
  assert.strictEqual(mappedInput.tagName, 'BUTTON', 'mapping control is a select-style trigger, not a text input');
  assert.strictEqual(taxonomyRoot.all((node) => node.tagName === 'INPUT' && String(node.getAttribute('class')).includes('adc-gtax')).length, 0, 'no free-text Google category input');
  assert.strictEqual(mappedInput.getAttribute('aria-haspopup'), 'listbox', 'trigger announces a listbox popup');
  assert.strictEqual(mappedInput.getAttribute('aria-expanded'), 'false', 'dropdown starts closed');
  assert(mappedInput.getAttribute('aria-labelledby').startsWith('adc-feeds-cat-label-15 '), 'trigger is named by the store category label');
  assert.strictEqual(taxonomyRoot.all((node) => node.getAttribute('role') === 'listbox').length, 0, 'popup is not in the DOM until opened');
  assert(taxonomyRoot.all((node) => node.getAttribute('data-category-id')).length === 2, 'every store category has its own row');
  assert.strictEqual(taxonomyRoot.all((node) => node.className === 'adc-feeds-cat__head').length, 1, 'column header row renders');
  assert(taxonomyRoot.all((node) => node.className === 'adc-feeds-cat__summary').some((node) => node.textContent === '0 mapate · 0 moștenite · 2 nemapate'), 'mapping summary substitutes all positional counts');
  const categorySearch = taxonomyRoot.find((node) => node.tagName === 'INPUT' && node.getAttribute('type') === 'search');
  categorySearch.value = 'bluze';
  categorySearch.listeners.input[0]({ target: categorySearch });
  const visibleRows = taxonomyRoot.all((node) => node.getAttribute('data-category-id'));
  assert.strictEqual(visibleRows.length, 2, 'filter retains a matching category and its ancestor context');
  assert(visibleRows.every((node) => node.hidden === false), 'matching row and ancestor remain visible');
  categorySearch.value = '';
  categorySearch.listeners.input[0]({ target: categorySearch });
  assert(fetchCalls.some((call) => call.url.startsWith('/wp-json/adc/v1/feeds/categories') && !call.url.includes('_wpnonce')), 'WooCommerce categories use the shared loader');

  // The taxonomy loads lazily: on first open at the latest (the idle fallback may already have fetched it).
  await flushAll();
  assert(fetchCalls.some((call) => call.url === '/data/taxonomy-ro.json'), 'bundled taxonomy is fetched from the locale URL');
  assert.strictEqual(fetchCalls.filter((call) => call.url === '/data/taxonomy-ro.json').length, 1, 'taxonomy is fetched once');
  const trigger = byId('adc-feeds-cat-input-15');
  trigger.click();
  assert.strictEqual(trigger.getAttribute('aria-expanded'), 'true', 'click opens the dropdown');
  assert.strictEqual(taxonomyRoot.all((node) => node.getAttribute('role') === 'listbox').length, 1, 'all dropdowns share one listbox');
  assert.strictEqual(trigger.getAttribute('aria-controls'), 'adc-gtax-listbox', 'trigger controls the shared listbox');
  const searchBox = byId('adc-gtax-search');
  assert(searchBox, 'popup has its own search field');
  assert.strictEqual(searchBox.getAttribute('aria-label'), 'Caută în categoriile Google', 'search field is labelled');
  assert.strictEqual(searchBox.getAttribute('aria-activedescendant'), 'adc-gtax-opt-212', 'opening highlights the current (suggested) value, like a native select');
  assert(taxonomyRoot.all((node) => node.className === 'adc-gtax__status is-muted').some((node) => node.textContent === '2 rezultate'), 'popup shows the result count');
  const arrowEvent = { key: 'ArrowDown', preventDefault() { this.prevented = true; } };
  searchBox.listeners.keydown[0](arrowEvent);
  assert.strictEqual(searchBox.getAttribute('aria-activedescendant'), 'adc-gtax-opt-3917', 'keyboard navigation updates the active option');
  assert.strictEqual(arrowEvent.prevented, true, 'search field consumes the navigation key');
  searchBox.value = 'camasa';
  searchBox.listeners.input[0]({ target: searchBox });
  const options = taxonomyRoot.all((node) => node.getAttribute('role') === 'option');
  assert.strictEqual(options.length, 1, 'search returns the matching taxonomy result');
  assert.strictEqual(options[0].getAttribute('aria-setsize'), '1', 'option exposes the full result count');
  assert(options[0].textContent.includes('Cămăși și tricouri'), 'option label is visible as text');
  assert.strictEqual(taxonomyRoot.all((node) => node.tagName === 'IMG').length, 0, 'taxonomy labels cannot inject markup');
  const escapeEvent = { key: 'Escape' };
  searchBox.listeners.keydown[0](escapeEvent);
  assert.strictEqual(trigger.getAttribute('aria-expanded'), 'false', 'Escape closes the dropdown');
  byId('adc-feeds-cat-input-15').click();
  byId('adc-gtax-search').value = 'camasa';
  byId('adc-gtax-search').listeners.input[0]({ target: byId('adc-gtax-search') });
  taxonomyRoot.all((node) => node.getAttribute('role') === 'option')[0].click();
  await flushAll();
  const rendered = byId('adc-feeds-cat-input-15');
  assert.strictEqual(rendered.textContent, 'Cămăși și tricouri', 'selection displays the taxonomy path');
  assert.strictEqual(rendered.getAttribute('data-value'), '212', 'selection stores the stable taxonomy ID on the control');
  assert.strictEqual(taxonomyRoot.all((node) => node.className === 'adc-feeds-cat__badge').length, 0, 'accepted suggestion is no longer pending');
  assert(taxonomyRoot.all((node) => node.tagName === 'BUTTON' && node.getAttribute('aria-label') === 'Golește').length >= 1, 'clear button appears once a value is set');

  // --- Five-step wizard: categories are step 3, settings 4, review 5 ---------------
  const stepLabels = taxonomyRoot.all((node) => node.className === 'adc-feeds__step-button').map((node) => node.textContent);
  assert.deepStrictEqual(stepLabels, ['1. Destinație', '2. Produse', '3. Categorii Google', '4. Setări destinație', '5. Verificare și publicare'], 'stepper lists five steps in order');
  assert(byId('adc-feeds-wizard-title').textContent.endsWith(' · Categorii Google'), 'step 3 title names the category step');
  assert.strictEqual(taxonomyRoot.find((node) => node.tagName === 'INPUT' && node.getAttribute('name') === 'country'), null, 'destination settings are not on the category step');
  assert(!fetchCalls.some((call) => call.url.includes('/fields')), 'the category step does not load the parameter registry');
  buttonNamed('Continuă').click();
  await flushAll();
  assert(byId('adc-feeds-wizard-title').textContent.endsWith(' · Setări destinație'), 'Continue from categories reaches the settings step');
  assert.strictEqual(taxonomyRoot.all((node) => node.getAttribute('data-category-id')).length, 0, 'category rows are not repeated on the settings step');
  buttonNamed('Continuă').click();
  await flushAll();
  const reviewText = () => taxonomyRoot.all((node) => node.tagName === 'DD').map((node) => node.textContent);
  assert(byId('adc-feeds-wizard-title').textContent.endsWith(' · Verificare și publicare'), 'review is step 5, errors: ' + taxonomyRoot.all((node) => node.tagName === 'LI' && node.parentNode && node.parentNode.getAttribute('role') === 'alert').map((n) => n.textContent).join('|'));
  assert(reviewText().includes('1 mapate · 1 moștenite · 0 nemapate'), 'review summarises the mapping, got: ' + reviewText().join('|'));
  assert(buttonNamed('Publică feedul') || taxonomyRoot.find((node) => node.tagName === 'BUTTON' && node.className === 'button button-primary'), 'review shows the publish action');
  const stepButton = (n) => taxonomyRoot.all((node) => node.className === 'adc-feeds__step-button')[n - 1];
  stepButton(3).click();
  await flushAll();
  taxonomyRoot.all((node) => node.tagName === 'BUTTON' && node.getAttribute('aria-label') === 'Golește')[0].click();
  await flushAll();
  stepButton(5).click();
  await flushAll();
  assert(reviewText().includes('0 mapate · 0 moștenite · 2 nemapate'), 'review counts unmapped categories after a clear');
  assert(taxonomyRoot.all((node) => node.className === 'adc-feeds-cat__review-text').some((node) => node.textContent.startsWith('2 categorii din magazin au rămas nemapate.')), 'review warns about unmapped categories with text, not only colour');
  buttonNamed('Mapează categoriile').click();
  await flushAll();
  assert(byId('adc-feeds-wizard-title').textContent.endsWith(' · Categorii Google'), 'the review action returns to the category step');
  // Enter on an empty search with nothing highlighted must not map the first taxonomy entry.
  const cleared = byId('adc-feeds-cat-input-15');
  cleared.click();
  const enterEvent = () => ({ key: 'Enter', preventDefault() {} });
  byId('adc-gtax-search').listeners.keydown[0](enterEvent());
  assert.strictEqual(byId('adc-feeds-cat-input-15').getAttribute('aria-expanded'), 'true', 'Enter on an empty search keeps the dropdown open');
  assert.strictEqual(byId('adc-feeds-cat-input-15').getAttribute('data-value'), '', 'Enter on an empty search sets no value');
  byId('adc-gtax-search').value = 'camasa';
  byId('adc-gtax-search').listeners.input[0]({ target: byId('adc-gtax-search') });
  byId('adc-gtax-search').listeners.keydown[0](enterEvent());
  await flushAll();
  assert.strictEqual(byId('adc-feeds-cat-input-15').getAttribute('data-value'), '212', 'typing then Enter takes the first result');

  // A 403 on the categories route shows the expired-session message, not the generic load failure.
  global.__categoriesStatus = 403;
  const failRoot = new Node('div');
  for (const [key, value] of Object.entries(taxonomyRoot.attributes)) failRoot.setAttribute(key, value);
  failRoot.setAttribute('data-categories-url', '/wp-json/adc/v1/feeds/categories?fail=1');
  feeds.mount(failRoot);
  await flushAll();
  const failButton = (label) => failRoot.find((node) => node.tagName === 'BUTTON' && node.textContent === label);
  failButton('Feed nou').click();
  const failName = failRoot.find((node) => node.tagName === 'INPUT' && node.getAttribute('name') === 'name');
  failName.value = 'Fail';
  failName.listeners.input[0]({ target: failName });
  failButton('Continuă').click();
  await flushAll();
  failButton('Continuă').click();
  await flushAll();
  await flushAll();
  const failText = failRoot.all((node) => node.className === 'adc-feeds__notice adc-feeds__notice--error').map((node) => node.textContent).join('|');
  assert(failText.includes('Sesiunea a expirat'), 'a 403 on categories shows the session-expired message, got: ' + failText);
  delete global.__categoriesStatus;

  // Deterministic generation progress: value/max and a percentage line when the run knows its total.
  const progressOf = (run) => feeds.runNode(run, {}).all((node) => node.tagName === 'PROGRESS')[0];
  const running = feeds.runNode({ status: 'running', started_at: '2026-11-12 10:00:00', examined: 50, exported: 48, total: 200, errors: [], warnings: [] }, {});
  const bar = running.all((node) => node.tagName === 'PROGRESS')[0];
  assert(bar && bar.getAttribute('value') === '50' && bar.getAttribute('max') === '200', 'running run with a total renders a determinate progress bar');
  assert(running.textContent.includes('50 din 200 produse procesate (25%)'), 'progress text shows processed, total and percentage');
  const overshoot = feeds.runNode({ status: 'running', examined: 260, exported: 260, total: 250, errors: [], warnings: [] }, {});
  assert(overshoot.textContent.includes('250 din 250 produse procesate (100%)'), 'percentage never exceeds 100');
  const noTotal = progressOf({ status: 'running', examined: 10, exported: 10, errors: [], warnings: [] });
  assert(noTotal && noTotal.getAttribute('value') === null && noTotal.getAttribute('max') === null, 'running run without a total keeps the indeterminate bar');
  assert.strictEqual(progressOf({ status: 'complete', examined: 250, exported: 250, total: 250, errors: [], warnings: [] }), undefined, 'no progress bar once the run has finished');

  console.log('admin-feeds-render-test: PASS (all/categories/Smart summaries RO+EN; Smart selectors render; taxonomy picker)');
})().catch((error) => {
  console.error(error.stack || error.message);
  process.exitCode = 1;
});
