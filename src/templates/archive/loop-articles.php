<?php
/**
 * Docs archive loop articles template
 *
 * This template can be overridden by copying it to yourtheme/docspress/archive/loop-articles.php.
 *
 * @author  nK
 * @package @@plugin_name/Templates
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable
$show            = docspress()->get_option( 'show_articles', 'docspress_archive', true );
$articles_number = intval( docspress()->get_option( 'articles_number', 'docspress_archive', 3 ) );

if ( -1 === $articles_number ) {
    $articles_number = 9999;
}

if ( ! $show || $articles_number < 1 ) {
    return;
}

$docspress_articles_args = array(
    'post_type'      => 'docs',
    'posts_per_page' => -1,
    'post_parent'    => get_the_ID(),
    'orderby'        => array(
        'menu_order' => 'ASC',
        'date'       => 'DESC',
    ),
);
if ( DocsPress_Single_Documentation::id() ) {
    $docspress_articles_args = array_merge( $docspress_articles_args, DocsPress_Search::password_args() );
}
$top_articles = new WP_Query( $docspress_articles_args );
$parent_link  = get_permalink();

$count = 0;
// phpcs:enable

if ( $top_articles->have_posts() ) : ?>

    <ul>
        <?php
        while ( $top_articles->have_posts() ) :
            $top_articles->the_post();
            if ( $count >= $articles_number ) {
                break;
            }
            ++$count;
            ?>

            <li><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></li>

        <?php endwhile; ?>

        <?php if ( $top_articles->post_count > $articles_number ) : ?>
            <li class="more">
                <a href="<?php echo esc_url( $parent_link ); ?>">
                    <?php
                    // translators: %s articles count.
                    printf( esc_html__( '+%s More', '@@text_domain' ), intval( $top_articles->post_count ) - $articles_number );
                    ?>
                </a>
            </li>
        <?php endif; ?>
    </ul>

<?php endif;
wp_reset_postdata(); ?>
