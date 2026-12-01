// Test pentru versiunea 1.10.1, pe WordPress local pornit pe 127.0.0.1:9400/9401 (vezi tools/local-wp/README.md). NUMAI LOCAL: se autentifică cu admin/password,
// schimbă nivelul „Pagini ușoare” și fereastra calendarului de căutare (la sfârșit le pune pe valorile implicite).
// Are nevoie de: mu-plugin-urile din tools/local-wp/mu-plugins (gi-test-1-10-0.php, gi-test-1-10-1.php și gi-test-1-10-1-datepicker.js, toate trei în wp-content/mu-plugins).
// Variabile opționale: GI_BASE, GI_PHP_LOG, GI_SHOTS, GI_REAL_DIR (folderul cu fișierele REALE ale BRW descărcate de pe live: easepick.min.js, ova-brw-frontend.min.js, extra-live.js și, opțional, easepick.min.css;
// în mu-plugins/gi-real-brw/ pe serverul local; nu se publică în depozit).
// Testul nu depinde de ziua în care rulează: ferestrele de probă se calculează față de „azi” al serverului local, iar „minDate/maxDate” ale BRW de probă urmează și ele ziua de azi.
// Verifică:
//  - calendarul de căutare (prima pagină și paginile cu [gradina_ielelor_booking]): limitele BRW se strâng la fereastra din Setări, startDate = prima zi, limitele BRW nu se lărgesc,
//    fără fereastră sau cu sezonul trecut nu se schimbă nimic, alte pagini neatinse; setări: valori implicite, salvare, date greșite sau fereastră întoarsă (rămân valorile de dinainte), salvare parțială;
//  - pagini ușoare după șablon: Glamping (are cod scurt BRW în textul vechi) nu mai ține fișierele BRW; pagina simplă cu [ovabrw_search] și prima pagină (nivelul 2) le țin;
//    scripturile din nucleu rămase degeaba dispar pe paginile fără formular și rămân pe cele cu formular sau cu coduri scurte în text; dependența unui script păstrat readuce jquery-ui-core;
//  - (opțional, cu fișierele REALE ale BRW) calendarul adevărat: se deschide la prima lună a ferestrei, zilele din afara ei sunt blocate, câmpul de dată rămâne gol;
//  - cookie-uri (1.11.0) împreună cu paginile ușoare: scripturile de atribuire WooCommerce ies din pagină și pornesc numai după „Accept toate”, nu și după „Refuz”;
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
let skipped = 0;
function ok(condition, text) { console.log((condition ? '[OK]     ' : '[EROARE] ') + text); if (!condition) { failures++; } }
const logLines = () => { try { return PHP_LOG ? fs.readFileSync(PHP_LOG, 'utf8').split('\n').filter(Boolean).length : 0; } catch (e) { return 0; } };

const BRW = ['ovabrw-frontend', 'ova-timepicker', 'ova-calendar'];
const CORE_EXTRA = ['jquery-ui-core', 'jquery-ui-widget', 'jquery-ui-mouse', 'jquery-ui-position', 'jquery-ui-menu', 'jquery-ui-autocomplete', 'jquery-ui-slider', 'jquery-ui-datepicker', 'jquery-touch-punch', 'masonry', 'imagesloaded', 'wp-a11y'];
const REAL_DIR_OK = (() => { try { return ['easepick.min.js', 'ova-brw-frontend.min.js', 'extra-live.js'].every((f) => fs.existsSync(process.env.GI_REAL_DIR + '/' + f)); } catch (e) { return false; } })();

