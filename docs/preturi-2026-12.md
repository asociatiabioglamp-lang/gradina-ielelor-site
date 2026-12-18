# Prețurile de cazare: majorare cu 10% (decizia din 16.12.2026)

**Cerută de proprietară (16.12.2026), cu regula pentru copii din aceeași zi (vezi mai jos):** „prețurile de pe site trebuiesc indexate cu 10%”, apoi: rotunjit **la 5 lei**; se aplică **cât mai repede** („o să avem o promoție early booking”); se măresc **numai prețurile de cazare**. Versiunea pluginului: **1.11.3**.

## Valorile
| Ce | Vechi | Nou (+10%, rotunjit la 5 lei) |
|---|---|---|
| Camping: loc de cort sau de rulotă / noapte | 80 lei | **90 lei** |
| Camping: pentru fiecare persoană de la 14 ani / noapte | 30 lei (pe adult) | **35 lei** |
| Camping: exemplu, două persoane de la 14 ani, o noapte | 140 lei | **160 lei** (o persoană: 110 → **125**) |
| Glamping, în timpul săptămânii | de la 195 lei | **de la 215 lei** |
| Glamping, vineri și sâmbătă | 235 lei | **245 lei** (hotărâre proprietară 17.12; calculul +10% dădea 260, în 1.11.3 scria 260 pe site) |
| Glamping, pat suplimentar | 55 lei | **60 lei** |
| Bungalow, în timpul săptămânii | de la 350 lei | **de la 385 lei** |
| Bungalow, vineri și sâmbătă | 450 lei | **420 lei** (hotărâre proprietară 18.12; calculul +10% dădea 495, în 1.11.3 scria 495 pe site) |

Calcul: 80 → 88 → 90; 30 → 33 → 35; 195 → 214,5 → 215; 235 → 258,5 → 260 (proprietara a ales apoi **245**); 55 → 60,5 → 60; 350 → 385; 450 → 495 (proprietara a ales apoi **420**).

**Nu se schimbă:** festivalurile și evenimentele (fără prețuri pe site, se negociază); voucherele (suma o alege proprietara la generare); garanția de 50 de lei pentru grătar, perie sau topor; tariful cu 10% mai mare la plata în locație (rămâne procent, calculat peste noul preț).

## Regula pentru copii (proprietara, 16.12.2026)
**„Gratuit sub 14 ani, peste 14 ani este preț întreg. Schimbă peste tot pe site.”** Presupunere de vegheat: „de la 14 ani” (cine a împlinit 14 ani plătește), ca în Regulament, unde „copiii sub 14 ani” sunt deja cei sub supravegherea părinților.

**Schimbat în 1.11.3 (Camping, singura ofertă cu preț pe persoană):**
- cardul de pe prima pagină: „90 lei loc + 35 lei / persoană de la 14 ani, pe noapte”;
- banda de sus de pe pagina Camping: „… plus 35 lei pe persoană de la 14 ani”;
- tabelul de prețuri: rândul „Pentru fiecare persoană de la 14 ani” (35 lei) și, în textul de deasupra, „Copiii sub 14 ani au acces gratuit”;
- întrebarea „Cât costă o noapte?”: „… 35 lei pe noapte pentru fiecare persoană de la 14 ani. Copiii sub 14 ani nu plătesc. De exemplu, o noapte pentru două persoane de la 14 ani costă 160 lei.”;
- mesajul din formularul produsului: „Alege numărul de persoane de la 14 ani, ca să putem calcula rezervarea.”;
- sursa Regulamentului (`content/pagini/regulament-politici.html` și `docs/pagini-continut.md`): paragraful nou „La camping, copiii sub 14 ani au acces gratuit. De la 14 ani se plătește prețul întreg, pentru fiecare persoană.” (după paragraful cu „Tarifele de pe site…”; formulat „La camping” până răspunde proprietara dacă regula contează și la Glamping, Bungalow, tabere) și „un loc ocupat de o persoană peste 14 ani” în loc de „un loc ocupat de doi adulți” (decizie 18.12, vezi mai jos).

**Glamping și Bungalow:** prețul e pe unitate (noapte), nu pe persoană; pe site nu există o regulă pe vârstă acolo, deci nu s-a atins nimic. Dacă regula contează și acolo (de exemplu pentru patul suplimentar sau al treilea oaspete), proprietara spune cum.

**Pagina Regulament de pe site (în WordPress, o face proprietara):** pluginul nu schimbă paginile existente. În Pagini → Regulament & politici, la „Rezervare și anulare”, se adaugă după paragraful „Tarifele de pe site sunt pentru plata online…” paragraful „La camping, copiii sub 14 ani au acces gratuit. De la 14 ani se plătește prețul întreg, pentru fiecare persoană.”, iar la „Un cort sau o rulotă lăsate în camping fără oameni…” se scrie „o persoană peste 14 ani” în loc de „doi adulți” (hotărâre proprietară 18.12: un cort sau o rulotă lăsate fără oameni se plătesc ca un loc ocupat de **o** persoană, adică 90 + 35 = 125 lei, nu 160).

