<?php
/**
 * Test which plugin copy declares the DocsPress core during bootstrap.
 *
 * @package docspress
 */

// phpcs:disable

define( 'ABSPATH', __DIR__ );
define( 'WP_PLUGIN_DIR', realpath( $argv[1] ) );

$scenario = $argv[2];
$free     = 'docspress/docspress.php';
$pro      = 'docspress-pro/docspress-pro.php';

$active_plugins = 'activate-free' === $scenario ? array( $pro ) : array( $free );
if ( in_array( $scenario, array( 'free-first', 'pro-first', 'missing-pro', 'paused-pro' ), true ) ) {
    $active_plugins[] = $pro;
}

function plugin_basename( $file ) {
    return substr( $file, strlen( WP_PLUGIN_DIR ) + 1 );
}

function get_option( $option, $default = false ) {
    return 'active_plugins' === $option ? $GLOBALS['active_plugins'] : $default;
}

function get_site_option( $option, $default = false ) {
    return 'active_sitewide_plugins' === $option ? array( $GLOBALS['pro'] => 123 ) : $default;
}

function is_multisite() {
    return 'network-pro' === $GLOBALS['scenario'];
}

function wp_is_recovery_mode() {
    return 'paused-pro' === $GLOBALS['scenario'];
}

function is_plugin_paused( $plugin ) {
    return $GLOBALS['pro'] === $plugin && 'paused-pro' === $GLOBALS['scenario'];
}

function get_bloginfo( $option ) {
    return 'version' === $option ? '6.8.9' : '';
}

function add_action( $hook, $callback ) {}

function assert_core_at( $expected ) {
    $actual = class_exists( 'DocsPress', false ) ? plugin_basename( ( new ReflectionClass( 'DocsPress' ) )->getFileName() ) : null;
    if ( $expected !== $actual ) {
        fwrite( STDERR, 'FAIL ' . $GLOBALS['scenario'] . ': expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . "\n" );
        exit( 1 );
    }
}

if ( in_array( $scenario, array( 'pro-first', 'activate-free' ), true ) ) {
    require WP_PLUGIN_DIR . '/' . $pro;
}

require WP_PLUGIN_DIR . '/' . $free;

switch ( $scenario ) {
    case 'free-first':
    case 'network-pro':
        assert_core_at( null );
        require WP_PLUGIN_DIR . '/' . $pro;
        assert_core_at( 'docspress-pro/core-plugin/class-docspress.php' );
        break;
    case 'pro-first':
    case 'activate-free':
        assert_core_at( 'docspress-pro/core-plugin/class-docspress.php' );
        break;
    case 'activate-pro':
        require WP_PLUGIN_DIR . '/' . $pro;
        assert_core_at( 'docspress/class-docspress.php' );
        break;
    default:
        assert_core_at( 'docspress/class-docspress.php' );
}

echo "ok   DocsPress bootstrap: $scenario\n";
