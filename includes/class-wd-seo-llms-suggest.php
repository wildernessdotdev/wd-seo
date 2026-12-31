<?php
/**
 * Suggestions for the llms.txt settings, generated from public site content.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Generates llms.txt suggestions without saving them, except on first activation.
 */
class WD_SEO_LLMS_Suggest {

	/**
	 * Register the REST route.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	/**
	 * Register the suggestions endpoint.
	 */
	public static function register_rest() {
		register_rest_route(
			'wd-seo/v1',
			'/llms-suggest',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_suggest' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
	}

	/**
	 * Require an administrator and a valid REST nonce.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return bool|WP_Error
	 */
	public static function rest_permission( $request ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'wd_seo_forbidden', __( 'You are not allowed to generate llms.txt suggestions.', 'wd-seo' ), array( 'status' => 403 ) );
		}
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( ! is_string( $nonce ) || '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'wd_seo_invalid_nonce', __( 'Your session expired. Reload the page and try again.', 'wd-seo' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Return generated suggestions without saving anything.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_suggest() {
		$response = rest_ensure_response( self::generate() );
		$response->header( 'Cache-Control', 'no-store, private' );
		return $response;
	}

	/**
	 * Fill only empty llms.txt fields in a set of options.
	 *
	 * @param array<string, mixed> $options Options to fill.
	 * @return array<string, mixed> Options with empty fields filled.
	 */
	public static function fill_empty( array $options ) {
		foreach ( self::generate() as $key => $value ) {
			if ( ! isset( $options[ $key ] ) || ( is_string( $options[ $key ] ) && '' === trim( $options[ $key ] ) ) ) {
				$options[ $key ] = $value;
			}
		}
		return $options;
	}

	/**
	 * Build all suggestions from public content.
	 *
	 * @return array<string, string> Suggestions keyed by option name.
	 */
	public static function generate() {
		$name    = self::clean( (string) get_bloginfo( 'name' ), 100 );
		$tagline = self::clean( (string) get_bloginfo( 'description' ), 250 );
		$summary = self::sentence( $name );
		if ( '' !== $tagline ) {
			$tagline = implode( ' ', array_slice( preg_split( '/(?<=[.!?])\s+/u', $tagline ), 0, 2 ) );
			if ( '' !== $name ) {
				/* translators: 1: site name, 2: site tagline. */
				$summary = sprintf( __( '%1$s: %2$s', 'wd-seo' ), $name, self::sentence( $tagline ) );
			} else {
				$summary = self::sentence( $tagline );
			}
		}

		$front = null;
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$front = get_post( (int) get_option( 'page_on_front' ) );
		}
		$abouts = get_posts(
			array(
				'name'                   => 'about',
				'post_type'              => 'page',
				'post_status'            => 'publish',
				'has_password'           => false,
				'numberposts'            => 5,
				'orderby'                => 'menu_order',
				'order'                  => 'ASC',
				'update_post_term_cache' => false,
			)
		);
		$about  = null;
		foreach ( $abouts as $candidate ) {
			if ( self::is_public( $candidate ) ) {
				$about = $candidate;
				break;
			}
		}

		$intro   = '';
		$sources = array_filter( array( $front, $about ), array( __CLASS__, 'is_public' ) );
		foreach ( $sources as $source ) {
			$intro = self::clean( (string) $source->post_excerpt, 500 );
			if ( '' !== $intro ) {
				break;
			}
		}
		if ( '' === $intro ) {
			foreach ( $sources as $source ) {
				$intro = self::describe( $source, 500 );
				if ( '' !== $intro ) {
					break;
				}
			}
		}
		$intro = ltrim( $intro, "#> \t" );

		$types      = WD_SEO_LLMS::get_post_types();
		$candidates = array( $front, $about );
		$candidates = array_merge( $candidates, self::menu_posts( $front ) );

