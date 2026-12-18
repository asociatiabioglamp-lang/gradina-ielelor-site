// Test pentru versiunea 1.12.0 (Zona echipei → Rezervări), pe WordPress local pornit pe 127.0.0.1:9400 (vezi tools/local-wp/README.md).
// NUMAI LOCAL: se autentifică cu admin/password, creează și șterge comenzi, conturi și calendare de probă.
// Are nevoie de:
//  - mu-plugin-urile din tools/local-wp/mu-plugins (inclusiv gi-test-1-12-0.php și gi-test-1-5-0.php) și WooCommerce activ;
//  - un server de fișiere pe 127.0.0.1:9411 care servește folderul GI_ICS_DIR (aici se scriu calendarele de probă), de ex.:
//        mkdir -p /tmp/gi-ics && python3 -m http.server 9411 --bind 127.0.0.1 --directory /tmp/gi-ics
//  - portul 127.0.0.1:9412 liber: testul pornește acolo un server mic (redirecționări, ETag, 429, 500, răspuns lent).
// Variabile: GI_ICS_DIR (obligatorie), GI_SHOTS (folder pentru capturi; cu ea se fac și capturile cu tools/shot.js), GI_PHP_LOG (jurnalul PHP al WordPress-ului local).
// Calendarele de probă sunt inventate (nu sunt linkuri reale Airbnb sau Booking) și se șterg la final, ca și comenzile, conturile și rezervările de probă.
// Verifică:
//  - setările: numai administratorul; linkul greșit se refuză; o problemă de DNS nu face linkul „greșit” (se salvează, apoi „nu răspunde”);
//    un server din rețeaua internă (169.254…, 10…, fd00::) nu se citește; linkul salvat nu se mai arată întreg și stă numai în setări;
//    prima citire nu face „Nou” și nu trimite emailuri; programarea la 5 minute și curățenia zilnică există și dispar la dezactivare;
//  - citirea calendarelor: Airbnb „Reserved” = rezervare, „Not available” = zile blocate, Booking „CLOSED - Not available” = ocupat (nu se știe);
//    descrierea evenimentului nu se păstrează; evenimentele terminate de mult nu se mai păstrează; același UID de două ori = două rezervări;
//    zilele închise pe Booking care acoperă una sau mai multe rezervări din altă sursă = „oglinda” lor (nu apar de două ori, nu sunt „Nou”);
//    zilele închise pe Booking peste o rezervare confirmată, dar mai lungi = „Verifică” (portocaliu), nu sosiri sau cazați în plus;
//  - blând cu Airbnb și Booking: „s-a schimbat ceva?” (ETag → 304), pauză după erori (429 cu Retry-After, 500; dublată), „reîncerc la HH:MM”,
//    cel mult 2 redirecționări și numai spre adrese permise, o citire durează cel mult ~6 secunde, „Actualizează acum” cel mult o dată pe minut,
//    la deschiderea panoului se recitește numai ce e mai vechi de 5 minute; o citire întreruptă de buget nu strică starea celorlalte calendare;
//    lacătul citirii e atomic;
//  - rezervarea nouă pe Airbnb → „Nou” + email fără date personale; „Am văzut” scoate „Nou”; rezervarea anulată pe Airbnb dispare;
//  - rezervarea la telefon: validare, salvare, avertisment de suprapunere, rezervare dublă (roșu, sus și în grilă) + email; anulare; ștergere
//    (numai administratorul); istoric fără date personale;
//  - comenzile de pe site: la plată se notează numai numărul comenzii (lista se citește la afișare); unitatea numai după numele exact;
//    lista întreagă numai în fundal; capacitatea depășită pe categorie;
//  - datele clienților: se șterg singure după N zile (setare), la telefon și în calendare; export și ștergere prin uneltele WordPress (după telefon);
//  - copia de test (alt site principal): calendarele nu se citesc singure, nu pleacă emailuri, administratorul poate citi manual;
//  - ecranele Astăzi, Acum în Grădină, Următoarele 14 zile, Ocupare (14 și 30 de zile), fără derulare pe orizontală pe telefon;
//  - drepturile: Vânzări vede numai grila, fără nume și telefoane, fără butoane, și e refuzat de server la orice formular și la orice citire
//    a calendarelor (chiar cu cod de siguranță valid); Recepție și managerul de magazin văd tot, fără sume, fără setări și fără ștergere.
// Rulează: GI_ICS_DIR=/tmp/gi-ics NODE_PATH="$(npm root -g)" node tools/local-wp/test-1-12-0.js     Iese cu cod 1 dacă o verificare pică.
const { chromium } = require('playwright');
const fs = require('fs');
const os = require('os');
const path = require('path');
const http = require('http');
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
const NODE_BASE = 'http://127.0.0.1:9412/';
const SHOTS = process.env.GI_SHOTS || '';
const PHP_LOG = process.env.GI_PHP_LOG || '';
const TMP = fs.mkdtempSync(path.join(os.tmpdir(), 'gi1120-'));
const SHOT_TOOL = path.join(__dirname, '..', 'shot.js');
let failures = 0;
let count = 0;
function ok(condition, text) {
  count++;
  console.log((condition ? '[OK]     ' : '[EROARE] ') + text);
  if (!condition) { failures++; }
}
const ZONA = BASE + '/zona-echipei/';
const REZ = ZONA + 'rezervari/';
const PASS = 'Rz-proba-parola-2026';
const FILES = { g1: 'gi-test-airbnb-g1.ics', g1b: 'gi-test-booking-g1.ics', b2a: 'gi-test-airbnb-b2.ics', b2b: 'gi-test-booking-b2.ics', g3b: 'gi-test-booking-g3.ics', b1b: 'gi-test-booking-b1.ics', b4: 'gi-test-airbnb-b4-lipsa.ics' };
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
// Serverul de fișiere răspunde „neschimbat” (304) după ora fișierului (la secundă): fiecare scriere primește o oră sigur mai nouă.
let lastMtime = 0;
const writeIcs = (name, events) => {
  const f = path.join(ICS_DIR, name);
  fs.writeFileSync(f, ics(events));
  lastMtime = Math.max(Math.floor(Date.now() / 1000), lastMtime) + 2;
  fs.utimesSync(f, lastMtime, lastMtime);
};
const touch = (name) => { lastMtime = Math.max(Math.floor(Date.now() / 1000), lastMtime) + 2; fs.utimesSync(path.join(ICS_DIR, name), lastMtime, lastMtime); };

// Serverul mic de pe 9412: redirecționări, ETag (304), 429 cu Retry-After, 500, răspuns lent.
const hits = {};
const ETAG = '"gi-v1"';
const server = http.createServer((req, res) => {
  const p = req.url.split('?')[0];
  hits[p] = (hits[p] || 0) + 1;
  const go = (loc) => { res.writeHead(302, { Location: loc }); res.end(); };
  if (p === '/etag.ics') {
    if (req.headers['if-none-match'] === ETAG) { hits.n304 = (hits.n304 || 0) + 1; res.writeHead(304, { ETag: ETAG }); res.end(); return; }
    res.writeHead(200, { 'Content-Type': 'text/calendar', ETag: ETAG });
    res.end(ics([{ uid: 'n-etag@test', sum: 'Reserved', s: d(64), p: d(66) }]));
    return;
  }
  if (p === '/ok.ics') { res.writeHead(200, { 'Content-Type': 'text/calendar' }); res.end(ics([{ uid: 'n-ok@test', sum: 'Reserved', s: d(60), p: d(62) }])); return; }
  if (p === '/r1') { go('/ok.ics'); return; }
  if (p === '/r2') { go(NODE_BASE + 'r1'); return; }
  if (p === '/r3') { go('/r2'); return; }
  if (p === '/rhttp') { go('http://169.254.169.254/latest/meta-data/'); return; }
  if (p === '/429') { res.writeHead(429, { 'Retry-After': '900' }); res.end('prea des'); return; }
  if (p === '/500') { res.writeHead(500); res.end('eroare'); return; }
  if (p === '/lent.ics') { setTimeout(() => { res.writeHead(200, { 'Content-Type': 'text/calendar' }); res.end(ics([])); }, 9000); return; }
  res.writeHead(404); res.end();
});

