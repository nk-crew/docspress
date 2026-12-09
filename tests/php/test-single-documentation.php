<?php
/**
 * Single documentation storage, routes and reader surfaces in WordPress.
 *
 * @package docspress
 */

// phpcs:disable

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
        $nested_markdown = '/docs/opt-in-manual/opt-in-collection/opt-in-article.md';
        docspress_same( home_url( $nested_markdown ), DocsPress_Markdown::url( get_post( $article ) ), 'nested Markdown follows the original permalink' );
        docspress_same( $article, docspress_single_request( $nested_markdown, static fn( $query ) => $query->get_queried_object_id() ), 'nested Markdown resolves to the article' );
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
        $short_markdown = '/docs/opt-in-collection/opt-in-article.md';
        docspress_same( home_url( $short_markdown ), DocsPress_Markdown::url( get_post( $article ) ), 'single documentation Markdown follows the short permalink' );
        docspress_same( $article, docspress_single_request( $short_markdown, static fn( $query ) => $query->get_queried_object_id() ), 'short Markdown resolves to the article' );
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
    'HTML discovers only public Markdown and the old index selector is ignored',
    function () {
        $root = docspress_doc( 'Markdown Discovery Manual' );
        $section = docspress_doc( 'Markdown Discovery Section', $root );
        docspress_doc( 'Markdown Public', $section );
        $protected = docspress_doc( 'Markdown Protected', $section );
        wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );

        $head = static function () {
            ob_start();
            DocsPress_Markdown::discovery_link();
            return ob_get_clean();
        };
        $base = '/docs/markdown-discovery-manual/markdown-discovery-section/';
        $expected = '<link rel="alternate" type="text/markdown" href="' . home_url( $base . 'markdown-public.md' ) . '" />' . "\n";

        docspress_same( $expected, docspress_single_request( $base . 'markdown-public/', $head ), 'public HTML advertises the .md URL' );
        docspress_same( '', docspress_single_request( $base . 'markdown-protected/', $head ), 'protected HTML has no Markdown alternate' );
        docspress_same( '', DocsPress_Help_Center_View::copy_page( get_post( $protected ) ), 'protected HTML has no Markdown reader control' );
        docspress_same( '', docspress_single_request( $base . 'markdown-public/?docspress_format=llms', static fn() => get_query_var( 'docspress_format' ) ), 'the retired index selector is no longer accepted' );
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
        $lock       = DocsPress_Lock::DOCS_WRITE_OPTION;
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
        $parts   = '<!-- wp:docspress/documentation-title /--><!-- wp:docspress/sidebar --><!-- wp:docspress/documentation-switcher /--><!-- wp:docspress/search {"compact":true} /--><!-- wp:docspress/article-navigation /--><!-- /wp:docspress/sidebar -->';
        $flat    = docspress_hc_render( $parts, $article );
        docspress_assert( ! str_contains( $flat, 'Hidden Manual Title' ), 'neither the title block nor the sidebar exposes the hidden level' );
        docspress_assert( str_contains( $flat, 'docspress-bar-search' ), 'the mobile bar still offers search' );
        docspress_assert( str_contains( $flat, 'aria-current="page">Unique Manual Needle' ), 'article navigation follows the flat hierarchy' );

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

docspress_test_single(
    'disable restores interrupted enables and switches across all recorded parents',
    function () {
        $first  = docspress_doc( 'Interrupted Switch First' );
        $second = docspress_doc( 'Interrupted Switch Second' );
        $a      = docspress_doc( 'Interrupted Switch A', $first );
        $b      = docspress_doc( 'Interrupted Switch B', $second );

        foreach ( array( 0, $first ) as $previous ) {
            docspress_single_setting( $previous );
            foreach ( array( $a => $first, $b => $second ) as $collection => $parent ) {
                if ( ! get_post_meta( $collection, '_docspress_previous_parent', true ) ) {
                    add_post_meta( $collection, '_docspress_previous_parent', $parent );
                    wp_update_post( array( 'ID' => $collection, 'post_parent' => 0 ) );
                }
            }

            for ( $attempt = 0; $attempt < 2; ++$attempt ) {
                docspress_single_setting( 0 );
                docspress_same( $first, wp_get_post_parent_id( $a ), 'disable restores the first hierarchy' );
                docspress_same( $second, wp_get_post_parent_id( $b ), 'disable restores the second hierarchy' );
                docspress_same( array(), get_post_meta( $b, '_docspress_previous_parent', false ), 'disable clears the second restore marker' );
            }
        }

        docspress_single_setting( $first );
        docspress_single_setting( $second );
        docspress_single_setting( $second );
        docspress_same( $first, wp_get_post_parent_id( $a ), 'a completed switch restores the first hierarchy' );
        docspress_same( 0, wp_get_post_parent_id( $b ), 'a completed switch moves the new collection to the root' );
        docspress_single_setting( 0 );
        docspress_same( $second, wp_get_post_parent_id( $b ), 'disable restores the switched collection' );
    }
);

docspress_test_single(
    'a manager write uses the committed selection even with an older option in memory',
    function () {
        $root = docspress_doc( 'Stale Manager Manual' );
        $admin = docspress_user( 'administrator' );
        docspress_single_setting( $root );
        $cached = get_option( 'docspress_v3_settings' );
        docspress_single_setting( 0 );

        $stale = static fn () => $cached;
        add_filter( 'pre_option_docspress_v3_settings', $stale );
        try {
            list( $status, $data ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'Stale Manager Collection', 'parent' => $root, 'request_id' => 'stale-manager-fixture' ), $admin );
            docspress_same( 200, $status, 'the manager creates the collection after disable' );
            docspress_same( $root, wp_get_post_parent_id( $data['id'] ?? 0 ), 'the collection stays under the documentation' );
        } finally {
            remove_filter( 'pre_option_docspress_v3_settings', $stale );
        }
    }
);

