<?php
/**
 * Help center markup: the layout block and each of its parts.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Help center view.
 */
class DocsPress_Help_Center_View {
    /**
     * Block attributes the layout reads, with their defaults.
     *
     * @var array
     */
    const DEFAULTS = array(
        'sidebar'         => true,
        'toc'             => true,
        'contentWidth'    => 'default',
        'showBreadcrumbs' => true,
        'showPrevNext'    => true,
        'showFeedback'    => true,
        'showCopyPage'    => true,
    );

    /**
     * Comments of a block theme: title, list, pagination and form.
     *
     * @var string
     */
    const COMMENTS_BLOCK = '<!-- wp:comments --><div class="wp-block-comments">'
        . '<!-- wp:comments-title /--><!-- wp:comment-template --><!-- wp:columns --><div class="wp-block-columns"><!-- wp:column --><div class="wp-block-column">'
        . '<!-- wp:comment-author-name /--><!-- wp:comment-date /--><!-- wp:comment-content /--><!-- wp:comment-reply-link /-->'
        . '</div><!-- /wp:column --></div><!-- /wp:columns --><!-- /wp:comment-template -->'
        . '<!-- wp:comments-pagination --><!-- wp:comments-pagination-previous /--><!-- wp:comments-pagination-numbers /--><!-- wp:comments-pagination-next /--><!-- /wp:comments-pagination -->'
        . '<!-- wp:post-comments-form /--></div><!-- /wp:comments -->';

    /**
     * Icon paths, drawn on a 24px grid with a 1.75 stroke.
     *
     * @var array
     */
    const ICONS = array(
        'search'     => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'updown'     => '<path d="m7 15 5 5 5-5"/><path d="m7 9 5-5 5 5"/>',
        'check'      => '<path d="M20 6 9 17l-5-5"/>',
        'menu'       => '<path d="M4 7h16M4 12h16M4 17h16"/>',
        'close'      => '<path d="M18 6 6 18M6 6l12 12"/>',
        'copy'       => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1"/>',
        'down'       => '<path d="m6 9 6 6 6-6"/>',
        'file'       => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
        'external'   => '<path d="M7 17 17 7M8 7h9v9"/>',
        'arrowRight' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
        'next'       => '<path d="m9 18 6-6-6-6"/>',
        'prev'       => '<path d="m15 18-6-6 6-6"/>',
        'lines'      => '<path d="M4 6h16M4 12h10M4 18h14"/>',
        'thumbsUp'   => '<path d="M7 10v12"/><path d="M15 5.88 14 10h5.83a2 2 0 0 1 1.92 2.56l-2.33 8A2 2 0 0 1 17.5 22H4a2 2 0 0 1-2-2v-8a2 2 0 0 1 2-2h2.76a2 2 0 0 0 1.79-1.11L12 2a3.13 3.13 0 0 1 3 3.88Z"/>',
        'thumbsDown' => '<path d="M17 14V2"/><path d="M9 18.12 10 14H4.17a2 2 0 0 1-1.92-2.56l2.33-8A2 2 0 0 1 6.5 2H20a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.76a2 2 0 0 0-1.79 1.11L12 22a3.13 3.13 0 0 1-3-3.88Z"/>',
    );

    /**
     * Normalize block attributes.
     *
     * @param array $attributes Block attributes.
     * @return array
     */
    public static function attributes( $attributes ) {
        $attributes = wp_parse_args( is_array( $attributes ) ? $attributes : array(), self::DEFAULTS );

        foreach ( self::DEFAULTS as $key => $default ) {
            if ( is_bool( $default ) ) {
                $attributes[ $key ] = (bool) $attributes[ $key ];
            }
        }

        if ( ! in_array( $attributes['contentWidth'], array( 'narrow', 'default', 'wide' ), true ) ) {
            $attributes['contentWidth'] = 'default';
        }

        return $attributes;
    }

    /**
     * Inline SVG icon.
     *
     * @param string $name Icon name.
     * @param int    $size Size in pixels.
     * @return string
     */
    public static function icon( $name, $size = 16 ) {
        return '<svg class="docspress-icon" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . self::ICONS[ $name ] . '</svg>';
    }

    /**
     * Load the front-end assets.
     */
    public static function enqueue() {
        static $done = false;

        wp_enqueue_style( 'docspress-help-center' );

        if ( $done ) {
            return;
        }

        $done = true;

        wp_interactivity_config(
            'docspress/reader',
            array_merge(
                docspress()->script_vars(),
                array(
                    'router'            => self::uses_reader_router(),
                    'anchorLinks'       => (bool) docspress()->get_option( 'show_anchor_links', 'docspress_single', true ),
                    'anchorLabel'       => __( 'Anchor', '@@text_domain' ),
                    'navigationLoading' => __( 'Loading page, please wait.', '@@text_domain' ),
                )
            )
        );
        wp_enqueue_script_module( 'docspress/reader' );
        docspress()->enqueue_ajax_custom_js();

        if ( 'docsearch' === docspress()->get_option( 'sidebar_show_search', 'docspress_single', true ) ) {
            wp_enqueue_style( 'docsearch' );
        }
    }

    /**
     * Use the WordPress router with the default block theme reader navigation.
     *
     * @return bool
     */
    public static function uses_reader_router() {
        return wp_is_block_theme() && docspress()->get_option( 'ajax', 'docspress_single', true )
            && ! docspress()->get_option( 'ajax_custom_js', 'docspress_single', '' );
    }

    /**
     * Use directives on pages that don't replace blocks with the legacy AJAX loader.
     *
     * @return bool
     */
    public static function uses_reader_directives() {
        return ! docspress()->get_option( 'ajax', 'docspress_single', true ) || self::uses_reader_router();
    }

    /**
     * Get the reader directive for a rendered control.
     *
     * @param string $action Reader action.
     * @param string $directive Event directive.
     * @return string
     */
    private static function reader_action( $action, $directive = 'data-wp-on--click' ) {
        return self::uses_reader_directives()
            ? ' data-wp-interactive="docspress/reader" ' . sanitize_key( $directive ) . '="actions.' . esc_attr( $action ) . '"'
            : '';
    }

    /**
     * Give the block template and composed layout the same router region.
     *
     * @return array
     */
    public static function router_attributes() {
        return self::uses_reader_router() ? array(
            'data-wp-interactive'     => 'docspress/reader',
            'data-wp-router-region'   => 'docspress/reader',
            'data-wp-watch'           => 'callbacks.syncNavigation',
            'data-wp-bind--aria-busy' => 'state.navigating',
        ) : array();
    }

