<?php
/** Use calendar dates, not fixed-second intervals, across DST and short months. */
class Open_Accessibility_Schedule {
	const OPTION = 'open_accessibility_schedule';
	const HOOK = 'open_accessibility_due';

	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'due' ) );
		add_action( 'admin_post_open_accessibility_schedule', array( __CLASS__, 'save' ) );
		foreach ( array( 'timezone_string', 'gmt_offset', 'open_accessibility_mode', self::OPTION ) as $key ) {
			foreach ( array( 'add', 'update', 'delete' ) as $event ) {
				add_action( $event . '_option_' . $key, array( __CLASS__, 'refresh' ), 10, 0 );
			}
		}
	}

	public static function config() {
		return get_option( self::OPTION, array( 'frequency' => 'off', 'hour' => 9 ) );
	}

	public static function next( $config, $now ) {
		if ( ! in_array( $config['frequency'], array( 'weekly', 'monthly' ), true ) ) {
			return 0;
		}
		$offset = (int) round( 60 * (float) get_option( 'gmt_offset', 0 ) );
		$fixed = sprintf( '%s%02d:%02d', $offset < 0 ? '-' : '+', abs( intdiv( $offset, 60 ) ), abs( $offset % 60 ) );
		$zone = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( get_option( 'timezone_string' ) ?: $fixed );
		$local = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone );
		$weekly = 'weekly' === $config['frequency'];
		$date = $local->modify( $weekly ? 'monday this week' : 'first day of this month' )->setTime( $config['hour'], 0 );
		if ( $date <= $local ) {
			$date = $date->modify( $weekly ? '+1 week' : '+1 month' )->setTime( $config['hour'], 0 );
		}
		return $date->getTimestamp();
	}

	public static function refresh() {
		wp_clear_scheduled_hook( self::HOOK );
		$next = self::next( self::config(), time() );
		if ( $next && Open_Accessibility_Utils::audits_enabled() ) {
			wp_schedule_single_event( $next, self::HOOK );
		}
	}

	public static function due() {
		// WordPress removes single events before invoking their callback.
		if ( wp_next_scheduled( self::HOOK ) ) {
			return;
		}
		self::refresh();
		if ( ! wp_next_scheduled( self::HOOK ) || ! Open_Accessibility_Scanner::get_post_types() ) {
			return;
		}
		Open_Accessibility_Report::start_scan( false, true );
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( Open_Accessibility_Digest::RETRY );
		Open_Accessibility_Scanner::reset_scan();
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) || ! Open_Accessibility_Utils::audits_enabled() ) {
			wp_die( esc_html__( 'You cannot schedule scans.', 'open-accessibility' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::OPTION, 'oa_schedule_nonce' );
		$frequency = $_POST['frequency'] ?? '';
		$hour = filter_var( $_POST['hour'] ?? '', FILTER_VALIDATE_INT );
		if ( ! in_array( $frequency, array( 'off', 'weekly', 'monthly' ), true ) || false === $hour || $hour < 0 || $hour > 23 ) {
			wp_die( esc_html__( 'Choose a valid schedule.', 'open-accessibility' ) );
		}
		if ( ! update_option( self::OPTION, compact( 'frequency', 'hour' ) ) ) {
			self::refresh();
		}
		wp_safe_redirect( admin_url( 'admin.php?page=open-accessibility-report' ) );
		exit;
	}

	/** Serialize scan writers across browser tabs, cron and command-line jobs. */
	public static function locked( $callback ) {
		global $wpdb;
		$name = 'oa_' . md5( DB_NAME . ':' . $wpdb->prefix );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ) ) {
			return Open_Accessibility_Scanner::get_progress();
		}
		try {
			wp_cache_delete( Open_Accessibility_Scanner::OPTION_PROGRESS, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			return $callback();
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}
}
