<?php
/**
 * Admin access for built-in roles and roles with individual capabilities.
 *
 * @package docspress
 */

// phpcs:disable

require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once docspress()->plugin_path . 'includes/admin/class-admin.php';
require_once docspress()->plugin_path . 'includes/class-export.php';

function docspress_role_manager_config( $user ) {
    $plugin = docspress();
    $path   = $plugin->plugin_path;
    $asset  = sys_get_temp_dir() . '/docspress-admin-app-assets/assets/admin/js/manager.asset.min.php';
    wp_mkdir_p( dirname( $asset ) );
    file_put_contents( $asset, '<?php return array( "dependencies" => array(), "version" => "test" );' );
    $plugin->plugin_path = dirname( $asset, 4 ) . '/';

    wp_set_current_user( $user );
    try {
        $scripts = wp_scripts();
        $scripts->remove( 'docspress-manager' );
        $admin = ( new ReflectionClass( DocsPress_Admin::class ) )->newInstanceWithoutConstructor();
        $admin->admin_scripts( 'toplevel_page_docspress' );
        $data = $scripts->get_data( 'docspress-manager', 'data' );
        return json_decode( substr( $data, strlen( 'var docspressManager = ' ), -1 ), true, 512, JSON_THROW_ON_ERROR );
    } finally {
        $plugin->plugin_path = $path;
        wp_set_current_user( 0 );
        unlink( $asset );
        for ( $dir = dirname( $asset ); basename( $dir ) !== basename( sys_get_temp_dir() ); $dir = dirname( $dir ) ) {
            rmdir( $dir );
        }
    }
}

function docspress_export_request( $user, $post ) {
    $start = static function () {
        throw new RuntimeException( 'started' );
    };
    $die = static fn () => static function () {
        throw new RuntimeException( 'denied' );
    };
    $get = $_GET;
    $request = $_REQUEST;
    wp_set_current_user( $user );
    $_GET = array( 'doc_id' => $post );
    $_REQUEST = $_GET + array( '_wpnonce' => wp_create_nonce( 'docspress-admin-nonce' ) );
    add_filter( 'upload_dir', $start );
    add_filter( 'wp_doing_ajax', '__return_true' );
    add_filter( 'wp_die_ajax_handler', $die );
    ob_start();
    try {
        do_action( 'wp_ajax_docspress_export_doc' );
        return 'did not run';
    } catch ( RuntimeException $e ) {
        return $e->getMessage();
    } finally {
        ob_end_clean();
        remove_filter( 'upload_dir', $start );
        remove_filter( 'wp_doing_ajax', '__return_true' );
        remove_filter( 'wp_die_ajax_handler', $die );
        $_GET = $get;
        $_REQUEST = $request;
        wp_set_current_user( 0 );
    }
}

$specialists = array(
    'feedback-only'     => array( 'edit_others_docs' => true ),
    'categories-only'   => array( 'manage_categories' => true ),
    'docs-categories'   => array( 'edit_docs' => true, 'manage_categories' => true ),
    'settings-only'     => array( 'manage_options' => true ),
);
foreach ( $specialists as $role => $caps ) {
    add_role( $role, $role, $caps );
}

// Docs, feedback, settings, classic categories, REST term creation, Site Editor.
$matrix = array(
    'administrator'   => array( true,  true,  true,  true,  true,  true ),
    'editor'          => array( true,  true,  false, true,  true,  false ),
    'author'          => array( false, false, false, false, true,  false ),
    'feedback-only'   => array( false, true,  false, false, false, false ),
    'categories-only' => array( false, false, false, true,  false, false ),
    'docs-categories'  => array( true,  false, false, true,  false, false ),
    'settings-only'    => array( false, false, true,  false, false, false ),
);

