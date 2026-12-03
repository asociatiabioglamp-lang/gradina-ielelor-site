// Test pentru versiunea 1.12.0 (Zona echipei → Rezervări), pe WordPress local pornit pe 127.0.0.1:9400 (vezi tools/local-wp/README.md).
// NUMAI LOCAL: se autentifică cu admin/password, creează și șterge comenzi, conturi și calendare de probă.
// Are nevoie de:
//  - mu-plugin-urile din tools/local-wp/mu-plugins (inclusiv gi-test-1-12-0.php și gi-test-1-5-0.php) și WooCommerce activ;
//  - un server de fișiere pe 127.0.0.1:9411 care servește folderul GI_ICS_DIR (aici se scriu calendarele de probă), de ex.:
//        mkdir -p /tmp/gi-ics && python3 -m http.server 9411 --bind 127.0.0.1 --directory /tmp/gi-ics
// Variabile: GI_ICS_DIR (obligatorie), GI_SHOTS (folder pentru capturi; cu ea se fac și capturile cu tools/shot.js), GI_PHP_LOG (jurnalul PHP al WordPress-ului local).
// Calendarele de probă sunt inventate (nu sunt linkuri reale Airbnb sau Booking) și se șterg la final, ca și comenzile, conturile și rezervările de probă.
// Verifică:
//  - setările calendarelor: numai administratorul; linkul greșit se refuză; linkul salvat nu se mai arată întreg și stă numai în setări (nu în istoric);
//    prima citire nu face „Nou” și nu trimite emailuri; programarea la 5 minute (WP-Cron) există și dispare la dezactivare;
//  - citirea calendarelor: Airbnb „Reserved” = rezervare, „Not available” = zile blocate, Booking „CLOSED - Not available” = ocupat (nu se știe);
//    descrierea evenimentului (cu ultimele cifre ale telefonului) nu se păstrează; calendarul care nu răspunde → mesaj clar, cu ultima citire reușită;
//  - rezervarea nouă pe Airbnb → „Nou” + email fără date personale; „Am văzut” scoate „Nou”; rezervarea anulată pe Airbnb dispare;
//  - rezervarea la telefon: validare, salvare, avertisment de suprapunere, rezervare dublă (roșu, sus și în grilă) + email; anulare; istoric fără date personale;
//  - comenzile de pe site: sosiri, plecări, unitatea din comandă, capacitatea depășită pe categorie;
//  - ecranele Astăzi, Acum în Grădină, Următoarele 14 zile, Ocupare (14 și 30 de zile), fără derulare pe orizontală pe telefon;
//  - recitirea la deschiderea panoului (calendare citite mai demult de 2 minute) și „ultima citire: acum X min”;
//  - drepturile: Vânzări vede numai grila, fără nume și telefoane, și e refuzat de server la orice formular (chiar cu cod de siguranță valid);
//    Recepție și managerul de magazin văd tot, fără sume și fără setări; suma pusă de administrator rămâne când Recepția modifică rezervarea.
// Rulează: GI_ICS_DIR=/tmp/gi-ics NODE_PATH="$(npm root -g)" node tools/local-wp/test-1-12-0.js     Iese cu cod 1 dacă o verificare pică.
const { chromium } = require('playwright');
const fs = require('fs');
const os = require('os');
const path = require('path');
const { execFileSync } = require('child_process');
const BASE = process.env.GI_BASE || 'http://127.0.0.1:9400';
if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) {
  console.error('Refuz să rulez pe ' + BASE + ': testul e numai pentru WordPress-ul local (GI_BASE=http://127.0.0.1:9400).');
  process.exit(2);
}
const ICS_DIR = process.env.GI_ICS_DIR || '';
if (!ICS_DIR || !fs.existsSync(ICS_DIR)) {
  console.error('Lipsește GI_ICS_DIR (folderul servit pe http://127.0.0.1:9411/).');
  process.exit(2);
}
const ICS_BASE = 'http://127.0.0.1:9411/';
const SHOTS = process.env.GI_SHOTS || '';
const PHP_LOG = process.env.GI_PHP_LOG || '';
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'gi1120-'));
const SHOT_TOOL = path.join(__dirname, '..', 'shot.js');
let failures = 0;
function ok(condition, text) {
  console.log((condition ? '[OK]     ' : '[EROARE] ') + text);
  if (!condition) { failures++; }
}
const ZONA = BASE + '/zona-echipei/';
const REZ = ZONA + 'rezervari/';
const PASS = 'Rz-proba-parola-2026';
const FILES = { g1: 'gi-test-airbnb-g1.ics', b2a: 'gi-test-airbnb-b2.ics', b2b: 'gi-test-booking-b2.ics', g3b: 'gi-test-booking-g3.ics', b4: 'gi-test-airbnb-b4-lipsa.ics' };
// Datele „personale” de probă (inventate): nu trebuie să apară în emailuri, istoric sau la Vânzări.
const P = { t1: 'Maria Telefonescu', t1tel: '0722 111 222', t2: 'Ion Cortescu', t2tel: '0733 333 444', site: 'Sitescu', sitetel: '0744555666', bk: 'Radu Bookingescu', bktel: '0755 777 888' };
const logSize = () => { try { return PHP_LOG ? fs.statSync(PHP_LOG).size : 0; } catch (e) { return 0; } };

