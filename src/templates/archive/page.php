<?php
/**
 * Docs archive main page template
 *
 * This template can be overridden by copying it to yourtheme/docspress/archive/page.php.
 *
 * @author  nK
 * @package @@plugin_name/Templates
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

?>
<article id="post-<?php the_ID(); ?>" <?php post_class(); ?>>

    <div class="entry-content">
        <?php
        docspress()->get_template_part( 'archive/description' );
        $docspress_single = DocsPress_Single_Documentation::public_id();
        if ( $docspress_single ) {
            echo DocsPress_Help_Center::get_content( get_post( $docspress_single ), true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        ?>

        <div class="docspress-archive">
            <ul class="docspress-archive-list">
                <?php
                // phpcs:ignore
                $current_term = false;

                if ( have_posts() ) :
                    while ( have_posts() ) :
                        the_post();

                        // phpcs:ignore
                        $terms = wp_get_post_terms( get_the_ID(), 'docs_category' );
                        if (
                            $terms &&
                            ! empty( $terms ) &&
                            isset( $terms[0]->name ) &&
                            $current_term !== $terms[0]->name
                        ) {
                            // phpcs:ignore
                            $current_term = $terms[0]->name;
                            ?>
                            <li class="docspress-archive-list-category docspress-archive-list-category-<?php echo esc_attr( sanitize_html_class( $terms[0]->slug, $terms[0]->term_id ) ); ?>">
                                <?php echo esc_html( $terms[0]->name ); ?>
                            </li>
                            <?php
                        }

                        ?>
                        <li class="docspress-archive-list-item docspress-archive-list-item-<?php echo esc_attr( sanitize_html_class( get_post_field( 'post_name' ), get_the_ID() ) ); ?>">
                            <?php docspress()->get_template_part( 'archive/loop-title' ); ?>
                            <?php docspress()->get_template_part( 'archive/loop-articles' ); ?>
                        </li>
                        <?php
                    endwhile;
                endif;
                ?>
            </ul>
        </div>

        <?php
            wp_link_pages(
                array(
                    'before' => '<div class="page-links">' . __( 'Pages:', '@@text_domain' ),
                    'after'  => '</div>',
                )
            );
            ?>
    </div>
</article>
