<?php
/**
 * Single documentation on multisite with permanent trash enabled.
 *
 * @package docspress
 */

// phpcs:disable

docspress_test(
    'network activation creates the Docs page and schedules rewrites on each site',
    function () {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $plugin                 = 'docspress/docspress.php';
        $site                   = wpmu_create_blog( 'example.com', '/network-activation/', 'Network Activation', 1 );
        docspress_assert( ! is_wp_error( $site ), 'the activation fixture site exists' );
        $network = get_site_option( 'active_sitewide_plugins', array() );

        try {
            $main = get_current_blog_id();
            docspress_same( null, activate_plugin( $plugin, '', true ), 'WordPress network-activates Free' );
            docspress_same( $main, get_current_blog_id(), 'activation returns to the original site' );

            switch_to_blog( $site );
            try {
                $page = (int) ( get_option( 'docspress_v3_settings', array() )['docs_page_id'] ?? 0 );
                docspress_same( 'page', get_post_type( $page ), 'the subsite has a Docs page' );
                docspress_same( 'docs', get_post_field( 'post_name', $page ), 'the subsite Docs page has the default slug' );
                docspress_same( 'pending', get_option( 'docspress_setup' ), 'the subsite schedules a rewrite flush on its next request' );
            } finally {
                restore_current_blog();
            }
        } finally {
            update_site_option( 'active_sitewide_plugins', $network );
        }
    }
);

docspress_test(
    'network-activated 2.6.0 keeps comments on upgraded subsites only',
    function () {
        global $wp_version;

        $plugins = get_site_option( 'active_sitewide_plugins' );
        update_site_option( 'active_sitewide_plugins', array( 'docspress/docspress.php' => time() ) );

        try {
            foreach ( array( 'upgraded' => true, 'fresh' => false ) as $fixture => $upgraded ) {
                $site = wpmu_create_blog( 'example.com', "/reader-polish-$fixture/", $fixture, 1 );
                if ( is_wp_error( $site ) ) {
                    throw new RuntimeException( $site->get_error_message() );
                }

                switch_to_blog( $site );
                try {
                    $article = docspress_doc( 'Comments Fixture Article' );
                    wp_update_post( array( 'ID' => $article, 'comment_status' => 'open' ) );
                    if ( $upgraded ) {
                        update_option( 'docspress_updated_caps', "Plugin: 2.6.0 WP: $wp_version" );
                    }
                    docspress_same( false, get_option( 'docspress_settings' ), 'the activation settings are absent on the subsite' );

                    DocsPress_Settings_Upgrade::migrate();
                    docspress()->add_role_caps();
                    docspress_same( $upgraded, DocsPress_Help_Center_View::shows_comments( get_post( $article ) ), "$fixture subsite comments" );
                    docspress_same( false, get_option( 'docspress_v3_single' ), 'no display preference is written' );
                } finally {
                    restore_current_blog();
                }
            }
        } finally {
            update_site_option( 'active_sitewide_plugins', $plugins );
        }
    }
);

docspress_test(
    'the manager permanently deletes selected documentation and its descendants without deadlocking',
    function () {
        docspress_same( 0, EMPTY_TRASH_DAYS, 'WordPress permanently deletes trashed posts in this fixture' );
        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            $root = docspress_doc( 'Permanent Manager Manual' );
            $collection = docspress_doc( 'Permanent Manager Collection', $root );
            $article = docspress_doc( 'Permanent Manager Article', $collection );
            docspress_single_setting( $root );

            list( $status, $data ) = docspress_rest( 'POST', '/trash', array( 'ids' => array( $root ) ), 1 );
            docspress_same( 200, $status, 'the manager can finish the delete' );
            docspress_same( array( $article, $collection, $root ), $data['ids'] ?? null, 'the manager reports all three deletions' );
            docspress_same( null, get_post( $root ), 'the selected documentation is deleted' );
            docspress_same( null, get_post( $collection ), 'the collection is deleted' );
            docspress_same( null, get_post( $article ), 'the article is deleted' );
            docspress_same( 0, DocsPress_Single_Documentation::id(), 'the mode is disabled' );
        }
    }
);

