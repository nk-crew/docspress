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
     * Copy 2.x settings once, keeping the original values available to 2.x.
     */
    public static function migrate() {
        if ( (int) get_option( 'docspress_db_version', 0 ) >= 1 ) {
            return;
        }

        foreach ( self::OPTIONS as $legacy => $current ) {
            $settings = get_option( $legacy );
            if ( ! is_array( $settings ) || false !== get_option( $current ) ) {
                continue;
            }

            if ( ! add_option( $current, $settings ) && false === get_option( $current ) ) {
                return;
            }
        }

        update_option( 'docspress_db_version', 1 );
    }
}
