# Rezervări, într-un singur loc (pluginul 1.12.0)

În **Zona echipei → Rezervări** vezi, pe telefon, toate rezervările: de pe **site**, de pe **Airbnb**, de pe **Booking** și cele primite **la telefon** sau „din poartă”.
Totul se citește direct de site-ul nostru, pe serverul nostru. Nu e niciun serviciu nou la mijloc și nu plătești nimic în plus.

Adresa: **gradina-ielelor.ro/zona-echipei/rezervari/** (sau dala **Rezervări** de pe prima pagină a Zonei).

## Ce vezi

Sus, pe fiecare ecran:
- **În roșu, „Rezervare dublă”**: aceeași unitate e rezervată de două ori în aceleași nopți (de exemplu Bungalow 2 pe Airbnb și la telefon). Verifici și rezolvi cât mai repede.
- **În roșu, „Prea multe rezervări”**: rezervările de pe site nu spun mereu unitatea (Glamping 1, 2…). Dacă într-o noapte sunt mai multe rezervări decât unități (4 glampinguri, 4 bungalow-uri), apare aici.
- **În portocaliu, „Verifică: zile ocupate pe Booking peste o rezervare confirmată”**: pe Booking sunt închise zile care prind o rezervare sigură (de pe site, Airbnb sau telefon), dar și zile în plus față de ea. Pot fi doar zilele închise pentru rezervarea aceea (5starDesk le închide singur) sau o rezervare în plus pe Booking. Deschizi rândul și alegi ce este. Apar și în liste (Astăzi, Acum, 14 zile), cu eticheta portocalie **„Verifică”**.
- **„Programul automat al site-ului nu a rulat de X minute”** (numai la tine, administratorul): citirea la 5 minute sau prima listă a comenzilor de pe site întârzie de peste 15 minute. De obicei înseamnă că site-ul are puțini vizitatori și lipsește sarcina cron din cPanel: vezi pasul „Un pas pentru tine: citirea la 5 minute, sigur (cPanel)” de mai jos. Până atunci, calendarele se citesc când deschideți panoul.
- **Butoanele**: „+ Rezervare la telefon” și „Actualizează acum” (recitește calendarele Airbnb și Booking; cel mult o dată pe minut).
- **Când s-au citit calendarele**: „Airbnb: citit acum 3 min · Booking: citit acum 3 min”. Dacă un calendar nu se poate citi, scrie clar care, când s-a citit ultima dată cu bine și când se reîncearcă (de exemplu „Nu s-a putut citi calendarul Airbnb pentru Bungalow 2 (nu răspunde). Ultima citire reușită: 03.12.2026, 14:05. Reîncerc la 14:20.”). Până se citește din nou, vezi zilele de la ultima citire.
- **„Noi pe Airbnb și Booking”**: rezervările apărute de la ultima vizită. Rămân „Nou” până apasă cineva „Am văzut” sau deschide rezervarea.

Patru ecrane:
1. **Astăzi**: cine sosește și cine pleacă azi. La fiecare: unitatea, numele, telefonul (apeși și suni), câte persoane, de unde e rezervarea (Site, Airbnb, Booking, Telefon) și plata (plătit integral, plătit avans, de încasat la sosire, plata prin Airbnb…).
2. **Acum în Grădină**: cine doarme în Grădină în noaptea asta și când pleacă.
3. **Următoarele 14 zile**: sosirile, pe zile.
4. **Ocupare**: o grilă cu unitățile (Glamping 1–4, Bungalow 1–4) și zilele (14 sau 30). Fiecare căsuță e o noapte. Culori: **verde** = site, **roșu-coral** = Airbnb, **albastru** = Booking, **portocaliu** = telefon; **hașurat** = zile închise pe canal (blocate sau „ocupat”), **roșu închis cu „!”** = rezervare dublă. Pe telefon tragi grila spre stânga ca să vezi mai multe zile.

**Campingul** (corturi, rulote) se vinde pe locuri, nu pe unități: apare în liste, nu și în grilă.

### Ce știm de pe Airbnb și Booking
Calendarele lor au **numai zilele**, fără nume și fără telefon.
- **Airbnb**: „Reserved” = rezervare; „Not available” = zile blocate (de tine sau aduse din alt calendar). Zilele blocate nu apar în liste, doar în grilă (hașurat).
- **Booking**: scrie la toate „CLOSED - Not available”, deci nu se știe dacă e o rezervare sau zile închise de tine. Apar ca **„ocupat (Booking): rezervare sau zile blocate?”**.
- **Zilele închise pe Booking pentru o rezervare de pe alt canal** (5starDesk le închide singur): dacă toate nopțile lor sunt acoperite de rezervări sigure ale aceleiași unități (una sau mai multe, lipite), sunt doar „oglinda” acelor rezervări. Nu apar de două ori, nu sunt sosiri sau cazați în plus, nu sunt „Nou” și nu trimit email (dacă apar pe Booking înaintea rezervării Airbnb, sunt „Nou” până vine ea). Se văd doar în grilă, sub rezervarea adevărată. Dacă prind și zile în plus, apar sus, în portocaliu („Verifică”), și în liste cu eticheta „Verifică”.
- La fiecare, apeși **„Scrie numele, telefonul, o notă”**: alegi ce este (rezervare / zile blocate de noi / nu știu) și scrii numele, telefonul, persoanele și o notă, din aplicația Airbnb, din extranetul Booking sau din 5starDesk. Le vede apoi toată echipa de la recepție.
- Dacă o rezervare dispare din calendarul Airbnb sau Booking (anulată acolo), dispare și din panou.

### Unitatea la rezervările de pe site
Panoul trece o rezervare de pe site la o unitate (de exemplu Glamping 2) **numai dacă în comandă apare exact numele unității** („Glamping 2”, „bungalow 3”; literele mari, mici și diacriticele nu contează), o singură unitate și din aceeași categorie cu produsul. Altfel rezervarea apare „fără unitate” și se numără pe categorie (vezi „Prea multe rezervări”). Nu se ghicește din alte cifre ale comenzii (prețuri, cantități).

## Rezervare la telefon sau „din poartă”
1. **+ Rezervare la telefon**.
2. Alegi unitatea (sau „Camping, cort” / „Camping, rulotă”), sosirea, plecarea, numele, telefonul, câte persoane și plata: **Confirmată**, **Plătit avans**, **Plătit integral** sau **De încasat la sosire**. **Suma** o scrii și o vezi numai tu (administratorul). O notă, dacă e nevoie.
3. **Adaugă rezervarea**. Dacă unitatea e deja ocupată în acele zile, primești un avertisment chiar atunci.
4. **Important: rezervarea de aici nu închide zilele nicăieri.** Le închizi tu, ca până acum: în **5starDesk** (pentru Airbnb și Booking) și pe site, în modulul de rezervări (BRW). Panoul doar le arată pe toate la un loc și te anunță dacă se suprapun.
5. **Modifici** sau **anulezi** din „Modifică”, la rezervare. Anularea cere confirmare.
6. **Ștergi de tot** (numai tu, administratorul): jos, în pagina rezervării, **„Șterge de tot”** (cere confirmare). Rezervarea dispare cu totul, cu numele și telefonul. Folosești asta dacă un client cere să-i ștergi datele sau dacă ai adăugat-o din greșeală.
7. Ce s-a adăugat, modificat, anulat sau șters rămâne în **Istoric** (unitatea și zilele; fără numele clientului, telefon sau sumă).

## Cine ce vede
| Cont | Ce vede la Rezervări |
|---|---|
| **Administrator** (tu) | tot: liste, grilă, rezervări la telefon, **sume**, **setările** (calendare, emailuri, păstrarea datelor), „Șterge de tot”, istoricul rezervărilor |
| **Manager de magazin** | tot, **fără sume**, fără setări și fără „Șterge de tot”; vede și istoricul rezervărilor |
| **Recepție (Grădina)** | liste, grilă, rezervări la telefon, nume, telefoane, persoane, starea plății; **fără sume**, fără setări, fără „Șterge de tot”, fără istoric |
| **Vânzări (Grădina)** | **numai grila Ocupare** (liber / ocupat, cu sursa și zilele fiecărei ocupări) și avertismentul de rezervare dublă, fără nume, telefoane sau note și **fără butoane**. Orice altă adresă din Rezervări îi arată tot grila. Pagina lui doar citește ce e deja în baza de date: nu cere calendarele de la Airbnb sau Booking, iar serverul refuză orice formular trimis de pe contul lui. |
| Editor, clienți | nimic |

## Legarea calendarelor Airbnb și Booking (o singură dată, numai tu)
Pentru fiecare unitate și fiecare canal îți trebuie **linkul de export al calendarului** (iCal). Arată ca o adresă lungă care începe cu `https://` și de obicei se termină cu `.ics`.
**Linkul e secret**: cine îl are vede zilele ocupate. Nu-l trimite prin email sau pe chat; îl copiezi și îl lipești direct în pagina de setări. Nu se scrie nicăieri altundeva (nici în GitHub, nici în istoric, nici în emailuri). După salvare, pagina arată doar începutul lui („www.airbnb.com/…”).

### Airbnb (pentru fiecare anunț: Glamping 1–4, Bungalow 1–4)
1. Intri pe airbnb.ro, în modul gazdă, la **Anunțuri** și alegi anunțul (de exemplu Bungalow 2).
2. Deschizi **Disponibilitate** (sau **Calendar** → setările calendarului) și cauți **„Conectează calendare”** / **„Sincronizarea calendarului”**.
3. Alegi **„Exportă calendarul”** și **copiezi linkul** (începe cu `https://www.airbnb.` și conține `/calendar/ical/`).
Se face **din browser, pe computer**, nu din aplicația Airbnb. Calendarul exportat arată rezervările cu „Reserved” (fără nume) și zilele blocate cu „Not available” (inclusiv nopțile închise de regulile anunțului); cuprinde cam un an înainte.
Numele butoanelor se mai schimbă la Airbnb; dacă nu le găsești, caută în ajutorul Airbnb „export calendar” (pagina oficială: airbnb.com/help/article/99).

### Booking.com (pentru fiecare tip de cameră / unitate)
1. Intri în **extranetul Booking** (admin.booking.com).
2. **Tarife și disponibilitate** → **Sincronizează calendarele** (Sync calendars).
3. Alegi **„Adaugă o conexiune de calendar”**, dai un nume (de exemplu „Site”), apoi **„Exportă calendarul”** și **copiezi linkul** (începe cu `https://ical.booking.com/`). Booking scrie la toate zilele „CLOSED - Not available”.
Atenție: **dacă proprietatea e legată la un channel manager** (cum e 5starDesk), Booking poate ascunde sincronizarea prin calendar. Atunci întrebi 5starDesk dacă îți dă un link de export pentru fiecare unitate (vezi întrebările de la final). Ghidurile partenerilor Booking spun și că sincronizarea prin calendar se oferă numai pentru unități care sunt fiecare un tip de cameră cu o singură unitate; **nu am găsit o pagină oficială Booking**, deci se verifică în contul tău.

### Unde lipești linkurile
1. Zona echipei → **Rezervări** → jos, **„Setări: calendare (Airbnb, Booking), emailuri, păstrarea datelor”**.
2. La **Airbnb**, în dreptul fiecărei unități, lipești linkul ei; la fel la **Booking**.
3. **Salvează și citește calendarele**. Pagina îți spune imediat câte calendare a citit și dacă vreunul nu merge. La fiecare link vezi „citit acum … , N perioade ocupate”.
4. Ca să schimbi un link, lipești altul peste (câmpul gol păstrează linkul salvat). Ca să-l scoți: bifezi **„Scoate linkul”** și salvezi.
5. Dacă un link a ajuns unde nu trebuia: îl **resetezi** pe Airbnb sau Booking (se face un link nou) și îl lipești pe cel nou aici.

Ce linkuri primește pagina: numai `https://`, fără port sau parolă în adresă. Dacă linkul e scris greșit, îți spune „Linkul … nu e bun” și nu-l salvează. Dacă e scris bine, dar serverul lui nu răspunde (o problemă de internet sau de DNS), linkul **se salvează** și vezi „nu răspunde”; se reîncearcă singur. Din motive de siguranță, site-ul nu citește adrese care duc în rețele interne (de exemplu 10.…, 192.168.…, 169.254.…), nici direct, nici prin redirecționare, și urmează cel mult 2 redirecționări.

## Cât de repede apare o rezervare nouă
- Site-ul citește calendarele **la fiecare 5 minute** (numai pe site-ul principal, vezi „Copia de test”), plus **când deschizi panoul**, dar numai calendarele citite mai demult de 5 minute (pagina se reîncarcă singură dacă e ceva nou), și când apeși **„Actualizează acum”** (cel mult o dată pe minut, pentru toată echipa). Cât timp panoul e deschis, întreabă baza de date la 2–3 minute dacă s-a schimbat ceva (asta nu cere nimic de la Airbnb sau Booking).
- **Dar Airbnb și Booking nu-și actualizează linkul de export imediat**: o rezervare nouă apare în exportul lor după un timp care poate fi de la câteva minute la **câteva ore** (ei decid, nu noi; Airbnb își reîmprospătează singur calendarele importate la circa 3 ore, iar pentru export sursele citate de noi dau între 15 minute și 12–24 de ore). Pe live se măsoară cu o rezervare de probă. Deci „imediat” înseamnă: **cât de repede își actualizează ei exportul, plus cel mult 5 minute** la noi.
- Rezervări cu adevărat pe loc (anunțate de Airbnb/Booking în clipa în care se fac) există numai printr-un channel manager legat prin API, de exemplu 5starDesk, dacă oferă așa ceva pentru site-ul nostru.

### Blând cu Airbnb și Booking
Ca să nu ne blocheze pentru cereri prea dese:
- La fiecare citire, site-ul întreabă întâi „s-a schimbat ceva de data trecută?”. Dacă nu, Airbnb sau Booking răspund scurt, fără să trimită calendarul din nou. O citire întreagă se face oricum la 6 ore.
- Dacă un calendar dă eroare (Airbnb sau Booking spun „prea multe cereri”, au o problemă sau nu răspund), site-ul face **pauză** la calendarul acela: 5 minute, apoi 10, 20, 40, cel mult 60 de minute (sau cât cer ei). În panou vezi „Reîncerc la HH:MM”. Nici „Actualizează acum” nu-l cere în pauză. După o citire reușită, pauza dispare.
- O citire durează cel mult ~6 secunde pe calendar, iar „Actualizează acum” cel mult ~10 secunde în total; ce nu încape se citește la următoarea rulare de 5 minute.

### Un pas pentru tine: citirea la 5 minute, sigur (cPanel)
WordPress pornește sarcinile programate numai când cineva deschide site-ul. Noaptea, sau când site-ul are puțini vizitatori, citirea la 5 minute poate întârzia. Ca să meargă sigur, pui o sarcină în cPanel (o singură dată):
1. cPanel → **Cron Jobs** (Sarcini cron).
2. La **Common Settings** alegi **„Once Per Five Minutes (*/5 * * * *)”**.
3. La **Command** scrii (pe un singur rând):
   `wget -q -O /dev/null "https://gradina-ielelor.ro/wp-cron.php?doing_wp_cron" >/dev/null 2>&1`
