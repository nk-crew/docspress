<?php
/**
 * Restore the nested documentation layout before deleting DocsPress.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

require_once __DIR__ . '/includes/class-lock.php';
require_once __DIR__ . '/includes/class-single-documentation.php';
require_once __DIR__ . '/includes/class-hierarchy-operation.php';

DocsPress_Single_Documentation::apply_saved_layout( false, is_multisite() );
