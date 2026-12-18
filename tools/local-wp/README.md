# WordPress local pentru teste

Rulează pluginul într-un WordPress real (aceeași versiune ca site-ul live: 7.1.2), cu WooCommerce, fără să atingă staging-ul sau site-ul live.

## Ce trebuie
- Node.js 22+ și Python 3 cu Pillow (pentru capturi și imagini provizorii).
- WordPress 7.1.2: `git clone --depth 1 --branch 7.1.2 https://github.com/WordPress/WordPress.git wordpress`
- WooCommerce 8.7 (cel mai apropiat de 8.7.3 de pe live): arhiva `woocommerce.zip` din release-ul 8.7.0 de pe GitHub, dezarhivată în `wordpress/wp-content/plugins/`.
- Pluginul: copiază `gradina-ielelor-integration/` în `wordpress/wp-content/plugins/`.
- `mu-plugins/` de aici în `wordpress/wp-content/mu-plugins/`.

## Pornire
```
npx @wp-playground/cli@3.1.61 server --port 9400 --php 8.3 --mount-before-install ./wordpress:/wordpress --wordpress-install-mode install-from-existing-files-if-needed --blueprint blueprint.json --login
```
Apoi deschide http://127.0.0.1:9400/ (pagina principală) și http://127.0.0.1:9400/glamping/.

## mu-plugins (numai local, niciodată pe staging sau live)
- `gi-local-setup.php`: activează WooCommerce și pluginul, creează paginile Acasă (hub) și Glamping cu template-urile lor.
- `gi-fake-brw.php`: **imitație** a formularului `[ovabrw_search]`, pentru că OVABRW e plugin comercial și nu e disponibil local. Doar pentru testarea preselectării categoriei.
- `0-gi-debug.php`: scrie avertismentele PHP în `wp-content/gi-php-errors.log`.
- `gi-test-stiluri-straine.php`: cu `?gi_test=stiluri` în adresă, pagina primește stilurile temei vechi, ale Elementor și ale „hoteller-elementor”, în ordinea de pe live, plus steagul de limbă și bara de jos a temei. Fără ele, o pagină poate arăta bine local și stricat pe live (`docs/audit-2026-11-14.md`, „Stiluri străine”).

## Imagini
Pozele reale nu sunt în depozit. `binary-manifest.tsv` din rădăcina proiectului listează fișierele din `assets/images/` (cu ID-urile lor din Google Drive). Local se pot folosi imagini provizorii cu aceleași nume.

## Capturi
```
node tools/shot.js http://127.0.0.1:9400/glamping/ capturi/glamping
python3 tools/slice.py capturi/glamping
```
Produc capturi pe mobil (390 px) și desktop (1440 px) și verifică să nu existe scroll orizontal.

## Testul uneltei „Pregătește paginile” (pluginul 1.3.0)
`test-pregatire-pagini.js` verifică de la un capăt la altul cele patru butoane și „Revino” (creare ciorne, șabloane, text Contact, publicare, idempotență, nonce). Are nevoie de un mu-plugin de test, numai local, `gi-test-reset.php`, care readuce site-ul la starea de pe live (fără paginile noi, șabloane implicite, Contact cu text vechi) la deschiderea adresei `/?gi_reset=1` de un administrator. Rulează cu `node tools/local-wp/test-pregatire-pagini.js`.

## Testul zonei private (pluginul 1.4.0)
`test-1-4-0.js` verifică: aplicarea automată a șablonului galeriei; locurile (pagina publică pe cinci ecrane, cu stilurile străine; poza, tipul, rezumatul, „Mai multe de văzut”, SEO); codul QR din administrare, din listă, din ecranul de printat și din pagina de printat, **citit efectiv cu o bibliotecă de decodare** (jsQR) și deschis dus-întors; accesul (cod de siguranță, cont, editor, abonat); voucherele (valoare, o folosire, 18 luni, cod unic, erori la date greșite, cod QR, aplicare în coș). Are nevoie de biblioteca de test `jsqr` (numai pentru test, nu face parte din plugin): `npm install jsqr`, apoi `NODE_PATH` să includă și folderul ei `node_modules`. Rulează numai pe WordPress-ul local și își șterge datele de probă.
```
NODE_PATH="$(npm root -g):<folder>/node_modules" node tools/local-wp/test-1-4-0.js
```

