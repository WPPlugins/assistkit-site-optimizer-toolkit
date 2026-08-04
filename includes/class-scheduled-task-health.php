<?php

defined( 'ABSPATH' ) || exit;

/**
 * Detect meaningful WP-Cron and Action Scheduler problems without exposing a
 * raw task browser.
 */
class AssistKit_SOT_Scheduled_Task_Health {

	const CRON_HOOK                 = 'assistkit_sot_scheduled_task_health_event';
	const OBSERVATION_OPTION        = 'assistkit_sot_cron_health_observations';
	const UNDO_OPTION               = 'assistkit_sot_cron_health_undo';
	const LAST_REPORT_OPTION        = 'assistkit_sot_cron_health_last_report';
	const OBSERVATION_INTERVAL      = 72000;
	const ABANDONED_OBSERVATIONS    = 3;
	const OBSERVATION_RETENTION     = 604800;
	const FAILURE_WINDOW            = 604800;
	const WP_CRON_GRACE             = 3600;
	const WP_CRON_LONG_OVERDUE      = 259200;
	const RUNNER_STALLED_MIN_HOOKS  = 5;
	const RUNNER_STALLED_MIN_OWNERS = 2;
	const RUNNER_STALLED_MIN_AGE    = 3600;
	const ACTION_OVERDUE_THRESHOLD  = 86400;
	const ACTION_STALLED_THRESHOLD  = 3600;
	const MAX_ACTION_ROWS           = 3000;
	const MAX_ACTION_TARGETS        = 500;
	const MAX_REPORTED_ISSUES       = 20;
	const MAX_CATEGORY_ISSUES       = 30;
	const MAX_INVENTORY_ROWS        = 500;

