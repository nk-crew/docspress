<?php
/**
 * Reader feedback stored as entries.
 *
 * A comment a reader sends under "Was this page helpful?" becomes a `docspress_feedback` post:
 * private, `post_parent` is the article, `post_content` is the comment. Name and email are
 * stored only when the reader typed them, and no IP address is stored. A vote alone only
 * updates the article's 2.x `positive` / `negative` counters.
 *
 * @package @@plugin_name
 */

/**
 * Feedback entries.
 */
class DocsPress_Feedback {
    const POST_TYPE     = 'docspress_feedback';
    const VOTE_META     = '_docspress_feedback_vote';
    const STATUS_META   = '_docspress_feedback_status';
    const ASSIGNEE_META = '_docspress_feedback_assignee';
    const NAME_META     = '_docspress_feedback_name';
    const EMAIL_META    = '_docspress_feedback_email';
    const HASH_META     = '_docspress_feedback_hash';
    const EVENT_META    = '_docspress_feedback_event';
    const THROTTLE_LOCK = 'docspress_feedback_lock';

    const STATUSES = array( 'new', 'in-progress', 'resolved' );
    const VOTES    = array( 'positive', 'negative' );

    /**
     * Hook the post type.
     */
    public static function init() {
        add_action( 'init', array( __CLASS__, 'register_post_type' ) );
    }

    /**
     * Register the non-public post type that stores feedback entries.
     */
    public static function register_post_type() {
        register_post_type(
            self::POST_TYPE,
            array(
                'labels'              => array(
                    'name'          => __( 'Docs feedback', '@@text_domain' ),
                    'singular_name' => __( 'Docs feedback entry', '@@text_domain' ),
                ),
                'public'              => false,
                'publicly_queryable'  => false,
                'exclude_from_search' => true,
                'show_ui'             => false,
                'show_in_rest'        => false,
                'show_in_nav_menus'   => false,
                'hierarchical'        => false,
                'rewrite'             => false,
                'query_var'           => false,
                'can_export'          => false,
                'map_meta_cap'        => true,
                'capability_type'     => array( 'doc', 'docs' ),
                'capabilities'        => array( 'create_posts' => 'do_not_allow' ),
                'supports'            => array( 'editor', 'custom-fields' ),
            )
        );
    }

    /**
     * Capability that opens the inbox: the roles that manage docs today hold it.
     *
     * @return string
     */
    public static function capability() {
        return get_post_type_object( 'docs' )->cap->edit_others_posts;
    }

    /**
     * Whether the current user may read and work the inbox.
     *
     * @return bool
     */
    public static function can_manage() {
        return current_user_can( self::capability() );
    }

    /**
     * Whether new-feedback emails are on. On by default and for sites upgraded from 2.x,
     * which always sent them.
     *
     * @return bool
     */
    public static function emails_enabled() {
        return (bool) docspress()->get_option( 'feedback_email', 'docspress_single', true );
    }

