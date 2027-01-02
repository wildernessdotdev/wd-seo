<?php
/**
 * Post and term meta registration (REST-ready) and SEO value resolution.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers _wd_seo_* post/term meta with show_in_rest and resolves effective SEO values.
 */
class WD_SEO_Meta {

	/**
	 * Meta field definitions shared across posts and terms.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function field_definitions() {
		return array(
			'_wd_seo_title'           => array(
				'type'        => 'string',
				'description' => 'Custom SEO title override.',
				'sanitize'    => 'sanitize_text_field',
				'default'     => '',
			),
			'_wd_seo_description'     => array(
				'type'        => 'string',
				'description' => 'Custom meta description override.',
				'sanitize'    => 'sanitize_textarea_field',
				'default'     => '',
			),
			'_wd_seo_canonical'       => array(
				'type'        => 'string',
				'description' => 'Custom canonical URL override.',
				'sanitize'    => 'esc_url_raw',
				'default'     => '',
			),
			'_wd_seo_noindex'         => array(
				'type'        => 'boolean',
				'description' => 'Set robots noindex for this item.',
				'sanitize'    => 'rest_sanitize_boolean',
				'default'     => false,
			),
			'_wd_seo_nofollow'        => array(
				'type'        => 'boolean',
				'description' => 'Set robots nofollow for this item.',
				'sanitize'    => 'rest_sanitize_boolean',
				'default'     => false,
			),
			'_wd_seo_og_title'        => array(
				'type'        => 'string',
				'description' => 'Custom Open Graph / social title.',
				'sanitize'    => 'sanitize_text_field',
				'default'     => '',
			),
			'_wd_seo_og_description'  => array(
				'type'        => 'string',
				'description' => 'Custom Open Graph / social description.',
				'sanitize'    => 'sanitize_textarea_field',
				'default'     => '',
			),
			'_wd_seo_og_image'        => array(
				'type'        => 'string',
				'description' => 'Custom Open Graph / social image URL.',
				'sanitize'    => 'esc_url_raw',
				'default'     => '',
			),
			'_wd_seo_sitemap_exclude' => array(
				'type'        => 'boolean',
				'description' => 'Exclude this item from XML sitemaps.',
				'sanitize'    => 'rest_sanitize_boolean',
				'default'     => false,
			),
		);
	}

	/**
	 * Hook meta registration on init.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_meta' ), 20 );
	}

	/**
	 * Register post and term meta with show_in_rest and capability checks.
	 */
	public static function register_meta() {
		$fields = self::field_definitions();

		foreach ( $fields as $meta_key => $cfg ) {
			register_post_meta(
				'',
				$meta_key,
				array(
					'type'              => $cfg['type'],
					'description'       => $cfg['description'],
					'single'            => true,
					'default'           => $cfg['default'],
					'sanitize_callback' => $cfg['sanitize'],
					'show_in_rest'      => array(
						'schema' => array(
							'type'        => $cfg['type'],
							'description' => $cfg['description'],
						),
					),
					'auth_callback'     => function ( $allowed, $key, $object_id ) {
						return current_user_can( 'edit_post', $object_id );
					},
				)
			);

			register_term_meta(
				'',
				$meta_key,
				array(
					'type'              => $cfg['type'],
					'description'       => $cfg['description'],
					'single'            => true,
					'default'           => $cfg['default'],
					'sanitize_callback' => $cfg['sanitize'],
					'show_in_rest'      => array(
						'schema' => array(
							'type'        => $cfg['type'],
							'description' => $cfg['description'],
						),
					),
					'auth_callback'     => function ( $allowed, $key, $object_id ) {
						unset( $allowed, $key );
						$object_id = absint( $object_id );
						return $object_id ? current_user_can( 'edit_term', $object_id ) : current_user_can( 'manage_categories' );
					},
				)
			);
		}
	}

