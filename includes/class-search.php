<?php
/**
 * Docs search: articles the current reader may open, grouped by documentation.
 *
 * @package docspress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Docs search.
 */
class DocsPress_Search {
	/**
	 * Most results shown for one documentation.
	 *
	 * @var int
	 */
	const PER_DOCUMENTATION = 5;

	/**
	 * Most docs read from the database for one search, before they are ranked.
	 *
	 * @var int
	 */
	const LIMIT = 100;

	/**
	 * Query variable: a user whose own password-protected docs a query keeps, leaving out everyone else's.
	 *
	 * @var string
	 */
	const OWN_PASSWORDS = 'docspress_own_passwords';

	/**
	 * Query variable: search words a doc needs at least one of, best candidates first.
	 *
	 * @var string
	 */
	const ANY_WORDS = 'docspress_any_words';

	/**
	 * Query variable: the post IDs are already ranked, so WordPress must not add its own search.
	 *
	 * @var string
	 */
	const RANKED = 'docspress_ranked';

	/**
	 * English words too common to tell articles apart. Kept in step with DocsPress Pro's source search.
	 *
	 * @var string[]
	 */
	const STOP = array( 'a', 'an', 'and', 'are', 'be', 'can', 'do', 'does', 'for', 'from', 'have', 'how', 'i', 'in', 'is', 'it', 'my', 'of', 'on', 'or', 'the', 'to', 'was', 'what', 'when', 'where', 'which', 'who', 'will', 'with', 'you', 'your' );

	/**
	 * Weight of a match in each part of an article.
	 *
	 * @var int[]
	 */
	const WEIGHTS = array(
		'heading'    => 6,
		'title'      => 5,
		'collection' => 4,
		'excerpt'    => 4,
		'text'       => 3,
		'phrases'    => 2,
	);

	/**
	 * Parts of the docs one search has read, by ID, so a doc ranked twice is read once. Null outside a search.
	 *
	 * @var array[]|null
	 */
	private static $parts = null;

	/**
	 * Hook in methods.
	 */
	public static function init() {
		add_filter( 'posts_where', array( __CLASS__, 'own_passwords_where' ), 10, 2 );
		add_filter( 'posts_clauses', array( __CLASS__, 'any_words_clauses' ), 10, 2 );
		add_filter( 'posts_search', array( __CLASS__, 'ranked_search' ), 10, 2 );
	}

	/**
	 * Whether the current reader may see a doc in search results: published, private only with
	 * the right to read it, password-protected only for those who can edit it.
	 *
	 * @param WP_Post $post Doc.
	 * @return bool
	 */
	public static function can_read( $post ) {
		if ( ! DocsPress_Help_Center::is_readable( $post ) ) {
			return false;
		}

		return '' === $post->post_password || current_user_can( 'edit_post', $post->ID );
	}

	/**
	 * Query arguments that leave out, before any limit, the password-protected docs the current reader cannot edit.
	 *
	 * @return array
	 */
	public static function password_args() {
		$cap = get_post_type_object( 'docs' )->cap;

		if ( current_user_can( $cap->edit_others_posts ) ) {
			return array();
		}

		if ( current_user_can( $cap->edit_posts ) ) {
			return array( self::OWN_PASSWORDS => get_current_user_id() );
		}

		return array( 'has_password' => false );
	}

	/**
	 * Keep only the reader's own password-protected docs in a query that asks for it.
	 *
	 * @param string   $where WHERE clause.
	 * @param WP_Query $query Query.
	 * @return string
	 */
	public static function own_passwords_where( $where, $query ) {
		$user_id = (int) $query->get( self::OWN_PASSWORDS );

		if ( $user_id ) {
			global $wpdb;

			$where .= $wpdb->prepare( " AND ( {$wpdb->posts}.post_password = '' OR {$wpdb->posts}.post_author = %d )", $user_id );
		}

		return $where;
	}

