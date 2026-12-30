<?php
class Test_OA_Schedule extends OA_TestCase {
	public function test_calendar_preserves_local_hour_across_dst_and_month_end() {
		update_option( 'timezone_string', 'America/New_York' );
		$config = array( 'frequency' => 'weekly', 'hour' => 9 );
		$this->assertSame( strtotime( '2026-03-09 13:00 UTC' ), Open_Accessibility_Schedule::next( $config, strtotime( '2026-03-02 14:00 UTC' ) ) );
		$config['frequency'] = 'monthly';
		$this->assertSame( strtotime( '2026-03-01 14:00 UTC' ), Open_Accessibility_Schedule::next( $config, strtotime( '2026-02-28 10:00 UTC' ) ) );
	}

	public function test_single_event_and_no_duplicate_scan() {
		update_option( Open_Accessibility_Schedule::OPTION, array( 'frequency' => 'monthly', 'hour' => 9 ) );
		Open_Accessibility_Schedule::refresh();
		$this->assertNotFalse( wp_next_scheduled( Open_Accessibility_Schedule::HOOK ) );
		wp_clear_scheduled_hook( Open_Accessibility_Schedule::HOOK );
		Open_Accessibility_Schedule::due();
		Open_Accessibility_Schedule::due();
		$this->assertCount( 1, Open_Accessibility_History::rows() );
		update_option( Open_Accessibility_Schedule::OPTION, array( 'frequency' => 'off', 'hour' => 9 ) );
		$this->assertFalse( wp_next_scheduled( Open_Accessibility_Schedule::HOOK ) );
	}

	public function test_resume_and_deactivate() {
		update_option( Open_Accessibility_Schedule::OPTION, array( 'frequency' => 'weekly', 'hour' => 9 ) );
		self::factory()->post->create_many( 26 );
		$state = Open_Accessibility_Report::start_scan();
		wp_clear_scheduled_hook( Open_Accessibility_Schedule::HOOK );
		Open_Accessibility_Schedule::due();
		$this->assertSame( $state['run'], Open_Accessibility_Scanner::get_progress()['run'] );
		$this->assertTrue( Open_Accessibility_Scanner::get_progress()['background'] );
		Open_Accessibility_Schedule::deactivate();
		$this->assertFalse( wp_next_scheduled( Open_Accessibility_Schedule::HOOK ) );
		$this->assertFalse( wp_next_scheduled( 'open_accessibility_scan_batch', array( $state['cursor'] ) ) );
		$this->assertFalse( Open_Accessibility_Scanner::get_progress()['running'] );
	}
}
