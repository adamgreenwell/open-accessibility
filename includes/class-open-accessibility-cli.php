<?php
/** Unattended scans use the current blog selected by WP-CLI. */
class Open_Accessibility_CLI {
	/**
	 * Scan the configured content and report matching findings.
	 *
	 * [--force]
	 * : Ignore cached results.
	 *
	 * [--format=<format>]
	 * : table or json.
	 *
	 * [--severity=<severity>]
	 * : Filter output by error, warning or review.
	 *
	 * [--post-type=<type>]
	 * : Filter output by a configured post type.
	 *
	 * [--fail-on-findings]
	 * : Exit 2 for matching findings.
	 */
	public function scan( $args, $options ) {
		self::output( self::run( true, $options ), $options );
	}

	/**
	 * Read the saved report without starting a scan.
	 *
	 * [--format=<format>]
	 * : table or json.
	 *
	 * [--severity=<severity>]
	 * : Filter output by error, warning or review.
	 *
	 * [--post-type=<type>]
	 * : Filter output by a configured post type.
	 *
	 * [--fail-on-findings]
	 * : Exit 2 for matching findings.
	 */
	public function report( $args, $options ) {
		self::output( self::run( false, $options ), $options );
	}

	private static function output( $result, $options ) {
		if ( 'json' === ( $options['format'] ?? 'table' ) ) {
			WP_CLI::line( wp_json_encode( $result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) );
		} else {
			WP_CLI::line( sprintf( '%s | %s | %d scanned | %d matching findings', $result['site'], $result['status'], $result['scanned'], count( $result['findings'] ) ) );
			if ( $result['findings'] ) {
				WP_CLI\Utils\format_items( 'table', $result['findings'], array( 'post_id', 'post_type', 'severity', 'rule', 'wcag', 'block' ) );
			}
			if ( $result['failed'] ) {
				WP_CLI::warning( 'Unable to scan post IDs ' . implode( ', ', $result['failed'] ) );
			}
		}
		if ( $result['exit_code'] ) {
			WP_CLI::halt( $result['exit_code'] );
		}
	}

	private static function result( $status, $code ) {
		return array(
			'site' => home_url( '/' ), 'blog_id' => get_current_blog_id(),
			'status' => $status, 'exit_code' => $code, 'scanned' => 0,
			'findings' => array(), 'failed' => array(),
		);
	}

	public static function run( $scan, $options ) {
		if ( ! Open_Accessibility_Utils::audits_enabled() || ( is_user_logged_in() && ! current_user_can( 'manage_options' ) ) ) {
			return self::result( 'unavailable', 1 );
		}
		$types = Open_Accessibility_Scanner::get_post_types();
		if ( ! $types || ! in_array( $options['format'] ?? 'table', array( 'table', 'json' ), true )
			|| ( isset( $options['post-type'] ) && ! in_array( $options['post-type'], $types, true ) )
			|| ( isset( $options['severity'] ) && ! in_array( $options['severity'], array( 'error', 'warning', 'review' ), true ) ) ) {
			return self::result( 'invalid_options_or_scope', 1 );
		}
		$result = Open_Accessibility_Schedule::locked( static function () use ( $scan, $options ) {
			if ( Open_Accessibility_Scanner::get_progress()['running'] ) {
				return self::result( 'busy', 3 );
			}
			return self::process( $scan, $options );
		} );
		return isset( $result['exit_code'] ) ? $result : self::result( 'busy', 3 );
	}

	private static function process( $scan, $options ) {
		global $wpdb;
		$result = self::result( 'complete', 0 );
		$cursor = 0;
		$total = Open_Accessibility_Scanner::count_scannable_posts();
		do {
			$ids = Open_Accessibility_Scanner::get_batch( $cursor, 100 );
			if ( $wpdb->last_error ) {
				$result['status'] = 'partial';
				break;
			}
			foreach ( $ids as $id ) {
				$cursor = $id;
				try {
					$post = get_post( $id );
					if ( ! $post || ( is_user_logged_in() && ! current_user_can( 'edit_post', $id ) ) ) {
						$result['failed'][] = $id;
						continue;
					}
					if ( $scan ) {
						Open_Accessibility_Scanner::scan_post( $id, ! empty( $options['force'] ) );
					}
					$saved = Open_Accessibility_Scanner::get_result( $id );
					if ( ! $saved || get_post_meta( $id, Open_Accessibility_Scanner::META_HASH, true ) !== Open_Accessibility_Scanner::hash_content( $post->post_content ) ) {
						$result['failed'][] = $id;
						continue;
					}
					$result['scanned']++;
					if ( isset( $options['post-type'] ) && $options['post-type'] !== $post->post_type ) {
						continue;
					}
					foreach ( $saved['findings'] as $finding ) {
						if ( ! isset( $options['severity'] ) || $options['severity'] === $finding['severity'] ) {
							$result['findings'][] = array( 'post_id' => $id, 'post_type' => $post->post_type ) + $finding;
						}
					}
				} catch ( Throwable $error ) {
					$result['failed'][] = $id;
				}
			}
		} while ( 100 === count( $ids ) );
		if ( $result['failed'] || 'partial' === $result['status'] || $total !== $result['scanned']
			|| ( $scan && ! Open_Accessibility_History::record( wp_generate_uuid4(), $result['scanned'] ) ) ) {
			$result['status'] = 'partial';
			$result['exit_code'] = 4;
		} elseif ( $result['findings'] && ! empty( $options['fail-on-findings'] ) ) {
			$result['exit_code'] = 2;
		}
		return $result;
	}
}
