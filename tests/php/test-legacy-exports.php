<?php
/**
 * Legacy HTML export cleanup tests.
 *
 * @package docspress
 */

// phpcs:disable

require_once ABSPATH . 'wp-admin/includes/template.php';

docspress_test(
    'an administrator can retire a verified legacy export without deleting unrelated files',
    function () {
        $class = WP_PLUGIN_DIR . '/docspress/includes/admin/class-legacy-exports.php';
        docspress_assert( file_exists( $class ), 'legacy export cleanup is available' );
        if ( ! file_exists( $class ) ) {
            return;
        }
        require_once $class;
        $base = wp_get_upload_dir()['basedir'] . '/docspress-export';
        wp_mkdir_p( $base . '/manual/assets' );
        $index = '<html><head><link href="./assets/plugins/docspress/assets/css/docspress.min.css" rel="stylesheet"></head></html>';
        $files = array( 'index.html' => $index, 'assets/article.css' => 'body{}', 'assets/changed.css' => 'content:original' );
        $zip = new ZipArchive();
        $zip->open( $base . '/manual.zip', ZipArchive::CREATE );
        foreach ( $files as $name => $content ) {
            $zip->addFromString( $name, $content );
            file_put_contents( $base . '/manual/' . $name, $content );
        }
        $zip->addFromString( '../unrelated.html', $index );
        $zip->close();
        file_put_contents( $base . '/manual/assets/changed.css', 'content:modified' );
        file_put_contents( $base . '/unrelated.html', $index );
        file_put_contents( $base . '/manual/unrelated.txt', 'Keep this file.' );
        $zip = new ZipArchive();
        $zip->open( $base . '/unrelated.zip', ZipArchive::CREATE );
        $zip->addFromString( 'index.html', '<html>Other archive.</html>' );
        $zip->close();
        wp_set_current_user( 1 );
        try {
            $page = new DocsPress_Legacy_Exports();
            ob_start();
            try {
                $page->render_page();
                $markup = ob_get_contents();
            } finally {
                ob_end_clean();
            }
            docspress_assert( str_contains( $markup, 'manual.zip' ), 'the verified archive is listed' );
            docspress_assert( ! str_contains( $markup, 'unrelated.zip' ), 'an unrelated ZIP is not offered for deletion' );
            wp_set_current_user( docspress_user( 'editor' ) );
            docspress_same( false, DocsPress_Legacy_Exports::retire( 'manual' ), 'an editor cannot retire the verified export' );
            docspress_assert( file_exists( $base . '/manual.zip' ), 'merely listing the archive does not remove it' );
            wp_set_current_user( 1 );
            docspress_same( false, DocsPress_Legacy_Exports::retire( '../manual' ), 'an archive name cannot contain a path' );
            docspress_same( true, DocsPress_Legacy_Exports::retire( 'manual' ), 'an administrator can retire the verified export' );
            foreach ( array( '/manual.zip', '/manual/index.html', '/manual/assets/article.css' ) as $file ) {
                docspress_assert( ! file_exists( $base . $file ), "$file no longer has a public copy" );
            }
            foreach ( array( '/manual/assets/changed.css', '/manual/unrelated.txt', '/unrelated.zip', '/unrelated.html' ) as $file ) {
                docspress_assert( file_exists( $base . $file ), "$file remains untouched" );
            }
        } finally {
            foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $item ) {
                $item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
            }
            rmdir( $base );
            wp_set_current_user( 0 );
        }
    }
);
