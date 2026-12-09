<?php
/**
 * Restore the nested documentation layout before deleting DocsPress.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

if ( ! class_exists( 'DocsPress_Lock', false ) ) {
    require_once __DIR__ . '/includes/class-lock.php';
}
if ( ! class_exists( 'DocsPress_Single_Documentation', false ) ) {
    require_once __DIR__ . '/includes/class-single-documentation.php';
}
if ( ! class_exists( 'DocsPress_Hierarchy_Operation', false ) ) {
    require_once __DIR__ . '/includes/class-hierarchy-operation.php';
}

DocsPress_Single_Documentation::apply_saved_layout( false, is_multisite() );
