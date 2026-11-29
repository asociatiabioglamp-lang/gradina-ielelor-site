# Calendarul de căutare, limitat la sezon (pluginul 1.10.1)

## Ce s-a văzut pe live (29.11.2026)
Formularul „Caută disponibilitatea” de pe prima pagină nu bloca iarna: calendarul lăsa să alegi orice zi, iar pagina de rezultate (`/shop/?pickup_date=…`) arăta toate cele 4 produse, cu preț (de ex. Bungalow 900 lei în ianuarie), ca și cum ar fi libere. Pagina fiecărui produs refuza apoi rezervarea („Nu există locuri disponibile”, butonul „Adaugă în coș” oprit), deci nu se putea rezerva în iarnă, dar vizitatorul pierdea drumul degeaba.

Pe paginile produselor (Glamping, Bungalow, Cort, Rulotă) iarna era blocată corect: nicio zi alegibilă din noiembrie 2026 până în martie 2027, aprilie cu o singură zi alegibilă (30.04), mai–septembrie 2027 libere, octombrie 2027 blocat.

## Ce face 1.10.1
Din **Setări → Grădina Ielelor → „Calendarul de căutare (prima pagină)”** se scriu două date, **zz-ll-aaaa**: prima zi și ultima zi (implicit **01-05-2027** și **30-09-2027**).
- Pe prima pagină, calendarul de căutare nu mai lasă să alegi zile mai devreme de prima zi sau mai târziu de ultima, și se deschide direct la prima zi (mai 2027), nu la luna de azi.
- Se schimbă numai ce arată calendarul (în setările lui BRW se strâng `minDate`/`maxDate` și se pune `startDate`). Căutarea, prețurile, disponibilitatea, coșul și plata rămân ale BRW. Blocarea reală a perioadelor rămâne în fiecare produs (BRW decide).
- Limitele BRW nu se lărgesc niciodată (rămâne cea mai strânsă dintre ale lor și ale noastre).
- Dacă ultima zi a trecut, calendarul revine singur la normal. Dacă o dată e greșită sau ultima zi e înaintea primei, **nu se salvează nimic** și rămân valorile de dinainte (cu un mesaj). Câmpuri golite de tot = fără limită.
- Se aplică și pe paginile cu `[gradina_ielelor_booking]`. Nu se aplică pe paginile produselor, pe `/shop/`, în coș sau la plată.

## Când se schimbă sezonul
Pentru sezonul următor scrie datele noi în Setări (de ex. 01-05-2028 și 30-09-2028). Nu e nevoie de nimic altceva. Dacă BRW are limita lui mai devreme decât ultima zi scrisă de tine (de ex. „Maximum year” rămas pe 2027), calendarul de căutare rămâne cum îl dă BRW, nu se golește.

## Memoria de pagină (LiteSpeed Cache)
Când vom porni memoria de pagină: la fiecare schimbare a datelor din Setări, prima pagină se șterge singură din memorie (`litespeed_purge_url`). După sfârșitul sezonului, prima pagină își revine singură doar când expiră memoria sau o ștergi manual.

## Revenire
Golește cele două câmpuri și salvează: calendarul de căutare revine exact cum era.

## Ce rămâne în produse (BRW, doar proprietara)
În toate cele 4 produse sunt trei intervale indisponibile: `01-10-2026 → 31-12-2026 23:30`, `01-10-2026 → 30-04-2027 23:00`, `01-10-2027 → 31-12-2027 23:00`. Primele două se suprapun; primul e de prisos. Pentru ca și **30 aprilie** să apară blocat în calendarul produsului: ștergerea primului interval și sfârșitul celui de-al doilea la **23:59** (acum 23:00). Se verifică apoi din afară.

## Cum a fost verificat
- `tools/local-wp/test-1-10-1.js` (WordPress local): limitele, `startDate`, limitele BRW care nu se lărgesc, fără fereastră, sezon trecut, fereastră întoarsă sau după limita BRW, salvarea din Setări (valori bune, date greșite, listă în loc de text, salvare din alt formular), pagini ușoare după șablon; independent de data la care rulează.
- Cu **scripturile REALE ale BRW 2.0.0 și biblioteca de calendar** descărcate de pe live (nu intră în depozit; vezi începutul testului): calendarul se deschide la prima lună a ferestrei, luna dinainte și cea de după sunt blocate întregi, o lună din mijloc e liberă întreagă, câmpurile rămân goale până alegi, alegerea a două zile umple câmpurile, fără erori JavaScript; fără fereastră, se deschide la luna de azi, ca înainte.
- `tools/local-wp/test-calendar-sezon.php` (fără WordPress): normalizarea datelor, formate necunoscute ale BRW (d/m/Y, m/d/Y, Y-m-d) lăsate neatinse, calendar gol evitat, mai multe obiecte de setări, `window()`.
- Verificare independentă a codului (un agent separat); constatările (format necunoscut, calendar gol, salvare greșită, mai multe obiecte, scripturi din nucleu pe pagini cu coduri scurte, purjare de memorie, teste dependente de dată) au fost corectate.
