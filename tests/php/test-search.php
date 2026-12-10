<?php
/**
 * Search route: JSON grouped by documentation, heading anchors, visibility, and the 2.x HTML answer.
 *
 * @package docspress
 */

// phpcs:disable

function docspress_search( $params, $user_id = 0 ) {
    wp_set_current_user( $user_id );
    DocsPress_Help_Center::forget();
    $request = new WP_REST_Request( 'GET', '/docspress/v1/search' );
    $request->set_query_params( $params );
    $response = rest_do_request( $request );
    wp_set_current_user( 0 );

    return $response->get_data();
}

function docspress_search_ids( $data ) {
    $ids = array();
    foreach ( $data['groups'] as $group ) {
        $ids = array_merge( $ids, wp_list_pluck( $group['items'], 'id' ) );
    }
    return $ids;
}

$sr            = array();
$sr['alpha']   = docspress_doc( 'S Alpha', 0, 500 );
$sr['setup']   = docspress_doc( 'S Setup', $sr['alpha'], 1 );
$sr['install'] = docspress_doc( 'S Zebra install', $sr['setup'], 1 );
$sr['draft']   = docspress_doc( 'S Zebra draft', $sr['setup'], 2, 'draft' );
$sr['private'] = docspress_doc( 'S Zebra private', $sr['setup'], 3, 'private' );
$sr['locked']  = docspress_doc( 'S Zebra locked', $sr['setup'], 4 );
$sr['hidden']  = docspress_doc( 'S Hidden collection', $sr['alpha'], 2, 'draft' );
$sr['orphan']  = docspress_doc( 'S Zebra orphan', $sr['hidden'], 1 );
$sr['shared']  = docspress_doc( 'S Zebra shared', $sr['setup'], 5 );
$sr['beta']    = docspress_doc( 'S Beta', 0, 501 );
$sr['basics']  = docspress_doc( 'S Basics', $sr['beta'], 1 );
$sr['blocks']  = docspress_doc( 'S Zebra blocks', $sr['basics'], 1 );
wp_update_post( array( 'ID' => $sr['install'], 'post_content' => '<!-- wp:heading --><h2 class="wp-block-heading">Overview</h2><!-- /wp:heading --><p>Plain words.</p><!-- wp:heading --><h2 class="wp-block-heading">Zebra requirements</h2><!-- /wp:heading --><p>Stripes needed.</p>' ) );
wp_update_post( array( 'ID' => $sr['locked'], 'post_password' => 'secret' ) );
update_post_meta( $sr['shared'], 'docspress_shared', '1' );
docspress_hc_item( 'shared', $sr['basics'], 2, array( 'docspress_article' => $sr['shared'] ) );

docspress_test(
    'search groups results by documentation, the reader\'s documentation first, and links to the matching heading',
    function () use ( $sr ) {
        $data = docspress_search( array( 's' => 'zebra', 'format' => 'json', 'documentation' => $sr['beta'] ) );
        docspress_same( array( 'S Beta', 'S Alpha' ), wp_list_pluck( wp_list_pluck( $data['groups'], 'documentation' ), 'title' ), 'Beta first' );
        docspress_same( array( true, false ), wp_list_pluck( $data['groups'], 'current' ), 'only Beta is current' );

        $data = docspress_search( array( 's' => 'zebra', 'format' => 'json', 'documentation' => $sr['alpha'] ) );
        docspress_same( 'S Alpha', $data['groups'][0]['documentation']['title'], 'Alpha first when the reader is in Alpha' );
        $install = wp_list_filter( $data['groups'][0]['items'], array( 'id' => $sr['install'] ) );
        $install = reset( $install );
        docspress_same( get_permalink( $sr['install'] ) . '#zebra-requirements', $install['url'], 'result leads to the heading' );
        docspress_same( array( 'id' => 'zebra-requirements', 'text' => 'Zebra requirements' ), $install['heading'], 'heading named' );
        docspress_same( 'S Setup', $install['collection'], 'collection named' );
        docspress_same( 'Overview Plain words. Zebra requirements Stripes needed.', $install['excerpt'], 'excerpt keeps words of separate blocks apart' );
    }
);

