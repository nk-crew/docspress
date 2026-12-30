<?php
/**
 * Admin access for built-in roles and roles with individual capabilities.
 *
 * @package docspress
 */

// phpcs:disable

class RoleCapabilitiesTest extends DocsPress_TestCase {
	const SPECIALISTS = array(
		'feedback-only'     => array( 'edit_others_docs' => true ),
		'categories-only'   => array( 'manage_categories' => true ),
		'docs-categories'   => array( 'edit_docs' => true, 'manage_categories' => true ),
		'settings-only'     => array( 'manage_options' => true ),
		'templates-only'    => array( 'edit_theme_options' => true ),
	);

	public static function set_up_before_class() {
		parent::set_up_before_class();
		foreach ( self::SPECIALISTS as $role => $caps ) {
			add_role( $role, $role, $caps );
		}
	}

	public static function tear_down_after_class() {
		array_map( 'remove_role', array_keys( self::SPECIALISTS ) );
		parent::tear_down_after_class();
	}

	public function test_activation_grants_the_docs_capabilities_before_the_next_page_loads() {
		foreach ( array( 'edit_docs', 'edit_others_docs' ) as $cap ) {
			wp_roles()->remove_cap( 'administrator', $cap );
		}
		delete_option( 'docspress_v3_updated_caps' );

		docspress()->activation_hook();

		$next_request = new WP_Roles();
		$this->assertTrue( $next_request->get_role( 'administrator' )->has_cap( 'edit_docs' ) );
		$this->assertTrue( $next_request->get_role( 'administrator' )->has_cap( 'edit_others_docs' ) );
	}

