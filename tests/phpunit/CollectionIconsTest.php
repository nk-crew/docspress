<?php
/**
 * Collection icon compatibility, editing and rendering.
 *
 * @package docspress
 */

// phpcs:disable

class CollectionIconsTest extends DocsPress_TestCase {
    public function test_the_icon_registry_is_available_from_wordpress_7_1() {
        $version = get_bloginfo( 'version' );
        $this->assertSame( version_compare( $version, '7.1', '>=' ), function_exists( 'wp_get_icon' ), 'the public registry API arrived in WordPress 7.1' );
        if ( version_compare( $version, '7.2', '>=' ) ) {
            $this->assertSame( true, WP_Icon_Collections_Registry::get_instance()->get_registered( 'core' )['public'] ?? null, 'the collection visibility API must be available' );
        }
    }

    public function test_the_icon_picker_follows_the_collections_logical_parent() {
        $documentation = self::doc( 'Icon documentation' );
        $collection    = self::doc( 'Structural icon collection', $documentation );
        $article       = self::doc( 'Icon article', $collection );
        $standalone    = self::doc( 'Legacy standalone article', $documentation );
        wp_update_post( array( 'ID' => $standalone, 'post_content' => 'Standalone article text.' ) );
        $supported     = function_exists( 'wp_register_icon_collection' );
        DocsPress_Help_Center::forget();

        $this->assertSame( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'direct collection' );
        $this->assertSame( false, DocsPress_Collection_Icons::can_choose( get_post( $documentation ) ), 'documentation root' );
        $this->assertSame( false, DocsPress_Collection_Icons::can_choose( get_post( $article ) ), 'nested article' );
        $this->assertSame( false, DocsPress_Collection_Icons::can_choose( get_post( $standalone ) ), 'legacy article listed without a collection card' );

        wp_update_post( array( 'ID' => $collection, 'post_content' => 'Collection overview text.' ) );
        $this->assertSame( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'collection can have content and articles' );
        wp_update_post( array( 'ID' => $article, 'post_status' => 'draft' ) );
        $this->assertSame( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'collection can have only draft articles' );
        wp_update_post( array( 'ID' => $collection, 'post_status' => 'draft' ) );
        $this->assertSame( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'draft collections can have icons before publication' );

        $shared = self::doc( 'Shared article for icon collection', 0, 0, 'trash' );
        update_post_meta( $shared, DocsPress_Collection_Items::SHARED_META, '1' );
        wp_insert_post(
            array(
                'post_type'   => DocsPress_Collection_Items::POST_TYPE,
                'post_status' => 'publish',
                'post_parent' => $standalone,
                'post_title'  => 'Shared placement',
                'meta_input'  => array(
                    DocsPress_Collection_Items::KIND_META    => 'shared',
                    DocsPress_Collection_Items::ARTICLE_META => $shared,
                ),
            )
        );
        $this->assertSame( false, DocsPress_Collection_Icons::can_choose( get_post( $standalone ) ), 'a placement of a trashed article does not turn an article into a collection' );
        wp_update_post( array( 'ID' => $shared, 'post_status' => 'draft' ) );
        $this->assertSame( $supported, DocsPress_Collection_Icons::can_choose( get_post( $standalone ) ), 'a usable shared draft permits an icon before publication' );

        $original_settings = get_option( 'docspress_v3_settings' );
        try {
            self::single_setting( $documentation );
            wp_update_post( array( 'ID' => $collection, 'post_parent' => 0 ) );
            update_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, $documentation );
            $this->assertSame( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'flattened single-documentation collection' );
            $this->assertSame( false, DocsPress_Collection_Icons::can_choose( get_post( $article ) ), 'article under a flattened collection' );
        } finally {
            update_option( 'docspress_v3_settings', $original_settings );
            DocsPress_Help_Center::forget();
        }
    }

    public function test_a_card_renders_only_a_registered_icon_and_keeps_its_article_and_collection_links() {
        $documentation = self::doc( 'Icon reader documentation' );
        $collection    = self::doc( 'Icon reader collection', $documentation );
        self::doc( 'Icon reader article', $collection );
        update_post_meta( $collection, DocsPress_Collection_Icons::META, 'docspress/rocket-01' );
        DocsPress_Help_Center::forget();
        $render = static fn () => DocsPress_Help_Center_View::collections_index( get_post( $documentation ) );
        $html   = $render();

        $this->assertTrue( str_contains( $html, '>Icon reader collection</a>' ), 'structural collection title remains a link' );
        $this->assertTrue( str_contains( $html, '>Icon reader article</a>' ), 'structural collection still links to its article' );

        if ( ! function_exists( 'wp_get_icon' ) ) {
            $this->assertTrue( ! str_contains( $html, 'docspress-collection-icon' ), 'old WordPress omits the tile even with saved meta' );
            return;
        }

        $this->assertTrue( str_contains( $html, '<span class="docspress-collection-icon" aria-hidden="true"><svg' ), 'card gets a decorative SVG tile' );
        $this->assertTrue( str_contains( $html, '<path d="M' ), 'the filled outline survives the registry sanitizer' );

        update_post_meta( $collection, DocsPress_Collection_Icons::META, 'fixture-provider/fixture-star' );
        $this->assertTrue( ! str_contains( $render(), 'docspress-collection-icon' ), 'missing provider omits the tile' );
        wp_register_icon_collection( 'fixture-provider', array( 'label' => 'Fixture provider' ) );
        try {
            wp_register_icon(
                'fixture-provider/fixture-star',
                array( 'label' => 'Fixture star', 'content' => '<svg viewBox="0 0 24 24"><path d="M1 1L4 2L5 9Z"/></svg>' )
            );
            $this->assertTrue( str_contains( $render(), 'd="M1 1L4 2L5 9Z"' ), 'third-party icon renders when registered' );
        } finally {
            wp_unregister_icon_collection( 'fixture-provider' );
        }
        $this->assertSame( 'fixture-provider/fixture-star', get_post_meta( $collection, DocsPress_Collection_Icons::META, true ), 'provider removal preserves the selection' );
        $this->assertTrue( ! str_contains( $render(), 'docspress-collection-icon' ), 'provider removal removes the tile again' );

        if ( isset( WP_Icon_Collections_Registry::get_instance()->get_registered( 'core' )['public'] ) ) {
            wp_register_icon_collection( 'fixture-provider', array( 'label' => 'Fixture provider', 'public' => false ) );
            try {
                wp_register_icon(
                    'fixture-provider/fixture-star',
                    array( 'label' => 'Fixture star', 'content' => '<svg viewBox="0 0 24 24"><path d="M1 1L4 2L5 9Z"/></svg>' )
                );
                $this->assertTrue( '' !== wp_get_icon( 'fixture-provider/fixture-star' ), 'the private icon remains available to server code' );
                $this->assertTrue( ! str_contains( $render(), 'docspress-collection-icon' ), 'the card omits the private icon' );
            } finally {
                wp_unregister_icon_collection( 'fixture-provider' );
            }
        }
    }

    public function test_the_editor_saves_a_qualified_name_through_rest_and_rejects_unprivileged_edits() {
        $documentation = self::doc( 'Icon editing documentation' );
        $collection    = self::doc( 'Icon editing collection', $documentation );
        $key           = DocsPress_Collection_Icons::META;
        $supported     = function_exists( 'wp_register_icon_collection' );
        $this->assertSame( $supported, registered_meta_key_exists( 'post', $key, 'docs' ), 'meta only registered with the public registry' );
        if ( ! $supported ) {
            return;
        }

        $request = new WP_REST_Request( 'POST', '/wp/v2/docs/' . $collection );
        $request->set_body_params( array( 'meta' => array( $key => 'docspress/rocket-01', 'nav_title' => 'Fixture title' ) ) );
        try {
            wp_set_current_user( self::user( 'subscriber' ) );
            $this->assertSame( 403, rest_do_request( $request )->get_status(), 'subscribers cannot change the collection' );
            $this->assertSame( '', get_post_meta( $collection, $key, true ), 'unauthorized write leaves meta empty' );

            wp_set_current_user( self::user( 'administrator' ) );
            $this->assertSame( 200, rest_do_request( $request )->get_status(), 'editing saves the registry name' );
            $this->assertSame( 'docspress/rocket-01', get_post_meta( $collection, $key, true ), 'qualified name stored verbatim' );

            $icons = rest_do_request( '/wp/v2/icons/docspress' )->get_data();
            $this->assertTrue( count( $icons ) >= 150 && count( $icons ) <= 250, 'the real REST route lists the curated library' );
            $this->assertSame( array(), array_values( array_filter( $icons, static fn ( $icon ) => ! str_contains( $icon['content'], '<path d=' ) ) ), 'every registered icon has a fill outline after sanitization' );
            $this->assertSame( 'core/plus', rest_do_request( '/wp/v2/icons/core/plus' )->get_data()['name'] ?? '', 'the core collection remains available' );

            $request->set_body_params( array( 'meta' => array( $key => 'core/plus' ) ) );
            $this->assertSame( 200, rest_do_request( $request )->get_status(), 'editor can replace a selection' );
            $this->assertSame( 'core/plus', get_post_meta( $collection, $key, true ), 'replacement is stored' );

            $request->set_body_params( array( 'meta' => array( $key => '<svg onload="invalid"></svg>' ) ) );
            $this->assertSame( 200, rest_do_request( $request )->get_status(), 'invalid meta is sanitized through the REST update path' );
            $this->assertSame( '', get_post_meta( $collection, $key, true ), 'markup does not survive in the field' );

            update_post_meta( $collection, $key, 'core/plus' );
            $request->set_body_params( array( 'meta' => array( $key => '' ) ) );
            $this->assertSame( 200, rest_do_request( $request )->get_status(), 'editor can clear the icon' );
            $this->assertSame( '', get_post_meta( $collection, $key, true ), 'cleared icon is empty' );
            $this->assertSame( 'Fixture title', get_post_meta( $collection, 'nav_title', true ), 'updates preserve the other post options' );
        } finally {
            wp_set_current_user( 0 );
        }
    }

    public function test_the_editor_saves_an_excerpt_that_appears_on_a_collection_card() {
        $documentation = self::doc( 'Excerpt documentation' );
        $collection    = self::doc( 'Excerpt collection', $documentation );
        $excerpt       = 'A guide to setting up the help center.';
        self::doc( 'First excerpt article', $collection );

        $request = new WP_REST_Request( 'POST', '/wp/v2/docs/' . $collection );
        $request->set_body_params( array( 'excerpt' => $excerpt ) );

        try {
            wp_set_current_user( self::user( 'administrator' ) );
            $this->assertSame( 200, rest_do_request( $request )->get_status(), 'the editor saves the collection' );
            $this->assertSame( $excerpt, get_post_field( 'post_excerpt', $collection ), 'the editor persists the submitted excerpt' );

            DocsPress_Help_Center::forget();
            $markup = DocsPress_Help_Center_View::collections_index( get_post( $documentation ) );
            $this->assertTrue( str_contains( $markup, $excerpt ), 'the collection card renders the saved excerpt' );
        } finally {
            wp_set_current_user( 0 );
        }
    }
}