docspress_test(
    'search never shows drafts, private or password-protected articles to readers who cannot read them',
    function () use ( $sr ) {
        $reader = docspress_search_ids( docspress_search( array( 's' => 'zebra', 'format' => 'json' ) ) );
        foreach ( array( 'draft', 'private', 'locked', 'orphan' ) as $key ) {
            docspress_assert( ! in_array( $sr[ $key ], $reader, true ), "anonymous reader does not get $key" );
        }
        docspress_assert( in_array( $sr['install'], $reader, true ), 'anonymous reader gets the published article' );

        $author = docspress_search_ids( docspress_search( array( 's' => 'zebra', 'format' => 'json' ), docspress_user( 'author' ) ) );
        docspress_assert( ! in_array( $sr['locked'], $author, true ), 'an author who cannot edit it does not get the protected article' );

        $editor = docspress_search_ids( docspress_search( array( 's' => 'zebra', 'format' => 'json' ), docspress_user( 'editor' ) ) );
        docspress_assert( in_array( $sr['private'], $editor, true ), 'an editor gets the private article' );
        docspress_assert( in_array( $sr['locked'], $editor, true ), 'an editor gets the protected article' );
        docspress_assert( ! in_array( $sr['draft'], $editor, true ), 'an editor never gets a draft' );

        $html = docspress_search( array( 's' => 'zebra', 'child_of' => $sr['alpha'] ) );
        foreach ( array( 'draft', 'private', 'locked' ) as $key ) {
            docspress_assert( false === strpos( $html, "/s-zebra-$key/" ) && false === strpos( $html, 'p=' . $sr[ $key ] . '"' ), "HTML answer hides $key from readers" );
        }
        docspress_assert( false !== strpos( $html, get_permalink( $sr['install'] ) ), 'HTML answer lists the published article' );
        $html = docspress_search( array( 's' => 'zebra', 'child_of' => $sr['alpha'] ), docspress_user( 'editor' ) );
        docspress_assert( false !== strpos( $html, '/s-zebra-private/"' ), 'HTML answer in a documentation includes private articles for editors' );
    }
);

docspress_test(
    'a shared article shows in the reader\'s documentation when that documentation places it',
    function () use ( $sr ) {
        $find = function ( $documentation ) use ( $sr ) {
            $data = docspress_search( array( 's' => 'zebra shared', 'format' => 'json', 'documentation' => $documentation ) );
            docspress_same( 1, count( $data['groups'] ), 'one group' );
            return array( $data['groups'][0]['documentation']['title'], $data['groups'][0]['items'][0]['url'], $data['groups'][0]['items'][0]['collection'] );
        };
        docspress_same( array( 'S Beta', add_query_arg( 'docs_documentation', 's-beta', get_permalink( $sr['shared'] ) ), 'S Basics' ), $find( $sr['beta'] ), 'in Beta' );
        docspress_same( array( 'S Alpha', get_permalink( $sr['shared'] ), 'S Setup' ), $find( $sr['alpha'] ), 'in Alpha' );
        docspress_same( array( 'S Alpha', get_permalink( $sr['shared'] ), 'S Setup' ), $find( 0 ), 'where it lives on the docs home' );
    }
);

docspress_test(
    'an empty search offers the reader\'s collections, and the 2.x HTML answer stays the default',
    function () use ( $sr ) {
        $data = docspress_search( array( 's' => 'qqnothingmatches', 'format' => 'json', 'documentation' => $sr['alpha'] ) );
        docspress_same( array(), $data['groups'], 'no groups' );
        docspress_same( 'S Alpha', $data['browse']['title'], 'browse names the documentation' );
        docspress_same( array( 'S Setup' ), wp_list_pluck( $data['browse']['items'], 'title' ), 'readable collections only' );

        $data = docspress_search( array( 's' => 'qqnothingmatches', 'format' => 'json' ) );
        docspress_assert( in_array( 'S Beta', wp_list_pluck( $data['browse']['items'], 'title' ), true ), 'on the docs home it offers docs' );

        $html = docspress_search( array( 's' => 'zebra' ) );
        docspress_assert( is_string( $html ) && false !== strpos( $html, '<ul class="docspress-search-list">' ) && false !== strpos( $html, get_permalink( $sr['blocks'] ) ), 'HTML list by default' );
    }
);

