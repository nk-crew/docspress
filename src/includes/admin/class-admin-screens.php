<?php
/**
 * Screens and links in Docs navigation.
 *
 * @package @@plugin_name
 */

/**
 * Shared source for the Docs app and the WordPress submenu.
 */
class DocsPress_Admin_Screens {
    public const CLASSIC_CATEGORIES = 'edit-tags.php?taxonomy=docs_category&post_type=docs';

    private const GROUPS = array( 'content', 'inbox', 'configuration' );

    /**
     * Resolve screen availability and destinations for the current user.
     *
     * @return array Screen definitions keyed by slug, in the order of their groups.
     */
    public static function get() {
        $docs_cap = get_post_type_object( 'docs' )->cap->edit_posts;
        $taxonomy = get_taxonomy( 'docs_category' );
        // Creating a term in the non-hierarchical REST controller also requires assign_terms.
        $create_cap = $taxonomy->hierarchical ? $taxonomy->cap->edit_terms : $taxonomy->cap->assign_terms;
        $classic    = ! current_user_can( $docs_cap ) || ! current_user_can( $create_cap );
        $screens    = array(
            'docs'       => array(
                'title'      => __( 'All docs', '@@text_domain' ),
                'group'      => 'content',
                'capability' => $docs_cap,
            ),
            'shared'     => array(
                'title'      => __( 'Shared', '@@text_domain' ),
                'label'      => __( 'Shared articles', '@@text_domain' ),
                'group'      => 'content',
                'capability' => $docs_cap,
                'view'       => 'shared',
            ),
            'feedback'   => array(
                'title'      => __( 'Feedback', '@@text_domain' ),
                'group'      => 'inbox',
                'capability' => DocsPress_Feedback::capability(),
                'view'       => 'feedback',
            ),
            'categories' => array(
                'title'      => __( 'Categories', '@@text_domain' ),
                'group'      => 'content',
                'capability' => $taxonomy->cap->manage_terms,
                'view'       => 'categories',
                'href'       => $classic ? self::CLASSIC_CATEGORIES : '',
            ),
            'settings'   => array(
                'title'      => __( 'Settings', '@@text_domain' ),
                'group'      => 'configuration',
                'capability' => DocsPress_REST_Settings::CAPABILITY,
                'view'       => 'settings',
            ),
            'templates'  => array(
                'title'      => __( 'Templates', '@@text_domain' ),
                'group'      => 'configuration',
                'submenu'    => false,
                'capability' => 'edit_theme_options',
                'available'  => wp_is_block_theme() || current_theme_supports( 'block-template-parts' ),
                'href'       => 'site-editor.php?p=%2Ftemplate&activeView=DocsPress',
            ),
        );

        /**
         * Register app screens after the built-in Docs links of their group.
         *
         * Keys are unique screen slugs beginning with a lowercase letter. Use lowercase
         * letters, digits, hyphens, and underscores. Each entry supplies a localized plain
         * title, its WordPress capability, a group (content, inbox, or configuration, the
         * default), a relative ordering position in the group (default 10), and the registered
         * script handle that calls docspress.manager.registerScreen().
         *
         * @param array $extensions Screen definitions keyed by slug.
         */
        $extensions = apply_filters( 'docspress_manager_screens', array() );
        $registered = array();

        foreach ( $extensions as $slug => $screen ) {
            if ( isset( $screens[ $slug ] ) || ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $slug ) ||
                empty( $screen['title'] ) || empty( $screen['capability'] ) || empty( $screen['script'] ) ) {
                continue;
            }

            $registered[ $slug ] = array(
                'title'      => $screen['title'],
                'group'      => $screen['group'] ?? '',
                'capability' => $screen['capability'],
                'view'       => $slug,
                'script'     => $screen['script'],
                'position'   => (int) ( $screen['position'] ?? 10 ),
            );
        }

        uasort( $registered, static fn ( $left, $right ) => $left['position'] <=> $right['position'] );
        $screens += $registered;
        $groups   = array_fill_keys( self::GROUPS, array() );

        foreach ( $screens as $slug => $screen ) {
            $screen['view']    = $screen['view'] ?? null;
            $screen['href']    = $screen['href'] ?? '';
            $screen['submenu'] = $screen['submenu'] ?? true;
            $screen['group']   = in_array( $screen['group'], self::GROUPS, true ) ? $screen['group'] : 'configuration';
            $screen['allowed'] = ( $screen['available'] ?? true ) && current_user_can( $screen['capability'] );
            $screen['menu']    = $screen['href'] ? $screen['href'] : ( 'docs' === $slug ? 'docspress' : 'admin.php?page=docspress&view=' . $screen['view'] );

            $groups[ $screen['group'] ][ $slug ] = $screen;
        }
        $screens = array_merge( ...array_values( $groups ) );

        // Access to the Site Editor alone does not grant access to the Docs admin page.
        if ( $screens['templates']['allowed'] ) {
            $allowed                         = array_filter( $screens, static fn ( $screen ) => $screen['allowed'] );
            $screens['templates']['allowed'] = count( $allowed ) > 1;
        }

        return $screens;
    }
}
