<?php
/**
 * Collection icon compatibility, editing and rendering.
 *
 * @package docspress
 */

// phpcs:disable

if ( isset( $argv[2] ) ) {
    $expected_version = substr( $argv[2], 3 );
    $actual_version   = get_bloginfo( 'version' );
    docspress_test(
        "icon registry available on WordPress $actual_version",
        function () use ( $expected_version, $actual_version ) {
            docspress_assert(
                $expected_version === $actual_version || str_starts_with( $actual_version, $expected_version . '.' ),
                "expected WordPress $expected_version, got $actual_version"
            );
            docspress_assert( function_exists( 'wp_get_icon' ), 'the public registry API must be available' );
            if ( str_starts_with( $expected_version, '7.2' ) ) {
                docspress_same( true, WP_Icon_Collections_Registry::get_instance()->get_registered( 'core' )['public'] ?? null, 'the collection visibility API must be available' );
            }
        }
    );
}

docspress_test(
    'the icon picker follows the collection’s logical parent',
    function () {
        $documentation = docspress_doc( 'Icon documentation' );
        $collection    = docspress_doc( 'Structural icon collection', $documentation );
        $article       = docspress_doc( 'Icon article', $collection );
        $standalone    = docspress_doc( 'Legacy standalone article', $documentation );
        wp_update_post( array( 'ID' => $standalone, 'post_content' => 'Standalone article text.' ) );
        $supported     = function_exists( 'wp_register_icon_collection' );
        DocsPress_Help_Center::forget();

        docspress_same( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'direct collection' );
        docspress_same( false, DocsPress_Collection_Icons::can_choose( get_post( $documentation ) ), 'documentation root' );
        docspress_same( false, DocsPress_Collection_Icons::can_choose( get_post( $article ) ), 'nested article' );
        docspress_same( false, DocsPress_Collection_Icons::can_choose( get_post( $standalone ) ), 'legacy article listed without a collection card' );

        wp_update_post( array( 'ID' => $collection, 'post_content' => 'Collection overview text.' ) );
        docspress_same( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'collection can have content and articles' );
        wp_update_post( array( 'ID' => $article, 'post_status' => 'draft' ) );
        docspress_same( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'collection can have only draft articles' );
        wp_update_post( array( 'ID' => $collection, 'post_status' => 'draft' ) );
        docspress_same( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'draft collections can have icons before publication' );

        $shared = docspress_doc( 'Shared article for icon collection', 0, 0, 'trash' );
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
        docspress_same( false, DocsPress_Collection_Icons::can_choose( get_post( $standalone ) ), 'a placement of a trashed article does not turn an article into a collection' );
        wp_update_post( array( 'ID' => $shared, 'post_status' => 'draft' ) );
        docspress_same( $supported, DocsPress_Collection_Icons::can_choose( get_post( $standalone ) ), 'a usable shared draft permits an icon before publication' );

        $original_settings = get_option( 'docspress_v3_settings' );
        try {
            docspress_single_setting( $documentation );
            wp_update_post( array( 'ID' => $collection, 'post_parent' => 0 ) );
            update_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, $documentation );
            docspress_same( $supported, DocsPress_Collection_Icons::can_choose( get_post( $collection ) ), 'flattened single-documentation collection' );
            docspress_same( false, DocsPress_Collection_Icons::can_choose( get_post( $article ) ), 'article under a flattened collection' );
        } finally {
            update_option( 'docspress_v3_settings', $original_settings );
            DocsPress_Help_Center::forget();
        }
    }
);

docspress_test(
    'a card renders only a registered icon and keeps its article and collection links',
    function () {
        $documentation = docspress_doc( 'Icon reader documentation' );
        $collection    = docspress_doc( 'Icon reader collection', $documentation );
        docspress_doc( 'Icon reader article', $collection );
        update_post_meta( $collection, DocsPress_Collection_Icons::META, 'docspress/rocket-01' );
        DocsPress_Help_Center::forget();
        $render = static fn () => DocsPress_Help_Center_View::collections_index( get_post( $documentation ) );
        $html   = $render();

        docspress_assert( str_contains( $html, '>Icon reader collection</a>' ), 'structural collection title remains a link' );
        docspress_assert( str_contains( $html, '>Icon reader article</a>' ), 'structural collection still links to its article' );

        if ( ! function_exists( 'wp_get_icon' ) ) {
            docspress_assert( ! str_contains( $html, 'docspress-collection-icon' ), 'old WordPress omits the tile even with saved meta' );
            return;
        }

        docspress_assert( str_contains( $html, '<span class="docspress-collection-icon" aria-hidden="true"><svg' ), 'card gets a decorative SVG tile' );
        docspress_assert( str_contains( $html, '<path d="M' ), 'the filled outline survives the registry sanitizer' );

        update_post_meta( $collection, DocsPress_Collection_Icons::META, 'fixture-provider/fixture-star' );
        docspress_assert( ! str_contains( $render(), 'docspress-collection-icon' ), 'missing provider omits the tile' );
        wp_register_icon_collection( 'fixture-provider', array( 'label' => 'Fixture provider' ) );
        try {
            wp_register_icon(
                'fixture-provider/fixture-star',
                array( 'label' => 'Fixture star', 'content' => '<svg viewBox="0 0 24 24"><path d="M1 1L4 2L5 9Z"/></svg>' )
            );
            docspress_assert( str_contains( $render(), 'd="M1 1L4 2L5 9Z"' ), 'third-party icon renders when registered' );
        } finally {
            wp_unregister_icon_collection( 'fixture-provider' );
        }
        docspress_same( 'fixture-provider/fixture-star', get_post_meta( $collection, DocsPress_Collection_Icons::META, true ), 'provider removal preserves the selection' );
        docspress_assert( ! str_contains( $render(), 'docspress-collection-icon' ), 'provider removal removes the tile again' );

        if ( isset( WP_Icon_Collections_Registry::get_instance()->get_registered( 'core' )['public'] ) ) {
            wp_register_icon_collection( 'fixture-provider', array( 'label' => 'Fixture provider', 'public' => false ) );
            try {
                wp_register_icon(
                    'fixture-provider/fixture-star',
                    array( 'label' => 'Fixture star', 'content' => '<svg viewBox="0 0 24 24"><path d="M1 1L4 2L5 9Z"/></svg>' )
                );
                docspress_assert( '' !== wp_get_icon( 'fixture-provider/fixture-star' ), 'the private icon remains available to server code' );
                docspress_assert( ! str_contains( $render(), 'docspress-collection-icon' ), 'the card omits the private icon' );
            } finally {
                wp_unregister_icon_collection( 'fixture-provider' );
            }
        }
    }
);

