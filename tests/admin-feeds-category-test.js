'use strict';

const assert = require('assert');
const { performance } = require('perf_hooks');
const feeds = require('../assets/js/admin-feeds.js');
const taxonomy = require('../data/google-product-taxonomy.ro-RO.json');

const index = feeds.buildTaxonomyIndex(taxonomy);
assert.strictEqual(index.items.length, 5595);
assert.strictEqual(feeds.taxonomyFold('CĂMAȘĂ'), feeds.taxonomyFold('camasa'));
assert.deepStrictEqual(feeds.taxonomyWords('Cămăși și tricouri'), ['camasi', 'si', 'tricouri']);
assert.strictEqual(feeds.taxonomyStem('camasa'), 'camas');
assert.strictEqual(feeds.taxonomyStem('rochie'), 'rochi');
assert.strictEqual(feeds.taxonomyWordMatch('camasa', 'camasi'), true);
assert.strictEqual(index.items[0].pathWords.length > 0, true);
assert.strictEqual(index.items[0].leafWords.length > 0, true);
assert.strictEqual(feeds.searchTaxonomy(index, '').length, 5595);
assert.strictEqual(feeds.searchTaxonomy(index, 'ROCHII')[0], '2271');
assert.strictEqual(feeds.searchTaxonomy(index, 'rochii').length, 8);
assert.strictEqual(feeds.searchTaxonomy(index, 'rochie').length, 8);
assert.deepStrictEqual(feeds.searchTaxonomy(index, 'camasa'), ['212', '5513', '6984']);
assert.deepStrictEqual(feeds.searchTaxonomy(index, 'cămașă'), ['212', '5513', '6984']);
assert.deepStrictEqual(feeds.searchTaxonomy(index, 'camasa noapte'), ['5513']);
assert.strictEqual(feeds.searchTaxonomy(index, 'cafea')[0], '1868');
assert.strictEqual(feeds.searchTaxonomy(index, 'cafea').length, 26);
assert.strictEqual(feeds.searchTaxonomy(index, 'pantof').length, 3);
assert(feeds.searchTaxonomy(index, 'pantof').includes('5387'));
assert.deepStrictEqual(feeds.searchTaxonomy(index, '212'), ['212']);
assert.deepStrictEqual(feeds.searchTaxonomy(index, 'xyzzy'), []);
assert.strictEqual(feeds.searchTaxonomy(index, 'a').length, 3964);
assert.strictEqual(feeds.suggestCategory(index, 'Rochii', []), '2271');
assert.strictEqual(feeds.suggestCategory(index, 'Rochie', []), '2271');
assert.strictEqual(feeds.suggestCategory(index, 'Cafea', []), '1868');
assert.strictEqual(feeds.suggestCategory(index, 'Cămașă', []), '212');
assert.strictEqual(feeds.suggestCategory(index, 'Tricouri', []), '212');
assert.strictEqual(feeds.suggestCategory(index, 'Xyzzy', []), null);
assert.strictEqual(feeds.legacyToId(index, index.byId.get('2271').path), '2271');
const englishIndex = feeds.buildTaxonomyIndex(require('../data/google-product-taxonomy.en-US.json'));
assert.strictEqual(feeds.searchTaxonomy(englishIndex, 'dress')[0], '2271');
assert.strictEqual(feeds.searchTaxonomy(englishIndex, 'dress').length, 12);
assert.strictEqual(feeds.searchTaxonomy(englishIndex, 'dresses')[0], '2271');
assert.strictEqual(feeds.searchTaxonomy(englishIndex, 'dresses').length, 8);
assert.strictEqual(feeds.searchTaxonomy(englishIndex, 'coffee')[0], '1868');
assert.strictEqual(feeds.legacyToId(englishIndex, 'Apparel & Accessories > Clothing > Dresses'), '2271');

const terms = Array.from({ length: 2000 }, (_, i) => ({
  id: i + 1,
  parent: i === 0 ? 0 : Math.floor(i / 2),
  name: 'Categorie ' + String(i).padStart(4, '0'),
  count: i,
}));
const treeStart = performance.now();
const tree = feeds.buildCategoryTree(terms);
const treeElapsed = performance.now() - treeStart;
assert.strictEqual(tree.length, 2000);
assert.strictEqual(tree[0].id, '1');
assert(tree.some((term) => term.depth > 1));
assert(treeElapsed < 50, 'buildCategoryTree took ' + treeElapsed.toFixed(2) + 'ms');

const mappingTree = [
  { id: '1', parentId: '0', depth: 0, name: 'Îmbrăcăminte', ancestors: [], count: 1 },
  { id: '2', parentId: '1', depth: 1, name: 'Rochii', ancestors: ['Îmbrăcăminte'], count: 1 },
  { id: '3', parentId: '2', depth: 2, name: 'De seară', ancestors: ['Îmbrăcăminte', 'Rochii'], count: 1 },
  { id: '4', parentId: '0', depth: 0, name: 'Valoare veche', ancestors: [], count: 1 },
  { id: '5', parentId: '0', depth: 0, name: 'Fără mapare', ancestors: [], count: 1 },
];
const effective = feeds.effectiveMapping(mappingTree, { 1: '2271', 4: 'Haine > Rochii' }, '1868');
assert.deepStrictEqual(effective['1'], { value: '2271', state: 'own', from: '1' });
assert.deepStrictEqual(effective['2'], { value: '2271', state: 'inherited', from: '1' });
assert.deepStrictEqual(effective['3'], { value: '2271', state: 'inherited', from: '1' });
assert.deepStrictEqual(effective['4'], { value: 'Haine > Rochii', state: 'legacy' });
assert.deepStrictEqual(effective['5'], { value: '1868', state: 'default' });
assert.deepStrictEqual(feeds.effectiveMapping(mappingTree, {}, '')['5'], { value: '', state: 'none' });

const draft = feeds.emptyWizard();
draft.name = 'Test';
draft.categoryMap = { 1: '2271' };
draft.categorySuggestions = { 2: '1868' };
draft.inheritedCategoryMap = { 3: '2271' };
const payload = feeds.buildPayload(draft);
assert.deepStrictEqual(payload.config.google.category_map, { 1: '2271' });
assert.strictEqual(feeds.createTaxonomySelect instanceof Function, true);

const timings = [];
for (let i = 0; i < 20; i++) {
  const start = performance.now();
  const results = feeds.searchTaxonomy(index, 'rochii');
  timings.push(performance.now() - start);
  assert(results.includes('2271'));
}
timings.sort((a, b) => a - b);
const median = (timings[9] + timings[10]) / 2;
assert(median < 10, 'searchTaxonomy median took ' + median.toFixed(2) + 'ms');

console.log('admin-feeds-category-test: PASS (tree ' + treeElapsed.toFixed(2) + 'ms; search median ' + median.toFixed(2) + 'ms)');
