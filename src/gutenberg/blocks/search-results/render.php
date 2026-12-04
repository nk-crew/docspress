<?php
/**
 * Render the search results block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo 'search' === $docspress_context['view'] ? DocsPress_Gutenberg::part( DocsPress_Help_Center_View::search_results( $docspress_context ) ) : '';
