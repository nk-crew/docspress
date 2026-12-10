<?php
/**
 * Settings routes used by the full-screen manager.
 *
 * @package docspress
 */

// phpcs:disable

class AdminSettingsTest extends DocsPress_TestCase {
    public function test_the_manager_exposes_current_settings_and_keeps_saved_legacy_values_on_save_and_retry() {
        $admin  = self::user( 'administrator' );
        $option = 'docspress_v3_single';
        $before = get_option( $option );
        update_option( $option, array( 'show_comments' => 'off', 'sidebar_show_nav_parents' => 'on', 'show_anchor_links' => 'on' ) );
        try {
            list( $status, $sections ) = self::rest( 'GET', '/settings', array(), $admin );
            $this->assertSame( 200, $status, 'administrator reads settings' );
            $fields = array_column( $sections['articles']['fields'], 'value', 'name' );
            $this->assertSame( false, $fields['show_comments'], 'saved toggle value is decoded' );
            $this->assertSame( true, $fields['show_anchor_links'], 'current setting is editable' );
            $this->assertTrue( ! array_key_exists( 'sidebar_show_nav_parents', $fields ), 'legacy navigation toggle is absent' );
            $this->assertTrue( ! array_key_exists( 'archive', $sections ), 'legacy archive controls are absent' );

            $values = array( 'values' => array( 'show_anchor_links' => false ) );
            for ( $attempt = 0; $attempt < 2; ++$attempt ) {
                list( $status, $saved ) = self::rest( 'PATCH', '/settings/articles', $values, $admin );
                $this->assertSame( 200, $status, 'saving the same value again succeeds' );
                $this->assertSame( false, array_column( $saved['fields'], 'value', 'name' )['show_anchor_links'], 'response shows the saved value' );
            }
            $this->assertSame(
                array( 'show_comments' => 'off', 'sidebar_show_nav_parents' => 'on', 'show_anchor_links' => 'off' ),
                get_option( $option ),
                'only the edited setting changes'
            );
        } finally {
            if ( false === $before ) {
                delete_option( $option );
            } else {
                update_option( $option, $before );
            }
        }
    }

    public function test_settings_reject_edits_from_editors_and_reject_invalid_or_hidden_fields_before_any_write() {
        $admin  = self::user( 'administrator' );
        $editor = self::user( 'editor' );
        $option = 'docspress_v3_single';
        $before = get_option( $option );
        $valid  = array( 'values' => array( 'show_anchor_links' => false ) );

        $this->assertSame( 403, self::rest( 'GET', '/settings', array(), $editor )[0], 'editor cannot read settings' );
        $this->assertSame( 403, self::rest( 'PATCH', '/settings/articles', $valid, $editor )[0], 'editor cannot save settings' );
        $this->assertSame( 401, self::rest( 'GET', '/settings', array(), 0 )[0], 'anonymous cannot read settings' );

        foreach ( array( 'sidebar_show_nav_parents' => true, 'show_feedback_suggestion_email' => 'invalid email' ) as $key => $value ) {
            $input = $valid;
            $input['values'][ $key ] = $value;
            $this->assertSame( 400, self::rest( 'PATCH', '/settings/articles', $input, $admin )[0], "$key is rejected" );
        }
        $this->assertSame( $before, get_option( $option ), 'rejected requests write no values' );
    }

    public function test_saving_single_documentation_through_the_manager_moves_and_restores_the_existing_collection() {
        $admin = self::user( 'administrator' );
        $doc   = self::doc( 'Admin settings fixture' );
        $group = self::doc( 'Collection for settings fixture', $doc );

        try {
            $on = array( 'values' => array( DocsPress_Single_Documentation::SETTING => $doc ), 'expected_layout' => 0 );
            $this->assertSame( 200, self::rest( 'PATCH', '/settings/documentation', $on, $admin )[0], 'layout saves' );
            $this->assertSame( 0, (int) get_post( $group )->post_parent, 'collection moves to the root' );
            $on['expected_layout'] = $doc;
            $this->assertSame( 200, self::rest( 'PATCH', '/settings/documentation', $on, $admin )[0], 'layout save can be repeated' );
            $this->assertSame( 0, (int) get_post( $group )->post_parent, 'repeating the request keeps the collection at root' );

            $off = array( 'values' => array( DocsPress_Single_Documentation::SETTING => 0 ), 'expected_layout' => 0 );
            $off['expected_layout'] = $doc;
            $this->assertSame( 200, self::rest( 'PATCH', '/settings/documentation', $off, $admin )[0], 'layout can be turned off' );
            $this->assertSame( $doc, (int) get_post( $group )->post_parent, 'the collection regains its parent' );
        } finally {
            self::single_setting( 0 );
            wp_delete_post( $group, true );
            wp_delete_post( $doc, true );
        }
    }

