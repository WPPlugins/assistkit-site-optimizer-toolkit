<?php
/**
 * AssistKit diagnostics runner.
 *
 * @package AssistKit_SOT
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs read-only WordPress environment and Site Health checks.
 */
class AssistKit_SOT_Diagnostics {

    /**
     * Cached results transient key.
     */
    const CACHE_KEY = 'assistkit_sot_diagnostics_results';

    /**
     * Cache lifetime in seconds.
     */
    const CACHE_TTL = 600;

    /**
     * Cached result schema version.
     */
    const CACHE_SCHEMA_VERSION = 6;

    /**
     * Return cached diagnostics when available.
     *
     * @return array<string, mixed>|false
     */
    public static function get_cached_results() {
        $cached = get_transient( self::CACHE_KEY );

        if ( ! is_array( $cached ) ) {
            return false;
        }

        if ( ! isset( $cached['schema_version'] ) || self::CACHE_SCHEMA_VERSION !== (int) $cached['schema_version'] ) {
            return false;
        }

        return $cached;
    }

    /**
     * Clear cached diagnostics.
     *
     * @return void
     */
    public static function clear_cache() {
        delete_transient( self::CACHE_KEY );
    }

    /**
     * Run all diagnostics.
     *
     * @return array<string, mixed>
     */
    public static function run() {
        $started_at = microtime( true );
        $results    = array();
        $site_health = self::get_site_health_instance();

        $results[] = self::get_address_configuration_result();
        $results[] = self::get_https_result();
        $results[] = self::get_search_visibility_result();
        $results[] = self::get_environment_result();
        $results[] = self::get_debug_result();

        $results[] = self::run_site_health_test(
            $site_health,
            'get_test_rest_availability',
            'rest_api',
            'connectivity',
            __( 'REST API availability', 'assistkit-site-optimizer-toolkit' ),
            __( 'WordPress could not run the REST API test on this installation.', 'assistkit-site-optimizer-toolkit' )
        );
        $results[] = self::run_site_health_test(
            $site_health,
            'get_test_loopback_requests',
            'loopback_requests',
            'connectivity',
            __( 'Loopback requests', 'assistkit-site-optimizer-toolkit' ),
            __( 'WordPress could not run the loopback request test on this installation.', 'assistkit-site-optimizer-toolkit' )
        );
        $results[] = self::run_site_health_test(
            $site_health,
            'get_test_dotorg_communication',
            'wordpress_org_communication',
            'connectivity',
            __( 'WordPress.org communication', 'assistkit-site-optimizer-toolkit' ),
            __( 'WordPress could not run the WordPress.org communication test on this installation.', 'assistkit-site-optimizer-toolkit' )
        );
        $results[] = self::get_outbound_http_result();

        $background_test = self::run_site_health_test(
            $site_health,
            'get_test_background_updates',
            'background_updates',
            'updates_scheduling',
            __( 'Background updates', 'assistkit-site-optimizer-toolkit' ),
            __( 'WordPress could not run the background update test on this installation.', 'assistkit-site-optimizer-toolkit' )
        );
        $background_policy = AssistKit_SOT_Update_Diagnostics::background();
        if ( 'ok' !== $background_policy['state'] ) {
            // Retain any separate failure or warning from Site Health in the details.
            $background_test['label']        = __( 'Background updates', 'assistkit-site-optimizer-toolkit' );
            $background_test['summary']      = $background_policy['note'];
            $background_test['action_url']   = admin_url( 'admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-system' );
            $background_test['action_label'] = __( 'Review update policy', 'assistkit-site-optimizer-toolkit' );
            if ( 'good' === $background_test['status'] ) {
                $background_test['status'] = 'informational';
            }
        }
        $results[] = $background_test;
        $results[] = self::run_site_health_test(
            $site_health,
            'get_test_scheduled_events',
            'scheduled_events',
            'updates_scheduling',
            __( 'Scheduled events', 'assistkit-site-optimizer-toolkit' ),
            __( 'WordPress could not run the scheduled events test on this installation.', 'assistkit-site-optimizer-toolkit' )
        );
        $results[] = self::get_cron_configuration_result();
        if ( class_exists( 'AssistKit_SOT_Scheduled_Task_Health' ) ) {
            $results[] = AssistKit_SOT_Scheduled_Task_Health::get_diagnostic_result();
        }
        $results[] = self::get_update_failure_result();
        $results[] = AssistKit_SOT_Update_Diagnostics::get_diagnostic_result();

        $results[] = self::get_page_cache_result( $site_health );
        $results[] = self::get_object_cache_result( $site_health );
        $results[] = self::get_php_memory_result();
        $results[] = self::get_wordpress_memory_result();
        $results[] = self::run_site_health_test(
            $site_health,
            'get_test_sql_server',
            'database_server',
            'performance_environment',
            __( 'Database server version', 'assistkit-site-optimizer-toolkit' ),
            __( 'WordPress could not run the database server test on this installation.', 'assistkit-site-optimizer-toolkit' )
        );
        if ( class_exists( 'AssistKit_SOT_Database_Table_Optimizer' ) ) {
            $results[] = AssistKit_SOT_Database_Table_Optimizer::get_diagnostic_result();
        }
        $results[] = AssistKit_SOT_Database_Growth::get_diagnostic_result();
        $results[] = self::get_max_upload_size_result();
        $results[] = self::get_max_post_size_result();
        $results[] = self::get_max_execution_time_result();
        $results[] = self::get_max_input_time_result();
        $results[] = self::get_max_input_vars_result();

        $results = array_values(
            array_filter(
                $results,
                static function ( $result ) {
                    return is_array( $result ) && ! empty( $result['id'] );
                }
            )
        );

        $counts = array(
            'good'          => 0,
            'informational' => 0,
            'recommended'   => 0,
            'critical'      => 0,
            'unavailable'   => 0,
        );

        foreach ( $results as $result ) {
            $status = isset( $result['status'] ) ? $result['status'] : 'unavailable';

            if ( isset( $counts[ $status ] ) ) {
                ++$counts[ $status ];
            }
        }

        $checked_at = time();
        $payload    = array(
            'schema_version' => self::CACHE_SCHEMA_VERSION,
            'checked_at'     => $checked_at,
            'checked_label'  => wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $checked_at ),
            'duration'       => round( microtime( true ) - $started_at, 2 ),
            'counts'         => $counts,
            'results'        => $results,
        );

