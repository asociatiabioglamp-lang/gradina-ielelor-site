<?php
/**
 * NUMAI LOCAL, niciodată pe staging sau live.
 * Pentru test-1-12-0.js (Zona echipei → Rezervări):
 *  - permite calendare de test servite local (http://127.0.0.1:9411/… = fișiere, http://127.0.0.1:9412/… = serverul din test, cu redirecționări,
 *    ETag, 429, 500), pe care pluginul altfel le refuză (cere https, portul 443 și o adresă din internet);
 *  - nume de servere inventate (*.gi-test.invalid), ca să se vadă ce face pluginul când DNS-ul nu răspunde sau duce într-o rețea internă:
 *    dns.gi-test.invalid → niciun IP; metadata.gi-test.invalid → 169.254.169.254; privat.gi-test.invalid → 10.0.0.5; ula.gi-test.invalid → fd00::1;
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
 *  - /?gi_test=rz_imbatraneste&sec=300[&pauza=1][&asteapta=S] → face citirile calendarelor mai vechi cu atâtea secunde (pentru recitirea la
 *        deschidere); pauza=1 scoate pauzele de după erori; asteapta=S face zilele închise noi pe Booking (emailul ținut) mai vechi cu S secunde
 *  - /?gi_test=rz_tabele           → rândurile din tabelele rezervărilor (pentru verificări; numai local)
 *  - /?gi_test=rz_cauta&q=X        → unde apare textul X: opțiuni, istoric, tabele (linkurile calendarelor trebuie să fie numai în setări)
 *  - /?gi_test=rz_stare            → starea citirilor (fără să citească nimic)
 *  - /?gi_test=rz_fetch&url=U      → o singură citire (cât a durat, eroarea), pentru limita de timp
 *  - /?gi_test=rz_zilnic           → rulează curățenia zilnică (datele clienților vechi) și recitirea completă a comenzilor de pe site
 *  - /?gi_test=rz_index            → lista internă a rezervărilor de pe site (fără date personale) și coada comenzilor de recitit
 *  - /?gi_test=rz_refresh&buget=S&manual=1[&incet=1] → o citire a calendarelor cu bugetul dat (secunde), ca a paginii sau a butonului;
 *        incet=1: fiecare cerere durează 0,3 s (ca bugetul să oprească citirea după prima cerere, oricât de repede răspunde serverul local)
 *  - /?gi_test=rz_ssrf             → verificările de adresă și IP ale pluginului, pe exemple fixe
 *  - /?gi_test=rz_lacat            → lacătul citirii: de două ori la rând (a doua oară refuzat), apoi unul expirat (preluat)
 *  - /?gi_test=rz_gazda&h=X        → site-ul principal (constanta GI_SITE_PRINCIPAL, de la cererea următoare): altă adresă = copie de test
 *  - /?gi_test=rz_principal        → programarea după site-ul principal de acum (ca la orice pagină) și răspunsul is_primary()
 *  - /?gi_test=rz_reguli           → regula site-ului principal pe exemple fixe (adresă, mediu WP_ENVIRONMENT_TYPE, constantă)
 *  - /?gi_test=rz_cron_intarziat&min=20 → citirea la 5 minute „întârziată” cu atâtea minute; min=0 → programată din nou, normal
 *  - /?gi_test=rz_gata             → la sfârșitul testului: WP-Cron pornește din nou singur (rz_reset îl oprește pe durata testului)
 *  - /?gi_test=rz_index&sterge=1   → șterge lista comenzilor de pe site (ca la prima instalare: se face în fundal)
 *  - /?gi_test=rz_privat&email=X&act=export|erase → exportul / ștergerea datelor personale, prin filtrele WordPress
 *  - /?gi_test=rz_anulat_vechi&id=N&zile=Z → anularea rezervării la telefon N mutată cu Z zile în urmă (pentru curățenie)
 */
if (!defined('ABSPATH')) {
    exit;
}

