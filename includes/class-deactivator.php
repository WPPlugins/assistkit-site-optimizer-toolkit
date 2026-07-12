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
        wp_clear_scheduled_hook( 'assistkit_sot_database_optimization_event' );
        delete_transient( 'assistkit_sot_diagnostics_results' );
    }
}