	/**
	 * Keep docs that contain any of the query's search words, those with matches in the title first.
	 * Substrings of word stems are a superset of what the ranking counts, so no match is lost here.
	 *
	 * @param string[] $clauses Query clauses.
	 * @param WP_Query $query   Query.
	 * @return string[]
	 */
	public static function any_words_clauses( $clauses, $query ) {
		$words = $query->get( self::ANY_WORDS );

		if ( ! $words || ! is_array( $words ) ) {
			return $clauses;
		}

		global $wpdb;

		$any   = array();
		$count = array();
		$score = array();

		foreach ( $words as $word ) {
			$like    = '%' . $wpdb->esc_like( self::prefix( $word ) ) . '%';
			$has     = $wpdb->prepare( "{$wpdb->posts}.post_title LIKE %s OR {$wpdb->posts}.post_excerpt LIKE %s OR {$wpdb->posts}.post_content LIKE %s", $like, $like, $like );
			$any[]   = $has;
			$count[] = "( $has )";
			$score[] = $wpdb->prepare( "5 * ( {$wpdb->posts}.post_title LIKE %s ) + 4 * ( {$wpdb->posts}.post_excerpt LIKE %s ) + 3 * ( {$wpdb->posts}.post_content LIKE %s )", $like, $like, $like );
		}

		// Docs with more of the words come first, so a common word in many titles cannot push out the doc with a rare one.
		$clauses['where']  .= ' AND ( ' . implode( ' OR ', $any ) . ' )';
		$clauses['orderby'] = '( ' . implode( ' + ', $count ) . ' ) DESC, ( ' . implode( ' + ', $score ) . " ) DESC, {$wpdb->posts}.menu_order ASC, {$wpdb->posts}.ID ASC";

		return $clauses;
	}

	/**
	 * Leave out WordPress's own search, which needs every word, from a query of already ranked docs.
	 *
	 * @param string   $search Search clause.
	 * @param WP_Query $query  Query.
	 * @return string
	 */
	public static function ranked_search( $search, $query ) {
		return $query->get( self::RANKED ) ? '' : $search;
	}

	/**
	 * Search words of a question: lowercased, without accents and punctuation, common English words left out
	 * unless nothing else is left.
	 *
	 * @param string $search Search words.
	 * @return string[]
	 */
	public static function words( $search ) {
		$all   = array_values( array_unique( array_filter( explode( ' ', self::normalize( (string) $search ) ), 'strlen' ) ) );
		$words = array_values( array_diff( $all, self::STOP ) );

		return array_slice( $words ? $words : $all, 0, 16 );
	}

	/**
	 * Search words as typed, for the database: remove_accents() spells some letters out for the site's
	 * locale, such as ö as oe in German, and no collation matches that against the stored text.
	 *
	 * @param string $search Search words.
	 * @return string[]
	 */
	public static function typed_words( $search ) {
		$words = self::words( $search );
		$typed = array();
		foreach ( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( (string) $search ), -1, PREG_SPLIT_NO_EMPTY ) as $token ) {
			if ( in_array( self::normalize( $token ), $words, true ) ) {
				$typed[ $token ] = $token;
			}
		}