4. **Add New Cron Job**.
Nu schimbi nimic altceva (nici în `wp-config.php`). Dacă hostingul nu are `wget`, înlocuiești începutul cu `curl -s -o /dev/null`.
Tot de aici (WP-Cron) se fac, o dată pe zi, curățenia datelor clienților (vezi mai jos) și lista completă a rezervărilor de pe site.

## Copia de test (staging)
**Site-ul principal e gradina-ielelor.ro** (cu sau fără www), fix, în pluginul nostru. Calendarele se citesc singure și emailurile pleacă **numai** de acolo. Nu contează unde ai făcut întâi setările: staging-ul sau o clonă Softaculous rămân copii de test, chiar dacă au aceleași setări și aceeași bază de date.
- Pe o **copie de test** (altă adresă, de exemplu staging.…, sau un site marcat în `wp-config.php` cu `WP_ENVIRONMENT_TYPE` = `staging`, `development` sau `local`) vezi sus **„Copie de test: calendarele nu se citesc automat”**. Nu pleacă emailuri, iar panoul nu cere calendarele singur. Tu (administratorul) le poți citi manual, cu „Actualizează acum”, tot fără emailuri.
- Numai dacă mutați site-ul pe alt domeniu: cine întreține site-ul adaugă în `wp-config.php` rândul `define('GI_SITE_PRINCIPAL', 'noul-domeniu.ro');`. Din pagină nu se poate schimba.