    /**
     * The whole help center for the current page, inside the block being rendered.
     *
     * @param array $attributes Block attributes.
     * @return string
     */
    public static function render( $attributes = array() ) {
        $context = DocsPress_Help_Center::get_context();

        if ( 'none' === $context['view'] ) {
            return '';
        }

        self::enqueue();

        $attributes    = self::attributes( $attributes );
        $documentation = $context['documentation'];
        $toc           = '';

        switch ( $context['view'] ) {
            case 'home':
                $main = self::home();
                break;
            case 'documentation':
                $main = self::documentation_home( $context, $attributes );
                break;
            case 'search':
                $main = self::search_results( $context );
                break;
            default:
                $main = self::article( $context, $attributes );

                if ( $attributes['toc'] ) {
                    $toc = self::table_of_contents( $context['post'], 'aside' );
                }
        }

        $side    = $documentation ? self::sidebar( $context ) : '';
        $columns = ( $side && $attributes['sidebar'] ? 'side-' : '' ) . 'main' . ( $toc ? '-toc' : '' );
        $bar     = $documentation ? self::bar( $documentation ) : '';

        $shape   = self::block_view( 'help-center' );
        $tag     = tag_escape( $shape['tag'] );
        $wrapper = array(
            'class'        => $shape['className'],
            'data-view'    => $context['view'],
            'data-sidebar' => $attributes['sidebar'] ? 'on' : 'off',
            'data-toc'     => $attributes['toc'] ? 'on' : 'off',
            'data-width'   => $attributes['contentWidth'],
        );

        if ( docspress()->get_option( 'ajax', 'docspress_single', true ) ) {
            $wrapper['data-docspress-ajax'] = '1';
        }

        return '<' . $tag . ' ' . get_block_wrapper_attributes( array_merge( $wrapper, self::router_attributes() ) ) . '>'
            . '<div class="' . esc_attr( $shape['bodyClassName'] ) . '" data-cols="' . esc_attr( $columns ) . '">'
            . $side
            . '<div class="' . esc_attr( $shape['mainClassName'] ) . '">' . $bar . $main . '</div>'
            . $toc
            . '</div></' . $tag . '>';
    }

    /**
     * Sidebar: documentation switcher, search and the documentation's navigation. On narrow screens it opens as a menu.
     *
     * @param array $context Context.
     * @return string
     */
    public static function sidebar( $context ) {
        $documentation = $context['documentation'];
        $switcher      = self::switcher( $documentation, 'side' );

        return '<div class="docspress-side" id="docspress-side" data-docspress-sidebar="' . esc_attr( $documentation->ID ) . '">'
            . '<div class="docspress-side-head' . ( $switcher ? '' : ' is-titleless' ) . '">'
            . $switcher
            . self::close_sidebar_button()
            . '</div>'
            . self::search_field( $documentation )
            . self::nav( $documentation->ID, $context )
            . '</div>';
    }

    /**
     * Documentation sidebar block: the sidebar, and the row that opens it as a menu on phones.
     *
     * @param array $context Context.
     * @return string
     */
    public static function sidebar_block( $context ) {
        return self::block_markup( 'documentation-sidebar', self::bar( $context['documentation'] ) . self::sidebar( $context ) );
    }

    /**
     * Sidebar whose content can be arranged in the block editor.
     *
     * @param WP_Post|null $documentation Current documentation, or null on the docs home.
     * @param string       $content       Rendered inner blocks.
     * @return string
     */
    public static function composed_sidebar( $documentation, $content ) {
        $id           = wp_unique_id( 'docspress-side-' );
        $has_switcher = ( new WP_HTML_Tag_Processor( $content ) )->next_tag( array( 'class_name' => 'wp-block-docspress-documentation-switcher' ) );
        $has_search   = ( new WP_HTML_Tag_Processor( $content ) )->next_tag( array( 'class_name' => 'wp-block-docspress-search' ) );

        return self::block_markup(
            'sidebar',
            self::bar( $documentation, $id, $has_switcher, $has_search )
            . '<div class="docspress-side" id="' . esc_attr( $id ) . '" data-docspress-sidebar="' . esc_attr( $documentation ? $documentation->ID : 0 ) . '">'
            . '<div class="docspress-side-head is-titleless">' . self::close_sidebar_button() . '</div>'
            . $content
            . '</div>'
        );
    }

    /**
     * Close button shared by the composed and saved sidebars.
     *
     * @return string
     */
    private static function close_sidebar_button() {
        return '<button type="button" class="docspress-iconbtn docspress-side-close" aria-label="' . esc_attr__( 'Close navigation', '@@text_domain' ) . '"' . self::reader_action( 'closeMenu' ) . '>' . self::icon( 'close', 20 ) . '</button>';
    }

    /**
     * Row with the menu button, the documentation and search, shown on narrow screens and when the sidebar is off.
     *
     * @param WP_Post|null $documentation Documentation, or null on the docs home.
     * @param string       $id            Target panel ID.
     * @param bool         $has_switcher  Whether the sidebar contains a switcher.
     * @param bool         $has_search    Whether the sidebar contains search.
     * @return string
     */
    private static function bar( $documentation, $id = 'docspress-side', $has_switcher = true, $has_search = true ) {
        $search           = $has_search ? docspress()->get_option( 'sidebar_show_search', 'docspress_single', true ) : false;
        $switcher         = $has_switcher && $documentation ? self::switcher( $documentation, 'bar' ) : '';
        $controls         = ' aria-controls="' . esc_attr( $id ) . '"';
        $documentation_id = $documentation->ID ?? DocsPress_Single_Documentation::public_id();

        return '<div class="docspress-bar">'
            . '<button type="button" class="docspress-menubtn"' . $controls . ' aria-expanded="false"' . self::reader_action( 'toggleMenu' ) . '>' . self::icon( 'menu', 18 ) . esc_html__( 'Menu', '@@text_domain' ) . '</button>'
            . ( $switcher ? '<span class="docspress-bar-sep" aria-hidden="true"></span>' . $switcher : '' )
            . ( $search ? '<button type="button" class="docspress-iconbtn docspress-bar-search"' . $controls . ' aria-label="' . esc_attr__( 'Search the docs', '@@text_domain' ) . '"' . ( 'docsearch' === $search ? '' : ' data-docspress-search="' . esc_attr( $documentation_id ) . '" data-query="' . esc_attr( DocsPress_Help_Center::is_docs_search() ? get_search_query( false ) : '' ) . '"' ) . self::reader_action( 'toggleMenu' ) . '>' . self::icon( 'search', 18 ) . '</button>' : '' )
            . '</div>';
    }

