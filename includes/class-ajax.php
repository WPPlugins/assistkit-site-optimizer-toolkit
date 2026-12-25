<?php
defined('ABSPATH') || exit;
/**
 *
 * This class defines Ajax related functions.
 *
 * @since      1.0.0
 * @package    AssistKit_SOT
 * @subpackage AssistKit_SOT/includes
 * @author     WP Assist <info@wpassist.ca>
 */
class AssistKit_SOT_Ajax
{
    /**
     * Ajax request for checkbox toggle
     *
     * @since  1.0
     * @access public
     ********************/
    public function assistkit_sot_checkbox_toggle()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $option         = isset( $_POST['option'] ) ? sanitize_key( wp_unslash( $_POST['option'] ) ) : '';
        $allowed_options = array_merge(
            array_keys( AssistKit_SOT_Utils::assistkit_sot_get_current_options() ),
            array(
                'assistkit_sot_include_external_scripts',
                'assistkit_sot_login_logo_image_id',
            )
        );

        if ( ! in_array( $option, $allowed_options, true ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid setting requested.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $input_value = filter_input( INPUT_POST, 'value', FILTER_UNSAFE_RAW );
        $raw_value   = is_string( $input_value ) ? sanitize_textarea_field( $input_value ) : '';

        if ( 'assistkit_sot_include_external_scripts' === $option ) {
            $input = '' !== $raw_value ? sanitize_textarea_field( $raw_value ) : '';
            $value = '' !== $input ? AssistKit_SOT_Utils::convert_list_to_array( $input ) : null;
        } elseif ( 'assistkit_sot_login_logo_image_id' === $option ) {
            $value = absint( $raw_value );
        } else {
            $value = '' !== $raw_value ? $raw_value : null;
        }

        if ( 'assistkit_sot_disable_random_redirects' === $option && ( ! function_exists( 'wp_is_random_content_redirect_enabled' ) || ! in_array( $raw_value, array( '0', '1' ), true ) ) ) {
            wp_send_json( array( 'status' => 'error', 'message' => __( 'This setting requires WordPress 7.2 or later and a valid selection.', 'assistkit-site-optimizer-toolkit' ) ) );
        }

        $status = AssistKit_SOT_Utils::toggle_option_status( $option, $value );
        if ( 'assistkit_sot_disable_random_redirects' === $option ) {
            $status = (int) $value === (int) get_option( $option, 0 );
        }

        if ( $status ) {
            $file_rules_updated = true;

            if ( class_exists( 'AssistKit_SOT_Admin' ) ) {
                $admin = new AssistKit_SOT_Admin( 'assistkit-site-optimizer-toolkit', ASSISTKIT_SOT_VERSION );

                if ( 'assistkit_sot_schedule_db' === $option ) {
                    $admin->assistkit_sot_maybe_schedule_database_optimization();
                }

                if ( in_array( $option, array( 'assistkit_sot_prevent_uploads_execution', 'assistkit_sot_disable_directory_browsing', 'assistkit_sot_protect_sensitive_files' ), true ) ) {
                    $file_rules_updated = $admin->assistkit_sot_manage_htaccess_security_rules();
                }
            }

            if ( ! $file_rules_updated ) {
                wp_send_json(
                    array(
                        'status'  => 'error',
                        'message' => esc_html__( 'Setting saved, but the .htaccess rules could not be updated. Please check file permissions.', 'assistkit-site-optimizer-toolkit' ),
                    )
                );
            }

            $response = array(
                'status'  => 'success',
                'message' => esc_html__( 'Setting updated successfully', 'assistkit-site-optimizer-toolkit' ),
            );

            if ( 'assistkit_sot_schedule_db' === $option && class_exists( 'AssistKit_SOT_Database_Optimizer' ) ) {
                $response['next_run'] = AssistKit_SOT_Database_Optimizer::format_next_run(
                    wp_next_scheduled( 'assistkit_sot_database_optimization_event' )
                );
            }

            wp_send_json( $response );
        }

        wp_send_json(
            array(
                'status'  => 'error',
                'message' => esc_html__( 'Please refresh the page and try again', 'assistkit-site-optimizer-toolkit' ),
            )
        );
    }

    /**
     * Update the WordPress Administration Email Address without the standard confirmation step.
     *
     * @return void
     */
    public function assistkit_sot_update_admin_email()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $new_email     = isset( $_POST['admin_email'] ) ? sanitize_email( wp_unslash( $_POST['admin_email'] ) ) : '';
        $confirm_email = isset( $_POST['admin_email_confirm'] ) ? sanitize_email( wp_unslash( $_POST['admin_email_confirm'] ) ) : '';

        if ( ! $new_email || ! is_email( $new_email ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Please enter a valid administration email address.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( $new_email !== $confirm_email ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The email addresses do not match.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $old_email = get_option( 'admin_email', '' );

        if ( $old_email === $new_email ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The new administration email address is the same as the current address.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        add_filter( 'send_site_admin_email_change_email', '__return_false' );
        update_option( 'admin_email', $new_email );
        remove_filter( 'send_site_admin_email_change_email', '__return_false' );
        delete_option( 'new_admin_email' );

        $site_name = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );
        $subject   = sprintf(
            /* translators: %s: site name. */
            __( '[%s] Administration Email Address Changed', 'assistkit-site-optimizer-toolkit' ),
            $site_name
        );
        $body      = sprintf(
            /* translators: 1: site name, 2: old email address, 3: new email address. */
            __( 'The WordPress Administration Email Address for %1$s was changed from %2$s to %3$s by a site administrator using AssistKit.', 'assistkit-site-optimizer-toolkit' ),
            $site_name,
            $old_email,
            $new_email
        );

        if ( $old_email && is_email( $old_email ) ) {
            wp_mail( $old_email, $subject, $body );
        }

        if ( is_email( $new_email ) && $new_email !== $old_email ) {
            wp_mail( $new_email, $subject, $body );
        }

        wp_send_json(
            array(
                'status'        => 'success',
                'message'       => esc_html__( 'Administration email updated successfully.', 'assistkit-site-optimizer-toolkit' ),
                'current_email' => $new_email,
            )
        );
    }

    /**
     * Save Maintenance Mode settings.
     *
     * @return void
     */
    public function assistkit_sot_save_maintenance_mode()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $enabled          = isset( $_POST['enabled'] ) ? absint( $_POST['enabled'] ) : 0;
        $headline         = isset( $_POST['headline'] ) ? sanitize_text_field( wp_unslash( $_POST['headline'] ) ) : '';
        $message          = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
        $background_color = isset( $_POST['background_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['background_color'] ) ) : '';
        $text_color       = isset( $_POST['text_color'] ) ? sanitize_hex_color( wp_unslash( $_POST['text_color'] ) ) : '';

        if ( '' === $headline ) {
            $headline = esc_html__( 'Website Under Maintenance', 'assistkit-site-optimizer-toolkit' );
        }

        if ( '' === $message ) {
            $message = esc_html__( 'We are currently performing scheduled maintenance. Please check back soon.', 'assistkit-site-optimizer-toolkit' );
        }

        if ( ! $background_color ) {
            $background_color = '#f6f7f7';
        }

        if ( ! $text_color ) {
            $text_color = '#1d2327';
        }

        update_option( 'assistkit_sot_maintenance_mode', $enabled ? 1 : 0 );
        update_option( 'assistkit_sot_maintenance_headline', $headline );
        update_option( 'assistkit_sot_maintenance_message', $message );
        update_option( 'assistkit_sot_maintenance_background_color', $background_color );
        update_option( 'assistkit_sot_maintenance_text_color', $text_color );

        wp_send_json(
            array(
                'status'  => 'success',
                'message' => esc_html__( 'Maintenance Mode settings saved.', 'assistkit-site-optimizer-toolkit' ),
                'enabled' => $enabled ? 1 : 0,
            )
        );
    }

    /**
     * Save an individual database cleanup selection.
     *
     * @return void
     */
    public function assistkit_sot_save_database_cleanup_item()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Database_Optimizer' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Database optimization settings could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $item    = isset( $_POST['item'] ) ? sanitize_key( wp_unslash( $_POST['item'] ) ) : '';
        $enabled = isset( $_POST['enabled'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['enabled'] ) );

        if ( ! AssistKit_SOT_Database_Optimizer::save_cleanup_item( $item, $enabled ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The cleanup selection could not be saved.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        wp_send_json(
            array(
                'status'  => 'success',
                'message' => esc_html__( 'Cleanup selection saved.', 'assistkit-site-optimizer-toolkit' ),
                'item'    => $item,
                'enabled' => $enabled ? 1 : 0,
            )
        );
    }

    /**
     * Run database optimization manually from the settings screen.
     *
     * @since 3.0
     * @access public
     */
    public function assistkit_sot_run_database_optimization_now()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Admin' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Database optimization could not be loaded. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $admin  = new AssistKit_SOT_Admin( 'assistkit-site-optimizer-toolkit', ASSISTKIT_SOT_VERSION );
        $result = $admin->assistkit_sot_run_database_optimization( true );

        if ( empty( $result ) || ! is_array( $result ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Database optimization did not return a valid result.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $deleted_total = absint( $result['post_revisions_deleted'] ?? 0 )
            + absint( $result['auto_drafts_deleted'] ?? 0 )
            + absint( $result['trashed_posts_deleted'] ?? 0 )
            + absint( $result['spam_comments_deleted'] ?? 0 )
            + absint( $result['orphaned_postmeta_deleted'] ?? 0 )
            + absint( $result['orphaned_commentmeta_deleted'] ?? 0 )
            + absint( $result['orphaned_termmeta_deleted'] ?? 0 )
            + absint( $result['orphaned_term_relationships_deleted'] ?? 0 )
            + absint( $result['expired_transients_deleted'] ?? 0 )
            + absint( $result['wc_expired_sessions_deleted'] ?? 0 )
            + absint( $result['wc_expired_transients_deleted'] ?? 0 )
            + absint( $result['wc_orphaned_order_itemmeta_deleted'] ?? 0 )
            + absint( $result['wc_orphaned_order_items_deleted'] ?? 0 )
            + absint( $result['wc_orphaned_addresses_deleted'] ?? 0 )
            + absint( $result['wc_orphaned_operational_data_deleted'] ?? 0 )
            + absint( $result['as_completed_actions_deleted'] ?? 0 )
            + absint( $result['as_completed_action_logs_deleted'] ?? 0 )
            + absint( $result['as_canceled_actions_deleted'] ?? 0 )
            + absint( $result['as_canceled_action_logs_deleted'] ?? 0 )
            + absint( $result['as_failed_actions_deleted'] ?? 0 )
            + absint( $result['as_failed_action_logs_deleted'] ?? 0 )
            + absint( $result['as_orphaned_logs_deleted'] ?? 0 );

        $message = sprintf(
            /* translators: %d: deleted records count. */
            esc_html__( 'Database cleanup complete. %d record(s) removed.', 'assistkit-site-optimizer-toolkit' ),
            $deleted_total
        );

        wp_send_json(
            array(
                'status'   => 'success',
                'message'  => $message,
                'summary'  => $result,
                'last_run' => AssistKit_SOT_Admin::assistkit_sot_format_database_optimization_summary( $result ),
            )
        );
    }

    /** Load recent growth only inside the administrator's Growth tab. */
    public function assistkit_sot_load_database_growth()
    {
        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => __( 'Refresh the page and sign in as an administrator to review database growth.', 'assistkit-site-optimizer-toolkit' ) ), 403 );
        }

        $refresh = isset( $_POST['refresh'] ) && is_string( $_POST['refresh'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['refresh'] ) );
        $saved   = AssistKit_SOT_Database_Growth::observe( $refresh );
        $report  = AssistKit_SOT_Database_Growth::report();
        ob_start();
        $render = require dirname( __DIR__ ) . '/admin/partials/database-growth.php';
        $render( $saved, $report );
        wp_send_json_success( array( 'html' => ob_get_clean() ) );
    }

    /**
     * Load database table metadata when the Tables tab is opened.
     *
     * @return void
     */
    public function assistkit_sot_load_database_table_manager()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Database_Table_Optimizer' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The database table manager could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        ob_start();
        AssistKit_SOT_Database_Table_Optimizer::render_panel();
        $html = ob_get_clean();

        wp_send_json(
            array(
                'status' => 'success',
                'html'   => $html,
            )
        );
    }

    /**
     * Convert one verified MyISAM table to InnoDB.
     *
     * @return void
     */
    public function assistkit_sot_convert_database_table()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Database_Table_Optimizer' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The database table manager could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $table_name = isset( $_POST['table_name'] ) && is_string( $_POST['table_name'] )
            ? sanitize_text_field( wp_unslash( $_POST['table_name'] ) )
            : '';
        $result     = AssistKit_SOT_Database_Table_Optimizer::convert_table( $table_name );

        wp_send_json(
            array(
                'status'  => 'failed' === ( $result['status'] ?? '' ) ? 'error' : 'success',
                'message' => $result['message'] ?? esc_html__( 'The table conversion did not return a result.', 'assistkit-site-optimizer-toolkit' ),
                'result'  => $result,
            )
        );
    }

    /**
     * Optimize one verified WordPress base table.
     *
     * @return void
     */
    public function assistkit_sot_optimize_database_table()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Database_Table_Optimizer' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The database table manager could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $table_name = isset( $_POST['table_name'] ) && is_string( $_POST['table_name'] )
            ? sanitize_text_field( wp_unslash( $_POST['table_name'] ) )
            : '';
        $result     = AssistKit_SOT_Database_Table_Optimizer::optimize_table( $table_name );

        wp_send_json(
            array(
                'status'  => 'failed' === ( $result['status'] ?? '' ) ? 'error' : 'success',
                'message' => $result['message'] ?? esc_html__( 'The table optimization did not return a result.', 'assistkit-site-optimizer-toolkit' ),
                'result'  => $result,
            )
        );
    }


