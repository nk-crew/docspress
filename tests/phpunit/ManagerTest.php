<?php
/**
 * Manager REST routes.
 *
 * @package docspress
 */

// phpcs:disable

class ManagerTest extends DocsPress_TestCase {
	public function test_a_2_x_tree_keeps_its_order_and_article_urls_when_the_manager_lists_it() {
		$documentation = self::doc( 'Legacy Product', 0, 50 );
		$c1      = self::doc( 'Legacy Start', $documentation, 2 );
		$c2      = self::doc( 'Legacy Guides', $documentation, 1 );
		$a2      = self::doc( 'Second', $c1, 2 );
		$a1      = self::doc( 'First', $c1, 1 );
		$nested  = self::doc( 'Deep child', $a1, 1 );
		$before  = array_map( 'get_permalink', array( $a1, $a2, $nested ) );

		list( $status, $data ) = self::rest( 'GET', "/documentation/$documentation", array(), self::ADMIN_ID );
		$this->assertSame( 200, $status, 'documentation listing status' );
		$this->assertSame( array( 'Legacy Guides', 'Legacy Start' ), wp_list_pluck( $data['collections'], 'title' ), 'collections follow menu_order' );
		$this->assertSame( array( 'First', 'Deep child', 'Second' ), self::rows( $documentation, $c1, self::ADMIN_ID ), 'articles follow menu_order, nested ones under their parent' );
		$this->assertSame( 1, $data['collections'][1]['items'][1]['depth'], 'nested 2.x article keeps its depth' );
		$this->assertSame( home_url( '/docs/legacy-product/legacy-start/first/deep-child/' ), $before[2], 'nested article URL' );
		$this->assertSame( $before, array_map( 'get_permalink', array( $a1, $a2, $nested ) ), 'URLs did not change' );
	}

