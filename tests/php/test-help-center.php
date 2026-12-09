<?php
/**
 * Help center: navigation model, shared article context and block rendering.
 *
 * @package docspress
 */

// phpcs:disable

/**
 * Point the main query at a doc (or the docs home) as a front-end request would, then render block markup.
 */
function docspress_hc_render( $markup, $post_id = 0, $documentation = '', $user_id = 0 ) {
    wp_set_current_user( $user_id );
    unset( $_GET['docs_documentation'] );
    if ( $documentation ) {
        $_GET['docs_documentation'] = $documentation;
    }

    $query = $post_id ? new WP_Query( array( 'post_type' => 'docs', 'p' => $post_id, 'post_status' => array( 'publish', 'private' ) ) ) : new WP_Query( array( 'post_type' => 'docs' ) );
    if ( ! $post_id ) {
        $query->is_post_type_archive = true;
        $query->is_archive           = true;
    }
    $GLOBALS['wp_query']     = $query;
    $GLOBALS['wp_the_query'] = $query;
    $GLOBALS['post']         = $post_id ? get_post( $post_id ) : null;
    DocsPress_Help_Center::forget();

    $html = do_blocks( $markup );

    unset( $_GET['docs_documentation'] );
    wp_set_current_user( 0 );

    return $html;
}

function docspress_hc_item( $kind, $collection, $order, $meta ) {
    $id = wp_insert_post( array( 'post_type' => 'docspress_item', 'post_status' => 'publish', 'post_title' => '', 'post_parent' => $collection, 'menu_order' => $order ) );
    update_post_meta( $id, 'docspress_item_kind', $kind );
    foreach ( $meta as $key => $value ) {
        update_post_meta( $id, $key, $value );
    }
    return $id;
}

/**
 * Text between the first match of a start marker and the next end marker.
 */
function docspress_hc_slice( $html, $start, $end ) {
    $from = strpos( $html, $start );
    if ( false === $from ) {
        return '';
    }
    $to = strpos( $html, $end, $from );
    return substr( $html, $from, false === $to ? null : $to - $from );
}

$hc = array();
$hc['p1']      = docspress_doc( 'HC Alpha', 0, 100 );
$hc['c1']      = docspress_doc( 'HC Start', $hc['p1'], 1 );
$hc['a1']      = docspress_doc( 'HC Install', $hc['c1'], 1 );
$hc['a2']      = docspress_doc( 'HC Configure', $hc['c1'], 2 );
$hc['deep']    = docspress_doc( 'HC Deep child', $hc['a2'], 1 );
$hc['draft']   = docspress_doc( 'HC Draft', $hc['c1'], 3, 'draft' );
$hc['private'] = docspress_doc( 'HC Private', $hc['c1'], 4, 'private' );
$hc['c2']      = docspress_doc( 'HC Help', $hc['p1'], 2 );
$hc['lic']     = docspress_doc( 'HC Licenses', $hc['c2'], 1 );
$hc['empty']   = docspress_doc( 'HC Empty collection', $hc['p1'], 3 );
$hc['p2']      = docspress_doc( 'HC Beta', 0, 101 );
$hc['c3']      = docspress_doc( 'HC Basics', $hc['p2'], 1 );
$hc['b1']      = docspress_doc( 'HC First block', $hc['c3'], 1 );
$hc['hidden']  = docspress_doc( 'HC Unreleased shared', 0, 102, 'draft' );
update_post_meta( $hc['lic'], 'docspress_shared', '1' );
update_post_meta( $hc['hidden'], 'docspress_shared', '1' );
wp_update_post( array( 'ID' => $hc['a1'], 'post_content' => '<h2>Requirements</h2><p>Text.</p><h3>Server</h3><p>More.</p><h2>Requirements</h2><h2 id="kept">Own id</h2>' ) );
wp_update_post( array( 'ID' => $hc['p1'], 'post_excerpt' => 'Alpha tagline.' ) );
docspress_hc_item( 'link', $hc['c2'], 2, array( 'docspress_url' => 'https://example.com/changelog' ) );
wp_update_post( array( 'ID' => docspress_hc_item( 'link', $hc['c2'], 3, array( 'docspress_url' => '/docs/' ) ), 'post_title' => 'HC Site link' ) );
$changelog = get_posts( array( 'post_type' => 'docspress_item', 'post_parent' => $hc['c2'], 'meta_key' => 'docspress_url', 'meta_value' => 'https://example.com/changelog', 'fields' => 'ids' ) );
wp_update_post( array( 'ID' => $changelog[0], 'post_title' => 'HC Changelog' ) );
docspress_hc_item( 'shared', $hc['c3'], 2, array( 'docspress_article' => $hc['lic'] ) );
docspress_hc_item( 'shared', $hc['c3'], 3, array( 'docspress_article' => $hc['hidden'] ) );
docspress_hc_item( 'shared', $hc['c3'], 4, array( 'docspress_article' => $hc['a2'] ) );

docspress_test(
    'the block editor reads ordered navigation through docs REST records without exposing it in ordinary responses',
    function () use ( $hc ) {
        $request = new WP_REST_Request( 'GET', '/wp/v2/docs/' . $hc['p2'] );

        try {
            update_post_meta( $hc['a2'], 'docspress_shared', '1' );
            wp_set_current_user( 1 );
            DocsPress_Help_Center::forget();
            $response = rest_do_request( $request );
            docspress_assert( ! array_key_exists( 'docspress_structure', $response->get_data() ), 'ordinary docs responses keep their original shape' );

            $request->set_param( '_fields', 'id,docspress_structure' );
            $response = rest_do_request( $request );
            $group    = $response->get_data()['docspress_structure']['groups'][0];
            docspress_same( 'HC Basics', $group['title'], 'the navigation keeps the collection heading' );
            docspress_same( array( $hc['b1'], $hc['lic'], $hc['a2'] ), wp_list_pluck( $group['items'], 'id' ), 'shared articles appear in reading order and drafts are excluded' );

            $excerpt = new WP_REST_Request( 'GET', '/wp/v2/docs/' . $hc['p1'] );
            $excerpt->set_param( '_fields', 'id,docspress_structure' );
            docspress_same( 'Alpha tagline.', rest_do_request( $excerpt )->get_data()['docspress_structure']['excerpt'], 'a written docs summary is available to the editor' );

            $search = new WP_REST_Request( 'GET', '/wp/v2/docs' );
            $search->set_param( '_fields', 'id,docspress_structure' );
            $search->set_param( 'search', 'HC Install' );
            $match = rest_do_request( $search )->get_data()[0]['docspress_structure'];
            docspress_same( '', $match['excerpt'], 'an article without a written summary has no lead' );
            docspress_assert( str_contains( $match['searchExcerpt'], 'Text.' ), 'search still shows a generated snippet from the article body' );

            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
            $response = rest_do_request( $request );
            docspress_assert( ! array_key_exists( 'docspress_structure', $response->get_data() ), 'readers cannot request editor navigation data' );
        } finally {
            delete_post_meta( $hc['a2'], 'docspress_shared' );
            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
        }
    }
);

