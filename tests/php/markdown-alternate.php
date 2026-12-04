<?php
/**
 * Markdown Alternate handoff in an isolated WordPress request.
 *
 * @package docspress
 */

// phpcs:disable

define( 'MARKDOWN_ALTERNATE_FILE', '/wordpress/wp-content/plugins/markdown-alternate/markdown-alternate.php' );

docspress_test( 'Markdown Alternate takes over the public docs response and HTML discovery', function () {
    $root = docspress_doc( 'Alternate Manual' );
    $article = docspress_doc( 'Alternate Public', $root );
    $protected = docspress_doc( 'Alternate Protected', $root );
    wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
    flush_rewrite_rules( false );

    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI']    = '/docs/alternate-manual/alternate-public.md';
    $GLOBALS['wp']->parse_request();
    $GLOBALS['wp_query'] = new WP_Query( $GLOBALS['wp']->query_vars );
    do_action( 'wp', $GLOBALS['wp'] );

    docspress_same( $article, get_queried_object_id(), 'WordPress resolves the article for Markdown Alternate' );
    docspress_same( '1', get_query_var( 'markdown_request' ), 'Markdown Alternate receives its explicit request selector' );
    docspress_same( array( 'post', 'page', 'docs' ), apply_filters( 'markdown_alternate_supported_post_types', array( 'post', 'page' ) ), 'Markdown Alternate can serve public docs' );
    ob_start();
    DocsPress_Markdown::discovery_link();
    docspress_same( '', ob_get_clean(), 'only Markdown Alternate advertises the URL' );

    $GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'docs', 'p' => $protected ) );
    docspress_same( array( 'post', 'page' ), apply_filters( 'markdown_alternate_supported_post_types', array( 'post', 'page', 'docs' ) ), 'Markdown Alternate cannot serve a password-protected doc' );
} );
