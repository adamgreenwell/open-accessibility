<?php
/** Share a snapshot of the requesting user's visible, saved findings. */
class Open_Accessibility_Export {
	const ACTION = 'open_accessibility_export';

	public static function allowed() {
		return current_user_can( Open_Accessibility_Report::CAPABILITY ) && Open_Accessibility_Utils::audits_enabled();
	}

	public static function download() {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You cannot export this report.', 'open-accessibility' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::ACTION, 'oa_export_nonce' );
		nocache_headers();
		$meta = self::summary();
		if ( 'csv' === ( $_POST['format'] ?? '' ) ) {
			header( 'Content-Type: text/csv; charset=UTF-8' );
			header( 'Content-Disposition: attachment; filename="accessibility-' . gmdate( 'Y-m-d' ) . '.csv"' );
			$file = fopen( 'php://output', 'w' );
			self::csv( $file, $meta );
			fclose( $file );
		} else {
			header( 'Content-Type: text/html; charset=UTF-8' );
			require __DIR__ . '/partials/print.php';
		}
		exit;
	}

	public static function summary() {
		return array(
			'date' => current_time( 'mysql' ),
			'site' => home_url( '/' ),
			'scope' => implode( ', ', Open_Accessibility_Scanner::get_post_types() ),
			'limits' => implode( ' · ', Open_Accessibility_Audit::unchecked_categories() ),
			'totals' => Open_Accessibility_Scanner::get_totals(),
			'next' => __( 'Review each finding in the editor, check the remaining categories manually and rescan after changes.', 'open-accessibility' ),
		);
	}

	/** Iterate beyond the admin page size. Do not build a second copy of the report. */
	public static function findings() {
		$guides = Open_Accessibility_Audit::rule_definitions();
		$cursor = 0;
		do {
			$ids = Open_Accessibility_Scanner::get_batch( $cursor, 100 );
			if ( $ids ) {
				_prime_post_caches( $ids, false, true );
			}
			foreach ( $ids as $id ) {
				$cursor = (int) $id;
				if ( ! current_user_can( 'edit_post', $id ) ) {
					continue;
				}
				$result = Open_Accessibility_Scanner::get_result( $id );
				if ( empty( $result['findings'] ) ) {
					continue;
				}
				$post = get_post( $id );
				if ( ! $post ) {
					continue;
				}
				foreach ( Open_Accessibility_Report::describe_findings( $result['findings'] ) as $finding ) {
					yield array(
						'id' => $id, 'type' => $post->post_type, 'title' => $post->post_title,
						'scanned' => $result['scanned_at'] ?? '',
						'step' => $guides[ $finding['rule'] ]['guide']['why'] ?? '',
					) + $finding;
				}
			}
		} while ( count( $ids ) === 100 );
	}

	public static function cell( $value ) {
		$value = (string) $value;
		// Spreadsheet applications can ignore leading whitespace and BOMs.
		return preg_match( '/^[\s\p{Z}\p{Cf}\p{Cc}]*[=+@\-＝＋－＠]/u', $value ) ? "'" . $value : $value;
	}

	public static function csv( $file, $meta ) {
		fwrite( $file, "\xEF\xBB\xBF" );
		$write = static function ( $values ) use ( $file ) {
			fputcsv( $file, array_map( array( __CLASS__, 'cell' ), $values ), ',', '"', '' );
		};
		$write( array( 'record', 'generated_local', 'site', 'scope', 'posts_scanned', 'total_findings', 'unchecked', 'next_step', 'post_id', 'type', 'title', 'scanned_local', 'severity', 'rule', 'wcag', 'block', 'finding' ) );
		$write( array( 'summary', $meta['date'], $meta['site'], $meta['scope'], $meta['totals']['posts_scanned'], $meta['totals']['findings'], $meta['limits'], $meta['next'], '', '', '', '', '', '', '', '', '' ) );
		foreach ( self::findings() as $item ) {
			$write( array( 'finding', '', '', '', '', '', '', $item['step'], $item['id'], $item['type'], $item['title'], $item['scanned'], $item['severity'], $item['rule'], $item['wcag'], $item['block'], $item['message'] ) );
		}
	}
}
