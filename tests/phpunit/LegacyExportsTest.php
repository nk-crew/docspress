<?php
/**
 * Legacy HTML export cleanup tests.
 *
 * @package docspress
 */

// phpcs:disable

class LegacyExportsTest extends DocsPress_TestCase {
	public static function set_up_before_class() {
		parent::set_up_before_class();
		require_once ABSPATH . 'wp-admin/includes/template.php';
	}

	public function test_an_administrator_can_retire_a_verified_legacy_export_without_deleting_unrelated_files() {
		$class = WP_PLUGIN_DIR . '/docspress/includes/admin/class-legacy-exports.php';
		$this->assertTrue( file_exists( $class ), 'legacy export cleanup is available' );
		if ( ! file_exists( $class ) ) {
			return;
		}
		require_once $class;
		$base = wp_get_upload_dir()['basedir'] . '/docspress-export';
		wp_mkdir_p( $base . '/manual/assets' );
		$index = '<html><head><link id="docspress-css" href="https://cdn.example.test/renamed/plugins/docspress/style.css" rel="stylesheet"></head><body><a href="1..html">Draft</a></body></html>';
		$files = array( 'index.html' => $index, '1..html' => 'Draft body', 'assets/article.css' => 'body{}', 'assets/bundle.zip' => 'Asset fixture', 'assets/changed.css' => 'content:original' );
		$zip = new ZipArchive();
		$zip->open( $base . '/manual.zip', ZipArchive::CREATE );
		foreach ( $files as $name => $content ) {
			$zip->addFromString( $name, $content );
			file_put_contents( $base . '/manual/' . $name, $content );
		}
		$zip->addFromString( '../unrelated.html', $index );
		$zip->addFromString( 'assets/previous-attempt/gone.css', 'gone' );
		wp_mkdir_p( $base . '/manual/assets/previous-attempt' );
		$zip->close();
		file_put_contents( $base . '/manual/assets/changed.css', 'content:modified' );
		file_put_contents( $base . '/unrelated.html', $index );
		file_put_contents( $base . '/manual/unrelated.txt', 'Keep this file.' );
		$zip = new ZipArchive();
		$zip->open( $base . '/unrelated.zip', ZipArchive::CREATE );
		$zip->addFromString( 'index.html', '<html><head><link id="docspress-css" href="https://site.example.test/plugins/docspress/style.css" rel="stylesheet"></head><body>Browser-saved documentation.</body></html>' );
		$zip->close();
		$zip = new ZipArchive();
		$zip->open( $base . '/.zip', ZipArchive::CREATE );
		$draft = '<html><head><link href="./assets/plugins/docspress/assets/css/style.min.css" rel="stylesheet"></head><body>Draft</body></html>';
		$zip->addFromString( '1..html', $draft );
		$zip->close();
		file_put_contents( $base . '/1..html', $draft );
		wp_mkdir_p( $base . '/abandoned' );
		wp_mkdir_p( $base . '/unrelated' );
		file_put_contents( $base . '/abandoned/index.html', $index );
		wp_set_current_user( 1 );
		try {
			$page = new DocsPress_Legacy_Exports();
			ob_start();
			try {
				$page->render_page();
				$markup = ob_get_contents();
			} finally {
				ob_end_clean();
			}
			$this->assertTrue( str_contains( $markup, 'manual.zip' ), 'the verified archive is listed' );
			$this->assertTrue( ! str_contains( $markup, 'unrelated.zip</a>' ), 'an unrelated ZIP has no delete form' );
			$this->assertTrue( str_contains( $markup, '<li>abandoned</li>' ), 'an unpacked-only export needs manual review' );
			$this->assertTrue( str_contains( $markup, '<li>unrelated</li>' ), 'an unverified ZIP does not hide its unpacked folder' );
			$this->assertTrue( ! str_contains( $markup, '<li>1..html</li>' ), 'a page covered by the slugless ZIP is not listed as unverified' );
			wp_set_current_user( self::user( 'editor' ) );
			$this->assertSame( false, DocsPress_Legacy_Exports::retire( 'manual' ), 'an editor cannot retire the verified export' );
			$this->assertTrue( file_exists( $base . '/manual.zip' ), 'merely listing the archive does not remove it' );
			wp_set_current_user( 1 );
			$this->assertSame( false, DocsPress_Legacy_Exports::retire( '../manual' ), 'an archive name cannot contain a path' );
			$this->assertSame( false, DocsPress_Legacy_Exports::retire( 'manual' ), 'a mismatched mirror prevents retirement' );
			$this->assertTrue( file_exists( $base . '/manual.zip' ), 'the original ZIP remains available for another attempt' );
			$this->assertTrue( file_exists( $base . '/manual/index.html' ), 'no verified mirror file is deleted when another file differs' );
			file_put_contents( $base . '/manual/assets/changed.css', $files['assets/changed.css'] );
			$this->assertSame( true, DocsPress_Legacy_Exports::retire( 'manual' ), 'an administrator can retire the verified export' );
			foreach ( array( '/manual.zip', '/manual/index.html', '/manual/1..html', '/manual/assets/article.css', '/manual/assets/bundle.zip', '/manual/assets/changed.css' ) as $file ) {
				$this->assertTrue( ! file_exists( $base . $file ), "$file no longer has a public copy" );
			}
			$this->assertTrue( ! is_dir( $base . '/manual/assets/previous-attempt' ), 'retry also removes directories left empty by an earlier attempt' );
			$this->assertSame( true, DocsPress_Legacy_Exports::retire( '' ), 'the slugless archive is recognized by its numbered article page' );
			$this->assertTrue( ! file_exists( $base . '/.zip' ) && ! file_exists( $base . '/1..html' ), 'the verified slugless copies are removed from the export root' );
			foreach ( array( '/abandoned/index.html', '/manual/unrelated.txt', '/unrelated.zip', '/unrelated.html' ) as $file ) {
				$this->assertTrue( file_exists( $base . $file ), "$file remains untouched" );
			}
		} finally {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $item ) {
				$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
			}
			rmdir( $base );
			wp_set_current_user( 0 );
		}
	}

	public function test_the_notice_shows_only_on_docspress_screens() {
		require_once WP_PLUGIN_DIR . '/docspress/includes/admin/class-legacy-exports.php';
		$base = wp_get_upload_dir()['basedir'] . '/docspress-export';
		wp_mkdir_p( $base );
		file_put_contents( $base . '/manual.zip', 'x' );
		wp_set_current_user( 1 );
		$page = new DocsPress_Legacy_Exports();
		$show = static function () use ( $page ) {
			delete_transient( 'docspress_legacy_exports_present' );
			ob_start();
			$page->notice();
			return ob_get_clean();
		};
		try {
			set_current_screen( 'edit-docs' );
			$this->assertStringContainsString( 'tools.php?page=docspress-legacy-exports', $show(), 'shows on the docs list' );
			set_current_screen( 'dashboard' );
			$this->assertSame( '', $show(), 'silent on an unrelated screen' );
			$cleanup     = WP_Screen::get( 'tools_page_docspress-legacy-exports' );
			$GLOBALS['current_screen'] = $cleanup;
			$this->assertSame( '', $show(), 'silent on the cleanup page itself' );
		} finally {
			unlink( $base . '/manual.zip' );
			rmdir( $base );
			delete_transient( 'docspress_legacy_exports_present' );
			set_current_screen( 'front' );
			wp_set_current_user( 0 );
		}
	}
}
