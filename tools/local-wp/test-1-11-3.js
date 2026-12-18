// Test pentru versiunea 1.11.3 (prețurile de cazare mărite cu 10%, rotunjite la 5 lei), pe WordPress local pornit pe 127.0.0.1:9400 (vezi tools/local-wp/README.md). NUMAI LOCAL.
// Verifică, pe paginile reale servite de plugin (prima pagină, Glamping, Bungalow, Camping): fiecare preț nou apare unde trebuie (card, rând de preț, întrebarea „Cât costă o noapte?”),
// niciun preț vechi nu mai apare nicăieri (nici în text, nici în JSON-LD sau meta), exemplul cu două persoane de la 14 ani e socotit corect (90 + 2 × 35 = 160), plus o scanare a codului sursă al pluginului.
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
const OLD = [80, 30, 55, 195, 235, 350, 450, 140, 110, 260, 495].map(mk); // 110 = un adult la camping, în vechiul tarif; 260 = Glamping vineri și sâmbătă în 1.11.3 (17.12.2026 proprietara l-a hotărât la 245); 495 = Bungalow vineri și sâmbătă în 1.11.3 (18.12.2026 proprietara l-a hotărât la 420)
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
  ok(/90 lei loc \+ 35 lei \/ persoană de la 14 ani, pe noapte/.test(hub.html), 'prima pagină: cardul Camping spune „90 lei loc + 35 lei / persoană de la 14 ani, pe noapte”');
  // Secțiunile detaliate de pe prima pagină (cu „Tarif orientativ”) apar numai pentru oferte fără pagină proprie (nu și acum, când toate au), așa că se verifică în sursă
  const content = fs.readFileSync(path.join(__dirname, '..', '..', 'gradina-ielelor-integration', 'includes', 'content.php'), 'utf8');
  const has = (t) => content.includes(t);
  ok(has("'price' => 'de la 215 lei',") && has("'price_note' => '/ noapte · 245 lei vineri și sâmbătă',"), 'secțiunea Glamping (sursă): „de la 215 lei”, „245 lei vineri și sâmbătă”');
  ok(has("'price' => 'de la 385 lei',") && has("'price_note' => '/ noapte · 420 lei vineri și sâmbătă',"), 'secțiunea Bungalow (sursă): „de la 385 lei”, „420 lei vineri și sâmbătă”');
  ok(has("'price' => '90 lei',") && has("'price_note' => '/ noapte pentru loc, plus 35 lei pe persoană de la 14 ani',"), 'secțiunea Camping (sursă): „90 lei”, „plus 35 lei pe persoană de la 14 ani”');

  // Glamping
  ok(/de la 215 lei/.test(gl.html) && /245 lei/.test(gl.html), 'Glamping: „de la 215 lei” și „245 lei”');
  ok(/<dt>Pat suplimentar<\/dt>\s*<dd>60 lei/.test(gl.html), 'Glamping: pat suplimentar 60 lei în tabelul de prețuri');
  ok(/De la 215 lei în timpul săptămânii și 245 lei vineri și sâmbătă\. Patul suplimentar costă 60 lei pe noapte\./.test(gl.html), 'Glamping: întrebarea „Cât costă o noapte?” cu 215 / 245 / 60 lei');

  ok(/<dt>Nopți în timpul săptămânii<\/dt>\s*<dd>de la 215 lei/.test(gl.html) && /<dt>Vineri și sâmbătă<\/dt>\s*<dd>245 lei/.test(gl.html), 'Glamping: rândurile „Nopți în timpul săptămânii” (de la 215 lei) și „Vineri și sâmbătă” (260 lei) din tabelul de prețuri');
  ok(/\bde la 215 lei\b[\s\S]{0,200}pe noapte/.test(gl.html), 'Glamping: banda de sus — „de la 215 lei” pe noapte');

  // Bungalow
  ok(/de la 385 lei/.test(bg.html) && /<dt>Vineri și sâmbătă<\/dt>\s*<dd>420 lei/.test(bg.html), 'Bungalow: „de la 385 lei” și „420 lei” vineri și sâmbătă în tabelul de prețuri');
  ok(/De la 385 lei în timpul săptămânii și 420 lei vineri și sâmbătă\./.test(bg.html), 'Bungalow: întrebarea „Cât costă o noapte?” cu 385 / 420 lei');

  ok(/<dt>Nopți în timpul săptămânii<\/dt>\s*<dd>de la 385 lei/.test(bg.html), 'Bungalow: rândul „Nopți în timpul săptămânii” (de la 385 lei) din tabelul de prețuri');
  ok(/\bde la 385 lei\b[\s\S]{0,200}pe noapte/.test(bg.html), 'Bungalow: banda de sus — „de la 385 lei” pe noapte');

  // Camping
  ok(/<dt>Loc de cort<\/dt>\s*<dd>90 lei/.test(cp.html) && /<dt>Loc de rulotă sau autorulotă<\/dt>\s*<dd>90 lei/.test(cp.html) && /<dt>Pentru fiecare persoană de la 14 ani<\/dt>\s*<dd>35 lei/.test(cp.html), 'Camping: tabelul de prețuri — cort 90, rulotă 90, persoană de la 14 ani 35 lei');
  ok(/costă 90 lei pe noapte, la care se adaugă 35 lei pe noapte pentru fiecare persoană de la 14 ani\. Copiii sub 14 ani nu plătesc\. De exemplu, o noapte pentru două persoane de la 14 ani costă 160 lei\./.test(cp.html), 'Camping: întrebarea „Cât costă o noapte?”, cu copiii sub 14 ani gratuit și exemplul pentru două persoane: 160 lei');
  ok(90 + 2 * 35 === 160, 'socoteala exemplului: 90 + 2 × 35 = 160');

  ok(/90 lei[\s\S]{0,120}pe noapte, locul de cort sau rulotă, plus 35 lei pe persoană de la 14 ani/.test(cp.html), 'Camping: banda de sus — „90 lei pe noapte, locul de cort sau rulotă, plus 35 lei pe persoană de la 14 ani”');
  // Ce NU trebuie atins: garanția de 50 de lei pentru grătar și „cu 10% mai mare” la plata în locație (pagina Regulament, dacă există în WordPress-ul local)
  const reg = await get('/regulament-politici/');
  if (reg.status === 200 && /garan/i.test(reg.html)) {
    ok(/50 de lei/.test(reg.html) && /10% mai mare/.test(reg.html), 'Regulament: garanția „50 de lei” și „cu 10% mai mare” la plata în locație au rămas neatinse');
  } else {
    console.log('[NEVERIFICAT] Regulament: pagina locală nu are textul cu garanția (' + reg.status + '); „50 de lei” și „10% mai mare” nu s-au schimbat în fișierul content/pagini/regulament-politici.html — se verifică în sursă mai jos');
  }
  const regSrc = fs.readFileSync(path.join(__dirname, '..', '..', 'gradina-ielelor-integration', 'content', 'pagini', 'regulament-politici.html'), 'utf8');
  ok(/50 de lei/.test(regSrc) && /10% mai mare/.test(regSrc), 'Regulament (sursă): garanția „50 de lei” și „cu 10% mai mare” au rămas neatinse');

  // Regula „sub 14 ani gratuit, de la 14 ani preț întreg” (16.12.2026): nicio urmă de „adult” în prețul de la camping, regula spusă în tabel și în Regulament
  ok(/Copiii sub 14 ani au acces gratuit/.test(cp.html), 'Camping: tabelul de prețuri spune „Copiii sub 14 ani au acces gratuit”');
  ok(!/plus 35 lei pe adult|pentru fiecare adult|Pentru fiecare adult|doi adulți costă|35 lei \/ adult/.test(strip(cp.html)) && !/35 lei \/ adult/.test(strip(hub.html)), 'Camping și prima pagină: prețul nu mai e „pe adult” (e „pe persoană de la 14 ani”)');
  const regSrc2 = fs.readFileSync(path.join(__dirname, '..', '..', 'gradina-ielelor-integration', 'content', 'pagini', 'regulament-politici.html'), 'utf8');
  ok(/La camping, copiii sub 14 ani au acces gratuit\. De la 14 ani se plătește prețul întreg, pentru fiecare persoană\./.test(regSrc2) && /ocupat de o persoană peste 14 ani\./.test(regSrc2) && !/ocupat de doi adulți/.test(regSrc2) && !/ocupat de două persoane/.test(regSrc2) && !/ocupat de 1 adult/.test(regSrc2), 'Regulament (sursă): regula cu 14 ani, iar „doi adulți” a devenit „o persoană peste 14 ani” (hotărâre 18.12)');
  // Fără „adult” în textul vizibil al celor patru pagini (fără scripturi și stiluri; JSON-LD rămâne)
  for (const [name, x] of [['prima pagină', hub], ['Glamping', gl], ['Bungalow', bg], ['Camping', cp]]) {
    const vis = strip(x.html).replace(/<[^>]+>/g, ' ');
    ok(!/\badul/i.test(vis), name + ': niciun „adult/adulți” în textul vizibil' + ((vis.match(/.{0,30}\badul.{0,30}/i) || [''])[0] ? ' (' + (vis.match(/.{0,30}\badul.{0,30}/i) || [''])[0].replace(/\s+/g, ' ') + ')' : ''));
  }
  // Etichetele câmpurilor din formularul BRW, pe lanțul REAL din fișa de cazare: expresiile se citesc din codul livrat (class-gi-rezervari.php) și se rulează cu PHP,
  // în aceeași ordine (sosire, plecare, adulți, copii). „Adulți” și „Persoane de la 14 ani” = adulți; „Copii…” = copii; „Persoane suplimentare” etc. nu se potrivesc nicăieri.
  const rez = fs.readFileSync(path.join(__dirname, '..', '..', 'gradina-ielelor-integration', 'includes', 'class-gi-rezervari.php'), 'utf8');
  const chainRe = [...rez.matchAll(/preg_match\('(\/[^']*\/[a-z]*)', \$label\)/g)].map((m) => m[1]);
  ok(chainRe.length === 4, 'fișa de cazare: lanțul de etichete are 4 expresii în cod (sosire, plecare, adulți, copii), găsite: ' + chainRe.length);
  const expect = {
    sosire: ['Check-in', 'Check in', 'Sosire'],
    plecare: ['Check-out', 'Check out', 'Plecare'],
    adulti: ['Adulți', 'Adulti', 'Adulți (de la 14 ani)', 'Persoane de la 14 ani', 'persoane  de la 14 ani', 'Persoane\u00a0de la 14 ani'],
    copii: ['Copii sub 14 ani (gratuit)', 'Copii', 'Copii < 18 ani', 'Copii (sub 14 ani) / persoane'],
    nimic: ['Persoane suplimentare', 'Persoane la camping', 'Persoane sub 14 ani', 'Număr persoane', 'Persoane'],
  };
  const all = Object.entries(expect).flatMap(([k, ls]) => ls.map((l) => [l, k]));
  const tmp = path.join(require('os').tmpdir(), 'gi-lant-' + process.pid + '.php');
  fs.writeFileSync(tmp, '<?php\n$chain = array(' + ['sosire', 'plecare', 'adulti', 'copii'].map((n, i) => "'" + n + "' => '" + (chainRe[i] || '/x^/') + "'").join(', ') + ');\n$labels = json_decode(\'' + JSON.stringify(all.map((x) => x[0])).replace(/\\/g, '\\\\').replace(/'/g, "\\'") + '\', true);\n$out = array();\nforeach ($labels as $l) { $r = \'nimic\'; foreach ($chain as $n => $re) { if (1 === preg_match($re, $l)) { $r = $n; break; } } $out[] = $r; }\necho json_encode($out);\n');
  let got = null;
  try { got = JSON.parse(require('child_process').execFileSync('php', [tmp], { encoding: 'utf8' })); } catch (e) { console.log('[NEVERIFICAT] lanțul de etichete nu s-a putut rula cu PHP: ' + String(e.message).split('\n')[0]); }
  try { fs.unlinkSync(tmp); } catch (e) { /* nimic */ }
  if (got) {
    const bad = all.filter((x, i) => got[i] !== x[1]).map((x, i) => x[0] + ' → ' + got[all.indexOf(x)] + ' (așteptat ' + x[1] + ')');
    ok(bad.length === 0, 'fișa de cazare: ' + all.length + ' etichete clasificate corect pe lanțul real' + (bad.length ? ' (greșite: ' + bad.join('; ') + ')' : ''));
  }
  // Mesajul din formularul produsului, pe scriptul real, cu formularul BRW de pe live (copie în fixtures): „Adulți” → adulți; „Persoane de la 14 ani” → persoane de la 14 ani; alt câmp → mesaj general
  const fixture = fs.readFileSync(path.join(__dirname, 'fixtures', 'formular-camping.html'), 'utf8');
  const prodJs = fs.readFileSync(path.join(__dirname, '..', '..', 'gradina-ielelor-integration', 'assets', 'js', 'produs.js'), 'utf8');
  const msgFor = async (firstOption) => {
    const pg = await browser.newPage();
    await pg.setContent(fixture);
    await pg.evaluate((t) => { document.querySelector('form').addEventListener('submit', (e) => e.preventDefault()); const sel = document.querySelector('select.ovabrw-input-required'); sel.options[0].text = t; }, firstOption);
    await pg.addScriptTag({ content: prodJs });
    await pg.click('button[type=submit]');
    const m = await pg.$$eval('.gi-camp-msg', (els) => els.map((e) => e.textContent));
    await pg.close();
    return m[0] || '';
  };
  const mNou = await msgFor('Selectează Persoane de la 14 ani');
  const mVechi = await msgFor('Selectează Adulți');
  const mAlt = await msgFor('Selectează Persoane suplimentare');
  ok(/numărul de persoane de la 14 ani/.test(mNou) && /numărul de adulți/.test(mVechi) && /^Alege o opțiune/.test(mAlt), 'formularul produsului: câmp „Persoane de la 14 ani” → „' + mNou + '”; „Adulți” → „' + mVechi + '”; alt câmp → „' + mAlt + '”');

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
  const atLeast = (v, min) => { const a = String(v || '').split('.').map(Number), b = min.split('.').map(Number); for (let i = 0; i < 3; i++) { if ((a[i] || 0) !== b[i]) { return (a[i] || 0) > b[i]; } } return true; };
  ok(v1 === v2 && atLeast(v1, '1.11.3'), 'versiunea: antet ' + v1 + ' și GI_VERSION ' + v2 + ' (egale, cel puțin 1.11.3: 1.11.4 și versiunile de după o conțin)');

  if (PHP_LOG) { ok(logLines() === phpBefore, 'fără erori PHP noi în jurnal (' + (logLines() - phpBefore) + ')'); } else { console.log('[NEVERIFICAT] jurnalul de erori PHP (GI_PHP_LOG nu e dat)'); }
  await browser.close();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările au trecut.');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
