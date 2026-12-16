<?php
/**
 * NUMAI LOCAL, niciodată pe staging sau live. Pentru test-1-11-4.js (early booking).
 *
 * OVABRW (BRW) e un modul comercial și nu există local. Aici se imită exact ce contează pentru early booking:
 *  - produse de cazare de probă în categoriile din Setări (glamping, bungalow, camping, rulote) și unul în afara lor;
 *  - rezervarea pusă în coș ca la BRW: cheile `ovabrw_pickup_date` și `ovabrw_pickoff_date` (zz-ll-aaaa, ca în formularul de pe live,
 *    tools/local-wp/fixtures/formular-camping.html), sau, cu mode=labels, numai etichetele afișate în coș („Check in”, „Check out”);
 *  - prețul rândului calculat de BRW (aici: din parametrul `price`, pus pe produs înainte de calculul coșului);
 *  - o metodă de plată „online” de probă (id `gi_test_card`), în locul NETOPIA: comanda trece în „În procesare”, ca după o plată reușită.
 * Ceasul: cookie-ul `gi_test_now` (timestamp Unix) schimbă „acum” pentru early booking (filtrul `gi_early_booking_now`).
 *
 * Adrese (GET):
 *  /?gi_eb=add&p=glamping|bungalow|cort|rulota|altceva&in=aaaa-ll-zz&out=aaaa-ll-zz&price=900[&mode=labels][&reset=1]
 *  /?gi_eb=state           → JSON: rândurile coșului, reducerile, totalul, mesajele early booking
 *  /?gi_eb=pay&m=cod|gi_test_card|  → metoda de plată aleasă în sesiune
 *  /?gi_eb=coupon&code=X   → aplică un cod;  /?gi_eb=uncoupon&code=X → îl scoate
 *  /?gi_eb=empty           → golește coșul
 *  (administrator) /?gi_eb=opt  (POST JSON)  → setările early booking (update_option, fără formular);  /?gi_eb=opt&reset=1 → șterse
 *  (administrator) /?gi_eb=voucher&type=suma|procent&value=900 → un voucher din Zona echipei (GI_Vouchere::create_batch)
 *  (administrator) /?gi_eb=plaincoupon&code=X&type=percent|fixed_cart&amount=10 → un cupon WooCommerce obișnuit (nu din Zona echipei)
 *  (administrator) /?gi_eb=order&id=N → JSON cu comanda (total, rânduri, cupoane, meta early booking)
 *  (administrator) /?gi_eb=couponinfo&code=X → JSON cu folosirile voucherului
 */
if (!defined('ABSPATH')) {
    exit;
}

$gi_test_host = strtolower((string) wp_parse_url((string) get_option('home'), PHP_URL_HOST));
if (!in_array($gi_test_host, array('127.0.0.1', 'localhost'), true)) {
    return;
}

add_filter('gi_early_booking_now', function ($now) {
    return (isset($_COOKIE['gi_test_now']) && preg_match('/^\d{9,11}$/', (string) $_COOKIE['gi_test_now'])) ? (int) $_COOKIE['gi_test_now'] : $now; // phpcs:ignore
});

// Emailurile nu pleacă din testul local.
add_filter('pre_wp_mail', '__return_false');

// Ce durată de memorie (LiteSpeed Cache) cere pagina: scrisă la sfârșitul paginii, ca testul s-o poată citi.
add_action('litespeed_control_set_ttl', function ($ttl) {
    $GLOBALS['gi_test_ttl'] = (int) $ttl;
});
add_action('shutdown', function () {
    if (isset($GLOBALS['gi_test_ttl']) && !wp_doing_ajax() && !(defined('REST_REQUEST') && REST_REQUEST) && empty($_GET['gi_eb'])) { // phpcs:ignore
        echo "\n<!-- gi-test-ttl:" . (int) $GLOBALS['gi_test_ttl'] . ' -->';
    }
}, 0);

// Metoda de plată „online” de probă (în locul NETOPIA).
add_action('plugins_loaded', function () {
    if (!class_exists('WC_Payment_Gateway')) {
        return;
    }
    class GI_Test_Card_Gateway extends WC_Payment_Gateway {
        public function __construct() {
            $this->id = 'gi_test_card';
            $this->method_title = 'Card online (probă locală, în locul NETOPIA)';
            $this->title = 'Card online (probă)';
            $this->description = 'Plată de probă, numai local.';
            $this->has_fields = false;
            $this->enabled = 'yes';
        }
        public function process_payment($order_id) {
            $order = wc_get_order($order_id);
            $order->payment_complete('PROBA-' . $order_id);
            WC()->cart->empty_cart();
            return array('result' => 'success', 'redirect' => $this->get_return_url($order));
        }
    }
    add_filter('woocommerce_payment_gateways', function ($g) {
        array_unshift($g, 'GI_Test_Card_Gateway'); // prima în listă, ca NETOPIA pe live
        return $g;
    });
}, 20);

