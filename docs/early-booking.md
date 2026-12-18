# Early booking 2027 (decizia din 16.12.2026)

**Ce a cerut proprietara (16.12.2026):** reducere după **data rezervării**, ora României, pentru sejururile din sezonul 2027, aplicată singură în coș, la plata online. Versiunea pluginului: **1.11.4** (ramura `early-booking-1-11-4`). Se pornește din Setări; **implicit e oprită**.

## Regulile (valorile implicite, toate se pot schimba din Setări)
| Rezervarea făcută (ora României) | Reducere |
|---|---|
| până pe 15 ianuarie 2027, 23:59:59 | **−25%** |
| 16 ianuarie – 15 februarie 2027, 23:59:59 | **−20%** |
| 16 februarie – 15 martie 2027, 23:59:59 | **−15%** |
| de pe 16 martie 2027 | nimic |

- **Perioada de ședere:** toate nopțile între 1 mai și 30 septembrie 2027 (plecarea cel târziu pe 1 octombrie, ca sezonul „1 mai – 1 octombrie”). O singură noapte în afara perioadei: fără reducere, cu mesaj în coș.
- **Ce cazări:** produsele din categoriile Glamping, Bungalow, Camping (cort) și Rulote, cu subcategoriile lor (categoriile din Setări → Grădina Ielelor). Festivalurile, evenimentele și orice alt produs nu primesc reducere. Reducerea se aplică la **tot rândul cazării din coș**, adică la tot ce calculează BRW: și patul suplimentar, și persoanele de la camping (decizia din 16.12: patul suplimentar intră la reducere; reducerea se aplică la tot coșul cazării). E mereu așa, fără setare; dacă patul ar veni ca rând separat, dintr-un produs din categoria Glamping, primește și el reducerea (verificat local).
- **Numai la plata online.** Dacă clientul alege plata în locație (sau transfer, ramburs), reducerea dispare și coșul spune de ce. Metodele „online” sunt, implicit, toate în afară de plata în locație și de cele offline (`cod`, `bacs`, `cheque`); se pot alege de mână din Setări.
- **Fără cod:** apare singură în coș și la finalizare, ca rând separat „Early booking 2027 (−25%)”. Rândul cazării rămâne la prețul întreg.

## Unde apare pe site
1. **Prima pagină:** o bandă deasupra căutării: „Early booking 2027: −25% la rezervările făcute până pe 15 ianuarie, pentru sejururile dintre 1 mai și 30 septembrie 2027. Reducerea apare singură în coș. Condiții”. Textul se schimbă singur la fiecare treaptă; banda dispare după 15 martie sau când e oprită. Cod scurt pentru alte pagini: `[gi_early_booking_banda]`.
2. **Glamping, Bungalow, Camping:** lângă prețuri, prețul cu reducere și prețul de referință, de exemplu „Early booking 2027: rezervă până pe 15 ianuarie și plătești 161,25 lei pe noapte în timpul săptămânii și 183,75 lei vineri și sâmbătă (în loc de 215 și 245 lei); patul suplimentar, 45 lei în loc de 60.” Cod scurt: `[gi_early_booking_pret tip="glamping"]` (sau `bungalow`, `camping`).
3. **Condițiile („Oferte 2027”):** cod scurt `[gi_oferte_2027]`, de pus în pagina „Regulament & politici”. Are ancora `#oferte-2027`, spre care duc linkurile „Condiții”. Cât oferta e oprită, codul nu arată nimic (`[gi_oferte_2027 mereu="da"]` îl arată oricum). Textul urmează setările (trepte, perioade, cumul). Textul fix, pentru cine preferă să-l scrie de mână, e mai jos.

