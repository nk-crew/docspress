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

    private const PENDING_DELETION = 'single_documentation_pending_deletion';

    /**
     * Committed selections during manager writes, keyed by site.
     *
     * @var array<int, int>
     */
    private static array $stored_ids = array();

    /**
     * Uncommitted settings writes, keyed by site.
     *
     * @var array<int, Closure>
     */
    private static array $settings_rollbacks = array();

    const RETRY_COLLECTION     = 'docspress_retry_collection';
    private const RETRY_DELAYS = array( 1, 2, 4, 8 );

    /**
     * Register the settings, collection and reader hooks.
     */
    public static function init() {
        add_filter( 'pre_update_option', array( __CLASS__, 'save' ), PHP_INT_MAX, 3 );
        add_filter( 'wp_insert_post_parent', array( __CLASS__, 'guard_parent' ), 10, 3 );
        add_action( 'before_delete_post', array( __CLASS__, 'prepare_delete' ), 10, 2 );
        add_action( 'wp_after_insert_post', array( __CLASS__, 'update_collection' ), 10, 4 );
        add_action( self::RETRY_COLLECTION, array( __CLASS__, 'retry_collection' ), 10, 3 );
        add_action( 'template_redirect', array( __CLASS__, 'redirect' ), -1 );
        add_filter( 'do_redirect_guess_404_permalink', array( __CLASS__, 'allow_redirect_guess' ) );
        add_filter( 'the_posts', array( __CLASS__, 'feed_posts' ), 10, 2 );
        add_filter( 'wp_import_posts', array( __CLASS__, 'nest_imported_collections' ) );
        add_action( 'import_end', array( __CLASS__, 'flatten_imported_collections' ) );
    }

    /**
     * Undo the flat storage in a WXR file, so WordPress Importer maps each collection's documentation like any parent.
     *
     * @param array $posts Source posts from the WXR file.
     * @return array
     */
    public static function nest_imported_collections( $posts ) {
        $docs    = array_fill_keys( array_map( 'intval', wp_list_pluck( wp_list_filter( $posts, array( 'post_type' => 'docs' ) ), 'post_id' ) ), true );
        $parents = array();
        foreach ( $posts as &$source ) {
            if ( 'docs' !== $source['post_type'] || empty( $source['postmeta'] ) ) {
                continue;
            }

            // WordPress reads the first value when a post has duplicate meta entries.
            $values  = wp_list_pluck( array_reverse( $source['postmeta'] ), 'value', 'key' );
            $parent  = (int) ( $values[ self::PREVIOUS_PARENT ] ?? 0 );
            $slug    = $values[ self::PREVIOUS_SLUG ] ?? '';
            $records = array( self::PREVIOUS_PARENT, self::PREVIOUS_SLUG );
            $desired = array();
            if ( isset( $docs[ $parent ] ) && ! (int) $source['post_parent'] ) {
                $source['post_parent'] = $parent;
                $parents[ $parent ]    = true;
                if ( '' !== $slug && 'trash' === $source['status'] ) {
                    $records[] = DocsPress_Hierarchy_Operation::DESIRED_SLUG;
                    $desired[] = array(
                        'key'   => DocsPress_Hierarchy_Operation::DESIRED_SLUG,
                        'value' => $slug,
                    );
                } elseif ( '' !== $slug ) {
                    $source['post_name'] = $slug;
                }
            }

            $source['postmeta'] = array_merge(
                array_filter( $source['postmeta'], static fn ( $entry ) => ! in_array( $entry['key'], $records, true ) ),
                $desired
            );
        }
        unset( $source );

        // WordPress inserts a post at the root until its parent exists, where its nested slug can take another doc's URL.
        usort( $posts, static fn ( $a, $b ) => isset( $parents[ (int) $b['post_id'] ] ) <=> isset( $parents[ (int) $a['post_id'] ] ) );
        return $posts;
    }

    /**
     * Store collections imported into the selected documentation at the root, once WordPress reads fresh posts again.
     */
    public static function flatten_imported_collections() {
        if ( ! self::id() ) {
            return;
        }

        $collections = get_posts(
            array(
                'post_type'      => 'docs',
                'post_status'    => array_keys( get_post_stati() ),
                'post_parent'    => self::id(),
                'posts_per_page' => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
            )
        );
        foreach ( $collections as $post ) {
            self::update_collection( $post->ID, $post, false, null );
        }
    }

    /**
     * Selected documentation, including one that has become non-public.
     *
     * @return int
     */
    public static function id() {
        return self::$stored_ids[ get_current_blog_id() ] ?? self::selection_id( get_option( 'docspress_v3_settings' ) );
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

        return self::selection_id( $settings );
    }

    /**
     * Resolve a selection even when the final settings write after deletion failed.
     *
     * @param array|false|null $settings Stored DocsPress settings.
     * @return int
     */
    private static function selection_id( $settings ) {
        global $wpdb;

        $id = (int) ( $settings[ self::SETTING ] ?? 0 );
        if ( $id && (int) ( $settings[ self::PENDING_DELETION ] ?? 0 ) === $id && ! get_post( $id ) && '' === $wpdb->last_error ) {
            return 0;
        }
        return $id;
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

        $old      = self::selection_id( $previous );
        $expected = apply_filters( 'docspress_expected_layout', null );
        if ( null !== $expected && $expected !== $old ) {
            return self::save_error( $previous, __( 'The documentation mode changed. Reload settings and try again.', '@@text_domain' ) );
        }

        $id                  = filter_var( $settings[ self::SETTING ], FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 0 ) ) );
        $stored              = (int) ( $previous[ self::SETTING ] ?? 0 );
        $clearing_deleted_id = ! $old && $stored && ( 0 === $id || $stored === $id );
        if ( $clearing_deleted_id ) {
            $id                        = 0;
            $settings[ self::SETTING ] = 0;
            unset( $settings[ self::PENDING_DELETION ] );
        }
        $doc = $id ? get_post( $id ) : null;

        if ( false === $id || ( $id && $id !== $old && ( ! DocsPress_Markdown::is_public( $doc ) || ! DocsPress_Help_Center::is_documentation( $doc ) ) ) ) {
            return self::save_error( $previous, __( 'Select a published documentation.', '@@text_domain' ) );
        }

        if ( ! $clearing_deleted_id && null === $expected && ! $old && ! $id && ! self::has_restore_records() ) {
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

        if ( ! $clearing_deleted_id && ! $old && ! $id && ! self::has_restore_records() ) {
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
        unset( $settings[ self::PENDING_DELETION ] );
        $finish = static function ( $committed ) use ( $site, $operation, $lock, $token, $renew, &$commit, &$rollback ) {
            if ( isset( self::$settings_rollbacks[ $site ] ) ) {
                unset( self::$settings_rollbacks[ $site ] );
                remove_action( 'update_option_docspress_v3_settings', $commit );
                remove_action( 'add_option_docspress_v3_settings', $commit );
                remove_action( 'shutdown', $rollback );
            }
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
            self::$settings_rollbacks[ $site ] = $rollback;
        }

        return $settings;
    }

    /**
     * Roll back a layout whose option write failed before returning from REST.
     *
     * @return bool Whether a layout was waiting for the option write.
     */
    public static function rollback_settings_write() {
        $rollback = self::$settings_rollbacks[ get_current_blog_id() ] ?? null;
        if ( ! $rollback ) {
            return false;
        }

        $rollback();
        return true;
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
     * Wait for WordPress to decide which activation records it removes.
     *
     * @param bool   $network_wide Whether network activation is being removed.
     * @param string $plugin Basename of the Free or Pro entry point being deactivated.
     */
    public static function deactivate( $network_wide, $plugin ) {
        static $pending = array();

        if ( is_multisite() && ! $network_wide && is_plugin_active_for_network( $plugin ) ) {
            return;
        }

        // WordPress updates the current site's activation list before the network list.
        $option  = $network_wide ? 'site_option_active_sitewide_plugins' : 'option_active_plugins';
        $hook    = 'pre_update_' . $option;
        $site    = get_current_blog_id();
        $network = $network_wide ? get_current_network_id() : 0;
        $key     = "$option:$network:$site";

        // Bulk deactivation sends both hooks before WordPress writes a single activation list.
        if ( isset( $pending[ $key ] ) ) {
            $pending[ $key ][] = $plugin;
            return;
        }
        $pending[ $key ] = array( $plugin );

        $restore = static function ( $plugins, $previous, $name = null, $network_id = null ) use ( $key, $network_wide, $hook, $option, $site, $network, &$pending, &$restore ) {
            if ( get_current_blog_id() !== $site || ( $network_wide && $network_id !== $network ) ) {
                return $plugins;
            }
            $remaining = $network_wide ? array_keys( $plugins ) : $plugins;
            $removed   = array_intersect( $pending[ $key ], array_diff( $network_wide ? array_keys( $previous ) : $previous, $remaining ) );
            if ( ! $removed ) {
                return $plugins;
            }

            remove_filter( $hook, $restore, PHP_INT_MAX );
            unset( $pending[ $key ] );
            $finish = self::prepare_saved_layout( false, $network_wide, true, $remaining, $removed );
            if ( ! $finish ) {
                wp_die( esc_html__( 'Some collections could not be moved. Try again.', '@@text_domain' ) );
            }

            $updated  = 'update_' . $option;
            $settle   = static function ( $committed ) use ( $finish, $updated, &$commit, &$rollback ) {
                remove_action( $updated, $commit, PHP_INT_MIN );
                remove_action( 'shutdown', $rollback );
                $finish( $committed );
            };
            $commit   = $network_wide
                ? static fn ( $name, $value, $old, $id ) => $network === $id && ! array_intersect( $removed, array_keys( $value ) ) && $settle( true )
                : static fn ( $old, $value ) => get_current_blog_id() === $site && ! array_intersect( $removed, $value ) && $settle( true );
            $rollback = static fn () => $settle( false );
            add_action( $updated, $commit, PHP_INT_MIN, $network_wide ? 4 : 2 );
            add_action( 'shutdown', $rollback );
            return $plugins;
        };
        add_filter( $hook, $restore, PHP_INT_MAX, $network_wide ? 4 : 2 );
    }

    /**
     * Apply the saved hierarchy to the sites affected by a plugin lifecycle action.
     *
     * @param bool $active Whether DocsPress is being activated.
     * @param bool $network_wide Whether the action applies to the network.
     */
    public static function apply_saved_layout( $active, $network_wide ) {
        $finish = self::prepare_saved_layout( $active, $network_wide && is_multisite() );
        if ( ! $finish ) {
            wp_die( esc_html__( 'Some collections could not be moved. Try again.', '@@text_domain' ) );
        }
        $finish( true );
    }

    /**
     * Check both activation scopes on the site being changed.
     *
     * @param bool       $network_wide Whether the network activation list is changing.
     * @param bool       $uninstall Whether the standalone plugin is being deleted.
     * @param array|null $remaining Proposed activation list before WordPress commits it.
     * @param array      $removed Entry points removed from one activation scope.
     * @return bool|null Whether a DocsPress core remains available, or null when the activation list cannot be read.
     */
    private static function has_remaining_core( $network_wide, $uninstall, $remaining, $removed ) {
        global $wpdb;

        if ( null === $remaining ) {
            $plugins = (array) get_option( 'active_plugins' );
            if ( is_multisite() ) {
                $plugins = array_merge( $plugins, array_keys( (array) get_network_option( get_site()->network_id, 'active_sitewide_plugins', array() ) ) );
            }
        } else {
            // A request may have cached the other scope before it acquired the lock.
            $plugins = $remaining;
            if ( $network_wide ) {
                $cache_keys = array( 'active_plugins', 'alloptions', 'notoptions' );
                wp_cache_delete_multiple( $cache_keys, 'options' );
                $site_plugins = get_option( 'active_plugins', array() );
                if ( $wpdb->last_error || ! is_array( $site_plugins ) ) {
                    wp_cache_delete_multiple( $cache_keys, 'options' );
                    return null;
                }
                $plugins = array_merge( $plugins, $site_plugins );
            } elseif ( is_multisite() ) {
                $network_id = get_site()->network_id;
                $cache_keys = array( "$network_id:active_sitewide_plugins", "$network_id:notoptions" );
                wp_cache_delete_multiple( $cache_keys, 'site-options' );
                $network_plugins = get_network_option( $network_id, 'active_sitewide_plugins', array() );
                if ( $wpdb->last_error || ! is_array( $network_plugins ) ) {
                    wp_cache_delete_multiple( $cache_keys, 'site-options' );
                    return null;
                }
                $plugins = array_merge( $plugins, array_keys( $network_plugins ) );
            }
        }

        $pro = 'docspress-pro/docspress-pro.php';
        if ( array_intersect( $removed, $plugins ) || ( in_array( $pro, $plugins, true ) && is_wp_version_compatible( '7.0' ) && is_file( WP_PLUGIN_DIR . '/' . $pro ) ) ) {
            return true;
        }

        if ( ! $uninstall ) {
            foreach ( $plugins as $plugin ) {
                if ( 'docspress.php' !== basename( $plugin ) || validate_file( $plugin ) || ! is_file( WP_PLUGIN_DIR . '/' . $plugin ) ) {
                    continue;
                }
                $headers = get_file_data(
                    WP_PLUGIN_DIR . '/' . $plugin,
                    array(
                        'name'       => 'Plugin Name',
                        'author_uri' => 'Author URI',
                    )
                );
                if ( 'DocsPress' === $headers['name'] && 'https://nkdev.info' === $headers['author_uri'] ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Lock all affected sites before moving any collections.
     *
     * @param bool       $active Whether DocsPress is being activated.
     * @param bool       $network_wide Whether the operation affects the network.
     * @param bool       $defer_restore_metadata Keep restore records until deactivation is committed.
     * @param array|null $remaining Proposed activation list before WordPress commits it.
     * @param array      $removed Entry points removed from one activation scope.
     * @return Closure|false Finish the operation, or false if it could not be prepared.
     */
    private static function prepare_saved_layout( $active, $network_wide, $defer_restore_metadata = false, $remaining = null, $removed = array() ) {
        $uninstall  = defined( 'WP_UNINSTALL_PLUGIN' );
        $lock       = DocsPress_Lock::DOCS_WRITE_OPTION;
        $locks      = array();
        $operations = array();
        $renewed_at = 0;
        $lease_ok   = true;
        $renew      = static function () use ( $lock, &$locks, &$renewed_at, &$lease_ok ) {
            $now = time();
            if ( $renewed_at !== $now ) {
                $renewed_at = $now;
                foreach ( $locks as $site => $token ) {
                    $lease_ok = DocsPress_Lock::renew( $lock, $token, $site ) && $lease_ok;
                }
            }
            return $lease_ok;
        };
        $finish     = static function ( $committed ) use ( $lock, &$locks, &$operations, $renew, $defer_restore_metadata ) {
            $restored = true;
            $failure  = null;
            try {
                foreach ( array_reverse( $locks, true ) as $site => $token ) {
                    try {
                        self::on_site(
                            $site,
                            static function () use ( $site, $lock, $token, $committed, &$locks, &$operations, &$restored, $defer_restore_metadata ) {
                                try {
                                    if ( isset( $operations[ $site ] ) ) {
                                        $operation = $operations[ $site ];
                                        $can_write = ( $committed && ! $defer_restore_metadata ) || DocsPress_Lock::renew( $lock, $token );
                                        $restored  = $operation->finish( $can_write ? $committed : null, false ) && $can_write && $restored;
                                    }
                                } finally {
                                    unset( $locks[ $site ] );
                                    DocsPress_Lock::release( $lock, '% ' . $token );
                                    if ( class_exists( 'DocsPress_Help_Center', false ) ) {
                                        DocsPress_Help_Center::forget();
                                    }
                                }
                            }
                        );
                    } catch ( Throwable $error ) {
                        $failure ??= $error;
                    }
                }
            } finally {
                remove_action( 'clean_post_cache', $renew, 99 );
            }
            if ( $failure ) {
                throw $failure;
            }
            if ( ! $restored ) {
                wp_die( esc_html__( 'The documentation could not be restored after a failed change.', '@@text_domain' ) );
            }
        };

        $offset   = 0;
        $prepared = false;
        add_action( 'clean_post_cache', $renew, 99 );
        try {
            do {
                $sites = $network_wide ? get_sites(
                    array(
                        'fields'     => 'ids',
                        'network_id' => $uninstall ? null : get_current_network_id(),
                        'number'     => 100,
                        'offset'     => $offset,
                    )
                ) : array( get_current_blog_id() );
                foreach ( $sites as $site ) {
                    if ( ! $renew() ) {
                        return false;
                    }
                    $token = self::on_site(
                        (int) $site,
                        static function () use ( $active, $network_wide, $uninstall, $defer_restore_metadata, $remaining, $removed, $lock ) {
                            if ( ( $active ? ! self::stored_id() : ! self::has_restore_records() )
                                || ( ! $active && ! $defer_restore_metadata && self::has_remaining_core( $network_wide, $uninstall, $remaining, $removed ) ) ) {
                                return null;
                            }
                            // Re-entry could commit another activation list while the outer write is pending.
                            if ( $defer_restore_metadata && DocsPress_Lock::held_here( $lock ) ) {
                                return false;
                            }
                            return DocsPress_Lock::acquire( $lock, 3, true );
                        }
                    );
                    if ( false === $token ) {
                        return false;
                    }
                    if ( $token ) {
                        $locks[ (int) $site ] = $token;
                    }
                }
                $count   = count( $sites );
                $offset += $count;
            } while ( 100 === $count );

            foreach ( array_keys( $locks ) as $site ) {
                if ( ! $renew() ) {
                    return false;
                }
                $operation = self::on_site(
                    $site,
                    static function () use ( $active, $network_wide, $uninstall, $defer_restore_metadata, $remaining, $removed, $renew ) {
                        if ( $defer_restore_metadata ) {
                            $remaining_core = self::has_remaining_core( $network_wide, $uninstall, $remaining, $removed );
                            if ( null === $remaining_core ) {
                                return false;
                            }
                            if ( $remaining_core || ! self::has_restore_records() ) {
                                return null;
                            }
                        }
                        return self::start_site_layout( $active, $renew, $defer_restore_metadata );
                    }
                );
                if ( false === $operation ) {
                    return false;
                }
                if ( $operation ) {
                    $operations[ $site ] = $operation;
                }
            }
            $prepared = $renew();
            return $prepared ? $finish : false;
        } finally {
            if ( ! $prepared ) {
                $finish( false );
            }
        }
    }

    /**
     * Apply one site's hierarchy while its lock is held.
     *
     * @param bool    $active Whether DocsPress is being activated.
     * @param Closure $renew Network lock renewal.
     * @param bool    $defer_restore_metadata Keep restore records until deactivation is committed.
     * @return DocsPress_Hierarchy_Operation|false Applied layout or failure.
     */
    private static function start_site_layout( $active, $renew, $defer_restore_metadata ) {
        $register = ! post_type_exists( 'docs' );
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
            return $operation->layout( $id, 0, $renew ) && $renew() && $operation->apply( false, $defer_restore_metadata ) ? $operation : false;
        } finally {
            if ( $register && ! $active ) {
                unregister_post_type( 'docs' );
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
                self::schedule_collection_retry( $id, 0 );
            }
            return;
        }

        try {
            self::sync_collection( $post, $update ? $before : null );
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }
    }

    /**
     * Reconcile a collection with the committed selection under the docs write lock.
     *
     * @param WP_Post      $post Saved post.
     * @param WP_Post|null $before Previous post, when updating.
     * @param bool         $compare_parent Guard a deferred promotion against concurrent editor writes.
     * @return bool Whether synchronization succeeded or was unnecessary.
     */
    private static function sync_collection( $post, $before, $compare_parent = false ) {
        $selected = self::stored_id();
        if ( ! $selected ) {
            return true;
        }

        $operation = new DocsPress_Hierarchy_Operation();
        if ( $selected === (int) $post->post_parent && 'auto-draft' !== $post->post_status ) {
            $operation->flatten( $post, $selected );
        } elseif ( $before && $post->post_parent && ! $before->post_parent ) {
            $operation->restore( $post, 0, true );
        } else {
            return true;
        }

        return $operation->apply( compare_parent: $compare_parent ) && $operation->finish( true );
    }

    /**
     * Queue one of the bounded collection retries when none is already pending.
     *
     * @param int $id Collection ID.
     * @param int $attempt Zero-based attempt.
     */
    private static function schedule_collection_retry( $id, $attempt ) {
        if ( ! isset( self::RETRY_DELAYS[ $attempt ] ) ) {
            return;
        }

        $lock  = 'docspress_collection_retry_' . $id;
        $token = DocsPress_Lock::acquire( $lock, 0 );
        if ( ! $token ) {
            // A nonblocking acquisition can remove an expired lock without taking it.
            $token = DocsPress_Lock::acquire( $lock, 0 );
            if ( ! $token ) {
                return;
            }
        }
        try {
            wp_cache_delete( 'cron', 'options' );
            wp_cache_delete( 'alloptions', 'options' );
            $args = array( get_current_blog_id(), $id );
            foreach ( array_keys( self::RETRY_DELAYS ) as $index ) {
                $event_args = $index ? array( ...$args, $index ) : $args;
                if ( wp_next_scheduled( self::RETRY_COLLECTION, $event_args ) ) {
                    return;
                }
            }
            wp_schedule_single_event(
                time() + self::RETRY_DELAYS[ $attempt ] * MINUTE_IN_SECONDS,
                self::RETRY_COLLECTION,
                $attempt ? array( ...$args, $attempt ) : $args
            );
        } finally {
            DocsPress_Lock::release( $lock, '% ' . $token );
        }
    }

    /**
     * Revisit a collection that was written while the docs lock was held.
     *
     * @param int $site Site ID.
     * @param int $id Collection ID.
     * @param int $attempt Zero-based attempt. Already queued events omit it.
     */
    public static function retry_collection( $site, $id, $attempt = 0 ) {
        self::on_site(
            $site,
            static function () use ( $id, $attempt ) {
                if ( ! self::stored_id() ) {
                    return;
                }

                $lock  = DocsPress_Lock::DOCS_WRITE_OPTION;
                $token = DocsPress_Hierarchy_Operation::busy() ? false : DocsPress_Lock::acquire( $lock );
                if ( ! $token ) {
                    self::schedule_collection_retry( $id, $attempt + 1 );
                    return;
                }

                try {
                    wp_cache_delete( $id, 'posts' );
                    wp_cache_delete( $id, 'post_meta' );
                    $post = get_post( $id );
                    if ( $post && 'docs' === $post->post_type && ! self::sync_collection( $post, null, true ) ) {
                        self::schedule_collection_retry( $id, $attempt + 1 );
                    }
                } finally {
                    DocsPress_Lock::release( $lock, '% ' . $token );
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
     * Save the selection when a deletion already owns the hierarchy change.
     *
     * @param int  $selection Documentation ID or zero.
     * @param bool $pending Whether WordPress has yet to confirm deletion.
     * @return bool Whether WordPress saved the setting.
     */
    private static function store_deletion_selection( $selection, $pending = false ) {
        $previous = (array) get_option( 'docspress_v3_settings' );
        $settings = $previous;
        if ( $pending ) {
            $settings[ self::PENDING_DELETION ] = $selection;
        } else {
            $settings[ self::SETTING ] = $selection;
            unset( $settings[ self::PENDING_DELETION ] );
        }
        if ( $previous === $settings ) {
            return true;
        }
        $save = array( __CLASS__, 'save' );

        remove_filter( 'pre_update_option', $save, PHP_INT_MAX );
        try {
            return update_option( 'docspress_v3_settings', $settings );
        } finally {
            add_filter( 'pre_update_option', $save, PHP_INT_MAX, 3 );
        }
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
            $selected = self::stored_id();
            $reset    = $selected === $id;
            if ( ! $reset && ( ! $selected || $post->post_parent || (int) get_post_meta( $id, self::PREVIOUS_PARENT, true ) !== $selected ) ) {
                return;
            }

            $operation = new DocsPress_Hierarchy_Operation();
            $ready     = $reset
                ? $operation->layout( 0, $id ) && self::store_deletion_selection( $id, true )
                : $operation->promote( $id, $selected ) && $operation->apply( false );
            if ( ! $ready ) {
                DocsPress_Lock::release( $lock, '% ' . $token );
                $token = false;
                wp_die( esc_html__( 'The documentation could not be reorganized. Try again.', '@@text_domain' ) );
            }

            $site     = get_current_blog_id();
            $previous = self::$stored_ids[ $site ] ?? null;
            if ( $reset ) {
                self::$stored_ids[ $site ] = $selected;
            }
            $finish = static function ( $deleted = null ) use ( $id, $site, $lock, $token, $operation, $reset, $previous, &$finish ) {
                if ( null !== $deleted && ( $id !== $deleted || get_current_blog_id() !== $site ) ) {
                    return;
                }
                remove_action( 'deleted_post', $finish, PHP_INT_MIN );
                remove_action( 'shutdown', $finish );
                self::on_site(
                    $site,
                    static function () use ( $deleted, $id, $site, $lock, $token, $operation, $reset, $previous ) {
                        global $wpdb;

                        $committed = null !== $deleted;
                        try {
                            if ( ! $committed ) {
                                // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                                $existing  = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID = %d", $id ) );
                                $committed = '' === $wpdb->last_error && null === $existing;
                            }
                            if ( $reset ) {
                                $restored = $committed
                                    ? $operation->apply( false ) && $operation->finish( true, false )
                                    : self::store_deletion_selection( $id );
                                if ( $committed && $restored && ! self::store_deletion_selection( 0 ) ) {
                                    clean_post_cache( $id );
                                }
                            } else {
                                $restored = $operation->finish( $committed, false );
                            }
                        } finally {
                            if ( $reset ) {
                                if ( null === $previous ) {
                                    unset( self::$stored_ids[ $site ] );
                                } else {
                                    self::$stored_ids[ $site ] = $previous;
                                }
                                DocsPress_Help_Center::forget();
                            }
                            DocsPress_Lock::release( $lock, '% ' . $token );
                        }
                        if ( ! $restored ) {
                            wp_die( esc_html__( 'The documentation could not be restored after a failed change.', '@@text_domain' ) );
                        }
                        if ( $reset && $committed ) {
                            flush_rewrite_rules( false );
                        }
                    }
                );
            };
            add_action( 'deleted_post', $finish, PHP_INT_MIN );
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
