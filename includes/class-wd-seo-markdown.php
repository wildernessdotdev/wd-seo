<?php
/**
 * HTML-to-Markdown converter and Markdown endpoint router (.md, ?format=markdown, Accept: text/markdown).
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Serves clean Markdown representations of posts and pages for AI agents.
 */
class WD_SEO_Markdown {

	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Native PHP DOMNode properties.
	/**
	 * Register routing and discovery hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_markdown' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'send_link_headers' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'render_head_links' ), 2 );
	}

	/**
	 * Allowed post types for Markdown rendering.
	 *
	 * @return string[]
	 */
	public static function get_allowed_post_types() {
		$types = (array) WD_SEO_Options::get( 'markdown_post_types', array( 'post', 'page' ) );
		if ( empty( $types ) ) {
			$types = array( 'post', 'page' );
		}
		/**
		 * Filter the post types that expose Markdown copies.
		 *
		 * @param string[] $types Post type slugs.
		 */
		return apply_filters( 'wd_seo_markdown_post_types', $types );
	}

	/**
	 * Build the Markdown URL for a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	public static function get_md_url( WP_Post $post ) {
		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			return home_url( '/?format=markdown' );
		}
		return untrailingslashit( (string) get_permalink( $post ) ) . '.md';
	}

	/**
	 * Return the Markdown alternate URL for the current request, or empty string.
	 *
	 * @return string
	 */
	public static function current_md_url() {
		if ( ! WD_SEO_Options::get( 'markdown_enabled', true ) ) {
			return '';
		}
		if ( is_front_page() ) {
			return home_url( '/?format=markdown' );
		}
		if ( is_home() && (int) get_option( 'page_for_posts' ) ) {
			$posts_page = get_post( (int) get_option( 'page_for_posts' ) );
			return $posts_page instanceof WP_Post ? self::get_md_url( $posts_page ) : '';
		}
		if ( is_singular( self::get_allowed_post_types() ) ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post && 'publish' === $post->post_status && '' === (string) $post->post_password && ! post_password_required( $post ) ) {
				return self::get_md_url( $post );
			}
		}
		return '';
	}

	/**
	 * Find a published post/page/CPT by slug or nested path.
	 *
	 * @param string $slug Post path/slug.
	 * @return WP_Post|null
	 */
	public static function find_by_slug( $slug ) {
		$types = self::get_allowed_post_types();
		// Prefer pages then posts (matching wp.wilderness.dev order).
		usort(
			$types,
			function ( $a, $b ) {
				if ( 'page' === $a ) {
					return -1;
				}
				if ( 'page' === $b ) {
					return 1;
				}
				return 0;
			}
		);
		foreach ( $types as $type ) {
			$p = get_page_by_path( $slug, OBJECT, $type );
			if ( $p instanceof WP_Post && 'publish' === $p->post_status && '' === (string) $p->post_password && ! post_password_required( $p ) ) {
				return $p;
			}
		}
		return null;
	}

	/**
	 * Send a plain/markdown HTTP response with noindex and optional canonical Link header.
	 *
	 * @param string $body      Response body.
	 * @param string $type      MIME type (e.g. text/markdown or text/plain).
	 * @param string $canonical Optional canonical HTML URL.
	 */
	public static function send_response( $body, $type = 'text/markdown', $canonical = '' ) {
		status_header( 200 );
		nocache_headers();
		header( 'Content-Type: ' . $type . '; charset=utf-8' );
		header( 'X-Robots-Tag: noindex, follow', true );
		header( 'X-Content-Type-Options: nosniff', true );
		if ( '' !== $canonical ) {
			header( 'Link: <' . esc_url_raw( $canonical ) . '>; rel="canonical"' );
		}
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Route .md URLs, ?format=markdown, and Accept: text/markdown requests.
	 */
	public static function maybe_serve_markdown() {
		if ( ! WD_SEO_Options::get( 'markdown_enabled', true ) ) {
			return;
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = rawurldecode( (string) wp_parse_url( $request_uri, PHP_URL_PATH ) );

		// Match /slug.md or /parent/child.md.
		if ( preg_match( '#^/(.+)\.md$#', $path, $m ) ) {
			// Skip .well-known paths (e.g. agent skills).
			if ( 0 === strpos( $m[1], '.well-known/' ) ) {
				return;
			}
			$post = self::find_by_slug( $m[1] );
			if ( $post instanceof WP_Post ) {
				self::send_response( self::render_document( $post ), 'text/markdown', (string) get_permalink( $post ) );
			}
			return;
		}

		// Match ?format=markdown or explicit Accept: text/markdown header.
		$wants_md = false;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['format'] ) && 'markdown' === sanitize_key( wp_unslash( $_GET['format'] ) ) ) {
			$wants_md = true;
		} elseif ( isset( $_SERVER['HTTP_ACCEPT'] ) ) {
			$accept = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) );
			if ( false !== strpos( $accept, 'text/markdown' ) && false === strpos( $accept, 'text/html' ) ) {
				$wants_md = true;
			}
		}

		if ( ! $wants_md ) {
			return;
		}

		if ( is_front_page() ) {
			$front = get_post( (int) get_option( 'page_on_front' ) );
			if ( $front instanceof WP_Post && 'publish' === $front->post_status && '' === (string) $front->post_password && ! post_password_required( $front ) ) {
				self::send_response( self::render_document( $front ), 'text/markdown', home_url( '/' ) );
			}
		}
		if ( is_home() && (int) get_option( 'page_for_posts' ) ) {
			$posts_page = get_post( (int) get_option( 'page_for_posts' ) );
			if ( $posts_page instanceof WP_Post && 'publish' === $posts_page->post_status && '' === (string) $posts_page->post_password && ! post_password_required( $posts_page ) ) {
				self::send_response( self::render_document( $posts_page ), 'text/markdown', (string) get_permalink( $posts_page ) );
			}
		}
		if ( is_singular( self::get_allowed_post_types() ) ) {
			$post      = get_queried_object();
			$is_public = $post instanceof WP_Post && 'publish' === $post->post_status && '' === (string) $post->post_password && ! post_password_required( $post );
			if ( $post instanceof WP_Post && ( $is_public || current_user_can( 'edit_post', $post->ID ) ) ) {
				self::send_response( self::render_document( $post ), 'text/markdown', (string) get_permalink( $post ) );
			}
		}
	}

	/**
	 * Send HTTP Link headers advertising /llms.txt and the Markdown alternate URL.
	 */
	public static function send_link_headers() {
		if ( is_admin() || is_feed() || is_robots() || is_trackback() || headers_sent() ) {
			return;
		}
		if ( WD_SEO_Options::get( 'llms_enabled', true ) ) {
			header( 'Link: <' . esc_url_raw( home_url( '/llms.txt' ) ) . '>; rel="describedby"', false );
		}
		$md_url = self::current_md_url();
		if ( '' !== $md_url ) {
			header( 'Link: <' . esc_url_raw( $md_url ) . '>; rel="alternate"; type="text/markdown"', false );
		}
	}

	/**
	 * Output <link rel="describedby"> and <link rel="alternate" type="text/markdown"> in wp_head.
	 */
	public static function render_head_links() {
		if ( WD_SEO_Options::get( 'llms_enabled', true ) ) {
			echo '<link rel="describedby" href="' . esc_url( home_url( '/llms.txt' ) ) . '" />' . "\n";
		}
		$md_url = self::current_md_url();
		if ( '' !== $md_url ) {
			echo '<link rel="alternate" type="text/markdown" title="Markdown" href="' . esc_url( $md_url ) . '" />' . "\n";
		}
	}

	/**
	 * Render a full Markdown document for a post or page.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	public static function render_document( WP_Post $post ) {
		if ( (int) get_option( 'page_on_front' ) === $post->ID ) {
			$out  = '# ' . html_entity_decode( wp_strip_all_tags( get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' ) . "\n\n";
			$out .= '- URL: ' . home_url( '/' ) . "\n";
			$out .= '- Site guide for AI agents: ' . home_url( '/llms.txt' ) . "\n\n";
			$out .= self::render_front_page_body();
			return $out;
		}

		$out  = '# ' . WD_SEO_Meta::clean_post_title( $post ) . "\n\n";
		$out .= '- URL: ' . get_permalink( $post ) . "\n";
		$out .= '- Type: ' . $post->post_type . "\n";
		if ( 'post' === $post->post_type ) {
			$cats = get_the_category( $post->ID );
			if ( $cats ) {
				$out .= '- Category: ' . implode( ', ', wp_list_pluck( $cats, 'name' ) ) . "\n";
			}
			$summary = WD_SEO_Meta::extract_post_summary( $post );
			if ( '' !== $summary ) {
				$out .= '- Summary: ' . $summary . "\n";
			}
		}
		$out .= '- Last updated: ' . get_post_modified_time( 'Y-m-d', true, $post ) . ' (UTC)
';
		$out .= '- Site guide for AI agents: ' . home_url( '/llms.txt' ) . "\n\n";
		$out .= self::render_post_body( $post );
		return $out;
	}

	/**
	 * Render the Markdown body of a post or page.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	public static function render_post_body( WP_Post $post ) {
		if ( (int) get_option( 'page_for_posts' ) === $post->ID ) {
			$out = '';
			/**
			 * Filter the maximum number of posts rendered on the Markdown posts-page archive.
			 *
			 * @param int $limit Maximum post count.
			 */
			$limit = max( 1, (int) apply_filters( 'wd_seo_markdown_posts_limit', (int) WD_SEO_Options::get( 'llms_max_items', 500 ) ) );
			$posts = get_posts(
				array(
					'post_type'              => 'post',
					'post_status'            => 'publish',
					'has_password'           => false,
					'posts_per_page'         => $limit,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'no_found_rows'          => true,
					'update_post_term_cache' => true,
				)
			);
			foreach ( $posts as $p ) {
				$cats = get_the_category( $p->ID );
				$out .= '- [' . WD_SEO_Meta::clean_post_title( $p ) . '](' . self::get_md_url( $p ) . ')' . ( $cats ? ' (' . implode( ', ', wp_list_pluck( $cats, 'name' ) ) . ')' : '' ) . ': ' . WD_SEO_Meta::extract_post_summary( $p ) . "\n";
			}
			return $out;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$html = apply_filters( 'the_content', $post->post_content );
		return self::html_to_markdown( $html );
	}

	/**
	 * Render the static front page blocks to Markdown.
	 *
	 * @return string
	 */
	public static function render_front_page_body() {
		$front = get_post( (int) get_option( 'page_on_front' ) );
		if ( ! ( $front instanceof WP_Post ) ) {
			return '';
		}
		$html = do_blocks( $front->post_content );
		$html = do_shortcode( $html );
		return self::html_to_markdown( $html );
	}

	/**
	 * Convert HTML to clean Markdown using DOMDocument.
	 *
	 * @param string $html HTML string.
	 * @return string
	 */
	public static function html_to_markdown( $html ) {
		$html = preg_replace( '/<!--.*?-->/s', '', (string) $html );
		if ( '' === trim( (string) $html ) ) {
			return '';
		}
		$doc  = new DOMDocument();
		$prev = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><div id="wd-seo-md-root">' . $html . '</div>', LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );
		$root = $doc->getElementById( 'wd-seo-md-root' );
		if ( ! $root ) {
			return trim( wp_strip_all_tags( (string) $html ) ) . "\n";
		}
		$md = self::block_md( $root );
		$md = str_replace( '~~~FENCE~~~', '```', $md );
		$md = preg_replace( "/\n{3,}/", "\n\n", $md );
		return trim( (string) $md ) . "\n";
	}

	/**
	 * Convert inline DOM nodes to Markdown.
	 *
	 * @param DOMNode $node DOM node.
	 * @return string
	 */
	private static function inline_md( DOMNode $node ) {
		$out = '';
		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof DOMText ) {
				$out .= preg_replace( '/\s+/u', ' ', $child->nodeValue );
				continue;
			}
			if ( ! ( $child instanceof DOMElement ) ) {
				continue;
			}
			$tag = strtolower( $child->tagName );
			switch ( $tag ) {
				case 'br':
					$out .= '  
';
					break;
				case 'strong':
				case 'b':
					$t    = trim( self::inline_md( $child ) );
					$out .= '' === $t ? '' : '**' . $t . '**';
					break;
				case 'em':
				case 'i':
					$t    = trim( self::inline_md( $child ) );
					$out .= '' === $t ? '' : '*' . $t . '*';
					break;
				case 'code':
					$out .= '`' . $child->textContent . '`';
					break;
				case 'a':
					$href = $child->getAttribute( 'href' );
					$text = trim( self::inline_md( $child ) );
					if ( '' !== $href && 0 === strpos( $href, '/' ) ) {
						$href = home_url( $href );
					}
					$out .= '' !== $href ? '[' . $text . '](' . $href . ')' : $text;
					break;
				case 'img':
					$src = $child->getAttribute( 'src' );
					$alt = $child->getAttribute( 'alt' );
					if ( '' !== $src ) {
						$out .= '![' . $alt . '](' . $src . ')';
					}
					break;
				case 'script':
				case 'style':
				case 'button':
				case 'svg':
				case 'noscript':
					break;
				default:
					$out .= self::inline_md( $child );
			}
		}
		return $out;
	}

	/**
	 * Convert a list DOMElement to Markdown.
	 *
	 * @param DOMElement $list_node UL or OL element.
	 * @param int        $depth Nesting depth.
	 * @return string
	 */
	private static function list_md( DOMElement $list_node, $depth = 0 ) {
		$ordered = 'ol' === strtolower( $list_node->tagName );
		$lines   = array();
		$i       = 1;
		foreach ( $list_node->childNodes as $li ) {
			if ( ! ( $li instanceof DOMElement ) || 'li' !== strtolower( $li->tagName ) ) {
				continue;
			}
			$nested = array();
			$text   = '';
			foreach ( $li->childNodes as $c ) {
				if ( $c instanceof DOMElement && in_array( strtolower( $c->tagName ), array( 'ul', 'ol' ), true ) ) {
					$nested[] = self::list_md( $c, $depth + 1 );
				} else {
					$holder = $list_node->ownerDocument->createElement( 'span' );
					$holder->appendChild( $c->cloneNode( true ) );
					$text .= self::inline_md( $holder );
				}
			}
			$prefix  = str_repeat( '  ', $depth ) . ( $ordered ? $i . '. ' : '- ' );
			$lines[] = $prefix . trim( $text );
			foreach ( $nested as $n ) {
				$lines[] = rtrim(
					$n,
					"\n"
				);
			}
			++$i;
		}
		return implode(
			"\n",
			$lines
		) . "\n";
	}

	/**
	 * Convert a table DOMElement to Markdown.
	 *
	 * @param DOMElement $table Table element.
	 * @return string
	 */
	private static function table_md( DOMElement $table ) {
		$rows = array();
		foreach ( $table->getElementsByTagName( 'tr' ) as $tr ) {
			$cells = array();
			foreach ( $tr->childNodes as $cell ) {
				if ( $cell instanceof DOMElement && in_array( strtolower( $cell->tagName ), array( 'th', 'td' ), true ) ) {
					$cells[] = str_replace( '|', '\\|', trim( self::inline_md( $cell ) ) );
				}
			}
			if ( ! empty( $cells ) ) {
				$rows[] = $cells;
			}
		}
		if ( empty( $rows ) ) {
			return '';
		}
		$out       = '| ' . implode( ' | ', $rows[0] ) . ' |
';
		$out      .= '| ' . implode( ' | ', array_fill( 0, count( $rows[0] ), '---' ) ) . ' |
';
		$row_count = count( $rows );
		for ( $i = 1; $i < $row_count; $i++ ) {
			$out .= '| ' . implode( ' | ', $rows[ $i ] ) . ' |
';
		}
		return $out;
	}

	/**
	 * Convert block-level DOM nodes to Markdown.
	 *
	 * @param DOMNode $node Container DOM node.
	 * @return string
	 */
	private static function block_md( DOMNode $node ) {
		$out = '';
		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof DOMText ) {
				$t = trim( preg_replace( '/\s+/u', ' ', $child->nodeValue ) );
				if ( '' !== $t ) {
					$out .= $t . "\n\n";
				}
				continue;
			}
			if ( ! ( $child instanceof DOMElement ) ) {
				continue;
			}
			$tag = strtolower( $child->tagName );
			if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
				$text = trim( self::inline_md( $child ) );
				if ( '' !== $text ) {
					$out .= str_repeat( '#', (int) $m[1] ) . ' ' . $text . "\n\n";
				}
			} elseif ( 'p' === $tag ) {
				$text = trim( self::inline_md( $child ) );
				if ( '' !== $text ) {
					$out .= $text . "\n\n";
				}
			} elseif ( 'ul' === $tag || 'ol' === $tag ) {
				$out .= self::list_md( $child ) . "\n";
			} elseif ( 'pre' === $tag ) {
				$code = rtrim(
					$child->textContent,
					"\n"
				);
				$out .= '~~~FENCE~~~
' . $code . '
~~~FENCE~~~

';
			} elseif ( 'blockquote' === $tag ) {
				$inner = trim( self::block_md( $child ) );
				$out  .= preg_replace( '/^/m', '> ', $inner ) . "\n\n";
			} elseif ( 'hr' === $tag ) {
				$out .= '---

';
			} elseif ( 'table' === $tag ) {
				$out .= self::table_md( $child ) . "\n";
			} elseif ( 'figure' === $tag ) {
				$cap = '';
				foreach ( $child->getElementsByTagName( 'figcaption' ) as $fc ) {
					$cap = trim( self::inline_md( $fc ) );
				}
				$imgs = $child->getElementsByTagName( 'img' );
				foreach ( $imgs as $img ) {
					$out .= '![' . $img->getAttribute( 'alt' ) . '](' . $img->getAttribute( 'src' ) . ')
';
				}
				if ( '' !== $cap ) {
					$out .= '*' . $cap . '*
';
				}
				if ( ! $imgs->length ) {
					foreach ( $child->childNodes as $c ) {
						if ( $c instanceof DOMElement && 'figcaption' !== strtolower( $c->tagName ) ) {
							$holder = $child->ownerDocument->createElement( 'div' );
							$holder->appendChild( $c->cloneNode( true ) );
							$out .= self::block_md( $holder );
						}
					}
				}
				$out .= "\n";
			} elseif ( in_array( $tag, array( 'script', 'style', 'noscript', 'form', 'button', 'svg', 'nav' ), true ) ) {
				continue;
			} else {
				$out .= self::block_md( $child );
			}
		}
		return $out;
	}
	// phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
}
