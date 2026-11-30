<?php
if (!defined('ABSPATH')) {
    exit;
}

final class GI_Settings {
    public static function init() {
        add_action('admin_init', array(__CLASS__, 'register'));
        add_action('admin_menu', array(__CLASS__, 'menu'));
    }

    public static function register() {
        register_setting('gi_integration_group', 'gi_integration_options', array(
            'type' => 'array',
            'sanitize_callback' => array(__CLASS__, 'sanitize'),
            'default' => gi_default_options(),
        ));
    }

    public static function sanitize($input) {
        $defaults = gi_default_options();
        $output = array();
        $input = is_array($input) ? $input : array();
        $output['result_url'] = !empty($input['result_url']) ? esc_url_raw(wp_unslash($input['result_url'])) : $defaults['result_url'];

        foreach (array('category_camping_cort', 'category_camping_rulota', 'category_glamping', 'category_bungalow') as $key) {
            $output[$key] = !empty($input[$key]) ? sanitize_title(wp_unslash($input[$key])) : $defaults[$key];
        }
        $output['redirects_permanent'] = empty($input['redirects_permanent']) ? 0 : 1;
        $previous_options = get_option('gi_integration_options', array());
        $light = isset($input['light_pages']) ? (int) $input['light_pages'] : (isset($previous_options['light_pages']) ? (int) $previous_options['light_pages'] : (int) $defaults['light_pages']); // o salvare fără câmp păstrează valoarea aleasă
        $output['light_pages'] = max(0, min(2, $light));
        // Fereastra calendarului de căutare (prima pagină): două date zz-ll-aaaa. O dată greșită sau o fereastră întoarsă NU se salvează: rămân valorile de dinainte (și un mesaj);
        // câmpuri golite de tot = fără limită (alegerea proprietarei).
        $kept_from = isset($previous_options['booking_from']) ? (string) $previous_options['booking_from'] : (string) $defaults['booking_from'];
        $kept_to = isset($previous_options['booking_to']) ? (string) $previous_options['booking_to'] : (string) $defaults['booking_to'];
        $raw_from = isset($input['booking_from']) && is_string($input['booking_from']) ? trim(wp_unslash($input['booking_from'])) : null;
        $raw_to = isset($input['booking_to']) && is_string($input['booking_to']) ? trim(wp_unslash($input['booking_to'])) : null;
        if (null === $raw_from && null === $raw_to) {
            $window = array('from' => GI_Booking_Window::normalize($kept_from), 'to' => GI_Booking_Window::normalize($kept_to)); // salvare dintr-un alt formular: nu se schimbă nimic
        } else {
            $raw_from = null === $raw_from ? $kept_from : $raw_from;
            $raw_to = null === $raw_to ? $kept_to : $raw_to;
            $window = GI_Booking_Window::sanitize($raw_from, $raw_to);
            $unreadable = ('' !== $raw_from && '' === GI_Booking_Window::normalize($raw_from)) || ('' !== $raw_to && '' === GI_Booking_Window::normalize($raw_to));
            $flipped = '' !== $raw_from && '' !== $raw_to && '' === $window['from'] && '' === $window['to'] && !$unreadable;
            if ($unreadable || $flipped) {
                $window = array('from' => GI_Booking_Window::normalize($kept_from), 'to' => GI_Booking_Window::normalize($kept_to));
                add_settings_error('gi_integration_options', 'gi_booking_window', 'Datele calendarului de căutare nu au fost schimbate: scrie-le ca zz-ll-aaaa (de exemplu 01-05-2027), iar ultima zi să nu fie înaintea primei. Au rămas valorile de dinainte.', 'warning');
            }
        }
        $output['booking_from'] = $window['from'];
        $output['booking_to'] = $window['to'];
        if (!isset($input['gtm_id'])) {
            // Salvare dintr-un alt formular (sau dintr-o filă veche, deschisă înainte de actualizare): rândul „Cookie-uri și măsurare” nu a fost trimis, deci se păstrează ce era
            // (altfel bannerul s-ar opri și Tag Manager ar rămâne fără plasa de siguranță, pe tăcute).
            $output['consent_enabled'] = isset($previous_options['consent_enabled']) ? (int) $previous_options['consent_enabled'] : (int) $defaults['consent_enabled'];
            $output['gtm_id'] = isset($previous_options['gtm_id']) ? (string) $previous_options['gtm_id'] : (string) $defaults['gtm_id'];
        } else {
            $output['consent_enabled'] = empty($input['consent_enabled']) ? 0 : 1;
            $gtm_id = is_string($input['gtm_id']) ? strtoupper(preg_replace('/[^A-Za-z0-9\-]/', '', sanitize_text_field(wp_unslash($input['gtm_id'])))) : '';
            if ('' === $gtm_id || 1 === preg_match('~^GTM-[A-Z0-9]{4,12}$~', $gtm_id)) {
                $output['gtm_id'] = $gtm_id; // gol = fără măsurare, hotărât de proprietară
            } else {
                $output['gtm_id'] = isset($previous_options['gtm_id']) ? (string) $previous_options['gtm_id'] : (string) $defaults['gtm_id'];
                add_settings_error('gi_integration_options', 'gi_alte', 'Celelalte setări s-au salvat.', 'success');
                add_settings_error('gi_integration_options', 'gi_gtm_id', 'Codul Tag Manager nu arată ca un cod GTM-XXXXXXX și nu s-a schimbat. S-a păstrat: ' . ('' !== $output['gtm_id'] ? $output['gtm_id'] : '(gol)') . '.', 'error');
            }
        }
        $output['onsite_surcharge_enabled'] = empty($input['onsite_surcharge_enabled']) ? 0 : 1;
        $output['roi_required'] = empty($input['roi_required']) ? 0 : 1;
        $roi_version = isset($input['roi_version']) ? mb_substr(sanitize_text_field(wp_unslash($input['roi_version'])), 0, 60) : '';
        $output['roi_version'] = '' !== $roi_version ? $roi_version : $defaults['roi_version'];
        $percent = isset($input['onsite_surcharge_percent']) ? (float) str_replace(',', '.', (string) wp_unslash($input['onsite_surcharge_percent'])) : $defaults['onsite_surcharge_percent'];
        $output['onsite_surcharge_percent'] = max(0, min(100, $percent));
        $gateways = isset($input['onsite_surcharge_gateways']) ? (array) wp_unslash($input['onsite_surcharge_gateways']) : array();
        $output['onsite_surcharge_gateways'] = array_values(array_filter(array_map('sanitize_key', $gateways)));
        foreach (array('bungalow', 'glamping', 'camping', 'festivaluri', 'private') as $key) {
            $output['season_' . $key] = isset($input['season_' . $key]) ? sanitize_text_field(wp_unslash($input['season_' . $key])) : $defaults['season_' . $key];
        }
        return $output;
    }