docspress_test(
    'the editor receives structure for editable shared drafts and readable private documentation',
    function () use ( $hc ) {
        $draft = new WP_REST_Request( 'GET', '/wp/v2/docs/' . $hc['hidden'] );
        $draft->set_param( '_fields', 'id,docspress_structure' );
        $draft->set_param( 'context', 'edit' );
        $private = new WP_REST_Request( 'GET', '/wp/v2/docs' );
        $private->set_param( '_fields', 'id,docspress_structure' );
        $private->set_param( 'include', array( $hc['p2'] ) );
        $private->set_param( 'status', array( 'publish', 'private' ) );

        try {
            wp_set_current_user( 1 );
            wp_update_post( array( 'ID' => $hc['p2'], 'post_status' => 'private' ) );
            DocsPress_Help_Center::forget();

            $response = rest_do_request( $draft );
            docspress_same( 200, $response->get_status(), 'the editor can read the draft' );
            docspress_same( true, $response->get_data()['docspress_structure']['shared'], 'the draft is an article in the library' );

            $response = rest_do_request( $private );
            docspress_same( 200, $response->get_status(), 'the editor can query readable private records' );
            $docs = $response->get_data();
            docspress_same( $hc['p2'], $docs[0]['id'], 'the private documentation is present' );
            docspress_same( 'HC Basics', $docs[0]['docspress_structure']['groups'][0]['title'], 'the private documentation keeps its navigation' );

            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
            docspress_same( 401, rest_do_request( $draft )->get_status(), 'anonymous users cannot read an editable draft' );
            $response = rest_do_request( $private );
            $details  = $response->get_data()['data']['details']['status'];
            docspress_same( 400, $response->get_status(), 'WordPress rejects the collection status argument' );
            docspress_same( 'rest_forbidden_status', $details['code'], 'anonymous users cannot query private records' );
            docspress_same( 401, $details['data']['status'], 'the underlying failure is an authorization error' );
        } finally {
            wp_set_current_user( 1 );
            wp_update_post( array( 'ID' => $hc['p2'], 'post_status' => 'publish' ) );
            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
        }
    }
);

docspress_test(
    'reader rendering selects the WordPress router only for compatible AJAX settings',
    function () use ( $hc ) {
        $theme = get_stylesheet();
        $key   = DocsPress_Settings_Upgrade::option_name( 'docspress_single' );
        $saved = get_option( $key );
        $markup = '<!-- wp:docspress/help-center /-->';

        try {
            switch_theme( 'twentytwentyfive' );
            docspress_assert( wp_is_block_theme(), 'the reader router uses a real block theme' );

            update_option( $key, array( 'ajax' => 'on' ) );
            $html = docspress_hc_render( $markup, $hc['a1'] );
            docspress_assert( str_contains( $html, 'data-wp-router-region="docspress/reader"' ), 'default article navigation has a WordPress region' );

            $show_admin_bar_before = $GLOBALS['show_admin_bar'] ?? null;
            add_filter( 'show_admin_bar', '__return_true' );
            try {
                $html = docspress_hc_render( $markup, $hc['a1'], '', 1 );
                docspress_assert( str_contains( $html, 'data-wp-router-region="docspress/reader"' ), 'the toolbar does not prevent interactive navigation' );
            } finally {
                remove_filter( 'show_admin_bar', '__return_true' );
                $GLOBALS['show_admin_bar'] = $show_admin_bar_before;
            }

            update_option( $key, array( 'ajax' => 'off' ) );
            $html = docspress_hc_render( $markup, $hc['a1'] );
            docspress_assert( ! str_contains( $html, 'data-wp-router-region="docspress/reader"' ), 'disabling AJAX leaves normal links' );
            docspress_assert( str_contains( $html, 'data-wp-on--click="actions.copy"' ), 'controls still work without the router' );

            update_option( $key, array( 'ajax' => 'on', 'ajax_custom_js' => 'void new_page;' ) );
            $html = docspress_hc_render( $markup, $hc['a1'] );
            docspress_assert( str_contains( $html, 'data-docspress-ajax="1"' ), 'configured code retains the legacy AJAX path' );
            docspress_assert( ! str_contains( $html, 'data-wp-router-region="docspress/reader"' ), 'legacy settings retain the original response payload' );
        } finally {
            switch_theme( $theme );
            if ( false === $saved ) {
                delete_option( $key );
            } else {
                update_option( $key, $saved );
            }
        }
    }
);

docspress_test(
    'the sidebar lists two levels, nested 2.x articles flat, links, and never drafts or private articles for readers',
    function () use ( $hc ) {
        DocsPress_Help_Center::forget();
        $nav = DocsPress_Help_Center::get_nav( $hc['p1'] );
        docspress_same( array( 'HC Start', 'HC Help' ), wp_list_pluck( $nav, 'title' ), 'collections in order, the empty one left out' );
        docspress_same( array( 'HC Install', 'HC Configure', 'HC Deep child' ), wp_list_pluck( $nav[0]['items'], 'title' ), 'articles in tree order, nested one flat' );
        docspress_same( array( 'HC Licenses', 'HC Changelog', 'HC Site link' ), wp_list_pluck( $nav[1]['items'], 'title' ), 'links keep their place' );
        docspress_same( array( false, true, false ), wp_list_pluck( $nav[1]['items'], 'external' ), 'only the off-site link is external' );

        wp_set_current_user( 1 );
        DocsPress_Help_Center::forget();
        $nav = DocsPress_Help_Center::get_nav( $hc['p1'] );
        docspress_assert( in_array( 'Private: HC Private', wp_list_pluck( $nav[0]['items'], 'title' ), true ), 'an administrator sees the private article' );
        docspress_assert( ! in_array( 'HC Draft', wp_list_pluck( $nav[0]['items'], 'title' ), true ), 'drafts never show in the sidebar' );
        wp_set_current_user( 0 );
        DocsPress_Help_Center::forget();
    }
);

docspress_test(
    'a shared article placed in another documentation shows only when it is published, and links back with that documentation',
    function () use ( $hc ) {
        DocsPress_Help_Center::forget();
        $items = DocsPress_Help_Center::get_nav( $hc['p2'] )[0]['items'];
        docspress_same( array( 'HC First block', 'HC Licenses' ), wp_list_pluck( $items, 'title' ), 'draft shared article and an article that is not shared stay out' );
        docspress_same( add_query_arg( 'docs_documentation', 'hc-beta', get_permalink( $hc['lic'] ) ), $items[1]['url'], 'placement link carries the documentation' );
    }
);

