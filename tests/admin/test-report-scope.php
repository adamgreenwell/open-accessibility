<?php
/** Report configuration, effective scope and cached findings. */
class Test_OA_Report_Scope extends OA_TestCase {
	public function test_product_descriptions_are_opt_in_and_old_results_leave_the_report() {
		register_post_type( 'product', array( 'public' => true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		try {
			$id = self::factory()->post->create( array(
				'post_type' => 'product',
				'post_status' => 'publish',
				'post_content' => '<!-- wp:heading --><h2></h2><!-- /wp:heading -->',
			) );
			$this->assertSame( array( 'post', 'page' ), Open_Accessibility_Scanner::get_post_types() );
			$this->assertNotContains( $id, Open_Accessibility_Scanner::get_batch( 0 ) );
			$scope = Open_Accessibility_Admin::sanitize_scope( array( 'product', 'attachment', 'unknown', array() ) );
			$this->assertSame( array( 'product' ), $scope );
			update_option( 'open_accessibility_scope', $scope );
			Open_Accessibility_Scanner::scan_all();
			$this->assertSame( $id, Open_Accessibility_Scanner::get_report()[0]['post_id'] );
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$this->assertEmpty( Open_Accessibility_Scanner::get_report() );
			$this->assertEmpty( Open_Accessibility_Admin::scope_choices() );
			$this->assertSame( $scope, Open_Accessibility_Admin::sanitize_scope( array( 'post' ) ) );
			wp_set_current_user( 0 );
			Open_Accessibility_Scanner::set_progress( array( 'running' => true ) );
			update_option( 'open_accessibility_scope', array() );
			$this->assertEmpty( Open_Accessibility_Scanner::get_report() );
			$this->assertSame( 0, Open_Accessibility_Scanner::get_totals()['findings'] );
			$this->assertFalse( Open_Accessibility_Scanner::get_progress()['running'] );
		} finally {
			unregister_post_type( 'product' );
		}
	}

	public function test_site_filter_receives_the_selection_and_missing_types_are_ignored() {
		update_option( 'open_accessibility_scope', array( 'page', 'retired' ) );
		add_filter( 'open_accessibility_report_post_types', function ( $types ) {
			$this->assertSame( array( 'page' ), $types );
			return array( 'post', 'post', 'retired' );
		} );
		$this->assertSame( array( 'post' ), Open_Accessibility_Scanner::get_post_types() );
	}
}