let TODAY = '';
function d(n) {
  const t = new Date(TODAY + 'T12:00:00Z');
  t.setUTCDate(t.getUTCDate() + n);
  return t.toISOString().slice(0, 10);
}
const ymd = (iso) => iso.replace(/-/g, '');
function ics(events) {
  const lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Test Gradina//Calendar de proba//RO', 'CALSCALE:GREGORIAN'];
  for (const e of events) {
    lines.push('BEGIN:VEVENT');
    if (e.tzid) {
      lines.push('DTSTART;TZID=Europe/Bucharest:' + ymd(e.s) + 'T140000', 'DTEND;TZID=Europe/Bucharest:' + ymd(e.p) + 'T110000');
    } else {
      lines.push('DTSTART;VALUE=DATE:' + ymd(e.s), 'DTEND;VALUE=DATE:' + ymd(e.p));
    }
    lines.push('UID:' + e.uid, 'SUMMARY:' + e.sum);
    if (e.desc) {
      // un rând lung, „împăturit” ca în calendarele reale (RFC 5545: continuarea începe cu un spațiu)
      lines.push('DESCRIPTION:' + e.desc.slice(0, 60), ' ' + e.desc.slice(60));
    }
    lines.push('END:VEVENT');
  }
  lines.push('END:VCALENDAR');
  return lines.join('\r\n') + '\r\n';
}
const writeIcs = (name, events) => fs.writeFileSync(path.join(ICS_DIR, name), ics(events));

