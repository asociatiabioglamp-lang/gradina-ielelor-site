# Pagini ușoare (pluginul 1.10.0)

Cerere de la proprietară (21.11.2026): „da, începe cu paginile ușoare”, după măsurătoarea de pe live (`docs/viteza-2026-11-21.md`): primul conținut la ~6 s, pagina gata la 10–14 s, 125–145 de cereri pe pagină, inclusiv pe paginile noi.

## Ce se întâmplă acum, pe pagina Glamping de pe live
116 fișiere de stil și de script (plus imagini, fonturi). Din ele, ale paginii noastre sunt 4. Restul vin de la:

| De unde | Fișiere | Folosite de paginile noastre? |
|---|---|---|
| Tema veche `giw` (WoodMart, Bootstrap) | 24 de stil, 6 de script, 2 generate în „uploads” | nu (paginile noastre au propriul CSS și JS) |
| Elementor și Elementor Pro | 5 de stil, 4 + 3 de script, 4 generate în „uploads” | nu |
| `hoteller-elementor` | 7 de stil, 10 de script | nu |
| Formularul de rezervare (`ova-brw`) | 13 de stil, 9 de script | nu (paginile ofertelor nu au formularul; butoanele duc la prima pagină) |
| `advanced-coupons` | 2 de stil, 2 module JavaScript | nu |
| Fonturi Google ale altor module | 3 | nu (paginile noastre nu le folosesc) |
| WooCommerce (coș, plată, fragmente de coș) și scripturile de comerț electronic GTM4WP | 5 + 2 | nu pe paginile fără coș |
| jQuery, jQuery UI, masonry și alte fișiere WordPress, aduse de cele de mai sus | ~12 | numai cât cer cele rămase |

## Ce face versiunea 1.10.0 (`includes/class-gi-light.php`)
Pe paginile care se afișează cu un template al pluginului, înainte să se afișeze stilurile și scripturile, se scot din coadă cele de mai sus (după locul fișierului și după numele lui). Ce rămâne: CSS-ul și JS-ul nostru, Tag Manager (GTM4WP), traducerea (GTranslate), statisticile (WP Statistics), fișierele de atribuire a comenzilor (WooCommerce) și ce cer ele. Din HTML se scot și `<link rel="modulepreload">` și modulele JavaScript ale cuponelor.

**Nu se ating:** paginile WooCommerce (magazin, produs, coș, plată, cont), paginile vechi făcute cu Elementor, Zona echipei, administrarea, previzualizările.

**Excepții pe care le știe codul:** pagina cu formularul de rezervare (`[ovabrw_…]`, `[gradina_ielelor_booking]`) își păstrează BRW; pagina cu „woocommerce” în text își păstrează fișierele WooCommerce; prima pagină (formularul real) se atinge numai la nivelul 2.

## Nivelul din Setări → Grădina Ielelor → „Pagini ușoare”
- **0, oprit:** ca înainte (revenire imediată, fără să se mai instaleze nimic).
- **1, paginile noi fără prima pagină (implicit):** Glamping, Camping, Bungalow, Festivaluri, Evenimente, Despre noi, Contact, Regulament, Galerie, Harta, locurile din Grădină, pagina codului de rezervare.
- **2, și prima pagină:** se scot tema, Elementor, hoteller, cupoanele și fonturile; BRW (formularul) și WooCommerce rămân. Se alege numai după ce proprietara a văzut prima pagină pe capturi.

## Ce nu se poate testa local
Local nu există tema `giw`, Elementor, hoteller, BRW (plugin comercial) și cupoanele. Testul local (`tools/local-wp/test-1-10-0.js`) pune în pagini fișiere de probă cu **aceleași nume și aceleași locuri ca pe live** și verifică regulile. Pentru restul:
1. Regulile s-au aplicat pe **lista reală de fișiere de pe live** (din HTML-ul paginilor): Glamping 116 fișiere → 24 rămân înainte de dependențe.
2. S-a făcut o **simulare pe site-ul real, fără instalare**: pagina se încarcă de pe live cu cererile către fișierele scoase blocate (vezi mai jos). Se compară viteza și arătarea înainte și după.
3. După instalare, verificare din afară (număr de fișiere, capturi) și verificare vizuală de către proprietară, pe telefon.

## Verificări făcute înainte de instalare (22.11.2026)
- Testul nou `tools/local-wp/test-1-10-0.js`: trece (nivelurile 0, 1, 2, fișiere puse târziu de temă, fără jQuery, indicii de fonturi scoase, implicit oprit, salvarea setărilor).
- Testele vechi, rulate cu 1.10.0 în WordPress local, cu „Pagini ușoare” oprit (cum ajunge după instalare): `test-1-3-15.js` 121 de verificări, `test-1-8-0.js` complet, `test-1-5-0.js` 220/220 și fără erori PHP. Toate trec.
- `test-securitate.js` se oprește la același pas (autentificarea greșită din „Contul meu” WooCommerce, după 32 de verificări trecute) și cu pluginul 1.8.0, cel de pe live: nu vine de la 1.10.0, ci de la copia locală de test.
- Simulare pe site-ul real (paginile live încărcate, cu fișierele scoase de 1.10.0 blocate): Glamping pe telefon, primul conținut 6,7 → 2,9 s, cereri 131 → 33; fără erori JavaScript (nici în varianta fără jQuery).
- Arhiva construită local cu `tools/build-zip.sh` are aceeași amprentă ca cea din GitHub Actions: SHA-256 946eed162b8198bd91db2bf87f6f6aaab2ddd770d28b37edf5e4b08623b46bad, 12.387.973 octeți.

