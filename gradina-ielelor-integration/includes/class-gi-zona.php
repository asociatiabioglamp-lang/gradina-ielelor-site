<?php
/**
 * „Zona echipei”: partea privată a site-ului, cu intrare direct de pe site (căsuța „Administrare” din subsol), fără să se intre în
 * administrarea WordPress. Utilizator + parolă. Adresa: /zona-echipei/ (nu apare în Google, nu se păstrează în memorii intermediare).
 *
 * Ce se poate face aici (după drepturile contului):
 *  - Vouchere (reduceri de 18 luni, cu cod QR de printat): proprietara, managerii de magazin și echipa de vânzări (cu limite și numai pe ale lor);
 *  - Copaci și locuri (pagini publice cu cod QR, cu poză făcută chiar de pe telefon): proprietara, editorii, managerii de magazin;
 *  - Echipă (conturi pentru colegii de la vânzări, limitele lor): numai administratorii.
 *
 * Conturile de vânzări au rolul „Vânzări (Grădina)”: văd numai Zona echipei; administrarea WordPress îi trimite înapoi aici.
 * Nu se trimit emailuri cu parole: parola se arată o singură dată, pe ecran, celui care creează contul.
 */
if (!defined('ABSPATH')) {
    exit;
}

final class GI_Zona {
    const VAR = 'gi_zona';
    const ID_VAR = 'gi_zona_id';
    const BASE = 'zona-echipei';
    const ROLE = 'gi_vanzari';
    const ROLE_RECEPTIE = 'gi_receptie';

    /** @var array<string,string> */
    private static $ctx = array('sec' => '', 'id' => '');

    /** @var array<string,mixed> Mesaj afișat în chiar răspunsul la formular (parolele noi: nu se păstrează nicăieri). */
    private static $inline = array();

    public static function init() {
        add_action('init', array(__CLASS__, 'rewrite'), 6);
        add_action('init', array(__CLASS__, 'roles'), 7);
        add_filter('query_vars', array(__CLASS__, 'query_vars'));
        add_action('template_redirect', array(__CLASS__, 'route'), 2);
        add_filter('template_include', array(__CLASS__, 'template'), 97);
        add_filter('wp_robots', array(__CLASS__, 'robots'));
        add_filter('wpseo_robots', array(__CLASS__, 'robots_text'));
        add_filter('rank_math/frontend/robots', array(__CLASS__, 'robots_array'));
        add_filter('pre_get_document_title', array(__CLASS__, 'document_title'), 99);
        add_filter('body_class', array(__CLASS__, 'body_class'));
        add_action('wp_head', array(__CLASS__, 'no_translate_meta'), 1);
        add_action('wp_loaded', array(__CLASS__, 'maybe_flush'));
        // La „init”, nu la „admin_init”: ecranele care verifică drepturile (articole, fișiere, pagini ale pluginurilor) se opresc cu eroare înainte de „admin_init”.
        add_action('init', array(__CLASS__, 'keep_sales_out_of_admin'), 1);
        add_filter('show_admin_bar', array(__CLASS__, 'hide_admin_bar'));
        add_filter('login_redirect', array(__CLASS__, 'login_redirect'), 10, 3);
        // Parola colegilor de la vânzări o schimbă numai proprietara (hotărâre 15.11.2026): nici prin „Mi-am uitat parola”, nici din profil, nici prin REST.
        add_filter('allow_password_reset', array(__CLASS__, 'block_sales_reset'), 10, 2);
        add_filter('wp_pre_insert_user_data', array(__CLASS__, 'guard_sales_password'), 10, 3);
        add_filter('send_password_change_email', array(__CLASS__, 'no_change_email_for_sales'), 10, 2);
        add_filter('rest_pre_dispatch', array(__CLASS__, 'rest_block_sales_password'), 10, 3);
        add_action('woocommerce_save_account_details_errors', array(__CLASS__, 'account_block_sales_password'), 10, 2);
        add_action('wp_login_failed', array(__CLASS__, 'login_failed'), 9999, 2); // ultimul: alte pluginuri (limitare, jurnal) apucă să numere eșecul înainte de redirecționare
        add_action('wp_enqueue_scripts', array(__CLASS__, 'assets'));
        add_filter('gi_security_headers', array(__CLASS__, 'allow_camera_on_reception'));
    }

    /**
     * Camera e oprită pe tot site-ul (antetul de securitate). Numai pagina Recepție din Zona echipei o primește (camera=(self)): acolo se scanează codul QR.
     * Browserul tot cere permisiunea utilizatorului; fără acest antet nu ar mai întreba deloc.
     */
    public static function allow_camera_on_reception($headers) {
        if (is_array($headers) && self::is_zona() && 'receptie' === (string) get_query_var(self::VAR) && isset($headers['Permissions-Policy'])) {
            $headers['Permissions-Policy'] = str_replace('camera=()', 'camera=(self)', (string) $headers['Permissions-Policy']);
        }
        return $headers;
    }

    /* ---------- Adrese ---------- */

    public static function url($section = '', $id = '') {
        $path = self::BASE . '/' . ('' !== $section ? $section . '/' : '') . ('' !== $id ? $id . '/' : '');
        return home_url('/' . $path);
    }

    public static function rewrite() {
        add_rewrite_rule('^' . self::BASE . '/?$', 'index.php?' . self::VAR . '=acasa', 'top');
        add_rewrite_rule('^' . self::BASE . '/([a-z]+)/?$', 'index.php?' . self::VAR . '=$matches[1]', 'top');
        add_rewrite_rule('^' . self::BASE . '/([a-z]+)/([a-z0-9-]+)/?$', 'index.php?' . self::VAR . '=$matches[1]&' . self::ID_VAR . '=$matches[2]', 'top');
    }

    public static function query_vars($vars) {
        $vars[] = self::VAR;
        $vars[] = self::ID_VAR;
        return $vars;
    }

    /**
     * Pagina cerută e Zona echipei numai dacă a fost recunoscută de regulile noastre de adrese: un parametru ?gi_zona=… pus de cineva
     * pe altă adresă nu o transformă în Zonă (nici nu o scoate din Google, nici nu o ține în afara memoriei).
     */
    public static function is_zona() {
        global $wp;
        return '' !== (string) get_query_var(self::VAR) && isset($wp->matched_rule) && 0 === strpos((string) $wp->matched_rule, '^' . self::BASE);
    }

    /* ---------- Roluri și drepturi ---------- */

    /**
     * Rolul „Vânzări (Grădina)” și drepturile zonei, puse o singură dată la prima rulare a unei versiuni.
     */
    public static function roles() {
        if (get_option('gi_zona_roluri') === GI_VERSION && self::roles_complete()) {
            return;
        }
        $sales = array('read' => true, 'gi_zona' => true, 'gi_vouchere' => true, 'gi_ocupare' => true); // ocuparea pe zile, fără nume și telefoane
        if (!get_role(self::ROLE)) {
            add_role(self::ROLE, 'Vânzări (Grădina)', $sales);
        } else {
            foreach ($sales as $cap => $grant) {
                get_role(self::ROLE)->add_cap($cap, $grant);
            }
        }
        $reception = array('read' => true, 'gi_zona' => true, 'gi_receptie' => true, 'gi_rezervari' => true, 'gi_ocupare' => true);
        if (!get_role(self::ROLE_RECEPTIE)) {
            add_role(self::ROLE_RECEPTIE, 'Recepție (Grădina)', $reception);
        } else {
            foreach ($reception as $cap => $grant) {
                get_role(self::ROLE_RECEPTIE)->add_cap($cap, $grant);
            }
        }
        $grants = array(
            'administrator' => array('gi_zona', 'gi_vouchere', 'gi_vouchere_toate', 'gi_copaci', 'gi_echipa', 'gi_receptie', 'gi_fise_vezi', 'gi_rezervari', 'gi_ocupare', 'gi_rezervari_istoric', 'gi_rezervari_sume', 'gi_rezervari_setari'),
            'shop_manager' => array('gi_zona', 'gi_vouchere', 'gi_vouchere_toate', 'gi_copaci', 'gi_receptie', 'gi_rezervari', 'gi_ocupare', 'gi_rezervari_istoric'), // registrul fișelor (gi_fise_vezi) numai administratorul: „îl vede numai managementul”
            'editor' => array('gi_zona', 'gi_copaci'),
        );
        foreach ($grants as $role => $caps) {
            $r = get_role($role);
            if ($r) {
                foreach ($caps as $cap) {
                    $r->add_cap($cap, true);
                }
            }
        }
        // Registrul fișelor (gi_fise_vezi), sumele rezervărilor și linkurile calendarelor le are numai administratorul: se retrag de la orice alt rol.
        foreach (array('shop_manager', 'editor', self::ROLE, self::ROLE_RECEPTIE) as $other) {
            $r = get_role($other);
            foreach (self::admin_only_caps() as $cap) {
                if ($r && $r->has_cap($cap)) {
                    $r->remove_cap($cap);
                }
            }
        }
        // Vânzări vede numai ocuparea (fără nume și telefoane), nu și lista rezervărilor.
        $r = get_role(self::ROLE);
        if ($r && $r->has_cap('gi_rezervari')) {
            $r->remove_cap('gi_rezervari');
        }
        update_option('gi_zona_roluri', GI_VERSION, true);
    }

    /**
     * Drepturile sunt puse peste tot unde există rolul? (Un rol creat mai târziu, de ex. „manager de magazin” după instalarea WooCommerce,
     * primește drepturile la următoarea cerere, nu abia la următoarea versiune.)
     */
    private static function roles_complete() {
        $sales = get_role(self::ROLE);
        $reception = get_role(self::ROLE_RECEPTIE);
        if (!$sales || !$sales->has_cap('gi_zona') || !$sales->has_cap('gi_ocupare') || $sales->has_cap('gi_rezervari') || !$reception || !$reception->has_cap('gi_receptie') || !$reception->has_cap('gi_rezervari')) {
            return false;
        }
        foreach (array('administrator', 'shop_manager', 'editor') as $name) {
            $r = get_role($name);
            if ($r && (!$r->has_cap('gi_zona') || ('editor' !== $name && (!$r->has_cap('gi_receptie') || !$r->has_cap('gi_rezervari'))))) {
                return false;
            }
            if ($r && 'administrator' === $name && !$r->has_cap('gi_rezervari_setari')) {
                return false;
            }
            foreach (self::admin_only_caps() as $cap) {
                if ($r && 'administrator' !== $name && $r->has_cap($cap)) {
                    return false; // drepturile acestea rămân numai administratorului
                }
            }
        }
        foreach (array($sales, $reception) as $team_role) {
            foreach (self::admin_only_caps() as $cap) {
                if ($team_role->has_cap($cap)) {
                    return false; // nici rolurile de echipă nu le au
                }
            }
        }
        return true;
    }

    /** Drepturile numai ale administratorului: registrul fișelor, sumele rezervărilor, linkurile calendarelor Airbnb și Booking. */
    public static function admin_only_caps() {
        return array('gi_fise_vezi', 'gi_rezervari_sume', 'gi_rezervari_setari');
    }

    /**
     * Cont de vânzări: are rolul „Vânzări (Grădina)” și nimic mai mult (nu poate edita conținut). Aceste conturi nu intră în administrare.
     */
    public static function is_sales_only($user) {
        return $user instanceof WP_User && self::roles_has_team((array) $user->roles) && !$user->has_cap('edit_posts');
    }

    /** Rolurile conturilor de echipă create din Zonă: „Vânzări (Grădina)” și „Recepție (Grădina)”. */
    public static function team_roles() {
        return array(self::ROLE, self::ROLE_RECEPTIE);
    }

