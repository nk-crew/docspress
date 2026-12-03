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
                    'value' => $entry->post_content,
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

        $ids     = self::entries( $email, 1 );
        $removed = false;

        foreach ( $ids as $id ) {
            if ( wp_delete_post( $id, true ) ) {
                $removed = true;
            }
        }

        return array(
            'items_removed'  => $removed,
            'items_retained' => false,
            'messages'       => array(),
            'done'           => count( $ids ) < self::PER_PAGE,
        );
    }
}

DocsPress_Feedback_Privacy::init();