## Emailuri
- Când apare o **rezervare nouă pe Airbnb sau Booking**: „[Grădina Ielelor] Rezervare nouă pe Airbnb: Bungalow 2, 12–14 iun”. La Booking, unde nu se știe dacă e rezervare: „Zile ocupate noi pe Booking (rezervare sau blocare): …”.
- Zilele închise pe Booking doar pentru o rezervare de pe alt canal (oglinda ei) nu trimit email. Pentru că Booking își poate actualiza calendarul înaintea Airbnb, emailul pentru zilele închise noi pe Booking pleacă **după ~15 minute**, numai dacă nici atunci nu se dovedesc oglinda unei rezervări. În panou le vezi imediat („Nou”).
- Când apare o **rezervare dublă** nouă: „[Grădina Ielelor] Atenție, rezervare dublă: Bungalow 2, 12–14 iun: Airbnb și Telefon”.
- Emailurile nu au nume sau telefoane: numai unitatea și zilele.
- Pleacă la **adresa de administrare a site-ului**, dacă nu scrii alta în Setări. Le oprești debifând „Trimite un email…” în aceeași pagină.
- La prima citire a unui calendar nu pleacă emailuri pentru ce era deja acolo (nu sunt „noi”). O rezervare dublă existentă apare oricum în roșu în panou; emailul pleacă numai pentru cele apărute după aceea.
- Pleacă numai de pe site-ul principal, niciodată de pe o copie de test.

