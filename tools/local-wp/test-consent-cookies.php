<?php
/**
 * Test pentru filtrul cookie-urilor trimise de SERVER (GI_Consent::filter_cookie_headers și choice_from_cookie, 1.11.1), fără WordPress: php tools/local-wp/test-consent-cookies.php
 * Verifică ce `Set-Cookie` pleacă și ce nu, după alegerea vizitatorului (statistici, marketing), inclusiv linia reală trimisă de pe live (`_fbp`, 01.12.2026).
 */
define('ABSPATH', __DIR__ . '/');
function gi_options() { return array('consent_enabled' => 1); }
function apply_filters($tag, $value) { return $value; }
function add_action() {}
function add_shortcode() {}
require __DIR__ . '/../../gradina-ielelor-integration/includes/class-gi-consent.php';

$failures = 0;
function check($ok, $text) { global $failures; echo ($ok ? '[OK]     ' : '[EROARE] ') . $text . "\n"; if (!$ok) { $failures++; } }
function names($lines) { return array_map(function ($l) { $r = ltrim(substr($l, 11)); return substr($r, 0, strpos($r, '=')); }, $lines); }
function kept($lines, $stats, $mkt) { return names(GI_Consent::filter_cookie_headers($lines, $stats, $mkt)); }

$fbp = 'Set-Cookie: _fbp=fb.1.1764576000000.123456789; expires=Mon, 01-Mar-2027 08:18:26 GMT; Max-Age=7776000; path=/; domain=gradina-ielelor.ro; secure; SameSite=Lax'; // liniile de pe live
$all = array(
    $fbp,
    'Set-Cookie: _fbc=fb.1.1764576000000.AbCd; path=/; secure',
    'Set-Cookie: _ga=GA1.1.123.456; Max-Age=63072000; path=/',
    'Set-Cookie: _ga_ABC123XYZ=GS1.1.1.1.1.1.0; path=/',
    'Set-Cookie: _gid=GA1.1.9; path=/',
    'Set-Cookie: _gcl_au=1.1.2.3; path=/',
    'Set-Cookie: _ttp=abc; path=/',
    'Set-Cookie: ttclid=xyz; path=/',
    'Set-Cookie: sbjs_current=typ%3Dtypein; path=/',
    'Set-Cookie: wordpress_logged_in_abc=user%7C123; path=/; HttpOnly',
    'Set-Cookie: woocommerce_items_in_cart=1; path=/',
    'Set-Cookie: woocommerce_cart_hash=abc; path=/',
    'Set-Cookie: gtranslate=ro|en; path=/',
    'Set-Cookie: gi_consent=1%3A1%3A1; Max-Age=15552000; path=/; secure; SameSite=Lax',
    'Set-Cookie: PHPSESSID=abc; path=/',
);
$core = array('wordpress_logged_in_abc', 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'gtranslate', 'gi_consent', 'PHPSESSID');

check(kept(array($fbp), false, false) === array(), 'fără nicio alegere: linia reală `_fbp` de pe live NU pleacă');
check(kept($all, false, false) === $core, 'fără nicio alegere: pleacă numai cookie-urile necesare (autentificare, coș, limbă, alegerea proprie): ' . implode(', ', kept($all, false, false)));
check(kept($all, true, false) === array('_ga', '_ga_ABC123XYZ', '_gid', 'sbjs_current', 'wordpress_logged_in_abc', 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'gtranslate', 'gi_consent', 'PHPSESSID'), 'numai statistici acordate: pleacă `_ga*`, `_gid`, `sbjs_*`, nu și marketingul');
check(kept($all, false, true) === array('_fbp', '_fbc', '_gcl_au', '_ttp', 'ttclid', 'wordpress_logged_in_abc', 'woocommerce_items_in_cart', 'woocommerce_cart_hash', 'gtranslate', 'gi_consent', 'PHPSESSID'), 'numai marketing acordat: pleacă `_fbp`, `_fbc`, `_gcl_*`, `_ttp`, `ttclid`, nu și statisticile');
check(count(kept($all, true, true)) === count($all), 'ambele acordate: pleacă toate');

