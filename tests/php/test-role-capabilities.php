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
    add_action( 'pre_get_posts', $start );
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
        remove_action( 'pre_get_posts', $start );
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

function docspress_capture_export( $root, $during = null ) {
    $export = new class( $during ) extends DocsPress_Export {
        public string $bytes = '';
        public string $filename = '';
        public array $directories = array();
        private $during;

        public function __construct( $during ) {
            parent::__construct();
            $this->during = $during;
        }

        protected function emit_sse_message( $message, $action = 'message' ) {
            if ( 'message' === $action && ! $this->directories ) {
                $this->directories = glob( sys_get_temp_dir() . '/docspress-*-export', GLOB_ONLYDIR );
                if ( $this->during ) {
                    ( $this->during )();
                }
            } elseif ( 'archive' === $action ) {
                $this->bytes .= base64_decode( $message, true );
            } elseif ( 'complete' === $action ) {
                $this->filename = $message;
            } elseif ( 'error' === $action ) {
                throw new RuntimeException( 'Export failed while building or streaming the archive.' );
            }
        }
    };
    $export->run( $root );
    $file = tempnam( sys_get_temp_dir(), 'archive-fixture-' );
    file_put_contents( $file, $export->bytes );
    $archive = new ZipArchive();
    try {
        if ( true !== $archive->open( $file ) ) {
            throw new RuntimeException( 'The streamed ZIP is missing or invalid.' );
        }
        try {
            $pages = array();
            for ( $i = 0; $i < $archive->numFiles; ++$i ) {
                $name = $archive->getNameIndex( $i );
                if ( str_ends_with( $name, '.html' ) ) {
                    $pages[ $name ] = $archive->getFromIndex( $i );
                }
            }
            return array( $pages, $export->filename, $export->directories );
        } finally {
            $archive->close();
        }
    } finally {
        unlink( $file );
    }
}

