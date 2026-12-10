<?php
/**
 * Settings for the DocsPress manager.
 *
 * @package docspress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Expose the settings still edited in DocsPress.
 */
class DocsPress_REST_Settings {
	public const CAPABILITY = 'manage_options';

	private const CORE_SECTIONS = 'documentation|articles|export';

	/**
	 * Register the read and update routes.
	 */
	public static function register_routes() {
		register_rest_route(
			'docspress/v1',
			'/manager/settings',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'read' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);
		register_rest_route(
			'docspress/v1',
			'/manager/settings/(?P<section>' . self::CORE_SECTIONS . ')',
			array(
				'methods'             => 'PATCH',
				'callback'            => array( __CLASS__, 'save' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'values'          => array(
						'required' => true,
						'type'     => 'object',
					),
					'expected_layout' => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
			)
		);
		foreach ( self::extensions() as $slug => $section ) {
			register_rest_route(
				'docspress/v1',
				'/manager/settings/' . $slug,
				array(
					'methods'             => 'PATCH',
					'callback'            => static fn ( $request ) => self::save_extension( $section, $request ),
					'permission_callback' => static function ( $request ) use ( $section ) {
						if ( ! self::can_manage() ) {
							return false;
						}
						$permission = $section['permission_callback']( $request );
						return is_wp_error( $permission ) ? $permission : true === $permission;
					},
					'args'                => array(
						'values' => array(
							'required' => true,
							'type'     => 'object',
						),
					),
				)
			);
		}
	}

	/**
	 * Keep the capability required by the classic settings page.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Read each form the current user can access.
	 *
	 * @param WP_REST_Request $request Settings list request.
	 * @return array
	 */
	public static function read( $request ) {
		$sections = array_map( array( __CLASS__, 'describe' ), self::sections() );
		foreach ( self::accessible_extensions( $request ) as $slug => $section ) {
			$sections[ $slug ] = array( 'extension' => true ) + $section['read_callback']( $request );
		}
		return $sections;
	}

	/**
	 * Register extension sections of the manager settings.
	 *
	 * @return array
	 */
	private static function extensions() {
		/**
		 * Add sections keyed by a unique lowercase slug starting with a letter.
		 *
		 * Each section has permission_callback( WP_REST_Request ), which returns true for
		 * access, false to deny it, or a WP_Error. The Settings screen still requires
		 * manage_options. Use read_callback( WP_REST_Request ) to return the current
		 * label and fields. sanitize_callback( array $values, WP_REST_Request ) returns
		 * a sanitized partial update or WP_Error. save_callback( array $values,
		 * WP_REST_Request ) persists the update and returns a WP_Error on failure.
		 * Optional script is a registered handle for a custom section component.
		 *
		 * @param array $sections Extension section definitions.
		 */
		$sections = apply_filters( 'docspress_manager_settings_sections', array() );
		return array_filter(
			$sections,
			static fn ( $section, $slug ) =>
				preg_match( '/^[a-z][a-z0-9_-]*$/D', $slug ) &&
				! preg_match( '/^(?:' . self::CORE_SECTIONS . ')$/D', $slug ) &&
				is_callable( $section['permission_callback'] ?? null ) &&
				is_callable( $section['read_callback'] ?? null ) &&
				is_callable( $section['sanitize_callback'] ?? null ) &&
				is_callable( $section['save_callback'] ?? null ),
			ARRAY_FILTER_USE_BOTH
		);
	}

	/**
	 * Get accessible extension sections for the REST list or the Docs admin page.
	 *
	 * @param WP_REST_Request|null $request Settings list request.
	 * @return array Allowed extension definitions keyed by slug.
	 */
	public static function accessible_extensions( $request = null ) {
		if ( ! self::can_manage() ) {
			return array();
		}

		$request = $request ?? new WP_REST_Request( 'GET', '/docspress/v1/manager/settings' );
		return array_filter( self::extensions(), static fn ( $section ) => true === $section['permission_callback']( $request ) );
	}

	/**
	 * Sanitize a partial update before handing it to the extension to save.
	 *
	 * @param array           $section Extension section definition.
	 * @param WP_REST_Request $request Section update request.
	 * @return array|WP_Error
	 */
	private static function save_extension( $section, $request ) {
		$values = $section['sanitize_callback']( (array) $request['values'], $request );
		if ( is_wp_error( $values ) ) {
			return $values;
		}

		$result = $section['save_callback']( $values, $request );
		return is_wp_error( $result ) ? $result : $section['read_callback']( $request );
	}

	/**
	 * Save only submitted settings, preserving keys only used by older templates.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function save( $request ) {
		$section = self::sections()[ $request->get_url_params()['section'] ];
		$option  = DocsPress_Settings_Upgrade::option_name( $section['option'] );
		$fields  = $section['fields'];
		$stored  = (array) get_option( $option, array() );
		$values  = (array) $request['values'];
		$changes = array();

		foreach ( $values as $name => $value ) {
			if ( ! isset( $fields[ $name ] ) ) {
				return new WP_Error( 'docspress_invalid_settings', __( 'This setting is unavailable.', 'docspress' ), array( 'status' => 400 ) );
			}

			$field = $fields[ $name ];
			if ( ! empty( $field['readOnly'] ) ) {
				continue;
			}

			$value = self::validate( $value, $field, $name );
			if ( is_wp_error( $value ) ) {
				return $value;
			}

			if ( self::value( $stored[ $name ] ?? null, $field ) !== $value ) {
				$changes[ $name ] = 'toggle' === $field['type'] ? ( $value ? 'on' : 'off' ) : $value;
			}
		}

		$settings    = array_replace( $stored, $changes );
		$layout      = DocsPress_Single_Documentation::SETTING;
		$save_layout = array_key_exists( $layout, $values );
		$expected    = static fn () => $request['expected_layout'];
		if ( $save_layout ) {
			if ( ! is_int( $request['expected_layout'] ) ) {
				return new WP_Error( 'docspress_missing_layout', __( 'Reload settings before saving the documentation mode.', 'docspress' ), array( 'status' => 400 ) );
			}
			$settings[ $layout ] = (int) $values[ $layout ];
			add_filter( 'docspress_expected_layout', $expected );
		}

		if ( $changes || $save_layout ) {
			$message       = null;
			$capture_error = static function ( $reason ) use ( &$message ) {
				$message = $reason;
			};
			add_action( 'docspress_layout_save_error', $capture_error );
			try {
				$updated = update_option( $option, $settings );
			} finally {
				remove_action( 'docspress_layout_save_error', $capture_error );
				remove_filter( 'docspress_expected_layout', $expected );
			}

			$rolled_back = ! $updated && $save_layout && null === $message && DocsPress_Single_Documentation::rollback_settings_write();
			if ( null !== $message || ( ! $updated && $changes ) || $rolled_back ) {
				return new WP_Error(
					'docspress_settings_not_saved',
					$message ?? __( 'Settings could not be saved. Check your changes and try again.', 'docspress' ),
					array( 'status' => 409 )
				);
			}
		}

		return self::describe( $section );
	}

	/**
	 * Validate values against the same fields offered by the form.
	 *
	 * @param mixed  $value Submitted value.
	 * @param array  $field Field definition.
	 * @param string $name Field name.
	 * @return mixed
	 */
	private static function validate( $value, $field, $name ) {
		$type = $field['type'];
		if (
			( 'toggle' === $type && is_bool( $value ) ) ||
			( 'select' === $type && ( is_int( $value ) || is_string( $value ) ) && array_key_exists( $value, $field['options'] ) ) ||
			( 'email' === $type && is_string( $value ) && ( '' === $value || is_email( $value ) ) ) ||
			( in_array( $type, array( 'text', 'textarea' ), true ) && is_string( $value ) )
		) {
			if ( 'select' === $type ) {
				return is_int( $field['default'] ) ? (int) $value : (string) $value;
			}
			if ( 'text' === $type ) {
				return sanitize_text_field( $value );
			}
			return $value;
		}

		return new WP_Error(
			'docspress_invalid_setting',
			// translators: %s - field label.
			sprintf( __( 'Enter a valid value for %s.', 'docspress' ), $field['label'] ),
			array(
				'status' => 400,
				'field'  => $name,
			)
		);
	}

	/**
	 * Return a form without its storage details.
	 *
	 * @param array $section Section definition.
	 * @return array
	 */
	private static function describe( $section ) {
		$option = DocsPress_Settings_Upgrade::option_name( $section['option'] );
		$stored = (array) get_option( $option, array() );
		$fields = array();
		foreach ( $section['fields'] as $name => $field ) {
			$field['value'] = self::value( $stored[ $name ] ?? null, $field );
			$field['name']  = $name;
			unset( $field['default'] );

			if ( DocsPress_Single_Documentation::SETTING === $name && 0 === $field['value'] && DocsPress_Single_Documentation::has_restore_records() ) {
				$field['needsSave'] = true;
			}

			if ( isset( $field['options'] ) ) {
				$options = array();
				foreach ( $field['options'] as $value => $label ) {
					$options[] = array(
						'value' => $value,
						'label' => $label,
					);
				}
				$field['options'] = $options;
			}

			$fields[] = $field;
		}

		return array(
			'label'  => $section['label'],
			'fields' => $fields,
		);
	}

	/**
	 * Normalize saved values for form controls, including migrated 2.x settings.
	 *
	 * @param mixed $value Stored value.
	 * @param array $field Field definition.
	 * @return mixed
	 */
	private static function value( $value, $field ) {
		$default = $field['default'];
		$value   = is_scalar( $value ) ? $value : $default;

		if ( 'toggle' === $field['type'] ) {
			return 'off' !== $value && (bool) $value;
		}
		if ( 'select' === $field['type'] ) {
			$value = 'off' === $value ? '' : ( true === $value ? 'on' : (string) $value );
			if ( ! array_key_exists( $value, $field['options'] ) ) {
				return $default;
			}
			return is_int( $default ) ? (int) $value : $value;
		}

		return (string) $value;
	}

	/**
	 * Settings that affect the current plugin.
	 *
	 * @return array
	 */
	private static function sections() {
		require_once __DIR__ . '/../class-export.php';
		$export   = new DocsPress_Export();
		$sections = array(
			'documentation' => array(
				'label'  => __( 'Documentation', 'docspress' ),
				'option' => 'docspress_settings',
				'fields' => array(
					'docs_page_id' => array(
						'label'   => __( 'Documentation archive page', 'docspress' ),
						'help'    => __( 'The selected page’s URL becomes the documentation archive. Only its content appears above the docs. If the archive returns 404, resave Settings → Permalinks in WordPress.', 'docspress' ),
						'type'    => 'select',
						'default' => 0,
						'options' => self::archive_pages(),
					),
					DocsPress_Single_Documentation::SETTING => array(
						'label'   => __( 'Single documentation', 'docspress' ),
						'help'    => __( 'Move this documentation’s collections to the root and redirect their old URLs. Turn this off to restore the previous structure.', 'docspress' ),
						'type'    => 'select',
						'default' => 0,
						'options' => self::documentation_layout_options(),
					),
				),
			),
			'articles'      => array(
				'label'  => __( 'Article features', 'docspress' ),
				'option' => 'docspress_single',
				'fields' => array(
					'show_comments'                  => array(
						'label'   => __( 'Comments', 'docspress' ),
						'help'    => __( 'Show comments when the article template includes a Comments block.', 'docspress' ),
						'type'    => 'toggle',
						'default' => DocsPress_Settings_Upgrade::has_legacy_settings(),
					),
					'show_anchor_links'              => array(
						'label'   => __( 'Heading anchors', 'docspress' ),
						'type'    => 'toggle',
						'default' => true,
					),
					'show_feedback_buttons' => array(
						'label'   => __( 'Helpfulness buttons', 'docspress' ),
						'type'    => 'toggle',
						'default' => true,
					),
					'show_feedback_buttons_likes' => array(
						'label'   => __( 'Show vote counts', 'docspress' ),
						'type'    => 'toggle',
						'default' => true,
					),
					'show_feedback_suggestion' => array(
						'label'   => __( 'Suggestion form', 'docspress' ),
						'type'    => 'toggle',
						'default' => false,
					),
					'feedback_email'                 => array(
						'label'   => __( 'Email new suggestions', 'docspress' ),
						'help'    => __( 'Every suggestion appears in the feedback inbox.', 'docspress' ),
						'type'    => 'toggle',
						'default' => true,
					),
					'show_feedback_suggestion_email' => array(
						'label'       => __( 'Feedback notification email', 'docspress' ),
						'help'        => __( 'Leave empty to use the site administration email.', 'docspress' ),
						'placeholder' => get_option( 'admin_email' ),
						'type'        => 'email',
						'default'     => '',
					),
					'sidebar_show_search'            => array(
						'label'   => __( 'Search', 'docspress' ),
						'type'    => 'select',
						'default' => 'on',
						'options' => array(
							''          => __( 'Off', 'docspress' ),
							'on'        => __( 'DocsPress search', 'docspress' ),
							'docsearch' => __( 'DocSearch by Algolia', 'docspress' ),
						),
					),
					'docsearch_app_id'               => array(
						'label'   => __( 'DocSearch app ID', 'docspress' ),
						'type'    => 'text',
						'default' => '',
					),
					'docsearch_api_key'              => array(
						'label'   => __( 'DocSearch API key', 'docspress' ),
						'type'    => 'text',
						'default' => '',
					),
					'docsearch_index_name'           => array(
						'label'   => __( 'DocSearch index name', 'docspress' ),
						'type'    => 'text',
						'default' => '',
					),
					'ajax'                           => array(
						'label'   => __( 'AJAX navigation', 'docspress' ),
						'type'    => 'toggle',
						'default' => true,
					),
					'ajax_custom_js'                 => array(
						'label'   => __( 'AJAX custom JavaScript', 'docspress' ),
						'help'    => __( 'Run JavaScript after an article loads via AJAX. The new page is available as new_page.', 'docspress' ),
						'type'    => 'textarea',
						'default' => '',
					),
				),
			),
			'export' => array(
				'label'  => __( 'HTML export', 'docspress' ),
				'option' => 'docspress_export',
				'fields' => array(
					'custom_css' => array(
						'label'   => __( 'Custom CSS', 'docspress' ),
						'type'    => 'textarea',
						'default' => $export->custom_css,
					),
					'custom_js'  => array(
						'label'   => __( 'Custom JavaScript', 'docspress' ),
						'type'    => 'textarea',
						'default' => $export->custom_js,
					),
					'clean_html' => array(
						'label'   => __( 'HTML cleanup patterns', 'docspress' ),
						'help'    => __( 'Enter one regular expression per line.', 'docspress' ),
						'type'    => 'textarea',
						'default' => $export->clean_html_regexp,
					),
				),
			),
		);

		if ( ! current_user_can( 'unfiltered_html' ) ) {
			$sections['articles']['fields']['ajax_custom_js']['readOnly'] = true;
			$sections['export']['fields']['custom_css']['readOnly']       = true;
			$sections['export']['fields']['custom_js']['readOnly']        = true;
		}

		return $sections;
	}

	/**
	 * Select published pages, keeping a previously saved selection available.
	 *
	 * @return array
	 */
	private static function archive_pages() {
		$options = array( 0 => __( 'Use the default archive', 'docspress' ) );
		$current = (int) docspress()->get_option( 'docs_page_id', 'docspress_settings', 0 );

		foreach ( get_pages() as $page ) {
			$options[ $page->ID ] = $page->post_title;
		}
		if ( $current && ! isset( $options[ $current ] ) ) {
			$options[ $current ] = __( 'Current archive page', 'docspress' );
		}
		return $options;
	}

	/**
	 * Existing documentation eligible for the single documentation layout.
	 *
	 * @return array
	 */
	private static function documentation_layout_options() {
		$options = array( 0 => __( 'Keep documentation in URLs', 'docspress' ) );
		$current = DocsPress_Single_Documentation::id();

		foreach ( DocsPress_Help_Center::get_documentation_ids() as $id ) {
			if ( DocsPress_Markdown::is_public( get_post( $id ) ) ) {
				$options[ $id ] = get_the_title( $id );
			}
		}

		if ( $current && ! isset( $options[ $current ] ) ) {
			$current_title       = get_the_title( $current );
			$options[ $current ] = '' === $current_title ? __( 'Current documentation', 'docspress' ) : $current_title;
		}
		return $options;
	}
}

add_action( 'rest_api_init', array( 'DocsPress_REST_Settings', 'register_routes' ) );
