<?php

defined( 'ABSPATH' ) || exit;

/**
 * Read and manage the autoload state of WordPress options.
 *
 * The manager never exposes option values and only changes the autoload column.
 */
class AssistKit_SOT_Autoload_Options {

	const CHANGE_LOG_OPTION   = 'assistkit_sot_autoload_changes';
	const TABLE_LIMIT         = 20;
	const SCAN_LIMIT          = 50;
	const SCAN_CACHE_KEY      = 'assistkit_sot_autoload_source_scan';
	const SCAN_SCHEMA_VERSION = '3';
	const MAX_SCAN_FILE_SIZE  = 524288;
	const MAX_FILES_PER_SOURCE = 300;
	const MAX_SCAN_FILES_TOTAL = 5000;
	const MAX_SCAN_SECONDS     = 12;

	/**
	 * Return all data needed to render the autoload manager.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_manager_data() {
		global $wpdb;

		$autoload_values = self::get_autoload_values();
		$rows            = array();
		if ( $autoload_values ) {
			$placeholders = implode( ', ', array_fill( 0, count( $autoload_values ), '%s' ) );
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT option_name, autoload, LENGTH(option_value) AS option_size
					FROM {$wpdb->options}
					WHERE autoload IN ({$placeholders})
					ORDER BY option_size DESC, option_name ASC",
					$autoload_values
				),
				ARRAY_A
			);
		}

		$total_bytes      = 0;
		$manageable_bytes = 0;
		$protected_bytes  = 0;
		$total_count      = 0;
		$manageable_count = 0;
		$protected_count  = 0;
		$manageable_candidates = array();
		$manageable_rows  = array();
		$protected_rows   = array();

		foreach ( (array) $rows as $row ) {
			$option_name = isset( $row['option_name'] ) ? (string) $row['option_name'] : '';
			$option_size = isset( $row['option_size'] ) ? absint( $row['option_size'] ) : 0;
			$autoload    = isset( $row['autoload'] ) ? (string) $row['autoload'] : '';

			if ( '' === $option_name ) {
				continue;
			}

			++$total_count;
			$total_bytes += $option_size;

			if ( self::is_internal_option( $option_name ) ) {
				++$protected_count;
				$protected_bytes += $option_size;
				continue;
			}

			if ( self::is_protected_option( $option_name ) ) {
				++$protected_count;
				$protected_bytes += $option_size;
				if ( count( $protected_rows ) < self::TABLE_LIMIT ) {
					$protected_rows[] = self::prepare_protected_row( $option_name, $option_size, $autoload );
				}
				continue;
			}

			++$manageable_count;
			$manageable_bytes += $option_size;
			if ( count( $manageable_candidates ) < self::SCAN_LIMIT ) {
				$manageable_candidates[] = array(
					'option_name' => $option_name,
					'option_size' => $option_size,
					'autoload'    => $autoload,
				);
			}
		}

		$scan_option_names = array();
		foreach ( $manageable_candidates as $candidate ) {
			$option_name = isset( $candidate['option_name'] ) ? (string) $candidate['option_name'] : '';
			if ( '' === $option_name ) {
				continue;
			}

			$initial_source = self::determine_source( $option_name );
			$confidence     = isset( $initial_source['confidence'] ) ? (string) $initial_source['confidence'] : 'none';

			if ( in_array( $confidence, array( 'none', 'low', 'medium' ), true ) ) {
				$scan_option_names[] = $option_name;
			}
		}
		$scan_results      = self::scan_option_sources( $scan_option_names );

		foreach ( array_slice( $manageable_candidates, 0, self::TABLE_LIMIT ) as $candidate ) {
			$manageable_rows[] = self::prepare_manageable_row(
				(string) $candidate['option_name'],
				absint( $candidate['option_size'] ),
				(string) $candidate['autoload'],
				$scan_results
			);
		}

		$threshold = self::get_autoload_threshold();

		return array(
			'summary'   => array(
				'total_count'      => $total_count,
				'total_bytes'      => $total_bytes,
				'manageable_count' => $manageable_count,
				'manageable_bytes' => $manageable_bytes,
				'protected_count'  => $protected_count,
				'protected_bytes'  => $protected_bytes,
				'threshold'        => $threshold,
				'needs_review'     => $total_bytes >= $threshold,
			),
			'options'   => $manageable_rows,
			'protected' => $protected_rows,
			'changes'   => self::get_recorded_changes(),
		);
	}

	/**
	 * Disable autoload for one currently autoloaded, non-protected option.
	 *
	 * @param string $option_name Option name.
	 * @return true|WP_Error
	 */
	public static function disable_autoload( $option_name ) {
		$option_name = self::normalize_option_name( $option_name );

		if ( '' === $option_name ) {
			return new WP_Error( 'assistkit_sot_invalid_option', __( 'The selected option is invalid.', 'assistkit-site-optimizer-toolkit' ) );
		}

		if ( self::is_internal_option( $option_name ) || self::is_protected_option( $option_name ) ) {
			return new WP_Error( 'assistkit_sot_protected_option', __( 'This option is protected and cannot be changed by AssistKit.', 'assistkit-site-optimizer-toolkit' ) );
		}

		$row = self::get_option_row( $option_name );

		if ( empty( $row ) ) {
			return new WP_Error( 'assistkit_sot_missing_option', __( 'The selected option no longer exists.', 'assistkit-site-optimizer-toolkit' ) );
		}

		$previous_autoload = isset( $row['autoload'] ) ? (string) $row['autoload'] : '';

		if ( ! self::is_autoloaded_value( $previous_autoload ) ) {
			return new WP_Error( 'assistkit_sot_already_disabled', __( 'Autoload is already disabled for this option.', 'assistkit-site-optimizer-toolkit' ) );
		}

		if ( ! self::set_autoload_raw( $option_name, 'no' ) ) {
			return new WP_Error( 'assistkit_sot_autoload_update_failed', __( 'AssistKit could not disable autoload for this option.', 'assistkit-site-optimizer-toolkit' ) );
		}

		$changes                 = self::get_change_log();
		$changes[ $option_name ] = array(
			'previous_autoload' => $previous_autoload,
			'changed_at'        => time(),
			'user_id'           => get_current_user_id(),
		);
		self::save_change_log( $changes );

		return true;
	}

	/**
	 * Restore the autoload state saved when AssistKit disabled an option.
	 *
	 * @param string $option_name Option name.
	 * @return true|WP_Error
	 */
	public static function restore_autoload( $option_name ) {
		$option_name = self::normalize_option_name( $option_name );
		$changes     = self::get_change_log();

		if ( '' === $option_name || empty( $changes[ $option_name ] ) ) {
			return new WP_Error( 'assistkit_sot_missing_change', __( 'AssistKit does not have a saved autoload change for this option.', 'assistkit-site-optimizer-toolkit' ) );
		}

		$row = self::get_option_row( $option_name );

		if ( empty( $row ) ) {
			unset( $changes[ $option_name ] );
			self::save_change_log( $changes );
			return new WP_Error( 'assistkit_sot_missing_option', __( 'The selected option no longer exists.', 'assistkit-site-optimizer-toolkit' ) );
		}

		$previous_autoload = isset( $changes[ $option_name ]['previous_autoload'] )
			? (string) $changes[ $option_name ]['previous_autoload']
			: 'yes';

		if ( ! self::is_autoloaded_value( $previous_autoload ) ) {
			$previous_autoload = 'yes';
		}

		if ( ! self::set_autoload_raw( $option_name, $previous_autoload ) ) {
			return new WP_Error( 'assistkit_sot_autoload_restore_failed', __( 'AssistKit could not restore autoload for this option.', 'assistkit-site-optimizer-toolkit' ) );
		}

		unset( $changes[ $option_name ] );
		self::save_change_log( $changes );

		return true;
	}

