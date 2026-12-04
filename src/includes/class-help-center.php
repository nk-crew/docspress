<?php
/**
 * Help center model: what the reader is looking at and the documentation navigation around it.
 *
 * A documentation is a root `docs` post, a collection is its first-level child and an article sits
 * below a collection. A shared article can be shown in other docs' collections through
 * `docspress_item` placements; opened from such a documentation it carries the `docs_documentation` query
 * argument, so the documentation's sidebar and breadcrumbs follow it on a direct link and after reload.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Help center model.
 */
class DocsPress_Help_Center {
    const DOCUMENTATION_ARG = 'docs_documentation';

    /**
     * Ids classic themes commonly put around the article; anchor-js in 2.x saw them on the page and moved aside.
     *
     * @var string[]
     */
    const PAGE_IDS = array( 'page', 'content', 'main', 'primary', 'secondary', 'masthead', 'colophon', 'comments', 'respond', 'reply-title', 'site-navigation', 'wpadminbar', 'docspress-side' );

    /**
     * Resolved context of the current request.
     *
     * @var array|null
     */
    private static $context = null;

    /**
     * Visible docs and items, loaded once per request.
     *
     * @var array|null
     */
    private static $tree = null;

    /**
     * Built documentation navigation, by documentation ID.
     *
     * @var array
     */
    private static $nav = array();

    /**
     * Rendered article content, by post ID.
     *
     * @var array
     */
    private static $content = array();

    /**
     * Docs whose content is being rendered, by post ID.
     *
     * @var array
     */
    private static $rendering = array();

    /**
     * Hook in.
     */
    public static function init() {
        add_filter( 'the_content', array( __CLASS__, 'filter_content' ), 20 );
        add_action( 'save_post', array( __CLASS__, 'forget' ) );
        add_action( 'deleted_post', array( __CLASS__, 'forget' ) );
    }

    /**
     * Forget everything loaded for this request.
     */
    public static function forget() {
        self::$context = null;
        self::$tree    = null;
        self::$nav     = array();
        self::$content = array();
    }

    /**
     * Context of the current request.
     *
     * @return array {
     *     @type string       $view       home, documentation, article, search or none.
     *     @type WP_Post|null $post       The doc being read (documentation, collection or article).
     *     @type WP_Post|null $documentation    Documentation whose sidebar and breadcrumbs frame the page.
     *     @type WP_Post|null $collection Collection the article is read in.
     *     @type bool         $placed     Whether the article is shown through a shared placement.
     * }
     */
    public static function get_context() {
        if ( null === self::$context ) {
            self::$context = self::resolve_context();
        }

        return self::$context;
    }

    /**
     * Use a given context, for previews outside a docs page.
     *
     * @param array|null $context Context, or null to resolve it again.
     */
    public static function set_context( $context ) {
        self::$context = $context;
    }

    /**
     * Work out the context from the main query.
     *
     * @return array
     */
    private static function resolve_context() {
        $none = self::empty_context( 'none' );

        if ( is_singular( 'docs' ) ) {
            return self::context_for_post( get_queried_object(), self::requested_documentation_slug() );
        }

        if ( self::is_docs_search() ) {
            $context = self::empty_context( 'search' );
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $requested     = isset( $_GET['child_of'] ) && is_scalar( $_GET['child_of'] ) ? (int) $_GET['child_of'] : 0;
            $id            = $requested ? $requested : DocsPress_Single_Documentation::public_id();
            $documentation = $id ? get_post( $id ) : null;

            if ( $documentation && self::is_documentation( $documentation ) && self::is_readable( $documentation ) ) {
                $context['documentation'] = $documentation;
            }

            return $context;
        }

        if ( self::is_docs_home() ) {
            return self::empty_context( 'home' );
        }

        return $none;
    }

    /**
     * Empty context of a view.
     *
     * @param string $view View name.
     * @return array
     */
    public static function empty_context( $view ) {
        return array(
            'view'          => $view,
            'post'          => null,
            'documentation' => null,
            'collection'    => null,
            'placed'        => false,
        );
    }

