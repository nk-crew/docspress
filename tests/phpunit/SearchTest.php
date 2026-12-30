<?php
/**
 * Search route: JSON grouped by documentation, heading anchors, visibility, and the 2.x HTML answer.
 *
 * @package docspress
 */

// phpcs:disable

class SearchTest extends DocsPress_TestCase {
	private static $sr = array();

	public static function wpSetUpBeforeClass() {
		self::$sr['alpha']   = self::doc( 'S Alpha', 0, 500 );
		self::$sr['setup']   = self::doc( 'S Setup', self::$sr['alpha'], 1 );
		self::$sr['install'] = self::doc( 'S Zebra install', self::$sr['setup'], 1 );
		self::$sr['draft']   = self::doc( 'S Zebra draft', self::$sr['setup'], 2, 'draft' );
		self::$sr['private'] = self::doc( 'S Zebra private', self::$sr['setup'], 3, 'private' );
		self::$sr['locked']  = self::doc( 'S Zebra locked', self::$sr['setup'], 4 );
		self::$sr['hidden']  = self::doc( 'S Hidden collection', self::$sr['alpha'], 2, 'draft' );
		self::$sr['orphan']  = self::doc( 'S Zebra orphan', self::$sr['hidden'], 1 );
		self::$sr['shared']  = self::doc( 'S Zebra shared', self::$sr['setup'], 5 );
		self::$sr['beta']    = self::doc( 'S Beta', 0, 501 );
		self::$sr['basics']  = self::doc( 'S Basics', self::$sr['beta'], 1 );
		self::$sr['blocks']  = self::doc( 'S Zebra blocks', self::$sr['basics'], 1 );
		wp_update_post( array( 'ID' => self::$sr['install'], 'post_content' => '<!-- wp:heading --><h2 class="wp-block-heading">Overview</h2><!-- /wp:heading --><p>Plain words.</p><!-- wp:heading --><h2 class="wp-block-heading">Zebra requirements</h2><!-- /wp:heading --><p>Stripes needed.</p>' ) );
		wp_update_post( array( 'ID' => self::$sr['locked'], 'post_password' => 'secret' ) );
		update_post_meta( self::$sr['shared'], 'docspress_shared', '1' );
		self::item( 'shared', self::$sr['basics'], 2, array( 'docspress_article' => self::$sr['shared'] ) );
	}

	private static function search( $params, $user_id = 0 ) {
		wp_set_current_user( $user_id );
		DocsPress_Help_Center::forget();
		$request = new WP_REST_Request( 'GET', '/docspress/v1/search' );
		$request->set_query_params( $params );
		$response = rest_do_request( $request );
		wp_set_current_user( 0 );

		return $response->get_data();
	}

	private static function search_ids( $data ) {
		$ids = array();
		foreach ( $data['groups'] as $group ) {
			$ids = array_merge( $ids, wp_list_pluck( $group['items'], 'id' ) );
		}
		return $ids;
	}

	public function test_search_groups_results_by_documentation_the_readers_documentation_first_and_links_to_the_matching_heading() {
		$data = self::search( array( 's' => 'zebra', 'format' => 'json', 'documentation' => self::$sr['beta'] ) );
		$this->assertSame( array( 'S Beta', 'S Alpha' ), wp_list_pluck( wp_list_pluck( $data['groups'], 'documentation' ), 'title' ), 'Beta first' );
		$this->assertSame( array( true, false ), wp_list_pluck( $data['groups'], 'current' ), 'only Beta is current' );

		$data = self::search( array( 's' => 'zebra', 'format' => 'json', 'documentation' => self::$sr['alpha'] ) );
		$this->assertSame( 'S Alpha', $data['groups'][0]['documentation']['title'], 'Alpha first when the reader is in Alpha' );
		$install = wp_list_filter( $data['groups'][0]['items'], array( 'id' => self::$sr['install'] ) );
		$install = reset( $install );
		$this->assertSame( get_permalink( self::$sr['install'] ) . '#zebra-requirements', $install['url'], 'result leads to the heading' );
		$this->assertSame( array( 'id' => 'zebra-requirements', 'text' => 'Zebra requirements' ), $install['heading'], 'heading named' );
		$this->assertSame( 'S Setup', $install['collection'], 'collection named' );
		$this->assertSame( 'Overview Plain words. Zebra requirements Stripes needed.', $install['excerpt'], 'excerpt keeps words of separate blocks apart' );
	}

