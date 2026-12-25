<?php
defined('ABSPATH') || exit;
/**
 *
 * This class defines various utility and helper functions.
 *
 */
class AssistKit_SOT_Utils
{
    public static $allowed_html = array(
        'a' => array(
            'href'        => array(),
            'class'       => array(),
            'title'       => array(),
            'plugin-slug' => array(),
            ),
        'div' => array(
            'class'  => array(),
        ),
        'h2'  => array(
            'class'  => array(),
        ),
        'br'    => array(),
        'p'     => array(),
        'em'    => array(),
        'strong'=> array(),
        'i'     => array(),
    );

    public static $allowed_select_html = array(
	    'option' => array(
		    'value' 	=> array(), 
		    'selected' 	=> array() 
	    )
    );


    /**
     * Sanitize function for register setting for arrays
     *
     * @since  1.7.5
     * @access public
     * @return string Returns sanitized array
     ********************/
    public static function assistkit_sot_sanitize_array( $array )
    {
        return map_deep( $array, 'sanitize_text_field' );
    }
    /**
     * 
     */
    public static function convert_list_to_array ( $content )
    {
        //replace comma with newline
        $value = str_replace( ",", "\r\n", $content );

        //if newline was added after comma for certain selectors, remove the additional newline
        $value = preg_replace( "/( \R ){2,}/", "$1", $value );

        $array = explode( "\n", str_replace( "\r", "", $value ) );
        
        $array = array_unique(
            array_map(
                'sanitize_text_field',
                array_filter( $array, function ( $var ) {
                    return $var !== null && $var !== false && $var !== "";
                })
            )
        );

        return $array;
    }