        set_transient( self::CACHE_KEY, $payload, self::CACHE_TTL );

        return $payload;
    }

    /**
     * Load and return the WordPress Site Health instance.
     *
     * @return WP_Site_Health|null
     */
    private static function get_site_health_instance() {
        if ( ! class_exists( 'WP_Site_Health' ) ) {
            $class_file = ABSPATH . 'wp-admin/includes/class-wp-site-health.php';

            if ( file_exists( $class_file ) ) {
                require_once $class_file;
            }
        }

        if ( ! class_exists( 'WP_Site_Health' ) ) {
            return null;
        }

        return WP_Site_Health::get_instance();
    }

    /**
     * Run a WordPress Site Health test and normalize its response.
     *
     * @param WP_Site_Health|null $site_health Site Health instance.
     * @param string              $method      Method name.
     * @param string              $id          AssistKit result ID.
     * @param string              $group       AssistKit result group.
     * @param string              $fallback_label Fallback label.
     * @param string              $unavailable_summary Unavailable summary.
     * @return array<string, string>
     */
    private static function run_site_health_test( $site_health, $method, $id, $group, $fallback_label, $unavailable_summary ) {
        if ( ! $site_health || ! method_exists( $site_health, $method ) ) {
            return self::make_result(
                $id,
                $group,
                $fallback_label,
                'unavailable',
                $unavailable_summary
            );
        }

        try {
            $raw = call_user_func( array( $site_health, $method ) );
        } catch ( Throwable $throwable ) {
            return self::make_result(
                $id,
                $group,
                $fallback_label,
                'unavailable',
                $unavailable_summary,
                $throwable->getMessage()
            );
        }

        if ( ! is_array( $raw ) ) {
            return self::make_result(
                $id,
                $group,
                $fallback_label,
                'unavailable',
                $unavailable_summary
            );
        }

        $status  = self::normalize_status( isset( $raw['status'] ) ? $raw['status'] : 'unavailable' );
        $label   = ! empty( $raw['label'] ) ? wp_strip_all_tags( $raw['label'] ) : $fallback_label;
        $details = ! empty( $raw['description'] ) ? self::clean_text( $raw['description'] ) : '';

        return self::make_result(
            $id,
            $group,
            $label,
            $status,
            self::get_site_health_summary( $id, $status, $label ),
            $details
        );
    }

    /**
     * Provide concise AssistKit summaries for core Site Health test results.
     *
     * @param string $id Result ID.
     * @param string $status Result status.
     * @param string $label Core test label.
     * @return string
     */
    private static function get_site_health_summary( $id, $status, $label ) {
        $summaries = array(
            'rest_api' => array(
                'good'        => __( 'The WordPress REST API is responding normally.', 'assistkit-site-optimizer-toolkit' ),
                'recommended' => __( 'The REST API is available but WordPress detected a condition worth reviewing.', 'assistkit-site-optimizer-toolkit' ),
                'critical'    => __( 'The REST API is blocked or not responding correctly, which can affect the block editor and integrations.', 'assistkit-site-optimizer-toolkit' ),
            ),
            'loopback_requests' => array(
                'good'        => __( 'WordPress can make requests back to this website.', 'assistkit-site-optimizer-toolkit' ),
                'recommended' => __( 'Loopback requests are working with a condition that may need review.', 'assistkit-site-optimizer-toolkit' ),
                'critical'    => __( 'WordPress cannot reliably call back to this website, which may affect WP-Cron and scheduled tasks.', 'assistkit-site-optimizer-toolkit' ),
            ),
            'wordpress_org_communication' => array(
                'good'        => __( 'The site can reach WordPress.org for update and installation services.', 'assistkit-site-optimizer-toolkit' ),
                'recommended' => __( 'Communication with WordPress.org may be restricted.', 'assistkit-site-optimizer-toolkit' ),
                'critical'    => __( 'The site cannot reach WordPress.org, so update checks and installations may fail.', 'assistkit-site-optimizer-toolkit' ),
            ),
            'background_updates' => array(
                'good'        => __( 'WordPress background updates appear able to run.', 'assistkit-site-optimizer-toolkit' ),
                'recommended' => __( 'Background updates may not be working as expected.', 'assistkit-site-optimizer-toolkit' ),
                'critical'    => __( 'WordPress detected a condition that prevents reliable background updates.', 'assistkit-site-optimizer-toolkit' ),
            ),
            'scheduled_events' => array(
                'good'        => __( 'Scheduled WordPress events are running on time.', 'assistkit-site-optimizer-toolkit' ),
                'recommended' => __( 'At least one scheduled event is late or failed to run.', 'assistkit-site-optimizer-toolkit' ),
                'critical'    => __( 'WordPress could not reliably inspect or run scheduled events.', 'assistkit-site-optimizer-toolkit' ),
            ),
            'database_server' => array(
                'good'        => __( 'The database server version meets WordPress recommendations.', 'assistkit-site-optimizer-toolkit' ),
                'recommended' => __( 'The database server is supported but an upgrade is recommended.', 'assistkit-site-optimizer-toolkit' ),
                'critical'    => __( 'The database server version is outdated or does not meet WordPress requirements.', 'assistkit-site-optimizer-toolkit' ),
            ),
        );

        if ( isset( $summaries[ $id ][ $status ] ) ) {
            return $summaries[ $id ][ $status ];
        }

        return $label;
    }

    /**
     * Check WordPress and Site Address configuration without treating a difference as an error.
     *
     * @return array<string, string>
     */
    private static function get_address_configuration_result() {
        $home_url = home_url( '/' );
        $site_url = site_url( '/' );
        $home     = wp_parse_url( $home_url );
        $site     = wp_parse_url( $site_url );

        if ( empty( $home['host'] ) || empty( $site['host'] ) ) {
            return self::make_result(
                'address_configuration',
                'site_configuration',
                __( 'WordPress and Site Address configuration', 'assistkit-site-optimizer-toolkit' ),
                'critical',
                __( 'One or both WordPress address values are incomplete or malformed.', 'assistkit-site-optimizer-toolkit' ),
                sprintf(
                    /* translators: 1: Site Address, 2: WordPress Address. */
                    __( 'Site Address: %1$s. WordPress Address: %2$s.', 'assistkit-site-optimizer-toolkit' ),
                    $home_url,
                    $site_url
                )
            );
        }

        $details = sprintf(
            /* translators: 1: Site Address, 2: WordPress Address. */
            __( 'Site Address: %1$s. WordPress Address: %2$s.', 'assistkit-site-optimizer-toolkit' ),
            $home_url,
            $site_url
        );

        if ( untrailingslashit( $home_url ) === untrailingslashit( $site_url ) ) {
            return self::make_result(
                'address_configuration',
                'site_configuration',
                __( 'WordPress and Site Address configuration', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'The public Site Address and WordPress installation address match.', 'assistkit-site-optimizer-toolkit' ),
                $details
            );
        }

        $home_scheme = isset( $home['scheme'] ) ? strtolower( $home['scheme'] ) : '';
        $site_scheme = isset( $site['scheme'] ) ? strtolower( $site['scheme'] ) : '';
        $same_host   = strtolower( $home['host'] ) === strtolower( $site['host'] );

        if ( $same_host && $home_scheme && $site_scheme && $home_scheme !== $site_scheme && ! self::is_development_environment() ) {
            return self::make_result(
                'address_configuration',
                'site_configuration',
                __( 'WordPress and Site Address configuration', 'assistkit-site-optimizer-toolkit' ),
                'recommended',
                __( 'The two addresses use different HTTP/HTTPS schemes. Review this if the difference is not intentional.', 'assistkit-site-optimizer-toolkit' ),
                $details
            );
        }

        return self::make_result(
            'address_configuration',
            'site_configuration',
            __( 'WordPress and Site Address configuration', 'assistkit-site-optimizer-toolkit' ),
            'informational',
            __( 'The public Site Address differs from the WordPress installation address. This can be intentional for subdirectory, headless, or separated frontend configurations.', 'assistkit-site-optimizer-toolkit' ),
            $details
        );
    }

    /**
     * Check HTTPS configuration.
     *
     * @return array<string, string>
     */
    private static function get_https_result() {
        $home_scheme = wp_parse_url( home_url( '/' ), PHP_URL_SCHEME );
        $site_scheme = wp_parse_url( site_url( '/' ), PHP_URL_SCHEME );
        $details     = sprintf(
            /* translators: 1: Site Address scheme, 2: WordPress Address scheme. */
            __( 'Site Address scheme: %1$s. WordPress Address scheme: %2$s.', 'assistkit-site-optimizer-toolkit' ),
            $home_scheme ? strtoupper( $home_scheme ) : __( 'Unknown', 'assistkit-site-optimizer-toolkit' ),
            $site_scheme ? strtoupper( $site_scheme ) : __( 'Unknown', 'assistkit-site-optimizer-toolkit' )
        );

        if ( 'https' === $home_scheme && 'https' === $site_scheme ) {
            return self::make_result(
                'https_status',
                'site_configuration',
                __( 'HTTPS configuration', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'Both the public site and WordPress installation use HTTPS.', 'assistkit-site-optimizer-toolkit' ),
                $details
            );
        }

        if ( self::is_development_environment() ) {
            return self::make_result(
                'https_status',
                'site_configuration',
                __( 'HTTPS configuration', 'assistkit-site-optimizer-toolkit' ),
                'informational',
                __( 'HTTPS is not used for every configured address. This may be expected on a local or development environment.', 'assistkit-site-optimizer-toolkit' ),
                $details
            );
        }

        if ( 'https' === $home_scheme || 'https' === $site_scheme || is_ssl() ) {
            return self::make_result(
                'https_status',
                'site_configuration',
                __( 'HTTPS configuration', 'assistkit-site-optimizer-toolkit' ),
                'recommended',
                __( 'HTTPS is detected, but the configured WordPress addresses are not consistently using it.', 'assistkit-site-optimizer-toolkit' ),
                $details
            );
        }

        return self::make_result(
            'https_status',
            'site_configuration',
            __( 'HTTPS configuration', 'assistkit-site-optimizer-toolkit' ),
            'recommended',
            __( 'The public site is not configured to use HTTPS.', 'assistkit-site-optimizer-toolkit' ),
            $details
        );
    }

    /**
     * Check search engine visibility without treating hidden staging sites as broken.
     *
     * @return array<string, string>
     */
    private static function get_search_visibility_result() {
        $is_public = (bool) get_option( 'blog_public', 1 );

        if ( $is_public ) {
            return self::make_result(
                'search_visibility',
                'site_configuration',
                __( 'Search engine visibility', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'WordPress is configured to allow search engines to index the site.', 'assistkit-site-optimizer-toolkit' ),
                '',
                admin_url( 'options-reading.php' ),
                __( 'Review Reading settings', 'assistkit-site-optimizer-toolkit' )
            );
        }

        return self::make_result(
            'search_visibility',
            'site_configuration',
            __( 'Search engine visibility', 'assistkit-site-optimizer-toolkit' ),
            'informational',
            __( 'WordPress is asking search engines not to index this site. This is often intentional for staging or private websites.', 'assistkit-site-optimizer-toolkit' ),
            '',
            admin_url( 'options-reading.php' ),
            __( 'Review Reading settings', 'assistkit-site-optimizer-toolkit' )
        );
    }

    /**
     * Show the configured environment type.
     *
     * @return array<string, string>
     */
    private static function get_environment_result() {
        $environment = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
        $labels      = array(
            'production'  => __( 'Production', 'assistkit-site-optimizer-toolkit' ),
            'staging'     => __( 'Staging', 'assistkit-site-optimizer-toolkit' ),
            'development' => __( 'Development', 'assistkit-site-optimizer-toolkit' ),
            'local'       => __( 'Local', 'assistkit-site-optimizer-toolkit' ),
        );
        $label = isset( $labels[ $environment ] ) ? $labels[ $environment ] : ucfirst( $environment );

        return self::make_result(
            'environment_type',
            'site_configuration',
            __( 'WordPress environment type', 'assistkit-site-optimizer-toolkit' ),
            'informational',
            sprintf(
                /* translators: %s: WordPress environment type. */
                __( 'The site identifies itself as a %s environment.', 'assistkit-site-optimizer-toolkit' ),
                $label
            )
        );
    }

    /**
     * Check debug configuration.
     *
     * @return array<string, string>
     */
    private static function get_debug_result() {
        $debug_enabled  = defined( 'WP_DEBUG' ) && WP_DEBUG;
        $display_enabled = defined( 'WP_DEBUG_DISPLAY' ) && WP_DEBUG_DISPLAY;
        $log_enabled    = defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG;
        $environment    = function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production';
        $details        = sprintf(
            /* translators: 1: WP_DEBUG state, 2: WP_DEBUG_DISPLAY state, 3: WP_DEBUG_LOG state. */
            __( 'WP_DEBUG: %1$s. WP_DEBUG_DISPLAY: %2$s. WP_DEBUG_LOG: %3$s.', 'assistkit-site-optimizer-toolkit' ),
            $debug_enabled ? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' ),
            $display_enabled ? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' ),
            $log_enabled ? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' )
        );

        if ( ! $debug_enabled ) {
            return self::make_result(
                'debug_configuration',
                'site_configuration',
                __( 'Debug configuration', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'WordPress debugging is disabled.', 'assistkit-site-optimizer-toolkit' ),
                $details
            );
        }

        if ( 'production' === $environment && $display_enabled ) {
            return self::make_result(
                'debug_configuration',
                'site_configuration',
                __( 'Debug configuration', 'assistkit-site-optimizer-toolkit' ),
                'critical',
                __( 'Debug messages may be displayed publicly on a production website.', 'assistkit-site-optimizer-toolkit' ),
                $details
            );
        }

        return self::make_result(
            'debug_configuration',
            'site_configuration',
            __( 'Debug configuration', 'assistkit-site-optimizer-toolkit' ),
            'informational',
            __( 'WordPress debugging is enabled. This may be intentional while troubleshooting or on a non-production environment.', 'assistkit-site-optimizer-toolkit' ),
            $details
        );
    }

    /**
     * Report outbound HTTP restrictions.
     *
     * @return array<string, string>
     */
    private static function get_outbound_http_result() {
        $blocked = defined( 'WP_HTTP_BLOCK_EXTERNAL' ) && WP_HTTP_BLOCK_EXTERNAL;

        if ( ! $blocked ) {
            return self::make_result(
                'outbound_http',
                'connectivity',
                __( 'Outbound HTTP request configuration', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'WordPress is not configured to block outbound HTTP requests.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        $allowed_hosts = defined( 'WP_ACCESSIBLE_HOSTS' ) ? (string) WP_ACCESSIBLE_HOSTS : '';

        return self::make_result(
            'outbound_http',
            'connectivity',
            __( 'Outbound HTTP request configuration', 'assistkit-site-optimizer-toolkit' ),
            'informational',
            __( 'Outbound HTTP requests are restricted by WordPress configuration. This can be intentional when required services are allowlisted.', 'assistkit-site-optimizer-toolkit' ),
            $allowed_hosts
                ? sprintf(
                    /* translators: %s: Allowed outbound host list. */
                    __( 'Allowed hosts: %s', 'assistkit-site-optimizer-toolkit' ),
                    $allowed_hosts
                )
                : __( 'No WP_ACCESSIBLE_HOSTS allowlist is defined.', 'assistkit-site-optimizer-toolkit' )
        );
    }

    /**
     * Report WP-Cron configuration without assuming a disabled visitor cron is broken.
     *
     * @return array<string, string>
     */
    private static function get_cron_configuration_result() {
        $disabled       = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
        $alternate_cron = defined( 'ALTERNATE_WP_CRON' ) && ALTERNATE_WP_CRON;

        if ( $disabled ) {
            return self::make_result(
                'cron_configuration',
                'updates_scheduling',
                __( 'WP-Cron configuration', 'assistkit-site-optimizer-toolkit' ),
                'informational',
                __( 'The built-in visitor-triggered WP-Cron runner is disabled. This is normal when the host or administrator has configured a real server cron job.', 'assistkit-site-optimizer-toolkit' ),
                __( 'AssistKit cannot confirm a server cron job from PHP. Review the Scheduled Events result to see whether tasks are actually running.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        if ( $alternate_cron ) {
            return self::make_result(
                'cron_configuration',
                'updates_scheduling',
                __( 'WP-Cron configuration', 'assistkit-site-optimizer-toolkit' ),
                'informational',
                __( 'WordPress alternate cron mode is enabled.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        return self::make_result(
            'cron_configuration',
            'updates_scheduling',
            __( 'WP-Cron configuration', 'assistkit-site-optimizer-toolkit' ),
            'good',
            __( 'The standard WordPress visitor-triggered cron runner is enabled.', 'assistkit-site-optimizer-toolkit' )
        );
    }

    /**
     * Check whether WordPress has recorded a recent automatic core update failure.
     *
     * @return array<string, string>
     */
    private static function get_update_failure_result() {
        $failure = get_site_option( 'auto_core_update_failed', false );

        if ( empty( $failure ) ) {
            return self::make_result(
                'automatic_update_failures',
                'updates_scheduling',
                __( 'Previous automatic update failures', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'WordPress has not recorded an unresolved automatic core update failure.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        $details = is_scalar( $failure ) ? (string) $failure : wp_json_encode( $failure );

        return self::make_result(
            'automatic_update_failures',
            'updates_scheduling',
            __( 'Previous automatic update failures', 'assistkit-site-optimizer-toolkit' ),
            'recommended',
            __( 'WordPress has stored information about an automatic core update that did not complete successfully.', 'assistkit-site-optimizer-toolkit' ),
            $details,
            admin_url( 'update-core.php' ),
            __( 'Open WordPress Updates', 'assistkit-site-optimizer-toolkit' )
        );
    }

    /**
     * Run the page cache test or provide a WordPress 6.0-compatible fallback.
     *
     * @param WP_Site_Health|null $site_health Site Health instance.
     * @return array<string, string>
     */
    private static function get_page_cache_result( $site_health ) {
        if ( $site_health && method_exists( $site_health, 'get_test_page_cache' ) ) {
            $result = self::run_site_health_test(
                $site_health,
                'get_test_page_cache',
                'page_cache',
                'performance_environment',
                __( 'Page cache', 'assistkit-site-optimizer-toolkit' ),
                __( 'WordPress could not run the page cache test on this installation.', 'assistkit-site-optimizer-toolkit' )
            );

            $result['summary'] = self::get_page_cache_summary( $result['status'] );

            return $result;
        }

        $advanced_cache = file_exists( WP_CONTENT_DIR . '/advanced-cache.php' );
        $wp_cache       = defined( 'WP_CACHE' ) && WP_CACHE;

        if ( $advanced_cache || $wp_cache ) {
            return self::make_result(
                'page_cache',
                'performance_environment',
                __( 'Page cache', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'A page-cache configuration or advanced-cache.php drop-in was detected.', 'assistkit-site-optimizer-toolkit' ),
                __( 'This WordPress version does not include the full Site Health page-cache response-time test.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        return self::make_result(
            'page_cache',
            'performance_environment',
            __( 'Page cache', 'assistkit-site-optimizer-toolkit' ),
            'informational',
            __( 'AssistKit did not detect a standard WordPress page-cache configuration.', 'assistkit-site-optimizer-toolkit' ),
            __( 'An external host or CDN cache may still be active. This WordPress version does not include the full Site Health page-cache test.', 'assistkit-site-optimizer-toolkit' )
        );
    }

    /**
     * Return a concise page cache summary.
     *
     * @param string $status Result status.
     * @return string
     */
    private static function get_page_cache_summary( $status ) {
        if ( 'good' === $status ) {
            return __( 'Page caching is detected and the measured server response is within WordPress recommendations.', 'assistkit-site-optimizer-toolkit' );
        }

        if ( 'critical' === $status ) {
            return __( 'Page caching or server response time needs attention.', 'assistkit-site-optimizer-toolkit' );
        }

        if ( 'recommended' === $status ) {
            return __( 'WordPress could not confirm effective page caching, or the measured result could be improved.', 'assistkit-site-optimizer-toolkit' );
        }

        return __( 'Page-cache information is available for review.', 'assistkit-site-optimizer-toolkit' );
    }

    /**
     * Run the persistent object cache test or provide a compatible fallback.
     *
     * @param WP_Site_Health|null $site_health Site Health instance.
     * @return array<string, string>
     */
    private static function get_object_cache_result( $site_health ) {
        if ( $site_health && method_exists( $site_health, 'get_test_persistent_object_cache' ) ) {
            $result = self::run_site_health_test(
                $site_health,
                'get_test_persistent_object_cache',
                'persistent_object_cache',
                'performance_environment',
                __( 'Persistent object cache', 'assistkit-site-optimizer-toolkit' ),
                __( 'WordPress could not run the persistent object cache test on this installation.', 'assistkit-site-optimizer-toolkit' )
            );

            if ( 'good' === $result['status'] ) {
                $result['summary'] = __( 'A persistent object cache is active, or WordPress does not consider one necessary for this site.', 'assistkit-site-optimizer-toolkit' );
            } elseif ( 'recommended' === $result['status'] ) {
                $result['summary'] = __( 'WordPress recommends a persistent object cache for this site.', 'assistkit-site-optimizer-toolkit' );
            }

            return $result;
        }

        if ( wp_using_ext_object_cache() ) {
            return self::make_result(
                'persistent_object_cache',
                'performance_environment',
                __( 'Persistent object cache', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'WordPress reports that an external persistent object cache is active.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        return self::make_result(
            'persistent_object_cache',
            'performance_environment',
            __( 'Persistent object cache', 'assistkit-site-optimizer-toolkit' ),
            'informational',
            __( 'No external persistent object cache is active. Smaller sites may not require one.', 'assistkit-site-optimizer-toolkit' )
        );
    }

    /**
     * Report the PHP memory limit.
     *
     * @return array<string, string>
     */
    private static function get_php_memory_result() {
        $raw   = ini_get( 'memory_limit' );
        $bytes = self::convert_ini_size_to_bytes( $raw );

        if ( -1 === $bytes ) {
            return self::make_result(
                'php_memory_limit',
                'performance_environment',
                __( 'PHP memory limit', 'assistkit-site-optimizer-toolkit' ),
                'good',
                __( 'PHP does not impose a memory limit on WordPress processes.', 'assistkit-site-optimizer-toolkit' ),
                __( 'PHP memory_limit: Unlimited.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        if ( null === $bytes ) {
            return self::make_result(
                'php_memory_limit',
                'performance_environment',
                __( 'PHP memory limit', 'assistkit-site-optimizer-toolkit' ),
                'unavailable',
                __( 'PHP did not report a usable memory limit.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        if ( $bytes < 128 * MB_IN_BYTES ) {
            $status  = 'recommended';
            $summary = __( 'The PHP memory limit is low and may interrupt updates, imports, backups, or resource-heavy plugins.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $bytes < 256 * MB_IN_BYTES ) {
            $status  = 'informational';
            $summary = __( 'The PHP memory limit is usable, although larger or more complex WordPress sites may benefit from 256 MB or more.', 'assistkit-site-optimizer-toolkit' );
        } else {
            $status  = 'good';
            $summary = __( 'The PHP memory limit is suitable for typical WordPress administration and maintenance tasks.', 'assistkit-site-optimizer-toolkit' );
        }

        return self::make_result(
            'php_memory_limit',
            'performance_environment',
            __( 'PHP memory limit', 'assistkit-site-optimizer-toolkit' ),
            $status,
            $summary,
            sprintf(
                /* translators: %s: PHP memory limit. */
                __( 'PHP memory_limit: %s.', 'assistkit-site-optimizer-toolkit' ),
                size_format( $bytes )
            )
        );
    }

    /**
     * Report the WordPress frontend and administrative memory limits.
     *
     * @return array<string, string>
     */
    private static function get_wordpress_memory_result() {
        $wp_limit       = defined( 'WP_MEMORY_LIMIT' ) ? (string) WP_MEMORY_LIMIT : (string) ini_get( 'memory_limit' );
        $wp_admin_limit = defined( 'WP_MAX_MEMORY_LIMIT' ) ? (string) WP_MAX_MEMORY_LIMIT : $wp_limit;
        $wp_bytes       = self::convert_ini_size_to_bytes( $wp_limit );
        $admin_bytes    = self::convert_ini_size_to_bytes( $wp_admin_limit );

        if ( null === $wp_bytes || null === $admin_bytes ) {
            return self::make_result(
                'wordpress_memory_limit',
                'performance_environment',
                __( 'WordPress memory limit', 'assistkit-site-optimizer-toolkit' ),
                'unavailable',
                __( 'WordPress did not report usable frontend and administrative memory limits.', 'assistkit-site-optimizer-toolkit' )
            );
        }

        $frontend_low = $wp_bytes > 0 && $wp_bytes < 64 * MB_IN_BYTES;
        $admin_low    = $admin_bytes > 0 && $admin_bytes < 128 * MB_IN_BYTES;
        $frontend_mid = $wp_bytes > 0 && $wp_bytes < 128 * MB_IN_BYTES;
        $admin_mid    = $admin_bytes > 0 && $admin_bytes < 256 * MB_IN_BYTES;

        if ( $frontend_low || $admin_low ) {
            $status  = 'recommended';
            $summary = __( 'One or more WordPress memory limits are low and may restrict updates, editors, imports, or larger plugins.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $frontend_mid || $admin_mid ) {
            $status  = 'informational';
            $summary = __( 'The WordPress memory limits are usable, although complex sites may benefit from higher limits.', 'assistkit-site-optimizer-toolkit' );
        } else {
            $status  = 'good';
            $summary = __( 'The WordPress memory limits are suitable for typical frontend and administrative workloads.', 'assistkit-site-optimizer-toolkit' );
        }

        return self::make_result(
            'wordpress_memory_limit',
            'performance_environment',
            __( 'WordPress memory limit', 'assistkit-site-optimizer-toolkit' ),
            $status,
            $summary,
            sprintf(
                /* translators: 1: WordPress frontend memory limit, 2: WordPress administrative memory limit. */
                __( 'WP_MEMORY_LIMIT: %1$s. WP_MAX_MEMORY_LIMIT: %2$s.', 'assistkit-site-optimizer-toolkit' ),
                self::format_limit_bytes( $wp_bytes ),
                self::format_limit_bytes( $admin_bytes )
            )
        );
    }

    /**
     * Report PHP's maximum individual upload size.
     *
     * @return array<string, string>
     */
    private static function get_max_upload_size_result() {
        $raw             = ini_get( 'upload_max_filesize' );
        $bytes           = self::convert_ini_size_to_bytes( $raw );
        $effective       = wp_max_upload_size();
        $uploads_enabled = filter_var( ini_get( 'file_uploads' ), FILTER_VALIDATE_BOOLEAN );

        if ( ! $uploads_enabled ) {
            $status  = 'recommended';
            $summary = __( 'PHP file uploads are disabled, so WordPress cannot accept files through the Media Library or plugin and theme upload screens.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( null === $bytes ) {
            $status  = 'unavailable';
            $summary = __( 'PHP did not report a usable maximum upload size.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( 0 !== $bytes && $bytes < 32 * MB_IN_BYTES ) {
            $status  = 'recommended';
            $summary = __( 'The maximum upload size is low and may block larger media, plugin, theme, backup, or import files.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( 0 !== $bytes && $bytes < 64 * MB_IN_BYTES ) {
            $status  = 'informational';
            $summary = __( 'The maximum upload size is usable, although larger files may exceed it.', 'assistkit-site-optimizer-toolkit' );
        } else {
            $status  = 'good';
            $summary = __( 'The maximum upload size is suitable for typical WordPress media, plugin, and theme uploads.', 'assistkit-site-optimizer-toolkit' );
        }

        return self::make_result(
            'max_upload_size',
            'performance_environment',
            __( 'Max Upload Size', 'assistkit-site-optimizer-toolkit' ),
            $status,
            $summary,
            sprintf(
                /* translators: 1: PHP upload maximum, 2: effective WordPress upload maximum, 3: upload status. */
                __( 'upload_max_filesize: %1$s. Effective WordPress maximum: %2$s. PHP file uploads: %3$s.', 'assistkit-site-optimizer-toolkit' ),
                null === $bytes ? __( 'Not reported', 'assistkit-site-optimizer-toolkit' ) : self::format_limit_bytes( $bytes ),
                $effective > 0 ? size_format( $effective ) : __( 'Unavailable', 'assistkit-site-optimizer-toolkit' ),
                $uploads_enabled ? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' )
            )
        );
    }

    /**
     * Report PHP's maximum POST request size.
     *
     * @return array<string, string>
     */
    private static function get_max_post_size_result() {
        $post_raw     = ini_get( 'post_max_size' );
        $upload_raw   = ini_get( 'upload_max_filesize' );
        $post_bytes   = self::convert_ini_size_to_bytes( $post_raw );
        $upload_bytes = self::convert_ini_size_to_bytes( $upload_raw );

        if ( null === $post_bytes ) {
            $status  = 'unavailable';
            $summary = __( 'PHP did not report a usable maximum POST size.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $post_bytes > 0 && $upload_bytes > 0 && $post_bytes < $upload_bytes ) {
            $status  = 'recommended';
            $summary = __( 'The maximum POST size is lower than the upload limit, so larger uploads may fail before WordPress can process them.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( 0 !== $post_bytes && $post_bytes < 32 * MB_IN_BYTES ) {
            $status  = 'recommended';
            $summary = __( 'The maximum POST size is low and may interrupt larger uploads, imports, or complex form submissions.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( 0 !== $post_bytes && $post_bytes < 64 * MB_IN_BYTES ) {
            $status  = 'informational';
            $summary = __( 'The maximum POST size is usable, although larger uploads or imports may exceed it.', 'assistkit-site-optimizer-toolkit' );
        } else {
            $status  = 'good';
            $summary = __( 'The maximum POST size is suitable for typical WordPress uploads and form submissions.', 'assistkit-site-optimizer-toolkit' );
        }

        return self::make_result(
            'max_post_size',
            'performance_environment',
            __( 'Max Post Size', 'assistkit-site-optimizer-toolkit' ),
            $status,
            $summary,
            sprintf(
                /* translators: 1: maximum POST size, 2: maximum upload size. */
                __( 'post_max_size: %1$s. upload_max_filesize: %2$s.', 'assistkit-site-optimizer-toolkit' ),
                null === $post_bytes ? __( 'Not reported', 'assistkit-site-optimizer-toolkit' ) : self::format_limit_bytes( $post_bytes ),
                null === $upload_bytes ? __( 'Not reported', 'assistkit-site-optimizer-toolkit' ) : self::format_limit_bytes( $upload_bytes )
            )
        );
    }

    /**
     * Report PHP's maximum script execution time.
     *
     * @return array<string, string>
     */
    private static function get_max_execution_time_result() {
        $raw   = ini_get( 'max_execution_time' );
        $value = is_numeric( $raw ) ? (int) $raw : null;

        if ( null === $value ) {
            $status  = 'unavailable';
            $summary = __( 'PHP did not report a maximum execution time.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( 0 === $value ) {
            $status  = 'good';
            $summary = __( 'PHP does not impose a script execution time limit.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $value < 60 ) {
            $status  = 'recommended';
            $summary = __( 'The maximum execution time is low and may interrupt updates, imports, backups, scans, or database maintenance.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $value < 120 ) {
            $status  = 'informational';
            $summary = __( 'The maximum execution time is usable, although longer maintenance or import tasks may exceed it.', 'assistkit-site-optimizer-toolkit' );
        } else {
            $status  = 'good';
            $summary = __( 'The maximum execution time is suitable for typical WordPress maintenance tasks.', 'assistkit-site-optimizer-toolkit' );
        }

        return self::make_result(
            'max_execution_time',
            'performance_environment',
            __( 'Maximum Execution Time', 'assistkit-site-optimizer-toolkit' ),
            $status,
            $summary,
            sprintf(
                /* translators: %s: execution time. */
                __( 'max_execution_time: %s.', 'assistkit-site-optimizer-toolkit' ),
                self::format_seconds_limit( $value )
            )
        );
    }

    /**
     * Report PHP's maximum input parsing time.
     *
     * @return array<string, string>
     */
    private static function get_max_input_time_result() {
        $raw       = ini_get( 'max_input_time' );
        $value     = is_numeric( $raw ) ? (int) $raw : null;
        $exec_raw  = ini_get( 'max_execution_time' );
        $execution = is_numeric( $exec_raw ) ? (int) $exec_raw : null;
        $effective = -1 === $value ? $execution : $value;

        if ( null === $value || ( -1 === $value && null === $execution ) ) {
            $status  = 'unavailable';
            $summary = __( 'PHP did not report a usable maximum input time.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( 0 === $effective ) {
            $status  = 'good';
            $summary = __( 'PHP does not impose an input parsing time limit.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $effective < 60 ) {
            $status  = 'recommended';
            $summary = __( 'The maximum input time is low and may interrupt larger uploads, imports, or complex request processing.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $effective < 120 ) {
            $status  = 'informational';
            $summary = __( 'The maximum input time is usable, although larger imports or request payloads may exceed it.', 'assistkit-site-optimizer-toolkit' );
        } else {
            $status  = 'good';
            $summary = __( 'The maximum input time is suitable for typical WordPress uploads and imports.', 'assistkit-site-optimizer-toolkit' );
        }

        $display = -1 === $value
            ? sprintf(
                /* translators: %s: effective execution time inherited by max_input_time. */
                __( 'Uses max_execution_time (%s)', 'assistkit-site-optimizer-toolkit' ),
                self::format_seconds_limit( $execution )
            )
            : self::format_seconds_limit( $value );

        return self::make_result(
            'max_input_time',
            'performance_environment',
            __( 'Maximum Input Time', 'assistkit-site-optimizer-toolkit' ),
            $status,
            $summary,
            sprintf(
                /* translators: %s: maximum input time. */
                __( 'max_input_time: %s.', 'assistkit-site-optimizer-toolkit' ),
                $display
            )
        );
    }

    /**
     * Report PHP's maximum number of input variables.
     *
     * @return array<string, string>
     */
    private static function get_max_input_vars_result() {
        $raw   = ini_get( 'max_input_vars' );
        $value = is_numeric( $raw ) ? (int) $raw : null;

        if ( null === $value ) {
            $status  = 'unavailable';
            $summary = __( 'PHP did not report a maximum number of input variables.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $value < 1000 ) {
            $status  = 'recommended';
            $summary = __( 'The maximum input variable limit is low and may truncate large menus, complex forms, or extensive settings screens.', 'assistkit-site-optimizer-toolkit' );
        } elseif ( $value < 3000 ) {
            $status  = 'informational';
            $summary = __( 'The maximum input variable limit is usable, although large menus or complex forms may exceed it.', 'assistkit-site-optimizer-toolkit' );
        } else {
            $status  = 'good';
            $summary = __( 'The maximum input variable limit is suitable for typical WordPress settings, forms, and menus.', 'assistkit-site-optimizer-toolkit' );
        }

        return self::make_result(
            'max_input_vars',
            'performance_environment',
            __( 'Maximum Input Vars', 'assistkit-site-optimizer-toolkit' ),
            $status,
            $summary,
            sprintf(
                /* translators: %s: maximum input variable count. */
                __( 'max_input_vars: %s.', 'assistkit-site-optimizer-toolkit' ),
                null === $value ? __( 'Not reported', 'assistkit-site-optimizer-toolkit' ) : number_format_i18n( $value )
            )
        );
    }

    /**
     * Convert a PHP shorthand size value to bytes.
     *
     * @param mixed $raw Raw INI value.
     * @return int|null -1 for unlimited, bytes for a reported limit, or null when unavailable.
     */
    private static function convert_ini_size_to_bytes( $raw ) {
        if ( false === $raw || null === $raw || '' === trim( (string) $raw ) ) {
            return null;
        }

        $raw = trim( (string) $raw );
        if ( '-1' === $raw ) {
            return -1;
        }

        $bytes = wp_convert_hr_to_bytes( $raw );
        return is_numeric( $bytes ) ? (int) $bytes : null;
    }

    /**
     * Format a byte limit for display.
     *
     * @param int $bytes Byte limit.
     * @return string
     */
    private static function format_limit_bytes( $bytes ) {
        if ( -1 === $bytes || 0 === $bytes ) {
            return __( 'Unlimited', 'assistkit-site-optimizer-toolkit' );
        }

        return size_format( $bytes );
    }

    /**
     * Format a time limit for display.
     *
     * @param int|null $seconds Seconds.
     * @return string
     */
    private static function format_seconds_limit( $seconds ) {
        if ( null === $seconds ) {
            return __( 'Not reported', 'assistkit-site-optimizer-toolkit' );
        }
        if ( 0 === $seconds ) {
            return __( 'Unlimited', 'assistkit-site-optimizer-toolkit' );
        }

        return sprintf(
            /* translators: %d: number of seconds. */
            _n( '%d second', '%d seconds', $seconds, 'assistkit-site-optimizer-toolkit' ),
            $seconds
        );
    }

    /**
     * Determine whether this is a local or development environment.
     *
     * @return bool
     */
    private static function is_development_environment() {
        if ( ! function_exists( 'wp_get_environment_type' ) ) {
            return false;
        }

        return in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
    }

    /**
     * Normalize Site Health statuses for AssistKit.
     *
     * @param string $status Raw status.
     * @return string
     */
    private static function normalize_status( $status ) {
        $status = sanitize_key( (string) $status );

        if ( in_array( $status, array( 'good', 'recommended', 'critical' ), true ) ) {
            return $status;
        }

        if ( in_array( $status, array( 'info', 'informational' ), true ) ) {
            return 'informational';
        }

        return 'unavailable';
    }

    /**
     * Convert HTML diagnostic descriptions to compact plain text.
     *
     * @param string $text HTML or plain text.
     * @return string
     */
    private static function clean_text( $text ) {
        $text = preg_replace( '/<(?:br\s*\/?|\/p|\/li|\/div|\/h[1-6])>/i', ' ', (string) $text );
        $text = wp_strip_all_tags( (string) $text, true );
        $text = html_entity_decode( $text, ENT_QUOTES, get_bloginfo( 'charset' ) );
        $text = preg_replace( '/\s+/u', ' ', $text );

        return trim( (string) $text );
    }

    /**
     * Build a normalized diagnostic result.
     *
     * @param string $id Result ID.
     * @param string $group Result group.
     * @param string $label Result label.
     * @param string $status Result status.
     * @param string $summary Short summary.
     * @param string $details Optional technical details.
     * @param string $action_url Optional action URL.
     * @param string $action_label Optional action label.
     * @return array<string, string>
     */
    private static function make_result( $id, $group, $label, $status, $summary, $details = '', $action_url = '', $action_label = '' ) {
        return array(
            'id'           => sanitize_key( $id ),
            'group'        => sanitize_key( $group ),
            'label'        => sanitize_text_field( $label ),
            'status'       => self::normalize_status( $status ),
            'summary'      => sanitize_text_field( $summary ),
            'details'      => self::clean_text( $details ),
            'action_url'   => $action_url ? esc_url_raw( $action_url ) : '',
            'action_label' => sanitize_text_field( $action_label ),
        );
    }
}
