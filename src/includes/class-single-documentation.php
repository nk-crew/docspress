<?php
/**
 * Opt-in storage and legacy URLs for a single documentation.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * One documentation stored as root collections.
 */
class DocsPress_Single_Documentation {
    const SETTING         = 'single_documentation_id';
    const PREVIOUS_PARENT = '_docspress_previous_parent';
    const PREVIOUS_SLUG   = '_docspress_previous_slug';

    /**
     * Committed selections during manager writes, keyed by site.
     *
     * @var array<int, int>
     */
    private static array $stored_ids = array();

    const RETRY_COLLECTION = 'docspress_retry_collection';

    /**
     * Register the settings, collection and reader hooks.
     */
    public static function init() {
        add_filter( 'pre_update_option', array( __CLASS__, 'save' ), PHP_INT_MAX, 3 );
        add_filter( 'wp_insert_post_parent', array( __CLASS__, 'guard_parent' ), 10, 3 );
        add_action( 'before_delete_post', array( __CLASS__, 'prepare_delete' ), 10, 2 );
        add_action( 'wp_after_insert_post', array( __CLASS__, 'update_collection' ), 10, 4 );
        add_action( self::RETRY_COLLECTION, array( __CLASS__, 'retry_collection' ), 10, 2 );
        add_action( 'template_redirect', array( __CLASS__, 'redirect' ), -1 );
        add_filter( 'do_redirect_guess_404_permalink', array( __CLASS__, 'allow_redirect_guess' ) );
        add_filter( 'the_posts', array( __CLASS__, 'feed_posts' ), 10, 2 );
    }

    /**
     * Selected documentation, including one that has become non-public.
     *
     * @return int
     */
    public static function id() {
        return self::$stored_ids[ get_current_blog_id() ] ?? (int) docspress()->get_option( self::SETTING, 'docspress_settings', 0 );
    }

    /**
     * Use the committed selection throughout a manager write, after it takes the lock.
     *
     * @param callable $callback Manager action.
     * @return mixed
     */
    public static function with_stored_selection( $callback ) {
        $site                      = get_current_blog_id();
        $previous                  = self::$stored_ids[ $site ] ?? null;
        self::$stored_ids[ $site ] = self::stored_id();
        try {
            return $callback();
        } finally {
            if ( null === $previous ) {
                unset( self::$stored_ids[ $site ] );
            } else {
                self::$stored_ids[ $site ] = $previous;
            }
        }
    }

    /**
     * Run a deferred operation on the site that owns it.
     *
     * @param int      $site Site ID.
     * @param callable $callback Operation.
     * @return mixed
     */
    private static function on_site( $site, $callback ) {
        if ( get_current_blog_id() === $site ) {
            return $callback();
        }

        switch_to_blog( $site );
        try {
            return $callback();
        } finally {
            restore_current_blog();
        }
    }

