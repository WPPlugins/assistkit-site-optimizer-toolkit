<?php
/**
 * Read-only database measurements. No option values or table contents are retained.
 *
 * @package AssistKit_SOT
 */

defined( 'ABSPATH' ) || exit;

class AssistKit_SOT_Database_Growth {
	const HISTORY = 'assistkit_sot_growth_days';
	const TABLES  = 'assistkit_sot_growth_tables_';
	const DAYS    = 90;

	/** Calendar dates are from the site timezone. Never infer a week from seven samples. */
	private static function day_before( $date, $days ) {
		return gmdate( 'Y-m-d', strtotime( $date . ' UTC' ) - $days * DAY_IN_SECONDS );
	}

	private static function history() {
		$history = get_option( self::HISTORY, array() );
		if ( ! is_array( $history ) ) {
			return array();
		}
		$history = array_filter(
			$history,
			static function ( $row, $key ) {
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/D', $key ) && isset( $row['time'], $row['total'], $row['count'] );
			},
			ARRAY_FILTER_USE_BOTH
		);
		ksort( $history );
		return $history;
	}

	/** A single aggregate, with the same flags as the Options tab. */
	private static function autoload_bytes() {
		global $wpdb;
		$values = AssistKit_SOT_Autoload_Options::get_autoload_values();
		if ( ! $values ) {
			return 0;
		}
		$format = implode( ', ', array_fill( 0, count( $values ), '%s' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One measurement per day or on admin refresh.
		$bytes = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only placeholders are generated above.
				"SELECT COALESCE(SUM(OCTET_LENGTH(option_value)), 0) FROM {$wpdb->options} WHERE autoload IN ($format)",
				$values
			)
		);
		return is_numeric( $bytes ) && ! $wpdb->last_error ? (int) $bytes : null;
	}

	/**
	 * Store one small, non-autoloaded map per site day and a chart index.
	 * Manual refresh replaces today's sample. Failed scans never write zeroes.
	 */
	public static function observe( $refresh = false ) {
		global $wpdb;
		$today   = current_datetime()->format( 'Y-m-d' );
		$history = self::history();

		if ( ! $refresh && isset( $history[ $today ] ) && get_option( self::TABLES . $today ) ) {
			return true;
		}

		$scan  = AssistKit_SOT_Database_Table_Optimizer::scan_tables( true );
		$sizes = array();
		if ( ! empty( $scan['error'] ) || empty( $scan['tables'] ) || empty( $wpdb->prefix ) ) {
			return false;
		}
		foreach ( $scan['tables'] as $table ) {
			$name = $table['name'];
			// On multisite, do not save another site's tables in this site's history.
			if ( 0 !== strpos( $name, $wpdb->prefix ) ) {
				continue;
			}
			if ( is_multisite() && $wpdb->prefix === $wpdb->base_prefix && preg_match( '/^\d+_/', substr( $name, strlen( $wpdb->prefix ) ) ) ) {
				continue;
			}
			$sizes[ $name ] = (int) $table['data_length'] + (int) $table['index_length'];
		}

		if ( ! isset( $sizes[ $wpdb->options ] ) ) {
			return false;
		}
		$sample = array(
			'time'     => time(),
			'total'    => array_sum( $sizes ),
			'autoload' => self::autoload_bytes(),
			'count'    => count( $sizes ),
		);
		if ( ! update_option( self::TABLES . $today, $sizes, false ) && get_option( self::TABLES . $today ) !== $sizes ) {
			return false;
		}
		$history[ $today ] = $sample;
		$cutoff            = self::day_before( $today, self::DAYS - 1 );
		$expired           = array();
		foreach ( array_keys( $history ) as $date ) {
			if ( $date < $cutoff || $date > $today ) {
				$expired[] = $date;
				unset( $history[ $date ] );
			}
		}
		if ( ! update_option( self::HISTORY, $history, false ) && get_option( self::HISTORY ) !== $history ) {
			return false;
		}
		foreach ( $expired as $date ) {
			delete_option( self::TABLES . $date );
		}
		AssistKit_SOT_Diagnostics::clear_cache();
		return true;
	}

