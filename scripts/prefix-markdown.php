<?php
/**
 * Copy league/html-to-markdown into the plugin under its own namespace.
 *
 * @package @@plugin_name
 */

$source = dirname( __DIR__ ) . '/vendor/league/html-to-markdown';
$target = dirname( __DIR__ ) . '/src/includes/ai/vendor';

if ( ! is_dir( $target ) ) {
    mkdir( $target, 0755, true );
}

copy( $source . '/LICENSE', $target . '/LICENSE' );

foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $source . '/src', FilesystemIterator::SKIP_DOTS ) ) as $file ) {
    if ( 'php' !== $file->getExtension() ) {
        continue;
    }

    $destination = $target . substr( $file->getPathname(), strlen( $source . '/src' ) );
    if ( ! is_dir( dirname( $destination ) ) ) {
        mkdir( dirname( $destination ), 0755, true );
    }

    $php = str_replace( 'League\\HTMLToMarkdown', 'DocsPressVendor\\HTMLToMarkdown', file_get_contents( $file->getPathname() ) );
    file_put_contents( $destination, $php );
}
