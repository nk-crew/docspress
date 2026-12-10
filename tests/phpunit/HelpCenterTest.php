<?php
/**
 * Help center: navigation model, shared article context and block rendering.
 *
 * @package docspress
 */

// phpcs:disable

class HelpCenterTest extends DocsPress_TestCase {
    private static $hc = array();

    public static function wpSetUpBeforeClass() {
        self::$hc['p1']      = self::doc( 'HC Alpha', 0, 100 );
        self::$hc['c1']      = self::doc( 'HC Start', self::$hc['p1'], 1 );
        self::$hc['a1']      = self::doc( 'HC Install', self::$hc['c1'], 1 );
        self::$hc['a2']      = self::doc( 'HC Configure', self::$hc['c1'], 2 );
        self::$hc['deep']    = self::doc( 'HC Deep child', self::$hc['a2'], 1 );
        self::$hc['draft']   = self::doc( 'HC Draft', self::$hc['c1'], 3, 'draft' );
        self::$hc['private'] = self::doc( 'HC Private', self::$hc['c1'], 4, 'private' );
        self::$hc['c2']      = self::doc( 'HC Help', self::$hc['p1'], 2 );
        self::$hc['lic']     = self::doc( 'HC Licenses', self::$hc['c2'], 1 );
        self::$hc['empty']   = self::doc( 'HC Empty collection', self::$hc['p1'], 3 );
        self::$hc['p2']      = self::doc( 'HC Beta', 0, 101 );
        self::$hc['c3']      = self::doc( 'HC Basics', self::$hc['p2'], 1 );
        self::$hc['b1']      = self::doc( 'HC First block', self::$hc['c3'], 1 );
        self::$hc['hidden']  = self::doc( 'HC Unreleased shared', 0, 102, 'draft' );
        update_post_meta( self::$hc['lic'], 'docspress_shared', '1' );
        update_post_meta( self::$hc['hidden'], 'docspress_shared', '1' );
        wp_update_post( array( 'ID' => self::$hc['a1'], 'post_content' => '<h2>Requirements</h2><p>Text.</p><h3>Server</h3><p>More.</p><h2>Requirements</h2><h2 id="kept">Own id</h2>' ) );
        wp_update_post( array( 'ID' => self::$hc['p1'], 'post_excerpt' => 'Alpha tagline.' ) );
        self::item( 'link', self::$hc['c2'], 2, array( 'docspress_url' => 'https://example.com/changelog' ) );
        wp_update_post( array( 'ID' => self::item( 'link', self::$hc['c2'], 3, array( 'docspress_url' => '/docs/' ) ), 'post_title' => 'HC Site link' ) );
        $changelog = get_posts( array( 'post_type' => 'docspress_item', 'post_parent' => self::$hc['c2'], 'meta_key' => 'docspress_url', 'meta_value' => 'https://example.com/changelog', 'fields' => 'ids' ) );
        wp_update_post( array( 'ID' => $changelog[0], 'post_title' => 'HC Changelog' ) );
        self::item( 'shared', self::$hc['c3'], 2, array( 'docspress_article' => self::$hc['lic'] ) );
        self::item( 'shared', self::$hc['c3'], 3, array( 'docspress_article' => self::$hc['hidden'] ) );
        self::item( 'shared', self::$hc['c3'], 4, array( 'docspress_article' => self::$hc['a2'] ) );
    }

    /**
     * Text between the first match of a start marker and the next end marker.
     */
    private static function slice( $html, $start, $end ) {
        $from = strpos( $html, $start );
        if ( false === $from ) {
            return '';
        }
        $to = strpos( $html, $end, $from );
        return substr( $html, $from, false === $to ? null : $to - $from );
    }

    public function test_the_block_editor_reads_ordered_navigation_through_docs_rest_records_without_exposing_it_in_ordinary_responses() {
        $request = new WP_REST_Request( 'GET', '/wp/v2/docs/' . self::$hc['p2'] );

        try {
            update_post_meta( self::$hc['a2'], 'docspress_shared', '1' );
            wp_set_current_user( 1 );
            DocsPress_Help_Center::forget();
            $response = rest_do_request( $request );
            $this->assertTrue( ! array_key_exists( 'docspress_structure', $response->get_data() ), 'ordinary docs responses keep their original shape' );

            $request->set_param( '_fields', 'id,docspress_structure' );
            $response = rest_do_request( $request );
            $group    = $response->get_data()['docspress_structure']['groups'][0];
            $this->assertSame( 'HC Basics', $group['title'], 'the navigation keeps the collection heading' );
            $this->assertSame( array( self::$hc['b1'], self::$hc['lic'], self::$hc['a2'] ), wp_list_pluck( $group['items'], 'id' ), 'shared articles appear in reading order and drafts are excluded' );

            $excerpt = new WP_REST_Request( 'GET', '/wp/v2/docs/' . self::$hc['p1'] );
            $excerpt->set_param( '_fields', 'id,docspress_structure' );
            $this->assertSame( 'Alpha tagline.', rest_do_request( $excerpt )->get_data()['docspress_structure']['excerpt'], 'a written docs summary is available to the editor' );

            $search = new WP_REST_Request( 'GET', '/wp/v2/docs' );
            $search->set_param( '_fields', 'id,docspress_structure' );
            $search->set_param( 'search', 'HC Install' );
            $match = rest_do_request( $search )->get_data()[0]['docspress_structure'];
            $this->assertSame( '', $match['excerpt'], 'an article without a written summary has no lead' );
            $this->assertTrue( str_contains( $match['searchExcerpt'], 'Text.' ), 'search still shows a generated snippet from the article body' );

            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
            $response = rest_do_request( $request );
            $this->assertTrue( ! array_key_exists( 'docspress_structure', $response->get_data() ), 'readers cannot request editor navigation data' );
        } finally {
            delete_post_meta( self::$hc['a2'], 'docspress_shared' );
            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
        }
    }

