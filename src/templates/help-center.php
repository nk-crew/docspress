<?php
/**
 * Help center inside a classic theme's header and footer.
 *
 * The blocks come from the plugin's block template for the page, so classic and
 * block themes show the same page.
 *
 * @package @@plugin_name
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header( 'docs' );

?>
<div id="main" class="docspress-classic">
    <?php
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- block markup escaped where it is built.
    echo DocsPress_Template_Loader::render_classic_help_center();
    ?>
</div>
<?php

get_footer( 'docs' );