	/**
	 * Output the complete manager panel.
	 *
	 * @param array<string, mixed>|null $data Optional prepared data.
	 * @return void
	 */
	public static function render_manager( $data = null ) {
		if ( null === $data ) {
			$data = self::get_manager_data();
		}

		$summary   = isset( $data['summary'] ) && is_array( $data['summary'] ) ? $data['summary'] : array();
		$options   = isset( $data['options'] ) && is_array( $data['options'] ) ? $data['options'] : array();
		$protected = isset( $data['protected'] ) && is_array( $data['protected'] ) ? $data['protected'] : array();
		$changes   = isset( $data['changes'] ) && is_array( $data['changes'] ) ? $data['changes'] : array();
		?>
		<section class="assistkit-sot-autoload-manager" data-assistkit-sot-autoload-manager>
			<div class="assistkit-sot-autoload-heading">
				<div>
					<h2><?php echo esc_html__( 'Autoloaded Options Manager', 'assistkit-site-optimizer-toolkit' ); ?></h2>
					<p><?php echo esc_html__( 'Review the largest non-protected options WordPress loads automatically. Disabling autoload keeps the option in the database and available to its plugin when requested.', 'assistkit-site-optimizer-toolkit' ); ?></p>
				</div>
				<span class="wpa-sot-status-pill <?php echo ! empty( $summary['needs_review'] ) ? 'is-warning' : 'is-active'; ?>">
					<?php echo ! empty( $summary['needs_review'] ) ? esc_html__( 'Review recommended', 'assistkit-site-optimizer-toolkit' ) : esc_html__( 'Within guidance', 'assistkit-site-optimizer-toolkit' ); ?>
				</span>
			</div>

			<div class="assistkit-sot-autoload-summary">
				<?php self::render_summary_item( __( 'Total autoloaded', 'assistkit-site-optimizer-toolkit' ), size_format( absint( $summary['total_bytes'] ?? 0 ), 1 ), sprintf(
					/* translators: %d: Number of options in this group. */
					_n( '%d option', '%d options', absint( $summary['total_count'] ?? 0 ), 'assistkit-site-optimizer-toolkit' ), absint( $summary['total_count'] ?? 0 ) ) ); ?>
				<?php self::render_summary_item( __( 'Manageable', 'assistkit-site-optimizer-toolkit' ), size_format( absint( $summary['manageable_bytes'] ?? 0 ), 1 ), sprintf(
					/* translators: %d: Number of options in this group. */
					_n( '%d option', '%d options', absint( $summary['manageable_count'] ?? 0 ), 'assistkit-site-optimizer-toolkit' ), absint( $summary['manageable_count'] ?? 0 ) ) ); ?>
				<?php self::render_summary_item( __( 'Protected or internal', 'assistkit-site-optimizer-toolkit' ), size_format( absint( $summary['protected_bytes'] ?? 0 ), 1 ), sprintf(
					/* translators: %d: Number of options in this group. */
					_n( '%d option', '%d options', absint( $summary['protected_count'] ?? 0 ), 'assistkit-site-optimizer-toolkit' ), absint( $summary['protected_count'] ?? 0 ) ) ); ?>
				<?php self::render_summary_item( __( 'Site Health threshold', 'assistkit-site-optimizer-toolkit' ), size_format( absint( $summary['threshold'] ?? 800000 ), 1 ), __( 'WordPress warning level', 'assistkit-site-optimizer-toolkit' ) ); ?>
			</div>

			<div class="assistkit-sot-autoload-notice">
				<strong><?php echo esc_html__( 'Use this selectively.', 'assistkit-site-optimizer-toolkit' ); ?></strong>
				<span><?php echo esc_html__( 'A large option is not necessarily unnecessary. A possible orphan means a high-confidence source match was found but that plugin, theme, or framework is not currently installed. Disable autoload selectively, then test the site.', 'assistkit-site-optimizer-toolkit' ); ?></span>
			</div>

			<div class="assistkit-sot-autoload-section">
				<div class="assistkit-sot-autoload-section-heading">
					<div>
						<h3><?php echo esc_html__( 'Largest Manageable Autoloaded Options', 'assistkit-site-optimizer-toolkit' ); ?></h3>
						<p><?php echo esc_html( sprintf(
							/* translators: %d: Maximum number of displayed options. */
							__( 'Showing up to the %d largest currently autoloaded options that are not protected by AssistKit.', 'assistkit-site-optimizer-toolkit' ), self::TABLE_LIMIT ) ); ?></p>
					</div>
				</div>

				<?php if ( ! empty( $options ) ) : ?>
					<div class="assistkit-sot-table-wrap">
						<table class="widefat striped assistkit-sot-autoload-table">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html__( 'Option', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Likely source', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Size', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Autoload', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Assessment', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col" class="assistkit-sot-autoload-action-column"><?php echo esc_html__( 'Action', 'assistkit-site-optimizer-toolkit' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $options as $row ) : ?>
									<?php self::render_manageable_row( $row ); ?>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php else : ?>
					<p class="assistkit-sot-empty-state"><?php echo esc_html__( 'No manageable autoloaded options are currently available to review.', 'assistkit-site-optimizer-toolkit' ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $changes ) ) : ?>
				<div class="assistkit-sot-autoload-section assistkit-sot-autoload-changes">
					<div class="assistkit-sot-autoload-section-heading">
						<div>
							<h3><?php echo esc_html__( 'AssistKit Changes', 'assistkit-site-optimizer-toolkit' ); ?></h3>
							<p><?php echo esc_html__( 'These options were disabled through AssistKit. Re-enable autoload if testing shows that a related feature needs its original loading behaviour.', 'assistkit-site-optimizer-toolkit' ); ?></p>
						</div>
					</div>
					<div class="assistkit-sot-table-wrap">
						<table class="widefat striped assistkit-sot-autoload-table">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html__( 'Option', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Likely source', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Size', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Previous state', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Changed', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col" class="assistkit-sot-autoload-action-column"><?php echo esc_html__( 'Action', 'assistkit-site-optimizer-toolkit' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $changes as $row ) : ?>
									<?php self::render_change_row( $row ); ?>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $protected ) ) : ?>
				<details class="assistkit-sot-autoload-protected">
					<summary><?php echo esc_html__( 'View largest protected WordPress options', 'assistkit-site-optimizer-toolkit' ); ?></summary>
					<p><?php echo esc_html__( 'These core-managed options contribute to the total but cannot be changed here. They are shown only to explain the autoload footprint.', 'assistkit-site-optimizer-toolkit' ); ?></p>
					<div class="assistkit-sot-table-wrap">
						<table class="widefat striped assistkit-sot-autoload-table assistkit-sot-autoload-table--protected">
							<thead>
								<tr>
									<th scope="col"><?php echo esc_html__( 'Option', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Size', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th scope="col"><?php echo esc_html__( 'Purpose', 'assistkit-site-optimizer-toolkit' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $protected as $row ) : ?>
									<tr>
										<td data-label="<?php echo esc_attr__( 'Option', 'assistkit-site-optimizer-toolkit' ); ?>"><code><?php echo esc_html( $row['option_name'] ); ?></code></td>
										<td data-label="<?php echo esc_attr__( 'Size', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( $row['size_label'] ); ?></td>
										<td data-label="<?php echo esc_attr__( 'Purpose', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( $row['purpose'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</details>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Output the initial loading shell while source ownership is analyzed by AJAX.
	 *
	 * @return void
	 */
	public static function render_loading_shell() {
		?>
		<section class="assistkit-sot-autoload-manager assistkit-sot-autoload-manager--loading" data-assistkit-sot-autoload-manager data-assistkit-sot-autoload-loader aria-busy="true">
			<div class="assistkit-sot-autoload-heading">
				<div>
					<h2><?php echo esc_html__( 'Autoloaded Options Manager', 'assistkit-site-optimizer-toolkit' ); ?></h2>
					<p><?php echo esc_html__( 'Review the largest non-protected options WordPress loads automatically. Disabling autoload keeps the option in the database and available to its plugin when requested.', 'assistkit-site-optimizer-toolkit' ); ?></p>
				</div>
			</div>

			<div class="assistkit-sot-autoload-loading" role="status" aria-live="polite">
				<span class="spinner is-active" aria-hidden="true"></span>
				<div>
					<strong><?php echo esc_html__( 'Scanning autoloaded options…', 'assistkit-site-optimizer-toolkit' ); ?></strong>
					<span><?php echo esc_html( sprintf(
						/* translators: %d: Maximum number of options scanned. */
						__( 'AssistKit is checking up to the %d largest options against installed plugin and theme code.', 'assistkit-site-optimizer-toolkit' ), self::SCAN_LIMIT ) ); ?></span>
				</div>
			</div>
		</section>
		<?php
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
		<div class="assistkit-sot-autoload-summary-item">
			<span><?php echo esc_html( $label ); ?></span>
			<strong><?php echo esc_html( $value ); ?></strong>
			<small><?php echo esc_html( $note ); ?></small>
		</div>
		<?php
	}

	/**
	 * Render one manageable option row.
	 *
	 * @param array<string, mixed> $row Row data.
	 * @return void
	 */
	private static function render_manageable_row( $row ) {
		$option_name = isset( $row['option_name'] ) ? (string) $row['option_name'] : '';
		?>
		<tr>
			<td data-label="<?php echo esc_attr__( 'Option', 'assistkit-site-optimizer-toolkit' ); ?>"><code><?php echo esc_html( $option_name ); ?></code></td>
			<td data-label="<?php echo esc_attr__( 'Likely source', 'assistkit-site-optimizer-toolkit' ); ?>">
				<?php self::render_source_details( $row['source'] ?? array() ); ?>
			</td>
			<td data-label="<?php echo esc_attr__( 'Size', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( $row['size_label'] ?? '' ); ?></td>
			<td data-label="<?php echo esc_attr__( 'Autoload', 'assistkit-site-optimizer-toolkit' ); ?>"><span class="assistkit-sot-autoload-state"><?php echo esc_html( $row['autoload_label'] ?? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) ); ?></span></td>
			<td data-label="<?php echo esc_attr__( 'Assessment', 'assistkit-site-optimizer-toolkit' ); ?>"><span class="assistkit-sot-autoload-assessment assistkit-sot-autoload-assessment--<?php echo esc_attr( $row['assessment']['state'] ?? 'neutral' ); ?>"><?php echo esc_html( $row['assessment']['label'] ?? __( 'Review', 'assistkit-site-optimizer-toolkit' ) ); ?></span></td>
			<td data-label="<?php echo esc_attr__( 'Action', 'assistkit-site-optimizer-toolkit' ); ?>" class="assistkit-sot-autoload-action-column">
				<button type="button" class="button button-secondary assistkit-sot-autoload-action" data-operation="disable" data-option="<?php echo esc_attr( $option_name ); ?>">
					<?php echo esc_html__( 'Disable autoload', 'assistkit-site-optimizer-toolkit' ); ?>
				</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Render a concise source label and status without exposing option values.
	 *
	 * @param array<string, mixed> $source Source data.
	 * @return void
	 */
	private static function render_source_details( $source ) {
		$label  = isset( $source['label'] ) ? (string) $source['label'] : __( 'Unknown source', 'assistkit-site-optimizer-toolkit' );
		$detail = isset( $source['detail'] ) ? (string) $source['detail'] : '';
		?>
		<strong><?php echo esc_html( $label ); ?></strong>
		<?php if ( '' !== $detail ) : ?>
			<small><?php echo esc_html( $detail ); ?></small>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render one recorded change row.
	 *
	 * @param array<string, mixed> $row Row data.
	 * @return void
	 */
	private static function render_change_row( $row ) {
		$option_name = isset( $row['option_name'] ) ? (string) $row['option_name'] : '';
		?>
		<tr>
			<td data-label="<?php echo esc_attr__( 'Option', 'assistkit-site-optimizer-toolkit' ); ?>"><code><?php echo esc_html( $option_name ); ?></code></td>
			<td data-label="<?php echo esc_attr__( 'Likely source', 'assistkit-site-optimizer-toolkit' ); ?>">
				<?php self::render_source_details( $row['source'] ?? array() ); ?>
			</td>
			<td data-label="<?php echo esc_attr__( 'Size', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( $row['size_label'] ?? '' ); ?></td>
			<td data-label="<?php echo esc_attr__( 'Previous state', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( $row['previous_label'] ?? __( 'Enabled', 'assistkit-site-optimizer-toolkit' ) ); ?></td>
			<td data-label="<?php echo esc_attr__( 'Changed', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( $row['changed_label'] ?? '' ); ?></td>
			<td data-label="<?php echo esc_attr__( 'Action', 'assistkit-site-optimizer-toolkit' ); ?>" class="assistkit-sot-autoload-action-column">
				<button type="button" class="button button-secondary assistkit-sot-autoload-action" data-operation="restore" data-option="<?php echo esc_attr( $option_name ); ?>">
					<?php echo esc_html__( 'Re-enable autoload', 'assistkit-site-optimizer-toolkit' ); ?>
				</button>
			</td>
		</tr>
		<?php
	}

	/**
	 * Prepare one manageable row.
	 *
	 * @param string $option_name Option name.
	 * @param int    $option_size Size in bytes.
	 * @param string                     $autoload Autoload database value.
	 * @param array<string, array>|array $scan_results Source-code scan results keyed by option name.
	 * @return array<string, mixed>
	 */
	private static function prepare_manageable_row( $option_name, $option_size, $autoload, $scan_results = array() ) {
		$source = self::determine_source( $option_name, $scan_results );

		return array(
			'option_name'   => $option_name,
			'size'          => $option_size,
			'size_label'    => size_format( $option_size, 1 ),
			'autoload'      => $autoload,
			'autoload_label'=> self::get_autoload_label( $autoload ),
			'source'        => $source,
			'assessment'    => self::get_assessment( $option_size, $source ),
		);
	}

	/**
	 * Prepare one protected row.
	 *
	 * @param string $option_name Option name.
	 * @param int    $option_size Size in bytes.
	 * @param string $autoload Autoload database value.
	 * @return array<string, mixed>
	 */
	private static function prepare_protected_row( $option_name, $option_size, $autoload ) {
		return array(
			'option_name'    => $option_name,
			'size'           => $option_size,
			'size_label'     => size_format( $option_size, 1 ),
			'autoload'       => $autoload,
			'autoload_label' => self::get_autoload_label( $autoload ),
			'purpose'        => self::get_protected_purpose( $option_name ),
		);
	}

	/**
	 * Return recorded AssistKit changes that still represent disabled options.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_recorded_changes() {
		$changes       = self::get_change_log();
		$clean_changes = $changes;
		$rows          = array();

		foreach ( $changes as $option_name => $change ) {
			$row = self::get_option_row( $option_name );

			if ( empty( $row ) || self::is_autoloaded_value( $row['autoload'] ?? '' ) ) {
				unset( $clean_changes[ $option_name ] );
				continue;
			}

			$source      = self::determine_source( $option_name );
			$changed_at  = isset( $change['changed_at'] ) ? absint( $change['changed_at'] ) : 0;
			$option_size = isset( $row['option_size'] ) ? absint( $row['option_size'] ) : 0;

			$rows[] = array(
				'option_name'   => $option_name,
				'size'          => $option_size,
				'size_label'    => size_format( $option_size, 1 ),
				'source'        => $source,
				'previous_label'=> self::get_autoload_label( $change['previous_autoload'] ?? 'yes' ),
				'changed_at'    => $changed_at,
				'changed_label' => $changed_at
					? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $changed_at )
					: __( 'Unknown', 'assistkit-site-optimizer-toolkit' ),
			);
		}

		if ( $clean_changes !== $changes ) {
			self::save_change_log( $clean_changes );
		}

		usort(
			$rows,
			static function ( $a, $b ) {
				return (int) ( $b['changed_at'] ?? 0 ) - (int) ( $a['changed_at'] ?? 0 );
			}
		);

		return $rows;
	}

	/**
	 * Return one option row without loading or exposing its value.
	 *
	 * @param string $option_name Option name.
	 * @return array<string, mixed>|null
	 */
	private static function get_option_row( $option_name ) {
		global $wpdb;

		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT option_name, autoload, LENGTH(option_value) AS option_size FROM {$wpdb->options} WHERE option_name = %s LIMIT 1",
				$option_name
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Set an exact supported autoload value and clear option caches.
	 *
	 * @param string $option_name Option name.
	 * @param string $autoload Autoload value.
	 * @return bool
	 */
	private static function set_autoload_raw( $option_name, $autoload ) {
		global $wpdb;

		$allowed_values = array( 'yes', 'no', 'on', 'off', 'auto', 'auto-on', 'auto-off' );
		$autoload       = in_array( $autoload, $allowed_values, true ) ? $autoload : 'no';

		if ( 'no' === $autoload && function_exists( 'wp_set_option_autoload' ) ) {
			$updated = wp_set_option_autoload( $option_name, false );

			if ( $updated ) {
				return true;
			}

			$current_row = self::get_option_row( $option_name );
			return ! empty( $current_row ) && ! self::is_autoloaded_value( $current_row['autoload'] ?? '' );
		}

		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET autoload = %s WHERE option_name = %s",
				$autoload,
				$option_name
			)
		);

		if ( false === $updated ) {
			return false;
		}

		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( $option_name, 'options' );

		return true;
	}

	/** Share WordPress Site Health's limit between the Options and Growth tabs. */
	public static function get_autoload_threshold() {
		$threshold = (int) apply_filters( 'site_status_autoloaded_options_size_limit', 800000 );
		return $threshold > 0 ? $threshold : 800000;
	}

	/**
	 * Return raw values WordPress treats as autoloaded.
	 *
	 * @return string[]
	 */
	public static function get_autoload_values() {
		if ( function_exists( 'wp_autoload_values_to_autoload' ) ) {
			$values = wp_autoload_values_to_autoload();
			if ( is_array( $values ) ) {
				return array_values( array_unique( array_map( 'strval', $values ) ) );
			}
		}

		// Before 6.6, WordPress selected only rows with autoload set to yes.
		return array( 'yes' );
	}

	/**
	 * Whether a database value currently autoloads.
	 *
	 * @param string $autoload Autoload value.
	 * @return bool
	 */
	private static function is_autoloaded_value( $autoload ) {
		return in_array( (string) $autoload, self::get_autoload_values(), true );
	}

	/**
	 * Return a user-facing autoload label.
	 *
	 * @param string $autoload Autoload value.
	 * @return string
	 */
	private static function get_autoload_label( $autoload ) {
		$autoload = (string) $autoload;

		if ( in_array( $autoload, array( 'auto', 'auto-on', 'auto-off' ), true ) ) {
			return self::is_autoloaded_value( $autoload )
				? __( 'Automatic — enabled', 'assistkit-site-optimizer-toolkit' )
				: __( 'Automatic — disabled', 'assistkit-site-optimizer-toolkit' );
		}

		return self::is_autoloaded_value( $autoload )
			? __( 'Enabled', 'assistkit-site-optimizer-toolkit' )
			: __( 'Disabled', 'assistkit-site-optimizer-toolkit' );
	}

	/**
	 * Return an assessment for a row.
	 *
	 * @param int                  $option_size Size in bytes.
	 * @param array<string, mixed> $source Source data.
	 * @return array<string, string>
	 */
	private static function get_assessment( $option_size, $source ) {
		$state       = isset( $source['state'] ) ? (string) $source['state'] : 'unknown';
		$confidence  = isset( $source['confidence'] ) ? (string) $source['confidence'] : 'none';
		$source_type = isset( $source['source_type'] ) ? (string) $source['source_type'] : 'unknown';

		if ( 'absent' === $state && 'high' === $confidence ) {
			return array(
				'label' => __( 'Possible orphan', 'assistkit-site-optimizer-toolkit' ),
				'state' => 'warning',
			);
		}

		if ( 'inactive' === $state ) {
			if ( 'theme' === $source_type || 'theme_or_plugin' === $source_type ) {
				$label = __( 'Inactive theme setting — review', 'assistkit-site-optimizer-toolkit' );
			} elseif ( 'shared_framework' === $source_type ) {
				$label = __( 'Inactive shared setting — review', 'assistkit-site-optimizer-toolkit' );
			} else {
				$label = __( 'Inactive plugin — review', 'assistkit-site-optimizer-toolkit' );
			}

			return array(
				'label' => $label,
				'state' => 'warning',
			);
		}

		if ( 'unconfirmed' === $state ) {
			return array(
				'label' => $option_size >= 51200
					? __( 'Unconfirmed source — review', 'assistkit-site-optimizer-toolkit' )
					: __( 'Source unconfirmed', 'assistkit-site-optimizer-toolkit' ),
				'state' => $option_size >= 51200 ? 'warning' : 'neutral',
			);
		}

		if ( 'active' === $state ) {
			if ( 'low' === $confidence ) {
				return array(
					'label' => __( 'Possible active source', 'assistkit-site-optimizer-toolkit' ),
					'state' => 'neutral',
				);
			}

			if ( $option_size >= 102400 ) {
				return array(
					'label' => __( 'Active source · large', 'assistkit-site-optimizer-toolkit' ),
					'state' => 'warning',
				);
			}

			return array(
				'label' => 'shared_framework' === $source_type
					? __( 'Shared setting — in use', 'assistkit-site-optimizer-toolkit' )
					: __( 'Likely in use', 'assistkit-site-optimizer-toolkit' ),
				'state' => 'positive',
			);
		}

		if ( 'unknown' === $state && $option_size >= 51200 ) {
			return array(
				'label' => __( 'Unknown source — review', 'assistkit-site-optimizer-toolkit' ),
				'state' => 'warning',
			);
		}

		if ( $option_size >= 102400 ) {
			return array(
				'label' => __( 'Large — review', 'assistkit-site-optimizer-toolkit' ),
				'state' => 'warning',
			);
		}

		return array(
			'label' => __( 'Autoloaded', 'assistkit-site-optimizer-toolkit' ),
			'state' => 'neutral',
		);
	}

	/**
	 * Scan installed plugin and theme code for direct or safely constructed references to the largest options.
	 *
	 * Results are cached by the installed source fingerprint. Only options that are not
	 * already present in the cache are scanned, so disabling one option generally scans
	 * only the next newly visible candidate rather than repeating the entire operation.
	 *
	 * @param array<int, string> $option_names Option names, ordered by size.
	 * @return array<string, array<string, mixed>>
	 */
	private static function scan_option_sources( $option_names ) {
		$option_names = array_slice(
			array_values(
				array_unique(
					array_filter(
						array_map( array( __CLASS__, 'normalize_option_name' ), (array) $option_names )
					)
				)
			),
			0,
			self::SCAN_LIMIT
		);

		if ( empty( $option_names ) ) {
			return array();
		}

		$context     = self::get_source_context();
		$fingerprint = self::get_source_scan_fingerprint( $context );
		$cached      = get_transient( self::SCAN_CACHE_KEY );
		$results     = array();

		if ( is_array( $cached ) && isset( $cached['fingerprint'], $cached['results'] ) && hash_equals( (string) $cached['fingerprint'], $fingerprint ) && is_array( $cached['results'] ) ) {
			$results = $cached['results'];
		}

		$pending = array();
		foreach ( $option_names as $option_name ) {
			if ( ! array_key_exists( $option_name, $results ) ) {
				$pending[] = $option_name;
			}
		}

		if ( ! empty( $pending ) ) {
			$scan_payload = self::scan_sources_for_options( $pending, $context );
			$scanned      = isset( $scan_payload['matches'] ) && is_array( $scan_payload['matches'] ) ? $scan_payload['matches'] : array();
			$complete     = ! empty( $scan_payload['complete'] );

			foreach ( $pending as $option_name ) {
				if ( isset( $scanned[ $option_name ] ) ) {
					$results[ $option_name ] = $scanned[ $option_name ];
				} elseif ( $complete ) {
					$results[ $option_name ] = false;
				}
			}

			set_transient(
				self::SCAN_CACHE_KEY,
				array(
					'fingerprint' => $fingerprint,
					'results'     => $results,
					'scanned_at'  => time(),
				),
				12 * HOUR_IN_SECONDS
			);
		}

		$matches = array();
		foreach ( $option_names as $option_name ) {
			if ( isset( $results[ $option_name ] ) && is_array( $results[ $option_name ] ) ) {
				$matches[ $option_name ] = $results[ $option_name ];
			}
		}

		return $matches;
	}

	/**
	 * Build a cache fingerprint for installed plugin and theme source code.
	 *
	 * @param array<string, mixed> $context Installed source context.
	 * @return string
	 */
	private static function get_source_scan_fingerprint( $context ) {
		$parts = array( 'scanner:' . self::SCAN_SCHEMA_VERSION );

		foreach ( array_merge( (array) ( $context['plugins'] ?? array() ), (array) ( $context['themes'] ?? array() ) ) as $source ) {
			$parts[] = implode(
				'|',
				array(
					(string) ( $source['source_type'] ?? '' ),
					(string) ( $source['slug'] ?? '' ),
					(string) ( $source['version'] ?? '' ),
					(string) ( $source['modified'] ?? 0 ),
					! empty( $source['active'] ) ? '1' : '0',
				)
			);
		}

		sort( $parts, SORT_STRING );

		return hash( 'sha256', implode( "\n", $parts ) );
	}

	/**
	 * Search eligible installed sources for direct option definitions and safely constructed Options API names.
	 *
	 * @param array<int, string>  $option_names Option names.
	 * @param array<string, mixed> $context Installed source context.
	 * @return array{matches: array<string, array<string, mixed>>, complete: bool}
	 */
	private static function scan_sources_for_options( $option_names, $context ) {
		$matches          = array();
		$remaining        = array_fill_keys( $option_names, true );
		$option_fragments = array();
		foreach ( $option_names as $option_name ) {
			$option_fragments[ $option_name ] = self::get_option_scan_fragments( $option_name );
		}
		$file_count = 0;
		$complete   = true;
		$started_at = microtime( true );
		$sources    = array_merge( (array) ( $context['plugins'] ?? array() ), (array) ( $context['themes'] ?? array() ) );

		usort(
			$sources,
			static function ( $a, $b ) use ( $option_names ) {
				$a_affinity = self::get_source_scan_affinity( $a, $option_names );
				$b_affinity = self::get_source_scan_affinity( $b, $option_names );
				if ( $a_affinity !== $b_affinity ) {
					return $b_affinity - $a_affinity;
				}

				if ( ! empty( $a['active'] ) !== ! empty( $b['active'] ) ) {
					return ! empty( $a['active'] ) ? -1 : 1;
				}

				$priority = array( 'mu_plugin' => 0, 'plugin' => 1, 'theme' => 2 );
				return ( $priority[ $a['source_type'] ?? 'plugin' ] ?? 9 ) - ( $priority[ $b['source_type'] ?? 'plugin' ] ?? 9 );
			}
		);

		foreach ( $sources as $source ) {
			$files = self::get_source_php_files( $source );

			foreach ( $files as $file ) {
				++$file_count;
				if ( $file_count > self::MAX_SCAN_FILES_TOTAL || ( microtime( true ) - $started_at ) > self::MAX_SCAN_SECONDS ) {
					$complete = false;
					break 2;
				}

				$content = self::read_scan_file( $file );
				if ( '' === $content ) {
					continue;
				}

				$possible      = array();
				$content_lower = strtolower( $content );
				foreach ( array_keys( $remaining ) as $option_name ) {
					$needles = array_merge( array( strtolower( $option_name ) ), (array) ( $option_fragments[ $option_name ] ?? array() ) );
					foreach ( array_unique( $needles ) as $needle ) {
						if ( '' !== $needle && false !== strpos( $content_lower, $needle ) ) {
							$possible[] = $option_name;
							break;
						}
					}
				}

				if ( empty( $possible ) ) {
					continue;
				}

				$file_matches = self::find_option_references_in_php( $content, $possible );
				foreach ( $file_matches as $option_name => $scan_score ) {
					$candidate = array(
						'slug'          => (string) ( $source['slug'] ?? '' ),
						'name'          => (string) ( $source['name'] ?? '' ),
						'version'       => (string) ( $source['version'] ?? '' ),
						'active'        => ! empty( $source['active'] ),
						'source_type'   => (string) ( $source['source_type'] ?? 'plugin' ),
						'scan_score'    => $scan_score,
					);
					$candidate['scan_affinity'] = self::get_source_scan_affinity( $source, array( $option_name ) );

					if ( ! isset( $matches[ $option_name ] ) || self::is_better_scan_match( $candidate, $matches[ $option_name ] ) ) {
						$matches[ $option_name ] = $candidate;
						if ( $scan_score >= 100 ) {
							unset( $remaining[ $option_name ] );
						}
					}
				}

				if ( empty( $remaining ) ) {
					break 2;
				}
			}
		}

		return array(
			'matches'  => $matches,
			'complete' => $complete,
		);
	}

	/**
	 * Estimate how closely an installed source identifier resembles the options being scanned.
	 *
	 * This only affects scan order; it never establishes ownership by itself.
	 *
	 * @param array<string, mixed> $source Installed source.
	 * @param array<int, string>   $option_names Option names.
	 * @return int
	 */
	private static function get_source_scan_affinity( $source, $option_names ) {
		$identifiers = array_merge( (array) ( $source['aliases'] ?? array() ), (array) ( $source['prefixes'] ?? array() ) );
		$fragments   = array();

		foreach ( $identifiers as $identifier ) {
			$identifier = strtolower( (string) $identifier );
			if ( strlen( $identifier ) >= 5 ) {
				$fragments[] = $identifier;
			}
			foreach ( preg_split( '/[-_.]+/', $identifier ) as $fragment ) {
				if ( strlen( $fragment ) >= 5 ) {
					$fragments[] = $fragment;
				}
			}
		}

		$score = 0;
		foreach ( array_unique( $fragments ) as $fragment ) {
			foreach ( $option_names as $option_name ) {
				if ( false !== strpos( strtolower( $option_name ), $fragment ) ) {
					$score = max( $score, strlen( $fragment ) );
				}
			}
		}

		return $score;
	}

	/**
	 * Return PHP files that are safe and useful for ownership scanning.
	 *
	 * Dependency, test, generated asset, language, and cache directories are skipped.
	 *
	 * @param array<string, mixed> $source Installed source record.
	 * @return array<int, string>
	 */
	private static function get_source_php_files( $source ) {
		$root = isset( $source['root_path'] ) ? (string) $source['root_path'] : (string) ( $source['path'] ?? '' );
		$main = isset( $source['path'] ) ? (string) $source['path'] : '';

		if ( '' === $root ) {
			return array();
		}

		if ( is_file( $root ) ) {
			return 'php' === strtolower( pathinfo( $root, PATHINFO_EXTENSION ) ) ? array( $root ) : array();
		}

		if ( ! is_dir( $root ) || ! class_exists( 'RecursiveCallbackFilterIterator' ) ) {
			return array();
		}

		$files = array();
		if ( $main && is_file( $main ) && 'php' === strtolower( pathinfo( $main, PATHINFO_EXTENSION ) ) ) {
			$files[] = $main;
		}

		foreach ( (array) glob( trailingslashit( $root ) . '*.php' ) as $root_file ) {
			if ( count( $files ) >= self::MAX_FILES_PER_SOURCE ) {
				break;
			}
			if ( is_file( $root_file ) && ! in_array( $root_file, $files, true ) ) {
				$files[] = $root_file;
			}
		}

		$skip  = array(
			'vendor',
			'node_modules',
			'freemius',
			'sdk',
			'library',
			'libraries',
			'lib',
			'libs',
			'third-party',
			'third_party',
			'external',
			'tests',
			'test',
			'phpunit',
			'.git',
			'.svn',
			'languages',
			'language',
			'assets',
			'script',
			'style',
			'dist',
			'build',
			'cache',
			'tmp',
			'logs',
		);

		try {
			$directory = new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS );
			$filter    = new RecursiveCallbackFilterIterator(
				$directory,
				static function ( $current ) use ( $skip ) {
					if ( $current->isDir() ) {
						return ! in_array( strtolower( $current->getFilename() ), $skip, true );
					}

					return 'php' === strtolower( $current->getExtension() );
				}
			);
			$iterator  = new RecursiveIteratorIterator( $filter, RecursiveIteratorIterator::LEAVES_ONLY );

			foreach ( $iterator as $item ) {
				if ( count( $files ) >= self::MAX_FILES_PER_SOURCE ) {
					break;
				}

				if ( ! $item->isFile() || $item->isLink() || $item->getSize() > self::MAX_SCAN_FILE_SIZE ) {
					continue;
				}

				$path = $item->getPathname();
				if ( ! in_array( $path, $files, true ) ) {
					$files[] = $path;
				}
			}
		} catch ( Exception $exception ) {
			return array();
		}

		return $files;
	}