**Prețurile de referință** (215 / 245 / pat 60; 385 / 420; camping 90 + 35) sunt cele din 1.11.3, cu glamping vineri/sâmbătă 245 (decizia proprietarei din 17.12, în loc de 260) și bungalow vineri/sâmbătă 420 (decizia proprietarei din 18.12, în loc de 495; la −25%: 288,75 / 315 lei, la −20%: 308 / 336, la −15%: 327,25 / 357) și se schimbă din Setări. Sunt numai pentru textul de pe pagini: reducerea din coș se calculează din prețul real BRW.

**De întrebat juristul înainte de pornire:** la o reducere anunțată, prețul „în loc de” trebuie, de regulă, să fie cel mai mic preț practicat în ultimele 30 de zile. Dacă 1.11.3 (prețurile +10%) și early booking-ul pornesc aproape în aceeași zi, cel mai mic preț din ultimele 30 de zile e cel vechi (195 / 235 / pat 55; 350 / 450; camping 80 + 30), iar față de el reducerea reală la −25% e de aproximativ 17%. Variante, după răspunsul juristului: (1) se pornește așa; (2) se schimbă formularea, după cum spune juristul (de exemplu, fără „în loc de” pe paginile ofertelor: se debifează „Prețul pe paginile ofertelor”). Prețurile de referință din Setări nu se pun pe cele vechi: din ele se calculează și prețul „plătești … lei”, care trebuie să fie cel din coș. Ecranul Setări → Early booking are același avertisment lângă prețurile de referință.

## Booking, Airbnb și 5starDesk
Prețurile de pe Booking și Airbnb vin din 5starDesk. În acest depozit nu există nicio legătură de prețuri spre 5starDesk (nici plugin, nici feed, nici API); singura legătură e calendarul iCal (zile ocupate, fără prețuri), prin BRW „Sync Order” și modulul „BRW iCal Fix” de pe live. **Reducerea din coș nu ajunge la 5starDesk**: prețurile din BRW rămân aceleași. Pe Booking și Airbnb, aceeași reducere se pune separat, într-un singur loc (în 5starDesk sau ca promoție pe platformă, niciodată în amândouă), după ghidurile din HQ `docs/ghiduri-early-booking/`. Modul în care se trimit prețurile spre 5starDesk nu s-a schimbat.

**Prețul de referință** (proprietara: „prețurile de referință sunt pe site”, pentru toate canalele) trebuie să fie același pe site (prețul din BRW), pe Booking și pe Airbnb. Dacă se instalează 1.11.4 cu prețurile +10% din 1.11.3, tabelele de pe Booking și Airbnb se refac din prețurile noi; altfel platformele ar fi mai ieftine decât site-ul.

## Voucherele și alte coduri (decizia din 16.12.2026)
- **Voucherele din Zona echipei** (de la anulări și de la premii) **se cumulează**: setarea e implicit **DA**.
- **Ordinea:** întâi reducerea procentuală la prețul cazării, apoi voucherul se scade din suma rămasă de plată, ca mijloc de plată. În cod: reducerea se calculează din prețul întreg, iar voucherul e limitat la ce a rămas de plată pe cazare. Un voucher procentual (rar) se aplică la prețul deja redus. Pe ecran, WooCommerce arată rândul voucherului înaintea rândului de early booking (ordinea rândurilor e fixă în șablon), dar sumele urmează ordinea proprietarei.
- **Exemplul proprietarei:** bungalow, vineri–duminică, 900 lei → early booking −225 lei → 675 lei; voucher de 900 lei → se folosesc 675 lei, **de plată 0 lei**. Comanda trece direct „În procesare”, fără plată. **Diferența de 225 lei se pierde:** voucherele de acum se folosesc o singură dată, în întregime (Regulamentul spune deja „Dacă rezervarea e mai mică decât valoarea voucherului, diferența se pierde”). Voucherul devine „folosit”. Coșul îl anunță pe client înainte de plată: „Din voucherul „…” (900 lei) se folosesc 675 lei, cât a rămas de plată după early booking. Diferența de 225 lei nu se păstrează…”.
- **Alte coduri WooCommerce** (cupoane care nu sunt vouchere din Zona echipei, inclusiv cele puse automat de „Auto Coupons”): **proprietara nu a decis**. Setare separată, implicit **NU**: cât e pus un astfel de cod, early booking-ul nu se aplică, iar coșul spune: scoate codul ca să primești reducerea. Atenție la Auto Coupons: un cupon pus automat în coș oprește early booking-ul. Ecranul Setări → Early booking arată cupoanele active care nu sunt vouchere și avertizează dacă Auto Coupons e activ.