## Datele clienților (nume, telefoane, note)
- **Se șterg singure**: la **90 de zile** după plecare (sau după anulare), numele, telefonul și nota se șterg, o dată pe zi, atât la rezervările la telefon, cât și la ce a scris echipa pe rezervările din Airbnb și Booking. Rămân unitatea, zilele, starea plății și suma (pentru socoteli). Termenul îl schimbi în Setări → **„Datele clienților”** (între 1 și 1095 de zile).
- Evenimentele din calendarele Airbnb și Booking terminate de mai mult decât termenul acesta nu se mai adaugă, iar la cele vechi deja salvate se șterg numele, telefonul și nota. Rămân doar unitatea și zilele (fără date personale).
- **„Șterge de tot”** (numai tu): rezervarea la telefon dispare cu totul, oricând.
- **Când un client cere datele lui sau ștergerea lor** (GDPR): în administrarea WordPress, **Unelte → Exportă datele personale** sau **Unelte → Șterge datele personale**, cu adresa de email a clientului (ca până acum pentru comenzi). Panoul se alătură acestor unelte:
  - site-ul caută **telefonul** clientului în comenzile și contul lui de pe site (după adresa de email);
  - **exportul** cuprinde rezervările la telefon și notele echipei cu **exact același telefon**, cu starea și suma (numele singur nu ajunge: două persoane pot avea același nume și exportul se poate trimite clientului);
  - **ștergerea** atinge numai rândurile cu **exact același telefon** (+40 744 … = 0744 …), ca să nu ștergem din greșeală datele altcuiva cu același nume. Numele, telefonul și nota se golesc, zilele rămân;
  - dacă clientul n-a comandat niciodată pe site (de exemplu a sunat doar), site-ul nu-i știe telefonul și îți spune asta: atunci cauți rezervarea lui în panou și folosești „Șterge de tot” (sau golești numele și telefonul din „Modifică”).

