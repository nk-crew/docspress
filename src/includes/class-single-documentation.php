<?php
/**
 * Public routes for a documentation whose collections appear at the top level.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * The selected documentation remains the stored parent of its collections.
 */
class DocsPress_Single_Documentation {
    const SETTING         = 'single_documentation_id';
    const USED_SHORT_URLS = 'docspress_used_short_urls';
    const RESERVED_PATH   = '_docspress_reserved_path';

    /**
     * Previously published paths held by nonpublic posts.
     *
     * @var array<string, WP_Post>|null
     */
    private static $reserved_paths = null;

    /**
     * WordPress posts cache version used to load the reserved paths.
     *
     * @var string
     */
    private static $posts_changed = '';

    /**
     * Register the permalink and incoming route hooks.
     */
    public static function init() {
        add_filter( 'post_type_link', array( __CLASS__, 'permalink' ), 10, 3 );
        add_filter( 'request', array( __CLASS__, 'request' ) );
        add_filter( 'url_to_postid', array( __CLASS__, 'lookup_url' ) );
        add_filter( 'attachment_link', array( __CLASS__, 'attachment_link' ), 10, 2 );
        add_filter( 'wp_unique_post_slug', array( __CLASS__, 'reserve_short_url' ), 10, 5 );
        add_action( 'post_updated', array( __CLASS__, 'remember_published_path' ), 10, 3 );
        add_filter( 'do_redirect_guess_404_permalink', array( __CLASS__, 'allow_redirect_guess' ) );
        add_action( 'add_option_docspress_v3_settings', array( __CLASS__, 'remember_short_urls' ), 10, 2 );
        add_action( 'update_option_docspress_v3_settings', array( __CLASS__, 'remember_short_urls' ), 10, 2 );
        add_action( 'template_redirect', array( __CLASS__, 'redirect' ), -1 );
    }

    /**
     * Validate the selected documentation independently of the current visitor.
     *
     * @param mixed $value Settings input.
     * @return int
     */
    public static function sanitize( $value ) {
        $id   = filter_var( $value, FILTER_VALIDATE_INT );
        $post = $id > 0 ? get_post( $id ) : null;

        return $post && DocsPress_Help_Center::is_documentation( $post ) && DocsPress_Markdown::is_public( $post ) ? $id : 0;
    }

    /**
     * The selected public documentation, or 0 for the original layout.
     *
     * @return int
     */
    public static function id() {
        return self::sanitize( docspress()->get_option( self::SETTING, 'docspress_settings', 0 ) );
    }

    /**
     * The relative path below the selected documentation.
     *
     * @param string $path Stored hierarchical post path.
     * @param int    $root_id Selected documentation.
     * @return string
     */
    private static function relative_path( $path, $root_id ) {
        $prefix = get_post_field( 'post_name', $root_id ) . '/';

        return str_starts_with( $path, $prefix ) ? substr( $path, strlen( $prefix ) ) : '';
    }

    /**
     * The exact stored path can belong to a published doc, a reserved doc or an attachment.
     *
     * @param string $path Stored hierarchical post path.
     * @return WP_Post|null
     */
    private static function stored_owner( $path ) {
        $post = self::docs_owner( $path );
        if ( $post ) {
            return $post;
        }

        $attachment = get_page_by_path( $path, OBJECT, array( 'docs', 'attachment' ) );
        if ( $attachment && 'attachment' === $attachment->post_type && $attachment->post_parent ) {
            $actual = wp_parse_url( get_attachment_link( $attachment ), PHP_URL_PATH );
            $target = wp_parse_url( self::url_prefix() . $path, PHP_URL_PATH );
            if ( self::same_path( $actual, $target ) ) {
                return $attachment;
            }
        }

        return null;
    }

    /**
     * The published or reserved documentation post for a stored path.
     *
     * @param string $path Stored hierarchical post path.
     * @return WP_Post|null
     */
    private static function docs_owner( $path ) {
        $post = get_page_by_path( $path, OBJECT, array( 'docs' ) );
        return $post && 'publish' === $post->post_status ? $post : self::reserved_owner( $path );
    }