    /**
     * Documentation name, and a menu of the other docs when there are several.
     *
     * @param WP_Post $documentation Current documentation.
     * @param string  $where   Where it shows, for unique ids.
     * @return string
     */
    public static function switcher( $documentation, $where = 'side' ) {
        if ( DocsPress_Single_Documentation::id() === (int) $documentation->ID ) {
            return '';
        }

        $shape = self::block_view( 'documentation-switcher' );
        $docs  = DocsPress_Help_Center::get_documentation_ids();
        $title = get_the_title( $documentation );

        if ( count( $docs ) < 2 ) {
            $tag = tag_escape( $shape['singleTag'] );
            return '<' . $tag . ' class="' . esc_attr( $shape['className'] ) . '"><a class="' . esc_attr( $shape['currentClassName'] ) . '" href="' . esc_url( get_permalink( $documentation ) ) . '">' . esc_html( $title ) . '</a></' . $tag . '>';
        }

        $list = '';
        foreach ( $docs as $id ) {
            $current = (int) $documentation->ID === $id;
            $excerpt = has_excerpt( $id ) ? get_the_excerpt( $id ) : '';
            $list   .= '<a href="' . esc_url( get_permalink( $id ) ) . '"' . ( $current ? ' aria-current="true"' : '' ) . '>'
                . '<b>' . esc_html( get_the_title( $id ) ) . '</b>'
                . ( $current ? self::icon( 'check' ) : '' )
                . ( '' !== $excerpt ? '<small>' . esc_html( $excerpt ) . '</small>' : '' )
                . '</a>';
        }

        $tag = tag_escape( $shape['tag'] );
        return '<' . $tag . ' class="' . esc_attr( $shape['className'] ) . '" data-where="' . esc_attr( $where ) . '"' . self::reader_action( 'dismissSwitcher', 'data-wp-on-document--keydown' ) . '>'
            . '<summary aria-label="' . esc_attr(
                /* translators: %s: documentation name. */
                sprintf( __( '%s, switch documentation', '@@text_domain' ), $title )
            ) . '">' . esc_html( $title ) . self::icon( 'updown', 14 ) . '</summary>'
            . '<div class="' . esc_attr( $shape['menuClassName'] ) . '">' . $list . '<hr><a class="is-all" href="' . esc_url( self::docs_home_url() ) . '">' . esc_html__( 'All documentation', '@@text_domain' ) . '</a></div>'
            . '</' . $tag . '>';
    }

    /**
     * Docs home address.
     *
     * @return string
     */
    public static function docs_home_url() {
        $page_id = (int) docspress()->get_option( 'docs_page_id', 'docspress_settings', 0 );
        $link    = get_post_type_archive_link( 'docs' );

        return $link ? $link : ( $page_id ? get_permalink( $page_id ) : home_url( '/' ) );
    }

    /**
     * Search field: a button that opens the search dialog, with the 2.x form for browsers without
     * JavaScript, or the DocSearch container.
     *
     * @param WP_Post|null $documentation Documentation to search in, or null for all docs.
     * @param string       $size    small or large.
     * @return string
     */
    public static function search_field( $documentation, $size = 'small' ) {
        $mode = docspress()->get_option( 'sidebar_show_search', 'docspress_single', true );

        if ( ! $mode ) {
            return '';
        }

        if ( 'docsearch' === $mode ) {
            $app   = docspress()->get_option( 'docsearch_app_id', 'docspress_single' );
            $key   = docspress()->get_option( 'docsearch_api_key', 'docspress_single' );
            $index = docspress()->get_option( 'docsearch_index_name', 'docspress_single' );

            return '<div class="docspress-docsearch" data-docsearch-app-id="' . esc_attr( $app ) . '" data-docsearch-api-key="' . esc_attr( $key ) . '" data-docsearch-index-name="' . esc_attr( $index ) . '"></div>';
        }

        $single = DocsPress_Single_Documentation::public_id();
        if ( ! $documentation && $single ) {
            $documentation = get_post( $single );
        }

        $all         = ! $documentation;
        $placeholder = $all ? __( 'Search all docs', '@@text_domain' ) : __( 'Search', '@@text_domain' );
        $query       = DocsPress_Help_Center::is_docs_search() ? get_search_query( false ) : '';
        $icon        = self::icon( 'search', 'large' === $size ? 18 : 16 );

        $view = self::block_view( 'search' );
        $tag  = tag_escape( $view['tag'] );

        return '<' . $tag . ' class="' . esc_attr( $view['className'] . ( 'large' === $size ? ' ' . $view['largeClassName'] : '' ) ) . '">'
            . '<button type="button" class="' . esc_attr( $view['buttonClassName'] ) . '" data-docspress-search="' . esc_attr( $documentation ? $documentation->ID : 0 ) . '" data-query="' . esc_attr( $query ) . '" aria-haspopup="dialog" aria-keyshortcuts="Meta+K Control+K"' . self::reader_action( 'openSearch' ) . '>'
            . $icon . '<span>' . esc_html( '' !== $query ? $query : $placeholder ) . '</span>'
            . '<kbd class="docspress-kbd" aria-hidden="true"><span class="docspress-kbd-ctrl">Ctrl</span><span class="docspress-kbd-cmd">⌘</span>K</kbd>'
            . '</button>'
            . '<form role="search" method="get" class="docspress-search-form" action="' . esc_url( home_url( '/' ) ) . '">'
            . '<label>' . $icon
            . '<span class="screen-reader-text">' . esc_html__( 'Search the docs', '@@text_domain' ) . '</span>'
            . '<input type="search" class="docspress-search-field" name="s" value="' . esc_attr( $query ) . '" placeholder="' . esc_attr( $placeholder ) . '" autocomplete="off">'
            . '</label>'
            . '<input type="hidden" name="post_type" value="docs">'
            . ( $all ? '' : '<input type="hidden" name="child_of" value="' . esc_attr( apply_filters( 'docspress_current_doc_id', $documentation->ID ) ) . '">' )
            . '</form>'
            . '</' . $tag . '>';
    }