    public function test_the_editor_receives_structure_for_editable_shared_drafts_and_readable_private_documentation() {
        $draft = new WP_REST_Request( 'GET', '/wp/v2/docs/' . self::$hc['hidden'] );
        $draft->set_param( '_fields', 'id,docspress_structure' );
        $draft->set_param( 'context', 'edit' );
        $private = new WP_REST_Request( 'GET', '/wp/v2/docs' );
        $private->set_param( '_fields', 'id,docspress_structure' );
        $private->set_param( 'include', array( self::$hc['p2'] ) );
        $private->set_param( 'status', array( 'publish', 'private' ) );

        try {
            wp_set_current_user( 1 );
            wp_update_post( array( 'ID' => self::$hc['p2'], 'post_status' => 'private' ) );
            DocsPress_Help_Center::forget();

            $response = rest_do_request( $draft );
            $this->assertSame( 200, $response->get_status(), 'the editor can read the draft' );
            $this->assertSame( true, $response->get_data()['docspress_structure']['shared'], 'the draft is an article in the library' );

            $response = rest_do_request( $private );
            $this->assertSame( 200, $response->get_status(), 'the editor can query readable private records' );
            $docs = $response->get_data();
            $this->assertSame( self::$hc['p2'], $docs[0]['id'], 'the private documentation is present' );
            $this->assertSame( 'HC Basics', $docs[0]['docspress_structure']['groups'][0]['title'], 'the private documentation keeps its navigation' );

            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
            $this->assertSame( 401, rest_do_request( $draft )->get_status(), 'anonymous users cannot read an editable draft' );
            $response = rest_do_request( $private );
            $details  = $response->get_data()['data']['details']['status'];
            $this->assertSame( 400, $response->get_status(), 'WordPress rejects the collection status argument' );
            $this->assertSame( 'rest_forbidden_status', $details['code'], 'anonymous users cannot query private records' );
            $this->assertSame( 401, $details['data']['status'], 'the underlying failure is an authorization error' );
        } finally {
            wp_set_current_user( 1 );
            wp_update_post( array( 'ID' => self::$hc['p2'], 'post_status' => 'publish' ) );
            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
        }
    }

    public function test_reader_rendering_selects_the_wordpress_router_only_for_compatible_ajax_settings() {
        $theme = get_stylesheet();
        $key   = DocsPress_Settings_Upgrade::option_name( 'docspress_single' );
        $saved = get_option( $key );
        $markup = '<!-- wp:docspress/help-center /-->';

        try {
            switch_theme( 'twentytwentyfive' );
            $this->assertTrue( wp_is_block_theme(), 'the reader router uses a real block theme' );

            update_option( $key, array( 'ajax' => 'on' ) );
            $html = self::render( $markup, self::$hc['a1'] );
            $this->assertTrue( str_contains( $html, 'data-wp-router-region="docspress/reader"' ), 'default article navigation has a WordPress region' );

            $show_admin_bar_before = $GLOBALS['show_admin_bar'] ?? null;
            add_filter( 'show_admin_bar', '__return_true' );
            try {
                $html = self::render( $markup, self::$hc['a1'], '', 1 );
                $this->assertTrue( str_contains( $html, 'data-wp-router-region="docspress/reader"' ), 'the toolbar does not prevent interactive navigation' );
            } finally {
                remove_filter( 'show_admin_bar', '__return_true' );
                $GLOBALS['show_admin_bar'] = $show_admin_bar_before;
            }

            update_option( $key, array( 'ajax' => 'off' ) );
            $html = self::render( $markup, self::$hc['a1'] );
            $this->assertTrue( ! str_contains( $html, 'data-wp-router-region="docspress/reader"' ), 'disabling AJAX leaves normal links' );
            $this->assertTrue( str_contains( $html, 'data-wp-on--click="actions.copy"' ), 'controls still work without the router' );

            update_option( $key, array( 'ajax' => 'on', 'ajax_custom_js' => 'void new_page;' ) );
            $html = self::render( $markup, self::$hc['a1'] );
            $this->assertTrue( str_contains( $html, 'data-docspress-ajax="1"' ), 'configured code retains the legacy AJAX path' );
            $this->assertTrue( ! str_contains( $html, 'data-wp-router-region="docspress/reader"' ), 'legacy settings retain the original response payload' );
        } finally {
            switch_theme( $theme );
            if ( false === $saved ) {
                delete_option( $key );
            } else {
                update_option( $key, $saved );
            }
        }
    }

    public function test_the_sidebar_lists_two_levels_nested_2_x_articles_flat_links_and_never_drafts_or_private_articles_for_readers() {
        DocsPress_Help_Center::forget();
        $nav = DocsPress_Help_Center::get_nav( self::$hc['p1'] );
        $this->assertSame( array( 'HC Start', 'HC Help' ), wp_list_pluck( $nav, 'title' ), 'collections in order, the empty one left out' );
        $this->assertSame( array( 'HC Install', 'HC Configure', 'HC Deep child' ), wp_list_pluck( $nav[0]['items'], 'title' ), 'articles in tree order, nested one flat' );
        $this->assertSame( array( 'HC Licenses', 'HC Changelog', 'HC Site link' ), wp_list_pluck( $nav[1]['items'], 'title' ), 'links keep their place' );
        $this->assertSame( array( false, true, false ), wp_list_pluck( $nav[1]['items'], 'external' ), 'only the off-site link is external' );

        wp_set_current_user( 1 );
        DocsPress_Help_Center::forget();
        $nav = DocsPress_Help_Center::get_nav( self::$hc['p1'] );
        $this->assertTrue( in_array( 'Private: HC Private', wp_list_pluck( $nav[0]['items'], 'title' ), true ), 'an administrator sees the private article' );
        $this->assertTrue( ! in_array( 'HC Draft', wp_list_pluck( $nav[0]['items'], 'title' ), true ), 'drafts never show in the sidebar' );
        wp_set_current_user( 0 );
        DocsPress_Help_Center::forget();
    }

    public function test_a_shared_article_placed_in_another_documentation_shows_only_when_it_is_published_and_links_back_with_that_documentation() {
        DocsPress_Help_Center::forget();
        $items = DocsPress_Help_Center::get_nav( self::$hc['p2'] )[0]['items'];
        $this->assertSame( array( 'HC First block', 'HC Licenses' ), wp_list_pluck( $items, 'title' ), 'draft shared article and an article that is not shared stay out' );
        $this->assertSame( add_query_arg( 'docs_documentation', 'hc-beta', get_permalink( self::$hc['lic'] ) ), $items[1]['url'], 'placement link carries the documentation' );
    }

