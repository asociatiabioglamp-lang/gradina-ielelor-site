<?php
/**
 * NUMAI LOCAL, niciodată pe staging sau live. Pentru test-1-11-2.js („Vino să vezi Grădina pe viu” pe pagina unui loc din Grădină).
 *  - /?gi_test=c1112_sezon&v=text → pune sezonul ofertei Glamping (gol = fără sezon); `&v=reset` = valoarea implicită; fără `v`: numai citește
 */
if (!defined('ABSPATH')) {
    exit;
}

$gi_test_host = strtolower((string) wp_parse_url((string) get_option('home'), PHP_URL_HOST));
if (!in_array($gi_test_host, array('127.0.0.1', 'localhost'), true)) {
    return;
}

add_action('init', function () {
    $t = isset($_GET['gi_test']) ? sanitize_key(wp_unslash($_GET['gi_test'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ('c1112_sezon' !== $t) {
        return;
    }
    header('Content-Type: application/json');
    $o = (array) get_option('gi_integration_options', array());
    if (isset($_GET['v'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $v = sanitize_text_field(wp_unslash($_GET['v'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ('reset' === $v) {
            unset($o['season_glamping']);
        } else {
            $o['season_glamping'] = $v;
        }
        update_option('gi_integration_options', $o);
    }
    echo wp_json_encode(array('sezon' => gi_season('glamping')));
    exit;
}, 1);
