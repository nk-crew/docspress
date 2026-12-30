<?php
/**
 * AJAX.
 *
 * @package docspress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ajax Class
 */
class DocsPress_Ajax {
	/**
	 * Bind actions
	 */
	public function __construct() {
		add_action( 'wp_ajax_docspress_export_doc', array( $this, 'export_doc' ) );

		// nonce for feedback.
		add_action( 'wp_ajax_docspress_ajax_nonce', array( $this, 'send_nonce' ) );
		add_action( 'wp_ajax_nopriv_docspress_ajax_nonce', array( $this, 'send_nonce' ) );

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
			wp_send_json_error( __( 'You are not allowed to export this item.', 'docspress' ) );
		}

		include_once __DIR__ . '/class-export.php';
		$export_class = new DocsPress_Export();
		$export_class->run( $doc_id );

		exit;
	}

	/**
	 * Give the page a nonce before it sends feedback, because a page from a cache can hold an expired one.
	 *
	 * @return void
	 */
	public function send_nonce() {
		wp_send_json_success( wp_create_nonce( 'docspress-ajax' ) );
	}

	/**
	 * Store feedback for an article
	 *
	 * @return void
	 */
	public function handle_feedback() {
		check_ajax_referer( 'docspress-ajax' );

		// A page from a cache can still show the buttons.
		if ( ! DocsPress_Feedback::votes_enabled() ) {
			wp_send_json_error( __( 'Sorry, something went wrong on the server side!', 'docspress' ) );
		}

		$previous = array();

		if ( isset( $_COOKIE['docspress_response'] ) ) {
			$cookies_data = explode( ',', sanitize_text_field( wp_unslash( $_COOKIE['docspress_response'] ) ) );

			foreach ( $cookies_data as $data ) {
				$id = explode( '|', $data );

				if ( absint( $id[0] ) ) {
					// Only the two feedback meta keys may come back from the cookie.
					$previous[ (string) absint( $id[0] ) ] = isset( $id[1] ) && in_array( $id[1], array( 'positive', 'negative' ), true ) ? $id[1] : 'unknown';
				}
			}
		}

		$post_id = isset( $_POST['post_id'] ) ? (string) absint( $_POST['post_id'] ) : '0';
		$type    = isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : false;

		if (
			'docs' !== get_post_type( (int) $post_id ) ||
			( 'publish' !== get_post_status( (int) $post_id ) && ! current_user_can( 'read_post', (int) $post_id ) )
		) {
			wp_send_json_error( __( 'Sorry, something went wrong on the server side!', 'docspress' ) );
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
			$message = __( 'Sorry, you\'ve already recorded your feedback!', 'docspress' );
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

			// The latest vote goes last. A browser drops a cookie over 4096 bytes, and 150 votes fit with IDs of up to 13 digits.
			unset( $previous[ $post_id ] );
			$previous[ $post_id ] = $type;
			$previous             = array_slice( $previous, -150, null, true );
			$cookie_val           = implode( ',', array_map( static fn ( $id, $vote ) => "$id|$vote", array_keys( $previous ), $previous ) );

			setcookie( 'docspress_response', $cookie_val, time() + WEEK_IN_SECONDS, COOKIEPATH, COOKIE_DOMAIN );
		}

		$message = __( 'Thank you for feedback!', 'docspress' );
		wp_send_json_success( $message );
	}

	/**
	 * Save a feedback suggestion sent from the 2.x form.
	 */
	public function handle_feedback_suggestion() {
		check_ajax_referer( 'docspress-ajax' );

		if ( ! DocsPress_Feedback::suggestions_enabled() ) {
			wp_send_json_error( __( 'Sorry, something went wrong on the server side!', 'docspress' ) );
		}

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

		wp_send_json_success( __( 'Thank you for suggestions!', 'docspress' ) );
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
