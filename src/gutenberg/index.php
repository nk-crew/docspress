<?php
/**
 * Gutenberg blocks.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Gutenberg
 *
 * @class       DocsPress_Gutenberg
 * @package     docspress
 */
class DocsPress_Gutenberg {
    /**
     * DocsPress_Gutenberg constructor.
     */
    public function __construct() {
        // Change priority to add category to the end of the blocks list.
        add_filter( 'block_categories_all', array( $this, 'block_categories_all' ), 11 );
        add_filter( 'block_type_metadata_settings', array( $this, 'block_style_supports' ) );
        add_action( 'init', array( $this, 'gutenberg_register_blocks' ) );
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
        add_filter( 'render_block_core/group', array( $this, 'mark_help_center_root' ), 10, 2 );
        add_filter( 'render_block_core/post-excerpt', array( $this, 'docs_excerpt_only_written' ), 10, 3 );
        add_filter( 'render_block_core/comments', array( $this, 'docs_comments' ), 10, 3 );
        add_filter( 'render_block_core/post-content', array( $this, 'docs_post_content' ), 10, 3 );
    }

    /**
     * Register DocsPress blocks category
     *
     * @param array $categories - available categories.
     * @return array
     */
    public function block_categories_all( $categories ) {
        return array_merge(
            $categories,
            array(
                array(
                    'slug'  => 'docspress',
                    'icon'  => 'media-document',
                    'title' => __( 'DocsPress', '@@text_domain' ),
                ),
            )
        );
    }

    /**
     * Add the shared style controls to DocsPress blocks.
     *
     * @param array $settings Block settings.
     * @return array
     */
    public function block_style_supports( $settings ) {
        if ( str_starts_with( $settings['name'] ?? '', 'docspress/' ) ) {
            static $supports;
            $supports           ??= wp_json_file_decode( __DIR__ . '/style-supports.json', array( 'associative' => true ) );
            $settings['supports'] = array_merge( $supports, $settings['supports'] ?? array() );
        }

        return $settings;
    }

