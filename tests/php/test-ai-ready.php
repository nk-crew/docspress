<?php
/**
 * Markdown, editor-only external references and the native Abilities API.
 *
 * @package docspress
 */

// phpcs:disable

docspress_test( 'The format parameter preserves a static front page', function () {
    $front = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Static front page' ) );
    $show_on_front = get_option( 'show_on_front' );
    $page_on_front = get_option( 'page_on_front' );
    update_option( 'show_on_front', 'page' );
    update_option( 'page_on_front', $front );

    $request_uri = $_SERVER['REQUEST_URI'] ?? '/';
    $_SERVER['REQUEST_URI'] = '/?format=markdown';
    $_GET['format'] = 'markdown';
    try {
        $wp = new WP();
        $wp->parse_request();
        $query = new WP_Query();
        $query->query( $wp->query_vars );
        docspress_same( $front, $query->get_queried_object_id(), 'WordPress resolves the static front page' );
        docspress_assert( $query->is_front_page(), 'WordPress keeps the front page template' );
    } finally {
        unset( $_GET['format'] );
        $_SERVER['REQUEST_URI'] = $request_uri;
        update_option( 'show_on_front', $show_on_front );
        update_option( 'page_on_front', $page_on_front );
    }
} );

docspress_test( 'Markdown preserves blocks and resolves relative links', function () {
    $id = docspress_doc( 'Install the widget' );
    wp_update_post( array(
        'ID'           => $id,
        'post_excerpt' => 'A published lead.',
        'post_content' => '<!-- wp:heading --><h2>Requirements</h2><!-- /wp:heading -->'
            . '<ul><li>Install PHP</li></ul><pre><code>printf(&quot;A &amp; B&quot;);</code></pre>'
            . '<p><a href="/support/">Support</a></p><p><a href="#requirements">Requirements</a></p>',
    ) );

    $child = docspress_doc( 'Public child chapter', $id );
    docspress_doc( 'Unpublished child chapter', $id, 0, 'draft' );
    docspress_doc( 'Private child chapter', $id, 0, 'private' );
    $protected = docspress_doc( 'Password child chapter', $id );
    wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
    wp_set_current_user( docspress_user( 'editor' ) );
    try {
        $markdown = DocsPress_Markdown::render( get_post( $id ) );
    } finally {
        wp_set_current_user( 0 );
    }
    foreach ( array( '# Install the widget', 'A published lead.', '[Public child chapter](' . get_permalink( $child ) . ')', '## Requirements', '- Install PHP', 'printf("A & B");', '[Support](' . home_url( '/support/' ) . ')', '[Requirements](' . get_permalink( $id ) . '#requirements)' ) as $expected ) {
        docspress_assert( str_contains( $markdown, $expected ), "Markdown should contain $expected. Got $markdown" );
    }
    foreach ( array( 'Unpublished child chapter', 'Private child chapter', 'Password child chapter' ) as $hidden ) {
        docspress_assert( ! str_contains( $markdown, $hidden ), 'Markdown excludes restricted child links even for an editor' );
    }
    $plain = add_query_arg( array( 'post_type' => 'docs', 'p' => $id ), home_url( '/' ) );
    $plain_link = static fn ( $link, $post ) => $id === $post->ID ? $plain : $link;
    add_filter( 'post_type_link', $plain_link, 10, 2 );
    try {
        $markdown = DocsPress_Markdown::render( get_post( $id ) );
        docspress_assert( str_contains( $markdown, '[Requirements](' . $plain . '#requirements)' ), 'a fragment link keeps plain permalink parameters' );
    } finally {
        remove_filter( 'post_type_link', $plain_link, 10 );
    }

    docspress_assert( DocsPress_Markdown::accepts_markdown( 'text/markdown, text/html;q=0.5' ), 'explicit Markdown is preferred' );
    docspress_assert( ! DocsPress_Markdown::accepts_markdown( 'text/markdown;q=0, */*;q=1' ), 'q=0 excludes Markdown even with a wildcard' );
    docspress_assert( ! DocsPress_Markdown::accepts_markdown( 'text/markdown;q=0.8, text/html' ), 'higher-priority HTML wins' );
    docspress_assert( ! DocsPress_Markdown::accepts_markdown( 'text/markdown;q=0.1, */*;q=1' ), 'the wildcard sets the priority for HTML' );
    docspress_assert( DocsPress_Markdown::accepts_markdown( 'text/markdown;q=0.8, text/html;q=0.1, */*;q=1' ), 'explicit HTML overrides the wildcard' );
    docspress_assert( DocsPress_Markdown::accepts_markdown( 'text/markdown;q=0.8, text/*;charset=iso-8859-1, */*;q=0.1' ), 'a range with a different charset does not match HTML' );
    docspress_assert( ! DocsPress_Markdown::accepts_markdown( 'text/markdown, text/markdown;charset="utf-8";q=0' ), 'an exact charset match overrides the generic Markdown range' );
} );

