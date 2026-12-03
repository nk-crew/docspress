<?php
/**
 * DocsPress integrations with the WordPress Abilities API.
 *
 * @package docspress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Register the tools consumed by the optional MCP Adapter.
 */
class DocsPress_Abilities {
    /**
     * Connect only when the WordPress Abilities API is available.
     */
    public static function init() {
        if ( function_exists( 'wp_register_ability' ) ) {
            add_action( 'wp_abilities_api_categories_init', array( self::class, 'register_category' ) );
            add_action( 'wp_abilities_api_init', array( self::class, 'register' ) );
        }
    }

    /**
     * Register the category before registering any tools.
     */
    public static function register_category() {
        wp_register_ability_category(
            'docspress',
            array(
                'label'       => __( 'DocsPress', '@@text_domain' ),
                'description' => __( 'Find, read and draft documentation.', '@@text_domain' ),
            )
        );
    }

    /**
     * Register all DocsPress abilities.
     */
    public static function register() {
        $id = array(
            'type'    => 'integer',
            'minimum' => 1,
        );
        self::ability(
            'search-docs',
            __( 'Search documentation', '@@text_domain' ),
            __( 'Find up to 20 articles by title, excerpt or content.', '@@text_domain' ),
            array(
                'query' => array(
                    'type'      => 'string',
                    'minLength' => 1,
                    'maxLength' => 200,
                ),
            ),
            array( 'query' ),
            'search'
        );
        self::ability(
            'read-doc',
            __( 'Read a documentation article', '@@text_domain' ),
            __( 'Read an article as Markdown by its ID.', '@@text_domain' ),
            array( 'id' => $id ),
            array( 'id' ),
            'read'
        );
        self::ability(
            'find-by-reference',
            __( 'Find articles by product reference', '@@text_domain' ),
            __( 'Find up to 20 editable articles for an exact kind:identifier or a prefix ending with *. Matching is case-sensitive.', '@@text_domain' ),
            array(
                'reference' => array(
                    'type'      => 'string',
                    'minLength' => 3,
                    'maxLength' => 257,
                ),
            ),
            array( 'reference' ),
            'find'
        );
        self::ability(
            'create-draft',
            __( 'Create a documentation draft', '@@text_domain' ),
            __( 'Create an unpublished article from HTML or WordPress blocks. Reuse the same request ID when retrying.', '@@text_domain' ),
            array(
                'request_id' => array(
                    'type'    => 'string',
                    'pattern' => '^[A-Za-z0-9_-]{1,128}$',
                ),
                'title'      => array(
                    'type'      => 'string',
                    'minLength' => 1,
                    'maxLength' => 300,
                ),
                'content'    => array( 'type' => 'string' ),
                'parent_id'  => $id,
            ),
            array( 'request_id', 'title', 'content' ),
            'create'
        );
    }

    /**
     * Share schemas and metadata across the four WordPress tools.
     *
     * @param string   $name Ability slug.
     * @param string   $label Display name.
     * @param string   $description How to use the ability.
     * @param array    $properties Input properties.
     * @param string[] $required Required inputs.
     * @param string   $method Callback method.
     */
    private static function ability( $name, $label, $description, $properties, $required, $method ) {
        $write = 'create' === $method;
        wp_register_ability(
            'docspress/' . $name,
            array(
                'label'               => $label,
                'description'         => $description,
                'category'            => 'docspress',
                'input_schema'        => array(
                    'type'                 => 'object',
                    'properties'           => $properties,
                    'required'             => $required,
                    'additionalProperties' => false,
                ),
                'execute_callback'    => array( self::class, $method ),
                'permission_callback' => $write || 'find' === $method
                    ? array( self::class, 'can_edit_docs' )
                    : 'is_user_logged_in',
                'meta'                => array(
                    'public'       => true,
                    'show_in_rest' => true,
                    'mcp'          => array( 'public' => true ),
                    'annotations'  => array(
                        'readonly'    => ! $write,
                        'destructive' => false,
                        'idempotent'  => true,
                    ),
                ),
            )
        );
    }

