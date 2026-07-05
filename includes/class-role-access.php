<?php
if (! defined('ABSPATH')) {
    exit;
}

class AssistKit_SOT_Role_Access
{
    private $plugin_name;
    private $version;

    const OPTION = 'assistkit_sot_role_access_rules';
    const PRIMARY_ADMINS_OPTION = 'assistkit_sot_role_access_primary_admin_user_ids';
    const BUILT_IN_ROLES = ['administrator', 'editor', 'author', 'contributor', 'subscriber'];

    public function __construct($plugin_name, $version)
    {

        $this->plugin_name = $plugin_name;
        $this->version = $version;

        add_action('admin_menu', [$this, 'register_role_access_page'], 20);
        add_action('admin_menu', [$this, 'apply_menu_restrictions'], 9999);
        add_action('admin_init', [$this, 'save_role_access_settings']);
        add_action('admin_init', [$this, 'block_direct_access'], 1);

        // Role-level cleanup options.
        add_action('wp_dashboard_setup', [$this, 'maybe_hide_dashboard_widgets'], 9999);
        add_action('admin_init', [$this, 'maybe_hide_admin_notices'], 9999);
        add_action('admin_enqueue_scripts', [$this, 'maybe_hide_admin_bar_in_admin']);
        add_filter('show_admin_bar', [$this, 'maybe_hide_admin_bar_on_frontend'], 9999);
    }

    public function register_role_access_page()
    {
        add_submenu_page(
            'assistkit-site-optimizer-toolkit',
            'Role Access - AssistKit – Site Optimizer Toolkit',
            'Role Access',
            'manage_options',
            'assistkit-sot-role-access',
            [$this, 'render_role_access_page']
        );
    }

    private function get_roles()
    {
        global $wp_roles;

        return $wp_roles->roles;
    }


    private function get_admin_users()
    {
        return get_users(
            [
                'role'    => 'administrator',
                'orderby' => 'display_name',
                'order'   => 'ASC',
                'fields'  => ['ID', 'display_name', 'user_email'],
            ]
        );
    }

