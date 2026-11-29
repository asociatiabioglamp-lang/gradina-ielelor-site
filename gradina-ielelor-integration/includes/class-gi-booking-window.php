<?php
/**
 * Calendarul de căutare de pe prima pagină („Caută disponibilitatea”), limitat la sezon (1.10.1).
 *
 * De ce: formularul de căutare BRW nu știe de perioadele închise din fiecare produs (le știe numai pagina produsului). Calendarul lui lăsa să alegi orice zi din iarnă,
 * iar rezultatele arătau toate cele 4 produse, cu preț, ca și cum ar fi libere (verificat pe live pe 29.11.2026). Pagina produsului refuza apoi rezervarea, dar vizitatorul
 * pierdea drumul degeaba.
 *
 * Ce face: din Setări → Grădina Ielelor („Calendarul de căutare”) se citesc prima și ultima zi (zz-ll-aaaa). Pe prima pagină (și pe paginile cu [gradina_ielelor_booking]),
 * în setările calendarului BRW (variabila `datePickerOptions`, scrisă în pagină de BRW) se strâng limitele `LockPlugin` la aceste zile și calendarul se deschide direct la prima zi
 * (`startDate`, cum îl folosește și scriptul BRW). Nu se atinge nimic altceva: căutarea, prețurile, disponibilitatea, coșul și plata rămân ale BRW, iar blocarea reală a perioadelor
 * rămâne în fiecare produs. Limitele BRW nu se lărgesc niciodată (rămâne cea mai strânsă dintre ele și ale noastre).
 *
 * Cu memorie de pagină (LiteSpeed Cache): la schimbarea datelor din Setări prima pagină se șterge din memorie; după sfârșitul sezonului ea își revine singură doar când expiră memoria.
 *
 * Fără limită când: ambele câmpuri sunt goale; ultima zi a trecut deja (calendarul revine singur la normal după sezon); fereastra e întoarsă (ultima zi înaintea primei).
 */
if (!defined('ABSPATH')) {
    exit;
}

final class GI_Booking_Window {
    const FORMAT = 'd-m-Y';

    public static function init() {
        add_filter('template_include', array(__CLASS__, 'detect'), 100001);
        // Cu memorie de pagină (LiteSpeed Cache), prima pagină păstrează calendarul vechi până expiră: la schimbarea datelor se șterge din memorie.
        add_action('update_option_gi_integration_options', array(__CLASS__, 'purge_cache'), 10, 2);
    }

    public static function purge_cache($old, $new) {
        $old = is_array($old) ? $old : array();
        $new = is_array($new) ? $new : array();
        foreach (array('booking_from', 'booking_to') as $key) {
            if ((isset($old[$key]) ? $old[$key] : '') !== (isset($new[$key]) ? $new[$key] : '')) {
                do_action('litespeed_purge_url', home_url('/')); // fără LiteSpeed Cache nu se întâmplă nimic
                return;
            }
        }
    }

    /** O dată zz-ll-aaaa (se acceptă și „.” sau „/” între părți) → 'zz-ll-aaaa' cu zerouri, sau '' dacă nu e o dată adevărată. */
    public static function normalize($value) {
        $value = is_string($value) ? trim($value) : '';
        if ('' === $value || !preg_match('~^(\d{1,2})[-./](\d{1,2})[-./](\d{4})$~', $value, $m)) {
            return '';
        }
        if (!checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return '';
        }
        return sprintf('%02d-%02d-%04d', (int) $m[1], (int) $m[2], (int) $m[3]);
    }

    /** Ambele date normalizate; dacă ultima zi e înaintea primei, fereastra e întoarsă și se golește. */
    public static function sanitize($from, $to) {
        $from = self::normalize($from);
        $to = self::normalize($to);
        if ('' !== $from && '' !== $to && self::ts($to) < self::ts($from)) {
            return array('from' => '', 'to' => '');
        }
        return array('from' => $from, 'to' => $to);
    }

    private static function ts($date) {
        $d = DateTime::createFromFormat('!' . self::FORMAT, $date, new DateTimeZone('UTC'));
        return $d ? $d->getTimestamp() : 0;
    }

    /** Ziua de azi, ca zz-ll-aaaa, în ora site-ului. */
    private static function today() {
        $zone = function_exists('wp_timezone') ? wp_timezone() : new DateTimeZone('UTC');
        $now = new DateTime('now', $zone);
        return $now->format(self::FORMAT);
    }

    /** Fereastra de aplicat acum, sau null dacă nu e nimic de limitat. */
    public static function window($today = null) {
        $options = gi_options();
        $w = self::sanitize(isset($options['booking_from']) ? $options['booking_from'] : '', isset($options['booking_to']) ? $options['booking_to'] : '');
        if ('' === $w['from'] && '' === $w['to']) {
            return null;
        }
        $today = null === $today ? self::today() : $today;
        if ('' !== $w['to'] && self::ts($w['to']) < self::ts($today)) {
            return null; // sezonul s-a terminat: calendarul rămâne cum îl dă BRW
        }
        return $w;
    }

