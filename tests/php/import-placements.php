<?php
/**
 * Import DocsPress placements through the standard WordPress WXR importer.
 *
 * @package docspress
 */

// phpcs:disable

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-admin/includes/export.php';
define( 'WP_LOAD_IMPORTERS', true );
require_once '/wordpress/wp-content/plugins/wordpress-importer/wordpress-importer.php';

docspress_test(
    'WXR import maps shared placements to local article IDs without overwriting existing placements',
    function () {
        wp_set_current_user( 1 );
        $root       = docspress_doc( 'Imported manual' );
        $collection = docspress_doc( 'Imported collection', $root );
        $placement  = wp_insert_post(
            array(
                'post_type'   => 'docspress_item',
                'post_status' => 'publish',
                'post_title'  => 'Imported placement',
                'post_parent' => $collection,
                'menu_order'  => 7,
                'meta_input'  => array( 'docspress_item_kind' => 'shared' ),
            )
        );
        $missing = wp_insert_post(
            array(
                'post_type'   => 'docspress_item',
                'post_status' => 'publish',
                'post_title'  => 'Unmapped placement',
                'post_parent' => $collection,
                'meta_input'  => array(
                    'docspress_item_kind' => 'shared',
                    'docspress_article'   => 99999999,
                ),
            )
        );
        $article = docspress_doc( 'Imported shared article' );
        add_post_meta( $article, 'docspress_shared', '1' );
        add_post_meta( $placement, 'docspress_article', $article );

        $file = wp_tempnam( 'docspress-placements.xml' );
        ob_start();
        export_wp();
        file_put_contents( $file, ob_get_clean() );

        wp_delete_post( $placement, true );
        wp_delete_post( $missing, true );
        wp_delete_post( $collection, true );
        wp_delete_post( $root, true );
        wp_update_post( array( 'ID' => $article, 'post_title' => 'Unrelated local shared article' ) );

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

        try {
            $ids = $import();
            $destination_article = $ids[ $article ];
            $destination_placement = $ids[ $placement ];
            docspress_assert( $destination_article !== $article, 'the source article ID is occupied on the destination' );
            docspress_same( (string) $destination_article, get_post_meta( $destination_placement, 'docspress_article', true ), 'the placement points to the imported shared article' );
            docspress_same( '', get_post_meta( $ids[ $missing ], 'docspress_article', true ), 'an unmapped foreign article ID is not saved' );
            docspress_same( $ids[ $collection ], (int) get_post_field( 'post_parent', $destination_placement ), 'WordPress still maps the placement to its collection' );
            docspress_same( 7, (int) get_post_field( 'menu_order', $destination_placement ), 'the placement keeps its order' );

            update_post_meta( $destination_placement, 'docspress_article', $article );
            $second = $import();
            docspress_same( $destination_placement, $second[ $placement ], 'WordPress matches the existing placement during reimport' );
            docspress_same( array( (string) $article ), get_post_meta( $destination_placement, 'docspress_article', false ), 'reimport preserves the local placement target' );
        } finally {
            unlink( $file );
            wp_set_current_user( 0 );
        }
    }
);
