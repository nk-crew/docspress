<?php
/**
 * Settings upgrade.
 *
 * @package @@plugin_name
 */

/**
 * Copies settings from DocsPress 2.x.
 */
class DocsPress_Settings_Upgrade {
    private const OPTIONS = array(
        'docspress_settings' => 'docspress_v3_settings',
        'docspress_single'   => 'docspress_v3_single',
        'docspress_archive'  => 'docspress_v3_archive',
        'docspress_export'   => 'docspress_v3_export',
    );

    /**
     * Resolve the saved option for a settings section.
     *
     * @param string $section Settings section.
     * @return string
     */
    public static function option_name( $section ) {
        return self::OPTIONS[ $section ] ?? $section;
    }

    /**
     * Whether DocsPress 2.x ran on this site.
     *
     * @return bool
     */
    public static function has_legacy_settings() {
        foreach ( array_keys( self::OPTIONS ) as $legacy ) {
            if ( is_array( get_option( $legacy ) ) ) {
                return true;
            }
        }

        $role_stamp = get_option( 'docspress_updated_caps' );
        return is_string( $role_stamp ) && preg_match( '/^Plugin: 2\.\S+ WP: \S+$/D', $role_stamp );
    }

    /**
     * Copy 2.x settings once, keeping the original values available to 2.x.
     */
    public static function migrate() {
        global $wpdb;

        if ( (int) get_option( 'docspress_db_version', 0 ) >= 1 ) {
            return;
        }

        foreach ( self::OPTIONS as $legacy => $current ) {
            $settings = get_option( $legacy );
            if ( ! is_array( $settings ) || false !== get_option( $current ) ) {
                continue;
            }

            $serialized = maybe_serialize( $settings );
            $autoload   = wp_determine_option_autoload_value( $current, $settings, $serialized, null );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- add_option() updates rows that appear between its read and insert.
            $inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, %s)", $current, $serialized, $autoload ) );
            if ( false === $inserted ) {
                return;
            }

            wp_cache_delete( $current, 'options' );
            wp_cache_delete( 'alloptions', 'options' );
            wp_cache_delete( 'notoptions', 'options' );
        }

        update_option( 'docspress_db_version', 1 );
    }
}
