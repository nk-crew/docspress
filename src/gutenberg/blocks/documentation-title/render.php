<?php
/**
 * Render the documentation title block.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_documentation = DocsPress_Help_Center::get_context()['documentation'];

if ( ! $docspress_documentation || DocsPress_Single_Documentation::id() === (int) $docspress_documentation->ID ) {
    return;
}

$docspress_view = wp_json_file_decode( __DIR__ . '/view.json', array( 'associative' => true ) );

$docspress_html = sprintf(
    '<%1$s class="%2$s">%3$s</%1$s>',
    tag_escape( $docspress_view['tag'] ),
    esc_attr( $docspress_view['className'] ),
    esc_html( get_the_title( $docspress_documentation ) )
);

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The view escapes its values when building the markup.
echo DocsPress_Gutenberg::part( $docspress_html );
