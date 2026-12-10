<?php
/**
 * Markdown Alternate handoff in an isolated WordPress request.
 *
 * @package docspress
 */

// phpcs:disable

/**
 * Markdown Alternate announces itself with a constant, so each test gets a process of its own.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class MarkdownAlternateTest extends DocsPress_TestCase {
    public function set_up() {
        parent::set_up();
        require_once __DIR__ . '/fixtures/markdown-alternate.php';
    }

    public function test_markdown_alternate_takes_over_the_public_docs_response_and_html_discovery() {
        $root = self::doc( 'Alternate Manual' );
        $article = self::doc( 'Alternate Public', $root );
        $protected = self::doc( 'Alternate Protected', $root );
        wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
        flush_rewrite_rules( false );

        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI']    = '/docs/alternate-manual/alternate-public.md';
        $GLOBALS['wp']->parse_request();
        $GLOBALS['wp_query'] = new WP_Query( $GLOBALS['wp']->query_vars );
        do_action( 'wp', $GLOBALS['wp'] );

        $this->assertSame( $article, get_queried_object_id(), 'WordPress resolves the article for Markdown Alternate' );
        $this->assertSame( '1', get_query_var( 'markdown_request' ), 'Markdown Alternate receives its explicit request selector' );
        $this->assertSame( array( 'post', 'page', 'docs' ), apply_filters( 'markdown_alternate_supported_post_types', array( 'post', 'page' ) ), 'Markdown Alternate can serve public docs' );
        ob_start();
        DocsPress_Markdown::discovery_link();
        $this->assertSame( '', ob_get_clean(), 'only Markdown Alternate advertises the URL' );

        $GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'docs', 'p' => $protected ) );
        $this->assertSame( array( 'post', 'page' ), apply_filters( 'markdown_alternate_supported_post_types', array( 'post', 'page', 'docs' ) ), 'Markdown Alternate cannot serve a password-protected doc' );
    }

    public function test_article_html_varies_on_accept_when_markdown_alternate_handles_negotiation() {
        $article = self::doc( 'Alternate cache article', self::doc( 'Alternate cache manual' ) );
        $_SERVER['REQUEST_URI'] = wp_parse_url( get_permalink( $article ), PHP_URL_PATH );
        $_SERVER['HTTP_ACCEPT'] = 'text/html';
        $GLOBALS['wp']->parse_request();
        $GLOBALS['wp_query'] = new WP_Query( $GLOBALS['wp']->query_vars );
        $this->assertSame( $article, get_queried_object_id(), 'WordPress resolves the HTML article' );

        $cases = array(
            array( array( 'Vary' => 'Accept-Encoding' ), 'Accept-Encoding, Accept' ),
            array( array( 'vary' => 'Origin' ), 'Origin, Accept' ),
            array( array( 'vary' => 'Origin, accept', 'Vary' => 'origin, Accept-Encoding' ), 'Origin, accept, Accept-Encoding' ),
        );
        foreach ( $cases as list( $existing, $expected ) ) {
            $headers = apply_filters( 'wp_headers', $existing, $GLOBALS['wp'] );
            $this->assertSame( array( 'Vary' => $expected ), $headers, 'The HTML response preserves each Vary token once' );
        }
        unset( $_SERVER['HTTP_ACCEPT'] );
    }

    public function test_plain_permalink_negotiation_skips_articles_excluded_by_markdown_alternate() {
        global $wp_rewrite;

        $article = self::doc( 'Alternate plain article', self::doc( 'Alternate plain manual' ) );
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
        $_SERVER['REQUEST_URI'] = wp_make_link_relative( get_permalink( $article ) );
        $GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'docs', 'p' => $article ) );
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_ACCEPT'] = 'text/markdown';
        add_filter( 'markdown_alternate_skip_noindexed', '__return_true' );
        add_filter( 'wp_redirect', $capture, 10, 2 );
        try {
            do_action( 'template_redirect' );
            $this->assertSame( null, $redirect, 'No Markdown redirect is sent for the excluded article' );
        } finally {
            remove_filter( 'wp_redirect', $capture );
            remove_filter( 'markdown_alternate_skip_noindexed', '__return_true' );
            $_SERVER = $server;
            $GLOBALS['wp_query'] = $query;
            $wp_rewrite->permalink_structure = $permalink_structure;
        }
    }

    public function test_the_reader_omits_markdown_actions_for_an_article_excluded_by_markdown_alternate() {
        $article = self::doc( 'Alternate noindex article', self::doc( 'Alternate noindex manual' ) );
        update_post_meta( $article, '_yoast_wpseo_meta-robots-noindex', '1' );
        $post = get_post( $article );
        $this->assertTrue( str_contains( DocsPress_Help_Center_View::copy_page( $post ), 'data-markdown-url=' ), 'The Markdown actions appear with the default provider setting' );

        add_filter( 'markdown_alternate_skip_noindexed', '__return_true' );
        try {
            $this->assertSame( '', DocsPress_Help_Center_View::copy_page( $post ), 'The Markdown actions disappear when the provider excludes the article' );
        } finally {
            remove_filter( 'markdown_alternate_skip_noindexed', '__return_true' );
        }
    }
}