    public function test_a_shared_article_opened_from_a_documentation_shows_that_documentation_also_on_a_direct_link_a_wrong_documentation_falls_back_to_its_own() {
        $html = self::render( '<!-- wp:docspress/help-center /-->', self::$hc['lic'], 'hc-beta' );
        $nav  = self::slice( $html, '<nav class="docspress-nav"', '</nav>' );
        $this->assertTrue( false !== strpos( $nav, '<h2 data-docspress-nav-label>HC Basics</h2>' ), 'Beta sidebar shown' );
        $this->assertTrue( false === strpos( $nav, 'HC Start' ), 'Alpha sidebar not shown' );
        $this->assertTrue( false !== strpos( $nav, 'aria-current="page">HC Licenses<' ), 'shared article marked in the Beta sidebar' );
        $crumbs = self::slice( $html, '<nav class="docspress-breadcrumbs"', '</nav>' );
        $this->assertTrue( false !== strpos( $crumbs, '>HC Beta</span></a>' ) && false !== strpos( $crumbs, '>HC Basics</span></a>' ), 'breadcrumbs follow Beta: ' . wp_strip_all_tags( $crumbs ) );
        $this->assertTrue( false !== strpos( $html, '<input type="hidden" name="child_of" value="' . self::$hc['p2'] . '">' ), 'search is scoped to Beta' );

        foreach ( array( 'no-such-documentation', 'hc-alpha', '<script>' ) as $slug ) {
            $html = self::render( '<!-- wp:docspress/help-center /-->', self::$hc['lic'], $slug );
            $this->assertTrue( false !== strpos( self::slice( $html, '<nav class="docspress-nav"', '</nav>' ), '<h2 data-docspress-nav-label>HC Help</h2>' ), "own documentation sidebar for docs_documentation=$slug" );
        }

        $html = self::render( '<!-- wp:docspress/help-center /-->', self::$hc['a2'], 'hc-beta' );
        $this->assertTrue( false !== strpos( $html, '<h2 data-docspress-nav-label>HC Start</h2>' ), 'an article that is not shared ignores the documentation argument' );
    }

    public function test_the_article_page_has_heading_ids_a_table_of_contents_and_previous_and_next_in_the_documentation_reading_order() {
        $html = self::render( '<!-- wp:docspress/help-center /-->', self::$hc['a1'] );
        $this->assertTrue( false !== strpos( $html, '<h2 id="requirements">Requirements</h2>' ), 'first heading id' );
        $this->assertTrue( false !== strpos( $html, '<h2 id="requirements-1">Requirements</h2>' ), 'duplicate heading gets the 2.x anchor-js id' );
        $this->assertTrue( false !== strpos( $html, '<h2 id="kept">Own id</h2>' ), 'an id set in the editor stays' );
        $toc = self::slice( $html, '<nav class="docspress-toc"', '</nav>' );
        $this->assertSame( 4, substr_count( $toc, '<li>' ), 'four table of contents entries' );
        $this->assertTrue( false !== strpos( $toc, 'href="#server" class="is-h3"' ), 'h3 entry' );
        $pager = self::slice( $html, '<nav class="docspress-pager"', '</nav>' );
        $this->assertTrue( false === strpos( $pager, 'is-prev' ), 'first article has no previous link' );
        $this->assertTrue( false !== strpos( $pager, get_permalink( self::$hc['a2'] ) ), 'next is the next article' );

        $html  = self::render( '<!-- wp:docspress/help-center /-->', self::$hc['deep'] );
        $pager = self::slice( $html, '<nav class="docspress-pager"', '</nav>' );
        $this->assertTrue( false !== strpos( $pager, get_permalink( self::$hc['lic'] ) ), 'next crosses into the next collection' );
        $this->assertTrue( false === strpos( $pager, 'example.com' ), 'links are not part of the reading order' );
    }

    public function test_layout_settings_switch_the_sidebar_table_of_contents_width_and_elements_off_without_css() {
        $html = self::render( '<!-- wp:docspress/help-center {"sidebar":false,"toc":false,"contentWidth":"wide","showBreadcrumbs":false,"showPrevNext":false,"showFeedback":false,"showCopyPage":false} /-->', self::$hc['a1'] );
        $this->assertTrue( false !== strpos( $html, 'data-sidebar="off"' ) && false !== strpos( $html, 'data-cols="main"' ), 'sidebar off and one column' );
        $this->assertTrue( false !== strpos( $html, 'data-width="wide"' ), 'wide text' );
        foreach ( array( 'docspress-toc', 'docspress-otp', 'docspress-breadcrumbs', 'docspress-pager', 'docspress-feedback', 'docspress-copy' ) as $part ) {
            $this->assertTrue( false === strpos( $html, 'class="' . $part ), "$part is off" );
        }
        $this->assertTrue( false !== strpos( $html, 'class="docspress-menubtn"' ), 'the menu button still reaches the navigation' );
    }

    public function test_a_template_saved_with_the_2_x_single_block_survives_and_shows_the_new_help_center() {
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
        $this->assertTrue( $saved && false !== strpos( $saved->content, 'wp:docspress/single' ), 'saved template still holds its block' );

        $html = self::render( $saved->content, self::$hc['a1'] );
        $this->assertTrue( false !== strpos( $html, 'docspress-help-center' ) && false !== strpos( $html, '<h2 data-docspress-nav-label>HC Start</h2>' ), 'the 2.x block renders the help center' );
        $this->assertTrue( false === strpos( $html, 'docspress-single-sidebar' ), 'not the 2.x layout' );
        wp_delete_post( $template, true );

        $html = self::render( '<!-- wp:docspress/archive /-->' );
        $this->assertTrue( false !== strpos( $html, 'class="docspress-docs' ) && false !== strpos( $html, '>HC Alpha<' ), 'the 2.x archive block renders the docs home' );
        $this->assertTrue( false === strpos( $html, 'HC Unreleased shared' ), 'shared articles stored at the root are not docs' );
    }

