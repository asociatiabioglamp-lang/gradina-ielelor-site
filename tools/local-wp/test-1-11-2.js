// Test pentru versiunea 1.11.2 („Vino să vezi Grădina pe viu” pe pagina unui loc din Grădină), pe WordPress local pornit pe 127.0.0.1:9400 (vezi tools/local-wp/README.md). NUMAI LOCAL.
// Are nevoie de mu-plugin-urile gi-test-1-10-0.php (creează pagina unui loc de probă) și gi-test-1-11-2.php. Variabile opționale: GI_BASE, GI_PHP_LOG, GI_SHOTS.
// Verifică: blocul apare sub textul paginii și ÎNAINTE de „Mai multe de văzut în Grădină” (cu titlu, text, buton „Verifică disponibilitatea” către rezervare, link „Cum e în Grădină”);
// sezonul apare numai dacă Glamping, Camping și Bungalow au același sezon în Setări (și fără punct dublu), iar textul din Setări e scris în pagină cu semnele speciale înlocuite (nu ca HTML);
// cine vine din codul QR din teren (utm_source=qr) vede „Rămâi mai mult în Grădină”, fără „Cum e în Grădină”; nu apare când pagina e deschisă din plată (?din=plata) și nu se printează;
// pe 5 ecrane: se vede, fără derulare pe orizontală, butonul și linkul ușor de atins (≥ 44 px), pe telefon cât lățimea blocului, pe ecran mare cât coloana de text;
// butonul fix „Rezervă” de jos (.mobile-booking-cta) se retrage cât timp invitația e pe ecran; fără erori JavaScript; fără erori PHP.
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
  const p2 = (await j('/?gi_test=c1112_punct2')).punct2; // al doilea loc: apare secțiunea „Mai multe de văzut în Grădină”
  const take = (h) => (h.match(/<section class="gi-punct-vino"[\s\S]*?<\/section>/) || [''])[0];
  const page = async (u) => (await rq.get(u)).text();
  await j('/?gi_test=c1112_sezon&v=reset');
  const html = await page(punct);
  const block = take(html);
  ok(block.includes('Vino să vezi Grădina pe viu') && block.includes('Sâmbăta de Sus') && block.includes('Făgăraș'), 'pagina unui loc: blocul „Vino să vezi Grădina pe viu” e sub text, cu locul (Sâmbăta de Sus, Făgăraș)');
  ok(/<a class="button button-primary" href="[^"]*#rezervare" data-gi-book>Verifică disponibilitatea<\/a>/.test(block), 'butonul „Verifică disponibilitatea” duce la rezervare (#rezervare) și poartă data-gi-book (butonul fix de jos se retrage când se vede)');
  ok(/href="[^"]*despre-noi[^"]*">Cum e în Grădină<\/a>/.test(block), 'linkul „Cum e în Grădină” duce la Despre noi');
  ok(/Sezonul: 1 mai – 30 septembrie\./.test(block) && !/\.\./.test(block), 'sezonul din Setări apare (1 mai – 30 septembrie), cu un singur punct');
  const order = [html.indexOf('gi-punct-body'), html.indexOf('<section class="gi-punct-vino"'), html.indexOf('gi-content-end')];
  ok(order[0] > 0 && order[0] < order[1] && order[1] < order[2], 'ordinea: textul paginii, apoi invitația, apoi „Înapoi la rezervare” de la capăt');
  const o1 = [html.indexOf('<section class="gi-punct-vino"'), html.indexOf('<section class="gi-punct-altele"')];
  ok(o1[1] > 0 && o1[0] > 0 && o1[0] < o1[1], 'cu al doilea loc în Grădină: invitația vine înaintea secțiunii „Mai multe de văzut în Grădină”');
  ok(!/<aside class="gi-punct-vino"/.test(html) && /aria-labelledby="vino-titlu"/.test(block), 'blocul e o secțiune cu titlu legat (nu „aside”)');

  await j('/?gi_test=c1112_sezon&v=');
  const b2 = take(await page(punct));
  ok(b2 && !/Sezonul:/.test(b2) && /Poți rămâne peste noapte/.test(b2), 'fără sezon în Setări: blocul rămâne, fără propoziția cu sezonul');
  await j('/?gi_test=c1112_sezon&v=' + encodeURIComponent('1 mai – 30 sept') + '&vc=' + encodeURIComponent('15 mai – 15 sept'));
  const b3 = take(await page(punct));
  ok(b3 && !/Sezonul:/.test(b3), 'Glamping și Camping cu sezoane diferite: nu se spune niciun sezon (nu alegem unul în locul celuilalt)');
  await j('/?gi_test=c1112_sezon&v=' + encodeURIComponent('1 mai – 30 sept') + '&vb=');
  const b4 = take(await page(punct));
  ok(b4 && !/Sezonul:/.test(b4), 'Bungalow fără sezon în Setări: nu se spune niciun sezon');
  await j('/?gi_test=c1112_sezon&v=' + encodeURIComponent('1 mai – 30 sept.'));
  const b5 = take(await page(punct));
  ok(/Sezonul: 1 mai – 30 sept\.<\/p>/.test(b5) && !/\.\./.test(b5), 'sezon scris cu punct la sfârșit în Setări: în pagină un singur punct');
  await j('/?gi_test=c1112_sezon&v=' + encodeURIComponent('<b>1 mai</b> – 30 sept & "x"'));
  const h6 = await page(punct);
  const b6 = take(h6);
  ok(b6.includes('Sezonul: &lt;b&gt;1 mai&lt;/b&gt; – 30 sept &amp; &quot;x&quot;.') && !/<b>1 mai<\/b>/.test(h6), 'sezonul scris cu etichete HTML și semne speciale: în pagină apare ca text (&lt;b&gt;, &amp;, &quot;), nu ca HTML');
  await j('/?gi_test=c1112_sezon&v=reset');

  const qr = await page(punct + (punct.includes('?') ? '&' : '?') + 'utm_source=qr&utm_medium=print&utm_campaign=gradina');
  const bq = take(qr);
  ok(/<h2 id="vino-titlu">Rămâi mai mult în Grădină<\/h2>/.test(bq) && !/Cum e în Grădină/.test(bq) && /data-gi-book>Verifică disponibilitatea<\/a>/.test(bq), 'cine vine din codul QR din teren (utm_source=qr): „Rămâi mai mult în Grădină”, cu butonul de rezervare, fără „Cum e în Grădină”');
  const nq = take(await page(punct + (punct.includes('?') ? '&' : '?') + 'utm_source=google'));
  ok(/Vino să vezi Grădina pe viu/.test(nq) && /Cum e în Grădină/.test(nq), 'alte surse (utm_source=google): textul obișnuit „Vino să vezi Grădina pe viu”');
  const h4 = await page(punct + (punct.includes('?') ? '&' : '?') + 'din=plata');
  ok(!/gi-punct-vino/.test(h4) && /Înapoi la plată/.test(h4), 'deschisă din plată (?din=plata): invitația nu apare, rămâne „Înapoi la plată”');
  ok(p2 && (await page(p2)).includes('<section class="gi-punct-vino"'), 'invitația apare și pe celălalt loc de probă');

  const SIZES = { 'telefon îngust': [320, 640, true], telefon: [390, 844, true], 'telefon mare': [430, 932, true], tabletă: [820, 1180, false], calculator: [1440, 900, false] };
  for (const [name, [w, h, mob]] of Object.entries(SIZES)) {
    const ctx = await browser.newContext({ viewport: { width: w, height: h }, isMobile: mob, hasTouch: mob });
    await ctx.addCookies([{ name: 'gi_consent', value: '1%3A0%3A0', url: BASE }]);
    const p = await ctx.newPage(); const errs = []; p.on('pageerror', (e) => errs.push(e.message));
    await p.goto(punct, { waitUntil: 'load' }); await p.waitForTimeout(700);
    const el = p.locator('.gi-punct-vino'); await el.scrollIntoViewIfNeeded(); await p.waitForTimeout(500);
    const m = await p.evaluate(() => {
      const b = document.querySelector('.gi-punct-vino'); const btn = b.querySelector('.button'); const lnk = b.querySelector('.gi-text-link'); const r = b.getBoundingClientRect(); const rb = btn.getBoundingClientRect();
      const col = document.querySelector('.gi-content-body').getBoundingClientRect();
      const cta = document.querySelector('.mobile-booking-cta');
      const cs = cta ? getComputedStyle(cta) : null;
      const ctaShown = !!cta && cs.display !== 'none' && cs.visibility !== 'hidden' && cs.opacity !== '0' && cta.getBoundingClientRect().height > 0;
      const cr = cta ? cta.getBoundingClientRect() : null;
      const overlap = ctaShown && cr.top < r.bottom && cr.bottom > r.top && cr.left < r.right && cr.right > r.left;
      return { visible: r.height > 40 && r.width > 100, hscroll: document.documentElement.scrollWidth > innerWidth + 1, btnH: Math.round(rb.height), btnW: Math.round(rb.width), linkH: lnk ? Math.round(lnk.getBoundingClientRect().height) : 0,
        blockW: Math.round(r.width), colW: Math.round(col.width), sameCol: Math.abs(r.left - col.left) < 2 && Math.abs(r.width - col.width) < 2, hasCta: !!cta, managed: !!cta && cta.classList.contains('is-managed'), ctaVisibleClass: !!cta && cta.classList.contains('is-visible'), ctaShown, overlap }; });
    ok(m.visible && !m.hscroll && m.btnH >= 44 && m.linkH >= 44 && errs.length === 0 && (!mob || w > 400 || m.btnW >= m.blockW * 0.8), 'pe ' + name + ': invitația se vede, fără derulare pe orizontală, butonul ' + m.btnW + '×' + m.btnH + ' px, linkul ' + m.linkH + ' px (bloc ' + m.blockW + ' px)' + (errs.length ? ' (eroare JS: ' + errs[0] + ')' : ''));
    ok(m.sameCol, 'pe ' + name + ': invitația are lățimea și poziția coloanei de text (' + m.blockW + ' px față de ' + m.colW + ' px)');
    ok(!m.overlap && (!m.managed || !m.ctaVisibleClass), 'pe ' + name + ': butonul fix „Rezervă” ' + (m.hasCta ? (m.managed ? 'se retrage cât timp invitația e pe ecran' : 'nu e gestionat de script') : 'nu există') + ' și nu acoperă invitația');
    if (SHOTS && (name === 'telefon' || name === 'calculator')) { await el.screenshot({ path: SHOTS + '/vino-' + name.replace(/ /g, '-') + '.png' }); await p.screenshot({ path: SHOTS + '/pagina-loc-' + name.replace(/ /g, '-') + '.png', fullPage: true }); }
    if (name === 'calculator') {
      await p.emulateMedia({ media: 'print' });
      ok(await p.evaluate(() => getComputedStyle(document.querySelector('.gi-punct-vino')).display === 'none'), 'la printare invitația nu apare');
    }
    await ctx.close();
  }
  // Proba adevărată pentru butonul fix: aceeași pagină, cu și fără atributul data-gi-book de pe butonul din invitație. Un spațiu mare sub invitație ține subsolul și „Înapoi la rezervare” departe de ecran.
  // Cu atributul, butonul fix trebuie să se retragă cât se vede invitația; fără el ar rămâne pe ecran (deci retragerea vine de la butonul din invitație, nu din întâmplare).
  for (const withAttr of [true, false]) {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
    await ctx.addCookies([{ name: 'gi_consent', value: '1%3A0%3A0', url: BASE }]);
    if (!withAttr) {
      await ctx.route(punct, async (route) => {
        const resp = await route.fetch(); const body = (await resp.text()).replace(/(class="button button-primary" href="[^"]*#rezervare") data-gi-book>Verifică disponibilitatea/, '$1>Verifică disponibilitatea');
        await route.fulfill({ response: resp, body });
      });
    }
    const p = await ctx.newPage();
    await p.goto(punct, { waitUntil: 'load' }); await p.waitForTimeout(700);
    await p.evaluate(() => { const sp = document.createElement('div'); sp.style.height = '3000px'; document.querySelector('.gi-punct-vino').after(sp); });
    const hasAttr = await p.evaluate(() => document.querySelector('.gi-punct-vino .button').hasAttribute('data-gi-book'));
    await p.evaluate(() => document.querySelector('.gi-punct-vino').scrollIntoView({ block: 'center' })); await p.waitForTimeout(800);
    const vis = await p.evaluate(() => { const c = document.querySelector('.mobile-booking-cta'); const b = document.querySelector('.gi-punct-vino').getBoundingClientRect(); return { managed: !!c && c.classList.contains('is-managed'), shown: !!c && c.classList.contains('is-visible'), blockOnScreen: b.top < innerHeight && b.bottom > 0 }; });
    ok(hasAttr === withAttr && vis.managed && vis.blockOnScreen && vis.shown === !withAttr, 'telefon, proba butonului fix ' + (withAttr ? 'cu' : 'fără') + ' data-gi-book pe butonul din invitație: invitația e pe ecran, butonul fix ' + (vis.shown ? 'rămâne pe ecran' : 'se retrage') + (withAttr ? ' (așteptat: se retrage)' : ' (așteptat: rămâne, ca martor)'));
    await ctx.close();
  }
  await j('/?gi_test=c1112_sezon&v=reset');
  ok(logLines() === phpBefore, 'fără erori PHP noi în jurnal (' + (logLines() - phpBefore) + ')');
  await browser.close();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările au trecut.');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
