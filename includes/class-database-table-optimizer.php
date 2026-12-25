<?php

defined( 'ABSPATH' ) || exit;

/**
 * Read and maintain WordPress database table storage engines.
 *
 * Only base tables that begin with the WordPress base prefix are exposed.
 * Every write request revalidates the table against the current database
 * metadata before an identifier is added to a maintenance statement.
 */
class AssistKit_SOT_Database_Table_Optimizer {

    const LARGE_TABLE_BYTES = 104857600;

    /**
     * Return the data needed by the Table Optimization tab.
     *
     * @return array<string,mixed>
     */
    public static function get_table_data() {
        $scan           = self::scan_tables();
        $server         = self::get_server_details();
        $tables         = isset( $scan['tables'] ) && is_array( $scan['tables'] ) ? $scan['tables'] : array();
        $innodb_enabled = self::is_innodb_available( $tables );
        $prepared       = array();
        $summary        = array(
            'total_count'  => 0,
            'innodb_count' => 0,
            'myisam_count' => 0,
            'other_count'  => 0,
            'myisam_bytes' => 0,
            'large_count'  => 0,
        );

        foreach ( $tables as $table ) {
            $table = self::prepare_table( $table, $server, $innodb_enabled, true );

            if ( empty( $table['name'] ) ) {
                continue;
            }

            ++$summary['total_count'];

            if ( 'innodb' === strtolower( $table['engine'] ) ) {
                ++$summary['innodb_count'];
            } elseif ( 'myisam' === strtolower( $table['engine'] ) ) {
                ++$summary['myisam_count'];
                $summary['myisam_bytes'] += absint( $table['size'] );

                if ( ! empty( $table['large'] ) ) {
                    ++$summary['large_count'];
                }
            } else {
                ++$summary['other_count'];
            }

            $prepared[] = $table;
        }

        return array(
            'tables'           => $prepared,
            'summary'          => $summary,
            'server'           => $server,
            'innodb_available' => $innodb_enabled,
            'scan_error'       => isset( $scan['error'] ) ? (string) $scan['error'] : '',
            'prefix'           => self::get_table_prefix(),
        );
    }

