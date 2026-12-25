<?php
defined('ABSPATH') || exit;
/**
 * The core plugin class.
 *
 * This is used to define internationalization, admin-specific hooks, and
 * public-facing site hooks.
 *
 * Also maintains the unique identifier of this plugin as well as the current
 * version of the plugin.
 *
 */

class AssistKit_SOT
{
    protected $loader;
    protected $plugin_name;
    protected $version;
    protected $plugin_path;

    public function __construct()
    {
        $this->version      = ASSISTKIT_SOT_VERSION;
        $this->plugin_name  = 'assistkit-site-optimizer-toolkit';

        $this->load_dependencies();
        // Register immediately, including on frontend, REST, cron, and CLI requests.
        new AssistKit_SOT_User_Privilege_Alerts();
        AssistKit_SOT_Activator::migrate_legacy_options();
        $this->set_locale();
        $this->define_admin_hooks();
        $this->define_role_access_hooks();
        $this->define_admin_menu_hooks();
        $this->define_admin_custom_columns_hooks();
        $this->define_admin_ajax_hooks();
        $this->define_public_hooks();
    }

    /**
     * Load the required dependencies for this plugin.
     *
     ********************/
    private function load_dependencies()
    {
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-activator.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-loader.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-user-privilege-alerts.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-i18n.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'admin/class-admin.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'admin/class-admin-menu.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'public/class-public.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-utils.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-ajax.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-autoload-options.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-database-optimizer.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-database-table-optimizer.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-database-growth.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-update-diagnostics.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-scheduled-task-health.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-diagnostics.php';
        require_once plugin_dir_path( dirname(__FILE__) ) . 'includes/class-last-updated.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-last-login.php';
        require_once plugin_dir_path(dirname(__FILE__)) . 'includes/class-role-access.php';
        
        $this->loader = new AssistKit_SOT_Loader();
        
    }

    /**
     * Define the locale for this plugin for internationalization.
     *
     * @since  1.0
     * @access private
     ********************/
    private function set_locale()
    {
        $plugin_i18n = new AssistKit_SOT_i18n();
        $this->loader->add_action( 'plugins_loaded', $plugin_i18n, 'load_plugin_textdomain' );
    }

    /**
     * Register all of the hooks related to the admin area functionality of the plugin.
     *
     * @since  1.0
     * @since  1.3.7 Added Screen Options
     * @access private
     ********************/
    private function define_admin_hooks()
    {
        $plugin_admin = new AssistKit_SOT_Admin( $this->get_plugin_name(), $this->get_version() );

        $this->loader->add_action( 'admin_enqueue_scripts', $plugin_admin, 'assistkit_sot_enqueue_scripts' );
        $this->loader->add_action( 'admin_init', $plugin_admin, 'assistkit_sot_register_options' );
        $this->loader->add_filter( 'plugin_action_links_' . ASSISTKIT_SOT_PLUGIN_BASE, $plugin_admin, 'assistkit_sot_add_settings_link' );
        $this->loader->add_action( 'admin_footer', $plugin_admin, 'assistkit_sot_feedback_form' );
        $this->loader->add_action( 'init', $plugin_admin, 'assistkit_sot_set_feature_options' );
        $this->loader->add_action( 'plugins_loaded', $plugin_admin, 'assistkit_sot_set_standard_defines' );
        $this->loader->add_action( 'init', 'AssistKit_SOT_Scheduled_Task_Health', 'maybe_schedule' );
        $this->loader->add_action( AssistKit_SOT_Scheduled_Task_Health::CRON_HOOK, 'AssistKit_SOT_Scheduled_Task_Health', 'run_scheduled_scan' );
        // Share the existing daily observation, independently of destructive cleanup settings.
        $this->loader->add_action( AssistKit_SOT_Scheduled_Task_Health::CRON_HOOK, 'AssistKit_SOT_Database_Growth', 'observe', 15, 0 );
        $this->loader->add_action( 'automatic_updates_complete', 'AssistKit_SOT_Update_Diagnostics', 'record_results' );
    }

    private function define_role_access_hooks()
    {
        $plugin_role_access = new AssistKit_SOT_Role_Access($this->get_plugin_name(), $this->get_version());
    }

