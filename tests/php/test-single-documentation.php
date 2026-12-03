<?php
/**
 * Single documentation storage, routes and reader surfaces in WordPress.
 *
 * @package docspress
 */

// phpcs:disable

function docspress_single_setting( $id ) {
    $settings = get_option( 'docspress_v3_settings', array() );
    $settings['single_documentation_id'] = $id;
    update_option( 'docspress_v3_settings', $settings );
}

function docspress_test_single( $name, $callback ) {
    docspress_test(
        $name,
        function () use ( $callback ) {
            $settings  = get_option( 'docspress_v3_settings', array() );
            $structure = get_option( 'permalink_structure' );
            $rules     = get_option( 'rewrite_rules' );
            $old_query = $GLOBALS['wp_query'];

            try {
                update_option( 'permalink_structure', '/%postname%/' );
                $GLOBALS['wp_rewrite']->init();
                docspress()->register_post_type();
                flush_rewrite_rules( false );
                $callback();
            } finally {
                docspress_single_setting( 0 );
                update_option( 'docspress_v3_settings', $settings );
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

function docspress_single_request( $path, $callback ) {
    $old_server = $_SERVER;
    $old_get    = $_GET;
    $old_wp     = $GLOBALS['wp'];
    $old_query  = $GLOBALS['wp_query'];

    try {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI']    = $path;
        parse_str( wp_parse_url( $path, PHP_URL_QUERY ) ?? '', $_GET );
        $wp = clone $old_wp;
        $wp->parse_request();
        $GLOBALS['wp'] = $wp;
        $GLOBALS['wp_query'] = new WP_Query( $wp->query_vars );
        if ( ! $GLOBALS['wp_query']->have_posts() ) {
            $GLOBALS['wp_query']->set_404();
        }

        return $callback( $GLOBALS['wp_query'] );
    } finally {
        $GLOBALS['wp'] = $old_wp;
        $GLOBALS['wp_query'] = $old_query;
        $_SERVER = $old_server;
        $_GET    = $old_get;
    }
}

function docspress_single_redirect( $path ) {
    $redirect = null;
    $capture  = static function ( $url, $status ) use ( &$redirect ) {
        $redirect = array( $status, $url );
        return false;
    };

    add_filter( 'wp_redirect', $capture, 10, 2 );
    try {
        docspress_single_request( $path, array( DocsPress_Single_Documentation::class, 'redirect' ) );
    } finally {
        remove_filter( 'wp_redirect', $capture, 10 );
    }
    return $redirect;
}

docspress_test_single(
    'enable twice and disable twice move and restore only the selected collections of every status',
    function () {
        $root = docspress_doc( 'Opt In Manual' );
        $other = docspress_doc( 'Ordinary Manual' );
        $legacy = docspress_doc( 'Ordinary Article', docspress_doc( 'Ordinary Collection', $other ) );
        $article = docspress_doc( 'Opt In Article', $collection = docspress_doc( 'Opt In Collection', $root ) );
        $collections = array( $collection => 'publish' );
        foreach ( array( 'private', 'draft', 'pending', 'future' ) as $status ) {
            $id = wp_insert_post( array(
                'post_type' => 'docs', 'post_status' => $status, 'post_title' => "Opt In $status",
                'post_name' => "opt-in-$status", 'post_parent' => $root, 'post_date' => '2099-01-01 02:00:00',
            ) );
            $collections[ $id ] = $status;
        }
        $protected = docspress_doc( 'Opt In Protected', $root );
        wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
        $collections[ $protected ] = 'publish';
        $nested = home_url( '/docs/opt-in-manual/opt-in-collection/opt-in-article/' );
        $legacy_url = home_url( '/docs/ordinary-manual/ordinary-collection/ordinary-article/' );

        docspress_same( $nested, get_permalink( $article ), 'the original nested URL is used by default' );
        docspress_same( '', get_post_meta( $collection, '_docspress_previous_parent', true ), 'the default does not write collection metadata' );

        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            docspress_single_setting( $root );
            foreach ( $collections as $id => $status ) {
                docspress_same( 0, wp_get_post_parent_id( $id ), "the $status collection is a root post" );
                docspress_same( array( (string) $root ), get_post_meta( $id, '_docspress_previous_parent', false ), "the $status collection stores its previous parent once" );
                docspress_same( $status, get_post_status( $id ), 'the collection keeps its status' );
            }
            docspress_same( $collection, wp_get_post_parent_id( $article ), 'the article keeps its collection parent' );
        }

        $short = home_url( '/docs/opt-in-collection/opt-in-article/' );
        docspress_same( $short, get_permalink( $article ), 'WordPress emits the short article URL' );
        docspress_same( $article, url_to_postid( $short ), 'WordPress resolves the article at the short URL' );
        docspress_same( array( 301, $short . '?utm_source=fixture' ), docspress_single_redirect( '/docs/opt-in-manual/opt-in-collection/opt-in-article/?utm_source=fixture' ), 'old article URL redirects with its query string' );
        docspress_same( array( 301, get_permalink( $collection ) ), docspress_single_redirect( '/docs/opt-in-manual/opt-in-collection/' ), 'old collection URL redirects to the root collection' );
        docspress_same( array( 301, home_url( '/docs/' ) ), docspress_single_redirect( '/docs/opt-in-manual/' ), 'old documentation URL redirects to the docs home' );
        docspress_same( 'fixture-only', get_post( $protected )->post_password, 'the collection keeps its password' );
        docspress_same( $legacy_url, get_permalink( $legacy ), '2.x keeps its nested URL' );
        docspress_same( $legacy, url_to_postid( $legacy_url ), 'WordPress resolves the original 2.x URL' );
        docspress_same( null, docspress_single_redirect( '/docs/ordinary-manual/ordinary-collection/ordinary-article/' ), 'an unrelated nested URL does not redirect' );

        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            docspress_single_setting( 0 );
            foreach ( array_keys( $collections ) as $id ) {
                docspress_same( $root, wp_get_post_parent_id( $id ), 'disable restores the collection parent' );
                docspress_same( array(), get_post_meta( $id, '_docspress_previous_parent', false ), 'disable removes the restoration metadata' );
            }
            docspress_same( $nested, get_permalink( $article ), 'disable restores the original article URL' );
        }
    }
);

docspress_test_single(
    'a partially completed enable converges after rerun and a deleted original parent leaves collections at the root',
    function () {
        $root     = docspress_doc( 'Interrupted Manual' );
        $moved    = docspress_doc( 'Interrupted Moved', $root );
        $marked   = docspress_doc( 'Interrupted Marked', $root );
        $unmarked = docspress_doc( 'Interrupted Unmarked', $root );
        $outside  = docspress_doc( 'Interrupted Outside' );

        add_post_meta( $moved, '_docspress_previous_parent', $root );
        add_post_meta( $marked, '_docspress_previous_parent', $root );
        wp_update_post( array( 'ID' => $moved, 'post_parent' => 0 ) );
        docspress_single_setting( $root );

        foreach ( array( $moved, $marked, $unmarked ) as $id ) {
            docspress_same( 0, wp_get_post_parent_id( $id ), 'enable converges regardless of how far the collection moved' );
            docspress_same( array( (string) $root ), get_post_meta( $id, '_docspress_previous_parent', false ), 'the original parent is present exactly once' );
        }
        docspress_same( '', get_post_meta( $outside, '_docspress_previous_parent', true ), 'an unrelated root post is untouched' );

        wp_delete_post( $root, true );
        docspress_single_setting( 0 );
        docspress_same( 0, wp_get_post_parent_id( $moved ), 'a collection stays at the root when the original parent is gone' );
        docspress_same( '', get_post_meta( $moved, '_docspress_previous_parent', true ), 'the missing parent is no longer recorded' );
    }
);

docspress_test_single(
    'a settings save does not reparent collections while the manager is writing',
    function () {
        $root       = docspress_doc( 'Busy Manual' );
        $collection = docspress_doc( 'Busy Start', $root );
        $lock       = DocsPress_REST_Manager::LOCK_OPTION;
        $token      = DocsPress_Lock::acquire( $lock );
        try {
            docspress_single_setting( $root );
            docspress_same( 0, DocsPress_Single_Documentation::id(), 'the selection is not saved while another writer holds the lock' );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'the collection is untouched by a rejected save' );
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }

        docspress_single_setting( $root );
        docspress_same( 0, wp_get_post_parent_id( $collection ), 'retry moves the collection once the writer finishes' );
    }
);

docspress_test_single(
    'a collection colliding with an existing root gets a unique slug and restores its original slug',
    function () {
        $root       = docspress_doc( 'Collision Manual' );
        $existing   = docspress_doc( 'Collision Start' );
        $collection = docspress_doc( 'Collision Start', $root );
        $old_link   = get_permalink( $collection );
        docspress_single_setting( $root );

        docspress_same( 'collision-start-2', get_post_field( 'post_name', $collection ), 'WordPress unique slug is used at the root' );
        docspress_same( 'collision-start', get_post_meta( $collection, '_docspress_previous_slug', true ), 'the former slug is recorded' );
        docspress_same( $existing, url_to_postid( home_url( '/docs/collision-start/' ) ), 'the original root still owns its URL' );
        docspress_same( array( 301, get_permalink( $collection ) ), docspress_single_redirect( '/docs/collision-manual/collision-start/' ), 'legacy redirect follows the moved collection through the collision' );

        docspress_single_setting( 0 );
        docspress_same( $old_link, get_permalink( $collection ), 'disable restores the previous slug and URL' );
        docspress_same( '', get_post_meta( $collection, '_docspress_previous_slug', true ), 'disable removes the old slug metadata' );
    }
);

docspress_test_single(
    'publishing a scheduled root doc cannot take a collection’s short URL',
    function () {
        $root       = docspress_doc( 'Schedule Manual' );
        $collection = docspress_doc( 'Schedule Start', $root );
        docspress_single_setting( $root );

        $future = wp_insert_post( array(
            'post_type' => 'docs', 'post_status' => 'future', 'post_title' => 'Schedule Start',
            'post_name' => 'schedule-start', 'post_date' => '2099-01-01 02:00:00',
        ) );
        wp_publish_post( $future );

        docspress_same( 'publish', get_post_status( $future ), 'the scheduled post is published' );
        docspress_same( $collection, url_to_postid( home_url( '/docs/schedule-start/' ) ), 'the collection still owns its short URL' );
        docspress_same( home_url( '/docs/schedule-start-2/' ), get_permalink( $future ), 'the scheduled post has a different URL' );
    }
);

docspress_test_single(
    'article comment feeds keep their article with the short URL and the legacy feed redirects',
    function () {
        $root    = docspress_doc( 'Feed Manual' );
        $article = docspress_doc( 'Feed Article', docspress_doc( 'Feed Start', $root ) );
        wp_insert_comment( array(
            'comment_post_ID' => $article, 'comment_content' => 'Feed fixture comment', 'comment_approved' => 1,
        ) );
        docspress_single_setting( $root );

        docspress_single_request(
            '/docs/feed-start/feed-article/feed/',
            static function ( $query ) use ( $article ) {
                docspress_assert( $query->is_comment_feed(), 'the native route is an article comment feed' );
                docspress_same( $article, $query->get_queried_object_id(), 'the comment feed keeps the article' );
                docspress_same( array( 'Feed fixture comment' ), wp_list_pluck( $query->comments, 'comment_content' ), 'the feed is scoped to the article’s comments' );
            }
        );
        docspress_same( array( 301, home_url( '/docs/feed-start/feed-article/feed/' ) ), docspress_single_redirect( '/docs/feed-manual/feed-start/feed-article/feed/' ), 'the old feed follows the moved article' );
        docspress_same( null, docspress_single_redirect( '/docs/feed-manual/?feed=rss2' ), 'the introduction’s own comment feed stays attached to the original post' );
        docspress_same( null, docspress_single_redirect( '/docs/feed-manual/?cpage=2' ), 'the introduction’s comment page is not redirected to the archive' );
    }
);

docspress_test_single(
    'an unrelated private documentation keeps its URL and a selected documentation that becomes private is not redirected',
    function () {
        $root     = docspress_doc( 'Status Manual' );
        $other    = docspress_doc( 'Status Private Manual', 0, 0, 'private' );
        docspress_single_setting( $root );

        wp_set_current_user( docspress_user( 'administrator' ) );
        try {
            docspress_same( home_url( '/docs/status-private-manual/' ), get_permalink( $other ), 'the private documentation keeps its permalink' );
            docspress_single_request( '/docs/status-private-manual/', static function ( $query ) use ( $other ) {
                docspress_same( $other, $query->get_queried_object_id(), 'the authorized reader can open the private documentation' );
            } );
            wp_update_post( array( 'ID' => $root, 'post_status' => 'private' ) );
            docspress_same( null, docspress_single_redirect( '/docs/status-manual/' ), 'a private selected documentation does not redirect to the public docs home' );
        } finally {
            wp_set_current_user( 0 );
        }
    }
);

docspress_test_single(
    'renaming a flat collection does not load every docs post',
    function () {
        $root       = docspress_doc( 'Rename Load Manual' );
        $collection = docspress_doc( 'Rename Load Start', $root );
        docspress_doc( 'Rename Load Child', $collection );
        docspress_single_setting( $root );
        $scans = array();
        $watch = static function ( $query ) use ( &$scans ) {
            if ( preg_match( '/^SELECT\b.*\bpost_type\s*(?:=|IN)\s*\(?\s*\x27docs\x27/is', $query ) && ! preg_match( '/\bLIMIT\b|\bpost_parent\s*=|\bID\s*(?:=|IN)\s*\(/i', $query ) ) {
                $scans[] = $query;
            }
            return $query;
        };

        add_filter( 'query', $watch );
        try {
            wp_update_post( array( 'ID' => $collection, 'post_name' => 'rename-load-new' ) );
        } finally {
            remove_filter( 'query', $watch );
        }
        docspress_same( 'rename-load-new', get_post_field( 'post_name', $collection ), 'the collection was renamed' );
        docspress_same( array(), $scans, 'rename issues no query loading all docs posts' );
    }
);

docspress_test_single(
    'a comment-page-N collection URL does not collide with the single docs home',
    function () {
        $root       = docspress_doc( 'Comment Path Manual' );
        $collection = docspress_doc( 'comment-page-3', $root );
        docspress_single_setting( $root );

        docspress_single_request( '/docs/comment-page-3/', static function ( $query ) use ( $collection ) {
            docspress_same( $collection, $query->get_queried_object_id(), 'the comment-page slug opens the collection' );
        } );
        docspress_same( null, docspress_single_redirect( '/docs/comment-page-3/' ), 'the collection is not redirected to the home' );
    }
);

docspress_test_single(
    'a rename while single documentation is off does not leave a stale reserved path',
    function () {
        $root       = docspress_doc( 'Stale Rename Manual' );
        $collection = docspress_doc( 'Stale Rename Start', $root );
        docspress_single_setting( $root );
        docspress_single_setting( 0 );
        wp_update_post( array( 'ID' => $collection, 'post_name' => 'stale-rename-new' ) );
        $replacement = docspress_doc( 'Stale Rename Start' );
        docspress_single_setting( $root );

        docspress_same( home_url( '/docs/stale-rename-new/' ), get_permalink( $collection ), 'the next enable uses the current slug' );
        docspress_same( $replacement, url_to_postid( home_url( '/docs/stale-rename-start/' ) ), 'the original name is free for another root' );
        docspress_same( null, docspress_single_redirect( '/docs/stale-rename-manual/stale-rename-start/' ), 'no stale nested redirect is left' );
    }
);

docspress_test_single(
    'flat navigation, search, Markdown and abilities honor collection visibility and use the native article URL',
    function () {
        $root       = docspress_doc( 'Hidden Manual Title' );
        wp_update_post( array( 'ID' => $root, 'post_content' => 'Introduction lead.<!--more-->Introduction continues.<!--nextpage-->Final paragraph.' ) );
        $collection = docspress_doc( 'Visible Collection', $root );
        $empty      = docspress_doc( 'Empty Collection', $root );
        $article    = docspress_doc( 'Unique Manual Needle', $collection );
        $private    = docspress_doc( 'Private Collection', $root, 0, 'private' );
        $private_article = docspress_doc( 'Unique Private Needle', $private );
        $protected  = docspress_doc( 'Protected Collection', $root );
        wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
        $protected_article = docspress_doc( 'Unique Protected Needle', $protected );
        $draft      = docspress_doc( 'Draft Collection', $root, 0, 'draft' );
        docspress_doc( 'Unique Draft Needle', $draft );
        docspress_doc( 'Unique Other Needle', docspress_doc( 'Other Needle Documentation' ) );
        docspress_single_setting( $root );

        $context = DocsPress_Help_Center::context_for_post( $article );
        $crumbs  = DocsPress_Help_Center_View::breadcrumbs( $context );
        $sidebar = DocsPress_Help_Center_View::sidebar( $context );
        $home    = DocsPress_Help_Center_View::documentation_index();

        docspress_same( 1, substr_count( $crumbs, 'itemprop="name"' ), 'article breadcrumbs have one collection crumb' );
        docspress_assert( str_contains( $crumbs, '>Visible Collection<' ), 'the first crumb is the collection' );
        docspress_assert( ! str_contains( $sidebar, 'Hidden Manual Title' ), 'the sidebar excludes the documentation title' );
        docspress_assert( str_contains( $sidebar, 'docspress-search-open' ), 'the sidebar keeps search' );
        docspress_assert( str_contains( $home, 'href="' . esc_url( get_permalink( $empty ) ) . '">Empty Collection</a>' ), 'the docs home links even to an empty collection' );
        docspress_assert( 1 === preg_match( '#<p>Introduction lead\.</p>\s*<p>Introduction continues\.</p>\s*<p>Final paragraph\.</p>#', $home ), 'the archive renders the entire introduction with paragraph breaks' );
        foreach ( array( 'Private Collection', 'Protected Collection', 'Draft Collection' ) as $title ) {
            docspress_assert( ! str_contains( $sidebar . $home, $title ), "$title is absent from navigation" );
        }
        $groups = DocsPress_Search::find( 'Unique Needle' );
        docspress_same( array( $article ), wp_list_pluck( $groups[0]['items'] ?? array(), 'id' ), 'search finds only the public article in this documentation' );
        $ability = DocsPress_Abilities::read( array( 'id' => $article ) );
        docspress_same( get_permalink( $article ), $ability['url'] ?? '', 'the ability uses the canonical article URL' );

        foreach ( array( $private_article, $protected_article ) as $id ) {
            docspress_assert( ! DocsPress_Markdown::is_public( get_post( $id ) ), 'Markdown excludes descendants of a non-public collection' );
            docspress_assert( is_wp_error( DocsPress_Abilities::read( array( 'id' => $id ) ) ), 'the ability excludes descendants of a non-public collection' );
        }
        docspress_same( null, docspress_single_redirect( '/docs/hidden-manual-title/private-collection/unique-private-needle/' ), 'the anonymous legacy request gets no redirect to a private descendant' );
        docspress_same( null, docspress_single_redirect( '/docs/hidden-manual-title/protected-collection/unique-protected-needle/' ), 'the anonymous legacy request gets no redirect to a protected descendant' );
        wp_set_current_user( docspress_user( 'administrator' ) );
        try {
            docspress_same( array( 301, get_permalink( $private_article ) ), docspress_single_redirect( '/docs/hidden-manual-title/private-collection/unique-private-needle/' ), 'an authorized reader can follow a private collection’s old URL' );
        } finally {
            wp_set_current_user( 0 );
        }
    }
);

docspress_test_single(
    'the manager lists, creates and duplicates flat collections under their logical documentation',
    function () {
        $root       = docspress_doc( 'Manager Flat Manual' );
        $collection = docspress_doc( 'Manager Flat Existing', $root );
        $admin      = docspress_user( 'administrator' );
        docspress_single_setting( $root );

        list( $status, $data ) = docspress_rest( 'GET', '/tree', array(), $admin );
        docspress_same( 200, $status, 'the manager tree loads' );
        $docs = array_column( $data['docs'], null, 'id' );
        docspress_same( $root, $data['single_documentation'], 'the manager opens with the selected documentation' );
        docspress_assert( ! isset( $docs[ $collection ] ), 'the flat collection is not a separate documentation' );
        docspress_same( array( $collection ), wp_list_pluck( $docs[ $root ]['collections'], 'id' ), 'the selected documentation lists the flat collection' );

        list( $status, $created ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'Manager Flat New', 'parent' => $root, 'request_id' => 'flat-create-fixture' ), $admin );
        docspress_same( 200, $status, 'the manager creates a collection' );
        $new = $created['id'] ?? 0;
        docspress_same( 0, wp_get_post_parent_id( $new ), 'the new collection is physically at the root' );
        docspress_same( (string) $root, get_post_meta( $new, '_docspress_previous_parent', true ), 'the new collection is attached to the original documentation for restore' );

        list( $status, $copy ) = docspress_rest( 'POST', '/duplicate', array( 'id' => $collection, 'request_id' => 'flat-copy-fixture' ), $admin );
        docspress_same( 200, $status, 'the manager duplicates a collection' );
        $copy_id = $copy['id'] ?? 0;
        docspress_same( 0, wp_get_post_parent_id( $copy_id ), 'the copied collection is physically at the root' );
        docspress_single_setting( 0 );
        docspress_same( $root, wp_get_post_parent_id( $new ), 'the newly created collection is restored too' );
        docspress_same( $root, wp_get_post_parent_id( $copy_id ), 'the copied collection is restored too' );
    }
);
