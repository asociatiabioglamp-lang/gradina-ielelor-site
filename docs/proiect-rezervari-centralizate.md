# Proiect: rezervările și informările, într-un singur loc

Data: 18.12.2026. Stare: **pornit, în lucru (18.12.2026, la cererea proprietarei)**. Se lucrează numai pe ramuri și local; **nimic nu se instalează pe staging sau pe live și niciun calendar nu se leagă fără aprobarea ei**.

## 1. Scopul, într-o frază
Echipa Grădinii vede **toate rezervările** (site, Airbnb, Booking, telefon) **într-un singur loc, pe telefon**, și primește **un semnal clar** când apare o rezervare nouă sau una dublă.

## 2. De ce
Azi nu există un loc unic:
- rezervările de pe site: WooCommerce (Comenzi, emailul „Comandă nouă”) și Recepția din Zona echipei;
- Airbnb și Booking: aplicațiile și emailurile lor, plus Extranet-ul Booking;
- 5starDesk: gândit să le strângă într-un calendar, dar legătura cu site-ul nu e verificată;
- rezervările la telefon: nicăieri.

Risc: **rezervare dublă** (aceeași unitate vândută pe două canale) și informații care ajung la persoane diferite.

## 3. Ce intră în proiect
1. Pagina **Zona echipei → Rezervări** (pluginul 1.12.0, făcută și verificată de agenți, **neinstalată**): liste (Astăzi, Acum în Grădină, următoarele 14 zile), grila „Ocupare” (Glamping 1–4, Bungalow 1–4), rezervări la telefon, avertismente „Rezervare dublă” și „Verifică”.
2. **Legarea calendarelor** Airbnb și Booking (linkuri iCal, citite de site la 5 minute).
3. **Informările**: rezervarea nouă apare marcată „Nou” în pagină și pleacă un email scurt (numai unitatea și zilele, fără nume) la adresa aleasă de proprietară.
4. **Cine ce vede**: administrator (tot, cu sume), manager de magazin (fără sume), Recepție (fără sume), Vânzări (numai grila liber/ocupat).
5. **Datele clienților**: nume și telefon se șterg singure după 90 de zile; export și ștergere la cerere (GDPR).

## 4. Ce NU intră (intenționat)
- Nu închide și nu deschide zile pe site, în 5starDesk, pe Airbnb sau pe Booking. Zilele se închid ca până acum.
- Nu aduce nume, prețuri sau plăți de la Airbnb și Booking: calendarele lor dau **numai zilele ocupate**. Numele și telefonul le scrie echipa, de mână, din aplicația lor.
- Nu înlocuiește 5starDesk și nu schimbă rezervările și plățile de pe site (WooCommerce, BRW, NETOPIA).
- Nu trimite nimic către clienți.
- **Metodele de plată** (Apple Pay, Google Pay, Revolut, PayPal, transfer) sunt **alt proiect**, cu pașii lui.
- **Trecerea pe 5starDesk ca motor de rezervări** rămâne planul de după lansare (`docs/5stardesk-integrare.md`).

## 5. Ce trebuie să existe înainte
- Versiunea **1.11.4** (rezervări timpurii) instalată pe live, **înainte de 26.12.2026, ora 12:00**. Panoul 1.12.0 se reface peste 1.11.4 și vine **după** ea (ramura o pregătește sesiunea principală).
- Pe staging calendarele nu se citesc singure și nu pleacă emailuri; administratorul le poate citi de mână, cu „Actualizează acum”. Testul cu rezervări reale pe Airbnb și Booking se face deci pe live.

## 6. Pașii

| Faza | Ce se face | Cine |
|---|---|---|
| 0. Acord | Proprietara confirmă scopul, ce intră și ce nu, răspunsurile de la secțiunea 8 | TU |
| 1. Pregătire | Linkurile iCal: Airbnb (Glamping 1–4, Bungalow 1–4) și Booking (aceleași unități). Se lipesc direct în pagina de setări, **nu se trimit în chat sau pe email**. La Booking, dacă „Sincronizează calendarele” e ascuns (proprietate legată la 5starDesk), se cere la 5starDesk un link de export pe unitate | TU |
| 2. Ramura | Panoul 1.12.0 peste 1.11.4, teste locale, verificare de un agent separat, arhivă numai din `tools/build-zip.sh` sau „Build” | CLAUDE |
| 3. Staging | Instalare, încercare cu date de probă; se verifică dacă importul de calendare din BRW creează comenzi (ar apărea de două ori) | TU + CLAUDE |
| 4. Aprobare | Proprietara privește capturile și spune „da” | TU |
| 5. Live | Backup, instalare, sarcina cron în cPanel (o dată la 5 minute), legarea calendarelor, test în ambele sensuri (rezervare de probă) | TU + CLAUDE |
| 6. Urmărire | 14 zile: verificat dacă apar rezervări duble false, dacă emailurile ajung, dacă „Verifică” are sens. Bilanț în `docs/decizii.md` | TU + CLAUDE |