docspress_test(
    'a shared article opened from a documentation shows that documentation, also on a direct link; a wrong documentation falls back to its own',
    function () use ( $hc ) {
        $html = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $hc['lic'], 'hc-beta' );
        $nav  = docspress_hc_slice( $html, '<nav class="docspress-nav"', '</nav>' );
        docspress_assert( false !== strpos( $nav, '<h2 data-docspress-nav-label>HC Basics</h2>' ), 'Beta sidebar shown' );
        docspress_assert( false === strpos( $nav, 'HC Start' ), 'Alpha sidebar not shown' );
        docspress_assert( false !== strpos( $nav, 'aria-current="page">HC Licenses<' ), 'shared article marked in the Beta sidebar' );
        $crumbs = docspress_hc_slice( $html, '<nav class="docspress-breadcrumbs"', '</nav>' );
        docspress_assert( false !== strpos( $crumbs, '>HC Beta</span></a>' ) && false !== strpos( $crumbs, '>HC Basics</span></a>' ), 'breadcrumbs follow Beta: ' . wp_strip_all_tags( $crumbs ) );
        docspress_assert( false !== strpos( $html, '<input type="hidden" name="child_of" value="' . $hc['p2'] . '">' ), 'search is scoped to Beta' );

        foreach ( array( 'no-such-documentation', 'hc-alpha', '<script>' ) as $slug ) {
            $html = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $hc['lic'], $slug );
            docspress_assert( false !== strpos( docspress_hc_slice( $html, '<nav class="docspress-nav"', '</nav>' ), '<h2 data-docspress-nav-label>HC Help</h2>' ), "own documentation sidebar for docs_documentation=$slug" );
        }

        $html = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $hc['a2'], 'hc-beta' );
        docspress_assert( false !== strpos( $html, '<h2 data-docspress-nav-label>HC Start</h2>' ), 'an article that is not shared ignores the documentation argument' );
    }
);

docspress_test(
    'the article page has heading ids, a table of contents, and previous and next in the documentation reading order',
    function () use ( $hc ) {
        $html = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $hc['a1'] );
        docspress_assert( false !== strpos( $html, '<h2 id="requirements">Requirements</h2>' ), 'first heading id' );
        docspress_assert( false !== strpos( $html, '<h2 id="requirements-1">Requirements</h2>' ), 'duplicate heading gets the 2.x anchor-js id' );
        docspress_assert( false !== strpos( $html, '<h2 id="kept">Own id</h2>' ), 'an id set in the editor stays' );
        $toc = docspress_hc_slice( $html, '<nav class="docspress-toc"', '</nav>' );
        docspress_same( 4, substr_count( $toc, '<li>' ), 'four table of contents entries' );
        docspress_assert( false !== strpos( $toc, 'href="#server" class="is-h3"' ), 'h3 entry' );
        $pager = docspress_hc_slice( $html, '<nav class="docspress-pager"', '</nav>' );
        docspress_assert( false === strpos( $pager, 'is-prev' ), 'first article has no previous link' );
        docspress_assert( false !== strpos( $pager, get_permalink( $hc['a2'] ) ), 'next is the next article' );

        $html  = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $hc['deep'] );
        $pager = docspress_hc_slice( $html, '<nav class="docspress-pager"', '</nav>' );
        docspress_assert( false !== strpos( $pager, get_permalink( $hc['lic'] ) ), 'next crosses into the next collection' );
        docspress_assert( false === strpos( $pager, 'example.com' ), 'links are not part of the reading order' );
    }
);

docspress_test(
    'layout settings switch the sidebar, table of contents, width and elements off without CSS',
    function () use ( $hc ) {
        $html = docspress_hc_render( '<!-- wp:docspress/help-center {"sidebar":false,"toc":false,"contentWidth":"wide","showBreadcrumbs":false,"showPrevNext":false,"showFeedback":false,"showCopyPage":false} /-->', $hc['a1'] );
        docspress_assert( false !== strpos( $html, 'data-sidebar="off"' ) && false !== strpos( $html, 'data-cols="main"' ), 'sidebar off and one column' );
        docspress_assert( false !== strpos( $html, 'data-width="wide"' ), 'wide text' );
        foreach ( array( 'docspress-toc', 'docspress-otp', 'docspress-breadcrumbs', 'docspress-pager', 'docspress-feedback', 'docspress-copy' ) as $part ) {
            docspress_assert( false === strpos( $html, 'class="' . $part ), "$part is off" );
        }
        docspress_assert( false !== strpos( $html, 'class="docspress-menubtn"' ), 'the menu button still reaches the navigation' );
    }
);

docspress_test(
    'a template saved with the 2.x single block survives and shows the new help center',
    function () use ( $hc ) {
        $template = wp_insert_post(
            array(
                'post_type'    => 'wp_template',
                'post_status'  => 'publish',
                'post_name'    => 'single-docs',
                'post_title'   => 'Single DocsPress',
                'post_content' => '<!-- wp:group {"layout":{"inherit":true,"type":"constrained"}} --><div class="wp-block-group"><!-- wp:docspress/single {"align":"wide"} /--></div><!-- /wp:group -->',
                'tax_input'    => array( 'wp_theme' => array( get_stylesheet() ) ),
            )
        );
        wp_set_post_terms( $template, array( get_stylesheet() ), 'wp_theme' );
        $saved = get_block_template( get_stylesheet() . '//single-docs' );
        docspress_assert( $saved && false !== strpos( $saved->content, 'wp:docspress/single' ), 'saved template still holds its block' );

        $html = docspress_hc_render( $saved->content, $hc['a1'] );
        docspress_assert( false !== strpos( $html, 'docspress-help-center' ) && false !== strpos( $html, '<h2 data-docspress-nav-label>HC Start</h2>' ), 'the 2.x block renders the help center' );
        docspress_assert( false === strpos( $html, 'docspress-single-sidebar' ), 'not the 2.x layout' );
        wp_delete_post( $template, true );

        $html = docspress_hc_render( '<!-- wp:docspress/archive /-->' );
        docspress_assert( false !== strpos( $html, 'class="docspress-docs' ) && false !== strpos( $html, '>HC Alpha<' ), 'the 2.x archive block renders the docs home' );
        docspress_assert( false === strpos( $html, 'HC Unreleased shared' ), 'shared articles stored at the root are not docs' );
    }
);