// date zz-ll-aaaa
const D = (s) => { const [d, m, y] = s.split('-').map(Number); return new Date(Date.UTC(y, m - 1, d)); };
const F = (dt) => String(dt.getUTCDate()).padStart(2, '0') + '-' + String(dt.getUTCMonth() + 1).padStart(2, '0') + '-' + dt.getUTCFullYear();
const plus = (s, n) => { const dt = D(s); dt.setUTCDate(dt.getUTCDate() + n); return F(dt); };
const ISO = (s) => D(s).toISOString().slice(0, 10);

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
  await j('/?gi_test=c1101_cfg&n=reset&extra=1'); // pornește fișierele de probă ale testului (scoase la sfârșit)
  await j('/?gi_test=c1100_nivel&n=&extra=1'); // și fișierele de probă ale testului 1.10.0 (tema veche, Elementor, BRW...)
  const d0 = await j('/?gi_test=c1101_cfg');
  ok(d0.from === '01-05-2027' && d0.to === '30-09-2027', 'implicit: calendarul de căutare 01-05-2027 → 30-09-2027 (' + d0.from + ' → ' + d0.to + ')');
  await setLevel(0);
  const AZI = d0.azi; const MAXB = d0.max; // limitele BRW de probă: azi și peste ~13 luni
  const FROM = plus(AZI, 30); const TO = plus(AZI, 200);
  await cfg(FROM, TO);

  // ---------- calendarul de căutare ----------
  const hubBase = await get('/');
  const l0 = lock(hubBase);
  ok(l0 && l0.min === FROM && l0.max === TO, 'prima pagină: limitele calendarului sunt ' + FROM + ' și ' + TO + ' (' + JSON.stringify(l0) + ')');
  ok(startDate(hubBase) === FROM, 'prima pagină: calendarul se deschide la prima zi (startDate ' + FROM + ')');
  ok((hubBase.match(/"LockPlugin":\{/g) || []).length === 1 && (hubBase.match(/var datePickerOptions/g) || []).length === 1, 'prima pagină: un singur bloc de setări al calendarului, întreg');
  const cautare = await get(pagini.cautare);
  ok((lock(cautare) || {}).min === FROM, 'pagina cu [gradina_ielelor_booking]: aceleași limite');
  const simpla = await get(pagini.simpla);
  const ls = lock(simpla);
  ok(ls && ls.min === AZI && ls.max === MAXB && startDate(simpla) === '', 'pagină simplă (fără formular de căutare): setările BRW neatinse (' + JSON.stringify(ls) + ')');
  const glamping0 = await get('/glamping/');
  const lg = lock(glamping0);
  ok(lg && lg.min === AZI && lg.max === MAXB && startDate(glamping0) === '', 'pagina Glamping: setările calendarului BRW neatinse (' + JSON.stringify(lg) + ')');

  await cfg('', '');
  const hubOff = await get('/');
  ok(lock(hubOff).min === AZI && lock(hubOff).max === MAXB && startDate(hubOff) === '', 'câmpuri goale: nicio limită, setările BRW neatinse');
  await cfg(FROM, '');
  const hubFrom = await get('/');
  ok(lock(hubFrom).min === FROM && lock(hubFrom).max === MAXB, 'numai prima zi: se strânge doar începutul (' + JSON.stringify(lock(hubFrom)) + ')');
  await cfg('', TO);
  const hubTo = await get('/');
  ok(lock(hubTo).min === AZI && lock(hubTo).max === TO && startDate(hubTo) === '', 'numai ultima zi: se strânge doar sfârșitul, calendarul rămâne la luna de azi');
  await cfg('01-05-2021', '30-09-2021');
  const hubPast = await get('/');
  ok(lock(hubPast).min === AZI && lock(hubPast).max === MAXB && startDate(hubPast) === '', 'sezon trecut: calendarul revine la normal, singur');
  await cfg('01-05-2021', TO);
  const hubIn = await get('/');
  ok(lock(hubIn).min === AZI && lock(hubIn).max === TO && startDate(hubIn) === '', 'în sezon (prima zi trecută): începutul rămâne cel de azi al BRW, se strânge sfârșitul, fără startDate');
  await cfg(TO, FROM);
  const hubFlip = await get('/');
  ok(lock(hubFlip).min === AZI && lock(hubFlip).max === MAXB, 'fereastră întoarsă (pusă direct în baza de date): nu se aplică');
  await cfg(plus(MAXB, 40), plus(MAXB, 200));
  const hubAfter = await get('/');
  ok(lock(hubAfter).min === AZI && lock(hubAfter).max === MAXB && startDate(hubAfter) === '', 'fereastră după limita BRW (trecerea în anul următor): calendarul nu se golește, rămâne cum îl dă BRW');
  await cfg(FROM, TO);

  // ---------- setări ----------
  const SET = BASE + '/wp-admin/options-general.php?page=gi-integration';
  await ap.goto(SET, { waitUntil: 'domcontentloaded' });
  const fFrom = ap.locator('#gi-booking-from');
  const fTo = ap.locator('#gi-booking-to');
  ok((await fFrom.count()) === 1 && (await fTo.count()) === 1, 'Setări: rândul „Calendarul de căutare” are cele două câmpuri');
  ok((await fFrom.inputValue()) === FROM && (await fTo.inputValue()) === TO, 'Setări: valorile salvate se văd în câmpuri');
  const save = async () => { await Promise.all([ap.waitForURL(/settings-updated|page=gi-integration/), ap.click('#submit')]); await ap.goto(SET, { waitUntil: 'domcontentloaded' }); };
  await fFrom.fill('1.6.2027'); await fTo.fill('15/09/2027'); await save();
  const sv = await j('/?gi_test=c1101_cfg');
  ok(sv.from === '01-06-2027' && sv.to === '15-09-2027', 'salvare: datele scrise liber se păstrează ca zz-ll-aaaa (' + sv.from + ' → ' + sv.to + ')');
  await ap.locator('#gi-booking-from').fill('32-13-2027'); await save();
  const bad = await j('/?gi_test=c1101_cfg');
  ok(bad.from === '01-06-2027' && bad.to === '15-09-2027', 'salvare: o dată care nu există NU schimbă nimic, rămân valorile de dinainte (' + bad.from + ' → ' + bad.to + ')');
  await ap.locator('#gi-booking-from').fill('01-12-2027'); await ap.locator('#gi-booking-to').fill('01-03-2027'); await save();
  const flip = await j('/?gi_test=c1101_cfg');
  ok(flip.from === '01-06-2027' && flip.to === '15-09-2027', 'salvare: ultima zi înaintea primei → rămân valorile de dinainte (nu se pierde limita)');
  await ap.locator('#gi-booking-from').fill('01-05-2027'); await ap.locator('#gi-booking-to').fill('abc'); await save();
  const half = await j('/?gi_test=c1101_cfg');
  ok(half.from === '01-06-2027' && half.to === '15-09-2027', 'salvare: o dată bună și una greșită → nu se salvează niciuna (rămân cele de dinainte)');
  await ap.locator('#gi-booking-from').fill('01-05-2027'); await ap.locator('#gi-booking-to').fill('30-09-2027'); await save();
  const back = await j('/?gi_test=c1101_cfg');
  ok(back.from === '01-05-2027' && back.to === '30-09-2027', 'salvare: valorile bune se salvează');
  await ap.locator('#gi-booking-from').fill(''); await ap.locator('#gi-booking-to').fill(''); await save();
  const empty = await j('/?gi_test=c1101_cfg');
  ok(empty.from === '' && empty.to === '', 'salvare: câmpuri golite de tot = fără limită (alegerea proprietarei)');
  await cfg(FROM, TO);
  // salvare parțială (alt formular care nu trimite câmpurile): nu se pierd
  await ap.goto(SET, { waitUntil: 'domcontentloaded' });
  const nonce = await ap.locator('form[action="options.php"] input[name="_wpnonce"]').first().inputValue();
  const r = await ap.request.post(BASE + '/wp-admin/options.php', { form: { option_page: 'gi_integration_group', action: 'update', _wpnonce: nonce, 'gi_integration_options[light_pages]': '0' } });
  const part = await j('/?gi_test=c1101_cfg');
  ok(part.from === FROM && part.to === TO, 'salvare parțială (fără câmpurile calendarului): datele se păstrează (' + r.status() + ')');
  const ck = await j('/?gi_test=c190_optiuni');
  ok(ck.consent_enabled === 1 && ck.gtm_id === 'GTM-5XNZX5QT', 'salvare parțială (fără rândul „Cookie-uri”): bannerul rămâne pornit și codul Tag Manager se păstrează (' + JSON.stringify({ b: ck.consent_enabled, g: ck.gtm_id }) + ')');
  const r2 = await ap.request.post(BASE + '/wp-admin/options.php', { form: { option_page: 'gi_integration_group', action: 'update', _wpnonce: nonce, 'gi_integration_options[booking_from][]': 'x', 'gi_integration_options[light_pages]': '0' } });
  const arr = await j('/?gi_test=c1101_cfg');
  ok(arr.from === FROM && arr.to === TO, 'salvare cu un câmp trimis ca listă: fără eroare, datele se păstrează (' + r2.status() + ')');

  // ---------- pagini ușoare după șablon ----------
  await j('/?gi_test=c1101_glamping&mode=cod');
  const g0 = await get('/glamping/');
  ok(BRW.every((n) => has(g0, n)) && CORE_EXTRA.filter((n) => ids(g0, 'js').has(n)).length >= 5, 'nivel 0, Glamping cu cod scurt BRW în text: se încarcă tot, ca înainte (BRW și scripturile din nucleu)');
  await setLevel(1);
  const g1 = await get('/glamping/');
  ok(BRW.every((n) => !has(g1, n)), 'nivel 1, Glamping cu cod scurt BRW în textul vechi: fișierele BRW NU se mai încarcă (șablonul nu afișează textul)');
  ok(!has(g1, 'bootstrap') && !has(g1, 'elementor-frontend') && has(g1, 'control-alt-modul'), 'nivel 1, Glamping: tema veche și Elementor dispar, fișierul altui modul rămâne');
  const leftover = CORE_EXTRA.filter((n) => ids(g1, 'js').has(n));
  ok(leftover.length === 1 && leftover[0] === 'jquery-ui-core', 'nivel 1, Glamping: din scripturile din nucleu rămâne exact jquery-ui-core, cerut de un script păstrat (' + (leftover.join(', ') || 'niciunul') + ')');
  ok(/assets\/css\/site\.css/.test(g1), 'nivel 1, Glamping: CSS-ul nostru rămâne');
  const s1 = await get(pagini.simpla);
  ok(CORE_EXTRA.filter((n) => ids(s1, 'js').has(n)).join(',') === 'jquery-ui-core', 'nivel 1, pagina simplă fără coduri scurte: fără scripturile din nucleu rămase degeaba (rămâne doar jquery-ui-core, cerut)');
  const c1 = await get(pagini.cautare);
  ok(BRW.every((n) => has(c1, n)) && ['jquery-ui-autocomplete', 'masonry', 'imagesloaded'].every((n) => ids(c1, 'js').has(n)), 'nivel 1, pagina cu [gradina_ielelor_booking]: BRW și scripturile din nucleu rămân');
  const bq = await get((await j('/?gi_test=c1100_pagini')).brw.replace(BASE, ''));
  ok(BRW.every((n) => has(bq, n)) && ids(bq, 'js').has('jquery-ui-autocomplete'), 'nivel 1, pagina simplă cu [ovabrw_search] în text: BRW și scripturile din nucleu rămân (șablonul afișează textul)');
  const hub1 = await get('/');
  ok(BRW.every((n) => has(hub1, n)) && has(hub1, 'bootstrap'), 'nivel 1, prima pagină: neatinsă');
  await setLevel(2);
  const hub2 = await get('/');
  ok(BRW.every((n) => has(hub2, n)) && !has(hub2, 'bootstrap') && !has(hub2, 'elementor-frontend') && ['jquery-ui-autocomplete', 'masonry'].every((n) => ids(hub2, 'js').has(n)), 'nivel 2, prima pagină: BRW și scripturile lui rămân, tema veche și Elementor dispar');
  ok((lock(hub2) || {}).min === FROM, 'nivel 2, prima pagină: și calendarul de căutare e limitat la sezon');
  const g2 = await get('/glamping/');
  ok(BRW.every((n) => !has(g2, n)), 'nivel 2, Glamping: fără BRW');

  // ---------- cookie-uri (1.11.0) împreună cu paginile ușoare ----------
  await setLevel(1);
  const gc = await get('/glamping/');
  const CONF_RE = /window\.GI_CONSENT=([\s\S]*?\});\s*(?:\/\/# sourceURL=\S+\s*)?<\/script>/; // WordPress pune după script „//# sourceURL=…”
  const cm = gc.match(CONF_RE);
  const conf = cm ? JSON.parse(cm[1]) : null;
  ok(!!conf && has(gc, 'gi-consent') && /id="gi-cookie"/.test(gc), 'nivel 1 + bannerul pornit: pagina Glamping are scriptul și bannerul de cookie-uri');
  ok(!ids(gc, 'js').has('sourcebuster-js') && !ids(gc, 'js').has('wc-order-attribution'), 'nivel 1 + banner: scripturile de atribuire WooCommerce nu sunt în pagină înainte de acord');
  ok(!!conf && Array.isArray(conf.attr) && conf.attr.some((a) => /sourcebuster/.test(a.src || '')) && conf.attr.some((a) => /order-attribution/.test(a.src || '')), 'nivel 1 + banner: scripturile de atribuire sunt în lista bannerului (pornesc numai după acord pentru statistici)');
  ok(!/googletagmanager\.com\/gtm\.js/.test(gc) && !/GTM-5XNZX5QT/.test(gc.replace(CONF_RE, '</script>')), 'nivel 1 + banner: Tag Manager nu e în pagină (se încarcă numai după acord)');
  for (const [label, act, expectLoaded] of [['Accept toate', 'accept', true], ['Refuz', 'reject', false]]) {
    const cx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    const cp = await cx.newPage();
    const cerrs = [];
    cp.on('pageerror', (e) => cerrs.push(e.message));
    await cp.goto(BASE + '/glamping/', { waitUntil: 'load' });
    await cp.waitForTimeout(600);
    const vis = await cp.evaluate(() => { const b = document.getElementById('gi-cookie'); return !!b && !b.hidden; });
    const loadedBefore = await cp.evaluate(() => !!document.querySelector('script[src*="sourcebuster"], script[src*="order-attribution"]'));
    await cp.locator('[data-gi-act="' + act + '"]').first().tap();
    await cp.waitForTimeout(1500);
    const loadedAfter = await cp.evaluate(() => !!document.querySelector('script[src*="sourcebuster"]') && !!document.querySelector('script[src*="order-attribution"]'));
    const cookie = (await cx.cookies()).find((c) => c.name === 'gi_consent');
    ok(vis && !loadedBefore && loadedAfter === expectLoaded && !!cookie && cerrs.length === 0, 'nivel 1 + banner, „' + label + '” pe telefon: bannerul se vede, nimic de atribuire înainte, ' + (expectLoaded ? 'după acord pornesc scripturile de atribuire' : 'după refuz nu pornește nimic') + ', cookie-ul de alegere salvat' + (cerrs.length ? ' (eroare: ' + cerrs[0] + ')' : ''));
    await cx.close();
  }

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
  const NAMES = ['ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie'];
  const base = D(plus(AZI, 60));
  const RF = new Date(Date.UTC(base.getUTCFullYear(), base.getUTCMonth(), 1));        // prima zi a unei luni de peste ~2 luni
  const RT = new Date(Date.UTC(base.getUTCFullYear(), base.getUTCMonth() + 4, 0));    // ultima zi a lunii a patra (3 luni întregi în fereastră)
  if (REAL_DIR_OK && RT.getUTCFullYear() <= 2027 && RF.getUTCFullYear() >= 2026) { // lista de ani din setările BRW copiate de pe live: 2026–2027
    await j('/?gi_test=c1101_cfg&from=' + F(RF) + '&to=' + F(RT));
    await setLevel(0);
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await ctx.addCookies([{ name: 'gi_consent', value: '1%3A0%3A0', url: BASE }]); // alegerea de cookie-uri făcută: bannerul nu acoperă zilele calendarului
    const p = await ctx.newPage();
    const errs = [];
    p.on('pageerror', (e) => errs.push(e.message));
    // fișierele de probă (tema veche, Elementor...) nu există și fiecare 404 ar rula WordPress întreg: le oprim; la fel adresele de pe live (stilurile calendarului)
    const realCss = fs.existsSync(process.env.GI_REAL_DIR + '/easepick.min.css') ? fs.readFileSync(process.env.GI_REAL_DIR + '/easepick.min.css', 'utf8') : null; // stilul calendarului (opțional): fără el zilele se așază una sub alta și clicurile nu nimeresc
    await p.route('**/*', (route) => { const u = route.request().url(); if (realCss && /easepick\.min\.css/.test(u)) { return route.fulfill({ contentType: 'text/css', body: realCss }); } return (!u.startsWith(BASE + '/') || /\/wp-content\/(themes\/giw|plugins\/(elementor|elementor-pro|hoteller-elementor|advanced-coupons-for-woocommerce-free|s4p_ova-brw20|alt-modul|duracelltomi-google-tag-manager)\/|uploads\/)/.test(u)) ? route.abort() : route.continue(); });
    const open = async () => {
      await p.goto(BASE + '/?gi_real=1', { waitUntil: 'domcontentloaded' });
      await p.waitForTimeout(3500); // stilurile calendarului se cer de pe live: nu așteptăm „load”
      const pt = await p.evaluate(() => { const i = document.querySelector('input[name="pickup_date"]'); i.scrollIntoView({ block: 'center' }); const r = i.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; });
      await p.waitForTimeout(400); await p.mouse.click(pt.x, pt.y); await p.waitForTimeout(1500);
    };
    const view = () => p.evaluate(() => { const w = [...document.querySelectorAll('.easepick-wrapper')].find((x) => x.shadowRoot && x.shadowRoot.querySelector('.easepick-container.show')); if (!w) { return null; } const sr = w.shadowRoot;
      const days = [...sr.querySelectorAll('.day')].filter((d) => d.dataset.time);
      const bad = (d) => /(locked|not-available|disabled-day|booked-day)/.test(d.className);
      return { luni: [...sr.querySelectorAll('select')].filter((s) => s.options.length === 12).map((s) => s.options[s.selectedIndex].text), libere: days.filter((d) => !bad(d)).map((d) => new Date(+d.dataset.time).toISOString().slice(0, 10)), n: days.length }; });
    const go = async (y, m) => p.evaluate(async ([y, m]) => { const w = [...document.querySelectorAll('.easepick-wrapper')].find((x) => x.shadowRoot && x.shadowRoot.querySelector('.easepick-container.show')); const sr = w.shadowRoot;
      const ys = [...sr.querySelectorAll('select')].find((s) => [...s.options].some((o) => o.value === String(y))); if (ys.value !== String(y)) { ys.value = String(y); ys.dispatchEvent(new Event('change', { bubbles: true })); await new Promise((r) => setTimeout(r, 350)); }
      const ms = [...sr.querySelectorAll('select')].find((s) => s.options.length === 12); ms.selectedIndex = m; ms.dispatchEvent(new Event('change', { bubbles: true })); await new Promise((r) => setTimeout(r, 450)); }, [y, m]);
    await open();
    const v = await view();
    ok(v && v.luni[0] === NAMES[RF.getUTCMonth()], 'calendarul REAL se deschide la prima lună a ferestrei (' + NAMES[RF.getUTCMonth()] + '), nu la luna de azi (' + (v ? v.luni.join(', ') : 'nu s-a deschis') + ')');
    ok(v && v.libere[0] === ISO(F(RF)) && v.libere.every((d) => d >= ISO(F(RF)) && d <= ISO(F(RT))), 'calendarul REAL: prima zi liberă e ' + F(RF) + ' și nicio zi liberă în afara ferestrei');
    ok(await p.evaluate(() => document.querySelector('input[name="pickup_date"]').value === '' && document.querySelector('input[name="dropoff_date"]').value === ''), 'calendarul REAL: câmpurile de dată rămân goale (startDate mută doar vederea, nu alege nicio zi)');
    if (SHOTS) { await p.screenshot({ path: SHOTS + '/calendar-real-sezon.png' }); }
    const monthOf = (dt, k) => new Date(Date.UTC(dt.getUTCFullYear(), dt.getUTCMonth() + k, 1));
    const before = monthOf(RF, -1); const inside = monthOf(RF, 1); const after = monthOf(RT, 1);
    await go(before.getUTCFullYear(), before.getUTCMonth()); const vb = await view();
    ok(vb && vb.libere.filter((d) => d.startsWith(before.toISOString().slice(0, 7))).length === 0, 'calendarul REAL: luna dinaintea ferestrei e blocată întreagă');
    await go(inside.getUTCFullYear(), inside.getUTCMonth()); const vi = await view();
    ok(vi && vi.libere.filter((d) => d.startsWith(inside.toISOString().slice(0, 7))).length === new Date(Date.UTC(inside.getUTCFullYear(), inside.getUTCMonth() + 1, 0)).getUTCDate(), 'calendarul REAL: o lună din mijlocul ferestrei e liberă întreagă');
    if (after.getUTCFullYear() <= 2027) { await go(after.getUTCFullYear(), after.getUTCMonth()); const va = await view(); ok(va && va.libere.filter((d) => d.startsWith(after.toISOString().slice(0, 7))).length === 0, 'calendarul REAL: luna de după fereastră e blocată întreagă'); }
    ok(errs.filter((e) => !/ttq|fbq|gtag|google/i.test(e)).length === 0, 'calendarul REAL: fără erori JavaScript' + (errs.length ? ' (' + errs[0] + ')' : ''));
    // alegerea a două zile umple câmpurile (calendarul real, nu doar setările)
    await open(); // se deschide singur la prima lună a ferestrei
    const pts = await p.evaluate(() => { const w = [...document.querySelectorAll('.easepick-wrapper')].find((x) => x.shadowRoot && x.shadowRoot.querySelector('.easepick-container.show')); const sr = w.shadowRoot;
      const days = [...sr.querySelectorAll('.day')].filter((d) => d.dataset.time && !/(locked|not-available|disabled-day|booked-day)/.test(d.className)); if (days.length < 3) { return null; }
      const c = (d) => { const r = d.getBoundingClientRect(); return { x: r.left + r.width / 2, y: r.top + r.height / 2 }; };
      return [c(days[0]), c(days[2])]; });
    if (pts) { await p.mouse.click(pts[0].x, pts[0].y); await p.waitForTimeout(500); await p.mouse.click(pts[1].x, pts[1].y); await p.waitForTimeout(800); }
    const picked = pts ? await p.evaluate(() => ({ a: document.querySelector('input[name="pickup_date"]').value, b: document.querySelector('input[name="dropoff_date"]').value })) : null;
    ok(picked && picked.a === F(RF) && /^\d{2}-\d{2}-\d{4}$/.test(picked.b), 'calendarul REAL: alegerea a două zile umple câmpurile (' + (picked ? picked.a + ' → ' + picked.b : 'nimic') + ')');
    // fără limitele noastre: calendarul real se deschide cum făcea BRW (luna de azi)
    await j('/?gi_test=c1101_cfg&from=&to=');
    await open();
    const v2 = await view();
    ok(v2 && v2.luni[0] === NAMES[D(AZI).getUTCMonth()], 'calendarul REAL, fără limitele noastre: se deschide cum făcea BRW (luna de azi: ' + (v2 ? v2.luni.join(', ') : '?') + ')');
    await ctx.close();
  } else {
    skipped++;
    console.log('[omis]   calendarul REAL (fișierele BRW de pe live nu sunt în mu-plugins/gi-real-brw/ sau data de azi e în afara anilor 2026–2027; setează GI_REAL_DIR)');
  }

  // ---------- la sfârșit: valorile implicite ----------
  await j('/?gi_test=c1101_glamping&mode=reset');
  await j('/?gi_test=c1101_cfg&n=reset&extra=0');
  await j('/?gi_test=c1100_nivel&n=&extra=0');
  await j('/?gi_test=c1100_nivel&n=reset');
  const fin = await j('/?gi_test=c1101_cfg');
  ok(fin.from === '01-05-2027' && fin.to === '30-09-2027', 'la sfârșit: valorile implicite ale calendarului');
  const phpNow = logLines();
  ok(phpNow === phpBefore, 'erori PHP: ' + (phpNow - phpBefore) + ' linii noi în jurnal');
  await browser.close();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările rulate au trecut' + (skipped ? ' (' + skipped + ' parte omisă, vezi „[omis]”).' : '.'));
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
