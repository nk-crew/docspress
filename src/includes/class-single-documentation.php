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
    const SETTING = 'single_documentation_id';

    /**
     * Register the permalink and incoming route hooks.
     */
    public static function init() {
        add_filter( 'post_type_link', array( __CLASS__, 'permalink' ), 10, 3 );
        add_filter( 'request', array( __CLASS__, 'request' ) );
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
        $first = explode( '/', $short, 2 )[0];
        $root  = get_page_by_path( $first, OBJECT, array( 'docs' ) );

        if ( $root && ( $first === $short || get_page_by_path( $short, OBJECT, array( 'docs' ) ) ) ) {
            return '';
        }

        return $short;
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
        if ( 'docs' !== $post->post_type || $leave_name || ! $post->post_parent ) {
            return $url;
        }

        $root_id = self::id();
        if ( ! $root_id ) {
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
        $path    = $query['docs'] ?? '';
        $root_id = self::id();
        if ( ! is_string( $path ) || '' === $path || ! $root_id || get_page_by_path( $path, OBJECT, array( 'docs' ) ) ) {
            return $query;
        }

        $nested = get_post_field( 'post_name', $root_id ) . '/' . ltrim( $path, '/' );
        if ( get_page_by_path( $nested, OBJECT, array( 'docs' ) ) ) {
            $query['docs'] = $nested;
            $query['name'] = $nested;
        }

        return $query;
    }

    /**
     * Redirect an old public URL before rendering HTML or Markdown.
     */
    public static function redirect() {
        global $wp_rewrite;

        $method  = sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
        $root_id = self::id();
        if ( ! in_array( $method, array( 'get', 'head' ), true ) || ! is_singular( 'docs' ) || is_preview() || ! $root_id ) {
            return;
        }

        $post      = get_queried_object();
        $structure = $wp_rewrite->get_extra_permastruct( 'docs' );
        if ( ! DocsPress_Markdown::is_public( $post ) || ! $structure ) {
            return;
        }

        $path = get_page_uri( $post );
        if ( $root_id !== $post->ID && '' === self::short_path( $path, $root_id ) ) {
            return;
        }

        $old_url = home_url( str_replace( '%docs%', $path, $structure ) );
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