foreach ( $matrix as $role => list( $docs, $feedback, $settings, $categories, $rest_create, $templates ) ) {
    docspress_test(
        "$role keeps access to the same admin screens and export credentials",
        function () use ( $role, $docs, $feedback, $settings, $categories, $rest_create, $templates ) {
            $user = docspress_user( $role );
            $classic_categories = 'edit-tags.php?taxonomy=docs_category&post_type=docs';
            list( $opens_app, $links ) = docspress_admin_menu_for( $user );
            docspress_same( $docs || $feedback || $settings || $categories, $opens_app, 'DocsPress navigation is reachable' );
            $config = docspress_role_manager_config( $user );
            docspress_same( $docs, ! empty( $config['canDocs'] ), 'docs view' );
            docspress_same( $feedback, ! empty( $config['canFeedback'] ), 'feedback view' );
            docspress_same( $settings, ! empty( $config['canSettings'] ), 'settings view' );
            docspress_same( $templates && ( wp_is_block_theme() || current_theme_supports( 'block-template-parts' ) ), ! empty( $config['templatesUrl'] ), 'Site Editor link' );
            docspress_same( $docs, ! empty( $config['exportNonce'] ), 'HTML export nonce' );
            docspress_same( $docs, ! empty( $config['exportUrl'] ), 'HTML export endpoint in the app' );
            $in_app = $categories && $rest_create;
            $classic = $categories && ! $rest_create;
            docspress_same( $in_app, ! empty( $config['canCategories'] ), 'in-app category writes' );
            docspress_same( $classic, in_array( $classic_categories, $links, true ), 'classic categories menu' );
            docspress_same( $classic ? admin_url( $classic_categories ) : '', $config['classicCategoriesUrl'] ?? '', 'classic categories link in app' );
            docspress_same( $in_app, null !== docspress_category_redirect( $user, 'Guides' ), 'classic categories GET redirect' );
        }
    );

    docspress_test(
        "$role keeps access to manager, feedback, settings, and category REST actions",
        function () use ( $role, $docs, $feedback, $settings, $categories, $rest_create ) {
            wp_set_current_user( docspress_user( $role ) );
            $term = wp_insert_term( "Category fixture $role", 'docs_category' )['term_id'];
            $taxonomy = get_taxonomy( 'docs_category' );
            $routes = array(
                array( 'GET', 'docspress/v1/manager/tree', array(), $docs ),
                array( 'GET', 'docspress/v1/manager/documentation/1', array(), $docs ),
                array( 'GET', 'docspress/v1/manager/shared', array(), $docs ),
                array( 'GET', 'docspress/v1/feedback', array(), $feedback ),
                array( 'GET', 'docspress/v1/feedback/1', array(), $feedback ),
                array( 'POST', 'docspress/v1/feedback/1', array( 'status' => 'new' ), $feedback ),
                array( 'POST', 'docspress/v1/feedback/1/notes', array( 'text' => 'A note' ), $feedback ),
                array( 'POST', 'docspress/v1/feedback', array( 'article' => 1, 'comment' => 'Feedback' ), true ),
                array( 'GET', 'docspress/v1/manager/settings', array(), $settings ),
                array( 'GET', 'wp/v2/docs_category', array(), true ),
                array( 'GET', 'wp/v2/docs_category', array( 'context' => 'edit' ), $categories ),
                array( 'GET', "wp/v2/docs_category/$term", array( 'context' => 'edit' ), $categories ),
                array( 'POST', 'wp/v2/docs_category', array( 'name' => "New category $role" ), $rest_create ),
                array( 'POST', "wp/v2/docs_category/$term", array( 'name' => "Renamed $role" ), $categories ),
                array( 'DELETE', "wp/v2/docs_category/$term", array( 'force' => true ), $categories ),
            );
            foreach ( array( 'documentation', 'articles', 'export' ) as $section ) {
                $routes[] = array( 'PATCH', "docspress/v1/manager/settings/$section", array( 'values' => array( 'field' => true ) ), $settings );
            }
            $accept = static fn () => new WP_REST_Response( null, 204 );
            add_filter( 'rest_dispatch_request', $accept );
            try {
                docspress_same( $categories, current_user_can( $taxonomy->cap->manage_terms ), 'classic categories list' );
                docspress_same( $categories, current_user_can( $taxonomy->cap->edit_terms ), 'classic category creation' );
                docspress_same( $categories, current_user_can( 'edit_term', $term ), 'classic category edit' );
                docspress_same( $categories, current_user_can( 'delete_term', $term ), 'classic category delete' );
                foreach ( $routes as list( $method, $path, $params, $allowed ) ) {
                    $request = new WP_REST_Request( $method, "/$path" );
                    if ( 'GET' === $method ) {
                        $request->set_query_params( $params );
                    } else {
                        $request->set_body_params( $params );
                    }
                    docspress_same( $allowed ? 204 : 403, rest_do_request( $request )->get_status(), "$method $path reaches its callback only for the allowed roles" );
                }
            } finally {
                remove_filter( 'rest_dispatch_request', $accept );
                wp_delete_term( $term, 'docs_category' );
                wp_set_current_user( 0 );
            }
        }
    );

    docspress_test(
        "$role can start HTML export only for docs it can edit and read",
        function () use ( $role, $docs, $feedback ) {
            $user = docspress_user( $role );
            wp_set_current_user( $user );
            $own = docspress_doc( 'Own export draft', 0, 0, 'draft' );
            $other = wp_insert_post(
                array(
                    'post_type'   => 'docs',
                    'post_status' => 'draft',
                    'post_title'  => 'Another author’s export draft',
                    'post_author' => docspress_user( 'author' ) === $user ? docspress_user( 'editor' ) : docspress_user( 'author' ),
                )
            );
            try {
                docspress_same( $docs && 'docs-categories' !== $role ? 'started' : 'denied', docspress_export_request( $user, $own ), 'export an own draft' );
                docspress_same( $docs && $feedback ? 'started' : 'denied', docspress_export_request( $user, $other ), 'export another author’s draft' );
            } finally {
                wp_delete_post( $own, true );
                wp_delete_post( $other, true );
                wp_set_current_user( 0 );
            }
        }
    );
}