    public function test_classic_themes_get_the_block_template_help_center_and_the_documentation_home_lists_collections() {
        $html = self::render( '', self::$hc['p1'] );
        $html = DocsPress_Template_Loader::render_classic_help_center();
        $this->assertTrue( false !== strpos( $html, 'data-view="documentation"' ), 'documentation home view' );
        $cols = self::slice( $html, '<div class="docspress-cols">', '</div>' );
        $this->assertTrue( str_contains( $cols, 'href="' . esc_url( get_permalink( self::$hc['c1'] ) ) . '">HC Start</a>' ) && str_contains( $cols, '>HC Changelog<' ), 'collections index links to the collection and its articles' );
        $this->assertTrue( 1 === preg_match( '/class="[^"]*docspress-lead[^"]*"><p[^>]*>Alpha tagline\.\s*<\/p>/', $html ), 'documentation summary: ' . self::slice( $html, 'docspress-lead', '</div>' ) );
    }

    public function test_heading_ids_match_the_ids_2_x_anchor_links_used_and_never_repeat() {
        $html = DocsPress_Help_Center::add_heading_ids( '<h2>Установка плагина</h2><h2>Intro</h2><h2 id="intro">Own</h2><h3 data-anchor-id="zzz">Alpha &amp; Beta</h3><h4>Don\'t forget: it.</h4><h2>Content</h2>' );
        $wrapper = wp_is_block_theme() ? 'content' : 'content-1';
        $this->assertTrue( false !== strpos( $html, '<h2 id="' . $wrapper . '">Content</h2>' ), 'an id a classic theme uses for its wrapper moves aside, as anchor-js did in 2.x: ' . $html );
        $this->assertTrue( false !== strpos( $html, '<h2 id="установка-плагина">' ), 'Cyrillic heading keeps its letters: ' . $html );
        $this->assertTrue( false !== strpos( $html, '<h2 id="intro-1">Intro</h2>' ) && false !== strpos( $html, '<h2 id="intro">Own</h2>' ), 'an id set in the editor wins and the generated one moves aside' );
        $this->assertTrue( false !== strpos( $html, '<h3 id="alpha-beta" data-anchor-id="zzz">' ), 'data attributes are not ids' );
        $this->assertTrue( false !== strpos( $html, '<h4 id="dont-forget-it">' ), 'h4 headings get ids as in 2.x' );
    }

    public function test_searching_a_documentation_finds_the_shared_articles_it_shows_linked_inside_that_documentation() {
        DocsPress_Help_Center::forget();
        $request = new WP_REST_Request( 'GET', '/docspress/v1/search' );
        $request->set_query_params( array( 's' => 'HC Licenses', 'child_of' => self::$hc['p2'] ) );
        $html = rest_do_request( $request )->get_data();
        $this->assertTrue( false !== strpos( $html, esc_url( add_query_arg( 'docs_documentation', 'hc-beta', get_permalink( self::$hc['lic'] ) ) ) ), 'shared article found in Beta and linked with Beta: ' . $html );
    }

    public function test_an_article_page_costs_the_same_number_of_queries_for_20_and_200_articles() {
        $counts = array();
        foreach ( array( 20, 200 ) as $n ) {
            $documentation    = self::doc( "HC Size $n", 0, 300 + $n );
            $collection = self::doc( "HC Size $n collection", $documentation, 1 );
            $first      = 0;
            for ( $i = 0; $i < $n; $i++ ) {
                $id    = self::doc( "HC Size $n article $i", $collection, $i );
                $first = $first ? $first : $id;
            }
            wp_cache_flush();
            global $wpdb;
            $before = $wpdb->num_queries;
            self::render( '<!-- wp:docspress/help-center /-->', $first );
            $counts[ $n ] = $wpdb->num_queries - $before;
        }
        $this->assertTrue( $counts[200] - $counts[20] <= 2, 'queries for 20 and 200 articles: ' . $counts[20] . ' and ' . $counts[200] );
    }

    public function test_a_published_article_under_a_draft_documentation_shows_neither_the_documentation_nor_its_sidebar() {
        $documentation    = self::doc( 'HC Hidden documentation', 0, 400, 'draft' );
        $collection = self::doc( 'HC Hidden collection', $documentation, 1 );
        $article    = self::doc( 'HC Visible article', $collection, 1 );
        $html       = self::render( '<!-- wp:docspress/help-center /-->', $article );
        $this->assertTrue( false !== strpos( $html, 'HC Visible article' ), 'the article renders' );
        $this->assertTrue( false === strpos( $html, 'HC Hidden documentation' ) && false === strpos( $html, 'HC Hidden collection' ), 'no draft parent in breadcrumbs or sidebar' );
    }

    public function test_collection_headings_use_the_short_sidebar_title_and_link_to_collections_with_their_own_text() {
        update_post_meta( self::$hc['c1'], 'nav_title', 'HC Short start' );
        wp_update_post( array( 'ID' => self::$hc['c1'], 'post_content' => 'Start here.' ) );
        wp_update_post( array( 'ID' => self::$hc['c2'], 'post_content' => '' ) );
        DocsPress_Help_Center::forget();
        $nav = DocsPress_Help_Center::get_nav( self::$hc['p1'] );
        $this->assertSame( 'HC Short start', $nav[0]['title'], 'short title' );
        $this->assertSame( get_permalink( self::$hc['c1'] ), $nav[0]['url'], 'collection with text is linked' );
        $this->assertSame( '', $nav[1]['url'], 'collection without text is a plain heading' );
        delete_post_meta( self::$hc['c1'], 'nav_title' );
        DocsPress_Help_Center::forget();
    }