	/**
	 * Read a bounded PHP file for source scanning.
	 *
	 * @param string $file File path.
	 * @return string
	 */
	private static function read_scan_file( $file ) {
		if ( ! is_readable( $file ) || ! is_file( $file ) ) {
			return '';
		}

		$size = filesize( $file );
		if ( false === $size || $size <= 0 || $size > self::MAX_SCAN_FILE_SIZE ) {
			return '';
		}

		$content = file_get_contents( $file );
		return is_string( $content ) ? $content : '';
	}

	/**
	 * Find exact option strings used in definitions or WordPress Options API calls.
	 *
	 * @param string             $content PHP source.
	 * @param array<int, string> $option_names Candidate option names.
	 * @return array<string, int> Option names and match scores.
	 */
	private static function find_option_references_in_php( $content, $option_names ) {
		$lookup    = array_fill_keys( $option_names, true );
		$fragments = array();
		$matches   = array();
		$tokens    = token_get_all( $content );
		$clean     = array();

		foreach ( $option_names as $option_name ) {
			foreach ( self::get_option_scan_fragments( $option_name ) as $fragment ) {
				$fragments[ $fragment ][] = $option_name;
			}
		}

		foreach ( $tokens as $token ) {
			if ( is_array( $token ) && in_array( $token[0], array( T_WHITESPACE, T_COMMENT, T_DOC_COMMENT ), true ) ) {
				continue;
			}
			$clean[] = $token;
		}

		$count = count( $clean );
		for ( $index = 0; $index < $count; ++$index ) {
			$token = $clean[ $index ];
			if ( ! is_array( $token ) || T_CONSTANT_ENCAPSED_STRING !== $token[0] ) {
				continue;
			}

			$value       = strtolower( self::decode_php_string_token( $token[1] ) );
			$exact_name  = null;
			foreach ( $option_names as $option_name ) {
				if ( strtolower( $option_name ) === $value ) {
					$exact_name = $option_name;
					break;
				}
			}

			if ( null !== $exact_name && isset( $lookup[ $exact_name ] ) ) {
				$score = self::score_option_reference_context( $clean, $index );
				if ( $score > 0 && ( ! isset( $matches[ $exact_name ] ) || $score > $matches[ $exact_name ] ) ) {
					$matches[ $exact_name ] = $score;
				}
			}

			if ( ! isset( $fragments[ $value ] ) ) {
				continue;
			}

			$dynamic_score = self::score_dynamic_option_reference_context( $clean, $index );
			if ( $dynamic_score <= 0 ) {
				continue;
			}

			foreach ( $fragments[ $value ] as $option_name ) {
				if ( ! isset( $matches[ $option_name ] ) || $dynamic_score > $matches[ $option_name ] ) {
					$matches[ $option_name ] = $dynamic_score;
				}
			}
		}

		return $matches;
	}

