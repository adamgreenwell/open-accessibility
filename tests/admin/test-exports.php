<?php
class Test_OA_Exports extends OA_TestCase {
	public function test_export_requires_report_access_and_enabled_audits() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertFalse( Open_Accessibility_Export::allowed() );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertTrue( Open_Accessibility_Export::allowed() );
		update_option( 'open_accessibility_mode', 'widget' );
		$this->assertFalse( Open_Accessibility_Export::allowed() );
	}

	public function test_csv_protects_cells_and_preserves_unicode() {
		foreach ( array( '=1+1', " \t-2", '+2', '@formula', '＝1', "\xEF\xBB\xBF=1" ) as $value ) {
			$this->assertSame( "'" . $value, Open_Accessibility_Export::cell( $value ) );
		}
		$this->assertSame( 'Café 東京', Open_Accessibility_Export::cell( 'Café 東京' ) );
	}

	public function test_export_goes_beyond_one_page() {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::factory()->post->create_many( 105, array( 'post_content' => '<!-- wp:heading --><h2></h2><!-- /wp:heading -->' ) );
		Open_Accessibility_Scanner::scan_all();
		$file = fopen( 'php://temp', 'w+' );
		Open_Accessibility_Export::csv( $file, Open_Accessibility_Export::summary() );
		rewind( $file );
		$rows = 0;
		while ( false !== ( $row = fgetcsv( $file, 0, ',', '"', '' ) ) ) {
			$this->assertCount( 17, $row );
			$rows++;
		}
		fclose( $file );
		$this->assertSame( 107, $rows );
	}
}
