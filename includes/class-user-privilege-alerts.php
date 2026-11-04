<?php
defined( 'ABSPATH' ) || exit;

/**
 * Always-on notifications for newly granted, stored administrative capabilities.
 *
 * Observe metadata writes rather than relying on role labels or admin screens.
 * Read stored roles/capabilities directly so stale WP_User objects and user-list
 * filters cannot conceal a persisted change. Runtime capability filters are not
 * a tamper-proof security boundary and are deliberately not evaluated here.
 */
class AssistKit_SOT_User_Privilege_Alerts
{
    const CRON_HOOK     = 'assistkit_sot_privilege_audit_event';
    const STATE_OPTION  = 'assistkit_sot_privilege_baseline';
    const LOG_OPTION    = 'assistkit_sot_privilege_history';
    const OUTBOX_PREFIX = 'assistkit_sot_privilege_pending_';

    private $before = array();
    private $pending = array();
    private $new_users = array();
    private $flushing = false;

    public function __construct()
    {
        add_action( 'add_user_meta', array( $this, 'remember_add' ), 1, 3 );
        add_action( 'update_user_meta', array( $this, 'remember_meta' ), 1, 4 );
        add_action( 'delete_user_meta', array( $this, 'remember_meta' ), 1, 4 );
        add_action( 'added_user_meta', array( $this, 'meta_changed' ), 1, 4 );
        add_action( 'updated_user_meta', array( $this, 'meta_changed' ), 1, 4 );
        add_action( 'deleted_user_meta', array( $this, 'meta_changed' ), 1, 4 );
        add_action( 'user_register', array( $this, 'user_registered' ), 1 );
        add_action( 'deleted_user', array( $this, 'user_deleted' ), 10 );
        add_action( 'updated_option', array( $this, 'roles_updated' ), 1, 3 );
        add_action( 'added_option', array( $this, 'roles_added' ), 1, 2 );
        add_action( 'init', array( $this, 'initialize' ), 0 );
        add_action( self::CRON_HOOK, array( $this, 'audit' ) );
        // WordPress runs shutdown on exit too, including a programmatic redirect.
        add_action( 'shutdown', array( $this, 'flush' ), 20 );
    }