docspress_test(
    'classic themes get the block template help center, and the documentation home lists collections',
    function () use ( $hc ) {
        $html = docspress_hc_render( '', $hc['p1'] );
        $html = DocsPress_Template_Loader::render_classic_help_center();
        docspress_assert( false !== strpos( $html, 'data-view="documentation"' ), 'documentation home view' );
        $cols = docspress_hc_slice( $html, '<div class="docspress-cols">', '</div>' );
        docspress_assert( str_contains( $cols, 'href="' . esc_url( get_permalink( $hc['c1'] ) ) . '">HC Start</a>' ) && str_contains( $cols, '>HC Changelog<' ), 'collections index links to the collection and its articles' );
        docspress_assert( 1 === preg_match( '/class="[^"]*docspress-lead[^"]*"><p[^>]*>Alpha tagline\.\s*<\/p>/', $html ), 'documentation summary: ' . docspress_hc_slice( $html, 'docspress-lead', '</div>' ) );
    }
);

docspress_test(
    'heading ids match the ids 2.x anchor links used, and never repeat',
    function () {
        $html = DocsPress_Help_Center::add_heading_ids( '<h2>Установка плагина</h2><h2>Intro</h2><h2 id="intro">Own</h2><h3 data-anchor-id="zzz">Alpha &amp; Beta</h3><h4>Don\'t forget: it.</h4><h2>Content</h2>' );
        $wrapper = wp_is_block_theme() ? 'content' : 'content-1';
        docspress_assert( false !== strpos( $html, '<h2 id="' . $wrapper . '">Content</h2>' ), 'an id a classic theme uses for its wrapper moves aside, as anchor-js did in 2.x: ' . $html );
        docspress_assert( false !== strpos( $html, '<h2 id="установка-плагина">' ), 'Cyrillic heading keeps its letters: ' . $html );
        docspress_assert( false !== strpos( $html, '<h2 id="intro-1">Intro</h2>' ) && false !== strpos( $html, '<h2 id="intro">Own</h2>' ), 'an id set in the editor wins and the generated one moves aside' );
        docspress_assert( false !== strpos( $html, '<h3 id="alpha-beta" data-anchor-id="zzz">' ), 'data attributes are not ids' );
        docspress_assert( false !== strpos( $html, '<h4 id="dont-forget-it">' ), 'h4 headings get ids as in 2.x' );
    }
);

docspress_test(
    'searching a documentation finds the shared articles it shows, linked inside that documentation',
    function () use ( $hc ) {
        DocsPress_Help_Center::forget();
        $request = new WP_REST_Request( 'GET', '/docspress/v1/search' );
        $request->set_query_params( array( 's' => 'HC Licenses', 'child_of' => $hc['p2'] ) );
        $html = rest_do_request( $request )->get_data();
        docspress_assert( false !== strpos( $html, esc_url( add_query_arg( 'docs_documentation', 'hc-beta', get_permalink( $hc['lic'] ) ) ) ), 'shared article found in Beta and linked with Beta: ' . $html );
    }
);

docspress_test(
    'an article page costs the same number of queries for 20 and 200 articles',
    function () {
        $counts = array();
        foreach ( array( 20, 200 ) as $n ) {
            $documentation    = docspress_doc( "HC Size $n", 0, 300 + $n );
            $collection = docspress_doc( "HC Size $n collection", $documentation, 1 );
            $first      = 0;
            for ( $i = 0; $i < $n; $i++ ) {
                $id    = docspress_doc( "HC Size $n article $i", $collection, $i );
                $first = $first ? $first : $id;
            }
            wp_cache_flush();
            global $wpdb;
            $before = $wpdb->num_queries;
            docspress_hc_render( '<!-- wp:docspress/help-center /-->', $first );
            $counts[ $n ] = $wpdb->num_queries - $before;
        }
        docspress_assert( $counts[200] - $counts[20] <= 2, 'queries for 20 and 200 articles: ' . $counts[20] . ' and ' . $counts[200] );
    }
);

docspress_test(
    'a published article under a draft documentation shows neither the documentation nor its sidebar',
    function () {
        $documentation    = docspress_doc( 'HC Hidden documentation', 0, 400, 'draft' );
        $collection = docspress_doc( 'HC Hidden collection', $documentation, 1 );
        $article    = docspress_doc( 'HC Visible article', $collection, 1 );
        $html       = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $article );
        docspress_assert( false !== strpos( $html, 'HC Visible article' ), 'the article renders' );
        docspress_assert( false === strpos( $html, 'HC Hidden documentation' ) && false === strpos( $html, 'HC Hidden collection' ), 'no draft parent in breadcrumbs or sidebar' );
    }
);

docspress_test(
    'collection headings use the short sidebar title and link to collections with their own text',
    function () use ( $hc ) {
        update_post_meta( $hc['c1'], 'nav_title', 'HC Short start' );
        wp_update_post( array( 'ID' => $hc['c1'], 'post_content' => 'Start here.' ) );
        wp_update_post( array( 'ID' => $hc['c2'], 'post_content' => '' ) );
        DocsPress_Help_Center::forget();
        $nav = DocsPress_Help_Center::get_nav( $hc['p1'] );
        docspress_same( 'HC Short start', $nav[0]['title'], 'short title' );
        docspress_same( get_permalink( $hc['c1'] ), $nav[0]['url'], 'collection with text is linked' );
        docspress_same( '', $nav[1]['url'], 'collection without text is a plain heading' );
        delete_post_meta( $hc['c1'], 'nav_title' );
        DocsPress_Help_Center::forget();
    }
);

docspress_test(
    'standalone article navigation can unlink collection headings without losing article links or native styles',
    function () use ( $hc ) {
        $default = docspress_hc_render( '<!-- wp:docspress/article-navigation /-->', $hc['a1'] );
        $styled  = docspress_hc_render(
            '<!-- wp:docspress/article-navigation {"linkCollections":false,"style":{"color":{"text":"#123456","background":"#eeeeee"},"typography":{"fontSize":"21px"},"spacing":{"padding":{"top":"13px"}},"border":{"width":"2px","style":"solid"},"dimensions":{"minHeight":"90px"}}} /-->',
            $hc['a1']
        );

        docspress_assert( str_contains( $default, '<h2 data-docspress-nav-label><a href="' . get_permalink( $hc['c1'] ) . '">HC Start</a></h2>' ), 'a collection with text links by default' );
        docspress_assert( str_contains( DocsPress_Help_Center::add_heading_ids( $styled ), '<h2 data-docspress-nav-label>HC Start</h2>' ), 'the collection stays plain text inside article content too' );
        docspress_assert( str_contains( $styled, 'href="' . get_permalink( $hc['a1'] ) . '" aria-current="page">HC Install' ), 'the current article link remains' );
        docspress_assert( ! str_contains( $styled, 'HC Draft' ), 'draft articles remain hidden' );
        docspress_assert( 1 === preg_match( '/font-size:[^;"]*21px\)?;/', $styled ), 'WordPress applies the font size, including fluid theme typography' );
        foreach ( array( 'color:#123456', 'background-color:#eeeeee', 'padding-top:13px', 'border-width:2px', 'min-height:90px' ) as $style ) {
            docspress_assert( str_contains( $styled, $style ), "$style is rendered by WordPress" );
        }
    }
);

