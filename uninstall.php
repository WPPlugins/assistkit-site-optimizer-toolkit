<?php
// if uninstall.php is not called by WordPress, die
if (! defined('WP_UNINSTALL_PLUGIN')) {
    die;
}

wp_clear_scheduled_hook('assistkit_sot_privilege_audit_event');

// Privilege baselines, mail retries, and history are deliberately not autoloaded.
global $wpdb;
$assistkit_sot_privilege_options = $wpdb->get_col(
    $wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
        $wpdb->esc_like('assistkit_sot_privilege_') . '%'
    )
);
foreach ($assistkit_sot_privilege_options as $assistkit_sot_privilege_option) {
    delete_option($assistkit_sot_privilege_option);
}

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