    public function test_saving_the_unchanged_off_setting_restores_a_collection_after_an_interrupted_switch() {
        $admin = self::user( 'administrator' );
        $doc   = self::doc( 'Interrupted layout fixture' );
        $group = self::doc( 'Interrupted collection fixture' );
        add_post_meta( $group, DocsPress_Single_Documentation::PREVIOUS_PARENT, $doc );

        try {
            list( , $sections ) = self::rest( 'GET', '/settings', array(), $admin );
            $fields = array_column( $sections['documentation']['fields'], null, 'name' );
            $layout = $fields[ DocsPress_Single_Documentation::SETTING ];
            $this->assertSame( 0, $layout['value'], 'the interrupted layout still reads as off' );
            $this->assertSame( true, $layout['needsSave'] ?? false, 'the form can submit the unchanged layout' );

            $off = array( 'values' => array( DocsPress_Single_Documentation::SETTING => 0 ), 'expected_layout' => 0 );
            for ( $attempt = 0; $attempt < 2; ++$attempt ) {
                list( $status, $saved ) = self::rest( 'PATCH', '/settings/documentation', $off, $admin );
                $this->assertSame( 200, $status, 'saving the off setting succeeds' );
                $this->assertSame( $doc, wp_get_post_parent_id( $group ), 'the original parent is restored and stays restored' );
                $this->assertSame( '', get_post_meta( $group, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the restore record is cleared' );
                $fields = array_column( $saved['fields'], null, 'name' );
                $this->assertSame( false, $fields[ DocsPress_Single_Documentation::SETTING ]['needsSave'] ?? false, 'the form no longer needs to retry' );
            }
        } finally {
            wp_delete_post( $group, true );
            wp_delete_post( $doc, true );
        }
    }

    public function test_a_stale_settings_retry_cannot_turn_off_a_newer_single_documentation_selection() {
        $admin = self::user( 'administrator' );
        $other = wp_insert_user(
            array(
                'user_login' => 'layout-test-admin',
                'user_pass'  => wp_generate_password(),
                'role'       => 'administrator',
            )
        );
        $doc   = self::doc( 'New layout fixture' );
        $group = self::doc( 'Interrupted layout fixture' );
        $key   = DocsPress_Single_Documentation::SETTING;
        add_post_meta( $group, DocsPress_Single_Documentation::PREVIOUS_PARENT, $doc );

        try {
            list( , $sections ) = self::rest( 'GET', '/settings', array(), $admin );
            $fields = array_column( $sections['documentation']['fields'], null, 'name' );
            $this->assertSame( true, $fields[ $key ]['needsSave'], 'the first administrator can retry Off' );
            $expected = $fields[ $key ]['value'];

            $on = array( 'values' => array( $key => $doc ), 'expected_layout' => $expected );
            $this->assertSame( 200, self::rest( 'PATCH', '/settings/documentation', $on, $other )[0], 'another administrator turns the mode on' );

            $off = array( 'values' => array( $key => 0 ), 'expected_layout' => $expected );
            $this->assertSame( 409, self::rest( 'PATCH', '/settings/documentation', $off, $admin )[0], 'the stale form gets a conflict' );
            $this->assertSame( $doc, (int) get_option( 'docspress_v3_settings' )[ $key ], 'the newer selection is still stored' );
            $this->assertSame( 0, wp_get_post_parent_id( $group ), 'the collection stays at the root' );
        } finally {
            self::single_setting( 0 );
            wp_delete_post( $group, true );
            wp_delete_post( $doc, true );
        }
    }

    public function test_saving_the_unchanged_off_setting_reports_a_busy_hierarchy_and_can_be_retried() {
        $admin = self::user( 'administrator' );
        $doc   = self::doc( 'Busy layout fixture' );
        $group = self::doc( 'Busy collection fixture' );
        add_post_meta( $group, DocsPress_Single_Documentation::PREVIOUS_PARENT, $doc );
        $off   = array( 'values' => array( DocsPress_Single_Documentation::SETTING => 0 ), 'expected_layout' => 0 );
        $lock  = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock, 0 );

        try {
            $this->assertTrue( (bool) $token, 'the docs lock is held before the REST request' );
            try {
                list( $status, $error ) = self::rest( 'PATCH', '/settings/documentation', $off, $admin );
                $this->assertSame( 409, $status, 'saving a blocked layout returns a conflict' );
                $this->assertSame( 'Another request is changing these docs. Save again to retry.', $error['message'] ?? '', 'the conflict explains how to retry' );
                $this->assertSame( 0, wp_get_post_parent_id( $group ), 'the blocked collection is still at the root' );
            } finally {
                if ( $token ) {
                    DocsPress_Lock::release( $lock, '% ' . $token );
                }
            }
            $this->assertSame( 200, self::rest( 'PATCH', '/settings/documentation', $off, $admin )[0], 'the retry saves after the lock is released' );
            $this->assertSame( $doc, wp_get_post_parent_id( $group ), 'the retry restores the original parent' );
        } finally {
            wp_delete_post( $group, true );
            wp_delete_post( $doc, true );
        }
    }

    public function test_administrators_without_unfiltered_html_keep_stored_css_and_javascript_when_saving() {
        $admin    = self::user( 'administrator' );
        $fixtures = array(
            'export'   => array(
                'option' => 'docspress_v3_export',
                'values' => array( 'custom_css' => 'body { color: red; }', 'custom_js' => 'console.log("Export fixture");' ),
                'other'  => array( 'clean_html' => 'fixture pattern' ),
            ),
            'articles' => array(
                'option' => 'docspress_v3_single',
                'values' => array( 'ajax_custom_js' => 'console.log("AJAX fixture");' ),
                'other'  => array( 'show_anchor_links' => false ),
            ),
        );
        $restrict = static fn ( $caps, $cap ) => 'unfiltered_html' === $cap ? array( 'do_not_allow' ) : $caps;
        add_filter( 'map_meta_cap', $restrict, 10, 2 );

        try {
            foreach ( $fixtures as $section => $fixture ) {
                $option = $fixture['option'];
                $before = get_option( $option );
                update_option( $option, $fixture['values'] );
                try {
                    list( $status, $sections ) = self::rest( 'GET', '/settings', array(), $admin );
                    $this->assertSame( 200, $status, 'administrator reads settings' );
                    $fields = array_column( $sections[ $section ]['fields'], null, 'name' );
                    foreach ( $fixture['values'] as $name => $value ) {
                        $this->assertSame( $value, $fields[ $name ]['value'], "$name retains the stored value" );
                        $this->assertSame( true, $fields[ $name ]['readOnly'] ?? false, "$name is read-only" );
                    }

                    $changes = array_fill_keys( array_keys( $fixture['values'] ), 'changed' ) + $fixture['other'];
                    $this->assertSame( 200, self::rest( 'PATCH', "/settings/$section", array( 'values' => $changes ), $admin )[0], 'permitted edits still save' );
                    $after = get_option( $option );
                    foreach ( $fixture['values'] as $name => $value ) {
                        $this->assertSame( $value, $after[ $name ], "$name was not overwritten" );
                    }
                    $expected = 'export' === $section ? array( 'clean_html' => 'fixture pattern' ) : array( 'show_anchor_links' => 'off' );
                    $this->assertSame( $fixture['values'] + $expected, $after, 'the permitted value was saved' );
                } finally {
                    if ( false === $before ) {
                        delete_option( $option );
                    } else {
                        update_option( $option, $before );
                    }
                }
            }
        } finally {
            remove_filter( 'map_meta_cap', $restrict, 10 );
        }
    }

    public function test_restoring_collections_returns_a_conflict_when_the_database_rejects_writing_the_missing_mode_key() {
        global $wpdb;

        $admin = self::user( 'administrator' );
        $option = 'docspress_v3_settings';
        $key = DocsPress_Single_Documentation::SETTING;
        $meta = DocsPress_Single_Documentation::PREVIOUS_PARENT;
        $previous = (array) get_option( $option );
        $settings = $previous;
        unset( $settings[ $key ] );
        $settings['docs_slug'] = 'docs';
        update_option( $option, $settings );
        $doc = self::doc( 'Restore Write Failure Manual' );
        $group = self::doc( 'Restore Write Failure Collection' );
        add_post_meta( $group, $meta, $doc );

        $table = $wpdb->options;
        $reject = static fn ( $query ) => str_starts_with( $query, "UPDATE `$table`" ) && str_contains( $query, "'$option'" )
            ? "UPDATE $table SET option_value = option_value WHERE 1 = 0"
            : $query;
        $off = array( 'values' => array( $key => 0 ), 'expected_layout' => 0 );
        add_filter( 'query', $reject );
        try {
            list( $status, $error ) = self::rest( 'PATCH', '/settings/documentation', $off, $admin );
            $this->assertSame( 409, $status, 'the rejected write returns a conflict' );
            $this->assertSame( 'docspress_settings_not_saved', $error['code'] ?? null, 'the manager is told the settings were not saved' );
            $this->assertSame( 0, wp_get_post_parent_id( $group ), 'before returning, REST rolls the collection back to the root' );
            $this->assertSame( (string) $doc, get_post_meta( $group, $meta, true ), 'the collection remains recoverable' );
        } finally {
            remove_filter( 'query', $reject );
            do_action( 'shutdown' );
        }

        $this->assertSame( 200, self::rest( 'PATCH', '/settings/documentation', $off, $admin )[0], 'the next save can complete' );
        $this->assertSame( $doc, wp_get_post_parent_id( $group ), 'the collection is restored once the write succeeds' );
        wp_delete_post( $group, true );
        wp_delete_post( $doc, true );
        update_option( $option, $previous );
    }

    public function test_a_registered_settings_section_checks_permissions_on_list_and_save_and_sanitizes_before_writing() {
        $admin  = self::user( 'administrator' );
        $option = 'docspress_test_extension_label';
        $user   = new WP_User( $admin );
        $register = static function ( $sections ) use ( $option ) {
            $sections['example-preferences'] = array(
                'permission_callback' => static fn () => current_user_can( 'docspress_test_preferences' ),
                'read_callback'       => static fn () => array(
                    'label'  => 'Preferences',
                    'fields' => array(
                        array( 'name' => 'label', 'type' => 'text', 'label' => 'Label', 'value' => get_option( $option, '' ) ),
                    ),
                ),
                'sanitize_callback'   => static fn ( $values ) => isset( $values['label'] ) && 1 === count( $values )
                    ? array( 'label' => sanitize_text_field( $values['label'] ) )
                    : new WP_Error( 'unknown_field', 'Unknown field.', array( 'status' => 400 ) ),
                'save_callback'       => static function ( $values ) use ( $option ) {
                    update_option( $option, $values['label'] );
                },
            );
            return $sections;
        };
        $server = $GLOBALS['wp_rest_server'] ?? null;
        $GLOBALS['wp_rest_server'] = null;
        add_filter( 'docspress_manager_settings_sections', $register );
        try {
            $values = array( 'values' => array( 'label' => '<b>New label</b>' ) );
            list( , $sections ) = self::rest( 'GET', '/settings', array(), $admin );
            $this->assertTrue( ! isset( $sections['example-preferences'] ), 'the list omits a denied section' );
            $this->assertSame( 403, self::rest( 'PATCH', '/settings/example-preferences', $values, $admin )[0], 'denied patch' );
            $this->assertSame( false, get_option( $option ), 'denied patch writes nothing' );

            $user->add_cap( 'docspress_test_preferences' );
            list( , $sections ) = self::rest( 'GET', '/settings', array(), $admin );
            $this->assertSame( 'Preferences', $sections['example-preferences']['label'] ?? null, 'the permitted section appears' );
            list( $status, $saved ) = self::rest( 'PATCH', '/settings/example-preferences', $values, $admin );
            $this->assertSame( 200, $status, 'the registered route accepts a permitted patch' );
            $this->assertSame( 'New label', $saved['fields'][0]['value'] ?? null, 'the response shows the sanitized value' );
            $this->assertSame( 400, self::rest( 'PATCH', '/settings/example-preferences', array( 'values' => array( 'irrelevant' => 'value' ) ), $admin )[0], 'validation errors keep their status' );
            $this->assertSame( 'New label', get_option( $option ), 'invalid settings leave the saved value intact' );
            $this->assertSame( 404, self::rest( 'PATCH', '/settings/unregistered', $values, $admin )[0], 'unknown sections are not writable' );
        } finally {
            remove_filter( 'docspress_manager_settings_sections', $register );
            $GLOBALS['wp_rest_server'] = $server;
            $user->remove_cap( 'docspress_test_preferences' );
            delete_option( $option );
        }
    }
}