docspress_test(
    'default multisite deactivation restores opted-in sites and leaves untouched sites alone',
    function () {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        docspress_assert( is_multisite(), 'the fixture has a network' );
        $plugin = 'docspress/docspress.php';
        $site_id = wpmu_create_blog( 'example.com', '/legacy-fixture/', 'Legacy Fixture', 1 );
        if ( is_wp_error( $site_id ) ) {
            throw new RuntimeException( $site_id->get_error_message() );
        }

        switch_to_blog( $site_id );
        try {
            $legacy = docspress_doc( 'Untouched Multisite Manual' );
            $legacy_collection = docspress_doc( 'Untouched Multisite Collection', $legacy );
            $settings = get_option( 'docspress_v3_settings' );
        } finally {
            restore_current_blog();
        }

        $root = docspress_doc( 'Multisite Rollback Manual' );
        $collection = docspress_doc( 'Multisite Rollback Collection', $root );
        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            update_option( 'active_plugins', array( $plugin ) );
            update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );
            docspress_single_setting( $root );
            docspress_same( 0, wp_get_post_parent_id( $collection ), 'the selected collection is flat before deactivation' );

            deactivate_plugins( $plugin );
            deactivate_plugins( $plugin );
            docspress_assert( ! is_plugin_active( $plugin ), 'core removes both activations' );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'deactivation restores the selected collection' );
            docspress_same( array(), get_post_meta( $collection, '_docspress_previous_parent' ), 'restore records are cleared' );
            docspress_same( $root, DocsPress_Single_Documentation::id(), 'the selection is kept for reactivation' );

            switch_to_blog( $site_id );
            try {
                docspress_same( $legacy, wp_get_post_parent_id( $legacy_collection ), 'the site with no opt-in keeps its hierarchy' );
                docspress_same( $settings, get_option( 'docspress_v3_settings' ), 'the site with no opt-in keeps its settings' );
            } finally {
                restore_current_blog();
            }
        }
        docspress_single_setting( 0 );
    }
);

docspress_test(
    'aborted network deactivation rolls back the layout of sites already restored',
    function () {
        $plugin = 'docspress/docspress.php';
        $site = wpmu_create_blog( 'example.com', '/locked-fixture/', 'Locked Fixture', 1 );
        docspress_assert( ! is_wp_error( $site ), 'the locked fixture site exists' );
        $root = docspress_doc( 'Network Deactivation Manual' );
        $collection = docspress_doc( 'Network Deactivation Collection', $root );
        docspress_single_setting( $root );
        update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );

        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        switch_to_blog( $site );
        try {
            $second_root = docspress_doc( 'Locked Manual' );
            $second_collection = docspress_doc( 'Locked Collection', $second_root );
            docspress_single_setting( $second_root );
            $token = DocsPress_Lock::acquire( $lock );
        } finally {
            restore_current_blog();
        }

        $handler = static fn () => static function ( $message ) {
            throw new RuntimeException( $message );
        };
        add_filter( 'wp_die_handler', $handler );
        try {
            try {
                deactivate_plugins( $plugin, false, true );
                docspress_assert( false, 'deactivation rejects the locked site' );
            } catch ( RuntimeException $error ) {
                docspress_assert( str_contains( $error->getMessage(), 'Some collections could not be moved' ), 'the lock aborts deactivation' );
            }

            docspress_assert( is_plugin_active_for_network( $plugin ), 'DocsPress stays active on the network' );
            docspress_same( 0, wp_get_post_parent_id( $collection ), 'the first site keeps its short URLs' );
            docspress_same( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the first site keeps its restore record' );
        } finally {
            remove_filter( 'wp_die_handler', $handler );
            switch_to_blog( $site );
            try {
                docspress_same( 0, wp_get_post_parent_id( $second_collection ), 'the locked site stays flat' );
                DocsPress_Lock::release( $lock, '% ' . $token );
                docspress_single_setting( 0 );
            } finally {
                restore_current_blog();
            }
            deactivate_plugins( $plugin, false, true );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'deactivation restores the first site when retried' );
            docspress_single_setting( 0 );
        }
    }
);