(async () => {
  const browser = await chromium.launch();
  const newCtx = (opts) => browser.newContext(Object.assign({ viewport: { width: 390, height: 844 } }, opts || {}));
  const api = async (ctx, q) => { const r = await ctx.request.get(BASE + '/?gi_test=' + q); return r.json(); };
  async function login(user, pass, opts) {
    const ctx = await newCtx(opts);
    const p = await ctx.newPage();
    p.setDefaultTimeout(90000);
    p.on('dialog', (dlg) => dlg.accept());
    await p.goto(BASE + '/wp-login.php', { waitUntil: 'domcontentloaded' });
    await p.fill('#user_login', user);
    await p.fill('#user_pass', pass);
    await Promise.all([p.waitForNavigation({ waitUntil: 'domcontentloaded' }), p.click('#wp-submit')]);
    return { ctx, p };
  }
  const text = async (p) => (await p.locator('.gi-zona').innerText()).replace(/\s+/g, ' ');
  const noHScroll = async (p) => p.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth);
  const log0 = logSize();

  // ---------- Pregătire ----------
  const A = await login('admin', 'password');
  const ap = A.p;
  const reset = await api(A.ctx, 'rz_reset');
  TODAY = reset.azi;
  ok(reset.ok && reset.tabele && /^\d{4}-\d{2}-\d{2}$/.test(TODAY), 'tabelele rezervărilor există (gi_rez_telefon, gi_rez_ical); azi = ' + TODAY);
  await api(A.ctx, 'rz_sterge_comenzi');
  await api(A.ctx, 'rz_sterge_utilizatori');
  await api(A.ctx, 'rz_emailuri');
  writeIcs(FILES.g1, [
    { uid: 'a-g1-1@airbnb.com', sum: 'Reserved', s: d(0), p: d(3), desc: 'Reservation URL: https://www.airbnb.com/hosting/reservations/details/HMTEST12345\\nPhone Number (Last 4 Digits): 4321' },
    { uid: 'a-g1-2@airbnb.com', sum: 'Airbnb (Not available)', s: d(20), p: d(25) },
  ]);
  writeIcs(FILES.b2a, [
    { uid: 'a-b2-1@airbnb.com', sum: 'Reserved', s: d(-1), p: d(2) },
    { uid: 'a-b2-2@airbnb.com', sum: 'Not available', s: d(5), p: d(7) },
  ]);
  writeIcs(FILES.b2b, [
    { uid: 'b-b2-1@booking.com', sum: 'CLOSED - Not available', s: d(-1), p: d(2) },
    { uid: 'b-b2-2@booking.com', sum: 'CLOSED - Not available', s: d(10), p: d(12) },
  ]);
  writeIcs(FILES.g3b, [{ uid: 'b-g3-1@booking.com', sum: 'CLOSED - Not available', s: d(3), p: d(4), tzid: true }]);
  try { fs.unlinkSync(path.join(ICS_DIR, FILES.b4)); } catch (e) { /* nu există: bine, trebuie să lipsească */ }

  // ---------- Setările calendarelor (administrator) ----------
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  ok(await ap.locator('input[type="url"]').count() === 16, 'setări: câte un câmp de link pentru fiecare unitate (8) și fiecare canal (2)');
  await ap.fill('#gi-rz-url-airbnb-glamping-2', 'http://exemplu.ro/calendar.ics');
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('.gi-rz-setari button[type="submit"]')]);
  let t = await text(ap);
  ok(/Linkul pentru Airbnb, Glamping 2 nu e bun/.test(t), 'setări: linkul fără https (și nu de la Airbnb) e refuzat, cu mesaj clar');
  ok(!(await api(A.ctx, 'rz_cauta&q=' + encodeURIComponent('exemplu.ro/calendar'))).optiuni.length, 'setări: linkul refuzat nu s-a salvat');
  await ap.fill('#gi-rz-url-airbnb-glamping-1', ICS_BASE + FILES.g1);
  await ap.fill('#gi-rz-url-airbnb-bungalow-2', ICS_BASE + FILES.b2a);
  await ap.fill('#gi-rz-url-booking-bungalow-2', ICS_BASE + FILES.b2b);
  await ap.fill('#gi-rz-url-booking-glamping-3', ICS_BASE + FILES.g3b);
  await ap.fill('#gi-rz-url-airbnb-bungalow-4', ICS_BASE + FILES.b4);
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('.gi-rz-setari button[type="submit"]')]);
  t = await text(ap);
  ok(/Am salvat setările\. Am citit 4 calendare; 1 nu s-au putut citi/.test(t), 'setări: salvate și citite imediat (4 calendare citite, 1 cu eroare)');
  const html = await ap.content();
  ok(!html.includes(FILES.g1) && !html.includes('9411/gi-test'), 'setări: linkurile salvate nu se mai arată întregi (numai „127.0.0.1/…”)');
  ok(/Salvat: 127\.0\.0\.1\/…/.test(t) && /citit acum câteva secunde, 2 perioade ocupate/.test(t), 'setări: la fiecare link, începutul lui și ultima citire');
  ok(await ap.locator('#gi-rz-url-airbnb-glamping-1').inputValue() === '', 'setări: câmpul rămâne gol după salvare (linkul nu se trimite înapoi în pagină)');
  const where = await api(A.ctx, 'rz_cauta&q=' + encodeURIComponent(FILES.g1));
  ok(where.optiuni.length === 1 && where.optiuni[0] === 'gi_ical_setari' && where.istoric === 0 && where.ical === 0, 'linkul calendarului stă numai în setări (nu în istoric, nu în tabele)');
  const em0 = (await api(A.ctx, 'rz_emailuri')).emailuri;
  ok(em0.length === 0, 'prima citire a calendarelor: niciun email (rezervările de dinainte nu sunt „noi”)');
  let tab = await api(A.ctx, 'rz_tabele');
  ok(tab.ical.every((r) => r.vazut), 'prima citire: nicio rezervare marcată „Nou”');
  const cls = (sursa, unit, s) => (tab.ical.find((r) => r.sursa === sursa && r.unitate === unit && r.sosire === s) || {}).clasa;
  ok(cls('airbnb', 'glamping-1', d(0)) === 'rezervare' && cls('airbnb', 'glamping-1', d(20)) === 'blocare' && cls('airbnb', 'bungalow-2', d(5)) === 'blocare', 'Airbnb: „Reserved” = rezervare, „Not available” = zile blocate');
  ok(cls('booking', 'bungalow-2', d(10)) === 'ocupat' && cls('booking', 'glamping-3', d(3)) === 'ocupat', 'Booking: „CLOSED - Not available” = ocupat (nu se știe dacă e rezervare); data cu fus orar (TZID) citită corect');
  ok((await api(A.ctx, 'rz_cauta&q=4321')).ical === 0 && (await api(A.ctx, 'rz_cauta&q=HMTEST')).optiuni.length === 0, 'descrierea din calendar (linkul rezervării, cifrele telefonului) nu se păstrează');
  const cron = await api(A.ctx, 'rz_cron');
  ok(cron.programat === 'gi_5min' && cron.interval === 300 && cron.activ === '1', 'citirea la 5 minute e programată (WP-Cron, programarea „gi_5min”)');

  // ---------- Comenzi de pe site ----------
  const o1 = await api(A.ctx, 'rz_comanda&produs=Bungalow&unitate=' + encodeURIComponent('Bungalow 3') + '&sosire=' + d(0) + '&plecare=' + d(2) + '&nume=Elena&prenume=' + P.site + '&tel=' + P.sitetel);
  const o2 = await api(A.ctx, 'rz_comanda&produs=Glamping&sosire=' + d(2) + '&plecare=' + d(4) + '&nume=Dan&prenume=Fararescu');
  const o3 = await api(A.ctx, 'rz_comanda&produs=Glamping&sosire=' + d(-2) + '&plecare=' + d(0) + '&nume=Vlad&prenume=Plecatescu');
  ok(o1.id && o2.id && o3.id, 'trei comenzi de probă (Bungalow 3 azi, Glamping fără unitate peste 2 zile, Glamping care pleacă azi)');

  // ---------- Rezervare la telefon (administrator) ----------
  await ap.goto(REZ + 'nou/', { waitUntil: 'load' });
  await ap.selectOption('#gi-rz-unitate', 'bungalow-2');
  await ap.fill('#gi-rz-sosire', d(3));
  await ap.fill('#gi-rz-plecare', d(1));
  await ap.fill('#gi-rz-nume', P.t1);
  await ap.fill('#gi-rz-telefon', P.t1tel);
  await ap.fill('#gi-rz-persoane', '3');
  await ap.check('input[name="stare"][value="avans"]');
  await ap.fill('#gi-rz-suma', '450');
  await ap.fill('#gi-rz-nota', 'vin cu un câine');
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('.gi-rz-form button[type="submit"]')]);
  t = await text(ap);
  ok(/Plecarea trebuie să fie după sosire/.test(t) && await ap.locator('#gi-rz-nume').inputValue() === P.t1, 'telefon: plecarea înainte de sosire e refuzată, iar ce s-a scris rămâne în formular');
  ok((await api(A.ctx, 'rz_tabele')).telefon.length === 0, 'telefon: nimic salvat după eroare');
  await ap.fill('#gi-rz-sosire', d(1));
  await ap.fill('#gi-rz-plecare', d(3));
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('.gi-rz-form button[type="submit"]')]);
  t = await text(ap);
  ok(/Am adăugat rezervarea\./.test(t) && /închide aceleași zile și în 5starDesk/.test(t), 'telefon: rezervarea e salvată, cu amintirea să se închidă zilele în 5starDesk și pe site');
  ok(/Bungalow 2 e deja rezervată .* \(Airbnb\)/.test(t), 'telefon: avertisment la salvare — unitatea e deja rezervată pe Airbnb în acele zile');
  ok(/\/rezervari\/\d+\/$/.test(ap.url()) && await ap.locator('#gi-rz-suma').inputValue() === '450', 'telefon: după salvare se deschide rezervarea, cu suma (administrator)');
  tab = await api(A.ctx, 'rz_tabele');
  const T1 = tab.telefon[0];
  ok(T1 && T1.unitate === 'bungalow-2' && T1.sosire === d(1) && T1.stare === 'avans' && Number(T1.suma) === 450 && T1.nume === P.t1, 'telefon: rândul din tabel are unitatea, datele, plata și suma');
  let mails = (await api(A.ctx, 'rz_emailuri')).emailuri;
  const dbl = mails.find((m) => /rezervare dublă/i.test(m.subject));
  ok(!!dbl && /^\[Grădina Ielelor\] Atenție, rezervare dublă: Bungalow 2, .*Airbnb și Telefon/.test(dbl.subject), 'email la rezervarea dublă nou apărută: ' + (dbl ? dbl.subject : '(niciunul)'));
  ok(!!dbl && dbl.to === 'admin@localhost.com', 'emailul pleacă la adresa de administrare a site-ului (nu e scrisă alta în setări)');
  ok(mails.every((m) => !(m.subject + m.message).includes('Telefonescu') && !(m.subject + m.message).includes('0722') && !(m.subject + m.message).includes('9411')), 'emailurile nu au numele, telefonul sau linkul calendarului');
  // a doua rezervare la telefon: camping, sosire azi
  await ap.goto(REZ + 'nou/', { waitUntil: 'load' });
  await ap.selectOption('#gi-rz-unitate', 'camping-cort');
  await ap.fill('#gi-rz-sosire', d(0));
  await ap.fill('#gi-rz-plecare', d(2));
  await ap.fill('#gi-rz-nume', P.t2);
  await ap.fill('#gi-rz-telefon', P.t2tel);
  await ap.fill('#gi-rz-persoane', '2');
  await ap.check('input[name="stare"][value="la_sosire"]');
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('.gi-rz-form button[type="submit"]')]);
  ok(/Am adăugat rezervarea\./.test(await text(ap)), 'telefon: a doua rezervare (Camping, cort) salvată');

  // ---------- Astăzi ----------
  await ap.goto(REZ, { waitUntil: 'load' });
  t = await text(ap);
  ok(/Rezervare dublă.*Bungalow 2, .*: Airbnb și Telefon/.test(t), 'sus, în roșu: rezervarea dublă (Bungalow 2, Airbnb și Telefon), fără nume');
  const sosiri = (await ap.locator('.gi-zona-card').filter({ hasText: 'Sosiri' }).innerText()).replace(/\s+/g, ' ');
  const [inPart, outPart] = sosiri.split(/Plecări \d+/);
  ok(/Sosiri 3/.test(sosiri) && /Glamping 1 Airbnb/.test(inPart) && /Bungalow 3 Site Elena Sitescu/.test(inPart) && /Camping, cort Telefon Ion Cortescu · 2 persoane/.test(inPart), 'Astăzi, sosiri: Glamping 1 (Airbnb), Bungalow 3 (site, cu unitatea din comandă), Camping (telefon)');
  ok(/Numele nu vine din Airbnb/.test(inPart) && /plata prin Airbnb/.test(inPart) && /de încasat la sosire/.test(inPart), 'Astăzi: la Airbnb „numele nu vine din Airbnb” și „plata prin Airbnb”; la telefon starea plății');
  ok(/Glamping Site Vlad Plecatescu/.test(outPart || ''), 'Astăzi, plecări: comanda de Glamping care pleacă azi');
  ok(await ap.locator('a[href="tel:0733333444"]').count() === 1, 'Astăzi: telefonul clientului e buton de apel (tel:)');
  const recLink = ap.locator('a:has-text("Vezi la Recepție")').first();
  const recHref = await recLink.getAttribute('href');
  ok(/\/receptie\/\?cod=[A-Z0-9-]+$/.test(recHref || '') && !/Sitescu|nume=/.test(recHref || ''), 'Astăzi: legătura spre Recepție merge cu codul rezervării (fără numele clientului în adresă)');
  const rp = await A.ctx.newPage();
  await rp.goto(recHref, { waitUntil: 'load' });
  const recText = (await rp.locator('.gi-zona').innerText()).replace(/\s+/g, ' ');
  ok(/Rezervant Elena Sitescu/.test(recText) && /Plecare .*\(2 nopți\)/.test(recText) && /Adulți 2/.test(recText), 'Recepție (rezumatul comenzii, refăcut în 1.12.0): sosire, plecare, nopți, adulți, ca înainte');
  await rp.close();
  ok(await noHScroll(ap), 'Astăzi (390 px): fără derulare pe orizontală');
  ok(/Airbnb: citit acum [^·]+· Booking: citit acum /.test(t), 'sus: ultima citire pentru fiecare canal');
  ok(/Nu s-a putut citi calendarul Airbnb pentru Bungalow 4 \(răspunde cu o eroare\)\. Ultima citire reușită: niciodată\./.test(t), 'calendarul care nu răspunde: mesaj clar, cu ultima citire reușită');

  // ---------- Acum în Grădină ----------
  await ap.goto(REZ + '?vedere=acum', { waitUntil: 'load' });
  t = await text(ap);
  const acum = await ap.locator('.gi-rz-item').allInnerTexts();
  ok(acum.length === 4 && acum.some((x) => /Bungalow 2\s*Airbnb/.test(x)) && !acum.some((x) => /Booking/.test(x)), 'Acum în Grădină: 4 cazări; zilele închise pe Booking care oglindesc rezervarea Airbnb nu apar de două ori');
  ok(/pleacă /.test(acum.join(' ')), 'Acum în Grădină: ziua plecării la fiecare');

  // ---------- Următoarele 14 zile ----------
  await ap.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  t = await text(ap);
  ok(/Maria Telefonescu · 3 persoane/.test(t) && /plătit avans 450 lei/.test(t) && /vin cu un câine/.test(t), 'Următoarele 14 zile: rezervarea la telefon cu persoane, plată, sumă (administrator) și notă');
  ok(/ocupat \(Booking\): rezervare sau zile blocate\?/.test(t), 'Următoarele 14 zile: zilele închise pe Booking apar ca „ocupat (Booking)”');
  ok(!/Not available/.test(t) && await ap.locator('.gi-rz-item').filter({ hasText: 'Bungalow 2' }).filter({ hasText: 'Airbnb' }).count() === 0, 'Următoarele 14 zile: zilele blocate pe Airbnb nu apar ca rezervări');
  ok(await noHScroll(ap), 'Următoarele 14 zile (390 px): fără derulare pe orizontală');

  // ---------- Ocupare ----------
  await ap.goto(REZ + '?vedere=ocupare', { waitUntil: 'load' });
  const cell = async (unit, n) => ap.evaluate(({ unit, n }) => {
    const row = [...document.querySelectorAll('table.gi-oc tbody tr')].find((r) => (r.querySelector('th') || {}).textContent === unit);
    const c = row ? row.querySelectorAll('td')[n] : null;
    return c ? c.className + '|' + c.textContent : '';
  }, { unit, n });
  ok((await cell('Bungalow 2', 1)).includes('gi-oc-dublu'), 'Ocupare: noaptea dublă (Bungalow 2, mâine) e roșie');
  ok((await cell('Bungalow 3', 0)).includes('gi-oc-site'), 'Ocupare: Bungalow 3 azi = site');
  ok((await cell('Glamping 1', 0)).includes('gi-oc-airbnb gi-oc-t-rezervare'), 'Ocupare: Glamping 1 azi = Airbnb, rezervare');
  ok((await cell('Glamping 3', 3)).includes('gi-oc-booking gi-oc-t-ocupat'), 'Ocupare: Glamping 3 peste 3 zile = Booking, ocupat (hașurat)');
  ok((await cell('Bungalow 2', 5)).includes('gi-oc-t-blocare'), 'Ocupare: zilele blocate pe Airbnb (hașurat)');
  ok((await cell('Glamping de pe site fără unitate', 2)).endsWith('|1'), 'Ocupare: rândul „Glamping de pe site, fără unitate” numără comanda fără unitate');
  ok(!/Telefonescu|Cortescu|Sitescu/.test(await ap.locator('table.gi-oc').innerHTML()), 'Ocupare: grila nu are nume, nici la administrator');
  ok(await noHScroll(ap), 'Ocupare (390 px): pagina nu derulează pe orizontală (numai grila, în cadrul ei)');
  ok(await ap.locator('table.gi-oc thead th').count() === 15, 'Ocupare: 14 nopți');
  await ap.goto(REZ + '?vedere=ocupare&zile=30', { waitUntil: 'load' });
  ok(await ap.locator('table.gi-oc thead th').count() === 31 && await noHScroll(ap), 'Ocupare: 30 de nopți, tot fără derulare pe orizontală a paginii');

  // ---------- Rezervare nouă pe Airbnb: „Nou” + email ----------
  writeIcs(FILES.g1, [
    { uid: 'a-g1-1@airbnb.com', sum: 'Reserved', s: d(0), p: d(3) },
    { uid: 'a-g1-2@airbnb.com', sum: 'Airbnb (Not available)', s: d(20), p: d(25) },
    { uid: 'a-g1-3@airbnb.com', sum: 'Reserved', s: d(8), p: d(10) },
    { uid: 'a-g1-4@airbnb.com', sum: 'Airbnb (Not available)', s: d(40), p: d(41) },
  ]);
  await api(A.ctx, 'rz_imbatraneste&sec=60'); // „Actualizează acum” nu recitește un calendar citit în ultimele 15 secunde
  await ap.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('button:has-text("Actualizează acum")')]);
  t = await text(ap);
  ok(/vedere=zile/.test(ap.url()) && /Am citit din nou calendarele|Am citit 4 calendare; 1 nu s-au putut citi/.test(t), '„Actualizează acum” recitește și rămâne pe același ecran');
  ok(/Noi pe Airbnb și Booking 1 Rezervare nouă pe Airbnb: Glamping 1, /.test(t), '„Noi pe Airbnb și Booking”: rezervarea nouă (zilele blocate noi nu sunt „noi”)');
  ok(await ap.locator('.gi-rz-item:has(.gi-rz-nou)').count() === 1, 'lista: eticheta „Nou” la rezervarea nouă');
  mails = (await api(A.ctx, 'rz_emailuri')).emailuri;
  ok(mails.length === 1 && /^\[Grădina Ielelor\] Rezervare nouă pe Airbnb: Glamping 1, \d/.test(mails[0].subject) && /Zona echipei → Rezervări/.test(mails[0].message), 'email la rezervarea nouă: ' + (mails[0] ? mails[0].subject : '(niciunul)'));
  ok(mails.every((m) => !/HMTEST|4321|9411/.test(m.subject + m.message)), 'emailul nu are linkul calendarului sau date din descriere');
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('button:has-text("Am văzut")')]);
  ok(await ap.locator('.gi-rz-noi').count() === 0 && await ap.locator('.gi-rz-item:has(.gi-rz-nou)').count() === 0, '„Am văzut” scoate „Nou”');

  // ---------- Completarea unei rezervări din calendar (Booking) ----------
  const bkRow = (await api(A.ctx, 'rz_tabele')).ical.find((r) => r.sursa === 'booking' && r.unitate === 'bungalow-2' && r.sosire === d(10));
  await ap.goto(REZ + 'x-' + bkRow.cheie + '/', { waitUntil: 'load' });
  ok(/Booking · Bungalow 2/.test(await text(ap)) && /nu spune dacă e o rezervare sau o blocare/.test(await text(ap)), 'pagina unei rezervări din calendar: ce se știe (zilele, „ocupat” la Booking)');
  await ap.check('input[name="tip_echipa"][value="rezervare"]');
  await ap.fill('#gi-rz-n-nume', P.bk);
  await ap.fill('#gi-rz-n-tel', P.bktel);
  await ap.fill('#gi-rz-n-pers', '2');
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('.gi-rz-form button[type="submit"]')]);
  ok(/Salvat\./.test(await text(ap)), 'completare: salvată');
  await ap.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  ok(/Bungalow 2 Booking Radu Bookingescu · 2 persoane/.test(await text(ap)), 'completare: numele și persoanele apar în listă, la Booking');

  // ---------- Capacitatea depășită (comenzi de pe site fără unitate) ----------
  const o4 = await api(A.ctx, 'rz_comanda&produs=Glamping&cant=4&sosire=' + d(1) + '&plecare=' + d(2) + '&nume=Grup&prenume=Mare');
  await ap.goto(REZ, { waitUntil: 'load' });
  t = await text(ap);
  ok(/Prea multe rezervări.*Glamping, .*: 5 rezervări pentru 4 unități/.test(t), 'capacitate: 4 glampinguri de pe site fără unitate + Glamping 1 pe Airbnb = 5 pentru 4 unități (galben-roșu, sus)');
  await api(A.ctx, 'rz_stare_comanda&id=' + o4.id + '&stare=cancelled');
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(!/Prea multe rezervări/.test(await text(ap)), 'capacitate: după anularea comenzii, avertismentul dispare imediat');

  // ---------- Recitirea la deschidere (calendare citite mai demult de 2 minute) ----------
  await api(A.ctx, 'rz_imbatraneste&sec=300');
  const before = Math.floor(Date.now() / 1000);
  const resp = ap.waitForResponse((r) => r.request().method() === 'POST' && r.url().startsWith(REZ), { timeout: 60000 });
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(/Airbnb: citit acum 5 min/.test(await text(ap)), '„ultima citire: acum 5 min” afișată');
  const rj = await (await resp).json().catch(() => ({}));
  ok(rj.ok === true && rj.citite === 4, 'la deschiderea panoului, calendarele citite mai demult de 2 minute se recitesc singure (din fundal)');
  const st = (await api(A.ctx, 'rz_cron')).stare;
  ok(Object.values(st).every((x) => x.incercat >= before - 5), 'starea citirilor e la zi după recitirea din fundal');

  // ---------- Conturile de probă ----------
  const uV = await api(A.ctx, 'rz_utilizator&login=rz.test.vanzari&rol=gi_vanzari&parola=' + PASS);
  const uR = await api(A.ctx, 'rz_utilizator&login=rz.test.receptie&rol=gi_receptie&parola=' + PASS);
  const uM = await api(A.ctx, 'rz_utilizator&login=rz.test.manager&rol=shop_manager&parola=' + PASS);
  ok(uV.caps.gi_ocupare && !uV.caps.gi_rezervari && !uV.caps.gi_rezervari_sume && !uV.caps.gi_rezervari_setari, 'drepturi: Vânzări are numai „ocupare”');
  ok(uR.caps.gi_rezervari && uR.caps.gi_ocupare && !uR.caps.gi_rezervari_sume && !uR.caps.gi_rezervari_setari, 'drepturi: Recepție vede rezervările, fără sume și fără setări');
  ok(uM.caps.gi_rezervari && uM.caps.gi_rezervari_istoric && !uM.caps.gi_rezervari_sume && !uM.caps.gi_rezervari_setari, 'drepturi: managerul de magazin vede rezervările și istoricul lor, fără sume și fără setări');

  // ---------- Vânzări: numai grila; serverul refuză orice formular ----------
  const V = await login('rz.test.vanzari', PASS);
  await V.p.goto(ZONA, { waitUntil: 'load' });
  t = await text(V.p);
  ok(/Ocupare Ce unități sunt libere/.test(t) && !/Sosiri și plecări azi/.test(t), 'Vânzări: pe prima pagină, dala „Ocupare” (nu „Rezervări”)');
  const names = [P.t1, P.t2, P.site, P.bk, 'Elena', 'câine'];
  const numbers = ['0722', '0733', '0744', '0755', '450'];
  tab = await api(A.ctx, 'rz_tabele');
  for (const u of ['', '?vedere=azi', '?vedere=zile', '?vedere=acum', 'nou/', 'setari/', T1.id + '/', 'x-' + bkRow.cheie + '/']) {
    await V.p.goto(REZ + u, { waitUntil: 'load' });
    const body = await V.p.content();
    const visible = await V.p.locator('body').innerText();
    const leaks = names.filter((s) => body.includes(s)).concat(numbers.filter((s) => visible.includes(s)));
    ok(await V.p.locator('table.gi-oc').count() === 1 && !leaks.length && await V.p.locator('input[type="url"], form input[name="gi_actiune"][value="salveaza"], form input[name="gi_actiune"][value="nota"]').count() === 0,
      'Vânzări, adresa directă /rezervari/' + u + ': numai grila, fără nume, telefoane, sume, formulare' + (leaks.length ? ' (apare: ' + leaks.join(', ') + ')' : ''));
  }
  ok(/Rezervare dublă.*Bungalow 2/.test(await text(V.p)), 'Vânzări: vede și rezervarea dublă (fără nume)');
  const vNonce = async (a) => (await api(V.ctx, 'rz_nonce&actiune=' + a)).nonce;
  const vPost = async (u, form) => V.ctx.request.post(REZ + u, { form, maxRedirects: 0 });
  const tel0 = (await api(A.ctx, 'rz_tabele')).telefon.length;
  let r = await vPost('nou/', { gi_actiune: 'salveaza', _gi_nonce: await vNonce('rezervari_salveaza'), unitate: 'glamping-2', sosire: d(4), plecare: d(5), nume: 'Intrus', telefon: '0700', persoane: '2', stare: 'integral' });
  await V.p.goto(REZ, { waitUntil: 'load' });
  ok(r.status() === 302 && /Nu ai voie să faci asta cu acest cont/.test(await text(V.p)) && (await api(A.ctx, 'rz_tabele')).telefon.length === tel0, 'Vânzări, POST „salvează” cu cod de siguranță valid: refuzat de server, nimic salvat');
  await vPost(T1.id + '/', { gi_actiune: 'anuleaza', _gi_nonce_anuleaza: await vNonce('rezervari_anuleaza') });
  ok(Number((await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.id === T1.id).anulata) === 0, 'Vânzări, POST „anulează”: refuzat, rezervarea rămâne');
  await vPost(T1.id + '/', { gi_actiune: 'salveaza', _gi_nonce: await vNonce('rezervari_salveaza'), unitate: 'bungalow-2', sosire: d(1), plecare: d(3), nume: 'Schimbat', persoane: '1', stare: 'integral' });
  ok((await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.id === T1.id).nume === P.t1, 'Vânzări, POST „salvează” pe o rezervare existentă: refuzat, neschimbată');
  await vPost('x-' + bkRow.cheie + '/', { gi_actiune: 'nota', _gi_nonce: await vNonce('rezervari_nota'), tip_echipa: 'blocare', nume: 'Intrus' });
  ok((await api(A.ctx, 'rz_tabele')).ical.find((x) => x.cheie === bkRow.cheie).nume === P.bk, 'Vânzări, POST „notă” pe o rezervare din calendar: refuzat');
  await vPost('setari/', { gi_actiune: 'setari', _gi_nonce: await vNonce('rezervari_setari'), 'url[airbnb][glamping-2]': ICS_BASE + 'intrus.ics', email: 'intrus@example.com', emailuri: '1' });
  ok((await api(A.ctx, 'rz_cauta&q=intrus')).optiuni.length === 0, 'Vânzări, POST „setări”: refuzat, setările neschimbate');
  r = await vPost('', { gi_actiune: 'improspateaza', _gi_nonce: await vNonce('rezervari_improspateaza'), ajax: '1' });
  ok(r.status() === 200 && (await r.json()).ok === true, 'Vânzări poate cere recitirea calendarelor (numai zilele ocupate)');
  r = await vPost('', { gi_actiune: 'improspateaza', _gi_nonce: 'gresit', ajax: '1' });
  ok(r.status() === 403, 'recitirea fără cod de siguranță valid: refuzată (403)');
  await V.p.goto(ZONA + 'istoric/', { waitUntil: 'load' });
  ok(/nu are acces la istoric/.test(await text(V.p)), 'Vânzări: fără istoric');

  // ---------- Recepție: tot, fără sume și fără setări ----------
  const R = await login('rz.test.receptie', PASS);
  await R.p.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  t = await text(R.p);
  ok(/Maria Telefonescu · 3 persoane/.test(t) && /0722 111 222/.test(t) && /plătit avans/.test(t), 'Recepție: vede numele, telefonul, persoanele și starea plății');
  ok(!/450/.test(t) && !/Setări calendare/.test(t), 'Recepție: nu vede sumele și nici legătura spre setări');
  await R.p.goto(REZ + 'setari/', { waitUntil: 'load' });
  ok(/Numai proprietara schimbă calendarele/.test(await text(R.p)) && await R.p.locator('input[type="url"]').count() === 0, 'Recepție, adresa directă /rezervari/setari/: fără setări');
  const rNonce = (await api(R.ctx, 'rz_nonce&actiune=rezervari_setari')).nonce;
  await R.ctx.request.post(REZ + 'setari/', { form: { gi_actiune: 'setari', _gi_nonce: rNonce, 'url[airbnb][glamping-2]': ICS_BASE + 'intrus2.ics' }, maxRedirects: 0 });
  ok((await api(A.ctx, 'rz_cauta&q=intrus2')).optiuni.length === 0, 'Recepție, POST „setări” cu cod valid: refuzat');
  await R.p.goto(REZ + T1.id + '/', { waitUntil: 'load' });
  ok(await R.p.locator('#gi-rz-suma').count() === 0, 'Recepție: formularul nu are câmpul sumei');
  await R.p.fill('#gi-rz-persoane', '4');
  await Promise.all([R.p.waitForNavigation({ waitUntil: 'load' }), R.p.click('.gi-rz-form button[type="submit"]')]);
  const t1after = (await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.id === T1.id);
  ok(Number(t1after.persoane) === 4 && Number(t1after.suma) === 450, 'Recepție modifică rezervarea: persoanele se schimbă, suma pusă de administrator rămâne');
  const recShot = SHOTS ? path.join(TMP, 'receptie.json') : '';
  if (recShot) { await R.ctx.storageState({ path: recShot }); }

  // ---------- Manager de magazin ----------
  const M = await login('rz.test.manager', PASS);
  await M.p.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  t = await text(M.p);
  ok(/Maria Telefonescu/.test(t) && !/450/.test(t) && !/Setări calendare/.test(t), 'manager: vede rezervările, fără sume și fără setări');
  await M.p.goto(ZONA + 'istoric/?tip=rezervare_', { waitUntil: 'load' });
  t = await text(M.p);
  ok(/A adăugat rezervarea la telefon T-\d+: Bungalow 2/.test(t), 'manager: vede istoricul rezervărilor');

  // ---------- Istoricul (fără date personale, fără linkuri) ----------
  await ap.goto(ZONA + 'istoric/?tip=rezervare_', { waitUntil: 'load' });
  t = await text(ap);
  ok(/A adăugat rezervarea la telefon T-\d+: Bungalow 2, .*\(plătit avans\)/.test(t) && /A modificat rezervarea la telefon/.test(t) && /A completat rezervarea de pe Booking: Bungalow 2, .*marcată „rezervare”/.test(t) && /A schimbat setările calendarelor Airbnb și Booking \(Airbnb, Glamping 1: adăugat/.test(t), 'istoric: adăugare, modificare, completare, setări');
  ok(![P.t1, P.t2, P.bk, '0722', '0733', '0755', '450', '9411', '.ics', 'câine'].some((s) => t.includes(s)), 'istoric: fără nume, telefoane, sume, note sau linkuri de calendar');

  // ---------- Capturi (tools/shot.js, 390 și 1440 px) ----------
  if (SHOTS) {
    fs.mkdirSync(SHOTS, { recursive: true });
    await api(A.ctx, 'rz_cron'); // calendarele citite chiar acum: paginile nu se reîncarcă singure în timpul capturii
    const admShot = path.join(TMP, 'admin.json');
    const venShot = path.join(TMP, 'vanzari.json');
    await A.ctx.storageState({ path: admShot });
    await V.ctx.storageState({ path: venShot });
    const shots = [
      [admShot, REZ, 'astazi'], [admShot, REZ + '?vedere=acum', 'acum'], [admShot, REZ + '?vedere=zile', 'zile'], [admShot, REZ + '?vedere=ocupare', 'ocupare'],
      [admShot, REZ + 'nou/', 'telefon-nou'], [admShot, REZ + T1.id + '/', 'telefon-modifica'], [admShot, REZ + 'setari/', 'setari'], [admShot, ZONA, 'zona-acasa'],
      [venShot, REZ, 'vanzari-ocupare'], [recShot, REZ + '?vedere=zile', 'receptie-zile'],
    ];
    for (const [state, url, name] of shots) {
      const out = execFileSync(process.execPath, [SHOT_TOOL, url, path.join(SHOTS, name)], { env: Object.assign({}, process.env, { GI_SHOT_STATE: state }), encoding: 'utf8' });
      const over = (out.match(/overflow-x: (-?\d+)/g) || []).map((x) => Number(x.split(': ')[1]));
      ok(over.length === 2 && over.every((x) => x <= 0), 'captură ' + name + ' (390 și 1440 px), fără derulare pe orizontală');
    }
  }

  // ---------- Rezervarea anulată pe Airbnb dispare; anularea la telefon ----------
  writeIcs(FILES.b2a, [{ uid: 'a-b2-2@airbnb.com', sum: 'Not available', s: d(5), p: d(7) }]);
  await api(A.ctx, 'rz_imbatraneste&sec=60');
  await ap.goto(REZ, { waitUntil: 'load' });
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('button:has-text("Actualizează acum")')]);
  t = await text(ap);
  ok(!/Rezervare dublă/.test(t), 'rezervarea anulată pe Airbnb dispare din panou (și rezervarea dublă odată cu ea)');
  const t2 = (await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.nume === P.t2);
  await ap.goto(REZ + t2.id + '/', { waitUntil: 'load' });
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('button:has-text("Anulează rezervarea")')]);
  t = await text(ap);
  ok(/Rezervarea a fost anulată/.test(t) && !/Ion Cortescu/.test(t), 'telefon: anularea (cu confirmare) scoate rezervarea din liste');
  await ap.goto(ZONA + 'istoric/?tip=rezervare_', { waitUntil: 'load' });
  ok(/A anulat rezervarea la telefon T-\d+: Camping, cort/.test(await text(ap)), 'istoric: anularea');

  // ---------- Emailurile se pot opri ----------
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  await ap.uncheck('input[name="emailuri"]');
  await Promise.all([ap.waitForNavigation({ waitUntil: 'load' }), ap.click('.gi-rz-setari button[type="submit"]')]);
  await api(A.ctx, 'rz_emailuri');
  writeIcs(FILES.b2a, [{ uid: 'a-b2-2@airbnb.com', sum: 'Not available', s: d(5), p: d(7) }, { uid: 'a-b2-9@airbnb.com', sum: 'Reserved', s: d(15), p: d(17) }]);
  await api(A.ctx, 'rz_imbatraneste&sec=300');
  await api(A.ctx, 'rz_cron');
  ok((await api(A.ctx, 'rz_emailuri')).emailuri.length === 0 && (await api(A.ctx, 'rz_tabele')).ical.some((x) => x.sosire === d(15) && !x.vazut), 'emailurile oprite din setări: rezervarea nouă e „Nou” în panou, fără email (citirea programată, ca WP-Cron)');

  // ---------- Dezactivarea pluginului ----------
  const deact = await api(A.ctx, 'rz_dezactivare');
  ok(deact.inainte && !deact.dupa, 'la dezactivarea pluginului, citirea programată la 5 minute dispare');

  // ---------- Jurnalul PHP ----------
  if (PHP_LOG) {
    let added = '';
    try { const fd = fs.openSync(PHP_LOG, 'r'); const size = fs.fstatSync(fd).size; const buf = Buffer.alloc(Math.max(0, size - log0)); fs.readSync(fd, buf, 0, buf.length, log0); fs.closeSync(fd); added = buf.toString('utf8'); } catch (e) { added = ''; }
    // Numai ce vine din plugin (căile lui apar în mesaj sau în urma apelurilor). Erorile SQLite ale WordPress-ului local la interogările
    // WooCommerce fără limită (ex. căutarea rambursărilor la salvarea unei comenzi) nu țin de plugin.
    const ours = added.split('\n').filter((l) => /plugins\/gradina-ielelor-integration\//.test(l));
    ok(ours.length === 0, 'fără erori sau avertismente PHP din plugin' + (ours.length ? ':\n' + ours.slice(0, 5).join('\n') : ''));
  }

  // ---------- Curățenie ----------
  if (process.env.GI_KEEP) { console.log('GI_KEEP: datele de probă rămân (pentru depanare).'); await browser.close(); process.exit(failures ? 1 : 0); }
  await api(A.ctx, 'rz_reset');
  await api(A.ctx, 'rz_sterge_comenzi');
  await api(A.ctx, 'rz_sterge_utilizatori');
  await api(A.ctx, 'rz_emailuri');
  for (const f of Object.values(FILES)) { try { fs.unlinkSync(path.join(ICS_DIR, f)); } catch (e) { /* deja șters */ } }
  fs.rmSync(TMP, { recursive: true, force: true });
  const left = await api(A.ctx, 'rz_tabele');
  ok(!left.telefon.length && !left.ical.length, 'curățenie: rezervările, calendarele, comenzile și conturile de probă șterse');
  await browser.close();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările au trecut.');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
