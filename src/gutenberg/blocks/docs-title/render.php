<?php
/**
 * Render the docs title block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo doing_filter( 'the_content' ) ? '' : DocsPress_Gutenberg::part( DocsPress_Help_Center_View::docs_title() );
