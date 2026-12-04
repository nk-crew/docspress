<?php
/**
 * Render the article navigation block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_context = DocsPress_Help_Center::get_context();

$docspress_html = $docspress_context['documentation']
    ? DocsPress_Gutenberg::part( DocsPress_Help_Center_View::nav( $docspress_context['documentation']->ID, $docspress_context, $attributes['linkCollections'] ) )
    : '';

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo $docspress_html;