	/**
	 * Return distinctive leading fragments that may be used to construct an option name.
	 *
	 * Only anchored namespace-like fragments are returned. Generic prefixes are excluded
	 * so a short string such as "wp_" or "settings_" cannot establish ownership.
	 *
	 * @param string $option_name Option name.
	 * @return array<int, string>
	 */
	private static function get_option_scan_fragments( $option_name ) {
		$option_name = strtolower( trim( (string) $option_name ) );
		if ( '' === $option_name ) {
			return array();
		}

		$candidates = array( $option_name );
		$trimmed    = ltrim( $option_name, '_' );
		if ( $trimmed !== $option_name ) {
			$candidates[] = $trimmed;
		}

		$fragments = array();
		$blocked   = array( 'wp_', 'option_', 'options_', 'setting_', 'settings_', 'plugin_', 'theme_', 'cache_', 'data_' );

		foreach ( $candidates as $candidate ) {
			$length = strlen( $candidate );
			for ( $index = 0; $index < $length; ++$index ) {
				if ( ! in_array( $candidate[ $index ], array( '_', '-', '.' ), true ) ) {
					continue;
				}

				$fragment = substr( $candidate, 0, $index + 1 );
				if ( strlen( $fragment ) < 6 || strlen( $fragment ) > 48 || in_array( $fragment, $blocked, true ) ) {
					continue;
				}

				$fragments[] = $fragment;
			}
		}

		usort(
			$fragments,
			static function ( $a, $b ) {
				return strlen( $a ) - strlen( $b );
			}
		);

		return array_values( array_unique( array_slice( $fragments, 0, 4 ) ) );
	}

	/**
	 * Score a namespace fragment used in a constant or dynamically assembled Options API call.
	 *
	 * @param array<int, mixed> $tokens Significant PHP tokens.
	 * @param int               $index String token index.
	 * @return int
	 */
	private static function score_dynamic_option_reference_context( $tokens, $index ) {
		$context_score = self::score_option_reference_context( $tokens, $index );

		if ( $context_score >= 100 ) {
			return 88;
		}
		if ( $context_score >= 95 ) {
			return 85;
		}
		if ( $context_score >= 75 ) {
			return 65;
		}

		return 0;
	}

	/**
	 * Decode a constant quoted PHP string token.
	 *
	 * @param string $raw Raw token text.
	 * @return string
	 */
	private static function decode_php_string_token( $raw ) {
		$raw = (string) $raw;
		if ( strlen( $raw ) < 2 ) {
			return '';
		}

		$quote = $raw[0];
		$value = substr( $raw, 1, -1 );

		if ( "'" === $quote ) {
			return str_replace( array( "\\'", '\\\\' ), array( "'", '\\' ), $value );
		}

		return stripcslashes( $value );
	}

	/**
	 * Score the code context around an exact option string.
	 *
	 * Definitions and write/register calls are stronger ownership evidence than reads.
	 *
	 * @param array<int, mixed> $tokens Significant PHP tokens.
	 * @param int               $index String token index.
	 * @return int
	 */
	private static function score_option_reference_context( $tokens, $index ) {
		$write_functions = array(
			'add_option',
			'update_option',
			'delete_option',
			'register_setting',
			'wp_set_option_autoload',
			'add_site_option',
			'update_site_option',
			'delete_site_option',
		);
		$read_functions = array( 'get_option', 'get_site_option' );
		$start          = max( 0, $index - 18 );

		for ( $cursor = $index - 1; $cursor >= $start; --$cursor ) {
			$token = $tokens[ $cursor ];

			if ( ';' === $token || '{' === $token || '}' === $token ) {
				break;
			}

			if ( is_array( $token ) && T_CONST === $token[0] ) {
				return 100;
			}

			if ( is_array( $token ) && T_STRING === $token[0] ) {
				$name = strtolower( (string) $token[1] );
				if ( 'define' === $name ) {
					return 100;
				}
				if ( in_array( $name, $write_functions, true ) ) {
					return 95;
				}
				if ( in_array( $name, $read_functions, true ) ) {
					return 75;
				}
			}
		}

		return 0;
	}