    /**
     * Require the docs post type's own edit capability.
     *
     * @return bool
     */
    public static function can_edit_docs() {
        $post_type = get_post_type_object( 'docs' );
        return $post_type && current_user_can( $post_type->cap->edit_posts );
    }

    /**
     * Resolve whether an article is readable in this request.
     *
     * @param WP_Post $post Article.
     * @return bool
     */
    private static function can_read( $post ) {
        if ( 'docs' !== $post->post_type ) {
            return false;
        }

        if ( in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
            return DocsPress_Search::can_read( $post );
        }

        return in_array( $post->post_status, array( 'draft', 'pending', 'future' ), true ) && current_user_can( 'edit_post', $post->ID );
    }

    /**
     * Build the data returned for each matched article.
     *
     * @param WP_Post $post Article.
     * @return array
     */
    private static function summary( $post ) {
        return array(
            'id'     => $post->ID,
            'title'  => $post->post_title,
            'url'    => get_permalink( $post ),
            'status' => $post->post_status,
        );
    }

    /**
     * Find readable articles using WordPress search.
     *
     * @param array $input Search query.
     * @return array|WP_Error
     */
    public static function search( $input ) {
        $query = trim( $input['query'] );
        if ( '' === $query ) {
            return new WP_Error( 'docspress_empty_query', __( 'Enter a search query.', '@@text_domain' ), array( 'status' => 400 ) );
        }

        return self::results( array( 's' => wp_slash( $query ) ), array( self::class, 'can_read' ) );
    }

    /**
     * Read an article after verifying its individual permissions.
     *
     * @param array $input Article ID.
     * @return array|WP_Error
     */
    public static function read( $input ) {
        $post = get_post( $input['id'] );
        if ( ! $post || ! self::can_read( $post ) ) {
            return new WP_Error( 'docspress_article_not_found', __( 'Article not found.', '@@text_domain' ), array( 'status' => 404 ) );
        }
        if ( ! class_exists( DOMDocument::class ) ) {
            return new WP_Error( 'docspress_markdown_unavailable', __( 'Markdown requires the PHP DOM extension.', '@@text_domain' ), array( 'status' => 503 ) );
        }

        return self::summary( $post ) + array( 'markdown' => DocsPress_Markdown::render( $post ) );
    }

