<?php
defined('ABSPATH') || exit;
/**
 *
 * This class defines functions to related to Admin Menu setup
 *
 */
class AssistKit_SOT_Admin_Menu
{
	private $plugin_name;
    private $version;
	
    public function __construct( $plugin_name, $version )
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

    public static $menu_slug = 'assistkit-site-optimizer-toolkit';

    /**
     * Add the Admin menus
     *
     * @since  1.0
     * @access public
     *********************/
    public function assistkit_sot_admin_menus()
    {
        add_menu_page(
            esc_html__('Settings - AssistKit – Site Optimizer Toolkit', 'assistkit-site-optimizer-toolkit' ),
            esc_html__('AssistKit – Site Optimizer Toolkit', 'assistkit-site-optimizer-toolkit' ),
            'manage_options',
            self::$menu_slug,
            [ $this, 'assistkit_sot_admin_plugin_page' ],
            'dashicons-fullscreen-exit-alt'
        );
    }

    /**
     * Keep AssistKit as a single top-level menu item. The Role Access screen
     * remains registered and reachable from the dashboard/sidebar.
     *
     * @return void
     */
    public function assistkit_sot_remove_admin_submenus()
    {
        remove_submenu_page(self::$menu_slug, self::$menu_slug);
    }

        /**
     * Partial code for Main page
     *
     * @since  1.0
     * @access public
     ********************/
    public function assistkit_sot_admin_plugin_page()
    {
        if (! current_user_can('manage_options')) {
            wp_die(
                esc_html__('You do not have permission to access this page.', 'assistkit-site-optimizer-toolkit'),
                esc_html__('Access denied', 'assistkit-site-optimizer-toolkit'),
                array('response' => 403)
            );
        }

        require_once plugin_dir_path(__FILE__) . 'partials/main.php';
    }


  

    /**
     * Render the vertical settings section sidebar.
     *
     * @param string $active Active section slug.
     * @return void
     */
    public static function assistkit_sot_render_settings_sidebar($active = 'system')
    {
        $sections = array(
            'home'          => array(
                'label' => esc_html__('Dashboard', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit'),
            ),
            'diagnostics'   => array(
                'label' => esc_html__('Diagnostics', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-diagnostics'),
            ),
            'system'        => array(
                'label' => esc_html__('System', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-system'),
            ),
            'cron'          => array(
                'label' => esc_html__('CRON', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-cron'),
            ),
            'database'      => array(
                'label' => esc_html__('Database', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-database'),
            ),
            'notifications' => array(
                'label' => esc_html__('Notifications', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-notifications'),
            ),
            'design'        => array(
                'label' => esc_html__('Design', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-design'),
            ),
            'security'      => array(
                'label' => esc_html__('Security', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-security'),
            ),
            'performance'   => array(
                'label' => esc_html__('Performance', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-performance'),
            ),
            'role-access'   => array(
                'label' => esc_html__('User Access', 'assistkit-site-optimizer-toolkit'),
                'url'   => admin_url('admin.php?page=assistkit-sot-role-access'),
            ),
        );
        ?>
        <nav class="wpa-sot-sidebar" aria-label="<?php echo esc_attr__('Site Optimizer sections', 'assistkit-site-optimizer-toolkit'); ?>">
            <div class="wpa-sot-sidebar-brand">
                <span class="wpa-sot-sidebar-brand-icon dashicons dashicons-admin-tools" aria-hidden="true"></span>
                <span class="wpa-sot-sidebar-brand-copy">
                    <strong><?php echo esc_html__('AssistKit', 'assistkit-site-optimizer-toolkit'); ?></strong>
                    <span><?php echo esc_html__('Site Optimizer Toolkit', 'assistkit-site-optimizer-toolkit'); ?></span>
                </span>
                <span class="wpa-sot-sidebar-version">v<?php echo esc_html(defined('ASSISTKIT_SOT_VERSION') ? ASSISTKIT_SOT_VERSION : ''); ?></span>
            </div>
            <?php foreach ($sections as $section_id => $section) : ?>
                <?php
                $is_active  = ($active === $section_id);
                $link_class = 'wpa-sot-sidebar-link' . ($is_active ? ' is-active' : '');
                $attrs      = '';

                if ('role-access' !== $section_id) {
                    $attrs = ' data-wpa-sot-section-target="' . esc_attr($section_id) . '"';
                }
                ?>
                <a class="<?php echo esc_attr($link_class); ?>" href="<?php echo esc_url($section['url']); ?>"<?php echo $attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string is escaped above. ?>>
                    <?php echo esc_html($section['label']); ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <?php
    }

    /**
     * Create the Main page Tabs ( Page, Post, Settings, etc )
     *
     * @since  1.0
     * @since 1.2.3 Removed Settings tab from the main page
     * @access public
     * @return string Returns html to display tabs on page
     *********************/
    public function assistkit_sot_admin_page_tabs( $current = 'assistkit-site-optimizer-toolkit' )
    {
        $tabs = array(
            'assistkit-site-optimizer-toolkit' => esc_html__( 'Settings', 'assistkit-site-optimizer-toolkit' ),
            'assistkit-sot-role-access'       => esc_html__('User Access', 'assistkit-site-optimizer-toolkit'),
        );

        $html = '<h2 class="nav-tab-wrapper">';
        foreach ( $tabs as $tab => $name ) {
            $class = ( $tab == $current ) ? 'nav-tab-active' : '';
            $html .= '<a class="minimalcss-tab nav-tab ' . esc_attr( $class ) . '" href="?page=' . esc_attr( $tab ) . '">' . esc_html( $name ) . '</a>';
        }

        $html .= '</h2>';
        echo wp_kses( $html, AssistKit_SOT_Utils::$allowed_html );
    }
      
}
