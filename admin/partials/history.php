<?php
defined( 'ABSPATH' ) || exit;
$history = Open_Accessibility_History::rows();
if ( ! $history ) {
	return;
}
?>
<details class="oa-report__history">
	<summary><?php esc_html_e( 'Completed scan history', 'open-accessibility' ); ?></summary>
	<p><?php esc_html_e( 'Site totals include all scanned content. Changes compare the same posts across consecutive scans by rule, block path and occurrence. Recurring means present in both scans. Newly covered or removed posts are counted separately.', 'open-accessibility' ); ?></p>
	<div style="overflow-x:auto" tabindex="0">
	<table class="widefat striped">
		<caption><?php esc_html_e( 'Latest completed scans in site time', 'open-accessibility' ); ?></caption>
		<thead><tr>
		<?php foreach ( array( __( 'Finished', 'open-accessibility' ), __( 'Coverage', 'open-accessibility' ), __( 'Findings', 'open-accessibility' ), __( 'New', 'open-accessibility' ), __( 'Resolved', 'open-accessibility' ), __( 'Recurring', 'open-accessibility' ) ) as $heading ) : ?>
			<th scope="col"><?php echo esc_html( $heading ); ?></th>
		<?php endforeach; ?>
		</tr></thead>
		<tbody>
		<?php foreach ( $history as $entry ) : ?>
			<tr><th scope="row"><?php echo esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $entry['time'] ) ) ); ?></th>
			<td><?php echo esc_html( implode( ', ', $entry['types'] ) ); ?><br>
			<?php
			printf( esc_html__( '%d posts', 'open-accessibility' ), (int) $entry['posts'] );
			if ( $entry['baseline'] ) {
				echo ' · ' . esc_html__( 'Baseline', 'open-accessibility' );
			} elseif ( $entry['changed'] || $entry['added'] || $entry['removed'] ) {
				printf( esc_html__( ' · Coverage changed (+%1$d / −%2$d posts)', 'open-accessibility' ), (int) $entry['added'], (int) $entry['removed'] );
			}
			?>
			</td><td><?php echo (int) $entry['total']; ?></td>
			<?php foreach ( array( 'new', 'resolved', 'recurring' ) as $metric ) : ?>
				<td><?php echo $entry['baseline'] ? '—' : (int) $entry[ $metric ]; ?></td>
			<?php endforeach; ?></tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	</div>
</details>