## Testul galeriei foto (pluginul 1.3.16)
`test-1-3-16.js` verifică pagina „Galerie foto” (15 poze, miniaturi mici, variante mari, descrieri, grilă pe șase ecrane, fără loc gol la final, galeria mărită cu săgeți și Escape), greutatea pozelor, linkul din subsol, rândul din „Pregătește paginile” și, de la un capăt la altul, pasul 2 și „Revino” pe pagina „Galerie foto” (ca pe live: șablon implicit → șablonul galeriei → înapoi), plus corectura „disponibilitate”. Are nevoie de `gi-local-setup.php` (creează pagina; marcajul de configurare local e acum `22`), `gi-test-stiluri-straine.php` și `gi-test-1-3-14.php`.
```
NODE_PATH=$(npm root -g) node tools/local-wp/test-1-3-16.js
```

## Testul pentru telefon și stiluri străine (pluginul 1.3.15)
`test-1-3-15.js` deschide prima pagină, cele cinci oferte și paginile Contact, Despre noi, Regulament & politici pe șase ecrane (telefon îngust, telefon, telefon mare, telefon ținut pe lat, tabletă, calculator), **cu stilurile străine simulate** (`gi-test-stiluri-straine.php`). Verifică: cele trei poze de la intrare pe telefon (și pe un browser mai vechi), niciun titlu sub antet, steagul de limbă liber, bara temei vechi ascunsă, butonul „Rezervă” descoperit, linkurile albe peste fotografii, subsolul, fără derulare pe orizontală.
```
NODE_PATH=$(npm root -g) node tools/local-wp/test-1-3-15.js
```
Pozițiile din antetul temei vechi (produse, blog, coș) nu se pot verifica local, pentru că tema nu e în depozit: se verifică pe paginile reale, numai citire, cu stilurile noi aplicate în browserul de test.

## Testul Zonei echipei (pluginul 1.5.0)
`test-1-5-0.js` verifică căsuța „Administrare” din subsol (cinci pagini, șase ecrane, cu stilurile străine), Zona echipei fără cont (noindex, fără memorie intermediară), autentificarea greșită, administratorul (vouchere cu cod QR citit cu jsQR, copaci și locuri cu poză, echipă, limite), colegul de la vânzări (ce vede, ce nu poate, limitele, REST, wp-admin), parola nouă și „Scoate accesul”, apoi ecranele Zonei pe șase mărimi. Are nevoie de mu-plugin-ul `mu-plugins/gi-test-1-5-0.php` (numai local: se oprește singur pe orice alt domeniu decât 127.0.0.1/localhost; oprește emailurile și are adrese de test care șterg conturi) și de biblioteca de test `jsqr` (numai pentru test). Variabile opționale: `GI_PHP_LOG` (jurnalul de erori PHP al WordPress-ului local), `GI_SHOTS` (folder pentru capturi), `GI_ONLY_FOOTER=1` (numai căsuța din subsol), `GI_ONLY_SCREENS=1` (numai ecranele Zonei).
```
NODE_PATH="$(npm root -g):<folder>/node_modules" GI_PHP_LOG=<wp>/wp-content/gi-php-errors.log node tools/local-wp/test-1-5-0.js
```

`test-1-6-0.js` verifică codul QR al rezervării (pagina de mulțumire, numai pentru comenzi finalizate; cod stabil și unic; QR citit cu jsQR, fără date personale; pagina `/cod-rezervare/<cod>/`: noindex, 404 pentru coduri necunoscute sau anulate; emailul), Recepția (cod scris, text din QR, suma de control greșită, rezervare plătită / la locație / anulată, datele din comandă, ecrane pe patru mărimi), camera (antetul o permite numai pe Recepție; scanare cu o **cameră simulată** de Chromium, care arată codul QR dintr-un film făcut cu `ffmpeg`; refuzul camerei) și contul „Recepție” (vede numai Recepția, fără administrare, fără schimbare de parolă, „Mi-am uitat parola” uniform, Istoric fără date personale). Are nevoie de `mu-plugins/gi-test-1-6-0.php` (numai local), de produsul „Rezervare de probă” (îl pune `gi-local-setup.php`), de `ffmpeg` și de biblioteca de test `jsqr`. Variabile opționale: `GI_PHP_LOG`, `GI_SHOTS`, `GI_TMP`.

```bash
NODE_PATH="$(npm root -g):<folder>/node_modules" GI_PHP_LOG=<wp>/wp-content/gi-php-errors.log node tools/local-wp/test-1-6-0.js
```