	/** Match exact core tables and distinctive plugin families only. */
	private static function owner( $name ) {
		global $wpdb;
		$suffix = strtolower( substr( $name, strlen( $wpdb->prefix ) ) );
		if ( in_array( $suffix, $wpdb->tables( 'all', false ), true ) ) {
			return 'WordPress';
		}
		$families = array(
			'actionscheduler_' => 'Action Scheduler',
			'woocommerce_'     => 'WooCommerce',
			'wc_'              => 'WooCommerce',
			'siteassure_'      => 'SiteAssure',
			'wpforms_'         => 'WPForms',
			'gf_'              => 'Gravity Forms',
			'rg_lead'          => 'Gravity Forms',
			'rg_form'          => 'Gravity Forms',
			'frm_'             => 'Formidable Forms',
			'nf3_'             => 'Ninja Forms',
			'wpml_'            => 'WPML',
			'icl_'             => 'WPML',
			'trp_'             => 'TranslatePress',
			'e_submissions'    => 'Elementor',
			'e_notes'          => 'Elementor',
			'yoast_'           => 'Yoast SEO',
			'rank_math_'       => 'Rank Math',
			'aioseo_'          => 'All in One SEO',
			'litespeed_'       => 'LiteSpeed Cache',
			'wpstg_'           => 'WP STAGING',
			'wpstatistics_'    => 'WP Statistics',
			'wp_mail_smtp_'    => 'WP Mail SMTP',
			'wpmlmail'         => 'WP Mail Logging',
			'post_smtp_'       => 'Post SMTP',
			'wpforo_'          => 'wpForo',
			'redirection_'     => 'Redirection',
			'tutor_'           => 'Tutor LMS',
			'give_'            => 'GiveWP',
			'itsec_'           => 'Solid Security',
			'wpactionscheduler_' => 'Action Scheduler',
		);
		foreach ( $families as $prefix => $label ) {
			if ( 0 === strpos( $suffix, $prefix ) ) {
				return $label;
			}
		}
		if ( preg_match( '/^wf(?:hits|logins|blocks7|config|status|issues|filemods|securityevents|blockediplog|knownfilelist)$/D', $suffix ) ) {
			return 'Wordfence';
		}
		return __( 'Unknown', 'assistkit-site-optimizer-toolkit' );
	}

	/** Require both relative and absolute change. No alerts for a new or missing table. */
	private static function unusual( $now, $then, $days ) {
		if ( null === $then || null === $now ) {
			return false;
		}
		$bytes = ( 7 === $days ? 50 : 200 ) * MB_IN_BYTES;
		$ratio = 7 === $days ? 0.25 : 0.50;
		return $now - $then >= max( $bytes, $then * $ratio );
	}

