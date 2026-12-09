<?php
/**
 * Test the plugin bootstrap with the WordPress 6.8 version response.
 *
 * @package docspress
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ );

function plugin_basename( $file ) {
    return 'docspress/docspress.php';
}

function get_option( $option, $default ) {
    return $default;
}

function is_multisite() {
    return false;
}

function register_activation_hook( $file, $callback ) {}

function register_deactivation_hook( $file, $callback ) {}

function get_bloginfo( $option ) {
    return 'version' === $option ? '6.8.9' : '';
}

function add_action( $hook, $callback ) {
    $GLOBALS['docspress_test_hooks'][ $hook ][] = $callback;
}

function esc_html__( $message ) {
    return htmlspecialchars( $message, ENT_QUOTES, 'UTF-8' );
}

require __DIR__ . '/../../src/docspress.php';

ob_start();
foreach ( $GLOBALS['docspress_test_hooks']['all_admin_notices'] ?? array() as $notice ) {
    $notice();
}
$output = ob_get_clean();

if (
    ! str_contains( $output, 'DocsPress 3.0 requires WordPress 6.9 or later.' ) ||
    isset( $GLOBALS['docspress_test_hooks']['init'] ) ||
    function_exists( 'docspress' ) ||
    null !== DocsPress::instance()
) {
    fwrite( STDERR, "FAIL DocsPress must show the requirement and skip initialization on WordPress 6.8\n" );
    exit( 1 );
}

echo "ok   WordPress 6.8 shows the requirement and does not initialize DocsPress\n";
