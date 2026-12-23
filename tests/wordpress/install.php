<?php
/**
 * Installs WordPress in the database of a test site and activates DocsPress.
 *
 * @package docspress
 */

// phpcs:disable

$_SERVER['HTTP_HOST'] = 'localhost:' . getenv( 'DOCSPRESS_TEST_PORT' );

define( 'WP_INSTALLING', true );
require '/var/www/html/wp-load.php';
require ABSPATH . 'wp-admin/includes/upgrade.php';

wp_install( 'DocsPress tests', 'admin', 'wordpress@example.com', true, '', 'password' );
update_option( 'permalink_structure', '/%year%/%monthnum%/%day%/%postname%/' );

$docspress_result = activate_plugin( 'docspress/docspress.php' );
if ( is_wp_error( $docspress_result ) ) {
	fwrite( STDERR, 'DocsPress did not activate: ' . $docspress_result->get_error_message() . PHP_EOL );
	exit( 1 );
}
echo 'WordPress ' . get_bloginfo( 'version' ) . PHP_EOL;