    public static function menu() {
        add_options_page(
            'Grădina Ielelor — integrare',
            'Grădina Ielelor',
            'manage_options',
            'gi-integration',
            array(__CLASS__, 'render')
        );
    }

    public static function render() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $options = gi_options();
        $woo = class_exists('WooCommerce');
        $brw = shortcode_exists('ovabrw_search');
        ?>
        <div class="wrap">
            <h1>Grădina Ielelor — Site + rezervări</h1>
            <p>Interfața este randată server-side. Formularul React demonstrativ este <strong>dezactivat permanent și nu este inclus în pachet</strong>.</p>

            <h2>Stare dependențe</h2>
            <table class="widefat striped" style="max-width: 760px; margin-bottom: 24px;">
                <tbody>
                    <tr><th>WooCommerce</th><td><?php echo $woo ? '✓ detectat' : '✗ lipsă/inactiv'; ?></td></tr>
                    <tr><th>OVABRW — <code>[ovabrw_search]</code></th><td><?php echo $brw ? '✓ detectat' : '✗ lipsă/inactiv'; ?></td></tr>
                    <tr><th>Motor activ în template</th><td>WooCommerce + OVABRW</td></tr>
                    <tr><th>React demo</th><td>Dezactivat; fără JS React, fără handler de rezervare paralel</td></tr>
                </tbody>
            </table>