	/**
	 * Decide whether a newly found code reference is stronger than the saved match.
	 *
	 * @param array<string, mixed> $candidate Candidate source.
	 * @param array<string, mixed> $current Current source.
	 * @return bool
	 */
	private static function is_better_scan_match( $candidate, $current ) {
		$candidate_score = absint( $candidate['scan_score'] ?? 0 );
		$current_score   = absint( $current['scan_score'] ?? 0 );

		if ( $candidate_score !== $current_score ) {
			return $candidate_score > $current_score;
		}

		$candidate_affinity = absint( $candidate['scan_affinity'] ?? 0 );
		$current_affinity   = absint( $current['scan_affinity'] ?? 0 );
		if ( $candidate_affinity !== $current_affinity ) {
			return $candidate_affinity > $current_affinity;
		}

		if ( ! empty( $candidate['active'] ) !== ! empty( $current['active'] ) ) {
			return ! empty( $candidate['active'] );
		}

		$priority = array( 'mu_plugin' => 0, 'plugin' => 1, 'theme' => 2 );
		return ( $priority[ $candidate['source_type'] ?? 'plugin' ] ?? 9 ) < ( $priority[ $current['source_type'] ?? 'plugin' ] ?? 9 );
	}

	/**
	 * Convert a direct installed-code reference into the standard source result format.
	 *
	 * @param array<string, mixed> $source Installed source record.
	 * @return array<string, mixed>
	 */
	private static function resolve_code_scan_source( $source ) {
		$source_type = isset( $source['source_type'] ) ? (string) $source['source_type'] : 'plugin';
		$name        = isset( $source['name'] ) ? (string) $source['name'] : __( 'Installed software', 'assistkit-site-optimizer-toolkit' );
		$state       = ! empty( $source['active'] ) ? 'active' : 'inactive';
		$label_type  = 'theme' === $source_type
			? __( 'Theme', 'assistkit-site-optimizer-toolkit' )
			: ( 'mu_plugin' === $source_type ? __( 'MU plugin', 'assistkit-site-optimizer-toolkit' ) : __( 'Plugin', 'assistkit-site-optimizer-toolkit' ) );

		return array(
			'label'            => sprintf( '%1$s: %2$s', $label_type, $name ),
			'detail'           => self::get_confidence_label( 'high' ) . ' · ' . self::get_source_state_text( $state, $source_type ),
			'state'            => $state,
			'confidence'       => 'high',
			'confidence_label' => self::get_confidence_label( 'high' ),
			'source_type'      => $source_type,
			'evidence'         => array(),
		);
	}

	/**
	 * Estimate the source of an option using curated signatures and installed software metadata.
	 *
	 * @param string                     $option_name Option name.
	 * @param array<string, array>|array $scan_results Source-code scan results keyed by option name.
	 * @return array<string, mixed>
	 */
	private static function determine_source( $option_name, $scan_results = array() ) {
		$option_lower = strtolower( $option_name );

		if ( isset( $scan_results[ $option_name ] ) && is_array( $scan_results[ $option_name ] ) ) {
			return self::resolve_code_scan_source( $scan_results[ $option_name ] );
		}

		$context = self::get_source_context();
		$exact   = self::get_exact_option_signatures();

		if ( isset( $exact[ $option_lower ] ) ) {
			return self::resolve_signature( $exact[ $option_lower ], 'exact', $option_lower, $context );
		}

		$prefixes = self::get_prefix_signatures();
		usort(
			$prefixes,
			static function ( $a, $b ) {
				return strlen( (string) ( $b['match'] ?? '' ) ) - strlen( (string) ( $a['match'] ?? '' ) );
			}
		);

		foreach ( $prefixes as $signature ) {
			$prefix = isset( $signature['match'] ) ? strtolower( (string) $signature['match'] ) : '';
			if ( '' !== $prefix && 0 === strpos( $option_lower, $prefix ) ) {
				return self::resolve_signature( $signature, 'prefix', $prefix, $context );
			}
		}

		foreach ( self::get_pattern_signatures() as $signature ) {
			$pattern = isset( $signature['match'] ) ? (string) $signature['match'] : '';
			if ( '' !== $pattern && preg_match( $pattern, $option_lower ) ) {
				return self::resolve_signature( $signature, 'pattern', $pattern, $context );
			}
		}

		$best_match = null;
		$best_score = 0;

		foreach ( array_merge( $context['plugins'], $context['themes'] ) as $source ) {
			foreach ( (array) ( $source['prefixes'] ?? array() ) as $prefix ) {
				$prefix = strtolower( (string) $prefix );
				if ( strlen( $prefix ) < 5 ) {
					continue;
				}

				$matches = $option_lower === $prefix
					|| 0 === strpos( $option_lower, $prefix . '_' )
					|| 0 === strpos( $option_lower, $prefix . '-' )
					|| 0 === strpos( $option_lower, $prefix . '.' );

				if ( $matches && strlen( $prefix ) > $best_score ) {
					$best_match = $source;
					$best_score = strlen( $prefix );
				}
			}
		}

		if ( $best_match ) {
			$is_active   = ! empty( $best_match['active'] );
			$source_type = isset( $best_match['source_type'] ) ? (string) $best_match['source_type'] : 'plugin';
			$name        = isset( $best_match['name'] ) ? (string) $best_match['name'] : __( 'Installed software', 'assistkit-site-optimizer-toolkit' );
			$type_label  = 'theme' === $source_type ? __( 'theme', 'assistkit-site-optimizer-toolkit' ) : __( 'plugin', 'assistkit-site-optimizer-toolkit' );

			return array(
				'label'            => sprintf(
					/* translators: 1: Source type, 2: source name. */
					__( 'Possible %1$s: %2$s', 'assistkit-site-optimizer-toolkit' ), $type_label, $name ),
				'detail'           => $is_active
					? __( 'Low confidence · installed source is active', 'assistkit-site-optimizer-toolkit' )
					: __( 'Low confidence · installed source is inactive', 'assistkit-site-optimizer-toolkit' ),
				'state'            => $is_active ? 'active' : 'inactive',
				'confidence'       => 'low',
				'confidence_label' => __( 'Low confidence', 'assistkit-site-optimizer-toolkit' ),
				'source_type'      => $source_type,
				'evidence'         => array(
					__( 'The option name resembles an installed plugin or theme identifier.', 'assistkit-site-optimizer-toolkit' ),
					__( 'No exact or distinctive curated signature was available, so ownership is not confirmed.', 'assistkit-site-optimizer-toolkit' ),
				),
			);
		}

		return array(
			'label'            => __( 'Unknown source', 'assistkit-site-optimizer-toolkit' ),
			'detail'           => __( 'No reliable plugin, theme, or framework match was found', 'assistkit-site-optimizer-toolkit' ),
			'state'            => 'unknown',
			'confidence'       => 'none',
			'confidence_label' => '',
			'source_type'      => 'unknown',
			'evidence'         => array(),
		);
	}

	/**
	 * Resolve a curated signature against installed plugins, themes, MU plugins, and frameworks.
	 *
	 * @param array<string, mixed> $signature Signature definition.
	 * @param string               $match_type Match type.
	 * @param string               $matched_value Matched value.
	 * @param array<string, mixed> $context Source context.
	 * @return array<string, mixed>
	 */
	private static function resolve_signature( $signature, $match_type, $matched_value, $context ) {
		$name        = isset( $signature['name'] ) ? (string) $signature['name'] : __( 'Unknown source', 'assistkit-site-optimizer-toolkit' );
		$confidence  = isset( $signature['confidence'] ) ? (string) $signature['confidence'] : 'medium';
		$source_type = isset( $signature['source_type'] ) ? (string) $signature['source_type'] : 'plugin';
		$evidence    = array();

		if ( 'exact' === $match_type ) {
			$evidence[] = sprintf(
				/* translators: %s: Exact option name. */
				__( 'Exact recognized option name: %s', 'assistkit-site-optimizer-toolkit' ), $matched_value );
		} elseif ( 'prefix' === $match_type ) {
			$evidence[] = sprintf(
				/* translators: %s: Option name prefix. */
				__( 'Recognized option prefix: %s', 'assistkit-site-optimizer-toolkit' ), $matched_value );
		} else {
			$evidence[] = __( 'The option name matches a constrained plugin-family pattern.', 'assistkit-site-optimizer-toolkit' );
		}

		if ( 'shared_framework' === $source_type ) {
			$framework = isset( $signature['framework'] ) ? (string) $signature['framework'] : '';
			$detected  = 'freemius' === $framework
				? self::detect_freemius_plugins( (array) ( $context['plugins'] ?? array() ) )
				: array();
			$active    = array_values( array_filter( $detected, static function ( $item ) { return ! empty( $item['active'] ); } ) );
			$state     = ! empty( $active ) ? 'active' : ( ! empty( $detected ) ? 'inactive' : ( 'high' === $confidence ? 'absent' : 'unconfirmed' ) );

			if ( ! empty( $detected ) ) {
				$names = array_slice( array_values( array_unique( wp_list_pluck( $detected, 'name' ) ) ), 0, 3 );
				$evidence[] = sprintf(
					/* translators: %d: Number of plugins using this framework. */
					_n( 'The framework was detected in %d installed plugin.', 'The framework was detected in %d installed plugins.', count( $detected ), 'assistkit-site-optimizer-toolkit' ),
					count( $detected )
				);
				if ( ! empty( $names ) ) {
					$evidence[] = sprintf(
						/* translators: %s: Comma-separated plugin names. */
						__( 'Detected integrations: %s', 'assistkit-site-optimizer-toolkit' ), implode( ', ', $names ) );
				}
			} else {
				$evidence[] = __( 'No matching installed framework integration was detected.', 'assistkit-site-optimizer-toolkit' );
			}

			return array(
				'label'            => sprintf(
					/* translators: %s: Framework name. */
					__( 'Shared framework: %s', 'assistkit-site-optimizer-toolkit' ), $name ),
				'detail'           => self::get_confidence_label( $confidence ) . ' · ' . self::get_source_state_text( $state, $source_type ),
				'state'            => $state,
				'confidence'       => $confidence,
				'confidence_label' => self::get_confidence_label( $confidence ),
				'source_type'      => $source_type,
				'evidence'         => $evidence,
			);
		}

		$matches = self::find_sources_for_signature( $signature, $context );
		usort(
			$matches,
			static function ( $a, $b ) {
				if ( ! empty( $a['active'] ) !== ! empty( $b['active'] ) ) {
					return ! empty( $a['active'] ) ? -1 : 1;
				}
				$priority = array( 'mu_plugin' => 0, 'plugin' => 1, 'theme' => 2 );
				$a_type   = isset( $a['source_type'] ) ? (string) $a['source_type'] : 'plugin';
				$b_type   = isset( $b['source_type'] ) ? (string) $b['source_type'] : 'plugin';
				return ( $priority[ $a_type ] ?? 9 ) - ( $priority[ $b_type ] ?? 9 );
			}
		);

		if ( ! empty( $matches ) ) {
			$match      = $matches[0];
			$state      = ! empty( $match['active'] ) ? 'active' : 'inactive';
			$match_type = isset( $match['source_type'] ) ? (string) $match['source_type'] : 'plugin';
			$match_name = isset( $match['name'] ) ? (string) $match['name'] : $name;
			$match_slug = isset( $match['slug'] ) ? (string) $match['slug'] : '';
			$label_type = 'theme' === $match_type
				? __( 'Theme', 'assistkit-site-optimizer-toolkit' )
				: ( 'mu_plugin' === $match_type ? __( 'MU plugin', 'assistkit-site-optimizer-toolkit' ) : __( 'Plugin', 'assistkit-site-optimizer-toolkit' ) );
			$evidence_type = 'theme' === $match_type
				? __( 'theme', 'assistkit-site-optimizer-toolkit' )
				: ( 'mu_plugin' === $match_type ? __( 'must-use plugin', 'assistkit-site-optimizer-toolkit' ) : __( 'plugin', 'assistkit-site-optimizer-toolkit' ) );

			$evidence[] = sprintf(
				/* translators: 1: Source type, 2: name, 3: optional slug in parentheses. */
				__( 'Matching installed %1$s: %2$s%3$s', 'assistkit-site-optimizer-toolkit' ),
				$evidence_type,
				$match_name,
				$match_slug ? ' (' . $match_slug . ')' : ''
			);
			$evidence[] = ! empty( $match['active'] )
				? __( 'The matching source is currently active.', 'assistkit-site-optimizer-toolkit' )
				: __( 'The matching source is installed but inactive.', 'assistkit-site-optimizer-toolkit' );

			return array(
				'label'            => sprintf( '%1$s: %2$s', $label_type, $match_name ),
				'detail'           => self::get_confidence_label( $confidence ) . ' · ' . self::get_source_state_text( $state, $match_type ),
				'state'            => $state,
				'confidence'       => $confidence,
				'confidence_label' => self::get_confidence_label( $confidence ),
				'source_type'      => $match_type,
				'evidence'         => $evidence,
			);
		}

		$state      = 'high' === $confidence ? 'absent' : 'unconfirmed';
		$evidence[] = __( 'No matching plugin, MU plugin, or theme is currently installed.', 'assistkit-site-optimizer-toolkit' );

		return array(
			'label'            => 'high' === $confidence
				? sprintf(
					/* translators: %s: Likely plugin or theme name. */
					__( 'Likely source: %s', 'assistkit-site-optimizer-toolkit' ), $name )
				: sprintf(
					/* translators: %s: Possible plugin or theme name. */
					__( 'Possible source: %s', 'assistkit-site-optimizer-toolkit' ), $name ),
			'detail'           => self::get_confidence_label( $confidence ) . ' · ' . self::get_source_state_text( $state, $source_type ),
			'state'            => $state,
			'confidence'       => $confidence,
			'confidence_label' => self::get_confidence_label( $confidence ),
			'source_type'      => $source_type,
			'evidence'         => $evidence,
		);
	}

