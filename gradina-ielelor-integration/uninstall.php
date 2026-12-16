<?php
// Șterge exclusiv opțiunile acestui plugin; nu atinge paginile, produsele sau comenzile.
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('gi_integration_options');
delete_option('gi_early_booking');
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
remove_role('gi_vanzari');
remove_role('gi_receptie');
foreach (array('administrator', 'shop_manager', 'editor') as $gi_role_name) {
    $gi_role = get_role($gi_role_name);
    if ($gi_role) {
        foreach (array('gi_zona', 'gi_vouchere', 'gi_vouchere_toate', 'gi_copaci', 'gi_echipa', 'gi_receptie', 'gi_fise_vezi') as $gi_cap) {
            $gi_role->remove_cap($gi_cap);
        }
    }
}
