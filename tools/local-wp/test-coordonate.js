// Test pentru coordonatele porții (proprietarul, 18.12.2026: 45.71818, 24.81233), pe WordPress local pornit pe 127.0.0.1:9400 (vezi tools/local-wp/README.md). NUMAI LOCAL.
// Verifică: butonul „Deschide în Google Maps” din secțiunea „Cum ajungi” a fiecărei pagini de ofertă duce la coordonate (nu la căutarea după nume,
// care cade pe ce pin are Google), pagina Contact (textul ei din content/pagini/contact.html, pus în WordPress de „Pregătește paginile”) la fel,
// linkul „Sâmbăta de Sus, Brașov” din subsol (pe toate paginile pluginului) la fel, cu telefonul și emailurile de pe același rând neschimbate (proprietarul: coordonatele porții peste tot),
// adresa se citește corect (query = „45.71818,24.81233”), iar sursa pluginului nu mai are nicăieri căutarea după nume.
// Coordonatele din datele structurate (Organizație → geo) se verifică în test-1-3-14.js. Variabile opționale: GI_BASE, GI_PHP_LOG.
const fs = require('fs');
const path = require('path');
const { request } = require('playwright');
const BASE = process.env.GI_BASE || 'http://127.0.0.1:9400';
if (!/^https?:\/\/(127\.0\.0\.1|localhost)(:\d+)?$/.test(BASE)) { console.error('Refuz să rulez pe ' + BASE + ': testul e numai pentru WordPress-ul local.'); process.exit(2); }
const PHP_LOG = process.env.GI_PHP_LOG || '';
let failures = 0;
function ok(c, t) { console.log((c ? '[OK]     ' : '[EROARE] ') + t); if (!c) { failures++; } }
const logText = () => { try { return PHP_LOG ? fs.readFileSync(PHP_LOG, 'utf8') : ''; } catch (e) { return ''; } };

