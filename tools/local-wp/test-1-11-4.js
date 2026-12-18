// Test pentru versiunea 1.11.4 (early booking 2027), pe WordPress local (vezi tools/local-wp/README.md). NUMAI LOCAL.
// Are nevoie de mu-plugins/gi-test-1-11-4.php (produse de cazare de probă cu datele în coș ca la BRW, ceas simulat prin cookie-ul
// gi_test_now, o metodă de plată „online” de probă în locul NETOPIA). Se autentifică cu admin/password și schimbă setările early booking;
// la sfârșit le șterge (revin la cele implicite: OPRIT).
// Verifică: fiecare treaptă, ora României la miezul nopții, comutatorul, după 15 martie, perioada de ședere (în afara sezonului, peste 30 septembrie),
// cazare / altceva, vouchere din Zona echipei (cumul, ordinea: întâi procentul, apoi voucherul; voucher 900 pe 900 lei), alte cupoane (fără cumul),
// plata la locație, banda de pe prima pagină, prețurile de pe Glamping / Bungalow / Camping, codurile scurte, coșul, comenzi reale (online, la locație,
// cu voucher de 900 lei), ecranul de setări, capturi pe telefon și calculator, fără derulare pe orizontală, fără erori PHP.
// Variabile: GI_BASE (implicit http://127.0.0.1:9400), GI_PHP_LOG, GI_SHOTS (folder pentru capturi).
const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');
const BASE = process.env.GI_BASE || 'http://127.0.0.1:9400';
if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) { console.error('Refuz să rulez pe ' + BASE + ': testul e numai pentru WordPress-ul local.'); process.exit(2); }
const PHP_LOG = process.env.GI_PHP_LOG || '';
const SHOTS = process.env.GI_SHOTS || '';
let failures = 0;
function ok(c, t) { console.log((c ? '[OK]     ' : '[EROARE] ') + t); if (!c) { failures++; } }
const logLines = () => { try { return PHP_LOG ? fs.readFileSync(PHP_LOG, 'utf8').split('\n').filter(Boolean) : []; } catch (e) { return []; } };
// Ora României: iarna UTC+2 (decembrie–martie).
const RO = (s) => Math.floor(Date.parse(s + '+02:00') / 1000);
const UTC = (s) => Math.floor(Date.parse(s + 'Z') / 1000);
const near = (a, b) => Math.abs(a - b) < 0.005;
const dbg = (st) => ' ' + JSON.stringify({ total: st.total, eb: st.eb, chosen: st.chosen, coupons: st.coupons, messages: st.messages });
const EB = (st) => (st.fees || []).find((f) => f.id === 'gi-early-booking');

