<?php
/**
 * DocsPress core.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * DocsPress class
 *
 * @class DocsPress The class that holds the entire DocsPress plugin
 */
class DocsPress {
    /**
     * The single class instance.
     *
     * @var $instance
     */
    private static $instance = null;

    /**
     * Path to the plugin directory
     *
     * @var $plugin_path
     */
    public $plugin_path;

    /**
     * URL to the plugin directory
     *
     * @var $plugin_url
     */
    public $plugin_url;

    /**
     * Theme templates directory path
     *
     * @var $theme_dir_path
     */
    public $theme_dir_path;

    /**
     * Path to template folder
     *
     * @var $theme_dir_path
     */
    public $template_path;

    /**
     * Post type name for documents
     *
     * @var $post_type
     */
    public $post_type = 'docs';

    /**
     * Current Page - is Docs Archive. Will be changed from Template Loader class
     *
     * @var $post_type
     */
    public $is_archive = false;

    /**
     * Current Page - is Docs Single. Will be changed from Template Loader class
     *
     * @var $post_type
     */
    public $is_single = false;

    /**
     * Main Instance
     * Ensures only one instance of this class exists in memory at any one time.
     */
    public static function instance() {
        if ( ! function_exists( 'docspress' ) ) {
            return null;
        }

        if ( is_null( self::$instance ) ) {
            self::$instance = new self();
            self::$instance->plugin_init();
        }
        return self::$instance;
    }

    /**
     * Plugin init.
     */
    public function plugin_init() {
        $this->plugin_path    = plugin_dir_path( __FILE__ );
        $this->plugin_url     = plugin_dir_url( __FILE__ );
        $this->theme_dir_path = 'docspress/';
        $this->template_path  = $this->plugin_path . '/templates/';

        require_once $this->plugin_path . 'includes/class-settings-upgrade.php';
        DocsPress_Settings_Upgrade::migrate();

        $this->include_dependencies();

        $this->maybe_setup();

        $this->add_image_sizes();

        // load textdomain.
        add_action( 'init', array( $this, 'load_textdomain' ) );

        // custom post type register.
        add_action( 'init', array( $this, 'add_role_caps' ) );
        add_action( 'init', array( $this, 'register_post_type' ) );
        add_action( 'init', array( $this, 'register_post_meta' ) );

        // Loads frontend scripts and styles.
        add_action( 'init', array( $this, 'register_assets' ) );
        add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
        add_action( 'wp_ajax_docspress_ajax_custom_script', array( $this, 'output_ajax_custom_script' ) );
        add_action( 'wp_ajax_nopriv_docspress_ajax_custom_script', array( $this, 'output_ajax_custom_script' ) );
    }

    /**
     * Activation hook.
     *
     * @param bool $network_wide Whether activation applies to the network.
     */
    public function activation_hook( $network_wide = false ) {
        DocsPress_Single_Documentation::apply_saved_layout( true, $network_wide );

        if ( ! $network_wide || ! is_multisite() ) {
            $this->setup_site_on_activation();
            return;
        }

        $offset = 0;
        do {
            $sites = get_sites(
                array(
                    'fields'     => 'ids',
                    'network_id' => get_current_network_id(),
                    'number'     => 100,
                    'offset'     => $offset,
                )
            );
            foreach ( $sites as $site ) {
                switch_to_blog( $site );
                try {
                    $this->setup_site_on_activation();
                } finally {
                    restore_current_blog();
                }
            }
            $count   = count( $sites );
            $offset += $count;
        } while ( 100 === $count );
    }

    /**
     * Create the site's page and queue a flush after WordPress loads its permalink settings.
     */
    private function setup_site_on_activation() {
        DocsPress_Settings_Upgrade::migrate();

        // Create Docs page if not created.
        $settings = (array) get_option( 'docspress_v3_settings', array() );
        if ( empty( $settings['docs_page_id'] ) ) {
            $docspress_page = wp_insert_post(
                array(
                    'post_title'  => 'Documentation',
                    'post_type'   => 'page',
                    'post_author' => get_current_user_id(),
                    'post_status' => 'publish',
                    'post_name'   => 'docs',
                )
            );

            if ( ! is_wp_error( $docspress_page ) ) {
                $settings['docs_page_id'] = $docspress_page;

                update_option( 'docspress_v3_settings', $settings );
            }
        }

        // need to flush rules to reset permalinks.
        add_option( 'docspress_setup', 'pending' );
    }

