<?php
/**
 * Test cu un SERVER PHP REAL (serverul încorporat `php -S`, fără WordPress) pentru legătura filtrului de cookie-uri din 1.11.1: header_register_callback, headers_list, header_remove,
 * golirea memoriei intermediare. Rulează: php tools/local-wp/test-consent-cookies-http.php
 * Acoperă ce nu se poate din linia de comandă (acolo headers_list() e gol): răspuns obișnuit, redirecționare, apelul de antete înlocuit de alt modul (limita PHP: UN singur apel pe cerere)
 * cu și fără memoria intermediară a bannerului, ieșire trimisă prea devreme, administrare.
 */
$dir = sys_get_temp_dir() . '/gi-cookie-http-' . getmypid();
mkdir($dir);
$class = realpath(__DIR__ . '/../../gradina-ielelor-integration/includes/class-gi-consent.php');
file_put_contents($dir . '/router.php', '<?php
define("ABSPATH", "/x/");
$enabled = isset($_GET["enabled"]) ? (int) $_GET["enabled"] : 1;
function gi_options() { global $enabled; return array("consent_enabled" => $enabled); }
function apply_filters($t, $v) { return $v; }
function add_action() {}
function add_shortcode() {}
function is_admin() { return isset($_GET["admin"]); }
function wp_doing_ajax() { return isset($_GET["ajax"]); }
function wp_doing_cron() { return false; }
require ' . var_export($class, true) . ';
if (isset($_GET["pagenow"])) { $GLOBALS["pagenow"] = $_GET["pagenow"]; }
$m = isset($_GET["m"]) ? $_GET["m"] : "base";
if ($m === "early") { echo "text trimis prea devreme"; }
GI_Consent::register_cookie_filter();
if ($m === "replaced" || $m === "replaced_ob") { header_register_callback(function () {}); }      // alt modul înlocuiește apelul nostru
if ($m === "replaced_ob") { ob_start(array("GI_Consent", "strip_trackers")); }                      // dar răspunsul trece prin memoria intermediară a bannerului
foreach (array("_fbp" => "fb.1.1", "_fbc" => "fb.1.2", "_gcl_au" => "1.1", "_ga" => "GA1.1", "gi_necesar" => "1") as $n => $v) {
    setcookie($n, $v, array("expires" => time() + 7776000, "path" => "/", "domain" => "", "secure" => true, "samesite" => "Lax"));
}
setcookie("_fbp_vechi", "deleted", time() - 3600, "/");                 // ștergere (nu e în listă, dar arată forma)
setcookie("_fbc", "", time() - 3600, "/");                              // ștergere a unui cookie din listă: trebuie să rămână
if ($m === "redirect") { header("Location: /x", true, 302); exit; }
echo "<html><body>ok</body></html>";
');
$port = 9870 + (getmypid() % 100);
$proc = proc_open(array(PHP_BINARY, '-S', '127.0.0.1:' . $port, $dir . '/router.php'), array(array('pipe', 'r'), array('pipe', 'w'), array('pipe', 'w')), $pipes, $dir);
$up = false;
for ($i = 0; $i < 50 && !$up; $i++) { usleep(100000); $c = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.2); if ($c) { fclose($c); $up = true; } }
$failures = 0;
function check($ok, $text) { global $failures; echo ($ok ? '[OK]     ' : '[EROARE] ') . $text . "\n"; if (!$ok) { $failures++; } }
if (!$up) { echo "Serverul PHP nu a pornit\n"; exit(2); }
function call($port, $q, $cookie = null) {
    $opts = array('http' => array('method' => 'GET', 'ignore_errors' => true, 'follow_location' => 0, 'header' => $cookie === null ? '' : "Cookie: $cookie\r\n", 'timeout' => 10));
    $body = @file_get_contents("http://127.0.0.1:$port/?$q", false, stream_context_create($opts));
    $set = array(); $status = 0;
    foreach ((array) (isset($http_response_header) ? $http_response_header : array()) as $h) {
        if (preg_match('~^HTTP/\S+\s+(\d+)~', $h, $mm)) { $status = (int) $mm[1]; }
        if (0 === stripos($h, 'Set-Cookie:')) { $r = ltrim(substr($h, 11)); $set[] = array(substr($r, 0, strpos($r, '=')), $r); }
    }
    return array('status' => $status, 'names' => array_map(function ($x) { return $x[0]; }, $set), 'raw' => $set, 'body' => (string) $body);
}
$mk = array('_fbp', '_fbc', '_gcl_au'); $st = array('_ga');
$has = function ($r, $n) { return in_array($n, $r['names'], true); };
$deleted_fbc = function ($r) { foreach ($r['raw'] as $x) { if ($x[0] === '_fbc' && preg_match('~max-age=0~i', $x[1])) { return true; } } return false; };