    public function test_standalone_article_navigation_can_unlink_collection_headings_without_losing_article_links_or_native_styles() {
        wp_update_post( array( 'ID' => self::$hc['c1'], 'post_content' => 'Start here.' ) );
        $default = self::render( '<!-- wp:docspress/article-navigation /-->', self::$hc['a1'] );
        $styled  = self::render(
            '<!-- wp:docspress/article-navigation {"linkCollections":false,"style":{"color":{"text":"#123456","background":"#eeeeee"},"typography":{"fontSize":"21px"},"spacing":{"padding":{"top":"13px"}},"border":{"width":"2px","style":"solid"},"dimensions":{"minHeight":"90px"}}} /-->',
            self::$hc['a1']
        );

        $this->assertTrue( str_contains( $default, '<h2 data-docspress-nav-label><a href="' . get_permalink( self::$hc['c1'] ) . '">HC Start</a></h2>' ), 'a collection with text links by default' );
        $this->assertTrue( str_contains( DocsPress_Help_Center::add_heading_ids( $styled ), '<h2 data-docspress-nav-label>HC Start</h2>' ), 'the collection stays plain text inside article content too' );
        $this->assertTrue( str_contains( $styled, 'href="' . get_permalink( self::$hc['a1'] ) . '" aria-current="page">HC Install' ), 'the current article link remains' );
        $this->assertTrue( ! str_contains( $styled, 'HC Draft' ), 'draft articles remain hidden' );
        $this->assertTrue( 1 === preg_match( '/font-size:[^;"]*21px\)?;/', $styled ), 'WordPress applies the font size, including fluid theme typography' );
        foreach ( array( 'color:#123456', 'background-color:#eeeeee', 'padding-top:13px', 'border-width:2px', 'min-height:90px' ) as $style ) {
            $this->assertTrue( str_contains( $styled, $style ), "$style is rendered by WordPress" );
        }
    }

    public function test_the_saved_sidebar_still_renders_while_composed_sidebars_get_their_own_menu_targets_and_only_show_the_parts_added() {
        $legacy = self::render( '<!-- wp:docspress/documentation-sidebar /-->', self::$hc['a1'] );
        $this->assertTrue( str_contains( $legacy, 'docspress-switcher' ), 'saved sidebar still renders its switcher' );
        $this->assertTrue( str_contains( $legacy, 'docspress-search-open' ), 'saved sidebar still renders search' );
        $this->assertTrue( str_contains( $legacy, 'aria-current="page">HC Install' ), 'saved sidebar still renders article links' );

        $block = '<!-- wp:docspress/sidebar --><!-- wp:docspress/article-navigation /--><!-- /wp:docspress/sidebar -->';
        $html  = self::render( $block . $block, self::$hc['a1'] );

        preg_match_all( '/aria-controls="(docspress-side-[0-9]+)"/', $html, $controls );
        $this->assertSame( 2, count( array_unique( $controls[1] ) ), 'each sidebar has its own menu target' );
        foreach ( $controls[1] as $target ) {
            $this->assertSame( 1, substr_count( $html, 'id="' . $target . '"' ), 'the menu points to exactly one panel' );
        }
        $this->assertSame( 2, substr_count( $html, 'aria-current="page">HC Install' ), 'both menus retain their article links' );
        $this->assertTrue( ! str_contains( $html, 'docspress-switcher' ), 'no switcher is added to the panel or the mobile bar' );
        $this->assertTrue( ! str_contains( $html, 'docspress-bar-search' ), 'the mobile bar omits search when the block is absent' );
    }

    public function test_a_sidebar_on_the_docs_home_keeps_its_search_when_there_is_no_current_documentation() {
        $blocks = '<!-- wp:docspress/search /--><!-- wp:docspress/article-navigation /--><!-- wp:docspress/documentation-switcher /-->';
        $markup = '<!-- wp:docspress/sidebar -->' . $blocks . '<!-- /wp:docspress/sidebar -->';
        $html   = self::render( $markup );

        $this->assertTrue( str_contains( $html, 'docspress-sidebar-composed' ), 'the docs home renders the sidebar' );
        $this->assertSame( 2, substr_count( $html, 'data-docspress-search="0"' ), 'the nested search and the mobile search button search all docs' );
        $this->assertTrue( ! str_contains( $html, 'docspress-nav' ) && ! str_contains( $html, 'docspress-switcher' ), 'children that need a current documentation are absent' );

        $single = static fn () => array( DocsPress_Single_Documentation::SETTING => self::$hc['p1'] );
        add_filter( 'pre_option_docspress_v3_settings', $single );
        $html = self::render( $markup );
        remove_filter( 'pre_option_docspress_v3_settings', $single );
        $this->assertSame( 2, substr_count( $html, 'data-docspress-search="' . self::$hc['p1'] . '"' ), 'both search buttons use the selected documentation in single-documentation mode' );
    }

    public function test_navigation_inside_an_article_keeps_its_collection_links_and_contributes_no_headings_to_the_table_of_contents() {
        wp_update_post( array( 'ID' => self::$hc['c1'], 'post_content' => 'Start here.' ) );
        $article = self::doc( 'HC Article with navigation', self::$hc['c1'], 20 );
        wp_update_post( array( 'ID' => $article, 'post_content' => "<h2>First section</h2>\n\n<!-- wp:docspress/article-navigation /-->\n\n<h3>Second section</h3>" ) );
        $html = self::render( '<!-- wp:docspress/table-of-contents /--><!-- wp:post-content /-->', $article );
        $nav  = self::slice( $html, '<nav class="docspress-nav"', '</nav>' );
        $toc  = self::slice( $html, '<nav class="docspress-toc"', '</nav>' );

        $this->assertTrue( str_contains( $nav, '<a href="' . get_permalink( self::$hc['c1'] ) . '">HC Start</a>' ), 'the embedded navigation still links to the collection' );
        preg_match_all( '/href="(#[^"]+)"/', $toc, $links );
        $this->assertSame( array( '#first-section', '#second-section' ), $links[1], 'only the article sections appear in the table of contents' );
    }

    public function test_a_collections_index_inside_an_article_keeps_its_heading_anchors_and_table_of_contents_entries() {
        $article = self::doc( 'HC Article with a collections index', self::$hc['c1'], 21 );
        wp_update_post( array( 'ID' => $article, 'post_content' => "<h2>First section</h2>\n\n<!-- wp:docspress/collections-index /-->" ) );
        $html = self::render( '<!-- wp:docspress/table-of-contents /--><!-- wp:post-content /-->', $article );
        $toc  = self::slice( $html, '<nav class="docspress-toc"', '</nav>' );

        $this->assertTrue( str_contains( $html, '<h2 id="hc-start"><a class="docspress-collection-link" href="' . esc_url( get_permalink( self::$hc['c1'] ) ) . '">HC Start</a></h2>' ), 'the collection link and the article heading anchor both work' );
        preg_match_all( '/href="(#[^"]+)"/', $toc, $links );
        $this->assertSame( array( '#first-section', '#hc-start', '#hc-help' ), $links[1], 'the table of contents includes the collections index headings' );
    }

