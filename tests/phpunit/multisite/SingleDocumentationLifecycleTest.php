<?php
/**
 * Single documentation on multisite with permanent trash enabled.
 *
 * @package docspress
 */

// phpcs:disable

class SingleDocumentationLifecycleTest extends DocsPress_TestCase {
    public function set_up() {
        parent::set_up();

        // The tests decide where DocsPress is active. A leftover activation on the main site keeps its layout applied.
        update_option( 'active_plugins', array() );
    }

    public static function tear_down_after_class() {
        foreach ( array( 'docspress-renamed', 'another-plugin' ) as $fixture ) {
            unlink( WP_PLUGIN_DIR . "/$fixture/docspress.php" );
            rmdir( WP_PLUGIN_DIR . "/$fixture" );
        }
        parent::tear_down_after_class();
    }

    public function test_network_activation_creates_the_docs_page_and_schedules_rewrites_on_each_site() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $plugin                 = 'docspress/docspress.php';
        $site                   = wpmu_create_blog( 'example.com', '/network-activation/', 'Network Activation', 1 );
        $this->assertTrue( ! is_wp_error( $site ), 'the activation fixture site exists' );
        $network = get_site_option( 'active_sitewide_plugins', array() );

        try {
            $main = get_current_blog_id();
            $this->assertSame( null, activate_plugin( $plugin, '', true ), 'WordPress network-activates Free' );
            $this->assertSame( $main, get_current_blog_id(), 'activation returns to the original site' );

            switch_to_blog( $site );
            try {
                $page = (int) ( get_option( 'docspress_v3_settings', array() )['docs_page_id'] ?? 0 );
                $this->assertSame( 'page', get_post_type( $page ), 'the subsite has a Docs page' );
                $this->assertSame( 'docs', get_post_field( 'post_name', $page ), 'the subsite Docs page has the default slug' );
                $this->assertSame( 'pending', get_option( 'docspress_setup' ), 'the subsite schedules a rewrite flush on its next request' );
            } finally {
                restore_current_blog();
            }
        } finally {
            update_site_option( 'active_sitewide_plugins', $network );
        }
    }

    public function test_network_activated_2_6_0_keeps_comments_on_upgraded_subsites_only() {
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
                    $article = self::doc( 'Comments Fixture Article' );
                    wp_update_post( array( 'ID' => $article, 'comment_status' => 'open' ) );
                    if ( $upgraded ) {
                        update_option( 'docspress_updated_caps', "Plugin: 2.6.0 WP: $wp_version" );
                    }
                    $this->assertSame( false, get_option( 'docspress_settings' ), 'the activation settings are absent on the subsite' );

                    DocsPress_Settings_Upgrade::migrate();
                    docspress()->add_role_caps();
                    $this->assertSame( $upgraded, DocsPress_Help_Center_View::shows_comments( get_post( $article ) ), "$fixture subsite comments" );
                    $this->assertSame( false, get_option( 'docspress_v3_single' ), 'no display preference is written' );
                } finally {
                    restore_current_blog();
                }
            }
        } finally {
            update_site_option( 'active_sitewide_plugins', $plugins );
        }
    }

    public function test_the_manager_permanently_deletes_selected_documentation_and_its_descendants_without_deadlocking() {
        $this->assertSame( 0, (int) EMPTY_TRASH_DAYS, 'WordPress permanently deletes trashed posts in this fixture' );
        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            $root = self::doc( 'Permanent Manager Manual' );
            $collection = self::doc( 'Permanent Manager Collection', $root );
            $article = self::doc( 'Permanent Manager Article', $collection );
            self::single_setting( $root );

            list( $status, $data ) = self::rest( 'POST', '/trash', array( 'ids' => array( $root ) ), 1 );
            $this->assertSame( 200, $status, 'the manager can finish the delete' );
            $this->assertSame( array( $article, $collection, $root ), $data['ids'] ?? null, 'the manager reports all three deletions' );
            $this->assertSame( null, get_post( $root ), 'the selected documentation is deleted' );
            $this->assertSame( null, get_post( $collection ), 'the collection is deleted' );
            $this->assertSame( null, get_post( $article ), 'the article is deleted' );
            $this->assertSame( 0, DocsPress_Single_Documentation::id(), 'the mode is disabled' );
        }
    }

    public function test_default_multisite_deactivation_restores_opted_in_sites_and_leaves_untouched_sites_alone() {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $this->assertTrue( is_multisite(), 'the fixture has a network' );
        $plugin = 'docspress/docspress.php';
        $site_id = wpmu_create_blog( 'example.com', '/legacy-fixture/', 'Legacy Fixture', 1 );
        if ( is_wp_error( $site_id ) ) {
            throw new RuntimeException( $site_id->get_error_message() );
        }

        switch_to_blog( $site_id );
        try {
            $legacy = self::doc( 'Untouched Multisite Manual' );
            $legacy_collection = self::doc( 'Untouched Multisite Collection', $legacy );
            $settings = get_option( 'docspress_v3_settings' );
        } finally {
            restore_current_blog();
        }

        $root = self::doc( 'Multisite Rollback Manual' );
        $collection = self::doc( 'Multisite Rollback Collection', $root );
        for ( $attempt = 0; $attempt < 2; ++$attempt ) {
            update_option( 'active_plugins', array( $plugin ) );
            update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );
            self::single_setting( $root );
            $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the selected collection is flat before deactivation' );

            deactivate_plugins( $plugin );
            deactivate_plugins( $plugin );
            $this->assertTrue( ! is_plugin_active( $plugin ), 'core removes both activations' );
            $this->assertSame( $root, wp_get_post_parent_id( $collection ), 'deactivation restores the selected collection' );
            $this->assertSame( array(), get_post_meta( $collection, '_docspress_previous_parent' ), 'restore records are cleared' );
            $this->assertSame( $root, DocsPress_Single_Documentation::id(), 'the selection is kept for reactivation' );

            switch_to_blog( $site_id );
            try {
                $this->assertSame( $legacy, wp_get_post_parent_id( $legacy_collection ), 'the site with no opt-in keeps its hierarchy' );
                $this->assertSame( $settings, get_option( 'docspress_v3_settings' ), 'the site with no opt-in keeps its settings' );
            } finally {
                restore_current_blog();
            }
        }
        self::single_setting( 0 );
    }

    public function test_aborted_network_deactivation_rolls_back_the_layout_of_sites_already_restored() {
        $plugin = 'docspress/docspress.php';
        $site = wpmu_create_blog( 'example.com', '/locked-fixture/', 'Locked Fixture', 1 );
        $this->assertTrue( ! is_wp_error( $site ), 'the locked fixture site exists' );
        $root = self::doc( 'Network Deactivation Manual' );
        $collection = self::doc( 'Network Deactivation Collection', $root );
        self::single_setting( $root );
        update_site_option( 'active_sitewide_plugins', array( $plugin => time() ) );

        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        switch_to_blog( $site );
        try {
            $second_root = self::doc( 'Locked Manual' );
            $second_collection = self::doc( 'Locked Collection', $second_root );
            self::single_setting( $second_root );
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
                $this->assertTrue( false, 'deactivation rejects the locked site' );
            } catch ( RuntimeException $error ) {
                $this->assertTrue( str_contains( $error->getMessage(), 'Some collections could not be moved' ), 'the lock aborts deactivation' );
            }

            $this->assertTrue( is_plugin_active_for_network( $plugin ), 'DocsPress stays active on the network' );
            $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the first site keeps its short URLs' );
            $this->assertSame( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the first site keeps its restore record' );
        } finally {
            remove_filter( 'wp_die_handler', $handler );
            switch_to_blog( $site );
            try {
                $this->assertSame( 0, wp_get_post_parent_id( $second_collection ), 'the locked site stays flat' );
                DocsPress_Lock::release( $lock, '% ' . $token );
                self::single_setting( 0 );
            } finally {
                restore_current_blog();
            }
            deactivate_plugins( $plugin, false, true );
            $this->assertSame( $root, wp_get_post_parent_id( $collection ), 'deactivation restores the first site when retried' );
            self::single_setting( 0 );
        }
    }

    public function test_a_failed_option_write_rolls_back_on_the_originating_site_at_shutdown() {
        global $wpdb;

        $legacy = wpmu_create_blog( 'example.com', '/rollback-legacy/', 'Rollback Legacy', 1 );
        $opted_in = wpmu_create_blog( 'example.com', '/rollback-opted-in/', 'Rollback Opt In', 1 );
        switch_to_blog( $legacy );
        try {
            $root = self::doc( 'Legacy Manual' );
            self::doc( 'Legacy Other Post' );
            $collection = self::doc( 'Legacy Collection', $root );
            $slug = get_post_field( 'post_name', $collection );

            switch_to_blog( $opted_in );
            try {
                self::doc( 'Other Post' );
                $selected = self::doc( 'Selected Manual' );
                $moved = self::doc( 'Selected Collection', $selected );
                $this->assertSame( $collection, $moved, 'both sites have a post with the same ID' );
                update_option( 'docspress_v3_settings', array( 'docs_slug' => 'docs' ) );
                $options = $wpdb->options;
                $reject = static fn ( $query ) => str_starts_with( $query, "UPDATE `$options`" ) && str_contains( $query, "'docspress_v3_settings'" )
                    ? "UPDATE $options SET option_value = option_value WHERE 1 = 0"
                    : $query;
                add_filter( 'query', $reject );
                try {
                    $this->assertSame( false, update_option( 'docspress_v3_settings', array( 'single_documentation_id' => $selected ) ), 'the database rejects the option write' );
                    $this->assertSame( 0, wp_get_post_parent_id( $moved ), 'the pending layout was applied' );
                } finally {
                    remove_filter( 'query', $reject );
                }
            } finally {
                restore_current_blog();
            }

            do_action( 'shutdown' );
            $this->assertSame( $legacy, get_current_blog_id(), 'shutdown leaves the caller on its original site' );
            $this->assertSame( $root, wp_get_post_parent_id( $collection ), 'the legacy site keeps its parent' );
            $this->assertSame( $slug, get_post_field( 'post_name', $collection ), 'the legacy site keeps its slug' );

            switch_to_blog( $opted_in );
            try {
                $this->assertSame( $selected, wp_get_post_parent_id( $moved ), 'the moved collection goes back to its original parent' );
                $this->assertSame( array(), get_post_meta( $moved, '_docspress_previous_parent' ), 'the rollback removes its restore record' );
            } finally {
                restore_current_blog();
            }
        } finally {
            restore_current_blog();
        }
    }

    private static function network_layout_fixture( $name ) {
        $site = wpmu_create_blog( 'example.com', "/single-docs-hardening-$name/", $name, 1 );
        if ( is_wp_error( $site ) ) {
            throw new RuntimeException( $site->get_error_message() );
        }

        switch_to_blog( $site );
        try {
            $root = self::doc( "$name Manual" );
            $collection = self::doc( "$name Collection", $root );
            self::single_setting( $root );
            return array( $site, $root, $collection );
        } finally {
            restore_current_blog();
        }
    }

    private static function renamed_free_fixture() {
        $plugin = 'docspress-renamed/docspress.php';
        wp_mkdir_p( dirname( WP_PLUGIN_DIR . '/' . $plugin ) );
        if ( ! copy( WP_PLUGIN_DIR . '/docspress/docspress.php', WP_PLUGIN_DIR . '/' . $plugin ) ) {
            throw new RuntimeException( 'Could not copy the Free entry point.' );
        }
        require WP_PLUGIN_DIR . '/' . $plugin; // The test case drops the hooks of the previous test.
        return $plugin;
    }

    public function test_network_deactivation_leaves_a_renamed_site_copy_flat_until_it_is_deactivated_too() {
        $network = 'docspress/docspress.php';
        $renamed = self::renamed_free_fixture();
        $other = 'another-plugin/docspress.php';
        wp_mkdir_p( dirname( WP_PLUGIN_DIR . '/' . $other ) );
        file_put_contents( WP_PLUGIN_DIR . '/' . $other, "<?php\n/*\nPlugin Name: DocsPress\nAuthor URI: https://example.test\n*/\n" );
        list( $site, $root, $collection ) = self::network_layout_fixture( 'renamed-free' );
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
            $this->assertTrue( is_plugin_active( $renamed ), 'the renamed copy remains active' );
            $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection stays flat with renamed Free active' );
            $this->assertSame( $permalink, get_permalink( $collection ), 'the collection keeps its permalink' );

            deactivate_plugins( $renamed, false, false );
            $this->assertTrue( is_plugin_active( $other ), 'the unrelated plugin remains active' );
            $this->assertSame( $root, wp_get_post_parent_id( $collection ), 'the last DocsPress deactivation restores the collection' );
        } finally {
            restore_current_blog();
        }
    }

    public function test_network_deactivation_respects_the_effective_site_activation_list() {
        $plugin = 'docspress/docspress.php';
        list( $site, $root, $collection ) = self::network_layout_fixture( 'filtered-site-activation' );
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
                $this->assertTrue( is_plugin_active( $plugin ), 'Free remains active through the filter' );
                $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection stays flat with filtered Free active' );
                $this->assertSame( $permalink, get_permalink( $collection ), 'the original permalink stays in use' );
                $this->assertSame( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the restore record remains available' );
            } finally {
                restore_current_blog();
            }
        } finally {
            remove_filter( 'option_active_plugins', $activate_here );
        }
    }

    public function test_network_deactivation_keeps_the_hierarchy_and_activation_on_a_failed_site_activation_read() {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        list( $site, $root, $collection ) = self::network_layout_fixture( 'failed-activation-read' );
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

        $this->assertTrue( $reads > 0, 'the database rejected the activation read' );
        $this->assertTrue( $blocked, 'WordPress is asked to retry' );
        $this->assertTrue( is_plugin_active_for_network( $plugin ), 'the network copy is still active after the failed read' );
        switch_to_blog( $site );
        try {
            $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection stays flat' );
            $this->assertSame( $permalink, get_permalink( $collection ), 'the permalink stays the same' );
            $this->assertSame( (string) $root, get_post_meta( $collection, '_docspress_previous_parent', true ), 'the restore record is preserved' );
        } finally {
            restore_current_blog();
        }

        deactivate_plugins( $plugin, false, true );
        $this->assertTrue( ! is_plugin_active_for_network( $plugin ), 'ordinary retry deactivates the network copy' );
    }

    public function test_a_site_deactivation_keeps_its_lock_until_the_activation_write_commits() {
        $network = 'docspress/docspress.php';
        $renamed = self::renamed_free_fixture();
        list( $site, $root, $collection ) = self::network_layout_fixture( 'overlapping-deactivation' );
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

            $this->assertTrue( $blocked, 'the competing network deactivation is refused before the site write commits' );
            $this->assertTrue( ! is_plugin_active( $renamed ), 'the site deactivation commits' );
            $this->assertTrue( is_plugin_active_for_network( $network ), 'network activation survives the refused write' );
            $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the collection stays flat while the network copy is active' );
            deactivate_plugins( $network, false, true );
            $this->assertTrue( ! is_plugin_active_for_network( $network ), 'ordinary network retry commits' );
            $this->assertSame( $root, wp_get_post_parent_id( $collection ), 'the retry restores the original parent' );
        } finally {
            restore_current_blog();
        }
    }

    public function test_the_last_deactivation_uses_committed_activation_data_instead_of_a_stale_cache() {
        global $wpdb;

        $network = 'docspress/docspress.php';
        $renamed = self::renamed_free_fixture();
        list( $site, $root, $collection ) = self::network_layout_fixture( 'stale-activation-cache' );
        update_site_option( 'active_sitewide_plugins', array( $network => time() ) );
        switch_to_blog( $site );
        try {
            update_option( 'active_plugins', array( $renamed ) );
            $this->assertTrue( is_plugin_active_for_network( $network ), 'this request has cached the network activation' );
            // Commit the other scope directly, leaving this request's WordPress cache stale.
            $wpdb->update(
                $wpdb->sitemeta,
                array( 'meta_value' => maybe_serialize( array() ) ),
                array( 'site_id' => get_current_network_id(), 'meta_key' => 'active_sitewide_plugins' )
            );
            deactivate_plugins( $renamed, false, false );
            $this->assertTrue( ! is_plugin_active( $renamed ), 'the site deactivation commits' );
            $this->assertSame( $root, wp_get_post_parent_id( $collection ), 'the last deactivation restores the original parent' );
        } finally {
            wp_cache_delete( get_current_network_id() . ':active_sitewide_plugins', 'site-options' );
            restore_current_blog();
        }
    }

    public function test_network_deactivation_keeps_the_earlier_site_locked_while_later_sites_are_processed() {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        $lock = DocsPress_Lock::DOCS_WRITE_OPTION;
        list( $first, , $collection ) = self::network_layout_fixture( 'lease-first' );
        list( $second, , $second_collection ) = self::network_layout_fixture( 'lease-second' );
        list( $third ) = self::network_layout_fixture( 'lease-third' );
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
            $this->assertTrue( $attempted, 'another writer tried to acquire the first site during deactivation' );
            $this->assertSame( false, $competing_token, 'the first site keeps its lock while later sites are processed' );
        } finally {
            remove_action( 'clean_post_cache', $age );
            remove_action( 'switch_blog', $attempt );
            do_action( 'shutdown' );
        }
    }

    public function test_blocked_network_deactivation_preserves_earlier_sites_even_when_rollback_writes_are_rejected() {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        list( $first, $root, $collection ) = self::network_layout_fixture( 'rollback-first' );
        list( $second, $second_root, $second_collection ) = self::network_layout_fixture( 'rollback-second' );
        list( $third ) = self::network_layout_fixture( 'rollback-third' );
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
                $this->assertTrue( false, 'the third site blocks deactivation' );
            } catch ( RuntimeException $error ) {
                $this->assertTrue( str_contains( $error->getMessage(), 'could not be' ), 'deactivation reports a failure' );
            }

            $this->assertTrue( is_plugin_active_for_network( $plugin ), 'DocsPress stays active on the network' );
            switch_to_blog( $first );
            try {
                $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the first site remains flat' );
                $this->assertSame( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the first site retains its restore record' );
            } finally {
                restore_current_blog();
            }
            switch_to_blog( $second );
            try {
                $this->assertSame( 0, wp_get_post_parent_id( $second_collection ), 'the second site remains flat' );
                $this->assertSame( (string) $second_root, get_post_meta( $second_collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the second site retains its restore record' );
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

    public function test_a_rejected_network_activation_list_write_rolls_back_the_network_deactivation() {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        list( $site, $root, $collection ) = self::network_layout_fixture( 'network-write' );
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
            $this->assertTrue( is_plugin_active_for_network( $plugin ), 'the database rejection leaves the plugin active' );
            switch_to_blog( $site );
            try {
                $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'the active plugin keeps flat URLs' );
                $this->assertSame( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the restore record survives the rejected activation write' );
            } finally {
                restore_current_blog();
            }
        } finally {
            deactivate_plugins( $plugin, false, true );
        }
    }

    public function test_network_rollback_keeps_the_original_parent_when_the_database_rejects_recreating_the_record() {
        global $wpdb;

        $plugin = 'docspress/docspress.php';
        list( $site, $root, $collection ) = self::network_layout_fixture( 'network-restore-record' );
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
            $this->assertTrue( false, $error->getMessage() );
        } finally {
            remove_filter( 'query', $reject );
            remove_filter( 'wp_die_handler', $die );
        }

        try {
            $this->assertTrue( is_plugin_active_for_network( $plugin ), 'DocsPress stays active when the activation list write fails' );
            switch_to_blog( $site );
            try {
                $this->assertSame( 0, wp_get_post_parent_id( $collection ), 'rollback restores the flat layout' );
                $this->assertSame( (string) $root, get_post_meta( $collection, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'rollback retains the original parent without recreating the record' );
                self::single_setting( 0 );
                $this->assertSame( $root, wp_get_post_parent_id( $collection ), 'turning off the mode restores the original parent' );
            } finally {
                restore_current_blog();
            }
        } finally {
            deactivate_plugins( $plugin, false, true );
        }
    }
}