docspress_test_single(
    'a duplicate collection cannot take the original collection legacy URL',
    function () {
        $root = docspress_doc( 'Legacy Owner Manual' );
        $old  = docspress_doc( 'Legacy Owner Start', $root );
        docspress_single_setting( $root );
        $new  = docspress_doc( 'Legacy Owner Start', $root );

        docspress_same( home_url( '/docs/legacy-owner-start-2/' ), get_permalink( $new ), 'the second collection uses a different root URL' );
        docspress_same( array( 301, get_permalink( $old ) ), docspress_single_redirect( '/docs/legacy-owner-manual/legacy-owner-start/' ), 'the old URL redirects to its original owner' );
    }
);

docspress_test_single(
    'the anonymous sidebar hides shared placements from private collections',
    function () {
        $root    = docspress_doc( 'Shared Placement Manual' );
        $public  = docspress_doc( 'Shared Placement Public', $root );
        $private = docspress_doc( 'Shared Placement Private', $root, 0, 'private' );
        $article = docspress_doc( 'Visible Placement Anchor', $public );
        $shared  = docspress_doc( 'Private Placement Target', $private );
        update_post_meta( $shared, DocsPress_Collection_Items::SHARED_META, '1' );
        wp_insert_post( array(
            'post_type' => DocsPress_Collection_Items::POST_TYPE, 'post_status' => 'publish',
            'post_title' => 'Private Placement Label', 'post_parent' => $public,
            'meta_input' => array(
                DocsPress_Collection_Items::KIND_META => 'shared',
                DocsPress_Collection_Items::ARTICLE_META => $shared,
            ),
        ) );
        docspress_single_setting( $root );
        $sidebar = DocsPress_Help_Center_View::sidebar( DocsPress_Help_Center::context_for_post( $article ) );

        docspress_assert( str_contains( $sidebar, 'Visible Placement Anchor' ), 'the public collection is rendered' );
        docspress_assert( ! str_contains( $sidebar, 'Private Placement Label' ), 'the private shared placement is absent' );
        docspress_assert( ! str_contains( $sidebar, get_permalink( $shared ) ), 'the private article link is absent' );
    }
);

docspress_test_single(
    'core parent edits cannot create a logical cycle or discard a failed restore',
    function () {
        $root = docspress_doc( 'Cycle Manual' );
        $collection = docspress_doc( 'Cycle Collection', $root );
        $article = docspress_doc( 'Cycle Article', $collection );
        docspress_single_setting( $root );

        wp_update_post( array( 'ID' => $root, 'post_parent' => $article ) );
        docspress_same( 0, wp_get_post_parent_id( $root ), 'the documentation stays at the root' );

        $reject = static fn ( $parent, $id ) => $collection === $id ? 0 : $parent;
        add_filter( 'wp_insert_post_parent', $reject, 20, 2 );
        try {
            docspress_single_setting( 0 );
            docspress_same( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'WordPress silently declining the move retains restore data' );
        } finally {
            remove_filter( 'wp_insert_post_parent', $reject, 20 );
        }
        docspress_single_setting( 0 );
        docspress_same( $root, wp_get_post_parent_id( $collection ), 'disable can finish after the rejected move' );
    }
);

docspress_test_single(
    'deleting selected documentation disables the mode and preserves collection navigation',
    function () {
        $root = docspress_doc( 'Deleted Manual' );
        $other = docspress_doc( 'Deleted Manual Collection' );
        $collection = docspress_doc( 'Deleted Manual Collection', $root );
        $article = docspress_doc( 'Deleted Manual Article', $collection );
        docspress_single_setting( $root );
        wp_delete_post( $root, true );

        docspress_same( 0, DocsPress_Single_Documentation::id(), 'the deleted documentation is no longer selected' );
        docspress_same( $collection, wp_get_post_parent_id( $article ), 'the article keeps its collection' );
        docspress_assert( in_array( $collection, DocsPress_Help_Center::get_documentation_ids(), true ), 'the former collection is publicly listed at the root' );
        docspress_same( $other, url_to_postid( home_url( '/docs/deleted-manual-collection/' ) ), 'deletion cannot take another documentation URL' );
        docspress_same( $collection, url_to_postid( home_url( '/docs/deleted-manual-collection-2/' ) ), 'the promoted collection keeps its unique root URL' );
    }
);

docspress_test_single(
    'deleting a flat collection keeps its articles in the surviving documentation',
    function () {
        $root = docspress_doc( 'Deleted Collection Manual' );
        $collection = docspress_doc( 'Deleted Collection', $root );
        $article = docspress_doc( 'Deleted Collection Article', $collection );
        docspress_single_setting( $root );
        wp_delete_post( $collection, true );

        docspress_same( $root, DocsPress_Single_Documentation::parent_id( get_post( $article ) ), 'the surviving docs still belong to the documentation' );
        docspress_single_setting( 0 );
        docspress_same( $root, wp_get_post_parent_id( $article ), 'disable restores the surviving docs under their documentation' );
    }
);

