<?php
/**
 * Render the archive block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo DocsPress_Gutenberg::gutenberg_archive_block_render_callback();
