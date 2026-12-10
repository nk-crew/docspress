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

function docspress_admin_menu_for( $user ) {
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

docspress_test(
    'feedback and settings specialists can open their app without gaining docs access',
    function () {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $user = new WP_User( docspress_user( 'subscriber' ) );
        foreach ( array( 'edit_others_docs' => '/docspress/v1/feedback', 'manage_options' => '/docspress/v1/manager/settings' ) as $cap => $route ) {
            $user->add_cap( $cap );
            try {
                list( $registered ) = docspress_admin_menu_for( $user->ID );
                docspress_same( true, $registered, "$cap opens the DocsPress app" );
                docspress_same( 403, docspress_rest( 'GET', '/tree', array(), $user->ID )[0], 'the docs tree still requires edit_docs' );
                wp_set_current_user( $user->ID );
                docspress_same( 200, rest_do_request( $route )->get_status(), "$cap opens its REST route" );
                $other_route = 'manage_options' === $cap ? '/docspress/v1/feedback' : '/docspress/v1/manager/settings';
                docspress_same( 403, rest_do_request( $other_route )->get_status(), "$cap does not grant the other REST route" );
            } finally {
                wp_set_current_user( 0 );
                $user->remove_cap( $cap );
            }
        }
    }
);

docspress_test(
    'a taxonomy manager without edit_docs keeps the classic categories menu link',
    function () {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $user = new WP_User( docspress_user( 'subscriber' ) );
        $user->add_cap( 'manage_categories' );
        try {
            list( , $links ) = docspress_admin_menu_for( $user->ID );
            docspress_assert(
                in_array( 'edit-tags.php?taxonomy=docs_category&post_type=docs', $links, true ),
                'the Docs menu links to the classic categories screen'
            );
        } finally {
            $user->remove_cap( 'manage_categories' );
        }
    }
);

docspress_test(
    'the Docs menu opens the app when a settings specialist uses classic categories',
    function () {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $user = new WP_User( docspress_user( 'subscriber' ) );
        $user->add_cap( 'manage_categories' );
        $user->add_cap( 'manage_options' );
        try {
            list( , $links, $classes ) = docspress_admin_menu_for( $user->ID );
            docspress_same(
                array( 'docspress', 'edit-tags.php?taxonomy=docs_category&post_type=docs', 'admin.php?page=docspress&view=settings' ),
                $links,
                'the first link opens the app and both settings destinations are present'
            );
            docspress_same( array( 'admin.php?page=docspress&view=settings' => 'docspress-menu-group' ), $classes, 'only Settings starts a new group' );
        } finally {
            $user->remove_cap( 'manage_options' );
            $user->remove_cap( 'manage_categories' );
        }
    }
);

docspress_test(
    'the Docs submenu groups its screens like the sidebar and includes only permitted extensions',
    function () {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        add_theme_support( 'block-template-parts' );
        $register = static function ( $screens ) {
            $screens['example-reports'] = array( 'title' => 'Reports', 'capability' => 'manage_options', 'position' => 20, 'script' => 'example-reports' );
            $screens['example-requests'] = array( 'title' => 'Requests', 'capability' => 'manage_options', 'position' => 10, 'script' => 'example-requests', 'group' => 'inbox' );
            return $screens;
        };
        $register_settings = static function ( $sections ) {
            $section = array(
                'permission_callback' => '__return_true',
                'read_callback'       => '__return_empty_array',
                'sanitize_callback'   => '__return_empty_array',
                'save_callback'       => '__return_null',
                'menu_title'          => 'Preferences',
            );
            $sections['example-preferences'] = $section;
            return $sections;
        };
        add_filter( 'docspress_manager_screens', $register );
        add_filter( 'docspress_manager_settings_sections', $register_settings );
        try {
            list( , $links, $classes ) = docspress_admin_menu_for( docspress_user( 'administrator' ) );
            docspress_same(
                array(
                    'docspress',
                    'admin.php?page=docspress&view=shared',
                    'admin.php?page=docspress&view=categories',
                    'admin.php?page=docspress&view=feedback',
                    'admin.php?page=docspress&view=example-requests',
                    'admin.php?page=docspress&view=settings',
                    'admin.php?page=docspress&view=example-reports',
                ),
                $links,
                'the submenu keeps app screens in their groups, without settings tabs or the Site Editor'
            );
            docspress_same(
                array(
                    'admin.php?page=docspress&view=feedback' => 'docspress-menu-group',
                    'admin.php?page=docspress&view=settings' => 'docspress-menu-group',
                ),
                $classes,
                'a separator opens each group after the first'
            );

            list( , $links ) = docspress_admin_menu_for( docspress_user( 'editor' ) );
            docspress_assert(
                ! in_array( 'admin.php?page=docspress&view=settings', $links, true ) &&
                ! in_array( 'admin.php?page=docspress&view=example-requests', $links, true ),
                'the submenu omits settings and extensions the editor cannot open'
            );
        } finally {
            remove_filter( 'docspress_manager_screens', $register );
            remove_filter( 'docspress_manager_settings_sections', $register_settings );
            remove_theme_support( 'block-template-parts' );
        }
    }
);