    /**
     * Register single and archive doc blocks.
     *
     * @return void
     */
    public function gutenberg_register_blocks() {
        $this->register_help_center_blocks();

        wp_register_script(
            'docspress-archive-block',
            docspress()->plugin_url . 'gutenberg/blocks/archive/script.min.js',
            array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'wp-block-editor', 'wp-primitives' ),
            '@@plugin_version',
            false
        );
        wp_register_script(
            'docspress-single-block',
            docspress()->plugin_url . 'gutenberg/blocks/single/script.min.js',
            array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'wp-block-editor', 'wp-primitives' ),
            '@@plugin_version',
            false
        );

        register_block_type_from_metadata(
            docspress()->plugin_path . 'gutenberg/blocks/archive',
            array(
                'render_callback' => array( $this, 'gutenberg_archive_block_render_callback' ),
                'editor_script'   => 'docspress-archive-block',
            )
        );
        register_block_type_from_metadata(
            docspress()->plugin_path . 'gutenberg/blocks/single',
            array(
                'render_callback' => array( $this, 'gutenberg_single_block_render_callback' ),
                'editor_script'   => 'docspress-single-block',
            )
        );
    }

    /**
     * Render single doc block.
     *
     * @param array         $_attributes Block attributes.
     * @param string        $_content Block content.
     * @param WP_Block|null $_block Block instance.
     * @return string
     */
    public function gutenberg_single_block_render_callback( $_attributes = array(), $_content = '', $_block = null ) {
        unset( $_attributes, $_content, $_block );

        if ( ! is_singular( 'docs' ) || doing_filter( 'the_content' ) ) {
            return '';
        }

        // Templates saved with the 2.x block show the help center, unless the theme overrides the 2.x PHP templates.
        if ( ! DocsPress_Template_Loader::uses_legacy_templates() ) {
            return DocsPress_Help_Center_View::render();
        }

        ob_start();

        docspress()->get_template_part( 'single/page' );

        /* Restore original Post Data */
        wp_reset_postdata();

        $output = ob_get_clean();

        $wrapper_attributes = get_block_wrapper_attributes();

        return sprintf( '<div %1$s>%2$s</div>', $wrapper_attributes, $output );
    }

    /**
     * Render archive doc block.
     *
     * @param array         $_attributes Block attributes.
     * @param string        $_content Block content.
     * @param WP_Block|null $_block Block instance.
     * @return string
     */
    public function gutenberg_archive_block_render_callback( $_attributes = array(), $_content = '', $_block = null ) {
        unset( $_attributes, $_content, $_block );

        if ( doing_filter( 'the_content' ) ) {
            return '';
        }

        if ( ! DocsPress_Template_Loader::uses_legacy_templates() ) {
            return DocsPress_Help_Center_View::render();
        }

        ob_start();

        docspress()->get_template_part( 'archive/title' );
        docspress()->get_template_part( 'archive/page' );

        /* Restore original Post Data */
        wp_reset_postdata();

        $output = ob_get_clean();

        $wrapper_attributes = get_block_wrapper_attributes();

        return sprintf( '<div %1$s>%2$s</div>', $wrapper_attributes, $output );
    }

    /**
     * Help center blocks: the 2.x-era layout block and the parts the templates are built from, each rendered on the server.
     *
     * @var array Block folder => render method.
     */
    const HELP_CENTER_BLOCKS = array(
        'help-center'            => 'render_help_center',
        'documentation-sidebar'  => 'render_documentation_sidebar',
        'sidebar'                => 'render_sidebar',
        'article-navigation'     => 'render_article_navigation',
        'documentation-title'    => 'render_documentation_title',
        'documentation-switcher' => 'render_documentation_switcher',
        'breadcrumbs'            => 'render_breadcrumbs',
        'table-of-contents'      => 'render_table_of_contents',
        'copy-page'              => 'render_copy_page',
        'feedback'               => 'render_feedback',
        'prev-next'              => 'render_prev_next',
        'collections-index'      => 'render_collections_index',
        'search'                 => 'render_search',
        'documentation-index'    => 'render_documentation_index',
        'docs-title'             => 'render_docs_title',
        'updated-date'           => 'render_updated_date',
        'child-articles'         => 'render_child_articles',
        'search-results'         => 'render_search_results',
    );

    /**
     * Register the help center blocks, their assets and the documentation home pattern.
     */
    private function register_help_center_blocks() {
        $asset = include docspress()->plugin_path . 'gutenberg/blocks/help-center/script.asset.min.php';

        wp_register_script(
            'docspress-help-center-editor',
            docspress()->plugin_url . 'gutenberg/blocks/help-center/script.min.js',
            $asset['dependencies'],
            $asset['version'],
            false
        );
        wp_set_script_translations( 'docspress-help-center-editor', '@@text_domain' );

        foreach ( self::HELP_CENTER_BLOCKS as $folder => $method ) {
            register_block_type_from_metadata(
                docspress()->plugin_path . 'gutenberg/blocks/' . $folder,
                array(
                    'render_callback' => array( $this, $method ),
                    'editor_script'   => 'docspress-help-center-editor',
                    'style'           => 'docspress-help-center',
                )
            );
        }

        register_block_pattern_category(
            'docspress',
            array( 'label' => __( 'DocsPress', '@@text_domain' ) )
        );
        register_block_pattern(
            'docspress/documentation-home',
            array(
                'title'       => __( 'Documentation home', '@@text_domain' ),
                'description' => __( 'Breadcrumbs, the documentation title, summary and text, and its collections in two columns.', '@@text_domain' ),
                'categories'  => array( 'docspress' ),
                'blockTypes'  => array( 'docspress/collections-index' ),
                'content'     => '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">'
                    . '<!-- wp:docspress/breadcrumbs /--><!-- wp:post-title {"level":1} /--><!-- wp:post-excerpt {"className":"docspress-lead"} /--><!-- wp:post-content {"className":"docspress-content"} /--><!-- wp:docspress/collections-index /-->'
                    . '</div><!-- /wp:group -->',
            )
        );
    }

    /**
     * Context for the block being rendered: the page's own, or a sample doc in an editor preview.
     *
     * @return array
     */
    private function block_context() {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if ( wp_is_serving_rest_request() && isset( $_GET['docspress_preview'] ) && current_user_can( 'edit_posts' ) ) {
            $view    = sanitize_key( wp_unslash( $_GET['docspress_preview'] ) );
            $post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
            // phpcs:enable WordPress.Security.NonceVerification.Recommended

            DocsPress_Help_Center::set_context(
                $post_id && 'docs' === get_post_type( $post_id ) && 'article' === $view && current_user_can( 'edit_post', $post_id )
                    ? DocsPress_Help_Center::context_for_post( $post_id )
                    : DocsPress_Help_Center::preview_context( $view )
            );
        }

        return DocsPress_Help_Center::get_context();
    }

    /**
     * Wrap a part's markup in its block wrapper and load the help center assets.
     *
     * @param string $html Markup.
     * @return string
     */
    private function part( $html ) {
        if ( '' === $html ) {
            return '';
        }

        DocsPress_Help_Center_View::enqueue();

        return '<div ' . get_block_wrapper_attributes( array( 'class' => 'docspress-part' ) ) . '>' . $html . '</div>';
    }

    /**
     * Render the help center layout block.
     *
     * @param array $attributes Block attributes.
     * @return string
     */
    public function render_help_center( $attributes ) {
        if ( doing_filter( 'the_content' ) ) {
            return '';
        }

        $context = $this->block_context();

        // A theme that overrides the 2.x PHP templates keeps them in its block templates too.
        if ( DocsPress_Template_Loader::uses_legacy_templates() && ! wp_is_serving_rest_request() ) {
            if ( 'home' === $context['view'] ) {
                return $this->gutenberg_archive_block_render_callback();
            }

            if ( in_array( $context['view'], array( 'documentation', 'article' ), true ) ) {
                return $this->gutenberg_single_block_render_callback();
            }
        }

        return DocsPress_Help_Center_View::render( $attributes );
    }

    /**
     * Render the documentation sidebar block.
     *
     * @return string
     */
    public function render_documentation_sidebar() {
        $context = $this->block_context();

        if ( ! $context['documentation'] ) {
            return '';
        }

        return $this->part( DocsPress_Help_Center_View::sidebar_block( $context ) );
    }

    /**
     * Render the editable sidebar and its mobile menu.
     *
     * @param array  $attributes Block attributes.
     * @param string $content    Rendered inner blocks.
     * @return string
     */
    public function render_sidebar( $attributes, $content ) {
        $context = $this->block_context();

        return 'none' !== $context['view'] && '' !== trim( $content )
            ? $this->part( DocsPress_Help_Center_View::composed_sidebar( $context['documentation'], $content ) )
            : '';
    }

    /**
     * Render the current documentation's articles in reading order.
     *
     * @param array $attributes Block attributes.
     * @return string
     */
    public function render_article_navigation( $attributes ) {
        $context = $this->block_context();

        return $context['documentation']
            ? $this->part( DocsPress_Help_Center_View::nav( $context['documentation']->ID, $context, $attributes['linkCollections'] ) )
            : '';
    }

    /**
     * Render the current documentation title in multi-documentation mode.
     *
     * @return string
     */
    public function render_documentation_title() {
        $documentation = $this->block_context()['documentation'];

        if ( ! $documentation || DocsPress_Single_Documentation::id() === (int) $documentation->ID ) {
            return '';
        }

        return $this->part( '<p class="docspress-documentation-title">' . esc_html( get_the_title( $documentation ) ) . '</p>' );
    }

    /**
     * Render the documentation switcher block.
     *
     * @return string
     */
    public function render_documentation_switcher() {
        $context = $this->block_context();

        return $context['documentation'] ? $this->part( DocsPress_Help_Center_View::switcher( $context['documentation'] ) ) : '';
    }

    /**
     * Render the breadcrumbs block.
     *
     * @return string
     */
    public function render_breadcrumbs() {
        return $this->part( DocsPress_Help_Center_View::breadcrumbs( $this->block_context() ) );
    }

    /**
     * Render the table of contents block.
     *
     * @param array $attributes Block attributes.
     * @return string
     */
    public function render_table_of_contents( $attributes ) {
        $context = $this->block_context();

        if ( 'article' !== $context['view'] || doing_filter( 'the_content' ) ) {
            return '';
        }

        return $this->part( DocsPress_Help_Center_View::table_of_contents( $context['post'], empty( $attributes['collapsible'] ) ? 'aside' : 'details' ) );
    }

    /**
     * Render the copy page block.
     *
     * @return string
     */
    public function render_copy_page() {
        $context = $this->block_context();

        return 'article' === $context['view'] ? $this->part( DocsPress_Help_Center_View::copy_page( $context['post'] ) ) : '';
    }

    /**
     * Render the feedback block.
     *
     * @return string
     */
    public function render_feedback() {
        $context = $this->block_context();

        return 'article' === $context['view'] ? $this->part( DocsPress_Help_Center_View::feedback( $context['post'] ) ) : '';
    }

    /**
     * Render the previous and next block.
     *
     * @return string
     */
    public function render_prev_next() {
        $context = $this->block_context();

        return 'article' === $context['view'] ? $this->part( DocsPress_Help_Center_View::prev_next( $context ) ) : '';
    }

    /**
     * Render the collections index block.
     *
     * @return string
     */
    public function render_collections_index() {
        $context = $this->block_context();

        return $context['documentation'] ? $this->part( DocsPress_Help_Center_View::collections_index( $context['documentation'] ) ) : '';
    }

    /**
     * Render the docs search block.
     *
     * @param array $attributes Block attributes.
     * @return string
     */
    public function render_search( $attributes ) {
        $context = $this->block_context();

        if ( 'none' === $context['view'] || ( $attributes['requireDocumentation'] && ! $context['documentation'] ) ) {
            return '';
        }

        return $this->part( DocsPress_Help_Center_View::search_field( $context['documentation'], $attributes['compact'] ? 'small' : 'large' ) );
    }

    /**
     * Render the docs block.
     *
     * @return string
     */
    public function render_documentation_index() {
        return $this->part( DocsPress_Help_Center_View::documentation_index() );
    }

    /**
     * Render the docs home title block.
     *
     * @return string
     */
    public function render_docs_title() {
        return doing_filter( 'the_content' ) ? '' : $this->part( DocsPress_Help_Center_View::docs_title() );
    }

    /**
     * Render the updated date block.
     *
     * @return string
     */
    public function render_updated_date() {
        $context = $this->block_context();

        return 'article' === $context['view'] ? $this->part( DocsPress_Help_Center_View::updated( $context['post'] ) ) : '';
    }

    /**
     * Render the articles inside block.
     *
     * @return string
     */
    public function render_child_articles() {
        $context = $this->block_context();

        return 'article' === $context['view'] ? $this->part( DocsPress_Help_Center_View::children( $context ) ) : '';
    }

    /**
     * Render the docs search results block.
     *
     * @return string
     */
    public function render_search_results() {
        $context = $this->block_context();

        return 'search' === $context['view'] ? $this->part( DocsPress_Help_Center_View::search_results( $context ) ) : '';
    }

    /**
     * The group a docs template wraps its blocks in, marked `docspress-help-center`, is the help
     * center's root: the script loads the next article into it, and it carries the current view.
     *
     * @param string $content Rendered group.
     * @param array  $block   Parsed block.
     * @return string
     */
    public function mark_help_center_root( $content, $block ) {
        $classes = isset( $block['attrs']['className'] ) ? preg_split( '/\s+/', (string) $block['attrs']['className'] ) : array();

        if ( ! in_array( 'docspress-help-center', $classes, true ) ) {
            return $content;
        }

        $context = DocsPress_Help_Center::get_context();

        if ( 'none' === $context['view'] ) {
            return $content;
        }

        DocsPress_Help_Center_View::enqueue();

        $tags = new WP_HTML_Tag_Processor( $content );

        if ( $tags->next_tag() ) {
            $tags->set_attribute( 'data-view', $context['view'] );

            if ( docspress()->get_option( 'ajax', 'docspress_single', true ) ) {
                $tags->set_attribute( 'data-docspress-ajax', '1' );
            }
        }

        return $tags->get_updated_html();
    }

    /**
     * The help center's summary, an excerpt block marked `docspress-lead`, shows only a summary
     * written for the doc, never the start of the article cut short.
     *
     * @param string   $content  Rendered excerpt.
     * @param array    $block    Parsed block.
     * @param WP_Block $instance Block instance.
     * @return string
     */
    public function docs_excerpt_only_written( $content, $block, $instance ) {
        $classes = isset( $block['attrs']['className'] ) ? preg_split( '/\s+/', (string) $block['attrs']['className'] ) : array();
        $post_id = isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : 0;

        if ( ! in_array( 'docspress-lead', $classes, true ) || ! $post_id || 'docs' !== get_post_type( $post_id ) ) {
            return $content;
        }

        return has_excerpt( $post_id ) ? $content : '';
    }

    /**
     * The open doc's content block shows the same render the table of contents reads its
     * headings from, so every entry finds its heading, with the page links of a paginated article.
     *
     * @param string   $content  Rendered content block.
     * @param array    $block    Parsed block.
     * @param WP_Block $instance Block instance.
     * @return string
     */
    public function docs_post_content( $content, $block, $instance ) {
        $post_id = isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : 0;

        // A doc's content holding a Post Content block for itself renders it empty, as core does.
        if ( $post_id && DocsPress_Help_Center::is_rendering( $post_id ) ) {
            return '';
        }

        if ( ! $post_id || ! is_singular( 'docs' ) || get_queried_object_id() !== $post_id || ! preg_match( '/^(\s*<([a-z][a-z0-9]*)\b[^>]*>)(.*)(<\/\2>\s*)$/is', $content, $parts ) ) {
            return $content;
        }

        $post  = get_post( $post_id );
        $inner = DocsPress_Help_Center::get_content( $post ) . DocsPress_Help_Center_View::page_links( $post );

        return $parts[1] . $inner . $parts[4];
    }

    /**
     * Comments on docs follow the Display Comments setting; classic themes keep their own
     * comments template, as in 2.x.
     *
     * @param string   $content  Rendered comments.
     * @param array    $block    Parsed block.
     * @param WP_Block $instance Block instance.
     * @return string
     */
    public function docs_comments( $content, $block, $instance ) {
        $post = get_post( isset( $instance->context['postId'] ) ? (int) $instance->context['postId'] : 0 );

        if ( ! $post || 'docs' !== $post->post_type ) {
            return $content;
        }

        if ( ! DocsPress_Help_Center_View::shows_comments( $post ) ) {
            return '';
        }

        return wp_is_block_theme() ? $content : '<div class="docspress-comments">' . DocsPress_Help_Center_View::classic_comments() . '</div>';
    }

    /**
     * Enqueue block editor assets.
     */
    public function enqueue_block_editor_assets() {
        if ( 'docs' !== get_post_type() ) {
            return;
        }

        wp_enqueue_script(
            'docspress-page-options',
            docspress()->plugin_url . 'gutenberg/page-options/script.min.js',
            array( 'wp-i18n', 'wp-plugins', 'wp-components', 'wp-editor', 'wp-edit-post', 'wp-core-data', 'wp-data' ),
            '@@plugin_version',
            false
        );
        wp_enqueue_style(
            'docspress-page-options',
            docspress()->plugin_url . 'gutenberg/page-options/style.min.css',
            array(),
            '@@plugin_version'
        );
    }
}
new DocsPress_Gutenberg();
