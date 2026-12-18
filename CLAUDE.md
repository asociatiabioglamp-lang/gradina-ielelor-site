# Site Grădina Ielelor — reguli de lucru

Site-ul gradina-ielelor.ro (camping, glamping, bungalow și evenimente, Sâmbăta de Sus, Brașov).
Proprietar: Asociația Bioglamp. Comunicarea cu proprietarul se face în română, simplu, fără jargon.

## Arhitectură (decisă, nu se reia fără cererea proprietarului)
- **Lansare în 7 zile (decizia din 31.10.2026):** designul nou se aplică prin pluginul nostru pe WordPress-ul existent (întâi staging, apoi live), cu rezervările actuale (OVABRW + NETOPIA).
  WordPress-ul nou, curat (fără tema `giw` și fără Elementor) și trecerea pe 5starDesk vin după lansare. Nimic nu ajunge pe live fără aprobarea proprietarului.
- **Fără dependență de programatori:** tot ce se poate face e documentat pas cu pas pentru proprietar (`docs/lansare.md`, `docs/independenta.md`).
- WordPress + WooCommerce + OVABRW rămân motorul de rezervări. Rezervările, plățile și comenzile trec numai prin ele.
- Pluginul `gradina-ielelor-integration/` conține template-urile paginilor (hub și pagini dedicate).
- Pagina principală = hub de rezervare: modulul BRW sus, apoi cardurile celor patru oferte:
  **Glamping · Camping & rulote · Bungalow · Festivaluri & evenimente**.
- Fiecare ofertă are pagina ei dedicată, deschisă în același tab, cu tranziție fluidă.
  Paginile dedicate nu încarcă formularul BRW; butoanele „Rezervă” duc la `/#rezervare-<tip>` pe pagina principală, cu oferta preselectată.
- Până la publicarea paginii dedicate a unei oferte, secțiunea ei detaliată rămâne pe pagina principală.
- Stil: pagini suple și prietenoase, ton cald („tu”), fraze scurte, fără termeni tehnici vizibili vizitatorilor.
- **REGULA DE BAZĂ (proprietara, 15.11.2026):** tot ce primesc clienții și pot descărca sau printa (codul rezervării, vouchere, fișa de cazare, documente PDF, orice fișier nou) trebuie să poarte **sigla Grădina Ielelor și numele**. În cod: `gi_print_brand()`. Orice funcție nouă cu descărcare sau printare pentru clienți se verifică după regula aceasta.

## Surse de adevăr
- `docs/decizii.md`: deciziile proprietarului. Are prioritate față de orice document.
- `docs/prezentari.md`: textele extrase din cele patru prezentări (Tabere, Festivaluri, Festival familie, Boot camp) și fișa tehnică.
- Nu se inventează fapte: cifre, prețuri, capacități, dotări, distanțe, reguli. Ce nu e confirmat nu se publică; se notează în `docs/decizii.md` ca întrebare pentru proprietar.
- Tarifele de pe site sunt orientative; prețul final vine numai din BRW.

## Cum se lucrează (același model ca la SAGA GRAVITY)
1. Fiecare schimbare pe o ramură separată (ex. `pagina-camping`), niciodată direct pe `main`.
2. Se testează în WordPress local (`tools/local-wp/README.md`): `php -l` pe fiecare fișier PHP, `node --check` pe JS, capturi pe mobil și desktop, fără erori PHP din plugin și fără scroll orizontal.
3. Verificare de un agent separat (review), apoi prezentare proprietarului cu capturi.
4. Unire în `main` numai cu acordul proprietarului.
5. Staging înainte de live. Nimic nu se instalează pe site-ul live fără aprobare explicită. Pe staging: plăți sandbox, emailuri către clienți oprite, `noindex`.
6. Nu se scriu parole, chei API sau date personale în depozit.

## Livrare (arhivă, staging, live)
- Arhiva se face numai cu `tools/build-zip.sh` (local) sau cu workflow-ul „Build” din GitHub Actions. Nu se instalează niciodată o arhivă cu „INCOMPLET” în nume.
- La fiecare versiune nouă: `Version:` din antet și `GI_VERSION` egale (altfel arhiva nu se construiește), `Stable tag` și changelog în `readme.txt`; pozele noi sau schimbate se trec în `binary-manifest.tsv` cu mărimea exactă.
- Release: tag `v<versiune>` pe `main`, numai după aprobarea proprietarului; GitHub atașează arhiva și amprenta.
- Pașii proprietarului (backup, instalare, NETOPIA sandbox, lansare, revenire, urmărire): `docs/lansare.md`. Conturi, accese, secrete: `docs/independenta.md`.
- Nu se adaugă deploy automat pe live. `deploy-staging.yml` rămâne manual și oprit implicit.

