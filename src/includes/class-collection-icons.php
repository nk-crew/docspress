<?php
/**
 * Collection icons from the WordPress icon registry.
 *
 * @package @@plugin_name
 */

/**
 * Registers the bundled icons and stores the selected registry name.
 */
class DocsPress_Collection_Icons {
    const META = 'docspress_collection_icon';

    /**
     * Enable collection icons when the public WordPress API is available.
     */
    public static function init() {
        if ( function_exists( 'wp_register_icon_collection' ) && function_exists( 'wp_register_icon' ) && function_exists( 'wp_get_icon' ) ) {
            add_action( 'init', array( __CLASS__, 'register' ) );
        }
    }

    /**
     * Register the icon collection and its post meta.
     */
    public static function register() {
        register_post_meta(
            'docs',
            self::META,
            array(
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => array( __CLASS__, 'sanitize_name' ),
                'auth_callback'     => array( 'DocsPress', 'rest_auth' ),
            )
        );

        if ( ! wp_register_icon_collection( 'docspress', array( 'label' => 'Hugeicons' ) ) ) {
            return;
        }

        $directory = docspress()->plugin_path . 'assets/collection-icons/';
        $icons     = wp_json_file_decode( $directory . 'icons.json', array( 'associative' => true ) );

        foreach ( $icons ?? array() as $slug => $label ) {
            wp_register_icon(
                'docspress/' . $slug,
                array(
                    'label'     => $label,
                    'file_path' => $directory . $slug . '.svg',
                )
            );
        }
    }

    /**
     * Keep only names accepted by the registry, including names of disabled providers.
     *
     * @param mixed $value A post meta value.
     * @return string
     */
    public static function sanitize_name( $value ) {
        return is_string( $value ) && preg_match( '~\A[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?/[a-z0-9](?:[a-z0-9_-]*[a-z0-9])?\z~', $value ) ? $value : '';
    }

    /**
     * Whether the post is a collection in the documentation's logical hierarchy.
     *
     * @param WP_Post|null $post Edited post.
     * @return bool
     */
    public static function can_choose( $post ) {
        if ( ! $post || 'docs' !== $post->post_type || ! registered_meta_key_exists( 'post', self::META, 'docs' ) ) {
            return false;
        }

        $parent_id = DocsPress_Single_Documentation::parent_id( $post );
        $parent    = $parent_id ? get_post( $parent_id ) : null;

        if ( ! $parent || ! DocsPress_Help_Center::is_documentation( $parent ) ) {
            return false;
        }

        if ( DocsPress_Single_Documentation::id() === $parent_id || '' === trim( $post->post_content ) ) {
            return true;
        }

        $articles = get_posts(
            array(
                'post_type'      => 'docs',
                'post_parent'    => $post->ID,
                'post_status'    => 'any',
                'posts_per_page' => 1,
                'fields'         => 'ids',
            )
        );
        if ( $articles ) {
            return true;
        }

        $items = get_posts(
            array(
                'post_type'      => DocsPress_Collection_Items::POST_TYPE,
                'post_parent'    => $post->ID,
                'post_status'    => 'any',
                'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
            )
        );

        foreach ( $items as $item ) {
            $kind = get_post_meta( $item->ID, DocsPress_Collection_Items::KIND_META, true );
            if ( 'link' === $kind && '' !== (string) get_post_meta( $item->ID, DocsPress_Collection_Items::URL_META, true ) ) {
                return true;
            }

            if ( 'shared' === $kind ) {
                $article_id = (int) get_post_meta( $item->ID, DocsPress_Collection_Items::ARTICLE_META, true );
                $article    = $article_id ? get_post( $article_id ) : null;
                if ( $article && 'docs' === $article->post_type && ! in_array( $article->post_status, array( 'trash', 'auto-draft' ), true ) && DocsPress_Collection_Items::is_shared( $article_id ) ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Return the decorative icon for a collection card.
     *
     * @param int $collection_id Collection post ID.
     * @return string
     */
    public static function render( $collection_id ) {
        if ( ! function_exists( 'wp_get_icon' ) ) {
            return '';
        }

        $name = self::sanitize_name( get_post_meta( $collection_id, self::META, true ) );
        if ( '' === $name ) {
            return '';
        }

        list( $slug ) = explode( '/', $name, 2 );
        $collection   = WP_Icon_Collections_Registry::get_instance()->get_registered( $slug );
        if ( ! ( $collection['public'] ?? true ) ) {
            return '';
        }

        $svg = wp_get_icon( $name );
        return '' !== $svg ? '<span class="docspress-collection-icon" aria-hidden="true">' . $svg . '</span>' : '';
    }
}
