<?php
/**
 * Feedback in WordPress's personal-data export and erase tools.
 *
 * @package @@plugin_name
 */

/**
 * Personal-data exporter and eraser for feedback entries, found by the email the reader typed.
 */
class DocsPress_Feedback_Privacy {
    const PER_PAGE = 100;

    /**
     * Hook the exporter and the eraser.
     */
    public static function init() {
        add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
        add_action( 'admin_init', array( __CLASS__, 'add_policy_text' ) );
    }

    /**
     * Suggest privacy policy text for what feedback stores.
     */
    public static function add_policy_text() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        wp_add_privacy_policy_content(
            __( 'DocsPress', '@@text_domain' ),
            wp_kses_post(
                wpautop(
                    __( 'When you answer “Was this page helpful?” on a documentation article and write a suggestion, we store the suggestion with the article it is about. We store your name and email address only when you type them into the form, and we do not store your IP address with the suggestion. When email notifications are on, the suggestion, with the name and email you typed, is also emailed to our team. Our team reads suggestions to improve the documentation. Suggestions are kept until we delete them or you ask us to; you can request an export or erasure of the suggestions sent with your email address.', '@@text_domain' )
                )
            )
        );
    }

    /**
     * Add the exporter.
     *
     * @param array $exporters Exporters.
     * @return array
     */
    public static function register_exporter( $exporters ) {
        $exporters['docspress-feedback'] = array(
            'exporter_friendly_name' => __( 'Docs feedback', '@@text_domain' ),
            'callback'               => array( __CLASS__, 'export' ),
        );

        return $exporters;
    }

    /**
     * Add the eraser.
     *
     * @param array $erasers Erasers.
     * @return array
     */
    public static function register_eraser( $erasers ) {
        $erasers['docspress-feedback'] = array(
            'eraser_friendly_name' => __( 'Docs feedback', '@@text_domain' ),
            'callback'             => array( __CLASS__, 'erase' ),
        );

        return $erasers;
    }

    /**
     * Entries sent with this email.
     *
     * @param string $email Email address.
     * @param int    $page  Page, from 1.
     * @return int[]
     */
    private static function entries( $email, $page ) {
        $email = strtolower( trim( (string) $email ) );

        if ( ! $email ) {
            return array();
        }

        return array_map(
            'intval',
            get_posts(
                array(
                    'post_type'        => DocsPress_Feedback::POST_TYPE,
                    'post_status'      => 'any',
                    'fields'           => 'ids',
                    'posts_per_page'   => self::PER_PAGE,
                    'paged'            => max( 1, (int) $page ),
                    'orderby'          => 'ID',
                    'order'            => 'ASC',
                    'no_found_rows'    => true,
                    'suppress_filters' => true,
                    'meta_key'         => DocsPress_Feedback::EMAIL_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'meta_value'       => $email, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                )
            )
        );
    }

    /**
     * Export the entries sent with this email.
     *
     * @param string $email Email address.
     * @param int    $page  Page, from 1.
     * @return array
     */
    public static function export( $email, $page = 1 ) {
        $ids     = self::entries( $email, $page );
        $answers = array(
            'positive' => __( 'Helpful', '@@text_domain' ),
            'negative' => __( 'Not helpful', '@@text_domain' ),
        );
        $items   = array();

        foreach ( $ids as $id ) {
            $entry   = get_post( $id );
            $article = $entry->post_parent && 'docs' === get_post_type( $entry->post_parent ) ? $entry->post_parent : 0;
            $vote    = get_post_meta( $id, DocsPress_Feedback::VOTE_META, true );
            $data    = array(
                array(
                    'name'  => __( 'Article', '@@text_domain' ),
                    'value' => $article ? get_the_title( $article ) . ' ' . get_permalink( $article ) : __( 'Deleted article', '@@text_domain' ),
                ),
                array(
                    'name'  => __( 'Received', '@@text_domain' ),
                    'value' => get_date_from_gmt( $entry->post_date_gmt ),
                ),
                array(
                    'name'  => __( 'Answer', '@@text_domain' ),
                    'value' => isset( $answers[ $vote ] ) ? $answers[ $vote ] : '',
                ),
                array(
                    'name'  => __( 'Comment', '@@text_domain' ),
                    // WordPress renders export values as HTML, so the text is escaped to show as typed.
                    'value' => esc_html( $entry->post_content ),
                ),
                array(
                    'name'  => __( 'Name', '@@text_domain' ),
                    'value' => get_post_meta( $id, DocsPress_Feedback::NAME_META, true ),
                ),
                array(
                    'name'  => __( 'Email', '@@text_domain' ),
                    'value' => get_post_meta( $id, DocsPress_Feedback::EMAIL_META, true ),
                ),
            );

            $items[] = array(
                'group_id'          => 'docspress-feedback',
                'group_label'       => __( 'Docs feedback', '@@text_domain' ),
                'group_description' => __( 'Comments sent under “Was this page helpful?” on documentation articles.', '@@text_domain' ),
                'item_id'           => 'docspress-feedback-' . $id,
                'data'              => array_values(
                    array_filter(
                        $data,
                        function ( $row ) {
                            return '' !== $row['value'];
                        }
                    )
                ),
            );
        }

        return array(
            'data' => $items,
            'done' => count( $ids ) < self::PER_PAGE,
        );
    }

    /**
     * Delete the entries sent with this email.
     *
     * @param string $email Email address.
     * @param int    $page  Page, from 1. Deleted entries leave the list, so each call reads the first page.
     * @return array
     */
    public static function erase( $email, $page = 1 ) {
        unset( $page );

        $ids      = self::entries( $email, 1 );
        $removed  = 0;
        $retained = 0;

        foreach ( $ids as $id ) {
            if ( wp_delete_post( $id, true ) ) {
                ++$removed;
            } else {
                ++$retained;
            }
        }

        return array(
            'items_removed'  => $removed > 0,
            'items_retained' => $retained > 0,
            'messages'       => $retained ? array( __( 'Some docs feedback could not be deleted.', '@@text_domain' ) ) : array(),
            // A batch that deleted nothing would come back unchanged on the next call.
            'done'           => count( $ids ) < self::PER_PAGE || ! $removed,
        );
    }
}

DocsPress_Feedback_Privacy::init();
