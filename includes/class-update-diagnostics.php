<?php
/**
 * Keep preferences, current updater restrictions and observed results separate.
 *
 * @package AssistKit_SOT
 */

defined( 'ABSPATH' ) || exit;

class AssistKit_SOT_Update_Diagnostics {
	const LAST_RUN = 'assistkit_sot_last_auto_update';

	/**
	 * Follow the defaults and precedence in Core_Upgrader::should_update_to_version().
	 * Never simulate a specific offer or invoke the updater to check eligibility.
	 */
	public static function core_policy() {
		$labels = array(
			'major' => __( 'Major core auto-updates', 'assistkit-site-optimizer-toolkit' ),
			'minor' => __( 'Minor and security core auto-updates', 'assistkit-site-optimizer-toolkit' ),
			'dev'   => __( 'Development core auto-updates', 'assistkit-site-optimizer-toolkit' ),
		);
		$rows = array();
		foreach ( $labels as $type => $label ) {
			$default = 'major' === $type ? 'unset' : 'enabled';
			$value   = get_site_option( 'auto_update_core_' . $type, $default );
			$allowed = 'enabled' === $value;
			$note    = __( 'WordPress site policy.', 'assistkit-site-optimizer-toolkit' );
			if ( defined( 'WP_AUTO_UPDATE_CORE' ) ) {
				if ( false === WP_AUTO_UPDATE_CORE || 'minor' === WP_AUTO_UPDATE_CORE ) {
					$allowed = 'minor' === WP_AUTO_UPDATE_CORE && 'minor' === $type;
					$note    = 'minor' === WP_AUTO_UPDATE_CORE
						? __( 'WP_AUTO_UPDATE_CORE allows minor releases only.', 'assistkit-site-optimizer-toolkit' )
						: __( 'WP_AUTO_UPDATE_CORE disables core updates.', 'assistkit-site-optimizer-toolkit' );
				} elseif ( in_array( WP_AUTO_UPDATE_CORE, array( true, 'beta', 'rc', 'development', 'branch-development' ), true ) ) {
					$allowed = true;
					$note    = __( 'WP_AUTO_UPDATE_CORE allows this release type.', 'assistkit-site-optimizer-toolkit' );
				}
			}

			$filter  = 'allow_' . $type . '_auto_core_updates';
			switch ( $type ) {
				case 'major':
					$enabled = (bool) apply_filters( 'allow_major_auto_core_updates', $allowed );
					break;
				case 'minor':
					$enabled = (bool) apply_filters( 'allow_minor_auto_core_updates', $allowed );
					break;
				default:
					$enabled = (bool) apply_filters( 'allow_dev_auto_core_updates', $allowed );
			}
			if ( $allowed !== $enabled ) {
				$note = sprintf(
					/* translators: %s: name of a WordPress filter. */
					__( 'The %s filter overrides the configured policy.', 'assistkit-site-optimizer-toolkit' ),
					$filter
				);
			}
			if ( 'dev' === $type ) {
				$note .= ' ' . __( 'Applies to development builds only. A stable site stays on the stable channel.', 'assistkit-site-optimizer-toolkit' );
			}
			$rows[ $type ] = array(
				'label' => $label,
				'value' => $enabled ? __( 'Allowed', 'assistkit-site-optimizer-toolkit' ) : __( 'Disabled', 'assistkit-site-optimizer-toolkit' ),
				'state' => 'minor' === $type && $enabled ? 'ok' : 'neutral',
				'note'  => $note,
			);
		}
		return $rows;
	}

	/** Use the installed core's VCS implementation, including any site overrides. */
	public static function background() {
		if ( ! class_exists( 'WP_Automatic_Updater' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
		}
		$updater = new WP_Automatic_Updater();
		$row     = array(
			'label'      => __( 'Background updater', 'assistkit-site-optimizer-toolkit' ),
			'full_width' => true,
			'state'      => 'neutral',
			'value'      => __( 'Disabled by policy', 'assistkit-site-optimizer-toolkit' ),
		);
		if ( $updater->is_disabled() ) {
			if ( ! wp_is_file_mod_allowed( 'automatic_updater' ) ) {
				$row['note'] = __( 'WordPress disallows automatic file changes. Check DISALLOW_FILE_MODS and any hosting or plugin restrictions.', 'assistkit-site-optimizer-toolkit' );
			} elseif ( wp_installing() ) {
				$row['note'] = __( 'WordPress temporarily pauses the updater during installation.', 'assistkit-site-optimizer-toolkit' );
			} elseif ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) {
				$row['note'] = __( 'AUTOMATIC_UPDATER_DISABLED is enabled. WordPress will skip automatic updates, including saved selections.', 'assistkit-site-optimizer-toolkit' );
			} else {
				$row['note'] = __( 'The automatic_updater_disabled filter prevents automatic updates. Check your host or maintenance plugin settings.', 'assistkit-site-optimizer-toolkit' );
			}
			return $row;
		}

		$contexts = array(
			'core'        => array( ABSPATH, __( 'core', 'assistkit-site-optimizer-toolkit' ) ),
			'plugin'      => array( WP_PLUGIN_DIR, __( 'plugins', 'assistkit-site-optimizer-toolkit' ) ),
			'theme'       => array( get_theme_root(), __( 'themes', 'assistkit-site-optimizer-toolkit' ) ),
			'translation' => array( WP_CONTENT_DIR, __( 'translations', 'assistkit-site-optimizer-toolkit' ) ),
		);
		$blocked = array();
		$notes   = array();
		foreach ( $contexts as $key => $context ) {
			if ( $updater->is_vcs_checkout( $context[0] ) ) {
				$blocked[ $key ] = $context[1];
			}
		}
		if ( $blocked ) {
			$notes[] = sprintf(
				/* translators: %s: list of affected update types. */
				__( 'WordPress detected version control and skips automatic updates for %s. Managed sites may use a separate deployment process.', 'assistkit-site-optimizer-toolkit' ),
				wp_sprintf_l( '%l', array_values( $blocked ) )
			);
		}
		$failure = get_site_option( 'auto_core_update_failed' );
		if ( ! empty( $failure['critical'] ) ) {
			$blocked['core'] = true;
			$notes[]         = __( 'A recorded critical core update failure prevents further automatic core updates. Review Dashboard → Updates.', 'assistkit-site-optimizer-toolkit' );
		}
		if ( $blocked ) {
			$row['state'] = 'warning';
			$row['value'] = count( $contexts ) === count( $blocked ) ? __( 'Blocked', 'assistkit-site-optimizer-toolkit' ) : __( 'Partly blocked', 'assistkit-site-optimizer-toolkit' );
			$row['note']  = implode( ' ', $notes );
		} else {
			$row['state'] = 'ok';
			$row['value'] = __( 'Enabled', 'assistkit-site-optimizer-toolkit' );
			$row['note']  = __( 'No global or version control restriction detected. Individual updates may still be deferred. Use Diagnostics Centre to review file access and scheduled tasks.', 'assistkit-site-optimizer-toolkit' );
		}
		return $row;
	}

