// Test pentru versiunea 1.11.3 (prețurile de cazare mărite cu 10%, rotunjite la 5 lei), pe WordPress local pornit pe 127.0.0.1:9400 (vezi tools/local-wp/README.md). NUMAI LOCAL.
// Verifică, pe paginile reale servite de plugin (prima pagină, Glamping, Bungalow, Camping): fiecare preț nou apare unde trebuie (card, rând de preț, întrebarea „Cât costă o noapte?”),
// niciun preț vechi nu mai apare nicăieri (nici în text, nici în JSON-LD sau meta), exemplul cu doi adulți e socotit corect (90 + 2 × 35 = 160), plus o scanare a codului sursă al pluginului.
// Variabile opționale: GI_BASE, GI_PHP_LOG.
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const BASE = process.env.GI_BASE || 'http://127.0.0.1:9400';
if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) { console.error('Refuz să rulez pe ' + BASE + ': testul e numai pentru WordPress-ul local.'); process.exit(2); }
const PHP_LOG = process.env.GI_PHP_LOG || '';
let failures = 0;
function ok(c, t) { console.log((c ? '[OK]     ' : '[EROARE] ') + t); if (!c) { failures++; } }
const logLines = () => { try { return PHP_LOG ? fs.readFileSync(PHP_LOG, 'utf8').split('\n').filter(Boolean).length : 0; } catch (e) { return 0; } };

// Prețurile vechi, care nu mai au voie să apară nicăieri (cu „lei” după ele). 55 și 30 sunt prea scurte ca să fie căutate fără „lei”.
const SP = '(?:\\s|&nbsp;|\u00a0)+'; // spațiu obișnuit sau fix
const mk = (n) => new RegExp('\\b' + n + SP + '(?:de' + SP + ')?(?:lei|RON)\\b', 'i');
const OLD = [80, 30, 55, 195, 235, 350, 450, 140, 110].map(mk); // 110 = un adult la camping, în vechiul tarif
const strip = (h) => h.replace(/<script\b[^>]*>[\s\S]*?<\/script>/g, (m) => (/ld\+json/.test(m) ? m : '')).replace(/<style[\s\S]*?<\/style>/g, ''); // fără stiluri și scripturi, dar cu JSON-LD

