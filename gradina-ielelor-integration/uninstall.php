<?php
// Șterge exclusiv opțiunile acestui plugin; nu atinge paginile, produsele sau comenzile.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('gi_integration_options');
delete_option('gi_consent_cache_version');
delete_option('gi_puncte_rewrite');
delete_option('gi_galerie_aplicata');
delete_transient('gi_galerie_lipsa');

// Zona echipei: opțiunile, rolul „Vânzări (Grădina)” și drepturile adăugate la roluri. Conturile colegilor rămân (fără rol).
delete_option('gi_zona_rewrite');
delete_option('gi_zona_roluri');
delete_option('gi_zona_limite');
// Istoricul (tabelul gi_istoric) se păstrează: e istoric. Se poate șterge din baza de date, dacă nu mai e nevoie de el.
delete_option('gi_istoric_db');
delete_option('gi_rezervari_rewrite');
delete_option('gi_fisa_setari');
delete_option('gi_fise_db');
delete_option('gi_harta');
delete_option('gi_harta_rewrite');
// Rezervări (1.12.0): setările calendarelor (cu linkurile secrete), starea citirilor, lista internă a rezervărilor de pe site.
// Tabelele gi_rez_telefon și gi_rez_ical se păstrează, ca istoricul; se pot șterge din baza de date, dacă nu mai e nevoie de ele.
delete_option('gi_ical_setari');
delete_option('gi_ical_stare');
delete_option('gi_ical_activ');
delete_transient('gi_ical_lacat');
delete_option('gi_rez_conflicte');
delete_option('gi_rez_site_index');
delete_option('gi_rez_db');
wp_clear_scheduled_hook('gi_rezervari_ical');
wp_clear_scheduled_hook('gi_rezervari_conflicte');
remove_role('gi_vanzari');
remove_role('gi_receptie');
foreach (array('administrator', 'shop_manager', 'editor') as $gi_role_name) {
    $gi_role = get_role($gi_role_name);
    if ($gi_role) {
        foreach (array('gi_zona', 'gi_vouchere', 'gi_vouchere_toate', 'gi_copaci', 'gi_echipa', 'gi_receptie', 'gi_fise_vezi', 'gi_rezervari', 'gi_ocupare', 'gi_rezervari_istoric', 'gi_rezervari_sume', 'gi_rezervari_setari') as $gi_cap) {
            $gi_role->remove_cap($gi_cap);
        }
    }
}
