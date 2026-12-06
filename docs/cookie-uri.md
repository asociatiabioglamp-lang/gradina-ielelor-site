# Cookie-uri și măsurare (pluginul 1.11.0; construit ca 1.9.0, unit cu 1.10.1)

Cerere de la proprietară (21.11.2026): „implementează să afișeze ok”. Site-ul măsura vizitele (Google Analytics, iar pe paginile vechi și Facebook și TikTok) fără să ceară acordul vizitatorului. De la 1.9.0 apare un banner, iar măsurarea pornește numai după acord.

**Validare juridică:** textele bannerului și pagina „Cookies” au fost **validate de jurist** (comunicat de proprietară, 06.12.2026, fără modificări cerute; data și numele juristului nu sunt păstrate aici). Din secțiunea 5 mai rămân de confirmat punctele 3–7 (durata de 180 de zile, transferul către Google, măsurarea numai după acord, GTranslate, Safari), dacă nu au fost incluse în validare.

## 1. Ce vede vizitatorul
- **Prima vizită, pe orice pagină** (și pe cele vechi): un banner mic, jos. Trei butoane: **Accept toate**, **Refuz** (la fel de mari și de vizibile) și **Alege**.
- **Alege** deschide trei rânduri: *Necesare* (mereu active), *Statistici* (Google Analytics), *Marketing* (reclame; azi nu rulează nimic aici). Se salvează cu **Salvează alegerea**.
- Alegerea se păstrează **180 de zile** într-un cookie propriu, `gi_consent`. Apoi se întreabă din nou.
- **Se poate schimba oricând:** linkul „Setări cookie-uri” din subsol, butonul mic rotund de jos, din stânga (pe toate paginile, după ce s-a ales), sau `[gi_cookie_setari]` pus într-o pagină (de exemplu în „Cookies”).
- Dacă retrage un acord: cookie-urile de măsurare (`_ga`, `_gid`, `_fbp` etc.) se șterg, iar pagina se reîncarcă fără ele.
- **Zona echipei** (cu utilizator și parolă) nu are banner și nu măsoară nimic.

## 2. Ce se întâmplă în spate
- Din prima clipă, înainte de orice script de măsurare, pagina spune Google: „totul refuzat” (Google Consent Mode: `analytics_storage`, `ad_storage`, `ad_user_data`, `ad_personalization`, `personalization_storage`; doar `functionality_storage` și `security_storage` rămân acordate, ca la orice site). Alegerea salvată se aplică imediat ce pagina se încarcă.
- **Google Tag Manager nu se încarcă** până când vizitatorul nu acceptă statistici sau marketing. Containerul e cel al asociației (`GTM-5XNZX5QT`), setat în Setări → Grădina Ielelor → *Cookie-uri și măsurare*.
- Bannerul se afișează din JavaScript, nu din PHP: paginile pot fi păstrate în memoria serverului (LiteSpeed), iar HTML-ul e același pentru toți vizitatorii.
- **Orice cod de măsurare scris direct în pagină se scoate** (Tag Manager, gtag, pixel Facebook, pixel TikTok: scripturile, imaginile și iframe-urile lor), pentru că ar rula fără acord. Asta include codul modulului vechi GTM4WP: chiar dacă uiți să-l dezactivezi, el nu mai poate încărca Tag Manager înainte de acord. Tag Manager pornește numai din scriptul bannerului, după acord, și numai o singură dată (dacă un container cu același cod e deja pornit, nu se mai încarcă a doua oară).
- **Atribuirea comenzilor WooCommerce** („de unde a venit clientul”, cookie-urile `sbjs_*`) se pune la statistici: scripturile ei se scot din pagină și pornesc din banner numai după acord pentru statistici, cu aceleași date. Fără acord, comenzile nu mai păstrează sursa vizitatorului. Oprire: filtrul `gi_keep_order_attribution` (nu se recomandă).
- **Cookie-urile de măsurare ale unei categorii neacordate se șterg la prima pagină** (și cele rămase de la vizite mai vechi, de dinainte de banner): statistici = `_ga*`, `_gid`, `_gat*`, `__utm*`, `sbjs_*`; marketing = `_gcl_*`, `_gac_*`, `_fbp`, `_fbc`, `_ttp`, `_tt_*`, `ttclid`. Se șterge numai ce nu s-a acordat (cine retrage doar marketingul își păstrează `_ga`).
- **Memoria serverului (LiteSpeed):** bannerul și codul containerului stau în pagini păstrate de server. La fiecare schimbare reală a setărilor și la prima cerere după o actualizare a pluginului se cere ștergerea ei (`litespeed_purge_all`); dacă un cache nu o primește, se șterge de mână din administrare.
- **Plasa de siguranță:** scriptele cu ID-urile fostului administrator (pixel Facebook `371463157145157`, pixel TikTok `D7P8DJBC77U3CRQJR7P0`, Google Analytics `G-T0Y2TVCYBD`, Tag Manager `GTM-T5L2SC7K`) se scot din toate paginile, indiferent de acord. Vizitele nu trebuie să ajungă în conturi care nu sunt ale asociației. Lista se poate completa din cod, cu filtrul `gi_blocked_tracker_ids`. Când scriptele vechi se scot și din sursă (Module / temă / Elementor), plasa nu mai are ce face.