docspress_test_single(
    'untrashing after disable recovers the original slug following a root collision',
    function () {
        $root = docspress_doc( 'Trashed Collision Manual' );
        docspress_doc( 'Trashed Collision Start' );
        $collection = docspress_doc( 'Trashed Collision Start', $root );
        $original = get_permalink( $collection );
        docspress_single_setting( $root );
        wp_trash_post( $collection );
        docspress_same( 'trashed-collision-start-2', get_post_meta( $collection, '_wp_desired_post_slug', true ), 'WordPress remembers the flat slug while trashed' );
        docspress_single_setting( 0 );
        wp_untrash_post( $collection );
        wp_publish_post( $collection );

        docspress_same( $original, get_permalink( $collection ), 'the original nested URL is recovered' );
    }
);

docspress_test_single(
    'deactivation, reactivation and uninstall preserve the hierarchy for a rollback',
    function () {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $root = docspress_doc( 'Rollback Manual' );
        $collection = docspress_doc( 'Rollback Collection', $root );
        $original = get_permalink( $collection );
        docspress_single_setting( $root );

        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            deactivate_plugins( 'docspress/docspress.php' );
            docspress_same( $original, get_permalink( $collection ), 'deactivation restores the nested URL' );
            docspress_same( $root, DocsPress_Single_Documentation::id(), 'deactivation keeps the selection for next activation' );
        }

        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            docspress_same( null, activate_plugin( 'docspress/docspress.php' ), 'WordPress can activate the plugin again' );
            docspress_same( 0, wp_get_post_parent_id( $collection ), 'activation re-applies the flat layout' );
        }

        unregister_post_type( 'docs' );
        try {
            uninstall_plugin( 'docspress/docspress.php' );
            uninstall_plugin( 'docspress/docspress.php' );
            docspress_assert( ! post_type_exists( 'docs' ), 'uninstall leaves the inactive post type unregistered' );
        } finally {
            docspress()->register_post_type();
        }
        docspress_same( $original, get_permalink( $collection ), 'uninstall restores the nested URL' );
        docspress_same( array(), get_post_meta( $collection, '_docspress_previous_parent', false ), 'uninstall clears the restoration marker' );
    }
);

docspress_test_single(
    'disable cannot interleave with promotion during a collection deletion',
    function () {
        $root = docspress_doc( 'Promotion Race Manual' );
        $collection = docspress_doc( 'Promotion Race Collection', $root );
        $article = docspress_doc( 'Promotion Race Article', $collection );
        docspress_single_setting( $root );

        $disable = static function ( $meta_id, $id, $key ) use ( $article ) {
            if ( $article === $id && '_docspress_previous_parent' === $key ) {
                docspress_single_setting( 0 );
            }
        };
        add_action( 'added_post_meta', $disable, 10, 3 );
        try {
            docspress_assert( wp_delete_post( $collection, true ) instanceof WP_Post, 'the collection is deleted' );
        } finally {
            remove_action( 'added_post_meta', $disable, 10 );
        }

        docspress_same( $root, DocsPress_Single_Documentation::id(), 'the nested disable cannot change the selection' );
        docspress_same( (string) $root, get_post_meta( $article, '_docspress_previous_parent', true ), 'the promoted post has its restore record' );
        docspress_single_setting( 0 );
        docspress_same( $root, wp_get_post_parent_id( $article ), 'a later disable restores the post under the surviving documentation' );
    }
);

docspress_test_single(
    'reparenting an intermediate doc cannot form a cycle through a flat collection',
    function () {
        $root = docspress_doc( 'Intermediate Cycle Manual' );
        $collection = docspress_doc( 'Intermediate Cycle Collection', $root );
        $intermediate = docspress_doc( 'Intermediate Cycle Other' );
        docspress_single_setting( $root );

        wp_update_post( array( 'ID' => $root, 'post_parent' => $intermediate ) );
        wp_update_post( array( 'ID' => $intermediate, 'post_parent' => $collection ) );
        docspress_same( $intermediate, wp_get_post_parent_id( $root ), 'the first edit is valid' );
        try {
            docspress_same( 0, wp_get_post_parent_id( $intermediate ), 'the second edit cannot create a cycle' );
            docspress_single_setting( 0 );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'disable restores the collection' );
        } finally {
            wp_update_post( array( 'ID' => $intermediate, 'post_parent' => 0 ) );
        }
    }
);

docspress_test_single(
    'collections trashed before enable recover their desired slug after disable',
    function () {
        $root = docspress_doc( 'Already Trashed Manual' );
        $existing = docspress_doc( 'Already Trashed Start' );
        $collection = docspress_doc( 'Already Trashed Start', $root );
        $original = get_permalink( $collection );
        wp_trash_post( $existing );
        wp_trash_post( $collection );
        docspress_same( 'already-trashed-start__trashed', get_post_field( 'post_name', $collection ), 'WordPress stores a temporary trash slug' );

        docspress_single_setting( $root );
        docspress_single_setting( 0 );
        wp_untrash_post( $collection );
        wp_publish_post( $collection );
        docspress_same( $original, get_permalink( $collection ), 'the temporary trash suffix is never published' );
    }
);

