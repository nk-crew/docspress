<?php
/**
 * Core REST routes of the docs post type.
 *
 * @package docspress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Gives an article to those who can open its page.
 */
class DocsPress_REST_Docs extends WP_REST_Posts_Controller {
	/**
	 * Check the docs above an article too, as its page does.
	 *
	 * @param WP_Post $post Doc.
	 * @return bool
	 */
	public function check_read_permission( $post ) {
		return parent::check_read_permission( $post ) && DocsPress_Single_Documentation::is_open( $post );
	}
}
