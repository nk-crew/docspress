<?php
/**
 * Docs search: articles the current reader may open, grouped by documentation.
 *
 * @package @@plugin_name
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
     * Most docs read from the database for one search.
     *
     * @var int
     */
    const LIMIT = 50;

    /**
     * Query variable: a user whose own password-protected docs a query keeps, leaving out everyone else's.
     *
     * @var string
     */
    const OWN_PASSWORDS = 'docspress_own_passwords';

    /**
     * Hook in methods.
     */
    public static function init() {
        add_filter( 'posts_where', array( __CLASS__, 'own_passwords_where' ), 10, 2 );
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
     * Search the docs.
     *
     * @param string $search     Search words.
     * @param int    $current_id Documentation the reader is in; its results come first.
     * @return array[] Groups: array( documentation => array( id, title, url ), current => bool, items => array[] ).
     *                 Item: array( id, title, url, collection, heading => array( id, text )|null, excerpt ).
     */
    public static function find( $search, $current_id = 0 ) {
        $terms = self::terms( $search );

        if ( ! $terms ) {
            return array();
        }

        $single     = DocsPress_Single_Documentation::public_id();
        $current_id = $current_id ? (int) $current_id : $single;

        // The reader's documentation is searched on its own too, so matches elsewhere cannot crowd it out of the limit.
        $posts = $current_id ? self::query( $search, self::documentation_ids( $current_id ) ) : array();

        if ( ! $single || $current_id !== $single ) {
            foreach ( self::query( $search ) as $post ) {
                $posts[ $post->ID ] = $post;
            }
        }

        self::prime_ancestors( $posts );

        $groups = array();

        foreach ( $posts as $post ) {
            if ( ! self::can_read( $post ) ) {
                continue;
            }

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
     * Docs matching the search words, best match first.
     *
     * @param string     $search Search words.
     * @param int[]|null $ids    Docs to search in, or null for all.
     * @return WP_Post[] By ID.
     */
    private static function query( $search, $ids = null ) {
        if ( array() === $ids ) {
            return array();
        }

        $args = array_merge(
            array(
                'post_type'           => 'docs',
                's'                   => wp_slash( $search ),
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
            $posts[ $post->ID ] = $post;
        }

        return $posts;
    }

    /**
     * A doc, every doc below it the current reader may open, and the shared articles it places.
     *
     * @param int $root_id Documentation or other root doc ID.
     * @return int[]
     */
    public static function documentation_ids( $root_id ) {
        global $wpdb;

        $children = array();

        // One light query instead of get_pages(), whose status filter cannot follow per-post read rights.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_parent, post_status FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( 'publish', 'private' )", 'docs' ) );

        foreach ( $rows as $row ) {
            $children[ (int) $row->post_parent ][] = $row;
        }

        if ( $root_id && DocsPress_Single_Documentation::id() === (int) $root_id ) {
            foreach ( DocsPress_Single_Documentation::collections( $root_id ) as $id ) {
                $post = get_post( $id );
                if ( $post && self::can_read( $post ) ) {
                    $children[ $root_id ][] = $post;
                }
            }
        }

        $ids  = array( (int) $root_id => true );
        $next = array( (int) $root_id );

        for ( $i = 0; isset( $next[ $i ] ); $i++ ) {
            foreach ( $children[ $next[ $i ] ] ?? array() as $row ) {
                $id = (int) $row->ID;

                if ( ! isset( $ids[ $id ] ) && ( 'publish' === $row->post_status || current_user_can( 'read_post', $id ) ) ) {
                    $ids[ $id ] = true;
                    $next[]     = $id;
                }
            }
        }

        if ( $root_id && DocsPress_Single_Documentation::id() === (int) $root_id ) {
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
     * Search words, lowercased, quotes dropped.
     *
     * @param string $search Search words.
     * @return string[]
     */
    private static function terms( $search ) {
        $words = preg_split( '/\s+/u', mb_strtolower( trim( str_replace( '"', ' ', (string) $search ) ) ) );

        return array_values( array_filter( array_unique( $words ), 'strlen' ) );
    }

    /**
     * Load the parents of every result in one query per tree level.
     *
     * @param WP_Post[] $posts Results.
     */
    private static function prime_ancestors( $posts ) {
        $seen = array();
        $next = wp_list_pluck( $posts, 'post_parent' );

        while ( $next ) {
            $ids = array_diff( array_unique( array_filter( array_map( 'intval', $next ) ) ), $seen );

            if ( ! $ids ) {
                break;
            }

            _prime_post_caches( $ids, false, false );
            $seen = array_merge( $seen, $ids );
            $next = array();

            foreach ( $ids as $id ) {
                $parent = get_post( $id );
                $next[] = $parent ? $parent->post_parent : 0;
            }
        }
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
        $text  = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( str_replace( '<', ' <', strip_shortcodes( $post->post_content ) ) ), ENT_QUOTES, 'UTF-8' ) ) );
        $intro = '' !== $post->post_excerpt ? self::plain( wp_strip_all_tags( $post->post_excerpt ) ) : wp_trim_words( $text, 24 );
        $at    = mb_stripos( $text, $terms[0] );

        if ( false === $at || false !== mb_stripos( self::title( $post ), $terms[0] ) ) {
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

        foreach ( $terms as $term ) {
            if ( false !== mb_stripos( $text, $term ) ) {
                ++$count;
            }
        }

        return $count;
    }
}

DocsPress_Search::init();
