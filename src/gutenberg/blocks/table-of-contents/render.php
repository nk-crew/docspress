<?php
/**
 * Render the table of contents block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

if ( 'article' !== $docspress_context['view'] || doing_filter( 'the_content' ) ) {
    return;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo DocsPress_Gutenberg::part( DocsPress_Help_Center_View::table_of_contents( $docspress_context['post'], empty( $attributes['collapsible'] ) ? 'aside' : 'details' ) );