		// One word can have many spellings, and each adds conditions to the query.
		return $typed ? array_slice( array_values( $typed ), 0, 16 ) : $words;
	}

	/**
	 * Text as search words see it: lowercased, accents and punctuation removed.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function normalize( $text ) {
		return trim( (string) preg_replace( '/[^\p{L}\p{N}]+/u', ' ', mb_strtolower( remove_accents( $text ) ) ) );
	}

	/**
	 * Regular expression, without delimiters, for a whole word and its English forms, such as comment,
	 * comments and commenting, in text padded by spaces.
	 *
	 * @param string $word Normalized word.
	 * @return string
	 */
	public static function pattern( $word ) {
		$stem  = self::stem( $word );
		$forms = array( preg_quote( $word, '/' ) . '(s|es|d|ed|ing)?' );

		if ( $stem !== $word ) {
			$forms[] = preg_quote( $stem, '/' ) . '(s|es|e|d|ed|ing)?';
		}

		// A word ending in a single e drops it before -ing: note, noting.
		foreach ( array_unique( array( $word, $stem ) ) as $form ) {
			if ( mb_strlen( $form ) >= 3 && preg_match( '/[^e]e$/', $form ) ) {
				$forms[] = preg_quote( substr( $form, 0, -1 ), '/' ) . 'ing';
			}
		}

		return ' (' . implode( '|', $forms ) . ') ';
	}

	/**
	 * Whether a text contains a word. Scripts written without spaces between words, such as Chinese,
	 * Japanese and Thai, match anywhere in the text.
	 *
	 * @param string $word Normalized word.
	 * @param string $text Normalized text.
	 * @return bool
	 */
	public static function matches( $word, $text ) {
		if ( preg_match( '/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}\p{Lao}\p{Khmer}\p{Myanmar}]/u', $word ) ) {
			return false !== mb_strpos( $text, $word );
		}

		return (bool) preg_match( '/' . self::pattern( $word ) . '/u', ' ' . $text . ' ' );
	}

	/**
	 * Give a word more weight the fewer texts use it.
	 *
	 * @param string[] $words Search words.
	 * @param string[] $texts Normalized text of each candidate.
	 * @return float[] Weight of each word.
	 */
	public static function weights( $words, $texts ) {
		$weights = array();

		foreach ( $words as $word ) {
			$uses             = count(
				array_filter(
					$texts,
					static function ( $text ) use ( $word ) {
						return self::matches( $word, $text );
					}
				)
			);
			$weights[ $word ] = log( 1 + count( $texts ) / max( 1, $uses ) );
		}

		return $weights;
	}

	/**
	 * Score one part of an article: each word found in a field adds its weight times the field's,
	 * and the whole question found in a field adds twice the field's weight.
	 *
	 * @param float[] $weights Weight of each search word.
	 * @param array[] $fields  Pairs of field weight and normalized text.
	 * @param string  $phrase  Normalized question for the phrase bonus; the search words by default.
	 * @return float
	 */
	public static function score( $weights, $fields, $phrase = null ) {
		$words  = array_map( 'strval', array_keys( $weights ) );
		$phrase = ' ' . ( null === $phrase ? implode( ' ', $words ) : $phrase ) . ' ';
		$score  = 0;

		foreach ( $fields as list( $weight, $text ) ) {
			if ( substr_count( trim( $phrase ), ' ' ) && false !== strpos( ' ' . $text . ' ', $phrase ) ) {
				$score += 2 * $weight;
			}

			foreach ( $words as $word ) {
				if ( self::matches( $word, $text ) ) {
					$score += $weights[ $word ] * $weight;
				}
			}
		}

		return $score;
	}

	/**
	 * Docs the current reader may open, best match first.
	 *
	 * @param string     $search Search words.
	 * @param int[]|null $ids    Docs to search in, or null for all.
	 * @return WP_Post[] By ID.
	 */
	public static function rank( $search, $ids = null ) {
		$words = self::words( $search );
		$posts = $words ? array_filter( self::query( self::typed_words( $search ), $ids ), array( __CLASS__, 'can_read' ) ) : array();

		if ( ! $posts ) {
			return array();
		}

		$parts = array();
		foreach ( $posts as $id => $post ) {
			$parts[ $id ] = self::$parts[ $id ] ?? self::parts( $post, $words );

			if ( null !== self::$parts ) {
				self::$parts[ $id ] = $parts[ $id ];
			}
		}

		// The phrase keeps its common words, so "delete an article" matches a heading that says just that.
		$phrase = self::normalize( $search );

		$weights = self::weights(
			$words,
			array_map(
				static function ( $part ) {
					return implode( ' ', array_column( $part, 1 ) );
				},
				$parts
			)
		);

		$scores = array();
		foreach ( $parts as $id => $part ) {
			$fixed = array_values(
				array_filter(
					$part,
					static function ( $field ) {
						return 'section' !== $field[2];
					}
				)
			);
			$best  = 0;

			foreach ( $part as $section ) {
				if ( 'section' !== $section[2] ) {
					continue;
				}

				$best = max( $best, self::score( $weights, array_merge( $fixed, $section[3] ), $phrase ) );
			}

			if ( $best > 0 ) {
				$scores[ $id ] = $best;
			}
		}

		uksort(
			$scores,
			static function ( $a, $b ) use ( $scores, $posts ) {
				return array( $scores[ $b ], $posts[ $a ]->menu_order, $a ) <=> array( $scores[ $a ], $posts[ $b ]->menu_order, $b );
			}
		);

		$ranked = array();
		foreach ( array_keys( $scores ) as $id ) {
			$ranked[ $id ] = $posts[ $id ];
		}

		return $ranked;
	}

	/**
	 * The parts of a doc the ranking reads, normalized: title, collection, description, phrases from the
	 * `docspress_search_phrases` filter, and one section per heading.
	 *
	 * @param WP_Post  $post  Doc.
	 * @param string[] $words Search words.
	 * @return array[] Each: array( weight, text, kind, section fields ).
	 */
	private static function parts( $post, $words ) {
		$parent = $post->post_parent ? get_post( $post->post_parent ) : null;

		/**
		 * Extra phrases a doc can be found by, such as the terms a text model suggests for it.
		 *
		 * @param string[] $phrases Phrases.
		 * @param WP_Post  $post    Doc.
		 * @param string[] $words   Search words.
		 */
		$phrases = (array) apply_filters( 'docspress_search_phrases', array(), $post, $words );

		$parts = array(
			array( self::WEIGHTS['title'], self::normalize( self::title( $post ) ), 'field' ),
			array( self::WEIGHTS['collection'], $parent ? self::normalize( self::title( $parent ) ) : '', 'field' ),
			array( self::WEIGHTS['excerpt'], self::normalize( wp_strip_all_tags( $post->post_excerpt ) ), 'field' ),
			array( self::WEIGHTS['phrases'], self::normalize( implode( ' ', array_map( 'strval', $phrases ) ) ), 'field' ),
		);

		$split = preg_split( '/<h[23][^>]*>(.*?)<\/h[23]>/is', $post->post_content, -1, PREG_SPLIT_DELIM_CAPTURE );
		$count = count( $split );

		for ( $i = -1; $i < $count; $i += 2 ) {
			$heading = $i >= 0 ? self::normalize( html_entity_decode( wp_strip_all_tags( $split[ $i ] ), ENT_QUOTES, 'UTF-8' ) ) : '';
			$text    = isset( $split[ $i + 1 ] ) ? self::normalize( html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', strip_shortcodes( $split[ $i + 1 ] ) ) ), ENT_QUOTES, 'UTF-8' ) ) : '';
			$parts[] = array(
				0,
				$heading . ' ' . $text,
				'section',
				array(
					array( self::WEIGHTS['heading'], $heading ),
					array( self::WEIGHTS['text'], $text ),
				),
			);
		}

		return $parts;
	}

	/**
	 * A word without its English ending, for the database to find its other forms.
	 *
	 * @param string $word Normalized word.
	 * @return string
	 */
	private static function stem( $word ) {
		if ( preg_match( '/(?:[sxz]|[cs]h)es$/', $word ) ) {
			$stem = substr( $word, 0, -2 );
		} elseif ( preg_match( '/(ing|ed)$/', $word, $suffix ) ) {
			$stem = substr( $word, 0, -strlen( $suffix[1] ) );
		} elseif ( preg_match( '/[^s]s$/', $word ) ) {
			$stem = substr( $word, 0, -1 );
		} else {
			return $word;
		}

		return mb_strlen( $stem ) >= 2 ? $stem : $word;
	}

	/**
	 * The start that every form pattern() matches shares, for the database and the excerpt to look for.
	 *
	 * @param string $word Word.
	 * @return string
	 */
	private static function prefix( $word ) {
		$stem = self::stem( $word );

		return mb_strlen( $stem ) >= 3 && preg_match( '/[^e]e$/', $stem ) ? substr( $stem, 0, -1 ) : $stem;
	}

	/**
	 * Search the docs.
	 *
	 * @param string $search     Search words.
	 * @param int    $current_id Documentation the reader is in; its results come first.
	 * @return array[] Groups: array( documentation => array( id, title, url ), current => bool, items => array[] ).
	 *                 Item: array( id, title, url, collection, heading => array( id, text )|null, excerpt ).
	 */
	public static function find( $search, $current_id = 0 ) {
		$terms = self::words( $search );

		if ( ! $terms ) {
			return array();
		}

		$single     = DocsPress_Single_Documentation::public_id();
		$current_id = $current_id ? (int) $current_id : $single;

		// The reader's documentation is searched on its own too, so matches elsewhere cannot crowd it out of the limit.
		self::$parts = array();
		try {
			$posts = $current_id ? self::rank( $search, self::documentation_ids( $current_id ) ) : array();

			if ( ! $single || $current_id !== $single ) {
				$posts += self::rank( $search );
			}
		} finally {
			self::$parts = null;
		}

		$groups = array();

		foreach ( $posts as $post ) {
			$place = self::place( $post, (int) $current_id );

			if ( ! $place ) {
				continue;
			}

			$documentation_id = $place['documentation'];

			if ( ! isset( $groups[ $documentation_id ] ) ) {
				$groups[ $documentation_id ] = array(
					'documentation' => array(
						'id'    => $documentation_id,
						'title' => $single === $documentation_id ? docspress()->get_docs_page_title() : self::title( $documentation_id ),
						'url'   => $single === $documentation_id ? DocsPress_Help_Center_View::docs_home_url() : get_permalink( $documentation_id ),
					),
					'current'       => $single !== $documentation_id && $current_id === $documentation_id,
					'items'         => array(),
				);
			}

			if ( count( $groups[ $documentation_id ]['items'] ) >= self::PER_DOCUMENTATION ) {
				continue;
			}

			$heading = self::heading( $post, $terms );
			$url     = $post->ID === $documentation_id ? get_permalink( $post ) : DocsPress_Help_Center::article_url( $post->ID, $documentation_id );

			$groups[ $documentation_id ]['items'][] = array(
				'id'         => $post->ID,
				'title'      => self::title( $post ),
				'url'        => $heading ? $url . '#' . rawurlencode( $heading['id'] ) : $url,
				'collection' => $place['collection'] ? self::plain( DocsPress_Help_Center::nav_title( $place['collection'] ) ) : '',
				'heading'    => $heading,
				'excerpt'    => self::excerpt( $post, $terms ),
			);
		}

		$groups = array_values( $groups );

		// The reader's documentation first, the others in order of their best result.
		usort(
			$groups,
			static function ( $a, $b ) {
				return (int) $b['current'] - (int) $a['current'];
			}
		);

		return $groups;
	}

	/**
	 * Where to send a reader with no results: the collections of their documentation, or the docs.
	 *
	 * @param int $current_id Documentation the reader is in.
	 * @return array array( title => string, items => array( array( title, url ) ) ).
	 */
	public static function browse( $current_id ) {
		$single        = DocsPress_Single_Documentation::public_id();
		$current_id    = $current_id ? (int) $current_id : $single;
		$documentation = $current_id ? get_post( $current_id ) : null;

		if ( $documentation && DocsPress_Help_Center::is_documentation( $documentation ) && DocsPress_Help_Center::is_readable( $documentation ) ) {
			$items = array();

			foreach ( DocsPress_Help_Center::get_nav( $documentation->ID ) as $group ) {
				$url = '' !== $group['url'] ? $group['url'] : ( $group['items'][0]['url'] ?? '' );

				if ( '' !== $group['title'] && '' !== $url ) {
					$items[] = array(
						'title' => self::plain( $group['title'] ),
						'url'   => $url,
					);
				}
			}

			return array(
				'title' => $current_id === $single ? '' : self::title( $documentation ),
				'items' => $items,
			);
		}

		$items = array();

		foreach ( DocsPress_Help_Center::get_documentation_ids() as $id ) {
			$items[] = array(
				'title' => self::title( $id ),
				'url'   => get_permalink( $id ),
			);
		}

		return array(
			'title' => '',
			'items' => $items,
		);
	}

	/**
	 * JSON answer of the search route.
	 *
	 * @param WP_REST_Request $request Search request.
	 * @return WP_REST_Response
	 */
	public static function rest_response( $request ) {
		$current_id = (int) $request['documentation'];
		$groups     = self::find( $request['s'], $current_id );

		return rest_ensure_response(
			array(
				'groups' => $groups,
				'browse' => $groups ? null : self::browse( $current_id ),
			)
		);
	}

	/**
	 * Docs that contain any of the search words, likely best matches first.
	 *
	 * @param string[]   $words Search words.
	 * @param int[]|null $ids   Docs to search in, or null for all.
	 * @return WP_Post[] By ID.
	 */
	private static function query( $words, $ids = null ) {
		if ( array() === $ids ) {
			return array();
		}

		$args = array_merge(
			array(
				'post_type'           => 'docs',
				self::ANY_WORDS       => $words,
				'posts_per_page'      => self::LIMIT,
				'no_found_rows'       => true,
				'ignore_sticky_posts' => true,
			),
			self::password_args()
		);

		if ( null !== $ids ) {
			$args['post__in'] = $ids;
		}

		$posts = array();

		foreach ( ( new WP_Query( $args ) )->posts as $post ) {
			$posts[ $post->ID ] = self::without_hidden_blocks( $post );
		}

		DocsPress_Help_Center::prime_ancestors( $posts );

		return $posts;
	}

	/**
	 * A doc with the text its page shows. WordPress prints nothing for a block that the editor hides everywhere,
	 * unless the plugin of the block is gone.
	 *
	 * @param WP_Post $post Doc.
	 * @return WP_Post
	 */
	private static function without_hidden_blocks( $post ) {
		if ( ! str_contains( $post->post_content, '"blockVisibility"' ) ) {
			return $post;
		}

		$post               = clone $post;
		$post->post_content = traverse_and_serialize_blocks(
			parse_blocks( $post->post_content ),
			static function ( &$block ) {
				if ( false === ( $block['attrs']['metadata']['blockVisibility'] ?? null ) && WP_Block_Type_Registry::get_instance()->is_registered( $block['blockName'] ) ) {
					$block = array(
						'blockName'    => null,
						'attrs'        => array(),
						'innerBlocks'  => array(),
						'innerHTML'    => '',
						'innerContent' => array(),
					);
				}
			}
		);

		return $post;
	}

	/**
	 * A doc, every doc below it the current reader may open, and the shared articles it places.
	 *
	 * @param int $root_id Documentation or other root doc ID.
	 * @return int[]
	 */
	public static function documentation_ids( $root_id ) {
		global $wpdb;

		$root_id = (int) $root_id;
		$single  = $root_id && DocsPress_Single_Documentation::id() === $root_id;
		$ids     = array( $root_id => true );
		$parents = array( $root_id );

		if ( $single ) {
			foreach ( DocsPress_Single_Documentation::collections( $root_id ) as $id ) {
				$post = get_post( $id );
				if ( $post && self::can_read( $post ) ) {
					$ids[ $id ] = true;
					$parents[]  = $id;
				}
			}
		}

		while ( $parents ) {
			$parent_list = implode( ',', array_map( 'absint', $parents ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The list contains only integers.
			$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_parent, post_status FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'private' ) AND post_parent IN ($parent_list)", 'docs' ) );
			$parents = array();

			// current_user_can() reads each private doc.
			_prime_post_caches( array_map( 'intval', wp_list_pluck( wp_list_filter( $rows, array( 'post_status' => 'private' ) ), 'ID' ) ), false, false );

			foreach ( $rows as $row ) {
				$id = (int) $row->ID;

				if ( ! isset( $ids[ $id ] ) && ( 'publish' === $row->post_status || current_user_can( 'read_post', $id ) ) ) {
					$ids[ $id ] = true;
					$parents[]  = $id;
				}
			}
		}

		if ( $single ) {
			unset( $ids[ $root_id ] );
		}

		return array_merge( array_keys( $ids ), DocsPress_Help_Center::placed_ids( $root_id ) );
	}

	/**
	 * A doc's title as plain text: the title filters turn quotes and ampersands into entities.
	 *
	 * @param int|WP_Post $post Doc.
	 * @return string
	 */
	private static function title( $post ) {
		return self::plain( get_the_title( $post ) );
	}

	/**
	 * Text with its entities decoded.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain( $text ) {
		return html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Documentation and collection a doc shows in, readable all the way up.
	 *
	 * @param WP_Post $post Doc, or the collection a shared article is placed in.
	 * @return array|null array( documentation => int, collection => int ).
	 */
	private static function own_place( $post ) {
		$chain = array_merge( array( (int) $post->ID ), array_map( 'intval', DocsPress_Single_Documentation::ancestors( $post ) ) );

		foreach ( array_slice( $chain, 1 ) as $id ) {
			$ancestor = get_post( $id );

			if ( ! $ancestor || ! DocsPress_Help_Center::is_readable( $ancestor ) ) {
				return null;
			}
		}

		$root = get_post( end( $chain ) );

		if ( ! $root || ! DocsPress_Help_Center::is_documentation( $root ) ) {
			return null;
		}

		$depth = count( $chain );

		return array(
			'documentation' => (int) $root->ID,
			'collection'    => $depth > 2 || ( $depth > 1 && DocsPress_Single_Documentation::id() === $root->ID ) ? $chain[ $depth - 2 ] : 0,
		);
	}

	/**
	 * Documentation and collection to show a result in. A shared article shows in the reader's documentation
	 * when that documentation places it, else where it lives, else in the first documentation that places it.
	 *
	 * @param WP_Post $post       Doc.
	 * @param int     $current_id Documentation the reader is in.
	 * @return array|null array( documentation => int, collection => int ).
	 */
	private static function place( $post, $current_id ) {
		$own = self::own_place( $post );

		if ( ! DocsPress_Collection_Items::is_shared( $post->ID ) ) {
			return $own;
		}

		$places = $own ? array( $own ) : array();
		$items  = get_posts(
			array(
				'post_type'      => DocsPress_Collection_Items::POST_TYPE,
				'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
				'orderby'        => 'menu_order',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => DocsPress_Collection_Items::ARTICLE_META,
						'value' => (string) $post->ID,
					),
					array(
						'key'   => DocsPress_Collection_Items::KIND_META,
						'value' => 'shared',
					),
				),
			)
		);

		foreach ( $items as $item ) {
			$collection = get_post( $item->post_parent );
			$place      = $collection && DocsPress_Help_Center::is_readable( $collection ) ? self::own_place( $collection ) : null;

			if ( $place && $place['documentation'] !== (int) $collection->ID ) {
				$places[] = array(
					'documentation' => $place['documentation'],
					'collection'    => (int) $collection->ID,
				);
			}
		}

		foreach ( $places as $place ) {
			if ( $place['documentation'] === $current_id ) {
				return $place;
			}
		}

		return $places ? $places[0] : null;
	}

	/**
	 * The heading inside the article that matches the most search words.
	 *
	 * @param WP_Post  $post  Article.
	 * @param string[] $terms Search words.
	 * @return array|null array( id => string, text => string ).
	 */
	private static function heading( $post, $terms ) {
		// Render the article only when its stored headings mention a search word.
		if ( ! preg_match_all( '/<h[23][^>]*>(.*?)<\/h[23]>/is', $post->post_content, $found ) ) {
			return null;
		}

		if ( ! array_filter(
			$found[1],
			static function ( $html ) use ( $terms ) {
				return self::count_terms( wp_strip_all_tags( $html ), $terms ) > 0;
			}
		) ) {
			return null;
		}

		$best  = null;
		$score = 0;

		foreach ( DocsPress_Help_Center::get_headings( $post ) as $heading ) {
			$count = self::count_terms( $heading['text'], $terms );

			if ( $count > $score ) {
				$best  = array(
					'id'   => $heading['id'],
					'text' => $heading['text'],
				);
				$score = $count;
			}
		}

		return $best;
	}

	/**
	 * Short plain text for a result: the excerpt when the title matches, else the words around the first match.
	 *
	 * @param WP_Post  $post  Doc.
	 * @param string[] $terms Search words.
	 * @return string
	 */
	private static function excerpt( $post, $terms ) {
		$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', strip_shortcodes( $post->post_content ) ) ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' !== $post->post_excerpt ) {
			$intro = self::plain( wp_strip_all_tags( $post->post_excerpt ) );
		} else {
			$more  = __( '&hellip;', 'default' ); // phpcs:ignore WordPress.WP.I18n.TextDomainMismatch -- Use the WordPress core trim suffix.
			$intro = wp_trim_words( $text, 24, self::plain( wp_kses( $more, array() ) ) );
		}

		$title = self::normalize( self::title( $post ) );
		$at    = false;

		foreach ( $terms as $term ) {
			if ( self::matches( $term, $title ) ) {
				return $intro;
			}
		}

		foreach ( $terms as $term ) {
			if ( preg_match( '/(?<![\p{L}\p{N}])' . preg_quote( self::prefix( $term ), '/' ) . '/iu', $text, $found, PREG_OFFSET_CAPTURE ) ) {
				$at = mb_strlen( substr( $text, 0, $found[0][1] ) );
				break;
			}
		}

		if ( false === $at ) {
			return $intro;
		}

		$start = max( 0, $at - 50 );

		return ( $start > 0 ? '…' : '' ) . trim( mb_substr( $text, $start, 160 ) ) . ( $start + 160 < mb_strlen( $text ) ? '…' : '' );
	}

	/**
	 * How many search words a text contains.
	 *
	 * @param string   $text  Text.
	 * @param string[] $terms Search words.
	 * @return int
	 */
	private static function count_terms( $text, $terms ) {
		$count = 0;
		$text  = self::normalize( $text );

		foreach ( $terms as $term ) {
			if ( self::matches( $term, $text ) ) {
				++$count;
			}
		}

		return $count;
	}
}

DocsPress_Search::init();