(async () => {
  await new Promise((r) => server.listen(9412, '127.0.0.1', r));
  const browser = await chromium.launch();
  const newCtx = (opts) => browser.newContext(Object.assign({ viewport: { width: 390, height: 844 } }, opts || {}));
  const api = async (ctx, q) => { const r = await ctx.request.get(BASE + '/?gi_test=' + q, { timeout: 120000 }); return r.json(); };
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
  const submit = async (p, sel) => Promise.all([p.waitForNavigation({ waitUntil: 'load' }), p.click(sel)]);
  const saveSettings = async (p) => submit(p, '.gi-rz-setari button[type="submit"]');
  const state = async (ctx) => (await api(ctx, 'rz_stare')).stare;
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

  // ---------- Lista comenzilor de pe site: numai în fundal ----------
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(/Comenzile de pe site se citesc acum, în fundal/.test(await text(ap)), 'fără lista comenzilor de pe site: pagina nu o face pe loc (o cere în fundal) și spune asta');
  const built = await api(A.ctx, 'rz_zilnic');
  ok(typeof built.comenzi === 'number' && (await api(A.ctx, 'rz_index')).exista, 'lista comenzilor de pe site se face în fundal (curățenia zilnică / prima rulare)');

  writeIcs(FILES.g1, [
    { uid: 'a-g1-1@airbnb.com', sum: 'Reserved', s: d(0), p: d(3), desc: 'Reservation URL: https://www.airbnb.com/hosting/reservations/details/HMTEST12345\\nPhone Number (Last 4 Digits): 4321' },
    { uid: 'a-g1-5@airbnb.com', sum: 'Reserved', s: d(3), p: d(5) },
    { uid: 'a-g1-2@airbnb.com', sum: 'Airbnb (Not available)', s: d(20), p: d(25) },
    { uid: 'a-g1-vechi@airbnb.com', sum: 'Reserved', s: d(-210), p: d(-200) },
  ]);
  writeIcs(FILES.g1b, [{ uid: 'b-g1-1@booking.com', sum: 'CLOSED - Not available', s: d(0), p: d(5) }]);
  writeIcs(FILES.b2a, [
    { uid: 'a-b2-1@airbnb.com', sum: 'Reserved', s: d(-1), p: d(2) },
    { uid: 'a-b2-2@airbnb.com', sum: 'Not available', s: d(5), p: d(7) },
  ]);
  writeIcs(FILES.b2b, [
    { uid: 'b-b2-1@booking.com', sum: 'CLOSED - Not available', s: d(-1), p: d(2) },
    { uid: 'b-b2-2@booking.com', sum: 'CLOSED - Not available', s: d(10), p: d(12) },
    { uid: 'b-b2-dublu@booking.com', sum: 'CLOSED - Not available', s: d(14), p: d(15) },
    { uid: 'b-b2-dublu@booking.com', sum: 'CLOSED - Not available', s: d(16), p: d(17) },
  ]);
  writeIcs(FILES.g3b, [{ uid: 'b-g3-1@booking.com', sum: 'CLOSED - Not available', s: d(3), p: d(4), tzid: true }]);
  writeIcs(FILES.b1b, [{ uid: 'b-b1-1@booking.com', sum: 'CLOSED - Not available', s: d(6), p: d(9) }]);
  try { fs.unlinkSync(path.join(ICS_DIR, FILES.b4)); } catch (e) { /* nu există: bine, trebuie să lipsească */ }

  // ---------- Setări: linkuri greșite, DNS, rețea internă ----------
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  ok(await ap.locator('input[type="url"]').count() === 16, 'setări: câte un câmp de link pentru fiecare unitate (8) și fiecare canal (2)');
  await ap.fill('#gi-rz-url-airbnb-glamping-2', 'http://exemplu.ro/calendar.ics');
  await saveSettings(ap);
  let t = await text(ap);
  ok(/Linkul pentru Airbnb, Glamping 2 nu e bun/.test(t), 'setări: linkul fără https e refuzat, cu mesaj clar');
  ok(!(await api(A.ctx, 'rz_cauta&q=' + encodeURIComponent('exemplu.ro/calendar'))).optiuni.length, 'setări: linkul refuzat nu s-a salvat');
  await ap.fill('#gi-rz-url-booking-glamping-2', 'https://dns.gi-test.invalid/cal.ics');
  await ap.fill('#gi-rz-url-booking-glamping-4', 'https://metadata.gi-test.invalid/latest/meta-data/');
  await saveSettings(ap);
  t = await text(ap);
  ok(/Am salvat setările\./.test(t) && !/nu e bun/.test(t), 'setări: un link al cărui server nu răspunde la DNS se salvează (forma lui e bună; nu e „linkul nu e bun”)');
  let st = await state(A.ctx);
  ok(st['booking:glamping-2'] && st['booking:glamping-2'].eroare === 'retea' && st['booking:glamping-4'] && st['booking:glamping-4'].eroare === 'blocat', 'citire: DNS fără răspuns = „nu răspunde”; adresă care duce la 169.254.169.254 = refuzată (rețea internă)');
  await ap.goto(REZ, { waitUntil: 'load' });
  t = await text(ap);
  ok(/Booking pentru Glamping 2 \(nu răspunde\)/.test(t) && /Booking pentru Glamping 4 \(adresa duce într-o rețea internă, nu o citim\)/.test(t), 'panou: mesajele clare pentru DNS și pentru rețeaua internă');
  const ssrf = await api(A.ctx, 'rz_ssrf');
  ok(['127.0.0.1', '10.1.2.3', '172.20.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fd00::1', 'fe80::1', 'fec0::1', '2002:c0a8:101::1', '::ffff:127.0.0.1', '::ffff:8.8.8.8', '::8.8.8.8', '::ffff:0:8.8.8.8', '64:ff9b::a9fe:a9fe'].every((ip) => ssrf.ip[ip] === false) && ssrf.ip['8.8.8.8'] && ssrf.ip['2a00:1450:4001::1'] && ssrf.ip['64:ff9b::808:808'],
    'IP-uri: refuzate loopback, private, 169.254/16, 100.64/10, IPv6 ULA, link-local, site-local (fec0::/10), 6to4 (2002::/16) și orice IPv4 scris ca IPv6 (::ffff:…, ::a.b.c.d); permise cele din internet');
  ok(ssrf.url['https://www.airbnb.com/calendar/ical/1.ics?s=x'] && !ssrf.url['http://www.airbnb.com/calendar/ical/1.ics'] && !ssrf.url['https://www.airbnb.com:8443/x.ics'] && !ssrf.url['https://user:p@www.airbnb.com/x.ics'] && ssrf.url['https://dns.gi-test.invalid/cal.ics'],
    'forma linkului: numai https, portul 443, fără utilizator și parolă; fără întrebare la DNS');
  ok(Object.values(ssrf.fetch).join(',') === 'blocat,blocat,blocat,retea,blocat,blocat', 'citire: 169.254…, 10…, fd00::, [::1] refuzate pe IP-ul găsit la citire; DNS fără răspuns = rețea');
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  await ap.check('input[name="scoate[booking][glamping-2]"]');
  await ap.check('input[name="scoate[booking][glamping-4]"]');
  await saveSettings(ap);

  // ---------- Setările calendarelor (administrator) ----------
  await ap.fill('#gi-rz-url-airbnb-glamping-1', ICS_BASE + FILES.g1);
  await ap.fill('#gi-rz-url-booking-glamping-1', ICS_BASE + FILES.g1b);
  await ap.fill('#gi-rz-url-airbnb-bungalow-2', ICS_BASE + FILES.b2a);
  await ap.fill('#gi-rz-url-booking-bungalow-2', ICS_BASE + FILES.b2b);
  await ap.fill('#gi-rz-url-booking-glamping-3', ICS_BASE + FILES.g3b);
  await ap.fill('#gi-rz-url-booking-bungalow-1', ICS_BASE + FILES.b1b);
  await ap.fill('#gi-rz-url-airbnb-bungalow-4', ICS_BASE + FILES.b4);
  await saveSettings(ap);
  t = await text(ap);
  ok(/Am salvat setările\. Am citit 6 calendare; 1 nu s-au putut citi/.test(t), 'setări: salvate și citite imediat (6 calendare citite, 1 cu eroare)');
  st = await state(A.ctx);
  ok(!st['booking:glamping-2'] && !st['booking:glamping-4'], 'linkurile scoase din setări nu mai au stare');
  const html = await ap.content();
  ok(!html.includes(FILES.g1) && !html.includes('9411/gi-test'), 'setări: linkurile salvate nu se mai arată întregi (numai „127.0.0.1/…”)');
  ok(/Salvat: 127\.0\.0\.1\/…/.test(t) && /citit acum câteva secunde, 3 perioade ocupate/.test(t), 'setări: la fiecare link, începutul lui și ultima citire');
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
  ok(!tab.ical.some((r) => r.sosire === d(-210)), 'evenimentul terminat de mult (acum 200 de zile) nu se păstrează (nu se mai pune și se șterge la fiecare citire)');
  ok(cls('booking', 'bungalow-2', d(14)) === 'ocupat' && cls('booking', 'bungalow-2', d(16)) === 'ocupat', 'același UID de două ori în calendar (alte zile): se păstrează amândouă');
  ok((await api(A.ctx, 'rz_cauta&q=4321')).ical === 0 && (await api(A.ctx, 'rz_cauta&q=HMTEST')).optiuni.length === 0, 'descrierea din calendar (linkul rezervării, cifrele telefonului) nu se păstrează');
  const cron = await api(A.ctx, 'rz_stare');
  ok(cron.programat === 'gi_5min' && cron.interval === 300 && cron.activ === '1' && cron.principal && cron.zilnic, 'citirea la 5 minute (WP-Cron „gi_5min”) și curățenia zilnică sunt programate; acesta e site-ul principal');
  const rules = await api(A.ctx, 'rz_reguli');
  const rr = rules.reguli;
  ok(rules.implicit === 'gradina-ielelor.ro' && rr['gradina-ielelor.ro|production|gradina-ielelor.ro'] && rr['www.gradina-ielelor.ro|production|gradina-ielelor.ro'] && rr['nou-domeniu.ro|production|nou-domeniu.ro']
    && !rr['staging.gradina-ielelor.ro|production|gradina-ielelor.ro'] && !rr['copie.example.ro|production|gradina-ielelor.ro'] && !rr['gradina-ielelor.ro|staging|gradina-ielelor.ro']
    && !rr['gradina-ielelor.ro|development|gradina-ielelor.ro'] && !rr['gradina-ielelor.ro|local|gradina-ielelor.ro'] && !rr['gradina-ielelor.ro|production|'],
    'site-ul principal: numai gradina-ielelor.ro (cu sau fără www) sau cel din GI_SITE_PRINCIPAL; o altă adresă (staging, clonă Softaculous) sau un mediu staging / development / local nu e principal');
  ok(await ap.locator('input[name="principal"]').count() === 0, 'setări: site-ul principal nu se alege din pagină (nici o bifă „acesta e site-ul principal”)');
  const lock = await api(A.ctx, 'rz_lacat');
  ok(lock.primul && !lock.al_doilea && lock.expirat_preluat && !lock.dupa_preluare && !lock.ramas, 'lacătul citirii: atomic (a doua cerere e refuzată), cel expirat se preia, apoi dispare');
  touch(FILES.g1);
  const again = await api(A.ctx, 'rz_refresh&varsta=0&manual=1');
  ok(again.citite === 6 && again.schimbat === false, 'o recitire fără schimbări nu spune „schimbat” (paginile nu se reîncarcă degeaba), deși calendarul are un eveniment vechi');

  // ---------- Comenzi de pe site ----------
  const o1 = await api(A.ctx, 'rz_comanda&produs=Bungalow&unitate=' + encodeURIComponent('Bungalow 3') + '&sosire=' + d(0) + '&plecare=' + d(2) + '&nume=Elena&prenume=' + P.site + '&tel=' + P.sitetel);
  const o2 = await api(A.ctx, 'rz_comanda&produs=Glamping&sosire=' + d(2) + '&plecare=' + d(4) + '&nume=Dan&prenume=Fararescu');
  const o3 = await api(A.ctx, 'rz_comanda&produs=Glamping&sosire=' + d(-2) + '&plecare=' + d(0) + '&nume=Vlad&prenume=Plecatescu');
  const o5 = await api(A.ctx, 'rz_comanda&produs=Bungalow&unitate=' + encodeURIComponent('Bungalow 1') + '&sosire=' + d(6) + '&plecare=' + d(8) + '&nume=Bogdan&prenume=Bungalovescu');
  const o6 = await api(A.ctx, 'rz_comanda&produs=Glamping&meta=' + encodeURIComponent('Unit price|3') + '&sosire=' + d(30) + '&plecare=' + d(31) + '&nume=Uta&prenume=Pretescu');
  const o7 = await api(A.ctx, 'rz_comanda&produs=Glamping&unitate=' + encodeURIComponent('glamping 2') + '&sosire=' + d(32) + '&plecare=' + d(33) + '&nume=Gina&prenume=Litere');
  ok(o1.id && o2.id && o3.id && o5.id && o6.id && o7.id, 'șase comenzi de probă (cu unitate, fără unitate, care pleacă azi, Bungalow 1, „Unit price: 3”, „glamping 2”)');
  let idx = await api(A.ctx, 'rz_index');
  ok([o1.id, o2.id, o5.id].every((id) => idx.coada.map(Number).includes(id)) && !idx.comenzi[o1.id], 'la plată / schimbarea stării: se notează numai numărul comenzii (lista mare nu se citește și nu se scrie atunci)');

  // ---------- Rezervare la telefon (administrator) ----------
  await ap.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  idx = await api(A.ctx, 'rz_index');
  ok(idx.coada.length === 0 && idx.comenzi[o1.id] && idx.comenzi[o1.id][0].unitate === 'bungalow-3', 'la afișare: comenzile notate se citesc (Bungalow 3, din „Vehicle ID: Bungalow 3”)');
  ok(idx.comenzi[o6.id] && idx.comenzi[o6.id][0].unitate === '' && idx.comenzi[o7.id] && idx.comenzi[o7.id][0].unitate === 'glamping-2', 'unitatea din comandă: „Unit price: 3” nu e o unitate; „glamping 2” (litere mici) e Glamping 2');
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
  await submit(ap, '.gi-rz-form button[type="submit"]');
  t = await text(ap);
  ok(/Plecarea trebuie să fie după sosire/.test(t) && await ap.locator('#gi-rz-nume').inputValue() === P.t1, 'telefon: plecarea înainte de sosire e refuzată, iar ce s-a scris rămâne în formular');
  ok((await api(A.ctx, 'rz_tabele')).telefon.length === 0, 'telefon: nimic salvat după eroare');
  await ap.fill('#gi-rz-sosire', d(1));
  await ap.fill('#gi-rz-plecare', d(3));
  await submit(ap, '.gi-rz-form button[type="submit"]');
  t = await text(ap);
  ok(/Am adăugat rezervarea\./.test(t) && /închide aceleași zile și în 5starDesk/.test(t), 'telefon: rezervarea e salvată, cu amintirea să se închidă zilele în 5starDesk și pe site');
  ok(/Bungalow 2 e deja rezervată .* \(Airbnb\)/.test(t), 'telefon: avertisment la salvare — unitatea e deja rezervată pe Airbnb în acele zile');
  ok(/\/rezervari\/\d+\/$/.test(ap.url()) && await ap.locator('#gi-rz-suma').inputValue() === '450', 'telefon: după salvare se deschide rezervarea, cu suma (administrator)');
  ok(await ap.locator('button:has-text("Șterge de tot")').count() === 1, 'telefon: administratorul are „Șterge de tot”');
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
  await submit(ap, '.gi-rz-form button[type="submit"]');
  ok(/Am adăugat rezervarea\./.test(await text(ap)), 'telefon: a doua rezervare (Camping, cort) salvată');

  // ---------- Astăzi ----------
  await ap.goto(REZ, { waitUntil: 'load' });
  t = await text(ap);
  ok(/Rezervare dublă.*Bungalow 2, .*: Airbnb și Telefon/.test(t), 'sus, în roșu: rezervarea dublă (Bungalow 2, Airbnb și Telefon), fără nume');
  ok(/Verifică: zile ocupate pe Booking peste o rezervare confirmată.*Bungalow 1, .*\(Booking\)/.test(t) && await ap.locator('.gi-rz-verifica a[href*="/rezervari/x-"]').count() === 1, 'sus, în portocaliu: zilele închise pe Booking mai lungi decât rezervarea de pe site (Bungalow 1), cu legătură');
  ok(await ap.locator('.gi-rz-verifica').evaluate((e) => getComputedStyle(e).backgroundColor + '|' + getComputedStyle(e).borderLeftColor) === 'rgb(255, 241, 224)|rgb(184, 90, 0)', 'caseta „Verifică” e portocalie (nu roșie ca rezervarea dublă, nu verde ca mesajele obișnuite)');
  const sosiri = (await ap.locator('.gi-zona-card').filter({ hasText: 'Sosiri' }).innerText()).replace(/\s+/g, ' ');
  const [inPart, outPart] = sosiri.split(/Plecări \d+/);
  ok(/Sosiri 3/.test(sosiri) && /Glamping 1 Airbnb/.test(inPart) && /Bungalow 3 Site Elena Sitescu/.test(inPart) && /Camping, cort Telefon Ion Cortescu · 2 persoane/.test(inPart), 'Astăzi, sosiri: Glamping 1 (Airbnb), Bungalow 3 (site, cu unitatea din comandă), Camping (telefon)');
  ok(!/Glamping 1 Booking/.test(inPart), 'Astăzi: zilele închise pe Booking care acoperă două rezervări Airbnb lipite (Glamping 1) nu sunt o sosire în plus');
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
  ok(/Nu s-a putut citi calendarul Airbnb pentru Bungalow 4 \(răspunde cu o eroare\)\. Ultima citire reușită: niciodată\. Reîncerc la \d\d:\d\d\./.test(t), 'calendarul care nu răspunde: mesaj clar, cu ultima citire reușită și ora la care se reîncearcă');

  // ---------- Acum în Grădină ----------
  await ap.goto(REZ + '?vedere=acum', { waitUntil: 'load' });
  const acum = await ap.locator('.gi-rz-item').allInnerTexts();
  ok(acum.length === 4 && acum.some((x) => /Bungalow 2\s*Airbnb/.test(x)) && !acum.some((x) => /Booking/.test(x)), 'Acum în Grădină: 4 cazări; zilele închise pe Booking (oglinzi, chiar lipite) nu adaugă cazați');
  ok(/pleacă /.test(acum.join(' ')), 'Acum în Grădină: ziua plecării la fiecare');

  // ---------- Următoarele 14 zile ----------
  await ap.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  t = await text(ap);
  ok(/Maria Telefonescu · 3 persoane/.test(t) && /plătit avans 450 lei/.test(t) && /vin cu un câine/.test(t), 'Următoarele 14 zile: rezervarea la telefon cu persoane, plată, sumă (administrator) și notă');
  ok(/ocupat \(Booking\): rezervare sau zile blocate\?/.test(t), 'Următoarele 14 zile: zilele închise pe Booking fără altă rezervare apar ca „ocupat (Booking)”');
  ok(!/Not available/.test(t) && await ap.locator('.gi-rz-item').filter({ hasText: 'Bungalow 2' }).filter({ hasText: 'Airbnb' }).count() === 0, 'Următoarele 14 zile: zilele blocate pe Airbnb nu apar ca rezervări');
  const b1 = ap.locator('.gi-rz-item').filter({ hasText: 'Bungalow 1' });
  ok(await b1.count() === 2 && await b1.filter({ hasText: 'Booking' }).locator('.gi-rz-verifica-tag').count() === 1 && await ap.locator('.gi-rz-item').filter({ hasText: 'Glamping 1' }).filter({ hasText: 'Booking' }).count() === 0,
    'Următoarele 14 zile: zilele închise pe Booking mai lungi decât rezervarea de pe site (Bungalow 1) apar, cu eticheta „Verifică”; oglinda rezervărilor Airbnb (Glamping 1) nu apare');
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
  ok((await cell('Bungalow 1', 6)).includes('gi-oc-site') && (await cell('Bungalow 1', 8)).includes('gi-oc-booking gi-oc-t-ocupat'), 'Ocupare: Bungalow 1 = site, iar noaptea în plus închisă pe Booking se vede');
  ok((await cell('Glamping de pe site fără unitate', 2)).endsWith('|1'), 'Ocupare: rândul „Glamping de pe site, fără unitate” numără comanda fără unitate');
  ok(!/Telefonescu|Cortescu|Sitescu/.test(await ap.locator('table.gi-oc').innerHTML()), 'Ocupare: grila nu are nume, nici la administrator');
  ok(await noHScroll(ap), 'Ocupare (390 px): pagina nu derulează pe orizontală (numai grila, în cadrul ei)');
  ok(await ap.locator('table.gi-oc thead th').count() === 15, 'Ocupare: 14 nopți');
  await ap.goto(REZ + '?vedere=ocupare&zile=30', { waitUntil: 'load' });
  ok(await ap.locator('table.gi-oc thead th').count() === 31 && await noHScroll(ap), 'Ocupare: 30 de nopți, tot fără derulare pe orizontală a paginii');

  // ---------- Bugetul citirii: ce nu încape nu își pierde starea ----------
  await api(A.ctx, 'rz_imbatraneste&sec=120');
  const before6 = await state(A.ctx);
  // Bugetul (6,02 s) ajunge pentru o singură cerere (fiecare poate dura 6 s); cu incet=1 fiecare cerere durează 0,3 s, deci după prima citirea se oprește.
  const part = await api(A.ctx, 'rz_refresh&varsta=0&manual=1&buget=6.02&incet=1');
  const after6 = await state(A.ctx);
  const goodFeeds = Object.keys(before6).filter((k) => before6[k].ok);
  const reached = goodFeeds.filter((k) => after6[k] && after6[k].incercat !== before6[k].incercat);
  ok(goodFeeds.length === 6 && part.citite + part.erori === 1 && reached.length <= 1,
    'citirea cu buget mic se oprește după un singur calendar (fiecare poate dura 6 secunde): încercate ' + (part.citite + part.erori) + ' din 7');
  ok(goodFeeds.filter((k) => !reached.includes(k)).every((k) => after6[k] && after6[k].ok === before6[k].ok && after6[k].h === before6[k].h && after6[k].h && after6[k].n === before6[k].n),
    'calendarele necitite din lipsă de timp își păstrează starea (altfel următoarea citire ar fi „prima”, fără „Nou” și fără email)');
  const slow = await api(A.ctx, 'rz_fetch&url=' + encodeURIComponent(NODE_BASE + 'lent.ics'));
  ok(slow.eroare === 'retea' && slow.secunde <= 8, 'un calendar care nu răspunde se abandonează după ~6 secunde (' + slow.secunde + ' s)');

  // ---------- Rezervare nouă pe Airbnb: „Nou” + email; oglinda ei pe Booking nu e „nouă” ----------
  // Toate calendarele citite chiar acum: la deschiderea paginii nu pornește recitirea din fundal (ar concura cu „Actualizează acum”).
  await api(A.ctx, 'rz_refresh&varsta=0&manual=1');
  writeIcs(FILES.g1, [
    { uid: 'a-g1-1@airbnb.com', sum: 'Reserved', s: d(0), p: d(3) },
    { uid: 'a-g1-5@airbnb.com', sum: 'Reserved', s: d(3), p: d(5) },
    { uid: 'a-g1-2@airbnb.com', sum: 'Airbnb (Not available)', s: d(20), p: d(25) },
    { uid: 'a-g1-3@airbnb.com', sum: 'Reserved', s: d(8), p: d(10) },
    { uid: 'a-g1-4@airbnb.com', sum: 'Airbnb (Not available)', s: d(40), p: d(41) },
  ]);
  writeIcs(FILES.g1b, [{ uid: 'b-g1-1@booking.com', sum: 'CLOSED - Not available', s: d(0), p: d(5) }, { uid: 'b-g1-2@booking.com', sum: 'CLOSED - Not available', s: d(8), p: d(10) }]);
  await api(A.ctx, 'rz_imbatraneste&sec=120');
  await ap.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  await submit(ap, 'button:has-text("Actualizează acum")');
  t = await text(ap);
  ok(/vedere=zile/.test(ap.url()) && /Am citit din nou calendarele/.test(t) && /1 calendar e în pauză după erori \(reîncerc la \d\d:\d\d\)/.test(t), '„Actualizează acum” recitește, rămâne pe același ecran și lasă în pauză calendarul cu erori');
  ok(/Noi pe Airbnb și Booking 1 Rezervare nouă pe Airbnb: Glamping 1, /.test(t), '„Noi pe Airbnb și Booking”: numai rezervarea nouă (nu zilele blocate noi, nici închiderea Booking care o oglindește)');
  ok(await ap.locator('.gi-rz-item:has(.gi-rz-nou)').count() === 1, 'lista: eticheta „Nou” la rezervarea nouă');
  mails = (await api(A.ctx, 'rz_emailuri')).emailuri;
  ok(mails.length === 1 && /^\[Grădina Ielelor\] Rezervare nouă pe Airbnb: Glamping 1, \d/.test(mails[0].subject) && /Zona echipei → Rezervări/.test(mails[0].message), 'un singur email, la rezervarea nouă: ' + (mails[0] ? mails[0].subject : '(niciunul)'));
  ok(mails.every((m) => !/HMTEST|4321|9411/.test(m.subject + m.message)), 'emailul nu are linkul calendarului sau date din descriere');
  await submit(ap, 'button:has-text("Actualizează acum")');
  ok(/Poți cere din nou peste \d+ secunde/.test(await text(ap)), '„Actualizează acum” de două ori într-un minut: a doua oară nu mai cere calendarele');
  await submit(ap, 'button:has-text("Am văzut")');
  ok(await ap.locator('.gi-rz-noi').count() === 0 && await ap.locator('.gi-rz-item:has(.gi-rz-nou)').count() === 0, '„Am văzut” scoate „Nou”');

  // ---------- Completarea unei rezervări din calendar (Booking) ----------
  const bkRow = (await api(A.ctx, 'rz_tabele')).ical.find((r) => r.sursa === 'booking' && r.unitate === 'bungalow-2' && r.sosire === d(10));
  await ap.goto(REZ + 'x-' + bkRow.cheie + '/', { waitUntil: 'load' });
  ok(/Booking · Bungalow 2/.test(await text(ap)) && /nu spune dacă e o rezervare sau o blocare/.test(await text(ap)), 'pagina unei rezervări din calendar: ce se știe (zilele, „ocupat” la Booking)');
  await ap.check('input[name="tip_echipa"][value="rezervare"]');
  await ap.fill('#gi-rz-n-nume', P.bk);
  await ap.fill('#gi-rz-n-tel', P.bktel);
  await ap.fill('#gi-rz-n-pers', '2');
  await submit(ap, '.gi-rz-form button[type="submit"]');
  ok(/Salvat\./.test(await text(ap)), 'completare: salvată');
  await ap.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  ok(/Bungalow 2 Booking Radu Bookingescu · 2 persoane/.test(await text(ap)), 'completare: numele și persoanele apar în listă, la Booking');

  // ---------- Capacitatea depășită (comenzi de pe site fără unitate) ----------
  const o4 = await api(A.ctx, 'rz_comanda&produs=Glamping&cant=4&sosire=' + d(1) + '&plecare=' + d(2) + '&nume=Grup&prenume=Mare');
  await ap.goto(REZ, { waitUntil: 'load' });
  t = await text(ap);
  ok(/Prea multe rezervări.*Glamping, .*: 5 rezervări pentru 4 unități/.test(t), 'capacitate: 4 glampinguri de pe site fără unitate + Glamping 1 pe Airbnb = 5 pentru 4 unități (sus, în roșu)');
  await api(A.ctx, 'rz_stare_comanda&id=' + o4.id + '&stare=cancelled');
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(!/Prea multe rezervări/.test(await text(ap)), 'capacitate: după anularea comenzii, avertismentul dispare imediat');

  // ---------- Recitirea la deschidere (numai calendarele citite mai demult de 5 minute) ----------
  await api(A.ctx, 'rz_imbatraneste&sec=240');
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(await ap.locator('[data-gi-rz-live]').getAttribute('data-vechi') === '0', 'la deschidere: calendarele citite acum 4 minute nu se recitesc');
  await api(A.ctx, 'rz_imbatraneste&sec=200');
  const t0 = Math.floor(Date.now() / 1000);
  const resp = ap.waitForResponse((r) => r.request().method() === 'POST' && r.url().startsWith(REZ), { timeout: 60000 });
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(/Airbnb: citit acum [678] min/.test(await text(ap)), '„ultima citire: acum X min” afișată');
  const rj = await (await resp).json().catch(() => ({}));
  ok(rj.ok === true && rj.citite === 6 && /^[a-f0-9]{12}$/.test(rj.versiune || ''), 'la deschidere, calendarele citite mai demult de 5 minute se recitesc singure (o cerere din fundal; cel în pauză nu)');
  st = await state(A.ctx);
  ok(Object.entries(st).every(([k, x]) => k === 'airbnb:bungalow-4' || x.incercat >= t0 - 5), 'starea citirilor e la zi după recitirea din fundal');
  ok(Object.values(st).some((x) => x.cod === 304), '„s-a schimbat ceva?”: calendarele neschimbate răspund 304 (nu se descarcă din nou)');

  // ---------- Conturile de probă ----------
  const uV = await api(A.ctx, 'rz_utilizator&login=rz.test.vanzari&rol=gi_vanzari&parola=' + PASS);
  const uR = await api(A.ctx, 'rz_utilizator&login=rz.test.receptie&rol=gi_receptie&parola=' + PASS);
  const uM = await api(A.ctx, 'rz_utilizator&login=rz.test.manager&rol=shop_manager&parola=' + PASS);
  ok(uV.caps.gi_ocupare && !uV.caps.gi_rezervari && !uV.caps.gi_rezervari_sume && !uV.caps.gi_rezervari_setari, 'drepturi: Vânzări are numai „ocupare”');
  ok(uR.caps.gi_rezervari && uR.caps.gi_ocupare && !uR.caps.gi_rezervari_sume && !uR.caps.gi_rezervari_setari, 'drepturi: Recepție vede rezervările, fără sume și fără setări');
  ok(uM.caps.gi_rezervari && uM.caps.gi_rezervari_istoric && !uM.caps.gi_rezervari_sume && !uM.caps.gi_rezervari_setari, 'drepturi: managerul de magazin vede rezervările și istoricul lor, fără sume și fără setări');

  // ---------- Vânzări: numai grila, fără butoane; serverul refuză orice formular și orice citire a calendarelor ----------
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
    const forms = await V.p.locator('input[type="url"], form input[name="gi_actiune"]').count();
    ok(await V.p.locator('table.gi-oc').count() === 1 && !leaks.length && forms === 0 && !/data-nonce|Actualizează acum|Șterge de tot/.test(body),
      'Vânzări, adresa directă /rezervari/' + u + ': numai grila, fără nume, telefoane, sume, formulare, butoane sau cod pentru citirea calendarelor' + (leaks.length ? ' (apare: ' + leaks.join(', ') + ')' : ''));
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
  await vPost(T1.id + '/', { gi_actiune: 'sterge', _gi_nonce_sterge: await vNonce('rezervari_sterge') });
  ok(!!(await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.id === T1.id), 'Vânzări, POST „șterge”: refuzat, rezervarea rămâne');
  await vPost(T1.id + '/', { gi_actiune: 'salveaza', _gi_nonce: await vNonce('rezervari_salveaza'), unitate: 'bungalow-2', sosire: d(1), plecare: d(3), nume: 'Schimbat', persoane: '1', stare: 'integral' });
  ok((await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.id === T1.id).nume === P.t1, 'Vânzări, POST „salvează” pe o rezervare existentă: refuzat, neschimbată');
  await vPost('x-' + bkRow.cheie + '/', { gi_actiune: 'nota', _gi_nonce: await vNonce('rezervari_nota'), tip_echipa: 'blocare', nume: 'Intrus' });
  ok((await api(A.ctx, 'rz_tabele')).ical.find((x) => x.cheie === bkRow.cheie).nume === P.bk, 'Vânzări, POST „notă” pe o rezervare din calendar: refuzat');
  await vPost('setari/', { gi_actiune: 'setari', _gi_nonce: await vNonce('rezervari_setari'), 'url[airbnb][glamping-2]': ICS_BASE + 'intrus.ics', email: 'intrus@example.com', emailuri: '1', pastrare: '1' });
  ok((await api(A.ctx, 'rz_cauta&q=intrus')).optiuni.length === 0, 'Vânzări, POST „setări”: refuzat, setările neschimbate');
  await api(A.ctx, 'rz_imbatraneste&sec=600');
  const stV = await state(A.ctx);
  r = await vPost('', { gi_actiune: 'improspateaza', _gi_nonce: await vNonce('rezervari_improspateaza'), ajax: '1' });
  ok(r.status() === 403, 'Vânzări, recitirea calendarelor din fundal (cod de siguranță valid): refuzată (403)');
  r = await vPost('', { gi_actiune: 'actualizeaza', _gi_nonce: await vNonce('rezervari_actualizeaza') });
  await V.p.goto(REZ, { waitUntil: 'load' });
  ok(/Nu ai voie să faci asta cu acest cont/.test(await text(V.p)), 'Vânzări, POST „Actualizează acum” (cod valid): refuzat');
  const stV2 = await state(A.ctx);
  ok(Object.keys(stV).every((k) => stV2[k].incercat === stV[k].incercat), 'Vânzări: nicio cerere nu a citit calendarele (pagina lor doar citește din baza de date)');
  r = await V.ctx.request.get(REZ + '?gi_rz_versiune=1');
  const vj = await r.json().catch(() => ({}));
  ok(r.status() === 200 && vj.ok === true && /^[a-f0-9]{12}$/.test(vj.versiune || ''), 'Vânzări: întrebarea „s-a schimbat ceva?” (numai citire) merge, ca grila să se reîncarce singură');
  r = await vPost('', { gi_actiune: 'improspateaza', _gi_nonce: 'gresit', ajax: '1' });
  ok(r.status() === 403, 'recitirea fără cod de siguranță valid: refuzată (403)');
  await V.p.goto(ZONA + 'istoric/', { waitUntil: 'load' });
  ok(/nu are acces la istoric/.test(await text(V.p)), 'Vânzări: fără istoric');

  // ---------- Recepție: tot, fără sume, fără setări, fără ștergere ----------
  const R = await login('rz.test.receptie', PASS);
  await R.p.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  t = await text(R.p);
  ok(/Maria Telefonescu · 3 persoane/.test(t) && /0722 111 222/.test(t) && /plătit avans/.test(t), 'Recepție: vede numele, telefonul, persoanele și starea plății');
  ok(!/450/.test(t) && !/Setări/.test(t), 'Recepție: nu vede sumele și nici legătura spre setări');
  await R.p.goto(REZ + 'setari/', { waitUntil: 'load' });
  ok(/Numai proprietara schimbă calendarele/.test(await text(R.p)) && await R.p.locator('input[type="url"]').count() === 0, 'Recepție, adresa directă /rezervari/setari/: fără setări');
  const rNonce = async (a) => (await api(R.ctx, 'rz_nonce&actiune=' + a)).nonce;
  await R.ctx.request.post(REZ + 'setari/', { form: { gi_actiune: 'setari', _gi_nonce: await rNonce('rezervari_setari'), 'url[airbnb][glamping-2]': ICS_BASE + 'intrus2.ics' }, maxRedirects: 0 });
  ok((await api(A.ctx, 'rz_cauta&q=intrus2')).optiuni.length === 0, 'Recepție, POST „setări” cu cod valid: refuzat');
  await R.ctx.request.post(REZ + T1.id + '/', { form: { gi_actiune: 'sterge', _gi_nonce_sterge: await rNonce('rezervari_sterge') }, maxRedirects: 0 });
  ok(!!(await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.id === T1.id), 'Recepție, POST „șterge” cu cod valid: refuzat (numai administratorul șterge)');
  await R.p.goto(REZ + T1.id + '/', { waitUntil: 'load' });
  ok(await R.p.locator('#gi-rz-suma').count() === 0 && await R.p.locator('button:has-text("Șterge de tot")').count() === 0, 'Recepție: formularul nu are câmpul sumei și nici „Șterge de tot”');
  await R.p.fill('#gi-rz-persoane', '4');
  await submit(R.p, '.gi-rz-form button[type="submit"]');
  const t1after = (await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.id === T1.id);
  ok(Number(t1after.persoane) === 4 && Number(t1after.suma) === 450, 'Recepție modifică rezervarea: persoanele se schimbă, suma pusă de administrator rămâne');
  const recShot = SHOTS ? path.join(TMP, 'receptie.json') : '';
  if (recShot) { await R.ctx.storageState({ path: recShot }); }

  // ---------- Manager de magazin ----------
  const M = await login('rz.test.manager', PASS);
  await M.p.goto(REZ + '?vedere=zile', { waitUntil: 'load' });
  t = await text(M.p);
  ok(/Maria Telefonescu/.test(t) && !/450/.test(t) && !/Setări/.test(t), 'manager: vede rezervările, fără sume și fără setări');
  await M.p.goto(ZONA + 'istoric/?tip=rezervare_', { waitUntil: 'load' });
  t = await text(M.p);
  ok(/A adăugat rezervarea la telefon T-\d+: Bungalow 2/.test(t), 'manager: vede istoricul rezervărilor');

  // ---------- Istoricul (fără date personale, fără linkuri) ----------
  await ap.goto(ZONA + 'istoric/?tip=rezervare_', { waitUntil: 'load' });
  t = await text(ap);
  ok(/A adăugat rezervarea la telefon T-\d+: Bungalow 2, .*\(plătit avans\)/.test(t) && /A modificat rezervarea la telefon/.test(t) && /A completat rezervarea de pe Booking: Bungalow 2, .*marcată „rezervare”/.test(t) && /A schimbat setările rezervărilor \(Airbnb, Glamping 1: adăugat/.test(t), 'istoric: adăugare, modificare, completare, setări');
  ok(![P.t1, P.t2, P.bk, '0722', '0733', '0755', '450', '9411', '.ics', 'câine', 'gi-test.invalid'].some((s) => t.includes(s)), 'istoric: fără nume, telefoane, sume, note sau linkuri de calendar');

  // ---------- Capturi (tools/shot.js, 390 și 1440 px) ----------
  if (SHOTS) {
    fs.mkdirSync(SHOTS, { recursive: true });
    await api(A.ctx, 'rz_imbatraneste&sec=0&pauza=0');
    await api(A.ctx, 'rz_refresh&varsta=0&manual=1'); // calendarele citite chiar acum: paginile nu se recitesc în timpul capturii
    const admShot = path.join(TMP, 'admin.json');
    const venShot = path.join(TMP, 'vanzari.json');
    await A.ctx.storageState({ path: admShot });
    await V.ctx.storageState({ path: venShot });
    const shots = [
      [admShot, REZ, 'astazi'], [admShot, REZ + '?vedere=acum', 'acum'], [admShot, REZ + '?vedere=zile', 'zile'], [admShot, REZ + '?vedere=ocupare', 'ocupare'],
      [admShot, REZ + 'nou/', 'telefon-nou'], [admShot, REZ + T1.id + '/', 'telefon-modifica'], [admShot, REZ + 'setari/', 'setari'], [admShot, ZONA, 'zona-acasa'],
      [venShot, REZ, 'vanzari-ocupare'], [recShot, REZ + '?vedere=zile', 'receptie-zile'],
    ];
    for (const [stFile, url, name] of shots) {
      const out = execFileSync(process.execPath, [SHOT_TOOL, url, path.join(SHOTS, name)], { env: Object.assign({}, process.env, { GI_SHOT_STATE: stFile }), encoding: 'utf8' });
      const over = (out.match(/overflow-x: (-?\d+)/g) || []).map((x) => Number(x.split(': ')[1]));
      ok(over.length === 2 && over.every((x) => x <= 0), 'captură ' + name + ' (390 și 1440 px), fără derulare pe orizontală');
    }
  }

  // ---------- Blând cu Airbnb și Booking: ETag, redirecționări, 429, 500, pauza dublată ----------
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  const extra = { 'airbnb-glamping-2': 'etag.ics', 'airbnb-glamping-3': 'r2', 'airbnb-glamping-4': 'r3', 'airbnb-bungalow-1': 'rhttp', 'airbnb-bungalow-3': '429', 'booking-bungalow-3': '500' };
  for (const [k, u] of Object.entries(extra)) { await ap.fill('#gi-rz-url-' + k, NODE_BASE + u); }
  await saveSettings(ap);
  st = await state(A.ctx);
  const nowS = Date.now() / 1000;
  ok(st['airbnb:glamping-2'].cod === 200 && st['airbnb:glamping-2'].etag === ETAG && !st['airbnb:glamping-2'].eroare, 'ETag: se ține minte (pentru „s-a schimbat ceva?”)');
  ok(st['airbnb:glamping-3'].cod === 200 && !st['airbnb:glamping-3'].eroare && hits['/r1'] >= 1 && hits['/ok.ics'] >= 1, '2 redirecționări: urmate (fiecare adresă verificată)');
  ok(st['airbnb:glamping-4'].eroare === 'redirect' && hits['/r3'] === 1 && hits['/r2'] === 2 && hits['/r1'] === 2 && hits['/ok.ics'] === 1, '3 redirecționări: oprite după a doua (adresa spre care trimite a treia nu se mai cere)');
  ok(st['airbnb:bungalow-1'].eroare === 'redirect', 'redirecționare spre http://169.254.169.254: refuzată');
  ok(st['airbnb:bungalow-3'].cod === 429 && st['airbnb:bungalow-3'].pauza >= nowS + 870 && st['airbnb:bungalow-3'].pauza <= nowS + 930, '429 cu Retry-After 900: pauză 15 minute');
  ok(st['booking:bungalow-3'].cod === 500 && st['booking:bungalow-3'].pauza >= nowS + 270 && st['booking:bungalow-3'].pauza <= nowS + 330, '500: pauză 5 minute');
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(/Airbnb pentru Bungalow 3 \(răspunde cu o eroare\)\. .*Reîncerc la \d\d:\d\d\./.test(await text(ap)), 'panou: „reîncerc la HH:MM” la calendarul în pauză');
  const h429 = hits['/429'];
  const h500 = hits['/500'];
  const n304 = hits.n304 || 0;
  await api(A.ctx, 'rz_imbatraneste&sec=120');
  const re = await api(A.ctx, 'rz_refresh&varsta=0&manual=1');
  st = await state(A.ctx);
  ok(hits['/429'] === h429 && hits['/500'] === h500 && re.amanate >= 2, 'în pauză: calendarele cu erori nu se mai cer (nici cu „Actualizează acum”)');
  ok(st['airbnb:glamping-2'].cod === 304 && (hits.n304 || 0) === n304 + 1 && !st['airbnb:glamping-2'].eroare, 'ETag: a doua citire primește 304 (neschimbat), fără descărcare');
  await api(A.ctx, 'rz_imbatraneste&sec=0&pauza=1');
  await api(A.ctx, 'rz_refresh&varsta=0&manual=1');
  st = await state(A.ctx);
  const now2 = Date.now() / 1000;
  ok(st['booking:bungalow-3'].esecuri === 2 && st['booking:bungalow-3'].pauza >= now2 + 570 && st['booking:bungalow-3'].pauza <= now2 + 630, 'a doua eroare la rând: pauza se dublează (10 minute)');
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  for (const k of Object.keys(extra)) { const [ch, u] = [k.split('-')[0], k.slice(k.indexOf('-') + 1)]; await ap.check('input[name="scoate[' + ch + '][' + u + ']"]'); }
  await saveSettings(ap);
  st = await state(A.ctx);
  ok(Object.keys(extra).every((k) => !st[k.replace('-', ':')]) && Object.keys(st).length === 7, 'linkurile de probă scoase: rămân cele 7 calendare');

  // ---------- Rezervarea anulată pe Airbnb dispare; anularea la telefon ----------
  writeIcs(FILES.b2a, [{ uid: 'a-b2-2@airbnb.com', sum: 'Not available', s: d(5), p: d(7) }]);
  await api(A.ctx, 'rz_imbatraneste&sec=120');
  await ap.goto(REZ, { waitUntil: 'load' });
  await submit(ap, 'button:has-text("Actualizează acum")');
  t = await text(ap);
  ok(!/Rezervare dublă/.test(t), 'rezervarea anulată pe Airbnb dispare din panou (și rezervarea dublă odată cu ea)');
  const t2 = (await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.nume === P.t2);
  await ap.goto(REZ + t2.id + '/', { waitUntil: 'load' });
  await submit(ap, 'button:has-text("Anulează rezervarea")');
  t = await text(ap);
  ok(/Rezervarea a fost anulată/.test(t) && !/Ion Cortescu/.test(t), 'telefon: anularea (cu confirmare) scoate rezervarea din liste');
  await ap.goto(ZONA + 'istoric/?tip=rezervare_', { waitUntil: 'load' });
  ok(/A anulat rezervarea la telefon T-\d+: Camping, cort/.test(await text(ap)), 'istoric: anularea');

  // ---------- Datele clienților: se șterg singure după N zile ----------
  writeIcs(FILES.g3b, [{ uid: 'b-g3-1@booking.com', sum: 'CLOSED - Not available', s: d(3), p: d(4), tzid: true }, { uid: 'b-g3-trecut@booking.com', sum: 'CLOSED - Not available', s: d(-5), p: d(-3) }]);
  await api(A.ctx, 'rz_imbatraneste&sec=120'); // salvarea setărilor recitește numai calendarele citite mai demult de un minut
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  ok(await ap.locator('#gi-rz-pastrare').inputValue() === '90', 'setări: datele clienților se păstrează implicit 90 de zile');
  await ap.fill('#gi-rz-pastrare', '7');
  await saveSettings(ap);
  const pastRow = (await api(A.ctx, 'rz_tabele')).ical.find((x) => x.sursa === 'booking' && x.sosire === d(-5));
  ok(!!pastRow, 'calendar: o ședere terminată acum 3 zile se păstrează (mai nouă decât 7 zile)');
  await ap.goto(REZ + 'x-' + pastRow.cheie + '/', { waitUntil: 'load' });
  await ap.fill('#gi-rz-n-nume', 'Ana Calendarescu');
  await ap.fill('#gi-rz-n-tel', '0788 123 123');
  await submit(ap, '.gi-rz-form button[type="submit"]');
  await ap.goto(REZ + 'nou/', { waitUntil: 'load' });
  await ap.selectOption('#gi-rz-unitate', 'glamping-4');
  await ap.fill('#gi-rz-sosire', d(-30));
  await ap.fill('#gi-rz-plecare', d(-20));
  await ap.fill('#gi-rz-nume', 'Vasile Trecutescu');
  await ap.fill('#gi-rz-telefon', '0766 000 111');
  await ap.fill('#gi-rz-persoane', '2');
  await ap.check('input[name="stare"][value="integral"]');
  await ap.fill('#gi-rz-suma', '300');
  await ap.fill('#gi-rz-nota', 'notă veche');
  await submit(ap, '.gi-rz-form button[type="submit"]');
  await api(A.ctx, 'rz_anulat_vechi&id=' + t2.id + '&zile=10');
  const purge = await api(A.ctx, 'rz_zilnic');
  tab = await api(A.ctx, 'rz_tabele');
  const old = tab.telefon.find((x) => x.sosire === d(-30));
  const t2p = tab.telefon.find((x) => x.id === t2.id);
  const t1p = tab.telefon.find((x) => x.id === T1.id);
  ok(purge.curatate >= 2 && old && old.nume === '' && old.telefon === '' && !old.nota && old.sosire === d(-30) && Number(old.suma) === 300 && old.stare === 'integral', 'curățenia zilnică: la rezervarea terminată de 20 de zile, numele, telefonul și nota se șterg; rămân zilele, starea și suma');
  ok(t2p && t2p.nume === '' && t2p.telefon === '' && t1p.nume === P.t1, 'curățenia zilnică: și la rezervarea anulată acum 10 zile; rezervările în curs rămân neatinse');
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  await ap.fill('#gi-rz-pastrare', '2');
  await saveSettings(ap);
  const pastRow2 = (await api(A.ctx, 'rz_tabele')).ical.find((x) => x.cheie === pastRow.cheie);
  ok(pastRow2 && pastRow2.nume === '' && pastRow2.telefon === '' && pastRow2.sosire === d(-5), 'calendar: cu 2 zile, numele și telefonul scrise de echipă la o ședere terminată acum 3 zile se șterg (rândul rămâne)');
  await api(A.ctx, 'rz_imbatraneste&sec=120');
  await api(A.ctx, 'rz_refresh&varsta=0&manual=1');
  ok((await api(A.ctx, 'rz_tabele')).ical.filter((x) => x.sosire === d(-5)).length === 1, 'calendar: șederea veche nu se mai pune înapoi la citire');
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  await ap.fill('#gi-rz-pastrare', '90');
  await saveSettings(ap);

  // ---------- Ștergerea de tot (numai administratorul) ----------
  await ap.goto(REZ + T1.id + '/', { waitUntil: 'load' });
  await submit(ap, 'button:has-text("Șterge de tot")');
  t = await text(ap);
  ok(/Rezervarea a fost ștearsă de tot/.test(t) && !(await api(A.ctx, 'rz_tabele')).telefon.find((x) => x.id === T1.id), 'administratorul șterge de tot rezervarea la telefon');
  await ap.goto(ZONA + 'istoric/?tip=rezervare_', { waitUntil: 'load' });
  t = await text(ap);
  ok(/A șters de tot rezervarea la telefon T-\d+: Bungalow 2, /.test(t) && ![P.t1, '0722', 'Trecutescu', '0766', 'Calendarescu', '0788'].some((s) => t.includes(s)), 'istoric: ștergerea, fără nume sau telefon');

  // ---------- Exportul și ștergerea datelor personale (uneltele WordPress) ----------
  const pe = 'privat.test@example.com';
  await api(A.ctx, 'rz_comanda&produs=Glamping&email=' + encodeURIComponent(pe) + '&tel=' + encodeURIComponent('0744 999 000') + '&nume=Petra&prenume=Privatescu&sosire=' + d(50) + '&plecare=' + d(51));
  for (const [tel, unit] of [['+40 744 999 000', 'bungalow-4'], ['0711 111 111', 'bungalow-3']]) {
    await ap.goto(REZ + 'nou/', { waitUntil: 'load' });
    await ap.selectOption('#gi-rz-unitate', unit);
    await ap.fill('#gi-rz-sosire', d(50));
    await ap.fill('#gi-rz-plecare', d(52));
    await ap.fill('#gi-rz-nume', 'Petra Privatescu');
    await ap.fill('#gi-rz-telefon', tel);
    await ap.fill('#gi-rz-persoane', '1');
    await submit(ap, '.gi-rz-form button[type="submit"]');
  }
  const ex = await api(A.ctx, 'rz_privat&act=export&email=' + encodeURIComponent(pe));
  const exText = JSON.stringify(ex.raspuns || {});
  ok(ex.inregistrat && ex.raspuns.done && ex.raspuns.data.length === 1 && /\+40 744 999 000/.test(exText) && !/0711 111 111/.test(exText), 'export (Unelte → Exportă datele personale): numai rezervările cu telefonul din comanda clientului (același nume cu alt telefon nu ajunge în export)');
  const er = await api(A.ctx, 'rz_privat&act=erase&email=' + encodeURIComponent(pe));
  tab = await api(A.ctx, 'rz_tabele');
  const byPhone = tab.telefon.find((x) => x.unitate === 'bungalow-4' && x.sosire === d(50));
  const byName = tab.telefon.find((x) => x.unitate === 'bungalow-3' && x.sosire === d(50));
  ok(er.inregistrat && er.raspuns.items_removed && byPhone.nume === '' && byPhone.telefon === '' && byName.nume === 'Petra Privatescu', 'ștergere (Unelte → Șterge datele personale): numai după telefon, exact (+40 744… = 0744…); același nume cu alt telefon rămâne');
  const er2 = await api(A.ctx, 'rz_privat&act=erase&email=' + encodeURIComponent('nimeni.test@example.com'));
  ok(er2.raspuns && !er2.raspuns.items_removed && /nu am găsit un telefon/.test(JSON.stringify(er2.raspuns.messages)), 'ștergere pentru o adresă fără telefon: nu șterge nimic și spune de ce');

  // ---------- Booking: zilele închise noi trimit email după 15 minute (poate sunt doar oglinda unei rezervări Airbnb care încă n-a apărut) ----------
  await api(A.ctx, 'rz_emailuri');
  writeIcs(FILES.g3b, [{ uid: 'b-g3-1@booking.com', sum: 'CLOSED - Not available', s: d(3), p: d(4), tzid: true }, { uid: 'b-g3-trecut@booking.com', sum: 'CLOSED - Not available', s: d(-5), p: d(-3) }, { uid: 'b-g3-nou@booking.com', sum: 'CLOSED - Not available', s: d(40), p: d(42) }]);
  writeIcs(FILES.g1b, [{ uid: 'b-g1-1@booking.com', sum: 'CLOSED - Not available', s: d(0), p: d(5) }, { uid: 'b-g1-2@booking.com', sum: 'CLOSED - Not available', s: d(8), p: d(10) }, { uid: 'b-g1-3@booking.com', sum: 'CLOSED - Not available', s: d(44), p: d(46) }]);
  writeIcs(FILES.b1b, [{ uid: 'b-b1-1@booking.com', sum: 'CLOSED - Not available', s: d(6), p: d(9) }, { uid: 'b-b1-nou@booking.com', sum: 'CLOSED - Not available', s: d(36), p: d(38) }]);
  await api(A.ctx, 'rz_imbatraneste&sec=120');
  await api(A.ctx, 'rz_refresh&varsta=0&manual=1');
  tab = await api(A.ctx, 'rz_tabele');
  ok((await api(A.ctx, 'rz_emailuri')).emailuri.length === 0 && tab.ical.some((x) => x.sosire === d(40) && !x.vazut), 'Booking: zilele închise noi sunt „Nou” în panou, dar emailul așteaptă (poate e doar oglinda unei rezervări Airbnb care încă n-a apărut în exportul Airbnb)');
  // Echipa completează una dintre ele („zile blocate de noi”) înainte să treacă cele 15 minute: pentru ea nu mai pleacă email.
  const b1new = tab.ical.find((x) => x.sursa === 'booking' && x.unitate === 'bungalow-1' && x.sosire === d(36));
  await ap.goto(REZ + 'x-' + b1new.cheie + '/', { waitUntil: 'load' });
  await ap.check('input[name="tip_echipa"][value="blocare"]');
  await submit(ap, '.gi-rz-form button[type="submit"]');
  writeIcs(FILES.g1, [
    { uid: 'a-g1-1@airbnb.com', sum: 'Reserved', s: d(0), p: d(3) },
    { uid: 'a-g1-5@airbnb.com', sum: 'Reserved', s: d(3), p: d(5) },
    { uid: 'a-g1-2@airbnb.com', sum: 'Airbnb (Not available)', s: d(20), p: d(25) },
    { uid: 'a-g1-3@airbnb.com', sum: 'Reserved', s: d(8), p: d(10) },
    { uid: 'a-g1-7@airbnb.com', sum: 'Reserved', s: d(44), p: d(46) },
  ]);
  await api(A.ctx, 'rz_imbatraneste&sec=120&asteapta=1200');
  await api(A.ctx, 'rz_cron');
  mails = (await api(A.ctx, 'rz_emailuri')).emailuri;
  tab = await api(A.ctx, 'rz_tabele');
  const body = mails.length ? mails[0].subject + '\n' + mails[0].message : '';
  ok(mails.length === 1 && /Rezervare nouă pe Airbnb: Glamping 1, /.test(body) && /Zile ocupate noi pe Booking \(rezervare sau blocare\): Glamping 3, /.test(body) && !/Booking \(rezervare sau blocare\): Glamping 1/.test(body) && !/Bungalow 1/.test(body),
    'după 15 minute: email pentru zilele închise pe Booking care nu acoperă nicio rezervare (Glamping 3); nu și pentru oglinda rezervării Airbnb venite între timp (Glamping 1), nici pentru cele deja completate de echipă (Bungalow 1)');
  ok(tab.ical.some((x) => x.sursa === 'booking' && x.sosire === d(44) && x.vazut), 'zilele închise pe Booking înaintea rezervării Airbnb pe care o oglindesc: „Nou” dispare când vine rezervarea');
  await ap.goto(REZ, { waitUntil: 'load' });
  await submit(ap, 'button:has-text("Am văzut")');

  // ---------- Fără lista comenzilor de pe site (prima instalare): nu se trag concluzii și nu pleacă emailuri ----------
  await api(A.ctx, 'rz_emailuri');
  await api(A.ctx, 'rz_index&sterge=1');
  writeIcs(FILES.b2a, [{ uid: 'a-b2-2@airbnb.com', sum: 'Not available', s: d(5), p: d(7) }, { uid: 'a-b2-8@airbnb.com', sum: 'Reserved', s: d(55), p: d(57) }]);
  await api(A.ctx, 'rz_imbatraneste&sec=120');
  await api(A.ctx, 'rz_refresh&varsta=0&manual=1');
  const noIdx = await api(A.ctx, 'rz_index');
  ok(!noIdx.exista && noIdx.programat && (await api(A.ctx, 'rz_emailuri')).emailuri.length === 0 && (await api(A.ctx, 'rz_tabele')).ical.some((x) => x.sosire === d(55) && !x.vazut),
    'fără lista comenzilor de pe site: calendarele se citesc (rezervarea nouă e „Nou”), lista se cere în fundal, dar nu pleacă emailuri și nu se caută rezervări duble');
  await api(A.ctx, 'rz_zilnic');
  await api(A.ctx, 'rz_imbatraneste&sec=120');
  await api(A.ctx, 'rz_cron');
  ok((await api(A.ctx, 'rz_index')).exista && (await api(A.ctx, 'rz_emailuri')).emailuri.length === 0, 'după ce lista se face în fundal: nu pleacă dintr-odată emailurile adunate între timp');

  // ---------- Copie de test (staging): fără citiri singure și fără emailuri ----------
  await api(A.ctx, 'rz_gazda&h=gradina-ielelor.ro');
  const g = await api(A.ctx, 'rz_principal');
  ok(!g.principal && !g.programat && g.constanta === 'gradina-ielelor.ro', 'copie de test (adresa 127.0.0.1, site principal gradina-ielelor.ro din GI_SITE_PRINCIPAL): citirea la 5 minute nu mai e programată');
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  ok(/Copie de test: site-ul principal e gradina-ielelor\.ro, acesta e 127\.0\.0\.1\./.test(await text(ap)) && await ap.locator('input[name="principal"]').count() === 0, 'copie de test, setări: spune care e site-ul principal; nu se poate face principală din pagină');
  await api(A.ctx, 'rz_emailuri');
  writeIcs(FILES.g1, [
    { uid: 'a-g1-1@airbnb.com', sum: 'Reserved', s: d(0), p: d(3) },
    { uid: 'a-g1-5@airbnb.com', sum: 'Reserved', s: d(3), p: d(5) },
    { uid: 'a-g1-3@airbnb.com', sum: 'Reserved', s: d(8), p: d(10) },
    { uid: 'a-g1-6@airbnb.com', sum: 'Reserved', s: d(12), p: d(13) },
  ]);
  await api(A.ctx, 'rz_imbatraneste&sec=600');
  const stC = await state(A.ctx);
  await api(A.ctx, 'rz_cron');
  const stC2 = await state(A.ctx);
  ok(Object.keys(stC).every((k) => stC2[k].incercat === stC[k].incercat), 'copie de test: programarea (WP-Cron) nu citește calendarele');
  await ap.goto(REZ, { waitUntil: 'load' });
  t = await text(ap);
  const liveAttr = await ap.locator('[data-gi-rz-live]').getAttribute('data-nonce');
  ok(/Copie de test: calendarele nu se citesc automat/.test(t) && liveAttr === null, 'copie de test: panoul spune asta și nu cere calendarele la deschidere');
  await R.p.goto(REZ, { waitUntil: 'load' });
  ok(/Copie de test/.test(await text(R.p)) && await R.p.locator('button:has-text("Actualizează acum")').count() === 0, 'copie de test: Recepția nu are „Actualizează acum”');
  await submit(ap, 'button:has-text("Actualizează acum")');
  const g6 = (await api(A.ctx, 'rz_tabele')).ical.find((x) => x.sosire === d(12) && x.unitate === 'glamping-1');
  ok(!!g6 && !g6.vazut && (await api(A.ctx, 'rz_emailuri')).emailuri.length === 0, 'copie de test: administratorul citește manual (rezervarea nouă apare, „Nou”), dar niciun email');
  await api(A.ctx, 'rz_gazda&h=127.0.0.1');
  const back = await api(A.ctx, 'rz_principal');
  ok(back.principal && back.programat, 'înapoi pe site-ul principal: citirea la 5 minute, programată din nou');
  await submit(ap, 'button:has-text("Am văzut")');

  // ---------- Emailurile se pot opri ----------
  await ap.goto(REZ + 'setari/', { waitUntil: 'load' });
  await ap.uncheck('input[name="emailuri"]');
  await saveSettings(ap);
  await api(A.ctx, 'rz_emailuri');
  writeIcs(FILES.b2a, [{ uid: 'a-b2-2@airbnb.com', sum: 'Not available', s: d(5), p: d(7) }, { uid: 'a-b2-9@airbnb.com', sum: 'Reserved', s: d(15), p: d(17) }]);
  await api(A.ctx, 'rz_imbatraneste&sec=300');
  await api(A.ctx, 'rz_cron');
  ok((await api(A.ctx, 'rz_emailuri')).emailuri.length === 0 && (await api(A.ctx, 'rz_tabele')).ical.some((x) => x.sosire === d(15) && !x.vazut), 'emailurile oprite din setări: rezervarea nouă e „Nou” în panou, fără email (citirea programată, ca WP-Cron)');

  // ---------- Programul automat (WP-Cron) întârziat: o notă liniștită pentru administrator ----------
  await api(A.ctx, 'rz_cron_intarziat&min=20');
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(/Programul automat al site-ului nu a rulat de 2\d de minute: vezi pasul cu cron din ghid/.test(await text(ap)), 'WP-Cron întârziat (citirea la 5 minute, de 20 de minute): administratorul vede nota, cu trimitere la pasul cu cron din ghid');
  await R.p.goto(REZ, { waitUntil: 'load' });
  ok(!/Programul automat/.test(await text(R.p)), 'nota despre WP-Cron: numai la administrator (Recepția nu o vede)');
  await api(A.ctx, 'rz_cron_intarziat&min=0');
  await ap.goto(REZ, { waitUntil: 'load' });
  ok(!/Programul automat/.test(await text(ap)), 'WP-Cron la timp: fără notă');

  // ---------- Dezactivarea pluginului ----------
  const deact = await api(A.ctx, 'rz_dezactivare');
  ok(deact.inainte && !deact.dupa, 'la dezactivarea pluginului, citirea la 5 minute și curățenia zilnică dispar');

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
  server.close();
  if (process.env.GI_KEEP) { console.log('GI_KEEP: datele de probă rămân (pentru depanare).'); await browser.close(); process.exit(failures ? 1 : 0); }
  await api(A.ctx, 'rz_reset');
  await api(A.ctx, 'rz_sterge_comenzi');
  await api(A.ctx, 'rz_sterge_utilizatori');
  await api(A.ctx, 'rz_emailuri');
  await api(A.ctx, 'rz_gata'); // WP-Cron pornește din nou singur
  for (const f of Object.values(FILES)) { try { fs.unlinkSync(path.join(ICS_DIR, f)); } catch (e) { /* deja șters */ } }
  fs.rmSync(TMP, { recursive: true, force: true });
  const left = await api(A.ctx, 'rz_tabele');
  ok(!left.telefon.length && !left.ical.length, 'curățenie: rezervările, calendarele, comenzile și conturile de probă șterse');
  await browser.close();
  console.log('\n' + count + ' verificări' + (failures ? ', ' + failures + ' au picat.' : ', toate au trecut.'));
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); server.close(); process.exit(1); });
