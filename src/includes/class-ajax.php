<?php
/**
 * AJAX.
 *
 * @package @@plugin_name
 */

/**
 * Ajax Class
 */
class DocsPress_Ajax {
    /**
     * Bind actions
     */
    public function __construct() {
        add_action( 'wp_ajax_docspress_export_doc', array( $this, 'export_doc' ) );

        // feedback.
        add_action( 'wp_ajax_docspress_ajax_feedback', array( $this, 'handle_feedback' ) );
        add_action( 'wp_ajax_nopriv_docspress_ajax_feedback', array( $this, 'handle_feedback' ) );

        // feedback suggestion.
        add_action( 'wp_ajax_docspress_ajax_feedback_suggestion', array( $this, 'handle_feedback_suggestion' ) );
        add_action( 'wp_ajax_nopriv_docspress_ajax_feedback_suggestion', array( $this, 'handle_feedback_suggestion' ) );
    }

    /**
     * Export as HTML
     *
     * @return void
     */
    public function export_doc() {
        check_ajax_referer( 'docspress-admin-nonce' );

        // phpcs:ignore
        $doc_id = isset( $_GET['doc_id'] ) ? absint( $_GET['doc_id'] ) : 0;
        $doc    = $doc_id ? get_post( $doc_id ) : null;

        if ( ! $doc || 'docs' !== $doc->post_type ||
            ! current_user_can( get_post_type_object( 'docs' )->cap->edit_posts ) ||
            ! current_user_can( 'edit_doc', $doc_id ) ||
            ( 'publish' !== $doc->post_status && get_current_user_id() !== (int) $doc->post_author && ! current_user_can( 'read_post', $doc_id ) )
        ) {
            wp_send_json_error( __( 'You are not allowed to export this item.', '@@text_domain' ) );
        }

        include_once __DIR__ . '/class-export.php';
        $export_class = new DocsPress_Export();
        $export_class->run( $doc_id );

        exit;
    }

    /**
     * Store feedback for an article
     *
     * @return void
     */
    public function handle_feedback() {
        check_ajax_referer( 'docspress-ajax' );

        $previous = array();

        if ( isset( $_COOKIE['docspress_response'] ) ) {
            $cookies_data = explode( ',', sanitize_text_field( wp_unslash( $_COOKIE['docspress_response'] ) ) );

            foreach ( $cookies_data as $data ) {
                $id = explode( '|', $data );

                if ( isset( $id[0] ) ) {
                    // Only the two feedback meta keys may come back from the cookie.
                    $previous[ (string) $id[0] ] = isset( $id[1] ) && in_array( $id[1], array( 'positive', 'negative' ), true ) ? $id[1] : 'unknown';
                }
            }
        }

        $post_id = isset( $_POST['post_id'] ) ? (string) absint( $_POST['post_id'] ) : '0';
        $type    = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : false;

        if (
            'docs' !== get_post_type( (int) $post_id ) ||
            ( 'publish' !== get_post_status( (int) $post_id ) && ! current_user_can( 'read_post', (int) $post_id ) )
        ) {
            wp_send_json_error( __( 'Sorry, something went wrong on the server side!', '@@text_domain' ) );
        }

        if ( $type && ! in_array( $type, array( 'positive', 'negative' ), true ) ) {
            $type = false;
        }

        // check previous response.
        if (
            isset( $previous[ $post_id ] ) &&
            (
                'unknown' === $previous[ $post_id ] ||
                $type === $previous[ $post_id ]
            )
        ) {
            $message = __( 'Sorry, you\'ve already recorded your feedback!', '@@text_domain' );
            wp_send_json_error( $message );
        }

        // seems new.
        if ( $type ) {
            $count = (int) get_post_meta( $post_id, $type, true );
            update_post_meta( $post_id, $type, $count + 1 );

            // remove previous feedback.
            if ( isset( $previous[ $post_id ] ) && 'unknown' !== $previous[ $post_id ] ) {
                $count = (int) get_post_meta( $post_id, $previous[ $post_id ], true );
                update_post_meta( $post_id, $previous[ $post_id ], $count - 1 );
            }

            $previous[ $post_id ] = $post_id . '|' . $type;
            $cookie_val           = implode( ',', $previous );

            setcookie( 'docspress_response', $cookie_val, time() + WEEK_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN );
        }

        $message = __( 'Thank you for feedback!', '@@text_domain' );
        wp_send_json_success( $message );
    }

    /**
     * Save a feedback suggestion sent from the 2.x form.
     */
    public function handle_feedback_suggestion() {
        check_ajax_referer( 'docspress-ajax' );

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- DocsPress_Feedback::submit() sanitizes each field.
        $field = function ( $key ) {
            return isset( $_POST[ $key ] ) ? (string) wp_unslash( $_POST[ $key ] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
        };
        // phpcs:enable

        $name  = $field( 'name' );
        $email = $field( 'email' );
        $from  = trim( $field( 'from' ) );

        // Theme copies of the 2.x form send one "from" field with a name or an email.
        if ( '' === $name && '' === $email && '' !== $from ) {
            if ( is_email( $from ) ) {
                $email = $from;
            } else {
                $name = $from;
            }
        }

        $result = DocsPress_Feedback::submit(
            array(
                'article' => absint( $field( 'post_id' ) ),
                'vote'    => $field( 'feedback_type' ),
                'comment' => $field( 'suggestion' ),
                'name'    => $name,
                'email'   => $email,
                'website' => $field( 'docspress_website' ),
            )
        );

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( $result->get_error_message() );
        }

        wp_send_json_success( __( 'Thank you for suggestions!', '@@text_domain' ) );
    }

    /**
     * Reserve a feedback submission for a 2.x caller.
     *
     * @return bool
     */
    public function suggestion_allowed() {
        _deprecated_function( __METHOD__, '3.0.0', 'DocsPress_Feedback::submit()' );
        return DocsPress_Feedback::count_submit( 1 );
    }
}

new DocsPress_Ajax();