docspress_test(
    'a docs editor without edit_posts can still create categories from the classic screen',
    function () {
        require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
        wp_set_current_user( docspress_user( 'docs-categories' ) );
        $slug = 'classic-category-fixture';
        $post = $_POST;
        $request = $_REQUEST;
        $_POST = array( 'taxonomy' => 'docs_category', 'tag-name' => 'Classic category fixture', 'slug' => $slug );
        $_REQUEST = $_POST + array( '_wpnonce_add-tag' => wp_create_nonce( 'add-tag' ) );
        $created = static function () {
            throw new RuntimeException( 'term created' );
        };
        $die = static fn () => static function () {
            throw new RuntimeException( 'classic category action stopped' );
        };
        add_action( 'created_docs_category', $created );
        add_filter( 'wp_doing_ajax', '__return_true' );
        add_filter( 'wp_die_ajax_handler', $die );
        try {
            $rest = new WP_REST_Request( 'POST', '/wp/v2/docs_category' );
            $rest->set_body_params( array( 'name' => 'Classic category fixture', 'slug' => $slug ) );
            docspress_same( 403, rest_do_request( $rest )->get_status(), 'REST rejects term creation' );
            try {
                wp_ajax_add_tag();
            } catch ( RuntimeException $e ) {
                docspress_same( 'term created', $e->getMessage(), 'classic AJAX creates the term' );
            }
            docspress_assert( get_term_by( 'slug', $slug, 'docs_category' ) instanceof WP_Term, 'the classic term was stored' );
        } finally {
            remove_action( 'created_docs_category', $created );
            remove_filter( 'wp_doing_ajax', '__return_true' );
            remove_filter( 'wp_die_ajax_handler', $die );
            $_POST = $post;
            $_REQUEST = $request;
            $term = get_term_by( 'slug', $slug, 'docs_category' );
            if ( $term ) {
                wp_delete_term( $term->term_id, 'docs_category' );
            }
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export includes published articles and readable drafts only',
    function () {
        $owner = docspress_user( 'administrator' );
        $limited = new WP_User( docspress_user( 'docs-categories' ) );
        $limited->add_cap( 'read' );
        wp_set_current_user( $limited->ID );
        $root = docspress_doc( 'Export root', 0, 0, 'draft' );
        $published = docspress_doc( 'Published child', $root, 1 );
        $own = docspress_doc( 'Own draft child', $root, 2, 'draft' );
        wp_set_current_user( $owner );
        $other = docspress_doc( 'Another author’s draft child', $root, 3, 'draft' );
        $children = array_map( 'get_post', array( $published, $own, $other ) );
        try {
            $export = new DocsPress_Export();
            docspress_same( array( $published, $own, $other ), array_column( $export->build_tree( $children, $root ), 'id' ), 'administrator includes every readable child' );
            docspress_same( 'started', docspress_export_request( $limited->ID, $root ), 'a docs editor with read access can export their own root' );
            wp_set_current_user( $limited->ID );
            docspress_same( array( $published, $own ), array_column( $export->build_tree( $children, $root ), 'id' ), 'narrow docs role excludes the other author’s draft' );
        } finally {
            wp_set_current_user( 0 );
            $limited->remove_cap( 'read' );
            foreach ( array( $other, $own, $published, $root ) as $post ) {
                wp_delete_post( $post, true );
            }
        }
    }
);
