<?php
/**
 * Manager REST routes.
 *
 * @package docspress
 */

// phpcs:disable

$admin = 1;

docspress_test(
    'a 2.x tree keeps its order and article URLs when the manager lists it',
    function () use ( $admin ) {
        $documentation = docspress_doc( 'Legacy Product', 0, 50 );
        $c1      = docspress_doc( 'Legacy Start', $documentation, 2 );
        $c2      = docspress_doc( 'Legacy Guides', $documentation, 1 );
        $a2      = docspress_doc( 'Second', $c1, 2 );
        $a1      = docspress_doc( 'First', $c1, 1 );
        $nested  = docspress_doc( 'Deep child', $a1, 1 );
        $before  = array_map( 'get_permalink', array( $a1, $a2, $nested ) );

        list( $status, $data ) = docspress_rest( 'GET', "/documentation/$documentation", array(), $admin );
        docspress_same( 200, $status, 'documentation listing status' );
        docspress_same( array( 'Legacy Guides', 'Legacy Start' ), wp_list_pluck( $data['collections'], 'title' ), 'collections follow menu_order' );
        docspress_same( array( 'First', 'Deep child', 'Second' ), docspress_rows( $documentation, $c1, $admin ), 'articles follow menu_order, nested ones under their parent' );
        docspress_same( 1, $data['collections'][1]['items'][1]['depth'], 'nested 2.x article keeps its depth' );
        docspress_same( home_url( '/docs/legacy-product/legacy-start/first/deep-child/' ), $before[2], 'nested article URL' );
        docspress_same( $before, array_map( 'get_permalink', array( $a1, $a2, $nested ) ), 'URLs did not change' );
    }
);

docspress_test(
    'docs, collections and articles are created once per request ID',
    function () use ( $admin ) {
        list( $status, $documentation ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'documentation', 'title' => 'Created Documentation', 'request_id' => 'req-documentation-0001' ), $admin );
        docspress_same( 200, $status, 'create documentation' );
        docspress_same( 'publish', get_post_status( $documentation['id'] ), 'documentation is published' );

        list( , $collection ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'Created Collection', 'parent' => $documentation['id'] ), $admin );
        list( , $first )      = docspress_rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => 'Created Article', 'parent' => $collection['id'], 'request_id' => 'req-article-0001' ), $admin );
        list( , $again )      = docspress_rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => 'Created Article', 'parent' => $collection['id'], 'request_id' => 'req-article-0001' ), $admin );

        docspress_same( true, $first['created'], 'first request creates' );
        docspress_same( false, $again['created'], 'repeated request does not create' );
        docspress_same( $first['id'], $again['id'], 'repeated request returns the same article' );
        docspress_same( 'draft', get_post_status( $first['id'] ), 'new article is a draft' );
        docspress_same( array( 'Created Article' ), docspress_rows( $documentation['id'], $collection['id'], $admin ), 'one article in the collection' );

        list( $status ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'Nowhere', 'parent' => $first['id'] ), $admin );
        docspress_same( 400, $status, 'a collection cannot go under an article' );

        list( $status ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => '  ', 'parent' => $collection['id'] ), $admin );
        docspress_same( 400, $status, 'an empty title is refused' );
    }
);

