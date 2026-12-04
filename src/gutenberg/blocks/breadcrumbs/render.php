<?php
/**
 * Render the breadcrumbs block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo DocsPress_Gutenberg::part( DocsPress_Help_Center_View::breadcrumbs( DocsPress_Help_Center::get_context() ) );
