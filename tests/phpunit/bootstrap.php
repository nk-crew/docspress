<?php
/**
 * PHPUnit bootstrap: WordPress with the built plugin active.
 *
 * @package docspress
 */

// phpcs:disable

$docspress_tests_dir = getenv( 'WP_TESTS_DIR' );

if ( ! $docspress_tests_dir || ! file_exists( $docspress_tests_dir . '/includes/functions.php' ) ) {
    echo 'The WordPress test library is missing. Run the suite with "npm run test:unit:php".' . PHP_EOL;
    exit( 1 );
}

require_once dirname( __DIR__, 2 ) . '/vendor/yoast/phpunit-polyfills/phpunitpolyfills-autoload.php';
require_once $docspress_tests_dir . '/includes/functions.php';

tests_add_filter(
    'muplugins_loaded',
    static function () {
        update_option( 'template', 'twentytwentyfive' );
        update_option( 'stylesheet', 'twentytwentyfive' );
        require WP_PLUGIN_DIR . '/docspress/docspress.php';
    }
);

require $docspress_tests_dir . '/includes/bootstrap.php';

update_option( 'permalink_structure', '/%postname%/' );
$GLOBALS['wp_rewrite']->init();

require_once ABSPATH . 'wp-admin/includes/plugin.php';

// WordPress loads these for admin and AJAX requests, and the test case keeps only hooks added before the first test.
require_once WP_PLUGIN_DIR . '/docspress/includes/admin/class-admin.php';
require_once WP_PLUGIN_DIR . '/docspress/includes/class-ajax.php';
require_once WP_PLUGIN_DIR . '/docspress/includes/class-export.php';

$docspress_activated = activate_plugin( 'docspress/docspress.php' );
if ( is_wp_error( $docspress_activated ) ) {
    echo 'DocsPress did not activate: ' . $docspress_activated->get_error_message() . PHP_EOL;
    exit( 1 );
}

// The role objects still hold the capabilities from before the plugin loaded. A new request reads them again.
wp_roles()->for_site();

require_once __DIR__ . '/class-docspress-testcase.php';
DocsPress_TestCase::$meta_keys = $GLOBALS['wp_meta_keys'];
