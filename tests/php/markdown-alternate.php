<?php
/**
 * Markdown Alternate handoff in an isolated WordPress request.
 *
 * @package docspress
 */

// phpcs:disable

namespace MarkdownAlternate;

class PostTypeSupport {
    public static function should_skip_noindexed( \WP_Post $post ): bool {
        return apply_filters( 'markdown_alternate_skip_noindexed', false, $post )
            && '1' === get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
    }
}

use \DocsPress_Help_Center_View;
use \DocsPress_Markdown;
use \WP_Query;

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

docspress_test( 'Article HTML varies on Accept when Markdown Alternate handles negotiation', function () {
    $article = docspress_doc( 'Alternate cache article', docspress_doc( 'Alternate cache manual' ) );
    $_SERVER['REQUEST_URI'] = wp_parse_url( get_permalink( $article ), PHP_URL_PATH );
    $_SERVER['HTTP_ACCEPT'] = 'text/html';
    $GLOBALS['wp']->parse_request();
    $GLOBALS['wp_query'] = new WP_Query( $GLOBALS['wp']->query_vars );
    docspress_same( $article, get_queried_object_id(), 'WordPress resolves the HTML article' );

    $cases = array(
        array( array( 'Vary' => 'Accept-Encoding' ), 'Accept-Encoding, Accept' ),
        array( array( 'vary' => 'Origin' ), 'Origin, Accept' ),
        array( array( 'vary' => 'Origin, accept', 'Vary' => 'origin, Accept-Encoding' ), 'Origin, accept, Accept-Encoding' ),
    );
    foreach ( $cases as list( $existing, $expected ) ) {
        $headers = apply_filters( 'wp_headers', $existing, $GLOBALS['wp'] );
        docspress_same( array( 'Vary' => $expected ), $headers, 'The HTML response preserves each Vary token once' );
    }
    unset( $_SERVER['HTTP_ACCEPT'] );
} );

docspress_test( 'Plain permalink negotiation skips articles excluded by Markdown Alternate', function () {
    global $wp_rewrite;

    $article = docspress_doc( 'Alternate plain article', docspress_doc( 'Alternate plain manual' ) );
    update_post_meta( $article, '_yoast_wpseo_meta-robots-noindex', '1' );
    $permalink_structure = $wp_rewrite->permalink_structure;
    $query = $GLOBALS['wp_query'];
    $server = $_SERVER;
    $redirect = null;
    $capture = static function ( $url, $status ) use ( &$redirect ) {
        $redirect = array( $status, $url );
        return false;
    };

    $wp_rewrite->permalink_structure = '';
    $GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'docs', 'p' => $article ) );
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['HTTP_ACCEPT'] = 'text/markdown';
    add_filter( 'markdown_alternate_skip_noindexed', '__return_true' );
    add_filter( 'wp_redirect', $capture, 10, 2 );
    try {
        do_action( 'template_redirect' );
        docspress_same( null, $redirect, 'No Markdown redirect is sent for the excluded article' );
    } finally {
        remove_filter( 'wp_redirect', $capture );
        remove_filter( 'markdown_alternate_skip_noindexed', '__return_true' );
        $_SERVER = $server;
        $GLOBALS['wp_query'] = $query;
        $wp_rewrite->permalink_structure = $permalink_structure;
    }
} );

docspress_test( 'The reader omits Markdown actions for an article excluded by Markdown Alternate', function () {
    $article = docspress_doc( 'Alternate noindex article', docspress_doc( 'Alternate noindex manual' ) );
    update_post_meta( $article, '_yoast_wpseo_meta-robots-noindex', '1' );
    $post = get_post( $article );
    docspress_assert( str_contains( DocsPress_Help_Center_View::copy_page( $post ), 'data-markdown-url=' ), 'The Markdown actions appear with the default provider setting' );

    add_filter( 'markdown_alternate_skip_noindexed', '__return_true' );
    try {
        docspress_same( '', DocsPress_Help_Center_View::copy_page( $post ), 'The Markdown actions disappear when the provider excludes the article' );
    } finally {
        remove_filter( 'markdown_alternate_skip_noindexed', '__return_true' );
    }
} );