    public function test_an_article_placed_twice_in_one_documentation_is_read_once() {
        $extra = self::doc( 'HC More', self::$hc['p2'], 2 );
        self::doc( 'HC After more', $extra, 2 );
        $item = self::item( 'shared', $extra, 1, array( 'docspress_article' => self::$hc['lic'] ) );
        DocsPress_Help_Center::forget();
        $order = wp_list_pluck( DocsPress_Help_Center::get_reading_order( self::$hc['p2'] ), 'title' );
        $this->assertSame( array( 'HC First block', 'HC Licenses', 'HC After more' ), $order, 'reading order' );
        wp_delete_post( $item, true );
        DocsPress_Help_Center::forget();
    }

    public function test_a_private_parent_below_the_collection_stays_out_of_the_breadcrumbs_and_a_private_collection_keeps_the_documentation() {
        $secret = self::doc( 'HC Secret parent', self::$hc['c1'], 9, 'private' );
        $child  = self::doc( 'HC Child of secret', $secret, 1 );
        $html   = self::render( '<!-- wp:docspress/help-center /-->', $child );
        $this->assertTrue( false === strpos( $html, 'HC Secret parent' ), 'private parent hidden from an anonymous reader' );
        $this->assertTrue( false !== strpos( $html, 'docspress-nav' ), 'documentation sidebar still shown' );

        $hidden = self::doc( 'HC Private collection', self::$hc['p1'], 8, 'private' );
        $inside = self::doc( 'HC Inside private', $hidden, 1 );
        $html   = self::render( '<!-- wp:docspress/help-center /-->', $inside );
        $this->assertTrue( false === strpos( $html, 'HC Private collection' ), 'private collection hidden' );
        $this->assertTrue( false !== strpos( $html, 'docspress-nav' ), 'the public documentation keeps its sidebar' );
    }

    /**
     * Render a page the way the plugin's templates do, for the doc (or the docs home when 0).
     */
    private static function page( $post_id = 0, $documentation = '' ) {
        self::render( '', $post_id, $documentation );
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
    private static function page_slug( $post_id ) {
        $html = self::page( $post_id );
        return false !== strpos( $html, 'wp-block-docspress-collections-index' ) ? 'docs-documentation' : 'single-docs';
    }

    public function test_the_default_search_results_template_shows_one_search_form_and_a_menu_only_for_scoped_results() {
        $query                  = new WP_Query( array( 'post_type' => 'docs', 's' => 'HC Install' ) );
        $GLOBALS['wp_query']     = $query;
        $GLOBALS['wp_the_query'] = $query;
        DocsPress_Help_Center::forget();
        $html = DocsPress_Template_Loader::render_classic_help_center();

        $this->assertSame( 1, substr_count( $html, '<form role="search"' ), 'global results have one search form' );
        $this->assertTrue( ! str_contains( $html, 'docspress-menubtn' ), 'global results have no empty menu' );
        $this->assertTrue( str_contains( $html, '<b>HC Install</b>' ), 'the matching article is still shown' );

        $_GET['child_of'] = (string) self::$hc['p1'];
        try {
            DocsPress_Help_Center::forget();
            $html = DocsPress_Template_Loader::render_classic_help_center();
            $this->assertSame( 1, substr_count( $html, '<form role="search"' ), 'scoped results have one search form' );
            $this->assertTrue( str_contains( $html, 'name="child_of" value="' . self::$hc['p1'] . '"' ), 'the form keeps the documentation scope' );
            $this->assertTrue( str_contains( $html, 'docspress-menubtn' ), 'scoped results keep the documentation menu' );
        } finally {
            unset( $_GET['child_of'] );
            DocsPress_Help_Center::forget();
        }
    }

    public function test_the_article_template_is_built_from_separate_blocks_inside_core_columns_each_rendering_its_part() {
        $template = file_get_contents( docspress()->template_path . 'block-templates/single-docs.html' );
        $this->assertTrue( false === strpos( $template, 'wp:docspress/help-center' ), 'the default template no longer uses the single Help center block' );

        $html = self::page( self::$hc['a1'] );
        $this->assertTrue( 1 === preg_match( '/^<main [^>]*class="docspress-help-center /', ltrim( $html ) ), 'the template group is the help center root: ' . substr( ltrim( $html ), 0, 160 ) );
        $this->assertTrue( false !== strpos( $html, 'data-view="article"' ) && false !== strpos( $html, 'data-docspress-ajax="1"' ), 'root carries the view and the AJAX loading switch' );
        $this->assertTrue( false === strpos( $html, 'wp-block-docspress-help-center' ), 'no single Help center block' );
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
            $this->assertTrue( false !== strpos( $html, $needle ), "$what renders" );
        }
        $this->assertTrue( false === strpos( $html, 'docspress-lead' ), 'an article without a written summary shows no cut-off text as its summary' );
        $this->assertTrue( false === strpos( $html, 'wp-block-docspress-collections-index' ), 'no collections index on an article' );

        $html = self::page( self::$hc['lic'], 'hc-beta' );
        $this->assertTrue( false !== strpos( self::slice( $html, '<nav class="docspress-nav"', '</nav>' ), '<h2 data-docspress-nav-label>HC Basics</h2>' ), 'a shared article opened from Beta keeps the Beta sidebar in the composed template' );
    }