    /**
     * Whether the main query is a docs search.
     *
     * @return bool
     */
    public static function is_docs_search() {
        if ( ! is_search() ) {
            return false;
        }

        $post_type = get_query_var( 'post_type' );

        return 'docs' === $post_type || array( 'docs' ) === $post_type;
    }

    /**
     * Whether the main query is the docs home.
     *
     * @return bool
     */
    public static function is_docs_home() {
        $page_id = (int) docspress()->get_option( 'docs_page_id', 'docspress_settings', 0 );

        return is_post_type_archive( 'docs' ) || ( $page_id && is_page( $page_id ) );
    }

    /**
     * Documentation slug the reader asked for.
     *
     * @return string
     */
    private static function requested_documentation_slug() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $slug = isset( $_GET[ self::DOCUMENTATION_ARG ] ) && is_string( $_GET[ self::DOCUMENTATION_ARG ] ) ? sanitize_title( wp_unslash( $_GET[ self::DOCUMENTATION_ARG ] ) ) : '';

        return $slug;
    }

    /**
     * Context for reading one doc.
     *
     * @param int|WP_Post $post_id Doc ID or queried post.
     * @param string      $documentation_slug Documentation the reader came from, if any.
     * @return array
     */
    public static function context_for_post( $post_id, $documentation_slug = '' ) {
        $post    = get_post( $post_id );
        $context = self::empty_context( 'article' );

        if ( ! $post || 'docs' !== $post->post_type ) {
            return self::empty_context( 'none' );
        }

        $context['post'] = $post;
        $ancestors       = array_reverse( array_map( 'intval', DocsPress_Single_Documentation::ancestors( $post ) ) );
        $shared_root     = ! $ancestors && DocsPress_Collection_Items::is_shared( $post->ID );

        if ( ! $ancestors && ! $shared_root ) {
            $context['view']          = 'documentation';
            $context['documentation'] = $post;

            return $context;
        }

        $requested = $documentation_slug ? self::find_documentation( $documentation_slug ) : null;

        if ( $requested && ( ! $ancestors || $ancestors[0] !== $requested->ID ) ) {
            $collection = self::find_placement( $post->ID, $requested->ID );

            if ( $collection ) {
                $context['documentation'] = $requested;
                $context['collection']    = $collection;
                $context['placed']        = true;

                return $context;
            }
        }

        if ( $ancestors ) {
            $documentation = get_post( $ancestors[0] );
            $collection    = isset( $ancestors[1] ) ? get_post( $ancestors[1] ) : $post;

            // A published article under a draft or private parent must not reveal that parent.
            if ( $documentation && self::is_readable( $documentation ) ) {
                $context['documentation'] = $documentation;
                $context['collection']    = $collection && self::is_readable( $collection ) ? $collection : null;
            }

            return $context;
        }

        // A shared article from the library: frame it with the first documentation that shows it.
        $collection = self::find_placement( $post->ID, 0 );

        if ( $collection ) {
            $context['documentation'] = get_post( DocsPress_Single_Documentation::parent_id( $collection ) );
            $context['collection']    = $collection;
            $context['placed']        = true;
        }

        return $context;
    }

    /**
     * Readable documentation by slug.
     *
     * @param string $slug Documentation slug.
     * @return WP_Post|null
     */
    public static function find_documentation( $slug ) {
        $tree = self::get_tree();

        foreach ( $tree['children'][0] ?? array() as $id ) {
            $row = $tree['rows'][ $id ];

            if ( $row->post_name === $slug && self::is_documentation( $row ) ) {
                return get_post( $id );
            }
        }

        return null;
    }

    /**
     * Collection of a documentation that shows a shared article through a placement.
     *
     * @param int $article_id Article ID.
     * @param int $documentation_id Documentation ID, or 0 for the first documentation that shows it.
     * @return WP_Post|null
     */
    public static function find_placement( $article_id, $documentation_id ) {
        if ( ! DocsPress_Collection_Items::is_shared( $article_id ) ) {
            return null;
        }

        $docs = $documentation_id ? array( $documentation_id ) : self::get_documentation_ids();

        foreach ( $docs as $id ) {
            foreach ( self::get_nav( $id ) as $group ) {
                if ( ! $group['collection'] ) {
                    continue;
                }

                foreach ( $group['items'] as $item ) {
                    if ( 'shared' === $item['kind'] && $item['id'] === (int) $article_id ) {
                        return get_post( $group['collection'] );
                    }
                }
            }
        }

        return null;
    }

    /**
     * Statuses the current reader may see, as the docs post type's caps allow.
     *
     * @param object $row Post row with ID and post_status.
     * @return bool
     */
    private static function row_is_readable( $row ) {
        if ( DocsPress_Single_Documentation::id() && '' !== $row->post_password && ! current_user_can( 'edit_post', (int) $row->ID ) ) {
            return false;
        }

        if ( 'publish' === $row->post_status ) {
            return true;
        }

        return 'private' === $row->post_status && current_user_can( 'read_post', (int) $row->ID );
    }

    /**
     * Whether the current reader may see a doc.
     *
     * @param WP_Post $post Doc.
     * @return bool
     */
    public static function is_readable( $post ) {
        return $post && self::row_is_readable( $post ) && DocsPress_Single_Documentation::readable_ancestors( $post );
    }

    /**
     * Whether a root doc is a documentation (not a shared article stored at the root).
     *
     * @param object $post Doc or row.
     * @return bool
     */
    public static function is_documentation( $post ) {
        return 0 === DocsPress_Single_Documentation::parent_id( $post ) && 'docs' === $post->post_type && ! DocsPress_Collection_Items::is_shared( (int) $post->ID );
    }

    /**
     * Every readable docs post and collection item, in sidebar order, loaded in two queries.
     *
     * @return array { rows: object[] by ID, children: int[][] by parent ID }
     */
    public static function get_tree() {
        if ( null !== self::$tree ) {
            return self::$tree;
        }

        global $wpdb;

        // Whole rows, so permalinks and titles below come from the post cache instead of one query per doc.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->posts}
                WHERE post_type IN ( %s, %s ) AND post_status IN ( 'publish', 'private' )
                ORDER BY menu_order ASC, post_date DESC, ID ASC",
                'docs',
                DocsPress_Collection_Items::POST_TYPE
            )
        );

        update_post_cache( $rows );

        $tree = array(
            'rows'     => array(),
            'children' => array( 0 => array() ),
        );
        $ids  = array();

        foreach ( $rows as $row ) {
            $row->ID          = (int) $row->ID;
            $row->post_parent = (int) $row->post_parent;
            $row->menu_order  = (int) $row->menu_order;
            $row->has_content = '' !== trim( $row->post_content );

            if ( ! self::row_is_readable( $row ) ) {
                continue;
            }

            unset( $row->post_content );
            $tree['rows'][ $row->ID ] = $row;
            $ids[]                    = $row->ID;
        }

        if ( $ids ) {
            update_meta_cache( 'post', $ids );
        }

        foreach ( $tree['rows'] as $row ) {
            $tree['children'][ DocsPress_Single_Documentation::parent_id( $row ) ][] = $row->ID;
        }

        self::$tree = $tree;

        return $tree;
    }

    /**
     * Readable docs in order.
     *
     * @return int[]
     */
    public static function get_documentation_ids() {
        $tree = self::get_tree();

        return array_values(
            array_filter(
                $tree['children'][0],
                static function ( $id ) use ( $tree ) {
                    return self::is_documentation( $tree['rows'][ $id ] );
                }
            )
        );
    }

    /**
     * Sidebar title of a doc: its short sidebar title when it has one.
     *
     * @param int $id Doc ID.
     * @return string
     */
    public static function nav_title( $id ) {
        $nav_title = (string) get_post_meta( $id, 'nav_title', true );

        return '' !== $nav_title ? $nav_title : get_the_title( $id );
    }

    /**
     * A documentation's navigation: its collections with their articles, shared articles and links,
     * at most two levels. 2.x articles nested deeper are listed flat under their collection.
     * A first-level doc with content and no visible children is an article in a group with no heading.
     *
     * @param int $documentation_id Documentation ID.
     * @return array[] Groups: array( collection => int|0, title => string, items => array[] ).
     */
    public static function get_nav( $documentation_id ) {
        $documentation_id = (int) $documentation_id;

        if ( isset( self::$nav[ $documentation_id ] ) ) {
            return self::$nav[ $documentation_id ];
        }

        $single = $documentation_id && DocsPress_Single_Documentation::id() === $documentation_id;
        if ( $single && ! self::is_readable( get_post( $documentation_id ) ) ) {
            return array();
        }

        $tree   = self::get_tree();
        $groups = array();
        $loose  = null;

        foreach ( $tree['children'][ $documentation_id ] ?? array() as $id ) {
            $row = $tree['rows'][ $id ];

            if ( 'docs' !== $row->post_type ) {
                continue;
            }

            $items = self::flatten( $id, $documentation_id );

            if ( $items || $single ) {
                if ( null !== $loose ) {
                    $groups[] = $loose;
                    $loose    = null;
                }

                $groups[] = array(
                    'collection' => $id,
                    'title'      => self::nav_title( $id ),
                    'url'        => $single || $row->has_content ? get_permalink( $id ) : '',
                    'items'      => $items,
                );
            } elseif ( $row->has_content ) {
                if ( null === $loose ) {
                    $loose = array(
                        'collection' => 0,
                        'title'      => '',
                        'url'        => '',
                        'items'      => array(),
                    );
                }

                $loose['items'][] = self::article_item( $id, $documentation_id, false );
            }
        }

        if ( null !== $loose ) {
            $groups[] = $loose;
        }

        self::$nav[ $documentation_id ] = $groups;

        return $groups;
    }

    /**
     * Items of a collection, deeper 2.x articles flat after their parent.
     *
     * @param int $parent_id  Collection or article ID.
     * @param int $documentation_id Documentation the navigation belongs to.
     * @return array[]
     */
    private static function flatten( $parent_id, $documentation_id ) {
        $tree  = self::get_tree();
        $items = array();

        foreach ( $tree['children'][ $parent_id ] ?? array() as $id ) {
            $row = $tree['rows'][ $id ];

            if ( 'docs' === $row->post_type ) {
                $items[] = self::article_item( $id, $documentation_id, false );
                $items   = array_merge( $items, self::flatten( $id, $documentation_id ) );
                continue;
            }

            $kind = get_post_meta( $id, DocsPress_Collection_Items::KIND_META, true );

            if ( 'link' === $kind ) {
                $url = (string) get_post_meta( $id, DocsPress_Collection_Items::URL_META, true );

                if ( '' === $url ) {
                    continue;
                }

                $items[] = array(
                    'kind'     => 'link',
                    'id'       => $id,
                    'title'    => $row->post_title,
                    'url'      => $url,
                    'external' => self::is_external( $url ),
                );
            } elseif ( 'shared' === $kind ) {
                $article = (int) get_post_meta( $id, DocsPress_Collection_Items::ARTICLE_META, true );

                if ( ! isset( $tree['rows'][ $article ] ) || 'docs' !== $tree['rows'][ $article ]->post_type || ! DocsPress_Collection_Items::is_shared( $article ) ) {
                    continue;
                }

                if ( ! DocsPress_Single_Documentation::readable_ancestors( get_post( $article ) ) ) {
                    continue;
                }

                $item = self::article_item( $article, $documentation_id, true );

                if ( '' !== $row->post_title ) {
                    $item['title'] = $row->post_title;
                }

                $items[] = $item;
            }
        }

        return $items;
    }

    /**
     * Navigation entry for an article.
     *
     * @param int  $id         Article ID.
     * @param int  $documentation_id Documentation the navigation belongs to.
     * @param bool $placed     Shown through a shared placement.
     * @return array
     */
    private static function article_item( $id, $documentation_id, $placed ) {
        return array(
            'kind'     => $placed ? 'shared' : 'article',
            'id'       => $id,
            'title'    => self::nav_title( $id ),
            'url'      => $placed ? self::article_url( $id, $documentation_id ) : get_permalink( $id ),
            'external' => false,
        );
    }

    /**
     * Address of an article read inside a documentation. A shared article living elsewhere carries the documentation.
     *
     * @param int $article_id Article ID.
     * @param int $documentation_id Documentation ID.
     * @return string
     */
    public static function article_url( $article_id, $documentation_id ) {
        $url       = get_permalink( $article_id );
        $ancestors = DocsPress_Single_Documentation::ancestors( get_post( $article_id ) );
        $root      = $ancestors ? (int) end( $ancestors ) : 0;

        if ( ! $documentation_id || $root === (int) $documentation_id ) {
            return $url;
        }

        return add_query_arg( self::DOCUMENTATION_ARG, get_post_field( 'post_name', $documentation_id ), $url );
    }

    /**
     * Shared articles a documentation shows through placements in its collections.
     *
     * @param int $documentation_id Documentation ID.
     * @return int[]
     */
    public static function placed_ids( $documentation_id ) {
        $query = array(
            'post_type'      => 'docs',
            'post_parent'    => (int) $documentation_id,
            'post_status'    => array( 'publish', 'private' ),
            'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
        );

        if ( $documentation_id && DocsPress_Single_Documentation::id() === (int) $documentation_id ) {
            $ids               = DocsPress_Single_Documentation::collections( $documentation_id );
            $query['post__in'] = $ids ? $ids : array( 0 );
            unset( $query['post_parent'] );
        }

        $collections = wp_list_pluck( array_filter( get_posts( $query ), array( __CLASS__, 'is_readable' ) ), 'ID' );

        if ( ! $collections ) {
            return array();
        }

        $items = get_posts(
            array(
                'post_type'       => DocsPress_Collection_Items::POST_TYPE,
                'post_parent__in' => $collections,
                'fields'          => 'ids',
                'posts_per_page'  => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
                'meta_key'        => DocsPress_Collection_Items::KIND_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'      => 'shared', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            )
        );

        update_meta_cache( 'post', $items );

        $ids = array();
        foreach ( $items as $item ) {
            $article = (int) get_post_meta( $item, DocsPress_Collection_Items::ARTICLE_META, true );

            if ( $article && DocsPress_Collection_Items::is_shared( $article ) ) {
                $ids[] = $article;
            }
        }

        return array_values( array_unique( $ids ) );
    }

    /**
     * Run a callback with links to the documentation's shared articles carrying the documentation.
     *
     * @param int      $documentation_id Documentation ID.
     * @param callable $callback   Callback.
     * @return mixed What the callback returns.
     */
    public static function with_documentation_links( $documentation_id, $callback ) {
        $placed = $documentation_id ? self::placed_ids( $documentation_id ) : array();

        if ( ! $placed ) {
            return $callback();
        }

        $slug   = get_post_field( 'post_name', $documentation_id );
        $filter = static function ( $url, $post ) use ( $placed, $slug ) {
            return in_array( (int) $post->ID, $placed, true ) ? add_query_arg( self::DOCUMENTATION_ARG, $slug, $url ) : $url;
        };

        add_filter( 'post_type_link', $filter, 10, 2 );

        try {
            return $callback();
        } finally {
            remove_filter( 'post_type_link', $filter, 10 );
        }
    }

    /**
     * Whether an address leads off this site.
     *
     * @param string $url Address.
     * @return bool
     */
    public static function is_external( $url ) {
        $host = wp_parse_url( $url, PHP_URL_HOST );

        return $host && strtolower( $host ) !== strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
    }

    /**
     * Articles of a documentation in reading order, links left out.
     *
     * @param int $documentation_id Documentation ID.
     * @return array[]
     */
    public static function get_reading_order( $documentation_id ) {
        $order = array();

        // One article placed in two collections is read once, at its first place.
        foreach ( self::get_nav( $documentation_id ) as $group ) {
            foreach ( $group['items'] as $item ) {
                if ( 'link' !== $item['kind'] && ! isset( $order[ $item['id'] ] ) ) {
                    $order[ $item['id'] ] = $item;
                }
            }
        }

        return array_values( $order );
    }

    /**
     * Previous and next articles around the one in the context.
     *
     * @param array $context Context.
     * @return array( previous item|null, next item|null )
     */
    public static function get_adjacent( $context ) {
        if ( empty( $context['documentation'] ) || empty( $context['post'] ) ) {
            return array( null, null );
        }

        $order = self::get_reading_order( $context['documentation']->ID );

        foreach ( $order as $i => $item ) {
            if ( $item['id'] === (int) $context['post']->ID ) {
                return array( $order[ $i - 1 ] ?? null, $order[ $i + 1 ] ?? null );
            }
        }

        return array( null, null );
    }

    /**
     * Group of the documentation navigation for a collection.
     *
     * @param int $documentation_id    Documentation ID.
     * @param int $collection_id Collection ID.
     * @return array|null
     */
    public static function get_group( $documentation_id, $collection_id ) {
        foreach ( self::get_nav( $documentation_id ) as $group ) {
            if ( $group['collection'] === (int) $collection_id ) {
                return $group;
            }
        }

        return null;
    }

    /**
     * Number of articles in a documentation.
     *
     * @param int $documentation_id Documentation ID.
     * @return int
     */
    public static function count_articles( $documentation_id ) {
        return count( self::get_reading_order( $documentation_id ) );
    }

    /**
     * Give h2 and h3 headings of a docs article stable ids, so the table of contents and
     * heading links can point at them.
     *
     * @param string $content Rendered content.
     * @return string
     */
    public static function filter_content( $content ) {
        if ( 'docs' !== get_post_type() || ! is_string( $content ) || '' === $content ) {
            return $content;
        }

        return self::add_heading_ids( $content );
    }

    /**
     * Add ids to h2 and h3 headings that lack one.
     *
     * @param string $html HTML.
     * @return string
     */
    public static function add_heading_ids( $html ) {
        preg_match_all( '/(?<![\w-])id\s*=\s*(["\'])(.*?)\1/i', $html, $existing );
        $used = array_fill_keys( array_merge( wp_is_block_theme() ? array() : self::PAGE_IDS, $existing[2] ), true );

        return preg_replace_callback(
            '/<h([234])((?:\s[^>]*)?)>(.*?)<\/h\1>/is',
            static function ( $found ) use ( &$used ) {
                if ( preg_match( '/(?<![\w-])(?:id\s*=|data-docspress-nav-label(?=\s|=|$))/i', $found[2] ) ) {
                    return $found[0];
                }

                $base = self::urlify( $found[3] );
                $slug = $base;
                $n    = 1;

                while ( isset( $used[ $slug ] ) ) {
                    $slug = $base . '-' . $n;
                    ++$n;
                }

                $used[ $slug ] = true;

                return '<h' . $found[1] . ' id="' . esc_attr( $slug ) . '"' . $found[2] . '>' . $found[3] . '</h' . $found[1] . '>';
            },
            $html
        );
    }

    /**
     * Heading text as an id, the way anchor-js made it in 2.x, so links shared then still land.
     *
     * @param string $html Heading inner HTML.
     * @return string
     */
    public static function urlify( $html ) {
        $text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
        $text = str_replace( "'", '', trim( $text ) );
        $text = preg_replace( '/[& +$,:;=?@"#{}|^~[`%!<>\].\/()*\\\\\n\t\x08\x0B\x{00A0}]/u', '-', $text );
        $text = preg_replace( '/-{2,}/', '-', $text );
        $text = trim( mb_substr( $text, 0, 64 ), '-' );
        $text = mb_strtolower( $text );

        return '' !== $text ? $text : 'section';
    }

    /**
     * Rendered content of an article, cached for the request.
     *
     * @param WP_Post $post Article.
     * @param bool    $full Render the entire introduction on the docs home.
     * @return string
     */
    public static function get_content( $post, $full = false ) {
        $key = $full ? 'full-' . $post->ID : $post->ID;
        if ( isset( self::$content[ $key ] ) ) {
            return self::$content[ $key ];
        }

        $previous        = $GLOBALS['post'] ?? null;
        $GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        setup_postdata( $post );

        self::$rendering[ $post->ID ] = true;

        try {
            $content = $full
                ? preg_replace( '/<!--(?:more.*?|nextpage)-->/', "\n\n", $post->post_content )
                : get_the_content( null, false, $post );
            $content = apply_filters( 'the_content', $content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            $content = str_replace( ']]>', ']]&gt;', $content );
        } finally {
            unset( self::$rendering[ $post->ID ] );
            $GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

            if ( $previous instanceof WP_Post ) {
                setup_postdata( $previous );
            }
        }

        self::$content[ $key ] = $content;

        return $content;
    }

    /**
     * Whether a doc's content is being rendered right now.
     *
     * @param int $post_id Doc ID.
     * @return bool
     */
    public static function is_rendering( $post_id ) {
        return isset( self::$rendering[ (int) $post_id ] );
    }

    /**
     * Headings of an article for the table of contents.
     *
     * @param WP_Post $post Article.
     * @return array[] array( level => 2|3, id => string, text => string ).
     */
    public static function get_headings( $post ) {
        if ( post_password_required( $post ) ) {
            return array();
        }

        preg_match_all( '/<h([23])((?:\s[^>]*)?)>(.*?)<\/h\1>/is', self::get_content( $post ), $matches, PREG_SET_ORDER );

        $headings = array();

        foreach ( $matches as $found ) {
            $text = trim( html_entity_decode( wp_strip_all_tags( $found[3] ), ENT_QUOTES, get_bloginfo( 'charset' ) ) );

            if ( '' !== $text && preg_match( '/(?<![\w-])id\s*=\s*(["\'])(.*?)\1/i', $found[2], $id ) ) {
                $headings[] = array(
                    'level' => (int) $found[1],
                    'id'    => html_entity_decode( $id[2], ENT_QUOTES, get_bloginfo( 'charset' ) ),
                    'text'  => $text,
                );
            }
        }

        return $headings;
    }

    /**
     * Context for a block preview in the editor, from a sample doc.
     *
     * @param string $view Preview view: article, documentation, home or search.
     * @return array
     */
    public static function preview_context( $view ) {
        if ( 'home' === $view ) {
            return self::empty_context( 'home' );
        }

        $docs = self::get_documentation_ids();

        if ( ! $docs ) {
            return self::empty_context( 'home' );
        }

        if ( 'documentation' === $view ) {
            return self::context_for_post( $docs[0] );
        }

        if ( 'search' === $view ) {
            $context                  = self::empty_context( 'search' );
            $context['documentation'] = get_post( $docs[0] );

            return $context;
        }

        foreach ( $docs as $documentation_id ) {
            foreach ( self::get_reading_order( $documentation_id ) as $item ) {
                $context = self::context_for_post( $item['id'], get_post_field( 'post_name', $documentation_id ) );

                if ( 'article' === $context['view'] ) {
                    return $context;
                }
            }
        }

        return self::context_for_post( $docs[0] );
    }
}

DocsPress_Help_Center::init();