docspress_test(
    'a shared article shows in two docs and the library says where',
    function () use ( $admin ) {
        $p1      = docspress_doc( 'Share One' );
        $c1      = docspress_doc( 'Help One', $p1 );
        $p2      = docspress_doc( 'Share Two' );
        $c2      = docspress_doc( 'Help Two', $p2 );
        $article = docspress_doc( 'Licenses', $c1 );
        $url     = get_permalink( $article );

        list( $status ) = docspress_rest( 'POST', '/share', array( 'id' => $article ), $admin );
        docspress_same( 200, $status, 'make shared' );
        docspress_same( $url, get_permalink( $article ), 'making shared keeps the URL' );

        list( $status ) = docspress_rest( 'POST', '/share', array( 'id' => $c1 ), $admin );
        docspress_same( 400, $status, 'a collection cannot become shared' );

        docspress_doc( 'Before', $c2, 5 );
        docspress_doc( 'After', $c2, 9 );
        list( , $placed ) = docspress_rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $c2, 'article' => $article, 'title' => 'Licensing' ), $admin );
        list( , $again )  = docspress_rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $c2, 'article' => $article ), $admin );
        docspress_same( $placed['id'], $again['id'], 'placing it twice in one collection keeps one placement' );

        list( $status ) = docspress_rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $c1, 'article' => $article ), $admin );
        docspress_same( 409, $status, 'its own collection already holds it' );

        docspress_same( array( 'Before', 'After', 'Licensing' ), docspress_rows( $p2, $c2, $admin ), 'second documentation lists it last, with its own title' );

        list( , $library ) = docspress_rest( 'GET', '/shared', array(), $admin );
        $entry             = wp_list_filter( $library, array( 'id' => $article ) );
        $entry             = reset( $entry );
        docspress_same(
            array( 'Share One › Help One', 'Share Two › Help Two' ),
            array_map(
                function ( $place ) {
                    return $place['documentation']['title'] . ' › ' . $place['collection']['title'];
                },
                $entry['places']
            ),
            'where shown'
        );

        list( , $new_shared ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'shared', 'title' => 'Refunds' ), $admin );
        docspress_same( 0, wp_get_post_parent_id( $new_shared['id'] ), 'a new shared article sits in the library' );
        list( , $tree ) = docspress_rest( 'GET', '/tree', array(), $admin );
        docspress_assert( ! in_array( 'Refunds', wp_list_pluck( $tree['docs'], 'title' ), true ), 'the library article is not a documentation' );
        docspress_assert( in_array( $new_shared['id'], DocsPress_Collection_Items::get_shared_root_ids(), true ), 'the docs home can skip it' );
    }
);

docspress_test(
    'links accept full or site addresses and refuse the rest',
    function () use ( $admin ) {
        $documentation    = docspress_doc( 'Link Documentation' );
        $collection = docspress_doc( 'Link Collection', $documentation );

        foreach ( array( 'https://example.com/changelog', 'http://localhost:8080/x', '/changelog/' ) as $url ) {
            list( $status ) = docspress_rest( 'POST', '/items', array( 'kind' => 'link', 'collection' => $collection, 'title' => 'Changelog', 'url' => $url ), $admin );
            docspress_same( 200, $status, "accepts $url" );
        }

        foreach ( array( 'javascript:alert(1)', 'example.com', 'ftp://example.com/file', 'https://', '//evil.test/x', 'https://exa mple.com', '' ) as $url ) {
            list( $status, $data ) = docspress_rest( 'POST', '/items', array( 'kind' => 'link', 'collection' => $collection, 'title' => 'Bad', 'url' => $url ), $admin );
            docspress_same( 400, $status, "refuses '$url'" );
        }

        docspress_same( 'docspress_invalid_url', $data['code'], 'error code for a bad address' );
        docspress_same( array( 'Changelog', 'Changelog', 'Changelog' ), docspress_rows( $documentation, $collection, $admin ), 'only valid links were added' );
    }
);

docspress_test(
    'a move to another documentation can be undone and repeating it changes nothing',
    function () use ( $admin ) {
        $p1  = docspress_doc( 'Move One' );
        $c1  = docspress_doc( 'Move Col One', $p1 );
        $p2  = docspress_doc( 'Move Two' );
        $c2  = docspress_doc( 'Move Col Two', $p2 );
        $a   = docspress_doc( 'Alpha', $c1, 1 );
        $b   = docspress_doc( 'Bravo', $c1, 2 );
        $c   = docspress_doc( 'Charlie', $c1, 3 );
        $x   = docspress_doc( 'Xray', $c2, 1 );
        $url = get_permalink( $b );

        $move           = array( 'id' => $b, 'parent' => $c2, 'before' => $x, 'from' => $c1 );
        list( , $done ) = docspress_rest( 'POST', '/move', $move, $admin );
        docspress_same( array( 'Bravo', 'Xray' ), docspress_rows( $p2, $c2, $admin ), 'moved before Xray' );
        docspress_same( array( 'Alpha', 'Charlie' ), docspress_rows( $p1, $c1, $admin ), 'left its old collection' );

        list( $status ) = docspress_rest( 'POST', '/move', $move, $admin );
        docspress_same( 200, $status, 'repeating the move is accepted' );
        docspress_same( array( 'Bravo', 'Xray' ), docspress_rows( $p2, $c2, $admin ), 'repeating the move changes nothing' );

        docspress_rest( 'POST', '/move', $done['undo'], $admin );
        docspress_same( array( 'Alpha', 'Bravo', 'Charlie' ), docspress_rows( $p1, $c1, $admin ), 'undo puts it back in its place' );
        docspress_same( $url, get_permalink( $b ), 'undo restores the URL' );
    }
);

