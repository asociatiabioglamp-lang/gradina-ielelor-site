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
// Rezervări (1.12.0): setările calendarelor (cu linkurile secrete), starea citirilor, lista internă a rezervărilor de pe site și tabelele
// rezervărilor la telefon și din calendare (cu numele și telefoanele clienților). Se șterg de tot: revenirea din docs/lansare.md (R1 oprește
// pluginul, R3 pune peste el o versiune mai veche, R4 restaurează backup-ul) nu ajunge aici; aici se ajunge numai la „Șterge” pluginul,
// adică la renunțarea la el. Detalii: docs/rezervari-panou.md, „Dacă ștergi pluginul”.
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}gi_rez_telefon"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}gi_rez_ical"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange
foreach (array('gi_ical_setari', 'gi_ical_stare', 'gi_ical_activ', 'gi_ical_gazda', 'gi_ical_manual', 'gi_ical_lacat', 'gi_ical_asteapta', 'gi_rez_conflicte', 'gi_rez_site_index', 'gi_rez_site_coada', 'gi_rez_site_ver', 'gi_rez_pastrare', 'gi_rez_db') as $gi_option) {
    delete_option($gi_option);
}
delete_transient('gi_ical_lacat');
foreach (array('gi_rezervari_ical', 'gi_rezervari_conflicte', 'gi_rezervari_zilnic', 'gi_rezervari_index') as $gi_hook) {
    wp_clear_scheduled_hook($gi_hook);
}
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