docspress_test(
    'the saved sidebar still renders while composed sidebars get their own menu targets and only show the parts added',
    function () use ( $hc ) {
        $legacy = docspress_hc_render( '<!-- wp:docspress/documentation-sidebar /-->', $hc['a1'] );
        docspress_assert( str_contains( $legacy, 'docspress-switcher' ), 'saved sidebar still renders its switcher' );
        docspress_assert( str_contains( $legacy, 'docspress-search-open' ), 'saved sidebar still renders search' );
        docspress_assert( str_contains( $legacy, 'aria-current="page">HC Install' ), 'saved sidebar still renders article links' );

        $block = '<!-- wp:docspress/sidebar --><!-- wp:docspress/article-navigation /--><!-- /wp:docspress/sidebar -->';
        $html  = docspress_hc_render( $block . $block, $hc['a1'] );

        preg_match_all( '/aria-controls="(docspress-side-[0-9]+)"/', $html, $controls );
        docspress_same( 2, count( array_unique( $controls[1] ) ), 'each sidebar has its own menu target' );
        foreach ( $controls[1] as $target ) {
            docspress_same( 1, substr_count( $html, 'id="' . $target . '"' ), 'the menu points to exactly one panel' );
        }
        docspress_same( 2, substr_count( $html, 'aria-current="page">HC Install' ), 'both menus retain their article links' );
        docspress_assert( ! str_contains( $html, 'docspress-switcher' ), 'no switcher is added to the panel or the mobile bar' );
        docspress_assert( ! str_contains( $html, 'docspress-bar-search' ), 'the mobile bar omits search when the block is absent' );
    }
);

docspress_test(
    'a sidebar on the docs home keeps its search when there is no current documentation',
    function () use ( $hc ) {
        $blocks = '<!-- wp:docspress/search /--><!-- wp:docspress/article-navigation /--><!-- wp:docspress/documentation-switcher /-->';
        $markup = '<!-- wp:docspress/sidebar -->' . $blocks . '<!-- /wp:docspress/sidebar -->';
        $html   = docspress_hc_render( $markup );

        docspress_assert( str_contains( $html, 'docspress-sidebar-composed' ), 'the docs home renders the sidebar' );
        docspress_same( 2, substr_count( $html, 'data-docspress-search="0"' ), 'the nested search and the mobile search button search all docs' );
        docspress_assert( ! str_contains( $html, 'docspress-nav' ) && ! str_contains( $html, 'docspress-switcher' ), 'children that need a current documentation are absent' );

        $single = static fn () => array( DocsPress_Single_Documentation::SETTING => $hc['p1'] );
        add_filter( 'pre_option_docspress_v3_settings', $single );
        $html = docspress_hc_render( $markup );
        remove_filter( 'pre_option_docspress_v3_settings', $single );
        docspress_same( 2, substr_count( $html, 'data-docspress-search="' . $hc['p1'] . '"' ), 'both search buttons use the selected documentation in single-documentation mode' );
    }
);

docspress_test(
    'navigation inside an article keeps its collection links and contributes no headings to the table of contents',
    function () use ( $hc ) {
        $article = docspress_doc( 'HC Article with navigation', $hc['c1'], 20 );
        wp_update_post( array( 'ID' => $article, 'post_content' => "<h2>First section</h2>\n\n<!-- wp:docspress/article-navigation /-->\n\n<h3>Second section</h3>" ) );
        $html = docspress_hc_render( '<!-- wp:docspress/table-of-contents /--><!-- wp:post-content /-->', $article );
        $nav  = docspress_hc_slice( $html, '<nav class="docspress-nav"', '</nav>' );
        $toc  = docspress_hc_slice( $html, '<nav class="docspress-toc"', '</nav>' );

        docspress_assert( str_contains( $nav, '<a href="' . get_permalink( $hc['c1'] ) . '">HC Start</a>' ), 'the embedded navigation still links to the collection' );
        preg_match_all( '/href="(#[^"]+)"/', $toc, $links );
        docspress_same( array( '#first-section', '#second-section' ), $links[1], 'only the article sections appear in the table of contents' );
    }
);

docspress_test(
    'a collections index inside an article keeps its heading anchors and table of contents entries',
    function () use ( $hc ) {
        $article = docspress_doc( 'HC Article with a collections index', $hc['c1'], 21 );
        wp_update_post( array( 'ID' => $article, 'post_content' => "<h2>First section</h2>\n\n<!-- wp:docspress/collections-index /-->" ) );
        $html = docspress_hc_render( '<!-- wp:docspress/table-of-contents /--><!-- wp:post-content /-->', $article );
        $toc  = docspress_hc_slice( $html, '<nav class="docspress-toc"', '</nav>' );

        docspress_assert( str_contains( $html, '<h2 id="hc-start"><a class="docspress-collection-link" href="' . esc_url( get_permalink( $hc['c1'] ) ) . '">HC Start</a></h2>' ), 'the collection link and the article heading anchor both work' );
        preg_match_all( '/href="(#[^"]+)"/', $toc, $links );
        docspress_same( array( '#first-section', '#hc-start', '#hc-help' ), $links[1], 'the table of contents includes the collections index headings' );
    }
);

docspress_test(
    'an article placed twice in one documentation is read once',
    function () use ( $hc ) {
        $extra = docspress_doc( 'HC More', $hc['p2'], 2 );
        docspress_doc( 'HC After more', $extra, 2 );
        $item = docspress_hc_item( 'shared', $extra, 1, array( 'docspress_article' => $hc['lic'] ) );
        DocsPress_Help_Center::forget();
        $order = wp_list_pluck( DocsPress_Help_Center::get_reading_order( $hc['p2'] ), 'title' );
        docspress_same( array( 'HC First block', 'HC Licenses', 'HC After more' ), $order, 'reading order' );
        wp_delete_post( $item, true );
        DocsPress_Help_Center::forget();
    }
);

docspress_test(
    'a private parent below the collection stays out of the breadcrumbs, and a private collection keeps the documentation',
    function () use ( $hc ) {
        $secret = docspress_doc( 'HC Secret parent', $hc['c1'], 9, 'private' );
        $child  = docspress_doc( 'HC Child of secret', $secret, 1 );
        $html   = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $child );
        docspress_assert( false === strpos( $html, 'HC Secret parent' ), 'private parent hidden from an anonymous reader' );
        docspress_assert( false !== strpos( $html, 'docspress-nav' ), 'documentation sidebar still shown' );

        $hidden = docspress_doc( 'HC Private collection', $hc['p1'], 8, 'private' );
        $inside = docspress_doc( 'HC Inside private', $hidden, 1 );
        $html   = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $inside );
        docspress_assert( false === strpos( $html, 'HC Private collection' ), 'private collection hidden' );
        docspress_assert( false !== strpos( $html, 'docspress-nav' ), 'the public documentation keeps its sidebar' );
    }
);

