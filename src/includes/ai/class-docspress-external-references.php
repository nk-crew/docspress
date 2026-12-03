<?php
/**
 * Private external references in the document editor.
 *
 * @package docspress
 */

defined( 'ABSPATH' ) || exit;

/**
 * Store one validated, newline-separated list per doc.
 */
class DocsPress_External_References {
    public const FIELD = 'docspress_external_references';
    public const META  = '_docspress_external_references';

    /**
     * Register the editor-only field.
     */
    public static function init() {
        add_action( 'rest_api_init', array( self::class, 'register_field' ) );
    }

    /**
     * Expose references in edit context, with independent per-article permission checks.
     */
    public static function register_field() {
        register_rest_field(
            'docs',
            self::FIELD,
            array(
                'schema'          => array(
                    'type'        => 'string',
                    'context'     => array( 'edit' ),
                    'maxLength'   => 25700,
                    'arg_options' => array( 'sanitize_callback' => array( self::class, 'normalize' ) ),
                ),
                'get_callback'    => array( self::class, 'read' ),
                'update_callback' => array( self::class, 'save' ),
            )
        );
    }

    /**
     * Read references for the block editor.
     *
     * @param array $post REST representation of the post.
     * @return string|null
     */
    public static function read( $post ) {
        return current_user_can( 'edit_post', $post['id'] ) ? get_post_meta( $post['id'], self::META, true ) : null;
    }

    /**
     * Validate and save the editor's list.
     *
     * @param string  $value Submitted references.
     * @param WP_Post $post Article.
     * @return true|WP_Error
     */
    public static function save( $value, $post ) {
        if ( ! current_user_can( 'edit_post', $post->ID ) ) {
            return new WP_Error( 'docspress_references_forbidden', __( 'You cannot edit these external references.', '@@text_domain' ), array( 'status' => 403 ) );
        }

        if ( get_post_meta( $post->ID, self::META, true ) === $value ) {
            return true;
        }

        if ( ! update_post_meta( $post->ID, self::META, wp_slash( $value ) ) ) {
            return new WP_Error( 'docspress_references_save_failed', __( 'Could not save external references.', '@@text_domain' ), array( 'status' => 500 ) );
        }

        return true;
    }

    /**
     * Normalize editor input before WordPress saves the post.
     *
     * @param string $value Submitted references.
     * @return string|WP_Error
     */
    public static function normalize( $value ) {
        $lines = preg_split( '/\r\n|\n|\r/', $value );
        $lines = array_values( array_filter( array_map( 'trim', $lines ), 'strlen' ) );
        if ( count( $lines ) > 100 ) {
            return new WP_Error( 'docspress_too_many_references', __( 'Enter no more than 100 external references.', '@@text_domain' ), array( 'status' => 400 ) );
        }

        foreach ( $lines as $line ) {
            if ( ! self::valid( $line ) ) {
                return new WP_Error( 'docspress_invalid_reference', __( 'Write each external reference as kind:identifier, up to 256 characters per line. Asterisks are reserved for prefix searches.', '@@text_domain' ), array( 'status' => 400 ) );
            }
        }

        return implode( "\n", array_unique( $lines ) );
    }

    /**
     * Validate an exact reference or a prefix after removing the trailing asterisk.
     *
     * @param string $reference Reference or prefix.
     * @param bool   $prefix Whether a trailing asterisk was provided.
     * @return bool
     */
    public static function valid( $reference, $prefix = false ) {
        return strlen( $reference ) <= 1024
            && preg_match( '/\A.{1,256}\z/us', $reference )
            && preg_match( '/\A[a-zA-Z][a-zA-Z0-9_-]*:[^\p{Cc}*]*\z/u', $reference )
            && ( $prefix || strpos( $reference, ':' ) < strlen( $reference ) - 1 );
    }

    /**
     * Match one whole reference or the beginning of a reference.
     *
     * @param int    $id Article ID.
     * @param string $reference Validated reference or prefix.
     * @param bool   $prefix Whether to match the prefix.
     * @return bool
     */
    public static function matches( $id, $reference, $prefix ) {
        foreach ( explode( "\n", get_post_meta( $id, self::META, true ) ) as $line ) {
            if ( $prefix ? str_starts_with( $line, $reference ) : $line === $reference ) {
                return true;
            }
        }
        return false;
    }
}