	public function test_search_never_shows_drafts_private_or_password_protected_articles_to_readers_who_cannot_read_them() {
		$reader = self::search_ids( self::search( array( 's' => 'zebra', 'format' => 'json' ) ) );
		foreach ( array( 'draft', 'private', 'locked', 'orphan' ) as $key ) {
			$this->assertTrue( ! in_array( self::$sr[ $key ], $reader, true ), "anonymous reader does not get $key" );
		}
		$this->assertTrue( in_array( self::$sr['install'], $reader, true ), 'anonymous reader gets the published article' );

		$author = self::search_ids( self::search( array( 's' => 'zebra', 'format' => 'json' ), self::user( 'author' ) ) );
		$this->assertTrue( ! in_array( self::$sr['locked'], $author, true ), 'an author who cannot edit it does not get the protected article' );

		$editor = self::search_ids( self::search( array( 's' => 'zebra', 'format' => 'json' ), self::user( 'editor' ) ) );
		$this->assertTrue( in_array( self::$sr['private'], $editor, true ), 'an editor gets the private article' );
		$this->assertTrue( in_array( self::$sr['locked'], $editor, true ), 'an editor gets the protected article' );
		$this->assertTrue( ! in_array( self::$sr['draft'], $editor, true ), 'an editor never gets a draft' );

		$html = self::search( array( 's' => 'zebra', 'child_of' => self::$sr['alpha'] ) );
		foreach ( array( 'draft', 'private', 'locked' ) as $key ) {
			$this->assertTrue( false === strpos( $html, "/s-zebra-$key/" ) && false === strpos( $html, 'p=' . self::$sr[ $key ] . '"' ), "HTML answer hides $key from readers" );
		}
		$this->assertTrue( false !== strpos( $html, get_permalink( self::$sr['install'] ) ), 'HTML answer lists the published article' );
		$html = self::search( array( 's' => 'zebra', 'child_of' => self::$sr['alpha'] ), self::user( 'editor' ) );
		$this->assertTrue( false !== strpos( $html, '/s-zebra-private/"' ), 'HTML answer in a documentation includes private articles for editors' );
	}

	public function test_a_shared_article_shows_in_the_readers_documentation_when_that_documentation_places_it() {
		$find = function ( $documentation ) {
			$data = self::search( array( 's' => 'shared', 'format' => 'json', 'documentation' => $documentation ) );
			$this->assertSame( 1, count( $data['groups'] ), 'one group' );
			return array( $data['groups'][0]['documentation']['title'], $data['groups'][0]['items'][0]['url'], $data['groups'][0]['items'][0]['collection'] );
		};
		$this->assertSame( array( 'S Beta', add_query_arg( 'docs_documentation', 's-beta', get_permalink( self::$sr['shared'] ) ), 'S Basics' ), $find( self::$sr['beta'] ), 'in Beta' );
		$this->assertSame( array( 'S Alpha', get_permalink( self::$sr['shared'] ), 'S Setup' ), $find( self::$sr['alpha'] ), 'in Alpha' );
		$this->assertSame( array( 'S Alpha', get_permalink( self::$sr['shared'] ), 'S Setup' ), $find( 0 ), 'where it lives on the docs home' );
	}

