<?php
/**
 * Markdown representations of docs.
 *
 * @package docspress
 */

use DocsPressVendor\HTMLToMarkdown\Converter\TableConverter;
use DocsPressVendor\HTMLToMarkdown\Converter\TextConverter;
use DocsPressVendor\HTMLToMarkdown\ElementInterface;
use DocsPressVendor\HTMLToMarkdown\HtmlConverter;
use MarkdownAlternate\PostTypeSupport;

defined( 'ABSPATH' ) || exit;

/**
 * Serve the public, machine-readable variants of the help center.
 */
class DocsPress_Markdown {
    private const PERMALINK_EXTENSIONS = array( '.html', '.htm', '.php', '.aspx', '.asp' );

    /**
     * Whether WordPress resolved the requested .md path to a docs post.
     *
     * @var bool
     */
    private static $markdown_path = false;

    /**
     * Register the routes without changing existing permalink rules.
     */
    public static function init() {
        spl_autoload_register( array( self::class, 'load_converter' ) );
        add_action( 'parse_request', array( self::class, 'parse_markdown_path' ), 9 );
        add_filter( 'wp_headers', array( self::class, 'vary_on_accept' ) );
        add_filter( 'redirect_canonical', array( self::class, 'canonical_redirect' ) );
        add_action( 'template_redirect', array( self::class, 'serve' ), 14 );
        add_action( 'wp_head', array( self::class, 'discovery_link' ), 5 );
        add_filter( 'markdown_alternate_supported_post_types', array( self::class, 'alternate_post_types' ), PHP_INT_MAX );
    }

    /**
     * Load only our private copy of the Composer dependency.
     *
     * @param string $class_name Requested class.
     */
    public static function load_converter( $class_name ) {
        $prefix = 'DocsPressVendor\\HTMLToMarkdown\\';
        if ( ! str_starts_with( $class_name, $prefix ) ) {
            return;
        }

        $relative = substr( $class_name, strlen( $prefix ) );
        $file     = __DIR__ . '/vendor/' . str_replace( '\\', '/', $relative ) . '.php';
        if ( false === strpbrk( $relative, './' ) && is_file( $file ) ) {
            require $file;
        }
    }

    /**
     * Keep caches from reusing article HTML for Markdown requests.
     *
     * @param string[] $headers Response headers.
     * @return string[]
     */
    public static function vary_on_accept( $headers ) {
        if ( in_array( self::request_method(), array( 'get', 'head' ), true ) && is_singular( 'docs' ) && ! is_feed() && ! is_embed() && ! is_trackback()
            && ! is_preview() && self::is_public( get_queried_object() ) ) {
            $vary = array();
            foreach ( $headers as $name => $value ) {
                if ( 'vary' !== strtolower( $name ) ) {
                    continue;
                }

                foreach ( array_map( 'trim', explode( ',', $value ) ) as $token ) {
                    if ( '' !== $token ) {
                        $vary[ strtolower( $token ) ] ??= $token;
                    }
                }
                unset( $headers[ $name ] );
            }
            $vary['accept'] ??= 'Accept';
            $headers['Vary'] = implode( ', ', $vary );
        }

        return $headers;
    }

    /**
     * Whether a docs post can be served to anyone.
     *
     * @param WP_Post|null $post Candidate post.
     * @return bool
     */
    public static function is_public( $post ) {
        return $post && 'docs' === $post->post_type && 'publish' === $post->post_status && '' === $post->post_password
            && DocsPress_Single_Documentation::readable_ancestors( $post, true );
    }

    /**
     * Whether the active provider offers Markdown for this article.
     *
     * @param WP_Post|null $post Candidate post.
     * @return bool
     */
    public static function is_available( $post ) {
        return self::is_public( $post ) && (
            ! defined( 'MARKDOWN_ALTERNATE_FILE' ) ||
            ! is_callable( array( PostTypeSupport::class, 'should_skip_noindexed' ) ) ||
            ! PostTypeSupport::should_skip_noindexed( $post )
        );
    }

