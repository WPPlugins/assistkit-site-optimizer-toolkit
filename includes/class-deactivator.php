<?php
defined('ABSPATH') || exit;
/**
 * Fired during plugin deactivation.
 *
 * This class defines all code necessary to run during the plugin's deactivation.
 *
 */
class AssistKit_SOT_Deactivator
{
    public static function deactivate()
    {
        if ( function_exists( 'wp_is_random_content_redirect_enabled' ) && get_option( 'assistkit_sot_disable_random_redirects', 0 ) ) {
            remove_filter( 'wp_enable_random_content_redirect', array( 'AssistKit_SOT_Public', 'assistkit_sot_random_redirects' ) );
            flush_rewrite_rules( false );
        }
        wp_clear_scheduled_hook( 'assistkit_sot_database_optimization_event' );
        wp_clear_scheduled_hook( 'assistkit_sot_scheduled_task_health_event' );
        wp_clear_scheduled_hook( 'assistkit_sot_privilege_audit_event' );
        wp_clear_scheduled_hook( 'wpa' . '_database_optimization_event' );
        delete_transient( 'assistkit_sot_diagnostics_results' );
        delete_transient( 'assistkit_sot_cron_source_scan' );
    }
}