	public function test_an_empty_search_offers_the_readers_collections_and_the_2_x_html_answer_stays_the_default() {
		$data = self::search( array( 's' => 'qqnothingmatches', 'format' => 'json', 'documentation' => self::$sr['alpha'] ) );
		$this->assertSame( array(), $data['groups'], 'no groups' );
		$this->assertSame( 'S Alpha', $data['browse']['title'], 'browse names the documentation' );
		$this->assertSame( array( 'S Setup' ), wp_list_pluck( $data['browse']['items'], 'title' ), 'readable collections only' );

		$data = self::search( array( 's' => 'qqnothingmatches', 'format' => 'json' ) );
		$this->assertTrue( in_array( 'S Beta', wp_list_pluck( $data['browse']['items'], 'title' ), true ), 'on the docs home it offers docs' );

		$html = self::search( array( 's' => 'zebra' ) );
		$this->assertTrue( is_string( $html ) && false !== strpos( $html, '<ul class="docspress-search-list">' ) && false !== strpos( $html, get_permalink( self::$sr['blocks'] ) ), 'HTML list by default' );
	}

	public function test_search_opens_the_dialog_from_the_sidebar_and_a_docsearch_site_keeps_its_own_search() {
		$saved = get_option( 'docspress_v3_single' );

		$html = self::render( '<!-- wp:docspress/help-center /-->', self::$sr['install'] );
		$this->assertTrue( false !== strpos( $html, 'data-docspress-search="' . self::$sr['alpha'] . '"' ), 'sidebar opener carries the documentation' );
		$this->assertSame( 'dialog', docspress()->script_vars()['search']['mode'], 'dialog mode by default' );

		update_option( 'docspress_v3_single', array_merge( (array) $saved, array( 'sidebar_show_search' => 'docsearch', 'docsearch_app_id' => 'APP', 'docsearch_api_key' => 'KEY', 'docsearch_index_name' => 'INDEX' ) ) );
		$html = self::render( '<!-- wp:docspress/help-center /-->', self::$sr['install'] );
		$this->assertTrue( false !== strpos( $html, '<div class="docspress-docsearch" data-docsearch-app-id="APP" data-docsearch-api-key="KEY" data-docsearch-index-name="INDEX"></div>' ), 'DocSearch container rendered' );
		$this->assertTrue( false === strpos( $html, 'data-docspress-search' ), 'no dialog opener with DocSearch' );
		$this->assertSame( 'docsearch', docspress()->script_vars()['search']['mode'], 'the dialog stays off with DocSearch' );
		$this->assertSame( array( 'appId' => 'APP', 'apiKey' => 'KEY', 'indexName' => 'INDEX' ), docspress()->script_vars()['docsearch_index'], 'the scripts get the index of the settings' );

		update_option( 'docspress_v3_single', $saved );
	}