docspress_test_single(
    'a late deletion veto preserves the selection and restore records',
    function () {
        $root = docspress_doc( 'Vetoed Delete Manual' );
        $collection = docspress_doc( 'Vetoed Delete Collection', $root );
        docspress_single_setting( $root );
        $veto = static fn ( $result, $post ) => $root === $post->ID ? false : $result;
        add_filter( 'pre_delete_post', $veto, 99, 2 );
        try {
            docspress_same( false, wp_delete_post( $root, true ), 'the filter vetoes the deletion' );
        } finally {
            remove_filter( 'pre_delete_post', $veto, 99 );
        }

        docspress_same( 'publish', get_post_status( $root ), 'the selected post remains published' );
        docspress_same( $root, DocsPress_Single_Documentation::id(), 'the selection is unchanged' );
        docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection is still flat' );
        docspress_same( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the restore record remains' );
    }
);

docspress_test_single(
    'a rejected second article move rolls back the first during collection deletion',
    function () {
        $root = docspress_doc( 'Rejected Delete Manual' );
        $collection = docspress_doc( 'Rejected Delete Collection', $root );
        $first = docspress_doc( 'Rejected Delete First', $collection );
        $second = docspress_doc( 'Rejected Delete Second', $collection );
        docspress_single_setting( $root );
        $reject = static fn ( $parent, $id ) => $second === $id ? $collection : $parent;
        $handler = static fn () => static function () {
            throw new RuntimeException( 'Deletion stopped' );
        };
        add_filter( 'wp_insert_post_parent', $reject, 20, 2 );
        add_filter( 'wp_die_handler', $handler );
        try {
            try {
                $deleted = wp_delete_post( $collection, true );
            } catch ( RuntimeException $error ) {
                docspress_same( 'Deletion stopped', $error->getMessage(), 'the operation failed before deleting the collection' );
                $deleted = false;
            }
            docspress_same( false, $deleted, 'the incomplete promotion cancels deletion' );
        } finally {
            remove_filter( 'wp_insert_post_parent', $reject, 20 );
            remove_filter( 'wp_die_handler', $handler );
        }

        foreach ( array( $first, $second ) as $id ) {
            docspress_same( $collection, wp_get_post_parent_id( $id ), 'both articles are still in their collection' );
            docspress_same( array(), get_post_meta( $id, '_docspress_previous_parent' ), 'no promotion metadata survived the rollback' );
        }
        docspress_assert( wp_delete_post( $collection, true ) instanceof WP_Post, 'deletion succeeds when retried' );
        docspress_same( $root, DocsPress_Single_Documentation::parent_id( get_post( $first ) ), 'retry attaches the article to the surviving documentation' );
    }
);

docspress_test_single(
    'a failed switch or disable leaves the previous flat hierarchy intact',
    function () {
        $root = docspress_doc( 'Atomic Switch First' );
        $first = docspress_doc( 'Atomic Switch Collection One', $root );
        $second = docspress_doc( 'Atomic Switch Collection Two', $root );
        $next = docspress_doc( 'Atomic Switch Second' );
        $new = docspress_doc( 'Atomic Switch New Collection', $next );
        docspress_single_setting( $root );

        foreach ( array( $next => $new, 0 => $second ) as $selection => $blocked ) {
            $reject = static fn ( $parent, $id ) => $blocked === $id ? wp_get_post_parent_id( $id ) : $parent;
            add_filter( 'wp_insert_post_parent', $reject, 20, 2 );
            try {
                docspress_single_setting( $selection );
                docspress_same( $root, DocsPress_Single_Documentation::id(), 'the selection stays on the first documentation' );
                foreach ( array( $first, $second ) as $id ) {
                    docspress_same( 0, wp_get_post_parent_id( $id ), 'both old collections remain flat' );
                    docspress_same( (string) $root, get_post_meta( $id, '_docspress_previous_parent', true ), 'both restore records remain' );
                }
                docspress_same( $next, wp_get_post_parent_id( $new ), 'the new documentation remains nested' );
                docspress_same( array(), get_post_meta( $new, '_docspress_previous_parent' ), 'the rejected switch leaves no new restore marker' );
            } finally {
                remove_filter( 'wp_insert_post_parent', $reject, 20 );
            }
        }

        docspress_single_setting( $next );
        docspress_same( $root, wp_get_post_parent_id( $first ), 'the old collection is restored on retry' );
        docspress_same( 0, wp_get_post_parent_id( $new ), 'the new collection is flat on retry' );
    }
);

docspress_test_single(
    'a collection created while the docs lock is held is promoted on retry',
    function () {
        $root = docspress_doc( 'Contended Insert Manual' );
        docspress_single_setting( $root );
        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock );
        try {
            $collection = docspress_doc( 'Contended Insert Collection', $root );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'the insert completes under its requested parent' );
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }

        $hook = 'docspress_retry_collection';
        $args = array( get_current_blog_id(), $collection );
        $event = wp_get_scheduled_event( $hook, $args );
        docspress_assert( false !== $event, 'the contended insert schedules another attempt' );
        if ( $event ) {
            wp_unschedule_event( $event->timestamp, $hook, $args );
            do_action_ref_array( $hook, $args );
        }

        docspress_same( 0, wp_get_post_parent_id( $collection ), 'the retry moves the collection to its short URL' );
        docspress_same( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the retry records the original parent' );
        docspress_single_setting( 0 );
        docspress_same( $root, wp_get_post_parent_id( $collection ), 'disabling restores the retried collection' );
    }
);