docspress_test(
    'a failed option write rolls back on the originating site at shutdown',
    function () {
        global $wpdb;

        $legacy = wpmu_create_blog( 'example.com', '/rollback-legacy/', 'Rollback Legacy', 1 );
        $opted_in = wpmu_create_blog( 'example.com', '/rollback-opted-in/', 'Rollback Opt In', 1 );
        switch_to_blog( $legacy );
        try {
            $root = docspress_doc( 'Legacy Manual' );
            docspress_doc( 'Legacy Other Post' );
            $collection = docspress_doc( 'Legacy Collection', $root );
            $slug = get_post_field( 'post_name', $collection );

            switch_to_blog( $opted_in );
            try {
                docspress_doc( 'Other Post' );
                $selected = docspress_doc( 'Selected Manual' );
                $moved = docspress_doc( 'Selected Collection', $selected );
                docspress_same( $collection, $moved, 'both sites have a post with the same ID' );
                update_option( 'docspress_v3_settings', array( 'docs_slug' => 'docs' ) );
                $options = $wpdb->options;
                $reject = static fn ( $query ) => str_starts_with( $query, "UPDATE `$options`" ) && str_contains( $query, "'docspress_v3_settings'" )
                    ? "UPDATE $options SET option_value = option_value WHERE 1 = 0"
                    : $query;
                add_filter( 'query', $reject );
                try {
                    docspress_same( false, update_option( 'docspress_v3_settings', array( 'single_documentation_id' => $selected ) ), 'the database rejects the option write' );
                    docspress_same( 0, wp_get_post_parent_id( $moved ), 'the pending layout was applied' );
                } finally {
                    remove_filter( 'query', $reject );
                }
            } finally {
                restore_current_blog();
            }

            do_action( 'shutdown' );
            docspress_same( $legacy, get_current_blog_id(), 'shutdown leaves the caller on its original site' );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'the legacy site keeps its parent' );
            docspress_same( $slug, get_post_field( 'post_name', $collection ), 'the legacy site keeps its slug' );

            switch_to_blog( $opted_in );
            try {
                docspress_same( $selected, wp_get_post_parent_id( $moved ), 'the moved collection goes back to its original parent' );
                docspress_same( array(), get_post_meta( $moved, '_docspress_previous_parent' ), 'the rollback removes its restore record' );
            } finally {
                restore_current_blog();
            }
        } finally {
            restore_current_blog();
        }
    }
);

function docspress_network_layout_fixture( $name ) {
    $site = wpmu_create_blog( 'example.com', "/single-docs-hardening-$name/", $name, 1 );
    if ( is_wp_error( $site ) ) {
        throw new RuntimeException( $site->get_error_message() );
    }

    switch_to_blog( $site );
    try {
        $root = docspress_doc( "$name Manual" );
        $collection = docspress_doc( "$name Collection", $root );
        docspress_single_setting( $root );
        return array( $site, $root, $collection );
    } finally {
        restore_current_blog();
    }
}

function docspress_renamed_free_fixture() {
    $plugin = 'docspress-renamed/docspress.php';
    wp_mkdir_p( dirname( WP_PLUGIN_DIR . '/' . $plugin ) );
    if ( ! copy( WP_PLUGIN_DIR . '/docspress/docspress.php', WP_PLUGIN_DIR . '/' . $plugin ) ) {
        throw new RuntimeException( 'Could not copy the Free entry point.' );
    }
    require_once WP_PLUGIN_DIR . '/' . $plugin;
    return $plugin;
}