    /**
     * Save a reader's comment. A repeated submit of the same comment returns the entry it
     * created and saves nothing new.
     *
     * @param array $args Fields: article, vote (positive, negative or empty), comment, name, email, and website (a honeypot only bots fill).
     * @return array|WP_Error array( 'id' => entry ID or 0, 'created' => bool ).
     */
    public static function submit( $args ) {
        $args = wp_parse_args(
            $args,
            array(
                'article' => 0,
                'vote'    => '',
                'comment' => '',
                'name'    => '',
                'email'   => '',
                'website' => '',
            )
        );

        // Bots that fill the hidden field get the usual answer, and nothing is saved.
        if ( '' !== trim( (string) $args['website'] ) ) {
            return array(
                'id'      => 0,
                'created' => false,
            );
        }

        $article = (int) $args['article'];

        if (
            'docs' !== get_post_type( $article ) ||
            ( 'publish' !== get_post_status( $article ) && ! current_user_can( 'read_post', $article ) )
        ) {
            return new WP_Error( 'docspress_feedback_article', __( 'Sorry, something went wrong on the server side!', '@@text_domain' ), array( 'status' => 400 ) );
        }

        $comment = self::plain_text( $args['comment'] );
        $vote    = in_array( $args['vote'], self::VOTES, true ) ? $args['vote'] : '';
        $name    = mb_substr( trim( sanitize_text_field( (string) $args['name'] ) ), 0, 100 );
        $email   = trim( (string) $args['email'] );

        if ( '' === $comment ) {
            return new WP_Error( 'docspress_feedback_empty', __( 'Write your suggestion first.', '@@text_domain' ), array( 'status' => 400 ) );
        }

        if ( '' !== $email ) {
            $email = strtolower( sanitize_email( $email ) );

            if ( ! is_email( $email ) ) {
                return new WP_Error( 'docspress_feedback_email', __( 'Enter a valid email address or leave it empty.', '@@text_domain' ), array( 'status' => 400 ) );
            }
        }

        $hash = md5( implode( "\n", array( $article, $vote, $comment, $name, $email ) ) );

        $existing = self::same_entries( $article, $hash );
        if ( $existing ) {
            return array(
                'id'      => $existing[0],
                'created' => false,
            );
        }

        if ( ! self::count_submit( 1 ) ) {
            return new WP_Error( 'docspress_feedback_limit', __( 'Too many suggestions, please try again later.', '@@text_domain' ), array( 'status' => 429 ) );
        }

        // Visitors lack unfiltered_html, so kses would strip what the reader typed; the text is stored as typed and escaped on output.
        $keep_text = function ( $data ) use ( $comment ) {
            global $wpdb;

            if ( self::POST_TYPE === $data['post_type'] ) {
                // A utf8mb3 column refuses 4-byte characters, so they go in as entities, as WordPress does for posts.
                $charset              = $wpdb->get_col_charset( $wpdb->posts, 'post_content' );
                $data['post_content'] = wp_slash( 'utf8' === $charset || 'utf8mb3' === $charset ? wp_encode_emoji( $comment ) : $comment );
            }
            return $data;
        };
        add_filter( 'wp_insert_post_data', $keep_text, 99 );

        // wp_insert_post() and the meta it saves expect slashed data.
        $id = wp_insert_post(
            wp_slash(
                array(
                    'post_type'    => self::POST_TYPE,
                    'post_status'  => 'private',
                    'post_parent'  => $article,
                    'post_author'  => 0,
                    'post_title'   => '',
                    'post_content' => $comment,
                    'meta_input'   => array_filter(
                        array(
                            self::STATUS_META => 'new',
                            self::VOTE_META   => $vote,
                            self::NAME_META   => $name,
                            self::EMAIL_META  => $email,
                            self::HASH_META   => $hash,
                        )
                    ),
                )
            ),
            true
        );

        remove_filter( 'wp_insert_post_data', $keep_text, 99 );

        if ( is_wp_error( $id ) ) {
            self::count_submit( -1 );
            return $id;
        }

        // Two identical submits at the same moment both insert; the older entry stays and the newer one goes.
        $same = self::same_entries( $article, $hash );
        if ( $same && $same[0] !== $id ) {
            wp_delete_post( $id, true );
            self::count_submit( -1 );

            return array(
                'id'      => $same[0],
                'created' => false,
            );
        }

        if ( self::emails_enabled() ) {
            DocsPress_Suggestion::send(
                array(
                    'post'          => get_post( $article ),
                    'name'          => $name,
                    'email'         => $email,
                    'feedback_type' => $vote,
                    'suggestion'    => nl2br( esc_html( $comment ) ),
                )
            );
        }

        return array(
            'id'      => $id,
            'created' => true,
        );
    }

    /**
     * Text as the person typed it: valid UTF-8 without control characters, Unix line ends, trimmed,
     * at most 5000 characters.
     * Every place that shows it escapes it.
     *
     * @param mixed $text Text.
     * @return string
     */
    public static function plain_text( $text ) {
        $text = wp_check_invalid_utf8( (string) $text, true );
        $text = str_replace( array( "\r\n", "\r" ), "\n", $text );
        $text = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text );

        return trim( mb_substr( trim( $text ), 0, 5000 ) );
    }

    /**
     * Entries with the same content for the same article received in the last hour, oldest first.
     *
     * @param int    $article Article ID.
     * @param string $hash    Content hash.
     * @return int[]
     */
    private static function same_entries( $article, $hash ) {
        return array_map(
            'intval',
            get_posts(
                array(
                    'post_type'        => self::POST_TYPE,
                    'post_status'      => 'any',
                    'post_parent'      => $article,
                    'fields'           => 'ids',
                    'posts_per_page'   => 5,
                    'orderby'          => 'ID',
                    'order'            => 'ASC',
                    'no_found_rows'    => true,
                    'suppress_filters' => true,
                    'date_query'       => array(
                        array(
                            'column' => 'post_date_gmt',
                            'after'  => gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS ),
                        ),
                    ),
                    'meta_key'         => self::HASH_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'meta_value'       => $hash, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                )
            )
        );
    }

    /**
     * Add a step to the per-client and the site-wide daily submit counters.
     *
     * The client key is a hash of the address that expires with its window; the address
     * itself is never stored.
     *
     * @param int $step 1 to reserve a submit, -1 to give it back.
     * @return bool False when a reservation is refused by a limit.
     */
    private static function count_submit( $step ) {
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

        // Overlapping requests would read the same counts and all pass, so they take turns.
        $token = DocsPress_Lock::acquire( self::THROTTLE_LOCK, 5 );
        if ( ! $token ) {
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

        DocsPress_Lock::release( self::THROTTLE_LOCK, '% ' . $token );

        return $allowed;
    }

    /**
     * Number of entries with the New status.
     *
     * @return int
     */
    public static function count_new() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
                WHERE p.post_type = %s AND p.post_status = 'private' AND m.meta_value = 'new'",
                self::STATUS_META,
                self::POST_TYPE
            )
        );
    }
}

DocsPress_Feedback::init();
