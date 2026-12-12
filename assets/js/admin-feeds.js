/**
 * Adcelerum Commerce Hub — Catalog ▸ Feeduri: lista de feeduri și wizardul „Feed nou”.
 *
 * Vanilla JS, fără jQuery. Fiecare cerere merge la adc/v1/feeds cu nonce-ul
 * wp_rest în X-WP-Nonce. Textul venit de la server se scrie doar cu textContent.
 * Lista de destinații vine din tab (data-channels, din ADC_Feed_Channels); fallback-ul
 * de mai jos e folosit doar când atributul lipsește. Helperii de la început nu ating
 * DOM-ul și sunt exportați pentru Node (tests/admin-feeds-wizard-test.js).
 */
(function () {
    'use strict';

    var FEED_STRINGS_DEFAULT = {
        "feed_ui_001": "Recondiționat",
        "feed_ui_002": "Destinație",
        "feed_ui_003": "Setări destinație",
        "feed_ui_004": "Verificare și publicare",
        "feed_ui_005": "Reușită",
        "feed_ui_006": "Eșuată",
        "feed_ui_007": "În curs",
        "feed_ui_008": "Finalizată",
        "feed_ui_009": "Nu s-a putut contacta serverul. Verifică conexiunea și încearcă din nou.",
        "feed_ui_010": "A apărut o eroare. Încearcă din nou.",
        "feed_ui_011": "Sesiunea a expirat. Reîncarcă pagina și încearcă din nou.",
        "feed_ui_012": "Câmp nativ",
        "feed_ui_013": "Câmp personalizat (meta)",
        "feed_ui_014": "Valoare fixă",
        "feed_ui_015": "Șablon",
        "feed_ui_016": "Taie spațiile",
        "feed_ui_017": "Elimină HTML",
        "feed_ui_018": "Trunchiază",
        "feed_ui_019": "Adaugă prefix",
        "feed_ui_020": "Adaugă sufix",
        "feed_ui_021": "Valoare implicită dacă e gol",
        "feed_ui_022": "Înlocuiește",
        "feed_ui_023": "Format preț",
        "feed_ui_024": "” nu este validă.",
        "feed_ui_025": "Alege o destinație disponibilă.",
        "feed_ui_026": "Alege un format disponibil pentru destinația aleasă.",
        "feed_ui_027": "Numele feedului trebuie să aibă între 1 și 120 de caractere.",
        "feed_ui_028": "Alege ce produse includi în feed.",
        "feed_ui_029": "Adaugă cel puțin o categorie (slug-uri separate prin virgulă).",
        "feed_ui_030": "Poți adăuga cel mult 50 de categorii.",
        "feed_ui_031": "Categoriile trebuie scrise ca slug-uri: litere mici, cifre și cratime.",
        "feed_ui_032": "Alege condiția implicită a produselor.",
        "feed_ui_033": "Codul țării de livrare trebuie să aibă două litere (ex. RO).",
        "feed_ui_034": "Prețul de livrare trebuie scris cu punct, ex. 15.00.",
        "feed_ui_035": "Serviciul de livrare trebuie să aibă între 1 și 100 de caractere.",
        "feed_ui_036": "Marca implicită trebuie să aibă între 1 și 100 de caractere.",
        "feed_ui_037": "Poți adăuga cel mult 5 etichete interne.",
        "feed_ui_038": "Fiecare etichetă internă are cel mult 110 caractere.",
        "feed_ui_039": "Categoria implicită poate avea cel mult 750 de caractere.",
        "feed_ui_040": "Fiecare categorie mapată poate avea cel mult 750 de caractere.",
        "feed_ui_041": "Necunoscută",
        "feed_ui_042": "și încă ",
        "feed_ui_043": "Nicio rulare încă.",
        "feed_ui_044": " Adresa publică: ",
        "feed_ui_045": "Nu ai creat încă niciun feed.",
        "feed_ui_046": "Apasă „Feed nou” ca să creezi primul feed de produse.",
        "feed_ui_047": "Dezactivează",
        "feed_ui_048": "Activează",
        "feed_ui_049": "Copiază",
        "feed_ui_050": "Copiază adresa feedului %s",
        "feed_ui_051": "Adresa feedului a fost copiată.",
        "feed_ui_052": "Adresa nu a putut fi copiată. Selecteaz-o manual.",
        "feed_ui_053": "Editează",
        "feed_ui_054": "Regenerează",
        "feed_ui_055": "Regenerarea a fost programată. Feedul se actualizează în câteva minute.",
        "feed_ui_056": "Starea feedului a fost actualizată.",
        "feed_ui_057": "Șterge",
        "feed_ui_058": "Ștergi feedul „",
        "feed_ui_059": "”? Adresa publică nu va mai funcționa.",
        "feed_ui_060": "Feedul a fost șters.",
        "feed_ui_061": "Editează feedul",
        "feed_ui_062": "Înapoi",
        "feed_ui_063": "Renunță",
        "feed_ui_064": "Continuă",
        "feed_ui_065": "Se salvează…",
        "feed_ui_066": "Salvează modificările",
        "feed_ui_067": "Publică feedul",
        "feed_ui_068": "Format fișier",
        "feed_ui_069": "Categorii (slug-uri separate prin virgulă)",
        "feed_ui_070": "Include doar produsele în stoc",
        "feed_ui_071": "Țara de livrare",
        "feed_ui_072": "Preț livrare",
        "feed_ui_073": "Folosește punctul ca separator, ex. 15.00.",
        "feed_ui_074": "Condiție implicită",
        "feed_ui_075": "Marcă implicită",
        "feed_ui_076": "Marca folosită când produsul nu are una.",
        "feed_ui_077": "Separate prin virgulă; cel mult 5 etichete, fiecare până la 110 caractere.",
        "feed_ui_078": "Folosește maparea categoriilor din Setări canal.",
        "feed_ui_079": "Șterge transformarea %s",
        "feed_ui_080": "Operație de transformare",
        "feed_ui_081": "Adaugă transformare",
        "feed_ui_082": "Tip de sursă",
        "feed_ui_083": "Sursă",
        "feed_ui_084": "Transformări",
        "feed_ui_085": "Toți parametrii disponibili sunt deja în tabel.",
        "feed_ui_086": "Adaugă parametru",
        "feed_ui_087": "Nu există produse de previzualizat.",
        "feed_ui_088": "Se încarcă parametrii…",
        "feed_ui_089": "Fiecare rând spune ce câmp al feedului completezi și de unde citește valoarea. Parametrii obligatorii nu pot fi șterși.",
        "feed_ui_090": "Se previzualizează…",
        "feed_ui_091": "Previzualizează",
        "feed_ui_092": "Setări canal",
        "feed_ui_093": "Categorie implicită",
        "feed_ui_094": "Folosită pentru produsele fără categorie mapată mai jos.",
        "feed_ui_096": " · doar produse în stoc",
        "feed_ui_097": " · validare strictă",
        "feed_ui_098": "Feedul se generează în fundal. Adresa publică funcționează după prima generare reușită.",
        "feed_ui_100": "Format personalizat",
        "feed_ui_101": "Nou",
        "feed_ui_102": "Second-hand",
        "feed_ui_103": "Produse",
        "feed_ui_104": "Activ",
        "feed_ui_105": "Dezactivat",
        "feed_ui_106": "Diagnostic necunoscut (%s)",
        "feed_ui_107": "Erori",
        "feed_ui_108": "Avertismente",
        "feed_ui_109": " caz",
        "feed_ui_110": " cazuri",
        "feed_ui_111": "Ultima rulare: ",
        "feed_ui_112": " din ",
        "feed_ui_113": " produse exportate",
        "feed_ui_114": "Feedul a fost actualizat.",
        "feed_ui_115": "Feedul a fost creat.",
        "feed_ui_116": "Catalog",
        "feed_ui_117": "Feed nou",
        "feed_ui_118": " · Actualizat: ",
        "feed_ui_119": "Transformarea pentru „",
        "feed_ui_120": "Parametrul „",
        "feed_ui_121": "” este obligatoriu.",
        "feed_ui_122": "Tipul sursei pentru „",
        "feed_ui_123": "” nu este valid.",
        "feed_ui_124": "Alege sursa pentru „",
        "feed_ui_125": "Produse incluse",
        "feed_ui_126": "Nume feed",
        "feed_ui_127": "Toate produsele publicate",
        "feed_ui_128": "Doar anumite categorii",
        "feed_ui_129": "incaltaminte, accesorii",
        "feed_ui_130": "Omite produsele invalide",
        "feed_ui_131": "Serviciu de livrare",
        "feed_ui_132": "Etichete interne",
        "feed_ui_133": "vara, promo",
        "feed_ui_134": "Export CSV compatibil cu Excel",
        "feed_ui_135": "Valoarea sursei",
        "feed_ui_136": "- alege -",
        "feed_ui_137": "Argument",
        "feed_ui_138": "Obligatoriu",
        "feed_ui_139": "Parametru",
        "feed_ui_140": "Activ",
        "feed_ui_141": "Parametru nou",
        "feed_ui_142": "Parametri feed",
        "feed_ui_143": "Nume",
        "feed_ui_144": "Format",
        "feed_ui_145": "Livrare",
        "feed_ui_146": "CSV compatibil Excel",
        "feed_ui_147": "Da",
        "feed_ui_148": "Nu",
        "feed_ui_149": "Parametri",
        "feed_ui_150": " activi",
        "feed_ui_151": "Categorii mapate",
        "feed_ui_152": "Categorii: ",
        "feed_ui_153": " · omit produsele invalide",
        "feed_ui_154": "Pentru categoria „%s”",
        "feed_ui_155": "Motorul de feeduri nu este disponibil.",
        "feed_ui_156": "Atribut WooCommerce",
        "feed_ui_157": "Taxonomie",
        "feed_ui_158": "Maparea categoriilor",
        "feed_ui_159": "Majuscule",
        "feed_ui_160": "Minuscule",
        "feed_ui_161": "Mapare valori",
        "feed_ui_162": "Categorii",
        "feed_ui_163": "Ștergi feedul „%s”? Adresa publică nu va mai funcționa.",
        "feed_ui_164": "Selectare inteligentă (statistici)",
        "feed_ui_165": "Statisticile per produs sunt dezactivate. Selectarea inteligentă nu va afișa produse până la activarea statisticilor.",
        "feed_ui_166": "Deschide setările statisticilor",
        "feed_ui_167": "Reîmprospătare automată",
        "feed_ui_168": "Alege intervalul de reîmprospătare.",
        "feed_ui_169": "Regula inteligentă nu este validă.",
        "feed_ui_170": "Manual",
        "feed_ui_171": "La fiecare oră",
        "feed_ui_172": "Zilnic",
        "feed_ui_173": "Săptămânal",
        "feed_ui_174": "Achiziții",
        "feed_ui_175": "Vizualizări",
        "feed_ui_176": "Adăugări în coș",
        "feed_ui_177": "Începuturi de finalizare a comenzii",
        "feed_ui_178": "Regulă de selectare",
        "feed_ui_179": "Top produse",
        "feed_ui_180": "Prag minim al valorii",
        "feed_ui_181": "Conversie scăzută (maximum 2%)",
        "feed_ui_182": "Metrică",
        "feed_ui_183": "Perioadă",
        "feed_ui_184": "zile",
        "feed_ui_185": "Număr maxim de produse (1-500)",
        "feed_ui_186": "Valoare minimă",
        "feed_ui_187": "Cele mai vândute · 30 zile",
        "feed_ui_188": "Cele mai vizualizate · 14 zile",
        "feed_ui_189": "Conversie scăzută · 30 zile",
        "feed_ui_190": "Adăugate în coș · 30 zile",
        "feed_ui_191": "„Conversie scăzută” selectează produsele cu cel mult 2% achiziții raportate la vizualizări. Celulele de achiziții suprimate de prag sunt tratate ca zero; apartenența la feed poate dezvălui indirect această limită.",
        "feed_ui_192": "Reguli inteligente",
        "feed_ui_193": "Valoare statistică",
        "feed_ui_194": "Opțional: limitează produsele selectate la aceste categorii.",
        "feed_ui_195": "Feedul a fost salvat, dar reîmprospătarea recurentă nu a putut fi programată. Verifică Action Scheduler.",
        "feed_ui_196": "Procent maxim de conversie (0-100)",
        "feed_ui_197": "Smart: %s · %s · %s zile · reîmprospătare %s",
        "feed_ui_198": "categorii: %s",
        "feed_ui_215": "Livrare",
        "feed_ui_216": "Categorii Google",
        "feed_ui_217": "Alege, pentru fiecare categorie din magazin, categoria Google potrivită. Subcategoriile nealese o preiau pe a părintelui.",
        "feed_ui_218": "%1$s mapate · %2$s moștenite · %3$s nemapate",
        "feed_ui_219": "Categorie implicită (opțional)",
        "feed_ui_220": "Se folosește pentru produsele din categorii nemapate.",
        "feed_ui_221": "Caută în categoriile magazinului",
        "feed_ui_222": "Doar nemapate",
        "feed_ui_223": "Alege categoria Google…",
        "feed_ui_224": "Sugerat",
        "feed_ui_225": "Acceptă",
        "feed_ui_226": "Acceptă toate sugestiile (%s)",
        "feed_ui_227": "Preluat de la „%s”",
        "feed_ui_228": "Nemapat: se folosește categoria implicită",
        "feed_ui_229": "Nemapat: produsele vor fi trimise fără categorie Google",
        "feed_ui_230": "Golește",
        "feed_ui_231": "%s rezultate",
        "feed_ui_232": "Nicio categorie Google nu se potrivește.",
        "feed_ui_233": "Lista categoriilor Google nu a putut fi încărcată. Reîncarcă pagina.",
        "feed_ui_234": "Valoare veche: „%s”. Alege o categorie din listă pentru a o înlocui.",
        "feed_ui_235": "Setări avansate",
        "feed_ui_236": "Parametri: valori implicite",
        "feed_ui_237": "Parametri: %s modificați",
        "feed_ui_238": "Revino la valorile implicite",
        "feed_ui_239": "Parametrii feedului revin la valorile implicite. Continui?",
        "feed_ui_240": "%s produse",
        "feed_ui_241": "Magazinul are peste 5000 de categorii; sunt afișate primele 5000.",
        "feed_ui_242": "Caută în categoriile Google",
        "feed_ui_243": "Se încarcă categoriile Google…",
        "feed_ui_244": "Categorie în magazin",
        "feed_ui_245": "Categorie Google",
        "feed_ui_246": "Stare",
        "feed_ui_247": "Produse variabile",
        "feed_ui_248": "Include doar produsul principal (fără variabile)",
        "feed_ui_249": "Prețul din variații",
        "feed_ui_250": "Cel mai mic",
        "feed_ui_251": "Cel mai mare",
        "feed_ui_252": "Feedul conține un singur rând pentru fiecare produs variabil, fără mărimi sau culori. Prețul este cel mai mic sau cel mai mare dintre variații, după alegerea ta.",
        "feed_ui_253": "Toate variațiile",
        "feed_ui_254": "Doar produsul principal, la prețul cel mai mic",
        "feed_ui_255": "Doar produsul principal, la prețul cel mai mare",
        "feed_ui_256": "%1$s din %2$s produse procesate (%3$s%)",
        "feed_ui_257": "%s categorii din magazin au rămas nemapate. Produsele lor primesc categoria implicită sau nicio categorie Google.",
        "feed_ui_258": "Mapează categoriile",
        "feed_ui_259": "Se încarcă categoriile magazinului…",
        "feed_ui_099": "în curând"
    };
    var FEED_STRINGS = Object.assign({}, FEED_STRINGS_DEFAULT,
        typeof window !== 'undefined' && window.ADC_FEEDS_STRINGS ? window.ADC_FEEDS_STRINGS : {});

    function t(key) {
        return Object.prototype.hasOwnProperty.call(FEED_STRINGS, key) ? FEED_STRINGS[key] : key;
    }

    /** Fallback destinations, used only when data-channels is missing. Formats mirror the registry contract. */
    var DEFAULT_CHANNELS = [
        { id: 'google', label: 'Google Shopping', available: true, formats: ['xml'] },
        { id: 'meta', label: 'Meta', available: true, formats: ['csv', 'xml'] },
        { id: 'tiktok', label: 'TikTok', available: true, formats: ['csv', 'xml'] },
        { id: 'olx', label: 'OLX', available: false, formats: [] },
        { id: 'custom', label: t('feed_ui_100'), available: false, formats: [] }
    ];

    var FORMAT_LABELS = { xml: 'XML (RSS)', csv: 'CSV', tsv: 'TSV' };

    var CONDITIONS = [
        { id: 'new', label: t('feed_ui_101') },
        { id: 'refurbished', label: t('feed_ui_001') },
        { id: 'used', label: t('feed_ui_102') }
    ];

    /** Wizard order: destination, products, Google categories, destination settings, review. */
    var STEPS = [t('feed_ui_002'), t('feed_ui_103'), t('feed_ui_216'), t('feed_ui_003'), t('feed_ui_004')];
    /** Step numbers used by the wizard; the category step never blocks Continue. */
    var STEP_CATEGORIES = 3;
    var STEP_SETTINGS = 4;
    var STEP_REVIEW = 5;
    var FILTER_DEBOUNCE_MS = 150;

    var COUNTRY_RE = /^[A-Z]{2}$/;
    var PRICE_RE = /^(0|[1-9][0-9]{0,5})(\.[0-9]{1,2})?$/;
    var SLUG_RE = /^[a-z0-9-]{1,100}$/;

    /** Limits mirrored from ADC_Feed_Rest (META_LABELS_MAX, LABEL_MAX, BRAND_MAX). */
    var META_LABELS_MAX = 5;
    var LABEL_MAX = 110;
    var BRAND_MAX = 100;

    /** Messages shown per list (errors, warnings) in a feed's last run; the rest is counted. */
    var MAX_MESSAGES = 10;

    /** Diagnostic codes: lowercase identifiers, the same shape ADC_Feed_Rest accepts. */
    var CODE_RE = /^[a-z][a-z0-9_]{0,79}$/;

    /** Run statuses from ADC_Feed_Store::last_run(), with their label and badge tone. */
    var RUN_STATUS = {
        success: { label: t('feed_ui_005'), tone: 'ok' },
        ok: { label: t('feed_ui_005'), tone: 'ok' },
        failed: { label: t('feed_ui_006'), tone: 'error' },
        error: { label: t('feed_ui_006'), tone: 'error' },
        running: { label: t('feed_ui_007'), tone: 'neutral' },
        complete: { label: t('feed_ui_008'), tone: 'ok' }
    };

    var MSG_NETWORK = t('feed_ui_009');
    var MSG_GENERIC = t('feed_ui_010');
    var MSG_EXPIRED = t('feed_ui_011');
    var MSG_UNAVAILABLE = t('feed_ui_155');

    /** Source types of the parameter table (same list as ADC_Feed_Rest::SOURCE_TYPES). */
    var SOURCE_TYPES = [
        { id: 'native', label: t('feed_ui_012') },
        { id: 'attribute', label: t('feed_ui_156') },
        { id: 'taxonomy', label: t('feed_ui_157') },
        { id: 'meta', label: t('feed_ui_013') },
        { id: 'constant', label: t('feed_ui_014') },
        { id: 'template', label: t('feed_ui_015') },
        { id: 'category_map', label: t('feed_ui_158') }
    ];

    /** Transform operations (same list as ADC_Feed_Rest::TRANSFORM_OPS). */
    var TRANSFORM_OPS = [
        { id: 'trim', label: t('feed_ui_016') },
        { id: 'strip_html', label: t('feed_ui_017') },
        { id: 'truncate', label: t('feed_ui_018') },
        { id: 'uppercase', label: t('feed_ui_159') },
        { id: 'lowercase', label: t('feed_ui_160') },
        { id: 'prefix', label: t('feed_ui_019') },
        { id: 'suffix', label: t('feed_ui_020') },
        { id: 'default_if_empty', label: t('feed_ui_021') },
        { id: 'replace', label: t('feed_ui_022') },
        { id: 'map', label: t('feed_ui_161') },
        { id: 'price_format', label: t('feed_ui_023') }
    ];

    // -----------------------------------------------------------------------
    // Channels and wizard state.
    // -----------------------------------------------------------------------

    function channelById(channels, id) {
        var list = channels || DEFAULT_CHANNELS;
        return list.filter(function (c) { return c.id === id; })[0];
    }

    /** First format a channel allows, or '' when the channel is unknown. */
    function defaultFormat(channels, id) {
        var channel = channelById(channels, id);
        return channel && channel.formats.length ? channel.formats[0] : '';
    }

    /** Wizard state before the first answer. */
    function emptyWizard(channels) {
        return {
            step: 1,
            channel: 'google',
            format: defaultFormat(channels, 'google') || 'xml',
            name: '',
            scope: 'all',
            categories: '',
            refresh: 'manual',
            smartMetric: 'purchases',
            smartMode: 'top_n',
            smartDays: 30,
            smartLimit: 50,
            smartThreshold: 10,
            smartConversion: 2,
            inStock: false,
            parentOnly: false,
            parentPrice: 'min',
            country: 'RO',
            price: '0.00',
            service: 'Standard',
            condition: 'new',
            brand: '',
            labels: '',
            csvExcelSafe: true,
            excludeInvalid: true,
            defaultCategory: '',
            categoryMap: {},
            params: null,
            fields: []
        };
    }

    /** A clean new-feed draft; opening Feed nou must never reuse an edit or prior draft. */
    function resetWizardDraft(channels) {
        return emptyWizard(channels);
    }

    /** Split a comma-separated list of category slugs: trimmed, lowercase, unique. */
    function parseCategories(text) {
        var seen = {};
        var out = [];
        String(text || '').split(',').forEach(function (raw) {
            var slug = raw.trim().toLowerCase();
            if (slug && !seen[slug]) {
                seen[slug] = true;
                out.push(slug);
            }
        });
        return out;
    }

    /** Meta internal labels from the comma-separated field: trimmed, lowercase, unique, non-empty. */
    function parseInternalLabels(text) {
        var seen = {};
        var out = [];
        String(text || '').split(',').forEach(function (raw) {
            var label = raw.trim().toLowerCase();
            if (label && !seen[label]) {
                seen[label] = true;
                out.push(label);
            }
        });
        return out;
    }

    /** Source lists from data-sources: {native, attribute, taxonomy} as [{value, label}]. */
    function parseSourceLists(raw) {
        var out = { native: [], attribute: [], taxonomy: [] };
        try {
            var parsed = JSON.parse(raw || '{}');
            if (!parsed || typeof parsed !== 'object') {
                return out;
            }
            Object.keys(out).forEach(function (kind) {
                out[kind] = Array.isArray(parsed[kind]) ? parsed[kind].filter(function (c) {
                    return c && typeof c.value === 'string' && c.value !== '';
                }).map(function (c) {
                    return { value: c.value, label: typeof c.label === 'string' && c.label !== '' ? c.label : c.value };
                }) : [];
            });
        } catch (e) {
            return out;
        }
        return out;
    }

    /** Prefer the REST source registry; keep server-rendered sources only as a compatibility fallback. */
    function mergeSourceLists(fallback, response) {
        var merged = {
            native: (fallback && fallback.native) || [],
            attribute: (fallback && fallback.attribute) || [],
            taxonomy: (fallback && fallback.taxonomy) || []
        };
        var sourceData = response && response.sources;
        if (sourceData && Object.prototype.hasOwnProperty.call(sourceData, 'native') && Array.isArray(sourceData.native)) {
            merged.native = parseSourceLists(JSON.stringify({ native: sourceData.native })).native;
        }
        return merged;
    }

    /** Value choices for a source type, or null when the value is free text. */
    function sourceChoices(type, sources) {
        var lists = sources || {};
        if ((type === 'native' || type === 'attribute' || type === 'taxonomy') && lists[type] && lists[type].length) {
            return lists[type];
        }
        return null;
    }

    function cloneSource(source) {
        return { type: String((source && source.type) || ''), value: String((source && source.value) || '') };
    }

    /** New parameter row for a registry field: its default source, or a native source with no value yet. */
    function newRow(field) {
        return {
            field: field.key,
            source: field.default_source ? cloneSource(field.default_source) : { type: 'native', value: '' },
            transforms: [],
            enabled: true
        };
    }

    /** Rows for a new feed: the server defaults, plus each required field without a row. Required rows stay enabled. */
    function initialParams(defaults, fields) {
        var list = fields || [];
        var rows = (defaults || []).map(function (r) {
            return {
                field: String(r.field),
                source: cloneSource(r.source),
                transforms: (r.transforms || []).map(function (t) { return { op: String(t.op), arg: String(t.arg || '') }; }),
                enabled: r.enabled !== false
            };
        });
        var have = rows.map(function (r) { return r.field; });
        list.forEach(function (f) {
            if (f.required && have.indexOf(f.key) === -1) {
                rows.push(newRow(f));
            }
        });
        rows.forEach(function (r) {
            list.forEach(function (f) {
                if (f.key === r.field && f.required) {
                    r.enabled = true;
                }
            });
        });
        return rows;
    }

    /** Keep the Smart rule's default label in the ordinary editable parameter mapping table. */
    function ensureSmartLabelRow(state) {
        if (!state || !Array.isArray(state.params)) {
            return;
        }
        var field = state.channel === 'meta' ? 'internal_label' : 'custom_label_0';
        if (state.scope !== 'smart') {
            if (state.smartAutoLabel) {
                state.params = state.params.filter(function (row) {
                    return !(row.field === field && row.source && row.source.type === 'constant' && row.source.value === state.smartAutoLabel);
                });
                state.smartAutoLabel = '';
            }
            return;
        }
        if (!(state.fields || []).some(function (entry) { return entry.key === field; })) {
            return;
        }
        var rule = normalize(state).smartRule;
        var metric = rule.mode === 'low_conversion' ? 'views_low_conversion' : rule.metric;
        var label = (metric + '_' + rule.period_days + 'd' + (rule.mode === 'min_value' ? '_min' + rule.threshold : '')).toLowerCase().replace(/[^a-z0-9_]/g, '').slice(0, 100);
        var row = state.params.filter(function (entry) { return entry.field === field; })[0];
        if (row) {
            if (row.source.type === 'constant' && state.smartAutoLabel && row.source.value === state.smartAutoLabel) {
                row.source.value = label;
                state.smartAutoLabel = label;
            } else if (row.source.type === 'constant' && row.source.value === label) {
                state.smartAutoLabel = label;
            }
            return;
        }
        state.params.push({ field: field, source: { type: 'constant', value: label }, transforms: [], enabled: true });
        state.smartAutoLabel = label;
    }

    /** Options of a field dropdown: fields used by another row are disabled (currentField is this row's own field). */
    function fieldOptions(fields, rows, currentField) {
        return (fields || []).map(function (f) {
            var used = (rows || []).some(function (r) { return r.field === f.key && r.field !== currentField; });
            return { key: f.key, label: f.label, help: f.help || '', required: !!f.required, disabled: used };
        });
    }

    function fieldLabel(key, fields) {
        var found = (fields || []).filter(function (f) { return f.key === key; })[0];
        return found ? found.label : String(key);
    }

    /** Errors (RO) for the parameter table: required fields present and enabled, sources set, known transforms. */
    function validateParams(rows, fields) {
        var errors = [];
        var list = rows || [];
        (fields || []).forEach(function (f) {
            if (f.required && !list.some(function (r) { return r.field === f.key && r.enabled; })) {
                errors.push(t('feed_ui_120') + f.label + t('feed_ui_121'));
            }
        });
        list.forEach(function (r) {
            var label = fieldLabel(r.field, fields);
            if (!SOURCE_TYPES.some(function (t) { return t.id === r.source.type; })) {
                errors.push(t('feed_ui_122') + label + t('feed_ui_123'));
            } else if (r.source.type !== 'category_map' && String(r.source.value || '').trim() === '') {
                errors.push(t('feed_ui_124') + label + '”.');
            }
            (r.transforms || []).forEach(function (transform) {
                if (!TRANSFORM_OPS.some(function (op) { return op.id === transform.op; })) {
                    errors.push(t('feed_ui_119') + label + t('feed_ui_024'));
                }
            });
        });
        return errors;
    }

    /** Request body of the parameter table: trimmed values, rows without a field dropped. */
    function normalizeParams(rows) {
        return (rows || []).filter(function (r) { return r.field; }).map(function (r) {
            return {
                field: r.field,
                source: { type: r.source.type, value: String(r.source.value || '').trim() },
                transforms: (r.transforms || []).map(function (t) { return { op: t.op, arg: String(t.arg || '').trim() }; }),
                enabled: r.enabled !== false
            };
        });
    }

    function transformLabel(t) {
        var op = TRANSFORM_OPS.filter(function (o) { return o.id === t.op; })[0];
        return (op ? op.label : String(t.op)) + (t.arg ? ': ' + t.arg : '');
    }

    /** Category map without empty values: { termId: platform category }, both trimmed. */
    function cleanCategoryMap(map) {
        var out = {};
        Object.keys(map || {}).forEach(function (key) {
            var value = map[key] === null || map[key] === undefined ? '' : String(map[key]).trim();
            if (value !== '') {
                out[key] = value;
            }
        });
        return out;
    }

    /** Trimmed, normalized copy of the wizard answers (what gets validated and sent). */
    function normalize(state) {
        var format = String(state.format || '');
        return {
            name: String(state.name || '').trim(),
            channel: state.channel,
            format: format,
            scope: state.scope,
            categories: state.scope === 'filtered' || state.scope === 'smart' ? parseCategories(state.categories) : [],
            refresh: String(state.refresh || 'manual'),
            smartRule: {
                metric: String(state.smartMetric || 'purchases'),
                mode: String(state.smartMode || 'top_n'),
                period_days: Number(state.smartDays === undefined || state.smartDays === '' ? 30 : state.smartDays),
                limit: Number(state.smartLimit === undefined || state.smartLimit === '' ? 50 : state.smartLimit),
                threshold: Number(state.smartThreshold === undefined || state.smartThreshold === '' ? 10 : state.smartThreshold),
                conversion_percent: Number(state.smartConversion === undefined || state.smartConversion === '' ? 2 : state.smartConversion)
            },
            inStock: !!state.inStock,
            parentOnly: !!state.parentOnly,
            parentPrice: state.parentPrice === 'max' ? 'max' : 'min',
            country: String(state.country || '').trim().toUpperCase(),
            price: String(state.price || '').trim(),
            service: String(state.service || '').trim(),
            condition: state.condition,
            brand: String(state.brand || '').trim(),
            labels: state.channel === 'meta' ? parseInternalLabels(state.labels) : [],
            csvExcelSafe: format === 'csv' && !!state.csvExcelSafe,
            excludeInvalid: state.excludeInvalid !== false,
            defaultCategory: String(state.defaultCategory || '').trim(),
            categoryMap: cleanCategoryMap(state.categoryMap)
        };
    }

    /** Render the product row in the review step for each selection scope. */
    function productSummary(n, translate) {
        var text = typeof translate === 'function' ? translate : t;
        var products;
        if (n.scope === 'smart') {
            var rule = n.smartRule || {};
            var metricKeys = { purchases: 'feed_ui_174', views: 'feed_ui_175', add_to_cart: 'feed_ui_176', begin_checkout: 'feed_ui_177' };
            var modeKeys = { top_n: 'feed_ui_179', min_value: 'feed_ui_180', low_conversion: 'feed_ui_181' };
            var refreshKeys = { manual: 'feed_ui_170', hourly: 'feed_ui_171', daily: 'feed_ui_172', weekly: 'feed_ui_173' };
            products = text('feed_ui_197')
                .replace('%s', text(metricKeys[rule.metric] || rule.metric || ''))
                .replace('%s', text(modeKeys[rule.mode] || rule.mode || ''))
                .replace('%s', String(rule.period_days || 30))
                .replace('%s', text(refreshKeys[n.refresh] || n.refresh || ''));
            if (n.categories && n.categories.length) {
                products += ' · ' + text('feed_ui_198').replace('%s', n.categories.join(', '));
            }
        } else if (n.scope === 'filtered') {
            products = text('feed_ui_152') + (n.categories || []).join(', ');
        } else {
            products = text('feed_ui_127');
        }
        if (n.inStock) { products += text('feed_ui_096'); }
        products += n.excludeInvalid ? text('feed_ui_153') : text('feed_ui_097');
        return products;
    }

    /** Keep one copy of each identical validation message. */
    function uniqueMessages(messages) {
        return Array.from(new Set(messages));
    }

    /** Errors (RO) for one wizard step. An empty array means the step is valid. */
    function validateStep(state, step, channels) {
        var n = normalize(state);
        var errors = [];
        var channel = channelById(channels, n.channel);

        if (step === 1) {
            if (!channel || !channel.available) {
                errors.push(t('feed_ui_025'));
            } else if (channel.formats.indexOf(n.format) === -1) {
                errors.push(t('feed_ui_026'));
            }
            if (n.name.length < 1 || n.name.length > 120) {
                errors.push(t('feed_ui_027'));
            }
        }

        if (step === 2) {
            if (n.scope !== 'all' && n.scope !== 'filtered' && n.scope !== 'smart') {
                errors.push(t('feed_ui_028'));
            } else if (n.scope === 'filtered' && n.categories.length === 0) {
                errors.push(t('feed_ui_029'));
            }
            if (n.scope === 'filtered' || (n.scope === 'smart' && n.categories.length > 0)) {
                if (n.categories.length > 50) {
                    errors.push(t('feed_ui_030'));
                } else if (n.categories.some(function (s) { return !SLUG_RE.test(s); })) {
                    errors.push(t('feed_ui_031'));
                }
            }
            if (!['manual', 'hourly', 'daily', 'weekly'].includes(n.refresh)) {
                errors.push(t('feed_ui_168'));
            }
            if (n.scope === 'smart') {
                if (!['views', 'add_to_cart', 'begin_checkout', 'purchases'].includes(n.smartRule.metric)
                    || !['top_n', 'min_value', 'low_conversion'].includes(n.smartRule.mode)
                    || ![7, 14, 30, 90].includes(n.smartRule.period_days)
                    || !Number.isInteger(n.smartRule.limit) || n.smartRule.limit < 1 || n.smartRule.limit > 500
                    || (n.smartRule.mode === 'low_conversion' && n.smartRule.metric !== 'views')
                    || (n.smartRule.mode === 'min_value' && (!Number.isInteger(n.smartRule.threshold) || n.smartRule.threshold < 1 || n.smartRule.threshold > 1000000))
                    || (n.smartRule.mode === 'low_conversion' && (!Number.isInteger(n.smartRule.conversion_percent) || n.smartRule.conversion_percent < 0 || n.smartRule.conversion_percent > 100))) {
                    errors.push(t('feed_ui_169'));
                }
            }
        }

        if (step === STEP_SETTINGS) {
            if (!CONDITIONS.some(function (c) { return c.id === n.condition; })) {
                errors.push(t('feed_ui_032'));
            }
            if (n.channel === 'google') {
                if (!COUNTRY_RE.test(n.country)) {
                    errors.push(t('feed_ui_033'));
                }
                if (!PRICE_RE.test(n.price)) {
                    errors.push(t('feed_ui_034'));
                }
                if (n.service.length < 1 || n.service.length > 100) {
                    errors.push(t('feed_ui_035'));
                }
            }
            if (n.channel === 'meta' || n.channel === 'tiktok') {
                if (n.brand.length < 1 || n.brand.length > BRAND_MAX) {
                    errors.push(t('feed_ui_036'));
                }
            }
            if (n.channel === 'meta') {
                if (n.labels.length > META_LABELS_MAX) {
                    errors.push(t('feed_ui_037'));
                }
                if (n.labels.some(function (label) { return label.length > LABEL_MAX; })) {
                    errors.push(t('feed_ui_038'));
                }
            }
        }

        if (step === STEP_SETTINGS && Array.isArray(state.params)) {
            errors = errors.concat(validateParams(state.params, state.fields || []));
        }

        // Category step: mapping is optional. Only the length guards apply; picker values are short IDs.
        if (step === STEP_CATEGORIES && (n.channel === 'google' || n.channel === 'meta' || n.channel === 'tiktok')) {
            if (n.defaultCategory.length > 750) {
                errors.push(t('feed_ui_039'));
            }
            if (Object.keys(n.categoryMap).some(function (key) { return n.categoryMap[key].length > 750; })) {
                errors.push(t('feed_ui_040'));
            }
        }

        return uniqueMessages(errors);
    }

    /** Errors for all steps, in order. Used before publishing. */
    function validateAll(state, channels) {
        return Array.from(new Set([1, 2, STEP_CATEGORIES, STEP_SETTINGS].reduce(function (acc, step) {
            return acc.concat(validateStep(state, step, channels));
        }, [])));
    }

    /** First wizard step with errors, or 0 when every step is valid. Publish jumps there. */
    function firstFailingStep(state, channels) {
        var order = [1, 2, STEP_CATEGORIES, STEP_SETTINGS];
        for (var i = 0; i < order.length; i++) {
            if (validateStep(state, order[i], channels).length) { return order[i]; }
        }
        return 0;
    }

    /**
     * Request body for POST /feeds, matching ADC_Feed_Rest::validate_create(): the config
     * carries exactly the block of the chosen channel.
     */
    function wizardFromFeed(feed, channels) {
        var config = feed && feed.config && typeof feed.config === 'object' ? feed.config : {};
        var block = config[feed.channel] && typeof config[feed.channel] === 'object' ? config[feed.channel] : {};
        return Object.assign(emptyWizard(channels), {
            channel: String(feed.channel || 'google'),
            format: String(feed.format || defaultFormat(channels, feed.channel) || 'xml'),
            name: String(feed.name || ''),
            scope: config.scope === 'filtered' || config.scope === 'smart' ? config.scope : 'all',
            categories: Array.isArray(config.categories) ? config.categories.join(', ') : '',
            refresh: String(config.refresh || 'manual'),
            smartMetric: String(config.smart_rule && config.smart_rule.metric || 'purchases'),
            smartMode: String(config.smart_rule && config.smart_rule.mode || 'top_n'),
            smartDays: Number(config.smart_rule && config.smart_rule.period_days || 30),
            smartLimit: Number(config.smart_rule && config.smart_rule.limit || 50),
            smartThreshold: Number(config.smart_rule && config.smart_rule.threshold || 10),
            smartConversion: Number(config.smart_rule && config.smart_rule.conversion_percent !== undefined ? config.smart_rule.conversion_percent : 2),
            inStock: !!config.in_stock_only,
            parentOnly: config.variants === 'parent',
            parentPrice: config.parent_price === 'max' ? 'max' : 'min',
            csvExcelSafe: !!config.csv_excel_safe,
            excludeInvalid: config.exclude_invalid !== false,
            condition: String(block.condition || 'new'),
            country: String(block.shipping_country || 'RO'),
            price: String(block.shipping_price || '0.00'),
            service: String(block.shipping_service || 'Standard'),
            brand: String(block.brand || ''),
            labels: Array.isArray(block.internal_labels) ? block.internal_labels.join(', ') : '',
            defaultCategory: String(block.default_category || ''),
            categoryMap: block.category_map && typeof block.category_map === 'object' ? block.category_map : {},
            params: null,
            fields: []
        });
    }

    /** Release loading state before drawing edit controls, which derive disabled state from it. */
    function completeEditLoad(data, releaseBusy, startEdit) {
        if (!data || !data.feed) {
            throw new Error(MSG_GENERIC);
        }
        releaseBusy();
        startEdit(data.feed);
    }

    function buildPatchPayload(state, channels) {
        var payload = buildPayload(state, channels);
        delete payload.channel;
        delete payload.type;
        delete payload.format;
        return payload;
    }

    function buildPayload(state, channels) {
        var n = normalize(state);
        var config = {
            scope: n.scope,
            categories: n.categories,
            in_stock_only: n.inStock,
            csv_excel_safe: n.csvExcelSafe,
            exclude_invalid: n.excludeInvalid,
            refresh: n.refresh,
            variants: n.parentOnly ? 'parent' : 'all',
            parent_price: n.parentPrice
        };
        if (n.scope === 'smart') {
            config.smart_rule = n.smartRule.mode === 'min_value'
                ? { metric: n.smartRule.metric, mode: n.smartRule.mode, period_days: n.smartRule.period_days, limit: n.smartRule.limit, threshold: n.smartRule.threshold }
                : n.smartRule.mode === 'low_conversion'
                    ? { metric: n.smartRule.metric, mode: n.smartRule.mode, period_days: n.smartRule.period_days, limit: n.smartRule.limit, conversion_percent: n.smartRule.conversion_percent }
                    : { metric: n.smartRule.metric, mode: n.smartRule.mode, period_days: n.smartRule.period_days, limit: n.smartRule.limit };
        }
        var categories = { default_category: n.defaultCategory, category_map: n.categoryMap };
        if (n.channel === 'google') {
            config.google = Object.assign({
                shipping_country: n.country,
                shipping_price: n.price,
                shipping_service: n.service,
                condition: n.condition
            }, categories);
        } else if (n.channel === 'meta') {
            config.meta = Object.assign({ condition: n.condition, brand: n.brand, internal_labels: n.labels }, categories);
        } else if (n.channel === 'tiktok') {
            config.tiktok = Object.assign({ condition: n.condition, brand: n.brand }, categories);
        }

        var payload = {
            name: n.name,
            channel: n.channel,
            type: 'standard',
            format: n.format,
            config: config
        };
        if (Array.isArray(state.params)) {
            ensureSmartLabelRow(state);
            payload.params = normalizeParams(state.params);
        }
        return payload;
    }

    // -----------------------------------------------------------------------
    // REST client and labels.
    // -----------------------------------------------------------------------

    /** Message shown for a failed REST call. Server messages are our own RO strings. */
    function messageFor(status, data) {
        if (status === 0) {
            return MSG_NETWORK;
        }
        if (data && typeof data.message === 'string' && data.message !== '') {
            return data.message;
        }
        if (status === 403) {
            return MSG_EXPIRED;
        }
        if (status === 503) {
            return MSG_UNAVAILABLE;
        }
        return MSG_GENERIC;
    }

    /**
     * JSON call to the feeds REST API. Rejects with an Error whose message is
     * safe to display and whose `status` is the HTTP status (0 = network).
     */
    function apiRequest(fetchImpl, url, method, nonce, body) {
        var init = {
            method: method,
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': nonce, Accept: 'application/json' }
        };
        if (body !== undefined) {
            init.headers['Content-Type'] = 'application/json';
            init.body = JSON.stringify(body);
        }

        return Promise.resolve()
            .then(function () { return fetchImpl(url, init); })
            .then(
                function (response) {
                    return Promise.resolve()
                        .then(function () { return response.json(); })
                        .catch(function () { return null; })
                        .then(function (data) {
                            if (response.ok) {
                                return data;
                            }
                            var err = new Error(messageFor(response.status, data));
                            err.status = response.status;
                            err.errors = data && data.data && Array.isArray(data.data.errors) ? data.data.errors : [];
                            throw err;
                        });
                },
                function () {
                    var err = new Error(MSG_NETWORK);
                    err.status = 0;
                    throw err;
                }
            );
    }

    /** Copy text with the async Clipboard API. Resolves false when it is unavailable. */
    function copyText(text, clipboard) {
        if (!clipboard || typeof clipboard.writeText !== 'function') {
            return Promise.resolve(false);
        }
        return clipboard.writeText(text).then(
            function () { return true; },
            function () { return false; }
        );
    }

    function statusLabel(status) {
        if (status === 'active') {
            return t('feed_ui_104');
        }
        if (status === 'disabled') {
            return t('feed_ui_105');
        }
        return String(status || '');
    }

    function channelLabel(id, channels) {
        var found = channelById(channels, id);
        return found ? found.label : String(id || '');
    }

    /** File format label (XML (RSS), CSV, ...); unknown formats are shown upper-cased. */
    function formatLabel(format) {
        return Object.prototype.hasOwnProperty.call(FORMAT_LABELS, format) ? FORMAT_LABELS[format] : String(format || '').toUpperCase();
    }

    /** data-categories attribute (JSON array of {id, name}) to a clean list; [] when unusable. */
    function parseCategoryList(raw) {
        try {
            var parsed = JSON.parse(raw || '[]');
            if (!Array.isArray(parsed)) {
                return [];
            }
            return parsed.filter(function (c) {
                return c && Number.isInteger(c.id) && c.id > 0 && typeof c.name === 'string';
            }).map(function (c) {
                return { id: c.id, name: c.name };
            });
        } catch (e) {
            return [];
        }
    }

    /** data-channels attribute (JSON array) to a clean list; null when unusable. */
    function parseChannels(raw) {
        try {
            var parsed = JSON.parse(raw || 'null');
            if (!Array.isArray(parsed)) {
                return null;
            }
            var out = parsed.filter(function (c) { return c && typeof c.id === 'string'; }).map(function (c) {
                return {
                    id: c.id,
                    label: typeof c.label === 'string' && c.label !== '' ? c.label : c.id,
                    available: c.available === true,
                    formats: Array.isArray(c.formats) ? c.formats.filter(function (f) { return typeof f === 'string'; }) : []
                };
            });
            return out.length ? out : null;
        } catch (e) {
            return null;
        }
    }

    /** "2026-11-07 17:52:07" -> "2026-11-07 17:52" (no timezone guessing). */
    function shortDate(value) {
        return String(value || '').slice(0, 16).replace('T', ' ');
    }

    /** First `max` items of a list, and how many were left out. */
    function limitItems(list, max) {
        var items = Array.isArray(list) ? list : [];
        return { shown: items.slice(0, max), hidden: Math.max(0, items.length - max) };
    }

    function runStatusLabel(status) {
        if (Object.prototype.hasOwnProperty.call(RUN_STATUS, status)) {
            return RUN_STATUS[status].label;
        }
        return t('feed_ui_041');
    }

    /**
     * View model of a feed's last run, or null when there is none. Counters are
     * numbers; each message list keeps at most MAX_MESSAGES items.
     */
    function formatRun(run, labels) {
        if (!run || typeof run !== 'object') {
            return null;
        }
        var known = Object.prototype.hasOwnProperty.call(RUN_STATUS, run.status) ? RUN_STATUS[run.status] : null;
        var errors = limitItems(diagnosticRows(run.errors, labels), MAX_MESSAGES);
        var warnings = limitItems(diagnosticRows(run.warnings, labels), MAX_MESSAGES);
        return {
            statusLabel: runStatusLabel(run.status),
            tone: known ? known.tone : 'neutral',
            startedAt: shortDate(run.started_at),
            examined: Number(run.examined) || 0,
            exported: Number(run.exported) || 0,
            total: Number(run.total) || 0,
            errors: errors.shown,
            errorsHidden: errors.hidden,
            warnings: warnings.shown,
            warningsHidden: warnings.hidden
        };
    }

    /** Label for a diagnostic code; unknown codes get a visible fallback that names the code. */
    function diagnosticLabel(code, labels) {
        if (labels && Object.prototype.hasOwnProperty.call(labels, code) && typeof labels[code] === 'string' && labels[code] !== '') {
            return labels[code];
        }
        return t('feed_ui_106').replace('%s', code);
    }

    /**
     * {code, count} rows from REST, one per code, with the count summed and the
     * label attached. Entries whose code is not a plain identifier are dropped.
     */
    function diagnosticRows(list, labels) {
        var seen = Object.create(null);
        var rows = [];
        (Array.isArray(list) ? list : []).forEach(function (item) {
            if (!item || typeof item.code !== 'string' || !CODE_RE.test(item.code)) {
                return;
            }
            var count = Math.max(1, Number(item.count) || 1);
            if (seen[item.code]) {
                seen[item.code].count += count;
                return;
            }
            seen[item.code] = { code: item.code, count: count, label: diagnosticLabel(item.code, labels) };
            rows.push(seen[item.code]);
        });
        return rows;
    }

    /** data-diagnostic-labels attribute (JSON object) to a plain object; {} when unreadable. */
    function parseLabels(raw) {
        try {
            var parsed = JSON.parse(raw || '{}');
            return parsed && typeof parsed === 'object' && !Array.isArray(parsed) ? parsed : {};
        } catch (e) {
            return {};
        }
    }

    // -----------------------------------------------------------------------
    // DOM layer (browser only).
    // -----------------------------------------------------------------------

    /** createElement helper: attrs (null/false skipped, `text` sets textContent, `on` binds events). */
    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (key) {
            var value = attrs[key];
            if (value === null || value === undefined || value === false) {
                return;
            }
            if (key === 'text') {
                node.textContent = String(value);
            } else if (key === 'on') {
                Object.keys(value).forEach(function (type) { node.addEventListener(type, value[type]); });
            } else if (key === 'className') {
                node.className = String(value);
            } else {
                node.setAttribute(key, value === true ? '' : String(value));
            }
        });
        (children || []).forEach(function (child) {
            if (child === null || child === undefined || child === false) {
                return;
            }
            node.appendChild(typeof child === 'string' ? document.createTextNode(child) : child);
        });
        return node;
    }

    /** A <details> list of diagnostics (t('feed_ui_107') or t('feed_ui_108')): label and count per row, capped. */
    function messageList(kind, title, items, hidden) {
        var list = el('ul', { className: 'adc-feeds__run-list' }, items.map(function (row) {
            if (row.code === 'invalid_products_excluded') {
                return el('li', { text: row.label.replace('%d', String(row.count)) });
            }
            return el('li', { text: row.label + ': ' + row.count + (row.count === 1 ? t('feed_ui_109') : t('feed_ui_110')) });
        }));
        if (hidden > 0) {
            list.appendChild(el('li', { className: 'adc-feeds__note', text: t('feed_ui_042') + hidden + '…' }));
        }
        return el('details', { className: 'adc-feeds__run-details adc-feeds__run-details--' + kind }, [
            el('summary', { text: title + ' (' + (items.length + hidden) + ')' }),
            list
        ]);
    }

    /** Last-run block of a feed card: status line, errors (red) and warnings (yellow). */
    function runNode(run, labels) {
        var view = formatRun(run, labels);
        if (!view) {
            return el('p', { className: 'adc-feeds__note', text: t('feed_ui_043') });
        }
        var children = [
            el('p', { className: 'adc-feeds__run-line' }, [
                el('span', { className: 'adc-feeds__badge adc-feeds__badge--' + view.tone, text: t('feed_ui_111') + view.statusLabel }),
                el('span', {
                    className: 'adc-feeds__text',
                    text: (view.startedAt ? view.startedAt + ' · ' : '') + view.exported + t('feed_ui_112') + view.examined + t('feed_ui_113')
                })
            ])
        ];
        if (run.status === 'running') {
            if (view.total > 0) {
                // Determinate: percentage is computed here, capped at 100 even if the source grew mid-run.
                var shown = Math.min(view.examined, view.total);
                var percent = Math.min(100, Math.round(shown * 100 / view.total));
                var progressText = t('feed_ui_256').replace('%1$s', String(shown)).replace('%2$s', String(view.total)).replace('%3$s', String(percent));
                children.push(el('progress', { className: 'adc-feeds__progress', 'aria-label': t('feed_ui_007'), value: String(shown), max: String(view.total) }));
                children.push(el('p', { className: 'adc-feeds__note adc-feeds__progress-text', text: progressText }));
            } else {
                // No total known (older run row): keep the indeterminate bar.
                children.push(el('progress', { className: 'adc-feeds__progress', 'aria-label': t('feed_ui_007') }));
            }
        }
        if (view.errors.length || view.errorsHidden) {
            children.push(messageList('error', t('feed_ui_107'), view.errors, view.errorsHidden));
        }
        if (view.warnings.length || view.warningsHidden) {
            children.push(messageList('warning', t('feed_ui_108'), view.warnings, view.warningsHidden));
        }
        return el('div', { className: 'adc-feeds__run' }, children);
    }

    /** Clipboard with a textarea fallback for older browsers. */
    function copyToClipboard(text) {
        return copyText(text, navigator.clipboard).then(function (ok) {
            if (ok) {
                return true;
            }
            var area = el('textarea', { readonly: true });
            area.value = text;
            area.setAttribute('style', 'position:fixed;opacity:0;top:0;left:0;');
            document.body.appendChild(area);
            area.select();
            var done = false;
            try {
                done = document.execCommand('copy');
            } catch (e) {
                done = false;
            }
            document.body.removeChild(area);
            return done;
        });
    }

    /** Fold Romanian/English labels consistently before indexing or matching. */
    function taxonomyFold(value) {
        return String(value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '')
            .replace(/[\u015f\u015e]/g, '\u0219').replace(/[\u0163\u0162]/g, '\u021b').toLowerCase().replace(/\s+/g, ' ').trim();
    }

    function taxonomyWords(value) {
        return taxonomyFold(value).split(/[^\p{L}\p{N}]+/u).filter(Boolean);
    }

    function taxonomyStem(queryWord) {
        return queryWord.length <= 4 ? queryWord : queryWord.length <= 7 ? queryWord.slice(0, -1) : queryWord.slice(0, -2);
    }

    function taxonomyWordMatch(queryWord, entryWord) {
        return entryWord.indexOf(taxonomyStem(queryWord)) === 0;
    }

    /** Build full paths and a lookup map once from compact [id,parent,leaf] rows. */
    function buildTaxonomyIndex(json) {
        var paths = new Map();
        var items = (json && Array.isArray(json.items) ? json.items : []).map(function (row) {
            var id = String(row[0]);
            var parent = String(row[1] || '0');
            var leaf = String(row[2] || '');
            var ancestorPath = paths.get(parent) || '';
            var path = ancestorPath ? ancestorPath + ' > ' + leaf : leaf;
            var item = { id: id, parent: parent, leaf: leaf, path: path, ancestors: ancestorPath, folded: taxonomyFold(path), pathWords: taxonomyWords(path), leafWords: taxonomyWords(leaf) };
            paths.set(id, path);
            return item;
        });
        var byId = new Map(items.map(function (item) { return [item.id, item]; }));
        return { version: String(json && json.version || ''), items: items, byId: byId };
    }

    var SEARCH_CACHE_MAX = 50;
    /** Keyed by the index object, not its version: the RO and EN files share one, and a reload starts empty. */
    var searchCaches = new WeakMap();

    /** Return all matching IDs, ranked by exact leaf, leaf prefix, leaf terms, then full path. Memoized per index. */
    function searchTaxonomy(index, query) {
        var folded = taxonomyFold(query);
        if (!index) { return []; }
        var cache = searchCaches.get(index);
        if (!cache) { cache = new Map(); searchCaches.set(index, cache); }
        var ids = cache.get(folded);
        if (!ids) {
            ids = rankTaxonomy(index, folded);
            if (cache.size >= SEARCH_CACHE_MAX) { cache.delete(cache.keys().next().value); }
            cache.set(folded, ids);
        }
        return ids;
    }

    function rankTaxonomy(index, folded) {
        if (!folded) { return (index && index.items || []).map(function (item) { return item.id; }); }
        var items = index && index.items || [];
        if (/^\d+$/.test(folded)) { return items.some(function (item) { return item.id === folded; }) ? [folded] : []; }
        var words = taxonomyWords(folded);
        var matched = [];
        items.forEach(function (item, order) {
            if (!words.every(function (word) { return item.pathWords.some(function (entryWord) { return taxonomyWordMatch(word, entryWord); }); })) { return; }
            var rank = taxonomyFold(item.leaf) === folded ? 0
                : words.every(function (word, i) { return item.leafWords[i] && taxonomyWordMatch(word, item.leafWords[i]); }) ? 1
                    : words.every(function (word) { return item.leafWords.some(function (entryWord) { return taxonomyWordMatch(word, entryWord); }); }) ? 2 : 3;
            matched.push({ id: item.id, rank: rank, order: order });
        });
        matched.sort(function (a, b) { return a.rank - b.rank || a.order - b.order; });
        return matched.map(function (item) { return item.id; });
    }

    function taxonomyTokens(value) {
        var stop = new Set(['si', 'de', 'din', 'cu', 'pentru', 'la', 'in', 'pe', 'sau', 'and', 'for', 'the', 'of', 'with', '&']);
        return taxonomyFold(value).split(/[^\p{L}\p{N}&]+/u).filter(function (word) { return word.length >= 3 && !stop.has(word); });
    }

    function tokensMatch(left, right) {
        return left === right || (Math.min(left.length, right.length) >= 5 && (taxonomyWordMatch(left, right) || taxonomyWordMatch(right, left)));
    }

    /** Choose a deterministic leaf match; no fuzzy scoring or persistence is performed here. */
    function suggestCategory(index, name, ancestorNames) {
        var wanted = taxonomyTokens(name);
        if (!wanted.length) { return null; }
        var parents = (ancestorNames || []).reduce(function (all, parent) { return all.concat(taxonomyTokens(parent)); }, []);
        var candidates = (index && index.items || []).filter(function (item) {
            var leaves = taxonomyTokens(item.leaf);
            return wanted.every(function (word) { return leaves.some(function (candidate) { return tokensMatch(word, candidate); }); });
        });
        candidates.sort(function (a, b) {
            var exactA = taxonomyFold(a.leaf) === taxonomyFold(name) ? 0 : 1;
            var exactB = taxonomyFold(b.leaf) === taxonomyFold(name) ? 0 : 1;
            if (exactA !== exactB) { return exactA - exactB; }
            var parentA = taxonomyTokens(a.ancestors).filter(function (word) { return parents.some(function (p) { return tokensMatch(word, p); }); }).length;
            var parentB = taxonomyTokens(b.ancestors).filter(function (word) { return parents.some(function (p) { return tokensMatch(word, p); }); }).length;
            return parentB - parentA || a.path.length - b.path.length || Number(a.id) - Number(b.id);
        });
        return candidates.length ? candidates[0].id : null;
    }

    /** Convert only an exact folded legacy path, in either bundled language, to its stable ID. */
    function legacyToId(index, value) {
        var folded = taxonomyFold(value);
        var match = (index && index.items || []).find(function (item) { return item.folded === folded; });
        return match ? match.id : null;
    }

    /** Build a stable depth-first category tree, sorting siblings by folded display name. */
    function buildCategoryTree(terms) {
        var byId = new Map();
        (terms || []).forEach(function (term) { byId.set(String(term.id), Object.assign({}, term, { id: String(term.id), parent: String(term.parent || '0') })); });
        var children = new Map();
        byId.forEach(function (term) {
            var parent = byId.has(term.parent) && term.parent !== term.id ? term.parent : '0';
            if (!children.has(parent)) { children.set(parent, []); }
            children.get(parent).push(term);
        });
        children.forEach(function (siblings) { siblings.sort(function (a, b) {
            var left = taxonomyFold(a.name); var right = taxonomyFold(b.name);
            return (left < right ? -1 : left > right ? 1 : 0) || Number(a.id) - Number(b.id);
        }); });
        var result = [];
        var visited = new Set();
        function visit(parent, depth, ancestors) {
            (children.get(parent) || []).forEach(function (term) {
                if (visited.has(term.id)) { return; }
                visited.add(term.id);
                result.push({ id: term.id, parentId: parent === '0' ? '0' : parent, depth: depth, name: String(term.name || ''), ancestors: ancestors.slice(), count: Number(term.count) || 0 });
                visit(term.id, depth + 1, ancestors.concat(String(term.name || '')));
            });
        }
        visit('0', 0, []);
        byId.forEach(function (term) {
            if (!visited.has(term.id)) {
                visited.add(term.id);
                result.push({ id: term.id, parentId: '0', depth: 0, name: String(term.name || ''), ancestors: [], count: Number(term.count) || 0 });
            }
        });
        return result;
    }

    /** Resolve own values, nearest mapped ancestor, default, and legacy values without mutating input. */
    function effectiveMapping(tree, map, defaultId) {
        var out = {};
        var resolved = {};
        (tree || []).forEach(function (term) {
            var own = map && map[term.id] !== undefined ? String(map[term.id]).trim() : '';
            if (own && !/^\d{1,10}$/.test(own)) {
                out[term.id] = { value: own, state: 'legacy' };
                resolved[term.id] = out[term.id];
                return;
            }
            if (own) { out[term.id] = { value: own, state: 'own', from: term.id }; resolved[term.id] = out[term.id]; return; }
            var parent = resolved[term.parentId];
            if (parent && (parent.state === 'own' || parent.state === 'inherited')) {
                out[term.id] = { value: parent.value, state: 'inherited', from: parent.from };
            } else if (defaultId) { out[term.id] = { value: String(defaultId), state: 'default' }; }
            else { out[term.id] = { value: '', state: 'none' }; }
            resolved[term.id] = out[term.id];
        });
        return out;
    }

    /**
     * Mapping totals shown by the category step and the review: own picks, values taken from a
     * parent, and terms left on the default category or with none. Legacy values are not counted.
     */
    function mappingCounts(tree, map, defaultId) {
        var mapped = effectiveMapping(tree, map, defaultId);
        var counts = { own: 0, inherited: 0, unmapped: 0 };
        (tree || []).forEach(function (term) {
            var state = mapped[term.id] ? mapped[term.id].state : 'none';
            if (state === 'own') { counts.own++; }
            else if (state === 'inherited') { counts.inherited++; }
            else if (state === 'none' || state === 'default') { counts.unmapped++; }
        });
        return counts;
    }

    var taxonomyPromises = new Map();
    var categoryPromises = new Map();

    /** Load the bundled taxonomy once, retrying the English fallback only after primary failure. */
    function loadTaxonomy(urls) {
        var list = Array.isArray(urls) ? urls : [urls && urls.primary, urls && urls.fallback];
        list = list.filter(Boolean);
        var key = list.join('|');
        if (!taxonomyPromises.has(key)) {
            taxonomyPromises.set(key, Promise.resolve().then(function () {
                var attempt = function (position) {
                    if (position >= list.length) { throw new Error('taxonomy_load_failed'); }
                    return window.fetch(list[position], { credentials: 'same-origin' }).then(function (response) {
                        if (!response.ok) { throw new Error('taxonomy_load_failed'); }
                        return response.json();
                    }).then(buildTaxonomyIndex).catch(function (error) {
                        if (position + 1 >= list.length) { throw error; }
                        return attempt(position + 1);
                    });
                };
                return attempt(0);
            }));
        }
        return taxonomyPromises.get(key);
    }

    /** Fetch WooCommerce categories once per URL and validate the response envelope. */
    function loadCategories(url, nonce) {
        if (!categoryPromises.has(url)) {
            // The REST permission check reads only the X-WP-Nonce header, never a query argument.
            categoryPromises.set(url, window.fetch(url, {
                credentials: 'same-origin',
                headers: { 'X-WP-Nonce': nonce || '', Accept: 'application/json' }
            }).then(function (response) {
                if (!response.ok) {
                    var failure = new Error('categories_load_failed');
                    failure.status = response.status;
                    throw failure;
                }
                return response.json();
            }).then(function (data) {
                var items = data && Array.isArray(data.items) ? data.items : [];
                Object.defineProperty(items, 'truncated', { value: !!(data && data.truncated), enumerable: false });
                return items;
            }));
        }
        return categoryPromises.get(url);
    }

    /**
     * One shared dropdown for the bundled Google taxonomy: every trigger opens the same
     * popup (search field + virtualized listbox) under itself. The index is read through
     * getIndex() on open, so the taxonomy file is fetched on first use and never delays
     * the step from rendering.
     */
    function createTaxonomySelect(host, options) {
        var opts = options || {};
        var doc = host.ownerDocument || document;
        var popup = doc.createElement('div');
        popup.className = 'adc-gtax__popup';
        popup.hidden = true;

        var search = doc.createElement('input');
        search.type = 'search';
        search.setAttribute('id', 'adc-gtax-search');
        search.className = 'adc-gtax__search';
        search.setAttribute('role', 'combobox');
        search.setAttribute('aria-autocomplete', 'list');
        search.setAttribute('aria-controls', 'adc-gtax-listbox');
        search.setAttribute('aria-expanded', 'false');
        search.setAttribute('aria-label', opts.searchText || '');
        search.setAttribute('placeholder', opts.searchText || '');
        search.setAttribute('autocomplete', 'off');

        var listbox = doc.createElement('ul');
        listbox.setAttribute('id', 'adc-gtax-listbox');
        listbox.className = 'adc-gtax__listbox';
        listbox.setAttribute('role', 'listbox');
        listbox.setAttribute('aria-label', opts.listText || opts.searchText || '');

        var status = doc.createElement('p');
        status.className = 'adc-gtax__status';
        status.setAttribute('aria-live', 'polite');

        popup.appendChild(search);
        popup.appendChild(listbox);
        popup.appendChild(status);

        var triggerNode = null;
        var matches = [];
        var query = '';
        var active = -1;
        var scrollTop = 0;
        var paintedScrollTop = 0;
        var frame = null;
        var rowHeight = 44;

        function index() {
            return opts.getIndex ? opts.getIndex() : null;
        }

        function setStatus(text, tone) {
            status.textContent = text || '';
            status.className = 'adc-gtax__status' + (tone ? ' is-' + tone : '');
        }

        function optionNode(item, position) {
            var option = doc.createElement('li');
            option.setAttribute('id', 'adc-gtax-opt-' + item.id);
            option.setAttribute('role', 'option');
            option.setAttribute('aria-setsize', String(matches.length));
            option.setAttribute('aria-posinset', String(position + 1));
            option.setAttribute('aria-selected', position === active ? 'true' : 'false');
            option.className = 'adc-gtax__option' + (position === active ? ' is-active' : '');
            var leaf = doc.createElement('span');
            leaf.className = 'adc-gtax__leaf';
            var matched = query && taxonomyWords(query).some(function (word) {
                return item.leafWords.some(function (entryWord) { return taxonomyWordMatch(word, entryWord); });
            });
            if (matched) {
                var mark = doc.createElement('mark');
                mark.textContent = item.leaf;
                leaf.appendChild(mark);
            } else {
                leaf.textContent = item.leaf;
            }
            var path = doc.createElement('span');
            path.className = 'adc-gtax__path';
            path.textContent = item.ancestors;
            option.setAttribute('aria-label', item.path);
            option.appendChild(leaf);
            option.appendChild(path);
            option.addEventListener('mousedown', function (event) {
                if (event.preventDefault) { event.preventDefault(); }
            });
            option.addEventListener('click', (function (position_) {
                return function () { choose(position_); };
            }(position)));
            return option;
        }

        function paint() {
            listbox.textContent = '';
            var current = index();
            if (!current) {
                listbox.hidden = true;
                if (opts.hasFailed && opts.hasFailed()) {
                    setStatus(opts.errorText || '', 'error');
                } else {
                    setStatus(opts.loadingText || '', 'muted');
                }
                return;
            }
            listbox.hidden = false;
            paintedScrollTop = scrollTop;
            matches = searchTaxonomy(current, query);
            var start = Math.max(0, Math.floor(scrollTop / rowHeight) - 10);
            var end = Math.min(matches.length, start + 28);
            if (start > 0) {
                var topSpacer = doc.createElement('li');
                topSpacer.setAttribute('role', 'presentation');
                topSpacer.setAttribute('aria-hidden', 'true');
                topSpacer.setAttribute('style', 'height:' + (start * rowHeight) + 'px;padding:0;border:0;');
                listbox.appendChild(topSpacer);
            }
            for (var i = start; i < end; i++) {
                var item = current.byId.get(matches[i]);
                if (!item) { continue; }
                listbox.appendChild(optionNode(item, i));
            }
            if (end < matches.length) {
                var bottomSpacer = doc.createElement('li');
                bottomSpacer.setAttribute('role', 'presentation');
                bottomSpacer.setAttribute('aria-hidden', 'true');
                bottomSpacer.setAttribute('style', 'height:' + ((matches.length - end) * rowHeight) + 'px;padding:0;border:0;');
                listbox.appendChild(bottomSpacer);
            }
            if (matches.length === 0) {
                setStatus(opts.emptyText || '', 'muted');
            } else {
                setStatus(opts.resultText ? opts.resultText.replace('%s', String(matches.length)) : '', 'muted');
            }
            if (active >= 0 && matches[active]) {
                search.setAttribute('aria-activedescendant', 'adc-gtax-opt-' + matches[active]);
            } else {
                search.removeAttribute('aria-activedescendant');
            }
        }

        function open(next) {
            triggerNode = next;
            var wrap = next.parentNode || host;
            if (popup.parentNode !== wrap) { wrap.appendChild(popup); }
            popup.hidden = false;
            next.setAttribute('aria-expanded', 'true');
            search.setAttribute('aria-expanded', 'true');
            query = '';
            search.value = '';
            active = -1;
            scrollTop = 0;
            listbox.scrollTop = 0;
            paint();
            // Like a native select: the current value is highlighted and scrolled into view.
            var currentPosition = next._adcValue ? matches.indexOf(String(next._adcValue)) : -1;
            if (currentPosition >= 0) {
                active = currentPosition;
                scrollTop = Math.max(0, (currentPosition - 3) * rowHeight);
                listbox.scrollTop = scrollTop;
                paint();
            }
            if (!index() && opts.ensure) { opts.ensure(); }
            if (search.focus) { search.focus(); }
        }

        function close(restore) {
            if (!triggerNode) { return; }
            var owner = triggerNode;
            triggerNode = null;
            cancelFrame();
            popup.hidden = true;
            owner.setAttribute('aria-expanded', 'false');
            search.setAttribute('aria-expanded', 'false');
            search.removeAttribute('aria-activedescendant');
            if (restore && owner.focus) { owner.focus(); }
            if (opts.onClose) { opts.onClose(); }
        }

        function choose(position) {
            var current = index();
            var item = current && matches[position] ? current.byId.get(matches[position]) : null;
            if (!item || !triggerNode) { return; }
            var owner = triggerNode;
            var onSelect = owner._adcOnSelect;
            owner._adcValue = item.id;
            owner.setAttribute('data-value', item.id);
            owner._adcDisplayValue = item.path;
            setValue(owner, item.path);
            close(false);
            if (onSelect) { onSelect(item); }
        }

        function setValue(node, text) {
            var valueNode = node._adcValueNode;
            if (!valueNode) { return; }
            valueNode.textContent = text || opts.placeholderText || '';
            valueNode.className = 'adc-gtax__value' + (text ? '' : ' is-placeholder');
        }

        function move(delta, absolute) {
            if (!matches.length) { return; }
            active = Math.max(0, Math.min(matches.length - 1, absolute ? delta : active + delta));
            scrollTop = active * rowHeight;
            listbox.scrollTop = scrollTop;
            paint();
        }

        function cancelFrame() {
            if (frame !== null && window.cancelAnimationFrame) { window.cancelAnimationFrame(frame); }
            frame = null;
        }

        /** At most one repaint per frame, and none when the list is already painted at this offset. */
        function scrollFrame() {
            frame = null;
            if (triggerNode && scrollTop !== paintedScrollTop) { paint(); }
        }

        search.addEventListener('input', function () {
            query = search.value;
            active = -1;
            scrollTop = 0;
            listbox.scrollTop = 0;
            paint();
        });
        search.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                close(true);
            } else if (event.key === 'Tab') {
                close(false);
            } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp' || event.key === 'PageDown' || event.key === 'PageUp') {
                var amount = event.key.indexOf('Page') === 0 ? 10 : 1;
                move(event.key.indexOf('Up') !== -1 ? -amount : amount);
                if (event.preventDefault) { event.preventDefault(); }
            } else if ((event.key === 'Home' || event.key === 'End') && matches.length && search.value === '') {
                move(event.key === 'Home' ? 0 : matches.length - 1, true);
                if (event.preventDefault) { event.preventDefault(); }
            } else if (event.key === 'Enter' && (active >= 0 || (query && matches.length))) {
                // Enter picks the highlighted row; after typing with nothing highlighted it takes the first result.
                // On an empty search with nothing highlighted Enter does nothing, so no value is set by accident.
                choose(active >= 0 ? active : 0);
                if (event.preventDefault) { event.preventDefault(); }
            }
        });
        search.addEventListener('blur', function () {
            window.setTimeout(function () {
                var focused = doc.activeElement;
                if (!triggerNode || (popup.contains && popup.contains(focused))) { return; }
                close(false);
            }, 0);
        });
        listbox.addEventListener('scroll', function () {
            scrollTop = listbox.scrollTop;
            if (!window.requestAnimationFrame) { scrollFrame(); return; }
            if (frame === null) { frame = window.requestAnimationFrame(scrollFrame); }
        });

        return {
            attach: function (node, valueNode, onSelect) {
                node._adcValueNode = valueNode || null;
                node._adcOnSelect = onSelect || null;
                node._adcValue = node._adcValue || '';
                node._adcDisplayValue = node._adcDisplayValue || '';
                node.setAttribute('data-value', node._adcValue);
                node.setAttribute('aria-haspopup', 'listbox');
                node.setAttribute('aria-expanded', 'false');
                node.addEventListener('click', function (event) {
                    if (event.preventDefault) { event.preventDefault(); }
                    if (triggerNode === node) { close(true); } else { open(node); }
                });
                node.addEventListener('keydown', function (event) {
                    if (event.key === 'ArrowDown' || event.key === 'Enter' || event.key === ' ') {
                        if (event.preventDefault) { event.preventDefault(); }
                        open(node);
                    } else if (event.key === 'Escape' && triggerNode === node) {
                        close(true);
                    }
                });
            },
            /** Re-paint after the taxonomy index arrived while the popup was open. */
            refresh: function () {
                if (triggerNode) { paint(); }
            },
            isOpen: function () { return !!triggerNode; },
            close: function () { close(false); },
            /** Close and take the popup out of the DOM, as a full redraw would. */
            detach: function () {
                close(false);
                if (popup.parentNode) { popup.parentNode.removeChild(popup); }
            }
        };
    }

    /** Progress polling: 3 s between list reads; a regeneration is watched for 2 min (30 s debounce plus slack). */
    var POLL_INTERVAL_MS = 3000;
    var POLL_WINDOW_MS = 120000;
    /** A run that still reports "running" after 30 min is treated as stuck; polling stops. */
    var RUNNING_CAP_MS = 1800000;
    /** A failed list read is retried after 3, 6 and 12 s; the fourth consecutive failure is final. */
    var POLL_RETRY_DELAYS_MS = [3000, 6000, 12000];

    /**
     * Progress poller for the feed list. Owns no DOM: timers, the list fetch, the "list is
     * visible" check and the render callbacks are injected, so the rules run under a fake clock.
     * It polls only while a feed reports status "running" or a regeneration was requested and
     * its last_run has not yet changed to a finished run. Every stop path clears the timer.
     */
    function createRunPoller(opts) {
        var windowMs = opts.windowMs || POLL_WINDOW_MS;
        var intervalMs = opts.intervalMs || POLL_INTERVAL_MS;
        var pending = {};
        var runningSince = 0;
        var handle = null;
        var inFlight = false;
        var lastSignature = null;
        var failures = 0; // consecutive failed reads; reset by any successful read or by stop()

        function runKey(feed) {
            var run = feed && feed.last_run;
            return run && typeof run === 'object' ? String(run.started_at || '') + '|' + String(run.status || '') : '';
        }

        function isRunning(feed) {
            return !!feed && !!feed.last_run && feed.last_run.status === 'running';
        }

        function findFeed(feeds, id) {
            for (var i = 0; i < feeds.length; i++) {
                if (String(feeds[i].id) === id) {
                    return feeds[i];
                }
            }
            return null;
        }

        /** Changes only when something the list shows changes, so idle polls do not redraw. */
        function signature(feeds) {
            return feeds.map(function (feed) {
                var run = feed.last_run || {};
                return [feed.id, run.status, run.started_at, run.examined, run.exported, run.total].join('|');
            }).join('\n');
        }

        function stop() {
            if (handle !== null) {
                opts.clearTimer(handle);
                handle = null;
            }
            pending = {};
            runningSince = 0;
            failures = 0;
        }

        function schedule() {
            if (handle !== null || inFlight) {
                return;
            }
            handle = opts.setTimer(tick, intervalMs);
        }

        function observe(feeds) {
            var now = opts.now();
            var list = Array.isArray(feeds) ? feeds : [];
            var anyRunning = list.some(isRunning);
            if (!anyRunning) {
                runningSince = 0;
            } else if (runningSince === 0) {
                runningSince = now;
            }
            Object.keys(pending).forEach(function (id) {
                var entry = pending[id];
                var feed = findFeed(list, id);
                var finished = feed !== null && runKey(feed) !== entry.baseline && !isRunning(feed);
                if (finished || now > entry.deadline) {
                    delete pending[id];
                }
            });
            var runningActive = anyRunning && now - runningSince < RUNNING_CAP_MS;
            if (runningActive || Object.keys(pending).length > 0) {
                schedule();
            } else {
                stop();
            }
        }

        function apply(feeds) {
            var sig = signature(feeds);
            if (sig !== lastSignature) {
                lastSignature = sig;
                opts.onUpdate(feeds);
            }
            observe(feeds);
        }

        function tick() {
            handle = null;
            if (!opts.isActive()) {
                stop();
                return;
            }
            inFlight = true;
            Promise.resolve()
                .then(opts.fetchList)
                .then(function (feeds) {
                    inFlight = false;
                    if (!opts.isActive()) {
                        stop();
                        return;
                    }
                    // null: a newer list request superseded this one and observes on its own.
                    if (feeds !== null) {
                        failures = 0;
                        apply(feeds);
                    }
                }, function (err) {
                    inFlight = false;
                    if (!opts.isActive()) {
                        stop();
                        return;
                    }
                    failures++;
                    if (failures > POLL_RETRY_DELAYS_MS.length) {
                        // Final failure: stop, drop pending requests, and let the caller show one notice.
                        stop();
                        if (opts.onError) {
                            opts.onError(err);
                        }
                        return;
                    }
                    // Retry after the backoff delay. Pending requests and the current view are kept.
                    handle = opts.setTimer(tick, POLL_RETRY_DELAYS_MS[failures - 1]);
                });
        }

        return {
            /** Start watching a feed after a regeneration request; the baseline is its last known run. */
            request: function (feed) {
                if (!feed || feed.id === undefined || feed.id === null) {
                    return;
                }
                pending[String(feed.id)] = { baseline: runKey(feed), deadline: opts.now() + windowMs };
                schedule();
            },
            /** Feed the poller a list that was just loaded by a non-polling request. */
            observe: function (feeds) {
                lastSignature = signature(Array.isArray(feeds) ? feeds : []);
                observe(Array.isArray(feeds) ? feeds : []);
            },
            stop: stop,
            isPolling: function () {
                return handle !== null || inFlight;
            }
        };
    }

    function mount(root) {
        var restUrl = root.getAttribute('data-rest-url') || '';
        var nonce = root.getAttribute('data-nonce') || '';
        var labels = parseLabels(root.getAttribute('data-diagnostic-labels'));
        var channels = parseChannels(root.getAttribute('data-channels')) || DEFAULT_CHANNELS;
        var categoriesUrl = root.getAttribute('data-categories-url') || '';
        var taxonomyUrls = [root.getAttribute('data-taxonomy-url') || '', root.getAttribute('data-taxonomy-fallback-url') || ''];
        var sources = parseSourceLists(root.getAttribute('data-sources'));
        var statsEnabled = root.getAttribute('data-stats-enabled') === '1';
        var statsSettingsUrl = root.getAttribute('data-stats-settings-url') || '';

        var app = {
            feeds: [],
            view: 'list',
            busy: false,
            notice: null,
            wizard: emptyWizard(channels),
            errors: [],
            focusSelector: null,
            focusTitle: false,
            preview: null,
            editingId: null,
            pendingParams: null,
            listSeq: 0,
            advancedOpen: false,
            categories: [],
            categoriesTruncated: false,
            categoryTree: [],
            categoryById: new Map(),
            categoryRender: null,
            filterTimer: null,
            taxonomyIndex: null,
            taxonomyStatus: 'idle',
            pendingRedraw: false,
            categoriesStatus: 'idle',
            categoriesErrorStatus: 0,
            categoryFilter: '',
            unmappedOnly: false,
            suggestions: {},
            rejectedSuggestions: {},
            oldCategoryValues: {},
            defaultSuggestion: '',
            oldDefaultValue: ''
        };

        function call(method, url, body) {
            return apiRequest(window.fetch.bind(window), url, method, nonce, body);
        }

        function setBusy(on) {
            app.busy = on;
            root.setAttribute('aria-busy', on ? 'true' : 'false');
        }

        function setNotice(type, text) {
            app.notice = text ? { type: type, text: text } : null;
        }

        function cancelFilter() {
            if (app.filterTimer !== null) { window.clearTimeout(app.filterTimer); app.filterTimer = null; }
        }

        function draw() {
            cancelFilter();
            root.textContent = '';
            root.appendChild(app.view === 'wizard' ? wizardView() : listView());
            if (app.focusTitle) {
                app.focusTitle = false;
                var title = root.querySelector('#adc-feeds-wizard-title');
                if (title) {
                    title.focus();
                }
            }
            if (app.focusSelector) {
                var target = root.querySelector(app.focusSelector);
                app.focusSelector = null;
                if (target) {
                    target.focus();
                }
            }
        }

        /** One list read. Each read takes a sequence number so an older response cannot overwrite a newer one. */
        function fetchFeedList() {
            var seq = ++app.listSeq;
            return call('GET', restUrl).then(function (data) {
                if (seq !== app.listSeq) {
                    return null;
                }
                return data && Array.isArray(data.items) ? data.items : [];
            });
        }

        var poller = createRunPoller({
            now: function () { return Date.now(); },
            setTimer: function (fn, ms) { return window.setTimeout(fn, ms); },
            clearTimer: function (handle) { window.clearTimeout(handle); },
            fetchList: fetchFeedList,
            // Polling runs only while the list is shown; the wizard and edit flows never see a redraw.
            isActive: function () { return app.view === 'list' && root.isConnected !== false; },
            onUpdate: function (feeds) {
                app.feeds = feeds;
                draw();
            },
            onError: function (err) {
                setNotice('error', err && err.message ? err.message : MSG_GENERIC);
                draw();
            }
        });

        /** Replace each %s in order. A function replacer keeps "$" sequences in names and paths literal. */
        function fillText(template, values) {
            var i = 0;
            return String(template).replace(/%(?:(\d+)\$)?s/g, function (match, position) {
                var value = values[position ? Number(position) - 1 : i++];
                return value === undefined || value === null ? '' : String(value);
            });
        }

        function prepareCategoryState() {
            app.suggestions = {};
            app.rejectedSuggestions = {};
            app.oldCategoryValues = {};
            app.defaultSuggestion = '';
            app.oldDefaultValue = '';
            if (!app.taxonomyIndex) { return; }
            var defaultValue = String(app.wizard.defaultCategory || '');
            if (defaultValue && (!/^\d{1,10}$/.test(defaultValue) || !app.taxonomyIndex.byId.has(defaultValue))) {
                app.oldDefaultValue = defaultValue;
                app.defaultSuggestion = legacyToId(app.taxonomyIndex, defaultValue) || '';
            }
            app.categoryTree.forEach(function (term) {
                var stored = app.wizard.categoryMap[term.id];
                if (stored && !/^\d{1,10}$/.test(String(stored))) {
                    var prior = legacyToId(app.taxonomyIndex, stored);
                    if (prior) { app.oldCategoryValues[term.id] = String(stored); app.suggestions[term.id] = prior; }
                } else if (!stored) {
                    var suggested = suggestCategory(app.taxonomyIndex, term.name, term.ancestors);
                    if (suggested) { app.suggestions[term.id] = suggested; }
                }
            });
        }

        /** WooCommerce categories load on entering the step; they never wait for the Google taxonomy. */
        function ensureCategoryData() {
            if (app.categoriesStatus !== 'idle') { return; }
            app.categoriesStatus = 'loading';
            loadCategories(categoriesUrl, nonce).then(function (items) {
                app.categories = items;
                app.categoriesTruncated = !!items.truncated;
                app.categoryTree = buildCategoryTree(items);
                app.categoryById = new Map(app.categoryTree.map(function (term) { return [term.id, term]; }));
                app.categoriesStatus = 'ready';
                prepareCategoryState();
                draw();
                scheduleTaxonomy();
            }).catch(function (error) { app.categoriesStatus = 'error'; app.categoriesErrorStatus = error && error.status ? error.status : 0; draw(); });
        }

        /** The bundled taxonomy is fetched on the first dropdown open or when the browser is idle after render. */
        function ensureTaxonomy() {
            if (app.taxonomyStatus !== 'idle') { return; }
            app.taxonomyStatus = 'loading';
            loadTaxonomy(taxonomyUrls).then(function (index) {
                app.taxonomyIndex = index;
                app.taxonomyStatus = 'ready';
                prepareCategoryState();
                if (activePicker && activePicker.isOpen()) {
                    app.pendingRedraw = true;
                    activePicker.refresh();
                } else if (app.view === 'wizard') {
                    draw();
                }
            }).catch(function () {
                app.taxonomyStatus = 'error';
                if (activePicker && activePicker.isOpen()) { activePicker.refresh(); }
            });
        }

        function scheduleTaxonomy() {
            if (app.taxonomyStatus !== 'idle') { return; }
            if (typeof window.requestIdleCallback === 'function') {
                window.requestIdleCallback(ensureTaxonomy, { timeout: 2000 });
            } else {
                window.setTimeout(ensureTaxonomy, 200);
            }
        }

        var activePicker = null;

        /** Reload the list from REST, then draw. */
        function load() {
            setBusy(true);
            var seq = ++app.listSeq;
            return call('GET', restUrl)
                .then(function (data) {
                    if (seq !== app.listSeq) {
                        return;
                    }
                    app.feeds = data && Array.isArray(data.items) ? data.items : [];
                    app.view = 'list';
                    poller.observe(app.feeds);
                })
                .catch(function (err) {
                    setNotice('error', err.message);
                })
                .then(function () {
                    setBusy(false);
                    draw();
                });
        }

        /** Run one list action (regenerate, toggle, delete), then reload the list. */
        function action(task, success) {
            setBusy(true);
            setNotice(null, null);
            return Promise.resolve()
                .then(task)
                .then(function (result) {
                    setNotice('success', typeof success === 'function' ? success(result) : success);
                }, function (err) {
                    setNotice('error', err.message || MSG_GENERIC);
                })
                .then(function () {
                    setBusy(false);
                    return load();
                });
        }

        function feedUrl(id) {
            return restUrl + '/' + encodeURIComponent(String(id));
        }

        function startWizard() {
            poller.stop();
            app.wizard = resetWizardDraft(channels);
            app.advancedOpen = false;
            app.suggestions = {};
            app.rejectedSuggestions = {};
            app.oldCategoryValues = {};
            app.categoryFilter = '';
            app.unmappedOnly = false;
            app.editingId = null;
            if (app.categoriesStatus === 'ready') { prepareCategoryState(); }
            app.pendingParams = null;
            app.preview = null;
            app.view = 'wizard';
            app.errors = [];
            app.focusTitle = true;
            setNotice(null, null);
            draw();
        }

        function startEdit(feed) {
            poller.stop();
            app.wizard = wizardFromFeed(feed, channels);
            app.advancedOpen = false;
            app.suggestions = {};
            app.rejectedSuggestions = {};
            app.oldCategoryValues = {};
            app.categoryFilter = '';
            app.unmappedOnly = false;
            if (app.categoriesStatus === 'ready') { prepareCategoryState(); }
            app.editingId = Number(feed.id);
            app.pendingParams = Array.isArray(feed.params) ? feed.params : null;
            app.preview = null;
            app.errors = [];
            app.view = 'wizard';
            app.focusTitle = true;
            setNotice(null, null);
            goToStep(1);
        }

        function loadForEdit(feed) {
            setBusy(true);
            return call('GET', feedUrl(feed.id))
                .then(function (data) {
                    completeEditLoad(data, function () { setBusy(false); }, startEdit);
                })
                .catch(function (err) {
                    setBusy(false);
                    setNotice('error', err.message || MSG_GENERIC);
                    draw();
                });
        }

        function goToStep(step) {
            app.wizard.step = step;
            app.errors = [];
            app.focusTitle = true;
            if (step === STEP_SETTINGS && app.wizard.params === null) {
                loadParams();
                return;
            }
            if (step === STEP_SETTINGS) {
                ensureSmartLabelRow(app.wizard);
            }
            draw();
        }

        function nextStep() {
            var errors = validateStep(app.wizard, app.wizard.step, channels);
            if (errors.length) {
                app.errors = errors;
                if (app.wizard.step === STEP_SETTINGS && (app.wizard.channel === 'meta' || app.wizard.channel === 'tiktok' || errors.indexOf(t('feed_ui_121')) !== -1)) {
                    app.advancedOpen = true;
                }
                draw();
                return;
            }
            goToStep(app.wizard.step + 1);
        }

        function publish() {
            var errors = validateAll(app.wizard, channels);
            if (errors.length) {
                app.errors = errors;
                app.wizard.step = firstFailingStep(app.wizard, channels) || STEP_SETTINGS;
                app.advancedOpen = app.wizard.step === STEP_SETTINGS;
                draw();
                return;
            }

            setBusy(true);
            app.errors = [];
            var payload = buildPayload(app.wizard, channels);
            var editId = app.editingId;
            var method = editId ? 'PATCH' : 'POST';
            if (editId) {
                payload = buildPatchPayload(app.wizard, channels);
            }
            call(method, editId ? feedUrl(editId) : restUrl, payload)
                .then(function (data) {
                    var url = data && data.feed ? data.feed.url : '';
                    var refreshWarning = payload.config.refresh !== 'manual' && data && data.refresh_scheduled === false ? ' ' + t('feed_ui_195') : '';
                    setNotice(refreshWarning ? 'warning' : 'success', (editId ? t('feed_ui_114') : t('feed_ui_115')) + (url ? t('feed_ui_044') + url : '') + refreshWarning);
                    app.view = 'list';
                    setBusy(false);
                    return load();
                }, function (err) {
                    setBusy(false);
                    app.errors = [err.message || MSG_GENERIC];
                    app.wizard.step = STEP_SETTINGS;
                    app.advancedOpen = true;
                    draw();
                });
        }

        // --- list view ------------------------------------------------------

        function listView() {
            var children = [
                el('div', { className: 'adc-feeds__head' }, [
                    el('h3', { className: 'adc-feeds__title', text: t('feed_ui_116') }),
                    el('button', {
                        type: 'button',
                        className: 'button button-primary',
                        disabled: app.busy,
                        text: t('feed_ui_117'),
                        on: { click: startWizard }
                    })
                ])
            ];

            if (app.notice) {
                children.push(noticeNode(app.notice));
            }

            if (app.feeds.length === 0) {
                children.push(el('div', { className: 'adc-feeds__empty' }, [
                    el('p', { className: 'adc-feeds__text', text: t('feed_ui_045') }),
                    el('p', { className: 'adc-feeds__note', text: t('feed_ui_046') })
                ]));
            } else {
                children.push(el('ul', { className: 'adc-feeds__list' }, app.feeds.map(feedCard)));
            }

            return el('div', { className: 'adc-feeds__view' }, children);
        }

        function noticeNode(notice) {
            return el('p', {
                className: 'adc-feeds__notice adc-feeds__notice--' + notice.type,
                role: notice.type === 'error' ? 'alert' : 'status',
                text: notice.text
            });
        }

        function feedCard(feed) {
            var toggleLabel = feed.status === 'active' ? t('feed_ui_047') : t('feed_ui_048');
            var nextStatus = feed.status === 'active' ? 'disabled' : 'active';

            return el('li', { className: 'adc-feeds__item' }, [
                el('div', { className: 'adc-feeds__item-head' }, [
                    el('strong', { className: 'adc-feeds__name', text: feed.name }),
                    el('span', {
                        className: 'adc-feeds__badge adc-feeds__badge--' + feed.status,
                        text: statusLabel(feed.status)
                    })
                ]),
                el('p', {
                    className: 'adc-feeds__text',
                    text: channelLabel(feed.channel, channels) + ' · ' + formatLabel(feed.format) + t('feed_ui_118') + shortDate(feed.updated_at)
                }),
                runNode(feed.last_run, labels),
                el('div', { className: 'adc-feeds__url' }, [
                    el('code', { text: feed.url }),
                    el('button', {
                        type: 'button',
                        className: 'button',
                        text: t('feed_ui_049'),
                        'aria-label': t('feed_ui_050').replace('%s', feed.name),
                        disabled: app.busy,
                        on: {
                            click: function () {
                                copyToClipboard(feed.url).then(function (ok) {
                                    setNotice(ok ? 'success' : 'error', ok ? t('feed_ui_051') : t('feed_ui_052'));
                                    draw();
                                });
                            }
                        }
                    })
                ]),
                el('div', { className: 'adc-feeds__actions' }, [
                    el('button', {
                        type: 'button',
                        className: 'button',
                        text: t('feed_ui_053'),
                        disabled: app.busy,
                        on: { click: function () { loadForEdit(feed); } }
                    }),
                    el('button', {
                        type: 'button',
                        className: 'button',
                        text: t('feed_ui_054'),
                        disabled: app.busy,
                        on: {
                            click: function () {
                                action(
                                    function () {
                                        return call('POST', feedUrl(feed.id) + '/regenerate').then(function (result) {
                                            poller.request(feed);
                                            return result;
                                        });
                                    },
                                    t('feed_ui_055')
                                );
                            }
                        }
                    }),
                    el('button', {
                        type: 'button',
                        className: 'button',
                        text: toggleLabel,
                        disabled: app.busy,
                        on: {
                            click: function () {
                                action(
                                    function () { return call('PATCH', feedUrl(feed.id), { status: nextStatus }); },
                                    t('feed_ui_056')
                                );
                            }
                        }
                    }),
                    el('button', {
                        type: 'button',
                        className: 'button button-link-delete',
                        text: t('feed_ui_057'),
                        disabled: app.busy,
                        on: {
                            click: function () {
                                if (!window.confirm(t('feed_ui_163').replace('%s', feed.name))) {
                                    return;
                                }
                                action(
                                    function () { return call('DELETE', feedUrl(feed.id)); },
                                    t('feed_ui_060')
                                );
                            }
                        }
                    })
                ])
            ]);
        }

        // --- wizard view ----------------------------------------------------

        function wizardView() {
            var w = app.wizard;
            var title = el('h3', {
                className: 'adc-feeds__title',
                id: 'adc-feeds-wizard-title',
                tabindex: '-1',
                text: (app.editingId ? t('feed_ui_061') : t('feed_ui_117')) + ' · ' + STEPS[w.step - 1]
            });

            var stepper = el('ol', { className: 'adc-feeds__steps' }, STEPS.map(function (label, i) {
                var n = i + 1;
                return el('li', {
                    className: 'adc-feeds__step' + (n === w.step ? ' is-current' : '') + (n < w.step ? ' is-done' : '')
                }, [el('button', {
                    type: 'button',
                    className: 'adc-feeds__step-button',
                    'aria-current': n === w.step ? 'step' : null,
                    disabled: app.busy,
                    text: n + '. ' + label,
                    on: { click: function () { goToStep(n); } }
                })]);
            }));

            var children = [
                el('div', { className: 'adc-feeds__head' }, [title]),
                stepper
            ];

            if (app.errors.length) {
                children.push(el('ul', { className: 'adc-feeds__errors', role: 'alert' }, app.errors.map(function (message) {
                    return el('li', { text: message });
                })));
            }

            children.push(el('div', { className: 'adc-feeds__step-body' }, [stepBody(w.step)]));
            children.push(wizardNav(w.step));

            return el('div', { className: 'adc-feeds__view adc-feeds__wizard' }, children);
        }

        function wizardNav(step) {
            var buttons = [];
            if (step > 1) {
                buttons.push(el('button', {
                    type: 'button',
                    className: 'button',
                    text: t('feed_ui_062'),
                    disabled: app.busy,
                    on: { click: function () { goToStep(step - 1); } }
                }));
            }
            buttons.push(el('button', {
                type: 'button',
                className: 'button',
                text: t('feed_ui_063'),
                disabled: app.busy,
                on: { click: function () { app.view = 'list'; app.errors = []; load(); } }
            }));
            if (step < STEPS.length) {
                buttons.push(el('button', {
                    type: 'button',
                    className: 'button button-primary',
                    text: t('feed_ui_064'),
                    disabled: app.busy,
                    on: { click: nextStep }
                }));
            } else {
                buttons.push(el('button', {
                    type: 'button',
                    className: 'button button-primary',
                    text: app.busy ? t('feed_ui_065') : (app.editingId ? t('feed_ui_066') : t('feed_ui_067')),
                    disabled: app.busy,
                    on: { click: publish }
                }));
            }
            return el('div', { className: 'adc-feeds__actions' }, buttons);
        }

        function stepBody(step) {
            // The shared taxonomy picker exists only while the category step is rendered.
            activePicker = null;
            if (step === 1) {
                var children = [
                    el('fieldset', { className: 'adc-feeds__fieldset' }, [
                        el('legend', { text: t('feed_ui_002') }),
                        el('div', { className: 'adc-feeds__options' }, channels.map(channelOption))
                    ])
                ];
                var chosen = channelById(channels, app.wizard.channel);
                if (chosen && chosen.available && chosen.formats.length) {
                    children.push(el('fieldset', { className: 'adc-feeds__fieldset' }, [
                        el('legend', { text: t('feed_ui_068') }),
                        el('div', { className: 'adc-feeds__options' }, chosen.formats.map(function (format) {
                            return radio('adc-feeds-format', format, formatLabel(format), app.wizard.format === format, function () {
                                app.wizard.format = format;
                            }, !!app.editingId);
                        }))
                    ]));
                }
                children.push(textField(t('feed_ui_126'), 'name', app.wizard.name, { maxlength: '120', required: true }));
                return el('div', { className: 'adc-feeds__fields' }, children);
            }

            if (step === 2) {
                var filtered = app.wizard.scope === 'filtered';
                var smart = app.wizard.scope === 'smart';
                var productFields = [
                    el('fieldset', { className: 'adc-feeds__fieldset' }, [
                        el('legend', { text: t('feed_ui_125') }),
                        radio('adc-feeds-scope', 'all', t('feed_ui_127'), app.wizard.scope === 'all', function () {
                            app.wizard.scope = 'all';
                            draw();
                        }),
                        radio('adc-feeds-scope', 'filtered', t('feed_ui_128'), filtered, function () {
                            app.wizard.scope = 'filtered';
                            draw();
                        }),
                        radio('adc-feeds-scope', 'smart', t('feed_ui_164'), smart, function () {
                            app.wizard.scope = 'smart';
                            draw();
                        })
                    ])
                ];
                if (filtered || smart) {
                    productFields.push(textField(t('feed_ui_069'), 'categories', app.wizard.categories, {
                        placeholder: t('feed_ui_129'),
                        onInput: function (value) { app.wizard.categories = value; }
                    }));
                    if (smart) {
                        productFields.push(el('p', { className: 'adc-feeds__note', text: t('feed_ui_194') }));
                    }
                }
                if (smart) {
                    productFields.push(smartRuleFields());
                    if (!statsEnabled) {
                        productFields.push(el('p', { className: 'adc-feeds__notice adc-feeds__notice--warning', role: 'status' }, [
                            document.createTextNode(t('feed_ui_165') + ' '),
                            el('a', { href: statsSettingsUrl, text: t('feed_ui_166') })
                        ]));
                    }
                }
                productFields.push(selectField(t('feed_ui_167'), 'refresh', app.wizard.refresh, [
                    { id: 'manual', label: t('feed_ui_170') },
                    { id: 'hourly', label: t('feed_ui_171') },
                    { id: 'daily', label: t('feed_ui_172') },
                    { id: 'weekly', label: t('feed_ui_173') }
                ]));
                productFields.push(checkbox(t('feed_ui_070'), app.wizard.inStock, function (checked) {
                    app.wizard.inStock = checked;
                }));
                productFields.push(checkbox(t('feed_ui_130'), app.wizard.excludeInvalid, function (checked) {
                    app.wizard.excludeInvalid = checked;
                }));
                productFields.push(el('fieldset', { className: 'adc-feeds__fieldset adc-feeds__variants' }, [
                    el('legend', { text: t('feed_ui_247') }),
                    checkbox(t('feed_ui_248'), app.wizard.parentOnly, function (checked) {
                        app.wizard.parentOnly = checked;
                        draw();
                    }),
                    app.wizard.parentOnly ? selectField(t('feed_ui_249'), 'parentPrice', app.wizard.parentPrice, [
                        { id: 'min', label: t('feed_ui_250') },
                        { id: 'max', label: t('feed_ui_251') }
                    ]) : null,
                    app.wizard.parentOnly ? el('p', { className: 'adc-feeds__note', text: t('feed_ui_252') }) : null
                ]));
                return el('div', { className: 'adc-feeds__fields' }, productFields);
            }

            if (step === STEP_CATEGORIES) {
                ensureCategoryData();
                return categoryFields();
            }

            if (step === STEP_SETTINGS) {
                return settingsBody();
            }

            return summary();
        }

        function smartRuleFields() {
            var metricChoices = [
                { id: 'purchases', label: t('feed_ui_174') },
                { id: 'views', label: t('feed_ui_175') },
                { id: 'add_to_cart', label: t('feed_ui_176') },
                { id: 'begin_checkout', label: t('feed_ui_177') }
            ];
            var fields = [
                selectField(t('feed_ui_178'), 'smartMode', app.wizard.smartMode, [
                    { id: 'top_n', label: t('feed_ui_179') },
                    { id: 'min_value', label: t('feed_ui_180') },
                    { id: 'low_conversion', label: t('feed_ui_181') }
                ]),
                selectField(t('feed_ui_182'), 'smartMetric', app.wizard.smartMetric, metricChoices),
                selectField(t('feed_ui_183'), 'smartDays', String(app.wizard.smartDays), [7, 14, 30, 90].map(function (days) { return { id: String(days), label: String(days) + ' ' + t('feed_ui_184') }; }))
            ];
            fields.push(textField(t('feed_ui_185'), 'smartLimit', String(app.wizard.smartLimit), { inputmode: 'numeric' }));
            if (app.wizard.smartMode === 'min_value') {
                fields.push(textField(t('feed_ui_186'), 'smartThreshold', String(app.wizard.smartThreshold), { inputmode: 'numeric' }));
            } else if (app.wizard.smartMode === 'low_conversion') {
                fields.push(textField(t('feed_ui_196'), 'smartConversion', String(app.wizard.smartConversion), { inputmode: 'numeric', min: '0', max: '100' }));
            }
            fields.push(el('div', { className: 'adc-feeds__actions adc-feeds__presets' }, [
                presetButton('purchases', 'top_n', 30, 50, t('feed_ui_187')),
                presetButton('views', 'top_n', 14, 50, t('feed_ui_188')),
                presetButton('views', 'low_conversion', 30, 50, t('feed_ui_189')),
                presetButton('add_to_cart', 'top_n', 30, 50, t('feed_ui_190'))
            ]));
            fields.push(el('p', { className: 'adc-feeds__note', text: t('feed_ui_191') }));
            return el('fieldset', { className: 'adc-feeds__fieldset' }, [el('legend', { text: t('feed_ui_192') })].concat(fields));
        }

        function presetButton(metric, mode, days, limit, label) {
            return el('button', { type: 'button', className: 'button', text: label, disabled: app.busy, on: { click: function () {
                app.wizard.smartMetric = metric;
                app.wizard.smartMode = mode;
                app.wizard.smartDays = days;
                app.wizard.smartLimit = limit;
                draw();
            } } });
        }

        /** Step 3 depends on the destination: Google shipping, or Meta/TikTok catalogue defaults. */
        function channelSettings() {
            var w = app.wizard;
            var fields = [];
            if (w.channel === 'google') {
                fields.push(
                    el('h4', { className: 'adc-feeds__subtitle', text: t('feed_ui_215') }),
                    textField(t('feed_ui_071'), 'country', w.country, { maxlength: '2', placeholder: 'RO' }),
                    textField(t('feed_ui_072'), 'price', w.price, { inputmode: 'decimal', help: t('feed_ui_073') }),
                    textField(t('feed_ui_131'), 'service', w.service, { maxlength: '100' }),
                    selectField(t('feed_ui_074'), 'condition', w.condition, CONDITIONS)
                );
            } else if (w.channel === 'meta' || w.channel === 'tiktok') {
                fields.push(selectField(t('feed_ui_074'), 'condition', w.condition, CONDITIONS));
            }
            return el('div', { className: 'adc-feeds__fields' }, fields);
        }

        function channelAdvancedSettings() {
            var w = app.wizard;
            var fields = [];
            if (w.channel === 'meta' || w.channel === 'tiktok') {
                fields.push(textField(t('feed_ui_075'), 'brand', w.brand, { maxlength: String(BRAND_MAX), help: t('feed_ui_076') }));
            }
            if (w.channel === 'meta') {
                fields.push(textField(t('feed_ui_132'), 'labels', w.labels, { placeholder: t('feed_ui_133'), help: t('feed_ui_077') }));
            }
            if (w.format === 'csv' && (w.channel === 'meta' || w.channel === 'tiktok')) {
                fields.push(checkbox(t('feed_ui_134'), w.csvExcelSafe, function (checked) { app.wizard.csvExcelSafe = checked; }));
            }
            return fields;
        }

        // --- parameter table ------------------------------------------------

        function fieldByKey(key) {
            return app.wizard.fields.filter(function (f) { return f.key === key; })[0];
        }

        function helpFor(key) {
            var field = fieldByKey(key);
            return field && field.help ? field.help : '';
        }

        /** Registry for the chosen destination and the server defaults; then the table is built. */
        function loadParams() {
            setBusy(true);
            app.errors = [];
            return call('GET', restUrl + '/fields?channel=' + encodeURIComponent(app.wizard.channel))
                .then(function (data) {
                    var items = data && Array.isArray(data.items) ? data.items : [];
                    sources = mergeSourceLists(sources, data);
                    app.wizard.fields = items;
                    app.wizard.defaultParams = initialParams(data && Array.isArray(data.defaults) ? data.defaults : [], items);
                    app.wizard.params = app.pendingParams
                        ? initialParams(app.pendingParams, items)
                        : app.wizard.defaultParams.map(function (row) { return JSON.parse(JSON.stringify(row)); });
                    ensureSmartLabelRow(app.wizard);
                    app.pendingParams = null;
                }, function (err) {
                    app.wizard.step = STEP_CATEGORIES;
                    app.errors = [err.message || MSG_GENERIC];
                })
                .then(function () {
                    setBusy(false);
                    draw();
                });
        }

        function sourceValueNode(row, index) {
            var type = row.source.type;
            if (type === 'category_map') {
                return el('p', { className: 'adc-feeds__note', text: t('feed_ui_078') });
            }
            var choices = sourceChoices(type, sources);
            if (choices) {
                return el('select', {
                    'aria-label': t('feed_ui_135'),
                    name: 'param-value-' + index,
                    disabled: app.busy,
                    on: { change: function (event) { row.source.value = event.target.value; } }
                }, [el('option', { value: '', text: t('feed_ui_136') })].concat(choices.map(function (c) {
                    return el('option', { value: c.value, selected: c.value === row.source.value, text: c.label });
                })));
            }
            return el('input', {
                type: 'text',
                'aria-label': t('feed_ui_135'),
                name: 'param-value-' + index,
                value: row.source.value,
                maxlength: '300',
                disabled: app.busy,
                on: { input: function (event) { row.source.value = event.target.value; } }
            });
        }

        function transformsNode(row) {
            var items = row.transforms.map(function (transform, i) {
                return el('li', { className: 'adc-feeds__run-line' }, [
                    el('span', { text: transformLabel(transform) }),
                    el('button', {
                        type: 'button',
                        className: 'button',
                        text: t('feed_ui_057'),
                        'aria-label': t('feed_ui_079').replace('%s', transformLabel(transform)),
                        disabled: app.busy,
                        on: { click: function () { row.transforms.splice(i, 1); draw(); } }
                    })
                ]);
            });
            var opSelect = el('select', { 'aria-label': t('feed_ui_080'), disabled: app.busy },
                TRANSFORM_OPS.map(function (op) { return el('option', { value: op.id, text: op.label }); }));
            var argInput = el('input', { type: 'text', 'aria-label': t('feed_ui_137'), maxlength: '200', disabled: app.busy });
            return el('div', { className: 'adc-feeds__transforms' }, [
                el('ul', { className: 'adc-feeds__run-list' }, items),
                el('div', { className: 'adc-feeds__inline' }, [
                    opSelect,
                    argInput,
                    el('button', {
                        type: 'button',
                        className: 'button',
                        text: t('feed_ui_081'),
                        disabled: app.busy,
                        on: { click: function () { row.transforms.push({ op: opSelect.value, arg: argInput.value }); draw(); } }
                    })
                ])
            ]);
        }

        function paramRow(row, index) {
            var rows = app.wizard.params;
            var field = fieldByKey(row.field);
            var required = !!(field && field.required);

            var fieldCell;
            if (required) {
                fieldCell = el('div', null, [
                    el('strong', { text: field.label }),
                    el('span', { className: 'adc-feeds__badge adc-feeds__badge--ok', text: t('feed_ui_138') }),
                    el('p', { className: 'adc-feeds__note', text: field.help || '' })
                ]);
            } else {
                var options = fieldOptions(app.wizard.fields, rows, row.field).map(function (o) {
                    return el('option', { value: o.key, selected: o.key === row.field, disabled: o.disabled, text: o.label });
                });
                fieldCell = el('div', null, [
                    el('select', {
                        'aria-label': t('feed_ui_139'),
                        disabled: app.busy,
                        on: {
                            change: function (event) {
                                var next = fieldByKey(event.target.value);
                                row.field = event.target.value;
                                row.source = next && next.default_source ? cloneSource(next.default_source) : { type: 'native', value: '' };
                                row.transforms = [];
                                draw();
                            }
                        }
                    }, options),
                    el('p', { className: 'adc-feeds__note', text: helpFor(row.field) })
                ]);
            }

            var sourceCell = el('div', { className: 'adc-feeds__inline' }, [
                el('select', {
                    'aria-label': t('feed_ui_082'),
                    disabled: app.busy,
                    on: { change: function (event) { row.source = { type: event.target.value, value: '' }; draw(); } }
                }, SOURCE_TYPES.map(function (t) {
                    return el('option', { value: t.id, selected: t.id === row.source.type, text: t.label });
                })),
                sourceValueNode(row, index)
            ]);

            var deleteCell = required ? el('span', { text: '' }) : el('button', {
                type: 'button',
                className: 'button button-link-delete',
                text: t('feed_ui_057'),
                disabled: app.busy,
                on: { click: function () { rows.splice(index, 1); draw(); } }
            });

            return el('tr', null, [
                el('td', { 'data-label': t('feed_ui_139') }, [fieldCell]),
                el('td', { 'data-label': t('feed_ui_083') }, [sourceCell]),
                el('td', { 'data-label': t('feed_ui_084') }, [transformsNode(row)]),
                el('td', { 'data-label': t('feed_ui_104') }, [el('input', {
                    type: 'checkbox',
                    'aria-label': t('feed_ui_104'),
                    checked: row.enabled,
                    disabled: required || app.busy,
                    on: { change: function (event) { row.enabled = event.target.checked; } }
                })]),
                el('td', { 'data-label': t('feed_ui_057') }, [deleteCell])
            ]);
        }

        function addParamControl() {
            var rows = app.wizard.params;
            var options = fieldOptions(app.wizard.fields, rows, null).filter(function (o) { return !o.disabled && !o.required; });
            if (options.length === 0) {
                return el('p', { className: 'adc-feeds__note', text: t('feed_ui_085') });
            }
            var help = el('p', { className: 'adc-feeds__note', text: helpFor(options[0].key) });
            var select = el('select', {
                'aria-label': t('feed_ui_141'),
                disabled: app.busy,
                on: { change: function (event) { help.textContent = helpFor(event.target.value); } }
            }, options.map(function (o) { return el('option', { value: o.key, text: o.label }); }));
            return el('div', { className: 'adc-feeds__add' }, [
                el('div', { className: 'adc-feeds__inline' }, [
                    select,
                    el('button', {
                        type: 'button',
                        className: 'button',
                        text: t('feed_ui_086'),
                        disabled: app.busy,
                        on: {
                            click: function () {
                                var next = fieldByKey(select.value);
                                if (next) {
                                    rows.push(newRow(next));
                                    draw();
                                }
                            }
                        }
                    })
                ]),
                help
            ]);
        }

        function paramsTable() {
            var head = el('thead', null, [el('tr', null, [t('feed_ui_139'), t('feed_ui_083'), t('feed_ui_084'), t('feed_ui_104'), t('feed_ui_057')].map(function (t) {
                return el('th', { scope: 'col', text: t });
            }))]);
            var body = el('tbody', null, app.wizard.params.map(paramRow));
            return el('div', { className: 'adc-feeds__stack' }, [
                el('div', { className: 'adc-feeds__ptable-wrap' }, [el('table', { className: 'adc-feeds__ptable' }, [head, body])]),
                addParamControl()
            ]);
        }

        function runPreview() {
            ensureSmartLabelRow(app.wizard);
            var payload = buildPayload(app.wizard, channels);
            setBusy(true);
            app.preview = null;
            call('POST', restUrl + '/preview', {
                channel: payload.channel,
                format: payload.format,
                config: payload.config,
                params: payload.params || [],
                n: 5
            }).then(function (data) {
                app.preview = { rows: data && Array.isArray(data.rows) ? data.rows : [], selection: data && Array.isArray(data.selection) ? data.selection : [], warnings: data && Array.isArray(data.warnings) ? data.warnings : [] };
            }, function (err) {
                app.preview = { error: err.message || MSG_GENERIC, errors: err.errors || [] };
            }).then(function () {
                setBusy(false);
                draw();
            });
        }

        function previewNode() {
            var p = app.preview;
            if (!p) {
                return null;
            }
            if (p.error) {
                return el('div', { className: 'adc-feeds__stack' }, [
                    noticeNode({ type: 'error', text: p.error }),
                    p.errors.length ? el('ul', { className: 'adc-feeds__errors' }, diagnosticRows(p.errors.map(function (code) {
                        return { code: code, count: 1 };
                    }), labels).map(function (row) { return el('li', { text: row.label }); })) : null
                ]);
            }
            if (p.rows.length === 0) {
                var emptyChildren = [el('p', { className: 'adc-feeds__note', text: t('feed_ui_087') })];
                var emptyWarnings = diagnosticRows(p.warnings, labels);
                if (emptyWarnings.length) {
                    emptyChildren.push(messageList('warning', t('feed_ui_108'), emptyWarnings, 0));
                }
                return el('div', { className: 'adc-feeds__stack' }, emptyChildren);
            }
            var keys = [];
            p.rows.forEach(function (row) {
                Object.keys(row).forEach(function (k) { if (keys.indexOf(k) === -1) { keys.push(k); } });
            });
            var hasSelection = Array.isArray(p.selection) && p.selection.length > 0;
            var headers = keys.map(function (k) { return el('th', { scope: 'col', text: k }); });
            if (hasSelection) {
                headers.push(el('th', { scope: 'col', text: t('feed_ui_193') }));
            }
            var table = el('table', { className: 'adc-feeds__ptable adc-feeds__preview' }, [
                el('thead', null, [el('tr', null, headers)]),
                el('tbody', null, p.rows.map(function (row, index) {
                    var cells = keys.map(function (k) {
                        return el('td', { 'data-label': k, text: row[k] === undefined ? '' : String(row[k]) });
                    });
                    if (hasSelection) {
                        var selected = p.selection[index] || {};
                        var metricText = selected.metric ? ({ views: t('feed_ui_175'), purchases: t('feed_ui_174'), add_to_cart: t('feed_ui_176'), begin_checkout: t('feed_ui_177') }[selected.metric] || selected.metric) : '';
                        cells.push(el('td', { 'data-label': t('feed_ui_193'), text: metricText ? metricText + ': ' + selected.value : '' }));
                    }
                    return el('tr', null, cells);
                }))
            ]);
            var children = [el('div', { className: 'adc-feeds__ptable-wrap' }, [table])];
            var warnings = diagnosticRows(p.warnings, labels);
            if (warnings.length) {
                children.push(messageList('warning', t('feed_ui_108'), warnings, 0));
            }
            return el('div', { className: 'adc-feeds__stack' }, children);
        }

        /** Step 4 keeps routine choices visible and moves technical controls into a closed disclosure. */
        function settingsBody() {
            var parts = [
                channelSettings()
            ];
            var params = app.wizard.params;
            var defaults = app.wizard.defaultParams || [];
            var changed = Array.isArray(params) ? params.filter(function (row, i) {
                return JSON.stringify(normalizeParams([row])) !== JSON.stringify(normalizeParams([defaults[i] || {}]));
            }).length : 0;
            var advancedLabel = changed ? fillText(t('feed_ui_237'), [String(changed)]) : t('feed_ui_236');
            var advancedChildren = channelAdvancedSettings();
            if (!Array.isArray(params)) {
                advancedChildren.push(el('p', { className: 'adc-feeds__status', text: t('feed_ui_088') }));
            } else {
                advancedChildren.push(el('p', { className: 'adc-feeds__note', text: t('feed_ui_089') }));
                advancedChildren.push(paramsTable());
                advancedChildren.push(el('div', { className: 'adc-feeds__inline' }, [
                    el('button', { type: 'button', className: 'button', text: t('feed_ui_238'), disabled: app.busy, on: { click: resetParams } }, [])
                ]));
                advancedChildren.push(el('div', { className: 'adc-feeds__inline' }, [
                    el('button', { type: 'button', className: 'button', text: app.busy ? t('feed_ui_090') : t('feed_ui_091'), disabled: app.busy, on: { click: runPreview } })
                ]));
                var preview = previewNode();
                if (preview) { advancedChildren.push(preview); }
            }
            parts.push(el('details', { className: 'adc-feeds-advanced', open: app.advancedOpen ? true : null, on: { toggle: function (event) { app.advancedOpen = !!event.target.open; } } }, [
                el('summary', { className: 'adc-feeds-advanced__summary', text: advancedLabel }),
                el('div', { className: 'adc-feeds__stack' }, advancedChildren)
            ]));
            return el('div', { className: 'adc-feeds__stack' }, parts);
        }

        function resetParams() {
            if (!window.confirm(t('feed_ui_239'))) { return; }
            app.wizard.params = (app.wizard.defaultParams || []).map(function (row) { return JSON.parse(JSON.stringify(row)); });
            draw();
        }

        function clearButton(onSelect) {
            return el('button', {
                type: 'button', className: 'adc-gtax__clear', text: '×',
                'aria-label': t('feed_ui_230'), title: t('feed_ui_230'),
                on: { click: function () { onSelect(null); } }
            });
        }

        /** Select-style trigger (never a text input) plus a clear button; the popup is shared. */
        function comboField(labelText, id, labelId, value, selectedId, onSelect, picker) {
            var wrap = el('div', { className: 'adc-gtax' });
            var valueNode = el('span', { id: id + '-value', className: 'adc-gtax__value' + (value ? '' : ' is-placeholder'), text: value || t('feed_ui_223') });
            var trigger = el('button', {
                type: 'button', id: id, className: 'adc-gtax__trigger',
                'aria-labelledby': labelId + ' ' + id + '-value', 'aria-controls': 'adc-gtax-listbox'
            }, [valueNode, el('span', { className: 'adc-gtax__chevron', 'aria-hidden': 'true' })]);
            trigger._adcValue = selectedId || '';
            trigger._adcDisplayValue = value || '';
            picker.attach(trigger, valueNode, onSelect);
            wrap.appendChild(trigger);
            if (value || selectedId) {
                wrap.appendChild(clearButton(onSelect));
            }
            return { control: wrap, trigger: trigger, valueNode: valueNode };
        }

        /** Single-line status text; the full sentence is the tooltip and stays the readable name. */
        function stateText(text) {
            return el('span', { className: 'adc-feeds-cat__state-text', title: text, text: text });
        }

        /** One row per store term, with a shared taxonomy index and explicitly accepted suggestions. */
        function categoryFields() {
            var w = app.wizard;
            if (app.categoriesStatus === 'loading' || app.categoriesStatus === 'idle') {
                return el('section', { className: 'adc-feeds-cat', 'aria-labelledby': 'adc-feeds-wizard-title' }, [
                    el('p', { className: 'adc-feeds__status', text: t('feed_ui_259') })
                ]);
            }
            if (app.categoriesStatus === 'error') {
                return el('section', { className: 'adc-feeds-cat', role: 'alert' }, [el('p', { className: 'adc-feeds__notice adc-feeds__notice--error', text: app.categoriesErrorStatus === 401 || app.categoriesErrorStatus === 403 ? MSG_EXPIRED : t('feed_ui_233') })]);
            }
            var mapped = effectiveMapping(app.categoryTree, w.categoryMap, w.defaultCategory);
            var counts = mappingCounts(app.categoryTree, w.categoryMap, w.defaultCategory);
            var tax = app.taxonomyIndex;
            var hasTax = function (id) { return !!tax && tax.byId.has(id); };
            var pathOf = function (id) { return hasTax(id) ? tax.byId.get(id).path : ''; };
            var sharedPicker = createTaxonomySelect(root, {
                getIndex: function () { return app.taxonomyIndex; },
                hasFailed: function () { return app.taxonomyStatus === 'error'; },
                ensure: ensureTaxonomy,
                onClose: function () { if (app.pendingRedraw) { app.pendingRedraw = false; draw(); } },
                searchText: t('feed_ui_242'),
                placeholderText: t('feed_ui_223'),
                loadingText: t('feed_ui_243'),
                errorText: t('feed_ui_233'),
                emptyText: t('feed_ui_232'),
                resultText: t('feed_ui_231')
            });
            activePicker = sharedPicker;
            var defaultNumeric = /^\d{1,10}$/.test(String(w.defaultCategory));
            var defaultId = app.defaultSuggestion || (defaultNumeric ? String(w.defaultCategory) : '');
            var defaultLabelId = 'adc-feeds-defaultCategory-label';
            var defaultCombo = comboField(t('feed_ui_219'), 'adc-feeds-defaultCategory', defaultLabelId,
                pathOf(defaultId) || (w.defaultCategory ? String(w.defaultCategory) : ''),
                defaultId, function (item) {
                    w.defaultCategory = item ? item.id : '';
                    app.defaultSuggestion = '';
                    app.oldDefaultValue = '';
                    draw();
                }, sharedPicker);
            var toolbarSearch = el('input', {
                type: 'search', className: 'regular-text', value: app.categoryFilter, placeholder: t('feed_ui_221'), 'aria-label': t('feed_ui_221'),
                on: { input: function (event) {
                    app.categoryFilter = event.target.value;
                    cancelFilter();
                    app.filterTimer = window.setTimeout(function () { app.filterTimer = null; applyCategoryFilter(); }, FILTER_DEBOUNCE_MS);
                } }
            });
            var onlyUnmapped = el('input', { type: 'checkbox', checked: app.unmappedOnly, on: { change: function (event) { app.unmappedOnly = event.target.checked; applyCategoryFilter(); } } });
            var list = el('div', { className: 'adc-feeds-cat__list' }, [
                el('div', { className: 'adc-feeds-cat__head', 'aria-hidden': 'true' }, [
                    el('span', { text: t('feed_ui_244') }), el('span', { text: t('feed_ui_245') }), el('span', { text: t('feed_ui_246') })
                ])
            ]);
            var rowRecords = [];
            var recordsById = new Map();
            var render = {};
            app.categoryRender = render;

            /** Everything a row shows that a selection can change; `key` tells whether it did. */
            function rowView(term) {
                var key = term.id;
                var status = mapped[key] || { value: '', state: 'none' };
                var own = w.categoryMap[key] !== undefined ? String(w.categoryMap[key]) : '';
                if (own && /^\d{1,10}$/.test(own) && !hasTax(own) && app.taxonomyStatus === 'ready') { status = { value: own, state: 'legacy' }; }
                var suggestedId = app.suggestions[key] || '';
                var displayId = own && /^\d{1,10}$/.test(own) ? own : (!own || app.oldCategoryValues[key] ? suggestedId : '');
                var display = pathOf(displayId) || (displayId && !hasTax(displayId) ? displayId : own);
                return { status: status, own: own, suggestedId: suggestedId, displayId: displayId, display: display,
                    key: JSON.stringify([status.state, status.from || '', own, suggestedId]) };
            }

            function rowClassName(term, view) {
                var rowClass = 'adc-feeds-cat__row adc-feeds-cat__row--depth-' + Math.min(4, term.depth + 1);
                if (view.status.state === 'inherited') { rowClass += ' adc-feeds-cat__row--inherited'; }
                if (view.suggestedId) { rowClass += ' adc-feeds-cat__row--suggested'; }
                if (view.status.state === 'none' || view.status.state === 'default') { rowClass += ' adc-feeds-cat__row--unmapped'; }
                return rowClass;
            }

            function rowStateNodes(key, view) {
                var status = view.status;
                var suggestedId = view.suggestedId;
                var stateNodes = [];
                if (suggestedId) {
                    stateNodes.push(el('span', { className: 'adc-feeds-cat__badge', text: t('feed_ui_224') }));
                    stateNodes.push(el('button', { type: 'button', className: 'button', text: t('feed_ui_225'), on: { click: function () { w.categoryMap[key] = suggestedId; delete app.suggestions[key]; delete app.oldCategoryValues[key]; updateRows(key); } } }));
                    if (app.oldCategoryValues[key]) { stateNodes.push(stateText(fillText(t('feed_ui_234'), [app.oldCategoryValues[key]]))); }
                } else if (status.state === 'inherited') {
                    var from = app.categoryById.get(status.from);
                    stateNodes.push(stateText(fillText(t('feed_ui_227'), [from ? from.name : ''])));
                } else if (status.state === 'none' || status.state === 'default') {
                    stateNodes.push(stateText(w.defaultCategory ? t('feed_ui_228') : t('feed_ui_229')));
                } else if (status.state === 'legacy') {
                    stateNodes.push(stateText(fillText(t('feed_ui_234'), [view.own])));
                }
                return stateNodes;
            }

            function selectRow(key, item) {
                if (item) { w.categoryMap[key] = item.id; delete app.suggestions[key]; delete app.oldCategoryValues[key]; delete app.rejectedSuggestions[key]; }
                else { delete w.categoryMap[key]; delete app.suggestions[key]; delete app.oldCategoryValues[key]; app.rejectedSuggestions[key] = true; }
                updateRows(key);
            }

            /** Update one row, the rows that inherit from it and the totals, without rebuilding the step. */
            function updateRows(changedKey) {
                sharedPicker.detach();
                // A redraw (possibly the one deferred until close) replaced these rows: draw the new state.
                if (app.categoryRender !== render) { draw(); return; }
                mapped = effectiveMapping(app.categoryTree, w.categoryMap, w.defaultCategory);
                rowRecords.forEach(function (record) {
                    var key = record.term.id;
                    var view = rowView(record.term);
                    var touched = key === changedKey;
                    if (!touched && view.key === record.viewKey) { return; }
                    record.viewKey = view.key;
                    record.status = view.status;
                    record.node.className = rowClassName(record.term, view);
                    record.stateCell.textContent = '';
                    rowStateNodes(key, view).forEach(function (node) { record.stateCell.appendChild(node); });
                    if (touched) { updateControl(record, view); }
                });
                summaryNode.textContent = summaryText();
                cancelFilter();
                applyCategoryFilter();
            }

            /** Same trigger node; only its value and the clear button follow the new selection. */
            function updateControl(record, view) {
                var combo = record.combo;
                var key = record.term.id;
                combo.trigger._adcValue = view.displayId;
                combo.trigger._adcDisplayValue = view.display;
                combo.trigger.setAttribute('data-value', view.displayId);
                combo.valueNode.textContent = view.display || t('feed_ui_223');
                combo.valueNode.className = 'adc-gtax__value' + (view.display ? '' : ' is-placeholder');
                Array.prototype.slice.call(combo.control.children).forEach(function (child) {
                    if (child !== combo.trigger) { combo.control.removeChild(child); }
                });
                if (view.display || view.displayId) {
                    combo.control.appendChild(clearButton(function (item) { selectRow(key, item); }));
                }
            }

            function summaryText() {
                var totals = mappingCounts(app.categoryTree, w.categoryMap, w.defaultCategory);
                return fillText(t('feed_ui_218'), [String(totals.own), String(totals.inherited), String(totals.unmapped)]);
            }

            app.categoryTree.forEach(function (term) {
                var key = term.id;
                var view = rowView(term);
                var ancestors = term.ancestors.length ? el('span', { className: 'adc-feeds-cat__ancestors', text: term.ancestors.join(' › ') + ' ›' }) : null;
                var labelId = 'adc-feeds-cat-label-' + key;
                var combo = comboField('', 'adc-feeds-cat-input-' + key, labelId, view.display, view.displayId, function (item) { selectRow(key, item); }, sharedPicker);
                var labelParts = [];
                if (ancestors) { labelParts.push(ancestors); }
                labelParts.push(el('span', { text: term.name }));
                labelParts.push(el('span', { className: 'adc-feeds-cat__count', text: fillText(t('feed_ui_240'), [String(term.count)]) }));
                var stateCell = el('div', { className: 'adc-feeds-cat__state' }, rowStateNodes(key, view));
                var row = el('div', { className: rowClassName(term, view), 'data-category-id': key }, [
                    el('div', { className: 'adc-feeds-cat__label', id: labelId, title: term.ancestors.concat([term.name]).join(' › ') }, labelParts),
                    el('div', { className: 'adc-feeds-cat__control' }, [combo.control]),
                    stateCell
                ]);
                var record = { node: row, term: term, combo: combo, stateCell: stateCell, status: view.status, viewKey: view.key, label: taxonomyFold(term.ancestors.join(' ') + ' ' + term.name) };
                rowRecords.push(record);
                recordsById.set(key, record);
                list.appendChild(row);
            });
            var acceptAll = null;
            /** Show matching rows with their ancestors; one pass also counts the visible suggestions. */
            function applyCategoryFilter() {
                var query = taxonomyFold(app.categoryFilter);
                var visibleIds = new Set();
                rowRecords.forEach(function (record) {
                    var queryMatch = !query || record.label.indexOf(query) !== -1;
                    var unmapped = record.status.state === 'none' || record.status.state === 'default';
                    if (!queryMatch || (app.unmappedOnly && !unmapped)) { return; }
                    var current = record;
                    while (current && !visibleIds.has(current.term.id)) {
                        visibleIds.add(current.term.id);
                        current = recordsById.get(current.term.parentId);
                    }
                });
                var visibleSuggestions = 0;
                rowRecords.forEach(function (record) {
                    record.node.hidden = !visibleIds.has(record.term.id);
                    if (!record.node.hidden && app.suggestions[record.term.id]) { visibleSuggestions++; }
                });
                if (acceptAll) { showSuggestionCount(visibleSuggestions); }
                return visibleSuggestions;
            }
            function showSuggestionCount(count) {
                acceptAll.textContent = fillText(t('feed_ui_226'), [String(count)]);
                acceptAll.disabled = count === 0;
            }
            var suggestionCount = applyCategoryFilter();
            // Accept-all stays a full draw(): it rewrites up to every row at once.
            acceptAll = el('button', { type: 'button', className: 'button', on: { click: function () {
                rowRecords.forEach(function (record) { var key = record.term.id; if (!record.node.hidden && app.suggestions[key]) { w.categoryMap[key] = app.suggestions[key]; delete app.suggestions[key]; delete app.oldCategoryValues[key]; } });
                draw();
            } } });
            showSuggestionCount(suggestionCount);
            var summaryNode = el('p', { className: 'adc-feeds-cat__summary', text: fillText(t('feed_ui_218'), [String(counts.own), String(counts.inherited), String(counts.unmapped)]) });
            var toolbar = el('div', { className: 'adc-feeds-cat__toolbar' }, [toolbarSearch, el('label', { className: 'adc-feeds-cat__toggle' }, [onlyUnmapped, t('feed_ui_222')]), acceptAll]);
            // The step title already names the section ("Categorii Google"): no second heading here.
            return el('section', { className: 'adc-feeds-cat', 'aria-labelledby': 'adc-feeds-wizard-title' }, [
                el('div', { className: 'adc-feeds-cat__intro' }, [
                    el('p', { className: 'adc-feeds__note', text: t('feed_ui_217') }),
                    summaryNode,
                    app.categoriesTruncated ? el('p', { className: 'adc-feeds__notice adc-feeds__notice--warning', text: t('feed_ui_241') }) : null]),
                el('div', { className: 'adc-feeds__field adc-feeds-cat__default' }, [
                    el('span', { id: defaultLabelId, className: 'adc-feeds-cat__default-label', text: t('feed_ui_219') }),
                    el('div', { className: 'adc-feeds-cat__default-row' }, [
                        el('div', { className: 'adc-feeds-cat__control' }, [defaultCombo.control]),
                        app.defaultSuggestion ? el('div', { className: 'adc-feeds-cat__state' }, [
                            el('span', { className: 'adc-feeds-cat__badge', text: t('feed_ui_224') }),
                            el('button', { type: 'button', className: 'button', text: t('feed_ui_225'), on: { click: function () { w.defaultCategory = app.defaultSuggestion; app.defaultSuggestion = ''; app.oldDefaultValue = ''; draw(); } } })
                        ]) : null
                    ]),
                    app.oldDefaultValue ? el('p', { className: 'adc-feeds-cat__legacy', text: fillText(t('feed_ui_234'), [app.oldDefaultValue]) }) : null,
                    el('p', { className: 'adc-feeds__note', text: t('feed_ui_220') })]),
                toolbar,
                list
            ]);
        }

        function summary() {
            var n = normalize(app.wizard);
            var channel = channelById(channels, n.channel);
            var products = productSummary(n);
            var condition = CONDITIONS.filter(function (c) { return c.id === n.condition; })[0];

            var rows = [
                [t('feed_ui_143'), n.name],
                [t('feed_ui_002'), channel ? channel.label : n.channel],
                [t('feed_ui_144'), formatLabel(n.format)],
                [t('feed_ui_103'), products],
                [t('feed_ui_247'), n.parentOnly ? t(n.parentPrice === 'max' ? 'feed_ui_255' : 'feed_ui_254') : t('feed_ui_253')]
            ];
            if (n.channel === 'google') {
                rows.push([t('feed_ui_145'), n.country + ' · ' + n.price + ' · ' + n.service]);
            }
            if (n.channel === 'meta' || n.channel === 'tiktok') {
                rows.push([t('feed_ui_075'), n.brand]);
            }
            if (n.channel === 'meta') {
                rows.push([t('feed_ui_132'), n.labels.length ? n.labels.join(', ') : '-']);
            }
            rows.push([t('feed_ui_074'), condition ? condition.label : n.condition]);
            if (n.format === 'csv' && (n.channel === 'meta' || n.channel === 'tiktok')) {
                rows.push([t('feed_ui_146'), n.csvExcelSafe ? t('feed_ui_147') : t('feed_ui_148')]);
            }

            if (Array.isArray(app.wizard.params)) {
                rows.push([t('feed_ui_149'), String(app.wizard.params.filter(function (r) { return r.enabled; }).length) + t('feed_ui_150')]);
            }
            var unmappedNotice = null;
            if (n.channel === 'google' || n.channel === 'meta' || n.channel === 'tiktok') {
                var tax = app.taxonomyIndex;
                var defaultPath = n.defaultCategory && tax && tax.byId.has(String(n.defaultCategory)) ? tax.byId.get(String(n.defaultCategory)).path : '';
                rows.push([t('feed_ui_093'), defaultPath || n.defaultCategory || '-'], [t('feed_ui_151'), String(Object.keys(n.categoryMap).length)]);
                // The review can be reached straight from the stepper: load the store tree here too.
                ensureCategoryData();
                if (app.categoriesStatus === 'ready') {
                    var counts = mappingCounts(app.categoryTree, n.categoryMap, n.defaultCategory);
                    rows.push([t('feed_ui_216'), fillText(t('feed_ui_218'), [String(counts.own), String(counts.inherited), String(counts.unmapped)])]);
                    if (counts.unmapped > 0) {
                        unmappedNotice = el('div', { className: 'adc-feeds__notice adc-feeds__notice--warning adc-feeds-cat__review' }, [
                            el('span', { className: 'adc-feeds-cat__review-text', text: fillText(t('feed_ui_257'), [String(counts.unmapped)]) }),
                            el('button', { type: 'button', className: 'button', text: t('feed_ui_258'), disabled: app.busy, on: { click: function () { goToStep(STEP_CATEGORIES); } } })
                        ]);
                    }
                } else if (app.categoriesStatus !== 'error') {
                    rows.push([t('feed_ui_216'), t('feed_ui_259')]);
                }
            }

            return el('div', { className: 'adc-feeds__fields' }, [
                el('dl', { className: 'adc-feeds__summary' }, rows.reduce(function (acc, row) {
                    acc.push(el('dt', { text: row[0] }), el('dd', { text: row[1] }));
                    return acc;
                }, [])),
                unmappedNotice,
                el('p', {
                    className: 'adc-feeds__note',
                    text: t('feed_ui_098')
                })
            ]);
        }

        function channelOption(channel) {
            var checked = app.wizard.channel === channel.id;
            var children = [
                el('input', {
                    type: 'radio',
                    name: 'adc-feeds-channel',
                    value: channel.id,
                    checked: checked,
                    disabled: !channel.available || !!app.editingId,
                    on: {
                        change: function () {
                            // The format list depends on the destination: reset it and redraw.
                            app.wizard.channel = channel.id;
                            app.wizard.format = defaultFormat(channels, channel.id) || app.wizard.format;
                            app.wizard.params = null;
                            app.wizard.fields = [];
                            app.preview = null;
                            app.focusSelector = 'input[name="adc-feeds-channel"][value="' + channel.id + '"]';
                            draw();
                        }
                    }
                }),
                el('span', { text: channel.label })
            ];
            if (!channel.available) {
                children.push(el('span', { className: 'adc-feeds__soon', text: t('feed_ui_099') }));
            }
            return el('label', { className: 'adc-feeds__option' + (channel.available ? '' : ' is-disabled') }, children);
        }

        function radio(name, value, label, checked, onChange, disabled) {
            return el('label', { className: 'adc-feeds__option' + (disabled ? ' is-disabled' : '') }, [
                el('input', { type: 'radio', name: name, value: value, checked: checked, disabled: !!disabled, on: { change: onChange } }),
                el('span', { text: label })
            ]);
        }

        function checkbox(label, checked, onChange) {
            return el('label', { className: 'adc-feeds__option' }, [
                el('input', {
                    type: 'checkbox',
                    checked: checked,
                    on: { change: function (event) { onChange(event.target.checked); } }
                }),
                el('span', { text: label })
            ]);
        }

        function textField(label, name, value, options) {
            var opts = options || {};
            var id = 'adc-feeds-' + name;
            var input = el('input', {
                type: 'text',
                id: id,
                name: name,
                value: value,
                maxlength: opts.maxlength,
                placeholder: opts.placeholder,
                inputmode: opts.inputmode,
                required: opts.required,
                'aria-describedby': opts.help ? id + '-help' : null,
                on: {
                    input: function (event) {
                        var v = event.target.value;
                        if (opts.onInput) {
                            opts.onInput(v);
                        } else {
                            app.wizard[name] = v;
                        }
                    }
                }
            });
            return el('div', { className: 'adc-feeds__field' }, [
                el('label', { for: id, text: label }),
                input,
                opts.help ? el('p', { id: id + '-help', className: 'adc-feeds__note', text: opts.help }) : null
            ]);
        }

        function selectField(label, name, value, choices) {
            var id = 'adc-feeds-' + name;
            return el('div', { className: 'adc-feeds__field' }, [
                el('label', { for: id, text: label }),
                el('select', {
                    id: id,
                    name: name,
                    on: { change: function (event) {
                        app.wizard[name] = event.target.value;
                        if (name === 'smartMode') {
                            if (event.target.value === 'low_conversion') {
                                app.wizard.smartMetric = 'views';
                            }
                            draw();
                        }
                    } }
                }, choices.map(function (choice) {
                    return el('option', { value: choice.id, selected: String(choice.id) === String(value), text: choice.label });
                }))
            ]);
        }

        // Start with the list. Only the wrapper is server-rendered.
        load();
    }

    var api = {
        CHANNELS: DEFAULT_CHANNELS,
        CONDITIONS: CONDITIONS,
        emptyWizard: emptyWizard,
        resetWizardDraft: resetWizardDraft,
        parseCategories: parseCategories,
        parseInternalLabels: parseInternalLabels,
        parseCategoryList: parseCategoryList,
        parseSourceLists: parseSourceLists,
        mergeSourceLists: mergeSourceLists,
        sourceChoices: sourceChoices,
        initialParams: initialParams,
        fieldOptions: fieldOptions,
        validateParams: validateParams,
        normalizeParams: normalizeParams,
        SOURCE_TYPES: SOURCE_TYPES,
        TRANSFORM_OPS: TRANSFORM_OPS,
        cleanCategoryMap: cleanCategoryMap,
        normalize: normalize,
        productSummary: productSummary,
        validateStep: validateStep,
        validateAll: validateAll,
        uniqueMessages: uniqueMessages,
        buildPayload: buildPayload,
        buildPatchPayload: buildPatchPayload,
        wizardFromFeed: wizardFromFeed,
        completeEditLoad: completeEditLoad,
        messageFor: messageFor,
        apiRequest: apiRequest,
        copyText: copyText,
        statusLabel: statusLabel,
        channelLabel: channelLabel,
        formatLabel: formatLabel,
        parseChannels: parseChannels,
        limitItems: limitItems,
        runStatusLabel: runStatusLabel,
        formatRun: formatRun,
        runNode: runNode,
        diagnosticLabel: diagnosticLabel,
        diagnosticRows: diagnosticRows,
        parseLabels: parseLabels,
        mount: mount,
        createRunPoller: createRunPoller,
        taxonomyFold: taxonomyFold,
        taxonomyWords: taxonomyWords,
        taxonomyStem: taxonomyStem,
        taxonomyWordMatch: taxonomyWordMatch,
        buildTaxonomyIndex: buildTaxonomyIndex,
        searchTaxonomy: searchTaxonomy,
        suggestCategory: suggestCategory,
        legacyToId: legacyToId,
        buildCategoryTree: buildCategoryTree,
        effectiveMapping: effectiveMapping,
        mappingCounts: mappingCounts,
        STEPS: STEPS,
        firstFailingStep: firstFailingStep,
        loadTaxonomy: loadTaxonomy,
        loadCategories: loadCategories,
        createTaxonomySelect: createTaxonomySelect,
        POLL_INTERVAL_MS: POLL_INTERVAL_MS,
        POLL_WINDOW_MS: POLL_WINDOW_MS,
        RUNNING_CAP_MS: RUNNING_CAP_MS,
        POLL_RETRY_DELAYS_MS: POLL_RETRY_DELAYS_MS,
        MAX_MESSAGES: MAX_MESSAGES
    };

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = api;
    }

    if (typeof document !== 'undefined') {
        var start = function () {
            var roots = document.querySelectorAll('[data-adc-feeds]');
            Array.prototype.forEach.call(roots, mount);
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', start);
        } else {
            start();
        }
    }
}());
