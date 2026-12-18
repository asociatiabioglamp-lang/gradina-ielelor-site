<?php
/**
 * Early booking (1.11.4): reducere după DATA REZERVĂRII, aplicată singură în coș, ca rând separat.
 *
 * Decizia proprietarei (16.12.2026, docs/decizii.md, docs/early-booking.md):
 * - −25% pentru rezervările făcute până pe 15.01.2027, −20% până pe 15.02.2027, −15% până pe 15.03.2027 (ora României, 23:59:59 inclusiv);
 *   din 16.03.2027 nicio reducere. Treptele, perioada de ședere și restul se schimbă din Setări → Early booking.
 * - Numai pentru șederi cu TOATE nopțile între 1 mai și 30 septembrie 2027 (prima și ultima noapte, din Setări).
 * - Toate cazările (glamping, bungalow, camping): produsele din cele patru categorii din Setări → Grădina Ielelor.
 * - Numai la plata online (o metodă de plată la locație o oprește).
 * - Voucherele din Zona echipei (anulări, premii) SE CUMULEAZĂ (16.12.2026): întâi reducerea procentuală la prețul cazării, apoi voucherul
 *   se scade din suma de plată, ca mijloc de plată (voucherul nu poate scădea mai mult decât a rămas după reducere; diferența unui voucher
 *   mai mare decât suma rămasă nu se păstrează, ca până acum: voucherul se folosește o singură dată, în întregime).
 * - Alte cupoane WooCommerce (nu vouchere din Zona echipei, de ex. cele puse automat de modulul „Auto Coupons”): implicit NU se cumulează;
 *   cu un astfel de cod în coș, early booking-ul nu se aplică, iar clientul vede de ce. Setare separată.
 * - OPRIT implicit: la instalare nu se schimbă nimic.
 *
 * Cum: un rând de reducere WooCommerce („fee” negativ) cu eticheta „Early booking 2027 (−25%)”, calculat din prețul întreg al cazărilor
 * eligibile (înainte de vouchere). Totalul comenzii (deci suma trimisă la NETOPIA și factura) îl conține. Rezervările, prețurile și
 * disponibilitatea rămân ale BRW; pluginul nu schimbă prețul produselor.
 *
 * Ora: Europe/Bucharest, fix (nu depinde de fusul orar din WordPress). Contează momentul în care se calculează coșul; la „Plasează comanda”
 * WooCommerce recalculează totul, deci treapta e cea din clipa trimiterii comenzii.
 *
 * Pentru teste (numai local): filtrul `gi_early_booking_now` (timestamp Unix) schimbă „acum”.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class GI_Early_Booking {
    const OPTION = 'gi_early_booking';
    const GROUP = 'gi_early_booking_group';
    const SCREEN = 'gi-early-booking';
    const ZONE = 'Europe/Bucharest';
    const FEE_ID = 'gi-early-booking';
    const ANCHOR = 'oferte-2027';
    const MAX_TIERS = 5;

    /** Metodele de plată care nu sunt „online” (WooCommerce): plata la livrare/locație, transfer bancar, cec. */
    const OFFLINE_GATEWAYS = array('cod', 'bacs', 'cheque');

    /** Instanța WC_Discounts care calculează acum cupoanele (pentru plafonarea voucherelor după reducere). */
    private static $discounts = null;
    private static $memo = array();
    private static $styles_done = false;
    /** Metoda de plată trimisă la finalizarea prin Store API (pagina cu blocuri), unde sesiunea nu o are încă. */
    private static $request_method = null;

    public static function init() {
        add_action('admin_init', array(__CLASS__, 'register'));
        add_action('admin_menu', array(__CLASS__, 'menu'));
        add_action('update_option_' . self::OPTION, array(__CLASS__, 'purge_cache'));
        add_action('add_option_' . self::OPTION, array(__CLASS__, 'purge_cache'));

        add_action('woocommerce_cart_calculate_fees', array(__CLASS__, 'apply_fee'), 20);
        add_filter('woocommerce_coupon_get_apply_quantity', array(__CLASS__, 'remember_discounts'), 999, 4);
        add_filter('woocommerce_coupon_get_discount_amount', array(__CLASS__, 'voucher_after_discount'), 999, 5);
        add_action('woocommerce_cart_totals_before_order_total', array(__CLASS__, 'notice_row'));
        add_action('woocommerce_review_order_before_order_total', array(__CLASS__, 'notice_row'));
        add_action('woocommerce_checkout_create_order_fee_item', array(__CLASS__, 'remember_on_order'), 10, 4);
        add_action('wp_enqueue_scripts', array(__CLASS__, 'checkout_refresh'), 21);
        add_filter('rest_pre_dispatch', array(__CLASS__, 'store_api_method'), 5, 3);

        add_shortcode('gi_early_booking_banda', array(__CLASS__, 'shortcode_band'));
        add_shortcode('gi_early_booking_pret', array(__CLASS__, 'shortcode_price'));
        add_shortcode('gi_oferte_2027', array(__CLASS__, 'shortcode_conditions'));
    }

    /* ---------- Setări ---------- */

    public static function defaults() {
        return array(
            'enabled' => 0,
            'name' => 'Early booking 2027',
            'start' => '', // prima zi a campaniei (zz-ll-aaaa), opțional: gol = de când e pornită
            'tiers' => array(
                array('percent' => 25, 'end' => '15-01-2027'),
                array('percent' => 20, 'end' => '15-02-2027'),
                array('percent' => 15, 'end' => '15-03-2027'),
            ),
            'stay_from' => '01-05-2027', // prima noapte
            'stay_to' => '30-09-2027',   // ultima noapte (plecarea cel târziu a doua zi)
            'stack_vouchers' => 1,       // voucherele din Zona echipei se cumulează (decizia din 16.12.2026)
            'stack_coupons' => 0,        // alte cupoane: nedecis de proprietară → implicit nu
            'band_home' => 1,
            'price_pages' => 1,
            'gateways_auto' => 1,
            'gateways' => array(),
            'conditions_url' => '',
            'prices' => array(
                // Prețurile de referință afișate pe site în această versiune (1.11.3: +10%, rotunjit la 5 lei; glamping vineri/sâmbătă 245, decizia din 17.12; bungalow vineri/sâmbătă 420, decizia din 18.12). Se schimbă din Setări.
                'glamping_week' => 215,
                'glamping_weekend' => 245,
                'glamping_bed' => 60,
                'bungalow_week' => 385,
                'bungalow_weekend' => 420,
                'camping_place' => 90,
                'camping_person' => 35,
            ),
        );
    }

    /** Setările salvate, completate cu valorile implicite și verificate (o valoare stricată nu ajunge în calcule). */
    public static function settings() {
        $d = self::defaults();
        $saved = get_option(self::OPTION, array());
        $saved = is_array($saved) ? $saved : array();
        $s = array_merge($d, $saved);
        foreach (array('enabled', 'stack_vouchers', 'stack_coupons', 'band_home', 'price_pages', 'gateways_auto') as $k) {
            $s[$k] = empty($s[$k]) ? 0 : 1;
        }
        $s['name'] = trim((string) $s['name']);
        if ('' === $s['name']) {
            $s['name'] = $d['name'];
        }
        $s['start'] = self::norm_date($s['start']);
        $tiers = self::clean_tiers(is_array($s['tiers']) ? $s['tiers'] : array());
        $s['tiers'] = null === $tiers ? $d['tiers'] : $tiers;
        $from = self::norm_date($s['stay_from']);
        $to = self::norm_date($s['stay_to']);
        if ('' === $from || '' === $to || self::ymd($to) < self::ymd($from)) {
            $from = $d['stay_from'];
            $to = $d['stay_to'];
        }
        $s['stay_from'] = $from;
        $s['stay_to'] = $to;
        $s['gateways'] = array_values(array_filter(array_map('sanitize_key', is_array($s['gateways']) ? $s['gateways'] : array())));
        $s['conditions_url'] = is_string($s['conditions_url']) ? $s['conditions_url'] : '';
        $prices = is_array($s['prices']) ? $s['prices'] : array();
        foreach ($d['prices'] as $k => $v) {
            $s['prices'][$k] = isset($prices[$k]) && is_numeric($prices[$k]) ? max(0, (float) $prices[$k]) : $v;
        }
        return $s;
    }

    /**
     * Treptele: fiecare cu procent (0 < p ≤ 90) și o dată zz-ll-aaaa; ordonate după dată, fără două pe aceeași zi.
     * Întoarce lista curată sau null dacă ceva nu e bun (atunci nu se salvează nimic nou).
     */
    public static function clean_tiers($rows) {
        $out = array();
        foreach ((array) $rows as $row) {
            if (!is_array($row)) {
                return null;
            }
            $p = isset($row['percent']) ? trim(str_replace(',', '.', (string) $row['percent'])) : '';
            $e = isset($row['end']) ? trim((string) $row['end']) : '';
            if ('' === $p && '' === $e) {
                continue; // rând gol
            }
            $date = self::norm_date($e);
            if (!is_numeric($p) || (float) $p <= 0 || (float) $p > 90 || '' === $date) {
                return null;
            }
            $out[] = array('percent' => round((float) $p, 2), 'end' => $date);
        }
        if (!$out || count($out) > self::MAX_TIERS) {
            return null;
        }
        usort($out, function ($a, $b) {
            return strcmp(self::ymd($a['end']), self::ymd($b['end']));
        });
        for ($i = 1, $n = count($out); $i < $n; $i++) {
            if ($out[$i]['end'] === $out[$i - 1]['end']) {
                return null;
            }
        }
        return $out;
    }

    public static function register() {
        register_setting(self::GROUP, self::OPTION, array(
            'type' => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize'),
            'default' => self::defaults(),
        ));
    }

    /**
     * Din formularul „Early booking”. O valoare greșită nu se salvează: rămâne cea de dinainte, cu un mesaj.
     * Fără marcajul formularului (de ex. update_option din cod), lipsa unei chei înseamnă „neschimbat”.
     */
    public static function sanitize($input) {
        $prev = self::settings();
        $in = is_array($input) ? $input : array();
        $form = !empty($in['_form']);
        $out = $prev;
        $err = function ($code, $text) {
            if (function_exists('add_settings_error')) {
                add_settings_error(self::OPTION, $code, $text, 'error');
            }
        };
        foreach (array('enabled', 'stack_vouchers', 'stack_coupons', 'band_home', 'price_pages', 'gateways_auto') as $k) {
            if ($form) {
                $out[$k] = empty($in[$k]) ? 0 : 1;
            } elseif (array_key_exists($k, $in)) {
                $out[$k] = empty($in[$k]) ? 0 : 1;
            }
        }
        if (array_key_exists('name', $in)) {
            $name = function_exists('mb_substr') ? mb_substr(sanitize_text_field(wp_unslash((string) $in['name'])), 0, 60) : substr(sanitize_text_field(wp_unslash((string) $in['name'])), 0, 60);
            $out['name'] = '' !== trim($name) ? trim($name) : self::defaults()['name'];
        }
        if (array_key_exists('start', $in)) {
            $raw = trim(wp_unslash((string) $in['start']));
            $date = self::norm_date($raw);
            if ('' === $raw || '' !== $date) {
                $out['start'] = $date;
            } else {
                $err('gi_eb_start', 'Prima zi a campaniei nu s-a schimbat: scrie-o ca zz-ll-aaaa (de exemplu 20-12-2026) sau las-o goală.');
            }
        }
        if (array_key_exists('tiers', $in)) {
            $rows = array();
            foreach ((array) $in['tiers'] as $row) {
                $rows[] = is_array($row) ? array_map(function ($v) {
                    return sanitize_text_field(wp_unslash((string) $v));
                }, $row) : $row;
            }
            $tiers = self::clean_tiers($rows);
            if (null === $tiers) {
                $err('gi_eb_tiers', 'Treptele nu s-au schimbat: fiecare treaptă are nevoie de un procent între 1 și 90 și de o dată zz-ll-aaaa, iar două trepte nu pot avea aceeași zi. Au rămas cele de dinainte.');
            } else {
                $out['tiers'] = $tiers;
            }
        }
        if (array_key_exists('stay_from', $in) || array_key_exists('stay_to', $in)) {
            $from = self::norm_date(isset($in['stay_from']) ? wp_unslash((string) $in['stay_from']) : $prev['stay_from']);
            $to = self::norm_date(isset($in['stay_to']) ? wp_unslash((string) $in['stay_to']) : $prev['stay_to']);
            if ('' === $from || '' === $to || self::ymd($to) < self::ymd($from)) {
                $err('gi_eb_stay', 'Perioada de ședere nu s-a schimbat: scrie prima și ultima noapte ca zz-ll-aaaa, iar ultima să nu fie înaintea primei.');
            } else {
                $out['stay_from'] = $from;
                $out['stay_to'] = $to;
            }
        }
        if ($form || array_key_exists('gateways', $in)) {
            $out['gateways'] = array_values(array_filter(array_map('sanitize_key', isset($in['gateways']) ? (array) wp_unslash($in['gateways']) : array())));
        }
        if (array_key_exists('conditions_url', $in)) {
            $url = trim(wp_unslash((string) $in['conditions_url']));
            $out['conditions_url'] = '' === $url ? '' : esc_url_raw($url);
        }
        if (array_key_exists('prices', $in) && is_array($in['prices'])) {
            foreach (self::defaults()['prices'] as $k => $v) {
                if (!isset($in['prices'][$k])) {
                    continue;
                }
                $raw = self::parse_amount(wp_unslash((string) $in['prices'][$k]));
                if (null !== $raw && $raw >= 0) {
                    $out['prices'][$k] = round($raw, 2);
                } else {
                    $err('gi_eb_price_' . $k, 'Un preț de referință nu e un număr și nu s-a schimbat.');
                }
            }
        }
        unset($out['_form']);
        return $out;
    }

    public static function purge_cache() {
        do_action('litespeed_purge_all'); // banda și prețurile apar pe mai multe pagini; fără LiteSpeed Cache nu se întâmplă nimic
    }

    /* ---------- Date și ore (Europe/Bucharest) ---------- */

    public static function zone() {
        return new DateTimeZone(self::ZONE);
    }

    /** „Acum”, ca timestamp Unix. Filtrul e numai pentru teste locale. */
    public static function now() {
        return (int) apply_filters('gi_early_booking_now', time());
    }

    /** zz-ll-aaaa (acceptă și „.” sau „/”) → zz-ll-aaaa cu zerouri, sau ''. */
    public static function norm_date($value) {
        $value = is_string($value) ? trim($value) : '';
        if ('' === $value || !preg_match('~^(\d{1,2})[-./](\d{1,2})[-./](\d{4})$~', $value, $m) || !checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
            return '';
        }
        return sprintf('%02d-%02d-%04d', (int) $m[1], (int) $m[2], (int) $m[3]);
    }

    /** zz-ll-aaaa → aaaa-ll-zz (comparabil ca text), sau ''. */
    public static function ymd($date) {
        $date = self::norm_date($date);
        return '' === $date ? '' : substr($date, 6, 4) . '-' . substr($date, 3, 2) . '-' . substr($date, 0, 2);
    }

    /** Momentul unei zile la ora dată, în ora României, ca timestamp. */
    public static function ts($date, $h, $i, $s) {
        $d = DateTime::createFromFormat('!d-m-Y', self::norm_date($date), self::zone());
        if (!$d) {
            return 0;
        }
        $d->setTime($h, $i, $s);
        return $d->getTimestamp();
    }

    /**
     * Treapta valabilă la momentul $ts: array('percent', 'end', 'end_ts', 'index') sau null (înainte de prima zi a campaniei,
     * după ultima treaptă, ori fără trepte). Sfârșitul fiecărei trepte: ziua ei, 23:59:59, ora României, inclusiv.
     */
    public static function tier_at($ts, $s = null) {
        $s = null === $s ? self::settings() : $s;
        $ts = (int) $ts;
        if ('' !== $s['start'] && $ts < self::ts($s['start'], 0, 0, 0)) {
            return null;
        }
        foreach (array_values($s['tiers']) as $i => $tier) {
            $end = self::ts($tier['end'], 23, 59, 59);
            if ($end && $ts <= $end) {
                return array('percent' => (float) $tier['percent'], 'end' => $tier['end'], 'end_ts' => $end, 'index' => $i);
            }
        }
        return null;
    }

    /** Treapta de acum, numai dacă early booking-ul e pornit. */
    public static function current_tier($s = null) {
        $s = null === $s ? self::settings() : $s;
        return empty($s['enabled']) ? null : self::tier_at(self::now(), $s);
    }

    /** Următorul moment în care se schimbă ceva afișat (începutul campaniei sau sfârșitul treptei curente), sau 0. */
    public static function next_change($s = null) {
        $s = null === $s ? self::settings() : $s;
        if (empty($s['enabled'])) {
            return 0;
        }
        $now = self::now();
        if ('' !== $s['start'] && $now < self::ts($s['start'], 0, 0, 0)) {
            return self::ts($s['start'], 0, 0, 0);
        }
        $tier = self::tier_at($now, $s);
        return $tier ? $tier['end_ts'] + 1 : 0;
    }

    /**
     * Toate nopțile sejurului (de la sosire până în ziua dinaintea plecării) sunt între prima și ultima noapte din Setări?
     * $in, $out: aaaa-ll-zz. Plecarea în aceeași zi cu sosirea se socotește o noapte (sosirea).
     */
    public static function stay_ok($in, $out, $s = null) {
        $s = null === $s ? self::settings() : $s;
        if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) $in) || !preg_match('~^\d{4}-\d{2}-\d{2}$~', (string) $out) || $out < $in) {
            return false;
        }
        $last = $out === $in ? $in : gmdate('Y-m-d', strtotime($out . ' 00:00:00 UTC') - DAY_IN_SECONDS);
        return $in >= self::ymd($s['stay_from']) && $last <= self::ymd($s['stay_to']);
    }

    /* ---------- Texte ---------- */

    public static function months() {
        return array(1 => 'ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie', 'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie');
    }

    /** 15-01-2027 → „15 ianuarie 2027” (sau fără an). */
    public static function ro_date($date, $year = true) {
        $date = self::norm_date($date);
        if ('' === $date) {
            return '';
        }
        $m = self::months();
        return (int) substr($date, 0, 2) . ' ' . $m[(int) substr($date, 3, 2)] . ($year ? ' ' . substr($date, 6, 4) : '');
    }

    /** O zi după o dată zz-ll-aaaa. */
    public static function next_day($date) {
        $d = DateTime::createFromFormat('!d-m-Y', self::norm_date($date), new DateTimeZone('UTC'));
        return $d ? $d->modify('+1 day')->format('d-m-Y') : '';
    }

    /** Sumă în lei, ca pe site: „146,25”, „195”, „1.250”. */
    public static function money($value) {
        $v = round((float) $value, 2);
        return abs($v - round($v)) < 0.005 ? number_format($v, 0, ',', '.') : number_format($v, 2, ',', '.');
    }

    /** Sumă pentru un câmp din Setări, fără separator de mii: „1250”, „67,50”. */
    public static function plain_amount($value) {
        $v = round((float) $value, 2);
        return abs($v - round($v)) < 0.005 ? (string) (int) round($v) : number_format($v, 2, ',', '');
    }

    /** Citește o sumă scrisă de om: „1250”, „1.250”, „1 250”, „67,50”, „67.50”, „1.250,50”. Altceva: null. */
    public static function parse_amount($raw) {
        $t = str_replace(array(' ', "\xc2\xa0"), '', trim((string) $raw));
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $t)) {
            $t = str_replace('.', '', $t); // puncte = separatori de mii
        }
        $t = str_replace(',', '.', $t);
        return preg_match('/^\d+(\.\d{1,2})?$/', $t) ? (float) $t : null;
    }

    public static function pct($value) {
        $v = round((float) $value, 2);
        return abs($v - round($v)) < 0.005 ? (string) (int) round($v) : rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',');
    }

    /** Eticheta rândului din coș: „Early booking 2027 (−25%)”. */
    public static function label($percent, $s = null) {
        $s = null === $s ? self::settings() : $s;
        return apply_filters('gi_early_booking_label', $s['name'] . ' (−' . self::pct($percent) . '%)', $percent);
    }

    /** Anul în care sunt nopțile (ca să nu se repete în texte: „până pe 15 ianuarie”, „1 mai – 30 septembrie 2027”). */
    private static function stay_year($s) {
        return substr($s['stay_to'], 6, 4);
    }

    /** Data de sfârșit a unei trepte, fără an dacă e anul sejururilor. */
    private static function tier_end_text($tier, $s) {
        return self::ro_date($tier['end'], substr($tier['end'], 6, 4) !== self::stay_year($s));
    }

    /** „1 mai – 30 septembrie 2027”. */
    public static function stay_text($s = null) {
        $s = null === $s ? self::settings() : $s;
        $same = substr($s['stay_from'], 6, 4) === substr($s['stay_to'], 6, 4);
        return self::ro_date($s['stay_from'], !$same) . ' – ' . self::ro_date($s['stay_to']);
    }

    /** „1 mai și 30 septembrie 2027” (după „între” / „dintre”). */
    public static function stay_between($s = null) {
        $s = null === $s ? self::settings() : $s;
        $same = substr($s['stay_from'], 6, 4) === substr($s['stay_to'], 6, 4);
        return self::ro_date($s['stay_from'], !$same) . ' și ' . self::ro_date($s['stay_to']);
    }

    /** Linkul spre condiții: din Setări sau pagina „Regulament & politici” + #oferte-2027. */
    public static function conditions_url($s = null) {
        $s = null === $s ? self::settings() : $s;
        if ('' !== $s['conditions_url']) {
            return $s['conditions_url'];
        }
        $page = function_exists('gi_roi_page') ? gi_roi_page() : null;
        return ($page ? get_permalink($page) : home_url('/regulament-politici/')) . '#' . self::ANCHOR;
    }

    /* ---------- Coșul ---------- */

    /** Produsul e o cazare? (într-una din cele patru categorii din Setări → Grădina Ielelor, sau într-o subcategorie a lor) */
    public static function is_accommodation($product_id) {
        $product_id = (int) $product_id;
        $result = false;
        if ($product_id > 0 && function_exists('gi_options')) {
            $o = gi_options();
            $slugs = array_filter(array_map('strval', array($o['category_camping_cort'], $o['category_camping_rulota'], $o['category_glamping'], $o['category_bungalow'])));
            $terms = get_the_terms($product_id, 'product_cat');
            if ($slugs && is_array($terms)) {
                foreach ($terms as $term) {
                    $chain = array_merge(array((int) $term->term_id), array_map('intval', get_ancestors((int) $term->term_id, 'product_cat', 'taxonomy')));
                    foreach ($chain as $tid) {
                        $t = (int) $tid === (int) $term->term_id ? $term : get_term($tid, 'product_cat');
                        if ($t && !is_wp_error($t) && in_array($t->slug, $slugs, true)) {
                            $result = true;
                            break 2;
                        }
                    }
                }
            }
        }
        return (bool) apply_filters('gi_early_booking_is_accommodation', $result, $product_id);
    }

    /** O dată din coș (zz-ll-aaaa, aaaa-ll-zz, cu sau fără oră, ori timestamp) → aaaa-ll-zz sau ''. */
    public static function parse_date($value) {
        if (is_int($value) || (is_string($value) && preg_match('~^\d{9,11}$~', trim($value)))) {
            return wp_date('Y-m-d', (int) $value, self::zone());
        }
        if (!is_scalar($value)) {
            return '';
        }
        return class_exists('GI_Rezervari') ? GI_Rezervari::parse_date((string) $value) : '';
    }

    /**
     * Sosirea și plecarea unei rezervări din coș (aaaa-ll-zz). Întâi cheile BRW (ovabrw_pickup_date / ovabrw_pickoff_date sau
     * ovabrw_dropoff_date), apoi, ca la recepție, etichetele afișate în coș („Check in”, „Check out”, „Sosire”, „Plecare”).
     */
    public static function item_dates($cart_item) {
        $in = '';
        $out = '';
        if (is_array($cart_item)) {
            foreach (array('ovabrw_pickup_date', 'ovabrw_pickup_date_real', 'ovabrw_checkin_date', 'pickup_date') as $k) {
                if ('' === $in && isset($cart_item[$k])) {
                    $in = self::parse_date($cart_item[$k]);
                }
            }
            foreach (array('ovabrw_pickoff_date', 'ovabrw_dropoff_date', 'ovabrw_pickoff_date_real', 'ovabrw_dropoff_date_real', 'ovabrw_checkout_date', 'dropoff_date') as $k) {
                if ('' === $out && isset($cart_item[$k])) {
                    $out = self::parse_date($cart_item[$k]);
                }
            }
            if ('' === $in || '' === $out) {
                $rows = apply_filters('woocommerce_get_item_data', array(), $cart_item);
                foreach ((array) $rows as $row) {
                    if (!is_array($row)) {
                        continue;
                    }
                    $label = isset($row['key']) ? $row['key'] : (isset($row['name']) ? $row['name'] : '');
                    $value = isset($row['value']) ? $row['value'] : (isset($row['display']) ? $row['display'] : '');
                    $label = trim(wp_strip_all_tags((string) $label));
                    if ('' === $in && 1 === preg_match('/check\s*-?\s*in|sosire|arriv|pick\s*-?\s*up/i', $label)) {
                        $in = self::parse_date(wp_strip_all_tags((string) $value));
                    } elseif ('' === $out && 1 === preg_match('/check\s*-?\s*out|plecare|depart|drop\s*-?\s*off|pick\s*-?\s*off/i', $label)) {
                        $out = self::parse_date(wp_strip_all_tags((string) $value));
                    }
                }
            }
        }
        $dates = apply_filters('gi_early_booking_item_dates', array('in' => $in, 'out' => $out), $cart_item);
        return array('in' => isset($dates['in']) ? (string) $dates['in'] : '', 'out' => isset($dates['out']) ? (string) $dates['out'] : '');
    }

    /** Metodele de plată „online” pentru early booking. Automat: toate, în afară de plata la locație, transfer bancar și cec. */
    public static function online_gateways($s = null) {
        $s = null === $s ? self::settings() : $s;
        if (empty($s['gateways_auto'])) {
            return $s['gateways'];
        }
        $offline = self::OFFLINE_GATEWAYS;
        if (function_exists('gi_onsite_surcharge_settings')) {
            $onsite = gi_onsite_surcharge_settings();
            $offline = array_merge($offline, (array) $onsite['gateways']);
        }
        $all = array();
        if (function_exists('WC') && WC()->payment_gateways()) {
            $all = array_keys(WC()->payment_gateways()->payment_gateways());
        }
        return array_values(array_diff($all, $offline));
    }

    /** Metoda de plată aleasă permite early booking? Încă nealeasă (coșul): da; la „Plasează comanda” se verifică metoda trimisă. */
    /** Metoda de plată aleasă: cea trimisă la finalizarea prin Store API, altfel cea din sesiune (pagina clasică). */
    public static function chosen_method() {
        if (null !== self::$request_method) {
            return self::$request_method;
        }
        return (function_exists('WC') && WC()->session) ? (string) WC()->session->get('chosen_payment_method') : '';
    }

    /** Finalizarea prin Store API (pagina cu blocuri sau o cerere directă): reducerea urmează metoda de plată trimisă în cerere. */
    public static function store_api_method($result, $server, $request) {
        if ($request instanceof WP_REST_Request && 'POST' === $request->get_method() && preg_match('#^/wc/store(?:/v\d+)?/checkout/?$#', (string) $request->get_route())) {
            self::$request_method = sanitize_key((string) $request->get_param('payment_method'));
            self::$memo = array();
        }
        return $result;
    }

    public static function payment_ok($s = null) {
        $chosen = self::chosen_method();
        if ('' === $chosen) {
            return true;
        }
        return in_array($chosen, self::online_gateways($s), true);
    }

    /** Codul e un voucher din Zona echipei (cupon generat de plugin)? */
    public static function is_zone_voucher($code) {
        $id = function_exists('wc_get_coupon_id_by_code') ? (int) wc_get_coupon_id_by_code((string) $code) : 0;
        return $id > 0 && metadata_exists('post', $id, '_gi_voucher_lot');
    }

    /**
     * Ce face early booking-ul pentru coșul dat:
     * active (pornit și într-o treaptă), tier, items (cheie → preț întreg al cazării eligibile, fără TVA), base (suma lor), amount (reducerea),
     * outside (câte cazări au nopți în afara perioadei), blocked_coupons (coduri care opresc reducerea), vouchers (vouchere din Zona echipei din coș),
     * payment_blocked (s-a ales plata la locație), applies (se aplică acum).
     */
    public static function cart_state($cart) {
        $s = self::settings();
        $state = array('active' => false, 'tier' => null, 'items' => array(), 'base' => 0.0, 'amount' => 0.0, 'outside' => 0, 'blocked_coupons' => array(), 'vouchers' => array(), 'payment_blocked' => false, 'applies' => false);
        if (!($cart instanceof WC_Cart) || empty($s['enabled'])) {
            return $state;
        }
        $tier = self::tier_at(self::now(), $s);
        if (!$tier) {
            return $state;
        }
        $coupons = array_map('strval', (array) $cart->get_applied_coupons());
        $chosen = self::chosen_method();
        $fingerprint = array($tier['index'], $coupons, $chosen, $s);
        foreach ($cart->get_cart() as $key => $item) {
            $fingerprint[] = array($key, isset($item['line_subtotal']) ? (string) $item['line_subtotal'] : '', isset($item['product_id']) ? (int) $item['product_id'] : 0);
        }
        $memo_key = md5(wp_json_encode($fingerprint));
        if (isset(self::$memo[$memo_key])) {
            return self::$memo[$memo_key];
        }
        $state['active'] = true;
        $state['tier'] = $tier;
        foreach ($cart->get_cart() as $key => $item) {
            $product_id = isset($item['product_id']) ? (int) $item['product_id'] : 0;
            if (!$product_id || !self::is_accommodation($product_id)) {
                continue;
            }
            $d = self::item_dates($item);
            if (!self::stay_ok($d['in'], $d['out'], $s)) {
                $state['outside']++;
                continue;
            }
            $price = isset($item['line_subtotal']) ? (float) $item['line_subtotal'] : 0.0;
            if ($price > 0) {
                $state['items'][$key] = $price;
                $state['base'] += $price;
            }
        }
        foreach ($coupons as $code) {
            if (self::is_zone_voucher($code)) {
                $state['vouchers'][] = $code;
                if (empty($s['stack_vouchers'])) {
                    $state['blocked_coupons'][] = $code;
                }
            } elseif (empty($s['stack_coupons'])) {
                $state['blocked_coupons'][] = $code;
            }
        }
        $state['payment_blocked'] = !self::payment_ok($s);
        if ($state['items'] && !$state['blocked_coupons'] && !$state['payment_blocked']) {
            // pe fiecare rând, rotunjit ca plafonul voucherului: un voucher cât prețul lasă exact 0 de plată
            foreach ($state['items'] as $price) {
                $state['amount'] += self::line_discount($price, $tier['percent']);
            }
            $state['amount'] = round($state['amount'], self::decimals());
            $state['applies'] = $state['amount'] > 0;
        }
        self::$memo[$memo_key] = $state;
        return $state;
    }

    private static function decimals() {
        return function_exists('wc_get_price_decimals') ? (int) wc_get_price_decimals() : 2;
    }

    /** Reducerea pe un rând de cazare, rotunjită la bani. */
    private static function line_discount($price, $percent) {
        return round((float) $price * (float) $percent / 100, self::decimals());
    }

    /** Rândul „Early booking 2027 (−25%)” în coș și la plată. */
    public static function apply_fee($cart) {
        if ((is_admin() && !wp_doing_ajax()) || !($cart instanceof WC_Cart)) {
            return;
        }
        $state = self::cart_state($cart);
        if (!$state['applies']) {
            return;
        }
        $cart->fees_api()->add_fee(array(
            'id' => self::FEE_ID,
            'name' => self::label($state['tier']['percent']),
            'amount' => -1 * $state['amount'],
            'taxable' => false, // o reducere negativă își împarte singură TVA-ul pe produse (WooCommerce), dacă taxele sunt pornite
        ));
    }

    /** Ține minte calculatorul de cupoane al WooCommerce (ca plafonarea să știe ce s-a scăzut deja de pe fiecare rând). */
    public static function remember_discounts($quantity, $item = null, $coupon = null, $discounts = null) {
        if ($discounts instanceof WC_Discounts) {
            self::$discounts = $discounts;
        }
        return $quantity;
    }

    /**
     * Ordinea hotărâtă de proprietară: întâi reducerea procentuală la prețul cazării, apoi voucherul scade din suma de plată.
     * Pe o cazare cu early booking, cupoanele nu pot scădea mai mult decât prețul rămas după reducere (un voucher de 900 lei pe o
     * cazare de 900 lei cu −25%: early booking −225, voucherul −675, de plată 0). Un voucher în procente se calculează din prețul redus.
     */
    public static function voucher_after_discount($discount, $price_to_discount, $cart_item = null, $single = false, $coupon = null) {
        if (!is_array($cart_item) || empty($cart_item['key']) || !function_exists('WC') || !WC()->cart) {
            return $discount;
        }
        $state = self::cart_state(WC()->cart);
        $key = (string) $cart_item['key'];
        if (!$state['applies'] || !isset($state['items'][$key])) {
            return $discount;
        }
        $p = (float) $state['tier']['percent'] / 100;
        if ($coupon instanceof WC_Coupon && 'percent' === $coupon->get_discount_type()) {
            $discount = round((float) $discount - self::line_discount($discount, $state['tier']['percent']), self::decimals());
        }
        $price = $state['items'][$key];
        $already = 0.0;
        if (self::$discounts instanceof WC_Discounts) {
            foreach (self::$discounts->get_items() as $d_item) {
                if (isset($d_item->key) && (string) $d_item->key === $key) {
                    $price = (float) wc_remove_number_precision($d_item->price);
                    break;
                }
            }
            $already = (float) self::$discounts->get_discount($key, false);
        }
        $room = $price - self::line_discount($price, $state['tier']['percent']) - $already;
        return max(0, min((float) $discount, round($room, self::decimals())));
    }

    /** Sub rândurile coșului: de ce nu se aplică early booking-ul (sau cât se folosește dintr-un voucher). */
    public static function notice_row() {
        if (!function_exists('WC') || !WC()->cart) {
            return;
        }
        $messages = self::notice_messages(WC()->cart);
        if (!$messages) {
            return;
        }
        echo '<tr class="gi-eb-info"><td colspan="2" style="font-size:.92em;line-height:1.5;">';
        foreach ($messages as $m) {
            echo '<p style="margin:0 0 .4em;">' . esc_html($m) . '</p>';
        }
        echo '</td></tr>';
    }

    /** Mesajele pentru client (text simplu). */
    public static function notice_messages($cart) {
        $state = self::cart_state($cart);
        if (!$state['active']) {
            return array();
        }
        $s = self::settings();
        $label = '„' . self::label($state['tier']['percent'], $s) . '”';
        $out = array();
        if ($state['items'] && $state['blocked_coupons']) {
            $codes = '„' . implode('”, „', array_map('strtoupper', $state['blocked_coupons'])) . '”';
            $all_vouchers = !array_diff($state['blocked_coupons'], $state['vouchers']);
            $out[] = sprintf('%s nu se adaugă peste %s %s. Dacă scoți codul din coș, reducerea de early booking apare singură.', $label, $all_vouchers ? 'voucherul' : 'codul de reducere', $codes)
                . (!empty($s['stack_vouchers']) && !$all_vouchers ? ' Voucherele Grădinii Ielelor se pot folosi împreună cu early booking-ul.' : '');
        }
        if ($state['items'] && $state['payment_blocked']) {
            $out[] = sprintf('%s se aplică numai la plata online. Alege plata online ca să primești reducerea.', $label);
        }
        if ($state['outside']) {
            $out[] = sprintf('Early booking-ul se aplică numai sejururilor cu toate nopțile între %s.', self::stay_between($s));
        }
        if ($state['applies']) {
            foreach ($state['vouchers'] as $code) {
                $coupon = new WC_Coupon($code);
                if ('fixed_cart' !== $coupon->get_discount_type()) {
                    continue;
                }
                $value = (float) $coupon->get_amount();
                $used = (float) $cart->get_coupon_discount_amount($code, false);
                if ($value - $used > 0.004) {
                    $out[] = sprintf('Din voucherul „%s” (%s lei) se folosesc %s lei, cât a rămas de plată după early booking. Diferența de %s lei nu se păstrează: voucherul se folosește o singură dată, în întregime.', strtoupper($code), self::money($value), self::money($used), self::money($value - $used));
                }
            }
        }
        return $out;
    }

    /** La „Plasează comanda”: treapta și momentul rămân în comandă (ascuns), ca dovadă. */
    public static function remember_on_order($item, $fee_key, $fee, $order) {
        if (self::FEE_ID !== $fee_key || !function_exists('WC') || !WC()->cart) {
            return;
        }
        $state = self::cart_state(WC()->cart);
        if (!$state['applies']) {
            return;
        }
        $data = array(
            'procent' => $state['tier']['percent'],
            'treapta_pana_la' => $state['tier']['end'],
            'rezervat_la' => wp_date('d.m.Y H:i:s', self::now(), self::zone()),
            'baza' => $state['base'],
            'reducere' => $state['amount'],
        );
        $item->add_meta_data('_gi_early_booking', $data, true);
        if ($order instanceof WC_Order) {
            $order->update_meta_data('_gi_early_booking', $data);
        }
    }

    /** Pe pagina de plată clasică: la schimbarea metodei de plată se recalculează totalul (early booking-ul e numai pentru plata online). */
    public static function checkout_refresh() {
        $s = self::settings();
        if (empty($s['enabled']) || !function_exists('is_checkout') || !is_checkout() || !wp_script_is('wc-checkout', 'enqueued')) {
            return;
        }
        if (function_exists('gi_onsite_surcharge_settings')) {
            $onsite = gi_onsite_surcharge_settings();
            if (!empty($onsite['enabled'])) {
                return; // același script îl pune deja majorarea pentru plata la locație
            }
        }
        wp_add_inline_script('wc-checkout', 'jQuery(function($){$("form.checkout").on("change","input[name=payment_method]",function(){$(document.body).trigger("update_checkout");});});');
    }

    /* ---------- Banda și prețurile pe pagini ---------- */

    /** Memoria de pagină (LiteSpeed Cache) nu păstrează pagina după schimbarea treptei. */
    private static function cache_hint($s) {
        $next = self::next_change($s);
        if ($next <= 0) {
            return;
        }
        // numai scurtează memoria (niciodată peste durata obișnuită din LiteSpeed, implicit 7 zile; prima pagină are durata ei)
        $front = function_exists('is_front_page') && is_front_page();
        $default = (int) get_option($front ? 'litespeed.conf.cache-ttl_frontpage' : 'litespeed.conf.cache-ttl_pub', 604800);
        $left = max(60, $next - self::now());
        if ($default <= 0 || $left < $default) {
            do_action('litespeed_control_set_ttl', $left);
        }
    }

    private static function styles() {
        if (self::$styles_done) {
            return '';
        }
        self::$styles_done = true;
        return '<style id="gi-eb-css">'
            . '.gi-eb-band,.gi-eb-pret{box-sizing:border-box;border:1px solid #f7b267;background:#fff3e4;color:#11293a;border-radius:12px;line-height:1.5;overflow-wrap:anywhere}'
            . '.gi-eb-band{display:block;margin:0 0 16px;padding:12px 16px;font-size:17px}'
            . '.gi-eb-band .gi-eb-text,.gi-eb-pret .gi-eb-text,.gi-eb-pret .gi-eb-more{display:block}'
            . '.gi-eb-band strong,.gi-eb-pret strong{font-weight:700;color:#11293a}'
            . '.gi-eb-band a,.gi-eb-pret a{display:inline-block;padding:10px 2px;margin:-10px 0;color:#1d6380;font-weight:600;text-decoration:underline;text-underline-offset:2px}'
            . '.gi-eb-pret{display:block;margin:14px 0 0;padding:12px 14px;font-size:16px}'
            . '.gi-eb-pret .gi-eb-more{margin-top:4px;font-size:15px;color:#33454f}'
            . '</style>';
    }

    /** Ascunde banda într-o pagină păstrată prea mult într-o memorie (după sfârșitul treptei). */
    private static function stale_guard($end_ts) {
        return '<script>(function(){var s=document.currentScript,e=s&&s.previousElementSibling;if(e&&Date.now()/1e3>' . (int) $end_ts . '){e.parentNode.removeChild(e);}})();</script>';
    }

    /** Textul benzii, sau '' (oprit, înainte de start, după ultima treaptă). */
    public static function band_text($s = null) {
        $s = null === $s ? self::settings() : $s;
        $tier = self::current_tier($s);
        if (!$tier) {
            return '';
        }
        return sprintf('%s: −%s%% la rezervările făcute până pe %s, pentru sejururile dintre %s. Reducerea apare singură în coș.', $s['name'], self::pct($tier['percent']), self::tier_end_text($tier, $s), self::stay_between($s));
    }

    public static function band_html() {
        $s = self::settings();
        self::cache_hint($s);
        $tier = self::current_tier($s);
        if (!$tier) {
            return '';
        }
        $html = '<aside class="gi-eb-band" role="note" aria-label="' . esc_attr($s['name']) . '" data-gi-eb-pana="' . esc_attr((string) $tier['end_ts']) . '">'
            . '<span class="gi-eb-text"><strong>' . esc_html($s['name']) . ':</strong> '
            . esc_html(sprintf('−%s%% la rezervările făcute până pe %s, pentru sejururile dintre %s. Reducerea apare singură în coș.', self::pct($tier['percent']), self::tier_end_text($tier, $s), self::stay_between($s)))
            . ' <a href="' . esc_url(self::conditions_url($s)) . '">Condiții</a></span></aside>';
        return self::styles() . $html . self::stale_guard($tier['end_ts']);
    }

    /** Pe prima pagină, deasupra căutării (dacă e bifat în Setări). */
    public static function band_for_home() {
        $s = self::settings();
        return empty($s['band_home']) ? '' : self::band_html();
    }

    public static function shortcode_band() {
        return self::band_html();
    }

    /**
     * Prețul cu reducere pentru o ofertă (glamping, bungalow, camping), ca text: array('main' => ..., 'more' => ...) sau null.
     */
    public static function price_texts($type, $s = null) {
        $s = null === $s ? self::settings() : $s;
        $tier = self::current_tier($s);
        $type = in_array($type, array('camping-cort', 'camping-rulota'), true) ? 'camping' : sanitize_key((string) $type);
        if (!$tier || !in_array($type, array('glamping', 'bungalow', 'camping'), true)) {
            return null;
        }
        $k = 1 - $tier['percent'] / 100;
        $p = $s['prices'];
        $r = function ($v) use ($k) {
            return self::money(round($v * $k, 2));
        };
        $lead = sprintf('rezervă până pe %s și plătești ', self::tier_end_text($tier, $s));
        if ('glamping' === $type) {
            $main = $lead . sprintf('%s lei pe noapte în timpul săptămânii și %s lei vineri și sâmbătă (în loc de %s și %s lei)', $r($p['glamping_week']), $r($p['glamping_weekend']), self::money($p['glamping_week']), self::money($p['glamping_weekend']))
                . ($p['glamping_bed'] > 0 ? sprintf('; patul suplimentar, %s lei în loc de %s.', $r($p['glamping_bed']), self::money($p['glamping_bed'])) : '.');
        } elseif ('bungalow' === $type) {
            $main = $lead . sprintf('%s lei pe noapte în timpul săptămânii și %s lei vineri și sâmbătă (în loc de %s și %s lei).', $r($p['bungalow_week']), $r($p['bungalow_weekend']), self::money($p['bungalow_week']), self::money($p['bungalow_weekend']));
        } else {
            $main = $lead . sprintf('%s lei locul și %s lei pe persoană de la 14 ani, pe noapte (în loc de %s și %s lei). Copiii sub 14 ani nu plătesc.', $r($p['camping_place']), $r($p['camping_person']), self::money($p['camping_place']), self::money($p['camping_person']));
        }
        $more = sprintf('Pentru sejururile cu toate nopțile între %s, la plata online. Reducerea apare singură în coș.', self::stay_between($s));
        return array('main' => $main, 'more' => $more, 'end_ts' => $tier['end_ts']);
    }

    public static function price_html($type) {
        $s = self::settings();
        self::cache_hint($s);
        $t = self::price_texts($type, $s);
        if (!$t) {
            return '';
        }
        $html = '<div class="gi-eb-pret" role="note" data-gi-eb-pana="' . esc_attr((string) $t['end_ts']) . '">'
            . '<span class="gi-eb-text"><strong>' . esc_html($s['name']) . ':</strong> ' . esc_html($t['main']) . '</span>'
            . '<span class="gi-eb-more">' . esc_html($t['more']) . ' <a href="' . esc_url(self::conditions_url($s)) . '">Condiții</a></span></div>';
        return self::styles() . $html . self::stale_guard($t['end_ts']);
    }

    /** Pe paginile Glamping, Bungalow și Camping, lângă prețuri (dacă e bifat în Setări). */
    public static function price_for_page($key) {
        $s = self::settings();
        return empty($s['price_pages']) ? '' : self::price_html($key);
    }

    public static function shortcode_price($atts) {
        $atts = shortcode_atts(array('tip' => ''), $atts, 'gi_early_booking_pret');
        return self::price_html((string) $atts['tip']);
    }

    /* ---------- Textul „Oferte 2027” (pagina Regulament & politici) ---------- */

    /**
     * Condițiile, din setări (treptele, perioadele, cumulul). Se arată cât timp early booking-ul e pornit; cu mereu="da", și oprit.
     */
    public static function shortcode_conditions($atts) {
        $atts = shortcode_atts(array('mereu' => ''), $atts, 'gi_oferte_2027');
        $s = self::settings();
        if (empty($s['enabled']) && 'da' !== strtolower((string) $atts['mereu'])) {
            return '';
        }
        return self::conditions_html($s);
    }

    public static function conditions_html($s = null) {
        $s = null === $s ? self::settings() : $s;
        $tiers = array_values($s['tiers']);
        $last = end($tiers);
        $items = array();
        $prev_end = '';
        foreach ($tiers as $i => $t) {
            $pct = '<strong>−' . esc_html(self::pct($t['percent'])) . '%</strong>';
            if (0 === $i) {
                $items[] = $pct . ' pentru rezervările făcute ' . ('' !== $s['start'] ? 'între ' . esc_html(self::ro_date($s['start'])) . ' și ' : 'până pe ') . esc_html(self::ro_date($t['end'])) . ', inclusiv';
            } else {
                $items[] = $pct . ' pentru rezervările făcute între ' . esc_html(self::ro_date(self::next_day($prev_end), false)) . ' și ' . esc_html(self::ro_date($t['end']));
            }
            $prev_end = $t['end'];
        }
        $stay_end_next = self::next_day($s['stay_to']);
        $ul = function ($rows) {
            return '<ul><li>' . implode(';</li><li>', $rows) . '.</li></ul>';
        };
        $html = '<section class="gi-eb-conditii" id="' . esc_attr(self::ANCHOR) . '">';
        $html .= '<h2>Oferte ' . esc_html(self::stay_year($s)) . '</h2>';
        $html .= '<p><strong>' . esc_html($s['name']) . '.</strong> Dacă rezervi din timp, plătești mai puțin. Reducerea se calculează față de prețurile afișate pe site înainte de campanie și apare singură în coș, ca rând separat (de exemplu „' . esc_html(self::label($tiers[0]['percent'], $s)) . '”). Nu ai niciun cod de scris.</p>';
        $html .= '<h3>Cât e reducerea</h3><p>Reducerea depinde de ziua în care faci rezervarea, după ora României:</p>' . $ul($items);
        $html .= '<p>Din ' . esc_html(self::ro_date(self::next_day($last['end']))) . ', oferta nu se mai aplică.</p>';
        $html .= '<h3>Perioada de rezervare și perioada de ședere</h3>' . $ul(array(
            '<strong>Perioada de rezervare:</strong> ' . ('' !== $s['start'] ? 'de la ' . esc_html(self::ro_date($s['start'])) . ' ' : '') . 'până pe ' . esc_html(self::ro_date($last['end'])) . ', ora 23:59. Contează momentul în care trimiți rezervarea pe site',
            '<strong>Perioada de ședere:</strong> toate nopțile sejurului trebuie să fie între ' . esc_html(self::stay_between($s)) . ' (plecarea cel târziu pe ' . esc_html(self::ro_date($stay_end_next)) . '). Dacă sejurul are și o singură noapte în afara acestei perioade, oferta nu se aplică',
        ));
        $who = array(
            'Pentru glamping, bungalow și camping (locul de cort sau de rulotă și persoanele)',
            'La tot prețul cazării, inclusiv la patul suplimentar',
            'Numai pentru rezervările plătite online, pe site. Dacă alegi plata în locație, oferta nu se aplică',
            'În limita locurilor disponibile',
        );
        if (!empty($s['stack_vouchers'])) {
            $who[] = 'Se poate folosi împreună cu voucherele Grădinii Ielelor (de exemplu cel primit la o anulare): întâi se scade reducerea de early booking, apoi voucherul se scade din suma rămasă de plată. Voucherul se folosește o singură dată, în întregime: dacă valoarea lui e mai mare decât suma rămasă, diferența nu se păstrează';
            $who[] = empty($s['stack_coupons']) ? 'Nu se cumulează cu alte oferte sau coduri de reducere' : 'Se poate folosi și împreună cu codurile de reducere';
        } else {
            $who[] = empty($s['stack_coupons']) ? 'Nu se cumulează cu alte oferte sau coduri (vouchere, coduri de reducere). Dacă ai un cod, alegi: folosești codul sau oferta early booking' : 'Nu se cumulează cu voucherele Grădinii Ielelor; se poate folosi împreună cu codurile de reducere';
        }
        $html .= '<h3>Pentru ce se aplică</h3>' . $ul($who);
        $html .= '<h3>Dacă anulezi</h3><p>Se aplică regulile obișnuite de anulare: dacă anulezi, primești un voucher cu toată suma plătită, valabil până la 31 decembrie a anului următor celui în care ai anulat.</p>';
        $html .= '</section>';
        return $html;
    }

    /* ---------- Ecranul din administrare ---------- */

    public static function menu() {
        add_options_page('Early booking', 'Early booking', 'manage_options', self::SCREEN, array(__CLASS__, 'render'));
    }

    /** Cupoane active care NU sunt vouchere din Zona echipei (ele opresc early booking-ul când nu se cumulează). */
    private static function other_active_coupons() {
        if (!class_exists('WooCommerce')) {
            return array();
        }
        $posts = get_posts(array('post_type' => 'shop_coupon', 'post_status' => 'publish', 'numberposts' => 200, 'suppress_filters' => true));
        $out = array();
        foreach ($posts as $post) {
            if (metadata_exists('post', $post->ID, '_gi_voucher_lot')) {
                continue;
            }
            $c = new WC_Coupon($post->ID);
            $exp = $c->get_date_expires();
            if ($exp && $exp->getTimestamp() < time()) {
                continue;
            }
            $limit = (int) $c->get_usage_limit();
            if ($limit && (int) $c->get_usage_count() >= $limit) {
                continue;
            }
            $out[] = strtoupper($c->get_code());
        }
        return $out;
    }

    private static function auto_coupons_active() {
        foreach ((array) get_option('active_plugins', array()) as $plugin) {
            if (false !== stripos((string) $plugin, 'auto-coupon')) {
                return true;
            }
        }
        return false;
    }

    public static function render() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $s = self::settings();
        $now = self::now();
        $tier = self::tier_at($now, $s);
        $opt = self::OPTION;
        $gateways = (function_exists('WC') && WC()->payment_gateways()) ? WC()->payment_gateways()->payment_gateways() : array();
        $online = self::online_gateways($s);
        $products = array();
        if (function_exists('wc_get_products') && function_exists('gi_options')) {
            $o = gi_options();
            $slugs = array_values(array_filter(array($o['category_camping_cort'], $o['category_camping_rulota'], $o['category_glamping'], $o['category_bungalow'])));
            if ($slugs) {
                foreach (wc_get_products(array('category' => $slugs, 'limit' => 30, 'status' => 'publish')) as $product) {
                    $products[] = $product->get_name();
                }
            }
        }
        $others = self::other_active_coupons();
        $tiers = array_values($s['tiers']);
        while (count($tiers) < self::MAX_TIERS) {
            $tiers[] = array('percent' => '', 'end' => '');
        }
        $price_labels = array(
            'glamping_week' => 'Glamping, în timpul săptămânii',
            'glamping_weekend' => 'Glamping, vineri și sâmbătă',
            'glamping_bed' => 'Glamping, pat suplimentar',
            'bungalow_week' => 'Bungalow, în timpul săptămânii',
            'bungalow_weekend' => 'Bungalow, vineri și sâmbătă',
            'camping_place' => 'Camping, locul (cort sau rulotă)',
            'camping_person' => 'Camping, pe persoană de la 14 ani',
        );
        ?>
        <div class="wrap">
            <h1>Early booking</h1>
            <p>Reducere după <strong>ziua în care se face rezervarea</strong> (ora României), pentru sejururile din perioada de mai jos. Se aplică singură în coș, ca rând separat, numai la plata online. Prețurile și disponibilitatea rămân ale BRW.</p>

            <h2>Acum</h2>
            <table class="widefat striped" style="max-width:900px;margin-bottom:20px;">
                <tbody>
                    <tr><th style="width:280px;">Ora României</th><td><?php echo esc_html(wp_date('d.m.Y H:i', $now, self::zone())); ?></td></tr>
                    <tr><th>Stare</th><td><?php
                    if (empty($s['enabled'])) {
                        echo '✗ Oprit: nicio reducere, nicio bandă.';
                    } elseif ($tier) {
                        echo esc_html('✓ Pornit: −' . self::pct($tier['percent']) . '% pentru rezervările făcute până pe ' . self::ro_date($tier['end']) . ', ora 23:59.');
                    } elseif ('' !== $s['start'] && $now < self::ts($s['start'], 0, 0, 0)) {
                        echo esc_html('Pornit, dar campania începe pe ' . self::ro_date($s['start']) . ', ora 00:00. Până atunci nu se vede nimic.');
                    } else {
                        echo 'Pornit, dar ultima treaptă s-a terminat: nicio reducere, banda a dispărut singură.';
                    }
                    ?></td></tr>
                    <tr><th>Banda (cum arată acum)</th><td><?php $band = self::band_text($s); echo $band ? esc_html($band) . ' <em>Condiții</em>' : '—'; ?></td></tr>
                    <tr><th>Cazările găsite (categoriile din Setări → Grădina Ielelor)</th><td><?php echo $products ? esc_html(implode(', ', $products)) : '✗ niciun produs: verifică slug-urile categoriilor din Setări → Grădina Ielelor'; ?></td></tr>
                    <tr><th>Alte cupoane active (nu vouchere din Zona echipei)</th><td><?php echo $others ? esc_html(implode(', ', array_slice($others, 0, 40)) . (count($others) > 40 ? ' …' : '')) : 'niciunul'; ?><br><span class="description"><?php echo empty($s['stack_coupons']) ? 'Dacă unul din ele ajunge în coș (scris de client sau pus automat), early booking-ul nu se aplică.' : 'Se cumulează cu early booking-ul (setarea de mai jos).'; ?><?php echo self::auto_coupons_active() ? ' Modulul „Auto Coupons” e activ: verifică în WooCommerce → Marketing → Cupoane ce cupoane se pun singure în coș.' : ''; ?></span></td></tr>
                </tbody>
            </table>

            <form method="post" action="options.php">
                <?php settings_fields(self::GROUP); ?>
                <input type="hidden" name="<?php echo esc_attr($opt); ?>[_form]" value="1">
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row">Pornit</th>
                        <td><label><input type="checkbox" name="<?php echo esc_attr($opt); ?>[enabled]" value="1" <?php checked($s['enabled']); ?>> Early booking pornit</label>
                            <p class="description">Oprit = nicio reducere și nicio bandă, imediat. După ultima treaptă se oprește singur, chiar dacă rămâne bifat.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="gi-eb-name">Numele promoției</label></th>
                        <td><input class="regular-text" type="text" id="gi-eb-name" name="<?php echo esc_attr($opt); ?>[name]" value="<?php echo esc_attr($s['name']); ?>" maxlength="60">
                            <p class="description">Apare în bandă și în coș: „<?php echo esc_html(self::label($tiers[0]['percent'] ? $tiers[0]['percent'] : 25, $s)); ?>”.</p></td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="gi-eb-start">Prima zi a campaniei</label></th>
                        <td><input class="small-text" style="width:8em" type="text" id="gi-eb-start" name="<?php echo esc_attr($opt); ?>[start]" value="<?php echo esc_attr($s['start']); ?>" placeholder="zz-ll-aaaa" inputmode="numeric">
                            <p class="description">Opțional. Gol = de când bifezi „Pornit”. Cu o dată, totul începe singur în ziua aceea, la ora 00:00.</p></td>
                    </tr>
                    <tr>
                        <th scope="row">Treptele</th>
                        <td>
                            <table class="widefat" style="max-width:520px;">
                                <thead><tr><th>Reducere (%)</th><th>Pentru rezervările făcute până pe (inclusiv)</th></tr></thead>
                                <tbody>
                                <?php foreach ($tiers as $i => $t) : ?>
                                    <tr>
                                        <td><input class="small-text" type="text" inputmode="decimal" name="<?php echo esc_attr($opt); ?>[tiers][<?php echo (int) $i; ?>][percent]" value="<?php echo esc_attr('' === $t['percent'] ? '' : self::pct($t['percent'])); ?>" aria-label="Reducerea treptei <?php echo (int) $i + 1; ?>"> %</td>
                                        <td><input class="small-text" style="width:8em" type="text" inputmode="numeric" placeholder="zz-ll-aaaa" name="<?php echo esc_attr($opt); ?>[tiers][<?php echo (int) $i; ?>][end]" value="<?php echo esc_attr($t['end']); ?>" aria-label="Ultima zi a treptei <?php echo (int) $i + 1; ?>"></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p class="description">Fiecare treaptă ține până în ziua scrisă, ora 23:59:59 (ora României); a doua zi începe următoarea. După ultima, reducerea se oprește. Rândurile goale nu contează.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="gi-eb-stay-from">Perioada de ședere</label></th>
                        <td>
                            <label for="gi-eb-stay-from">Prima noapte:</label>
                            <input class="small-text" style="width:8em" type="text" id="gi-eb-stay-from" name="<?php echo esc_attr($opt); ?>[stay_from]" value="<?php echo esc_attr($s['stay_from']); ?>" placeholder="zz-ll-aaaa" inputmode="numeric">
                            <label for="gi-eb-stay-to" style="margin-left:1em">Ultima noapte:</label>
                            <input class="small-text" style="width:8em" type="text" id="gi-eb-stay-to" name="<?php echo esc_attr($opt); ?>[stay_to]" value="<?php echo esc_attr($s['stay_to']); ?>" placeholder="zz-ll-aaaa" inputmode="numeric">
                            <p class="description">Reducerea se aplică numai dacă TOATE nopțile sejurului sunt între aceste zile. Ultima noapte <?php echo esc_html(self::ro_date($s['stay_to'])); ?> înseamnă plecarea cel târziu pe <?php echo esc_html(self::ro_date(self::next_day($s['stay_to']))); ?>.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Vouchere și cupoane</th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr($opt); ?>[stack_vouchers]" value="1" <?php checked($s['stack_vouchers']); ?>> Se cumulează cu <strong>voucherele din Zona echipei</strong> (anulări, premii)</label>
                            <p class="description">Ordinea: întâi reducerea de early booking din prețul cazării, apoi voucherul scade din suma rămasă de plată. Exemplu: 900 lei, −25% → 675 lei; cu un voucher de 900 lei se plătesc 0 lei, iar diferența de 225 lei din voucher nu se păstrează (voucherul se folosește o singură dată). Debifat: cu un voucher în coș, early booking-ul nu se aplică.</p>
                            <label style="display:block;margin-top:10px;"><input type="checkbox" name="<?php echo esc_attr($opt); ?>[stack_coupons]" value="1" <?php checked($s['stack_coupons']); ?>> Se cumulează și cu <strong>alte coduri de reducere</strong> (cupoane WooCommerce care nu sunt vouchere din Zona echipei, inclusiv cele puse automat)</label>
                            <p class="description">Nebifat (implicit): dacă în coș e un astfel de cod, early booking-ul nu se aplică, iar clientul vede în coș de ce.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Plata</th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr($opt); ?>[gateways_auto]" value="1" <?php checked($s['gateways_auto']); ?>> Automat: toate metodele de plată, în afară de plata la locație, transfer bancar și cec</label>
                            <p class="description">Debifat: early booking-ul se aplică numai la metodele bifate mai jos.</p>
                            <?php foreach ($gateways as $gid => $gateway) : ?>
                                <label style="display:block;margin:4px 0;"><input type="checkbox" name="<?php echo esc_attr($opt); ?>[gateways][]" value="<?php echo esc_attr($gid); ?>" <?php checked(in_array($gid, $s['gateways'], true)); ?>> <?php echo esc_html(wp_strip_all_tags($gateway->get_method_title())); ?> <code><?php echo esc_html($gid); ?></code><?php echo 'yes' === $gateway->enabled ? '' : ' (inactivă)'; ?> — acum: <?php echo in_array($gid, $online, true) ? '✓ cu early booking' : '✗ fără early booking'; ?></label>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Unde se arată</th>
                        <td>
                            <label><input type="checkbox" name="<?php echo esc_attr($opt); ?>[band_home]" value="1" <?php checked($s['band_home']); ?>> Banda pe prima pagină, deasupra căutării</label><br>
                            <label><input type="checkbox" name="<?php echo esc_attr($opt); ?>[price_pages]" value="1" <?php checked($s['price_pages']); ?>> Prețul cu early booking pe paginile Glamping, Bungalow și Camping (lângă prețuri)</label>
                            <p class="description">În alte pagini: <code>[gi_early_booking_banda]</code> (banda), <code>[gi_early_booking_pret tip="glamping"]</code> (sau <code>bungalow</code>, <code>camping</code>), <code>[gi_oferte_2027]</code> (condițiile, pentru pagina „Regulament &amp; politici”).</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="gi-eb-url">Link spre condiții</label></th>
                        <td><input class="regular-text" type="url" id="gi-eb-url" name="<?php echo esc_attr($opt); ?>[conditions_url]" value="<?php echo esc_attr($s['conditions_url']); ?>" placeholder="<?php echo esc_attr(self::conditions_url(array_merge($s, array('conditions_url' => '')))); ?>">
                            <p class="description">Gol = pagina „Regulament &amp; politici”, la textul „Oferte 2027” (pus acolo cu <code>[gi_oferte_2027]</code>).</p></td>
                    </tr>
                    <tr>
                        <th scope="row">Prețurile de referință (lei)</th>
                        <td>
                            <?php foreach ($price_labels as $k => $label) : ?>
                                <label style="display:inline-block;min-width:290px;margin:3px 0;"><?php echo esc_html($label); ?>:</label>
                                <input class="small-text" type="text" inputmode="decimal" name="<?php echo esc_attr($opt); ?>[prices][<?php echo esc_attr($k); ?>]" value="<?php echo esc_attr(self::plain_amount($s['prices'][$k])); ?>"><br>
                            <?php endforeach; ?>
                            <p class="description">Numai pentru textul de pe paginile ofertelor („… în loc de 215 și 245 lei”). Reducerea din coș se calculează din prețul real din BRW, nu din aceste cifre. Trebuie să fie prețurile afișate pe site înainte de campanie.<br><strong>Atenție:</strong> la o reducere anunțată, prețul „în loc de” trebuie, de regulă, să fie cel mai mic preț afișat în ultimele 30 de zile. Dacă prețurile au crescut de curând (1.11.3, decembrie 2026), întreabă juristul înainte de pornire.</p>
                        </td>
                    </tr>
                </table>
                <?php submit_button('Salvează early booking'); ?>
            </form>
        </div>
        <?php
    }
}