	/**
	 * Get all WD SEO meta fields for a post as a clean keyed array.
	 *
	 * @param int $post_id Post ID.
	 * @return array<string, mixed>
	 */
	public static function get_post_seo( $post_id ) {
		$post_id = absint( $post_id );
		return array(
			'title'           => (string) get_post_meta( $post_id, '_wd_seo_title', true ),
			'description'     => (string) get_post_meta( $post_id, '_wd_seo_description', true ),
			'canonical'       => (string) get_post_meta( $post_id, '_wd_seo_canonical', true ),
			'noindex'         => (bool) get_post_meta( $post_id, '_wd_seo_noindex', true ),
			'nofollow'        => (bool) get_post_meta( $post_id, '_wd_seo_nofollow', true ),
			'og_title'        => (string) get_post_meta( $post_id, '_wd_seo_og_title', true ),
			'og_description'  => (string) get_post_meta( $post_id, '_wd_seo_og_description', true ),
			'og_image'        => (string) get_post_meta( $post_id, '_wd_seo_og_image', true ),
			'sitemap_exclude' => (bool) get_post_meta( $post_id, '_wd_seo_sitemap_exclude', true ),
		);
	}

	/**
	 * Update one or more SEO fields on a post.
	 *
	 * @param int                  $post_id Post ID.
	 * @param array<string, mixed> $fields  Short field names (title, description, etc.).
	 * @return array<string, mixed> Updated post SEO values.
	 */
	public static function update_post_seo( $post_id, array $fields ) {
		$post_id = absint( $post_id );
		$defs    = self::field_definitions();

		foreach ( $fields as $short => $value ) {
			$meta_key = '_wd_seo_' . sanitize_key( $short );
			if ( ! isset( $defs[ $meta_key ] ) ) {
				continue;
			}
			$sanitized = call_user_func( $defs[ $meta_key ]['sanitize'], $value );
			if ( '' === $sanitized || false === $sanitized ) {
				delete_post_meta( $post_id, $meta_key );
			} else {
				update_post_meta( $post_id, $meta_key, $sanitized );
			}
		}

		WD_SEO_LLMS::flush_cache();
		return self::get_post_seo( $post_id );
	}

	/**
	 * Get all WD SEO meta fields for a term as a clean keyed array.
	 *
	 * @param int $term_id Term ID.
	 * @return array<string, mixed>
	 */
	public static function get_term_seo( $term_id ) {
		$term_id = absint( $term_id );
		return array(
			'title'           => (string) get_term_meta( $term_id, '_wd_seo_title', true ),
			'description'     => (string) get_term_meta( $term_id, '_wd_seo_description', true ),
			'canonical'       => (string) get_term_meta( $term_id, '_wd_seo_canonical', true ),
			'noindex'         => (bool) get_term_meta( $term_id, '_wd_seo_noindex', true ),
			'nofollow'        => (bool) get_term_meta( $term_id, '_wd_seo_nofollow', true ),
			'og_title'        => (string) get_term_meta( $term_id, '_wd_seo_og_title', true ),
			'og_description'  => (string) get_term_meta( $term_id, '_wd_seo_og_description', true ),
			'og_image'        => (string) get_term_meta( $term_id, '_wd_seo_og_image', true ),
			'sitemap_exclude' => (bool) get_term_meta( $term_id, '_wd_seo_sitemap_exclude', true ),
		);
	}

	/**
	 * Update one or more SEO fields on a term.
	 *
	 * @param int                  $term_id Term ID.
	 * @param array<string, mixed> $fields  Short field names.
	 * @return array<string, mixed> Updated term SEO values.
	 */
	public static function update_term_seo( $term_id, array $fields ) {
		$term_id = absint( $term_id );
		$defs    = self::field_definitions();

		foreach ( $fields as $short => $value ) {
			$meta_key = '_wd_seo_' . sanitize_key( $short );
			if ( ! isset( $defs[ $meta_key ] ) ) {
				continue;
			}
			$sanitized = call_user_func( $defs[ $meta_key ]['sanitize'], $value );
			if ( '' === $sanitized || false === $sanitized ) {
				delete_term_meta( $term_id, $meta_key );
			} else {
				update_term_meta( $term_id, $meta_key, $sanitized );
			}
		}

		return self::get_term_seo( $term_id );
	}