docspress_test(
    'HTML export renders front-end emoji styles on every page without deprecations',
    static function () {
        require_once ABSPATH . 'wp-admin/includes/screen.php';
        require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';

        $previous_screen = $GLOBALS['current_screen'] ?? null;
        $admin_screen = WP_Screen::get( 'admin-ajax' );
        $server = $_SERVER;
        $deprecated = array();
        $warnings = array();
        $record = static function ( $name ) use ( &$deprecated ) {
            $deprecated[] = $name;
        };
        $theme_styles = static fn () => wp_add_inline_style( 'wp-emoji-styles', 'img.emoji { height: 1.4em !important; }' );
        $root = docspress_doc( 'Emoji export manual' );
        $child = docspress_doc( 'Emoji export article', $root );
        wp_set_current_user( 1 );
        $GLOBALS['current_screen'] = $admin_screen;
        $_SERVER['SERVER_NAME'] = wp_parse_url( home_url(), PHP_URL_HOST );
        add_action( 'deprecated_function_run', $record );
        add_action( 'wp_enqueue_scripts', $theme_styles );
        set_error_handler(
            static function ( $severity, $message ) use ( &$warnings ) {
                if ( error_reporting() & $severity ) {
                    $warnings[] = $message;
                }
                return false;
            },
            E_WARNING | E_NOTICE | E_USER_WARNING | E_USER_NOTICE
        );
        try {
            list( $pages ) = docspress_capture_export( $root );
            ksort( $pages );

            docspress_same( array(), $deprecated, 'no deprecated functions run during export' );
            docspress_same( array(), $warnings, 'export emits no PHP warnings or notices' );
            docspress_same( array( '1.emoji-export-article.html', 'index.html' ), array_keys( $pages ), 'the ZIP contains the manual and article' );
            foreach ( $pages as $page ) {
                docspress_assert( preg_match( '/<style id=[\'\"]wp-emoji-styles-inline-css[\'\"]/', $page ), 'every page retains the front-end emoji styles' );
                docspress_assert( str_contains( $page, 'img.emoji { height: 1.4em !important; }' ), 'every page retains the theme emoji override' );
            }
            docspress_same( $admin_screen, get_current_screen(), 'export restores the admin screen' );
        } finally {
            restore_error_handler();
            remove_action( 'deprecated_function_run', $record );
            remove_action( 'wp_enqueue_scripts', $theme_styles );
            $GLOBALS['current_screen'] = $previous_screen;
            $_SERVER = $server;
            wp_delete_post( $child, true );
            wp_delete_post( $root, true );
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export includes the permitted draft body and isolates overlapping exports',
    function () {
        wp_set_current_user( docspress_user( 'docs-categories' ) );
        $draft = docspress_doc( 'Slugless export draft', 0, 0, 'draft' );
        wp_update_post( array( 'ID' => $draft, 'post_content' => 'Readable draft export body.' ) );
        $inner = null;
        $http = static function () {
            throw new RuntimeException( 'HTML export must render inside WordPress.' );
        };
        add_filter( 'pre_http_request', $http );
        try {
            docspress_same( '', get_post_field( 'post_name', $draft ), 'the draft has no slug' );
            list( $outer_pages, $filename, $outer_dirs ) = docspress_capture_export(
                $draft,
                static function () use ( $draft, &$inner ) {
                    $inner = docspress_capture_export( $draft );
                }
            );
            docspress_same( $draft . '.zip', $filename, 'the draft download has a filename' );
            docspress_assert( str_contains( $outer_pages['index.html'], 'Readable draft export body.' ), 'the outer ZIP contains the draft body' );
            docspress_assert( str_contains( $inner[0]['index.html'], 'Readable draft export body.' ), 'the concurrent ZIP contains the draft body' );
            docspress_same( 1, count( $outer_dirs ), 'one temporary directory exists before the second run' );
            docspress_same( 1, count( array_diff( $inner[2], $outer_dirs ) ), 'the second run uses its own directory' );
            docspress_same( array(), glob( sys_get_temp_dir() . '/docspress-*-export', GLOB_ONLYDIR ), 'the temporary directories are removed' );
            docspress_same( false, is_dir( wp_upload_dir()['basedir'] . '/docspress-export' ), 'downloads do not leave drafts in public uploads' );
        } finally {
            remove_filter( 'pre_http_request', $http );
            wp_delete_post( $draft, true );
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export omits unreadable drafts and renders each published article by ID',
    function () {
        wp_set_current_user( docspress_user( 'administrator' ) );
        $root = docspress_doc( 'Export article manual' );
        $draft = docspress_doc( 'Slugless parent', $root, 0, 'draft' );
        $article = docspress_doc( 'Published export article', $draft );
        $same_slug = docspress_doc( 'Published export article', $root, 10 );
        wp_update_post( array( 'ID' => $draft, 'post_content' => 'Keep this draft out of the ZIP.' ) );
        wp_update_post( array( 'ID' => $article, 'post_content' => 'Body of the nested published article.' ) );
        wp_update_post( array( 'ID' => $same_slug, 'post_content' => 'Body of the other published article.' ) );
        wp_set_current_user( docspress_user( 'docs-categories' ) );
        try {
            docspress_same( '', get_post_field( 'post_name', $draft ), 'the parent has no slug' );
            docspress_same( false, current_user_can( 'read_post', $draft ), 'the exporter cannot read the parent draft' );
            docspress_same( get_post_field( 'post_name', $article ), get_post_field( 'post_name', $same_slug ), 'the two articles have the same slug' );
            list( $pages ) = docspress_capture_export( $root );
            ksort( $pages );
            docspress_same( array( '1.published-export-article.html', '2.published-export-article.html', 'index.html' ), array_keys( $pages ), 'only the published manual and articles are archived' );
            docspress_assert( str_contains( $pages['1.published-export-article.html'], 'Body of the nested published article.' ), 'the archive contains the nested article body' );
            docspress_assert( str_contains( $pages['2.published-export-article.html'], 'Body of the other published article.' ), 'the archive contains the other article body' );
            docspress_assert( ! str_contains( implode( '', $pages ), 'Keep this draft out of the ZIP.' ), 'the unauthorized draft body never appears in the archive' );
            foreach ( $pages as $page ) {
                docspress_assert( str_contains( $page, 'docspress/reader-js-module' ), 'every block-theme page gets the reader module' );
            }
        } finally {
            foreach ( array( $same_slug, $article, $draft, $root ) as $post ) {
                wp_delete_post( $post, true );
            }
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export includes collections and articles in single documentation mode',
    function () {
        global $wpdb;

        wp_set_current_user( 1 );
        $root = docspress_doc( 'Single export manual' );
        $collection = docspress_doc( 'Single export collection', $root );
        $article = docspress_doc( 'Single export article', $collection );
        $nested = docspress_doc( 'Unpromoted export collection', $root, 10 );
        $other = docspress_doc( 'Unrelated export manual' );
        wp_update_post( array( 'ID' => $article, 'post_content' => 'The article stays in the archive when its collection is flat.' ) );
        try {
            docspress_single_setting( $root );
            docspress_same( 0, (int) get_post_field( 'post_parent', $collection ), 'single documentation flattens the collection' );
            wp_update_post( array( 'ID' => $root, 'post_status' => 'private' ) );
            $wpdb->update( $wpdb->posts, array( 'post_parent' => $root ), array( 'ID' => $nested ) );
            clean_post_cache( $nested );
            list( $pages ) = docspress_capture_export( $root );
            ksort( $pages );
            docspress_same( array( '1.1.single-export-article.html', '1.single-export-collection.html', '2.unpromoted-export-collection.html', 'index.html' ), array_keys( $pages ), 'the ZIP contains only the selected manual, collection and article' );
            docspress_assert( str_contains( $pages['1.1.single-export-article.html'] ?? '', 'The article stays in the archive when its collection is flat.' ), 'the article body is in the ZIP' );
        } finally {
            docspress_single_setting( 0 );
            foreach ( array( $article, $collection, $nested, $root, $other ) as $post ) {
                wp_delete_post( $post, true );
            }
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export includes shared articles where the documentation shows them',
    function () {
        wp_set_current_user( 1 );
        $root = docspress_doc( 'Sharing manual' );
        $collection = docspress_doc( 'Sharing collection', $root, 0 );
        $second = docspress_doc( 'Second sharing collection', $root, 1 );
        $own = docspress_doc( 'Own article', $collection, 0 );
        $last = docspress_doc( 'Last article', $collection, 2 );
        $other = docspress_doc( 'Lending manual' );
        $other_collection = docspress_doc( 'Lending collection', $other );
        $lent = docspress_doc( 'Lent article', $other_collection );
        $library = docspress_doc( 'Library article' );
        $private = docspress_doc( 'Private shared article', $other_collection, 0, 'private' );
        $unshared = docspress_doc( 'No longer shared article', $other_collection );
        $draft = docspress_doc( 'Shared draft', $other_collection, 0, 'draft' );
        wp_update_post( array( 'ID' => $draft, 'post_name' => 'shared-draft' ) );
        foreach ( array( $own, $lent, $library, $private, $draft ) as $id ) {
            update_post_meta( $id, 'docspress_shared', '1' );
        }
        DocsPress_Collection_Items::forget_shared_roots();
        wp_update_post( array( 'ID' => $lent, 'post_content' => 'Body of the lent article.' ) );
        $items = array();
        foreach ( array( array( $lent, $collection, 1 ), array( $library, $collection, 3 ), array( $private, $collection, 4 ), array( $unshared, $collection, 5 ), array( $draft, $collection, 6 ), array( $lent, $second, 0 ), array( $own, $second, 1 ) ) as list( $article, $parent, $order ) ) {
            $items[] = wp_insert_post(
                array(
                    'post_type'   => 'docspress_item',
                    'post_status' => 'publish',
                    'post_parent' => $parent,
                    'menu_order'  => $order,
                    'meta_input'  => array( 'docspress_item_kind' => 'shared', 'docspress_article' => $article ),
                )
            );
        }
        $files = array( '1.1.own-article.html', '1.2.lent-article.html', '1.3.last-article.html', '1.4.library-article.html', '1.5.shared-draft.html', '1.sharing-collection.html', '2.second-sharing-collection.html', 'index.html' );
        try {
            foreach ( array( 0, $root ) as $single ) {
                docspress_single_setting( $single );
                list( $pages ) = docspress_capture_export( $root );
                ksort( $pages );
                docspress_same( $files, array_keys( $pages ), "the ZIP has each shared article once, in sidebar order (single: $single)" );
                $lent_page = $pages['1.2.lent-article.html'] ?? '';
                docspress_assert( str_contains( $lent_page, 'Body of the lent article.' ), 'the page has the shared article body' );
                foreach ( array( $pages['index.html'], $lent_page ) as $page ) {
                    docspress_assert( str_contains( $page, '"1.2.lent-article.html"' ) && str_contains( $page, '"1.4.library-article.html"' ), 'the sidebar opens the shared articles inside the ZIP' );
                    docspress_assert( ! str_contains( $page, 'docs_documentation=' ), 'no shared article link leads back to the site' );
                }
                foreach ( array( $lent_page, $pages['1.5.shared-draft.html'] ?? '' ) as $page ) {
                    docspress_assert( str_contains( $page, '"1.3.last-article.html"' ), 'the shared article keeps the sidebar of the exported documentation' );
                    docspress_assert( ! str_contains( $page, 'Lending collection' ), 'the shared article does not show the documentation it comes from' );
                }
            }
        } finally {
            docspress_single_setting( 0 );
            foreach ( array( ...$items, $draft, $unshared, $private, $library, $lent, $other_collection, $other, $last, $own, $second, $collection, $root ) as $post ) {
                wp_delete_post( $post, true );
            }
            DocsPress_Collection_Items::forget_shared_roots();
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export keeps shared articles inside unpublished collections out of other exports',
    function () {
        wp_set_current_user( docspress_user( 'docs-categories' ) );
        $root = docspress_doc( 'Half published manual' );
        $open = docspress_doc( 'Open collection', $root, 1 );
        wp_set_current_user( 1 );
        $hidden = docspress_doc( 'Hidden collection', $root, 0, 'draft' );
        wp_update_post( array( 'ID' => $hidden, 'post_name' => 'hidden-collection' ) );
        $other = docspress_doc( 'Lending manual' );
        $other_collection = docspress_doc( 'Lending collection', $other );
        $items = array();
        $lent = array();
        foreach ( array( 'Only hidden' => array( $hidden ), 'Hidden and open' => array( $hidden, $open ), 'Outside collections' => array( $root ) ) as $title => $collections ) {
            $lent[] = docspress_doc( $title, $other_collection );
            update_post_meta( end( $lent ), 'docspress_shared', '1' );
            foreach ( $collections as $collection ) {
                $items[] = wp_insert_post( array( 'post_type' => 'docspress_item', 'post_status' => 'publish', 'post_parent' => $collection, 'meta_input' => array( 'docspress_item_kind' => 'shared', 'docspress_article' => end( $lent ) ) ) );
            }
        }
        try {
            wp_set_current_user( docspress_user( 'docs-categories' ) );
            list( $pages ) = docspress_capture_export( $root );
            ksort( $pages );
            docspress_same( array( '1.1.hidden-and-open.html', '1.open-collection.html', 'index.html' ), array_keys( $pages ), 'an exporter who cannot read a collection does not get what it shows' );

            wp_set_current_user( 1 );
            foreach ( array( 'publish', 'draft' ) as $status ) {
                wp_update_post( array( 'ID' => $root, 'post_status' => $status ) );
                list( $pages ) = docspress_capture_export( $root );
                docspress_assert( isset( $pages['1.1.only-hidden.html'] ), "an administrator gets the article of a draft collection ($status)" );
                docspress_assert( ! str_contains( $pages['1.1.only-hidden.html'] ?? '', 'Lending collection' ), "its page does not show the documentation it comes from ($status)" );
                docspress_assert( ! preg_grep( '/outside-collections/', array_keys( $pages ) ), "a placement the sidebar skips is not exported ($status)" );
            }

            wp_update_post( array( 'ID' => $root, 'post_status' => 'publish' ) );
            wp_update_post( array( 'ID' => $hidden, 'post_status' => 'publish', 'post_password' => 'locked' ) );
            docspress_single_setting( $root );
            list( $pages ) = docspress_capture_export( $root );
            docspress_assert( ! preg_grep( '/only-hidden/', array_keys( $pages ) ), 'a locked collection keeps its shared articles out, like its own' );
        } finally {
            docspress_single_setting( 0 );
            foreach ( array( ...$items, ...$lent, $other_collection, $other, $hidden, $open, $root ) as $post ) {
                wp_delete_post( $post, true );
            }
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export keeps the classic theme wrapper and module on every page',
    function () {
        $previous_theme = get_stylesheet();
        $theme = get_theme_root() . '/docspress-export-fixture';
        wp_mkdir_p( $theme );
        file_put_contents( $theme . '/style.css', "/*\nTheme Name: DocsPress Export Fixture\n*/" );
        file_put_contents( $theme . '/index.php', '<?php get_header(); the_content(); get_footer();' );
        file_put_contents( $theme . '/header.php', '<?php const DOCSPRESS_EXPORT_FIXTURE_HEADER = \'Classic fixture header\'; ?><!DOCTYPE html><html><head><?php wp_head(); ?></head><body <?php body_class( "fixture-class" ); ?>><?php wp_body_open(); ?><header><?php echo DOCSPRESS_EXPORT_FIXTURE_HEADER; ?></header>' );
        file_put_contents( $theme . '/footer.php', '<footer>Classic fixture footer</footer><?php wp_footer(); ?></body></html>' );
        switch_theme( 'docspress-export-fixture' );
        wp_set_current_user( 1 );
        $root = docspress_doc( 'Classic export manual' );
        $child = docspress_doc( 'Classic export page', $root );
        $enqueue = static fn () => wp_enqueue_script_module( 'export-fixture-module', home_url( '/export-fixture-module.js' ) );
        $head = static function () {
            echo '<meta name="export-fixture-page" content="' . esc_attr( get_the_title() ) . '">';
        };
        $body_open = static function () {
            echo '<p>Body opening for ' . esc_html( get_the_title() ) . '</p>';
        };
        add_action( 'wp_enqueue_scripts', $enqueue );
        add_action( 'wp_head', $head );
        add_action( 'wp_body_open', $body_open );
        try {
            list( $pages ) = docspress_capture_export( $root );
            docspress_same( 2, count( $pages ), 'the classic theme exports both pages' );
            foreach ( $pages as $page ) {
                docspress_assert( str_contains( $page, 'Classic fixture header' ), 'every page retains the classic header' );
                docspress_assert( str_contains( $page, 'Classic fixture footer' ), 'every page retains the classic footer' );
                docspress_assert( str_contains( $page, 'export-fixture-module-js-module' ), 'every page includes the enqueued module' );
            }
            docspress_assert( str_contains( $pages['index.html'], 'content="Classic export manual"' ), 'the first page runs its own head hooks' );
            docspress_assert( str_contains( $pages['1.classic-export-page.html'], 'content="Classic export page"' ), 'the second page runs its own head hooks' );
            docspress_assert( str_contains( $pages['1.classic-export-page.html'], 'Body opening for Classic export page' ), 'the second page runs its own body opening hooks' );
            docspress_assert( preg_match( '/<body[^>]*\bpostid-' . $child . '\b/', $pages['1.classic-export-page.html'] ), 'the second page uses its own body classes' );
        } finally {
            remove_action( 'wp_enqueue_scripts', $enqueue );
            remove_action( 'wp_head', $head );
            remove_action( 'wp_body_open', $body_open );
            wp_delete_post( $child, true );
            wp_delete_post( $root, true );
            switch_theme( $previous_theme );
            ( new DocsPress_Export() )->rimraf_dir( $theme );
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export rerenders ordinary classic header parts for each document',
    function () {
        $previous_theme = get_stylesheet();
        $theme = get_theme_root() . '/docspress-export-partials';
        wp_mkdir_p( $theme );
        file_put_contents( $theme . '/style.css', "/*\nTheme Name: DocsPress Export Partials\n*/" );
        file_put_contents( $theme . '/index.php', '<?php get_header(); the_content(); get_footer();' );
        file_put_contents( $theme . '/header.php', '<!DOCTYPE html><html><head><?php wp_head(); ?></head><body><?php get_template_part( "masthead" ); ?>' );
        file_put_contents( $theme . '/masthead.php', '<header>Classic masthead for <?php the_title(); ?></header>' );
        file_put_contents( $theme . '/footer.php', '<?php wp_footer(); ?></body></html>' );
        switch_theme( 'docspress-export-partials' );
        wp_set_current_user( 1 );
        $root = docspress_doc( 'Classic partial manual' );
        $child = docspress_doc( 'Classic partial page', $root );
        try {
            list( $pages ) = docspress_capture_export( $root );
            docspress_assert( str_contains( $pages['index.html'], 'Classic masthead for Classic partial manual' ), 'the first header follows the current page' );
            docspress_assert( str_contains( $pages['1.classic-partial-page.html'], 'Classic masthead for Classic partial page' ), 'the next header still renders the current page' );
        } finally {
            wp_delete_post( $child, true );
            wp_delete_post( $root, true );
            switch_theme( $previous_theme );
            ( new DocsPress_Export() )->rimraf_dir( $theme );
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export omits private navigation and published bodies below locked collections',
    function () {
        wp_set_current_user( 1 );
        $root = docspress_doc( 'Export visibility manual' );
        $collection = docspress_doc( 'Export visibility collection', $root );
        $hidden = docspress_doc( 'Private navigation fixture', $collection, 0, 'private' );
        $article = docspress_doc( 'Protected published fixture', $collection );
        wp_update_post( array( 'ID' => $article, 'post_content' => 'Body below the locked collection.' ) );
        try {
            list( $pages ) = docspress_capture_export( $root );
            docspress_assert( ! str_contains( implode( '', $pages ), 'Private navigation fixture' ), 'the archive does not reveal a private article through its menus' );
            docspress_single_setting( $root );
            wp_update_post( array( 'ID' => $collection, 'post_status' => 'draft' ) );
            list( $pages ) = docspress_capture_export( $collection );
            docspress_assert( str_contains( implode( '', $pages ), 'Body below the locked collection.' ), 'an authorized draft collection keeps its published article' );
            wp_update_post( array( 'ID' => $collection, 'post_status' => 'publish' ) );
            wp_update_post( array( 'ID' => $collection, 'post_password' => 'fixture-password' ) );
            docspress_same( $root, DocsPress_Single_Documentation::id(), 'the fixture enabled single documentation mode' );
            docspress_same( 'fixture-password', get_post_field( 'post_password', $collection ), 'the fixture collection uses a password' );
            list( $pages ) = docspress_capture_export( $collection );
            docspress_assert( ! str_contains( implode( '', $pages ), 'Body below the locked collection.' ), 'the archive omits bodies protected by their parent collection' );
        } finally {
            docspress_single_setting( 0 );
            foreach ( array( $article, $hidden, $collection, $root ) as $post ) {
                wp_delete_post( $post, true );
            }
            wp_set_current_user( 0 );
        }
    }
);

docspress_test(
    'HTML export hides feedback in default styles for current and classic templates',
    function () {
        wp_set_current_user( 1 );
        $root = docspress_doc( 'Export feedback manual' );
        $collection = docspress_doc( 'Export feedback collection', $root );
        $article = docspress_doc( 'Export feedback article', $collection );
        $previous = get_option( 'docspress_v3_export', null );
        $legacy = '.docspress-single-feedback,
.docspress-search-form,
.docspress-search-form-result {
    display: none;
}
body {
    background-color: #fff;
}';
        try {
            list( $pages ) = docspress_capture_export( $root );
            $page = $pages['1.1.export-feedback-article.html'];
            docspress_assert( str_contains( $page, 'class="docspress-feedback"' ), 'the exported template renders the feedback section' );
            preg_match( '/<style type="text\/css">([^<]*\.docspress-single-feedback[^<]*)<\/style>/', $page, $styles );
            foreach ( array( '.docspress-single-feedback', '.docspress-feedback' ) as $selector ) {
                $rule = '/' . preg_quote( $selector, '/' ) . '(?=\s*[,\x7b])[^{}]*\{\s*display:\s*none;/';
                docspress_assert( preg_match( $rule, $styles[1] ?? '' ), "$selector is hidden by the exported defaults" );
            }
            update_option( 'docspress_v3_export', array( 'custom_css' => str_replace( "\n", "\r\n", $legacy ) ) );
            list( $pages ) = docspress_capture_export( $root );
            docspress_assert( str_contains( $pages['1.1.export-feedback-article.html'], ".docspress-feedback,\n.docspress-single-feedback," ), 'a saved copy of the legacy default also hides current feedback' );
            docspress_same( str_replace( "\n", "\r\n", $legacy ), get_option( 'docspress_v3_export' )['custom_css'], 'export never writes the CSS setting' );

            update_option( 'docspress_v3_export', array( 'custom_css' => '.custom-export { color: blue; }' ) );
            list( $pages ) = docspress_capture_export( $root );
            docspress_assert( str_contains( $pages['1.1.export-feedback-article.html'], '<style type="text/css">.custom-export { color: blue; }</style>' ), 'custom CSS still controls the export' );
        } finally {
            if ( null === $previous ) {
                delete_option( 'docspress_v3_export' );
            } else {
                update_option( 'docspress_v3_export', $previous );
            }
            wp_delete_post( $article, true );
            wp_delete_post( $collection, true );
            wp_delete_post( $root, true );
            wp_set_current_user( 0 );
        }
    }
);
