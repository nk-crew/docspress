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

            $collision = docspress_doc( 'Single Start' );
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

function docspress_with_single_routes( $name, $callback ) {
    docspress_test(
        $name,
        function () use ( $callback ) {
            $options   = get_option( 'docspress_v3_settings', array() );
            $structure = get_option( 'permalink_structure' );
            $rules     = get_option( 'rewrite_rules' );
            $history   = get_option( 'docspress_used_short_urls' );
            $old_query = $GLOBALS['wp_query'];

            try {
                update_option( 'permalink_structure', '/%postname%/' );
                $GLOBALS['wp_rewrite']->init();
                docspress()->register_post_type();
                flush_rewrite_rules( false );
                $callback( $options );
            } finally {
                update_option( 'docspress_v3_settings', $options );
                if ( false === $history ) {
                    delete_option( 'docspress_used_short_urls' );
                } else {
                    update_option( 'docspress_used_short_urls', $history );
                }
                update_option( 'permalink_structure', $structure );
                update_option( 'rewrite_rules', $rules );
                $GLOBALS['wp_rewrite']->init();
                docspress()->register_post_type();
                $GLOBALS['wp_query'] = $old_query;
                DocsPress_Help_Center::forget();
            }
        }
    );
}

docspress_with_single_routes(
    'publishing and renaming top-level docs leave an existing short collection URL in place',
    function ( $options ) {
        $root       = docspress_doc( 'Slug Reservation Manual' );
        $collection = docspress_doc( 'Reserved Start', $root );
        $second     = docspress_doc( 'Reserved Extras', $root );
        update_option( 'docspress_v3_settings', array_merge( $options, array( 'single_documentation_id' => $root ) ) );

        $draft = docspress_doc( 'Reserved Start', 0, 0, 'draft' );
        wp_update_post( array( 'ID' => $draft, 'post_status' => 'publish' ) );
        $renamed = docspress_doc( 'Rename Fixture' );
        wp_update_post( array( 'ID' => $renamed, 'post_name' => 'reserved-extras' ) );

        docspress_same( home_url( '/docs/reserved-start/' ), get_permalink( $collection ), 'publication and rename preserve the collection permalink' );
        docspress_assert( 'reserved-start' !== get_post_field( 'post_name', $draft ), 'published draft receives an available slug' );
        docspress_same( home_url( '/docs/reserved-extras/' ), get_permalink( $second ), 'renaming preserves the other collection permalink' );
        docspress_assert( 'reserved-extras' !== get_post_field( 'post_name', $renamed ), 'renamed post receives an available slug' );
    }
);

docspress_with_single_routes(
    'disabling short URLs prevents WordPress from guessing a different article',
    function ( $options ) {
        $other = docspress_doc( 'Bookmark Other Manual' );
        docspress_doc( 'Bookmark Install', docspress_doc( 'Bookmark Extras', $other ) );
        $root       = docspress_doc( 'Bookmark Manual' );
        $collection = docspress_doc( 'Bookmark Start', $root );
        $article    = docspress_doc( 'Bookmark Install', $collection );
        update_option( 'docspress_v3_settings', array_merge( $options, array( 'single_documentation_id' => $root ) ) );
        $bookmark = get_permalink( $article );
        update_option( 'docspress_v3_settings', $options );

        $GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'docs', 'docs' => 'bookmark-start/bookmark-install', 'name' => 'bookmark-start/bookmark-install' ) );
        $GLOBALS['wp_query']->set_404();

        docspress_same( home_url( '/docs/bookmark-start/bookmark-install/' ), $bookmark, 'bookmark was the public short link' );
        docspress_same( false, redirect_guess_404_permalink(), 'WordPress leaves a missing short path at 404' );
    }
);

docspress_with_single_routes(
    'a pre-existing attachment owns its hierarchical URL',
    function ( $options ) {
        $shared     = docspress_doc( 'Attachment Reference' );
        $attachment = wp_insert_attachment( array( 'post_title' => 'Attachment Outline', 'post_status' => 'inherit' ), false, $shared );
        $root       = docspress_doc( 'Attachment Collision Manual' );
        $article    = docspress_doc( 'Attachment Outline', docspress_doc( 'Attachment Reference', $root ) );
        $occupied   = get_attachment_link( $attachment );
        $long       = get_permalink( $article );
        update_option( 'docspress_v3_settings', array_merge( $options, array( 'single_documentation_id' => $root ) ) );

        $path  = 'attachment-reference/attachment-outline';
        $query = apply_filters( 'request', array( 'docs' => $path, 'name' => $path, 'post_type' => 'docs' ) );
        docspress_same( $long, get_permalink( $article ), 'article keeps its nested permalink' );
        docspress_same( $occupied, get_attachment_link( $attachment ), 'attachment keeps its existing URL' );
        docspress_same( $attachment, url_to_postid( $occupied ), 'WordPress still resolves that URL to the attachment' );
        docspress_same( $path, $query['docs'], 'request does not replace the attachment path with the article path' );
    }
);