$r = call($port, 'm=base');
check($r['status'] === 200 && $has($r, 'gi_necesar') && !$has($r, '_fbp') && !$has($r, '_gcl_au') && !$has($r, '_ga'), 'răspuns obișnuit, fără alegere: nu pleacă `_fbp`, `_gcl_au`, `_ga`; rămâne cel necesar (' . implode(', ', $r['names']) . ')');
check($deleted_fbc($r), 'ștergerea lui `_fbc` (Max-Age=0) rămâne în răspuns, iar `_fbc` nou nu pleacă');
check(strpos($r['body'], 'ok') !== false, 'pagina rămâne întreagă');
$r = call($port, 'm=base', 'gi_consent=1%3A0%3A0');
check(!$has($r, '_fbp') && !$has($r, '_ga') && $has($r, 'gi_necesar'), '„Refuz” (1:0:0): nimic de marketing sau statistică');
$r = call($port, 'm=base', 'gi_consent=1%3A1%3A1');
check($has($r, '_fbp') && $has($r, '_ga') && $has($r, '_gcl_au') && $has($r, 'gi_necesar'), '„Accept toate” (1:1:1): pleacă toate');
$r = call($port, 'm=base', 'gi_consent=1%3A1%3A0');
check($has($r, '_ga') && !$has($r, '_fbp') && !$has($r, '_gcl_au'), 'numai statistici (1:1:0): `_ga` pleacă, marketingul nu');
$r = call($port, 'm=base', "gi_consent=1%3A1%3A1%0A");
check(!$has($r, '_fbp') && !$has($r, '_ga'), 'cookie de alegere cu newline la sfârșit nu acordă nimic');
$r = call($port, 'm=redirect');
check($r['status'] === 302 && !$has($r, '_fbp') && $has($r, 'gi_necesar'), 'redirecționare (302, fără corp): filtrată la fel');
$r = call($port, 'm=base&enabled=0');
check($has($r, '_fbp') && $has($r, '_ga'), 'bannerul oprit din Setări: pleacă toate (revenire)');
$r = call($port, 'm=base&admin=1');
check($has($r, '_fbp'), 'ecran real de administrare: nu se atinge');
$r = call($port, 'm=base&admin=1&ajax=1');
check(!$has($r, '_fbp') && $has($r, 'gi_necesar'), 'admin-ajax (chemat și de vizitatori din pagini publice): filtrat');
$r = call($port, 'm=base&admin=1&pagenow=admin-post.php');
check(!$has($r, '_fbp'), 'admin-post: filtrat');
$r = call($port, 'm=replaced');
check($has($r, '_fbp'), 'LIMITA PHP, documentată: dacă alt modul înlocuiește apelul de antete și răspunsul nu trece prin memoria intermediară a bannerului, filtrul nu mai rulează (`_fbp` pleacă)');
$r = call($port, 'm=replaced_ob');
check(!$has($r, '_fbp') && !$has($r, '_ga') && $has($r, 'gi_necesar'), 'același caz, dar răspunsul trece prin memoria intermediară a bannerului (paginile): filtrul rulează acolo, `_fbp` nu pleacă');
$r = call($port, 'm=early');
check($r['status'] === 200 && strpos($r['body'], 'prea devreme') !== false, 'ieșire trimisă prea devreme (antetele pleacă înainte): fără eroare fatală, pagina se afișează (cookie-urile nu mai pot fi filtrate)');

proc_terminate($proc);
foreach (glob($dir . '/*') as $f) { @unlink($f); }
@rmdir($dir);
echo $failures ? "\n$failures VERIFICĂRI AU EȘUAT\n" : "\nTOATE VERIFICĂRILE AU TRECUT\n";
exit($failures ? 1 : 0);
