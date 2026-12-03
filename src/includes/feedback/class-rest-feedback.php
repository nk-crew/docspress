<?php
/**
 * REST API of reader feedback: the submit route readers use and the inbox routes.
 *
 * @package @@plugin_name
 */

/**
 * Feedback REST routes.
 */
class DocsPress_REST_Feedback {
    const ROUTE_NAMESPACE = 'docspress/v1';

    /**
     * Hook the routes.
     */
    public function __construct() {
        add_action( 'rest_api_init', array( $this, 'register_routes' ) );
    }

    /**
     * Register the routes.
     */
    public function register_routes() {
        $id_arg = array(
            'type'     => 'integer',
            'required' => true,
            'minimum'  => 1,
        );

        register_rest_route(
            self::ROUTE_NAMESPACE,
            '/feedback',
            array(
                array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'submit' ),
                    'permission_callback' => '__return_true',
                    'args'                => array(
                        'article' => $id_arg,
                        'vote'    => array(
                            'type'    => 'string',
                            'enum'    => array( '', 'positive', 'negative' ),
                            'default' => '',
                        ),
                        'comment' => array(
                            'type'     => 'string',
                            'required' => true,
                        ),
                        'name'    => array(
                            'type'    => 'string',
                            'default' => '',
                        ),
                        'email'   => array(
                            'type'    => 'string',
                            'default' => '',
                        ),
                        'website' => array(
                            'type'    => 'string',
                            'default' => '',
                        ),
                    ),
                ),
                array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'get_list' ),
                    'permission_callback' => array( 'DocsPress_Feedback', 'can_manage' ),
                    'args'                => array(
                        'status'   => array(
                            'type'    => 'string',
                            'enum'    => array_merge( array( 'all' ), DocsPress_Feedback::STATUSES ),
                            'default' => 'all',
                        ),
                        'article'  => array(
                            'type'    => 'integer',
                            'default' => 0,
                            'minimum' => 0,
                        ),
                        'vote'     => array(
                            'type'    => 'string',
                            'enum'    => array( '', 'positive', 'negative' ),
                            'default' => '',
                        ),
                        'search'   => array(
                            'type'    => 'string',
                            'default' => '',
                        ),
                        'page'     => array(
                            'type'    => 'integer',
                            'default' => 1,
                            'minimum' => 1,
                        ),
                        'per_page' => array(
                            'type'    => 'integer',
                            'default' => 20,
                            'minimum' => 1,
                            'maximum' => 100,
                        ),
                        'order'    => array(
                            'type'    => 'string',
                            'enum'    => array( 'asc', 'desc' ),
                            'default' => 'desc',
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            self::ROUTE_NAMESPACE,
            '/feedback/(?P<id>[\d]+)',
            array(
                array(
                    'methods'             => 'GET',
                    'callback'            => array( $this, 'get_entry' ),
                    'permission_callback' => array( 'DocsPress_Feedback', 'can_manage' ),
                    'args'                => array( 'id' => $id_arg ),
                ),
                array(
                    'methods'             => 'POST',
                    'callback'            => array( $this, 'update_entry' ),
                    'permission_callback' => array( 'DocsPress_Feedback', 'can_manage' ),
                    'args'                => array(
                        'id'       => $id_arg,
                        'status'   => array(
                            'type' => 'string',
                            'enum' => DocsPress_Feedback::STATUSES,
                        ),
                        'assignee' => array(
                            'type'    => 'integer',
                            'minimum' => 0,
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            self::ROUTE_NAMESPACE,
            '/feedback/(?P<id>[\d]+)/notes',
            array(
                'methods'             => 'POST',
                'callback'            => array( $this, 'add_note' ),
                'permission_callback' => array( 'DocsPress_Feedback', 'can_manage' ),
                'args'                => array(
                    'id'         => $id_arg,
                    'text'       => array(
                        'type'     => 'string',
                        'required' => true,
                    ),
                    'request_id' => array(
                        'type'    => 'string',
                        'pattern' => '^[A-Za-z0-9-]{8,64}$',
                    ),
                ),
            )
        );
    }

    /**
     * POST a reader's comment.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function submit( $request ) {
        $result = DocsPress_Feedback::submit(
            array(
                'article' => $request['article'],
                'vote'    => $request['vote'],
                'comment' => $request['comment'],
                'name'    => $request['name'],
                'email'   => $request['email'],
                'website' => $request['website'],
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return rest_ensure_response(
            array(
                'message' => __( 'Thank you for suggestions!', '@@text_domain' ),
            )
        );
    }

    /**
     * GET a page of entries, with the counts per status, the articles that have feedback and
     * the people an entry can be assigned to.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response
     */
    public function get_list( $request ) {
        $meta_query = array();

        if ( 'all' !== $request['status'] ) {
            $meta_query[] = array(
                'key'   => DocsPress_Feedback::STATUS_META,
                'value' => $request['status'],
            );
        }

        if ( $request['vote'] ) {
            $meta_query[] = array(
                'key'   => DocsPress_Feedback::VOTE_META,
                'value' => $request['vote'],
            );
        }

        $args = array(
            'post_type'        => DocsPress_Feedback::POST_TYPE,
            'post_status'      => 'private',
            'posts_per_page'   => $request['per_page'],
            'paged'            => $request['page'],
            'orderby'          => array(
                'date' => strtoupper( $request['order'] ),
                'ID'   => strtoupper( $request['order'] ),
            ),
            'suppress_filters' => true,
            'meta_query'       => $meta_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
        );

        if ( $request['article'] ) {
            $args['post_parent'] = $request['article'];
        }

        if ( '' !== trim( $request['search'] ) ) {
            $args['s'] = trim( $request['search'] );
        }

        $query = new WP_Query( $args );

        return rest_ensure_response(
            array(
                'items'    => array_map( array( $this, 'entry_data' ), $query->posts ),
                'total'    => (int) $query->found_posts,
                'pages'    => (int) $query->max_num_pages,
                'counts'   => $this->counts(),
                'articles' => $this->articles(),
                'team'     => array_map(
                    function ( $id, $name ) {
                        return array(
                            'id'   => $id,
                            'name' => $name,
                        );
                    },
                    array_keys( $this->team() ),
                    $this->team()
                ),
            )
        );
    }

    /**
     * GET one entry with its history.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_entry( $request ) {
        $entry = $this->entry( $request['id'] );

        if ( is_wp_error( $entry ) ) {
            return $entry;
        }

        return rest_ensure_response( $this->entry_data( $entry, true ) );
    }

    /**
     * POST a new status or assignee. Setting the value an entry already has changes nothing.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_entry( $request ) {
        $entry = $this->entry( $request['id'] );

        if ( is_wp_error( $entry ) ) {
            return $entry;
        }

        if ( isset( $request['assignee'] ) && $request['assignee'] && ! isset( $this->team()[ $request['assignee'] ] ) ) {
            return new WP_Error( 'docspress_feedback_assignee', __( 'This person cannot work on feedback. Reload the page and pick someone else.', '@@text_domain' ), array( 'status' => 400 ) );
        }

        $changes = array(
            'status'   => DocsPress_Feedback::STATUS_META,
            'assignee' => DocsPress_Feedback::ASSIGNEE_META,
        );

        foreach ( $changes as $field => $meta_key ) {
            if ( ! isset( $request[ $field ] ) ) {
                continue;
            }

            $value = 'assignee' === $field ? (int) $request[ $field ] : (string) $request[ $field ];

            if ( (string) get_post_meta( $entry->ID, $meta_key, true ) === (string) $value || ( 'assignee' === $field && ! $value && ! get_post_meta( $entry->ID, $meta_key, true ) ) ) {
                continue;
            }

            if ( 'assignee' === $field && ! $value ) {
                delete_post_meta( $entry->ID, $meta_key );
            } else {
                update_post_meta( $entry->ID, $meta_key, $value );
            }

            $this->add_event(
                $entry->ID,
                array(
                    'type'  => $field,
                    'value' => $value,
                )
            );
        }

        return rest_ensure_response( $this->entry_data( get_post( $entry->ID ), true ) );
    }

    /**
     * POST an internal note. A repeated request with the same ID adds nothing.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function add_note( $request ) {
        $entry = $this->entry( $request['id'] );

        if ( is_wp_error( $entry ) ) {
            return $entry;
        }

        $text = DocsPress_Feedback::plain_text( $request['text'] );

        if ( '' === $text ) {
            return new WP_Error( 'docspress_feedback_note', __( 'Write the note first.', '@@text_domain' ), array( 'status' => 400 ) );
        }

        $request_id = (string) $request['request_id'];
        $repeated   = false;

        // A retry that arrives while the first request still runs must see its note.
        $lock  = 'docspress_feedback_note_' . $entry->ID;
        $token = DocsPress_Lock::acquire( $lock );

        if ( ! $token ) {
            return new WP_Error( 'docspress_conflict', __( 'Someone else is changing this feedback right now. Try again in a moment.', '@@text_domain' ), array( 'status' => 409 ) );
        }

        if ( $request_id ) {
            foreach ( get_post_meta( $entry->ID, DocsPress_Feedback::EVENT_META, false ) as $event ) {
                if ( is_array( $event ) && isset( $event['request'] ) && $event['request'] === $request_id ) {
                    $repeated = true;
                }
            }
        }

        if ( ! $repeated ) {
            $this->add_event(
                $entry->ID,
                array(
                    'type'    => 'note',
                    'value'   => $text,
                    'request' => $request_id,
                )
            );
        }

        DocsPress_Lock::release( $lock, '% ' . $token );

        return rest_ensure_response( $this->entry_data( get_post( $entry->ID ), true ) );
    }

    /**
     * Entry by ID.
     *
     * @param int $id Entry ID.
     * @return WP_Post|WP_Error
     */
    private function entry( $id ) {
        $entry = get_post( $id );

        if ( ! $entry || DocsPress_Feedback::POST_TYPE !== $entry->post_type ) {
            return new WP_Error( 'docspress_feedback_missing', __( 'This feedback no longer exists. Reload the page.', '@@text_domain' ), array( 'status' => 404 ) );
        }

        return $entry;
    }

    /**
     * Record a change or a note as its own meta row, so two people writing at once both land.
     *
     * @param int   $id    Entry ID.
     * @param array $event Event fields.
     */
    private function add_event( $id, $event ) {
        add_post_meta(
            $id,
            DocsPress_Feedback::EVENT_META,
            wp_slash(
                array_merge(
                    $event,
                    array(
                        'user' => get_current_user_id(),
                        'time' => time(),
                    )
                )
            )
        );
    }

    /**
     * Entry fields for the inbox.
     *
     * @param WP_Post $entry   Entry.
     * @param bool    $details Whether to add the history.
     * @return array
     */
    public function entry_data( $entry, $details = false ) {
        $article  = $entry->post_parent && 'docs' === get_post_type( $entry->post_parent ) && current_user_can( 'read_post', $entry->post_parent ) ? get_post( $entry->post_parent ) : null;
        $assignee = (int) get_post_meta( $entry->ID, DocsPress_Feedback::ASSIGNEE_META, true );
        $user     = $assignee ? get_userdata( $assignee ) : false;

        $data = array(
            'id'       => $entry->ID,
            'comment'  => $entry->post_content,
            'vote'     => (string) get_post_meta( $entry->ID, DocsPress_Feedback::VOTE_META, true ),
            'status'   => (string) get_post_meta( $entry->ID, DocsPress_Feedback::STATUS_META, true ),
            'assignee' => $user ? array(
                'id'   => $user->ID,
                'name' => $user->display_name,
            ) : null,
            'name'     => (string) get_post_meta( $entry->ID, DocsPress_Feedback::NAME_META, true ),
            'email'    => (string) get_post_meta( $entry->ID, DocsPress_Feedback::EMAIL_META, true ),
            'date'     => str_replace( ' ', 'T', $entry->post_date_gmt ) . 'Z',
            'article'  => $article && 'trash' !== $article->post_status ? array(
                'id'        => $article->ID,
                'title'     => get_the_title( $article ),
                'link'      => get_permalink( $article ),
                'edit_link' => current_user_can( 'edit_post', $article->ID ) ? get_edit_post_link( $article->ID, 'raw' ) : '',
            ) : null,
        );

        if ( $details ) {
            $data['history'] = array();

            foreach ( get_post_meta( $entry->ID, DocsPress_Feedback::EVENT_META, false ) as $event ) {
                if ( ! is_array( $event ) || empty( $event['type'] ) ) {
                    continue;
                }

                $who   = ! empty( $event['user'] ) ? get_userdata( (int) $event['user'] ) : false;
                $value = isset( $event['value'] ) ? $event['value'] : '';

                if ( 'assignee' === $event['type'] ) {
                    $person = $value ? get_userdata( (int) $value ) : false;
                    $value  = $person ? $person->display_name : ( $value ? __( 'a deleted user', '@@text_domain' ) : '' );
                }

                $data['history'][] = array(
                    'type'  => $event['type'],
                    'value' => (string) $value,
                    'user'  => $who ? $who->display_name : __( 'Someone', '@@text_domain' ),
                    'date'  => gmdate( 'c', (int) $event['time'] ),
                );
            }
        }

        return $data;
    }

    /**
     * Number of entries per status, and in all.
     *
     * @return array
     */
    private function counts() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows   = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT m.meta_value AS status, COUNT(*) AS total FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
                WHERE p.post_type = %s AND p.post_status = 'private' GROUP BY m.meta_value",
                DocsPress_Feedback::STATUS_META,
                DocsPress_Feedback::POST_TYPE
            )
        );
        $counts = array_fill_keys( DocsPress_Feedback::STATUSES, 0 );

        foreach ( $rows as $row ) {
            if ( isset( $counts[ $row->status ] ) ) {
                $counts[ $row->status ] = (int) $row->total;
            }
        }

        $counts['all'] = array_sum( $counts );

        return $counts;
    }

    /**
     * Articles that have feedback, by title.
     *
     * @return array
     */
    private function articles() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $ids      = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_parent FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'private' AND post_parent > 0", DocsPress_Feedback::POST_TYPE ) );
        $articles = array();

        _prime_post_caches( array_map( 'intval', $ids ), false, false );

        foreach ( $ids as $id ) {
            $article = get_post( (int) $id );

            if ( $article && 'docs' === $article->post_type && current_user_can( 'read_post', $article->ID ) ) {
                $articles[] = array(
                    'id'    => $article->ID,
                    'title' => get_the_title( $article ),
                );
            }
        }

        usort(
            $articles,
            function ( $a, $b ) {
                return strcasecmp( $a['title'], $b['title'] );
            }
        );

        return $articles;
    }

    /**
     * People who can work on feedback, by user ID.
     *
     * @return array
     */
    private function team() {
        $team = array();

        foreach ( get_users(
            array(
                'capability' => DocsPress_Feedback::capability(),
                'orderby'    => 'display_name',
                'fields'     => array( 'ID', 'display_name' ),
            )
        ) as $user ) {
            $team[ (int) $user->ID ] = $user->display_name;
        }

        return $team;
    }
}

new DocsPress_REST_Feedback();
