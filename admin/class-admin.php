<?php
defined('ABSPATH') || exit;
/**
 * The admin-specific functionality of the plugin.
 *
 * The main code for the admin facing interface.
 *
 ******************************************/

class AssistKit_SOT_Admin
{
    private $plugin_name;
    private $version;

    public static $plugin_homepage = 'https://www.wpassist.ca/wordpress-plugins/site-optimizer-security-toolkit/';
    public static $settings_url = '/wp-admin/admin.php?page=assistkit-site-optimizer-toolkit';

    public function __construct( $plugin_name, $version )
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    public static function assistkit_sot_nonce () {
        return wp_create_nonce( 'assistkit_sot_nonce' );
    } 

    /**
     * Return the plugins or themes currently stored in WordPress' auto-update option.
     *
     * @param string $type plugin|theme.
     * @return array<int, array<string, string>>
     */
    public static function assistkit_sot_get_auto_update_items( $type )
    {
        $type        = 'theme' === $type ? 'theme' : 'plugin';
        $option_name = 'theme' === $type ? 'auto_update_themes' : 'auto_update_plugins';
        $enabled     = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) get_site_option( $option_name, array() ) ) ) ) );
        $items       = array();

        if ( 'plugin' === $type ) {
            if ( ! function_exists( 'get_plugins' ) ) {
                require_once ABSPATH . 'wp-admin/includes/plugin.php';
            }

            $all_plugins = get_plugins();

            foreach ( $enabled as $plugin_file ) {
                $name = isset( $all_plugins[ $plugin_file ]['Name'] ) && $all_plugins[ $plugin_file ]['Name']
                    ? $all_plugins[ $plugin_file ]['Name']
                    : $plugin_file;

                $items[] = array(
                    'key'    => $plugin_file,
                    'name'   => sanitize_text_field( wp_strip_all_tags( $name ) ),
                    'detail' => $plugin_file,
                );
            }
        } else {
            $all_themes = wp_get_themes();

            foreach ( $enabled as $stylesheet ) {
                $name = isset( $all_themes[ $stylesheet ] )
                    ? $all_themes[ $stylesheet ]->get( 'Name' )
                    : $stylesheet;

                $items[] = array(
                    'key'    => $stylesheet,
                    'name'   => sanitize_text_field( wp_strip_all_tags( $name ) ),
                    'detail' => $stylesheet,
                );
            }
        }

        usort(
            $items,
            static function ( $a, $b ) {
                return strcasecmp( $a['name'], $b['name'] );
            }
        );

        return $items;
    }

    /**
     * Remove selected plugins or themes from WordPress' auto-update option.
     *
     * This only clears WordPress' stored per-item auto-update selections. It does
     * not override host-level policies or custom filters that force auto-updates.
     *
     * @param string              $type plugin|theme.
     * @param array<int, string>  $items Items to disable. Empty means disable all stored items.
     * @return int Number of entries removed.
     */
    public static function assistkit_sot_disable_auto_update_items( $type, $items = array() )
    {
        $type        = 'theme' === $type ? 'theme' : 'plugin';
        $option_name = 'theme' === $type ? 'auto_update_themes' : 'auto_update_plugins';
        $current     = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) get_site_option( $option_name, array() ) ) ) ) );
        $items       = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', (array) $items ) ) ) );

        if ( empty( $items ) ) {
            $items = $current;
        }

        $remaining = array_values( array_diff( $current, $items ) );
        update_site_option( $option_name, $remaining );

        return count( $current ) - count( $remaining );
    }

    /**
     * Return a summary of WordPress automatic update policy.
     *
     * AssistKit reports WordPress' current update settings and lets administrators
     * clear stored per-plugin/per-theme auto-update selections from the settings
     * screen. It does not force auto-updates on or override host-level policy.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function assistkit_sot_get_update_status_rows()
    {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins          = get_plugins();
        $plugin_total         = count( $all_plugins );
        $plugin_enabled_count = count( self::assistkit_sot_get_auto_update_items( 'plugin' ) );

        $all_themes          = wp_get_themes();
        $theme_total         = count( $all_themes );
        $theme_enabled_count = count( self::assistkit_sot_get_auto_update_items( 'theme' ) );

        $global_disabled_default = defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED;
        $global_disabled         = (bool) apply_filters( 'automatic_updater_disabled', $global_disabled_default );
        $major_core_enabled      = (bool) apply_filters( 'allow_major_auto_core_updates', false );
        $minor_core_enabled      = (bool) apply_filters( 'allow_minor_auto_core_updates', true );
        $dev_core_enabled        = (bool) apply_filters( 'allow_dev_auto_core_updates', false );
        $translation_enabled     = (bool) apply_filters( 'auto_update_translation', true, null );

        return array(
            array(
                'label'      => __( 'Global automatic updater disabled', 'assistkit-site-optimizer-toolkit' ),
                'value'      => $global_disabled ? __( 'Yes', 'assistkit-site-optimizer-toolkit' ) : __( 'No', 'assistkit-site-optimizer-toolkit' ),
                'state'      => $global_disabled ? 'warning' : 'ok',
                'note'       => __( 'Reports whether another plugin, MU-plugin, constant, or filter has disabled the background updater globally.', 'assistkit-site-optimizer-toolkit' ),
                'full_width' => true,
            ),
            array(
                'label' => __( 'Major core auto-updates', 'assistkit-site-optimizer-toolkit' ),
                'value' => $major_core_enabled ? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' ),
                'state' => $major_core_enabled ? 'warning' : 'neutral',
                'note'  => __( 'Major releases can introduce larger changes and are often managed manually on client sites.', 'assistkit-site-optimizer-toolkit' ),
            ),
            array(
                'label' => __( 'Minor/security core auto-updates', 'assistkit-site-optimizer-toolkit' ),
                'value' => $minor_core_enabled ? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' ),
                'state' => $minor_core_enabled ? 'ok' : 'warning',
                'note'  => __( 'Minor WordPress releases usually include maintenance and security fixes.', 'assistkit-site-optimizer-toolkit' ),
            ),
            array(
                'label' => __( 'Development core auto-updates', 'assistkit-site-optimizer-toolkit' ),
                'value' => $dev_core_enabled ? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' ),
                'state' => $dev_core_enabled ? 'warning' : 'neutral',
                'note'  => __( 'Development version updates should normally be disabled on production client sites.', 'assistkit-site-optimizer-toolkit' ),
            ),
            array(
                'label' => __( 'Translation auto-updates', 'assistkit-site-optimizer-toolkit' ),
                'value' => $translation_enabled ? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' ),
                'state' => $translation_enabled ? 'ok' : 'neutral',
                'note'  => __( 'Translation updates are usually low-risk and help keep localized WordPress files current.', 'assistkit-site-optimizer-toolkit' ),
            ),
            array(
                'label'         => __( 'Plugin auto-updates', 'assistkit-site-optimizer-toolkit' ),
                'value'         => sprintf(
                    /* translators: 1: enabled plugin count, 2: total plugin count. */
                    __( '%1$d of %2$d enabled', 'assistkit-site-optimizer-toolkit' ),
                    $plugin_enabled_count,
                    $plugin_total
                ),
                'state'         => $plugin_enabled_count > 0 ? 'warning' : 'neutral',
                'note'          => $plugin_enabled_count > 0
                    ? __( 'Click the status pill to review plugins stored in WordPress auto-updates and disable selected entries.', 'assistkit-site-optimizer-toolkit' )
                    : __( 'No plugins are currently stored in WordPress per-plugin auto-updates.', 'assistkit-site-optimizer-toolkit' ),
                'type'          => 'plugin',
                'enabled_count' => $plugin_enabled_count,
                'total_count'   => $plugin_total,
                'manageable'    => $plugin_enabled_count > 0,
            ),
            array(
                'label'         => __( 'Theme auto-updates', 'assistkit-site-optimizer-toolkit' ),
                'value'         => sprintf(
                    /* translators: 1: enabled theme count, 2: total theme count. */
                    __( '%1$d of %2$d enabled', 'assistkit-site-optimizer-toolkit' ),
                    $theme_enabled_count,
                    $theme_total
                ),
                'state'         => $theme_enabled_count > 0 ? 'warning' : 'neutral',
                'note'          => $theme_enabled_count > 0
                    ? __( 'Click the status pill to review themes stored in WordPress auto-updates and disable selected entries.', 'assistkit-site-optimizer-toolkit' )
                    : __( 'No themes are currently stored in WordPress per-theme auto-updates.', 'assistkit-site-optimizer-toolkit' ),
                'type'          => 'theme',
                'enabled_count' => $theme_enabled_count,
                'total_count'   => $theme_total,
                'manageable'    => $theme_enabled_count > 0,
            ),
        );
    }