    public static function detect($template) {
        if (!self::wanted()) {
            return $template;
        }
        $w = self::window();
        if (null !== $w) {
            ob_start(function ($html) use ($w) {
                return self::rewrite($html, $w['from'], $w['to'], self::today());
            });
        }
        return $template;
    }

    /** Pagina are formularul de căutare al paginii principale? */
    private static function wanted() {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || is_feed() || is_robots() || (defined('REST_REQUEST') && REST_REQUEST) || (function_exists('is_embed') && is_embed())) {
            return false;
        }
        if (function_exists('is_customize_preview') && is_customize_preview()) {
            return false;
        }
        if (class_exists('GI_Zona') && GI_Zona::is_zona()) {
            return false;
        }
        return (function_exists('gi_is_one_page') && gi_is_one_page()) || (function_exists('gi_has_booking_shortcode') && gi_has_booking_shortcode());
    }

    /** O dată din setările BRW (numai „zz-ll-aaaa”, cu cratime): '' dacă BRW nu pune nicio limită, null dacă ce pune nu se poate citi. */
    private static function brw_date($value) {
        if ('' === $value) {
            return '';
        }
        if (!preg_match('~^\d{2}-\d{2}-\d{4}$~', $value)) {
            return null;
        }
        $d = self::normalize($value);
        return '' === $d ? null : $d;
    }

    /**
     * Strânge limitele din `"LockPlugin":{"minDate":"zz-ll-aaaa","maxDate":"zz-ll-aaaa"` și, dacă prima zi e în viitor, pune-o ca `"startDate"` (locul unde se deschide calendarul).
     * Se aplică la fiecare obiect de setări din pagină. Un obiect rămâne neatins dacă BRW nu folosește formatul „d-m-Y” sau dacă limitele lui nu se pot citi (nu riscăm să le înlocuim
     * cu altceva), sau dacă din strângere ar ieși un calendar gol (prima zi după ultima, de exemplu la trecerea în anul următor).
     * Funcție pură (fără WordPress), ca să poată fi încercată singură.
     */
    public static function rewrite($html, $from, $to, $today) {
        if (!is_string($html) || '' === $html || false === strpos($html, '"LockPlugin"')) {
            return $html;
        }
        $pattern = '~"LockPlugin":\{"minDate":"([^"]*)","maxDate":"([^"]*)"~';
        $offset = 0;
        $guard = 0;
        while ($guard++ < 20 && preg_match($pattern, $html, $m, PREG_OFFSET_CAPTURE, $offset)) {
            $start = $m[0][1];
            $end = $start + strlen($m[0][0]);
            $offset = $end;
            $brw_min = self::brw_date($m[1][0]);
            $brw_max = self::brw_date($m[2][0]);
            if (null === $brw_min || null === $brw_max) {
                continue; // format necunoscut: nu atingem
            }
            // formatul datelor din același obiect (scris de BRW înainte de LockPlugin): dacă e altul decât d-m-Y, nu atingem
            $before = substr($html, max(0, $start - 4000), min(4000, $start));
            if (preg_match_all('~"format":"([^"]*)"~', $before, $fm) && 'd-m-Y' !== end($fm[1])) {
                continue;
            }
            $new_min = $brw_min;
            $new_max = $brw_max;
            if ('' !== $from && ('' === $brw_min || self::ts($from) > self::ts($brw_min))) {
                $new_min = $from;
            }
            if ('' !== $to && ('' === $brw_max || self::ts($to) < self::ts($brw_max))) {
                $new_max = $to;
            }
            if ('' !== $new_min && '' !== $new_max && self::ts($new_min) > self::ts($new_max)) {
                continue; // calendar gol: nu atingem
            }
            $replacement = '"LockPlugin":{"minDate":"' . $new_min . '","maxDate":"' . $new_max . '"';
            $tail = substr($html, $end);
            // Calendarul se deschide la prima zi, nu la luna de azi (BRW face `gotoDate(startDate)` la pornire); numai dacă prima zi e în viitor și locul e liber.
            if ('' !== $from && self::ts($from) > self::ts($today) && '' !== $new_min) {
                $limit = substr($tail, 0, 6000);
                $pos = strpos($limit, '"startDate":""');
                if (false !== $pos) {
                    $tail = substr($tail, 0, $pos) . '"startDate":"' . $new_min . '"' . substr($tail, $pos + strlen('"startDate":""'));
                }
            }
            $html = substr($html, 0, $start) . $replacement . $tail;
            $offset = $start + strlen($replacement);
        }
        return $html;
    }
}