Revenirea (dacă ceva nu merge): pașii R1–R4 din `docs/lansare.md`. Atenție: **nu se folosește „Șterge” la modul**, ci dezactivarea.

## 5a. De ținut minte (de la sesiunea principală, 18.12.2026)
- **1.11.4 își schimbă încă head-ul**: va primi un commit (coordonatele porții în linkul de hartă din subsol, două teste reparate). Când anunță noul head, fuziunea panoului se reface peste el. Arhiva 1.11.4 se schimbă odată cu el.
- **Rezervare plătită integral cu voucher** apare la administrator „0 lei”, fără explicație. Propunere: sub sumă, un rând cu reducerile (de exemplu „Early booking 2027 (−25%): −225 · voucher: −675”). De decis; nu e făcut.
- **Textele cu „Copiii sub 14 ani nu plătesc”** (întrebarea „Cât costă o noapte?” de la Camping și textul early booking) nu au fost aduse la formularea „au acces gratuit” decisă de proprietară. De hotărât cu ea.
- **Eticheta „peste 14 ani”** din modulul de rezervări nu e recunoscută la numărarea persoanelor din panou (numai „de la 14 ani”). De verificat cu o captură a unei comenzi reale.
- **La instalarea 1.11.4 pe live:** linkul „Deschide în Google Maps” din pagina Contact se schimbă de mână, în editor, pentru că pagina se desenează din conținutul ei din WordPress.

## 6a. Cine lucrează la ce (agenți specializați, numai citire și teste locale)
| Rol | Ce verifică | Ramură / rezultat |
|---|---|---|
| **Rezervări site propriu** | comenzile WooCommerce/BRW devin ședere în panou: unitate, date, stări ale comenzii, reduceri early booking și vouchere, regula de 14 ani, dubluri cu importul BRW | **raport primit**; corecții aplicate: etichete de date, categorie (Cort la rulote), plată cu voucher, memorie la liste mari |
| **Airbnb și Booking (calendare)** | citirea calendarelor iCal: formate reale, zile libere/ocupate, „oglinda” Booking, rezervări duble false, siguranța linkurilor, pașii pentru găsirea linkurilor | **raport primit**; corecții aplicate: calendar tăiat sau stricat nu mai șterge rezervări, o dublă nu se mai anunță de două ori; pașii din ghid corectați. **Rămâne un zgomot cunoscut:** dacă 5starDesk închide pe Booking zilele unei rezervări de pe site fără unitate, poate pleca un email în plus (îl lăsăm, ca să nu ascundem rezervări reale; depinde de întrebarea 5) |
| **Verificare independentă** | drepturi pe roluri, date personale, reguli din `CLAUDE.md`, calitatea fuziunii peste 1.11.4 | **două runde făcute**; corecții aplicate: exportul de date numai după telefon, texte fără „Claude”, ghid aliniat la cod; a doua rundă a scos o regulă nouă care putea ascunde rezervări reale |
| **Sesiunea site-ului** (Claude) | adună rapoartele, aplică corecțiile, construiește arhiva, o prezintă proprietarei | ramura `rezervari-panou-1-12-0-pe-1-11-4` (fuziune 502d422) |

Agenții nu modifică ramura și nu ating site-ul live. Corecțiile le aplică sesiunea site-ului, apoi un agent separat verifică din nou.