docspress_test( 'Markdown decodes prose entities and preserves literal Markdown and code', function () {
    $id = docspress_doc( 'Appearance &gt; Editor &amp; Settings' );
    wp_update_post( array(
        'ID'           => $id,
        'post_content' => '<p>Appearance &gt; Editor &amp; Settings &quot;today&#8217;s&quot; [*]</p>'
            . '<p>&gt; Keep this as text, including &lt;mark&gt; and &amp;gt;.</p>'
            . '<p>&lt;!DOCTYPE html&gt; and &amp;co<span>py;</span></p>'
            . '<p>Q&amp;A<br>Use &lt;</p>'
            . '<p><a href="/support/">Support &gt; Settings &amp; Help</a></p>'
            . '<p><a href="https://example.test/?a=1&amp;copy;">https://example.test/?a=1&amp;copy;</a></p>'
            . '<pre><code>Appearance &gt; Editor &amp; Settings &quot;today&#8217;s&quot; &amp;gt;</code></pre>',
    ) );
    $markdown = DocsPress_Markdown::render( get_post( $id ) );

    foreach ( array(
        '# Appearance > Editor & Settings',
        'Appearance > Editor & Settings "today’s" \[\*\]',
        '\> Keep this as text, including \<mark> and \&gt;.',
        '&lt;!DOCTYPE html> and \&copy;',
        "Q&A  \nUse \\<",
        '[Support > Settings & Help](' . home_url( '/support/' ) . ')',
        '<https://example.test/?a=1&copy;>',
        "```\nAppearance > Editor & Settings \"today’s\" &gt;\n```",
    ) as $expected ) {
        docspress_assert( str_contains( $markdown, $expected ), "Markdown should contain $expected. Got $markdown" );
    }
} );

docspress_test( 'References save through REST and stay out of public and subscriber responses', function () {
    $id = docspress_doc( 'Reference fixture' );
    $key = 'docspress_external_references';
    $route = "/wp/v2/docs/$id";
    $reference = "screen:Docs → Feedback\r\nsetting:Title\r\nsetting:Title";
    $edit = static function ( $value ) use ( $route, $key ) {
        $request = new WP_REST_Request( 'POST', $route );
        $request->set_body_params( array( $key => $value ) );
        return rest_do_request( $request );
    };
    $get = static function ( $context ) use ( $route ) {
        $request = new WP_REST_Request( 'GET', $route );
        $request->set_query_params( array( 'context' => $context ) );
        return rest_do_request( $request );
    };

    wp_set_current_user( docspress_user( 'editor' ) );
    try {
        $response = $edit( $reference );
        docspress_same( 200, $response->get_status(), 'valid references save' );
        docspress_same( "screen:Docs → Feedback\nsetting:Title", $get( 'edit' )->get_data()[ $key ] ?? null, 'edit context includes the stored value' );
        $invalid = new WP_REST_Request( 'POST', $route );
        $invalid->set_body_params( array( $key => 'setting:*', 'title' => 'Changed too early' ) );
        docspress_same( 400, rest_do_request( $invalid )->get_status(), 'wildcards cannot be saved' );
        docspress_same( 'Reference fixture', get_post( $id )->post_title, 'invalid references do not partially save the article' );
        docspress_same( 400, $edit( implode( "\n", array_fill( 0, 101, 'setting:Another' ) ) )->get_status(), 'the field rejects 101 lines' );
        docspress_assert( ! array_key_exists( $key, $get( 'view' )->get_data() ), 'view context should omit the references even for editors' );

        wp_set_current_user( docspress_user( 'subscriber' ) );
        docspress_same( 403, $edit( 'setting:No' )->get_status(), 'subscriber cannot write references' );
        docspress_same( 403, $get( 'edit' )->get_status(), 'subscriber cannot read edit context' );

        wp_set_current_user( 0 );
        docspress_assert( ! array_key_exists( $key, $get( 'view' )->get_data() ), 'public REST response should omit references' );
    } finally {
        wp_set_current_user( 0 );
    }
} );

