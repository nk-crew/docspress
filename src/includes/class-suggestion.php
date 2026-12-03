<?php
/**
 * Suggestion save and send email.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Suggestion
 *
 * @class       DocsPress_Suggestion
 * @package     docspress
 */
class DocsPress_Suggestion {
    /**
     * Keep the 2.x method callable without disclosing a visitor's address.
     *
     * @return string
     */
    public static function get_ip_address() {
        _deprecated_function( __METHOD__, '3.0.0' );
        return '';
    }

    /**
     * Send suggestion.
     *
     * @param array $data - suggestion data.
     *
     * @return boolean
     */
    public static function send( $data ) {
        self::mail_before_send();

        $success = self::process_mail( $data );

        self::mail_after_send();

        return $success;
    }

    /**
     * Process email using wp_mail function.
     *
     * @param array $data - Form block attributes.
     *
     * @return boolean
     */
    public static function process_mail( $data ) {
        // phpcs:ignore
        $wp_email = 'wordpress@' . preg_replace( '#^www\.#', '', strtolower( $_SERVER['SERVER_NAME'] ) );
        $name     = isset( $data['name'] ) ? (string) $data['name'] : '';
        $email    = isset( $data['email'] ) ? (string) $data['email'] : '';

        if ( $email ) {
            $from     = $name ? $name . ' <' . $email . '>' : $email;
            $reply_to = $name ? '"' . addcslashes( $name, '"\\' ) . '" <' . $email . '>' : $email;
        } else {
            $from     = $name ? $name : __( 'Anonymous', '@@text_domain' );
            $reply_to = '"' . addcslashes( $from, '"\\' ) . '" <' . $wp_email . '>';
        }

        $initial_from = $name ? $name : ( $email ? $email : $from );

        $data['from'] = $from;
        // Theme copies of the 2.x email template still print this key.
        $data['ip_address'] = '';
        $data['blogname']   = wp_specialchars_decode( get_option( 'blogname' ), ENT_QUOTES );

        $admin_email = docspress()->get_option( 'show_feedback_suggestion_email', 'docspress_single', '' ) ? docspress()->get_option( 'show_feedback_suggestion_email', 'docspress_single', '' ) : get_option( 'admin_email' );

        // translators: %s - user name.
        $subject = sprintf( __( 'New Doc Suggestion by "%s"', '@@text_domain' ), $initial_from );

        // Prepare headers.
        $headers = array(
            'Content-Type: text/html; charset="' . get_option( 'blog_charset' ) . '"',
            'From: "' . $data['blogname'] . '" <' . $admin_email . '>',
            'Return-Path: ' . $admin_email,
            'Reply-To: ' . $reply_to,
            // Disable auto email response in SupportOS.
            'X-Auto-Response-Suppress: All',
        );

        // Prepare message.
        $message = self::get_mail_html( $data );

        return wp_mail( $admin_email, wp_specialchars_decode( $subject ), $message, $headers );
    }

    /**
     * Get mail HTML template.
     *
     * @param array $attributes - From block attributes.
     *
     * @return string
     */
    public static function get_mail_html( $attributes ) {
        ob_start();

        docspress()->get_template_part(
            'feedback-mail',
            array(
                'data' => $attributes,
            )
        );

        return ob_get_clean();
    }

    /**
     * Mail before send.
     */
    public static function mail_before_send() {
        add_filter( 'wp_mail_content_type', array( __CLASS__, 'get_content_type' ) );
    }

    /**
     * Mail after send.
     */
    public static function mail_after_send() {
        remove_filter( 'wp_mail_content_type', array( __CLASS__, 'get_content_type' ) );
    }

    /**
     * Change wp_mail content type to HTML.
     *
     * @return string
     */
    public static function get_content_type() {
        return 'text/html';
    }
}