	public function test_search_reads_an_article_as_its_page_shows_it() {
		$text = static fn( $words, $attributes = '' ) => "<!-- wp:paragraph$attributes --><p>$words</p><!-- /wp:paragraph -->";
		$hide = ' {"metadata":{"blockVisibility":false}}';
		$id   = self::doc( 'S Visibility', self::$sr['setup'], 9 );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => $text( 'Visible okapi & more.' ) . $text( 'Hidden quokka.', $hide ) . '<!-- wp:group --><div class="wp-block-group">' . $text( 'Nested okapi.' ) . $text( 'Nested quokka.', $hide ) . '</div><!-- /wp:group -->' . $text( 'Wide okapi.', ' {"metadata":{"blockVisibility":{"viewport":{"mobile":false}}}}' ) . "<!-- wp:example/removed$hide --><p>Left okapi.</p><!-- /wp:example/removed -->",
			)
		);

		$this->assertSame( array(), self::search( array( 's' => 'quokka', 'format' => 'json' ) )['groups'], 'a hidden block is not found' );
		$items = self::search( array( 's' => 'okapi', 'format' => 'json' ) )['groups'][0]['items'];
		$this->assertSame( array( $id ), wp_list_pluck( $items, 'id' ) );
		$this->assertSame( 'Visible okapi & more. Nested okapi. Wide okapi. Left okapi.', $items[0]['excerpt'] );
		$this->assertStringContainsString( 'Hidden quokka.', get_post( $id )->post_content, 'the article keeps its blocks' );
	}

	public function test_search_results_carry_plain_titles_no_collection_for_a_collection_itself_and_a_documentation_links_to_itself() {
		$quote = self::doc( "S Don't zebra & co", self::$sr['setup'], 9 );
		$data  = self::search( array( 's' => 'zebra', 'format' => 'json', 'documentation' => self::$sr['alpha'] ) );
		$found = wp_list_filter( $data['groups'][0]['items'], array( 'id' => $quote ) );
		$this->assertSame( 'S Don’t zebra & co', reset( $found )['title'], 'title decoded' );
		wp_update_post( array( 'ID' => $quote, 'post_excerpt' => 'Q&amp;A here' ) );
		$data  = self::search( array( 's' => 'zebra', 'format' => 'json', 'documentation' => self::$sr['alpha'] ) );
		$found = wp_list_filter( $data['groups'][0]['items'], array( 'id' => $quote ) );
		$this->assertSame( 'Q&A here', reset( $found )['excerpt'], 'excerpt decoded' );

		$data  = self::search( array( 's' => 'S Setup', 'format' => 'json' ) );
		$found = wp_list_filter( $data['groups'][0]['items'], array( 'id' => self::$sr['setup'] ) );
		$this->assertSame( '', reset( $found )['collection'], 'a collection is not its own collection' );

		$data  = self::search( array( 's' => 'S Alpha', 'format' => 'json', 'documentation' => self::$sr['alpha'] ) );
		$found = wp_list_filter( $data['groups'][0]['items'], array( 'id' => self::$sr['alpha'] ) );
		$this->assertSame( get_permalink( self::$sr['alpha'] ), reset( $found )['url'], 'documentation links to itself' );
		wp_delete_post( $quote, true );
	}

	public function test_a_trimmed_search_result_ends_in_a_plain_text_ellipsis() {
		$post = self::doc( 'S Quartz guide', self::$sr['setup'], 9 );
		wp_update_post(
			array(
				'ID'           => $post,
				'post_content' => '<p>One two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen twenty twenty-one twenty-two twenty-three twenty-four twenty-five.</p>',
			)
		);

		$expected = 'One two three four five six seven eight nine ten eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen twenty twenty-one twenty-two twenty-three twenty-four';
		$query    = array( 's' => 'quartz', 'format' => 'json' );
		$data     = self::search( $query );
		$this->assertSame( $expected . '…', $data['groups'][0]['items'][0]['excerpt'], 'the REST response uses a literal ellipsis after 24 words' );

		$localize = static function ( $translation, $text ) {
			return '&hellip;' === $text ? ' <span>[continued]&hellip;</span>' : $translation;
		};
		add_filter( 'gettext_default', $localize, 10, 2 );
		$data = self::search( $query );
		remove_filter( 'gettext_default', $localize );
		$this->assertSame( $expected . ' [continued]…', $data['groups'][0]['items'][0]['excerpt'], 'the REST response preserves the translated suffix as plain text' );
		wp_delete_post( $post, true );
	}

	public function test_an_author_finds_their_own_protected_article_and_readers_never_get_articles_under_a_private_collection() {
		add_role( 'docs_writer', 'Docs writer', array( 'read' => true, 'edit_docs' => true, 'edit_published_docs' => true, 'publish_docs' => true ) );
		$author = wp_insert_user( array( 'user_login' => 'test-docs-writer', 'user_pass' => wp_generate_password(), 'user_email' => 'docs-writer@example.test', 'role' => 'docs_writer' ) );
		$own    = wp_insert_post( array( 'post_type' => 'docs', 'post_status' => 'publish', 'post_title' => 'S Zebra own locked', 'post_parent' => self::$sr['setup'], 'post_password' => 'x', 'post_author' => $author ) );
		$this->assertTrue( in_array( $own, self::search_ids( self::search( array( 's' => 'zebra', 'format' => 'json' ), $author ) ), true ), 'author gets their own protected article' );
		$this->assertTrue( ! in_array( $own, self::search_ids( self::search( array( 's' => 'zebra', 'format' => 'json' ) ) ), true ), 'reader does not' );

		$others = array();
		for ( $i = 0; $i < 12; $i++ ) {
			$others[] = wp_insert_post( array( 'post_type' => 'docs', 'post_status' => 'publish', 'post_title' => "S Wombat locked $i", 'post_parent' => self::$sr['setup'], 'menu_order' => -20 + $i, 'post_password' => 'x', 'post_author' => 1 ) );
		}
		$public = self::doc( 'S Wombat public', self::$sr['setup'], 30 );
		$html   = self::search( array( 's' => 'wombat', 'child_of' => self::$sr['alpha'] ), $author );
		$this->assertTrue( false !== strpos( $html, 's-wombat-public' ) && false === strpos( $html, 's-wombat-locked' ), 'others\' protected articles do not use up the writer\'s HTML page' );
		$mine = self::doc( 'S Writer closed', self::$sr['alpha'], 8, 'private' );
		wp_update_post( array( 'ID' => $mine, 'post_author' => $author ) );
		$kid  = self::doc( 'S Wombat in writer closed', $mine, 1 );
		$html = self::search( array( 's' => 'wombat', 'child_of' => self::$sr['alpha'] ), $author );
		$this->assertTrue( false !== strpos( $html, 's-wombat-in-writer-closed' ), 'a writer gets articles under their own private collection' );
		foreach ( array_merge( $others, array( $public, $kid, $mine ) ) as $id ) {
			wp_delete_post( $id, true );
		}

		$closed = self::doc( 'S Closed collection', self::$sr['alpha'], 7, 'private' );
		$inside = self::doc( 'S Zebra inside closed', $closed, 1 );
		$html   = self::search( array( 's' => 'zebra', 'child_of' => self::$sr['alpha'] ) );
		$this->assertTrue( false === strpos( $html, 's-zebra-inside-closed' ), 'HTML answer leaves it out for readers' );
		$this->assertTrue( ! in_array( $inside, self::search_ids( self::search( array( 's' => 'zebra', 'format' => 'json' ) ) ), true ), 'JSON answer leaves it out for readers' );
		wp_delete_post( $own, true );
		wp_delete_user( $author );
		remove_role( 'docs_writer' );
		wp_delete_post( $inside, true );
		wp_delete_post( $closed, true );
	}

	public function test_results_rank_by_relevance_and_need_only_some_of_the_words_in_every_search_answer() {
		$move = self::doc( 'S Reorder, move and remove docs', self::$sr['setup'], 40 );
		wp_update_post( array( 'ID' => $move, 'post_date' => '2020-01-01 00:00:00', 'post_content' => '<!-- wp:heading --><h2 class="wp-block-heading">Delete an article</h2><!-- /wp:heading --><p>Move it to the trash.</p>' ) );
		$markdown = self::doc( 'S Markdown versions of your articles', self::$sr['setup'], 41 );
		wp_update_post( array( 'ID' => $markdown, 'post_date' => '2026-01-01 00:00:00', 'post_content' => '<p>A Markdown copy goes away when you delete the doc.</p>' ) );

		$this->assertSame( array( $move, $markdown ), array_slice( self::search_ids( self::search( array( 's' => 'delete an article', 'format' => 'json' ) ) ), 0, 2 ), 'a heading with every word beats a newer title with one of them' );
		$this->assertSame( $move, self::search_ids( self::search( array( 's' => 'how do I delete my article quickly', 'format' => 'json' ) ) )[0] ?? null, 'words the article lacks do not hide it' );

		$html = self::search( array( 's' => 'delete an article', 'child_of' => self::$sr['alpha'] ) );
		$at = strpos( $html, get_permalink( $move ) );
		$this->assertTrue( false !== $at && $at < strpos( $html, get_permalink( $markdown ) ), 'the HTML answer uses the same order' );

		$this->assertSame( array( 'install', 'pro', 'version' ), DocsPress_Search::words( 'How do I install the Pro version?' ), 'common words are left out' );
		$this->assertSame( array( 'how', 'to' ), DocsPress_Search::words( 'How to' ), 'unless nothing else is left' );
		$spellings = array( 'a', 'à', 'á', 'â', 'ã', 'å' );
		$many      = implode( ' ', array_map( static fn( $first ) => "{$first}x{$first} " . implode( ' ', array_map( static fn( $last ) => "{$first}x{$last}", $spellings ) ), $spellings ) );
		$this->assertCount( 16, DocsPress_Search::typed_words( $many ), 'one word in many spellings is not many words' );
		$this->assertSame( array( 'über', 'café' ), DocsPress_Search::typed_words( 'Über the café' ), 'ordinary words keep their accents' );
		$this->assertTrue( DocsPress_Search::matches( 'comment', 'show comments here' ), 'English forms match' );
		$this->assertTrue( ! DocsPress_Search::matches( 'pro', 'product page' ), 'a word does not match inside another' );
		$this->assertTrue( ! DocsPress_Search::matches( 'notes', 'not here' ), 'an ending is not cut down to another word' );
		$this->assertTrue( DocsPress_Search::matches( 'using', 'uses it' ) && DocsPress_Search::matches( 'note', 'noting it' ), 'forms that drop a final e match' );
		$this->assertTrue( DocsPress_Search::score( array( 'delete' => 1.0, 'article' => 1.0 ), array( array( 6, 'delete an article' ) ), 'delete an article' ) > 12, 'the whole question with its common words earns the phrase bonus' );
		$this->assertTrue( DocsPress_Search::matches( '文档', 'docspress 中文文档搜索' ), 'text without spaces matches anywhere' );

		$german = static function () {
			return 'de_DE';
		};
		add_filter( 'locale', $german );
		$size  = self::doc( 'S Größe ändern', self::$sr['setup'], 42 );
		$found = self::search_ids( self::search( array( 's' => 'Größe', 'format' => 'json' ) ) );
		remove_filter( 'locale', $german );
		$this->assertTrue( in_array( $size, $found, true ), 'a German site finds words with umlauts' );

		wp_delete_post( $move, true );
		wp_delete_post( $markdown, true );
		wp_delete_post( $size, true );
	}

	public function test_phrases_from_the_filter_raise_a_doc() {
		$order   = static fn () => array_values( array_intersect( array_keys( DocsPress_Search::rank( 'giraffe zebra' ) ), array( self::$sr['blocks'], self::$sr['shared'] ) ) );
		$phrases = static fn ( $phrases, $post ) => $post->ID === self::$sr['shared'] ? array( 'giraffe' ) : $phrases;
		$this->assertSame( array( self::$sr['blocks'], self::$sr['shared'] ), $order() );

		add_filter( 'docspress_search_phrases', $phrases, 10, 2 );
		$raised = $order();
		remove_filter( 'docspress_search_phrases', $phrases, 10 );
		$this->assertSame( array( self::$sr['shared'], self::$sr['blocks'] ), $raised );
	}

	public function test_matches_in_other_docs_cannot_crowd_the_readers_documentation_out_of_the_results() {
		$many = array();
		for ( $i = 0; $i < 55; $i++ ) {
			$many[] = self::doc( "S Quokka block $i", self::$sr['basics'], 10 + $i );
		}
		$mine = self::doc( 'S Habitat', self::$sr['setup'], 20 );
		wp_update_post( array( 'ID' => $mine, 'post_content' => 'A quokka lives here.' ) );
		$data = self::search( array( 's' => 'quokka', 'format' => 'json', 'documentation' => self::$sr['alpha'] ) );
		$this->assertSame( 'S Alpha', $data['groups'][0]['documentation']['title'] ?? null, 'Alpha group first' );
		$this->assertSame( array( $mine ), wp_list_pluck( $data['groups'][0]['items'], 'id' ), 'Alpha match kept' );
		foreach ( array_merge( $many, array( $mine ) ) as $id ) {
			wp_delete_post( $id, true );
		}
	}
}
