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
        add_action( 'init', array( $this, 'gutenberg_register_blocks' ) );
        add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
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
     * Register single and archive doc blocks.
     *
     * @return void
     */
    public function gutenberg_register_blocks() {
        $this->register_help_center_blocks();

        wp_register_script(
            'docspress-archive-block',
            docspress()->plugin_url . 'gutenberg/blocks/archive/script.min.js',
            array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'wp-block-editor' ),
            '@@plugin_version',
            false
        );
        wp_register_script(
            'docspress-single-block',
            docspress()->plugin_url . 'gutenberg/blocks/single/script.min.js',
            array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-editor', 'wp-block-editor' ),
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
            return DocsPress_Help_Center_View::render( array(), $this->wrapper_attributes( 'docspress-help-center' ) );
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
            return DocsPress_Help_Center_View::render( array(), $this->wrapper_attributes( 'docspress-help-center' ) );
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
     * Help center blocks: the layout block and its parts, each rendered on the server.
     *
     * @var array Block folder => render method.
     */
    const HELP_CENTER_BLOCKS = array(
        'help-center'        => 'render_help_center',
        'product-sidebar'    => 'render_product_sidebar',
        'product-switcher'   => 'render_product_switcher',
        'breadcrumbs'        => 'render_breadcrumbs',
        'table-of-contents'  => 'render_table_of_contents',
        'copy-page'          => 'render_copy_page',
        'feedback'           => 'render_feedback',
        'prev-next'          => 'render_prev_next',
        'collections-index'  => 'render_collections_index',
    );

    /**
     * Register the help center blocks, their assets and the product home pattern.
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
            'docspress/product-home',
            array(
                'title'       => __( 'Product home', '@@text_domain' ),
                'description' => __( 'Breadcrumbs, the product title and summary, and its collections in two columns.', '@@text_domain' ),
                'categories'  => array( 'docspress' ),
                'blockTypes'  => array( 'docspress/collections-index' ),
                'content'     => '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">'
                    . '<!-- wp:docspress/breadcrumbs /--><!-- wp:post-title {"level":1} /--><!-- wp:post-excerpt /--><!-- wp:docspress/collections-index /-->'
                    . '</div><!-- /wp:group -->',
            )
        );
        register_block_pattern(
            'docspress/help-center',
            array(
                'title'       => __( 'Help center', '@@text_domain' ),
                'description' => __( 'Product sidebar, the article or product home, and the table of contents.', '@@text_domain' ),
                'categories'  => array( 'docspress' ),
                'blockTypes'  => array( 'docspress/help-center' ),
                'content'     => '<!-- wp:docspress/help-center {"align":"wide"} /-->',
            )
        );
    }

    /**
     * Wrapper attributes of the block being rendered, with a class of ours first.
     *
     * @param string $class_name Class.
     * @return array
     */
    private function wrapper_attributes( $class_name ) {
        $html  = get_block_wrapper_attributes();
        $attrs = array( 'class' => $class_name );

        if ( preg_match_all( '/([a-zA-Z0-9_:-]+)="([^"]*)"/', $html, $matches, PREG_SET_ORDER ) ) {
            foreach ( $matches as $match ) {
                $value              = html_entity_decode( $match[2], ENT_QUOTES );
                $attrs[ $match[1] ] = 'class' === $match[1] ? $class_name . ' ' . $value : $value;
            }
        }

        return $attrs;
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
                $post_id && 'docs' === get_post_type( $post_id ) && 'article' === $view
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

            if ( in_array( $context['view'], array( 'product', 'article' ), true ) ) {
                return $this->gutenberg_single_block_render_callback();
            }
        }

        return DocsPress_Help_Center_View::render( $attributes, $this->wrapper_attributes( 'docspress-help-center' ) );
    }

    /**
     * Render the product sidebar block.
     *
     * @return string
     */
    public function render_product_sidebar() {
        $context = $this->block_context();

        if ( ! $context['product'] ) {
            return '';
        }

        return $this->part(
            DocsPress_Help_Center_View::switcher( $context['product'] )
            . DocsPress_Help_Center_View::search_field( $context['product'] )
            . DocsPress_Help_Center_View::nav( $context['product']->ID, $context )
        );
    }

    /**
     * Render the product switcher block.
     *
     * @return string
     */
    public function render_product_switcher() {
        $context = $this->block_context();

        return $context['product'] ? $this->part( DocsPress_Help_Center_View::switcher( $context['product'] ) ) : '';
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
     * @return string
     */
    public function render_table_of_contents() {
        $context = $this->block_context();

        return 'article' === $context['view'] && ! doing_filter( 'the_content' ) ? $this->part( DocsPress_Help_Center_View::table_of_contents( $context['post'] ) ) : '';
    }

    /**
     * Render the copy page block.
     *
     * @return string
     */
    public function render_copy_page() {
        $context = $this->block_context();

        return 'article' === $context['view'] ? $this->part( DocsPress_Help_Center_View::copy_page() ) : '';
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

        return $context['product'] ? $this->part( DocsPress_Help_Center_View::collections_index( $context['product'] ) ) : '';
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
            array( 'wp-i18n', 'wp-plugins', 'wp-components', 'wp-editor', 'wp-edit-post', 'wp-core-data' ),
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