docspress_test(
    'moving a row up or down inside its collection reorders it, and undo puts it back',
    function () use ( $admin ) {
        $documentation = docspress_doc( 'Reorder Documentation' );
        $col     = docspress_doc( 'Reorder Col', $documentation );
        $a       = docspress_doc( 'Ant', $col, 0 );
        $b       = docspress_doc( 'Bee', $col, 1 );
        $c       = docspress_doc( 'Cat', $col, 2 );

        list( , $up ) = docspress_rest( 'POST', '/move', array( 'id' => $c, 'parent' => $col, 'before' => $b, 'from' => $col ), $admin );
        docspress_same( array( 'Ant', 'Cat', 'Bee' ), docspress_rows( $documentation, $col, $admin ), 'Cat moved up one' );

        docspress_rest( 'POST', '/move', $up['undo'], $admin );
        docspress_same( array( 'Ant', 'Bee', 'Cat' ), docspress_rows( $documentation, $col, $admin ), 'undo puts Cat back last' );

        docspress_rest( 'POST', '/move', array( 'id' => $a, 'parent' => $col, 'after' => $b, 'from' => $col ), $admin );
        docspress_same( array( 'Bee', 'Ant', 'Cat' ), docspress_rows( $documentation, $col, $admin ), 'Ant moved down one' );
    }
);

docspress_test(
    'a shared article is never shown twice in one collection',
    function () use ( $admin ) {
        $p1      = docspress_doc( 'Twice One' );
        $c1      = docspress_doc( 'Twice Home', $p1 );
        $p2      = docspress_doc( 'Twice Two' );
        $c2      = docspress_doc( 'Twice Other', $p2 );
        $article = docspress_doc( 'Twice Shared', $c1 );
        docspress_rest( 'POST', '/share', array( 'id' => $article ), $admin );
        list( , $placed ) = docspress_rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $c2, 'article' => $article ), $admin );

        list( $status ) = docspress_rest( 'POST', '/move', array( 'id' => $article, 'parent' => $c2, 'from' => $c1 ), $admin );
        docspress_same( 409, $status, 'the article cannot move where it is already placed' );
        list( $status ) = docspress_rest( 'POST', '/move', array( 'id' => $placed['id'], 'parent' => $c1, 'from' => $c2 ), $admin );
        docspress_same( 409, $status, 'the placement cannot move into the article\'s own collection' );
        docspress_same( array( 'Twice Shared' ), docspress_rows( $p2, $c2, $admin ), 'one row in the other collection' );

        // Nested 2.x rows count too: a parent article in Twice Other with the shared article placed beside it.
        $nested_parent  = docspress_doc( 'Twice Parent', $c2 );
        list( $status ) = docspress_rest( 'POST', '/move', array( 'id' => $article, 'parent' => $nested_parent, 'from' => $c1 ), $admin );
        docspress_same( 409, $status, 'the article cannot go under an article in a collection that shows it' );

        $holder = docspress_doc( 'Twice Holder', $c1 );
        docspress_rest( 'POST', '/move', array( 'id' => $article, 'parent' => $holder, 'from' => $c1 ), $admin );
        list( $status ) = docspress_rest( 'POST', '/move', array( 'id' => $holder, 'parent' => $c2, 'from' => $c1 ), $admin );
        docspress_same( 409, $status, 'an article holding the shared article cannot move where it is placed' );
    }
);

docspress_test(
    'a duplicated article keeps its password',
    function () use ( $admin ) {
        $documentation = docspress_doc( 'Copy Documentation' );
        $col     = docspress_doc( 'Copy Col', $documentation );
        $secret  = wp_insert_post( array( 'post_type' => 'docs', 'post_status' => 'publish', 'post_title' => 'Locked', 'post_parent' => $col, 'post_password' => 'synthetic-pass' ) );

        list( , $copy ) = docspress_rest( 'POST', '/duplicate', array( 'id' => $secret ), $admin );
        docspress_same( 'synthetic-pass', get_post_field( 'post_password', $copy['id'] ), 'password copied' );
        docspress_same( array( 'Locked', 'Locked Copy' ), docspress_rows( $documentation, $col, $admin ), 'copy sits right after the original' );
    }
);