    public function test_a_documentation_page_uses_the_documentation_template_unless_the_site_saved_an_article_template_that_lays_out_docs_itself() {
        self::render( '', self::$hc['p1'] );
        $templates = apply_filters( 'single_template_hierarchy', array( 'single-docs-hc-alpha.php', 'single-docs.php', 'single.php' ) );
        $this->assertSame( array( 'single-docs-hc-alpha.php', 'docs-documentation.php', 'single-docs.php', 'single.php' ), $templates, 'documentation template after the one-documentation template, before the article template' );

        $html = self::page( self::$hc['p1'] );
        $this->assertTrue( false !== strpos( $html, 'data-view="documentation"' ), 'documentation view' );
        $this->assertTrue( false !== strpos( self::slice( $html, '<div class="docspress-cols">', '</section>' ), '>HC Start<' ), 'collections index' );
        $this->assertTrue( false === strpos( $html, 'class="docspress-toc"' ) && false === strpos( $html, 'docspress-pager' ), 'no article parts on the documentation home' );
        $this->assertTrue( ! in_the_loop(), 'the classic render ends the loop it starts' );

        $insert = static function ( $slug, $content ) {
            $id = wp_insert_post( array( 'post_type' => 'wp_template', 'post_status' => 'publish', 'post_name' => $slug, 'post_title' => $slug, 'post_content' => $content ) );
            wp_set_post_terms( $id, array( get_stylesheet() ), 'wp_theme' );
            return $id;
        };
        $edited = $insert( 'single-docs', file_get_contents( docspress()->template_path . 'block-templates/single-docs.html' ) );
        self::render( '', self::$hc['p1'] );
        $this->assertSame( 'docs-documentation', DocsPress_Block_Template_Controller::documentation_template_slug(), 'an edited composed article template does not take over docs' );
        wp_delete_post( $edited, true );

        $single = $insert( 'single-docs', '<!-- wp:docspress/help-center /-->' );
        self::render( '', self::$hc['p1'] );
        $this->assertSame( 'single-docs', DocsPress_Block_Template_Controller::documentation_template_slug(), 'an article template saved with the Help center block keeps serving docs' );
        $this->assertSame( 'docs-documentation', self::page_slug( self::$hc['p1'] ), 'classic themes render the documentation template file' );
        $documentation = $insert( 'docs-documentation', '<!-- wp:docspress/collections-index /-->' );
        self::render( '', self::$hc['p1'] );
        $this->assertSame( 'docs-documentation', DocsPress_Block_Template_Controller::documentation_template_slug(), 'a saved documentation template wins' );
        wp_delete_post( $single, true );
        wp_delete_post( $documentation, true );

        $dir  = get_stylesheet_directory() . '/templates';
        $file = $dir . '/single-docs.html';
        wp_mkdir_p( $dir );
        file_put_contents( $file, file_get_contents( docspress()->template_path . 'block-templates/single-docs.html' ) );
        self::render( '', self::$hc['p1'] );
        $composed = DocsPress_Block_Template_Controller::documentation_template_slug();
        file_put_contents( $file, '<!-- wp:docspress/single /-->' );
        self::render( '', self::$hc['p1'] );
        $legacy = DocsPress_Block_Template_Controller::documentation_template_slug();
        unlink( $file );
        $this->assertSame( 'docs-documentation', $composed, 'a theme shipping a composed article template keeps docs on the documentation template' );
        $this->assertSame( 'single-docs', $legacy, 'a theme shipping an article template with the 2.x block keeps serving docs' );

        self::render( '', self::$hc['a1'] );
        $this->assertSame( array( 'single-docs.php' ), apply_filters( 'single_template_hierarchy', array( 'single-docs.php' ) ), 'articles keep the article template' );
    }

    public function test_the_article_content_matches_the_table_of_contents_and_keeps_page_links_and_only_the_marked_summary_drops_cut_off_text() {
        $count = 0;
        add_shortcode(
            'hc_unique_heading',
            static function () use ( &$count ) {
                ++$count;
                return '<h2 id="dynamic-' . $count . '">Dynamic</h2>';
            }
        );
        $article = self::doc( 'HC Dynamic', self::$hc['c1'], 20 );
        wp_update_post( array( 'ID' => $article, 'post_content' => '<h2>Intro</h2>[hc_unique_heading]<p>Page one.</p><!--nextpage--><p>Page two.</p>' ) );
        $html = self::page( $article );
        preg_match( '/href="#(dynamic-\d+)"/', self::slice( $html, '<nav class="docspress-toc"', '</nav>' ), $toc );
        $this->assertTrue( isset( $toc[1] ) && false !== strpos( $html, 'id="' . $toc[1] . '">Dynamic' ), 'the table of contents links to the heading the article shows' );
        $this->assertTrue( false !== strpos( $html, 'class="page-links"' ), 'a paginated article keeps its page links' );

        $count = 0;
        $as_article = self::render( '<!-- wp:docspress/table-of-contents /--><!-- wp:post-content {"tagName":"article"} /-->', $article );
        preg_match( '/href="#(dynamic-\d+)"/', $as_article, $toc );
        $this->assertTrue( isset( $toc[1] ) && false !== strpos( $as_article, 'id="' . $toc[1] . '">Dynamic' ), 'the content block keeps the shared render with another HTML element' );
        remove_shortcode( 'hc_unique_heading' );

        wp_update_post( array( 'ID' => $article, 'post_content' => '<!-- wp:paragraph --><p>First page.</p><!-- /wp:paragraph --><!-- wp:nextpage --><!--nextpage--><!-- /wp:nextpage --><!-- wp:paragraph --><p>Second page.</p><!-- /wp:paragraph -->' ) );
        $this->assertTrue( false !== strpos( self::page( $article ), 'class="page-links"' ), 'an article split with the Page Break block keeps its page links' );

        wp_update_post( array( 'ID' => $article, 'post_content' => '<!-- wp:paragraph --><p>Outer text.</p><!-- /wp:paragraph --><!-- wp:post-content /-->' ) );
        $this->assertTrue( 1 === substr_count( self::page( $article ), 'Outer text.' ), 'a doc holding a Post Content block renders once' );

        self::render( '', self::$hc['a2'] );
        $plain  = self::render( '<!-- wp:post-excerpt /-->', self::$hc['a2'] );
        $marked = self::render( '<!-- wp:post-excerpt {"className":"docspress-lead"} /-->', self::$hc['a2'] );
        $this->assertTrue( false !== strpos( $plain, 'wp-block-post-excerpt' ), 'an unmarked excerpt block keeps the automatic excerpt' );
        $this->assertSame( '', trim( $marked ), 'the help center summary shows only a written excerpt' );
    }

