<?php
/**
 * Fixtures shared by the DocsPress tests.
 *
 * @package docspress
 */

// phpcs:disable

abstract class DocsPress_TestCase extends WP_UnitTestCase {
    const ADMIN_ID = 1;

    // The parent class can unregister every meta key after a test.
    public static $meta_keys;

    public function set_up() {
        parent::set_up();
        $GLOBALS['wp_meta_keys'] = self::$meta_keys;

        $this->set_permalink_structure( '/%postname%/' );
        docspress()->register_post_type();
        flush_rewrite_rules( false );
        DocsPress_Help_Center::forget();

        // Tests run the shutdown action themselves, and this callback would close the output buffer of PHPUnit.
        remove_action( 'shutdown', 'wp_ob_end_flush_all', 1 );
    }

    /**
     * Call a manager route as a user. Returns array( status, data ).
     */
    protected static function rest( $method, $route, $params = array(), $user_id = 0 ) {
        return self::dispatch( $method, '/docspress/v1/manager' . $route, $params, $user_id );
    }

    /**
     * Call a REST route as a user. Returns array( status, data ).
     */
    protected static function dispatch( $method, $route, $params, $user_id ) {
        wp_set_current_user( $user_id );
        $request = new WP_REST_Request( $method, $route );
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

    protected static function doc( $title, $parent = 0, $order = 0, $status = 'publish' ) {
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

    /**
     * Place a shared article or a link in a collection.
     */
    protected static function item( $kind, $collection, $order, $meta ) {
        $id = wp_insert_post( array( 'post_type' => 'docspress_item', 'post_status' => 'publish', 'post_title' => '', 'post_parent' => $collection, 'menu_order' => $order ) );
        update_post_meta( $id, 'docspress_item_kind', $kind );
        foreach ( $meta as $key => $value ) {
            update_post_meta( $id, $key, $value );
        }
        return $id;
    }

    protected static function user( $role ) {
        $user = get_user_by( 'login', "test-$role" );

        return $user ? $user->ID : wp_insert_user(
            array(
                'user_login' => "test-$role",
                'user_pass'  => wp_generate_password(),
                'user_email' => "test-$role@example.test",
                'role'       => $role,
            )
        );
    }

    /**
     * Titles of a collection's rows in a documentation listing.
     */
    protected static function rows( $documentation_id, $collection_id, $user_id ) {
        list( , $data ) = self::rest( 'GET', "/documentation/$documentation_id", array(), $user_id );
        foreach ( $data['collections'] as $collection ) {
            if ( $collection['id'] === $collection_id ) {
                return wp_list_pluck( $collection['items'], 'title' );
            }
        }
        return null;
    }

    protected static function single_setting( $id ) {
        $settings                            = get_option( 'docspress_v3_settings', array() );
        $settings['single_documentation_id'] = $id;
        update_option( 'docspress_v3_settings', $settings );
    }

    /**
     * Point the main query at a doc (or the docs home) as a front-end request would, then render block markup.
     */
    protected static function render( $markup, $post_id = 0, $documentation = '', $user_id = 0 ) {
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

    protected static function admin_menu_for( $user ) {
        $scope = array_fill_keys( array( 'menu', 'submenu', 'admin_page_hooks', '_registered_pages', '_parent_pages', 'plugin_page', 'pagenow' ), null );
        foreach ( $scope as $name => $value ) {
            $scope[ $name ] = $GLOBALS[ $name ] ?? null;
            $GLOBALS[ $name ] = array();
        }
        $GLOBALS['pagenow'] = 'admin.php';

        wp_set_current_user( $user );
        try {
            $admin = ( new ReflectionClass( DocsPress_Admin::class ) )->newInstanceWithoutConstructor();
            $admin->admin_menu();
            if ( ! isset( $GLOBALS['menu'][48] ) ) {
                return array( false, array(), array() );
            }
            $slug = $GLOBALS['menu'][48][2];
            $hook = get_plugin_page_hookname( $slug, '' );
            return array(
                false !== has_action( $hook, array( $admin, 'page_index' ) ),
                array_column( $GLOBALS['submenu'][ $slug ] ?? array(), 2 ),
                array_column( $GLOBALS['submenu'][ $slug ] ?? array(), 4, 2 ),
            );
        } finally {
            if ( isset( $hook ) ) {
                remove_action( $hook, array( $admin, 'page_index' ) );
                remove_action( 'load-' . $hook, array( $admin, 'enable_manager_fullscreen' ) );
            }
            foreach ( $scope as $name => $value ) {
                $GLOBALS[ $name ] = $value;
            }
            wp_set_current_user( 0 );
        }
    }

    protected static function category_redirect( $user, $search ) {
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
}
