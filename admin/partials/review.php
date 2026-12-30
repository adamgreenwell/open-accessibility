<?php
defined( 'ABSPATH' ) || exit;
if ( ! Open_Accessibility_Review::allowed( $review_id ) ) {
	wp_die( esc_html__( 'You cannot review this post.', 'open-accessibility' ), '', array( 'response' => 403 ) );
}
$labels = Open_Accessibility_Review::labels();
$labels['stale'] = __( 'Needs another review', 'open-accessibility' );
?>
<div class="wrap">
	<h1><?php echo esc_html( get_the_title( $review_id ) ); ?></h1>
	<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=open-accessibility-report' ) ); ?>"><?php esc_html_e( 'Back to report', 'open-accessibility' ); ?></a></p>
	<p><?php esc_html_e( 'Reviews never remove findings. Verify fixes only after a fresh scan no longer finds the issue. Check the context again after editing content.', 'open-accessibility' ); ?></p>
	<?php if ( ! Open_Accessibility_Scanner::get_result( $review_id ) ) : ?>
		<p><?php esc_html_e( 'Run the site scan again before recording a decision.', 'open-accessibility' ); ?></p>
	<?php endif; ?>
	<?php foreach ( Open_Accessibility_Review::entries( $review_id ) as $key => $entry ) :
		$item = Open_Accessibility_Report::describe_findings( array( $entry['finding'] ) )[0];
		$choices = Open_Accessibility_Review::labels();
		if ( $entry['present'] ) {
			unset( $choices['verified'] );
		} else {
			unset( $choices['exception'], $choices['reviewed'] );
		}
		?>
	<section class="card">
		<h2><?php echo esc_html( $item['message'] ); ?></h2>
		<p><?php echo esc_html( $item['block'] . ' · ' . substr( $key, 0, 8 ) ); ?></p>
		<p><strong><?php echo esc_html( $labels[ $entry['state'] ] ); ?></strong> · <?php echo esc_html( Open_Accessibility_Review::name( $entry['owner'] ) ); ?></p>
		<?php if ( $entry['log'] ) : ?>
		<details><summary><?php esc_html_e( 'Review history', 'open-accessibility' ); ?></summary><ol>
			<?php foreach ( $entry['log'] as $event ) : ?>
				<li><?php echo esc_html( get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $event['time'] ) ) . ' · ' . Open_Accessibility_Review::name( $event['actor'] ) . ' · ' . $labels[ $event['state'] ] . ' · ' . Open_Accessibility_Review::name( $event['owner'] ) ); ?><br><?php echo esc_html( $event['note'] ); ?></li>
			<?php endforeach; ?>
		</ol></details>
		<?php endif; ?>
		<?php if ( $entry['fresh'] ) : ?>
		<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
			<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( Open_Accessibility_Review::ACTION . '_' . $review_id ) ); ?>">
			<input type="hidden" name="action" value="open_accessibility_review">
			<input type="hidden" name="post_id" value="<?php echo (int) $review_id; ?>">
			<input type="hidden" name="hash" value="<?php echo esc_attr( $entry['hash'] ); ?>">
			<input type="hidden" name="revision" value="<?php echo count( $entry['log'] ); ?>">
			<input type="hidden" name="finding" value="<?php echo esc_attr( $key ); ?>">
			<p><label><?php esc_html_e( 'Owner username (optional)', 'open-accessibility' ); ?><br>
			<input type="text" name="owner" value="<?php echo $entry['owner'] ? esc_attr( Open_Accessibility_Review::name( $entry['owner'] ) ) : ''; ?>"></label></p>
			<p><label><?php esc_html_e( 'Decision', 'open-accessibility' ); ?>
			<select name="decision">
				<?php foreach ( $choices as $value => $label ) : ?>
					<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $entry['state'], $value ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select></label></p>
			<p><label><?php esc_html_e( 'Note (required for decisions)', 'open-accessibility' ); ?><br><textarea class="large-text" name="note" rows="3"></textarea></label></p>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Save review', 'open-accessibility' ); ?></button>
		</form>
		<?php endif; ?>
	</section>
	<?php endforeach; ?>
</div>