## Setări → Early booking
Pornit / oprit; numele (eticheta din coș); prima zi a ofertei (opțional); treptele (până la 5: procent și ultima zi); perioada de ședere (prima și ultima noapte); cumulul cu voucherele (DA) și cu alte coduri (NU); banda de pe prima pagină; prețul pe paginile ofertelor; metodele de plată online; adresa condițiilor (goală = Regulament & politici + `#oferte-2027`); prețurile de referință. Sus, un tabel „Acum” arată ora României, treapta de acum, banda cum o văd vizitatorii, câte cazări găsește în categorii și ce cupoane ar putea bloca reducerea. Greșelile din formular (procent, dată, ordine) se resping cu mesaj, iar setările de dinainte rămân.

## Ce se păstrează în comandă
Rândul de reducere (taxă negativă, fără TVA), cu numele „Early booking 2027 (−25%)”, și meta `_gi_early_booking` pe rând și pe comandă: procentul, ultima zi a treptei, momentul rezervării (ora României), baza și reducerea. Totalul comenzii, cel trimis la NETOPIA, e cel redus.

## Memoria paginilor (LiteSpeed)
Când următoarea schimbare de treaptă e mai aproape decât durata obișnuită a memoriei LiteSpeed (implicit 7 zile), pagina cu banda sau cu prețul expiră exact la schimbare; altfel rămâne durata obișnuită (nu se lungește niciodată). La salvarea setărilor, memoria se golește. Pentru o pagină veche ajunsă la vizitator dintr-o altă memorie, browserul ascunde banda dacă ora lui e după sfârșitul treptei. Coșul și finalizarea nu se păstrează în memorie, deci reducerea din coș e mereu cea corectă.

## Ce nu s-a putut încerca local
- **BRW real** (pluginul comercial nu e local): s-a folosit un produs de probă cu datele BRW (`ovabrw_pickup_date`, `ovabrw_dropoff_date`, ca în formularul real) și varianta cu etichetele „Check in” / „Check out”. De verificat pe staging cu o rezervare reală.
- **Avansul BRW:** dacă un produs cere numai avans, rândul din coș e avansul, iar reducerea se calculează din el. De verificat pe staging dacă vreun produs are avans.
- **NETOPIA** (sandbox pe staging) și **FGO** (oprit pe staging, are cheile reale): nu știm cum trece rândul negativ în factura FGO. De verificat la prima comandă reală sau cu suportul FGO.
- **Auto Coupons:** nu s-a putut descărca (wordpress.org e blocat în mediul de lucru). Comportamentul e cel al cupoanelor WooCommerce obișnuite, încercat local.
- **LiteSpeed** real: numai semnalul trimis (durata) e verificat local.
- Coșul și finalizarea **cu blocuri** (nu cele clasice, folosite pe live de tema `giw`): reducerea merge, dar mesajele explicative apar numai pe paginile clasice. La finalizarea prin Store API (blocuri sau o cerere directă), reducerea urmează metoda de plată trimisă în cerere: plata în locație = fără reducere (verificat local). Pe pagina cu blocuri, totalul arătat înainte de „Plasează comanda” poate include reducerea și când se alege plata în locație (pagina nu recalculează la schimbarea metodei); comanda iese corect, fără reducere. Pe live nu se întâmplă: finalizarea e cea clasică (cerută și de caseta Regulamentului).