    /**
     * Maybe run setup code and rewrite rules.
     */
    public function maybe_setup() {
        $docspress_archive_id = docspress()->get_option( 'docs_page_id', 'docspress_settings', false );
        $docs_page            = $docspress_archive_id ? get_post( $docspress_archive_id ) : false;
        $slug                 = $docs_page ? get_post_field( 'post_name', $docs_page ) : 'docs';

        if (
            get_option( 'docspress_setup', false ) === 'pending' ||
            get_option( 'docspress_current_slug', 'docs' ) !== $slug
        ) {
            add_action( 'init', 'flush_rewrite_rules', 11, 0 );
            add_action( 'admin_init', 'flush_rewrite_rules', 11, 0 );

            delete_option( 'docspress_setup' );
            update_option( 'docspress_current_slug', $slug );
        }
    }

    /**
     * Add image sizes.
     */
    public function add_image_sizes() {
        // custom image sizes.
        add_image_size( 'docspress_archive', 40, 40, true );
        add_filter( 'image_size_names_choose', array( $this, 'image_size_names_choose' ) );
    }

    /**
     * Custom image sizes
     *
     * @param array $sizes - registered image sizes.
     *
     * @return array
     */
    public function image_size_names_choose( $sizes ) {
        return array_merge(
            $sizes,
            array(
                'docspress_archive' => esc_html__( 'Archive Thumbnail (DocsPress)', '@@text_domain' ),
            )
        );
    }

    /**
     * Include dependencies
     */
    public function include_dependencies() {
        include_once docspress()->plugin_path . 'includes/class-block-template-utils.php';
        include_once docspress()->plugin_path . 'includes/class-block-template-controller.php';
        include_once docspress()->plugin_path . 'includes/class-template-loader.php';
        include_once docspress()->plugin_path . 'includes/class-walker-docs.php';
        include_once docspress()->plugin_path . 'includes/class-lock.php';
        include_once docspress()->plugin_path . 'includes/class-collection-items.php';
        include_once docspress()->plugin_path . 'includes/class-collection-icons.php';
        include_once docspress()->plugin_path . 'includes/class-help-center.php';
        include_once docspress()->plugin_path . 'includes/class-single-documentation.php';
        include_once docspress()->plugin_path . 'includes/class-hierarchy-operation.php';
        include_once docspress()->plugin_path . 'includes/class-help-center-view.php';
        include_once docspress()->plugin_path . 'includes/class-search.php';
        include_once docspress()->plugin_path . 'includes/ai/class-docspress-markdown.php';
        include_once docspress()->plugin_path . 'includes/ai/class-docspress-external-references.php';
        include_once docspress()->plugin_path . 'includes/ai/class-docspress-abilities.php';
        DocsPress_Single_Documentation::init();
        DocsPress_Collection_Icons::init();
        DocsPress_Markdown::init();
        DocsPress_External_References::init();
        DocsPress_Abilities::init();
        include_once docspress()->plugin_path . 'includes/rest/class-rest-manager.php';
        include_once docspress()->plugin_path . 'includes/rest/class-rest-settings.php';
        include_once docspress()->plugin_path . 'includes/class-suggestion.php';
        include_once docspress()->plugin_path . 'includes/feedback/class-feedback.php';
        include_once docspress()->plugin_path . 'includes/feedback/class-feedback-privacy.php';
        include_once docspress()->plugin_path . 'includes/feedback/class-rest-feedback.php';
        include_once docspress()->plugin_path . 'includes/class-themes-support.php';
        include_once docspress()->plugin_path . 'gutenberg/index.php';

        if ( is_admin() ) {
            include_once docspress()->plugin_path . 'includes/admin/class-admin.php';
        }

        if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
            include_once docspress()->plugin_path . 'includes/class-ajax.php';
        }