	public function test_an_update_keeps_the_rights_the_owner_took_from_a_role() {
		$has  = static fn ( $role ) => ( new WP_Roles() )->get_role( $role )->has_cap( 'edit_docs' );
		$user = self::user( 'administrator' );
		update_option( 'docspress_v3_updated_caps', 'Plugin: 3.0.3 WP: 7.1 Caps: 2' );
		foreach ( array( 'administrator', 'editor', 'docspress_manager' ) as $role ) {
			get_role( $role )->remove_cap( 'edit_docs' );
		}
		clean_user_cache( $user );
		wp_set_current_user( $user );

		try {
			docspress()->add_role_caps();
			$this->assertSame( array( true, false, false ), array_map( $has, array( 'administrator', 'editor', 'docspress_manager' ) ), 'an administrator always manages the docs' );
			$this->assertTrue( current_user_can( 'edit_docs' ), 'the menu is there on the same page load' );

			docspress()->activation_hook();
			$this->assertSame( array( true, true, true ), array_map( $has, array( 'administrator', 'editor', 'docspress_manager' ) ), 'activation gives every role its rights' );

			get_role( 'editor' )->remove_cap( 'edit_docs' );
			update_option( 'docspress_v3_updated_caps', 'Plugin: 2.6.0 WP: 7.1' );
			docspress()->add_role_caps();
			$this->assertTrue( $has( 'editor' ), 'a new list of rights reaches every role' );
		} finally {
			docspress()->activation_hook();
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Docs, feedback, settings, classic categories, REST term creation, Site Editor.
	 */
	public static function role_access() {
		return array(
			'administrator'   => array( 'administrator', true,  true,  true,  true,  true,  true ),
			'editor'          => array( 'editor', true,  true,  false, true,  true,  false ),
			'author'          => array( 'author', false, false, false, false, true,  false ),
			'feedback-only'   => array( 'feedback-only', false, true,  false, false, false, false ),
			'categories-only' => array( 'categories-only', false, false, false, true,  false, false ),
			'docs-categories'  => array( 'docs-categories', true,  false, false, true,  false, false ),
			'settings-only'    => array( 'settings-only', false, false, true,  false, false, false ),
			'templates-only'    => array( 'templates-only', false, false, false, false, false, false ),
		);
	}

	/**
	 * @dataProvider role_access
	 */
	public function test_a_role_keeps_access_to_the_same_admin_screens_and_export_credentials( $role, $docs, $feedback, $settings, $categories, $rest_create, $templates ) {
		$user = self::user( $role );
		$classic_categories = 'edit-tags.php?taxonomy=docs_category&post_type=docs';
		list( $opens_app, $links ) = self::admin_menu_for( $user );
		$this->assertSame( $docs || $feedback || $settings || $categories, $opens_app, 'DocsPress navigation is reachable' );
		$config = self::role_manager_config( $user );
		$screens = array_column( $config['screens'], null, 'slug' );
		$this->assertSame( $docs, $screens['docs']['allowed'], 'docs view' );
		$this->assertSame( $docs, $screens['shared']['allowed'], 'shared articles view' );
		$this->assertSame( $feedback, $screens['feedback']['allowed'], 'feedback view' );
		$this->assertSame( $settings, $screens['settings']['allowed'], 'settings view' );
		$this->assertSame( $templates && ( wp_is_block_theme() || current_theme_supports( 'block-template-parts' ) ), $screens['templates']['allowed'], 'Site Editor link' );
		$this->assertSame( $docs, ! empty( $config['exportNonce'] ), 'HTML export nonce' );
		$this->assertSame( $docs, ! empty( $config['exportUrl'] ), 'HTML export endpoint in the app' );
		$in_app = $categories && $rest_create;
		$classic = $categories && ! $rest_create;
		$category_screen = $screens['categories'];
		$this->assertSame( $in_app, $category_screen['allowed'] && ! $category_screen['href'], 'in-app category writes' );
		$this->assertSame( $classic, in_array( $classic_categories, $links, true ), 'classic categories menu' );
		$this->assertSame( $classic ? $classic_categories : '', $category_screen['allowed'] ? $category_screen['href'] : '', 'classic categories link in app' );
		$this->assertSame( $in_app, null !== self::category_redirect( $user, 'Guides' ), 'classic categories GET redirect' );
	}

	/**
	 * @dataProvider role_access
	 */
	public function test_a_role_keeps_access_to_manager_feedback_settings_and_category_rest_actions( $role, $docs, $feedback, $settings, $categories, $rest_create ) {
		wp_set_current_user( self::user( $role ) );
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
			$this->assertSame( $categories, current_user_can( $taxonomy->cap->manage_terms ), 'classic categories list' );
			$this->assertSame( $categories, current_user_can( $taxonomy->cap->edit_terms ), 'classic category creation' );
			$this->assertSame( $categories, current_user_can( 'edit_term', $term ), 'classic category edit' );
			$this->assertSame( $categories, current_user_can( 'delete_term', $term ), 'classic category delete' );
			foreach ( $routes as list( $method, $path, $params, $allowed ) ) {
				$request = new WP_REST_Request( $method, "/$path" );
				if ( 'GET' === $method ) {
					$request->set_query_params( $params );
				} else {
					$request->set_body_params( $params );
				}
				$this->assertSame( $allowed ? 204 : 403, rest_do_request( $request )->get_status(), "$method $path reaches its callback only for the allowed roles" );
			}
		} finally {
			remove_filter( 'rest_dispatch_request', $accept );
			wp_delete_term( $term, 'docs_category' );
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Export an own draft, export another author's draft, see a published descendant.
	 */
	public static function export_access() {
		return array(
			'administrator'   => array( 'administrator', 'started', 'started', true ),
			'editor'          => array( 'editor', 'started', 'started', true ),
			'author'          => array( 'author', 'denied',  'denied',  false ),
			'feedback-only'   => array( 'feedback-only', 'denied',  'denied',  false ),
			'categories-only' => array( 'categories-only', 'denied',  'denied',  false ),
			'docs-categories'  => array( 'docs-categories', 'started', 'denied',  true ),
			'settings-only'   => array( 'settings-only', 'denied',  'denied',  false ),
		);
	}

	/**
	 * @dataProvider export_access
	 */
	public function test_a_role_retains_its_html_export_access_from_before_pr_132( $role, $own_access, $other_access, $published_access ) {
		$user = self::user( $role );
		wp_set_current_user( $user );
		$own = self::doc( 'Own export draft', 0, 0, 'draft' );
		wp_set_current_user( self::user( 'docspress_manager' ) );
		$other = self::doc( 'Another author’s export draft', $own, 0, 'draft' );
		$published = self::doc( 'Published article', $other );
		try {
			$own_result = self::export_request( $user, $own );
			$this->assertSame( $own_access, $own_result, 'export an own draft' );
			$this->assertSame( $other_access, self::export_request( $user, $other ), 'export another author’s draft' );
			$this->assertSame( $other_access, self::export_request( $user, $published ), 'export another author’s published article' );
			wp_set_current_user( $user );
			$includes_published = false;
			if ( 'started' === $own_result ) {
				$tree = ( new DocsPress_Export() )->build_tree( array_map( 'get_post', array( $other, $published ) ), $own );
				$includes_published = in_array( $published, array_column( $tree, 'id' ), true );
			}
			$this->assertSame( $published_access, $includes_published, 'export the published descendant from an own root' );
		} finally {
			wp_delete_post( $published, true );
			wp_delete_post( $other, true );
			wp_delete_post( $own, true );
			wp_set_current_user( 0 );
		}
	}

	public function test_exporting_a_private_doc_of_someone_else_takes_the_right_to_read_it() {
		$private = self::doc( 'Private export', 0, 0, 'private' );
		$editor  = self::user( 'editor' );
		$user    = new WP_User( $editor );
		$this->assertSame( 'started', self::export_request( $editor, $private ) );

		$user->add_cap( 'read_private_docs', false );
		try {
			$this->assertTrue( user_can( $editor, 'edit_post', $private ) );
			$this->assertSame( 'denied', self::export_request( $editor, $private ) );
		} finally {
			$user->remove_cap( 'read_private_docs' );
			wp_delete_post( $private, true );
		}
	}

	private static function role_manager_config( $user ) {
		wp_set_current_user( $user );
		try {
			$scripts = wp_scripts();
			$scripts->remove( 'docspress-manager' );
			$admin = ( new ReflectionClass( DocsPress_Admin::class ) )->newInstanceWithoutConstructor();
			$admin->admin_scripts( 'toplevel_page_docspress' );
			$data = $scripts->get_data( 'docspress-manager', 'data' );
			return json_decode( substr( $data, strlen( 'var docspressManager = ' ), -1 ), true, 512, JSON_THROW_ON_ERROR );
		} finally {
			wp_set_current_user( 0 );
		}
	}

	private static function export_request( $user, $post ) {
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

	public function test_a_docs_editor_without_edit_posts_can_still_create_categories_from_the_classic_screen() {
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		wp_set_current_user( self::user( 'docs-categories' ) );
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
			$this->assertSame( 403, rest_do_request( $rest )->get_status(), 'REST rejects term creation' );
			try {
				wp_ajax_add_tag();
			} catch ( RuntimeException $e ) {
				$this->assertSame( 'term created', $e->getMessage(), 'classic AJAX creates the term' );
			}
			$this->assertTrue( get_term_by( 'slug', $slug, 'docs_category' ) instanceof WP_Term, 'the classic term was stored' );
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

	public function test_html_export_promotes_descendants_of_unreadable_drafts_and_keeps_contiguous_filenames() {
		$owner = self::user( 'administrator' );
		$limited = self::user( 'docs-categories' );
		wp_set_current_user( $limited );
		$root = self::doc( 'Export root', 0, 0, 'draft' );
		$collection = self::doc( 'Collection', $root, 0 );
		$following = self::doc( 'Following article', $collection, 1 );
		wp_set_current_user( $owner );
		$other = self::doc( 'Hidden draft', $collection, 0, 'draft' );
		$nested = self::doc( 'Nested hidden draft', $other, 0, 'draft' );
		$published = self::doc( 'Published child', $nested, 0 );
		wp_set_current_user( $limited );
		$own = self::doc( 'Own draft child', $nested, 1, 'draft' );
		wp_update_post( array( 'ID' => $own, 'post_name' => 'own-draft-child' ) );
		$children = array_map( 'get_post', array( $collection, $other, $nested, $published, $own, $following ) );
		try {
			$export = new DocsPress_Export();
			wp_set_current_user( $owner );
			$this->assertSame( array( $collection, $other, $nested, $published, $own, $following ), array_column( $export->build_tree( $children, $root ), 'id' ), 'administrator includes every readable child in depth-first order' );
			wp_set_current_user( $limited );
			$this->assertSame(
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

	private static function capture_export( $root, $during = null ) {
		$export = new class( $during ) extends DocsPress_Export {
			public string $bytes = '';
			public string $filename = '';
			public array $directories = array();
			public int $skipped = 0;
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
				} elseif ( 'skipped' === $action ) {
					$this->skipped = $message;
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
				$files = array();
				for ( $i = 0; $i < $archive->numFiles; ++$i ) {
					$name    = $archive->getNameIndex( $i );
					$files[] = $name;
					if ( str_ends_with( $name, '.html' ) ) {
						$pages[ $name ] = $archive->getFromIndex( $i );
					}
				}
				return array( $pages, $export->filename, $export->directories, $files, $export->skipped );
			} finally {
				$archive->close();
			}
		} finally {
			unlink( $file );
		}
	}

	public function test_html_export_lists_the_posts_a_visitor_sees() {
		wp_set_current_user( 1 );
		$titles = array();
		foreach ( array( 'publish', 'draft', 'pending', 'private', 'future' ) as $status ) {
			$titles[ $status ] = "Listed as $status";
			wp_insert_post( array( 'post_title' => $titles[ $status ], 'post_status' => $status, 'post_date' => 'future' === $status ? '2099-01-01 00:00:00' : '' ) );
		}
		$root = wp_insert_post(
			array(
				'post_type'    => 'docs',
				'post_status'  => 'publish',
				'post_title'   => 'Listing manual',
				'post_content' => '<!-- wp:query {"queryId":1,"query":{"perPage":20,"postType":"post","order":"desc","orderBy":"date","inherit":false}} --><div class="wp-block-query"><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --></div><!-- /wp:query -->',
			)
		);
		set_current_screen( 'dashboard' );
		try {
			list( $pages ) = self::capture_export( $root );
			$this->assertTrue( ( new WP_Query( array( 'post_type' => 'post' ) ) )->is_admin, 'queries after the export are admin queries again' );
		} finally {
			set_current_screen( 'front' );
		}
		$this->assertSame( array( $titles['publish'] ), array_values( array_filter( $titles, static fn( $title ) => str_contains( implode( $pages ), $title ) ) ) );
	}

	public function test_html_export_counts_the_articles_it_leaves_out() {
		wp_set_current_user( 1 );
		$root   = self::doc( 'Counted manual' );
		$col    = self::doc( 'Counted collection', $root );
		$posts  = array( self::doc( 'In', $col, 1 ), self::doc( 'Draft', $col, 2, 'draft' ) );
		$hidden = self::doc( 'Private collection', $root, 9, 'private' );
		$posts[] = self::doc( 'Published inside', $hidden );
		$posts[] = self::doc( 'Pending', $col, 3, 'pending' );
		$posts[] = wp_insert_post( array( 'post_type' => 'docs', 'post_title' => 'Scheduled', 'post_parent' => $col, 'post_status' => 'future', 'post_date' => '2099-01-01 00:00:00' ) );
		$shared  = self::doc( 'Shared private', 0, 0, 'private' );
		update_post_meta( $shared, 'docspress_shared', '1' );
		$posts[] = self::item( 'shared', $col, 5, array( 'docspress_article' => $shared ) );
		$posts[] = $shared;
		$posts[] = self::doc( 'Unplaced elsewhere', 0, 0, 'private' );
		$loose   = self::doc( 'Private article without a collection', $root, 8, 'private' );
		wp_update_post( array( 'ID' => $loose, 'post_content' => 'Text' ) );
		$posts[] = $loose;
		foreach ( array( 'Shared one', 'Shared two' ) as $title ) {
			$inside = self::doc( $title );
			update_post_meta( $inside, 'docspress_shared', '1' );
			array_push( $posts, self::item( 'shared', $hidden, 5, array( 'docspress_article' => $inside ) ), $inside );
		}
		array_push( $posts, $hidden, $col, $root );

		try {
			list( $pages, , , , $skipped ) = self::capture_export( $root );
			$this->assertCount( 4, $pages, 'the manual, its collection, the published article and the draft' );
			$this->assertSame( 7, $skipped, 'three articles of the private collection, one outside collections, and the pending, scheduled and private shared ones' );

			list( , , , , $skipped ) = self::capture_export( $posts[0] );
			$this->assertSame( 0, $skipped, 'nothing to report' );
		} finally {
			foreach ( $posts as $post ) {
				wp_delete_post( $post, true );
			}
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_renders_front_end_emoji_styles_on_every_page_without_deprecations() {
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
		$root = self::doc( 'Emoji export manual' );
		$child = self::doc( 'Emoji export article', $root );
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
			list( $pages ) = self::capture_export( $root );
			ksort( $pages );

			$this->assertSame( array(), $deprecated, 'no deprecated functions run during export' );
			$this->assertSame( array(), $warnings, 'export emits no PHP warnings or notices' );
			$this->assertSame( array( '1.emoji-export-article.html', 'index.html' ), array_keys( $pages ), 'the ZIP contains the manual and article' );
			foreach ( $pages as $page ) {
				$this->assertSame( 1, preg_match( '/<style id=[\'\"]wp-emoji-styles-inline-css[\'\"]/', $page ), 'every page retains the front-end emoji styles' );
				$this->assertTrue( str_contains( $page, 'img.emoji { height: 1.4em !important; }' ), 'every page retains the theme emoji override' );
			}
			$this->assertSame( $admin_screen, get_current_screen(), 'export restores the admin screen' );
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

	public function test_html_export_includes_the_permitted_draft_body_and_isolates_overlapping_exports() {
		wp_set_current_user( self::user( 'docs-categories' ) );
		$draft = self::doc( 'Slugless export draft', 0, 0, 'draft' );
		wp_update_post( array( 'ID' => $draft, 'post_content' => 'Readable draft export body.' ) );
		$inner = null;
		$http = static function () {
			throw new RuntimeException( 'HTML export must render inside WordPress.' );
		};
		add_filter( 'pre_http_request', $http );
		try {
			$this->assertSame( '', get_post_field( 'post_name', $draft ), 'the draft has no slug' );
			list( $outer_pages, $filename, $outer_dirs ) = self::capture_export(
				$draft,
				static function () use ( $draft, &$inner ) {
					$inner = self::capture_export( $draft );
				}
			);
			$this->assertSame( $draft . '.zip', $filename, 'the draft download has a filename' );
			$this->assertTrue( str_contains( $outer_pages['index.html'], 'Readable draft export body.' ), 'the outer ZIP contains the draft body' );
			$this->assertTrue( str_contains( $inner[0]['index.html'], 'Readable draft export body.' ), 'the concurrent ZIP contains the draft body' );
			$this->assertSame( 1, count( $outer_dirs ), 'one temporary directory exists before the second run' );
			$this->assertSame( 1, count( array_diff( $inner[2], $outer_dirs ) ), 'the second run uses its own directory' );
			$this->assertSame( array(), glob( sys_get_temp_dir() . '/docspress-*-export', GLOB_ONLYDIR ), 'the temporary directories are removed' );
			$this->assertSame( false, is_dir( wp_upload_dir()['basedir'] . '/docspress-export' ), 'downloads do not leave drafts in public uploads' );
		} finally {
			remove_filter( 'pre_http_request', $http );
			wp_delete_post( $draft, true );
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_omits_unreadable_drafts_and_renders_each_published_article_by_id() {
		wp_set_current_user( self::user( 'administrator' ) );
		$root = self::doc( 'Export article manual' );
		$draft = self::doc( 'Slugless parent', $root, 0, 'draft' );
		$article = self::doc( 'Published export article', $draft );
		$same_slug = self::doc( 'Published export article', $root, 10 );
		wp_update_post( array( 'ID' => $draft, 'post_content' => 'Keep this draft out of the ZIP.' ) );
		wp_update_post( array( 'ID' => $article, 'post_content' => 'Body of the nested published article.' ) );
		wp_update_post( array( 'ID' => $same_slug, 'post_content' => 'Body of the other published article.' ) );
		wp_set_current_user( self::user( 'docs-categories' ) );
		try {
			$this->assertSame( '', get_post_field( 'post_name', $draft ), 'the parent has no slug' );
			$this->assertSame( false, current_user_can( 'read_post', $draft ), 'the exporter cannot read the parent draft' );
			$this->assertSame( get_post_field( 'post_name', $article ), get_post_field( 'post_name', $same_slug ), 'the two articles have the same slug' );
			list( $pages ) = self::capture_export( $root );
			ksort( $pages );
			$this->assertSame( array( '1.published-export-article.html', '2.published-export-article.html', 'index.html' ), array_keys( $pages ), 'only the published manual and articles are archived' );
			$this->assertTrue( str_contains( $pages['1.published-export-article.html'], 'Body of the nested published article.' ), 'the archive contains the nested article body' );
			$this->assertTrue( str_contains( $pages['2.published-export-article.html'], 'Body of the other published article.' ), 'the archive contains the other article body' );
			$this->assertTrue( ! str_contains( implode( '', $pages ), 'Keep this draft out of the ZIP.' ), 'the unauthorized draft body never appears in the archive' );
			foreach ( $pages as $page ) {
				$this->assertTrue( str_contains( $page, 'wp-importmap' ), 'every block-theme page prints its script modules' );
				$this->assertTrue( ! str_contains( $page, 'docspress/reader-js-module' ), 'the archive has its own menu script instead of the reader' );
			}
		} finally {
			foreach ( array( $same_slug, $article, $draft, $root ) as $post ) {
				wp_delete_post( $post, true );
			}
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_brings_the_images_fonts_and_script_modules_of_a_page() {
		wp_set_current_user( 1 );
		$uploads = wp_upload_dir();
		$image   = $uploads['path'] . '/docspress-export.webp';
		file_put_contents( $image, base64_decode( 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==' ) );
		$root    = self::doc( 'Illustrated manual' );
		$stay    = array(
			'a script for the reader'     => content_url( 'docspress-export.js' ),
			'an embed code'               => 'src=&quot;' . includes_url( 'js/wp-emoji-release.min.js' ) . '&quot;',
			'a file made on request'      => $uploads['url'] . '/docspress-missing.webp',
			'an address with ..'          => content_url( 'uploads/%252e%252e/docspress-export.png' ),
		);
		wp_update_post( array( 'ID' => $root, 'post_content' => '<img src="' . $uploads['url'] . '/docspress-export.webp" alt=""><code>' . implode( ' ', $stay ) . ' </code>' ) );
		file_put_contents( WP_CONTENT_DIR . '/docspress-export.js', 'note' );
		file_put_contents( WP_CONTENT_DIR . '/docspress-export.png', 'note' );
		$font = static function () {
			echo "<style>@font-face{font-family:Fixture;src:url('" . esc_url( content_url( 'uploads/docspress-export.woff2?ver=1' ) ) . "') format('woff2');}</style>";
		};
		file_put_contents( WP_CONTENT_DIR . '/uploads/docspress-export.woff2', 'font' );
		add_action( 'wp_head', $font );
		try {
			list( $pages, , , $files ) = self::capture_export( $root );
			$page = $pages['index.html'];
			$this->assertSame( array(), preg_grep( '/\.(?:webp|woff2|js)\b/', preg_match_all( '#https?://[^\s"\'<>)]+#', str_replace( $stay, '', $page ), $urls ) ? $urls[0] : array() ), 'the page asks the site for no image, font or script' );
			foreach ( array( 'assets' . substr( $image, strlen( WP_CONTENT_DIR ) ), 'assets/uploads/docspress-export.woff2', 'assets/js/dist/script-modules/interactivity/index.min.js' ) as $file ) {
				$this->assertTrue( str_contains( $page, './' . $file ), "the page opens $file from the ZIP" );
				$this->assertContains( $file, $files, "the ZIP has $file" );
			}
			foreach ( $stay as $name => $address ) {
				$this->assertTrue( str_contains( $page, $address ), "$name keeps its address" );
			}
			$this->assertSame( array(), preg_grep( '/docspress-(?:export\.(?:js|png)|missing)/', $files ), 'and brings no file' );
		} finally {
			remove_action( 'wp_head', $font );
			unlink( $image );
			unlink( WP_CONTENT_DIR . '/docspress-export.js' );
			unlink( WP_CONTENT_DIR . '/docspress-export.png' );
			unlink( WP_CONTENT_DIR . '/uploads/docspress-export.woff2' );
			wp_delete_post( $root, true );
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_brings_the_styles_and_scripts_of_a_page() {
		wp_set_current_user( 1 );
		$dir   = WP_CONTENT_DIR . '/uploads/export-assets';
		$url   = content_url( 'uploads/export-assets' );
		$image = base64_decode( 'UklGRhoAAABXRUJQVlA4TA0AAAAvAAAAEAcQERGIiP4HAA==' );
		wp_mkdir_p( $dir . '/css/img' );
		$files = array(
			'app.js'            => 'window.fixture = 1;',
			'data.json'         => '{}',
			'css/page.css'      => "@import url('more.css'); @import url('list.txt'); .a { background: url(./img/a.webp); } .b { background: url('../b.webp'); } .c { background: url(../data.json); } .c2 { background: url('../data.json?a.webp'); } .d { background: url(" . wp_make_link_relative( $url ) . '/d.webp); }',
			'css/more.css'      => '.e { background: url(img/e.webp); }',
			'css/list.txt'      => 'note',
			'css/img/a.webp'    => $image,
			'css/img/e.webp'    => $image,
			'b.webp'            => $image,
			'd.webp'            => $image,
			'css/relative.css'  => '.f { background: url(./img/f.webp); }',
			'css/img/f.webp'    => $image,
		);
		foreach ( $files as $name => $content ) {
			file_put_contents( "$dir/$name", $content );
		}
		$head = static function () use ( $url ) {
			echo '<script src="' . esc_url( "$url/app.js?ver=1" ) . '"></script><script src="' . esc_url( "$url/data.json" ) . '"></script>'; // phpcs:ignore
			echo '<link rel="stylesheet" href="' . esc_url( "$url/css/page.css?ver=1" ) . '"><link rel="stylesheet" href="' . esc_url( "$url/data.json" ) . '">'; // phpcs:ignore
			echo '<link rel="stylesheet" href="' . esc_url( wp_make_link_relative( "$url/css/relative.css" ) ) . '">'; // phpcs:ignore
			foreach ( array( 'data.json?a.css', 'data.json?a.js', 'data.json%3Fa.css', 'css/../data.json', 'css/%2e%2e/data.json', 'css/%252e%252e/data.json' ) as $address ) {
				echo "<script src=\"$url/$address\"></script><link rel=\"stylesheet\" href=\"$url/$address\">"; // phpcs:ignore
			}
		};
		add_action( 'wp_head', $head );
		$root = self::doc( 'Styled manual' );
		try {
			list( $pages, , , $archive ) = self::capture_export( $root );
			$found = array_values( array_filter( $archive, static fn ( $name ) => str_contains( $name, 'export-assets/' ) ) );
			sort( $found );
			$this->assertSame(
				array(
					'assets/uploads/export-assets/app.js',
					'assets/uploads/export-assets/b.webp',
					'assets/uploads/export-assets/css/img/a.webp',
					'assets/uploads/export-assets/css/img/e.webp',
					'assets/uploads/export-assets/css/img/f.webp',
					'assets/uploads/export-assets/css/more.css',
					'assets/uploads/export-assets/css/page.css',
					'assets/uploads/export-assets/css/relative.css',
					'assets/uploads/export-assets/d.webp',
				),
				$found
			);
			$this->assertStringContainsString( './assets/uploads/export-assets/app.js', $pages['index.html'] );
			$this->assertStringContainsString( "$url/data.json", $pages['index.html'] );
		} finally {
			remove_action( 'wp_head', $head );
			( new DocsPress_Export() )->rimraf_dir( $dir );
			wp_delete_post( $root, true );
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_finds_the_file_of_an_address() {
		$export = new DocsPress_Export();
		$this->assertSame( $export->wp_root_dir . '/wp-content/a/b.css', $export->get_path( content_url( 'a/b.css?ver=1' ) ) );
		foreach ( array( 'a/../b.css', 'a/%2e%2e/b.css', 'a/..%5cb.css', '../../b.css' ) as $address ) {
			$this->assertFalse( $export->get_path( content_url( $address ) ), $address );
		}
		$root = preg_replace( '/^https?:/', '', $export->wp_root_url );
		foreach ( array( "$export->wp_root_url/$root-old/b.css", "$export->wp_root_url$root-old/b.css", "$export->wp_root_url-old/b.css" ) as $address ) {
			$this->assertFalse( $export->get_path( $address ), $address );
		}

		// A content URL that keeps a trailing slash still maps its assets to files.
		$slashed                = clone $export;
		$slashed->wp_site_url   = 'https://example.test:8443/manual';
		$slashed->wp_root_url   = 'https://example.test:8443/manual/';
		$this->assertSame( $slashed->wp_root_dir . '/wp-includes/x.css', $slashed->get_path( 'https://example.test:8443/manual/wp-includes/x.css' ) );
		$this->assertSame( $slashed->wp_root_dir . '/wp-content/a/b.css', $slashed->get_path( 'https://example.test:8443/manual/wp-content/a/b.css' ) );

		// A site can define WP_CONTENT_DIR as `__DIR__ . '/../wp-content'`.
		$export->wp_root_dir .= '/wp/..';
		$this->assertSame( $export->wp_root_dir . '/wp-content/a/b.css', $export->get_path( content_url( 'a/b.css' ) ) );
		$this->assertFalse( $export->get_path( content_url( 'a/../b.css' ) ) );
	}

	public function test_html_export_names_the_pages_so_that_their_links_open() {
		wp_set_current_user( 1 );
		$root    = self::doc( 'Руководство' );
		$section = self::doc( 'Начало', $root );
		$child   = self::doc( 'Установка плагина', $section );
		$slash   = self::doc( 'Encoded slash', $section, 10 );
		wp_update_post( array( 'ID' => $slash, 'post_name' => 'one%2ftwo' ) );
		try {
			list( $pages, $filename ) = self::capture_export( $root );
			ksort( $pages );
			$this->assertSame( 'one%2ftwo', get_post_field( 'post_name', $slash ), 'WordPress keeps an encoded slash in a slug' );
			$this->assertSame( array( '1.1.установка-плагина.html', '1.2.one-two.html', '1.начало.html', 'index.html' ), array_keys( $pages ) );
			foreach ( array( '1.1.установка-плагина.html', '1.2.one-two.html' ) as $name ) {
				$this->assertTrue( str_contains( $pages['index.html'], "\"$name\"" ), "the sidebar opens $name" );
			}
			$this->assertSame( 'руководство.zip', $filename );
		} finally {
			foreach ( array( $slash, $child, $section, $root ) as $post ) {
				wp_delete_post( $post, true );
			}
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_skips_only_amp_pages() {
		wp_set_current_user( 1 );
		$root       = self::doc( 'Attributes manual' );
		$attributes = 'class="example-theme" data-amp="0"';
		$add        = static function ( $output ) use ( &$attributes ) {
			return "$output $attributes";
		};
		add_filter( 'language_attributes', $add );
		try {
			list( $pages ) = self::capture_export( $root );
			$this->assertSame( array( 'index.html' ), array_keys( $pages ), 'a class name with these letters is not AMP' );
			foreach ( array( 'amp', '⚡' ) as $attributes ) {
				try {
					self::capture_export( $root );
					$this->fail( "exported a page with $attributes" );
				} catch ( RuntimeException $e ) {
					$this->assertStringContainsString( 'Export failed', $e->getMessage() );
				}
			}
		} finally {
			remove_filter( 'language_attributes', $add );
			wp_delete_post( $root, true );
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_includes_collections_and_articles_in_single_documentation_mode() {
		global $wpdb;

		wp_set_current_user( 1 );
		$root = self::doc( 'Single export manual' );
		$collection = self::doc( 'Single export collection', $root );
		$article = self::doc( 'Single export article', $collection );
		$nested = self::doc( 'Unpromoted export collection', $root, 10 );
		$other = self::doc( 'Unrelated export manual' );
		wp_update_post( array( 'ID' => $article, 'post_content' => 'The article stays in the archive when its collection is flat.' ) );
		try {
			self::single_setting( $root );
			$this->assertSame( 0, (int) get_post_field( 'post_parent', $collection ), 'single documentation flattens the collection' );
			wp_update_post( array( 'ID' => $root, 'post_status' => 'private' ) );
			$wpdb->update( $wpdb->posts, array( 'post_parent' => $root ), array( 'ID' => $nested ) );
			clean_post_cache( $nested );
			list( $pages ) = self::capture_export( $root );
			ksort( $pages );
			$this->assertSame( array( '1.1.single-export-article.html', '1.single-export-collection.html', '2.unpromoted-export-collection.html', 'index.html' ), array_keys( $pages ), 'the ZIP contains only the selected manual, collection and article' );
			$this->assertTrue( str_contains( $pages['1.1.single-export-article.html'] ?? '', 'The article stays in the archive when its collection is flat.' ), 'the article body is in the ZIP' );
		} finally {
			self::single_setting( 0 );
			foreach ( array( $article, $collection, $nested, $root, $other ) as $post ) {
				wp_delete_post( $post, true );
			}
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_includes_shared_articles_where_the_documentation_shows_them() {
		wp_set_current_user( 1 );
		$root = self::doc( 'Sharing manual' );
		$collection = self::doc( 'Sharing collection', $root, 0 );
		$second = self::doc( 'Second sharing collection', $root, 1 );
		$own = self::doc( 'Own article', $collection, 0 );
		$last = self::doc( 'Last article', $collection, 2 );
		$other = self::doc( 'Lending manual' );
		$other_collection = self::doc( 'Lending collection', $other );
		$lent = self::doc( 'Lent article', $other_collection );
		$library = self::doc( 'Library article' );
		$private = self::doc( 'Private shared article', $other_collection, 0, 'private' );
		$unshared = self::doc( 'No longer shared article', $other_collection );
		$draft = self::doc( 'Shared draft', $other_collection, 0, 'draft' );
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
				self::single_setting( $single );
				list( $pages ) = self::capture_export( $root );
				ksort( $pages );
				$this->assertSame( $files, array_keys( $pages ), "the ZIP has each shared article once, in sidebar order (single: $single)" );
				$lent_page = $pages['1.2.lent-article.html'] ?? '';
				$this->assertTrue( str_contains( $lent_page, 'Body of the lent article.' ), 'the page has the shared article body' );
				foreach ( array( $pages['index.html'], $lent_page ) as $page ) {
					$this->assertTrue( str_contains( $page, '"1.2.lent-article.html"' ) && str_contains( $page, '"1.4.library-article.html"' ), 'the sidebar opens the shared articles inside the ZIP' );
					$this->assertTrue( ! str_contains( $page, 'docs_documentation=' ), 'no shared article link leads back to the site' );
				}
				foreach ( array( $lent_page, $pages['1.5.shared-draft.html'] ?? '' ) as $page ) {
					$this->assertTrue( str_contains( $page, '"1.3.last-article.html"' ), 'the shared article keeps the sidebar of the exported documentation' );
					$this->assertTrue( ! str_contains( $page, 'Lending collection' ), 'the shared article does not show the documentation it comes from' );
				}
			}
		} finally {
			self::single_setting( 0 );
			foreach ( array( ...$items, $draft, $unshared, $private, $library, $lent, $other_collection, $other, $last, $own, $second, $collection, $root ) as $post ) {
				wp_delete_post( $post, true );
			}
			DocsPress_Collection_Items::forget_shared_roots();
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_keeps_shared_articles_inside_unpublished_collections_out_of_other_exports() {
		wp_set_current_user( self::user( 'docs-categories' ) );
		$root = self::doc( 'Half published manual' );
		$open = self::doc( 'Open collection', $root, 1 );
		wp_set_current_user( 1 );
		$hidden = self::doc( 'Hidden collection', $root, 0, 'draft' );
		wp_update_post( array( 'ID' => $hidden, 'post_name' => 'hidden-collection' ) );
		$other = self::doc( 'Lending manual' );
		$other_collection = self::doc( 'Lending collection', $other );
		$items = array();
		$lent = array();
		foreach ( array( 'Only hidden' => array( $hidden ), 'Hidden and open' => array( $hidden, $open ), 'Outside collections' => array( $root ) ) as $title => $collections ) {
			$lent[] = self::doc( $title, $other_collection );
			update_post_meta( end( $lent ), 'docspress_shared', '1' );
			foreach ( $collections as $collection ) {
				$items[] = wp_insert_post( array( 'post_type' => 'docspress_item', 'post_status' => 'publish', 'post_parent' => $collection, 'menu_order' => count( $items ), 'meta_input' => array( 'docspress_item_kind' => 'shared', 'docspress_article' => end( $lent ) ) ) );
			}
		}
		try {
			wp_set_current_user( self::user( 'docs-categories' ) );
			list( $pages ) = self::capture_export( $root );
			ksort( $pages );
			$this->assertSame( array( '1.1.hidden-and-open.html', '1.open-collection.html', 'index.html' ), array_keys( $pages ), 'an exporter who cannot read a collection does not get what it shows' );

			wp_set_current_user( 1 );
			foreach ( array( 'publish', 'draft' ) as $status ) {
				wp_update_post( array( 'ID' => $root, 'post_status' => $status ) );
				list( $pages ) = self::capture_export( $root );
				$this->assertTrue( isset( $pages['1.1.only-hidden.html'] ), "an administrator gets the article of a draft collection ($status)" );
				$this->assertTrue( ! str_contains( $pages['1.1.only-hidden.html'] ?? '', 'Lending collection' ), "its page does not show the documentation it comes from ($status)" );
				$this->assertTrue( ! preg_grep( '/outside-collections/', array_keys( $pages ) ), "a placement the sidebar skips is not exported ($status)" );
			}

			wp_update_post( array( 'ID' => $root, 'post_status' => 'publish' ) );
			wp_update_post( array( 'ID' => $hidden, 'post_status' => 'publish', 'post_password' => 'locked' ) );
			self::single_setting( $root );
			list( $pages ) = self::capture_export( $root );
			$this->assertTrue( ! preg_grep( '/only-hidden/', array_keys( $pages ) ), 'a locked collection keeps its shared articles out, like its own' );
		} finally {
			self::single_setting( 0 );
			foreach ( array( ...$items, ...$lent, $other_collection, $other, $hidden, $open, $root ) as $post ) {
				wp_delete_post( $post, true );
			}
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_keeps_the_classic_theme_wrapper_and_module_on_every_page() {
		$previous_theme = get_stylesheet();
		$theme = get_theme_root() . '/docspress-export-fixture';
		wp_mkdir_p( $theme );
		file_put_contents( $theme . '/style.css', "/*\nTheme Name: DocsPress Export Fixture\n*/" );
		file_put_contents( $theme . '/index.php', '<?php get_header(); the_content(); get_footer();' );
		file_put_contents( $theme . '/header.php', '<?php const DOCSPRESS_EXPORT_FIXTURE_HEADER = \'Classic fixture header\'; ?><!DOCTYPE html><html><head><?php wp_head(); ?></head><body <?php body_class( "fixture-class" ); ?>><?php wp_body_open(); ?><header><?php echo DOCSPRESS_EXPORT_FIXTURE_HEADER; ?></header>' );
		file_put_contents( $theme . '/footer.php', '<footer>Classic fixture footer</footer><?php wp_footer(); ?></body></html>' );
		switch_theme( 'docspress-export-fixture' );
		// A request that starts with this theme never loads the functions of the theme before it.
		remove_action( 'wp_enqueue_scripts', 'twentytwentyfive_enqueue_styles' );
		wp_set_current_user( 1 );
		$root = self::doc( 'Classic export manual' );
		$child = self::doc( 'Classic export page', $root );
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
			list( $pages ) = self::capture_export( $root );
			$this->assertSame( 2, count( $pages ), 'the classic theme exports both pages' );
			foreach ( $pages as $page ) {
				$this->assertTrue( str_contains( $page, 'Classic fixture header' ), 'every page retains the classic header' );
				$this->assertTrue( str_contains( $page, 'Classic fixture footer' ), 'every page retains the classic footer' );
				$this->assertTrue( str_contains( $page, 'export-fixture-module-js-module' ), 'every page includes the enqueued module' );
			}
			$this->assertTrue( str_contains( $pages['index.html'], 'content="Classic export manual"' ), 'the first page runs its own head hooks' );
			$this->assertTrue( str_contains( $pages['1.classic-export-page.html'], 'content="Classic export page"' ), 'the second page runs its own head hooks' );
			$this->assertTrue( str_contains( $pages['1.classic-export-page.html'], 'Body opening for Classic export page' ), 'the second page runs its own body opening hooks' );
			$this->assertSame( 1, preg_match( '/<body[^>]*\bpostid-' . $child . '\b/', $pages['1.classic-export-page.html'] ), 'the second page uses its own body classes' );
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

	public function test_html_export_rerenders_ordinary_classic_header_parts_for_each_document() {
		$previous_theme = get_stylesheet();
		$theme = get_theme_root() . '/docspress-export-partials';
		wp_mkdir_p( $theme );
		file_put_contents( $theme . '/style.css', "/*\nTheme Name: DocsPress Export Partials\n*/" );
		file_put_contents( $theme . '/index.php', '<?php get_header(); the_content(); get_footer();' );
		file_put_contents( $theme . '/header.php', '<!DOCTYPE html><html><head><?php wp_head(); ?></head><body><?php get_template_part( "masthead" ); ?>' );
		file_put_contents( $theme . '/masthead.php', '<header>Classic masthead for <?php the_title(); ?></header>' );
		file_put_contents( $theme . '/footer.php', '<?php wp_footer(); ?></body></html>' );
		switch_theme( 'docspress-export-partials' );
		// A request that starts with this theme never loads the functions of the theme before it.
		remove_action( 'wp_enqueue_scripts', 'twentytwentyfive_enqueue_styles' );
		wp_set_current_user( 1 );
		$root = self::doc( 'Classic partial manual' );
		$child = self::doc( 'Classic partial page', $root );
		try {
			list( $pages ) = self::capture_export( $root );
			$this->assertTrue( str_contains( $pages['index.html'], 'Classic masthead for Classic partial manual' ), 'the first header follows the current page' );
			$this->assertTrue( str_contains( $pages['1.classic-partial-page.html'], 'Classic masthead for Classic partial page' ), 'the next header still renders the current page' );
		} finally {
			wp_delete_post( $child, true );
			wp_delete_post( $root, true );
			switch_theme( $previous_theme );
			( new DocsPress_Export() )->rimraf_dir( $theme );
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_omits_private_navigation_and_published_bodies_below_locked_collections() {
		wp_set_current_user( 1 );
		$root = self::doc( 'Export visibility manual' );
		$collection = self::doc( 'Export visibility collection', $root );
		$hidden = self::doc( 'Private navigation fixture', $collection, 0, 'private' );
		$article = self::doc( 'Protected published fixture', $collection );
		wp_update_post( array( 'ID' => $article, 'post_content' => 'Body below the locked collection.' ) );
		try {
			list( $pages ) = self::capture_export( $root );
			$this->assertTrue( ! str_contains( implode( '', $pages ), 'Private navigation fixture' ), 'the archive does not reveal a private article through its menus' );
			self::single_setting( $root );
			wp_update_post( array( 'ID' => $collection, 'post_status' => 'draft' ) );
			list( $pages ) = self::capture_export( $collection );
			$this->assertTrue( str_contains( implode( '', $pages ), 'Body below the locked collection.' ), 'an authorized draft collection keeps its published article' );
			wp_update_post( array( 'ID' => $collection, 'post_status' => 'publish' ) );
			wp_update_post( array( 'ID' => $collection, 'post_password' => 'fixture-password' ) );
			$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the fixture enabled single documentation mode' );
			$this->assertSame( 'fixture-password', get_post_field( 'post_password', $collection ), 'the fixture collection uses a password' );
			list( $pages ) = self::capture_export( $collection );
			$this->assertTrue( ! str_contains( implode( '', $pages ), 'Body below the locked collection.' ), 'the archive omits bodies protected by their parent collection' );
		} finally {
			self::single_setting( 0 );
			foreach ( array( $article, $hidden, $collection, $root ) as $post ) {
				wp_delete_post( $post, true );
			}
			wp_set_current_user( 0 );
		}
	}

	public function test_html_export_hides_feedback_in_default_styles_for_current_and_classic_templates() {
		wp_set_current_user( 1 );
		$root = self::doc( 'Export feedback manual' );
		$collection = self::doc( 'Export feedback collection', $root );
		$article = self::doc( 'Export feedback article', $collection );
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
			list( $pages ) = self::capture_export( $root );
			$page = $pages['1.1.export-feedback-article.html'];
			$this->assertTrue( str_contains( $page, 'class="docspress-feedback"' ), 'the exported template renders the feedback section' );
			preg_match( '/<style type="text\/css">([^<]*\.docspress-single-feedback[^<]*)<\/style>/', $page, $styles );
			foreach ( array( '.docspress-single-feedback', '.docspress-feedback' ) as $selector ) {
				$rule = '/' . preg_quote( $selector, '/' ) . '(?=\s*[,\x7b])[^{}]*\{\s*display:\s*none;/';
				$this->assertSame( 1, preg_match( $rule, $styles[1] ?? '' ), "$selector is hidden by the exported defaults" );
			}
			update_option( 'docspress_v3_export', array( 'custom_css' => str_replace( "\n", "\r\n", $legacy ) ) );
			list( $pages ) = self::capture_export( $root );
			$this->assertTrue( str_contains( $pages['1.1.export-feedback-article.html'], ".docspress-feedback,\n.docspress-single-feedback," ), 'a saved copy of the legacy default also hides current feedback' );
			$this->assertSame( str_replace( "\n", "\r\n", $legacy ), get_option( 'docspress_v3_export' )['custom_css'], 'export never writes the CSS setting' );

			update_option( 'docspress_v3_export', array( 'custom_css' => '.custom-export { color: blue; }' ) );
			list( $pages ) = self::capture_export( $root );
			$this->assertTrue( str_contains( $pages['1.1.export-feedback-article.html'], '<style type="text/css">.custom-export { color: blue; }</style>' ), 'custom CSS still controls the export' );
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
}