	/**
	 * Replace template tokens in a title template.
	 *
	 * @param string                $template Template string.
	 * @param array<string, string> $vars     Token values.
	 * @return string
	 */
	public static function render_template( $template, array $vars = array() ) {
		$sep      = WD_SEO_Options::get_separator_char();
		$sitename = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' );
		$tagline  = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' );

		$replacements = array_merge(
			array(
				'%%sitename%%'       => $sitename,
				'%%tagline%%'        => $tagline,
				'%%sep%%'            => $sep,
				'%%title%%'          => '',
				'%%term%%'           => '',
				'%%term_hierarchy%%' => '',
				'%%archive%%'        => '',
				'%%page%%'           => '',
			),
			$vars
		);

		$rendered = strtr( $template, $replacements );
		$rendered = preg_replace( '/\s+/', ' ', $rendered );
		return trim( (string) $rendered );
	}

	/**
	 * Resolve effective SEO title for a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	public static function resolve_post_title( WP_Post $post ) {
		$custom = (string) get_post_meta( $post->ID, '_wd_seo_title', true );
		if ( '' !== trim( $custom ) ) {
			return self::render_template( $custom, array( '%%title%%' => self::clean_post_title( $post ) ) );
		}

		if ( (int) get_option( 'page_on_front' ) === $post->ID ) {
			$home_title = (string) WD_SEO_Options::get( 'home_title', '' );
			if ( '' !== trim( $home_title ) ) {
				return self::render_template( $home_title );
			}
			$sitename = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' );
			$tagline  = html_entity_decode( wp_strip_all_tags( get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' );
			return '' !== $tagline ? $sitename . ' ' . WD_SEO_Options::get_separator_char() . ' ' . $tagline : $sitename;
		}

		$templates = WD_SEO_Options::get( 'post_type_templates', array() );
		$tpl       = ! empty( $templates[ $post->post_type ] ) ? $templates[ $post->post_type ] : '%%title%% %%sep%% %%sitename%%';
		return self::render_template( $tpl, array( '%%title%%' => self::clean_post_title( $post ) ) );
	}

	/**
	 * Resolve effective meta description for a post.
	 *
	 * @param WP_Post $post     Post object.
	 * @param bool    $fallback Whether to fall back to excerpt / first paragraph.
	 * @return string
	 */
	public static function resolve_post_description( WP_Post $post, $fallback = true ) {
		$custom = trim( (string) get_post_meta( $post->ID, '_wd_seo_description', true ) );
		if ( '' !== $custom ) {
			return $custom;
		}

		if ( (int) get_option( 'page_on_front' ) === $post->ID ) {
			$home_desc = trim( (string) WD_SEO_Options::get( 'home_description', '' ) );
			if ( '' !== $home_desc ) {
				return $home_desc;
			}
		}

		if ( ! $fallback ) {
			return '';
		}

		return self::extract_post_summary( $post );
	}

