<?php
/**
 * NUMAI LOCAL, niciodată pe staging sau live.
 * Pentru test-1-11-1.js (1.11.1: cookie-urile de marketing/statistică trimise de SERVER nu pleacă fără acord).
 * Cât e pornit steagul (`/?gi_test=c1111_cfg&on=1`), la fiecare cerere din față serverul trimite, ca modulul Meta/Facebook de pe live, cookie-uri de marketing și de statistică
 * (`_fbp`, `_fbc`, `_gcl_au`, `_ga`) și unul necesar (`gi_test_necesar`).
 *  - /?gi_test=c1111_cfg&on=1|0 → pornește/oprește steagul;  &consent=1|0 → pornește/oprește bannerul (opțiunea consent_enabled); fără parametri: numai citește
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
    if ('c1111_cfg' === $t) {
        header('Content-Type: application/json');
        if (isset($_GET['on'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ('1' === $_GET['on']) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
                update_option('gi_test_1111_on', 1);
            } else {
                delete_option('gi_test_1111_on');
            }
        }
        if (isset($_GET['consent'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $o = (array) get_option('gi_integration_options', array());
            $o['consent_enabled'] = '1' === $_GET['consent'] ? 1 : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            update_option('gi_integration_options', $o);
        }
        $o = gi_options();
        echo wp_json_encode(array('on' => (bool) get_option('gi_test_1111_on'), 'consent_enabled' => (int) $o['consent_enabled'], 'versiune' => GI_VERSION));
        exit;
    }
    if (!get_option('gi_test_1111_on')) { // și în administrare: acolo filtrul nu se aplică, iar testul verifică asta
        return;
    }
    foreach (array('_fbp' => 'fb.1.1764576000000.123456789', '_fbc' => 'fb.1.1764576000000.AbCd', '_gcl_au' => '1.1.2.3', '_ga' => 'GA1.1.123.456', 'gi_test_necesar' => '1') as $name => $value) {
        setcookie($name, $value, array('expires' => time() + 7776000, 'path' => '/', 'secure' => false, 'samesite' => 'Lax'));
    }
}, 1);
