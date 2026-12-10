<?php
/**
 * Translations of the scripts from a WordPress.org language pack.
 *
 * @package docspress
 */

// phpcs:disable

class ScriptTranslationsTest extends DocsPress_TestCase {
	private static function load_docs_app() {
		( new ReflectionClass( DocsPress_Admin::class ) )->newInstanceWithoutConstructor()->admin_scripts( 'toplevel_page_docspress' );
	}

	private static function load_article_editor() {
		$GLOBALS['post'] = get_post( self::doc( 'Article' ) );
		( new ReflectionClass( DocsPress_Gutenberg::class ) )->newInstanceWithoutConstructor()->enqueue_block_editor_assets();
	}

	/**
	 * WordPress.org names the file of a script after its path in the plugin.
	 *
	 * @dataProvider scripts
	 */
	public function test_a_script_loads_its_strings_from_the_language_pack( $handle, $load, $path ) {
		wp_set_current_user( self::ADMIN_ID );
		self::$load();

		$file = WP_LANG_DIR . '/plugins/docspress-de_DE-' . md5( $path ) . '.json';
		wp_mkdir_p( dirname( $file ) );
		file_put_contents( $file, '{"locale_data":{"messages":{"Example":["Beispiel"]}}}' );
		$german = static fn () => 'de_DE';
		add_filter( 'pre_determine_locale', $german );
		try {
			$this->assertStringContainsString( 'Beispiel', (string) wp_scripts()->print_translations( $handle, false ) );
		} finally {
			unlink( $file );
			remove_filter( 'pre_determine_locale', $german );
			wp_dequeue_script( $handle );
			unset( $GLOBALS['post'] );
			wp_set_current_user( 0 );
		}
	}

	public static function scripts() {
		return array(
			'Docs app'                 => array( 'docspress-manager', 'load_docs_app', 'build/assets/admin/js/manager.js' ),
			'blocks'                   => array( 'docspress-help-center-editor', 'load_article_editor', 'build/gutenberg/blocks/help-center/script.js' ),
			'article settings sidebar' => array( 'docspress-page-options', 'load_article_editor', 'build/gutenberg/page-options/script.js' ),
		);
	}
}
