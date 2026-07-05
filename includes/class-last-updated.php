<?php
defined('ABSPATH') || exit;

class AssistKit_SOT_Last_Updated
{

    private $plugin_name;
    private $version;

    public function __construct($plugin_name, $version)
    {
        $this->plugin_name = $plugin_name;
        $this->version     = $version;

        if (get_option('assistkit_sot_add_last_updated_column', 0)) {
            add_filter('manage_edit-post_columns', [$this, 'add_last_updated_column']);
            add_filter('manage_edit-page_columns', [$this, 'add_last_updated_column']);

            add_action('admin_init', [$this, 'register_custom_post_type_columns']);

            add_action('manage_posts_custom_column', [$this, 'show_last_updated_column'], 10, 2);
            add_action('manage_pages_custom_column', [$this, 'show_last_updated_column'], 10, 2);

            add_filter('manage_edit-post_sortable_columns', [$this, 'make_last_updated_column_sortable']);
            add_filter('manage_edit-page_sortable_columns', [$this, 'make_last_updated_column_sortable']);

            add_action('pre_get_posts', [$this, 'sort_by_last_updated_column']);
        }
    }

    public function register_custom_post_type_columns()
    {
        $post_types = get_post_types(['_builtin' => false], 'names');

        foreach ($post_types as $post_type) {
            add_filter("manage_edit-{$post_type}_columns", [$this, 'add_last_updated_column']);
            add_filter("manage_edit-{$post_type}_sortable_columns", [$this, 'make_last_updated_column_sortable']);
        }
    }

    public function add_last_updated_column($columns)
    {
        $columns['last_updated'] = esc_html__('Last Updated', 'assistkit-site-optimizer-toolkit');

        return $columns;
    }

    public function show_last_updated_column($column_name, $post_id)
    {
        if ('last_updated' !== $column_name) {
            return;
        }

        $modified_date  = get_the_modified_date('Y/m/d \a\t h:i A', $post_id);
        $last_editor_id = get_post_meta($post_id, '_edit_last', true);
        $user_string    = '';

        if ($last_editor_id) {
            $user_info = get_userdata($last_editor_id);

            if ($user_info) {
                $user_string = sprintf(
                    /* translators: %s: user display name */
                    __('By %s', 'assistkit-site-optimizer-toolkit'),
                    $user_info->display_name
                );
            }
        }

        echo esc_html($modified_date);

        if ($user_string) {
            echo '<br />' . esc_html($user_string);
        }
    }

    public function make_last_updated_column_sortable($sortable_columns)
    {
        $sortable_columns['last_updated'] = 'modified';

        return $sortable_columns;
    }

    public function sort_by_last_updated_column($query)
    {
        if (! is_admin() || ! $query->is_main_query()) {
            return;
        }

        if ('modified' === $query->get('orderby')) {
            $query->set('orderby', 'modified');
        }
    }
}
