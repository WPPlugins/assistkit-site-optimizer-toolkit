<?php

defined( 'ABSPATH' ) || exit;

/**
 * Database optimization settings, interface, and cleanup routines.
 */
class AssistKit_SOT_Database_Optimizer {

    const SETTINGS_OPTION = 'assistkit_sot_database_cleanup_items';
    const ACTION_BATCH    = 500;
    const MAX_ROWS        = 5000;
    const COMPLETED_ACTION_RETENTION_DAYS = 15;
    const CANCELED_ACTION_RETENTION_DAYS  = 15;
    const FAILED_ACTION_RETENTION_DAYS    = 60;

    /** @var array<string,bool> Request-level database table existence cache. */
    private static $table_exists_cache = array();

    /** @var array|null Request-level cleanup group cache. */
    private static $cleanup_groups_cache = null;

    /**
     * Return the cleanup groups available on the current site.
     *
     * @return array
     */
    public static function get_cleanup_groups() {
        if ( null !== self::$cleanup_groups_cache ) {
            return self::$cleanup_groups_cache;
        }

        $groups = array(
            'wordpress' => array(
                'label'       => __( 'WordPress', 'assistkit-site-optimizer-toolkit' ),
                'description' => __( 'Remove temporary and orphaned WordPress records according to the retention settings above.', 'assistkit-site-optimizer-toolkit' ),
                'items'       => array(
                    'post_revisions' => array(
                        'label'       => __( 'Post revisions beyond the retention limit', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Keeps the newest revisions for each post based on the configured revision limit.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'auto_drafts' => array(
                        'label'       => __( 'Old auto-drafts', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes auto-drafts older than the configured retention period.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'trashed_posts' => array(
                        'label'       => __( 'Old trashed content', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Permanently removes trashed content older than the configured retention period.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'expired_transients' => array(
                        'label'       => __( 'Expired WordPress transients', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes expired temporary cache records and clears a stale legacy directory-size cache after WordPress 6.4. WooCommerce transients are handled separately when available.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'spam_comments' => array(
                        'label'       => __( 'Spam comments', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Permanently removes comments currently marked as spam.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'orphaned_postmeta' => array(
                        'label'       => __( 'Orphaned post metadata', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes metadata whose parent post no longer exists.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'orphaned_commentmeta' => array(
                        'label'       => __( 'Orphaned comment metadata', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes metadata whose parent comment no longer exists.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'orphaned_termmeta' => array(
                        'label'       => __( 'Orphaned term metadata', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes metadata whose parent taxonomy term no longer exists.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'orphaned_term_relationships' => array(
                        'label'       => __( 'Orphaned term relationships', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes taxonomy relationships whose parent content no longer exists.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'optimize_tables' => array(
                        'label'       => __( 'Optimize database tables', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Runs the database table optimization command after cleanup.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                ),
            ),
        );

        if ( self::woocommerce_tables_available() ) {
            $groups['woocommerce'] = array(
                'label'       => __( 'WooCommerce', 'assistkit-site-optimizer-toolkit' ),
                'description' => __( 'Remove expired sessions and records that no longer have a matching WooCommerce order.', 'assistkit-site-optimizer-toolkit' ),
                'items'       => array(
                    'wc_expired_sessions' => array(
                        'label'       => __( 'Expired customer sessions', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes only sessions whose expiration time has passed. Active carts are not affected.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'wc_expired_transients' => array(
                        'label'       => __( 'Expired WooCommerce transients', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes expired WooCommerce temporary cache records without clearing current product and shop caches.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'wc_orphaned_order_itemmeta' => array(
                        'label'       => __( 'Orphaned order item metadata', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes order item metadata whose parent order item no longer exists.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'wc_orphaned_order_items' => array(
                        'label'       => __( 'Orphaned order items', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes order items only when the matching order is absent from both legacy and HPOS order storage.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'wc_orphaned_addresses' => array(
                        'label'       => __( 'Orphaned HPOS order addresses', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes address rows whose matching order no longer exists.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'wc_orphaned_operational_data' => array(
                        'label'       => __( 'Orphaned HPOS operational data', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes operational rows whose matching order no longer exists.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                ),
            );
        }

        if ( self::action_scheduler_tables_available() ) {
            $groups['scheduled_actions'] = array(
                'label'       => __( 'Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
                'description' => __( 'Clean historical Action Scheduler records in controlled batches. Pending and in-progress actions are never removed.', 'assistkit-site-optimizer-toolkit' ),
                'items'       => array(
                    'as_completed_actions' => array(
                        'label'       => sprintf(
                            /* translators: %d: number of days completed actions are retained. */
                            __( 'Completed actions older than %d days', 'assistkit-site-optimizer-toolkit' ),
                            self::COMPLETED_ACTION_RETENTION_DAYS
                        ),
                        'description' => __( 'Removes old completed actions and their associated logs.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'as_canceled_actions' => array(
                        'label'       => sprintf(
                            /* translators: %d: number of days canceled actions are retained. */
                            __( 'Canceled actions older than %d days', 'assistkit-site-optimizer-toolkit' ),
                            self::CANCELED_ACTION_RETENTION_DAYS
                        ),
                        'description' => __( 'Removes old canceled actions and their associated logs.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'as_orphaned_logs' => array(
                        'label'       => __( 'Orphaned action logs', 'assistkit-site-optimizer-toolkit' ),
                        'description' => __( 'Removes log entries whose scheduled action no longer exists.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => true,
                    ),
                    'as_failed_actions' => array(
                        'label'       => sprintf(
                            /* translators: %d: number of days failed actions are retained. */
                            __( 'Failed actions older than %d days', 'assistkit-site-optimizer-toolkit' ),
                            self::FAILED_ACTION_RETENTION_DAYS
                        ),
                        'description' => __( 'Advanced cleanup. Failed actions and logs can help diagnose unresolved payment, email, webhook, and integration problems.', 'assistkit-site-optimizer-toolkit' ),
                        'default'     => false,
                        'warning'     => true,
                    ),
                ),
            );
        }

        self::$cleanup_groups_cache = $groups;

        return self::$cleanup_groups_cache;
    }

    /**
     * Return all known cleanup item definitions.
     *
     * @return array
     */
    public static function get_cleanup_items() {
        $items = array();

        foreach ( self::get_cleanup_groups() as $group ) {
            foreach ( $group['items'] as $key => $item ) {
                $items[ $key ] = $item;
            }
        }

        return $items;
    }

    /**
     * Return every cleanup setting key supported by this plugin version.
     *
     * Saving a checkbox must not depend on a second table-detection query in
     * the AJAX request. Some hosts restrict SHOW TABLES queries or expose a
     * briefly stale database result through a persistent object cache even
     * though the item was correctly rendered on the settings page.
     *
     * @return string[]
     */
    public static function get_supported_cleanup_item_keys() {
        return array(
            'post_revisions',
            'auto_drafts',
            'trashed_posts',
            'expired_transients',
            'spam_comments',
            'orphaned_postmeta',
            'orphaned_commentmeta',
            'orphaned_termmeta',
            'orphaned_term_relationships',
            'optimize_tables',
            'wc_expired_sessions',
            'wc_expired_transients',
            'wc_orphaned_order_itemmeta',
            'wc_orphaned_order_items',
            'wc_orphaned_addresses',
            'wc_orphaned_operational_data',
            'as_completed_actions',
            'as_canceled_actions',
            'as_orphaned_logs',
            'as_failed_actions',
        );
    }

    /**
     * Return saved states merged with defaults for newly available cleanup items.
     *
     * @return array
     */
    public static function get_cleanup_states() {
        $saved  = get_option( self::SETTINGS_OPTION, array() );
        $saved  = is_array( $saved ) ? $saved : array();
        $states = array();

        foreach ( self::get_cleanup_items() as $key => $item ) {
            $states[ $key ] = array_key_exists( $key, $saved ) ? (bool) $saved[ $key ] : ! empty( $item['default'] );
        }

        return $states;
    }

    /**
     * Save one cleanup item without overwriting other choices.
     *
     * @param string $item_key Cleanup item key.
     * @param bool   $enabled  Enabled state.
     * @return bool
     */
    public static function save_cleanup_item( $item_key, $enabled ) {
        if ( ! in_array( $item_key, self::get_supported_cleanup_item_keys(), true ) ) {
            return false;
        }

        $saved     = get_option( self::SETTINGS_OPTION, array() );
        $saved     = is_array( $saved ) ? $saved : array();
        $new_value = $enabled ? 1 : 0;

        if ( array_key_exists( $item_key, $saved ) && (int) $saved[ $item_key ] === $new_value ) {
            return true;
        }

        $saved[ $item_key ] = $new_value;
        $updated            = update_option( self::SETTINGS_OPTION, $saved, false );

        if ( $updated ) {
            return true;
        }

        // update_option() returns false both for a database failure and when
        // the final stored value is unchanged after filters or cache refreshes.
        // Clear option caches and verify the requested item directly before
        // reporting an error.
        wp_cache_delete( self::SETTINGS_OPTION, 'options' );
        wp_cache_delete( 'alloptions', 'options' );
        wp_cache_delete( 'notoptions', 'options' );

        $verified = get_option( self::SETTINGS_OPTION, array() );

        return is_array( $verified )
            && array_key_exists( $item_key, $verified )
            && (int) $verified[ $item_key ] === $new_value;
    }

    /**
     * Render the consolidated Database Optimization panel.
     *
     * @return void
     */
    public static function render_panel() {
        $groups   = self::get_cleanup_groups();
        $states   = self::get_cleanup_states();
        $last_run = get_option( 'assistkit_sot_database_optimization_last_run', array() );
        $next_run = wp_next_scheduled( 'assistkit_sot_database_optimization_event' );
        ?>
        <article class="wpa-sot-setting-card wpa-sot-setting-card--span-4 wpa-sot-database-optimization-card" data-wpa-sot-database-optimization>
            <div class="wpa-sot-database-optimization-header">
                <div>
                    <h3><?php echo esc_html__( 'Database Optimization', 'assistkit-site-optimizer-toolkit' ); ?></h3>
                    <p><?php echo esc_html__( 'Control retention periods and choose which cleanup tasks are included in manual and scheduled database optimization.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                </div>
                <button type="button" class="button button-primary wpa-sot-run-db-now">
                    <?php echo esc_html__( 'Run Optimization Now', 'assistkit-site-optimizer-toolkit' ); ?>
                </button>
            </div>

            <section class="wpa-sot-db-settings-section">
                <div class="wpa-sot-db-section-heading">
                    <h4><?php echo esc_html__( 'Retention Settings', 'assistkit-site-optimizer-toolkit' ); ?></h4>
                    <p><?php echo esc_html__( 'These values save automatically when you leave the field.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                </div>
                <div class="wpa-sot-db-retention-grid">
                    <?php self::render_number_setting( 'assistkit_sot_post_revisions', __( 'Post Revision Limit', 'assistkit-site-optimizer-toolkit' ), __( 'Number of recent revisions to retain per post. Use 0 to keep all revisions.', 'assistkit-site-optimizer-toolkit' ), 10 ); ?>
                    <?php self::render_number_setting( 'assistkit_sot_empty_trash', __( 'Empty Trash After', 'assistkit-site-optimizer-toolkit' ), __( 'Days to retain trashed content. Use 0 to keep trashed content.', 'assistkit-site-optimizer-toolkit' ), 30, __( 'days', 'assistkit-site-optimizer-toolkit' ) ); ?>
                    <?php self::render_number_setting( 'assistkit_sot_auto_draft_cleanup_days', __( 'Remove Auto-Drafts After', 'assistkit-site-optimizer-toolkit' ), __( 'Days to retain old auto-drafts. Use 0 to keep auto-drafts.', 'assistkit-site-optimizer-toolkit' ), 3, __( 'days', 'assistkit-site-optimizer-toolkit' ) ); ?>
                </div>
            </section>

            <section class="wpa-sot-db-settings-section wpa-sot-db-schedule-section">
                <div class="wpa-sot-db-schedule-copy">
                    <h4><?php echo esc_html__( 'Optimization Schedule', 'assistkit-site-optimizer-toolkit' ); ?></h4>
                    <p><?php echo esc_html__( 'Run the selected cleanup tasks automatically once per day. Your cleanup choices remain saved when scheduling is disabled.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                    <p class="wpa-sot-card-note wpa-sot-db-next-run">
                        <?php echo esc_html( self::format_next_run( $next_run ) ); ?>
                    </p>
                    <p class="wpa-sot-card-note wpa-sot-db-last-run">
                        <?php echo esc_html( AssistKit_SOT_Admin::assistkit_sot_format_database_optimization_summary( $last_run ) ); ?>
                    </p>
                </div>
                <div class="wpa-sot-db-schedule-control">
                    <label class="switch" for="assistkit_sot_schedule_db">
                        <input type="checkbox" id="assistkit_sot_schedule_db" name="assistkit_sot_schedule_db" class="mcss_toggle" value="<?php echo esc_attr( get_option( 'assistkit_sot_schedule_db', 0 ) ? 1 : 0 ); ?>" <?php checked( get_option( 'assistkit_sot_schedule_db', 0 ), 1 ); ?>>
                        <span class="slider round"></span>
                    </label>
                    <span class="wpa-sot-inline-save-status" data-wpa-sot-save-status="assistkit_sot_schedule_db" aria-live="polite"></span>
                </div>
            </section>

            <section class="wpa-sot-db-settings-section">
                <div class="wpa-sot-db-section-heading">
                    <h4><?php echo esc_html__( 'Cleanup Items', 'assistkit-site-optimizer-toolkit' ); ?></h4>
                    <p><?php echo esc_html__( 'Selections save automatically. Run Optimization Now and the daily schedule use the same saved choices.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                </div>
                <div class="wpa-sot-db-cleanup-groups">
                    <?php foreach ( $groups as $group_key => $group ) : ?>
                        <div class="wpa-sot-db-cleanup-group" data-wpa-sot-cleanup-group="<?php echo esc_attr( $group_key ); ?>">
                            <div class="wpa-sot-db-cleanup-group-heading">
                                <h5><?php echo esc_html( $group['label'] ); ?></h5>
                                <p><?php echo esc_html( $group['description'] ); ?></p>
                            </div>
                            <div class="wpa-sot-db-cleanup-list">
                                <?php foreach ( $group['items'] as $item_key => $item ) : ?>
                                    <label class="wpa-sot-db-cleanup-item<?php echo ! empty( $item['warning'] ) ? ' is-warning' : ''; ?>">
                                        <input type="checkbox" class="wpa-sot-db-cleanup-checkbox" value="1" data-cleanup-item="<?php echo esc_attr( $item_key ); ?>" <?php checked( ! empty( $states[ $item_key ] ) ); ?>>
                                        <span class="wpa-sot-db-cleanup-copy">
                                            <strong><?php echo esc_html( $item['label'] ); ?></strong>
                                            <span><?php echo esc_html( $item['description'] ); ?></span>
                                        </span>
                                        <span class="wpa-sot-inline-save-status" data-wpa-sot-cleanup-status="<?php echo esc_attr( $item_key ); ?>" aria-live="polite"></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        </article>

        <dialog class="wpa-sot-backup-dialog" data-wpa-sot-backup-dialog aria-labelledby="wpa-sot-backup-dialog-title">
            <div class="wpa-sot-backup-dialog__panel">
                <button type="button" class="wpa-sot-backup-dialog__close" data-wpa-sot-backup-cancel aria-label="<?php echo esc_attr__( 'Cancel and close', 'assistkit-site-optimizer-toolkit' ); ?>">&times;</button>
                <span class="dashicons dashicons-backup wpa-sot-backup-dialog__icon" aria-hidden="true"></span>
                <h2 id="wpa-sot-backup-dialog-title"><?php echo esc_html__( 'Back up your database first', 'assistkit-site-optimizer-toolkit' ); ?></h2>
                <p data-wpa-sot-backup-dialog-message><?php echo esc_html__( 'Database optimization permanently removes the selected WordPress, WooCommerce, and Scheduled Actions records. We recommend creating a current database backup before continuing.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                <div class="wpa-sot-backup-dialog__note">
                    <strong><?php echo esc_html__( 'Before you continue', 'assistkit-site-optimizer-toolkit' ); ?></strong>
                    <span><?php echo esc_html__( 'Confirm that you have a recent database backup you can restore if a cleanup causes an unexpected issue.', 'assistkit-site-optimizer-toolkit' ); ?></span>
                </div>
                <div class="wpa-sot-backup-dialog__actions">
                    <button type="button" class="button" data-wpa-sot-backup-cancel><?php echo esc_html__( 'Cancel', 'assistkit-site-optimizer-toolkit' ); ?></button>
                    <button type="button" class="button button-primary" data-wpa-sot-backup-confirm><?php echo esc_html__( 'Continue', 'assistkit-site-optimizer-toolkit' ); ?></button>
                </div>
            </div>
        </dialog>
        <?php
    }

    /**
     * Render one autosaving numeric retention setting.
     */
    private static function render_number_setting( $id, $label, $description, $default, $suffix = '' ) {
        $value = absint( get_option( $id, $default ) );
        ?>
        <label class="wpa-sot-db-retention-field" for="<?php echo esc_attr( $id ); ?>">
            <strong><?php echo esc_html( $label ); ?></strong>
            <span><?php echo esc_html( $description ); ?></span>
            <span class="wpa-sot-db-number-control">
                <input type="number" min="0" step="1" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $id ); ?>" value="<?php echo esc_attr( $value ); ?>" class="wpa-sot-number-input save_focusout">
                <?php if ( $suffix ) : ?><em><?php echo esc_html( $suffix ); ?></em><?php endif; ?>
                <span class="wpa-sot-inline-save-status" data-wpa-sot-save-status="<?php echo esc_attr( $id ); ?>" aria-live="polite"></span>
            </span>
        </label>
        <?php
    }

    /**
     * Format the next database optimization schedule.
     */
    public static function format_next_run( $timestamp = 0 ) {
        if ( ! $timestamp ) {
            return __( 'Next scheduled run: Not scheduled.', 'assistkit-site-optimizer-toolkit' );
        }

        return sprintf(
            /* translators: %s: next scheduled date/time. */
            __( 'Next scheduled run: %s.', 'assistkit-site-optimizer-toolkit' ),
            date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp )
        );
    }

    /**
     * Run all selected optimization routines.
     *
     * @param bool $force Run even if daily scheduling is disabled.
     * @return array
     */
    public static function run( $force = false ) {
        if ( ! $force && ! get_option( 'assistkit_sot_schedule_db', 0 ) ) {
            return array(
                'status' => 'skipped',
                'reason' => 'disabled',
            );
        }

        global $wpdb;

        $enabled = self::get_cleanup_states();
        $result  = self::empty_result();
        $started = microtime( true );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Database maintenance requires direct, bounded SQL queries.

        if ( ! empty( $enabled['post_revisions'] ) ) {
            $result['post_revisions_deleted'] = self::cleanup_revisions();
        }

        if ( ! empty( $enabled['auto_drafts'] ) ) {
            $result['auto_drafts_deleted'] = self::cleanup_auto_drafts();
        }

        if ( ! empty( $enabled['trashed_posts'] ) ) {
            $result['trashed_posts_deleted'] = self::cleanup_trashed_posts();
        }

        $woocommerce_available = self::woocommerce_tables_available();

        if ( ! empty( $enabled['expired_transients'] ) ) {
            $mode = $woocommerce_available ? 'non_woocommerce' : 'all';
            $result['expired_transients_deleted'] = self::cleanup_expired_transients( $mode );
        }

        if ( ! empty( $enabled['spam_comments'] ) ) {
            $result['spam_comments_deleted'] = max( 0, (int) $wpdb->query( "DELETE FROM {$wpdb->comments} WHERE comment_approved = 'spam'" ) );
        }

        if ( ! empty( $enabled['orphaned_postmeta'] ) ) {
            $result['orphaned_postmeta_deleted'] = max( 0, (int) $wpdb->query( "DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL" ) );
        }

        if ( ! empty( $enabled['orphaned_commentmeta'] ) ) {
            $result['orphaned_commentmeta_deleted'] = max( 0, (int) $wpdb->query( "DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" ) );
        }

        if ( ! empty( $enabled['orphaned_termmeta'] ) ) {
            $result['orphaned_termmeta_deleted'] = max( 0, (int) $wpdb->query( "DELETE tm FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id WHERE t.term_id IS NULL" ) );
        }

        if ( ! empty( $enabled['orphaned_term_relationships'] ) ) {
            $result['orphaned_term_relationships_deleted'] = max( 0, (int) $wpdb->query( "DELETE tr FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL" ) );
        }

        if ( $woocommerce_available ) {
            self::run_woocommerce_cleanup( $enabled, $result, $started );
        }

        if ( self::action_scheduler_tables_available() ) {
            self::run_action_scheduler_cleanup( $enabled, $result, $started );
        }

        if ( ! empty( $enabled['optimize_tables'] ) ) {
            $result['tables_optimized'] = self::optimize_tables();
        }

        $result['ran_at'] = current_time( 'timestamp' );
        update_option( 'assistkit_sot_database_optimization_last_run', $result, false );

        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

        return $result;
    }

    /**
     * Empty result structure.
     */
    private static function empty_result() {
        return array(
            'status'                                      => 'complete',
            'ran_at'                                      => current_time( 'timestamp' ),
            'post_revisions_deleted'                      => 0,
            'auto_drafts_deleted'                         => 0,
            'trashed_posts_deleted'                       => 0,
            'spam_comments_deleted'                       => 0,
            'orphaned_postmeta_deleted'                   => 0,
            'orphaned_commentmeta_deleted'                => 0,
            'orphaned_termmeta_deleted'                   => 0,
            'orphaned_term_relationships_deleted'         => 0,
            'expired_transients_deleted'                  => 0,
            'wc_expired_sessions_deleted'                 => 0,
            'wc_expired_transients_deleted'               => 0,
            'wc_orphaned_order_itemmeta_deleted'          => 0,
            'wc_orphaned_order_items_deleted'             => 0,
            'wc_orphaned_addresses_deleted'               => 0,
            'wc_orphaned_operational_data_deleted'        => 0,
            'as_completed_actions_deleted'                => 0,
            'as_completed_action_logs_deleted'             => 0,
            'as_canceled_actions_deleted'                 => 0,
            'as_canceled_action_logs_deleted'              => 0,
            'as_failed_actions_deleted'                   => 0,
            'as_failed_action_logs_deleted'                => 0,
            'as_orphaned_logs_deleted'                    => 0,
            'tables_optimized'                            => 0,
        );
    }

    private static function cleanup_revisions() {
        global $wpdb;

        $revision_limit = absint( get_option( 'assistkit_sot_post_revisions', 10 ) );

        if ( 0 === $revision_limit ) {
            return 0;
        }

        $deleted = 0;
        $parents = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = %s AND post_parent > 0 LIMIT %d",
                'revision',
                5000
            )
        );

        foreach ( $parents as $parent_id ) {
            $revision_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_parent = %d ORDER BY post_date DESC, ID DESC",
                    'revision',
                    absint( $parent_id )
                )
            );

            if ( count( $revision_ids ) <= $revision_limit ) {
                continue;
            }

            foreach ( array_slice( array_map( 'absint', $revision_ids ), $revision_limit ) as $revision_id ) {
                if ( wp_delete_post( $revision_id, true ) ) {
                    $deleted++;
                }
            }
        }

        return $deleted;
    }

    private static function cleanup_auto_drafts() {
        global $wpdb;

        $days = absint( get_option( 'assistkit_sot_auto_draft_cleanup_days', 3 ) );

        if ( 0 === $days ) {
            return 0;
        }

        return max(
            0,
            (int) $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->posts} WHERE post_status = %s AND post_date < DATE_SUB( NOW(), INTERVAL %d DAY )",
                    'auto-draft',
                    $days
                )
            )
        );
    }

    private static function cleanup_trashed_posts() {
        global $wpdb;

        $days = absint( get_option( 'assistkit_sot_empty_trash', 30 ) );

        if ( 0 === $days ) {
            return 0;
        }

        $cutoff = time() - ( DAY_IN_SECONDS * $days );
        $ids    = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT p.ID
                FROM {$wpdb->posts} p
                LEFT JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id AND pm.meta_key = %s
                WHERE p.post_status = %s
                    AND (
                        ( pm.meta_value REGEXP '^[0-9]+$' AND CAST( pm.meta_value AS UNSIGNED ) < %d )
                        OR ( pm.meta_id IS NULL AND p.post_modified < DATE_SUB( NOW(), INTERVAL %d DAY ) )
                    )
                LIMIT 500",
                '_wp_trash_meta_time',
                'trash',
                $cutoff,
                $days
            )
        );

        $deleted = 0;

        foreach ( $ids as $post_id ) {
            if ( wp_delete_post( absint( $post_id ), true ) ) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Delete expired transients using WordPress deletion APIs so related cache entries are cleared.
     *
     * @param string $mode all, woocommerce, or non_woocommerce.
     * @return int
     */
    private static function cleanup_expired_transients( $mode = 'all' ) {
        global $wpdb;

        $deleted = in_array( $mode, array( 'all', 'non_woocommerce' ), true ) ? self::cleanup_legacy_dirsize_cache() : 0;
        $rows    = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options}
                WHERE ( option_name LIKE %s OR option_name LIKE %s )
                    AND CAST( option_value AS UNSIGNED ) < %d
                ORDER BY option_id ASC
                LIMIT 1500",
                $wpdb->esc_like( '_transient_timeout_' ) . '%',
                $wpdb->esc_like( '_site_transient_timeout_' ) . '%',
                time()
            )
        );

        foreach ( $rows as $timeout_name ) {
            $site_transient = 0 === strpos( $timeout_name, '_site_transient_timeout_' );
            $prefix         = $site_transient ? '_site_transient_timeout_' : '_transient_timeout_';
            $transient      = substr( $timeout_name, strlen( $prefix ) );
            $is_woocommerce = 0 === strpos( $transient, 'wc_' ) || 0 === strpos( $transient, 'woocommerce_' );

            if ( 'woocommerce' === $mode && ! $is_woocommerce ) {
                continue;
            }

            if ( 'non_woocommerce' === $mode && $is_woocommerce ) {
                continue;
            }

            $removed = $site_transient ? delete_site_transient( $transient ) : delete_transient( $transient );

            if ( $removed ) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Remove a pre-WordPress 6.4 directory-size transient that has no valid
     * expiration. WordPress 6.4 corrected future cache writes, but did not
     * retroactively replace an existing unbounded wp_options row.
     *
     * @return int One logical transient removed, or zero.
     */
    private static function cleanup_legacy_dirsize_cache() {
        global $wpdb, $wp_version;

        if ( ! isset( $wp_version ) || version_compare( $wp_version, '6.4', '<' ) ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A stale transient without a timeout cannot be found through the normal expired-transient query.
        $cache_exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                '_transient_dirsize_cache'
            )
        );

        if ( ! $cache_exists ) {
            return 0;
        }

        $timeout = (int) get_option( '_transient_timeout_dirsize_cache', 0 );

        if ( $timeout > time() ) {
            return 0;
        }

        $removed = delete_transient( 'dirsize_cache' );

        // An external object cache can make delete_transient() bypass legacy
        // wp_options rows. Remove those fixed internal keys as a final cleanup.
        $removed_value   = delete_option( '_transient_dirsize_cache' );
        $removed_timeout = delete_option( '_transient_timeout_dirsize_cache' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Confirm that the legacy database row was actually removed.
        $remaining = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
                '_transient_dirsize_cache'
            )
        );

        return ( ( $removed || $removed_value || $removed_timeout ) && ! $remaining ) ? 1 : 0;
    }

    private static function run_woocommerce_cleanup( $enabled, &$result, $started ) {
        global $wpdb;

        $sessions_table  = $wpdb->prefix . 'woocommerce_sessions';
        $items_table     = $wpdb->prefix . 'woocommerce_order_items';
        $itemmeta_table  = $wpdb->prefix . 'woocommerce_order_itemmeta';
        $orders_table    = $wpdb->prefix . 'wc_orders';
        $addresses_table = $wpdb->prefix . 'wc_order_addresses';
        $operational     = $wpdb->prefix . 'wc_order_operational_data';

        if ( ! empty( $enabled['wc_expired_sessions'] ) && self::table_exists( $sessions_table ) ) {
            $result['wc_expired_sessions_deleted'] = self::delete_expired_sessions( $sessions_table, $started );
        }

        if ( ! empty( $enabled['wc_expired_transients'] ) ) {
            $result['wc_expired_transients_deleted'] = self::cleanup_expired_transients( 'woocommerce' );
        }

        if ( ! empty( $enabled['wc_orphaned_order_itemmeta'] ) && self::table_exists( $items_table ) && self::table_exists( $itemmeta_table ) ) {
            $ids = $wpdb->get_col(
                "SELECT oim.meta_id FROM `{$itemmeta_table}` oim
                LEFT JOIN `{$items_table}` oi ON oi.order_item_id = oim.order_item_id
                WHERE oi.order_item_id IS NULL
                ORDER BY oim.meta_id ASC
                LIMIT " . self::MAX_ROWS
            );
            $result['wc_orphaned_order_itemmeta_deleted'] += self::delete_ids( $itemmeta_table, 'meta_id', $ids );
        }

        if ( ! empty( $enabled['wc_orphaned_order_items'] ) && self::table_exists( $items_table ) ) {
            $orders_join = self::table_exists( $orders_table )
                ? "LEFT JOIN `{$orders_table}` wo ON wo.id = oi.order_id"
                : '';
            $orders_where = self::table_exists( $orders_table ) ? 'AND wo.id IS NULL' : '';
            $ids = $wpdb->get_col(
                "SELECT oi.order_item_id FROM `{$items_table}` oi
                LEFT JOIN {$wpdb->posts} p ON p.ID = oi.order_id
                {$orders_join}
                WHERE p.ID IS NULL {$orders_where}
                ORDER BY oi.order_item_id ASC
                LIMIT " . self::MAX_ROWS
            );

            if ( $ids && self::table_exists( $itemmeta_table ) ) {
                $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
                $deleted_meta = $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM `{$itemmeta_table}` WHERE order_item_id IN ({$placeholders})",
                        array_map( 'absint', $ids )
                    )
                );
                $result['wc_orphaned_order_itemmeta_deleted'] += max( 0, (int) $deleted_meta );
            }

            $result['wc_orphaned_order_items_deleted'] = self::delete_ids( $items_table, 'order_item_id', $ids );
        }

        if ( ! empty( $enabled['wc_orphaned_addresses'] ) && self::table_exists( $addresses_table ) && self::table_exists( $orders_table ) ) {
            $ids = self::find_orphaned_hpos_ids( $addresses_table, $orders_table );
            $result['wc_orphaned_addresses_deleted'] = self::delete_ids( $addresses_table, 'id', $ids );
        }

        if ( ! empty( $enabled['wc_orphaned_operational_data'] ) && self::table_exists( $operational ) && self::table_exists( $orders_table ) ) {
            $ids = self::find_orphaned_hpos_ids( $operational, $orders_table );
            $result['wc_orphaned_operational_data_deleted'] = self::delete_ids( $operational, 'id', $ids );
        }
    }

    private static function delete_expired_sessions( $table, $started ) {
        global $wpdb;

        $deleted = 0;

        while ( $deleted < self::MAX_ROWS && microtime( true ) - $started < 18 ) {
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT session_id FROM `{$table}` WHERE session_expiry < %d ORDER BY session_id ASC LIMIT %d",
                    time(),
                    self::ACTION_BATCH
                )
            );

            if ( ! $ids ) {
                break;
            }

            $batch = self::delete_ids( $table, 'session_id', $ids );
            $deleted += $batch;

            if ( $batch < count( $ids ) ) {
                break;
            }
        }

        return $deleted;
    }

    private static function find_orphaned_hpos_ids( $child_table, $orders_table ) {
        global $wpdb;

        return $wpdb->get_col(
            "SELECT child.id FROM `{$child_table}` child
            LEFT JOIN `{$orders_table}` wo ON wo.id = child.order_id
            LEFT JOIN {$wpdb->posts} p ON p.ID = child.order_id
            WHERE wo.id IS NULL AND p.ID IS NULL
            ORDER BY child.id ASC
            LIMIT " . self::MAX_ROWS
        );
    }

    private static function run_action_scheduler_cleanup( $enabled, &$result, $started ) {
        global $wpdb;

        $actions = $wpdb->prefix . 'actionscheduler_actions';
        $logs    = $wpdb->prefix . 'actionscheduler_logs';

        if ( ! empty( $enabled['as_completed_actions'] ) ) {
            $cleanup = self::delete_old_actions( $actions, $logs, 'complete', self::COMPLETED_ACTION_RETENTION_DAYS, $started );
            $result['as_completed_actions_deleted']    = $cleanup['actions'];
            $result['as_completed_action_logs_deleted'] = $cleanup['logs'];
        }

        if ( ! empty( $enabled['as_canceled_actions'] ) ) {
            $cleanup = self::delete_old_actions( $actions, $logs, 'canceled', self::CANCELED_ACTION_RETENTION_DAYS, $started );
            $result['as_canceled_actions_deleted']    = $cleanup['actions'];
            $result['as_canceled_action_logs_deleted'] = $cleanup['logs'];
        }

        if ( ! empty( $enabled['as_failed_actions'] ) ) {
            $cleanup = self::delete_old_actions( $actions, $logs, 'failed', self::FAILED_ACTION_RETENTION_DAYS, $started );
            $result['as_failed_actions_deleted']    = $cleanup['actions'];
            $result['as_failed_action_logs_deleted'] = $cleanup['logs'];
        }

        if ( ! empty( $enabled['as_orphaned_logs'] ) ) {
            $ids = $wpdb->get_col(
                "SELECT l.log_id FROM `{$logs}` l
                LEFT JOIN `{$actions}` a ON a.action_id = l.action_id
                WHERE a.action_id IS NULL
                ORDER BY l.log_id ASC
                LIMIT " . self::MAX_ROWS
            );
            $result['as_orphaned_logs_deleted'] = self::delete_ids( $logs, 'log_id', $ids );
        }
    }

    private static function delete_old_actions( $actions_table, $logs_table, $status, $days, $started ) {
        global $wpdb;

        $deleted_actions = 0;
        $deleted_logs    = 0;
        $cutoff          = gmdate( 'Y-m-d H:i:s', time() - ( DAY_IN_SECONDS * absint( $days ) ) );

        while ( $deleted_actions < self::MAX_ROWS && microtime( true ) - $started < 18 ) {
            $ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT action_id FROM `{$actions_table}`
                    WHERE status = %s AND scheduled_date_gmt < %s
                    ORDER BY action_id ASC
                    LIMIT %d",
                    $status,
                    $cutoff,
                    self::ACTION_BATCH
                )
            );

            if ( ! $ids ) {
                break;
            }

            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            $logs_batch = $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM `{$logs_table}` WHERE action_id IN ({$placeholders})",
                    array_map( 'absint', $ids )
                )
            );
            $deleted_logs += max( 0, (int) $logs_batch );

            $batch = self::delete_ids( $actions_table, 'action_id', $ids );
            $deleted_actions += $batch;

            if ( $batch < count( $ids ) ) {
                break;
            }
        }

        return array(
            'actions' => $deleted_actions,
            'logs'    => $deleted_logs,
        );
    }

    private static function optimize_tables() {
        global $wpdb;

        $optimized = 0;
        $tables    = $wpdb->get_results( 'SHOW TABLES', ARRAY_N );

        foreach ( $tables as $table ) {
            if ( empty( $table[0] ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $table[0] ) ) {
                continue;
            }

            $table_name = esc_sql( $table[0] );

            if ( false !== $wpdb->query( "OPTIMIZE TABLE `{$table_name}`" ) ) {
                $optimized++;
            }
        }

        return $optimized;
    }

    private static function delete_ids( $table, $column, $ids ) {
        global $wpdb;

        if ( ! $ids || ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $column ) ) {
            return 0;
        }

        $ids          = array_values( array_filter( array_map( 'absint', $ids ) ) );
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

        if ( ! $placeholders ) {
            return 0;
        }

        return max(
            0,
            (int) $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM `{$table}` WHERE `{$column}` IN ({$placeholders})",
                    $ids
                )
            )
        );
    }

    public static function woocommerce_tables_available() {
        global $wpdb;

        $tables = array(
            $wpdb->prefix . 'woocommerce_sessions',
            $wpdb->prefix . 'woocommerce_order_items',
            $wpdb->prefix . 'woocommerce_order_itemmeta',
            $wpdb->prefix . 'wc_orders',
            $wpdb->prefix . 'wc_order_addresses',
            $wpdb->prefix . 'wc_order_operational_data',
        );

        foreach ( $tables as $table ) {
            if ( self::table_exists( $table ) ) {
                return true;
            }
        }

        return false;
    }

    public static function action_scheduler_tables_available() {
        global $wpdb;

        return self::table_exists( $wpdb->prefix . 'actionscheduler_actions' )
            && self::table_exists( $wpdb->prefix . 'actionscheduler_logs' );
    }

    private static function table_exists( $table ) {
        global $wpdb;

        if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
            return false;
        }

        if ( array_key_exists( $table, self::$table_exists_cache ) ) {
            return self::$table_exists_cache[ $table ];
        }

        self::$table_exists_cache[ $table ] = $table === $wpdb->get_var(
            $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) )
        );

        return self::$table_exists_cache[ $table ];
    }
}
