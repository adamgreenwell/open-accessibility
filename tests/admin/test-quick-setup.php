<?php
/** Setup saves only the choices presented and starts scans by explicit request. */
class Test_OA_Quick_Setup extends OA_TestCase {
	public function setUp(): void {
		parent::setUp();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function test_setup_is_repeatable_and_keeps_widget_preferences() {
		$options = array( 'hide_on_mobile' => 1, 'enable_editor_audit' => 0 );
		update_option( self::OPTION, $options );
		Open_Accessibility_Admin::apply_setup( 'audit', array( 'post' ), false );
		$this->assertSame( $options, get_option( self::OPTION ) );
		$this->assertSame( array( 'post' ), Open_Accessibility_Scanner::get_post_types() );
		$this->assertFalse( Open_Accessibility_Scanner::get_progress()['finished'] );
		$html = $this->capture_output( array( new Open_Accessibility_Admin(), 'display_setup' ) );
		$this->assertMatchesRegularExpression( '/value="audit"\s+selected/', $html );
		$this->assertStringContainsString( 'Skip setup without saving', $html );
		$this->assertStringContainsString( 'name="_wpnonce"', $html );
		$this->assertStringNotContainsString( 'open_accessibility_options[', $html );
	}

	public function test_optional_scan_honors_the_selected_tools_and_scope() {
		$id = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		Open_Accessibility_Admin::apply_setup( 'widget', array( 'post' ), true );
		$this->assertNull( Open_Accessibility_Scanner::get_result( $id ) );
		Open_Accessibility_Admin::apply_setup( 'audit', array(), true );
		$this->assertNull( Open_Accessibility_Scanner::get_result( $id ) );
		$page = Open_Accessibility_Admin::apply_setup( 'both', array( 'post' ), true );
		$this->assertSame( Open_Accessibility_Report::PAGE_SLUG, $page );
		$this->assertNotNull( Open_Accessibility_Scanner::get_result( $id ) );
		$this->assertTrue( Open_Accessibility_Scanner::get_progress()['finished'] );
	}

	public function test_large_first_scan_can_continue_after_setup_redirect() {
		self::factory()->post->create_many( Open_Accessibility_Scanner::BATCH_SIZE + 1 );
		Open_Accessibility_Admin::apply_setup( 'both', array( 'post' ), true );
		$progress = Open_Accessibility_Scanner::get_progress();
		$this->assertTrue( $progress['background'] );
		Open_Accessibility_Scanner::run_scheduled_batch( $progress['cursor'] );
		$this->assertTrue( Open_Accessibility_Scanner::get_progress()['finished'] );
	}
}
