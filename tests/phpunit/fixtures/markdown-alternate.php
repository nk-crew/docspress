<?php
/**
 * The parts of the Markdown Alternate plugin that DocsPress looks for.
 *
 * @package docspress
 */

// phpcs:disable

namespace MarkdownAlternate;

define( 'MARKDOWN_ALTERNATE_FILE', WP_PLUGIN_DIR . '/markdown-alternate/markdown-alternate.php' );

class PostTypeSupport {
    public static function should_skip_noindexed( \WP_Post $post ): bool {
        return apply_filters( 'markdown_alternate_skip_noindexed', false, $post )
            && '1' === get_post_meta( $post->ID, '_yoast_wpseo_meta-robots-noindex', true );
    }
}
