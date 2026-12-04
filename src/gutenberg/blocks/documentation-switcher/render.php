<?php
/**
 * Render the documentation switcher block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo $docspress_context['documentation'] ? DocsPress_Gutenberg::part( DocsPress_Help_Center_View::switcher( $docspress_context['documentation'] ) ) : '';