    public function test_with_one_documentation_the_docs_home_lists_its_collections_and_articles_instead_of_a_documentation_list() {
        $html = self::page();
        $this->assertTrue( false !== strpos( $html, 'class="docspress-docs"' ) && false !== strpos( $html, '>HC Beta<' ), 'several docs: the documentation list' );
        $this->assertTrue( false !== strpos( $html, 'class="docspress-search is-large"' ) && false !== strpos( $html, 'class="docspress-title"' ), 'title and search on the docs home' );

        $others = get_posts( array( 'post_type' => 'docs', 'post_parent' => 0, 'post_status' => 'publish', 'posts_per_page' => -1, 'fields' => 'ids', 'exclude' => array( self::$hc['p1'] ) ) );
        foreach ( $others as $id ) {
            wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ) );
        }
        $html   = self::page();
        $legacy = self::render( '<!-- wp:docspress/help-center /-->' );
        foreach ( $others as $id ) {
            wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
        }
        DocsPress_Help_Center::forget();

        $this->assertTrue( false === strpos( $html, 'class="docspress-docs"' ), 'no documentation list' );
        $cols = self::slice( $html, '<div class="docspress-cols">', '</div>' );
        $this->assertTrue( false !== strpos( $cols, '>HC Start<' ) && false !== strpos( $cols, '>HC Install<' ), 'collections with their articles: ' . $cols );
        $help = self::slice( $html, '>HC Help<', '</section>' );
        $this->assertTrue( false !== strpos( $help, '<span class="docspress-meta">1 article</span>' ), 'a collection card counts its articles, not its links: ' . $help );
        $this->assertTrue( false !== strpos( self::slice( $legacy, '<div class="docspress-cols">', '</section>' ), '>HC Start<' ) && false === strpos( $legacy, 'class="docspress-docs"' ), 'templates saved with the Help center block show the same list' );
    }

    public function test_docs_comments_preserve_the_legacy_default_and_follow_the_display_comments_setting() {
        wp_update_post( array( 'ID' => self::$hc['a2'], 'comment_status' => 'open' ) );
        $markup = DocsPress_Help_Center_View::COMMENTS_BLOCK;
        $stored = get_option( 'docspress_v3_single' );
        $legacy = get_option( 'docspress_settings' );
        $settings = (array) $stored;
        unset( $settings['show_comments'] );

        try {
            delete_option( 'docspress_settings' );
            update_option( 'docspress_v3_single', $settings );
            $this->assertSame( '', trim( self::render( $markup, self::$hc['a2'] ) ), 'fresh sites hide comments by default, even with a comments block' );

            update_option( 'docspress_settings', array( 'docs_page_id' => 1 ) );
            $this->assertTrue( false !== strpos( self::render( $markup, self::$hc['a2'] ), 'wp-block-comments' ), 'upgraded sites keep comments without a saved preference' );
            $this->assertSame( $settings, get_option( 'docspress_v3_single' ), 'rendering does not save a comments preference' );

            delete_option( 'docspress_settings' );
            $settings['show_comments'] = 'on';
            update_option( 'docspress_v3_single', $settings );
            $this->assertTrue( false !== strpos( self::render( $markup, self::$hc['a2'] ), 'wp-block-comments' ), 'custom templates show comments when explicitly enabled' );
            $this->assertTrue( false === strpos( self::page( self::$hc['a2'] ), 'wp-block-comments' ), 'default article template has no comments block' );

            update_option( 'docspress_settings', array( 'docs_page_id' => 1 ) );
            $settings['show_comments'] = 'off';
            update_option( 'docspress_v3_single', $settings );
            $this->assertSame( '', trim( self::render( $markup, self::$hc['a2'] ) ), 'custom templates hide comments when explicitly disabled' );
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

    public function test_the_article_sidebar_does_not_load_posts_from_unrelated_documentation() {
        wp_cache_delete( self::$hc['b1'], 'posts' );
        $html = self::render( '<!-- wp:docspress/help-center /-->', self::$hc['a1'] );

        $this->assertTrue( str_contains( $html, 'HC Configure' ), 'the sidebar contains a sibling article' );
        $this->assertSame( false, wp_cache_get( self::$hc['b1'], 'posts' ), 'the unrelated article was not loaded' );
    }

    public function test_the_docs_index_batches_article_counts_across_documentation_sets() {
        for ( $i = 1; $i <= 8; ++$i ) {
            $documentation = self::doc( "Navigation batch $i" );
            $collection    = self::doc( "Batch collection $i", $documentation );
            self::doc( "Batch article $i", $collection );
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
            $this->assertTrue( str_contains( $html, 'Navigation batch 8' ), 'the docs index lists the last documentation' );
            $this->assertTrue( str_contains( $html, '1 article' ), 'the index still shows an article count' );
            $this->assertTrue( $lookups <= 7, "parent lookups are batched by level, got $lookups" );
        } finally {
            remove_filter( 'query', $listener );
        }
    }

    public function test_legacy_comments_stay_visible_when_the_general_settings_and_role_stamp_are_gone() {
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
            wp_update_post( array( 'ID' => self::$hc['a2'], 'comment_status' => 'open' ) );
            $html = self::render( DocsPress_Help_Center_View::COMMENTS_BLOCK, self::$hc['a2'] );
            $this->assertTrue( str_contains( $html, 'wp-block-comments' ), 'the legacy page still renders comments' );
            $this->assertSame( array(), get_option( 'docspress_v3_single' ), 'rendering does not save a new preference' );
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

    public function test_a_sidebar_only_theme_override_does_not_enable_comments_on_a_fresh_install() {
        global $wp_stylesheet_path, $wp_template_path;
        $saved_paths = array( $wp_stylesheet_path, $wp_template_path );
        $this->setExpectedDeprecated( 'docspress/single/sidebar.php' );
        $theme = '/tmp/docspress-reader-comments-theme';
        $wp_stylesheet_path = $wp_template_path = $theme;
        wp_mkdir_p( $theme . '/docspress/single' );
        file_put_contents( $theme . '/docspress/single/sidebar.php', 'Sidebar override fixture' );
        file_put_contents( $theme . '/comments.php', 'Theme comments fixture' );
        $comments_template = static fn () => $theme . '/comments.php';
        add_filter( 'comments_template', $comments_template );

        try {
            wp_update_post( array( 'ID' => self::$hc['a2'], 'comment_status' => 'open' ) );
            self::render( '', self::$hc['a2'] );
            ob_start();
            docspress()->get_template_part( 'single/page' );
            $html = ob_get_clean();
            $this->assertTrue( str_contains( $html, 'Sidebar override fixture' ), 'the bundled page runs with the theme sidebar' );
            $this->assertTrue( ! str_contains( $html, 'Theme comments fixture' ), 'fresh sites keep comments hidden' );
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
}