    /**
     * The original owner of a formerly public path can still be in the trash or a draft.
     *
     * @param string $path Stored hierarchical post path.
     * @return WP_Post|null
     */
    private static function reserved_owner( $path ) {
        $changed = wp_cache_get_last_changed( 'posts' );
        if ( null === self::$reserved_paths || self::$posts_changed !== $changed ) {
            self::$posts_changed  = $changed;
            self::$reserved_paths = array();
            $posts                = get_posts(
                array(
                    'post_type'              => 'docs',
                    'post_status'            => array( 'trash', 'private', 'draft', 'pending', 'future' ),
                    'posts_per_page'         => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
                    'meta_key'               => self::RESERVED_PATH, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'update_post_term_cache' => false,
                )
            );
            foreach ( $posts as $post ) {
                self::$reserved_paths[ rawurldecode( get_post_meta( $post->ID, self::RESERVED_PATH, true ) ) ] = $post;
            }
        }

        return self::$reserved_paths[ rawurldecode( trim( $path, '/' ) ) ] ?? null;
    }

    /**
     * Compare two URL paths independently of their encoding and trailing slash.
     *
     * @param string|null $left First path.
     * @param string|null $right Second path.
     * @return bool
     */
    private static function same_path( $left, $right ) {
        return rawurldecode( untrailingslashit( (string) $left ) ) === rawurldecode( untrailingslashit( (string) $right ) );
    }

    /**
     * Publish the short permalink without changing the registered WordPress rewrite rules.
     *
     * @param string  $url Post permalink.
     * @param WP_Post $post Post.
     * @param bool    $leave_name Whether the URL contains an editable slug placeholder.
     * @return string
     */
    public static function permalink( $url, $post, $leave_name ) {
        if ( 'docs' !== $post->post_type || $leave_name ) {
            return $url;
        }

        $root_id = self::id();
        if ( ! $root_id ) {
            return $url;
        }

        if ( str_contains( $url, '?' ) ) {
            return $url;
        }
        if ( $root_id === $post->ID ) {
            return DocsPress_Help_Center_View::docs_home_url();
        }

        $path  = get_page_uri( $post );
        $short = self::relative_path( $path, $root_id );
        $tail  = user_trailingslashit( $path );

        if ( '' === $short || ! str_ends_with( $url, '/' . $tail ) || ( self::short_post( $short, $root_id )->ID ?? null ) !== $post->ID ) {
            return $url;
        }

        return substr( $url, 0, -strlen( $tail ) ) . user_trailingslashit( $short );
    }