docspress_test(
    'network deactivation leaves a renamed site copy flat until it is deactivated too',
    function () {
        $network = 'docspress/docspress.php';
        $renamed = docspress_renamed_free_fixture();
        $other = 'another-plugin/docspress.php';
        wp_mkdir_p( dirname( WP_PLUGIN_DIR . '/' . $other ) );
        file_put_contents( WP_PLUGIN_DIR . '/' . $other, "<?php\n/*\nPlugin Name: DocsPress\nAuthor URI: https://example.test\n*/\n" );
        list( $site, $root, $collection ) = docspress_network_layout_fixture( 'renamed-free' );
        update_site_option( 'active_sitewide_plugins', array( $network => time() ) );
        switch_to_blog( $site );
        try {
            update_option( 'active_plugins', array( $renamed, $other ) );
            $permalink = get_permalink( $collection );
        } finally {
            restore_current_blog();
        }

        deactivate_plugins( $network, false, true );
        switch_to_blog( $site );
        try {
            docspress_assert( is_plugin_active( $renamed ), 'the renamed copy remains active' );
            docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection stays flat with renamed Free active' );
            docspress_same( $permalink, get_permalink( $collection ), 'the collection keeps its permalink' );

            deactivate_plugins( $renamed, false, false );
            docspress_assert( is_plugin_active( $other ), 'the unrelated plugin remains active' );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'the last DocsPress deactivation restores the collection' );
        } finally {
            restore_current_blog();
        }
    }
);

docspress_test(
    'network deactivation respects the effective site activation list',
    function () {
        $plugin = 'docspress/docspress.php';
        list( $site, $root, $collection ) = docspress_network_layout_fixture( 'filtered-site-activation' );
        update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );
        switch_to_blog( $site );
        try {
            $permalink = get_permalink( $collection );
        } finally {
            restore_current_blog();
        }

        $activate_here = static fn ( $plugins ) => $site === get_current_blog_id()
            ? array_merge( $plugins, array( $plugin ) )
            : $plugins;
        add_filter( 'option_active_plugins', $activate_here );
        try {
            deactivate_plugins( $plugin, false, true );
            switch_to_blog( $site );
            try {
                docspress_assert( is_plugin_active( $plugin ), 'Free remains active through the filter' );
                docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection stays flat with filtered Free active' );
                docspress_same( $permalink, get_permalink( $collection ), 'the original permalink stays in use' );
                docspress_same( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the restore record remains available' );
            } finally {
                restore_current_blog();
            }
        } finally {
            remove_filter( 'option_active_plugins', $activate_here );
        }
    }
);

docspress_test(
    'network deactivation keeps the hierarchy and activation on a failed site activation read',
    function () {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        list( $site, $root, $collection ) = docspress_network_layout_fixture( 'failed-activation-read' );
        update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );
        switch_to_blog( $site );
        try {
            update_option( 'active_plugins', array( $plugin ), false );
            $permalink = get_permalink( $collection );
            $options   = $wpdb->options;
        } finally {
            restore_current_blog();
        }

        $reads     = 0;
        $reject    = static function ( $query ) use ( $site, $options, &$reads ) {
            if ( $site === get_current_blog_id() && str_starts_with( $query, 'SELECT option_value FROM ' ) && str_contains( $query, $options ) && str_contains( $query, "'active_plugins'" ) ) {
                ++$reads;
                return 'SELECT option_value FROM missing_activation_options';
            }
            return $query;
        };
        $handler   = static fn () => static function ( $message ) {
            throw new RuntimeException( $message );
        };
        $blocked   = false;
        $previous  = $wpdb->suppress_errors( true );
        add_filter( 'query', $reject );
        add_filter( 'wp_die_handler', $handler );
        try {
            deactivate_plugins( $plugin, false, true );
        } catch ( RuntimeException $error ) {
            $blocked = str_contains( $error->getMessage(), 'Some collections could not be moved' );
        } finally {
            remove_filter( 'wp_die_handler', $handler );
            remove_filter( 'query', $reject );
            $wpdb->suppress_errors( $previous );
        }

        docspress_assert( $reads > 0, 'the database rejected the activation read' );
        docspress_assert( $blocked, 'WordPress is asked to retry' );
        docspress_assert( is_plugin_active_for_network( $plugin ), 'the network copy is still active after the failed read' );
        switch_to_blog( $site );
        try {
            docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection stays flat' );
            docspress_same( $permalink, get_permalink( $collection ), 'the permalink stays the same' );
            docspress_same( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the restore record is preserved' );
        } finally {
            restore_current_blog();
        }

        deactivate_plugins( $plugin, false, true );
        docspress_assert( ! is_plugin_active_for_network( $plugin ), 'ordinary retry deactivates the network copy' );
    }
);