docspress_test(
    'planning a large hierarchy uses memory independent of collection content',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Large Layout Manual' );
        $collection = wp_insert_post(
            array(
                'post_type' => 'docs',
                'post_status' => 'publish',
                'post_parent' => $root,
                'post_title' => 'Large Layout Collection',
                'post_content' => str_repeat( 'x', 36 * 1024 ),
            )
        );
        try {
            for ( $size = 1; $size < 256; $size *= 2 ) {
                $copies = $wpdb->query( "INSERT INTO {$wpdb->posts} (post_parent, post_type, post_status, post_content, post_title, post_excerpt, to_ping, pinged, post_content_filtered) SELECT post_parent, post_type, post_status, post_content, post_title, post_excerpt, to_ping, pinged, post_content_filtered FROM {$wpdb->posts} WHERE post_parent = $root" );
                docspress_same( $size, $copies, 'the fixture doubles the number of large collections' );
            }
            $start = memory_get_usage();
            $operation = new DocsPress_Hierarchy_Operation();
            docspress_assert( $operation->promote( $root, $root ), 'the plan covers every batch' );
            docspress_assert( memory_get_usage() - $start < 4 * 1024 * 1024, 'planning 9 MiB of collections uses less than 4 MiB' );
        } finally {
            $wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_parent = $root AND ID <> $collection" );
            wp_delete_post( $collection, true );
            wp_delete_post( $root, true );
        }
    }
);

docspress_test_single(
    'rejecting the final DELETE keeps the published documentation selected',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Failed Delete Manual' );
        $collection = docspress_doc( 'Failed Delete Collection', $root );
        docspress_single_setting( $root );

        $table = $wpdb->posts;
        $reject = static fn ( $query ) => str_starts_with( $query, "DELETE FROM `$table`" ) && str_contains( $query, "`ID` = $root" )
            ? "DELETE FROM $table WHERE 1 = 0"
            : $query;
        add_filter( 'query', $reject );
        try {
            docspress_same( false, wp_delete_post( $root, true ), 'the database rejects deleting the post row' );
            docspress_same( 'publish', get_post_status( $root ), 'the documentation stays published' );
            docspress_same( $root, DocsPress_Single_Documentation::id(), 'the documentation stays selected' );
            docspress_same( 0, wp_get_post_parent_id( $collection ), 'short URLs stay active' );
            docspress_same( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the restore record survives the failed delete' );
        } finally {
            remove_filter( 'query', $reject );
            do_action( 'shutdown' );
        }
        docspress_assert( wp_delete_post( $root, true ) instanceof WP_Post, 'deletion succeeds when retried' );
        docspress_same( 0, DocsPress_Single_Documentation::id(), 'the mode is disabled after the database confirms deletion' );
    }
);

docspress_test_single(
    'the cron retry keeps a collection moved to another documentation before locking',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Retry Selected Manual' );
        $other = docspress_doc( 'Retry Other Manual' );
        $collection = docspress_doc( 'Retry Moved Collection', $root );
        docspress_single_setting( $root );
        $wpdb->update( $wpdb->posts, array( 'post_parent' => $root ), array( 'ID' => $collection ) );
        delete_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT );
        clean_post_cache( $collection );
        get_post( $collection );

        $moved = false;
        $edit = static function ( $sql ) use ( $wpdb, $collection, $other, &$moved ) {
            if ( ! $moved && str_starts_with( $sql, 'INSERT IGNORE' ) && str_contains( $sql, DocsPress_Lock::DOCS_WRITE_OPTION ) ) {
                $moved = true;
                $wpdb->update( $wpdb->posts, array( 'post_parent' => $other, 'post_name' => 'edited-collection' ), array( 'ID' => $collection ) );
            }
            return $sql;
        };
        add_filter( 'query', $edit );
        try {
            do_action( DocsPress_Single_Documentation::RETRY_COLLECTION, get_current_blog_id(), $collection );
        } finally {
            remove_filter( 'query', $edit );
            clean_post_cache( $collection );
        }

        docspress_assert( $moved, 'the edit happened before the retry acquired the lock' );
        docspress_same( $other, wp_get_post_parent_id( $collection ), 'the editor keeps the new parent' );
        docspress_same( 'edited-collection', get_post_field( 'post_name', $collection ), 'the editor keeps the new slug' );
        docspress_same( '', get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the retry leaves no restore record' );
    }
);

function docspress_collection_cron_events( $collection ) {
    $events = array();
    foreach ( _get_cron_array() as $timestamp => $hooks ) {
        foreach ( $hooks[ DocsPress_Single_Documentation::RETRY_COLLECTION ] ?? array() as $event ) {
            if ( array_slice( $event['args'], 0, 2 ) === array( get_current_blog_id(), $collection ) ) {
                $events[ $timestamp ][] = $event['args'];
            }
        }
    }
    return $events;
}

function docspress_run_collection_cron( $collection ) {
    $events = docspress_collection_cron_events( $collection );
    docspress_same( 1, array_sum( array_map( 'count', $events ) ), 'there is exactly one pending event for the collection' );
    foreach ( $events as $timestamp => $queued ) {
        foreach ( $queued as $args ) {
            wp_unschedule_event( $timestamp, DocsPress_Single_Documentation::RETRY_COLLECTION, $args );
            do_action( DocsPress_Single_Documentation::RETRY_COLLECTION, ...$args );
        }
    }
    return array_key_first( $events );
}

