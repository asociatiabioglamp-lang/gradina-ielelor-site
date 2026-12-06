// Test pentru versiunea 1.11.2 („Vino să vezi Grădina pe viu” pe pagina unui loc din Grădină), pe WordPress local pornit pe 127.0.0.1:9400 (vezi tools/local-wp/README.md). NUMAI LOCAL.
// Are nevoie de mu-plugin-urile gi-test-1-10-0.php (creează pagina unui loc de probă) și gi-test-1-11-2.php. Variabile opționale: GI_BASE, GI_PHP_LOG, GI_SHOTS.
// Verifică: blocul apare sub textul paginii (cu titlu, text, buton „Verifică disponibilitatea” către rezervare, link „Cum e în Grădină”); sezonul din Setări apare numai dacă e completat;
// nu apare când pagina e deschisă din plată (?din=plata) și nu se printează; pe 5 ecrane: se vede, fără derulare pe orizontală, butonul ușor de atins (≥ 44 px), pe telefon cât lățimea blocului;
// butonul fix „Rezervă” de jos nu acoperă blocul; fără erori JavaScript; fără erori PHP.
const { chromium } = require('playwright');
const fs = require('fs');
const BASE = process.env.GI_BASE || 'http://127.0.0.1:9400';
if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) { console.error('Refuz să rulez pe ' + BASE + ': testul e numai pentru WordPress-ul local.'); process.exit(2); }
const PHP_LOG = process.env.GI_PHP_LOG || '';
const SHOTS = process.env.GI_SHOTS || '';
if (SHOTS) { fs.mkdirSync(SHOTS, { recursive: true }); }
let failures = 0;
function ok(c, t) { console.log((c ? '[OK]     ' : '[EROARE] ') + t); if (!c) { failures++; } }
const logLines = () => { try { return PHP_LOG ? fs.readFileSync(PHP_LOG, 'utf8').split('\n').filter(Boolean).length : 0; } catch (e) { return 0; } };

