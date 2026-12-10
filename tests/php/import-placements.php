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
    'WXR import restores shared placements across files without overwriting existing placements',
    function () {
        global $wpdb;

        wp_set_current_user( 1 );
        $root       = docspress_doc( 'Imported manual' );
        $collection = docspress_doc( 'Imported collection', $root );
        $shared = static fn ( $order, $guid = '' ) => wp_insert_post(
            array(
                'post_type'   => 'docspress_item',
                'post_status' => 'publish',
                'post_parent' => $collection,
                'post_date'   => '2025-01-01 01:00:00',
                'guid'        => $guid,
                'menu_order'  => $order,
                'meta_input'  => array( 'docspress_item_kind' => 'shared' ),
            )
        );
        $placement = $shared( 7 );
        $sibling   = $shared( 8, home_url( "/?wxr-placement=8&label=guide's" ) );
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
        $other_article = docspress_doc( 'Another imported shared article' );
        add_post_meta( $article, 'docspress_shared', '1' );
        add_post_meta( $other_article, 'docspress_shared', '1' );
        add_post_meta( $placement, 'docspress_article', $article );
        add_post_meta( $placement, 'docspress_article', 99999999 );
        add_post_meta( $sibling, 'docspress_article', $other_article );
        $placement_guid = get_post_field( 'guid', $placement, 'raw' );

        $file = wp_tempnam( 'docspress-placements.xml' );
        ob_start();
        export_wp();
        file_put_contents( $file, ob_get_clean() );

        wp_delete_post( $placement, true );
        wp_delete_post( $sibling, true );
        wp_delete_post( $missing, true );
        wp_delete_post( $collection, true );
        wp_delete_post( $root, true );
        wp_update_post( array( 'ID' => $article, 'post_title' => 'Unrelated local shared article' ) );
        $wpdb->update( $wpdb->posts, array( 'guid' => home_url( '/?unrelated-local-article=1' ) ), array( 'ID' => $article ) );
        clean_post_cache( $article );
        $local_link = wp_insert_post(
            array(
                'post_type'   => 'docspress_item',
                'post_status' => 'publish',
                'post_title'  => 'Unrelated local link',
                'post_date'   => '2025-01-01 01:00:00',
                'guid'        => $placement_guid,
                'meta_input'  => array( 'docspress_item_kind' => 'link' ),
            )
        );

        $unrelated_root = docspress_doc( 'Unrelated local manual' );
        $unrelated_collection = docspress_doc( 'Unrelated local collection', $unrelated_root );
        $unrelated_placement = wp_insert_post(
            array(
                'post_type'   => 'docspress_item',
                'post_status' => 'publish',
                'post_date'   => '2025-01-01 01:00:00',
                'post_parent' => $unrelated_collection,
                'guid'        => $placement_guid,
                'meta_input'  => array( 'docspress_item_kind' => 'shared', 'docspress_article' => $article ),
            )
        );

        $split = static function ( $remove ) use ( $file ) {
            $xml = new DOMDocument();
            $xml->load( $file, LIBXML_NONET );
            foreach ( iterator_to_array( $xml->getElementsByTagName( 'item' ) ) as $item ) {
                $id = (int) $item->getElementsByTagNameNS( 'http://wordpress.org/export/1.2/', 'post_id' )->item( 0 )->textContent;
                if ( in_array( $id, $remove, true ) ) {
                    $item->parentNode->removeChild( $item );
                }
            }
            $part = wp_tempnam( 'docspress-split.xml' );
            $xml->save( $part );
            return $part;
        };
        $first_part = $split( array( $article, $sibling ) );
        $second_part = $split( array( $placement, $other_article, $missing ) );

        $import = static function ( $part = null ) use ( $file ) {
            $importer = new WP_Import();
            $importer->fetch_attachments = false;
            ob_start();
            try {
                $importer->import( $part ?? $file );
            } finally {
                ob_end_clean();
            }
            return $importer->processed_posts;
        };

        try {
            $first = $import( $first_part );
            docspress_same( '', get_post_meta( $first[ $placement ], 'docspress_article', true ), 'the missing article never binds to an occupied destination ID' );
            wp_trash_post( $other_article );
            $second = $import( $second_part );
            docspress_same( (string) $second[ $article ], get_post_meta( $first[ $placement ], 'docspress_article', true ), 'the placement resolves when the article arrives in a later file' );
            docspress_same( (string) $first[ $other_article ], get_post_meta( $second[ $sibling ], 'docspress_article', true ), 'the placement also resolves when the article arrived first' );
            docspress_same( 'trash', get_post_status( $other_article ), 'linking a trashed article does not restore it' );
            wp_untrash_post( $other_article );

            $ids = $import();
            $destination_article = $ids[ $article ];
            $destination_placement = $ids[ $placement ];
            $destination_sibling = $ids[ $sibling ];
            docspress_assert( $destination_article !== $article, 'the source article ID is occupied on the destination' );
            docspress_assert( $destination_placement !== $unrelated_placement, 'a placement in another collection does not swallow the imported placement' );
            docspress_assert( $destination_placement !== $local_link, 'a reused GUID does not confuse a local link with a shared placement' );
            docspress_assert( $destination_placement !== $destination_sibling, 'untitled placements created in the same second stay separate' );
            docspress_same( (string) $destination_article, get_post_meta( $destination_placement, 'docspress_article', true ), 'the placement points to the imported shared article' );
            docspress_same( (string) $ids[ $other_article ], get_post_meta( $destination_sibling, 'docspress_article', true ), 'the sibling points to a different shared article' );
            docspress_same( '', get_post_meta( $ids[ $missing ], 'docspress_article', true ), 'an unmapped foreign article ID is not saved' );
            docspress_same( $ids[ $collection ], (int) get_post_field( 'post_parent', $destination_placement ), 'WordPress still maps the placement to its collection' );
            docspress_same( 7, (int) get_post_field( 'menu_order', $destination_placement ), 'the placement keeps its order' );

            update_post_meta( $destination_placement, 'docspress_article', $article );
            delete_post_meta( $destination_sibling, 'docspress_article' );
            $sibling_guid = html_entity_decode( get_post_field( 'guid', $destination_sibling, 'raw' ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
            $wpdb->update(
                $wpdb->posts,
                array( 'guid' => str_replace( '&', '&#038;', $sibling_guid ), 'post_date' => '2025-01-02 01:00:00' ),
                array( 'ID' => $destination_sibling )
            );
            clean_post_cache( $destination_sibling );
            $xml = new DOMDocument();
            $xml->load( $file, LIBXML_NONET );
            foreach ( $xml->getElementsByTagName( 'item' ) as $item ) {
                $id = (int) $item->getElementsByTagNameNS( 'http://wordpress.org/export/1.2/', 'post_id' )->item( 0 )->textContent;
                if ( $other_article === $id ) {
                    $item->getElementsByTagName( 'guid' )->item( 0 )->textContent = 'https://rewritten.example.test/shared-article';
                    break;
                }
            }
            $xml->save( $file );
            $second = $import();
            docspress_same( $destination_placement, $second[ $placement ], 'WordPress matches the existing placement during reimport' );
            docspress_same( array( (string) $article ), get_post_meta( $destination_placement, 'docspress_article', false ), 'reimport preserves the local placement target' );
            docspress_same( $destination_sibling, $second[ $sibling ], 'reimport finds the other untitled placement' );
            docspress_same( (string) $ids[ $other_article ], get_post_meta( $destination_sibling, 'docspress_article', true ), 'reimport completes a placement left without a target' );
        } finally {
            unlink( $file );
            unlink( $first_part );
            unlink( $second_part );
            wp_set_current_user( 0 );
        }
    }
);