/**
 * Render a page the way the plugin's templates do, for the doc (or the docs home when 0).
 */
function docspress_hc_page( $post_id = 0, $documentation = '' ) {
    docspress_hc_render( '', $post_id, $documentation );
    if ( $documentation ) {
        $_GET['docs_documentation'] = $documentation;
    }
    DocsPress_Help_Center::forget();
    $html = DocsPress_Template_Loader::render_classic_help_center();
    unset( $_GET['docs_documentation'] );
    return $html;
}

/**
 * Template file the classic render picks for a doc.
 */
function docspress_hc_page_slug( $post_id ) {
    $html = docspress_hc_page( $post_id );
    return false !== strpos( $html, 'wp-block-docspress-collections-index' ) ? 'docs-documentation' : 'single-docs';
}

docspress_test(
    'the default search results template shows one search form and a menu only for scoped results',
    function () use ( $hc ) {
        $query                  = new WP_Query( array( 'post_type' => 'docs', 's' => 'HC Install' ) );
        $GLOBALS['wp_query']     = $query;
        $GLOBALS['wp_the_query'] = $query;
        DocsPress_Help_Center::forget();
        $html = DocsPress_Template_Loader::render_classic_help_center();

        docspress_same( 1, substr_count( $html, '<form role="search"' ), 'global results have one search form' );
        docspress_assert( ! str_contains( $html, 'docspress-menubtn' ), 'global results have no empty menu' );
        docspress_assert( str_contains( $html, '<b>HC Install</b>' ), 'the matching article is still shown' );

        $_GET['child_of'] = (string) $hc['p1'];
        try {
            DocsPress_Help_Center::forget();
            $html = DocsPress_Template_Loader::render_classic_help_center();
            docspress_same( 1, substr_count( $html, '<form role="search"' ), 'scoped results have one search form' );
            docspress_assert( str_contains( $html, 'name="child_of" value="' . $hc['p1'] . '"' ), 'the form keeps the documentation scope' );
            docspress_assert( str_contains( $html, 'docspress-menubtn' ), 'scoped results keep the documentation menu' );
        } finally {
            unset( $_GET['child_of'] );
            DocsPress_Help_Center::forget();
        }
    }
);

docspress_test(
    'the article template is built from separate blocks inside core columns, each rendering its part',
    function () use ( $hc ) {
        $template = file_get_contents( docspress()->template_path . 'block-templates/single-docs.html' );
        docspress_assert( false === strpos( $template, 'wp:docspress/help-center' ), 'the default template no longer uses the single Help center block' );

        $html = docspress_hc_page( $hc['a1'] );
        docspress_assert( 1 === preg_match( '/^<main [^>]*class="docspress-help-center /', ltrim( $html ) ), 'the template group is the help center root: ' . substr( ltrim( $html ), 0, 160 ) );
        docspress_assert( false !== strpos( $html, 'data-view="article"' ) && false !== strpos( $html, 'data-docspress-ajax="1"' ), 'root carries the view and the AJAX loading switch' );
        docspress_assert( false === strpos( $html, 'wp-block-docspress-help-center' ), 'no single Help center block' );
        $parts = array(
            'wp-block-columns'                     => 'core columns',
            'wp-block-docspress-sidebar'            => 'editable docs sidebar',
            'wp-block-docspress-search'             => 'independent docs search',
            'wp-block-docspress-article-navigation'  => 'independent article navigation',
            'aria-current="page">HC Install<'      => 'open article marked in the sidebar',
            'class="docspress-menubtn"'            => 'phone menu button with the sidebar',
            'wp-block-docspress-breadcrumbs'       => 'breadcrumbs',
            'wp-block-post-title'                  => 'core post title',
            'docspress-updated'                    => 'updated date',
            'class="docspress-copy"'               => 'copy page',
            'class="docspress-otp"'                => 'collapsible table of contents',
            'class="docspress-toc"'                => 'table of contents beside the article',
            '<h2 id="requirements">Requirements</h2>' => 'content with heading ids',
            'class="docspress-feedback"'           => 'feedback',
            'class="docspress-pager"'              => 'previous and next',
        );
        foreach ( $parts as $needle => $what ) {
            docspress_assert( false !== strpos( $html, $needle ), "$what renders" );
        }
        docspress_assert( false === strpos( $html, 'docspress-lead' ), 'an article without a written summary shows no cut-off text as its summary' );
        docspress_assert( false === strpos( $html, 'wp-block-docspress-collections-index' ), 'no collections index on an article' );

        $html = docspress_hc_page( $hc['lic'], 'hc-beta' );
        docspress_assert( false !== strpos( docspress_hc_slice( $html, '<nav class="docspress-nav"', '</nav>' ), '<h2 data-docspress-nav-label>HC Basics</h2>' ), 'a shared article opened from Beta keeps the Beta sidebar in the composed template' );
    }
);

