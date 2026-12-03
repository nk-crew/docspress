<?php
/**
 * Admin functionality.
 *
 * @package @@plugin_name
 */

/**
 * Admin Class
 */
class DocsPress_Admin {
    /**
     * Hook suffix of the feedback inbox page.
     *
     * @var string|false
     */
    private $feedback_hook = false;

    /**
     * Construct
     */
    public function __construct() {
        $this->include_dependencies();
        $this->init_actions();
        $this->init_classes();
    }

    /**
     * Include dependencies.
     */
    public function include_dependencies() {
        require_once docspress()->plugin_path . 'includes/class-settings-api.php';
        require_once docspress()->plugin_path . 'includes/admin/class-settings.php';
        require_once docspress()->plugin_path . 'includes/admin/class-docs-list-table.php';
    }

    /**
     * Initialize action hooks
     *
     * @return void
     */
    public function init_actions() {
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ) );
        add_action( 'load-post.php', array( $this, 'remember_manager_branch' ) );
        add_action( 'load-edit.php', array( $this, 'return_to_manager' ) );

        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
        add_filter( 'parent_file', array( $this, 'menu_highlight' ) );

        add_filter( 'display_post_states', array( $this, 'display_post_states' ), 10, 2 );

        add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ), 1 );
    }

    /**
     * Initialize classes.
     */
    public function init_classes() {
        new DocsPress_Settings();
        new DocsPress_Docs_List_Table();
    }

    /**
     * Load the manager app.
     *
     * @param string $hook - hook name.
     */
    public function admin_scripts( $hook ) {
        if ( $this->feedback_hook && $this->feedback_hook === $hook ) {
            $this->feedback_scripts();
            return;
        }

        if ( 'toplevel_page_docspress' !== $hook ) {
            return;
        }

        $asset = include docspress()->plugin_path . 'assets/admin/js/manager.asset.min.php';

        wp_enqueue_script( 'docspress-manager', docspress()->plugin_url . 'assets/admin/js/manager.min.js', $asset['dependencies'], $asset['version'], true );
        wp_set_script_translations( 'docspress-manager', '@@text_domain', docspress()->plugin_path . 'languages' );
        wp_localize_script(
            'docspress-manager',
            'docspressManager',
            array(
                'dashboardUrl'  => admin_url(),
                'siteName'      => get_bloginfo( 'name' ),
                'siteIconUrl'   => get_site_icon_url( 64 ),
                'feedbackUrl'   => DocsPress_Feedback::can_manage() ? admin_url( 'admin.php?page=docspress-feedback' ) : '',
                'settingsUrl'   => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=docspress-settings' ) : '',
                'categoriesUrl' => current_user_can( get_taxonomy( 'docs_category' )->cap->manage_terms ) ? admin_url( 'edit-tags.php?taxonomy=docs_category&post_type=docs' ) : '',
                'classicUrl'    => admin_url( 'edit.php?post_type=docs' ),
                'exportUrl'     => admin_url( 'admin-ajax.php?action=docspress_export_doc' ),
                'exportNonce'   => wp_create_nonce( 'docspress-admin-nonce' ),
                'trashDays'     => EMPTY_TRASH_DAYS,
            )
        );

        wp_enqueue_style( 'docspress-dataviews', docspress()->plugin_url . 'assets/vendor/dataviews/build-style/style.css', array( 'wp-components' ), '10.1.6' );
        wp_style_add_data( 'docspress-dataviews', 'rtl', 'replace' );

        wp_enqueue_style( 'docspress-manager', docspress()->plugin_url . 'assets/admin/css/manager.min.css', array( 'wp-editor', 'docspress-dataviews' ), '@@plugin_version' );
        wp_style_add_data( 'docspress-manager', 'rtl', 'replace' );
        wp_style_add_data( 'docspress-manager', 'suffix', '.min' );
    }

    /**
     * Load the feedback inbox app.
     */
    private function feedback_scripts() {
        $asset = include docspress()->plugin_path . 'assets/admin/js/feedback.asset.min.php';

        wp_enqueue_script( 'docspress-feedback', docspress()->plugin_url . 'assets/admin/js/feedback.min.js', $asset['dependencies'], $asset['version'], true );
        wp_set_script_translations( 'docspress-feedback', '@@text_domain', docspress()->plugin_path . 'languages' );
        wp_localize_script(
            'docspress-feedback',
            'docspressFeedback',
            array(
                'settingsUrl'   => current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=docspress-settings' ) : '',
                'buttonsOn'     => (bool) docspress()->get_option( 'show_feedback_buttons', 'docspress_single', true ),
                'suggestionsOn' => (bool) docspress()->get_option( 'show_feedback_suggestion', 'docspress_single', false ),
            )
        );

        wp_enqueue_style( 'docspress-dataviews', docspress()->plugin_url . 'assets/vendor/dataviews/build-style/style.css', array( 'wp-components' ), '10.1.6' );
        wp_style_add_data( 'docspress-dataviews', 'rtl', 'replace' );

        wp_enqueue_style( 'docspress-feedback', docspress()->plugin_url . 'assets/admin/css/feedback.min.css', array( 'wp-components', 'docspress-dataviews' ), '@@plugin_version' );
        wp_style_add_data( 'docspress-feedback', 'rtl', 'replace' );
        wp_style_add_data( 'docspress-feedback', 'suffix', '.min' );
    }

    /**
     * Remember which manager view an article was opened from.
     *
     * The block editor drops extra query args from its address, so the view is kept in a
     * session cookie for the editor's back button, see return_to_manager().
     */
    public function remember_manager_branch() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
        $from    = isset( $_GET['docspress_from'] ) ? sanitize_key( wp_unslash( $_GET['docspress_from'] ) ) : '';
        // phpcs:enable

        if ( ! $post_id || 'docs' !== get_post_type( $post_id ) ) {
            return;
        }

        if ( ! $from ) {
            $referer = $this->referer_query();

            if ( isset( $referer['page'] ) && 'docspress' === $referer['page'] ) {
                $from = isset( $referer['view'] ) ? sanitize_key( $referer['view'] ) : '';
                if ( $from && ! empty( $referer['collection'] ) ) {
                    $from .= '_' . absint( $referer['collection'] );
                }
            } elseif ( $referer && ! isset( $referer['post'] ) ) {
                // Opened from somewhere else, such as the classic list: its back button stays as it is.
                setcookie( 'docspress_return', '', time() - HOUR_IN_SECONDS, ADMIN_COOKIE_PATH, COOKIE_DOMAIN, is_ssl(), true );
                return;
            }
        }

        if ( $from ) {
            setcookie( 'docspress_return', $post_id . '|' . $from, 0, ADMIN_COOKIE_PATH, COOKIE_DOMAIN, is_ssl(), true );
        }
    }

    /**
     * Send the editor's back button to the manager branch the article was opened from.
     *
     * The block editor links back to the classic list, so a request for the bare list that
     * comes from the editor of an article opened in the manager goes to the manager instead.
     */
    public function return_to_manager() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( ! isset( $_GET['post_type'] ) || 'docs' !== $_GET['post_type'] || count( $_GET ) > 1 || empty( $_COOKIE['docspress_return'] ) ) {
            return;
        }

        $referer = $this->referer_query();
        $stored  = explode( '|', sanitize_text_field( wp_unslash( $_COOKIE['docspress_return'] ) ) );

        if ( 2 !== count( $stored ) || empty( $referer['post'] ) || absint( $referer['post'] ) !== absint( $stored[0] ) ) {
            return;
        }

        $view = explode( '_', $stored[1] );
        $args = array(
            'page'  => 'docspress',
            'view'  => 'shared' === $view[0] ? 'shared' : absint( $view[0] ),
            'focus' => absint( $stored[0] ),
        );

        if ( isset( $view[1] ) && absint( $view[1] ) ) {
            $args['collection'] = absint( $view[1] );
        }

        wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
        exit;
    }

    /**
     * Query args of the admin page the request came from.
     *
     * @return array
     */
    private function referer_query() {
        $referer = wp_get_referer();
        $query   = array();

        if ( $referer && 0 === strpos( $referer, admin_url() ) ) {
            wp_parse_str( (string) wp_parse_url( $referer, PHP_URL_QUERY ), $query );
        }

        return $query;
    }

    /**
     * Get the admin menu position
     *
     * @return int the position of the menu
     */
    public function get_menu_position() {
        return apply_filters( 'docspress_menu_position', 48 );
    }

    /**
     * Add menu items
     *
     * @return void
     */
    public function admin_menu() {
        $capability = get_post_type_object( 'docs' )->cap->edit_posts;

        $manager_hook = add_menu_page(
            __( 'Docs', '@@text_domain' ),
            __( 'Docs', '@@text_domain' ),
            $capability,
            '@@text_domain',
            array( $this, 'page_index' ),
            'dashicons-media-document',
            $this->get_menu_position()
        );
        add_action( 'load-' . $manager_hook, array( $this, 'enable_manager_fullscreen' ) );
        add_submenu_page(
            '@@text_domain',
            __( 'All docs', '@@text_domain' ),
            __( 'All docs', '@@text_domain' ),
            $capability,
            '@@text_domain',
            array( $this, 'page_index' )
        );

        $new_feedback = DocsPress_Feedback::can_manage() ? DocsPress_Feedback::count_new() : 0;

        $this->feedback_hook = add_submenu_page(
            '@@text_domain',
            __( 'Feedback', '@@text_domain' ),
            __( 'Feedback', '@@text_domain' ) . ( $new_feedback ? ' <span class="awaiting-mod count-' . absint( $new_feedback ) . '"><span class="pending-count">' . esc_html( number_format_i18n( $new_feedback ) ) . '</span></span>' : '' ),
            DocsPress_Feedback::capability(),
            'docspress-feedback',
            array( $this, 'page_feedback' )
        );
        add_submenu_page(
            '@@text_domain',
            __( 'Categories', '@@text_domain' ),
            __( 'Categories', '@@text_domain' ),
            get_taxonomy( 'docs_category' )->cap->manage_terms,
            'edit-tags.php?taxonomy=docs_category&post_type=docs'
        );
    }

    /**
     * Set up the manager before WordPress renders the admin header.
     */
    public function enable_manager_fullscreen() {
        get_current_screen()->is_block_editor( true );
        add_filter(
            'admin_body_class',
            static function ( $classes ) {
                return $classes . ' is-fullscreen-mode';
            }
        );

        // WordPress 7.1 keeps the toolbar in fullscreen mode, and is_admin_bar_showing() forces it on in wp-admin.
        remove_action( 'in_admin_header', 'wp_admin_bar_render', 0 );
    }

    /**
     * Highlight the proper top level menu
     *
     * @link http://wordpress.org/support/topic/moving-taxonomy-ui-to-another-main-menu?replies=5#post-2432769
     *
     * @global obj $current_screen
     * @param string $parent_file - parent file.
     *
     * @return string
     */
    public function menu_highlight( $parent_file ) {
        global $current_screen;

        if ( 'docs' === $current_screen->post_type ) {
            $parent_file = 'docspress';
        }

        return $parent_file;
    }

    /**
     * Add a post display state for special Documents in the page list table.
     *
     * @param array   $post_states An array of post display states.
     * @param WP_Post $post        The current post object.
     * @return array $post_states  An array of post display states.
     */
    public function display_post_states( $post_states, $post ) {
        $documents_page_id = docspress()->get_option( 'docs_page_id', 'docspress_settings' );

        if ( 'page' === $post->post_type && $documents_page_id && intval( $documents_page_id ) === $post->ID ) {
            $post_states[] = esc_html__( 'DocsPress', '@@text_domain' );
        }

        return $post_states;
    }

    /**
     * UI Page handler
     *
     * @return void
     */
    public function page_index() {
        echo '<div id="docspress-manager" class="docspress-manager"></div>';
        printf(
            '<p class="docspress-manager-fallback"><a href="%s">%s</a></p>',
            esc_url( admin_url( 'edit.php?post_type=docs' ) ),
            esc_html__( 'Open the classic docs list', '@@text_domain' )
        );
    }

    /**
     * Feedback inbox page handler.
     */
    public function page_feedback() {
        echo '<div id="docspress-feedback" class="docspress-feedback"></div>';
    }

    /**
     * Change the admin footer text on docs admin pages
     *
     * @param string $footer_text - footer text.
     *
     * @return string
     */
    public function admin_footer_text( $footer_text ) {
        $current_screen = get_current_screen();
        $pages          = array( 'toplevel_page_docspress', 'edit-docs' );

        // Check to make sure we're on a docs admin page.
        if ( isset( $current_screen->id ) && apply_filters( 'docspress_display_admin_footer_text', in_array( $current_screen->id, $pages, true ) ) ) {
            $footer_text .= ' ' . __( 'Thank you for using <strong>DocsPress</strong>.', '@@text_domain' );

            // translators: %s - docs page url.
            $footer_text .= ' ' . sprintf( __( 'Use the <a href="%s">classic UI</a>.', '@@text_domain' ), admin_url( 'edit.php?post_type=docs' ) );
        }

        return $footer_text;
    }
}

return new DocsPress_Admin();
