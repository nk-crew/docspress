<?php
/**
 * Export to HTML.
 *
 * @package @@plugin_name
 */

/**
 * Export to HTML Class
 */
class DocsPress_Export {
    /**
     * Image extensions.
     *
     * @var array
     */
    public $img_extensions = array( 'gif', 'jpg', 'jpeg', 'png', 'tiff', 'tif', 'bmp', 'svg' );

    /**
     * Regexp to remove from final html.
     *
     * @var string
     */
    public $clean_html_regexp =
    '/<link.*(rel=(\"|\')profile(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')pingback(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')dns-prefetch(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')alternate(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')https:\/\/api.w.org\/(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')EditURI(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')wlwmanifest(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')next(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')prev(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')canonical(\"|\'))[^>]*?>/i
/<link.*(rel=(\"|\')shortlink(\"|\'))[^>]*?>/i
/<meta.*(name=(\"|\')generator(\"|\'))[^>]*?>/i';

    /**
     * Default CSS submitted by the 2.x settings form.
     *
     * @var string
     */
    private const LEGACY_DEFAULT_CSS =
    '.docspress-single-feedback,
.docspress-search-form,
.docspress-search-form-result {
    display: none;
}
body {
    background-color: #fff;
}';

    /**
     * Custom CSS.
     *
     * @var string
     */
    public $custom_css = ".docspress-feedback,\n" . self::LEGACY_DEFAULT_CSS;
    /**
     * Custom JS.
     *
     * @var string
     */
    public $custom_js = '';

    /**
     * Opens and closes the docs menu on narrow screens.
     *
     * Browsers load no module scripts for a page opened from disk, so the reader's own script never runs there.
     *
     * @var string
     */
    private const MENU_JS = <<<'JS'
(function () {
    var disabled = [];
    function openMenu() {
        return document.querySelector(':is(.docspress-help-center, .docspress-sidebar).is-menu-open');
    }
    function toggle(menu, open) {
        var button = menu.querySelector('.docspress-menubtn');
        var side = menu.querySelector('.docspress-side');
        var current = side.querySelector('[aria-current="page"]');
        menu.classList.toggle('is-menu-open', open);
        document.body.classList.toggle('docspress-menu-open', open);
        button.setAttribute('aria-expanded', String(open));
        disabled.splice(0).forEach(function (element) {
            element.inert = false;
        });
        for (var node = side; open && node !== document.body; node = node.parentElement) {
            Array.from(node.parentElement.children).forEach(function (sibling) {
                if (sibling !== node && !sibling.inert) {
                    sibling.inert = true;
                    disabled.push(sibling);
                }
            });
        }
        (open ? side.querySelector('.docspress-side-close') : button).focus({ preventScroll: true });
        if (open && current) {
            current.scrollIntoView({ block: 'center' });
        }
    }
    document.addEventListener('click', function (event) {
        var opened = openMenu();
        var button = event.target.closest('.docspress-menubtn');
        if (opened ? event.target.closest('.docspress-side') && !event.target.closest('.docspress-side-close') : !button) {
            return;
        }
        event.preventDefault();
        toggle(opened || button.closest('.docspress-sidebar-composed') || button.closest('.docspress-help-center, .docspress-sidebar'), !opened);
    });
    document.addEventListener('keydown', function (event) {
        var opened = openMenu();
        if (opened && event.key === 'Escape') {
            toggle(opened, false);
        }
    });
})();
JS;

    /**
     * Max delta.
     *
     * @var integer
     */
    public $max_delta = 1;

    /**
     * Site URL.
     *
     * @var string
     */
    public $wp_site_url;

    /**
     * Content URL.
     *
     * @var string
     */
    public $wp_content_url;

    /**
     * Content name.
     *
     * @var string
     */
    public $wp_content_name;

    /**
     * Root URL.
     *
     * @var string
     */
    public $wp_root_url;

    /**
     * Root dir.
     *
     * @var string
     */
    public $wp_root_dir;

    /**
     * Construct.
     */
    public function __construct() {
        if ( function_exists( 'domain_mapping_siteurl' ) ) {
            $this->wp_site_url    = domain_mapping_siteurl( get_current_blog_id() );
            $this->wp_content_url = str_replace( get_original_url( $this->wp_site_url ), $this->wp_site_url, content_url() );
        } else {
            $this->wp_site_url    = site_url();
            $this->wp_content_url = content_url();
        }
        $this->wp_content_name = '/' . wp_basename( WP_CONTENT_DIR );
        $this->wp_root_url     = str_replace( $this->wp_content_name, '', $this->wp_content_url );
        $this->wp_root_dir     = str_replace( $this->wp_content_name, '', WP_CONTENT_DIR );
    }

    /**
     * Array with saved URLs.
     *
     * @var array
     */
    protected $saved_urls = array();

    /**
     * Classic theme parts whose PHP must only execute once.
     *
     * @var array<string, array{html: string, classes: string[]}>
     */
    private array $classic_parts = array();

    /**
     * Save URL.
     *
     * @param string $old_url - old URL.
     * @param string $new_url - new URL.
     */
    public function save_url( $old_url, $new_url ) {
        $this->saved_urls[ $old_url ] = $new_url;
    }

    /**
     * Get URL.
     *
     * @param string $url - url.
     */
    public function get_url( $url ) {
        return isset( $this->saved_urls[ $url ] ) ? $this->saved_urls[ $url ] : false;
    }

    /**
     * Replace URLs.
     *
     * @param string $content - content.
     */
    public function replace_urls( $content ) {
        foreach ( $this->saved_urls as $old_url => $new_url ) {
            if ( preg_match( '/\.html$/', $new_url ) ) {
                $content = str_replace( '"' . $old_url . '"', '"' . $new_url . '"', $content );
                $content = str_replace( '\'' . $old_url . '\'', '\'' . $new_url . '\'', $content );
            } else {
                $content = str_replace( $old_url, $new_url, $content );
            }
        }
        return $content;
    }

    /**
     * Start the Server-Sent Events response.
     */
    private function start_stream() {
        // Turn off PHP output compression.
        // phpcs:disable
        $previous = error_reporting( error_reporting() & ~E_WARNING );
        ini_set( 'output_buffering', 'off' );
        ini_set( 'zlib.output_compression', false );
        error_reporting( $previous );
        // phpcs:enable

        if ( $GLOBALS['is_nginx'] ) {
            // Setting this header instructs Nginx to disable fastcgi_buffering
            // and disable gzip for this request.
            header( 'X-Accel-Buffering: no' );
            header( 'Content-Encoding: none' );
        }

        // Start the event stream.
        header( 'Content-Type: text/event-stream' );

        // 2KB padding for IE
        // phpcs:ignore
        echo ':' . str_repeat( ' ', 2048 ) . "\n\n";

        // Time to run the import!
        set_time_limit( 0 );

        // Ensure we're not buffered.
        wp_ob_end_flush_all();
        flush();
    }

    /**
     * Export a documentation through the authenticated response.
     *
     * @param int $doc_id Documentation ID.
     */
    public function run( $doc_id ) {
        $single = DocsPress_Single_Documentation::id() === (int) $doc_id;
        $docs   = get_pages(
            array(
                'post_type'      => 'docs',
                'child_of'       => $single ? 0 : $doc_id,
                'hierarchical'   => ! $single,
                'post_status'    => array( 'publish', 'draft' ),
                'posts_per_page' => '-1', // phpcs:ignore
                'sort_column'    => 'menu_order',
                'order'          => 'ASC',
            )
        );
        $placed = get_posts(
            array(
                'post_type'       => DocsPress_Collection_Items::POST_TYPE,
                'post_parent__in' => array( $doc_id, ...wp_list_pluck( $docs, 'ID' ) ),
                'posts_per_page'  => -1, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page
                'orderby'         => array(
                    'menu_order' => 'ASC',
                    'date'       => 'DESC',
                    'ID'         => 'ASC',
                ),
                'meta_key'        => DocsPress_Collection_Items::KIND_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'      => 'shared', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            )
        );
        $docs   = $this->build_tree( array_merge( $docs, $placed ), $doc_id );

        array_unshift(
            $docs,
            array(
                'id'        => $doc_id,
                'file_name' => 'index.html',
                'permalink' => get_permalink( $doc_id ),
            )
        );

        if ( wp_doing_ajax() ) {
            $this->start_stream();
        }

        $this->saved_urls    = array();
        $this->classic_parts = array();
        $this->max_delta     = count( $docs ) + 1;
        $permalinks          = array_count_values( array_column( $docs, 'permalink' ) );
        $page_urls           = array();
        $ancestors           = DocsPress_Single_Documentation::ancestors( get_post( $doc_id ) );
        $documentation_id    = $ancestors ? (int) end( $ancestors ) : $doc_id;
        foreach ( $docs as $doc ) {
            $page_urls[ $doc['id'] ] = add_query_arg( 'p', $doc['id'], home_url( '/' ) );
            $this->save_url( $page_urls[ $doc['id'] ], $doc['file_name'] );
            if ( 1 === ( $permalinks[ $doc['permalink'] ] ?? 0 ) ) {
                $this->save_url( $doc['permalink'], $doc['file_name'] );
            }
            if ( DocsPress_Help_Center::article_url( $doc['id'], $documentation_id ) !== $doc['permalink'] ) {
                foreach ( array( $page_urls[ $doc['id'] ], $doc['permalink'] ) as $url ) {
                    $this->save_url( esc_url( add_query_arg( DocsPress_Help_Center::DOCUMENTATION_ARG, get_post_field( 'post_name', $documentation_id ), $url ) ), $doc['file_name'] );
                }
            }
        }

        $reservation = $this->reserve_private_path();
        if ( false === $reservation ) {
            $this->emit_sse_message( '', 'error' );
            return;
        }

        $directory = $reservation . '-export';
        $page_link = static fn ( $url, $post ) => $page_urls[ $post->ID ] ?? $url;
        $abort     = ignore_user_abort( true );
        try {
            if ( ! mkdir( $directory, 0700 ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir
                $this->emit_sse_message( '', 'error' );
                return;
            }
            add_filter( 'post_type_link', $page_link, PHP_INT_MAX, 2 );
            try {
                $pages = $directory . '/pages';
                foreach ( $docs as $doc ) {
                    $this->emit_sse_message( $doc['file_name'] );
                    if ( connection_aborted() || ! $this->run_single( $doc['id'], $doc['file_name'], $pages, $doc['collection'] ?? 0 ) ) {
                        $this->emit_sse_message( '', 'error' );
                        return;
                    }
                }

                $this->emit_sse_message( 'ZIP Documentation' );
                $archive = $directory . '/archive.zip';
                if ( ! $this->zip( $pages, $archive ) || ! $this->stream_archive( $archive ) ) {
                    $this->emit_sse_message( '', 'error' );
                    return;
                }
                $slug = get_post_field( 'post_name', $doc_id );
                $this->emit_sse_message( ( '' === $slug ? (string) $doc_id : $slug ) . '.zip', 'complete' );
            } finally {
                remove_filter( 'post_type_link', $page_link, PHP_INT_MAX );
                $this->rimraf_dir( $directory );
            }
        } finally {
            unlink( $reservation ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
            ignore_user_abort( $abort );
        }
    }

    /**
     * Reserve a unique path outside the web root, including on hosts with WP_TEMP_DIR.
     *
     * @return string|false
     */
    private function reserve_private_path() {
        $web_root = filter_input( INPUT_SERVER, 'DOCUMENT_ROOT' );
        $roots    = array_filter( array( ABSPATH, WP_CONTENT_DIR, $web_root ) );
        foreach ( array_unique( array( get_temp_dir(), sys_get_temp_dir() ) ) as $directory ) {
            $temp = realpath( $directory );
            if ( ! $temp || ! wp_is_writable( $temp ) ) {
                continue;
            }
            foreach ( $roots as $root ) {
                $root = realpath( $root );
                if ( $root && str_starts_with( trailingslashit( wp_normalize_path( $temp ) ), trailingslashit( wp_normalize_path( $root ) ) ) ) {
                    continue 2;
                }
            }
            $reservation = tempnam( $temp, 'docspress-' );
            if ( $reservation ) {
                return $reservation;
            }
        }
        return false;
    }

    /**
     * Stream the archive over the request that authorized it.
     *
     * @param string $archive Temporary archive path.
     * @return bool
     */
    private function stream_archive( $archive ) {
        $file = fopen( $archive, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        if ( false === $file ) {
            return false;
        }
        try {
            while ( ! feof( $file ) && ! connection_aborted() ) {
                $bytes = fread( $file, 48 * 1024 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
                if ( false === $bytes ) {
                    return false;
                }
                if ( '' !== $bytes ) {
                    $this->emit_sse_message( base64_encode( $bytes ), 'archive' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
                }
            }
            return feof( $file );
        } finally {
            fclose( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
        }
    }

    /**
     * Render the same single-post template WordPress uses on the front end.
     *
     * @param int $post_id Document ID.
     * @param int $collection_id Collection that shows a shared article, or 0 to read the document at its own place.
     * @return string
     */
    private function render_page( $post_id, $collection_id ) {
        global $wp_query, $wp_the_query, $post, $wp_scripts, $wp_styles, $wp_script_modules, $wp_filter;

        $document = get_post( $post_id );
        if ( ! $document || 'docs' !== $document->post_type || ! self::can_read( $document ) ) {
            return '';
        }

        $previous_query = $wp_query;
        $previous_main  = $wp_the_query;
        $previous_post  = $post;
        $scripts        = wp_scripts();
        $styles         = wp_styles();
        $modules        = wp_script_modules();
        $context        = DocsPress_Help_Center::get_context();
        $admin_bar      = is_admin_bar_showing();
        $exporter       = get_current_user_id();

        $emoji_priority   = has_action( 'wp_print_styles', 'print_emoji_styles' );
        $enqueue_priority = is_admin() ? has_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' ) : false;

        $reload_part  = $this->render_classic_part( ... );
        $block_assets = static function () {
            if ( is_admin() ) {
                wp_enqueue_style( 'wp-block-library' );
                if ( current_theme_supports( 'wp-block-styles' ) ) {
                    wp_enqueue_style( 'wp-block-library-theme' );
                }
                // AJAX would make core enqueue every registered block instead of only those rendered.
                $priority = has_action( 'enqueue_block_assets', 'wp_enqueue_registered_block_scripts_and_styles' );
                if ( false !== $priority ) {
                    remove_action( 'enqueue_block_assets', 'wp_enqueue_registered_block_scripts_and_styles', $priority );
                }
                try {
                    do_action( 'enqueue_block_assets' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
                } finally {
                    if ( false !== $priority ) {
                        add_action( 'enqueue_block_assets', 'wp_enqueue_registered_block_scripts_and_styles', $priority );
                    }
                }
            }
        };

        $enqueue_emoji_styles = static function () {
            global $current_screen;

            // Core chooses which legacy print hook to consume from the current screen.
            $screen         = $current_screen;
            $current_screen = WP_Screen::get( 'front' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            try {
                wp_enqueue_emoji_styles();
            } finally {
                $current_screen = $screen; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            }
        };

        $require_password = static fn ( $required, $page ) => $required || ! empty( $page->post_password );

        show_admin_bar( false );
        // WordPress tracks assets it has already printed on each page.
        // phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
        $wp_scripts        = clone $scripts;
        $wp_styles         = clone $styles;
        $wp_script_modules = clone $modules; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
        $wp_query          = new WP_Query();
        $wp_the_query      = $wp_query;
        // phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
        $this->move_script_module_hooks( $modules, $wp_script_modules );
        add_action( 'wp_before_load_template', $reload_part, 10, 3 );
        add_action( 'wp_enqueue_scripts', $block_assets );
        if ( false !== $enqueue_priority ) {
            // Replacing only the callable preserves its order relative to theme hooks at the same priority.
            $emoji_enqueue_callback = &$wp_filter['wp_enqueue_scripts']->callbacks[ $enqueue_priority ]['wp_enqueue_emoji_styles']['function'];
            $previous_emoji_enqueue = $emoji_enqueue_callback;
            $emoji_enqueue_callback = $enqueue_emoji_styles;
        }
        add_filter( 'post_password_required', $require_password, PHP_INT_MAX, 2 );
        ob_start();
        $locale_changed = false;
        try {
            $wp_query->query(
                array(
                    'post_type'   => 'docs',
                    'post_status' => $document->post_status,
                    'p'           => $post_id,
                )
            );
            if ( $post_id !== $wp_query->get_queried_object_id() ) {
                return '';
            }
            $post = $wp_query->post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            $wp_query->setup_postdata( $post );
            // Authorize the requested post above, then render the theme as a public reader.
            $locale_changed = switch_to_locale( get_locale() );
            wp_set_current_user( 0 );
            DocsPress_Help_Center::forget();
            if ( $collection_id ) {
                $placement           = DocsPress_Help_Center::context_for_post( $collection_id );
                $placement['post']   = $post;
                $placement['placed'] = true;
                DocsPress_Help_Center::set_context( $placement );
            }
            $template = get_single_template();
            if ( ! $template ) {
                $template = get_singular_template();
            }
            if ( ! $template ) {
                $template = get_index_template();
            }
            // The front-end template_redirect hook normally selects the block layout.
            $use_block_template = ABSPATH . WPINC . '/template-canvas.php' === $template && ! DocsPress_Template_Loader::uses_legacy_templates();
            $has_block_template = static fn () => true;
            if ( $use_block_template ) {
                add_filter( 'docspress_has_block_template', $has_block_template );
            }
            try {
                $template = apply_filters( 'template_include', $template ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            } finally {
                if ( $use_block_template ) {
                    remove_filter( 'docspress_has_block_template', $has_block_template );
                }
            }
            if ( ! $template ) {
                return '';
            }
            include $template;
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            remove_action( 'wp_before_load_template', $reload_part );
            remove_action( 'wp_enqueue_scripts', $block_assets );
            remove_filter( 'post_password_required', $require_password, PHP_INT_MAX );
            if ( false !== $enqueue_priority && $emoji_enqueue_callback === $enqueue_emoji_styles ) {
                $emoji_enqueue_callback = $previous_emoji_enqueue;
            }
            // Core consumes this hook when enqueuing emoji CSS, once for each page's style queue.
            if ( false !== $emoji_priority && false === has_action( 'wp_print_styles', 'print_emoji_styles' ) ) {
                add_action( 'wp_print_styles', 'print_emoji_styles', $emoji_priority );
            }
            $this->move_script_module_hooks( $wp_script_modules, $modules );
            // phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited
            $wp_query          = $previous_query;
            $wp_the_query      = $previous_main;
            $post              = $previous_post;
            $wp_scripts        = $scripts;
            $wp_styles         = $styles;
            $wp_script_modules = $modules; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
            // phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
            wp_set_current_user( $exporter );
            if ( $locale_changed ) {
                restore_previous_locale();
            }
            DocsPress_Help_Center::forget();
            DocsPress_Help_Center::set_context( $context );
            show_admin_bar( $admin_bar );
        }
    }

    /**
     * Reuse once-only theme parts while still running each page's head and footer hooks.
     *
     * @param string $path Theme part path.
     * @param bool   $load_once Whether WordPress normally skips this part after its first load.
     * @param array  $args Template arguments.
     */
    private function render_classic_part( $path, $load_once, $args ) {
        if ( ! $load_once || ! preg_match( '/^(?:header|footer|sidebar)(?:-.+)?\.php$/', wp_basename( $path ) ) ) {
            return;
        }

        $hooks  = array(
            'wp_head'      => '<!--docspress-export-head-->',
            'wp_body_open' => '<!--docspress-export-body-open-->',
            'wp_footer'    => '<!--docspress-export-footer-->',
        );
        $output = array();
        if ( isset( $this->classic_parts[ $path ] ) ) {
            $cached = $this->classic_parts[ $path ];
            $part   = $cached['html'];
            $body   = new WP_HTML_Tag_Processor( $part );
            if ( $body->next_tag( 'BODY' ) && is_string( $body->get_attribute( 'class' ) ) ) {
                $classes = preg_split( '/\s+/', trim( $body->get_attribute( 'class' ) ) );
                $custom  = array_diff( $classes, $cached['classes'] );
                $body->set_attribute( 'class', implode( ' ', array_unique( array_merge( get_body_class(), $custom ) ) ) );
                $part = $body->get_updated_html();
            }
            foreach ( $hooks as $hook => $marker ) {
                if ( str_contains( $part, $marker ) ) {
                    ob_start();
                    $hook();
                    $output[ $marker ] = ob_get_clean();
                }
            }
        } else {
            $symbol_count = static fn () => count( get_defined_functions()['user'] ) + count( get_declared_classes() ) + count( get_declared_interfaces() ) + count( get_declared_traits() ) + count( get_defined_constants( true )['user'] ?? array() );
            $before       = $symbol_count();
            $hook_symbols = 0;
            $hook_before  = array();
            $capture      = array();
            foreach ( $hooks as $hook => $marker ) {
                $capture[ $hook ]['begin']  = static function () use ( $hook, $symbol_count, &$hook_before ) {
                    $hook_before[ $hook ] = $symbol_count();
                    ob_start();
                };
                $capture[ $hook ]['finish'] = static function () use ( $hook, $marker, $symbol_count, &$hook_before, &$hook_symbols, &$output ) {
                    $hook_symbols     += $symbol_count() - $hook_before[ $hook ];
                    $output[ $marker ] = ob_get_clean();
                    echo $marker; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static archive marker.
                };
                add_action( $hook, $capture[ $hook ]['begin'], PHP_INT_MIN, 0 );
                add_action( $hook, $capture[ $hook ]['finish'], PHP_INT_MAX, 0 );
            }
            ob_start();
            try {
                load_template( $path, false, $args );
                $part = (string) ob_get_contents();
            } finally {
                ob_end_clean();
                foreach ( $capture as $hook => $handlers ) {
                    remove_action( $hook, $handlers['begin'], PHP_INT_MIN );
                    remove_action( $hook, $handlers['finish'], PHP_INT_MAX );
                }
            }

            if ( $symbol_count() > $before + $hook_symbols ) {
                $this->classic_parts[ $path ] = array(
                    'html'    => $part,
                    'classes' => get_body_class(),
                );
            }
        }
        echo strtr( $part, $output ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme template output.
    }

    /**
     * The script-module hooks hold a reference to the original registry.
     *
     * @param WP_Script_Modules $from Original instance.
     * @param WP_Script_Modules $to Replacement instance.
     */
    private function move_script_module_hooks( $from, $to ) {
        global $wp_filter;

        foreach ( array( 'wp_head', 'wp_footer' ) as $hook ) {
            foreach ( $wp_filter[ $hook ]->callbacks ?? array() as $priority => $callbacks ) {
                foreach ( $callbacks as $callback ) {
                    $function = $callback['function'];
                    if ( is_array( $function ) && $from === $function[0] ) {
                        remove_action( $hook, $function, $priority );
                        add_action( $hook, array( $to, $function[1] ), $priority, $callback['accepted_args'] );
                    }
                }
            }
        }
    }

    /**
     * Whether the current exporter can include this document.
     *
     * @param WP_Post $post Document.
     * @return bool
     */
    private static function can_read( $post ) {
        if ( 'publish' !== $post->post_status ) {
            return get_current_user_id() === (int) $post->post_author || current_user_can( 'read_post', $post->ID );
        }
        if ( DocsPress_Single_Documentation::readable_ancestors( $post, true ) ) {
            return true;
        }
        foreach ( DocsPress_Single_Documentation::ancestors( $post ) as $id ) {
            $ancestor = get_post( $id );
            if ( ! $ancestor || '' !== $ancestor->post_password ||
                ( 'publish' !== $ancestor->post_status && ! self::can_read( $ancestor ) ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Run single document.
     *
     * @param int    $post_id Document ID.
     * @param string $file_name File name.
     * @param string $export_path Export path.
     * @param int    $collection_id Collection that shows a shared article, or 0 to read the document at its own place.
     * @return bool
     */
    private function run_single( $post_id, $file_name, $export_path, $collection_id ) {
        $content = $this->render_page( $post_id, $collection_id );

        // check if html.
        if ( ( ( stripos( $content, '<html' ) === false ) && ( stripos( $content, '<!DOCTYPE html' ) === false ) ) || preg_match( '/<html[^>]*(?:amp|⚡)/', $content ) === 1 || stripos( $content, '<xsl:stylesheet' ) !== false ) {
            return false;
        }

        // parse and save all js files.
        if ( preg_match_all( '#<script.*</script>#Usmi', $content, $matches ) ) {
            foreach ( $matches[0] as $tag ) {
                if ( preg_match( '#<script[^>]*src=("|\')([^>]*)("|\')#Usmi', $tag, $source ) ) {
                    $url  = $this->normalize_url( $source[2] );
                    $path = $this->get_path( $url );

                    // copy file.
                    if ( $path && ! $this->get_url( $url ) ) {
                        $relative_path = $this->get_assets_relative_path( $path );
                        $copy_to       = $export_path . '/' . $relative_path;

                        $this->copy_file( $path, $copy_to );

                        $this->save_url( $url, '.' . $relative_path );
                    }
                }
            }
        }

        // parse and save all css files.
        if ( preg_match_all( '#(<link[^>]*stylesheet[^>]*>)#Usmi', $content, $matches ) ) {
            foreach ( $matches[0] as $tag ) {
                if ( preg_match( '#<link.*href=("|\')(.*)("|\')#Usmi', $tag, $source ) ) {
                    $url  = $this->normalize_url( $source[2] );
                    $path = $this->get_path( $url );

                    // copy file.
                    if ( $path && ! $this->get_url( $url ) ) {
                        $relative_path = $this->get_assets_relative_path( $path );
                        $copy_to       = $export_path . '/' . $relative_path;

                        if ( $this->copy_file( $path, $copy_to ) ) {
                            // find imported images, fonts and other files in css content.
                            $this->parse_css( $url, $export_path );
                        }

                        $this->save_url( $url, '.' . $relative_path );
                    }
                }
            }
        }

        // find all links in html.
        preg_match_all( '#\bhttps?://[^\s()<>]+(?:\([\w\d]+\)|([^[:punct:]\s]|/))#', $content, $matches );
        if ( is_array( $matches ) ) {
            foreach ( $matches[0] as $url ) {
                $url = $this->normalize_url( $url );

                // save images.
                $url_ext = pathinfo( $url, PATHINFO_EXTENSION );
                if ( in_array( $url_ext, $this->img_extensions, true ) && ! $this->get_url( $url ) ) {
                    $path = $this->get_path( $url );

                    // copy file.
                    if ( $path ) {
                        $relative_path = $this->get_assets_relative_path( $path );
                        $copy_to       = $export_path . '/' . $relative_path;

                        $this->copy_file( $path, $copy_to );

                        $this->save_url( $url, '.' . $relative_path );
                    }
                }
            }
        }

        // replace all document links.
        $content = $this->replace_urls( $content );

        // add js and css.
        // Copying and searching need the site, so their buttons do nothing in an archive.
        $offline   = '<style>.docspress-copy, .docspress-bar-search { display: none !important; }</style>' . "\n<script>" . self::MENU_JS . "</script>\n";
        $content   = str_replace( '</head>', $offline . '</head>', $content );
        $custom_js = docspress()->get_option( 'custom_js', 'docspress_export', $this->custom_js );
        if ( $custom_js ) {
            $content = str_replace( '</head>', "\n<script>" . $custom_js . "</script>\n\n</head>", $content );
        }
        $custom_css = docspress()->get_option( 'custom_css', 'docspress_export', $this->custom_css );
        if ( is_string( $custom_css ) && self::LEGACY_DEFAULT_CSS === str_replace( "\r\n", "\n", trim( $custom_css ) ) ) {
            $custom_css = $this->custom_css;
        }
        if ( $custom_css ) {
            if ( false !== stripos( $custom_css, '</style>' ) ) {
                $custom_css = trim( preg_replace( '#<style[^>]*>(.*)</style>#is', '$1', $custom_css ) );
            }
            $content = str_replace( '</head>', '<style type="text/css">' . $custom_css . "</style>\n\n</head>", $content );
        }

        $content = $this->clean_html( $content );

        // save html file.
        $html_path = $export_path . '/' . $file_name;
        return wp_mkdir_p( dirname( $html_path ) ) && false !== file_put_contents( $html_path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }

    /**
     * Build tree.
     *
     * @param array  $docs - all documents array, with the placements of shared articles.
     * @param int    $parent_id - parent doc id.
     * @param string $name_pre - name of parent doc.
     */
    public function build_tree( $docs, $parent_id = 0, $name_pre = '' ) {
        $result = array();

        if ( ! $docs ) {
            return $result;
        }

        $collections = DocsPress_Single_Documentation::id() === (int) $parent_id && $parent_id
            ? array_fill_keys( DocsPress_Single_Documentation::collections( $parent_id ), true )
            : array();
        $children    = array();
        foreach ( $docs as $doc ) {
            $parent                = isset( $collections[ $doc->ID ] ) ? (int) $parent_id : (int) $doc->post_parent;
            $children[ $parent ][] = $doc;
        }
        foreach ( $children as &$siblings ) {
            usort( $siblings, static fn ( $a, $b ) => (int) $a->menu_order <=> (int) $b->menu_order );
        }
        unset( $siblings );

        // An article placed in several collections gets one page, at its own place when it lives in this tree.
        $listed = array();
        $queue  = array( (int) $parent_id );
        while ( $queue ) {
            foreach ( $children[ array_pop( $queue ) ] ?? array() as $doc ) {
                if ( 'docs' === $doc->post_type ) {
                    $listed[ $doc->ID ] = true;
                    $queue[]            = $doc->ID;
                }
            }
        }

        $walk   = static function ( $parent_id, $prefix, &$number ) use ( $children, &$listed, &$walk, &$result ) {
            foreach ( $children[ $parent_id ] ?? array() as $doc ) {
                if ( DocsPress_Collection_Items::POST_TYPE === $doc->post_type ) {
                    $collection = get_post( $doc->post_parent );
                    if ( DocsPress_Help_Center::is_documentation( $collection ) || ! self::can_read( $collection ) ||
                        ( DocsPress_Single_Documentation::id() && '' !== $collection->post_password ) ) {
                        continue;
                    }
                    $article = get_post( (int) get_post_meta( $doc->ID, DocsPress_Collection_Items::ARTICLE_META, true ) );
                    if ( $article && ! isset( $listed[ $article->ID ] ) && DocsPress_Collection_Items::is_shared( $article->ID ) &&
                        in_array( $article->post_status, array( 'publish', 'draft' ), true ) && self::can_read( $article ) ) {
                        $listed[ $article->ID ] = true;
                        $result[]               = array(
                            'id'         => $article->ID,
                            'file_name'  => $prefix . ( $number++ ) . '.' . $article->post_name . '.html',
                            'permalink'  => get_permalink( $article ),
                            'collection' => $doc->post_parent,
                        );
                    }
                    continue;
                }
                if ( ! self::can_read( $doc ) ) {
                    $walk( $doc->ID, $prefix, $number );
                    continue;
                }

                $child_prefix = $prefix . ( $number++ ) . '.';
                $result[]     = array(
                    'id'        => $doc->ID,
                    'file_name' => $child_prefix . $doc->post_name . '.html',
                    'permalink' => get_permalink( $doc->ID ),
                );
                $child_number = 1;
                $walk( $doc->ID, $child_prefix, $child_number );
            }
        };
        $number = 1;
        $walk( (int) $parent_id, $name_pre, $number );

        return $result;
    }

    /**
     * Parse CSS.
     *
     * @param string $css_url - css url.
     * @param string $export_path - export path.
     */
    public function parse_css( $css_url, $export_path ) {
        $css_path = $this->get_path( $css_url );
        $assets   = array();

        if ( ! $css_path ) {
            return;
        }

        // get css content and remove comments.
        // phpcs:ignore
        $css_content_nocomments = preg_replace( '#/\*.*\*/#Um', '', file_get_contents( $css_path ) );

        // find imported files in css content.
        preg_match_all( "/@import[ ]*['\"]{0,}(url\()*['\"]*([^;'\"\)]*)['\"\)]*/ui", $css_content_nocomments, $matches );
        if ( is_array( $matches ) ) {
            foreach ( $matches[2] as $import ) {
                $url      = $this->normalize_url( $import );
                $path     = $this->get_path( $url, $css_url );
                $assets[] = $path;

                if ( $path && file_exists( $path ) && is_readable( $path ) ) {
                    $assets[] = $path;

                    // copy CSS file.
                    $relative_path = $this->get_assets_relative_path( $path );
                    $copy_to       = $export_path . '/' . $relative_path;

                    if ( $this->copy_file( $path, $copy_to ) ) {
                        // find imported images, fonts and other files in css content.
                        $this->parse_css( $url, $export_path );
                    }
                }
            }
        }

        // find images.
        preg_match_all( '#(background[^;{}]*url\((?!\s?"?\'?\s?data)(.*)\)[^;}]*)(?:;|$|})#Usm', $css_content_nocomments, $matches );
        if ( is_array( $matches ) ) {
            foreach ( $matches[2] as $count => $url ) {
                $path = $this->get_path( $url, $css_url );

                if ( $path ) {
                    $assets[] = $path;
                }
            }
        }

        // find fonts.
        $fonturl_regex = $this->get_fonts_regex();
        preg_match_all( $fonturl_regex, $css_content_nocomments, $matches );
        if ( is_array( $matches ) ) {
            foreach ( $matches[0] as $count => $url ) {
                $path = $this->get_path( $url, $css_url );

                if ( $path ) {
                    $assets[] = $path;
                }
            }
        }

        // copy all assets to destination folder.
        $assets = array_unique( $assets );
        foreach ( $assets as $asset ) {
            $relative_path = $this->get_assets_relative_path( $asset );
            $copy_to       = $export_path . '/' . $relative_path;

            $this->copy_file( $asset, $copy_to );
        }

        unset( $css_content_nocomments );
        unset( $assets );
    }

    /**
     * Get fonts.
     *
     * @return string
     */
    public function get_fonts_regex() {
        // regex to find fonts, externalised to avoid nasty errors for php < 5.3
        // http://stackoverflow.com/questions/21392684/extracting-urls-from-font-face-by-searching-within-font-face-for-replacement.
        return <<<'LOD'
~
(?(DEFINE)
    (?<quoted_content>
        (["']) (?>[^"'\\]++ | \\{2} | \\. | (?!\g{-1})["'] )*+ \g{-1}
    )
    (?<comment> /\* .*? \*/ )
    (?<url_skip> (?: https?: | data: ) [^"'\s)}]*+ )
    (?<other_content>
        (?> [^u}/"']++ | \g<quoted_content> | \g<comment>
          | \Bu | u(?!rl\s*+\() | /(?!\*)
          | \g<url_start> \g<url_skip> ["']?+
        )++
    )
    (?<anchor> \G(?<!^) ["']?+ | @font-face \s*+ { )
    (?<url_start> url\( \s*+ ["']?+ )
)

\g<comment> (*SKIP)(*FAIL) |

\g<anchor> \g<other_content>?+ \g<url_start> \K [./]*+

( [^"'\s)}]*+ )    # url
~xs
LOD;
    }

    /**
     * Get path from URL.
     *
     * @param string  $url - url.
     * @param boolean $base_url - base url.
     * @return string
     */
    public function get_path( $url, $base_url = false ) {
        $url = $this->normalize_url( $url );

        // phpcs:ignore
        $site_host = parse_url( $this->wp_site_url, PHP_URL_HOST );

        // normalize.
        if ( strpos( $url, '//' ) === 0 ) {
            if ( is_ssl() ) {
                $url = 'https:' . $url;
            } else {
                $url = 'http:' . $url;
            }
        } elseif ( ( strpos( $url, '//' ) === false ) && ( strpos( $url, $site_host ) === false ) ) {
            if ( $this->wp_site_url === $site_host ) {
                $url = $this->wp_site_url . $url;
            } elseif ( $base_url && strpos( $url, 'http' ) !== 0 ) {
                if ( strpos( $url, './' ) === 0 ) {
                    $url = preg_replace( '^/.\//', '', $url );
                }
                $base_url_folder = pathinfo( $base_url, PATHINFO_DIRNAME );
                $url             = trailingslashit( $base_url_folder ) . $url;
            } else {
                $subdir_levels = substr_count( preg_replace( '/https?:\/\//', '', $this->wp_site_url ), '/' );
                $url           = $this->wp_site_url . str_repeat( '/..', $subdir_levels ) . $url;
            }
        }

        // first check; hostname wp site should be hostname of url.
        // phpcs:ignore
        $this_host = @parse_url( $url, PHP_URL_HOST );
        if ( $this_host !== $site_host ) {
            return false;
        }

        // try to remove "wp root url" from url while not minding http<>https.
        $tmp_ao_root = preg_replace( '/https?:/', '', $this->wp_root_url );
        $tmp_url     = preg_replace( '/https?:/', '', $url );
        $path        = str_replace( $tmp_ao_root, '', $tmp_url );

        // final check; if path starts with :// or //, this is not a URL in the WP context and we have to assume we can't aggregate.
        if ( preg_match( '#^:?//#', $path ) ) {
            /** External script/css (adsense, etc) */
            return false;
        }

        $path = str_replace( '//', '/', $this->wp_root_dir . $path );
        return $path;
    }

    /**
     * Get assets relative path.
     *
     * @param string $path - path.
     * @return string
     */
    public function get_assets_relative_path( $path ) {
        $path = str_replace( $this->wp_root_dir, '', $path );
        $path = preg_replace( '/^\/wp-content/', '/assets/', $path );
        $path = preg_replace( '/^\/wp-includes/', '/assets/', $path );
        $path = str_replace( '//', '/', $path );
        return $path;
    }

    /**
     * Copy file.
     *
     * @param string $from - from path.
     * @param string $to - to path.
     * @return boolean
     */
    public function copy_file( $from, $to ) {
        if ( ! file_exists( $to ) && file_exists( $from ) ) {
            wp_mkdir_p( pathinfo( $to, PATHINFO_DIRNAME ) );

            // phpcs:ignore
            @copy( $from, $to );

            return true;
        }
        return false;
    }

    /**
     * Normalize url.
     *
     * @param string $url - url.
     * @return string
     */
    public function normalize_url( $url ) {
        $url = trim( $url, " \t\n\r\0\x0B\"'" );
        if ( strpos( $url, '%' ) !== false ) {
            $url = urldecode( $url );
        }
        if ( strpos( $url, '?' ) !== false ) {
            $url = strtok( $url, '?' );
        }
        return $url;
    }

    /**
     * Clean HTML string.
     *
     * @param string $html - html.
     * @return string
     */
    public function clean_html( $html ) {
        $regexp_array = explode( "\n", docspress()->get_option( 'clean_html', 'docspress_export', $this->clean_html_regexp ) );
        foreach ( $regexp_array as $reg ) {
            $reg = trim( $reg );
            if ( $reg && preg_match( $reg, '' ) !== false ) {
                $html = preg_replace( $reg, '', $html );
            }
        }
        $html = preg_replace( "/(\r?\n){2,}/", "\n\n", $html );
        return $html;
    }

    /**
     * Zip document.
     *
     * @param string $source Export folder.
     * @param string $destination Temporary ZIP path.
     * @return bool
     */
    private function zip( $source, $destination ) {
        if ( ! extension_loaded( 'zip' ) || ! is_dir( $source ) ) {
            return false;
        }

        $zip = new ZipArchive();
        if ( true !== $zip->open( $destination, ZipArchive::CREATE | ZipArchive::EXCL ) ) {
            return false;
        }
        $files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $source, FilesystemIterator::SKIP_DOTS ) );
        foreach ( $files as $file ) {
            $path = $file->getPathname();
            if ( ! $zip->addFile( $path, wp_normalize_path( substr( $path, strlen( $source ) + 1 ) ) ) ) {
                $zip->close();
                return false;
            }
        }
        return $zip->close();
    }

    /**
     * Remove dir.
     *
     * @param string $dir - dir path.
     * @return boolean
     */
    public function rimraf_dir( $dir ) {
        if ( ! is_dir( $dir ) ) {
            return true;
        }
        $files = array_diff( scandir( $dir ), array( '.', '..' ) );
        foreach ( $files as $file ) {
            ( is_dir( "$dir/$file" ) ) ? $this->rimraf_dir( "$dir/$file" ) : unlink( "$dir/$file" ); // phpcs:ignore
        }
        return rmdir( $dir ); // phpcs:ignore
    }

    /**
     * Emit a Server-Sent Events message.
     *
     * @param string $message - message.
     * @param string $action - action.
     */
    protected function emit_sse_message( $message, $action = 'message' ) {
        $data = array(
            'action'    => $action,
            'message'   => $message,
            'max_delta' => $this->max_delta,
        );

        echo "event: message\n";
        echo 'data: ' . wp_json_encode( $data ) . "\n\n";
        // Extra padding.
        echo ':' . str_repeat( ' ', 2048 ) . "\n\n"; // phpcs:ignore
        flush();
    }
}