docspress_with_single_routes(
    'attachments of shortened articles keep their WordPress permalinks',
    function ( $options ) {
        $root       = docspress_doc( 'Media Manual' );
        $article    = docspress_doc( 'Media Install', docspress_doc( 'Media Start', $root ) );
        $attachment = wp_insert_attachment( array( 'post_title' => 'Media Diagram', 'post_status' => 'inherit' ), false, $article );
        $root_media = wp_insert_attachment( array( 'post_title' => 'Manual Diagram', 'post_status' => 'inherit' ), false, $root );
        $long       = get_attachment_link( $attachment );
        $root_long  = get_attachment_link( $root_media );
        update_option( 'docspress_v3_settings', array_merge( $options, array( 'single_documentation_id' => $root ) ) );

        docspress_same( $long, get_attachment_link( $attachment ), 'attachment links retain the full article hierarchy' );
        docspress_same( $root_long, get_attachment_link( $root_media ), 'introduction attachments retain the documentation path' );
        docspress_same( $attachment, url_to_postid( get_attachment_link( $attachment ) ), 'WordPress still resolves the generated article attachment link' );
    }
);

docspress_with_single_routes(
    'the docs home renders the introduction above collections and exposes its canonical URL',
    function ( $options ) {
        $root       = docspress_doc( 'Intro Manual' );
        $collection = docspress_doc( 'Intro Collection', $root );
        wp_update_post( array( 'ID' => $root, 'post_content' => '<!-- wp:paragraph --><p>Introduction fixture.</p><!-- /wp:paragraph -->' ) );
        update_option( 'docspress_v3_settings', array_merge( $options, array( 'single_documentation_id' => $root ) ) );

        $home  = DocsPress_Help_Center_View::home();
        $intro = strpos( $home, '<p>Introduction fixture.</p>' );
        $link  = strpos( $home, esc_url( get_permalink( $collection ) ) );
        docspress_assert( false !== $intro && false !== $link && $intro < $link, 'rendered introduction appears before the collection link' );
        docspress_same( get_post_type_archive_link( 'docs' ), get_permalink( $root ), 'links to the introduction use the docs home' );

        $archive  = get_option( 'docspress_v3_archive', array() );
        $previous = $GLOBALS['post'] ?? null;
        $mode     = docspress()->is_archive;
        try {
            update_option( 'docspress_v3_archive', array_merge( $archive, array( 'show_articles' => false ) ) );
            $GLOBALS['wp_query'] = new WP_Query( array( 'post_type' => 'docs' ) );
            DocsPress_Template_Loader::template_loader( '' );
            ob_start();
            docspress()->get_template_part( 'archive/page' );
            $legacy = ob_get_clean();
            docspress_assert( str_contains( $legacy, '<p>Introduction fixture.</p>' ), 'legacy archive renders the same introduction' );
            docspress_assert( str_contains( $legacy, 'href="' . esc_url( get_permalink( $collection ) ) . '"' ), 'legacy archive links to collections with articles hidden' );
            docspress_assert( ! str_contains( $legacy, 'href="' . esc_url( home_url( '/docs/intro-manual/' ) ) . '"' ), 'legacy archive has no link to the former introduction URL' );
        } finally {
            $GLOBALS['post'] = $previous;
            docspress()->is_archive = $mode;
            update_option( 'docspress_v3_archive', $archive );
        }
    }
);

docspress_with_single_routes(
    'WordPress URL-to-post lookup and REST oEmbed resolve the short article URL',
    function ( $options ) {
        $root    = docspress_doc( 'Embed Manual' );
        $article = docspress_doc( 'Embed Install', docspress_doc( 'Embed Start', $root ) );
        update_option( 'docspress_v3_settings', array_merge( $options, array( 'single_documentation_id' => $root ) ) );
        $url = get_permalink( $article );

        docspress_same( $article, url_to_postid( $url ), 'WordPress resolves the published short link' );
        docspress_same( 0, url_to_postid( 'https://other.example.test/docs/embed-start/embed-install/' ), 'external URLs are not mapped to local docs' );
        $request = new WP_REST_Request( 'GET', '/oembed/1.0/embed' );
        $request->set_query_params( array( 'url' => $url ) );
        docspress_same( 200, rest_do_request( $request )->get_status(), 'REST oEmbed accepts the short link' );
    }
);
