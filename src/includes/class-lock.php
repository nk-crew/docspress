<?php
/**
 * Site-wide locks stored as options rows.
 *
 * @package @@plugin_name
 */

/**
 * A lock is an options row, as WP_Upgrader::create_lock() does, because named locks (GET_LOCK)
 * are MySQL-only and re-enter within one connection. Its value is the time it was last renewed
 * and the holder's token.
 */
class DocsPress_Lock {
    const DOCS_WRITE_OPTION = 'docspress_manager_lock';

    /**
     * Take a lock, waiting up to $wait seconds for its holder to release it.
     *
     * @param string $name Option name of the lock.
     * @param int    $wait Seconds to wait.
     * @return string|false Holder token, or false when another request still holds the lock.
     */
    public static function acquire( $name, $wait = 3 ) {
        global $wpdb;

        $token    = bin2hex( random_bytes( 6 ) );
        $deadline = microtime( true ) + $wait;

        do {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            if ( $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} ( option_name, option_value, autoload ) VALUES ( %s, %s, 'off' )", $name, time() . ' ' . $token ) ) ) {
                return $token;
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery
            $held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );

            // A lock not renewed for longer than PHP's default time limit belongs to a request that died holding it.
            if ( $held && (int) $held < time() - 30 ) {
                self::release( $name, $held );
                continue;
            }

            usleep( 50000 );
        } while ( microtime( true ) < $deadline );

        return false;
    }

    /**
     * Keep an active lock from expiring between writes.
     *
     * @param string $name Option name of the lock.
     * @param string $token Holder token.
     */
    public static function renew( $name, $token ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s", time() . ' ' . $token, $name, '% ' . $token ) );
    }

    /**
     * Delete a lock if its value matches.
     *
     * @param string $name  Option name of the lock.
     * @param string $value LIKE pattern of the value to delete.
     */
    public static function release( $name, $value ) {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", $name, $value ) );
    }
}
