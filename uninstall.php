<?php
// if uninstall.php is not called by WordPress, die
if (! defined('WP_UNINSTALL_PLUGIN')) {
    die;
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