docspress_test(
    'a site deactivation keeps its lock until the activation write commits',
    function () {
        $network = 'docspress/docspress.php';
        $renamed = docspress_renamed_free_fixture();
        list( $site, $root, $collection ) = docspress_network_layout_fixture( 'overlapping-deactivation' );
        update_site_option( 'active_sitewide_plugins', array( $network => time() ) );
        switch_to_blog( $site );
        try {
            update_option( 'active_plugins', array( $renamed ) );
            $blocked = false;
            $handler = static fn () => static function ( $message ) {
                throw new RuntimeException( $message );
            };
            $overlap = static function ( $plugins, $option ) use ( $network, &$blocked ) {
                if ( 'active_plugins' === $option ) {
                    try {
                        deactivate_plugins( $network, false, true );
                    } catch ( RuntimeException $error ) {
                        $blocked = str_contains( $error->getMessage(), 'Some collections could not be moved' );
                    }
                }
                return $plugins;
            };
            add_filter( 'wp_die_handler', $handler );
            add_filter( 'pre_update_option', $overlap, 10, 2 );
            try {
                deactivate_plugins( $renamed, false, false );
            } finally {
                remove_filter( 'pre_update_option', $overlap, 10 );
                remove_filter( 'wp_die_handler', $handler );
            }

            docspress_assert( $blocked, 'the competing network deactivation is refused before the site write commits' );
            docspress_assert( ! is_plugin_active( $renamed ), 'the site deactivation commits' );
            docspress_assert( is_plugin_active_for_network( $network ), 'network activation survives the refused write' );
            docspress_same( 0, wp_get_post_parent_id( $collection ), 'the collection stays flat while the network copy is active' );
            deactivate_plugins( $network, false, true );
            docspress_assert( ! is_plugin_active_for_network( $network ), 'ordinary network retry commits' );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'the retry restores the original parent' );
        } finally {
            restore_current_blog();
        }
    }
);

docspress_test(
    'the last deactivation uses committed activation data instead of a stale cache',
    function () {
        global $wpdb;

        $network = 'docspress/docspress.php';
        $renamed = docspress_renamed_free_fixture();
        list( $site, $root, $collection ) = docspress_network_layout_fixture( 'stale-activation-cache' );
        update_site_option( 'active_sitewide_plugins', array( $network => time() ) );
        switch_to_blog( $site );
        try {
            update_option( 'active_plugins', array( $renamed ) );
            docspress_assert( is_plugin_active_for_network( $network ), 'this request has cached the network activation' );
            // Commit the other scope directly, leaving this request's WordPress cache stale.
            $wpdb->update(
                $wpdb->sitemeta,
                array( 'meta_value' => maybe_serialize( array() ) ),
                array( 'site_id' => get_current_network_id(), 'meta_key' => 'active_sitewide_plugins' )
            );
            deactivate_plugins( $renamed, false, false );
            docspress_assert( ! is_plugin_active( $renamed ), 'the site deactivation commits' );
            docspress_same( $root, wp_get_post_parent_id( $collection ), 'the last deactivation restores the original parent' );
        } finally {
            wp_cache_delete( get_current_network_id() . ':active_sitewide_plugins', 'site-options' );
            restore_current_blog();
        }
    }
);

