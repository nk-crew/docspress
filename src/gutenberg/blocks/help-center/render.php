<?php
/**
 * Render the help center block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( doing_filter( 'the_content' ) ) {
    return;
}

$docspress_context = DocsPress_Help_Center::get_context();

// A theme that overrides the 2.x PHP templates keeps them in its block templates too.
if ( DocsPress_Template_Loader::uses_legacy_templates() && ! wp_is_serving_rest_request() ) {
    if ( 'home' === $docspress_context['view'] ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
        echo DocsPress_Gutenberg::gutenberg_archive_block_render_callback();
        return;
    }

    if ( in_array( $docspress_context['view'], array( 'documentation', 'article' ), true ) ) {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
        echo DocsPress_Gutenberg::gutenberg_single_block_render_callback();
        return;
    }
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo DocsPress_Help_Center_View::render( $attributes );