docspress_test(
    'search opens the dialog from the sidebar, and a DocSearch site keeps its own search',
    function () use ( $sr ) {
        $saved = get_option( 'docspress_v3_single' );

        $html = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $sr['install'] );
        docspress_assert( false !== strpos( $html, 'data-docspress-search="' . $sr['alpha'] . '"' ), 'sidebar opener carries the documentation' );
        docspress_same( 'dialog', docspress()->script_vars()['search']['mode'], 'dialog mode by default' );

        update_option( 'docspress_v3_single', array_merge( (array) $saved, array( 'sidebar_show_search' => 'docsearch', 'docsearch_app_id' => 'APP', 'docsearch_api_key' => 'KEY', 'docsearch_index_name' => 'INDEX' ) ) );
        $html = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $sr['install'] );
        docspress_assert( false !== strpos( $html, '<div class="docspress-docsearch" data-docsearch-app-id="APP" data-docsearch-api-key="KEY" data-docsearch-index-name="INDEX"></div>' ), 'DocSearch container rendered' );
        docspress_assert( false === strpos( $html, 'data-docspress-search' ), 'no dialog opener with DocSearch' );
        docspress_same( 'docsearch', docspress()->script_vars()['search']['mode'], 'the dialog stays off with DocSearch' );

        update_option( 'docspress_v3_single', $saved );
    }
);

docspress_test(
    'search results carry plain titles, no collection for a collection itself, and a documentation links to itself',
    function () use ( $sr ) {
        $quote = docspress_doc( "S Don't zebra & co", $sr['setup'], 9 );
        $data  = docspress_search( array( 's' => 'zebra', 'format' => 'json', 'documentation' => $sr['alpha'] ) );
        $found = wp_list_filter( $data['groups'][0]['items'], array( 'id' => $quote ) );
        docspress_same( 'S Don’t zebra & co', reset( $found )['title'], 'title decoded' );
        wp_update_post( array( 'ID' => $quote, 'post_excerpt' => 'Q&amp;A here' ) );
        $data  = docspress_search( array( 's' => 'zebra', 'format' => 'json', 'documentation' => $sr['alpha'] ) );
        $found = wp_list_filter( $data['groups'][0]['items'], array( 'id' => $quote ) );
        docspress_same( 'Q&A here', reset( $found )['excerpt'], 'excerpt decoded' );

        $data  = docspress_search( array( 's' => 'S Setup', 'format' => 'json' ) );
        $found = wp_list_filter( $data['groups'][0]['items'], array( 'id' => $sr['setup'] ) );
        docspress_same( '', reset( $found )['collection'], 'a collection is not its own collection' );

        $data  = docspress_search( array( 's' => 'S Alpha', 'format' => 'json', 'documentation' => $sr['alpha'] ) );
        $found = wp_list_filter( $data['groups'][0]['items'], array( 'id' => $sr['alpha'] ) );
        docspress_same( get_permalink( $sr['alpha'] ), reset( $found )['url'], 'documentation links to itself' );
        wp_delete_post( $quote, true );
    }
);

docspress_test(
    'a trimmed search result ends in a plain-text ellipsis',
    function () use ( $sr ) {
        $post = docspress_doc( 'S Quartz guide', $sr['setup'], 9 );
        wp_update_post(
            array(
                'ID'           => $post,
                'post_content' => '<p>One two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen twenty twenty-one twenty-two twenty-three twenty-four twenty-five.</p>',
            )
        );

        $expected = 'One two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen twenty twenty-one twenty-two twenty-three twenty-four';
        $query    = array( 's' => 'quartz', 'format' => 'json' );
        $data     = docspress_search( $query );
        docspress_same( $expected . '…', $data['groups'][0]['items'][0]['excerpt'], 'the REST response uses a literal ellipsis after 24 words' );

        $localize = static function ( $translation, $text ) {
            return '&hellip;' === $text ? ' <span>[continued]&hellip;</span>' : $translation;
        };
        add_filter( 'gettext_default', $localize, 10, 2 );
        $data = docspress_search( $query );
        remove_filter( 'gettext_default', $localize );
        docspress_same( $expected . ' [continued]…', $data['groups'][0]['items'][0]['excerpt'], 'the REST response preserves the translated suffix as plain text' );
        wp_delete_post( $post, true );
    }
);

