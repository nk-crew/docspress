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

    /**
     * Register the permalink and incoming route hooks.
     */
    public static function init() {
        add_filter( 'post_type_link', array( __CLASS__, 'permalink' ), 10, 3 );
        add_filter( 'request', array( __CLASS__, 'request' ) );
        add_filter( 'url_to_postid', array( __CLASS__, 'lookup_url' ) );
        add_filter( 'attachment_link', array( __CLASS__, 'attachment_link' ), 10, 2 );
        add_filter( 'wp_unique_post_slug', array( __CLASS__, 'reserve_collection_slug' ), 10, 5 );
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
     * Relative path beneath the selected documentation, when no existing URL owns it.
     *
     * @param string $path Stored hierarchical post path.
     * @param int    $root_id Selected documentation.
     * @return string
     */
    private static function short_path( $path, $root_id ) {
        $prefix = get_post_field( 'post_name', $root_id ) . '/';

        if ( ! str_starts_with( $path, $prefix ) ) {
            return '';
        }

        $short = substr( $path, strlen( $prefix ) );
        return get_page_by_path( $short, OBJECT, 'docs' ) ? '' : $short;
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

        if ( $root_id === $post->ID ) {
            return DocsPress_Help_Center_View::docs_home_url();
        }
        if ( ! $post->post_parent ) {
            return $url;
        }

        $path  = get_page_uri( $post );
        $short = self::short_path( $path, $root_id );
        $tail  = user_trailingslashit( $path );

        if ( '' === $short || ! str_ends_with( $url, '/' . $tail ) ) {
            return $url;
        }

        return substr( $url, 0, -strlen( $tail ) ) . user_trailingslashit( $short );
    }

    /**
     * Map a short request to WordPress's normal hierarchical query and permission checks.
     *
     * @param array $query Main query variables.
     * @return array
     */
    public static function request( $query ) {
        $post = self::short_post( $query['docs'] ?? '', self::id() );
        if ( $post ) {
            $query['docs'] = get_page_uri( $post );
            $query['name'] = $query['docs'];
        }

        return $query;
    }

    /**
     * Resolve an alias only when the stored hierarchy has no owner for that path.
     *
     * @param mixed $path Relative docs path.
     * @param int   $root_id Selected documentation.
     * @return WP_Post|null
     */
    private static function short_post( $path, $root_id ) {
        if ( ! $root_id || ! is_string( $path ) || '' === $path || get_page_by_path( $path, OBJECT, 'docs' ) ) {
            return null;
        }

        return get_page_by_path( get_post_field( 'post_name', $root_id ) . '/' . ltrim( $path, '/' ), OBJECT, array( 'docs' ) );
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

        if ( ! $base || ! str_starts_with( $path, $base ) || ( '' !== $host && 0 !== strcasecmp( $host, $local ) ) ) {
            return $url;
        }

        $post = self::short_post( substr( $path, strlen( $base ) ), $root_id );
        if ( ! DocsPress_Markdown::is_public( $post ) ) {
            return $url;
        }

        return $prefix . user_trailingslashit( get_page_uri( $post ) ) . substr( $url, strcspn( $url, '?#' ) );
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
        if ( $root_id !== $parent->ID && '' === self::short_path( $path, $root_id ) ) {
            return $link;
        }

        $prefix = self::url_prefix();
        $from   = trailingslashit( get_permalink( $parent ) );
        return $prefix && str_starts_with( $link, $from ) ? $prefix . trailingslashit( $path ) . substr( $link, strlen( $from ) ) : $link;
    }

    /**
     * Keep newly assigned top-level slugs out of the selected documentation's collection URLs.
     *
     * @param string $slug WordPress's unique slug.
     * @param int    $post_id Post ID.
     * @param string $status Post status.
     * @param string $type Post type.
     * @param int    $parent_id Parent ID.
     * @return string
     */
    public static function reserve_collection_slug( $slug, $post_id, $status, $type, $parent_id ) {
        if ( 'docs' !== $type || $parent_id || '' === $slug || 'trash' === $status || ! get_option( 'permalink_structure' ) ) {
            return $slug;
        }

        $root_id = self::id();
        if ( ! $root_id ) {
            return $slug;
        }

        $existing = get_page_by_path( $slug, OBJECT, 'docs' );
        if ( $existing && (int) $post_id === $existing->ID && 'publish' === $existing->post_status ) {
            return $slug;
        }

        $prefix = get_post_field( 'post_name', $root_id ) . '/';
        if ( ! DocsPress_Markdown::is_public( get_page_by_path( $prefix . $slug, OBJECT, array( 'docs' ) ) ) ) {
            return $slug;
        }

        $suffix = 2;
        do {
            $candidate = _truncate_post_slug( $slug, 200 - strlen( (string) $suffix ) - 1 ) . '-' . $suffix;
            ++$suffix;
        } while ( get_page_by_path( $candidate, OBJECT, 'docs' ) || DocsPress_Markdown::is_public( get_page_by_path( $prefix . $candidate, OBJECT, array( 'docs' ) ) ) );

        return $candidate;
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

        $path = get_page_uri( $post );
        if ( $root_id !== $post->ID && '' === self::short_path( $path, $root_id ) ) {
            return;
        }

        $old_url = $prefix . user_trailingslashit( $path );
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compare against the generated permalink; wp_safe_redirect sanitizes the destination.
        $request = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) );
        $source  = untrailingslashit( (string) ( $request['path'] ?? '' ) );
        $old     = untrailingslashit( (string) wp_parse_url( $old_url, PHP_URL_PATH ) );

        if ( rawurldecode( $source ) !== rawurldecode( $old ) ) {
            return;
        }

        $target = $root_id === $post->ID ? DocsPress_Help_Center_View::docs_home_url() : get_permalink( $post );
        if ( untrailingslashit( $target ) === untrailingslashit( $old_url ) ) {
            return;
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
