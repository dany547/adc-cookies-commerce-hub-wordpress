# Changelog

Toate modificările notabile ale acestui proiect sunt documentate aici. Formatul urmează
[Keep a Changelog](https://keepachangelog.com/ro/1.1.0/) și proiectul respectă
[SemVer](https://semver.org/lang/ro/).

Sursa unică autoritativă pentru versiune este antetul `Version:` din
`adc-marketing.php`. Constanta `ADC_MARKETING_VERSION`, `Stable tag:` din
`README.txt` și primul entry din acest fișier se sincronizează prin
`bin/version.sh` (vezi README.md → *Versioning*).

Note despre date: `bin/version.sh bump` inserează intrarea nouă ca
`## [X.Y.Z] - în lucru`; `check` compară doar numărul de versiune, nu data.
Înlocuiește `în lucru` cu data UTC a publicării (`date -u +%F`) în același
commit/tag de release — workflow-ul `version-bump.yml` nu rescrie dată; o face
responsabilul de release înainte de tag. Intrările viitoare `în lucru` rămân
neatinse până la publicare.

## [2.7.8] - 2026-12-23

### Reparat
- Tracking: endpoint-ul public `/event` respinge `event_id` care conțin `.` (ex. `purchase.<id>`), rezervate evenimentelor de server; un eveniment de browser nu mai poate ocupa cheia unică și bloca conversia reală.
- Outbox: programarea joburilor Action Scheduler / WP-Cron este verificată, eșecurile sunt logate cu id-ul rândului, iar rândurile `pending` rămase fără acțiune sunt reprogramate de o măturare la 15 minute (`adc_outbox_sweep`), cu lot limitat și fără dublarea acțiunilor deja în așteptare.
- Outbox: `pending` cu `scheduled_at` mai vechi decât fereastra de retenție sunt șterse la purge; rândurile reîncercate manual rămân (au `scheduled_at` nou).
- Consimțământ marketing: bifa nebifată la checkout nu mai retrage un acord existent — scrie `no` doar pentru utilizatorii fără nicio preferință anterioară; retragerea rămâne explicită din cont/admin. Checkout-ul și pagina „Marketing” din cont scriu prin același serviciu (`ADC_Channel_Consent::save`), iar datele se actualizează doar când valoarea se schimbă (yes→no înregistrează data retragerii).
- Export marketing: utilizatorii sunt citiți în loturi de 500 (fără `number=-1`), cu eliberarea cache-ului per utilizator — CSV-ul nu mai poate fi trunchiat de timeout/memorie pe magazine mari.
- Updater: actualizarea este refuzată dacă `wc_requires` din release cere o versiune WooCommerce mai nouă decât cea instalată.
- Consent REST: `policy` este plafonat la versiunea curentă de politică.
- WooCommerce activat doar la nivel de rețea (multisite) este detectat corect.
- Admin: eliminat hook-ul inexistent `in_footer`.

### Teste
- Gate-ul `bin/smoke.sh` include testele care lipseau (`admin-shell-assets`, `dispatcher-consent`, `frontend-config`, `matching-gate`) și teste noi pentru recuperarea outbox-ului, sincronizarea consimțământului checkout/cont, paginarea exportului, plafonul `policy` și detecția WooCommerce în rețea.

### Note
- Utilizatorii care aveau deja `_adc_marketing_consent = no` cu canalele e-mail/SMS pe `yes` (scrise de versiunile anterioare la checkout cu bifa nebifată) rămân în lista „fără consimțământ” până la o actualizare explicită din cont; nu se face conversie automată.
- Amânate în backlog: baza de TVA la reducerile de bundle și sigilarea `env_auth`/`env_preview` din setările GTM.

## [2.7.7] - 2026-11-13

### Modificat
- Banner promo: padding-ul interior este acum același 24px pe toate taburile (referința din pagina Consimțământ), în loc să se micșoreze la 12px pe taburile migrate; și distanța text–CTA și spațiul de sub titlul paginii sunt identice în ambele zone de conținut.

### Reparat
- Spațiere: taburile nemigrate încă pe shell-ul vechi adăugau un inset suplimentar de 24px (și un fundal gri) în jurul bannerului promo și al cardului; acum ambele pornesc de la aceeași margine ca pe Prezentare/Rapoarte, deci coloanele coincid pe toate taburile.
- Spațiere: bara de salvare sticky stă exact pe coloana de conținut, aliniată cu cardul, pe ambele zone (înainte ieșea asimetric pe taburile migrate).

## [2.7.6] - 2026-11-13

### Adăugat
- Prezentare: panou „Statistici” cu grafice pentru citire rapidă — donut consimțit/neconsimțit cu procent central, bare Email/SMS pe canal și un grafic de activitate magazin (cereri estimate pe zi din trafic sau comenzi plătite + venit brut din commerce), plus KPI „Rată consimțământ”. Datele vin din preferințele utilizatorilor (cache 5 min) și din layer-ul de rapoarte; stări goale oneste când nu există date.
- Interfață admin v3: shell cu topbar (logo Light/Dark), taburi canonice (Prezentare, Consimțământ, Cookies, Tracking, Feeduri, Oferte, Rapoarte, Instrumente, Setări), comutator de temă Luminos/Întunecat persistat per administrator și componente tokenizate (KPI, tabele, notices, chart-uri).
- Oferte: modul de reduceri la cantitate și campanii de discount cu setări independente, bannere de campanie pe sloturi și shortcode-uri.

### Modificat
- i18n: catalogul englez (en_US/en_GB) este complet pentru toate șirurile sursă; interfața nu mai amestecă româna cu engleza pe site-urile cu altă localizare.

### Reparat
- Dark mode: taburile legacy (Feeduri/Catalog, Instrumente — Conflicte/Scanner/Jurnal, chrome-ul Banner, GTM, Platforme, Evenimente custom, Ajutor) folosesc acum tokeni de temă în loc de culori fixe deschise, deci fundalurile, cardurile, badge-urile și warning-urile urmăresc tema Întunecat. Previzualizarea live a bannerului rămâne intenționat deschisă (redă bannerul public).
- Responsive: graficele nu mai forțează scroll orizontal la nivel de pagină pe ecrane înguste (plotul avea o lățime minimă derivată din aspect-ratio + min-height); tabelele lungi stau în zone de scroll. Verificat fără overflow la 320/375/768/1024/1440.
- Responsive: corpul pluginului este fluid pe toată lățimea disponibilă (fără plafonul fix de 1280px), deci răspunde vizibil la redimensionarea ferestrei; layout-urile interne se adaptează prin grile auto-fit și container queries.
- Contrast: CTA-ul din bannerul promo („Talk to Adcelerum”) era invizibil în Dark pe taburile legacy (text alb pe fundal accent deschis); acum folosește text navy pe albastru-deschis (8.43:1), consistent în ambele teme.
- Contrast: textul din tabelele și notice-urile tabului Instrumente (detaliile conflictelor, descrierea scannerului de cookie-uri) urmărește tema și rămâne citibil în Dark.
- Spațiere: distanța dintre bannerul promo și conținutul tabului este acum aceeași (32px) pe toate taburile, nu doar pe Prezentare/Rapoarte.
- Prezentare: graficul de activitate nu mai apare pe un fundal gri în tema Luminos (resetarea stilului de casetă legacy, scoped pe chart-urile v3); sumarul de venit afișează text curat, fără HTML-ul `wc_price()`.

## [2.7.5] - în lucru

### Adăugat
- Feed: bara de progres arată câte produse au fost procesate din total, cu procent, la generarea feedului. Totalul se salvează o dată la începutul rulării (`products_total`, versiunea schemei 3); rulările vechi, fără total, păstrează bara nedeterminată.

### Modificat
- Rebrand afișat: numele plugin-ului devine **Adcelerum Commerce Hub** în antet, în meniul de administrare, în titlurile paginilor, în etichetele din uneltele de confidențialitate și în textele afișate. Slug-ul `adc-marketing`, text domain-ul, prefixele de cod (`ADC_*`, `adc_*`), opțiunile, tabelele, cookie-ul și endpointurile rămân neschimbate, deci nicio instalare existentă nu are nevoie de migrare.

### Reparat
- Tracking: adresa paginii trimisă de browser este acceptată doar dacă are exact aceeași origine (schemă, host, port) ca site-ul, fără credențiale în URL; parametrii și fragmentul sunt eliminate.
- Tracking: cantitatea unui produs într-un eveniment primit din browser este plafonată între 1 și 10000.
- Tracking: evenimentele standard dezactivate în setări nu mai sunt trimise către integrările server-side; evenimentele personalizate rămân pe regula lor proprie.
- GTM: credențialele de preview (gtm_auth / gtm_preview) nu mai ajung la vizitatori în configurația publică, în loader sau în snippet; doar administratorul autentificat le primește.
- Secrete: valorile salvate sunt criptate cu criptare autentificată (sodium secretbox sau AES-256-GCM), fără variantă de rezervă cu Base64; valorile vechi `enc1:` rămân citibile, iar secretele existente nu mai sunt re-criptate la fiecare salvare.
- Confidențialitate: exportul și ștergerea datelor din jurnalul de consimțământ și din snapshot-urile comenzilor sunt paginate complet, cu `done` corect; metadatele cookie sunt exportate o singură dată, pe prima pagină.
- Feeduri: proba de storage nu mai rulează la fiecare afișare a taburilor; rulează prin cron zilnic și rezultatul este păstrat 24 de ore.
- Dezinstalare: toate evenimentele programate (feeduri, statistici de produs) sunt anulate, inclusiv la dezinstalare.

## [2.7.4] - în lucru

### Modificat
- Tabul Feeduri: textul introductiv duplicat a fost eliminat, iar descrierea tabului enumeră doar destinațiile disponibile (Google Shopping, Meta și TikTok).

## [2.7.3] - în lucru

### Reparat
- Feed, pasul 3: categoriile magazinului nu se puteau încărca pe site-urile cu verificare de nonce pe header. Cererea REST de categorii trimite acum `X-WP-Nonce`, iar nonce-ul nu mai apare în query string. La 401/403 apare mesajul de sesiune expirată în loc de eroarea generică.

## [2.7.2] - în lucru

### Adăugat
- Feed, pasul 3: maparea categoriilor Google se face printr-un dropdown cu căutare. Taxonomia vine cu pluginul și se încarcă leneș (la prima deschidere a unui dropdown sau când browserul e liber), nu la intrarea în pas. Numele categoriilor urmează limba site-ului (`ro_*` → română, altfel engleză).
- Feed, pasul 2: opțiune nouă per feed, „Include doar produsul principal (fără variabile)”. Când e bifată, feedul conține un singur rând pentru fiecare produs variabil, iar selectul „Prețul din variații” (cel mai mic / cel mai mare) stabilește prețul afișat.

### Modificat
- Pasul 3 „Setări destinație” e rearanjat pe trei coloane (categorie din magazin / categorie Google / stare), cu controale de aceeași înălțime. Tabelul de parametri a trecut sub „Setări avansate”.
- Feedurile existente păstrează comportamentul de dinainte (`variants = all`).

## [2.7.1] - 2026-11-11

### Modificat
- Butonul flotant „Cookie-uri” a fost eliminat de pe site. Vizitatorii redeschid preferințele din shortcode-ul `[adc_cookie_preferences]` (alias: `[adc_consent_settings]`), plasat de administrator într-o zonă vizibilă a paginii. Linkul are o iconiță SVG decorativă, este accesibil de la tastatură și, dacă pagina de cookie-uri lipsește, folosește pagina Politicii de confidențialitate.
- Tabul Banner explică noul mod de redeschidere a preferințelor și indică shortcode-urile.
- **Pro Support** apare acum doar în rândul pluginului din pagina Pluginuri, lângă Setări; a fost scos din navigația și din tabul Setări ale pluginului. În interfața pluginului rămâne doar bannerul care se poate închide.

### Eliminat
- Opțiunea „Buton flotant” din tabul Banner a fost înlocuită cu explicația despre shortcode. Setarea `show_floating_button` nu mai are efect: nu mai apare în admin și nu mai afișează niciun buton, dar valoarea rămâne salvată în setări.

### Reparat
- După închiderea preferințelor sau ascunderea bannerului, focusul nu mai rămâne pe un element ascuns. Se restaurează pe elementul de origine doar dacă este încă disponibil; altfel se mută pe un link de preferințe din pagină sau pe zona principală.

## [2.7.0] - 2026-11-11

### Adăugat
- Tab nou **Evenimente custom** în Măsurare: reguli fără cod, cu declanșatoare click, trimitere de formular (CF7, WPForms, Elementor, cupon WooCommerce), element vizibil, adâncime de scroll și timp petrecut pe pagină. Presetări pentru `tel:`, `mailto:`, WhatsApp, descărcări și linkuri externe; parametri statici și token-uri sigure, fără date personale. Fiecare regulă are o categorie de consimțământ (statistici sau marketing). Evenimentele sunt trimise în dataLayer și, opțional, pe server către GA4, sGTM și Meta.
- **Selector vizual**: alegi elementul direct pe site, într-un iframe de același origin. Accesul are un token de 10 minute și este doar pentru administratori. Selectorul propune variante de selector grupate, are un test de potriviri și moduri Selectează, Navighează și Îngheață.
- Baza scannerului de cookie-uri include acum cookie-uri ale unor pluginuri frecvente (Jetpack/Tracks, Mailchimp, Hotjar, Clarity, Stripe, Cloudflare, Polylang, Wordfence și altele), cu durate. Scannerul afișează o notificare că unele cookie-uri nu vor fi recunoscute automat.
- **Feed Manager**: selector de taxonomie Google pentru produse, progres real al generării și generare pe tranșe. Produsele excluse sunt raportate în diagnostic.
- Tabelul de cookie-uri, afișat prin shortcode, folosește ca fallback pagina Politicii de confidențialitate din WordPress când pagina de cookie-uri lipsește.

### Modificat
- Cookie-urile `tk_*` (Automattic / Tracks) sunt acum clasificate ca statistici sau marketing, nu ca „necesare”.
- În modul de selecție vizuală nu se încarcă tracking-ul pluginului, ca să nu fie trimise evenimente în timpul alegerii elementului.

## [2.6.2] - 2026-11-10

### Adăugat
- Pe pagina **Pluginuri**, în rândul pluginului (lângă „Dezactivează”) apar acum **Setări** — deschide indexul de setări al pluginului — și **Pro Support** (îngroșat), care deschide într-un tab nou pagina de contact adcelerum.ro. Linkurile sunt vizibile doar utilizatorilor cu `manage_options`, iar linkurile native WordPress rămân neschimbate.

## [2.6.1] - 2026-11-10

### Adăugat
- Tab nou **Conflicte**: detectează pluginurile de tracking activate, containerele GTM și pixelii Meta/TikTok încărcați de alte pluginuri sau de temă, cu rescanare la cerere.
- Tab nou **Setări**: index al tuturor zonelor de setări ale pluginului cu starea fiecăreia (activ/inactiv) și link **Pro Support** către pagina de contact adcelerum.ro.
- Suport GPC (Global Privacy Control): semnalul de „nu vinde sau nu partajează datele mele” este citit din browser, iar marketingul este limitat (clamp) la citire — afișare, pixeli și trimiterea evenimentelor.

### Modificat
- Rebrand **ADC eCOMM Hub**: numele afișat în antetul pluginului și în meniul de admin; slug-ul (`adc-marketing`) și text domain-ul rămân neschimbate.
- GTM mutat din Integrări în tabul **Platforme**, împreună cu containerul web și cel server.
- Design admin: rânduri unificate (etichetă + control + descriere + help), avertismente contextuale lângă comutatori, paragrafele lungi de confidențialitate sunt mutate în modale de help cu buton de copiere.
- Sanitizoarele pentru cele 7 grupuri de setări: o cheie absentă dintr-o salvare păstrează valoarea stocată; până acum o salvare parțială golea restul grupului.

### Fixat
- ID-ul containerului GTM nu se salva: o scriere parțială golea `container_id`, `mode` și `env` la salvarea din tabul Platforme.
- Valoarea GPC citită în JS, Consent Mode, `ADC_Consent::current()` și fallback-ul dataLayer nu era limitată (clamp).
- Detector de conflicte: răspunsul HTTP scanat este limitat la 2 MB, comentariile HTML nu mai generează semnale false, TikTok este detectat prin `pixel_code`, iar tabul Conflicte degradează la un mesaj (nu la o eroare fatală) când clasa detectorului lipsește.
- Cataloagele de traduceri au fost reconstruite: 22 de șiruri noi (taburile Conflicte/Setări, modalele Analytics, bannerul) au primit prima traducere în engleză; șirurile eliminate prin redesign au dispărut din .pot.

## [2.6.0] - 2026-11-08

### Adăugat
- Smart Feed: feeduri de produse selectate după statisticile colectate (best sellers, cele mai vizualizate, adăugate des în coș, interes mare cu cumpărare scăzută), cu perioadă 7/14/30/90 zile, etichetă automată (`custom_label_0` / `internal_label`) și reîmprospătare manuală, orară, zilnică sau săptămânală. Un feed smart nu se publică gol: la eșec rămâne ultimul snapshot.
- Statistici per produs (opt-in, oprit implicit): vizualizări, add_to_cart, begin_checkout și achiziții, doar agregat zilnic, fără IP sau ID de vizitator, numărate numai cu consimțământul pentru statistici. Text de politică de confidențialitate RO/EN, retenție configurabilă, schema DB v2.
- Achizițiile se numără o singură dată pe comandă plătită (HPOS), cu retry la eșecuri tranzitorii; colectare limitată per metrică/produs, token zilnic, `begin_checkout` o dată per sesiune WooCommerce.

### Modificat
- Migrarea verifică și repară indexul UNIQUE `(day, product_id)` înainte de a avansa versiunea DB.

## [2.5.0] - 2026-11-07

### Adăugat
- Catalog ▸ Feeduri: feeduri de produse pentru Google Shopping, Meta și TikTok, cu wizard în 4 pași (destinație și format, produse, setări per destinație, verificare și publicare). Meta și TikTok au condiție, marcă implicită și, pentru Meta, până la 5 etichete interne; CSV poate fi exportat compatibil cu Excel.
- Snapshot-uri protejate: fișierele feedului sunt .php cu `exit` la început și se servesc doar prin adresa `/adc-feed/…`. Tabul afișează dacă protecția a fost confirmată automat pe server, iar în caz contrar spune că verificarea nu a putut confirma protecția.
- Validatoare pentru Google, Meta și TikTok, cu rezultate separate pe erori și avertismente.
- Listă de parametri per feed: rând pe parametru, doar cei obligatori ai platformei sunt precompletați, restul se adaugă din dropdown; fiecare are sursă (câmp nativ, atribut, taxonomie, meta, valoare fixă, șablon, mapare categorii) și transformări; previzualizare pe 5 produse.
- Opțiune „Omite produsele invalide”, acțiune „Editează” pe feed, cerințele Catalog în Jurnale, protecție implicită CSV împotriva formulelor, mesaje traduse după limba utilizatorului.
- Diagnostic per feed: ultima rulare, erorile în roșu și avertismentele în galben, pliabile, cu etichete în română pentru codurile cunoscute.
- Cerințe afișate în tab: extensiile PHP necesare și starea stocării.
- Banner: butoanele Accept și Refuză au același stil implicit; fontul poate urma tema activă (opțiunea „theme”) sau fontul de sistem.
- Traduceri en_US și en_GB pentru toate șirurile PHP ale pluginului.

### Modificat
- Butoanele din banner sunt afișate inline.
- Feedurile sunt disponibile doar cu WooCommerce activ; fără WooCommerce, tabul arată pașii de instalare sau activare.

## [2.4.3] - 2026-11-07

### Modificat
- Panoul admin este fluid pe lățime: wrapperul nu mai are plafon fix, iar header-ul, promo-ul, navigația și conținutul au aceeași lățime; secțiunile se adaptează la lățimea containerului.
- Grupul „Consimțământ” se numește „Cookies” (navigație și meniul din stânga); slug-urile rămân neschimbate.
- Headerul afișează o descriere scurtă a modulului în loc de titlul vizibil.
- Pe paginile pluginului, footerul WordPress este înlocuit cu o linie discretă.

### Corectat
- Prezentare generală: un `</div>` în plus scotea footerul WordPress din document și îl suprapunea peste conținut.
- GTM nu mai face scroll orizontal pe mobil; titlul din header nu mai e strivit de notificările WordPress.

## [2.4.2] - 2026-11-07

### Modificat
- Navigația din plugin (grupuri și taburi) se adaptează la lățimea containerului: linie derulabilă pe ecrane înguste, două rânduri curate pe lățimi medii, tabul activ rămâne vizibil.
- Spațiere unificată în tot adminul: scară unică de tokeni și reguli de flux în locul marginilor ad-hoc; corectat spațiul dintre „De verificat” și matricea din Platforme.

## [2.4.1] - 2026-11-07

### Corectat
- Banner: previzualizarea live revine într-un container propriu, pe lățime completă, deasupra secțiunilor; nu se mai comprimă într-o coloană îngustă.

## [2.4.0] - 2026-11-07

### Adăugat
- Tab unic „Google Tag Manager" cu două carduri: container web (cu bifă proprie de activare) și Server GTM opțional, cu schemă în 3 pași și stare pe card.
- Tab „Platforme": matrice Meta / GA4 / TikTok × browser / server cu avertismente calculate (dublare, container oprit, credențiale lipsă).
- Rând de stare a canalelor în Dashboard; avertismentele sunt strânse într-un bloc pliabil.
- Submeniuri în meniul din stânga al WordPress pentru fiecare secțiune principală, cu evidențiere corectă.
- Indicator „Modificări nesalvate" și avertizare la părăsirea paginii.
- Banner Adcelerum în antetul adminului, logo dreptunghiular nou.
- Banner de consimțământ: secțiuni pliabile (Conținut · Aspect · Categorii) și previzualizare sticky.

### Modificat
- Pluginul apare consecvent ca „Adcelerum Commerce Hub" în admin.
- „Testează conexiunea" folosește valorile curente din formular, fără să le salveze.
- URL-ul containerului server se setează doar în tabul Google Tag Manager; lista de cookie-uri se gestionează doar în Scanner.
- Retenția datelor Analytics este într-un bloc pliabil; texte de admin rescrise, fără prefixe repetate.
- Optimizări responsive pentru panoul admin pe mobil.

### Corectat
- Bifele din admin (Server GTM, Meta, GA4, TikTok, Potrivire avansată, Jurnale) apăreau inversate față de starea reală.

## [2.3.1] - 2026-10-20

### Adăugat
- Baza de cookie-uri cunoscute este extinsă cu Open Cookie Database (Apache-2.0, ~2240 de cookie-uri), inclusă offline în plugin; sursa e marcată ca sugestie în tabul Scanner.
- Scanner: „Salvează toate", „Acceptă sugestiile" și avertisment la părăsirea paginii cu modificări nesalvate.
- Cookie-uri WooCommerce `sbjs_*` și `tk_*` în baza curată.

### Modificat
- Scanner: „Salvează toate" include și rândurile editate manual (preia categoria sugerată dacă lipsește; rândurile fără categorie sunt raportate, nu ignorate în tăcere).
- Scanner: modificările necomplete din rânduri nu se mai pierd la rescanare sau la salvarea altui rând.
- Inventar cookie-uri (tab Banner): caracterul `|` din descrieri nu mai deplasează coloanele la salvare.

## [2.3.0] - 2026-10-20

### Adăugat
- Scanner de cookie-uri: tab admin care detectează cookie-urile prezente pe site (headere Set-Cookie + scanare din browser, doar nume), bază de cookie-uri cunoscute (WordPress, WooCommerce, Meta, Google/GA4, TikTok), completarea categoriei, furnizorului, descrierii și duratei de către admin, salvare în inventarul bannerului, scanare săptămânală pe server.
- Shortcode `[adc_cookie_table]` pentru pagina Politicii de cookie-uri și avertisment când pagina nu îl conține.

### Modificat
- Inventarul de cookie-uri acceptă nume cu punct (ex. `_pk_id.*`).
- Dezinstalarea șterge opțiunea și cron-ul scannerului.

## [2.2.5] - 2026-10-20

### Modificat
- Banner: butoanele de acțiune stau inline pe toate layout-urile; spațiu între text și butoane la bannerele full width; Accept și Reject au dimensiuni identice (spațiatorul de la Accept a fost eliminat, iar setarea „Spațiu după Acceptă” a fost scoasă).
- Admin: bara sticky de salvare ocupă toată lățimea ferestrei plugin-ului.
- Admin: mesajele de test al integrărilor (skip) sunt afișate în română, nu ca sloguri.

### Corectat
- Previzualizarea bannerului `center_modal` nu mai afișează un artefact în spatele modalului.

## [2.2.4] - 2026-10-20

### Corectat
- Fatal la autentificare: `ADC_Consent::hydrate_on_login()` primea `user_login` (string) în loc de ID.
- Audit al semnăturilor hook-urilor (tracking, analytics, coș WooCommerce) și test de runtime `tests/hook-signatures-test.php` legat în `bin/smoke.sh`.

## [2.2.3] - 2026-10-20

### Adăugat
- Autoloader: suport pentru trait-uri (trait-adc-*.php).

## [2.2.2] - 2026-10-20

### Adăugat
- Contor statistic de trafic anonim și agregat, activabil explicit (Sec-GPC/DNT respectate).
- Componentul info-icon cu modal pentru explicații ale opțiunilor.
- Traduceri en_US și en_GB.

## [2.2.1] - 2026-10-20

### Adăugat
- Pagină Dashboard dedicată pentru statisticile analitice; tab-ul Analytics păstrează doar setările.
- Navigație în două niveluri (Dashboard, Consimțământ, Măsurare, Integrări, Jurnale & Debug), antet cu logo și iconiță de meniu din adc-security.

### Modificat
- Shell de administrare fluid și responsive, butoane unificate, bară Salvează lipicioasă.

## [2.2.0] - 2026-10-19

### Modificat
- **Rebrandire afișată**: numele plugin-ului devine „ADC Cookies & Commerce Hub”
  (antet `Plugin Name`, titlul și meniul din administrare, aria-labels, documentație
  pentru utilizator). Slug-ul paginii `adc-marketing`, text domain `adc-marketing`,
  prefixele `ADC_`/`adc_`, opțiunile, tabelele, endpointurile REST și fișierul principal
  `adc-marketing/adc-marketing.php` rămân neschimbate — fără break de API public.
- `Plugin URI` și `Update URI` indică repository-ul
  `dany547/adc-cookies-commerce-hub-wordpress` (header-ul `Update URI` previne
  coliziunea de slug cu WordPress.org).

### Adăugat
- **Actualizări self-hosted din GitHub Releases** (modul `ADC_Github_Updater`,
  registrul de module din `ADC_Marketing::boot_modules()`): verificare a versiunii
  și instalare din arhiva oficială `adc-marketing-X.Y.Z.zip`, cu manifest
  `update-manifest.json` și sum de control SHA-256. Cererile externe către GitHub
  au loc doar în ecranul „Pluginuri” din administrare și la cron — niciodată pe
  frontendul vizitatorilor; nu se trimite telemetrie.
- **Pipeline de release**: CI (PHP 8.2–8.5 + Node, lint, teste izolate),
  versionare cu o singură sursă autoritativă (`bin/version.sh check|sync|bump`), build
  determinist cu allowlist (`bin/build-release.sh`) și validare (`bin/verify-release.sh`),
  workflow-uri GitHub Actions: `ci.yml`, `release.yml` (trigger pe tag `vX.Y.Z`,
  cu validare înainte de publicare) și `version-bump.yml` (dispatch manual
  patch/minor/major).

### Neschimbat (intenționat)
- `ADC_MARKETING_DB_VERSION` rămâne `1` — această versiune nu modifică schema de bază.

## [2.1.0] - 2026-10-19

### Modificat
- Ordinea implicită a butoanelor bannerului: Acceptă · Setări · Respinge (configurabilă din tabul „Banner consimțământ”).
- Spațiu configurabil între „Acceptă” și celelalte butoane (0–48 px, implicit 16), limitat la 12% din rând.
- Verificare de conformitate a culorilor (proeminența butonului „Refuză”) cu avertisment la salvare.
- Presetul „Culoare brand” nu mai colorează butonul „Refuză”; câmpul „Culoare brand (accent)” se salvează corect la instalări noi.

## [2.0.0] - 2026-10-18

### Adăugat
- Banner de cookie-uri cu Google Consent Mode v2, presetări, layout-uri și culori configurabile.
- dataLayer pentru evenimente de e-commerce, GTM și trimitere server-side (sGTM).
- Integrări opționale: Meta, TikTok, GA4 (Measurement Protocol), sGTM — fiecare gated pe consimțământ.
- Potrivire avansată cu date hash-uite (SHA-256); jurnale și diagnostice în administrare.
- Pagină unică de administrare cu taburi sub meniul plugin-ului.

### Modificat
- Ștergerea de date personale elimină și IP-urile vechi (1.0); dezinstalarea opțională curăță tabelele, opțiunile și programările.
- Consimțământul de la checkout salvează hash SHA-256 al textului afișat și hash cu cheie al IP-ului (IP-ul brut nu se mai salvează).
- Export CSV: neutralizare formule și a prefixelor `+`/`-`; linkuri cu nonce, interval de date validat.

## [1.0.0]

### Adăugat
- Versiunea inițială: checkbox de consimțământ la checkout, preferințe de marketing în contul clientului, mesaj personalizabil, export CSV, vizibilitate în administrare, filtru comenzi.
