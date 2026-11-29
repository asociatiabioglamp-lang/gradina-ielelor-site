<?php
/**
 * NUMAI LOCAL, niciodată pe staging sau live.
 * Pentru test-1-10-1.js (1.10.1: calendarul de căutare limitat la sezon; pagini ușoare după șablon). Se folosește împreună cu gi-test-1-10-0.php (fișierele de probă ale temei, Elementor, BRW...).
 *  - /?gi_test=c1101_cfg&from=zz-ll-aaaa&to=zz-ll-aaaa → pune fereastra calendarului (fără from/to: numai citește; `n=reset` = valorile implicite); `extra=1|0` pornește/oprește fișierele de probă ale acestui test
 *    (setările calendarului BRW și scripturile din nucleu) ca să nu atingă testul 1.10.0
 *  - /?gi_test=c1101_glamping&mode=cod|reset → pune în textul vechi al paginii Glamping un cod scurt BRW (ca pe live) sau îl scoate
 *  - /?gi_test=c1101_pagini → creează (o singură dată) pagina cu [gradina_ielelor_booking] și pagina simplă; întoarce adresele
 * Pe orice pagină cu BRW pus în coadă, setările calendarului sunt cele de pe live (gi-test-1-10-1-datepicker.js, copiate pe 29.11.2026).
 * Opțional (nu se publică în depozit): dacă în mu-plugins/gi-real-brw/ sunt easepick.min.js, ova-brw-frontend.min.js și extra-live.js (descărcate de pe live), cu ?gi_real=1
 * pe pagină se încarcă scripturile REALE ale BRW pe formularul de probă, ca să se vadă calendarul adevărat.
 */
if (!defined('ABSPATH')) {
    exit;
}

$gi_test_host = strtolower((string) wp_parse_url((string) get_option('home'), PHP_URL_HOST));
if (!in_array($gi_test_host, array('127.0.0.1', 'localhost'), true)) {
    return;
}

// Fără cereri către alte site-uri (știrile din panoul de administrare întârziau ~35 s fiecare deschidere a wp-admin în mediul de test).
add_filter('pre_http_request', function ($pre, $args, $url) {
    $host = strtolower((string) wp_parse_url((string) $url, PHP_URL_HOST));
    return in_array($host, array('127.0.0.1', 'localhost'), true) ? $pre : new WP_Error('gi_test_offline', 'Cereri externe oprite în testul local.');
}, 10, 3);

function gi_test_1101_real() {
    return isset($_GET['gi_real']) && is_file(__DIR__ . '/gi-real-brw/easepick.min.js') && is_file(__DIR__ . '/gi-real-brw/ova-brw-frontend.min.js') && is_file(__DIR__ . '/gi-real-brw/extra-live.js'); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

// Setările calendarului BRW, ca la un wp_localize_script al scriptului BRW (apar în pagină ca <script id="ovabrw-frontend-js-extra">).
function gi_test_1101_on() {
    return (bool) get_option('gi_test_1101_extra'); // pus de test-1-10-1.js (c1101_cfg&extra=1), scos la sfârșit
}

add_action('wp_enqueue_scripts', function () {
    if (!gi_test_1101_on()) {
        return;
    }
    $scripts = wp_scripts();
    if (gi_test_1101_real()) {
        $base = content_url('/mu-plugins/gi-real-brw/');
        wp_enqueue_script('gi-real-easepick', $base . 'easepick.min.js', array(), '1', true);
        wp_enqueue_script('gi-real-brw', $base . 'ova-brw-frontend.min.js', array('jquery', 'wp-hooks', 'gi-real-easepick'), '1', true);
        $scripts->add_data('gi-real-brw', 'data', file_get_contents(__DIR__ . '/gi-real-brw/extra-live.js'));
        return;
    }
    if (isset($scripts->registered['ovabrw-frontend'])) {
        // Ca la BRW: minDate = azi, maxDate = peste ~13 luni; să nu depindă testul de ziua în care rulează.
        $data = file_get_contents(__DIR__ . '/gi-test-1-10-1-datepicker.js');
        $data = preg_replace('~"minDate":"[^"]*","maxDate":"[^"]*"~', '"minDate":"' . wp_date('d-m-Y') . '","maxDate":"' . wp_date('d-m-Y', time() + 400 * DAY_IN_SECONDS) . '"', $data, 1);
        $scripts->add_data('ovabrw-frontend', 'data', $data);
    }
}, 7);

// scripturi din nucleu rămase degeaba (ca pe live: le pun în coadă tema veche și alte module) și un script al altui modul care CERE jquery-ui-core
add_action('wp_enqueue_scripts', function () {
    if (!gi_test_1101_on()) {
        return;
    }
    foreach (array('jquery-ui-autocomplete', 'jquery-ui-slider', 'jquery-ui-datepicker', 'masonry', 'imagesloaded', 'wp-a11y') as $handle) {
        wp_enqueue_script($handle);
    }
    wp_enqueue_script('control-needs-ui', content_url('/plugins/alt-modul/js/needs-ui.js'), array('jquery-ui-core'), '1', true);
}, 5);

add_action('init', function () {
    $t = isset($_GET['gi_test']) ? sanitize_key(wp_unslash($_GET['gi_test'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if (!in_array($t, array('c1101_cfg', 'c1101_glamping', 'c1101_pagini'), true)) {
        return;
    }
    header('Content-Type: application/json');
    if ('c1101_cfg' === $t) {
        if (isset($_GET['extra'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ('1' === $_GET['extra']) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                update_option('gi_test_1101_extra', 1);
            } else {
                delete_option('gi_test_1101_extra');
            }
        }
        $o = (array) get_option('gi_integration_options', array());
        if (isset($_GET['n']) && 'reset' === $_GET['n']) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            unset($o['booking_from'], $o['booking_to']);
            update_option('gi_integration_options', $o);
        } elseif (isset($_GET['from']) || isset($_GET['to'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $o['booking_from'] = isset($_GET['from']) ? sanitize_text_field(wp_unslash($_GET['from'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $o['booking_to'] = isset($_GET['to']) ? sanitize_text_field(wp_unslash($_GET['to'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            update_option('gi_integration_options', $o);
        }
        $w = gi_options();
        echo wp_json_encode(array('from' => $w['booking_from'], 'to' => $w['booking_to'], 'azi' => wp_date('d-m-Y'), 'max' => wp_date('d-m-Y', time() + 400 * DAY_IN_SECONDS)));
        exit;
    }
    if ('c1101_glamping' === $t) {
        $p = get_page_by_path('glamping');
        if ($p) {
            $mode = isset($_GET['mode']) ? sanitize_key(wp_unslash($_GET['mode'])) : 'reset'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $clean = trim(preg_replace('~\s*\[ovabrw_search[^\]]*\]~', '', (string) $p->post_content));
            wp_update_post(array('ID' => $p->ID, 'post_content' => 'cod' === $mode ? $clean . "\n[ovabrw_search]" : $clean));
        }
        echo wp_json_encode(array('ok' => (bool) $p));
        exit;
    }
    $mk = function ($slug, $title, $content) {
        $p = get_page_by_path($slug);
        $id = $p ? $p->ID : wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug, 'post_content' => $content));
        update_post_meta($id, '_wp_page_template', 'gi-content.php');
        return get_permalink($id);
    };
    echo wp_json_encode(array(
        'cautare' => $mk('c1101-cu-cautare', 'Cu căutare', '<p>Text.</p>[gradina_ielelor_booking]'),
        'simpla' => $mk('c1101-simpla', 'Pagina simplă', '<p>Text.</p>'),
    ));
    exit;
}, 1);