    public static function roles_has_team($roles) {
        return (bool) array_intersect((array) $roles, self::team_roles());
    }

    public static function role_label($roles) {
        $roles = (array) $roles;
        $labels = array();
        if (in_array(self::ROLE, $roles, true)) {
            $labels[] = 'Vânzări';
        }
        if (in_array(self::ROLE_RECEPTIE, $roles, true)) {
            $labels[] = 'Recepție';
        }
        return implode(' + ', $labels);
    }

    public static function keep_sales_out_of_admin() {
        if (!is_admin() || !is_user_logged_in() || wp_doing_ajax() || !self::is_sales_only(wp_get_current_user())) {
            return;
        }
        wp_safe_redirect(self::url());
        exit;
    }

    /**
     * „Mi-am uitat parola” nu merge pentru conturile de vânzări: parola nouă o dă proprietara (Echipă → Parolă nouă).
     */
    public static function block_sales_reset($allow, $user_id) {
        $user = get_userdata((int) $user_id);
        if ($user && self::roles_has_team((array) $user->roles)) {
            return new WP_Error('gi_parola_proprietara', 'Parola contului tău o schimbă numai proprietara. Cere-i una nouă.');
        }
        return $allow;
    }

    /**
     * Un cont de vânzări nu-și poate schimba parola nici prin profil, Contul meu sau REST: la orice modificare făcută de altcineva decât un
     * administrator, parola rămâne cea veche. (Parolele pe care le dă proprietara trec prin wp_set_password, deci nu sunt oprite.)
     */
    public static function guard_sales_password($data, $update, $user_id) {
        if (!$update || !$user_id || !isset($data['user_pass'])) {
            return $data;
        }
        $user = get_userdata((int) $user_id);
        if ($user && self::roles_has_team((array) $user->roles) && !current_user_can('gi_echipa')) {
            $data['user_pass'] = $user->user_pass;
        }
        return $data;
    }

    private static function is_sales_id($user_id) {
        $user = get_userdata((int) $user_id);
        return $user && self::roles_has_team((array) $user->roles);
    }

    /**
     * Nu se trimite emailul „Parola a fost schimbată” când schimbarea a fost oprită (contul de vânzări).
     */
    public static function no_change_email_for_sales($send, $user) {
        $id = is_array($user) && isset($user['ID']) ? (int) $user['ID'] : 0;
        return $id && self::is_sales_id($id) && !current_user_can('gi_echipa') ? false : $send;
    }

    /**
     * REST: un cont de vânzări care încearcă să-și schimbe parola primește o eroare clară (nu un „succes” fără efect).
     */
    public static function rest_block_sales_password($result, $server, $request) {
        if (null !== $result || !is_user_logged_in() || !in_array($request->get_method(), array('POST', 'PUT', 'PATCH'), true)) {
            return $result;
        }
        if (1 === preg_match('#^/wp/v2/users/(me|\d+)$#', (string) $request->get_route(), $m) && isset($request['password'])) {
            $uid = 'me' === $m[1] ? get_current_user_id() : (int) $m[1];
            if (self::is_sales_id($uid) && !current_user_can('gi_echipa')) {
                return new WP_Error('gi_parola_proprietara', 'Parola contului o schimbă numai proprietara.', array('status' => 403));
            }
        }
        return $result;
    }

    /**
     * Contul meu (WooCommerce): același lucru, cu mesaj pe pagină.
     */
    public static function account_block_sales_password($errors, $user) {
        if (is_object($user) && !empty($user->ID) && self::is_sales_id($user->ID) && !current_user_can('gi_echipa') && !empty($_POST['password_1'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            $errors->add('gi_parola_proprietara', 'Parola contului tău o schimbă numai proprietara. Cere-i una nouă.');
        }
    }

    public static function hide_admin_bar($show) {
        return self::is_sales_only(wp_get_current_user()) ? false : $show;
    }

    public static function login_redirect($redirect_to, $requested, $user) {
        if ($user instanceof WP_User && self::is_sales_only($user)) {
            $base = self::url();
            $ok = 0 === strpos((string) $redirect_to, $base) && false === strpos(rawurldecode((string) $redirect_to), '..'); // fără „..”: nu se iese din Zonă
            return $ok ? $redirect_to : $base; // colegul de la vânzări ajunge numai în Zonă
        }
        return $redirect_to;
    }

    /**
     * Autentificare greșită din formularul de pe site: înapoi în Zona echipei, cu un mesaj, nu pe wp-login.php.
     */
    public static function login_failed($username, $error = null) {
        $ref = isset($_SERVER['HTTP_REFERER']) ? (string) wp_unslash($_SERVER['HTTP_REFERER']) : '';
        if ('' === $ref || false === strpos($ref, '/' . self::BASE . '/')) {
            return;
        }
        wp_safe_redirect(add_query_arg('eroare', '1', self::url()));
        exit;
    }

    /* ---------- Cereri ---------- */

    public static function robots($robots) {
        if (self::is_zona()) {
            $robots['noindex'] = true;
            $robots['nofollow'] = true;
            $robots['noarchive'] = true;
        }
        return $robots;
    }

    public static function robots_text($robots) {
        return self::is_zona() ? 'noindex, nofollow' : $robots;
    }

    public static function robots_array($robots) {
        return self::is_zona() ? array('index' => 'noindex', 'follow' => 'nofollow') : $robots;
    }

    public static function document_title($title) {
        return self::is_zona() ? 'Zona echipei | ' . get_bloginfo('name') : $title;
    }

    public static function template($template) {
        if (self::is_zona()) {
            return GI_PATH . 'templates/zona-page.php';
        }
        return $template;
    }

    public static function body_class($classes) {
        if (self::is_zona()) {
            $classes[] = 'gi-one-page'; // aceleași reguli de pagină ca restul site-ului (steagul de limbă, bara de administrare)
            $classes[] = 'gi-page-zona';
            $classes[] = 'notranslate'; // traducerea automată (Google, steagul de limbă) nu trebuie să trimită numele și datele turiștilor la un serviciu extern
        }
        return $classes;
    }

    /** Spune browserelor și traducătoarelor să nu traducă (adică să nu trimită la Google) conținutul Zonei. */
    public static function no_translate_meta() {
        if (self::is_zona()) {
            echo '<meta name="google" content="notranslate">' . "\n";
        }
    }

    /**
     * Adresele noi (/zona-echipei/...) au nevoie de regulile de adrese reîncărcate o dată, la prima rulare a unei versiuni noi.
     */
    public static function maybe_flush() {
        if (get_option('gi_zona_rewrite') !== GI_VERSION) {
            flush_rewrite_rules(false);
            update_option('gi_zona_rewrite', GI_VERSION, true);
        }
    }

    public static function assets() {
        if (!self::is_zona()) {
            return;
        }
        wp_enqueue_style('gi-one-page', gi_asset_url('css/site.css'), array(), GI_VERSION);
        wp_enqueue_style('gi-pages', gi_asset_url('css/pages.css'), array('gi-one-page'), GI_VERSION);
        wp_enqueue_style('gi-content-page', gi_asset_url('css/content-page.css'), array('gi-pages'), GI_VERSION); // antetul de pagină (titlu pe cer senin)
        wp_enqueue_style('gi-zona', gi_asset_url('css/zona.css'), array('gi-content-page'), GI_VERSION);
        wp_enqueue_script('gi-one-page', gi_asset_url('js/site.js'), array(), GI_VERSION, true);
        if ('receptie' === self::$ctx['sec'] && is_user_logged_in() && current_user_can('gi_receptie')) {
            wp_enqueue_script('gi-scanare', gi_asset_url('js/scanare.js'), array(), GI_VERSION, true);
        }
        if (in_array(self::$ctx['sec'], array('copaci', 'harta'), true) && is_user_logged_in() && current_user_can('gi_copaci')) {
            wp_enqueue_style('gi-harta', gi_asset_url('css/harta.css'), array('gi-zona'), GI_VERSION);
            wp_enqueue_script('gi-harta-editor', gi_asset_url('js/harta-editor.js'), array(), GI_VERSION, true);
            wp_enqueue_script('gi-scris', gi_asset_url('js/scris.js'), array(), GI_VERSION, true);
        }
        if ('fisa' === self::$ctx['sec'] && is_user_logged_in() && current_user_can('gi_receptie')) {
            wp_enqueue_script('gi-mrz', gi_asset_url('js/mrz.js'), array(), GI_VERSION, true);
            wp_enqueue_script('gi-fisa', gi_asset_url('js/fisa.js'), array('gi-mrz'), GI_VERSION, true);
        }
        if ('rezervari' === self::$ctx['sec'] && is_user_logged_in() && (current_user_can('gi_rezervari') || current_user_can('gi_ocupare'))) {
            wp_enqueue_script('gi-rezervari', gi_asset_url('js/rezervari.js'), array(), GI_VERSION, true);
        }
        if (is_user_logged_in() && current_user_can('gi_zona')) {
            wp_enqueue_script('gi-qrcode', gi_asset_url('js/vendor/qrcode.js'), array(), GI_VERSION, true);
            wp_enqueue_script('gi-admin-qr', gi_asset_url('js/admin-qr.js'), array('gi-qrcode'), GI_VERSION, true);
        }
    }

    public static function flash($data) {
        set_transient('gi_zona_f_' . get_current_user_id(), $data, 300);
    }

    private static function take_flash() {
        $key = 'gi_zona_f_' . get_current_user_id();
        $data = get_transient($key);
        if ($data) {
            delete_transient($key);
        }
        return is_array($data) ? $data : array();
    }

    public static function go($section = '', $id = '') {
        wp_safe_redirect(self::url($section, $id));
        exit;
    }

    public static function posted($key) {
        return isset($_POST[$key]) && is_scalar($_POST[$key]) ? wp_unslash($_POST[$key]) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    }

    /**
     * Verifică codul de siguranță al formularului. Fără el (pagină expirată) nu se face nimic.
     */
    public static function check($action, $back_section, $back_id = '', $field = '_gi_nonce') {
        $nonce = sanitize_text_field((string) self::posted($field));
        if (!wp_verify_nonce($nonce, 'gi_zona_' . $action)) {
            self::flash(array('errors' => array('Pagina a expirat. Încearcă din nou.')));
            self::go($back_section, $back_id);
        }
    }

    public static function deny($section = '') {
        self::flash(array('errors' => array('Nu ai voie să faci asta cu acest cont.')));
        self::go($section);
    }

    public static function route() {
        if (!self::is_zona()) {
            return;
        }
        global $wp_query;
        $wp_query->is_404 = false;
        status_header(200);
        nocache_headers();
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
        do_action('litespeed_control_set_nocache', 'Zona echipei'); // LiteSpeed Cache (folosit pe site) nu păstrează pagina
        header('X-LiteSpeed-Cache-Control: no-cache');
        $sec = sanitize_key((string) get_query_var(self::VAR));
        $id = sanitize_title((string) get_query_var(self::ID_VAR));
        if (!in_array($sec, array('acasa', 'vouchere', 'copaci', 'harta', 'echipa', 'istoric', 'receptie', 'fisa', 'registru', 'tipar', 'rezervari'), true)) {
            self::go();
        }
        self::$ctx = array('sec' => $sec, 'id' => $id);
        if (!is_user_logged_in() || !current_user_can('gi_zona')) {
            return; // se arată formularul de autentificare sau „contul nu are acces”
        }
        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
        if ('POST' === $method && empty($_POST) && !empty($_SERVER['CONTENT_LENGTH'])) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            // Un fișier peste limita serverului: PHP aruncă tot formularul (și textul scris), nu doar poza. Spunem clar ce s-a întâmplat.
            self::flash(array('errors' => array('Fișierul (poza sau documentul) e prea mare (poza: maximum ' . self::photo_limit() . ') și nu s-a putut trimite, iar textul scris nu s-a păstrat. Alege un fișier mai mic și scrie din nou.')));
            self::go($sec, $id);
        }
        if ('GET' === $method && 'rezervari' === $sec && isset($_GET['gi_rz_versiune']) && class_exists('GI_Rezervari_Panou')) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            GI_Rezervari_Panou::version_json(); // „s-a schimbat ceva?”: numai citire, fără cod de siguranță (nu schimbă nimic)
        }
        if ('POST' === $method) {
            self::handle_post($sec, $id);
            if (!empty(self::$inline)) {
                return; // răspuns afișat direct (conține o parolă): nu trece prin baza de date
            }
        }
        if ('tipar' === $sec) {
            self::print_sheet();
        }
    }

