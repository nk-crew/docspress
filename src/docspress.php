<?php
/**
 * Plugin Name:  DocsPress
 * Description:  Online Documentation Engine for WordPress
 * Version:      @@plugin_version
 * Requires at least: 6.9
 * Author:       nK
 * Author URI:   https://nkdev.info
 * License:      GPLv2 or later
 * License URI:  https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:  @@text_domain
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$docspress_plugin = plugin_basename( __FILE__ );

if ( ! defined( 'DOCSPRESS_PRO' ) || ! str_starts_with( $docspress_plugin, 'docspress-pro/' ) ) {
    // WordPress calls these even when the running core belongs to Pro.
    register_activation_hook(
        __FILE__,
        static function ( $network_wide ) {
            if ( function_exists( 'docspress' ) ) {
                docspress()->activation_hook( $network_wide );
            }
        }
    );
    register_deactivation_hook(
        __FILE__,
        static function ( $network_wide ) {
            if ( class_exists( 'DocsPress_Single_Documentation', false ) ) {
                DocsPress_Single_Documentation::deactivate( $network_wide, plugin_basename( __FILE__ ) );
            }
        }
    );

    // WordPress can include Free for activation after the bundled core has run.
    if ( class_exists( 'DocsPress', false ) ) {
        unset( $docspress_plugin );
        return;
    }

    $docspress_active_plugins = (array) get_option( 'active_plugins', array() );

    if ( is_multisite() ) {
        $docspress_active_plugins = array_merge(
            $docspress_active_plugins,
            array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) )
        );
    }

    $docspress_step_aside = in_array( $docspress_plugin, $docspress_active_plugins, true ) &&
        in_array( 'docspress-pro/docspress-pro.php', $docspress_active_plugins, true ) &&
        file_exists( WP_PLUGIN_DIR . '/docspress-pro/docspress-pro.php' ) &&
        is_wp_version_compatible( '7.0' ) &&
        ( ! wp_is_recovery_mode() || null === wp_paused_plugins()->get( 'docspress-pro' ) );

    unset( $docspress_active_plugins );

    if ( $docspress_step_aside ) {
        unset( $docspress_plugin, $docspress_step_aside );
        return;
    }

    unset( $docspress_step_aside );
}

unset( $docspress_plugin );

require_once __DIR__ . '/class-docspress.php';

if ( version_compare( get_bloginfo( 'version' ), '6.9', '<' ) ) {
    add_action(
        'all_admin_notices',
        static function () {
            echo '<div class="notice notice-error"><p>' . esc_html__( 'DocsPress 3.0 requires WordPress 6.9 or later. Update WordPress to use DocsPress.', '@@text_domain' ) . '</p></div>';
        }
    );
    return;
}

if ( ! function_exists( 'docspress' ) ) {
    /**
     * Initialize the plugin
     *
     * @return \DocsPress
     */
    function docspress() {
        return DocsPress::instance();
    }
}
docspress();
