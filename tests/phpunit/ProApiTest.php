<?php
/**
 * What DocsPress Pro calls in this plugin. Pro ships a copy of it and runs no tests on a pull request here,
 * so a renamed method would break Pro only at its next release. Change Pro first, then this list.
 *
 * @package docspress
 */

// phpcs:disable

class ProApiTest extends DocsPress_TestCase {
	const METHODS = array(
		'DocsPress_Help_Center'          => array( 'article_url', 'get_content', 'get_context', 'get_documentation_ids', 'get_reading_order', 'is_docs_home', 'is_docs_search', 'is_documentation' ),
		'DocsPress_Help_Center_View'     => array( 'docs_home_url', 'icon' ),
		'DocsPress_Lock'                 => array( 'acquire', 'release' ),
		'DocsPress_Markdown'             => array( 'is_public' ),
		'DocsPress_Search'               => array( 'documentation_ids', 'find', 'matches', 'normalize', 'pattern', 'score', 'weights', 'words' ),
		'DocsPress_Single_Documentation' => array( 'deactivate', 'parent_id', 'public_id' ),
	);

	const CONSTANTS = array(
		'DocsPress_Block_Template_Utils::PLUGIN_SLUG',
		'DocsPress_Search::STOP',
		'DocsPress_Search::WEIGHTS',
		'DocsPress_Single_Documentation::SETTING',
	);

	public function test_everything_pro_calls_is_here() {
		$missing = array();
		foreach ( self::METHODS as $class => $methods ) {
			foreach ( $methods as $method ) {
				// A string names a method only when it is public and static.
				if ( ! is_callable( "$class::$method" ) || ! ( new ReflectionMethod( $class, $method ) )->isStatic() ) {
					$missing[] = "$class::$method()";
				}
			}
		}
		foreach ( self::CONSTANTS as $constant ) {
			if ( ! defined( $constant ) ) {
				$missing[] = $constant;
			}
		}
		if ( ! is_callable( array( docspress(), 'activation_hook' ) ) ) {
			$missing[] = 'docspress()->activation_hook()';
		}
		if ( ! has_action( 'wp_ajax_docspress_export_doc' ) ) {
			$missing[] = 'wp_ajax_docspress_export_doc';
		}

		$this->assertSame( array(), $missing );
	}
}
