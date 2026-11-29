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
$ok(strpos($o, '"startDate":"01-05-2027"') !== false, 'startDate pus și când limitele BRW sunt mai strânse');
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
echo $f ? "\n$f EȘECURI\n" : "\nToate au trecut.\n"; exit($f ? 1 : 0);