## Stare pe live
- **29.11.2026: 1.10.0 instalat pe live** (aprobat de proprietară: „da instalează cu oprit”), din arhiva rulării GitHub Actions #112 (SHA-256 946eed16…b46bad), după backup în Softaculous.
- La prima încercare s-a încărcat din greșeală un fișier vechi (1.3.10, peste 1.8.0). S-a văzut din afară (`ver=1.3.10` în pagini, `readme.txt`, lipsa `class-gi-light.php`), proprietara a reinstalat fișierul bun în câteva minute. Pasul A2 din `docs/lansare.md` cere acum verificarea „Versiune încărcată”.
- Verificat din afară după reinstalare: `ver=1.10.0` în pagini, `readme.txt` cu „Stable tag: 1.10.0”, `class-gi-light.php` și `class-gi-harta.php` prezente, Zona echipei la `/zona-echipei/` (formular, noindex), prima pagină cu același număr de fișiere ca pe 21.11 (60 CSS, 58 JS).
- Setarea „Pagini ușoare (viteză)” (captură a proprietarei): **Oprit**. Pornirea (nivelul 1, apoi eventual 2) se face numai la cererea ei, cu verificare din afară și pe telefon după fiecare schimbare.
- **29.11.2026: „Pagini ușoare” PORNIT, nivelul 1** („Paginile noi, fără prima pagină”), de către proprietară. Verificat din afară (telefon, rețea 4G lentă, procesor 4x, o rulare, din centru de date):
  - Despre noi: 128 → 27 de cereri, 97 → 58 KB de HTML, pagina gata 11,2 → 6,3 s; din HTML dispar tema veche, Elementor, hoteller, cupoanele, fonturile Google și BRW (CSS 59 → 3, JS 59 → 20).
  - Glamping: 131 → 53–55 de cereri, pagina gata 13,6 → 8,6–9,2 s. Rămân 22 de fișiere BRW, un fișier Elementor și un font Google: `needs_booking()` se uită la textul vechi al paginii (conține un cod scurt BRW), deși șablonul nu afișează formularul. Același lucru pe Camping (17 CSS, 29 JS).
  - Prima pagină neatinsă (132 de cereri, la fel ca înainte).
  - Antet, steag de limbă, butonul „Rezervă”, poze, fără derulare pe orizontală: în regulă.
  - Erori de tip „Refused to execute script / apply style ... MIME type” apar în testul din centrul de date și pe prima pagină neatinsă (și mai multe): firewall-ul hostingului servește pagina „One moment, please” pentru unele fișiere când vin multe deodată. Nu vin de la 1.10.0.
- De făcut în 1.10.1 (mică, cu teste): (1) `needs_booking()` să se uite la șablon, nu la textul vechi al paginii, ca Glamping și Camping să scape de fișierele BRW; (2) să dispară scripturile din nucleu rămase degeaba pe paginile noi (`jquery-ui-*`, `masonry`, `imagesloaded`; WordPress le readuce singur dacă le cere altceva).

## 1.10.1 (pregătită, neinstalată)
Corectează ce a arătat măsurătoarea de pe live: Glamping și Camping țineau ~22 de fișiere BRW pentru că textul vechi al paginii conține un cod scurt BRW pe care șablonul nu-l afișează. Acum decizia „are formular de rezervare / blocuri WooCommerce” se ia după șablon (`content-page.php` și `point-page.php` afișează textul din WordPress; ofertele, galeria, harta etc. nu). Dispar și scripturile din nucleu rămase degeaba (`jquery-ui-*`, `masonry`, `imagesloaded`, `wp-a11y`) pe paginile fără formular și fără coduri scurte în text; dacă un script păstrat are nevoie de ele, WordPress le readuce singur. Împreună cu calendarul de căutare limitat la sezon: `docs/calendar-sezon.md`.

## Revenire
Setări → Grădina Ielelor → Pagini ușoare → **Oprit** → Salvează. Sau instalezi din nou arhiva 1.9.0/1.8.0 din Release.

## Ce urmează (nu face parte din 1.10.0)
- Memorie de pagină (LiteSpeed Cache), după ce paginile sunt ușoare.
- Poze: 22 prea mari, 193 fără dimensiuni.
- Paginile vechi (blog, produse, plante): rămân grele, până la un „WordPress curat”.
