<?php
/**
 * Plan and apply changes to the opted-in documentation hierarchy.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * A set of post and restore metadata changes made under the docs write lock.
 */
class DocsPress_Hierarchy_Operation {
    const PARENT       = DocsPress_Single_Documentation::PREVIOUS_PARENT;
    const SLUG         = DocsPress_Single_Documentation::PREVIOUS_SLUG;
    const DESIRED_SLUG = '_wp_desired_post_slug';

    /**
     * Sites applying a change.
     *
     * @var array<int, bool>
     */
    private static array $running = array();

    /**
     * Changes keyed by post ID.
     *
     * @var array<int, array>
     */
    private array $changes = array();

    /**
     * Whether each visited post needs a row rollback, in write order.
     *
     * @var array<int, bool>
     */
    private array $applied = array();

    /**
     * Restore metadata to clear after WordPress commits deactivation.
     *
     * @var array<int, array>
     */
    private array $pending_metadata = array();

    /**
     * Whether another hierarchy change is already applying its writes on this site.
     */
    public static function busy() {
        return isset( self::$running[ get_current_blog_id() ] );
    }

    /**
     * Plan a switch to the selection, or restore the nested hierarchy when it is zero.
     *
     * @param int          $selection Selected documentation.
     * @param int          $removed_parent Documentation being permanently deleted.
     * @param Closure|null $renew Renew the network's locks while reading the layout.
     * @return bool
     */
    public function layout( $selection, $removed_parent = 0, $renew = null ) {
        global $wpdb;

        $cursor = 0;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $posts = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT p.ID, p.post_parent, p.post_name, p.post_status, p.post_modified, p.post_modified_gmt FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key = %s AND (%d = 0 OR m.meta_value <> %s) AND p.post_type = 'docs' AND p.ID > %d ORDER BY p.ID LIMIT 100", self::PARENT, $selection, (string) $selection, $cursor ) );
            if ( $wpdb->last_error ) {
                return false;
            }

            foreach ( $posts as $post ) {
                if ( $renew && ! $renew() ) {
                    return false;
                }
                $cursor      = (int) $post->ID;
                $parent_id   = (int) get_post_meta( $cursor, self::PARENT, true );
                $parent_type = get_post_type( $parent_id );
                $this->restore( $post, $parent_id, $removed_parent === $parent_id || 'docs' !== $parent_type );
            }
            $count = count( $posts );
        } while ( 100 === $count );