/**
     * Add Plugin Settings link on Plugin page
     *
     * @since  1.0
     * @access public
     ********************/
    public function assistkit_sot_add_settings_link( $links )
    {
        $settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=assistkit-site-optimizer-toolkit' ) ) . '">' . esc_html__( 'Settings', 'assistkit-site-optimizer-toolkit' ) . '</a>';

        if ( is_array( $links ) ) {
            array_unshift( $links, $settings_link );
        }

        return $links;
    }

    /**
     * Register the settings needed for the plugin
     *
     * @since  1.0
     * @access public
     *********************/
    public function assistkit_sot_register_options()
    {      
        register_setting(
            $this->plugin_name,
            'assistkit_sot_mediaelement',
            array( 'type' => 'number','sanitize_callback' => 'absint', 'default' => 0 )
        );

        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_emoji',
            array( 'type' => 'number','sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_rest_api',
            array( 'type' => 'number','sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_gutenberg',
            array( 'type' => 'number','sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_remove_jquery_migrate',
            array( 'type' => 'number','sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_embeds',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_comment_reply_script',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_remove_dashicons',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_editor',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_maintenance_mode',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_maintenance_headline',
            array( 'type' => 'string', 'sanitize_callback' => 'sanitize_text_field', 'default' => 'Website Under Maintenance' )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_maintenance_message',
            array( 'type' => 'string', 'sanitize_callback' => 'sanitize_textarea_field', 'default' => 'We are currently performing scheduled maintenance. Please check back soon.' )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_maintenance_background_color',
            array( 'type' => 'string', 'sanitize_callback' => 'sanitize_hex_color', 'default' => '#f6f7f7' )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_maintenance_text_color',
            array( 'type' => 'string', 'sanitize_callback' => 'sanitize_hex_color', 'default' => '#1d2327' )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_post_revisions',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 10 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_empty_trash',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 30 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_auto_draft_cleanup_days',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 3 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_comments',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_schedule_db',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_hide_dashboard_notifications',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_site_health_widget',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_site_health_menu',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_language_selector',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_infinity_scrolling',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_widget_editor',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_hide_admin_bar_non_admins',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_login_logo_home_link',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_login_logo_image_id',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_remove_wp_admin_bar_logo',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_clean_admin_footer',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_hide_admin_help_tab',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_hide_admin_alerts',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
		register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_pswd_changed_email',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_add_last_updated_column',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_add_last_login_column',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );

        register_setting(
            $this->plugin_name,
            'assistkit_sot_optimize_heartbeat',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_rss_feeds',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_self_pingbacks',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_woocommerce_scripts',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_remove_header_bloat',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_cleanup_admin_dashboard',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_hide_wp_version',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_author_archives',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_security_headers',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
		register_setting(
            $this->plugin_name,
            'assistkit_sot_prevent_uploads_execution',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_directory_browsing',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_protect_sensitive_files',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
		register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_xmlrpc',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_user_enumeration',
            array('type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0)
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_hide_login_errors',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );
        register_setting(
            $this->plugin_name,
            'assistkit_sot_disable_application_passwords',
            array( 'type' => 'number', 'sanitize_callback' => 'absint', 'default' => 0 )
        );        
    }

    /**
     * Set the default Define constants here
     *
     * @since  1.0
     * @access public
     *********************/
    public function assistkit_sot_set_standard_defines()
    {
        // Reserved for future plugin-prefixed constants only.
    }
    /**
     * Set the user-defined values for various features
     *
     * @since  1.0
     * @access public
     *********************/
    public function assistkit_sot_set_feature_options()
    {
        if ( get_option( 'assistkit_sot_disable_editor', 0 ) ) {
            add_filter( 'map_meta_cap', array( $this, 'assistkit_sot_disable_file_editor_caps' ), 10, 4 );
        }

        // Disable Comments
        if ( get_option( 'assistkit_sot_disable_comments', 0 ) ) {
            add_filter( 'comments_open', '__return_false', 20, 2 );
            add_filter( 'pings_open', '__return_false', 20, 2 );
        }

        // Always register the database optimization cron handler and check the schedule.
        // This lets the plugin clear the scheduled event when the setting is disabled.
        add_action( 'assistkit_sot_database_optimization_event', [$this, 'assistkit_sot_run_database_optimization'] );
        $this->assistkit_sot_maybe_schedule_database_optimization();

        // Maintenance Mode: show visitors a temporary page while administrators can keep working.
        if ( get_option( 'assistkit_sot_maintenance_mode', 0 ) ) {
            add_action( 'template_redirect', array( $this, 'assistkit_sot_render_maintenance_mode' ), 0 );
            add_action( 'admin_notices', array( $this, 'assistkit_sot_maintenance_mode_admin_notice' ) );
        }

        // Hide dashboard update notifications for all users
        if (get_option('assistkit_sot_hide_dashboard_notifications', 0)) {
            add_action('admin_menu', [$this, 'assistkit_sot_hide_update_nag']);
        }
			
        // Hide Site Health Widget
        if (get_option('assistkit_sot_site_health_widget', 0)) {
            add_action('wp_dashboard_setup', [$this, 'assistkit_sot_remove_site_health_widget']);
        }

        // Remove Site Health Menu
        if (get_option('assistkit_sot_site_health_menu', 0)) {
            add_action('admin_menu', [$this, 'assistkit_sot_remove_site_health_submenu'], 999);
        }
		
		// disabel language switcher on login page
        if ( get_option( 'assistkit_sot_language_selector', 0 ) ) {
		    add_filter( 'login_display_language_dropdown', '__return_false' );
        }

		// enable Media page infinity scrolling
        if ( get_option( 'assistkit_sot_infinity_scrolling', 0 ) ) {
		    add_filter( 'media_library_infinite_scrolling', '__return_true' );
        }

		// Disables the block editor from managing widgets.
        if ( get_option( 'assistkit_sot_widget_editor', 0 ) ) {
		    add_filter( 'use_widgets_block_editor', '__return_false' );
        }

        // Hide the frontend admin bar for users who cannot manage site settings.
        if ( get_option( 'assistkit_sot_hide_admin_bar_non_admins', 0 ) ) {
            add_filter( 'show_admin_bar', array( $this, 'assistkit_sot_hide_admin_bar_for_non_admins' ) );
        }

        // Link the login screen logo back to the site homepage.
        if ( get_option( 'assistkit_sot_login_logo_home_link', 0 ) ) {
            add_filter( 'login_headerurl', array( $this, 'assistkit_sot_login_logo_home_url' ) );
            add_filter( 'login_headertext', array( $this, 'assistkit_sot_login_logo_site_name' ) );
        }

        // Replace the login screen WordPress logo with a custom Media Library image.
        if ( absint( get_option( 'assistkit_sot_login_logo_image_id', 0 ) ) ) {
            add_action( 'login_enqueue_scripts', array( $this, 'assistkit_sot_login_logo_custom_image_style' ), 99 );
        }

        // Remove the WordPress logo dropdown from the admin bar.
        if ( get_option( 'assistkit_sot_remove_wp_admin_bar_logo', 0 ) ) {
            add_action( 'admin_bar_menu', array( $this, 'assistkit_sot_remove_wp_logo_from_admin_bar' ), 999 );
        }

        // Clean up default WordPress admin footer branding/version text.
        if ( get_option( 'assistkit_sot_clean_admin_footer', 0 ) ) {
            add_filter( 'admin_footer_text', array( $this, 'assistkit_sot_clean_admin_footer_text' ), 999 );
            add_filter( 'update_footer', array( $this, 'assistkit_sot_clean_admin_footer_text' ), 999 );
        }

        // Remove the contextual Help tab from admin screens for a cleaner client dashboard.
        if ( get_option( 'assistkit_sot_hide_admin_help_tab', 0 ) ) {
            add_action( 'current_screen', array( $this, 'assistkit_sot_hide_admin_help_tab' ) );
        }

        // Remove some annoying admin notices.
        if ( get_option( 'assistkit_sot_hide_admin_alerts', 0 ) ) {
            add_action( 'login_enqueue_scripts', array( $this, 'assistkit_sot_admin_theme_style' ) );
        }
		
		/* stop password changed email notification to admin user */
		if ( get_option( 'assistkit_sot_disable_pswd_changed_email', 0 ) ) {
			remove_action('after_password_reset', 'wp_password_change_notification');
		}

        // Cleanup default WordPress dashboard widgets.
        if ( get_option( 'assistkit_sot_cleanup_admin_dashboard', 0 ) ) {
            add_action( 'admin_init', array( $this, 'assistkit_sot_remove_welcome_panel' ), 1 );
            add_action( 'load-index.php', array( $this, 'assistkit_sot_remove_welcome_panel' ), 1 );
            add_action( 'wp_dashboard_setup', array( $this, 'assistkit_sot_cleanup_admin_dashboard' ), 999 );
        }

        // Optimize Heartbeat API in wp-admin.
        if ( get_option( 'assistkit_sot_optimize_heartbeat', 0 ) ) {
            add_filter( 'heartbeat_settings', array( $this, 'assistkit_sot_optimize_heartbeat_settings' ) );
            add_action( 'admin_enqueue_scripts', array( $this, 'assistkit_sot_disable_heartbeat_on_post_editor' ), 99 );
        }

        // Hide WordPress version number from generator output and asset URLs.
        if ( get_option( 'assistkit_sot_hide_wp_version', 0 ) ) {
            remove_action( 'wp_head', 'wp_generator' );
            add_filter( 'the_generator', '__return_false' );
            add_filter( 'style_loader_src', array( $this, 'assistkit_sot_remove_wp_version_from_asset_url' ), 9999 );
            add_filter( 'script_loader_src', array( $this, 'assistkit_sot_remove_wp_version_from_asset_url' ), 9999 );
        }

        // Add common lightweight security headers.
        if ( get_option( 'assistkit_sot_security_headers', 0 ) ) {
            add_action( 'send_headers', array( $this, 'assistkit_sot_add_security_headers' ) );
        }

        /*
         * .htaccess marker blocks are updated only when one of the related
         * settings changes via AJAX. This avoids touching .htaccess during
         * plugin installation, activation, or routine settings page loads.
         */

    }

    // Schedule the database optimization event.
    public function assistkit_sot_maybe_schedule_database_optimization()
    {
        $enabled   = (bool) get_option( 'assistkit_sot_schedule_db', 0 );
        $timestamp = wp_next_scheduled( 'assistkit_sot_database_optimization_event' );

        if ( $enabled ) {
            if ( ! $timestamp ) {
                wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'assistkit_sot_database_optimization_event' );
            }

            return;
        }

        if ( $timestamp ) {
            $this->assistkit_sot_unschedule_database_optimization();
        }
    }

    public function assistkit_sot_unschedule_database_optimization()
    {
        wp_clear_scheduled_hook('assistkit_sot_database_optimization_event');
    }


    // Define the database optimization tasks.
    public function assistkit_sot_run_database_optimization( $force = false )
    {
        if ( ! $force && ! get_option( 'assistkit_sot_schedule_db', 0 ) ) {
            return array(
                'status' => 'skipped',
                'reason' => 'disabled',
            );
        }

        global $wpdb;

        $result = array(
            'status'                              => 'complete',
            'ran_at'                              => current_time( 'timestamp' ),
            'post_revisions_deleted'              => 0,
            'auto_drafts_deleted'                 => 0,
            'trashed_posts_deleted'               => 0,
            'spam_comments_deleted'               => 0,
            'orphaned_postmeta_deleted'           => 0,
            'orphaned_commentmeta_deleted'        => 0,
            'orphaned_termmeta_deleted'           => 0,
            'orphaned_term_relationships_deleted' => 0,
            'expired_transients_deleted'          => 0,
            'tables_optimized'                    => 0,
        );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Database cleanup and table optimization require direct SQL and should not be cached.

        // Prune existing post/page revisions so the database reflects the configured revision limit.
        $revision_limit = absint( get_option( 'assistkit_sot_post_revisions', 10 ) );

        if ( $revision_limit > 0 ) {
            $revision_parent_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = %s AND post_parent > 0 LIMIT %d",
                    'revision',
                    5000
                )
            );

            if ( ! empty( $revision_parent_ids ) ) {
                foreach ( $revision_parent_ids as $revision_parent_id ) {
                    $revision_ids = $wpdb->get_col(
                        $wpdb->prepare(
                            "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d ORDER BY post_date DESC, ID DESC",
                            'revision',
                            absint( $revision_parent_id )
                        )
                    );

                    if ( empty( $revision_ids ) || count( $revision_ids ) <= $revision_limit ) {
                        continue;
                    }

                    $revision_ids_to_delete = array_slice( array_map( 'absint', $revision_ids ), $revision_limit );

                    foreach ( $revision_ids_to_delete as $revision_id ) {
                        if ( wp_delete_post( absint( $revision_id ), true ) ) {
                            $result['post_revisions_deleted']++;
                        }
                    }
                }
            }
        }

        // Cleanup old auto-drafts using the configured retention window.
        $auto_draft_days = absint( get_option( 'assistkit_sot_auto_draft_cleanup_days', 3 ) );

        if ( $auto_draft_days > 0 ) {
            $deleted_auto_drafts = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->posts} WHERE post_status = %s AND post_date < DATE_SUB( NOW(), INTERVAL %d DAY )",
                    'auto-draft',
                    $auto_draft_days
                )
            );

            $result['auto_drafts_deleted'] = max( 0, (int) $deleted_auto_drafts );
        }

        // Delete trashed posts only when they are older than the configured trash retention window.
        $trash_days = absint( get_option( 'assistkit_sot_empty_trash', 30 ) );

        if ( $trash_days > 0 ) {
            $trash_cutoff  = time() - ( DAY_IN_SECONDS * $trash_days );
            $trashed_posts = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT p.ID
                    FROM {$wpdb->posts} p
                    LEFT JOIN {$wpdb->postmeta} pm
                        ON p.ID = pm.post_id AND pm.meta_key = %s
                    WHERE p.post_status = %s
                        AND (
                            ( pm.meta_value REGEXP '^[0-9]+$' AND CAST( pm.meta_value AS UNSIGNED ) < %d )
                            OR ( pm.meta_id IS NULL AND p.post_modified < DATE_SUB( NOW(), INTERVAL %d DAY ) )
                        )
                    LIMIT 500",
                    '_wp_trash_meta_time',
                    'trash',
                    $trash_cutoff,
                    $trash_days
                )
            );

            if ( ! empty( $trashed_posts ) ) {
                foreach ( $trashed_posts as $trashed_post_id ) {
                    if ( wp_delete_post( (int) $trashed_post_id, true ) ) {
                        $result['trashed_posts_deleted']++;
                    }
                }
            }
        }

        // Count expired transients before cleanup so the result is visible after delete_expired_transients().
        $expired_transients = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d",
                $wpdb->esc_like( '_transient_timeout_' ) . '%',
                time()
            )
        );
        $result['expired_transients_deleted'] = max( 0, (int) $expired_transients );

        // Delete spam comments.
        $deleted_spam = $wpdb->query(
            "DELETE FROM {$wpdb->comments}
            WHERE comment_approved = 'spam'"
        );
        $result['spam_comments_deleted'] = max( 0, (int) $deleted_spam );

        // Delete orphaned post meta.
        $deleted_orphaned_postmeta = $wpdb->query(
            "DELETE pm FROM {$wpdb->postmeta} pm
            LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE p.ID IS NULL"
        );
        $result['orphaned_postmeta_deleted'] = max( 0, (int) $deleted_orphaned_postmeta );

        // Delete orphaned comment meta.
        $deleted_orphaned_commentmeta = $wpdb->query(
            "DELETE cm FROM {$wpdb->commentmeta} cm
            LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id
            WHERE c.comment_ID IS NULL"
        );
        $result['orphaned_commentmeta_deleted'] = max( 0, (int) $deleted_orphaned_commentmeta );

        // Delete orphaned term meta.
        $deleted_orphaned_termmeta = $wpdb->query(
            "DELETE tm FROM {$wpdb->termmeta} tm
            LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id
            WHERE t.term_id IS NULL"
        );
        $result['orphaned_termmeta_deleted'] = max( 0, (int) $deleted_orphaned_termmeta );

        // Delete orphaned term relationships.
        $deleted_orphaned_term_relationships = $wpdb->query(
            "DELETE tr FROM {$wpdb->term_relationships} tr
            LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id
            WHERE p.ID IS NULL"
        );
        $result['orphaned_term_relationships_deleted'] = max( 0, (int) $deleted_orphaned_term_relationships );

        // Remove expired transients.
        delete_expired_transients();

        // Optimize database tables.
        $tables = $wpdb->get_results( 'SHOW TABLES', ARRAY_N );

        foreach ( $tables as $table ) {
            if ( empty( $table[0] ) ) {
                continue;
            }

            $table_name = (string) $table[0];

            if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table_name ) ) {
                continue;
            }

            $table_name = esc_sql( $table_name );
            $optimized  = $wpdb->query( "OPTIMIZE TABLE `{$table_name}`" );

            if ( false !== $optimized ) {
                $result['tables_optimized']++;
            }
        }

        update_option( 'assistkit_sot_database_optimization_last_run', $result, false );

        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

        return $result;
    }

    public static function assistkit_sot_format_database_optimization_summary( $result )
    {
        if ( empty( $result ) || ! is_array( $result ) || empty( $result['ran_at'] ) ) {
            return esc_html__( 'Not run yet.', 'assistkit-site-optimizer-toolkit' );
        }

        $ran_at = date_i18n(
            get_option( 'date_format' ) . ' ' . get_option( 'time_format' ),
            absint( $result['ran_at'] )
        );

        return sprintf(
            /* translators: 1: date/time, 2: revisions, 3: auto-drafts, 4: trashed posts, 5: expired transients, 6: tables. */
            esc_html__( 'Last run: %1$s. Deleted %2$d revision(s), %3$d auto-draft(s), %4$d trashed post(s), and %5$d expired transient(s). Optimized %6$d table(s).', 'assistkit-site-optimizer-toolkit' ),
            $ran_at,
            absint( $result['post_revisions_deleted'] ?? 0 ),
            absint( $result['auto_drafts_deleted'] ?? 0 ),
            absint( $result['trashed_posts_deleted'] ?? 0 ),
            absint( $result['expired_transients_deleted'] ?? 0 ),
            absint( $result['tables_optimized'] ?? 0 )
        );
    }

    public function assistkit_sot_disable_file_editor_caps( $caps, $cap, $user_id, $args )
    {
        unset( $user_id, $args );

        if ( in_array( $cap, array( 'edit_plugins', 'edit_themes', 'edit_files' ), true ) ) {
            return array( 'do_not_allow' );
        }

        return $caps;
    }

    public function assistkit_sot_remove_welcome_panel()
    {
        remove_action( 'welcome_panel', 'wp_welcome_panel' );

        if ( is_user_logged_in() ) {
            update_user_meta( get_current_user_id(), 'show_welcome_panel', 0 );
        }
    }

    public function assistkit_sot_cleanup_admin_dashboard()
    {
        remove_meta_box( 'dashboard_quick_press', 'dashboard', 'side' );
        remove_meta_box( 'dashboard_primary', 'dashboard', 'side' );
        remove_meta_box( 'dashboard_secondary', 'dashboard', 'side' );
        remove_meta_box( 'dashboard_right_now', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_activity', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_site_health', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_incoming_links', 'dashboard', 'normal' );
        remove_meta_box( 'dashboard_plugins', 'dashboard', 'normal' );
    }

    public function assistkit_sot_optimize_heartbeat_settings( $settings )
    {
        $settings['interval'] = 60;
        return $settings;
    }

    public function assistkit_sot_disable_heartbeat_on_post_editor()
    {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

        if ( ! $screen ) {
            return;
        }

        if ( in_array( $screen->base, array( 'post', 'post-new' ), true ) ) {
            wp_deregister_script( 'heartbeat' );
        }
    }

    public function assistkit_sot_remove_wp_version_from_asset_url( $src )
    {
        if ( strpos( $src, 'ver=' . get_bloginfo( 'version' ) ) !== false ) {
            $src = remove_query_arg( 'ver', $src );
        }

        return $src;
    }

    public function assistkit_sot_add_security_headers()
    {
        if (headers_sent()) {
            return;
        }

        header_remove('X-Powered-By');
        header_remove('X-Pingback');

        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Download-Options: noopen');
        header('X-Permitted-Cross-Domain-Policies: none');

        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), fullscreen=(self)');

        header('Cross-Origin-Embedder-Policy: unsafe-none');
        header('Cross-Origin-Opener-Policy: unsafe-none');
        header('Cross-Origin-Resource-Policy: cross-origin');

        if (is_ssl()) {
            header('Strict-Transport-Security: max-age=63072000; includeSubDomains');
            header("Content-Security-Policy: upgrade-insecure-requests; frame-ancestors 'self'");
        }
    }

    public function assistkit_sot_manage_htaccess_security_rules()
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        $uploads_updated = $this->assistkit_sot_update_uploads_htaccess_rules();
        $root_updated    = $this->assistkit_sot_update_root_htaccess_rules();

        return (bool) ( $uploads_updated && $root_updated );
    }

    private function assistkit_sot_update_uploads_htaccess_rules()
    {
        $uploads = wp_upload_dir( null, false );

        if ( empty( $uploads['basedir'] ) ) {
            return false;
        }

        $uploads_dir = trailingslashit( $uploads['basedir'] );

        if ( ! wp_mkdir_p( $uploads_dir ) ) {
            return false;
        }

        $htaccess_file = $uploads_dir . '.htaccess';
        $rules         = array();

        if ( get_option( 'assistkit_sot_prevent_uploads_execution', 0 ) ) {
            $rules = array(
                '<IfModule mod_authz_core.c>',
                '    <FilesMatch "\.(?:php|phtml|php[0-9]?|phar|cgi|pl|py|sh|bash|ksh|csh|zsh|asp|aspx|jsp)$">',
                '        Require all denied',
                '    </FilesMatch>',
                '</IfModule>',
                '<IfModule !mod_authz_core.c>',
                '    <FilesMatch "\.(?:php|phtml|php[0-9]?|phar|cgi|pl|py|sh|bash|ksh|csh|zsh|asp|aspx|jsp)$">',
                '        Order allow,deny',
                '        Deny from all',
                '    </FilesMatch>',
                '</IfModule>',
            );
        }

        return $this->assistkit_sot_update_htaccess_marker_block( $htaccess_file, 'WPA Optimizer Uploads Execution Protection', $rules );
    }

    private function assistkit_sot_update_root_htaccess_rules()
    {
        $htaccess_file = trailingslashit( ABSPATH ) . '.htaccess';

        $directory_browsing_rules = array();

        if ( get_option( 'assistkit_sot_disable_directory_browsing', 0 ) ) {
            $directory_browsing_rules = array(
                'Options -Indexes',
            );
        }

        $directory_browsing_updated = $this->assistkit_sot_update_htaccess_marker_block( $htaccess_file, 'WPA Optimizer Directory Browsing Protection', $directory_browsing_rules );

        $sensitive_file_rules = array();

        if ( get_option( 'assistkit_sot_protect_sensitive_files', 0 ) ) {
            $sensitive_file_rules = array(
                '<IfModule mod_rewrite.c>',
                '    RewriteEngine On',
                '    RewriteRule ^(?:\.htaccess|\.htpasswd|wp-config\.php|readme\.html|license\.txt|composer\.(?:json|lock)|package(?:-lock)?\.json|yarn\.lock|\.env|php\.ini|php\.log|error_log|debug\.log|[^/]+\.(?:bak|backup|old|orig|save|swp|swo|sql|sqlite|db|tar|tgz|gz|zip|rar|7z|log|ini|conf|config|yml|yaml|json))$ - [F,L,NC]',
                '</IfModule>',
                '<FilesMatch "^(?:\.htaccess|\.htpasswd|wp-config\.php|readme\.html|license\.txt|\.env|php\.ini|php\.log|error_log|debug\.log)$">',
                '    <IfModule mod_authz_core.c>',
                '        Require all denied',
                '    </IfModule>',
                '    <IfModule !mod_authz_core.c>',
                '        Order allow,deny',
                '        Deny from all',
                '    </IfModule>',
                '</FilesMatch>',
            );
        }

        $sensitive_files_updated = $this->assistkit_sot_update_htaccess_marker_block( $htaccess_file, 'WPA Optimizer Sensitive Files Protection', $sensitive_file_rules );

        return (bool) ( $directory_browsing_updated && $sensitive_files_updated );
    }


    private function assistkit_sot_update_htaccess_marker_block( $file, $marker, $rules )
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        $rules = array_values( array_filter( array_map( 'rtrim', (array) $rules ), 'strlen' ) );

        $filesystem = $this->assistkit_sot_get_wp_filesystem();

        if ( ! $filesystem ) {
            return false;
        }

        $file      = wp_normalize_path( $file );
        $directory = wp_normalize_path( dirname( $file ) );

        if ( ! $filesystem->is_dir( $directory ) ) {
            return false;
        }

        $contents = '';

        if ( $filesystem->exists( $file ) ) {
            $contents = $filesystem->get_contents( $file );

            if ( false === $contents ) {
                return false;
            }
        } elseif ( empty( $rules ) ) {
            return true;
        }

        $original_contents = str_replace( array( "\r\n", "\r" ), "\n", (string) $contents );
        $contents          = $original_contents;

        // Remove any existing block for this marker before deciding whether to re-add it.
        // This removes both active blocks and empty WordPress-generated marker blocks left by
        // previous versions, including the generated advisory comments from insert_with_markers().
        $quoted_marker     = preg_quote( $marker, '/' );
        $pattern           = '/^[ \t]*# BEGIN ' . $quoted_marker . '[ \t]*\n.*?^[ \t]*# END ' . $quoted_marker . '[ \t]*(?:\n|$)/ms';
        $has_marker_block  = (bool) preg_match( $pattern, $contents );

        if ( empty( $rules ) && ! $has_marker_block ) {
            return true;
        }

        $contents = preg_replace( $pattern, '', $contents );
        $contents = preg_replace( "/[ \t]+\n/", "\n", (string) $contents );
        $contents = preg_replace( "/\n{3,}/", "\n\n", (string) $contents );
        $contents = trim( (string) $contents );

        if ( ! empty( $rules ) ) {
            $block = '# BEGIN ' . $marker . "\n" . implode( "\n", $rules ) . "\n" . '# END ' . $marker;

            if ( '' !== $contents ) {
                $contents .= "\n\n";
            }

            $contents .= $block;
        }

        if ( '' !== $contents ) {
            $contents .= "\n";
        }

        if ( $contents === $original_contents ) {
            return true;
        }

        $mode = defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644;

        return (bool) $filesystem->put_contents( $file, $contents, $mode );
    }

    private function assistkit_sot_get_wp_filesystem()
    {
        global $wp_filesystem;

        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if ( ! WP_Filesystem() ) {
            return false;
        }

        return $wp_filesystem;
    }

    public function assistkit_sot_hide_update_nag()
    {
        remove_action('admin_notices', 'update_nag', 3);
    }

    public function assistkit_sot_remove_site_health_widget()
    {
        global $wp_meta_boxes;

        unset($wp_meta_boxes['dashboard']['normal']['core']['dashboard_site_health']);
    }

    public function assistkit_sot_remove_site_health_submenu()
    {
        remove_submenu_page('tools.php', 'site-health.php');
    }

    public function assistkit_sot_hide_admin_bar_for_non_admins( $show )
    {
        if ( current_user_can( 'manage_options' ) ) {
            return $show;
        }

        return false;
    }

    public function assistkit_sot_login_logo_home_url()
    {
        return home_url( '/' );
    }

    public function assistkit_sot_login_logo_site_name()
    {
        return get_bloginfo( 'name' );
    }

    public function assistkit_sot_login_logo_custom_image_style()
    {
        $image_id = absint( get_option( 'assistkit_sot_login_logo_image_id', 0 ) );

        if ( ! $image_id ) {
            return;
        }

        $image_url = wp_get_attachment_image_url( $image_id, 'full' );

        if ( ! $image_url ) {
            return;
        }

        $max_logo_width = 200;
        $logo_width     = $max_logo_width;
        $logo_height    = 80;
        $metadata       = wp_get_attachment_metadata( $image_id );

        if ( is_array( $metadata ) && ! empty( $metadata['width'] ) && ! empty( $metadata['height'] ) ) {
            $source_width  = absint( $metadata['width'] );
            $source_height = absint( $metadata['height'] );

            if ( $source_width > 0 && $source_height > 0 ) {
                /*
                 * Treat 200px as the maximum display width, not a forced width.
                 * Smaller source images should not be enlarged because that can
                 * make compact logos look blurry or visually distorted.
                 */
                $logo_width  = min( $max_logo_width, $source_width );
                $logo_height = max( 40, (int) round( ( $logo_width / $source_width ) * $source_height ) );
            }
        }

        $custom_css = sprintf(
            'body.login div#login h1 a{width:%1$dpx;max-width:90%%;height:%2$dpx;background-image:url(%3$s);background-size:contain;background-position:center center;background-repeat:no-repeat;font-size:inherit;}',
            absint( $logo_width ),
            absint( $logo_height ),
            esc_url_raw( $image_url )
        );

        wp_register_style( 'assistkit-sot-login-logo', false, array( 'login' ), ASSISTKIT_SOT_VERSION );
        wp_enqueue_style( 'assistkit-sot-login-logo' );
        wp_add_inline_style( 'assistkit-sot-login-logo', $custom_css );
    }

    public function assistkit_sot_remove_wp_logo_from_admin_bar( $wp_admin_bar )
    {
        if ( is_object( $wp_admin_bar ) && method_exists( $wp_admin_bar, 'remove_node' ) ) {
            $wp_admin_bar->remove_node( 'wp-logo' );
        }
    }

    public function assistkit_sot_clean_admin_footer_text( $text = '' )
    {
        return '';
    }

    public function assistkit_sot_hide_admin_help_tab( $screen )
    {
        if ( is_object( $screen ) && method_exists( $screen, 'remove_help_tabs' ) ) {
            $screen->remove_help_tabs();
        }
    }

    public function assistkit_sot_hide_admin_help_tab_output()
    {
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

        if ( is_object( $screen ) && method_exists( $screen, 'remove_help_tabs' ) ) {
            $screen->remove_help_tabs();
        }
    }

    public function assistkit_sot_admin_theme_style()
    {
        wp_enqueue_style(
            'assistkit-site-optimizer-toolkit-admin-global',
            plugin_dir_url( __FILE__ ) . 'assets/css/wpa-optimizer-admin-global.css',
            array(),
            $this->version,
            'all'
        );
    }

    /**
     * Render the public maintenance mode page for visitors.
     *
     * @return void
     */
    public function assistkit_sot_render_maintenance_mode()
    {
        if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }

        if ( is_user_logged_in() && current_user_can( 'manage_options' ) ) {
            return;
        }

        $headline         = get_option( 'assistkit_sot_maintenance_headline', esc_html__( 'Website Under Maintenance', 'assistkit-site-optimizer-toolkit' ) );
        $message          = get_option( 'assistkit_sot_maintenance_message', esc_html__( 'We are currently performing scheduled maintenance. Please check back soon.', 'assistkit-site-optimizer-toolkit' ) );
        $background_color = sanitize_hex_color( get_option( 'assistkit_sot_maintenance_background_color', '#f6f7f7' ) );
        $text_color       = sanitize_hex_color( get_option( 'assistkit_sot_maintenance_text_color', '#1d2327' ) );
        $background_color = $background_color ? $background_color : '#f6f7f7';
        $text_color       = $text_color ? $text_color : '#1d2327';
        $maintenance_css  = plugins_url( 'public/assets/css/assistkit-sot-maintenance.css', dirname( __DIR__ ) . '/assistkit-site-optimizer-toolkit.php' );
        $custom_css       = sprintf(
            ':root{--assistkit-sot-maintenance-bg:%1$s;--assistkit-sot-maintenance-text:%2$s;}',
            $background_color,
            $text_color
        );
        $site_name        = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
        $login_logo_id    = absint( get_option( 'assistkit_sot_login_logo_image_id', 0 ) );
        $theme_logo_id    = absint( get_theme_mod( 'custom_logo' ) );
        $logo_id          = $login_logo_id ? $login_logo_id : $theme_logo_id;
        $logo_url         = $logo_id ? wp_get_attachment_image_url( $logo_id, 'full' ) : '';

        wp_enqueue_style( 'assistkit-sot-maintenance', $maintenance_css, array(), ASSISTKIT_SOT_VERSION );
        wp_add_inline_style( 'assistkit-sot-maintenance', $custom_css );

        status_header( 503 );
        nocache_headers();
        header( 'Retry-After: 3600' );

        ?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php bloginfo( 'charset' ); ?>">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?php echo esc_html( $site_name ); ?></title>
    <?php wp_site_icon(); ?>
    <?php wp_print_styles( array( 'assistkit-sot-maintenance' ) ); ?>