docspress_test(
    'two people moving different articles at once both keep their change',
    function () use ( $admin ) {
        $editor  = docspress_user( 'editor' );
        $documentation = docspress_doc( 'Race Documentation' );
        $col     = docspress_doc( 'Race Col', $documentation );
        $other   = docspress_doc( 'Race Other', $documentation );
        $a       = docspress_doc( 'One', $col, 1 );
        $b       = docspress_doc( 'Two', $col, 2 );
        $c       = docspress_doc( 'Three', $col, 3 );

        // Both saw the same list: One, Two, Three.
        docspress_rest( 'POST', '/move', array( 'id' => $c, 'parent' => $col, 'before' => $a, 'from' => $col ), $admin );
        docspress_rest( 'POST', '/move', array( 'id' => $a, 'parent' => $col, 'after' => $c, 'from' => $col ), $editor );
        docspress_same( array( 'Three', 'One', 'Two' ), docspress_rows( $documentation, $col, $admin ), 'both moves landed' );

        // The editor still thinks Two is in Race Col, but the admin moved it away.
        docspress_rest( 'POST', '/move', array( 'id' => $b, 'parent' => $other, 'from' => $col ), $admin );
        list( $status, $data ) = docspress_rest( 'POST', '/move', array( 'id' => $b, 'parent' => $col, 'position' => 'start', 'from' => $col ), $editor );
        docspress_same( 409, $status, 'a stale move is refused' );
        docspress_same( 'docspress_conflict', $data['code'], 'conflict code' );
        docspress_same( $other, wp_get_post_parent_id( $b ), 'the first change stays' );
    }
);

docspress_test(
    'moves keep each kind at its level',
    function () use ( $admin ) {
        $documentation = docspress_doc( 'Level Documentation' );
        $col     = docspress_doc( 'Level Col', $documentation );
        $article = docspress_doc( 'Level Article', $col );

        foreach ( array( array( $col, $col ), array( $documentation, $col ), array( $article, 0 ), array( $col, $article ) ) as $case ) {
            list( $status ) = docspress_rest( 'POST', '/move', array( 'id' => $case[0], 'parent' => $case[1] ), $admin );
            docspress_same( 400, $status, "move {$case[0]} under {$case[1]} is refused" );
        }
    }
);

docspress_test(
    'trash takes everything inside and restore brings back each status',
    function () use ( $admin ) {
        $documentation = docspress_doc( 'Trash Documentation' );
        $col     = docspress_doc( 'Trash Col', $documentation );
        $draft   = docspress_doc( 'Trash Draft', $col, 1, 'draft' );
        $live    = docspress_doc( 'Trash Live', $col, 2 );
        $url     = get_permalink( $live );

        list( , $link ) = docspress_rest( 'POST', '/items', array( 'kind' => 'link', 'collection' => $col, 'title' => 'Site', 'url' => 'https://example.com' ), $admin );

        list( , $trashed ) = docspress_rest( 'POST', '/trash', array( 'ids' => array( $col ) ), $admin );
        docspress_same( 4, count( $trashed['ids'] ), 'collection, two articles and the link' );
        docspress_same( 'trash', get_post_status( $live ), 'article trashed' );
        docspress_same( 'trash', get_post_status( $link['id'] ), 'link trashed' );

        docspress_rest( 'POST', '/restore', array( 'ids' => $trashed['ids'] ), $admin );
        docspress_same( 'draft', get_post_status( $draft ), 'draft comes back as draft' );
        docspress_same( 'publish', get_post_status( $live ), 'published comes back published' );
        docspress_same( 'publish', get_post_status( $link['id'] ), 'link comes back' );
        docspress_same( $url, get_permalink( $live ), 'URL comes back' );
    }
);

docspress_test(
    'only a user who can publish brings back a published doc',
    function () use ( $admin ) {
        $documentation = docspress_doc( 'Restore Documentation' );
        $col     = docspress_doc( 'Restore Col', $documentation );
        $live    = docspress_doc( 'Restore Live', $col );
        list( , $trashed ) = docspress_rest( 'POST', '/trash', array( 'ids' => array( $live ) ), $admin );

        $role = get_role( 'editor' );
        $role->remove_cap( 'publish_docs' );
        list( $status ) = docspress_rest( 'POST', '/restore', array( 'ids' => $trashed['ids'] ), docspress_user( 'editor' ) );
        $role->add_cap( 'publish_docs' );
        docspress_same( 403, $status, 'a non-publisher cannot restore it' );
        docspress_same( 'trash', get_post_status( $live ), 'it stays in the trash' );

        docspress_rest( 'POST', '/restore', array( 'ids' => $trashed['ids'] ), docspress_user( 'editor' ) );
        docspress_same( 'publish', get_post_status( $live ), 'a publisher restores it as published' );
    }
);