    /**
     * Build array of settings values
     *
      ********************/
    public static function assistkit_sot_get_current_options()
    {
        $current_options = [];

        try {

            $current_options = array( 
                'assistkit_sot_mediaelement'            => self::assistkit_sot_get_option( 'assistkit_sot_mediaelement' ),
                'assistkit_sot_disable_emoji'           => self::assistkit_sot_get_option( 'assistkit_sot_disable_emoji' ),
                'assistkit_sot_disable_rest_api'        => self::assistkit_sot_get_option( 'assistkit_sot_disable_rest_api' ),
                'assistkit_sot_disable_shortlink'       => self::assistkit_sot_get_option( 'assistkit_sot_disable_shortlink' ),
                'assistkit_sot_disable_gutenberg'       => self::assistkit_sot_get_option( 'assistkit_sot_disable_gutenberg' ),
                'assistkit_sot_remove_jquery_migrate'   => self::assistkit_sot_get_option( 'assistkit_sot_remove_jquery_migrate' ),
                'assistkit_sot_disable_embeds'           => self::assistkit_sot_get_option( 'assistkit_sot_disable_embeds' ),
                'assistkit_sot_disable_comment_reply_script' => self::assistkit_sot_get_option( 'assistkit_sot_disable_comment_reply_script' ),
                'assistkit_sot_remove_dashicons'        => self::assistkit_sot_get_option( 'assistkit_sot_remove_dashicons' ),
                'assistkit_sot_disable_editor'          => self::assistkit_sot_get_option( 'assistkit_sot_disable_editor' ),
                'assistkit_sot_redirect_debug_log'    => self::assistkit_sot_get_option( 'assistkit_sot_redirect_debug_log' ),
                'assistkit_sot_maintenance_mode'         => self::assistkit_sot_get_option( 'assistkit_sot_maintenance_mode' ),
                'assistkit_sot_maintenance_headline'     => self::assistkit_sot_get_option( 'assistkit_sot_maintenance_headline' ),
                'assistkit_sot_maintenance_message'      => self::assistkit_sot_get_option( 'assistkit_sot_maintenance_message' ),
                'assistkit_sot_maintenance_background_color' => self::assistkit_sot_get_option( 'assistkit_sot_maintenance_background_color' ),
                'assistkit_sot_maintenance_text_color' => self::assistkit_sot_get_option( 'assistkit_sot_maintenance_text_color' ),
                'assistkit_sot_post_revisions'          => self::assistkit_sot_get_option( 'assistkit_sot_post_revisions' ),
                'assistkit_sot_empty_trash'             => self::assistkit_sot_get_option( 'assistkit_sot_empty_trash' ),
                'assistkit_sot_auto_draft_cleanup_days' => self::assistkit_sot_get_option( 'assistkit_sot_auto_draft_cleanup_days' ),
                'assistkit_sot_disable_comments'        => self::assistkit_sot_get_option( 'assistkit_sot_disable_comments' ),
                'assistkit_sot_schedule_db'             => self::assistkit_sot_get_option( 'assistkit_sot_schedule_db' ),
                'assistkit_sot_hide_dashboard_notifications' => self::assistkit_sot_get_option( 'assistkit_sot_hide_dashboard_notifications' ),            
                'assistkit_sot_site_health_widget'      => self::assistkit_sot_get_option( 'assistkit_sot_site_health_widget' ),
                'assistkit_sot_site_health_menu'        => self::assistkit_sot_get_option( 'assistkit_sot_site_health_menu' ),
                'assistkit_sot_language_selector'       => self::assistkit_sot_get_option( 'assistkit_sot_language_selector' ),
                'assistkit_sot_infinity_scrolling'      => self::assistkit_sot_get_option( 'assistkit_sot_infinity_scrolling' ),
                'assistkit_sot_widget_editor'           => self::assistkit_sot_get_option( 'assistkit_sot_widget_editor' ),
                'assistkit_sot_hide_admin_bar_non_admins' => self::assistkit_sot_get_option( 'assistkit_sot_hide_admin_bar_non_admins' ),
                'assistkit_sot_login_logo_home_link'      => self::assistkit_sot_get_option( 'assistkit_sot_login_logo_home_link' ),
                'assistkit_sot_login_logo_image_id'       => self::assistkit_sot_get_option( 'assistkit_sot_login_logo_image_id' ),
                'assistkit_sot_remove_wp_admin_bar_logo'  => self::assistkit_sot_get_option( 'assistkit_sot_remove_wp_admin_bar_logo' ),
                'assistkit_sot_clean_admin_footer'       => self::assistkit_sot_get_option( 'assistkit_sot_clean_admin_footer' ),
                'assistkit_sot_hide_admin_help_tab'     => self::assistkit_sot_get_option( 'assistkit_sot_hide_admin_help_tab' ),
                'assistkit_sot_hide_admin_alerts'       => self::assistkit_sot_get_option( 'assistkit_sot_hide_admin_alerts' ),
				'assistkit_sot_disable_pswd_changed_email'  => self::assistkit_sot_get_option( 'assistkit_sot_disable_pswd_changed_email' ),
                'assistkit_sot_add_last_updated_column'     => self::assistkit_sot_get_option( 'assistkit_sot_add_last_updated_column' ),
                'assistkit_sot_add_last_login_column'       => self::assistkit_sot_get_option( 'assistkit_sot_add_last_login_column' ),
                'assistkit_sot_optimize_heartbeat'         => self::assistkit_sot_get_option( 'assistkit_sot_optimize_heartbeat' ),
                'assistkit_sot_disable_random_redirects'   => self::assistkit_sot_get_option( 'assistkit_sot_disable_random_redirects' ),
                'assistkit_sot_disable_rss_feeds'          => self::assistkit_sot_get_option( 'assistkit_sot_disable_rss_feeds' ),
                'assistkit_sot_disable_self_pingbacks'     => self::assistkit_sot_get_option( 'assistkit_sot_disable_self_pingbacks' ),
                'assistkit_sot_disable_woocommerce_scripts'=> self::assistkit_sot_get_option( 'assistkit_sot_disable_woocommerce_scripts' ),
                'assistkit_sot_remove_header_bloat'        => self::assistkit_sot_get_option( 'assistkit_sot_remove_header_bloat' ),
                'assistkit_sot_cleanup_admin_dashboard'    => self::assistkit_sot_get_option( 'assistkit_sot_cleanup_admin_dashboard' ),
                'assistkit_sot_hide_wp_version'            => self::assistkit_sot_get_option( 'assistkit_sot_hide_wp_version' ),
                'assistkit_sot_disable_author_archives'    => self::assistkit_sot_get_option( 'assistkit_sot_disable_author_archives' ),
                'assistkit_sot_security_headers'           => self::assistkit_sot_get_option( 'assistkit_sot_security_headers' ),
                'assistkit_sot_disable_xmlrpc'              => self::assistkit_sot_get_option( 'assistkit_sot_disable_xmlrpc' ),
                'assistkit_sot_disable_user_enumeration'    => self::assistkit_sot_get_option('assistkit_sot_disable_user_enumeration'),
                'assistkit_sot_hide_login_errors'           => self::assistkit_sot_get_option( 'assistkit_sot_hide_login_errors' ),
                'assistkit_sot_disable_application_passwords'=> self::assistkit_sot_get_option( 'assistkit_sot_disable_application_passwords' ),
                'assistkit_sot_prevent_uploads_execution'   => self::assistkit_sot_get_option( 'assistkit_sot_prevent_uploads_execution' ),
                'assistkit_sot_disable_directory_browsing'  => self::assistkit_sot_get_option( 'assistkit_sot_disable_directory_browsing' ),
                'assistkit_sot_protect_sensitive_files'     => self::assistkit_sot_get_option( 'assistkit_sot_protect_sensitive_files' ),
            );

        } catch ( Exception $e ) {

        }

        return $current_options;
    }