(async () => {
  const phpBefore = logLines();
  const browser = await chromium.launch();
  const rq = await (await browser.newContext()).request;
  const get = async (u) => { const r = await rq.get(BASE + u, { maxRedirects: 5 }); return { status: r.status(), html: await r.text() }; };

  const hub = await get('/');
  const gl = await get('/glamping/');
  const bg = await get('/bungalow/');
  const cp = await get('/camping/');
  ok([hub, gl, bg, cp].every((x) => x.status === 200), 'cele patru pagini răspund 200 (' + [hub, gl, bg, cp].map((x) => x.status).join(', ') + ')');

  // Prima pagină: cardurile și rândurile de preț
  ok(/de la 215 lei \/ noapte/.test(hub.html), 'prima pagină: cardul Glamping spune „de la 215 lei / noapte”');
  ok(/de la 385 lei \/ noapte/.test(hub.html), 'prima pagină: cardul Bungalow spune „de la 385 lei / noapte”');
  ok(/90 lei loc \+ 35 lei \/ adult, pe noapte/.test(hub.html), 'prima pagină: cardul Camping spune „90 lei loc + 35 lei / adult, pe noapte”');
  // Secțiunile detaliate de pe prima pagină (cu „Tarif orientativ”) apar numai pentru oferte fără pagină proprie (nu și acum, când toate au), așa că se verifică în sursă
  const content = fs.readFileSync(path.join(__dirname, '..', '..', 'gradina-ielelor-integration', 'includes', 'content.php'), 'utf8');
  const has = (t) => content.includes(t);
  ok(has("'price' => 'de la 215 lei',") && has("'price_note' => '/ noapte · 260 lei vineri și sâmbătă',"), 'secțiunea Glamping (sursă): „de la 215 lei”, „260 lei vineri și sâmbătă”');
  ok(has("'price' => 'de la 385 lei',") && has("'price_note' => '/ noapte · 495 lei vineri și sâmbătă',"), 'secțiunea Bungalow (sursă): „de la 385 lei”, „495 lei vineri și sâmbătă”');
  ok(has("'price' => '90 lei',") && has("'price_note' => '/ noapte pentru loc, plus 35 lei pe adult',"), 'secțiunea Camping (sursă): „90 lei”, „plus 35 lei pe adult”');

  // Glamping
  ok(/de la 215 lei/.test(gl.html) && /260 lei/.test(gl.html), 'Glamping: „de la 215 lei” și „260 lei”');
  ok(/<dt>Pat suplimentar<\/dt>\s*<dd>60 lei/.test(gl.html), 'Glamping: pat suplimentar 60 lei în tabelul de prețuri');
  ok(/De la 215 lei în timpul săptămânii și 260 lei vineri și sâmbătă\. Patul suplimentar costă 60 lei pe noapte\./.test(gl.html), 'Glamping: întrebarea „Cât costă o noapte?” cu 215 / 260 / 60 lei');

  ok(/<dt>Nopți în timpul săptămânii<\/dt>\s*<dd>de la 215 lei/.test(gl.html) && /<dt>Vineri și sâmbătă<\/dt>\s*<dd>260 lei/.test(gl.html), 'Glamping: rândurile „Nopți în timpul săptămânii” (de la 215 lei) și „Vineri și sâmbătă” (260 lei) din tabelul de prețuri');
  ok(/\bde la 215 lei\b[\s\S]{0,200}pe noapte/.test(gl.html), 'Glamping: banda de sus — „de la 215 lei” pe noapte');

  // Bungalow
  ok(/de la 385 lei/.test(bg.html) && /<dt>Vineri și sâmbătă<\/dt>\s*<dd>495 lei/.test(bg.html), 'Bungalow: „de la 385 lei” și „495 lei” vineri și sâmbătă în tabelul de prețuri');
  ok(/De la 385 lei în timpul săptămânii și 495 lei vineri și sâmbătă\./.test(bg.html), 'Bungalow: întrebarea „Cât costă o noapte?” cu 385 / 495 lei');

  ok(/<dt>Nopți în timpul săptămânii<\/dt>\s*<dd>de la 385 lei/.test(bg.html), 'Bungalow: rândul „Nopți în timpul săptămânii” (de la 385 lei) din tabelul de prețuri');
  ok(/\bde la 385 lei\b[\s\S]{0,200}pe noapte/.test(bg.html), 'Bungalow: banda de sus — „de la 385 lei” pe noapte');

  // Camping
  ok(/<dt>Loc de cort<\/dt>\s*<dd>90 lei/.test(cp.html) && /<dt>Loc de rulotă sau autorulotă<\/dt>\s*<dd>90 lei/.test(cp.html) && /<dt>Pentru fiecare adult<\/dt>\s*<dd>35 lei/.test(cp.html), 'Camping: tabelul de prețuri — cort 90, rulotă 90, adult 35 lei');
  ok(/costă 90 lei pe noapte, la care se adaugă 35 lei pe noapte pentru fiecare adult\. De exemplu, o noapte pentru doi adulți costă 160 lei\./.test(cp.html), 'Camping: întrebarea „Cât costă o noapte?”, cu exemplul pentru doi adulți: 160 lei');
  ok(90 + 2 * 35 === 160, 'socoteala exemplului: 90 + 2 × 35 = 160');

  ok(/90 lei[\s\S]{0,120}pe noapte, locul de cort sau rulotă, plus 35 lei pe adult/.test(cp.html), 'Camping: banda de sus — „90 lei pe noapte, locul de cort sau rulotă, plus 35 lei pe adult”');
  // Ce NU trebuie atins: garanția de 50 de lei pentru grătar și „cu 10% mai mare” la plata în locație (pagina Regulament, dacă există în WordPress-ul local)
  const reg = await get('/regulament-politici/');
  if (reg.status === 200 && /garan/i.test(reg.html)) {
    ok(/50 de lei/.test(reg.html) && /10% mai mare/.test(reg.html), 'Regulament: garanția „50 de lei” și „cu 10% mai mare” la plata în locație au rămas neatinse');
  } else {
    console.log('[NEVERIFICAT] Regulament: pagina locală nu are textul cu garanția (' + reg.status + '); „50 de lei” și „10% mai mare” nu s-au schimbat în fișierul content/pagini/regulament-politici.html — se verifică în sursă mai jos');
  }
  const regSrc = fs.readFileSync(path.join(__dirname, '..', '..', 'gradina-ielelor-integration', 'content', 'pagini', 'regulament-politici.html'), 'utf8');
  ok(/50 de lei/.test(regSrc) && /10% mai mare/.test(regSrc), 'Regulament (sursă): garanția „50 de lei” și „cu 10% mai mare” au rămas neatinse');

  // Nicio urmă din prețurile vechi, pe nicio pagină (text, JSON-LD, meta)
  for (const [name, x] of [['prima pagină', hub], ['Glamping', gl], ['Bungalow', bg], ['Camping', cp]]) {
    const left = OLD.filter((re) => re.test(strip(x.html))).map(String);
    ok(left.length === 0, name + ': niciun preț vechi' + (left.length ? ' (au rămas: ' + left.join(', ') + ')' : ''));
  }

  // Scanare a codului sursă al pluginului: prețurile vechi nu mai apar în fișierele PHP/JS (decât în readme, la istoric)
  const root = path.join(__dirname, '..', '..', 'gradina-ielelor-integration');
  const walk = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? walk(path.join(d, e.name)) : [path.join(d, e.name)]));
  const files = walk(root).filter((f) => /\.(php|js|json|html)$/.test(f) && !/\.min\./.test(f));
  const hits = [];
  for (const f of files) { const t = fs.readFileSync(f, 'utf8'); for (const re of OLD) { if (re.test(t)) { hits.push(path.relative(root, f) + ' ' + re); } } }
  ok(hits.length === 0, 'cod sursă: niciun preț vechi în ' + files.length + ' fișiere' + (hits.length ? ' (' + hits.slice(0, 4).join('; ') + ')' : ''));

  // Versiunea
  const main = fs.readFileSync(path.join(root, 'gradina-ielelor-integration.php'), 'utf8');
  const v1 = (main.match(/^\s*\*\s*Version:\s*(\S+)/m) || [])[1]; const v2 = (main.match(/define\('GI_VERSION',\s*'([^']+)'/) || [])[1];
  ok(v1 === '1.11.3' && v2 === '1.11.3', 'versiunea: antet ' + v1 + ' și GI_VERSION ' + v2);

  if (PHP_LOG) { ok(logLines() === phpBefore, 'fără erori PHP noi în jurnal (' + (logLines() - phpBefore) + ')'); } else { console.log('[NEVERIFICAT] jurnalul de erori PHP (GI_PHP_LOG nu e dat)'); }
  await browser.close();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările au trecut.');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
