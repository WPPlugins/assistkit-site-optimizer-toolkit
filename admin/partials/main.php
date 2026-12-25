<?php

/**
 * Provide an admin area view for the plugin.
 *
 * This file is used to render the main Site Optimizer settings page.
 */

defined('ABSPATH') || exit;

$assistkit_sot_nonce = AssistKit_SOT_Admin::assistkit_sot_nonce();
$assistkit_sot_options             = AssistKit_SOT_Utils::assistkit_sot_get_current_options();

$assistkit_sot_sections = array(
    'diagnostics'   => array(
        'label'       => esc_html__('Diagnostics Centre', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Run read-only checks across site configuration, connectivity, updates, scheduling, caching, and server resources.', 'assistkit-site-optimizer-toolkit'),
        'custom'      => 'diagnostics',
        'fields'      => array(),
    ),
    'system'        => array(
        'label'       => esc_html__('System', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Review update management, manage maintenance mode, and update the administration email.', 'assistkit-site-optimizer-toolkit'),
        'fields'      => array(
            array(
                'id'          => 'assistkit_sot_update_status',
                'type'        => 'update_status',
                'title'       => esc_html__('Update Management Status', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Check what WordPress can update, what might prevent updates and how the last run went. Select a plugin or theme count to review saved choices.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_admin_email',
                'type'        => 'admin_email',
                'title'       => esc_html__('Administration Email', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Change the WordPress site administration email immediately without requiring the standard confirmation email.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_maintenance_mode',
                'type'        => 'maintenance_mode',
                'title'       => esc_html__('Maintenance Mode', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Temporarily show visitors a maintenance message while administrators can continue working on the site.', 'assistkit-site-optimizer-toolkit'),
            ),
        ),
    ),
    'cron'          => array(
        'label'       => esc_html__('Scheduled Task Health', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Find meaningful WP-Cron and Scheduled Action problems, then optionally expand the technical reference list.', 'assistkit-site-optimizer-toolkit'),
        'fields'      => array(
            array(
                'id'          => 'assistkit_sot_scheduled_task_health',
                'type'        => 'scheduled_task_health',
                'title'       => esc_html__('Scheduled Task Health', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('AssistKit checks scheduled tasks daily and highlights only repeated failures, stalled work, overdue tasks, probable duplicates, callback concerns that need review, and likely leftovers.', 'assistkit-site-optimizer-toolkit'),
            ),
        ),
    ),
    'database'      => array(
        'label'       => esc_html__('Database', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Track database growth, review autoloaded options, clean up old data and manage table storage.', 'assistkit-site-optimizer-toolkit'),
        'custom'      => 'database_optimization',
        'fields'      => array(),
    ),
    'notifications' => array(
        'label'       => esc_html__('Notifications', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Reduce dashboard clutter, admin notices, and selected WordPress notification emails.', 'assistkit-site-optimizer-toolkit'),
        'fields'      => array(
            array(
                'id'          => 'assistkit_sot_hide_dashboard_notifications',
                'type'        => 'checkbox',
                'title'       => esc_html__('Hide Dashboard Update Notifications', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Hide core update notification messages.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_cleanup_admin_dashboard',
                'type'        => 'checkbox',
                'title'       => esc_html__('Cleanup Admin Dashboard', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove default dashboard widgets including the Welcome panel, Quick Draft, WordPress Events and News, At a Glance, Activity, Site Health, and other default dashboard boxes.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_site_health_widget',
                'type'        => 'checkbox',
                'title'       => esc_html__('Remove Site Health Widget', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove the Site Health widget from the dashboard area.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_site_health_menu',
                'type'        => 'checkbox',
                'title'       => esc_html__('Remove Site Health Submenu', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove the Site Health submenu from the Tools menu.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_hide_admin_alerts',
                'type'        => 'checkbox',
                'title'       => esc_html__('Hide Persistent Admin Alerts', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Hide informational notices, success messages, and selected persistent plugin or theme alerts.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_pswd_changed_email',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable "Password Changed" Emails', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Disable email notifications when a user changes their password.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_add_last_updated_column',
                'type'        => 'checkbox',
                'title'       => esc_html__('Add Last Updated Column', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Add a column to Posts and Pages showing the date a post was last updated.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_add_last_login_column',
                'type'        => 'checkbox',
                'title'       => esc_html__('Add Last Login Column', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Add a column to the Users page showing each user\'s last login date.', 'assistkit-site-optimizer-toolkit'),
            ),
        ),
    ),
    'design'        => array(
        'label'       => esc_html__('Design', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Adjust selected WordPress admin and login interface behavior.', 'assistkit-site-optimizer-toolkit'),
        'fields'      => array(
            array(
                'id'          => 'assistkit_sot_language_selector',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Language Selector on Login Page', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Hide the language selector on the login page.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_infinity_scrolling',
                'type'        => 'checkbox',
                'title'       => esc_html__('Enable Media Page Infinity Scrolling', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Replace the "more" button in the Media Library page with infinity scrolling.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_widget_editor',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Block Editor from Managing Widgets', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Prevent the Block editor from managing widgets.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_hide_admin_bar_non_admins',
                'type'        => 'checkbox',
                'title'       => esc_html__('Hide Admin Bar for Non-Admins', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Hide the black WordPress admin bar on the frontend for users who cannot manage site settings. This keeps the frontend cleaner for subscribers, customers, members, and other limited-role users.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_remove_wp_admin_bar_logo',
                'type'        => 'checkbox',
                'title'       => esc_html__('Remove WordPress Logo from Admin Bar', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove the WordPress logo menu from the admin bar. This helps simplify the admin interface without affecting normal WordPress functionality.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_clean_admin_footer',
                'type'        => 'checkbox',
                'title'       => esc_html__('Clean Admin Footer Text', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove the default WordPress footer credit and version text from admin screens. This gives client dashboards a cleaner, less cluttered appearance.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_hide_admin_help_tab',
                'type'        => 'checkbox',
                'title'       => esc_html__('Hide Admin Help Tab', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove the contextual Help tab from WordPress admin screens. This keeps client dashboards simpler while leaving the main admin tools unchanged.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_login_logo_home_link',
                'type'        => 'checkbox',
                'title'       => esc_html__('Link Login Logo to Homepage', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Change the login screen logo link from WordPress.org to your site homepage. This is a small branding improvement for client and business websites.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_login_logo_image_id',
                'type'        => 'image',
                'title'       => esc_html__('Custom Login Logo', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Replace the default WordPress logo on the login screen with an image from the Media Library. The logo uses 200px as a maximum display width with proportional height, so smaller logos are not stretched and larger logos scale down cleanly.', 'assistkit-site-optimizer-toolkit'),
            ),
        ),
    ),
    'security'      => array(
        'label'       => esc_html__('Security', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Monitor privileged user access and harden common WordPress endpoints, editor access, headers, author archives, and Apache/LiteSpeed file access rules.', 'assistkit-site-optimizer-toolkit'),
        'fields'      => array(
            array(
                'id'          => 'assistkit_sot_user_privilege_alerts',
                'type'        => 'privilege_alerts',
                'title'       => esc_html__('User Privilege Alerts', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Automatically email the site administrator when a new or existing account gains permission to manage site settings or install plugins, including changes made by plugins and custom code.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_editor',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Plugin/Theme Editor', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Disable the built-in plugin and theme file editors.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_rest_api',
                'type'        => 'checkbox',
                'title'       => esc_html__('Restrict Public REST API', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Restricts unauthenticated REST API requests while keeping logged-in users and known compatibility endpoints available. Test your forms, checkout, blocks, mobile apps, and integrations after enabling this setting.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_xmlrpc',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable XML RPC', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Disables the legacy XML-RPC endpoint used by older remote publishing tools and some external apps. This can reduce brute-force and pingback abuse, but leave it off if you still use Jetpack, mobile apps, or integrations that require XML-RPC.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_user_enumeration',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable User Enumeration', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Blocks public REST API user listing for visitors who do not have permission to list users. This helps reduce username discovery through common /wp-json/wp/v2/users requests.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_hide_login_errors',
                'type'        => 'checkbox',
                'title'       => esc_html__('Hide Login Error Details', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Replaces detailed login failure messages with a generic notice. This prevents the login screen from revealing whether a username or email address exists.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_application_passwords',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Application Passwords', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Turns off WordPress application passwords for REST API authentication. This is useful on sites that do not connect to external apps, but leave it off if integrations depend on application passwords.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_comments',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Comments', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Close comments and pingbacks sitewide so visitors cannot submit new discussion replies. This is useful for business sites that do not use blog comments and want to reduce spam exposure.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_hide_wp_version',
                'type'        => 'checkbox',
                'title'       => esc_html__('Hide WordPress Version', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove WordPress version output from the site header, feeds, scripts, and styles.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_author_archives',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Author Archives', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Redirect author archive requests to help reduce username exposure and duplicate author archive pages.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_security_headers',
                'type'        => 'checkbox',
                'title'       => esc_html__('Add Security Headers', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Add common security headers including X-Frame-Options, X-Content-Type-Options, Referrer-Policy, and Permissions-Policy.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_prevent_uploads_execution',
                'type'        => 'checkbox',
                'title'       => esc_html__('Prevent Code Execution in Uploads Folder', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Adds an .htaccess rule inside wp-content/uploads to block execution of PHP and other script files. Works on Apache/LiteSpeed servers.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_directory_browsing',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Directory Browsing', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Adds Options -Indexes to the main .htaccess file to prevent visitors from seeing directory file listings. Works on Apache/LiteSpeed servers.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_protect_sensitive_files',
                'type'        => 'checkbox',
                'title'       => esc_html__('Protect Sensitive Files', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Blocks direct access to common sensitive root files such as .htaccess, wp-config.php, readme, license, backup, SQL, archive, log, config, and JSON files. Works on Apache/LiteSpeed servers.', 'assistkit-site-optimizer-toolkit'),
            ),
        ),
    ),
    'performance'   => array(
        'label'       => esc_html__('Performance', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Reduce unnecessary frontend scripts, styles, feeds, and header output.', 'assistkit-site-optimizer-toolkit'),
        'fields'      => array(
            array(
                'id'          => 'assistkit_sot_optimize_heartbeat',
                'type'        => 'checkbox',
                'title'       => esc_html__('Optimize Heartbeat API', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Reduce Heartbeat frequency on other admin screens and unnecessary activity for logged-out visitors. Keep normal Heartbeat behaviour in editors and for logged-in users on the frontend.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_rss_feeds',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable RSS Feeds', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Disable the main WordPress RSS feeds and comments feeds for sites that do not use syndication.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_self_pingbacks',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Self Pingbacks', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Prevent WordPress from creating pingbacks when your site links to its own posts or pages.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_woocommerce_scripts',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable WooCommerce Scripts Outside Shop Pages', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Prevent WooCommerce frontend scripts and styles from loading on non-WooCommerce pages.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_remove_header_bloat',
                'type'        => 'checkbox',
                'title'       => esc_html__('Remove Unused Header Bloat', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove extra WordPress header links such as REST links, oEmbed discovery links, generator output, adjacent post links, and other unused tags.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_embeds',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable WordPress Embeds', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Removes the wp-embed script and oEmbed discovery output used for automatically embedding WordPress posts. This is useful for business sites that do not rely on automatic post embeds.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_comment_reply_script',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Comment Reply Script', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Stops the comment-reply script from loading on the frontend. If comments are disabled globally, this is handled automatically; use this option when comments remain enabled but threaded replies are not needed.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_mediaelement',
                'type'        => 'checkbox',
                'title'       => esc_html__('Remove MediaElement', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('If not using the default [video] or [audio] shortcodes on your site, you can disable the MediaElement feature.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_remove_dashicons',
                'type'        => 'checkbox',
                'title'       => esc_html__('Remove Dashicons Stylesheet', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove the Dashicons stylesheet from the frontend.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_emoji',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable WordPress Emoji', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Disable the loading of the wp-emoji-release.min.js file.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_disable_gutenberg',
                'type'        => 'checkbox',
                'title'       => esc_html__('Disable Gutenberg Scripts', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove Gutenberg block scripts and styles from the frontend.', 'assistkit-site-optimizer-toolkit'),
            ),
            array(
                'id'          => 'assistkit_sot_remove_jquery_migrate',
                'type'        => 'checkbox',
                'title'       => esc_html__('Remove jQuery Migrate Script', 'assistkit-site-optimizer-toolkit'),
                'description' => esc_html__('Remove jQuery Migrate on the frontend for visitors. Older themes and plugins may rely on it. Test forms, menus and checkout after enabling this setting.', 'assistkit-site-optimizer-toolkit'),
            ),
        ),
    ),
);



if ( function_exists( 'wp_is_random_content_redirect_enabled' ) ) {
    $assistkit_sot_sections['performance']['fields'][] = array(
        'id'          => 'assistkit_sot_disable_random_redirects',
        'type'        => 'checkbox',
        'title'       => esc_html__( 'Disable Random Content Redirects', 'assistkit-site-optimizer-toolkit' ),
        'description' => esc_html__( 'Turn off WordPress 7.2 random post redirects, including /random/ and any custom random permalink base. Leave this off if you use random discovery links.', 'assistkit-site-optimizer-toolkit' ),
    );
}

$assistkit_sot_dashboard_icon_files = array(
    'diagnostics'   => 'diagnostic.svg',
    'system'        => 'system.svg',
    'cron'          => 'cron.svg',
    'database'      => 'database.svg',
    'notifications' => 'notifications.svg',
    'design'        => 'design.svg',
    'security'      => 'security.svg',
    'performance'   => 'performance.svg',
    'user-access'   => 'user-access.svg',
);

$assistkit_sot_dashboard_icons = array();
$assistkit_sot_dashboard_icon_dir = dirname(__DIR__) . '/assets/icons/';

foreach ($assistkit_sot_dashboard_icon_files as $assistkit_sot_icon_id => $assistkit_sot_icon_file) {
    $assistkit_sot_icon_path = $assistkit_sot_dashboard_icon_dir . $assistkit_sot_icon_file;

    if (! is_readable($assistkit_sot_icon_path)) {
        continue;
    }

    $assistkit_sot_icon_markup = file_get_contents($assistkit_sot_icon_path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a fixed local plugin asset.

    if (false !== $assistkit_sot_icon_markup) {
        $assistkit_sot_dashboard_icons[$assistkit_sot_icon_id] = $assistkit_sot_icon_markup;
    }
}

$assistkit_sot_section_overview = array(
    'diagnostics'   => array(
        'label'       => esc_html__('Diagnostics Centre', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Check connectivity, scheduled tasks, update services, caching, URLs, HTTPS, and server resources.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-diagnostics'),
        'internal'    => true,
        'action'      => esc_html__('Run diagnostics', 'assistkit-site-optimizer-toolkit'),
    ),
    'system'        => array(
        'label'       => esc_html__('System', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Review updates, manage maintenance mode, and update the administration email.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-system'),
        'internal'    => true,
    ),
    'cron'          => array(
        'label'       => esc_html__('CRON', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Detect problematic scheduled tasks, repeated failures, overdue work, and probable duplicate schedules.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-cron'),
        'internal'    => true,
        'action'      => esc_html__('Review scheduled tasks', 'assistkit-site-optimizer-toolkit'),
    ),
    'database'      => array(
        'label'       => esc_html__('Database', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Control cleanup, review table engines, optimize tables manually, and manage autoloaded options.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-database'),
        'internal'    => true,
    ),
    'notifications' => array(
        'label'       => esc_html__('Notifications', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Reduce dashboard clutter, admin notices, and selected WordPress notification emails.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-notifications'),
        'internal'    => true,
    ),
    'design'        => array(
        'label'       => esc_html__('Design', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Customize selected WordPress admin and login screen behaviour without editing theme files.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-design'),
        'internal'    => true,
    ),
    'security'      => array(
        'label'       => esc_html__('Security', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Monitor privileged user access and harden common WordPress entry points, sensitive files, author archives, comments, and headers.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-security'),
        'internal'    => true,
    ),
    'performance'   => array(
        'label'       => esc_html__('Performance', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Remove unnecessary scripts, feeds, embeds, header output, and other frontend bloat.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-performance'),
        'internal'    => true,
    ),
    'user-access'   => array(
        'label'       => esc_html__('User Access', 'assistkit-site-optimizer-toolkit'),
        'description' => esc_html__('Control which admin menus and plugin areas are visible to selected roles and users.', 'assistkit-site-optimizer-toolkit'),
        'url'         => admin_url('admin.php?page=assistkit-sot-role-access'),
        'internal'    => false,
    ),
);

$assistkit_sot_cron_runner_status = class_exists('AssistKit_SOT_Scheduled_Task_Health')
    ? AssistKit_SOT_Scheduled_Task_Health::get_wp_cron_runner_status()
    : array();

if (! empty($assistkit_sot_cron_runner_status['stalled'])) {
    $assistkit_sot_overdue_hooks = absint($assistkit_sot_cron_runner_status['overdue_hooks'] ?? 0);
    $assistkit_sot_owner_count   = absint($assistkit_sot_cron_runner_status['affected_owners'] ?? 0);

    $assistkit_sot_section_overview['cron']['description'] = sprintf(
        /* translators: 1: overdue recurring hook count, 2: affected owner count. */
        esc_html__('%1$d active recurring tasks from %2$d owners are overdue. Review the likely site-wide WP-Cron runner problem.', 'assistkit-site-optimizer-toolkit'),
        $assistkit_sot_overdue_hooks,
        $assistkit_sot_owner_count
    );
    $assistkit_sot_section_overview['cron']['status']       = esc_html__('WP-Cron runner appears stalled', 'assistkit-site-optimizer-toolkit');
    $assistkit_sot_section_overview['cron']['status_class'] = 'is-critical';
    $assistkit_sot_section_overview['cron']['action']       = esc_html__('Review WP-Cron warning', 'assistkit-site-optimizer-toolkit');
}

$assistkit_sot_render_setting_card = static function ($assistkit_sot_field) use ($assistkit_sot_options) {
    $id    = $assistkit_sot_field['id'];
    $type  = $assistkit_sot_field['type'];
    $value = isset($assistkit_sot_options[$id]) ? $assistkit_sot_options[$id] : 0;

    if ('admin_email' === $type) :
        $current_admin_email = get_option('admin_email', '');
?>
        <article class="wpa-sot-setting-card wpa-sot-admin-email-card">
            <div class="wpa-sot-setting-card-body">
                <h3><?php echo esc_html($assistkit_sot_field['title']); ?></h3>
                <p><?php echo esc_html($assistkit_sot_field['description']); ?></p>
                <p class="wpa-sot-card-note">
                    <?php echo esc_html__('Current address:', 'assistkit-site-optimizer-toolkit'); ?>
                    <strong class="wpa-sot-current-admin-email"><?php echo esc_html($current_admin_email); ?></strong>
                </p>
            </div>
            <div class="wpa-sot-setting-card-control wpa-sot-card-form">
                <label for="assistkit_sot_admin_email_new"><?php echo esc_html__('New email address', 'assistkit-site-optimizer-toolkit'); ?></label>
                <input type="email" id="assistkit_sot_admin_email_new" class="regular-text" autocomplete="email">

                <label for="assistkit_sot_admin_email_confirm"><?php echo esc_html__('Confirm new email address', 'assistkit-site-optimizer-toolkit'); ?></label>
                <input type="email" id="assistkit_sot_admin_email_confirm" class="regular-text" autocomplete="email">

                <p class="wpa-sot-card-note wpa-sot-warning-note">
                    <?php echo esc_html__('This bypasses the normal WordPress confirmation email. Make sure the address is correct before updating.', 'assistkit-site-optimizer-toolkit'); ?>
                </p>

                <button type="button" class="button button-secondary wpa-sot-update-admin-email">
                    <?php echo esc_html__('Update Admin Email', 'assistkit-site-optimizer-toolkit'); ?>
                </button>
            </div>
        </article>
    <?php
        return;
    endif;

    if ('privilege_alerts' === $type) :
        $assistkit_sot_alert_email = get_option('admin_email');
    ?>
        <article class="wpa-sot-setting-card">
            <div class="wpa-sot-setting-card-body">
                <h3><?php echo esc_html($assistkit_sot_field['title']); ?></h3>
                <p><?php echo esc_html($assistkit_sot_field['description']); ?></p>
            </div>
            <div class="wpa-sot-setting-card-control">
                <span class="wpa-sot-status-pill is-active"><?php echo esc_html__('Always active', 'assistkit-site-optimizer-toolkit'); ?></span>
                <p class="wpa-sot-card-note">
                    <?php
                    printf(
                        /* translators: %s: WordPress administration email address. */
                        esc_html__('Alerts are sent to the administration email: %s', 'assistkit-site-optimizer-toolkit'),
                        esc_html($assistkit_sot_alert_email)
                    );
                    ?>
                </p>
            </div>
        </article>
    <?php
        return;
    endif;

    if ('update_status' === $type) :
        $assistkit_sot_update_status_rows = AssistKit_SOT_Admin::assistkit_sot_get_update_status_rows();
    ?>
        <article class="wpa-sot-setting-card assistkit-sot-update-status-card">
            <div class="wpa-sot-setting-card-body">
                <h3><?php echo esc_html($assistkit_sot_field['title']); ?></h3>
                <p><?php echo esc_html($assistkit_sot_field['description']); ?></p>
            </div>
            <div class="assistkit-sot-update-status-list">
                <?php foreach ($assistkit_sot_update_status_rows as $assistkit_sot_update_status_row) : ?>
                    <?php
                    $assistkit_sot_update_type       = isset($assistkit_sot_update_status_row['type']) ? $assistkit_sot_update_status_row['type'] : '';
                    $assistkit_sot_update_manageable = ! empty($assistkit_sot_update_status_row['manageable']);
                    $assistkit_sot_update_row_classes = array(
                        'assistkit-sot-update-status-row',
                        'assistkit-sot-update-status-row--' . $assistkit_sot_update_status_row['state'],
                    );

                    if ( ! empty($assistkit_sot_update_status_row['full_width']) ) {
                        $assistkit_sot_update_row_classes[] = 'assistkit-sot-update-status-row--full';
                    }
                    ?>
                    <div class="<?php echo esc_attr(implode(' ', $assistkit_sot_update_row_classes)); ?>" <?php echo $assistkit_sot_update_type ? 'data-wpa-sot-update-row="' . esc_attr($assistkit_sot_update_type) . '"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string is escaped above. ?>>
                        <div class="assistkit-sot-update-status-main">
                            <strong><?php echo esc_html($assistkit_sot_update_status_row['label']); ?></strong>
                            <span><?php echo esc_html($assistkit_sot_update_status_row['note']); ?></span>
                        </div>
                        <?php if ($assistkit_sot_update_manageable && $assistkit_sot_update_type) : ?>
                            <button type="button" class="assistkit-sot-update-status-value assistkit-sot-update-status-value-button" data-wpa-sot-auto-update-trigger data-type="<?php echo esc_attr($assistkit_sot_update_type); ?>" aria-haspopup="dialog">
                                <?php echo esc_html($assistkit_sot_update_status_row['value']); ?>
                            </button>
                        <?php else : ?>
                            <span class="assistkit-sot-update-status-value"><?php echo esc_html($assistkit_sot_update_status_row['value']); ?></span>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </article>
    <?php
        return;
    endif;

    if ('maintenance_mode' === $type) :
        $maintenance_enabled          = ! empty($value) ? 1 : 0;
        $maintenance_headline         = get_option('assistkit_sot_maintenance_headline', esc_html__('Website Under Maintenance', 'assistkit-site-optimizer-toolkit'));
        $maintenance_message          = get_option('assistkit_sot_maintenance_message', esc_html__('We are currently performing scheduled maintenance. Please check back soon.', 'assistkit-site-optimizer-toolkit'));
        $maintenance_background_color = get_option('assistkit_sot_maintenance_background_color', '#f6f7f7');
        $maintenance_text_color       = get_option('assistkit_sot_maintenance_text_color', '#1d2327');
        $maintenance_background_color = sanitize_hex_color($maintenance_background_color) ? $maintenance_background_color : '#f6f7f7';
        $maintenance_text_color       = sanitize_hex_color($maintenance_text_color) ? $maintenance_text_color : '#1d2327';
    ?>
        <article class="wpa-sot-setting-card assistkit-sot-maintenance-card">
            <div class="assistkit-sot-maintenance-card-header">
                <div>
                    <h3><?php echo esc_html($assistkit_sot_field['title']); ?></h3>
                    <p><?php echo esc_html($assistkit_sot_field['description']); ?></p>
                </div>
                <div class="assistkit-sot-maintenance-status">
                    <span class="wpa-sot-status-pill <?php echo $maintenance_enabled ? 'is-active' : ''; ?>">
                        <?php echo $maintenance_enabled ? esc_html__('Active', 'assistkit-site-optimizer-toolkit') : esc_html__('Disabled', 'assistkit-site-optimizer-toolkit'); ?>
                    </span>
                    <label class="switch" for="assistkit_sot_maintenance_mode">
                        <input type="checkbox" id="assistkit_sot_maintenance_mode" name="assistkit_sot_maintenance_mode" class="mcss_toggle" value="<?php echo esc_attr($maintenance_enabled); ?>" <?php checked($maintenance_enabled, 1); ?>>
                        <span class="slider round"></span>
                    </label>
                </div>
            </div>

            <div class="assistkit-sot-maintenance-fields">
                <div class="wpa-sot-card-form">
                    <label for="assistkit_sot_maintenance_headline"><?php echo esc_html__('Headline', 'assistkit-site-optimizer-toolkit'); ?></label>
                    <input type="text" id="assistkit_sot_maintenance_headline" value="<?php echo esc_attr($maintenance_headline); ?>" class="regular-text">
                </div>
                <div class="wpa-sot-card-form">
                    <label for="assistkit_sot_maintenance_message"><?php echo esc_html__('Message', 'assistkit-site-optimizer-toolkit'); ?></label>
                    <textarea id="assistkit_sot_maintenance_message" rows="4"><?php echo esc_textarea($maintenance_message); ?></textarea>
                </div>
                <div class="assistkit-sot-maintenance-color-row">
                    <div class="wpa-sot-card-form wpa-sot-color-field">
                        <label for="assistkit_sot_maintenance_background_color"><?php echo esc_html__('Background colour', 'assistkit-site-optimizer-toolkit'); ?></label>
                        <input type="color" id="assistkit_sot_maintenance_background_color" value="<?php echo esc_attr($maintenance_background_color); ?>">
                    </div>
                    <div class="wpa-sot-card-form wpa-sot-color-field">
                        <label for="assistkit_sot_maintenance_text_color"><?php echo esc_html__('Text colour', 'assistkit-site-optimizer-toolkit'); ?></label>
                        <input type="color" id="assistkit_sot_maintenance_text_color" value="<?php echo esc_attr($maintenance_text_color); ?>">
                    </div>
                    <button type="button" class="button button-secondary wpa-sot-save-maintenance">
                        <?php echo esc_html__('Save Maintenance Settings', 'assistkit-site-optimizer-toolkit'); ?>
                    </button>
                </div>
            </div>
        </article>
    <?php
        return;
    endif;

    if ('scheduled_task_health' === $type && class_exists('AssistKit_SOT_Scheduled_Task_Health')) :
        AssistKit_SOT_Scheduled_Task_Health::render_panel();
        return;
    endif;
    ?>
    <article class="wpa-sot-setting-card">
        <div class="wpa-sot-setting-card-body">
            <h3><?php echo esc_html($assistkit_sot_field['title']); ?></h3>
            <p><?php echo esc_html($assistkit_sot_field['description']); ?></p>
        </div>
        <div class="wpa-sot-setting-card-control">
            <?php if ('number' === $type) : ?>
                <input type="number" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($id); ?>" class="save_focusout wpa-sot-number-input" value="<?php echo esc_attr($value); ?>">

            <?php elseif ('image' === $type) : ?>
                <?php
                $image_id  = absint($value);
                $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : '';
                ?>
                <div class="wpa-sot-image-control" data-wpa-sot-image-control>
                    <input type="hidden" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($id); ?>" value="<?php echo esc_attr($image_id); ?>" data-wpa-sot-image-input>
                    <div class="wpa-sot-image-preview <?php echo $image_url ? 'has-image' : ''; ?>" data-wpa-sot-image-preview>
                        <?php if ($image_url) : ?>
                            <img src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr__('Selected login logo', 'assistkit-site-optimizer-toolkit'); ?>">
                        <?php else : ?>
                            <span><?php echo esc_html__('No logo selected', 'assistkit-site-optimizer-toolkit'); ?></span>
                        <?php endif; ?>
                    </div>
                    <div class="wpa-sot-image-actions">
                        <button type="button" class="button wpa-sot-image-select" data-target="<?php echo esc_attr($id); ?>">
                            <?php echo esc_html__('Select Image', 'assistkit-site-optimizer-toolkit'); ?>
                        </button>
                        <button type="button" class="button wpa-sot-image-remove <?php echo $image_url ? '' : 'hidden'; ?>" data-target="<?php echo esc_attr($id); ?>">
                            <?php echo esc_html__('Remove', 'assistkit-site-optimizer-toolkit'); ?>
                        </button>
                    </div>
                </div>
            <?php else : ?>
                <div class="wpa-sot-card-toggle">
                    <?php $checked = ! empty($value) ? 1 : 0; ?>
                    <label class="switch" for="<?php echo esc_attr($id); ?>">
                        <input type="checkbox" id="<?php echo esc_attr($id); ?>" name="<?php echo esc_attr($id); ?>" class="mcss_toggle" value="<?php echo esc_attr($checked); ?>" <?php checked($checked, 1); ?>>
                        <span class="slider round"></span>
                    </label>
                    <?php if ('assistkit_sot_schedule_db' === $id) : ?>
                        <button type="button" class="button button-secondary wpa-sot-run-db-now">
                            <?php echo esc_html__('Run Now', 'assistkit-site-optimizer-toolkit'); ?>
                        </button>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ('assistkit_sot_schedule_db' === $id) : ?>
                <?php
                $last_run      = get_option('assistkit_sot_database_optimization_last_run', array());
                $next_run      = wp_next_scheduled('assistkit_sot_database_optimization_event');
                $next_run_text = $next_run
                    ? sprintf(
                        /* translators: %s: next scheduled date/time. */
                        esc_html__('Next scheduled run: %s.', 'assistkit-site-optimizer-toolkit'),
                        date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $next_run)
                    )
                    : esc_html__('Next scheduled run: Not scheduled.', 'assistkit-site-optimizer-toolkit');
                ?>
                <div class="wpa-sot-card-extra wpa-sot-db-run-extra">
                    <p class="wpa-sot-card-note wpa-sot-db-next-run">
                        <?php echo esc_html($next_run_text); ?>
                    </p>
                    <p class="wpa-sot-card-note wpa-sot-db-last-run">
                        <?php echo esc_html(AssistKit_SOT_Admin::assistkit_sot_format_database_optimization_summary($last_run)); ?>
                    </p>
                </div>
            <?php endif; ?>
        </div>
    </article>
<?php
};
?>

<div class="wrap">
    <div class="wpa-sot-admin-notices" data-wpa-sot-admin-notices></div>
    <div class="minimalcss-wrap">
        <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post" id="assistkit_sot_form" class="minimalcss-form wpa-sot-settings-layout wpa-sot-is-home">
            <input type="hidden" name="mcss_nonce" value="<?php echo esc_attr(sanitize_text_field($assistkit_sot_nonce)); ?>" />
            <input type="hidden" name="tab" value="assistkit-site-optimizer-toolkit">
            <input type="hidden" name="action" value="assistkit_sot_update_form">

            <?php AssistKit_SOT_Admin_Menu::assistkit_sot_render_settings_sidebar(''); ?>

            <div class="wpa-sot-main-panel">
                <section id="wpa-sot-section-home" class="wpa-sot-panel wpa-sot-splash-panel is-active" data-wpa-sot-panel="home">
                    <div class="wpa-sot-splash-hero">
                        <span class="wpa-sot-splash-eyebrow"><?php echo esc_html__('AssistKit – Site Optimizer Toolkit', 'assistkit-site-optimizer-toolkit'); ?></span>
                        <h2><?php echo esc_html__('Choose an area to manage', 'assistkit-site-optimizer-toolkit'); ?></h2>
                        <p><?php echo esc_html__('Start with a high-level section, then use the sidebar to move between settings areas.', 'assistkit-site-optimizer-toolkit'); ?></p>
                        <div class="wpa-sot-brand-credit">
                            <?php echo esc_html__('A free WordPress toolkit by', 'assistkit-site-optimizer-toolkit'); ?>
                            <a href="<?php echo esc_url('https://www.wpassist.ca/?utm_source=site_optimizer_dashboard&utm_medium=plugin&utm_campaign=free_plugin_branding'); ?>" target="_blank" rel="noopener noreferrer">WPAssist</a>
                        </div>
                    </div>
                    <div class="wpa-sot-splash-grid">
                        <?php foreach ($assistkit_sot_section_overview as $assistkit_sot_overview_id => $assistkit_sot_overview) : ?>
                            <?php
                            $assistkit_sot_attrs = ! empty($assistkit_sot_overview['internal']) ? ' data-wpa-sot-section-target="' . esc_attr($assistkit_sot_overview_id) . '"' : '';
                            $assistkit_sot_card_classes = 'wpa-sot-splash-card';

                            if (! empty($assistkit_sot_overview['status_class'])) {
                                $assistkit_sot_card_classes .= ' ' . sanitize_html_class($assistkit_sot_overview['status_class']);
                            }
                            ?>
                            <a class="<?php echo esc_attr($assistkit_sot_card_classes); ?>" href="<?php echo esc_url($assistkit_sot_overview['url']); ?>" <?php echo $assistkit_sot_attrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute string is escaped above. 
                                                                                                            ?>>
                                <?php if ( isset( $assistkit_sot_dashboard_icons[ $assistkit_sot_overview_id ] ) ) : ?>
                                    <span class="wpa-sot-splash-card-icon">
                                        <?php echo $assistkit_sot_dashboard_icons[ $assistkit_sot_overview_id ]; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons are fixed plugin-owned SVG markup. ?>
                                    </span>
                                <?php endif; ?>
                                <span class="wpa-sot-splash-card-title"><?php echo esc_html($assistkit_sot_overview['label']); ?></span>
                                <span class="wpa-sot-splash-card-description"><?php echo esc_html($assistkit_sot_overview['description']); ?></span>
                                <?php if (! empty($assistkit_sot_overview['status'])) : ?>
                                    <span class="wpa-sot-splash-card-status"><?php echo esc_html($assistkit_sot_overview['status']); ?></span>
                                <?php endif; ?>
                                <span class="wpa-sot-splash-card-action"><?php echo esc_html(isset($assistkit_sot_overview['action']) ? $assistkit_sot_overview['action'] : __('Open settings', 'assistkit-site-optimizer-toolkit')); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </section>

                <?php foreach ($assistkit_sot_sections as $assistkit_sot_section_id => $assistkit_sot_section) : ?>
                    <section id="wpa-sot-section-<?php echo esc_attr($assistkit_sot_section_id); ?>" class="wpa-sot-panel" data-wpa-sot-panel="<?php echo esc_attr($assistkit_sot_section_id); ?>">
                        <div class="wpa-sot-panel-header">
                            <h2><?php echo esc_html($assistkit_sot_section['label']); ?></h2>
                            <p><?php echo esc_html($assistkit_sot_section['description']); ?></p>
                        </div>
                        <?php if ('diagnostics' === $assistkit_sot_section_id) : ?>
                            <div class="assistkit-sot-diagnostics" data-assistkit-sot-diagnostics>
                                <div class="assistkit-sot-diagnostics-toolbar">
                                    <div class="assistkit-sot-diagnostics-intro">
                                        <strong><?php echo esc_html__('Read-only website checks', 'assistkit-site-optimizer-toolkit'); ?></strong>
                                        <span><?php echo esc_html__('AssistKit does not change settings while running diagnostics. Different WordPress and Site Addresses, disabled visitor-triggered WP-Cron, and hidden search visibility are treated as informational when they may be intentional.', 'assistkit-site-optimizer-toolkit'); ?></span>
                                    </div>
                                    <div class="assistkit-sot-diagnostics-actions">
                                        <a class="button button-secondary" href="<?php echo esc_url(admin_url('site-health.php')); ?>">
                                            <?php echo esc_html__('Open WordPress Site Health', 'assistkit-site-optimizer-toolkit'); ?>
                                        </a>
                                        <button type="button" class="button button-primary assistkit-sot-run-diagnostics">
                                            <?php echo esc_html__('Run Diagnostics', 'assistkit-site-optimizer-toolkit'); ?>
                                        </button>
                                    </div>
                                </div>

                                <div class="assistkit-sot-diagnostics-summary" data-assistkit-sot-diagnostics-summary hidden>
                                    <div class="assistkit-sot-diagnostics-counts" aria-label="<?php echo esc_attr__('Diagnostic result totals', 'assistkit-site-optimizer-toolkit'); ?>">
                                        <span class="assistkit-sot-diagnostic-count is-good"><strong data-diagnostic-count="good">0</strong> <?php echo esc_html__('Good', 'assistkit-site-optimizer-toolkit'); ?></span>
                                        <span class="assistkit-sot-diagnostic-count is-informational"><strong data-diagnostic-count="informational">0</strong> <?php echo esc_html__('Informational', 'assistkit-site-optimizer-toolkit'); ?></span>
                                        <span class="assistkit-sot-diagnostic-count is-recommended"><strong data-diagnostic-count="recommended">0</strong> <?php echo esc_html__('Recommended', 'assistkit-site-optimizer-toolkit'); ?></span>
                                        <span class="assistkit-sot-diagnostic-count is-critical"><strong data-diagnostic-count="critical">0</strong> <?php echo esc_html__('Critical', 'assistkit-site-optimizer-toolkit'); ?></span>
                                        <span class="assistkit-sot-diagnostic-count is-unavailable"><strong data-diagnostic-count="unavailable">0</strong> <?php echo esc_html__('Unavailable', 'assistkit-site-optimizer-toolkit'); ?></span>
                                    </div>
                                    <p class="assistkit-sot-diagnostics-checked" data-assistkit-sot-diagnostics-checked></p>
                                </div>

                                <div class="assistkit-sot-diagnostics-loading" data-assistkit-sot-diagnostics-loading hidden aria-live="polite">
                                    <span class="spinner is-active" aria-hidden="true"></span>
                                    <div>
                                        <strong><?php echo esc_html__('Running diagnostics…', 'assistkit-site-optimizer-toolkit'); ?></strong>
                                        <span><?php echo esc_html__('Connectivity and page-cache checks can take several seconds on some hosts.', 'assistkit-site-optimizer-toolkit'); ?></span>
                                    </div>
                                </div>

                                <div class="assistkit-sot-diagnostics-error" data-assistkit-sot-diagnostics-error hidden role="alert"></div>

                                <div class="assistkit-sot-diagnostics-groups" data-assistkit-sot-diagnostics-groups hidden>
                                    <section class="assistkit-sot-diagnostic-group" data-diagnostic-group="site_configuration">
                                        <div class="assistkit-sot-diagnostic-group-header">
                                            <h3><?php echo esc_html__('Site Configuration', 'assistkit-site-optimizer-toolkit'); ?></h3>
                                            <p><?php echo esc_html__('Addresses, HTTPS, search visibility, environment type, and debug settings.', 'assistkit-site-optimizer-toolkit'); ?></p>
                                        </div>
                                        <div class="assistkit-sot-diagnostic-grid" data-diagnostic-results="site_configuration"></div>
                                    </section>

                                    <section class="assistkit-sot-diagnostic-group" data-diagnostic-group="connectivity">
                                        <div class="assistkit-sot-diagnostic-group-header">
                                            <h3><?php echo esc_html__('Connectivity', 'assistkit-site-optimizer-toolkit'); ?></h3>
                                            <p><?php echo esc_html__('REST API, loopback requests, WordPress.org communication, and outbound HTTP configuration.', 'assistkit-site-optimizer-toolkit'); ?></p>
                                        </div>
                                        <div class="assistkit-sot-diagnostic-grid" data-diagnostic-results="connectivity"></div>
                                    </section>

                                    <section class="assistkit-sot-diagnostic-group" data-diagnostic-group="updates_scheduling">
                                        <div class="assistkit-sot-diagnostic-group-header">
                                            <h3><?php echo esc_html__('Updates & Scheduling', 'assistkit-site-optimizer-toolkit'); ?></h3>
                                            <p><?php echo esc_html__('Background updates, scheduled events, WP-Cron configuration, and recorded update failures.', 'assistkit-site-optimizer-toolkit'); ?></p>
                                        </div>
                                        <div class="assistkit-sot-diagnostic-grid" data-diagnostic-results="updates_scheduling"></div>
                                    </section>

                                    <section class="assistkit-sot-diagnostic-group" data-diagnostic-group="performance_environment">
                                        <div class="assistkit-sot-diagnostic-group-header">
                                            <h3><?php echo esc_html__('Performance Environment', 'assistkit-site-optimizer-toolkit'); ?></h3>
                                            <p><?php echo esc_html__('Page caching, object caching, PHP and WordPress memory, database version and table engines, upload limits, and PHP execution and input limits.', 'assistkit-site-optimizer-toolkit'); ?></p>
                                        </div>
                                        <div class="assistkit-sot-diagnostic-grid" data-diagnostic-results="performance_environment"></div>
                                    </section>
                                </div>
                            </div>
                        <?php elseif ('database' === $assistkit_sot_section_id && class_exists('AssistKit_SOT_Database_Optimizer')) : ?>
                            <div class="wpa-sot-database-tabs" data-wpa-sot-database-tabs>
                                <div class="wpa-sot-database-tablist" role="tablist" aria-label="<?php echo esc_attr__('Database tools', 'assistkit-site-optimizer-toolkit'); ?>">
                                    <button type="button" id="wpa-sot-database-tab-cleanup" class="wpa-sot-database-tab is-active" role="tab" aria-selected="true" aria-controls="wpa-sot-database-panel-cleanup" data-wpa-sot-database-tab="cleanup">
                                        <?php echo esc_html__('Cleanup', 'assistkit-site-optimizer-toolkit'); ?>
                                    </button>
                                    <button type="button" id="wpa-sot-database-tab-tables" class="wpa-sot-database-tab" role="tab" aria-selected="false" aria-controls="wpa-sot-database-panel-tables" tabindex="-1" data-wpa-sot-database-tab="tables">
                                        <?php echo esc_html__('Tables', 'assistkit-site-optimizer-toolkit'); ?>
                                    </button>
                                    <button type="button" id="wpa-sot-database-tab-options" class="wpa-sot-database-tab" role="tab" aria-selected="false" aria-controls="wpa-sot-database-panel-options" tabindex="-1" data-wpa-sot-database-tab="options">
                                        <?php echo esc_html__('Options', 'assistkit-site-optimizer-toolkit'); ?>
                                    </button>
                                    <button type="button" id="wpa-sot-database-tab-growth" class="wpa-sot-database-tab" role="tab" aria-selected="false" aria-controls="wpa-sot-database-panel-growth" tabindex="-1" data-wpa-sot-database-tab="growth">
                                        <?php echo esc_html__('Growth', 'assistkit-site-optimizer-toolkit'); ?>
                                    </button>
                                </div>

                                <div id="wpa-sot-database-panel-cleanup" class="wpa-sot-database-tab-panel" role="tabpanel" aria-labelledby="wpa-sot-database-tab-cleanup" data-wpa-sot-database-panel="cleanup">
                                    <div class="wpa-sot-card-grid wpa-sot-card-grid--database">
                                        <?php AssistKit_SOT_Database_Optimizer::render_panel(); ?>
                                    </div>
                                </div>

                                <div id="wpa-sot-database-panel-tables" class="wpa-sot-database-tab-panel" role="tabpanel" aria-labelledby="wpa-sot-database-tab-tables" data-wpa-sot-database-panel="tables" hidden>
                                    <?php if (class_exists('AssistKit_SOT_Database_Table_Optimizer')) : ?>
                                        <?php AssistKit_SOT_Database_Table_Optimizer::render_loading_shell(); ?>
                                    <?php endif; ?>
                                </div>

                                <div id="wpa-sot-database-panel-options" class="wpa-sot-database-tab-panel" role="tabpanel" aria-labelledby="wpa-sot-database-tab-options" data-wpa-sot-database-panel="options" hidden>
                                    <?php if (class_exists('AssistKit_SOT_Autoload_Options')) : ?>
                                        <?php AssistKit_SOT_Autoload_Options::render_loading_shell(); ?>
                                    <?php endif; ?>
                                </div>

                                <div id="wpa-sot-database-panel-growth" class="wpa-sot-database-tab-panel" role="tabpanel" aria-labelledby="wpa-sot-database-tab-growth" data-wpa-sot-database-panel="growth" hidden>
                                    <div data-assistkit-growth-status role="status" aria-live="polite"></div>
                                    <div data-assistkit-growth-content></div>
                                </div>

                                <?php AssistKit_SOT_Database_Optimizer::render_backup_dialog(); ?>
                            </div>
                        <?php else : ?>
                            <div class="wpa-sot-card-grid wpa-sot-card-grid--<?php echo esc_attr($assistkit_sot_section_id); ?>">
                                <?php foreach ($assistkit_sot_section['fields'] as $assistkit_sot_field) : ?>
                                    <?php $assistkit_sot_render_setting_card($assistkit_sot_field); ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endforeach; ?>
            </div>
        </form>
    </div>
</div>