        if ( isset( $_GET['docspress_export'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            add_filter(
                'redirect_canonical',
                static function ( $redirect ) {
                    // WordPress redirects an ID lookup back to the broken permalink when a parent has no slug.
                    if ( is_singular( 'docs' ) && get_query_var( 'p' ) && 'publish' === get_post_status( get_queried_object_id() ) ) {
                        return false;
                    }
                    return $redirect;
                }
            );
        }
    }

    /**
     * Register front-end scripts and styles.
     */
    public function register_assets() {
        wp_register_style( 'docsearch', 'https://cdn.jsdelivr.net/npm/@docsearch/css@3', array(), '3' );
        wp_register_script( 'docsearch', 'https://cdn.jsdelivr.net/npm/@docsearch/js@3', array(), '3', true );
        wp_register_script_module( 'docspress/docsearch-provider', 'https://cdn.jsdelivr.net/npm/@docsearch/js@3/+esm', array(), null );
        wp_register_script( 'anchor-js', docspress()->plugin_url . 'assets/vendor/anchor-js/anchor.min.js', array(), '5.0.0', true );
        wp_register_script( 'ivent', docspress()->plugin_url . 'assets/vendor/ivent/dist/ivent.min.js', array(), '0.2.0', true );

        $help_center_style = 'assets/css/help-center.min.css';
        $help_center_file  = docspress()->plugin_path . $help_center_style;
        $style_version     = is_file( $help_center_file ) ? (string) filemtime( $help_center_file ) : '@@plugin_version';

        wp_register_style( 'docspress-help-center', docspress()->plugin_url . $help_center_style, array(), $style_version );
        wp_style_add_data( 'docspress-help-center', 'rtl', 'replace' );
        wp_style_add_data( 'docspress-help-center', 'suffix', '.min' );
        wp_register_script_module(
            'docspress/reader',
            docspress()->plugin_url . 'gutenberg/blocks/help-center/view.js',
            array(
                '@wordpress/interactivity',
                array(
                    'id'     => '@wordpress/interactivity-router',
                    'import' => 'dynamic',
                ),
                array(
                    'id'     => 'docspress/docsearch-provider',
                    'import' => 'dynamic',
                ),
            ),
            '@@plugin_version'
        );
    }

    /**
     * Browser data the front-end scripts read.
     *
     * @return array
     */
    public function script_vars() {
        $search = docspress()->get_option( 'sidebar_show_search', 'docspress_single', true );

        return array(
            'ajaxurl'         => admin_url( 'admin-ajax.php' ),
            'search_url'      => rest_url( 'docspress/v1/search' ),
            'search_nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
            'nonce'           => wp_create_nonce( 'docspress-ajax' ),
            'error_message'   => __( 'Something went wrong, please reload the page.', '@@text_domain' ),
            'copied'          => __( 'Copied', '@@text_domain' ),
            'markdown'        => __( 'Page as Markdown', '@@text_domain' ),
            'markdownLoading' => __( 'Loading Markdown…', '@@text_domain' ),
            'markdownError'   => __( 'Could not load the Markdown version. Try again.', '@@text_domain' ),
            'close'           => __( 'Close', '@@text_domain' ),
            'search'          => array(
                'mode'     => 'docsearch' === $search ? 'docsearch' : ( $search ? 'dialog' : '' ),
                'icon'     => DocsPress_Help_Center_View::icon( 'search', 18 ),
                'close'    => DocsPress_Help_Center_View::icon( 'close', 18 ),
                'label'    => __( 'Search the docs', '@@text_domain' ),
                'loading'  => __( 'Searching…', '@@text_domain' ),
                'dismiss'  => __( 'Close search', '@@text_domain' ),
                'results'  => __( 'Results', '@@text_domain' ),
                /* translators: %s: documentation name. */
                'in'       => __( 'In %s', '@@text_domain' ),
                /* translators: %s: search words. */
                'none'     => __( 'No articles match “%s”.', '@@text_domain' ),
                /* translators: %s: search words. */
                'fallback' => __( 'Show all results for “%s”', '@@text_domain' ),
                'page'     => home_url( '/' ),
                'move'     => __( 'to move', '@@text_domain' ),
                'open'     => __( 'to open', '@@text_domain' ),
                'esc'      => __( 'to close', '@@text_domain' ),
            ),
        );
    }

    /**
     * Load the optional legacy JavaScript after the reader's AJAX navigation.
     */
    public function enqueue_ajax_custom_js() {
        $script = docspress()->get_option( 'ajax_custom_js', 'docspress_single', '' );
        if ( $script && docspress()->get_option( 'ajax', 'docspress_single', true ) ) {
            wp_enqueue_script(
                'docspress-ajax-custom',
                add_query_arg( 'action', 'docspress_ajax_custom_script', admin_url( 'admin-ajax.php' ) ),
                array( 'ivent' ),
                hash( 'sha256', $script ),
                true
            );
        }
    }

    /**
     * Serve the same public, administrator-authored code previously included in docs pages.
     */
    public function output_ajax_custom_script() {
        $script = docspress()->get_option( 'ajax_custom_js', 'docspress_single', '' );
        if ( ! $script || ! docspress()->get_option( 'ajax', 'docspress_single', true ) ) {
            status_header( 404 );
            exit;
        }

        header( 'Content-Type: application/javascript; charset=UTF-8' );
        echo 'window.docspress_vars = window.docspress_vars || ' . wp_json_encode( $this->script_vars() ) . ';';
        echo '(function (ivent) { ivent.on(document, "docspress_ajax_loaded", function (event) { const new_page = event?.data;
';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This administrator setting contains executable JavaScript.
        echo $script;
        echo '
}); }(window.ivent));';
        exit;
    }

    /**
     * Enqueue front-end scripts and styles on docs pages.
     */
    public function enqueue_scripts() {
        if ( ! ( $this->is_archive || $this->is_single ) ) {
            return;
        }

        if ( ! DocsPress_Template_Loader::uses_legacy_templates() ) {
            return;
        }

        $css_deps = array();
        $js_deps  = array();

        $show_search = docspress()->get_option( 'sidebar_show_search', 'docspress_single', true );

        if ( 'docsearch' === $show_search ) {
            $css_deps[] = 'docsearch';
            $js_deps[]  = 'docsearch';
        }

        if ( docspress()->get_option( 'show_anchor_links', 'docspress_single', true ) ) {
            $js_deps[] = 'anchor-js';
        }

        $js_deps[] = 'ivent';

        wp_enqueue_style( 'docspress', docspress()->plugin_url . 'assets/css/style.min.css', $css_deps, '@@plugin_version' );
        wp_style_add_data( 'docspress', 'rtl', 'replace' );
        wp_style_add_data( 'docspress', 'suffix', '.min' );

        wp_enqueue_script( 'docspress', docspress()->plugin_url . 'assets/js/script.min.js', $js_deps, '@@plugin_version', true );
        wp_localize_script( 'docspress', 'docspress_vars', $this->script_vars() );
        $this->enqueue_ajax_custom_js();
    }

    /**
     * Load plugin textdomain.
     */
    public function load_textdomain() {
        load_plugin_textdomain( '@@text_domain', false, basename( __DIR__ ) . '/languages' );
    }

    /**
     * Add capabilities to roles
     */
    public function add_role_caps() {
        if ( ! is_blog_installed() ) {
            return;
        }

        global $wp_version;

        $check_string = 'Plugin: @@plugin_version WP: ' . $wp_version . ' Caps: 2';

        if ( get_option( 'docspress_v3_updated_caps' ) === $check_string ) {
            return;
        }

        $wp_roles = wp_roles();

        if ( ! isset( $wp_roles ) || empty( $wp_roles ) || ! $wp_roles ) {
            return;
        }

        $author = get_role( 'author' );
        if ( $author ) {
            add_role( 'docspress_manager', __( 'DocsPress Manager', '@@text_domain' ), $author->capabilities );
        }

        $docspress_cap = array(
            'read_doc',
            'read_private_doc',
            'read_private_docs',
            'edit_doc',
            'edit_docs',
            'edit_others_docs',
            'edit_private_docs',
            'edit_published_docs',
            'delete_doc',
            'delete_docs',
            'delete_others_docs',
            'delete_private_docs',
            'delete_published_docs',
            'publish_docs',
        );

        foreach ( $docspress_cap as $cap ) {
            $wp_roles->add_cap( 'docspress_manager', $cap );
            $wp_roles->add_cap( 'administrator', $cap );
            $wp_roles->add_cap( 'editor', $cap );
        }

        update_option( 'docspress_v3_updated_caps', $check_string );
    }

    /**
     * Register the post type
     *
     * @return void
     */
    public function register_post_type() {
        $docspress_archive_id = docspress()->get_option( 'docs_page_id', 'docspress_settings', false );
        $docs_page            = $docspress_archive_id ? get_post( $docspress_archive_id ) : false;

        $labels = array(
            'name'               => $docs_page ? get_the_title( $docs_page ) : _x( 'DocsPress', 'Post Type General Name', '@@text_domain' ),
            'singular_name'      => _x( 'Doc', 'Post Type Singular Name', '@@text_domain' ),
            'menu_name'          => __( 'Documentation', '@@text_domain' ),
            'parent_item_colon'  => __( 'Parent Doc', '@@text_domain' ),
            'all_items'          => __( 'All Documentations', '@@text_domain' ),
            'view_item'          => __( 'View Documentation', '@@text_domain' ),
            'add_new_item'       => __( 'Add Documentation', '@@text_domain' ),
            'add_new'            => __( 'Add New', '@@text_domain' ),
            'edit_item'          => __( 'Edit Documentation', '@@text_domain' ),
            'update_item'        => __( 'Update Documentation', '@@text_domain' ),
            'search_items'       => __( 'Search Documentation', '@@text_domain' ),
            'not_found'          => __( 'Not documentation found', '@@text_domain' ),
            'not_found_in_trash' => __( 'Not found in Trash', '@@text_domain' ),
        );

        $rewrite = array(
            'slug'       => $docs_page ? get_post_field( 'post_name', $docs_page ) : 'docs',
            'with_front' => false,

            // Since our archive is custom made and we output all available docs here,
            // we don't need to add pages support. This also solves issue with created
            // meta tags for next page like /page/2 .
            'pages'      => false,
            'feeds'      => true,
        );

        $args = array(
            'labels'              => $labels,
            'hierarchical'        => true,
            'public'              => true,
            'publicly_queryable'  => true,
            'show_ui'             => true,
            'show_in_menu'        => false,
            'show_in_nav_menus'   => true,
            'show_in_admin_bar'   => true,
            'menu_position'       => 5,
            'menu_icon'           => 'dashicons-media-document',
            'can_export'          => true,
            'has_archive'         => $docs_page ? urldecode( get_page_uri( $docspress_archive_id ) ) : 'docs',
            'exclude_from_search' => false,
            'show_in_rest'        => true,
            'rewrite'             => $rewrite,
            'map_meta_cap'        => true,
            'capability_type'     => array( 'doc', 'docs' ),
            'supports'            => array(
                'title',
                'editor',
                'thumbnail',
                'excerpt',
                'revisions',
                'page-attributes',
                'comments',
                'custom-fields',
            ),
        );

        register_post_type( $this->post_type, $args );

        register_taxonomy(
            'docs_category',
            $this->post_type,
            array(
                'label'              => esc_html__( 'Docs Categories', '@@text_domain' ),
                'labels'             => array(
                    'menu_name' => esc_html__( 'Categories', '@@text_domain' ),
                ),
                'rewrite'            => array(
                    'slug' => 'docs-category',
                ),
                'hierarchical'       => false,
                'publicly_queryable' => false,
                'show_in_nav_menus'  => false,
                'show_in_rest'       => true,
                'show_admin_column'  => true,
            )
        );
    }

    /**
     * Register helpfulness meta.
     */
    public function register_post_meta() {
        register_meta(
            'post',
            'nav_title',
            array(
                'object_subtype'    => 'docs',
                'type'              => 'string',
                'single'            => true,
                'show_in_rest'      => true,
                'sanitize_callback' => 'wp_strip_all_tags',
                'auth_callback'     => array( __CLASS__, 'rest_auth' ),
            )
        );
        register_meta(
            'post',
            'positive',
            array(
                'object_subtype' => 'docs',
                'type'           => 'string',
                'single'         => true,
                'show_in_rest'   => true,
                'auth_callback'  => array( __CLASS__, 'rest_auth' ),
            )
        );
        register_meta(
            'post',
            'negative',
            array(
                'object_subtype' => 'docs',
                'type'           => 'string',
                'single'         => true,
                'show_in_rest'   => true,
                'auth_callback'  => array( __CLASS__, 'rest_auth' ),
            )
        );
    }

    /**
     * Determines REST API authentication.
     *
     * @param bool   $allowed Whether it is allowed.
     * @param string $meta_key The meta key being checked.
     * @param int    $post_id The post ID being checked.
     * @param int    $user_id The user ID being checked.
     * @param string $cap The current capability.
     * @param array  $caps All capabilities.
     * @return bool Whether the user can do it.
     */
    // phpcs:ignore
    public static function rest_auth( $allowed, $meta_key, $post_id, $user_id, $cap, $caps ) {
        return user_can( $user_id, 'edit_post', $post_id );
    }

    /**
     * Get the value of a settings field
     *
     * @param string $option settings field name.
     * @param string $section the section name this field belongs to.
     * @param string $default_value default text if it's not found.
     *
     * @return mixed
     */
    public function get_option( $option, $section, $default_value = '' ) {

        $options = get_option( DocsPress_Settings_Upgrade::option_name( $section ) );

        if ( isset( $options[ $option ] ) ) {
            return 'off' === $options[ $option ] ? false : ( 'on' === $options[ $option ] ? true : $options[ $option ] );
        }

        return $default_value;
    }

    /**
     * Get template part or docs templates
     * Looks at the theme directory first
     *
     * @param string $name template file name.
     * @param array  $data template data.
     */
    public function get_template_part( $name, $data = array() ) {
        $name = (string) $name;

        // lookup at docspress/name.php.
        $template = locate_template(
            array(
                docspress()->theme_dir_path . "{$name}.php",
            )
        );

        // fallback to plugin default template.
        if ( $template ) {
            _deprecated_file( esc_html( "docspress/{$name}.php" ), '3.0.0', 'DocsPress blocks' );
        } elseif ( $name && file_exists( docspress()->template_path . "{$name}.php" ) ) {
            $template = docspress()->template_path . "{$name}.php";
        }

        if ( $template ) {
            $this->load_template( $template, $data );
        }
    }

    /**
     * Load template with additional data.
     *
     * @param string $template_path - template path.
     * @param array  $template_data - template data array.
     */
    public function load_template( $template_path, $template_data ) {
        if ( isset( $template_data ) && is_array( $template_data ) ) {
            // phpcs:ignore
            extract( $template_data );
        }

        if ( file_exists( $template_path ) ) {
            include $template_path;
        }
    }

    /**
     * Is Archive
     *
     * @return bool
     */
    public function is_archive() {
        return $this->is_archive;
    }

    /**
     * Is Single
     *
     * @return bool
     */
    public function is_single() {
        return $this->is_single;
    }

    /**
     * Get current document ID
     *
     * @return int
     */
    public function get_current_doc_id() {
        global $post;

        if ( $post->post_parent ) {
            $ancestors = get_post_ancestors( $post->ID );
            $root      = count( $ancestors ) - 1;
            $parent    = $ancestors[ $root ];
        } else {
            $parent = $post->ID;
        }

        return apply_filters( 'docspress_current_doc_id', $parent );
    }

    /**
     * Get document page title
     *
     * @return string
     */
    public function get_docs_page_title() {
        $title        = esc_html__( 'Documentation', '@@text_domain' );
        $docs_page_id = docspress()->get_option( 'docs_page_id', 'docspress_settings' );

        if ( $docs_page_id ) {
            $title = get_the_title( $docs_page_id );
        }

        return apply_filters( 'docspress_page_title', $title );
    }

    /**
     * Get document page content
     *
     * @return string
     */
    public function get_docs_page_content() {
        if ( doing_filter( 'the_content' ) ) {
            return '';
        }

        $content      = '';
        $docs_page_id = docspress()->get_option( 'docs_page_id', 'docspress_settings' );
        $docs_page    = $docs_page_id ? get_post( $docs_page_id ) : null;

        if ( $docs_page ) {
            $previous_post   = $GLOBALS['post'] ?? null;
            $GLOBALS['post'] = $docs_page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

            try {
                $content = apply_filters( 'the_content', get_the_content( null, false, $docs_page ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                $content = str_replace( ']]>', ']]&gt;', $content );
            } finally {
                $GLOBALS['post'] = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            }
        }

        return apply_filters( 'docspress_page_content', $content );
    }

    /**
     * Get breadcrumbs array
     *
     * @return array
     */
    public function get_breadcrumbs_array() {
        global $post;

        $result       = array();
        $docs_page_id = docspress()->get_option( 'docs_page_id', 'docspress_settings' );
        $ancestors    = 'docs' === $post->post_type ? get_post_ancestors( $post ) : array();
        $single       = DocsPress_Single_Documentation::id();

        if ( $single && in_array( $single, DocsPress_Single_Documentation::ancestors( $post ), true ) ) {
            foreach ( array_reverse( $ancestors ) as $id ) {
                if ( $single === $id ) {
                    continue;
                }

                $ancestor = get_post( $id );
                if ( ! $ancestor || ! DocsPress_Help_Center::is_readable( $ancestor ) ) {
                    break;
                }

                $result[] = array(
                    'label' => get_the_title( $ancestor ),
                    'url'   => get_permalink( $ancestor ),
                );
            }

            return apply_filters( 'docspress_breadcrumbs_array', $result );
        }

        $result[] = array(
            'label'    => __( 'Home', '@@text_domain' ),
            'url'      => home_url( '/' ),
        );

        if ( $docs_page_id ) {
            $result[] = array(
                'label' => get_the_title( $docs_page_id ) ? get_the_title( $docs_page_id ) : __( 'Docs', '@@text_domain' ),
                'url'   => get_permalink( $docs_page_id ),
            );
        }

        if ( 'docs' === $post->post_type && $post->post_parent ) {
            $parent_id   = $post->post_parent;
            $temp_crumbs = array();

            while ( $parent_id ) {
                $page          = get_post( $parent_id );
                $temp_crumbs[] = array(
                    'label'    => get_the_title( $page->ID ),
                    'url'      => get_permalink( $page->ID ),
                );
                $parent_id     = $page->post_parent;
            }

            $temp_crumbs = array_reverse( $temp_crumbs );

            foreach ( $temp_crumbs as $crumb ) {
                $result[] = $crumb;
            }
        }

        return apply_filters( 'docspress_breadcrumbs_array', $result );
    }

    /**
     * Next doc ID for the current doc page
     *
     * @return int
     */
    public function get_next_adjacent_doc_id() {
        global $post, $wpdb;

        $next_query = "SELECT ID FROM $wpdb->posts
        WHERE post_parent = $post->post_parent and post_type = 'docs' and post_status = 'publish' and menu_order > $post->menu_order
        ORDER BY menu_order ASC
        LIMIT 0, 1";

        // phpcs:ignore
        return (int) $wpdb->get_var( $next_query );
    }

    /**
     * Previous doc ID for the current doc page
     *
     * @return int
     */
    public function get_previous_adjacent_doc_id() {
        global $post, $wpdb;

        $prev_query = "SELECT ID FROM $wpdb->posts
        WHERE post_parent = $post->post_parent and post_type = 'docs' and post_status = 'publish' and menu_order < $post->menu_order
        ORDER BY menu_order DESC
        LIMIT 0, 1";

        // phpcs:ignore
        return (int) $wpdb->get_var( $prev_query );
    }
} // DocsPress