docspress_test(
    'roles keep their rights',
    function () use ( $admin ) {
        $documentation = docspress_doc( 'Role Documentation' );
        $col     = docspress_doc( 'Role Col', $documentation );

        list( $status ) = docspress_rest( 'GET', '/tree' );
        docspress_same( 401, $status, 'anonymous cannot list' );

        foreach ( array( 'author', 'contributor', 'subscriber' ) as $role ) {
            $user           = docspress_user( $role );
            list( $status ) = docspress_rest( 'GET', '/tree', array(), $user );
            docspress_same( 403, $status, "$role cannot list" );
            list( $status ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => 'Nope', 'parent' => $col ), $user );
            docspress_same( 403, $status, "$role cannot create" );
            list( $status ) = docspress_rest( 'POST', '/trash', array( 'ids' => array( $col ) ), $user );
            docspress_same( 403, $status, "$role cannot trash" );
        }

        $editor                = docspress_user( 'editor' );
        list( $status, $data ) = docspress_rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => 'Editor article', 'parent' => $col ), $editor );
        docspress_same( 200, $status, 'editor creates' );
        list( $status )        = docspress_rest( 'POST', '/trash', array( 'ids' => array( $data['id'] ) ), $editor );
        docspress_same( 200, $status, 'editor trashes' );
    }
);

docspress_test(
    'listing a documentation takes the same number of queries for 20 and 200 articles',
    function () use ( $admin ) {
        global $wpdb;

        $count = function ( $articles ) use ( $admin, $wpdb ) {
            $documentation = docspress_doc( "Perf $articles" );
            $cols    = array( docspress_doc( 'Perf A', $documentation ), docspress_doc( 'Perf B', $documentation ) );
            for ( $i = 0; $i < $articles; $i++ ) {
                docspress_doc( "Perf article $i", $cols[ $i % 2 ], $i );
            }
            wp_cache_flush();
            $before = $wpdb->num_queries;
            list( $status ) = docspress_rest( 'GET', "/documentation/$documentation", array(), $admin );
            docspress_same( 200, $status, 'listing status' );
            return $wpdb->num_queries - $before;
        };

        $small = $count( 20 );
        $large = $count( 200 );
        docspress_assert( $small > 0, 'queries are counted' );
        docspress_same( $small, $large, 'queries for 20 and 200 articles' );
    }
);

docspress_test(
    'two moves in one collection at the same moment both land, or the second is refused',
    function () use ( $admin ) {
        $documentation    = docspress_doc( 'Race Documentation' );
        $collection = docspress_doc( 'Race Collection', $documentation );
        $a          = docspress_doc( 'Race A', $collection, 1 );
        $b          = docspress_doc( 'Race B', $collection, 2 );
        $c          = docspress_doc( 'Race C', $collection, 3 );
        $d          = docspress_doc( 'Race D', $collection, 4 );

        // While the first move saves, a second editor moves C after A in the same collection.
        $second = null;
        $race   = function () use ( &$second, &$race, $admin, $collection, $a, $c ) {
            remove_action( 'pre_post_update', $race );
            $second = docspress_rest( 'POST', '/move', array( 'id' => $c, 'parent' => $collection, 'after' => $a, 'from' => $collection ), $admin );
            wp_set_current_user( $admin );
        };
        add_action( 'pre_post_update', $race );

        list( $status ) = docspress_rest( 'POST', '/move', array( 'id' => $d, 'parent' => $collection, 'before' => $a, 'from' => $collection ), $admin );
        remove_action( 'pre_post_update', $race );

        docspress_same( 200, $status, 'first move' );
        docspress_assert( null !== $second, 'the second move ran while the first was saving' );

        if ( 409 === $second[0] ) {
            docspress_same( 'docspress_conflict', $second[1]['code'], 'refused second move uses the conflict response' );
            docspress_same( array( 'Race D', 'Race A', 'Race B', 'Race C' ), docspress_rows( $documentation, $collection, $admin ), 'first move kept' );
        } else {
            docspress_same( array( 'Race D', 'Race A', 'Race C', 'Race B' ), docspress_rows( $documentation, $collection, $admin ), 'both moves kept' );
        }
    }
);