		if ( in_array( 'post', $types, true ) ) {
			$sticky = array();
			foreach ( array_slice( (array) get_option( 'sticky_posts', array() ), 0, 100 ) as $sticky_id ) {
				$post = get_post( (int) $sticky_id );
				if ( $post instanceof WP_Post && 'post' === $post->post_type && self::is_public( $post ) ) {
					$sticky[] = $post;
				}
				if ( count( $sticky ) >= 5 ) {
					break;
				}
			}
			if ( empty( $sticky ) ) {
				$sticky = get_posts(
					array(
						'post_type'              => 'post',
						'post_status'            => 'publish',
						'has_password'           => false,
						'numberposts'            => 10,
						'orderby'                => 'date',
						'order'                  => 'DESC',
						'update_post_term_cache' => false,
					)
				);
			}
			$added = 0;
			foreach ( $sticky as $post ) {
				if ( self::is_public( $post ) ) {
					$candidates[] = $post;
					++$added;
				}
				if ( $added >= 5 ) {
					break;
				}
			}
		}

		$seen  = array();
		$lines = array();
		foreach ( $candidates as $post ) {
			if ( ! self::is_public( $post ) || ! in_array( $post->post_type, $types, true ) || isset( $seen[ $post->ID ] ) ) {
				continue;
			}
			$slug = self::slug( $post );
			if ( '' === $slug ) {
				continue;
			}
			$seen[ $post->ID ] = true;
			$description       = self::describe( $post, 160 );
			if ( '' === $description ) {
				$description = self::clean( (string) $post->post_title, 160 );
			}
			$lines[] = '' !== $description ? $slug . ' | ' . $description : $slug;
			if ( count( $lines ) >= 15 ) {
				break;
			}
		}

