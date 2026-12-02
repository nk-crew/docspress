<?php
/**
 * REST API of the docs manager.
 *
 * @package @@plugin_name
 */

/**
 * Manager REST routes: the products tree, a product's collections and items,
 * the shared article library, and the actions that change them.
 */
class DocsPress_REST_Manager {
    const ROUTE_NAMESPACE = 'docspress/v1';

    const LOCK_OPTION = 'docspress_manager_lock';

    /**
     * Every docs post and collection item that is not trashed, by ID.
     *
     * @var array|null
     */
    private $rows = null;

    /**
     * Child IDs by parent ID, in sidebar order.
     *
     * @var array
     */
    private $children = array();

    /**
     * Shared article IDs as keys.
     *
     * @var array
     */
    private $shared = array();

    /**
     * Where each shared article is shown: article ID => list of array( collection ID, item ID or 0 ).
     *
     * @var array
     */
    private $places = array();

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

        $request_arg = array(
            'type'    => 'string',
            'pattern' => '^[A-Za-z0-9-]{8,64}$',
        );

        $routes = array(
            '/manager/tree'                    => array( 'GET', 'get_tree', array() ),
            '/manager/products/(?P<id>[\d]+)'  => array( 'GET', 'get_product', array( 'id' => $id_arg ) ),
            '/manager/shared'                  => array( 'GET', 'get_shared', array() ),
            '/manager/docs'                    => array(
                'POST',
                'create_doc',
                array(
                    'kind'       => array(
                        'type'     => 'string',
                        'required' => true,
                        'enum'     => array( 'product', 'collection', 'article', 'shared' ),
                    ),
                    'title'      => array(
                        'type'     => 'string',
                        'required' => true,
                    ),
                    'parent'     => array(
                        'type'    => 'integer',
                        'default' => 0,
                    ),
                    'request_id' => $request_arg,
                ),
            ),
            '/manager/items'                   => array(
                'POST',
                'create_item',
                array(
                    'kind'       => array(
                        'type'     => 'string',
                        'required' => true,
                        'enum'     => array( 'link', 'shared' ),
                    ),
                    'collection' => $id_arg,
                    'title'      => array(
                        'type'    => 'string',
                        'default' => '',
                    ),
                    'url'        => array(
                        'type'    => 'string',
                        'default' => '',
                    ),
                    'article'    => array(
                        'type'    => 'integer',
                        'default' => 0,
                    ),
                    'request_id' => $request_arg,
                ),
            ),
            '/manager/items/(?P<id>[\d]+)'     => array(
                'POST',
                'update_item',
                array(
                    'id'    => $id_arg,
                    'title' => array(
                        'type'    => 'string',
                        'default' => '',
                    ),
                    'url'   => array(
                        'type'    => 'string',
                        'default' => '',
                    ),
                ),
            ),
            '/manager/move'                    => array(
                'POST',
                'move',
                array(
                    'id'       => $id_arg,
                    'parent'   => array(
                        'type'     => 'integer',
                        'required' => true,
                        'minimum'  => 0,
                    ),
                    'from'     => array( 'type' => 'integer' ),
                    'before'   => array( 'type' => 'integer' ),
                    'after'    => array( 'type' => 'integer' ),
                    'position' => array(
                        'type'    => 'string',
                        'enum'    => array( 'start', 'end' ),
                        'default' => 'end',
                    ),
                ),
            ),
            '/manager/share'                   => array( 'POST', 'make_shared', array( 'id' => $id_arg ) ),
            '/manager/trash'                   => array(
                'POST',
                'trash',
                array(
                    'ids' => array(
                        'type'     => 'array',
                        'required' => true,
                        'items'    => array( 'type' => 'integer' ),
                        'minItems' => 1,
                    ),
                ),
            ),
            '/manager/restore'                 => array(
                'POST',
                'restore',
                array(
                    'ids' => array(
                        'type'     => 'array',
                        'required' => true,
                        'items'    => array( 'type' => 'integer' ),
                        'minItems' => 1,
                    ),
                ),
            ),
            '/manager/duplicate'               => array(
                'POST',
                'duplicate',
                array(
                    'id'         => $id_arg,
                    'request_id' => $request_arg,
                ),
            ),
        );