	/** Get chart totals, loading individual table maps only for the dates used. */
	public static function report() {
		$history = self::history();
		$date    = array_key_last( $history );
		if ( ! $date ) {
			return array();
		}
		$sizes = get_option( self::TABLES . $date, array() );
		if ( ! is_array( $sizes ) || empty( $sizes ) ) {
			return array();
		}
		$latest   = $history[ $date ];
		$previous = array_keys( $history );
		array_pop( $previous );
		$dates = array(
			'previous' => end( $previous ),
			7          => self::day_before( $date, 7 ),
			30         => self::day_before( $date, 30 ),
		);
		$maps   = array();
		$deltas = array();
		foreach ( $dates as $key => $day ) {
			$ref          = $history[ $day ] ?? array();
			$maps[ $key ] = $ref ? (array) get_option( self::TABLES . $day, array() ) : array();
			foreach ( array( 'total', 'autoload' ) as $metric ) {
				$deltas[ $metric ][ $key ] = isset( $ref[ $metric ], $latest[ $metric ] ) ? $latest[ $metric ] - $ref[ $metric ] : null;
			}
		}

		// "New" means first seen relative to the oldest available reading in the last month.
		$baseline = '';
		foreach ( $previous as $day ) {
			if ( $day >= $dates[30] ) {
				$baseline = $day;
				break;
			}
		}
		$original = $baseline ? (array) get_option( self::TABLES . $baseline, array() ) : array();
		$rows     = array();
		$new      = 0;
		$alerts   = array();
		$sort     = $maps[7] ? 7 : ( $maps['previous'] ? 'previous' : 'size' );

		foreach ( $sizes as $name => $size ) {
			$is_new = $original && ! isset( $original[ $name ] );
			$new   += (int) $is_new;
			$row    = array(
				'name'   => $name,
				'owner'  => self::owner( $name ),
				'size'   => $size,
				'new'    => $is_new,
				'review' => false,
			);
			foreach ( $maps as $key => $map ) {
				$before      = $map[ $name ] ?? null;
				$row[ $key ] = null === $before ? null : $size - $before;
				if ( 'previous' !== $key && self::unusual( $size, $before, $key ) && ! $row['review'] ) {
					$row['review']    = true;
					$alerts[ $name ] = array( $key, $row[ $key ] );
				}
			}
			$rows[] = $row;
		}
		usort(
			$rows,
			static function ( $a, $b ) use ( $sort ) {
				return ( ( $b[ $sort ] ?? PHP_INT_MIN ) <=> ( $a[ $sort ] ?? PHP_INT_MIN ) ) ?: ( $b['size'] <=> $a['size'] );
			}
		);
		$message = '';
		if ( $alerts ) {
			foreach ( $rows as $row ) {
				if ( $row['review'] ) {
					list( $span, $amount ) = $alerts[ $row['name'] ];
					$message = sprintf(
						/* translators: 1: database table name, 2: change in size, 3: calendar days. */
						__( '%1$s grew by about %2$s over %3$d days. Check its retention settings and recent activity.', 'assistkit-site-optimizer-toolkit' ),
						$row['name'], size_format( $amount, 1 ), $span
					);
					break;
				}
			}
		}
		foreach ( array( 7, 30 ) as $span ) {
			if ( ! $message && self::unusual( $latest['total'], $history[ $dates[ $span ] ]['total'] ?? null, $span ) ) {
				$message = sprintf(
					/* translators: 1: change in size, 2: calendar days. */
					__( 'Total table size grew by about %1$s over %2$d days. Review the largest changes.', 'assistkit-site-optimizer-toolkit' ),
					size_format( $deltas['total'][ $span ], 1 ), $span
				);
			}
		}
		$limit = AssistKit_SOT_Autoload_Options::get_autoload_threshold();
		if ( ! $message && $latest['autoload'] >= $limit && $deltas['autoload'][7] >= 256 * KB_IN_BYTES ) {
			$message = sprintf(
				/* translators: %s: increase in the size of autoloaded options. */
				__( 'Autoloaded options grew by %s in a week and reached the Site Health threshold. Review the Options tab.', 'assistkit-site-optimizer-toolkit' ),
				size_format( $deltas['autoload'][7], 1 )
			);
		}
		$stale = time() - $latest['time'] > 2 * DAY_IN_SECONDS;
		return compact( 'history', 'latest', 'dates', 'deltas', 'baseline', 'new', 'rows', 'message', 'stale', 'sort' );
	}

	public static function get_diagnostic_result() {
		$data = self::report();
		$item = array(
			'id'           => 'database_growth',
			'group'        => 'performance_environment',
			'label'        => __( 'Database growth', 'assistkit-site-optimizer-toolkit' ),
			'status'       => 'informational',
			'summary'      => __( 'The first reading is pending. Open Growth to take it now or wait for the daily check.', 'assistkit-site-optimizer-toolkit' ),
			'details'      => '',
			'action_url'   => admin_url( 'admin.php?page=assistkit-site-optimizer-toolkit&database_tab=growth#wpa-sot-section-database' ),
			'action_label' => __( 'Review database growth', 'assistkit-site-optimizer-toolkit' ),
		);
		if ( ! $data ) {
			return $item;
		}
		$item['details'] = sprintf(
			/* translators: 1: estimated size, 2: table count, 3: snapshot date. */
			__( 'About %1$s across %2$d tables on %3$s. Measurements include data and indexes.', 'assistkit-site-optimizer-toolkit' ),
			size_format( $data['latest']['total'], 1 ), $data['latest']['count'], wp_date( get_option( 'date_format' ), $data['latest']['time'] )
		);
		if ( $data['stale'] ) {
			$item['summary'] = __( 'No reading in the last two days. Check scheduled tasks or refresh the Growth tab.', 'assistkit-site-optimizer-toolkit' );
		} elseif ( $data['message'] ) {
			$item['status']  = 'recommended';
			$item['summary'] = $data['message'];
		} elseif ( null !== $data['deltas']['total'][7] || null !== $data['deltas']['total'][30] ) {
			$item['status']  = 'good';
			$item['summary'] = __( 'No unusual growth was detected in the available comparisons.', 'assistkit-site-optimizer-toolkit' );
		} else {
			$item['summary'] = __( 'Collecting daily readings for the first weekly or monthly comparison.', 'assistkit-site-optimizer-toolkit' );
		}
		return $item;
	}
}