            <form method="post" action="options.php">
                <?php settings_fields('gi_integration_group'); ?>
                <table class="form-table" role="presentation">
                    <tr>
                        <th scope="row"><label for="gi-result-url">URL rezultate BRW</label></th>
                        <td>
                            <input class="regular-text" type="url" id="gi-result-url" name="gi_integration_options[result_url]" value="<?php echo esc_attr($options['result_url']); ?>">
                            <p class="description">Pagina WooCommerce pe care BRW afișează rezultatele căutării. Implicit: pagina Magazin configurată în WooCommerce, nu pagina Blog. Valoare detectată: <code><?php echo esc_html(gi_default_options()['result_url']); ?></code>.</p>
                        </td>
                    </tr>
                    <?php
                    $categories = array(
                        'category_camping_cort' => 'Categorie Camping — cort',
                        'category_camping_rulota' => 'Categorie Camping — rulotă',
                        'category_glamping' => 'Categorie Glamping',
                        'category_bungalow' => 'Categorie Bungalow',
                    );
                    foreach ($categories as $key => $label) :
                        ?>
                        <tr>
                            <th scope="row"><label for="gi-<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                            <td>
                                <input class="regular-text" type="text" id="gi-<?php echo esc_attr($key); ?>" name="gi_integration_options[<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($options[$key]); ?>">
                                <p class="description">Slug-ul categoriei din selectorul BRW, nu numele afișat.</p>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <tr>
                        <th scope="row">Adresele vechi</th>
                        <td>
                            <label><input type="checkbox" name="gi_integration_options[redirects_permanent]" value="1" <?php checked(!empty($options['redirects_permanent'])); ?>> Redirecționări permanente (301)</label>
                            <p class="description">Lasă nebifat în prima săptămână după lansare: redirecționările sunt temporare, iar dacă revii la site-ul vechi, browserele vizitatorilor nu rămân pe adresele noi. Bifează după 7 zile fără probleme (D+7), ca Google să mute definitiv adresele.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="gi-light-pages">Pagini ușoare (viteză)</label></th>
                        <td>
                            <select id="gi-light-pages" name="gi_integration_options[light_pages]">
                                <option value="0" <?php selected(GI_Light::level(), 0); ?>>Oprit (se încarcă tot, ca înainte)</option>
                                <option value="1" <?php selected(GI_Light::level(), 1); ?>>Paginile noi, fără prima pagină</option>
                                <option value="2" <?php selected(GI_Light::level(), 2); ?>>Toate paginile noi, inclusiv prima pagină</option>
                            </select>
                            <p class="description">Pe paginile noi (Glamping, Camping, Despre noi, Contact, Galerie, Harta, locurile din Grădină) nu se mai încarcă fișierele temei vechi, ale Elementor, ale modulului pentru hoteluri și ale cuponelor: pagina apare mult mai repede. Prima pagină are formularul real de rezervare; la „inclusiv prima pagină” rămâne doar ce îi trebuie formularului. Paginile magazinului, coșul, plata, contul și paginile vechi nu se ating. Dacă ceva arată altfel, alege „Oprit”: efectul e imediat.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="gi-booking-from">Calendarul de căutare (prima pagină)</label></th>
                        <td>
                            <label for="gi-booking-from">Prima zi:</label>
                            <input class="small-text" style="width:8em" type="text" id="gi-booking-from" name="gi_integration_options[booking_from]" value="<?php echo esc_attr($options['booking_from']); ?>" placeholder="zz-ll-aaaa" inputmode="numeric">
                            <label for="gi-booking-to" style="margin-left:1em">Ultima zi:</label>
                            <input class="small-text" style="width:8em" type="text" id="gi-booking-to" name="gi_integration_options[booking_to]" value="<?php echo esc_attr($options['booking_to']); ?>" placeholder="zz-ll-aaaa" inputmode="numeric">
                            <p class="description">Pe prima pagină, calendarul de la „Caută disponibilitatea” nu lasă să alegi zile mai devreme de prima zi sau mai târziu de ultima, și se deschide direct la prima zi. Scrie datele ca <strong>zz-ll-aaaa</strong> (acum: 01-05-2027 și 30-09-2027). Lasă goale ca să nu se limiteze nimic. Perioadele închise rămân blocate oricum în fiecare produs (BRW decide); aici se schimbă doar ce arată calendarul de căutare. Când sezonul se termină, calendarul revine singur la normal; pentru sezonul următor, scrie datele noi.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Cookie-uri și măsurare</th>
                        <td>
                            <label><input type="checkbox" name="gi_integration_options[consent_enabled]" value="1" <?php checked(!empty($options['consent_enabled'])); ?>> Afișează bannerul de cookie-uri; Tag Manager se încarcă numai după acord</label>
                            <p><label>Cod Tag Manager: <input class="regular-text" type="text" name="gi_integration_options[gtm_id]" value="<?php echo esc_attr($options['gtm_id']); ?>" placeholder="GTM-XXXXXXX" pattern="\s*[Gg][Tt][Mm]-[A-Za-z0-9]{4,12}\s*" title="De exemplu: GTM-ABC1234" style="max-width:200px;"></label></p>
                            <p class="description">Codul containerului din contul Google al asociației (tagmanager.google.com). Gol = nu se măsoară nimic. Dacă debifezi, bannerul dispare și Tag Manager nu se mai încarcă de aici (modulul GTM4WP, dacă e activ, își pune singur codul).</p>
                            <p class="description"><strong>GTM4WP (modulul vechi):</strong> <?php echo GI_Consent::gtm4wp_active() ? '✗ încă activ: codul lui din pagină se scoate oricum de banner, dar nu mai are rost; dezactivează-l din Module.' : '✓ oprit'; ?><br>
                            <strong>Pagina „Cookies”:</strong> <?php echo GI_Consent::policy_url() ? '✓ găsită (bannerul trimite la ea)' : '✗ lipsește (bannerul nu are link spre politică)'; ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Regulamentul la plată</th>
                        <td>
                            <label><input type="checkbox" name="gi_integration_options[roi_required]" value="1" <?php checked(!empty($options['roi_required'])); ?>> Clientul citește și bifează regulamentul înainte să finalizeze rezervarea</label>
                            <p><label>Versiunea regulamentului: <input class="regular-text" type="text" name="gi_integration_options[roi_version]" value="<?php echo esc_attr($options['roi_version']); ?>"></label></p>
                            <p class="description">Se salvează în fiecare comandă, împreună cu data, limba aleasă și un cod al textului exact. Când modifici regulamentul, schimbă aici versiunea (de exemplu, data). Textul vine din pagina „Regulament &amp; politici”.</p>
                            <?php
                            $roi_page = function_exists('gi_roi_page') ? gi_roi_page() : null;
                            $checkout_blocks = function_exists('gi_roi_checkout_uses_blocks') && gi_roi_checkout_uses_blocks();
                            $roi_archive = array_reverse((array) get_option('gi_roi_arhiva', array()), true);
                            ?>
                            <p class="description"><strong>Pagina regulamentului:</strong> <?php echo $roi_page ? '✓ găsită și publicată' : '✗ lipsește (pagina „Regulament &amp; politici” trebuie publicată; până atunci nu se cere bifa)'; ?><br>
                            <strong>Pagina de finalizare:</strong> <?php echo $checkout_blocks ? '✗ folosește blocuri: caseta cu regulamentul nu apare acolo. Revino la pagina clasică (shortcode [woocommerce_checkout])' : '✓ clasică'; ?><br>
                            <strong>Versiuni arhivate:</strong> <?php echo esc_html((string) count($roi_archive)); ?> (textul exact acceptat, păstrat pentru dovadă; nu se șterge)</p>
                            <?php if ($roi_archive) : ?>
                                <?php foreach ($roi_archive as $roi_hash => $roi_entry) : ?>
                                    <details style="margin:4px 0;"><summary>Versiunea <?php echo esc_html(isset($roi_entry['versiune']) ? $roi_entry['versiune'] : ''); ?> · prima acceptare <?php echo esc_html(isset($roi_entry['data']) ? str_replace('T', ' ', substr($roi_entry['data'], 0, 19)) : ''); ?> UTC · cod <?php echo esc_html(substr((string) $roi_hash, 0, 12)); ?></summary>
                                        <p><strong>Bifa:</strong> <?php echo esc_html(isset($roi_entry['eticheta']) ? $roi_entry['eticheta'] : ''); ?></p>
                                        <pre style="white-space:pre-wrap;max-height:320px;overflow:auto;background:#fff;border:1px solid #ccd0d4;padding:8px;"><?php echo esc_html(isset($roi_entry['text']) ? $roi_entry['text'] : ''); ?></pre>
                                    </details>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Plata la locație</th>
                        <td>
                            <label><input type="checkbox" name="gi_integration_options[onsite_surcharge_enabled]" value="1" <?php checked(!empty($options['onsite_surcharge_enabled'])); ?>> Tarif majorat când clientul alege plata la locație</label>
                            <p><label>Majorare: <input class="small-text" type="number" min="0" max="100" step="1" name="gi_integration_options[onsite_surcharge_percent]" value="<?php echo esc_attr($options['onsite_surcharge_percent']); ?>"> %</label></p>
                            <?php
                            $gateways = function_exists('WC') && WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
                            foreach ($gateways as $gateway_id => $gateway) :
                                ?>
                                <label style="display:block;margin:4px 0;"><input type="checkbox" name="gi_integration_options[onsite_surcharge_gateways][]" value="<?php echo esc_attr($gateway_id); ?>" <?php checked(in_array($gateway_id, (array) $options['onsite_surcharge_gateways'], true)); ?>> <?php echo esc_html(wp_strip_all_tags($gateway->get_method_title())); ?> <code><?php echo esc_html($gateway_id); ?></code><?php echo 'yes' === $gateway->enabled ? '' : ' (inactivă)'; ?></label>
                            <?php endforeach; ?>
                            <p class="description">Bifează numai metodele de plată la locație, niciodată NETOPIA. Majorarea apare ca rând separat înainte de plată și rămâne în comandă. Când e pornită, paginile spun și vizitatorilor: „Prețurile sunt pentru plata online, cu rezervarea garantată. Dacă alegi plata în locație, tariful e cu 10% mai mare, iar rezervarea nu e garantată.”</p>
                        </td>
                    </tr>
                    <?php foreach (array('bungalow' => 'Bungalow', 'glamping' => 'Glamping', 'camping' => 'Camping & rulote', 'festivaluri' => 'Festivaluri & tabere', 'private' => 'Evenimente private') as $key => $label) : ?>
                        <tr>
                            <th scope="row"><label for="gi-season-<?php echo esc_attr($key); ?>">Sezon <?php echo esc_html($label); ?></label></th>
                            <td>
                                <input class="regular-text" type="text" id="gi-season-<?php echo esc_attr($key); ?>" name="gi_integration_options[season_<?php echo esc_attr($key); ?>]" value="<?php echo esc_attr($options['season_' . $key]); ?>">
                                <p class="description">Apare pe pagina <?php echo esc_html($label); ?>, lângă prețuri și la întrebări (ex. „1 mai – 1 octombrie”). Gol = nu se afișează. Zilele din afara sezonului se închid separat, în fiecare produs BRW.</p>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </table>
                <?php submit_button('Salvează integrarea'); ?>
            </form>

            <?php if (function_exists('gi_pagini_render')) { gi_pagini_render(); } ?>

            <h2>Activarea paginii</h2>
            <ol>
                <li>Creează sau editează pagina principală WordPress.</li>
                <li>Selectează template-ul <strong>Grădina Ielelor — Pagina principală (rezervare)</strong>.</li>
                <li>Setează pagina drept pagină statică de pornire în Setări → Citire.</li>
                <li>Verifică o căutare reală BRW până la rezultate; nu folosi plăți live pe staging.</li>
            </ol>
            <p>Shortcode opțional pentru alte pagini: <code>[gradina_ielelor_booking]</code>. Acesta randează tot motorul BRW, nu un formular demonstrativ.</p>
        </div>
        <?php
    }
}
