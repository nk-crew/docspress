<?php
/**
 * Gutenberg blocks.
 *
 * @package docspress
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
		add_filter( 'rest_prepare_docs', array( $this, 'prepare_doc_structure' ), 10, 3 );
		add_action( 'enqueue_block_assets', array( $this, 'article_font_sizes' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor_assets' ) );
		add_filter( 'render_block_core/columns', array( $this, 'saved_column_spacing' ), 10, 2 );
		add_filter( 'render_block_core/column', array( $this, 'saved_column_spacing' ), 10, 2 );
		add_filter( 'render_block_core/group', array( $this, 'mark_help_center_root' ), 10, 2 );
		add_filter( 'render_block_core/post-excerpt', array( $this, 'docs_excerpt_only_written' ), 10, 3 );
		add_filter( 'render_block_core/comments', array( $this, 'docs_comments' ), 10, 3 );
		add_filter( 'render_block_data', array( $this, 'article_widths' ), 10, 3 );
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
					'title' => __( 'DocsPress', 'docspress' ),
				),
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
	public static function gutenberg_single_block_render_callback( $_attributes = array(), $_content = '', $_block = null ) {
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
	public static function gutenberg_archive_block_render_callback( $_attributes = array(), $_content = '', $_block = null ) {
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
	 * Register DocsPress blocks and the documentation home pattern.
	 */
	public function gutenberg_register_blocks() {
		$asset = docspress()->build_asset( 'gutenberg/blocks/help-center/script' );

		wp_register_script(
			'docspress-help-center-editor',
			docspress()->plugin_url . 'build/gutenberg/blocks/help-center/script.js',
			$asset['dependencies'],
			$asset['version'],
			false
		);
		wp_set_script_translations( 'docspress-help-center-editor', 'docspress' );

		foreach ( glob( __DIR__ . '/blocks/*/block.json' ) as $metadata ) {
			register_block_type_from_metadata( $metadata );
		}

		register_block_pattern_category(
			'docspress',
			array( 'label' => __( 'DocsPress', 'docspress' ) )
		);
		register_block_pattern(
			'docspress/documentation-home',
			array(
				'title'       => __( 'Documentation home', 'docspress' ),
				'description' => __( 'Breadcrumbs, the documentation title, summary and text, and its collections in two columns.', 'docspress' ),
				'categories'  => array( 'docspress' ),
				'blockTypes'  => array( 'docspress/collections-index' ),
				'content'     => '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">'
					. '<!-- wp:docspress/breadcrumbs /--><!-- wp:post-title {"level":1} /--><!-- wp:post-excerpt {"className":"docspress-lead"} /--><!-- wp:post-content {"className":"docspress-content"} /--><!-- wp:docspress/collections-index /-->'
					. '</div><!-- /wp:group -->',
			)
		);
	}

	/**
	 * Theme defaults and saved Global Styles use the same selectors. Supply only
	 * missing sizes on the stylesheet shared by the reader and the editor canvas.
	 */
	public function article_font_sizes() {
		$styles   = WP_Theme_JSON_Resolver::get_user_data()->get_raw_data()['styles'] ?? array();
		$blocks   = $styles['blocks'] ?? array();
		$elements = $styles['elements'] ?? array();
		$unit     = isset( $styles['typography']['fontSize'] ) ? 'em' : 'rem';
		$css      = '';

		if ( ! isset( $blocks['core/post-content']['typography']['fontSize'] ) ) {
			$css .= ".docspress-help-center .docspress-content{font-size:1$unit}";
		}
		if ( ! isset( $blocks['core/post-excerpt']['typography']['fontSize'] ) ) {
			$css .= ".docspress-help-center .docspress-lead{font-size:1.125$unit}";
		}
		if ( ! isset( $elements['heading']['typography']['fontSize'] ) ) {
			if ( ! isset( $elements['h1']['typography']['fontSize'] ) ) {
				$title = isset( $blocks['core/post-title']['typography']['fontSize'] ) ? '.docspress-title' : ':is(.docspress-title,.wp-block-post-title)';
				$css  .= ".docspress-help-center $title{font-size:clamp(1.875$unit,1.5$unit + 1vw,2.25$unit)}";
			}

			$exclude = isset( $blocks['core/heading']['typography']['fontSize'] ) ? ':where(:not(.wp-block-heading))' : '';
			foreach ( array(
				'h2' => 1.5,
				'h3' => 1.25,
				'h4' => 1.0625,
				'h5' => 1.0625,
				'h6' => 1.0625,
			) as $level => $size ) {
				if ( ! isset( $elements[ $level ]['typography']['fontSize'] ) ) {
					$css .= ".docspress-help-center .docspress-content > $level$exclude{font-size:{$size}em}";
				}
			}
		}

		// Core falls back to a 2em gap when the theme omits block spacing support.
		if ( ! isset( wp_get_global_settings()['spacing']['blockGap'] ) ) {
			$css .= '.docspress-help-center .wp-block-columns.docspress-layout{gap:0}';
		}

		wp_add_inline_style( 'docspress-help-center', $css );
	}

	/**
	 * Core scopes custom widths to direct children of the constrained column.
	 *
	 * @param array         $block        Parsed block.
	 * @param array         $source       Original block.
	 * @param WP_Block|null $parent_block Parent block.
	 * @return array
	 */
	public function article_widths( $block, $source, $parent_block ) {
		if ( 'core/post-content' !== $block['blockName'] || ! in_array( 'docspress-inherit-widths', preg_split( '/\s+/', (string) ( $block['attrs']['className'] ?? '' ) ), true ) ) {
			return $block;
		}

		$layout = $parent_block->attributes['layout'] ?? array();
		if ( 'constrained' === ( $layout['type'] ?? '' ) && 'constrained' === ( $block['attrs']['layout']['type'] ?? '' ) ) {
			$keys                      = array_flip( array( 'contentSize', 'wideSize', 'justifyContent' ) );
			$block['attrs']['layout'] += array_intersect_key( $layout, $keys );
			foreach ( array( '@tablet', '@mobile' ) as $viewport ) {
				$override = $parent_block->attributes['style'][ $viewport ]['layout'] ?? null;
				if ( is_array( $override ) ) {
					$block['attrs']['style'][ $viewport ]['layout'] = ( $block['attrs']['style'][ $viewport ]['layout'] ?? array() ) + array_intersect_key( $override, $keys );
				}
			}
		}
		return $block;
	}

	/**
	 * Wrap a part's markup in its block wrapper and load the help center assets.
	 *
	 * @param string $html Markup.
	 * @param array  $grid Card grid settings.
	 * @return string
	 */
	public static function part( $html, $grid = array() ) {
		if ( '' === $html ) {
			return '';
		}

		DocsPress_Help_Center_View::enqueue();

		static $view;
		$view ??= wp_json_file_decode( __DIR__ . '/blocks/help-center/part-view.json', array( 'associative' => true ) );

		$wrapper = array( 'class' => $view['className'] );
		foreach ( array(
			'minimumCardWidth' => '--dp-card-width',
			'cardGap'          => '--dp-card-gap',
		) as $key => $property ) {
			$value = $grid[ $key ] ?? '';
			if ( ! preg_match( '/^(?:\d*\.)?\d+(?:px|rem|em|%)$/D', $value ) ) {
				continue;
			}
			if ( 'cardGap' === $key ? str_ends_with( $value, '%' ) : (float) $value <= 0 ) {
				continue;
			}
			$wrapper['style'] = ( $wrapper['style'] ?? '' ) . $property . ':' . $value . ';';
		}

		return sprintf(
			'<%1$s %2$s>%3$s</%1$s>',
			tag_escape( $view['tag'] ),
			get_block_wrapper_attributes( $wrapper ),
			$html
		);
	}

	/**
	 * Templates saved before spacing moved into the blocks still need the old defaults.
	 *
	 * @param string $content Rendered block.
	 * @param array  $block   Parsed block.
	 * @return string
	 */
	public function saved_column_spacing( $content, $block ) {
		$gap     = $block['attrs']['style']['spacing']['blockGap'] ?? null;
		$classes = preg_split( '/\s+/', (string) ( $block['attrs']['className'] ?? '' ) );

		if ( null === $gap && in_array( 'docspress-col-main', $classes, true ) ) {
			$class = 'docspress-default-spacing';
		} elseif ( array( 'left' => '0' ) === $gap && in_array( 'docspress-layout', $classes, true ) ) {
			$class = 'docspress-default-row-gap';
		} else {
			return $content;
		}

		$tags = new WP_HTML_Tag_Processor( $content );
		if ( $tags->next_tag() ) {
			$tags->add_class( $class );
		}
		return $tags->get_updated_html();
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
			foreach ( DocsPress_Help_Center_View::router_attributes() as $name => $value ) {
				$tags->set_attribute( $name, $value );
			}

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

		$tags = new WP_HTML_Tag_Processor( $parts[1] );
		$tags->next_tag();
		// Classic themes cap .entry-content children even when core supplies a custom layout.
		if ( ! wp_is_block_theme() && $tags->has_class( 'docspress-inherit-widths' ) ) {
			$tags->remove_class( 'entry-content' );
		}
		$tags->set_attribute( 'data-wp-key', DocsPress_Help_Center_View::content_key( $post_id ) );

		return $tags->get_updated_html() . $inner . $parts[4];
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
	 * Supply the editor with the logical tree, including placed articles and custom links.
	 *
	 * @param WP_REST_Response $response REST post representation.
	 * @param WP_Post          $post     Docs post.
	 * @param WP_REST_Request  $request  REST request.
	 * @return WP_REST_Response
	 */
	public function prepare_doc_structure( $response, $post, $request ) {
		$fields = wp_parse_list( $request->get_param( '_fields' ) ?? array() );
		if ( ! in_array( 'docspress_structure', $fields, true )
			|| ! current_user_can( get_post_type_object( 'docs' )->cap->edit_posts ) ) {
			return $response;
		}

		$readable = DocsPress_Help_Center::is_readable( $post );
		if ( ! $readable && ( 'edit' !== $request->get_param( 'context' ) || ! current_user_can( 'edit_post', $post->ID ) ) ) {
			return $response;
		}

		$response->data['docspress_structure'] = array(
			'parent'  => DocsPress_Single_Documentation::parent_id( $post ),
			'shared'  => DocsPress_Collection_Items::is_shared( $post->ID ),
			'excerpt' => has_excerpt( $post ) ? get_the_excerpt( $post ) : '',
			'groups'  => $readable && DocsPress_Help_Center::is_documentation( $post ) ? DocsPress_Help_Center::get_nav( $post->ID ) : null,
		);

		if ( '' !== (string) $request->get_param( 'search' ) && ! post_password_required( $post ) ) {
			$response->data['docspress_structure']['searchExcerpt'] = wp_trim_words( get_the_excerpt( $post ), 20 );
		}

		return $response;
	}

	/**
	 * Enqueue block editor assets.
	 */
	public function enqueue_block_editor_assets() {
		$search_mode = docspress()->get_option( 'sidebar_show_search', 'docspress_single', true );

		wp_add_inline_style(
			'wp-block-editor',
			'.block-editor-list-view-leaf.is-selected .docspress-block-icon,
            .block-editor-autocompleters__block[aria-selected="true"] .docspress-block-icon {
                background: #fff;
                border-radius: 2px;
            }'
		);

		wp_add_inline_script(
			'docspress-help-center-editor',
			'window.docspressBlockEditor = ' . wp_json_encode(
				array(
					'docsPageId'            => (int) docspress()->get_option( 'docs_page_id', 'docspress_settings', 0 ),
					'docsTitle'             => wp_strip_all_tags( docspress()->get_docs_page_title() ),
					'singleDocumentationId' => DocsPress_Single_Documentation::public_id(),
					'canEditDocs'           => current_user_can( get_post_type_object( 'docs' )->cap->edit_posts ),
					'searchMode'            => $search_mode ? $search_mode : false,
					'showFeedback'          => (bool) docspress()->get_option( 'show_feedback_buttons', 'docspress_single', true ),
					// Older versions read the inner blocks only from the edit component, which 7.2 deprecates.
					'usesBlockTypeTemplate' => is_wp_version_compatible( '7.2' ),
					'icons'                 => DocsPress_Help_Center_View::ICONS,
				),
				JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
			) . ';',
			'before'
		);

		if ( 'docs' !== get_post_type() ) {
			return;
		}

		$asset = docspress()->build_asset( 'gutenberg/page-options/script' );
		wp_enqueue_script(
			'docspress-page-options',
			docspress()->plugin_url . 'build/gutenberg/page-options/script.js',
			$asset['dependencies'],
			$asset['version'],
			false
		);
		wp_set_script_translations( 'docspress-page-options', 'docspress' );
		if ( DocsPress_Collection_Icons::can_choose( get_post() ) ) {
			wp_add_inline_script( 'docspress-page-options', 'window.docspressCanChooseCollectionIcon = true;', 'before' );
		}

		$asset = docspress()->build_asset( 'gutenberg/page-options/style' );
		wp_enqueue_style(
			'docspress-page-options',
			docspress()->plugin_url . 'build/gutenberg/page-options/style.css',
			array(),
			$asset['version']
		);
	}
}
new DocsPress_Gutenberg();