## 7. Cum știm că e gata
1. O rezervare de probă pe Airbnb și una pe Booking apar în pagină. **Cât durează se măsoară pe live**: Airbnb și Booking își actualizează exportul cu întârziere (de la câteva minute la câteva ore), iar la noi apare cel mult 5 minute după aceea.
2. O rezervare de probă făcută pe site apare în pagină, la unitatea corectă.
3. O rezervare la telefon pe zile deja ocupate dă avertisment.
4. Rezervarea dublă de probă dă email, cu unitatea și zilele.
5. Recepția vede numele, dar nu sumele; Vânzări vede numai grila.
6. Nicio eroare PHP din plugin și fără derulare pe orizontală, pe telefon și pe desktop.

## 8. Întrebări pentru proprietară (câte una, pe rând)
**Cele care decid dacă funcționează:**
1. **[Răspuns 19.12.2026: „Sincronizează calendarele” e vizibil în Extranet, iar unitățile Glamping și Bungalow apar separat în listă. De verificat: butonul „Exportă calendarul” la fiecare unitate.]** La Booking, „Sincronizează calendarele” e vizibil sau ascuns? Dacă e ascuns: dă 5starDesk un link de export pe unitate? Fiecare Glamping și Bungalow e un tip de cameră cu o singură unitate pe Booking?
2. O captură cu o comandă reală de Glamping din WooCommerce → Comenzi, zona cu rândul rezervat (fără datele clientului). Etichetele de acolo („Check in”? „Pick-up Date”?) decid dacă panoul vede rezervările de pe site. La fel pentru un Bungalow, un Cort și o comandă plătită cu voucher.
3. O captură cu WooCommerce → Booking & Rental → Sync Order (sunt linkuri de calendar puse? apar comenzi fără client în Comenzi?).
4. În setările OVABRW: ce stări de comandă blochează zilele (și „În așteptare”)?
5. Primește site-ul rezervări de la 5starDesk sau le trimite el spre Booking și Airbnb azi?

**Cele de organizare:**
6. Cine folosește pagina: numai tu sau și recepția?
7. La ce adresă de email pleacă informările? (Implicit: adresa de administrare a site-ului.)
8. La ce email și pe ce telefoane primești acum notificările de la Airbnb și Booking? (Se vede numai din conturile tale.)
9. Câte locuri de cort și de rulotă are campingul? (Pentru numărătoare pe nopți. Până atunci campingul apare numai în liste.)
10. Păstrăm numele și telefoanele clienților 90 de zile după plecare?
11. Se vând festivaluri sau vizite de o zi prin același modul, cu aceeași dată la sosire și plecare?

## 9. Riscuri
| Risc | Ce facem |
|---|---|
| Booking ascunde sincronizarea cât timp e legat la 5starDesk | Cerem la 5starDesk câte un link de export pe unitate |
| Calendarele sunt actualizate cu întârziere de Airbnb și Booking | Spunem asta pe pagină; pentru semnal pe loc ar trebui o legătură prin API (etapa 5starDesk) |
| Booking scrie la toate „închis”, fără să arate dacă e rezervare sau zile blocate | Etichetă „rezervare sau zile blocate?”; echipa alege ce este |
| Rezervări de pe site „fără unitate” sau cu alte etichete decât cele așteptate | Se numără pe categorie; panoul ar putea arăta zero rezervări de pe site fără să dea eroare. Se verifică cu o captură a unei comenzi reale înainte de live |
| Comandă plătită, dar rămasă „În așteptare” (confirmarea NETOPIA nu a ajuns) | Nu se numără în panou (se numără numai comenzile „Processing”, „Completed” și „On hold”). De trecut în ghid |
| Un calendar vine tăiat sau stricat | Panoul păstrează datele de la ultima citire bună și arată eroarea (corectat în ramura de lucru) |
| Un export Airbnb sau Booking vine cu întârziere de ore | Se spune pe pagină; semnal imediat ar cere legarea prin API cu 5starDesk (etapa următoare) |
| Date personale (nume, telefon) | Ștergere automată după 90 de zile; se verifică cu juristul dacă politica de confidențialitate trebuie completată înainte de live |
| Linkurile iCal sunt secrete | Nu se scriu în chat, email sau GitHub; la scurgere se resetează în Airbnb/Booking |

## 10. Documente
- Cum funcționează pagina, pas cu pas: `docs/rezervari-panou.md` (pe ramura `rezervari-panou-1-12-0`).
- 5starDesk: `docs/5stardesk-integrare.md`, `docs/plati-rezervari.md`.
- Revenire și lansare: `docs/lansare.md`. Conturi și accese: `docs/independenta.md`.