$gi_test_host = strtolower((string) wp_parse_url((string) get_option('home'), PHP_URL_HOST));
if (!in_array($gi_test_host, array('127.0.0.1', 'localhost'), true)) {
    return;
}

// Site-ul principal, prin constanta din wp-config.php (aici: 127.0.0.1, sau ce a cerut testul cu rz_gazda, ca o copie de test).
if (!defined('GI_SITE_PRINCIPAL')) {
    define('GI_SITE_PRINCIPAL', (string) get_option('gi_test_rz_gazda', '127.0.0.1'));
}
// Cât timp rulează testul (de la rz_reset până la rz_gata), WP-Cron nu pornește singur: testul rulează el programările (rz_cron, rz_zilnic),
// ca o citire din fundal să nu se amestece în verificări (bugetul, emailurile, avertismentul „programul automat nu a rulat”).
add_filter('pre_get_ready_cron_jobs', function ($pre) {
    return get_option('gi_test_rz_cron_oprit') ? array() : $pre;
});

// Calendarele de test: serverul local de fișiere (9411) și serverul pornit de test (9412).
add_filter('gi_ical_url_ok', function ($ok, $url) {
    return $ok || 0 === strpos((string) $url, 'http://127.0.0.1:9411/') || 0 === strpos((string) $url, 'http://127.0.0.1:9412/');
}, 10, 2);
add_filter('gi_ical_ip_ok', function ($ok, $ip, $host, $port) {
    return $ok || ('127.0.0.1' === $ip && in_array((int) $port, array(9411, 9412), true));
}, 10, 4);
add_filter('gi_ical_resolve', function ($pre, $host) {
    $fake = array('dns.gi-test.invalid' => array(), 'metadata.gi-test.invalid' => array('169.254.169.254'), 'privat.gi-test.invalid' => array('10.0.0.5'), 'ula.gi-test.invalid' => array('fd00::1'));
    return isset($fake[$host]) ? $fake[$host] : $pre;
}, 10, 2);
add_filter('http_request_host_is_external', function ($external, $host) {
    return $external || '127.0.0.1' === $host;
}, 10, 2);
add_filter('http_allowed_safe_ports', function ($ports) {
    $ports[] = 9411;
    $ports[] = 9412;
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
    $all = array('rz_reset', 'rz_comanda', 'rz_stare_comanda', 'rz_sterge_comenzi', 'rz_utilizator', 'rz_sterge_utilizatori', 'rz_nonce', 'rz_emailuri', 'rz_cron', 'rz_dezactivare', 'rz_imbatraneste', 'rz_tabele', 'rz_cauta',
        'rz_zilnic', 'rz_stare', 'rz_fetch', 'rz_index', 'rz_refresh', 'rz_ssrf', 'rz_lacat', 'rz_gazda', 'rz_privat', 'rz_anulat_vechi', 'rz_principal', 'rz_reguli', 'rz_cron_intarziat', 'rz_gata');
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
        foreach (array('gi_ical_setari', 'gi_ical_stare', 'gi_ical_activ', 'gi_ical_gazda', 'gi_ical_manual', 'gi_ical_lacat', 'gi_ical_asteapta', 'gi_rez_conflicte', 'gi_rez_site_index', 'gi_rez_site_coada', 'gi_rez_site_ver', 'gi_rez_pastrare', 'gi_test_rz_emailuri', 'gi_test_rz_gazda') as $o) {
            delete_option($o);
        }
        delete_transient('gi_ical_lacat');
        foreach (array('gi_rezervari_ical', 'gi_rezervari_conflicte', 'gi_rezervari_index') as $h) {
            wp_clear_scheduled_hook($h);
        }
        if (class_exists('GI_Istoric') && GI_Istoric::exists()) {
            $wpdb->query($wpdb->prepare('DELETE FROM ' . GI_Istoric::table() . ' WHERE actiune LIKE %s', 'rezervare\_%')); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        }
        update_option('gi_test_rz_cron_oprit', '1', false); // WP-Cron nu pornește singur cât rulează testul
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
        if ('' !== $q('meta')) {
            $kv = explode('|', $q('meta'), 2); // „Eticheta|valoare”: un câmp în plus, ca să se vadă că nu e luat drept unitate
            $item->add_meta_data($kv[0], isset($kv[1]) ? $kv[1] : '');
        }
        $item->add_meta_data('Adulți:', $q('adulti', '2'));
        $order->add_item($item);
        $order->set_billing_first_name($q('nume', 'Ana'));
        $order->set_billing_last_name($q('prenume', 'Testescu'));
        $order->set_billing_phone($q('tel', '0700000000'));
        $order->set_billing_email('' !== $q('email') ? sanitize_email($q('email')) : 'client.test.' . wp_generate_password(6, false, false) . '@example.com');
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
    } elseif ('rz_cron' === $t || 'rz_stare' === $t) {
        if ('rz_cron' === $t) {
            do_action(GI_Ical::CRON);
        }
        $s = wp_get_scheduled_event(GI_Ical::CRON);
        echo wp_json_encode(array('programat' => $s ? $s->schedule : '', 'interval' => $s ? (int) $s->interval : 0, 'activ' => get_option(GI_Ical::ACTIVE), 'principal' => GI_Ical::is_primary(), 'zilnic' => (bool) wp_next_scheduled('gi_rezervari_zilnic'), 'stare' => array_map(function ($x) {
            $x = (array) $x;
            return array('ok' => (int) ($x['ok'] ?? 0), 'incercat' => (int) ($x['incercat'] ?? 0), 'eroare' => (string) ($x['eroare'] ?? ''), 'n' => (int) ($x['n'] ?? 0), 'h' => (string) ($x['h'] ?? ''), 'pauza' => (int) ($x['pauza'] ?? 0), 'esecuri' => (int) ($x['esecuri'] ?? 0), 'cod' => (int) ($x['cod'] ?? 0), 'etag' => (string) ($x['etag'] ?? ''));
        }, GI_Ical::state())));
    } elseif ('rz_dezactivare' === $t) {
        $before = (bool) wp_next_scheduled(GI_Ical::CRON) && (bool) wp_next_scheduled('gi_rezervari_zilnic');
        GI_Ical::deactivate();
        $after = (bool) wp_next_scheduled(GI_Ical::CRON) || (bool) wp_next_scheduled('gi_rezervari_zilnic');
        GI_Ical::ensure_cron();
        GI_Rezervari_Panou::ensure_daily();
        echo wp_json_encode(array('inainte' => $before, 'dupa' => $after, 'repus' => (bool) wp_next_scheduled(GI_Ical::CRON)));
    } elseif ('rz_imbatraneste' === $t) {
        $sec = max(0, (int) $q('sec', '300'));
        $state = GI_Ical::state();
        foreach ($state as $id => $x) {
            $state[$id]['incercat'] = max(0, (int) $x['incercat'] - $sec);
            if (!empty($x['ok'])) {
                $state[$id]['ok'] = max(1, (int) $x['ok'] - $sec);
            }
            if ('1' === $q('pauza')) {
                $state[$id]['pauza'] = 0; // fără pauza de după erori
            }
        }
        update_option(GI_Ical::STATE, $state, false);
        delete_option(GI_Ical::MANUAL); // „Actualizează acum” se poate apăsa din nou
        $wait = (int) $q('asteapta', '0');
        $held = get_option(GI_Rezervari_Panou::HELD, array());
        if ($wait && is_array($held) && $held) {
            update_option(GI_Rezervari_Panou::HELD, array_map(function ($t) use ($wait) {
                return (int) $t - $wait; // zilele închise noi pe Booking „au apărut” mai demult (emailul lor e ținut 15 minute)
            }, $held), false);
        }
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
    } elseif ('rz_fetch' === $t) {
        $t0 = microtime(true);
        $r = GI_Ical::fetch(isset($_GET['url']) ? esc_url_raw(wp_unslash($_GET['url'])) : ''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        echo wp_json_encode(array('eroare' => $r['eroare'], 'cod' => $r['cod'], 'n' => count($r['evenimente']), 'secunde' => round(microtime(true) - $t0, 2)));
    } elseif ('rz_zilnic' === $t) {
        $n = GI_Rezervari_Panou::purge_personal();
        $idx = GI_Rezervari_Panou::site_index_rebuild();
        echo wp_json_encode(array('curatate' => $n, 'comenzi' => count($idx['comenzi'])));
    } elseif ('rz_index' === $t) {
        if ('1' === $q('sterge')) {
            delete_option(GI_Rezervari_Panou::SITE_INDEX);
            wp_clear_scheduled_hook(GI_Rezervari_Panou::INDEX_EVENT);
        }
        $idx = get_option(GI_Rezervari_Panou::SITE_INDEX);
        echo wp_json_encode(array('exista' => is_array($idx), 'comenzi' => is_array($idx) ? $idx['comenzi'] : array(), 'coada' => get_option(GI_Rezervari_Panou::SITE_QUEUE, array()), 'programat' => (bool) wp_next_scheduled(GI_Rezervari_Panou::INDEX_EVENT)));
    } elseif ('rz_refresh' === $t) {
        if ('1' === $q('incet')) {
            // Fiecare cerere durează 0,3 s, ca pe internet (local răspund în câteva milisecunde): bugetul citirii se vede la fel la fiecare rulare.
            add_filter('http_request_args', function ($args) {
                usleep(300000);
                return $args;
            });
        }
        $t0 = microtime(true);
        $r = GI_Ical::refresh((int) $q('varsta', '0'), (float) $q('buget', '10'), '1' === $q('manual'));
        $r['secunde'] = round(microtime(true) - $t0, 2);
        echo wp_json_encode($r);
    } elseif ('rz_ssrf' === $t) {
        $ips = array();
        foreach (array('8.8.8.8', '2a00:1450:4001::1', '127.0.0.1', '10.1.2.3', '172.20.0.1', '192.168.1.1', '169.254.169.254', '100.64.0.1', '100.127.255.254', '0.0.0.0', '224.0.0.1', '::1', 'fd00::1', 'fc12::1', 'fe80::1', '::ffff:127.0.0.1', '::ffff:8.8.8.8', '::8.8.8.8', '::ffff:0:8.8.8.8', '2002:c0a8:101::1', 'fec0::1', '64:ff9b::a9fe:a9fe', '64:ff9b::808:808', 'nu-e-ip') as $ip) {
            $ips[$ip] = GI_Ical::ip_public($ip);
        }
        $urls = array();
        foreach (array('https://www.airbnb.com/calendar/ical/1.ics?s=x', 'https://admin.booking.com/hotel/hoteladmin/ical.html?t=x', 'http://www.airbnb.com/calendar/ical/1.ics', 'https://www.airbnb.com:8443/x.ics', 'https://user:p@www.airbnb.com/x.ics', 'ftp://www.airbnb.com/x.ics', 'https://www.airbnb.com/x y.ics', 'https://dns.gi-test.invalid/cal.ics', 'https:///x.ics', 'https://[fd00::1]/x.ics') as $u) {
            remove_all_filters('gi_ical_url_ok');
            $urls[$u] = GI_Ical::url_ok($u);
        }
        $fetch = array();
        foreach (array('https://metadata.gi-test.invalid/latest/meta-data/', 'https://privat.gi-test.invalid/x.ics', 'https://ula.gi-test.invalid/x.ics', 'https://dns.gi-test.invalid/x.ics', 'https://169.254.169.254/latest/', 'https://[::1]/x.ics') as $u) {
            $r = GI_Ical::fetch($u);
            $fetch[$u] = $r['eroare'];
        }
        echo wp_json_encode(array('ip' => $ips, 'url' => $urls, 'fetch' => $fetch));
    } elseif ('rz_lacat' === $t) {
        GI_Ical::unlock();
        $a = GI_Ical::lock();
        $b = GI_Ical::lock();
        GI_Ical::unlock();
        $wpdb->query($wpdb->prepare("INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", GI_Ical::LOCK, (string) (time() - 10))); // un lacăt expirat
        $c = GI_Ical::lock();
        $d = GI_Ical::lock();
        GI_Ical::unlock();
        echo wp_json_encode(array('primul' => $a, 'al_doilea' => $b, 'expirat_preluat' => $c, 'dupa_preluare' => $d, 'ramas' => (bool) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name = %s", GI_Ical::LOCK))));
    } elseif ('rz_gazda' === $t) {
        update_option('gi_test_rz_gazda', $q('h'), false); // GI_SITE_PRINCIPAL, de la cererea următoare
        echo wp_json_encode(array('ok' => true));
    } elseif ('rz_principal' === $t) {
        GI_Ical::ensure_cron();
        echo wp_json_encode(array('principal' => GI_Ical::is_primary(), 'programat' => (bool) wp_next_scheduled(GI_Ical::CRON), 'constanta' => GI_SITE_PRINCIPAL));
    } elseif ('rz_reguli' === $t) {
        $cases = array(
            'gradina-ielelor.ro|production|gradina-ielelor.ro', 'www.gradina-ielelor.ro|production|gradina-ielelor.ro', 'gradina-ielelor.ro||gradina-ielelor.ro',
            'staging.gradina-ielelor.ro|production|gradina-ielelor.ro', 'copie.example.ro|production|gradina-ielelor.ro', 'gradina-ielelor.ro|staging|gradina-ielelor.ro',
            'gradina-ielelor.ro|development|gradina-ielelor.ro', 'gradina-ielelor.ro|local|gradina-ielelor.ro', 'nou-domeniu.ro|production|nou-domeniu.ro', 'gradina-ielelor.ro|production|',
        );
        $out = array();
        foreach ($cases as $c) {
            $x = explode('|', $c);
            $out[$c] = GI_Ical::primary_rule($x[0], $x[1], $x[2]);
        }
        echo wp_json_encode(array('reguli' => $out, 'implicit' => GI_Ical::MAIN_HOST));
    } elseif ('rz_cron_intarziat' === $t) {
        $min = (int) $q('min', '0');
        wp_clear_scheduled_hook(GI_Ical::CRON);
        if ($min > 0) {
            wp_schedule_event(time() - $min * MINUTE_IN_SECONDS, GI_Ical::SCHEDULE, GI_Ical::CRON);
        } else {
            GI_Ical::ensure_cron();
        }
        echo wp_json_encode(array('programat' => (int) wp_next_scheduled(GI_Ical::CRON), 'acum' => time()));
    } elseif ('rz_gata' === $t) {
        delete_option('gi_test_rz_cron_oprit');
        echo wp_json_encode(array('ok' => true));
    } elseif ('rz_privat' === $t) {
        $key = 'gradina-ielelor-rezervari';
        $list = 'erase' === $q('act') ? apply_filters('wp_privacy_personal_data_erasers', array()) : apply_filters('wp_privacy_personal_data_exporters', array());
        $r = isset($list[$key]) ? call_user_func($list[$key]['callback'], $q('email'), 1) : null;
        echo wp_json_encode(array('inregistrat' => isset($list[$key]), 'raspuns' => $r));
    } elseif ('rz_anulat_vechi' === $t) {
        $wpdb->update($tel, array('anulat' => gmdate('Y-m-d H:i:s', time() - (int) $q('zile', '10') * DAY_IN_SECONDS)), array('id' => (int) $q('id')), array('%s'), array('%d'));
        echo wp_json_encode(array('ok' => true));
    }
    exit;
}, 20);
