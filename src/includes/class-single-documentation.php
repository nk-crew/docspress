<?php
/**
 * Opt-in storage and legacy URLs for a single documentation.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * One documentation stored as root collections.
 */
class DocsPress_Single_Documentation {
    const SETTING         = 'single_documentation_id';
    const PREVIOUS_PARENT = '_docspress_previous_parent';
    const PREVIOUS_SLUG   = '_docspress_previous_slug';

    /**
     * Whether an internal move is saving a post.
     *
     * @var bool
     */
    private static $moving = false;

    /**
     * Register the settings, collection and reader hooks.
     */
    public static function init() {
        add_filter( 'pre_update_option_docspress_v3_settings', array( __CLASS__, 'save' ), 10, 2 );
        add_action( 'wp_after_insert_post', array( __CLASS__, 'update_collection' ), 10, 4 );
        add_action( 'template_redirect', array( __CLASS__, 'redirect' ), -1 );
        add_filter( 'do_redirect_guess_404_permalink', array( __CLASS__, 'allow_redirect_guess' ) );
        add_filter( 'the_posts', array( __CLASS__, 'feed_posts' ), 10, 2 );
    }

    /**
     * Selected documentation, including one that has become non-public.
     *
     * @return int
     */
    public static function id() {
        return (int) docspress()->get_option( self::SETTING, 'docspress_settings', 0 );
    }

    /**
     * Selected documentation to use on the public docs home.
     *
     * @return int
     */
    public static function public_id() {
        $id = self::id();

        return $id && DocsPress_Markdown::is_public( get_post( $id ) ) ? $id : 0;
    }

    /**
     * Logical parent for navigation and the manager.
     *
     * @param object $post Post or tree row.
     * @return int
     */
    public static function parent_id( $post ) {
        $parent = (int) $post->post_parent;
        if ( $parent || 'docs' !== $post->post_type || ! self::id() ) {
            return $parent;
        }

        return self::id() === (int) get_post_meta( $post->ID, self::PREVIOUS_PARENT, true ) ? self::id() : 0;
    }

    /**
     * Ancestor IDs from the nearest parent to the logical documentation.
     *
     * @param WP_Post|null $post Post.
     * @return int[]
     */
    public static function ancestors( $post ) {
        $ancestors = get_post_ancestors( $post );
        if ( $post && self::id() ) {
            $root = $ancestors ? get_post( end( $ancestors ) ) : $post;
            if ( $root && self::parent_id( $root ) ) {
                $ancestors[] = self::id();
            }
        }

        return $ancestors;
    }

