<?php
/**
 * Single docs feedback suggestion template
 *
 * This template can be overridden by copying it to yourtheme/docspress/single/feedback-suggestion.php.
 *
 * @author  nK
 * @package @@plugin_name/Templates
 * @version 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if (
    ! docspress()->get_option( 'show_feedback_buttons', 'docspress_single', true ) ||
    ! docspress()->get_option( 'show_feedback_suggestion', 'docspress_single', false )
) {
    return;
}

?>

<form class="docspress-single-feedback-suggestion" action="" method="post" style="display: none;">
    <h3><?php echo esc_html__( 'How can we improve this documentation?', '@@text_domain' ); ?></h3>

    <div>
        <textarea name="suggestion" placeholder="<?php echo esc_attr__( 'Your suggestions', '@@text_domain' ); ?>" required></textarea>

        <input name="name" type="text" maxlength="100" autocomplete="name" aria-label="<?php echo esc_attr__( 'Your name (optional)', '@@text_domain' ); ?>" placeholder="<?php echo esc_attr__( 'Your name (optional)', '@@text_domain' ); ?>">

        <input name="email" type="email" maxlength="200" autocomplete="email" aria-label="<?php echo esc_attr__( 'Your email (optional)', '@@text_domain' ); ?>" placeholder="<?php echo esc_attr__( 'Your email (optional)', '@@text_domain' ); ?>">

        <div aria-hidden="true" style="position: absolute; left: -9999px;">
            <input name="docspress_website" type="text" value="" tabindex="-1" autocomplete="off">
        </div>

        <button class="docspress-btn docspress-btn-md"><?php echo esc_attr__( 'Send', '@@text_domain' ); ?></button>

        <input type="hidden" name="id" value="<?php echo esc_attr( get_the_ID() ); ?>">
        <input type="hidden" name="action" value="docspress_suggestion">
    </div>
</form>
