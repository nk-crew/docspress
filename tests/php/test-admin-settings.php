<?php
/**
 * Settings routes used by the full-screen manager.
 *
 * @package docspress
 */

// phpcs:disable

docspress_test(
    'the manager exposes current settings and keeps saved legacy values on save and retry',
    function () {
        $admin  = docspress_user( 'administrator' );
        $option = 'docspress_v3_single';
        $before = get_option( $option );
        update_option( $option, array( 'show_comments' => 'off', 'sidebar_show_nav_parents' => 'on', 'show_anchor_links' => 'on' ) );
        try {
            list( $status, $sections ) = docspress_rest( 'GET', '/settings', array(), $admin );
            docspress_same( 200, $status, 'administrator reads settings' );
            $fields = array_column( $sections['articles']['fields'], 'value', 'name' );
            docspress_same( false, $fields['show_comments'], 'saved toggle value is decoded' );
            docspress_same( true, $fields['show_anchor_links'], 'current setting is editable' );
            docspress_assert( ! array_key_exists( 'sidebar_show_nav_parents', $fields ), 'legacy navigation toggle is absent' );
            docspress_assert( ! array_key_exists( 'archive', $sections ), 'legacy archive controls are absent' );

            $values = array( 'values' => array( 'show_anchor_links' => false ) );
            for ( $attempt = 0; $attempt < 2; ++$attempt ) {
                list( $status, $saved ) = docspress_rest( 'PATCH', '/settings/articles', $values, $admin );
                docspress_same( 200, $status, 'saving the same value again succeeds' );
                docspress_same( false, array_column( $saved['fields'], 'value', 'name' )['show_anchor_links'], 'response shows the saved value' );
            }
            docspress_same(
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
);

docspress_test(
    'settings reject edits from Editors and reject invalid or hidden fields before any write',
    function () {
        $admin  = docspress_user( 'administrator' );
        $editor = docspress_user( 'editor' );
        $option = 'docspress_v3_single';
        $before = get_option( $option );
        $valid  = array( 'values' => array( 'show_anchor_links' => false ) );

        docspress_same( 403, docspress_rest( 'GET', '/settings', array(), $editor )[0], 'editor cannot read settings' );
        docspress_same( 403, docspress_rest( 'PATCH', '/settings/articles', $valid, $editor )[0], 'editor cannot save settings' );
        docspress_same( 401, docspress_rest( 'GET', '/settings', array(), 0 )[0], 'anonymous cannot read settings' );

        foreach ( array( 'sidebar_show_nav_parents' => true, 'show_feedback_suggestion_email' => 'invalid email' ) as $key => $value ) {
            $input = $valid;
            $input['values'][ $key ] = $value;
            docspress_same( 400, docspress_rest( 'PATCH', '/settings/articles', $input, $admin )[0], "$key is rejected" );
        }
        docspress_same( $before, get_option( $option ), 'rejected requests write no values' );
    }
);

docspress_test(
    'saving single documentation through the manager moves and restores the existing collection',
    function () {
        $admin = docspress_user( 'administrator' );
        $doc   = docspress_doc( 'Admin settings fixture' );
        $group = docspress_doc( 'Collection for settings fixture', $doc );

        try {
            $on = array( 'values' => array( DocsPress_Single_Documentation::SETTING => $doc ), 'expected_layout' => 0 );
            docspress_same( 200, docspress_rest( 'PATCH', '/settings/documentation', $on, $admin )[0], 'layout saves' );
            docspress_same( 0, (int) get_post( $group )->post_parent, 'collection moves to the root' );
            $on['expected_layout'] = $doc;
            docspress_same( 200, docspress_rest( 'PATCH', '/settings/documentation', $on, $admin )[0], 'layout save can be repeated' );
            docspress_same( 0, (int) get_post( $group )->post_parent, 'repeating the request keeps the collection at root' );

            $off = array( 'values' => array( DocsPress_Single_Documentation::SETTING => 0 ), 'expected_layout' => 0 );
            $off['expected_layout'] = $doc;
            docspress_same( 200, docspress_rest( 'PATCH', '/settings/documentation', $off, $admin )[0], 'layout can be turned off' );
            docspress_same( $doc, (int) get_post( $group )->post_parent, 'the collection regains its parent' );
        } finally {
            docspress_single_setting( 0 );
            wp_delete_post( $group, true );
            wp_delete_post( $doc, true );
        }
    }
);

docspress_test(
    'saving the unchanged off setting restores a collection after an interrupted switch',
    function () {
        $admin = docspress_user( 'administrator' );
        $doc   = docspress_doc( 'Interrupted layout fixture' );
        $group = docspress_doc( 'Interrupted collection fixture' );
        add_post_meta( $group, DocsPress_Single_Documentation::PREVIOUS_PARENT, $doc );

        try {
            list( , $sections ) = docspress_rest( 'GET', '/settings', array(), $admin );
            $fields = array_column( $sections['documentation']['fields'], null, 'name' );
            $layout = $fields[ DocsPress_Single_Documentation::SETTING ];
            docspress_same( 0, $layout['value'], 'the interrupted layout still reads as off' );
            docspress_same( true, $layout['needsSave'] ?? false, 'the form can submit the unchanged layout' );

            $off = array( 'values' => array( DocsPress_Single_Documentation::SETTING => 0 ), 'expected_layout' => 0 );
            for ( $attempt = 0; $attempt < 2; ++$attempt ) {
                list( $status, $saved ) = docspress_rest( 'PATCH', '/settings/documentation', $off, $admin );
                docspress_same( 200, $status, 'saving the off setting succeeds' );
                docspress_same( $doc, wp_get_post_parent_id( $group ), 'the original parent is restored and stays restored' );
                docspress_same( '', get_post_meta( $group, DocsPress_Single_Documentation::PREVIOUS_PARENT, true ), 'the restore record is cleared' );
                $fields = array_column( $saved['fields'], null, 'name' );
                docspress_same( false, $fields[ DocsPress_Single_Documentation::SETTING ]['needsSave'] ?? false, 'the form no longer needs to retry' );
            }
        } finally {
            wp_delete_post( $group, true );
            wp_delete_post( $doc, true );
        }
    }
);

docspress_test(
    'a stale settings retry cannot turn off a newer single documentation selection',
    function () {
        $admin = docspress_user( 'administrator' );
        $other = wp_insert_user(
            array(
                'user_login' => 'layout-test-admin',
                'user_pass'  => wp_generate_password(),
                'role'       => 'administrator',
            )
        );
        $doc   = docspress_doc( 'New layout fixture' );
        $group = docspress_doc( 'Interrupted layout fixture' );
        $key   = DocsPress_Single_Documentation::SETTING;
        add_post_meta( $group, DocsPress_Single_Documentation::PREVIOUS_PARENT, $doc );

        try {
            list( , $sections ) = docspress_rest( 'GET', '/settings', array(), $admin );
            $fields = array_column( $sections['documentation']['fields'], null, 'name' );
            docspress_same( true, $fields[ $key ]['needsSave'], 'the first administrator can retry Off' );
            $expected = $fields[ $key ]['value'];

            $on = array( 'values' => array( $key => $doc ), 'expected_layout' => $expected );
            docspress_same( 200, docspress_rest( 'PATCH', '/settings/documentation', $on, $other )[0], 'another administrator turns the mode on' );

            $off = array( 'values' => array( $key => 0 ), 'expected_layout' => $expected );
            docspress_same( 409, docspress_rest( 'PATCH', '/settings/documentation', $off, $admin )[0], 'the stale form gets a conflict' );
            docspress_same( $doc, (int) get_option( 'docspress_v3_settings' )[ $key ], 'the newer selection is still stored' );
            docspress_same( 0, wp_get_post_parent_id( $group ), 'the collection stays at the root' );
        } finally {
            docspress_single_setting( 0 );
            wp_delete_post( $group, true );
            wp_delete_post( $doc, true );
        }
    }
);

docspress_test(
    'saving the unchanged off setting reports a busy hierarchy and can be retried',
    function () {
        $admin = docspress_user( 'administrator' );
        $doc   = docspress_doc( 'Busy layout fixture' );
        $group = docspress_doc( 'Busy collection fixture' );
        add_post_meta( $group, DocsPress_Single_Documentation::PREVIOUS_PARENT, $doc );
        $off   = array( 'values' => array( DocsPress_Single_Documentation::SETTING => 0 ), 'expected_layout' => 0 );
        $lock  = DocsPress_Lock::DOCS_WRITE_OPTION;
        $token = DocsPress_Lock::acquire( $lock, 0 );

        try {
            docspress_assert( (bool) $token, 'the docs lock is held before the REST request' );
            try {
                list( $status, $error ) = docspress_rest( 'PATCH', '/settings/documentation', $off, $admin );
                docspress_same( 409, $status, 'saving a blocked layout returns a conflict' );
                docspress_same( 'Another request is changing these docs. Save again to retry.', $error['message'] ?? '', 'the conflict explains how to retry' );
                docspress_same( 0, wp_get_post_parent_id( $group ), 'the blocked collection is still at the root' );
            } finally {
                if ( $token ) {
                    DocsPress_Lock::release( $lock, '% ' . $token );
                }
            }
            docspress_same( 200, docspress_rest( 'PATCH', '/settings/documentation', $off, $admin )[0], 'the retry saves after the lock is released' );
            docspress_same( $doc, wp_get_post_parent_id( $group ), 'the retry restores the original parent' );
        } finally {
            wp_delete_post( $group, true );
            wp_delete_post( $doc, true );
        }
    }
);

docspress_test(
    'administrators without unfiltered HTML keep stored CSS and JavaScript when saving',
    function () {
        $admin    = docspress_user( 'administrator' );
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
                    list( $status, $sections ) = docspress_rest( 'GET', '/settings', array(), $admin );
                    docspress_same( 200, $status, 'administrator reads settings' );
                    $fields = array_column( $sections[ $section ]['fields'], null, 'name' );
                    foreach ( $fixture['values'] as $name => $value ) {
                        docspress_same( $value, $fields[ $name ]['value'], "$name retains the stored value" );
                        docspress_same( true, $fields[ $name ]['readOnly'] ?? false, "$name is read-only" );
                    }

                    $changes = array_fill_keys( array_keys( $fixture['values'] ), 'changed' ) + $fixture['other'];
                    docspress_same( 200, docspress_rest( 'PATCH', "/settings/$section", array( 'values' => $changes ), $admin )[0], 'permitted edits still save' );
                    $after = get_option( $option );
                    foreach ( $fixture['values'] as $name => $value ) {
                        docspress_same( $value, $after[ $name ], "$name was not overwritten" );
                    }
                    $expected = 'export' === $section ? array( 'clean_html' => 'fixture pattern' ) : array( 'show_anchor_links' => 'off' );
                    docspress_same( $fixture['values'] + $expected, $after, 'the permitted value was saved' );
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
);

docspress_test(
    'restoring collections returns a conflict when the database rejects writing the missing mode key',
    function () {
        global $wpdb;

        $admin = docspress_user( 'administrator' );
        $option = 'docspress_v3_settings';
        $key = DocsPress_Single_Documentation::SETTING;
        $meta = DocsPress_Single_Documentation::PREVIOUS_PARENT;
        $previous = (array) get_option( $option );
        $settings = $previous;
        unset( $settings[ $key ] );
        $settings['docs_slug'] = 'docs';
        update_option( $option, $settings );
        $doc = docspress_doc( 'Restore Write Failure Manual' );
        $group = docspress_doc( 'Restore Write Failure Collection' );
        add_post_meta( $group, $meta, $doc );

        $table = $wpdb->options;
        $reject = static fn ( $query ) => str_starts_with( $query, "UPDATE `$table`" ) && str_contains( $query, "'$option'" )
            ? "UPDATE $table SET option_value = option_value WHERE 1 = 0"
            : $query;
        $off = array( 'values' => array( $key => 0 ), 'expected_layout' => 0 );
        add_filter( 'query', $reject );
        try {
            list( $status, $error ) = docspress_rest( 'PATCH', '/settings/documentation', $off, $admin );
            docspress_same( 409, $status, 'the rejected write returns a conflict' );
            docspress_same( 'docspress_settings_not_saved', $error['code'] ?? null, 'the manager is told the settings were not saved' );
            docspress_same( 0, wp_get_post_parent_id( $group ), 'before returning, REST rolls the collection back to the root' );
            docspress_same( (string) $doc, get_post_meta( $group, $meta, true ), 'the collection remains recoverable' );
        } finally {
            remove_filter( 'query', $reject );
            do_action( 'shutdown' );
        }

        docspress_same( 200, docspress_rest( 'PATCH', '/settings/documentation', $off, $admin )[0], 'the next save can complete' );
        docspress_same( $doc, wp_get_post_parent_id( $group ), 'the collection is restored once the write succeeds' );
        wp_delete_post( $group, true );
        wp_delete_post( $doc, true );
        update_option( $option, $previous );
    }
);

docspress_test(
    'a registered settings section checks permissions on list and save and sanitizes before writing',
    function () {
        $admin  = docspress_user( 'administrator' );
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
            list( , $sections ) = docspress_rest( 'GET', '/settings', array(), $admin );
            docspress_assert( ! isset( $sections['example-preferences'] ), 'the list omits a denied section' );
            docspress_same( 403, docspress_rest( 'PATCH', '/settings/example-preferences', $values, $admin )[0], 'denied patch' );
            docspress_same( false, get_option( $option ), 'denied patch writes nothing' );

            $user->add_cap( 'docspress_test_preferences' );
            list( , $sections ) = docspress_rest( 'GET', '/settings', array(), $admin );
            docspress_same( 'Preferences', $sections['example-preferences']['label'] ?? null, 'the permitted section appears' );
            list( $status, $saved ) = docspress_rest( 'PATCH', '/settings/example-preferences', $values, $admin );
            docspress_same( 200, $status, 'the registered route accepts a permitted patch' );
            docspress_same( 'New label', $saved['fields'][0]['value'] ?? null, 'the response shows the sanitized value' );
            docspress_same( 400, docspress_rest( 'PATCH', '/settings/example-preferences', array( 'values' => array( 'irrelevant' => 'value' ) ), $admin )[0], 'validation errors keep their status' );
            docspress_same( 'New label', get_option( $option ), 'invalid settings leave the saved value intact' );
            docspress_same( 404, docspress_rest( 'PATCH', '/settings/unregistered', $values, $admin )[0], 'unknown sections are not writable' );
        } finally {
            remove_filter( 'docspress_manager_settings_sections', $register );
            $GLOBALS['wp_rest_server'] = $server;
            $user->remove_cap( 'docspress_test_preferences' );
            delete_option( $option );
        }
    }
);