docspress_test(
    'a documentation page uses the documentation template unless the site saved an article template that lays out docs itself',
    function () use ( $hc ) {
        docspress_hc_render( '', $hc['p1'] );
        $templates = apply_filters( 'single_template_hierarchy', array( 'single-docs-hc-alpha.php', 'single-docs.php', 'single.php' ) );
        docspress_same( array( 'single-docs-hc-alpha.php', 'docs-documentation.php', 'single-docs.php', 'single.php' ), $templates, 'documentation template after the one-documentation template, before the article template' );

        $html = docspress_hc_page( $hc['p1'] );
        docspress_assert( false !== strpos( $html, 'data-view="documentation"' ), 'documentation view' );
        docspress_assert( false !== strpos( docspress_hc_slice( $html, '<div class="docspress-cols">', '</section>' ), '>HC Start<' ), 'collections index' );
        docspress_assert( false === strpos( $html, 'class="docspress-toc"' ) && false === strpos( $html, 'docspress-pager' ), 'no article parts on the documentation home' );
        docspress_assert( ! in_the_loop(), 'the classic render ends the loop it starts' );

        $insert = static function ( $slug, $content ) {
            $id = wp_insert_post( array( 'post_type' => 'wp_template', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $slug, 'post_content' => $content ) );
            wp_set_post_terms( $id, array( get_stylesheet() ), 'wp_theme' );
            return $id;
        };
        $edited = $insert( 'single-docs', file_get_contents( docspress()->template_path . 'block-templates/single-docs.html' ) );
        docspress_hc_render( '', $hc['p1'] );
        docspress_same( 'docs-documentation', DocsPress_Block_Template_Controller::documentation_template_slug(), 'an edited composed article template does not take over docs' );
        wp_delete_post( $edited, true );

        $single = $insert( 'single-docs', '<!-- wp:docspress/help-center /-->' );
        docspress_hc_render( '', $hc['p1'] );
        docspress_same( 'single-docs', DocsPress_Block_Template_Controller::documentation_template_slug(), 'an article template saved with the Help center block keeps serving docs' );
        docspress_same( 'docs-documentation', docspress_hc_page_slug( $hc['p1'] ), 'classic themes render the documentation template file' );
        $documentation = $insert( 'docs-documentation', '<!-- wp:docspress/collections-index /-->' );
        docspress_hc_render( '', $hc['p1'] );
        docspress_same( 'docs-documentation', DocsPress_Block_Template_Controller::documentation_template_slug(), 'a saved documentation template wins' );
        wp_delete_post( $single, true );
        wp_delete_post( $documentation, true );

        $dir  = get_stylesheet_directory() . '/templates';
        $file = $dir . '/single-docs.html';
        wp_mkdir_p( $dir );
        file_put_contents( $file, file_get_contents( docspress()->template_path . 'block-templates/single-docs.html' ) );
        docspress_hc_render( '', $hc['p1'] );
        $composed = DocsPress_Block_Template_Controller::documentation_template_slug();
        file_put_contents( $file, '<!-- wp:docspress/single /-->' );
        docspress_hc_render( '', $hc['p1'] );
        $legacy = DocsPress_Block_Template_Controller::documentation_template_slug();
        unlink( $file );
        docspress_same( 'docs-documentation', $composed, 'a theme shipping a composed article template keeps docs on the documentation template' );
        docspress_same( 'single-docs', $legacy, 'a theme shipping an article template with the 2.x block keeps serving docs' );

        docspress_hc_render( '', $hc['a1'] );
        docspress_same( array( 'single-docs.php' ), apply_filters( 'single_template_hierarchy', array( 'single-docs.php' ) ), 'articles keep the article template' );
    }
);

docspress_test(
    'the article content matches the table of contents and keeps page links, and only the marked summary drops cut-off text',
    function () use ( $hc ) {
        $count = 0;
        add_shortcode(
            'hc_unique_heading',
            static function () use ( &$count ) {
                ++$count;
                return '<h2 id="dynamic-' . $count . '">Dynamic</h2>';
            }
        );
        $article = docspress_doc( 'HC Dynamic', $hc['c1'], 20 );
        wp_update_post( array( 'ID' => $article, 'post_content' => '<h2>Intro</h2>[hc_unique_heading]<p>Page one.</p><!--nextpage--><p>Page two.</p>' ) );
        $html = docspress_hc_page( $article );
        preg_match( '/href="#(dynamic-\d+)"/', docspress_hc_slice( $html, '<nav class="docspress-toc"', '</nav>' ), $toc );
        docspress_assert( isset( $toc[1] ) && false !== strpos( $html, 'id="' . $toc[1] . '">Dynamic' ), 'the table of contents links to the heading the article shows' );
        docspress_assert( false !== strpos( $html, 'class="page-links"' ), 'a paginated article keeps its page links' );

        $count = 0;
        $as_article = docspress_hc_render( '<!-- wp:docspress/table-of-contents /--><!-- wp:post-content {"tagName":"article"} /-->', $article );
        preg_match( '/href="#(dynamic-\d+)"/', $as_article, $toc );
        docspress_assert( isset( $toc[1] ) && false !== strpos( $as_article, 'id="' . $toc[1] . '">Dynamic' ), 'the content block keeps the shared render with another HTML element' );
        remove_shortcode( 'hc_unique_heading' );

        wp_update_post( array( 'ID' => $article, 'post_content' => '<!-- wp:paragraph --><p>First page.</p><!-- /wp:paragraph --><!-- wp:nextpage --><!--nextpage--><!-- /wp:nextpage --><!-- wp:paragraph --><p>Second page.</p><!-- /wp:paragraph -->' ) );
        docspress_assert( false !== strpos( docspress_hc_page( $article ), 'class="page-links"' ), 'an article split with the Page Break block keeps its page links' );

        wp_update_post( array( 'ID' => $article, 'post_content' => '<!-- wp:paragraph --><p>Outer text.</p><!-- /wp:paragraph --><!-- wp:post-content /-->' ) );
        docspress_assert( 1 === substr_count( docspress_hc_page( $article ), 'Outer text.' ), 'a doc holding a Post Content block renders once' );

        docspress_hc_render( '', $hc['a2'] );
        $plain  = docspress_hc_render( '<!-- wp:post-excerpt /-->', $hc['a2'] );
        $marked = docspress_hc_render( '<!-- wp:post-excerpt {"className":"docspress-lead"} /-->', $hc['a2'] );
        docspress_assert( false !== strpos( $plain, 'wp-block-post-excerpt' ), 'an unmarked excerpt block keeps the automatic excerpt' );
        docspress_same( '', trim( $marked ), 'the help center summary shows only a written excerpt' );
    }
);

docspress_test(
    'with one documentation the docs home lists its collections and articles instead of a documentation list',
    function () use ( $hc ) {
        $html = docspress_hc_page();
        docspress_assert( false !== strpos( $html, 'class="docspress-docs"' ) && false !== strpos( $html, '>HC Beta<' ), 'several docs: the documentation list' );
        docspress_assert( false !== strpos( $html, 'class="docspress-search is-large"' ) && false !== strpos( $html, 'class="docspress-title"' ), 'title and search on the docs home' );

        $others = get_posts( array( 'post_type' => 'docs', 'post_parent' => 0, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'exclude' => array( $hc['p1'] ) ) );
        foreach ( $others as $id ) {
            wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
        }
        $html   = docspress_hc_page();
        $legacy = docspress_hc_render( '<!-- wp:docspress/help-center /-->' );
        foreach ( $others as $id ) {
            wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
        }
        DocsPress_Help_Center::forget();

        docspress_assert( false === strpos( $html, 'class="docspress-docs"' ), 'no documentation list' );
        $cols = docspress_hc_slice( $html, '<div class="docspress-cols">', '</div>' );
        docspress_assert( false !== strpos( $cols, '>HC Start<' ) && false !== strpos( $cols, '>HC Install<' ), 'collections with their articles: ' . $cols );
        $help = docspress_hc_slice( $html, '>HC Help<', '</section>' );
        docspress_assert( false !== strpos( $help, '<span class="docspress-meta">1 article</span>' ), 'a collection card counts its articles, not its links: ' . $help );
        docspress_assert( false !== strpos( docspress_hc_slice( $legacy, '<div class="docspress-cols">', '</section>' ), '>HC Start<' ) && false === strpos( $legacy, 'class="docspress-docs"' ), 'templates saved with the Help center block show the same list' );
    }
);

