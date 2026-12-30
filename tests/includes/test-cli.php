<?php
require_once dirname( __DIR__, 2 ) . '/includes/class-open-accessibility-cli.php';

class Test_OA_CLI extends OA_TestCase {
	public function test_active_job_and_invalid_filters_do_not_start_scans() {
		Open_Accessibility_Scanner::set_progress( array( 'running' => true, 'cursor' => 44 ) );
		$this->assertSame( 3, Open_Accessibility_CLI::run( true, array() )['exit_code'] );
		$this->assertSame( 44, Open_Accessibility_Scanner::get_progress()['cursor'] );
		$this->assertSame( 1, Open_Accessibility_CLI::run( true, array( 'severity' => 'bad' ) )['exit_code'] );
		$this->assertEmpty( Open_Accessibility_History::rows() );
	}

	public function test_incomplete_report_and_partial_failure_preserve_baseline() {
		$id = self::factory()->post->create();
		$this->assertSame( 4, Open_Accessibility_CLI::run( false, array() )['exit_code'] );
		add_filter( 'update_post_metadata', static function ( $check, $object_id, $key ) use ( $id ) {
			return $id === $object_id && Open_Accessibility_Scanner::META_RESULT === $key ? false : $check;
		}, 10, 3 );
		$result = Open_Accessibility_CLI::run( true, array() );
		$this->assertSame( 4, $result['exit_code'] );
		$this->assertSame( array( $id ), $result['failed'] );
		$this->assertEmpty( Open_Accessibility_History::rows() );
	}

	public function test_filters_only_change_output_and_failure_threshold() {
		$id = self::factory()->post->create( array( 'post_content' => '<!-- wp:heading --><h2></h2><!-- /wp:heading -->' ) );
		$options = array( 'fail-on-findings' => true, 'format' => 'json' );
		$this->assertSame( 0, Open_Accessibility_CLI::run( true, $options + array( 'post-type' => 'page' ) )['exit_code'] );
		$this->assertSame( 0, Open_Accessibility_CLI::run( false, $options + array( 'severity' => 'warning' ) )['exit_code'] );
		$result = Open_Accessibility_CLI::run( false, $options );
		$this->assertSame( 2, $result['exit_code'] );
		$this->assertSame( $id, $result['findings'][0]['post_id'] );
		$this->assertSame( get_current_blog_id(), $result['blog_id'] );
		$this->assertCount( 1, Open_Accessibility_History::rows() );
	}
}
