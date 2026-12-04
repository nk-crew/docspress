<?php
/**
 * Settings.
 *
 * @package @@plugin_name
 */

/**
 * Settings Class
 */
class DocsPress_Settings {
    /**
     * Settings API
     *
     * @var DocsPress_Settings_API
     */
    public $settings_api;

    /**
     * Construct
     */
    public function __construct() {
        $this->settings_api = new DocsPress_Settings_API();

        add_action( 'admin_init', array( $this, 'admin_init' ) );
        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
    }

    /**
     * Initialize the settings
     */
    public function admin_init() {

        // set the settings.
        $this->settings_api->set_sections( $this->get_settings_sections() );
        $this->settings_api->set_fields( $this->get_settings_fields() );

        // initialize settings.
        $this->settings_api->admin_init();
    }

    /**
     * Register the admin settings menu
     */
    public function admin_menu() {
        add_submenu_page(
            '@@text_domain',
            __( 'DocsPress Settings', '@@text_domain' ),
            __( 'Settings', '@@text_domain' ),
            'manage_options',
            'docspress-settings',
            array( $this, 'plugin_page' )
        );
    }

    /**
     * Plugin settings sections
     *
     * @return array
     */
    public function get_settings_sections() {
        $legacy   = DocsPress_Template_Loader::uses_legacy_templates();
        $sections = array(
            array(
                'id'    => 'docspress_v3_settings',
                'tab'   => 'docspress_settings',
                'title' => __( 'General', '@@text_domain' ),
            ),
            array(
                'id'    => 'docspress_v3_single',
                'tab'   => 'docspress_single',
                'title' => __( 'Single Document', '@@text_domain' ),
            ),
            array(
                'id'    => 'docspress_v3_export',
                'tab'   => 'docspress_export',
                'title' => __( 'Export', '@@text_domain' ),
            ),
        );

        if ( $legacy ) {
            array_splice(
                $sections,
                2,
                0,
                array(
                    array(
                        'id'    => 'docspress_v3_archive',
                        'tab'   => 'docspress_archive',
                        'title' => __( 'Archive', '@@text_domain' ),
                    ),
                )
            );
        }

        return $sections;
    }

