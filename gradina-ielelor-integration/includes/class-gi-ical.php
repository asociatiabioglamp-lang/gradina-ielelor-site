<?php
/**
 * Calendarele Airbnb și Booking (iCal), citite direct de site-ul nostru, fără alt serviciu la mijloc.
 *
 * Fiecare unitate (Glamping 1–4, Bungalow 1–4) are pe Airbnb și pe Booking un link de export al calendarului (.ics). Proprietara le pune în
 * Zona echipei → Rezervări → Setări calendare (numai administratorul). Linkurile sunt SECRETE: stau numai în baza de date a site-ului,
 * nu se scriu în istoric, în emailuri sau în mesajele de eroare și nu se mai arată întregi după salvare.
 *
 * Cum se citesc:
 *  - la deschiderea panoului „Rezervări”, calendarele citite acum mai mult de 2 minute se recitesc (în fundal, din browser; pagina se reîncarcă
 *    singură dacă a apărut ceva nou);
 *  - la fiecare 5 minute, din WP-Cron (programare proprie, oprită la dezactivarea pluginului); WP-Cron rulează numai când cineva deschide site-ul,
 *    de aceea docs/rezervari-panou.md explică cum se pune o sarcină cron adevărată în cPanel;
 *  - cu butonul „Actualizează acum”.
 * Airbnb și Booking își actualizează ele însele exportul calendarului la câteva minute sau mai rar: „imediat” înseamnă cât de repede
 * actualizează ele exportul, plus cel mult 5 minute.
 *
 * Ce se păstrează: pentru fiecare zi ocupată din calendar, unitatea, sosirea, plecarea, felul („rezervare” la Airbnb „Reserved”, „blocare” la
 * Airbnb „Not available”, „ocupat” la Booking „CLOSED - Not available”, unde nu se poate ști) și UID-ul din calendar. Descrierea evenimentului
 * (la Airbnb: linkul rezervării și ultimele cifre ale telefonului) NU se păstrează. Numele, telefonul, persoanele și nota le poate scrie echipa.
 * Rândurile cu plecarea mai veche de 90 de zile se șterg singure.
 *
 * Rezervări noi: o rezervare care apare într-un calendar deja citit (nu la prima citire a lui) e marcată „Nou” până o vede cineva din echipă
 * și, dacă emailurile sunt pornite, se trimite un email fără date personale (calendarele nu au nume sau telefoane).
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
    const CRON = 'gi_rezervari_ical';
    const SCHEDULE = 'gi_5min';
    const LOCK = 'gi_ical_lacat';
    /** Secunde: la deschiderea panoului se recitesc calendarele citite mai demult de atât. */
    const FRESH = 120;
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

    /* ---------- Programarea (WP-Cron) ---------- */

    public static function schedules($schedules) {
        $schedules[self::SCHEDULE] = array('interval' => 5 * MINUTE_IN_SECONDS, 'display' => 'La 5 minute (Grădina Ielelor, calendare)');
        return $schedules;
    }

    /** Citirea la 5 minute e programată numai cât timp există cel puțin un link de calendar. */
    public static function ensure_cron() {
        $active = '1' === (string) get_option(self::ACTIVE);
        $next = wp_next_scheduled(self::CRON);
        if ($active && !$next) {
            wp_schedule_event(time() + 60, self::SCHEDULE, self::CRON);
        } elseif (!$active && $next) {
            wp_clear_scheduled_hook(self::CRON);
        }
    }

    /** La dezactivarea pluginului: se opresc citirea la 5 minute și verificarea programată a rezervărilor duble. */
    public static function deactivate() {
        wp_clear_scheduled_hook(self::CRON);
        wp_clear_scheduled_hook(GI_Rezervari_Panou::CONFLICT_EVENT);
    }

    public static function cron() {
        if (!self::feeds()) {
            update_option(self::ACTIVE, '0', true);
            wp_clear_scheduled_hook(self::CRON);
            return;
        }
        self::refresh(60, 20);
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

    /** Linkul e bun? Numai https, adresă validă. (Pe WordPress-ul local de test, un filtru poate permite și http://127.0.0.1.) */
    public static function url_ok($url) {
        $url = trim((string) $url);
        $ok = strlen($url) <= 2000 && 0 === stripos($url, 'https://') && false !== wp_http_validate_url($url) && !preg_match('/[\s<>"\']/', $url);
        return (bool) apply_filters('gi_ical_url_ok', $ok, $url);
    }

    /** Ce se arată după salvare: numai numele serverului (ex. „www.airbnb.com/…”), nu linkul întreg, care e secret. */
    public static function mask($url) {
        $host = (string) wp_parse_url((string) $url, PHP_URL_HOST);
        return '' !== $host ? $host . '/…' : 'salvat';
    }

    /**
     * Salvează setările trimise din formular. Un câmp gol păstrează linkul salvat; bifa „scoate” îl șterge.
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

    /** @return array<string,array<string,mixed>> starea fiecărui calendar: ultima citire reușită (ok), ultima încercare, eroarea */
    public static function state() {
        $s = get_option(self::STATE, array());
        return is_array($s) ? $s : array();
    }

    private static function feed_id($channel, $unit) {
        return $channel . ':' . $unit;
    }

    /** Cel puțin un calendar a fost încercat mai demult de $age secunde (sau niciodată)? */
    public static function stale($age = self::FRESH) {
        $state = self::state();
        foreach (self::feeds() as $f) {
            $id = self::feed_id($f['canal'], $f['unitate']);
            if (empty($state[$id]['incercat']) || (time() - (int) $state[$id]['incercat']) >= $age) {
                return true;
            }
        }
        return false;
    }

    /**
     * Citește calendarele mai vechi de $max_age secunde (0 = toate), cel mult $budget secunde în total (plus o ultimă citire, de cel mult 8 secunde),
     * ca să nu treacă de limita de timp a serverului. Cele încercate mai demult se citesc primele; ce nu încape se citește data viitoare.
     *
     * @return array{citite:int,erori:int,schimbat:bool,ocupat:bool}
     */
    public static function refresh($max_age = 0, $budget = 18) {
        $out = array('citite' => 0, 'erori' => 0, 'schimbat' => false, 'ocupat' => false);
        $feeds = self::feeds();
        if (!$feeds) {
            return $out;
        }
        if (get_transient(self::LOCK)) {
            $out['ocupat'] = true; // altă citire e în curs (alt coleg sau programarea): nu le cerem calendarele de două ori
            return $out;
        }
        set_transient(self::LOCK, 1, 3 * MINUTE_IN_SECONDS);
        $start = microtime(true);
        $state = self::state();
        usort($feeds, function ($a, $b) use ($state) {
            $ta = isset($state[$a['canal'] . ':' . $a['unitate']]['incercat']) ? (int) $state[$a['canal'] . ':' . $a['unitate']]['incercat'] : 0;
            $tb = isset($state[$b['canal'] . ':' . $b['unitate']]['incercat']) ? (int) $state[$b['canal'] . ':' . $b['unitate']]['incercat'] : 0;
            return $ta - $tb;
        });
        $new_rows = array();
        $known = array();
        foreach ($feeds as $f) {
            $id = self::feed_id($f['canal'], $f['unitate']);
            $known[$id] = true;
            $st = isset($state[$id]) && is_array($state[$id]) ? $state[$id] : array();
            $st = array_merge(array('ok' => 0, 'incercat' => 0, 'eroare' => '', 'n' => 0, 'h' => ''), $st);
            if ($max_age > 0 && $st['incercat'] && (time() - (int) $st['incercat']) < $max_age) {
                continue;
            }
            if ((microtime(true) - $start) > $budget) {
                break; // restul, la următoarea citire
            }
            $hash = substr(md5($f['url']), 0, 12);
            $first = empty($st['ok']) || $st['h'] !== $hash; // prima citire a acestui link: fără „Nou” și fără emailuri
            $events = self::fetch($f['url']);
            $st['incercat'] = time();
            if (is_array($events)) {
                $r = self::store($f['canal'], $f['unitate'], $events, $first);
                $new_rows = array_merge($new_rows, $r['noi']);
                $out['schimbat'] = $out['schimbat'] || $r['schimbat'];
                $st['ok'] = time();
                $st['eroare'] = '';
                $st['n'] = count($events);
                $st['h'] = $hash;
                $out['citite']++;
            } else {
                $st['eroare'] = (string) $events;
                $out['erori']++;
            }
            $state[$id] = $st;
        }
        foreach (array_keys($state) as $id) {
            if (!isset($known[$id])) {
                unset($state[$id]); // un link scos din setări
            }
        }
        update_option(self::STATE, $state, false);
        delete_transient(self::LOCK);
        if (!$out['citite'] && !$out['erori']) {
            return $out; // toate erau citite de curând: nimic de verificat
        }
        self::purge();
        if ($new_rows) {
            self::notify_new($new_rows);
        }
        GI_Rezervari_Panou::check_conflicts(true);
        return $out;
    }

    /**
     * Descarcă și citește un calendar. Întoarce lista evenimentelor sau un cod de eroare (adresa, retea, http, format).
     *
     * @return array<int,array<string,string>>|string
     */
    public static function fetch($url) {
        if (!self::url_ok($url)) {
            return 'adresa';
        }
        $response = wp_safe_remote_get($url, array(
            'timeout' => 8,
            'redirection' => 3,
            'limit_response_size' => 3 * MB_IN_BYTES,
            'headers' => array('Accept' => 'text/calendar, text/plain;q=0.8, */*;q=0.5'),
        ));
        if (is_wp_error($response)) {
            return 'retea';
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code < 200 || $code >= 300) {
            return 'http';
        }
        $events = self::parse((string) wp_remote_retrieve_body($response));
        return null === $events ? 'format' : $events;
    }

    /** Textul pe înțeles al unei erori de citire (fără linkul, care e secret). */
    public static function error_text($code) {
        $map = array(
            'adresa' => 'linkul nu e bun',
            'retea' => 'nu răspunde',
            'http' => 'răspunde cu o eroare',
            'format' => 'ce primim nu e un calendar',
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
        $text = preg_replace("/\n[ \t]/", '', $text); // rândurile continuate (care încep cu spațiu) se lipesc de cel dinainte
        $out = array();
        if (!preg_match_all('/^BEGIN:VEVENT\s*$(.*?)^END:VEVENT\s*$/ims', (string) $text, $blocks)) {
            return $out;
        }
        foreach ($blocks[1] as $block) {
            if (count($out) >= self::MAX_EVENTS) {
                break;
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
     * Pune în baza de date evenimentele unui calendar. O rezervare apărută acum (nu la prima citire) rămâne „Nou” până o vede echipa.
     * Dacă un calendar schimbă UID-urile la fiecare export, un eveniment cu aceleași zile ia locul celui dispărut (nu e „nou”).
     *
     * @return array{noi:array<int,array<string,string>>,schimbat:bool}
     */
    private static function store($channel, $unit, $events, $first) {
        global $wpdb;
        $table = GI_Rezervari_Panou::table_ical();
        $now = current_time('mysql', true);
        $today = wp_date('Y-m-d');
        $changed = false;
        $new_rows = array();
        $previous = $wpdb->suppress_errors(true);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id, cheie, sosire, plecare, clasa, activ FROM {$table} WHERE sursa = %s AND unitate = %s", $channel, $unit), OBJECT_K); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $existing = array();
        foreach ((array) $rows as $r) {
            $existing[$r->cheie] = $r;
        }
        $current = array();
        foreach ($events as $e) {
            $current[md5($channel . '|' . $unit . '|' . $e['uid'])] = $e;
        }
        $gone = array_diff_key($existing, $current);
        foreach ($current as $key => $e) {
            $class = self::classify($channel, $e['rezumat']);
            if (isset($existing[$key])) {
                $r = $existing[$key];
                if ($r->sosire !== $e['sosire'] || $r->plecare !== $e['plecare'] || $r->clasa !== $class || 1 !== (int) $r->activ) {
                    $wpdb->update($table, array('sosire' => $e['sosire'], 'plecare' => $e['plecare'], 'clasa' => $class, 'activ' => 1, 'actualizat' => $now), array('id' => (int) $r->id), array('%s', '%s', '%s', '%d', '%s'), array('%d'));
                    $changed = true;
                }
                continue;
            }
            $twin = null;
            foreach ($gone as $gk => $g) {
                if ($g->sosire === $e['sosire'] && $g->plecare === $e['plecare'] && 1 === (int) $g->activ) {
                    $twin = $g;
                    unset($gone[$gk]);
                    break;
                }
            }
            if ($twin) {
                $wpdb->update($table, array('cheie' => $key, 'uid' => $e['uid'], 'clasa' => $class, 'actualizat' => $now), array('id' => (int) $twin->id), array('%s', '%s', '%s', '%s'), array('%d'));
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
            if ($is_new) {
                $new_rows[] = array('sursa' => $channel, 'unitate' => $unit, 'sosire' => $e['sosire'], 'plecare' => $e['plecare'], 'clasa' => $class);
            }
        }
        foreach ($gone as $g) {
            if (1 === (int) $g->activ) {
                $wpdb->update($table, array('activ' => 0, 'actualizat' => $now), array('id' => (int) $g->id), array('%d', '%s'), array('%d'));
                $changed = true; // anulată pe Airbnb sau Booking: nu mai apare în panou
            }
        }
        $wpdb->suppress_errors($previous);
        return array('noi' => $new_rows, 'schimbat' => $changed);
    }

    /** Rândurile cu plecarea mai veche de 90 de zile (și notele echipei de pe ele) se șterg. */
    private static function purge() {
        global $wpdb;
        $table = GI_Rezervari_Panou::table_ical();
        $limit = gmdate('Y-m-d', strtotime(wp_date('Y-m-d') . ' 12:00:00 UTC') - 90 * DAY_IN_SECONDS);
        $previous = $wpdb->suppress_errors(true);
        $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE plecare < %s", $limit)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->suppress_errors($previous);
    }

    /* ---------- Emailuri ---------- */

    /** Pot pleca emailuri? (setarea pornită și o adresă validă) */
    public static function emails_on() {
        $s = self::settings();
        return !empty($s['emailuri']) && is_email(self::email_to());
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
            . 'Emailurile acestea se opresc din Zona echipei → Rezervări → Setări calendare.';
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
     * Pentru fiecare canal: câte calendare sunt legate, cea mai veche citire reușită, dacă unele n-au fost încă încercate și calendarele care nu s-au putut citi.
     *
     * @return array<string,array{n:int,ok:int,niciodata:bool,erori:array<int,array{unitate:string,text:string,ok:int}>}>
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
            $st = isset($state[$id]) ? $state[$id] : array();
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
                $c['erori'][] = array('unitate' => $units[$f['unitate']]['eticheta'], 'text' => self::error_text($st['eroare']), 'ok' => $ok);
            }
            unset($c);
        }
        return $out;
    }
}
