<?php
/**
 * Compatibility and settings migration tests.
 *
 * @package docspress
 */

// phpcs:disable

docspress_test(
    '2.x settings migrate once and keep the original options available for rollback',
    static function () {
        $legacy = array(
            'docspress_settings' => array( 'docs_page_id' => 42 ),
            'docspress_single'   => array( 'ajax' => 'off', 'sidebar_show_search' => '', 'ajax_custom_js' => 'window.ready = true;' ),
            'docspress_archive'  => array( 'articles_number' => '-1' ),
            'docspress_export'   => array( 'custom_css' => '.docs { color: red; }' ),
        );
        $saved = array();
        foreach ( $legacy as $name => $settings ) {
            $current = DocsPress_Settings_Upgrade::option_name( $name );
            $saved[ $name ] = get_option( $current );
            delete_option( $current );
            update_option( $name, $settings );
        }

        try {
            delete_option( 'docspress_db_version' );
            DocsPress_Settings_Upgrade::migrate();

            docspress_same( 42, docspress()->get_option( 'docs_page_id', 'docspress_settings' ), 'archive page ID' );
            docspress_same( false, docspress()->get_option( 'ajax', 'docspress_single', true ), 'explicit off is preserved' );
            docspress_same( '', docspress()->get_option( 'sidebar_show_search', 'docspress_single', true ), 'explicit empty value is preserved' );
            docspress_same( '-1', docspress()->get_option( 'articles_number', 'docspress_archive' ), 'legacy article count' );
            docspress_same( '.docs { color: red; }', docspress()->get_option( 'custom_css', 'docspress_export' ), 'export CSS' );
            docspress_same( 1, (int) get_option( 'docspress_db_version' ), 'schema version' );

            update_option( 'docspress_v3_single', array( 'ajax' => 'on' ) );
            DocsPress_Settings_Upgrade::migrate();
            docspress_same( array( 'ajax' => 'on' ), get_option( 'docspress_v3_single' ), 'rerun preserves a 3.0 edit' );
            foreach ( $legacy as $name => $settings ) {
                docspress_same( $settings, get_option( $name ), 'rollback options remain intact' );
            }
        } finally {
            foreach ( $saved as $name => $settings ) {
                delete_option( $name );
                $current = DocsPress_Settings_Upgrade::option_name( $name );
                if ( false === $settings ) {
                    delete_option( $current );
                } else {
                    update_option( $current, $settings );
                }
            }
        }
    }
);

docspress_test(
    'a legacy theme partial renders and emits a WordPress deprecation action',
    static function () {
        global $wp_stylesheet_path, $wp_template_path;
        $saved = array( $wp_stylesheet_path, $wp_template_path );
        $wp_stylesheet_path = $wp_template_path = '/tmp/docspress-upgrade-theme';
        mkdir( $wp_stylesheet_path . '/docspress/single', 0777, true );
        $file = $wp_stylesheet_path . '/docspress/single/content-title.php';
        file_put_contents( $file, 'Legacy fixture title' );
        $notice = null;
        $listener = static function ( $name, $replacement, $version ) use ( &$notice ) {
            $notice = array( $name, $version );
        };
        add_action( 'deprecated_file_included', $listener, 10, 3 );

        try {
            ob_start();
            docspress()->get_template_part( 'single/content-title' );
            docspress_same( 'Legacy fixture title', ob_get_clean(), 'theme template output' );
            docspress_same( array( 'docspress/single/content-title.php', '3.0.0' ), $notice, 'deprecation signal' );
        } finally {
            remove_action( 'deprecated_file_included', $listener, 10 );
            unlink( $file );
            rmdir( dirname( $file ) );
            rmdir( $wp_stylesheet_path . '/docspress' );
            rmdir( $wp_stylesheet_path );
            list( $wp_stylesheet_path, $wp_template_path ) = $saved;
        }
    }
);

docspress_test(
    'the deprecated IP method gives callers an empty value',
    static function () {
        $called = null;
        $listener = static function ( $name ) use ( &$called ) {
            $called = $name;
        };
        add_action( 'deprecated_function_run', $listener );
        try {
            docspress_same( '', DocsPress_Suggestion::get_ip_address(), 'no IP returned' );
            docspress_same( 'DocsPress_Suggestion::get_ip_address', $called, 'deprecation signal' );
        } finally {
            remove_action( 'deprecated_function_run', $listener );
        }
    }
);

docspress_test(
    'the settings migration keeps a new value written just before it copies the old value',
    static function () {
        $current = 'docspress_v3_export';
        $name    = 'docspress_export';
        $saved   = get_option( $current );
        delete_option( $current );
        delete_option( 'docspress_db_version' );
        update_option( $name, array( 'custom_css' => '.legacy {}' ) );
        $new      = array( 'custom_css' => '.edited {}' );
        $listener = static function ( $sql ) use ( $current, $new, &$listener ) {
            if ( preg_match( '/^INSERT(?: IGNORE)? INTO /i', $sql ) && str_contains( $sql, "'$current'" ) ) {
                remove_filter( 'query', $listener );
                update_option( $current, $new );
            }
            return $sql;
        };
        add_filter( 'query', $listener );

        try {
            DocsPress_Settings_Upgrade::migrate();
            docspress_same( $new, get_option( $current ), 'the concurrent 3.0 write wins' );
        } finally {
            remove_filter( 'query', $listener );
            delete_option( $name );
            if ( false === $saved ) {
                delete_option( $current );
            } else {
                update_option( $current, $saved );
            }
        }
    }
);
