<?php
/**
 * Legacy category list routing.
 *
 * @package docspress
 */

// phpcs:disable

require_once docspress()->plugin_path . 'includes/admin/class-admin.php';

function docspress_category_redirect( $user, $search ) {
    $get    = $_GET;
    $method = $_SERVER['REQUEST_METHOD'] ?? null;
    $screen = ( new ReflectionClass( DocsPress_Admin::class ) )->newInstanceWithoutConstructor();
    $capture = static function ( $url ) {
        throw new RuntimeException( $url );
    };

    wp_set_current_user( $user );
    $_GET = array( 'taxonomy' => 'docs_category', 'post_type' => 'docs', 's' => $search );
    $_SERVER['REQUEST_METHOD'] = 'GET';
    add_filter( 'wp_redirect', $capture );
    try {
        $screen->redirect_categories();
        return null;
    } catch ( RuntimeException $redirect ) {
        return $redirect->getMessage();
    } finally {
        remove_filter( 'wp_redirect', $capture );
        $_GET = $get;
        if ( null === $method ) {
            unset( $_SERVER['REQUEST_METHOD'] );
        } else {
            $_SERVER['REQUEST_METHOD'] = $method;
        }
        wp_set_current_user( 0 );
    }
}

docspress_test(
    'a taxonomy manager without Docs access stays on the classic categories screen',
    function () {
        $user = new WP_User( docspress_user( 'subscriber' ) );
        $user->add_cap( 'manage_categories' );
        try {
            docspress_assert( user_can( $user, get_taxonomy( 'docs_category' )->cap->manage_terms ), 'the user can manage the taxonomy' );
            docspress_assert( ! user_can( $user, get_post_type_object( 'docs' )->cap->edit_posts ), 'the user cannot open the Docs app' );
            docspress_same( null, docspress_category_redirect( $user->ID, 'Guides' ), 'the classic screen handles the request' );
        } finally {
            $user->remove_cap( 'manage_categories' );
        }
    }
);

docspress_test(
    'the legacy category redirect keeps a zero search query',
    function () {
        $url = docspress_category_redirect( docspress_user( 'administrator' ), '0' );
        parse_str( wp_parse_url( $url ?? '', PHP_URL_QUERY ) ?? '', $query );
        docspress_same( 'categories', $query['view'] ?? null, 'the app opens the categories view' );
        docspress_same( '0', $query['s'] ?? null, 'the app receives the zero search' );
    }
);
