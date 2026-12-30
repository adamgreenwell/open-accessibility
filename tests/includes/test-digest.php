<?php
class Test_OA_Digest extends OA_TestCase {
	public function test_validate_all_addresses() {
		$this->assertFalse( Open_Accessibility_Digest::validate( 'bad, team@example.org' ) );
		$this->assertFalse( Open_Accessibility_Digest::validate( '' ) );
		$this->assertSame( array( 'team@example.org' ), Open_Accessibility_Digest::validate( "team@example.org\nTEAM@example.org" ) );
	}

	public function test_only_completed_changes_and_retry_only_failed_recipient() {
		$calls = array();
		add_filter( 'pre_wp_mail', function ( $result, $args ) use ( &$calls ) {
			$calls[] = $args['to'];
			$this->assertStringNotContainsString( 'Confidential', $args['message'] );
			$this->assertStringContainsString( 'admin.php?page=open-accessibility-report', $args['message'] );
			return 'a@example.org' === $args['to'];
		}, 10, 2 );
		$id = self::factory()->post->create( array( 'post_title' => 'Confidential' ) );
		update_option( Open_Accessibility_Digest::OPTION, array( 'a@example.org', 'b@example.org' ) );
		Open_Accessibility_Report::start_scan();
		Open_Accessibility_Report::start_scan();
		$this->assertEmpty( $calls );
		wp_update_post( array( 'ID' => $id, 'post_content' => '<!-- wp:heading --><h2></h2><!-- /wp:heading -->' ) );
		Open_Accessibility_Report::start_scan();
		$this->assertNotFalse( wp_next_scheduled( Open_Accessibility_Digest::RETRY ) );
		Open_Accessibility_Digest::deliver( Open_Accessibility_History::rows()[0] );
		Open_Accessibility_Digest::retry();
		Open_Accessibility_Digest::retry();
		$this->assertSame( array( 'a@example.org', 'b@example.org', 'b@example.org' ), $calls );
		delete_option( Open_Accessibility_Digest::OPTION );
		wp_update_post( array( 'ID' => $id, 'post_content' => 'Fixed' ) );
		Open_Accessibility_Report::start_scan();
		$this->assertCount( 3, $calls );
	}
}
