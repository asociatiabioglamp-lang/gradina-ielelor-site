<?php
// Test fără WordPress pentru early booking (1.11.4): treptele după data rezervării, ora României la miezul nopții, perioada de ședere,
// textele (banda, prețurile, „Oferte 2027”) și verificarea setărilor. Rulează: php tools/local-wp/test-early-booking.php
// Funcțiile WordPress de care are nevoie clasa sunt imitate mai jos (numai cât îi trebuie).
define('ABSPATH', '/x/');
define('DAY_IN_SECONDS', 86400);
$GLOBALS['gi_t_options'] = array();
$GLOBALS['gi_t_now'] = time();
$GLOBALS['gi_t_errors'] = array();
function get_option($k, $d = false) { return array_key_exists($k, $GLOBALS['gi_t_options']) ? $GLOBALS['gi_t_options'][$k] : $d; }
function apply_filters($tag, $value) { return 'gi_early_booking_now' === $tag ? $GLOBALS['gi_t_now'] : $value; }
function add_action() {} function add_filter() {} function add_shortcode() {} function do_action() {}
function esc_html($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_attr($s) { return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); }
function esc_url($s) { return (string) $s; }
function esc_url_raw($s) { return (string) $s; }
function sanitize_key($s) { return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string) $s)); }
function sanitize_text_field($s) { return trim(strip_tags((string) $s)); }
function wp_unslash($s) { return $s; }
function wp_json_encode($v) { return json_encode($v); }
function home_url($p = '/') { return 'https://exemplu.test' . $p; }
function add_settings_error($setting, $code, $msg) { $GLOBALS['gi_t_errors'][] = $code; }
function shortcode_atts($pairs, $atts) { return array_merge($pairs, (array) $atts); }
function wp_date($f, $ts, $tz) { $d = new DateTime('@' . $ts); $d->setTimezone($tz); return $d->format($f); }
function gi_roi_page() { return null; }
require __DIR__ . '/../../gradina-ielelor-integration/includes/class-gi-early-booking.php';

$f = 0;
$ok = function ($c, $m) use (&$f) { echo ($c ? '[OK]   ' : '[EȘEC] ') . $m . "\n"; if (!$c) { $f++; } };
// Un moment dat în ora României → timestamp (independent de fusul orar al serverului)
$ro = function ($s) { $d = new DateTime($s, new DateTimeZone('Europe/Bucharest')); return $d->getTimestamp(); };
$utc = function ($s) { $d = new DateTime($s, new DateTimeZone('UTC')); return $d->getTimestamp(); };
$pct = function ($ts, $s = null) { $t = GI_Early_Booking::tier_at($ts, $s); return $t ? $t['percent'] : 0; };

foreach (array('UTC', 'America/New_York', 'Asia/Tokyo', 'Europe/Bucharest') as $server_zone) {
    date_default_timezone_set($server_zone); // serverul poate fi în orice fus: calculul rămâne pe ora României
    $GLOBALS['gi_t_options'] = array();
    $s = GI_Early_Booking::settings();
    $z = ' (server ' . $server_zone . ')';
    $ok($pct($ro('2026-12-16 12:00')) == 25, 'azi, 16.12.2026: −25%' . $z);
    $ok($pct($ro('2027-01-15 23:59:59')) == 25, '15.01.2027, 23:59:59: încă −25%' . $z);
    $ok($pct($ro('2027-01-16 00:00:00')) == 20, '16.01.2027, 00:00:00: −20%' . $z);
    $ok($pct($ro('2027-02-15 23:59:59')) == 20, '15.02.2027, 23:59:59: încă −20%' . $z);
    $ok($pct($ro('2027-02-16 00:00:00')) == 15, '16.02.2027, 00:00:00: −15%' . $z);
    $ok($pct($ro('2027-03-15 23:59:59')) == 15, '15.03.2027, 23:59:59: încă −15%' . $z);
    $ok($pct($ro('2027-03-16 00:00:00')) == 0, '16.03.2027, 00:00:00: nicio reducere' . $z);
    $ok($pct($ro('2027-07-01 10:00')) == 0, 'în vară: nicio reducere' . $z);
    // Miezul nopții: România e la UTC+2 iarna. 15.01 22:30 UTC = 16.01 00:30 la București → deja −20%.
    $ok($pct($utc('2027-01-15 21:59:59')) == 25, 'fus orar: 15.01 21:59:59 UTC = 23:59:59 la București → −25%' . $z);
    $ok($pct($utc('2027-01-15 22:00:00')) == 20, 'fus orar: 15.01 22:00:00 UTC = 00:00 la București → −20% (nu încă −25%, cum ar fi în UTC)' . $z);
    $ok($pct($utc('2027-03-15 22:00:00')) == 0, 'fus orar: 15.03 22:00 UTC = 16.03 00:00 la București → gata' . $z);
    $ok($pct($utc('2027-03-15 21:59:59')) == 15, 'fus orar: 15.03 21:59:59 UTC → încă −15%' . $z);
}
date_default_timezone_set('UTC');

