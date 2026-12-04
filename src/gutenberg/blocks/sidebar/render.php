<?php
/**
 * Render the sidebar block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

$docspress_html = 'none' !== $docspress_context['view'] && '' !== trim( $content )
    ? DocsPress_Gutenberg::part( DocsPress_Help_Center_View::composed_sidebar( $docspress_context['documentation'], $content ) )
    : '';

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo $docspress_html;