docspress_test(
    'an author finds their own protected article, and readers never get articles under a private collection',
    function () use ( $sr ) {
        add_role( 'docs_writer', 'Docs writer', array( 'read' => true, 'edit_docs' => true, 'edit_published_docs' => true, 'publish_docs' => true ) );
        $author = wp_insert_user( array( 'user_login' => 'test-docs-writer', 'user_pass' => wp_generate_password(), 'user_email' => 'docs-writer@example.test', 'role' => 'docs_writer' ) );
        $own    = wp_insert_post( array( 'post_type' => 'docs', 'post_status' => 'publish', 'post_title' => 'S Zebra own locked', 'post_parent' => $sr['setup'], 'post_password' => 'x', 'post_author' => $author ) );
        docspress_assert( in_array( $own, docspress_search_ids( docspress_search( array( 's' => 'zebra', 'format' => 'json' ), $author ) ), true ), 'author gets their own protected article' );
        docspress_assert( ! in_array( $own, docspress_search_ids( docspress_search( array( 's' => 'zebra', 'format' => 'json' ) ) ), true ), 'reader does not' );

        $others = array();
        for ( $i = 0; $i < 12; $i++ ) {
            $others[] = wp_insert_post( array( 'post_type' => 'docs', 'post_status' => 'publish', 'post_title' => "S Wombat locked $i", 'post_parent' => $sr['setup'], 'menu_order' => -20 + $i, 'post_password' => 'x', 'post_author' => 1 ) );
        }
        $public = docspress_doc( 'S Wombat public', $sr['setup'], 30 );
        $html   = docspress_search( array( 's' => 'wombat', 'child_of' => $sr['alpha'] ), $author );
        docspress_assert( false !== strpos( $html, 's-wombat-public' ) && false === strpos( $html, 's-wombat-locked' ), 'others\' protected articles do not use up the writer\'s HTML page' );
        $mine = docspress_doc( 'S Writer closed', $sr['alpha'], 8, 'private' );
        wp_update_post( array( 'ID' => $mine, 'post_author' => $author ) );
        $kid  = docspress_doc( 'S Wombat in writer closed', $mine, 1 );
        $html = docspress_search( array( 's' => 'wombat', 'child_of' => $sr['alpha'] ), $author );
        docspress_assert( false !== strpos( $html, 's-wombat-in-writer-closed' ), 'a writer gets articles under their own private collection' );
        foreach ( array_merge( $others, array( $public, $kid, $mine ) ) as $id ) {
            wp_delete_post( $id, true );
        }

        $closed = docspress_doc( 'S Closed collection', $sr['alpha'], 7, 'private' );
        $inside = docspress_doc( 'S Zebra inside closed', $closed, 1 );
        $html   = docspress_search( array( 's' => 'zebra', 'child_of' => $sr['alpha'] ) );
        docspress_assert( false === strpos( $html, 's-zebra-inside-closed' ), 'HTML answer leaves it out for readers' );
        docspress_assert( ! in_array( $inside, docspress_search_ids( docspress_search( array( 's' => 'zebra', 'format' => 'json' ) ) ), true ), 'JSON answer leaves it out for readers' );
        wp_delete_post( $own, true );
        wp_delete_user( $author );
        remove_role( 'docs_writer' );
        wp_delete_post( $inside, true );
        wp_delete_post( $closed, true );
    }
);

docspress_test(
    'matches in other docs cannot crowd the reader\'s documentation out of the results',
    function () use ( $sr ) {
        $many = array();
        for ( $i = 0; $i < 55; $i++ ) {
            $many[] = docspress_doc( "S Quokka block $i", $sr['basics'], 10 + $i );
        }
        $mine = docspress_doc( 'S Habitat', $sr['setup'], 20 );
        wp_update_post( array( 'ID' => $mine, 'post_content' => 'A quokka lives here.' ) );
        $data = docspress_search( array( 's' => 'quokka', 'format' => 'json', 'documentation' => $sr['alpha'] ) );
        docspress_same( 'S Alpha', $data['groups'][0]['documentation']['title'] ?? null, 'Alpha group first' );
        docspress_same( array( $mine ), wp_list_pluck( $data['groups'][0]['items'], 'id' ), 'Alpha match kept' );
        foreach ( array_merge( $many, array( $mine ) ) as $id ) {
            wp_delete_post( $id, true );
        }
    }
);