	/**
	 * Return source records matching a signature's plugin or theme slugs.
	 *
	 * @param array<string, mixed> $signature Signature.
	 * @param array<string, mixed> $context Context.
	 * @return array<int, array<string, mixed>>
	 */
	private static function find_sources_for_signature( $signature, $context ) {
		$plugin_slugs = array_map( array( __CLASS__, 'normalize_source_slug' ), (array) ( $signature['plugin_slugs'] ?? array() ) );
		$theme_slugs  = array_map( array( __CLASS__, 'normalize_source_slug' ), (array) ( $signature['theme_slugs'] ?? array() ) );
		$matches      = array();

		foreach ( (array) ( $context['plugins'] ?? array() ) as $plugin ) {
			$aliases = array_map( array( __CLASS__, 'normalize_source_slug' ), (array) ( $plugin['aliases'] ?? array() ) );
			if ( array_intersect( $plugin_slugs, $aliases ) ) {
				$matches[] = $plugin;
			}
		}

		foreach ( (array) ( $context['themes'] ?? array() ) as $theme ) {
			$aliases = array_map( array( __CLASS__, 'normalize_source_slug' ), (array) ( $theme['aliases'] ?? array() ) );
			if ( array_intersect( $theme_slugs, $aliases ) ) {
				$matches[] = $theme;
			}
		}

		return $matches;
	}

	/**
	 * Return installed plugin, theme, and shared framework context.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_source_context() {
		static $context = null;

		if ( null !== $context ) {
			return $context;
		}

		$context = array(
			'plugins' => self::get_installed_plugins(),
			'themes'  => self::get_installed_themes(),
		);

		return $context;
	}

	/**
	 * Return installed standard and must-use plugin metadata.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_installed_plugins() {
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugins = array();
		$sources = array(
			array(
				'items'       => get_plugins(),
				'source_type' => 'plugin',
				'base_path'   => defined( 'WP_PLUGIN_DIR' ) ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins',
			),
		);

		if ( function_exists( 'get_mu_plugins' ) ) {
			$sources[] = array(
				'items'       => get_mu_plugins(),
				'source_type' => 'mu_plugin',
				'base_path'   => defined( 'WPMU_PLUGIN_DIR' ) ? WPMU_PLUGIN_DIR : WP_CONTENT_DIR . '/mu-plugins',
			);
		}

		foreach ( $sources as $source ) {
			foreach ( (array) $source['items'] as $plugin_file => $headers ) {
				$directory   = '.' === dirname( $plugin_file ) ? '' : dirname( $plugin_file );
				$file_slug   = basename( $plugin_file, '.php' );
				$text_domain = isset( $headers['TextDomain'] ) ? (string) $headers['TextDomain'] : '';
				$name        = isset( $headers['Name'] ) && $headers['Name'] ? wp_strip_all_tags( $headers['Name'] ) : $plugin_file;
				$version     = isset( $headers['Version'] ) ? (string) $headers['Version'] : '';
				$raw_tokens  = array_filter( array( $directory, $file_slug, $text_domain, $name ) );
				$prefixes    = self::build_identifier_variants( $raw_tokens );
				$slug        = $directory ? $directory : $file_slug;
				$is_mu       = 'mu_plugin' === $source['source_type'];
				$active      = $is_mu || is_plugin_active( $plugin_file ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $plugin_file ) );
				$main_path   = trailingslashit( (string) $source['base_path'] ) . $plugin_file;
				$root_path   = $directory ? trailingslashit( (string) $source['base_path'] ) . $directory : $main_path;

				$plugins[] = array(
					'file'        => $plugin_file,
					'slug'        => self::normalize_source_slug( $slug ),
					'name'        => $name,
					'version'     => $version,
					'active'      => $active,
					'source_type' => (string) $source['source_type'],
					'prefixes'    => $prefixes,
					'aliases'     => array_values( array_unique( array_map( array( __CLASS__, 'normalize_source_slug' ), array_merge( array( $slug ), $prefixes ) ) ) ),
					'path'        => $main_path,
					'root_path'   => $root_path,
					'modified'    => is_file( $main_path ) ? (int) filemtime( $main_path ) : 0,
				);
			}
		}

		return $plugins;
	}

	/**
	 * Return installed theme metadata, including parent themes used by active child themes.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_installed_themes() {
		$themes = array();

		if ( ! function_exists( 'wp_get_themes' ) ) {
			return $themes;
		}

		$active_stylesheet = (string) get_option( 'stylesheet', '' );
		$active_template   = (string) get_option( 'template', '' );

		foreach ( wp_get_themes() as $stylesheet => $theme ) {
			$template    = is_object( $theme ) && method_exists( $theme, 'get_template' ) ? (string) $theme->get_template() : (string) $stylesheet;
			$name        = is_object( $theme ) && method_exists( $theme, 'get' ) ? (string) $theme->get( 'Name' ) : (string) $stylesheet;
			$text_domain = is_object( $theme ) && method_exists( $theme, 'get' ) ? (string) $theme->get( 'TextDomain' ) : '';
			$version     = is_object( $theme ) && method_exists( $theme, 'get' ) ? (string) $theme->get( 'Version' ) : '';
			$root_path   = is_object( $theme ) && method_exists( $theme, 'get_stylesheet_directory' ) ? (string) $theme->get_stylesheet_directory() : '';
			$raw_tokens  = array_filter( array( (string) $stylesheet, $template, $text_domain, $name ) );

			$themes[] = array(
				'slug'        => self::normalize_source_slug( (string) $stylesheet ),
				'name'        => $name ? wp_strip_all_tags( $name ) : (string) $stylesheet,
				'active'      => in_array( (string) $stylesheet, array( $active_stylesheet, $active_template ), true ) || $template === $active_template,
				'source_type' => 'theme',
				'version'     => $version,
				'prefixes'    => self::build_identifier_variants( $raw_tokens ),
				'aliases'     => array_values( array_unique( array_map( array( __CLASS__, 'normalize_source_slug' ), self::build_identifier_variants( $raw_tokens ) ) ) ),
				'root_path'   => $root_path,
				'modified'    => $root_path && is_file( trailingslashit( $root_path ) . 'style.css' ) ? (int) filemtime( trailingslashit( $root_path ) . 'style.css' ) : 0,
			);
		}

		return $themes;
	}

	/**
	 * Detect installed plugins that appear to bundle or initialize the Freemius SDK.
	 *
	 * @param array<int, array<string, mixed>> $plugins Installed plugins.
	 * @return array<int, array<string, mixed>>
	 */
	private static function detect_freemius_plugins( $plugins ) {
		$fingerprint_parts = array();
		foreach ( $plugins as $plugin ) {
			$fingerprint_parts[] = implode( '|', array(
				(string) ( $plugin['slug'] ?? '' ),
				(string) ( $plugin['version'] ?? '' ),
				(string) ( ! empty( $plugin['active'] ) ? '1' : '0' ),
			) );
		}
		$fingerprint = md5( implode( ';', $fingerprint_parts ) );
		$cache_key  = 'assistkit_sot_freemius_detection';
		$cached     = get_transient( $cache_key );

		if ( is_array( $cached ) && isset( $cached['fingerprint'], $cached['results'] ) && $fingerprint === $cached['fingerprint'] && is_array( $cached['results'] ) ) {
			return $cached['results'];
		}

		$detected = array();
		$needles  = array( 'fs_dynamic_init', 'freemius_init', 'freemius.com', 'class-freemius.php', 'freemius/start.php' );

		foreach ( $plugins as $plugin ) {
			$main_file = isset( $plugin['path'] ) ? (string) $plugin['path'] : '';
			if ( '' === $main_file || ! is_readable( $main_file ) ) {
				continue;
			}

			$found = false;
			// The plugin path comes from the installed plugin registry. Keep this read bounded.
			$content = strtolower( (string) file_get_contents( $main_file, false, null, 0, 262144 ) );

			foreach ( $needles as $needle ) {
				if ( false !== strpos( $content, $needle ) ) {
					$found = true;
					break;
				}
			}

			if ( ! $found ) {
				$base = dirname( $main_file );
				$known_paths = array(
					$base . '/freemius/start.php',
					$base . '/includes/freemius/start.php',
					$base . '/vendor/freemius/wordpress-sdk/start.php',
					$base . '/vendor/freemius/start.php',
				);
				foreach ( $known_paths as $path ) {
					if ( is_file( $path ) ) {
						$found = true;
						break;
					}
				}

				if ( ! $found ) {
					$found = self::directory_contains_freemius_sdk( $base );
				}
			}

			if ( $found ) {
				$detected[] = array(
					'name'   => (string) ( $plugin['name'] ?? $plugin['slug'] ?? '' ),
					'slug'   => (string) ( $plugin['slug'] ?? '' ),
					'active' => ! empty( $plugin['active'] ),
				);
			}
		}

		set_transient(
			$cache_key,
			array(
				'fingerprint' => $fingerprint,
				'results'     => $detected,
			),
			12 * HOUR_IN_SECONDS
		);
		return $detected;
	}

	/**
	 * Look for recognizable Freemius SDK paths without reading every plugin file.
	 *
	 * @param string $directory Plugin directory.
	 * @return bool
	 */
	private static function directory_contains_freemius_sdk( $directory ) {
		if ( ! is_dir( $directory ) || ! class_exists( 'RecursiveDirectoryIterator' ) ) {
			return false;
		}

		$checked = 0;

		try {
			$iterator = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::SELF_FIRST
			);

			foreach ( $iterator as $item ) {
				++$checked;
				if ( $checked > 800 ) {
					break;
				}

				$path = strtolower( str_replace( '\\', '/', $item->getPathname() ) );
				if ( false !== strpos( $path, '/freemius/' ) || false !== strpos( $path, '/wordpress-sdk/' ) || 'class-freemius.php' === basename( $path ) ) {
					return true;
				}
			}
		} catch ( Exception $exception ) {
			return false;
		}