</head>
<body>
    <main class="assistkit-sot-maintenance-page" role="main">
        <?php if ( $logo_url ) : ?>
            <img class="assistkit-sot-maintenance-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $site_name ); ?>">
        <?php endif; ?>
        <p class="assistkit-sot-maintenance-site-title"><?php echo esc_html( $site_name ); ?></p>
        <h1><?php echo esc_html( $headline ); ?></h1>
        <p><?php echo nl2br( esc_html( $message ) ); ?></p>
    </main>
</body>
</html><?php
        exit;
    }

    /**
     * Show an admin notice while maintenance mode is active.
     *
     * @return void
     */
    public function assistkit_sot_maintenance_mode_admin_notice()
    {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        $settings_url = admin_url( 'admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-system' );
        ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php echo esc_html__( 'Maintenance Mode is active.', 'assistkit-site-optimizer-toolkit' ); ?></strong>
                <?php echo esc_html__( 'Visitors are seeing the maintenance page.', 'assistkit-site-optimizer-toolkit' ); ?>
                <a href="<?php echo esc_url( $settings_url ); ?>"><?php echo esc_html__( 'Manage System settings', 'assistkit-site-optimizer-toolkit' ); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * Enqueue minimalCSS scripts
     *
     * @since  1.0
     * @since  1.6.6 Replace wp_localize_script with wp_add_inline_script
     * @access public
     ********************/
    public function assistkit_sot_enqueue_scripts( $hook )
    {
        if ( ! is_admin() ) {
            return;
        }

        if ( get_option( 'assistkit_sot_hide_admin_help_tab', 0 ) || get_option( 'assistkit_sot_hide_admin_alerts', 0 ) ) {
            wp_enqueue_style(
                'assistkit-site-optimizer-toolkit-admin-global',
                plugin_dir_url( __FILE__ ) . 'assets/css/wpa-optimizer-admin-global.css',
                array(),
                $this->version,
                'all'
            );
        }

        $allowed_pages = [
            'toplevel_page_assistkit-site-optimizer-toolkit',
            'assistkit-site-optimizer-toolkit_page_assistkit-sot-role-access',
                    ];

        if (! in_array($hook, $allowed_pages, true)) {
            return;
        }        

        wp_enqueue_style( $this->plugin_name, plugin_dir_url(__FILE__) . 'assets/css/wpa-optimizer-admin.css', array(), $this->version, 'all' );
        
        wp_register_script( $this->plugin_name, plugin_dir_url(__FILE__) . 'assets/js/wpa-optimizer-admin.js', array( 'jquery', 'wp-i18n' ), $this->version, true );
        wp_enqueue_script( $this->plugin_name );


        wp_set_script_translations( $this->plugin_name, 'assistkit-site-optimizer-toolkit', dirname( plugin_dir_path( __FILE__ ) ) . '/languages' );

        if ( in_array( $hook, array( 'toplevel_page_assistkit-site-optimizer-toolkit' ), true ) ) {
            wp_enqueue_media();

            wp_add_inline_script( $this->plugin_name, 'const mcss_params = ' . wp_json_encode( array(
                'ajaxurl' => admin_url( 'admin-ajax.php' ),
                'pluginURL' => plugin_dir_url(__FILE__),
                'mediaTitle' => esc_html__( 'Select Login Logo', 'assistkit-site-optimizer-toolkit' ),
                'mediaButton' => esc_html__( 'Use This Image', 'assistkit-site-optimizer-toolkit' ),
            ) ), 'before' );

        }

    }

    public function assistkit_sot_feedback_form( )
    {
        echo wp_kses_post('<div id="assistkit_sot_optimizer-form-feedback" class="assistkit_sot_optimizer-form-feedback"></div>');
    }

}