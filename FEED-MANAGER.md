
ADC Cookies Commerce Hub — Product Feeds & Smart Feeds

Technical Implementation Specification / Agent Handoff
Versiune: 1.1 — 20.10.2026 · adaptată la codul de pe main (Git tree SHA 49c29d6ef4b9eb6d64935f7df95e698433d6417e)
Proiect existent:
https://github.com/dany547/adc-cookies-commerce-hub-wordpress/tree/main
Scope: doar feed-uri de produse și Smart Feeds; fără rescrierea consent manager, analytics sau core.

    Status audit: Am inspectat prin conexiunea GitHub arborele complet al repo-ului și fișierele de bootstrap, autoload, administrație, analytics, evenimente, instalare, release și CI. Aceasta este o revizie statică read-only, nu un test runtime WordPress. Clasele noi și API-urile rămân propuneri; agentul verifică din nou branch-ul/commitul și execută testele local înainte de cod. Nu dubla consent, analytics sau tracking.

REPO FACTS — audit static confirmat (nu modifica fără ADR)
Componentă	Real în repo main	Implicație pentru Feed
Bootstrap	adc-marketing.php, plugin v2.2.4, PHP 8.2+, WP 6.8+, WooCommerce 9.5+	păstrează plugin slug adc-marketing, constante și semver; modul în aceeași instalare
Registry	includes/class-adc-marketing.php → ADC_Marketing::boot_modules() cu clase ADC_* ce implementează ADC_Module_Interface	adaugă ADC_Feed_Module, fără bootstrap paralel
Autoload	includes/core/class-adc-autoloader.php, clase ADC_X → class-adc-x.php; căutare în directoare enumerate static	adaugă includes/feeds în search_dirs() dacă clasele sunt acolo; nu presupune PSR-4 Composer
Admin	ADC_Admin_Shell, meniu admin.php?page=adc-marketing, DEFAULT_TABS, grupuri NAV_GROUPS; form wrapper global, salvare adc_save_tab, cap manage_options	adaugă tab feeds prin adc_admin_tabs și nav grup catalog, fără alt top-level; fără nested forms
Analytics traffic	adc_analytics_traffic: stat_date, stat_hour, channel, page_type, object_id, views; ADC_Analytics_Traffic::page_dimension() diferențiază product, product_cat, product_tag, page etc.	product view = page_type=product & object_id=parent_product_id, agregat; NU sesiuni/unici, nu SKU-uri
Analytics commerce	adc_analytics_products_daily: stat_date, currency, product_id, units, items_net, items_tax, refund_units, refund_net, refund_tax; ADC_Analytics_Commerce + ADC_Analytics_Store	sursă principală pentru Top Sellers/Revenue; nu crea tabel paralel de product metrics
Variații în comenzi	ADC_Analytics_Commerce::line_product_id() folosește get_product_id() (părinte), fallback variation ID	rankings comerciale sunt per părinte, nu per SKU de variație; exportul feed rămâne pe variații
Data semantics	evenimentele order_paid sunt deduplicate prin ledger; refund separat; site-local stat_date, pe monede separate	units_net = units - refund_units, revenue_net = items_net - refund_net; nu recalcula din total_sales lifetime
Analytics availability	ADC_Analytics_Settings::commerce_enabled()/traffic_enabled() necesită enabled_* + *_ack, implicit false; min_cell_count între 3–50	reguli dependent de datele inaccesibile = indisponibile, cu explicație; fără bypass la gating
Data privacy	ADC_Analytics_Traffic fără cookie/IP/user_id; exclude GPC/DNT, bot/prefetch, admin, search, query-string etc.	views reprezintă doar accesări eligibile, cu subnumărare posibilă; „conversion rate” nu este KPI exact
Raportare	ADC_Analytics_Reports::top_products() limitează top la 100 și afișează units brute cu suppressions; ADC_Analytics_Store::product_rows() are parametru limit validat dar întoarce toate rândurile perioadei	Smart Engine are nevoie de reader SQL agregat/paginat nou, numai pentru citire, nu să reutilizeze direct lista top existentă
Tracking IDs	ADC_Event_Builder::item_id_for() citește ADC_Settings::get('events','item_id_source','id'): id, sku, gla; gla citește _wc_gla_id; fallback la ID	feed item IDs trebuie reconciliate cu strategia curentă, per variație, și cu Meta/TikTok content_ids
Scheduling	commerce job adc_analytics_record, group adc-analytics; Action Scheduler unique action, fallback WP-Cron; reconciler zilnic	folosește grup nou adc-feeds, fără a modifica adc-analytics; registre separate și mecanisme similare
Schema/lifecycle	ADC_Installer gestionează tabela consent+outbox, ADC_Analytics_Schema propriul DB_VERSION=1 și uninstall opt-in	creează ADC_Feed_Schema cu DB_VERSION propriu, install + upgrade + uninstall integrate în ADC_Installer
CI/release	fără PHPUnit complet; bin/smoke.sh, bin/analytics-smoke.sh, teste PHP izolate, build ZIP determinist cu allowlist pentru includes/**/*.php, assets CSS/JS, templates/**/*.php, languages	teste PHP izolate + integrare WP; noul runtime trebuie inclus în bin/lib/build_release.py fără fișiere runtime în docs/