## 3. Instalarea pe live (proprietara, pas cu pas; numai după „da” al ei)
1. **Copie de siguranță** (Softaculous → Backup), ca la fiecare versiune.
2. Încarcă arhiva `gradina-ielelor-integration-1.11.0.zip` (WordPress → Module → Adaugă modul → Încarcă modul). Dacă dă „403 Forbidden”, vezi alternativa prin cPanel din `docs/lansare.md`.
3. **Setări → Grădina Ielelor → Cookie-uri și măsurare:** trebuie să scrie codul `GTM-5XNZX5QT`. Dacă apare „✗ încă activ” la GTM4WP, **dezactivează GTM4WP** (Module → Module instalate → GTM4WP → Dezactivează; nu-l șterge încă). Codul lui din pagină se scoate oricum de banner, dar nu mai are rost să rămână.
4. **Verificare într-o fereastră privată:** deschide `gradina-ielelor.ro`. Trebuie să apară bannerul. Apasă **Accept toate**, apoi în Google Analytics → Rapoarte → Timp real trebuie să apară vizita ta. După **Refuz** nu trebuie să apară nimic.
5. **Claude verifică din afară** (numai citire): codul Tag Manager nu apare în HTML-ul paginilor, apare bannerul, codurile vechi sunt scoase.
6. **Revenire (dacă ceva nu merge):** Setări → Grădina Ielelor → debifează „Afișează bannerul de cookie-uri” (bannerul dispare, Tag Manager nu se mai încarcă de aici) și reactivează GTM4WP; sau instalează din nou arhiva 1.10.1 din Release-ul `v1.10.1` (1.8.0 nu mai e potrivită: ar scoate și „Pagini ușoare” și calendarul de căutare).

**Atenție la copiile de test (staging):** implicit, pluginul pune codul Tag Manager al asociației (`GTM-5XNZX5QT`) și bannerul pornit. Pe o copie de test, golește câmpul „Cod Tag Manager” înainte să te uiți pe ea (altfel un „Accept toate” de pe copie trimite vizite în contul real de Analytics).

Important: **după instalarea bannerului, Analytics măsoară numai vizitatorii care acceptă.** Numerele vor fi mai mici decât înainte. Așa e corect.

## Verificări înainte de instalare (30.11–01.12.2026, pluginul 1.11.0)
- Ramura `cookie-consent-1-11-0` = `main` (1.10.1) + ramura `cookie-consent-1-9-0`; conflicte numai la versiune, cerințe, setări, opțiuni implicite și changelog (păstrate ambele părți).
- Testele locale pe versiunea unită (WordPress 7.1.2 + WooCommerce 8.7): `test-1-9-0.js` (banner) **117/117**; `test-1-10-1.js` (calendar de căutare, pagini ușoare după șablon, **cookie-uri împreună cu paginile ușoare**: scripturile de atribuire WooCommerce ies din pagină, pornesc numai după „Accept toate”, nu după „Refuz”) **47/47**; `test-1-10-0.js` **95/95**; `test-1-8-0.js` **56/56**; `test-1-3-15.js` **121/121**; `test-1-5-0.js` (Zona echipei, vouchere) **220/220**; `test-consent-strip.php` și `test-calendar-sezon.php` fără WordPress: toate trec.
- Verificare independentă a unirii (agent separat). Constatări corectate: o salvare din alt formular (sau dintr-o filă veche) ar fi oprit bannerul și codul Tag Manager pe tăcute → acum se păstrează valorile când rândul „Cookie-uri” nu e trimis; testul 1.9.0 aștepta numărul versiunii scris în el; revenirea la 1.10.1 (nu 1.8.0); nota pentru copiile de test; teste noi pentru cookie-uri împreună cu paginile ușoare.
- Arhiva: construită de GitHub pe ramura `cookie-consent-1-11-0`, rularea #46509716883, `gradina-ielelor-integration-1.11.0.zip`, 12.408.663 octeți, SHA-256 `215bbdab20a4c20126ac7f45d992297d22c86f590fb39cf8f0d5f809088bd153`; aceeași amprentă la construirea locală cu `tools/build-zip.sh`.
- Nu se poate testa local: comportamentul real al Google Tag Manager și al Google Analytics după acord (hosturile Google nu sunt accesibile din mediul de testare); se verifică după instalare, din afară (codul lipsește din HTML înainte de acord, bannerul apare) și de proprietară (Analytics → Timp real, după „Accept toate”).

