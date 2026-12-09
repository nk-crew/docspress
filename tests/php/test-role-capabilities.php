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
    'templates-only'    => array( 'edit_theme_options' => true ),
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
    'templates-only'    => array( false, false, false, false, false, false ),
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
            $screens = array_column( $config['screens'], null, 'slug' );
            docspress_same( $docs, $screens['docs']['allowed'], 'docs view' );
            docspress_same( $docs, $screens['shared']['allowed'], 'shared articles view' );
            docspress_same( $feedback, $screens['feedback']['allowed'], 'feedback view' );
            docspress_same( $settings, $screens['settings']['allowed'], 'settings view' );
            docspress_same( $templates && ( wp_is_block_theme() || current_theme_supports( 'block-template-parts' ) ), $screens['templates']['allowed'], 'Site Editor link' );
            docspress_same( $docs, ! empty( $config['exportNonce'] ), 'HTML export nonce' );
            docspress_same( $docs, ! empty( $config['exportUrl'] ), 'HTML export endpoint in the app' );
            $in_app = $categories && $rest_create;
            $classic = $categories && ! $rest_create;
            $category_screen = $screens['categories'];
            docspress_same( $in_app, $category_screen['allowed'] && ! $category_screen['href'], 'in-app category writes' );
            docspress_same( $classic, in_array( $classic_categories, $links, true ), 'classic categories menu' );
            docspress_same( $classic ? $classic_categories : '', $category_screen['allowed'] ? $category_screen['href'] : '', 'classic categories link in app' );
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
                array( 'POST', 'docspress/v1/manager/docs', array( 'kind' => 'documentation', 'title' => 'New documentation' ), $docs ),
                array( 'POST', 'docspress/v1/manager/items', array( 'kind' => 'link', 'collection' => 1 ), $docs ),
                array( 'POST', 'docspress/v1/manager/items/1', array( 'title' => 'Renamed link' ), $docs ),
                array( 'POST', 'docspress/v1/manager/move', array( 'id' => 1, 'parent' => 0 ), $docs ),
                array( 'POST', 'docspress/v1/manager/share', array( 'id' => 1 ), $docs ),
                array( 'POST', 'docspress/v1/manager/trash', array( 'ids' => array( 1 ) ), $docs ),
                array( 'POST', 'docspress/v1/manager/restore', array( 'ids' => array( 1 ) ), $docs ),
                array( 'POST', 'docspress/v1/manager/duplicate', array( 'id' => 1 ), $docs ),
                array( 'GET', 'docspress/v1/feedback', array(), $feedback ),
                array( 'GET', 'docspress/v1/feedback/1', array(), $feedback ),
                array( 'POST', 'docspress/v1/feedback/1', array( 'status' => 'new' ), $feedback ),
                array( 'POST', 'docspress/v1/feedback/1/notes', array( 'text' => 'A note' ), $feedback ),
                array( 'POST', 'docspress/v1/feedback', array( 'article' => 1, 'comment' => 'Feedback' ), true ),
                array( 'GET', 'docspress/v1/manager/settings', array(), $settings ),
                array( 'GET', 'wp/v2/docs_category', array(), true ),
                array( 'GET', "wp/v2/docs_category/$term", array(), true ),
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
}