        foreach ( $routes as $route => $route_data ) {
            register_rest_route(
                self::ROUTE_NAMESPACE,
                $route,
                array(
                    'methods'             => $route_data[0],
                    'callback'            => 'GET' === $route_data[0] ? array( $this, $route_data[1] ) : $this->one_at_a_time( array( $this, $route_data[1] ) ),
                    'permission_callback' => array( $this, 'can_manage' ),
                    'args'                => $route_data[2],
                )
            );
        }
    }

    /**
     * Only users who can edit docs open the manager.
     *
     * @return bool
     */
    public function can_manage() {
        return current_user_can( get_post_type_object( 'docs' )->cap->edit_posts );
    }

    /**
     * Run a write while no other manager write runs, so a change that reads the order and writes
     * it back never works from an order someone else is rewriting.
     *
     * @param callable $callback Route callback.
     * @return Closure
     */
    private function one_at_a_time( $callback ) {
        return function ( $request ) use ( $callback ) {
            global $wpdb;

            $token = $this->lock();

            if ( ! $token ) {
                return $this->error( 'docspress_conflict', __( 'Someone else is changing these docs right now. Try again in a moment.', '@@text_domain' ), 409 );
            }

            // Every post the write saves renews the lock, so a long duplicate or trash is never taken for dead.
            $renew = function () use ( $wpdb, $token ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s", time() . ' ' . $token, self::LOCK_OPTION, '% ' . $token ) );
            };
            add_action( 'clean_post_cache', $renew );

            try {
                return call_user_func( $callback, $request );
            } finally {
                remove_action( 'clean_post_cache', $renew );
                $this->unlock( '% ' . $token );
            }
        };
    }

    /**
     * Take the manager write lock, waiting up to 3 seconds for another write to finish.
     *
     * The lock is an options row, as WP_Upgrader::create_lock() does, because named locks
     * (GET_LOCK) are MySQL-only and re-enter within one connection. Its value is the time it was
     * last renewed and the holder's token.
     *
     * @return string|false Holder token, or false when another write still holds the lock.
     */
    private function lock() {
        global $wpdb;

        $token    = wp_generate_password( 12, false );
        $deadline = microtime( true ) + 3;

        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", self::LOCK_OPTION, time() . ' ' . $token ) ) ) {
                return $token;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION ) );

            // A lock not renewed for longer than PHP's default time limit belongs to a request that died holding it.
            if ( $held && (int) $held < time() - 30 ) {
                $this->unlock( $held );
                continue;
            }

            usleep( 50000 );
        } while ( microtime( true ) < $deadline );

        return false;
    }

    /**
     * Delete the manager write lock if its value matches.
     *
     * @param string $value LIKE pattern of the value to delete.
     */
    private function unlock( $value ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", self::LOCK_OPTION, $value ) );
    }

    /**
     * Load every docs post and collection item in three queries, whatever their number.
     */
    private function load() {
        global $wpdb;

        $this->rows     = array();
        $this->children = array();
        $this->places   = array();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_parent, post_type, post_status, post_title, post_author, menu_order, post_modified, post_modified_gmt
                FROM {$wpdb->posts}
                WHERE post_type IN ( %s, %s ) AND post_status NOT IN ( 'trash', 'auto-draft', 'inherit' )
                ORDER BY menu_order ASC, post_date DESC, ID ASC",
                'docs',
                DocsPress_Collection_Items::POST_TYPE
            )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $shared       = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = '1'", DocsPress_Collection_Items::SHARED_META ) );
        $this->shared = array_flip( array_map( 'intval', $shared ) );

        $item_ids = array();

        foreach ( $rows as $row ) {
            $row->ID          = (int) $row->ID;
            $row->post_parent = (int) $row->post_parent;
            $row->menu_order  = (int) $row->menu_order;
            $row->post_author = (int) $row->post_author;
            $row->visible     = $this->is_visible( $row );

            $this->rows[ $row->ID ]                = $row;
            $this->children[ $row->post_parent ][] = $row->ID;

            if ( DocsPress_Collection_Items::POST_TYPE === $row->post_type ) {
                $item_ids[] = $row->ID;
            }
        }

        if ( $item_ids ) {
            update_meta_cache( 'post', $item_ids );
        }

        foreach ( $this->rows as $row ) {
            if ( 'shared' === $this->item_kind( $row->ID ) ) {
                $article = (int) get_post_meta( $row->ID, DocsPress_Collection_Items::ARTICLE_META, true );

                $this->places[ $article ][] = array( $row->post_parent, $row->ID );
            } elseif ( isset( $this->shared[ $row->ID ] ) && $row->post_parent && 'docs' === $row->post_type ) {
                $this->places[ $row->ID ][] = array( $this->collection_of( $row->ID ), 0 );
            }
        }
    }

    /**
     * Whether the current user may see a row in the manager.
     *
     * @param object $row Post row.
     * @return bool
     */
    private function is_visible( $row ) {
        if ( 'publish' === $row->post_status || get_current_user_id() === $row->post_author ) {
            return true;
        }

        $cap = get_post_type_object( 'docs' )->cap;

        return 'private' === $row->post_status ? current_user_can( $cap->read_private_posts ) : current_user_can( $cap->edit_others_posts );
    }

    /**
     * Kind of a row: product, collection, article, shared (a shared article at the root) or item.
     *
     * @param int $id Post ID.
     * @return string Empty when the row is unknown.
     */
    private function kind( $id ) {
        if ( ! isset( $this->rows[ $id ] ) ) {
            return '';
        }

        $row = $this->rows[ $id ];

        if ( DocsPress_Collection_Items::POST_TYPE === $row->post_type ) {
            return 'item';
        }

        if ( ! $row->post_parent ) {
            return isset( $this->shared[ $id ] ) ? 'shared' : 'product';
        }

        $parent_kind = $this->kind( $row->post_parent );

        if ( 'product' === $parent_kind ) {
            return 'collection';
        }

        return in_array( $parent_kind, array( 'collection', 'article' ), true ) ? 'article' : '';
    }

    /**
     * Kind of a collection item: link or shared.
     *
     * @param int $id Item ID.
     * @return string
     */
    private function item_kind( $id ) {
        if ( ! isset( $this->rows[ $id ] ) || DocsPress_Collection_Items::POST_TYPE !== $this->rows[ $id ]->post_type ) {
            return '';
        }

        return 'shared' === get_post_meta( $id, DocsPress_Collection_Items::KIND_META, true ) ? 'shared' : 'link';
    }

    /**
     * Collection that holds an article or item.
     *
     * @param int $id Post ID.
     * @return int
     */
    private function collection_of( $id ) {
        while ( isset( $this->rows[ $id ] ) ) {
            if ( 'collection' === $this->kind( $id ) ) {
                return $id;
            }
            $id = $this->rows[ $id ]->post_parent;
        }

        return 0;
    }

    /**
     * Product that holds a post.
     *
     * @param int $id Post ID.
     * @return int
     */
    private function product_of( $id ) {
        while ( isset( $this->rows[ $id ] ) && $this->rows[ $id ]->post_parent ) {
            $id = $this->rows[ $id ]->post_parent;
        }

        return 'product' === $this->kind( $id ) ? $id : 0;
    }

    /**
     * Children of a parent in sidebar order.
     *
     * @param int  $parent_id    Parent ID.
     * @param bool $visible_only Skip rows the current user cannot see.
     * @return int[]
     */
    private function children_of( $parent_id, $visible_only = true ) {
        $ids = isset( $this->children[ $parent_id ] ) ? $this->children[ $parent_id ] : array();

        if ( ! $parent_id ) {
            $ids = array_values( array_filter( $ids, array( $this, 'is_product_row' ) ) );
        }

        if ( $visible_only ) {
            $ids = array_values(
                array_filter(
                    $ids,
                    function ( $id ) {
                        return $this->rows[ $id ]->visible;
                    }
                )
            );
        }

        return $ids;
    }

    /**
     * Whether a root row is a product.
     *
     * @param int $id Post ID.
     * @return bool
     */
    public function is_product_row( $id ) {
        return 'product' === $this->kind( $id );
    }

    /**
     * Menu order that puts a new child after the last one.
     *
     * @param int $parent_id Parent ID.
     * @return int
     */
    private function next_order( $parent_id ) {
        $last = 0;
        foreach ( $this->children_of( $parent_id, false ) as $id ) {
            $last = max( $last, $this->rows[ $id ]->menu_order + 1 );
        }

        return $last;
    }

    /**
     * Every descendant of a post, deepest first.
     *
     * @param int $id Post ID.
     * @return int[]
     */
    private function descendants( $id ) {
        $result = array();

        foreach ( $this->children_of( $id, false ) as $child ) {
            $result   = array_merge( $result, $this->descendants( $child ) );
            $result[] = $child;
        }

        return $result;
    }

    /**
     * Flattened rows of a collection: its items, and 2.x articles nested deeper with their depth.
     *
     * @param int $parent_id Parent ID.
     * @param int $depth     Depth below the collection.
     * @return array List of array( ID, depth ).
     */
    private function flatten( $parent_id, $depth = 0 ) {
        $result = array();

        foreach ( $this->children_of( $parent_id ) as $id ) {
            if ( 'shared' === $this->item_kind( $id ) && ! $this->placed_article( $id ) ) {
                continue;
            }

            $result[] = array( $id, $depth );

            if ( 'docs' === $this->rows[ $id ]->post_type ) {
                $result = array_merge( $result, $this->flatten( $id, $depth + 1 ) );
            }
        }

        return $result;
    }

    /**
     * Visible shared article a placement shows.
     *
     * @param int $item_id Placement ID.
     * @return int Article ID, or 0 when it is gone or hidden.
     */
    private function placed_article( $item_id ) {
        $article = (int) get_post_meta( $item_id, DocsPress_Collection_Items::ARTICLE_META, true );

        return isset( $this->rows[ $article ], $this->shared[ $article ] ) && $this->rows[ $article ]->visible ? $article : 0;
    }

    /**
     * Shared article a row shows: the article itself, or the one a placement points to.
     *
     * @param int $id Post ID.
     * @return int 0 when the row is not a shared article.
     */
    private function shown_article( $id ) {
        if ( 'shared' === $this->item_kind( $id ) ) {
            return (int) get_post_meta( $id, DocsPress_Collection_Items::ARTICLE_META, true );
        }

        return isset( $this->shared[ $id ] ) && 'docs' === $this->rows[ $id ]->post_type ? $id : 0;
    }

    /**
     * Whether a collection already shows a shared article anywhere in it, as an article or a placement.
     *
     * @param int $collection Collection ID.
     * @param int $article    Shared article ID.
     * @return bool
     */
    private function shows_article( $collection, $article ) {
        if ( ! $collection || ! $article ) {
            return false;
        }

        foreach ( $this->descendants( $collection ) as $child ) {
            if ( $this->shown_article( $child ) === $article ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Capabilities the current user has on a post.
     *
     * @param int $id Post ID.
     * @return array
     */
    private function caps( $id ) {
        return array(
            'edit'   => current_user_can( 'edit_post', $id ),
            'delete' => current_user_can( 'delete_post', $id ),
        );
    }

    /**
     * Basic data of a docs post.
     *
     * @param int $id Post ID.
     * @return array
     */
    private function doc_data( $id ) {
        $row = $this->rows[ $id ];

        return array(
            'id'        => $id,
            'title'     => $row->post_title,
            'status'    => $row->post_status,
            'modified'  => $this->date( $row ),
            'link'      => get_permalink( $id ),
            'edit_link' => get_edit_post_link( $id, 'raw' ),
            'caps'      => $this->caps( $id ),
        );
    }

    /**
     * Last change as an ISO date in UTC. Drafts that were never saved again have no GMT date.
     *
     * @param object $row Post row.
     * @return string
     */
    private function date( $row ) {
        $gmt = '0000-00-00 00:00:00' === $row->post_modified_gmt ? get_gmt_from_date( $row->post_modified ) : $row->post_modified_gmt;

        return str_replace( ' ', 'T', $gmt ) . 'Z';
    }

    /**
     * Products a shared article is shown in, other than one product.
     *
     * @param int $article    Article ID.
     * @param int $product_id Product to leave out.
     * @return array
     */
    private function places_of( $article, $product_id = 0 ) {
        $result = array();

        foreach ( isset( $this->places[ $article ] ) ? $this->places[ $article ] : array() as $place ) {
            list( $collection, $item ) = $place;

            $product = $this->product_of( $collection );

            if (
                ! $product ||
                $product === $product_id ||
                ! $this->rows[ $collection ]->visible ||
                ! $this->rows[ $product ]->visible ||
                ( $item && ! $this->rows[ $item ]->visible )
            ) {
                continue;
            }

            $result[] = array(
                'product'    => array(
                    'id'    => $product,
                    'title' => $this->rows[ $product ]->post_title,
                ),
                'collection' => array(
                    'id'    => $collection,
                    'title' => $this->rows[ $collection ]->post_title,
                ),
                'item'       => $item ? $item : $article,
            );
        }

        return $result;
    }

    /**
     * Data of one collection row.
     *
     * @param int $id         Post ID.
     * @param int $depth      Depth below the collection.
     * @param int $product_id Product being listed.
     * @return array
     */
    private function item_data( $id, $depth, $product_id ) {
        $row = $this->rows[ $id ];

        if ( 'docs' === $row->post_type ) {
            $data = $this->doc_data( $id );

            return array_merge(
                $data,
                array(
                    'type'    => 'article',
                    'article' => $id,
                    'depth'   => $depth,
                    'parent'  => $row->post_parent,
                    'shared'  => isset( $this->shared[ $id ] ),
                    'also_in' => isset( $this->shared[ $id ] ) ? $this->places_of( $id, $product_id ) : array(),
                )
            );
        }

        $base = array(
            'id'     => $id,
            'depth'  => $depth,
            'parent' => $row->post_parent,
            'caps'   => $this->caps( $id ),
        );

        if ( 'link' === $this->item_kind( $id ) ) {
            return array_merge(
                $base,
                array(
                    'type'  => 'link',
                    'title' => $row->post_title,
                    'url'   => get_post_meta( $id, DocsPress_Collection_Items::URL_META, true ),
                )
            );
        }

        $article = $this->placed_article( $id );
        $data    = $this->doc_data( $article );

        return array_merge(
            $data,
            $base,
            array(
                'type'          => 'shared',
                'article'       => $article,
                'title'         => '' !== $row->post_title ? $row->post_title : $data['title'],
                'title_in_here' => $row->post_title,
                'article_title' => $data['title'],
                'shared'        => true,
                'also_in'       => $this->places_of( $article, $product_id ),
                'article_caps'  => $data['caps'],
            )
        );
    }

    /**
     * GET the products, their groups and collections.
     *
     * @return WP_REST_Response
     */
    public function get_tree() {
        $this->load();

        $product_ids = $this->children_of( 0 );

        _prime_post_caches( $product_ids, false, false );
        update_object_term_cache( $product_ids, 'docs' );

        $products = array();

        foreach ( $product_ids as $product_id ) {
            $terms       = get_the_terms( $product_id, 'docs_category' );
            $collections = array();
            $count       = 0;

            foreach ( $this->children_of( $product_id ) as $collection_id ) {
                if ( 'collection' !== $this->kind( $collection_id ) ) {
                    continue;
                }

                $items  = count( $this->flatten( $collection_id ) );
                $count += $items;

                $collections[] = array(
                    'id'     => $collection_id,
                    'title'  => $this->rows[ $collection_id ]->post_title,
                    'status' => $this->rows[ $collection_id ]->post_status,
                    'count'  => $items,
                );
            }

            $products[] = array_merge(
                $this->doc_data( $product_id ),
                array(
                    'group'       => $terms && ! is_wp_error( $terms ) ? $terms[0]->term_id : 0,
                    'count'       => $count,
                    'collections' => $collections,
                )
            );
        }

        $groups = array();
        $terms  = get_terms(
            array(
                'taxonomy'   => 'docs_category',
                'hide_empty' => false,
            )
        );

        foreach ( is_wp_error( $terms ) ? array() : $terms as $term ) {
            $groups[] = array(
                'id'   => $term->term_id,
                'name' => $term->name,
            );
        }

        $shared_count = 0;
        foreach ( array_keys( $this->shared ) as $article ) {
            if ( isset( $this->rows[ $article ] ) && $this->rows[ $article ]->visible && 'docs' === $this->rows[ $article ]->post_type ) {
                ++$shared_count;
            }
        }

        $type = get_post_type_object( 'docs' );

        return rest_ensure_response(
            array(
                'products' => $products,
                'groups'   => $groups,
                'shared'   => $shared_count,
                'caps'     => array(
                    'publish' => current_user_can( $type->cap->publish_posts ),
                ),
            )
        );
    }

    /**
     * GET one product with its collections and their rows.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function get_product( $request ) {
        $this->load();

        $product_id = (int) $request['id'];

        if ( 'product' !== $this->kind( $product_id ) || ! $this->rows[ $product_id ]->visible ) {
            return $this->error( 'docspress_not_found', __( 'This product no longer exists.', '@@text_domain' ), 404 );
        }

        $collection_ids = array_values(
            array_filter(
                $this->children_of( $product_id ),
                function ( $id ) {
                    return 'collection' === $this->kind( $id );
                }
            )
        );

        $rows = array();
        foreach ( $collection_ids as $collection_id ) {
            $rows[ $collection_id ] = $this->flatten( $collection_id );
        }

        $prime = array_merge( array( $product_id ), $collection_ids );
        foreach ( $rows as $list ) {
            foreach ( $list as $entry ) {
                $prime[] = $entry[0];
                if ( 'shared' === $this->item_kind( $entry[0] ) ) {
                    $prime[] = $this->placed_article( $entry[0] );
                }
            }
        }
        _prime_post_caches( array_unique( $prime ), false, false );

        $collections = array();
        foreach ( $collection_ids as $collection_id ) {
            $items = array();
            foreach ( $rows[ $collection_id ] as $entry ) {
                $items[] = $this->item_data( $entry[0], $entry[1], $product_id );
            }

            $collections[] = array_merge( $this->doc_data( $collection_id ), array( 'items' => $items ) );
        }

        return rest_ensure_response(
            array(
                'product'     => $this->doc_data( $product_id ),
                'collections' => $collections,
            )
        );
    }

    /**
     * GET the shared article library with where each article is shown.
     *
     * @return WP_REST_Response
     */
    public function get_shared() {
        $this->load();

        $ids = array();
        foreach ( array_keys( $this->shared ) as $id ) {
            if ( isset( $this->rows[ $id ] ) && 'docs' === $this->rows[ $id ]->post_type && $this->rows[ $id ]->visible ) {
                $ids[] = $id;
            }
        }

        _prime_post_caches( $ids, false, false );

        $result = array();
        foreach ( $ids as $id ) {
            $result[] = array_merge( $this->doc_data( $id ), array( 'places' => $this->places_of( $id ) ) );
        }

        usort(
            $result,
            function ( $a, $b ) {
                return strcasecmp( $a['title'], $b['title'] );
            }
        );

        return rest_ensure_response( $result );
    }

    /**
     * POST a new product, collection, article or shared article.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function create_doc( $request ) {
        $kind   = $request['kind'];
        $title  = sanitize_text_field( $request['title'] );
        $parent = (int) $request['parent'];

        if ( '' === $title ) {
            return $this->error( 'docspress_empty_title', __( 'Enter a title.', '@@text_domain' ) );
        }

        $existing = $this->find_request( $request['request_id'] );
        if ( $existing ) {
            return rest_ensure_response( $this->created( $existing, false ) );
        }

        $this->load();

        $parent_kinds = array(
            'product'    => array( '' ),
            'shared'     => array( '' ),
            'collection' => array( 'product' ),
            'article'    => array( 'collection', 'article' ),
        );

        $parent_kind = $parent ? $this->kind( $parent ) : '';

        if ( ! in_array( $parent_kind, $parent_kinds[ $kind ], true ) || ( $parent && ! $this->rows[ $parent ]->visible ) ) {
            return $this->error( 'docspress_invalid_parent', __( 'This place no longer exists. Reload the page and try again.', '@@text_domain' ) );
        }

        $status = in_array( $kind, array( 'product', 'collection' ), true ) ? $this->allowed_status( 'publish' ) : 'draft';

        $post_id = wp_insert_post(
            array(
                'post_title'  => $title,
                'post_type'   => 'docs',
                'post_status' => $status,
                'post_parent' => $parent,
                'post_author' => get_current_user_id(),
                'menu_order'  => $this->next_order( $parent ),
                'meta_input'  => array_filter(
                    array(
                        DocsPress_Collection_Items::REQUEST_META => (string) $request['request_id'],
                        DocsPress_Collection_Items::SHARED_META  => 'shared' === $kind ? '1' : '',
                    )
                ),
            ),
            true
        );

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        return rest_ensure_response( $this->created( $post_id, true ) );
    }

    /**
     * POST a link or a shared article into a collection.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function create_item( $request ) {
        $collection = (int) $request['collection'];
        $kind       = $request['kind'];

        $existing = $this->find_request( $request['request_id'] );
        if ( $existing ) {
            return rest_ensure_response( $this->created( $existing, false ) );
        }

        $this->load();

        if ( 'collection' !== $this->kind( $collection ) || ! $this->rows[ $collection ]->visible ) {
            return $this->error( 'docspress_invalid_parent', __( 'This collection no longer exists. Reload the page and try again.', '@@text_domain' ) );
        }

        if ( ! current_user_can( 'edit_post', $collection ) ) {
            return $this->forbidden();
        }

        $meta = array(
            DocsPress_Collection_Items::KIND_META    => $kind,
            DocsPress_Collection_Items::REQUEST_META => (string) $request['request_id'],
        );

        if ( 'link' === $kind ) {
            $fields = $this->link_fields( $request );
            if ( is_wp_error( $fields ) ) {
                return $fields;
            }

            $title                                        = $fields['title'];
            $meta[ DocsPress_Collection_Items::URL_META ] = $fields['url'];
        } else {
            $article = (int) $request['article'];

            if ( ! isset( $this->rows[ $article ], $this->shared[ $article ] ) || 'docs' !== $this->rows[ $article ]->post_type || ! $this->rows[ $article ]->visible ) {
                return $this->error( 'docspress_not_shared', __( 'This shared article no longer exists.', '@@text_domain' ) );
            }

            foreach ( $this->children_of( $collection, false ) as $child ) {
                if ( 'shared' === $this->item_kind( $child ) && $this->shown_article( $child ) === $article ) {
                    return rest_ensure_response( $this->created( $child, false ) );
                }
            }

            if ( $this->shows_article( $collection, $article ) ) {
                return $this->error( 'docspress_already_here', __( 'This article is already in this collection.', '@@text_domain' ), 409 );
            }

            $title = sanitize_text_field( $request['title'] );

            $meta[ DocsPress_Collection_Items::ARTICLE_META ] = $article;
        }

        $post_id = wp_insert_post(
            array(
                'post_title'  => $title,
                'post_type'   => DocsPress_Collection_Items::POST_TYPE,
                'post_status' => 'publish',
                'post_parent' => $collection,
                'post_author' => get_current_user_id(),
                'menu_order'  => $this->next_order( $collection ),
                'meta_input'  => array_filter( $meta ),
            ),
            true
        );

        if ( is_wp_error( $post_id ) ) {
            return $post_id;
        }

        return rest_ensure_response( $this->created( $post_id, true ) );
    }

    /**
     * POST changes to a link, or to the title a shared article has in one collection.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function update_item( $request ) {
        $id   = (int) $request['id'];
        $post = get_post( $id );

        if ( ! $post || DocsPress_Collection_Items::POST_TYPE !== $post->post_type || 'trash' === $post->post_status ) {
            return $this->error( 'docspress_not_found', __( 'This item no longer exists.', '@@text_domain' ), 404 );
        }

        if ( ! current_user_can( 'edit_post', $id ) ) {
            return $this->forbidden();
        }

        $update = array( 'ID' => $id );

        if ( 'shared' === get_post_meta( $id, DocsPress_Collection_Items::KIND_META, true ) ) {
            $update['post_title'] = sanitize_text_field( $request['title'] );
        } else {
            $fields = $this->link_fields( $request );
            if ( is_wp_error( $fields ) ) {
                return $fields;
            }

            $update['post_title'] = $fields['title'];
            update_post_meta( $id, DocsPress_Collection_Items::URL_META, $fields['url'] );
        }

        $result = wp_update_post( $update, true );

        return is_wp_error( $result ) ? $result : rest_ensure_response( array( 'id' => $id ) );
    }

    /**
     * POST a move: a new parent and a place among its children.
     *
     * The place is relative to a neighbor, so two people moving different items at the same
     * time both keep their change. `from` is where the client saw the item; when someone else
     * has moved it elsewhere since, the move is refused instead of undoing their change.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function move( $request ) {
        $id     = (int) $request['id'];
        $parent = (int) $request['parent'];

        $this->load();

        $kind = $this->kind( $id );

        if ( ! $kind || ! $this->rows[ $id ]->visible ) {
            return $this->error( 'docspress_not_found', __( 'This item no longer exists. Reload the page.', '@@text_domain' ), 404 );
        }

        if ( ! current_user_can( 'edit_post', $id ) ) {
            return $this->forbidden();
        }

        $current = $this->rows[ $id ]->post_parent;

        if ( isset( $request['from'] ) && (int) $request['from'] !== $current && $parent !== $current ) {
            return $this->error( 'docspress_conflict', __( 'Someone else has moved this item. The list now shows where it is.', '@@text_domain' ), 409 );
        }

        $parent_kinds = array(
            'product'    => array( '' ),
            'collection' => array( 'product' ),
            'article'    => array( 'collection', 'article' ),
            'item'       => array( 'collection' ),
        );

        $parent_kind = $parent ? $this->kind( $parent ) : '';

        if (
            ! isset( $parent_kinds[ $kind ] ) ||
            ! in_array( $parent_kind, $parent_kinds[ $kind ], true ) ||
            $parent === $id ||
            in_array( $parent, $this->descendants( $id ), true )
        ) {
            return $this->error( 'docspress_invalid_parent', __( 'This item cannot go there.', '@@text_domain' ) );
        }

        if ( $parent && $parent !== $current && ! current_user_can( 'edit_post', $parent ) ) {
            return $this->forbidden();
        }

        $target = $this->collection_of( $parent );
        if ( $target && $target !== $this->collection_of( $id ) ) {
            foreach ( array_merge( array( $id ), $this->descendants( $id ) ) as $moving ) {
                if ( $this->shows_article( $target, $this->shown_article( $moving ) ) ) {
                    return $this->error( 'docspress_already_here', __( 'This shared article is already in that collection.', '@@text_domain' ), 409 );
                }
            }
        }

        $old_order = $this->children_of( $current, false );
        $old_index = array_search( $id, $old_order, true );
        $undo      = array(
            'id'     => $id,
            'parent' => $current,
            'from'   => $parent,
        );

        if ( $old_index ) {
            $undo['after'] = $old_order[ $old_index - 1 ];
        } else {
            $undo['position'] = 'start';
        }

        $order = array_values( array_diff( $this->children_of( $parent, false ), array( $id ) ) );
        $index = count( $order );

        if ( isset( $request['before'] ) && false !== array_search( (int) $request['before'], $order, true ) ) {
            $index = array_search( (int) $request['before'], $order, true );
        } elseif ( isset( $request['after'] ) && false !== array_search( (int) $request['after'], $order, true ) ) {
            $index = array_search( (int) $request['after'], $order, true ) + 1;
        } elseif ( 'start' === $request['position'] && ! isset( $request['before'] ) && ! isset( $request['after'] ) ) {
            $index = 0;
        }

        array_splice( $order, $index, 0, array( $id ) );

        $result = $this->write_order( $parent, $order, $id );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return rest_ensure_response(
            array(
                'id'     => $id,
                'parent' => $parent,
                'undo'   => $undo,
            )
        );
    }

    /**
     * Store a parent's children order, touching only the rows whose place changed.
     *
     * @param int   $parent_id Parent ID.
     * @param int[] $order     Child IDs in order.
     * @param int   $moved     ID of the moved post.
     * @return true|WP_Error
     */
    private function write_order( $parent_id, $order, $moved ) {
        global $wpdb;

        foreach ( $order as $menu_order => $id ) {
            $row = $this->rows[ $id ];

            if ( $id === $moved ) {
                if ( $row->post_parent !== $parent_id || $row->menu_order !== $menu_order ) {
                    $result = wp_update_post(
                        array(
                            'ID'          => $id,
                            'post_parent' => $parent_id,
                            'menu_order'  => $menu_order,
                        ),
                        true
                    );

                    if ( is_wp_error( $result ) ) {
                        return $result;
                    }
                }
            } elseif ( $row->menu_order !== $menu_order ) {
                // Only the order changes, so the post is not saved again with every hook.
                $wpdb->update( $wpdb->posts, array( 'menu_order' => $menu_order ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                clean_post_cache( $id );
            }
        }

        return true;
    }

    /**
     * POST: turn an article into a shared article. It stays where it is.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function make_shared( $request ) {
        $id = (int) $request['id'];

        $this->load();

        if ( 'article' !== $this->kind( $id ) || ! $this->rows[ $id ]->visible ) {
            return $this->error( 'docspress_not_article', __( 'Only an article can become a shared article.', '@@text_domain' ) );
        }

        if ( ! current_user_can( 'edit_post', $id ) ) {
            return $this->forbidden();
        }

        update_post_meta( $id, DocsPress_Collection_Items::SHARED_META, '1' );

        return rest_ensure_response( array( 'id' => $id ) );
    }

    /**
     * POST: move posts to the trash with everything inside them.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function trash( $request ) {
        $this->load();

        $targets = array();

        foreach ( array_map( 'intval', $request['ids'] ) as $id ) {
            if ( ! $this->kind( $id ) || ! $this->rows[ $id ]->visible ) {
                continue;
            }

            $targets   = array_merge( $targets, $this->descendants( $id ) );
            $targets[] = $id;
        }

        $targets = array_values( array_unique( $targets ) );

        foreach ( $targets as $id ) {
            if ( ! current_user_can( 'delete_post', $id ) ) {
                return $this->forbidden();
            }
        }

        $trashed = array();
        foreach ( $targets as $id ) {
            if ( wp_trash_post( $id ) ) {
                $trashed[] = $id;
            }
        }

        return rest_ensure_response(
            array(
                'ids'       => $trashed,
                'permanent' => ! EMPTY_TRASH_DAYS,
            )
        );
    }

    /**
     * POST: bring trashed posts back with the status they had.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function restore( $request ) {
        $ids = array_map( 'intval', $request['ids'] );

        $can_publish = current_user_can( get_post_type_object( 'docs' )->cap->publish_posts );

        foreach ( $ids as $id ) {
            $post     = get_post( $id );
            $previous = get_post_meta( $id, '_wp_trash_meta_status', true );

            if (
                ! $post ||
                ! in_array( $post->post_type, array( 'docs', DocsPress_Collection_Items::POST_TYPE ), true ) ||
                ! current_user_can( 'delete_post', $id ) ||
                // Only someone who could publish it may bring back a published, private or scheduled doc.
                ( 'docs' === $post->post_type && ! $can_publish && in_array( $previous, array( 'publish', 'private', 'future' ), true ) )
            ) {
                return $this->forbidden();
            }
        }

        add_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10, 3 );

        $restored = array();
        foreach ( $ids as $id ) {
            if ( 'trash' === get_post_status( $id ) && wp_untrash_post( $id ) ) {
                $restored[] = $id;
            }
        }

        remove_filter( 'wp_untrash_post_status', 'wp_untrash_post_set_previous_status', 10 );

        return rest_ensure_response( array( 'ids' => $restored ) );
    }

    /**
     * POST: copy a product, collection or article with everything inside it, right after the original.
     *
     * @param WP_REST_Request $request Request.
     * @return WP_REST_Response|WP_Error
     */
    public function duplicate( $request ) {
        $id = (int) $request['id'];

        $existing = $this->find_request( $request['request_id'] );
        if ( $existing ) {
            return rest_ensure_response( $this->created( $existing, false ) );
        }

        $this->load();

        if ( ! in_array( $this->kind( $id ), array( 'product', 'collection', 'article' ), true ) || ! $this->rows[ $id ]->visible ) {
            return $this->error( 'docspress_not_found', __( 'This item no longer exists.', '@@text_domain' ), 404 );
        }

        if ( ! current_user_can( 'edit_post', $id ) ) {
            return $this->forbidden();
        }

        foreach ( $this->descendants( $id ) as $child ) {
            if ( ! current_user_can( 'read_post', $child ) ) {
                return $this->forbidden();
            }
        }

        $source = get_post( $id );
        // translators: %s - title of the copied item.
        $title = sprintf( __( '%s Copy', '@@text_domain' ), $source->post_title );
        $copy  = $this->copy_post( $source, $source->post_parent, $title, (string) $request['request_id'] );

        if ( is_wp_error( $copy ) ) {
            return $copy;
        }

        $this->load();

        $order = array_values( array_diff( $this->children_of( $source->post_parent, false ), array( $copy ) ) );
        array_splice( $order, array_search( $id, $order, true ) + 1, 0, array( $copy ) );
        $this->write_order( $source->post_parent, $order, $copy );

        return rest_ensure_response( $this->created( $copy, true ) );
    }

    /**
     * Copy a post and its children.
     *
     * @param WP_Post $source     Post to copy.
     * @param int     $parent_id  Parent of the copy.
     * @param string  $title      Title of the copy.
     * @param string  $request_id Request ID stored on the top copy.
     * @return int|WP_Error Copy ID.
     */
    private function copy_post( $source, $parent_id, $title, $request_id = '' ) {
        $copy = wp_insert_post(
            wp_slash(
                array(
                    'post_title'            => $title,
                    'post_type'             => $source->post_type,
                    'post_status'           => 'docs' === $source->post_type ? $this->allowed_status( $source->post_status ) : $source->post_status,
                    'post_content'          => $source->post_content,
                    'post_content_filtered' => $source->post_content_filtered,
                    'post_excerpt'          => $source->post_excerpt,
                    'post_password'         => $source->post_password,
                    'post_author'           => get_current_user_id(),
                    'post_parent'           => $parent_id,
                    'menu_order'            => $source->menu_order,
                    'comment_status'        => $source->comment_status,
                    'ping_status'           => $source->ping_status,
                )
            ),
            true
        );

        if ( is_wp_error( $copy ) ) {
            return $copy;
        }

        $skip = array( 'positive', 'negative', '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_trash_meta_status', '_wp_trash_meta_time', '_wp_desired_post_slug', DocsPress_Collection_Items::REQUEST_META );

        foreach ( get_post_custom( $source->ID ) as $key => $values ) {
            if ( in_array( $key, $skip, true ) ) {
                continue;
            }

            foreach ( $values as $value ) {
                add_post_meta( $copy, $key, wp_slash( maybe_unserialize( $value ) ) );
            }
        }

        if ( $request_id ) {
            add_post_meta( $copy, DocsPress_Collection_Items::REQUEST_META, $request_id );
        }

        foreach ( $this->children_of( $source->ID, false ) as $child ) {
            $child_post = get_post( $child );
            $result     = $this->copy_post( $child_post, $copy, $child_post->post_title );

            if ( is_wp_error( $result ) ) {
                return $result;
            }
        }

        return $copy;
    }

    /**
     * Fields of a link after validation.
     *
     * @param WP_REST_Request $request Request.
     * @return array|WP_Error
     */
    private function link_fields( $request ) {
        $title = sanitize_text_field( $request['title'] );
        $url   = DocsPress_Collection_Items::sanitize_link_url( $request['url'] );

        if ( '' === $title ) {
            return $this->error( 'docspress_empty_title', __( 'Enter a label.', '@@text_domain' ) );
        }

        if ( ! $url ) {
            return $this->error( 'docspress_invalid_url', __( 'Enter a full address that starts with https://, or a path on this site that starts with /.', '@@text_domain' ) );
        }

        return array(
            'title' => $title,
            'url'   => $url,
        );
    }

    /**
     * Post created by an earlier request with the same ID, so a repeated request creates nothing.
     *
     * @param string|null $request_id Request ID sent by the client.
     * @return int
     */
    private function find_request( $request_id ) {
        if ( ! $request_id ) {
            return 0;
        }

        $ids = get_posts(
            array(
                'post_type'        => array( 'docs', DocsPress_Collection_Items::POST_TYPE ),
                'post_status'      => 'any',
                'fields'           => 'ids',
                'posts_per_page'   => 1,
                'no_found_rows'    => true,
                'suppress_filters' => true,
                'meta_key'         => DocsPress_Collection_Items::REQUEST_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'       => $request_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            )
        );

        return $ids ? (int) $ids[0] : 0;
    }

    /**
     * Response for a created post.
     *
     * @param int  $id      Post ID.
     * @param bool $created Whether this request created it.
     * @return array
     */
    private function created( $id, $created ) {
        return array(
            'id'        => $id,
            'created'   => $created,
            'edit_link' => get_edit_post_link( $id, 'raw' ),
        );
    }

    /**
     * Limit a doc status to the ones the current user may set.
     *
     * @param string $status Requested status.
     * @return string
     */
    private function allowed_status( $status ) {
        if ( ! in_array( $status, array( 'publish', 'private', 'pending', 'draft' ), true ) ) {
            return 'draft';
        }

        if ( in_array( $status, array( 'publish', 'private' ), true ) && ! current_user_can( get_post_type_object( 'docs' )->cap->publish_posts ) ) {
            return 'pending';
        }

        return $status;
    }

    /**
     * Error response.
     *
     * @param string $code    Code.
     * @param string $message Message for the user.
     * @param int    $status  HTTP status.
     * @return WP_Error
     */
    private function error( $code, $message, $status = 400 ) {
        return new WP_Error( $code, $message, array( 'status' => $status ) );
    }

    /**
     * Refusal for an action the user may not take.
     *
     * @return WP_Error
     */
    private function forbidden() {
        return $this->error( 'docspress_forbidden', __( 'You are not allowed to change this item.', '@@text_domain' ), rest_authorization_required_code() );
    }
}

new DocsPress_REST_Manager();
