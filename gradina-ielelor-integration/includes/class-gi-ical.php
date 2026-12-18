<?php
/**
 * Calendarele Airbnb și Booking (iCal), citite direct de site-ul nostru, fără alt serviciu la mijloc.
 *
 * Fiecare unitate (Glamping 1–4, Bungalow 1–4) are pe Airbnb și pe Booking un link de export al calendarului (.ics). Proprietara le pune în
 * Zona echipei → Rezervări → Setări (numai administratorul). Linkurile sunt SECRETE: stau numai în baza de date a site-ului,
 * nu se scriu în istoric, în emailuri sau în mesajele de eroare și nu se mai arată întregi după salvare.
 *
 * Cum se citesc (blând cu Airbnb și Booking, care limitează cererile prea dese):
 *  - la fiecare 5 minute, din WP-Cron (programare proprie, oprită la dezactivarea pluginului); WP-Cron rulează numai când cineva deschide site-ul,
 *    de aceea docs/rezervari-panou.md explică cum se pune o sarcină cron adevărată în cPanel;
 *  - la deschiderea panoului „Rezervări”, numai calendarele citite acum mai mult de 5 minute (o singură cerere, din browser);
 *  - cu butonul „Actualizează acum”, cel mult o dată pe minut.
 * Fiecare citire întreabă „s-a schimbat ceva?” (ETag / If-Modified-Since), iar un calendar care dă eroare (429, 5xx, rețea) se reîncearcă
 * după o pauză care se dublează, până la cel mult o oră. O citire din pagină durează cel mult ~10 secunde; ce nu încape se citește data viitoare.
 * Airbnb și Booking își actualizează ele însele exportul la câteva minute sau mai rar: „imediat” înseamnă cât de repede actualizează ele
 * exportul, plus cel mult 5 minute.
 *
 * Siguranță: numai https (și la redirecționări, cel mult 2), adresa trebuie să ducă la un server din internet (nu în rețeaua internă:
 * 127/8, 10/8, 172.16/12, 192.168/16, 169.254/16, 100.64/10, IPv6 ULA și link-local), verificat pe IP-ul găsit chiar la citire.
 *
 * Copie de test (staging): calendarele se citesc singure și pleacă emailuri numai pe site-ul principal: adresa gradina-ielelor.ro (sau
 * www.), fixă în cod, sau cea din constanta GI_SITE_PRINCIPAL din wp-config.php, și numai dacă WordPress nu e marcat ca mediu de test
 * (WP_ENVIRONMENT_TYPE staging, development sau local). Pe o copie, administratorul poate citi manual, dar emailurile nu pleacă niciodată.
 *
 * Ce se păstrează: pentru fiecare perioadă ocupată din calendar, unitatea, sosirea, plecarea, felul („rezervare” la Airbnb „Reserved”, „blocare” la
 * Airbnb „Not available”, „ocupat” la Booking „CLOSED - Not available”, unde nu se poate ști) și UID-ul din calendar. Descrierea evenimentului
 * (la Airbnb: linkul rezervării și ultimele cifre ale telefonului) NU se păstrează. Numele, telefonul, persoanele și nota le poate scrie echipa;
 * numele, telefonul și nota se șterg singure după numărul de zile din setări (GI_Rezervari_Panou::purge_personal).
 *
 * Rezervări noi: o rezervare care apare într-un calendar deja citit (nu la prima citire a lui) e marcată „Nou” până o vede cineva din echipă
 * și, dacă emailurile sunt pornite, se trimite un email fără date personale. Zilele închise care doar oglindesc o rezervare pe care o avem deja
 * (din altă sursă) nu sunt „noi”.
 *
 * Disponibilitatea de pe site (BRW, OVABRW) NU se atinge aici: modulul de rezervări își are propriul import de calendare.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class GI_Ical {
    const SETTINGS = 'gi_ical_setari';
    const STATE = 'gi_ical_stare';
    const ACTIVE = 'gi_ical_activ';
    /** Site-ul principal, fix (fără „www.”). Altul numai prin constanta GI_SITE_PRINCIPAL din wp-config.php (de ex. la mutarea pe alt domeniu). */
    const MAIN_HOST = 'gradina-ielelor.ro';
    const MANUAL = 'gi_ical_manual';
    const CRON = 'gi_rezervari_ical';
    const SCHEDULE = 'gi_5min';
    /** Rând în wp_options folosit ca lacăt (pus atomic, cu INSERT IGNORE): o singură citire odată. */
    const LOCK = 'gi_ical_lacat';
    const LOCK_TTL = 90;
    /** Secunde: la deschiderea panoului se recitesc numai calendarele citite mai demult de atât. */
    const FRESH = 300;
    /** Secunde între două apăsări pe „Actualizează acum”. */
    const MANUAL_GAP = 60;
    /** Secunde: cât așteaptă o citire (cu tot cu redirecționări). */
    const TIMEOUT = 6;
    const MAX_REDIRECTS = 2;
    /** Pauza după o eroare: 5 min, apoi dublă, cel mult o oră. */
    const BACKOFF_BASE = 300;
    const BACKOFF_MAX = 3600;
    /** La atâtea ore se cere calendarul întreg, chiar dacă serverul ar spune „neschimbat”. */
    const FULL_EVERY = 21600;
    /** Cel mult atâtea evenimente dintr-un calendar (un calendar adevărat al unei unități are câteva zeci). */
    const MAX_EVENTS = 3000;

    public static function init() {
        add_filter('cron_schedules', array(__CLASS__, 'schedules'));
        add_action(self::CRON, array(__CLASS__, 'cron'));
        add_action('init', array(__CLASS__, 'ensure_cron'), 20);
        register_deactivation_hook(GI_FILE, array(__CLASS__, 'deactivate'));
    }

    /** Canalele: cheie => nume afișat. */
    public static function channels() {
        return array('airbnb' => 'Airbnb', 'booking' => 'Booking');
    }

    public static function channel_label($channel) {
        $c = self::channels();
        return isset($c[$channel]) ? $c[$channel] : $channel;
    }

    /* ---------- Site-ul principal (nu o copie de test) ---------- */

    private static function norm_host($host) {
        $host = strtolower(trim((string) $host));
        return 0 === strpos($host, 'www.') ? substr($host, 4) : $host;
    }

    /** Numele serverului acestui site (fără „www.”). */
    public static function host_now() {
        return self::norm_host(wp_parse_url(home_url(), PHP_URL_HOST));
    }

    /**
     * Site-ul principal: gradina-ielelor.ro, sau ce scrie în constanta GI_SITE_PRINCIPAL din wp-config.php
     * (define('GI_SITE_PRINCIPAL', 'alt-domeniu.ro'); cu '' niciun site nu e principal). NU se salvează din pagină: o copie (staging,
     * clonă Softaculous) nu poate deveni principală doar pentru că acolo s-au făcut întâi setările.
     */
    public static function main_host() {
        return self::norm_host(defined('GI_SITE_PRINCIPAL') ? (string) GI_SITE_PRINCIPAL : self::MAIN_HOST);
    }

    /** Regula, separat (pentru test): adresa site-ului e cea principală și mediul nu e marcat ca test (staging, development, local). */
    public static function primary_rule($host, $env, $main) {
        $main = self::norm_host($main);
        return '' !== $main && self::norm_host($host) === $main && !in_array((string) $env, array('staging', 'development', 'local'), true);
    }

    /** E site-ul principal? Numai acolo se citesc calendarele singure și pleacă emailuri. */
    public static function is_primary() {
        return (bool) apply_filters('gi_ical_site_principal', self::primary_rule(self::host_now(), wp_get_environment_type(), self::main_host()));
    }

    /* ---------- Programarea (WP-Cron) ---------- */

    public static function schedules($schedules) {
        $schedules[self::SCHEDULE] = array('interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'La 5 minute (Grădina Ielelor, calendare)');
        return $schedules;
    }

    /** Citirea la 5 minute e programată numai pe site-ul principal și numai cât timp există cel puțin un link de calendar. */
    public static function ensure_cron() {
        $want = '1' === (string) get_option(self::ACTIVE) && self::is_primary();
        $next = wp_next_scheduled(self::CRON);
        if ($want && !$next) {
            wp_schedule_event(time() + 60, self::SCHEDULE, self::CRON);
        } elseif (!$want && $next) {
            wp_clear_scheduled_hook(self::CRON);
        }
    }

    /** La dezactivarea pluginului: se opresc citirea la 5 minute, verificarea rezervărilor duble și curățenia zilnică. */
    public static function deactivate() {
        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook(GI_Rezervari_Panou::CONFLICT_EVENT);
        wp_clear_scheduled_hook(GI_Rezervari_Panou::DAILY);
        wp_clear_scheduled_hook(GI_Rezervari_Panou::INDEX_EVENT);
    }

    public static function cron() {
        if (!self::feeds() || !self::is_primary()) {
            if (!self::feeds()) {
                update_option(self::ACTIVE, '0', true);
            }
            wp_clear_scheduled_hook(self::CRON);
            return;
        }
        self::refresh(60, 20, false);
        self::release_held();
    }

    /**
     * Emailurile ținute pentru zilele închise noi pe Booking (vezi GI_Rezervari_Panou::HELD), chiar dacă acum nu s-a citit nimic.
     * Sub același lacăt ca citirea; dacă e ocupat, rămân pentru rularea următoare.
     */
    private static function release_held() {
        if (!get_option(GI_Rezervari_Panou::HELD) || !self::lock()) {
            return;
        }
        $rows = GI_Rezervari_Panou::settle_new(array());
        if ($rows) {
            self::notify_new($rows);
        }
        self::unlock();
    }

    /* ---------- Setări (numai administratorul) ---------- */

    /**
     * @return array{url:array<string,array<string,string>>,email:string,emailuri:int}
     */
    public static function settings() {
        $s = get_option(self::SETTINGS, array());
        $s = is_array($s) ? $s : array();
        $out = array('url' => array(), 'email' => '', 'emailuri' => 1);
        foreach (self::channels() as $ch => $label) {
            $out['url'][$ch] = isset($s['url'][$ch]) && is_array($s['url'][$ch]) ? array_map('strval', $s['url'][$ch]) : array();
        }
        $out['email'] = isset($s['email']) ? (string) $s['email'] : '';
        $out['emailuri'] = isset($s['emailuri']) ? (int) (bool) $s['emailuri'] : 1;
        return $out;
    }

    /** Adresa la care pleacă emailurile: cea din setări sau, dacă nu e scrisă, adresa de administrare a site-ului. */
    public static function email_to() {
        $s = self::settings();
        return is_email($s['email']) ? $s['email'] : (string) get_option('admin_email');
    }

    /**
     * Calendarele legate: listă de array('canal', 'unitate', 'url'), numai pentru unitățile cunoscute.
     *
     * @return array<int,array{canal:string,unitate:string,url:string}>
     */
    public static function feeds() {
        $s = self::settings();
        $units = GI_Rezervari_Panou::grid_units();
        $out = array();
        foreach ($s['url'] as $ch => $list) {
            foreach ($list as $unit => $url) {
                if ('' !== $url && isset($units[$unit])) {
                    $out[] = array('canal' => $ch, 'unitate' => $unit, 'url' => $url);
                }
            }
        }
        return $out;
    }

    /**
     * Linkul arată bine? Numai forma lui: https, un nume de server, portul 443, fără spații sau ghilimele. NU se întreabă DNS-ul aici
     * (o problemă de rețea nu face linkul „greșit”); serverul și IP-ul se verifică la citire. (Pe WordPress-ul local de test, un filtru
     * poate permite și http://127.0.0.1.)
     */
    public static function url_ok($url) {
        $url = trim((string) $url);
        $ok = false;
        if ('' !== $url && strlen($url) <= 2000 && !preg_match('/[\s<>"\'\\\\]/', $url)) {
            $p = wp_parse_url($url);
            $host = is_array($p) && isset($p['host']) ? strtolower((string) $p['host']) : '';
            $ok = is_array($p)
                && isset($p['scheme']) && 'https' === strtolower((string) $p['scheme'])
                && '' !== $host && (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $host) || preg_match('/^\[[0-9a-f:.]+\]$/', $host))
                && empty($p['user']) && empty($p['pass'])
                && (!isset($p['port']) || 443 === (int) $p['port']);
        }
        return (bool) apply_filters('gi_ical_url_ok', $ok, $url);
    }

    /**
     * Un IP din internet (nu din rețeaua internă)? Refuză: 0/8, 10/8, 100.64/10, 127/8, 169.254/16, 172.16/12, 192.0.0/24, 192.168/16, 198.18/15,
     * 224/4 și mai sus; IPv6: ::, ::1, fc00::/7 (ULA), fe80::/10 (link-local), fec0::/10 (site-local), ff00::/8, 2001:db8::/32, 2002::/16 (6to4),
     * și IPv4 ascuns în IPv6: ::ffff:a.b.c.d, ::a.b.c.d și ::ffff:0:a.b.c.d (toate refuzate), 64:ff9b::/96 (NAT64, după IPv4-ul din el).
     */
    public static function ip_public($ip) {
        $ip = trim((string) $ip, '[] ');
        $bin = filter_var($ip, FILTER_VALIDATE_IP) ? inet_pton($ip) : false;
        if (false === $bin) {
            return false;
        }
        if (16 === strlen($bin)) {
            if (0 === strncmp($bin, "\x00\x64\xff\x9b" . str_repeat("\0", 8), 12)) {
                return self::ip_public(inet_ntop(substr($bin, 12))); // NAT64: după IPv4-ul din el
            }
            // ::/96 (::a.b.c.d, inclusiv :: și ::1), ::ffff:0:0/96 (::ffff:a.b.c.d) și ::ffff:0:0:0/96: un IPv4 scris ca IPv6, pe care sistemul
            // îl poate trimite ca IPv4 oriunde (și în rețeaua internă); nu e nevoie de el pentru Airbnb sau Booking.
            foreach (array(array('::', 96), array('::ffff:0:0', 96), array('::ffff:0:0:0', 96), array('fc00::', 7), array('fe80::', 10), array('fec0::', 10), array('ff00::', 8), array('2001:db8::', 32), array('2002::', 16)) as $net) {
                if (self::in_net($bin, inet_pton($net[0]), $net[1])) {
                    return false;
                }
            }
            return true;
        }
        $nets = array(array('0.0.0.0', 8), array('10.0.0.0', 8), array('100.64.0.0', 10), array('127.0.0.0', 8), array('169.254.0.0', 16), array('172.16.0.0', 12),
            array('192.0.0.0', 24), array('192.0.2.0', 24), array('192.168.0.0', 16), array('198.18.0.0', 15), array('198.51.100.0', 24), array('203.0.113.0', 24), array('224.0.0.0', 3));
        foreach ($nets as $net) {
            if (self::in_net($bin, inet_pton($net[0]), $net[1])) {
                return false;
            }
        }
        return true;
    }

    private static function in_net($bin, $net, $bits) {
        $bytes = intdiv($bits, 8);
        if ($bytes && 0 !== strncmp($bin, $net, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if (!$rest) {
            return true;
        }
        $mask = (0xff << (8 - $rest)) & 0xff;
        return (ord($bin[$bytes]) & $mask) === (ord($net[$bytes]) & $mask);
    }

    /** IP-urile unui nume de server (IPv4 și IPv6). Fără răspuns de la DNS: listă goală. */
    private static function resolve($host) {
        $pre = apply_filters('gi_ical_resolve', null, $host); // numai pentru testul local
        if (is_array($pre)) {
            return array_values(array_filter(array_map('strval', $pre)));
        }
        $ips = @gethostbynamel($host); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        $ips = is_array($ips) ? $ips : array();
        if (function_exists('dns_get_record') && defined('DNS_AAAA')) {
            $v6 = @dns_get_record($host, DNS_AAAA); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
            foreach ((array) $v6 as $r) {
                if (!empty($r['ipv6'])) {
                    $ips[] = (string) $r['ipv6'];
                }
            }
        }
        return array_values(array_unique($ips));
    }

    /**
     * Unde duce linkul: array(host, port, ip, nume) sau un cod de eroare: „retea” (DNS nu răspunde), „blocat” (rețea internă).
     *
     * @return array{host:string,port:int,ip:string,nume:bool}|string
     */
    private static function target($url) {
        $p = wp_parse_url($url);
        $host = strtolower((string) $p['host']);
        $scheme = strtolower((string) $p['scheme']);
        $port = isset($p['port']) ? (int) $p['port'] : ('https' === $scheme ? 443 : 80);
        $bare = trim($host, '[]');
        $is_ip = (bool) filter_var($bare, FILTER_VALIDATE_IP);
        $ips = $is_ip ? array($bare) : self::resolve($bare);
        if (!$ips) {
            return 'retea';
        }
        foreach ($ips as $ip) {
            if (!apply_filters('gi_ical_ip_ok', self::ip_public($ip), $ip, $bare, $port)) {
                return 'blocat';
            }
        }
        return array('host' => $bare, 'port' => $port, 'ip' => $ips[0], 'nume' => !$is_ip);
    }

    /** Ce se arată după salvare: numai numele serverului (ex. „www.airbnb.com/…”), nu linkul întreg, care e secret. */
    public static function mask($url) {
        $host = (string) wp_parse_url((string) $url, PHP_URL_HOST);
        return '' !== $host ? $host . '/…' : 'salvat';
    }

    /**
     * Salvează setările trimise din formular. Un câmp gol păstrează linkul salvat; bifa „scoate” îl șterge. La prima salvare (sau cu bifa
     * „acesta e site-ul principal”) se ține minte adresa acestui site: numai acolo se citesc calendarele singure și pleacă emailuri.
     *
     * @return array{errors:string[],warnings:string[],changes:string[]}
     */
    public static function save_settings($urls, $remove, $email, $emails_on) {
        $old = self::settings();
        $new = $old;
        $errors = array();
        $warnings = array();
        $changes = array();
        $units = GI_Rezervari_Panou::grid_units();
        foreach (self::channels() as $ch => $ch_label) {
            foreach ($units as $unit => $u) {
                $typed = isset($urls[$ch][$unit]) && is_scalar($urls[$ch][$unit]) ? trim((string) $urls[$ch][$unit]) : '';
                $had = isset($old['url'][$ch][$unit]) ? $old['url'][$ch][$unit] : '';
                $where = $ch_label . ', ' . $u['eticheta'];
                if (!empty($remove[$ch][$unit])) {
                    if ('' !== $had) {
                        unset($new['url'][$ch][$unit]);
                        $changes[] = $where . ': scos';
                    }
                    continue;
                }
                if ('' === $typed) {
                    continue; // câmp gol: rămâne ce era
                }
                $typed = esc_url_raw($typed, array('https', 'http'));
                if (!self::url_ok($typed)) {
                    $errors[] = 'Linkul pentru ' . $where . ' nu e bun: trebuie să fie linkul de export al calendarului și să înceapă cu https://. Nu l-am salvat.';
                    continue;
                }
                $host = strtolower((string) wp_parse_url($typed, PHP_URL_HOST));
                if (false === strpos($host, $ch) && !apply_filters('gi_ical_url_ok', false, $typed)) {
                    $warnings[] = 'Linkul pentru ' . $where . ' nu pare să fie de la ' . $ch_label . ' (' . $host . '). L-am salvat; verifică dacă e pus la rândul potrivit.';
                }
                if ($typed !== $had) {
                    $new['url'][$ch][$unit] = $typed;
                    $changes[] = $where . ': ' . ('' === $had ? 'adăugat' : 'schimbat');
                }
            }
        }
        $email = trim((string) $email);
        if ('' !== $email && !is_email($email)) {
            $errors[] = 'Adresa de email nu e bună. Am păstrat-o pe cea de dinainte.';
        } else {
            if ($email !== $old['email']) {
                $changes[] = 'adresa pentru emailuri';
            }
            $new['email'] = '' === $email ? '' : sanitize_email($email);
        }
        $new['emailuri'] = $emails_on ? 1 : 0;
        if ($new['emailuri'] !== $old['emailuri']) {
            $changes[] = $new['emailuri'] ? 'emailuri pornite' : 'emailuri oprite';
        }
        update_option(self::SETTINGS, $new, false);
        update_option(self::ACTIVE, self::feeds() ? '1' : '0', true);
        self::ensure_cron();
        return array('errors' => $errors, 'warnings' => $warnings, 'changes' => $changes);
    }

    /* ---------- Citirea ---------- */

    /** @return array<string,array<string,mixed>> starea fiecărui calendar: ultima citire reușită (ok), ultima încercare, eroarea, pauza */
    public static function state() {
        $s = get_option(self::STATE, array());
        return is_array($s) ? $s : array();
    }

    private static function feed_id($channel, $unit) {
        return $channel . ':' . $unit;
    }

    private static function state_defaults() {
        return array('ok' => 0, 'incercat' => 0, 'eroare' => '', 'n' => 0, 'h' => '', 'hu' => '', 'etag' => '', 'lm' => '', 'plin' => 0, 'esecuri' => 0, 'pauza' => 0, 'cod' => 0);
    }

    /** Cel puțin un calendar (care nu e în pauză după erori) a fost încercat mai demult de $age secunde (sau niciodată)? */
    public static function stale($age = self::FRESH) {
        $state = self::state();
        foreach (self::feeds() as $f) {
            $id = self::feed_id($f['canal'], $f['unitate']);
            $st = isset($state[$id]) ? array_merge(self::state_defaults(), (array) $state[$id]) : self::state_defaults();
            if ((int) $st['pauza'] > time() && $st['hu'] === substr(md5($f['url']), 0, 12)) {
                continue;
            }
            if (!$st['incercat'] || (time() - (int) $st['incercat']) >= $age) {
                return true;
            }
        }
        return false;
    }

    /**
     * Lacătul citirii: un rând în wp_options pus cu INSERT IGNORE (atomic: dacă două cereri încearcă deodată, numai una reușește).
     * Un lacăt rămas de la o citire întreruptă expiră după LOCK_TTL secunde și se preia tot atomic.
     */
    public static function lock() {
        global $wpdb;
        $now = time();
        $previous = $wpdb->suppress_errors(true);
        $got = (bool) $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, (string) ($now + self::LOCK_TTL)));
        if (!$got) {
            $until = (string) $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK));
            if ('' !== $until && (int) $until < $now) {
                $got = (bool) $wpdb->query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) ($now + self::LOCK_TTL), self::LOCK, $until));
            }
        }
        $wpdb->suppress_errors($previous);
        wp_cache_delete(self::LOCK, 'options');
        return $got;
    }

    public static function unlock() {
        global $wpdb;
        $wpdb->delete($wpdb->options, array('option_name' => self::LOCK), array('%s'));
        wp_cache_delete(self::LOCK, 'options');
    }

    /** Pauza după a n-a eroare la rând: 5, 10, 20, 40, apoi 60 de minute (sau cât cere serverul, tot cel mult o oră). */
    private static function backoff($failures, $retry_after) {
        $wait = self::BACKOFF_BASE * (2 ** max(0, min(6, (int) $failures - 1)));
        return (int) min(self::BACKOFF_MAX, max($wait, (int) $retry_after));
    }

    /**
     * Citește calendarele mai vechi de $max_age secunde (0 = toate), fără cele în pauză după erori. O citire nouă începe numai dacă încape
     * în $budget secunde (fiecare durează cel mult TIMEOUT). Cele încercate mai demult se citesc primele; ce nu încape se citește data viitoare.
     * $manual = cerută de cineva din echipă (buton, setări): merge și pe o copie de test, dar și acolo fără emailuri.
     *
     * @return array{citite:int,erori:int,amanate:int,schimbat:bool,ocupat:bool,oprit:bool,pauza:int}
     */
    public static function refresh($max_age = 0, $budget = 10, $manual = false) {
        $out = array('citite' => 0, 'erori' => 0, 'amanate' => 0, 'schimbat' => false, 'ocupat' => false, 'oprit' => false, 'pauza' => 0);
        $feeds = self::feeds();
        if (!$feeds) {
            return $out;
        }
        if (!$manual && !self::is_primary()) {
            $out['oprit'] = true; // copie de test: calendarele nu se citesc singure
            return $out;
        }
        if (!self::lock()) {
            $out['ocupat'] = true; // altă citire e în curs (alt coleg sau programarea): nu le cerem calendarele de două ori
            return $out;
        }
        $start = microtime(true);
        $state = self::state();
        $known = array();
        foreach ($feeds as $f) {
            $known[self::feed_id($f['canal'], $f['unitate'])] = true;
        }
        foreach (array_keys($state) as $id) {
            if (!isset($known[$id])) {
                unset($state[$id]); // numai un link scos din setări; cele necitite acum își păstrează starea
            }
        }
        usort($feeds, function ($a, $b) use ($state) {
            $ta = isset($state[$a['canal'] . ':' . $a['unitate']]['incercat']) ? (int) $state[$a['canal'] . ':' . $a['unitate']]['incercat'] : 0;
            $tb = isset($state[$b['canal'] . ':' . $b['unitate']]['incercat']) ? (int) $state[$b['canal'] . ':' . $b['unitate']]['incercat'] : 0;
            return $ta - $tb;
        });
        $new_ids = array();
        foreach ($feeds as $f) {
            $id = self::feed_id($f['canal'], $f['unitate']);
            $st = isset($state[$id]) && is_array($state[$id]) ? array_merge(self::state_defaults(), $state[$id]) : self::state_defaults();
            $hash = substr(md5($f['url']), 0, 12);
            $new_link = $st['hu'] !== $hash;
            if ($new_link) {
                // link nou sau schimbat: se citește acum, fără pauză și fără „neschimbat” moștenite de la linkul vechi
                $st = array_merge($st, array('pauza' => 0, 'esecuri' => 0, 'etag' => '', 'lm' => ''));
            }
            if (!$new_link && $max_age > 0 && $st['incercat'] && (time() - (int) $st['incercat']) < $max_age) {
                continue;
            }
            if ((int) $st['pauza'] > time()) {
                $out['amanate']++; // după erori, așteptăm până la ora din „reîncerc la”
                $out['pauza'] = $out['pauza'] ? min($out['pauza'], (int) $st['pauza']) : (int) $st['pauza'];
                continue;
            }
            if ((microtime(true) - $start) + self::TIMEOUT > $budget) {
                break; // restul, la următoarea citire
            }
            $first = empty($st['ok']) || $st['h'] !== $hash; // prima citire a acestui link: fără „Nou” și fără emailuri
            $cond = (!$first && (time() - (int) $st['plin']) < self::FULL_EVERY) ? array('etag' => $st['etag'], 'lm' => $st['lm']) : array();
            $res = self::fetch($f['url'], $cond);
            $st['incercat'] = time();
            $st['hu'] = $hash;
            $st['cod'] = (int) $res['cod'];
            if ($res['ok']) {
                if (!$res['neschimbat']) {
                    $r = self::store($f['canal'], $f['unitate'], $res['evenimente'], $first);
                    $new_ids = array_merge($new_ids, $r['noi']);
                    $out['schimbat'] = $out['schimbat'] || $r['schimbat'];
                    $st['n'] = $r['n'];
                    $st['plin'] = time();
                }
                $st = array_merge($st, array('ok' => time(), 'eroare' => '', 'h' => $hash, 'etag' => $res['etag'], 'lm' => $res['lm'], 'esecuri' => 0, 'pauza' => 0));
                $out['citite']++;
            } else {
                $st['eroare'] = $res['eroare'];
                $st['esecuri'] = (int) $st['esecuri'] + 1;
                $st['pauza'] = time() + self::backoff($st['esecuri'], $res['dupa']);
                $out['erori']++;
            }
            $state[$id] = $st;
        }
        update_option(self::STATE, $state, false);
        if ($out['citite'] || $out['erori']) {
            // Tot sub lacăt: altă citire (alt coleg, programarea) nu poate trimite aceleași emailuri în paralel.
            $rows = GI_Rezervari_Panou::settle_new($new_ids);
            if ($rows) {
                self::notify_new($rows);
            }
            GI_Rezervari_Panou::check_conflicts(true);
        }
        self::unlock();
        return $out;
    }

    /**
     * Descarcă și citește un calendar: numai https, cel mult MAX_REDIRECTS redirecționări (și ele https), fiecare server verificat
     * (IP din internet) chiar înainte de cerere; cu cURL, cererea merge exact la IP-ul verificat. Cu $cond (etag, lm), întreabă
     * „s-a schimbat ceva?”; 304 = neschimbat.
     *
     * @return array{ok:bool,eroare:string,evenimente:array<int,array<string,string>>,neschimbat:bool,etag:string,lm:string,dupa:int,cod:int}
     */
    public static function fetch($url, $cond = array()) {
        $out = array('ok' => false, 'eroare' => '', 'evenimente' => array(), 'neschimbat' => false, 'etag' => '', 'lm' => '', 'dupa' => 0, 'cod' => 0);
        $start = microtime(true);
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if (!self::url_ok($url)) {
                $out['eroare'] = $hop ? 'redirect' : 'adresa';
                return $out;
            }
            $target = self::target($url);
            if (is_string($target)) {
                $out['eroare'] = $target;
                return $out;
            }
            $left = self::TIMEOUT - (microtime(true) - $start);
            if ($left < 1) {
                $out['eroare'] = 'retea';
                return $out;
            }
            $headers = array('Accept' => 'text/calendar, text/plain;q=0.8, */*;q=0.5');
            if (!empty($cond['etag'])) {
                $headers['If-None-Match'] = (string) $cond['etag'];
            }
            if (!empty($cond['lm'])) {
                $headers['If-Modified-Since'] = (string) $cond['lm'];
            }
            $pin = function ($handle) use ($target) {
                // Cererea merge exact la IP-ul verificat mai sus (nu la altul, dacă DNS-ul s-ar schimba între timp).
                if ($target['nume'] && defined('CURLOPT_RESOLVE') && $handle) {
                    $ip = false !== strpos($target['ip'], ':') ? '[' . $target['ip'] . ']' : $target['ip'];
                    curl_setopt($handle, CURLOPT_RESOLVE, array($target['host'] . ':' . $target['port'] . ':' . $ip)); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
                }
            };
            add_action('http_api_curl', $pin, 10, 1);
            $response = wp_safe_remote_get($url, array(
                'timeout' => max(1, (int) floor($left)),
                'redirection' => 0, // redirecționările le urmăm noi, ca să verificăm fiecare adresă
                'limit_response_size' => 3 * MB_IN_BYTES,
                'headers' => $headers,
            ));
            remove_action('http_api_curl', $pin, 10);
            if (is_wp_error($response)) {
                $out['eroare'] = 'retea';
                return $out;
            }
            $code = (int) wp_remote_retrieve_response_code($response);
            $out['cod'] = $code;
            if (in_array($code, array(301, 302, 303, 307, 308), true)) {
                $location = trim((string) wp_remote_retrieve_header($response, 'location'));
                if ('' === $location) {
                    $out['eroare'] = 'http';
                    return $out;
                }
                $url = WP_Http::make_absolute_url($location, $url);
                continue;
            }
            if (304 === $code && $cond) {
                $out['ok'] = true;
                $out['neschimbat'] = true;
                $out['etag'] = (string) $cond['etag'];
                $out['lm'] = (string) $cond['lm'];
                return $out;
            }
            if ($code < 200 || $code >= 300) {
                $out['eroare'] = 'http';
                $retry = trim((string) wp_remote_retrieve_header($response, 'retry-after'));
                if (in_array($code, array(429, 503), true) && ctype_digit($retry)) {
                    $out['dupa'] = (int) $retry;
                }
                return $out;
            }
            $events = self::parse((string) wp_remote_retrieve_body($response));
            if (null === $events) {
                $out['eroare'] = 'format';
                return $out;
            }
            $out['ok'] = true;
            $out['evenimente'] = $events;
            $out['etag'] = substr(trim((string) wp_remote_retrieve_header($response, 'etag')), 0, 200);
            $out['lm'] = substr(trim((string) wp_remote_retrieve_header($response, 'last-modified')), 0, 100);
            return $out;
        }
        $out['eroare'] = 'redirect'; // prea multe redirecționări
        return $out;
    }

    /** Textul pe înțeles al unei erori de citire (fără linkul, care e secret). */
    public static function error_text($code) {
        $map = array(
            'adresa' => 'linkul nu e bun',
            'retea' => 'nu răspunde',
            'http' => 'răspunde cu o eroare',
            'format' => 'ce primim nu e un calendar',
            'blocat' => 'adresa duce într-o rețea internă, nu o citim',
            'redirect' => 'trimite mai departe la o adresă nepermisă',
        );
        return isset($map[$code]) ? $map[$code] : 'eroare necunoscută';
    }

    /**
     * Citește textul unui calendar .ics (RFC 5545): DTSTART, DTEND, SUMMARY, UID, STATUS. Întoarce null dacă nu e un calendar.
     *
     * @return array<int,array{uid:string,sosire:string,plecare:string,rezumat:string}>|null
     */
    public static function parse($text) {
        $text = str_replace(array("\r\n", "\r"), "\n", (string) $text);
        if (0 === strpos($text, "\xEF\xBB\xBF")) {
            $text = substr($text, 3);
        }
        if (false === stripos($text, 'BEGIN:VCALENDAR')) {
            return null;
        }
        // Un calendar adevărat se termină cu END:VCALENDAR. Fără el, descărcarea a fost tăiată (limita de 3 MB a WordPress taie fără eroare,
        // sau conexiunea s-a întrerupt): nu o luăm drept calendar cu mai puține rezervări (cele lipsă ar fi socotite „anulate”).
        if (false === stripos($text, 'END:VCALENDAR')) {
            return null;
        }
        $text = preg_replace("/\n[ \t]/", '', $text); // rândurile continuate (care încep cu spațiu) se lipesc de cel dinainte
        if (null === $text) {
            return null; // expresia a eșuat (text prea mare): nu e „calendar gol”
        }
        $out = array();
        $found = preg_match_all('/^BEGIN:VEVENT\s*$(.*?)^END:VEVENT\s*$/ims', (string) $text, $blocks);
        if (false === $found) {
            return null; // expresia a eșuat (de ex. un eveniment uriaș): NU e „calendar gol”, altfel toate rezervările ar fi socotite anulate
        }
        if (!$found) {
            return $out;
        }
        foreach ($blocks[1] as $block) {
            if (count($out) >= self::MAX_EVENTS) {
                return null; // prea multe evenimente: refuzăm calendarul (eroare vizibilă), nu tăiem pe tăcute coada (ar fi socotită „anulată”)
            }
            $props = array();
            foreach (explode("\n", trim($block)) as $line) {
                $p = self::split_line($line);
                if ($p && !isset($props[$p['name']])) {
                    $props[$p['name']] = $p;
                }
            }
            if (isset($props['STATUS']) && 'CANCELLED' === strtoupper(trim($props['STATUS']['value']))) {
                continue;
            }
            $start = isset($props['DTSTART']) ? self::to_date($props['DTSTART']) : '';
            if ('' === $start) {
                continue;
            }
            $end = isset($props['DTEND']) ? self::to_date($props['DTEND']) : '';
            if ('' === $end && isset($props['DURATION']) && preg_match('/^P(?:(\d+)W)?(?:(\d+)D)?/i', trim($props['DURATION']['value']), $d)) {
                $days = (isset($d[1]) ? (int) $d[1] * 7 : 0) + (isset($d[2]) ? (int) $d[2] : 0);
                $end = gmdate('Y-m-d', strtotime($start . ' 12:00:00 UTC') + max(1, $days) * DAY_IN_SECONDS);
            }
            if ('' === $end || $end <= $start) {
                $end = gmdate('Y-m-d', strtotime($start . ' 12:00:00 UTC') + DAY_IN_SECONDS); // o zi, ca în standard
            }
            $summary = isset($props['SUMMARY']) ? self::unescape($props['SUMMARY']['value']) : '';
            $uid = isset($props['UID']) ? trim($props['UID']['value']) : '';
            if ('' === $uid) {
                $uid = 'fara-uid-' . md5($start . '|' . $end . '|' . $summary);
            }
            $out[] = array('uid' => mb_substr($uid, 0, 255), 'sosire' => $start, 'plecare' => $end, 'rezumat' => mb_substr(wp_strip_all_tags($summary), 0, 120));
        }
        return $out;
    }

    /** Un rând „NUME;PARAM=val;...:valoare” → array('name', 'params', 'value'); două puncte din ghilimele nu despart. */
    private static function split_line($line) {
        $len = strlen($line);
        $quoted = false;
        for ($i = 0; $i < $len; $i++) {
            $c = $line[$i];
            if ('"' === $c) {
                $quoted = !$quoted;
            } elseif (':' === $c && !$quoted) {
                $head = explode(';', substr($line, 0, $i));
                $name = strtoupper(trim(array_shift($head)));
                $params = array();
                foreach ($head as $h) {
                    $kv = explode('=', $h, 2);
                    $params[strtoupper(trim($kv[0]))] = isset($kv[1]) ? trim($kv[1], " \"") : '';
                }
                return '' === $name ? null : array('name' => $name, 'params' => $params, 'value' => (string) substr($line, $i + 1));
            }
        }
        return null;
    }

    /** O dată din calendar (zi întreagă, oră UTC, oră cu fus orar sau oră „locală”) → Y-m-d, în ora site-ului. */
    private static function to_date($prop) {
        $v = trim($prop['value']);
        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $v, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[1] . '-' . $m[2] . '-' . $m[3] : '';
        }
        if (!preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/', $v, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return '';
        }
        $iso = $m[1] . '-' . $m[2] . '-' . $m[3] . ' ' . $m[4] . ':' . $m[5] . ':' . $m[6];
        try {
            if ('Z' === $m[7]) {
                $dt = new DateTime($iso, new DateTimeZone('UTC'));
            } elseif (!empty($prop['params']['TZID'])) {
                $dt = new DateTime($iso, new DateTimeZone($prop['params']['TZID']));
            } else {
                return $m[1] . '-' . $m[2] . '-' . $m[3]; // oră fără fus: se ia ziua așa cum e scrisă
            }
            $dt->setTimezone(wp_timezone());
            return $dt->format('Y-m-d');
        } catch (Exception $e) {
            return $m[1] . '-' . $m[2] . '-' . $m[3];
        }
    }

    private static function unescape($v) {
        return trim(str_replace(array('\\n', '\\N', '\\,', '\\;', '\\\\'), array(' ', ' ', ',', ';', '\\'), (string) $v));
    }

    /**
     * Ce fel de eveniment e, după rezumatul din calendar:
     *  - Airbnb: „Reserved” = rezervare; „Not available” / „Airbnb (Not available)” / „Blocked” = blocare (zile închise de gazdă sau aduse din alt calendar);
     *  - Booking: „CLOSED - Not available” = ocupat (Booking nu spune dacă e o rezervare sau o blocare).
     */
    public static function classify($channel, $summary) {
        $s = strtolower(remove_accents((string) $summary));
        if (preg_match('/reserved|rezervat|booked|reservation/', $s)) {
            return 'rezervare';
        }
        if ('airbnb' === $channel && preg_match('/not available|unavailable|blocked|indisponibil|closed/', $s)) {
            return 'blocare';
        }
        return 'ocupat';
    }

    /**
     * Pune în baza de date evenimentele unui calendar. Cheia unui eveniment e UID + ziua sosirii (unele calendare repetă același UID).
     * Evenimentele terminate de mai mult timp decât păstrăm datele (setarea „zile”) nu se mai iau în seamă, iar o ședere deja terminată care
     * dispare din calendar nu e „anulată”. O rezervare cu zilele schimbate (același UID) își păstrează notele echipei. Dacă un calendar schimbă
     * UID-urile la fiecare export, un eveniment cu aceleași zile ia locul celui dispărut (nu e „nou”).
     *
     * @return array{noi:int[],schimbat:bool,n:int}
     */
    private static function store($channel, $unit, $events, $first) {
        global $wpdb;
        $table = GI_Rezervari_Panou::table_ical();
        $now = current_time('mysql', true);
        $today = wp_date('Y-m-d');
        $floor = GI_Rezervari_Panou::keep_floor();
        $changed = false;
        $new_ids = array();
        $previous = $wpdb->suppress_errors(true);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, cheie, uid, sosire, plecare, clasa, activ FROM {$table} WHERE sursa = %s AND unitate = %s AND plecare >= %s", $channel, $unit, $floor)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = array();
        foreach ((array) $rows as $r) {
            $existing[$r->cheie] = $r;
        }
        $current = array();
        $uid_count = array();
        foreach ($events as $e) {
            if ($e['plecare'] < $floor) {
                continue; // terminat de mult: nu-l mai păstrăm
            }
            $current[md5($channel . '|' . $unit . '|' . $e['uid'] . '|' . $e['sosire'])] = $e;
            $uid_count[$e['uid']] = isset($uid_count[$e['uid']]) ? $uid_count[$e['uid']] + 1 : 1;
        }
        $gone = array_diff_key($existing, $current);
        foreach ($current as $key => $e) {
            $class = self::classify($channel, $e['rezumat']);
            if (isset($existing[$key])) {
                $r = $existing[$key];
                if ($r->plecare !== $e['plecare'] || $r->clasa !== $class || 1 !== (int) $r->activ) {
                    $wpdb->update($table, array('plecare' => $e['plecare'], 'clasa' => $class, 'activ' => 1, 'actualizat' => $now), array('id' => (int) $r->id), array('%s', '%s', '%d', '%s'), array('%d'));
                    $changed = true;
                }
                continue;
            }
            $twin = null;
            $same_days = false;
            if (1 === $uid_count[$e['uid']]) {
                $same = array();
                foreach ($gone as $gk => $g) {
                    if ($g->uid === $e['uid']) {
                        $same[$gk] = $g;
                    }
                }
                if (1 === count($same)) {
                    $twin = reset($same); // aceeași rezervare, cu alte zile
                    unset($gone[key($same)]);
                }
            }
            if (!$twin) {
                foreach ($gone as $gk => $g) {
                    if ($g->sosire === $e['sosire'] && $g->plecare === $e['plecare'] && 1 === (int) $g->activ) {
                        $twin = $g; // același eveniment, cu UID nou
                        $same_days = true;
                        unset($gone[$gk]);
                        break;
                    }
                }
            }
            if ($twin) {
                $wpdb->update($table, array('cheie' => $key, 'uid' => $e['uid'], 'sosire' => $e['sosire'], 'plecare' => $e['plecare'], 'clasa' => $class, 'activ' => 1, 'actualizat' => $now), array('id' => (int) $twin->id), array('%s', '%s', '%s', '%s', '%s', '%d', '%s'), array('%d'));
                $changed = $changed || !$same_days || 1 !== (int) $twin->activ;
                continue;
            }
            // „Nou” numai pentru ce poate fi o rezervare, încă neterminată, și numai după prima citire a calendarului.
            $is_new = !$first && 'blocare' !== $class && $e['plecare'] > $today;
            $wpdb->insert($table, array(
                'cheie' => $key,
                'sursa' => $channel,
                'unitate' => $unit,
                'uid' => $e['uid'],
                'sosire' => $e['sosire'],
                'plecare' => $e['plecare'],
                'clasa' => $class,
                'activ' => 1,
                'gasit' => $now,
                'actualizat' => $now,
                'vazut' => $is_new ? null : $now,
            ), array('%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s'));
            $changed = true;
            if ($is_new && $wpdb->insert_id) {
                $new_ids[] = (int) $wpdb->insert_id;
            }
        }
        foreach ($gone as $g) {
            if (1 === (int) $g->activ && $g->plecare > $today) {
                $wpdb->update($table, array('activ' => 0, 'actualizat' => $now), array('id' => (int) $g->id), array('%d', '%s'), array('%d'));
                $changed = true; // anulată pe Airbnb sau Booking: nu mai apare în panou
            }
        }
        $wpdb->suppress_errors($previous);
        return array('noi' => $new_ids, 'schimbat' => $changed, 'n' => count($current));
    }

    /* ---------- Emailuri ---------- */

    /** Pot pleca emailuri? (setarea pornită, o adresă validă și site-ul principal: o copie de test nu trimite niciodată) */
    public static function emails_on() {
        $s = self::settings();
        return !empty($s['emailuri']) && is_email(self::email_to()) && self::is_primary();
    }

    /** Textul unei rezervări noi, fără date personale: „Rezervare nouă pe Airbnb: Bungalow 2, 12–14 iun”. */
    public static function new_line($row) {
        $units = GI_Rezervari_Panou::grid_units();
        $unit = isset($units[$row['unitate']]) ? $units[$row['unitate']]['eticheta'] : $row['unitate'];
        $what = 'rezervare' === $row['clasa'] ? 'Rezervare nouă pe ' . self::channel_label($row['sursa']) : 'Zile ocupate noi pe ' . self::channel_label($row['sursa']) . ' (rezervare sau blocare)';
        return $what . ': ' . $unit . ', ' . GI_Rezervari_Panou::range_text($row['sosire'], $row['plecare']);
    }

    private static function notify_new($rows) {
        if (!self::emails_on()) {
            return;
        }
        $lines = array_map(array(__CLASS__, 'new_line'), $rows);
        $subject = 1 === count($lines) ? $lines[0] : count($lines) . ' rezervări noi pe Airbnb sau Booking';
        $body = implode("\n", $lines) . "\n\n"
            . 'Le vezi în Zona echipei → Rezervări: ' . GI_Zona::url('rezervari') . "\n\n"
            . 'Calendarele Airbnb și Booking nu au nume sau telefoane. Le poți scrie tu, în panou, la fiecare rezervare.' . "\n"
            . 'Emailurile acestea se opresc din Zona echipei → Rezervări → Setări.';
        self::mail($subject, $body);
    }

    /** Trimite un email echipei (adresa din setări). Nu pune niciodată linkurile calendarelor sau date ale turiștilor. */
    public static function mail($subject, $body) {
        if (!self::emails_on()) {
            return false;
        }
        return (bool) wp_mail(self::email_to(), '[Grădina Ielelor] ' . $subject, $body);
    }

    /* ---------- Starea, pentru afișare ---------- */

    /**
     * Pentru fiecare canal: câte calendare sunt legate, cea mai veche citire reușită, dacă unele n-au fost încă încercate și calendarele care
     * nu s-au putut citi (cu ora la care se reîncearcă).
     *
     * @return array<string,array{n:int,ok:int,niciodata:bool,erori:array<int,array{unitate:string,text:string,ok:int,pauza:int}>}>
     */
    public static function status() {
        $state = self::state();
        $units = GI_Rezervari_Panou::grid_units();
        $out = array();
        foreach (self::channels() as $ch => $label) {
            $out[$ch] = array('n' => 0, 'ok' => 0, 'niciodata' => false, 'erori' => array());
        }
        foreach (self::feeds() as $f) {
            $id = self::feed_id($f['canal'], $f['unitate']);
            $st = isset($state[$id]) ? array_merge(self::state_defaults(), (array) $state[$id]) : self::state_defaults();
            $c = &$out[$f['canal']];
            $c['n']++;
            $ok = !empty($st['ok']) ? (int) $st['ok'] : 0;
            if (!$ok) {
                if (empty($st['eroare'])) {
                    $c['niciodata'] = true; // legat de curând, încă necitit (cele cu eroare se arată separat)
                }
            } elseif (!$c['ok'] || $ok < $c['ok']) {
                $c['ok'] = $ok;
            }
            if (!empty($st['eroare'])) {
                $c['erori'][] = array('unitate' => $units[$f['unitate']]['eticheta'], 'text' => self::error_text($st['eroare']), 'ok' => $ok, 'pauza' => (int) $st['pauza'] > time() ? (int) $st['pauza'] : 0);
            }
            unset($c);
        }
        return $out;
    }
}
