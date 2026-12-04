<?php
/**
 * Render the copy page block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo 'article' === $docspress_context['view'] ? DocsPress_Gutenberg::part( DocsPress_Help_Center_View::copy_page( $docspress_context['post'] ) ) : '';