## Stare la 18.12.2026
- **Prețuri noi (17–18.12.2026):** versiunea pluginului pe **live: 1.11.3** (instalată 17.12) și pe **`main`: 1.11.3** (unită cu acordul proprietarei: „Da, unește”, 18.12; arhiva instalată e cea construită din commit-ul `2eeb55b`). 1.11.3 = cazare +10% rotunjit la 5 lei și regula pentru copii (Camping: 90 lei locul + 35 lei pe persoană de la 14 ani; sub 14 ani gratuit). Prețul real e în BRW: schimbat de proprietară pe 17–18.12 la Cort, Rulotă, Glamping (215; vineri–sâmbătă **245**, pat 60) și Bungalow (385; vineri–sâmbătă **420**), verificat din afară prin calculatorul produselor. **Pe site textele încă spun 260 (Glamping) și 495 (Bungalow) la vineri–sâmbătă**; corecțiile (245 și 420) sunt în ramurile `glamping-245-text` și `bungalow-420-text` și intră în versiunea următoare (1.11.4, early booking, altă sesiune). Pagina Regulament (post 17730) actualizată de proprietară pe 18.12 („copiii sub 14 ani au acces gratuit”; cort/rulotă lăsate fără oameni = „o persoană peste 14 ani”), iar „Versiunea regulamentului” = 18.12.2026. Detalii: `docs/preturi-2026-12.md`, `docs/decizii.md` (rândurile 17–18.12 sunt pe ramura `bungalow-420-text`). **Release-uri publicate de proprietară pe 18.12:** `v1.11.2` (pe `8d67dc0`, amprenta `f1aa33ed…7dcc`) și `v1.11.3` (pe `2eeb55b`, amprenta `367be667…3f65`, marcat „Latest”). Texte scrise de mână: scanat din afară (18.12) tot site-ul public (58 de pagini); singurul preț vechi scris de mână, „65 lei/zi” în descrierea Yoast a produsului Rulotă, a fost înlocuit de proprietară cu un text fără preț (verificat; calculatorul Rulotă neschimbat: 125 / 160 / 320). În afara site-ului (18.12): Facebook și Instagram verificate de Claude prin conectori (ultimul an, fără prețuri vechi: bio fără preț, nicio postare cu lei/RON/preț/tarif; la Facebook doar „prețuri speciale” fără cifre, martie 2025); Google Business verificat de proprietară („este totul ok”; la Postări: nicio postare). De făcut: actualizările de plugin-uri cu backup, bifa „Tarif majorat la plata în locație” (nebifată, deși Regulamentul spune +10%).
## Istoric: stare la 08.12.2026
- Versiunea pluginului pe **live: 1.11.2** (instalată 07.12; peste 1.11.1) și pe **`main`: 1.11.2** (unită cu acordul proprietarei: „da uneste”, 08.12). 1.11.2 adaugă, pe pagina unui loc din Grădină (plante, copaci), invitația „Vino să vezi Grădina pe viu” (sau „Rămâi mai mult în Grădină” pentru cine a scanat codul QR), cu butonul spre rezervare. Înainte, 1.11.1 (cookie-uri; peste 1.10.1, instalată 30.11, unită în `main` 02.12). Pe lângă 1.8.0 (harta Grădinii, panouri QR, PDF la locuri, sigla pe plăcuțe; QR la rezervare, Recepție, fișa de cazare, Zona echipei, vouchere): **pagini ușoare** (1.10.0, instalat 29.11, pornit de proprietară pe nivelul 1: Glamping 131 → 18 cereri pe telefon, `docs/pagini-usoare.md`) și **calendarul de căutare de pe prima pagină limitat la sezon** (1.10.1: 01-05-2027 → 30-09-2027, editabil din Setări; `docs/calendar-sezon.md`).
- Lansarea site-ului a avut loc 13.11. **D+7 (21.11):** contul vechi `a.min` închis (email al asociației, parolă nouă nepăstrată, profilul curățat, articolele mutate pe contul proprietarei); ștergerea lui, 28.11. Adresa de administrare WordPress: a asociației. Chei REST WooCommerce: niciuna. Făcute de proprietară: „Redirecționări permanente (301)” bifat și fusul orar pus pe București (06.12); „Prefix categorie” din Legături permanente (era „.”, de unde adresele `/./aventuri/` și 404-urile din Search Console) șters, categoriile sunt acum la `/category/…` (06.12, verificat din afară; de urmărit în Search Console peste 3–4 săptămâni). De făcut, pe rând: în BRW, la cele 4 produse, ștergerea intervalului suprapus 01-10-2026 → 31-12-2026 și sfârșitul intervalului 2 la 23:59 (ca 30.04 să apară blocat); testele Analytics (Timp real) după bannerul de cookie-uri; Release `v1.11.2` (tag `v1.11.2`, de la proprietară). Textele bannerului și politica „Cookies”: **validate de jurist (06.12)**; Release `v1.11.1` publicat (06.12).
- **Cookie-uri: 1.11.1 e pe live (1.11.0 instalat 01.12, 1.11.1 instalat 02.12; unită în `main`, Release `v1.11.1`)**: banner de acord, Tag Manager numai după acord, cookie-urile de marketing trimise de server filtrate fără acord. 1.11.0 (ramura `cookie-consent-1-11-0` = `main` 1.10.1 + bannerul de cookie-uri construit ca 1.9.0): banner de acord și Tag Manager (`GTM-5XNZX5QT`, al asociației) încărcat numai după acord; codurile vechi (Facebook, TikTok, Analytics, Tag Manager ale fostului administrator) scoase din pagini. Proprietara a cerut instalarea („pune si cookie”, 30.11); detalii și pași: `docs/cookie-uri.md`.
- Planul Grădinii: schița numerotată (32 de locuri, cu lacurile 31 și 32 din zonele inundabile din PUZ) a fost trimisă proprietarei; uneltele sunt în `tools/harta-plan/` (ramura `harta-plan-unelte`). Așteaptă numele locurilor, ce nu se arată vizitatorilor și poziția terasei, campingului și Wi-Fi-ului (nu sunt în PUZ; nu se inventează).
- Istoricul stării de la 30.10.2026, pentru context:
- Versiunea pluginului era 1.1.0 (ramura `main`).
- Gata: hub-ul de pe pagina principală și pagina dedicată Glamping.
- Următoarele: paginile Camping & rulote, Bungalow, Festivaluri & evenimente (același model ca Glamping), apoi pozele reale.
- Pozele: în `assets/images/` (WebP optimizat, fără metadate), preluate de pe site-ul live; sursa fiecăreia e în `binary-manifest.tsv`. Alte fotografii ale proprietarului: Google Drive, `kimi/gradina ielelor hub/lucru/01-poze-siglate`.