docspress_test(
    'network deactivation keeps the earlier site locked while later sites are processed',
    function () {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        list( $first, , $collection ) = docspress_network_layout_fixture( 'lease-first' );
        list( $second, , $second_collection ) = docspress_network_layout_fixture( 'lease-second' );
        list( $third ) = docspress_network_layout_fixture( 'lease-third' );
        update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );

        $competing_token = false;
        $attempted = false;
        $aged = false;
        $age = static function ( $id ) use ( $wpdb, $first, $second, $second_collection, $lock, &$aged ) {
            if ( $second !== get_current_blog_id() || $id !== $second_collection || $aged ) {
                return;
            }
            $aged = true;
            sleep( 1 );
            $options = $wpdb->get_blog_prefix( $first ) . 'options';
            $value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM $options WHERE option_name = %s", $lock ) );
            $wpdb->update( $options, array( 'option_value' => '1 ' . explode( ' ', $value, 2 )[1] ), array( 'option_name' => $lock ) );
        };
        $attempt = static function ( $site ) use ( $wpdb, $first, $third, $lock, $collection, &$competing_token, &$attempted, &$aged ) {
            if ( $third !== $site || ! $aged || $attempted ) {
                return;
            }
            $attempted = true;
            switch_to_blog( $first );
            try {
                $competing_token = DocsPress_Lock::acquire( $lock, 1 );
                if ( $competing_token ) {
                    $wpdb->update( $wpdb->posts, array( 'post_name' => 'concurrent-network-edit' ), array( 'ID' => $collection ) );
                    clean_post_cache( $collection );
                    DocsPress_Lock::release( $lock, '% ' . $competing_token );
                }
            } finally {
                restore_current_blog();
            }
        };
        add_action( 'clean_post_cache', $age );
        add_action( 'switch_blog', $attempt );
        try {
            deactivate_plugins( $plugin, false, true );
            docspress_assert( $attempted, 'another writer tried to acquire the first site during deactivation' );
            docspress_same( false, $competing_token, 'the first site keeps its lock while later sites are processed' );
        } finally {
            remove_action( 'clean_post_cache', $age );
            remove_action( 'switch_blog', $attempt );
            do_action( 'shutdown' );
        }
    }
);

