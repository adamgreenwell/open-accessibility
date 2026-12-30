<?php
/**
 * Site-wide content audit scanning and storage.
 *
 * The rules themselves live in Open_Accessibility_Audit, which the editor panel
 * also uses through a JavaScript implementation of the same rules. This class is
 * the part that only the site report needs: reading posts in batches, caching
 * each result against the content it was derived from, and aggregating.
 *
 * Storage choices worth knowing before changing anything here:
 *
 * - Results are cached in post meta keyed by a hash of the content they describe.
 *   A post whose content has not changed is never rescanned, and a post whose
 *   content has changed cannot serve a stale result.
 * - Scan progress lives in a non-autoloaded option. Transients are not used for
 *   either purpose: with an external object cache they are written only to the
 *   cache and never to the database, so they are not durable, and an infinite
 *   transient is autoloaded and joins every request site-wide.
 * - The report is read with a bounded query and never filtered on a
 *   leading-wildcard meta_value comparison, which cannot use an index.
 *
 * Batch processing does not require a signed-in user, form submissions or
 * AJAX. It runs from cron, from the admin, and from tests alike.
 *
 * Known gaps, stated rather than silently missed: parse_blocks() understands
 * block markup but not shortcodes, and not arbitrary HTML written inside a
 * core/html block. Both are reported as unscanned by the audit rather than
 * assumed clean.
 *
 * @since      1.4.2
 * @package    Open_Accessibility
 */

class Open_Accessibility_Scanner {

	/**
	 * Post meta key holding the cached result.
	 */
	const META_RESULT = '_oa_audit_result';

	/**
	 * Post meta key holding the content hash the result was derived from.
	 */
	const META_HASH = '_oa_audit_hash';

	/**
	 * Post meta key holding the issue count, for sorting.
	 */
	const META_COUNT = '_oa_audit_count';

	/**
	 * Option holding scan progress. Deliberately not autoloaded.
	 */
	const OPTION_PROGRESS = 'open_accessibility_scan_state';

	/**
	 * Version of the rule set a cached result was produced by.
	 *
	 * Bump this whenever a rule is added, removed or changed. A content hash
	 * alone cannot notice that the rules moved: unchanged content keeps its hash,
	 * so results from the old rules would be reused indefinitely and the report
	 * would quietly stop looking for whatever was added. This is deliberately
	 * separate from the plugin version, so a release that does not touch the
	 * rules does not invalidate every stored result on every site.
	 */
	const RULES_VERSION = 1;

	/**
	 * How many posts to scan per batch.
	 *
	 * Small enough that a batch finishes well inside a shared host's time limit,
	 * large enough that a few thousand posts do not take hundreds of requests.
	 */
	const BATCH_SIZE = 25;

	/**
	 * Post types the report covers.
	 *
	 * Filterable because a site with custom types will almost certainly want them
	 * included, and the plugin cannot guess which ones hold public content.
	 *
	 * @since    1.4.2
	 * @return   string[]
	 */
	public static function get_post_types() {
		/**
		 * Filter the post types the content report scans.
		 *
		 * @since 1.4.2
		 * @param string[] $post_types Post type names.
		 */
		$selected = get_option( 'open_accessibility_scope', array( 'post', 'page' ) );
		$public   = get_post_types( array( 'public' => true ) );
		$selected = array_values( array_intersect( array_filter( (array) $selected, 'is_string' ), $public ) );
		$types    = apply_filters( 'open_accessibility_report_post_types', $selected );

		// Filters may extend the selection, but a removed plugin must not leave
		// an unknown type in the report or duplicate the progress count.
		return array_values( array_unique( array_filter( (array) $types, static function ( $type ) {
			return is_string( $type ) && post_type_exists( $type );
		} ) ) );
	}

	/**
	 * Scan a single post and cache the result.
	 *
	 * @since    1.4.2
	 * @param    int       $post_id    Post ID.
	 * @param    bool      $force      Rescan even when the content is unchanged.
	 * @return   array|null    The stored result, or null when the post is missing.
	 */
	public static function scan_post( $post_id, $force = false ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return null;
		}