(async () => {
  const phpBefore = logLines().length;
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  await ctx.addCookies([{ name: 'gi_consent', value: '1%3A0%3A0', url: BASE }]); // alegerea de cookie-uri făcută: bannerul nu acoperă butoanele
  const page = await ctx.newPage();
  page.setDefaultTimeout(60000);
  await page.goto(BASE + '/wp-login.php', { waitUntil: 'domcontentloaded' });
  await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'password'); await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');

  const rq = ctx.request;
  const j = async (q) => { const r = await rq.get(BASE + '/?gi_eb=' + q); return r.json(); };
  const opt = async (o) => { const r = await rq.post(BASE + '/?gi_eb=opt', { data: JSON.stringify(o), headers: { 'Content-Type': 'application/json' } }); return r.json(); };
  const clock = async (ts) => { await ctx.addCookies([{ name: 'gi_test_now', value: String(ts), url: BASE }]); };
  const cart = async (items) => {
    await j('empty');
    for (const it of items) { await j('add&p=' + it.p + '&in=' + it.in + '&out=' + it.out + '&price=' + it.price + (it.mode ? '&mode=' + it.mode : '')); }
    return j('state');
  };
  // ca pe live (tema giw): coșul și finalizarea clasice, cu shortcode
  {
    const nonce = (await (await rq.get(BASE + '/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
    const H = { 'X-WP-Nonce': nonce };
    for (const [slug, sc] of [['cart', '[woocommerce_cart]'], ['checkout', '[woocommerce_checkout]']]) {
      const found = await (await rq.get(BASE + '/wp-json/wp/v2/pages?slug=' + slug + '&context=edit', { headers: H })).json();
      if (found[0] && !String(found[0].content.raw || '').trim().startsWith(sc)) { await rq.post(BASE + '/wp-json/wp/v2/pages/' + found[0].id, { headers: H, data: { content: sc } }); }
    }
  }
  const BUNG = { p: 'bungalow', in: '2027-05-07', out: '2027-05-09', price: 900 }; // vineri–duminică, 900 lei (exemplul proprietarei)

  // ---------- A. Implicit: OPRIT ----------
  await opt({}); await rq.get(BASE + '/?gi_eb=opt&reset=1');
  await clock(RO('2026-12-20T18:00:00'));
  let st = await cart([BUNG]);
  ok(!EB(st) && near(st.total, 900) && st.messages.length === 0, 'implicit (oprit): nicio reducere, niciun mesaj, total 900');

  // ---------- B. Treptele și ora României ----------
  await opt({ enabled: 1 });
  const tierCase = async (ts, pct, name) => {
    await clock(ts);
    const s = await j('state');
    const f = EB(s);
    if (!pct) { ok(!f && near(s.total, 900), name + ': nicio reducere (total ' + s.total + ')'); return; }
    ok(!!f && near(f.total, -900 * pct / 100) && f.name === 'Early booking 2027 (−' + pct + '%)' && near(s.total, 900 - 900 * pct / 100), name + ': „' + (f ? f.name : '—') + '” ' + (f ? f.total : '') + ', total ' + s.total);
  };
  await tierCase(RO('2026-12-20T18:00:00'), 25, 'treapta 1 (20.12.2026)');
  await tierCase(RO('2027-01-15T23:59:59'), 25, 'treapta 1, ultima secundă (15.01.2027 23:59:59)');
  await tierCase(RO('2027-01-16T00:00:00'), 20, 'treapta 2, prima secundă (16.01.2027 00:00:00)');
  await tierCase(RO('2027-02-15T23:59:59'), 20, 'treapta 2, ultima secundă');
  await tierCase(RO('2027-02-16T00:00:00'), 15, 'treapta 3 (16.02.2027)');
  await tierCase(RO('2027-03-15T23:59:59'), 15, 'treapta 3, ultima secundă (15.03.2027 23:59:59)');
  await tierCase(RO('2027-03-16T00:00:00'), 0, 'după 15 martie (16.03.2027 00:00:00)');
  await tierCase(UTC('2027-01-15T21:59:59'), 25, 'fus orar: 15.01 21:59:59 UTC (= 23:59:59 la București)');
  await tierCase(UTC('2027-01-15T22:00:00'), 20, 'fus orar: 15.01 22:00:00 UTC (= 00:00 la București; în UTC ar fi încă 15.01)');
  await clock(RO('2026-12-20T18:00:00'));

  // ---------- C. Perioada de ședere și ce e cazare ----------
  st = await cart([{ p: 'bungalow', in: '2027-04-30', out: '2027-05-02', price: 900 }]);
  ok(!EB(st) && st.messages.some((m) => /numai sejururilor cu toate nopțile între 1 mai și 30 septembrie 2027/.test(m)), 'o noapte în aprilie (30.04–02.05): fără reducere, cu mesaj');
  st = await cart([{ p: 'glamping', in: '2026-07-01', out: '2026-07-03', price: 430 }]);
  ok(!EB(st), 'ședere în 2026 (în afara sezonului 2027): fără reducere');
  st = await cart([{ p: 'bungalow', in: '2027-09-29', out: '2027-10-02', price: 900 }]);
  ok(!EB(st) && st.messages.length === 1, 'ședere care trece de 30 sep (29.09–02.10): fără reducere, cu mesaj');
  st = await cart([{ p: 'bungalow', in: '2027-09-28', out: '2027-10-01', price: 900 }]);
  ok(near(EB(st) ? EB(st).total : 0, -225), 'ultima noapte 30 sep (28.09–01.10): cu reducere');
  st = await cart([{ p: 'glamping', in: '2027-07-10', out: '2027-07-12', price: 430, mode: 'labels' }]);
  ok(near(EB(st) ? EB(st).total : 0, -107.5), 'datele numai ca etichete în coș („Check in”, „Check out”): găsite, −107,50 din 430');
  st = await cart([{ p: 'altceva', in: '2027-07-10', out: '2027-07-12', price: 500 }]);
  ok(!EB(st) && st.messages.length === 0, 'produs care nu e cazare (altă categorie): nimic, niciun mesaj');
  st = await cart([{ p: 'sub', in: '2027-07-10', out: '2027-07-12', price: 500 }]);
  ok(near(EB(st) ? EB(st).total : 0, -125), 'produs într-o subcategorie a Glamping: cu reducere');
  st = await cart([{ p: 'cort', in: '2027-08-01', out: '2027-08-02', price: 160 }, { p: 'rulota', in: '2027-08-01', out: '2027-08-03', price: 250 }]);
  ok(near(EB(st) ? EB(st).total : 0, -102.5) && near(st.total, 307.5), 'camping (cort 160 + rulotă 250): −102,50, total 307,50');
  // glamping + pat suplimentar (decizia din 16.12: patul intră la reducere, ca tot coșul cazării); BRW pune patul în prețul rândului
  st = await cart([{ p: 'glamping', in: '2027-06-01', out: '2027-06-03', price: 550 }]);
  ok(near(EB(st) ? EB(st).total : 0, -137.5) && near(st.total, 412.5), 'glamping, 2 nopți marți–joi cu pat suplimentar (2 × 215 + 2 × 60 = 550): −137,50 din tot, total 412,50');
  st = await cart([{ p: 'glamping', in: '2027-06-01', out: '2027-06-03', price: 430 }, { p: 'sub', in: '2027-06-01', out: '2027-06-03', price: 120 }]);
  ok(near(EB(st) ? EB(st).total : 0, -137.5) && near(st.total, 412.5), 'patul suplimentar ca rând separat (produs din categoria Glamping): tot cu reducere, −137,50 din 430 + 120');
  st = await cart([BUNG, { p: 'glamping', in: '2027-09-29', out: '2027-10-02', price: 400 }]);
  ok(near(EB(st) ? EB(st).total : 0, -225) && near(st.total, 1075) && st.messages.length === 1, 'coș amestecat: reducerea numai pe sejurul din sezon (−225 din 900, nu din 1300), cu mesaj pentru celălalt' + dbg(st));

  // ---------- D. Vouchere din Zona echipei (se cumulează; întâi procentul, apoi voucherul) ----------
  const voucher = async (type, value) => (await j('voucher&type=' + type + '&value=' + value)).code;
  let v900 = await voucher('suma', 900);
  st = await cart([BUNG]);
  await j('coupon&code=' + v900);
  st = await j('state');
  const c900 = (st.coupons[0] || {}).discount;
  ok(near(EB(st) ? EB(st).total : 0, -225) && near(c900, 675) && near(st.total, 0), 'voucher 900 lei pe bungalow 900 lei: early booking −225, voucherul −675, de plată 0 (' + JSON.stringify({ eb: EB(st) && EB(st).total, voucher: c900, total: st.total }) + ')');
  ok(st.messages.some((m) => /se folosesc 675 lei.*Diferența de 225 lei nu se păstrează/.test(m)), 'clientul vede: din voucher se folosesc 675 lei, diferența de 225 lei nu se păstrează');
  const v500 = await voucher('suma', 500);
  st = await cart([BUNG]); await j('coupon&code=' + v500); st = await j('state');
  ok(near(EB(st) ? EB(st).total : 0, -225) && near(st.coupons[0].discount, 500) && near(st.total, 175) && st.messages.length === 0, 'voucher 500 lei: 900 − 225 − 500 = 175 de plată, fără mesaj de pierdere');
  const v10p = await voucher('procent', 10);
  st = await cart([BUNG]); await j('coupon&code=' + v10p); st = await j('state');
  ok(near(EB(st) ? EB(st).total : 0, -225) && near(st.coupons[0].discount, 67.5) && near(st.total, 607.5), 'voucher 10%: din prețul redus (10% din 675 = 67,50), total 607,50');
  // rotunjirea: la −15%, pe 19 lei, un voucher de 19 lei lasă exact 0 de plată (nu 0,01)
  await clock(RO('2027-02-20T09:00:00'));
  const v19 = await voucher('suma', 19);
  st = await cart([{ p: 'glamping', in: '2027-06-01', out: '2027-06-02', price: 19 }]); await j('coupon&code=' + v19); st = await j('state');
  ok(near(EB(st) ? EB(st).total : 0, -2.85) && near(st.total, 0), 'la −15%: 19 lei − 2,85 − voucher 16,15 = exact 0 de plată (' + st.total + ')');
  const v100p = await voucher('procent', 100);
  st = await cart([{ p: 'glamping', in: '2027-06-01', out: '2027-06-02', price: 19 }]); await j('coupon&code=' + v100p); st = await j('state');
  ok(near(EB(st) ? EB(st).total : 0, -2.85) && near(st.total, 0), 'la −15%: voucher 100% pe 19 lei, după early booking: exact 0 de plată (' + st.total + ')');
  await clock(RO('2026-12-20T18:00:00'));
  await opt({ enabled: 1, stack_vouchers: 0 });
  st = await cart([BUNG]); await j('coupon&code=' + v500); st = await j('state');
  ok(!EB(st) && near(st.total, 400) && st.messages.some((m) => /nu se adaugă peste voucherul/.test(m)), 'cu „se cumulează cu voucherele” debifat: voucherul singur (total 400), clientul vede de ce');
  await opt({ enabled: 1 });

  // ---------- E. Alte cupoane (nu din Zona echipei): implicit fără cumul ----------
  await j('plaincoupon&code=AUTO10&type=percent&amount=10');
  st = await cart([BUNG]); await j('coupon&code=AUTO10'); st = await j('state');
  ok(!EB(st) && near(st.total, 810) && st.messages.some((m) => /nu se adaugă peste codul de reducere „AUTO10”.*Voucherele Grădinii Ielelor se pot folosi/.test(m)), 'cupon obișnuit (de ex. pus de „Auto Coupons”): fără early booking, cu mesaj clar');
  await j('uncoupon&code=AUTO10'); st = await j('state');
  ok(near(EB(st) ? EB(st).total : 0, -225), 'după scoaterea cuponului, early booking-ul revine singur');
  await j('coupon&code=AUTO10'); await j('coupon&code=' + v500); st = await j('state');
  ok(!EB(st) && st.eb.blocked.length === 1 && st.eb.blocked[0] === 'auto10', 'voucher + cupon obișnuit: oprit numai din cauza cuponului obișnuit');
  await opt({ enabled: 1, stack_coupons: 1 });
  st = await cart([BUNG]); await j('coupon&code=AUTO10'); st = await j('state');
  ok(near(EB(st) ? EB(st).total : 0, -225) && near(st.coupons[0].discount, 67.5) && near(st.total, 607.5), 'cu „alte coduri” bifat: și cuponul se cumulează, după reducere (607,50)');
  await opt({ enabled: 1 });

  // ---------- F. Numai la plata online ----------
  st = await cart([BUNG]);
  await j('pay&m=cod'); st = await j('state');
  ok(!EB(st) && near(st.total, 900) && st.messages.some((m) => /se aplică numai la plata online/.test(m)), 'plata la locație aleasă: fără reducere, cu mesaj' + dbg(st));
  await j('pay&m=gi_test_card'); st = await j('state');
  ok(near(EB(st) ? EB(st).total : 0, -225), 'plata online (în locul NETOPIA): cu reducere' + dbg(st));
  await opt({ enabled: 1, gateways_auto: 0, gateways: ['cod'] });
  st = await j('state');
  ok(!EB(st) && st.eb.payment_blocked, 'metode alese de mână (numai „cod”): cardul nu mai primește reducerea');
  await opt({ enabled: 1 });
  await j('pay&m=');

  // ---------- G. Comutatorul, trepte schimbate din setări ----------
  await opt({ enabled: 0 });
  st = await cart([BUNG]);
  ok(!EB(st) && st.messages.length === 0, 'comutatorul oprit: nimic');
  await opt({ enabled: 1, tiers: [{ percent: 30, end: '31-12-2026' }, { percent: 10, end: '31-01-2027' }] });
  st = await j('state');
  ok(near(EB(st) ? EB(st).total : 0, -270) && EB(st).name === 'Early booking 2027 (−30%)', 'trepte schimbate din setări (30% până la 31.12): −270');
  await opt({ enabled: 1, start: '21-12-2026' });
  st = await j('state');
  ok(!EB(st), 'prima zi a campaniei 21.12.2026: pe 20.12 nu se aplică încă');
  await opt({ enabled: 1 });

  // ---------- H. Banda pe prima pagină ----------
  const html = async (u) => (await rq.get(BASE + u)).text();
  let h = await html('/');
  const bandRe = /<aside class="gi-eb-band"[\s\S]*?<\/aside>/;
  let band = (h.match(bandRe) || [''])[0];
  const bandText = band.replace(/<[^>]+>/g, '').replace(/\s+/g, ' ').trim();
  ok(bandText === 'Early booking 2027: −25% la rezervările făcute până pe 15 ianuarie, pentru sejururile dintre 1 mai și 30 septembrie 2027. Reducerea apare singură în coș. Condiții', 'banda, −25%: „' + bandText + '”');
  ok(/href="[^"]*\/regulament-politici\/#oferte-2027"/.test(band), 'banda: „Condiții” duce la Regulament, la #oferte-2027');
  ok(h.indexOf('gi-eb-band') > h.indexOf('id="rezervare"') && h.indexOf('gi-eb-band') < h.indexOf('class="booking-panel"'), 'banda e deasupra căutării (în secțiunea de rezervare, înaintea formularului)');
  ok(!/gi-test-ttl/.test(h), 'memoria paginii (LiteSpeed): cu 26 de zile până la schimbarea treptei, rămâne durata obișnuită (7 zile), nu se lungește');
  await clock(RO('2027-01-12T09:00:00'));
  const ttl = Number(((await html('/')).match(/gi-test-ttl:(\d+)/) || [])[1] || 0);
  ok(ttl === RO('2027-01-16T00:00:00') - RO('2027-01-12T09:00:00'), 'memoria paginii (LiteSpeed): cu mai puțin de 7 zile rămase, expiră exact la schimbarea treptei (' + ttl + ' s)');
  await clock(RO('2027-01-20T09:00:00'));
  h = await html('/');
  ok(/−20% la rezervările făcute până pe 15 februarie/.test(h), 'banda se schimbă singură: −20% până pe 15 februarie');
  await clock(RO('2027-02-20T09:00:00'));
  ok(/−15% la rezervările făcute până pe 15 martie/.test(await html('/')), 'banda: −15% până pe 15 martie');
  await clock(RO('2027-03-16T00:00:01'));
  h = await html('/');
  ok(!/gi-eb-band/.test(h) && !/gi-test-ttl/.test(h), 'după 15 martie banda dispare singură');
  await clock(RO('2026-12-20T18:00:00'));
  await opt({ enabled: 0 });
  ok(!/gi-eb-band/.test(await html('/')), 'comutatorul oprit: fără bandă');
  await opt({ enabled: 1, band_home: 0 });
  ok(!/gi-eb-band/.test(await html('/')), '„Banda pe prima pagină” debifat: fără bandă');
  await opt({ enabled: 1 });

  // pagina păstrată prea mult într-o memorie: după sfârșitul treptei, browserul ascunde banda
  {
    // context separat: ceasul Playwright (page.clock) e comun tuturor paginilor dintr-un context
    const ctx2 = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    await ctx2.addCookies([{ name: 'gi_consent', value: '1%3A0%3A0', url: BASE }, { name: 'gi_test_now', value: String(RO('2027-03-15T23:59:00')), url: BASE }]);
    const p2 = await ctx2.newPage();
    await p2.clock.install({ time: new Date('2027-03-16T10:00:00+02:00') });
    const served = await (await ctx2.request.get(BASE + '/')).text();
    await p2.goto(BASE + '/', { waitUntil: 'domcontentloaded' });
    ok(/gi-eb-band/.test(served) && (await p2.$$('.gi-eb-band')).length === 0, 'pagină veche dintr-o memorie (servită cu −15%, citită pe 16 martie): banda se ascunde singură');
    await ctx2.close();
  }

  // ---------- I. Paginile ofertelor ----------
  const priceLine = (x) => ((x.match(/<div class="gi-eb-pret"[\s\S]*?<\/div>/) || [''])[0]).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
  const gl = priceLine(await html('/glamping/'));
  ok(/rezervă până pe 15 ianuarie și plătești 161,25 lei pe noapte în timpul săptămânii și 183,75 lei vineri și sâmbătă \(în loc de 215 și 245 lei\); patul suplimentar, 45 lei în loc de 60\./.test(gl), 'Glamping: „' + gl.slice(0, 170) + '…”');
  const bg = priceLine(await html('/bungalow/'));
  ok(/rezervă până pe 15 ianuarie și plătești 288,75 lei pe noapte în timpul săptămânii și 315 lei vineri și sâmbătă \(în loc de 385 și 420 lei\)/.test(bg), 'Bungalow: 288,75 / 315 (în loc de 385 / 420; vineri și sâmbătă 420, decizia din 18.12): „' + bg.slice(0, 170) + '…”');
  const cp = priceLine(await html('/camping/'));
  ok(/67,50 lei locul și 26,25 lei pe persoană de la 14 ani, pe noapte \(în loc de 90 și 35 lei\)\. Copiii sub 14 ani nu plătesc\./.test(cp), 'Camping: 67,50 + 26,25 (în loc de 90 + 35)');
  ok(/Pentru sejururile cu toate nopțile între 1 mai și 30 septembrie 2027, la plata online/.test(gl) && /Condiții/.test(gl), 'paginile ofertelor: condiția de ședere, „la plata online” și linkul „Condiții”');
  ok(!/gi-eb-pret/.test(await html('/festivaluri-si-tabere/')), 'Festivaluri & tabere: fără preț cu early booking');
  await clock(RO('2027-01-20T09:00:00'));
  ok(/până pe 15 februarie și plătești 172 lei pe noapte în timpul săptămânii și 196 lei vineri și sâmbătă \(în loc de 215 și 245 lei\)/.test(priceLine(await html('/glamping/'))), 'Glamping la −20%: 172 / 196 lei (vineri și sâmbătă 245, decizia din 17.12; înainte testul aștepta 208, din 260)');
  ok(/până pe 15 februarie și plătești 308 lei pe noapte în timpul săptămânii și 336 lei vineri și sâmbătă \(în loc de 385 și 420 lei\)/.test(priceLine(await html('/bungalow/'))), 'Bungalow la −20%: 308 / 336 lei');
  await clock(RO('2027-02-20T09:00:00'));
  ok(/până pe 15 martie și plătești 327,25 lei pe noapte în timpul săptămânii și 357 lei vineri și sâmbătă \(în loc de 385 și 420 lei\)/.test(priceLine(await html('/bungalow/'))), 'Bungalow la −15%: 327,25 / 357 lei');
  await clock(RO('2026-12-20T18:00:00'));
  await opt({ enabled: 1, price_pages: 0 });
  ok(!/gi-eb-pret/.test(await html('/glamping/')), '„Prețul pe paginile ofertelor” debifat: nimic');
  await opt({ enabled: 1, prices: { glamping_week: 195, glamping_weekend: 235, glamping_bed: 55 } });
  ok(/146,25 lei pe noapte în timpul săptămânii și 176,25 lei vineri și sâmbătă \(în loc de 195 și 235 lei\)/.test(priceLine(await html('/glamping/'))), 'prețuri de referință schimbate din setări (195 / 235): 146,25 și 176,25, ca în exemplul din cerere');
  await opt({ enabled: 1 });

  // ---------- J. Codurile scurte pe o pagină oarecare ----------
  const pg = await j('page');
  let sh = await html('/early-booking-proba/');
  ok(/gi-eb-band/.test(sh) && (sh.match(/class="gi-eb-pret"/g) || []).length === 2 && /<section class="gi-eb-conditii" id="oferte-2027">/.test(sh), '[gi_early_booking_banda], [gi_early_booking_pret tip=…] ×2 și [gi_oferte_2027] pe o pagină simplă (' + (pg.url || '') + ')');
  ok((sh.match(/id="gi-eb-css"/g) || []).length === 1, 'stilurile benzii o singură dată pe pagină');
  const cond = ((sh.match(/<section class="gi-eb-conditii"[\s\S]*?<\/section>/) || [''])[0]).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ');
  for (const t of ['față de prețurile afișate pe site înainte de campanie', '−25% pentru rezervările făcute până pe 15 ianuarie 2027, inclusiv', 'Nu se cumulează cu alte oferte sau coduri de reducere', 'valabil până la 31 decembrie a anului următor', 'Numai pentru rezervările plătite online', 'În limita locurilor disponibile']) {
    ok(cond.includes(t), 'Oferte 2027 pe pagină: „' + t + '”');
  }
  await opt({ enabled: 0 });
  sh = await html('/early-booking-proba/');
  ok(!/gi-eb-/.test(sh.replace(/<!--[\s\S]*?-->/g, '')), 'oprit: pagina cu codurile scurte nu mai arată nimic din early booking');
  await opt({ enabled: 1 });

  // ---------- K. Capturi, telefon și calculator, fără derulare pe orizontală ----------
  for (const vp of [{ w: 360, h: 780, n: 'telefon-360' }, { w: 390, h: 844, n: 'telefon-390' }, { w: 1440, h: 900, n: 'calculator-1440' }]) {
    const p3 = await ctx.newPage();
    await p3.setViewportSize({ width: vp.w, height: vp.h });
    for (const u of ['/', '/glamping/', '/camping/', '/early-booking-proba/']) {
      await p3.goto(BASE + u, { waitUntil: 'networkidle' });
      const m = await p3.evaluate(() => ({ sw: document.documentElement.scrollWidth, cw: document.documentElement.clientWidth }));
      ok(m.sw <= m.cw, vp.n + ' ' + u + ': fără derulare pe orizontală (' + m.sw + ' ≤ ' + m.cw + ')');
      const sel = u === '/' ? '.gi-eb-band' : (u === '/early-booking-proba/' ? '.gi-eb-conditii' : '.gi-eb-pret');
      const el = await p3.$(sel);
      ok(!!el, vp.n + ' ' + u + ': ' + sel + ' vizibil');
      if (el) {
        const box = await el.boundingBox();
        ok(box && box.x >= 0 && box.x + box.width <= vp.w + 0.5, vp.n + ' ' + u + ': ' + sel + ' încape pe lățime');
        const link = await el.$('a');
        if (link) { const lb = await link.boundingBox(); ok(lb && lb.height >= 40, vp.n + ' ' + u + ': linkul „Condiții” se atinge ușor (' + Math.round(lb ? lb.height : 0) + ' px)'); }
        if (SHOTS) { await el.scrollIntoViewIfNeeded(); await p3.screenshot({ path: path.join(SHOTS, '1-11-4-' + vp.n + '-' + (u.replace(/\//g, '') || 'acasa') + '.png') }); }
      }
    }
    await p3.close();
  }

  // ---------- L. Coșul (pagina) ----------
  await cart([BUNG]);
  await page.goto(BASE + '/cart/', { waitUntil: 'networkidle' });
  let totals = await page.evaluate(() => (document.querySelector('.cart_totals') || document.body).innerText.replace(/\s+/g, ' '));
  ok(/Early booking 2027 \(−25%\)\s*-?−?\s*-?225/.test(totals) || (/Early booking 2027 \(−25%\)/.test(totals) && /225/.test(totals)), 'pagina coșului: rândul „Early booking 2027 (−25%)” cu −225 lei');
  if (SHOTS) { await page.screenshot({ path: path.join(SHOTS, '1-11-4-cos.png'), fullPage: true }); }
  await j('pay&m=cod');
  await page.goto(BASE + '/cart/', { waitUntil: 'networkidle' });
  totals = await page.evaluate(() => (document.querySelector('.cart_totals') || document.body).innerText.replace(/\s+/g, ' '));
  ok(!/Early booking 2027 \(−25%\)\s*[-−]/.test(totals) && /se aplică numai la plata online/.test(totals), 'pagina coșului cu plata la locație: fără rând, cu mesajul explicat');
  await j('pay&m=');

  // ---------- M. Comenzi reale (finalizare clasică) ----------
  const checkout = async (method, label) => {
    await page.goto(BASE + '/checkout/', { waitUntil: 'networkidle' });
    await page.fill('#billing_first_name', 'Test'); await page.fill('#billing_last_name', 'Client');
    await page.fill('#billing_address_1', 'Strada Test 1'); await page.fill('#billing_city', 'Brasov');
    await page.fill('#billing_postcode', '500001'); await page.fill('#billing_phone', '0700000000'); await page.fill('#billing_email', 'test@example.com');
    if (await page.$('#billing_state')) { await page.selectOption('#billing_state', 'BV').catch(() => {}); }
    if (method && await page.$('#payment_method_' + method)) { await page.check('#payment_method_' + method); }
    await page.waitForFunction(() => !document.querySelector('.blockUI'), null, { timeout: 30000 }).catch(() => {});
    await page.waitForTimeout(1500);
    if (await page.$('[data-gi-roi-box]')) {
      await page.evaluate(() => { const b = document.querySelector('[data-gi-roi-box]'); b.scrollTop = b.scrollHeight; b.dispatchEvent(new Event('scroll')); });
      await page.waitForTimeout(300);
      await page.check('#gi_roi');
    }
    // bifa WooCommerce „termeni și condiții” apare numai cu pagina de termeni setată în WooCommerce (ca pe live; test-1-3-14.js o setează)
    if (await page.$('#terms')) { await page.locator('#terms').check().catch(() => {}); }
    const review = await page.evaluate(() => (document.querySelector('.woocommerce-checkout-review-order-table') || document.body).innerText.replace(/\s+/g, ' '));
    if (SHOTS) { await page.screenshot({ path: path.join(SHOTS, '1-11-4-plata-' + label + '.png'), fullPage: true }); }
    await page.click('#place_order');
    await page.waitForURL(/order-received/, { timeout: 90000 });
    const id = (page.url().match(/order-received\/(\d+)/) || [])[1];
    return { id, review, order: id ? await j('order&id=' + id) : null };
  };
  await cart([BUNG]);
  let r = await checkout('gi_test_card', 'online');
  ok(/Early booking 2027 \(−25%\)/.test(r.review), 'finalizare, plată online: rândul de reducere se vede înainte de plată');
  ok(r.order && near(r.order.total, 675) && r.order.status === 'processing' && r.order.fees.length === 1 && r.order.fees[0].name === 'Early booking 2027 (−25%)' && near(r.order.fees[0].total, -225), 'comanda online: total 675 (suma care pleacă la plată), rândul „Early booking 2027 (−25%)” −225 în comandă (' + JSON.stringify(r.order && { total: r.order.total, status: r.order.status, fees: r.order.fees.map((f) => [f.name, f.total]) }) + ')');
  ok(r.order && r.order.meta && Number(r.order.meta.procent) === 25 && r.order.meta.treapta_pana_la === '15-01-2027' && /^20\.12\.2026 18:00/.test(r.order.meta.rezervat_la), 'comanda păstrează treapta (25%, până la 15-01-2027) și momentul rezervării, ora României (' + (r.order && r.order.meta && r.order.meta.rezervat_la) + ')');
  ok(r.order && r.order.lines.length === 1 && near(r.order.lines[0].total, 900), 'rândul cazării rămâne la prețul întreg (900); reducerea e rând separat');

  await cart([BUNG]);
  r = await checkout('cod', 'la-locatie');
  ok(!/Early booking 2027 \(−25%\)\s*[-−]/.test(r.review) && /se aplică numai la plata online/.test(r.review), 'finalizare cu plata la locație: fără reducere, cu mesajul explicat');
  ok(r.order && near(r.order.total, 900) && r.order.fees.length === 0 && r.order.payment === 'cod', 'comanda la locație: total 900, fără rând de reducere');

  const v900b = await voucher('suma', 900);
  await cart([BUNG]); await j('coupon&code=' + v900b);
  r = await checkout('', 'voucher-900');
  ok(r.order && near(r.order.total, 0) && r.order.status === 'processing' && near(r.order.fees[0] ? r.order.fees[0].total : 0, -225) && near(r.order.coupons[0] ? r.order.coupons[0].discount : 0, 675), 'comanda cu voucher 900 lei: early booking −225, voucher −675, total 0, „În procesare” fără plată (' + JSON.stringify(r.order && { total: r.order.total, status: r.order.status, coupons: r.order.coupons }) + ')');
  const vi = await j('couponinfo&code=' + v900b);
  ok(vi.usage === 1 && vi.status === 'folosit', 'voucherul de 900 lei e acum „folosit” (o singură folosire); cei 225 lei rămași nu se păstrează nicăieri');

  // ---------- M2. Finalizare prin Store API (pagina cu blocuri sau o cerere directă) ----------
  {
    const wpNonce = (await (await rq.get(BASE + '/wp-admin/admin-ajax.php?action=rest-nonce')).text()).trim();
    const H = { 'X-WP-Nonce': wpNonce };
    const co = (await (await rq.get(BASE + '/wp-json/wp/v2/pages?slug=checkout&context=edit', { headers: H })).json())[0];
    await rq.post(BASE + '/wp-json/wp/v2/pages/' + co.id, { headers: H, data: { content: '<!-- wp:woocommerce/checkout --><div class="wp-block-woocommerce-checkout wc-block-checkout is-loading"></div><!-- /wp:woocommerce/checkout -->' } });
    const addr = { first_name: 'Test', last_name: 'Client', address_1: 'Strada Test 1', city: 'Brasov', state: 'BV', postcode: '500001', country: 'RO', email: 'test@example.com', phone: '0700000000' };
    const storeCheckout = async (method) => {
      const r0 = await rq.get(BASE + '/wp-json/wc/store/v1/cart', { headers: H });
      const r = await rq.post(BASE + '/wp-json/wc/store/v1/checkout', { headers: { ...H, Nonce: r0.headers()['nonce'], 'Content-Type': 'application/json' }, data: JSON.stringify({ billing_address: addr, shipping_address: addr, payment_method: method }) });
      const body = await r.json().catch(() => ({}));
      return { status: r.status(), body, order: body.order_id ? await j('order&id=' + body.order_id) : null };
    };
    await cart([BUNG]); await j('pay&m=gi_test_card'); // în sesiune rămăsese plata online
    let sr = await storeCheckout('cod');
    ok(sr.order && near(sr.order.total, 900) && sr.order.fees.length === 0 && sr.order.payment === 'cod', 'Store API cu plata la locație (deși sesiunea spunea online): total 900, fără reducere (' + JSON.stringify(sr.order ? { total: sr.order.total, fees: sr.order.fees.length, payment: sr.order.payment } : { status: sr.status, body: JSON.stringify(sr.body).slice(0, 200) }) + ')');
    await cart([BUNG]); await j('pay&m=cod');
    sr = await storeCheckout('gi_test_card');
    ok(sr.order && near(sr.order.total, 675) && sr.order.fees.length === 1 && near(sr.order.fees[0].total, -225) && sr.order.meta && Number(sr.order.meta.procent) === 25, 'Store API cu plata online (deși sesiunea spunea la locație): 675, cu rândul −225 și treapta în comandă (' + JSON.stringify(sr.order ? { total: sr.order.total, fees: sr.order.fees.map((f) => f.total) } : { status: sr.status, body: JSON.stringify(sr.body).slice(0, 200) }) + ')');
    await j('pay&m=');
    await rq.post(BASE + '/wp-json/wp/v2/pages/' + co.id, { headers: H, data: { content: '[woocommerce_checkout]' } });
  }

  // ---------- N. Ecranul de setări ----------
  await page.goto(BASE + '/wp-admin/options-general.php?page=gi-early-booking', { waitUntil: 'networkidle' });
  let adm = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' '));
  ok(/Early booking/.test(adm) && /Ora României/.test(adm) && /Treptele/.test(adm) && /Bungalow \(probă EB\)/.test(adm), 'Setări → Early booking: starea, treptele, cazările găsite');
  if (SHOTS) { await page.screenshot({ path: path.join(SHOTS, '1-11-4-setari.png'), fullPage: true }); }
  await page.fill('input[name="gi_early_booking[tiers][0][percent]"]', 'abc');
  await page.click('#submit');
  await page.waitForLoadState('networkidle');
  adm = await page.evaluate(() => document.body.innerText.replace(/\s+/g, ' '));
  ok(/Treptele nu s-au schimbat/.test(adm) && (await page.inputValue('input[name="gi_early_booking[tiers][0][percent]"]')) === '25', 'treaptă greșită în formular: mesaj, iar treptele rămân cele de dinainte (25%)');
  await page.fill('input[name="gi_early_booking[tiers][0][percent]"]', '30');
  await page.click('#submit');
  await page.waitForLoadState('networkidle');
  ok((await page.inputValue('input[name="gi_early_booking[tiers][0][percent]"]')) === '30' && (await page.isChecked('input[name="gi_early_booking[enabled]"]')), 'treaptă bună: se salvează (30%); „Pornit” rămâne bifat');
  await page.uncheck('input[name="gi_early_booking[enabled]"]');
  await page.click('#submit');
  await page.waitForLoadState('networkidle');
  st = await cart([BUNG]);
  ok(!EB(st), 'debifat din formular: nicio reducere');
  // prețuri de referință peste 1000 de lei: rămân la fel după două salvări (fără separatorul de mii în câmp)
  const pb = 'input[name="gi_early_booking[prices][bungalow_weekend]"]';
  await page.fill(pb, '1.250'); await page.click('#submit'); await page.waitForLoadState('networkidle');
  const pb1 = await page.inputValue(pb);
  await page.click('#submit'); await page.waitForLoadState('networkidle');
  const pb2 = await page.inputValue(pb);
  await page.fill(pb, '67,50'); await page.click('#submit'); await page.waitForLoadState('networkidle');
  const pb3 = await page.inputValue(pb);
  ok(pb1 === '1250' && pb2 === '1250' && pb3 === '67,50', 'preț de referință „1.250” → 1250, la a doua salvare tot 1250; „67,50” rămâne 67,50 (' + [pb1, pb2, pb3].join(' / ') + ')');

  // ---------- curățenie și erori PHP ----------
  await rq.get(BASE + '/?gi_eb=opt&reset=1');
  await j('empty');
  const newLines = logLines().slice(phpBefore);
  const ours = newLines.filter((l) => /PHP (Fatal error|Parse error|Warning|Notice|Deprecated)|Uncaught/.test(l) && /gradina-ielelor-integration|gi-test-1-11-4/.test(l));
  ok(PHP_LOG ? ours.length === 0 : true, PHP_LOG ? 'fără erori PHP din plugin (' + ours.length + ')' + (ours.length ? ': ' + ours.slice(0, 3).join(' | ') : '') : 'jurnalul PHP nu a fost dat (GI_PHP_LOG)');
  await browser.close();
  console.log(failures ? '\n' + failures + ' verificări au picat' : '\nToate verificările au trecut');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error('EROARE:', e.message.split('\n')[0]); process.exit(1); });
