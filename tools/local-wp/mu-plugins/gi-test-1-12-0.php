<?php
/**
 * NUMAI LOCAL, niciodată pe staging sau live.
 * Pentru test-1-12-0.js (Zona echipei → Rezervări):
 *  - permite calendare de test servite local (http://127.0.0.1:9411/…), pe care pluginul altfel le refuză (cere https și o adresă din internet);
 *  - /?gi_test=rz_reset            → golește tabelele rezervărilor, setările și starea calendarelor, istoricul rezervărilor, emailurile ținute minte
 *  - /?gi_test=rz_comanda&produs=Bungalow&sosire=aaaa-ll-zz&plecare=aaaa-ll-zz[&unitate=Bungalow 3][&cant=1][&stare=processing][&nume=&prenume=&tel=]
 *        → o comandă de probă cu câmpurile modulului de rezervări („Check in:”, „Check out:”, „Cantitate:”, „Vehicle ID:”)
 *  - /?gi_test=rz_stare_comanda&id=N&stare=cancelled → schimbă starea comenzii
 *  - /?gi_test=rz_sterge_comenzi   → șterge comenzile de probă
 *  - /?gi_test=rz_utilizator&login=X&rol=gi_vanzari|gi_receptie|shop_manager&parola=P → un cont de probă cu rolul dat
 *  - /?gi_test=rz_sterge_utilizatori → șterge conturile de probă rz.test.*
 *  - /?gi_test=rz_nonce&actiune=rezervari_salveaza → codul de siguranță al formularului, pentru contul cu care se face cererea
 *        (ca să se verifice că serverul refuză după drepturi, nu doar după codul de siguranță)
 *  - /?gi_test=rz_emailuri         → emailurile încercate (destinatar, subiect, text) de la ultima întrebare; nu pleacă nimic
 *  - /?gi_test=rz_cron             → rulează citirea programată (ca WP-Cron) și spune programarea
 *  - /?gi_test=rz_dezactivare      → ce face pluginul la dezactivare (programarea trebuie să dispară), apoi o pune la loc
 *  - /?gi_test=rz_imbatraneste&sec=300 → face citirile calendarelor mai vechi cu atâtea secunde (pentru recitirea la deschidere)
 *  - /?gi_test=rz_tabele           → rândurile din tabelele rezervărilor (pentru verificări; numai local)
 *  - /?gi_test=rz_cauta&q=X        → unde apare textul X: opțiuni, istoric, tabele (linkurile calendarelor trebuie să fie numai în setări)
 */
if (!defined('ABSPATH')) {
    exit;
}

$gi_test_host = strtolower((string) wp_parse_url((string) get_option('home'), PHP_URL_HOST));
if (!in_array($gi_test_host, array('127.0.0.1', 'localhost'), true)) {
    return;
}

// Calendarele de test: serverul local de fișiere de pe portul 9411.
add_filter('gi_ical_url_ok', function ($ok, $url) {
    return $ok || 0 === strpos((string) $url, 'http://127.0.0.1:9411/');
}, 10, 2);
add_filter('http_request_host_is_external', function ($external, $host) {
    return $external || '127.0.0.1' === $host;
}, 10, 2);
add_filter('http_allowed_safe_ports', function ($ports) {
    $ports[] = 9411;
    return $ports;
});

// Emailurile: se țin minte (subiect și text, ca testul să verifice că nu au date personale) și nu pleacă.
add_filter('pre_wp_mail', function ($null, $atts) {
    $list = get_option('gi_test_rz_emailuri', array());
    $list = is_array($list) ? $list : array();
    $list[] = array('to' => is_array($atts['to']) ? implode(',', $atts['to']) : (string) $atts['to'], 'subject' => (string) $atts['subject'], 'message' => (string) $atts['message']);
    update_option('gi_test_rz_emailuri', array_slice($list, -50), false);
    return null !== $null ? $null : true;
}, 5, 2);