		$categories = array();
		if ( in_array( 'post', $types, true ) && taxonomy_exists( 'category' ) ) {
			$terms = get_terms(
				array(
					'taxonomy'   => 'category',
					'hide_empty' => true,
					'orderby'    => 'count',
					'order'      => 'DESC',
					'number'     => 50,
				)
			);
			if ( ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$public = get_posts(
						array(
							'post_type'              => 'post',
							'post_status'            => 'publish',
							'has_password'           => false,
							'numberposts'            => 1,
							'fields'                 => 'ids',
							'tax_query'              => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Limited to 50 categories.
								array(
									'taxonomy'         => 'category',
									'field'            => 'term_id',
									'terms'            => $term->term_id,
									'include_children' => false,
								),
							),
							'update_post_term_cache' => false,
							'update_post_meta_cache' => false,
						)
					);
					if ( empty( $public ) ) {
						continue;
					}
					$label = self::clean( (string) $term->name, 100 );
					if ( '' === $label ) {
						continue;
					}
					// The saved format splits on the first vertical bar.
					$key = false !== strpos( $label, '|' ) || ctype_digit( $label ) ? (string) $term->slug : $label;
					if ( isset( $categories[ $key ] ) ) {
						continue;
					}
					$categories[ $key ] = $key . ' | ## ' . $label;
				}
			}
			$categories = array_values( $categories );
		}

		return array(
			'llms_blockquote'       => $summary,
			'llms_intro'            => $intro,
			'llms_featured_heading' => '## ' . __( 'Start here', 'wd-seo' ),
			'llms_featured_items'   => implode( "\n", $lines ),
			'llms_category_groups'  => implode( "\n", $categories ),
		);
	}

	/**
	 * Whether a post and its ancestors are published and not password protected.
	 *
	 * @param mixed $post Post to check.
	 * @return bool
	 */
	public static function is_public( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return false;
		}
		$object = get_post_type_object( $post->post_type );
		if ( ! $object || ! $object->public || 'attachment' === $post->post_type ) {
			return false;
		}
		$chain = array_merge( array( $post->ID ), $post->ancestors );
		foreach ( $chain as $id ) {
			$item = get_post( $id );
			if ( ! $item instanceof WP_Post || 'publish' !== $item->post_status || '' !== (string) $item->post_password || post_password_required( $item ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Get posts linked by top-level items in the primary menu.
	 *
	 * @param mixed $front Current front page, if any.
	 * @return WP_Post[]
	 */
	private static function menu_posts( $front ) {
		if ( ! taxonomy_exists( 'nav_menu' ) ) {
			return array();
		}
		$locations = array_filter( (array) get_nav_menu_locations() );
		$ordered   = array();
		foreach ( $locations as $location => $menu_id ) {
			if ( preg_match( '/primary|main/i', (string) $location ) ) {
				$ordered[ $location ] = $menu_id;
			}
		}
		if ( empty( $ordered ) ) {
			foreach ( array_keys( (array) get_registered_nav_menus() ) as $location ) {
				if ( isset( $locations[ $location ] ) ) {
					$ordered[ $location ] = $locations[ $location ];
				}
			}
		}
		$menu = null;
		foreach ( $ordered as $menu_id ) {
			$menu = wp_get_nav_menu_object( (int) $menu_id );
			if ( $menu ) {
				break;
			}
		}
		if ( ! $menu ) {
			$menus = wp_get_nav_menus(
				array(
					'orderby'    => 'term_id',
					'order'      => 'ASC',
					'hide_empty' => false,
					'number'     => 1,
				)
			);
			if ( ! is_wp_error( $menus ) && ! empty( $menus ) ) {
				$menu = $menus[0];
			}
		}
		if ( ! $menu ) {
			return array();
		}

		$posts = array();
		$items = wp_get_nav_menu_items( $menu->term_id );
		foreach ( (array) $items as $item ) {
			if ( ! is_object( $item ) || ! empty( $item->menu_item_parent ) || 'publish' !== $item->post_status ) {
				continue;
			}
			$post = null;
			if ( 'post_type' === $item->type ) {
				$post = get_post( (int) $item->object_id );
			} elseif ( 'custom' === $item->type && ! empty( $item->url ) ) {
				if ( untrailingslashit( (string) $item->url ) === untrailingslashit( home_url( '/' ) ) ) {
					$post = $front;
				} else {
					$id   = url_to_postid( (string) $item->url );
					$post = $id ? get_post( $id ) : null;
				}
			}
			if ( self::is_public( $post ) ) {
				$posts[] = $post;
			}
		}
		return $posts;
	}

	/**
	 * Find a slug that the llms.txt generator resolves to this post.
	 *
	 * @param WP_Post $post Public post.
	 * @return string
	 */
	private static function slug( WP_Post $post ) {
		$choices = array( (string) $post->post_name, (string) get_page_uri( $post ) );
		foreach ( array_unique( $choices ) as $choice ) {
			if ( '' === $choice ) {
				continue;
			}
			$found = WD_SEO_LLMS::resolve_featured_slug( $choice );
			if ( $found instanceof WP_Post && $found->ID === $post->ID ) {
				return $choice;
			}
		}
		return '';
	}

	/**
	 * Get an excerpt, or derive one from the post content.
	 *
	 * @param WP_Post $post   Public post.
	 * @param int     $length Maximum characters.
	 * @return string
	 */
	private static function describe( WP_Post $post, $length ) {
		$excerpt = self::clean( (string) $post->post_excerpt, $length );
		if ( '' !== $excerpt ) {
			return $excerpt;
		}
		$content = (string) $post->post_content;
		if ( preg_match_all( '/<p(?:\s[^>]*)?>(.*?)<\/p>/is', $content, $matches ) ) {
			foreach ( $matches[1] as $paragraph ) {
				$text = self::clean( $paragraph, $length );
				if ( '' !== $text ) {
					return $text;
				}
			}
		}
		return self::clean( $content, $length );
	}

	/**
	 * Convert text to a trimmed, single-line plain-text string.
	 *
	 * @param string $text   Source text.
	 * @param int    $length Maximum characters.
	 * @return string
	 */
	private static function clean( $text, $length ) {
		$text = strip_shortcodes( $text );
		$text = wp_strip_all_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		$text = wp_strip_all_tags( $text );
		$text = str_replace( '\\', '', $text );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		$text = trim( sanitize_text_field( $text ) );
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) > $length : strlen( $text ) > $length ) {
			$short = wp_html_excerpt( $text, $length - 3, '' );
			$space = strrchr( $short, ' ' );
			if ( false !== $space ) {
				$short = substr( $short, 0, strlen( $short ) - strlen( $space ) );
			}
			$text = rtrim( $short, " \t.,;:-" ) . '...';
		}
		return $text;
	}

	/**
	 * Add a final period when text has no ending punctuation.
	 *
	 * @param string $text Source text.
	 * @return string
	 */
	private static function sentence( $text ) {
		if ( '' === $text || preg_match( '/[.!?。！？]$/u', $text ) ) {
			return $text;
		}
		return $text . '.';
	}
}
