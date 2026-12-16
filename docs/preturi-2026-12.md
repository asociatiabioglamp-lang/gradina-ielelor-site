# Prețurile de cazare: majorare cu 10% (decizia din 16.12.2026)

**Cerută de proprietară (16.12.2026):** „prețurile de pe site trebuiesc indexate cu 10%”, apoi: rotunjit **la 5 lei**; se aplică **cât mai repede** („o să avem o promoție early booking”); se măresc **numai prețurile de cazare**. Versiunea pluginului: **1.11.3**.

## Valorile
| Ce | Vechi | Nou (+10%, rotunjit la 5 lei) |
|---|---|---|
| Camping: loc de cort sau de rulotă / noapte | 80 lei | **90 lei** |
| Camping: pentru fiecare adult / noapte | 30 lei | **35 lei** |
| Camping: exemplu, doi adulți, o noapte | 140 lei | **160 lei** (un adult: 110 → **125**) |
| Glamping, în timpul săptămânii | de la 195 lei | **de la 215 lei** |
| Glamping, vineri și sâmbătă | 235 lei | **260 lei** |
| Glamping, pat suplimentar | 55 lei | **60 lei** |
| Bungalow, în timpul săptămânii | de la 350 lei | **de la 385 lei** |
| Bungalow, vineri și sâmbătă | 450 lei | **495 lei** |

Calcul: 80 → 88 → 90; 30 → 33 → 35; 195 → 214,5 → 215; 235 → 258,5 → 260; 55 → 60,5 → 60; 350 → 385; 450 → 495.

**Nu se schimbă:** festivalurile și evenimentele (fără prețuri pe site, se negociază); voucherele (suma o alege proprietara la generare); garanția de 50 de lei pentru grătar, perie sau topor; tariful cu 10% mai mare la plata în locație (rămâne procent, calculat peste noul preț).

## Unde sunt prețurile
1. **Textele de pe site (pluginul, `includes/content.php` și `includes/offer-pages.php`):** cardurile de pe prima pagină, benzile și tabelele de prețuri, întrebările „Cât costă o noapte?” de pe Glamping, Bungalow și Camping. Se schimbă prin versiunea **1.11.3** (le instalează proprietara). Sunt „tarife orientative”.
2. **Prețul real (BRW, produsele WooCommerce):** Glamping, Bungalow, Cort și Rulotă. Numai proprietara le poate schimba (Claude nu are acces la WordPress). **Se schimbă în aceeași zi cu instalarea lui 1.11.3**, altfel site-ul arată un preț, iar calculatorul de rezervare cere altul. Prețul se schimbă în **toate intervalele** produsului, nu doar într-unul.
3. **Texte scrise de mână în WordPress, pe care pluginul nu le vede:** descrierile produselor WooCommerce, titlurile și descrierile Yoast scrise manual, articolele de blog, Google Business Profile, Facebook, Instagram. Proprietara caută acolo „195”, „235”, „350”, „450”, „80 lei”, „30 lei” și le corectează.

Rezervările deja făcute rămân la prețul vechi (comenzile WooCommerce au suma fixată).

## Ordinea în ziua schimbării
1. Backup (Softaculous).
2. Se instalează `gradina-ielelor-integration-1.11.3.zip` (verifici „Versiune încărcată” = 1.11.3).
3. Se schimbă prețurile în BRW, la cele 4 produse (pașii exacți: vezi mai jos, după captura proprietarei).
4. Claude verifică din afară: site-ul și calculatorul arată aceleași prețuri (Glamping 215 / 260; Bungalow 385 / 495; Cort, o noapte, doi adulți = 160, un adult = 125; pat suplimentar 60).

## Revenire
Pluginul: se reinstalează 1.11.2 din Release-ul `v1.11.2` (sau din arhiva rulării Build). BRW: prețurile vechi se pun la loc, de proprietară.

## Cum a fost verificat
- `tools/local-wp/test-1-11-3.js` (WordPress local): fiecare preț nou apare unde trebuie, niciun preț vechi nu mai apare (text, JSON-LD, meta, cod sursă), Regulamentul rămâne neatins; `tools/local-wp/test-1-3-14.js` actualizat.
- Verificare independentă (un agent separat): completitudine (căutare în tot depozitul), corectitudine, teste. Constatările (verificări greșite pe prima pagină, regex-uri prea înguste, „doi adulți”) au fost corectate.