function gi_eb_test_products() {
    $made = get_option('gi_eb_test_products');
    if (is_array($made) && count($made) === 6) {
        $ok = true;
        foreach ($made as $id) {
            $ok = $ok && 'publish' === get_post_status($id);
        }
        if ($ok) {
            return $made;
        }
    }
    $defs = array(
        'glamping' => array('Glamping (probă EB)', 'glamping'),
        'bungalow' => array('Bungalow (probă EB)', 'bungalow'),
        'cort' => array('Cort (probă EB)', 'camping'),
        'rulota' => array('Rulotă (probă EB)', 'rulote'),
        'altceva' => array('Festival (probă EB, nu e cazare)', 'festival-proba'),
        'sub' => array('Glamping de lux (probă EB, subcategorie)', 'glamping-lux-proba'),
    );
    $ids = array();
    foreach ($defs as $key => $def) {
        $term = term_exists($def[1], 'product_cat');
        if (!$term) {
            $args = array('slug' => $def[1]);
            if ('sub' === $key) {
                $parent = term_exists('glamping', 'product_cat');
                $args['parent'] = $parent ? (int) $parent['term_id'] : 0;
            }
            $term = wp_insert_term(ucfirst($def[1]), 'product_cat', $args);
        }
        $product = new WC_Product_Simple();
        $product->set_name($def[0]);
        $product->set_regular_price('100');
        $product->set_virtual(true);
        $product->set_sold_individually(false);
        $product->set_status('publish');
        $product->set_category_ids(array((int) (is_array($term) ? $term['term_id'] : 0)));
        $ids[$key] = $product->save();
    }
    update_option('gi_eb_test_products', $ids);
    return $ids;
}

// Prețul rândului, ca la BRW (calculat pentru tot sejurul).
add_action('woocommerce_before_calculate_totals', function ($cart) {
    foreach ($cart->get_cart() as $item) {
        if (isset($item['gi_t_price'])) {
            $item['data']->set_price((float) $item['gi_t_price']);
        }
    }
}, 5);

// Varianta „numai etichete”: datele apar în coș ca rânduri afișate, fără cheile BRW.
add_filter('woocommerce_get_item_data', function ($rows, $item) {
    if (!empty($item['gi_t_in_label'])) {
        $rows[] = array('key' => 'Check in', 'value' => $item['gi_t_in_label']);
        $rows[] = array('key' => 'Check out', 'value' => $item['gi_t_out_label']);
    }
    return $rows;
}, 10, 2);