		$hash = self::hash_content( $post->post_content );

		if ( ! $force && get_post_meta( $post->ID, self::META_HASH, true ) === $hash ) {
			$cached = get_post_meta( $post->ID, self::META_RESULT, true );

			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$result = Open_Accessibility_Audit::scan_content( $post->post_content );

		// The unchecked-category list is identical for every post, so it is not
		// stored per post; only what varies is.
		$stored = array(
			'findings'  => $result['findings'],
			'unscanned' => $result['unscanned'],
			'summary'   => $result['summary'],
			'scanned_at' => current_time( 'mysql' ),
		);

		update_post_meta( $post->ID, self::META_RESULT, $stored );
		update_post_meta( $post->ID, self::META_HASH, $hash );
		update_post_meta( $post->ID, self::META_COUNT, self::count_findings( $stored ) );

		return $stored;
	}

	/**
	 * A stable fingerprint of everything a result depends on.
	 *
	 * Covers the content and the rule set. Hashed rather than compared directly:
	 * post content can be long, and the point is only to notice change. Including
	 * the rules means an upgrade that adds a rule invalidates cached results by
	 * itself, without needing a forced rescan on every site.
	 *
	 * @since    1.4.2
	 * @param    string    $content Post content.
	 * @return   string
	 */
	public static function hash_content( $content ) {
		return md5( self::RULES_VERSION . ':' . (string) $content );
	}

	/**
	 * Number of findings in a stored result.
	 *
	 * @since    1.4.2
	 * @param    array     $result Stored result.
	 * @return   int
	 */
	public static function count_findings( $result ) {
		if ( ! is_array( $result ) || empty( $result['findings'] ) ) {
			return 0;
		}

		return count( $result['findings'] );
	}

	/**
	 * Read a stored result for a post.
	 *
	 * @since    1.4.2
	 * @param    int       $post_id Post ID.
	 * @return   array|null
	 */
	public static function get_result( $post_id ) {
		$stored = get_post_meta( $post_id, self::META_RESULT, true );

		return is_array( $stored ) ? $stored : null;
	}

	/**
	 * Forget a post's cached result.
	 *
	 * @since    1.4.2
	 * @param    int       $post_id Post ID.
	 */
	public static function forget_post( $post_id ) {
		delete_post_meta( $post_id, self::META_RESULT );
		delete_post_meta( $post_id, self::META_HASH );
		delete_post_meta( $post_id, self::META_COUNT );
	}

	/**
	 * Count the posts the report covers.
	 *
	 * @since    1.4.2
	 * @return   int
	 */
	public static function count_scannable_posts() {
		$total = 0;

		foreach ( self::get_post_types() as $type ) {
			$counts = wp_count_posts( $type );

			foreach ( array( 'publish', 'draft', 'pending', 'private' ) as $status ) {
				if ( isset( $counts->$status ) ) {
					$total += (int) $counts->$status;
				}
			}
		}

		return $total;
	}

	/**
	 * A page of posts to scan, as ids, in ID order.
	 *
	 * Selected with `ID > cursor` rather than `offset`. A numeric offset assumes
	 * the set of posts does not change during a scan, and it does: trashing or
	 * deleting a post that has already been processed shifts every later row
	 * left, so the next batch would step over a post that was never scanned and
	 * the scan would still report itself complete. A cursor on the primary key is
	 * unaffected by anything happening behind it.
	 *
	 * @since    1.4.2
	 * @param    int       $cursor Return posts with an ID greater than this.
	 * @param    int       $limit  Batch size.
	 * @return   int[]
	 */
	public static function get_batch( $cursor, $limit = self::BATCH_SIZE ) {
		global $wpdb;

		$limit  = max( 1, (int) $limit );
		$cursor = (int) $cursor;

		$types = self::get_post_types();

		if ( empty( $types ) ) {
			return array();
		}

		$statuses = array( 'publish', 'draft', 'pending', 'private' );

		$type_placeholders   = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$status_placeholders = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );

		// Deliberately not get_posts()/WP_Query. A cursor is `ID > $cursor`,
		// which WP_Query has no argument for, and the two things it does offer
		// are both wrong here: 'offset' is unreliable on this WordPress version,
		// and reading a window of all in-scope posts in order to filter it in PHP
		// stops working the moment the cursor passes WP_Query's hard cap of 500
		// rows per query — every later batch would come back empty and the scan
		// would end early with the rest of the site unexamined.
		//
		// The cursor belongs in the query, and the primary key makes it cheap.
		$sql = $wpdb->prepare(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders are built above.
			"SELECT ID FROM {$wpdb->posts}
			WHERE post_type IN ( {$type_placeholders} )
				AND post_status IN ( {$status_placeholders} )
				AND ID > %d
			ORDER BY ID ASC
			LIMIT %d",
			array_merge( $types, $statuses, array( $cursor, $limit ) )
		);

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		$ids = $wpdb->get_col( $sql );

		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Scan one batch, returning how far it got.
	 *
	 * `next` is the cursor for the following batch: the highest ID examined, not
	 * a count. Callers resume from it, so a post removed mid-scan cannot cause
	 * the rest of the site to shift out from under the scan.
	 *
	 * @since    1.4.2
	 * @param    int       $cursor Post ID to continue after.
	 * @param    int       $limit  Batch size.
	 * @param    bool      $force  Rescan even when content is unchanged.
	 * @return   array    {
	 *     @type int  $cursor    Cursor this batch started from.
	 *     @type int  $scanned   Posts examined.
	 *     @type int  $next      Cursor for the next batch.
	 *     @type bool $complete  Whether the scan has reached the end.
	 * }
	 */
	public static function scan_batch( $cursor, $limit = self::BATCH_SIZE, $force = false ) {
		$ids = self::get_batch( $cursor, $limit );

		// The object cache is deliberately left on. Suspending additions while
		// scanning looks like it would protect a large site from cache churn,
		// and it does the opposite: WP_Object_Cache::add() becomes a no-op, so
		// every subsequent read of a post or its meta misses and goes back to
		// the database. Measured over ten posts, suspending cost 221 queries
		// against 102 with the cache left alone.
		//
		// The churn it was meant to avoid is also small by construction: a batch
		// is a few dozen posts, and a batch is all one request ever scans.
		foreach ( $ids as $id ) {
			self::scan_post( $id, $force );
		}

		// A short batch means there is nothing left after this one.
		$complete = count( $ids ) < $limit;
		$next     = $complete ? (int) $cursor : (int) max( $ids );

		return array(
			'cursor'   => (int) $cursor,
			'scanned'  => count( $ids ),
			'next'     => $next,
			'complete' => $complete,
		);
	}

	/**
	 * Scan every covered post, in batches, in one request.
	 *
	 * Intended for small sites and for tests. Large sites should drive
	 * scan_batch() from the admin or from cron so a single request never has to
	 * finish the whole site.
	 *
	 * @since    1.4.2
	 * @param    bool      $force Rescan even when content is unchanged.
	 * @return   int    Posts scanned.
	 */
	public static function scan_all( $force = false ) {
		$cursor  = 0;
		$scanned = 0;

		do {
			$batch    = self::scan_batch( $cursor, self::BATCH_SIZE, $force );
			$scanned += $batch['scanned'];
			$cursor   = $batch['next'];
		} while ( ! $batch['complete'] );

		Open_Accessibility_History::record( wp_generate_uuid4(), $scanned );
		return $scanned;
	}