    /**
     * Returns all the settings fields
     *
     * @return array settings fields
     */
    public function get_settings_fields() {
        include_once __DIR__ . '/../class-export.php';
        $export_class = new DocsPress_Export();

        // Navigation settings change only the 2.x PHP templates a theme overrides. Elsewhere their rows
        // stay hidden in the form, so saving the screen keeps their values for such a theme.
        $legacy_only = DocsPress_Template_Loader::uses_legacy_templates() ? array() : array( 'class' => 'hidden' );

        $settings_fields = array(
            'docspress_v3_settings' => array(
                array(
                    'name'    => 'docs_page_id',
                    'label'   => __( 'Documentation Archive Page', '@@text_domain' ),
                    'desc'    => __( 'The documentation archive replaces the selected page. Only the page content appears above the list. <br> If you see the 404 error, please go to Settings > Permalinks and press "Save Changes" button.', '@@text_domain' ),
                    'type'    => 'select',
                    'options' => $this->get_pages(),
                ),
                array(
                    'name'              => DocsPress_Single_Documentation::SETTING,
                    'label'             => __( 'Single documentation', '@@text_domain' ),
                    'desc'              => __( 'Move this documentation’s collections to the root and redirect their old URLs. Turn this off to restore the previous structure.', '@@text_domain' ),
                    'type'              => 'select',
                    'options'           => $this->documentation_layout_options(),
                ),
            ),
            'docspress_v3_single' => array(
                array(
                    'name'    => 'show_comments',
                    'label'   => __( 'Display Comments', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'on',
                ),
                array(
                    'name'    => 'show_feedback_buttons',
                    'label'   => __( 'Display Feedback Buttons', '@@text_domain' ),
                    'desc'    => __( 'Helpful feedback', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'on',
                ),
                array(
                    'name'    => 'show_feedback_buttons_likes',
                    'desc'    => __( 'Display Likes / Dislikes Count', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'on',
                ),
                array(
                    'name'    => 'show_feedback_suggestion',
                    'desc'    => __( 'Display Suggestion Form After Like', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'off',
                ),
                array(
                    'name'        => 'show_feedback_suggestion_email',
                    'desc'        => __( 'Suggestion Email', '@@text_domain' ),
                    'type'        => 'text',
                    'placeholder' => get_option( 'admin_email' ),
                    'default'     => '',
                ),
                array(
                    'name'    => 'feedback_email',
                    'desc'    => __( 'Email Each New Suggestion. Every suggestion is saved in Docs → Feedback either way.', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'on',
                ),
                array(
                    'name'    => 'show_anchor_links',
                    'label'   => __( 'Display Heading Anchors', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'on',
                ),
                array(
                    'name'    => 'sidebar',
                    'label'   => __( 'Sidebar', '@@text_domain' ),
                    'type'    => 'html',
                ),
                array(
                    'name'    => 'sidebar_show_search',
                    'label'   => __( 'Display Search', '@@text_domain' ),
                    'type'    => 'select',
                    'default' => 'on',
                    'options' => array(
                        ''          => __( 'Disable', '@@text_domain' ),
                        'on'        => __( 'Enable', '@@text_domain' ),
                        'docsearch' => __( 'DocSearch by Algolia', '@@text_domain' ),
                    ),
                ),
                array(
                    'name' => 'docsearch_app_id',
                    'desc' => __( 'DocSearch App ID', '@@text_domain' ),
                    'type' => 'text',
                ),
                array(
                    'name' => 'docsearch_api_key',
                    'desc' => __( 'DocSearch API Key', '@@text_domain' ),
                    'type' => 'text',
                ),
                array(
                    'name' => 'docsearch_index_name',
                    'desc' => __( 'DocSearch Index Name', '@@text_domain' ),
                    'type' => 'text',
                ),
                array(
                    'name'    => 'sidebar_show_nav_parents',
                    'label'   => __( 'Display Parent Links', '@@text_domain' ),
                    'desc'    => __( 'Deprecated. Show parent links and search all docs in legacy PHP templates.', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'off',
                ) + $legacy_only,
                array(
                    'name'    => 'sidebar_show_nav_childs',
                    'label'   => __( 'Display Child Links', '@@text_domain' ),
                    'desc'    => __( 'Deprecated. Always show child links in legacy PHP templates.', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'off',
                ) + $legacy_only,
                array(
                    'name'    => 'sidebar_show_nav_number_of_childs',
                    'label'   => __( 'Display Number of Childs', '@@text_domain' ),
                    'desc'    => __( 'Deprecated. Display in the title of parent link the number of childs in legacy PHP templates.', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'on',
                ) + $legacy_only,

                array(
                    'name'    => 'ajax',
                    'label'   => __( 'AJAX loading', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'on',
                ),
                array(
                    'name'            => 'ajax_custom_js',
                    'label'           => __( 'AJAX Custom JS', '@@text_domain' ),
                    'desc'            => __( 'Run custom JS after document loaded via AJAX', '@@text_domain' ),
                    'type'            => 'textarea',
                    'size'            => 'large',
                    'default'         => "/*\n * New page content loaded via ajax you can get in variable 'new_page'\n * Example: console.log(new_page);\n */",
                    'unfiltered_html' => true,
                ),
            ),
            'docspress_v3_export' => array(
                array(
                    'name'            => 'custom_css',
                    'label'           => __( 'Custom CSS', '@@text_domain' ),
                    'desc'            => __( 'Added in exported HTML files', '@@text_domain' ),
                    'type'            => 'textarea',
                    'size'            => 'large',
                    'default'         => $export_class->custom_css,
                    'unfiltered_html' => true,
                ),
                array(
                    'name'            => 'custom_js',
                    'label'           => __( 'Custom JS', '@@text_domain' ),
                    'desc'            => __( 'Added in exported HTML files', '@@text_domain' ),
                    'type'            => 'textarea',
                    'size'            => 'large',
                    'default'         => $export_class->custom_js,
                    'unfiltered_html' => true,
                ),
                array(
                    'name'    => 'clean_html',
                    'label'   => __( 'Clean HTML RegExp', '@@text_domain' ),
                    'desc'    => __( 'Each regexp on new line (change it only if you understand what you do)', '@@text_domain' ),
                    'type'    => 'textarea',
                    'size'    => 'large',
                    'default' => str_replace( '\'', "\\'", $export_class->clean_html_regexp ),
                ),
            ),
        );

        if ( DocsPress_Template_Loader::uses_legacy_templates() ) {
            $settings_fields['docspress_v3_archive'] = array(
                array(
                    'name'    => 'show_articles',
                    'label'   => __( 'Display Articles', '@@text_domain' ),
                    'desc'    => __( 'Deprecated. Show top-level articles in legacy PHP templates.', '@@text_domain' ),
                    'type'    => 'checkbox',
                    'default' => 'on',
                ),
                array(
                    'name'    => 'articles_number',
                    'label'   => __( 'Number of Articles', '@@text_domain' ),
                    'desc'    => __( 'Deprecated. Enter -1 to show all articles in legacy PHP templates.', '@@text_domain' ),
                    'type'    => 'number',
                    'default' => 3,
                ),
            );
        }

        return $settings_fields;
    }

    /**
     * The plguin page handler
     *
     * @return void
     */
    public function plugin_page() {
        echo '<div class="wrap">';

        $this->settings_api->show_navigation();
        $this->settings_api->show_forms();

        $this->scripts();

        echo '</div>';
    }
    /**
     * Existing documentation eligible for the single documentation layout.
     *
     * @return array
     */
    private function documentation_layout_options() {
        $options = array( 0 => __( 'Keep documentation in URLs', '@@text_domain' ) );
        $current = DocsPress_Single_Documentation::id();

        foreach ( DocsPress_Help_Center::get_documentation_ids() as $id ) {
            if ( DocsPress_Markdown::is_public( get_post( $id ) ) ) {
                $options[ $id ] = esc_html( get_the_title( $id ) );
            }
        }

        if ( $current && ! isset( $options[ $current ] ) ) {
            $title               = get_the_title( $current );
            $options[ $current ] = esc_html( '' !== $title ? $title : __( 'Current documentation', '@@text_domain' ) );
        }

        return $options;
    }

    /**
     * Get all the pages
     *
     * @return array page names with key value pairs
     */
    public function get_pages() {
        $pages_options = array( '' => __( '&mdash; Select Page &mdash;', '@@text_domain' ) );
        $pages         = get_pages(
            array(
                'numberposts' => -1, // phpcs:ignore
            )
        );

        if ( $pages ) {
            foreach ( $pages as $page ) {
                $pages_options[ $page->ID ] = $page->post_title;
            }
        }
        return $pages_options;
    }

    /**
     * Scripts
     *
     * @return void
     */
    public function scripts() {
        ?>
        <script type="text/javascript">
            jQuery(function($) {
                $('select[name="docspress_v3_single[sidebar_show_search]"]').on( 'change', function() {

                    $('tr.docsearch_app_id, tr.docsearch_api_key, tr.docsearch_index_name')[ $(this).val() === 'docsearch' ? 'show' : 'hide' ]();

                }).trigger('change');

                $('input[name="docspress_v3_single[show_feedback_buttons]"]:checkbox').on( 'change', function() {

                    $('tr.show_feedback_buttons_likes')[ $(this).is(':checked' ) ? 'show' : 'hide' ]();

                }).trigger('change');

                $('input[name="docspress_v3_single[show_feedback_suggestion]"]:checkbox, input[name="docspress_v3_single[show_feedback_buttons]"]:checkbox').on( 'change', function() {
                    const isCheckedFeedback = $('input[name="docspress_v3_single[show_feedback_buttons]"]').is(':checked' );

                    $('tr.show_feedback_suggestion')[ isCheckedFeedback ? 'show' : 'hide' ]();

                    // Feedback can arrive without the 2.x form, so its email settings stay reachable.
                    $('tr.show_feedback_suggestion_email, tr.feedback_email')[ isCheckedFeedback ? 'show' : 'hide' ]();

                }).trigger('change');

                $('input[name="docspress_v3_single[ajax]"]:checkbox').on( 'change', function() {

                    $('tr.ajax_custom_js')[ $(this).is(':checked' ) ? 'show' : 'hide' ]();

                }).trigger('change');

                $('input[name="docspress_v3_archive[show_articles]"]:checkbox').on( 'change', function() {

                    $('tr.articles_number')[ $(this).is(':checked' ) ? 'show' : 'hide' ]();

                }).trigger('change');
            });
        </script>
        <?php
    }
}