### Dacă ștergi pluginul
**Nu folosi «Șterge» la modul: șterge definitiv rezervările de la telefon. Pentru revenire folosește pașii R1–R4** (din `docs/lansare.md`, „Revenirea în sub 5 minute”).
- **Dezactivarea** pluginului (pasul R1 din `docs/lansare.md`), **instalarea unei versiuni mai vechi peste** (R3) sau **restaurarea unui backup** (R4) **nu șterg** rezervările la telefon și notele: rămân în baza de date și reapar când pornești din nou 1.12.0. Dezactivarea oprește doar citirea la 5 minute și curățenia zilnică.
- **Ștergerea** pluginului din WordPress (Module → Șterge) șterge și tabelele rezervărilor (rezervările la telefon, zilele citite din calendare, notele echipei, cu numele și telefoanele), linkurile calendarelor și setările. Am ales așa ca să nu rămână date personale fără nicio curățenie după ce pluginul nu mai e. Dacă vrei să le păstrezi, înainte de ștergere notezi ce îți trebuie din panou.

## Ce nu face panoul (intenționat)
- **Nu închide și nu deschide zile pe site** (modulul de rezervări BRW) și nici în 5starDesk. Nu creează comenzi în WooCommerce. Disponibilitatea de pe site rămâne cum e acum.
- Nu schimbă nimic pe Airbnb sau Booking (doar citește calendarele lor).
- Nu arată sumele decât administratorului.

