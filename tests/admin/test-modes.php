<?php
/** Plugin mode gates are independent of individual preferences. */
class Test_OA_Modes extends OA_TestCase {
	public function test_audit_only_has_no_frontend_output_or_assets() {
		update_option( 'open_accessibility_mode', 'audit' );
		$public = new Open_Accessibility_Public();
		$public->enqueue_styles();
		$public->enqueue_scripts();
		$this->assertFalse( wp_script_is( 'open-accessibility' ) );
		$this->assertFalse( wp_style_is( 'open-accessibility' ) );
		$this->assertFalse( wp_style_is( 'open-accessibility-skip-link' ) );
		$this->assertSame( '', $this->capture_output( array( $public, 'add_skip_to_content_link' ) ) );
		$this->assertSame( '', $this->capture_output( array( $public, 'render_accessibility_widget' ) ) );
		$this->assertSame( '', Open_Accessibility_Shortcode::render() );
		$this->assertTrue( Open_Accessibility_Utils::audits_enabled() );
	}

	public function test_mode_switch_keeps_individual_options_and_stops_scan() {
		delete_option( 'open_accessibility_mode' );
		$this->assertTrue( Open_Accessibility_Utils::visitor_tools_enabled() );
		$this->assertTrue( Open_Accessibility_Utils::audits_enabled() );
		$original = array( 'disable_widget' => 1, 'enable_editor_audit' => 0 );
		update_option( self::OPTION, $original );
		Open_Accessibility_Scanner::set_progress( array( 'running' => true ) );
		update_option( 'open_accessibility_mode', 'widget' );
		$this->assertFalse( Open_Accessibility_Utils::audits_enabled() );
		$this->assertEmpty( Open_Accessibility_Scanner::get_progress()['running'] );
		update_option( 'open_accessibility_mode', 'both' );
		$this->assertSame( $original, get_option( self::OPTION ) );
		$this->assertSame( 'both', Open_Accessibility_Utils::sanitize_mode( array() ) );
	}
}
