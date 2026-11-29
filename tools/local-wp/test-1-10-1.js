// Test pentru versiunea 1.10.1, pe WordPress local pornit pe 127.0.0.1:9400/9401 (vezi tools/local-wp/README.md). NUMAI LOCAL: se autentifică cu admin/password,
// schimbă nivelul „Pagini ușoare” și fereastra calendarului de căutare (la sfârșit le pune pe valorile implicite).
// Are nevoie de: mu-plugin-urile din tools/local-wp/mu-plugins (gi-test-1-10-0.php, gi-test-1-10-1.php și gi-test-1-10-1-datepicker.js, toate trei în wp-content/mu-plugins).
// Variabile opționale: GI_BASE, GI_PHP_LOG, GI_SHOTS.
// Verifică:
//  - calendarul de căutare (prima pagină și paginile cu [gradina_ielelor_booking]): limitele BRW se strâng la fereastra din Setări, startDate = prima zi, limitele BRW nu se lărgesc,
//    fără fereastră sau cu sezonul trecut nu se schimbă nimic, alte pagini neatinse; setări: valori implicite, salvare, date greșite, fereastră întoarsă, salvare parțială;
//  - pagini ușoare după șablon: Glamping (are cod scurt BRW în textul vechi) nu mai ține fișierele BRW; pagina simplă cu [ovabrw_search] și prima pagină (nivelul 2) le țin;
//    scripturile din nucleu rămase degeaba dispar pe paginile fără formular și rămân pe cele cu formular; dependența unui script păstrat readuce jquery-ui-core;
//  - (opțional, dacă există fișierele REALE ale BRW în mu-plugins/gi-real-brw/) calendarul adevărat: se deschide la mai 2027, iarna e blocată, octombrie blocat;
//  - fără erori PHP.
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = process.env.GI_BASE || 'http://127.0.0.1:9400';
if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) {
  console.error('Refuz să rulez pe ' + BASE + ': testul e numai pentru WordPress-ul local.');
  process.exit(2);
}
const PHP_LOG = process.env.GI_PHP_LOG || '';
const SHOTS = process.env.GI_SHOTS || '';
if (SHOTS) { fs.mkdirSync(SHOTS, { recursive: true }); }
let failures = 0;
function ok(condition, text) { console.log((condition ? '[OK]     ' : '[EROARE] ') + text); if (!condition) { failures++; } }
const logLines = () => { try { return PHP_LOG ? fs.readFileSync(PHP_LOG, 'utf8').split('\n').filter(Boolean).length : 0; } catch (e) { return 0; } };

const BRW = ['ovabrw-frontend', 'ova-timepicker', 'ova-calendar'];
const CORE_EXTRA = ['jquery-ui-core', 'jquery-ui-widget', 'jquery-ui-mouse', 'jquery-ui-menu', 'jquery-ui-autocomplete', 'jquery-ui-slider', 'jquery-ui-datepicker', 'masonry', 'imagesloaded', 'wp-a11y'];
const REAL_DIR_OK = (() => { try { return ['easepick.min.js', 'ova-brw-frontend.min.js', 'extra-live.js'].every((f) => fs.existsSync(process.env.GI_REAL_DIR + '/' + f)); } catch (e) { return false; } })();