docspress_test_single(
    'busy collection retries back off, succeed when the lock clears, and stop after four attempts',
    function () {
        $root = docspress_doc( 'Busy Cron Manual' );
        docspress_single_setting( $root );
        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock );
        try {
            $later = docspress_doc( 'Later Cron Collection', $root );
            $exhausted = docspress_doc( 'Exhausted Cron Collection', $root );
            docspress_assert( (bool) $token, 'another writer holds the lock' );
            docspress_run_collection_cron( $later );
            docspress_same( $root, wp_get_post_parent_id( $later ), 'a busy attempt leaves the collection nested' );
            wp_update_post( array( 'ID' => $later, 'post_title' => 'Updated Pending Collection' ) );

            $previous = 0;
            for ( $attempt = 0; $attempt < 4; ++$attempt ) {
                $timestamp = docspress_run_collection_cron( $exhausted );
                docspress_assert( $timestamp > $previous, 'each busy attempt schedules a longer delay' );
                $previous = $timestamp;
            }
            docspress_same( array(), docspress_collection_cron_events( $exhausted ), 'the final attempt leaves no event in the queue' );
            docspress_same( $root, wp_get_post_parent_id( $exhausted ), 'exhaustion leaves the collection under its original parent' );
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }
        docspress_run_collection_cron( $later );
        docspress_same( array(), docspress_collection_cron_events( $later ), 'successful promotion leaves no retry queued' );
        docspress_same( 0, wp_get_post_parent_id( $later ), 'a later attempt promotes the collection' );
        docspress_same( (string) $root, get_post_meta( $later, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the original parent is recorded' );
    }
);

docspress_test_single(
    'a concurrent editor can change the parent at the moment cron writes',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Concurrent Cron Manual' );
        $other = docspress_doc( 'Concurrent Editor Manual' );
        docspress_single_setting( $root );
        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock );
        try {
            $collection = docspress_doc( 'Concurrent Cron Collection', $root );
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }

        $moved = false;
        $edit = static function ( $sql ) use ( $wpdb, $collection, $other, &$moved ) {
            if ( ! $moved && str_starts_with( $sql, "UPDATE `{$wpdb->posts}`" ) && str_contains( $sql, "`ID` = $collection" ) ) {
                $moved = true;
                $wpdb->update( $wpdb->posts, array( 'post_parent' => $other, 'post_name' => 'editor-owned-slug' ), array( 'ID' => $collection ) );
                clean_post_cache( $collection );
            }
            return $sql;
        };
        add_filter( 'query', $edit );
        try {
            docspress_run_collection_cron( $collection );
        } finally {
            remove_filter( 'query', $edit );
        }

        docspress_assert( $moved, 'the editor changed the collection just before cron wrote' );
        docspress_same( $other, wp_get_post_parent_id( $collection ), 'the editor keeps the new parent' );
        docspress_same( 'editor-owned-slug', get_post_field( 'post_name', $collection ), 'the editor keeps the new slug' );
        docspress_same( '', get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the lost race leaves no tentative restore record' );
        docspress_run_collection_cron( $collection );
        docspress_same( array(), docspress_collection_cron_events( $collection ), 'rechecking the edited collection settles the retry' );
    }
);

docspress_test_single(
    'a failed shutdown lookup cannot confirm deletion of the selected documentation',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Unconfirmed Deletion Manual' );
        $collection = docspress_doc( 'Unconfirmed Deletion Collection', $root );
        docspress_single_setting( $root );
        $table = $wpdb->posts;
        $reject_delete = static fn ( $sql ) => str_starts_with( $sql, "DELETE FROM `$table`" ) && str_contains( $sql, "`ID` = $root" )
            ? "DELETE FROM $table WHERE 1 = 0"
            : $sql;
        add_filter( 'query', $reject_delete );
        try {
            docspress_same( false, wp_delete_post( $root, true ), 'the database rejects the delete' );
        } finally {
            remove_filter( 'query', $reject_delete );
        }

        $lookups = 0;
        $reject_lookup = static function ( $sql ) use ( $table, $root, &$lookups ) {
            if ( preg_match( "/^SELECT (?:\\*|ID) FROM $table WHERE ID = $root(?: |$)/i", $sql ) ) {
                ++$lookups;
                return 'SELECT ID FROM missing_docs_deletion_table';
            }
            return $sql;
        };
        $suppressed = $wpdb->suppress_errors();
        add_filter( 'query', $reject_lookup );
        try {
            do_action( 'shutdown' );
        } finally {
            remove_filter( 'query', $reject_lookup );
            $wpdb->suppress_errors( $suppressed );
        }
        docspress_assert( $lookups > 0, 'the database rejected the deletion confirmation query' );
        docspress_same( 'publish', get_post_status( $root ), 'the selected documentation still exists' );
        docspress_same( $root, DocsPress_Single_Documentation::id(), 'the selection stays enabled' );
        docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection keeps its flat URL' );
        docspress_same( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the original parent remains recorded' );
    }
);

docspress_test_single(
    'rejecting the selection reset preserves the selected documentation and short URLs',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Rejected Reset Manual' );
        $collection = docspress_doc( 'Rejected Reset Collection', $root );
        docspress_single_setting( $root );

        $table = $wpdb->options;
        $reject = static fn ( $query ) => str_starts_with( $query, "UPDATE `$table`" ) && str_contains( $query, "'docspress_v3_settings'" )
            ? "UPDATE $table SET option_value = option_value WHERE 1 = 0"
            : $query;
        $die = static fn () => static function ( $message ) {
            throw new RuntimeException( $message );
        };
        add_filter( 'query', $reject );
        add_filter( 'wp_die_handler', $die );
        try {
            try {
                $deleted = wp_delete_post( $root, true );
            } catch ( RuntimeException $error ) {
                $deleted = false;
            }
            docspress_same( false, $deleted, 'the delete reports failure' );
            docspress_same( 'publish', get_post_status( $root ), 'the selected documentation still exists' );
            docspress_same( $root, DocsPress_Single_Documentation::id(), 'the selection still points to a live post' );
            docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection keeps its short URL' );
            docspress_same( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the original parent is retained' );
        } finally {
            remove_filter( 'query', $reject );
            remove_filter( 'wp_die_handler', $die );
        }
    }
);