    /**
     * Preserve the visibility of ancestors in the selected documentation.
     *
     * @param WP_Post|null $post Post.
     * @param bool         $public_only Require publicly readable ancestors.
     * @return bool
     */
    public static function readable_ancestors( $post, $public_only = false ) {
        $selected = self::id();
        if ( ! $selected || ! $post || 'docs' !== $post->post_type ) {
            return true;
        }

        $ancestors = self::ancestors( $post );
        if ( ! in_array( $selected, $ancestors, true ) ) {
            return true;
        }

        foreach ( $ancestors as $id ) {
            $ancestor = get_post( $id );
            if ( ! $ancestor || ( 'publish' !== $ancestor->post_status && ( $public_only || 'private' !== $ancestor->post_status || ! current_user_can( 'read_post', $id ) ) ) ) {
                return false;
            }
            if ( '' !== $ancestor->post_password && ( $public_only || post_password_required( $ancestor ) ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Flat collection IDs, optionally matched by their pre-move slug.
     *
     * @param int         $id Documentation ID.
     * @param string|null $slug Previous slug.
     * @return int[]
     */
    public static function collections( $id, $slug = null ) {
        $query = array(
            'post_type'      => 'docs',
            'post_status'    => array_keys( get_post_stati() ),
            'post_parent'    => 0,
            'posts_per_page' => null === $slug ? -1 : 1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
            'fields'         => 'ids',
            'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
                array(
                    'key'   => self::PREVIOUS_PARENT,
                    'value' => (string) $id,
                ),
            ),
        );
        if ( null !== $slug ) {
            $query['meta_query'][] = array(
                'key'   => self::PREVIOUS_SLUG,
                'value' => $slug,
            );
        }

        return get_posts( $query );
    }

    /**
     * Move collections before committing an explicit settings change.
     *
     * @param array       $settings New settings.
     * @param array|false $previous Stored settings.
     * @return array|false
     */
    public static function save( $settings, $previous ) {
        if ( ! is_array( $settings ) || ! array_key_exists( self::SETTING, $settings ) ) {
            if ( is_array( $settings ) && ! empty( $previous[ self::SETTING ] ) ) {
                $settings[ self::SETTING ] = $previous[ self::SETTING ];
            }
            return $settings;
        }

        $old = (int) ( $previous[ self::SETTING ] ?? 0 );
        $id  = filter_var( $settings[ self::SETTING ], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
        $doc = $id ? get_post( $id ) : null;

        if ( false === $id || ( $id && $id !== $old && ( ! DocsPress_Markdown::is_public( $doc ) || ! DocsPress_Help_Center::is_documentation( $doc ) ) ) ) {
            return self::save_error( $previous, __( 'Select a published documentation.', '@@text_domain' ) );
        }

        if ( ! $old && ! $id ) {
            if ( ! array_key_exists( self::SETTING, (array) $previous ) ) {
                unset( $settings[ self::SETTING ] );
            }
            return $settings;
        }

        $lock  = DocsPress_REST_Manager::LOCK_OPTION;
        $token = DocsPress_Lock::acquire( $lock, 0 );
        if ( ! $token ) {
            return self::save_error( $previous, __( 'Another request is changing these docs. Save again to retry.', '@@text_domain' ) );
        }

        $renew   = static fn () => DocsPress_Lock::renew( $lock, $token );
        $release = static function () use ( $lock, $token, $renew, &$release ) {
            remove_action( 'clean_post_cache', $renew );
            remove_action( 'update_option_docspress_v3_settings', $release );
            remove_action( 'add_option_docspress_v3_settings', $release );
            remove_action( 'shutdown', $release );
            DocsPress_Lock::release( $lock, '% ' . $token );
        };
        add_action( 'clean_post_cache', $renew );
        add_action( 'update_option_docspress_v3_settings', $release, 10, 0 );
        add_action( 'add_option_docspress_v3_settings', $release, 10, 0 );
        add_action( 'shutdown', $release );

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Check the committed selection under the lock, independently of this request's option cache.
        $stored = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'docspress_v3_settings' ) ) );
        if ( (int) ( $stored[ self::SETTING ] ?? 0 ) !== $old ) {
            $release();
            return self::save_error( $previous, __( 'The selected documentation has changed. Reload Settings and try again.', '@@text_domain' ) );
        }

        if ( ( $old && $old !== $id && ! self::relocate( $old, false ) ) || ( $id && ! self::relocate( $id, true ) ) ) {
            $release();
            return self::save_error( $previous, __( 'Some collections could not be moved. Save again to retry.', '@@text_domain' ) );
        }

        flush_rewrite_rules( false );
        DocsPress_Help_Center::forget();
        $settings[ self::SETTING ] = $id;

        if ( maybe_serialize( $settings ) === maybe_serialize( $previous ) ) {
            $release();
        }

        return $settings;
    }

    /**
     * Keep the previous settings when a change cannot finish.
     *
     * @param array|false $previous Stored settings.
     * @param string      $message Settings notice.
     * @return array|false
     */
    private static function save_error( $previous, $message ) {
        if ( function_exists( 'add_settings_error' ) ) {
            add_settings_error( self::SETTING, self::SETTING, $message );
        }

        return $previous;
    }

    /**
     * Move or restore collections in ID order using bounded batches.
     *
     * @param int  $id Documentation ID.
     * @param bool $enable Move collections to the root.
     * @return bool
     */
    private static function relocate( $id, $enable ) {
        global $wpdb;

        $cursor = 0;
        do {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery
            $ids = $enable
                ? $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'docs' AND post_parent = %d AND ID > %d ORDER BY ID LIMIT 100", $id, $cursor ) )
                : $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = 'docs' AND p.ID > %d ORDER BY p.ID LIMIT 100", self::PREVIOUS_PARENT, (string) $id, $cursor ) );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery
            if ( $wpdb->last_error ) {
                return false;
            }

            foreach ( $ids as $cursor ) {
                $post = get_post( (int) $cursor );
                if ( $post && ! ( $enable ? self::flatten( $post ) : self::restore( $post, $id ) ) ) {
                    return false;
                }
            }
            wp_cache_delete_multiple( array_map( 'intval', $ids ), 'posts' );
            wp_cache_delete_multiple( array_map( 'intval', $ids ), 'post_meta' );
            $count = count( $ids );
        } while ( 100 === $count );

        return true;
    }

    /**
     * Record the original parent before changing the hierarchy.
     *
     * @param WP_Post $post Collection.
     * @return bool
     */
    private static function flatten( $post ) {
        $id     = $post->ID;
        $parent = (int) $post->post_parent;
        if ( ! metadata_exists( 'post', $id, self::PREVIOUS_PARENT ) && ! add_post_meta( $id, self::PREVIOUS_PARENT, $parent, true ) ) {
            return false;
        }

        $slug = '' === $post->post_name ? '' : wp_unique_post_slug( $post->post_name, $id, 'publish', 'docs', 0 );
        if ( $slug !== $post->post_name && ! metadata_exists( 'post', $id, self::PREVIOUS_SLUG ) && ! add_post_meta( $id, self::PREVIOUS_SLUG, $post->post_name, true ) ) {
            return false;
        }

        return self::move( $id, 0, $slug );
    }

    /**
     * Restore one collection and clear its metadata after the move succeeds.
     *
     * @param WP_Post $post Collection.
     * @param int     $id Original parent ID.
     * @return bool
     */
    private static function restore( $post, $id ) {
        $parent     = get_post( $id );
        $slug       = get_post_meta( $post->ID, self::PREVIOUS_SLUG, true );
        $needs_move = $id !== (int) $post->post_parent || ( '' !== $slug && $slug !== $post->post_name );
        if ( $parent && 'docs' === $parent->post_type && $needs_move && ! self::move( $post->ID, $id, '' !== $slug ? $slug : $post->post_name ) ) {
            return false;
        }

        delete_post_meta( $post->ID, self::PREVIOUS_SLUG );
        delete_post_meta( $post->ID, self::PREVIOUS_PARENT );

        return ! metadata_exists( 'post', $post->ID, self::PREVIOUS_PARENT );
    }

    /**
     * Save a stored parent without triggering collection housekeeping again.
     *
     * @param int    $id Collection ID.
     * @param int    $parent_id Target parent ID.
     * @param string $slug Collection slug.
     * @return bool
     */
    private static function move( $id, $parent_id, $slug ) {
        self::$moving = true;
        try {
            return ! is_wp_error(
                wp_update_post(
                    array(
                        'ID'          => $id,
                        'post_parent' => $parent_id,
                        'post_name'   => $slug,
                    ),
                    true
                )
            );
        } finally {
            self::$moving = false;
        }
    }

    /**
     * Keep newly created or reparented collections in the selected layout.
     *
     * @param int          $id Post ID.
     * @param WP_Post      $post Saved post.
     * @param bool         $update Whether this was an update.
     * @param WP_Post|null $before Previous post.
     */
    public static function update_collection( $id, $post, $update, $before ) {
        $selected = self::id();
        if ( self::$moving || ! $selected || 'docs' !== $post->post_type ) {
            return;
        }

        if ( $selected === (int) $post->post_parent && 'auto-draft' !== $post->post_status ) {
            self::flatten( $post );
        } elseif ( $update && $post->post_parent && ! $before->post_parent ) {
            delete_post_meta( $id, self::PREVIOUS_SLUG );
            delete_post_meta( $id, self::PREVIOUS_PARENT );
        }
    }

    /**
     * Path below the selected documentation’s former URL, including any endpoint suffix.
     *
     * @return string|null
     */
    private static function old_path() {
        global $wp, $wp_rewrite;

        $id        = self::id();
        $structure = $id ? $wp_rewrite->get_extra_permastruct( 'docs' ) : null;
        if ( ! $structure || ! isset( $wp->request ) ) {
            return null;
        }

        $slug   = get_post_field( 'post_name', $id );
        $prefix = ltrim( str_replace( '%docs%', $slug, $structure ), '/' );
        $path   = rawurldecode( trim( $wp->request, '/' ) );
        $prefix = rawurldecode( $prefix );

        if ( '' === $slug || ( $path !== $prefix && ! str_starts_with( $path, $prefix . '/' ) ) ) {
            return null;
        }

        return ltrim( substr( $path, strlen( $prefix ) ), '/' );
    }

    /**
     * Leave unmatched legacy paths at 404.
     *
     * @param bool $allow Whether WordPress should guess.
     * @return bool
     */
    public static function allow_redirect_guess( $allow ) {
        return $allow && null === self::old_path();
    }

    /**
     * Apply reader visibility and redirect exact legacy documentation paths.
     */
    public static function redirect() {
        $method = sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
        if ( ! self::id() || ! in_array( $method, array( 'get', 'head' ), true ) || is_preview() ) {
            return;
        }

        $post = is_singular( 'docs' ) ? get_queried_object() : null;
        if ( $post && ( ! self::readable_ancestors( $post ) || ( is_feed() && ! self::visible_in_feed( $post ) ) ) ) {
            self::not_found();
            return;
        }

        global $wp_query;
        if ( is_comment_feed() && ! is_singular() && $wp_query->comments ) {
            $wp_query->comments      = array_values( array_filter( $wp_query->comments, static fn ( $comment ) => self::visible_in_feed( get_post( (int) $comment->comment_post_ID ) ) ) );
            $wp_query->comment_count = count( $wp_query->comments );
        }

        $old = self::old_path();
        if ( null === $old ) {
            return;
        }

        if ( '' === $old && $post && self::public_id() === $post->ID && ! is_feed() && ! get_query_var( 'page' ) && ! get_query_var( 'cpage' ) ) {
            self::send_redirect( DocsPress_Help_Center_View::docs_home_url() );
        }

        if ( '' === $old || ! is_404() ) {
            return;
        }

        global $wp;
        parse_str( $wp->matched_query, $matched );
        $slug = rawurldecode( get_post_field( 'post_name', self::id() ) );
        $docs = rawurldecode( $matched['docs'] ?? '' );
        if ( ! str_starts_with( $docs, $slug . '/' ) ) {
            return;
        }

        $relative                   = substr( $docs, strlen( $slug ) + 1 );
        list( $collection, $child ) = array_pad( explode( '/', $relative, 2 ), 2, '' );
        $original                   = self::collections( self::id(), sanitize_title( $collection ) );
        $root                       = $original ? get_post( $original[0] ) : get_page_by_path( $collection, OBJECT, array( 'docs' ) );
        if ( ! $root || self::id() !== self::parent_id( $root ) ) {
            return;
        }

        $target = '' === $child ? $root : get_page_by_path( $root->post_name . '/' . $child, OBJECT, array( 'docs' ) );
        if ( ! $target || post_password_required( $target ) || ! self::readable_ancestors( $target ) ) {
            return;
        }
        if ( 'publish' !== $target->post_status && ( 'private' !== $target->post_status || ! current_user_can( 'read_post', $target->ID ) ) ) {
            return;
        }

        $url    = get_permalink( $target );
        $suffix = substr( $old, strlen( $relative ) );
        if ( '' !== $suffix && '/' === $suffix[0] ) {
            $url = user_trailingslashit( untrailingslashit( $url ) . $suffix );
        }
        self::send_redirect( $url );
    }

    /**
     * Return the theme’s 404 page for an unreadable doc.
     */
    private static function not_found() {
        global $wp_query;

        $wp_query->set_404();
        $wp_query->is_feed           = false;
        $wp_query->posts             = array();
        $wp_query->post_count        = 0;
        $wp_query->post              = null;
        $wp_query->queried_object    = null;
        $wp_query->queried_object_id = 0;
        remove_action( 'template_redirect', 'redirect_canonical' );
        status_header( 404 );
        nocache_headers();
    }

    /**
     * Send a permanent redirect preserving the query string.
     *
     * @param string $url Destination URL.
     */
    private static function send_redirect( $url ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_safe_redirect sanitizes the URL.
        $query = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_QUERY );
        if ( $query ) {
            $url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . $query;
        }

        nocache_headers();
        if ( wp_safe_redirect( $url, 301, 'DocsPress' ) ) {
            exit;
        }
    }

    /**
     * Leave protected docs and descendants of hidden collections out of public feeds.
     *
     * @param WP_Post[] $posts Feed posts.
     * @param WP_Query  $query Feed query.
     * @return WP_Post[]
     */
    public static function feed_posts( $posts, $query ) {
        if ( ! self::id() || ! $query->is_feed() || $query->is_singular() ) {
            return $posts;
        }

        return array_values( array_filter( $posts, array( __CLASS__, 'visible_in_feed' ) ) );
    }

    /**
     * Whether a feed may display a post or its comments.
     *
     * @param WP_Post|null $post Post.
     * @return bool
     */
    private static function visible_in_feed( $post ) {
        return ! $post || 'docs' !== $post->post_type || ! in_array( self::id(), self::ancestors( $post ), true ) || DocsPress_Markdown::is_public( $post );
    }
}
