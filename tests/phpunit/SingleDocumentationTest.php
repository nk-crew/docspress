<?php
/**
 * Single documentation storage, routes and reader surfaces in WordPress.
 *
 * @package docspress
 */

// phpcs:disable

class SingleDocumentationTest extends DocsPress_TestCase {
	private static function single_request( $path, $callback ) {
		$old_server = $_SERVER;
		$old_get    = $_GET;
		$old_wp     = $GLOBALS['wp'];
		$old_query  = $GLOBALS['wp_query'];

		try {
			$_SERVER['REQUEST_METHOD'] = 'GET';
			$_SERVER['REQUEST_URI']    = $path;
			parse_str( wp_parse_url( $path, PHP_URL_QUERY ) ?? '', $_GET );
			$wp = clone $old_wp;
			$wp->parse_request();
			$GLOBALS['wp'] = $wp;
			$GLOBALS['wp_query'] = new WP_Query( $wp->query_vars );
			if ( ! $GLOBALS['wp_query']->have_posts() ) {
				$GLOBALS['wp_query']->set_404();
			}

			return $callback( $GLOBALS['wp_query'] );
		} finally {
			$GLOBALS['wp'] = $old_wp;
			$GLOBALS['wp_query'] = $old_query;
			$_SERVER = $old_server;
			$_GET    = $old_get;
		}
	}

	private static function single_redirect( $path ) {
		$redirect = null;
		$capture  = static function ( $url, $status ) use ( &$redirect ) {
			$redirect = array( $status, $url );
			return false;
		};

		add_filter( 'wp_redirect', $capture, 10, 2 );
		try {
			self::single_request( $path, array( DocsPress_Single_Documentation::class, 'redirect' ) );
		} finally {
			remove_filter( 'wp_redirect', $capture, 10 );
		}
		return $redirect;
	}

	public function test_enable_twice_and_disable_twice_move_and_restore_only_the_selected_collections_of_every_status() {
		$root = self::doc( 'Opt In Manual' );
		$other = self::doc( 'Ordinary Manual' );
		$legacy = self::doc( 'Ordinary Article', self::doc( 'Ordinary Collection', $other ) );
		$article = self::doc( 'Opt In Article', $collection = self::doc( 'Opt In Collection', $root ) );
		$collections = array( $collection => 'publish' );
		foreach ( array( 'private', 'draft', 'pending', 'future' ) as $status ) {
			$id = wp_insert_post( array(
				'post_type' => 'docs', 'post_status' => $status, 'post_title' => "Opt In $status",
				'post_name' => "opt-in-$status", 'post_parent' => $root, 'post_date' => '2099-01-01 02:00:00',
			) );
			$collections[ $id ] = $status;
		}
		$protected = self::doc( 'Opt In Protected', $root );
		wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
		$collections[ $protected ] = 'publish';
		$nested = home_url( '/docs/opt-in-manual/opt-in-collection/opt-in-article/' );
		$legacy_url = home_url( '/docs/ordinary-manual/ordinary-collection/ordinary-article/' );

		$this->assertSame( $nested, get_permalink( $article ), 'the original nested URL is used by default' );
		$nested_markdown = '/docs/opt-in-manual/opt-in-collection/opt-in-article.md';
		$this->assertSame( home_url( $nested_markdown ), DocsPress_Markdown::url( get_post( $article ) ), 'nested Markdown follows the original permalink' );
		$this->assertSame( $article, self::single_request( $nested_markdown, static fn( $query ) => $query->get_queried_object_id() ), 'nested Markdown resolves to the article' );
		$this->assertSame( '', get_post_meta( $collection, '_docspress_previous_parent', true ), 'the default does not write collection metadata' );

		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			self::single_setting( $root );
			foreach ( $collections as $id => $status ) {
				$this->assertSame( 0, wp_get_post_parent_id( $id ), "the $status collection is a root post" );
				$this->assertSame( array( (string) $root ), get_post_meta( $id, '_docspress_previous_parent', false ), "the $status collection stores its previous parent once" );
				$this->assertSame( $status, get_post_status( $id ), 'the collection keeps its status' );
			}
			$this->assertSame( $collection, wp_get_post_parent_id( $article ), 'the article keeps its collection parent' );
		}