    /**
     * Return the plugins or themes currently stored in WordPress auto-updates.
     *
     * @return void
     */
    public function assistkit_sot_get_auto_update_items()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Admin' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Update details could not be loaded. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $type  = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'plugin';
        $type  = 'theme' === $type ? 'theme' : 'plugin';
        $items = AssistKit_SOT_Admin::assistkit_sot_get_auto_update_items( $type );

        wp_send_json(
            array(
                'status'     => 'success',
                'type'       => $type,
                'type_label' => 'theme' === $type ? esc_html__( 'Theme auto-updates', 'assistkit-site-optimizer-toolkit' ) : esc_html__( 'Plugin auto-updates', 'assistkit-site-optimizer-toolkit' ),
                'items'      => $items,
                'count'      => count( $items ),
                'total'      => 'theme' === $type ? count( wp_get_themes() ) : count( get_plugins() ),
            )
        );
    }

    /**
     * Disable selected plugin or theme auto-update entries.
     *
     * @return void
     */
    public function assistkit_sot_disable_auto_updates()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Admin' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Update details could not be loaded. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $type        = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'plugin';
        $type        = 'theme' === $type ? 'theme' : 'plugin';
        $disable_all = ! empty( $_POST['disable_all'] );
        $raw_items   = isset( $_POST['items'] ) ? (array) wp_unslash( $_POST['items'] ) : array();
        $items       = array_values( array_unique( array_filter( array_map( 'sanitize_text_field', $raw_items ) ) ) );

        if ( ! $disable_all && empty( $items ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Select at least one item to disable.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $disabled_count = AssistKit_SOT_Admin::assistkit_sot_disable_auto_update_items( $type, $disable_all ? array() : $items );
        $remaining      = AssistKit_SOT_Admin::assistkit_sot_get_auto_update_items( $type );
        $total          = 'theme' === $type ? count( wp_get_themes() ) : count( get_plugins() );

        $message = sprintf(
            /* translators: %d: number of auto-update entries disabled. */
            esc_html__( '%d auto-update entry disabled.', 'assistkit-site-optimizer-toolkit' ),
            $disabled_count
        );

        if ( 1 !== $disabled_count ) {
            $message = sprintf(
                /* translators: %d: number of auto-update entries disabled. */
                esc_html__( '%d auto-update entries disabled.', 'assistkit-site-optimizer-toolkit' ),
                $disabled_count
            );
        }

        wp_send_json(
            array(
                'status'  => 'success',
                'message' => $message,
                'type'    => $type,
                'items'   => $remaining,
                'row'     => AssistKit_SOT_Admin::assistkit_sot_selection_row( $type ),
                'count'   => count( $remaining ),
                'total'   => $total,
            )
        );
    }


    /**
     * Load the autoload manager after the settings screen is visible.
     *
     * Source ownership scanning runs in this request so the page can display a
     * progress animation instead of appearing stalled during filesystem checks.
     *
     * @return void
     */
    public function assistkit_sot_load_autoload_manager()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Autoload_Options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The autoload options manager could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        ob_start();
        AssistKit_SOT_Autoload_Options::render_manager();
        $html = ob_get_clean();

        wp_send_json(
            array(
                'status' => 'success',
                'html'   => $html,
            )
        );
    }


    /**
     * Disable or restore autoload for a selected option.
     *
     * @return void
     */
    public function assistkit_sot_set_option_autoload()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Autoload_Options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The autoload options manager could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $operation   = isset( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
        $option_name = isset( $_POST['option_name'] ) ? wp_unslash( $_POST['option_name'] ) : '';

        if ( ! in_array( $operation, array( 'disable', 'restore' ), true ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The requested autoload action is invalid.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $result = 'restore' === $operation
            ? AssistKit_SOT_Autoload_Options::restore_autoload( $option_name )
            : AssistKit_SOT_Autoload_Options::disable_autoload( $option_name );

        if ( is_wp_error( $result ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html( $result->get_error_message() ),
                )
            );
        }

        ob_start();
        AssistKit_SOT_Autoload_Options::render_manager();
        $html = ob_get_clean();

        wp_send_json(
            array(
                'status'  => 'success',
                'message' => 'restore' === $operation
                    ? esc_html__( 'Autoload was re-enabled using the option’s previous state.', 'assistkit-site-optimizer-toolkit' )
                    : esc_html__( 'Autoload was disabled. The option remains stored and can be re-enabled from AssistKit Changes.', 'assistkit-site-optimizer-toolkit' ),
                'html'    => $html,
            )
        );
    }


    /**
     * Run or retrieve the read-only Diagnostics Centre checks.
     *
     * @return void
     */
    public function assistkit_sot_run_diagnostics()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Diagnostics' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'The diagnostics service could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $force   = isset( $_POST['force'] ) ? absint( $_POST['force'] ) : 0;
        $results = $force ? false : AssistKit_SOT_Diagnostics::get_cached_results();
        $cached  = is_array( $results );

        if ( ! $cached ) {
            AssistKit_SOT_Diagnostics::clear_cache();
            $results = AssistKit_SOT_Diagnostics::run();
        }

        wp_send_json(
            array(
                'status'  => 'success',
                'cached'  => $cached,
                'message' => $cached
                    ? esc_html__( 'Recent diagnostic results loaded.', 'assistkit-site-optimizer-toolkit' )
                    : esc_html__( 'Diagnostics completed.', 'assistkit-site-optimizer-toolkit' ),
                'data'    => $results,
            )
        );
    }

    /**
     * Load the focused Scheduled Task Health report.
     *
     * @return void
     */
    public function assistkit_sot_load_scheduled_task_health()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Scheduled_Task_Health' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Scheduled task health could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $report = AssistKit_SOT_Scheduled_Task_Health::get_report( false );

        wp_send_json(
            array(
                'status' => 'success',
                'html'   => AssistKit_SOT_Scheduled_Task_Health::render_report( $report ),
            )
        );
    }

    /**
     * Apply one issue-specific Scheduled Task Health action.
     *
     * @return void
     */
    public function assistkit_sot_scheduled_task_action()
    {
        if ( ! is_admin() ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid request.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! check_ajax_referer( 'assistkit_sot_nonce', 'mcss_nonce', false ) || ! current_user_can( 'manage_options' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Invalid nonce value. Please refresh the page and try again.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        if ( ! class_exists( 'AssistKit_SOT_Scheduled_Task_Health' ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => esc_html__( 'Scheduled task health could not be loaded.', 'assistkit-site-optimizer-toolkit' ),
                )
            );
        }

        $issue_id = isset( $_POST['issue_id'] ) ? sanitize_text_field( wp_unslash( $_POST['issue_id'] ) ) : '';
        $action   = isset( $_POST['task_action'] ) ? sanitize_key( wp_unslash( $_POST['task_action'] ) ) : '';
        $result   = AssistKit_SOT_Scheduled_Task_Health::perform_action( $issue_id, $action );

        if ( is_wp_error( $result ) ) {
            wp_send_json(
                array(
                    'status'  => 'error',
                    'message' => $result->get_error_message(),
                )
            );
        }

        wp_send_json(
            array(
                'status'  => 'success',
                'message' => $result['message'],
                'html'    => AssistKit_SOT_Scheduled_Task_Health::render_report( $result['report'] ),
            )
        );
    }

}