	/**
	 * Render the dedicated CRON health panel.
	 *
	 * @return void
	 */
	public static function render_panel() {
		$last_automatic = get_option( self::LAST_REPORT_OPTION, array() );
		$last_automatic = is_array( $last_automatic ) ? $last_automatic : array();
		$next_run       = wp_next_scheduled( self::CRON_HOOK );
		?>
		<article class="wpa-sot-setting-card wpa-sot-setting-card--span-4 assistkit-sot-task-health" data-assistkit-sot-task-health>
			<div class="assistkit-sot-task-health-header">
				<div>
					<h3><?php echo esc_html__( 'Scheduled Task Health', 'assistkit-site-optimizer-toolkit' ); ?></h3>
					<p><?php echo esc_html__( 'AssistKit hides healthy background tasks and shows only repeated failures, stalled or repeatedly overdue work, probable duplicates, callback concerns that need review, and likely leftover tasks.', 'assistkit-site-optimizer-toolkit' ); ?></p>
					<p class="assistkit-sot-task-health-schedule">
						<strong><?php echo esc_html__( 'Automatic check:', 'assistkit-site-optimizer-toolkit' ); ?></strong>
						<?php echo esc_html__( 'Daily.', 'assistkit-site-optimizer-toolkit' ); ?>
						<?php if ( ! empty( $last_automatic['checked_at'] ) ) : ?>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: date and time of the latest automatic check. */
									__( 'Last automatic check: %s.', 'assistkit-site-optimizer-toolkit' ),
									self::format_timestamp( absint( $last_automatic['checked_at'] ) )
								)
							);
							?>
						<?php endif; ?>
						<?php if ( $next_run ) : ?>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: date and time of the next automatic check. */
									__( 'Next automatic check: %s.', 'assistkit-site-optimizer-toolkit' ),
									self::format_timestamp( $next_run )
								)
							);
							?>
						<?php endif; ?>
					</p>
				</div>
				<button type="button" class="button button-secondary assistkit-sot-task-health-refresh">
					<?php echo esc_html__( 'Check Scheduled Tasks', 'assistkit-site-optimizer-toolkit' ); ?>
				</button>
			</div>
			<div class="assistkit-sot-task-health-loading" data-assistkit-sot-task-health-loading hidden aria-live="polite">
				<span class="spinner is-active" aria-hidden="true"></span>
				<div>
					<strong><?php echo esc_html__( 'Checking scheduled task health…', 'assistkit-site-optimizer-toolkit' ); ?></strong>
					<span><?php echo esc_html__( 'Reviewing WP-Cron schedules and available Action Scheduler history.', 'assistkit-site-optimizer-toolkit' ); ?></span>
				</div>
			</div>
			<div class="assistkit-sot-task-health-error" data-assistkit-sot-task-health-error hidden role="alert"></div>
			<div class="assistkit-sot-task-health-results" data-assistkit-sot-task-health-results>
				<p class="assistkit-sot-task-health-placeholder"><?php echo esc_html__( 'Open this section or select Check Scheduled Tasks to run the first review.', 'assistkit-site-optimizer-toolkit' ); ?></p>
			</div>
		</article>
		<?php
	}

	/**
	 * Ensure upgrades receive the daily health event without requiring plugin
	 * reactivation.
	 *
	 * @return void
	 */
	public static function maybe_schedule() {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 15 * MINUTE_IN_SECONDS, 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Record one autonomous health observation each day. The compact saved
	 * summary avoids duplicating task arguments or remediation targets in the
	 * options table.
	 *
	 * @return void
	 */
	public static function run_scheduled_scan() {
		$completed_checks = self::get_completed_observation_checks();
		$report           = self::get_report( true, false );

		update_option(
			self::LAST_REPORT_OPTION,
			array(
				'checked_at'         => absint( $report['checked_at'] ?? time() ),
				'wp_cron_total'      => absint( $report['wp_cron_total'] ?? 0 ),
				'action_total'       => absint( $report['action_total'] ?? 0 ),
				'issue_total'        => absint( $report['issue_total'] ?? 0 ),
				'action_available'   => ! empty( $report['action_available'] ),
				'observation_checks' => min( self::ABANDONED_OBSERVATIONS, $completed_checks + 1 ),
			),
			false
		);

		self::clear_diagnostic_cache();
	}

	/**
	 * Return the number of separate automatic observations completed so far.
	 * Existing per-task history is used as an upgrade-safe fallback when the
	 * global counter was not available in an earlier build.
	 *
	 * @return int
	 */
	private static function get_completed_observation_checks() {
		$last_report = get_option( self::LAST_REPORT_OPTION, array() );
		$last_report = is_array( $last_report ) ? $last_report : array();
		$completed   = absint( $last_report['observation_checks'] ?? 0 );

		if ( ! $completed && ! empty( $last_report['checked_at'] ) ) {
			$completed = 1;
		}

		$observations = get_option( self::OBSERVATION_OPTION, array() );
		$observations = is_array( $observations ) ? $observations : array();

		foreach ( $observations as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$completed = max(
				$completed,
				absint( $entry['missing_callback_observations'] ?? 0 ),
				absint( $entry['overdue_observations'] ?? $entry['observations'] ?? 0 )
			);
		}

		return min( self::ABANDONED_OBSERVATIONS, $completed );
	}

	/**
	 * Describe abandoned-task monitoring progress for the CRON results notice.
	 *
	 * @return array<string, int|bool>
	 */
	private static function get_observation_monitoring_status() {
		$completed = self::get_completed_observation_checks();

		return array(
			'completed' => $completed,
			'required'  => self::ABANDONED_OBSERVATIONS,
			'active'    => $completed >= self::ABANDONED_OBSERVATIONS,
			'next_run'  => absint( wp_next_scheduled( self::CRON_HOOK ) ),
		);
	}

	/**
	 * Return a lightweight WP-Cron runner assessment for the dashboard card.
	 *
	 * This does not execute any scheduled event. It only interprets the current
	 * cron array and the callbacks already registered during this request.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_wp_cron_runner_status() {
		$events      = self::get_wp_cron_events();
		$owner_cache = array();

		foreach ( $events as $event ) {
			if ( ! isset( $owner_cache[ $event['hook'] ] ) ) {
				$owner_cache[ $event['hook'] ] = self::identify_hook_owner( $event['hook'] );
			}
		}

		return self::assess_wp_cron_runner( $events, $owner_cache, time() );
	}

	/**
	 * Scan both scheduling systems and return only meaningful problems.
	 *
	 * @param bool $record_observations Whether the autonomous daily WP-Cron observation should be recorded.
	 * @param bool $include_inventory   Whether the collapsed technical reference should be prepared.
	 * @return array<string, mixed>
	 */
	public static function get_report( $record_observations = false, $include_inventory = true ) {
		$wp_cron = self::scan_wp_cron( $record_observations );
		$actions = self::scan_action_scheduler();
		$runner_stalled = ! empty( $wp_cron['runner_status']['stalled'] );
		$action_issues  = $actions['issues'];

		if ( $runner_stalled ) {
			// A stopped WP-Cron runner can create a dependent Scheduled Action
			// backlog. Hide those child symptoms until the common runner is fixed,
			// while retaining independent failure and genuinely stalled-work data.
			$action_issues = array_values(
				array_filter(
					$action_issues,
					static function ( $issue ) {
						return ! in_array( $issue['type'] ?? '', array( 'action_overdue', 'action_backlog' ), true );
					}
				)
			);
		}

		$issues  = array_merge( $wp_cron['issues'], $action_issues );

		usort(
			$issues,
			static function ( $left, $right ) {
				$weights = array(
					'critical' => 0,
					'warning'  => 1,
					'notice'   => 2,
				);
				$left_weight  = isset( $weights[ $left['severity'] ] ) ? $weights[ $left['severity'] ] : 3;
				$right_weight = isset( $weights[ $right['severity'] ] ) ? $weights[ $right['severity'] ] : 3;

				if ( $left_weight === $right_weight ) {
					return strcasecmp( $left['title'], $right['title'] );
				}

				return $left_weight <=> $right_weight;
			}
		);

		$detected_issue_count = count( $issues );
		$issues               = array_slice( $issues, 0, self::MAX_REPORTED_ISSUES );

		$report = array(
			'checked_at'             => time(),
			'wp_cron_total'          => absint( $wp_cron['total'] ),
			'action_total'           => absint( $actions['total'] ),
			'action_available'       => ! empty( $actions['available'] ),
			'runner_stalled'         => $runner_stalled,
			'issue_total'            => $detected_issue_count,
			'issues'                 => $issues,
			'undo_available'         => self::has_undo(),
			'observation_monitoring' => self::get_observation_monitoring_status(),
		);

		if ( $include_inventory ) {
			$report['inventory'] = self::get_task_inventory();
		}

		return $report;
	}

	/**
	 * Return a compact result for the Diagnostics Centre.
	 *
	 * @return array<string, string>
	 */
	public static function get_diagnostic_result() {
		$report       = self::get_report( false, false );
		$issue_count  = absint( $report['issue_total'] ?? count( $report['issues'] ) );
		$has_critical = false;

		foreach ( $report['issues'] as $issue ) {
			if ( 'critical' === $issue['severity'] ) {
				$has_critical = true;
				break;
			}
		}

		if ( $has_critical ) {
			$status = 'critical';
		} elseif ( $issue_count ) {
			$status = 'recommended';
		} else {
			$status = 'good';
		}

		$summary = $issue_count
			? sprintf(
				/* translators: %d: number of scheduled task problem groups. */
				_n( 'AssistKit detected %d scheduled task problem group that should be reviewed.', 'AssistKit detected %d scheduled task problem groups that should be reviewed.', $issue_count, 'assistkit-site-optimizer-toolkit' ),
				$issue_count
			)
			: __( 'No repeated failures, stalled tasks, probable duplicates, or repeatedly overdue events were detected.', 'assistkit-site-optimizer-toolkit' );

		$action_detail = $report['action_available']
			? sprintf(
				/* translators: 1: WP-Cron event count, 2: current/recent Action Scheduler count. */
				__( 'Reviewed %1$d WP-Cron event(s) and %2$d current or recently failed Scheduled Action(s).', 'assistkit-site-optimizer-toolkit' ),
				$report['wp_cron_total'],
				$report['action_total']
			)
			: sprintf(
				/* translators: %d: WP-Cron event count. */
				__( 'Reviewed %d WP-Cron event(s). Action Scheduler tables were not detected.', 'assistkit-site-optimizer-toolkit' ),
				$report['wp_cron_total']
			);

		return array(
			'id'           => 'scheduled_task_health',
			'group'        => 'updates_scheduling',
			'label'        => __( 'Scheduled Task Health', 'assistkit-site-optimizer-toolkit' ),
			'status'       => $status,
			'summary'      => $summary,
			'details'      => $action_detail,
			'action_url'   => admin_url( 'admin.php?page=assistkit-site-optimizer-toolkit#wpa-sot-section-cron' ),
			'action_label' => $issue_count ? __( 'Review scheduled task problems', 'assistkit-site-optimizer-toolkit' ) : '',
		);
	}

	/**
	 * Render a completed report for an AJAX response.
	 *
	 * @param array<string, mixed> $report Report data.
	 * @return string
	 */
	public static function render_report( $report ) {
		$issues       = isset( $report['issues'] ) && is_array( $report['issues'] ) ? $report['issues'] : array();
		$issue_count  = absint( $report['issue_total'] ?? count( $issues ) );
		$shown_count  = count( $issues );
		$checked_at   = isset( $report['checked_at'] ) ? absint( $report['checked_at'] ) : time();
		$inventory    = isset( $report['inventory'] ) && is_array( $report['inventory'] ) ? $report['inventory'] : array();
		$task_rows    = isset( $inventory['rows'] ) && is_array( $inventory['rows'] ) ? $inventory['rows'] : array();
		$task_total   = absint( $inventory['total'] ?? count( $task_rows ) );
		$monitoring   = isset( $report['observation_monitoring'] ) && is_array( $report['observation_monitoring'] ) ? $report['observation_monitoring'] : self::get_observation_monitoring_status();
		$checks_done  = min( self::ABANDONED_OBSERVATIONS, absint( $monitoring['completed'] ?? 0 ) );
		$is_active    = $checks_done >= self::ABANDONED_OBSERVATIONS;
		$reviewed     = ! empty( $report['action_available'] )
			? sprintf(
				/* translators: 1: WP-Cron event count, 2: current/recent Action Scheduler count. */
				__( 'Reviewed %1$d WP-Cron event(s) and %2$d current or recently failed Scheduled Action(s).', 'assistkit-site-optimizer-toolkit' ),
				absint( $report['wp_cron_total'] ?? 0 ),
				absint( $report['action_total'] ?? 0 )
			)
			: sprintf(
				/* translators: %d: WP-Cron event count. */
				__( 'Reviewed %d WP-Cron event(s). Action Scheduler tables were not detected.', 'assistkit-site-optimizer-toolkit' ),
				absint( $report['wp_cron_total'] ?? 0 )
			);

		ob_start();
		?>
		<div class="assistkit-sot-task-health-summary <?php echo $issue_count ? 'has-issues' : 'is-healthy'; ?>">
			<div>
				<strong>
					<?php
					if ( $issue_count ) {
						echo esc_html(
							sprintf(
								/* translators: %d: number of problem groups. */
								_n( '%d scheduled task problem needs attention', '%d scheduled task problems need attention', $issue_count, 'assistkit-site-optimizer-toolkit' ),
								$issue_count
							)
						);
					} else {
						echo esc_html__( 'No problematic scheduled tasks were detected', 'assistkit-site-optimizer-toolkit' );
					}
					?>
				</strong>
				<span><?php echo esc_html( $reviewed ); ?></span>
				<small>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: report date and time. */
							__( 'Last checked: %s', 'assistkit-site-optimizer-toolkit' ),
							wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $checked_at )
						)
					);
					?>
				</small>
			</div>
			<?php if ( ! empty( $report['undo_available'] ) ) : ?>
				<button type="button" class="button assistkit-sot-task-health-action" data-task-action="undo_last" data-task-issue="undo">
					<?php echo esc_html__( 'Undo Last WP-Cron Removal', 'assistkit-site-optimizer-toolkit' ); ?>
				</button>
			<?php endif; ?>
		</div>

		<div class="assistkit-sot-task-monitoring <?php echo $is_active ? 'is-active' : 'is-progress'; ?>">
			<span class="dashicons dashicons-clock" aria-hidden="true"></span>
			<div>
				<strong>
					<?php
					if ( $is_active ) {
						echo esc_html__( 'Abandoned-task monitoring active', 'assistkit-site-optimizer-toolkit' );
					} else {
						echo esc_html(
							sprintf(
								/* translators: 1: completed automatic checks, 2: required automatic checks. */
								__( 'Abandoned-task monitoring in progress — %1$d of %2$d checks completed', 'assistkit-site-optimizer-toolkit' ),
								$checks_done,
								self::ABANDONED_OBSERVATIONS
							)
						);
					}
					?>
				</strong>
				<p>
					<?php
					if ( $is_active ) {
						echo esc_html__( 'AssistKit has completed the initial three-check observation period and can now report repeated callback concerns. Removal is available when a retired or absent owner is identified, or when no owner metadata and no callback remain across all three checks.', 'assistkit-site-optimizer-toolkit' );
					} else {
						echo esc_html__( 'Immediate problems are reported now. To avoid incorrectly labelling legitimate or conditionally registered tasks as abandoned, AssistKit observes missing callbacks during three separate automatic daily checks. Manual checks do not advance this count.', 'assistkit-site-optimizer-toolkit' );
					}
					?>
				</p>
				<?php if ( ! $is_active && ! empty( $monitoring['next_run'] ) ) : ?>
					<small>
						<strong><?php echo esc_html__( 'Next automatic check:', 'assistkit-site-optimizer-toolkit' ); ?></strong>
						<?php echo esc_html( self::format_timestamp( absint( $monitoring['next_run'] ) ) ); ?>
					</small>
				<?php endif; ?>
			</div>
		</div>

		<?php if ( $issue_count > $shown_count ) : ?>
			<p class="assistkit-sot-task-health-note">
				<?php
				echo esc_html(
					sprintf(
						/* translators: 1: displayed problem groups, 2: total problem groups. */
						__( 'Showing the %1$d highest-priority problem groups out of %2$d detected. Resolve or review these items, then run the check again to see the next group.', 'assistkit-site-optimizer-toolkit' ),
						$shown_count,
						$issue_count
					)
				);
				?>
			</p>
		<?php endif; ?>

		<?php if ( $issue_count ) : ?>
			<div class="assistkit-sot-task-health-issues">
				<?php foreach ( $issues as $issue ) : ?>
					<article class="assistkit-sot-task-health-issue is-<?php echo esc_attr( $issue['severity'] ); ?>">
						<div class="assistkit-sot-task-health-issue-heading">
							<span class="assistkit-sot-task-health-system"><?php echo esc_html( $issue['system'] ); ?></span>
							<h4><?php echo esc_html( $issue['title'] ); ?></h4>
							<div class="assistkit-sot-task-health-owner"><strong><?php echo esc_html__( 'Owner:', 'assistkit-site-optimizer-toolkit' ); ?></strong> <?php echo esc_html( $issue['owner']['label'] ); ?></div>
						</div>
						<p><?php echo esc_html( $issue['summary'] ); ?></p>

						<?php if ( ! empty( $issue['details'] ) ) : ?>
							<dl class="assistkit-sot-task-health-facts">
								<?php foreach ( $issue['details'] as $label => $value ) : ?>
									<div>
										<dt><?php echo esc_html( $label ); ?></dt>
										<dd><?php echo esc_html( $value ); ?></dd>
									</div>
								<?php endforeach; ?>
							</dl>
						<?php endif; ?>

						<div class="assistkit-sot-task-health-issue-footer">
							<details>
								<summary><?php echo esc_html__( 'Technical details', 'assistkit-site-optimizer-toolkit' ); ?></summary>
								<p><strong><?php echo esc_html__( 'Hook:', 'assistkit-site-optimizer-toolkit' ); ?></strong> <code><?php echo esc_html( $issue['hook'] ); ?></code></p>
								<p><strong><?php echo esc_html__( 'Arguments:', 'assistkit-site-optimizer-toolkit' ); ?></strong> <code><?php echo esc_html( self::format_arguments( $issue['arguments'] ) ); ?></code></p>
								<?php if ( ! empty( $issue['owner']['detail'] ) ) : ?>
									<p><strong><?php echo esc_html__( 'Ownership evidence:', 'assistkit-site-optimizer-toolkit' ); ?></strong> <?php echo esc_html( $issue['owner']['detail'] ); ?></p>
								<?php endif; ?>
							</details>

							<?php if ( ! empty( $issue['action'] ) ) : ?>
								<button type="button" class="button button-secondary assistkit-sot-task-health-action" data-task-action="<?php echo esc_attr( $issue['action']['key'] ); ?>" data-task-issue="<?php echo esc_attr( $issue['id'] ); ?>" data-confirm="<?php echo esc_attr( $issue['action']['confirm'] ); ?>">
									<?php echo esc_html( $issue['action']['label'] ); ?>
								</button>
							<?php endif; ?>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		<?php else : ?>
			<p class="assistkit-sot-task-health-note"><?php echo esc_html__( 'Healthy tasks remain hidden from the main results. The daily automatic check builds a small observation history so AssistKit can distinguish temporary callback or timing conditions from tasks that need review, high-confidence leftovers, or repeatedly overdue work.', 'assistkit-site-optimizer-toolkit' ); ?></p>
		<?php endif; ?>

		<?php if ( $task_total || $task_rows ) : ?>
			<details class="assistkit-sot-task-inventory">
				<summary>
					<?php
					echo esc_html(
						sprintf(
							/* translators: %d: number of active scheduled tasks. */
							_n( 'Technical reference: View %d existing scheduled task', 'Technical reference: View %d existing scheduled tasks', $task_total, 'assistkit-site-optimizer-toolkit' ),
							$task_total
						)
					);
					?>
				</summary>
				<div class="assistkit-sot-task-inventory-body">
					<p><?php echo esc_html__( 'This reference includes healthy and problematic WP-Cron events plus pending or in-progress Scheduled Actions. No task is changed from this table.', 'assistkit-site-optimizer-toolkit' ); ?></p>
					<?php if ( $task_total > count( $task_rows ) ) : ?>
						<p class="assistkit-sot-task-inventory-limit">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: displayed task count, 2: total task count. */
									__( 'Showing the earliest %1$d of %2$d tasks to keep this page responsive.', 'assistkit-site-optimizer-toolkit' ),
									count( $task_rows ),
									$task_total
								)
							);
							?>
						</p>
					<?php endif; ?>
					<div class="assistkit-sot-task-inventory-table-wrap">
						<table class="widefat striped assistkit-sot-task-inventory-table">
							<thead>
								<tr>
									<th><?php echo esc_html__( 'Task', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th><?php echo esc_html__( 'Owner', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th><?php echo esc_html__( 'System', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th><?php echo esc_html__( 'Next run', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th><?php echo esc_html__( 'Schedule', 'assistkit-site-optimizer-toolkit' ); ?></th>
									<th><?php echo esc_html__( 'Status', 'assistkit-site-optimizer-toolkit' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $task_rows as $task ) : ?>
									<tr>
										<td><code><?php echo esc_html( $task['hook'] ); ?></code></td>
										<td><?php echo esc_html( $task['owner'] ); ?></td>
										<td><?php echo esc_html( $task['system'] ); ?></td>
										<td><?php echo esc_html( $task['next_run'] ); ?></td>
										<td><?php echo esc_html( $task['schedule'] ); ?></td>
										<td><?php echo esc_html( $task['status'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</div>
			</details>
		<?php endif; ?>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Perform one explicitly selected remediation action.
	 *
	 * @param string $issue_id Issue identifier.
	 * @param string $action   Requested action.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function perform_action( $issue_id, $action ) {
		if ( 'undo_last' === $action ) {
			$result = self::undo_last_wp_cron_change();

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			self::clear_diagnostic_cache();

			return array(
				'message' => sprintf(
					/* translators: %d: restored WP-Cron event count. */
					__( 'Best-effort restore complete. %d WP-Cron event(s) were restored.', 'assistkit-site-optimizer-toolkit' ),
					$result
				),
				'report'  => self::get_report( false ),
			);
		}

		$report = self::get_report( false, false );
		$issue  = null;

		foreach ( $report['issues'] as $candidate ) {
			if ( hash_equals( (string) $candidate['id'], (string) $issue_id ) ) {
				$issue = $candidate;
				break;
			}
		}

		if ( ! $issue || empty( $issue['action']['key'] ) || ! hash_equals( (string) $issue['action']['key'], (string) $action ) ) {
			return new WP_Error( 'assistkit_sot_task_issue_changed', __( 'This scheduled task problem has changed or is no longer present. Run the check again.', 'assistkit-site-optimizer-toolkit' ) );
		}

		$count = 0;

		switch ( $action ) {
			case 'remove_wp_duplicates':
			case 'remove_wp_abandoned':
				$count = self::remove_wp_cron_events( $issue['targets'], $issue['title'] );
				$message = sprintf(
					/* translators: %d: removed WP-Cron event count. */
					__( '%d WP-Cron event(s) removed. The owning plugin may create them again if they are still required.', 'assistkit-site-optimizer-toolkit' ),
					$count
				);
				break;

			case 'delete_failed_actions':
				$count   = self::delete_failed_actions( $issue['targets'] );
				$message = sprintf(
					/* translators: %d: deleted failed Scheduled Action count. */
					__( '%d failed Scheduled Action record(s) and their logs were deleted. This clears the history but does not correct the cause of the failures.', 'assistkit-site-optimizer-toolkit' ),
					$count
				);
				break;

			case 'cancel_actions':
			case 'cancel_action_duplicates':
				$count   = self::cancel_actions( $issue['targets'] );
				$message = sprintf(
					/* translators: %d: canceled Scheduled Action count. */
					__( '%d Scheduled Action(s) canceled. The owning plugin may schedule new actions if the work is still required.', 'assistkit-site-optimizer-toolkit' ),
					$count
				);
				break;

			default:
				return new WP_Error( 'assistkit_sot_task_action_invalid', __( 'The requested scheduled task action is not available.', 'assistkit-site-optimizer-toolkit' ) );
		}

		if ( $count < 1 ) {
			return new WP_Error( 'assistkit_sot_task_action_failed', __( 'No scheduled tasks were changed. They may already have run or been changed by another process.', 'assistkit-site-optimizer-toolkit' ) );
		}

		self::clear_diagnostic_cache();

		return array(
			'message' => $message,
			'report'  => self::get_report( false ),
		);
	}

	/**
	 * Flatten WordPress's cron option into normalized event records.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_wp_cron_events() {
		$cron   = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$cron   = is_array( $cron ) ? $cron : array();
		$events = array();

		foreach ( $cron as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}

			foreach ( $hooks as $hook => $instances ) {
				if ( ! is_array( $instances ) ) {
					continue;
				}

				foreach ( $instances as $event ) {
					$events[] = array(
						'timestamp' => absint( $timestamp ),
						'hook'      => (string) $hook,
						'args'      => isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array(),
						'schedule'  => isset( $event['schedule'] ) ? sanitize_key( $event['schedule'] ) : '',
						'interval'  => isset( $event['interval'] ) ? absint( $event['interval'] ) : 0,
					);
				}
			}
		}

		return $events;
	}

	/**
	 * Detect a site-wide runner failure from several independent overdue tasks.
	 * Missing-callback events are excluded so leftovers from removed plugins do
	 * not make the scheduler itself look broken.
	 *
	 * @param array<int, array<string, mixed>>           $events WP-Cron events.
	 * @param array<string, array<string, mixed>>        $owners Owner data keyed by hook.
	 * @param int                                        $now    Current Unix timestamp.
	 * @return array<string, mixed>
	 */
	private static function assess_wp_cron_runner( $events, $owners, $now ) {
		$overdue_hooks   = array();
		$affected_owners = array();
		$oldest          = $now;
		$core_affected   = false;
		$frequent_hook   = '';
		$frequent_time   = $now;

		foreach ( $events as $event ) {
			if ( empty( $event['schedule'] ) || empty( $event['timestamp'] ) || $event['timestamp'] > $now - self::RUNNER_STALLED_MIN_AGE ) {
				continue;
			}

			$hook  = (string) $event['hook'];
			$owner = isset( $owners[ $hook ] ) && is_array( $owners[ $hook ] ) ? $owners[ $hook ] : array();

			// Only active, callable work is evidence that the common runner has
			// stopped. Missing callbacks are handled separately as leftovers.
			if ( empty( $owner['callable_callback_count'] ) ) {
				continue;
			}

			if ( ! isset( $overdue_hooks[ $hook ] ) || $event['timestamp'] < $overdue_hooks[ $hook ]['timestamp'] ) {
				$overdue_hooks[ $hook ] = array(
					'timestamp' => absint( $event['timestamp'] ),
					'interval'  => absint( $event['interval'] ?? 0 ),
					'owner'     => $owner,
				);
			}
		}

		foreach ( $overdue_hooks as $hook => $event ) {
			$owner_label = ! empty( $event['owner']['label'] ) ? (string) $event['owner']['label'] : __( 'Unknown', 'assistkit-site-optimizer-toolkit' );
			$owner_key   = strtolower( $owner_label );

			$affected_owners[ $owner_key ] = $owner_label;
			$oldest = min( $oldest, absint( $event['timestamp'] ) );

			if ( 'core' === ( $event['owner']['kind'] ?? '' ) ) {
				$core_affected = true;
			}

			if ( ! empty( $event['interval'] ) && $event['interval'] <= HOUR_IN_SECONDS && $event['timestamp'] < $frequent_time ) {
				$frequent_hook = (string) $hook;
				$frequent_time = absint( $event['timestamp'] );
			}
		}

		$hook_count  = count( $overdue_hooks );
		$owner_count = count( $affected_owners );
		$stalled     = $hook_count >= self::RUNNER_STALLED_MIN_HOOKS
			&& $owner_count >= self::RUNNER_STALLED_MIN_OWNERS
			&& ( $core_affected || '' !== $frequent_hook );

		return array(
			'stalled'          => $stalled,
			'overdue_hooks'    => $hook_count,
			'affected_owners'  => $owner_count,
			'owner_labels'     => array_values( $affected_owners ),
			'oldest_timestamp' => $hook_count ? $oldest : 0,
			'core_affected'    => $core_affected,
			'frequent_hook'    => $frequent_hook,
			'frequent_time'    => '' !== $frequent_hook ? $frequent_time : 0,
			'external_cron'    => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
		);
	}

	/**
	 * Inspect WP-Cron events.
	 *
	 * @param bool $record_observations Record one autonomous daily observation.
	 * @return array<string, mixed>
	 */
	private static function scan_wp_cron( $record_observations ) {
		$events = self::get_wp_cron_events();
		$now    = time();

		$issues           = array();
		$event_groups     = array();
		$duplicate_groups = array();
		$owner_cache      = array();

		foreach ( $events as $event ) {
			$key = self::fingerprint( array( $event['hook'], $event['args'], $event['schedule'], $event['interval'] ) );
			$event_groups[ $key ][] = $event;

			if ( ! isset( $owner_cache[ $event['hook'] ] ) ) {
				$owner_cache[ $event['hook'] ] = self::identify_hook_owner( $event['hook'] );
			}

			if ( '' === $event['schedule'] ) {
				continue;
			}

			$duplicate_groups[ $key ][] = $event;
		}

		$runner_status = self::assess_wp_cron_runner( $events, $owner_cache, $now );

		$duplicate_keys = array();
		$duplicate_issue_count = 0;

		foreach ( $duplicate_groups as $key => $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}

			if ( $duplicate_issue_count >= self::MAX_CATEGORY_ISSUES ) {
				break;
			}

			usort(
				$group,
				static function ( $left, $right ) {
					return $left['timestamp'] <=> $right['timestamp'];
				}
			);

			// WordPress briefly stores the current and next recurrence together
			// while a due event is being rescheduled. Do not classify that normal
			// execution window as a duplicate schedule.
			if ( 2 === count( $group ) && $group[0]['timestamp'] <= $now && $group[0]['timestamp'] >= $now - 10 * MINUTE_IN_SECONDS ) {
				continue;
			}

			$keep       = array_shift( $group );
			$owner      = $owner_cache[ $keep['hook'] ];
			$remove_num = count( $group );
			$can_remove = ! in_array( $owner['kind'], array( 'core', 'assistkit' ), true );
			$duplicate_keys[ $key ] = true;

			$issues[] = self::make_issue(
				'wp_duplicate',
				$key,
				'warning',
				__( 'WP-Cron', 'assistkit-site-optimizer-toolkit' ),
				__( 'Probable duplicate recurring schedules', 'assistkit-site-optimizer-toolkit' ),
				sprintf(
					/* translators: 1: total duplicate count, 2: retained date/time, 3: removed duplicate count. */
					__( '%1$d equivalent recurring events use the same hook, arguments, schedule, and interval. AssistKit recommends keeping the earliest event at %2$s and removing the other %3$d.', 'assistkit-site-optimizer-toolkit' ),
					$remove_num + 1,
					self::format_timestamp( $keep['timestamp'] ),
					$remove_num
				),
				$keep['hook'],
				$keep['args'],
				$owner,
				array(
					__( 'Equivalent schedules', 'assistkit-site-optimizer-toolkit' ) => (string) ( $remove_num + 1 ),
					__( 'Recurrence', 'assistkit-site-optimizer-toolkit' )          => self::format_recurrence( $keep['schedule'], $keep['interval'] ),
					__( 'Recommended result', 'assistkit-site-optimizer-toolkit' ) => sprintf( __( 'Keep 1; remove %d', 'assistkit-site-optimizer-toolkit' ), $remove_num ),
				),
				$can_remove ? array(
					'key'     => 'remove_wp_duplicates',
					'label'   => sprintf( __( 'Keep Earliest and Remove %d', 'assistkit-site-optimizer-toolkit' ), $remove_num ),
					'confirm' => __( 'Remove the duplicate WP-Cron schedules while keeping the earliest event? A plugin may recreate the removed schedules.', 'assistkit-site-optimizer-toolkit' ),
				) : array(),
				$group
			);
			$duplicate_issue_count++;
		}

		$previous     = get_option( self::OBSERVATION_OPTION, array() );
		$previous     = is_array( $previous ) ? $previous : array();
		$current      = array();
		$overdue_sets = array();

		foreach ( $event_groups as $key => $group ) {
			usort(
				$group,
				static function ( $left, $right ) {
					return $left['timestamp'] <=> $right['timestamp'];
				}
			);

			$event        = $group[0];
			$owner        = $owner_cache[ $event['hook'] ];
			$has_callable = ! empty( $owner['callable_callback_count'] );
			$is_overdue    = $event['timestamp'] <= $now - self::WP_CRON_GRACE;

			if ( $is_overdue ) {
				$overdue_sets[ $key ] = $group;
			}

			if ( $has_callable && ! $is_overdue ) {
				continue;
			}

			$prior = isset( $previous[ $key ] ) && is_array( $previous[ $key ] ) ? $previous[ $key ] : array();
			$entry = array(
				'first_seen'                    => ! empty( $prior['first_seen'] ) ? absint( $prior['first_seen'] ) : $now,
				'last_seen'                     => $now,
				'missing_first_seen'            => ! empty( $prior['missing_first_seen'] ) ? absint( $prior['missing_first_seen'] ) : 0,
				'missing_last_incremented'       => ! empty( $prior['missing_last_incremented'] ) ? absint( $prior['missing_last_incremented'] ) : 0,
				'missing_callback_observations' => ! empty( $prior['missing_callback_observations'] ) ? absint( $prior['missing_callback_observations'] ) : 0,
				'overdue_first_seen'            => ! empty( $prior['overdue_first_seen'] ) ? absint( $prior['overdue_first_seen'] ) : 0,
				'overdue_last_incremented'       => ! empty( $prior['overdue_last_incremented'] ) ? absint( $prior['overdue_last_incremented'] ) : absint( $prior['last_incremented'] ?? 0 ),
				'overdue_observations'           => ! empty( $prior['overdue_observations'] ) ? absint( $prior['overdue_observations'] ) : absint( $prior['observations'] ?? 0 ),
				'oldest_event'                  => $event['timestamp'],
			);

			if ( ! $has_callable ) {
				if ( ! $entry['missing_first_seen'] ) {
					$entry['missing_first_seen'] = $now;
				}

				if ( $record_observations && ( ! $entry['missing_last_incremented'] || $now - $entry['missing_last_incremented'] >= self::OBSERVATION_INTERVAL ) ) {
					$entry['missing_callback_observations']++;
					$entry['missing_last_incremented'] = $now;
				}
			} else {
				$entry['missing_first_seen']            = 0;
				$entry['missing_last_incremented']       = 0;
				$entry['missing_callback_observations'] = 0;
			}

			if ( $is_overdue ) {
				if ( ! $entry['overdue_first_seen'] ) {
					$entry['overdue_first_seen'] = $now;
				}

				if ( $record_observations && ( ! $entry['overdue_last_incremented'] || $now - $entry['overdue_last_incremented'] >= self::OBSERVATION_INTERVAL ) ) {
					$entry['overdue_observations']++;
					$entry['overdue_last_incremented'] = $now;
				}
			} else {
				$entry['overdue_first_seen']       = 0;
				$entry['overdue_last_incremented'] = 0;
				$entry['overdue_observations']     = 0;
			}

			$current[ $key ] = $entry;
		}

		if ( $record_observations ) {
			update_option( self::OBSERVATION_OPTION, $current, false );
		}

		$abandoned_keys   = array();
		$abandoned_issues = array();

		foreach ( $event_groups as $key => $group ) {
			if ( isset( $duplicate_keys[ $key ] ) || count( $abandoned_issues ) >= self::MAX_CATEGORY_ISSUES ) {
				continue;
			}

			usort(
				$group,
				static function ( $left, $right ) {
					return $left['timestamp'] <=> $right['timestamp'];
				}
			);

			$event        = $group[0];
			$owner        = $owner_cache[ $event['hook'] ];
			$entry        = isset( $current[ $key ] ) ? $current[ $key ] : array();
			$observations = absint( $entry['missing_callback_observations'] ?? 0 );
			$registered   = absint( $owner['registered_callback_count'] ?? $owner['callback_count'] ?? 0 );
			$has_callable = ! empty( $owner['callable_callback_count'] );
			$protected    = in_array( $owner['kind'], array( 'core', 'assistkit' ), true );
			$overdue_for  = max( 0, $now - $event['timestamp'] );
			$is_recurring = '' !== $event['schedule'];
			$owner_state             = isset( $owner['state'] ) ? (string) $owner['state'] : 'unknown';
			$is_retired              = 'retired' === ( $owner['cleanup_evidence'] ?? '' );
			$owner_absent            = 'plugin' === ( $owner['kind'] ?? '' ) && 'absent' === $owner_state;
			$owner_unknown           = 'unknown' === ( $owner['kind'] ?? '' );
			$likely_unowned_leftover = $owner_unknown && ! $registered;
			$can_remove              = $is_retired || $owner_absent || $likely_unowned_leftover;

			if ( $protected || $has_callable || $observations < self::ABANDONED_OBSERVATIONS ) {
				continue;
			}

			// Some active plugins and frameworks attach cron callbacks only when a
			// feature currently has work to perform. An absent callback during an
			// inspection request is therefore not a leftover signal on its own.
			if ( ! $registered && in_array( $owner['kind'] ?? '', array( 'plugin', 'framework' ), true ) && 'active' === $owner_state && ! $is_retired ) {
				continue;
			}

			// Future one-time events can register callbacks conditionally. Require
			// them to be substantially overdue before reporting a callback concern.
			if ( ! $is_recurring && $overdue_for < DAY_IN_SECONDS ) {
				continue;
			}

			$abandoned_keys[ $key ] = true;
			$callback_state         = $registered
				? __( 'Registered but not callable', 'assistkit-site-optimizer-toolkit' )
				: __( 'Not detected', 'assistkit-site-optimizer-toolkit' );

			$details = array(
				__( 'Daily callback checks', 'assistkit-site-optimizer-toolkit' ) => (string) $observations,
				__( 'Callback status', 'assistkit-site-optimizer-toolkit' )       => $callback_state,
				__( 'Schedule', 'assistkit-site-optimizer-toolkit' )              => self::format_recurrence( $event['schedule'], $event['interval'] ),
				__( 'Classification', 'assistkit-site-optimizer-toolkit' )        => $likely_unowned_leftover
					? __( 'Likely leftover', 'assistkit-site-optimizer-toolkit' )
					: ( $can_remove
						? __( 'High-confidence leftover', 'assistkit-site-optimizer-toolkit' )
						: __( 'Review recommended', 'assistkit-site-optimizer-toolkit' ) ),
			);

			if ( $overdue_for > self::WP_CRON_GRACE ) {
				$details[ __( 'Overdue by', 'assistkit-site-optimizer-toolkit' ) ] = human_time_diff( $event['timestamp'], $now );
			}

			if ( $is_retired ) {
				$summary = sprintf(
					/* translators: %d: number of separate daily health checks. */
					__( 'No callable callback was observed during %d separate daily health checks, and this exact hook is recognized as retired. It is a high-confidence leftover and can be removed.', 'assistkit-site-optimizer-toolkit' ),
					$observations
				);
			} elseif ( $owner_absent ) {
				$summary = sprintf(
					/* translators: %d: number of separate daily health checks. */
					__( 'No callable callback was observed during %d separate daily health checks, and the matching owning plugin is not installed. This is a high-confidence leftover.', 'assistkit-site-optimizer-toolkit' ),
					$observations
				);
			} elseif ( $likely_unowned_leftover ) {
				$summary = sprintf(
					/* translators: %d: number of separate daily health checks. */
					__( 'No registered or callable callback was observed during %d separate daily health checks. WordPress does not retain the plugin that originally scheduled an event after that code is deleted, so the owner cannot be named. This is a likely leftover and can be removed with best-effort undo available.', 'assistkit-site-optimizer-toolkit' ),
					$observations
				);
				$owner['detail'] = __( 'No owner metadata remains in WordPress. Repeated checks found no registered callback, which commonly indicates an event left behind by deleted plugin, theme, or custom code.', 'assistkit-site-optimizer-toolkit' );
			} elseif ( $registered ) {
				$summary = sprintf(
					/* translators: %d: number of separate daily health checks. */
					__( 'A callback is registered for this task, but no callable function or method was available during %d separate daily health checks. Review the owning feature or its code; AssistKit will not remove the event without stronger evidence.', 'assistkit-site-optimizer-toolkit' ),
					$observations
				);
			} else {
				$summary = sprintf(
					/* translators: %d: number of separate daily health checks. */
					__( 'No callable callback was observed during %d separate daily health checks. Some tasks register callbacks conditionally, so this event needs review but is not automatically considered safe to remove.', 'assistkit-site-optimizer-toolkit' ),
					$observations
				);
			}

			$abandoned_issues[] = self::make_issue(
				$can_remove ? 'wp_leftover' : 'wp_callback_review',
				$key,
				$can_remove && ! $likely_unowned_leftover && $overdue_for >= 7 * DAY_IN_SECONDS ? 'critical' : ( $can_remove || $registered || 'inactive' === $owner_state ? 'warning' : 'notice' ),
				__( 'WP-Cron', 'assistkit-site-optimizer-toolkit' ),
				$likely_unowned_leftover
					? __( 'Likely leftover WP-Cron event', 'assistkit-site-optimizer-toolkit' )
					: ( $can_remove
						? __( 'High-confidence leftover WP-Cron event', 'assistkit-site-optimizer-toolkit' )
						: ( $registered ? __( 'Broken scheduled task callback', 'assistkit-site-optimizer-toolkit' ) : __( 'Scheduled task callback needs review', 'assistkit-site-optimizer-toolkit' ) ) ),
				$summary,
				$event['hook'],
				$event['args'],
				$owner,
				$details,
				$can_remove ? array(
					'key'     => 'remove_wp_abandoned',
					'label'   => $likely_unowned_leftover
						? __( 'Remove Likely Leftover', 'assistkit-site-optimizer-toolkit' )
						: __( 'Remove Leftover Event', 'assistkit-site-optimizer-toolkit' ),
					'confirm' => $likely_unowned_leftover
						? __( 'Remove this likely leftover WP-Cron event? Its original owner cannot be identified because WordPress stores no owner with cron events. AssistKit will save its schedule for a best-effort undo.', 'assistkit-site-optimizer-toolkit' )
						: __( 'Remove this high-confidence leftover WP-Cron event? AssistKit will save its schedule for a best-effort undo.', 'assistkit-site-optimizer-toolkit' ),
				) : array(),
				$group
			);
		}

		if ( ! empty( $runner_status['stalled'] ) ) {
			// Do not offer event-removal actions while a common runner outage is
			// the more likely explanation for the site's overdue schedules.
			$abandoned_keys   = array();
			$abandoned_issues = array();
		}

		$issues = array_merge( $issues, $abandoned_issues );

		$overdue_issues = array();

		foreach ( $overdue_sets as $key => $group ) {
			if ( isset( $duplicate_keys[ $key ] ) || isset( $abandoned_keys[ $key ] ) ) {
				continue;
			}

			$event        = $group[0];
			$entry        = isset( $current[ $key ] ) ? $current[ $key ] : array();
			$observations = absint( $entry['overdue_observations'] ?? 0 );
			$overdue_for  = max( 0, $now - $event['timestamp'] );
			$owner        = $owner_cache[ $event['hook'] ];

			if ( $observations < self::ABANDONED_OBSERVATIONS && $overdue_for < self::WP_CRON_LONG_OVERDUE ) {
				continue;
			}

			if ( count( $overdue_issues ) >= self::MAX_CATEGORY_ISSUES ) {
				break;
			}

			$overdue_issues[] = self::make_issue(
				'wp_overdue',
				$key,
				$overdue_for >= 7 * DAY_IN_SECONDS ? 'critical' : 'warning',
				__( 'WP-Cron', 'assistkit-site-optimizer-toolkit' ),
				__( 'Repeatedly overdue WP-Cron event', 'assistkit-site-optimizer-toolkit' ),
				sprintf(
					/* translators: 1: overdue duration, 2: observation count. */
					__( 'This event is %1$s overdue and remained overdue across %2$d daily AssistKit check(s). This can indicate that WP-Cron is not being triggered reliably; removing the event would not correct that underlying scheduling problem.', 'assistkit-site-optimizer-toolkit' ),
					human_time_diff( $event['timestamp'], $now ),
					$observations
				),
				$event['hook'],
				$event['args'],
				$owner,
				array(
					__( 'Overdue by', 'assistkit-site-optimizer-toolkit' )           => human_time_diff( $event['timestamp'], $now ),
					__( 'Daily overdue checks', 'assistkit-site-optimizer-toolkit' ) => (string) $observations,
					__( 'Next step', 'assistkit-site-optimizer-toolkit' )            => __( 'Check loopback requests and the server cron runner', 'assistkit-site-optimizer-toolkit' ),
				),
				array(),
				array()
			);
		}

		if ( ! empty( $runner_status['stalled'] ) ) {
			$external_cron = ! empty( $runner_status['external_cron'] );
			$oldest        = absint( $runner_status['oldest_timestamp'] );
			$summary       = $external_cron
				? sprintf(
					/* translators: 1: overdue recurring hook count, 2: owner count, 3: oldest overdue duration. */
					__( '%1$d active recurring tasks from %2$d owners are at least one hour overdue; the oldest is approximately %3$s late. Because DISABLE_WP_CRON is enabled, the configured server cron may not be running, may not be reaching wp-cron.php, or may be ending before WordPress finishes the queue.', 'assistkit-site-optimizer-toolkit' ),
					absint( $runner_status['overdue_hooks'] ),
					absint( $runner_status['affected_owners'] ),
					human_time_diff( $oldest, $now )
				)
				: sprintf(
					/* translators: 1: overdue recurring hook count, 2: owner count, 3: oldest overdue duration. */
					__( '%1$d active recurring tasks from %2$d owners are at least one hour overdue; the oldest is approximately %3$s late. This points to a site-wide WP-Cron spawning or execution problem rather than several unrelated task failures.', 'assistkit-site-optimizer-toolkit' ),
					absint( $runner_status['overdue_hooks'] ),
					absint( $runner_status['affected_owners'] ),
					human_time_diff( $oldest, $now )
				);

			$details = array(
				__( 'Overdue recurring hooks', 'assistkit-site-optimizer-toolkit' ) => (string) absint( $runner_status['overdue_hooks'] ),
				__( 'Affected owners', 'assistkit-site-optimizer-toolkit' )        => (string) absint( $runner_status['affected_owners'] ),
				__( 'Oldest overdue task', 'assistkit-site-optimizer-toolkit' )    => human_time_diff( $oldest, $now ),
				__( 'Cron configuration', 'assistkit-site-optimizer-toolkit' )     => $external_cron
					? __( 'External server cron required', 'assistkit-site-optimizer-toolkit' )
					: __( 'Visitor-triggered WP-Cron enabled', 'assistkit-site-optimizer-toolkit' ),
				__( 'Recommended check', 'assistkit-site-optimizer-toolkit' )      => $external_cron
					? __( 'Server cron command, full executable path, HTTP response, and scheduler log', 'assistkit-site-optimizer-toolkit' )
					: __( 'Loopback requests, wp-cron.php access, firewall rules, and PHP errors', 'assistkit-site-optimizer-toolkit' ),
			);

			if ( ! empty( $runner_status['frequent_hook'] ) ) {
				$details[ __( 'Frequent task also overdue', 'assistkit-site-optimizer-toolkit' ) ] = (string) $runner_status['frequent_hook'];
			}

			$issues[] = self::make_issue(
				'wp_runner_stalled',
				'external-' . ( $external_cron ? '1' : '0' ),
				'critical',
				__( 'WP-Cron', 'assistkit-site-optimizer-toolkit' ),
				__( 'WP-Cron runner appears stalled', 'assistkit-site-optimizer-toolkit' ),
				$summary,
				'wp-cron.php',
				array(),
				array(
					'label'          => __( 'WordPress scheduling system', 'assistkit-site-optimizer-toolkit' ),
					'kind'           => 'core',
					'state'          => 'active',
					'detail'         => __( 'Several active callbacks from independent owners are overdue at the same time.', 'assistkit-site-optimizer-toolkit' ),
					'callback_count' => 1,
				),
				$details,
				array(),
				array()
			);
		} else {
			$issues = array_merge( $issues, $overdue_issues );
		}

		return array(
			'total'         => count( $events ),
			'issues'        => $issues,
			'runner_status' => $runner_status,
		);
	}

	/**
	 * Inspect available Action Scheduler tables.
	 *
	 * @return array<string, mixed>
	 */
	private static function scan_action_scheduler() {
		if ( ! class_exists( 'AssistKit_SOT_Database_Optimizer' ) || ! AssistKit_SOT_Database_Optimizer::action_scheduler_tables_available() ) {
			return array(
				'available' => false,
				'total'     => 0,
				'issues'    => array(),
			);
		}

		global $wpdb;

		$actions_table = $wpdb->prefix . 'actionscheduler_actions';
		$logs_table    = $wpdb->prefix . 'actionscheduler_logs';
		$groups_table  = $wpdb->prefix . 'actionscheduler_groups';
		$issues        = array();
		$groups        = array();
		$extended_args_select = self::database_column_exists( $actions_table, 'extended_args' ) ? ', extended_args' : '';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Read-only health analysis of Action Scheduler's own bounded tables.
		if ( self::database_table_exists( $groups_table ) ) {
			foreach ( (array) $wpdb->get_results( "SELECT group_id, slug FROM `{$groups_table}`", ARRAY_A ) as $group ) {
				$groups[ absint( $group['group_id'] ) ] = sanitize_text_field( $group['slug'] );
			}
		}

		$failure_cutoff = gmdate( 'Y-m-d H:i:s', time() - self::FAILURE_WINDOW );
		$total          = absint(
			$wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM `{$actions_table}`
					WHERE status IN ('pending', 'in-progress')
						OR ( status = 'failed' AND last_attempt_gmt >= %s )",
					$failure_cutoff
				)
			)
		);

		$failed_rows    = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action_id, hook, args{$extended_args_select}, group_id, scheduled_date_gmt, last_attempt_gmt
				FROM `{$actions_table}`
				WHERE status = %s AND last_attempt_gmt >= %s
				ORDER BY action_id DESC LIMIT %d",
				'failed',
				$failure_cutoff,
				self::MAX_ACTION_ROWS
			),
			ARRAY_A
		);

		$failure_groups = self::group_action_rows( $failed_rows, false );
		$failure_issue_count = 0;

		foreach ( $failure_groups as $key => $group ) {
			if ( count( $group ) < 3 ) {
				continue;
			}

			if ( $failure_issue_count >= self::MAX_CATEGORY_ISSUES ) {
				break;
			}

			$latest        = $group[0];
			$group_name    = self::action_group_name( $latest, $groups );
			$owner         = self::identify_hook_owner( $latest['hook'] );
			$latest_error  = self::latest_action_log( $logs_table, absint( $latest['action_id'] ) );
			$failure_count = count( $group );

			$details = array(
				__( 'Failures in the last 7 days', 'assistkit-site-optimizer-toolkit' ) => (string) $failure_count,
				__( 'Action group', 'assistkit-site-optimizer-toolkit' )               => $group_name,
				__( 'Most recent failure', 'assistkit-site-optimizer-toolkit' )        => self::format_gmt_date( $latest['last_attempt_gmt'] ?: $latest['scheduled_date_gmt'] ),
			);

			if ( $latest_error ) {
				$details[ __( 'Latest log message', 'assistkit-site-optimizer-toolkit' ) ] = $latest_error;
			}

			$issues[] = self::make_issue(
				'action_failures',
				$key,
				$failure_count >= 10 ? 'critical' : 'warning',
				__( 'Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
				__( 'Repeatedly failing background task', 'assistkit-site-optimizer-toolkit' ),
				sprintf(
					/* translators: %d: failure count in the last seven days. */
					__( 'This task failed %d times during the last seven days. Deleting the failed records will clear their database history, but it will not fix the plugin, data, or service condition causing the failures.', 'assistkit-site-optimizer-toolkit' ),
					$failure_count
				),
				$latest['hook'],
				self::decode_action_arguments( self::action_arguments_value( $latest ) ),
				$owner,
				$details,
				array(
					'key'     => 'delete_failed_actions',
					'label'   => sprintf( __( 'Delete %d Failure Records', 'assistkit-site-optimizer-toolkit' ), $failure_count ),
					'confirm' => __( 'Permanently delete these failed Scheduled Action records and their logs? This clears diagnostic history and cannot be undone.', 'assistkit-site-optimizer-toolkit' ),
				),
				array_slice( array_map( 'absint', wp_list_pluck( $group, 'action_id' ) ), 0, self::MAX_ACTION_TARGETS )
			);
			$failure_issue_count++;
		}

		$stalled_cutoff = gmdate( 'Y-m-d H:i:s', time() - self::ACTION_STALLED_THRESHOLD );
		$stalled_rows   = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action_id, hook, args{$extended_args_select}, group_id, scheduled_date_gmt, last_attempt_gmt
				FROM `{$actions_table}`
				WHERE status = %s AND last_attempt_gmt IS NOT NULL AND last_attempt_gmt < %s
				ORDER BY last_attempt_gmt ASC LIMIT %d",
				'in-progress',
				$stalled_cutoff,
				self::MAX_ACTION_ROWS
			),
			ARRAY_A
		);

		$stalled_issue_count = 0;

		foreach ( self::group_action_rows( $stalled_rows, false ) as $key => $group ) {
			if ( $stalled_issue_count >= self::MAX_CATEGORY_ISSUES ) {
				break;
			}

			$oldest     = $group[0];
			$owner      = self::identify_hook_owner( $oldest['hook'] );
			$group_name = self::action_group_name( $oldest, $groups );
			$count      = count( $group );

			$issues[] = self::make_issue(
				'action_stalled',
				$key,
				$count >= 5 || strtotime( $oldest['last_attempt_gmt'] . ' UTC' ) < time() - DAY_IN_SECONDS ? 'critical' : 'warning',
				__( 'Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
				__( 'Stalled Scheduled Action', 'assistkit-site-optimizer-toolkit' ),
				sprintf(
					/* translators: 1: action count, 2: duration since the oldest action started. */
					_n( '%1$d action has remained in progress for about %2$s. It may be stuck after an interrupted request.', '%1$d equivalent actions have remained in progress; the oldest for about %2$s. They may be stuck after interrupted requests.', $count, 'assistkit-site-optimizer-toolkit' ),
					$count,
					human_time_diff( strtotime( $oldest['last_attempt_gmt'] . ' UTC' ), time() )
				),
				$oldest['hook'],
				self::decode_action_arguments( self::action_arguments_value( $oldest ) ),
				$owner,
				array(
					__( 'Stalled actions', 'assistkit-site-optimizer-toolkit' ) => (string) $count,
					__( 'Action group', 'assistkit-site-optimizer-toolkit' )    => $group_name,
					__( 'Oldest attempt', 'assistkit-site-optimizer-toolkit' )  => self::format_gmt_date( $oldest['last_attempt_gmt'] ),
				),
				array(
					'key'     => 'cancel_actions',
					'label'   => $count > 1 ? sprintf( __( 'Cancel %d Stalled Actions', 'assistkit-site-optimizer-toolkit' ), $count ) : __( 'Cancel Stalled Action', 'assistkit-site-optimizer-toolkit' ),
					'confirm' => __( 'Cancel the stalled Scheduled Action records? The owning plugin may schedule replacement actions, and cancellation cannot be undone by AssistKit.', 'assistkit-site-optimizer-toolkit' ),
				),
				array_slice( array_map( 'absint', wp_list_pluck( $group, 'action_id' ) ), 0, self::MAX_ACTION_TARGETS )
			);
			$stalled_issue_count++;
		}

		$overdue_cutoff = gmdate( 'Y-m-d H:i:s', time() - self::ACTION_OVERDUE_THRESHOLD );
		$overdue_rows   = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action_id, hook, args{$extended_args_select}, schedule, group_id, scheduled_date_gmt, last_attempt_gmt
				FROM `{$actions_table}`
				WHERE status = %s AND scheduled_date_gmt < %s
				ORDER BY scheduled_date_gmt ASC LIMIT %d",
				'pending',
				$overdue_cutoff,
				self::MAX_ACTION_ROWS
			),
			ARRAY_A
		);

		$overdue_issue_count = 0;

		foreach ( self::group_action_rows( $overdue_rows, false ) as $key => $group ) {
			$oldest_time = strtotime( $group[0]['scheduled_date_gmt'] . ' UTC' );

			if ( count( $group ) < 3 && $oldest_time >= time() - self::WP_CRON_LONG_OVERDUE ) {
				continue;
			}

			if ( $overdue_issue_count >= self::MAX_CATEGORY_ISSUES ) {
				break;
			}

			$oldest     = $group[0];
			$count      = count( $group );
			$owner      = self::identify_hook_owner( $oldest['hook'] );
			$group_name = self::action_group_name( $oldest, $groups );

			$issues[] = self::make_issue(
				'action_overdue',
				$key,
				$oldest_time < time() - 7 * DAY_IN_SECONDS || $count >= 25 ? 'critical' : 'warning',
				__( 'Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
				__( 'Long-overdue Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
				sprintf(
					/* translators: 1: action count, 2: oldest overdue duration. */
					_n( '%1$d pending action is about %2$s overdue.', '%1$d equivalent pending actions are overdue; the oldest by about %2$s.', $count, 'assistkit-site-optimizer-toolkit' ),
					$count,
					human_time_diff( $oldest_time, time() )
				),
				$oldest['hook'],
				self::decode_action_arguments( self::action_arguments_value( $oldest ) ),
				$owner,
				array(
					__( 'Overdue actions', 'assistkit-site-optimizer-toolkit' ) => (string) $count,
					__( 'Action group', 'assistkit-site-optimizer-toolkit' )    => $group_name,
					__( 'Oldest scheduled time', 'assistkit-site-optimizer-toolkit' ) => self::format_gmt_date( $oldest['scheduled_date_gmt'] ),
				),
				array(
					'key'     => 'cancel_actions',
					'label'   => $count > 1 ? sprintf( __( 'Cancel %d Overdue Actions', 'assistkit-site-optimizer-toolkit' ), $count ) : __( 'Cancel Overdue Action', 'assistkit-site-optimizer-toolkit' ),
					'confirm' => __( 'Cancel these long-overdue Scheduled Actions? Confirm first that the underlying work is no longer required. Cancellation cannot be undone by AssistKit.', 'assistkit-site-optimizer-toolkit' ),
				),
				array_slice( array_map( 'absint', wp_list_pluck( $group, 'action_id' ) ), 0, self::MAX_ACTION_TARGETS )
			);
			$overdue_issue_count++;
		}

		$pending_rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT action_id, hook, args{$extended_args_select}, schedule, group_id, scheduled_date_gmt, last_attempt_gmt
				FROM `{$actions_table}` WHERE status = %s
				ORDER BY scheduled_date_gmt ASC LIMIT %d",
				'pending',
				self::MAX_ACTION_ROWS
			),
			ARRAY_A
		);

		$action_duplicate_issue_count = 0;

		foreach ( self::group_action_rows( $pending_rows, true ) as $key => $group ) {
			if ( count( $group ) < 2 ) {
				continue;
			}

			if ( $action_duplicate_issue_count >= self::MAX_CATEGORY_ISSUES ) {
				break;
			}

			usort(
				$group,
				static function ( $left, $right ) {
					return absint( $left['action_id'] ) <=> absint( $right['action_id'] );
				}
			);

			$keep       = array_shift( $group );
			$owner      = self::identify_hook_owner( $keep['hook'] );
			$group_name = self::action_group_name( $keep, $groups );
			$count      = count( $group );

			$issues[] = self::make_issue(
				'action_duplicates',
				$key,
				'warning',
				__( 'Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
				__( 'Probable duplicate Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
				sprintf(
					/* translators: 1: equivalent action count, 2: duplicate count. */
					__( '%1$d pending recurring actions have the same hook, arguments, group, schedule data, and scheduled time. AssistKit recommends keeping the earliest database record and canceling the other %2$d.', 'assistkit-site-optimizer-toolkit' ),
					$count + 1,
					$count
				),
				$keep['hook'],
				self::decode_action_arguments( self::action_arguments_value( $keep ) ),
				$owner,
				array(
					__( 'Equivalent pending actions', 'assistkit-site-optimizer-toolkit' ) => (string) ( $count + 1 ),
					__( 'Action group', 'assistkit-site-optimizer-toolkit' )              => $group_name,
					__( 'Scheduled time', 'assistkit-site-optimizer-toolkit' )            => self::format_gmt_date( $keep['scheduled_date_gmt'] ),
					__( 'Recommended result', 'assistkit-site-optimizer-toolkit' )        => sprintf( __( 'Keep 1; cancel %d', 'assistkit-site-optimizer-toolkit' ), $count ),
				),
				array(
					'key'     => 'cancel_action_duplicates',
					'label'   => sprintf( __( 'Keep Earliest and Cancel %d', 'assistkit-site-optimizer-toolkit' ), $count ),
					'confirm' => __( 'Cancel the probable duplicate Scheduled Actions while keeping the earliest record? The owning plugin may schedule new actions.', 'assistkit-site-optimizer-toolkit' ),
				),
				array_slice( array_map( 'absint', wp_list_pluck( $group, 'action_id' ) ), 0, self::MAX_ACTION_TARGETS )
			);
			$action_duplicate_issue_count++;
		}

		$overdue_count = count( $overdue_rows );

		if ( $total >= 5000 || $overdue_count >= 250 ) {
			$issues[] = self::make_issue(
				'action_backlog',
				(string) $overdue_count,
				'critical',
				__( 'Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
				__( 'Scheduled Action queue overload', 'assistkit-site-optimizer-toolkit' ),
				sprintf(
					/* translators: 1: current/recent action count, 2: overdue pending count inspected. */
					__( 'The queue contains %1$d pending, in-progress, or recently failed actions, including at least %2$d actions more than a day overdue. Review the owning plugins and the Action Scheduler runner before deleting records.', 'assistkit-site-optimizer-toolkit' ),
					$total,
					$overdue_count
				),
				'action-scheduler-backlog',
				array(),
				array(
					'label'          => __( 'Action Scheduler', 'assistkit-site-optimizer-toolkit' ),
					'kind'           => 'framework',
					'state'          => 'active',
					'detail'         => __( 'Detected from the Action Scheduler database tables.', 'assistkit-site-optimizer-toolkit' ),
					'callback_count' => 1,
				),
				array(
					__( 'Current or recent actions', 'assistkit-site-optimizer-toolkit' ) => (string) $total,
					__( 'More than one day overdue', 'assistkit-site-optimizer-toolkit' ) => (string) $overdue_count,
					__( 'Recommended next step', 'assistkit-site-optimizer-toolkit' )    => __( 'Check WP-Cron, Action Scheduler logs, and the likely owning plugins', 'assistkit-site-optimizer-toolkit' ),
				),
				array(),
				array()
			);
		}

		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'available' => true,
			'total'     => $total,
			'issues'    => $issues,
		);
	}

	/**
	 * Build a bounded, read-only inventory for the collapsed technical table.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_task_inventory() {
		$rows        = array();
		$owner_cache = array();
		$wp_total    = 0;
		$now         = time();
		$cron        = function_exists( '_get_cron_array' ) ? _get_cron_array() : array();
		$cron        = is_array( $cron ) ? $cron : array();

		foreach ( $cron as $timestamp => $hooks ) {
			if ( ! is_array( $hooks ) ) {
				continue;
			}

			foreach ( $hooks as $hook => $instances ) {
				if ( ! is_array( $instances ) ) {
					continue;
				}

				foreach ( $instances as $event ) {
					$wp_total++;

					if ( count( $rows ) >= self::MAX_INVENTORY_ROWS ) {
						continue;
					}

					if ( ! isset( $owner_cache[ $hook ] ) ) {
						$owner_cache[ $hook ] = self::identify_hook_owner( (string) $hook );
					}

					$event_time = absint( $timestamp );
					$status     = $event_time < $now - self::WP_CRON_GRACE
						? __( 'Overdue', 'assistkit-site-optimizer-toolkit' )
						: ( $event_time <= $now ? __( 'Due', 'assistkit-site-optimizer-toolkit' ) : __( 'Scheduled', 'assistkit-site-optimizer-toolkit' ) );

					$rows[] = array(
						'hook'      => (string) $hook,
						'owner'     => $owner_cache[ $hook ]['label'],
						'system'    => __( 'WP-Cron', 'assistkit-site-optimizer-toolkit' ),
						'next_run'  => self::format_timestamp( $event_time ),
						'schedule'  => self::format_recurrence(
							isset( $event['schedule'] ) ? sanitize_key( $event['schedule'] ) : '',
							isset( $event['interval'] ) ? absint( $event['interval'] ) : 0
						),
						'status'    => $status,
						'timestamp' => $event_time,
					);
				}
			}
		}

		$action_total = 0;

		if ( class_exists( 'AssistKit_SOT_Database_Optimizer' ) && AssistKit_SOT_Database_Optimizer::action_scheduler_tables_available() ) {
			global $wpdb;

			$actions_table = $wpdb->prefix . 'actionscheduler_actions';
			$action_total  = absint(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only technical inventory count.
				$wpdb->get_var( "SELECT COUNT(*) FROM `{$actions_table}` WHERE status IN ('pending', 'in-progress')" )
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Bounded read-only technical inventory.
			$action_rows = (array) $wpdb->get_results(
				$wpdb->prepare(
					"SELECT action_id, hook, schedule, status, scheduled_date_gmt
					FROM `{$actions_table}` WHERE status IN ('pending', 'in-progress')
					ORDER BY scheduled_date_gmt ASC LIMIT %d",
					self::MAX_INVENTORY_ROWS
				),
				ARRAY_A
			);

			foreach ( $action_rows as $action ) {
				$hook = isset( $action['hook'] ) ? (string) $action['hook'] : '';

				if ( ! isset( $owner_cache[ $hook ] ) ) {
					$owner_cache[ $hook ] = self::identify_hook_owner( $hook );
				}

				$event_time = ! empty( $action['scheduled_date_gmt'] ) ? strtotime( $action['scheduled_date_gmt'] . ' UTC' ) : 0;
				$event_time = false === $event_time ? 0 : absint( $event_time );
				$status_key = isset( $action['status'] ) ? sanitize_key( $action['status'] ) : 'pending';
				$status     = 'in-progress' === $status_key
					? __( 'In progress', 'assistkit-site-optimizer-toolkit' )
					: ( $event_time && $event_time < $now - self::ACTION_OVERDUE_THRESHOLD ? __( 'Overdue', 'assistkit-site-optimizer-toolkit' ) : __( 'Pending', 'assistkit-site-optimizer-toolkit' ) );

				$rows[] = array(
					'hook'      => $hook,
					'owner'     => $owner_cache[ $hook ]['label'],
					'system'    => __( 'Scheduled Actions', 'assistkit-site-optimizer-toolkit' ),
					'next_run'  => $event_time ? self::format_gmt_date( $action['scheduled_date_gmt'] ) : __( 'Unknown', 'assistkit-site-optimizer-toolkit' ),
					'schedule'  => self::format_action_schedule( isset( $action['schedule'] ) ? $action['schedule'] : '' ),
					'status'    => $status,
					'timestamp' => $event_time,
				);
			}
		}

		usort(
			$rows,
			static function ( $left, $right ) {
				$left_time  = absint( $left['timestamp'] ?? 0 );
				$right_time = absint( $right['timestamp'] ?? 0 );

				if ( $left_time === $right_time ) {
					return strcasecmp( $left['hook'], $right['hook'] );
				}

				return $left_time <=> $right_time;
			}
		);

		$rows = array_slice( $rows, 0, self::MAX_INVENTORY_ROWS );

		foreach ( $rows as &$row ) {
			unset( $row['timestamp'] );
		}
		unset( $row );

		return array(
			'total' => $wp_total + $action_total,
			'rows'  => $rows,
		);
	}

	/**
	 * Convert Action Scheduler's stored schedule object into a short label.
	 *
	 * @param string $schedule Serialized schedule data.
	 * @return string
	 */
	private static function format_action_schedule( $schedule ) {
		$schedule = (string) $schedule;

		if ( false !== stripos( $schedule, 'CronSchedule' ) ) {
			return __( 'Recurring cron schedule', 'assistkit-site-optimizer-toolkit' );
		}

		if ( false !== stripos( $schedule, 'IntervalSchedule' ) || false !== stripos( $schedule, 'RecurringSchedule' ) ) {
			return __( 'Recurring', 'assistkit-site-optimizer-toolkit' );
		}

		return __( 'One-time', 'assistkit-site-optimizer-toolkit' );
	}

	/**
	 * Group Action Scheduler rows by task identity, optionally requiring an
	 * exact schedule and date match for high-confidence duplicate detection.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows.
	 * @param bool                             $exact_schedule Exact schedule grouping.
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private static function group_action_rows( $rows, $exact_schedule ) {
		$groups = array();

		foreach ( $rows as $row ) {
			if ( $exact_schedule && ! self::is_recurring_action_schedule( $row['schedule'] ?? '' ) ) {
				continue;
			}

			$identity = array(
				isset( $row['hook'] ) ? $row['hook'] : '',
				self::action_arguments_value( $row ),
				isset( $row['group_id'] ) ? absint( $row['group_id'] ) : 0,
			);

			if ( $exact_schedule ) {
				$identity[] = isset( $row['schedule'] ) ? $row['schedule'] : '';
				$identity[] = isset( $row['scheduled_date_gmt'] ) ? $row['scheduled_date_gmt'] : '';
			}

			$key = self::fingerprint( $identity );
			$groups[ $key ][] = $row;
		}

		return $groups;
	}

	/**
	 * Return the complete Action Scheduler argument payload when newer table
	 * schemas store long values in extended_args.
	 *
	 * @param array<string, mixed> $row Action row.
	 * @return string
	 */
	private static function action_arguments_value( $row ) {
		if ( isset( $row['extended_args'] ) && null !== $row['extended_args'] && '' !== $row['extended_args'] ) {
			return (string) $row['extended_args'];
		}

		return isset( $row['args'] ) ? (string) $row['args'] : '';
	}

	/**
	 * Limit automatic duplicate recommendations to recurring Action Scheduler
	 * schedules. Multiple equivalent one-time/async actions can be intentional.
	 *
	 * @param string $schedule Serialized schedule data.
	 * @return bool
	 */
	private static function is_recurring_action_schedule( $schedule ) {
		$schedule = (string) $schedule;

		return false !== stripos( $schedule, 'IntervalSchedule' )
			|| false !== stripos( $schedule, 'CronSchedule' )
			|| false !== stripos( $schedule, 'RecurringSchedule' );
	}

	/**
	 * Build a normalized issue record.
	 *
	 * @return array<string, mixed>
	 */
	private static function make_issue( $type, $fingerprint, $severity, $system, $title, $summary, $hook, $arguments, $owner, $details, $action, $targets ) {
		return array(
			'id'        => hash( 'sha256', $type . '|' . $fingerprint ),
			'type'      => $type,
			'severity'  => $severity,
			'system'    => $system,
			'title'     => $title,
			'summary'   => $summary,
			'hook'      => $hook,
			'arguments' => $arguments,
			'owner'     => $owner,
			'details'   => $details,
			'action'    => $action,
			'targets'   => $targets,
		);
	}

	/**
	 * Identify a likely owner from registered callbacks first, then cautious
	 * hook-name signatures.
	 *
	 * @param string $hook Hook name.
	 * @return array<string, mixed>
	 */
	private static function identify_hook_owner( $hook ) {
		global $wp_filter;

		$sources                   = array();
		$registered_callback_count = 0;
		$callable_callback_count   = 0;

		if ( isset( $wp_filter[ $hook ] ) && is_object( $wp_filter[ $hook ] ) && isset( $wp_filter[ $hook ]->callbacks ) ) {
			foreach ( (array) $wp_filter[ $hook ]->callbacks as $callbacks ) {
				foreach ( (array) $callbacks as $callback_data ) {
					if ( empty( $callback_data['function'] ) ) {
						continue;
					}

					$registered_callback_count++;

					if ( ! is_callable( $callback_data['function'] ) ) {
						continue;
					}

					$callable_callback_count++;
					$file = self::callback_file( $callback_data['function'] );

					if ( $file ) {
						$sources[] = self::source_from_file( $file );
					}
				}
			}
		}

		$sources = array_values( array_filter( $sources ) );
		$core_owner = self::owner_from_core_hook( $hook );

		// Exact WordPress core hook names take precedence over callback source
		// mapping. Hosting bootstrap wrappers can otherwise make a core event
		// appear to originate from custom code.
		if ( $core_owner ) {
			$core_owner['callback_count']            = $registered_callback_count;
			$core_owner['registered_callback_count'] = $registered_callback_count;
			$core_owner['callable_callback_count']   = $callable_callback_count;
			return $core_owner;
		}

		$signature = false;

		// Freemius data-sync hooks identify the owning product in the hook suffix.
		// Their callbacks can resolve to whichever plugin loaded the shared SDK
		// first, so callback-file attribution would identify the SDK host instead
		// of the product whose scheduled event this is.
		if ( 0 === strpos( $hook, 'fs_data_sync_' ) ) {
			$signature = self::owner_from_hook_signature( $hook );

			if ( $signature ) {
				$signature['callback_count']            = $registered_callback_count;
				$signature['registered_callback_count'] = $registered_callback_count;
				$signature['callable_callback_count']   = $callable_callback_count;
				return $signature;
			}
		}

		if ( $sources ) {
			usort(
				$sources,
				static function ( $left, $right ) {
					return absint( $right['priority'] ?? 0 ) <=> absint( $left['priority'] ?? 0 );
				}
			);

			$source                               = $sources[0];
			$source['callback_count']             = $registered_callback_count;
			$source['registered_callback_count']  = $registered_callback_count;
			$source['callable_callback_count']    = $callable_callback_count;
			unset( $source['priority'] );

			return $source;
		}

		if ( ! $signature ) {
			$signature = self::owner_from_hook_signature( $hook );
		}

		if ( $signature ) {
			$signature['callback_count']            = $registered_callback_count;
			$signature['registered_callback_count'] = $registered_callback_count;
			$signature['callable_callback_count']   = $callable_callback_count;
			return $signature;
		}

		return array(
			'label'                       => $registered_callback_count ? __( 'Registered custom code', 'assistkit-site-optimizer-toolkit' ) : __( 'Unknown', 'assistkit-site-optimizer-toolkit' ),
			'kind'                        => 'unknown',
			'state'                       => $callable_callback_count ? 'active' : 'unknown',
			'detail'                      => $registered_callback_count
				? ( $callable_callback_count
					? __( 'A callable callback is registered, but its source file could not be mapped to WordPress core, a plugin, or the active theme.', 'assistkit-site-optimizer-toolkit' )
					: __( 'A callback is registered, but its function or method is not currently callable.', 'assistkit-site-optimizer-toolkit' ) )
				: __( 'No registered callback or distinctive hook signature was available during this check.', 'assistkit-site-optimizer-toolkit' ),
			'callback_count'              => $registered_callback_count,
			'registered_callback_count'   => $registered_callback_count,
			'callable_callback_count'     => $callable_callback_count,
		);
	}

	/**
	 * Return the source file for a callback when reflection can identify it.
	 *
	 * @param mixed $callback Callback.
	 * @return string
	 */
	private static function callback_file( $callback ) {
		try {
			if ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$callback = explode( '::', $callback, 2 );
			}

			if ( is_array( $callback ) && 2 === count( $callback ) ) {
				$reflection = new ReflectionMethod( $callback[0], $callback[1] );
				return (string) $reflection->getFileName();
			}

			if ( is_string( $callback ) || $callback instanceof Closure ) {
				$reflection = new ReflectionFunction( $callback );
				return (string) $reflection->getFileName();
			}

			if ( is_object( $callback ) && method_exists( $callback, '__invoke' ) ) {
				$reflection = new ReflectionMethod( $callback, '__invoke' );
				return (string) $reflection->getFileName();
			}
		} catch ( ReflectionException $exception ) {
			return '';
		}

		return '';
	}

	/**
	 * Map a source file to WordPress core, a plugin, MU-plugin, or theme.
	 *
	 * @param string $file Source file.
	 * @return array<string, mixed>
	 */
	private static function source_from_file( $file ) {
		$file       = wp_normalize_path( $file );
		$plugin_dir = wp_normalize_path( WP_PLUGIN_DIR ) . '/';
		$mu_dir     = defined( 'WPMU_PLUGIN_DIR' ) ? wp_normalize_path( WPMU_PLUGIN_DIR ) . '/' : '';
		$theme_root = wp_normalize_path( get_theme_root() ) . '/';
		$plugin_own = wp_normalize_path( dirname( __DIR__ ) ) . '/';

		if ( 0 === strpos( $file, $plugin_own ) ) {
			return array(
				'label'    => __( 'AssistKit – Site Optimizer Toolkit', 'assistkit-site-optimizer-toolkit' ),
				'kind'     => 'assistkit',
				'state'    => 'active',
				'detail'   => __( 'Registered callback resolves to the AssistKit plugin directory.', 'assistkit-site-optimizer-toolkit' ),
				'priority' => 110,
			);
		}

		if ( 0 === strpos( $file, $plugin_dir ) ) {
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}

			$relative = ltrim( substr( $file, strlen( $plugin_dir ) ), '/' );
			$slug     = strtok( $relative, '/' );
			$name     = $slug;

			foreach ( get_plugins() as $plugin_file => $data ) {
				if ( 0 === strpos( wp_normalize_path( $plugin_file ), $slug . '/' ) || $plugin_file === $slug ) {
					$name = ! empty( $data['Name'] ) ? wp_strip_all_tags( $data['Name'] ) : $slug;
					break;
				}
			}

			return array(
				'label'    => $name,
				'kind'     => 'plugin',
				'state'    => 'active',
				'detail'   => __( 'Registered callback resolves to an active plugin file.', 'assistkit-site-optimizer-toolkit' ),
				'priority' => 100,
			);
		}

		if ( $mu_dir && 0 === strpos( $file, $mu_dir ) ) {
			return array(
				'label'    => __( 'Must-use plugin', 'assistkit-site-optimizer-toolkit' ),
				'kind'     => 'mu-plugin',
				'state'    => 'active',
				'detail'   => __( 'Registered callback resolves to a must-use plugin file.', 'assistkit-site-optimizer-toolkit' ),
				'priority' => 105,
			);
		}

		if ( 0 === strpos( $file, $theme_root ) ) {
			$relative = ltrim( substr( $file, strlen( $theme_root ) ), '/' );
			$slug     = strtok( $relative, '/' );
			$theme    = wp_get_theme( $slug );
			$name     = $theme->exists() ? $theme->get( 'Name' ) : $slug;

			return array(
				'label'    => $name,
				'kind'     => 'theme',
				'state'    => 'active',
				'detail'   => __( 'Registered callback resolves to a theme file.', 'assistkit-site-optimizer-toolkit' ),
				'priority' => 90,
			);
		}

		if ( 0 === strpos( $file, wp_normalize_path( ABSPATH ) ) ) {
			return array(
				'label'    => __( 'WordPress core', 'assistkit-site-optimizer-toolkit' ),
				'kind'     => 'core',
				'state'    => 'active',
				'detail'   => __( 'Registered callback resolves to a WordPress core file.', 'assistkit-site-optimizer-toolkit' ),
				'priority' => 50,
			);
		}

		return array(
			'label'    => __( 'Custom code', 'assistkit-site-optimizer-toolkit' ),
			'kind'     => 'custom',
			'state'    => 'active',
			'detail'   => __( 'Registered callback resolves outside the standard WordPress core, plugin, and theme directories.', 'assistkit-site-optimizer-toolkit' ),
			'priority' => 40,
		);
	}

	/**
	 * Recognize exact WordPress core cron hook names.
	 *
	 * @param string $hook Hook name.
	 * @return array<string, string>|false
	 */
	private static function owner_from_core_hook( $hook ) {
		$core_hooks = array(
			'wp_version_check',
			'wp_update_plugins',
			'wp_update_themes',
			'wp_update_user_counts',
			'wp_scheduled_delete',
			'delete_expired_transients',
			'wp_scheduled_auto_draft_delete',
			'wp_site_health_scheduled_check',
			'wp_privacy_delete_old_export_files',
			'wp_https_detection',
			'wp_delete_temp_updater_backups',
			'recovery_mode_clean_expired_keys',
		);

		if ( in_array( $hook, $core_hooks, true ) ) {
			return array(
				'label'  => __( 'WordPress core', 'assistkit-site-optimizer-toolkit' ),
				'kind'   => 'core',
				'state'  => 'active',
				'detail' => __( 'Recognized WordPress core scheduled hook.', 'assistkit-site-optimizer-toolkit' ),
			);
		}

		return false;
	}

	/**
	 * Use distinctive hook prefixes only when no callback file can be mapped.
	 *
	 * @param string $hook Hook name.
	 * @return array<string, mixed>|false
	 */
	private static function owner_from_hook_signature( $hook ) {
		$legacy_database_hook = 'wpa' . '_database_optimization_event';

		if ( $legacy_database_hook === $hook ) {
			return array(
				'label'  => __( 'AssistKit – Site Optimizer Toolkit (legacy)', 'assistkit-site-optimizer-toolkit' ),
				'kind'   => 'assistkit',
				'state'  => 'legacy',
				'detail' => __( 'Recognized as the former AssistKit database optimization hook. AssistKit replaces this event with its current prefixed hook during migration.', 'assistkit-site-optimizer-toolkit' ),
			);
		}

		$core_owner = self::owner_from_core_hook( $hook );

		if ( $core_owner ) {
			return $core_owner;
		}

		// Exact hook knowledge is deliberately small and reserved for ownership
		// corrections or hooks that have been explicitly retired upstream. The
		// general cleanup decision still depends on callback history and whether
		// the owning plugin is installed.
		$known_hooks = array(
			'ds_database_collation_fix' => array(
				'label' => 'Database Collation Fix',
				'slugs' => array( 'database-collation-fix' ),
			),
			'seopress_xml_sitemaps_ping_cron' => array(
				'label'            => 'SEOPress',
				'slugs'            => array( 'wp-seopress', 'wp-seopress-pro' ),
				'cleanup_evidence' => 'retired',
			),
		);

		if ( isset( $known_hooks[ $hook ] ) ) {
			$known = $known_hooks[ $hook ];
			$state = self::plugin_state( $known['slugs'] );
			$detail = __( 'Recognized exact plugin hook; WordPress does not store a formal owner with cron events.', 'assistkit-site-optimizer-toolkit' );

			if ( 'retired' === ( $known['cleanup_evidence'] ?? '' ) ) {
				$detail .= ' ' . __( 'This exact hook is in AssistKit\'s conservative retired-hook registry.', 'assistkit-site-optimizer-toolkit' );
			} elseif ( 'inactive' === $state ) {
				$detail .= ' ' . __( 'A matching plugin is installed but inactive.', 'assistkit-site-optimizer-toolkit' );
			} elseif ( 'absent' === $state ) {
				$detail .= ' ' . __( 'A matching plugin is not currently installed.', 'assistkit-site-optimizer-toolkit' );
			}

			return array(
				'label'            => $known['label'],
				'kind'             => 'plugin',
				'state'            => $state,
				'detail'           => $detail,
				'cleanup_evidence' => $known['cleanup_evidence'] ?? '',
			);
		}

		// Freemius creates one data-sync hook per plugin using the plugin slug.
		// Resolve that slug against the installed plugin catalog instead of
		// maintaining a product-by-product signature list.
		if ( preg_match( '/^fs_data_sync_([a-z0-9_-]+)$/', $hook, $matches ) ) {
			$slug     = sanitize_key( $matches[1] );
			$identity = self::plugin_identity( array( $slug ), $slug );

			return array(
				'label'  => sprintf( 'Freemius / %s', $identity['label'] ),
				'kind'   => 'plugin',
				'state'  => $identity['state'],
				'detail' => __( 'Recognized as a Freemius data-sync hook. The hook suffix was matched to the installed plugin catalog when possible.', 'assistkit-site-optimizer-toolkit' ),
			);
		}

		$signatures = array(
			array( 'prefix' => 'assistkit_sot_', 'label' => 'AssistKit – Site Optimizer Toolkit', 'slugs' => array(), 'kind' => 'assistkit' ),
			array( 'prefix' => 'action_scheduler_', 'label' => 'Action Scheduler', 'slugs' => array(), 'kind' => 'framework' ),
			array( 'prefix' => 'woocommerce_', 'label' => 'WooCommerce', 'slugs' => array( 'woocommerce' ) ),
			array( 'prefix' => 'wc_', 'label' => 'WooCommerce', 'slugs' => array( 'woocommerce' ) ),
			array( 'prefix' => 'elementor_', 'label' => 'Elementor', 'slugs' => array( 'elementor', 'elementor-pro' ) ),
			array( 'prefix' => 'wpforms_', 'label' => 'WPForms', 'slugs' => array( 'wpforms-lite', 'wpforms' ) ),
			array( 'prefix' => 'wpcf7_', 'label' => 'Contact Form 7', 'slugs' => array( 'contact-form-7' ) ),
			array( 'prefix' => 'frm_', 'label' => 'Formidable Forms', 'slugs' => array( 'formidable', 'formidable-pro' ) ),
			array( 'prefix' => 'gravityforms_', 'label' => 'Gravity Forms', 'slugs' => array( 'gravityforms' ) ),
			array( 'prefix' => 'tribe_', 'label' => 'The Events Calendar family', 'slugs' => array( 'the-events-calendar', 'event-tickets' ) ),
			array( 'prefix' => 'tec_', 'label' => 'The Events Calendar family', 'slugs' => array( 'the-events-calendar', 'event-tickets' ) ),
			array( 'prefix' => 'edd_', 'label' => 'Easy Digital Downloads', 'slugs' => array( 'easy-digital-downloads' ) ),
			array( 'prefix' => 'rank_math_', 'label' => 'Rank Math', 'slugs' => array( 'seo-by-rank-math', 'seo-by-rank-math-pro' ) ),
			array( 'prefix' => 'wpseo_', 'label' => 'Yoast SEO', 'slugs' => array( 'wordpress-seo', 'wordpress-seo-premium' ) ),
			array( 'prefix' => 'aioseo_', 'label' => 'All in One SEO', 'slugs' => array( 'all-in-one-seo-pack', 'all-in-one-seo-pack-pro' ) ),
			array( 'prefix' => 'seopress_', 'label' => 'SEOPress', 'slugs' => array( 'wp-seopress', 'wp-seopress-pro' ) ),
			array( 'prefix' => 'litespeed_', 'label' => 'LiteSpeed Cache', 'slugs' => array( 'litespeed-cache' ) ),
			array( 'prefix' => 'wordfence_', 'label' => 'Wordfence', 'slugs' => array( 'wordfence' ) ),
			array( 'prefix' => 'rsssl_', 'label' => 'Really Simple Security', 'slugs' => array( 'really-simple-ssl', 'really-simple-ssl-pro' ) ),
			array( 'prefix' => 'ai1wm_', 'label' => 'All-in-One WP Migration', 'slugs' => array( 'all-in-one-wp-migration', 'all-in-one-wp-migration-unlimited-extension' ) ),
			array( 'prefix' => 'googlesitekit_', 'label' => 'Google Site Kit', 'slugs' => array( 'google-site-kit' ) ),
			array( 'prefix' => 'wp_rocket_', 'label' => 'WP Rocket', 'slugs' => array( 'wp-rocket' ) ),
			array( 'prefix' => 'updraft_', 'label' => 'UpdraftPlus', 'slugs' => array( 'updraftplus' ) ),
			array( 'prefix' => 'updraftplus_', 'label' => 'UpdraftPlus', 'slugs' => array( 'updraftplus' ) ),
			array( 'prefix' => 'flamingo_', 'label' => 'Flamingo', 'slugs' => array( 'flamingo' ) ),
			array( 'prefix' => 'jetpack_', 'label' => 'Jetpack', 'slugs' => array( 'jetpack' ) ),
		);

		foreach ( $signatures as $signature ) {
			if ( 0 !== strpos( $hook, $signature['prefix'] ) ) {
				continue;
			}

			$kind  = isset( $signature['kind'] ) ? $signature['kind'] : 'plugin';
			$state = 'active';

			if ( 'plugin' === $kind ) {
				$state = self::plugin_state( $signature['slugs'] );
			} elseif ( 'framework' === $kind ) {
				$state = class_exists( 'ActionScheduler' ) ? 'active' : 'unknown';
			}

			$detail = sprintf(
				/* translators: %s: recognized hook prefix. */
				__( 'Likely owner inferred from the distinctive hook prefix %s; WordPress does not store a formal owner with cron events.', 'assistkit-site-optimizer-toolkit' ),
				$signature['prefix']
			);

			if ( 'inactive' === $state ) {
				$detail .= ' ' . __( 'A matching plugin is installed but inactive.', 'assistkit-site-optimizer-toolkit' );
			} elseif ( 'absent' === $state ) {
				$detail .= ' ' . __( 'A matching plugin is not currently installed.', 'assistkit-site-optimizer-toolkit' );
			}

			return array(
				'label'  => $signature['label'],
				'kind'   => $kind,
				'state'  => $state,
				'detail' => $detail,
			);
		}

		return false;
	}

	/**
	 * Return an installed plugin's display name and activation state.
	 *
	 * @param string[] $slugs          Candidate plugin directory or file slugs.
	 * @param string   $fallback_label Label used when no plugin is installed.
	 * @return array{label:string,state:string}
	 */
	private static function plugin_identity( $slugs, $fallback_label ) {
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$tail_matches = array();

		foreach ( get_plugins() as $plugin_file => $data ) {
			$slug        = false !== strpos( $plugin_file, '/' ) ? dirname( $plugin_file ) : basename( $plugin_file, '.php' );
			$file_slug   = basename( $plugin_file, '.php' );
			$text_domain = ! empty( $data['TextDomain'] ) ? sanitize_key( $data['TextDomain'] ) : '';
			$name_slug   = ! empty( $data['Name'] ) ? sanitize_title( wp_strip_all_tags( $data['Name'] ) ) : '';
			$identifiers = array_filter( array( sanitize_key( $slug ), sanitize_key( $file_slug ), $text_domain, $name_slug ) );
			$matched     = false;
			$tail_match  = false;

			foreach ( $slugs as $candidate ) {
				$candidate = sanitize_key( $candidate );

				foreach ( $identifiers as $identifier ) {
					if ( $identifier === $candidate || 0 === strpos( $identifier, $candidate . '-' ) || 0 === strpos( $candidate, $identifier . '-' ) ) {
						$matched = true;
						break 2;
					}

					if ( self::plugin_slug_tail_matches( $candidate, $identifier ) ) {
						$tail_match = true;
					}
				}
			}

			$active   = is_plugin_active( $plugin_file ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $plugin_file ) );
			$identity = array(
				'label' => ! empty( $data['Name'] ) ? wp_strip_all_tags( $data['Name'] ) : $fallback_label,
				'state' => $active ? 'active' : 'inactive',
			);

			if ( $matched ) {
				return $identity;
			}

			if ( ! $tail_match ) {
				continue;
			}

			$tail_matches[] = $identity;
		}

		$active_tail_matches = array_values(
			array_filter(
				$tail_matches,
				static function ( $identity ) {
					return 'active' === ( $identity['state'] ?? '' );
				}
			)
		);

		// A unique shared product-name suffix lets Freemius's retained product
		// slug survive a plugin folder or branding-prefix change. Ambiguous suffix
		// matches are deliberately ignored.
		if ( 1 === count( $active_tail_matches ) ) {
			return $active_tail_matches[0];
		}

		if ( ! $active_tail_matches && 1 === count( $tail_matches ) ) {
			return $tail_matches[0];
		}

		if ( $tail_matches ) {
			return array(
				'label' => $fallback_label,
				'state' => 'unknown',
			);
		}

		return array(
			'label' => $fallback_label,
			'state' => 'absent',
		);
	}

	/**
	 * Match a retained product slug to a renamed plugin by a distinctive shared
	 * trailing name. This is used only after exact directory, file, and text
	 * domain matching fails, and the caller accepts only a unique match.
	 *
	 * @param string $candidate Product slug.
	 * @param string $identifier Installed plugin identifier.
	 * @return bool
	 */
	private static function plugin_slug_tail_matches( $candidate, $identifier ) {
		$candidate_parts  = array_values( array_filter( explode( '-', sanitize_title( $candidate ) ) ) );
		$identifier_parts = array_values( array_filter( explode( '-', sanitize_title( $identifier ) ) ) );
		$variant_suffixes = array( 'free', 'lite', 'premium', 'pro' );

		while ( $candidate_parts && in_array( end( $candidate_parts ), $variant_suffixes, true ) ) {
			array_pop( $candidate_parts );
		}

		while ( $identifier_parts && in_array( end( $identifier_parts ), $variant_suffixes, true ) ) {
			array_pop( $identifier_parts );
		}

		$minimum = min( count( $candidate_parts ), count( $identifier_parts ) );

		if ( $minimum < 3 ) {
			return false;
		}

		$shared = 0;

		while ( $shared < $minimum && $candidate_parts[ count( $candidate_parts ) - 1 - $shared ] === $identifier_parts[ count( $identifier_parts ) - 1 - $shared ] ) {
			$shared++;
		}

		return $shared >= 3 && $shared >= $minimum - 1;
	}

	/**
	 * Return active, inactive, or absent for matching plugin slugs.
	 *
	 * @param string[] $slugs Plugin slugs.
	 * @return string
	 */
	private static function plugin_state( $slugs ) {
		if ( ! function_exists( 'get_plugins' ) || ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$installed = false;

		foreach ( get_plugins() as $plugin_file => $data ) {
			$slug = false !== strpos( $plugin_file, '/' ) ? dirname( $plugin_file ) : basename( $plugin_file, '.php' );

			if ( ! in_array( $slug, $slugs, true ) ) {
				continue;
			}

			$installed = true;

			if ( is_plugin_active( $plugin_file ) || ( function_exists( 'is_plugin_active_for_network' ) && is_plugin_active_for_network( $plugin_file ) ) ) {
				return 'active';
			}
		}

		return $installed ? 'inactive' : 'absent';
	}

	/**
	 * Remove selected WP-Cron events and retain a bounded undo record.
	 *
	 * @param array<int, array<string, mixed>> $events Events.
	 * @param string                           $reason Undo reason.
	 * @return int
	 */
	private static function remove_wp_cron_events( $events, $reason ) {
		$removed = array();

		foreach ( array_slice( (array) $events, 0, self::MAX_ACTION_TARGETS ) as $event ) {
			if ( empty( $event['timestamp'] ) || empty( $event['hook'] ) ) {
				continue;
			}

			$args   = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
			$result = wp_unschedule_event( absint( $event['timestamp'] ), (string) $event['hook'], $args, true );

			if ( true === $result ) {
				$removed[] = $event;
			}
		}

		if ( $removed ) {
			$history   = self::get_undo_history();
			$history[] = array(
				'created_at' => time(),
				'reason'     => sanitize_text_field( $reason ),
				'events'     => $removed,
			);
			$history = array_slice( $history, -5 );
			update_option( self::UNDO_OPTION, $history, false );
		}

		return count( $removed );
	}

	/**
	 * Delete failed Action Scheduler rows and their logs.
	 *
	 * @param int[] $ids Action IDs.
	 * @return int
	 */
	private static function delete_failed_actions( $ids ) {
		global $wpdb;

		$ids = array_slice( array_values( array_filter( array_map( 'absint', (array) $ids ) ) ), 0, self::MAX_ACTION_TARGETS );

		if ( ! $ids ) {
			return 0;
		}

		$actions      = $wpdb->prefix . 'actionscheduler_actions';
		$logs         = $wpdb->prefix . 'actionscheduler_logs';
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Explicit bounded maintenance action against Action Scheduler tables.
		$wpdb->query( $wpdb->prepare( "DELETE FROM `{$logs}` WHERE action_id IN ({$placeholders})", $ids ) );
		$deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM `{$actions}` WHERE status = 'failed' AND action_id IN ({$placeholders})", $ids ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return max( 0, (int) $deleted );
	}

	/**
	 * Cancel selected Action Scheduler rows through its store when available.
	 *
	 * @param int[] $ids Action IDs.
	 * @return int
	 */
	private static function cancel_actions( $ids ) {
		global $wpdb;

		$ids      = array_slice( array_values( array_filter( array_map( 'absint', (array) $ids ) ) ), 0, self::MAX_ACTION_TARGETS );
		$canceled = 0;
		$store    = null;

		if ( class_exists( 'ActionScheduler' ) && is_callable( array( 'ActionScheduler', 'store' ) ) ) {
			try {
				$store = ActionScheduler::store();
			} catch ( Throwable $throwable ) {
				$store = null;
			}
		}

		foreach ( $ids as $id ) {
			if ( $store && is_callable( array( $store, 'cancel_action' ) ) ) {
				try {
					$store->cancel_action( $id );
					$canceled++;
					continue;
				} catch ( Throwable $throwable ) {
					// Fall back to a guarded status update below.
				}
			}

			$table = $wpdb->prefix . 'actionscheduler_actions';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Explicit bounded maintenance action.
			$updated = $wpdb->query(
				$wpdb->prepare(
					"UPDATE `{$table}` SET status = 'canceled' WHERE action_id = %d AND status IN ('pending', 'in-progress')",
					$id
				)
			);

			if ( $updated ) {
				$canceled++;
			}
		}

		return $canceled;
	}

	/**
	 * Restore the most recent removed WP-Cron event group.
	 *
	 * @return int|WP_Error
	 */
	private static function undo_last_wp_cron_change() {
		$history = self::get_undo_history();

		if ( ! $history ) {
			return new WP_Error( 'assistkit_sot_task_undo_empty', __( 'No recent WP-Cron removal is available to restore.', 'assistkit-site-optimizer-toolkit' ) );
		}

		$entry    = array_pop( $history );
		$restored = 0;
		$failed   = array();
		$schedules = wp_get_schedules();

		foreach ( (array) $entry['events'] as $event ) {
			if ( empty( $event['hook'] ) ) {
				continue;
			}

			$timestamp = max( time() + MINUTE_IN_SECONDS, absint( $event['timestamp'] ?? 0 ) );
			$hook      = (string) $event['hook'];
			$args      = isset( $event['args'] ) && is_array( $event['args'] ) ? $event['args'] : array();
			$schedule  = isset( $event['schedule'] ) ? sanitize_key( $event['schedule'] ) : '';

			if ( $schedule ) {
				if ( ! isset( $schedules[ $schedule ] ) ) {
					$failed[] = $event;
					continue;
				}

				$result = wp_schedule_event( $timestamp, $schedule, $hook, $args, true );
			} else {
				$result = wp_schedule_single_event( $timestamp, $hook, $args, true );
			}

			if ( true === $result ) {
				$restored++;
			} else {
				$failed[] = $event;
			}
		}

		if ( $failed ) {
			$entry['events'] = $failed;
			$history[]       = $entry;
		}

		update_option( self::UNDO_OPTION, $history, false );

		if ( ! $restored ) {
			return new WP_Error( 'assistkit_sot_task_restore_failed', __( 'The removed WP-Cron events could not be restored. Their undo record remains available so you can try again after the owning schedule is registered.', 'assistkit-site-optimizer-toolkit' ) );
		}

		return $restored;
	}

	/**
	 * Return recent undo records only.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_undo_history() {
		$history = get_option( self::UNDO_OPTION, array() );
		$history = is_array( $history ) ? $history : array();
		$cutoff  = time() - self::OBSERVATION_RETENTION;

		return array_values(
			array_filter(
				$history,
				static function ( $entry ) use ( $cutoff ) {
					return is_array( $entry ) && ! empty( $entry['created_at'] ) && absint( $entry['created_at'] ) >= $cutoff && ! empty( $entry['events'] );
				}
			)
		);
	}

	/**
	 * Whether a recent WP-Cron removal can be restored.
	 *
	 * @return bool
	 */
	private static function has_undo() {
		return ! empty( self::get_undo_history() );
	}

	/**
	 * Read the latest Action Scheduler log message.
	 *
	 * @param string $logs_table Logs table.
	 * @param int    $action_id Action ID.
	 * @return string
	 */
	private static function latest_action_log( $logs_table, $action_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Read-only bounded diagnostic query.
		$message = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT message FROM `{$logs_table}` WHERE action_id = %d ORDER BY log_id DESC LIMIT 1",
				$action_id
			)
		);

		return $message ? wp_html_excerpt( wp_strip_all_tags( $message ), 180, '…' ) : '';
	}

	/**
	 * Return a group display name for an action row.
	 */
	private static function action_group_name( $row, $groups ) {
		$group_id = absint( $row['group_id'] ?? 0 );
		return isset( $groups[ $group_id ] ) && '' !== $groups[ $group_id ] ? $groups[ $group_id ] : __( 'Default / unnamed', 'assistkit-site-optimizer-toolkit' );
	}

	/**
	 * Decode Action Scheduler JSON arguments without instantiating objects.
	 */
	private static function decode_action_arguments( $arguments ) {
		$decoded = json_decode( (string) $arguments, true );
		return JSON_ERROR_NONE === json_last_error() && is_array( $decoded ) ? $decoded : (string) $arguments;
	}

	/**
	 * Format arguments for the collapsed technical detail.
	 */
	private static function format_arguments( $arguments ) {
		if ( array() === $arguments || '' === $arguments || null === $arguments ) {
			return __( 'None', 'assistkit-site-optimizer-toolkit' );
		}

		$encoded = is_string( $arguments ) ? $arguments : wp_json_encode( $arguments );
		return wp_html_excerpt( (string) $encoded, 320, '…' );
	}

	/**
	 * Format a recurrence label.
	 */
	private static function format_recurrence( $schedule, $interval ) {
		$schedules = wp_get_schedules();

		if ( isset( $schedules[ $schedule ]['display'] ) ) {
			return wp_strip_all_tags( $schedules[ $schedule ]['display'] );
		}

		return $interval
			? sprintf( __( 'Every %s', 'assistkit-site-optimizer-toolkit' ), human_time_diff( 0, $interval ) )
			: __( 'One-time', 'assistkit-site-optimizer-toolkit' );
	}

	/**
	 * Format a local timestamp.
	 */
	private static function format_timestamp( $timestamp ) {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), absint( $timestamp ) );
	}

	/**
	 * Format a GMT database date in the site's timezone.
	 */
	private static function format_gmt_date( $value ) {
		$timestamp = $value ? strtotime( $value . ' UTC' ) : 0;
		return $timestamp ? self::format_timestamp( $timestamp ) : __( 'Not recorded', 'assistkit-site-optimizer-toolkit' );
	}

	/**
	 * Stable fingerprint for event identity comparisons.
	 */
	private static function fingerprint( $value ) {
		return hash( 'sha256', maybe_serialize( $value ) );
	}

	/**
	 * Check a database table name safely.
	 */
	private static function database_table_exists( $table ) {
		global $wpdb;

		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only table capability check.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * Check whether an optional database column exists.
	 */
	private static function database_column_exists( $table, $column ) {
		global $wpdb;

		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $column ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Read-only schema capability check.
		return $column === $wpdb->get_var(
			$wpdb->prepare(
				"SHOW COLUMNS FROM `{$table}` LIKE %s",
				$column
			)
		);
	}

	/**
	 * Clear diagnostics after a scheduling change.
	 */
	private static function clear_diagnostic_cache() {
		if ( class_exists( 'AssistKit_SOT_Diagnostics' ) ) {
			AssistKit_SOT_Diagnostics::clear_cache();
		}
	}
}