// ștergerile rămân mereu (altfel un cookie vechi n-ar putea fi șters); așa le scrie PHP însuși: „expires” în trecut ȘI Max-Age=0
$del = array(
    'Set-Cookie: _fbp=deleted; expires=Thu, 01 Jan 1970 00:00:01 GMT; Max-Age=0; path=/',            // PHP 8.x
    'Set-Cookie: _fbp=deleted; expires=Thu, 01-Jan-1970 00:00:01 GMT; Max-Age=0; path=/',            // PHP 7.4
    'Set-Cookie: _ga=; expires=Thu, 01-Jan-1970 00:00:01 GMT; path=/',                                // fără Max-Age: „expires” în trecut
    'Set-Cookie: _gcl_au=x; Max-Age=-1; path=/',
    'Set-Cookie: _fbc=x; max-age = 0; path=/',
    'Set-Cookie: _ga_ABC=x; ;MAX-AGE=-5; path=/',
);
check(count(GI_Consent::filter_cookie_headers($del, false, false)) === count($del), 'liniile care ȘTERG un cookie (Max-Age ≤ 0, sau „expires” real în trecut fără Max-Age) rămân, în toate formele PHP 7.4 și 8.x');
// ce NU e ștergere (nu trebuie să ocolească filtrul)
$notdel = array(
    'Set-Cookie: _fbc=deleted; path=/',                                                                      // „deleted” singur
    'Set-Cookie: _fbp=x; Max-Age=7776000; expires=Thu, 01 Jan 1970 00:00:01 GMT; path=/',                    // Max-Age hotărăște (RFC 6265): rămâne 90 de zile
    'Set-Cookie: _fbp=x; expires=1 Jan; path=/',                                                             // dată care nu e dată adevărată
    'Set-Cookie: _fbp=x; expires=yesterday; path=/',
    'Set-Cookie: _fbp=x; expires=0000; path=/',
    'Set-Cookie: _gcl_au=x; Max-Age=0abc; path=/',
    'Set-Cookie: _ga=x; Max-Age=; path=/',
    'Set-Cookie: _gid=x; expires=' . gmdate('D, d M Y H:i:s', time() + 86400) . ' GMT; path=/',               // în viitor
);
check(GI_Consent::filter_cookie_headers($notdel, false, false) === array(), 'ce NU e ștergere se scoate: „deleted” singur, Max-Age pozitiv cu „expires” vechi, date false („1 Jan”, „yesterday”, „0000”), Max-Age ciudat, „expires” în viitor');

// forme neobișnuite
check(kept(array('Set-Cookie: _FBP=x; path=/'), false, false) === array('_FBP'), 'numele sunt sensibile la litere mari (`_FBP` nu e `_fbp`): se păstrează');
check(kept(array('Set-Cookie:_fbp=x; path=/'), false, false) === array(), 'fără spațiu după „Set-Cookie:”: tot se scoate');
check(count(GI_Consent::filter_cookie_headers(array('Set-Cookie: _fbp%2Dx=1; path=/', 'Set-Cookie: nume-fara-egal'), false, false)) === 2, 'nume codat cu % care nu e în listă rămâne; o linie fără „=” rămâne neatinsă (fără eroare)');
check(kept(array('Set-Cookie: _fbp=a=b=c; path=/'), false, false) === array(), 'valoare cu „=” în ea: nu încurcă numele');
check(kept(array(), false, false) === array(), 'listă goală');
check(kept(array('Set-Cookie: _ga_=1', 'Set-Cookie: _gax=1', 'Set-Cookie: __utmz=1', 'Set-Cookie: _gat_UA-1=1', 'Set-Cookie: _tt_enable_cookie=1', 'Set-Cookie: _gac_UA-1=1'), false, false) === array('_gax'), 'liste: `_ga_`, `__utm*`, `_gat_*`, `_tt_*`, `_gac_*` se scot; `_gax` (alt nume) rămâne');

// alegerea din cookie
check(GI_Consent::choice_from_cookie('1:1:0') === array('stats' => true, 'mkt' => false), 'alegerea 1:1:0');
check(GI_Consent::choice_from_cookie('1:0:1') === array('stats' => false, 'mkt' => true), 'alegerea 1:0:1');
check(GI_Consent::choice_from_cookie('1:1:1') === array('stats' => true, 'mkt' => true), 'alegerea 1:1:1');
check(GI_Consent::choice_from_cookie("1:1:1\n") === array('stats' => false, 'mkt' => false) && GI_Consent::choice_from_cookie('01:1:1') === array('stats' => false, 'mkt' => false), 'ca în consent.js: „1:1:1” cu newline la sfârșit sau „01:1:1” nu acordă nimic');
check(GI_Consent::choice_from_cookie('') === array('stats' => false, 'mkt' => false), 'fără cookie: nimic acordat');
check(GI_Consent::choice_from_cookie('2:1:1') === array('stats' => false, 'mkt' => false), 'altă versiune a alegerii: nimic acordat (se întreabă din nou)');
check(GI_Consent::choice_from_cookie('1:2:1') === array('stats' => false, 'mkt' => false) && GI_Consent::choice_from_cookie('1:1') === array('stats' => false, 'mkt' => false) && GI_Consent::choice_from_cookie('x') === array('stats' => false, 'mkt' => false), 'cookie stricat: nimic acordat');
check(GI_Consent::choice_from_cookie(array('1:1:1')) === array('stats' => false, 'mkt' => false) && GI_Consent::choice_from_cookie(null) === array('stats' => false, 'mkt' => false), 'valori care nu sunt text: nimic acordat, fără eroare');

echo $failures ? "\n$failures VERIFICĂRI AU EȘUAT\n" : "\nTOATE VERIFICĂRILE AU TRECUT\n";
exit($failures ? 1 : 0);