docspress_test(
    'the editor saves a qualified name through REST and rejects unprivileged edits',
    function () {
        $documentation = docspress_doc( 'Icon editing documentation' );
        $collection    = docspress_doc( 'Icon editing collection', $documentation );
        $key           = DocsPress_Collection_Icons::META;
        $supported     = function_exists( 'wp_register_icon_collection' );
        docspress_same( $supported, registered_meta_key_exists( 'post', $key, 'docs' ), 'meta only registered with the public registry' );
        if ( ! $supported ) {
            return;
        }

        $request = new WP_REST_Request( 'POST', '/wp/v2/docs/' . $collection );
        $request->set_body_params( array( 'meta' => array( $key => 'docspress/rocket-01', 'nav_title' => 'Fixture title' ) ) );
        try {
            wp_set_current_user( docspress_user( 'subscriber' ) );
            docspress_same( 403, rest_do_request( $request )->get_status(), 'subscribers cannot change the collection' );
            docspress_same( '', get_post_meta( $collection, $key, true ), 'unauthorized write leaves meta empty' );

            wp_set_current_user( docspress_user( 'administrator' ) );
            docspress_same( 200, rest_do_request( $request )->get_status(), 'editing saves the registry name' );
            docspress_same( 'docspress/rocket-01', get_post_meta( $collection, $key, true ), 'qualified name stored verbatim' );

            $icons = rest_do_request( '/wp/v2/icons/docspress' )->get_data();
            docspress_assert( count( $icons ) >= 150 && count( $icons ) <= 250, 'the real REST route lists the curated library' );
            docspress_same( array(), array_values( array_filter( $icons, static fn ( $icon ) => ! str_contains( $icon['content'], '<path d=' ) ) ), 'every registered icon has a fill outline after sanitization' );
            docspress_same( 'core/plus', rest_do_request( '/wp/v2/icons/core/plus' )->get_data()['name'] ?? '', 'the core collection remains available' );

            $request->set_body_params( array( 'meta' => array( $key => 'core/plus' ) ) );
            docspress_same( 200, rest_do_request( $request )->get_status(), 'editor can replace a selection' );
            docspress_same( 'core/plus', get_post_meta( $collection, $key, true ), 'replacement is stored' );

            $request->set_body_params( array( 'meta' => array( $key => '<svg onload="invalid"></svg>' ) ) );
            docspress_same( 200, rest_do_request( $request )->get_status(), 'invalid meta is sanitized through the REST update path' );
            docspress_same( '', get_post_meta( $collection, $key, true ), 'markup does not survive in the field' );

            update_post_meta( $collection, $key, 'core/plus' );
            $request->set_body_params( array( 'meta' => array( $key => '' ) ) );
            docspress_same( 200, rest_do_request( $request )->get_status(), 'editor can clear the icon' );
            docspress_same( '', get_post_meta( $collection, $key, true ), 'cleared icon is empty' );
            docspress_same( 'Fixture title', get_post_meta( $collection, 'nav_title', true ), 'updates preserve the other post options' );
        } finally {
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'the editor saves an excerpt that appears on a collection card',
    function () {
        $documentation = docspress_doc( 'Excerpt documentation' );
        $collection    = docspress_doc( 'Excerpt collection', $documentation );
        $excerpt       = 'A guide to setting up the help center.';
        docspress_doc( 'First excerpt article', $collection );

        $request = new WP_REST_Request( 'POST', '/wp/v2/docs/' . $collection );
        $request->set_body_params( array( 'excerpt' => $excerpt ) );

        try {
            wp_set_current_user( docspress_user( 'administrator' ) );
            docspress_same( 200, rest_do_request( $request )->get_status(), 'the editor saves the collection' );
            docspress_same( $excerpt, get_post_field( 'post_excerpt', $collection ), 'the editor persists the submitted excerpt' );

            DocsPress_Help_Center::forget();
            $markup = DocsPress_Help_Center_View::collections_index( get_post( $documentation ) );
            docspress_assert( str_contains( $markup, $excerpt ), 'the collection card renders the saved excerpt' );
        } finally {
            wp_set_current_user( 0 );
        }
    }
);