$export_access_before_132 = array(
    'administrator'   => array( 'started', 'started', true ),
    'editor'          => array( 'started', 'started', true ),
    'author'          => array( 'denied',  'denied',  false ),
    'feedback-only'   => array( 'denied',  'denied',  false ),
    'categories-only' => array( 'denied',  'denied',  false ),
    'docs-categories'  => array( 'started', 'denied',  true ),
    'settings-only'   => array( 'denied',  'denied',  false ),
);
foreach ( $export_access_before_132 as $role => list( $own_access, $other_access, $published_access ) ) {
    docspress_test(
        "$role retains its HTML export access from before PR #132",
        function () use ( $role, $own_access, $other_access, $published_access ) {
            $user = docspress_user( $role );
            wp_set_current_user( $user );
            $own = docspress_doc( 'Own export draft', 0, 0, 'draft' );
            wp_set_current_user( docspress_user( 'docspress_manager' ) );
            $other = docspress_doc( 'Another author’s export draft', $own, 0, 'draft' );
            $published = docspress_doc( 'Published article', $other );
            try {
                $own_result = docspress_export_request( $user, $own );
                docspress_same( $own_access, $own_result, 'export an own draft' );
                docspress_same( $other_access, docspress_export_request( $user, $other ), 'export another author’s draft' );
                wp_set_current_user( $user );
                $includes_published = false;
                if ( 'started' === $own_result ) {
                    $tree = ( new DocsPress_Export() )->build_tree( array_map( 'get_post', array( $other, $published ) ), $own );
                    $includes_published = in_array( $published, array_column( $tree, 'id' ), true );
                }
                docspress_same( $published_access, $includes_published, 'export the published descendant from an own root' );
            } finally {
                wp_delete_post( $published, true );
                wp_delete_post( $other, true );
                wp_delete_post( $own, true );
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
    'HTML export promotes descendants of unreadable drafts and keeps contiguous filenames',
    function () {
        $owner = docspress_user( 'administrator' );
        $limited = docspress_user( 'docs-categories' );
        wp_set_current_user( $limited );
        $root = docspress_doc( 'Export root', 0, 0, 'draft' );
        $collection = docspress_doc( 'Collection', $root, 0 );
        $following = docspress_doc( 'Following article', $collection, 1 );
        wp_set_current_user( $owner );
        $other = docspress_doc( 'Hidden draft', $collection, 0, 'draft' );
        $nested = docspress_doc( 'Nested hidden draft', $other, 0, 'draft' );
        $published = docspress_doc( 'Published child', $nested, 0 );
        wp_set_current_user( $limited );
        $own = docspress_doc( 'Own draft child', $nested, 1, 'draft' );
        wp_update_post( array( 'ID' => $own, 'post_name' => 'own-draft-child' ) );
        $children = array_map( 'get_post', array( $collection, $other, $nested, $published, $own, $following ) );
        try {
            $export = new DocsPress_Export();
            wp_set_current_user( $owner );
            docspress_same( array( $collection, $other, $nested, $published, $own, $following ), array_column( $export->build_tree( $children, $root ), 'id' ), 'administrator includes every readable child in depth-first order' );
            wp_set_current_user( $limited );
            docspress_same(
                array( $collection => '1.collection.html', $published => '1.1.published-child.html', $own => '1.2.own-draft-child.html', $following => '1.3.following-article.html' ),
                array_column( $export->build_tree( $children, $root ), 'file_name', 'id' ),
                'children of skipped drafts are numbered under the nearest exported ancestor'
            );
        } finally {
            wp_set_current_user( 0 );
            foreach ( array( $own, $published, $nested, $other, $following, $collection, $root ) as $post ) {
                wp_delete_post( $post, true );
            }
        }
    }
);

docspress_test(
    'HTML export of a slugless draft preserves a separate finished archive',
    function () {
        wp_set_current_user( docspress_user( 'docs-categories' ) );
        $draft = docspress_doc( 'Slugless export draft', 0, 0, 'draft' );
        $export = new DocsPress_Export();
        $export->export_path .= '/admin-app-hardening-slugless';
        wp_mkdir_p( $export->export_path );
        $existing = $export->export_path . '/previous-export.zip';
        $archive = new ZipArchive();
        $archive->open( $existing, ZipArchive::CREATE );
        $archive->addFromString( 'index.html', 'Previous finished export' );
        $archive->close();
        $previous = file_get_contents( $existing );
        $http = static fn () => array( 'response' => array( 'code' => 404 ), 'body' => '<html>Not found</html>' );
        add_filter( 'pre_http_request', $http );
        try {
            docspress_same( '', get_post_field( 'post_name', $draft ), 'the draft has no slug' );
            $export->run( $draft );
            docspress_assert( is_file( $existing ) && $previous === file_get_contents( $existing ), 'the previous ZIP keeps its original bytes' );
            if ( true !== $archive->open( $export->export_path . '/' . $draft . '.zip' ) ) {
                throw new RuntimeException( 'The draft archive is missing under its post ID.' );
            }
            $archive->close();
        } finally {
            remove_filter( 'pre_http_request', $http );
            $export->rimraf_dir( $export->export_path );
            wp_delete_post( $draft, true );
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export archives the published article below another author’s slugless draft',
    function () {
        wp_set_current_user( docspress_user( 'administrator' ) );
        $root = docspress_doc( 'Export article manual' );
        $draft = docspress_doc( 'Slugless parent', $root, 0, 'draft' );
        $article = docspress_doc( 'Published export article', $draft );
        $content = 'Read the exported article offline.';
        wp_update_post( array( 'ID' => $article, 'post_content' => $content ) );
        wp_set_current_user( docspress_user( 'docs-categories' ) );
        $export = new DocsPress_Export();
        $export->export_path .= '/admin-app-hardening-article';
        $http = static function ( $response, $args, $url ) {
            $user = get_current_user_id();
            wp_set_current_user( 0 );
            try {
                $post = get_post( url_to_postid( $url ) ?: -1 );
                $public = $post && 'publish' === $post->post_status;
                return array(
                    'response' => array( 'code' => $public ? 200 : 404 ),
                    'body' => '<html>' . ( $public ? $post->post_content : 'Not found' ) . '</html>',
                );
            } finally {
                wp_set_current_user( $user );
            }
        };
        add_filter( 'pre_http_request', $http, 10, 3 );
        try {
            docspress_same( '', get_post_field( 'post_name', $draft ), 'the parent has no slug' );
            docspress_same( false, current_user_can( 'read_post', $draft ), 'the exporter cannot read the parent draft' );
            $export->run( $root );
            $archive = new ZipArchive();
            if ( true !== $archive->open( $export->export_path . '/export-article-manual.zip' ) ) {
                throw new RuntimeException( 'Export archive is missing.' );
            }
            try {
                docspress_same( '<html>' . $content . '</html>', $archive->getFromName( '1.published-export-article.html' ), 'the archive contains the published article body' );
                docspress_same( 2, $archive->numFiles, 'only the published manual and article are archived' );
            } finally {
                $archive->close();
            }
        } finally {
            remove_filter( 'pre_http_request', $http, 10 );
            $export->rimraf_dir( $export->export_path );
            foreach ( array( $article, $draft, $root ) as $post ) {
                wp_delete_post( $post, true );
            }
            wp_set_current_user( 0 );
        }
    }
);
