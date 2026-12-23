<?php
/**
 * The configuration of the test sites and of the WordPress test library.
 *
 * @package docspress
 */

// phpcs:disable

$table_prefix = 'wp_';

define( 'DB_NAME', getenv( 'DOCSPRESS_TEST_DB' ) );
define( 'DB_USER', 'root' );
define( 'DB_PASSWORD', 'password' );
define( 'DB_HOST', 'db' );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );

foreach ( array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' ) as $docspress_key ) {
	define( $docspress_key, "docspress tests $docspress_key" );
}

// The constants that wp-env sets, because the tests ran on it before.
define( 'WP_DEBUG', true );
define( 'SCRIPT_DEBUG', false );
define( 'FS_METHOD', 'direct' );
define( 'WP_ENVIRONMENT_TYPE', 'local' );
define( 'WP_PHP_BINARY', 'php' );
define( 'WP_HOME', 'http://localhost:' . getenv( 'DOCSPRESS_TEST_PORT' ) );
define( 'WP_SITEURL', WP_HOME );
define( 'WP_TESTS_DOMAIN', 'localhost:' . getenv( 'DOCSPRESS_TEST_PORT' ) );
define( 'WP_TESTS_EMAIL', 'admin@example.org' );
define( 'WP_TESTS_TITLE', 'Test Blog' );
define( 'WP_DEFAULT_THEME', 'default' );

define( 'ABSPATH', '/var/www/html/' );
