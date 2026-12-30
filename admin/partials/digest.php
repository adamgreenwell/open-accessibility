<?php
defined( 'ABSPATH' ) || exit;
$recipients = get_option( Open_Accessibility_Digest::OPTION, array() );
?>
<details>
	<summary><?php esc_html_e( 'Email summaries', 'open-accessibility' ); ?></summary>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="open_accessibility_digest">
		<?php wp_nonce_field( Open_Accessibility_Digest::OPTION, 'oa_digest_nonce', false ); ?>
		<p><label><input type="checkbox" name="enabled" value="1" <?php checked( ! empty( $recipients ) ); ?>>
			<?php esc_html_e( 'Email site-wide counts when a completed scan finds new or resolved issues.', 'open-accessibility' ); ?>
		</label></p>
		<label for="oa-emails"><?php esc_html_e( 'Recipients (up to 20, one address per line)', 'open-accessibility' ); ?></label><br>
		<textarea id="oa-emails" name="recipients" class="regular-text" rows="4"><?php echo esc_textarea( implode( "\n", $recipients ) ); ?></textarea>
		<p><?php esc_html_e( 'The first scan sets the baseline. Each recipient gets a separate email without post details. Disabling summaries removes the addresses.', 'open-accessibility' ); ?></p>
		<?php submit_button( __( 'Save email preferences', 'open-accessibility' ), 'secondary', 'oa_save_digest', false ); ?>
	</form>
</details>
