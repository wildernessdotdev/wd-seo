<?php
/**
 * /llms.txt and /llms-full.txt generator, cache manager, and plugin filter hub.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generates and serves /llms.txt and /llms-full.txt with extensible filters for other WD plugins.
 */
class WD_SEO_LLMS {

	const TRANSIENT_LLMS      = 'wd_seo_llms_txt';
	const TRANSIENT_LLMS_FULL = 'wd_seo_llms_full_txt';
	const CACHE_TTL           = 43200; // 12 hours.

	/**
	 * Register routing and cache invalidation hooks.
	 */
	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_serve_llms' ), 0 );
		add_action( 'save_post', array( __CLASS__, 'flush_cache' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush_cache' ) );
		add_action( 'trashed_post', array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Clear cached llms.txt and llms-full.txt transients.
	 */
	public static function flush_cache( $post_id = 0 ) {
		if ( $post_id && ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) ) {
			return;
		}
		delete_transient( self::TRANSIENT_LLMS );
		delete_transient( self::TRANSIENT_LLMS_FULL );
	}

	/**
	 * Determine whether transient caching should be used for llms endpoints.
	 * Automatically enables caching on larger sites (> 100 published posts/pages).
	 *
	 * @return bool
	 */
	private static function should_use_cache() {
		if ( (bool) WD_SEO_Options::get( 'llms_cache_enabled', false ) ) {
			return true;
		}
		$post_counts = wp_count_posts( 'post' );
		$page_counts = wp_count_posts( 'page' );
		$total       = ( isset( $post_counts->publish ) ? (int) $post_counts->publish : 0 )
			+ ( isset( $page_counts->publish ) ? (int) $page_counts->publish : 0 );
		return $total > 100;
	}

	/**
	 * Regenerate and optionally cache both llms.txt and llms-full.txt.
	 *
	 * @return array{llms_bytes:int,llms_full_bytes:int}
	 */
	public static function regenerate() {
		self::flush_cache();
		$llms = self::generate_llms_txt( true );
		$full = self::generate_llms_full_txt( true );
		return array(
			'llms_bytes'      => strlen( $llms ),
			'llms_full_bytes' => strlen( $full ),
		);
	}

	/**
	 * Serve /llms.txt and /llms-full.txt when requested.
	 */
	public static function maybe_serve_llms() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = rawurldecode( (string) wp_parse_url( $request_uri, PHP_URL_PATH ) );

		if ( '/llms.txt' === $path && WD_SEO_Options::get( 'llms_enabled', true ) ) {
			WD_SEO_Markdown::send_response( self::generate_llms_txt(), 'text/plain' );
		}

		if ( '/llms-full.txt' === $path && WD_SEO_Options::get( 'llms_full_enabled', true ) ) {
			WD_SEO_Markdown::send_response( self::generate_llms_full_txt(), 'text/plain' );
		}
	}

	/**
	 * Format a post as a Markdown link line.
	 *
	 * @param WP_Post     $post Post object.
	 * @param string|null $desc Optional custom description.
	 * @return string
	 */
	private static function link_line( WP_Post $post, $desc = null ) {
		$d   = null === $desc ? WD_SEO_Meta::extract_post_summary( $post ) : $desc;
		$url = WD_SEO_Options::get( 'markdown_enabled', true ) ? WD_SEO_Markdown::get_md_url( $post ) : (string) get_permalink( $post );
		return '- [' . WD_SEO_Meta::clean_post_title( $post ) . '](' . $url . ')' . ( '' !== $d ? ': ' . $d : '' ) . "
";
	}

	/**
	 * Query published posts ordered newest-first.
	 *
	 * @return WP_Post[]
	 */
	private static function get_published_posts( $limit = 500 ) {
		return get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => 'publish',
				'posts_per_page'         => max( 1, (int) $limit ),
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
			)
		);
	}

	/**
	 * Query published pages ordered by menu_order then title.
	 *
	 * @param int $limit Maximum pages to return.
	 * @return WP_Post[]
	 */
	private static function get_published_pages( $limit = 500 ) {
		return get_posts(
			array(
				'post_type'              => 'page',
				'post_status'            => 'publish',
				'posts_per_page'         => max( 1, (int) $limit ),
				'orderby'                => array(
					'menu_order' => 'ASC',
					'title'      => 'ASC',
				),
				'no_found_rows'          => true,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => false,
			)
		);
	}

	/**
	 * Generate /llms.txt content.
	 *
	 * @param bool $bypass_cache Force fresh generation.
	 * @return string
	 */
	public static function generate_llms_txt( $bypass_cache = false ) {
		$use_cache = self::should_use_cache();
		if ( $use_cache && ! $bypass_cache ) {
			$cached = get_transient( self::TRANSIENT_LLMS );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$max_items   = max( 1, (int) apply_filters( 'wd_seo_llms_max_items', (int) WD_SEO_Options::get( 'llms_max_items', 500 ) ) );
		$posts       = self::get_published_posts( $max_items );
		$pages       = self::get_published_pages( $max_items );
		$post_counts = wp_count_posts( 'post' );
		$total_posts = isset( $post_counts->publish ) ? (int) $post_counts->publish : count( $posts );
		$blockquote = trim( (string) WD_SEO_Options::get( 'llms_blockquote', '' ) );
		if ( '' === $blockquote ) {
			$blockquote = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' );
		}

		$out = '# ' . get_bloginfo( 'name' ) . "

";
		if ( '' !== $blockquote ) {
			$out .= '> ' . $blockquote . "

";
		}

		$intro = trim( (string) WD_SEO_Options::get( 'llms_intro', '' ) );
		if ( '' !== $intro ) {
			$out .= $intro . "

";
		}

		// Standard "How to read this site as an agent" bullets.
		$intro_links = array();
		if ( WD_SEO_Options::get( 'markdown_enabled', true ) ) {
			$example_slug = ! empty( $posts ) ? $posts[ count( $posts ) - 1 ]->post_name : 'hello-world';
			// Prefer a featured post slug if configured.
			$featured_raw = trim( (string) WD_SEO_Options::get( 'llms_featured_items', '' ) );
			if ( '' !== $featured_raw ) {
				$f_lines = preg_split( '/\r?\n/', $featured_raw );
				foreach ( $f_lines as $fl ) {
					$parts = array_map( 'trim', explode( '|', $fl, 2 ) );
					if ( ! empty( $parts[0] ) && 'start-here' !== $parts[0] ) {
						$example_slug = $parts[0];
						break;
					}
				}
			}
			$intro_links[] = 'Every post and page has a Markdown copy: add `.md` to its URL (for example ' . home_url( '/' . $example_slug . '.md' ) . ') or add `?format=markdown`. Links below point to the Markdown copies.';
		}
		if ( WD_SEO_Options::get( 'llms_full_enabled', true ) ) {
			$intro_links[] = 'The full Markdown text of every page and post is at ' . home_url( '/llms-full.txt' );
		}
		$intro_links[] = 'The WordPress REST API is public and read-only without a login: ' . rest_url( 'wp/v2/posts' ) . ' and ' . rest_url( 'wp/v2/pages' );

		if ( WD_SEO_Options::get( 'sitemap_enabled', true ) ) {
			$sitemap_path  = (string) WD_SEO_Options::get( 'llms_sitemap_path', '/sitemap_index.xml' );
			$intro_links[] = 'Sitemap: ' . home_url( $sitemap_path );
		}
		$intro_links[] = 'RSS feed: ' . home_url( '/feed/' );

		/**
		 * Filter the bullet lines under "How to read this site as an agent" in /llms.txt.
		 *
		 * @param string[] $intro_links Plain bullet strings (without leading "- ").
		 */
		$intro_links = apply_filters( 'wd_seo_llms_intro_links', $intro_links );

		if ( ! empty( $intro_links ) ) {
			$out .= "How to read this site as an agent:

";
			foreach ( $intro_links as $line ) {
				$line = trim( (string) $line );
				if ( '' !== $line ) {
					$out .= '- ' . ltrim( $line, "- 	" ) . "
";
				}
			}
			$out .= "
";
		}

		$listed = array();

		// Optional Featured section.
		$featured_raw     = trim( (string) WD_SEO_Options::get( 'llms_featured_items', '' ) );
		$featured_heading = trim( (string) WD_SEO_Options::get( 'llms_featured_heading', '' ) );
		if ( '' !== $featured_raw ) {
			if ( '' !== $featured_heading ) {
				$out .= $featured_heading . "

";
			}
			foreach ( preg_split( '/\r?\n/', $featured_raw ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				$parts = array_map( 'trim', explode( '|', $line, 2 ) );
				$slug  = $parts[0];
				$desc  = isset( $parts[1] ) && '' !== $parts[1] ? $parts[1] : null;
				$p     = WD_SEO_Markdown::find_by_slug( $slug );
				if ( $p instanceof WP_Post ) {
					if ( null !== $desc ) {
						$desc = str_replace( '%%permalink%%', (string) get_permalink( $p ), $desc );
					}
					$out     .= self::link_line( $p, $desc );
					$listed[] = $p->ID;
				}
			}
		}

		// Posts grouped by configured categories, or flat ## Posts.
		$cat_groups_raw = trim( (string) WD_SEO_Options::get( 'llms_category_groups', '' ) );
		if ( '' !== $cat_groups_raw ) {
			foreach ( preg_split( '/\r?\n/', $cat_groups_raw ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				$parts   = array_map( 'trim', explode( '|', $line, 2 ) );
				$cat     = $parts[0];
				$heading = isset( $parts[1] ) && '' !== $parts[1] ? $parts[1] : '## ' . $cat;
				$lines   = '';
				foreach ( $posts as $p ) {
					if ( in_array( $p->ID, $listed, true ) ) {
						continue;
					}
					if ( has_category( $cat, $p ) ) {
						$lines   .= self::link_line( $p );
						$listed[] = $p->ID;
					}
				}
				if ( '' !== $lines ) {
					$out .= "
" . $heading . "

" . $lines;
				}
			}
			$other = '';
			foreach ( $posts as $p ) {
				if ( ! in_array( $p->ID, $listed, true ) ) {
					$other   .= self::link_line( $p );
					$listed[] = $p->ID;
				}
			}
			if ( '' !== $other ) {
				$out .= "
## Other posts

" . $other;
			}
		} else {
			$post_lines = '';
			foreach ( $posts as $p ) {
				if ( ! in_array( $p->ID, $listed, true ) ) {
					$post_lines .= self::link_line( $p );
					$listed[]    = $p->ID;
				}
			}
			if ( '' !== $post_lines ) {
				$out .= "
## Posts

" . $post_lines;
			}
		}

		// Pages section.
		$page_lines     = '';
		$front_id       = (int) get_option( 'page_on_front' );
		$posts_page_id  = (int) get_option( 'page_for_posts' );
		foreach ( $pages as $p ) {
			if ( in_array( $p->ID, $listed, true ) || $front_id === $p->ID ) {
				continue;
			}
			if ( $posts_page_id === $p->ID ) {
				$url         = WD_SEO_Options::get( 'markdown_enabled', true ) ? WD_SEO_Markdown::get_md_url( $p ) : (string) get_permalink( $p );
				$page_lines .= '- [' . WD_SEO_Meta::clean_post_title( $p ) . '](' . $url . '): the list of all posts.' . "
";
				continue;
			}
			$page_lines .= self::link_line( $p );
		}
		if ( '' !== $page_lines ) {
			$out .= "
## Pages

" . $page_lines;
		}

		/**
		 * Filter structured plugin documentation links to include in /llms.txt.
		 *
		 * Other WD plugins (such as WD Forms) can hook into this filter to register
		 * their documentation or endpoint links:
		 *
		 *   add_filter( 'wd_seo_llms_links', function ( $links ) {
		 *       $links[] = array(
		 *           'title'       => 'WD Forms API',
		 *           'url'         => home_url( '/wd-forms/docs.md' ),
		 *           'description' => 'Submission schema and endpoints.',
		 *           'section'     => 'Forms', // Optional; defaults to "Additional documentation".
		 *       );
		 *       return $links;
		 *   } );
		 *
		 * @param array<int, array{title:string,url:string,description?:string,section?:string}> $links
		 */
		$plugin_links = apply_filters( 'wd_seo_llms_links', array() );
		if ( is_array( $plugin_links ) && ! empty( $plugin_links ) ) {
			$grouped = array();
			foreach ( $plugin_links as $item ) {
				if ( empty( $item['title'] ) || empty( $item['url'] ) ) {
					continue;
				}
				$sec = ! empty( $item['section'] ) ? (string) $item['section'] : 'Additional documentation';
				$line = '- [' . (string) $item['title'] . '](' . (string) $item['url'] . ')';
				if ( ! empty( $item['description'] ) ) {
					$line .= ': ' . (string) $item['description'];
				}
				$grouped[ $sec ][] = $line . "
";
			}
			foreach ( $grouped as $sec => $lines ) {
				$out .= "
## " . $sec . "

" . implode( '', $lines );
			}
		}

		/**
		 * Filter custom raw sections to append to /llms.txt before ## Optional.
		 *
		 * @param array<int, array{heading:string,lines:string[]}> $sections Custom sections.
		 */
		$custom_sections = apply_filters( 'wd_seo_llms_sections', array() );
		if ( is_array( $custom_sections ) ) {
			foreach ( $custom_sections as $section ) {
				if ( empty( $section['heading'] ) || empty( $section['lines'] ) || ! is_array( $section['lines'] ) ) {
					continue;
				}
				$out .= "
" . $section['heading'] . "

" . implode( "
", $section['lines'] ) . "
";
			}
		}

		if ( $total_posts > $max_items ) {
			$out .= "\n_Showing the most recent " . number_format_i18n( $max_items ) . ' of ' . number_format_i18n( $total_posts ) . ' published posts. See ' . home_url( (string) WD_SEO_Options::get( 'llms_sitemap_path', '/sitemap_index.xml' ) ) . ' or ' . rest_url( 'wp/v2/posts' ) . " for the complete archive._\n";
		}

		// Optional section.
		$optional_raw = trim( (string) WD_SEO_Options::get( 'llms_optional_links', '' ) );
		if ( '' !== $optional_raw ) {
			$out .= "
## Optional

";
			foreach ( preg_split( '/\r?\n/', $optional_raw ) as $line ) {
				$line = trim( $line );
				if ( '' === $line ) {
					continue;
				}
				$line = str_replace( '%%home_md%%', home_url( '/?format=markdown' ), $line );
				$out .= ( 0 === strpos( $line, '- ' ) ? $line : '- ' . $line ) . "
";
			}
		}

		/**
		 * Filter the final generated /llms.txt string.
		 *
		 * @param string $out Generated llms.txt output.
		 */
		$out = apply_filters( 'wd_seo_llms_txt', $out );

		if ( $use_cache ) {
			set_transient( self::TRANSIENT_LLMS, $out, self::CACHE_TTL );
		}

		return $out;
	}

	/**
	 * Generate /llms-full.txt content.
	 *
	 * @param bool $bypass_cache Force fresh generation.
	 * @return string
	 */
	public static function generate_llms_full_txt( $bypass_cache = false ) {
		$use_cache = self::should_use_cache();
		if ( $use_cache && ! $bypass_cache ) {
			$cached = get_transient( self::TRANSIENT_LLMS_FULL );
			if ( is_string( $cached ) && '' !== $cached ) {
				return $cached;
			}
		}

		$max_items   = max( 1, (int) apply_filters( 'wd_seo_llms_full_max_items', (int) WD_SEO_Options::get( 'llms_full_max_items', 50 ) ) );
		$post_counts = wp_count_posts( 'post' );
		$page_counts = wp_count_posts( 'page' );
		$total_all   = ( isset( $post_counts->publish ) ? (int) $post_counts->publish : 0 )
			+ ( isset( $page_counts->publish ) ? (int) $page_counts->publish : 0 );

		$out  = '# ' . get_bloginfo( 'name' ) . ": full text

";
		$out .= '> ' . get_bloginfo( 'description' ) . ' Full Markdown text of every published page and post. Index: ' . home_url( '/llms.txt' ) . "

";

		/**
		 * Filter optional extra intro lines at the top of /llms-full.txt.
		 *
		 * @param string $extra Extra markdown text (ending with newline if non-empty).
		 */
		$extra = apply_filters( 'wd_seo_llms_full_intro', '' );
		if ( is_string( $extra ) && '' !== $extra ) {
			$out .= $extra . "
";
		}

		$items    = array();
		$start    = WD_SEO_Markdown::find_by_slug( 'start-here' );
		$front_id = (int) get_option( 'page_on_front' );

		if ( $start instanceof WP_Post ) {
			$items[] = $start;
		}
		foreach ( self::get_published_pages( $max_items ) as $p ) {
			if ( $start instanceof WP_Post && $p->ID === $start->ID ) {
				continue;
			}
			if ( $p->ID === $front_id ) {
				array_unshift( $items, $p );
				continue;
			}
			$items[] = $p;
		}
		$remaining = max( 0, $max_items - count( $items ) );
		if ( $remaining > 0 ) {
			foreach ( array_reverse( self::get_published_posts( $remaining ) ) as $p ) {
				$items[] = $p;
			}
		}
		if ( count( $items ) > $max_items ) {
			$items = array_slice( $items, 0, $max_items );
		}

		foreach ( $items as $p ) {
			if ( post_password_required( $p ) ) {
				continue;
			}
			$body = $p->ID === $front_id ? WD_SEO_Markdown::render_front_page_body() : WD_SEO_Markdown::render_post_body( $p );
			$out .= "
---

# " . ( $p->ID === $front_id ? 'Home: ' : '' ) . WD_SEO_Meta::clean_post_title( $p ) . "

";
			$out .= 'URL: ' . get_permalink( $p ) . "  
";
			$out .= 'Markdown: ' . WD_SEO_Markdown::get_md_url( $p ) . "

";
			$out .= $body . "
";
		}

		if ( $total_all > $max_items ) {
			$out .= "\n---\n\n_Showing " . number_format_i18n( count( $items ) ) . ' of ' . number_format_i18n( $total_all ) . ' published posts and pages. Request individual .md URLs or ' . rest_url( 'wp/v2/posts' ) . " for the rest._\n";
		}

		/**
		 * Filter the final generated /llms-full.txt string.
		 *
		 * @param string $out Generated llms-full.txt output.
		 */
		$out = apply_filters( 'wd_seo_llms_full_txt', $out );

		if ( $use_cache ) {
			set_transient( self::TRANSIENT_LLMS_FULL, $out, self::CACHE_TTL );
		}

		return $out;
	}
}