// Comutatorul și prima zi
$GLOBALS['gi_t_options'] = array();
$GLOBALS['gi_t_now'] = $ro('2026-12-20 18:00');
$ok(GI_Early_Booking::current_tier() === null, 'oprit implicit: nicio treaptă acum');
$ok(GI_Early_Booking::band_text() === '', 'oprit: banda e goală');
$ok(GI_Early_Booking::price_texts('glamping') === null, 'oprit: nici prețul cu reducere');
$GLOBALS['gi_t_options'][GI_Early_Booking::OPTION] = array('enabled' => 1);
$ok(GI_Early_Booking::current_tier()['percent'] == 25, 'pornit: −25%');
$GLOBALS['gi_t_options'][GI_Early_Booking::OPTION] = array('enabled' => 1, 'start' => '21-12-2026');
$ok(GI_Early_Booking::current_tier() === null, 'cu prima zi 21.12.2026: pe 20.12 nu începe încă');
$ok(GI_Early_Booking::next_change() === $ro('2026-12-21 00:00:00'), 'înainte de start, următoarea schimbare = 21.12.2026 00:00 (memoria paginii expiră atunci)');
$GLOBALS['gi_t_now'] = $ro('2026-12-21 00:00:00');
$ok(GI_Early_Booking::current_tier()['percent'] == 25, 'pe 21.12.2026, 00:00: începe −25%');
$ok(GI_Early_Booking::next_change() === $ro('2027-01-16 00:00:00'), 'următoarea schimbare: 16.01.2027 00:00');
$GLOBALS['gi_t_now'] = $ro('2027-03-16 08:00');
$ok(GI_Early_Booking::band_text() === '' && GI_Early_Booking::next_change() === 0, 'după 15 martie: banda dispare singură, fără altă schimbare');

// Perioada de ședere: toate nopțile între 1 mai și 30 septembrie 2027
$s = GI_Early_Booking::settings();
$ok(GI_Early_Booking::stay_ok('2027-05-01', '2027-05-03', $s), '1–3 mai 2027: da');
$ok(!GI_Early_Booking::stay_ok('2027-04-30', '2027-05-02', $s), '30 aprilie – 2 mai: nu (o noapte în aprilie)');
$ok(GI_Early_Booking::stay_ok('2027-09-28', '2027-10-01', $s), '28 sep – 1 oct: da (ultima noapte e 30 sep)');
$ok(!GI_Early_Booking::stay_ok('2027-09-29', '2027-10-02', $s), '29 sep – 2 oct: nu (trece de 30 sep)');
$ok(!GI_Early_Booking::stay_ok('2026-07-01', '2026-07-04', $s), 'iulie 2026: nu (în afara sezonului 2027)');
$ok(!GI_Early_Booking::stay_ok('2028-06-01', '2028-06-03', $s), 'iunie 2028: nu');
$ok(GI_Early_Booking::stay_ok('2027-07-10', '2027-07-10', $s), 'aceeași zi: o noapte, în iulie: da');
$ok(!GI_Early_Booking::stay_ok('2027-07-10', '2027-07-08', $s) && !GI_Early_Booking::stay_ok('', '2027-07-08', $s) && !GI_Early_Booking::stay_ok('10-07-2027', '12-07-2027', $s), 'date întoarse, lipsă sau în alt format: nu');

