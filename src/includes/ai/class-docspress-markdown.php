<?php
/**
 * Markdown representations and documentation indexes.
 *
 * @package docspress
 */

use DocsPressVendor\HTMLToMarkdown\Converter\TableConverter;
use DocsPressVendor\HTMLToMarkdown\Converter\TextConverter;
use DocsPressVendor\HTMLToMarkdown\ElementInterface;
use DocsPressVendor\HTMLToMarkdown\HtmlConverter;

defined( 'ABSPATH' ) || exit;

/**
 * Serve the public, machine-readable variants of the help center.
 */
class DocsPress_Markdown {
    private const FORMAT = 'docspress_format';

    /**
     * Register the routes without changing existing permalink rules.
     */
    public static function init() {
        spl_autoload_register( array( self::class, 'load_converter' ) );
        add_filter( 'query_vars', array( self::class, 'query_vars' ) );
        add_action( 'template_redirect', array( self::class, 'serve' ), 0 );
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
     * Expose the explicit representation selector to WP_Query.
     *
     * @param string[] $vars Public query variables.
     * @return string[]
     */
    public static function query_vars( $vars ) {
        $vars[] = self::FORMAT;
        return $vars;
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
     * URL of the explicit Markdown representation.
     *
     * @param WP_Post $post Article.
     * @return string
     */
    public static function url( $post ) {
        return add_query_arg( self::FORMAT, 'markdown', get_permalink( $post ) );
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
     * Resolve llms.txt paths relative to the site's public home URL.
     *
     * @return int|null|false Documentation ID, null for the site, or false for an ordinary request.
     */
    private static function index_target() {
        if ( 'llms' === get_query_var( self::FORMAT ) && is_singular( 'docs' ) ) {
            return get_queried_object_id();
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Read only the URL path and match our public routes.
        $path = wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH );
        if ( ! is_string( $path ) || ! str_ends_with( $path, '/llms.txt' ) ) {
            return false;
        }

        $home_path = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) );
        if ( $home_path . '/llms.txt' === $path ) {
            return null;
        }

        if ( ! str_starts_with( $path, $home_path . '/' ) ) {
            return false;
        }

        $documentation_path = substr( $path, strlen( $home_path ), -strlen( 'llms.txt' ) );
        $documentation_id   = url_to_postid( home_url( $documentation_path ) );
        return $documentation_id > 0 ? $documentation_id : false;
    }

    /**
     * Build a Markdown list of public docs, optionally scoped to a documentation.
     *
     * @param WP_Post|null $documentation Documentation, or null for the site.
     * @return string
     */
    private static function index( $documentation ) {
        $title = $documentation ? $documentation->post_title : get_bloginfo( 'name' );
        $tree  = DocsPress_Help_Center::get_tree();
        $ids   = array();
        $stack = $documentation ? array( $documentation->ID ) : array_reverse( DocsPress_Help_Center::get_documentation_ids() );

        while ( $stack ) {
            $id  = array_pop( $stack );
            $row = $tree['rows'][ $id ];
            if ( 'docs' === $row->post_type ) {
                if ( 'publish' === $row->post_status ) {
                    $ids[] = $id;
                    array_push( $stack, ...array_reverse( $tree['children'][ $id ] ?? array() ) );
                }
            } elseif ( 'shared' === get_post_meta( $id, DocsPress_Collection_Items::KIND_META, true ) ) {
                $ids[] = (int) get_post_meta( $id, DocsPress_Collection_Items::ARTICLE_META, true );
            }
        }

        if ( ! $documentation ) {
            $ids = array_merge( $ids, array_keys( $tree['rows'] ) );
        }

        $converter = self::converter( array( 'header_style' => 'atx' ) );
        $html      = '<h1>' . esc_html( $title ) . '</h1><h2>Documentation</h2><ul>';

        foreach ( array_unique( $ids ) as $id ) {
            $post = $tree['rows'][ $id ] ?? null;
            if ( self::is_public( $post ) ) {
                $html .= '<li><a href="' . esc_url( self::url( $post ) ) . '">' . esc_html( $post->post_title ) . '</a></li>';
            }
        }
        $html .= '</ul>';
        return $converter->convert( $html ) . "\n";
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
     * Handle only article and documentation index requests.
     */
    public static function serve() {
        $method = sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) );
        if ( ! in_array( $method, array( 'get', 'head' ), true ) || ! class_exists( DOMDocument::class ) ) {
            return;
        }

        $target = self::index_target();
        if ( false !== $target ) {
            $documentation = $target ? get_post( $target ) : null;
            if ( $target && ( ! self::is_public( $documentation ) || ! DocsPress_Help_Center::is_documentation( $documentation ) ) ) {
                self::send( 'text/plain', '', 404 );
            }
            self::send( 'text/plain', 'head' === $method ? '' : self::index( $documentation ) );
        }

        $explicit = 'markdown' === get_query_var( self::FORMAT );
        $home     = DocsPress_Help_Center::is_docs_home() ? DocsPress_Single_Documentation::public_id() : 0;
        if ( ! $explicit && ! $home && ! is_singular( 'docs' ) ) {
            return;
        }

        header( 'Vary: Accept', false );
        $accept = sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ?? '' ) );
        if ( ! $explicit && ! self::accepts_markdown( $accept ) ) {
            return;
        }

        $post = $home ? get_post( $home ) : get_queried_object();
        if ( ! $post instanceof WP_Post || ! self::is_public( $post ) || is_preview() ) {
            self::send( 'text/plain', '', 404 );
        }

        self::send( 'text/markdown', 'head' === $method ? '' : self::render( $post ) );
    }

    /**
     * Send the selected plain-text representation.
     *
     * @param string $type Content type.
     * @param string $body Response body.
     * @param int    $status HTTP status.
     */
    private static function send( $type, $body, $status = 200 ) {
        status_header( $status );
        nocache_headers();
        header( 'Content-Type: ' . $type . '; charset=UTF-8' );
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- This is a plain-text response.
        exit;
    }
}
