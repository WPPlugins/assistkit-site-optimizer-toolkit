<?php
// if uninstall.php is not called by WordPress, die
if (! defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

wp_clear_scheduled_hook('assistkit_sot_privilege_audit_event');

// Remove non-autoloaded privilege and growth records, including interrupted snapshots.
global $wpdb;
$assistkit_sot_history_options = $wpdb->get_col(
    $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('assistkit_sot_privilege_') . '%',
        $wpdb->esc_like('assistkit_sot_growth_') . '%'
    )
);
foreach ($assistkit_sot_history_options as $assistkit_sot_history_option) {
    delete_option($assistkit_sot_history_option);
}

delete_option('assistkit_sot_last_auto_update');
delete_option('assistkit_sot_disable_random_redirects');

delete_transient('assistkit_sot_diagnostics_results');
delete_transient('assistkit_sot_freemius_detection');
delete_transient('assistkit_sot_autoload_source_scan');
delete_transient('assistkit_sot_cron_source_scan');
delete_option('assistkit_sot_autoload_changes');
delete_option('assistkit_sot_database_cleanup_items');
delete_option('assistkit_sot_cron_health_observations');
delete_option('assistkit_sot_cron_health_undo');
delete_option('assistkit_sot_cron_health_last_report');

foreach (wp_load_alloptions() as $assistkit_sot_option => $assistkit_sot_value) {
    if (strpos($assistkit_sot_option, 'assistkit_sot_') === 0) {
        delete_option($assistkit_sot_option);
    }
}
