<?php
/**
 * Loading the plugin file before WordPress is ready: next to DocsPress Pro, and on an old WordPress.
 *
 * Each case declares the plugin classes and stubs WordPress, so it runs in a PHP process of its own.
 *
 * @package docspress
 */

// phpcs:disable

class PluginBootstrapTest extends WP_UnitTestCase {
    private $plugins;

    public function set_up() {
        parent::set_up();

        $this->plugins = get_temp_dir() . 'docspress-bootstrap-' . wp_generate_password( 12, false );
        $free          = $this->plugins . '/docspress';
        $core          = $this->plugins . '/docspress-pro/core-plugin';
        wp_mkdir_p( $free );
        wp_mkdir_p( $core );
        foreach ( array( 'docspress.php', 'class-docspress.php' ) as $file ) {
            copy( WP_PLUGIN_DIR . "/docspress/$file", "$free/$file" );
            copy( WP_PLUGIN_DIR . "/docspress/$file", "$core/$file" );
        }
        file_put_contents(
            $this->plugins . '/docspress-pro/docspress-pro.php',
            "<?php\ndefine( 'DOCSPRESS_PRO', true );\nrequire __DIR__ . '/core-plugin/docspress.php';\n"
        );
    }

    public function tear_down() {
        $this->rmdir( $this->plugins );
        $this->delete_folders( $this->plugins );
        parent::tear_down();
    }

    public static function scenarios() {
        return array(
            'inactive-pro'    => array( 'inactive-pro' ),
            'free-first'      => array( 'free-first' ),
            'pro-first'       => array( 'pro-first' ),
            'network-pro'     => array( 'network-pro' ),
            'activate-free'   => array( 'activate-free' ),
            'activate-pro'    => array( 'activate-pro' ),
            'paused-pro'      => array( 'paused-pro' ),
            'unsupported-pro' => array( 'unsupported-pro' ),
            'missing-pro'     => array( 'missing-pro' ),
        );
    }

    /**
     * @dataProvider scenarios
     */
    public function test_one_plugin_copy_declares_the_core( $scenario ) {
        if ( 'missing-pro' === $scenario ) {
            unlink( $this->plugins . '/docspress-pro/docspress-pro.php' );
        }

        $this->assert_script_passes( 'pro-bootstrap.php', $this->plugins, $scenario );
    }

    public function test_wordpress_6_8_shows_the_requirement_and_does_not_initialize_docspress() {
        $this->assert_script_passes( 'minimum-wordpress.php', WP_PLUGIN_DIR . '/docspress/docspress.php' );
    }

    private function assert_script_passes( $script, ...$arguments ) {
        $command = array_map( 'escapeshellarg', array( PHP_BINARY, __DIR__ . "/fixtures/$script", ...$arguments ) );
        exec( implode( ' ', $command ) . ' 2>&1', $output, $status );
        $output = implode( "\n", $output );

        $this->assertSame( 0, $status, $output );
        $this->assertStringStartsWith( 'ok ', $output );
    }
}
