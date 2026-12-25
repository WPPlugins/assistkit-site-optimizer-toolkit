<?php
/**
 * Growth tab, rendered only for an authenticated AJAX request.
 *
 * @var bool  $saved  Whether today's reading is available.
 * @var array $report Saved comparisons and chart totals.
 */

defined( 'ABSPATH' ) || exit;

return static function ( $saved, $report ) {
	$format_size = static function ( $bytes ) {
		return null === $bytes ? '—' : size_format( $bytes, 1 );
	};
	$delta = static function ( $bytes ) use ( $format_size ) {
		if ( null === $bytes ) {
			return '—';
		}
		if ( 0 === $bytes ) {
			return '0 B';
		}
		return ( $bytes > 0 ? '+' : '−' ) . $format_size( abs( $bytes ) );
	};
	?>
	<section class="assistkit-growth">
		<header class="assistkit-growth-heading">
			<div>
				<h2><?php esc_html_e( 'Database Growth Monitor', 'assistkit-site-optimizer-toolkit' ); ?></h2>
				<?php if ( $report ) : ?>
					<p>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: table count, 2: latest sample time. */
							__( '%1$s tables measured on %2$s. Refreshing replaces today’s reading.', 'assistkit-site-optimizer-toolkit' ),
							number_format_i18n( $report['latest']['count'] ),
							wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $report['latest']['time'] )
						)
					);
					?>
					</p>
				<?php endif; ?>
			</div>
			<button type="button" class="button button-secondary" data-assistkit-growth-refresh><?php esc_html_e( 'Refresh now', 'assistkit-site-optimizer-toolkit' ); ?></button>
		</header>
		<?php if ( ! $saved || ! $report ) : ?>
			<p class="assistkit-growth-note is-warning" role="alert"><?php esc_html_e( 'The latest measurement could not be saved. Check table metadata access and database permissions. Any readings shown are from the last successful scan.', 'assistkit-site-optimizer-toolkit' ); ?></p>
		<?php endif; ?>
		<?php if ( $report ) : ?>
			<?php
			$history = $report['history'];
			$latest  = $report['latest'];
			$first   = reset( $history );
			$periods = array(
				'previous' => __( 'Since previous', 'assistkit-site-optimizer-toolkit' ),
				7          => __( '7 days', 'assistkit-site-optimizer-toolkit' ),
				30         => __( '30 days', 'assistkit-site-optimizer-toolkit' ),
			);
			$metrics = array(
				'total'    => __( 'Estimated database size', 'assistkit-site-optimizer-toolkit' ),
				'autoload' => __( 'Autoloaded options', 'assistkit-site-optimizer-toolkit' ),
			);
			?>
			<?php if ( $report['message'] && ! $report['stale'] ) : ?>
				<p class="assistkit-growth-note is-warning"><?php echo esc_html( $report['message'] ); ?></p>
			<?php elseif ( 1 === count( $history ) ) : ?>
				<p class="assistkit-growth-note"><?php esc_html_e( 'Baseline saved. The chart starts with the next daily reading. Weekly and monthly changes appear after 7 and 30 days.', 'assistkit-site-optimizer-toolkit' ); ?></p>
			<?php endif; ?>
			<div class="assistkit-growth-metrics">
				<?php foreach ( $metrics as $metric => $label ) : ?>
					<article class="assistkit-growth-metric is-<?php echo esc_attr( $metric ); ?>">
						<h3><?php echo esc_html( $label ); ?></h3>
						<strong><?php echo esc_html( $format_size( $latest[ $metric ] ) ); ?></strong>
						<?php
						$values = array_filter( array_column( $history, $metric ), 'is_numeric' );
						if ( count( $values ) > 1 ) :
							$low    = min( $values );
							$high   = max( $values );
							$span   = max( 1, $latest['time'] - $first['time'] );
							$points = array();
							$paths  = array();
							$line   = array();
							$last   = 0;
							foreach ( $history as $sample ) {
								if ( ! isset( $sample[ $metric ] ) || $sample['time'] - $last > DAY_IN_SECONDS * 1.6 ) {
									if ( $line ) {
										$paths[] = implode( ' ', $line );
									}
									$line = array();
								}
								if ( ! isset( $sample[ $metric ] ) ) {
									continue;
								}
								$last     = $sample['time'];
								$x        = round( 4 + 392 * ( $last - $first['time'] ) / $span, 2 );
								$y        = $high === $low ? 40 : round( 74 - 68 * ( $sample[ $metric ] - $low ) / ( $high - $low ), 2 );
								$line[]   = $x . ',' . $y;
								$points[] = array( $x, $y, wp_date( get_option( 'date_format' ), $last ) . ' · ' . $format_size( $sample[ $metric ] ) );
							}
							$paths[] = implode( ' ', $line );
							?>
							<div class="assistkit-growth-chart">
								<svg viewBox="0 0 400 80" preserveAspectRatio="none" aria-hidden="true" focusable="false">
									<path d="M0 6H400 M0 40H400 M0 74H400" fill="none" stroke="#dce5f2" stroke-dasharray="3 4"/>
									<?php foreach ( $paths as $path ) : ?>
										<polyline points="<?php echo esc_attr( $path ); ?>" fill="none" stroke="currentColor" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linejoin="round" />
									<?php endforeach; ?>
									<?php foreach ( $points as $point ) : ?>
										<circle cx="<?php echo esc_attr( $point[0] ); ?>" cy="<?php echo esc_attr( $point[1] ); ?>" r="2.5" fill="currentColor"><title><?php echo esc_html( $point[2] ); ?></title></circle>
									<?php endforeach; ?>
								</svg>
								<div><span><?php echo esc_html( wp_date( 'M j', $first['time'] ) ); ?></span><span><?php echo esc_html( $format_size( $low ) . ' – ' . $format_size( $high ) ); ?></span><span><?php echo esc_html( wp_date( 'M j', $latest['time'] ) ); ?></span></div>
							</div>
						<?php endif; ?>
						<dl>
							<?php foreach ( $periods as $key => $period ) : ?>
								<div><dt><?php echo esc_html( $period ); ?></dt><dd><?php echo esc_html( $delta( $report['deltas'][ $metric ][ $key ] ) ); ?></dd></div>
							<?php endforeach; ?>
						</dl>
					</article>
				<?php endforeach; ?>
			</div>
			<?php if ( ! isset( $latest['autoload'] ) ) : ?>
				<p class="assistkit-growth-note"><?php esc_html_e( 'The database did not return an autoload measurement. Other measurements are still available.', 'assistkit-site-optimizer-toolkit' ); ?></p>
			<?php endif; ?>
			<details class="assistkit-growth-history">
				<summary><?php esc_html_e( 'Daily readings and measurement details', 'assistkit-site-optimizer-toolkit' ); ?></summary>
				<p><?php esc_html_e( 'AssistKit keeps one reading per site day for 90 days using the daily scheduled task check. Each reading includes estimated space for data and indexes in WordPress-prefixed tables. Free space may stay allocated after cleanup. Autoload is measured separately and is already part of the database total.', 'assistkit-site-optimizer-toolkit' ); ?></p>
				<p><?php esc_html_e( 'A dash means there was no comparable reading for that date. Table and database reviews require growth of at least 50 MB and 25% in 7 days, or 200 MB and 50% in 30 days. Autoload growth of at least 256 KB in a week prompts review if the total reaches the Site Health threshold. Growth can reflect normal site activity.', 'assistkit-site-optimizer-toolkit' ); ?></p>
				<div class="assistkit-growth-scroll" tabindex="0" role="region" aria-label="<?php esc_attr_e( 'Daily readings', 'assistkit-site-optimizer-toolkit' ); ?>">
					<table class="widefat striped">
						<thead><tr><th scope="col"><?php esc_html_e( 'Date', 'assistkit-site-optimizer-toolkit' ); ?></th><th scope="col"><?php esc_html_e( 'Tables', 'assistkit-site-optimizer-toolkit' ); ?></th><th scope="col"><?php esc_html_e( 'Size', 'assistkit-site-optimizer-toolkit' ); ?></th><th scope="col"><?php esc_html_e( 'Autoload', 'assistkit-site-optimizer-toolkit' ); ?></th></tr></thead>
						<tbody>
						<?php foreach ( array_reverse( $history ) as $sample ) : ?>
							<tr><th scope="row"><?php echo esc_html( wp_date( get_option( 'date_format' ), $sample['time'] ) ); ?></th><td><?php echo esc_html( number_format_i18n( $sample['count'] ) ); ?></td><td><?php echo esc_html( $format_size( $sample['total'] ) ); ?></td><td><?php echo esc_html( $format_size( $sample['autoload'] ) ); ?></td></tr>
						<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			</details>
			<div class="assistkit-growth-tables">
				<h3><?php esc_html_e( 'Table growth', 'assistkit-site-optimizer-toolkit' ); ?></h3>
				<p><?php esc_html_e( 'Likely sources are based on table names. Shared tables may contain data from several plugins.', 'assistkit-site-optimizer-toolkit' ); ?>
				<?php if ( $report['baseline'] ) : ?>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: count of new tables, 2: baseline date. */
							_n( '%1$d table first seen since %2$s.', '%1$d tables first seen since %2$s.', $report['new'], 'assistkit-site-optimizer-toolkit' ),
							$report['new'],
							wp_date( get_option( 'date_format' ), $history[ $report['baseline'] ]['time'] )
						)
					);
					?>
				<?php endif; ?>
				</p>
				<div class="assistkit-growth-tools">
					<label><?php esc_html_e( 'Search', 'assistkit-site-optimizer-toolkit' ); ?><input type="search" data-assistkit-growth-search placeholder="<?php esc_attr_e( 'Table or source', 'assistkit-site-optimizer-toolkit' ); ?>"></label>
					<label><?php esc_html_e( 'Show', 'assistkit-site-optimizer-toolkit' ); ?>
						<select data-assistkit-growth-filter>
							<option value="all"><?php esc_html_e( 'All tables', 'assistkit-site-optimizer-toolkit' ); ?></option>
							<option value="new"><?php esc_html_e( 'New tables', 'assistkit-site-optimizer-toolkit' ); ?></option>
							<option value="review"><?php esc_html_e( 'Review suggested', 'assistkit-site-optimizer-toolkit' ); ?></option>
						</select>
					</label>
					<label><?php esc_html_e( 'Sort by', 'assistkit-site-optimizer-toolkit' ); ?>
						<select data-assistkit-growth-sort>
							<?php foreach ( array(
								'size'     => __( 'Largest first', 'assistkit-site-optimizer-toolkit' ),
								'previous' => __( 'Growth since previous', 'assistkit-site-optimizer-toolkit' ),
								7          => __( 'Growth in 7 days', 'assistkit-site-optimizer-toolkit' ),
								30         => __( 'Growth in 30 days', 'assistkit-site-optimizer-toolkit' ),
							) as $key => $label ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $report['sort'], $key ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
				</div>
				<div class="assistkit-growth-scroll" role="region" tabindex="0" aria-label="<?php esc_attr_e( 'Individual table sizes and changes', 'assistkit-site-optimizer-toolkit' ); ?>">
					<table class="widefat">
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'Table and likely source', 'assistkit-site-optimizer-toolkit' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Size', 'assistkit-site-optimizer-toolkit' ); ?></th>
							<?php foreach ( $periods as $period ) : ?><th scope="col"><?php echo esc_html( $period ); ?></th><?php endforeach; ?>
						</tr></thead>
						<tbody data-assistkit-growth-rows>
						<?php foreach ( $report['rows'] as $row ) : ?>
							<tr data-size="<?php echo esc_attr( $row['size'] ); ?>" data-previous="<?php echo esc_attr( $row['previous'] ?? '' ); ?>" data-7="<?php echo esc_attr( $row[7] ?? '' ); ?>" data-30="<?php echo esc_attr( $row[30] ?? '' ); ?>" <?php if ( $row['new'] ) : ?>data-new<?php endif; ?> <?php if ( $row['review'] ) : ?>data-review<?php endif; ?>>
								<th scope="row">
									<code><?php echo esc_html( $row['name'] ); ?></code>
									<?php if ( $row['new'] ) : ?><span class="assistkit-growth-tag"><?php esc_html_e( 'New', 'assistkit-site-optimizer-toolkit' ); ?></span><?php endif; ?>
									<?php if ( $row['review'] ) : ?><span class="assistkit-growth-tag is-review"><?php esc_html_e( 'Review', 'assistkit-site-optimizer-toolkit' ); ?></span><?php endif; ?>
									<small><?php echo esc_html( $row['owner'] ); ?></small>
								</th>
								<td data-label="<?php esc_attr_e( 'Size', 'assistkit-site-optimizer-toolkit' ); ?>"><?php echo esc_html( $format_size( $row['size'] ) ); ?></td>
								<?php foreach ( $periods as $key => $period ) : ?><td data-label="<?php echo esc_attr( $period ); ?>"><?php echo esc_html( $delta( $row[ $key ] ) ); ?></td><?php endforeach; ?>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<p data-assistkit-growth-empty hidden role="status"><?php esc_html_e( 'No tables match these filters.', 'assistkit-site-optimizer-toolkit' ); ?></p>
				</div>
			</div>
		<?php endif; ?>
	</section>
	<?php
};
