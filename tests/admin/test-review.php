<?php
class Test_OA_Review extends OA_TestCase {
	public function test_decisions_are_dated_separate_and_require_fresh_review() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$reader = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		$bad = '<!-- wp:heading --><h2></h2><!-- /wp:heading -->';
		$id = self::factory()->post->create( array( 'post_content' => $bad ) );
		wp_set_current_user( $admin );
		Open_Accessibility_Scanner::scan_post( $id );
		$entries = Open_Accessibility_Review::entries( $id );
		$key = array_key_first( $entries );
		$hash = $entries[ $key ]['hash'];
		$this->assertFalse( Open_Accessibility_Review::record( $id, $key, $hash, 'verified', 0, 'Not fixed', 0 ) );
		$this->assertFalse( Open_Accessibility_Review::record( $id, $key, $hash, 'open', $reader, '', 0 ) );
		$this->assertFalse( Open_Accessibility_Review::record( $id, $key, $hash, 'exception', $admin, '', 0 ) );
		wp_set_current_user( $reader );
		$this->assertEmpty( Open_Accessibility_Review::entries( $id ) );
		$this->assertFalse( Open_Accessibility_Review::record( $id, $key, $hash, 'open', 0, '', 0 ) );
		wp_set_current_user( $admin );
		$this->assertTrue( (bool) Open_Accessibility_Review::record( $id, $key, $hash, 'exception', $admin, 'Documented', 0 ) );
		$this->assertSame( 1, Open_Accessibility_Scanner::get_totals()['findings'] );
		$this->assertFalse( Open_Accessibility_Review::record( $id, $key, $hash, 'open', 0, '', 0 ) );
		$this->assertTrue( Open_Accessibility_Review::record( $id, $key, $hash, 'open', 0, '', 1 ) );
		$this->assertTrue( Open_Accessibility_Review::record( $id, $key, $hash, 'reviewed', $admin, 'Checked', 2 ) );
		wp_update_post( array( 'ID' => $id, 'post_content' => 'Corrected' ) );
		$this->assertFalse( Open_Accessibility_Review::record( $id, $key, $hash, 'verified', $admin, 'Stale', 3 ) );
		Open_Accessibility_Scanner::scan_post( $id );
		$entry = Open_Accessibility_Review::entries( $id )[ $key ];
		$this->assertSame( 'stale', $entry['state'] );
		$this->assertTrue( Open_Accessibility_Review::record( $id, $key, $entry['hash'], 'verified', $admin, 'Rechecked', 3 ) );
		$entry = Open_Accessibility_Review::entries( $id )[ $key ];
		$this->assertSame( 'verified', $entry['state'] );
		$this->assertCount( 4, $entry['log'] );
		$this->assertSame( $admin, $entry['log'][0]['actor'] );
		$this->assertGreaterThan( 0, $entry['log'][0]['time'] );
	}
}
