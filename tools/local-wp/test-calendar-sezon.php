<?php
define('ABSPATH', '/x/');
// Test fără WordPress pentru clasa GI_Booking_Window (funcțiile pure): php tools/local-wp/test-calendar-sezon.php
require __DIR__ . '/../../gradina-ielelor-integration/includes/class-gi-booking-window.php';
// Setările calendarului BRW, copiate de pe prima pagină live (29.11.2026; date publice), în jurul unui text de pagină.
$live = '<html><body><p>Formular</p><script id="ovabrw-frontend-js-extra">' . file_get_contents(__DIR__ . '/mu-plugins/gi-test-1-10-1-datepicker.js') . '</script><p>Sfârșit</p></body></html>';
$f = 0; $ok = function ($c, $m) use (&$f) { echo ($c ? '[OK]   ' : '[EȘEC] ') . $m . "\n"; if (!$c) $f++; };
$ok(GI_Booking_Window::normalize('1-5-2027') === '01-05-2027', 'normalize 1-5-2027');
$ok(GI_Booking_Window::normalize('01.05.2027') === '01-05-2027', 'normalize cu puncte');
$ok(GI_Booking_Window::normalize('31-04-2027') === '', 'zi inexistentă respinsă');
$ok(GI_Booking_Window::normalize('2027-05-01') === '', 'format ISO respins');
$ok(GI_Booking_Window::normalize('abc') === '' && GI_Booking_Window::normalize('') === '', 'text și gol');
$ok(GI_Booking_Window::sanitize('01-05-2027', '30-09-2027') === array('from' => '01-05-2027', 'to' => '30-09-2027'), 'fereastră bună');
$ok(GI_Booking_Window::sanitize('30-09-2027', '01-05-2027') === array('from' => '', 'to' => ''), 'fereastră întoarsă → goală');
$ok(GI_Booking_Window::sanitize('01-05-2027', '') === array('from' => '01-05-2027', 'to' => ''), 'doar prima zi');
// pe pagina reală de pe live (29.11.2026)
$out = GI_Booking_Window::rewrite($live, '01-05-2027', '30-09-2027', '29-11-2026');
$ok(strpos($out, '"LockPlugin":{"minDate":"01-05-2027","maxDate":"30-09-2027"') !== false, 'live: min 01-05-2027, max 30-09-2027');
$ok(strpos($out, '"startDate":"01-05-2027"') !== false && substr_count($out, '"startDate":""') === 0, 'live: startDate pus, niciun startDate gol rămas');
$ok(strlen($out) - strlen($live) === 10, 'live: pagina crește doar cu cei 10 octeți ai datei din startDate (' . (strlen($out) - strlen($live)) . ')');
$ok(substr_count($out, 'LockPlugin') === substr_count($live, 'LockPlugin'), 'live: același număr de blocuri LockPlugin');
// limitele BRW nu se lărgesc
$h = '"LockPlugin":{"minDate":"10-06-2027","maxDate":"20-08-2027","x":1},"startDate":"","y":2';
$o = GI_Booking_Window::rewrite($h, '01-05-2027', '30-09-2027', '29-11-2026');
$ok(strpos($o, '"minDate":"10-06-2027","maxDate":"20-08-2027"') !== false, 'limitele mai strânse ale BRW rămân');
$ok(strpos($o, '"startDate":"10-06-2027"') !== false, 'când limitele BRW sunt mai strânse, calendarul se deschide la prima zi PERMISĂ (10-06), nu la a noastră');
// în sezon: azi e după prima zi → nu se mai pune startDate, min rămâne cel de azi
$h2 = '"LockPlugin":{"minDate":"15-06-2027","maxDate":"31-12-2027"},"startDate":""';
$o2 = GI_Booking_Window::rewrite($h2, '01-05-2027', '30-09-2027', '15-06-2027');
$ok(strpos($o2, '"minDate":"15-06-2027","maxDate":"30-09-2027"') !== false && strpos($o2, '"startDate":""') !== false, 'în sezon: min = azi (BRW), max = 30-09, fără startDate');
// BRW fără limite
$o3 = GI_Booking_Window::rewrite('"LockPlugin":{"minDate":"","maxDate":""},"startDate":""', '01-05-2027', '30-09-2027', '29-11-2026');
$ok(strpos($o3, '"minDate":"01-05-2027","maxDate":"30-09-2027"') !== false, 'BRW fără limite: se pun ale noastre');
// nimic de schimbat
$ok(GI_Booking_Window::rewrite('<p>fără calendar</p>', '01-05-2027', '30-09-2027', '29-11-2026') === '<p>fără calendar</p>', 'pagină fără calendar rămâne neatinsă');
$ok(GI_Booking_Window::rewrite('"LockPlugin":{"minDate":"29-11-2026","maxDate":"31-12-2027"}', '01-05-2027', '30-09-2027', '29-11-2026') !== '', 'fără startDate în pagină: nu dă eroare');
$o4 = GI_Booking_Window::rewrite('"LockPlugin":{"minDate":"29-11-2026","maxDate":"31-12-2027"}' . str_repeat('x', 7000) . '"startDate":""', '01-05-2027', '30-09-2027', '29-11-2026');
$ok(strpos($o4, '"startDate":""') !== false, 'startDate prea departe (alt bloc): nu se atinge');
// format necunoscut (BRW cu d/m/Y sau m/d/Y): obiectul rămâne neatins
$u1 = '"format":"d/m/Y","LockPlugin":{"minDate":"29\/11\/2026","maxDate":"31\/12\/2027"},"startDate":""';
$ok(GI_Booking_Window::rewrite($u1, '01-05-2027', '30-09-2027', '29-11-2026') === $u1, 'format de dată necunoscut (d/m/Y): nu se atinge nimic');
$u2 = '"format":"m/d/Y","LockPlugin":{"minDate":"11/29/2026","maxDate":"12/31/2027"},"startDate":""';
$ok(GI_Booking_Window::rewrite($u2, '01-05-2027', '30-09-2027', '29-11-2026') === $u2, 'format m/d/Y: nu se atinge nimic');
$u3 = '"format":"Y-m-d","LockPlugin":{"minDate":"2026-11-29","maxDate":"2027-12-31"},"startDate":""';
$ok(GI_Booking_Window::rewrite($u3, '01-05-2027', '30-09-2027', '29-11-2026') === $u3, 'format Y-m-d: nu se atinge nimic');
$u4 = '"format":"d-m-Y","LockPlugin":{"minDate":"03/05/2027","maxDate":"31-12-2027"},"startDate":""';
$ok(GI_Booking_Window::rewrite($u4, '01-05-2027', '30-09-2027', '29-11-2026') === $u4, 'o limită BRW care nu se poate citi: obiectul nu se atinge');
// fereastră care ar da un calendar gol (trecerea în anul următor): nu se atinge
$e1 = '"format":"d-m-Y","LockPlugin":{"minDate":"29-11-2026","maxDate":"31-12-2027"},"startDate":""';
$ok(GI_Booking_Window::rewrite($e1, '01-05-2028', '30-09-2028', '29-11-2026') === $e1, 'fereastra e după limita BRW (min ar ajunge după max): nu se atinge');
$e2 = '"format":"d-m-Y","LockPlugin":{"minDate":"29-11-2026","maxDate":"31-12-2027"},"startDate":""';
$ok(GI_Booking_Window::rewrite($e2, '01-05-2028', '', '29-11-2026') === $e2, 'doar prima zi, după limita BRW: nu se atinge');
// mai multe obiecte în aceeași pagină: toate se strâng, fiecare cu startDate-ul lui
$m = '"format":"d-m-Y","LockPlugin":{"minDate":"29-11-2026","maxDate":"31-12-2027"},"startDate":"" ... "format":"d-m-Y","LockPlugin":{"minDate":"29-11-2026","maxDate":"31-12-2027"},"startDate":""';
$mo = GI_Booking_Window::rewrite($m, '01-05-2027', '30-09-2027', '29-11-2026');
$ok(substr_count($mo, '"minDate":"01-05-2027","maxDate":"30-09-2027"') === 2 && substr_count($mo, '"startDate":"01-05-2027"') === 2, 'două obiecte de setări: ambele strânse, ambele cu startDate');
// format potrivit scris: se aplică
$g = '"format":"d-m-Y","LockPlugin":{"minDate":"29-11-2026","maxDate":"31-12-2027"},"startDate":""';
$ok(strpos(GI_Booking_Window::rewrite($g, '01-05-2027', '30-09-2027', '29-11-2026'), '"minDate":"01-05-2027"') !== false, 'format d-m-Y: se aplică');
// ordinea cheilor: format după LockPlugin (nu se vede) → se aplică (BRW scrie formatul înainte)
// window(): sezonul trecut, fereastra întoarsă, câmpuri goale (cu opțiuni simulate)
function gi_options() { return $GLOBALS['gi_test_opts']; }
$GLOBALS['gi_test_opts'] = array('booking_from' => '01-05-2027', 'booking_to' => '30-09-2027');
$ok(GI_Booking_Window::window('29-11-2026') === array('from' => '01-05-2027', 'to' => '30-09-2027'), 'window(): sezon în viitor → fereastra');
$ok(GI_Booking_Window::window('30-09-2027') !== null, 'window(): chiar în ultima zi, încă se aplică');
$ok(GI_Booking_Window::window('01-10-2027') === null, 'window(): a doua zi după ultima zi → nimic (revine singur la normal)');
$GLOBALS['gi_test_opts'] = array('booking_from' => '30-09-2027', 'booking_to' => '01-05-2027');
$ok(GI_Booking_Window::window('29-11-2026') === null, 'window(): fereastră întoarsă → nimic');
$GLOBALS['gi_test_opts'] = array('booking_from' => '', 'booking_to' => '');
$ok(GI_Booking_Window::window('29-11-2026') === null, 'window(): câmpuri goale → nimic');
$GLOBALS['gi_test_opts'] = array('booking_from' => array('x'), 'booking_to' => 5);
$ok(GI_Booking_Window::window('29-11-2026') === null, 'window(): valori care nu sunt text → nimic, fără erori');
$GLOBALS['gi_test_opts'] = array('booking_from' => '01-05-2027', 'booking_to' => '');
$ok(GI_Booking_Window::window('15-06-2027') === array('from' => '01-05-2027', 'to' => ''), 'window(): doar prima zi → se aplică și după ea (BRW ține începutul de azi)');
echo $f ? "\n$f EȘECURI\n" : "\nToate au trecut.\n"; exit($f ? 1 : 0);