## Stare pe live
- **01.12.2026: 1.11.0 instalat pe live** (proprietara: „pune si cookie”, apoi „an actualizat”), din arhiva rulării #46509716883 (SHA-256 215bbdab…d153), după backup. Verificat din afară (ca vizitator nou, pe telefon):
  - `readme.txt` cu „Stable tag: 1.11.0”, `ver=1.11.0` în pagini; pe prima pagină bannerul, scriptul `gi-consent` și Consent Mode „refuzat” implicit sunt în HTML; fără `gtm.js`, fără codul GTM-5XNZX5QT în afara configului bannerului, fără pixel Facebook, TikTok sau `gtag/js`; link „Setări cookie-uri” în subsol; calendarul de căutare limitat la sezon rămâne (`minDate` 01-05-2027, `startDate` 01-05-2027).
  - **Fără nicio alegere:** niciun cerere către Google, Facebook sau TikTok.
  - **„Refuz”:** `gi_consent=1:0:0`, bannerul dispare, `dataLayer` primește „consent update … denied”, nicio cerere către Google/Facebook/TikTok, cookie-urile de măsurare șterse.
  - **„Accept toate”:** `gi_consent=1:1:1`, „consent update … granted”, pornește `gtm.js?id=GTM-5XNZX5QT` (în mediul meu hostul Google e blocat, dar cererea apare), pornesc și cookie-urile de atribuire `sbjs_*`; fără erori JavaScript.
- **Cookie-uri trimise de server (constatat 01.12.2026):** serverul trimitea el însuși, la prima cerere a unui vizitator, `Set-Cookie: _fbp=…` (cookie Facebook, 90 de zile), înainte de orice alegere; venea din modulul PHP **„Meta pixel for WordPress” 5.2.2** (identificat de proprietară din lista de module). Bannerul îl ștergea din browser, dar serverul îl punea la loc la pagina următoare. **Proprietara a dezactivat modulul (01.12)**; după aceea, din afară, răspunsurile nu mai conțin niciun `Set-Cookie` la prima vizită (Glamping, prima pagină). **1.11.1** adaugă protecția în plugin, ca nici un alt modul să nu mai poată trimite din server cookie-uri de marketing/statistică fără acord (vezi mai jos).

## 1.11.1: cookie-uri trimise de server, filtrate fără acord (instalată pe live 02.12.2026)
- **02.12.2026: 1.11.1 instalat pe live** (proprietara: „instalat”), din arhiva rulării #46609906797 (SHA-256 b8f85264…31f6). Verificat din afară: `readme.txt` „Stable tag: 1.11.1”, `ver=1.11.1`, bannerul în pagini, fără `gtm.js`/Facebook/TikTok/`gtag` în HTML, calendarul de căutare limitat la sezon, Glamping fără BRW (3 CSS + 6 JS), niciun `Set-Cookie` la prima vizită; în browser: „Refuz” (`gi_consent=1:0:0`, nicio cerere Google/Facebook/TikTok) și „Accept toate” (`1:1:1`, `gtm.js` cerut, cookie-urile `sbjs_*`), fără erori JavaScript (o singură eroare „Unexpected token '<' … is not valid JSON” într-o rulare, când firewall-ul hostingului răspundea cu pagina „One moment”; nu s-a repetat). Filtrul nu se poate încerca pe live cu cookie-uri reale, pentru că modulul Meta e dezactivat și nu mai trimite nimic; e acoperit de testele locale.
- Chiar înainte să plece răspunsul, antetele `Set-Cookie` pentru cookie-uri de **statistică** (`_ga*`, `_gid`, `_gat*`, `__utm*`, `sbjs_*`) sau de **marketing** (`_fbp`, `_fbc`, `_gcl_*`, `_gac_*`, `_ttp`, `_tt_*`, `ttclid`) ale unei categorii neacordate se scot. Alegerea se citește din cookie-ul `gi_consent` (strict, ca în `consent.js`; stricat sau altă versiune = nimic acordat). Cookie-urile necesare (autentificare, coș, limbă, alegerea proprie) și **ștergerile** de cookie-uri (Max-Age ≤ 0, sau „expires” real în trecut fără Max-Age) rămân. Cu bannerul oprit din Setări, nu se schimbă nimic. Ecranele reale de administrare nu sunt atinse; `admin-ajax.php` (chemat și de vizitatori) e filtrat.
- **Limita PHP:** PHP păstrează un singur apel „înainte de antete” pe cerere, deci un alt modul care își înregistrează unul după noi îl înlocuiește pe al nostru. De aceea filtrul rulează și la golirea memoriei intermediare a bannerului (paginile HTML), independent de acel apel; apelul rămâne pentru REST, `wc-ajax` și redirecționări. Dacă răspunsul nu trece prin memoria intermediară și alt modul a înlocuit apelul, filtrul nu mai rulează (cazul e documentat în test).
- Verificat: `tools/local-wp/test-consent-cookies.php` (fără WordPress), `tools/local-wp/test-consent-cookies-http.php` (server PHP real `php -S`: răspuns obișnuit, redirecționare, apel înlocuit cu și fără memorie intermediară, ieșire trimisă prea devreme, administrare, admin-ajax) și `tools/local-wp/test-1-11-1.js` (WordPress local, 21/21: toate combinațiile de alegere, pagini, bannerul oprit, administrare); celelalte teste pe 1.11.1: 1.9.0 117/117, 1.10.1 47/47, 1.10.0 95/95, 1.8.0 56/56, 1.3.15 121/121, 1.5.0 220/220. Verificare independentă (agent separat): corectate apelul unic de antete, `admin-ajax`, recunoașterea ștergerii, citirea alegerii din cookie, locul unei secțiuni în cod.
- Arhiva: rularea GitHub #46609906797, `gradina-ielelor-integration-1.11.1.zip`, 12.410.891 octeți, SHA-256 `b8f85264ed7dccae8c3aa20d48acea2eba640efd98d7f8e8b7fc8729bc2731f6`; aceeași amprentă la construirea locală.