// Setările: treptele
$ok(GI_Early_Booking::clean_tiers(array(array('percent' => '20', 'end' => '15-02-2027'), array('percent' => '25', 'end' => '15.01.2027'))) === array(array('percent' => 25.0, 'end' => '15-01-2027'), array('percent' => 20.0, 'end' => '15-02-2027')), 'treptele se ordonează după dată; „15.01.2027” → 15-01-2027');
$ok(GI_Early_Booking::clean_tiers(array(array('percent' => '0', 'end' => '15-01-2027'))) === null, 'procent 0: respins');
$ok(GI_Early_Booking::clean_tiers(array(array('percent' => '95', 'end' => '15-01-2027'))) === null, 'procent peste 90: respins');
$ok(GI_Early_Booking::clean_tiers(array(array('percent' => '25', 'end' => '31-02-2027'))) === null, 'zi inexistentă: respinsă');
$ok(GI_Early_Booking::clean_tiers(array(array('percent' => '25', 'end' => '15-01-2027'), array('percent' => '20', 'end' => '15-01-2027'))) === null, 'două trepte în aceeași zi: respinse');
$ok(GI_Early_Booking::clean_tiers(array(array('percent' => '', 'end' => ''))) === null, 'nicio treaptă: respins');
$ok(GI_Early_Booking::clean_tiers(array(array('percent' => '12,5', 'end' => '01-02-2027'), array('percent' => '', 'end' => ''))) === array(array('percent' => 12.5, 'end' => '01-02-2027')), '„12,5” acceptat, rândul gol ignorat');
// sanitize: o greșeală păstrează valorile de dinainte
$GLOBALS['gi_t_options'] = array();
$GLOBALS['gi_t_errors'] = array();
$out = GI_Early_Booking::sanitize(array('_form' => 1, 'enabled' => '1', 'tiers' => array(array('percent' => 'abc', 'end' => '15-01-2027')), 'stay_from' => '30-09-2027', 'stay_to' => '01-05-2027', 'start' => 'mâine'));
$ok(1 === $out['enabled'] && $out['tiers'] == GI_Early_Booking::defaults()['tiers'] && '01-05-2027' === $out['stay_from'] && '' === $out['start'], 'sanitize: treaptă, perioadă și prima zi greșite → rămân cele de dinainte; „Pornit” se salvează');
$ok(in_array('gi_eb_tiers', $GLOBALS['gi_t_errors'], true) && in_array('gi_eb_stay', $GLOBALS['gi_t_errors'], true) && in_array('gi_eb_start', $GLOBALS['gi_t_errors'], true), 'sanitize: câte un mesaj pentru fiecare greșeală');
$out2 = GI_Early_Booking::sanitize(array('_form' => 1));
$ok(0 === $out2['enabled'] && 0 === $out2['stack_vouchers'] && 0 === $out2['stack_coupons'], 'sanitize din formular: căsuțele nebifate înseamnă 0');
$out3 = GI_Early_Booking::sanitize(array('enabled' => 1));
$ok(1 === $out3['stack_vouchers'] && 0 === $out3['stack_coupons'] && 1 === $out3['band_home'], 'sanitize din cod (fără formular): ce lipsește rămâne neschimbat (voucherele se cumulează, cupoanele nu)');
$d = GI_Early_Booking::defaults();
$ok(0 === $d['enabled'] && 1 === $d['stack_vouchers'] && 0 === $d['stack_coupons'], 'implicit: OPRIT; voucherele din Zona echipei se cumulează; alte cupoane nu');

// Formatul sumelor
$ok(GI_Early_Booking::plain_amount(1250) === '1250' && GI_Early_Booking::plain_amount(67.5) === '67,50' && GI_Early_Booking::plain_amount(215) === '215', 'câmpurile din Setări: 1250 · 67,50 · 215 (fără separator de mii)');
$pa = array('1250' => 1250.0, '1.250' => 1250.0, '1 250' => 1250.0, '1.250,50' => 1250.5, '67,50' => 67.5, '67.50' => 67.5, '67,5' => 67.5, '0' => 0.0, 'abc' => null, '-5' => null, '1,2,3' => null, '' => null);
$pa_ok = true;
foreach ($pa as $in => $want) {
    $got = GI_Early_Booking::parse_amount((string) $in);
    if (null === $want ? null !== $got : (null === $got || abs($got - $want) > 0.001)) { $pa_ok = false; echo "  parse_amount('$in') = " . var_export($got, true) . "\n"; }
}
$ok($pa_ok, 'sume scrise de om: 1250, 1.250, 1 250, 1.250,50, 67,50, 67.50; respinse: abc, -5, 1,2,3, gol');
$prev = GI_Early_Booking::sanitize(array('_form' => 1, 'prices' => array('bungalow_weekend' => GI_Early_Booking::plain_amount(1250))));
$ok(abs($prev['prices']['bungalow_weekend'] - 1250) < 0.001, 'un preț de 1250 lei afișat în câmp și salvat din nou rămâne 1250');
$ok(GI_Early_Booking::money(146.25) === '146,25' && GI_Early_Booking::money(195) === '195' && GI_Early_Booking::money(67.5) === '67,50' && GI_Early_Booking::money(1250) === '1.250', 'sume: 146,25 · 195 · 67,50 · 1.250');
$ok(GI_Early_Booking::label(25) === 'Early booking 2027 (−25%)', 'eticheta din coș: „Early booking 2027 (−25%)”');

