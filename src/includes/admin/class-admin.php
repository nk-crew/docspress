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
     * Screen definitions for this admin request.
     *
     * @var array|null
     */
    private $screens;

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
        require_once docspress()->plugin_path . 'includes/admin/class-docs-list-table.php';
        require_once docspress()->plugin_path . 'includes/admin/class-admin-screens.php';
        require_once docspress()->plugin_path . 'includes/admin/class-legacy-exports.php';
    }

    /**
     * Initialize action hooks
     *
     * @return void
     */
    public function init_actions() {
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ), 20 );
        add_action( 'load-post.php', array( $this, 'remember_manager_branch' ) );
        add_action( 'load-edit.php', array( $this, 'return_to_manager' ) );
        add_action( 'load-edit-tags.php', array( $this, 'redirect_categories' ) );

        add_action( 'admin_menu', array( $this, 'admin_menu' ) );
        add_filter( 'parent_file', array( $this, 'menu_highlight' ) );
        add_filter( 'submenu_file', array( $this, 'submenu_highlight' ), 10, 2 );

        add_filter( 'display_post_states', array( $this, 'display_post_states' ), 10, 2 );

        add_filter( 'admin_footer_text', array( $this, 'admin_footer_text' ), 1 );
    }

    /**
     * Initialize classes.
     */
    public function init_classes() {
        new DocsPress_Docs_List_Table();
        new DocsPress_Legacy_Exports();
    }

    /**
     * Load the manager app.
     *
     * @param string $hook - hook name.
     */
    public function admin_scripts( $hook ) {
        if ( 'toplevel_page_docspress' !== $hook ) {
            return;
        }

        $asset          = include docspress()->plugin_path . 'assets/admin/js/manager.asset.min.php';
        $screens        = $this->get_screens();
        $can_docs       = $screens['docs']['allowed'];
        $can_feedback   = $screens['feedback']['allowed'];
        $categories_cap = get_taxonomy( 'docs_category' )->cap;

        wp_enqueue_script( 'docspress-manager', docspress()->plugin_url . 'assets/admin/js/manager.min.js', $asset['dependencies'], $asset['version'], true );
        wp_set_script_translations( 'docspress-manager', '@@text_domain', docspress()->plugin_path . 'languages' );
        wp_localize_script(
            'docspress-manager',
            'docspressManager',
            array(
                'dashboardUrl'     => admin_url(),
                'logoTileUrl'      => docspress()->plugin_url . 'assets/admin/images/logo-tile.svg',
                'logoWordmarkUrl'  => docspress()->plugin_url . 'assets/admin/images/logo-wordmark.svg',
                'screens'          => array_values(
                    array_map(
                        static fn ( $slug, $screen ) => array(
                            'slug'      => $slug,
                            'view'      => $screen['view'],
                            'group'     => $screen['group'],
                            'title'     => $screen['label'] ?? $screen['title'],
                            'allowed'   => $screen['allowed'],
                            'href'      => $screen['href'],
                            'extension' => isset( $screen['script'] ),
                        ),
                        array_keys( $screens ),
                        $screens
                    )
                ),
                'feedback'         => $can_feedback ? array(
                    'buttonsOn'     => (bool) docspress()->get_option( 'show_feedback_buttons', 'docspress_single', true ),
                    'suggestionsOn' => (bool) docspress()->get_option( 'show_feedback_suggestion', 'docspress_single', false ),
                    'newCount'      => DocsPress_Feedback::count_new(),
                ) : null,
                'canEditTerms'     => current_user_can( $categories_cap->edit_terms ),
                'canDeleteTerms'   => current_user_can( $categories_cap->delete_terms ),
                'classicUrl'       => admin_url( 'edit.php?post_type=docs' ),
                'exportUrl'        => $can_docs ? admin_url( 'admin-ajax.php?action=docspress_export_doc' ) : '',
                'exportNonce'      => $can_docs ? wp_create_nonce( 'docspress-admin-nonce' ) : '',
                'trashDays'        => EMPTY_TRASH_DAYS,
            )
        );

        foreach ( $screens as $screen ) {
            if ( $screen['allowed'] && isset( $screen['script'] ) ) {
                wp_enqueue_script( $screen['script'] );
            }
        }

        foreach ( array_filter( array_column( DocsPress_REST_Settings::accessible_extensions(), 'script' ) ) as $script ) {
            wp_enqueue_script( $script );
        }

        // The editor stylesheet carries the DataViews styles of the running WordPress version. These replace them.
        wp_enqueue_style( 'docspress-dataviews', docspress()->plugin_url . 'assets/vendor/dataviews/build-style/style.css', array( 'wp-components', 'wp-editor' ), '22.2.0' );
        wp_style_add_data( 'docspress-dataviews', 'rtl', 'replace' );

        $manager_style = 'assets/admin/css/manager.min.css';
        $manager_file  = docspress()->plugin_path . ( is_rtl() ? 'assets/admin/css/manager-rtl.min.css' : $manager_style );
        $style_version = is_file( $manager_file ) ? (string) filemtime( $manager_file ) : '@@plugin_version';

        wp_enqueue_style( 'docspress-manager', docspress()->plugin_url . $manager_style, array( 'docspress-dataviews' ), $style_version );
        wp_style_add_data( 'docspress-manager', 'rtl', 'replace' );
        wp_style_add_data( 'docspress-manager', 'suffix', '.min' );

        wp_enqueue_style( 'docspress-feedback', docspress()->plugin_url . 'assets/admin/css/feedback.min.css', array( 'docspress-manager' ), '@@plugin_version' );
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
        $screens = array_filter( $this->get_screens(), static fn ( $screen ) => $screen['allowed'] && $screen['submenu'] );
        if ( ! $screens ) {
            return;
        }
        $app_screens = array_filter( $screens, static fn ( $screen ) => ! $screen['href'] );
        $first       = reset( $screens );
        $default     = $app_screens ? reset( $app_screens ) : $first;

        $menu_icon = file_get_contents( docspress()->plugin_path . 'assets/admin/images/admin-menu-docs.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a bundled local SVG.
        $menu_icon = 'data:image/svg+xml;base64,' . base64_encode( $menu_icon ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- WordPress requires a base64 SVG for menu recoloring.

        $manager_hook = add_menu_page(
            __( 'Docs', '@@text_domain' ),
            __( 'Docs', '@@text_domain' ),
            $default['capability'],
            'docspress',
            array( $this, 'page_index' ),
            $menu_icon,
            $this->get_menu_position()
        );
        // The WordPress SVG painter handles hover but does not apply the keyboard focus color.
        wp_add_inline_style(
            'common',
            "@supports (mask: url('') center / 20px no-repeat) or (-webkit-mask: url('') center / 20px no-repeat) {
                #adminmenu #toplevel_page_docspress > a:focus-visible .wp-menu-image.svg {
                    background-size: 0;
                }
                #adminmenu #toplevel_page_docspress > a:focus-visible .wp-menu-image.svg::before {
                    content: '';
                    display: block;
                    width: 100%;
                    height: 100%;
                    padding: 0;
                    background-color: currentColor;
                    forced-color-adjust: none;
                    -webkit-mask: url('$menu_icon') center / 20px no-repeat;
                    mask: url('$menu_icon') center / 20px no-repeat;
                }
            }
            #adminmenu .wp-submenu li.docspress-menu-group {
                margin-top: 13px;
            }
            #adminmenu .wp-submenu li.docspress-menu-group > a {
                position: relative;
            }
            #adminmenu .wp-submenu li.docspress-menu-group > a::before {
                content: '';
                position: absolute;
                inset: -7px 0 auto;
                height: 1px;
                padding: inherit;
                padding-block: 0;
                background: rgb(255 255 255 / 0.18) content-box;
                pointer-events: none;
            }
            .admin-color-light #adminmenu .wp-submenu li.docspress-menu-group > a::before {
                background-color: rgb(0 0 0 / 0.12);
            }"
        );
        add_action( 'load-' . $manager_hook, array( $this, 'enable_manager_fullscreen' ) );
        global $submenu;
        $group = $first['group'];
        foreach ( $screens as $screen ) {
            add_submenu_page(
                'docspress',
                esc_html( $screen['title'] ),
                esc_html( $screen['title'] ),
                $screen['capability'],
                $screen['menu']
            );
            if ( $screen['group'] !== $group ) {
                $group = $screen['group'];
                // WordPress prints the fifth value of a submenu entry as the class of its list item.
                $submenu['docspress'][ array_key_last( $submenu['docspress'] ) ][4] = 'docspress-menu-group'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- No function sets this class.
            }
        }

        if ( ! isset( $screens['docs'] ) && ( ! $app_screens || ! $first['href'] ) ) {
            // WordPress uses the first submenu link as the top-level destination.
            remove_submenu_page( 'docspress', 'docspress' );
        }

        global $plugin_page, $pagenow;

        if ( 'admin.php' === $pagenow && 'docspress-feedback' === $plugin_page && isset( $screens['feedback'] ) ) {
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only inbox location.
            $args = array(
                'id'     => isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0,
                'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
            );
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            $this->redirect_manager_view( 'feedback', array_filter( $args ) );
        }
        if ( 'admin.php' === $pagenow && 'docspress-settings' === $plugin_page && isset( $screens['settings'] ) ) {
            $this->redirect_manager_view( 'settings', array() );
        }
    }

    /**
     * Use the same screen definitions for menu registration, highlight, and app assets.
     *
     * @return array Screen definitions keyed by slug.
     */
    private function get_screens() {
        return $this->screens ??= DocsPress_Admin_Screens::get();
    }

    /**
     * Redirect the old category list while allowing WordPress to handle its term actions.
     */
    public function redirect_categories() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list location.
        $method   = sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
        $taxonomy = sanitize_key( wp_unslash( $_GET['taxonomy'] ?? '' ) );
        $action   = sanitize_key( wp_unslash( $_GET['action'] ?? '' ) );
        if ( 'get' !== $method || 'docs_category' !== $taxonomy || ! in_array( $action, array( '', '-1' ), true ) ) {
            return;
        }
        $args = array(
            's'    => isset( $_GET['s'] ) ? rawurlencode( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '',
            'term' => isset( $_GET['tag_ID'] ) ? absint( $_GET['tag_ID'] ) : 0,
        );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $categories = $this->get_screens()['categories'];
        if ( $categories['allowed'] && ! $categories['href'] ) {
            $this->redirect_manager_view( 'categories', array_filter( $args, static fn ( $value ) => '' !== $value && 0 !== $value ) );
        }
    }

    /**
     * Redirect a classic page to the corresponding manager screen.
     *
     * @param string $view Manager screen.
     * @param array  $args Optional view parameters.
     */
    private function redirect_manager_view( $view, $args ) {
        wp_safe_redirect(
            add_query_arg(
                array(
                    'page' => 'docspress',
                    'view' => $view,
                ) + $args,
                admin_url( 'admin.php' )
            )
        );
        exit;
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
     * Highlight the menu entry for the current Docs route.
     *
     * @param string|null $submenu_file Current submenu item.
     * @param string      $parent_file  Current menu item.
     * @return string|null
     */
    public function submenu_highlight( $submenu_file, $parent_file ) {
        global $plugin_page;
        if ( 'docspress' !== $parent_file ) {
            return $submenu_file;
        }

        $screens = $this->get_screens();
        if ( 'docspress' !== $plugin_page ) {
            $current = get_current_screen();
            if ( 'docs_category' === $current->taxonomy ) {
                return $screens['categories']['menu'];
            }
            return 'docs' === $current->post_type ? $screens['docs']['menu'] : $submenu_file;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only route, compared to the registry.
        $view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_text_field( wp_unslash( $_GET['view'] ) ) : '';
        if ( isset( $screens[ $view ] ) && $screens[ $view ]['view'] ) {
            $screen = $screens[ $view ];
            return $screen['allowed'] && ! $screen['href'] ? $screen['menu'] : '';
        }

        foreach ( $screens as $screen ) {
            if ( $screen['allowed'] && ! $screen['href'] ) {
                return $screen['menu'];
            }
        }

        return $submenu_file;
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
        if ( $this->get_screens()['docs']['allowed'] ) {
            printf(
                '<p class="docspress-manager-fallback"><a href="%s">%s</a></p>',
                esc_url( admin_url( 'edit.php?post_type=docs' ) ),
                esc_html__( 'Open the classic docs list', '@@text_domain' )
            );
        }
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