    public function initialize()
    {
        if ( ! is_array( get_option( self::STATE_OPTION, false ) ) ) {
            // Existing accounts form the initial baseline; do not email about them.
            try {
                $this->save_baseline( $this->snapshot() );
            } catch ( Throwable $error ) {
                // A failed audit query must not interrupt normal site requests.
            }
        }
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOOK );
        }
    }

    public function remember_add( $user_id, $meta_key, $value )
    {
        $this->remember_meta( null, $user_id, $meta_key, $value );
    }

    public function remember_meta( $meta_id, $user_id, $meta_key, $value )
    {
        global $wpdb;
        if ( ! $user_id || $meta_key !== $wpdb->get_blog_prefix() . 'capabilities' ) {
            return;
        }
        $key = get_current_blog_id() . ':' . (int) $user_id;
        if ( ! isset( $this->before[ $key ] ) ) {
            try {
                $this->before[ $key ] = $this->read_user( $user_id );
                $this->reconcile_before( $this->before[ $key ] );
            } catch ( Throwable $error ) {
                unset( $this->before[ $key ] );
            }
        }
    }

    public function meta_changed( $meta_id, $user_id, $meta_key, $value )
    {
        global $wpdb;
        if ( $meta_key !== $wpdb->get_blog_prefix() . 'capabilities' ) {
            return;
        }
        $key = get_current_blog_id() . ':' . (int) $user_id;
        if ( ! array_key_exists( $key, $this->before ) ) {
            return;
        }
        $before = $this->before[ $key ];
        unset( $this->before[ $key ] );
        try {
            $after = $this->read_user( $user_id );
            $this->observe( $before, $after, 'user' );
            $this->update_baseline_user( $user_id, $after );
        } catch ( Throwable $error ) {
            // Leave the prior baseline intact for a later successful audit.
        }
    }

    public function user_registered( $user_id )
    {
        $this->new_users[ (int) $user_id ] = true;
        $key = get_current_blog_id() . ':' . (int) $user_id;
        if ( isset( $this->pending[ $key ] ) ) {
            $event = get_option( $this->pending[ $key ], array() );
            $event['new_user'] = true;
            update_option( $this->pending[ $key ], $event, false );
        }
    }

    public function user_deleted( $user_id )
    {
        $this->update_baseline_user( $user_id, false );
    }

    public function roles_added( $option, $value )
    {
        $this->roles_updated( $option, array(), $value );
    }

    public function roles_updated( $option, $old_value, $value )
    {
        global $wpdb;
        if ( $option !== $wpdb->get_blog_prefix() . 'user_roles' ) {
            return;
        }
        $old_roles = $this->decode_array( $old_value );
        $new_roles = $this->decode_array( $value );
        try {
            foreach ( $this->user_rows() as $row ) {
                $before = $this->make_record( $row, $old_roles );
                $after  = $this->make_record( $row, $new_roles );
                $this->reconcile_before( $before );
                $this->observe( $before, $after, 'role' );
                $this->update_baseline_user( $after['id'], $after );
            }
        } catch ( Throwable $error ) {
            // Preserve existing observations if the database scan is interrupted.
        }
    }

    /**
     * Scheduled reconciliation also detects persistent direct-SQL changes.
     * WP-Cron timing depends on the site's cron runner and traffic.
     */
    public function audit()
    {
        $lock = 'assistkit_sot_privilege_audit_lock';
        if ( ! $this->acquire_lock( $lock ) ) {
            return;
        }
        try {
            $state = get_option( self::STATE_OPTION, false );
            $after = $this->snapshot();
            if ( is_array( $state ) && isset( $state['users'] ) ) {
                foreach ( $after as $user_id => $user ) {
                    $before = isset( $state['users'][ $user_id ] ) ? $state['users'][ $user_id ] : false;
                    $this->observe( $before, $user, 'audit' );
                }
            }
            $this->save_baseline( $after );
            $this->flush();
            $this->retry_mail();
        } catch ( Throwable $error ) {
            // Keep the last complete baseline when a scheduled scan fails.
        } finally {
            delete_option( $lock );
        }
    }

    /** Read the first capabilities record, matching get_user_meta(..., true). */
    private function read_user( $user_id )
    {
        global $wpdb;
        $row = $wpdb->get_row( $wpdb->prepare(
            "SELECT u.ID, u.user_login, u.user_email, m.meta_value
             FROM {$wpdb->users} u
             LEFT JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = %s
             WHERE u.ID = %d ORDER BY m.umeta_id ASC LIMIT 1",
            $wpdb->get_blog_prefix() . 'capabilities', (int) $user_id
        ) );
        if ( $wpdb->last_error ) {
            throw new RuntimeException( 'Unable to read stored user privileges.' );
        }
        return $row ? $this->make_record( $row, $this->read_roles() ) : false;
    }

    /** Bound database result batches, including on membership sites. */
    private function user_rows()
    {
        global $wpdb;
        $cursor = 0;
        do {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT u.ID, u.user_login, u.user_email, m.meta_value
                 FROM {$wpdb->users} u
                 LEFT JOIN {$wpdb->usermeta} m ON m.user_id = u.ID AND m.meta_key = %s
                 WHERE u.ID > %d ORDER BY u.ID ASC, m.umeta_id ASC LIMIT 250",
                $wpdb->get_blog_prefix() . 'capabilities', $cursor
            ) );
            if ( ! is_array( $rows ) || $wpdb->last_error ) {
                throw new RuntimeException( 'Unable to read the user privilege baseline.' );
            }
            $previous = 0;
            foreach ( $rows as $row ) {
                $cursor = (int) $row->ID;
                if ( $cursor === $previous ) {
                    continue;
                }
                $previous = $cursor;
                yield $row;
            }
        } while ( count( $rows ) === 250 );
    }

    private function read_roles()
    {
        global $wpdb;
        $value = $wpdb->get_var( $wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            $wpdb->get_blog_prefix() . 'user_roles'
        ) );
        if ( $wpdb->last_error ) {
            throw new RuntimeException( 'Unable to read stored role privileges.' );
        }
        return $this->decode_array( $value );
    }

    private function decode_array( $value )
    {
        if ( is_array( $value ) ) {
            return $value;
        }
        if ( ! is_string( $value ) || ! is_serialized( $value ) ) {
            return array();
        }
        // Do not instantiate objects from capabilities or role storage.
        $decoded = @unserialize( trim( $value ), array( 'allowed_classes' => false ) );
        return is_array( $decoded ) ? $decoded : array();
    }

    private function make_record( $row, $roles )
    {
        $direct = $this->decode_array( $row->meta_value );
        $assigned = array();
        $allcaps = array();
        // Match WP_User::get_role_caps(), including direct per-user denials.
        foreach ( $direct as $name => $grant ) {
            if ( isset( $roles[ $name ] ) && is_array( $roles[ $name ] ) ) {
                $assigned[] = $name;
                $allcaps = array_merge( $allcaps, isset( $roles[ $name ]['capabilities'] ) ? (array) $roles[ $name ]['capabilities'] : array() );
            }
        }
        $allcaps = array_merge( $allcaps, $direct );
        $caps = array();
        foreach ( array( 'manage_options', 'install_plugins' ) as $cap ) {
            // Monitor the stored grant even when file changes are disabled by the host.
            if ( ! empty( $allcaps[ $cap ] ) ) {
                $caps[] = $cap;
            }
        }
        return array(
            'id'    => (int) $row->ID,
            'login' => sanitize_text_field( $row->user_login ),
            'email' => sanitize_email( $row->user_email ),
            'roles' => $assigned,
            'caps'  => $caps,
        );
    }

    private function snapshot()
    {
        $roles = $this->read_roles();
        $users = array();
        foreach ( $this->user_rows() as $row ) {
            $user = $this->make_record( $row, $roles );
            if ( $user['caps'] ) {
                $users[ $user['id'] ] = $user;
            }
        }
        return $users;
    }

    private function save_baseline( $users )
    {
        update_option( self::STATE_OPTION, array( 'users' => $users, 'checked' => time() ), false );
    }

    private function update_baseline_user( $user_id, $user )
    {
        $state = get_option( self::STATE_OPTION, false );
        if ( ! is_array( $state ) || ! isset( $state['users'] ) ) {
            return;
        }
        if ( $user && $user['caps'] ) {
            $state['users'][ (int) $user_id ] = $user;
        } else {
            unset( $state['users'][ (int) $user_id ] );
        }
        update_option( self::STATE_OPTION, $state, false );
    }

    /** Do not let a later API update conceal an earlier direct-database grant. */
    private function reconcile_before( $user )
    {
        $state = get_option( self::STATE_OPTION, false );
        if ( ! $user || ! is_array( $state ) || ! isset( $state['users'] ) ) {
            return;
        }
        $before = isset( $state['users'][ $user['id'] ] ) ? $state['users'][ $user['id'] ] : false;
        $this->observe( $before, $user, 'audit' );
    }

    /** Persist immediately; combine both capability grants in a single email. */
    private function observe( $before, $after, $source )
    {
        if ( ! $after ) {
            return;
        }
        $key = get_current_blog_id() . ':' . $after['id'];
        $gained = array_values( array_diff( $after['caps'], $before ? $before['caps'] : array() ) );
        if ( ! $gained ) {
            return;
        }
        if ( isset( $this->pending[ $key ] ) ) {
            $name = $this->pending[ $key ];
            $event = get_option( $name, array() );
            $event['gained'] = array_values( array_unique( array_merge( $event['gained'], $gained ) ) );
            $event['after'] = $after;
            update_option( $name, $event, false );
            return;
        }
        $actor_id = function_exists( 'wp_get_current_user' ) ? get_current_user_id() : 0;
        $actor = $actor_id ? $this->read_user( $actor_id ) : false;
        $event = array(
            'site_id'   => get_current_blog_id(),
            'recipient' => sanitize_email( get_option( 'admin_email' ) ),
            'time'      => time(),
            'before'    => $before,
            'after'     => $after,
            'gained'    => $gained,
            'new_user'  => ! empty( $this->new_users[ $after['id'] ] ),
            // An audit cannot attribute a past change to its cron runner.
            'actor'     => 'audit' === $source ? false : $actor,
            'source'    => $source,
            'attempts'  => 0,
            'retry_at'  => 0,
        );
        // The identifier is an internal queue key, not a secret or security token.
        $name = self::OUTBOX_PREFIX . str_replace( '.', '', uniqid( '', true ) );
        add_option( $name, $event, '', false );
        $this->pending[ $key ] = $name;
    }

    public function flush()
    {
        if ( $this->flushing || ! function_exists( 'wp_mail' ) ) {
            return;
        }
        $this->flushing = true;
        try {
            $pending = $this->pending;
            $this->pending = array();
            foreach ( $pending as $key => $name ) {
                $site_id = (int) explode( ':', $key, 2 )[0];
                $switched = is_multisite() && get_current_blog_id() !== $site_id;
                if ( $switched ) {
                    switch_to_blog( $site_id );
                }
                try {
                    $this->deliver( $name );
                } catch ( Throwable $error ) {
                    // The persisted event remains available for a later mail retry.
                } finally {
                    if ( $switched ) {
                        restore_current_blog();
                    }
                }
            }
        } finally {
            $this->flushing = false;
        }
    }

    private function acquire_lock( $name )
    {
        $existing = (int) get_option( $name, 0 );
        if ( $existing && $existing < time() - 10 * MINUTE_IN_SECONDS ) {
            delete_option( $name );
        }
        return add_option( $name, time(), '', false );
    }

    private function deliver( $name )
    {
        $lock = 'assistkit_sot_privilege_mail_lock_' . md5( $name );
        if ( ! $this->acquire_lock( $lock ) ) {
            return;
        }
        try {
            $event = get_option( $name, false );
            if ( ! is_array( $event ) || empty( $event['after'] ) || $event['retry_at'] > time() ) {
                return;
            }
            $user = $event['after'];
            $current = $this->read_user( $user['id'] );
            $actor = $event['actor'];
            $none = __( 'None', 'assistkit-site-optimizer-toolkit' );
            $actor_text = $actor
                ? $actor['login'] . ' (ID ' . $actor['id'] . ')'
                : __( 'Unknown / no authenticated account identified', 'assistkit-site-optimizer-toolkit' );
            $site_name = sanitize_text_field( wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES ) );
            /* translators: %s: website name. */
            $subject = sprintf( __( '[%s] Security alert: privileged user access granted', 'assistkit-site-optimizer-toolkit' ), $site_name );
            $message = __( 'An account gained permission to manage site settings or install plugins. Review this change if it was not expected.', 'assistkit-site-optimizer-toolkit' ) . "\n\n";
            $details = array(
                __( 'Website', 'assistkit-site-optimizer-toolkit' ) => home_url( '/' ),
                __( 'Detected', 'assistkit-site-optimizer-toolkit' ) => wp_date( 'Y-m-d H:i:s T', $event['time'] ),
                __( 'Account', 'assistkit-site-optimizer-toolkit' ) => $user['login'] . ' (ID ' . $user['id'] . ')',
                __( 'User email', 'assistkit-site-optimizer-toolkit' ) => $user['email'],
                __( 'Account status', 'assistkit-site-optimizer-toolkit' ) => $event['new_user']
                    ? __( 'New account created in this request', 'assistkit-site-optimizer-toolkit' )
                    : __( 'Existing account / creation time not observed', 'assistkit-site-optimizer-toolkit' ),
                __( 'Permissions granted', 'assistkit-site-optimizer-toolkit' ) => implode( ', ', $event['gained'] ),
                __( 'Previous roles', 'assistkit-site-optimizer-toolkit' ) => $event['before'] && $event['before']['roles'] ? implode( ', ', $event['before']['roles'] ) : $none,
                __( 'Roles when granted', 'assistkit-site-optimizer-toolkit' ) => $user['roles'] ? implode( ', ', $user['roles'] ) : $none,
                __( 'Current monitored permissions', 'assistkit-site-optimizer-toolkit' ) => $current && $current['caps'] ? implode( ', ', $current['caps'] ) : $none,
                __( 'Initiating account, when identified', 'assistkit-site-optimizer-toolkit' ) => $actor_text,
            );
            foreach ( $details as $label => $detail ) {
                $message .= $label . ': ' . sanitize_text_field( $detail ) . "\n";
            }
            if ( 'audit' === $event['source'] ) {
                $message .= "\n" . __( 'Detected by the scheduled check. The exact change time and initiating account are unknown.', 'assistkit-site-optimizer-toolkit' ) . "\n";
            }
            if ( ! $current ) {
                $message .= "\n" . __( 'This account no longer exists. The permission grant was recorded before it was removed.', 'assistkit-site-optimizer-toolkit' ) . "\n";
            }
            $message .= "\n" . __( 'Review users', 'assistkit-site-optimizer-toolkit' ) . ': ' . admin_url( 'users.php' ) . "\n";
            $message .= "\n" . __( 'Sent automatically by AssistKit - Site Optimizer Toolkit to the WordPress administration email address.', 'assistkit-site-optimizer-toolkit' );
            $sent = false;
            try {
                $sent = is_email( $event['recipient'] ) && wp_mail( $event['recipient'], $subject, $message, array( 'Content-Type: text/plain; charset=UTF-8' ) );
            } catch ( Throwable $error ) {
                // Mail transport exceptions must never break a publishing request.
                $sent = false;
            }
            ++$event['attempts'];
            $history = get_option( self::LOG_OPTION, array() );
            $history = is_array( $history ) ? $history : array();
            unset( $history[ $name ] );
            $history[ $name ] = array(
                'time' => $event['time'], 'user' => $user, 'gained' => $event['gained'],
                'sent' => (bool) $sent, 'attempts' => $event['attempts'],
            );
            update_option( self::LOG_OPTION, array_slice( $history, -50, null, true ), false );
            if ( $sent ) {
                delete_option( $name );
            } else {
                $event['retry_at'] = time() + min( DAY_IN_SECONDS, HOUR_IN_SECONDS * $event['attempts'] );
                update_option( $name, $event, false );
            }
        } finally {
            delete_option( $lock );
        }
    }

    private function retry_mail()
    {
        global $wpdb;
        $cursor = 0;
        $attempted = 0;
        do {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT option_id, option_name, option_value FROM {$wpdb->options}
                 WHERE option_name LIKE %s AND option_id > %d ORDER BY option_id ASC LIMIT 100",
                $wpdb->esc_like( self::OUTBOX_PREFIX ) . '%', $cursor
            ) );
            foreach ( (array) $rows as $row ) {
                $cursor = (int) $row->option_id;
                $event = $this->decode_array( $row->option_value );
                // Skip deferred retries so they cannot starve newer failed messages.
                if ( ! $event || $event['retry_at'] > time() ) {
                    continue;
                }
                $this->deliver( $row->option_name );
                if ( ++$attempted >= 25 ) {
                    return;
                }
            }
        } while ( is_array( $rows ) && count( $rows ) === 100 );
    }
}
