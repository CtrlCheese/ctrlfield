<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('ctrlfield_pro_license_refresh');
wp_clear_scheduled_hook('ctrlfield_pro_weekly_purge');

// Content stays unless the site chose to delete it (CtrlField → Settings).
if (! get_option('ctrlfield_delete_data')) {
    return;
}

global $wpdb;

// Field groups, post types and settings made in the admin.
foreach ([
    'ctrlfield_ui_field_groups',
    'ctrlfield_ui_post_types',
    'ctrlfield_ui_taxonomies',
    'ctrlfield_ui_post_types_flush',
    'ctrlfield_cpt_menu_folder',
    'ctrlfield_acf_compat',
    'ctrlfield_acf_field_keys',
    'ctrlfield_acf_group_map',
    'ctrlfield_delete_data',
    '_ctrlfield_rel_tables',
    '_ctrlfield_pro_google_maps_api_key',
    '_ctrlfield_pro_mapbox_api_key',
    '_ctrlfield_pro_license_last_valid',
] as $ctrlf_option) {
    delete_option($ctrlf_option);
}
$wpdb->delete($wpdb->postmeta, ['meta_key' => '_ctrlfield_data_backup']);

// Remove all field data stored in post, term, user and comment meta.
$wpdb->delete($wpdb->postmeta,    ['meta_key' => '_ctrlfield_data']);
$wpdb->delete($wpdb->termmeta,    ['meta_key' => '_ctrlfield_data']);
$wpdb->delete($wpdb->usermeta,    ['meta_key' => '_ctrlfield_data']);
$wpdb->delete($wpdb->commentmeta, ['meta_key' => '_ctrlfield_data']);

// Remove all indexed meta keys (_ctrlfield_idx_*).
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like('_ctrlfield_idx_') . '%'
    )
);
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like('_ctrlfield_idx_') . '%'
    )
);
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like('_ctrlfield_idx_') . '%'
    )
);

// Remove options page data (_ctrlfield_options_*).
$wpdb->query(
    $wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like('_ctrlfield_options_') . '%'
    )
);

// Pro: license and webhook options (and the removed audit log's flag).
delete_option('_ctrlfield_pro_license_key');
delete_option('_ctrlfield_pro_instance_id');
delete_option('_ctrlfield_pro_license_cache');
delete_option('_ctrlfield_pro_webhook_secret');
delete_option('_ctrlf_pro_audit_log_db_version');

// Pro: drop all tables created by CtrlField (CCT tables, and the removed audit log's).
// Table names come from the DB itself (not user input), but we validate format before use.
$ctrlf_prefix = $wpdb->prefix . 'ctrlf_';
$tables       = $wpdb->get_col(
    $wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($ctrlf_prefix) . '%')
);

foreach ($tables as $table) {
    if (is_string($table) && preg_match('/^[a-zA-Z0-9_$]+$/', $table)) {
        $wpdb->query("DROP TABLE IF EXISTS `{$table}`"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }
}