docspress_test_single(
    'a collection trashed just before the cron write keeps its desired slug',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Cron Trash Manual' );
        docspress_single_setting( $root );
        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock );
        try {
            $collection = docspress_doc( 'Cron Trash Collection', $root );
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }

        $trashed = false;
        $trash = static function ( $sql ) use ( $wpdb, $collection, &$trashed ) {
            if ( ! $trashed && str_starts_with( $sql, "UPDATE `{$wpdb->posts}`" ) && str_contains( $sql, "`ID` = $collection" ) ) {
                $trashed = true;
                wp_trash_post( $collection );
            }
            return $sql;
        };
        add_filter( 'query', $trash );
        try {
            docspress_run_collection_cron( $collection );
        } finally {
            remove_filter( 'query', $trash );
        }
        docspress_assert( $trashed, 'trash took place just before the background write' );
        docspress_same( 'trash', get_post_status( $collection ), 'the trash status survives the lost race' );
        docspress_same( 'cron-trash-collection', get_post_meta( $collection, '_wp_desired_post_slug', true ), 'WordPress keeps the slug recorded during trash' );
        docspress_run_collection_cron( $collection );
        wp_untrash_post( $collection );
        docspress_same( 'cron-trash-collection', get_post_field( 'post_name', $collection ), 'the restored collection does not get the trash suffix' );
    }
);

docspress_test_single(
    'a concurrent save cannot queue a second retry for the same collection',
    function () {
        $root = docspress_doc( 'Retry Scheduling Manual' );
        docspress_single_setting( $root );
        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock );
        $collection = docspress_doc( 'Retry Scheduling Collection', $root );
        $edited = false;
        $edit = static function ( $pre, $event ) use ( $collection, &$edited ) {
            if ( ! $edited && DocsPress_Single_Documentation::RETRY_COLLECTION === $event->hook ) {
                $edited = true;
                wp_update_post( array( 'ID' => $collection, 'post_title' => 'Edited while scheduling' ) );
            }
            return $pre;
        };
        add_filter( 'pre_schedule_event', $edit, 10, 2 );
        try {
            docspress_run_collection_cron( $collection );
        } finally {
            remove_filter( 'pre_schedule_event', $edit, 10 );
            DocsPress_Lock::release( $lock, '% ' . $token );
        }
        docspress_assert( $edited, 'WordPress saved the collection between inspecting and writing the schedule' );
        docspress_same( 1, array_sum( array_map( 'count', docspress_collection_cron_events( $collection ) ) ), 'a single retry is pending' );
        docspress_run_collection_cron( $collection );
        docspress_same( 'Edited while scheduling', get_the_title( $collection ), 'the pending retry preserves the edit' );
        docspress_same( 0, wp_get_post_parent_id( $collection ), 'the pending retry promotes the collection' );
    }
);

docspress_test_single(
    'an unconfirmed delete keeps the selection when the settings table refuses writes',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Delete Rollback Manual' );
        $collection = docspress_doc( 'Delete Rollback Collection', $root );
        docspress_single_setting( $root );
        $reject_delete = static fn ( $sql ) => str_starts_with( $sql, "DELETE FROM `{$wpdb->posts}`" ) && str_contains( $sql, "`ID` = $root" )
            ? "DELETE FROM {$wpdb->posts} WHERE 1 = 0"
            : $sql;
        add_filter( 'query', $reject_delete );
        try {
            docspress_same( false, wp_delete_post( $root, true ), 'the database rejects the delete' );
        } finally {
            remove_filter( 'query', $reject_delete );
        }

        $reject_setting = static fn ( $sql ) => str_starts_with( $sql, "UPDATE `{$wpdb->options}`" ) && str_contains( $sql, "'docspress_v3_settings'" )
            ? "UPDATE {$wpdb->options} SET option_value = option_value WHERE 1 = 0"
            : $sql;
        $die = static fn () => static function ( $message ) {
            throw new RuntimeException( $message );
        };
        add_filter( 'wp_die_handler', $die );
        add_filter( 'query', $reject_setting );
        try {
            do_action( 'shutdown' );
        } catch ( RuntimeException $error ) {
            docspress_assert( str_contains( $error->getMessage(), 'could not be restored' ), 'the settings write failed' );
        } finally {
            remove_filter( 'query', $reject_setting );
            remove_filter( 'wp_die_handler', $die );
        }
        docspress_same( $root, (int) ( get_option( 'docspress_v3_settings' )['single_documentation_id'] ?? 0 ), 'stored selection was never cleared' );
        docspress_same( $root, DocsPress_Single_Documentation::id(), 'the existing documentation remains selected' );
        docspress_same( 0, wp_get_post_parent_id( $collection ), 'short URLs stay active' );
    }
);