## Instalare
- **1.11.4 conține 1.11.3** (prețurile +10% și regula pentru copii), care nu e încă pe live. O singură instalare le aduce pe amândouă. Prețurile din BRW se schimbă în aceeași zi (vezi `docs/preturi-2026-12.md`).
- **Ramura `rezervari-panou-1-12-0` trebuie rebazată peste `early-booking-1-11-4`** (și versiunea ei verificată) înainte de orice instalare a ei; altfel ar scoate early booking-ul și prețurile noi.
- Pașii proprietarei: ghidurile din HQ, `docs/ghiduri-early-booking/` (instalare și test pe staging, Booking.com, Airbnb, calendarul treptelor).

## Textul fix „Oferte 2027” (dacă nu se folosește codul scurt)

### Oferte 2027
**Early booking 2027.** Dacă rezervi din timp, plătești mai puțin. Reducerea se calculează față de prețurile afișate pe site înainte de campanie și apare singură în coș, ca rând separat (de exemplu „Early booking 2027 (−25%)”). Nu ai niciun cod de scris.

**Cât e reducerea.** Reducerea depinde de ziua în care faci rezervarea, după ora României:
- **−25%** pentru rezervările făcute până pe 15 ianuarie 2027, inclusiv;
- **−20%** pentru rezervările făcute între 16 ianuarie și 15 februarie 2027;
- **−15%** pentru rezervările făcute între 16 februarie și 15 martie 2027.

Din 16 martie 2027, oferta nu se mai aplică.

**Perioada de rezervare și perioada de ședere**
- **Perioada de rezervare:** până pe 15 martie 2027, ora 23:59. Contează momentul în care trimiți rezervarea pe site;
- **Perioada de ședere:** toate nopțile sejurului trebuie să fie între 1 mai și 30 septembrie 2027 (plecarea cel târziu pe 1 octombrie 2027). Dacă sejurul are și o singură noapte în afara acestei perioade, oferta nu se aplică.

**Pentru ce se aplică**
- Pentru glamping, bungalow și camping (locul de cort sau de rulotă și persoanele);
- La tot prețul cazării, inclusiv la patul suplimentar;
- Numai pentru rezervările plătite online, pe site. Dacă alegi plata în locație, oferta nu se aplică;
- În limita locurilor disponibile;
- Se poate folosi împreună cu voucherele Grădinii Ielelor (de exemplu cel primit la o anulare): întâi se scade reducerea de early booking, apoi voucherul se scade din suma rămasă de plată. Voucherul se folosește o singură dată, în întregime: dacă valoarea lui e mai mare decât suma rămasă, diferența nu se păstrează;
- Nu se cumulează cu alte oferte sau coduri de reducere.

**Dacă anulezi.** Se aplică regulile obișnuite de anulare: dacă anulezi, primești un voucher cu toată suma plătită, valabil până la 31 decembrie a anului următor celui în care ai anulat.

## Pentru programatori
- Cod: `includes/class-gi-early-booking.php` (`GI_Early_Booking`), opțiunea `gi_early_booking`. Reducerea: taxă negativă `gi-early-booking` pe `woocommerce_cart_calculate_fees` (prioritate 20), baza = suma `line_subtotal` a rândurilor de cazare eligibile (înainte de cupoane). Ordinea cu voucherul: filtrele `woocommerce_coupon_get_apply_quantity` și `woocommerce_coupon_get_discount_amount` (prioritate 999) limitează reducerea voucherului pe rândurile eligibile la (1 − p) × preț minus ce s-a scăzut deja.
- Filtre: `gi_early_booking_now` (ora, pentru teste), `gi_early_booking_label`, `gi_early_booking_is_accommodation`, `gi_early_booking_item_dates`.
- Teste: `tools/local-wp/test-early-booking.php` (fără WordPress: trepte, fusuri orare, miezul nopții, perioade, texte) și `tools/local-wp/test-1-11-4.js` (WordPress local, cu `mu-plugins/gi-test-1-11-4.php`).
