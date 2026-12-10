<?php
/**
 * Retire public files left by the former HTML exporter.
 *
 * @package @@plugin_name
 */

/**
 * Administrator-only cleanup of verified legacy export copies.
 */
final class DocsPress_Legacy_Exports {
    private const PAGE   = 'docspress-legacy-exports';
    private const ACTION = 'docspress_delete_legacy_export';

    /**
     * Add the management page and its POST handler.
     */
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'register_page' ) );
        add_action( 'admin_post_' . self::ACTION, array( $this, 'delete_export' ) );
    }

    /**
     * Register the cleanup under WordPress Tools.
     */
    public function register_page() {
        add_management_page(
            __( 'DocsPress legacy exports', '@@text_domain' ),
            __( 'DocsPress legacy exports', '@@text_domain' ),
            'manage_options',
            self::PAGE,
            array( $this, 'render_page' )
        );
    }

    /**
     * Find the public export directory for the current site.
     *
     * @return string|false
     */
    private static function directory() {
        $directory = wp_get_upload_dir()['basedir'] . '/docspress-export';
        $resolved  = ! is_link( $directory ) && is_dir( $directory ) ? realpath( $directory ) : false;
        return $resolved ? wp_normalize_path( $resolved ) : false;
    }

    /**
     * Open a ZIP with the file name and root page produced by the legacy exporter.
     *
     * @param string $directory Export directory.
     * @param string $name Export folder name.
     * @return ZipArchive|false
     */
    private static function archive( $directory, $name ) {
        $file = $directory . '/' . $name . '.zip';
        if ( ! $directory || ! class_exists( ZipArchive::class ) || ! preg_match( '/^(?:[a-z0-9_-]|%[a-f0-9]{2})+$/D', $name ) || is_link( $file ) || ! is_file( $file ) ) {
            return false;
        }

        $archive = new ZipArchive();
        if ( true !== $archive->open( $file, ZipArchive::RDONLY ) ) {
            return false;
        }

        $index = $archive->getFromName( 'index.html', 1024 * 1024 );
        // The old exporter copied the plugin assets into the ZIP or inlined the legacy default CSS on its pages.
        if ( ! $index || ! preg_match( '~(?:["\']\./assets/plugins/docspress/|\.docspress-single-feedback,\s*\.docspress-search-form,\s*\.docspress-search-form-result\s*\{)~', $index ) ) {
            $archive->close();
            return false;
        }
        return $archive;
    }

    /**
     * List the verified public copies and let the administrator delete one at a time.
     */
    public function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $directory = self::directory();
        $files     = $directory ? glob( $directory . '/*.zip' ) : array();
        $exports   = array();
        foreach ( is_array( $files ) ? $files : array() as $file ) {
            $name    = basename( $file, '.zip' );
            $archive = self::archive( $directory, $name );
            if ( $archive ) {
                $exports[] = $name;
                $archive->close();
            }
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selecting a display-only notice.
        $result = isset( $_GET['result'] ) && is_string( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
        ?>
        <div class="wrap">
            <h1><?php esc_html_e( 'DocsPress legacy exports', '@@text_domain' ); ?></h1>
            <?php if ( 'deleted' === $result ) : ?>
                <div class="notice notice-success"><p><?php esc_html_e( 'Legacy export deleted.', '@@text_domain' ); ?></p></div>
            <?php elseif ( 'failed' === $result ) : ?>
                <div class="notice notice-error"><p><?php esc_html_e( 'The legacy export could not be deleted. Check file permissions and try again.', '@@text_domain' ); ?></p></div>
            <?php endif; ?>
            <p><?php esc_html_e( 'Delete a legacy ZIP and its matching unpacked files to retire their public links. Download any copy you want to keep first.', '@@text_domain' ); ?></p>
            <?php if ( ! $exports ) : ?>
                <p><?php esc_html_e( 'No verified legacy exports found.', '@@text_domain' ); ?></p>
            <?php else : ?>
                <ul>
                    <?php foreach ( $exports as $name ) : ?>
                        <li>
                            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                                <input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
                                <input type="hidden" name="export" value="<?php echo esc_attr( $name ); ?>">
                                <?php wp_nonce_field( self::ACTION . '_' . $name ); ?>
                                <a href="<?php echo esc_url( wp_get_upload_dir()['baseurl'] . '/docspress-export/' . rawurlencode( $name . '.zip' ) ); ?>"><?php echo esc_html( $name . '.zip' ); ?></a>
                                <?php submit_button( __( 'Delete legacy export', '@@text_domain' ), 'secondary', 'submit', false ); ?>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Authorize an explicit retirement and redirect back to the list.
     */
    public function delete_export() {
        $method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
        if ( ! current_user_can( 'manage_options' ) || 'post' !== $method ) {
            wp_die( esc_html__( 'You cannot delete legacy exports.', '@@text_domain' ), '', array( 'response' => 403 ) );
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The nonce and archive name are checked before any file is opened.
        $name = isset( $_POST['export'] ) && is_string( $_POST['export'] ) ? wp_unslash( $_POST['export'] ) : '';
        check_admin_referer( self::ACTION . '_' . $name );
        $result = self::retire( $name ) ? 'deleted' : 'failed';
        wp_safe_redirect(
            add_query_arg(
                array(
                    'page'   => self::PAGE,
                    'result' => $result,
                ),
                admin_url( 'tools.php' )
            )
        );
        exit;
    }

    /**
     * Remove a verified ZIP and the regular files that match its entries.
     *
     * @param string $name Export folder name.
     * @return bool
     */
    public static function retire( $name ) {
        if ( ! current_user_can( 'manage_options' ) ) {
            return false;
        }

        $directory = self::directory();
        $archive   = self::archive( $directory, $name );
        if ( ! $archive ) {
            return false;
        }

        $root    = $directory . '/' . $name;
        $parents = array();
        $ok      = true;
        for ( $i = 0; $i < $archive->numFiles; ++$i ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
            $entry = $archive->statIndex( $i );
            $path  = $entry['name'] ?? '';
            if ( ! $path || validate_file( $path ) || preg_match( '~(?:^|/)\.\.?(/|$)|[\\\\:]~', $path ) ) {
                continue;
            }
            $file = $root . '/' . $path;
            if ( wp_normalize_path( (string) realpath( $file ) ) !== $file || ! is_file( $file ) || filesize( $file ) !== $entry['size'] ) {
                continue;
            }
            $stream = $archive->getStream( $path );
            if ( false === $stream ) {
                $ok = false;
                continue;
            }
            $hash = hash_init( 'sha256' );
            hash_update_stream( $hash, $stream, $entry['size'] + 1 );
            fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- ZipArchive returns a read stream.
            if ( hash_file( 'sha256', $file ) !== hash_final( $hash ) ) {
                continue;
            }
            $ok = wp_delete_file_from_directory( $file, $root ) && $ok;
            for ( $parent = dirname( $file ); $parent !== $directory; $parent = dirname( $parent ) ) {
                $parents[ $parent ] = strlen( $parent );
            }
        }
        $archive->close();

        arsort( $parents );
        foreach ( array_keys( $parents ) as $parent ) {
            if ( wp_normalize_path( (string) realpath( $parent ) ) === $parent ) {
                @rmdir( $parent ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged -- An unrelated file can keep a directory nonempty.
            }
        }
        return $ok && wp_delete_file_from_directory( $directory . '/' . $name . '.zip', $directory );
    }
}