    /**
     * Use a singular main query at the docs home and for resolved short links.
     *
     * @param array $query Main query variables.
     * @return array
     */
    public static function request( $query ) {
        $root_id = self::id();
        if ( ! $root_id || ! self::url_prefix() || ! empty( $query['feed'] ) || isset( $query['s'] ) ) {
            return $query;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared only with the generated home path.
        $path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
        $home = wp_parse_url( DocsPress_Help_Center_View::docs_home_url(), PHP_URL_PATH );
        $tail = self::singular_suffix( $path, $home );
        if ( null !== $tail ) {
            $post = get_post( $root_id );
            if ( preg_match( '#^/(\d+)$#', $tail, $page ) ) {
                $query['page'] = $page[1];
            } elseif ( preg_match( '#^/comment-page-(\d+)$#', $tail, $page ) ) {
                $query['cpage'] = $page[1];
            }
        } else {
            if ( isset( $query['p'] ) ) {
                return $query;
            }
            $post = self::short_post( $query['docs'] ?? '', $root_id );
        }

        if ( $post ) {
            unset( $query['docs'], $query['name'], $query['pagename'], $query['page_id'], $query['error'] );
            $query['p']         = $post->ID;
            $query['post_type'] = 'docs';
        }

        return $query;
    }

    /**
     * The trailing suffix of a singular URL, or null if the path belongs to another route.
     *
     * @param string|null $path Request path.
     * @param string|null $base Singular base path.
     * @return string|null
     */
    private static function singular_suffix( $path, $base ) {
        $base = rawurldecode( untrailingslashit( (string) $base ) );
        $path = rawurldecode( untrailingslashit( (string) $path ) );

        if ( '' !== $base && preg_match( '#^' . preg_quote( $base, '#' ) . '(/(?:comment-page-)?[0-9]+)?$#D', $path, $match ) ) {
            return $match[1] ?? '';
        }

        return null;
    }

    /**
     * Resolve an alias only when the stored hierarchy has no owner for that path.
     *
     * @param mixed $path Relative docs path.
     * @param int   $root_id Selected documentation.
     * @return WP_Post|null
     */
    private static function short_post( $path, $root_id ) {
        if ( ! is_string( $path ) || '' === $path ) {
            return null;
        }

        $path = trim( $path, '/' );
        $post = get_page_by_path( get_post_field( 'post_name', $root_id ) . '/' . $path, OBJECT, array( 'docs' ) );

        return $post && ! self::stored_owner( $path ) ? $post : null;
    }

    /**
     * The pretty URL prefix for the registered docs rewrite structure.
     *
     * @return string
     */
    private static function url_prefix() {
        global $wp_rewrite;

        $structure = $wp_rewrite->get_extra_permastruct( 'docs' );
        return $structure ? trailingslashit( home_url( str_replace( '%docs%', '', $structure ) ) ) : '';
    }

    /**
     * Feed the stored path to WordPress URL lookup, including REST oEmbed.
     *
     * @param string $url URL to resolve.
     * @return string
     */
    public static function lookup_url( $url ) {
        $root_id = self::id();
        if ( ! $root_id ) {
            return $url;
        }

        $prefix = self::url_prefix();
        $parts  = wp_parse_url( $url );
        $host   = preg_replace( '/^www\./i', '', $parts['host'] ?? '' );
        $local  = preg_replace( '/^www\./i', '', (string) wp_parse_url( $prefix, PHP_URL_HOST ) );
        $base   = wp_parse_url( $prefix, PHP_URL_PATH );
        $path   = $parts['path'] ?? '';

        if ( ! $base || ( '' !== $host && 0 !== strcasecmp( $host, $local ) ) ) {
            return $url;
        }

        $home   = wp_parse_url( DocsPress_Help_Center_View::docs_home_url(), PHP_URL_PATH );
        $suffix = self::singular_suffix( $path, $home );
        if ( null !== $suffix ) {
            return add_query_arg( 'p', $root_id, $url );
        }

        if ( ! str_starts_with( $path, $base ) ) {
            return $url;
        }

        $relative = trim( substr( $path, strlen( $base ) ), '/' );
        $name     = preg_replace( '#/(?:comment-page-)?[0-9]+$#D', '', $relative );
        $post     = self::short_post( $name, $root_id );
        if ( ! DocsPress_Markdown::is_public( $post ) ) {
            return $url;
        }

        return $prefix . user_trailingslashit( get_page_uri( $post ) . substr( $relative, strlen( $name ) ) ) . substr( $url, strcspn( $url, '?#' ) );
    }

    /**
     * Preserve the stored path on attachment links derived from a changed parent permalink.
     *
     * @param string $link Attachment permalink.
     * @param int    $attachment_id Attachment ID.
     * @return string
     */
    public static function attachment_link( $link, $attachment_id ) {
        $root_id   = self::id();
        $parent_id = $root_id ? wp_get_post_parent_id( $attachment_id ) : 0;
        $parent    = $parent_id ? get_post( $parent_id ) : null;
        if ( ! $parent || 'docs' !== $parent->post_type ) {
            return $link;
        }

        $path = get_page_uri( $parent );
        if ( $root_id !== $parent->ID && '' === self::relative_path( $path, $root_id ) ) {
            return $link;
        }

        $prefix = self::url_prefix();
        $from   = trailingslashit( get_permalink( $parent ) );
        return $prefix && str_starts_with( $link, $from ) ? $prefix . trailingslashit( $path ) . substr( $link, strlen( $from ) ) : $link;
    }

    /**
     * Reserve a previously public path during a temporary status change.
     *
     * @param int     $post_id Updated post.
     * @param WP_Post $after Saved post.
     * @param WP_Post $before Original post.
     */
    public static function remember_published_path( $post_id, $after, $before ) {
        if ( 'docs' !== $after->post_type || ! docspress()->get_option( self::SETTING, 'docspress_settings', 0 ) ) {
            return;
        }

        if ( 'publish' === $before->post_status && 'publish' !== $after->post_status ) {
            update_post_meta( $post_id, self::RESERVED_PATH, get_page_uri( $before ) );
        } elseif ( get_post_meta( $post_id, self::RESERVED_PATH, true ) && ( 'publish' === $after->post_status || ( 'trash' !== $before->post_status && 'trash' !== $after->post_status && get_page_uri( $before ) !== get_page_uri( $after ) ) ) ) {
            delete_post_meta( $post_id, self::RESERVED_PATH );
        } else {
            return;
        }

        self::$reserved_paths = null;
    }

    /**
     * Keep newly published paths out of another doc's short URLs.
     *
     * @param string $slug WordPress's unique slug.
     * @param int    $post_id Post ID.
     * @param string $status Post status.
     * @param string $type Post type.
     * @param int    $parent_id Parent ID.
     * @return string
     */
    public static function reserve_short_url( $slug, $post_id, $status, $type, $parent_id ) {
        if ( 'docs' !== $type || 'publish' !== $status || '' === $slug || ! self::url_prefix() ) {
            return $slug;
        }

        $root_id = self::id();
        if ( ! $root_id ) {
            return $slug;
        }

        $prefix = $parent_id ? get_page_uri( $parent_id ) . '/' : '';
        $path   = $prefix . $slug;
        $before = $post_id ? get_post( $post_id ) : null;
        if ( $before && 'publish' === $before->post_status && get_page_uri( $before ) === $path ) {
            return $slug;
        }

        $paths = array( '' => (int) $post_id );
        if ( $before ) {
            $old_path = get_page_uri( $before );
            foreach ( get_pages(
                array(
                    'post_type' => 'docs',
                    'child_of'  => $post_id,
                )
            ) as $child ) {
                $paths[ substr( get_page_uri( $child ), strlen( $old_path ) ) ] = $child->ID;
            }
        }

        $candidate = $slug;
        $suffix    = 2;
        $truncate  = function_exists( 'wp_truncate_slug' ) ? 'wp_truncate_slug' : '_truncate_post_slug';
        while ( self::conflicts_with_alias( $prefix . $candidate, $paths, $root_id ) ) {
            do {
                $candidate = $truncate( $slug, 200 - strlen( (string) $suffix ) - 1 ) . '-' . $suffix;
                ++$suffix;
            } while ( get_page_by_path( $prefix . $candidate, OBJECT, 'docs' ) );
        }

        return $candidate;
    }

    /**
     * Check the proposed stored path and all descendants affected by a rename or move.
     *
     * @param string $path Proposed stored path.
     * @param array  $paths Relative paths and IDs of posts moving together.
     * @param int    $root_id Selected documentation.
     * @return bool
     */
    private static function conflicts_with_alias( $path, $paths, $root_id ) {
        $prefix = get_post_field( 'post_name', $root_id ) . '/';

        foreach ( $paths as $tail => $id ) {
            $stored = $path . $tail;
            $owner  = self::stored_owner( $stored );
            if ( $owner ) {
                if ( $owner->ID !== $id ) {
                    return true;
                }
                continue;
            }

            $alias = self::docs_owner( $prefix . $stored );
            if ( $alias && $alias->ID !== $id ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remember that short URLs may have been bookmarked.
     *
     * @param array|string $previous Previous settings or the newly added option name.
     * @param array        $settings Saved settings.
     */
    public static function remember_short_urls( $previous, $settings ) {
        if ( ! empty( $settings[ self::SETTING ] ) || ( is_array( $previous ) && ! empty( $previous[ self::SETTING ] ) ) ) {
            add_option( self::USED_SHORT_URLS, true );
        }
    }

    /**
     * Leave missing docs routes at 404 when short URLs are or have been in use.
     *
     * @param bool $allow Whether WordPress should guess a redirect.
     * @return bool
     */
    public static function allow_redirect_guess( $allow ) {
        return $allow && ( ! get_query_var( 'docs' ) || ( ! self::id() && ! get_option( self::USED_SHORT_URLS ) ) );
    }

    /**
     * Redirect an old public URL before rendering HTML or Markdown.
     */
    public static function redirect() {
        $method  = sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
        $root_id = self::id();
        if ( ! in_array( $method, array( 'get', 'head' ), true ) || ! is_singular( 'docs' ) || is_preview() || ! $root_id ) {
            return;
        }

        $post   = get_queried_object();
        $prefix = self::url_prefix();
        if ( ! DocsPress_Markdown::is_public( $post ) || ! $prefix ) {
            return;
        }

        $path    = get_page_uri( $post );
        $target  = get_permalink( $post );
        $old_url = $prefix . user_trailingslashit( $path );
        if ( str_contains( $target, '?' ) || self::same_path( wp_parse_url( $target, PHP_URL_PATH ), wp_parse_url( $old_url, PHP_URL_PATH ) ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare against the generated permalink; wp_safe_redirect sanitizes the destination.
        $request = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
        $suffix  = self::singular_suffix( $request['path'] ?? '', wp_parse_url( $old_url, PHP_URL_PATH ) );
        if ( null === $suffix ) {
            return;
        }
        if ( '' !== $suffix ) {
            $target = user_trailingslashit( untrailingslashit( $target ) . $suffix, 'single_paged' );
        }

        if ( ! empty( $request['query'] ) ) {
            $target .= ( str_contains( $target, '?' ) ? '&' : '?' ) . $request['query'];
        }

        nocache_headers();
        if ( wp_safe_redirect( $target, 301, 'DocsPress' ) ) {
            exit;
        }
    }
}
