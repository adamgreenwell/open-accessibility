<?php
/** Private, append-only review events. Scanner results remain independent. */
class Open_Accessibility_Review {
	const META = '_oa_review_events';
	const ACTION = 'open_accessibility_review';

	public static function url( $id ) {
		return add_query_arg( 'oa_review', $id, admin_url( 'admin.php?page=open-accessibility-report' ) );
	}

	public static function allowed( $id ) {
		return $id > 0 && Open_Accessibility_Export::allowed() && current_user_can( 'edit_post', $id )
			&& in_array( get_post_type( $id ), Open_Accessibility_Scanner::get_post_types(), true );
	}

	public static function labels() {
		return array(
			'open' => __( 'Open / reopen', 'open-accessibility' ),
			'reviewed' => __( 'Manually reviewed', 'open-accessibility' ),
			'exception' => __( 'Accepted exception', 'open-accessibility' ),
			'verified' => __( 'Verified fix', 'open-accessibility' ),
		);
	}

	public static function entries( $id ) {
		if ( ! self::allowed( $id ) ) {
			return array();
		}
		$result = Open_Accessibility_Scanner::get_result( $id );
		$hash = Open_Accessibility_Scanner::hash_content( get_post_field( 'post_content', $id, 'raw' ) );
		$fresh = $result && get_post_meta( $id, Open_Accessibility_Scanner::META_HASH, true ) === $hash;
		$findings = Open_Accessibility_History::identify( $result['findings'] ?? array() );
		$events = get_post_meta( $id, self::META, true ) ?: array();
		$entries = array();
		foreach ( array_keys( $findings + $events ) as $key ) {
			$log = $events[ $key ] ?? array();
			$last = end( $log );
			$present = isset( $findings[ $key ] );
			$state = $last['state'] ?? 'open';
			if ( $last && ( ! $fresh || $last['hash'] !== $hash || ( $present && 'verified' === $state ) ) ) {
				$state = 'stale';
			}
			$entries[ $key ] = array(
				'finding' => $findings[ $key ] ?? $last['finding'],
				'present' => $present, 'fresh' => $fresh, 'state' => $state,
				'owner' => $last['owner'] ?? 0, 'hash' => $hash, 'log' => $log,
			);
		}
		return $entries;
	}

	public static function record( $id, $key, $hash, $state, $owner, $note, $revision ) {
		$entry = self::entries( $id )[ $key ] ?? null;
		$note = sanitize_textarea_field( $note );
		if ( ! $entry || ! $entry['fresh'] || $entry['hash'] !== $hash || count( $entry['log'] ) !== $revision
			|| ! isset( self::labels()[ $state ] ) || ( $entry['present'] && 'verified' === $state )
			|| ( ! $entry['present'] && ! in_array( $state, array( 'verified', 'open' ), true ) )
			|| ( 'open' !== $state && '' === trim( $note ) )
			|| ( $owner && ! user_can( $owner, 'edit_post', $id ) ) ) {
			return false;
		}
		$before = get_post_meta( $id, self::META, true );
		$events = $before ?: array();
		if ( count( $events[ $key ] ?? array() ) !== $revision ) {
			return false;
		}
		$events[ $key ][] = array(
			'state' => $state, 'actor' => get_current_user_id(), 'owner' => $owner, 'note' => $note,
			'time' => time(), 'hash' => $hash, 'finding' => $entry['finding'],
		);
		return $before ? update_post_meta( $id, self::META, wp_slash( $events ), $before )
			: add_post_meta( $id, self::META, wp_slash( $events ), true );
	}

	public static function save() {
		$id = absint( $_POST['post_id'] ?? 0 );
		check_admin_referer( self::ACTION . '_' . $id );
		$login = sanitize_text_field( wp_unslash( $_POST['owner'] ?? '' ) );
		$user = $login ? get_user_by( 'login', $login ) : false;
		if ( ( $login && ! $user ) || ! self::record(
			$id, sanitize_key( $_POST['finding'] ?? '' ), sanitize_key( $_POST['hash'] ?? '' ),
			sanitize_key( $_POST['decision'] ?? '' ), $user ? $user->ID : 0,
			wp_unslash( $_POST['note'] ?? '' ), (int) ( $_POST['revision'] ?? -1 )
		) ) {
			wp_die( esc_html__( 'Review not saved. Refresh the scan, check the owner can edit this post and include a note for any decision.', 'open-accessibility' ), '', array( 'back_link' => true ) );
		}
		wp_safe_redirect( self::url( $id ) );
		exit;
	}

	public static function name( $id ) {
		$user = $id ? get_userdata( $id ) : false;
		return $user ? $user->user_login : ( $id ? '#' . $id : __( 'Unassigned', 'open-accessibility' ) );
	}
}
