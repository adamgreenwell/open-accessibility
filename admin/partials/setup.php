<?php
/** Single-page setup. Uses native controls so it works without JavaScript. */
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Open Accessibility quick setup', 'open-accessibility' ); ?></h1>
	<p><?php esc_html_e( 'Keep the defaults or choose your tools below. You can return here from Accessibility at any time.', 'open-accessibility' ); ?></p>
	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=open-accessibility-settings' ) ); ?>"><?php esc_html_e( 'Skip setup without saving', 'open-accessibility' ); ?></a></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="open_accessibility_setup">
		<?php wp_nonce_field( 'open_accessibility_setup' ); ?>
		<h2><label for="open_accessibility_mode"><?php esc_html_e( '1. Choose your tools', 'open-accessibility' ); ?></label></h2>
		<?php Open_Accessibility_Utils::mode_field(); ?>

		<h2><?php esc_html_e( '2. Choose content for the report', 'open-accessibility' ); ?></h2>
		<?php Open_Accessibility_Admin::scope_field(); ?>

		<h2><?php esc_html_e( '3. Start a scan (optional)', 'open-accessibility' ); ?></h2>
		<label><input type="checkbox" name="oa_first_scan" value="1">
			<?php esc_html_e( 'Scan selected content when I save and open the report.', 'open-accessibility' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Widget only saves your content choices for later and skips the scan.', 'open-accessibility' ); ?></p>
		<?php submit_button( __( 'Save setup', 'open-accessibility' ) ); ?>
	</form>
</div>