add_action('init', function () {
    $t = isset($_GET['gi_test']) ? sanitize_key(wp_unslash($_GET['gi_test'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $all = array('rz_reset', 'rz_comanda', 'rz_stare_comanda', 'rz_sterge_comenzi', 'rz_utilizator', 'rz_sterge_utilizatori', 'rz_nonce', 'rz_emailuri', 'rz_cron', 'rz_dezactivare', 'rz_imbatraneste', 'rz_tabele', 'rz_cauta');
    if ('' === $t || !in_array($t, $all, true) || !class_exists('GI_Rezervari_Panou')) {
        return;
    }
    $q = function ($key, $default = '') {
        return isset($_GET[$key]) ? sanitize_text_field(wp_unslash($_GET[$key])) : $default; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    };
    global $wpdb;
    header('Content-Type: application/json');
    $tel = GI_Rezervari_Panou::table_tel();
    $ical = GI_Rezervari_Panou::table_ical();
    if ('rz_reset' === $t) {
        GI_Rezervari_Panou::maybe_install();
        $wpdb->query("DELETE FROM {$tel}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query("DELETE FROM {$ical}"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        foreach (array('gi_ical_setari', 'gi_ical_stare', 'gi_ical_activ', 'gi_rez_conflicte', 'gi_rez_site_index', 'gi_test_rz_emailuri') as $o) {
            delete_option($o);
        }
        delete_transient('gi_ical_lacat');
        wp_clear_scheduled_hook('gi_rezervari_ical');
        wp_clear_scheduled_hook('gi_rezervari_conflicte');
        if (class_exists('GI_Istoric') && GI_Istoric::exists()) {
            $wpdb->query($wpdb->prepare('DELETE FROM ' . GI_Istoric::table() . ' WHERE actiune LIKE %s', 'rezervare\_%')); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }
        echo wp_json_encode(array('ok' => true, 'tabele' => GI_Rezervari_Panou::exists(), 'azi' => wp_date('Y-m-d')));
    } elseif ('rz_comanda' === $t) {
        $order = wc_create_order();
        $item = new WC_Order_Item_Product();
        $item->set_name($q('produs', 'Bungalow'));
        $item->set_quantity(1);
        $item->set_total(500);
        $fmt = function ($iso) {
            return gmdate('d-m-Y', strtotime($iso . ' 12:00:00 UTC'));
        };
        $item->add_meta_data('Check in:', $fmt($q('sosire')));
        $item->add_meta_data('Check out:', $fmt($q('plecare')));
        $item->add_meta_data('Cantitate:', $q('cant', '1'));
        if ('' !== $q('unitate')) {
            $item->add_meta_data('Vehicle ID:', $q('unitate'));
        }
        $item->add_meta_data('Adulți:', $q('adulti', '2'));
        $order->add_item($item);
        $order->set_billing_first_name($q('nume', 'Ana'));
        $order->set_billing_last_name($q('prenume', 'Testescu'));
        $order->set_billing_phone($q('tel', '0700000000'));
        $order->set_billing_email('client.test.' . wp_generate_password(6, false, false) . '@example.com');
        $order->set_billing_country('RO');
        $order->set_payment_method_title('Card online');
        $order->set_total(500);
        $order->update_meta_data('_gi_test_comanda', '1');
        $order->save();
        $status = $q('stare', 'processing');
        $order->set_status($status);
        if (in_array($status, array('processing', 'completed'), true)) {
            $order->set_date_paid(time());
        }
        $order->save();
        echo wp_json_encode(array('id' => $order->get_id(), 'nr' => $order->get_order_number()));
    } elseif ('rz_stare_comanda' === $t) {
        $order = wc_get_order((int) $q('id'));
        if ($order) {
            $order->set_status($q('stare', 'cancelled'));
            $order->save();
        }
        echo wp_json_encode(array('ok' => (bool) $order));
    } elseif ('rz_sterge_comenzi' === $t) {
        $n = 0;
        $ids = wc_get_orders(array('limit' => 500, 'status' => 'any', 'meta_key' => '_gi_test_comanda', 'meta_value' => '1', 'return' => 'ids')); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
        foreach ($ids as $id) {
            $o = wc_get_order($id);
            if ($o) {
                $o->delete(true);
                $n++;
            }
        }
        delete_option('gi_rez_site_index');
        echo wp_json_encode(array('sterse' => $n));
    } elseif ('rz_utilizator' === $t) {
        $login = sanitize_user($q('login'));
        $role = sanitize_key($q('rol'));
        if (0 !== strpos($login, 'rz.test.') || !in_array($role, array('gi_vanzari', 'gi_receptie', 'shop_manager'), true)) {
            echo wp_json_encode(array('ok' => false));
            exit;
        }
        $u = get_user_by('login', $login);
        $id = $u ? $u->ID : wp_insert_user(array('user_login' => $login, 'user_email' => $login . '@example.com', 'user_pass' => (string) wp_unslash($_GET['parola'] ?? ''), 'role' => $role, 'display_name' => $login)); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ($u) {
            wp_set_password((string) wp_unslash($_GET['parola'] ?? ''), $u->ID); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            $u->set_role($role);
        }
        $user = get_userdata((int) $id);
        $caps = array();
        foreach (array('gi_zona', 'gi_rezervari', 'gi_ocupare', 'gi_rezervari_sume', 'gi_rezervari_setari', 'gi_rezervari_istoric', 'gi_receptie') as $c) {
            $caps[$c] = $user ? $user->has_cap($c) : false;
        }
        echo wp_json_encode(array('ok' => !is_wp_error($id), 'id' => is_wp_error($id) ? 0 : (int) $id, 'caps' => $caps));
    } elseif ('rz_sterge_utilizatori' === $t) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        $n = 0;
        foreach (get_users(array('search' => 'rz.test.*', 'search_columns' => array('user_login'))) as $u) {
            if (0 === strpos($u->user_login, 'rz.test.') && $u->ID > 1) {
                wp_delete_user($u->ID);
                $n++;
            }
        }
        echo wp_json_encode(array('sterse' => $n));
    } elseif ('rz_nonce' === $t) {
        echo wp_json_encode(array('nonce' => wp_create_nonce('gi_zona_' . sanitize_key($q('actiune'))), 'user' => get_current_user_id()));
    } elseif ('rz_emailuri' === $t) {
        $list = get_option('gi_test_rz_emailuri', array());
        update_option('gi_test_rz_emailuri', array(), false);
        echo wp_json_encode(array('emailuri' => is_array($list) ? $list : array()));
    } elseif ('rz_cron' === $t) {
        do_action(GI_Ical::CRON);
        $s = wp_get_scheduled_event(GI_Ical::CRON);
        echo wp_json_encode(array('programat' => $s ? $s->schedule : '', 'interval' => $s ? (int) $s->interval : 0, 'activ' => get_option(GI_Ical::ACTIVE), 'stare' => array_map(function ($x) {
            return array('ok' => (int) $x['ok'], 'incercat' => (int) $x['incercat'], 'eroare' => (string) $x['eroare'], 'n' => (int) $x['n']);
        }, GI_Ical::state())));
    } elseif ('rz_dezactivare' === $t) {
        $before = (bool) wp_next_scheduled(GI_Ical::CRON);
        GI_Ical::deactivate();
        $after = (bool) wp_next_scheduled(GI_Ical::CRON);
        GI_Ical::ensure_cron();
        echo wp_json_encode(array('inainte' => $before, 'dupa' => $after, 'repus' => (bool) wp_next_scheduled(GI_Ical::CRON)));
    } elseif ('rz_imbatraneste' === $t) {
        $sec = max(0, (int) $q('sec', '300'));
        $state = GI_Ical::state();
        foreach ($state as $id => $x) {
            $state[$id]['incercat'] = max(0, (int) $x['incercat'] - $sec);
            if (!empty($x['ok'])) {
                $state[$id]['ok'] = max(1, (int) $x['ok'] - $sec);
            }
        }
        update_option(GI_Ical::STATE, $state, false);
        echo wp_json_encode(array('ok' => true));
    } elseif ('rz_tabele' === $t) {
        echo wp_json_encode(array(
            'telefon' => $wpdb->get_results("SELECT * FROM {$tel} ORDER BY id", ARRAY_A), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            'ical' => $wpdb->get_results("SELECT id, cheie, sursa, unitate, sosire, plecare, clasa, activ, vazut, tip_echipa, nume, telefon, persoane FROM {$ical} ORDER BY sursa, unitate, sosire", ARRAY_A), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        ));
    } elseif ('rz_cauta' === $t) {
        $needle = isset($_GET['q']) ? (string) wp_unslash($_GET['q']) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $like = '%' . $wpdb->esc_like($needle) . '%';
        $options = '' === $needle ? array() : $wpdb->get_col($wpdb->prepare("SELECT option_name FROM {$wpdb->options} WHERE option_value LIKE %s", $like));
        $hist = ('' === $needle || !class_exists('GI_Istoric')) ? 0 : (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM ' . GI_Istoric::table() . ' WHERE detalii LIKE %s OR obiect LIKE %s', $like, $like)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $rows = '' === $needle ? 0 : (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$ical} WHERE uid LIKE %s OR nota LIKE %s", $like, $like)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        echo wp_json_encode(array('optiuni' => $options, 'istoric' => $hist, 'ical' => $rows));
    }
    exit;
}, 20);
