<?php
/** Opt-in, per-recipient change summaries. No post-level data leaves the site. */
class Open_Accessibility_Digest {
	const OPTION = 'open_accessibility_recipients';
	const STATE = 'open_accessibility_digest_delivery';
	const RETRY = 'open_accessibility_retry_digest';

	public static function init() {
		add_action( 'admin_post_open_accessibility_digest', array( __CLASS__, 'save' ) );
		add_action( 'open_accessibility_scan_completed', array( __CLASS__, 'deliver' ) );
		add_action( self::RETRY, array( __CLASS__, 'retry' ) );
	}

	public static function validate( $text ) {
		if ( ! is_string( $text ) ) {
			return false;
		}
		$list = preg_split( '/[,\r\n]+/', $text, -1, PREG_SPLIT_NO_EMPTY );
		$unique = array();
		foreach ( $list as $email ) {
			$email = trim( $email );
			if ( '' === $email ) {
				continue;
			}
			if ( ! is_email( $email ) ) {
				return false;
			}
			$key = strtolower( $email );
			$unique[ $key ] = $unique[ $key ] ?? $email;
		}
		return $unique && count( $unique ) <= 20 ? array_values( $unique ) : false;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! Open_Accessibility_Utils::audits_enabled() ) {
			wp_die( esc_html__( 'You cannot change notifications.', 'open-accessibility' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::OPTION, 'oa_digest_nonce' );
		$list = empty( $_POST['enabled'] ) ? array() : self::validate( wp_unslash( $_POST['recipients'] ?? '' ) );
		if ( false === $list ) {
			wp_die( esc_html__( 'Enter between 1 and 20 valid email addresses.', 'open-accessibility' ), '', array( 'back_link' => true ) );
		}
		update_option( self::OPTION, $list, false );
		if ( ! $list ) {
			wp_clear_scheduled_hook( self::RETRY );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=open-accessibility-report' ) );
		exit;
	}

	public static function retry() {
		Open_Accessibility_Schedule::locked( static function () {
			foreach ( Open_Accessibility_History::rows() as $row ) {
				self::deliver( $row, true );
			}
		} );
	}

	public static function deliver( $row, $retry = false ) {
		$list = get_option( self::OPTION, array() );
		if ( ! $list || ! Open_Accessibility_Utils::audits_enabled() || $row['baseline'] || ! ( $row['new'] || $row['resolved'] ) ) {
			return;
		}
		$state = get_option( self::STATE, array() );
		$run = $row['run'];
		if ( $retry !== isset( $state[ $run ] ) ) {
			return;
		}
		// Only retry addresses that failed on the first attempt. A settings
		// change must never send a previous report to a new recipient.
		$pending = $state[ $run ] ?? array();
		$state[ $run ] = array();
		$message = sprintf(
			/* translators: 1: new findings, 2: resolved findings, 3: recurring findings. */
			__( 'Accessibility scan complete. New %1$d, resolved %2$d, recurring %3$d.', 'open-accessibility' ),
			$row['new'], $row['resolved'], $row['recurring']
		);
		if ( $row['changed'] || $row['added'] || $row['removed'] ) {
			$message .= "\n" . __( 'Coverage changed. Counts compare only posts present in both scans.', 'open-accessibility' );
		}
		$message .= "\n\n" . __( 'Sign in to view the report', 'open-accessibility' ) . "\n" . admin_url( 'admin.php?page=open-accessibility-report' );
		foreach ( $list as $email ) {
			$key = hash( 'sha256', strtolower( $email ) );
			if ( ! is_email( $email ) || ( $retry && empty( $pending[ $key ] ) ) ) {
				continue;
			}
			$sent = wp_mail( $email, __( 'Accessibility scan changes', 'open-accessibility' ), $message );
			if ( ! $sent && ! $retry ) {
				$state[ $run ][ $key ] = true;
			}
		}
		update_option( self::STATE, array_slice( $state, -Open_Accessibility_History::LIMIT, null, true ), false );
		if ( $state[ $run ] && ! wp_next_scheduled( self::RETRY ) ) {
			wp_schedule_single_event( time() + 300, self::RETRY );
		}
	}
}