// Textele, pe fiecare treaptă
$GLOBALS['gi_t_options'][GI_Early_Booking::OPTION] = array('enabled' => 1);
$GLOBALS['gi_t_now'] = $ro('2026-12-20 18:00');
$ok(GI_Early_Booking::band_text() === 'Early booking 2027: −25% la rezervările făcute până pe 15 ianuarie, pentru sejururile dintre 1 mai și 30 septembrie 2027. Reducerea apare singură în coș.', 'banda, −25%: ' . GI_Early_Booking::band_text());
$GLOBALS['gi_t_now'] = $ro('2027-01-16 00:00:01');
$ok(false !== strpos(GI_Early_Booking::band_text(), '−20% la rezervările făcute până pe 15 februarie'), 'banda, −20%: textul se schimbă singur');
$GLOBALS['gi_t_now'] = $ro('2027-02-16 00:00:01');
$ok(false !== strpos(GI_Early_Booking::band_text(), '−15% la rezervările făcute până pe 15 martie'), 'banda, −15%');
$GLOBALS['gi_t_now'] = $ro('2026-12-20 18:00');
$g = GI_Early_Booking::price_texts('glamping');
$ok($g['main'] === 'rezervă până pe 15 ianuarie și plătești 161,25 lei pe noapte în timpul săptămânii și 183,75 lei vineri și sâmbătă (în loc de 215 și 245 lei); patul suplimentar, 45 lei în loc de 60.', 'Glamping (prețurile 1.11.3): ' . $g['main']);
$b = GI_Early_Booking::price_texts('bungalow');
$ok(false !== strpos($b['main'], 'rezervă până pe 15 ianuarie și plătești 288,75 lei pe noapte în timpul săptămânii și 315 lei vineri și sâmbătă (în loc de 385 și 420 lei)'), 'Bungalow, −25%: 288,75 / 315 (în loc de 385 / 420; vineri și sâmbătă 420, decizia din 18.12): ' . $b['main']);
$ok(abs(GI_Early_Booking::defaults()['prices']['bungalow_weekend'] - 420) < 0.001, 'prețul de referință implicit Bungalow vineri și sâmbătă: 420 lei (decizia din 18.12, nu 495)');
$GLOBALS['gi_t_now'] = $ro('2027-01-20 09:00');
$b20 = GI_Early_Booking::price_texts('bungalow');
$ok(false !== strpos($b20['main'], 'până pe 15 februarie și plătești 308 lei pe noapte în timpul săptămânii și 336 lei vineri și sâmbătă (în loc de 385 și 420 lei)'), 'Bungalow, −20%: 308 / 336: ' . $b20['main']);
$GLOBALS['gi_t_now'] = $ro('2027-02-20 09:00');
$b15 = GI_Early_Booking::price_texts('bungalow');
$ok(false !== strpos($b15['main'], 'până pe 15 martie și plătești 327,25 lei pe noapte în timpul săptămânii și 357 lei vineri și sâmbătă (în loc de 385 și 420 lei)'), 'Bungalow, −15%: 327,25 / 357: ' . $b15['main']);
$GLOBALS['gi_t_now'] = $ro('2026-12-20 18:00');
$c = GI_Early_Booking::price_texts('camping');
$ok(false !== strpos($c['main'], '67,50 lei locul și 26,25 lei pe persoană de la 14 ani, pe noapte (în loc de 90 și 35 lei). Copiii sub 14 ani nu plătesc.'), 'Camping: 67,50 + 26,25 (în loc de 90 + 35); copiii nu plătesc');
$ok(GI_Early_Booking::price_texts('camping-rulota') !== null && GI_Early_Booking::price_texts('festivaluri') === null, 'camping-rulota = camping; festivaluri: nimic');
// Exemplul din cererea proprietarei, cu prețurile vechi (195 / 235 / 55)
$GLOBALS['gi_t_options'][GI_Early_Booking::OPTION] = array('enabled' => 1, 'prices' => array('glamping_week' => 195, 'glamping_weekend' => 235, 'glamping_bed' => 55));
$g2 = GI_Early_Booking::price_texts('glamping');
$ok(0 === strpos($g2['main'], 'rezervă până pe 15 ianuarie și plătești 146,25 lei pe noapte în timpul săptămânii și 176,25 lei vineri și sâmbătă (în loc de 195 și 235 lei)'), 'exemplul din cerere (prețuri vechi): 146,25 și 176,25 în loc de 195 și 235');
$GLOBALS['gi_t_now'] = $ro('2027-02-20 10:00');
$g3 = GI_Early_Booking::price_texts('glamping');
$ok(false !== strpos($g3['main'], 'până pe 15 martie și plătești 165,75 lei pe noapte în timpul săptămânii și 199,75 lei'), 'treapta −15% cu prețurile vechi: 165,75 / 199,75');

