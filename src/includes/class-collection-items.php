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
     * Source docs IDs mapped to local IDs by WordPress Importer.
     *
     * @var int[]
     */
    private static array $imported_docs = array();

    /**
     * Placements missing a target, keyed by local ID, with their source article IDs.
     *
     * @var int[]
     */
    private static array $imported_placements = array();

    /**
     * Destination placement candidates indexed by their decoded GUID.
     *
     * @var array<string, object[]>|null
     */
    private static ?array $local_placements = null;

    /**
     * Hook the post type.
     */
    public static function init() {
        add_action( 'init', array( __CLASS__, 'register_post_type' ) );
        add_action( 'save_post_docs', array( __CLASS__, 'forget_shared_roots' ) );
        add_filter( 'wp_import_posts', array( __CLASS__, 'defer_imported_placements' ) );
        add_filter( 'wp_import_existing_post', array( __CLASS__, 'match_imported_placement' ), 10, 2 );
        add_filter( 'wp_import_post_meta', array( __CLASS__, 'map_imported_post_meta' ), 10, 3 );
        add_action( 'import_end', array( __CLASS__, 'restore_imported_placements' ) );
    }

    /**
     * Let WordPress resolve collection IDs before matching their shared placements.
     *
     * @param array $posts Source posts from the WXR file.
     * @return array
     */
    public static function defer_imported_placements( $posts ) {
        $other      = array();
        $placements = array();
        foreach ( $posts as $source ) {
            if ( self::POST_TYPE === $source['post_type'] ) {
                $values = self::import_meta_values( $source['postmeta'] ?? array() );
                if ( 'shared' === ( $values[ self::KIND_META ] ?? '' ) ) {
                    $placements[] = $source;
                    continue;
                }
            }
            $other[] = $source;
        }
        return array_merge( $other, $placements );
    }

    /**
     * Identify shared placements by GUID because they can have the same title and date.
     *
     * @param int   $post_id Post WordPress matched by title and date, or zero.
     * @param array $source Source post from the WXR file.
     * @return int
     */
    public static function match_imported_placement( $post_id, $source ) {
        global $wpdb;

        if ( self::POST_TYPE !== $source['post_type'] || empty( $source['guid'] ) ) {
            return $post_id;
        }
        $values = self::import_meta_values( $source['postmeta'] ?? array() );
        if ( 'shared' !== ( $values[ self::KIND_META ] ?? '' ) ) {
            return $post_id;
        }
        if ( null === self::$local_placements ) {
            self::$local_placements = array();
            // The importer's XML parsers and WordPress can store different spellings of the same GUID.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $local = $wpdb->get_results( $wpdb->prepare( "SELECT ID, guid, post_parent, post_date FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID", self::POST_TYPE ) );
            foreach ( $local as $candidate ) {
                $guid                              = html_entity_decode( $candidate->guid, ENT_QUOTES | ENT_XML1, 'UTF-8' );
                self::$local_placements[ $guid ][] = $candidate;
            }
        }

        $guid         = html_entity_decode( $source['guid'], ENT_QUOTES | ENT_XML1, 'UTF-8' );
        $parent       = self::$imported_docs[ (int) $source['post_parent'] ] ?? 0;
        $parent_match = null;
        $date_match   = null;
        foreach ( self::$local_placements[ $guid ] ?? array() as $candidate ) {
            $kind = get_post_meta( (int) $candidate->ID, self::KIND_META, true );
            if ( '' !== $kind && 'shared' !== $kind ) {
                continue;
            }
            $same_parent = $parent && $parent === (int) $candidate->post_parent;
            $same_date   = $source['post_date'] === $candidate->post_date;
            if ( $same_parent && $same_date ) {
                return (int) $candidate->ID;
            }
            if ( $same_parent ) {
                $parent_match ??= (int) $candidate->ID;
            } elseif ( $same_date ) {
                $date_match ??= (int) $candidate->ID;
            }
        }
        return $parent_match ?? $date_match ?? 0;
    }

    /**
     * WordPress reads the first value when a placement has duplicate meta entries.
     *
     * @param array $metadata Importer's post metadata entries.
     * @return array
     */
    private static function import_meta_values( $metadata ) {
        return wp_list_pluck( array_reverse( $metadata ), 'value', 'key' );
    }

    /**
     * Collect both new and matched docs IDs and keep foreign references out of post meta.
     *
     * @param array $metadata Importer's post metadata entries.
     * @param int   $post_id Destination post ID.
     * @param array $source Source post from the WXR file.
     * @return array
     */
    public static function map_imported_post_meta( $metadata, $post_id, $source ) {
        if ( 'docs' === $source['post_type'] ) {
            self::$imported_docs[ (int) $source['post_id'] ] = $post_id;
        } elseif ( self::POST_TYPE === $source['post_type'] ) {
            $values = self::import_meta_values( $metadata );
            if ( 'shared' === ( $values[ self::KIND_META ] ?? '' ) ) {
                if ( ! metadata_exists( 'post', $post_id, self::ARTICLE_META ) ) {
                    self::$imported_placements[ $post_id ] = absint( $values[ self::ARTICLE_META ] ?? 0 );
                }
                $metadata = array_filter( $metadata, static fn ( $entry ) => self::ARTICLE_META !== $entry['key'] );
            }
        }
        return $metadata;
    }

    /**
     * Restore references once even articles listed after their placements have been imported.
     */
    public static function restore_imported_placements() {
        foreach ( self::$imported_placements as $post_id => $source_id ) {
            $article_id = self::$imported_docs[ $source_id ] ?? 0;
            if ( $source_id && $article_id && self::is_shared( $article_id ) ) {
                add_post_meta( $post_id, self::ARTICLE_META, $article_id, true );
            }
        }
        self::$imported_docs       = array();
        self::$imported_placements = array();
        self::$local_placements    = null;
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