    private static function handle_post($sec, $id) {
        $action = sanitize_key((string) self::posted('gi_actiune'));
        if ('vouchere' === $sec && 'genereaza' === $action) {
            self::post_voucher();
        } elseif ('vouchere' === $sec && 'sterge' === $action) {
            self::post_voucher_delete();
        } elseif ('copaci' === $sec && 'salveaza' === $action) {
            self::post_place($id);
        } elseif ('harta' === $sec && in_array($action, array('salveaza', 'scoate'), true)) {
            GI_Harta::handle_post($action);
        } elseif ('echipa' === $sec && in_array($action, array('adauga', 'parola', 'elimina', 'limite'), true)) {
            self::post_team($action);
        } elseif (in_array($sec, array('fisa', 'registru'), true) && class_exists('GI_Fise')) {
            GI_Fise::handle_post($sec, $id, $action);
        } elseif ('rezervari' === $sec && class_exists('GI_Rezervari_Panou')) {
            GI_Rezervari_Panou::handle_post($id, $action);
        }
        if (!empty(self::$inline)) {
            return; // parola nouă se arată chiar în acest răspuns, nu după o redirecționare
        }
        self::go($sec, $id);
    }

    /* ---------- Vouchere ---------- */

    private static function post_voucher() {
        self::check('genereaza', 'vouchere');
        if (!current_user_can('gi_vouchere') || !class_exists('GI_Vouchere') || !class_exists('WooCommerce')) {
            self::deny('vouchere');
        }
        $type = 'procent' === sanitize_key((string) self::posted('tip')) ? 'procent' : 'suma';
        $value = (float) str_replace(',', '.', sanitize_text_field((string) self::posted('valoare')));
        $count = absint(self::posted('numar'));
        $result = GI_Vouchere::create_batch($type, $value, $count, sanitize_text_field((string) self::posted('prefix')), sanitize_text_field((string) self::posted('nota')), get_current_user_id());
        self::flash(array('errors' => $result['errors'], 'vouchere' => $result['ids']));
        self::go('vouchere');
    }

    /**
     * Șterge voucherele alese (numai management, numai cele nefolosite). Cererea vine din lista de vouchere, cu un cod de siguranță separat.
     */
    private static function post_voucher_delete() {
        self::check('sterge', 'vouchere', '', '_gi_nonce_sterge');
        if (!class_exists('GI_Vouchere') || !class_exists('WooCommerce') || !(current_user_can('gi_vouchere_toate') || current_user_can('manage_woocommerce'))) {
            self::deny('vouchere');
        }
        $ids = isset($_POST['ids']) ? array_map('absint', (array) wp_unslash($_POST['ids'])) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $ids = array_slice(array_values(array_filter(array_unique($ids))), 0, 200);
        if (!$ids) {
            self::flash(array('errors' => array('Alege cel puțin un voucher de șters.')));
            self::go('vouchere');
        }
        $r = GI_Vouchere::delete_vouchers($ids, get_current_user_id());
        $errors = array();
        if ($r['folosite']) {
            $errors[] = $r['folosite'] . ($r['folosite'] === 1 ? ' voucher nu s-a șters: e deja folosit' : ' vouchere nu s-au șters: sunt deja folosite') . ' (rămân ca dovadă a reducerii).';
        }
        if ($r['refuzate']) {
            $errors[] = $r['refuzate'] . ($r['refuzate'] === 1 ? ' voucher nu s-a putut șterge.' : ' vouchere nu s-au putut șterge.');
        }
        $kept = GI_Vouchere::trash_days();
        $tail = $kept > 0 ? ' Nu se mai pot folosi. Un administrator le poate readuce ' . $kept . ' de zile din WooCommerce → Marketing → Cupoane → Coș.' : ' Nu se mai pot folosi (au fost șterse definitiv: coșul e dezactivat pe acest site).';
        $ok = $r['sterse'] ? ($r['sterse'] === array_slice($r['sterse'], 0, 1) ? 'Am șters voucherul ' . $r['sterse'][0] . '.' : 'Am șters ' . count($r['sterse']) . ' vouchere.') . $tail : '';
        self::flash(array('ok' => $ok, 'errors' => $errors));
        self::go('vouchere');
    }

    /* ---------- Copaci și locuri ---------- */

    private static function photo_limit() {
        return size_format(min(8 * MB_IN_BYTES, wp_max_upload_size()));
    }

    private static function upload_photo($post_id, $alt) {
        if (empty($_FILES['foto']) || !is_array($_FILES['foto']) || UPLOAD_ERR_NO_FILE === (int) $_FILES['foto']['error']) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return '';
        }
        if (UPLOAD_ERR_OK !== (int) $_FILES['foto']['error'] || (int) $_FILES['foto']['size'] > min(8 * MB_IN_BYTES, wp_max_upload_size())) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return 'Poza nu s-a putut încărca (maximum ' . self::photo_limit() . '). Încearcă din nou, cu o poză mai mică.';
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        $mimes = array('jpg|jpeg|jpe' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp');
        $att = media_handle_upload('foto', $post_id, array(), array('test_form' => false, 'mimes' => $mimes));
        if (is_wp_error($att)) {
            return 'Poza nu a fost acceptată: alege o poză JPG, PNG sau WebP.';
        }
        set_post_thumbnail($post_id, $att);
        return '';
    }

