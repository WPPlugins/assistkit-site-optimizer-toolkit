<?php
defined('ABSPATH') || exit;

class AssistKit_SOT_Last_Login
{

    private $plugin_name;
    private $version;

    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;

        if (get_option('assistkit_sot_add_last_login_column', 0)) {
            add_action('wp_login', [$this, 'track_regular_login'], 10, 2);
            add_action('rest_authentication_errors', [$this, 'track_rest_login']);
            add_action('wp_authenticate_user', [$this, 'track_authenticated_user'], 10, 1);

            add_filter('manage_users_columns', [$this, 'add_last_login_column']);
            add_filter('manage_users_custom_column', [$this, 'show_last_login_column'], 10, 3);
            add_filter('manage_users_sortable_columns', [$this, 'make_last_login_column_sortable']);
            add_action('pre_get_users', [$this, 'sort_users_by_last_login']);
        }
    }

    public function track_regular_login($user_login, $user)
    {
        if ($user instanceof WP_User) {
            $this->track_last_login($user->ID);
        }
    }

    public function track_rest_login($result)
    {
        if (is_user_logged_in()) {
            $this->track_last_login(get_current_user_id());
        }

        return $result;
    }

    public function track_authenticated_user($user)
    {
        if (! is_wp_error($user) && $user instanceof WP_User) {
            $this->track_last_login($user->ID);
        }

        return $user;
    }

    private function track_last_login($user_id)
    {
        if ($user_id) {
            update_user_meta($user_id, 'last_login', current_time('mysql'));
        }
    }

    public function add_last_login_column($columns)
    {
        $columns['last_login'] = esc_html__('Last Login', 'assistkit-site-optimizer-toolkit');

        return $columns;
    }

    public function show_last_login_column($value, $column_name, $user_id)
    {
        if ('last_login' !== $column_name) {
            return $value;
        }

        $last_login = get_user_meta($user_id, 'last_login', true);

        if (! $last_login) {
            return '&mdash;';
        }

        return esc_html(date_i18n('Y-m-d H:i:s', strtotime($last_login)));
    }

    public function make_last_login_column_sortable($columns)
    {
        $columns['last_login'] = 'last_login';

        return $columns;
    }

    public function sort_users_by_last_login($query)
    {
        if (! is_admin()) {
            return;
        }

        if ('last_login' === $query->get('orderby')) {
            $query->set('meta_key', 'last_login');
            $query->set('orderby', 'meta_value');
        }
    }
}