(async () => {
  const phpBefore = logLines();
  const browser = await chromium.launch();
  const adminCtx = await browser.newContext();
  const ap = await adminCtx.newPage();
  await ap.goto(BASE + '/wp-login.php', { waitUntil: 'domcontentloaded' });
  await ap.fill('#user_login', 'admin');
  await ap.fill('#user_pass', 'password');
  await ap.click('#wp-submit');
  await ap.waitForURL(/wp-admin/);
  const j = async (u) => (await ap.request.get(BASE + u)).json();
  const setLevel = async (n) => (await j('/?gi_test=c1100_nivel&n=' + n)).nivel;
  const cfg = (from, to) => j('/?gi_test=c1101_cfg&from=' + encodeURIComponent(from) + '&to=' + encodeURIComponent(to));
  const pagini = await j('/?gi_test=c1101_pagini');
  await j('/?gi_test=c1100_pagini');
  const vctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const get = async (url) => (await vctx.request.get(url.startsWith('http') ? url : BASE + url)).text();
  const ids = (html, kind) => {
    const set = new Set();
    const re = kind === 'css' ? /<link[^>]+id=['"]([^'"]+)-css['"]/gi : /<script[^>]+id=['"]([^'"]+)-js['"]/gi;
    let m; while ((m = re.exec(html))) { set.add(m[1]); }
    return set;
  };
  const has = (html, name) => ids(html, 'css').has(name) || ids(html, 'js').has(name);
  const lock = (html) => { const m = html.match(/"LockPlugin":\{"minDate":"([^"]*)","maxDate":"([^"]*)"/); return m ? { min: m[1], max: m[2] } : null; };
  const startDate = (html) => { const m = html.match(/"startDate":"([^"]*)"/); return m ? m[1] : null; };

  // ---------- valori implicite ----------
  await j('/?gi_test=c1101_cfg&n=reset');
  const d0 = await j('/?gi_test=c1101_cfg');
  ok(d0.from === '01-05-2027' && d0.to === '30-09-2027', 'implicit: calendarul de căutare 01-05-2027 → 30-09-2027 (' + d0.from + ' → ' + d0.to + ', azi ' + d0.azi + ')');
  await setLevel(0);

  // ---------- calendarul de căutare ----------
  const hubBase = await get('/');
  const l0 = lock(hubBase);
  ok(l0 && l0.min === '01-05-2027' && l0.max === '30-09-2027', 'prima pagină: limitele calendarului sunt 01-05-2027 și 30-09-2027 (' + JSON.stringify(l0) + ')');
  ok(startDate(hubBase) === '01-05-2027', 'prima pagină: calendarul se deschide la prima zi (startDate 01-05-2027)');
  ok((hubBase.match(/"LockPlugin":\{/g) || []).length === 1 && (hubBase.match(/var datePickerOptions/g) || []).length === 1, 'prima pagină: un singur bloc de setări al calendarului, întreg');
  const cautare = await get(pagini.cautare);
  ok((lock(cautare) || {}).min === '01-05-2027', 'pagina cu [gradina_ielelor_booking]: aceleași limite');
  const simpla = await get(pagini.simpla);
  const ls = lock(simpla);
  ok(ls && ls.min === '29-11-2026' && ls.max === '31-12-2027' && startDate(simpla) === '', 'pagină simplă (fără formular de căutare): setările BRW neatinse (' + JSON.stringify(ls) + ')');
  const glamping0 = await get('/glamping/');
  const lg = lock(glamping0);
  ok(!lg || (lg.min === '29-11-2026' && startDate(glamping0) === ''), 'pagina Glamping: setările calendarului (dacă apar) neatinse');

  await cfg('', '');
  const hubOff = await get('/');
  ok(lock(hubOff).min === '29-11-2026' && lock(hubOff).max === '31-12-2027' && startDate(hubOff) === '', 'câmpuri goale: nicio limită, setările BRW neatinse');
  await cfg('01-05-2027', '');
  const hubFrom = await get('/');
  ok(lock(hubFrom).min === '01-05-2027' && lock(hubFrom).max === '31-12-2027', 'numai prima zi: se strânge doar începutul (' + JSON.stringify(lock(hubFrom)) + ')');
  await cfg('', '30-09-2027');
  const hubTo = await get('/');
  ok(lock(hubTo).min === '29-11-2026' && lock(hubTo).max === '30-09-2027' && startDate(hubTo) === '', 'numai ultima zi: se strânge doar sfârșitul, calendarul rămâne la luna de azi');
  await cfg('01-05-2021', '30-09-2021');
  const hubPast = await get('/');
  ok(lock(hubPast).min === '29-11-2026' && lock(hubPast).max === '31-12-2027' && startDate(hubPast) === '', 'sezon trecut: calendarul revine la normal, singur');
  await cfg('01-05-2021', '30-09-2027');
  const hubIn = await get('/');
  ok(lock(hubIn).min === '29-11-2026' && lock(hubIn).max === '30-09-2027' && startDate(hubIn) === '', 'în sezon (prima zi trecută): începutul rămâne cel de azi al BRW, se strânge sfârșitul, fără startDate');
  await cfg('01-12-2027', '01-03-2027');
  const hubFlip = await get('/');
  ok(lock(hubFlip).min === '29-11-2026' && lock(hubFlip).max === '31-12-2027', 'fereastră întoarsă (setată direct în baza de date): nu se aplică');
  await cfg('01-05-2027', '30-09-2027');

  // ---------- setări ----------
  const SET = BASE + '/wp-admin/options-general.php?page=gi-integration';
  await ap.goto(SET, { waitUntil: 'domcontentloaded' });
  const fFrom = ap.locator('#gi-booking-from');
  const fTo = ap.locator('#gi-booking-to');
  ok((await fFrom.count()) === 1 && (await fTo.count()) === 1, 'Setări: rândul „Calendarul de căutare” are cele două câmpuri');
  ok((await fFrom.inputValue()) === '01-05-2027' && (await fTo.inputValue()) === '30-09-2027', 'Setări: valorile salvate se văd în câmpuri');
  const save = async () => { await Promise.all([ap.waitForURL(/settings-updated|page=gi-integration/), ap.click('#submit')]); await ap.goto(SET, { waitUntil: 'domcontentloaded' }); };
  await fFrom.fill('1.6.2027'); await fTo.fill('15/09/2027'); await save();
  const sv = await j('/?gi_test=c1101_cfg');
  ok(sv.from === '01-06-2027' && sv.to === '15-09-2027', 'salvare: datele scrise liber se păstrează ca zz-ll-aaaa (' + sv.from + ' → ' + sv.to + ')');
  await ap.locator('#gi-booking-from').fill('32-13-2027'); await save();
  const bad = await j('/?gi_test=c1101_cfg');
  ok(bad.from === '', 'salvare: o dată care nu există se salvează goală (nu strică pagina)');
  await ap.locator('#gi-booking-from').fill('01-05-2027'); await ap.locator('#gi-booking-to').fill('01-03-2027'); await save();
  const flip = await j('/?gi_test=c1101_cfg');
  ok(flip.from === '' && flip.to === '', 'salvare: ultima zi înaintea primei → fereastra se golește');
  await ap.locator('#gi-booking-from').fill('01-05-2027'); await ap.locator('#gi-booking-to').fill('30-09-2027'); await save();
  const back = await j('/?gi_test=c1101_cfg');
  ok(back.from === '01-05-2027' && back.to === '30-09-2027', 'salvare: valorile bune revin');
  // salvare parțială (alt formular care nu trimite câmpurile): nu se pierd
  const nonce = await ap.locator('form[action="options.php"] input[name="_wpnonce"]').first().inputValue();
  const r = await ap.request.post(BASE + '/wp-admin/options.php', { form: { option_page: 'gi_integration_group', action: 'update', _wpnonce: nonce, 'gi_integration_options[light_pages]': '0' } });
  const part = await j('/?gi_test=c1101_cfg');
  ok(part.from === '01-05-2027' && part.to === '30-09-2027', 'salvare parțială (fără câmpurile calendarului): datele se păstrează (' + r.status() + ')');

  // ---------- pagini ușoare după șablon ----------
  await j('/?gi_test=c1101_glamping&mode=cod');
  const g0 = await get('/glamping/');
  ok(BRW.every((n) => has(g0, n)) && CORE_EXTRA.filter((n) => ids(g0, 'js').has(n)).length >= 5, 'nivel 0, Glamping cu cod scurt BRW în text: se încarcă tot, ca înainte (BRW și scripturile din nucleu)');
  await setLevel(1);
  const g1 = await get('/glamping/');
  ok(BRW.every((n) => !has(g1, n)), 'nivel 1, Glamping cu cod scurt BRW în textul vechi: fișierele BRW NU se mai încarcă (șablonul nu afișează textul)');
  ok(!has(g1, 'bootstrap') && !has(g1, 'elementor-frontend') && has(g1, 'control-alt-modul'), 'nivel 1, Glamping: tema veche și Elementor dispar, fișierul altui modul rămâne');
  const leftover = CORE_EXTRA.filter((n) => ids(g1, 'js').has(n));
  ok(leftover.every((n) => n === 'jquery-ui-core' || n === 'jquery-ui-widget' || n === 'jquery-ui-mouse'), 'nivel 1, Glamping: scripturile din nucleu rămase degeaba dispar (rămân doar cele cerute de un script păstrat: ' + (leftover.join(', ') || 'niciunul') + ')');
  ok(has(g1, 'jquery-ui-core'), 'nivel 1, Glamping: „control-needs-ui” cere jquery-ui-core, iar WordPress îl readuce ca dependență');
  ok(has(g1, 'gi-one-page') || /assets\/css\/site\.css/.test(g1), 'nivel 1, Glamping: CSS-ul nostru rămâne');
  const s1 = await get(pagini.simpla);
  ok(CORE_EXTRA.filter((n) => ids(s1, 'js').has(n) && n !== 'jquery-ui-core' && n !== 'jquery-ui-widget' && n !== 'jquery-ui-mouse').length === 0, 'nivel 1, pagina simplă fără formular: fără scripturile din nucleu rămase degeaba');
  const c1 = await get(pagini.cautare);
  ok(BRW.every((n) => has(c1, n)) && ['jquery-ui-autocomplete', 'masonry', 'imagesloaded'].every((n) => ids(c1, 'js').has(n)), 'nivel 1, pagina cu [gradina_ielelor_booking]: BRW și scripturile din nucleu rămân');
  const bq = await get((await j('/?gi_test=c1100_pagini')).brw.replace(BASE, ''));
  ok(BRW.every((n) => has(bq, n)), 'nivel 1, pagina simplă cu [ovabrw_search] în text: BRW rămâne (șablonul afișează textul)');
  const hub1 = await get('/');
  ok(BRW.every((n) => has(hub1, n)) && has(hub1, 'bootstrap'), 'nivel 1, prima pagină: neatinsă');
  await setLevel(2);
  const hub2 = await get('/');
  ok(BRW.every((n) => has(hub2, n)) && !has(hub2, 'bootstrap') && !has(hub2, 'elementor-frontend') && ['jquery-ui-autocomplete', 'masonry'].every((n) => ids(hub2, 'js').has(n)), 'nivel 2, prima pagină: BRW și scripturile lui rămân, tema veche și Elementor dispar');
  ok((lock(hub2) || {}).min === '01-05-2027', 'nivel 2, prima pagină: și calendarul de căutare e limitat la sezon');
  const g2 = await get('/glamping/');
  ok(BRW.every((n) => !has(g2, n)), 'nivel 2, Glamping: fără BRW');

  // ---------- cu browserul: pagina Glamping întreagă, fără erori JS ----------
  await setLevel(1);
  for (const [name, vp] of [['calculator', { width: 1280, height: 900 }], ['telefon', { width: 390, height: 844 }]]) {
    const ctx = await browser.newContext({ viewport: vp, isMobile: name === 'telefon', hasTouch: name === 'telefon' });
    const p = await ctx.newPage();
    const errs = [];
    p.on('pageerror', (e) => errs.push(e.message));
    await p.goto(BASE + '/glamping/', { waitUntil: 'load' });
    await p.waitForTimeout(800);
    const hs = await p.evaluate(() => document.documentElement.scrollWidth > window.innerWidth + 1);
    ok(errs.length === 0 && !hs, 'Glamping pe ' + name + ': fără erori JavaScript' + (errs.length ? ' (' + errs[0] + ')' : '') + ', fără derulare pe orizontală');
    if (SHOTS) { await p.screenshot({ path: SHOTS + '/glamping-' + name + '.png' }); }
    await ctx.close();
  }

  // ---------- calendarul REAL (opțional) ----------
  if (REAL_DIR_OK) {
    await j('/?gi_test=c1101_cfg&from=01-05-2027&to=30-09-2027');
    await setLevel(0);
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const p = await ctx.newPage();
    const errs = [];
    p.on('pageerror', (e) => errs.push(e.message));
    // fișierele de probă (tema veche, Elementor...) nu există și fiecare 404 ar rula WordPress întreg: le oprim; la fel adresele de pe live (stilurile calendarului)
    await p.route('**/*', (route) => { const u = route.request().url(); return (!u.startsWith(BASE + '/') || /\/wp-content\/(themes\/giw|plugins\/(elementor|elementor-pro|hoteller-elementor|advanced-coupons-for-woocommerce-free|s4p_ova-brw20|alt-modul|duracelltomi-google-tag-manager)\/|uploads\/)/.test(u)) ? route.abort() : route.continue(); });
    await p.goto(BASE + '/?gi_real=1', { waitUntil: 'domcontentloaded' });
    await p.waitForTimeout(3500); // stilurile calendarului se cer de pe live (adresele din setările BRW): nu așteptăm „load”
    const pt = await p.evaluate(() => { const i = document.querySelector('input[name="pickup_date"]'); i.scrollIntoView({ block: 'center' }); const r = i.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; });
    await p.waitForTimeout(400); await p.mouse.click(pt.x, pt.y); await p.waitForTimeout(1500);
    const view = () => p.evaluate(() => { const w = [...document.querySelectorAll('.easepick-wrapper')].find((x) => x.shadowRoot && x.shadowRoot.querySelector('.easepick-container.show')); if (!w) { return null; } const sr = w.shadowRoot;
      const days = [...sr.querySelectorAll('.day')].filter((d) => d.dataset.time);
      const bad = (d) => /(locked|not-available|disabled-day|booked-day)/.test(d.className);
      return { luni: [...sr.querySelectorAll('select')].filter((s) => s.options.length === 12).map((s) => s.options[s.selectedIndex].text), libere: days.filter((d) => !bad(d)).map((d) => new Date(+d.dataset.time).toISOString().slice(0, 10)), n: days.length }; });
    const v = await view();
    ok(v && v.luni[0] === 'mai', 'calendarul REAL se deschide la mai 2027, nu la luna de azi (' + (v ? v.luni.join(', ') : 'nu s-a deschis') + ')');
    ok(v && v.libere[0] === '2027-05-01' && v.libere.every((d) => d >= '2027-05-01' && d <= '2027-09-30'), 'calendarul REAL: prima zi liberă e 1 mai 2027 și nicio zi liberă în afara sezonului');
    if (SHOTS) { await p.screenshot({ path: SHOTS + '/calendar-real-sezon.png' }); }
    // octombrie 2027: blocat; aprilie 2027: blocat
    const go = async (y, m) => p.evaluate(async ([y, m]) => { const w = [...document.querySelectorAll('.easepick-wrapper')].find((x) => x.shadowRoot && x.shadowRoot.querySelector('.easepick-container.show')); const sr = w.shadowRoot;
      const ys = [...sr.querySelectorAll('select')].find((s) => [...s.options].some((o) => o.value === String(y))); if (ys.value !== String(y)) { ys.value = String(y); ys.dispatchEvent(new Event('change', { bubbles: true })); await new Promise((r) => setTimeout(r, 350)); }
      const ms = [...sr.querySelectorAll('select')].find((s) => s.options.length === 12); ms.selectedIndex = m; ms.dispatchEvent(new Event('change', { bubbles: true })); await new Promise((r) => setTimeout(r, 450)); }, [y, m]);
    await go(2027, 9); const oct = await view();
    ok(oct && oct.libere.filter((d) => d.startsWith('2027-10')).length === 0, 'calendarul REAL: octombrie 2027 e blocat întreg');
    await go(2027, 3); const apr = await view();
    ok(apr && apr.libere.filter((d) => d.startsWith('2027-04')).length === 0, 'calendarul REAL: aprilie 2027 e blocat întreg');
    await go(2027, 8); const sep = await view();
    ok(sep && sep.libere.filter((d) => d.startsWith('2027-09')).length === 30, 'calendarul REAL: septembrie 2027 e liber (30 de zile)');
    ok(errs.filter((e) => !/ttq|fbq|gtag|google/i.test(e)).length === 0, 'calendarul REAL: fără erori JavaScript' + (errs.length ? ' (' + errs[0] + ')' : ''));
    // fără limitele noastre: calendarul real se deschide la luna de azi
    await j('/?gi_test=c1101_cfg&from=&to=');
    await p.goto(BASE + '/?gi_real=1', { waitUntil: 'domcontentloaded' });
    await p.waitForTimeout(3500); // stilurile calendarului se cer de pe live (adresele din setările BRW): nu așteptăm „load”
    const pt2 = await p.evaluate(() => { const i = document.querySelector('input[name="pickup_date"]'); i.scrollIntoView({ block: 'center' }); const r = i.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; });
    await p.waitForTimeout(400); await p.mouse.click(pt2.x, pt2.y); await p.waitForTimeout(1500);
    const v2 = await view();
    ok(v2 && v2.luni[0] !== 'mai', 'calendarul REAL, fără limitele noastre: se deschide cum făcea BRW (luna de azi: ' + (v2 ? v2.luni.join(', ') : '?') + ')');
    await ctx.close();
  } else {
    console.log('[omis]   calendarul REAL (fișierele BRW de pe live nu sunt în mu-plugins/gi-real-brw/; setează și GI_REAL_DIR)');
  }

  // ---------- la sfârșit: valorile implicite ----------
  await j('/?gi_test=c1101_glamping&mode=reset');
  await j('/?gi_test=c1101_cfg&n=reset');
  await j('/?gi_test=c1100_nivel&n=reset');
  const fin = await j('/?gi_test=c1101_cfg');
  ok(fin.from === '01-05-2027' && fin.to === '30-09-2027', 'la sfârșit: valorile implicite ale calendarului');
  const phpNow = logLines();
  ok(phpNow === phpBefore, 'erori PHP: ' + (phpNow - phpBefore) + ' linii noi în jurnal');
  await browser.close();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările au trecut.');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
