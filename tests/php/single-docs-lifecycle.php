<?php
/**
 * Single documentation on multisite with permanent trash enabled.
 *
 * @package docspress
 */

// phpcs:disable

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