        return ! $selection || $this->promote( $selection, $selection, $renew );
    }

    /**
     * Plan moving direct children to the root, retaining their documentation.
     *
     * @param int          $parent_id Physical parent.
     * @param int          $documentation Logical parent after the move.
     * @param Closure|null $renew Renew the network's locks while reading the layout.
     * @return bool
     */
    public function promote( $parent_id, $documentation, $renew = null ) {
        global $wpdb;

        $cursor = 0;
        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $posts = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_parent, post_name, post_status, post_modified, post_modified_gmt FROM {$wpdb->posts} WHERE post_type = 'docs' AND post_parent = %d AND ID > %d ORDER BY ID LIMIT 100", $parent_id, $cursor ) );
            if ( $wpdb->last_error ) {
                return false;
            }

            foreach ( $posts as $post ) {
                if ( $renew && ! $renew() ) {
                    return false;
                }
                $cursor = (int) $post->ID;
                $this->flatten( $post, $documentation );
            }
            $count = count( $posts );
        } while ( 100 === $count );

        return true;
    }

    /**
     * Plan a flat collection, with enough metadata to recover its original URL.
     *
     * @param object $post Collection structure.
     * @param int    $documentation Logical parent.
     */
    public function flatten( $post, $documentation ) {
        $change                             = $this->snapshot( $post );
        $change['parent']                   = 0;
        $change['metadata'][ self::PARENT ] = array( (string) $documentation );
        $change['unique_slug']              = true;
        $this->changes[ $post->ID ]         = $change;
    }

    /**
     * Plan restoring a nested post or releasing metadata for a deleted parent.
     *
     * @param object $post Collection structure.
     * @param int    $parent_id Original parent.
     * @param bool   $keep_position Whether to leave the post where it is.
     */
    public function restore( $post, $parent_id, $keep_position ) {
        $change = $this->snapshot( $post );
        $slug   = $change['metadata'][ self::SLUG ][0] ?? '';
        if ( ! $keep_position ) {
            $change['parent'] = $parent_id;
            if ( '' !== $slug ) {
                if ( 'trash' === $post->post_status ) {
                    $change['metadata'][ self::DESIRED_SLUG ] = array( $slug );
                } else {
                    $change['slug'] = $slug;
                }
            }
        }
        $change['metadata'][ self::SLUG ]   = array();
        $change['metadata'][ self::PARENT ] = array();
        $this->changes[ $post->ID ]         = $change;
    }

    /**
     * Capture every field this operation can change.
     *
     * @param object $post Collection structure.
     * @return array
     */
    private function snapshot( $post ) {
        $metadata = array();
        foreach ( array( self::PARENT, self::SLUG, self::DESIRED_SLUG ) as $key ) {
            $metadata[ $key ] = get_post_meta( $post->ID, $key, false );
        }

        return array(
            'id'            => (int) $post->ID,
            'original_post' => array(
                'post_parent'       => (int) $post->post_parent,
                'post_name'         => $post->post_name,
                'post_modified'     => $post->post_modified,
                'post_modified_gmt' => $post->post_modified_gmt,
            ),
            'parent'        => (int) $post->post_parent,
            'slug'          => $post->post_name,
            'status'        => $post->post_status,
            'unique_slug'   => false,
            'metadata'      => $metadata,
            'original_meta' => $metadata,
        );
    }

    /**
     * Check the final ancestry, including physical edges and recorded parents of root posts.
     *
     * @param int   $id Post to move.
     * @param int   $parent_id Proposed parent.
     * @param array $changes Proposed hierarchy, keyed by post ID.
     * @return bool
     */
    public static function valid_parent( $id, $parent_id, $changes = array() ) {
        $seen = array( $id => true );
        while ( $parent_id ) {
            if ( isset( $seen[ $parent_id ] ) ) {
                return false;
            }
            $seen[ $parent_id ] = true;
            if ( isset( $changes[ $parent_id ] ) ) {
                $change    = $changes[ $parent_id ];
                $parent_id = $change['parent'] ? $change['parent'] : (int) ( $change['metadata'][ self::PARENT ][0] ?? 0 );
            } else {
                $post = get_post( $parent_id );
                if ( ! $post || 'docs' !== $post->post_type ) {
                    return false;
                }
                $parent_id = $post->post_parent ? (int) $post->post_parent : (int) get_post_meta( $parent_id, self::PARENT, true );
            }
        }

        return true;
    }

    /**
     * Validate the complete hierarchy and apply its changes in order.
     *
     * @param bool $report_rollback_failure Whether this operation reports a failed rollback itself.
     * @param bool $defer_restore_metadata Keep restore records until deactivation is committed.
     * @param bool $compare_parent Guard a deferred promotion against concurrent editor writes.
     * @return bool
     * @throws Throwable If an update hook aborts the change.
     */
    public function apply( $report_rollback_failure = true, $defer_restore_metadata = false, $compare_parent = false ) {
        if ( self::busy() ) {
            return false;
        }
        foreach ( $this->changes as $id => $change ) {
            $parent_id = $change['parent'] ? $change['parent'] : (int) ( $change['metadata'][ self::PARENT ][0] ?? 0 );
            if ( ! self::valid_parent( $id, $parent_id, $this->changes ) ) {
                return false;
            }
        }

        self::$running[ get_current_blog_id() ] = true;
        $cache_suspended                        = wp_suspend_cache_addition();
        wp_suspend_cache_addition( true );
        try {
            foreach ( $this->changes as $id => $change ) {
                $this->applied[ $id ] = ! $compare_parent;
                if ( ! $this->write( $change, $defer_restore_metadata, $compare_parent ) ) {
                    $this->finish( false, $report_rollback_failure );
                    return false;
                }
            }
        } catch ( Throwable $error ) {
            $this->finish( false, $report_rollback_failure );
            throw $error;
        } finally {
            wp_suspend_cache_addition( $cache_suspended );
        }

        return true;
    }

    /**
     * Write one validated change and check that WordPress accepted it.
     *
     * @param array $change Planned change and original data.
     * @param bool  $defer_restore_metadata Keep restore records until deactivation is committed.
     * @param bool  $compare_parent Guard a deferred promotion against concurrent editor writes.
     * @return bool
     */
    private function write( $change, $defer_restore_metadata, $compare_parent ) {
        global $wpdb;

        $post = $change['original_post'];
        $id   = $change['id'];
        $slug = $change['slug'];
        $meta = $change['metadata'];
        if ( $change['unique_slug'] ) {
            $original = $meta[ self::DESIRED_SLUG ][0] ?? $slug;
            $slug     = '' === $slug ? '' : wp_unique_post_slug( $slug, $id, 'publish', 'docs', 0 );
            if ( $original !== $slug && ! $meta[ self::SLUG ] ) {
                $meta[ self::SLUG ] = array( $original );
            }
        }

        if ( $compare_parent ) {
            // A deferred promotion does not own the slug WordPress records during trash or untrash.
            unset( $meta[ self::DESIRED_SLUG ], $this->changes[ $id ]['original_meta'][ self::DESIRED_SLUG ] );
        }

        if ( $change['unique_slug'] && ! $this->write_meta( $id, $meta ) ) {
            return false;
        }

        if ( $change['parent'] !== $post['post_parent'] || $slug !== $post['post_name'] ) {
            if ( $compare_parent ) {
                // WordPress post updates match only the ID, so a preceding read cannot guard the write.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                $updated = $wpdb->update(
                    $wpdb->posts,
                    array(
                        'post_parent'       => $change['parent'],
                        'post_name'         => $slug,
                        'post_modified'     => current_time( 'mysql' ),
                        'post_modified_gmt' => current_time( 'mysql', true ),
                    ),
                    array(
                        'ID'          => $id,
                        'post_type'   => 'docs',
                        'post_status' => $change['status'],
                        'post_parent' => $post['post_parent'],
                        'post_name'   => $post['post_name'],
                    )
                );
                if ( 1 !== $updated ) {
                    return false;
                }
                $this->applied[ $id ] = true;
                clean_post_cache( $id );
                DocsPress_Collection_Items::forget_shared_roots();
                DocsPress_Help_Center::forget();
                return true;
            }

            $result = wp_update_post(
                array(
                    'ID'          => $id,
                    'post_parent' => $change['parent'],
                    'post_name'   => $slug,
                ),
                true
            );
            $saved  = get_post( $id );
            if ( ! $result || is_wp_error( $result ) || ! $saved || (int) $saved->post_parent !== $change['parent'] ) {
                return false;
            }
        }

        if ( $defer_restore_metadata ) {
            $this->pending_metadata[ $id ] = $meta;
            return true;
        }

        return $change['unique_slug'] || $this->write_meta( $id, $meta );
    }

    /**
     * Apply the planned metadata changes.
     *
     * @param int   $id Post ID.
     * @param array $metadata Meta values keyed by name.
     * @return bool
     */
    private function write_meta( $id, $metadata ) {
        foreach ( $metadata as $key => $values ) {
            if ( ! $this->set_meta( $id, $key, $values ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Replace metadata only when its value needs to change.
     *
     * @param int    $id Post ID.
     * @param string $key Meta key.
     * @param array  $values Expected values.
     * @return bool
     */
    private function set_meta( $id, $key, $values ) {
        $current = get_post_meta( $id, $key, false );
        if ( $values === $current ) {
            return true;
        }
        if ( 1 === count( $values ) && count( $current ) <= 1 ) {
            update_post_meta( $id, $key, $values[0] );
        } else {
            delete_post_meta( $id, $key );
            foreach ( $values as $value ) {
                add_post_meta( $id, $key, $value );
            }
        }
        return get_post_meta( $id, $key, false ) === $values;
    }

    /**
     * Commit the operation or restore the snapshots in reverse write order.
     *
     * @param bool|null $committed Whether the enclosing action succeeded, or null if the lock was lost.
     * @param bool      $report_failure Whether to stop immediately if a rollback fails.
     * @return bool Whether the operation finished successfully.
     */
    public function finish( $committed, $report_failure = true ) {
        global $wpdb;

        $restored = true;
        if ( true === $committed ) {
            foreach ( $this->pending_metadata as $id => $meta ) {
                $restored = $this->write_meta( $id, $meta ) && $restored;
            }
        } elseif ( false === $committed ) {
            foreach ( array_reverse( $this->applied, true ) as $id => $restore_post ) {
                $change = $this->changes[ $id ];
                $fields = $change['original_post'];

                if ( $restore_post ) {
                    // Rollback must not run the filters that rejected the original write.
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                    if ( false === $wpdb->update( $wpdb->posts, $fields, array( 'ID' => $id ) ) ) {
                        $restored = false;
                        continue;
                    }
                    clean_post_cache( $id );
                }
                foreach ( $change['original_meta'] as $key => $values ) {
                    $restored = $this->set_meta( $id, $key, $values ) && $restored;
                }
            }
        }
        $this->pending_metadata = array();
        $this->applied          = array();
        unset( self::$running[ get_current_blog_id() ] );
        if ( ! $restored && $report_failure ) {
            wp_die( esc_html__( 'The documentation could not be restored after a failed change.', '@@text_domain' ) );
        }
        return $restored;
    }
}