`test-1-8-0.js` verifică harta Grădinii și panourile informative: tipurile noi de locuri, încărcarea, înlocuirea și scoaterea planului, poziția unui loc prin apăsare pe plan (și păstrarea ei la o modificare de text), „Ești aici” pe pagina locului (numai cu plan și poziție), pagina publică `/in-gradina/harta/` (puncte, listă pe grupe, ciorne absente, `?aici=`, adresa „harta” rezervată), scrierea simplă (titluri, liste, link-uri, fără `<script>` sau `javascript:`, HTML vechi neschimbat, butoanele), documentul PDF (bifa „are sigla”, fișier fals respins, buton public, înlocuire, ștergere), sigla pe plăcuțele de printat și ecranele pe telefon. Are nevoie de `mu-plugins/gi-test-1-8-0.php` (numai local), de `gi-test-1-5-0.php` și de ImageMagick (`convert`). Variabile: `GI_BASE`, `GI_PHP_LOG`, `GI_SHOTS`, `GI_TMP`.

```bash
NODE_PATH="$(npm root -g):<folder>/node_modules" GI_BASE=http://127.0.0.1:9401 node tools/local-wp/test-1-8-0.js
```

`test-mrz.js` (fără browser, fără WordPress; `node tools/local-wp/test-mrz.js`) verifică citirea zonei de jos a actului (`assets/js/mrz.js`) cu exemplele oficiale ICAO 9303 (pașaport, carte de identitate cu 3 rânduri, act cu 2 rânduri), cifre greșite, intrări nepotrivite, litere mici, „«” în loc de „<”, tot textul pe un rând, acte românești de probă cu CNP calculat, regulile CNP (data nașterii, sex, secol).

`test-1-7-0.js` verifică fișa de cazare și registrul: butonul din Recepție, formularul (adultul k din N, datele din rezervare), citirea actului în browser, semnături (mouse pe canvas), înscrierea și afișarea fișei în română și engleză, tiparul pe o pagină A4 (PDF), greșelile cu păstrarea formularului, al treilea adult, rezervare veche fără cod, contul „Recepție” (poate înscrie, nu vede registrul, nu șterge, nu descarcă), registrul (căutare după nume, CNP, serie; CSV cu protecție la formule; ștergere), setările (prefix, unitate, text GDPR), termenul de păstrare, Istoric fără date personale și ecranele pe patru mărimi. Are nevoie de `mu-plugins/gi-test-1-7-0.php` (numai local), de `gi-test-1-6-0.php`, `gi-test-1-5-0.php`, `gi-test-1-3-14.php` și de produsul „Rezervare de probă”. Variabile opționale: `GI_BASE` (alt port local, ex. `http://127.0.0.1:9401`), `GI_PHP_LOG`, `GI_SHOTS`.

```bash
NODE_PATH="$(npm root -g):<folder>/node_modules" GI_PHP_LOG=<wp>/wp-content/gi-php-errors.log node tools/local-wp/test-1-7-0.js
```

## Testul cookie-urilor (pluginul 1.9.0)
`test-1-9-0.js` verifică bannerul de cookie-uri (prima vizită, „Refuz”, „Statistici”, retragerea, cookie vechi sau stricat, tastatura, telefonul), faptul că Tag Manager nu se încarcă înainte de acord și se încarcă după, ordinea din `dataLayer`, plasa de siguranță pentru codurile vechi (Facebook, TikTok, Analytics, Tag Manager), HTML-ul identic pentru toți (cache), Zona echipei fără banner și setările. Are nevoie de `mu-plugins/gi-test-1-9-0.php`. Cererile către Google, Facebook și TikTok sunt interceptate: nu pleacă nimic în afară. NUMAI LOCAL (se autentifică cu admin/password și schimbă opțiunile pluginului; la sfârșit le pune la valorile implicite).

`test-1-11-2.js` verifică invitația „Vino să vezi Grădina pe viu” de pe pagina unui loc din Grădină: ordinea (după text, înaintea „Mai multe de văzut”), sezonul (numai când Camping, Glamping și Bungalow au același, un singur punct, text scris ca text, nu ca HTML), varianta pentru cine vine din codul QR (`utm_source=qr`), absența din plată (`?din=plata`) și la printare, pe 5 ecrane (lățimea coloanei de text, butoane ≥ 44 px) și proba butonului fix „Rezervă” cu și fără atributul `data-gi-book`. Are nevoie de `mu-plugins/gi-test-1-10-0.php` și `gi-test-1-11-2.php` (numai local). Variabile: `GI_BASE`, `GI_PHP_LOG`, `GI_SHOTS`.