docspress_test(
    'docs comments preserve the legacy default and follow the Display Comments setting',
    function () use ( $hc ) {
        wp_update_post( array( 'ID' => $hc['a2'], 'comment_status' => 'open' ) );
        $markup = DocsPress_Help_Center_View::COMMENTS_BLOCK;
        $stored = get_option( 'docspress_v3_single' );
        $legacy = get_option( 'docspress_settings' );
        $settings = (array) $stored;
        unset( $settings['show_comments'] );

        try {
            delete_option( 'docspress_settings' );
            update_option( 'docspress_v3_single', $settings );
            docspress_same( '', trim( docspress_hc_render( $markup, $hc['a2'] ) ), 'fresh sites hide comments by default, even with a comments block' );

            update_option( 'docspress_settings', array( 'docs_page_id' => 1 ) );
            docspress_assert( false !== strpos( docspress_hc_render( $markup, $hc['a2'] ), 'wp-block-comments' ), 'upgraded sites keep comments without a saved preference' );
            docspress_same( $settings, get_option( 'docspress_v3_single' ), 'rendering does not save a comments preference' );

            delete_option( 'docspress_settings' );
            $settings['show_comments'] = 'on';
            update_option( 'docspress_v3_single', $settings );
            docspress_assert( false !== strpos( docspress_hc_render( $markup, $hc['a2'] ), 'wp-block-comments' ), 'custom templates show comments when explicitly enabled' );
            docspress_assert( false === strpos( docspress_hc_page( $hc['a2'] ), 'wp-block-comments' ), 'default article template has no comments block' );

            update_option( 'docspress_settings', array( 'docs_page_id' => 1 ) );
            $settings['show_comments'] = 'off';
            update_option( 'docspress_v3_single', $settings );
            docspress_same( '', trim( docspress_hc_render( $markup, $hc['a2'] ) ), 'custom templates hide comments when explicitly disabled' );
        } finally {
            if ( false === $legacy ) {
                delete_option( 'docspress_settings' );
            } else {
                update_option( 'docspress_settings', $legacy );
            }
            if ( false === $stored ) {
                delete_option( 'docspress_v3_single' );
            } else {
                update_option( 'docspress_v3_single', $stored );
            }
        }
    }
);

docspress_test(
    'the article sidebar does not load posts from unrelated documentation',
    function () use ( $hc ) {
        wp_cache_delete( $hc['b1'], 'posts' );
        $html = docspress_hc_render( '<!-- wp:docspress/help-center /-->', $hc['a1'] );

        docspress_assert( str_contains( $html, 'HC Configure' ), 'the sidebar contains a sibling article' );
        docspress_same( false, wp_cache_get( $hc['b1'], 'posts' ), 'the unrelated article was not loaded' );
    }
);

docspress_test(
    'the docs index batches article counts across documentation sets',
    static function () {
        for ( $i = 1; $i <= 8; ++$i ) {
            $documentation = docspress_doc( "Navigation batch $i" );
            $collection    = docspress_doc( "Batch collection $i", $documentation );
            docspress_doc( "Batch article $i", $collection );
        }

        DocsPress_Help_Center::forget();
        wp_cache_flush();
        $lookups = 0;
        $listener = static function ( $sql ) use ( &$lookups ) {
            $lookups += (int) ( false !== stripos( $sql, 'post_parent IN' ) );
            return $sql;
        };
        add_filter( 'query', $listener );

        try {
            $html = DocsPress_Help_Center_View::documentation_index();
            docspress_assert( str_contains( $html, 'Navigation batch 8' ), 'the docs index lists the last documentation' );
            docspress_assert( str_contains( $html, '1 article' ), 'the index still shows an article count' );
            docspress_assert( $lookups <= 7, "parent lookups are batched by level, got $lookups" );
        } finally {
            remove_filter( 'query', $listener );
        }
    }
);

docspress_test(
    'legacy comments stay visible when the general settings and role stamp are gone',
    function () use ( $hc ) {
        $legacy = array(
            'docspress_settings'     => false,
            'docspress_updated_caps' => false,
            'docspress_single'       => array( 'ajax' => 'off' ),
            'docspress_v3_single'    => array(),
        );
        $saved = array();
        foreach ( $legacy as $key => $value ) {
            $saved[ $key ] = get_option( $key );
            if ( false === $value ) {
                delete_option( $key );
            } else {
                update_option( $key, $value );
            }
        }

        try {
            wp_update_post( array( 'ID' => $hc['a2'], 'comment_status' => 'open' ) );
            $html = docspress_hc_render( DocsPress_Help_Center_View::COMMENTS_BLOCK, $hc['a2'] );
            docspress_assert( str_contains( $html, 'wp-block-comments' ), 'the legacy page still renders comments' );
            docspress_same( array(), get_option( 'docspress_v3_single' ), 'rendering does not save a new preference' );
        } finally {
            foreach ( $saved as $key => $value ) {
                if ( false === $value ) {
                    delete_option( $key );
                } else {
                    update_option( $key, $value );
                }
            }
        }
    }
);

docspress_test(
    'a sidebar-only theme override does not enable comments on a fresh install',
    function () use ( $hc ) {
        global $wp_stylesheet_path, $wp_template_path;
        $saved_paths = array( $wp_stylesheet_path, $wp_template_path );
        $theme = '/tmp/docspress-reader-comments-theme';
        $wp_stylesheet_path = $wp_template_path = $theme;
        wp_mkdir_p( $theme . '/docspress/single' );
        file_put_contents( $theme . '/docspress/single/sidebar.php', 'Sidebar override fixture' );
        file_put_contents( $theme . '/comments.php', 'Theme comments fixture' );
        $comments_template = static fn () => $theme . '/comments.php';
        add_filter( 'comments_template', $comments_template );

        try {
            wp_update_post( array( 'ID' => $hc['a2'], 'comment_status' => 'open' ) );
            docspress_hc_render( '', $hc['a2'] );
            ob_start();
            docspress()->get_template_part( 'single/page' );
            $html = ob_get_clean();
            docspress_assert( str_contains( $html, 'Sidebar override fixture' ), 'the bundled page runs with the theme sidebar' );
            docspress_assert( ! str_contains( $html, 'Theme comments fixture' ), 'fresh sites keep comments hidden' );
        } finally {
            remove_filter( 'comments_template', $comments_template );
            list( $wp_stylesheet_path, $wp_template_path ) = $saved_paths;
            unlink( $theme . '/docspress/single/sidebar.php' );
            unlink( $theme . '/comments.php' );
            rmdir( $theme . '/docspress/single' );
            rmdir( $theme . '/docspress' );
            rmdir( $theme );
        }
    }
);