		$short = home_url( '/docs/opt-in-collection/opt-in-article/' );
		$this->assertSame( $short, get_permalink( $article ), 'WordPress emits the short article URL' );
		$short_markdown = '/docs/opt-in-collection/opt-in-article.md';
		$this->assertSame( home_url( $short_markdown ), DocsPress_Markdown::url( get_post( $article ) ), 'single documentation Markdown follows the short permalink' );
		$this->assertSame( $article, self::single_request( $short_markdown, static fn( $query ) => $query->get_queried_object_id() ), 'short Markdown resolves to the article' );
		$this->assertSame( $article, url_to_postid( $short ), 'WordPress resolves the article at the short URL' );
		$this->assertSame( array( 301, $short . '?utm_source=fixture' ), self::single_redirect( '/docs/opt-in-manual/opt-in-collection/opt-in-article/?utm_source=fixture' ), 'old article URL redirects with its query string' );
		$this->assertSame( array( 301, get_permalink( $collection ) ), self::single_redirect( '/docs/opt-in-manual/opt-in-collection/' ), 'old collection URL redirects to the root collection' );
		$this->assertSame( array( 301, home_url( '/docs/' ) ), self::single_redirect( '/docs/opt-in-manual/' ), 'old documentation URL redirects to the docs home' );
		$this->assertSame( 'fixture-only', get_post( $protected )->post_password, 'the collection keeps its password' );
		$this->assertSame( $legacy_url, get_permalink( $legacy ), '2.x keeps its nested URL' );
		$this->assertSame( $legacy, url_to_postid( $legacy_url ), 'WordPress resolves the original 2.x URL' );
		$this->assertSame( null, self::single_redirect( '/docs/ordinary-manual/ordinary-collection/ordinary-article/' ), 'an unrelated nested URL does not redirect' );

		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			self::single_setting( 0 );
			foreach ( array_keys( $collections ) as $id ) {
				$this->assertSame( $root, wp_get_post_parent_id( $id ), 'disable restores the collection parent' );
				$this->assertSame( array(), get_post_meta( $id, '_docspress_previous_parent', false ), 'disable removes the restoration metadata' );
			}
			$this->assertSame( $nested, get_permalink( $article ), 'disable restores the original article URL' );
		}
	}

	public function test_html_discovers_only_public_markdown_and_the_old_index_selector_is_ignored() {
		$root = self::doc( 'Markdown Discovery Manual' );
		$section = self::doc( 'Markdown Discovery Section', $root );
		self::doc( 'Markdown Public', $section );
		$protected = self::doc( 'Markdown Protected', $section );
		wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );

		$head = static function () {
			ob_start();
			DocsPress_Markdown::discovery_link();
			return ob_get_clean();
		};
		$base = '/docs/markdown-discovery-manual/markdown-discovery-section/';
		$expected = '<link rel="alternate" type="text/markdown" href="' . home_url( $base . 'markdown-public.md' ) . '" />' . "\n";

		$this->assertSame( $expected, self::single_request( $base . 'markdown-public/', $head ), 'public HTML advertises the .md URL' );
		$this->assertSame( '', self::single_request( $base . 'markdown-protected/', $head ), 'protected HTML has no Markdown alternate' );
		$this->assertSame( '', DocsPress_Help_Center_View::copy_page( get_post( $protected ) ), 'protected HTML has no Markdown reader control' );
		$this->assertSame( '', self::single_request( $base . 'markdown-public/?docspress_format=llms', static fn() => get_query_var( 'docspress_format' ) ), 'the retired index selector is no longer accepted' );
	}

	public function test_a_partially_completed_enable_converges_after_rerun_and_a_deleted_original_parent_leaves_collections_at_the_root() {
		$root     = self::doc( 'Interrupted Manual' );
		$moved    = self::doc( 'Interrupted Moved', $root );
		$marked   = self::doc( 'Interrupted Marked', $root );
		$unmarked = self::doc( 'Interrupted Unmarked', $root );
		$outside  = self::doc( 'Interrupted Outside' );

		add_post_meta( $moved, '_docspress_previous_parent', $root );
		add_post_meta( $marked, '_docspress_previous_parent', $root );
		wp_update_post( array( 'ID' => $moved, 'post_parent' => 0 ) );
		self::single_setting( $root );

		foreach ( array( $moved, $marked, $unmarked ) as $id ) {
			$this->assertSame( 0, wp_get_post_parent_id( $id ), 'enable converges regardless of how far the collection moved' );
			$this->assertSame( array( (string) $root ), get_post_meta( $id, '_docspress_previous_parent', false ), 'the original parent is present exactly once' );
		}
		$this->assertSame( '', get_post_meta( $outside, '_docspress_previous_parent', true ), 'an unrelated root post is untouched' );

		wp_delete_post( $root, true );
		self::single_setting( 0 );
		$this->assertSame( 0, wp_get_post_parent_id( $moved ), 'a collection stays at the root when the original parent is gone' );
		$this->assertSame( '', get_post_meta( $moved, '_docspress_previous_parent', true ), 'the missing parent is no longer recorded' );
	}

	public function test_the_docs_index_can_stand_in_the_introduction_it_prints() {
		$root = self::doc( 'Index Manual' );
		self::doc( 'Index Article', self::doc( 'Index Collection', $root ) );
		wp_update_post( array( 'ID' => $root, 'post_content' => '<p>Index introduction</p><!-- wp:docspress/documentation-index /-->' ) );
		self::single_setting( $root );

		$depth = 0;
		$stop  = static function ( $html, $block ) use ( &$depth ) {
			return 'docspress/documentation-index' === $block['blockName'] && ++$depth > 5 ? 'too deep' : $html;
		};
		add_filter( 'pre_render_block', $stop, 10, 2 );
		$html = do_blocks( '<!-- wp:docspress/documentation-index /-->' );
		remove_filter( 'pre_render_block', $stop );
		$this->assertSame( 1, substr_count( $html, 'Index introduction' ) );
		$this->assertStringContainsString( 'Index Article', $html );
	}

	public function test_a_settings_save_does_not_reparent_collections_while_the_manager_is_writing() {
		$root       = self::doc( 'Busy Manual' );
		$collection = self::doc( 'Busy Start', $root );
		$lock       = DocsPress_Lock::DOCS_WRITE_OPTION;
		$token      = DocsPress_Lock::acquire( $lock );
		try {
			self::single_setting( $root );
			$this->assertSame( 0, DocsPress_Single_Documentation::id(), 'the selection is not saved while another writer holds the lock' );
			$this->assertSame( $root, wp_get_post_parent_id( $collection ), 'the collection is untouched by a rejected save' );
		} finally {
			DocsPress_Lock::release( $lock, '% ' . $token );
		}

		self::single_setting( $root );
		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'retry moves the collection once the writer finishes' );
	}

	public function test_a_collection_colliding_with_an_existing_root_gets_a_unique_slug_and_restores_its_original_slug() {
		$root       = self::doc( 'Collision Manual' );
		$existing   = self::doc( 'Collision Start' );
		$collection = self::doc( 'Collision Start', $root );
		$old_link   = get_permalink( $collection );
		self::single_setting( $root );

		$this->assertSame( 'collision-start-2', get_post_field( 'post_name', $collection ), 'WordPress unique slug is used at the root' );
		$this->assertSame( 'collision-start', get_post_meta( $collection, '_docspress_previous_slug', true ), 'the former slug is recorded' );
		$this->assertSame( $existing, url_to_postid( home_url( '/docs/collision-start/' ) ), 'the original root still owns its URL' );
		$this->assertSame( array( 301, get_permalink( $collection ) ), self::single_redirect( '/docs/collision-manual/collision-start/' ), 'legacy redirect follows the moved collection through the collision' );

		self::single_setting( 0 );
		$this->assertSame( $old_link, get_permalink( $collection ), 'disable restores the previous slug and URL' );
		$this->assertSame( '', get_post_meta( $collection, '_docspress_previous_slug', true ), 'disable removes the old slug metadata' );
	}

	public function test_publishing_a_scheduled_root_doc_cannot_take_a_collections_short_url() {
		$root       = self::doc( 'Schedule Manual' );
		$collection = self::doc( 'Schedule Start', $root );
		self::single_setting( $root );

		$future = wp_insert_post( array(
			'post_type' => 'docs', 'post_status' => 'future', 'post_title' => 'Schedule Start',
			'post_name' => 'schedule-start', 'post_date' => '2099-01-01 02:00:00',
		) );
		wp_publish_post( $future );

		$this->assertSame( 'publish', get_post_status( $future ), 'the scheduled post is published' );
		$this->assertSame( $collection, url_to_postid( home_url( '/docs/schedule-start/' ) ), 'the collection still owns its short URL' );
		$this->assertSame( home_url( '/docs/schedule-start-2/' ), get_permalink( $future ), 'the scheduled post has a different URL' );
	}

	public function test_the_2_x_breadcrumbs_and_neighbours_name_only_docs_the_reader_may_open() {
		$root  = self::doc( 'Old Manual' );
		$first = self::doc( 'Old First', $root, 1 );
		$draft = self::doc( 'Old Draft', $root, 2 );
		$child = self::doc( 'Old Child', $draft );
		$third = self::doc( 'Old Third', $root, 3 );
		$last  = self::doc( 'Old Last', $root, 4 );
		$names = function ( $id ) {
			$GLOBALS['post'] = get_post( $id );
			return array( array_values( preg_grep( '/^Old /', wp_list_pluck( docspress()->get_breadcrumbs_array(), 'label' ) ) ), docspress()->get_previous_adjacent_doc_id(), docspress()->get_next_adjacent_doc_id() );
		};
		try {
			$this->assertSame( array( array( 'Old Manual', 'Old Draft' ), 0, 0 ), $names( $child ) );
			wp_update_post( array( 'ID' => $draft, 'post_status' => 'draft' ) );
			$this->assertSame( array( array( 'Old Manual' ), 0, 0 ), $names( $child ), 'a draft parent' );
			$this->assertSame( array( array( 'Old Manual' ), $first, $last ), $names( $third ) );

			wp_update_post( array( 'ID' => $first, 'post_password' => 'fixture-only' ) );
			$this->assertSame( $first, $names( $third )[1], 'WordPress lists a protected doc' );
			self::single_setting( $root );
			$this->assertSame( array( $root, $last ), array_slice( $names( $third ), 1 ), 'the single documentation layout leaves it out' );

			// A reader who entered the password may open the neighbour, so it stays in the navigation.
			$unlock = static fn( $required, $post ) => (int) $post->ID === $first ? false : $required;
			add_filter( 'post_password_required', $unlock, 10, 2 );
			$this->assertSame( $first, $names( $third )[1], 'an unlocked protected neighbour is linked again' );
			remove_filter( 'post_password_required', $unlock, 10 );
		} finally {
			unset( $GLOBALS['post'] );
		}
	}

	public function test_article_comment_feeds_keep_their_article_with_the_short_url_and_the_legacy_feed_redirects() {
		$root    = self::doc( 'Feed Manual' );
		$article = self::doc( 'Feed Article', self::doc( 'Feed Start', $root ) );
		wp_insert_comment( array(
			'comment_post_ID' => $article, 'comment_content' => 'Feed fixture comment', 'comment_approved' => 1,
		) );
		self::single_setting( $root );

		self::single_request(
			'/docs/feed-start/feed-article/feed/',
			static function ( $query ) use ( $article ) {
				self::assertTrue( $query->is_comment_feed(), 'the native route is an article comment feed' );
				self::assertSame( $article, $query->get_queried_object_id(), 'the comment feed keeps the article' );
				self::assertSame( array( 'Feed fixture comment' ), wp_list_pluck( $query->comments, 'comment_content' ), 'the feed is scoped to the article’s comments' );
			}
		);
		$this->assertSame( array( 301, home_url( '/docs/feed-start/feed-article/feed/' ) ), self::single_redirect( '/docs/feed-manual/feed-start/feed-article/feed/' ), 'the old feed follows the moved article' );
		$this->assertSame( null, self::single_redirect( '/docs/feed-manual/?feed=rss2' ), 'the introduction’s own comment feed stays attached to the original post' );
		$this->assertSame( null, self::single_redirect( '/docs/feed-manual/?cpage=2' ), 'the introduction’s comment page is not redirected to the archive' );
	}

	public function test_an_unrelated_private_documentation_keeps_its_url_and_a_selected_documentation_that_becomes_private_is_not_redirected() {
		$root     = self::doc( 'Status Manual' );
		$other    = self::doc( 'Status Private Manual', 0, 0, 'private' );
		self::single_setting( $root );

		wp_set_current_user( self::user( 'administrator' ) );
		try {
			$this->assertSame( home_url( '/docs/status-private-manual/' ), get_permalink( $other ), 'the private documentation keeps its permalink' );
			self::single_request( '/docs/status-private-manual/', static function ( $query ) use ( $other ) {
				self::assertSame( $other, $query->get_queried_object_id(), 'the authorized reader can open the private documentation' );
			} );
			wp_update_post( array( 'ID' => $root, 'post_status' => 'private' ) );
			$this->assertSame( null, self::single_redirect( '/docs/status-manual/' ), 'a private selected documentation does not redirect to the public docs home' );
		} finally {
			wp_set_current_user( 0 );
		}
	}

	public function test_renaming_a_flat_collection_does_not_load_every_docs_post() {
		$root       = self::doc( 'Rename Load Manual' );
		$collection = self::doc( 'Rename Load Start', $root );
		self::doc( 'Rename Load Child', $collection );
		self::single_setting( $root );
		$scans = array();
		$watch = static function ( $query ) use ( &$scans ) {
			if ( preg_match( '/^SELECT\b.*\bpost_type\s*(?:=|IN)\s*\(?\s*\x27docs\x27/is', $query ) && ! preg_match( '/\bLIMIT\b|\bpost_parent\s*=|\bID\s*(?:=|IN)\s*\(/i', $query ) ) {
				$scans[] = $query;
			}
			return $query;
		};

		add_filter( 'query', $watch );
		try {
			wp_update_post( array( 'ID' => $collection, 'post_name' => 'rename-load-new' ) );
		} finally {
			remove_filter( 'query', $watch );
		}
		$this->assertSame( 'rename-load-new', get_post_field( 'post_name', $collection ), 'the collection was renamed' );
		$this->assertSame( array(), $scans, 'rename issues no query loading all docs posts' );
	}

	public function test_deleting_a_collection_keeps_the_html_of_its_articles() {
		$root       = self::doc( 'Html Manual' );
		$collection = self::doc( 'Html Collection', $root );
		$article    = self::doc( 'Html Article', $collection );
		$content    = '<iframe src="https://video.example/1"></iframe><p style="display:grid">C:\\docs & "more"</p>';
		wp_set_current_user( self::user( 'administrator' ) );
		wp_update_post( wp_slash( array( 'ID' => $article, 'post_content' => $content, 'post_title' => 'Html \\ Article' ) ) );
		$this->assertSame( $content, get_post( $article )->post_content );
		self::single_setting( $root );

		add_role( 'test-docs-author', 'Docs author', array( 'read' => true, 'edit_docs' => true, 'edit_published_docs' => true, 'delete_docs' => true, 'delete_published_docs' => true ) );
		$author = self::user( 'test-docs-author' );
		wp_update_post( array( 'ID' => $collection, 'post_author' => $author ) );
		wp_set_current_user( $author );
		kses_init();
		try {
			$this->assertNotFalse( wp_delete_post( $collection, true ) );
		} finally {
			remove_role( 'test-docs-author' );
			wp_set_current_user( 0 );
			kses_init();
		}

		$this->assertSame( array( $content, 'Html \\ Article', 0 ), array( get_post( $article )->post_content, get_post( $article )->post_title, get_post( $article )->post_parent ) );
	}

	public function test_a_comment_page_n_collection_url_does_not_collide_with_the_single_docs_home() {
		$root       = self::doc( 'Comment Path Manual' );
		$collection = self::doc( 'comment-page-3', $root );
		self::single_setting( $root );

		self::single_request( '/docs/comment-page-3/', static function ( $query ) use ( $collection ) {
			self::assertSame( $collection, $query->get_queried_object_id(), 'the comment-page slug opens the collection' );
		} );
		$this->assertSame( null, self::single_redirect( '/docs/comment-page-3/' ), 'the collection is not redirected to the home' );
	}

	public function test_a_rename_while_single_documentation_is_off_does_not_leave_a_stale_reserved_path() {
		$root       = self::doc( 'Stale Rename Manual' );
		$collection = self::doc( 'Stale Rename Start', $root );
		self::single_setting( $root );
		self::single_setting( 0 );
		wp_update_post( array( 'ID' => $collection, 'post_name' => 'stale-rename-new' ) );
		$replacement = self::doc( 'Stale Rename Start' );
		self::single_setting( $root );

		$this->assertSame( home_url( '/docs/stale-rename-new/' ), get_permalink( $collection ), 'the next enable uses the current slug' );
		$this->assertSame( $replacement, url_to_postid( home_url( '/docs/stale-rename-start/' ) ), 'the original name is free for another root' );
		$this->assertSame( null, self::single_redirect( '/docs/stale-rename-manual/stale-rename-start/' ), 'no stale nested redirect is left' );
	}

	public function test_flat_navigation_search_markdown_and_abilities_honor_collection_visibility_and_use_the_native_article_url() {
		$root       = self::doc( 'Hidden Manual Title' );
		wp_update_post( array( 'ID' => $root, 'post_content' => 'Introduction lead.<!--more-->Introduction continues.<!--nextpage-->Final paragraph.' ) );
		$collection = self::doc( 'Visible Collection', $root );
		$empty      = self::doc( 'Empty Collection', $root );
		$article    = self::doc( 'Unique Manual Needle', $collection );
		$private    = self::doc( 'Private Collection', $root, 0, 'private' );
		$private_article = self::doc( 'Unique Private Needle', $private );
		$protected  = self::doc( 'Protected Collection', $root );
		wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
		$protected_article = self::doc( 'Unique Protected Needle', $protected );
		$draft      = self::doc( 'Draft Collection', $root, 0, 'draft' );
		self::doc( 'Unique Draft Needle', $draft );
		self::doc( 'Unique Other Needle', self::doc( 'Other Needle Documentation' ) );
		self::single_setting( $root );

		$context = DocsPress_Help_Center::context_for_post( $article );
		$crumbs  = DocsPress_Help_Center_View::breadcrumbs( $context );
		$sidebar = DocsPress_Help_Center_View::sidebar( $context );
		$home    = DocsPress_Help_Center_View::documentation_index();
		$parts   = '<!-- wp:docspress/documentation-title /--><!-- wp:docspress/sidebar --><!-- wp:docspress/documentation-switcher /--><!-- wp:docspress/search {"compact":true} /--><!-- wp:docspress/article-navigation /--><!-- /wp:docspress/sidebar -->';
		$flat    = self::render( $parts, $article );
		$this->assertTrue( ! str_contains( $flat, 'Hidden Manual Title' ), 'neither the title block nor the sidebar exposes the hidden level' );
		$this->assertTrue( str_contains( $flat, 'docspress-bar-search' ), 'the mobile bar still offers search' );
		$this->assertTrue( str_contains( $flat, 'aria-current="page">Unique Manual Needle' ), 'article navigation follows the flat hierarchy' );

		$this->assertSame( 1, substr_count( $crumbs, 'itemprop="name"' ), 'article breadcrumbs have one collection crumb' );
		$this->assertTrue( str_contains( $crumbs, '>Visible Collection<' ), 'the first crumb is the collection' );
		$this->assertTrue( ! str_contains( $sidebar, 'Hidden Manual Title' ), 'the sidebar excludes the documentation title' );
		$this->assertTrue( str_contains( $sidebar, 'docspress-search-open' ), 'the sidebar keeps search' );
		$this->assertTrue( str_contains( $home, 'href="' . esc_url( get_permalink( $empty ) ) . '">Empty Collection</a>' ), 'the docs home links even to an empty collection' );
		$this->assertTrue( 1 === preg_match( '#<p>Introduction lead\.</p>\s*<p>Introduction continues\.</p>\s*<p>Final paragraph\.</p>#', $home ), 'the archive renders the entire introduction with paragraph breaks' );
		foreach ( array( 'Private Collection', 'Protected Collection', 'Draft Collection' ) as $title ) {
			$this->assertTrue( ! str_contains( $sidebar . $home, $title ), "$title is absent from navigation" );
		}
		$groups = DocsPress_Search::find( 'Unique Needle' );
		$this->assertSame( array( $article ), wp_list_pluck( $groups[0]['items'] ?? array(), 'id' ), 'search finds only the public article in this documentation' );
		$ability = DocsPress_Abilities::read( array( 'id' => $article ) );
		$this->assertSame( get_permalink( $article ), $ability['url'] ?? '', 'the ability uses the canonical article URL' );

		foreach ( array( $private_article, $protected_article ) as $id ) {
			$this->assertTrue( ! DocsPress_Markdown::is_public( get_post( $id ) ), 'Markdown excludes descendants of a non-public collection' );
			$this->assertTrue( is_wp_error( DocsPress_Abilities::read( array( 'id' => $id ) ) ), 'the ability excludes descendants of a non-public collection' );
		}
		$this->assertSame( null, self::single_redirect( '/docs/hidden-manual-title/private-collection/unique-private-needle/' ), 'the anonymous legacy request gets no redirect to a private descendant' );
		$this->assertSame( null, self::single_redirect( '/docs/hidden-manual-title/protected-collection/unique-protected-needle/' ), 'the anonymous legacy request gets no redirect to a protected descendant' );
		wp_set_current_user( self::user( 'administrator' ) );
		try {
			$this->assertSame( array( 301, get_permalink( $private_article ) ), self::single_redirect( '/docs/hidden-manual-title/private-collection/unique-private-needle/' ), 'an authorized reader can follow a private collection’s old URL' );
		} finally {
			wp_set_current_user( 0 );
		}
	}

	/**
	 * Fixture articles a user gets from the REST routes, the site search, a docs list, a Query Loop and the sitemap.
	 */
	private function listed( $user_id, $articles ) {
		$names = array_flip( $articles );
		$pick  = static fn( $ids ) => array_values( array_intersect_key( $names, array_flip( array_map( 'intval', $ids ) ) ) );
		$seen  = array();

		$open = array();
		foreach ( $articles as $name => $id ) {
			list( $status ) = self::dispatch( 'GET', "/wp/v2/docs/$id", array(), $user_id );
			if ( 200 === $status ) {
				$open[] = $name;
			}
		}
		$seen['rest item'] = $open;
		wp_set_current_user( $user_id );
		foreach ( array( 'rest list' => array( '/wp/v2/docs', array( 'search' => 'Listneedle' ) ), 'rest include' => array( '/wp/v2/docs', array( 'include' => array_values( $articles ) ) ), 'rest search' => array( '/wp/v2/search', array( 'search' => 'Listneedle', 'subtype' => 'docs' ) ) ) as $surface => list( $route, $params ) ) {
			$request = new WP_REST_Request( 'GET', $route );
			$request->set_query_params( $params );
			$response         = rest_do_request( $request );
			$seen[ $surface ] = $pick( wp_list_pluck( $response->get_data(), 'id' ) );
			$this->assertSame( count( $response->get_data() ), (int) $response->get_headers()['X-WP-Total'], "$surface counts what it lists" );
		}
		foreach ( array( 'site search' => '/?s=Listneedle', 'docs list' => '/?post_type[]=docs' ) as $surface => $path ) {
			$this->go_to( $path );
			$seen[ $surface ] = $pick( wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ) );
		}
		$loop = do_blocks( '<!-- wp:query {"query":{"perPage":50,"postType":"docs","inherit":false}} --><!-- wp:post-template --><!-- wp:post-title /--><!-- /wp:post-template --><!-- /wp:query -->' );
		$seen['query loop'] = array_values( array_filter( array_keys( $articles ), static fn( $name ) => str_contains( $loop, "Listneedle $name<" ) ) );
		$map = wp_list_pluck( ( new WP_Sitemaps_Posts() )->get_url_list( 1, 'docs' ), 'loc' );
		$seen['sitemap'] = array_values( array_filter( array_keys( $articles ), static fn( $name ) => in_array( get_permalink( $articles[ $name ] ), $map, true ) ) );
		wp_set_current_user( 0 );

		return array_map(
			static function ( $names ) {
				sort( $names );
				return implode( ' ', $names );
			},
			$seen
		);
	}

	public function test_lists_and_rest_routes_give_the_articles_whose_page_opens() {
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'posts_per_page', 50 );
		$root     = self::doc( 'List Manual' );
		$articles = array(
			'open'  => self::doc( 'Listneedle open', self::doc( 'Open Collection', $root ) ),
			'other' => self::doc( 'Listneedle other', self::doc( 'Other Collection', self::doc( 'Other Manual' ) ) ),
		);
		foreach ( array( 'private', 'draft' ) as $status ) {
			$articles[ $status ] = self::doc( "Listneedle $status", self::doc( "Collection $status", $root, 0, $status ) );
		}
		$protected = self::doc( 'Collection protected', $root );
		wp_update_post( array( 'ID' => $protected, 'post_password' => 'fixture-only' ) );
		$articles['protected'] = self::doc( 'Listneedle protected', $protected );
		$articles['nested']    = self::doc( 'Listneedle nested', $articles['private'] );

		$all     = 'draft nested open other private protected';
		$surfaces = array( 'rest item', 'rest list', 'rest include', 'rest search', 'site search', 'docs list', 'query loop', 'sitemap' );
		$this->assertSame( array_fill_keys( $surfaces, $all ), $this->listed( 0, $articles ), 'without the single documentation layout every published article is listed' );

		self::single_setting( $root );
		$this->assertSame( array_fill_keys( $surfaces, 'open other' ), $this->listed( 0, $articles ), 'a visitor' );
		$this->assertSame( array_fill_keys( $surfaces, $all ), $this->listed( self::ADMIN_ID, $articles ), 'an administrator' );
		$this->assertSame( array_fill_keys( $surfaces, $all ), $this->listed( self::user( 'docspress_manager' ), $articles ), 'a documentation manager' );

		add_role( 'test-private-reader', 'Private reader', array( 'read' => true, 'read_private_docs' => true ) );
		$this->assertSame( array_fill_keys( $surfaces, 'nested open other private' ), $this->listed( self::user( 'test-private-reader' ), $articles ), 'a reader of private docs' );
		remove_role( 'test-private-reader' );

		add_role( 'test-docs-author', 'Docs author', array( 'read' => true, 'edit_docs' => true, 'edit_published_docs' => true ) );
		$author = self::user( 'test-docs-author' );
		wp_update_post( array( 'ID' => $articles['nested'], 'post_author' => $author ) );
		$this->assertSame( array_fill_keys( $surfaces, 'nested open other' ), $this->listed( $author, $articles ), 'the author of a closed article' );
		remove_role( 'test-docs-author' );

		$theme = static fn( $query ) => $query->is_main_query() && $query->is_search() && $query->set( 'post__not_in', array( $articles['other'] ) );
		add_action( 'pre_get_posts', $theme );
		$this->go_to( '/?s=Listneedle' );
		remove_action( 'pre_get_posts', $theme );
		$this->assertSame( array( $articles['open'] ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'ID' ), 'a theme that hides one more article from the search' );

		wp_update_post( array( 'ID' => $root, 'post_status' => 'private' ) );
		$this->go_to( '/?post_type=docs' );
		DocsPress_Template_Loader::template_loader( '' );
		$this->assertSame( array( 'Other Manual' ), wp_list_pluck( $GLOBALS['wp_query']->posts, 'post_title' ), 'the docs home without the private documentation' );
		$this->assertSame( array_fill_keys( $surfaces, 'other' ), $this->listed( 0, $articles ), 'the whole documentation is private' );
	}

	public function test_an_article_of_a_closed_collection_stays_closed_on_every_way_to_its_page() {
		$this->set_permalink_structure( '/%postname%/' );
		$root     = self::doc( 'Way Manual' );
		$articles = array(
			'open'  => self::doc( 'Wayopen article', self::doc( 'Way Collection', $root ) ),
			'draft' => self::doc( 'Waydraft article', $draft = self::doc( 'Way Draft', $root, 0, 'draft' ) ),
		);
		wp_update_post( array( 'ID' => $draft, 'post_name' => 'way-draft' ) );
		foreach ( $articles as $id ) {
			self::factory()->comment->create( array( 'comment_post_ID' => $id ) );
		}
		self::single_setting( $root );
		$ways = function ( $id, $slug ) {
			$found = array();
			$page  = static function ( $query ) {
				DocsPress_Single_Documentation::redirect();
				return ! $query->is_404();
			};
			$path  = wp_make_link_relative( get_permalink( $id ) );
			$found['page']    = self::single_request( $path, $page );
			$found['preview'] = self::single_request( "$path?preview=true", $page );
			$found['post']    = self::single_request(
				$path,
				static function ( $query ) use ( $page ) {
					$_SERVER['REQUEST_METHOD'] = 'POST';
					return $page( $query );
				}
			);
			foreach ( array( 'guess' => "/docs/$slug?utm=1", 'number' => "/?p=$id" ) as $way => $missing ) {
				$found[ $way ] = self::single_request(
					$missing,
					static function () use ( $missing ) {
						add_action( 'template_redirect', 'redirect_canonical' );
						DocsPress_Single_Documentation::redirect();
						return has_action( 'template_redirect', 'redirect_canonical' ) && redirect_canonical( home_url( $missing ), false );
					}
				);
			}
			$found['embed']    = (bool) get_oembed_response_data( $id, 600 );
			$found['comments'] = str_contains( do_blocks( '<!-- wp:latest-comments /-->' ), $slug );
			return array_keys( array_filter( $found ) );
		};

		$all = array( 'page', 'preview', 'post', 'guess', 'number', 'embed', 'comments' );
		$this->assertSame( $all, $ways( $articles['open'], 'wayopen' ), 'a visitor, open article' );
		$this->assertSame( array(), $ways( $articles['draft'], 'waydraft' ), 'a visitor, closed article' );
		wp_set_current_user( self::user( 'editor' ) );
		$this->assertSame( array( 'preview', 'guess', 'number', 'comments' ), $ways( $articles['draft'], 'waydraft' ), 'an editor previews the article of a draft collection' );
	}

	public function test_closed_comments_leave_the_rest_total_right_and_a_post_guess_still_redirects() {
		$this->set_permalink_structure( '/%postname%/' );
		$root = self::doc( 'Count Manual' );
		$open = self::doc( 'Countopen', self::doc( 'Count Collection', $root ) );
		$shut = self::doc( 'Countshut', self::doc( 'Count Draft', $root, 0, 'draft' ) );
		self::factory()->comment->create( array( 'comment_post_ID' => $open ) );
		self::factory()->comment->create( array( 'comment_post_ID' => $shut ) );
		self::single_setting( $root );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/comments' ) );
		$ids      = wp_list_pluck( $response->get_data(), 'post' );
		$this->assertSame( array( $open ), array_values( array_unique( $ids ) ), 'only the open article comment is returned' );
		$this->assertSame( 1, (int) $response->get_headers()['X-WP-Total'], 'the total counts only the readable comment' );

		// #254 only decides whether it keeps WordPress's own 404 guess; it must keep it when a closed doc cannot be the target.
		$keeps_guess = static function ( $path ) {
			return self::single_request(
				$path,
				static function () {
					add_action( 'template_redirect', 'redirect_canonical' );
					DocsPress_Single_Documentation::redirect();
					return has_action( 'template_redirect', 'redirect_canonical' );
				}
			);
		};
		$this->assertTrue( (bool) $keeps_guess( '/?name=countsh&post_type=post' ), 'a post guess is not blocked by a closed doc of the same slug prefix' );
		$this->assertFalse( (bool) $keeps_guess( '/?name=countsh' ), 'a bare guess that could reach the closed doc is still blocked' );
	}

	public function test_the_manager_lists_creates_and_duplicates_flat_collections_under_their_logical_documentation() {
		$root       = self::doc( 'Manager Flat Manual' );
		$collection = self::doc( 'Manager Flat Existing', $root );
		$admin      = self::user( 'administrator' );
		self::single_setting( $root );

		list( $status, $data ) = self::rest( 'GET', '/tree', array(), $admin );
		$this->assertSame( 200, $status, 'the manager tree loads' );
		$docs = array_column( $data['docs'], null, 'id' );
		$this->assertSame( $root, $data['single_documentation'], 'the manager opens with the selected documentation' );
		$this->assertTrue( ! isset( $docs[ $collection ] ), 'the flat collection is not a separate documentation' );
		$this->assertSame( array( $collection ), wp_list_pluck( $docs[ $root ]['collections'], 'id' ), 'the selected documentation lists the flat collection' );

		list( $status, $created ) = self::rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'Manager Flat New', 'parent' => $root, 'request_id' => 'flat-create-fixture' ), $admin );
		$this->assertSame( 200, $status, 'the manager creates a collection' );
		$new = $created['id'] ?? 0;
		$this->assertSame( 0, wp_get_post_parent_id( $new ), 'the new collection is physically at the root' );
		$this->assertSame( (string) $root, get_post_meta( $new, '_docspress_previous_parent', true ), 'the new collection is attached to the original documentation for restore' );

		list( $status, $copy ) = self::rest( 'POST', '/duplicate', array( 'id' => $collection, 'request_id' => 'flat-copy-fixture' ), $admin );
		$this->assertSame( 200, $status, 'the manager duplicates a collection' );
		$copy_id = $copy['id'] ?? 0;
		$this->assertSame( 0, wp_get_post_parent_id( $copy_id ), 'the copied collection is physically at the root' );
		self::single_setting( 0 );
		$this->assertSame( $root, wp_get_post_parent_id( $new ), 'the newly created collection is restored too' );
		$this->assertSame( $root, wp_get_post_parent_id( $copy_id ), 'the copied collection is restored too' );
	}

	public function test_disable_restores_interrupted_enables_and_switches_across_all_recorded_parents() {
		$first  = self::doc( 'Interrupted Switch First' );
		$second = self::doc( 'Interrupted Switch Second' );
		$a      = self::doc( 'Interrupted Switch A', $first );
		$b      = self::doc( 'Interrupted Switch B', $second );

		foreach ( array( 0, $first ) as $previous ) {
			self::single_setting( $previous );
			foreach ( array( $a => $first, $b => $second ) as $collection => $parent ) {
				if ( ! get_post_meta( $collection, '_docspress_previous_parent', true ) ) {
					add_post_meta( $collection, '_docspress_previous_parent', $parent );
					wp_update_post( array( 'ID' => $collection, 'post_parent' => 0 ) );
				}
			}

			for ( $attempt = 0; $attempt < 2; ++$attempt ) {
				self::single_setting( 0 );
				$this->assertSame( $first, wp_get_post_parent_id( $a ), 'disable restores the first hierarchy' );
				$this->assertSame( $second, wp_get_post_parent_id( $b ), 'disable restores the second hierarchy' );
				$this->assertSame( array(), get_post_meta( $b, '_docspress_previous_parent', false ), 'disable clears the second restore marker' );
			}
		}

		self::single_setting( $first );
		self::single_setting( $second );
		self::single_setting( $second );
		$this->assertSame( $first, wp_get_post_parent_id( $a ), 'a completed switch restores the first hierarchy' );
		$this->assertSame( 0, wp_get_post_parent_id( $b ), 'a completed switch moves the new collection to the root' );
		self::single_setting( 0 );
		$this->assertSame( $second, wp_get_post_parent_id( $b ), 'disable restores the switched collection' );
	}

	public function test_a_manager_write_uses_the_committed_selection_even_with_an_older_option_in_memory() {
		$root = self::doc( 'Stale Manager Manual' );
		$admin = self::user( 'administrator' );
		self::single_setting( $root );
		$cached = get_option( 'docspress_v3_settings' );
		self::single_setting( 0 );

		$stale = static fn () => $cached;
		add_filter( 'pre_option_docspress_v3_settings', $stale );
		try {
			list( $status, $data ) = self::rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'Stale Manager Collection', 'parent' => $root, 'request_id' => 'stale-manager-fixture' ), $admin );
			$this->assertSame( 200, $status, 'the manager creates the collection after disable' );
			$this->assertSame( $root, wp_get_post_parent_id( $data['id'] ?? 0 ), 'the collection stays under the documentation' );
		} finally {
			remove_filter( 'pre_option_docspress_v3_settings', $stale );
		}
	}

	public function test_a_duplicate_collection_cannot_take_the_original_collection_legacy_url() {
		$root = self::doc( 'Legacy Owner Manual' );
		$old  = self::doc( 'Legacy Owner Start', $root );
		self::single_setting( $root );
		$new  = self::doc( 'Legacy Owner Start', $root );

		$this->assertSame( home_url( '/docs/legacy-owner-start-2/' ), get_permalink( $new ), 'the second collection uses a different root URL' );
		$this->assertSame( array( 301, get_permalink( $old ) ), self::single_redirect( '/docs/legacy-owner-manual/legacy-owner-start/' ), 'the old URL redirects to its original owner' );
	}

	public function test_the_anonymous_sidebar_hides_shared_placements_from_private_collections() {
		$root    = self::doc( 'Shared Placement Manual' );
		$public  = self::doc( 'Shared Placement Public', $root );
		$private = self::doc( 'Shared Placement Private', $root, 0, 'private' );
		$article = self::doc( 'Visible Placement Anchor', $public );
		$shared  = self::doc( 'Private Placement Target', $private );
		update_post_meta( $shared, DocsPress_Collection_Items::SHARED_META, '1' );
		wp_insert_post( array(
			'post_type' => DocsPress_Collection_Items::POST_TYPE, 'post_status' => 'publish',
			'post_title' => 'Private Placement Label', 'post_parent' => $public,
			'meta_input' => array(
				DocsPress_Collection_Items::KIND_META => 'shared',
				DocsPress_Collection_Items::ARTICLE_META => $shared,
			),
		) );
		self::single_setting( $root );
		$sidebar = DocsPress_Help_Center_View::sidebar( DocsPress_Help_Center::context_for_post( $article ) );

		$this->assertTrue( str_contains( $sidebar, 'Visible Placement Anchor' ), 'the public collection is rendered' );
		$this->assertTrue( ! str_contains( $sidebar, 'Private Placement Label' ), 'the private shared placement is absent' );
		$this->assertTrue( ! str_contains( $sidebar, get_permalink( $shared ) ), 'the private article link is absent' );
	}

	public function test_core_parent_edits_cannot_create_a_logical_cycle_or_discard_a_failed_restore() {
		$root = self::doc( 'Cycle Manual' );
		$collection = self::doc( 'Cycle Collection', $root );
		$article = self::doc( 'Cycle Article', $collection );
		self::single_setting( $root );

		wp_update_post( array( 'ID' => $root, 'post_parent' => $article ) );
		$this->assertSame( 0, wp_get_post_parent_id( $root ), 'the documentation stays at the root' );

		$reject = static fn ( $parent, $id ) => $collection === $id ? 0 : $parent;
		add_filter( 'wp_insert_post_parent', $reject, 20, 2 );
		try {
			self::single_setting( 0 );
			$this->assertSame( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'WordPress silently declining the move retains restore data' );
		} finally {
			remove_filter( 'wp_insert_post_parent', $reject, 20 );
		}
		self::single_setting( 0 );
		$this->assertSame( $root, wp_get_post_parent_id( $collection ), 'disable can finish after the rejected move' );
	}

	public function test_deleting_selected_documentation_disables_the_mode_and_preserves_collection_navigation() {
		$root = self::doc( 'Deleted Manual' );
		$other = self::doc( 'Deleted Manual Collection' );
		$collection = self::doc( 'Deleted Manual Collection', $root );
		$article = self::doc( 'Deleted Manual Article', $collection );
		self::single_setting( $root );
		wp_delete_post( $root, true );

		$this->assertSame( 0, DocsPress_Single_Documentation::id(), 'the deleted documentation is no longer selected' );
		$this->assertSame( $collection, wp_get_post_parent_id( $article ), 'the article keeps its collection' );
		$this->assertTrue( in_array( $collection, DocsPress_Help_Center::get_documentation_ids(), true ), 'the former collection is publicly listed at the root' );
		$this->assertSame( $other, url_to_postid( home_url( '/docs/deleted-manual-collection/' ) ), 'deletion cannot take another documentation URL' );
		$this->assertSame( $collection, url_to_postid( home_url( '/docs/deleted-manual-collection-2/' ) ), 'the promoted collection keeps its unique root URL' );
	}

	public function test_deleting_a_flat_collection_keeps_its_articles_in_the_surviving_documentation() {
		$root = self::doc( 'Deleted Collection Manual' );
		$collection = self::doc( 'Deleted Collection', $root );
		$article = self::doc( 'Deleted Collection Article', $collection );
		self::single_setting( $root );
		wp_delete_post( $collection, true );

		$this->assertSame( $root, DocsPress_Single_Documentation::parent_id( get_post( $article ) ), 'the surviving docs still belong to the documentation' );
		self::single_setting( 0 );
		$this->assertSame( $root, wp_get_post_parent_id( $article ), 'disable restores the surviving docs under their documentation' );
	}

	public function test_untrashing_after_disable_recovers_the_original_slug_following_a_root_collision() {
		$root = self::doc( 'Trashed Collision Manual' );
		self::doc( 'Trashed Collision Start' );
		$collection = self::doc( 'Trashed Collision Start', $root );
		$original = get_permalink( $collection );
		self::single_setting( $root );
		wp_trash_post( $collection );
		$this->assertSame( 'trashed-collision-start-2', get_post_meta( $collection, '_wp_desired_post_slug', true ), 'WordPress remembers the flat slug while trashed' );
		self::single_setting( 0 );
		wp_untrash_post( $collection );
		wp_publish_post( $collection );

		$this->assertSame( $original, get_permalink( $collection ), 'the original nested URL is recovered' );
	}

	public function test_deactivation_reactivation_and_uninstall_preserve_the_hierarchy_for_a_rollback() {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$root = self::doc( 'Rollback Manual' );
		$collection = self::doc( 'Rollback Collection', $root );
		$original = get_permalink( $collection );
		self::single_setting( $root );

		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			deactivate_plugins( 'docspress/docspress.php' );
			$this->assertSame( $original, get_permalink( $collection ), 'deactivation restores the nested URL' );
			$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'deactivation keeps the selection for next activation' );
		}

		for ( $attempt = 0; $attempt < 2; ++$attempt ) {
			$this->assertSame( null, activate_plugin( 'docspress/docspress.php' ), 'WordPress can activate the plugin again' );
			$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'activation re-applies the flat layout' );
		}

		unregister_post_type( 'docs' );
		try {
			uninstall_plugin( 'docspress/docspress.php' );
			include WP_PLUGIN_DIR . '/docspress/uninstall.php';
			$this->assertTrue( ! post_type_exists( 'docs' ), 'uninstall leaves the inactive post type unregistered' );
		} finally {
			docspress()->register_post_type();
		}
		$this->assertSame( $original, get_permalink( $collection ), 'uninstall restores the nested URL' );
		$this->assertSame( array(), get_post_meta( $collection, '_docspress_previous_parent', false ), 'uninstall clears the restoration marker' );
	}

	public function test_disable_cannot_interleave_with_promotion_during_a_collection_deletion() {
		$root = self::doc( 'Promotion Race Manual' );
		$collection = self::doc( 'Promotion Race Collection', $root );
		$article = self::doc( 'Promotion Race Article', $collection );
		self::single_setting( $root );

		$disable = static function ( $meta_id, $id, $key ) use ( $article ) {
			if ( $article === $id && '_docspress_previous_parent' === $key ) {
				self::single_setting( 0 );
			}
		};
		add_action( 'added_post_meta', $disable, 10, 3 );
		try {
			$this->assertTrue( wp_delete_post( $collection, true ) instanceof WP_Post, 'the collection is deleted' );
		} finally {
			remove_action( 'added_post_meta', $disable, 10 );
		}

		$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the nested disable cannot change the selection' );
		$this->assertSame( (string) $root, get_post_meta( $article, '_docspress_previous_parent', true ), 'the promoted post has its restore record' );
		self::single_setting( 0 );
		$this->assertSame( $root, wp_get_post_parent_id( $article ), 'a later disable restores the post under the surviving documentation' );
	}

	public function test_reparenting_an_intermediate_doc_cannot_form_a_cycle_through_a_flat_collection() {
		$root = self::doc( 'Intermediate Cycle Manual' );
		$collection = self::doc( 'Intermediate Cycle Collection', $root );
		$intermediate = self::doc( 'Intermediate Cycle Other' );
		self::single_setting( $root );

		wp_update_post( array( 'ID' => $root, 'post_parent' => $intermediate ) );
		wp_update_post( array( 'ID' => $intermediate, 'post_parent' => $collection ) );
		$this->assertSame( $intermediate, wp_get_post_parent_id( $root ), 'the first edit is valid' );
		try {
			$this->assertSame( 0, wp_get_post_parent_id( $intermediate ), 'the second edit cannot create a cycle' );
			self::single_setting( 0 );
			$this->assertSame( $root, wp_get_post_parent_id( $collection ), 'disable restores the collection' );
		} finally {
			wp_update_post( array( 'ID' => $intermediate, 'post_parent' => 0 ) );
		}
	}

	public function test_collections_trashed_before_enable_recover_their_desired_slug_after_disable() {
		$root = self::doc( 'Already Trashed Manual' );
		$existing = self::doc( 'Already Trashed Start' );
		$collection = self::doc( 'Already Trashed Start', $root );
		$original = get_permalink( $collection );
		wp_trash_post( $existing );
		wp_trash_post( $collection );
		$this->assertSame( 'already-trashed-start__trashed', get_post_field( 'post_name', $collection ), 'WordPress stores a temporary trash slug' );

		self::single_setting( $root );
		self::single_setting( 0 );
		wp_untrash_post( $collection );
		wp_publish_post( $collection );
		$this->assertSame( $original, get_permalink( $collection ), 'the temporary trash suffix is never published' );
	}

	public function test_a_late_deletion_veto_preserves_the_selection_and_restore_records() {
		$root = self::doc( 'Vetoed Delete Manual' );
		$collection = self::doc( 'Vetoed Delete Collection', $root );
		self::single_setting( $root );
		$veto = static fn ( $result, $post ) => $root === $post->ID ? false : $result;
		add_filter( 'pre_delete_post', $veto, 99, 2 );
		try {
			$this->assertSame( false, wp_delete_post( $root, true ), 'the filter vetoes the deletion' );
		} finally {
			remove_filter( 'pre_delete_post', $veto, 99 );
		}

		$this->assertSame( 'publish', get_post_status( $root ), 'the selected post remains published' );
		$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the selection is unchanged' );
		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection is still flat' );
		$this->assertSame( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the restore record remains' );
	}

	public function test_a_rejected_second_article_move_rolls_back_the_first_during_collection_deletion() {
		$root = self::doc( 'Rejected Delete Manual' );
		$collection = self::doc( 'Rejected Delete Collection', $root );
		$first = self::doc( 'Rejected Delete First', $collection );
		$second = self::doc( 'Rejected Delete Second', $collection );
		self::single_setting( $root );
		$reject = static fn ( $parent, $id ) => $second === $id ? $collection : $parent;
		$handler = static fn () => static function () {
			throw new RuntimeException( 'Deletion stopped' );
		};
		add_filter( 'wp_insert_post_parent', $reject, 20, 2 );
		add_filter( 'wp_die_handler', $handler );
		try {
			try {
				$deleted = wp_delete_post( $collection, true );
			} catch ( RuntimeException $error ) {
				$this->assertSame( 'Deletion stopped', $error->getMessage(), 'the operation failed before deleting the collection' );
				$deleted = false;
			}
			$this->assertSame( false, $deleted, 'the incomplete promotion cancels deletion' );
		} finally {
			remove_filter( 'wp_insert_post_parent', $reject, 20 );
			remove_filter( 'wp_die_handler', $handler );
		}

		foreach ( array( $first, $second ) as $id ) {
			$this->assertSame( $collection, wp_get_post_parent_id( $id ), 'both articles are still in their collection' );
			$this->assertSame( array(), get_post_meta( $id, '_docspress_previous_parent' ), 'no promotion metadata survived the rollback' );
		}
		$this->assertTrue( wp_delete_post( $collection, true ) instanceof WP_Post, 'deletion succeeds when retried' );
		$this->assertSame( $root, DocsPress_Single_Documentation::parent_id( get_post( $first ) ), 'retry attaches the article to the surviving documentation' );
	}

	public function test_a_failed_switch_or_disable_leaves_the_previous_flat_hierarchy_intact() {
		$root = self::doc( 'Atomic Switch First' );
		$first = self::doc( 'Atomic Switch Collection One', $root );
		$second = self::doc( 'Atomic Switch Collection Two', $root );
		$next = self::doc( 'Atomic Switch Second' );
		$new = self::doc( 'Atomic Switch New Collection', $next );
		self::single_setting( $root );

		foreach ( array( $next => $new, 0 => $second ) as $selection => $blocked ) {
			$reject = static fn ( $parent, $id ) => $blocked === $id ? wp_get_post_parent_id( $id ) : $parent;
			add_filter( 'wp_insert_post_parent', $reject, 20, 2 );
			try {
				self::single_setting( $selection );
				$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the selection stays on the first documentation' );
				foreach ( array( $first, $second ) as $id ) {
					$this->assertSame( 0, wp_get_post_parent_id( $id ), 'both old collections remain flat' );
					$this->assertSame( (string) $root, get_post_meta( $id, '_docspress_previous_parent', true ), 'both restore records remain' );
				}
				$this->assertSame( $next, wp_get_post_parent_id( $new ), 'the new documentation remains nested' );
				$this->assertSame( array(), get_post_meta( $new, '_docspress_previous_parent' ), 'the rejected switch leaves no new restore marker' );
			} finally {
				remove_filter( 'wp_insert_post_parent', $reject, 20 );
			}
		}

		self::single_setting( $next );
		$this->assertSame( $root, wp_get_post_parent_id( $first ), 'the old collection is restored on retry' );
		$this->assertSame( 0, wp_get_post_parent_id( $new ), 'the new collection is flat on retry' );
	}

	public function test_a_collection_created_while_the_docs_lock_is_held_is_promoted_on_retry() {
		self::skip_lock_waits();
		$root = self::doc( 'Contended Insert Manual' );
		self::single_setting( $root );
		$lock = DocsPress_Lock::DOCS_WRITE_OPTION;
		$token = DocsPress_Lock::acquire( $lock );
		try {
			$collection = self::doc( 'Contended Insert Collection', $root );
			$this->assertSame( $root, wp_get_post_parent_id( $collection ), 'the insert completes under its requested parent' );
		} finally {
			DocsPress_Lock::release( $lock, '% ' . $token );
		}

		$hook = 'docspress_retry_collection';
		$args = array( get_current_blog_id(), $collection );
		$event = wp_get_scheduled_event( $hook, $args );
		$this->assertTrue( false !== $event, 'the contended insert schedules another attempt' );
		if ( $event ) {
			wp_unschedule_event( $event->timestamp, $hook, $args );
			do_action_ref_array( $hook, $args );
		}

		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the retry moves the collection to its short URL' );
		$this->assertSame( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the retry records the original parent' );
		self::single_setting( 0 );
		$this->assertSame( $root, wp_get_post_parent_id( $collection ), 'disabling restores the retried collection' );
	}

	public function test_planning_a_large_hierarchy_uses_memory_independent_of_collection_content() {
		global $wpdb;

		$root = self::doc( 'Large Layout Manual' );
		$collection = wp_insert_post(
			array(
				'post_type' => 'docs',
				'post_status' => 'publish',
				'post_parent' => $root,
				'post_title' => 'Large Layout Collection',
				'post_content' => str_repeat( 'x', 36 * 1024 ),
			)
		);
		try {
			for ( $size = 1; $size < 256; $size *= 2 ) {
				$copies = $wpdb->query( "INSERT INTO {$wpdb->posts} (post_parent, post_type, post_status, post_content, post_title, post_excerpt, to_ping, pinged, post_content_filtered) SELECT post_parent, post_type, post_status, post_content, post_title, post_excerpt, to_ping, pinged, post_content_filtered FROM {$wpdb->posts} WHERE post_parent = $root" );
				$this->assertSame( $size, $copies, 'the fixture doubles the number of large collections' );
			}
			$start = memory_get_usage();
			$operation = new DocsPress_Hierarchy_Operation();
			$this->assertTrue( $operation->promote( $root, $root ), 'the plan covers every batch' );
			$this->assertTrue( memory_get_usage() - $start < 4 * 1024 * 1024, 'planning 9 MiB of collections uses less than 4 MiB' );
		} finally {
			$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE post_parent = $root AND ID <> $collection" );
			wp_delete_post( $collection, true );
			wp_delete_post( $root, true );
		}
	}

	public function test_rejecting_the_final_delete_keeps_the_published_documentation_selected() {
		global $wpdb;

		$root = self::doc( 'Failed Delete Manual' );
		$collection = self::doc( 'Failed Delete Collection', $root );
		self::single_setting( $root );

		$table = $wpdb->posts;
		$reject = static fn ( $query ) => str_starts_with( $query, "DELETE FROM `$table`" ) && str_contains( $query, "`ID` = $root" )
			? "DELETE FROM $table WHERE 1 = 0"
			: $query;
		add_filter( 'query', $reject );
		try {
			$this->assertSame( false, wp_delete_post( $root, true ), 'the database rejects deleting the post row' );
			$this->assertSame( 'publish', get_post_status( $root ), 'the documentation stays published' );
			$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the documentation stays selected' );
			$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'short URLs stay active' );
			$this->assertSame( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the restore record survives the failed delete' );
		} finally {
			remove_filter( 'query', $reject );
			do_action( 'shutdown' );
		}
		$this->assertTrue( wp_delete_post( $root, true ) instanceof WP_Post, 'deletion succeeds when retried' );
		$this->assertSame( 0, DocsPress_Single_Documentation::id(), 'the mode is disabled after the database confirms deletion' );
	}

	public function test_the_cron_retry_keeps_a_collection_moved_to_another_documentation_before_locking() {
		global $wpdb;

		$root = self::doc( 'Retry Selected Manual' );
		$other = self::doc( 'Retry Other Manual' );
		$collection = self::doc( 'Retry Moved Collection', $root );
		self::single_setting( $root );
		$wpdb->update( $wpdb->posts, array( 'post_parent' => $root ), array( 'ID' => $collection ) );
		delete_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT );
		clean_post_cache( $collection );
		get_post( $collection );

		$moved = false;
		$edit = static function ( $sql ) use ( $wpdb, $collection, $other, &$moved ) {
			if ( ! $moved && str_starts_with( $sql, 'INSERT IGNORE' ) && str_contains( $sql, DocsPress_Lock::DOCS_WRITE_OPTION ) ) {
				$moved = true;
				$wpdb->update( $wpdb->posts, array( 'post_parent' => $other, 'post_name' => 'edited-collection' ), array( 'ID' => $collection ) );
			}
			return $sql;
		};
		add_filter( 'query', $edit );
		try {
			do_action( DocsPress_Single_Documentation::RETRY_COLLECTION, get_current_blog_id(), $collection );
		} finally {
			remove_filter( 'query', $edit );
			clean_post_cache( $collection );
		}

		$this->assertTrue( $moved, 'the edit happened before the retry acquired the lock' );
		$this->assertSame( $other, wp_get_post_parent_id( $collection ), 'the editor keeps the new parent' );
		$this->assertSame( 'edited-collection', get_post_field( 'post_name', $collection ), 'the editor keeps the new slug' );
		$this->assertSame( '', get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the retry leaves no restore record' );
	}

	private static function collection_cron_events( $collection ) {
		$events = array();
		foreach ( _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks[ DocsPress_Single_Documentation::RETRY_COLLECTION ] ?? array() as $event ) {
				if ( array_slice( $event['args'], 0, 2 ) === array( get_current_blog_id(), $collection ) ) {
					$events[ $timestamp ][] = $event['args'];
				}
			}
		}
		return $events;
	}

	private static function run_collection_cron( $collection ) {
		$events = self::collection_cron_events( $collection );
		self::assertSame( 1, array_sum( array_map( 'count', $events ) ), 'there is exactly one pending event for the collection' );
		foreach ( $events as $timestamp => $queued ) {
			foreach ( $queued as $args ) {
				wp_unschedule_event( $timestamp, DocsPress_Single_Documentation::RETRY_COLLECTION, $args );
				do_action( DocsPress_Single_Documentation::RETRY_COLLECTION, ...$args );
			}
		}
		return array_key_first( $events );
	}

	public function test_busy_collection_retries_back_off_succeed_when_the_lock_clears_and_stop_after_four_attempts() {
		self::skip_lock_waits();
		$root = self::doc( 'Busy Cron Manual' );
		self::single_setting( $root );
		$lock = DocsPress_Lock::DOCS_WRITE_OPTION;
		$token = DocsPress_Lock::acquire( $lock );
		try {
			$later = self::doc( 'Later Cron Collection', $root );
			$exhausted = self::doc( 'Exhausted Cron Collection', $root );
			$this->assertTrue( (bool) $token, 'another writer holds the lock' );
			self::run_collection_cron( $later );
			$this->assertSame( $root, wp_get_post_parent_id( $later ), 'a busy attempt leaves the collection nested' );
			wp_update_post( array( 'ID' => $later, 'post_title' => 'Updated Pending Collection' ) );

			$previous = 0;
			for ( $attempt = 0; $attempt < 4; ++$attempt ) {
				$timestamp = self::run_collection_cron( $exhausted );
				$this->assertTrue( $timestamp > $previous, 'each busy attempt schedules a longer delay' );
				$previous = $timestamp;
			}
			$this->assertSame( array(), self::collection_cron_events( $exhausted ), 'the final attempt leaves no event in the queue' );
			$this->assertSame( $root, wp_get_post_parent_id( $exhausted ), 'exhaustion leaves the collection under its original parent' );
		} finally {
			DocsPress_Lock::release( $lock, '% ' . $token );
		}
		self::run_collection_cron( $later );
		$this->assertSame( array(), self::collection_cron_events( $later ), 'successful promotion leaves no retry queued' );
		$this->assertSame( 0, wp_get_post_parent_id( $later ), 'a later attempt promotes the collection' );
		$this->assertSame( (string) $root, get_post_meta( $later, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the original parent is recorded' );
	}

	public function test_a_concurrent_editor_can_change_the_parent_at_the_moment_cron_writes() {
		self::skip_lock_waits();
		global $wpdb;

		$root = self::doc( 'Concurrent Cron Manual' );
		$other = self::doc( 'Concurrent Editor Manual' );
		self::single_setting( $root );
		$lock = DocsPress_Lock::DOCS_WRITE_OPTION;
		$token = DocsPress_Lock::acquire( $lock );
		try {
			$collection = self::doc( 'Concurrent Cron Collection', $root );
		} finally {
			DocsPress_Lock::release( $lock, '% ' . $token );
		}

		$moved = false;
		$edit = static function ( $sql ) use ( $wpdb, $collection, $other, &$moved ) {
			if ( ! $moved && str_starts_with( $sql, "UPDATE `{$wpdb->posts}`" ) && str_contains( $sql, "`ID` = $collection" ) ) {
				$moved = true;
				$wpdb->update( $wpdb->posts, array( 'post_parent' => $other, 'post_name' => 'editor-owned-slug' ), array( 'ID' => $collection ) );
				clean_post_cache( $collection );
			}
			return $sql;
		};
		add_filter( 'query', $edit );
		try {
			self::run_collection_cron( $collection );
		} finally {
			remove_filter( 'query', $edit );
		}

		$this->assertTrue( $moved, 'the editor changed the collection just before cron wrote' );
		$this->assertSame( $other, wp_get_post_parent_id( $collection ), 'the editor keeps the new parent' );
		$this->assertSame( 'editor-owned-slug', get_post_field( 'post_name', $collection ), 'the editor keeps the new slug' );
		$this->assertSame( '', get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the lost race leaves no tentative restore record' );
		self::run_collection_cron( $collection );
		$this->assertSame( array(), self::collection_cron_events( $collection ), 'rechecking the edited collection settles the retry' );
	}

	public function test_a_failed_shutdown_lookup_cannot_confirm_deletion_of_the_selected_documentation() {
		global $wpdb;

		$root = self::doc( 'Unconfirmed Deletion Manual' );
		$collection = self::doc( 'Unconfirmed Deletion Collection', $root );
		self::single_setting( $root );
		$table = $wpdb->posts;
		$reject_delete = static fn ( $sql ) => str_starts_with( $sql, "DELETE FROM `$table`" ) && str_contains( $sql, "`ID` = $root" )
			? "DELETE FROM $table WHERE 1 = 0"
			: $sql;
		add_filter( 'query', $reject_delete );
		try {
			$this->assertSame( false, wp_delete_post( $root, true ), 'the database rejects the delete' );
		} finally {
			remove_filter( 'query', $reject_delete );
		}

		$lookups = 0;
		$reject_lookup = static function ( $sql ) use ( $table, $root, &$lookups ) {
			if ( preg_match( "/^SELECT (?:\\*|ID) FROM $table WHERE ID = $root(?: |$)/i", $sql ) ) {
				++$lookups;
				return 'SELECT ID FROM missing_docs_deletion_table';
			}
			return $sql;
		};
		$suppressed = $wpdb->suppress_errors();
		add_filter( 'query', $reject_lookup );
		try {
			do_action( 'shutdown' );
		} finally {
			remove_filter( 'query', $reject_lookup );
			$wpdb->suppress_errors( $suppressed );
		}
		$this->assertTrue( $lookups > 0, 'the database rejected the deletion confirmation query' );
		$this->assertSame( 'publish', get_post_status( $root ), 'the selected documentation still exists' );
		$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the selection stays enabled' );
		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection keeps its flat URL' );
		$this->assertSame( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the original parent remains recorded' );
	}

	public function test_rejecting_the_selection_reset_preserves_the_selected_documentation_and_short_urls() {
		global $wpdb;

		$root = self::doc( 'Rejected Reset Manual' );
		$collection = self::doc( 'Rejected Reset Collection', $root );
		self::single_setting( $root );

		$table = $wpdb->options;
		$reject = static fn ( $query ) => str_starts_with( $query, "UPDATE `$table`" ) && str_contains( $query, "'docspress_v3_settings'" )
			? "UPDATE $table SET option_value = option_value WHERE 1 = 0"
			: $query;
		$die = static fn () => static function ( $message ) {
			throw new RuntimeException( $message );
		};
		add_filter( 'query', $reject );
		add_filter( 'wp_die_handler', $die );
		try {
			try {
				$deleted = wp_delete_post( $root, true );
			} catch ( RuntimeException $error ) {
				$deleted = false;
			}
			$this->assertSame( false, $deleted, 'the delete reports failure' );
			$this->assertSame( 'publish', get_post_status( $root ), 'the selected documentation still exists' );
			$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the selection still points to a live post' );
			$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection keeps its short URL' );
			$this->assertSame( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the original parent is retained' );
		} finally {
			remove_filter( 'query', $reject );
			remove_filter( 'wp_die_handler', $die );
		}
	}

	public function test_a_collection_trashed_just_before_the_cron_write_keeps_its_desired_slug() {
		self::skip_lock_waits();
		global $wpdb;

		$root = self::doc( 'Cron Trash Manual' );
		self::single_setting( $root );
		$lock = DocsPress_Lock::DOCS_WRITE_OPTION;
		$token = DocsPress_Lock::acquire( $lock );
		try {
			$collection = self::doc( 'Cron Trash Collection', $root );
		} finally {
			DocsPress_Lock::release( $lock, '% ' . $token );
		}

		$trashed = false;
		$trash = static function ( $sql ) use ( $wpdb, $collection, &$trashed ) {
			if ( ! $trashed && str_starts_with( $sql, "UPDATE `{$wpdb->posts}`" ) && str_contains( $sql, "`ID` = $collection" ) ) {
				$trashed = true;
				wp_trash_post( $collection );
			}
			return $sql;
		};
		add_filter( 'query', $trash );
		try {
			self::run_collection_cron( $collection );
		} finally {
			remove_filter( 'query', $trash );
		}
		$this->assertTrue( $trashed, 'trash took place just before the background write' );
		$this->assertSame( 'trash', get_post_status( $collection ), 'the trash status survives the lost race' );
		$this->assertSame( 'cron-trash-collection', get_post_meta( $collection, '_wp_desired_post_slug', true ), 'WordPress keeps the slug recorded during trash' );
		self::run_collection_cron( $collection );
		wp_untrash_post( $collection );
		$this->assertSame( 'cron-trash-collection', get_post_field( 'post_name', $collection ), 'the restored collection does not get the trash suffix' );
	}

	public function test_a_concurrent_save_cannot_queue_a_second_retry_for_the_same_collection() {
		self::skip_lock_waits();
		$root = self::doc( 'Retry Scheduling Manual' );
		self::single_setting( $root );
		$lock = DocsPress_Lock::DOCS_WRITE_OPTION;
		$token = DocsPress_Lock::acquire( $lock );
		$collection = self::doc( 'Retry Scheduling Collection', $root );
		$edited = false;
		$edit = static function ( $pre, $event ) use ( $collection, &$edited ) {
			if ( ! $edited && DocsPress_Single_Documentation::RETRY_COLLECTION === $event->hook ) {
				$edited = true;
				wp_update_post( array( 'ID' => $collection, 'post_title' => 'Edited while scheduling' ) );
			}
			return $pre;
		};
		add_filter( 'pre_schedule_event', $edit, 10, 2 );
		try {
			self::run_collection_cron( $collection );
		} finally {
			remove_filter( 'pre_schedule_event', $edit, 10 );
			DocsPress_Lock::release( $lock, '% ' . $token );
		}
		$this->assertTrue( $edited, 'WordPress saved the collection between inspecting and writing the schedule' );
		$this->assertSame( 1, array_sum( array_map( 'count', self::collection_cron_events( $collection ) ) ), 'a single retry is pending' );
		self::run_collection_cron( $collection );
		$this->assertSame( 'Edited while scheduling', get_the_title( $collection ), 'the pending retry preserves the edit' );
		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the pending retry promotes the collection' );
	}

	public function test_an_unconfirmed_delete_keeps_the_selection_when_the_settings_table_refuses_writes() {
		global $wpdb;

		$root = self::doc( 'Delete Rollback Manual' );
		$collection = self::doc( 'Delete Rollback Collection', $root );
		self::single_setting( $root );
		$reject_delete = static fn ( $sql ) => str_starts_with( $sql, "DELETE FROM `{$wpdb->posts}`" ) && str_contains( $sql, "`ID` = $root" )
			? "DELETE FROM {$wpdb->posts} WHERE 1 = 0"
			: $sql;
		add_filter( 'query', $reject_delete );
		try {
			$this->assertSame( false, wp_delete_post( $root, true ), 'the database rejects the delete' );
		} finally {
			remove_filter( 'query', $reject_delete );
		}

		$reject_setting = static fn ( $sql ) => str_starts_with( $sql, "UPDATE `{$wpdb->options}`" ) && str_contains( $sql, "'docspress_v3_settings'" )
			? "UPDATE {$wpdb->options} SET option_value = option_value WHERE 1 = 0"
			: $sql;
		$die = static fn () => static function ( $message ) {
			throw new RuntimeException( $message );
		};
		add_filter( 'wp_die_handler', $die );
		add_filter( 'query', $reject_setting );
		try {
			do_action( 'shutdown' );
		} catch ( RuntimeException $error ) {
			$this->assertTrue( str_contains( $error->getMessage(), 'could not be restored' ), 'the settings write failed' );
		} finally {
			remove_filter( 'query', $reject_setting );
			remove_filter( 'wp_die_handler', $die );
		}
		$this->assertSame( $root, (int) ( get_option( 'docspress_v3_settings' )['single_documentation_id'] ?? 0 ), 'stored selection was never cleared' );
		$this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the existing documentation remains selected' );
		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'short URLs stay active' );
	}

	public function test_a_failed_final_settings_write_lets_wordpress_finish_deleting_the_selected_documentation() {
		global $wpdb;

		$root = self::doc( 'Confirmed Delete Manual' );
		$collection = self::doc( 'Confirmed Delete Collection', $root );
		$archive = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'New docs archive' ) );
		self::single_setting( $root );

		$writes = 0;
		$reject_final_write = static function ( $sql ) use ( $wpdb, &$writes ) {
			if ( str_starts_with( $sql, "UPDATE `{$wpdb->options}`" ) && str_contains( $sql, "'docspress_v3_settings'" ) && ++$writes > 1 ) {
				return "UPDATE {$wpdb->options} SET option_value = option_value WHERE 1 = 0";
			}
			return $sql;
		};
		$completed = false;
		$after_delete = static function ( $id ) use ( $root, &$completed ) {
			$completed = $root === $id;
		};
		$die = static fn () => static function ( $message ) {
			throw new RuntimeException( $message );
		};
		add_filter( 'query', $reject_final_write );
		add_filter( 'wp_die_handler', $die );
		add_action( 'after_delete_post', $after_delete );
		try {
			try {
				$deleted = wp_delete_post( $root, true );
			} catch ( RuntimeException $error ) {
				$deleted = false;
			}
			$this->assertTrue( $deleted instanceof WP_Post, 'the successful deletion is reported to WordPress' );
			$this->assertTrue( $completed, 'the rest of the WordPress deletion path runs' );
			$this->assertSame( 2, $writes, 'the initial marker write succeeds but the final reset is refused' );
		} finally {
			remove_filter( 'query', $reject_final_write );
			remove_filter( 'wp_die_handler', $die );
			remove_action( 'after_delete_post', $after_delete );
		}
		$this->assertSame( null, get_post( $root ), 'the database committed the delete' );
		$this->assertSame( 0, DocsPress_Single_Documentation::id(), 'the deleted documentation is no longer selected' );
		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the surviving collection stays at the root' );
		list( $status ) = self::rest( 'PATCH', '/settings/documentation', array( 'values' => array( 'docs_page_id' => $archive ) ), 1 );
		$this->assertSame( 200, $status, 'the archive page can be updated afterwards' );
		$this->assertSame( 0, (int) get_option( 'docspress_v3_settings' )['single_documentation_id'], 'the unrelated save clears the obsolete selection' );
	}

	public function test_a_leftover_expired_scheduling_lock_does_not_drop_the_collection_retry() {
		self::skip_lock_waits();
		$root = self::doc( 'Expired Retry Lock Manual' );
		self::single_setting( $root );
		$lock = DocsPress_Lock::DOCS_WRITE_OPTION;
		$token = DocsPress_Lock::acquire( $lock );
		$collection = self::doc( 'Expired Retry Lock Collection', $root );
		try {
			add_option( 'docspress_collection_retry_' . $collection, ( time() - 31 ) . ' expired-token', '', false );
			self::run_collection_cron( $collection );
			$this->assertSame( 1, array_sum( array_map( 'count', self::collection_cron_events( $collection ) ) ), 'the abandoned scheduling lock is replaced and the next retry queued' );
		} finally {
			DocsPress_Lock::release( $lock, '% ' . $token );
		}
		if ( self::collection_cron_events( $collection ) ) {
			self::run_collection_cron( $collection );
		}
		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection is promoted without another save' );
	}

	public function test_cleaning_a_deleted_selection_cannot_overwrite_a_concurrent_layout_change() {
		$this->assert_cleanup_rejects_a_concurrent_layout_change( false );
	}

	public function test_explicitly_clearing_a_deleted_selection_cannot_overwrite_a_concurrent_layout_change() {
		$this->assert_cleanup_rejects_a_concurrent_layout_change( true );
	}

	private function assert_cleanup_rejects_a_concurrent_layout_change( $explicit_off ) {
		global $wpdb;

		$removed = self::doc( 'Deleted selection cleanup manual' );
		$replacement = self::doc( 'Concurrent selection manual' );
		$collection = self::doc( 'Concurrent selection collection', $replacement );
		$archive = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Concurrent archive' ) );
		self::single_setting( $removed );
		$writes = 0;
		$reject_final_write = static function ( $sql ) use ( $wpdb, &$writes ) {
			if ( str_starts_with( $sql, "UPDATE `{$wpdb->options}`" ) && str_contains( $sql, "'docspress_v3_settings'" ) && ++$writes > 1 ) {
				return "UPDATE {$wpdb->options} SET option_value = option_value WHERE 1 = 0";
			}
			return $sql;
		};
		add_filter( 'query', $reject_final_write );
		try {
			$this->assertTrue( wp_delete_post( $removed, true ) instanceof WP_Post, 'the old documentation was removed before the failed reset' );
		} finally {
			remove_filter( 'query', $reject_final_write );
		}

		$attempted = false;
		$selected = false;
		$overlap = static function ( $sql ) use ( $wpdb, $replacement, &$attempted, &$selected ) {
			if ( ! $attempted && str_starts_with( $sql, "UPDATE `{$wpdb->options}`" ) && str_contains( $sql, "'docspress_v3_settings'" ) ) {
				$attempted = true;
				$lock = DocsPress_Lock::DOCS_WRITE_OPTION;
				$competing_token = DocsPress_Lock::acquire( $lock, 0 );
				if ( $competing_token ) {
					DocsPress_Lock::release( $lock, '% ' . $competing_token );
					self::single_setting( $replacement );
					$selected = $replacement === DocsPress_Single_Documentation::id();
				}
			}
			return $sql;
		};
		$values = array( 'values' => array( 'docs_page_id' => $archive ) );
		if ( $explicit_off ) {
			$values['values']['single_documentation_id'] = 0;
			$values['expected_layout'] = 0;
		}
		add_filter( 'query', $overlap );
		try {
			list( $status ) = self::rest( 'PATCH', '/settings/documentation', $values, 1 );
		} finally {
			remove_filter( 'query', $overlap );
		}
		$this->assertSame( 200, $status, 'the archive page saves' );
		$this->assertTrue( $attempted, 'another writer tried to change the layout before the cleanup was committed' );
		$this->assertSame( false, $selected, 'the competing layout write waits for cleanup' );
		$this->assertSame( $replacement, wp_get_post_parent_id( $collection ), 'the rejected layout write leaves its collection in place' );
		self::single_setting( $replacement );
		$this->assertSame( $replacement, DocsPress_Single_Documentation::id(), 'the layout can be enabled after cleanup' );
		$this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection is flat only after that selection commits' );
	}
}