    /**
     * Find editable docs that match one private reference.
     *
     * @param array $input Exact reference or star-terminated prefix.
     * @return array|WP_Error
     */
    public static function find( $input ) {
        $reference = $input['reference'];
        $prefix    = str_ends_with( $reference, '*' );
        $reference = $prefix ? substr( $reference, 0, -1 ) : $reference;

        if ( ! DocsPress_Product_References::valid( $reference, $prefix ) ) {
            return new WP_Error( 'docspress_invalid_reference', __( 'Use kind:identifier for an exact match or end the prefix with an asterisk.', '@@text_domain' ), array( 'status' => 400 ) );
        }

        return self::results(
            array(
                'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                    array(
                        'key'     => DocsPress_Product_References::META,
                        'value'   => $reference,
                        'compare' => 'LIKE',
                    ),
                ),
            ),
            static function ( $post ) use ( $reference, $prefix ) {
                return current_user_can( 'edit_post', $post->ID ) && DocsPress_Product_References::matches( $post->ID, $reference, $prefix );
            }
        );
    }

    /**
     * Fill the result limit after permission checks, even with restricted matches on the first page.
     *
     * @param array    $args Specific search criteria.
     * @param callable $is_visible Test for whether the caller can see the match.
     * @return array
     */
    private static function results( $args, $is_visible ) {
        global $wpdb;

        $results = array();
        $search  = ! empty( $args['s'] );
        $args   += array(
            'post_type'      => 'docs',
            'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
            'posts_per_page' => 50,
            'no_found_rows'  => true,
            'paged'          => 1,
        );
        if ( ! $search ) {
            $args['orderby'] = 'date ID';
        }

        $query        = new WP_Query();
        $stable_order = static function ( $orderby, $filtered_query ) use ( $wpdb, $query, $search ) {
            return $search && $filtered_query === $query && $orderby ? "$orderby, {$wpdb->posts}.ID DESC" : $orderby;
        };

        do {
            add_filter( 'posts_orderby', $stable_order, 10, 2 );
            try {
                $query->query( $args );
            } finally {
                remove_filter( 'posts_orderby', $stable_order );
            }
            foreach ( $query->posts as $post ) {
                if ( $is_visible( $post ) ) {
                    $results[] = self::summary( $post );
                    if ( count( $results ) >= 20 ) {
                        return array( 'articles' => $results );
                    }
                }
            }
            ++$args['paged'];
        } while ( $query->post_count === $args['posts_per_page'] );

        return array( 'articles' => $results );
    }

    /**
     * Create at most one draft per request ID and user.
     *
     * @param array $input Draft content and request ID.
     * @return array|WP_Error
     */
    public static function create( $input ) {
        global $wpdb;

        $author      = get_current_user_id();
        $key         = hash( 'sha256', $author . ':' . $input['request_id'] );
        $guid        = 'urn:docspress:draft:' . $key;
        $shared_guid = $guid . ':shared';
        $lock        = 'docspress_draft_' . $key;

        $claim = self::claim_draft_request( $lock );
        if ( ! $claim ) {
            return new WP_Error( 'docspress_draft_in_progress', __( 'This draft request is already in progress. Retry with the same request ID.', '@@text_domain' ), array( 'status' => 409 ) );
        }

        try {
            $existing = self::find_draft_result( $guid, $shared_guid );
            if ( null !== $existing ) {
                return $existing;
            }

            $parent = isset( $input['parent_id'] ) ? get_post( $input['parent_id'] ) : null;
            if ( isset( $input['parent_id'] ) && ( ! $parent || 'docs' !== $parent->post_type || ! current_user_can( 'edit_post', $parent->ID ) ) ) {
                return new WP_Error( 'docspress_parent_not_found', __( 'Choose a parent article that you can edit.', '@@text_domain' ), array( 'status' => 404 ) );
            }

            $title = sanitize_text_field( $input['title'] );
            if ( '' === $title ) {
                return new WP_Error( 'docspress_empty_title', __( 'Enter a draft title.', '@@text_domain' ), array( 'status' => 400 ) );
            }

            $id = self::insert_draft(
                array(
                    'post_type'    => 'docs',
                    'post_status'  => 'draft',
                    'post_title'   => $title,
                    'post_content' => $input['content'],
                    'post_parent'  => $parent ? $parent->ID : 0,
                    'post_author'  => $author,
                    'guid'         => $parent ? $guid : $shared_guid,
                    'meta_input'   => $parent ? array() : array( DocsPress_Collection_Items::SHARED_META => '1' ),
                ),
                $lock,
                $claim
            );
            if ( null === $id ) {
                return self::find_draft_result( $guid, $shared_guid ) ?? new WP_Error( 'docspress_draft_in_progress', __( 'This draft request is already in progress. Retry with the same request ID.', '@@text_domain' ), array( 'status' => 409 ) );
            }
            return is_wp_error( $id ) ? $id : self::draft_result( get_post( $id ), $shared_guid );
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $lock, $claim ) );
        }
    }

    /**
     * Insert only if this request still owns the lease when the database writes the post.
     *
     * @param array  $post Draft data.
     * @param string $lock Lock option name.
     * @param string $claim Holder token.
     * @return int|WP_Error|null Post ID, insert error, or null if another writer took over.
     */
    private static function insert_draft( $post, $lock, $claim ) {
        global $wpdb;

        static $active_claim = null;
        $outer_claim         = $active_claim;
        $active_claim        = $claim;
        $inserted            = null;
        $prefix              = "INSERT INTO `{$wpdb->posts}` (";
        $guid                = "'" . $post['guid'] . "'";
        $sqlite              = defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE;
        $lease               = $wpdb->prepare( "FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", $lock, $claim );
        $guard_insert        = static function ( $sql ) use ( $wpdb, $claim, $prefix, $guid, $lease, $sqlite, &$active_claim, &$inserted, &$guard_insert ) {
            if ( $active_claim !== $claim || ! str_starts_with( $sql, $prefix ) || ! str_contains( $sql, $guid ) ) {
                return $sql;
            }

            // Keep the columns and escaped values generated by wpdb::insert().
            list( $columns, $values ) = explode( ') VALUES (', substr( $sql, 0, -1 ), 2 );
            // MySQL locks the lease row during INSERT. SQLite serializes writes and its WP adapter needs named source columns.
            if ( $sqlite ) {
                $names  = substr( $columns, strlen( $prefix ) );
                $select = "WITH draft_values ($names) AS (SELECT $values) SELECT draft_values.* FROM draft_values WHERE EXISTS (SELECT 1 $lease)";
            } else {
                $select = "SELECT $values $lease FOR UPDATE";
            }
            remove_filter( 'query', $guard_insert, PHP_INT_MIN );
            // A retry after a lost connection could replay a successful insert.
            $retries                 = $wpdb->reconnect_retries;
            $wpdb->reconnect_retries = 0;
            try {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $inserted = $wpdb->query( "$columns) $select" );
            } finally {
                $wpdb->reconnect_retries = $retries;
            }

            // wp_insert_post() reads wpdb::insert_id after the query, and SELECT preserves it.
            return 1 === $inserted ? 'SELECT 1' : '';
        };

        add_filter( 'query', $guard_insert, PHP_INT_MIN );
        try {
            $id = wp_insert_post( wp_slash( $post ), true );
            return 0 === $inserted ? null : $id;
        } finally {
            remove_filter( 'query', $guard_insert, PHP_INT_MIN );
            $active_claim = $outer_claim;
        }
    }

    /**
     * Find the result of a draft insert, even if the writer stopped before saving metadata.
     *
     * @param string $guid GUID for a draft created with a parent.
     * @param string $shared_guid GUID for a draft created without a parent.
     * @return array|WP_Error|null Result, lookup error, or null when no draft exists.
     */
    private static function find_draft_result( $guid, $shared_guid ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $existing = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE guid IN (%s, %s) AND post_type = 'docs' LIMIT 1", $guid, $shared_guid ) );
        if ( $wpdb->last_error ) {
            return new WP_Error( 'docspress_draft_lookup_failed', __( 'Could not check whether this draft exists.', '@@text_domain' ), array( 'status' => 500 ) );
        }
        if ( ! $existing ) {
            return null;
        }
        $post = get_post( (int) $existing );
        if ( $post && self::can_read( $post ) ) {
            return self::draft_result( $post, $shared_guid );
        }
        return new WP_Error( 'docspress_draft_exists', __( 'A draft was already created for this request.', '@@text_domain' ), array( 'status' => 409 ) );
    }

    /**
     * Restore the library marker if an earlier insert stopped before WordPress saved its metadata.
     *
     * @param WP_Post $post Draft article.
     * @param string  $shared_guid GUID for a draft created without a parent.
     * @return array|WP_Error
     */
    private static function draft_result( $post, $shared_guid ) {
        $meta = DocsPress_Collection_Items::SHARED_META;
        if ( $shared_guid === $post->guid && 'draft' === $post->post_status && ! $post->post_parent
            && ! metadata_exists( 'post', $post->ID, $meta ) && ! add_post_meta( $post->ID, $meta, '1', true ) ) {
            return new WP_Error( 'docspress_draft_library_failed', __( 'Could not add the draft to the article library. Retry with the same request ID.', '@@text_domain' ), array( 'status' => 500 ) );
        }

        return self::summary( $post );
    }

    /**
     * Claim an unused request or replace the exact lease left by a stopped request.
     *
     * @param string $name Lock option name.
     * @return string|false Holder token, or false if another request owns the lease.
     */
    private static function claim_draft_request( $name ) {
        global $wpdb;

        $claim = time() . ' ' . wp_generate_uuid4();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ( 1 === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", $name, $claim ) ) ) {
            return $claim;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
        if ( ! $held || (int) $held >= time() - 300 ) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $replaced = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $claim, $name, $held ) );
        return 1 === $replaced ? $claim : false;
    }
}
