<?php
/**
 * Zona echipei → „Rezervări”: rezervările din toate sursele, într-un singur loc, gândit întâi pentru telefon.
 *
 * Sursele (citite direct, pe serverul nostru, fără alt serviciu):
 *  - site: comenzile WooCommerce + BRW (OVABRW) finalizate; datele șederii se citesc ca la Recepție (GI_Rezervari::item_details);
 *  - Airbnb și Booking: calendarele iCal ale fiecărei unități (GI_Ical); au numai zilele, iar echipa poate scrie numele, telefonul, persoanele și o notă;
 *  - telefon și „din poartă”: formularul de aici, păstrat în tabelul gi_rez_telefon.
 *
 * Ecranele: Astăzi (sosiri, plecări), Acum în Grădină, Următoarele 14 zile, Ocupare (unități × zile). Sus, în roșu: rezervările duble
 * (aceeași unitate, rezervată de două ori în aceleași nopți) și nopțile în care rezervările de pe site fără unitate trec peste numărul de unități;
 * în portocaliu: zilele închise pe Booking (rezervare sau blocare, nu se știe) peste o rezervare confirmată, de verificat.
 *
 * Cine ce vede (drepturile se verifică pe server, la fiecare cerere):
 *  - gi_rezervari (administrator, manager de magazin, „Recepție (Grădina)”): tot, fără sume; formularul de rezervare la telefon;
 *  - gi_ocupare (și „Vânzări (Grădina)”): numai grila Ocupare, fără nume și telefoane; pagina lor doar citește din baza de date
 *    (nu cer calendarele de la Airbnb sau Booking și nu au butoane);
 *  - gi_rezervari_sume și gi_rezervari_setari (numai administratorul): sumele, setările (calendare, emailuri, păstrarea datelor) și ștergerea
 *    unei rezervări la telefon.
 *
 * Datele clienților (nume, telefon, notă) se șterg singure, zilnic, la N zile după plecare sau după anulare (N din setări, implicit 90);
 * rămân unitatea, zilele, starea și suma, pentru socoteli. Cererile de export și ștergere a datelor (Unelte → Exportă / Șterge datele
 * personale, în WordPress) găsesc rezervările după telefonul din comenzile clientului.
 *
 * Unitățile (Glamping 1–4, Bungalow 1–4) sunt cele din docs/5stardesk-integrare.md și docs/decizii.md. Campingul (corturi, rulote) se vinde pe locuri,
 * nu pe unități: apare în liste, nu și în grilă.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class GI_Rezervari_Panou {
    const DB_OPTION = 'gi_rez_db';
    const DB_VERSION = '1';
    const SITE_INDEX = 'gi_rez_site_index';
    const INDEX_VERSION = 1;
    /** Opțiune mică: comenzile schimbate de recitit (se scrie la plată, deci trebuie să fie ușoară). */
    const SITE_QUEUE = 'gi_rez_site_coada';
    /** Când s-a schimbat ultima dată ceva în lista rezervărilor de pe site (pentru reîncărcarea paginii). */
    const SITE_VER = 'gi_rez_site_ver';
    const KNOWN_CONFLICTS = 'gi_rez_conflicte';
    const CONFLICT_EVENT = 'gi_rezervari_conflicte';
    /** Zilnic: ștergerea datelor clienților vechi și recitirea completă a comenzilor de pe site. */
    const DAILY = 'gi_rezervari_zilnic';
    /** O singură dată, imediat: prima citire a comenzilor de pe site (nu se face în timpul unei pagini). */
    const INDEX_EVENT = 'gi_rezervari_index';
    /** Câte zile după plecare (sau după anulare) se păstrează numele, telefonul și nota. */
    const KEEP = 'gi_rez_pastrare';
    const KEEP_DEFAULT = 90;
    /**
     * Zilele închise noi pe Booking (nu se știe ce sunt) așteaptă puțin înainte de email: 5starDesk închide pe Booking zilele unei rezervări
     * Airbnb, iar exportul Booking se poate actualiza înaintea celui Airbnb. Dacă între timp apare rezervarea Airbnb, sunt doar oglinda ei
     * (fără email). Opțiunea ține rândul => când a apărut.
     */
    const HELD = 'gi_ical_asteapta';
    const HOLD = 900;

    /** @var array<string,string> Ce s-a scris în formular, ca să nu se piardă după o greșeală. */
    private static $sticky = array();

    /** @var bool Lista comenzilor de pe site încă nu există (se face în fundal). */
    private static $index_missing = false;

    /** @var array|null Rezervările duble și de verificat, calculate o singură dată pe cerere. */
    private static $page_conflicts = null;

    public static function init() {
        add_action('init', array(__CLASS__, 'maybe_install'), 5);
        add_action('init', array(__CLASS__, 'ensure_daily'), 20);
        add_action(self::CONFLICT_EVENT, array(__CLASS__, 'check_conflicts_event'));
        add_action(self::DAILY, array(__CLASS__, 'daily'));
        add_action(self::INDEX_EVENT, array(__CLASS__, 'site_index_rebuild'));
        // O comandă nouă sau schimbată: se notează numai numărul ei (ușor, chiar în timpul plății); restul se face la afișare sau în fundal.
        add_action('woocommerce_order_status_changed', array(__CLASS__, 'order_changed'), 20, 1);
        foreach (array('woocommerce_trash_order', 'woocommerce_delete_order') as $hook) {
            add_action($hook, array(__CLASS__, 'forget_order'));
        }
        foreach (array('wp_trash_post', 'before_delete_post') as $hook) {
            add_action($hook, array(__CLASS__, 'forget_post'));
        }
        add_filter('wp_privacy_personal_data_exporters', array(__CLASS__, 'register_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array(__CLASS__, 'register_eraser'));
    }

    /** Curățenia zilnică (pe orice copie a site-ului: nu cere nimic din afară). */
    public static function ensure_daily() {
        if (!wp_next_scheduled(self::DAILY)) {
            wp_schedule_event(time() + 10 * MINUTE_IN_SECONDS, 'daily', self::DAILY);
        }
    }

    public static function daily() {
        self::purge_personal();
        self::site_index_rebuild();
    }

    /* ---------- Păstrarea datelor clienților ---------- */

    public static function keep_days() {
        $d = (int) get_option(self::KEEP, self::KEEP_DEFAULT);
        return $d >= 1 && $d <= 1095 ? $d : self::KEEP_DEFAULT;
    }

    /** Ziua de la care în urmă rezervările terminate nu mai au datele clientului (și calendarele nu se mai iau în seamă). */
    public static function keep_floor() {
        return self::add_days(self::today(), -self::keep_days());
    }

    /**
     * Șterge numele, telefonul și nota la rezervările terminate de mai mult de N zile sau anulate de mai mult de N zile (la telefon:
     * anulate de echipă; din calendare: dispărute din calendarul Airbnb sau Booking). Rândurile rămân (unitatea, zilele, starea, suma).
     *
     * @return int câte rezervări au fost curățate
     */
    public static function purge_personal() {
        global $wpdb;
        if (!self::exists()) {
            return 0;
        }
        $floor = self::keep_floor();
        $cut = gmdate('Y-m-d H:i:s', time() - self::keep_days() * DAY_IN_SECONDS);
        $tel = self::table_tel();
        $ical = self::table_ical();
        $has = "(nume <> '' OR telefon <> '' OR (nota IS NOT NULL AND nota <> ''))";
        $previous = $wpdb->suppress_errors(true);
        $n = (int) $wpdb->query($wpdb->prepare("UPDATE {$tel} SET nume = '', telefon = '', nota = NULL WHERE (plecare < %s OR (anulata = 1 AND anulat < %s)) AND {$has}", $floor, $cut)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $n += (int) $wpdb->query($wpdb->prepare("UPDATE {$ical} SET nume = '', telefon = '', nota = NULL WHERE (plecare < %s OR (activ = 0 AND actualizat < %s)) AND {$has}", $floor, $cut)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->suppress_errors($previous);
        return $n;
    }

    /* ---------- Tabele ---------- */

    public static function table_tel() {
        global $wpdb;
        return $wpdb->prefix . 'gi_rez_telefon';
    }

    public static function table_ical() {
        global $wpdb;
        return $wpdb->prefix . 'gi_rez_ical';
    }

    public static function maybe_install() {
        if (get_option(self::DB_OPTION) === self::DB_VERSION) {
            return;
        }
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $tel = self::table_tel();
        $ical = self::table_ical();
        dbDelta("CREATE TABLE {$tel} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  creat datetime NOT NULL,
  creat_de bigint(20) unsigned NOT NULL DEFAULT 0,
  modificat datetime NULL,
  modificat_de bigint(20) unsigned NOT NULL DEFAULT 0,
  unitate varchar(40) NOT NULL,
  sosire date NOT NULL,
  plecare date NOT NULL,
  nume varchar(120) NOT NULL DEFAULT '',
  telefon varchar(40) NOT NULL DEFAULT '',
  persoane smallint(5) unsigned NOT NULL DEFAULT 0,
  stare varchar(20) NOT NULL DEFAULT 'confirmata',
  suma decimal(10,2) NULL,
  nota text NULL,
  anulata tinyint(1) NOT NULL DEFAULT 0,
  anulat datetime NULL,
  anulat_de bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY sosire (sosire),
  KEY plecare (plecare)
) {$charset};");
        dbDelta("CREATE TABLE {$ical} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  cheie char(32) NOT NULL,
  sursa varchar(20) NOT NULL,
  unitate varchar(40) NOT NULL,
  uid varchar(255) NOT NULL DEFAULT '',
  sosire date NOT NULL,
  plecare date NOT NULL,
  clasa varchar(12) NOT NULL DEFAULT 'ocupat',
  activ tinyint(1) NOT NULL DEFAULT 1,
  gasit datetime NOT NULL,
  actualizat datetime NULL,
  vazut datetime NULL,
  vazut_de bigint(20) unsigned NOT NULL DEFAULT 0,
  tip_echipa varchar(12) NOT NULL DEFAULT '',
  nume varchar(120) NOT NULL DEFAULT '',
  telefon varchar(40) NOT NULL DEFAULT '',
  persoane smallint(5) unsigned NOT NULL DEFAULT 0,
  nota text NULL,
  modificat datetime NULL,
  modificat_de bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY cheie (cheie),
  KEY sursa_unitate (sursa,unitate),
  KEY plecare (plecare)
) {$charset};");
        if (self::exists()) {
            update_option(self::DB_OPTION, self::DB_VERSION, true);
        }
    }

    public static function exists() {
        global $wpdb;
        foreach (array(self::table_tel(), self::table_ical()) as $table) {
            if ($table !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table)))) {
                return false;
            }
        }
        return true;
    }

    /* ---------- Drepturi ---------- */

    public static function can_full() {
        return current_user_can('gi_rezervari');
    }

    public static function can_grid() {
        return current_user_can('gi_rezervari') || current_user_can('gi_ocupare');
    }

    public static function can_money() {
        return current_user_can('gi_rezervari_sume');
    }

    public static function can_settings() {
        return current_user_can('gi_rezervari_setari');
    }

    /** Ștergerea de tot a unei rezervări la telefon: numai administratorul (același drept ca setările). */
    public static function can_delete() {
        return current_user_can('gi_rezervari_setari');
    }

    /* ---------- Unități, categorii, texte ---------- */

    /**
     * Unitățile din grilă (vândute și pe Airbnb și Booking): Glamping 1–4 și Bungalow 1–4 (docs/5stardesk-integrare.md, docs/decizii.md).
     * Se pot schimba cu filtrul gi_rezervari_unitati, fără să se schimbe restul.
     *
     * @return array<string,array{eticheta:string,categorie:string}>
     */
    public static function grid_units() {
        static $units = null;
        if (null === $units) {
            $units = array();
            foreach (array('glamping' => 'Glamping', 'bungalow' => 'Bungalow') as $cat => $label) {
                for ($i = 1; $i <= 4; $i++) {
                    $units[$cat . '-' . $i] = array('eticheta' => $label . ' ' . $i, 'categorie' => $cat);
                }
            }
            $units = (array) apply_filters('gi_rezervari_unitati', $units);
        }
        return $units;
    }

    /** Ce se poate alege la o rezervare la telefon: unitățile din grilă, plus campingul (pe locuri, nu pe unități). */
    public static function phone_units() {
        $out = array();
        foreach (self::grid_units() as $k => $u) {
            $out[$k] = $u;
        }
        $out['camping-cort'] = array('eticheta' => 'Camping, cort', 'categorie' => 'camping');
        $out['camping-rulota'] = array('eticheta' => 'Camping, rulotă', 'categorie' => 'rulota');
        return $out;
    }

    public static function categories() {
        return array('glamping' => 'Glamping', 'bungalow' => 'Bungalow', 'camping' => 'Camping, cort', 'rulota' => 'Camping, rulotă', 'alta' => 'Altă rezervare');
    }

    /** Câte unități are fiecare categorie din grilă (ex. glamping => 4). */
    public static function capacity() {
        $cap = array();
        foreach (self::grid_units() as $u) {
            $cap[$u['categorie']] = isset($cap[$u['categorie']]) ? $cap[$u['categorie']] + 1 : 1;
        }
        return $cap;
    }

    public static function unit_label($unit) {
        $all = self::phone_units();
        return isset($all[$unit]) ? $all[$unit]['eticheta'] : $unit;
    }

    public static function sources() {
        return array('site' => 'Site', 'airbnb' => 'Airbnb', 'booking' => 'Booking', 'telefon' => 'Telefon');
    }

    /** Stările plății. La site și la telefon; la Airbnb plata trece prin Airbnb, la Booking se vede în Booking. */
    public static function pay_labels() {
        return array(
            'confirmata' => 'confirmată, neplătită încă',
            'avans' => 'plătit avans',
            'integral' => 'plătit integral',
            'la_sosire' => 'de încasat la sosire',
            'neplatit' => 'neplătită încă',
            'airbnb' => 'plata prin Airbnb',
            'booking' => 'plata: vezi în Booking',
        );
    }

    /** Stările dintre care se alege la o rezervare la telefon. */
    public static function phone_states() {
        return array('confirmata' => 'Confirmată', 'avans' => 'Plătit avans', 'integral' => 'Plătit integral', 'la_sosire' => 'De încasat la sosire');
    }

    private static function months() {
        return array(1 => 'ian', 'feb', 'mar', 'apr', 'mai', 'iun', 'iul', 'aug', 'sep', 'oct', 'noi', 'dec');
    }

    private static function weekdays() {
        return array('duminică', 'luni', 'marți', 'miercuri', 'joi', 'vineri', 'sâmbătă');
    }

    private static function ts($ymd) {
        return strtotime($ymd . ' 12:00:00 UTC');
    }

    public static function today() {
        return wp_date('Y-m-d');
    }

    public static function add_days($ymd, $n) {
        return gmdate('Y-m-d', self::ts($ymd) + (int) $n * DAY_IN_SECONDS);
    }

    public static function nights($from, $to) {
        return max(0, (int) round((self::ts($to) - self::ts($from)) / DAY_IN_SECONDS));
    }

    /** „12–14 iun”, „30 iun – 2 iul”, cu anul numai dacă nu e anul curent. */
    public static function range_text($from, $to) {
        $m = self::months();
        $a = self::ts($from);
        $b = self::ts($to);
        $year_now = (int) wp_date('Y');
        $ya = (int) gmdate('Y', $a);
        $yb = (int) gmdate('Y', $b);
        $tail = $yb !== $year_now ? ' ' . $yb : '';
        if (gmdate('Y-m', $a) === gmdate('Y-m', $b)) {
            return gmdate('j', $a) . '–' . gmdate('j', $b) . ' ' . $m[(int) gmdate('n', $b)] . $tail;
        }
        $head = gmdate('j', $a) . ' ' . $m[(int) gmdate('n', $a)] . ($ya !== $yb ? ' ' . $ya : '');
        return $head . ' – ' . gmdate('j', $b) . ' ' . $m[(int) gmdate('n', $b)] . $tail;
    }

    /** „joi, 4 dec” */
    public static function day_text($ymd) {
        $t = self::ts($ymd);
        $w = self::weekdays();
        $m = self::months();
        return $w[(int) gmdate('w', $t)] . ', ' . gmdate('j', $t) . ' ' . $m[(int) gmdate('n', $t)];
    }

    /** „acum 3 min”, „acum 2 ore”, „pe 03.12 la 14:05” */
    public static function ago($ts) {
        $d = time() - (int) $ts;
        if ($d < 60) {
            return 'acum câteva secunde';
        }
        if ($d < HOUR_IN_SECONDS) {
            return 'acum ' . (int) floor($d / 60) . ' min';
        }
        if ($d < 6 * HOUR_IN_SECONDS) {
            $h = (int) floor($d / HOUR_IN_SECONDS);
            return 'acum ' . $h . (1 === $h ? ' oră' : ' ore');
        }
        return 'pe ' . wp_date('d.m', $ts) . ' la ' . wp_date('H:i', $ts);
    }

    private static function money($amount) {
        $n = (float) $amount;
        return rtrim(rtrim(number_format($n, 2, ',', '.'), '0'), ',') . ' lei';
    }

    /* ---------- Rezervările de pe site (WooCommerce + BRW) ---------- */

    /** Categoria unui produs rezervat: întâi după numele rândului și titlul produsului, apoi (numai dacă numele nu spune nimic) după categoriile produsului. */
    private static function item_category($name, $product_id) {
        $hay = (string) $name;
        if ($product_id) {
            $hay .= ' ' . get_the_title($product_id);
        }
        $cat = self::category_from_text($hay);
        if ('alta' === $cat && $product_id) {
            // Categoriile se citesc la urmă: o categorie largă („Camping & rulote”, „Cazare: glamping și bungalow”) ar trece un Cort la rulote sau un Glamping la bungalow.
            $terms = get_the_terms($product_id, 'product_cat');
            $tax = '';
            if (is_array($terms)) {
                foreach ($terms as $t) {
                    $tax .= ' ' . $t->slug . ' ' . $t->name;
                }
            }
            $cat = self::category_from_text($tax);
        }
        return (string) apply_filters('gi_rezervari_categorie_comanda', $cat, $name, $product_id);
    }

    private static function category_from_text($hay) {
        $hay = strtolower(remove_accents((string) $hay));
        if (false !== strpos($hay, 'bungal')) {
            return 'bungalow';
        }
        if (false !== strpos($hay, 'glamp')) {
            return 'glamping';
        }
        if (preg_match('/rulot|caravan|camper/', $hay)) {
            return 'rulota';
        }
        if (preg_match('/camp|cort|tent/', $hay)) {
            return 'camping';
        }
        return 'alta';
    }

    /** Câte unități s-au rezervat pe rândul acesta (câmpul „Cantitate” pus de modulul de rezervări, altfel cantitatea din comandă). */
    private static function item_qty($d) {
        foreach ($d['detalii'] as $x) {
            if (preg_match('/cantitate|quantity/i', $x['eticheta']) && preg_match('/\d+/', $x['valoare'], $m)) {
                return max(1, (int) $m[0]);
            }
        }
        return max(1, (int) $d['cantitate']);
    }

    /** Text comparabil: litere mici, fără diacritice, spațiile strânse. */
    private static function plain($v) {
        return trim(preg_replace('/\s+/', ' ', strtolower(remove_accents((string) $v))));
    }

    /**
     * Unitatea exactă (ex. „glamping-2”), numai dacă modulul de rezervări scrie în comandă un câmp cu valoarea exact numele unei unități
     * („Glamping 2”, „bungalow 3”; fără diferență între litere mari și mici sau diacritice) și numai una. Altfel rămâne necunoscută:
     * rezervarea se numără pe categorie (vezi capacitatea).
     */
    private static function item_unit($cat, $d, $qty) {
        $unit = '';
        if (1 === $qty) {
            $names = array();
            foreach (self::grid_units() as $k => $u) {
                $names[self::plain($u['eticheta'])] = $k;
            }
            $found = array();
            foreach ($d['detalii'] as $x) {
                $v = self::plain($x['valoare']);
                if (isset($names[$v])) {
                    $found[$names[$v]] = true;
                }
            }
            if (1 === count($found)) {
                $try = (string) key($found);
                $units = self::grid_units();
                $unit = $units[$try]['categorie'] === $cat ? $try : ''; // altă categorie decât produsul: nu ghicim
            }
        }
        return (string) apply_filters('gi_rezervari_unitate_comanda', $unit, $cat, $d);
    }

    /** Are rândul un rest de plată (avans plătit, restul la sosire)? */
    private static function has_remaining($d) {
        foreach ($d['detalii'] as $x) {
            if (preg_match('/remaining|rest(ul)?\s+de\s+pl|de\s+achitat|rest\s+plat/i', $x['eticheta']) && preg_match('/[1-9]/', $x['valoare'])) {
                return true;
            }
        }
        return false;
    }

    private static function site_pay($order) {
        if ((float) $order->get_total() <= 0) {
            return 'integral'; // acoperită de un voucher (sau fără preț): nu e nimic de încasat la sosire, chiar dacă a rămas metoda „la locație”
        }
        if (GI_Rezervari::is_pay_on_site($order)) {
            return 'la_sosire';
        }
        return GI_Rezervari::is_really_paid($order) ? 'integral' : 'neplatit';
    }

    /**
     * Rândurile cu ședere dintr-o comandă, fără date personale (numele și telefonul se citesc din comandă numai la afișare).
     *
     * @return array<int,array<string,mixed>>
     */
    private static function site_records($order) {
        $out = array();
        if (!GI_Rezervari::is_finalized($order) || 'shop_order' !== $order->get_type()) {
            return $out;
        }
        // De exemplu, dacă importul de calendare al modulului de rezervări ar crea comenzi pentru rezervările de pe Airbnb sau Booking,
        // ele se pot lăsa deoparte aici (altfel ar apărea și ca „Site”, pe lângă calendarul Airbnb sau Booking).
        if (!apply_filters('gi_rezervari_comanda_inclusa', true, $order)) {
            return $out;
        }
        $pay = self::site_pay($order);
        foreach ($order->get_items() as $item_id => $item) {
            $d = GI_Rezervari::item_details($item);
            if ('' === $d['sosire'] || '' === $d['plecare'] || $d['plecare'] <= $d['sosire']) {
                continue; // nu e o ședere (ex. un produs obișnuit)
            }
            $cat = self::item_category($d['nume'], $d['produs']);
            $qty = self::item_qty($d);
            $out[] = array(
                'cheie' => 'site-' . $order->get_id() . '-' . (int) $item_id,
                'comanda' => (int) $order->get_id(),
                'categorie' => $cat,
                'unitate' => self::item_unit($cat, $d, $qty),
                'eticheta' => $d['nume'],
                'sosire' => $d['sosire'],
                'plecare' => $d['plecare'],
                'cantitate' => $qty,
                'plata' => ('integral' === $pay && self::has_remaining($d)) ? 'avans' : $pay,
                'persoane' => (null !== $d['adulti'] || null !== $d['copii']) ? (int) $d['adulti'] + (int) $d['copii'] : null,
            );
        }
        return $out;
    }

    /**
     * Lista șederilor de pe site (fără nume, telefoane sau sume), ținută la zi pe rând: la afișare se recitesc numai comenzile schimbate
     * (cel mult o dată pe minut, sau imediat după ce o comandă își schimbă starea). Lista întreagă (comenzile finalizate din ultimele 450 de zile)
     * se face numai în fundal: zilnic și, prima dată, imediat după instalare. NU se face în timpul unei pagini sau al unei cereri din browser.
     *
     * @return array<int,array<int,array<string,mixed>>> comanda => rânduri
     */
    public static function site_index() {
        if (!function_exists('wc_get_orders') || !class_exists('GI_Rezervari')) {
            return array();
        }
        $idx = get_option(self::SITE_INDEX);
        $valid = is_array($idx) && isset($idx['v'], $idx['citit'], $idx['complet'], $idx['comenzi']) && self::INDEX_VERSION === $idx['v'];
        if (!$valid) {
            if (wp_doing_cron()) {
                $idx = self::site_index_rebuild();
                return (array) $idx['comenzi'];
            }
            self::$index_missing = true;
            if (!wp_next_scheduled(self::INDEX_EVENT)) {
                wp_schedule_single_event(time(), self::INDEX_EVENT); // se face în fundal, la următoarea rulare WP-Cron
            }
            return array();
        }
        $queue = get_option(self::SITE_QUEUE, array());
        $queue = is_array($queue) ? array_map('intval', $queue) : array();
        $now = time();
        if (!$queue && ($now - (int) $idx['citit']) < MINUTE_IN_SECONDS) {
            return (array) $idx['comenzi'];
        }
        if ($queue) {
            update_option(self::SITE_QUEUE, array(), false);
        }
        $ids = wc_get_orders(array('type' => 'shop_order', 'status' => 'any', 'limit' => 200, 'return' => 'ids', 'date_modified' => '>' . ((int) $idx['citit'] - 5)));
        $before = md5(serialize($idx['comenzi']));
        foreach (array_unique(array_merge(array_map('intval', (array) $ids), $queue)) as $id) {
            $o = $id ? wc_get_order($id) : false;
            $r = $o ? self::site_records($o) : array();
            if ($r) {
                $idx['comenzi'][(int) $id] = $r;
            } else {
                unset($idx['comenzi'][(int) $id]); // anulată, rambursată, ștearsă
            }
        }
        $idx['citit'] = $now;
        return (array) self::save_index($idx, $before)['comenzi'];
    }

    /** Există lista comenzilor de pe site (sau s-a putut face acum, în fundal)? Fără ea nu se trag concluzii și nu pleacă emailuri. */
    private static function index_ready() {
        self::site_index();
        return !self::$index_missing;
    }

    /** Lista întreagă a șederilor de pe site, din nou (în fundal: zilnic și la prima folosire). */
    public static function site_index_rebuild() {
        if (!function_exists('wc_get_orders') || !class_exists('GI_Rezervari')) {
            return array('comenzi' => array());
        }
        $old = get_option(self::SITE_INDEX);
        $before = is_array($old) && isset($old['comenzi']) ? md5(serialize($old['comenzi'])) : '';
        $now = time();
        $ids = wc_get_orders(array('type' => 'shop_order', 'status' => array('processing', 'completed', 'on-hold'), 'limit' => 5000, 'return' => 'ids', 'date_created' => '>' . ($now - 450 * DAY_IN_SECONDS)));
        $map = array();
        $n = 0;
        foreach ((array) $ids as $id) {
            $o = wc_get_order($id);
            $r = $o ? self::site_records($o) : array();
            if ($r) {
                $map[(int) $id] = $r;
            }
            if (0 === ++$n % 50 && function_exists('wp_cache_flush_runtime')) {
                wp_cache_flush_runtime(); // un istoric mare de comenzi nu umple memoria în timpul citirii din fundal
            }
        }
        update_option(self::SITE_QUEUE, array(), false);
        wp_clear_scheduled_hook(self::INDEX_EVENT); // lista e gata: prima citire cerută de o pagină nu mai e nevoie
        return self::save_index(array('v' => self::INDEX_VERSION, 'citit' => $now, 'complet' => $now, 'comenzi' => $map), $before);
    }

    /** Scoate șederile terminate de mai mult de 2 zile și salvează lista; dacă s-a schimbat ceva, paginile deschise se reîncarcă. */
    private static function save_index($idx, $before) {
        $old = self::add_days(self::today(), -2);
        foreach ($idx['comenzi'] as $id => $rows) {
            $keep = array_values(array_filter($rows, function ($r) use ($old) {
                return $r['plecare'] >= $old;
            }));
            if ($keep) {
                $idx['comenzi'][$id] = $keep;
            } else {
                unset($idx['comenzi'][$id]);
            }
        }
        update_option(self::SITE_INDEX, $idx, false);
        if (md5(serialize($idx['comenzi'])) !== $before) {
            update_option(self::SITE_VER, time(), false);
        }
        return $idx;
    }

    /** Notează o comandă de recitit (o opțiune mică, cel mult 200 de numere): nimic greu în timpul plății. */
    private static function queue_order($id) {
        $id = (int) $id;
        if ($id < 1) {
            return;
        }
        $q = get_option(self::SITE_QUEUE, array());
        $q = is_array($q) ? $q : array();
        if (!in_array($id, $q, true)) {
            $q[] = $id;
            update_option(self::SITE_QUEUE, array_slice($q, -200), false);
        }
    }

    /** O comandă mutată la gunoi sau ștearsă (WooCommerce). */
    public static function forget_order($id) {
        self::queue_order($id);
    }

    /** Un articol mutat la gunoi sau șters: contează numai dacă e o comandă. */
    public static function forget_post($id) {
        if (in_array(get_post_type($id), array('shop_order', 'shop_order_placehold'), true)) {
            self::queue_order($id);
        }
    }

    /** O comandă și-a schimbat starea: la următoarea afișare se recitește (fără să se aștepte minutul), apoi se caută rezervările duble. */
    public static function order_changed($order_id) {
        self::queue_order($order_id);
        if (!wp_next_scheduled(self::CONFLICT_EVENT)) {
            wp_schedule_single_event(time() + 30, self::CONFLICT_EVENT);
        }
    }

    public static function check_conflicts_event() {
        self::check_conflicts(true);
    }

    /* ---------- Toate rezervările, la un loc ---------- */

    /**
     * Rezervările care au cel puțin o noapte în intervalul [$from, $to). Cu $people = true (numai pentru cine are dreptul gi_rezervari)
     * se adaugă numele, telefonul, nota și, pentru administrator, sumele.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function bookings($from, $to, $people) {
        $out = self::collect($from, $to, $people);
        self::mark_mirrors($out, $from, $to);
        return $out;
    }

    /** Rezervările din toate sursele, fără „oglinzi” marcate (vezi bookings()). */
    private static function collect($from, $to, $people) {
        global $wpdb;
        $out = array();
        $units = self::phone_units();
        $money = $people && self::can_money();
        $base = array('cheie' => '', 'sursa' => '', 'tip' => 'rezervare', 'unitate' => '', 'categorie' => 'alta', 'eticheta' => '', 'sosire' => '', 'plecare' => '', 'cantitate' => 1, 'plata' => '', 'persoane' => null, 'nume' => '', 'telefon' => '', 'nota' => '', 'suma' => '', 'nou' => false, 'link' => '', 'id' => 0, 'oglinda' => false, 'oglinda_posibila' => false, 'suprapus' => false, 'tip_calendar' => '');

        // Site
        foreach (self::site_index() as $order_id => $rows) {
            foreach ($rows as $r) {
                if ($r['plecare'] <= $from || $r['sosire'] >= $to) {
                    continue;
                }
                $b = array_merge($base, $r, array('sursa' => 'site', 'id' => (int) $order_id));
                $b['eticheta'] = '' !== $r['unitate'] ? self::unit_label($r['unitate']) : $r['eticheta'];
                if ($people) {
                    $o = wc_get_order($order_id);
                    if ($o) {
                        $b['nume'] = trim($o->get_billing_first_name() . ' ' . $o->get_billing_last_name());
                        $b['telefon'] = (string) $o->get_billing_phone();
                        $b['nota'] = (string) $o->get_customer_note();
                        $b['comanda_nr'] = (string) $o->get_order_number();
                        $b['cod'] = GI_Rezervari::code_for_order($o, false);
                        if ($money) {
                            $b['suma'] = wp_strip_all_tags(wc_price($o->get_total(), array('currency' => $o->get_currency())));
                        }
                    }
                }
                $out[] = $b;
            }
        }

        if (!self::exists()) {
            return $out;
        }
        $previous = $wpdb->suppress_errors(true);

        // Telefon
        $tel = self::table_tel();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$tel} WHERE anulata = 0 AND plecare > %s AND sosire < %s ORDER BY sosire ASC, id ASC", $from, $to)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach ((array) $rows as $r) {
            $unit = (string) $r->unitate;
            $b = array_merge($base, array(
                'cheie' => 'tel-' . (int) $r->id,
                'sursa' => 'telefon',
                'unitate' => isset(self::grid_units()[$unit]) ? $unit : '',
                'categorie' => isset($units[$unit]) ? $units[$unit]['categorie'] : 'alta',
                'eticheta' => self::unit_label($unit),
                'sosire' => (string) $r->sosire,
                'plecare' => (string) $r->plecare,
                'plata' => (string) $r->stare,
                'id' => (int) $r->id,
            ));
            if ($people) {
                $b['nume'] = (string) $r->nume;
                $b['telefon'] = (string) $r->telefon;
                $b['persoane'] = (int) $r->persoane ? (int) $r->persoane : null;
                $b['nota'] = (string) $r->nota;
                $b['link'] = GI_Zona::url('rezervari', (string) (int) $r->id);
                if ($money && null !== $r->suma) {
                    $b['suma'] = self::money($r->suma);
                }
            }
            $out[] = $b;
        }

        // Airbnb și Booking (numai calendarele legate acum)
        $feeds = array();
        foreach (GI_Ical::feeds() as $f) {
            $feeds[$f['canal'] . ':' . $f['unitate']] = true;
        }
        if ($feeds) {
            $ical = self::table_ical();
            $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$ical} WHERE activ = 1 AND plecare > %s AND sosire < %s ORDER BY sosire ASC, id ASC", $from, $to)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            foreach ((array) $rows as $r) {
                if (!isset($feeds[$r->sursa . ':' . $r->unitate])) {
                    continue;
                }
                $tip = in_array($r->tip_echipa, array('rezervare', 'blocare'), true) ? (string) $r->tip_echipa : (string) $r->clasa;
                $b = array_merge($base, array(
                    'cheie' => 'ical-' . $r->cheie,
                    'sursa' => (string) $r->sursa,
                    'tip' => $tip,
                    'tip_calendar' => (string) $r->clasa,
                    'unitate' => (string) $r->unitate,
                    'categorie' => isset($units[$r->unitate]) ? $units[$r->unitate]['categorie'] : 'alta',
                    'eticheta' => self::unit_label((string) $r->unitate),
                    'sosire' => (string) $r->sosire,
                    'plecare' => (string) $r->plecare,
                    'plata' => 'airbnb' === $r->sursa ? 'airbnb' : 'booking',
                    'nou' => null === $r->vazut,
                    'id' => (int) $r->id,
                ));
                if ($people) {
                    $b['nume'] = (string) $r->nume;
                    $b['telefon'] = (string) $r->telefon;
                    $b['persoane'] = (int) $r->persoane ? (int) $r->persoane : null;
                    $b['nota'] = (string) $r->nota;
                    $b['link'] = GI_Zona::url('rezervari', 'x-' . $r->cheie);
                }
                $out[] = $b;
            }
        }
        $wpdb->suppress_errors($previous);
        return $out;
    }

    /**
     * Prin 5starDesk, o rezervare de pe un canal apare pe celălalt ca zile închise („ocupat” la Booking, „blocare” la Airbnb), uneori lipite
     * într-o singură perioadă (două rezervări una după alta = o singură închidere). Zilele închise sunt „oglinda” rezervărilor sigure din alte
     * surse dacă FIECARE noapte a lor e acoperită de o astfel de rezervare, pe aceeași unitate: nu se mai arată separat.
     * Zilele închise pe Booking care acoperă numai o parte (o noapte în plus poate fi o rezervare de pe Booking) se marchează „suprapus”:
     * nu apar ca sosiri sau cazați în plus, ci sus, în portocaliu, de verificat.
     */
    private static function mark_mirrors(&$list, $from, $to) {
        $closures = array();
        $lo = $from;
        $hi = $to;
        foreach ($list as $i => $b) {
            if ('rezervare' !== $b['tip'] && '' !== $b['unitate']) {
                $closures[] = $i;
                $lo = min($lo, $b['sosire']);
                $hi = max($hi, $b['plecare']);
            }
        }
        if (!$closures) {
            return;
        }
        // Rezervările sigure pe toată întinderea închiderilor (nu doar în fereastra cerută), cel mult 400 de zile în afara ei.
        $lo = max($lo, self::add_days($from, -400));
        $hi = min($hi, self::add_days($to, 400));
        $sure_list = ($lo < $from || $hi > $to) ? self::collect($lo, $hi, false) : $list;
        $nights = array();
        $stays = array();
        $loose = array(); // rezervările de pe site FĂRĂ unitate: pe categorie și noapte (5starDesk le închide pe Booking, dar nu știm care unitate)
        foreach ($sure_list as $b) {
            if ('rezervare' === $b['tip'] && 'site' === $b['sursa'] && '' === $b['unitate']) {
                for ($d = max($b['sosire'], $lo); $d < $b['plecare'] && $d < $hi; $d = self::add_days($d, 1)) {
                    $loose[$b['categorie']][$d] = true;
                }
            }
            if ('rezervare' !== $b['tip'] || '' === $b['unitate']) {
                continue;
            }
            $stays[$b['unitate']][] = $b;
            for ($d = max($b['sosire'], $lo); $d < $b['plecare'] && $d < $hi; $d = self::add_days($d, 1)) {
                $nights[$b['unitate']][$d][$b['sursa']] = true;
            }
        }
        foreach ($closures as $i) {
            $b = $list[$i];
            $unit = $b['unitate'];
            if (empty($stays[$unit]) && empty($loose[$b['categorie']])) {
                continue;
            }
            $covered = true;
            for ($d = max($b['sosire'], $lo); $d < $b['plecare'] && $d < $hi; $d = self::add_days($d, 1)) {
                $by = isset($nights[$unit][$d]) ? array_keys($nights[$unit][$d]) : array();
                if (!array_diff($by, array($b['sursa']))) {
                    $covered = false; // noaptea asta nu e explicată de o rezervare din altă sursă
                    break;
                }
            }
            if ($covered) {
                $list[$i]['oglinda'] = true;
                continue;
            }
            if (!empty($loose[$b['categorie']])) {
                // Fiecare noapte e explicată de o rezervare din altă sursă, pe aceeași unitate, SAU de o rezervare de pe site fără unitate din aceeași
                // categorie: poate fi oglinda ei. Rămâne vizibilă (nu o ascundem), dar nu e „Nou” și nu trimite email.
                $maybe = true;
                for ($d = max($b['sosire'], $lo); $d < $b['plecare'] && $d < $hi; $d = self::add_days($d, 1)) {
                    $by = isset($nights[$unit][$d]) ? array_keys($nights[$unit][$d]) : array();
                    if (!array_diff($by, array($b['sursa'])) && empty($loose[$b['categorie']][$d])) {
                        $maybe = false;
                        break;
                    }
                }
                if ($maybe) {
                    $list[$i]['oglinda_posibila'] = true;
                }
            }
            if ('ocupat' === $b['tip'] && !empty($stays[$unit])) {
                foreach ($stays[$unit] as $a) {
                    if ($a['sursa'] !== $b['sursa'] && $a['sosire'] < $b['plecare'] && $b['sosire'] < $a['plecare']) {
                        $list[$i]['suprapus'] = true;
                        break;
                    }
                }
            }
        }
    }

    /* ---------- Rezervări duble ---------- */

    /**
     * Rezervările duble: aceeași unitate, două rezervări sigure (site cu unitate, telefon, Airbnb „Reserved”, sau zile din calendar pe care echipa
     * le-a marcat „rezervare”) cu cel puțin o noapte comună. Două evenimente din același calendar nu se socotesc (calendarul e al aceleiași unități).
     * Plus capacitatea: nopțile în care rezervările sigure cu unitate + rezervările de pe site fără unitate trec peste numărul de unități.
     *
     * @return array{dublu:array<int,array<string,mixed>>,capacitate:array<int,array<string,mixed>>}
     */
    public static function conflicts($list) {
        $today = self::today();
        $double = array();
        $by_unit = array();
        foreach ($list as $b) {
            if ('rezervare' === $b['tip'] && '' !== $b['unitate'] && $b['plecare'] > $today) {
                $by_unit[$b['unitate']][] = $b;
            }
        }
        foreach ($by_unit as $unit => $items) {
            $n = count($items);
            for ($i = 0; $i < $n; $i++) {
                for ($j = $i + 1; $j < $n; $j++) {
                    $a = $items[$i];
                    $c = $items[$j];
                    if (!($a['sosire'] < $c['plecare'] && $c['sosire'] < $a['plecare'])) {
                        continue;
                    }
                    if ($a['sursa'] === $c['sursa'] && in_array($a['sursa'], array('airbnb', 'booking'), true)) {
                        continue;
                    }
                    $keys = array($a['cheie'], $c['cheie']);
                    sort($keys);
                    $order = array_flip(array_keys(self::sources()));
                    $pair = array($a['sursa'], $c['sursa']);
                    usort($pair, function ($x, $y) use ($order) {
                        return $order[$x] - $order[$y]; // mereu în aceeași ordine: Site, Airbnb, Booking, Telefon
                    });
                    $double[] = array(
                        'cheie' => 'u|' . $unit . '|' . implode('|', $keys),
                        'unitate' => $unit,
                        'sosire' => max($a['sosire'], $c['sosire'], $today),
                        'plecare' => min($a['plecare'], $c['plecare']),
                        'surse' => $pair,
                        'chei' => $keys,
                    );
                }
            }
        }
        // Capacitatea, pe categorie și pe noapte (numai unde sunt rezervări de pe site fără unitate)
        $cap = self::capacity();
        $count = array();
        $limit = self::add_days($today, 400);
        foreach ($list as $b) {
            if ('site' !== $b['sursa'] || '' !== $b['unitate'] || 'rezervare' !== $b['tip'] || !isset($cap[$b['categorie']])) {
                continue;
            }
            for ($d = max($b['sosire'], $today); $d < $b['plecare'] && $d < $limit; $d = self::add_days($d, 1)) {
                $count[$b['categorie']][$d]['site'] = (isset($count[$b['categorie']][$d]['site']) ? $count[$b['categorie']][$d]['site'] : 0) + (int) $b['cantitate'];
            }
        }
        $capacity = array();
        foreach ($count as $cat => $nights) {
            foreach ($list as $b) {
                if ('rezervare' !== $b['tip'] || '' === $b['unitate'] || !isset(self::grid_units()[$b['unitate']]) || self::grid_units()[$b['unitate']]['categorie'] !== $cat) {
                    continue;
                }
                for ($d = max($b['sosire'], $today); $d < $b['plecare'] && $d < $limit; $d = self::add_days($d, 1)) {
                    if (isset($nights[$d])) {
                        $nights[$d]['u'][$b['unitate']] = true;
                    }
                }
            }
            ksort($nights);
            $run = null;
            foreach ($nights as $d => $x) {
                $total = $x['site'] + (isset($x['u']) ? count($x['u']) : 0);
                if ($total > $cap[$cat]) {
                    if ($run && $run['plecare'] === $d) {
                        $run['plecare'] = self::add_days($d, 1);
                        $run['max'] = max($run['max'], $total);
                        $run['nopti'][] = $d;
                    } else {
                        if ($run) {
                            $capacity[] = $run;
                        }
                        $run = array('categorie' => $cat, 'sosire' => $d, 'plecare' => self::add_days($d, 1), 'max' => $total, 'unitati' => $cap[$cat], 'nopti' => array($d));
                    }
                }
            }
            if ($run) {
                $capacity[] = $run;
            }
        }
        // De verificat (portocaliu): zile închise pe Booking, care nu sunt oglinda unei rezervări, peste o rezervare confirmată.
        $check = array();
        foreach ($list as $b) {
            if (!empty($b['suprapus']) && $b['plecare'] > $today) {
                $check[] = array('cheie' => 'o|' . $b['cheie'], 'unitate' => $b['unitate'], 'sursa' => $b['sursa'], 'sosire' => max($b['sosire'], $today), 'plecare' => $b['plecare'], 'link' => 0 === strpos($b['cheie'], 'ical-') ? 'x-' . substr($b['cheie'], 5) : '');
            }
        }
        return array('dublu' => $double, 'capacitate' => $capacity, 'verifica' => $check);
    }

    /** „Bungalow 1, 6–9 iun (Booking)” */
    public static function check_text($c) {
        return self::unit_label($c['unitate']) . ', ' . self::range_text($c['sosire'], $c['plecare']) . ' (' . GI_Ical::channel_label($c['sursa']) . ')';
    }

    /** Textul unei rezervări duble, fără nume: „Bungalow 2, 12–14 iun: Airbnb și Telefon”. */
    public static function conflict_text($c) {
        $src = self::sources();
        $names = array_map(function ($s) use ($src) {
            return isset($src[$s]) ? $src[$s] : $s;
        }, $c['surse']);
        $names = $names[0] === $names[1] ? array($names[0] . ' (de două ori)') : $names;
        return self::unit_label($c['unitate']) . ', ' . self::range_text($c['sosire'], $c['plecare']) . ': ' . implode(' și ', $names);
    }

    public static function capacity_text($c) {
        $cats = self::categories();
        return $cats[$c['categorie']] . ', ' . self::range_text($c['sosire'], $c['plecare']) . ': ' . (int) $c['max'] . ' rezervări pentru ' . (int) $c['unitati'] . ' unități';
    }

    /**
     * Calculează rezervările duble din toate sursele și trimite un email pentru cele apărute de la ultima verificare. La prima verificare
     * nu se trimite nimic (cele existente se văd în panou).
     */
    public static function check_conflicts($notify) {
        if (!self::exists() || !self::index_ready()) {
            return; // fără lista comenzilor de pe site, rezervările duble „noi” ar fi greșite (și ar pleca toate odată, după refacerea ei)
        }
        $today = self::today();
        $c = self::conflicts(self::bookings($today, self::add_days($today, 400), false));
        self::$page_conflicts = $c;
        $keys = array();
        $texts = array();
        foreach ($c['dublu'] as $x) {
            $keys[] = $x['cheie'];
            $texts[$x['cheie']] = 'Rezervare dublă: ' . self::conflict_text($x);
        }
        foreach ($c['capacitate'] as $x) {
            foreach ($x['nopti'] as $night) {
                $k = 'c|' . $x['categorie'] . '|' . $night;
                $keys[] = $k;
                $texts[$k] = 'Prea multe rezervări: ' . self::capacity_text($x);
            }
        }
        // Ce știm deja: cheie => ultima oră la care s-a văzut. O rezervare dublă care dispare o clipă (de ex. un calendar citit gol o dată) și
        // revine în 24 de ore NU se anunță a doua oară. (Înainte: listă simplă de chei; o citim și pe aceea.)
        $known = get_option(self::KNOWN_CONFLICTS, null);
        $seen = array();
        if (is_array($known)) {
            foreach ($known as $k => $v) {
                if (is_int($k)) {
                    $seen[(string) $v] = time(); // formatul vechi (listă)
                } else {
                    $seen[(string) $k] = (int) $v;
                }
            }
        }
        if ($notify && is_array($known)) {
            $new = array_unique(array_values(array_intersect_key($texts, array_flip(array_diff($keys, array_keys($seen))))));
            if ($new) {
                $subject = 1 === count($new) ? 'Atenție, ' . lcfirst($new[0]) : 'Atenție: ' . count($new) . ' rezervări duble sau prea multe rezervări';
                $body = implode("\n", $new) . "\n\n"
                    . 'Aceeași unitate pare rezervată de două ori în aceleași nopți. Verifică în Zona echipei → Rezervări: ' . GI_Zona::url('rezervari') . "\n"
                    . 'Emailurile acestea se opresc din Zona echipei → Rezervări → Setări.';
                GI_Ical::mail($subject, $body);
            }
        }
        $now = time();
        foreach ($keys as $k) {
            $seen[(string) $k] = $now;
        }
        foreach ($seen as $k => $ts) {
            if ($now - (int) $ts > DAY_IN_SECONDS) {
                unset($seen[$k]);
            }
        }
        update_option(self::KNOWN_CONFLICTS, array_slice($seen, 0, 1000, true), false);
    }

    /**
     * După o citire a calendarelor: dintre rândurile noi (încă nevăzute), cele care sunt doar oglinda unei rezervări pe care o avem deja
     * (zile închise de 5starDesk pentru o rezervare din altă sursă) se marchează văzute, fără „Nou” și fără email. La fel orice închidere
     * nevăzută care între timp a devenit oglindă (rezervarea a venit după ea). Zilele închise noi pe Booking se anunță abia după HOLD
     * secunde (vezi HELD), numai dacă nici atunci nu sunt oglinda unei rezervări. Întoarce rândurile de anunțat.
     *
     * @param int[] $ids rândurile noi din gi_rez_ical
     * @return array<int,array<string,string>>
     */
    public static function settle_new($ids) {
        global $wpdb;
        if (!self::exists() || !self::index_ready()) {
            return array(); // fără lista comenzilor de pe site nu se știe ce e oglindă: nu se anunță nimic acum
        }
        $table = self::table_ical();
        $now_ts = time();
        $held = get_option(self::HELD, array());
        $held = is_array($held) ? array_map('intval', $held) : array();
        $held_before = $held;
        $unseen = (array) $wpdb->get_results($wpdb->prepare("SELECT id, sursa, unitate, sosire, plecare, clasa FROM {$table} WHERE vazut IS NULL AND activ = 1 AND plecare > %s", self::today())); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $held_rows = array();
        if ($held) {
            $in = implode(',', array_map('intval', array_keys($held)));
            $held_rows = (array) $wpdb->get_results("SELECT id, sursa, unitate, sosire, plecare, clasa, activ, vazut, modificat, tip_echipa FROM {$table} WHERE id IN ({$in})"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
        $out = array();
        if ($unseen || $held_rows) {
            $lo = '9999-12-31';
            $hi = '0000-01-01';
            foreach (array_merge($unseen, $held_rows) as $r) {
                $lo = min($lo, (string) $r->sosire);
                $hi = max($hi, (string) $r->plecare);
            }
            $mirror = array();
            foreach (self::bookings($lo, $hi, false) as $b) {
                if (($b['oglinda'] || $b['oglinda_posibila']) && in_array($b['sursa'], array('airbnb', 'booking'), true)) {
                    $mirror[(int) $b['id']] = true;
                }
            }
            $ids = array_flip(array_map('intval', (array) $ids));
            $now = current_time('mysql', true);
            $mail = function ($r) {
                return array('sursa' => (string) $r->sursa, 'unitate' => (string) $r->unitate, 'sosire' => (string) $r->sosire, 'plecare' => (string) $r->plecare, 'clasa' => (string) $r->clasa);
            };
            foreach ($unseen as $r) {
                $id = (int) $r->id;
                if (isset($mirror[$id])) {
                    $wpdb->update($table, array('vazut' => $now), array('id' => $id), array('%s'), array('%d'));
                    unset($held[$id]);
                } elseif (isset($ids[$id])) {
                    if ('booking' === $r->sursa && 'ocupat' === $r->clasa) {
                        $held[$id] = $now_ts; // emailul, peste HOLD secunde, dacă nu se dovedește oglinda unei rezervări
                    } else {
                        $out[] = $mail($r);
                    }
                }
            }
            $today = self::today();
            foreach ($held_rows as $r) {
                $id = (int) $r->id;
                if (!isset($held[$id]) || !isset($held_before[$id])) {
                    continue; // tocmai scos (oglindă) sau tocmai pus
                }
                if (!(int) $r->activ || (string) $r->plecare <= $today || isset($mirror[$id]) || null !== $r->vazut || null !== $r->modificat || '' !== (string) $r->tip_echipa) {
                    unset($held[$id]); // a dispărut din calendar, s-a terminat, e oglinda unei rezervări sau echipa a văzut-o / completat-o: fără email
                } elseif ($now_ts - $held[$id] >= self::HOLD) {
                    $out[] = $mail($r);
                    unset($held[$id]);
                }
            }
        }
        $found = array();
        foreach ($held_rows as $r) {
            $found[(int) $r->id] = true;
        }
        foreach (array_keys($held_before) as $id) {
            if (!isset($found[$id])) {
                unset($held[$id]); // rândul nu mai există
            }
        }
        if ($held !== $held_before) {
            update_option(self::HELD, $held, false);
        }
        return $out;
    }

    /** Ce mai ocupă unitatea în zilele date (pentru avertismentul de la salvarea unei rezervări la telefon). */
    private static function overlaps_for($unit, $from, $to, $except_key) {
        if (!isset(self::grid_units()[$unit])) {
            return array();
        }
        $src = self::sources();
        $out = array();
        foreach (self::bookings($from, $to, false) as $b) {
            if ($b['unitate'] !== $unit || $b['cheie'] === $except_key) {
                continue;
            }
            $what = 'rezervare' === $b['tip'] ? 'rezervată' : ('blocare' === $b['tip'] ? 'blocată' : 'ocupată');
            $out[] = self::unit_label($unit) . ' e deja ' . $what . ' ' . self::range_text($b['sosire'], $b['plecare']) . ' (' . $src[$b['sursa']] . ').';
        }
        return array_values(array_unique($out));
    }

    /* ---------- Formulare (POST) ---------- */

    public static function handle_post($id, $action) {
        if ('improspateaza' === $action) {
            self::post_refresh_ajax();
        } elseif ('actualizeaza' === $action) {
            self::post_refresh();
        } elseif ('salveaza' === $action) {
            self::post_save($id);
        } elseif ('anuleaza' === $action) {
            self::post_cancel($id);
        } elseif ('sterge' === $action) {
            self::post_delete($id);
        } elseif ('nota' === $action) {
            self::post_note($id);
        } elseif ('vazut' === $action) {
            self::post_seen();
        } elseif ('setari' === $action) {
            self::post_settings();
        }
    }

    /**
     * Amprenta datelor din panou (rezervări la telefon, calendare, comenzi de pe site): se schimbă numai când se schimbă ceva de arătat.
     * Pagina deschisă o întreabă din când în când (numai citire din baza de date) și se reîncarcă dacă s-a schimbat.
     */
    public static function version() {
        global $wpdb;
        $parts = array((string) get_option(self::SITE_VER, ''), (array) get_option(self::SITE_QUEUE, array()));
        if (self::exists()) {
            $tel = self::table_tel();
            $ical = self::table_ical();
            $previous = $wpdb->suppress_errors(true);
            $parts[] = $wpdb->get_row("SELECT COUNT(*), MAX(creat), MAX(modificat), MAX(anulat) FROM {$tel}", ARRAY_N); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $parts[] = $wpdb->get_row("SELECT COUNT(*), MAX(gasit), MAX(actualizat), MAX(modificat), SUM(CASE WHEN vazut IS NULL THEN 1 ELSE 0 END) FROM {$ical}", ARRAY_N); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $wpdb->suppress_errors($previous);
        }
        $feeds = array();
        foreach (GI_Ical::feeds() as $f) {
            $feeds[] = $f['canal'] . ':' . $f['unitate'];
        }
        $parts[] = $feeds;
        return substr(md5(wp_json_encode($parts)), 0, 12);
    }

    /** Răspunsul la întrebarea paginii deschise („s-a schimbat ceva?”): numai citire, pentru oricine vede grila. */
    public static function version_json() {
        if (!self::can_grid()) {
            wp_send_json(array('ok' => false), 403);
        }
        wp_send_json(array('ok' => true, 'versiune' => self::version()));
    }

    /**
     * Recitirea la deschiderea panoului (o singură cerere din browser, numai pentru cine vede rezervările întregi): numai calendarele citite
     * mai demult de 5 minute, în cel mult ~10 secunde. Pe o copie de test nu se citește nimic. Răspunde cu JSON: s-a schimbat ceva?
     */
    private static function post_refresh_ajax() {
        $nonce = sanitize_text_field((string) GI_Zona::posted('_gi_nonce'));
        if (!wp_verify_nonce($nonce, 'gi_zona_rezervari_improspateaza') || !self::can_full()) {
            wp_send_json(array('ok' => false), 403);
        }
        $r = GI_Ical::refresh(GI_Ical::FRESH, 10, false);
        wp_send_json(array('ok' => true, 'schimbat' => (bool) $r['schimbat'], 'citite' => (int) $r['citite'], 'erori' => (int) $r['erori'], 'ocupat' => (bool) $r['ocupat'], 'versiune' => self::version()));
    }

    /** „Actualizează acum” se vede: cine vede rezervările întregi, pe site-ul principal; pe o copie de test, numai administratorul. */
    private static function can_refresh() {
        return self::can_full() && GI_Ical::feeds() && (GI_Ical::is_primary() || self::can_settings());
    }

    private static function back_to_view() {
        $view = sanitize_key((string) GI_Zona::posted('vedere'));
        $args = in_array($view, array('azi', 'acum', 'zile', 'ocupare'), true) ? array('vedere' => $view) : array();
        $days = absint(GI_Zona::posted('zile'));
        if (30 === $days) {
            $args['zile'] = 30;
        }
        wp_safe_redirect(add_query_arg($args, GI_Zona::url('rezervari')));
        exit;
    }

    private static function post_refresh() {
        GI_Zona::check('rezervari_actualizeaza', 'rezervari');
        if (!self::can_full()) {
            GI_Zona::deny('rezervari');
        }
        if (!GI_Ical::feeds()) {
            GI_Zona::flash(array('errors' => array('Calendarele Airbnb și Booking nu sunt legate încă.' . (self::can_settings() ? ' Le pui din „Setări”.' : ''))));
            self::back_to_view();
        }
        if (!self::can_refresh()) {
            GI_Zona::flash(array('errors' => array('Pe copia de test calendarele le citește numai administratorul.')));
            self::back_to_view();
        }
        $last = (int) get_option(GI_Ical::MANUAL, 0);
        $wait = GI_Ical::MANUAL_GAP - (time() - $last);
        if ($wait > 0) {
            GI_Zona::flash(array('ok' => 'Calendarele au fost cerute acum ' . (int) (time() - $last) . ' secunde. Poți cere din nou peste ' . (int) $wait . ' secunde (Airbnb și Booking nu răspund mai repede la cereri dese).'));
            self::back_to_view();
        }
        update_option(GI_Ical::MANUAL, time(), false);
        $r = GI_Ical::refresh(GI_Ical::MANUAL_GAP, 10, true);
        $later = $r['amanate'] ? ' ' . (int) $r['amanate'] . (1 === (int) $r['amanate'] ? ' calendar e' : ' calendare sunt') . ' în pauză după erori (reîncerc la ' . wp_date('H:i', $r['pauza']) . ').' : '';
        if ($r['ocupat']) {
            GI_Zona::flash(array('ok' => 'Calendarele se citesc chiar acum (le-a cerut altcineva sau programarea). Reîncarcă pagina peste câteva secunde.'));
        } elseif ($r['erori']) {
            GI_Zona::flash(array('errors' => array('Am citit ' . (int) $r['citite'] . ' calendare; ' . (int) $r['erori'] . ' nu s-au putut citi (vezi mai jos).' . $later)));
        } else {
            GI_Zona::flash(array('ok' => ($r['citite'] ? 'Am citit din nou calendarele Airbnb și Booking.' : 'Calendarele erau citite chiar acum. Totul e la zi.') . $later));
        }
        self::back_to_view();
    }

    private static function clean_phone($v) {
        return trim(preg_replace('/\s+/', ' ', sanitize_text_field((string) $v)));
    }

    private static function valid_phone($v) {
        return '' === $v || 1 === preg_match('/^[0-9 +().\/-]{6,25}$/', $v);
    }

    /** Dată din formular: Y-m-d (câmpul de dată al telefonului) sau zz.ll.aaaa. */
    private static function posted_date($key) {
        $v = trim((string) GI_Zona::posted($key));
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? GI_Rezervari::parse_date($v) : GI_Rezervari::parse_date($v);
    }

    private static function phone_get($id) {
        global $wpdb;
        if ($id < 1 || !self::exists()) {
            return null;
        }
        $table = self::table_tel();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    private static function ical_get($key) {
        global $wpdb;
        if (!preg_match('/^[a-f0-9]{32}$/', (string) $key) || !self::exists()) {
            return null;
        }
        $table = self::table_ical();
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE cheie = %s", $key)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    private static function post_save($id) {
        GI_Zona::check('rezervari_salveaza', 'rezervari', $id);
        if (!self::can_full()) {
            GI_Zona::deny('rezervari');
        }
        $existing = null;
        if ('nou' !== $id) {
            $existing = ctype_digit((string) $id) ? self::phone_get((int) $id) : null;
            if (!$existing || (int) $existing->anulata) {
                GI_Zona::flash(array('errors' => array('Rezervarea nu există sau a fost anulată.')));
                GI_Zona::go('rezervari');
            }
        }
        if (!self::exists()) {
            GI_Zona::flash(array('errors' => array('Tabelul rezervărilor lipsește, deci nu se poate salva. Spune-i persoanei care întreține site-ul (probabil contul de bază de date nu are drept să creeze tabele).')));
            GI_Zona::go('rezervari');
        }
        $in = array(
            'unitate' => sanitize_key((string) GI_Zona::posted('unitate')),
            'sosire' => self::posted_date('sosire'),
            'plecare' => self::posted_date('plecare'),
            'nume' => trim(sanitize_text_field((string) GI_Zona::posted('nume'))),
            'telefon' => self::clean_phone(GI_Zona::posted('telefon')),
            'persoane' => trim((string) GI_Zona::posted('persoane')),
            'stare' => sanitize_key((string) GI_Zona::posted('stare')),
            'suma' => trim(sanitize_text_field((string) GI_Zona::posted('suma'))),
            'nota' => trim(sanitize_textarea_field((string) GI_Zona::posted('nota'))),
        );
        $errors = array();
        if (!isset(self::phone_units()[$in['unitate']])) {
            $errors[] = 'Alege unitatea.';
        }
        if ('' === $in['sosire'] || '' === $in['plecare']) {
            $errors[] = 'Scrie data sosirii și data plecării.';
        } elseif ($in['plecare'] <= $in['sosire']) {
            $errors[] = 'Plecarea trebuie să fie după sosire (cel puțin o noapte).';
        } elseif (self::nights($in['sosire'], $in['plecare']) > 120) {
            $errors[] = 'O rezervare poate avea cel mult 120 de nopți. Verifică datele.';
        } elseif ($in['sosire'] > self::add_days(self::today(), 800) || $in['sosire'] < self::add_days(self::today(), -400)) {
            $errors[] = 'Data sosirii pare greșită (prea departe în viitor sau în trecut).';
        }
        if (mb_strlen($in['nume']) < 2 || mb_strlen($in['nume']) > 120) {
            $errors[] = 'Scrie numele clientului.';
        }
        if (!self::valid_phone($in['telefon'])) {
            $errors[] = 'Telefonul poate avea numai cifre, spații, + și -.';
        }
        $persons = ctype_digit($in['persoane']) ? (int) $in['persoane'] : 0;
        if ($persons < 1 || $persons > 60) {
            $errors[] = 'Scrie câte persoane vin (cel puțin una).';
        }
        if (!isset(self::phone_states()[$in['stare']])) {
            $errors[] = 'Alege starea plății.';
        }
        $amount = null;
        if (self::can_money() && '' !== $in['suma']) {
            $num = str_replace(array(' ', 'lei', 'LEI', 'RON'), '', $in['suma']);
            $num = str_replace(',', '.', str_replace('.', '', preg_replace('/\.(\d{1,2})$/', ',$1', $num)));
            if (!is_numeric($num) || (float) $num < 0 || (float) $num > 1000000) {
                $errors[] = 'Suma nu e bună: scrie numai cifre (ex. 450 sau 450,50).';
            } else {
                $amount = round((float) $num, 2);
            }
        }
        if (mb_strlen($in['nota']) > 500) {
            $errors[] = 'Nota poate avea cel mult 500 de caractere.';
        }
        if ($errors) {
            self::$sticky = $in;
            GI_Zona::inline(array('errors' => $errors));
            return;
        }
        global $wpdb;
        $table = self::table_tel();
        $now = current_time('mysql', true);
        $data = array('unitate' => $in['unitate'], 'sosire' => $in['sosire'], 'plecare' => $in['plecare'], 'nume' => $in['nume'], 'telefon' => $in['telefon'], 'persoane' => $persons, 'stare' => $in['stare'], 'nota' => $in['nota']);
        $formats = array('%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s');
        if (self::can_money()) {
            $data['suma'] = $amount; // numai administratorul schimbă suma; la ceilalți rămâne cea salvată
            $formats[] = null === $amount ? '%s' : '%f';
        }
        if ($existing) {
            $data['modificat'] = $now;
            $data['modificat_de'] = get_current_user_id();
            $formats[] = '%s';
            $formats[] = '%d';
            $done = false !== $wpdb->update($table, $data, array('id' => (int) $existing->id), $formats, array('%d'));
            $new_id = (int) $existing->id;
        } else {
            $data['creat'] = $now;
            $data['creat_de'] = get_current_user_id();
            $formats[] = '%s';
            $formats[] = '%d';
            $done = (bool) $wpdb->insert($table, $data, $formats);
            $new_id = (int) $wpdb->insert_id;
        }
        if (!$done || !$new_id) {
            self::$sticky = $in;
            GI_Zona::inline(array('errors' => array('Nu s-a putut salva. Încearcă din nou; dacă se repetă, spune-i persoanei care întreține site-ul.')));
            return;
        }
        if (class_exists('GI_Istoric')) {
            GI_Istoric::log($existing ? 'rezervare_modificata' : 'rezervare_creata', 'T-' . $new_id, array('unitate' => self::unit_label($in['unitate']), 'interval' => self::range_text($in['sosire'], $in['plecare']), 'stare' => self::pay_labels()[$in['stare']]));
        }
        $warn = self::overlaps_for($in['unitate'], $in['sosire'], $in['plecare'], 'tel-' . $new_id);
        self::check_conflicts(true);
        $ok = ($existing ? 'Am salvat rezervarea.' : 'Am adăugat rezervarea.') . ' Nu uita: închide aceleași zile și în 5starDesk (pentru Airbnb și Booking) și pe site, în modulul de rezervări. Rezervarea de aici nu le închide singură.';
        GI_Zona::flash(array('ok' => $ok, 'errors' => $warn ? array_merge(array('Atenție, verifică înainte să confirmi clientului:'), $warn) : array()));
        GI_Zona::go('rezervari', (string) $new_id);
    }

    private static function post_cancel($id) {
        GI_Zona::check('rezervari_anuleaza', 'rezervari', $id, '_gi_nonce_anuleaza');
        if (!self::can_full()) {
            GI_Zona::deny('rezervari');
        }
        $row = ctype_digit((string) $id) ? self::phone_get((int) $id) : null;
        if (!$row || (int) $row->anulata) {
            GI_Zona::flash(array('errors' => array('Rezervarea nu există sau a fost deja anulată.')));
            GI_Zona::go('rezervari');
        }
        global $wpdb;
        $wpdb->update(self::table_tel(), array('anulata' => 1, 'anulat' => current_time('mysql', true), 'anulat_de' => get_current_user_id()), array('id' => (int) $row->id), array('%d', '%s', '%d'), array('%d'));
        if (class_exists('GI_Istoric')) {
            GI_Istoric::log('rezervare_anulata', 'T-' . (int) $row->id, array('unitate' => self::unit_label((string) $row->unitate), 'interval' => self::range_text((string) $row->sosire, (string) $row->plecare)));
        }
        self::check_conflicts(true);
        GI_Zona::flash(array('ok' => 'Rezervarea a fost anulată. Dacă ai închis zilele în 5starDesk sau pe site, deschide-le la loc.'));
        GI_Zona::go('rezervari');
    }

    /** Ștergerea de tot a unei rezervări la telefon (numai administratorul): rămâne doar în Istoric, fără date personale. */
    private static function post_delete($id) {
        GI_Zona::check('rezervari_sterge', 'rezervari', $id, '_gi_nonce_sterge');
        if (!self::can_delete()) {
            GI_Zona::deny('rezervari');
        }
        $row = ctype_digit((string) $id) ? self::phone_get((int) $id) : null;
        if (!$row) {
            GI_Zona::flash(array('errors' => array('Rezervarea nu există (poate a fost deja ștearsă).')));
            GI_Zona::go('rezervari');
        }
        global $wpdb;
        $wpdb->delete(self::table_tel(), array('id' => (int) $row->id), array('%d'));
        if (class_exists('GI_Istoric')) {
            GI_Istoric::log('rezervare_stearsa', 'T-' . (int) $row->id, array('unitate' => self::unit_label((string) $row->unitate), 'interval' => self::range_text((string) $row->sosire, (string) $row->plecare)));
        }
        self::check_conflicts(true);
        GI_Zona::flash(array('ok' => 'Rezervarea a fost ștearsă de tot, cu numele și telefonul clientului.' . ((int) $row->anulata ? '' : ' Dacă ai închis zilele în 5starDesk sau pe site, deschide-le la loc.')));
        GI_Zona::go('rezervari');
    }

    private static function post_note($id) {
        $key = 0 === strpos((string) $id, 'x-') ? substr((string) $id, 2) : '';
        GI_Zona::check('rezervari_nota', 'rezervari', $id);
        if (!self::can_full()) {
            GI_Zona::deny('rezervari');
        }
        $row = self::ical_get($key);
        if (!$row) {
            GI_Zona::flash(array('errors' => array('Rezervarea nu mai e în calendar (poate a fost anulată pe Airbnb sau Booking).')));
            GI_Zona::go('rezervari');
        }
        $in = array(
            'tip_echipa' => sanitize_key((string) GI_Zona::posted('tip_echipa')),
            'nume' => trim(sanitize_text_field((string) GI_Zona::posted('nume'))),
            'telefon' => self::clean_phone(GI_Zona::posted('telefon')),
            'persoane' => trim((string) GI_Zona::posted('persoane')),
            'nota' => trim(sanitize_textarea_field((string) GI_Zona::posted('nota'))),
        );
        $errors = array();
        if (!in_array($in['tip_echipa'], array('', 'rezervare', 'blocare'), true)) {
            $errors[] = 'Alege ce este.';
        }
        if (mb_strlen($in['nume']) > 120) {
            $errors[] = 'Numele e prea lung.';
        }
        if (!self::valid_phone($in['telefon'])) {
            $errors[] = 'Telefonul poate avea numai cifre, spații, + și -.';
        }
        $persons = '' === $in['persoane'] ? 0 : (ctype_digit($in['persoane']) ? (int) $in['persoane'] : -1);
        if ($persons < 0 || $persons > 60) {
            $errors[] = 'Numărul de persoane nu e bun.';
        }
        if (mb_strlen($in['nota']) > 500) {
            $errors[] = 'Nota poate avea cel mult 500 de caractere.';
        }
        if ($errors) {
            self::$sticky = $in;
            GI_Zona::inline(array('errors' => $errors));
            return;
        }
        global $wpdb;
        $now = current_time('mysql', true);
        $wpdb->update(self::table_ical(), array('tip_echipa' => $in['tip_echipa'], 'nume' => $in['nume'], 'telefon' => $in['telefon'], 'persoane' => $persons, 'nota' => $in['nota'], 'modificat' => $now, 'modificat_de' => get_current_user_id(), 'vazut' => null === $row->vazut ? $now : $row->vazut), array('id' => (int) $row->id), array('%s', '%s', '%s', '%d', '%s', '%s', '%d', '%s'), array('%d'));
        if (class_exists('GI_Istoric')) {
            GI_Istoric::log('rezervare_nota', GI_Ical::channel_label((string) $row->sursa), array('unitate' => self::unit_label((string) $row->unitate), 'interval' => self::range_text((string) $row->sosire, (string) $row->plecare), 'tip' => $in['tip_echipa']));
        }
        self::check_conflicts(true);
        GI_Zona::flash(array('ok' => 'Salvat.'));
        GI_Zona::go('rezervari', 'x-' . $key);
    }

    private static function post_seen() {
        GI_Zona::check('rezervari_vazut', 'rezervari');
        if (!self::can_full()) {
            GI_Zona::deny('rezervari');
        }
        global $wpdb;
        $table = self::table_ical();
        $wpdb->query($wpdb->prepare("UPDATE {$table} SET vazut = %s, vazut_de = %d WHERE vazut IS NULL", current_time('mysql', true), get_current_user_id())); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        GI_Zona::flash(array('ok' => 'Gata, rezervările noi sunt marcate ca văzute.'));
        self::back_to_view();
    }

    private static function post_settings() {
        GI_Zona::check('rezervari_setari', 'rezervari', 'setari');
        if (!self::can_settings()) {
            GI_Zona::deny('rezervari');
        }
        $urls = isset($_POST['url']) && is_array($_POST['url']) ? wp_unslash($_POST['url']) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $remove = isset($_POST['scoate']) && is_array($_POST['scoate']) ? wp_unslash($_POST['scoate']) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $r = GI_Ical::save_settings($urls, $remove, (string) GI_Zona::posted('email'), '1' === (string) GI_Zona::posted('emailuri'));
        $keep = trim((string) GI_Zona::posted('pastrare'));
        if ('' !== $keep) {
            if (!ctype_digit($keep) || (int) $keep < 1 || (int) $keep > 1095) {
                $r['errors'][] = 'Numărul de zile pentru datele clienților trebuie să fie între 1 și 1095. Am păstrat ' . self::keep_days() . '.';
            } elseif ((int) $keep !== self::keep_days()) {
                update_option(self::KEEP, (int) $keep, false);
                $r['changes'][] = 'datele clienților se șterg după ' . (int) $keep . ' zile';
                self::purge_personal();
            }
        }
        if ($r['changes'] && class_exists('GI_Istoric')) {
            GI_Istoric::log('rezervare_setari', 'calendare', array('schimbari' => $r['changes']));
        }
        $ok = $r['changes'] ? 'Am salvat setările.' : 'Nu s-a schimbat nimic.';
        if (GI_Ical::feeds()) {
            // Linkurile noi sau schimbate se citesc acum; celelalte, numai dacă n-au fost citite în ultimul minut.
            $read = GI_Ical::refresh(GI_Ical::MANUAL_GAP, 10, true);
            $ok .= ' Am citit ' . (int) $read['citite'] . ' calendare' . ($read['erori'] ? '; ' . (int) $read['erori'] . ' nu s-au putut citi (vezi mai jos).' : '.')
                . ($read['amanate'] ? ' ' . (int) $read['amanate'] . ' în pauză după erori (reîncerc la ' . wp_date('H:i', $read['pauza']) . ').' : '');
        }
        GI_Zona::flash(array('ok' => $ok, 'errors' => array_merge($r['errors'], $r['warnings'])));
        GI_Zona::go('rezervari', 'setari');
    }

    /* ---------- Afișare ---------- */

    public static function view($id) {
        $sub = self::can_full() && ('nou' === $id || 'setari' === $id || ctype_digit((string) $id) || 0 === strpos((string) $id, 'x-'));
        if ($sub) {
            GI_Zona::back_link('rezervari', 'Rezervări');
        } else {
            GI_Zona::back_link();
        }
        if (!self::can_grid()) {
            echo '<div class="gi-zona-card"><p>Contul tău nu are acces la rezervări.</p></div>';
            return;
        }
        if (!self::exists()) {
            echo '<div class="gi-zona-notice gi-zona-err" role="alert">Tabelele rezervărilor lipsesc, deci rezervările la telefon și calendarele Airbnb/Booking nu se pot păstra. Spune-i persoanei care întreține site-ul (probabil contul de bază de date nu are drept să creeze tabele).</div>';
        }
        if (!self::can_full()) {
            // Vânzări: numai grila (liber / ocupat), fără nume, telefoane sau note, oricare ar fi adresa cerută.
            self::view_top('ocupare', false);
            self::view_grid(false);
            return;
        }
        if ('nou' === $id || ctype_digit((string) $id)) {
            self::view_form($id);
            return;
        }
        if (0 === strpos((string) $id, 'x-')) {
            self::view_note(substr((string) $id, 2));
            return;
        }
        if ('setari' === $id) {
            self::view_settings();
            return;
        }
        $view = isset($_GET['vedere']) ? sanitize_key(wp_unslash($_GET['vedere'])) : 'azi'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $view = in_array($view, array('azi', 'acum', 'zile', 'ocupare'), true) ? $view : 'azi';
        self::view_top($view, true);
        if ('ocupare' === $view) {
            self::view_grid(true);
        } else {
            self::view_lists($view);
        }
        if (self::can_settings()) {
            echo '<p class="gi-zona-foot"><a class="gi-text-link" href="' . esc_url(GI_Zona::url('rezervari', 'setari')) . '">Setări: calendare (Airbnb, Booking), emailuri, păstrarea datelor</a></p>';
        }
    }

    private static function days_param() {
        $d = isset($_GET['zile']) ? absint(wp_unslash($_GET['zile'])) : 14; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return 30 === $d ? 30 : 14;
    }

    /** Rezervările duble și capacitatea (următoarele 400 de zile), calculate o singură dată pe pagină. */
    private static function page_conflicts() {
        if (null === self::$page_conflicts) {
            $today = self::today();
            self::$page_conflicts = self::conflicts(self::bookings($today, self::add_days($today, 400), false));
        }
        return self::$page_conflicts;
    }

    /** Sus, pe fiecare ecran: rezervările duble (roșu), de verificat (portocaliu), meniul, butoanele, citirea calendarelor, rezervările noi. */
    private static function view_top($view, $full) {
        $c = self::page_conflicts();
        if ($c['dublu'] || $c['capacitate']) {
            echo '<div class="gi-zona-notice gi-zona-err gi-rz-alarma" role="alert">';
            if ($c['dublu']) {
                echo '<p><strong>' . (1 === count($c['dublu']) ? 'Rezervare dublă' : count($c['dublu']) . ' rezervări duble') . '</strong>: aceeași unitate e rezervată de două ori în aceleași nopți. Verifică și rezolvă cât mai repede.</p><ul>';
                foreach ($c['dublu'] as $x) {
                    echo '<li>' . esc_html(self::conflict_text($x)) . '</li>';
                }
                echo '</ul>';
            }
            if ($c['capacitate']) {
                echo '<p><strong>Prea multe rezervări</strong> pentru câte unități sunt (unele rezervări de pe site nu spun unitatea):</p><ul>';
                foreach ($c['capacitate'] as $x) {
                    echo '<li>' . esc_html(self::capacity_text($x)) . '</li>';
                }
                echo '</ul>';
            }
            echo '</div>';
        }
        if (!empty($c['verifica'])) {
            echo '<div class="gi-zona-notice gi-rz-verifica" role="status"><p><strong>Verifică: zile ocupate pe Booking peste o rezervare confirmată</strong>. Pot fi doar zilele închise pentru ea sau o rezervare în plus pe Booking.' . ($full ? ' Deschide-le și alege ce sunt.' : '') . '</p><ul>';
            foreach ($c['verifica'] as $x) {
                $label = self::check_text($x);
                echo '<li>' . ($full && '' !== $x['link'] ? '<a href="' . esc_url(GI_Zona::url('rezervari', $x['link'])) . '">' . esc_html($label) . '</a>' : esc_html($label)) . '</li>';
            }
            echo '</ul></div>';
        }
        $base = GI_Zona::url('rezervari');
        if ($full) {
            $tabs = array('azi' => 'Astăzi', 'acum' => 'Acum în Grădină', 'zile' => 'Următoarele 14 zile', 'ocupare' => 'Ocupare');
            echo '<nav class="gi-rz-tabs" aria-label="Rezervări">';
            foreach ($tabs as $k => $label) {
                $url = 'azi' === $k ? $base : add_query_arg('vedere', $k, $base);
                echo '<a href="' . esc_url($url) . '"' . ($k === $view ? ' class="is-active" aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
            }
            echo '</nav>';
            // Butoanele, numai pentru cine vede rezervările întregi (Vânzări doar se uită la grilă).
            echo '<div class="gi-rz-bara">';
            echo '<a class="button button-primary" href="' . esc_url(GI_Zona::url('rezervari', 'nou')) . '">+ Rezervare la telefon</a>';
            if (self::can_refresh()) {
                echo '<form method="post" action="' . esc_url($base) . '" class="gi-rz-inline" data-gi-o-data><input type="hidden" name="gi_actiune" value="actualizeaza"><input type="hidden" name="vedere" value="' . esc_attr($view) . '"><input type="hidden" name="zile" value="' . esc_attr((string) self::days_param()) . '">'
                    . GI_Zona::nonce_field('rezervari_actualizeaza') . '<button type="submit" class="button button-outline">Actualizează acum</button></form>';
            }
            echo '</div>';
        }
        self::view_sources($full);
        if ($full) {
            self::view_new();
        }
    }

    /** „Airbnb: citit acum 3 min · Booking: …”, calendarele care nu s-au putut citi și datele pentru reîncărcarea paginii. */
    private static function view_sources($full) {
        $status = GI_Ical::status();
        $parts = array();
        $errors = array();
        foreach (GI_Ical::channels() as $ch => $label) {
            $s = $status[$ch];
            if (!$s['n']) {
                $parts[] = $label . ': nelegat încă';
                continue;
            }
            if ($s['ok']) {
                $parts[] = $label . ': citit ' . self::ago($s['ok']) . ($s['niciodata'] ? ' (unele calendare încă necitite)' : '');
            } else {
                $parts[] = $label . ': ' . ($s['niciodata'] ? 'necitit încă' : 'nu s-a putut citi');
            }
            foreach ($s['erori'] as $e) {
                $errors[] = 'Nu s-a putut citi calendarul ' . $label . ' pentru ' . $e['unitate'] . ' (' . $e['text'] . '). Ultima citire reușită: ' . ($e['ok'] ? wp_date('d.m.Y, H:i', $e['ok']) : 'niciodată') . '.'
                    . ($e['pauza'] ? ' Reîncerc la ' . wp_date('H:i', $e['pauza']) . '.' : '');
            }
        }
        $primary = GI_Ical::is_primary();
        if (GI_Ical::feeds() && !$primary) {
            $main = GI_Ical::main_host();
            echo '<div class="gi-zona-notice gi-rz-copie" role="status"><p><strong>Copie de test: calendarele nu se citesc automat</strong> și nu pleacă emailuri'
                . ('' !== $main ? ' (site-ul principal e ' . esc_html($main) . ')' : '') . '.'
                . (self::can_settings() ? ' Le poți citi tu, cu „Actualizează acum”.' : '') . '</p></div>';
        }
        if (self::$index_missing) {
            echo '<div class="gi-zona-notice" role="status"><p>Comenzile de pe site se citesc acum, în fundal (prima dată durează câteva minute). Pagina se reîncarcă singură când sunt gata.</p></div>';
        }
        $late = self::can_settings() ? self::cron_late_minutes() : 0;
        if ($late) {
            echo '<div class="gi-zona-notice gi-rz-cron" role="status"><p>Programul automat al site-ului nu a rulat de ' . esc_html((string) $late . (($late % 100 >= 20 || 0 === $late % 100) ? ' de minute' : ' minute')) . ': vezi pasul cu cron din ghid (docs/rezervari-panou.md, „Un pas pentru tine: citirea la 5 minute, sigur (cPanel)”). Până atunci, calendarele se citesc când deschideți panoul.</p></div>';
        }
        // Pagina întreabă din când în când „s-a schimbat ceva?” (numai citire din baza de date) și se reîncarcă singură.
        // La deschidere, cine vede rezervările întregi cere o dată, pe site-ul principal, calendarele citite mai demult de 5 minute.
        $live = ' data-gi-rz-live data-url="' . esc_url(GI_Zona::url('rezervari')) . '" data-versiune="' . esc_attr(self::version()) . '"';
        if ($full && $primary && GI_Ical::feeds()) {
            $live .= ' data-nonce="' . esc_attr(wp_create_nonce('gi_zona_rezervari_improspateaza')) . '" data-vechi="' . (GI_Ical::stale() ? '1' : '0') . '"';
        }
        echo '<p class="gi-rz-surse"' . $live . '>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            . esc_html(implode(' · ', $parts)) . ' <span data-gi-rz-msg aria-live="polite"></span></p>';
        if ($errors) {
            echo '<div class="gi-zona-notice gi-zona-err gi-rz-erori" role="status"><ul>';
            foreach ($errors as $e) {
                echo '<li>' . esc_html($e) . '</li>';
            }
            echo '</ul><p class="gi-zona-mic">Până se citesc din nou, vezi ultimele zile citite. ' . (self::can_settings() ? 'Dacă se repetă, verifică linkul în Setări.' : 'Dacă se repetă, anunță proprietara.') . '</p></div>';
        }
    }

    /**
     * De câte minute întârzie programul automat (WP-Cron): citirea la 5 minute sau prima listă a comenzilor de pe site. Peste 15 minute
     * înseamnă de obicei că site-ul are puțini vizitatori și nu e pusă sarcina cron din cPanel. 0 = la timp.
     */
    private static function cron_late_minutes() {
        $late = 0;
        foreach (array(GI_Ical::CRON, self::INDEX_EVENT) as $hook) {
            $next = wp_next_scheduled($hook);
            if ($next && time() - (int) $next > 15 * MINUTE_IN_SECONDS) {
                $late = max($late, (int) floor((time() - (int) $next) / MINUTE_IN_SECONDS));
            }
        }
        return $late;
    }

    /** Rezervările noi de pe Airbnb și Booking, încă nevăzute de echipă. */
    private static function view_new() {
        global $wpdb;
        if (!self::exists() || !GI_Ical::feeds()) {
            return;
        }
        $feeds = array();
        foreach (GI_Ical::feeds() as $f) {
            $feeds[$f['canal'] . ':' . $f['unitate']] = true;
        }
        $table = self::table_ical();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE vazut IS NULL AND activ = 1 AND plecare > %s ORDER BY gasit DESC, sosire ASC LIMIT 50", self::today())); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $rows = array_values(array_filter((array) $rows, function ($r) use ($feeds) {
            return isset($feeds[$r->sursa . ':' . $r->unitate]);
        }));
        if (!$rows) {
            return;
        }
        echo '<div class="gi-zona-card gi-rz-noi"><h2>Noi pe Airbnb și Booking <span class="gi-rz-nou">' . count($rows) . '</span></h2><ul class="gi-rz-noi-lista">';
        foreach ($rows as $r) {
            $line = GI_Ical::new_line(array('sursa' => $r->sursa, 'unitate' => $r->unitate, 'sosire' => $r->sosire, 'plecare' => $r->plecare, 'clasa' => $r->clasa));
            echo '<li><a href="' . esc_url(GI_Zona::url('rezervari', 'x-' . $r->cheie)) . '">' . esc_html($line) . '</a> <span class="gi-zona-mic">· găsită ' . esc_html(self::ago(strtotime($r->gasit . ' UTC'))) . '</span></li>';
        }
        echo '</ul><form method="post" action="' . esc_url(GI_Zona::url('rezervari')) . '" data-gi-o-data><input type="hidden" name="gi_actiune" value="vazut">' . GI_Zona::nonce_field('rezervari_vazut')
            . '<button type="submit" class="button button-outline gi-zona-mic-buton">Am văzut, scoate „Nou”</button></form></div>';
    }

    /** O rezervare, ca un card (telefonul are buton de apel). */
    private static function card($b, $mode) {
        $src = self::sources();
        $pay = self::pay_labels();
        $nights = self::nights($b['sosire'], $b['plecare']);
        $classes = 'gi-rz-item gi-rz-src-' . $b['sursa'] . (!empty($b['suprapus']) ? ' gi-rz-de-verificat' : '');
        $title = '' !== $b['unitate'] ? self::unit_label($b['unitate']) : $b['eticheta'];
        if ('site' === $b['sursa'] && '' === $b['unitate'] && $b['cantitate'] > 1) {
            $title .= ' × ' . (int) $b['cantitate'];
        }
        $name = $b['nume'];
        if ('' === $name) {
            $name = in_array($b['sursa'], array('airbnb', 'booking'), true) ? ('ocupat' === $b['tip'] ? 'ocupat (' . $src[$b['sursa']] . '): rezervare sau zile blocate?' : 'Numele nu vine din ' . $src[$b['sursa']]) : 'fără nume';
        }
        echo '<article class="' . esc_attr($classes) . '">';
        echo '<p class="gi-rz-cap"><strong>' . esc_html($title) . '</strong> <span class="gi-rz-badge gi-rz-b-' . esc_attr($b['sursa']) . '">' . esc_html($src[$b['sursa']]) . '</span>' . ($b['nou'] ? ' <span class="gi-rz-nou">Nou</span>' : '') . (!empty($b['suprapus']) ? ' <span class="gi-rz-verifica-tag">Verifică</span>' : '') . '</p>';
        if (!empty($b['suprapus'])) {
            echo '<p class="gi-rz-verifica-text">Zile închise pe Booking peste o rezervare confirmată: pot fi doar zilele închise pentru ea sau o rezervare în plus pe Booking.</p>';
        }
        echo '<p class="gi-rz-nume">' . esc_html($name) . (null !== $b['persoane'] ? ' · ' . esc_html((string) $b['persoane']) . (1 === (int) $b['persoane'] ? ' persoană' : ' persoane') : '') . '</p>';
        $when = self::range_text($b['sosire'], $b['plecare']) . ' · ' . $nights . (1 === $nights ? ' noapte' : ' nopți');
        if ('acum' === $mode) {
            $when = 'pleacă ' . self::day_text($b['plecare']) . ' · ' . $when;
        }
        echo '<p class="gi-rz-date">' . esc_html($when) . '</p>';
        $pay_class = in_array($b['plata'], array('integral', 'airbnb'), true) ? 'ok' : (in_array($b['plata'], array('la_sosire', 'neplatit', 'confirmata', 'avans'), true) ? 'atentie' : 'neutru');
        echo '<p class="gi-rz-plata"><span class="gi-rz-pay gi-rz-pay-' . esc_attr($pay_class) . '">' . esc_html(isset($pay[$b['plata']]) ? $pay[$b['plata']] : '—') . '</span>' . ('' !== $b['suma'] ? ' <span class="gi-rz-suma">' . esc_html($b['suma']) . '</span>' : '') . '</p>';
        if ('' !== trim((string) $b['nota'])) {
            echo '<p class="gi-rz-nota">' . esc_html($b['nota']) . '</p>';
        }
        $actions = array();
        $digits = preg_replace('/[^0-9+]/', '', (string) $b['telefon']);
        if ('' !== $digits) {
            $actions[] = '<a class="button button-outline gi-rz-suna" href="' . esc_url('tel:' . $digits, array('tel')) . '">Sună ' . esc_html($b['telefon']) . '</a>';
        }
        if ('site' === $b['sursa'] && !empty($b['comanda_nr'])) {
            // La Recepție se ajunge cu codul rezervării (fără numele clientului în adresă). Fără cod, se arată numărul comenzii.
            if (current_user_can('gi_receptie') && !empty($b['cod'])) {
                $actions[] = '<a class="gi-text-link" href="' . esc_url(add_query_arg('cod', $b['cod'], GI_Zona::url('receptie'))) . '">Vezi la Recepție (comanda #' . esc_html($b['comanda_nr']) . ')</a>';
            } else {
                $actions[] = '<span class="gi-zona-mic">Comanda #' . esc_html($b['comanda_nr']) . '</span>';
            }
        } elseif ('' !== $b['link']) {
            $actions[] = '<a class="gi-text-link" href="' . esc_url($b['link']) . '">' . ('telefon' === $b['sursa'] ? 'Modifică' : 'Scrie numele, telefonul, o notă') . '</a>';
        }
        if ($actions) {
            echo '<p class="gi-rz-actiuni">' . implode(' ', $actions) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        echo '</article>';
    }

    /** Rezervările care apar în liste: fără zilele blocate și fără „oglinzile” rezervărilor din altă sursă. */
    private static function for_lists($list) {
        return array_values(array_filter($list, function ($b) {
            return 'blocare' !== $b['tip'] && !$b['oglinda']; // „suprapus” rămâne, cu eticheta „Verifică” (și caseta portocalie de sus)
        }));
    }

    private static function sort_by_unit(&$list) {
        $order = array_flip(array_keys(self::phone_units()));
        usort($list, function ($a, $b) use ($order) {
            $ka = '' !== $a['unitate'] && isset($order[$a['unitate']]) ? $order[$a['unitate']] : 100;
            $kb = '' !== $b['unitate'] && isset($order[$b['unitate']]) ? $order[$b['unitate']] : 100;
            return $ka === $kb ? strcmp($a['eticheta'] . $a['cheie'], $b['eticheta'] . $b['cheie']) : $ka - $kb;
        });
    }

    private static function view_lists($view) {
        $today = self::today();
        if ('azi' === $view) {
            $list = self::for_lists(self::bookings(self::add_days($today, -1), self::add_days($today, 1), true));
            $in = array_values(array_filter($list, function ($b) use ($today) {
                return $b['sosire'] === $today;
            }));
            $out = array_values(array_filter($list, function ($b) use ($today) {
                return $b['plecare'] === $today;
            }));
            self::sort_by_unit($in);
            self::sort_by_unit($out);
            echo '<div class="gi-zona-card"><h2>Astăzi, ' . esc_html(self::day_text($today)) . '</h2>';
            echo '<h3>Sosiri <span class="gi-rz-numar">' . count($in) . '</span></h3>';
            self::cards($in, 'azi', 'Nicio sosire azi.');
            echo '<h3>Plecări <span class="gi-rz-numar">' . count($out) . '</span></h3>';
            self::cards($out, 'azi', 'Nicio plecare azi.');
            echo '</div>';
            return;
        }
        if ('acum' === $view) {
            $list = self::for_lists(self::bookings($today, self::add_days($today, 1), true));
            $list = array_values(array_filter($list, function ($b) use ($today) {
                return $b['sosire'] <= $today && $b['plecare'] > $today;
            }));
            self::sort_by_unit($list);
            $people = 0;
            foreach ($list as $b) {
                $people += (int) $b['persoane'];
            }
            echo '<div class="gi-zona-card"><h2>Acum în Grădină <span class="gi-rz-numar">' . count($list) . '</span></h2>';
            echo '<p class="gi-zona-mic">Cine doarme în Grădină în noaptea asta' . ($people ? ' (cel puțin ' . (int) $people . ' persoane știute)' : '') . '.</p>';
            self::cards($list, 'acum', 'Nu e nimeni cazat în noaptea asta.');
            echo '</div>';
            return;
        }
        // Următoarele 14 zile: sosirile, pe zile
        $end = self::add_days($today, 14);
        $list = self::for_lists(self::bookings($today, $end, true));
        $list = array_values(array_filter($list, function ($b) use ($today, $end) {
            return $b['sosire'] >= $today && $b['sosire'] < $end;
        }));
        echo '<div class="gi-zona-card"><h2>Sosiri în următoarele 14 zile <span class="gi-rz-numar">' . count($list) . '</span></h2>';
        if (!$list) {
            echo '<p>Nicio sosire în următoarele 14 zile.</p>';
        }
        $by_day = array();
        foreach ($list as $b) {
            $by_day[$b['sosire']][] = $b;
        }
        ksort($by_day);
        foreach ($by_day as $day => $items) {
            self::sort_by_unit($items);
            echo '<h3>' . esc_html($day === $today ? 'Azi, ' . self::day_text($day) : self::day_text($day)) . ' <span class="gi-rz-numar">' . count($items) . '</span></h3>';
            self::cards($items, 'zile', '');
        }
        echo '</div>';
    }

    private static function cards($list, $mode, $empty) {
        if (!$list) {
            if ('' !== $empty) {
                echo '<p class="gi-rz-gol">' . esc_html($empty) . '</p>';
            }
            return;
        }
        echo '<div class="gi-rz-lista">';
        foreach ($list as $b) {
            self::card($b, $mode);
        }
        echo '</div>';
    }

    /** Grila Ocupare: unități × zile (fiecare coloană e o noapte). Fără nume și fără telefoane, pentru oricine. */
    private static function view_grid($full) {
        $days = self::days_param();
        $today = self::today();
        $end = self::add_days($today, $days);
        $list = self::bookings($today, $end, false);
        $conf = self::page_conflicts();
        $bad = array();
        foreach ($conf['dublu'] as $c) {
            for ($d = $c['sosire']; $d < $c['plecare']; $d = self::add_days($d, 1)) {
                $bad[$c['unitate'] . '|' . $d] = true;
            }
        }
        $over = array();
        foreach ($conf['capacitate'] as $c) {
            foreach ($c['nopti'] as $d) {
                $over[$c['categorie'] . '|' . $d] = (int) $c['max'];
            }
        }
        $dates = array();
        for ($i = 0; $i < $days; $i++) {
            $dates[] = self::add_days($today, $i);
        }
        $src = self::sources();
        $letters = array('site' => 'S', 'airbnb' => 'A', 'booking' => 'B', 'telefon' => 'T');
        $rank = array('rezervare' => 3, 'ocupat' => 2, 'blocare' => 1);
        $cells = array();
        $loose = array();
        foreach ($list as $b) {
            for ($d = max($b['sosire'], $today); $d < $b['plecare'] && $d < $end; $d = self::add_days($d, 1)) {
                if ('' !== $b['unitate'] && isset(self::grid_units()[$b['unitate']])) {
                    if (!$b['oglinda']) {
                        $cells[$b['unitate']][$d][] = $b;
                    }
                } elseif ('site' === $b['sursa'] && isset(self::capacity()[$b['categorie']])) {
                    $loose[$b['categorie']][$d] = (isset($loose[$b['categorie']][$d]) ? $loose[$b['categorie']][$d] : 0) + (int) $b['cantitate'];
                }
            }
        }
        $wd = array('Du', 'Lu', 'Ma', 'Mi', 'Jo', 'Vi', 'Sâ');
        $m = self::months();
        $base = add_query_arg('vedere', 'ocupare', GI_Zona::url('rezervari'));
        echo '<div class="gi-zona-card gi-rz-ocupare"><h2>Ocupare</h2>';
        echo '<p class="gi-rz-zile"><a class="button ' . (14 === $days ? 'button-primary' : 'button-outline') . ' gi-zona-mic-buton" href="' . esc_url($base) . '">14 zile</a> <a class="button ' . (30 === $days ? 'button-primary' : 'button-outline') . ' gi-zona-mic-buton" href="' . esc_url(add_query_arg('zile', 30, $base)) . '">30 de zile</a></p>';
        echo '<p class="gi-zona-mic">Fiecare coloană e o noapte (de la ziua scrisă până a doua zi). Pe telefon, trage grila spre stânga ca să vezi mai multe zile.</p>';
        echo '<div class="gi-oc-wrap" tabindex="0" role="region" aria-label="Grila ocupării"><table class="gi-oc"><thead><tr><th scope="col" class="gi-oc-unit">Unitatea</th>';
        foreach ($dates as $d) {
            $t = self::ts($d);
            $weekend = in_array((int) gmdate('w', $t), array(0, 6), true);
            $label = $wd[(int) gmdate('w', $t)] . '<br>' . gmdate('j', $t) . ('1' === gmdate('j', $t) || $d === $today ? '<small>' . esc_html($m[(int) gmdate('n', $t)]) . '</small>' : '');
            echo '<th scope="col" class="' . ($weekend ? 'gi-oc-we' : '') . ($d === $today ? ' gi-oc-azi' : '') . '" title="' . esc_attr(self::day_text($d)) . '">' . $label . '</th>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        echo '</tr></thead><tbody>';
        $cats = self::categories();
        $by_cat = array();
        foreach (self::grid_units() as $k => $u) {
            $by_cat[$u['categorie']][$k] = $u;
        }
        foreach ($by_cat as $cat => $units) {
            echo '<tr class="gi-oc-grup"><th scope="rowgroup" colspan="' . (int) ($days + 1) . '">' . esc_html($cats[$cat]) . '</th></tr>';
            foreach ($units as $k => $u) {
                echo '<tr><th scope="row" class="gi-oc-unit">' . esc_html($u['eticheta']) . '</th>';
                foreach ($dates as $d) {
                    $items = isset($cells[$k][$d]) ? $cells[$k][$d] : array();
                    if (!$items) {
                        echo '<td class="gi-oc-liber"><span class="gi-rz-sr">liber</span></td>';
                        continue;
                    }
                    usort($items, function ($a, $b) use ($rank) {
                        return $rank[$b['tip']] - $rank[$a['tip']];
                    });
                    $top = $items[0];
                    $names = array();
                    foreach ($items as $it) {
                        $names[] = $src[$it['sursa']] . ' (' . ('rezervare' === $it['tip'] ? 'rezervare' : ('blocare' === $it['tip'] ? 'blocat' : 'ocupat')) . ', ' . self::range_text($it['sosire'], $it['plecare']) . ')';
                    }
                    $is_bad = isset($bad[$k . '|' . $d]);
                    $cls = 'gi-oc-ocupat gi-oc-' . $top['sursa'] . ' gi-oc-t-' . $top['tip'] . ($top['sosire'] === $d ? ' gi-oc-start' : '') . ($is_bad ? ' gi-oc-dublu' : '');
                    $text = $is_bad ? '!' : $letters[$top['sursa']];
                    echo '<td class="' . esc_attr($cls) . '" title="' . esc_attr(($is_bad ? 'REZERVARE DUBLĂ: ' : '') . implode('; ', array_unique($names))) . '"><span aria-hidden="true">' . esc_html($text) . '</span><span class="gi-rz-sr">' . esc_html(($is_bad ? 'rezervare dublă: ' : '') . implode('; ', array_unique($names))) . '</span></td>';
                }
                echo '</tr>';
            }
            if (!empty($loose[$cat])) {
                echo '<tr class="gi-oc-site-rand"><th scope="row" class="gi-oc-unit">' . esc_html($cats[$cat]) . ' de pe site <small>fără unitate</small></th>';
                foreach ($dates as $d) {
                    $n = isset($loose[$cat][$d]) ? (int) $loose[$cat][$d] : 0;
                    $o = isset($over[$cat . '|' . $d]);
                    echo '<td class="' . ($n ? 'gi-oc-ocupat gi-oc-site gi-oc-t-rezervare' : 'gi-oc-liber') . ($o ? ' gi-oc-dublu' : '') . '"' . ($n ? ' title="' . esc_attr($n . ' ' . (1 === $n ? 'rezervare' : 'rezervări') . ' de pe site fără unitate' . ($o ? '; prea multe pentru câte unități sunt' : '')) . '"' : '') . '>' . ($n ? esc_html((string) $n) : '') . '</td>';
                }
                echo '</tr>';
            }
        }
        echo '</tbody></table></div>';
        echo '<ul class="gi-oc-legenda">';
        foreach ($src as $k => $label) {
            echo '<li><span class="gi-oc-mostra gi-oc-ocupat gi-oc-' . esc_attr($k) . ' gi-oc-t-rezervare">' . esc_html($letters[$k]) . '</span>' . esc_html($label) . '</li>';
        }
        echo '<li><span class="gi-oc-mostra gi-oc-ocupat gi-oc-booking gi-oc-t-ocupat">B</span>închis pe canal (rezervare sau blocare)</li>';
        echo '<li><span class="gi-oc-mostra gi-oc-ocupat gi-oc-airbnb gi-oc-t-blocare">A</span>zile blocate</li>';
        echo '<li><span class="gi-oc-mostra gi-oc-dublu">!</span>rezervare dublă</li>';
        echo '<li><span class="gi-oc-mostra gi-oc-liber"></span>liber</li></ul>';
        echo '<p class="gi-zona-mic">Campingul (corturi și rulote) se vinde pe locuri, nu pe unități: nu apare în grilă' . ($full ? ', ci în liste' : '') . '.' . (!$full ? ' Aici vezi numai ce e liber și ce e ocupat, fără datele clienților.' : '') . '</p>';
        echo '</div>';
    }

    private static function sticky($key, $fallback) {
        return array_key_exists($key, self::$sticky) ? (string) self::$sticky[$key] : (string) $fallback;
    }

    /** Formularul pentru rezervările la telefon și „din poartă”: adăugare, modificare, anulare. */
    private static function view_form($id) {
        $row = null;
        if ('nou' !== $id) {
            $row = self::phone_get((int) $id);
            if (!$row) {
                echo '<div class="gi-zona-card"><p>Rezervarea nu există. <a href="' . esc_url(GI_Zona::url('rezervari')) . '">Înapoi la rezervări</a></p></div>';
                return;
            }
        }
        if ($row && (int) $row->anulata) {
            echo '<div class="gi-zona-card"><h2>Rezervare anulată</h2><p>' . esc_html(self::unit_label((string) $row->unitate) . ', ' . self::range_text((string) $row->sosire, (string) $row->plecare)) . '. Anulată pe ' . esc_html(wp_date('d.m.Y, H:i', strtotime($row->anulat . ' UTC'))) . '.</p></div>';
            self::delete_card($row);
            return;
        }
        $today = self::today();
        $v = array(
            'unitate' => self::sticky('unitate', $row ? $row->unitate : ''),
            'sosire' => self::sticky('sosire', $row ? $row->sosire : $today),
            'plecare' => self::sticky('plecare', $row ? $row->plecare : self::add_days($today, 1)),
            'nume' => self::sticky('nume', $row ? $row->nume : ''),
            'telefon' => self::sticky('telefon', $row ? $row->telefon : ''),
            'persoane' => self::sticky('persoane', $row ? (string) (int) $row->persoane : '2'),
            'stare' => self::sticky('stare', $row ? $row->stare : 'confirmata'),
            'suma' => self::sticky('suma', $row && null !== $row->suma ? rtrim(rtrim(number_format((float) $row->suma, 2, ',', ''), '0'), ',') : ''),
            'nota' => self::sticky('nota', $row ? (string) $row->nota : ''),
        );
        $groups = array();
        foreach (self::phone_units() as $k => $u) {
            $groups[self::categories()[$u['categorie']]][$k] = $u['eticheta'];
        }
        $action = GI_Zona::url('rezervari', $row ? (string) (int) $row->id : 'nou');
        ?>
        <div class="gi-zona-card">
            <h2><?php echo $row ? 'Rezervarea T-' . (int) $row->id : 'Rezervare la telefon'; ?></h2>
            <p class="gi-zona-mic">Pentru rezervările primite la telefon sau „din poartă”. Rămân numai aici, în Zona echipei.</p>
            <form method="post" data-gi-o-data action="<?php echo esc_url($action); ?>" class="gi-zona-form gi-rz-form">
                <input type="hidden" name="gi_actiune" value="salveaza">
                <?php echo GI_Zona::nonce_field('rezervari_salveaza'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <label for="gi-rz-unitate">Unitatea</label>
                <select id="gi-rz-unitate" name="unitate" required>
                    <option value="">Alege…</option>
                    <?php foreach ($groups as $glabel => $opts) : ?>
                        <optgroup label="<?php echo esc_attr($glabel); ?>">
                            <?php foreach ($opts as $k => $label) : ?><option value="<?php echo esc_attr($k); ?>" <?php selected($v['unitate'], $k); ?>><?php echo esc_html($label); ?></option><?php endforeach; ?>
                        </optgroup>
                    <?php endforeach; ?>
                </select>
                <div class="gi-rz-doua">
                    <div><label for="gi-rz-sosire">Sosire</label><input type="date" id="gi-rz-sosire" name="sosire" value="<?php echo esc_attr($v['sosire']); ?>" required></div>
                    <div><label for="gi-rz-plecare">Plecare</label><input type="date" id="gi-rz-plecare" name="plecare" value="<?php echo esc_attr($v['plecare']); ?>" required></div>
                </div>
                <label for="gi-rz-nume">Numele clientului</label>
                <input type="text" id="gi-rz-nume" name="nume" maxlength="120" value="<?php echo esc_attr($v['nume']); ?>" autocomplete="off" required>
                <div class="gi-rz-doua">
                    <div><label for="gi-rz-telefon">Telefonul</label><input type="tel" id="gi-rz-telefon" name="telefon" maxlength="25" value="<?php echo esc_attr($v['telefon']); ?>" autocomplete="off" inputmode="tel"></div>
                    <div><label for="gi-rz-persoane">Câte persoane</label><input type="number" id="gi-rz-persoane" name="persoane" min="1" max="60" value="<?php echo esc_attr($v['persoane']); ?>" required></div>
                </div>
                <fieldset>
                    <legend>Plata</legend>
                    <?php foreach (self::phone_states() as $k => $label) : ?>
                        <label class="gi-zona-radio"><input type="radio" name="stare" value="<?php echo esc_attr($k); ?>" <?php checked($v['stare'], $k); ?>> <?php echo esc_html($label); ?></label>
                    <?php endforeach; ?>
                </fieldset>
                <?php if (self::can_money()) : ?>
                    <label for="gi-rz-suma">Suma (lei) <span class="gi-zona-mic">o vezi numai tu</span></label>
                    <input type="text" id="gi-rz-suma" name="suma" inputmode="decimal" maxlength="20" value="<?php echo esc_attr($v['suma']); ?>" placeholder="ex. 450">
                <?php endif; ?>
                <label for="gi-rz-nota">Notă <span class="gi-zona-mic">(opțional)</span></label>
                <textarea id="gi-rz-nota" name="nota" rows="3" maxlength="500" placeholder="ex. vin cu un câine, sosesc seara târziu"><?php echo esc_textarea($v['nota']); ?></textarea>
                <p class="gi-zona-mic">Rezervarea de aici <strong>nu închide zilele</strong> pe site, pe Airbnb sau pe Booking. Le închizi tu, în 5starDesk și în modulul de rezervări al site-ului.</p>
                <p><button type="submit" class="button button-primary"><?php echo $row ? 'Salvează' : 'Adaugă rezervarea'; ?></button></p>
            </form>
        </div>
        <?php if ($row) : ?>
            <div class="gi-zona-card">
                <h2>Anulare</h2>
                <p>Clientul nu mai vine? Anulezi rezervarea: dispare din liste și din grilă și rămâne în Istoric.</p>
                <form method="post" action="<?php echo esc_url($action); ?>" data-gi-o-data>
                    <input type="hidden" name="gi_actiune" value="anuleaza">
                    <input type="hidden" name="_gi_nonce_anuleaza" value="<?php echo esc_attr(wp_create_nonce('gi_zona_rezervari_anuleaza')); ?>">
                    <p><button type="submit" class="button button-outline" data-gi-confirma="Anulezi rezervarea? Dispare din liste și din grilă.">Anulează rezervarea</button></p>
                </form>
                <p class="gi-zona-mic">Adăugată pe <?php echo esc_html(wp_date('d.m.Y, H:i', strtotime($row->creat . ' UTC'))); ?><?php $by = get_userdata((int) $row->creat_de); echo $by ? ' de ' . esc_html($by->display_name) : ''; ?>.</p>
            </div>
            <?php self::delete_card($row); ?>
        <?php endif;
    }

    /** „Șterge de tot” (numai administratorul): rezervarea dispare cu numele și telefonul; în Istoric rămân doar unitatea și zilele. */
    private static function delete_card($row) {
        if (!self::can_delete()) {
            return;
        }
        $action = GI_Zona::url('rezervari', (string) (int) $row->id);
        ?>
        <div class="gi-zona-card">
            <h2>Ștergere</h2>
            <p>Ștergi rezervarea de tot, cu numele și telefonul clientului (de exemplu, dacă îți cere asta sau a fost scrisă din greșeală). În Istoric rămân doar unitatea și zilele.</p>
            <form method="post" action="<?php echo esc_url($action); ?>" data-gi-o-data>
                <input type="hidden" name="gi_actiune" value="sterge">
                <input type="hidden" name="_gi_nonce_sterge" value="<?php echo esc_attr(wp_create_nonce('gi_zona_rezervari_sterge')); ?>">
                <p><button type="submit" class="button button-outline gi-rz-sterge" data-gi-confirma="Ștergi rezervarea de tot? Nu se mai poate aduce înapoi.">Șterge de tot</button></p>
            </form>
        </div>
        <?php
    }

    /** O rezervare din calendarul Airbnb sau Booking: echipa scrie numele, telefonul, persoanele și o notă. */
    private static function view_note($key) {
        $row = self::ical_get($key);
        if (!$row) {
            echo '<div class="gi-zona-card"><p>Rezervarea nu mai e în calendar (poate a fost anulată pe Airbnb sau Booking).</p></div>';
            return;
        }
        if (null === $row->vazut) {
            global $wpdb;
            $wpdb->update(self::table_ical(), array('vazut' => current_time('mysql', true), 'vazut_de' => get_current_user_id()), array('id' => (int) $row->id), array('%s', '%d'), array('%d'));
        }
        $channel = GI_Ical::channel_label((string) $row->sursa);
        $class_text = array('rezervare' => 'rezervare', 'blocare' => 'zile blocate (de gazdă sau aduse din alt calendar)', 'ocupat' => 'zile închise; ' . $channel . ' nu spune dacă e o rezervare sau o blocare');
        $v = array(
            'tip_echipa' => self::sticky('tip_echipa', $row->tip_echipa),
            'nume' => self::sticky('nume', $row->nume),
            'telefon' => self::sticky('telefon', $row->telefon),
            'persoane' => self::sticky('persoane', (int) $row->persoane ? (string) (int) $row->persoane : ''),
            'nota' => self::sticky('nota', (string) $row->nota),
        );
        $nights = self::nights((string) $row->sosire, (string) $row->plecare);
        ?>
        <div class="gi-zona-card">
            <h2><?php echo esc_html($channel . ' · ' . self::unit_label((string) $row->unitate)); ?></h2>
            <dl class="gi-zona-fapte">
                <dt>Zilele</dt><dd><?php echo esc_html(self::range_text((string) $row->sosire, (string) $row->plecare) . ' (' . $nights . (1 === $nights ? ' noapte' : ' nopți') . ')'); ?></dd>
                <dt>Ce scrie în calendar</dt><dd><?php echo esc_html(isset($class_text[$row->clasa]) ? $class_text[$row->clasa] : $row->clasa); ?></dd>
                <?php if (!(int) $row->activ) : ?><dt>Atenție</dt><dd>Nu mai apare în calendarul <?php echo esc_html($channel); ?> (poate a fost anulată).</dd><?php endif; ?>
            </dl>
            <p class="gi-zona-mic">Calendarul <?php echo esc_html($channel); ?> are numai zilele. Numele și telefonul le găsești în aplicația <?php echo esc_html($channel); ?> sau în 5starDesk; dacă le scrii aici, le vede toată echipa de la recepție.</p>
            <form method="post" data-gi-o-data action="<?php echo esc_url(GI_Zona::url('rezervari', 'x-' . $row->cheie)); ?>" class="gi-zona-form gi-rz-form">
                <input type="hidden" name="gi_actiune" value="nota">
                <?php echo GI_Zona::nonce_field('rezervari_nota'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <fieldset>
                    <legend>Ce este?</legend>
                    <label class="gi-zona-radio"><input type="radio" name="tip_echipa" value="rezervare" <?php checked($v['tip_echipa'], 'rezervare'); ?>> O rezervare (vine un client)</label>
                    <label class="gi-zona-radio"><input type="radio" name="tip_echipa" value="blocare" <?php checked($v['tip_echipa'], 'blocare'); ?>> Zile blocate de noi (nu vine nimeni de pe <?php echo esc_html($channel); ?>)</label>
                    <label class="gi-zona-radio"><input type="radio" name="tip_echipa" value="" <?php checked($v['tip_echipa'], ''); ?>> Nu știu: lasă cum scrie în calendar</label>
                </fieldset>
                <label for="gi-rz-n-nume">Numele clientului</label>
                <input type="text" id="gi-rz-n-nume" name="nume" maxlength="120" value="<?php echo esc_attr($v['nume']); ?>" autocomplete="off">
                <div class="gi-rz-doua">
                    <div><label for="gi-rz-n-tel">Telefonul</label><input type="tel" id="gi-rz-n-tel" name="telefon" maxlength="25" value="<?php echo esc_attr($v['telefon']); ?>" autocomplete="off" inputmode="tel"></div>
                    <div><label for="gi-rz-n-pers">Câte persoane</label><input type="number" id="gi-rz-n-pers" name="persoane" min="0" max="60" value="<?php echo esc_attr($v['persoane']); ?>"></div>
                </div>
                <label for="gi-rz-n-nota">Notă <span class="gi-zona-mic">(opțional)</span></label>
                <textarea id="gi-rz-n-nota" name="nota" rows="3" maxlength="500"><?php echo esc_textarea($v['nota']); ?></textarea>
                <p class="gi-zona-mic">Când alegi „O rezervare”, ea intră și în verificarea rezervărilor duble.</p>
                <p><button type="submit" class="button button-primary">Salvează</button></p>
            </form>
        </div>
        <?php
    }

    /** Setările (numai administratorul): calendarele, emailurile, păstrarea datelor clienților. Linkurile salvate nu se mai arată întregi. */
    private static function view_settings() {
        if (!self::can_settings()) {
            echo '<div class="gi-zona-card"><p>Numai proprietara schimbă calendarele.</p></div>';
            return;
        }
        $s = GI_Ical::settings();
        $state = GI_Ical::state();
        $units = self::grid_units();
        $main = GI_Ical::main_host();
        $here = GI_Ical::host_now();
        if (!GI_Ical::is_primary()) {
            echo '<div class="gi-zona-notice gi-rz-copie" role="status"><p><strong>Copie de test</strong>: '
                . ('' === $main ? 'niciun site nu e principal (GI_SITE_PRINCIPAL e gol în wp-config.php).' : ($main !== $here ? 'site-ul principal e ' . esc_html($main) . ', acesta e ' . esc_html($here) . '.' : 'WordPress e marcat aici ca mediu de test (WP_ENVIRONMENT_TYPE).'))
                . ' Calendarele nu se citesc singure și nu pleacă emailuri. Le poți citi manual, cu „Actualizează acum”.</p></div>';
        }
        ?>
        <div class="gi-zona-card">
            <h2>Calendarele Airbnb și Booking</h2>
            <p>Lipești aici <strong>linkul de export al calendarului</strong> (iCal, se termină de obicei cu <strong>.ics</strong>) pentru fiecare unitate. Pașii, pe rând, sunt în ghidul „Rezervări” (docs/rezervari-panou.md).</p>
            <p class="gi-zona-mic">Linkurile sunt <strong>secrete</strong>: cine le are vede zilele ocupate. Stau numai în baza de date a site-ului. După salvare vezi doar începutul lor. Ca să schimbi un link, lipești altul peste; câmpul gol păstrează linkul salvat.</p>
            <form method="post" data-gi-o-data action="<?php echo esc_url(GI_Zona::url('rezervari', 'setari')); ?>" class="gi-zona-form gi-rz-form gi-rz-setari">
                <input type="hidden" name="gi_actiune" value="setari">
                <?php echo GI_Zona::nonce_field('rezervari_setari'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php foreach (GI_Ical::channels() as $ch => $ch_label) : ?>
                    <fieldset>
                        <legend><?php echo esc_html($ch_label); ?></legend>
                        <?php foreach ($units as $k => $u) :
                            $saved = isset($s['url'][$ch][$k]) ? $s['url'][$ch][$k] : '';
                            $st = isset($state[$ch . ':' . $k]) ? $state[$ch . ':' . $k] : array();
                            $fid = 'gi-rz-url-' . $ch . '-' . $k;
                            ?>
                            <div class="gi-rz-link">
                                <label for="<?php echo esc_attr($fid); ?>"><?php echo esc_html($u['eticheta']); ?></label>
                                <?php if ('' !== $saved) : ?>
                                    <p class="gi-zona-mic">Salvat: <?php echo esc_html(GI_Ical::mask($saved)); ?> · <?php
                                    if (!empty($st['eroare'])) {
                                        echo '<strong class="gi-rz-rosu">' . esc_html('nu s-a putut citi (' . GI_Ical::error_text($st['eroare']) . ')') . '</strong>';
                                    } elseif (!empty($st['ok'])) {
                                        echo esc_html('citit ' . self::ago((int) $st['ok']) . ', ' . (int) $st['n'] . ' perioade ocupate');
                                    } else {
                                        echo 'necitit încă';
                                    }
                                    ?></p>
                                    <label class="gi-zona-radio"><input type="checkbox" name="scoate[<?php echo esc_attr($ch); ?>][<?php echo esc_attr($k); ?>]" value="1"> Scoate linkul</label>
                                <?php endif; ?>
                                <input type="url" id="<?php echo esc_attr($fid); ?>" name="url[<?php echo esc_attr($ch); ?>][<?php echo esc_attr($k); ?>]" value="" placeholder="<?php echo '' !== $saved ? 'lipește aici doar ca să-l schimbi' : 'https://…'; ?>" autocomplete="off" autocapitalize="none" spellcheck="false" inputmode="url">
                            </div>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endforeach; ?>
                <fieldset>
                    <legend>Emailuri</legend>
                    <label class="gi-zona-radio"><input type="checkbox" name="emailuri" value="1" <?php checked(!empty($s['emailuri'])); ?>> Trimite un email la o rezervare nouă de pe Airbnb sau Booking și la o rezervare dublă</label>
                    <label for="gi-rz-email">Adresa <span class="gi-zona-mic">(gol = <?php echo esc_html((string) get_option('admin_email')); ?>)</span></label>
                    <input type="email" id="gi-rz-email" name="email" value="<?php echo esc_attr($s['email']); ?>" autocomplete="off">
                    <p class="gi-zona-mic">Emailurile nu au nume sau telefoane: numai unitatea și zilele. La prima citire a unui calendar nu pleacă nimic (rezervările de dinainte nu sunt „noi”). Pleacă numai de pe site-ul principal<?php echo '' !== $main ? ' (' . esc_html($main) . ')' : ''; ?>, niciodată de pe o copie de test.</p>
                </fieldset>
                <fieldset>
                    <legend>Datele clienților</legend>
                    <label for="gi-rz-pastrare">Numele, telefonul și nota se șterg singure după atâtea zile de la plecare sau de la anulare</label>
                    <input type="number" id="gi-rz-pastrare" name="pastrare" min="1" max="1095" value="<?php echo esc_attr((string) self::keep_days()); ?>" inputmode="numeric">
                    <p class="gi-zona-mic">Rămân unitatea, zilele, starea și suma, pentru socoteli. La rezervările la telefon poți folosi și „Șterge de tot”, din pagina rezervării.</p>
                </fieldset>
                <p><button type="submit" class="button button-primary">Salvează și citește calendarele</button></p>
            </form>
        </div>
        <?php
    }

    /* ---------- Cererile de date personale (WordPress: Unelte → Exportă / Șterge datele personale) ---------- */

    public static function register_exporter($exporters) {
        $exporters['gradina-ielelor-rezervari'] = array('exporter_friendly_name' => 'Grădina Ielelor: rezervări din Zona echipei', 'callback' => array(__CLASS__, 'privacy_export'));
        return $exporters;
    }

    public static function register_eraser($erasers) {
        $erasers['gradina-ielelor-rezervari'] = array('eraser_friendly_name' => 'Grădina Ielelor: rezervări din Zona echipei', 'callback' => array(__CLASS__, 'privacy_erase'));
        return $erasers;
    }

    /** Un telefon comparabil: numai cifrele, cu +40 / 0040 scris ca 0 (0722 111 222 = +40 722 111 222). Sub 6 cifre: nimic. */
    public static function phone_key($v) {
        $d = preg_replace('/\D+/', '', (string) $v);
        if (0 === strpos($d, '0040')) {
            $d = '0' . substr($d, 4);
        } elseif (11 === strlen($d) && 0 === strpos($d, '40')) {
            $d = '0' . substr($d, 2);
        }
        return strlen($d) >= 6 ? $d : '';
    }

    /**
     * Telefoanele și numele unui client, după adresa de email a cererii: din contul lui și din comenzile lui de pe site (WooCommerce).
     * Rezervările din panou nu au email; telefonul e singura legătură sigură.
     *
     * @return array{telefoane:array<string,bool>,nume:array<string,bool>}
     */
    private static function privacy_keys($email) {
        $phones = array();
        $names = array();
        $email = sanitize_email((string) $email);
        if (!is_email($email)) {
            return array('telefoane' => $phones, 'nume' => $names);
        }
        $add = function ($phone, $first, $last) use (&$phones, &$names) {
            $k = self::phone_key($phone);
            if ('' !== $k) {
                $phones[$k] = true;
            }
            $n = self::plain(trim($first . ' ' . $last));
            if (mb_strlen($n) >= 5 && false !== strpos($n, ' ')) {
                $names[$n] = true; // prenume și nume, nu doar unul
            }
        };
        $user = get_user_by('email', $email);
        if ($user) {
            $add(get_user_meta($user->ID, 'billing_phone', true), get_user_meta($user->ID, 'billing_first_name', true), get_user_meta($user->ID, 'billing_last_name', true));
        }
        if (function_exists('wc_get_orders')) {
            foreach ((array) wc_get_orders(array('billing_email' => $email, 'type' => 'shop_order', 'status' => 'any', 'limit' => 200)) as $o) {
                $add($o->get_billing_phone(), $o->get_billing_first_name(), $o->get_billing_last_name());
            }
        }
        return array('telefoane' => $phones, 'nume' => $names);
    }

    /**
     * Rândurile din panou care țin de client: după telefon (exact, după phone_key) și, numai la export, și după numele întreg (exact,
     * fără diferență de litere mari sau diacritice).
     *
     * @return array<int,array{tabel:string,row:object}>
     */
    private static function privacy_rows($keys, $by_name) {
        global $wpdb;
        $out = array();
        if (!self::exists() || (!$keys['telefoane'] && (!$by_name || !$keys['nume']))) {
            return $out;
        }
        foreach (array('telefon' => self::table_tel(), 'ical' => self::table_ical()) as $kind => $table) {
            $rows = $wpdb->get_results("SELECT * FROM {$table} WHERE telefon <> '' OR nume <> ''"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            foreach ((array) $rows as $r) {
                $phone = self::phone_key($r->telefon);
                $hit = ('' !== $phone && isset($keys['telefoane'][$phone])) || ($by_name && '' !== $r->nume && isset($keys['nume'][self::plain($r->nume)]));
                if ($hit) {
                    $out[] = array('tabel' => $kind, 'row' => $r);
                }
            }
        }
        return $out;
    }

    public static function privacy_export($email, $page = 1) {
        $items = array();
        foreach (self::privacy_rows(self::privacy_keys($email), false) as $x) {
            $r = $x['row'];
            $data = array(
                array('name' => 'Sursa', 'value' => 'telefon' === $x['tabel'] ? 'rezervare la telefon' : GI_Ical::channel_label((string) $r->sursa)),
                array('name' => 'Unitatea', 'value' => self::unit_label((string) $r->unitate)),
                array('name' => 'Sosire', 'value' => (string) $r->sosire),
                array('name' => 'Plecare', 'value' => (string) $r->plecare),
                array('name' => 'Nume', 'value' => (string) $r->nume),
                array('name' => 'Telefon', 'value' => (string) $r->telefon),
                array('name' => 'Persoane', 'value' => (string) (int) $r->persoane),
                array('name' => 'Notă', 'value' => (string) $r->nota),
                array('name' => 'Starea', 'value' => isset($r->stare) ? (string) $r->stare : ''),
                array('name' => 'Suma', 'value' => isset($r->suma) && null !== $r->suma ? (string) $r->suma : ''),
            );
            $items[] = array('group_id' => 'gi-rezervari', 'group_label' => 'Rezervări (Grădina Ielelor)', 'item_id' => 'gi-rez-' . $x['tabel'] . '-' . (int) $r->id, 'data' => $data);
        }
        return array('data' => $items, 'done' => true);
    }

    /** Ștergerea: numai după telefon (exact). Numele singur nu ajunge: două persoane pot avea același nume. */
    public static function privacy_erase($email, $page = 1) {
        global $wpdb;
        $keys = self::privacy_keys($email);
        $n = 0;
        foreach (self::privacy_rows($keys, false) as $x) {
            $table = 'telefon' === $x['tabel'] ? self::table_tel() : self::table_ical();
            $n += (int) $wpdb->update($table, array('nume' => '', 'telefon' => '', 'nota' => null), array('id' => (int) $x['row']->id), array('%s', '%s', '%s'), array('%d'));
        }
        $messages = array();
        if (!$keys['telefoane']) {
            $messages[] = 'Rezervări (Zona echipei): nu am găsit un telefon pentru această adresă (din cont sau din comenzi), deci nu am șters nimic acolo. O rezervare la telefon o ștergi din Zona echipei → Rezervări → rezervarea → Șterge de tot.';
        }
        return array('items_removed' => $n > 0, 'items_retained' => false, 'messages' => $messages, 'done' => true);
    }
}