	/** Store a bounded summary only. Never retain download URLs, messages, paths or offer data. */
	public static function record_results( $results ) {
		if ( ! is_array( $results ) ) {
			return;
		}
		$run = array(
			'time'    => time(),
			'passed'  => 0,
			'failed'  => 0,
			'unknown' => 0,
			'errors'  => array(),
		);
		foreach ( array( 'core', 'plugin', 'theme', 'translation' ) as $type ) {
			foreach ( (array) ( $results[ $type ] ?? array() ) as $item ) {
				if ( ! is_object( $item ) || ! property_exists( $item, 'result' ) ) {
					continue;
				}
				$result = $item->result;
				if ( is_wp_error( $result ) || false === $result ) {
					++$run['failed'];
					if ( count( $run['errors'] ) < 3 ) {
						$name = ! empty( $item->name ) && is_string( $item->name ) ? sanitize_text_field( $item->name ) : $type;
						$code = is_wp_error( $result ) ? sanitize_key( (string) $result->get_error_code() ) : '';
						$run['errors'][] = wp_html_excerpt( $name, 80, '…' ) . ( $code ? ' (' . substr( $code, 0, 80 ) . ')' : '' );
					}
				} elseif ( true === $result || ( 'core' === $type && is_string( $result ) && '' !== $result ) || ( 'translation' === $type && is_array( $result ) && $result ) ) {
					++$run['passed'];
				} else {
					++$run['unknown'];
				}
			}
		}
		if ( $run['passed'] + $run['failed'] + $run['unknown'] > 0 ) {
			update_option( self::LAST_RUN, $run, false );
			AssistKit_SOT_Diagnostics::clear_cache();
		}
	}

	public static function last_run() {
		$run = get_option( self::LAST_RUN, array() );
		$row = array(
			'label'      => __( 'Last automatic update attempt', 'assistkit-site-optimizer-toolkit' ),
			'value'      => __( 'No history yet', 'assistkit-site-optimizer-toolkit' ),
			'state'      => 'neutral',
			'full_width' => true,
			'note'       => __( 'AssistKit records results when WordPress attempts an automatic update. Manual updates and checks with nothing to install do not count.', 'assistkit-site-optimizer-toolkit' ),
		);
		if ( empty( $run['time'] ) ) {
			return $row;
		}
		if ( ! empty( $run['failed'] ) ) {
			$row['state'] = 'warning';
			$row['value'] = $run['passed'] ? __( 'Partial failure', 'assistkit-site-optimizer-toolkit' ) : __( 'Failed', 'assistkit-site-optimizer-toolkit' );
		} elseif ( ! empty( $run['unknown'] ) ) {
			$row['value'] = __( 'Unconfirmed', 'assistkit-site-optimizer-toolkit' );
		} else {
			$row['state'] = 'ok';
			$row['value'] = __( 'Successful', 'assistkit-site-optimizer-toolkit' );
		}
		$row['note'] = sprintf(
			/* translators: 1: site-local timestamp, 2: successful count, 3: failed count, 4: unconfirmed count. */
			__( '%1$s · %2$d successful, %3$d failed, %4$d unconfirmed.', 'assistkit-site-optimizer-toolkit' ),
			wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $run['time'] ),
			$run['passed'], $run['failed'], $run['unknown']
		);
		if ( ! empty( $run['errors'] ) ) {
			$row['note'] .= ' ' . implode( ', ', $run['errors'] );
		}
		return $row;
	}

	public static function get_diagnostic_result() {
		$last = self::last_run();
		return array(
			'id'           => 'last_automatic_update',
			'group'        => 'updates_scheduling',
			'label'        => $last['label'],
			'status'       => 'warning' === $last['state'] ? 'recommended' : ( 'ok' === $last['state'] ? 'good' : 'informational' ),
			'summary'      => $last['value'] . ' · ' . $last['note'],
			'details'      => '',
			'action_url'   => admin_url( 'admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-system' ),
			'action_label' => __( 'Review update settings', 'assistkit-site-optimizer-toolkit' ),
		);
	}
}
