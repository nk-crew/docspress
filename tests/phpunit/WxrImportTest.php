<?php
/**
 * Import docs through the standard WordPress WXR importer.
 *
 * @package docspress
 */

// phpcs:disable

/**
 * The exporter sends headers, which only a process without earlier output accepts.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class WxrImportTest extends DocsPress_TestCase {
    public static function set_up_before_class() {
        parent::set_up_before_class();
        require_once ABSPATH . 'wp-admin/includes/admin.php';
        require_once ABSPATH . 'wp-admin/includes/export.php';
        if ( ! defined( 'WP_LOAD_IMPORTERS' ) ) {
            define( 'WP_LOAD_IMPORTERS', true );
        }
        require_once WP_PLUGIN_DIR . '/wordpress-importer/wordpress-importer.php';
    }

    public function test_wxr_import_restores_shared_placements_across_files_without_overwriting_existing_placements() {
        global $wpdb;

        wp_set_current_user( 1 );
        $root       = self::doc( 'Imported manual' );
        $collection = self::doc( 'Imported collection', $root );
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
        $article = self::doc( 'Imported shared article' );
        $other_article = self::doc( 'Another imported shared article' );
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

        $unrelated_root = self::doc( 'Unrelated local manual' );
        $unrelated_collection = self::doc( 'Unrelated local collection', $unrelated_root );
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
            $this->assertSame( '', get_post_meta( $first[ $placement ], 'docspress_article', true ), 'the missing article never binds to an occupied destination ID' );
            wp_trash_post( $other_article );
            $second = $import( $second_part );
            $this->assertSame( (string) $second[ $article ], get_post_meta( $first[ $placement ], 'docspress_article', true ), 'the placement resolves when the article arrives in a later file' );
            $this->assertSame( (string) $first[ $other_article ], get_post_meta( $second[ $sibling ], 'docspress_article', true ), 'the placement also resolves when the article arrived first' );
            $this->assertSame( 'trash', get_post_status( $other_article ), 'linking a trashed article does not restore it' );
            wp_untrash_post( $other_article );

            $ids = $import();
            $destination_article = $ids[ $article ];
            $destination_placement = $ids[ $placement ];
            $destination_sibling = $ids[ $sibling ];
            $this->assertTrue( $destination_article !== $article, 'the source article ID is occupied on the destination' );
            $this->assertTrue( $destination_placement !== $unrelated_placement, 'a placement in another collection does not swallow the imported placement' );
            $this->assertTrue( $destination_placement !== $local_link, 'a reused GUID does not confuse a local link with a shared placement' );
            $this->assertTrue( $destination_placement !== $destination_sibling, 'untitled placements created in the same second stay separate' );
            $this->assertSame( (string) $destination_article, get_post_meta( $destination_placement, 'docspress_article', true ), 'the placement points to the imported shared article' );
            $this->assertSame( (string) $ids[ $other_article ], get_post_meta( $destination_sibling, 'docspress_article', true ), 'the sibling points to a different shared article' );
            $this->assertSame( '', get_post_meta( $ids[ $missing ], 'docspress_article', true ), 'an unmapped foreign article ID is not saved' );
            $this->assertSame( $ids[ $collection ], (int) get_post_field( 'post_parent', $destination_placement ), 'WordPress still maps the placement to its collection' );
            $this->assertSame( 7, (int) get_post_field( 'menu_order', $destination_placement ), 'the placement keeps its order' );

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
            $this->assertSame( $destination_placement, $second[ $placement ], 'WordPress matches the existing placement during reimport' );
            $this->assertSame( array( (string) $article ), get_post_meta( $destination_placement, 'docspress_article', false ), 'reimport preserves the local placement target' );
            $this->assertSame( $destination_sibling, $second[ $sibling ], 'reimport finds the other untitled placement' );
            $this->assertSame( (string) $ids[ $other_article ], get_post_meta( $destination_sibling, 'docspress_article', true ), 'reimport completes a placement left without a target' );
        } finally {
            unlink( $file );
            unlink( $first_part );
            unlink( $second_part );
            wp_set_current_user( 0 );
        }
    }

    public function test_wxr_import_keeps_collections_in_their_documentation_when_single_documentation_was_on() {
        wp_set_current_user( 1 );
        $taken         = self::doc( 'Setup' );
        $early         = self::doc( 'Created before its documentation' );
        $trashed       = self::doc( 'Trashed collection' );
        $orphan        = self::doc( 'Collection of a missing documentation' );
        $documentation = self::doc( 'Moved manual' );
        wp_update_post( array( 'ID' => $early, 'post_parent' => $documentation, 'post_name' => 'trash-guide' ) );
        wp_update_post( array( 'ID' => $trashed, 'post_parent' => $documentation, 'post_name' => 'guides' ) );
        $guides        = self::doc( 'Guides' );
        $trash_guide   = self::doc( 'Trash guide' );
        $collection    = self::doc( 'Set it up', $documentation, 3 );
        wp_update_post( array( 'ID' => $collection, 'post_name' => 'setup' ) );
        $article       = self::doc( 'First steps', $collection );
        $second        = self::doc( 'Reference', $documentation, 4 );
        $this->assertSame( 'setup', get_post_field( 'post_name', $collection ), 'the collection has its own slug inside the documentation' );
        self::single_setting( $documentation );
        $this->assertSame( 0, (int) get_post_field( 'post_parent', $collection ), 'Single documentation stores the collection at the root' );

        $this->assertSame( 'trash-guide-2', get_post_field( 'post_name', $early ), 'the root slug was taken' );
        wp_trash_post( $trashed );
        add_post_meta( $orphan, '_docspress_previous_parent', '99999999' );

        $file = wp_tempnam( 'docspress-single.xml' );
        ob_start();
        export_wp( array( 'content' => 'docs' ) );
        file_put_contents( $file, ob_get_clean() );

        self::single_setting( 0 );
        foreach ( array( $article, $collection, $second, $early, $trashed, $orphan, $guides, $trash_guide, $documentation ) as $id ) {
            wp_delete_post( $id, true );
        }
        $unrelated = wp_insert_post( array( 'import_id' => $documentation, 'post_type' => 'docs', 'post_status' => 'publish', 'post_title' => 'Unrelated local manual' ) );
        $this->assertSame( $documentation, $unrelated, 'another documentation uses the source ID on the destination' );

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
            $this->assertSame( $ids[ $documentation ], (int) get_post_field( 'post_parent', $ids[ $collection ] ), 'the collection stays in the imported documentation' );
            $this->assertSame( $ids[ $documentation ], (int) get_post_field( 'post_parent', $ids[ $second ] ), 'the other collection stays in the imported documentation' );
            $this->assertSame( $ids[ $collection ], (int) get_post_field( 'post_parent', $ids[ $article ] ), 'the article stays in its collection' );
            $this->assertSame( 'setup', get_post_field( 'post_name', $ids[ $collection ] ), 'the collection gets its nested slug back' );
            $this->assertSame( array( array(), array() ), $records( $ids[ $collection ] ), 'no reference to the source site remains' );
            $this->assertSame( array( $ids[ $documentation ], 'trash-guide' ), array( (int) get_post_field( 'post_parent', $ids[ $early ] ), get_post_field( 'post_name', $ids[ $early ] ) ), 'a collection older than its documentation keeps its place and slug' );
            $this->assertSame( 'trash-guide', get_post_field( 'post_name', $ids[ $trash_guide ] ), 'another documentation keeps its slug' );
            wp_untrash_post( $ids[ $trashed ] );
            $this->assertSame( array( $ids[ $documentation ], 'guides' ), array( (int) get_post_field( 'post_parent', $ids[ $trashed ] ), get_post_field( 'post_name', $ids[ $trashed ] ) ), 'a collection restored from the trash gets its nested slug' );
            $this->assertSame( array( 0, array( array(), array() ) ), array( (int) get_post_field( 'post_parent', $ids[ $orphan ] ), $records( $ids[ $orphan ] ) ), 'a collection whose documentation is not in the file never points to a local post' );

            self::single_setting( $ids[ $documentation ] );
            wp_delete_post( $ids[ $collection ], true );
            $again = $import();
            $this->assertSame( $ids[ $documentation ], $again[ $documentation ], 'the second import matches the documentation' );
            $this->assertSame( 0, (int) get_post_field( 'post_parent', $again[ $collection ] ), 'a collection imported into the selected documentation is stored at the root' );
            $this->assertSame( array( array( (string) $ids[ $documentation ] ), array( 'setup' ) ), $records( $again[ $collection ] ), 'the collection belongs to the selected documentation' );
            $this->assertSame( array( array( (string) $ids[ $documentation ] ), array() ), $records( $again[ $second ] ), 'a collection that was not deleted keeps its record' );
        } finally {
            self::single_setting( 0 );
            unlink( $file );
            wp_set_current_user( 0 );
        }
    }
}
