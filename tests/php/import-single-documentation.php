<?php
/**
 * Import documentation exported with Single documentation on through the standard WordPress WXR importer.
 *
 * @package docspress
 */

// phpcs:disable

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/export.php';
define( 'WP_LOAD_IMPORTERS', true );
require_once '/wordpress/wp-content/plugins/wordpress-importer/wordpress-importer.php';

docspress_test(
    'WXR import keeps collections in their documentation when Single documentation was on',
    function () {
        wp_set_current_user( 1 );
        $taken         = docspress_doc( 'Setup' );
        $early         = docspress_doc( 'Created before its documentation' );
        $trashed       = docspress_doc( 'Trashed collection' );
        $orphan        = docspress_doc( 'Collection of a missing documentation' );
        $documentation = docspress_doc( 'Moved manual' );
        wp_update_post( array( 'ID' => $early, 'post_parent' => $documentation, 'post_name' => 'trash-guide' ) );
        wp_update_post( array( 'ID' => $trashed, 'post_parent' => $documentation, 'post_name' => 'guides' ) );
        $guides        = docspress_doc( 'Guides' );
        $trash_guide   = docspress_doc( 'Trash guide' );
        $collection    = docspress_doc( 'Set it up', $documentation, 3 );
        wp_update_post( array( 'ID' => $collection, 'post_name' => 'setup' ) );
        $article       = docspress_doc( 'First steps', $collection );
        $second        = docspress_doc( 'Reference', $documentation, 4 );
        docspress_same( 'setup', get_post_field( 'post_name', $collection ), 'the collection has its own slug inside the documentation' );
        docspress_single_setting( $documentation );
        docspress_same( 0, (int) get_post_field( 'post_parent', $collection ), 'Single documentation stores the collection at the root' );

        docspress_same( 'trash-guide-2', get_post_field( 'post_name', $early ), 'the root slug was taken' );
        wp_trash_post( $trashed );
        add_post_meta( $orphan, '_docspress_previous_parent', '99999999' );

        $file = wp_tempnam( 'docspress-single.xml' );
        ob_start();
        export_wp( array( 'content' => 'docs' ) );
        file_put_contents( $file, ob_get_clean() );

        docspress_single_setting( 0 );
        foreach ( array( $article, $collection, $second, $early, $trashed, $orphan, $guides, $trash_guide, $documentation ) as $id ) {
            wp_delete_post( $id, true );
        }
        $unrelated = wp_insert_post( array( 'import_id' => $documentation, 'post_type' => 'docs', 'post_status' => 'publish', 'post_title' => 'Unrelated local manual' ) );
        docspress_same( $documentation, $unrelated, 'another documentation uses the source ID on the destination' );

        $import = static function () use ( $file ) {
            $importer = new WP_Import();
            $importer->fetch_attachments = false;
            ob_start();
            try {
                $importer->import( $file );
            } finally {
                ob_end_clean();
            }
            return $importer->processed_posts;
        };
        $records = static fn ( $id ) => array( get_post_meta( $id, '_docspress_previous_parent', false ), get_post_meta( $id, '_docspress_previous_slug', false ) );

        try {
            $ids = $import();
            docspress_same( $ids[ $documentation ], (int) get_post_field( 'post_parent', $ids[ $collection ] ), 'the collection stays in the imported documentation' );
            docspress_same( $ids[ $documentation ], (int) get_post_field( 'post_parent', $ids[ $second ] ), 'the other collection stays in the imported documentation' );
            docspress_same( $ids[ $collection ], (int) get_post_field( 'post_parent', $ids[ $article ] ), 'the article stays in its collection' );
            docspress_same( 'setup', get_post_field( 'post_name', $ids[ $collection ] ), 'the collection gets its nested slug back' );
            docspress_same( array( array(), array() ), $records( $ids[ $collection ] ), 'no reference to the source site remains' );
            docspress_same( array( $ids[ $documentation ], 'trash-guide' ), array( (int) get_post_field( 'post_parent', $ids[ $early ] ), get_post_field( 'post_name', $ids[ $early ] ) ), 'a collection older than its documentation keeps its place and slug' );
            docspress_same( 'trash-guide', get_post_field( 'post_name', $ids[ $trash_guide ] ), 'another documentation keeps its slug' );
            wp_untrash_post( $ids[ $trashed ] );
            docspress_same( array( $ids[ $documentation ], 'guides' ), array( (int) get_post_field( 'post_parent', $ids[ $trashed ] ), get_post_field( 'post_name', $ids[ $trashed ] ) ), 'a collection restored from the trash gets its nested slug' );
            docspress_same( array( 0, array( array(), array() ) ), array( (int) get_post_field( 'post_parent', $ids[ $orphan ] ), $records( $ids[ $orphan ] ) ), 'a collection whose documentation is not in the file never points to a local post' );

            docspress_single_setting( $ids[ $documentation ] );
            wp_delete_post( $ids[ $collection ], true );
            $again = $import();
            docspress_same( $ids[ $documentation ], $again[ $documentation ], 'the second import matches the documentation' );
            docspress_same( 0, (int) get_post_field( 'post_parent', $again[ $collection ] ), 'a collection imported into the selected documentation is stored at the root' );
            docspress_same( array( array( (string) $ids[ $documentation ] ), array( 'setup' ) ), $records( $again[ $collection ] ), 'the collection belongs to the selected documentation' );
            docspress_same( array( array( (string) $ids[ $documentation ] ), array() ), $records( $again[ $second ] ), 'a collection that was not deleted keeps its record' );
        } finally {
            docspress_single_setting( 0 );
            unlink( $file );
            wp_set_current_user( 0 );
        }
    }
);
