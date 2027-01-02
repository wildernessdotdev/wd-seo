<?php
/**
 * Front-end head output: titles, meta descriptions, canonicals, robots, OG/Twitter, JSON-LD.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Outputs lean, modern SEO metadata in wp_head and filters document titles and robots.
 */
class WD_SEO_Head {

	/**
	 * Register front-end hooks.
	 */
	public static function init() {
		// Remove core canonical so WD SEO owns canonical output without duplicates.
		remove_action( 'wp_head', 'rel_canonical' );

		add_filter( 'pre_get_document_title', array( __CLASS__, 'filter_document_title' ), 20 );
		add_filter( 'wp_robots', array( __CLASS__, 'filter_robots' ), 20 );
		add_action( 'wp_head', array( __CLASS__, 'render_head' ), 1 );
	}

	/**
	 * Let other code (themes, plugins) change a resolved head value.
	 *
	 * Filters:
	 * - wd_seo_title: document title and, unless overridden, og:title and twitter:title.
	 * - wd_seo_description: meta description and, unless overridden, og:description and twitter:description.
	 * - wd_seo_canonical: canonical URL and og:url.
	 * - wd_seo_og_title, wd_seo_og_description: Open Graph title and description.
	 * - wd_seo_robots: core wp_robots directives after WD SEO has set them.
	 *
	 * @param string $hook  Filter name.
	 * @param string $value Resolved value.
	 * @return string
	 */
	private static function filter_value( $hook, $value ) {
		/**
		 * Filters a resolved WD SEO head value for the current query.
		 *
		 * @param string $value Resolved value.
		 */
		$filtered = apply_filters( $hook, $value ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- fixed set of wd_seo_ hooks.
		return is_string( $filtered ) ? $filtered : $value;
	}

	/**
	 * Resolve current page title.
	 *
	 * @param string $title Default title.
	 * @return string
	 */
	public static function filter_document_title( $title ) {
		if ( is_admin() ) {
			return $title;
		}

		$resolved = self::filter_value( 'wd_seo_title', self::current_title() );
		return '' !== $resolved ? $resolved : $title;
	}

	/**
	 * Determine effective SEO title for the current query.
	 *
	 * @return string
	 */
	public static function current_title() {
		$sep      = WD_SEO_Options::get_separator_char();
		$sitename = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' );
		$tagline  = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' );

		if ( is_front_page() ) {
			if ( 'page' === get_option( 'show_on_front' ) ) {
				$front = get_post( (int) get_option( 'page_on_front' ) );
				if ( $front instanceof WP_Post ) {
					return WD_SEO_Meta::resolve_post_title( $front );
				}
			}
			$home_title = (string) WD_SEO_Options::get( 'home_title', '' );
			if ( '' !== trim( $home_title ) ) {
				return WD_SEO_Meta::render_template( $home_title );
			}
			return '' !== $tagline ? $sitename . ' ' . $sep . ' ' . $tagline : $sitename;
		}

		if ( is_home() ) {
			$posts_page_id = (int) get_option( 'page_for_posts' );
			if ( $posts_page_id ) {
				$posts_page = get_post( $posts_page_id );
				if ( $posts_page instanceof WP_Post ) {
					return WD_SEO_Meta::resolve_post_title( $posts_page );
				}
			}
			return $sitename;
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				return WD_SEO_Meta::resolve_post_title( $post );
			}
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				return WD_SEO_Meta::resolve_term_title( $term );
			}
		}

		if ( is_post_type_archive() ) {
			$pt_title = post_type_archive_title( '', false );
			return $pt_title . ' ' . $sep . ' ' . $sitename;
		}

		if ( is_search() ) {
			/* translators: %s: search query. */
			return sprintf( __( 'Search: %s', 'wd-seo' ), get_search_query() ) . ' ' . $sep . ' ' . $sitename;
		}

		if ( is_404() ) {
			return __( 'Page not found', 'wd-seo' ) . ' ' . $sep . ' ' . $sitename;
		}