docspress_test(
    'a write waits for the write before it, and takes over a lock left by a request that died',
    function () use ( $admin ) {
        global $wpdb;

        $documentation    = docspress_doc( 'Wait Documentation' );
        $collection = docspress_doc( 'Wait Collection', $documentation );
        $a          = docspress_doc( 'Wait A', $collection, 1 );
        $b          = docspress_doc( 'Wait B', $collection, 2 );
        $lock       = DocsPress_REST_Manager::LOCK_OPTION;

        // Another write holds the lock and finishes while this one waits.
        $wpdb->insert( $wpdb->options, array( 'option_name' => $lock, 'option_value' => time() . ' other', 'autoload' => 'off' ) );
        $finish = function ( $query ) use ( &$finish, $wpdb, $lock ) {
            if ( false !== strpos( $query, 'SELECT option_value' ) && false !== strpos( $query, $lock ) ) {
                remove_filter( 'query', $finish );
                $wpdb->delete( $wpdb->options, array( 'option_name' => $lock ) );
            }
            return $query;
        };
        add_filter( 'query', $finish );
        list( $status ) = docspress_rest( 'POST', '/move', array( 'id' => $b, 'parent' => $collection, 'before' => $a ), $admin );
        remove_filter( 'query', $finish );
        docspress_same( 200, $status, 'move after the other write finished' );
        docspress_same( array( 'Wait B', 'Wait A' ), docspress_rows( $documentation, $collection, $admin ), 'move applied' );

        $wpdb->insert( $wpdb->options, array( 'option_name' => $lock, 'option_value' => ( time() - 60 ) . ' dead', 'autoload' => 'off' ) );
        list( $status ) = docspress_rest( 'POST', '/move', array( 'id' => $a, 'parent' => $collection, 'before' => $b ), $admin );
        docspress_same( 200, $status, 'move after a dead request' );
        docspress_same( array( 'Wait A', 'Wait B' ), docspress_rows( $documentation, $collection, $admin ), 'move applied' );
        docspress_same( null, $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock ) ), 'lock released' );
    }
);

docspress_test(
    'a long write renews its lock with every post it saves, and never touches a lock another write took over',
    function () use ( $admin ) {
        global $wpdb;

        $documentation    = docspress_doc( 'Renew Documentation' );
        $collection = docspress_doc( 'Renew Collection', $documentation );
        docspress_doc( 'Renew A', $collection, 1 );
        docspress_doc( 'Renew B', $collection, 2 );
        $lock = DocsPress_REST_Manager::LOCK_OPTION;

        // After the first copy, the lock looks a minute old; the next copy must renew it.
        $seen  = array();
        $watch = function () use ( &$seen, $wpdb, $lock ) {
            $value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock ) );
            if ( ! $seen ) {
                $wpdb->update( $wpdb->options, array( 'option_value' => preg_replace( '/^\d+/', (string) ( time() - 60 ), $value ) ), array( 'option_name' => $lock ) );
            }
            $seen[] = (int) $value;
        };
        add_action( 'wp_insert_post', $watch );
        list( $status ) = docspress_rest( 'POST', '/duplicate', array( 'id' => $collection ), $admin );
        remove_action( 'wp_insert_post', $watch );

        docspress_same( 200, $status, 'duplicate' );
        docspress_assert( count( $seen ) > 1, 'the copy saved more than one post' );
        docspress_assert( $seen[1] >= time() - 5, 'the lock was renewed after it looked a minute old' );

        // Another write takes the lock over in the middle of this one.
        $other = time() . ' other';
        $take  = function () use ( &$take, $wpdb, $lock, $other ) {
            remove_action( 'wp_insert_post', $take );
            $wpdb->update( $wpdb->options, array( 'option_value' => $other ), array( 'option_name' => $lock ) );
        };
        add_action( 'wp_insert_post', $take );
        docspress_rest( 'POST', '/duplicate', array( 'id' => $collection ), $admin );
        docspress_same( $other, $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock ) ), 'the other write keeps its lock' );
        $wpdb->delete( $wpdb->options, array( 'option_name' => $lock ) );
    }
);
