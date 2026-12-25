<?php
defined('ABSPATH') || exit;
/**
 * The public-facing functionality of the plugin.
 *
 * This is where we examine the buffer and implement 
 * all of the performance optimization features
 *
 ****************************************/

class AssistKit_SOT_Public
{
    private $plugin_name;
    private $version;
    
    public function __construct( $plugin_name, $version )
    {
        $this->plugin_name = $plugin_name;
        $this->version = $version;
    }

   
    /** Respect other plugins' choices when this setting is off. */
    public static function assistkit_sot_random_redirects( $enabled )
    {
        return $enabled && ! get_option( 'assistkit_sot_disable_random_redirects', 0 );
    }

    /** The add_option hook passes the option name instead of its previous value. */
    public static function assistkit_sot_refresh_random_rules( $previous, $current )
    {
        if ( 'assistkit_sot_disable_random_redirects' === $previous ) {
            $previous = false;
        }
        if ( (bool) $previous !== (bool) $current ) {
            flush_rewrite_rules( false );
        }
    }

    /**
     * Mediaelement CSS and JS Removal
     *
     *********************/
    public function assistkit_sot_remove_mediaelement()
    {
        if ( is_admin() || ( is_user_logged_in() && current_user_can( 'manage_options' ) ) ) {
            return;
        }
        
        $remove_mediaelement = get_option( 'assistkit_sot_mediaelement', 0 );

        if ( $remove_mediaelement ) {

            wp_deregister_script( 'wp-mediaelement' );
			wp_deregister_script( 'mediaelement' );
            
			wp_deregister_style( 'wp-mediaelement' );
            wp_deregister_style( 'mediaelement' );
        }
    }

    /**
     * Disable various WordPress defaults
     *
     * @access public
     *********************/  
    public function assistkit_sot_disable_wordpress_defaults()
    {       
        if ( get_option( 'assistkit_sot_disable_rss_feeds', 0 ) ) {
            $this->assistkit_sot_disable_rss_feeds();
        }

        if ( get_option( 'assistkit_sot_remove_header_bloat', 0 ) ) {
            $this->assistkit_sot_remove_unused_header_bloat();
        }

        if ( get_option( 'assistkit_sot_disable_embeds', 0 ) ) {
            $this->assistkit_sot_disable_wordpress_embeds();
        }

        if ( get_option( 'assistkit_sot_hide_wp_version', 0 ) ) {
            $this->assistkit_sot_hide_wordpress_version();
        }

        if ( is_admin() || ( is_user_logged_in() && current_user_can( 'manage_options' ) ) ) {
            return;
        }

        if ( get_option( 'assistkit_sot_disable_emoji', 0 ) ) {

            add_filter( 'emoji_svg_url', '__return_false' );
            add_filter( 'tiny_mce_plugins', 'disable_emojis_tinymce' );

            remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
            remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
            remove_action( 'wp_print_styles', 'print_emoji_styles' );
            remove_action( 'admin_print_styles', 'print_emoji_styles' );
            remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
            remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
            remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );

        }

        if ( get_option( 'assistkit_sot_disable_rest_api', 0 ) ) {
            remove_action( 'template_redirect', 'rest_output_link_header', 11, 0 );
            remove_action( 'wp_head', 'rest_output_link_wp_head' );
            add_filter( 'rest_authentication_errors', array( $this, 'assistkit_sot_disable_rest_api_for_guests' ) );
        }

		$this->assistkit_sot_remove_mediaelement();

        if ( get_option( 'assistkit_sot_disable_gutenberg', 0 ) ) {
			
			add_filter('use_block_editor_for_post', '__return_false');
			
            add_action( 'wp_enqueue_scripts', function() {
                // Remove CSS on the front end.
                wp_dequeue_style( 'wp-block-library' );
                wp_dequeue_style('wc-block-style');

                // Remove Gutenberg theme.
                wp_dequeue_style( 'wp-block-library-theme' );

                // Remove inline global CSS on the front end.
                wp_dequeue_style( 'global-styles' );				

            }, 20 );
        }

        if ( get_option( 'assistkit_sot_remove_dashicons', 0 ) ) {
            add_action( 'wp_print_styles', function () {

                if ( !is_admin_bar_showing() && !is_customize_preview() ) {

                    wp_dequeue_style('dashicons');
                    wp_deregister_style('dashicons');
                }
            }, 20 );
        }

