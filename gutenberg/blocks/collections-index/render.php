<?php
/**
 * Render the collections index block.
 *
 * @package docspress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo $docspress_context['documentation'] ? DocsPress_Gutenberg::part( DocsPress_Help_Center_View::collections_index( $docspress_context['documentation'] ), $attributes ) : '';