add_action('wp_loaded', function () {
    $t = isset($_GET['gi_eb']) ? sanitize_key(wp_unslash($_GET['gi_eb'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ('' === $t || !function_exists('WC')) {
        return;
    }
    $json = function ($data) {
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        echo wp_json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };
    $g = function ($k, $d = '') {
        return isset($_GET[$k]) ? sanitize_text_field(wp_unslash($_GET[$k])) : $d; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    };
    if (WC()->session && !WC()->session->has_session()) {
        WC()->session->set_customer_session_cookie(true);
    }
    $admin_only = array('opt', 'voucher', 'plaincoupon', 'order', 'couponinfo', 'page');
    if (in_array($t, $admin_only, true) && !current_user_can('manage_options')) {
        status_header(403);
        $json(array('error' => 'numai administrator'));
    }
    switch ($t) {
        case 'add':
            $ids = gi_eb_test_products();
            $p = $g('p', 'glamping');
            if (!isset($ids[$p])) {
                $json(array('error' => 'produs necunoscut'));
            }
            if ('1' === $g('reset')) {
                WC()->cart->empty_cart();
            }
            $in = $g('in');
            $out = $g('out');
            $dmy = function ($ymd) {
                return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m) ? $m[3] . '-' . $m[2] . '-' . $m[1] : $ymd;
            };
            $data = array('gi_t_price' => (float) $g('price', '100'), 'gi_t_uniq' => wp_generate_password(6, false));
            if ('labels' === $g('mode')) {
                $data['gi_t_in_label'] = $dmy($in);
                $data['gi_t_out_label'] = $dmy($out);
            } else {
                $data['ovabrw_pickup_date'] = $dmy($in);
                $data['ovabrw_pickoff_date'] = $dmy($out);
            }
            $key = WC()->cart->add_to_cart($ids[$p], 1, 0, array(), $data);
            WC()->cart->calculate_totals();
            $json(array('added' => (bool) $key, 'key' => $key));
            break;
        case 'empty':
            WC()->cart->empty_cart();
            WC()->session->set('chosen_payment_method', '');
            $json(array('ok' => true));
            break;
        case 'pay':
            WC()->session->set('chosen_payment_method', $g('m'));
            WC()->cart->calculate_totals();
            $json(array('chosen' => WC()->session->get('chosen_payment_method')));
            break;
        case 'coupon':
            $r = WC()->cart->apply_coupon($g('code'));
            WC()->cart->calculate_totals();
            $notices = wc_get_notices();
            wc_clear_notices();
            $json(array('applied' => (bool) $r, 'notices' => $notices));
            break;
        case 'uncoupon':
            WC()->cart->remove_coupon($g('code'));
            WC()->cart->calculate_totals();
            wc_clear_notices();
            $json(array('ok' => true));
            break;
        case 'state':
            WC()->cart->calculate_totals();
            $fees = array();
            foreach (WC()->cart->get_fees() as $fid => $fee) {
                $fees[] = array('id' => $fid, 'name' => $fee->name, 'amount' => (float) $fee->amount, 'total' => (float) $fee->total);
            }
            $coupons = array();
            foreach (WC()->cart->get_applied_coupons() as $code) {
                $coupons[] = array('code' => $code, 'discount' => (float) WC()->cart->get_coupon_discount_amount($code, false));
            }
            $state = GI_Early_Booking::cart_state(WC()->cart);
            $json(array(
                'subtotal' => (float) WC()->cart->get_subtotal(),
                'total' => (float) WC()->cart->get_total('edit'),
                'fees' => $fees,
                'coupons' => $coupons,
                'messages' => GI_Early_Booking::notice_messages(WC()->cart),
                'eb' => array('active' => $state['active'], 'applies' => $state['applies'], 'amount' => $state['amount'], 'base' => $state['base'], 'outside' => $state['outside'], 'blocked' => $state['blocked_coupons'], 'payment_blocked' => $state['payment_blocked'], 'tier' => $state['tier'] ? $state['tier']['percent'] : 0),
                'chosen' => WC()->session->get('chosen_payment_method'),
                'items' => count(WC()->cart->get_cart()),
            ));
            break;
        case 'opt':
            if ('1' === $g('reset')) {
                delete_option('gi_early_booking');
            } else {
                $body = json_decode((string) file_get_contents('php://input'), true);
                update_option('gi_early_booking', is_array($body) ? $body : array());
            }
            $json(array('settings' => GI_Early_Booking::settings()));
            break;
        case 'voucher':
            $r = GI_Vouchere::create_batch('procent' === $g('type') ? 'procent' : 'suma', (float) $g('value', '10'), 1, 'TESTEB', 'test local early booking', get_current_user_id());
            $code = '';
            if (!empty($r['ids'])) {
                $c = new WC_Coupon($r['ids'][0]);
                $code = strtoupper($c->get_code());
            }
            $json(array('code' => $code, 'errors' => $r['errors']));
            break;
        case 'plaincoupon':
            $code = strtoupper($g('code', 'AUTO10'));
            $id = wc_get_coupon_id_by_code($code);
            $c = new WC_Coupon($id ? $id : 0);
            $c->set_code($code);
            $c->set_discount_type('fixed_cart' === $g('type') ? 'fixed_cart' : 'percent');
            $c->set_amount((float) $g('amount', '10'));
            $c->save();
            $json(array('code' => $code));
            break;
        case 'page':
            // O pagină simplă cu cele trei coduri scurte (cum le-ar pune proprietara în „Regulament & politici” sau în alte pagini).
            $existing = get_page_by_path('early-booking-proba');
            $content = "<!-- wp:paragraph --><p>Pagină de probă.</p><!-- /wp:paragraph -->\n<!-- wp:shortcode -->[gi_early_booking_banda]<!-- /wp:shortcode -->\n<!-- wp:shortcode -->[gi_early_booking_pret tip=\"glamping\"]<!-- /wp:shortcode -->\n<!-- wp:shortcode -->[gi_early_booking_pret tip=\"camping\"]<!-- /wp:shortcode -->\n<!-- wp:shortcode -->[gi_oferte_2027]<!-- /wp:shortcode -->";
            $id = $existing ? $existing->ID : wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Early booking (probă)', 'post_name' => 'early-booking-proba', 'post_content' => $content));
            wp_update_post(array('ID' => $id, 'post_content' => $content));
            update_post_meta($id, '_wp_page_template', 'gi-content.php');
            $json(array('id' => $id, 'url' => get_permalink($id)));
            break;
        case 'couponinfo':
            $c = new WC_Coupon($g('code'));
            $json(array('id' => $c->get_id(), 'usage' => $c->get_usage_count(), 'limit' => $c->get_usage_limit(), 'amount' => (float) $c->get_amount(), 'status' => class_exists('GI_Vouchere') ? GI_Vouchere::status($c) : ''));
            break;
        case 'order':
            $o = wc_get_order((int) $g('id'));
            if (!$o) {
                $json(array('error' => 'nu există'));
            }
            $fees = array();
            foreach ($o->get_fees() as $fee) {
                $fees[] = array('name' => $fee->get_name(), 'total' => (float) $fee->get_total(), 'meta' => $fee->get_meta('_gi_early_booking'));
            }
            $coupons = array();
            foreach ($o->get_coupons() as $ci) {
                $coupons[] = array('code' => $ci->get_code(), 'discount' => (float) $ci->get_discount());
            }
            $lines = array();
            foreach ($o->get_items() as $li) {
                $lines[] = array('name' => $li->get_name(), 'subtotal' => (float) $li->get_subtotal(), 'total' => (float) $li->get_total());
            }
            $json(array('status' => $o->get_status(), 'total' => (float) $o->get_total(), 'payment' => $o->get_payment_method(), 'fees' => $fees, 'coupons' => $coupons, 'lines' => $lines, 'meta' => $o->get_meta('_gi_early_booking'), 'needs_payment' => $o->needs_payment()));
            break;
    }
}, 30);
