<?php
/**
 * Test fără WordPress (numai PHP): cum citește pluginul 1.12.0 un calendar Airbnb sau Booking (iCal).
 * Calendarele sunt inventate, generate aici (nu există linkuri sau date reale).
 *
 * Verifică mai ales că un calendar tăiat sau stricat NU e luat drept „calendar gol” (altfel toate rezervările unității ar fi socotite anulate):
 *  - descărcare tăiată (fără END:VCALENDAR) → null (eroare, cu datele vechi păstrate);
 *  - un eveniment uriaș care face expresia să eșueze → null;
 *  - mai mult de MAX_EVENTS evenimente → null (nu se taie coada pe tăcute);
 *  - un calendar valid dar gol → listă goală (nu eroare);
 *  - pagină HTML în loc de calendar → null.
 *
 * Rulează: php tools/local-wp/test-calendare-parse.php        (cod de ieșire 1 dacă o verificare pică)
 */
define('ABSPATH', '/x/');
define('DAY_IN_SECONDS', 86400);
define('MINUTE_IN_SECONDS', 60);
define('MB_IN_BYTES', 1048576);
function wp_timezone() { return new DateTimeZone('Europe/Bucharest'); }
function wp_strip_all_tags($s) { return trim(strip_tags((string) $s)); }
function remove_accents($s) { return strtr((string) $s, array('é' => 'e', 'ă' => 'a', 'î' => 'i', 'ș' => 's', 'ț' => 't', 'â' => 'a')); }
function add_filter() {}
function add_action() {}
function register_deactivation_hook() {}
function apply_filters($tag, $value) { return $value; }
class GI_Rezervari_Panou {}
define('GI_FILE', __FILE__);
require dirname(__DIR__, 2) . '/gradina-ielelor-integration/includes/class-gi-ical.php';

$fail = 0;
$total = 0;
function ok($cond, $name) {
    global $fail, $total;
    $total++;
    echo ($cond ? '[OK]     ' : '[EROARE] ') . $name . "\n";
    if (!$cond) {
        $fail++;
    }
}
function cal($events, $end = true) {
    $l = array('BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Test//RO');
    foreach ($events as $e) {
        $l[] = 'BEGIN:VEVENT';
        $l[] = 'DTSTART;VALUE=DATE:' . $e[1];
        $l[] = 'DTEND;VALUE=DATE:' . $e[2];
        $l[] = 'UID:' . $e[0];
        $l[] = 'SUMMARY:' . $e[3];
        $l[] = 'END:VEVENT';
    }
    if ($end) {
        $l[] = 'END:VCALENDAR';
    }
    return implode("\r\n", $l) . "\r\n";
}
function many($n) {
    $ev = array();
    for ($i = 0; $i < $n; $i++) {
        $s = date('Ymd', strtotime('2027-05-01 +' . ($i * 2) . ' days'));
        $e = date('Ymd', strtotime('2027-05-01 +' . ($i * 2 + 1) . ' days'));
        $ev[] = array('u' . $i . '@t', $s, $e, 'Reserved');
    }
    return cal($ev);
}

// Calendare normale
$a = GI_Ical::parse(cal(array(array('a1@t', '20270610', '20270612', 'Reserved'), array('a2@t', '20270620', '20270625', 'Airbnb (Not available)'))));
ok(is_array($a) && 2 === count($a), 'Airbnb: două evenimente citite');
ok(is_array($a) && 'rezervare' === GI_Ical::classify('airbnb', $a[0]['rezumat']) && 'blocare' === GI_Ical::classify('airbnb', $a[1]['rezumat']), 'Airbnb: „Reserved” = rezervare, „Not available” = zile blocate');
ok(is_array($a) && '2027-06-10' === $a[0]['sosire'] && '2027-06-12' === $a[0]['plecare'], 'Airbnb: sosirea și plecarea (sfârșitul exclusiv)');
$b = GI_Ical::parse(cal(array(array('b1@t', '20270710', '20270713', 'CLOSED - Not available'))));
ok(is_array($b) && 1 === count($b) && 'ocupat' === GI_Ical::classify('booking', $b[0]['rezumat']), 'Booking: „CLOSED - Not available” = ocupat (nu se știe dacă e rezervare)');

// Calendar valid, gol: NU e eroare
$g = GI_Ical::parse(cal(array()));
ok(is_array($g) && 0 === count($g), 'calendar valid dar gol: listă goală (nu eroare)');

// Calendare stricate: trebuie să dea null, ca să nu se piardă rezervările vechi
ok(null === GI_Ical::parse(cal(array(array('a1@t', '20270610', '20270612', 'Reserved')), false)), 'descărcare tăiată (fără END:VCALENDAR): eroare, nu „calendar cu mai puține rezervări”');
ok(null === GI_Ical::parse('<html><body>Prea multe cereri</body></html>'), 'pagină HTML în loc de calendar: eroare');
$giant = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:g@t\r\nDTSTART;VALUE=DATE:20270601\r\nDTEND;VALUE=DATE:20270603\r\nSUMMARY:Reserved\r\nDESCRIPTION:" . str_repeat('x', 3 * MB_IN_BYTES) . "\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
ok(null === GI_Ical::parse($giant), 'un eveniment uriaș (expresia eșuează): eroare, nu „calendar gol”');
ok(null !== GI_Ical::parse(many(100)) && 100 === count(GI_Ical::parse(many(100))), '100 de evenimente: toate citite');
$max = GI_Ical::MAX_EVENTS;
ok(is_array(GI_Ical::parse(many($max))) && $max === count(GI_Ical::parse(many($max))), 'exact ' . $max . ' evenimente: toate citite');
ok(null === GI_Ical::parse(many($max + 1)), 'peste ' . $max . ' evenimente: eroare vizibilă, nu se taie coada pe tăcute');

echo "\n" . $total . ' verificări, ' . ($fail ? $fail . ' au picat.' : 'toate au trecut.') . "\n";
exit($fail ? 1 : 0);