docspress_test( 'Abilities respect doc permissions, exact references and draft retries', function () {
    $public = docspress_doc( 'Gasket public' );
    $draft = docspress_doc( 'Gasket draft', 0, 0, 'draft' );
    $private = docspress_doc( 'Gasket private', 0, 0, 'private' );
    $password = docspress_doc( 'Gasket password' );
    wp_update_post( array( 'ID' => $password, 'post_password' => 'fixture-only', 'post_content' => 'Hidden fixture detail' ) );
    $path = 'C:\\GasketHub';
    wp_update_post( array( 'ID' => $public, 'post_content' => wp_slash( $path ) ) );
    update_post_meta( $public, DocsPress_External_References::META, "screen:Docs – Gasket\nsetting:GasketTitle" );
    update_post_meta( $draft, DocsPress_External_References::META, 'setting:GasketTitle suffix' );
    update_post_meta( $private, DocsPress_External_References::META, 'setting:GASKETTITLE' );
    update_post_meta( $password, DocsPress_External_References::META, 'screen:setting:GasketTitle' );

    $search = wp_get_ability( 'docspress/search-docs' );
    $read = wp_get_ability( 'docspress/read-doc' );
    $create = wp_get_ability( 'docspress/create-draft' );
    $find = wp_get_ability( 'docspress/find-by-reference' );
    $input = array( 'request_id' => 'draft-fixture', 'title' => 'A new article', 'content' => '<p>Draft content.</p>', 'parent_id' => $public );

    docspress_assert( is_wp_error( $search->execute( array( 'query' => 'Gasket' ) ) ), 'anonymous search is denied' );

    try {
        wp_set_current_user( docspress_user( 'subscriber' ) );
        docspress_same( array( $public ), array_column( $search->execute( array( 'query' => 'Gasket' ) )['articles'], 'id' ), 'subscriber sees only public matches' );
        docspress_same( array( $public ), array_column( $search->execute( array( 'query' => $path ) )['articles'], 'id' ), 'ability finds a literal path containing a backslash' );
        foreach ( array( $draft, $private, $password ) as $id ) {
            docspress_assert( is_wp_error( $read->execute( array( 'id' => $id ) ) ), 'subscriber cannot read a restricted article' );
        }
        docspress_assert( is_wp_error( $find->execute( array( 'reference' => 'setting:GasketTitle' ) ) ), 'subscriber cannot infer a private reference' );
        docspress_assert( is_wp_error( $create->execute( $input ) ), 'subscriber cannot create a draft' );

        wp_set_current_user( docspress_user( 'editor' ) );
        $exact = $find->execute( array( 'reference' => 'setting:GasketTitle' ) );
        docspress_same( array( $public ), array_column( $exact['articles'], 'id' ), 'exact search does not match partial or differently cased references' );
        $prefix = array_column( $find->execute( array( 'reference' => 'setting:GasketTit*' ) )['articles'], 'id' );
        sort( $prefix );
        docspress_same( array( $public, $draft ), $prefix, 'prefix search includes draft the editor may edit' );
        docspress_assert( str_contains( $read->execute( array( 'id' => $password ) )['markdown'], 'Hidden fixture detail' ), 'editor can read protected content' );

        $overlap = null;
        $during_insert = static function ( $data ) use ( $create, $input, &$overlap ) {
            if ( null === $overlap && 'docs' === $data['post_type'] && 'draft' === $data['post_status'] ) {
                $overlap = false;
                $overlap = $create->execute( $input );
            }
            return $data;
        };
        add_filter( 'wp_insert_post_data', $during_insert );
        try {
            $first = $create->execute( $input );
        } finally {
            remove_filter( 'wp_insert_post_data', $during_insert );
        }
        docspress_assert( is_wp_error( $overlap ) && 409 === $overlap->get_error_data()['status'], 'overlapping retry is told to wait' );
        docspress_assert( is_array( $first ), is_wp_error( $first ) ? $first->get_error_message() : 'first draft returns its ID' );
        docspress_same( 'draft', get_post_status( $first['id'] ), 'ability never publishes an article' );
        docspress_same( $public, wp_get_post_parent_id( $first['id'] ), 'requested parent was saved' );
        docspress_same( $first, $create->execute( $input ), 'retry returns the same draft' );
        $drafts = get_posts( array( 'post_type' => 'docs', 'post_status' => 'draft', 'title' => $input['title'] ) );
        docspress_same( array( $first['id'] ), wp_list_pluck( $drafts, 'ID' ), 'only one draft exists after retry' );
    } finally {
        wp_set_current_user( 0 );
    }
} );

