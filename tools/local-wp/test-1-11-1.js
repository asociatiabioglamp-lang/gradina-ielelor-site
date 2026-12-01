// Test pentru versiunea 1.11.1 (cookie-urile trimise de SERVER, ca `_fbp` de pe live, nu pleacă fără acord), pe WordPress local pornit pe 127.0.0.1:9400 (vezi tools/local-wp/README.md).
// NUMAI LOCAL. Are nevoie de mu-plugin-ul gi-test-1-11-1.php (în wp-content/mu-plugins). Variabile opționale: GI_BASE.
// Trimite cereri cu diferite alegeri de cookie-uri (`gi_consent`) și citește antetele `Set-Cookie` ale răspunsului: pleacă numai ce e permis; cookie-urile necesare rămân mereu;
// cu bannerul oprit pleacă toate (revenire la comportamentul de dinainte); administrarea nu e atinsă.
const { request } = require('playwright');
const BASE = process.env.GI_BASE || 'http://127.0.0.1:9400';
if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) { console.error('Refuz să rulez pe ' + BASE + ': testul e numai pentru WordPress-ul local.'); process.exit(2); }
let failures = 0;
function ok(c, t) { console.log((c ? '[OK]     ' : '[EROARE] ') + t); if (!c) { failures++; } }
const names = (resp) => resp.headersArray().filter((h) => h.name.toLowerCase() === 'set-cookie').map((h) => decodeURIComponent(h.value.split('=')[0]));
const only = (list) => list.filter((n) => /^(_fbp|_fbc|_gcl_au|_ga|gi_test_necesar)$/.test(n)).sort();
const NEC = ['gi_test_necesar'];
const STATS = ['_ga'];
const MKT = ['_fbc', '_fbp', '_gcl_au'];

(async () => {
  const api = await request.newContext();
  const cfg = async (q) => (await api.get(BASE + '/?gi_test=c1111_cfg&' + q)).json();
  const init = await cfg('');
  const st = await cfg('on=1&consent=1');
  ok(st.on && st.consent_enabled === 1, 'pregătire: serverul de probă trimite cookie-uri de marketing și de statistică; bannerul pornit (versiunea pluginului ' + st.versiune + ')');
  const call = async (path, cookie) => {
    const rq = await request.newContext({ extraHTTPHeaders: cookie === null ? {} : { Cookie: cookie } });
    const r = await rq.get(BASE + path, { maxRedirects: 0 });
    const out = { status: r.status(), set: only(names(r)), all: names(r) };
    await rq.dispose();
    return out;
  };
  const eq = (a, b) => JSON.stringify([...a].sort()) === JSON.stringify([...b].sort());

  for (const path of ['/glamping/', '/']) {
    const label = path === '/' ? 'prima pagină' : 'Glamping';
    let r = await call(path, null);
    ok(r.status === 200 && eq(r.set, NEC), label + ', fără alegere: pleacă numai cookie-ul necesar (' + r.set.join(', ') + ')');
    r = await call(path, 'gi_consent=1%3A0%3A0');
    ok(eq(r.set, NEC), label + ', „Refuz” (1:0:0): pleacă numai cookie-ul necesar (' + r.set.join(', ') + ')');
    r = await call(path, 'gi_consent=1%3A1%3A0');
    ok(eq(r.set, [...NEC, ...STATS]), label + ', numai statistici (1:1:0): pleacă `_ga` și cel necesar, nu și marketingul (' + r.set.join(', ') + ')');
    r = await call(path, 'gi_consent=1%3A0%3A1');
    ok(eq(r.set, [...NEC, ...MKT]), label + ', numai marketing (1:0:1): pleacă `_fbp`, `_fbc`, `_gcl_au` și cel necesar, nu și `_ga` (' + r.set.join(', ') + ')');
    r = await call(path, 'gi_consent=1%3A1%3A1');
    ok(eq(r.set, [...NEC, ...STATS, ...MKT]), label + ', „Accept toate” (1:1:1): pleacă toate (' + r.set.join(', ') + ')');
  }
  let r = await call('/glamping/', 'gi_consent=2%3A1%3A1');
  ok(eq(r.set, NEC), 'altă versiune a alegerii (2:1:1): se socotește fără acord (' + r.set.join(', ') + ')');
  r = await call('/glamping/', 'gi_consent=1%3A9%3A9');
  ok(eq(r.set, NEC), 'cookie de alegere stricat (1:9:9): fără acord (' + r.set.join(', ') + ')');
  r = await call('/glamping/', 'gi_consent=ceva');
  ok(eq(r.set, NEC), 'cookie de alegere cu text oarecare: fără acord (' + r.set.join(', ') + ')');
  r = await call('/wp-login.php', null);
  ok(eq(r.set, NEC) && r.all.includes('wordpress_test_cookie'), 'pagina de intrare WordPress: marketingul nu pleacă, iar cookie-ul propriu WordPress (`wordpress_test_cookie`) rămâne (' + r.all.join(', ') + ')');
  r = await call('/wp-admin/admin-ajax.php?action=nu_exista', null);
  ok(eq(r.set, NEC), 'admin-ajax (chemat și de vizitatori din pagini publice): marketingul nu pleacă (' + r.set.join(', ') + ')');
  r = await call('/wp-admin/', null);
  ok(r.status === 302 && eq(r.set, [...NEC, ...STATS, ...MKT]), 'un ecran real de administrare (redirecționat la autentificare) nu e atins: pleacă toate (' + r.status + ': ' + r.set.join(', ') + ')');

  await cfg('consent=0');
  r = await call('/glamping/', null);
  ok(eq(r.set, [...NEC, ...STATS, ...MKT]), 'bannerul oprit din Setări: pleacă toate (revenire la comportamentul de dinainte)');
  await cfg('consent=1');
  r = await call('/glamping/', null);
  ok(eq(r.set, NEC), 'bannerul pornit la loc: din nou numai cookie-ul necesar');

  // pagina rămâne întreagă
  const rq = await request.newContext();
  const html = await (await rq.get(BASE + '/glamping/')).text();
  ok(/id="gi-cookie"/.test(html) && /<\/html>\s*$/i.test(html.trim()), 'pagina Glamping rămâne întreagă, cu bannerul');
  await rq.dispose();

  await cfg('on=0&consent=' + init.consent_enabled);
  const fin = await cfg('');
  ok(!fin.on, 'la sfârșit: steagul de probă oprit');
  await api.dispose();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările au trecut.');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