docspress_test_single(
    'a failed final settings write lets WordPress finish deleting the selected documentation',
    function () {
        global $wpdb;

        $root = docspress_doc( 'Confirmed Delete Manual' );
        $collection = docspress_doc( 'Confirmed Delete Collection', $root );
        $archive = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'New docs archive' ) );
        docspress_single_setting( $root );

        $writes = 0;
        $reject_final_write = static function ( $sql ) use ( $wpdb, &$writes ) {
            if ( str_starts_with( $sql, "UPDATE `{$wpdb->options}`" ) && str_contains( $sql, "'docspress_v3_settings'" ) && ++$writes > 1 ) {
                return "UPDATE {$wpdb->options} SET option_value = option_value WHERE 1 = 0";
            }
            return $sql;
        };
        $completed = false;
        $after_delete = static function ( $id ) use ( $root, &$completed ) {
            $completed = $root === $id;
        };
        $die = static fn () => static function ( $message ) {
            throw new RuntimeException( $message );
        };
        add_filter( 'query', $reject_final_write );
        add_filter( 'wp_die_handler', $die );
        add_action( 'after_delete_post', $after_delete );
        try {
            try {
                $deleted = wp_delete_post( $root, true );
            } catch ( RuntimeException $error ) {
                $deleted = false;
            }
            docspress_assert( $deleted instanceof WP_Post, 'the successful deletion is reported to WordPress' );
            docspress_assert( $completed, 'the rest of the WordPress deletion path runs' );
            docspress_same( 2, $writes, 'the initial marker write succeeds but the final reset is refused' );
        } finally {
            remove_filter( 'query', $reject_final_write );
            remove_filter( 'wp_die_handler', $die );
            remove_action( 'after_delete_post', $after_delete );
        }
        docspress_same( null, get_post( $root ), 'the database committed the delete' );
        docspress_same( 0, DocsPress_Single_Documentation::id(), 'the deleted documentation is no longer selected' );
        docspress_same( 0, wp_get_post_parent_id( $collection ), 'the surviving collection stays at the root' );
        list( $status ) = docspress_rest( 'PATCH', '/settings/documentation', array( 'values' => array( 'docs_page_id' => $archive ) ), 1 );
        docspress_same( 200, $status, 'the archive page can be updated afterwards' );
        docspress_same( 0, (int) get_option( 'docspress_v3_settings' )['single_documentation_id'], 'the unrelated save clears the obsolete selection' );
    }
);

docspress_test_single(
    'a leftover expired scheduling lock does not drop the collection retry',
    function () {
        $root = docspress_doc( 'Expired Retry Lock Manual' );
        docspress_single_setting( $root );
        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock );
        $collection = docspress_doc( 'Expired Retry Lock Collection', $root );
        try {
            add_option( 'docspress_collection_retry_' . $collection, ( time() - 31 ) . ' expired-token', '', false );
            docspress_run_collection_cron( $collection );
            docspress_same( 1, array_sum( array_map( 'count', docspress_collection_cron_events( $collection ) ) ), 'the abandoned scheduling lock is replaced and the next retry queued' );
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }
        if ( docspress_collection_cron_events( $collection ) ) {
            docspress_run_collection_cron( $collection );
        }
        docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection is promoted without another save' );
    }
);

$deleted_selection_overlap = static function ( $explicit_off ) {
    return static function () use ( $explicit_off ) {
        global $wpdb;

        $removed = docspress_doc( 'Deleted selection cleanup manual' );
        $replacement = docspress_doc( 'Concurrent selection manual' );
        $collection = docspress_doc( 'Concurrent selection collection', $replacement );
        $archive = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Concurrent archive' ) );
        docspress_single_setting( $removed );
        $writes = 0;
        $reject_final_write = static function ( $sql ) use ( $wpdb, &$writes ) {
            if ( str_starts_with( $sql, "UPDATE `{$wpdb->options}`" ) && str_contains( $sql, "'docspress_v3_settings'" ) && ++$writes > 1 ) {
                return "UPDATE {$wpdb->options} SET option_value = option_value WHERE 1 = 0";
            }
            return $sql;
        };
        add_filter( 'query', $reject_final_write );
        try {
            docspress_assert( wp_delete_post( $removed, true ) instanceof WP_Post, 'the old documentation was removed before the failed reset' );
        } finally {
            remove_filter( 'query', $reject_final_write );
        }

        $attempted = false;
        $selected = false;
        $overlap = static function ( $sql ) use ( $wpdb, $replacement, &$attempted, &$selected ) {
            if ( ! $attempted && str_starts_with( $sql, "UPDATE `{$wpdb->options}`" ) && str_contains( $sql, "'docspress_v3_settings'" ) ) {
                $attempted = true;
                $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
                $competing_token = DocsPress_Lock::acquire( $lock, 0 );
                if ( $competing_token ) {
                    DocsPress_Lock::release( $lock, '% ' . $competing_token );
                    docspress_single_setting( $replacement );
                    $selected = $replacement === DocsPress_Single_Documentation::id();
                }
            }
            return $sql;
        };
        $values = array( 'values' => array( 'docs_page_id' => $archive ) );
        if ( $explicit_off ) {
            $values['values']['single_documentation_id'] = 0;
            $values['expected_layout'] = 0;
        }
        add_filter( 'query', $overlap );
        try {
            list( $status ) = docspress_rest( 'PATCH', '/settings/documentation', $values, 1 );
        } finally {
            remove_filter( 'query', $overlap );
        }
        docspress_same( 200, $status, 'the archive page saves' );
        docspress_assert( $attempted, 'another writer tried to change the layout before the cleanup was committed' );
        docspress_same( false, $selected, 'the competing layout write waits for cleanup' );
        docspress_same( $replacement, wp_get_post_parent_id( $collection ), 'the rejected layout write leaves its collection in place' );
        docspress_single_setting( $replacement );
        docspress_same( $replacement, DocsPress_Single_Documentation::id(), 'the layout can be enabled after cleanup' );
        docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection is flat only after that selection commits' );
    };
};
docspress_test_single(
    'cleaning a deleted selection cannot overwrite a concurrent layout change',
    $deleted_selection_overlap( false )
);
docspress_test_single(
    'explicitly clearing a deleted selection cannot overwrite a concurrent layout change',
    $deleted_selection_overlap( true )
);