    /**
     * Documentation navigation: collection headings and their articles, two levels.
     *
     * @param int   $documentation_id Documentation ID.
     * @param array $context          Context, to mark the open article.
     * @param bool  $link_collections  Whether to link collection headings with content.
     * @return string
     */
    public static function nav( $documentation_id, $context, $link_collections = true ) {
        $groups = DocsPress_Help_Center::get_nav( $documentation_id );

        if ( ! $groups ) {
            return '';
        }

        $current = $context['post'] ? (int) $context['post']->ID : 0;
        $html    = '';

        foreach ( $groups as $group ) {
            $html .= '<div class="docspress-nav-group">'
                . self::group_heading( $group, $link_collections, true )
                . ( $group['items'] ? '<ul>' . self::item_links( $group['items'], $current ) . '</ul>' : '' )
                . '</div>';
        }

        $label = $documentation_id && DocsPress_Single_Documentation::id() === $documentation_id
            ? __( 'Documentation', '@@text_domain' )
            /* translators: %s: documentation name. */
            : sprintf( __( '%s docs', '@@text_domain' ), get_the_title( $documentation_id ) );

        return self::block_markup( 'article-navigation', $html, array( 'aria-label' => $label ) );
    }

    /**
     * Collection heading; a collection with its own text links to it, as the 2.x sidebar did.
     *
     * @param array $group            Navigation group.
     * @param bool  $link_collections Whether to link a heading with content.
     * @param bool  $is_nav_label     Whether the heading labels the navigation.
     * @return string
     */
    private static function group_heading( $group, $link_collections = true, $is_nav_label = false ) {
        if ( '' === $group['title'] ) {
            return '';
        }

        $title = esc_html( $group['title'] );

        return ( $is_nav_label ? '<h2 data-docspress-nav-label>' : '<h2>' ) . ( $link_collections && $group['url'] ? '<a href="' . esc_url( $group['url'] ) . '">' . $title . '</a>' : $title ) . '</h2>';
    }

    /**
     * List items for navigation entries.
     *
     * @param array[] $items   Entries.
     * @param int     $current ID of the open article.
     * @return string
     */
    private static function item_links( $items, $current = 0 ) {
        $html = '';

        foreach ( $items as $item ) {
            $is_current = $current && 'link' !== $item['kind'] && $item['id'] === $current;
            $external   = $item['external']
                ? '<span class="docspress-ext">' . self::icon( 'external', 12 ) . '</span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', '@@text_domain' ) . '</span>'
                : '';

            $html .= '<li><a href="' . esc_url( $item['url'] ) . '"'
                . ( $item['external'] ? ' target="_blank" rel="noopener"' : '' )
                . ( $is_current ? ' aria-current="page"' : '' )
                . '>' . esc_html( $item['title'] ) . $external . '</a></li>';
        }