    /**
     * Render the lightweight shell used before the metadata scan runs.
     *
     * @return void
     */
    public static function render_loading_shell() {
        ?>
        <section class="assistkit-sot-table-manager assistkit-sot-table-manager--loading" data-assistkit-sot-table-loader aria-busy="true">
            <div class="assistkit-sot-table-heading">
                <div>
                    <h2><?php echo esc_html__( 'Table Optimization', 'assistkit-site-optimizer-toolkit' ); ?></h2>
                    <p><?php echo esc_html__( 'Review table engines, optimize WordPress tables manually, and convert eligible MyISAM tables to InnoDB.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                </div>
            </div>
            <div class="assistkit-sot-table-loading" role="status" aria-live="polite">
                <span class="spinner is-active" aria-hidden="true"></span>
                <div>
                    <strong><?php echo esc_html__( 'Checking database tables…', 'assistkit-site-optimizer-toolkit' ); ?></strong>
                    <span><?php echo esc_html__( 'AssistKit is reading table engines, sizes, and index compatibility.', 'assistkit-site-optimizer-toolkit' ); ?></span>
                </div>
            </div>
        </section>
        <?php
    }

    /**
     * Render the complete Table Optimization panel.
     *
     * @param array<string,mixed>|null $data Optional prepared data.
     * @return void
     */
    public static function render_panel( $data = null ) {
        if ( null === $data ) {
            $data = self::get_table_data();
        }

        $tables     = isset( $data['tables'] ) && is_array( $data['tables'] ) ? $data['tables'] : array();
        $summary    = isset( $data['summary'] ) && is_array( $data['summary'] ) ? $data['summary'] : array();
        $server     = isset( $data['server'] ) && is_array( $data['server'] ) ? $data['server'] : array();
        $myisam     = array();
        $eligible   = 0;
        $all_tables = array();

        foreach ( $tables as $table ) {
            if ( empty( $table['name'] ) ) {
                continue;
            }

            $all_tables[] = (string) $table['name'];

            if ( 'myisam' !== strtolower( (string) ( $table['engine'] ?? '' ) ) ) {
                continue;
            }

            $myisam[] = $table;

            if ( ! empty( $table['eligible'] ) ) {
                ++$eligible;
            }
        }
        ?>
        <section class="assistkit-sot-table-manager" data-assistkit-sot-table-manager>
            <div class="assistkit-sot-table-heading">
                <div>
                    <h2><?php echo esc_html__( 'Table Optimization', 'assistkit-site-optimizer-toolkit' ); ?></h2>
                    <p><?php echo esc_html__( 'Review table engines, optimize WordPress tables manually, and convert eligible MyISAM tables to InnoDB.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                </div>
                <?php if ( empty( $data['scan_error'] ) ) : ?>
                    <span class="wpa-sot-status-pill <?php echo ! empty( $summary['myisam_count'] ) ? 'is-warning' : 'is-active'; ?>">
                        <?php echo ! empty( $summary['myisam_count'] ) ? esc_html__( 'Review recommended', 'assistkit-site-optimizer-toolkit' ) : esc_html__( 'All clear', 'assistkit-site-optimizer-toolkit' ); ?>
                    </span>
                <?php endif; ?>
            </div>

            <?php if ( ! empty( $data['scan_error'] ) ) : ?>
                <div class="assistkit-sot-table-notice is-error">
                    <strong><?php echo esc_html__( 'The table scan could not be completed.', 'assistkit-site-optimizer-toolkit' ); ?></strong>
                    <span><?php echo esc_html( $data['scan_error'] ); ?></span>
                    <button type="button" class="button button-secondary" data-wpa-sot-table-refresh><?php echo esc_html__( 'Try Again', 'assistkit-site-optimizer-toolkit' ); ?></button>
                </div>
            <?php else : ?>
                <div class="assistkit-sot-table-summary">
                    <?php self::render_summary_item( __( 'WordPress tables', 'assistkit-site-optimizer-toolkit' ), number_format_i18n( absint( $summary['total_count'] ?? 0 ) ), __( 'Base tables in scope', 'assistkit-site-optimizer-toolkit' ) ); ?>
                    <?php self::render_summary_item( __( 'InnoDB', 'assistkit-site-optimizer-toolkit' ), number_format_i18n( absint( $summary['innodb_count'] ?? 0 ) ), __( 'Transactional engine', 'assistkit-site-optimizer-toolkit' ) ); ?>
                    <?php self::render_summary_item( __( 'MyISAM', 'assistkit-site-optimizer-toolkit' ), number_format_i18n( absint( $summary['myisam_count'] ?? 0 ) ), __( 'Available for review', 'assistkit-site-optimizer-toolkit' ) ); ?>
                    <?php self::render_summary_item( __( 'MyISAM size', 'assistkit-site-optimizer-toolkit' ), size_format( absint( $summary['myisam_bytes'] ?? 0 ), 1 ), __( 'Data and indexes', 'assistkit-site-optimizer-toolkit' ) ); ?>
                </div>

                <div class="assistkit-sot-table-scope-note">
                    <span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
                    <span><?php echo esc_html( sprintf(
                        /* translators: %s: WordPress database prefix. */
                        __( 'Only base tables beginning with the WordPress base prefix %s are included. Views and unrelated tables are excluded.', 'assistkit-site-optimizer-toolkit' ), (string) ( $data['prefix'] ?? '' ) ) ); ?></span>
                </div>

                <section class="assistkit-sot-table-section">
                    <div class="assistkit-sot-table-section-heading">
                        <div>
                            <h3><?php echo esc_html__( 'Optimize Existing Tables', 'assistkit-site-optimizer-toolkit' ); ?></h3>
                            <p><?php echo esc_html__( 'Run OPTIMIZE TABLE manually after substantial deletions or database changes. This action is not included in scheduled cleanup and processes one table at a time.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                        </div>
                        <button type="button" class="button button-secondary wpa-sot-optimize-tables" <?php disabled( empty( $all_tables ) ); ?>>
                            <?php echo esc_html__( 'Optimize WordPress Tables', 'assistkit-site-optimizer-toolkit' ); ?>
                        </button>
                    </div>
                </section>

                <section class="assistkit-sot-table-section assistkit-sot-table-engine-section">
                    <div class="assistkit-sot-table-section-heading">
                        <div>
                            <h3><?php echo esc_html__( 'Storage Engine', 'assistkit-site-optimizer-toolkit' ); ?></h3>
                            <p><?php echo esc_html__( 'InnoDB supports transactions and row-level locking and is the normal choice for modern WordPress tables. Conversion is always manual.', 'assistkit-site-optimizer-toolkit' ); ?></p>
                        </div>
                    </div>

                    <?php if ( empty( $data['innodb_available'] ) ) : ?>
                        <div class="assistkit-sot-table-notice is-error">
                            <strong><?php echo esc_html__( 'InnoDB is not available on this database server.', 'assistkit-site-optimizer-toolkit' ); ?></strong>
                            <span><?php echo esc_html__( 'No conversion will be attempted. Ask the hosting provider to confirm storage engine support.', 'assistkit-site-optimizer-toolkit' ); ?></span>
                        </div>
                    <?php elseif ( empty( $myisam ) ) : ?>
                        <div class="assistkit-sot-table-notice is-success">
                            <strong><?php echo esc_html__( 'No MyISAM tables were found.', 'assistkit-site-optimizer-toolkit' ); ?></strong>
                            <span><?php echo esc_html__( 'All WordPress-prefixed base tables already use InnoDB or another storage engine.', 'assistkit-site-optimizer-toolkit' ); ?></span>
                        </div>
                    <?php else : ?>
                        <div class="assistkit-sot-table-notice is-warning">
                            <strong><?php echo esc_html__( 'Create a current database backup before converting tables.', 'assistkit-site-optimizer-toolkit' ); ?></strong>
                            <span><?php echo esc_html__( 'Conversion may rebuild and temporarily lock each table. Make sure the server has enough free disk space, and run large conversions during a low-traffic period.', 'assistkit-site-optimizer-toolkit' ); ?></span>
                        </div>

                        <?php if ( ! empty( $summary['large_count'] ) ) : ?>
                            <div class="assistkit-sot-table-notice is-warning">
                                <strong><?php echo esc_html( sprintf(
                                    /* translators: %d: Number of large MyISAM tables. */
                                    _n( '%d large MyISAM table detected.', '%d large MyISAM tables detected.', absint( $summary['large_count'] ), 'assistkit-site-optimizer-toolkit' ), absint( $summary['large_count'] ) ) ); ?></strong>
                                <span><?php echo esc_html__( 'Tables of 100 MB or more can take noticeably longer to rebuild.', 'assistkit-site-optimizer-toolkit' ); ?></span>
                            </div>
                        <?php endif; ?>

                        <div class="assistkit-sot-table-engine-actions">
                            <button type="button" class="button button-primary wpa-sot-convert-tables" <?php disabled( 0 === $eligible ); ?>>
                                <?php
                                if ( 0 === $eligible ) {
                                    echo esc_html__( 'No Eligible Tables', 'assistkit-site-optimizer-toolkit' );
                                } else {
                                    echo esc_html(
                                        sprintf(
                                            /* translators: %d: Number of tables eligible for conversion. */
                                            _n( 'Convert %d Table to InnoDB', 'Convert All %d Tables to InnoDB', $eligible, 'assistkit-site-optimizer-toolkit' ),
                                            $eligible
                                        )
                                    );
                                }
                                ?>
                            </button>
                            <span><?php echo esc_html( sprintf(
                                /* translators: %s: Database server and version. */
                                __( 'Database server: %s', 'assistkit-site-optimizer-toolkit' ), (string) ( $server['label'] ?? __( 'Unknown', 'assistkit-site-optimizer-toolkit' ) ) ) ); ?></span>
                        </div>

                        <details class="assistkit-sot-table-details">
                            <summary><?php echo esc_html( sprintf(
                                /* translators: %d: Number of MyISAM tables. */
                                _n( 'Review %d MyISAM table', 'Review %d MyISAM tables', count( $myisam ), 'assistkit-site-optimizer-toolkit' ), count( $myisam ) ) ); ?></summary>
                            <div class="assistkit-sot-table-wrap">
                                <table class="widefat striped assistkit-sot-engine-table">
                                    <thead>
                                        <tr>
                                            <th scope="col" class="assistkit-sot-table-select-column">
                                                <input type="checkbox" class="wpa-sot-table-select-all" aria-label="<?php echo esc_attr__( 'Select all eligible MyISAM tables', 'assistkit-site-optimizer-toolkit' ); ?>" <?php checked( $eligible > 0 ); ?> <?php disabled( 0 === $eligible ); ?>>
                                            </th>
                                            <th scope="col"><?php echo esc_html__( 'Table', 'assistkit-site-optimizer-toolkit' ); ?></th>
                                            <th scope="col"><?php echo esc_html__( 'Rows', 'assistkit-site-optimizer-toolkit' ); ?></th>
                                            <th scope="col"><?php echo esc_html__( 'Size', 'assistkit-site-optimizer-toolkit' ); ?></th>
                                            <th scope="col"><?php echo esc_html__( 'Assessment', 'assistkit-site-optimizer-toolkit' ); ?></th>
                                            <th scope="col"><?php echo esc_html__( 'Status', 'assistkit-site-optimizer-toolkit' ); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ( $myisam as $table ) : ?>
                                            <tr data-wpa-sot-table-row="<?php echo esc_attr( $table['name'] ); ?>">
                                                <td data-label="<?php echo esc_attr__( 'Select', 'assistkit-site-optimizer-toolkit' ); ?>" class="assistkit-sot-table-select-column">
                                                    <input type="checkbox" class="wpa-sot-table-engine-checkbox" value="<?php echo esc_attr( $table['name'] ); ?>" aria-label="<?php echo esc_attr( sprintf(
                                                        /* translators: %s: Database table name. */
                                                        __( 'Select %s', 'assistkit-site-optimizer-toolkit' ), $table['name'] ) ); ?>" <?php checked( ! empty( $table['eligible'] ) ); ?> <?php disabled( empty( $table['eligible'] ) ); ?>>
                                                </td>
                                                <td data-label="<?php echo esc_attr__( 'Table', 'assistkit-site-optimizer-toolkit' ); ?>">
                                                    <code><?php echo esc_html( $table['name'] ); ?></code>
                                                    <?php if ( ! empty( $table['large'] ) ) : ?><span class="assistkit-sot-table-badge is-warning"><?php echo esc_html__( 'Large', 'assistkit-site-optimizer-toolkit' ); ?></span><?php endif; ?>
                                                </td>
                                                <td data-label="<?php echo esc_attr__( 'Rows', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( number_format_i18n( absint( $table['rows'] ) ) ); ?></td>
                                                <td data-label="<?php echo esc_attr__( 'Size', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( $table['size_label'] ); ?></td>
                                                <td data-label="<?php echo esc_attr__( 'Assessment', 'assistkit-site-optimizer-toolkit' ); ?>">
                                                    <span class="assistkit-sot-table-assessment <?php echo esc_attr( $table['assessment_class'] ); ?>"><?php echo esc_html( $table['assessment'] ); ?></span>
                                                </td>
                                                <td data-label="<?php echo esc_attr__( 'Status', 'assistkit-site-optimizer-toolkit' ); ?>"><span class="assistkit-sot-table-row-status" data-wpa-sot-table-status="<?php echo esc_attr( $table['name'] ); ?>"><?php echo esc_html__( 'Ready', 'assistkit-site-optimizer-toolkit' ); ?></span></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    <?php endif; ?>
                </section>

                <div class="assistkit-sot-table-progress" data-wpa-sot-table-progress hidden aria-live="polite">
                    <progress value="0" max="1"></progress>
                    <div>
                        <strong data-wpa-sot-table-progress-title></strong>
                        <span data-wpa-sot-table-progress-message></span>
                    </div>
                    <button type="button" class="button button-secondary" data-wpa-sot-table-refresh hidden><?php echo esc_html__( 'Refresh Table Scan', 'assistkit-site-optimizer-toolkit' ); ?></button>
                </div>

                <div data-wpa-sot-all-tables hidden>
                    <?php foreach ( $all_tables as $table_name ) : ?>
                        <span data-wpa-sot-table-name="<?php echo esc_attr( $table_name ); ?>"></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * Convert one currently verified MyISAM table to InnoDB.
     *
     * @param string $table_name Table name.
     * @return array<string,string>
     */
    public static function convert_table( $table_name ) {
        global $wpdb;

        $table = self::get_table_record( $table_name );

        if ( empty( $table ) ) {
            return self::action_result( 'failed', __( 'The selected table is outside the WordPress table scope or no longer exists.', 'assistkit-site-optimizer-toolkit' ) );
        }

        if ( 'innodb' === strtolower( (string) $table['engine'] ) ) {
            return self::action_result( 'skipped', sprintf(
                /* translators: %s: Database table name. */
                __( '%s already uses InnoDB.', 'assistkit-site-optimizer-toolkit' ), $table['name'] ), 'InnoDB' );
        }

        if ( 'myisam' !== strtolower( (string) $table['engine'] ) ) {
            return self::action_result( 'failed', sprintf(
                /* translators: 1: Table name, 2: existing storage engine. */
                __( '%1$s uses %2$s. Only MyISAM tables can be converted here.', 'assistkit-site-optimizer-toolkit' ), $table['name'], $table['engine'] ), $table['engine'] );
        }

        $server       = self::get_server_details();
        $current_scan = self::scan_tables();
        $prepared     = self::prepare_table( $table, $server, self::is_innodb_available( (array) ( $current_scan['tables'] ?? array() ) ), true );

        if ( empty( $prepared['eligible'] ) ) {
            return self::action_result( 'failed', sprintf(
                /* translators: 1: Table name, 2: reason conversion is unavailable. */
                __( '%1$s was not converted: %2$s', 'assistkit-site-optimizer-toolkit' ), $table['name'], $prepared['assessment'] ), $table['engine'] );
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The identifier is selected from current database metadata and escaped as an identifier.
        $changed = $wpdb->query( 'ALTER TABLE ' . self::quote_identifier( $table['name'] ) . ' ENGINE=InnoDB' );
        $error   = (string) $wpdb->last_error;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

        if ( false === $changed ) {
            return self::action_result( 'failed', self::database_error_message( $table['name'], $error ), $table['engine'] );
        }

        $verified = self::get_table_record( $table['name'] );

        if ( empty( $verified ) || 'innodb' !== strtolower( (string) $verified['engine'] ) ) {
            return self::action_result( 'failed', sprintf(
                /* translators: %s: Database table name. */
                __( '%s could not be verified as InnoDB after the conversion request.', 'assistkit-site-optimizer-toolkit' ), $table['name'] ), $verified['engine'] ?? $table['engine'] );
        }

        if ( class_exists( 'AssistKit_SOT_Diagnostics' ) ) {
            AssistKit_SOT_Diagnostics::clear_cache();
        }

        return self::action_result( 'converted', sprintf(
            /* translators: %s: Database table name. */
            __( '%s was converted to InnoDB.', 'assistkit-site-optimizer-toolkit' ), $table['name'] ), 'InnoDB' );
    }

    /**
     * Optimize one currently verified WordPress base table.
     *
     * @param string $table_name Table name.
     * @return array<string,string>
     */
    public static function optimize_table( $table_name ) {
        global $wpdb;

        $table = self::get_table_record( $table_name );

        if ( empty( $table ) ) {
            return self::action_result( 'failed', __( 'The selected table is outside the WordPress table scope or no longer exists.', 'assistkit-site-optimizer-toolkit' ) );
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The identifier is selected from current database metadata and escaped as an identifier.
        $optimized = $wpdb->query( 'OPTIMIZE TABLE ' . self::quote_identifier( $table['name'] ) );
        $error     = (string) $wpdb->last_error;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

        if ( false === $optimized ) {
            return self::action_result( 'failed', self::database_error_message( $table['name'], $error ), $table['engine'] );
        }

        return self::action_result( 'optimized', sprintf(
            /* translators: %s: Database table name. */
            __( '%s was optimized.', 'assistkit-site-optimizer-toolkit' ), $table['name'] ), $table['engine'] );
    }

    /**
     * Return a Diagnostics Centre result for table engines.
     *
     * @return array<string,string>
     */
    public static function get_diagnostic_result() {
        $scan = self::scan_tables();

        if ( ! empty( $scan['error'] ) ) {
            return array(
                'id'           => 'database_table_engines',
                'group'        => 'performance_environment',
                'label'        => __( 'Database table engines', 'assistkit-site-optimizer-toolkit' ),
                'status'       => 'unavailable',
                'summary'      => __( 'AssistKit could not read the database table engines.', 'assistkit-site-optimizer-toolkit' ),
                'details'      => (string) $scan['error'],
                'action_url'   => '',
                'action_label' => '',
            );
        }

        $count = 0;
        $bytes = 0;

        foreach ( (array) $scan['tables'] as $table ) {
            if ( 'myisam' !== strtolower( (string) ( $table['engine'] ?? '' ) ) ) {
                continue;
            }

            ++$count;
            $bytes += absint( $table['data_length'] ?? 0 ) + absint( $table['index_length'] ?? 0 );
        }

        if ( $count > 0 ) {
            return array(
                'id'           => 'database_table_engines',
                'group'        => 'performance_environment',
                'label'        => __( 'Database table engines', 'assistkit-site-optimizer-toolkit' ),
                'status'       => 'recommended',
                'summary'      => sprintf(
                    /* translators: %d: Number of MyISAM tables. */
                    _n( '%d WordPress table uses MyISAM and is available for review.', '%d WordPress tables use MyISAM and are available for review.', $count, 'assistkit-site-optimizer-toolkit' ), $count ),
                'details'      => sprintf(
                    /* translators: %s: Combined data and index size. */
                    __( 'Combined MyISAM size: %s. Conversion is optional and must be started manually.', 'assistkit-site-optimizer-toolkit' ), size_format( $bytes, 1 ) ),
                'action_url'   => admin_url( 'admin.php?page=assistkit-site-optimizer-toolkit&database_tab=tables#wpa-sot-section-database' ),
                'action_label' => __( 'Review table engines', 'assistkit-site-optimizer-toolkit' ),
            );
        }

        return array(
            'id'           => 'database_table_engines',
            'group'        => 'performance_environment',
            'label'        => __( 'Database table engines', 'assistkit-site-optimizer-toolkit' ),
            'status'       => 'good',
            'summary'      => __( 'No WordPress-prefixed MyISAM base tables were found.', 'assistkit-site-optimizer-toolkit' ),
            'details'      => __( 'No table-engine conversion is currently recommended.', 'assistkit-site-optimizer-toolkit' ),
            'action_url'   => '',
            'action_label' => '',
        );
    }

    /**
     * Read WordPress-prefixed base table metadata.
     *
     * @param bool $site_only Use the current site's narrower prefix during daily monitoring.
     * @return array{tables:array<int,array<string,mixed>>,error:string}
     */
    public static function scan_tables( $site_only = false ) {
        global $wpdb;

        $prefix = $site_only ? (string) $wpdb->prefix : self::get_table_prefix();

        if ( '' === $prefix ) {
            return array(
                'tables' => array(),
                'error'  => __( 'The WordPress database table prefix is unavailable.', 'assistkit-site-optimizer-toolkit' ),
            );
        }

        $pattern = $wpdb->esc_like( $prefix ) . '%';
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only database metadata scan.
        $rows  = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT TABLE_NAME, ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH, TABLE_COLLATION
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_TYPE = 'BASE TABLE'
                    AND TABLE_NAME LIKE %s
                ORDER BY TABLE_NAME ASC",
                $pattern
            ),
            ARRAY_A
        );
        $error = (string) $wpdb->last_error;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if ( is_array( $rows ) && '' === $error ) {
            return array(
                'tables' => self::normalize_table_rows( $rows ),
                'error'  => '',
            );
        }

        // Some managed hosts restrict information_schema while still allowing
        // SHOW TABLE STATUS for the current database.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only fallback metadata scan.
        $fallback_rows  = $wpdb->get_results(
            $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $pattern ),
            ARRAY_A
        );
        $fallback_error = (string) $wpdb->last_error;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if ( is_array( $fallback_rows ) && '' === $fallback_error ) {
            return array(
                'tables' => self::normalize_table_rows( $fallback_rows ),
                'error'  => '',
            );
        }

        return array(
            'tables' => array(),
            'error'  => $fallback_error
                ? sanitize_text_field( $fallback_error )
                : __( 'The database server did not return table metadata.', 'assistkit-site-optimizer-toolkit' ),
        );
    }

    /**
     * Re-read one exact table from current metadata.
     *
     * @param string $table_name Table name.
     * @return array<string,mixed>|null
     */
    private static function get_table_record( $table_name ) {
        global $wpdb;

        $table_name = is_string( $table_name ) ? wp_unslash( $table_name ) : '';
        $prefix     = self::get_table_prefix();

        if ( '' === $prefix || '' === $table_name || strlen( $table_name ) > 64 || 0 !== strpos( $table_name, $prefix ) || false !== strpos( $table_name, "\0" ) ) {
            return null;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only exact metadata validation.
        $row   = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT TABLE_NAME, ENGINE, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH, TABLE_COLLATION
                FROM information_schema.TABLES
                WHERE TABLE_SCHEMA = DATABASE()
                    AND TABLE_TYPE = 'BASE TABLE'
                    AND TABLE_NAME = %s
                LIMIT 1",
                $table_name
            ),
            ARRAY_A
        );
        $error = (string) $wpdb->last_error;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        if ( is_array( $row ) && '' === $error ) {
            $rows = self::normalize_table_rows( array( $row ) );
            return isset( $rows[0] ) ? $rows[0] : null;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only fallback metadata validation.
        $fallback       = $wpdb->get_results(
            $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $table_name ) ),
            ARRAY_A
        );
        $fallback_error = (string) $wpdb->last_error;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = '' === $fallback_error ? self::normalize_table_rows( is_array( $fallback ) ? $fallback : array() ) : array();