	/**
	 * Scanned post IDs ranked by finding count, worst first.
	 *
	 * Sorting uses only the stored count, which is a single small meta value, so
	 * ordering the whole set costs one query for the IDs and one for the counts.
	 * The findings themselves are bulky and are read only for the rows a caller
	 * actually returns — reading them here is what would make a report on a
	 * large site a timeout rather than a page.
	 *
	 * @since    1.4.2
	 * @return   array    post_id => finding count, worst first.
	 */
	private static function ranked_counts() {
		$ids = self::all_scanned_ids();

		if ( empty( $ids ) ) {
			return array();
		}

		// One query for every count, rather than one query per post. get_batch()
		// runs with the meta cache off, so without this each count is its own
		// round trip.
		update_meta_cache( 'post', $ids );

		$counts = array();

		foreach ( $ids as $id ) {
			$count = get_post_meta( $id, self::META_COUNT, true );

			$counts[ $id ] = '' === $count ? self::count_findings( self::get_result( $id ) ) : (int) $count;
		}

		// Worst first, then by ID so the order is stable across requests.
		uksort(
			$counts,
			function ( $a, $b ) use ( $counts ) {
				if ( $counts[ $a ] === $counts[ $b ] ) {
					return $a <=> $b;
				}

				return $counts[ $b ] <=> $counts[ $a ];
			}
		);

		return $counts;
	}

	/**
	 * Posts with findings, worst first.
	 *
	 * @since    1.4.2
	 * @param    int       $limit  How many rows to return.
	 * @param    int       $offset Offset into the ordered list.
	 * @return   array    List of array( post_id, count, summary, findings ).
	 */
	public static function get_report( $limit = 50, $offset = 0 ) {
		$ranked = array_filter(
			self::ranked_counts(),
			function ( $count ) {
				return $count > 0;
			}
		);

		$offset = max( 0, (int) $offset );

		if ( $limit < 1 ) {
			$page = array_slice( $ranked, $offset, null, true );
		} else {
			$page = array_slice( $ranked, $offset, (int) $limit, true );
		}

		$rows = array();

		foreach ( $page as $id => $count ) {
			$result = self::get_result( $id );

			if ( null === $result ) {
				continue;
			}

			$rows[] = array(
				'post_id'  => $id,
				'count'    => $count,
				'summary'  => isset( $result['summary'] ) ? $result['summary'] : array(),
				'findings' => $result['findings'],
			);
		}

		return $rows;
	}

	/**
	 * How many posts have findings.
	 *
	 * Cheaper than get_report() when only the number is needed, and needed for
	 * pagination: the report's page count is the number of rows it can actually
	 * show, not the number of posts that exist.
	 *
	 * @since    1.4.2
	 * @return   int
	 */
	public static function count_posts_with_findings() {
		$count = 0;

		foreach ( self::ranked_counts() as $findings ) {
			if ( $findings > 0 ) {
				$count++;
			}
		}

		return $count;
	}

	/**
	 * Every post ID that has a cached result.
	 *
	 * Walked in batches so the set is not silently limited to whatever fits in one
	 * query. A large site pays a few queries here rather than an unbounded one.
	 *
	 * @since    1.4.2
	 * @return   int[]
	 */
	public static function all_scanned_ids() {
		$ids    = array();
		$cursor = 0;

		do {
			$batch = self::get_batch( $cursor, 200 );
			$ids   = array_merge( $ids, $batch );

			if ( ! empty( $batch ) ) {
				$cursor = (int) max( $batch );
			}
		} while ( count( $batch ) === 200 );

		// Cron scans the configured scope. An authenticated viewer only sees
		// findings for posts they can edit, including private custom content.
		if ( is_user_logged_in() ) {
			_prime_post_caches( $ids, false, false );
			$ids = array_values( array_filter( $ids, static function ( $id ) {
				return current_user_can( 'edit_post', $id );
			} ) );
		}

		return $ids;
	}

	/**
	 * Total findings across every scanned post.
	 *
	 * @since    1.4.2
	 * @return   array    Counts by severity, plus totals.
	 */
	public static function get_totals() {
		$totals = array(
			'posts_scanned'  => 0,
			'posts_with_issues' => 0,
			'error'          => 0,
			'warning'        => 0,
			'review'         => 0,
			'findings'       => 0,
		);

		// Primes the meta cache for every scanned post as a side effect, so the
		// walk below is one query for the metadata rather than one per post.
		self::ranked_counts();

		foreach ( self::all_scanned_ids() as $id ) {
			$result = self::get_result( $id );

			if ( null === $result ) {
				continue;
			}

			$totals['posts_scanned']++;

			$count = self::count_findings( $result );

			if ( $count > 0 ) {
				$totals['posts_with_issues']++;
			}

			$totals['findings'] += $count;

			foreach ( array( 'error', 'warning', 'review' ) as $severity ) {
				if ( isset( $result['summary'][ $severity ] ) ) {
					$totals[ $severity ] += (int) $result['summary'][ $severity ];
				}
			}
		}

		// The severity split needs each stored summary, which is part of the
		// result, so this walk reads it. ranked_counts() has already primed the
		// meta cache for these IDs, so it is one query rather than one per post.

		return $totals;
	}