docspress_test( 'Private password-protected articles require both read and edit access', function () {
    global $wpdb;

    $post = docspress_doc( 'Restricted spindle', 0, 0, 'private' );
    $wpdb->update( $wpdb->posts, array( 'post_password' => 'fixture-only' ), array( 'ID' => $post ) );
    clean_post_cache( $post );
    $editor = docspress_user( 'editor' );
    $user = new WP_User( $editor );
    $user->add_cap( 'read_private_docs', false );
    wp_set_current_user( $editor );

    try {
        docspress_assert( current_user_can( 'edit_post', $post ), 'fixture user can edit the protected article' );
        docspress_assert( ! current_user_can( 'read_post', $post ), 'fixture user cannot read private articles' );
        $result = wp_get_ability( 'docspress/search-docs' )->execute( array( 'query' => 'spindle' ) );
        docspress_same( array(), $result['articles'], 'search ability hides the private article' );
        docspress_assert( is_wp_error( wp_get_ability( 'docspress/read-doc' )->execute( array( 'id' => $post ) ) ), 'read ability hides the private article' );
    } finally {
        $user->remove_cap( 'read_private_docs' );
        wp_set_current_user( 0 );
    }
} );

docspress_test( 'Ability search keeps title matches ahead of newer articles that only mention the term', function () {
    $title_match = docspress_doc( 'Needlework' );
    wp_update_post( array( 'ID' => $title_match, 'post_date' => '2025-01-01 00:00:00' ) );
    for ( $i = 0; $i < 20; ++$i ) {
        $body_match = docspress_doc( "Example $i" );
        wp_update_post( array( 'ID' => $body_match, 'post_content' => 'A section on needlework.' ) );
    }

    wp_set_current_user( docspress_user( 'subscriber' ) );
    try {
        $result = wp_get_ability( 'docspress/search-docs' )->execute( array( 'query' => 'needlework' ) );
        docspress_same( $title_match, $result['articles'][0]['id'] ?? null, 'the title match comes first' );
        $excluded = wp_get_ability( 'docspress/search-docs' )->execute( array( 'query' => '-needlework' ) );
        docspress_assert( ! empty( $excluded['articles'] ), 'a query with only an exclusion returns the other articles' );
        docspress_assert( ! in_array( $title_match, array_column( $excluded['articles'], 'id' ), true ), 'the exclusion removes the title match' );
    } finally {
        wp_set_current_user( 0 );
    }
} );

docspress_test( 'A stale draft retry cannot replace a lease another request just took', function () {
    wp_set_current_user( docspress_user( 'editor' ) );
    $create = wp_get_ability( 'docspress/create-draft' );
    $input = array( 'request_id' => 'expired-lease-fixture', 'title' => 'Recovered draft', 'content' => 'Draft content' );
    $key = 'docspress_draft_' . hash( 'sha256', get_current_user_id() . ':' . $input['request_id'] );
    $old_claim = ( time() - 360 ) . ' stopped-request';
    $fresh_claim = time() . ' another-request';
    add_option( $key, $old_claim, '', false );

    $interleaved = false;
    $before_claim = static function ( $sql ) use ( $key, $fresh_claim, &$interleaved ) {
        if ( ! $interleaved && str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, $key ) ) {
            $interleaved = true;
            update_option( $key, $fresh_claim, false );
        }
        return $sql;
    };
    add_filter( 'query', $before_claim );

    try {
        $rejected = $create->execute( $input );
        docspress_assert( $interleaved, 'another request took the stale lease before the first tried to write' );
        docspress_assert( is_wp_error( $rejected ) && 409 === $rejected->get_error_data()['status'], 'a stale contender cannot replace the new holder' );
        wp_cache_delete( $key, 'options' );
        docspress_same( $fresh_claim, get_option( $key ), 'a rejected contender leaves the new holder in place' );

        update_option( $key, $old_claim, false );
        $result = $create->execute( $input );
        $drafts = get_posts( array( 'post_type' => 'docs', 'post_status' => 'draft', 'title' => $input['title'] ) );
        docspress_same( array( $result['id'] ), wp_list_pluck( $drafts, 'ID' ), 'a stopped request is recovered once' );
        docspress_same( 'article', DocsPress_Help_Center::context_for_post( $result['id'] )['view'], 'draft without a parent is a library article' );
        docspress_same( $result, $create->execute( $input ), 'another retry returns the saved draft' );
    } finally {
        remove_filter( 'query', $before_claim );
        delete_option( $key );
        wp_set_current_user( 0 );
    }
} );