## Întrebări deschise (pentru tine)
1. **Unitatea exactă la rezervările de pe site.** Panoul o ia din comandă numai dacă în ea apare exact numele unității (de exemplu „Vehicle ID: Bungalow 3”). Altfel rezervarea apare „fără unitate” și se numără pe categorie. Ne trimiți o captură cu detaliile unei comenzi de Glamping de pe site (fără datele clientului)?
2. **Booking și 5starDesk.** Booking îți arată „Sincronizează calendarele” la fiecare unitate, sau e ascuns pentru că proprietatea e legată la 5starDesk? Dacă e ascuns, ne dă 5starDesk câte un link de export pe unitate?
3. **Importul de calendare din BRW** („Sync Order” și modulul „BRW iCal Fix”): creează comenzi în WooCommerce pentru rezervările de pe Airbnb sau Booking? Dacă da, ar apărea în panou de două ori (și ca „Site”); se rezolvă ușor (filtrul `gi_rezervari_comanda_inclusa`), după o captură. **De verificat pe staging, înainte de live.**
4. **Campingul**: câte locuri de cort și câte de rulotă sunt (pentru o numărătoare pe nopți, ca la glamping)? Până atunci campingul apare numai în liste.
5. **Cât păstrăm** numele și telefoanele clienților după plecare? Acum: **90 de zile** (se schimbă în Setări). E bine așa?
6. **Istoricul rezervărilor**: acum îl vezi tu și managerul de magazin. E bine așa?