**BRW (cele 2 produse de camping, Cort și Rulotă): etichetele câmpurilor SE SCHIMBĂ în aceeași zi cu instalarea (pas obligatoriu).** Formularul de azi are „Adulți” (preț pe persoană, după majorare 35 lei) și „Copii < 18 ani” (preț 0). Cu regula nouă („sub 14 ani gratuit, de la 14 ani preț întreg”) un copil de 16 ani ar putea fi trecut la „Copii < 18 ani”, gratis, deci rezervarea ar fi calculată prea mic. De aceea etichetele devin, scrise exact așa: **„Persoane de la 14 ani”** (în loc de „Adulți”) și **„Copii sub 14 ani (gratuit)”** (în loc de „Copii < 18 ani”). Pluginul recunoaște ambele variante (fișa de cazare numără „Adulți” și „Persoane de la 14 ani” la fel, iar „Copii…” rămâne copii; mesajul din formular spune „numărul de persoane de la 14 ani” numai când câmpul se numește așa), deci nimic nu se strică dacă ordinea e alta, dar schimbarea trebuie făcută. Pașii exacți în BRW: după captura proprietarei. Notă: în fișa de cazare, numărul „Adultul k din N” va include și persoanele de 14–17 ani (plătesc prețul întreg); recepția înscrie doar adulții, iar numărătoarea e orientativă.

## Unde sunt prețurile
1. **Textele de pe site (pluginul, `includes/content.php` și `includes/offer-pages.php`):** cardurile de pe prima pagină, benzile și tabelele de prețuri, întrebările „Cât costă o noapte?” de pe Glamping, Bungalow și Camping. Se schimbă prin versiunea **1.11.3** (le instalează proprietara). Sunt „tarife orientative”.
2. **Prețul real (BRW, produsele WooCommerce):** Glamping, Bungalow, Cort și Rulotă. Numai proprietara le poate schimba (Claude nu are acces la WordPress). **Se schimbă în aceeași zi cu instalarea lui 1.11.3**, altfel site-ul arată un preț, iar calculatorul de rezervare cere altul. Prețul se schimbă în **toate intervalele** produsului, nu doar într-unul.
3. **Texte scrise de mână în WordPress, pe care pluginul nu le vede:** descrierile produselor WooCommerce, titlurile și descrierile Yoast scrise manual, articolele de blog, Google Business Profile, Facebook, Instagram. Proprietara caută acolo „195”, „235”, „350”, „450”, „80 lei”, „30 lei” și le corectează.

Rezervările deja făcute rămân la prețul vechi (comenzile WooCommerce au suma fixată).

## Ordinea în ziua schimbării
1. Backup (Softaculous).
2. Se instalează `gradina-ielelor-integration-1.11.3.zip` (verifici „Versiune încărcată” = 1.11.3).
3. Se schimbă prețurile în BRW, la cele 4 produse, în toate intervalele (pașii exacți: vezi mai sus, după captura proprietarei).
4. În BRW, la cele 2 produse de camping (Cort și Rulotă), se schimbă etichetele câmpurilor: „Persoane de la 14 ani” și „Copii sub 14 ani (gratuit)” (vezi mai sus).
5. În WordPress, Pagini → „Regulament & politici”: se adaugă paragraful cu regula copiilor și „o persoană peste 14 ani” în loc de „doi adulți” (hotărâre proprietară 18.12: un cort sau o rulotă lăsate fără oameni se plătesc ca un loc ocupat de **o** persoană, adică 90 + 35 = 125 lei, nu 160) (textele exacte sunt mai sus). Apoi, în Setări → Grădina Ielelor, la „Versiunea regulamentului”, se scrie „18.12.2026” (data în care textul nou a ajuns pe site; pagina a fost salvată de proprietară pe 18.12, verificat din afară) și se salvează (clienții care bifează regulamentul de acum acceptă textul nou; versiunea se trece în comenzi).
6. Claude verifică din afară: site-ul și calculatorul arată aceleași prețuri (Glamping 215 / 245; Bungalow 385 / 420; Cort, o noapte, două persoane de la 14 ani = 160, o persoană = 125; pat suplimentar 60), etichetele noi apar în formular, Regulamentul are textul nou.

## Revenire
Pluginul: se reinstalează 1.11.2 din Release-ul `v1.11.2` (sau din arhiva rulării Build). BRW: prețurile vechi se pun la loc, de proprietară.

## Cum a fost verificat
- `tools/local-wp/test-1-11-3.js` (WordPress local): fiecare preț nou apare unde trebuie, niciun preț vechi nu mai apare (text, JSON-LD, meta, cod sursă), Regulamentul rămâne neatins; `tools/local-wp/test-1-3-14.js` actualizat.
- Verificare independentă (un agent separat): completitudine (căutare în tot depozitul), corectitudine, teste. Constatările (verificări greșite pe prima pagină, regex-uri prea înguste, „doi adulți”) au fost corectate.
- A doua verificare independentă, pe regula copiilor (commit a30f7aa): a cerut și s-a făcut — etichetele din BRW devin pas obligatoriu în ziua instalării; mesajul din formular în trei trepte („Persoane de la 14 ani” / „Adulți” / alt câmp); regula din Regulament formulată „La camping, …” până răspunde proprietara pentru Glamping, Bungalow și tabere; pasul „Regulament + versiunea regulamentului” în lista zilei; „pe adult” scos din readme și docs; teste mai tari (lanțul real de etichete rulat cu PHP, 21 de etichete; nicio apariție „adult” în textul vizibil; mesajul formularului pe cele trei variante). Testul de etichete a fost verificat prin mutație (cu expresia lărgită la „persoan” pică).
