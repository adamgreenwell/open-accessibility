<?php
defined( 'ABSPATH' ) || exit;
$schedule = Open_Accessibility_Schedule::config();
$next_run = wp_next_scheduled( Open_Accessibility_Schedule::HOOK );
$last_run = Open_Accessibility_History::rows()[0]['time'] ?? 0;
?>
<p>
	<?php esc_html_e( 'Last completed scan', 'open-accessibility' ); ?>
	<strong><?php echo $last_run ? esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $last_run ) ) ) : esc_html__( 'None', 'open-accessibility' ); ?></strong>
	· <?php esc_html_e( 'Next scheduled scan', 'open-accessibility' ); ?>
	<strong><?php echo $next_run ? esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_run ) ) ) : esc_html__( 'None', 'open-accessibility' ); ?></strong>
</p>
<details>
	<summary><?php esc_html_e( 'Schedule scans', 'open-accessibility' ); ?></summary>
	<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
		<input type="hidden" name="action" value="open_accessibility_schedule">
		<?php wp_nonce_field( Open_Accessibility_Schedule::OPTION, 'oa_schedule_nonce', false ); ?>
		<label><?php esc_html_e( 'Frequency', 'open-accessibility' ); ?>
			<select name="frequency">
			<?php foreach ( array( 'off' => __( 'Off', 'open-accessibility' ), 'weekly' => __( 'Every Monday', 'open-accessibility' ), 'monthly' => __( 'First day of each month', 'open-accessibility' ) ) as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $schedule['frequency'], $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
			</select>
		</label>
		<label><?php esc_html_e( 'Hour in site time (0–23)', 'open-accessibility' ); ?>
			<input name="hour" type="number" min="0" max="23" required value="<?php echo (int) $schedule['hour']; ?>">
		</label>
		<p><?php esc_html_e( 'WP-Cron starts the scan on the first available visit after the scheduled time.', 'open-accessibility' ); ?></p>
		<?php submit_button( __( 'Save schedule', 'open-accessibility' ), 'secondary', 'oa_save_schedule', false ); ?>
	</form>
</details>
