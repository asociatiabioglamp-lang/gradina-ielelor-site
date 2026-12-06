<?php
/**
 * NUMAI LOCAL, niciodată pe staging sau live. Pentru test-1-11-2.js („Vino să vezi Grădina pe viu” pe pagina unui loc din Grădină).
 *  - /?gi_test=c1112_sezon&v=text → pune același sezon la Glamping, Camping și Bungalow, scris exact cum e (fără curățare), ca să se vadă ce face șablonul cu el
 *    (v= gol = fără sezon; &vc=text / &vb=text pun alt sezon la Camping / Bungalow; v=reset = valorile implicite); fără `v`: numai citește
 *  - /?gi_test=c1112_punct2 → creează (o singură dată) al doilea loc de probă, ca să existe secțiunea „Mai multe de văzut în Grădină”; răspunde cu adresa lui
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
    if ('c1112_punct2' === $t) {
        header('Content-Type: application/json');
        $p = get_posts(array('post_type' => GI_Puncte::TYPE, 'post_status' => 'publish', 'numberposts' => 1, 's' => 'T1112'));
        $id = $p ? $p[0]->ID : wp_insert_post(array('post_type' => GI_Puncte::TYPE, 'post_status' => 'publish', 'post_title' => 'T1112 Al doilea loc', 'post_content' => 'Text de probă.'));
        echo wp_json_encode(array('punct2' => get_permalink($id)));
        exit;
    }
    if ('c1112_sezon' !== $t) {
        return;
    }
    header('Content-Type: application/json');
    $o = (array) get_option('gi_integration_options', array());
    $keys = array('season_glamping', 'season_camping', 'season_bungalow');
    if (isset($_GET['v'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $v = (string) wp_unslash($_GET['v']); // fără sanitize_text_field: testul vrea textul brut, ca să verifice ce face șablonul cu el // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ('reset' === $v) {
            foreach ($keys as $k) {
                unset($o[$k]);
            }
        } else {
            foreach ($keys as $k) {
                $o[$k] = $v;
            }
            if (isset($_GET['vc'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $o['season_camping'] = (string) wp_unslash($_GET['vc']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            }
            if (isset($_GET['vb'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                $o['season_bungalow'] = (string) wp_unslash($_GET['vb']); // phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
            }
        }
        update_option('gi_integration_options', $o);
    }
    echo wp_json_encode(array('glamping' => gi_season('glamping'), 'camping' => gi_season('camping'), 'bungalow' => gi_season('bungalow')));
    exit;
}, 1);