    private function get_primary_admin_user_ids()
    {
        $ids = get_option(self::PRIMARY_ADMINS_OPTION, []);

        if (! is_array($ids)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map('absint', $ids))));
    }

    private function is_primary_admin_user()
    {
        $primary_admin_ids = $this->get_primary_admin_user_ids();

        if (empty($primary_admin_ids)) {
            return false;
        }

        return in_array(get_current_user_id(), $primary_admin_ids, true);
    }

    private function admin_restrictions_are_enabled()
    {
        return ! empty($this->get_primary_admin_user_ids());
    }

    private function is_built_in_role($role_key)
    {
        return in_array($role_key, self::BUILT_IN_ROLES, true);
    }

    private function role_has_assigned_users($role_key)
    {
        if (empty($role_key)) {
            return false;
        }

        $user_count = count_users();

        return ! empty($user_count['avail_roles'][$role_key]);
    }

    private function role_can_be_deleted($role_key)
    {
        $roles = $this->get_roles();

        if (empty($role_key) || ! isset($roles[$role_key])) {
            return false;
        }

        if ($this->is_built_in_role($role_key)) {
            return false;
        }

        if ($this->role_has_assigned_users($role_key)) {
            return false;
        }

        return true;
    }

    private function get_rules()
    {
        $rules = get_option(self::OPTION, []);
        return is_array($rules) ? $rules : [];
    }

    private function current_user_role()
    {
        $user = wp_get_current_user();

        if (empty($user->roles)) {
            return '';
        }

        if (in_array('administrator', $user->roles, true)) {
            return 'administrator';
        }

        return $user->roles[0];
    }

    private function get_current_role_rules()
    {
        $role = $this->current_user_role();

        if (empty($role)) {
            return [];
        }

        if ('administrator' === $role && (! $this->admin_restrictions_are_enabled() || $this->is_primary_admin_user())) {
            return [];
        }

        $rules = $this->get_rules();

        return ! empty($rules[$role]) && is_array($rules[$role]) ? $rules[$role] : [];
    }

    private function current_role_option_enabled($option_key)
    {
        $rules = $this->get_current_role_rules();

        return ! empty($rules[$option_key]);
    }

    private function role_has_capability($role_key, $capability)
    {
        $role = get_role($role_key);

        if (! $role || empty($capability)) {
            return false;
        }

        return ! empty($role->capabilities[$capability]);
    }

    private function get_available_admin_menus_for_role($role_key)
    {
        global $menu, $submenu;

        $items = [];

        if (empty($menu) || ! is_array($menu)) {
            return $items;
        }

        foreach ($menu as $menu_item) {
            if (empty($menu_item[0]) || empty($menu_item[2])) {
                continue;
            }

            $title = $this->clean_menu_title($menu_item[0]);
            $cap   = $menu_item[1] ?? '';
            $slug  = $menu_item[2];

            if (strpos($slug, 'separator') !== false) {
                continue;
            }

            $items[] = [
                'type'       => 'menu',
                'label'      => '<strong>' . esc_html($title) . '</strong>',
                'slug'       => $slug,
                'parent'     => '',
                'capability' => $cap,
                'has_access' => $this->role_has_capability($role_key, $cap),
            ];

            if (! empty($submenu[$slug]) && is_array($submenu[$slug])) {
                foreach ($submenu[$slug] as $submenu_item) {
                    if (empty($submenu_item[0]) || empty($submenu_item[2])) {
                        continue;
                    }

                    $sub_title = $this->clean_menu_title($submenu_item[0]);
                    $sub_cap   = $submenu_item[1] ?? '';
                    $sub_slug  = $submenu_item[2];

                    $items[] = [
                        'type'       => 'submenu',
                        'label'      => '<span class="wpa-role-submenu-label">' . '— ' . esc_html($sub_title) . '</span>',
                        'slug'       => $sub_slug,
                        'parent'     => $slug,
                        'capability' => $sub_cap,
                        'has_access' => $this->role_has_capability($role_key, $sub_cap),
                    ];
                }
            }
        }

        return $items;
    }

    private function get_available_post_types_for_role($role_key)
    {
        $post_types = get_post_types(
            [
                'show_ui' => true,
            ],
            'objects'
        );

        $items = [];

        foreach ($post_types as $post_type => $object) {
            if ('attachment' === $post_type) {
                continue;
            }

            $cap = $object->cap->edit_posts ?? '';

            $items[] = [
                'label'      => $object->labels->name,
                'slug'       => $post_type,
                'capability' => $cap,
                'has_access' => $this->role_has_capability($role_key, $cap),
            ];
        }

        return $items;
    }

    public function render_role_access_page()
    {
        $roles = $this->get_roles();
        $rules = $this->get_rules();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only role selection for the admin screen.
        $selected_role = isset( $_GET['role'] ) ? sanitize_key( wp_unslash( $_GET['role'] ) ) : key( $roles );

        if (! isset($roles[$selected_role])) {
            $selected_role = key($roles);
        }

        $primary_admin_ids = $this->get_primary_admin_user_ids();
        $has_primary_admin = ! empty($primary_admin_ids);

        if ('administrator' === $selected_role && ! $has_primary_admin) {
            foreach ($roles as $role_key => $role) {
                if ('administrator' !== $role_key) {
                    $selected_role = $role_key;
                    break;
                }
            }
        }

        $role_rules = $rules[$selected_role] ?? [];

        $primary_admin_user_ids = $this->get_primary_admin_user_ids();
        $admin_users            = $this->get_admin_users();

        $hide_dashboard_widgets = ! empty($role_rules['hide_dashboard_widgets']);
        $hide_admin_notices     = ! empty($role_rules['hide_admin_notices']);
        $hide_admin_bar         = ! empty($role_rules['hide_admin_bar']);

        $blocked_menus      = $role_rules['menus'] ?? [];
        $blocked_post_types = $role_rules['post_types'] ?? [];

        $menus      = $this->get_available_admin_menus_for_role($selected_role);
        $post_types = $this->get_available_post_types_for_role($selected_role);

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab selection.
        $tab = isset( $_GET['tab'] ) ? sanitize_text_field( wp_unslash( $_GET['tab'] ) ) : 'assistkit-sot-role-access';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
        $role_deleted = isset( $_GET['role_deleted'] );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
        $delete_role_error = isset( $_GET['delete_role_error'] );
?>

        <div class="wrap">
            <div class="minimalss-heading">
                <h1><?php echo  esc_html__('AssistKit – Site Optimizer Toolkit', 'assistkit-site-optimizer-toolkit') ?> <span class="minimalcss-ver"><?php echo  esc_html($this->version) ?></span></h1>
            </div>

            <div class="minimalcss-wrap">

                <div class="wpa-sot-settings-layout">
                    <?php AssistKit_SOT_Admin_Menu::assistkit_sot_render_settings_sidebar('role-access'); ?>

                    <div class="wpa-sot-main-panel wpa-sot-role-access-panel">
                        <div class="wpa-sot-panel-header">
                            <h2><?php echo esc_html__('Role Access', 'assistkit-site-optimizer-toolkit'); ?></h2>
                            <p><?php echo esc_html__('Control which admin areas, post types, and cleanup options are available to each user role.', 'assistkit-site-optimizer-toolkit'); ?></p>
                        </div>

            <?php if ( $role_deleted ) : ?>
                <div class="notice notice-success is-dismissible">
                    <p>User role deleted successfully.</p>
                </div>
            <?php endif; ?>

            <?php if ( $delete_role_error ) : ?>
                <div class="notice notice-error is-dismissible">
                    <p>Unable to delete this user role. Built-in roles and roles assigned to users cannot be deleted.</p>
                        </div>
                    <?php endif;

                    $primary_admin_ids = $this->get_primary_admin_user_ids();
                    $has_primary_admin = ! empty($primary_admin_ids);

                    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag after redirect.
                    $role_access_error = isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '';

                    if ( 'no_primary_admin' === $role_access_error ) : ?>
                        <div class="notice notice-error">
                            <p>
                                Please select at least one Primary Admin User before creating Administrator restrictions.
                            </p>
                        </div>
                    <?php endif; ?>


                    <form method="post" class="minimalcss-form">
                        <?php wp_nonce_field('assistkit_sot_save_primary_admin_users', 'assistkit_sot_primary_admin_nonce'); ?>

                        <h2>Primary Admin Users</h2>

                        <p class="description">
                            Select the administrator users who should always keep full access. Administrator role restrictions will not apply to these users.
                        </p>

                        <select name="primary_admin_user_ids[]" multiple class="wpa-role-primary-admin-select">
                            <?php foreach ($admin_users as $admin_user) : ?>
                                <option value="<?php echo esc_attr($admin_user->ID); ?>" <?php selected(in_array((int) $admin_user->ID, $primary_admin_user_ids, true)); ?>>
                                    <?php echo esc_html($admin_user->display_name . ' — ' . $admin_user->user_email); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>

                        <p class="description wpa-role-description-spaced">
                            Hold Ctrl/Command to select multiple users. <br>If no Primary Admin Users are selected, Administrator restrictions are not applied as a safety fallback.
                        </p>

                        <?php submit_button('Save Primary Admin Users', 'secondary', 'submit_primary_admin_users', false); ?>
                    </form>

                    <form method="get" class="wpa-role-select-form">

                        <h2>User Roles</h2>

                        <input type="hidden" name="page" value="assistkit-sot-role-access">

                        <select id="wpa-role-select" name="role" onchange="this.form.submit();">
                            <?php foreach ($roles as $role_key => $role) : ?>

                                <?php
                                $is_admin_role = ('administrator' === $role_key);
                                $disabled      = ($is_admin_role && ! $has_primary_admin);

                                if ($is_admin_role && $disabled) continue;
                                ?>
                                <option value="<?php echo esc_attr($role_key); ?>"
                                    <?php selected($selected_role, $role_key); ?>
                                    <?php disabled($disabled); ?>>

                                    <?php echo esc_html(translate_user_role($role['name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>

            <?php
            $selected_role_label      = isset($roles[$selected_role]['name']) ? translate_user_role($roles[$selected_role]['name']) : $selected_role;
            $selected_role_has_users  = $this->role_has_assigned_users($selected_role);
            $selected_role_is_builtin = $this->is_built_in_role($selected_role);
            $selected_role_can_delete = $this->role_can_be_deleted($selected_role);
            ?>

            <div class="wpa-role-delete-wrap">
                <form method="post" class="wpa-role-delete-form">
                    <?php wp_nonce_field('assistkit_sot_delete_user_role', 'assistkit_sot_delete_user_role_nonce'); ?>
                    <input type="hidden" name="assistkit_sot_delete_role" value="<?php echo esc_attr($selected_role); ?>">

                    <?php if ($selected_role_can_delete) : ?>
                        <?php
                        submit_button(
                            'Delete User Role',
                            'delete',
                            'submit_delete_user_role',
                            false,
                            [
                                'onclick' => "return confirm('Are you sure you want to permanently delete the " . esc_js($selected_role_label) . " user role? This cannot be undone.');",
                            ]
                        );
                        ?>
                    <?php else : ?>
                        <button type="button" class="button button-disabled" disabled>Delete User Role</button>
                        <p class="description wpa-role-description-top">
                            <?php if ($selected_role_is_builtin) : ?>
                                Built-in WordPress roles cannot be deleted.
                            <?php elseif ($selected_role_has_users) : ?>
                                This role cannot be deleted because one or more users are assigned to it.
                            <?php else : ?>
                                This role cannot be deleted.
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                </form>
            </div>

                    <?php if ('administrator' === $selected_role) : ?>
                        <div class="notice notice-warning inline">
                            <p><strong>Administrator restrictions apply to all administrators except the selected Primary Admin Users.</strong></p>
                        </div>
                    <?php endif; ?>

                    <form method="post" class="minimalcss-form">
                        <?php wp_nonce_field('assistkit_sot_save_role_access', 'assistkit_sot_role_access_nonce'); ?>

                        <input type="hidden" name="assistkit_sot_role" value="<?php echo esc_attr($selected_role); ?>">

                        <table class="striped minimalcss-table settings form-table" role="presentation" >
                            <tbody>
                                <tr>
                                    <td>
                                        <fieldset>
                                            <label>
                                                <input type="checkbox" name="hide_dashboard_widgets" value="1" <?php checked($hide_dashboard_widgets); ?>>
                                                Hide Dashboard widgets for this role
                                            </label>
                                            <br>

                                            <label>
                                                <input type="checkbox" name="hide_admin_notices" value="1" <?php checked($hide_admin_notices); ?>>
                                                Hide admin notices for this role
                                            </label>
                                            <br>

                                            <label>
                                                <input type="checkbox" name="hide_admin_bar" value="1" <?php checked($hide_admin_bar); ?>>
                                                Hide admin bar for this role
                                            </label>

                                            <p class="description">
                                                These options apply to the selected role. Administrator restrictions do not apply to selected Primary Admin Users.
                                            </p>
                                        </fieldset>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                        <h2>Block Admin Menu Items</h2>

                        <p>
                            <label>
                                <input type="checkbox" id="wpa-show-submenus">
                                Show submenu items
                            </label>
                        </p>

                        <table class="striped minimalcss-table widefat assistkit-sot-role-access-table">
                            <thead>
                                <tr>
                                    <th class="wpa-role-block-col">Block</th>
                                    <th>Menu Item</th>
                                    <th>Capability</th>
                                    <th>Role Access</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($menus as $item) : ?>
                                    <?php
                                    $value = $item['type'] . '|' . $item['parent'] . '|' . $item['slug'];
                                    ?>
                                    <tr class="wpa-menu-row <?php echo 'submenu' === $item['type'] ? 'wpa-submenu-row' : ''; ?>">
                                        <td class="wpa-role-center">
                                            <input type="checkbox"
                                                name="blocked_menus[]"
                                                value="<?php echo esc_attr($value); ?>"
                                                <?php checked(in_array($value, $blocked_menus, true)); ?>>
                                        </td>
                                        <td><?php echo wp_kses_post($item['label']); ?></td>
                                        <td><code><?php echo esc_html($item['capability']); ?></code></td>
                                        <td>
                                            <?php if (! empty($item['has_access'])) : ?>
                                                <span class="assistkit-sot-role-access-yes">Likely has access</span>
                                            <?php else : ?>
                                                <span class="assistkit-sot-role-access-no">Likely no access / plugin-controlled</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <h2 class="wpa-role-section-title">Block Post Types</h2>

                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th class="wpa-role-block-col">Block</th>
                                    <th>Post Type</th>
                                    <th>Capability</th>
                                    <th>Role Access</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($post_types as $post_type) : ?>
                                    <tr>
                                        <td class="wpa-role-center">
                                            <input type="checkbox"
                                                name="blocked_post_types[]"
                                                value="<?php echo esc_attr($post_type['slug']); ?>"
                                                <?php checked(in_array($post_type['slug'], $blocked_post_types, true)); ?>>
                                        </td>
                                        <td><?php echo esc_html($post_type['label']); ?></td>
                                        <td><code><?php echo esc_html($post_type['capability']); ?></code></td>
                                        <td>
                                            <?php if (! empty($post_type['has_access'])) : ?>
                                                <span class="assistkit-sot-role-access-yes">Likely has access</span>
                                            <?php else : ?>
                                                <span class="assistkit-sot-role-access-no">Likely no access / plugin-controlled</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>

                        <?php submit_button('Save Role Access Rules'); ?>
                    </form>
                    </div>
                </div>
            </div>
        </div>
    <?php
    }

    public function save_role_access_settings()
    {
        if (isset($_POST['assistkit_sot_delete_user_role_nonce'])) {
            $this->delete_user_role();
            return;
        }

        if (isset($_POST['assistkit_sot_primary_admin_nonce'])) {
            if (
                wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['assistkit_sot_primary_admin_nonce'])), 'assistkit_sot_save_primary_admin_users')
                && current_user_can('manage_options')
                && (! $this->admin_restrictions_are_enabled() || $this->is_primary_admin_user())
            ) {
                $primary_admin_user_ids = isset($_POST['primary_admin_user_ids'])
                    ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['primary_admin_user_ids'])))))
                    : [];

                update_option(self::PRIMARY_ADMINS_OPTION, $primary_admin_user_ids);

                wp_safe_redirect(
                    add_query_arg(
                        [
                            'page'    => 'assistkit-sot-role-access',
                            'updated' => 'true',
                        ],
                        admin_url('admin.php')
                    )
                );
                exit;
            }

            wp_die(esc_html__('You do not have permission to update Primary Admin Users.', 'assistkit-site-optimizer-toolkit'));
        }

        if (! isset($_POST['assistkit_sot_role_access_nonce'])) {
            return;
        }

        if (! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['assistkit_sot_role_access_nonce'])), 'assistkit_sot_save_role_access')) {
            return;
        }

        if (! current_user_can('manage_options')) {
            return;
        }

        $role = isset($_POST['assistkit_sot_role']) ? sanitize_key(wp_unslash($_POST['assistkit_sot_role'])) : '';

        if ('administrator' === $role && empty($this->get_primary_admin_user_ids())) {

            wp_safe_redirect(
                add_query_arg(
                    [
                        'page'  => 'assistkit-sot-role-access',
                        'role'  => $role,
                        'error' => 'no_primary_admin',
                    ],
                    admin_url('admin.php')
                )
            );

            exit;
        }

        if (empty($role)) {
            return;
        }

        $rules = $this->get_rules();

        $rules[$role] = [
            'hide_dashboard_widgets' => ! empty($_POST['hide_dashboard_widgets']) ? 1 : 0,
            'hide_admin_notices'     => ! empty($_POST['hide_admin_notices']) ? 1 : 0,
            'hide_admin_bar'         => ! empty($_POST['hide_admin_bar']) ? 1 : 0,
            'menus'                  => isset($_POST['blocked_menus'])
                ? array_map('sanitize_text_field', wp_unslash($_POST['blocked_menus']))
                : [],
            'post_types'             => isset($_POST['blocked_post_types'])
                ? array_map('sanitize_key', wp_unslash($_POST['blocked_post_types']))
                : [],
        ];

        update_option(self::OPTION, $rules);

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'    => 'assistkit-sot-role-access',
                    'role'    => $role,
                    'updated' => 'true',
                ],
                admin_url('admin.php')
            )
        );
        exit;
    }

    private function delete_user_role()
    {
        if ( ! isset( $_POST['assistkit_sot_delete_user_role_nonce'] ) ) {
            return;
        }

        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['assistkit_sot_delete_user_role_nonce'] ) ), 'assistkit_sot_delete_user_role' ) ) {
            return;
        }

        if (! current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to delete user roles.', 'assistkit-site-optimizer-toolkit'));
        }

        $role_to_delete = isset($_POST['assistkit_sot_delete_role']) ? sanitize_key(wp_unslash($_POST['assistkit_sot_delete_role'])) : '';

        if (! $this->role_can_be_deleted($role_to_delete)) {
            wp_safe_redirect(
                add_query_arg(
                    [
                        'page'              => 'assistkit-sot-role-access',
                        'role'              => $role_to_delete,
                        'delete_role_error' => 'true',
                    ],
                    admin_url('admin.php')
                )
            );
            exit;
        }

        remove_role($role_to_delete);

        $rules = $this->get_rules();

        if (isset($rules[$role_to_delete])) {
            unset($rules[$role_to_delete]);
            update_option(self::OPTION, $rules);
        }

        wp_safe_redirect(
            add_query_arg(
                [
                    'page'         => 'assistkit-sot-role-access',
                    'role_deleted' => 'true',
                ],
                admin_url('admin.php')
            )
        );
        exit;
    }

    public function apply_menu_restrictions()
    {
        $role = $this->current_user_role();

        if (empty($role)) {
            return;
        }
        if (
            'administrator' === $role
            && (
                empty($this->get_primary_admin_user_ids())
                || ! $this->admin_restrictions_are_enabled()
                || $this->is_primary_admin_user()
            )
        ) {
            return;
        }

        $rules = $this->get_rules();

        if (empty($rules[$role])) {
            return;
        }

        foreach ($rules[$role]['menus'] ?? [] as $blocked) {
            $parts = explode('|', $blocked);

            $type   = $parts[0] ?? '';
            $parent = $parts[1] ?? '';
            $slug   = $parts[2] ?? '';

            if ('menu' === $type && ! empty($slug)) {
                remove_menu_page($slug);
            }

            if ('submenu' === $type && ! empty($parent) && ! empty($slug)) {
                remove_submenu_page($parent, $slug);
            }
        }

        foreach ($rules[$role]['post_types'] ?? [] as $post_type) {
            if ('post' === $post_type) {
                remove_menu_page('edit.php');
            } else {
                remove_menu_page('edit.php?post_type=' . $post_type);
            }
        }
    }

    public function block_direct_access()
    {
        $role = $this->current_user_role();

        if (empty($role)) {
            return;
        }

        if (
            'administrator' === $role
            && (
                empty($this->get_primary_admin_user_ids())
                || ! $this->admin_restrictions_are_enabled()
                || $this->is_primary_admin_user()
            )
        ) {
            return;
        }

        $rules = $this->get_rules();

        if (empty($rules[$role])) {
            return;
        }

        global $pagenow;

        $current_post_type = '';

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only detection of the current admin screen.
        if ( isset( $_GET['post_type'] ) ) {
            $current_post_type = sanitize_key( wp_unslash( $_GET['post_type'] ) );
        } elseif ( in_array( $pagenow, ['post.php', 'post-new.php'], true ) && isset( $_GET['post'] ) ) {
            $current_post_type = get_post_type( absint( wp_unslash( $_GET['post'] ) ) );
        } elseif ( in_array( $pagenow, ['edit.php', 'post-new.php'], true ) ) {
            $current_post_type = 'post';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if (
            ! empty($current_post_type)
            && in_array($current_post_type, $rules[$role]['post_types'] ?? [], true)
        ) {
            wp_die(esc_html__('You do not have permission to access this section.', 'assistkit-site-optimizer-toolkit'));
        }

        $current_slug = $pagenow;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only detection of the current admin screen.
        if ( 'admin.php' === $pagenow && isset( $_GET['page'] ) ) {
            $current_slug = sanitize_key( wp_unslash( $_GET['page'] ) );
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        foreach ($rules[$role]['menus'] ?? [] as $blocked) {
            $parts = explode('|', $blocked);
            $slug  = $parts[2] ?? '';

            if ($slug && $current_slug === $slug) {
                wp_die(esc_html__('You do not have permission to access this section.', 'assistkit-site-optimizer-toolkit'));
            }
        }
    }

    public function maybe_hide_dashboard_widgets()
    {
        $role = $this->current_user_role();

        if (empty($role)) {
            return [];
        }
        if (
            'administrator' === $role
            && (
                empty($this->get_primary_admin_user_ids())
                || ! $this->admin_restrictions_are_enabled()
                || $this->is_primary_admin_user()
            )
        ) {
            return;
        }

        if (! $this->current_role_option_enabled('hide_dashboard_widgets')) {
            return;
        }

        global $wp_meta_boxes;

        if (isset($wp_meta_boxes['dashboard'])) {
            $wp_meta_boxes['dashboard'] = [];
        }
    }

    public function maybe_hide_admin_notices()
    {

        $role = $this->current_user_role();

        if (empty($role)) {
            return [];
        }
        if (
            'administrator' === $role
            && (
                empty($this->get_primary_admin_user_ids())
                || ! $this->admin_restrictions_are_enabled()
                || $this->is_primary_admin_user()
            )
        ) {
            return;
        }

        if (! $this->current_role_option_enabled('hide_admin_notices')) {
            return;
        }

        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
        remove_all_actions('user_admin_notices');
        remove_all_actions('network_admin_notices');
    }

    public function maybe_hide_admin_bar_on_frontend($show)
    {
        if ($this->current_role_option_enabled('hide_admin_bar')) {
            return false;
        }

        return $show;
    }

    public function maybe_hide_admin_bar_in_admin()
    {
        $role = $this->current_user_role();

        if ( empty( $role ) ) {
            return;
        }

        if (
            'administrator' === $role
            && (
                empty( $this->get_primary_admin_user_ids() )
                || ! $this->admin_restrictions_are_enabled()
                || $this->is_primary_admin_user()
            )
        ) {
            return;
        }

        if ( ! $this->current_role_option_enabled( 'hide_admin_bar' ) ) {
            return;
        }

        wp_enqueue_style(
            'assistkit-site-optimizer-toolkit-admin-bar-hidden',
            plugin_dir_url( dirname( __FILE__ ) ) . 'admin/assets/css/wpa-optimizer-admin-bar-hidden.css',
            array(),
            $this->version,
            'all'
        );
    }

    private function clean_menu_title($title)
    {

        $title = preg_replace('/<span[^>]*class=["\'][^"\']*screen-reader-text[^"\']*["\'][^>]*>.*?<\/span>/is', '', $title);

        $title = preg_replace('/<span[^>]*class=["\'][^"\']*(update-plugins|awaiting-mod|count-[0-9]+|plugin-count|theme-count)[^"\']*["\'][^>]*>.*?<\/span>/is', '', $title);

        $title = wp_strip_all_tags($title);
        $title = html_entity_decode($title, ENT_QUOTES, get_bloginfo('charset'));
        $title = preg_replace('/\s+/', ' ', $title);

        return trim($title);
    }
}
