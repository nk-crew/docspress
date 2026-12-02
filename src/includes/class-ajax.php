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

        if ( ! current_user_can( 'edit_doc', $doc_id ) ) {
            wp_send_json_error( __( 'You are not allowed to export this item.', '@@text_domain' ) );
        }

        if ( $doc_id ) {
            include_once __DIR__ . '/class-export.php';
            $export_class = new DocsPress_Export();
            $export_class->run( $doc_id );
        }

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
     * Prepare feedback suggestion to email.
     */
    public function handle_feedback_suggestion() {
        check_ajax_referer( 'docspress-ajax' );

        $email = docspress()->get_option( 'show_feedback_suggestion_email', 'docspress_single', '' );

        if ( ! $email ) {
            $email = get_option( 'admin_email' );
        }

        if ( ! $email ) {
            $response = __( 'Sorry, something went wrong on the server side!', '@@text_domain' );
            wp_send_json_error( $response );
            return;
        }

        // Honeypot: bots that fill the hidden field get the usual success reply and no email.
        if ( ! empty( $_POST['docspress_website'] ) ) {
            wp_send_json_success( __( 'Thank you for suggestions!', '@@text_domain' ) );
        }

        $post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;

        if (
            'docs' !== get_post_type( $post_id ) ||
            ( 'publish' !== get_post_status( $post_id ) && ! current_user_can( 'read_post', $post_id ) )
        ) {
            wp_send_json_error( __( 'Sorry, something went wrong on the server side!', '@@text_domain' ) );
        }

        $post          = get_post( $post_id );
        $feedback_type = isset( $_POST['feedback_type'] ) ? sanitize_text_field( wp_unslash( $_POST['feedback_type'] ) ) : '';
        $feedback_type = in_array( $feedback_type, array( 'positive', 'negative' ), true ) ? $feedback_type : '';
        $suggestion    = isset( $_POST['suggestion'] ) ? nl2br( htmlspecialchars( mb_substr( wp_unslash( $_POST['suggestion'] ), 0, 5000 ) ) ) : ''; // phpcs:ignore
        $from          = isset( $_POST['from'] ) && ! empty( $_POST['from'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['from'] ) ), 0, 200 ) : '';

        if ( $feedback_type && $suggestion ) {
            if ( ! $this->suggestion_allowed() ) {
                wp_send_json_error( __( 'Too many suggestions, please try again later.', '@@text_domain' ) );
            }

            $is_sent = DocsPress_Suggestion::send(
                array(
                    'post'          => $post,
                    'from'          => $from,
                    'feedback_type' => $feedback_type,
                    'suggestion'    => $suggestion,
                )
            );

            if ( ! $is_sent ) {
                // Nothing went out, so the attempt does not use up the limits.
                $this->count_suggestion( -1 );
                $response = __( 'Sorry, something went wrong with the mail server, your suggestions were not sent!', '@@text_domain' );
                wp_send_json_error( $response );
                return;
            }
        }

        $response = __( 'Thank you for suggestions!', '@@text_domain' );
        wp_send_json_success( $response );
    }

    /**
     * Count a suggestion email against the per-client and the site-wide daily limits.
     *
     * @return bool - false when a limit is already reached.
     */
    public function suggestion_allowed() {
        return $this->count_suggestion( 1 );
    }

    /**
     * Add a step to the per-client and the daily suggestion counters.
     *
     * @param int $step - 1 to reserve a suggestion, -1 to give it back.
     *
     * @return bool - false when a reservation is refused by a limit.
     */
    private function count_suggestion( $step ) {
        global $wpdb;

        $limits = apply_filters(
            'docspress_suggestion_limits',
            array(
                'per_client'    => 3,
                'client_window' => 10 * MINUTE_IN_SECONDS,
                'per_day'       => 50,
            )
        );

        $now    = time();
        $ip     = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
        $client = 'docspress_suggestion_' . substr( wp_hash( $ip ), 0, 32 );
        $day    = 'docspress_suggestions_' . gmdate( 'Ymd', $now );

        // Overlapping requests would read the same counts and all pass, so they take turns on the daily counter.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 5 )', $day ) ) ) {
            return false;
        }

        // Each counter is array( count, window start ); a transient refresh keeps the window's original end.
        $client_hits = get_transient( $client );
        $client_hits = is_array( $client_hits ) ? $client_hits : array( 0, $now );
        $day_count   = (int) get_transient( $day );
        $allowed     = $step < 0 || ( $client_hits[0] < (int) $limits['per_client'] && $day_count < (int) $limits['per_day'] );

        if ( $allowed ) {
            set_transient( $client, array( max( 0, $client_hits[0] + $step ), $client_hits[1] ), max( 1, $client_hits[1] + (int) $limits['client_window'] - $now ) );
            set_transient( $day, max( 0, $day_count + $step ), DAY_IN_SECONDS );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $day ) );

        return $allowed;
    }
}

new DocsPress_Ajax();
