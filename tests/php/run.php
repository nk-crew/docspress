<?php
/**
 * PHP tests, run inside WordPress Playground by tests/php/run.sh.
 *
 * @package docspress
 */

// phpcs:disable

require '/wordpress/wp-load.php';

$GLOBALS['docspress_test_failures'] = array();
$GLOBALS['docspress_test_count']    = 0;

function docspress_test( $name, $callback ) {
    $before = count( $GLOBALS['docspress_test_failures'] );
    try {
        $callback();
    } catch ( Throwable $e ) {
        $GLOBALS['docspress_test_failures'][] = "$name: " . get_class( $e ) . ': ' . $e->getMessage() . ' at ' . $e->getFile() . ':' . $e->getLine();
    }
    ++$GLOBALS['docspress_test_count'];
    echo ( count( $GLOBALS['docspress_test_failures'] ) === $before ? 'ok   ' : 'FAIL ' ) . $name . "\n";
}

function docspress_assert( $condition, $message ) {
    if ( ! $condition ) {
        $trace = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 );
        $frame = isset( $trace[1]['function'] ) && 'docspress_same' === $trace[1]['function'] ? $trace[1] : $trace[0];
        $GLOBALS['docspress_test_failures'][] = $message . ' (' . basename( $frame['file'] ) . ':' . $frame['line'] . ')';
    }
}

function docspress_same( $expected, $actual, $message ) {
    docspress_assert( $expected === $actual, $message . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

/**
 * Call a manager route as a user. Returns array( status, data ).
 */
function docspress_rest( $method, $route, $params = array(), $user_id = 0 ) {
    wp_set_current_user( $user_id );
    $request = new WP_REST_Request( $method, '/docspress/v1/manager' . $route );
    if ( 'GET' === $method ) {
        $request->set_query_params( $params );
    } else {
        $request->set_header( 'content-type', 'application/json' );
        $request->set_body( wp_json_encode( $params ) );
    }
    $response = rest_do_request( $request );
    wp_set_current_user( 0 );

    return array( $response->get_status(), $response->get_data() );
}

function docspress_doc( $title, $parent = 0, $order = 0, $status = 'publish' ) {
    return wp_insert_post(
        array(
            'post_type'   => 'docs',
            'post_status' => $status,
            'post_title'  => $title,
            'post_parent' => $parent,
            'menu_order'  => $order,
        )
    );
}

function docspress_user( $role ) {
    static $users = array();
    if ( ! isset( $users[ $role ] ) ) {
        $users[ $role ] = wp_insert_user(
            array(
                'user_login' => "test-$role",
                'user_pass'  => wp_generate_password(),
                'user_email' => "test-$role@example.test",
                'role'       => $role,
            )
        );
    }
    return $users[ $role ];
}

/**
 * Titles of a collection's rows in a documentation listing.
 */
function docspress_rows( $documentation_id, $collection_id, $user_id ) {
    list( , $data ) = docspress_rest( 'GET', "/documentation/$documentation_id", array(), $user_id );
    foreach ( $data['collections'] as $collection ) {
        if ( $collection['id'] === $collection_id ) {
            return wp_list_pluck( $collection['items'], 'title' );
        }
    }
    return null;
}

function docspress_single_setting( $id ) {
    $settings = get_option( 'docspress_v3_settings', array() );
    $settings['single_documentation_id'] = $id;
    update_option( 'docspress_v3_settings', $settings );
}

$files = isset( $argv[1] ) ? array( __DIR__ . '/' . basename( $argv[1] ) ) : glob( __DIR__ . '/test-*.php' );
foreach ( $files as $file ) {
    require $file;
}

echo "\n" . $GLOBALS['docspress_test_count'] . ' tests, ' . count( $GLOBALS['docspress_test_failures'] ) . " failures\n";
foreach ( $GLOBALS['docspress_test_failures'] as $failure ) {
    echo "  - $failure\n";
}

exit( $GLOBALS['docspress_test_failures'] ? 1 : 0 );