    /**
     * URL of the explicit Markdown representation.
     *
     * @param WP_Post $post Article.
     * @return string
     */
    public static function url( $post ) {
        global $wp_rewrite;

        $permalink = get_permalink( $post );
        if ( ! $wp_rewrite->using_permalinks() ) {
            return add_query_arg( 'format', 'markdown', $permalink );
        }

        $length = strcspn( $permalink, '?#' );
        $url    = untrailingslashit( substr( $permalink, 0, $length ) );
        foreach ( self::PERMALINK_EXTENSIONS as $extension ) {
            if ( str_ends_with( strtolower( $url ), $extension ) ) {
                $url = substr( $url, 0, -strlen( $extension ) );
                break;
            }
        }

        return $url . '.md' . substr( $permalink, $length );
    }

    /**
     * Resolve a .md URL to the normal WordPress article query.
     *
     * @param WP $wp Current WordPress request.
     */
    public static function parse_markdown_path( $wp ) {
        self::$markdown_path = false;
        if ( ! str_ends_with( $wp->request, '.md' ) || ! in_array( self::request_method(), array( 'get', 'head' ), true ) ) {
            return;
        }

        $path = substr( $wp->request, 0, -3 );
        foreach ( array_merge( array( '' ), self::PERMALINK_EXTENSIONS ) as $extension ) {
            $id   = url_to_postid( home_url( '/' . $path . $extension ) );
            $post = $id ? get_post( $id ) : null;
            if ( ! $post || 'docs' !== $post->post_type ) {
                continue;
            }

            $home_path     = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
            $markdown_path = wp_parse_url( self::url( $post ), PHP_URL_PATH );
            if ( rawurldecode( $home_path . '/' . $wp->request ) !== rawurldecode( (string) $markdown_path ) ) {
                continue;
            }

            self::$markdown_path = true;
            $wp->query_vars      = array(
                'post_type' => 'docs',
                'p'         => $id,
            );

            if ( defined( 'MARKDOWN_ALTERNATE_FILE' ) ) {
                // Markdown Alternate uses this query var to serve the post resolved by WordPress.
                $wp->query_vars['markdown_request'] = '1';
            }
            return;
        }
    }

    /**
     * Keep a resolved .md URL from being redirected to its HTML permalink.
     *
     * @param string|false $redirect Canonical redirect URL.
     * @return string|false
     */
    public static function canonical_redirect( $redirect ) {
        return self::$markdown_path ? false : $redirect;
    }

    /**
     * Let Markdown Alternate serve public docs through its post-type hook.
     *
     * @param string[] $types Markdown Alternate's supported post types.
     * @return string[]
     */
    public static function alternate_post_types( $types ) {
        global $wp_rewrite;

        if ( ! did_action( 'wp' ) || ! is_singular( 'docs' ) ) {
            return $types;
        }

        if ( is_preview() || ! self::is_public( get_queried_object() ) || ( doing_action( 'wp_head' ) && ! $wp_rewrite->using_permalinks() ) ) {
            return array_diff( $types, array( 'docs' ) );
        }

        if ( ! in_array( 'docs', $types, true ) ) {
            $types[] = 'docs';
        }
        return $types;
    }

    /**
     * Publish the Markdown URL in the HTML article head.
     */
    public static function discovery_link() {
        global $wp_rewrite;

        if ( ! class_exists( DOMDocument::class ) || ! is_singular( 'docs' ) || is_preview() ) {
            return;
        }
        if ( defined( 'MARKDOWN_ALTERNATE_FILE' ) && $wp_rewrite->using_permalinks() ) {
            return;
        }

        $post = get_queried_object();
        if ( self::is_available( $post ) ) {
            printf( '<link rel="alternate" type="text/markdown" href="%s" />' . "\n", esc_url( self::url( $post ) ) );
        }
    }

