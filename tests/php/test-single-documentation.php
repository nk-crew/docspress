<?php
/**
 * Single documentation routes and reader surfaces in WordPress.
 *
 * @package docspress
 */

// phpcs:disable

docspress_test(
    'single documentation shortens its routes and redirects from the stored hierarchy',
    function () {
        $root       = docspress_doc( 'Single Manual' );
        $collection = docspress_doc( 'Single Start', $root );
        $article    = docspress_doc( 'Single Install', $collection );
        $second     = docspress_doc( 'Second Manual' );
        $legacy     = docspress_doc( 'Other Article', docspress_doc( 'Other Start', $second ) );
        $options    = get_option( 'docspress_v3_settings', array() );
        $structure  = get_option( 'permalink_structure' );
        $old_query  = $GLOBALS['wp_query'];
        $old_server = $_SERVER;
        $redirect   = null;
        $capture    = static function ( $location, $status ) use ( &$redirect ) {
            $redirect = array( $location, $status );
            return false;
        };

        try {
            update_option( 'permalink_structure', '/%postname%/' );
            $GLOBALS['wp_rewrite']->init();
            docspress()->register_post_type();
            $old_url = home_url( '/docs/single-manual/single-start/single-install/' );
            $new_url = home_url( '/docs/single-start/single-install/' );
            $legacy_url = home_url( '/docs/second-manual/other-start/other-article/' );

            docspress_same( $old_url, get_permalink( $article ), 'single existing documentation starts with nested links' );
            docspress_same( $legacy_url, get_permalink( $legacy ), '2.x keeps its nested links' );

            update_option( 'docspress_v3_settings', array_merge( $options, array( 'single_documentation_id' => $root ) ) );
            docspress_same( $new_url, get_permalink( $article ), 'opted-in article publishes the short permalink' );
            docspress_same( $legacy_url, get_permalink( $legacy ), 'other documentation keeps its URL' );

            $query = apply_filters( 'request', array( 'docs' => 'single-start/single-install', 'name' => 'single-start/single-install', 'post_type' => 'docs' ) );
            $GLOBALS['wp_query'] = new WP_Query( $query );
            docspress_same( $article, get_queried_object_id(), 'WordPress resolves the short route to the article' );

            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI']    = wp_parse_url( $old_url, PHP_URL_PATH ) . '?docspress_format=markdown';
            add_filter( 'wp_redirect', $capture, 10, 2 );
            DocsPress_Single_Documentation::redirect();
            docspress_same( array( $new_url . '?docspress_format=markdown', 301 ), $redirect, 'old URLs redirect before Markdown and preserve the query string' );

            $redirect = null;
            $_SERVER['REQUEST_URI'] = wp_parse_url( $new_url, PHP_URL_PATH );
            DocsPress_Single_Documentation::redirect();
            docspress_same( null, $redirect, 'canonical article URL does not redirect' );

            $collision = docspress_doc( 'Single Start' );
            docspress_same( home_url( '/docs/single-manual/single-start/' ), get_permalink( $collection ), 'existing root URL takes precedence over a short collection URL' );
            $query = apply_filters( 'request', array( 'docs' => 'single-start', 'name' => 'single-start', 'post_type' => 'docs' ) );
            docspress_same( $collision, ( new WP_Query( $query ) )->get_queried_object_id(), 'colliding route still resolves to its owner' );

            update_option( 'docspress_v3_settings', $options );
            docspress_same( $old_url, get_permalink( $article ), 'disabling short URLs restores the original permalink' );
        } finally {
            remove_filter( 'wp_redirect', $capture, 10 );
            $_SERVER = $old_server;
            $GLOBALS['wp_query'] = $old_query;
            update_option( 'docspress_v3_settings', $options );
            update_option( 'permalink_structure', $structure );
            $GLOBALS['wp_rewrite']->init();
            docspress()->register_post_type();
        }
    }
);

docspress_test(
    'the enabled layout starts with linked collections and keeps nonpublic articles out of search and navigation',
    function () {
        $root       = docspress_doc( 'Hidden Manual Title' );
        $collection = docspress_doc( 'New Collection', $root );
        $empty      = docspress_doc( 'Empty Collection', $root );
        $article    = docspress_doc( 'Manual Needle', $collection );
        docspress_doc( 'Manual Needle Draft', $collection, 0, 'draft' );
        docspress_doc( 'Manual Needle Private', $collection, 0, 'private' );
        $protected = docspress_doc( 'Manual Needle Protected', $collection );
        wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
        docspress_doc( 'Manual Needle Outside', docspress_doc( 'Outside Documentation' ) );
        $options = get_option( 'docspress_v3_settings', array() );

        try {
            update_option( 'docspress_v3_settings', array_merge( $options, array( 'single_documentation_id' => $root ) ) );
            $context = DocsPress_Help_Center::context_for_post( $article );
            $crumbs  = DocsPress_Help_Center_View::breadcrumbs( $context );
            $sidebar = DocsPress_Help_Center_View::sidebar( $context );
            $home    = DocsPress_Help_Center_View::documentation_index();

            docspress_same( 1, substr_count( $crumbs, 'itemprop="name"' ), 'article breadcrumbs have one collection crumb' );
            docspress_assert( str_contains( $crumbs, '>New Collection<' ), 'the first crumb is the collection' );
            docspress_assert( ! str_contains( $sidebar, 'Hidden Manual Title' ), 'the sidebar excludes the documentation title' );
            docspress_assert( str_contains( $sidebar, 'docspress-search-open' ), 'the sidebar keeps search' );
            docspress_assert( str_contains( $home, 'href="' . esc_url( get_permalink( $empty ) ) . '">Empty Collection</a>' ), 'the docs home links even to an empty collection' );
            docspress_assert( ! str_contains( $sidebar, 'Manual Needle Protected' ), 'protected article does not appear in sidebar' );

            $groups = DocsPress_Search::find( 'Manual Needle' );
            docspress_same( array( $article ), wp_list_pluck( $groups[0]['items'] ?? array(), 'id' ), 'search finds only the public article in this documentation' );
            $ability = DocsPress_Abilities::read( array( 'id' => $article ) );
            docspress_same( get_permalink( $article ), $ability['url'] ?? '', 'article ability returns the canonical URL' );
            docspress_assert( is_wp_error( DocsPress_Abilities::read( array( 'id' => $protected ) ) ), 'ability cannot read the protected article' );
        } finally {
            update_option( 'docspress_v3_settings', $options );
            DocsPress_Help_Center::forget();
        }
    }
);