	public function test_docs_collections_and_articles_are_created_once_per_request_id() {
		list( $status, $documentation ) = self::rest( 'POST', '/docs', array( 'kind' => 'documentation', 'title' => 'Created Documentation', 'request_id' => 'req-documentation-0001' ), self::ADMIN_ID );
		$this->assertSame( 200, $status, 'create documentation' );
		$this->assertSame( 'publish', get_post_status( $documentation['id'] ), 'documentation is published' );

		list( , $collection ) = self::rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'Created Collection', 'parent' => $documentation['id'] ), self::ADMIN_ID );
		list( , $first )      = self::rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => 'Created Article', 'parent' => $collection['id'], 'request_id' => 'req-article-0001' ), self::ADMIN_ID );
		list( , $again )      = self::rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => 'Created Article', 'parent' => $collection['id'], 'request_id' => 'req-article-0001' ), self::ADMIN_ID );

		$this->assertSame( true, $first['created'], 'first request creates' );
		$this->assertSame( false, $again['created'], 'repeated request does not create' );
		$this->assertSame( $first['id'], $again['id'], 'repeated request returns the same article' );
		$this->assertSame( 'draft', get_post_status( $first['id'] ), 'new article is a draft' );
		$this->assertSame( array( 'Created Article' ), self::rows( $documentation['id'], $collection['id'], self::ADMIN_ID ), 'one article in the collection' );

		list( $status ) = self::rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'Nowhere', 'parent' => $first['id'] ), self::ADMIN_ID );
		$this->assertSame( 400, $status, 'a collection cannot go under an article' );

		list( $status ) = self::rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => '  ', 'parent' => $collection['id'] ), self::ADMIN_ID );
		$this->assertSame( 400, $status, 'an empty title is refused' );
	}

	public function test_a_shared_article_shows_in_two_docs_and_the_library_says_where() {
		$p1      = self::doc( 'Share One' );
		$c1      = self::doc( 'Help One', $p1 );
		$p2      = self::doc( 'Share Two' );
		$c2      = self::doc( 'Help Two', $p2 );
		$article = self::doc( 'Licenses', $c1 );
		$url     = get_permalink( $article );

		list( $status ) = self::rest( 'POST', '/share', array( 'id' => $article ), self::ADMIN_ID );
		$this->assertSame( 200, $status, 'make shared' );
		$this->assertSame( $url, get_permalink( $article ), 'making shared keeps the URL' );

		list( $status ) = self::rest( 'POST', '/share', array( 'id' => $c1 ), self::ADMIN_ID );
		$this->assertSame( 400, $status, 'a collection cannot become shared' );

		self::doc( 'Before', $c2, 5 );
		self::doc( 'After', $c2, 9 );
		list( , $placed ) = self::rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $c2, 'article' => $article, 'title' => 'Licensing' ), self::ADMIN_ID );
		list( , $again )  = self::rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $c2, 'article' => $article ), self::ADMIN_ID );
		$this->assertSame( $placed['id'], $again['id'], 'placing it twice in one collection keeps one placement' );

		list( $status ) = self::rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $c1, 'article' => $article ), self::ADMIN_ID );
		$this->assertSame( 409, $status, 'its own collection already holds it' );

		$this->assertSame( array( 'Before', 'After', 'Licensing' ), self::rows( $p2, $c2, self::ADMIN_ID ), 'second documentation lists it last, with its own title' );

		list( , $library ) = self::rest( 'GET', '/shared', array(), self::ADMIN_ID );
		$entry             = wp_list_filter( $library, array( 'id' => $article ) );
		$entry             = reset( $entry );
		$this->assertSame(
			array( 'Share One › Help One', 'Share Two › Help Two' ),
			array_map(
				function ( $place ) {
					return $place['documentation']['title'] . ' › ' . $place['collection']['title'];
				},
				$entry['places']
			),
			'where shown'
		);

		list( , $new_shared ) = self::rest( 'POST', '/docs', array( 'kind' => 'shared', 'title' => 'Refunds' ), self::ADMIN_ID );
		$this->assertSame( 0, wp_get_post_parent_id( $new_shared['id'] ), 'a new shared article sits in the library' );
		list( , $tree ) = self::rest( 'GET', '/tree', array(), self::ADMIN_ID );
		$this->assertTrue( ! in_array( 'Refunds', wp_list_pluck( $tree['docs'], 'title' ), true ), 'the library article is not a documentation' );
		$this->assertTrue( in_array( $new_shared['id'], DocsPress_Collection_Items::get_shared_root_ids(), true ), 'the docs home can skip it' );
	}

	public function test_links_accept_full_or_site_addresses_and_refuse_the_rest() {
		$documentation    = self::doc( 'Link Documentation' );
		$collection = self::doc( 'Link Collection', $documentation );

		foreach ( array( 'https://example.com/changelog', 'http://localhost:8080/x', '/changelog/' ) as $url ) {
			list( $status ) = self::rest( 'POST', '/items', array( 'kind' => 'link', 'collection' => $collection, 'title' => 'Changelog', 'url' => $url ), self::ADMIN_ID );
			$this->assertSame( 200, $status, "accepts $url" );
		}

		foreach ( array( 'javascript:alert(1)', 'example.com', 'ftp://example.com/file', 'https://', '//evil.test/x', 'https://exa mple.com', '' ) as $url ) {
			list( $status, $data ) = self::rest( 'POST', '/items', array( 'kind' => 'link', 'collection' => $collection, 'title' => 'Bad', 'url' => $url ), self::ADMIN_ID );
			$this->assertSame( 400, $status, "refuses '$url'" );
		}

		$this->assertSame( 'docspress_invalid_url', $data['code'], 'error code for a bad address' );
		$this->assertSame( array( 'Changelog', 'Changelog', 'Changelog' ), self::rows( $documentation, $collection, self::ADMIN_ID ), 'only valid links were added' );
	}

	public function test_a_move_to_another_documentation_can_be_undone_and_repeating_it_changes_nothing() {
		$p1  = self::doc( 'Move One' );
		$c1  = self::doc( 'Move Col One', $p1 );
		$p2  = self::doc( 'Move Two' );
		$c2  = self::doc( 'Move Col Two', $p2 );
		$a   = self::doc( 'Alpha', $c1, 1 );
		$b   = self::doc( 'Bravo', $c1, 2 );
		$c   = self::doc( 'Charlie', $c1, 3 );
		$x   = self::doc( 'Xray', $c2, 1 );
		$url = get_permalink( $b );

		$move           = array( 'id' => $b, 'parent' => $c2, 'before' => $x, 'from' => $c1 );
		list( , $done ) = self::rest( 'POST', '/move', $move, self::ADMIN_ID );
		$this->assertSame( array( 'Bravo', 'Xray' ), self::rows( $p2, $c2, self::ADMIN_ID ), 'moved before Xray' );
		$this->assertSame( array( 'Alpha', 'Charlie' ), self::rows( $p1, $c1, self::ADMIN_ID ), 'left its old collection' );

		list( $status ) = self::rest( 'POST', '/move', $move, self::ADMIN_ID );
		$this->assertSame( 200, $status, 'repeating the move is accepted' );
		$this->assertSame( array( 'Bravo', 'Xray' ), self::rows( $p2, $c2, self::ADMIN_ID ), 'repeating the move changes nothing' );

		self::rest( 'POST', '/move', $done['undo'], self::ADMIN_ID );
		$this->assertSame( array( 'Alpha', 'Bravo', 'Charlie' ), self::rows( $p1, $c1, self::ADMIN_ID ), 'undo puts it back in its place' );
		$this->assertSame( $url, get_permalink( $b ), 'undo restores the URL' );
	}

	public function test_moving_a_row_up_or_down_inside_its_collection_reorders_it_and_undo_puts_it_back() {
		$documentation = self::doc( 'Reorder Documentation' );
		$col     = self::doc( 'Reorder Col', $documentation );
		$a       = self::doc( 'Ant', $col, 0 );
		$b       = self::doc( 'Bee', $col, 1 );
		$c       = self::doc( 'Cat', $col, 2 );

		list( , $up ) = self::rest( 'POST', '/move', array( 'id' => $c, 'parent' => $col, 'before' => $b, 'from' => $col ), self::ADMIN_ID );
		$this->assertSame( array( 'Ant', 'Cat', 'Bee' ), self::rows( $documentation, $col, self::ADMIN_ID ), 'Cat moved up one' );

		self::rest( 'POST', '/move', $up['undo'], self::ADMIN_ID );
		$this->assertSame( array( 'Ant', 'Bee', 'Cat' ), self::rows( $documentation, $col, self::ADMIN_ID ), 'undo puts Cat back last' );

		self::rest( 'POST', '/move', array( 'id' => $a, 'parent' => $col, 'after' => $b, 'from' => $col ), self::ADMIN_ID );
		$this->assertSame( array( 'Bee', 'Ant', 'Cat' ), self::rows( $documentation, $col, self::ADMIN_ID ), 'Ant moved down one' );
	}

	public function test_a_move_keeps_html_a_mover_may_not_write() {
		$documentation = self::doc( 'Keep Documentation' );
		$from          = self::doc( 'Keep From', $documentation );
		$to            = self::doc( 'Keep To', $documentation );
		$article       = self::doc( 'Keep Article', $from, 0 );
		$content       = '<iframe src="https://video.example/1"></iframe><p>C:\\\\ok & "more"</p>';
		wp_set_current_user( self::ADMIN_ID );
		kses_init();
		wp_update_post( wp_slash( array( 'ID' => $article, 'post_content' => $content, 'post_title' => 'Keep \\\\ Article' ) ) );
		wp_set_current_user( 0 );
		kses_init();
		$this->assertSame( $content, get_post( $article )->post_content );

		add_role( 'test-mover', 'Mover', array( 'read' => true, 'edit_docs' => true, 'edit_published_docs' => true, 'edit_others_docs' => true ) );
		$mover = self::user( 'test-mover' );
		$this->assertFalse( user_can( $mover, 'unfiltered_html' ), 'the mover may not post raw HTML' );
		wp_set_current_user( $mover );
		kses_init();
		try {
			list( $status ) = self::rest( 'POST', '/move', array( 'id' => $article, 'parent' => $to, 'from' => $from ), $mover );
			$this->assertSame( 200, $status, 'the mover moves the article' );
		} finally {
			wp_set_current_user( 0 );
			kses_init();
			remove_role( 'test-mover' );
		}

		$this->assertSame( $to, wp_get_post_parent_id( $article ), 'the article moved' );
		$this->assertSame( array( $content, 'Keep \\\\ Article' ), array( get_post( $article )->post_content, get_post( $article )->post_title ), 'its text is unchanged' );
	}

	public function test_a_shared_article_is_never_shown_twice_in_one_collection() {
		$p1      = self::doc( 'Twice One' );
		$c1      = self::doc( 'Twice Home', $p1 );
		$p2      = self::doc( 'Twice Two' );
		$c2      = self::doc( 'Twice Other', $p2 );
		$article = self::doc( 'Twice Shared', $c1 );
		self::rest( 'POST', '/share', array( 'id' => $article ), self::ADMIN_ID );
		list( , $placed ) = self::rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $c2, 'article' => $article ), self::ADMIN_ID );

		list( $status ) = self::rest( 'POST', '/move', array( 'id' => $article, 'parent' => $c2, 'from' => $c1 ), self::ADMIN_ID );
		$this->assertSame( 409, $status, 'the article cannot move where it is already placed' );
		list( $status ) = self::rest( 'POST', '/move', array( 'id' => $placed['id'], 'parent' => $c1, 'from' => $c2 ), self::ADMIN_ID );
		$this->assertSame( 409, $status, 'the placement cannot move into the article\'s own collection' );
		$this->assertSame( array( 'Twice Shared' ), self::rows( $p2, $c2, self::ADMIN_ID ), 'one row in the other collection' );

		// Nested 2.x rows count too: a parent article in Twice Other with the shared article placed beside it.
		$nested_parent  = self::doc( 'Twice Parent', $c2 );
		list( $status ) = self::rest( 'POST', '/move', array( 'id' => $article, 'parent' => $nested_parent, 'from' => $c1 ), self::ADMIN_ID );
		$this->assertSame( 409, $status, 'the article cannot go under an article in a collection that shows it' );

		$holder = self::doc( 'Twice Holder', $c1 );
		self::rest( 'POST', '/move', array( 'id' => $article, 'parent' => $holder, 'from' => $c1 ), self::ADMIN_ID );
		list( $status ) = self::rest( 'POST', '/move', array( 'id' => $holder, 'parent' => $c2, 'from' => $c1 ), self::ADMIN_ID );
		$this->assertSame( 409, $status, 'an article holding the shared article cannot move where it is placed' );
	}

	public function test_a_duplicated_article_keeps_its_password() {
		$documentation = self::doc( 'Copy Documentation' );
		$col     = self::doc( 'Copy Col', $documentation );
		$secret  = wp_insert_post( array( 'post_type' => 'docs', 'post_status' => 'publish', 'post_title' => 'Locked', 'post_parent' => $col, 'post_password' => 'synthetic-pass' ) );

		list( , $copy ) = self::rest( 'POST', '/duplicate', array( 'id' => $secret ), self::ADMIN_ID );
		$this->assertSame( 'synthetic-pass', get_post_field( 'post_password', $copy['id'] ), 'password copied' );
		$this->assertSame( array( 'Locked', 'Locked Copy' ), self::rows( $documentation, $col, self::ADMIN_ID ), 'copy sits right after the original' );
	}

	public function test_copying_a_protected_article_inside_needs_the_right_to_edit_it() {
		add_role( 'test-own-docs', 'Own docs', array( 'read' => true, 'edit_docs' => true, 'edit_published_docs' => true, 'publish_docs' => true ) );
		$owner = self::user( 'test-own-docs' );
		wp_set_current_user( $owner );
		$documentation = self::doc( 'Own Documentation' );
		$collection    = self::doc( 'Own Col', $documentation );
		wp_set_current_user( self::ADMIN_ID );
		$article = self::doc( 'Open to read', $collection );

		list( $status ) = self::rest( 'POST', '/duplicate', array( 'id' => $collection ), $owner );
		$this->assertSame( 200, $status, 'an article everyone can read is copied' );

		wp_update_post( array( 'ID' => $article, 'post_password' => 'synthetic-pass' ) );
		$count = count( get_posts( array( 'post_type' => 'docs', 'post_status' => 'any', 'numberposts' => -1 ) ) );
		list( $status ) = self::rest( 'POST', '/duplicate', array( 'id' => $collection ), $owner );
		$this->assertSame( 403, $status, 'a protected article of someone else is not' );
		$this->assertCount( $count, get_posts( array( 'post_type' => 'docs', 'post_status' => 'any', 'numberposts' => -1 ) ), 'nothing is left behind' );

		wp_update_post( array( 'ID' => $article, 'post_author' => $owner ) );
		list( $status ) = self::rest( 'POST', '/duplicate', array( 'id' => $collection ), $owner );
		$this->assertSame( 200, $status, 'an own protected article is copied' );

		wp_update_post( array( 'ID' => $article, 'post_author' => self::ADMIN_ID ) );
		foreach ( array( 'editor', 'docspress_manager', 'administrator' ) as $role ) {
			list( $status ) = self::rest( 'POST', '/duplicate', array( 'id' => $collection ), self::user( $role ) );
			$this->assertSame( 200, $status, "$role copies every article" );
		}
		remove_role( 'test-own-docs' );
	}

	public function test_a_duplicate_keeps_the_categories_and_starts_without_votes() {
		$documentation = self::doc( 'Sorted Documentation' );
		$article       = self::doc( 'Sorted Article', self::doc( 'Sorted Col', $documentation ) );
		$term          = wp_insert_term( 'Sorted Category', 'docs_category' );
		wp_set_object_terms( $documentation, array( $term['term_id'] ), 'docs_category' );
		update_post_meta( $article, 'positive', '3' );
		update_post_meta( $article, 'negative', '2' );

		list( , $copy ) = self::rest( 'POST', '/duplicate', array( 'id' => $documentation ), self::ADMIN_ID );
		$this->assertSame( array( 'Sorted Category' ), wp_get_object_terms( $copy['id'], 'docs_category', array( 'fields' => 'names' ) ), 'category copied' );
		list( , $copy ) = self::rest( 'POST', '/duplicate', array( 'id' => $article ), self::ADMIN_ID );
		$this->assertSame( array( '', '' ), array( get_post_meta( $copy['id'], 'positive', true ), get_post_meta( $copy['id'], 'negative', true ) ), 'votes stay with the original' );
	}

	public function test_a_repeated_request_finds_the_original_and_not_its_duplicate() {
		$documentation = self::doc( 'Repeat Documentation' );
		$request       = array( 'kind' => 'collection', 'title' => 'Once', 'parent' => $documentation, 'request_id' => 'repeat-request-00001' );
		list( , $made ) = self::rest( 'POST', '/docs', $request, self::ADMIN_ID );
		list( , $copy ) = self::rest( 'POST', '/duplicate', array( 'id' => $made['id'] ), self::ADMIN_ID );
		$this->assertSame( '', get_post_meta( $copy['id'], '_docspress_request_id', true ), 'the copy has no request of its own' );
		wp_delete_post( $made['id'], true );
		list( , $again ) = self::rest( 'POST', '/docs', $request, self::ADMIN_ID );
		$this->assertTrue( $again['created'], 'the copy does not answer for the original' );
	}

	public function test_a_user_who_cannot_publish_creates_a_collection_for_review() {
		add_role( 'docdrafter', 'Doc drafter', array_fill_keys( array( 'read', 'edit_docs', 'edit_others_docs', 'edit_published_docs' ), true ) );
		try {
			list( , $made ) = self::rest( 'POST', '/docs', array( 'kind' => 'collection', 'title' => 'New', 'parent' => self::doc( 'Review Documentation' ) ), self::user( 'docdrafter' ) );
			$this->assertSame( 'pending', get_post_status( $made['id'] ) );
		} finally {
			remove_role( 'docdrafter' );
		}
	}

	public function test_a_duplicate_that_fails_leaves_nothing_and_can_be_repeated() {
		$documentation = self::doc( 'Half Documentation' );
		$col           = self::doc( 'Half Col', $documentation );
		self::doc( 'First', $col, 1 );
		self::doc( 'Second', $col, 2 );
		$count   = static fn () => count( get_posts( array( 'post_type' => 'docs', 'post_status' => 'any', 'posts_per_page' => -1 ) ) );
		$request = array( 'id' => $documentation, 'request_id' => 'half-request-000001' );
		$refuse  = static fn ( $empty, $post ) => 'Second' === $post['post_title'] ? true : $empty;

		add_filter( 'wp_insert_post_empty_content', $refuse, 10, 2 );
		list( $status ) = self::rest( 'POST', '/duplicate', $request, self::ADMIN_ID );
		remove_filter( 'wp_insert_post_empty_content', $refuse, 10 );
		$this->assertSame( 500, $status, 'the failure is reported' );
		$this->assertSame( 4, $count(), 'no part of the copy is left' );

		list( , $copy ) = self::rest( 'POST', '/duplicate', $request, self::ADMIN_ID );
		$this->assertTrue( $copy['created'], 'the same request makes the copy' );
		$this->assertSame( 8, $count(), 'the copy is whole' );
		list( , $again ) = self::rest( 'POST', '/duplicate', $request, self::ADMIN_ID );
		$this->assertSame( array( $copy['id'], false ), array( $again['id'], $again['created'] ), 'a repeat makes no second copy' );
	}

	public function test_titles_keep_their_backslashes() {
		$col              = self::doc( 'Slash Col', self::doc( 'Slash Documentation' ) );
		$title            = 'Path C:\\new\\temp';
		list( , $doc )    = self::rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => $title, 'parent' => $col ), self::ADMIN_ID );
		list( , $link )   = self::rest( 'POST', '/items', array( 'kind' => 'link', 'collection' => $col, 'title' => $title, 'url' => '/a' ), self::ADMIN_ID );
		$this->assertSame( $title, get_post_field( 'post_title', $doc['id'] ), 'article' );
		$this->assertSame( $title, get_post_field( 'post_title', $link['id'] ), 'link' );

		self::rest( 'POST', "/items/{$link['id']}", array( 'title' => "$title\\2", 'url' => '/a' ), self::ADMIN_ID );
		$this->assertSame( "$title\\2", get_post_field( 'post_title', $link['id'] ), 'changed link' );
	}

	public function test_trash_names_the_docs_that_lose_a_shared_article() {
		$home   = self::doc( 'Home Documentation' );
		$first  = self::doc( 'Home Col', $home );
		$uses   = self::doc( 'Uses Documentation' );
		$second = self::doc( 'Uses Col', $uses );
		$shared = self::doc( 'Shared Article', $first );
		self::rest( 'POST', '/share', array( 'id' => $shared ), self::ADMIN_ID );
		list( , $placed ) = self::rest( 'POST', '/items', array( 'kind' => 'shared', 'collection' => $second, 'article' => $shared ), self::ADMIN_ID );

		list( , $data ) = self::rest( 'POST', '/trash', array( 'ids' => array( $home, $uses ) ), self::ADMIN_ID );
		$this->assertSame( array(), $data['also_in'], 'both docs go, so no other one loses it' );
		self::rest( 'POST', '/restore', array( 'ids' => $data['ids'] ), self::ADMIN_ID );

		list( , $data ) = self::rest( 'POST', '/trash', array( 'ids' => array( $placed['id'] ) ), self::ADMIN_ID );
		$this->assertSame( array(), $data['also_in'], 'the article itself stays' );
		self::rest( 'POST', '/restore', array( 'ids' => $data['ids'] ), self::ADMIN_ID );

		list( , $data ) = self::rest( 'POST', '/trash', array( 'ids' => array( $home ) ), self::ADMIN_ID );
		$this->assertSame( array( 'Uses Documentation' ), $data['also_in'], 'the other documentation loses the article' );
		self::rest( 'POST', '/restore', array( 'ids' => $data['ids'] ), self::ADMIN_ID );

		$keep = static fn ( $trash, $post ) => $post->ID === $shared ? false : $trash;
		add_filter( 'pre_trash_post', $keep, 10, 2 );
		list( , $data ) = self::rest( 'POST', '/trash', array( 'ids' => array( $shared ) ), self::ADMIN_ID );
		remove_filter( 'pre_trash_post', $keep, 10 );
		$this->assertSame( array( array(), array() ), array( $data['ids'], $data['also_in'] ), 'an article that stays leaves no documentation' );
	}

	public function test_two_people_moving_different_articles_at_once_both_keep_their_change() {
		$editor  = self::user( 'editor' );
		$documentation = self::doc( 'Race Documentation' );
		$col     = self::doc( 'Race Col', $documentation );
		$other   = self::doc( 'Race Other', $documentation );
		$a       = self::doc( 'One', $col, 1 );
		$b       = self::doc( 'Two', $col, 2 );
		$c       = self::doc( 'Three', $col, 3 );

		// Both saw the same list: One, Two, Three.
		self::rest( 'POST', '/move', array( 'id' => $c, 'parent' => $col, 'before' => $a, 'from' => $col ), self::ADMIN_ID );
		self::rest( 'POST', '/move', array( 'id' => $a, 'parent' => $col, 'after' => $c, 'from' => $col ), $editor );
		$this->assertSame( array( 'Three', 'One', 'Two' ), self::rows( $documentation, $col, self::ADMIN_ID ), 'both moves landed' );

		// The editor still thinks Two is in Race Col, but the admin moved it away.
		self::rest( 'POST', '/move', array( 'id' => $b, 'parent' => $other, 'from' => $col ), self::ADMIN_ID );
		list( $status, $data ) = self::rest( 'POST', '/move', array( 'id' => $b, 'parent' => $col, 'position' => 'start', 'from' => $col ), $editor );
		$this->assertSame( 409, $status, 'a stale move is refused' );
		$this->assertSame( 'docspress_conflict', $data['code'], 'conflict code' );
		$this->assertSame( $other, wp_get_post_parent_id( $b ), 'the first change stays' );
	}

	public function test_moves_keep_each_kind_at_its_level() {
		$documentation = self::doc( 'Level Documentation' );
		$col     = self::doc( 'Level Col', $documentation );
		$article = self::doc( 'Level Article', $col );

		foreach ( array( array( $col, $col ), array( $documentation, $col ), array( $article, 0 ), array( $col, $article ) ) as $case ) {
			list( $status ) = self::rest( 'POST', '/move', array( 'id' => $case[0], 'parent' => $case[1] ), self::ADMIN_ID );
			$this->assertSame( 400, $status, "move {$case[0]} under {$case[1]} is refused" );
		}
	}

	public function test_trash_takes_everything_inside_and_restore_brings_back_each_status() {
		$documentation = self::doc( 'Trash Documentation' );
		$col     = self::doc( 'Trash Col', $documentation );
		$draft   = self::doc( 'Trash Draft', $col, 1, 'draft' );
		$live    = self::doc( 'Trash Live', $col, 2 );
		$url     = get_permalink( $live );

		list( , $link ) = self::rest( 'POST', '/items', array( 'kind' => 'link', 'collection' => $col, 'title' => 'Site', 'url' => 'https://example.com' ), self::ADMIN_ID );

		list( , $trashed ) = self::rest( 'POST', '/trash', array( 'ids' => array( $col ) ), self::ADMIN_ID );
		$this->assertSame( 4, count( $trashed['ids'] ), 'collection, two articles and the link' );
		$this->assertSame( 'trash', get_post_status( $live ), 'article trashed' );
		$this->assertSame( 'trash', get_post_status( $link['id'] ), 'link trashed' );

		self::rest( 'POST', '/restore', array( 'ids' => $trashed['ids'] ), self::ADMIN_ID );
		$this->assertSame( 'draft', get_post_status( $draft ), 'draft comes back as draft' );
		$this->assertSame( 'publish', get_post_status( $live ), 'published comes back published' );
		$this->assertSame( 'publish', get_post_status( $link['id'] ), 'link comes back' );
		$this->assertSame( $url, get_permalink( $live ), 'URL comes back' );
	}

	public function test_only_a_user_who_can_publish_brings_back_a_published_doc() {
		$documentation = self::doc( 'Restore Documentation' );
		$col     = self::doc( 'Restore Col', $documentation );
		$live    = self::doc( 'Restore Live', $col );
		list( , $trashed ) = self::rest( 'POST', '/trash', array( 'ids' => array( $live ) ), self::ADMIN_ID );

		$role = get_role( 'editor' );
		$role->remove_cap( 'publish_docs' );
		list( $status ) = self::rest( 'POST', '/restore', array( 'ids' => $trashed['ids'] ), self::user( 'editor' ) );
		$role->add_cap( 'publish_docs' );
		$this->assertSame( 403, $status, 'a non-publisher cannot restore it' );
		$this->assertSame( 'trash', get_post_status( $live ), 'it stays in the trash' );

		self::rest( 'POST', '/restore', array( 'ids' => $trashed['ids'] ), self::user( 'editor' ) );
		$this->assertSame( 'publish', get_post_status( $live ), 'a publisher restores it as published' );
	}

	public function test_roles_keep_their_rights() {
		$documentation = self::doc( 'Role Documentation' );
		$col     = self::doc( 'Role Col', $documentation );

		list( $status ) = self::rest( 'GET', '/tree' );
		$this->assertSame( 401, $status, 'anonymous cannot list' );

		foreach ( array( 'author', 'contributor', 'subscriber' ) as $role ) {
			$user           = self::user( $role );
			list( $status ) = self::rest( 'GET', '/tree', array(), $user );
			$this->assertSame( 403, $status, "$role cannot list" );
			list( $status ) = self::rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => 'Nope', 'parent' => $col ), $user );
			$this->assertSame( 403, $status, "$role cannot create" );
			list( $status ) = self::rest( 'POST', '/trash', array( 'ids' => array( $col ) ), $user );
			$this->assertSame( 403, $status, "$role cannot trash" );
		}

		$editor                = self::user( 'editor' );
		list( $status, $data ) = self::rest( 'POST', '/docs', array( 'kind' => 'article', 'title' => 'Editor article', 'parent' => $col ), $editor );
		$this->assertSame( 200, $status, 'editor creates' );
		list( $status )        = self::rest( 'POST', '/trash', array( 'ids' => array( $data['id'] ) ), $editor );
		$this->assertSame( 200, $status, 'editor trashes' );
	}

	public function test_a_writer_who_cannot_delete_docs_edits_but_does_not_trash_them() {
		add_role( 'doceditor', 'Doc editor', array_fill_keys( array( 'read', 'edit_docs', 'edit_published_docs', 'publish_docs' ), true ) );
		$writer  = self::user( 'doceditor' );
		$article = self::doc( 'Kept Article' );
		wp_update_post( array( 'ID' => $article, 'post_author' => $writer ) );

		try {
			$this->assertTrue( user_can( $writer, 'edit_post', $article ) );
			list( $status ) = self::rest( 'POST', '/trash', array( 'ids' => array( $article ) ), $writer );
			$this->assertSame( 403, $status );
			$this->assertSame( 'publish', get_post_status( $article ) );
		} finally {
			remove_role( 'doceditor' );
		}
	}

	public function test_a_writer_changes_only_their_own_docs() {
		add_role( 'docwriter', 'Doc writer', array_fill_keys( array( 'read', 'edit_docs', 'edit_published_docs', 'publish_docs', 'delete_docs', 'delete_published_docs' ), true ) );
		$writer = self::user( 'docwriter' );
		$make   = static function ( $name, $author ) {
			$docs            = array();
			$docs['doc']     = self::doc( "$name Documentation" );
			$docs['col']     = self::doc( "$name Col", $docs['doc'] );
			$docs['article'] = self::doc( "$name Article", $docs['col'] );
			$docs['item']    = self::item( 'link', $docs['col'], 5, array( 'docspress_url' => '/a' ) );
			foreach ( $docs as $id ) {
				wp_update_post( array( 'ID' => $id, 'post_author' => $author ) );
			}
			return $docs;
		};
		$own    = $make( 'Own', $writer );
		$other  = $make( 'Other', self::ADMIN_ID );

		try {
			foreach (
				array(
					'collection in a documentation' => array( '/docs', static fn ( $to ) => array( 'kind' => 'collection', 'title' => 'New', 'parent' => $to['doc'] ) ),
					'article in a collection'       => array( '/docs', static fn ( $to ) => array( 'kind' => 'article', 'title' => 'New', 'parent' => $to['col'] ) ),
					'link in a collection'          => array( '/items', static fn ( $to ) => array( 'kind' => 'link', 'collection' => $to['col'], 'title' => 'New', 'url' => '/a' ) ),
					'change of a link'              => array( static fn ( $to ) => "/items/{$to['item']}", static fn () => array( 'title' => 'New', 'url' => '/b' ) ),
					'move of an article'            => array( '/move', static fn ( $to ) => array( 'id' => $to['article'], 'parent' => $own['col'] ) ),
					'move into a collection'        => array( '/move', static fn ( $to ) => array( 'id' => $own['article'], 'parent' => $to['col'] ) ),
					'sharing'                       => array( '/share', static fn ( $to ) => array( 'id' => $to['article'] ) ),
					'duplicate'                     => array( '/duplicate', static fn ( $to ) => array( 'id' => $to['article'] ) ),
					'trash'                         => array( '/trash', static fn ( $to ) => array( 'ids' => array( $to['article'] ) ) ),
				) as $action => list( $route, $params )
			) {
				foreach ( array( 403 => $other, 200 => $own ) as $expected => $to ) {
					list( $status ) = self::rest( 'POST', is_string( $route ) ? $route : $route( $to ), $params( $to ), $writer );
					$this->assertSame( $expected, $status, "$action, " . ( $to === $own ? 'own' : 'of someone else' ) );
				}
			}
		} finally {
			remove_role( 'docwriter' );
		}
	}

	public function test_listing_a_documentation_takes_the_same_number_of_queries_for_20_and_200_articles() {
		global $wpdb;

		$count = function ( $articles ) use ( $wpdb ) {
			$documentation = self::doc( "Perf $articles" );
			$cols    = array( self::doc( 'Perf A', $documentation ), self::doc( 'Perf B', $documentation ) );
			for ( $i = 0; $i < $articles; $i++ ) {
				self::doc( "Perf article $i", $cols[ $i % 2 ], $i );
			}
			wp_cache_flush();
			$before = $wpdb->num_queries;
			list( $status ) = self::rest( 'GET', "/documentation/$documentation", array(), self::ADMIN_ID );
			$this->assertSame( 200, $status, 'listing status' );
			return $wpdb->num_queries - $before;
		};

		$small = $count( 20 );
		$large = $count( 200 );
		$this->assertTrue( $small > 0, 'queries are counted' );
		$this->assertSame( $small, $large, 'queries for 20 and 200 articles' );
	}

	public function test_two_moves_in_one_collection_at_the_same_moment_both_land_or_the_second_is_refused() {
		$documentation    = self::doc( 'Race Documentation' );
		$collection = self::doc( 'Race Collection', $documentation );
		$a          = self::doc( 'Race A', $collection, 1 );
		$b          = self::doc( 'Race B', $collection, 2 );
		$c          = self::doc( 'Race C', $collection, 3 );
		$d          = self::doc( 'Race D', $collection, 4 );

		// While the first move saves, a second editor moves C after A in the same collection.
		$second = null;
		$race   = function () use ( &$second, &$race, $collection, $a, $c ) {
			remove_action( 'pre_post_update', $race );
			$second = self::rest( 'POST', '/move', array( 'id' => $c, 'parent' => $collection, 'after' => $a, 'from' => $collection ), self::ADMIN_ID );
			wp_set_current_user( self::ADMIN_ID );
		};
		add_action( 'pre_post_update', $race );

		list( $status ) = self::rest( 'POST', '/move', array( 'id' => $d, 'parent' => $collection, 'before' => $a, 'from' => $collection ), self::ADMIN_ID );
		remove_action( 'pre_post_update', $race );

		$this->assertSame( 200, $status, 'first move' );
		$this->assertTrue( null !== $second, 'the second move ran while the first was saving' );

		if ( 409 === $second[0] ) {
			$this->assertSame( 'docspress_conflict', $second[1]['code'], 'refused second move uses the conflict response' );
			$this->assertSame( array( 'Race D', 'Race A', 'Race B', 'Race C' ), self::rows( $documentation, $collection, self::ADMIN_ID ), 'first move kept' );
		} else {
			$this->assertSame( array( 'Race D', 'Race A', 'Race C', 'Race B' ), self::rows( $documentation, $collection, self::ADMIN_ID ), 'both moves kept' );
		}
	}

	public function test_a_write_waits_for_the_write_before_it_and_takes_over_a_lock_left_by_a_request_that_died() {
		global $wpdb;

		$documentation    = self::doc( 'Wait Documentation' );
		$collection = self::doc( 'Wait Collection', $documentation );
		$a          = self::doc( 'Wait A', $collection, 1 );
		$b          = self::doc( 'Wait B', $collection, 2 );
		$lock       = DocsPress_Lock::DOCS_WRITE_OPTION;

		// Another write holds the lock and finishes while this one waits.
		$wpdb->insert( $wpdb->options, array( 'option_name' => $lock, 'option_value' => time() . ' other', 'autoload' => 'off' ) );
		$finish = function ( $query ) use ( &$finish, $wpdb, $lock ) {
			if ( false !== strpos( $query, 'SELECT option_value' ) && false !== strpos( $query, $lock ) ) {
				remove_filter( 'query', $finish );
				$wpdb->delete( $wpdb->options, array( 'option_name' => $lock ) );
			}
			return $query;
		};
		add_filter( 'query', $finish );
		list( $status ) = self::rest( 'POST', '/move', array( 'id' => $b, 'parent' => $collection, 'before' => $a ), self::ADMIN_ID );
		remove_filter( 'query', $finish );
		$this->assertSame( 200, $status, 'move after the other write finished' );
		$this->assertSame( array( 'Wait B', 'Wait A' ), self::rows( $documentation, $collection, self::ADMIN_ID ), 'move applied' );

		$wpdb->insert( $wpdb->options, array( 'option_name' => $lock, 'option_value' => ( time() - 60 ) . ' dead', 'autoload' => 'off' ) );
		list( $status ) = self::rest( 'POST', '/move', array( 'id' => $a, 'parent' => $collection, 'before' => $b ), self::ADMIN_ID );
		$this->assertSame( 200, $status, 'move after a dead request' );
		$this->assertSame( array( 'Wait A', 'Wait B' ), self::rows( $documentation, $collection, self::ADMIN_ID ), 'move applied' );
		$this->assertSame( null, $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock ) ), 'lock released' );
	}

	public function test_a_long_write_renews_its_lock_with_every_post_it_saves_and_never_touches_a_lock_another_write_took_over() {
		global $wpdb;

		$documentation    = self::doc( 'Renew Documentation' );
		$collection = self::doc( 'Renew Collection', $documentation );
		self::doc( 'Renew A', $collection, 1 );
		self::doc( 'Renew B', $collection, 2 );
		$lock = DocsPress_Lock::DOCS_WRITE_OPTION;

		// After the first copy, the lock looks a minute old; the next copy must renew it.
		$seen  = array();
		$watch = function () use ( &$seen, $wpdb, $lock ) {
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock ) );
			if ( ! $seen ) {
				$wpdb->update( $wpdb->options, array( 'option_value' => preg_replace( '/^\d+/', (string) ( time() - 60 ), $value ) ), array( 'option_name' => $lock ) );
			}
			$seen[] = (int) $value;
		};
		add_action( 'wp_insert_post', $watch );
		list( $status ) = self::rest( 'POST', '/duplicate', array( 'id' => $collection ), self::ADMIN_ID );
		remove_action( 'wp_insert_post', $watch );

		$this->assertSame( 200, $status, 'duplicate' );
		$this->assertTrue( count( $seen ) > 1, 'the copy saved more than one post' );
		$this->assertTrue( $seen[1] >= time() - 5, 'the lock was renewed after it looked a minute old' );

		// Another write takes the lock over in the middle of this one.
		$other = time() . ' other';
		$take  = function () use ( &$take, $wpdb, $lock, $other ) {
			remove_action( 'wp_insert_post', $take );
			$wpdb->update( $wpdb->options, array( 'option_value' => $other ), array( 'option_name' => $lock ) );
		};
		add_action( 'wp_insert_post', $take );
		self::rest( 'POST', '/duplicate', array( 'id' => $collection ), self::ADMIN_ID );
		$this->assertSame( $other, $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $lock ) ), 'the other write keeps its lock' );
		$wpdb->delete( $wpdb->options, array( 'option_name' => $lock ) );
	}
}
