<?php
/**
 * Legacy category list routing.
 *
 * @package docspress
 */

// phpcs:disable

class AdminCategoriesTest extends DocsPress_TestCase {
    public function test_a_taxonomy_manager_without_docs_access_stays_on_the_classic_categories_screen() {
        $user = new WP_User( self::user( 'subscriber' ) );
        $user->add_cap( 'manage_categories' );
        try {
            $this->assertTrue( user_can( $user, get_taxonomy( 'docs_category' )->cap->manage_terms ), 'the user can manage the taxonomy' );
            $this->assertTrue( ! user_can( $user, get_post_type_object( 'docs' )->cap->edit_posts ), 'the user cannot open the Docs app' );
            $this->assertSame( null, self::category_redirect( $user->ID, 'Guides' ), 'the classic screen handles the request' );
        } finally {
            $user->remove_cap( 'manage_categories' );
        }
    }

    public function test_the_legacy_category_redirect_keeps_a_zero_search_query() {
        $url = self::category_redirect( self::user( 'administrator' ), '0' );
        parse_str( wp_parse_url( $url ?? '', PHP_URL_QUERY ) ?? '', $query );
        $this->assertSame( 'categories', $query['view'] ?? null, 'the app opens the categories view' );
        $this->assertSame( '0', $query['s'] ?? null, 'the app receives the zero search' );
    }

    public function test_feedback_and_settings_specialists_can_open_their_app_without_gaining_docs_access() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $user = new WP_User( self::user( 'subscriber' ) );
        foreach ( array( 'edit_others_docs' => '/docspress/v1/feedback', 'manage_options' => '/docspress/v1/manager/settings' ) as $cap => $route ) {
            $user->add_cap( $cap );
            try {
                list( $registered ) = self::admin_menu_for( $user->ID );
                $this->assertSame( true, $registered, "$cap opens the DocsPress app" );
                $this->assertSame( 403, self::rest( 'GET', '/tree', array(), $user->ID )[0], 'the docs tree still requires edit_docs' );
                wp_set_current_user( $user->ID );
                $this->assertSame( 200, rest_do_request( $route )->get_status(), "$cap opens its REST route" );
                $other_route = 'manage_options' === $cap ? '/docspress/v1/feedback' : '/docspress/v1/manager/settings';
                $this->assertSame( 403, rest_do_request( $other_route )->get_status(), "$cap does not grant the other REST route" );
            } finally {
                wp_set_current_user( 0 );
                $user->remove_cap( $cap );
            }
        }
    }

    public function test_a_taxonomy_manager_without_edit_docs_keeps_the_classic_categories_menu_link() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $user = new WP_User( self::user( 'subscriber' ) );
        $user->add_cap( 'manage_categories' );
        try {
            list( , $links ) = self::admin_menu_for( $user->ID );
            $this->assertTrue(
                in_array( 'edit-tags.php?taxonomy=docs_category&post_type=docs', $links, true ),
                'the Docs menu links to the classic categories screen'
            );
        } finally {
            $user->remove_cap( 'manage_categories' );
        }
    }

    public function test_the_docs_menu_opens_the_app_when_a_settings_specialist_uses_classic_categories() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $user = new WP_User( self::user( 'subscriber' ) );
        $user->add_cap( 'manage_categories' );
        $user->add_cap( 'manage_options' );
        try {
            list( , $links, $classes ) = self::admin_menu_for( $user->ID );
            $this->assertSame(
                array( 'docspress', 'edit-tags.php?taxonomy=docs_category&post_type=docs', 'admin.php?page=docspress&view=settings' ),
                $links,
                'the first link opens the app and both settings destinations are present'
            );
            $this->assertSame( array( 'admin.php?page=docspress&view=settings' => 'docspress-menu-group' ), $classes, 'only Settings starts a new group' );
        } finally {
            $user->remove_cap( 'manage_options' );
            $user->remove_cap( 'manage_categories' );
        }
    }

    public function test_the_docs_submenu_groups_its_screens_like_the_sidebar_and_includes_only_permitted_extensions() {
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
            list( , $links, $classes ) = self::admin_menu_for( self::user( 'administrator' ) );
            $this->assertSame(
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
            $this->assertSame(
                array(
                    'admin.php?page=docspress&view=feedback' => 'docspress-menu-group',
                    'admin.php?page=docspress&view=settings' => 'docspress-menu-group',
                ),
                $classes,
                'a separator opens each group after the first'
            );

            list( , $links ) = self::admin_menu_for( self::user( 'editor' ) );
            $this->assertTrue(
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
}