## 4. Inventarul cookie-urilor (de confirmat)
Lista de mai jos e făcută din ce se știe din cod și din paginile publice; **trebuie verificată** în browser (F12 → Application → Cookies) pe site-ul live și completată, înainte de a o da juristului.

| Cookie | Rol | Categorie |
|---|---|---|
| `gi_consent` | alegerea ta de aici (180 de zile) | necesar |
| `woocommerce_*`, `wp_woocommerce_session_*` | coșul și rezervarea | necesar |
| `wordpress_*`, `wordpress_logged_in_*` | autentificarea (clienți și echipă) | necesar |
| `googtrans` (GTranslate) | limba aleasă | necesar / preferințe (de hotărât) |
| `sbjs_*` (WooCommerce, atribuirea comenzilor) | de unde a venit clientul (sursă, campanie, pagina de intrare) | statistici (numai după acord) |
| `_ga`, `_ga_*` (prin Tag Manager, după acord) | statistici | statistici |
| `_fbp`, `_ttp` și altele (numai dacă se adaugă în Tag Manager) | reclame | marketing |

## 5. Ce trebuie văzut de un jurist (punctele 1 și 2: validate, 06.12.2026)
1. Textele bannerului și ale rândurilor din „Alege”.
2. **Pagina „Cookies”** (`info-util/politica-cookies`): e un text general, mai vechi, care vorbește de personalizarea reclamelor și de „partenerii de rețele sociale și de publicitate”. Trebuie pusă de acord cu ce folosește site-ul acum (Google Analytics, după acord).
3. Durata de 180 de zile și faptul că după „Refuz” nu se mai întreabă 180 de zile.
4. Transferul datelor către Google (Analytics) și textul de informare (politica de confidențialitate).
5. Modul de măsurare: Tag Manager nu se încarcă deloc înainte de acord („varianta strictă”).
6. **GTranslate** (comutatorul de limbă) încarcă un script de la un server al lui (`cdn.gtranslate.net`) și poate pune cookie-ul `googtrans` înainte de orice alegere. Nu e blocat de banner. De hotărât: necesar (funcție cerută de vizitator) sau nu, și ce se spune în politică.
7. **Safari** limitează la 7 zile cookie-urile scrise din JavaScript: acolo alegerea nu ține 180 de zile, ci cel mult 7.

## 6. Pentru cine modifică codul
- Fișiere: `includes/class-gi-consent.php`, `assets/js/consent.js`, `assets/css/consent.css`; link în `templates/parts/footer.php`; opțiunile `consent_enabled` și `gtm_id` în `includes/template-tags.php` și `includes/class-gi-settings.php`.
- Când se schimbă categoriile sau sensul lor: crește `GI_Consent::VERSION`; toți vizitatorii sunt întrebați din nou.
- Test: `tools/local-wp/test-1-9-0.js` (cu `tools/local-wp/mu-plugins/gi-test-1-9-0.php`).
- Cererile către Google, Facebook și TikTok nu se pot testa din mediul de lucru (rețeaua e blocată): testul interceptează cererile și verifică că NU pleacă înainte de acord și că pleacă după. Comportamentul real al containerului se verifică în Tag Manager → Previzualizați.