`test-1-11-3.js` verifică prețurile de cazare de pe site (mărite cu 10%, rotunjite la 5 lei, 16.12.2026): fiecare preț nou apare unde trebuie (cardurile de pe prima pagină, tabelele și întrebările „Cât costă o noapte?” de pe Glamping, Bungalow, Camping, exemplul 90 + 2 × 35 = 160), niciun preț vechi nu mai apare (nici cu „de lei”, „RON” sau spațiu fix, nici în JSON-LD), garanția de 50 de lei și „cu 10% mai mare” din Regulament rămân neatinse, scanare a codului sursă, versiunea. La o nouă indexare, se actualizează tabelul de valori din test. Variabile: `GI_BASE`, `GI_PHP_LOG`.

`test-coordonate.js` (1.11.4) verifică linkurile „Deschide în Google Maps” spre coordonatele porții (45.71818, 24.81233; proprietarul, 18.12.2026): secțiunea „Cum ajungi” a celor cinci pagini de ofertă, pagina Contact (local, textul din `gi-local-setup.php`; marcajul local e `22`, ca pagina să primească textul nou), sursa `content/pagini/contact.html`, linkul „Sâmbăta de Sus, Brașov” din subsol (prima pagină, ofertele, Contact; telefonul și emailurile de pe același rând neschimbate), adresa citită (`query=45.71818,24.81233`) și că sursa pluginului nu mai are nicăieri căutarea după nume. `geo` din datele structurate se verifică în `test-1-3-14.js`. Variabile: `GI_BASE`, `GI_PHP_LOG`.

`test-early-booking.php` (fără WordPress, `php tools/local-wp/test-early-booking.php`) verifică early booking-ul 2027 pe bucăți: treptele după ora României sub patru fusuri orare ale serverului, miezul nopții (UTC și București), prima zi, următoarea schimbare de treaptă, perioada de ședere (prima și ultima noapte, plecarea pe 1 octombrie), validarea treptelor și a setărilor, sumele scrise românește, textele benzii, ale prețurilor și ale condițiilor „Oferte 2027” la fiecare treaptă, diacriticele cu virgulă.

`test-1-11-4.js` verifică early booking-ul în WordPress: implicit oprit; fiecare treaptă și miezul nopții la București (și cu serverul pe UTC); sejur în afara sezonului 2027, după 30 septembrie, cu o noapte în aprilie; etichetele „Check in” / „Check out”; produse care nu sunt cazări, subcategorii, camping, glamping cu pat suplimentar (în prețul rândului și ca rând separat), coș mixt; vouchere din Zona echipei (900 lei pe 900 → plata 0 și mesajul despre cei 225 lei, 500 lei, 10%; la −15% pe 19 lei, voucher de 19 lei sau 100% → exact 0), cumulul oprit, alte coduri (blocare, scoatere, cumul), plata în locație și metodele online alese de mână; comutatorul, treptele schimbate, prima zi; banda (texte pe trepte, link, poziție, memoria LiteSpeed până la schimbarea treptei, dispariția după 15 martie, pagină veche citită mai târziu); prețurile de pe Glamping, Bungalow, Camping; codurile scurte; capturi pe telefon (360, 390) și calculator (1440) fără derulare pe orizontală; pagina coșului și comenzi reale (online 675 lei cu rândul −225, la locație 900, voucher 900 → 0 și voucher „folosit”); finalizarea prin Store API (pagina cu blocuri) după metoda de plată din cerere; ecranul Setări → Early booking (greșeli respinse, prețuri de peste 1000 de lei păstrate). Pune coșul și finalizarea clasice (ca pe live) și are nevoie de `mu-plugins/gi-test-1-11-4.php` (numai local: ceas de test prin cookie, metodă de plată de probă, produse de probă, emailuri oprite). Variabile: `GI_BASE`, `GI_PHP_LOG`, `GI_SHOTS`. În WordPress Playground, avertismentele PHP ajung în `wp-content/debug.log`.
```
GI_BASE=http://127.0.0.1:9400 GI_PHP_LOG=<wp>/wp-content/gi-php-errors.log GI_SHOTS=<folder capturi> NODE_PATH=$(npm root -g) node tools/local-wp/test-1-9-0.js
```