const COORD = 'https://www.google.com/maps/search/?api=1&query=45.71818%2C24.81233';
const BY_NAME = /maps\/search\/\?api=1&(?:amp;)?query=Gradina\+Ielelor/;
const decode = (h) => h.replace(/&amp;/g, '&');
const mapsLinks = (html) => (html.match(/href="https:\/\/www\.google\.com\/maps\/[^"]*"/g) || []).map((m) => decode(m.slice(6, -1)));

(async () => {
  const logBefore = logText().length;
  const rq = await request.newContext({ baseURL: BASE });
  const get = async (u) => { const r = await rq.get(u, { maxRedirects: 5 }); return { status: r.status(), html: await r.text() }; };

  // Adresa însăși: Google Maps primește perechea latitudine, longitudine
  const u = new URL(COORD);
  ok(u.searchParams.get('api') === '1' && u.searchParams.get('query') === '45.71818,24.81233', 'adresa Google Maps: query = „45.71818,24.81233” (' + COORD + ')');

  // Paginile ofertelor: secțiunea „Cum ajungi”
  for (const slug of ['glamping', 'bungalow', 'camping', 'festivaluri-si-tabere', 'evenimente-private']) {
    const p = await get('/' + slug + '/');
    const loc = (p.html.match(/<section class="gi-location[\s\S]*?<\/section>/) || [''])[0];
    const links = mapsLinks(loc);
    ok(p.status === 200 && links.length === 1 && links[0] === COORD && !BY_NAME.test(loc), slug + ': „Deschide în Google Maps” duce la coordonatele porții (' + (links.join(' ') || 'niciun link') + ')');
  }

  // Pagina Contact (local: textul din gi-local-setup.php, aceeași copie ca content/pagini/contact.html)
  const c = await get('/contact/');
  const main = (c.html.match(/<main[\s\S]*?<\/main>/) || [c.html])[0];
  const cl = mapsLinks(main);
  ok(c.status === 200 && cl.length === 1 && cl[0] === COORD && !BY_NAME.test(main), 'Contact: „Deschide în Google Maps” duce la coordonatele porții (' + (cl.join(' ') || 'niciun link') + ')');
  ok(/target="_blank"/.test((main.match(/<a [^>]*google\.com\/maps[^>]*>/) || [''])[0]) && /rel="noreferrer noopener"/.test(main), 'Contact: linkul se deschide în alt tab, cu rel="noreferrer noopener"');

  // Subsolul (templates/parts/footer.php), pe prima pagină, pe paginile ofertelor și pe Contact: „Sâmbăta de Sus, Brașov” duce la coordonate;
  // telefonul și emailurile de pe același rând rămân cum erau
  for (const pg of ['/', '/glamping/', '/bungalow/', '/camping/', '/festivaluri-si-tabere/', '/evenimente-private/', '/contact/']) {
    const r = await get(pg);
    const foot = (r.html.match(/<footer class="site-footer[\s\S]*?<\/footer>/) || [''])[0];
    const fl = mapsLinks(foot);
    const addr = (foot.match(/<a href="https:\/\/www\.google\.com\/maps\/[^"]*"[^>]*>[\s\S]*?<\/a>/) || [''])[0];
    ok(r.status === 200 && fl.length === 1 && fl[0] === COORD && /Sâmbăta de Sus, Brașov<\/a>$/.test(addr) && /target="_blank" rel="noopener noreferrer"/.test(addr) && !BY_NAME.test(foot),
      'subsol ' + pg + ': „Sâmbăta de Sus, Brașov” duce la coordonatele porții, în alt tab (' + (fl.join(' ') || 'niciun link') + ')');
    ok(/<a href="tel:\+40721333164">[\s\S]*?\+40 721 333 164<\/a>/.test(foot) && /<a href="mailto:rezervari@gradina-ielelor\.ro">/.test(foot) && /<a href="mailto:office@gradina-ielelor\.ro">/.test(foot),
      'subsol ' + pg + ': telefonul (+40 721 333 164) și emailurile de pe același rând au rămas neschimbate');
  }

  // Sursa: contact.html (copiată în WordPress de „Pregătește paginile”) și copia de test
  const root = path.join(__dirname, '..', '..');
  const contactSrc = fs.readFileSync(path.join(root, 'gradina-ielelor-integration', 'content', 'pagini', 'contact.html'), 'utf8');
  const setupSrc = fs.readFileSync(path.join(__dirname, 'mu-plugins', 'gi-local-setup.php'), 'utf8');
  ok(mapsLinks(contactSrc).length === 1 && mapsLinks(contactSrc)[0] === COORD && !BY_NAME.test(contactSrc), 'content/pagini/contact.html: linkul cu coordonate');
  ok(mapsLinks(setupSrc).length === 1 && mapsLinks(setupSrc)[0] === COORD, 'gi-local-setup.php (copia locală a paginii Contact): linkul cu coordonate');

  // Sursa subsolului: un singur link de hartă, cu coordonate; rândul păstrează telefonul și emailurile
  const footSrc = fs.readFileSync(path.join(root, 'gradina-ielelor-integration', 'templates', 'parts', 'footer.php'), 'utf8');
  const footRow = footSrc.split('\n').find((l) => l.includes('maps/search')) || '';
  ok(mapsLinks(footSrc).length === 1 && mapsLinks(footSrc)[0] === COORD && footRow.includes('<a href="tel:+40721333164">') && footRow.includes(' +40 721 333 164</a>') && footRow.includes('> Sâmbăta de Sus, Brașov</a>'),
    'templates/parts/footer.php: linkul cu coordonate; pe același rând, telefonul și textul „Sâmbăta de Sus, Brașov” neschimbate');

  // Scanare: căutarea după nume nu mai e nicăieri în plugin (proprietarul: coordonatele porții peste tot)
  const plug = path.join(root, 'gradina-ielelor-integration');
  const walk = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? walk(path.join(d, e.name)) : [path.join(d, e.name)]));
  const left = walk(plug).filter((f) => /\.(php|html|js)$/.test(f) && BY_NAME.test(fs.readFileSync(f, 'utf8'))).map((f) => path.relative(plug, f));
  ok(left.length === 0, 'sursa pluginului: nicio căutare după nume în Google Maps' + (left.length ? ' (a rămas în: ' + left.join(', ') + ')' : ''));

  const newLog = logText().slice(logBefore).split('\n').filter((l) => /PHP (Fatal error|Parse error|Warning|Notice|Deprecated)|Uncaught/.test(l) && /gradina-ielelor-integration/.test(l));
  ok(PHP_LOG ? newLog.length === 0 : true, PHP_LOG ? 'fără erori PHP din plugin (' + newLog.length + ')' : 'jurnalul PHP nu a fost dat (GI_PHP_LOG)');
  await rq.dispose();
  console.log(failures ? '\n' + failures + ' verificări au picat.' : '\nToate verificările au trecut.');
  process.exit(failures ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(1); });