docspress_test( 'An expired draft writer returns the draft already saved by its retry', function () {
    global $wpdb;

    $author = docspress_user( 'editor' );
    wp_set_current_user( $author );
    $create = wp_get_ability( 'docspress/create-draft' );
    $input = array( 'request_id' => 'resumed-writer-fixture', 'title' => 'Resumed draft writer', 'content' => "Draft content: 100% 'quoted', with (parentheses)." );
    $hash = hash( 'sha256', $author . ':' . $input['request_id'] );
    $lock = 'docspress_draft_' . $hash;
    $guid = 'urn:docspress:draft:' . $hash . ':shared';
    $retry = null;
    $database_options = array( $wpdb->reconnect_retries, $wpdb->suppress_errors );
    $save_options = null;
    $other_post = null;
    $insert_other_post = static function ( $data ) use ( $guid, &$other_post ) {
        if ( null === $other_post && $guid === $data['guid'] ) {
            $other_post = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'draft', 'post_title' => $guid ), true );
        }
        return $data;
    };
    add_filter( 'wp_insert_post_data', $insert_other_post );
    $before_insert = static function ( $sql ) use ( $wpdb, $create, $input, $lock, $guid, &$retry ) {
        if ( null === $retry && str_starts_with( $sql, "INSERT INTO `{$wpdb->posts}`" ) && str_contains( $sql, $guid ) ) {
            $retry = false;
            $wpdb->update( $wpdb->options, array( 'option_value' => ( time() - 360 ) . ' paused-writer' ), array( 'option_name' => $lock ) );
            $retry = $create->execute( $input );
        }
        return $sql;
    };
    add_filter( 'query', $before_insert );
    $observe_query = static function ( $sql ) use ( $wpdb ) {
        if ( 'SELECT 1' === $sql ) {
            docspress_doc( 'Post from a query listener' );
        }
        if ( str_starts_with( $sql, "INSERT INTO `{$wpdb->posts}`" ) ) {
            return $sql . ' /* fixture query listener */';
        }
        return $sql;
    };
    add_filter( 'query', $observe_query, 20 );
    $observe_save = static function ( $id, $post ) use ( $wpdb, $guid, &$save_options ) {
        if ( $guid === $post->guid ) {
            $save_options = array( $wpdb->reconnect_retries, $wpdb->suppress_errors );
        }
    };
    add_action( 'save_post_docs', $observe_save, 10, 2 );

    try {
        $first = $create->execute( $input );
        $drafts = get_posts( array( 'post_type' => 'docs', 'post_status' => 'draft', 'title' => $input['title'], 'author' => $author ) );
        docspress_assert( is_array( $retry ), 'the retry saved a draft while the original writer was paused' );
        docspress_same( 1, count( $drafts ), 'exactly one draft was saved' );
        docspress_same( $retry['id'] ?? null, $first['id'] ?? null, 'the resumed writer returns the retry draft ID' );
        docspress_same( array( $retry['id'] ?? null ), wp_list_pluck( $drafts, 'ID' ), 'the returned draft is the one stored' );
        docspress_same( $input['content'], $drafts[0]->post_content ?? null, 'the draft content is saved verbatim' );
        docspress_same( $database_options, $save_options, 'post hooks retain the normal database settings' );
        docspress_same( 'post', get_post_type( $other_post ), 'an unrelated post can use the GUID as its title' );
    } finally {
        remove_filter( 'wp_insert_post_data', $insert_other_post );
        remove_filter( 'query', $before_insert );
        remove_filter( 'query', $observe_query, 20 );
        remove_action( 'save_post_docs', $observe_save );
        delete_option( $lock );
        wp_set_current_user( 0 );
    }
} );

docspress_test( 'A library draft retry repairs missing metadata without creating another article', function () {
    wp_set_current_user( docspress_user( 'editor' ) );
    $create = wp_get_ability( 'docspress/create-draft' );
    $input = array( 'request_id' => 'library-marker-fixture', 'title' => 'Library recovery', 'content' => 'Draft content' );
    $block_meta = static fn ( $check, $id, $key ) => DocsPress_Collection_Items::SHARED_META === $key ? false : $check;

    try {
        add_filter( 'add_post_metadata', $block_meta, 10, 3 );
        $incomplete = $create->execute( $input );
        docspress_assert( is_wp_error( $incomplete ), 'a draft missing its library marker can be retried' );
        remove_filter( 'add_post_metadata', $block_meta );

        $result = $create->execute( $input );
        $drafts = get_posts( array( 'post_type' => 'docs', 'post_status' => 'draft', 'title' => $input['title'] ) );
        docspress_same( array( $result['id'] ), wp_list_pluck( $drafts, 'ID' ), 'the original draft is reused' );
        docspress_same( 'article', DocsPress_Help_Center::context_for_post( $result['id'] )['view'], 'the draft appears as a library article after retry' );
    } finally {
        remove_filter( 'add_post_metadata', $block_meta );
        wp_set_current_user( 0 );
    }
} );