    /**
     * Register all of the hooks related to the Admin Menus.
     *
     * @since  1.6.6
     * @access private
     ********************/
    private function define_admin_menu_hooks()
    {
        $plugin_admin_menu = new AssistKit_SOT_Admin_Menu( $this->get_plugin_name(), $this->get_version() );
        $this->loader->add_action( 'admin_menu', $plugin_admin_menu, 'assistkit_sot_admin_menus' );
        $this->loader->add_action( 'admin_menu', $plugin_admin_menu, 'assistkit_sot_remove_admin_submenus', 999 );
    }

    private function define_admin_custom_columns_hooks()
    {
        $plugin_column = new AssistKit_SOT_Last_Updated($this->get_plugin_name(), $this->get_version());
        $plugin_column = new AssistKit_SOT_Last_Login($this->get_plugin_name(), $this->get_version());
    }
    /**
     * Register all of the hooks related to the Ajax related calls.
     *
     * @since  1.6.6
     * @access private
     ********************/
    private function define_admin_ajax_hooks()
    {
        $plugin_ajax_calls = new AssistKit_SOT_Ajax( $this->get_plugin_name(), $this->get_version() );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_checkbox_toggle', $plugin_ajax_calls, 'assistkit_sot_checkbox_toggle' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_update_admin_email', $plugin_ajax_calls, 'assistkit_sot_update_admin_email' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_save_maintenance_mode', $plugin_ajax_calls, 'assistkit_sot_save_maintenance_mode' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_run_database_optimization_now', $plugin_ajax_calls, 'assistkit_sot_run_database_optimization_now' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_save_database_cleanup_item', $plugin_ajax_calls, 'assistkit_sot_save_database_cleanup_item' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_load_autoload_manager', $plugin_ajax_calls, 'assistkit_sot_load_autoload_manager' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_load_database_table_manager', $plugin_ajax_calls, 'assistkit_sot_load_database_table_manager' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_load_database_growth', $plugin_ajax_calls, 'assistkit_sot_load_database_growth' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_convert_database_table', $plugin_ajax_calls, 'assistkit_sot_convert_database_table' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_optimize_database_table', $plugin_ajax_calls, 'assistkit_sot_optimize_database_table' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_set_option_autoload', $plugin_ajax_calls, 'assistkit_sot_set_option_autoload' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_get_auto_update_items', $plugin_ajax_calls, 'assistkit_sot_get_auto_update_items' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_disable_auto_updates', $plugin_ajax_calls, 'assistkit_sot_disable_auto_updates' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_run_diagnostics', $plugin_ajax_calls, 'assistkit_sot_run_diagnostics' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_load_scheduled_task_health', $plugin_ajax_calls, 'assistkit_sot_load_scheduled_task_health' );
        $this->loader->add_action( 'wp_ajax_assistkit_sot_scheduled_task_action', $plugin_ajax_calls, 'assistkit_sot_scheduled_task_action' );
    }

    /**
     * Register all of the hooks related to the public-facing functionality of the plugin.
     *
     * @since  1.0
     * @since  1.3.4 Added call to disable certain WordPress defaults
     * @since  1.4.2 Added call to disable Jquery Migrate
     * @access private
     ********************/
    private function define_public_hooks()
    {
        $plugin_public = new AssistKit_SOT_Public( $this->get_plugin_name(), $this->get_version() );

        $this->loader->add_action( 'wp_enqueue_scripts', $plugin_public, 'assistkit_sot_enqueue_public_scripts' );
        $this->loader->add_action( 'init', $plugin_public, 'assistkit_sot_disable_wordpress_defaults' );
        $this->loader->add_action( 'wp_default_scripts', $plugin_public, 'assistkit_sot_disable_jquery_migrate' );

        if ( function_exists( 'wp_is_random_content_redirect_enabled' ) ) {
            $this->loader->add_filter( 'wp_enable_random_content_redirect', 'AssistKit_SOT_Public', 'assistkit_sot_random_redirects' );
            $this->loader->add_action( 'add_option_assistkit_sot_disable_random_redirects', 'AssistKit_SOT_Public', 'assistkit_sot_refresh_random_rules', 10, 2 );
            $this->loader->add_action( 'update_option_assistkit_sot_disable_random_redirects', 'AssistKit_SOT_Public', 'assistkit_sot_refresh_random_rules', 10, 2 );
        }
    }


    public function run()
    {
        $this->loader->run();
    }

    public function get_plugin_name()
    {
        return $this->plugin_name;
    }

    public function get_loader()
    {
        return $this->loader;
    }

    public function get_version()
    {
        return $this->version;
    }
}
