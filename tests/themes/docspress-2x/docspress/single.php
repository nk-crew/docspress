<?php
/**
 * Any override of a 2.x template keeps the docs on the 2.x PHP templates.
 *
 * @package docspress
 */

docspress()->get_template_part( 'global/wrap-start' );
docspress()->get_template_part( 'single/page' );
docspress()->get_template_part( 'global/wrap-end' );