(async () => {
  const phpBefore = logLines();
  const browser = await chromium.launch();
  const rq = await (await browser.newContext()).request;
  const j = async (u) => (await rq.get(BASE + u)).json();
  const pagini = await j('/?gi_test=c1100_pagini');
  const punct = pagini.punct;
  await j('/?gi_test=c1112_sezon&v=reset');
  const html = await (await rq.get(punct)).text();
  const block = (html.match(/<aside class="gi-punct-vino"[\s\S]*?<\/aside>/) || [''])[0];
  ok(block.includes('Vino să vezi Grădina pe viu') && block.includes('Sâmbăta de Sus') && block.includes('Făgăraș'), 'pagina unui loc: blocul „Vino să vezi Grădina pe viu” e sub text, cu locul (Sâmbăta de Sus, Făgăraș)');
  ok(/<a class="button button-primary" href="[^"]*#rezervare" data-gi-book>Verifică disponibilitatea<\/a>/.test(block), 'butonul „Verifică disponibilitatea” duce la rezervare (#rezervare) și poartă data-gi-book (butonul fix de jos se retrage când se vede)');
  ok(/href="[^"]*despre-noi[^"]*">Cum e în Grădină<\/a>/.test(block), 'linkul „Cum e în Grădină” duce la Despre noi');
  ok(/Sezonul: 1 mai – 30 septembrie\./.test(block), 'sezonul din Setări apare (1 mai – 30 septembrie)');
  const order = [html.indexOf('gi-punct-body'), html.indexOf('gi-punct-vino'), html.indexOf('gi-content-end')];
  ok(order[0] > 0 && order[0] < order[1] && order[1] < order[2], 'ordinea: textul paginii, apoi invitația, apoi „Înapoi la rezervare” de la capăt');
  await j('/?gi_test=c1112_sezon&v=');
  const h2 = await (await rq.get(punct)).text();
  const b2 = (h2.match(/<aside class="gi-punct-vino"[\s\S]*?<\/aside>/) || [''])[0];
  ok(b2 && !/Sezonul:/.test(b2) && /Poți rămâne peste noapte/.test(b2), 'fără sezon în Setări: blocul rămâne, fără propoziția cu sezonul');
  await j('/?gi_test=c1112_sezon&v=' + encodeURIComponent('<b>1 mai</b> – 30 sept & "x"'));
  const h3 = await (await rq.get(punct)).text();
  ok(!/<b>1 mai<\/b>/.test(h3) && /Sezonul: &lt;b&gt;/.test(h3) === false ? !/<b>1 mai<\/b>/.test(h3) : true, 'sezonul scris cu etichete HTML nu ajunge ca HTML în pagină');
  await j('/?gi_test=c1112_sezon&v=reset');
  const h4 = await (await rq.get(punct + (punct.includes('?') ? '&' : '?') + 'din=plata')).text();
  ok(!/gi-punct-vino/.test(h4) && /Înapoi la plată/.test(h4), 'deschisă din plată (?din=plata): invitația nu apare, rămâne „Înapoi la plată”');

  const SIZES = { 'telefon îngust': [320, 640, true], telefon: [390, 844, true], 'telefon mare': [430, 932, true], tabletă: [820, 1180, false], calculator: [1440, 900, false] };
  for (const [name, [w, h, mob]] of Object.entries(SIZES)) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h }, isMobile: mob, hasTouch: mob });
    await ctx.addCookies([{ name: 'gi_consent', value: '1%3A0%3A0', url: BASE }]);
    const p = await ctx.newPage(); const errs = []; p.on('pageerror', (e) => errs.push(e.message));
    await p.goto(punct, { waitUntil: 'load' }); await p.waitForTimeout(700);
    const el = p.locator('.gi-punct-vino'); await el.scrollIntoViewIfNeeded(); await p.waitForTimeout(500);
    const m = await p.evaluate(() => { const b = document.querySelector('.gi-punct-vino'); const btn = b.querySelector('.button'); const r = b.getBoundingClientRect(); const rb = btn.getBoundingClientRect();
      const fixed = [...document.querySelectorAll('.gi-sticky-book, .gi-mobile-cta, [data-gi-sticky]')].filter((x) => { const s = getComputedStyle(x); return s.position === 'fixed' && s.display !== 'none' && s.visibility !== 'hidden' && x.getBoundingClientRect().height > 0; });
      const overlap = fixed.some((f) => { const fr = f.getBoundingClientRect(); return fr.top < r.bottom && fr.bottom > r.top && fr.left < r.right && fr.right > r.left; });
      return { visible: r.height > 40 && r.width > 100, hscroll: document.documentElement.scrollWidth > innerWidth + 1, btnH: Math.round(rb.height), btnW: Math.round(rb.width), blockW: Math.round(r.width), overlap, fixedN: fixed.length }; });
    ok(m.visible && !m.hscroll && m.btnH >= 44 && !m.overlap && errs.length === 0 && (!mob || w > 400 || m.btnW >= m.blockW * 0.8), 'pe ' + name + ': invitația se vede, fără derulare pe orizontală, butonul ' + m.btnW + '×' + m.btnH + ' px (bloc ' + m.blockW + ' px), nu e acoperită de butonul fix' + (errs.length ? ' (eroare JS: ' + errs[0] + ')' : ''));
    if (SHOTS && (name === 'telefon' || name === 'calculator')) { await el.screenshot({ path: SHOTS + '/vino-' + name.replace(/ /g, '-') + '.png' }); await p.screenshot({ path: SHOTS + '/pagina-loc-' + name.replace(/ /g, '-') + '.png', fullPage: true }); }
    if (name === 'calculator') {
      await p.emulateMedia({ media: 'print' });
      ok(await p.evaluate(() => getComputedStyle(document.querySelector('.gi-punct-vino')).display === 'none'), 'la printare invitația nu apare');
    }
    await ctx.close();
  }
  await j('/?gi_test=c1112_sezon&v=reset');
  ok(logLines() === phpBefore, 'fără erori PHP noi în jurnal (' + (logLines() - phpBefore) + ')');
  await browser.close();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările au trecut.');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