## Pentru cine întreține site-ul
- Cod: `includes/class-gi-rezervari-panou.php` (ecranele, rezervările la telefon, rezervările duble, „oglinzile” Booking, păstrarea datelor, exportul și ștergerea datelor personale), `includes/class-gi-ical.php` (citirea calendarelor: verificarea adreselor, ETag / If-Modified-Since, pauza după erori, lacătul, programarea la 5 minute, emailurile), `assets/js/rezervari.js` (întrebarea „s-a schimbat ceva?” și recitirea la deschidere).
- Tabele: `{prefix}gi_rez_telefon` (rezervările la telefon) și `{prefix}gi_rez_ical` (zilele din calendare + ce scrie echipa). **Se șterg la ștergerea pluginului** (`uninstall.php`), împreună cu opțiunile; dezactivarea și înlocuirea cu altă versiune nu le ating.
- Opțiuni: `gi_ical_setari` (linkurile, adresa, emailurile pornite; nu se încarcă automat), `gi_ical_stare` (pe calendar: ultima citire, ETag, pauza), `gi_ical_activ`, `gi_ical_manual` (ultima „Actualizează acum”), `gi_ical_lacat` (lacătul citirii, rând în `wp_options`, cu expirare la 90 s), `gi_ical_asteapta` (zilele închise noi pe Booking al căror email așteaptă 15 minute), `gi_rez_conflicte`, `gi_rez_site_index` (lista internă a șederilor de pe site, fără date personale), `gi_rez_site_coada` (numerele comenzilor schimbate, de recitit la afișare), `gi_rez_site_ver`, `gi_rez_pastrare` (zilele de păstrare), `gi_rez_db`.
- Programări WP-Cron: `gi_rezervari_ical` la 5 minute (`gi_5min`; numai cât timp e legat cel puțin un calendar și numai pe site-ul principal), `gi_rezervari_zilnic` (curățenia datelor personale + lista completă a comenzilor de pe site), `gi_rezervari_index` (prima listă a comenzilor, o dată), `gi_rezervari_conflicte` (după schimbarea unei comenzi). Toate se opresc la dezactivare. Lista completă a comenzilor nu se face niciodată în timpul unei pagini.
- Site principal: `GI_Ical::is_primary()` = adresa site-ului (fără „www.”) e `gradina-ielelor.ro` (`GI_Ical::MAIN_HOST`) sau cea din constanta `GI_SITE_PRINCIPAL` (wp-config.php; `''` = niciun site principal), iar `wp_get_environment_type()` nu e `staging`, `development` sau `local`. Nu se salvează nimic din pagină. Filtrul `gi_ical_site_principal`.
- Cât timp lipsește lista comenzilor de pe site (prima instalare, până o face WP-Cron), nu se caută rezervări duble și nu pleacă emailuri (nici după aceea, pentru ce s-a adunat între timp). Emailurile, rezervările duble și emailurile ținute pentru Booking se fac sub lacătul citirii.
- Siguranța citirii: numai `https` pe portul 443, fără utilizator/parolă; IP-ul găsit la citire trebuie să fie public (fără 0/8, 10/8, 100.64/10, 127/8, 169.254/16, 172.16/12, 192.168/16, rețelele de documentare, multicast; IPv6 `::/96` (inclusiv `::1` și `::a.b.c.d`), `::ffff:0:0/96`, `::ffff:0:0:0/96`, `fc00::/7`, `fe80::/10`, `fec0::/10`, `ff00::/8`, `2001:db8::/32`, `2002::/16`; NAT64 `64:ff9b::/96` după IPv4-ul din el); conexiunea se fixează pe acel IP (cURL); cel mult 2 redirecționări, fiecare verificată la fel; 6 s pe cerere, 3 MB.
- Drepturi: `gi_rezervari`, `gi_ocupare`, `gi_rezervari_istoric`, `gi_rezervari_sume` și `gi_rezervari_setari` (ultimele două numai administratorul; „Șterge de tot” cere `gi_rezervari_setari`).
- Filtre: `gi_rezervari_unitati`, `gi_rezervari_categorie_comanda`, `gi_rezervari_unitate_comanda`, `gi_rezervari_comanda_inclusa`, `gi_ical_site_principal`; numai pentru testul local: `gi_ical_url_ok`, `gi_ical_ip_ok`, `gi_ical_resolve`.
- Datele personale: exportatorul și ștergătorul WordPress `gradina-ielelor-rezervari` (`wp_privacy_personal_data_exporters` / `_erasers`).
- Test local: `tools/local-wp/test-1-12-0.js` (vezi `tools/local-wp/README.md`).
