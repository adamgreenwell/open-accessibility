<?php
class Test_OA_History extends OA_TestCase {
	const BAD = '<!-- wp:heading --><h2></h2><!-- /wp:heading -->';

	private function scan() {
		Open_Accessibility_Report::start_scan( true );
		return Open_Accessibility_History::rows()[0];
	}

	public function test_comparison_and_coverage() {
		$id = self::factory()->post->create( array( 'post_content' => self::BAD ) );
		$this->assertTrue( $this->scan()['baseline'] );
		wp_update_post( array( 'ID' => $id, 'post_content' => self::BAD . self::BAD ) );
		$row = $this->scan();
		$this->assertSame( 1, $row['new'] );
		$this->assertSame( 1, $row['recurring'] );
		wp_update_post( array( 'ID' => $id, 'post_content' => self::BAD ) );
		$this->assertSame( 1, $this->scan()['resolved'] );
		wp_delete_post( $id, true );
		update_option( 'open_accessibility_scope', array( 'page' ) );
		$row = $this->scan();
		$this->assertTrue( $row['changed'] );
		$this->assertSame( 1, $row['removed'] );
		$this->assertSame( 0, $row['resolved'] );
	}

	public function test_interruption_retention_and_replay() {
		Open_Accessibility_Scanner::set_progress( array( 'run' => 'unfinished', 'running' => true ) );
		Open_Accessibility_Scanner::clear_progress();
		$this->assertEmpty( Open_Accessibility_History::rows() );
		for ( $i = 0; $i < 14; $i++ ) {
			$row = $this->scan();
		}
		$this->assertFalse( Open_Accessibility_History::record( $row['run'], 0 ) );
		$this->assertCount( 12, Open_Accessibility_History::rows() );
	}
}
