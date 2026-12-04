<?php
/**
 * Render the search block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

if ( 'none' === $docspress_context['view'] || ( $attributes['requireDocumentation'] && ! $docspress_context['documentation'] ) ) {
    return;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo DocsPress_Gutenberg::part( DocsPress_Help_Center_View::search_field( $docspress_context['documentation'], $attributes['compact'] ? 'small' : 'large' ) );