docspress_test(
    'blocked network deactivation preserves earlier sites even when rollback writes are rejected',
    function () {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        list( $first, $root, $collection ) = docspress_network_layout_fixture( 'rollback-first' );
        list( $second, $second_root, $second_collection ) = docspress_network_layout_fixture( 'rollback-second' );
        list( $third ) = docspress_network_layout_fixture( 'rollback-third' );
        update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );

        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        switch_to_blog( $third );
        $token = DocsPress_Lock::acquire( $lock );
        restore_current_blog();
        $postmeta = $wpdb->get_blog_prefix( $second ) . 'postmeta';
        $reject = static fn ( $query ) => str_starts_with( $query, "INSERT INTO `$postmeta`" ) && str_contains( $query, DocsPress_Single_Documentation::PREVIOUS_PARENT )
            ? ''
            : $query;
        $die = static fn () => static function ( $message ) {
            throw new RuntimeException( $message );
        };
        add_filter( 'query', $reject );
        add_filter( 'wp_die_handler', $die );
        try {
            try {
                deactivate_plugins( $plugin, false, true );
                docspress_assert( false, 'the third site blocks deactivation' );
            } catch ( RuntimeException $error ) {
                docspress_assert( str_contains( $error->getMessage(), 'could not be' ), 'deactivation reports a failure' );
            }

            docspress_assert( is_plugin_active_for_network( $plugin ), 'DocsPress stays active on the network' );
            switch_to_blog( $first );
            try {
                docspress_same( 0, wp_get_post_parent_id( $collection ), 'the first site remains flat' );
                docspress_same( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the first site retains its restore record' );
            } finally {
                restore_current_blog();
            }
            switch_to_blog( $second );
            try {
                docspress_same( 0, wp_get_post_parent_id( $second_collection ), 'the second site remains flat' );
                docspress_same( (string) $second_root, get_post_meta( $second_collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the second site retains its restore record' );
            } finally {
                restore_current_blog();
            }
        } finally {
            remove_filter( 'query', $reject );
            remove_filter( 'wp_die_handler', $die );
            switch_to_blog( $third );
            DocsPress_Lock::release( $lock, '% ' . $token );
            restore_current_blog();
            deactivate_plugins( $plugin, false, true );
        }
    }
);

docspress_test(
    'a rejected network activation list write rolls back the network deactivation',
    function () {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        list( $site, $root, $collection ) = docspress_network_layout_fixture( 'network-write' );
        update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );
        $table = $wpdb->sitemeta;
        $reject = static fn ( $query ) => str_starts_with( $query, "UPDATE `$table`" ) && str_contains( $query, "'active_sitewide_plugins'" )
            ? "UPDATE $table SET meta_value = meta_value WHERE 1 = 0"
            : $query;
        add_filter( 'query', $reject );
        try {
            deactivate_plugins( $plugin, false, true );
        } finally {
            remove_filter( 'query', $reject );
        }
        try {
            do_action( 'shutdown' );
            docspress_assert( is_plugin_active_for_network( $plugin ), 'the database rejection leaves the plugin active' );
            switch_to_blog( $site );
            try {
                docspress_same( 0, wp_get_post_parent_id( $collection ), 'the active plugin keeps flat URLs' );
                docspress_same( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the restore record survives the rejected activation write' );
            } finally {
                restore_current_blog();
            }
        } finally {
            deactivate_plugins( $plugin, false, true );
        }
    }
);

docspress_test(
    'network rollback keeps the original parent when the database rejects recreating the record',
    function () {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        list( $site, $root, $collection ) = docspress_network_layout_fixture( 'network-restore-record' );
        update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );
        $activation = $wpdb->sitemeta;
        $postmeta = $wpdb->get_blog_prefix( $site ) . 'postmeta';
        $reject = static function ( $sql ) use ( $activation, $postmeta ) {
            if ( str_starts_with( $sql, "UPDATE `$activation`" ) && str_contains( $sql, "'active_sitewide_plugins'" ) ) {
                return "UPDATE $activation SET meta_value = meta_value WHERE 1 = 0";
            }
            if ( str_starts_with( $sql, "INSERT INTO `$postmeta`" ) && str_contains( $sql, DocsPress_Single_Documentation::PREVIOUS_PARENT ) ) {
                return '';
            }
            return $sql;
        };
        $die = static fn () => static function ( $message ) {
            throw new RuntimeException( $message );
        };
        add_filter( 'query', $reject );
        add_filter( 'wp_die_handler', $die );
        try {
            deactivate_plugins( $plugin, false, true );
            do_action( 'shutdown' );
        } catch ( RuntimeException $error ) {
            docspress_assert( false, $error->getMessage() );
        } finally {
            remove_filter( 'query', $reject );
            remove_filter( 'wp_die_handler', $die );
        }

        try {
            docspress_assert( is_plugin_active_for_network( $plugin ), 'DocsPress stays active when the activation list write fails' );
            switch_to_blog( $site );
            try {
                docspress_same( 0, wp_get_post_parent_id( $collection ), 'rollback restores the flat layout' );
                docspress_same( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'rollback retains the original parent without recreating the record' );
                docspress_single_setting( 0 );
                docspress_same( $root, wp_get_post_parent_id( $collection ), 'turning off the mode restores the original parent' );
            } finally {
                restore_current_blog();
            }
        } finally {
            deactivate_plugins( $plugin, false, true );
        }
    }
);
