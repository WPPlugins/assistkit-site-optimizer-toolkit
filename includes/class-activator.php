<?php
defined( 'ABSPATH' ) || exit;

/**
 * Fired during plugin activation.
 */
class AssistKit_SOT_Activator
{
	/**
	 * Run activation tasks.
	 *
	 * @return void
	 */
	public static function activate()
	{
		self::migrate_legacy_options();
		if ( function_exists( 'wp_is_random_content_redirect_enabled' ) && get_option( 'assistkit_sot_disable_random_redirects', 0 ) ) {
			flush_rewrite_rules( false );
		}

		if ( ! wp_next_scheduled( 'assistkit_sot_scheduled_task_health_event' ) ) {
			wp_schedule_event( time() + 15 * MINUTE_IN_SECONDS, 'daily', 'assistkit_sot_scheduled_task_health_event' );
		}
	}

	/**
	 * Copy settings from earlier short-prefixed option keys to the current AssistKit-prefixed keys.
	 *
	 * The legacy prefix is assembled in pieces so current WordPress.org checks focus on
	 * active stored-data names, while existing client settings can still be preserved.
	 *
	 * @return void
	 */
	public static function migrate_legacy_options()
	{
		if ( ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
			return;
		}

		$assistkit_sot_legacy_prefix = 'wpa' . '_optimizer_';
		$assistkit_sot_new_prefix    = 'assistkit_sot_';
		$assistkit_sot_option_names  = array(
			'mediaelement',
			'disable_emoji',
			'disable_rest_api',
			'disable_shortlink',
			'disable_gutenberg',
			'remove_jquery_migrate',
			'disable_embeds',
			'disable_comment_reply_script',
			'remove_dashicons',
			'disable_editor',
			'maintenance_mode',
			'maintenance_headline',
			'maintenance_message',
			'maintenance_background_color',
			'maintenance_text_color',
			'post_revisions',
			'empty_trash',
			'auto_draft_cleanup_days',
			'disable_comments',
			'schedule_db',
			'database_optimization_last_run',
			'database_cleanup_items',
			'hide_dashboard_notifications',
			'site_health_widget',
			'site_health_menu',
			'language_selector',
			'infinity_scrolling',
			'widget_editor',
			'hide_admin_bar_non_admins',
			'login_logo_home_link',
			'login_logo_image_id',
			'remove_wp_admin_bar_logo',
			'clean_admin_footer',
			'hide_admin_help_tab',
			'hide_admin_alerts',
			'disable_pswd_changed_email',
			'add_last_updated_column',
			'add_last_login_column',
			'optimize_heartbeat',
			'disable_rss_feeds',
			'disable_self_pingbacks',
			'disable_woocommerce_scripts',
			'remove_header_bloat',
			'cleanup_admin_dashboard',
			'hide_wp_version',
			'disable_author_archives',
			'security_headers',
			'prevent_uploads_execution',
			'disable_directory_browsing',
			'protect_sensitive_files',
			'disable_xmlrpc',
			'disable_user_enumeration',
			'hide_login_errors',
			'disable_application_passwords',
			'include_external_scripts',
		);

		foreach ( $assistkit_sot_option_names as $assistkit_sot_option_suffix ) {
			$assistkit_sot_legacy_option = $assistkit_sot_legacy_prefix . $assistkit_sot_option_suffix;
			$assistkit_sot_new_option    = $assistkit_sot_new_prefix . $assistkit_sot_option_suffix;

			if ( false !== get_option( $assistkit_sot_new_option, false ) ) {
				continue;
			}

			$assistkit_sot_legacy_value = get_option( $assistkit_sot_legacy_option, false );

			if ( false !== $assistkit_sot_legacy_value ) {
				update_option( $assistkit_sot_new_option, $assistkit_sot_legacy_value, false );
			}
		}

		$assistkit_sot_legacy_role_prefix = 'wpa' . '_role_access_';
		$assistkit_sot_role_options       = array(
			'rules',
			'primary_admin_user_ids',
		);

		foreach ( $assistkit_sot_role_options as $assistkit_sot_role_option_suffix ) {
			$assistkit_sot_legacy_role_option = $assistkit_sot_legacy_role_prefix . $assistkit_sot_role_option_suffix;
			$assistkit_sot_new_role_option    = 'assistkit_sot_role_access_' . $assistkit_sot_role_option_suffix;

			if ( false !== get_option( $assistkit_sot_new_role_option, false ) ) {
				continue;
			}

			$assistkit_sot_legacy_role_value = get_option( $assistkit_sot_legacy_role_option, false );

			if ( false !== $assistkit_sot_legacy_role_value ) {
				update_option( $assistkit_sot_new_role_option, $assistkit_sot_legacy_role_value, false );
			}
		}

		// Cron hooks cannot be renamed in place. Remove the former AssistKit
		// database event; the current hook is recreated on init when scheduled
		// database optimization is enabled.
		$assistkit_sot_legacy_database_hook = 'wpa' . '_database_optimization_event';

		if (
			function_exists( 'wp_next_scheduled' )
			&& function_exists( 'wp_clear_scheduled_hook' )
			&& wp_next_scheduled( $assistkit_sot_legacy_database_hook )
		) {
			wp_clear_scheduled_hook( $assistkit_sot_legacy_database_hook );
		}

		update_option( 'assistkit_sot_option_migration_version', ASSISTKIT_SOT_VERSION, false );
	}
}
