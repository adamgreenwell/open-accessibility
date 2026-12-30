<?php
/** Completed scans only. Keep one comparison baseline and twelve small summaries. */
class Open_Accessibility_History {
	const OPTION = 'open_accessibility_history';
	const LIMIT  = 12;

	/** Repeated instances of a rule in the same block path get separate keys. */
	public static function identify( $findings ) {
		$items = array();
		$seen  = array();
		foreach ( $findings as $finding ) {
			$key = $finding['rule'] . '|' . ( $finding['block'] ?? '' );
			$seen[ $key ] = ( $seen[ $key ] ?? 0 ) + 1;
			$items[ hash( 'sha256', $key . '|' . $seen[ $key ] ) ] = $finding;
		}
		return $items;
	}

	public static function rows() {
		return get_option( self::OPTION, array() )['rows'] ?? array();
	}

	/** Compare like-for-like posts. Leaving the scope never counts as a fix. */
	public static function record( $run, $scanned ) {
		$history = get_option( self::OPTION, array() );
		$rows = $history['rows'] ?? array();
		if ( ! $run || ( $rows[0]['run'] ?? '' ) === $run ) {
			return false;
		}
		$previous = $history['baseline'] ?? array();
		$current = array();
		$types = Open_Accessibility_Scanner::get_post_types();
		sort( $types );
		$row = array(
			'run' => $run, 'time' => time(), 'types' => $types, 'posts' => $scanned,
			'total' => 0, 'new' => 0, 'resolved' => 0, 'recurring' => 0,
			'added' => 0, 'removed' => 0, 'baseline' => empty( $rows ),
			'changed' => $rows && $types !== $rows[0]['types'],
		);

		// Use the site scope for both cron and interactive scans. Store no titles,
		// URLs, user names or excerpts, and never expose the baseline to clients.
		$cursor = 0;
		do {
			$ids = Open_Accessibility_Scanner::get_batch( $cursor, 200 );
			if ( $ids ) {
				update_meta_cache( 'post', $ids );
			}
			foreach ( $ids as $id ) {
				$cursor = (int) $id;
				$result = Open_Accessibility_Scanner::get_result( $id );
				if ( ! is_array( $result ) ) {
					return false;
				}
				$keys = array_keys( self::identify( $result['findings'] ) );
				$current[ $id ] = $keys;
				$row['total'] += count( $keys );
				if ( ! isset( $previous[ $id ] ) ) {
					$row['added']++;
					continue;
				}
				$same = count( array_intersect( $keys, $previous[ $id ] ) );
				$row['recurring'] += $same;
				$row['new'] += count( $keys ) - $same;
				$row['resolved'] += count( $previous[ $id ] ) - $same;
				unset( $previous[ $id ] );
			}
		} while ( 200 === count( $ids ) );

		if ( count( $current ) !== $scanned ) {
			return false;
		}
		$row['removed'] = count( $previous );
		array_unshift( $rows, $row );
		$saved = update_option( self::OPTION, array(
			'baseline' => $current,
			'rows' => array_slice( $rows, 0, self::LIMIT ),
		), false );
		if ( $saved ) {
			do_action( 'open_accessibility_scan_completed', $row );
		}
		return $saved;
	}
}