		return false;
	}

	/**
	 * Build normalized identifier variants used only for low-confidence local matching.
	 *
	 * @param array<int, string> $tokens Source identifiers.
	 * @return array<int, string>
	 */
	private static function build_identifier_variants( $tokens ) {
		$identifiers = array();
		$stop_words  = array(
			'and', 'builder', 'cache', 'code', 'codes', 'custom', 'for', 'form', 'forms', 'from',
			'footer', 'footers', 'header', 'headers', 'insert', 'lite', 'page', 'premium', 'pro',
			'plugin', 'plugins', 'security', 'seo', 'snippet', 'snippets', 'the', 'theme',
			'themes', 'tool', 'tools', 'wordpress', 'wp', 'with',
		);

		foreach ( $tokens as $token ) {
			$token = strtolower( trim( wp_strip_all_tags( html_entity_decode( (string) $token, ENT_QUOTES, 'UTF-8' ) ) ) );
			if ( '' === $token ) {
				continue;
			}

			$normalized = trim( preg_replace( '/[^a-z0-9]+/', '_', $token ), '_' );
			if ( '' === $normalized ) {
				continue;
			}

			$identifiers[] = $normalized;
			$identifiers[] = str_replace( '_', '-', $normalized );
			$identifiers[] = str_replace( '_', '', $normalized );

			$words = array_values( array_filter( explode( '_', $normalized ) ) );
			foreach ( $words as $word ) {
				if ( strlen( $word ) >= 4 && ! in_array( $word, $stop_words, true ) ) {
					$identifiers[] = $word;
				}
			}

			$word_count = count( $words );
			for ( $start = 0; $start < $word_count; ++$start ) {
				for ( $length = 2; $length <= 3 && ( $start + $length ) <= $word_count; ++$length ) {
					$group = array_slice( $words, $start, $length );
					$meaningful = array_values(
						array_filter(
							$group,
							static function ( $word ) use ( $stop_words ) {
								return ! in_array( $word, $stop_words, true );
							}
						)
					);
					if ( empty( $meaningful ) ) {
						continue;
					}
					$identifiers[] = implode( '_', $group );
					$identifiers[] = implode( '-', $group );
					$identifiers[] = implode( '', $group );
				}
			}
		}

		return array_values(
			array_unique(
				array_filter(
					$identifiers,
					static function ( $identifier ) {
						return strlen( (string) $identifier ) >= 4;
					}
				)
			)
		);
	}

	/**
	 * Normalize plugin and theme slugs for comparison.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	private static function normalize_source_slug( $slug ) {
		return strtolower( trim( str_replace( '\\', '/', (string) $slug ), '/' ) );
	}

	/**
	 * Return a translated confidence label.
	 *
	 * @param string $confidence Confidence key.
	 * @return string
	 */
	private static function get_confidence_label( $confidence ) {
		if ( 'high' === $confidence ) {
			return __( 'High confidence', 'assistkit-site-optimizer-toolkit' );
		}
		if ( 'medium' === $confidence ) {
			return __( 'Medium confidence', 'assistkit-site-optimizer-toolkit' );
		}
		return __( 'Low confidence', 'assistkit-site-optimizer-toolkit' );
	}

	/**
	 * Return a short source-state explanation.
	 *
	 * @param string $state State.
	 * @param string $source_type Source type.
	 * @return string
	 */
	private static function get_source_state_text( $state, $source_type ) {
		if ( 'active' === $state ) {
			return 'shared_framework' === $source_type
				? __( 'framework detected in active plugins', 'assistkit-site-optimizer-toolkit' )
				: __( 'matching source is active', 'assistkit-site-optimizer-toolkit' );
		}
		if ( 'inactive' === $state ) {
			return 'shared_framework' === $source_type
				? __( 'framework detected only in inactive plugins', 'assistkit-site-optimizer-toolkit' )
				: __( 'matching source is installed but inactive', 'assistkit-site-optimizer-toolkit' );
		}
		if ( 'absent' === $state ) {
			return __( 'recognized source is not installed', 'assistkit-site-optimizer-toolkit' );
		}
		if ( 'unconfirmed' === $state ) {
			return __( 'name match is not strong enough to confirm ownership', 'assistkit-site-optimizer-toolkit' );
		}
		return __( 'source status is unknown', 'assistkit-site-optimizer-toolkit' );
	}

	/**
	 * Return exact option-name signatures.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function get_exact_option_signatures() {
		$signatures = array(
			'fs_accounts' => array(
				'name'        => 'Freemius SDK',
				'source_type' => 'shared_framework',
				'framework'   => 'freemius',
				'confidence'  => 'high',
			),
			'brainstrom_products' => array(
				'name'         => 'Brainstorm Force plugin family',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'astra-addon', 'ultimate-addons-for-gutenberg', 'ultimate-elementor', 'convertpro', 'wp-schema-pro', 'cartflows', 'cartflows-pro' ),
				'confidence'   => 'high',
			),
			'rs-addons' => array(
				'name'         => 'Slider Revolution',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'revslider' ),
				'confidence'   => 'high',
			),
			'sr-options' => array(
				'name'         => 'Slider Revolution',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'revslider' ),
				'confidence'   => 'high',
			),
			'bsr_data' => array(
				'name'         => 'Slider Revolution',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'revslider' ),
				'confidence'   => 'high',
			),
			'cleantalk_settings' => array(
				'name'         => 'CleanTalk Anti-Spam',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'cleantalk-spam-protect' ),
				'confidence'   => 'high',
			),
			'wp-force-ssl-certificate' => array(
				'name'         => 'WP Force SSL',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'wp-force-ssl' ),
				'confidence'   => 'high',
			),
			'mwp_public_keys' => array(
				'name'         => 'ManageWP Worker',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'worker' ),
				'confidence'   => 'high',
			),
			'et_divi' => array(
				'name'         => 'Divi / Elegant Themes',
				'source_type'  => 'theme_or_plugin',
				'plugin_slugs' => array( 'divi-builder' ),
				'theme_slugs'  => array( 'divi' ),
				'confidence'   => 'high',
			),
			'ss_stop_sp_reg_stats' => array(
				'name'         => 'Stop Spammers',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'stop-spammer-registrations-plugin', 'stop-spammers' ),
				'confidence'   => 'high',
			),
		);

		return (array) apply_filters( 'assistkit_sot_autoload_exact_signatures', $signatures );
	}

	/**
	 * Return distinctive and advisory option-prefix signatures.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_prefix_signatures() {
		$signatures = array(
			array( 'match' => 'woocommerce_', 'name' => 'WooCommerce', 'plugin_slugs' => array( 'woocommerce' ), 'confidence' => 'high' ),
			array( 'match' => 'edd_', 'name' => 'Easy Digital Downloads', 'plugin_slugs' => array( 'easy-digital-downloads' ), 'confidence' => 'high' ),
			array( 'match' => 'mepr_', 'name' => 'MemberPress', 'plugin_slugs' => array( 'memberpress' ), 'confidence' => 'high' ),
			array( 'match' => 'cartflows_', 'name' => 'CartFlows', 'plugin_slugs' => array( 'cartflows', 'cartflows-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'wpseo_', 'name' => 'Yoast SEO', 'plugin_slugs' => array( 'wordpress-seo', 'wordpress-seo-premium' ), 'confidence' => 'high' ),
			array( 'match' => 'rank_math_', 'name' => 'Rank Math', 'plugin_slugs' => array( 'seo-by-rank-math', 'seo-by-rank-math-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'monsterinsights_', 'name' => 'MonsterInsights', 'plugin_slugs' => array( 'google-analytics-for-wordpress', 'google-analytics-premium' ), 'confidence' => 'high' ),
			array( 'match' => 'slimstat_', 'name' => 'WP SlimStat', 'plugin_slugs' => array( 'wp-slimstat' ), 'confidence' => 'high' ),
			array( 'match' => 'wp_rocket_', 'name' => 'WP Rocket', 'plugin_slugs' => array( 'wp-rocket' ), 'confidence' => 'high' ),
			array( 'match' => 'litespeed_', 'name' => 'LiteSpeed Cache', 'plugin_slugs' => array( 'litespeed-cache' ), 'confidence' => 'high' ),
			array( 'match' => 'litespeed.', 'name' => 'LiteSpeed Cache', 'plugin_slugs' => array( 'litespeed-cache' ), 'confidence' => 'high' ),
			array( 'match' => 'w3tc_', 'name' => 'W3 Total Cache', 'plugin_slugs' => array( 'w3-total-cache' ), 'confidence' => 'high' ),
			array( 'match' => 'autoptimize_', 'name' => 'Autoptimize', 'plugin_slugs' => array( 'autoptimize' ), 'confidence' => 'high' ),
			array( 'match' => 'wordfence_', 'name' => 'Wordfence', 'plugin_slugs' => array( 'wordfence' ), 'confidence' => 'high' ),
			array( 'match' => 'rsssl_', 'name' => 'Really Simple Security', 'plugin_slugs' => array( 'really-simple-ssl', 'really-simple-ssl-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'wfls_', 'name' => 'Wordfence Login Security', 'plugin_slugs' => array( 'wordfence-login-security', 'wordfence' ), 'confidence' => 'high' ),
			array( 'match' => 'itsec_', 'name' => 'Solid Security / iThemes Security', 'plugin_slugs' => array( 'better-wp-security', 'ithemes-security-pro', 'solid-security', 'solid-security-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'itsec-', 'name' => 'Solid Security / iThemes Security', 'plugin_slugs' => array( 'better-wp-security', 'ithemes-security-pro', 'solid-security', 'solid-security-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'sucuri_', 'name' => 'Sucuri Security', 'plugin_slugs' => array( 'sucuri-scanner' ), 'confidence' => 'high' ),
			array( 'match' => 'sucuriscan_', 'name' => 'Sucuri Security', 'plugin_slugs' => array( 'sucuri-scanner' ), 'confidence' => 'high' ),
			array( 'match' => 'wpforms_', 'name' => 'WPForms', 'plugin_slugs' => array( 'wpforms-lite', 'wpforms' ), 'confidence' => 'high' ),
			array( 'match' => 'wpcode_', 'name' => 'WPCode', 'plugin_slugs' => array( 'insert-headers-and-footers', 'wpcode', 'wpcode-lite', 'wpcode-premium' ), 'confidence' => 'high' ),
			array( 'match' => 'wpcf7_', 'name' => 'Contact Form 7', 'plugin_slugs' => array( 'contact-form-7' ), 'confidence' => 'high' ),
			array( 'match' => 'wpcf7', 'name' => 'Contact Form 7', 'plugin_slugs' => array( 'contact-form-7' ), 'confidence' => 'high' ),
			array( 'match' => 'elementor_', 'name' => 'Elementor', 'plugin_slugs' => array( 'elementor', 'elementor-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'et_google_fonts_', 'name' => 'Divi / Elegant Themes', 'source_type' => 'theme_or_plugin', 'plugin_slugs' => array( 'divi-builder' ), 'theme_slugs' => array( 'divi', 'extra' ), 'confidence' => 'high' ),
			array( 'match' => 'jetpack_', 'name' => 'Jetpack', 'plugin_slugs' => array( 'jetpack' ), 'confidence' => 'high' ),
			array( 'match' => 'sb_instagram_', 'name' => 'Smash Balloon Instagram Feed', 'plugin_slugs' => array( 'instagram-feed', 'instagram-feed-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'cleantalk_', 'name' => 'CleanTalk Anti-Spam', 'plugin_slugs' => array( 'cleantalk-spam-protect' ), 'confidence' => 'high' ),
			array( 'match' => 'mwp_', 'name' => 'ManageWP Worker', 'plugin_slugs' => array( 'worker' ), 'confidence' => 'high' ),
			array( 'match' => 'tribe_events_', 'name' => 'The Events Calendar', 'plugin_slugs' => array( 'the-events-calendar', 'events-calendar-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'tec_tickets_', 'name' => 'Event Tickets', 'plugin_slugs' => array( 'event-tickets', 'event-tickets-plus' ), 'confidence' => 'high' ),
			array( 'match' => 'tec_freemius_', 'name' => 'The Events Calendar family', 'plugin_slugs' => array( 'the-events-calendar', 'events-calendar-pro', 'event-tickets', 'event-tickets-plus' ), 'confidence' => 'high' ),
			array( 'match' => 'give_paypal_commerce_', 'name' => 'GiveWP', 'plugin_slugs' => array( 'give', 'givewp' ), 'confidence' => 'high' ),
			array( 'match' => 'wpupg_', 'name' => 'WP Ultimate Post Grid', 'plugin_slugs' => array( 'wp-ultimate-post-grid' ), 'confidence' => 'high' ),
			array( 'match' => 'frm_', 'name' => 'Formidable Forms', 'plugin_slugs' => array( 'formidable', 'formidable-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'gdlr-core-', 'name' => 'GoodLayers Core', 'source_type' => 'theme_or_plugin', 'plugin_slugs' => array( 'goodlayers-core' ), 'theme_slugs' => array( 'infinite' ), 'confidence' => 'high' ),
			array( 'match' => 'gdlr_core_', 'name' => 'GoodLayers Core / Infinite', 'source_type' => 'theme_or_plugin', 'plugin_slugs' => array( 'goodlayers-core' ), 'theme_slugs' => array( 'infinite' ), 'confidence' => 'high' ),
			array( 'match' => 'gdlr_', 'name' => 'GoodLayers Core / Infinite', 'source_type' => 'theme_or_plugin', 'plugin_slugs' => array( 'goodlayers-core' ), 'theme_slugs' => array( 'infinite' ), 'confidence' => 'high' ),
			array( 'match' => 'revslider-', 'name' => 'Slider Revolution', 'plugin_slugs' => array( 'revslider' ), 'confidence' => 'high' ),
			array( 'match' => 'revslider_', 'name' => 'Slider Revolution', 'plugin_slugs' => array( 'revslider' ), 'confidence' => 'high' ),
			array( 'match' => 'rs-addons', 'name' => 'Slider Revolution', 'plugin_slugs' => array( 'revslider' ), 'confidence' => 'high' ),
			array( 'match' => 'sr-options', 'name' => 'Slider Revolution', 'plugin_slugs' => array( 'revslider' ), 'confidence' => 'high' ),
			array( 'match' => 'bsr_data', 'name' => 'Slider Revolution', 'plugin_slugs' => array( 'revslider' ), 'confidence' => 'high' ),
			array( 'match' => 'ai1wm_', 'name' => 'All-in-One WP Migration', 'plugin_slugs' => array( 'all-in-one-wp-migration', 'all-in-one-wp-migration-unlimited-extension' ), 'confidence' => 'high' ),
			array( 'match' => 'googlesitekit', 'name' => 'Google Site Kit', 'plugin_slugs' => array( 'google-site-kit' ), 'confidence' => 'high' ),
			array( 'match' => 'spio_', 'name' => 'ShortPixel', 'plugin_slugs' => array( 'shortpixel-image-optimiser', 'shortpixel-adaptive-images' ), 'confidence' => 'high' ),
			array( 'match' => 'shortqwp_', 'name' => 'ShortPixel', 'plugin_slugs' => array( 'shortpixel-image-optimiser', 'shortpixel-adaptive-images' ), 'confidence' => 'high' ),
			array( 'match' => 'wp-force-ssl-', 'name' => 'WP Force SSL', 'plugin_slugs' => array( 'wp-force-ssl' ), 'confidence' => 'high' ),
			array( 'match' => 'ss_stop_sp_', 'name' => 'Stop Spammers', 'plugin_slugs' => array( 'stop-spammer-registrations-plugin', 'stop-spammers' ), 'confidence' => 'high' ),
			array( 'match' => 'seopress_', 'name' => 'SEOPress', 'plugin_slugs' => array( 'wp-seopress', 'wp-seopress-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'aioseo_', 'name' => 'All in One SEO', 'plugin_slugs' => array( 'all-in-one-seo-pack', 'all-in-one-seo-pack-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'redirection_', 'name' => 'Redirection', 'plugin_slugs' => array( 'redirection' ), 'confidence' => 'high' ),
			array( 'match' => 'updraft_', 'name' => 'UpdraftPlus', 'plugin_slugs' => array( 'updraftplus' ), 'confidence' => 'high' ),
			array( 'match' => 'formidable_', 'name' => 'Formidable Forms', 'plugin_slugs' => array( 'formidable', 'formidable-pro' ), 'confidence' => 'high' ),
			array( 'match' => 'fluentform_', 'name' => 'Fluent Forms', 'plugin_slugs' => array( 'fluentform', 'fluentformpro' ), 'confidence' => 'high' ),
			array( 'match' => 'ninja_forms_', 'name' => 'Ninja Forms', 'plugin_slugs' => array( 'ninja-forms' ), 'confidence' => 'high' ),
			array( 'match' => 'gravityforms', 'name' => 'Gravity Forms', 'plugin_slugs' => array( 'gravityforms' ), 'confidence' => 'high' ),
			array( 'match' => 'yoast_', 'name' => 'Yoast plugin family', 'plugin_slugs' => array( 'wordpress-seo', 'wordpress-seo-premium', 'duplicate-post' ), 'confidence' => 'medium' ),
			array( 'match' => 'rocket_', 'name' => 'WP Rocket', 'plugin_slugs' => array( 'wp-rocket' ), 'confidence' => 'medium' ),
			array( 'match' => 'acf_', 'name' => 'Advanced Custom Fields', 'plugin_slugs' => array( 'advanced-custom-fields', 'advanced-custom-fields-pro' ), 'confidence' => 'medium' ),
			array( 'match' => 'wpb_', 'name' => 'WPBakery Page Builder', 'plugin_slugs' => array( 'js_composer' ), 'confidence' => 'medium' ),
			array( 'match' => 'woo_', 'name' => 'WooCommerce ecosystem', 'plugin_slugs' => array( 'woocommerce' ), 'confidence' => 'medium' ),
			array( 'match' => 'give_', 'name' => 'GiveWP', 'plugin_slugs' => array( 'give', 'givewp' ), 'confidence' => 'medium' ),
		);

		foreach ( $signatures as &$signature ) {
			if ( ! isset( $signature['source_type'] ) ) {
				$signature['source_type'] = 'plugin';
			}
		}
		unset( $signature );

		return array_values( (array) apply_filters( 'assistkit_sot_autoload_prefix_signatures', $signatures ) );
	}

	/**
	 * Return constrained patterns for plugin families with ambiguous short prefixes.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_pattern_signatures() {
		$signatures = array(
			array(
				'match'        => '/^_?et_(?:divi|builder|pb|bloom|monarch)(?:_|$)/',
				'name'         => 'Divi / Elegant Themes',
				'source_type'  => 'theme_or_plugin',
				'plugin_slugs' => array( 'divi-builder', 'bloom', 'monarch' ),
				'theme_slugs'  => array( 'divi', 'extra' ),
				'confidence'   => 'high',
			),
			array(
				'match'        => '/^rg_(?:forms?|gforms?|gravity)(?:_|$)/',
				'name'         => 'Gravity Forms',
				'source_type'  => 'plugin',
				'plugin_slugs' => array( 'gravityforms' ),
				'confidence'   => 'medium',
			),
		);

		return array_values( (array) apply_filters( 'assistkit_sot_autoload_pattern_signatures', $signatures ) );
	}

	/**
	 * Whether an option belongs to AssistKit itself.
	 *
	 * @param string $option_name Option name.
	 * @return bool
	 */
	private static function is_internal_option( $option_name ) {
		return 0 === strpos( $option_name, 'assistkit_sot_' );
	}

	/**
	 * Whether an option is protected from autoload changes.
	 *
	 * @param string $option_name Option name.
	 * @return bool
	 */
	private static function is_protected_option( $option_name ) {
		global $wpdb;

		$exact = array(
			'siteurl',
			'home',
			'blogname',
			'blogdescription',
			'admin_email',
			'active_plugins',
			'uninstall_plugins',
			'recently_activated',
			'template',
			'stylesheet',
			'current_theme',
			'cron',
			'rewrite_rules',
			'sidebars_widgets',
			'nav_menu_options',
			'permalink_structure',
			'category_base',
			'tag_base',
			'show_on_front',
			'page_on_front',
			'page_for_posts',
			'default_role',
			'db_version',
			'initial_db_version',
			'db_upgraded',
			'fresh_site',
			'WPLANG',
			'timezone_string',
			'gmt_offset',
			'auto_update_plugins',
			'auto_update_themes',
			'auto_update_core_dev',
			'auto_update_core_minor',
			'auto_update_core_major',
			'wp_page_for_privacy_policy',
			$wpdb->prefix . 'user_roles',
		);

		if ( in_array( $option_name, $exact, true ) ) {
			return true;
		}

		$protected_prefixes = array(
			'_transient_',
			'_site_transient_',
			'theme_mods_',
			'widget_',
			'recovery_mode_',
		);

		foreach ( $protected_prefixes as $prefix ) {
			if ( 0 === strpos( $option_name, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Explain a protected option without exposing its value.
	 *
	 * @param string $option_name Option name.
	 * @return string
	 */
	private static function get_protected_purpose( $option_name ) {
		global $wpdb;

		$purposes = array(
			'active_plugins'       => __( 'Active plugin registry', 'assistkit-site-optimizer-toolkit' ),
			'cron'                 => __( 'WordPress scheduled event data', 'assistkit-site-optimizer-toolkit' ),
			'rewrite_rules'        => __( 'Permalink and request routing rules', 'assistkit-site-optimizer-toolkit' ),
			'sidebars_widgets'     => __( 'Widget placement configuration', 'assistkit-site-optimizer-toolkit' ),
			'nav_menu_options'     => __( 'Navigation menu configuration', 'assistkit-site-optimizer-toolkit' ),
			'template'             => __( 'Active parent theme', 'assistkit-site-optimizer-toolkit' ),
			'stylesheet'           => __( 'Active theme stylesheet', 'assistkit-site-optimizer-toolkit' ),
			'uninstall_plugins'    => __( 'Plugin uninstall callback registry', 'assistkit-site-optimizer-toolkit' ),
			$wpdb->prefix . 'user_roles' => __( 'User roles and capabilities', 'assistkit-site-optimizer-toolkit' ),
		);

		if ( isset( $purposes[ $option_name ] ) ) {
			return $purposes[ $option_name ];
		}

		if ( 0 === strpos( $option_name, 'widget_' ) ) {
			return __( 'WordPress widget settings', 'assistkit-site-optimizer-toolkit' );
		}

		if ( 0 === strpos( $option_name, 'theme_mods_' ) ) {
			return __( 'Theme customization settings', 'assistkit-site-optimizer-toolkit' );
		}

		if ( 0 === strpos( $option_name, '_transient_' ) || 0 === strpos( $option_name, '_site_transient_' ) ) {
			return __( 'WordPress transient cache data', 'assistkit-site-optimizer-toolkit' );
		}

		return __( 'WordPress core-managed configuration', 'assistkit-site-optimizer-toolkit' );
	}

	/**
	 * Normalize an option name without applying sanitize_key(), which can alter valid names.
	 *
	 * @param string $option_name Option name.
	 * @return string
	 */
	private static function normalize_option_name( $option_name ) {
		$option_name = is_string( $option_name ) ? trim( wp_unslash( $option_name ) ) : '';

		if ( '' === $option_name || strlen( $option_name ) > 191 || preg_match( '/[\x00-\x1F\x7F]/', $option_name ) ) {
			return '';
		}

		return $option_name;
	}

	/**
	 * Return the saved change log.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function get_change_log() {
		$changes = get_option( self::CHANGE_LOG_OPTION, array() );
		return is_array( $changes ) ? $changes : array();
	}

	/**
	 * Save the change log without autoloading it.
	 *
	 * @param array<string, array<string, mixed>> $changes Changes.
	 * @return void
	 */
	private static function save_change_log( $changes ) {
		update_option( self::CHANGE_LOG_OPTION, $changes, false );
		self::set_autoload_raw( self::CHANGE_LOG_OPTION, 'no' );
	}
}
