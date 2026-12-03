<?php
/**
 * Reader feedback: 2.x votes and suggestions, the stored entries, the inbox and personal data.
 *
 * @package docspress
 */

// phpcs:disable

require_once '/wordpress/wp-content/plugins/docspress/includes/class-ajax.php';

/**
 * Call a 2.x admin-ajax action as a visitor. Returns the decoded JSON reply.
 */
function docspress_ajax( $action, $post ) {
    $die = function () {
        return function () {
            throw new RuntimeException( 'ajax-done' );
        };
    };
    add_filter( 'wp_doing_ajax', '__return_true' );
    add_filter( 'wp_die_ajax_handler', $die );
    wp_set_current_user( 0 );
    $_POST    = $post + array( '_wpnonce' => wp_create_nonce( 'docspress-ajax' ) );
    $_REQUEST = $_POST;
    ob_start();
    try {
        @do_action( "wp_ajax_nopriv_$action" );
    } catch ( RuntimeException $e ) {
        if ( 'ajax-done' !== $e->getMessage() ) {
            throw $e;
        }
    } finally {
        $output = ob_get_clean();
        remove_filter( 'wp_doing_ajax', '__return_true' );
        remove_filter( 'wp_die_ajax_handler', $die );
        $_POST    = array();
        $_REQUEST = array();
    }

    return json_decode( $output, true );
}

/**
 * Collect the emails WordPress would send while the callback runs.
 */
function docspress_mails( $callback ) {
    $mails   = array();
    $capture = function ( $short, $atts ) use ( &$mails ) {
        $mails[] = $atts;
        return true;
    };
    add_filter( 'pre_wp_mail', $capture, 10, 2 );
    try {
        $callback();
    } finally {
        remove_filter( 'pre_wp_mail', $capture, 10 );
    }

    return $mails;
}

docspress_test(
    'a 2.x vote adds to the article counter',
    function () {
        $product = docspress_doc( 'Vote Product' );
        $article = docspress_doc( 'Vote Article', docspress_doc( 'Vote Collection', $product ) );
        update_post_meta( $article, 'positive', '4' );

        $reply = docspress_ajax( 'docspress_ajax_feedback', array( 'post_id' => $article, 'type' => 'positive' ) );

        docspress_same( true, $reply['success'], 'vote reply' );
        docspress_same( '5', get_post_meta( $article, 'positive', true ), 'positive counter' );
        docspress_same( '', get_post_meta( $article, 'negative', true ), 'negative counter untouched' );
    }
);