        if ( get_option( 'assistkit_sot_disable_comment_reply_script', 0 ) || get_option( 'assistkit_sot_disable_comments', 0 ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'assistkit_sot_disable_comment_reply_script' ), 20 );
        }
		
		if ( get_option( 'assistkit_sot_disable_xmlrpc', 0 ) ) {
			add_filter('xmlrpc_enabled', '__return_false');
		}

        if ( get_option( 'assistkit_sot_disable_user_enumeration', 0 ) ) {
            add_filter('rest_request_before_callbacks', function ($response, $handler, $request) {

                $route = $request->get_route(); // e.g. "/wp/v2/users" or "/wp/v2/users/1"

                // Match the collection and individual user routes
                if (
                    $route === '/wp/v2/users' ||
                    strpos($route, '/wp/v2/users/') === 0
                ) {
                    // Only allow users who can list users (admins by default)
                    if (! current_user_can('list_users')) {
                        return new WP_Error(
                            'rest_forbidden',
                            __( 'Sorry, you are not allowed to access users via the REST API.', 'assistkit-site-optimizer-toolkit' ),
                            array('status' => rest_authorization_required_code())
                        );
                    }
                }

                return $response;
            }, 10, 3);
        }


        if ( get_option( 'assistkit_sot_disable_self_pingbacks', 0 ) ) {
            add_action( 'pre_ping', array( $this, 'assistkit_sot_disable_self_pingbacks' ) );
        }

        if ( get_option( 'assistkit_sot_disable_woocommerce_scripts', 0 ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'assistkit_sot_disable_woocommerce_scripts_outside_shop' ), 99 );
        }

        if ( get_option( 'assistkit_sot_optimize_heartbeat', 0 ) ) {
            add_action( 'wp_enqueue_scripts', array( $this, 'assistkit_sot_disable_frontend_heartbeat' ), 99 );
        }

        if ( get_option( 'assistkit_sot_disable_author_archives', 0 ) ) {
            add_action( 'template_redirect', array( $this, 'assistkit_sot_disable_author_archives' ) );
        }

        if ( get_option( 'assistkit_sot_hide_login_errors', 0 ) ) {
            add_filter( 'login_errors', array( $this, 'assistkit_sot_hide_login_error_details' ) );
        }

        if ( get_option( 'assistkit_sot_disable_application_passwords', 0 ) ) {
            add_filter( 'wp_is_application_passwords_available', '__return_false' );
        }
    }

 
    /**
     * Determine whether a plugin is active without requiring admin-only helpers.
     *
     * @param string $plugin_file Plugin file relative to the plugins directory.
     * @return bool
     */
    private function assistkit_sot_is_plugin_active( $plugin_file )
    {
        $plugin_file    = sanitize_text_field( $plugin_file );
        $active_plugins = (array) get_option( 'active_plugins', array() );

        if ( in_array( $plugin_file, $active_plugins, true ) ) {
            return true;
        }

        if ( is_multisite() ) {
            $network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
            return isset( $network_plugins[ $plugin_file ] );
        }

        return false;
    }

    /**
     * Get the current REST route from pretty permalinks or rest_route requests.
     *
     * @return string
     */
    private function assistkit_sot_get_current_rest_route()
    {
        $route = get_query_var( 'rest_route' );

        if ( '' === $route ) {
            $rest_route = filter_input( INPUT_GET, 'rest_route', FILTER_UNSAFE_RAW );

            if ( is_string( $rest_route ) && '' !== $rest_route ) {
                $route = sanitize_text_field( wp_unslash( $rest_route ) );
            }
        }

        if ( '' === $route && isset( $_SERVER['REQUEST_URI'] ) ) {
            $request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
            $path        = wp_parse_url( $request_uri, PHP_URL_PATH );
            $prefix      = '/' . trim( rest_get_url_prefix(), '/' ) . '/';

            if ( is_string( $path ) ) {
                $position = strpos( $path, $prefix );

                if ( false !== $position ) {
                    $route = substr( $path, $position + strlen( $prefix ) - 1 );
                }
            }
        }

        $route = '/' . ltrim( (string) $route, '/' );

        return untrailingslashit( $route );
    }

    /**
     * Build a compatibility allowlist for public REST routes used by common plugins.
     *
     * @param string $route Current REST route.
     * @return array
     */
    private function assistkit_sot_get_rest_api_allowed_route_prefixes( $route = '' )
    {
        $known_plugins = array(
            array(
                'plugins' => array( 'contact-form-7/wp-contact-form-7.php' ),
                'routes'  => array( '/contact-form-7/v1' ),
            ),
            array(
                'plugins' => array( 'woocommerce/woocommerce.php' ),
                'routes'  => array( '/wc/store', '/wc/store/v1', '/wc/v1', '/wc/v2', '/wc/v3', '/wc/v4' ),
            ),
            array(
                'plugins' => array( 'jetpack/jetpack.php' ),
                'routes'  => array( '/jetpack/v4', '/wpcom/v2' ),
            ),
            array(
                'plugins' => array( 'wpforms-lite/wpforms.php', 'wpforms/wpforms.php' ),
                'routes'  => array( '/wpforms/v1' ),
            ),
            array(
                'plugins' => array( 'gravityforms/gravityforms.php' ),
                'routes'  => array( '/gf/v2' ),
            ),
            array(
                'plugins' => array( 'formidable/formidable.php', 'formidable-pro/formidable-pro.php' ),
                'routes'  => array( '/frm/v2' ),
            ),
            array(
                'plugins' => array( 'fluentform/fluentform.php', 'fluentformpro/fluentformpro.php' ),
                'routes'  => array( '/fluentform/v1' ),
            ),
            array(
                'plugins' => array( 'ninja-forms/ninja-forms.php' ),
                'routes'  => array( '/ninja-forms' ),
            ),
            array(
                'plugins' => array( 'google-site-kit/google-site-kit.php' ),
                'routes'  => array( '/google-site-kit/v1' ),
            ),
            array(
                'plugins' => array( 'wordpress-seo/wp-seo.php', 'wordpress-seo-premium/wp-seo-premium.php' ),
                'routes'  => array( '/yoast/v1' ),
            ),
            array(
                'plugins' => array( 'seo-by-rank-math/rank-math.php', 'seo-by-rank-math-pro/rank-math-pro.php' ),
                'routes'  => array( '/rankmath/v1' ),
            ),
            array(
                'plugins' => array( 'all-in-one-seo-pack/all_in_one_seo_pack.php', 'all-in-one-seo-pack-pro/all_in_one_seo_pack.php' ),
                'routes'  => array( '/aioseo/v1' ),
            ),
        );

        $allowed_routes = array();

        foreach ( $known_plugins as $known_plugin ) {
            $is_active = false;

            foreach ( $known_plugin['plugins'] as $plugin_file ) {
                if ( $this->assistkit_sot_is_plugin_active( $plugin_file ) ) {
                    $is_active = true;
                    break;
                }
            }

            if ( $is_active ) {
                $allowed_routes = array_merge( $allowed_routes, $known_plugin['routes'] );
            }
        }

        $allowed_routes = array_values( array_unique( array_map( 'untrailingslashit', $allowed_routes ) ) );

        /**
         * Filter public REST route prefixes allowed while public REST API restriction is enabled.
         *
         * @param array  $allowed_routes Route prefixes such as /contact-form-7/v1.
         * @param string $route          Current REST route.
         */
        return apply_filters( 'assistkit_sot_rest_api_allowed_route_prefixes', $allowed_routes, $route );
    }

    /**
     * Check whether a REST route should remain publicly available.
     *
     * @param string $route Current REST route.
     * @return bool
     */
    private function assistkit_sot_is_rest_route_allowed_for_guests( $route )
    {
        $route = untrailingslashit( '/' . ltrim( (string) $route, '/' ) );

        foreach ( $this->assistkit_sot_get_rest_api_allowed_route_prefixes( $route ) as $allowed_prefix ) {
            $allowed_prefix = untrailingslashit( '/' . ltrim( (string) $allowed_prefix, '/' ) );

            if ( $route === $allowed_prefix || 0 === strpos( $route, $allowed_prefix . '/' ) ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Restrict public REST API access while allowing logged-in users and known compatibility routes.
     *
     * @param WP_Error|null|true $result Existing REST authentication result.
     * @return WP_Error|null|true
     */
    public function assistkit_sot_disable_rest_api_for_guests( $result )
    {
        if ( ! empty( $result ) ) {
            return $result;
        }

        if ( is_user_logged_in() ) {
            return $result;
        }

        $route = $this->assistkit_sot_get_current_rest_route();

        if ( $this->assistkit_sot_is_rest_route_allowed_for_guests( $route ) ) {
            return $result;
        }

        return new WP_Error(
            'rest_forbidden',
            esc_html__( 'Public REST API access is restricted for visitors on this website.', 'assistkit-site-optimizer-toolkit' ),
            array( 'status' => rest_authorization_required_code() )
        );
    }

    /**
     * Disable all RSS and comments feeds.
     *
     * @access public
     *********************/
    public function assistkit_sot_disable_rss_feeds()
    {
        $feed_actions = array(
            'do_feed',
            'do_feed_rdf',
            'do_feed_rss',
            'do_feed_rss2',
            'do_feed_atom',
            'do_feed_rss2_comments',
            'do_feed_atom_comments',
        );

        foreach ( $feed_actions as $feed_action ) {
            add_action( $feed_action, array( $this, 'assistkit_sot_disable_feed_output' ), 1 );
        }

        remove_action( 'wp_head', 'feed_links', 2 );
        remove_action( 'wp_head', 'feed_links_extra', 3 );
    }

    public function assistkit_sot_disable_feed_output()
    {
        wp_die(
            esc_html__( 'RSS feeds are disabled on this website.', 'assistkit-site-optimizer-toolkit' ),
            esc_html__( 'Feeds Disabled', 'assistkit-site-optimizer-toolkit' ),
            array( 'response' => 403 )
        );
    }

    /**
     * Remove common unused WordPress header output.
     *
     * @access public
     *********************/
    public function assistkit_sot_remove_unused_header_bloat()
    {
        remove_action( 'wp_head', 'wp_generator' );
        remove_action( 'wp_head', 'rsd_link' );
        remove_action( 'wp_head', 'wlwmanifest_link' );
        remove_action( 'wp_head', 'wp_shortlink_wp_head' );
        remove_action( 'template_redirect', 'wp_shortlink_header', 11 );
        remove_action( 'wp_head', 'rest_output_link_wp_head' );
        remove_action( 'template_redirect', 'rest_output_link_header', 11 );
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        remove_action( 'wp_head', 'feed_links', 2 );
        remove_action( 'wp_head', 'feed_links_extra', 3 );
        remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10 );
        remove_action( 'wp_head', 'index_rel_link' );
        remove_action( 'wp_head', 'parent_post_rel_link', 10 );
        remove_action( 'wp_head', 'start_post_rel_link', 10 );

        add_filter( 'the_generator', '__return_false' );
    }

    /**
     * Disable WordPress embed discovery output and the wp-embed frontend script.
     *
     * @access public
     *********************/
    public function assistkit_sot_disable_wordpress_embeds()
    {
        remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
        remove_action( 'wp_head', 'wp_oembed_add_host_js' );
        remove_filter( 'oembed_dataparse', 'wp_filter_oembed_result', 10 );
        remove_action( 'rest_api_init', 'wp_oembed_register_route' );
        add_filter( 'embed_oembed_discover', '__return_false' );
        add_action( 'wp_footer', array( $this, 'assistkit_sot_deregister_embed_script' ), 1 );
    }

    /**
     * Deregister the wp-embed script.
     *
     * @access public
     *********************/
    public function assistkit_sot_deregister_embed_script()
    {
        wp_deregister_script( 'wp-embed' );
    }

    /**
     * Remove the comment-reply script on sites that do not use threaded comments.
     *
     * @access public
     *********************/
    public function assistkit_sot_disable_comment_reply_script()
    {
        if ( is_singular() ) {
            wp_dequeue_script( 'comment-reply' );
            wp_deregister_script( 'comment-reply' );
        }
    }

    /**
     * Hide the public WordPress version number.
     *
     * @access public
     *********************/
    public function assistkit_sot_hide_wordpress_version()
    {
        remove_action( 'wp_head', 'wp_generator' );
        add_filter( 'the_generator', '__return_false' );
        add_filter( 'style_loader_src', array( $this, 'assistkit_sot_remove_wp_version_from_asset_url' ), 9999 );
        add_filter( 'script_loader_src', array( $this, 'assistkit_sot_remove_wp_version_from_asset_url' ), 9999 );
    }

    public function assistkit_sot_remove_wp_version_from_asset_url( $src )
    {
        if ( strpos( $src, 'ver=' . get_bloginfo( 'version' ) ) !== false ) {
            $src = remove_query_arg( 'ver', $src );
        }

        return $src;
    }

    /**
     * Prevent WordPress from pinging itself when internal links are added.
     *
     * @access public
     *********************/
    public function assistkit_sot_disable_self_pingbacks( &$links )
    {
        $home = home_url();

        foreach ( $links as $key => $link ) {
            if ( 0 === strpos( $link, $home ) ) {
                unset( $links[ $key ] );
            }
        }
    }

    /**
     * Disable common WooCommerce scripts outside WooCommerce pages.
     *
     * @access public
     *********************/
    public function assistkit_sot_disable_woocommerce_scripts_outside_shop()
    {
        if ( is_admin() || ! class_exists( 'WooCommerce' ) ) {
            return;
        }

        $is_woocommerce_page = false;

        if ( function_exists( 'is_woocommerce' ) && is_woocommerce() ) {
            $is_woocommerce_page = true;
        }

        if ( function_exists( 'is_cart' ) && is_cart() ) {
            $is_woocommerce_page = true;
        }

        if ( function_exists( 'is_checkout' ) && is_checkout() ) {
            $is_woocommerce_page = true;
        }

        if ( function_exists( 'is_account_page' ) && is_account_page() ) {
            $is_woocommerce_page = true;
        }

        if ( $is_woocommerce_page ) {
            return;
        }

        $scripts = array(
            'wc-cart-fragments',
            'woocommerce',
            'wc-add-to-cart',
            'wc-add-to-cart-variation',
            'wc-single-product',
            'wc-checkout',
            'wc-cart',
            'wc-credit-card-form',
            'selectWoo',
        );

        foreach ( $scripts as $script ) {
            wp_dequeue_script( $script );
            wp_deregister_script( $script );
        }
    }

    /**
     * Remove unnecessary guest Heartbeat requests without breaking dependencies.
     *
     * @access public
     *********************/
    public function assistkit_sot_disable_frontend_heartbeat()
    {
        if ( ! is_admin() && ! is_user_logged_in() ) {
            // Keep the registration: another script may need Heartbeat as a dependency.
            wp_dequeue_script( 'heartbeat' );
        }
    }

    /**
     * Disable author archive pages to reduce user exposure.
     *
     * @access public
     *********************/
    public function assistkit_sot_disable_author_archives()
    {
        if ( is_author() ) {
            wp_safe_redirect( home_url(), 301 );
            exit;
        }
    }

    /**
     * Replace detailed login errors with a generic message.
     *
     * @access public
     *********************/
    public function assistkit_sot_hide_login_error_details()
    {
        return esc_html__( 'Invalid login details. Please check your username and password and try again.', 'assistkit-site-optimizer-toolkit' );
    }



    /**
     * Remove JQuery migrate
     *
     *********************/

    public function assistkit_sot_disable_jquery_migrate( $scripts )
    {        
        if ( is_admin() || ( is_user_logged_in() && current_user_can( 'manage_options' ) ) ) {
            return;
        }

        if ( get_option( 'assistkit_sot_remove_jquery_migrate', 0 ) ) {
            if ( isset( $scripts->registered['jquery'] ) ) {
                $script = $scripts->registered['jquery'];
                
                if ( ! empty( $script->deps ) ) { // Check whether the script has any dependencies
                    $script->deps = array_diff( $script->deps, array( 'jquery-migrate') );
                }
            }
        }
    }	


    /**
     * Enqueue minimalCSS scripts
     *
     ********************/
    public function assistkit_sot_enqueue_public_scripts( $hook )
    {
        if ( is_admin() ) {
            return;
        }

        if ( is_user_logged_in() && current_user_can( 'manage_options' )  ) {

            wp_set_script_translations( $this->plugin_name, 'assistkit-site-optimizer-toolkit' );
        }		
    }

}