        foreach ( $rows as $candidate ) {
            if ( isset( $candidate['name'] ) && $table_name === $candidate['name'] ) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Normalize information_schema and SHOW TABLE STATUS result shapes.
     *
     * @param array<int,array<string,mixed>> $rows Raw rows.
     * @return array<int,array<string,mixed>>
     */
    private static function normalize_table_rows( $rows ) {
        $normalized = array();
        $prefix     = self::get_table_prefix();

        foreach ( $rows as $row ) {
            $name   = isset( $row['TABLE_NAME'] ) ? (string) $row['TABLE_NAME'] : (string) ( $row['Name'] ?? '' );
            $engine = isset( $row['ENGINE'] ) ? (string) $row['ENGINE'] : (string) ( $row['Engine'] ?? '' );

            if ( '' === $name || '' === $engine || 0 !== strpos( $name, $prefix ) ) {
                continue;
            }

            $normalized[] = array(
                'name'         => $name,
                'engine'       => $engine,
                'rows'         => absint( $row['TABLE_ROWS'] ?? $row['Rows'] ?? 0 ),
                'data_length'  => absint( $row['DATA_LENGTH'] ?? $row['Data_length'] ?? 0 ),
                'index_length' => absint( $row['INDEX_LENGTH'] ?? $row['Index_length'] ?? 0 ),
                'collation'    => (string) ( $row['TABLE_COLLATION'] ?? $row['Collation'] ?? '' ),
            );
        }

        usort(
            $normalized,
            static function ( $left, $right ) {
                return strnatcasecmp( (string) $left['name'], (string) $right['name'] );
            }
        );

        return $normalized;
    }

    /**
     * Add display and compatibility fields to one table row.
     *
     * @param array<string,mixed> $table Raw table data.
     * @param array<string,mixed> $server Server details.
     * @param bool                $innodb_enabled Whether InnoDB is available.
     * @param bool                $inspect_indexes Whether to inspect table indexes.
     * @return array<string,mixed>
     */
    private static function prepare_table( $table, $server, $innodb_enabled, $inspect_indexes ) {
        $table['size']       = absint( $table['data_length'] ?? 0 ) + absint( $table['index_length'] ?? 0 );
        $table['size_label'] = size_format( $table['size'], 1 );
        $table['large']      = $table['size'] >= self::LARGE_TABLE_BYTES;
        $table['eligible']   = false;
        $table['assessment'] = __( 'No conversion needed', 'assistkit-site-optimizer-toolkit' );
        $table['assessment_class'] = 'is-neutral';

        if ( 'myisam' !== strtolower( (string) ( $table['engine'] ?? '' ) ) ) {
            return $table;
        }

        $indexes = $inspect_indexes ? self::get_index_details( (string) $table['name'] ) : array(
            'checked'     => false,
            'primary'     => false,
            'fulltext'    => false,
            'spatial'     => false,
        );

        $table['indexes'] = $indexes;

        if ( ! $innodb_enabled ) {
            $table['assessment']       = __( 'InnoDB is unavailable', 'assistkit-site-optimizer-toolkit' );
            $table['assessment_class'] = 'is-warning';
            return $table;
        }

        if ( ! empty( $indexes['fulltext'] ) && ! self::server_supports_innodb_fulltext( $server ) ) {
            $table['assessment']       = __( 'Legacy server cannot preserve FULLTEXT indexes', 'assistkit-site-optimizer-toolkit' );
            $table['assessment_class'] = 'is-warning';
            return $table;
        }

        if ( ! empty( $indexes['spatial'] ) && ! self::server_supports_innodb_spatial( $server ) ) {
            $table['assessment']       = __( 'Legacy server cannot preserve SPATIAL indexes', 'assistkit-site-optimizer-toolkit' );
            $table['assessment_class'] = 'is-warning';
            return $table;
        }

        $table['eligible']         = true;
        $table['assessment_class'] = 'is-positive';

        if ( empty( $indexes['checked'] ) ) {
            $table['assessment']       = __( 'Eligible; server will validate indexes', 'assistkit-site-optimizer-toolkit' );
            $table['assessment_class'] = 'is-neutral';
        } elseif ( empty( $indexes['primary'] ) ) {
            $table['assessment']       = __( 'Eligible; no explicit primary key', 'assistkit-site-optimizer-toolkit' );
            $table['assessment_class'] = 'is-neutral';
        } elseif ( ! empty( $indexes['fulltext'] ) || ! empty( $indexes['spatial'] ) ) {
            $table['assessment'] = __( 'Eligible; compatible special indexes detected', 'assistkit-site-optimizer-toolkit' );
        } else {
            $table['assessment'] = __( 'Eligible', 'assistkit-site-optimizer-toolkit' );
        }

        return $table;
    }

    /**
     * Read primary, full-text, and spatial index types.
     *
     * @param string $table_name Table name selected from metadata.
     * @return array<string,bool>
     */
    private static function get_index_details( $table_name ) {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The identifier came from current database metadata.
        $rows  = $wpdb->get_results( 'SHOW INDEX FROM ' . self::quote_identifier( $table_name ), ARRAY_A );
        $error = (string) $wpdb->last_error;
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

        $details = array(
            'checked'  => is_array( $rows ) && '' === $error,
            'primary'  => false,
            'fulltext' => false,
            'spatial'  => false,
        );

        foreach ( is_array( $rows ) ? $rows : array() as $row ) {
            $key_name   = strtoupper( (string) ( $row['Key_name'] ?? $row['KEY_NAME'] ?? '' ) );
            $index_type = strtoupper( (string) ( $row['Index_type'] ?? $row['INDEX_TYPE'] ?? '' ) );

            if ( 'PRIMARY' === $key_name ) {
                $details['primary'] = true;
            }

            if ( 'FULLTEXT' === $index_type ) {
                $details['fulltext'] = true;
            }

            if ( 'SPATIAL' === $index_type ) {
                $details['spatial'] = true;
            }
        }

        return $details;
    }

    /**
     * Determine whether InnoDB can be used.
     *
     * @param array<int,array<string,mixed>> $tables Current tables.
     * @return bool
     */
    private static function is_innodb_available( $tables ) {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only engine capability check.
        $engines = $wpdb->get_results( 'SHOW ENGINES', ARRAY_A );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        foreach ( is_array( $engines ) ? $engines : array() as $engine ) {
            $name    = strtolower( (string) ( $engine['Engine'] ?? $engine['ENGINE'] ?? '' ) );
            $support = strtoupper( (string) ( $engine['Support'] ?? $engine['SUPPORT'] ?? '' ) );

            if ( 'innodb' === $name && in_array( $support, array( 'YES', 'DEFAULT' ), true ) ) {
                return true;
            }
        }

        // SHOW ENGINES can be restricted on some hosts. An existing InnoDB
        // table is sufficient evidence that the engine is enabled.
        foreach ( $tables as $table ) {
            if ( 'innodb' === strtolower( (string) ( $table['engine'] ?? '' ) ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Return database family and version details.
     *
     * @return array<string,mixed>
     */
    private static function get_server_details() {
        global $wpdb;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only server version check.
        $raw = (string) $wpdb->get_var( 'SELECT VERSION()' );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $mariadb = false !== stripos( $raw, 'mariadb' );
        $version = '0';

        if ( $mariadb && preg_match( '/(\d+\.\d+(?:\.\d+)?)-MariaDB/i', $raw, $matches ) ) {
            $version = $matches[1];
        } elseif ( preg_match( '/(\d+\.\d+(?:\.\d+)?)/', $raw, $matches ) ) {
            $version = $matches[1];
        }

        return array(
            'raw'     => $raw,
            'version' => $version,
            'mariadb' => $mariadb,
            'label'   => trim( ( $mariadb ? 'MariaDB ' : 'MySQL ' ) . ( '0' !== $version ? $version : $raw ) ),
        );
    }

    /**
     * Whether this server can preserve FULLTEXT indexes during conversion.
     *
     * @param array<string,mixed> $server Server details.
     * @return bool
     */
    private static function server_supports_innodb_fulltext( $server ) {
        $minimum = ! empty( $server['mariadb'] ) ? '10.0.5' : '5.6.0';
        return version_compare( (string) ( $server['version'] ?? '0' ), $minimum, '>=' );
    }

    /**
     * Whether this server can preserve SPATIAL indexes during conversion.
     *
     * @param array<string,mixed> $server Server details.
     * @return bool
     */
    private static function server_supports_innodb_spatial( $server ) {
        $minimum = ! empty( $server['mariadb'] ) ? '10.2.2' : '5.7.5';
        return version_compare( (string) ( $server['version'] ?? '0' ), $minimum, '>=' );
    }

    /**
     * Return the WordPress base table prefix.
     *
     * @return string
     */
    private static function get_table_prefix() {
        global $wpdb;
        return ! empty( $wpdb->base_prefix ) ? (string) $wpdb->base_prefix : (string) $wpdb->prefix;
    }

    /**
     * Escape a verified table name as one SQL identifier.
     *
     * @param string $identifier Identifier.
     * @return string
     */
    private static function quote_identifier( $identifier ) {
        return '`' . str_replace( '`', '``', (string) $identifier ) . '`';
    }

    /**
     * Build a consistent action response.
     *
     * @param string $status Status.
     * @param string $message Message.
     * @param string $engine Current engine.
     * @return array<string,string>
     */
    private static function action_result( $status, $message, $engine = '' ) {
        return array(
            'status'  => sanitize_key( $status ),
            'message' => sanitize_text_field( $message ),
            'engine'  => sanitize_text_field( $engine ),
        );
    }

    /**
     * Return a safe database error message for administrators.
     *
     * @param string $table_name Table name.
     * @param string $error Database error.
     * @return string
     */
    private static function database_error_message( $table_name, $error ) {
        $error = sanitize_text_field( $error );

        if ( '' !== $error ) {
            return sprintf(
                /* translators: 1: Table name, 2: database message. */
                __( '%1$s could not be changed. Database response: %2$s', 'assistkit-site-optimizer-toolkit' ), $table_name, $error );
        }

        return sprintf(
            /* translators: %s: Database table name. */
            __( '%s could not be changed by the database server.', 'assistkit-site-optimizer-toolkit' ), $table_name );
    }

    /**
     * Render one summary metric.
     *
     * @param string $label Label.
     * @param string $value Value.
     * @param string $note Note.
     * @return void
     */
    private static function render_summary_item( $label, $value, $note ) {
        ?>
        <div class="assistkit-sot-table-summary-item">
            <span><?php echo esc_html( $label ); ?></span>
            <strong><?php echo esc_html( $value ); ?></strong>
            <small><?php echo esc_html( $note ); ?></small>
        </div>
        <?php
    }
}