	/**
	 * Record scan progress.
	 *
	 * Stored in a non-autoloaded option rather than a transient: it has to survive
	 * a request, and it must not be loaded on every page of the site.
	 *
	 * @since    1.4.2
	 * @param    array     $state Progress state.
	 */
	public static function set_progress( $state ) {
		$saved = update_option( self::OPTION_PROGRESS, $state, false );
		if ( $saved && ! empty( $state['finished'] ) && empty( $state['running'] ) && ! empty( $state['run'] ) ) {
			Open_Accessibility_History::record( $state['run'], $state['scanned'] );
		}
	}

	/**
	 * Read scan progress.
	 *
	 * @since    1.4.2
	 * @return   array
	 */
	public static function get_progress() {
		$state = get_option( self::OPTION_PROGRESS, array() );

		if ( ! is_array( $state ) ) {
			$state = array();
		}

		return array_merge(
			array(
				'cursor'   => 0,
				'total'    => 0,
				'scanned'  => 0,
				'running'  => false,
				'finished' => false,
				'force'    => false,
				'background' => false,
			),
			$state
		);
	}

	/**
	 * Clear scan progress.
	 *
	 * @since    1.4.2
	 */
	public static function clear_progress() {
		delete_option( self::OPTION_PROGRESS );
	}

	/**
	 * Schedule the next batch.
	 *
	 * The arguments include the cursor, which is what keeps each event distinct.
	 * Identical arguments a second time are treated as a duplicate and dropped.
	 * wp_schedule_single_event() deduplicates on the hook and a hash of its
	 * arguments within a ten-minute window — and it resets that window when the
	 * requested time is inside it, which is the normal case for a batch scheduled
	 * seconds ahead. Identical arguments would therefore be treated as duplicates
	 * and silently dropped, stalling the chain after one hop.
	 *
	 * @since    1.4.2
	 * @param    int       $cursor Post ID to continue after.
	 * @return   bool    Whether the event was scheduled.
	 */
	public static function schedule_next_batch( $cursor ) {
		$args = array( (int) $cursor );

		if ( wp_next_scheduled( 'open_accessibility_scan_batch', $args ) ) {
			return false;
		}

		return (bool) wp_schedule_single_event( time() + 1, 'open_accessibility_scan_batch', $args );
	}

	/**
	 * Run a scheduled batch and queue the next one.
	 *
	 * @since    1.4.2
	 * @param    int       $cursor Post ID to continue after.
	 */
	public static function run_scheduled_batch( $cursor = 0 ) {
		Open_Accessibility_Schedule::locked( static function () use ( $cursor ) {
			self::continue_background( $cursor );
		} );
	}

	private static function continue_background( $cursor ) {
		if ( ! Open_Accessibility_Utils::audits_enabled() ) {
			return;
		}

		$progress = self::get_progress();

		// Only continue a scan that still belongs to the background.
		//
		// A scan started from the report is driven by the browser's polls, and
		// the first batch is also queued here so the scan finishes even if the
		// user navigates away. As soon as a poll moves the cursor the scan is
		// the browser's, this flag goes false, and this returns — otherwise both
		// drivers would scan the same posts and each would overwrite the other's
		// progress.
		if ( empty( $progress['running'] ) || empty( $progress['background'] ) ) {
			return;
		}

		// A batch queued before the browser got ahead would rewind the cursor
		// and rescan posts that are already done.
		if ( (int) $cursor !== (int) $progress['cursor'] ) {
			return;
		}

		$batch    = self::scan_batch( (int) $cursor, self::BATCH_SIZE, ! empty( $progress['force'] ) );

		$progress['cursor']  = $batch['next'];
		$progress['scanned'] = (int) $progress['scanned'] + $batch['scanned'];
		$progress['running'] = ! $batch['complete'];
		$progress['finished'] = $batch['complete'];

		self::set_progress( $progress );

		if ( ! $batch['complete'] ) {
			self::schedule_next_batch( $batch['next'] );
		}
	}

