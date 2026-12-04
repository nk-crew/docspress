<?php
/**
 * Render the documentation sidebar block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

if ( ! $docspress_context['documentation'] ) {
    return;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo DocsPress_Gutenberg::part( DocsPress_Help_Center_View::sidebar_block( $docspress_context ) );