// „Oferte 2027”
$GLOBALS['gi_t_options'][GI_Early_Booking::OPTION] = array('enabled' => 1);
$html = GI_Early_Booking::conditions_html();
$text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
foreach (array(
    'id="oferte-2027"' => $html,
    'față de prețurile afișate pe site înainte de campanie' => $text,
    '−25% pentru rezervările făcute până pe 15 ianuarie 2027, inclusiv' => $text,
    '−20% pentru rezervările făcute între 16 ianuarie și 15 februarie 2027' => $text,
    '−15% pentru rezervările făcute între 16 februarie și 15 martie 2027' => $text,
    'Din 16 martie 2027, oferta nu se mai aplică.' => $text,
    'Perioada de rezervare: până pe 15 martie 2027, ora 23:59' => $text,
    'toate nopțile sejurului trebuie să fie între 1 mai și 30 septembrie 2027 (plecarea cel târziu pe 1 octombrie 2027)' => $text,
    'Numai pentru rezervările plătite online, pe site' => $text,
    'În limita locurilor disponibile' => $text,
    'Nu se cumulează cu alte oferte sau coduri de reducere' => $text,
    'întâi se scade reducerea de early booking, apoi voucherul se scade din suma rămasă de plată' => $text,
    'primești un voucher cu toată suma plătită, valabil până la 31 decembrie a anului următor' => $text,
    'inclusiv la patul suplimentar' => $text,
) as $needle => $hay) {
    $ok(false !== strpos($hay, $needle), 'Oferte 2027: „' . $needle . '”');
}
$GLOBALS['gi_t_options'][GI_Early_Booking::OPTION] = array('enabled' => 1, 'stack_vouchers' => 0, 'start' => '20-12-2026');
$text2 = html_entity_decode(strip_tags(GI_Early_Booking::conditions_html()), ENT_QUOTES, 'UTF-8');
$ok(false !== strpos($text2, 'Nu se cumulează cu alte oferte sau coduri (vouchere, coduri de reducere)') && false !== strpos($text2, 'de la 20 decembrie 2026 până pe 15 martie 2027') && false !== strpos($text2, 'între 20 decembrie 2026 și 15 ianuarie 2027, inclusiv'), 'Oferte 2027 fără cumul și cu prima zi: textul urmează setările');
$GLOBALS['gi_t_options'][GI_Early_Booking::OPTION] = array('enabled' => 0);
$ok(GI_Early_Booking::shortcode_conditions(array()) === '' && GI_Early_Booking::shortcode_conditions(array('mereu' => 'da')) !== '', '[gi_oferte_2027]: gol cât e oprit; cu mereu="da" se arată');
// Diacritice corecte (ș, ț cu virgulă, nu cu sedilă)
$all = $html . GI_Early_Booking::band_text() . implode('', (array) $g) . implode('', (array) $c);
$ok(!preg_match('/[şţŞŢ]/u', $all), 'diacritice cu virgulă (ș, ț), fără sedilă');

echo $f ? "\n$f EȘECURI\n" : "\nTOATE AU TRECUT\n";
exit($f ? 1 : 0);