		return '';
	}

	/**
	 * Determine effective meta description for the current query.
	 *
	 * @return string
	 */
	public static function current_description() {
		if ( is_front_page() ) {
			if ( 'page' === get_option( 'show_on_front' ) ) {
				$front = get_post( (int) get_option( 'page_on_front' ) );
				if ( $front instanceof WP_Post ) {
					return WD_SEO_Meta::resolve_post_description( $front );
				}
			}
			$home_desc = trim( (string) WD_SEO_Options::get( 'home_description', '' ) );
			if ( '' !== $home_desc ) {
				return $home_desc;
			}
			return html_entity_decode( wp_strip_all_tags( get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' );
		}

		if ( is_home() ) {
			$posts_page_id = (int) get_option( 'page_for_posts' );
			if ( $posts_page_id ) {
				$posts_page = get_post( $posts_page_id );
				if ( $posts_page instanceof WP_Post ) {
					return WD_SEO_Meta::resolve_post_description( $posts_page );
				}
			}
			return html_entity_decode( wp_strip_all_tags( get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post && ! post_password_required( $post ) ) {
				return WD_SEO_Meta::resolve_post_description( $post );
			}
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				return WD_SEO_Meta::resolve_term_description( $term );
			}
		}

		return '';
	}

	/**
	 * Determine canonical URL for the current query.
	 *
	 * @return string
	 */
	public static function current_canonical() {
		if ( is_404() || is_search() ) {
			return '';
		}

		if ( is_front_page() ) {
			if ( 'page' === get_option( 'show_on_front' ) ) {
				$custom = (string) get_post_meta( (int) get_option( 'page_on_front' ), '_wd_seo_canonical', true );
				if ( '' !== $custom ) {
					return $custom;
				}
			}
			return home_url( '/' );
		}

		if ( is_home() ) {
			$posts_page_id = (int) get_option( 'page_for_posts' );
			if ( $posts_page_id ) {
				$custom = (string) get_post_meta( $posts_page_id, '_wd_seo_canonical', true );
				return '' !== $custom ? $custom : (string) get_permalink( $posts_page_id );
			}
			return home_url( '/' );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$custom = (string) get_post_meta( $post->ID, '_wd_seo_canonical', true );
				return '' !== $custom ? $custom : (string) wp_get_canonical_url( $post );
			}
		}

		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$custom = (string) get_term_meta( $term->term_id, '_wd_seo_canonical', true );
				if ( '' !== $custom ) {
					return $custom;
				}
				$link = get_term_link( $term );
				return is_string( $link ) ? $link : '';
			}
		}

		if ( is_post_type_archive() ) {
			$link = get_post_type_archive_link( get_query_var( 'post_type' ) );
			return is_string( $link ) ? $link : '';
		}

		return '';
	}

	/**
	 * Filter WordPress core wp_robots directives.
	 *
	 * @param array<string, bool|string> $robots Existing directives.
	 * @return array<string, bool|string>
	 */
	public static function filter_robots( $robots ) {
		if ( ! is_array( $robots ) ) {
			$robots = array();
		}

		$noindex  = false;
		$nofollow = false;

		if ( is_404() ) {
			$noindex = true;
		} elseif ( is_search() && WD_SEO_Options::get( 'noindex_search', true ) ) {
			$noindex = true;
		} elseif ( is_author() && WD_SEO_Options::get( 'noindex_author', false ) ) {
			$noindex = true;
		} elseif ( is_date() && WD_SEO_Options::get( 'noindex_date', false ) ) {
			$noindex = true;
		} elseif ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post ) {
				$noindex_pts = (array) WD_SEO_Options::get( 'noindex_post_types', array( 'attachment' ) );
				if ( in_array( $post->post_type, $noindex_pts, true ) || (bool) get_post_meta( $post->ID, '_wd_seo_noindex', true ) ) {
					$noindex = true;
				}
				if ( (bool) get_post_meta( $post->ID, '_wd_seo_nofollow', true ) ) {
					$nofollow = true;
				}
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$noindex_taxes = (array) WD_SEO_Options::get( 'noindex_taxonomies', array( 'post_format' ) );
				if ( in_array( $term->taxonomy, $noindex_taxes, true ) || (bool) get_term_meta( $term->term_id, '_wd_seo_noindex', true ) ) {
					$noindex = true;
				}
				if ( (bool) get_term_meta( $term->term_id, '_wd_seo_nofollow', true ) ) {
					$nofollow = true;
				}
			}
		}

		if ( $noindex ) {
			$robots['noindex'] = true;
			unset( $robots['max-snippet'], $robots['max-image-preview'], $robots['max-video-preview'] );
		} else {
			$robots['max-snippet']       = '-1';
			$robots['max-image-preview'] = 'large';
			$robots['max-video-preview'] = '-1';
		}

		if ( $nofollow ) {
			$robots['nofollow'] = true;
		}

		/**
		 * Filters the robots directives after WD SEO has set them.
		 *
		 * Runs before other wp_robots callbacks with a later priority. Set 'noindex' => true
		 * to keep a view out of search results.
		 *
		 * @param array<string, bool|string> $robots Directives.
		 */
		$filtered = apply_filters( 'wd_seo_robots', $robots );
		return is_array( $filtered ) ? $filtered : $robots;
	}

	/**
	 * Output canonical, meta description, Open Graph, X/Twitter cards, and JSON-LD in wp_head.
	 */
	public static function render_head() {
		if ( is_feed() || is_embed() ) {
			return;
		}

		$title       = self::filter_value( 'wd_seo_title', self::current_title() );
		$description = self::filter_value( 'wd_seo_description', self::current_description() );
		$canonical   = self::filter_value( 'wd_seo_canonical', self::current_canonical() );
		$post        = is_singular() ? get_queried_object() : null;
		$term        = ( is_category() || is_tag() || is_tax() ) ? get_queried_object() : null;
		$image       = WD_SEO_Meta::resolve_social_image(
			$post instanceof WP_Post ? $post : null,
			$term instanceof WP_Term ? $term : null
		);

		echo '
<!-- WD SEO ' . esc_html( WD_SEO_VERSION ) . ' -->
';

		if ( '' !== $canonical ) {
			echo '<link rel="canonical" href="' . esc_url( $canonical ) . '" />' . "\n";
		}

		if ( '' !== $description ) {
			echo '<meta name="description" content="' . esc_attr( $description ) . '" />' . "\n";
		}

		// Open Graph.
		if ( WD_SEO_Options::get( 'og_enabled', true ) ) {
			$og_title = $title;
			$og_desc  = $description;

			$og_custom_title = false;
			$og_custom_desc  = false;

			if ( $post instanceof WP_Post ) {
				$custom_og_t = (string) get_post_meta( $post->ID, '_wd_seo_og_title', true );
				$custom_og_d = (string) get_post_meta( $post->ID, '_wd_seo_og_description', true );
				if ( '' !== $custom_og_t ) {
					$og_title        = $custom_og_t;
					$og_custom_title = true;
				}
				if ( '' !== $custom_og_d ) {
					$og_desc        = $custom_og_d;
					$og_custom_desc = true;
				}
			} elseif ( $term instanceof WP_Term ) {
				$custom_og_t = (string) get_term_meta( $term->term_id, '_wd_seo_og_title', true );
				$custom_og_d = (string) get_term_meta( $term->term_id, '_wd_seo_og_description', true );
				if ( '' !== $custom_og_t ) {
					$og_title        = $custom_og_t;
					$og_custom_title = true;
				}
				if ( '' !== $custom_og_d ) {
					$og_desc        = $custom_og_d;
					$og_custom_desc = true;
				}
			}

			if ( ! $og_custom_title ) {
				$og_title = self::filter_value( 'wd_seo_og_title', $og_title );
			}
			if ( ! $og_custom_desc ) {
				$og_desc = self::filter_value( 'wd_seo_og_description', $og_desc );
			}

			$og_type = ( $post instanceof WP_Post && 'post' === $post->post_type ) ? 'article' : 'website';

			echo '<meta property="og:type" content="' . esc_attr( $og_type ) . '" />' . "\n";
			echo '<meta property="og:locale" content="' . esc_attr( get_locale() ) . '" />' . "\n";
			echo '<meta property="og:site_name" content="' . esc_attr( get_bloginfo( 'name' ) ) . '" />' . "\n";

			if ( '' !== $og_title ) {
				echo '<meta property="og:title" content="' . esc_attr( $og_title ) . '" />' . "\n";
			}
			if ( '' !== $og_desc ) {
				echo '<meta property="og:description" content="' . esc_attr( $og_desc ) . '" />' . "\n";
			}
			if ( '' !== $canonical ) {
				echo '<meta property="og:url" content="' . esc_url( $canonical ) . '" />' . "\n";
			}
			if ( '' !== $image['url'] ) {
				echo '<meta property="og:image" content="' . esc_url( $image['url'] ) . '" />' . "\n";
				if ( $image['width'] > 0 && $image['height'] > 0 ) {
					echo '<meta property="og:image:width" content="' . esc_attr( (string) $image['width'] ) . '" />' . "\n";
					echo '<meta property="og:image:height" content="' . esc_attr( (string) $image['height'] ) . '" />' . "\n";
				}
			}
			if ( 'article' === $og_type && $post instanceof WP_Post ) {
				echo '<meta property="article:published_time" content="' . esc_attr( get_post_time( 'c', true, $post ) ) . '" />' . "\n";
				echo '<meta property="article:modified_time" content="' . esc_attr( get_post_modified_time( 'c', true, $post ) ) . '" />' . "\n";
			}
		}

		// X / Twitter Card.
		if ( WD_SEO_Options::get( 'twitter_enabled', true ) ) {
			$tw_card = (string) WD_SEO_Options::get( 'twitter_card', 'summary_large_image' );
			$tw_site = trim( (string) WD_SEO_Options::get( 'twitter_site', '' ) );

			echo '<meta name="twitter:card" content="' . esc_attr( $tw_card ) . '" />' . "\n";
			if ( '' !== $tw_site ) {
				$handle = '@' . ltrim( $tw_site, '@' );
				echo '<meta name="twitter:site" content="' . esc_attr( $handle ) . '" />' . "\n";
			}
			if ( '' !== $title ) {
				echo '<meta name="twitter:title" content="' . esc_attr( $title ) . '" />' . "\n";
			}
			if ( '' !== $description ) {
				echo '<meta name="twitter:description" content="' . esc_attr( $description ) . '" />' . "\n";
			}
			if ( '' !== $image['url'] ) {
				echo '<meta name="twitter:image" content="' . esc_url( $image['url'] ) . '" />' . "\n";
			}
		}

		// JSON-LD Schema Graph.
		if ( WD_SEO_Options::get( 'schema_enabled', true ) ) {
			$graph = self::build_schema_graph( $title, $description, $canonical, $image );
			if ( ! empty( $graph ) ) {
				$payload = array(
					'@context' => 'https://schema.org',
					'@graph'   => $graph,
				);
				echo '<script type="application/ld+json">' . wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>
';
			}
		}

		echo '<!-- / WD SEO -->
';
	}

	/**
	 * Build the lean JSON-LD @graph array.
	 *
	 * @param string                                 $title       Effective title.
	 * @param string                                 $description Effective description.
	 * @param string                                 $canonical   Canonical URL.
	 * @param array{url:string,width:int,height:int} $image       Social/primary image.
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_schema_graph( $title, $description, $canonical, array $image ) {
		$home_url   = home_url( '/' );
		$site_name  = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' );
		$site_desc  = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' );
		$lang       = get_bloginfo( 'language' );
		$org_id     = $home_url . '#/schema/organization';
		$website_id = $home_url . '#/schema/website';

		$schema_type = (string) WD_SEO_Options::get( 'schema_type', 'Organization' );
		$schema_name = trim( (string) WD_SEO_Options::get( 'schema_name', '' ) );
		$schema_url  = trim( (string) WD_SEO_Options::get( 'schema_url', '' ) );
		$schema_logo = trim( (string) WD_SEO_Options::get( 'schema_logo', '' ) );
		$schema_desc = trim( (string) WD_SEO_Options::get( 'schema_description', '' ) );
		$same_as_raw = trim( (string) WD_SEO_Options::get( 'schema_same_as', '' ) );

		$publisher = array(
			'@type' => $schema_type,
			'@id'   => $org_id,
			'name'  => '' !== $schema_name ? $schema_name : $site_name,
			'url'   => '' !== $schema_url ? $schema_url : $home_url,
		);
		if ( '' !== $schema_desc ) {
			$publisher['description'] = $schema_desc;
		}
		if ( '' === $schema_logo ) {
			$icon_id = (int) get_option( 'site_icon' );
			if ( $icon_id ) {
				$schema_logo = (string) wp_get_attachment_image_url( $icon_id, 'full' );
			}
		}
		if ( '' !== $schema_logo ) {
			$publisher['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $schema_logo,
			);
		}
		if ( '' !== $same_as_raw ) {
			$same_as = array_values( array_filter( array_map( 'esc_url_raw', preg_split( '/\r?\n/', $same_as_raw ) ) ) );
			if ( ! empty( $same_as ) ) {
				$publisher['sameAs'] = $same_as;
			}
		}

		$website = array(
			'@type'           => 'WebSite',
			'@id'             => $website_id,
			'url'             => $home_url,
			'name'            => $site_name,
			'description'     => $site_desc,
			'inLanguage'      => $lang,
			'publisher'       => array( '@id' => $org_id ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}' ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);

		$graph = array( $publisher, $website );

		if ( '' !== $canonical ) {
			$webpage = array(
				'@type'      => 'WebPage',
				'@id'        => $canonical . '#webpage',
				'url'        => $canonical,
				'name'       => $title,
				'inLanguage' => $lang,
				'isPartOf'   => array( '@id' => $website_id ),
			);
			if ( '' !== $description ) {
				$webpage['description'] = $description;
			}

			// BreadcrumbList for non-front pages.
			if ( ! is_front_page() ) {
				$crumbs = array(
					array(
						'@type'    => 'ListItem',
						'position' => 1,
						'name'     => $site_name,
						'item'     => $home_url,
					),
				);
				if ( is_singular() ) {
					$post = get_queried_object();
					if ( $post instanceof WP_Post ) {
						$crumbs[] = array(
							'@type'    => 'ListItem',
							'position' => 2,
							'name'     => WD_SEO_Meta::clean_post_title( $post ),
						);
					}
				} elseif ( is_category() || is_tag() || is_tax() ) {
					$term = get_queried_object();
					if ( $term instanceof WP_Term ) {
						$crumbs[] = array(
							'@type'    => 'ListItem',
							'position' => 2,
							'name'     => $term->name,
						);
					}
				}
				if ( count( $crumbs ) > 1 ) {
					$breadcrumb_id         = $canonical . '#breadcrumb';
					$webpage['breadcrumb'] = array( '@id' => $breadcrumb_id );
					$graph[]               = array(
						'@type'           => 'BreadcrumbList',
						'@id'             => $breadcrumb_id,
						'itemListElement' => $crumbs,
					);
				}
			}

			$graph[] = $webpage;

			// Article schema on singular posts.
			if ( is_singular( 'post' ) ) {
				$post = get_queried_object();
				if ( $post instanceof WP_Post ) {
					$article = array(
						'@type'            => array( 'Article', 'BlogPosting' ),
						'@id'              => $canonical . '#article',
						'headline'         => WD_SEO_Meta::clean_post_title( $post ),
						'url'              => $canonical,
						'mainEntityOfPage' => array( '@id' => $canonical . '#webpage' ),
						'datePublished'    => get_post_time( 'c', true, $post ),
						'dateModified'     => get_post_modified_time( 'c', true, $post ),
						'inLanguage'       => $lang,
						'publisher'        => array( '@id' => $org_id ),
					);
					if ( '' !== $description ) {
						$article['description'] = $description;
					}
					$author_name = get_the_author_meta( 'display_name', (int) $post->post_author );
					if ( '' !== $author_name ) {
						$article['author'] = array(
							'@type' => 'Person',
							'name'  => $author_name,
						);
					}
					if ( '' !== $image['url'] ) {
						$article['image'] = $image['url'];
					}
					if ( WD_SEO_Options::get( 'markdown_enabled', true ) ) {
						$article['encoding'] = array(
							'@type'          => 'MediaObject',
							'encodingFormat' => 'text/markdown',
							'contentUrl'     => WD_SEO_Markdown::get_md_url( $post ),
						);
					}
					$graph[] = $article;
				}
			}
		}

		/**
		 * Filter the WD SEO JSON-LD @graph nodes before output.
		 *
		 * @param array<int, array<string, mixed>> $graph JSON-LD graph nodes.
		 */
		return apply_filters( 'wd_seo_schema_graph', $graph );
	}
}