    /**
     * Read the selection independently of this request's option cache.
     *
     * @return int
     */
    private static function stored_id() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $settings = maybe_unserialize( $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'docspress_v3_settings' ) ) );

        return (int) ( $settings[ self::SETTING ] ?? 0 );
    }

    /**
     * Selected documentation to use on the public docs home.
     *
     * @return int
     */
    public static function public_id() {
        $id = self::id();

        return $id && DocsPress_Markdown::is_public( get_post( $id ) ) ? $id : 0;
    }

    /**
     * Logical parent for navigation and the manager.
     *
     * @param object $post Post or tree row.
     * @return int
     */
    public static function parent_id( $post ) {
        $parent = (int) $post->post_parent;
        if ( $parent || 'docs' !== $post->post_type || ! self::id() ) {
            return $parent;
        }

        return self::id() === (int) get_post_meta( $post->ID, self::PREVIOUS_PARENT, true ) ? self::id() : 0;
    }

    /**
     * Ancestor IDs from the nearest parent to the logical documentation.
     *
     * @param WP_Post|null $post Post.
     * @return int[]
     */
    public static function ancestors( $post ) {
        $ancestors = get_post_ancestors( $post );
        if ( $post && self::id() ) {
            $root = $ancestors ? get_post( end( $ancestors ) ) : $post;
            if ( $root && self::parent_id( $root ) ) {
                $ancestors[] = self::id();
            }
        }

        return $ancestors;
    }

    /**
     * Preserve the visibility of ancestors in the selected documentation.
     *
     * @param WP_Post|null $post Post.
     * @param bool         $public_only Require publicly readable ancestors.
     * @return bool
     */
    public static function readable_ancestors( $post, $public_only = false ) {
        $selected = self::id();
        if ( ! $selected || ! $post || 'docs' !== $post->post_type ) {
            return true;
        }

        $ancestors = self::ancestors( $post );
        if ( ! in_array( $selected, $ancestors, true ) ) {
            return true;
        }

        foreach ( $ancestors as $id ) {
            $ancestor = get_post( $id );
            if ( ! $ancestor || ( 'publish' !== $ancestor->post_status && ( $public_only || 'private' !== $ancestor->post_status || ! current_user_can( 'read_post', $id ) ) ) ) {
                return false;
            }
            if ( '' !== $ancestor->post_password && ( $public_only || post_password_required( $ancestor ) ) ) {
                return false;
            }
        }

        return true;
    }

    /**
     * Flat collection IDs for a documentation.
     *
     * @param int $id Documentation ID.
     * @return int[]
     */
    public static function collections( $id ) {
        return get_posts(
            array(
                'post_type'      => 'docs',
                'post_status'    => array_keys( get_post_stati() ),
                'post_parent'    => 0,
                'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
                'fields'         => 'ids',
                'meta_key'       => self::PREVIOUS_PARENT, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'     => (string) $id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            )
        );
    }

    /**
     * Move collections before committing an explicit settings change.
     *
     * @param array       $settings New settings.
     * @param string      $option Option name.
     * @param array|false $previous Stored settings.
     * @return array|false
     */
    public static function save( $settings, $option, $previous ) {
        if ( 'docspress_v3_settings' !== $option ) {
            return $settings;
        }

        if ( DocsPress_Hierarchy_Operation::busy() ) {
            return self::save_error( $previous, __( 'Another request is changing these docs. Save again to retry.', '@@text_domain' ) );
        }

        if ( ! is_array( $settings ) || ! array_key_exists( self::SETTING, $settings ) ) {
            if ( is_array( $settings ) && ! empty( $previous[ self::SETTING ] ) ) {
                $settings[ self::SETTING ] = $previous[ self::SETTING ];
            }
            return $settings;
        }

        $old      = (int) ( $previous[ self::SETTING ] ?? 0 );
        $expected = apply_filters( 'docspress_expected_layout', null );
        if ( null !== $expected && $expected !== $old ) {
            return self::save_error( $previous, __( 'The documentation mode changed. Reload settings and try again.', '@@text_domain' ) );
        }

        $id  = filter_var( $settings[ self::SETTING ], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
        $doc = $id ? get_post( $id ) : null;

        if ( false === $id || ( $id && $id !== $old && ( ! DocsPress_Markdown::is_public( $doc ) || ! DocsPress_Help_Center::is_documentation( $doc ) ) ) ) {
            return self::save_error( $previous, __( 'Select a published documentation.', '@@text_domain' ) );
        }

        if ( null === $expected && ! $old && ! $id && ! self::has_restore_records() ) {
            if ( ! array_key_exists( self::SETTING, (array) $previous ) ) {
                unset( $settings[ self::SETTING ] );
            }
            return $settings;
        }

        $lock  = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock, 0, true );
        if ( ! $token ) {
            return self::save_error( $previous, __( 'Another request is changing these docs. Save again to retry.', '@@text_domain' ) );
        }

        if ( self::stored_id() !== $old ) {
            DocsPress_Lock::release( $lock, '% ' . $token );
            return self::save_error( $previous, __( 'The documentation mode changed. Reload settings and try again.', '@@text_domain' ) );
        }

        if ( ! $old && ! $id && ! self::has_restore_records() ) {
            DocsPress_Lock::release( $lock, '% ' . $token );
            if ( ! array_key_exists( self::SETTING, (array) $previous ) ) {
                unset( $settings[ self::SETTING ] );
            }
            return $settings;
        }

        $site  = get_current_blog_id();
        $renew = static fn () => get_current_blog_id() === $site && DocsPress_Lock::renew( $lock, $token );
        add_action( 'clean_post_cache', $renew );

        $operation = new DocsPress_Hierarchy_Operation();
        if ( ! $operation->layout( $id ) || ! $operation->apply() ) {
            remove_action( 'clean_post_cache', $renew );
            DocsPress_Lock::release( $lock, '% ' . $token );
            return self::save_error( $previous, __( 'Some collections could not be moved. Save again to retry.', '@@text_domain' ) );
        }

        $settings[ self::SETTING ] = $id;
        $finish                    = static function ( $committed ) use ( $site, $operation, $lock, $token, $renew, &$commit, &$rollback ) {
            remove_action( 'update_option_docspress_v3_settings', $commit );
            remove_action( 'add_option_docspress_v3_settings', $commit );
            remove_action( 'shutdown', $rollback );
            remove_action( 'clean_post_cache', $renew );
            self::on_site(
                $site,
                static function () use ( $operation, $committed, $lock, $token ) {
                    try {
                        $operation->finish( $committed );
                    } finally {
                        DocsPress_Lock::release( $lock, '% ' . $token );
                        DocsPress_Help_Center::forget();
                    }
                    if ( $committed ) {
                        flush_rewrite_rules( false );
                    }
                }
            );
        };

        if ( maybe_serialize( $settings ) === maybe_serialize( $previous ) ) {
            $finish( true );
        } else {
            $commit   = static fn () => get_current_blog_id() === $site && $finish( true );
            $rollback = static fn () => $finish( false );
            add_action( 'update_option_docspress_v3_settings', $commit, 10, 0 );
            add_action( 'add_option_docspress_v3_settings', $commit, 10, 0 );
            add_action( 'shutdown', $rollback );
        }

        return $settings;
    }

    /**
     * Keep the previous settings when a change cannot finish.
     *
     * @param array|false $previous Stored settings.
     * @param string      $message Settings notice.
     * @return array|false
     */
    private static function save_error( $previous, $message ) {
        do_action( 'docspress_layout_save_error', $message );
        if ( function_exists( 'add_settings_error' ) ) {
            add_settings_error( self::SETTING, self::SETTING, $message );
        }

        return $previous;
    }

    /**
     * Whether a previous move left collections to restore.
     *
     * @return bool
     */
    public static function has_restore_records() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", self::PREVIOUS_PARENT ) );
    }

    /**
     * Wait for WordPress to decide which multisite activation records it removes.
     *
     * @param bool $network_wide Whether network activation is being removed.
     */
    public static function deactivate( $network_wide ) {
        if ( ! is_multisite() ) {
            self::apply_saved_layout( false, false );
            return;
        }

        $plugin = plugin_basename( dirname( __DIR__ ) . '/docspress.php' );
        if ( ! $network_wide && is_plugin_active_for_network( $plugin ) ) {
            return;
        }

        // WordPress updates the current site's activation list before the network list.
        $hook    = $network_wide ? 'pre_update_site_option_active_sitewide_plugins' : 'pre_update_option_active_plugins';
        $site    = get_current_blog_id();
        $restore = static function ( $plugins, $previous ) use ( $plugin, $network_wide, $hook, $site, &$restore ) {
            if ( get_current_blog_id() !== $site ) {
                return $plugins;
            }
            $removed = $network_wide
                ? isset( $previous[ $plugin ] ) && ! isset( $plugins[ $plugin ] )
                : in_array( $plugin, $previous, true ) && ! in_array( $plugin, $plugins, true );
            if ( $removed ) {
                remove_filter( $hook, $restore, PHP_INT_MAX );
                self::apply_saved_layout( false, $network_wide );
            }
            return $plugins;
        };
        add_filter( $hook, $restore, PHP_INT_MAX, 2 );
    }

    /**
     * Apply the saved hierarchy to the sites affected by a plugin lifecycle action.
     *
     * @param bool $active Whether DocsPress is being activated.
     * @param bool $network_wide Whether the action applies to the network.
     */
    public static function apply_saved_layout( $active, $network_wide ) {
        if ( ! $network_wide || ! is_multisite() ) {
            $finish = self::start_site_layout( $active );
            if ( false === $finish ) {
                wp_die( esc_html__( 'Some collections could not be moved. Try again.', '@@text_domain' ) );
            }
            if ( $finish ) {
                $finish( true );
            }
            return;
        }

        $uninstall = defined( 'WP_UNINSTALL_PLUGIN' );
        $plugin    = plugin_basename( dirname( __DIR__ ) . '/docspress.php' );
        $offset    = 0;
        $pending   = array();
        $committed = false;
        try {
            do {
                $sites = get_sites(
                    array(
                        'fields'     => 'ids',
                        'network_id' => $uninstall ? null : get_current_network_id(),
                        'number'     => 100,
                        'offset'     => $offset,
                    )
                );
                foreach ( $sites as $site ) {
                    $finish = self::on_site(
                        (int) $site,
                        static function () use ( $active, $uninstall, $plugin ) {
                            if ( $active || $uninstall || ! in_array( $plugin, (array) get_option( 'active_plugins' ), true ) ) {
                                return self::start_site_layout( $active );
                            }
                            return null;
                        }
                    );
                    if ( false === $finish ) {
                        break 2;
                    }
                    if ( $finish ) {
                        $pending[] = $finish;
                    }
                }
                $count   = count( $sites );
                $offset += $count;
                if ( $count < 100 ) {
                    $committed = true;
                }
            } while ( ! $committed );
        } finally {
            foreach ( array_reverse( $pending ) as $finish ) {
                $finish( $committed );
            }
        }
        if ( ! $committed ) {
            wp_die( esc_html__( 'Some collections could not be moved. Try again.', '@@text_domain' ) );
        }
    }

    /**
     * Apply the site layout and hold the lock until the lifecycle operation finishes.
     *
     * @param bool $active Whether DocsPress is being activated.
     * @return Closure|false|null Completion callback, failure, or no changes needed.
     */
    private static function start_site_layout( $active ) {
        $id = $active ? self::stored_id() : 0;
        if ( ! $id && ( $active || ! self::has_restore_records() ) ) {
            return null;
        }

        $lock  = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock, 3, true );
        if ( ! $token ) {
            return false;
        }

        $renew = static fn () => DocsPress_Lock::renew( $lock, $token );
        add_action( 'clean_post_cache', $renew );

        $register = ! post_type_exists( 'docs' );
        $applied  = false;
        try {
            if ( $register ) {
                if ( $active ) {
                    docspress()->register_post_type();
                } else {
                    register_post_type(
                        'docs',
                        array(
                            'hierarchical' => true,
                            'rewrite'      => false,
                        )
                    );
                }
            }

            $id        = $active ? self::stored_id() : 0;
            $operation = new DocsPress_Hierarchy_Operation();
            $applied   = $operation->layout( $id ) && $operation->apply();
            if ( ! $applied ) {
                return false;
            }

            $site = get_current_blog_id();
            return static function ( $committed ) use ( $site, $lock, $token, $operation ) {
                self::on_site(
                    $site,
                    static function () use ( $lock, $token, $operation, $committed ) {
                        try {
                            $operation->finish( $committed );
                        } finally {
                            DocsPress_Lock::release( $lock, '% ' . $token );
                        }
                    }
                );
            };
        } finally {
            if ( $register && ! $active ) {
                unregister_post_type( 'docs' );
            }
            remove_action( 'clean_post_cache', $renew );
            if ( ! $applied ) {
                DocsPress_Lock::release( $lock, '% ' . $token );
            }
            if ( class_exists( 'DocsPress_Help_Center', false ) ) {
                DocsPress_Help_Center::forget();
            }
        }
    }

    /**
     * Keep newly created or reparented collections in the selected layout.
     *
     * @param int          $id Post ID.
     * @param WP_Post      $post Saved post.
     * @param bool         $update Whether this was an update.
     * @param WP_Post|null $before Previous post.
     */
    public static function update_collection( $id, $post, $update, $before ) {
        if ( DocsPress_Hierarchy_Operation::busy() || ! self::id() || 'docs' !== $post->post_type ) {
            return;
        }

        $lock  = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock, 3, true );
        if ( ! $token ) {
            if ( self::stored_id() === (int) $post->post_parent && $post->post_parent && 'auto-draft' !== $post->post_status ) {
                wp_schedule_single_event( time() + MINUTE_IN_SECONDS, self::RETRY_COLLECTION, array( get_current_blog_id(), $id ) );
            }
            return;
        }

        try {
            $selected = self::stored_id();
            if ( ! $selected ) {
                return;
            }

            $operation = new DocsPress_Hierarchy_Operation();
            if ( $selected === (int) $post->post_parent && 'auto-draft' !== $post->post_status ) {
                $operation->flatten( $post, $selected );
            } elseif ( $update && $post->post_parent && ! $before->post_parent ) {
                $operation->restore( $post, 0, true );
            }
            if ( $operation->apply() ) {
                $operation->finish( true );
            }
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }
    }

    /**
     * Revisit a collection that was written while the docs lock was held.
     *
     * @param int $site Site ID.
     * @param int $id Collection ID.
     */
    public static function retry_collection( $site, $id ) {
        self::on_site(
            $site,
            static function () use ( $id ) {
                $post = get_post( $id );
                if ( $post && self::stored_id() === (int) $post->post_parent && $post->post_parent ) {
                    self::update_collection( $id, $post, false, null );
                }
            }
        );
    }

    /**
     * Reject a parent that closes a cycle through the stored or flat hierarchy.
     *
     * @param int   $parent_id Proposed parent.
     * @param int   $id Post ID.
     * @param array $post Parsed post data.
     * @return int
     */
    public static function guard_parent( $parent_id, $id, $post ) {
        if ( ! $parent_id || ! $id || 'docs' !== $post['post_type'] || ! self::id() || DocsPress_Hierarchy_Operation::busy() ) {
            return $parent_id;
        }

        return DocsPress_Hierarchy_Operation::valid_parent( $id, $parent_id ) ? $parent_id : (int) wp_get_post_parent_id( $id );
    }

    /**
     * Preserve surviving docs once WordPress has accepted a permanent deletion.
     *
     * @param int     $id Post ID.
     * @param WP_Post $post Post being deleted.
     */
    public static function prepare_delete( $id, $post ) {
        if ( 'docs' !== $post->post_type || ! self::id() ) {
            return;
        }

        $lock  = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock, 3, true );
        if ( ! $token ) {
            wp_die( esc_html__( 'Another request is changing these docs. Try again.', '@@text_domain' ) );
        }

        try {
            $selected  = self::stored_id();
            $operation = null;
            if ( $selected !== $id ) {
                if ( ! $selected || $post->post_parent || (int) get_post_meta( $id, self::PREVIOUS_PARENT, true ) !== $selected ) {
                    return;
                }
                $operation = new DocsPress_Hierarchy_Operation();
                if ( ! $operation->promote( $id, $selected ) || ! $operation->apply() ) {
                    wp_die( esc_html__( 'The documentation could not be reorganized. Try again.', '@@text_domain' ) );
                }
            }

            $site   = get_current_blog_id();
            $finish = static function ( $deleted = null ) use ( $id, $site, $lock, $token, $operation, &$finish ) {
                if ( null !== $deleted && ( $id !== $deleted || get_current_blog_id() !== $site ) ) {
                    return;
                }
                remove_action( 'after_delete_post', $finish );
                remove_action( 'shutdown', $finish );
                self::on_site(
                    $site,
                    static function () use ( $deleted, $lock, $token, $operation ) {
                        try {
                            if ( $operation ) {
                                $operation->finish( null !== $deleted );
                            } elseif ( null !== $deleted ) {
                                $settings                  = get_option( 'docspress_v3_settings', array() );
                                $settings[ self::SETTING ] = 0;
                                if ( ! update_option( 'docspress_v3_settings', $settings ) ) {
                                    wp_die( esc_html__( 'The documentation could not be reorganized. Try again.', '@@text_domain' ) );
                                }
                            }
                        } finally {
                            DocsPress_Lock::release( $lock, '% ' . $token );
                        }
                    }
                );
            };
            add_action( 'after_delete_post', $finish );
            add_action( 'shutdown', $finish, 10, 0 );
            $token = false;
        } finally {
            if ( $token ) {
                DocsPress_Lock::release( $lock, '% ' . $token );
            }
        }
    }

    /**
     * Find the first moved collection that owned a nested URL.
     *
     * @param string $slug Collection slug in the old path.
     * @return WP_Post|null
     */
    private static function legacy_collection( $slug ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $id = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} p
                JOIN {$wpdb->postmeta} parent ON parent.post_id = p.ID AND parent.meta_key = %s
                LEFT JOIN {$wpdb->postmeta} slug ON slug.post_id = p.ID AND slug.meta_key = %s
                WHERE p.post_type = 'docs' AND p.post_parent = 0 AND parent.meta_value = %s
                    AND COALESCE(slug.meta_value, p.post_name) = %s
                ORDER BY parent.meta_id LIMIT 1",
                self::PREVIOUS_PARENT,
                self::PREVIOUS_SLUG,
                (string) self::id(),
                sanitize_title( $slug )
            )
        );

        return $id ? get_post( (int) $id ) : null;
    }

    /**
     * Path below the selected documentation’s former URL, including any endpoint suffix.
     *
     * @return string|null
     */
    private static function old_path() {
        global $wp, $wp_rewrite;

        $id        = self::id();
        $structure = $id ? $wp_rewrite->get_extra_permastruct( 'docs' ) : null;
        if ( ! $structure || ! isset( $wp->request ) ) {
            return null;
        }

        $slug   = get_post_field( 'post_name', $id );
        $prefix = ltrim( str_replace( '%docs%', $slug, $structure ), '/' );
        $path   = rawurldecode( trim( $wp->request, '/' ) );
        $prefix = rawurldecode( $prefix );

        if ( '' === $slug || ( $path !== $prefix && ! str_starts_with( $path, $prefix . '/' ) ) ) {
            return null;
        }

        return ltrim( substr( $path, strlen( $prefix ) ), '/' );
    }

    /**
     * Leave unmatched legacy paths at 404.
     *
     * @param bool $allow Whether WordPress should guess.
     * @return bool
     */
    public static function allow_redirect_guess( $allow ) {
        return $allow && null === self::old_path();
    }

    /**
     * Apply reader visibility and redirect exact legacy documentation paths.
     */
    public static function redirect() {
        $method = sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
        if ( ! self::id() || ! in_array( $method, array( 'get', 'head' ), true ) || is_preview() ) {
            return;
        }

        $post = is_singular( 'docs' ) ? get_queried_object() : null;
        if ( $post && ( ! self::readable_ancestors( $post ) || ( is_feed() && ! self::visible_in_feed( $post ) ) ) ) {
            self::not_found();
            return;
        }

        global $wp_query;
        if ( is_comment_feed() && ! is_singular() && $wp_query->comments ) {
            $wp_query->comments      = array_values( array_filter( $wp_query->comments, static fn ( $comment ) => self::visible_in_feed( get_post( (int) $comment->comment_post_ID ) ) ) );
            $wp_query->comment_count = count( $wp_query->comments );
        }

        $old = self::old_path();
        if ( null === $old ) {
            return;
        }

        if ( '' === $old && $post && self::public_id() === $post->ID && ! is_feed() && ! get_query_var( 'page' ) && ! get_query_var( 'cpage' ) ) {
            self::send_redirect( DocsPress_Help_Center_View::docs_home_url() );
        }

        if ( '' === $old || ! is_404() ) {
            return;
        }

        global $wp;
        parse_str( $wp->matched_query, $matched );
        $slug = rawurldecode( get_post_field( 'post_name', self::id() ) );
        $docs = rawurldecode( $matched['docs'] ?? '' );
        if ( ! str_starts_with( $docs, $slug . '/' ) ) {
            return;
        }

        $relative                   = substr( $docs, strlen( $slug ) + 1 );
        list( $collection, $child ) = array_pad( explode( '/', $relative, 2 ), 2, '' );
        $root                       = self::legacy_collection( $collection );
        if ( ! $root || self::id() !== self::parent_id( $root ) ) {
            return;
        }

        $target = '' === $child ? $root : get_page_by_path( $root->post_name . '/' . $child, OBJECT, array( 'docs' ) );
        if ( ! $target || post_password_required( $target ) || ! self::readable_ancestors( $target ) ) {
            return;
        }
        if ( 'publish' !== $target->post_status && ( 'private' !== $target->post_status || ! current_user_can( 'read_post', $target->ID ) ) ) {
            return;
        }

        $url    = get_permalink( $target );
        $suffix = substr( $old, strlen( $relative ) );
        if ( '' !== $suffix && '/' === $suffix[0] ) {
            $url = user_trailingslashit( untrailingslashit( $url ) . $suffix );
        }
        self::send_redirect( $url );
    }

    /**
     * Return the theme’s 404 page for an unreadable doc.
     */
    private static function not_found() {
        global $wp_query;

        $wp_query->set_404();
        $wp_query->is_feed           = false;
        $wp_query->posts             = array();
        $wp_query->post_count        = 0;
        $wp_query->post              = null;
        $wp_query->queried_object    = null;
        $wp_query->queried_object_id = 0;
        remove_action( 'template_redirect', 'redirect_canonical' );
        status_header( 404 );
        nocache_headers();
    }

    /**
     * Send a permanent redirect preserving the query string.
     *
     * @param string $url Destination URL.
     */
    private static function send_redirect( $url ) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_safe_redirect sanitizes the URL.
        $query = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_QUERY );
        if ( $query ) {
            $url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . $query;
        }

        nocache_headers();
        if ( wp_safe_redirect( $url, 301, 'DocsPress' ) ) {
            exit;
        }
    }

    /**
     * Leave protected docs and descendants of hidden collections out of public feeds.
     *
     * @param WP_Post[] $posts Feed posts.
     * @param WP_Query  $query Feed query.
     * @return WP_Post[]
     */
    public static function feed_posts( $posts, $query ) {
        if ( ! self::id() || ! $query->is_feed() || $query->is_singular() ) {
            return $posts;
        }

        return array_values( array_filter( $posts, array( __CLASS__, 'visible_in_feed' ) ) );
    }

    /**
     * Whether a feed may display a post or its comments.
     *
     * @param WP_Post|null $post Post.
     * @return bool
     */
    private static function visible_in_feed( $post ) {
        return ! $post || 'docs' !== $post->post_type || ! in_array( self::id(), self::ancestors( $post ), true ) || DocsPress_Markdown::is_public( $post );
    }
}