    /**
     * Render a doc that the caller has already checked permission to read.
     *
     * @param WP_Post $post Article.
     * @return string
     */
    public static function render( $post ) {
        $converter = self::converter(
            array(
                'header_style' => 'atx',
                'strip_tags'   => true,
                'remove_nodes' => 'script style noscript form button svg iframe',
            )
        );
        $converter->getEnvironment()->addConverter( new TableConverter() );

        $previous        = $GLOBALS['post'] ?? null;
        $GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        setup_postdata( $post );

        try {
            // Render the complete article, including content after a More or Page Break block.
            $content = apply_filters( 'the_content', $post->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        } finally {
            $GLOBALS['post'] = $previous; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
            if ( $previous instanceof WP_Post ) {
                setup_postdata( $previous );
            }
        }

        $lead     = has_excerpt( $post ) ? '<p>' . esc_html( $post->post_excerpt ) . '</p>' : '';
        $context  = DocsPress_Help_Center::context_for_post( $post->ID );
        $children = DocsPress_Help_Center_View::children( $context, true );
        $html     = new WP_HTML_Tag_Processor( $lead . $content . $children );
        $base     = get_permalink( $post );
        while ( $html->next_tag() ) {
            $attribute = array(
                'A'   => 'href',
                'IMG' => 'src',
            )[ $html->get_tag() ] ?? null;
            $link      = $attribute ? $html->get_attribute( $attribute ) : null;
            if ( is_string( $link ) && '' !== $link ) {
                $absolute = str_starts_with( $link, '#' ) ? explode( '#', $base, 2 )[0] . $link : WP_Http::make_absolute_url( $link, $base );
                // WordPress preserves existing entities when escaping URL attributes.
                $html->set_attribute( $attribute, str_replace( '&', '&amp;', $absolute ) );
            }
        }

        return $converter->convert( '<h1>' . esc_html( $post->post_title ) . '</h1>' . $html->get_updated_html() ) . "\n";
    }

    /**
     * Configure text conversion before the library assembles Markdown blocks.
     *
     * @param array $options Converter options.
     * @return HtmlConverter
     */
    private static function converter( $options ) {
        $converter = new HtmlConverter( $options );
        $converter->getEnvironment()->addConverter(
            new class() extends TextConverter {
                /**
                 * Replace HTML encoding in prose with Markdown escapes where needed.
                 *
                 * @param ElementInterface $element Text node.
                 * @return string
                 */
                public function convert( ElementInterface $element ): string {
                    $next             = $element->getNext();
                    $continues_inline = $next && ! $next->isBlock() && ! $next->isWhitespace() && 'br' !== $next->getTagName();
                    $text             = parent::convert( $element );
                    $text             = preg_replace( '/^( *)&gt;/', '$1\\>', $text );

                    // League removes literal doctype declarations in its final sanitization.
                    $text = preg_replace( $continues_inline ? '/&lt;(?=[^!])/' : '/&lt;(?!\!)/', '\\<', $text );
                    $text = str_replace( '&gt;', '>', $text );

                    // League recognizes autolink labels by decoding entities, but cannot undo a Markdown ampersand escape.
                    $escaped_ampersand = $element->isDescendantOf( 'a' ) ? '&amp;' : '\\&';
                    $partial_entity    = $continues_inline ? '|[#a-z0-9]*$' : '';

                    return preg_replace_callback(
                        '/&amp;((?:#[0-9]+|#x[0-9a-f]+|[a-z][a-z0-9]*);' . $partial_entity . ')?/i',
                        static fn( $matches ) => isset( $matches[1] ) ? $escaped_ampersand . $matches[1] : '&',
                        $text
                    );
                }
            }
        );

        return $converter;
    }

    /**
     * Check whether Markdown was explicitly accepted at least as strongly as HTML.
     *
     * @param string $accept Accept header.
     * @return bool
     */
    public static function accepts_markdown( $accept ) {
        $quality = array();
        foreach ( explode( ',', strtolower( $accept ) ) as $range ) {
            $parts   = array_map( 'trim', explode( ';', $range ) );
            $mime    = array_shift( $parts );
            $charset = '';
            $q       = 1.0;
            foreach ( $parts as $parameter ) {
                if ( preg_match( '/^q\s*=\s*(.*)$/', $parameter, $match ) ) {
                    $q = preg_match( '/^(?:0(?:\.\d{0,3})?|1(?:\.0{0,3})?)$/D', $match[1] ) ? (float) $match[1] : 0.0;
                    break;
                }
                if ( preg_match( '/^charset\s*=\s*"?([a-z0-9._-]+)"?$/D', $parameter, $match ) ) {
                    $charset = $match[1];
                } elseif ( '' !== $parameter ) {
                    continue 2;
                }
            }
            $quality[ $mime ][ $charset ] = max( $q, $quality[ $mime ][ $charset ] ?? 0 );
        }

        $markdown_quality = $quality['text/markdown']['utf-8'] ?? $quality['text/markdown'][''] ?? 0;
        $html_charset     = strtolower( get_bloginfo( 'charset' ) );
        $html_quality     = 0;
        foreach ( array( 'text/html', 'text/*', '*/*' ) as $mime ) {
            $matched = $quality[ $mime ][ $html_charset ] ?? $quality[ $mime ][''] ?? null;
            if ( null !== $matched ) {
                $html_quality = $matched;
                break;
            }
        }

        return $markdown_quality > 0 && $markdown_quality >= $html_quality;
    }

    /**
     * Serve a docs Markdown request or negotiate its canonical variant.
     */
    public static function serve() {
        global $wp_rewrite;

        $method = self::request_method();
        if ( ! in_array( $method, array( 'get', 'head' ), true ) || ( ! self::$markdown_path && ( ! is_singular( 'docs' ) || is_feed() || is_embed() || is_trackback() ) ) ) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Only the literal selector can change this read-only response.
        $explicit = self::$markdown_path || 'markdown' === ( $_GET['format'] ?? '' );
        $post     = get_queried_object();

        if ( ! $post instanceof WP_Post || ! self::is_public( $post ) || is_preview() ) {
            if ( $explicit ) {
                status_header( 404 );
                nocache_headers();
                exit;
            }
            return;
        }

        if ( ! class_exists( DOMDocument::class ) || ( defined( 'MARKDOWN_ALTERNATE_FILE' ) && ( $explicit || $wp_rewrite->using_permalinks() ) ) ) {
            return;
        }

        $accept = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ?? '' ) );
        if ( ! $explicit && ( ! self::accepts_markdown( $accept ) || ( defined( 'MARKDOWN_ALTERNATE_FILE' ) && ! self::is_available( $post ) ) ) ) {
            return;
        }

        nocache_headers();
        if ( ! defined( 'DONOTCACHEPAGE' ) ) {
            define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Page caches read this constant.
        }

        if ( ! $explicit ) {
            if ( wp_safe_redirect( self::url( $post ), 303, 'DocsPress' ) ) {
                exit;
            }
            return;
        }

        $markdown = self::render( $post );
        status_header( 200 );
        header( 'Content-Type: text/markdown; charset=UTF-8' );
        header( 'Link: <' . esc_url_raw( get_permalink( $post ) ) . '>; rel="canonical"', false );
        header( 'X-Content-Type-Options: nosniff' );
        header( 'X-Markdown-Tokens: ' . (int) ( strlen( $markdown ) / 4 ) );
        if ( 'get' === $method ) {
            echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This is a plain-text response.
        }
        exit;
    }

    /**
     * HTTP request method.
     *
     * @return string
     */
    private static function request_method() {
        return sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
    }
}