    /** Documentul PDF al unui loc: încărcare (cu confirmarea că are sigla și numele Grădinii) sau ștergere. Întoarce un mesaj de eroare sau ''. */
    private static function handle_pdf($post_id) {
        $old = (int) get_post_meta($post_id, '_gi_pdf', true);
        // Se șterge numai un document care chiar e al acestui loc (atașat lui și PDF), nu orice număr din meta.
        $own_old = $old && 'attachment' === get_post_type($old) && (int) wp_get_post_parent_id($old) === (int) $post_id && 'application/pdf' === get_post_mime_type($old);
        $has_new = !empty($_FILES['pdf']) && is_array($_FILES['pdf']) && UPLOAD_ERR_NO_FILE !== (int) $_FILES['pdf']['error']; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!$has_new) {
            if (self::posted('pdf_sterge') && $old) {
                if ($own_old) {
                    wp_delete_attachment($old, true);
                }
                delete_post_meta($post_id, '_gi_pdf');
            }
            return '';
        }
        $limit = min(15 * MB_IN_BYTES, wp_max_upload_size());
        if (UPLOAD_ERR_OK !== (int) $_FILES['pdf']['error'] || (int) $_FILES['pdf']['size'] > $limit) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
            return 'Documentul nu s-a putut încărca (PDF, maximum ' . size_format($limit) . ').';
        }
        if (!self::posted('pdf_sigla')) {
            return 'Documentul nu s-a încărcat: bifează că are sigla și numele Grădinii Ielelor (regula de bază: tot ce descarcă clienții poartă sigla și numele).';
        }
        $tmp = (string) $_FILES['pdf']['tmp_name']; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $head = is_readable($tmp) ? (string) file_get_contents($tmp, false, null, 0, 5) : '';
        $name = isset($_FILES['pdf']['name']) ? (string) $_FILES['pdf']['name'] : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ('%PDF-' !== $head || 'pdf' !== strtolower((string) pathinfo($name, PATHINFO_EXTENSION))) {
            return 'Documentul nu a fost acceptat: alege un fișier PDF.';
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        $att = media_handle_upload('pdf', $post_id, array('post_title' => get_the_title($post_id) . ' (fișă PDF)'), array('test_form' => false, 'mimes' => array('pdf' => 'application/pdf')));
        if (is_wp_error($att)) {
            return 'Documentul nu a fost acceptat: alege un fișier PDF.';
        }
        if ($own_old) {
            wp_delete_attachment($old, true); // documentul vechi nu mai trebuie (numai după ce cel nou a fost acceptat)
        }
        update_post_meta($post_id, '_gi_pdf', (int) $att);
        return '';
    }

    private static function post_place($id) {
        self::check('salveaza', 'copaci', $id);
        if (!current_user_can('gi_copaci')) {
            self::deny('copaci');
        }
        $existing = null;
        if ('nou' !== $id) {
            $existing = get_post((int) $id);
            if (!$existing || GI_Puncte::TYPE !== $existing->post_type) {
                self::flash(array('errors' => array('Locul nu există.')));
                self::go('copaci');
            }
        }
        $title = sanitize_text_field((string) self::posted('titlu'));
        if ('' === $title) {
            self::flash(array('errors' => array('Scrie titlul locului (de ex. „Stejarul bătrân”).')));
            self::go('copaci', $id);
        }
        $args = array(
            'post_type' => GI_Puncte::TYPE,
            'post_title' => $title,
            'post_content' => GI_Text::clean_for_save((string) self::posted('text')),
            'post_excerpt' => sanitize_text_field((string) self::posted('rezumat')),
            'post_status' => self::posted('publica') ? 'publish' : 'draft',
        );
        if ($existing) {
            $args['ID'] = $existing->ID;
            $post_id = wp_update_post(wp_slash($args), true);
        } else {
            $args['post_author'] = get_current_user_id();
            $post_id = wp_insert_post(wp_slash($args), true);
        }
        if (is_wp_error($post_id) || !$post_id) {
            self::flash(array('errors' => array('Nu s-a putut salva. Încearcă din nou.')));
            self::go('copaci', $id);
        }
        update_post_meta($post_id, '_gi_tip', GI_Puncte::sanitize_type((string) self::posted('tip')));
        update_post_meta($post_id, '_gi_stiintific', sanitize_text_field((string) self::posted('stiintific')));
        $alt = sanitize_text_field((string) self::posted('alt'));
        if (isset($_POST['poz_x'])) { // formularul are planul (altfel pozițiile existente rămân neatinse)
            GI_Harta::save_position($post_id, self::posted('poz_x'), self::posted('poz_y'));
        }
        $problem = self::upload_photo($post_id, $alt);
        $problem_pdf = self::handle_pdf($post_id);
        if ('' === $problem) {
            $problem = $problem_pdf;
        } elseif ('' !== $problem_pdf) {
            $problem .= ' ' . $problem_pdf;
        }
        if ('' === $problem && has_post_thumbnail($post_id)) { // și un text gol: proprietara poate șterge „ce se vede în poză”
            update_post_meta(get_post_thumbnail_id($post_id), '_wp_attachment_image_alt', $alt);
        }
        if (class_exists('GI_Istoric')) {
            GI_Istoric::log($existing ? 'loc_modificat' : 'loc_creat', (string) $post_id, array('titlu' => $title, 'status' => $args['post_status']));
        }
        self::flash(array('ok' => 'Salvat.', 'errors' => '' !== $problem ? array($problem) : array()));
        self::go('copaci', (string) $post_id);
    }

    /* ---------- Echipă ---------- */

    /**
     * Parola dată de proprietară (sau generată, dacă lasă câmpul gol). Întoarce array(parola, eroare).
     *
     * @return array{0:string,1:string}
     */
    private static function chosen_password($field, $login, $email) {
        $typed = (string) self::posted($field);
        if ('' === $typed) {
            return array(wp_generate_password(16, false), '');
        }
        if (strlen($typed) < 12) {
            return array('', 'Parola trebuie să aibă cel puțin 12 caractere (sau lasă câmpul gol și se generează una).');
        }
        if (strlen($typed) > 128 || preg_match('/[\x00-\x1F\x7F]/', $typed)) {
            return array('', 'Parola are caractere nepermise sau e prea lungă (cel mult 128).');
        }
        if (0 === strcasecmp($typed, (string) $login) || ('' !== (string) $email && 0 === strcasecmp($typed, (string) $email))) {
            return array('', 'Parola nu poate fi la fel cu utilizatorul sau cu emailul.');
        }
        $lower = strtolower($typed);
        $local = strtolower((string) strstr((string) $email, '@', true));
        $obvious = array('gradina', 'ielelor', 'parola', 'password', 'bioglamp', strtolower((string) $login));
        if ('' !== $local && strlen($local) >= 4) {
            $obvious[] = $local;
        }
        foreach ($obvious as $word) {
            if (strlen($word) >= 4 && false !== strpos($lower, $word)) {
                return array('', 'Parola e prea ușor de ghicit: nu folosi numele Grădinii, „parola”, utilizatorul sau emailul. Apasă „Generează” pentru una bună.');
            }
        }
        if (1 === preg_match('/^(.)\1+$/u', $typed) || 1 === preg_match('/^[0-9]+$/', $typed)) {
            return array('', 'Parola e prea ușor de ghicit (aceleași caractere sau numai cifre). Apasă „Generează” pentru una bună.');
        }
        return array($typed, '');
    }

    private static function unique_login($email) {
        $base = sanitize_user(strstr($email, '@', true), true);
        $base = '' !== $base ? $base : 'colegul';
        $login = $base;
        for ($i = 2; username_exists($login) && $i < 100; $i++) {
            $login = $base . $i;
        }
        return $login;
    }

    private static function post_team($action) {
        self::check('echipa_' . $action, 'echipa');
        if (!current_user_can('gi_echipa')) {
            self::deny('');
        }
        if ('limite' === $action) {
            update_option('gi_zona_limite', array(
                'procent' => max(0, min(100, (float) str_replace(',', '.', sanitize_text_field((string) self::posted('lim_procent'))))),
                'suma' => max(0, (float) str_replace(',', '.', sanitize_text_field((string) self::posted('lim_suma')))),
                'numar' => max(0, min(100, absint(self::posted('lim_numar')))),
            ), false);
            if (class_exists('GI_Istoric') && class_exists('GI_Vouchere')) {
                $now = GI_Vouchere::limits();
                GI_Istoric::log('cont_limite', 'limite', array('procent' => $now['procent'], 'suma' => $now['suma'], 'numar' => $now['numar']));
            }
            self::flash(array('ok' => 'Limitele au fost salvate.'));
            self::go('echipa');
        }
        if ('adauga' === $action) {
            $name = sanitize_text_field((string) self::posted('nume'));
            $email = sanitize_email((string) self::posted('email'));
            $role = 'receptie' === sanitize_key((string) self::posted('rol')) ? self::ROLE_RECEPTIE : self::ROLE;
            if ('' === $name || !is_email($email)) {
                self::flash(array('errors' => array('Scrie numele și un email valid.')));
                self::go('echipa');
            }
            $existing_id = email_exists($email);
            if ($existing_id) {
                $old = get_userdata($existing_id);
                $old_roles = $old ? (array) $old->roles : array();
                if ($old && !empty($old_roles) && !self::roles_has_team($old_roles) && !$old->has_cap('edit_posts') && !array_diff($old_roles, array('customer', 'subscriber'))) {
                    // Un cont de client (cineva din echipă care a rezervat și el): primește și rolul de vânzări, cu aceeași parolă ca până acum.
                    $old->add_role($role);
                    if (class_exists('GI_Istoric')) {
                        GI_Istoric::log('cont_rol', $old->user_login, array('nume' => $old->display_name, 'utilizator' => $old->user_login));
                    }
                    self::flash(array('ok' => 'Contul exista deja (cont de client): ' . $old->display_name . ' (' . $old->user_login . '). Are acum acces la Zonă și intră cu parola lui obișnuită. De acum, parola lui o schimbi numai tu (Parolă nouă), inclusiv pentru contul de client.'));
                    self::go('echipa');
                }
                if ($old && self::roles_has_team($old_roles)) {
                    self::flash(array('errors' => array('Acest coleg e deja în echipă.')));
                    self::go('echipa');
                }
                if ($old && empty($old_roles)) {
                    // Un cont căruia i s-a scos accesul înainte (rămas fără rol): îl reactivăm, cu o parolă nouă.
                    list($pass, $perr) = self::chosen_password('parola', $old->user_login, $email);
                    if ('' !== $perr) {
                        self::flash(array('errors' => array($perr)));
                        self::go('echipa');
                    }
                    $old->set_role($role);
                    wp_set_password(wp_slash($pass), $old->ID); // WordPress compară la intrare parola cu „bare de escape” (ca în $_POST): o salvăm la fel, ca și cele cu \\ sau ghilimele să intre
                    WP_Session_Tokens::get_instance($old->ID)->destroy_all();
                    if (class_exists('GI_Istoric')) {
                        GI_Istoric::log('cont_reactivat', $old->user_login, array('nume' => $old->display_name, 'utilizator' => $old->user_login));
                    }
                    self::$inline = array('ok' => 'Accesul a fost reactivat.', 'cont' => array('name' => $old->display_name, 'login' => $old->user_login, 'pass' => $pass));
                    return;
                }
                self::flash(array('errors' => array('Există deja un cont cu acest email.')));
                self::go('echipa');
            }
            $typed_login = sanitize_user((string) self::posted('login'), true);
            if ('' !== $typed_login) {
                if (strlen($typed_login) < 3 || strlen($typed_login) > 60 || !validate_username($typed_login)) {
                    self::flash(array('errors' => array('Utilizatorul trebuie să aibă 3–60 de caractere: litere, cifre, punct, cratimă sau liniuță de subliniere.')));
                    self::go('echipa');
                }
                if (username_exists($typed_login)) {
                    self::flash(array('errors' => array('Utilizatorul „' . $typed_login . '” există deja. Alege altul.')));
                    self::go('echipa');
                }
            }
            $login = '' !== $typed_login ? $typed_login : self::unique_login($email);
            list($pass, $perr) = self::chosen_password('parola', $login, $email);
            if ('' !== $perr) {
                self::flash(array('errors' => array($perr)));
                self::go('echipa');
            }
            // Contul se creează cu o parolă provizorie, apoi se pune exact parola aleasă (wp_set_password o ia ca atare, fără alte prelucrări).
            $uid = wp_insert_user(array('user_login' => $login, 'user_email' => $email, 'user_pass' => wp_generate_password(24, true, true), 'display_name' => $name, 'first_name' => $name, 'role' => $role));
            if (is_wp_error($uid)) {
                self::flash(array('errors' => array('Contul nu s-a putut crea. Încearcă din nou.')));
                self::go('echipa');
            }
            wp_set_password(wp_slash($pass), $uid); // la fel ca mai sus
            if (class_exists('GI_Istoric')) {
                GI_Istoric::log('cont_creat', $login, array('nume' => $name, 'utilizator' => $login, 'rol' => self::role_label(array($role))));
            }
            self::$inline = array('ok' => 'Contul a fost creat.', 'cont' => array('name' => $name, 'login' => $login, 'pass' => $pass));
            return;
        }
        $uid = absint(self::posted('utilizator'));
        $user = $uid ? get_userdata($uid) : false;
        if (!$user || !self::roles_has_team((array) $user->roles) || $user->has_cap('edit_posts') || (int) $uid === get_current_user_id()) {
            self::flash(array('errors' => array('Acest cont nu se poate modifica de aici.')));
            self::go('echipa');
        }
        if ('parola' === $action) {
            list($pass, $perr) = self::chosen_password('parola_noua', $user->user_login, $user->user_email);
            if ('' !== $perr) {
                self::flash(array('errors' => array($perr)));
                self::go('echipa');
            }
            wp_set_password(wp_slash($pass), $uid); // la fel ca mai sus
            WP_Session_Tokens::get_instance($uid)->destroy_all();
            if (class_exists('GI_Istoric')) {
                GI_Istoric::log('cont_parola', $user->user_login, array('nume' => $user->display_name, 'utilizator' => $user->user_login));
            }
            self::$inline = array('ok' => 'Parola a fost schimbată.', 'cont' => array('name' => $user->display_name, 'login' => $user->user_login, 'pass' => $pass));
            return;
        } else {
            foreach (self::team_roles() as $team_role) {
                $user->remove_role($team_role); // numai rolurile de echipă; alte roluri ale contului (dacă are) rămân
            }
            if (class_exists('GI_Istoric')) {
                GI_Istoric::log('cont_scos', $user->user_login, array('nume' => $user->display_name, 'utilizator' => $user->user_login));
            }
            WP_Session_Tokens::get_instance($uid)->destroy_all();
            self::flash(array('ok' => 'Accesul lui ' . $user->display_name . ' a fost scos.'));
        }
        self::go('echipa');
    }

    /* ---------- Printare ---------- */

    private static function print_sheet() {
        $kind = isset($_GET['tip']) ? sanitize_key(wp_unslash($_GET['tip'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $nonce = isset($_GET['_gi_nonce']) ? sanitize_text_field(wp_unslash($_GET['_gi_nonce'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!wp_verify_nonce($nonce, 'gi_zona_tipar')) {
            wp_die('Linkul a expirat. Închide această filă și apasă din nou „Printează”.', '', array('response' => 403));
        }
        if (('vouchere' === $kind && !current_user_can('gi_vouchere')) || (in_array($kind, array('copaci', 'ghid'), true) && !current_user_can('gi_copaci')) || !in_array($kind, array('vouchere', 'copaci', 'ghid'), true)) {
            wp_die('Nu ai voie să faci asta.', '', array('response' => 403));
        }
        $ids = isset($_GET['ids']) ? array_map('absint', (array) wp_unslash($_GET['ids'])) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $ids = array_slice(array_values(array_filter(array_unique($ids))), 0, 200);
        $size = isset($_GET['size']) ? absint(wp_unslash($_GET['size'])) : 6; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $size = in_array($size, array(4, 6, 8, 10), true) ? $size : 6;
        $tiles = array();
        if ('vouchere' === $kind) {
            $tiles = class_exists('GI_Vouchere') ? GI_Vouchere::print_tiles($ids) : array();
        } elseif ('ghid' === $kind) {
            // Codul QR al ghidului întreg (pagina hărții): se printează ca plăcuță, cu sigla și numele Grădinii Ielelor.
            $tiles[] = array('url' => GI_Harta::qr_url(), 'title' => 'Harta și ghidul Grădinii', 'note' => 'Scanează și vezi ce poți vizita și unde ești', 'foot' => preg_replace('#^https?://#', '', GI_Harta::url()), 'brand' => true);
        } else {
            foreach ($ids as $pid) {
                $p = get_post($pid);
                if ($p && GI_Puncte::TYPE === $p->post_type && 'publish' === $p->post_status) {
                    $tiles[] = array('url' => GI_Puncte::qr_url($p), 'title' => get_the_title($p), 'note' => 'Scanează și afli mai multe', 'foot' => preg_replace('#^https?://#', '', get_permalink($p)), 'brand' => true);
                }
            }
        }
        GI_Puncte::render_print($tiles, $size);
    }

    public static function print_url($kind, $ids, $size = 8) {
        return add_query_arg(array('tip' => $kind, 'ids' => array_map('intval', (array) $ids), 'size' => $size, '_gi_nonce' => wp_create_nonce('gi_zona_tipar')), self::url('tipar'));
    }

    /* ---------- Afișare ---------- */

    public static function nonce_field($action) {
        return '<input type="hidden" name="_gi_nonce" value="' . esc_attr(wp_create_nonce('gi_zona_' . $action)) . '">';
    }

    private static function title_for($sec) {
        $titles = array('acasa' => 'Zona echipei', 'vouchere' => 'Vouchere', 'copaci' => 'Copaci și locuri', 'harta' => 'Harta Grădinii', 'echipa' => 'Echipă', 'istoric' => 'Istoric', 'receptie' => 'Recepție', 'fisa' => 'Fișa de cazare', 'registru' => 'Registrul fișelor', 'tipar' => 'Printare', 'rezervari' => 'Rezervări');
        return isset($titles[$sec]) ? $titles[$sec] : 'Zona echipei';
    }

    public static function page_title() {
        return self::title_for(self::$ctx['sec']);
    }

    public static function section() {
        return self::$ctx['sec'];
    }

    public static function render() {
        $flash = array_merge(self::take_flash(), self::$inline);
        if (!is_user_logged_in()) {
            self::view_login();
            return;
        }
        if (!current_user_can('gi_zona')) {
            echo '<div class="gi-zona-card"><h2>Contul acesta nu are acces aici</h2><p>Zona echipei e numai pentru echipa Grădinii. Dacă ar trebui să ai acces, cere-i proprietarei să-ți dea un cont de echipă.</p><p><a class="button button-primary" href="' . esc_url(wp_logout_url(self::url())) . '">Ieși din cont</a></p></div>';
            return;
        }
        self::view_flash($flash);
        $sec = self::$ctx['sec'];
        if ('vouchere' === $sec) {
            self::view_vouchers($flash);
        } elseif ('copaci' === $sec) {
            self::view_places(self::$ctx['id']);
        } elseif ('harta' === $sec) {
            GI_Harta::view_zona();
        } elseif ('echipa' === $sec) {
            self::view_team($flash);
        } elseif ('istoric' === $sec) {
            self::view_history();
        } elseif ('receptie' === $sec) {
            self::view_reception();
        } elseif (('fisa' === $sec || 'registru' === $sec) && class_exists('GI_Fise')) {
            GI_Fise::view($sec, self::$ctx['id']);
        } elseif ('rezervari' === $sec && class_exists('GI_Rezervari_Panou')) {
            GI_Rezervari_Panou::view(self::$ctx['id']);
        } else {
            self::view_home();
        }
    }

    private static function view_flash($flash) {
        if (!empty($flash['errors'])) {
            echo '<div class="gi-zona-notice gi-zona-err" role="alert"><ul>';
            foreach ((array) $flash['errors'] as $e) {
                echo '<li>' . esc_html($e) . '</li>';
            }
            echo '</ul></div>';
        }
        if (!empty($flash['ok'])) {
            echo '<div class="gi-zona-notice gi-zona-ok" role="status">' . esc_html($flash['ok']) . '</div>';
        }
    }

    private static function view_login() {
        $err = isset($_GET['eroare']) ? sanitize_key(wp_unslash($_GET['eroare'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        ?>
        <div class="gi-zona-card gi-zona-login">
            <h2>Intră în zona echipei</h2>
            <p>Pentru echipa Grădinii. Intri cu utilizatorul și parola primite de la proprietară.</p>
            <?php if ('1' === $err) : ?><div class="gi-zona-notice gi-zona-err" role="alert">Datele de autentificare nu sunt corecte. Încearcă din nou.</div><?php endif; ?>
            <form method="post" action="<?php echo esc_url(wp_login_url()); ?>" class="gi-zona-form">
                <input type="hidden" name="redirect_to" value="<?php echo esc_url(in_array(self::$ctx['sec'], array('vouchere', 'copaci', 'echipa', 'receptie', 'rezervari'), true) ? self::url(self::$ctx['sec'], self::$ctx['id']) : self::url()); ?>">
                <label for="gi-zona-user">Utilizator sau email</label>
                <input type="text" id="gi-zona-user" name="log" autocomplete="username" autocapitalize="none" required>
                <label for="gi-zona-pass">Parola</label>
                <input type="password" id="gi-zona-pass" name="pwd" autocomplete="current-password" required>
                <p><button type="submit" class="button button-primary">Intră</button></p>
            </form>
            <p><a class="gi-text-link" href="<?php echo esc_url(wp_lostpassword_url(self::url())); ?>">Mi-am uitat parola</a></p>
            <p class="gi-zona-mic">Colegii de la vânzări și de la recepție: parola o dă proprietara, ea o și schimbă.</p>
        </div>
        <?php
    }

    private static function view_home() {
        $user = wp_get_current_user();
        ?>
        <p class="gi-zona-hello">Bună, <strong><?php echo esc_html($user->display_name); ?></strong>.</p>
        <div class="gi-zona-grid">
            <?php if (current_user_can('gi_rezervari') && class_exists('GI_Rezervari_Panou')) : ?>
                <a class="gi-zona-tile" href="<?php echo esc_url(self::url('rezervari')); ?>"><strong>Rezervări</strong><span>Sosiri și plecări azi, cine e în Grădină, ocuparea pe zile: site, Airbnb, Booking, telefon.</span></a>
            <?php elseif (current_user_can('gi_ocupare') && class_exists('GI_Rezervari_Panou')) : ?>
                <a class="gi-zona-tile" href="<?php echo esc_url(add_query_arg('vedere', 'ocupare', self::url('rezervari'))); ?>"><strong>Ocupare</strong><span>Ce unități sunt libere și ce sunt ocupate, pe zile.</span></a>
            <?php endif; ?>
            <?php if (current_user_can('gi_vouchere') && class_exists('WooCommerce')) : ?>
                <a class="gi-zona-tile" href="<?php echo esc_url(self::url('vouchere')); ?>"><strong>Vouchere</strong><span>Generezi coduri de reducere, valabile 18 luni, cu cod QR de printat.</span></a>
            <?php endif; ?>
            <?php if (current_user_can('gi_copaci')) : ?>
                <a class="gi-zona-tile" href="<?php echo esc_url(self::url('copaci')); ?>"><strong>Copaci și locuri</strong><span>Pagina fiecărui copac, cu poză, poveste și cod QR de pus în teren.</span></a>
            <?php endif; ?>
            <?php if (current_user_can('gi_echipa')) : ?>
                <a class="gi-zona-tile" href="<?php echo esc_url(self::url('echipa')); ?>"><strong>Echipă</strong><span>Conturi pentru colegii de la vânzări și limitele lor.</span></a>
            <?php endif; ?>
            <?php if (current_user_can('gi_receptie') && class_exists('GI_Rezervari') && class_exists('WooCommerce')) : ?>
                <a class="gi-zona-tile" href="<?php echo esc_url(self::url('receptie')); ?>"><strong>Recepție</strong><span>Scanezi codul QR al rezervării și vezi rezervarea turistului.</span></a>
            <?php endif; ?>
            <?php if (current_user_can('gi_fise_vezi') && class_exists('GI_Fise')) : ?>
                <a class="gi-zona-tile" href="<?php echo esc_url(self::url('registru')); ?>"><strong>Registrul fișelor</strong><span>Fișele de cazare înscrise: căutare, descărcare, ștergere. Îl vede numai administratorul.</span></a>
            <?php endif; ?>
            <?php if (self::history_prefixes()) : ?>
                <a class="gi-zona-tile" href="<?php echo esc_url(self::url('istoric')); ?>"><strong>Istoric</strong><span>Cine a creat sau a șters ce, și când: vouchere, locuri, conturi, rezervări.</span></a>
            <?php endif; ?>
        </div>
        <p class="gi-zona-foot">
            <?php if (current_user_can('edit_posts')) : ?><a class="gi-text-link" href="<?php echo esc_url(admin_url()); ?>">Administrarea WordPress</a> · <?php endif; ?>
            <a class="gi-text-link" href="<?php echo esc_url(wp_logout_url(self::url())); ?>">Ieși din cont</a>
        </p>
        <?php
    }

    public static function back_link($section = '', $label = 'Zona echipei') {
        echo '<p class="gi-zona-back"><a class="gi-text-link" href="' . esc_url(self::url($section)) . '">← ' . esc_html($label) . '</a></p>';
    }

    /** Răspuns afișat chiar în pagina care a primit formularul (cu valorile scrise, fără redirecționare): erorile de completare. */
    public static function inline($data) {
        self::$inline = array_merge(self::$inline, (array) $data);
    }

    /* --- Vouchere --- */

    private static function view_vouchers($flash) {
        self::back_link();
        if (!current_user_can('gi_vouchere') || !class_exists('WooCommerce') || !class_exists('GI_Vouchere')) {
            echo '<div class="gi-zona-card"><p>Contul tău nu are acces la vouchere.</p></div>';
            return;
        }
        $uid = get_current_user_id();
        $all = current_user_can('gi_vouchere_toate') || current_user_can('manage_woocommerce');
        $limits = GI_Vouchere::limits_for($uid);
        $nice = function ($n) {
            return rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');
        };
        if (function_exists('wc_coupons_enabled') && !wc_coupons_enabled()) {
            echo '<div class="gi-zona-notice gi-zona-err">Cupoanele sunt oprite în WooCommerce, deci voucherele nu se aplică la plată. Spune-i proprietarei.</div>';
        }
        if (!empty($flash['vouchere'])) {
            echo '<div class="gi-zona-notice gi-zona-ok"><p><strong>Am generat ' . esc_html((string) count($flash['vouchere'])) . ' cod(uri):</strong></p><p class="gi-zona-coduri">';
            foreach ($flash['vouchere'] as $cid) {
                $c = new WC_Coupon((int) $cid);
                echo esc_html(strtoupper($c->get_code())) . '<br>';
            }
            echo '</p><p>Le găsești mai jos, unde le poți printa cu codul QR.</p></div>';
        }
        ?>
        <div class="gi-zona-card">
            <h2>Voucher nou</h2>
            <p>Valabil <strong><?php echo (int) GI_Vouchere::MONTHS; ?> luni</strong> de azi. Un cod se folosește <strong>o singură dată, în întregime</strong>: nu se poate folosi parțial, iar dacă rezervarea e mai mică decât valoarea lui, diferența se pierde (nu se împarte și nu rămâne pe cod).
                <?php if ($limits) : ?>Pe fiecare cod poți da cel mult <strong><?php echo esc_html($nice($limits['procent'])); ?>%</strong> sau <strong><?php echo esc_html($nice($limits['suma'])); ?> lei</strong> reducere, cel mult <strong><?php echo (int) $limits['numar']; ?></strong> coduri deodată. Codurile tale nu se combină cu alte coduri: la o rezervare se aplică unul singur.<?php endif; ?></p>
            <form method="post" data-gi-o-data action="<?php echo esc_url(self::url('vouchere')); ?>" class="gi-zona-form">
                <input type="hidden" name="gi_actiune" value="genereaza">
                <?php echo self::nonce_field('genereaza'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <fieldset>
                    <legend>Tipul reducerii</legend>
                    <label class="gi-zona-radio"><input type="radio" name="tip" value="suma" checked> sumă fixă, în lei</label>
                    <label class="gi-zona-radio"><input type="radio" name="tip" value="procent"> procent din rezervare</label>
                </fieldset>
                <label for="gi-v-valoare">Valoarea (lei sau %)</label>
                <input type="text" id="gi-v-valoare" name="valoare" inputmode="decimal" required>
                <label for="gi-v-numar">Câte coduri</label>
                <input type="number" id="gi-v-numar" name="numar" min="1" max="100" value="1" required>
                <label for="gi-v-prefix">Începutul codului (litere și cifre)</label>
                <input type="text" id="gi-v-prefix" name="prefix" maxlength="10" value="GRADINA" required>
                <label for="gi-v-nota">Pentru ce / pentru cine (opțional)</label>
                <input type="text" id="gi-v-nota" name="nota" maxlength="120" placeholder="ex. cadou de Crăciun">
                <p class="gi-zona-mic">Nu scrie nume de persoane aici.</p>
                <p><button type="submit" class="button button-primary">Generează codurile</button></p>
            </form>
        </div>
        <?php
        $list = GI_Vouchere::vouchers(200, $all ? 0 : $uid);
        ?>
        <div class="gi-zona-card">
            <h2><?php echo $all ? 'Toate voucherele' : 'Voucherele tale'; ?></h2>
            <?php if (!$list) : ?>
                <p>Nu ai generat încă niciun voucher.</p>
            <?php else : ?>
                <form method="get" action="<?php echo esc_url(self::url('tipar')); ?>" target="_blank">
                    <input type="hidden" name="tip" value="vouchere">
                    <input type="hidden" name="_gi_nonce" value="<?php echo esc_attr(wp_create_nonce('gi_zona_tipar')); ?>">
                    <?php if ($all) : ?><input type="hidden" name="_gi_nonce_sterge" value="<?php echo esc_attr(wp_create_nonce('gi_zona_sterge')); ?>"><?php endif; ?>
                    <ul class="gi-zona-lista">
                        <li class="gi-zona-cap"><label><input type="checkbox" data-qr-select-all-list> Alege toate</label></li>
                        <?php foreach ($list as $p) : $c = new WC_Coupon($p->ID); $exp = $c->get_date_expires(); ?>
                            <li>
                                <label class="gi-zona-bifa"><input type="checkbox" name="ids[]" value="<?php echo esc_attr((string) $p->ID); ?>" aria-label="<?php echo esc_attr(strtoupper($c->get_code())); ?>"></label>
                                <div class="gi-zona-rand">
                                    <strong class="gi-zona-cod"><?php echo esc_html(strtoupper($c->get_code())); ?></strong>
                                    <span><?php echo esc_html(GI_Vouchere::describe($c)); ?> · folosit <?php echo esc_html((string) $c->get_usage_count() . '/' . ($c->get_usage_limit() ? (string) $c->get_usage_limit() : '∞')); ?> · valabil până la <?php echo esc_html($exp ? wp_date('d.m.Y', $exp->getTimestamp()) : '—'); ?> · <em><?php echo esc_html(GI_Vouchere::status($c)); ?></em></span>
                                    <?php if ($c->get_description()) : ?><small><?php echo esc_html($c->get_description()); ?></small><?php endif; ?>
                                    <small>Creat la <?php echo esc_html(wp_date('d.m.Y H:i', strtotime($p->post_date_gmt . ' UTC'))); ?><?php if ($all) : $by = get_userdata((int) get_post_meta($p->ID, '_gi_voucher_creator', true)); ?> · generat de <?php echo esc_html($by ? $by->display_name : '—'); ?><?php endif; ?></small>
                                </div>
                                <div class="gi-qr-mini" data-qr-url="<?php echo esc_attr(GI_Vouchere::code_url($c->get_code())); ?>"></div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="gi-zona-alege">
                        <label for="gi-v-size">Mărimea codului</label>
                        <select name="size" id="gi-v-size"><option value="4">mic (4 cm)</option><option value="6" selected>mediu (6 cm)</option><option value="8">mare (8 cm)</option><option value="10">foarte mare (10 cm)</option></select>
                    </p>
                    <p class="gi-zona-butoane"><button type="submit" class="button button-primary">Printează voucherele alese</button>
                        <?php if ($all) : ?><button type="submit" class="button button-outline" formmethod="post" formaction="<?php echo esc_url(self::url('vouchere')); ?>" formtarget="_self" name="gi_actiune" value="sterge" data-gi-confirma="Ștergi voucherele alese? Codurile nu vor mai putea fi folosite.">Șterge voucherele alese</button><?php endif; ?></p>
                    <?php if ($all) : ?><p class="gi-zona-mic">Se șterg numai voucherele nefolosite. <?php echo GI_Vouchere::trash_days() > 0 ? 'Cele șterse merg în Coșul WooCommerce (un administrator le poate readuce ' . (int) GI_Vouchere::trash_days() . ' de zile).' : 'Atenție: pe acest site coșul e dezactivat, deci ștergerea e definitivă.'; ?> Fiecare ștergere rămâne în <a href="<?php echo esc_url(self::url('istoric')); ?>">Istoric</a>.</p><?php endif; ?>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    /* --- Recepție --- */

    private static function view_reception() {
        self::back_link();
        if (!current_user_can('gi_receptie') || !class_exists('GI_Rezervari') || !class_exists('WooCommerce')) {
            echo '<div class="gi-zona-card"><p>Contul tău nu are acces la Recepție.</p></div>';
            return;
        }
        $raw = isset($_GET['cod']) ? sanitize_text_field(wp_unslash($_GET['cod'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $num = isset($_GET['comanda']) ? sanitize_text_field(wp_unslash($_GET['comanda'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $fam = isset($_GET['nume']) ? sanitize_text_field(wp_unslash($_GET['nume'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        ?>
        <div class="gi-zona-card" data-gi-scan data-gi-scan-field="#gi-r-cod" data-gi-jsqr="<?php echo esc_url(gi_asset_url('js/vendor/jsQR.js')); ?>">
            <h2>Caută rezervarea</h2>
            <p>Scanează codul QR al turistului (din emailul de confirmare, de pe pagina de mulțumire sau printat) sau scrie codul.</p>
            <video class="gi-scan-video" muted playsinline hidden></video>
            <p class="gi-zona-butoane"><button type="button" class="button button-primary" data-gi-scan-open>Scanează cu camera</button><button type="button" class="button button-outline" data-gi-scan-stop hidden>Oprește camera</button></p>
            <p class="gi-zona-mic" data-gi-scan-msg aria-live="polite"></p>
            <form method="get" action="<?php echo esc_url(self::url('receptie')); ?>" class="gi-zona-form">
                <label for="gi-r-cod">Codul rezervării</label>
                <input type="text" id="gi-r-cod" name="cod" value="<?php echo esc_attr($raw); ?>" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="ex. 7K4M-Q2XP" maxlength="40">
                <p><button type="submit" class="button button-primary">Caută</button></p>
            </form>
        </div>
        <div class="gi-zona-card">
            <h2>Rezervare mai veche, fără cod</h2>
            <p>Rezervările făcute înainte de codul QR nu au cod. Le găsești cu <strong>numărul comenzii</strong> (din emailul de confirmare) și <strong>numele de familie</strong> al titularului.</p>
            <form method="get" action="<?php echo esc_url(self::url('receptie')); ?>" class="gi-zona-form">
                <label for="gi-r-comanda">Numărul comenzii</label>
                <input type="text" id="gi-r-comanda" name="comanda" value="<?php echo esc_attr($num); ?>" inputmode="numeric" autocomplete="off" maxlength="12" placeholder="ex. 1234">
                <label for="gi-r-nume">Numele de familie</label>
                <input type="text" id="gi-r-nume" name="nume" value="<?php echo esc_attr($fam); ?>" autocomplete="off" maxlength="60">
                <p><button type="submit" class="button button-outline">Caută după număr și nume</button></p>
            </form>
        </div>
        <?php
        $found = GI_Rezervari::resolve($raw, $num, $fam);
        if ($found['empty']) {
            return;
        }
        if ($found['error']) {
            echo '<div class="gi-zona-notice gi-zona-err" role="alert">' . esc_html($found['error']) . '</div>';
            return;
        }
        $order = $found['order'];
        $label = $found['label'];
        $s = GI_Rezervari::summary($order);
        if (class_exists('GI_Istoric')) {
            // O singură înregistrare pe utilizator și rezervare într-un minut: reîncărcarea paginii sau „înapoi” nu umple istoricul.
            $once = 'gi_rc_' . md5(get_current_user_id() . '|' . $label);
            if (!get_transient($once)) {
                set_transient($once, 1, MINUTE_IN_SECONDS);
                GI_Istoric::log('receptie_cautare', $label, array('comanda' => $s['comanda']));
            }
        }
        $date = function ($iso) {
            return '' !== $iso ? wp_date('d.m.Y', strtotime($iso . ' 12:00:00 UTC')) : '—';
        };
        ?>
        <div class="gi-zona-card">
            <h2>Rezervarea <?php echo esc_html($label); ?></h2>
            <?php if (!$s['finalizata']) : ?>
                <div class="gi-zona-notice gi-zona-err" role="alert">Atenție: comanda nu e finalizată (stare: <?php echo esc_html($s['stare']); ?>). Nu o trata ca rezervare confirmată fără să verifici.</div>
            <?php elseif ($s['la_locatie']) : ?>
                <div class="gi-zona-notice gi-zona-err" role="status">Rezervare confirmată, <strong>de încasat la recepție</strong>: <?php echo esc_html($s['total']); ?> (<?php echo esc_html($s['plata']); ?>). Rezervarea nu e plătită încă.</div>
            <?php elseif (!$s['platita']) : ?>
                <div class="gi-zona-notice gi-zona-err" role="status">Rezervare confirmată, <strong>neplătită încă</strong> (<?php echo esc_html($s['plata']); ?>). Totalul: <?php echo esc_html($s['total']); ?>.</div>
            <?php else : ?>
                <div class="gi-zona-notice gi-zona-ok" role="status">Rezervare confirmată și <strong>plătită</strong> (<?php echo esc_html($s['plata']); ?>).</div>
            <?php endif; ?>
            <dl class="gi-zona-fapte">
                <dt>Rezervant</dt><dd><?php echo esc_html($s['nume']); ?><?php echo '' !== $s['firma'] ? ' · ' . esc_html($s['firma']) : ''; ?></dd>
                <dt>Telefon</dt><dd><?php echo esc_html($s['telefon']); ?></dd>
                <dt>Adresa (din rezervare)</dt><dd><?php echo esc_html($s['adresa']); ?></dd>
                <dt>Sosire</dt><dd><?php echo esc_html($date($s['sosire'])); ?></dd>
                <dt>Plecare</dt><dd><?php echo esc_html($date($s['plecare'])); ?><?php echo null !== $s['nopti'] ? ' (' . (int) $s['nopti'] . (1 === $s['nopti'] ? ' noapte' : ' nopți') . ')' : ''; ?></dd>
                <dt>Adulți</dt><dd><?php echo null !== $s['adulti'] ? esc_html((string) $s['adulti']) : '<span class="gi-zona-mic">nu apar în comandă</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
                <dt>Copii</dt><dd><?php echo null !== $s['copii'] ? esc_html((string) $s['copii']) : '<span class="gi-zona-mic">nu apar în comandă</span>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></dd>
                <dt>Comanda</dt><dd>#<?php echo esc_html((string) $s['comanda']); ?> · <?php echo esc_html($s['stare']); ?> · <?php echo esc_html($s['total']); ?></dd>
                <?php if ('' !== trim((string) $s['nota'])) : ?><dt>Nota clientului</dt><dd><?php echo esc_html($s['nota']); ?></dd><?php endif; ?>
            </dl>
            <?php foreach ($s['produse'] as $row) : ?>
                <h3><?php echo esc_html($row['nume']); ?> <span class="gi-zona-mic">× <?php echo (int) $row['cantitate']; ?></span></h3>
                <?php if ($row['detalii']) : ?>
                    <dl class="gi-zona-fapte">
                        <?php foreach ($row['detalii'] as $d) : ?><dt><?php echo esc_html($d['eticheta']); ?></dt><dd><?php echo esc_html($d['valoare']); ?></dd><?php endforeach; ?>
                    </dl>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (class_exists('GI_Fise') && GI_Rezervari::is_finalized($order)) : ?>
                <p class="gi-zona-butoane"><a class="button button-primary" href="<?php echo esc_url(add_query_arg('' !== $raw ? array('cod' => $raw) : array('comanda' => $num, 'nume' => $fam), self::url('fisa'))); ?>">Fișa de cazare</a></p>
            <?php endif; ?>
            <p class="gi-zona-mic">Căutările de aici se păstrează în Istoric.</p>
        </div>
        <?php
    }

    /* --- Istoric --- */

    /**
     * Ce părți din istoric are voie să vadă contul curent (după drepturile pe care le are asupra lucrurilor respective).
     *
     * @return string[]
     */
    private static function history_prefixes() {
        $p = array();
        if (current_user_can('gi_vouchere_toate') && class_exists('WooCommerce')) {
            $p[] = 'voucher_';
        }
        if (current_user_can('gi_copaci')) {
            $p[] = 'loc_';
        }
        if (current_user_can('gi_echipa')) {
            $p[] = 'cont_';
        }
        if (current_user_can('gi_fise_vezi')) {
            $p[] = 'receptie_';
            $p[] = 'fisa_';
        }
        if (current_user_can('gi_rezervari_istoric')) {
            $p[] = 'rezervare_';
        }
        return $p;
    }

    private static function view_history() {
        self::back_link();
        $allowed = self::history_prefixes();
        if (!$allowed || !class_exists('GI_Istoric')) {
            echo '<div class="gi-zona-card"><p>Contul tău nu are acces la istoric.</p></div>';
            return;
        }
        if (!GI_Istoric::exists()) {
            echo '<div class="gi-zona-card"><p><strong>Tabelul istoricului lipsește</strong>, deci nu s-a putut păstra nimic. Spune-i lui Claude (probabil contul de bază de date nu are drept să creeze tabele).</p></div>';
            return;
        }
        $kinds = array('' => 'Tot', 'voucher_' => 'Vouchere', 'loc_' => 'Locuri', 'cont_' => 'Conturi', 'receptie_' => 'Recepție', 'fisa_' => 'Fișe', 'rezervare_' => 'Rezervări');
        $kind = isset($_GET['tip']) ? sanitize_text_field(wp_unslash($_GET['tip'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $kind = in_array($kind, $allowed, true) ? $kind : '';
        $page = isset($_GET['pagina']) ? max(1, absint(wp_unslash($_GET['pagina']))) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $per = 100;
        // „Tot” nu amestecă căutările de la Recepție (multe, zilnice) printre vouchere și conturi: se văd la „Recepție”.
        $without_reception = array_values(array_diff($allowed, array('receptie_')));
        $rows = GI_Istoric::recent('' === $kind ? ($without_reception ? $without_reception : $allowed) : array($kind), $per, ($page - 1) * $per);
        $more = count($rows) > $per;
        $rows = array_slice($rows, 0, $per);
        $link = function ($k, $pg = 1) {
            $args = array();
            if ('' !== $k) {
                $args['tip'] = $k;
            }
            if ($pg > 1) {
                $args['pagina'] = $pg;
            }
            return esc_url(add_query_arg($args, self::url('istoric')));
        };
        ?>
        <div class="gi-zona-card">
            <h2>Istoric</h2>
            <p>Cine a creat sau a șters ce, și când. Rămâne și după ce un voucher sau un loc e șters. Parolele nu apar niciodată aici.</p>
            <p class="gi-zona-filtre">
                <?php foreach ($kinds as $k => $label) : if ('' !== $k && !in_array($k, $allowed, true)) { continue; } ?>
                    <a class="button <?php echo $k === $kind ? 'button-primary' : 'button-outline'; ?> gi-zona-mic-buton" href="<?php echo $link($k); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php echo esc_html($label); ?></a>
                <?php endforeach; ?>
            </p>
            <?php if (!$rows) : ?>
                <p>Nu e nimic în istoric încă. Apare aici de la această versiune: ce se creează de acum încolo.</p>
            <?php else : ?>
                <div class="gi-zona-tabel"><table>
                    <thead><tr><th>Când</th><th>Cine</th><th>Ce s-a întâmplat</th></tr></thead>
                    <tbody>
                    <?php foreach ($rows as $row) : $d = GI_Istoric::describe($row); ?>
                        <tr>
                            <td><?php echo esc_html(wp_date('d.m.Y H:i', strtotime((string) $row->creat . ' UTC'))); ?></td>
                            <td><?php echo esc_html($row->utilizator); ?></td>
                            <td><?php echo esc_html($d['text']); ?>
                                <?php if ($d['coduri']) : ?><details><summary>Coduri (<?php echo esc_html((string) count($d['coduri'])); ?>)</summary><span class="gi-zona-coduri-istoric"><?php echo esc_html(implode(', ', $d['coduri'])); ?></span></details><?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table></div>
                <p class="gi-zona-butoane">
                    <?php if ($page > 1) : ?><a class="button button-outline gi-zona-mic-buton" href="<?php echo $link($kind, $page - 1); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">Mai noi</a><?php endif; ?>
                    <?php if ($more) : ?><a class="button button-outline gi-zona-mic-buton" href="<?php echo $link($kind, $page + 1); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">Mai vechi</a><?php endif; ?>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }

    /* --- Copaci și locuri --- */

    private static function view_places($id) {
        self::back_link();
        if (!current_user_can('gi_copaci')) {
            echo '<div class="gi-zona-card"><p>Contul tău nu are acces la copaci și locuri.</p></div>';
            return;
        }
        if ('' !== $id) {
            self::view_place_form($id);
            return;
        }
        $posts = get_posts(array('post_type' => GI_Puncte::TYPE, 'post_status' => array('publish', 'draft'), 'numberposts' => 200, 'orderby' => 'title', 'order' => 'ASC'));
        ?>
        <p class="gi-zona-butoane"><a class="button button-primary" href="<?php echo esc_url(self::url('copaci', 'nou')); ?>">Adaugă un loc</a> <a class="button button-outline" href="<?php echo esc_url(self::url('harta')); ?>">Harta Grădinii</a></p>
        <div class="gi-zona-card">
            <h2>Locurile tale</h2>
            <?php if (!$posts) : ?>
                <p>Nu ai adăugat încă niciun loc. Apasă „Adaugă un loc”: titlu, poză, poveste; primești codul QR.</p>
            <?php else : ?>
                <form method="get" action="<?php echo esc_url(self::url('tipar')); ?>" target="_blank">
                    <input type="hidden" name="tip" value="copaci">
                    <input type="hidden" name="_gi_nonce" value="<?php echo esc_attr(wp_create_nonce('gi_zona_tipar')); ?>">
                    <ul class="gi-zona-lista">
                        <li class="gi-zona-cap"><label><input type="checkbox" data-qr-select-all-list> Alege toate</label></li>
                        <?php foreach ($posts as $p) : $pub = 'publish' === $p->post_status; ?>
                            <li>
                                <label class="gi-zona-bifa"><?php if ($pub) : ?><input type="checkbox" name="ids[]" value="<?php echo esc_attr((string) $p->ID); ?>" aria-label="<?php echo esc_attr(get_the_title($p)); ?>"><?php endif; ?></label>
                                <div class="gi-zona-rand">
                                    <strong><a href="<?php echo esc_url(self::url('copaci', (string) $p->ID)); ?>"><?php echo esc_html(get_the_title($p)); ?></a></strong>
                                    <span><?php echo esc_html(GI_Puncte::type_label($p->ID)); ?><?php echo $pub ? '' : ' · ciornă (nu se vede vizitatorilor)'; ?></span>
                                    <?php if ($pub) : ?><small><a href="<?php echo esc_url(get_permalink($p)); ?>" target="_blank" rel="noopener">Vezi pagina</a></small><?php endif; ?>
                                </div>
                                <?php if ($pub) : ?><div class="gi-qr-mini" data-qr-url="<?php echo esc_attr(GI_Puncte::qr_url($p)); ?>"></div><?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="gi-zona-alege"><label for="gi-p-size">Mărimea codului</label>
                        <select name="size" id="gi-p-size"><option value="4">mic (4 cm)</option><option value="6">mediu (6 cm)</option><option value="8" selected>mare (8 cm)</option><option value="10">foarte mare (10 cm)</option></select></p>
                    <p><button type="submit" class="button button-primary">Printează codurile alese</button></p>
                </form>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function view_place_form($id) {
        $post = null;
        if ('nou' !== $id) {
            $post = get_post((int) $id);
            if (!$post || GI_Puncte::TYPE !== $post->post_type) {
                echo '<div class="gi-zona-card"><p>Locul nu există. <a href="' . esc_url(self::url('copaci')) . '">Înapoi la listă</a></p></div>';
                return;
            }
        }
        $pub = !$post || 'publish' === $post->post_status;
        $tip = $post ? (string) get_post_meta($post->ID, '_gi_tip', true) : 'copac';
        $thumb = $post && has_post_thumbnail($post->ID) ? get_the_post_thumbnail_url($post->ID, 'medium') : '';
        $alt = $post && has_post_thumbnail($post->ID) ? (string) get_post_meta(get_post_thumbnail_id($post->ID), '_wp_attachment_image_alt', true) : '';
        ?>
        <div class="gi-zona-card">
            <h2><?php echo $post ? 'Modifică locul' : 'Loc nou'; ?></h2>
            <form method="post" data-gi-o-data action="<?php echo esc_url(self::url('copaci', $post ? (string) $post->ID : 'nou')); ?>" enctype="multipart/form-data" class="gi-zona-form">
                <input type="hidden" name="gi_actiune" value="salveaza">
                <?php echo self::nonce_field('salveaza'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <label for="gi-p-titlu">Titlul (numele locului)</label>
                <input type="text" id="gi-p-titlu" name="titlu" maxlength="120" value="<?php echo esc_attr($post ? $post->post_title : ''); ?>" required placeholder="ex. Stejarul bătrân">
                <label for="gi-p-tip">Ce este?</label>
                <select id="gi-p-tip" name="tip">
                    <?php foreach (GI_Puncte::types() as $k => $l) : ?><option value="<?php echo esc_attr($k); ?>" <?php selected($tip, $k); ?>><?php echo esc_html($l); ?></option><?php endforeach; ?>
                </select>
                <p class="gi-zona-mic">„Informații” sunt paginile de tip „Ce poți vizita” sau „Parteneri”: textul lor îl schimbi oricând, iar codul QR printat rămâne același.</p>
                <label for="gi-p-st">Numele științific (opțional)</label>
                <input type="text" id="gi-p-st" name="stiintific" maxlength="120" value="<?php echo esc_attr($post ? (string) get_post_meta($post->ID, '_gi_stiintific', true) : ''); ?>" placeholder="ex. Quercus robur">
                <label for="gi-p-rez">O frază sub titlu (opțional)</label>
                <input type="text" id="gi-p-rez" name="rezumat" maxlength="200" value="<?php echo esc_attr($post ? $post->post_excerpt : ''); ?>">
                <label for="gi-p-text">Povestea locului (ce citește vizitatorul după ce scanează codul)</label>
                <textarea id="gi-p-text" name="text" rows="12" data-gi-scris><?php echo esc_textarea($post ? GI_Text::for_edit($post->post_content) : ''); ?></textarea>
                <p class="gi-zona-mic">Scrii simplu. <strong># </strong>la început de rând = titlu, <strong>## </strong>= subtitlu, <strong>- </strong>= listă, <strong>**text**</strong> = îngroșat, <strong>[text](https://adresa)</strong> = link (pentru telefon: <strong>[0721 333 164](tel:0721333164)</strong>). Rând gol = paragraf nou.</p>
                <label for="gi-p-foto">Poza locului <?php echo $thumb ? '(alege alta ca s-o schimbi)' : ''; ?></label>
                <?php if ($thumb) : ?><img class="gi-zona-foto" src="<?php echo esc_url($thumb); ?>" alt=""><?php endif; ?>
                <input type="file" id="gi-p-foto" name="foto" accept="image/jpeg,image/png,image/webp">
                <p class="gi-zona-mic">De pe telefon poți face poza chiar acum. JPG, PNG sau WebP, maximum <?php echo esc_html(self::photo_limit()); ?>.</p>
                <label for="gi-p-alt">Ce se vede în poză (o frază scurtă)</label>
                <input type="text" id="gi-p-alt" name="alt" maxlength="160" value="<?php echo esc_attr($alt); ?>" placeholder="ex. Stejarul, văzut de pe cărare">
                <?php echo GI_Harta::editor($post); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <?php $pdf = $post ? GI_Puncte::pdf($post->ID) : null; ?>
                <label for="gi-p-pdf">Document PDF (opțional): fișa plantei sau a locului, de descărcat <?php echo $pdf ? '(alege altul ca să-l înlocuiești)' : ''; ?></label>
                <?php if ($pdf) : ?>
                    <p class="gi-zona-mic">Acum: <a class="gi-text-link" href="<?php echo esc_url($pdf['url']); ?>" target="_blank" rel="noopener"><?php echo esc_html($pdf['nume']); ?></a> (<?php echo esc_html($pdf['marime']); ?>)</p>
                    <label class="gi-zona-radio"><input type="checkbox" name="pdf_sterge" value="1"> Șterge documentul</label>
                <?php endif; ?>
                <input type="file" id="gi-p-pdf" name="pdf" accept="application/pdf,.pdf">
                <label class="gi-zona-radio"><input type="checkbox" name="pdf_sigla" value="1"> Documentul are sigla și numele Grădinii Ielelor</label>
                <p class="gi-zona-mic">PDF, maximum <?php echo esc_html(size_format(min(15 * MB_IN_BYTES, wp_max_upload_size()))); ?>. Regula de bază: tot ce descarcă clienții poartă sigla și numele Grădinii Ielelor, deci bifezi doar dacă e adevărat. Butonul „Descarcă fișa” apare pe pagina locului cât timp locul e publicat; documentul poate fi deschis de oricine are linkul lui.</p>
                <label class="gi-zona-radio"><input type="checkbox" name="publica" value="1" <?php checked($pub); ?>> Publică (se vede vizitatorilor)</label>
                <p class="gi-zona-mic">Dacă ai printat deja codul și scoți bifa, codul din teren nu mai duce nicăieri.</p>
                <p><button type="submit" class="button button-primary">Salvează</button> <a class="gi-text-link" href="<?php echo esc_url(self::url('copaci')); ?>">Înapoi la listă</a></p>
            </form>
        </div>
        <?php if ($post && 'publish' === $post->post_status) : ?>
        <div class="gi-zona-card">
            <h2>Codul QR</h2>
            <p class="gi-zona-mic">Adresa paginii nu se schimbă când modifici titlul sau textul, deci codul printat rămâne bun. Dacă scoți bifa „Publică” sau ștergi locul, codul din teren nu mai duce nicăieri.</p>
            <div class="gi-qr-box gi-zona-qr" data-qr-url="<?php echo esc_attr(GI_Puncte::qr_url($post)); ?>"></div>
            <p class="gi-zona-mic"><?php echo esc_html(GI_Puncte::qr_url($post)); ?></p>
            <p>
                <a class="button button-primary" href="<?php echo esc_url(self::print_url('copaci', array($post->ID), 8)); ?>" target="_blank" rel="noopener">Printează acest cod</a>
                <button type="button" class="button button-outline" data-qr-download data-qr-source=".gi-zona-qr" data-filename="<?php echo esc_attr('cod-qr-' . $post->post_name . '.svg'); ?>">Descarcă (SVG)</button>
                <a class="gi-text-link" href="<?php echo esc_url(get_permalink($post)); ?>" target="_blank" rel="noopener">Vezi pagina</a>
            </p>
        </div>
        <?php endif; ?>
        <?php
    }

    /* --- Echipă --- */

    private static function view_team($flash) {
        self::back_link();
        if (!current_user_can('gi_echipa')) {
            echo '<div class="gi-zona-card"><p>Numai proprietara poate gestiona echipa.</p></div>';
            return;
        }
        if (!empty($flash['cont'])) {
            $c = $flash['cont'];
            echo '<div class="gi-zona-notice gi-zona-ok"><p><strong>Date de intrare pentru ' . esc_html($c['name']) . '</strong> (se arată o singură dată, nu reîncărca pagina; notează-le și transmite-le):</p>'
                . '<p class="gi-zona-coduri">Adresa: ' . esc_html(self::url()) . '<br>Utilizator: ' . esc_html($c['login']) . '<br>Parola: ' . esc_html($c['pass']) . '</p></div>';
        }
        $team = get_users(array('role__in' => self::team_roles(), 'orderby' => 'display_name'));
        $lim = class_exists('GI_Vouchere') ? GI_Vouchere::limits() : array('procent' => 0, 'suma' => 0, 'numar' => 0);
        ?>
        <div class="gi-zona-card">
            <h2>Colegii de la vânzări și de la recepție</h2>
            <p>Cu rolul „Vânzări (Grădina)”: văd numai Zona echipei, generează vouchere (în limitele de mai jos) și le văd numai pe ale lor; la rezervări văd numai grila Ocupare (liber sau ocupat, fără numele și telefoanele clienților). Cu rolul „Recepție (Grădina)”: văd Recepția (caută rezervările după codul QR) și Rezervările (sosiri, plecări, cine e în Grădină, rezervările la telefon), fără sume. Niciunul nu intră în administrarea WordPress.</p>
            <?php if (!$team) : ?>
                <p>Nu ai încă niciun cont de vânzări sau de recepție.</p>
            <?php else : ?>
                <ul class="gi-zona-lista">
                    <?php foreach ($team as $u) : ?>
                        <li>
                            <div class="gi-zona-rand">
                                <strong><?php echo esc_html($u->display_name); ?></strong>
                                <span>Utilizator: <?php echo esc_html($u->user_login); ?> · <?php echo esc_html($u->user_email); ?> · <?php echo esc_html(self::role_label($u->roles)); ?></span>
                            </div>
                            <form method="post" data-gi-o-data action="<?php echo esc_url(self::url('echipa')); ?>" class="gi-zona-inline">
                                <input type="hidden" name="gi_actiune" value="parola">
                                <input type="hidden" name="utilizator" value="<?php echo esc_attr((string) $u->ID); ?>">
                                <?php echo self::nonce_field('echipa_parola'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <input type="text" name="parola_noua" class="gi-zona-parola-noua" maxlength="128" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="parola nouă (gol = generată)" aria-label="Parola nouă pentru <?php echo esc_attr($u->display_name); ?>">
                                <button type="submit" class="button button-outline">Parolă nouă</button>
                            </form>
                            <form method="post" data-gi-o-data action="<?php echo esc_url(self::url('echipa')); ?>" class="gi-zona-inline">
                                <input type="hidden" name="gi_actiune" value="elimina">
                                <input type="hidden" name="utilizator" value="<?php echo esc_attr((string) $u->ID); ?>">
                                <?php echo self::nonce_field('echipa_elimina'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                                <button type="submit" class="button button-outline" data-gi-confirma="Scoți accesul acestui cont?">Scoate accesul</button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <div class="gi-zona-card">
            <h2>Adaugă un coleg</h2>
            <form method="post" data-gi-o-data action="<?php echo esc_url(self::url('echipa')); ?>" class="gi-zona-form">
                <input type="hidden" name="gi_actiune" value="adauga">
                <?php echo self::nonce_field('echipa_adauga'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <label for="gi-t-nume">Numele</label>
                <input type="text" id="gi-t-nume" name="nume" maxlength="80" required>
                <label for="gi-t-email">Emailul</label>
                <input type="email" id="gi-t-email" name="email" required>
                <fieldset>
                    <legend>Rolul</legend>
                    <label class="gi-zona-radio"><input type="radio" name="rol" value="vanzari" checked> Vânzări: generează vouchere, cu limite, numai pe ale lui; vede ocuparea pe zile</label>
                    <label class="gi-zona-radio"><input type="radio" name="rol" value="receptie"> Recepție: scanează codurile QR, vede rezervările (fără sume) și adaugă rezervări la telefon</label>
                </fieldset>
                <label for="gi-t-login">Utilizatorul <span class="gi-zona-mic">(cu el intră în Zonă; lasă gol și se face din email)</span></label>
                <input type="text" id="gi-t-login" name="login" maxlength="60" autocomplete="off" autocapitalize="none" spellcheck="false">
                <label for="gi-t-parola">Parola <span class="gi-zona-mic">(cel puțin 12 caractere; lasă gol și se generează una)</span></label>
                <div class="gi-zona-parola-rand"><input type="text" id="gi-t-parola" name="parola" maxlength="128" autocomplete="off" autocapitalize="none" spellcheck="false"><button type="button" class="button button-outline gi-zona-mic-buton" data-gi-genereaza="#gi-t-parola">Generează</button></div>
                <p class="gi-zona-mic">Utilizatorul și parola le alegi tu. Colegul <strong>nu își poate schimba parola</strong>: numai tu, din „Parolă nouă”. Nu se trimite nimic prin email; după creare ți se arată o dată datele de intrare, ca să i le transmiți.</p>
                <p><button type="submit" class="button button-primary">Creează contul</button></p>
            </form>
        </div>
        <div class="gi-zona-card">
            <h2>Limite pentru vânzări</h2>
            <p>Cât pot da colegii de la vânzări. Tu (și managerii de magazin) nu aveți limite. <strong>Valorile de pornire sunt provizorii: schimbă-le după cum vrei.</strong> Cu 0, tipul respectiv e oprit.</p>
            <form method="post" data-gi-o-data action="<?php echo esc_url(self::url('echipa')); ?>" class="gi-zona-form">
                <input type="hidden" name="gi_actiune" value="limite">
                <?php echo self::nonce_field('echipa_limite'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                <label for="gi-l-p">Reducere maximă în procente (%)</label>
                <input type="text" id="gi-l-p" name="lim_procent" inputmode="decimal" value="<?php echo esc_attr(rtrim(rtrim(number_format((float) $lim['procent'], 2, ',', ''), '0'), ',')); ?>">
                <label for="gi-l-s">Reducere maximă în lei</label>
                <input type="text" id="gi-l-s" name="lim_suma" inputmode="decimal" value="<?php echo esc_attr(rtrim(rtrim(number_format((float) $lim['suma'], 2, ',', ''), '0'), ',')); ?>">
                <label for="gi-l-n">Câte coduri deodată, cel mult</label>
                <input type="number" id="gi-l-n" name="lim_numar" min="0" max="100" value="<?php echo esc_attr((string) (int) $lim['numar']); ?>">
                <p><button type="submit" class="button button-primary">Salvează limitele</button></p>
            </form>
        </div>
        <?php
    }
}