## Testul panoului de rezervări (pluginul 1.12.0)
`test-1-12-0.js` verifică Zona echipei → **Rezervări**: setările calendarelor (numai administratorul; linkul refuzat fără https; un link al cărui server nu răspunde la DNS se salvează și apare „nu răspunde”; adresele care duc în rețele interne refuzate, și prin redirecționare; linkul salvat ascuns și ținut numai în setări), citirea calendarelor iCal (Airbnb „Reserved” / „Not available”, Booking „CLOSED - Not available”, rânduri „împăturite”, fus orar, evenimente vechi lăsate deoparte, același UID de două ori, calendar care nu răspunde), „oglinzile” Booking (zile închise care acoperă rezervări din altă sursă: nu apar de două ori, nu sunt „Nou”, nu trimit email; cele mai lungi = „Verifică”, portocaliu), prima citire fără „Nou” și fără emailuri, rezervarea nouă cu „Nou” și email fără date personale, rezervarea la telefon (validare, avertisment, anulare, „Șterge de tot” numai pentru administrator), **rezervarea dublă** (roșu sus și în grilă, email), capacitatea depășită de comenzile fără unitate, unitatea din comandă numai după numele exact, lista comenzilor de pe site făcută numai în fundal, ecranele Astăzi / Acum / 14 zile / Ocupare fără derulare pe orizontală, recitirea la deschidere (numai calendarele mai vechi de 5 minute), „Actualizează acum” cel mult o dată pe minut, bugetul citirii (calendarele necitite își păstrează starea), lacătul atomic, ETag (304), pauza după 429 / 500 (dublată, „reîncerc la”), cel mult 2 redirecționări, limita de ~6 s pe cerere, ștergerea automată a datelor clienților după N zile, exportul și ștergerea datelor personale (uneltele WordPress), copia de test (fără citiri singure și fără emailuri), programarea la 5 minute și curățenia zilnică (și oprirea lor la dezactivare), drepturile (Vânzări numai grila, fără butoane, refuzat de server la orice formular și la orice citire a calendarelor chiar cu cod de siguranță valid; Recepție și managerul fără sume, fără setări și fără ștergere) și istoricul fără date personale. Calendarele de probă sunt inventate, se servesc local și se șterg la final, ca și comenzile, conturile și rezervările de probă.

Are nevoie de `mu-plugins/gi-test-1-12-0.php` (lasă pluginul să citească `http://127.0.0.1:9411/` și `:9412/`, inventează nume de servere `*.gi-test.invalid` pentru DNS și rețele interne, ține minte emailurile fără să le trimită) și de un server de fișiere pe portul 9411. Portul 9412 trebuie să fie liber: testul pornește acolo un server mic (redirecționări, ETag, 429, 500, răspuns lent). Pe durata testului (de la `rz_reset` până la `rz_gata`), WP-Cron nu pornește singur: testul rulează el programările, ca o citire din fundal să nu se amestece în verificări. Site-ul principal e dat de constanta `GI_SITE_PRINCIPAL` (aici `127.0.0.1`, pusă de mu-plugin).
```
mkdir -p /tmp/gi-ics && python3 -m http.server 9411 --bind 127.0.0.1 --directory /tmp/gi-ics &
GI_ICS_DIR=/tmp/gi-ics GI_SHOTS=capturi/rezervari GI_PHP_LOG=wordpress/wp-content/debug.log NODE_PATH="$(npm root -g)" node tools/local-wp/test-1-12-0.js
```
Cu `GI_SHOTS`, capturile (390 și 1440 px) se fac cu `tools/shot.js`, care primește cookie-urile contului prin `GI_SHOT_STATE` (un fișier „storageState” Playwright). Cu `GI_KEEP=1`, datele de probă rămân (pentru depanare).

## Testul citirii calendarelor, fără WordPress (pluginul 1.12.0)
`test-calendare-parse.php` rulează numai cu PHP și verifică cum citește pluginul un calendar Airbnb sau Booking (iCal): cele trei feluri de rezervări, calendarul gol și, mai ales, că un calendar tăiat, prea mare sau stricat dă eroare în loc să fie luat drept „calendar gol” (altfel toate rezervările unității ar fi socotite anulate).
```
php -d memory_limit=1G tools/local-wp/test-calendare-parse.php
```