Observație: nu există director/clase feed sau catalog în arborele de fișiere verificat. Nu confundăm evenimentele view_item de tracking cu ADC_Analytics_Traffic (numărare anonimă per pagină); nu schimbăm niciun hook de consimțământ. Starea reală a setărilor pe un magazin instalat nu este cunoscută din repo.
Punctele de modificare recomandate, concrete

    includes/class-adc-marketing.php: în lista boot_modules adaugă ADC_Feed_Module, activat idempotent.
    includes/core/class-adc-autoloader.php: include includes/feeds/ în search_dirs() sau pune fișierele de core feed într-un director deja indexat; recomand includes/feeds/ și o intrare explicită.
    includes/admin/class-adc-admin-shell.php: adaugă grup catalog => ['feeds'] în NAV_GROUPS și eticheta Catalog; registrează tab-ul via filtrul existent adc_admin_tabs. Wrapperul de tab creează deja <form>; UI complex folosește acțiuni JavaScript + REST cu type=button, fără <form> nested; tab implementat cu shows_save_button(): bool { return false; }.
    includes/admin/class-adc-admin-tab-feeds.php: admin UI pe același shell, asset-uri assets/css/admin-feeds.css, assets/js/admin-feeds.js, enqueue condițional doar pentru tab.
    includes/feeds/: class-adc-feed-module.php, class-adc-feed-schema.php, class-adc-feed-settings.php, class-adc-feed-catalog.php, class-adc-feed-metrics.php, class-adc-feed-rules.php, class-adc-feed-mapper.php, class-adc-feed-generator.php, class-adc-feed-scheduler.php, class-adc-feed-rest.php și profile/writers după nevoie. Nume propuse ce respectă autoloader-ul existent, nu contracte deja implementate.
    includes/core/class-adc-installer.php și uninstall.php: activează, upgradează și șterge numai datele modulului feed, urmând opt-in-ul la wipe al pluginului și fără modificarea schema analytics existentă.
    tests/feeds/*-test.php, bin/feed-smoke.sh (sau extinde smoke-ul actual), .github/workflows/ci.yml: teste deterministe pe PHP 8.2–8.5, verificarea buildului ZIP și E2E doar într-un mediu WP de test.
    README.md și README.txt, CHANGELOG.md: documentează feature, limite, extensibilitate și upgrade; sincronizează versiunea doar prin workflowul/release tooling deja existent, NU manual în afara SemVer.

Nu cere modificarea fișierelor consent/analytics/tracking pentru a livra feed-uri. Extinde doar punctele de integrare strict necesare. Dacă un câmp nou de metrică devine indispensabil, propune separat un ADR și schema delta, nu migrarea silentioasă a tabelelor de analytics.
0. Obiectiv și limite

Implementarea unui modul WooCommerce-first, activabil independent, cu:

    Standard Feed Builder — Google Merchant Center / Shopping, Meta Commerce Catalog, TikTok Commerce Product Catalog, plus Custom Feeds configurabile.
    Smart Feed Engine — reguli de selecție pe vânzări WooCommerce, popularitate agregată (doar date colectate legal și disponibile în plugin), conversie, categorii, vechime, disponibilitate și filtre.
    Feed Delivery — URL de feed accesibil platformelor, export manual, regenerare programată, validare, previzualizare și diagnostice.
    Segmentare în catalogul principal — Google custom_label_0–custom_label_4, Meta internal_label, TikTok custom_label_0–custom_label_4; opțiuni de Smart Subfeeds când utilizatorul vrea fișiere separate.

Nu implementa în această fază: aplicație SaaS, tracking nou fără consimțământ, identificare cross-device, conectare OAuth la marketplace, sincronizare directă a comenzilor și stocurilor în marketplace-uri, pricing intelligence extern, suport garantat pentru eMAG/Amazon fără specificațiile destinației.
1. Faza 0 obligatorie — Auditul codului existent

Înainte de prima modificare:

    Identifică plugin bootstrap, namespace/prefixe, DI/container/service registry, meniu admin, assets (React/Vue/PHP), REST/AJAX, capabilități WP și convențiile de testare.
    Verifică dacă există deja module catalog/feed, evenimente view_item, product_view, Woo orders, tabele agregate, cron queue, cache, WP-CLI și integrarea Action Scheduler.
    Inventariază sursele de date efectiv existente. Nu presupune că analytics numără views unice sau că vizualizările sunt atribuite corect SKU-urilor.
    Verifică dacă evenimentele de tracking au un content_id stabil; nu le schimba retroactiv fără plan de migrare.
    Verifică WooCommerce HPOS, compatibilitate Multi-Currency/Multilingual, multisite, plugin-uri de caching și eventuale feed plugins deja active.
    Documentează în docs/feed-module/audit.md: ce se reutilizează, ce lipsește, ce se modifică, riscurile, fișierele țintă.
    Creează un branch de implementare; fără modificări în alte subsisteme în afara punctelor de integrare documentate.

Definition of Done F0: validează constatările REPO FACTS la HEAD, identifică detaliile rămase neredate (compatibilitate custom plugins, mărimi reale DB), notează fișierele afectate, apoi rulează smoke baseline. Nu este necesar să redescoperi componentele deja verificate.
2. Modelul de arhitectură
WooCommerce Products ──> Catalog normalizat ─────────────┐
                                                          ├──> Reguli / Filtre ──> Membrii / Labels
ADC Analytics PRODUCTS ─┐                                 │                          │
                        ├──> Metrics Adapter ─────────────┘                          │
ADC Analytics TRAFFIC ──┘                                                             │
     (numai dacă gates sunt active)                                                    ▼
                                                             Channel Mapping (Google/Meta/TikTok/Custom)
                                                                            │
                                                               Validator → Snapshot → Feed URL

Separă strict:

    Catalog Reader: citește doar prin API-urile WooCommerce produse, variații, prețuri, categorii, atribute, imagini și linkuri.
    Metrics Provider: citește agregatele ADC Analytics deja existente, numai dacă gating-ul modulului permite, și întoarce valori cu proveniență/coverage clară; comenzile WooCommerce rămân sursa de adevăr a colectorului existent, nu sunt recalculate într-un al doilea pipeline.
    Rule Evaluator: filtre și sortări deterministe, fără scrieri în catalogul WooCommerce.
    Field Mapping: transformă modelul normalizat în câmpurile profilului.
    Validators: validare per destinație; nu există „un singur format universal conform”.
    Generator: streaming/chunking, fișier temporar, checksum și publicare atomică a snapshotului valid.
    Delivery: servește numai ultimul snapshot reușit; fără randare live a întregului catalog la fiecare GET.

Interfețe propuse (adaptează naming-ul la repo): ProductSourceInterface, MetricsProviderInterface, FeedProfileInterface, RuleEvaluatorInterface, FeedWriterInterface.
3. Tipuri de feed

A. Standard: toate produsele eligibile sau o selecție statică (categorii, taguri, ID-uri, tip, stoc, preț, status). Format Google, Meta, TikTok sau Custom.

B. Smart labels pe Standard: menține în feed catalogul complet și atașează, pentru fiecare produs, etichete bazate pe reguli. Ex.: Google custom_label_0=top_seller_30d, Meta internal_label=['top_seller_30d','high_margin']. Aceasta este abordarea implicită pentru segmentarea campaniilor, fără re-import de cataloage mici.

C. Smart Subfeed: un URL cu o listă dinamică de produse (top 5, top 10, top 50, etc.) filtrată după o regulă; generarea este programată, nu per request. Utilizatorul alege profilul platformei și intervalul.

D. Page-scoped Smart Feed (opțional după MVP): reguli aplicate unui context de pagină: categorie de produse, tag, colecție manuală sau landing page explicit configurat; pentru vizualizări pe pagini se cere mapare documentată page_id/term_id → product_ids. Nu genera automat câte un feed pentru fiecare URL din site (explozie de feed-uri, context ambiguu, date insuficiente).

Pentru importul de tip full replace, dispariția unui produs din subfeed poate însemna eliminare/dezactivare din catalogul țintă. Nu recomanda suprapunerea unui Smart Subfeed incomplet peste catalogul principal fără a clarifica strategia de update a platformei. Dacă platforma suportă update de câmpuri, folosește supplementary feeds doar cu ID-uri deja existente și numai pentru câmpurile acceptate.
4. Feed profiles & atribut mapping
4.1 Catalog intern normalizat

Un rând = o unitate vandabilă; variațiile au rânduri proprii. Proprietăți exemplu:

product_id, variation_id, parent_id, feed_item_id, item_group_id, sku, title, description_plain, permalink, image_url, additional_images[], brand, category_path, google_product_category, regular_price, sale_price, currency, stock_status, stock_qty, condition, gtin, mpn, attributes{}, is_visible, product_created_at, last_modified_at.

Important: ID-ul din feed trebuie să fie stabil, unic și să corespundă identificatorilor efectiv trimiși de tracking. Nu folosi un prefix wc_ implicit: în repo ADC_Event_Builder::item_id_for() este deja bazat pe events.item_id_source = id|sku|gla; id este implicit și înseamnă string-ul ID-ului Woo fără prefix; sku folosește SKU, gla meta _wc_gla_id, fiecare cu fallback la ID. Implementează resolver ADC_Feed_Item_Id_Resolver (recomandare; autoloader propus: includes/feeds/class-adc-feed-item-id-resolver.php) cu aceeași semantică, teste pentru simple/variation/fallback și warning când utilizatorul selectează o strategie care nu coincide cu tracking-ul. Dacă SKU este gol ori duplicat, validează unicitățile în întregul catalog exportat. O schimbare de strategie este operație cu impact major asupra catalogului și product matching-ului; necesită confirmare. Nu altera retroactiv setările de evenimente existente.

Grupe de variații: identificatorul rândului (feed_item_id) este per variație, dar performanța din adc_analytics_products_daily este per părinte. Top 10 înseamnă implicit 10 familii de produse; feedul poate conține mai mult de 10 rânduri dacă familiile au mai multe variații. Afișează separat selected_parent_products și exported_items. Dacă se cere strict 10 rânduri, folosește limit_mode=items cu selectarea variantei reprezentative deterministe, etichetată clar ca reprezentant fără ranking propriu; nu inventa statistici pe variație.

Prețul exportat trebuie să corespundă prețului public pentru țară/monedă/variație. Nu inventa GTIN/brand. Exclude/sesizează lipsa atributelor necesare.
4.2 Google Merchant Center

Profil: RSS 2.0 XML cu xmlns:g="http://base.google.com/ns/1.0", opțional TSV. Câmpuri de bază: id, title, description, link, image_link, availability, price, condition când este cerut, brand, gtin sau mpn după regulile aplicabile, item_group_id pentru variații, sale_price, product_type, google_product_category, additional_image_link. Permite atribute condiționale pe țară/categorie, fără a le declara universal obligatorii.

custom_label_0..4 = până la cinci sloturi, o valoare per slot per produs, maximum 100 caractere și maximum 1.000 valori unice per slot în cont. Exemplu de alocare configurabilă:

    custom_label_0 = performance tier (top_seller_30d, low_seller_30d, standard).
    custom_label_1 = view trend (trending_7d, stable).
    custom_label_2 = price tier.
    custom_label_3 = margin tier (doar dacă există cost veridic).
    custom_label_4 = season/campaign.

Nu utiliza un label diferit pentru fiecare produs/pagină/săptămână, evită cardinalitatea excesivă. Când sloturile sunt deja ocupate de utilizator, folosește explicit politica skip / overwrite with confirmation / assign free slot.

Actualizare 2026: video_link este atribut introdus; verifică și avertizează pentru imaginile sub 500×500 deoarece cerința anunțată se aplică din 31.01.2027.
4.3 Meta Commerce Catalog

Profil separat, nu alias pentru Google. Câmpuri principale: id, title, description, availability, condition, price, link, image_link, brand, plus variații, identificatori și câmpuri condiționale. Meta folosește enum-uri precum in stock / out of stock (nu in_stock / out_of_stock ca Google). Pentru product sets, internal_label este recomandat; nu confunda cu custom_label_0..4, care sunt suportate pentru alte utilizări.

Formatarea internal_label trebuie să respecte profilul exact, în special pe CSV, și să aibă valori stabile, lowercase și fără spații semnificative. Pentru documentație/integrare, validarea finală trebuie verificată cu documentația activă Meta: https://developers.facebook.com/documentation/ads-commerce/commerce-platform/catalog/fields
4.4 TikTok Commerce Product Catalog

Profil distinct Commerce Product Catalog, nu Generic Catalog (destinat în principal ofertelor non-commerce). Documentația TikTok pentru catalogul de produse listează nouă câmpuri obligatorii: sku_id, title, description, availability, condition, price, link, image_link, brand; opționale: item_group_id, sale_price, gtin, mpn, google_product_category, custom_label_0..4 ș.a. Respectă enum-urile acceptate, imaginile și variațiile. Confirmă eligibilitatea și tipul de catalog înainte de utilizare; funcționalitatea poate depinde de piață/cont.
4.5 Custom Feed Builder

Permite profil gol sau clonat, export CSV, TSV, XML, JSON (unde destinația le acceptă), structură XML configurabilă (root/item/taguri/namespaces), delimitator, encoding UTF-8, header, ordine coloane, valoare implicită și mapping.

Surse de câmp: Woo built-in, meta keys în allowlist, taxonomy, constantă, atribut variație, template de concatenare, metrică agregată, rezultat Smart Rule. Transformări sigure: trim, strip HTML, truncate, enum mapping, price formatting, prefix/suffix, split/join, fallback, normalizare URL, expresii condiționale declarative. Nu eval, nu PHP/JS arbitrar în admin.

Exemplu: salePrice ← sale_price (0.00, RON), productCode ← sku || feed_item_id, stock ← map(instock→1, outofstock→0). Validează cheile XML/JSON și escaping-ul; CSV protejat la injectarea de formule la export destinat Excel (mod explicit configurabil; nu modifica valori consumate de platforme).

Marketplace-specific: eMAG, Amazon, Ocazii etc. pornesc ca Custom Template / Bring Your Own Specification. Nu declara integrare oficială dacă platforma cere autentificare/API, transformări sau sincronizare bilaterală; acestea devin adaptoare dedicate ulterioare. Posibil import/export JSON pentru a distribui configurațiile de mapping, cu schemă versionată și validată.
5. Smart Feed Engine — metrici, reguli și scoruri

Ferestre: preset 7, 14, 30, 60, 90 zile sau custom cu dată inițială/finală; default 30d. Utilizează calendarul site-local folosit deja în coloana stat_date și în ADC_Analytics_Reports::range(), nu compara direct cu date UTC fără conversie. Întotdeauna folosește datele din fereastra selectată, nu total_sales lifetime pentru top 30 zile.
5.1 Metrici

    units_sold: SUM(units) - SUM(refund_units) din adc_analytics_products_daily, doar când ADC_Analytics_Settings::commerce_enabled(). units provin din evenimente order_paid deduplicate; politica statusurilor plătite este ADC_Analytics_Settings::paid_statuses() (default processing/completed). Datele reprezintă vânzări istorice plătite minus refunduri; o anulare ulterioară fără refund nu este automat inversată de agregatele existente.
    net_revenue: SUM(items_net) - SUM(refund_net) din adc_analytics_products_daily pentru o singură currency. Fără shipping și taxe. Nu amesteca monede și nu inventa cursuri de schimb.
    order_count: NU este disponibil per produs în schema actuală (există ledger de comenzi, nu distinct orders/product daily). Nu îl afișa în V1 și nu îl aproxima din units. Poate fi adăugat în viitor doar după ADR/schema și reconciliere adecvate.
    views: SUM(views) din adc_analytics_traffic numai pentru page_type=product și object_id=<parent_product_id>, când ADC_Analytics_Settings::traffic_enabled(). Source=aggregate_local, sau unavailable. Excluderile GPC/DNT, bots, querystring, unele contexte frontend înseamnă acoperire parțială; niciodată unique users sau consimțământ per vizită.
    conversion_proxy: metrică experimentală, V2. Numitorul este trafic agregat eligibil și numărătorul este sales din WooCommerce cu altă acoperire; nu pretinde „conversion rate” real. Evită preset de conversie în MVP.
    product_age_days, available_stock, stock_age_days (numai dacă această metrică există într-o sursă reală).

Nu combina direct vânzări totale Woo cu un numitor de views parțial pentru a afirma o rată de conversie exactă. Dacă views lipsește sau este prea mic, scorul respectiv = insufficient_data, nu zero și nu inventat.
5.2 Preset-uri V1
Regula	Criteriu	Default	Observație
Top Sellers	sort desc units_sold	30d, Top 10	Tie-break net_revenue, apoi ID stabil
Revenue Leaders	sort desc net_revenue	30d, Top 10	Monedă unică
Most Viewed	sort desc views	30d, Top 10	Dacă analytics disponibil
Trending	raport rata views în ultimele 7d / rata de 23d anterioare	30d, Top 10	Prag ≥30 views cumulate; smoothing
Low Sellers	sort asc units_sold cu eligibilitate minimă	30d, Top 10	Nu echivala 0 vânzări cu performanță slabă fără vârstă/exposure
High Interest / Low Sales	≥100 views + vânzări mici	30d, Top 10	Doar când acoperirea views este suficientă
New Arrivals	created_at desc	30d, Top 10	Nu necesită tracking
Overstock / Slow Movers	stoc mare + vânzări reduse	30d, Top 10	Doar dacă stock_qty este gestionat și relevant

Reguli low-sellers: produs publicat de ≥30 zile, activ și disponibil, cu minimum de 20 vizualizări (dacă se folosește evaluarea după trafic); oferă și varianta „fewest sales” fără criteriul views, marcată clar „sales-only”. Exclude produse fără stoc pentru feed de promovare, dacă utilizatorul nu a optat expres pentru includere.

Trending determinist: definește velocity_7 = views_last_7 / 7, velocity_prev = views_prev_23 / 23; trend_ratio = (velocity_7 + 1) / (velocity_prev + 1); necesită acoperire views, views_30 >= 30; ordonează trend_ratio DESC, apoi views_last_7 DESC, apoi ID. Raportul este un semnal descriptiv simplu, nu scor AI.
5.3 Configurare regulă

id, name, type, window_days, page_scope (site/global/term/manual collection), eligibility_filters (published/purchasable/stock/price/category/tag/brand), metric, sort_direction, min_thresholds, limit (5/10/20/50/100/custom bounded), refresh_interval, fallback_mode (empty sau static selection explicit), segment_key.

Un produs poate intra în mai multe segmente. Rezolvă conflictele între top_seller și low_seller printr-o ordine explicită pe fiecare slot de label și preview. Calculul nu trebuie să depindă de evenimente individuale sau identificatori de vizitatori. Expune coverage și last_metric_update lângă fiecare Smart Feed.
6. Persistență propusă — adaptați la repo

Tabele WordPress cu $wpdb->prefix și dbDelta/migration versioning; numele sunt orientative:

    adc_feeds — config/metadata (id, slug, type, channel, format, config_json, status, created_at, updated_at).
    adc_feed_runs — istoric limitat (run_id, feed_id, started_at, finished_at, status, products_examined, products_exported, errors, warnings, snapshot_hash, error_summary).
    adc_feed_membership — feed_id, item_id, score, rank, computed_at; doar unde ajută la preview/diff, nu obligatoriu materializat pentru toate feed-urile.
    Nu adăuga tabel de analytics pentru Smart Feeds. Folosește direct, read-only, ADC_Analytics_Schema::PRODUCTS / TRAFFIC; dacă este nevoie de un cache pentru calculul segmentelor, folosește adc_feed_membership strict pentru rezultate derivate, cu computed_at, source_coverage și versioning. Nu rescrie tabelele analitice.

Elimină propunerea unei noi tabele de produse agregate! Nu se creează adc_product_metrics_daily fiindcă există deja adc_analytics_products_daily și adc_analytics_traffic (ținute de ADC_Analytics_Schema). Creează cel mult adc_feeds, adc_feed_runs, adc_feed_membership și adc_feed_snapshots dacă justifici materializarea. ADC_Feed_Metrics face interogări read-only agregate și paginate pe tabelele actuale. Evită ADC_Analytics_Reports::top_products() pentru ranking raw: este plafonat la 100, are suppressed values și sortează pe units brute; evita ADC_Analytics_Store::product_rows() pentru cataloage mari pentru că limit nu este aplicat SQL în metoda inspectată. Reutilizează datele și convențiile de date/monede/gating, dar implementează queryuri GROUP BY product_id, SUM(...), filtrate și paginate, cu query plan/index evaluate în benchmark.

Reguli când analytics nu este activ: Standard Feed Builder funcționează fără analytics; New Arrivals și selecția manuală funcționează din WooCommerce; Top Sellers și Revenue Leaders sunt indisponibile fără raportare comercială activă (sau un mod de reconstrucție WooCommerce separat, cu opt-in explicit, ulterior); Most Viewed/Trending/Interest necesită trafic activ și istoric suficient. Nu activa automat gates și nu crea în fundal o sursă echivalentă pentru a ocoli opțiunile operatorului.

Confidențialitate: respectă min_cell_count și regulile deja definite pentru afișarea valorilor. În feed public exportă identificatori/atribute comerciale și eventual etichete de segment, niciodată volume de trafic/vânzări exacte sau statistici cu celule suprimate. Grupurile rezultate din eșantioane insuficiente trebuie marcate insufficient_data și exclusă asocierea nesigură.

Păstrează configurarea în JSON cu versiune de schemă explicită, validate la save. La fiecare run, snapshot nou cu fișier temporar, validate complet, rename atomic în storage. Snapshotul anterior rămâne activ când noua generare eșuează. Evită a stoca bloburi mari în wp_options autoload.
7. Delivery, cron, securitate și performanță

    URL canonic opac pentru fiecare feed (ex.: /adc-feed/{opaque-slug}.xml); slug generat aleatoriu, regenerabil și neindexabil. URL-ul este accesibil public platformei; tratați-l ca secret slab (nu include date personale sau chei API în feed).
    Content-Type corect, ETag, Last-Modified, cache control prudent; returnare ultim snapshot valid; 404 pentru inexistent/dezactivat; 503 cu explicație generică numai dacă nu există snapshot inițial.
    Nu include URL-ul feedului în sitemap, nu-l expune în public directory, nu-l loga cu token în mesajele accesibile public; X-Robots-Tag: noindex.
    Rate limit pentru regenerări manuale; folosește current_user_can('manage_options') pentru consistență cu ADC_Admin_Shell (o capabilitate mai granulară se introduce numai prin schimbare explicită a politicii globale) + nonce pentru admin; REST permission_callback obligatoriu.
    Validează orice câmp custom și filtrare; fără SQL concatenat cu input nesigur, fără path traversal, SSRF sau executare de expresii programabile.
    Lazy-loading: niciun impact frontend pentru vizitatori în afara serviciilor de analytics deja existente.
    Refolosește strategia demonstrată de ADC_Analytics_Commerce: Action Scheduler cu acțiuni unice când este disponibil, fallback WP-Cron; grup dedicat adc-feeds, hook de exemplu adc_feed_generate, retries idempotente și scheduler separat. Nu rula generarea completă în admin request. WP-Cron fără trafic poate întârzia execuția: documentează cron real/server.
    Streaming în chunk-uri 100–500 produse configurabil (măsurat), lock per feed pentru a evita concurența, retry cu backoff, job idempotent; nu păstra toate rândurile în memorie pentru magazine mari.
    Debounce pentru save_post_product, schimbări de stoc/preț, status comandă sau refund: marchează feedul dirty și planifică regenerare, nu lansează generare imediată la fiecare hook.
    Cleanup snapshots vechi/runs, limite de retenție și opțiune de ștergere completă la dezinstalare, fără ștergere implicită a metricilor altor module.
    HPOS: comenzi prin WooCommerce CRUD/wc_get_orders, nu raw wp_posts/wp_postmeta; pentru metrici istorice voluminoase, import agregat în pagini și actualizări incrementale idempotente.

8. UI/UX: un submeniu Product Feeds în hub-ul existent

Pluginul are deja un top-level ADC_Admin_Shell, un <form> generic pentru fiecare tab și adc_admin_tabs pentru extensie. Adaugă tab feeds în grup nou Catalog al aceluiași shell. În interiorul său folosește subtab-uri/panouri JS, nu alt meniu WP. ADC_Admin_Tab_Feeds implements ADC_Admin_Tab_Interface; shows_save_button() -> false. Nu desena <form> nested în render(); save/regenerate se execută prin REST controlat (wp.apiFetch / fetch nonce) sau mecanismul admin_post existent, după caz. Propunere de panouri:

    All Feeds: tabel cu name, type, destination, items, last refresh, status, errors, URL, acțiuni (preview, copy URL, download, regenerate, duplicate, disable).
    Create Feed: wizard 4 pași: Destination → Products/Smart Rule → Attribute Mapping → Validate & Publish.
    Smart Rules: preset picker și builder configurabil; preview clasament, ce metrică a fost folosită, perioada și sample size.
    Field Mapping: selector sursă destinație, transformări drag/drop sau rânduri, preview primele 5 produse + raport de erori per câmp.
    Diagnostics: istoricul generărilor, 10 erori reprezentative, avertismente, diferențe față de snapshot anterior, last successful, runtime, fișier bytes.

UX: validare imediată a mapărilor obligatorii, valori implicite utile, posibilitate de salvare draft, fără feed publicat când lipsesc câmpuri critice; avertisment clar la schimbarea strategiei ID și la folosirea Smart Subfeed ca sursă principală de catalog.
9. API propus (exemple, nu contracte existente)

Namespace REST: verifică rutele existente din ADC_Tracking_Rest și ADC_Consent_Rest și adaugă rute distincte de feed pe același convention de namespace (exemplu orientativ adc/v1), fără a reutiliza un endpoint de tracking:

    GET /feeds, POST /feeds (draft), GET/PATCH/DELETE /feeds/{id}
    POST /feeds/{id}/preview (max 20 exemple fără snapshot public)
    POST /feeds/{id}/validate
    POST /feeds/{id}/regenerate (returns job ID, nu feed sincron)
    GET /feeds/{id}/runs (paginat)
    GET /smart-rules/presets, POST /smart-rules/preview
    GET /catalog/field-sources (doar câmpuri disponibile efectiv)

Route de download public separată de REST administrativ; JSON response fără secrete, filesystem paths sau stack traces. Permisiuni administrative și nonces pentru browser. Adaugă hooks PHP publice pentru extindere: adc_feed_profiles, adc_feed_field_sources, adc_feed_transformers, adc_feed_product_eligibility — doar dacă nu există un mecanism de extensibilitate deja implementat.
10. Edge cases și verificări funcționale

    Simple product; variable product cu două variații (preț, stoc, imagine, link diferit); virtual/downloadable; produs privat/draft/hidden; fără imagine; fără SKU; preț 0; fără stoc; backorders; promo cu dată de expirare.
    GTIN/MPN lipsă; titlu/descriere cu diacritice, virgule, quotes, newline și <>&; linkuri URL-encoded; imagini WebP incompatibile într-un profil dacă acesta cere JPEG/PNG.
    Preț net/brut și monede: evită conversiile inventate; verificare preț și valută identice cu pagina de destinație.
    Comandă processing → completed se numără o singură dată; refunds parțiale/totale, anulări, negative quantities, variabile agregate parent/variant, multi-currency.
    Views absente, analytics dezactivat, consimțământ refuzat; reguli bazate pe views devin indisponibile cu motiv vizibil, nu generează numere artificiale.
    Empty rule result: feed valid dar gol doar dacă profilul/recipientul acceptă; altfel fail-closed pentru publicare, păstrează snapshot anterior și avertizează.
    Schimbare categorie, variație ștearsă, taxonomie custom absentă, produs arhivat, catalog mare (10k / 100k SKU), timezone/DST.
    Concurență două regenerări, feed vizitat în timpul regenerării, jobs duplicate, lipsă permisiune pe director, storage full, cron ratat, rollback snapshot.
    XML parseability, CSV escaping, UTF-8, JSON schema; teste golden file pentru fiecare profil și snapshot determinist (aceleași date = același conținut, în afara timestamp-urilor explicite).
    Protecții admin capability/nonce, random URL slugs, invalid XML field keys, prefix path traversal, external URL SSRF, privilege escalation.

11. Acceptance criteria obligatorii

    Cu WooCommerce activ se poate crea și publica un Google Standard Feed din wizard, cu link accesibil fără autentificare și valid XML RSS 2.0.
    Un feed Meta are propriul mapping pentru availability și poate seta internal_label fără alterarea produselor Woo.
    Un feed TikTok Commerce scrie sku_id și validează cele nouă câmpuri obligatorii aplicabile profilului documentat.
    Un Custom Feed poate redenumi ordona câmpuri, aplica fallback/transformări declarative și exporta corect CSV, XML sau JSON.
    Un Smart Feed Top 10 Sellers / 30d calculează SUM(units)-SUM(refund_units) din agregatele commerce deja existente, pe product_id părinte, monedă/date site-local; respectă gating și produce selecția determinist. Variațiile sunt exportate corect ca rânduri individuale dar nu li se inventează score propriu.
    După tranzacții/refund/stoc/cron se actualizează regulile și feedurile în limitele perioadei configurate, fără dublă numărare; refresh rule-based după commit-ul agregatului, nu înainte de jobul async deja existent.
    Dacă lipsesc views, Trending și High Interest / Low Sales comunică lipsa sursei și nu degradează restul feed-urilor.
    Catalogul standard rămâne stabil; Smart Feeds sunt fie labels, fie subfeeds independente configurate explicit.
    Dacă generarea eșuează, feedul public rămâne la ultimul snapshot bun și diagnosticul arată eroarea administratorului.
    Niciun regression test al consent/analytics/core nu pică; fără query greu sau randare feed în traficul frontend normal; pachetul ZIP determinist cuprinde toate fișierele modulului.
    Feed IDs folosesc corect events.item_id_source (id, sku, gla) și sunt verificate contra item_id din payloadul tracking și content_ids Meta/TikTok în teste.
    Când commerce sau traffic sunt oprite, preset-urile dependente au unavailable motivat, iar Google/Meta/TikTok Standard Feeds rămân funcționale.

12. Plan de implementare și livrabile agent

PR 0 — Discovery / confirmare audit: verifică lista REPO FACTS față de HEAD, confirmă exact strategia item IDs și meniul, notează ADR pentru variații + snapshot storage; rulează baseline CI/smoke. Fără features.

PR 1 — Feed Core: ADC_Feed_Module, autoload, schema proprie, tab Catalog > Feeds, normalized Woo catalog, Google profil, RSS writer, feed config CRUD, snapshot server, Action Scheduler grup adc-feeds, teste + version/release checks.

PR 2 — Profiles: Meta + TikTok Commerce, mapping de variații, prices/enum/brands, diagnostics channel-specific, golden fixtures.

PR 3 — Custom Builder: field registry, custom mapping și transformări declarative, UI editor/preview, export JSON/CSV/XML/TSV, template import/export validat.

PR 4 — Smart Metrics & Rules: ADC_Feed_Metrics read-only pe adc_analytics_products_daily/adc_analytics_traffic, gating, agregare corectă netă/monedă/site date, scoruri per părinte, Top Sellers/New/Most Viewed/Low Sellers/Trending; fără tabel nou de analytics sau rerun arbitrar de comenzi Woo; teste HPOS/refund/gates.

PR 5 — Smart Distribution: segment labels + subfeeds + scope per categorie/pagină configurată, calendar regenerare, UX și rapoarte diffs.

PR 6 — Hardening: 10k/100k performanță, security/SSRF, cron failures, snapshot rollback, WP-CLI utility, user guide, migration checks.

Pentru fiecare PR agentul trebuie să furnizeze: fișiere modificate, schema de migrare, teste și rezultate, benchmark când e relevant, comportament previzibil la dezactivarea WooCommerce, changelog, limitări și decizii tehnice. Nu atinge componente funcționale nerelevante.
13. Referințe verificate pentru implementare

    Google Merchant Center product specification: https://support.google.com/merchants/answer/7052112?hl=en
    Google custom labels: https://support.google.com/merchants/answer/6324473?hl=en
    Google RSS 2.0 feed: https://support.google.com/merchants/answer/14987622?hl=en
    Google changes 2026–2027: https://support.google.com/merchants/answer/16989427?hl=en
    Meta Catalog Fields: https://developers.facebook.com/documentation/ads-commerce/commerce-platform/catalog/fields — direct page inaccessible at redactare, deci revalidează live la implementare; snapshot din 2025:
    https://github.com/emeraldtarek/meta-ads-api-docs-md/blob/main/full/commerce-platform__catalog__fields.md
    TikTok Commerce Catalog Product Parameters: https://ads.tiktok.com/help/article/catalog-product-parameters?lang=en
    TikTok Catalog API: https://business-api.tiktok.com/gateway/docs/index?doc_id=1740665197662210
    TikTok events/cataloage: https://ads.tiktok.com/help/article/about-parameters?lang=en
    WooCommerce HPOS integration: https://developer.woocommerce.com/docs/features/orders/high-performance-order-storage/recipe-book/
    WooCommerce order queries: https://developer.woocommerce.com/docs/features/orders/wc-get-orders/
    Action Scheduler API: https://actionscheduler.org/api/

Instrucțiune finală pentru agent

    Implementează această specificație în repo-ul existent, nu crea un plugin separat. Întâi auditează arhitectura și raportează gap-urile reale. Nu rescrie consent/analytics. Păstrează compatibilitatea și ID-urile existente; dacă se impune migrare, propune-o explicit. Construiește incremental, cu PR-uri independente și teste. În caz de conflict între acest document și codul existent, explică incompatibilitatea înainte de alegerea soluției. Prioritatea este un modul feed robust, compatibil WooCommerce/HPOS și un Smart Engine determinist și verificabil.

A. Repository sources — linkuri verificabile (audit 20.10.2026)

    Bootstrap, v2.2.4:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/adc-marketing.php
    Registry:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/class-adc-marketing.php
    Autoloader:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/core/class-adc-autoloader.php
    Shell:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/admin/class-adc-admin-shell.php
    Analytics schema:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/analytics/class-adc-analytics-schema.php
    Commerce pipeline:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/analytics/class-adc-analytics-commerce.php
    Store:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/analytics/class-adc-analytics-store.php
    Privacy gates:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/analytics/class-adc-analytics-settings.php
    Traffic dimension:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/analytics/class-adc-analytics-traffic.php
    Existing product report:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/analytics/class-adc-analytics-reports.php
    Item IDs:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/includes/tracking/class-adc-event-builder.php
    Build allowlist:
    https://github.com/dany547/adc-cookies-commerce-hub-wordpress/blob/main/bin/lib/build_release.py

Stare: nu s-au modificat fișiere pe GitHub; aceasta este specificație adaptată pentru agent, nu un PR implementat.