	/**
	 * Clean plain-text post title.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	public static function clean_post_title( WP_Post $post ) {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Extract a clean summary from excerpt or first paragraph.
	 *
	 * @param WP_Post $post Post object.
	 * @return string
	 */
	public static function extract_post_summary( WP_Post $post ) {
		if ( has_excerpt( $post ) ) {
			return trim( wp_strip_all_tags( $post->post_excerpt ) );
		}
		if ( preg_match( '/<p[^>]*>(.*?)<\/p>/s', $post->post_content, $m ) ) {
			$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES, 'UTF-8' ) ) );
			if ( '' !== $text ) {
				return wp_html_excerpt( $text, 160, '...' );
			}
		}
		$text = trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ), ENT_QUOTES, 'UTF-8' ) ) );
		return '' !== $text ? wp_html_excerpt( $text, 160, '...' ) : '';
	}

	/**
	 * Template variables for a term title.
	 *
	 * %%term_hierarchy%% is the term's ancestors and the term itself, joined with the
	 * title separator (for example "Axiom - Crave"), as Yoast SEO renders it. It is only
	 * built when the template uses it.
	 *
	 * @param WP_Term $term     Term.
	 * @param string  $template Template that will be rendered.
	 * @return array<string, string>
	 */
	public static function term_vars( WP_Term $term, $template ) {
		$name = html_entity_decode( wp_strip_all_tags( $term->name ), ENT_QUOTES, 'UTF-8' );
		$vars = array( '%%term%%' => $name );
		if ( false === strpos( (string) $template, '%%term_hierarchy%%' ) ) {
			return $vars;
		}
		$hierarchy = $name;
		if ( is_taxonomy_hierarchical( $term->taxonomy ) ) {
			$sep  = ' ' . WD_SEO_Options::get_separator_char() . ' ';
			$list = get_term_parents_list(
				$term->term_id,
				$term->taxonomy,
				array(
					'format'    => 'name',
					'separator' => $sep,
					'link'      => false,
					'inclusive' => true,
				)
			);
			if ( is_string( $list ) && '' !== $list ) {
				$hierarchy = html_entity_decode( wp_strip_all_tags( rtrim( $list, $sep ) ), ENT_QUOTES, 'UTF-8' );
			}
		}
		$vars['%%term_hierarchy%%'] = $hierarchy;
		return $vars;
	}

	/**
	 * Resolve effective SEO title for a term.
	 *
	 * @param WP_Term $term Term object.
	 * @return string
	 */
	public static function resolve_term_title( WP_Term $term ) {
		$custom = (string) get_term_meta( $term->term_id, '_wd_seo_title', true );
		if ( '' !== trim( $custom ) ) {
			return self::render_template( $custom, self::term_vars( $term, $custom ) );
		}
		$templates = WD_SEO_Options::get( 'taxonomy_templates', array() );
		$tpl       = ! empty( $templates[ $term->taxonomy ] ) ? $templates[ $term->taxonomy ] : '%%term%% %%sep%% %%sitename%%';
		return self::render_template( $tpl, self::term_vars( $term, $tpl ) );
	}

	/**
	 * Resolve effective description for a term.
	 *
	 * @param WP_Term $term Term object.
	 * @return string
	 */
	public static function resolve_term_description( WP_Term $term ) {
		$custom = trim( (string) get_term_meta( $term->term_id, '_wd_seo_description', true ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		$desc = trim( wp_strip_all_tags( $term->description ) );
		return '' !== $desc ? wp_html_excerpt( $desc, 160, '...' ) : '';
	}

	/**
	 * Resolve social image URL (and optional dimensions) for current context.
	 *
	 * @param WP_Post|null $post Optional post object.
	 * @param WP_Term|null $term Optional term object.
	 * @return array{url:string,width:int,height:int}
	 */
	public static function resolve_social_image( $post = null, $term = null ) {
		$result = array(
			'url'    => '',
			'width'  => 0,
			'height' => 0,
		);

		if ( $post instanceof WP_Post ) {
			$custom = (string) get_post_meta( $post->ID, '_wd_seo_og_image', true );
			if ( '' !== $custom ) {
				$result['url'] = $custom;
				return $result;
			}
			$thumb_id = get_post_thumbnail_id( $post );
			if ( $thumb_id ) {
				$src = wp_get_attachment_image_src( $thumb_id, 'full' );
				if ( $src ) {
					return array(
						'url'    => (string) $src[0],
						'width'  => (int) $src[1],
						'height' => (int) $src[2],
					);
				}
			}
		} elseif ( $term instanceof WP_Term ) {
			$custom = (string) get_term_meta( $term->term_id, '_wd_seo_og_image', true );
			if ( '' !== $custom ) {
				$result['url'] = $custom;
				return $result;
			}
		}

		$default = (string) WD_SEO_Options::get( 'default_social_image', '' );
		if ( '' !== $default ) {
			$result['url'] = $default;
			return $result;
		}

		$icon_id = (int) get_option( 'site_icon' );
		if ( $icon_id ) {
			$src = wp_get_attachment_image_src( $icon_id, 'full' );
			if ( $src ) {
				return array(
					'url'    => (string) $src[0],
					'width'  => (int) $src[1],
					'height' => (int) $src[2],
				);
			}
		}

		return $result;
	}
}
