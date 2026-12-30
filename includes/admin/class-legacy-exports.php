<?php
/**
 * Retire public files left by the former HTML exporter.
 *
 * @package docspress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Administrator-only cleanup of verified legacy export copies.
 */
final class DocsPress_Legacy_Exports {
	private const PAGE   = 'docspress-legacy-exports';
	private const ACTION = 'docspress_delete_legacy_export';
	private const NOTICE = 'docspress_legacy_exports_present';

	/**
	 * Add the management page and its POST handler.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'delete_export' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Point administrators to the cleanup page, on DocsPress screens only, while public export files remain.
	 */
	public function notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! current_user_can( 'manage_options' ) || ! $screen || ! self::is_docspress_screen( $screen ) ) {
			return;
		}

		$present = get_transient( self::NOTICE );
		if ( false === $present ) {
			$directory = self::directory();
			$entries   = $directory && is_readable( $directory ) ? scandir( $directory ) : array();
			$present   = is_array( $entries ) && array_filter( $entries, static fn ( $file ) => str_ends_with( $file, '.zip' ) ) ? 1 : 0;
			set_transient( self::NOTICE, $present, DAY_IN_SECONDS );
		}
		if ( ! $present ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'DocsPress found HTML exports from version 2.x in your uploads folder. Their public links still work.', 'docspress' ),
			esc_url( admin_url( 'tools.php?page=' . self::PAGE ) ),
			esc_html__( 'Review legacy exports', 'docspress' )
		);
	}

	/**
	 * Whether the current admin screen belongs to DocsPress, except the cleanup page itself.
	 *
	 * @param WP_Screen $screen Current screen.
	 * @return bool
	 */
	private static function is_docspress_screen( $screen ) {
		if ( 'tools_page_' . self::PAGE === $screen->id ) {
			return false;
		}

		return 'docs' === $screen->post_type || 'docs_category' === $screen->taxonomy || str_contains( (string) $screen->id, 'docspress' );
	}

	/**
	 * Register the cleanup under WordPress Tools.
	 */
	public function register_page() {
		add_management_page(
			__( 'DocsPress legacy exports', 'docspress' ),
			__( 'DocsPress legacy exports', 'docspress' ),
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
		if ( ! $directory || ! class_exists( ZipArchive::class ) || ! preg_match( '/^(?:[a-z0-9_-]|%[a-f0-9]{2})*$/D', $name ) || is_link( $file ) || ! is_file( $file ) ) {
			return false;
		}

		$archive = new ZipArchive();
		if ( true !== $archive->open( $file, ZipArchive::RDONLY ) ) {
			return false;
		}

		// Some 2.x archives have only numbered article pages if the index fetch failed.
		for ( $i = 0; $i < $archive->numFiles; ++$i ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
			$entry = $archive->getNameIndex( $i );
			if ( ! $entry || ! preg_match( '/^(?:index|[0-9]+\.[^\/]*)\.html$/D', $entry ) ) {
				continue;
			}
			$page = $archive->getFromIndex( $i, 1024 * 1024 );
			if ( ! $page ) {
				continue;
			}
			if ( preg_match( '~(?:["\']\./[^/"\']+/plugins/(?:docspress|docspress-pro)/|\.docspress-single-feedback,\s*\.docspress-search-form,\s*\.docspress-search-form-result\s*\{)~i', $page ) ) {
				return $archive;
			}
			if ( preg_match( '~<link[^>]*\bid=["\']docspress-css["\']~i', $page ) &&
				preg_match_all( '~\shref=["\']([0-9]+\.[^/"\']*\.html)["\']~i', $page, $links ) ) {
				foreach ( $links[1] as $link ) {
					if ( false !== $archive->locateName( $link ) ) {
						return $archive;
					}
				}
			}
		}
		$archive->close();
		return false;
	}

	/**
	 * List the verified public copies and let the administrator delete one at a time.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$directory = self::directory();
		$entries   = $directory && is_readable( $directory ) ? scandir( $directory ) : array();
		$entries   = is_array( $entries ) ? array_diff( $entries, array( '.', '..' ) ) : array();
		$exports   = array();
		$covered   = array();
		foreach ( $entries as $file ) {
			if ( ! str_ends_with( $file, '.zip' ) ) {
				continue;
			}
			$name    = substr( $file, 0, -4 );
			$archive = self::archive( $directory, $name );
			if ( ! $archive ) {
				continue;
			}

			$exports[]        = $name;
			$covered[ $file ] = true;
			if ( '' !== $name ) {
				$covered[ $name ] = true;
			} else {
				for ( $i = 0; $i < $archive->numFiles; ++$i ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
					$path = $archive->getNameIndex( $i );
					if ( self::relative_entry( $path ) ) {
						$covered[ explode( '/', $path, 2 )[0] ] = true;
					}
				}
			}
			$archive->close();
		}
		$unverified = array_diff( $entries, array_keys( $covered ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Selecting a display-only notice.
		$result = isset( $_GET['result'] ) && is_string( $_GET['result'] ) ? sanitize_key( wp_unslash( $_GET['result'] ) ) : '';
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'DocsPress legacy exports', 'docspress' ); ?></h1>
			<?php if ( 'deleted' === $result ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Legacy export deleted.', 'docspress' ); ?></p></div>
			<?php elseif ( 'failed' === $result ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'The legacy export could not be fully deleted. Compare the ZIP with its unpacked folder in your hosting file manager. Check for changed files or file permissions before trying again.', 'docspress' ); ?></p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Delete a legacy ZIP and its matching unpacked files to retire their public links. Download any copy you want to keep first.', 'docspress' ); ?></p>
			<?php if ( ! $exports ) : ?>
				<p><?php esc_html_e( 'No verified legacy exports found.', 'docspress' ); ?></p>
			<?php else : ?>
				<ul>
					<?php foreach ( $exports as $name ) : ?>
						<li>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
								<input type="hidden" name="export" value="<?php echo esc_attr( $name ); ?>">
								<?php wp_nonce_field( self::ACTION . '_' . $name ); ?>
								<a href="<?php echo esc_url( wp_get_upload_dir()['baseurl'] . '/docspress-export/' . rawurlencode( $name . '.zip' ) ); ?>"><?php echo esc_html( $name . '.zip' ); ?></a>
								<?php submit_button( __( 'Delete legacy export', 'docspress' ), 'secondary', 'submit', false ); ?>
							</form>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
			<?php if ( $unverified ) : ?>
				<p><?php esc_html_e( 'These public files or folders could not be verified. Review them with your hosting file manager.', 'docspress' ); ?></p>
				<ul>
					<?php foreach ( $unverified as $file ) : ?>
						<li><?php echo esc_html( $file ); ?></li>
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
			wp_die( esc_html__( 'You cannot delete legacy exports.', 'docspress' ), '', array( 'response' => 403 ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The nonce and archive name are checked before any file is opened.
		$name = isset( $_POST['export'] ) && is_string( $_POST['export'] ) ? wp_unslash( $_POST['export'] ) : '';
		check_admin_referer( self::ACTION . '_' . $name );
		$result = self::retire( $name ) ? 'deleted' : 'failed';
		delete_transient( self::NOTICE );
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
	 * Check that a ZIP entry stays within its export directory.
	 *
	 * @param string|false $path ZIP entry name.
	 * @return bool
	 */
	private static function relative_entry( $path ) {
		return $path && '/' !== $path[0] && ! validate_file( $path ) && ! preg_match( '~(?:^|/)\.\.?(/|$)|[\\\\:]~', $path );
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

		// The 2.x exporter used the export directory itself when the post slug was empty.
		$root    = '' === $name ? $directory : $directory . '/' . $name;
		$remove  = array();
		$parents = array();
		try {
			for ( $i = 0; $i < $archive->numFiles; ++$i ) { // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
				$entry = $archive->statIndex( $i );
				$path  = $entry['name'] ?? '';
				if ( ! self::relative_entry( $path ) ) {
					continue;
				}

				$file = $root . '/' . rtrim( $path, '/' );
				for ( $parent = dirname( $file ); $parent !== $directory; $parent = dirname( $parent ) ) {
					$parents[ $parent ] = strlen( $parent );
				}
				if ( str_ends_with( $path, '/' ) ) {
					$parents[ $file ] = strlen( $file );
					continue;
				}
				if ( ! file_exists( $file ) && ! is_link( $file ) ) {
					continue;
				}
				if ( ( '' === $name && ! str_contains( $path, '/' ) && str_ends_with( $path, '.zip' ) ) || wp_normalize_path( (string) realpath( $file ) ) !== $file || ! is_file( $file ) || ! is_readable( $file ) || filesize( $file ) !== $entry['size'] ) {
					return false;
				}
				$stream = $archive->getStream( $path );
				if ( false === $stream ) {
					return false;
				}
				$hash  = hash_init( 'sha256' );
				$bytes = hash_update_stream( $hash, $stream, $entry['size'] + 1 );
				fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- ZipArchive returns a read stream.
				if ( $entry['size'] !== $bytes || hash_file( 'sha256', $file ) !== hash_final( $hash ) ) {
					return false;
				}
				$remove[] = $file;
			}
		} finally {
			$archive->close();
		}

		foreach ( $remove as $file ) {
			if ( ! wp_delete_file_from_directory( $file, $root ) ) {
				return false;
			}
		}
		arsort( $parents );
		foreach ( array_keys( $parents ) as $parent ) {
			if ( wp_normalize_path( (string) realpath( $parent ) ) === $parent ) {
				@rmdir( $parent ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.PHP.NoSilencedErrors.Discouraged -- An unrelated file can keep a directory nonempty.
			}
		}
		return wp_delete_file_from_directory( $directory . '/' . $name . '.zip', $directory );
	}
}