    /**
     * Retrieve individual settings value
     *
     ********************/
    public static function assistkit_sot_get_option( $option_name )
    {
        $option_value = '';

        try {
            switch ( $option_name ) {

                case 'assistkit_sot_mediaelement':
                    $option_value = get_option( 'assistkit_sot_mediaelement', 0 );
                    break;
                case 'assistkit_sot_disable_emoji':
                    $option_value = get_option( 'assistkit_sot_disable_emoji', 0 );
                    break;   
                case 'assistkit_sot_disable_rest_api':
                    $option_value = get_option( 'assistkit_sot_disable_rest_api', 0 );
                    break;   
                case 'assistkit_sot_disable_gutenberg':
                    $option_value = get_option( 'assistkit_sot_disable_gutenberg', 0 );
                    break;
                case 'assistkit_sot_remove_jquery_migrate':
                    $option_value = get_option( 'assistkit_sot_remove_jquery_migrate', 0 );
                    break;
                case 'assistkit_sot_disable_embeds':
                    $option_value = get_option( 'assistkit_sot_disable_embeds', 0 );
                    break;
                case 'assistkit_sot_disable_comment_reply_script':
                    $option_value = get_option( 'assistkit_sot_disable_comment_reply_script', 0 );
                    break;
                case 'assistkit_sot_remove_dashicons':
                    $option_value = get_option( 'assistkit_sot_remove_dashicons', 0 );
                    break;
                case 'assistkit_sot_disable_editor':
                    $option_value = get_option( 'assistkit_sot_disable_editor', 0 );
                    break;
                case 'assistkit_sot_redirect_debug_log':
                    $option_value = get_option( 'assistkit_sot_redirect_debug_log', 0 );
                    break;
                case 'assistkit_sot_maintenance_mode':
                    $option_value = get_option( 'assistkit_sot_maintenance_mode', 0 );
                    break;
                case 'assistkit_sot_maintenance_headline':
                    $option_value = get_option( 'assistkit_sot_maintenance_headline', 'Website Under Maintenance' );
                    break;
                case 'assistkit_sot_maintenance_message':
                    $option_value = get_option( 'assistkit_sot_maintenance_message', 'We are currently performing scheduled maintenance. Please check back soon.' );
                    break;
                case 'assistkit_sot_maintenance_background_color':
                    $option_value = get_option( 'assistkit_sot_maintenance_background_color', '#f6f7f7' );
                    break;
                case 'assistkit_sot_maintenance_text_color':
                    $option_value = get_option( 'assistkit_sot_maintenance_text_color', '#1d2327' );
                    break;
                case 'assistkit_sot_post_revisions':
                    $option_value = get_option( 'assistkit_sot_post_revisions', 10 );
                    break;
                case 'assistkit_sot_empty_trash':
                    $option_value = get_option( 'assistkit_sot_empty_trash', 30 );
                    break;
                case 'assistkit_sot_auto_draft_cleanup_days':
                    $option_value = get_option( 'assistkit_sot_auto_draft_cleanup_days', 3 );
                    break;
                case 'assistkit_sot_disable_comments':
                    $option_value = get_option( 'assistkit_sot_disable_comments', 0 );
                    break;
                case 'assistkit_sot_schedule_db':
                    $option_value = get_option( 'assistkit_sot_schedule_db', 0 );
                    break;
                case 'assistkit_sot_hide_dashboard_notifications':
                    $option_value = get_option( 'assistkit_sot_hide_dashboard_notifications', 0 );
                    break;                
                case 'assistkit_sot_site_health_widget':
                    $option_value = get_option( 'assistkit_sot_site_health_widget', 0 );
                    break;
                case 'assistkit_sot_site_health_menu':
                    $option_value = get_option( 'assistkit_sot_site_health_menu', 0 );
                    break;
                case 'assistkit_sot_language_selector':
                    $option_value = get_option( 'assistkit_sot_language_selector', 0 );
                    break;
                case 'assistkit_sot_infinity_scrolling':
                    $option_value = get_option( 'assistkit_sot_infinity_scrolling', 0 );
                    break;
                case 'assistkit_sot_widget_editor':
                    $option_value = get_option( 'assistkit_sot_widget_editor', 0 );
                    break;
                case 'assistkit_sot_hide_admin_bar_non_admins':
                    $option_value = get_option( 'assistkit_sot_hide_admin_bar_non_admins', 0 );
                    break;
                case 'assistkit_sot_login_logo_home_link':
                    $option_value = get_option( 'assistkit_sot_login_logo_home_link', 0 );
                    break;
                case 'assistkit_sot_login_logo_image_id':
                    $option_value = get_option( 'assistkit_sot_login_logo_image_id', 0 );
                    break;
                case 'assistkit_sot_remove_wp_admin_bar_logo':
                    $option_value = get_option( 'assistkit_sot_remove_wp_admin_bar_logo', 0 );
                    break;
                case 'assistkit_sot_clean_admin_footer':
                    $option_value = get_option( 'assistkit_sot_clean_admin_footer', 0 );
                    break;
                case 'assistkit_sot_hide_admin_help_tab':
                    $option_value = get_option( 'assistkit_sot_hide_admin_help_tab', 0 );
                    break;
                case 'assistkit_sot_hide_admin_alerts':
                    $option_value = get_option( 'assistkit_sot_hide_admin_alerts', 0 );
                    break;					
				case 'assistkit_sot_disable_pswd_changed_email':
                    $option_value = get_option( 'assistkit_sot_disable_pswd_changed_email', 0 );
                    break;
                case 'assistkit_sot_add_last_updated_column':
                    $option_value = get_option( 'assistkit_sot_add_last_updated_column', 0 );
                    break;
                case 'assistkit_sot_add_last_login_column':
                    $option_value = get_option( 'assistkit_sot_add_last_login_column', 0 );
                    break;
                case 'assistkit_sot_optimize_heartbeat':
                    $option_value = get_option( 'assistkit_sot_optimize_heartbeat', 0 );
                    break;
                case 'assistkit_sot_disable_random_redirects':
                    $option_value = get_option( 'assistkit_sot_disable_random_redirects', 0 );
                    break;
                case 'assistkit_sot_disable_rss_feeds':
                    $option_value = get_option( 'assistkit_sot_disable_rss_feeds', 0 );
                    break;
                case 'assistkit_sot_disable_self_pingbacks':
                    $option_value = get_option( 'assistkit_sot_disable_self_pingbacks', 0 );
                    break;
                case 'assistkit_sot_disable_woocommerce_scripts':
                    $option_value = get_option( 'assistkit_sot_disable_woocommerce_scripts', 0 );
                    break;
                case 'assistkit_sot_remove_header_bloat':
                    $option_value = get_option( 'assistkit_sot_remove_header_bloat', 0 );
                    break;
                case 'assistkit_sot_cleanup_admin_dashboard':
                    $option_value = get_option( 'assistkit_sot_cleanup_admin_dashboard', 0 );
                    break;
                case 'assistkit_sot_hide_wp_version':
                    $option_value = get_option( 'assistkit_sot_hide_wp_version', 0 );
                    break;
                case 'assistkit_sot_disable_author_archives':
                    $option_value = get_option( 'assistkit_sot_disable_author_archives', 0 );
                    break;
                case 'assistkit_sot_security_headers':
                    $option_value = get_option( 'assistkit_sot_security_headers', 0 );
                    break;
				case 'assistkit_sot_disable_xmlrpc':
                    $option_value = get_option( 'assistkit_sot_disable_xmlrpc', 0 );
                    break;
                case 'assistkit_sot_disable_user_enumeration':
                    $option_value = get_option('assistkit_sot_disable_user_enumeration', 0);
                    break;
                case 'assistkit_sot_hide_login_errors':
                    $option_value = get_option( 'assistkit_sot_hide_login_errors', 0 );
                    break;
                case 'assistkit_sot_disable_application_passwords':
                    $option_value = get_option( 'assistkit_sot_disable_application_passwords', 0 );
                    break;                    
                case 'assistkit_sot_prevent_uploads_execution':
                    $option_value = get_option( 'assistkit_sot_prevent_uploads_execution', 0 );
                    break;
                case 'assistkit_sot_disable_directory_browsing':
                    $option_value = get_option( 'assistkit_sot_disable_directory_browsing', 0 );
                    break;
                case 'assistkit_sot_protect_sensitive_files':
                    $option_value = get_option( 'assistkit_sot_protect_sensitive_files', 0 );
                    break;
                }

        } catch ( Exception $e ) {

        }
        return $option_value;
    }

    /**
     * Toggle the options on/off
     *
     * @since  1.0
     * @since  1.3.5 Added Cache Purge feature
     * @access public
     * @return boolean Returns status of update
     ********************/
    public static function toggle_option_status( $option, $value ) 
    {
        try {
            update_option( $option, $value );

           $status = 1;

        } catch ( Exception $e ) {
            $status = 0;
        }
        return $status;
    } 

}