        return $html;
    }

    /**
     * Breadcrumbs for the context.
     *
     * @param array $context Context.
     * @return string
     */
    public static function breadcrumbs( $context ) {
        $crumbs = array();
        $home   = array( docspress()->get_docs_page_title(), self::docs_home_url() );
        $single = $context['documentation'] && DocsPress_Single_Documentation::id() === (int) $context['documentation']->ID;

        switch ( $context['view'] ) {
            case 'documentation':
                $crumbs = array( $home, array( get_the_title( $context['documentation'] ), '' ) );
                break;
            case 'search':
                $crumbs = array( $home );
                if ( $context['documentation'] && ! $single ) {
                    $crumbs[] = array( get_the_title( $context['documentation'] ), get_permalink( $context['documentation'] ) );
                }
                $crumbs[] = array( __( 'Search', '@@text_domain' ), '' );
                break;
            case 'article':
                if ( ! $context['documentation'] ) {
                    $crumbs = array( $home );
                    break;
                }

                if ( ! $single ) {
                    $crumbs[] = array( get_the_title( $context['documentation'] ), get_permalink( $context['documentation'] ) );
                }

                if ( $context['collection'] && $context['collection']->ID !== $context['post']->ID ) {
                    $crumbs[] = array( get_the_title( $context['collection'] ), get_permalink( $context['collection'] ) );

                    if ( ! $context['placed'] ) {
                        $between = array_reverse( get_post_ancestors( $context['post'] ) );
                        foreach ( array_slice( $between, $single ? 1 : 2 ) as $id ) {
                            if ( ! DocsPress_Help_Center::is_readable( get_post( $id ) ) ) {
                                break;
                            }

                            $crumbs[] = array( get_the_title( $id ), get_permalink( $id ) );
                        }
                    }
                }
                break;
        }

        $crumbs = array_map(
            static function ( $crumb ) {
                return array(
                    'label' => $crumb[0],
                    'url'   => $crumb[1],
                );
            },
            $crumbs
        );

        // The 2.x filter keeps working for code that adds or changes crumbs.
        $crumbs = (array) apply_filters( 'docspress_breadcrumbs_array', $crumbs );

        if ( ! $crumbs ) {
            return '';
        }

        $items = array();
        foreach ( array_values( $crumbs ) as $i => $crumb ) {
            $label   = '<span itemprop="name">' . esc_html( $crumb['label'] ?? '' ) . '</span>';
            $items[] = '<li itemprop="itemListElement" itemscope itemtype="https://schema.org/ListItem">'
                . ( ! empty( $crumb['url'] ) ? '<a itemprop="item" href="' . esc_url( $crumb['url'] ) . '">' . $label . '</a>' : $label )
                . '<meta itemprop="position" content="' . ( $i + 1 ) . '"></li>';
        }

        return self::block_markup(
            'breadcrumbs',
            '<ol itemscope itemtype="https://schema.org/BreadcrumbList">'
            . implode( '<li class="docspress-breadcrumbs-sep" aria-hidden="true">' . self::icon( 'next', 12 ) . '</li>', $items )
            . '</ol>',
            array( 'aria-label' => __( 'Breadcrumbs', '@@text_domain' ) )
        );
    }

    /**
     * Table of contents of an article.
     *
     * @param WP_Post $post Article.
     * @param string  $form aside, or details for the collapsible version above the text.
     * @return string
     */
    public static function table_of_contents( $post, $form = 'aside' ) {
        $headings = DocsPress_Help_Center::get_headings( $post );

        if ( count( $headings ) < 2 ) {
            return '';
        }

        wp_enqueue_script_module( generate_block_asset_handle( 'docspress/table-of-contents', 'viewScriptModule' ) );

        $views = wp_json_file_decode( __DIR__ . '/../gutenberg/blocks/table-of-contents/view.json', array( 'associative' => true ) );
        $view  = $views[ 'details' === $form ? 'collapsible' : 'aside' ];
        $close = 'details' === $form && self::uses_reader_directives() ? ' data-wp-on--click="actions.close"' : '';
        $list  = '';
        foreach ( $headings as $heading ) {
            $list .= '<li><a href="#' . esc_attr( $heading['id'] ) . '" class="' . esc_attr( $views['headingClassPrefix'] . (int) $heading['level'] ) . '"' . $close . '>' . esc_html( $heading['text'] ) . '</a></li>';
        }

        $title   = __( 'On this page', '@@text_domain' );
        $icon    = self::icon( $view['icon'], $view['iconSize'] );
        $heading = 'details' === $form ? esc_html( $title ) . $icon : $icon . esc_html( $title );
        $label   = 'details' === $form ? '' : ' aria-label="' . esc_attr( $title ) . '"';
        if ( $close ) {
            $label .= ' data-wp-interactive="docspress/toc"';
        }

        return sprintf(
            '<%1$s class="%2$s"%3$s><%4$s>%5$s</%4$s><%6$s>%7$s</%6$s></%1$s>',
            tag_escape( $view['tag'] ),
            esc_attr( $view['className'] ),
            $label,
            tag_escape( $view['headingTag'] ),
            $heading,
            tag_escape( $views['listTag'] ),
            $list
        );
    }

    /**
     * Read the shared presentation of a reader control.
     *
     * @param string $name Block folder.
     * @return array
     */
    private static function block_view( $name ) {
        static $views     = array();
        $views[ $name ] ??= wp_json_file_decode( __DIR__ . '/../gutenberg/blocks/' . $name . '/view.json', array( 'associative' => true ) );

        return $views[ $name ];
    }

    /**
     * Render a wrapper from the block presentation shared with the editor.
     *
     * @param string   $name          Block folder.
     * @param string   $html          Escaped child markup.
     * @param string[] $attributes    Additional wrapper attributes.
     * @return string
     */
    private static function block_markup( $name, $html, $attributes = array() ) {
        $view   = self::block_view( $name );
        $tag    = tag_escape( $view['tag'] );
        $output = '<' . $tag . ' class="' . esc_attr( $view['className'] ) . '"';
        foreach ( $attributes as $attribute => $value ) {
            $output .= ' ' . sanitize_key( $attribute ) . '="' . esc_attr( $value ) . '"';
        }

        return $output . '>' . $html . '</' . $tag . '>';
    }

    /**
     * Copy page button with its menu.
     *
     * @param WP_Post $post Article.
     * @return string
     */
    public static function copy_page( $post ) {
        if ( ! DocsPress_Markdown::is_available( $post ) ) {
            return '';
        }

        wp_enqueue_script_module( generate_block_asset_handle( 'docspress/copy-page', 'viewScriptModule' ) );

        $view        = self::block_view( 'copy-page' );
        $tag         = tag_escape( $view['tag'] );
        $menu_tag    = tag_escape( $view['menuTag'] );
        $interactive = self::uses_reader_directives() ? ' data-wp-interactive="docspress/copy"' : '';
        $click       = $interactive ? ' data-wp-on--click="actions.copy"' : '';

        return '<' . $tag . ' class="' . esc_attr( $view['className'] ) . '"' . $interactive . ' data-markdown-url="' . esc_url( DocsPress_Markdown::url( $post ) )
            . '" data-markdown-label="' . esc_attr__( 'Page as Markdown', '@@text_domain' )
            . '" data-markdown-loading="' . esc_attr__( 'Loading Markdown…', '@@text_domain' )
            . '" data-markdown-error="' . esc_attr__( 'Could not load the Markdown version. Try again.', '@@text_domain' )
            . '" data-markdown-close="' . esc_attr__( 'Close', '@@text_domain' )
            . '" data-copied="' . esc_attr__( 'Copied', '@@text_domain' ) . '">'
            . '<button type="button" class="' . esc_attr( $view['buttonClassName'] ) . '" data-docspress-copy="markdown"' . $click . '>' . self::icon( 'copy', 14 ) . '<span>' . esc_html__( 'Copy page', '@@text_domain' ) . '</span></button>'
            . '<' . $menu_tag . ' class="' . esc_attr( $view['menuClassName'] ) . '"><summary class="' . esc_attr( $view['buttonClassName'] ) . '" aria-label="' . esc_attr__( 'More ways to use this page', '@@text_domain' ) . '">' . self::icon( 'down', 14 ) . '</summary>'
            . '<div class="docspress-pop">'
            . '<button type="button" data-docspress-copy="markdown"' . $click . '>' . self::icon( 'copy' ) . esc_html__( 'Copy as Markdown', '@@text_domain' ) . '</button>'
            . '<button type="button" data-docspress-copy="view"' . $click . '>' . self::icon( 'file' ) . esc_html__( 'View as Markdown', '@@text_domain' ) . '</button>'
            . '</div></' . $menu_tag . '>'
            . '</' . $tag . '>';
    }

    /**
     * "Was this page helpful?" with the 2.x vote and, when the setting is on, a note to the team.
     *
     * @param WP_Post $post Article.
     * @return string
     */
    public static function feedback( $post ) {
        if ( ! docspress()->get_option( 'show_feedback_buttons', 'docspress_single', true ) ) {
            return '';
        }

        $view   = self::block_view( 'feedback' );
        $tag    = tag_escape( $view['tag'] );
        $titles = array(
            'positive' => '',
            'negative' => '',
        );

        if ( docspress()->get_option( 'show_feedback_buttons_likes', 'docspress_single', true ) ) {
            $positive = (int) get_post_meta( $post->ID, 'positive', true );
            $negative = (int) get_post_meta( $post->ID, 'negative', true );

            $titles['positive'] = $positive
                /* translators: %s: number of votes. */
                ? sprintf( _n( '%s person found this useful', '%s people found this useful', $positive, '@@text_domain' ), number_format_i18n( $positive ) )
                : __( 'No votes yet', '@@text_domain' );
            $titles['negative'] = $negative
                /* translators: %s: number of votes. */
                ? sprintf( _n( '%s person found this not useful', '%s people found this not useful', $negative, '@@text_domain' ), number_format_i18n( $negative ) )
                : __( 'No votes yet', '@@text_domain' );
        }

        $interactive = self::uses_reader_directives() ? ' data-wp-interactive="docspress/feedback"' : '';
        $vote        = $interactive ? ' data-wp-on--click="actions.vote"' : '';
        $send        = $interactive ? ' data-wp-on--submit="actions.send"' : '';
        $cancel      = $interactive ? ' data-wp-on--click="actions.cancel"' : '';
        $email       = docspress()->get_option( 'show_feedback_suggestion_email', 'docspress_single', '' );
        $form        = '';

        if ( docspress()->get_option( 'show_feedback_suggestion', 'docspress_single', false ) && ( $email || get_option( 'admin_email' ) ) ) {
            $form = '<form class="docspress-feedback-form" hidden' . $send . '>'
                . '<label class="docspress-field"><span data-positive="' . esc_attr__( 'Anything we could add? (optional)', '@@text_domain' ) . '" data-negative="' . esc_attr__( 'What was missing or wrong?', '@@text_domain' ) . '">' . esc_html__( 'What was missing or wrong?', '@@text_domain' ) . '</span><textarea class="docspress-input" name="suggestion" rows="4" required maxlength="5000"></textarea></label>'
                . '<div class="docspress-fields">'
                . '<label class="docspress-field"><span>' . esc_html__( 'Name', '@@text_domain' ) . ' <span class="docspress-quiet">' . esc_html__( '(optional)', '@@text_domain' ) . '</span></span><input class="docspress-input" name="name" autocomplete="name" maxlength="100"></label>'
                . '<label class="docspress-field"><span>' . esc_html__( 'Email', '@@text_domain' ) . ' <span class="docspress-quiet">' . esc_html__( '(optional)', '@@text_domain' ) . '</span></span><input class="docspress-input" name="email" type="email" autocomplete="email" maxlength="100"></label>'
                . '</div>'
                . '<p class="docspress-help">' . esc_html__( 'Leave an email if you want a reply. We keep only what you type here.', '@@text_domain' ) . '</p>'
                . '<div aria-hidden="true" class="docspress-hp"><input name="docspress_website" type="text" value="" tabindex="-1" autocomplete="off"></div>'
                . '<div class="docspress-actions"><button type="submit" class="docspress-btn">' . esc_html__( 'Send', '@@text_domain' ) . '</button><button type="button" class="docspress-btn is-ghost" data-docspress-feedback-cancel' . $cancel . '>' . esc_html__( 'Cancel', '@@text_domain' ) . '</button></div>'
                . '</form>';
        }

        wp_enqueue_script_module( generate_block_asset_handle( 'docspress/feedback', 'viewScriptModule' ) );

        $label_id = 'docspress-feedback-' . (int) $post->ID;

        return '<' . $tag . ' class="' . esc_attr( $view['className'] ) . '"' . $interactive . ' data-id="' . esc_attr( $post->ID )
            . '" data-endpoint="' . esc_url( admin_url( 'admin-ajax.php' ) )
            . '" data-nonce="' . esc_attr( wp_create_nonce( 'docspress-ajax' ) )
            . '" data-error-message="' . esc_attr__( 'Something went wrong, please reload the page.', '@@text_domain' ) . '">'
            . '<div class="' . esc_attr( $view['rowClassName'] ) . '">'
            . '<h2 class="docspress-meta" id="' . esc_attr( $label_id ) . '">' . esc_html__( 'Was this page helpful?', '@@text_domain' ) . '</h2>'
            . '<div class="docspress-actions" role="group" aria-labelledby="' . esc_attr( $label_id ) . '">'
            . '<button type="button" class="' . esc_attr( $view['buttonClassName'] ) . '" data-type="positive" aria-pressed="false"' . $vote . ( $titles['positive'] ? ' title="' . esc_attr( $titles['positive'] ) . '"' : '' ) . '>' . self::icon( 'thumbsUp' ) . '<span>' . esc_html__( 'Yes', '@@text_domain' ) . '</span></button>'
            . '<button type="button" class="' . esc_attr( $view['buttonClassName'] ) . '" data-type="negative" aria-pressed="false"' . $vote . ( $titles['negative'] ? ' title="' . esc_attr( $titles['negative'] ) . '"' : '' ) . '>' . self::icon( 'thumbsDown' ) . '<span>' . esc_html__( 'No', '@@text_domain' ) . '</span></button>'
            . '</div></div>'
            . '<p class="docspress-feedback-status docspress-meta" role="status"></p>'
            . $form
            . '</' . $tag . '>';
    }

    /**
     * Previous and next articles in the documentation's reading order.
     *
     * @param array $context Context.
     * @return string
     */
    public static function prev_next( $context ) {
        list( $prev, $next ) = DocsPress_Help_Center::get_adjacent( $context );

        if ( ! $prev && ! $next ) {
            return '';
        }

        $link = static function ( $item, $class_name, $label ) {
            return '<a class="' . $class_name . '" href="' . esc_url( $item['url'] ) . '"><span class="docspress-meta">' . $label . '</span><b>' . esc_html( $item['title'] ) . '</b></a>';
        };

        return self::block_markup(
            'prev-next',
            ( $prev ? $link( $prev, 'is-prev', self::icon( 'prev', 14 ) . esc_html__( 'Previous', '@@text_domain' ) ) : '' )
            . ( $next ? $link( $next, 'is-next', esc_html__( 'Next', '@@text_domain' ) . self::icon( 'next', 14 ) ) : '' ),
            array( 'aria-label' => __( 'Previous and next', '@@text_domain' ) )
        );
    }

    /**
     * The documentation's collections as cards: title, summary, article count and the articles.
     *
     * @param WP_Post $documentation Documentation.
     * @return string
     */
    public static function collections_index( $documentation ) {
        $groups = DocsPress_Help_Center::get_nav( $documentation->ID );

        if ( ! $groups ) {
            return '<p class="docspress-empty">' . esc_html__( 'No articles yet.', '@@text_domain' ) . '</p>';
        }

        $html = '';
        foreach ( $groups as $group ) {
            $count   = count( wp_list_filter( $group['items'], array( 'kind' => 'link' ), 'NOT' ) );
            $about   = $group['collection'] && has_excerpt( $group['collection'] ) ? '<p>' . esc_html( get_the_excerpt( $group['collection'] ) ) . '</p>' : '';
            $heading = '';
            $icon    = '';

            if ( $group['collection'] ) {
                $title   = '' === $group['title'] ? __( 'Untitled collection', '@@text_domain' ) : $group['title'];
                $heading = '<h2><a class="docspress-collection-link" href="' . esc_url( get_permalink( $group['collection'] ) ) . '">'
                    . esc_html( $title ) . '</a></h2>';
                $icon    = DocsPress_Collection_Icons::render( $group['collection'] );
            }

            $summary = $heading . $about . ( $count ? '<span class="docspress-meta">' . esc_html( self::articles_count( $count ) ) . '</span>' : '' );
            $html   .= '<section>'
                . ( $icon ? $icon . '<div>' . $summary . '</div>' : $summary )
                . ( $group['items'] ? '<ul>' . self::item_links( $group['items'] ) . '</ul>' : '' )
                . '</section>';
        }

        return self::block_markup( 'collections-index', $html );
    }

    /**
     * Whether a doc shows comments: the setting allows them and the doc takes or has some.
     *
     * @param WP_Post $post Doc.
     * @return bool
     */
    public static function shows_comments( $post ) {
        return docspress()->get_option( 'show_comments', 'docspress_single', DocsPress_Settings_Upgrade::has_legacy_settings() ) && ( comments_open( $post ) || get_comments_number( $post ) );
    }

    /**
     * The classic theme's own comments template, as 2.x showed it.
     *
     * @return string
     */
    public static function classic_comments() {
        ob_start();
        // The theme's comments.php may be the deprecated compat one; this call is the 2.x behavior.
        add_filter( 'deprecated_file_trigger_error', '__return_false' );
        comments_template();
        remove_filter( 'deprecated_file_trigger_error', '__return_false' );

        return ob_get_clean();
    }

    /**
     * Comments under the article, when the setting allows them.
     *
     * @param WP_Post $post Article.
     * @return string
     */
    private static function comments( $post ) {
        if ( ! self::shows_comments( $post ) ) {
            return '';
        }

        if ( wp_is_block_theme() ) {
            return '<div class="docspress-comments">' . do_blocks( self::COMMENTS_BLOCK ) . '</div>';
        }

        return '<div class="docspress-comments">' . self::classic_comments() . '</div>';
    }

    /**
     * Article, or a collection page.
     *
     * @param array $context    Context.
     * @param array $attributes Layout attributes.
     * @return string
     */
    public static function article( $context, $attributes ) {
        $post    = $context['post'];
        $content = DocsPress_Help_Center::get_content( $post );
        $lead    = has_excerpt( $post ) ? '<p class="docspress-lead">' . esc_html( get_the_excerpt( $post ) ) . '</p>' : '';

        $updated = self::updated( $post );

        $end = ( $attributes['showFeedback'] ? self::feedback( $post ) : '' )
            . ( $attributes['showPrevNext'] ? self::prev_next( $context ) : '' );

        return '<article class="docspress-article" id="post-' . (int) $post->ID . '">'
            . ( $attributes['showBreadcrumbs'] ? self::breadcrumbs( $context ) : '' )
            . '<h1 class="docspress-title">' . esc_html( get_the_title( $post ) ) . '</h1>'
            . $lead
            . '<div class="docspress-info">' . $updated . ( $attributes['showCopyPage'] ? self::copy_page( $post ) : '' ) . '</div>'
            . ( $attributes['toc'] ? self::table_of_contents( $post, 'details' ) : '' )
            . '<div class="docspress-content entry-content">' . $content . self::page_links( $post ) . self::children( $context ) . '</div>'
            . ( $end ? '<div class="docspress-end">' . $end . '</div>' : '' )
            . self::comments( $post )
            . '</article>';
    }

    /**
     * Page links of a paginated article.
     *
     * @param WP_Post $post Article.
     * @return string
     */
    public static function page_links( $post ) {
        $previous        = $GLOBALS['post'] ?? null;
        $GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        setup_postdata( $post );

        $links = wp_link_pages(
            array(
                'before' => '<div class="page-links">' . esc_html__( 'Pages:', '@@text_domain' ),
                'after'  => '</div>',
                'echo'   => false,
            )
        );

        $GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        if ( $previous instanceof WP_Post ) {
            setup_postdata( $previous );
        }

        return $links;
    }

    /**
     * What sits inside the open doc: a collection's items, or a 2.x article's child articles.
     *
     * @param array $context Context.
     * @param bool  $public_only Whether to limit article links to public Markdown.
     * @return string
     */
    public static function children( $context, $public_only = false ) {
        $post = $context['post'];

        if ( $context['documentation'] && $context['collection'] && $context['collection']->ID === $post->ID ) {
            $group = DocsPress_Help_Center::get_group( $context['documentation']->ID, $post->ID );
            $items = $group ? $group['items'] : array();
        } else {
            $items = array();
            foreach ( DocsPress_Help_Center::get_children( $post->ID ) as $child ) {
                $id = (int) $child->ID;
                if ( 'docs' === $child->post_type ) {
                    $items[] = array(
                        'kind'     => 'article',
                        'id'       => $id,
                        'title'    => DocsPress_Help_Center::nav_title( $id ),
                        'url'      => get_permalink( $id ),
                        'external' => false,
                    );
                }
            }
        }

        if ( $public_only ) {
            $items = array_filter(
                $items,
                static fn ( $item ) => 'link' === $item['kind'] || DocsPress_Markdown::is_public( get_post( $item['id'] ) )
            );
        }

        return $items ? self::block_markup( 'child-articles', self::item_links( $items ) ) : '';
    }

    /**
     * Documentation home: its collections as an index.
     *
     * @param array $context    Context.
     * @param array $attributes Layout attributes.
     * @return string
     */
    public static function documentation_home( $context, $attributes ) {
        $documentation = $context['documentation'];
        $lead          = has_excerpt( $documentation ) ? '<p class="docspress-lead">' . esc_html( get_the_excerpt( $documentation ) ) . '</p>' : '';
        $content       = DocsPress_Help_Center::get_content( $documentation );

        return '<div class="docspress-documentation-home">'
            . ( $attributes['showBreadcrumbs'] ? self::breadcrumbs( $context ) : '' )
            . '<h1 class="docspress-title">' . esc_html( get_the_title( $documentation ) ) . '</h1>'
            . $lead
            . ( '' !== trim( $content ) ? '<div class="docspress-content entry-content">' . $content . self::page_links( $documentation ) . '</div>' : '' )
            . self::collections_index( $documentation )
            . self::comments( $documentation )
            . '</div>';
    }

    /**
     * Docs home: title, description, search and the docs.
     *
     * @return string
     */
    public static function home() {
        return '<div class="docspress-home">' . self::docs_title() . self::search_field( null, 'large' ) . self::documentation_index() . '</div>';
    }

    /**
     * Docs home title, with the docs page text under it.
     *
     * @return string
     */
    public static function docs_title() {
        $description = docspress()->get_docs_page_content();

        return self::block_markup( 'docs-title', esc_html( wp_strip_all_tags( docspress()->get_docs_page_title() ) ) )
            . ( $description ? '<div class="docspress-home-description">' . $description . '</div>' : '' );
    }

    /**
     * The docs grouped by category, or the collections and articles if there is only one set of docs.
     *
     * @return string
     */
    public static function documentation_index() {
        $single = DocsPress_Single_Documentation::public_id();
        if ( $single ) {
            $content = DocsPress_Help_Center::get_content( get_post( $single ), true );

            return ( '' !== trim( $content ) ? '<div class="docspress-content entry-content">' . $content . '</div>' : '' )
                . self::collections_index( get_post( $single ) );
        }

        $docs = DocsPress_Help_Center::get_documentation_ids();

        if ( 1 === count( $docs ) ) {
            return self::collections_index( get_post( $docs[0] ) );
        }

        DocsPress_Help_Center::prime_navigation( $docs );

        // Docs without a group come first, then each group in term order, as on the 2.x docs home.
        $groups = array(
            '' => array(
                'term' => null,
                'docs' => array(),
            ),
        );
        $terms  = get_terms(
            array(
                'taxonomy'   => 'docs_category',
                'hide_empty' => false,
            )
        );

        foreach ( is_array( $terms ) ? $terms : array() as $term ) {
            $groups[ $term->slug ] = array(
                'term' => $term,
                'docs' => array(),
            );
        }

        foreach ( $docs as $id ) {
            $terms = get_the_terms( $id, 'docs_category' );
            $term  = $terms && ! is_wp_error( $terms ) ? $terms[0] : null;
            $key   = $term ? $term->slug : '';

            if ( ! isset( $groups[ $key ] ) ) {
                $groups[ $key ] = array(
                    'term' => $term,
                    'docs' => array(),
                );
            }

            $groups[ $key ]['docs'][] = $id;
        }

        $list = '';
        foreach ( $groups as $group ) {
            if ( ! $group['docs'] ) {
                continue;
            }

            $items = '';
            foreach ( $group['docs'] as $id ) {
                $meta = self::articles_count( DocsPress_Help_Center::count_articles( $id ) );

                $items .= '<li class="docspress-docs-item docspress-docs-item-' . esc_attr( sanitize_html_class( get_post_field( 'post_name', $id ), (string) $id ) ) . '">'
                    . '<a href="' . esc_url( get_permalink( $id ) ) . '">'
                    . '<b>' . esc_html( get_the_title( $id ) ) . '</b>'
                    . ( has_excerpt( $id ) ? '<p>' . esc_html( get_the_excerpt( $id ) ) . '</p>' : '' )
                    . '<span class="docspress-meta">' . esc_html( $meta ) . '</span>'
                    . self::icon( 'arrowRight', 20 )
                    . '</a></li>';
            }

            $term  = $group['term'];
            $list .= ( $term ? '<h2 class="docspress-docs-group docspress-docs-group-' . esc_attr( sanitize_html_class( $term->slug, (string) $term->term_id ) ) . '">' . esc_html( $term->name ) . '</h2>' : '' )
                . self::block_markup( 'documentation-index', $items );
        }

        return $list ? $list : '<p class="docspress-empty">' . esc_html__( 'No documentation yet.', '@@text_domain' ) . '</p>';
    }

    /**
     * "5 articles".
     *
     * @param int $count Number of articles.
     * @return string
     */
    private static function articles_count( $count ) {
        return sprintf(
            /* translators: %s: number of articles. */
            _n( '%s article', '%s articles', $count, '@@text_domain' ),
            number_format_i18n( $count )
        );
    }

    /**
     * When the article was last changed.
     *
     * @param WP_Post $post Article.
     * @return string
     */
    public static function updated( $post ) {
        return self::block_markup(
            'updated-date',
            sprintf(
            /* translators: %s: date the article was last changed. */
                esc_html__( 'Updated %s', '@@text_domain' ),
                '<time datetime="' . esc_attr( get_the_modified_date( 'c', $post ) ) . '">' . esc_html( get_the_modified_date( '', $post ) ) . '</time>'
            )
        );
    }

    /**
     * Search results page.
     *
     * @param array $context Context.
     * @return string
     */
    public static function search_results( $context ) {
        global $wp_query;

        $query = get_search_query( false );

        $documentation_id = $context['documentation'] ? $context['documentation']->ID : 0;
        $items            = DocsPress_Help_Center::with_documentation_links(
            $documentation_id,
            static function () use ( $wp_query ) {
                $items = '';

                foreach ( $wp_query->posts as $post ) {
                    $post = get_post( $post );

                    if ( ! $post || ! DocsPress_Search::can_read( $post ) ) {
                        continue;
                    }

                    $excerpt = post_password_required( $post ) ? '' : wp_trim_words( get_the_excerpt( $post ), 20 );
                    $items  .= '<li><a href="' . esc_url( get_permalink( $post ) ) . '"><b>' . esc_html( get_the_title( $post ) ) . '</b>'
                        . ( '' !== $excerpt ? '<small>' . esc_html( $excerpt ) . '</small>' : '' ) . '</a></li>';
                }

                return $items;
            }
        );

        $title = sprintf(
            /* translators: %s: search words. */
            __( 'Search results for “%s”', '@@text_domain' ),
            $query
        );

        if ( '' === $items ) {
            $body = '<p class="docspress-empty">' . esc_html(
                sprintf(
                    /* translators: %s: search words. */
                    __( 'No articles match “%s”. Try fewer or different words.', '@@text_domain' ),
                    $query
                )
            ) . '</p>';
        } else {
            $body = '<ul class="docspress-results">' . $items . '</ul>';
        }

        return self::block_markup(
            'search-results',
            self::breadcrumbs( $context )
            . '<h1 class="docspress-title">' . esc_html( $title ) . '</h1>'
            . ( $context['documentation'] ? '' : self::search_field( null, 'large' ) )
            . $body
        );
    }
}