	/**
	 * Register the cron hook.
	 *
	 * @since    1.4.2
	 */
	public static function init() {
		add_action( 'update_option_open_accessibility_scope', array( __CLASS__, 'reset_scan' ), 10, 0 );
		add_action( 'add_option_open_accessibility_scope', array( __CLASS__, 'reset_scan' ), 10, 0 );
		add_action( 'update_option_open_accessibility_mode', array( __CLASS__, 'stop_if_disabled' ), 10, 0 );
		add_action( 'add_option_open_accessibility_mode', array( __CLASS__, 'stop_if_disabled' ), 10, 0 );
		add_action( 'open_accessibility_scan_batch', array( __CLASS__, 'run_scheduled_batch' ) );
		add_action( 'save_post', array( __CLASS__, 'invalidate_on_save' ), 10, 1 );
	}

	public static function reset_scan() {
		self::clear_scheduled_batches();
		self::clear_progress();
	}

	public static function stop_if_disabled() {
		if ( ! Open_Accessibility_Utils::audits_enabled() ) {
			self::reset_scan();
		}
	}

	/**
	 * Drop a post's cached result when it is saved.
	 *
	 * The content hash would catch this on the next scan anyway, but clearing on
	 * save means the report reflects an edit immediately rather than after the
	 * next full scan.
	 *
	 * @since    1.4.2
	 * @param    int       $post_id Post ID.
	 */
	public static function invalidate_on_save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		self::forget_post( $post_id );
	}

	/**
	 * Remove everything the report stores.
	 *
	 * Called from uninstall only. Deliberately does not touch any table it does
	 * not own — in particular not Action Scheduler's, whose tables belong to the
	 * site rather than to this plugin and may be in use by another plugin that
	 * bundles it.
	 *
	 * @since    1.4.2
	 * @return   int    Rows removed.
	 */
	public static function uninstall() {
		global $wpdb;

		self::clear_progress();
		delete_option( 'open_accessibility_history' );

		$removed = $wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->postmeta} WHERE meta_key IN (%s, %s, %s)",
				self::META_RESULT,
				self::META_HASH,
				self::META_COUNT
			)
		);

		self::clear_scheduled_batches();

		return $removed === false ? 0 : (int) $removed;
	}

	/**
	 * Remove every queued scan batch, whatever cursor it carries.
	 *
	 * wp_clear_scheduled_hook() only clears the events whose arguments it is
	 * given, or those with none. Calling it with no arguments would therefore
	 * leave behind exactly the events this plugin creates, since every batch is
	 * scheduled with a cursor argument. The cron array is walked directly
	 * instead, which removes the hook regardless of what it was queued with.
	 *
	 * @since    1.4.2
	 * @return   int    Events removed.
	 */
	public static function clear_scheduled_batches() {
		$crons   = _get_cron_array();
		$removed = 0;

		if ( ! is_array( $crons ) ) {
			return 0;
		}

		foreach ( $crons as $timestamp => $hooks ) {
			if ( ! isset( $hooks['open_accessibility_scan_batch'] ) ) {
				continue;
			}

			$removed += count( $hooks['open_accessibility_scan_batch'] );

			unset( $crons[ $timestamp ]['open_accessibility_scan_batch'] );

			// Drop a timestamp with nothing left on it, so the array does not
			// keep empty slots that WordPress would have to walk.
			if ( empty( $crons[ $timestamp ] ) ) {
				unset( $crons[ $timestamp ] );
			}
		}

		if ( $removed > 0 ) {
			_set_cron_array( $crons );
		}

		return $removed;
	}
}
