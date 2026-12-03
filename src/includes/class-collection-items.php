<?php
/**
 * Collection items: shared articles placed in a collection and custom links.
 *
 * A documentation is a root `docs` post, a collection is its first-level child and an article
 * sits below a collection. A shared article is a `docs` post flagged with the shared meta;
 * it appears in other collections through a `docspress_item` post of the `shared` kind.
 * A custom link is a `docspress_item` post of the `link` kind. Items keep their place in
 * a collection with `post_parent` and `menu_order`, alongside the collection's articles.
 *
 * @package @@plugin_name
 */

/**
 * Collection items class.
 */
class DocsPress_Collection_Items {
    const POST_TYPE    = 'docspress_item';
    const SHARED_META  = 'docspress_shared';
    const KIND_META    = 'docspress_item_kind';
    const URL_META     = 'docspress_url';
    const ARTICLE_META = 'docspress_article';
    const REQUEST_META = '_docspress_request_id';

    /**
     * IDs of shared articles stored at the root of the docs tree.
     *
     * @var int[]|null
     */
    private static $shared_root_ids = null;

    /**
     * Hook the post type.
     */
    public static function init() {
        add_action( 'init', array( __CLASS__, 'register_post_type' ) );
        add_action( 'save_post_docs', array( __CLASS__, 'forget_shared_roots' ) );
    }

    /**
     * Register the non-public post type that stores collection items.
     */
    public static function register_post_type() {
        register_post_type(
            self::POST_TYPE,
            array(
                'labels'              => array(
                    'name'          => __( 'Docs collection items', '@@text_domain' ),
                    'singular_name' => __( 'Docs collection item', '@@text_domain' ),
                ),
                'public'              => false,
                'publicly_queryable'  => false,
                'exclude_from_search' => true,
                'show_ui'             => false,
                'show_in_rest'        => false,
                'show_in_nav_menus'   => false,
                'hierarchical'        => false,
                'rewrite'             => false,
                'query_var'           => false,
                'can_export'          => true,
                'map_meta_cap'        => true,
                'capability_type'     => array( 'doc', 'docs' ),
                'supports'            => array( 'title', 'page-attributes', 'custom-fields' ),
            )
        );
    }

    /**
     * Whether a docs post is a shared article.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function is_shared( $post_id ) {
        return '1' === get_post_meta( $post_id, self::SHARED_META, true );
    }

    /**
     * IDs of shared articles that sit at the root of the docs tree, so documentation lists skip them.
     *
     * @return int[]
     */
    public static function get_shared_root_ids() {
        if ( null === self::$shared_root_ids ) {
            self::$shared_root_ids = array_map(
                'intval',
                get_posts(
                    array(
                        'post_type'      => 'docs',
                        'post_status'    => 'any',
                        'post_parent'    => 0,
                        'fields'         => 'ids',
                        'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
                        'meta_key'       => self::SHARED_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                        'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                    )
                )
            );
        }

        return self::$shared_root_ids;
    }

    /**
     * Drop the cached shared root IDs after a docs post changes.
     */
    public static function forget_shared_roots() {
        self::$shared_root_ids = null;
    }

    /**
     * Validate a custom link address.
     *
     * Accepts absolute http(s) addresses with a host and site-relative paths.
     *
     * @param string $url Address typed by the user.
     * @return string|false Clean address, or false when it is not valid.
     */
    public static function sanitize_link_url( $url ) {
        $url = trim( (string) $url );

        if ( '' === $url || preg_match( '/\s/', $url ) ) {
            return false;
        }

        if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
            return esc_url_raw( $url );
        }

        $parts = wp_parse_url( $url );

        if (
            ! $parts ||
            empty( $parts['scheme'] ) ||
            ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ||
            empty( $parts['host'] ) ||
            ! preg_match( '/^[a-z0-9.-]+$/i', $parts['host'] ) ||
            ( false === strpos( $parts['host'], '.' ) && 'localhost' !== strtolower( $parts['host'] ) )
        ) {
            return false;
        }

        $clean = esc_url_raw( $url, array( 'http', 'https' ) );

        return $clean ? $clean : false;
    }
}

DocsPress_Collection_Items::init();
