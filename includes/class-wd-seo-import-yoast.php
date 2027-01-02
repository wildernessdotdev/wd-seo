<?php
/**
 * Import SEO data from Yoast SEO without modifying Yoast data.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads Yoast post meta, term meta, and settings, and copies mapped values into WD SEO.
 */
class WD_SEO_Import_Yoast {

	const BATCH = 100;

	/**
	 * Yoast post meta keys that map to WD SEO fields.
	 *
	 * @var array<string, string>
	 */
	private static $post_map = array(
		'_yoast_wpseo_title'                 => 'title',
		'_yoast_wpseo_metadesc'              => 'description',
		'_yoast_wpseo_canonical'             => 'canonical',
		'_yoast_wpseo_meta-robots-noindex'   => 'noindex',
		'_yoast_wpseo_meta-robots-nofollow'  => 'nofollow',
		'_yoast_wpseo_opengraph-title'       => 'og_title',
		'_yoast_wpseo_opengraph-description' => 'og_description',
		'_yoast_wpseo_opengraph-image'       => 'og_image',
		'_yoast_wpseo_opengraph-image-id'    => 'og_image',
		'_yoast_wpseo_twitter-title'         => 'og_title',
		'_yoast_wpseo_twitter-description'   => 'og_description',
		'_yoast_wpseo_twitter-image'         => 'og_image',
		'_yoast_wpseo_twitter-image-id'      => 'og_image',
	);

	/**
	 * Yoast variables that convert directly to WD SEO tokens.
	 *
	 * @var array<string, string>
	 */
	private static $var_map = array(
		'title'          => '%%title%%',
		'sitename'       => '%%sitename%%',
		'sitedesc'       => '%%tagline%%',
		'sep'            => '%%sep%%',
		'term_title'     => '%%term%%',
		'term_hierarchy' => '%%term_hierarchy%%',
	);

	/**
	 * Register REST routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	/**
	 * Whether any Yoast data exists on this site.
	 *
	 * @return bool
	 */
	public static function has_yoast_data() {
		foreach ( array( 'wpseo', 'wpseo_titles', 'wpseo_social', 'wpseo_taxonomy_meta' ) as $option ) {
			if ( false !== get_option( $option, false ) ) {
				return true;
			}
		}
		global $wpdb;
		$like = $wpdb->esc_like( '_yoast_wpseo_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s LIMIT 1", $like ) );
	}

	/**
	 * Register preview and batch routes.
	 */
	public static function register_rest() {
		register_rest_route(
			'wd-seo/v1',
			'/import/yoast/preview',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_preview' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
		register_rest_route(
			'wd-seo/v1',
			'/import/yoast/batch',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_batch' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
				'args'                => array(
					'phase'     => array(
						'type'    => 'string',
						'enum'    => array( 'site', 'posts', 'terms' ),
						'default' => 'site',
					),
					'offset'    => array(
						'type'    => 'integer',
						'default' => 0,
						'minimum' => 0,
					),
					'overwrite' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
	}

	/**
	 * Require an administrator. Cookie authentication also requires the REST nonce.
	 *
	 * @return bool
	 */
	public static function rest_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * REST preview.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_preview() {
		return rest_ensure_response( self::preview( array() ) );
	}

	/**
	 * REST batch.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_batch( $request ) {
		return rest_ensure_response(
			self::run_batch(
				(string) $request->get_param( 'phase' ),
				(int) $request->get_param( 'offset' ),
				array( 'overwrite' => (bool) $request->get_param( 'overwrite' ) )
			)
		);
	}

	/**
	 * Normalize import arguments.
	 *
	 * @param array<string, mixed> $args Arguments.
	 * @return array{overwrite:bool,post_type:string}
	 */
	private static function args( array $args ) {
		return array(
			'overwrite' => ! empty( $args['overwrite'] ),
			'post_type' => isset( $args['post_type'] ) ? sanitize_key( (string) $args['post_type'] ) : '',
		);
	}

	/**
	 * Post types that can hold Yoast data and are imported.
	 *
	 * @param string $only Restrict to one post type.
	 * @return string[]
	 */
	private static function post_types( $only = '' ) {
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		if ( '' !== $only ) {
			return in_array( $only, $types, true ) ? array( $only ) : array();
		}
		return $types;
	}

	/**
	 * IDs of posts that have any mapped Yoast meta.
	 *
	 * @param string $only Restrict to one post type.
	 * @return int[]
	 */
	public static function post_ids( $only = '' ) {
		$types = self::post_types( $only );
		if ( empty( $types ) ) {
			return array();
		}
		global $wpdb;
		$keys   = array_keys( self::$post_map );
		$keys[] = '_yoast_wpseo_primary_category';
		$in_k   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$in_t   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key IN ({$in_k}) AND p.post_type IN ({$in_t}) AND p.post_status NOT IN ('auto-draft', 'trash', 'inherit') ORDER BY p.ID ASC", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				array_merge( $keys, $types )
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Term references that have Yoast taxonomy meta.
	 *
	 * @return array<int, array{taxonomy:string,term_id:int,values:array<string, mixed>}>
	 */
	public static function term_refs() {
		$meta = get_option( 'wpseo_taxonomy_meta', array() );
		$refs = array();
		if ( ! is_array( $meta ) ) {
			return $refs;
		}
		foreach ( $meta as $taxonomy => $terms ) {
			if ( ! is_array( $terms ) || ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			foreach ( $terms as $term_id => $values ) {
				if ( is_array( $values ) && get_term( (int) $term_id, $taxonomy ) instanceof WP_Term ) {
					$refs[] = array(
						'taxonomy' => (string) $taxonomy,
						'term_id'  => (int) $term_id,
						'values'   => $values,
					);
				}
			}
		}
		return $refs;
	}

	/**
	 * Convert Yoast replacement variables to WD SEO tokens.
	 *
	 * @param string $value   Yoast value.
	 * @param string $context Either "post" or "term".
	 * @return array{value:string,unknown:string[]}
	 */
	public static function convert_vars( $value, $context = 'post' ) {
		$unknown = array();
		$map     = self::$var_map;
		if ( 'term' === $context ) {
			$map['title'] = '%%term%%';
		}
		$out = preg_replace_callback(
			'/%%([a-z0-9_-]+)%%/i',
			static function ( $m ) use ( $map, &$unknown ) {
				$name = strtolower( $m[1] );
				if ( isset( $map[ $name ] ) ) {
					return $map[ $name ];
				}
				if ( 'page' === $name ) {
					// WD SEO has no pagination token; Yoast prints nothing on page 1.
					return '';
				}
				$unknown[] = $m[0];
				return $m[0];
			},
			(string) $value
		);
		$out = trim( (string) preg_replace( '/\s+/', ' ', (string) $out ) );
		return array(
			'value'   => $out,
			'unknown' => array_values( array_unique( $unknown ) ),
		);
	}

	/**
	 * Build the WD SEO field values for one post.
	 *
	 * @param int $post_id Post ID.
	 * @return array{fields:array<string, mixed>,notes:string[]}
	 */
	private static function post_fields( $post_id ) {
		$fields = array();
		$notes  = array();
		$text   = array(
			'_yoast_wpseo_title'     => 'title',
			'_yoast_wpseo_metadesc'  => 'description',
			'_yoast_wpseo_canonical' => 'canonical',
		);
		foreach ( $text as $key => $field ) {
			$raw = trim( (string) get_post_meta( $post_id, $key, true ) );
			if ( '' === $raw ) {
				continue;
			}
			if ( 'canonical' === $field ) {
				$fields[ $field ] = $raw;
				continue;
			}
			$conv = self::convert_vars( $raw, 'post' );
			if ( ! empty( $conv['unknown'] ) ) {
				$notes[] = sprintf( 'post %1$d %2$s: %3$s', $post_id, $field, implode( ' ', $conv['unknown'] ) );
				continue;
			}
			if ( '' !== $conv['value'] ) {
				$fields[ $field ] = $conv['value'];
			}
		}

		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			$fields['noindex'] = true;
		}
		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-nofollow', true ) ) {
			$fields['nofollow'] = true;
		}

		$social = array(
			'og_title'       => array( '_yoast_wpseo_opengraph-title', '_yoast_wpseo_twitter-title', '' ),
			'og_description' => array( '_yoast_wpseo_opengraph-description', '_yoast_wpseo_twitter-description', '' ),
			'og_image'       => array( '_yoast_wpseo_opengraph-image', '_yoast_wpseo_twitter-image', '-id' ),
		);
		foreach ( $social as $field => $keys ) {
			$raw = trim( (string) get_post_meta( $post_id, $keys[0], true ) );
			if ( '' === $raw && '' !== $keys[2] ) {
				$raw = self::attachment_url( get_post_meta( $post_id, $keys[0] . $keys[2], true ) );
			}
			if ( '' === $raw ) {
				$raw = trim( (string) get_post_meta( $post_id, $keys[1], true ) );
				if ( '' === $raw ) {
					$raw = self::attachment_url( get_post_meta( $post_id, $keys[1] . '-id', true ) );
				}
			}
			if ( '' === $raw ) {
				continue;
			}
			$conv = self::convert_vars( $raw, 'post' );
			if ( ! empty( $conv['unknown'] ) ) {
				$notes[] = sprintf( 'post %1$d %2$s: %3$s', $post_id, $field, implode( ' ', $conv['unknown'] ) );
				continue;
			}
			if ( '' !== $conv['value'] ) {
				$fields[ $field ] = $conv['value'];
			}
		}

		return array(
			'fields' => $fields,
			'notes'  => $notes,
		);
	}

	/**
	 * Resolve an attachment ID to a URL.
	 *
	 * @param mixed $id Attachment ID.
	 * @return string
	 */
	private static function attachment_url( $id ) {
		$id = absint( $id );
		if ( ! $id ) {
			return '';
		}
		$url = wp_get_attachment_url( $id );
		return $url ? (string) $url : '';
	}

	/**
	 * Build the WD SEO field values for one term.
	 *
	 * @param array{taxonomy:string,term_id:int,values:array<string, mixed>} $ref Term reference.
	 * @return array{fields:array<string, mixed>,notes:string[]}
	 */
	private static function term_fields( array $ref ) {
		$fields = array();
		$notes  = array();
		$values = $ref['values'];
		$text   = array(
			'wpseo_title'     => 'title',
			'wpseo_desc'      => 'description',
			'wpseo_canonical' => 'canonical',
		);
		foreach ( $text as $key => $field ) {
			$raw = isset( $values[ $key ] ) ? trim( (string) $values[ $key ] ) : '';
			if ( '' === $raw ) {
				continue;
			}
			if ( 'canonical' === $field ) {
				$fields[ $field ] = $raw;
				continue;
			}
			$conv = self::convert_vars( $raw, 'term' );
			if ( ! empty( $conv['unknown'] ) ) {
				$notes[] = sprintf( '%1$s %2$d %3$s: %4$s', $ref['taxonomy'], $ref['term_id'], $field, implode( ' ', $conv['unknown'] ) );
				continue;
			}
			if ( '' !== $conv['value'] ) {
				$fields[ $field ] = $conv['value'];
			}
		}
		if ( isset( $values['wpseo_noindex'] ) && 'noindex' === $values['wpseo_noindex'] ) {
			$fields['noindex'] = true;
		}

		$social  = array(
			'og_title'       => 'wpseo_opengraph-title',
			'og_description' => 'wpseo_opengraph-description',
			'og_image'       => 'wpseo_opengraph-image',
		);
		$twitter = array(
			'og_title'       => 'wpseo_twitter-title',
			'og_description' => 'wpseo_twitter-description',
			'og_image'       => 'wpseo_twitter-image',
		);
		foreach ( $social as $field => $key ) {
			$raw = isset( $values[ $key ] ) ? trim( (string) $values[ $key ] ) : '';
			if ( '' === $raw && isset( $values[ $twitter[ $field ] ] ) ) {
				$raw = trim( (string) $values[ $twitter[ $field ] ] );
			}
			if ( '' === $raw ) {
				continue;
			}
			$conv = self::convert_vars( $raw, 'term' );
			if ( empty( $conv['unknown'] ) && '' !== $conv['value'] ) {
				$fields[ $field ] = $conv['value'];
			} elseif ( ! empty( $conv['unknown'] ) ) {
				$notes[] = sprintf( '%1$s %2$d %3$s: %4$s', $ref['taxonomy'], $ref['term_id'], $field, implode( ' ', $conv['unknown'] ) );
			}
		}

		return array(
			'fields' => $fields,
			'notes'  => $notes,
		);
	}

	/**
	 * Whether a WD SEO meta value counts as already set.
	 *
	 * @param mixed  $value Stored value.
	 * @param string $field Field name.
	 * @return bool
	 */
	private static function is_set( $value, $field ) {
		if ( in_array( $field, array( 'noindex', 'nofollow' ), true ) ) {
			return (bool) $value;
		}
		return '' !== trim( (string) $value );
	}

	/**
	 * Apply fields to a post or term, honoring existing values.
	 *
	 * @param string               $kind      "post" or "term".
	 * @param int                  $id        Object ID.
	 * @param array<string, mixed> $fields    Candidate fields.
	 * @param bool                 $overwrite Overwrite existing WD SEO values.
	 * @param bool                 $write     Write changes (false for dry run).
	 * @return array{imported:int,skipped:int}
	 */
	private static function apply( $kind, $id, array $fields, $overwrite, $write ) {
		$current = 'post' === $kind ? WD_SEO_Meta::get_post_seo( $id ) : WD_SEO_Meta::get_term_seo( $id );
		$update  = array();
		$skipped = 0;
		foreach ( $fields as $field => $value ) {
			if ( ! $overwrite && isset( $current[ $field ] ) && self::is_set( $current[ $field ], $field ) ) {
				++$skipped;
				continue;
			}
			$update[ $field ] = $value;
		}
		if ( $write && ! empty( $update ) ) {
			if ( 'post' === $kind ) {
				WD_SEO_Meta::update_post_seo( $id, $update );
			} else {
				WD_SEO_Meta::update_term_seo( $id, $update );
			}
		}
		return array(
			'imported' => count( $update ),
			'skipped'  => $skipped,
		);
	}

	/**
	 * Map a Yoast separator identifier to a WD SEO separator key.
	 *
	 * @param string $yoast Yoast separator.
	 * @return string Empty when there is no equivalent.
	 */
	private static function separator( $yoast ) {
		$map = array(
			'sc-dash'   => 'hyphen',
			'sc-ndash'  => 'ndash',
			'sc-mdash'  => 'mdash',
			'sc-middot' => 'middot',
			'sc-bull'   => 'bull',
			'sc-pipe'   => 'pipe',
			'sc-raquo'  => 'raquo',
		);
		return isset( $map[ $yoast ] ) ? $map[ $yoast ] : '';
	}

	/**
	 * Build site-wide WD SEO option updates from Yoast settings.
	 *
	 * @return array{updates:array<string, mixed>,notes:string[]}
	 */
	public static function site_fields() {
		$titles  = get_option( 'wpseo_titles', array() );
		$social  = get_option( 'wpseo_social', array() );
		$titles  = is_array( $titles ) ? $titles : array();
		$social  = is_array( $social ) ? $social : array();
		$updates = array();
		$notes   = array();

		if ( ! empty( $titles['separator'] ) ) {
			$sep = self::separator( (string) $titles['separator'] );
			if ( '' !== $sep ) {
				$updates['title_separator'] = $sep;
			} else {
				$notes[] = 'separator ' . (string) $titles['separator'] . ': no WD SEO equivalent';
			}
		}

		$post_templates = array();
		foreach ( self::post_types() as $type ) {
			if ( empty( $titles[ 'title-' . $type ] ) ) {
				continue;
			}
			$conv = self::convert_vars( (string) $titles[ 'title-' . $type ], 'post' );
			if ( ! empty( $conv['unknown'] ) ) {
				$notes[] = 'title template ' . $type . ': ' . implode( ' ', $conv['unknown'] );
				continue;
			}
			$post_templates[ $type ] = $conv['value'];
		}
		if ( $post_templates ) {
			$updates['post_type_templates'] = $post_templates;
		}

		$tax_templates = array();
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			if ( empty( $titles[ 'title-tax-' . $tax ] ) ) {
				continue;
			}
			$conv = self::convert_vars( (string) $titles[ 'title-tax-' . $tax ], 'term' );
			if ( ! empty( $conv['unknown'] ) ) {
				$notes[] = 'title template ' . $tax . ': ' . implode( ' ', $conv['unknown'] );
				continue;
			}
			$tax_templates[ $tax ] = $conv['value'];
		}
		if ( $tax_templates ) {
			$updates['taxonomy_templates'] = $tax_templates;
		}

		$front_is_page = 'page' === get_option( 'show_on_front' );
		$front_id      = $front_is_page ? (int) get_option( 'page_on_front' ) : 0;
		$front_title   = '';

		if ( ! $front_is_page && ! empty( $titles['title-home-wpseo'] ) ) {
			$conv = self::convert_vars( (string) $titles['title-home-wpseo'], 'post' );
			if ( empty( $conv['unknown'] ) ) {
				$updates['home_title'] = $conv['value'];
			} else {
				$notes[] = 'homepage title: ' . implode( ' ', $conv['unknown'] );
			}
		}
		if ( ! $front_is_page && ! empty( $titles['metadesc-home-wpseo'] ) ) {
			$conv = self::convert_vars( (string) $titles['metadesc-home-wpseo'], 'post' );
			if ( empty( $conv['unknown'] ) ) {
				$updates['home_description'] = $conv['value'];
			} else {
				$notes[] = 'homepage description: ' . implode( ' ', $conv['unknown'] );
			}
		}

		// A static front page with no Yoast SEO title used the page title template in Yoast,
		// while WD SEO falls back to sitename + separator + tagline. Store the page template on that page.
		if ( $front_id && '' === trim( (string) get_post_meta( $front_id, '_yoast_wpseo_title', true ) ) ) {
			$page_tpl = isset( $post_templates['page'] ) ? $post_templates['page'] : '';
			if ( '' === $page_tpl && ! empty( $titles['title-page'] ) ) {
				$conv = self::convert_vars( (string) $titles['title-page'], 'post' );
				if ( empty( $conv['unknown'] ) ) {
					$page_tpl = $conv['value'];
				}
			}
			$front_title = $page_tpl;
		}

		// Front page social overrides live on the front page in WD SEO.
		$front_social = array();
		if ( $front_id ) {
			if ( ! empty( $social['og_frontpage_title'] ) ) {
				$front_social['og_title'] = (string) $social['og_frontpage_title'];
			}
			if ( ! empty( $social['og_frontpage_desc'] ) ) {
				$front_social['og_description'] = (string) $social['og_frontpage_desc'];
			}
			$front_image = ! empty( $social['og_frontpage_image'] ) ? (string) $social['og_frontpage_image'] : self::attachment_url( $social['og_frontpage_image_id'] ?? 0 );
			if ( '' !== $front_image ) {
				$front_social['og_image'] = $front_image;
			}
		}

		$default_image = ! empty( $social['og_default_image'] ) ? (string) $social['og_default_image'] : self::attachment_url( $social['og_default_image_id'] ?? 0 );
		if ( '' !== $default_image ) {
			$updates['default_social_image'] = $default_image;
		}
		if ( ! empty( $social['twitter_site'] ) ) {
			$updates['twitter_site'] = ltrim( (string) $social['twitter_site'], '@' );
		}
		if ( ! empty( $social['twitter_card_type'] ) && in_array( $social['twitter_card_type'], array( 'summary', 'summary_large_image' ), true ) ) {
			$updates['twitter_card'] = (string) $social['twitter_card_type'];
		}

		$same_as = array();
		foreach ( array( 'facebook_site', 'instagram_url', 'linkedin_url', 'youtube_url', 'pinterest_url', 'wikipedia_url', 'mastodon_url', 'myspace_url' ) as $key ) {
			if ( ! empty( $social[ $key ] ) && is_string( $social[ $key ] ) ) {
				$same_as[] = $social[ $key ];
			}
		}
		if ( ! empty( $social['other_social_urls'] ) && is_array( $social['other_social_urls'] ) ) {
			foreach ( $social['other_social_urls'] as $url ) {
				if ( is_string( $url ) && '' !== trim( $url ) ) {
					$same_as[] = trim( $url );
				}
			}
		}
		if ( ! empty( $social['twitter_site'] ) ) {
			$same_as[] = 'https://x.com/' . ltrim( (string) $social['twitter_site'], '@' );
		}
		if ( $same_as ) {
			$updates['schema_same_as'] = implode( "\n", array_values( array_unique( $same_as ) ) );
		}

		$kind = isset( $titles['company_or_person'] ) ? (string) $titles['company_or_person'] : '';
		if ( 'person' === $kind ) {
			$updates['schema_type'] = 'Person';
			if ( ! empty( $titles['person_logo'] ) ) {
				$updates['schema_logo'] = (string) $titles['person_logo'];
			}
		} elseif ( 'company' === $kind ) {
			$updates['schema_type'] = 'Organization';
			if ( ! empty( $titles['company_name'] ) ) {
				$updates['schema_name'] = (string) $titles['company_name'];
			}
			$logo = ! empty( $titles['company_logo'] ) ? (string) $titles['company_logo'] : self::attachment_url( $titles['company_logo_id'] ?? 0 );
			if ( '' !== $logo ) {
				$updates['schema_logo'] = $logo;
			}
		}

		foreach ( array(
			'noindex-author-wpseo'  => 'noindex_author',
			'noindex-archive-wpseo' => 'noindex_date',
		) as $from => $to ) {
			if ( ! empty( $titles[ $from ] ) ) {
				$updates[ $to ] = true;
			}
		}

		return array(
			'updates'      => $updates,
			'front_id'     => $front_id,
			'front_title'  => $front_title,
			'front_social' => $front_social,
			'notes'        => $notes,
		);
	}

	/**
	 * Apply site-wide settings.
	 *
	 * @param bool $overwrite Overwrite existing values.
	 * @param bool $write     Write changes.
	 * @return array{imported:int,skipped:int,notes:string[]}
	 */
	private static function apply_site( $overwrite, $write ) {
		$site    = self::site_fields();
		$current = WD_SEO_Options::get_all();
		$defs    = WD_SEO_Options::defaults();
		$save    = array();
		$skipped = 0;
		$count   = 0;

		foreach ( $site['updates'] as $key => $value ) {
			if ( in_array( $key, array( 'post_type_templates', 'taxonomy_templates' ), true ) ) {
				$existing = isset( $current[ $key ] ) && is_array( $current[ $key ] ) ? $current[ $key ] : array();
				$merged   = $existing;
				foreach ( $value as $slug => $tpl ) {
					$default   = isset( $defs[ $key ][ $slug ] ) ? $defs[ $key ][ $slug ] : null;
					$is_custom = isset( $existing[ $slug ] ) && $existing[ $slug ] !== $default;
					if ( ! $overwrite && $is_custom ) {
						++$skipped;
						continue;
					}
					if ( ! isset( $existing[ $slug ] ) || $existing[ $slug ] !== $tpl ) {
						$merged[ $slug ] = $tpl;
						++$count;
					}
				}
				$save[ $key ] = $merged;
				continue;
			}
			$default = $defs[ $key ] ?? '';
			$now     = $current[ $key ] ?? '';
			if ( ! $overwrite && $now !== $default && '' !== $now && false !== $now ) {
				++$skipped;
				continue;
			}
			if ( $now !== $value ) {
				$save[ $key ] = $value;
				++$count;
			}
		}

		if ( $write && ! empty( $save ) ) {
			WD_SEO_Options::update( $save );
		}

		$front_fields = $site['front_social'];
		if ( $site['front_id'] && '' !== $site['front_title'] ) {
			$front_fields = array_merge( array( 'title' => $site['front_title'] ), $front_fields );
		}
		if ( $site['front_id'] && $front_fields ) {
			$r        = self::apply( 'post', $site['front_id'], $front_fields, $overwrite, $write );
			$count   += $r['imported'];
			$skipped += $r['skipped'];
		}

		return array(
			'imported' => $count,
			'skipped'  => $skipped,
			'notes'    => $site['notes'],
		);
	}

	/**
	 * Items Yoast stores that WD SEO cannot represent.
	 *
	 * @param string $only Restrict posts to one post type.
	 * @return string[]
	 */
	private static function unmapped( $only = '' ) {
		global $wpdb;
		$out  = array();
		$like = $wpdb->esc_like( '_yoast_wpseo_primary_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$primary = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s AND meta_value <> ''", $like ) );
		if ( $primary ) {
			/* translators: %d: number of posts. */
			$out[] = sprintf( __( 'Primary category/term selections on %d posts (WD SEO has no primary term setting).', 'wd-seo' ), $primary );
		}
		$types = self::post_types( $only );
		if ( ! empty( $types ) ) {
			$keys = array_keys( self::$post_map );
			$in_k = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			$in_t = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$other = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(DISTINCT p.ID) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE m.meta_key IN ({$in_k}) AND m.meta_value <> '' AND p.post_type NOT IN ({$in_t})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
					array_merge( $keys, $types )
				)
			);
			if ( $other ) {
				/* translators: %d: number of items. */
				$out[] = sprintf( __( '%d items of other post types (attachments or non-public types) are not imported.', 'wd-seo' ), $other );
			}
		}
		$titles = get_option( 'wpseo_titles', array() );
		if ( is_array( $titles ) ) {
			foreach ( array( 'title-author-wpseo', 'title-archive-wpseo', 'title-search-wpseo', 'title-404-wpseo' ) as $key ) {
				if ( ! empty( $titles[ $key ] ) ) {
					$out[] = $key . ': ' . __( 'WD SEO has no template setting for this archive.', 'wd-seo' );
				}
			}
			foreach ( $titles as $key => $value ) {
				if ( str_starts_with( (string) $key, 'noindex-' ) && ! empty( $value ) && ! in_array( $key, array( 'noindex-author-wpseo', 'noindex-archive-wpseo', 'noindex-author-noposts-wpseo' ), true ) ) {
					$out[] = $key . ': ' . __( 'no matching WD SEO setting.', 'wd-seo' );
				}
			}
		}
		return $out;
	}

	/**
	 * Preview the import without writing anything.
	 *
	 * @param array<string, mixed> $args Arguments: overwrite, post_type.
	 * @return array<string, mixed>
	 */
	public static function preview( array $args ) {
		$args  = self::args( $args );
		$posts = self::post_ids( $args['post_type'] );
		$terms = '' === $args['post_type'] ? self::term_refs() : array();

		$post_fields = 0;
		$post_skip   = 0;
		$notes       = array();
		foreach ( $posts as $id ) {
			$f            = self::post_fields( $id );
			$r            = self::apply( 'post', $id, $f['fields'], $args['overwrite'], false );
			$post_fields += $r['imported'];
			$post_skip   += $r['skipped'];
			$notes        = array_merge( $notes, $f['notes'] );
		}
		$term_fields = 0;
		$term_skip   = 0;
		foreach ( $terms as $ref ) {
			$f            = self::term_fields( $ref );
			$r            = self::apply( 'term', $ref['term_id'], $f['fields'], $args['overwrite'], false );
			$term_fields += $r['imported'];
			$term_skip   += $r['skipped'];
			$notes        = array_merge( $notes, $f['notes'] );
		}
		$site = '' === $args['post_type'] ? self::apply_site( $args['overwrite'], false ) : array(
			'imported' => 0,
			'skipped'  => 0,
			'notes'    => array(),
		);

		return array(
			'posts'         => count( $posts ),
			'post_fields'   => $post_fields,
			'post_skipped'  => $post_skip,
			'terms'         => count( $terms ),
			'term_fields'   => $term_fields,
			'term_skipped'  => $term_skip,
			'site_fields'   => $site['imported'],
			'site_skipped'  => $site['skipped'],
			'unconvertible' => array_merge( $notes, $site['notes'] ),
			'unmapped'      => self::unmapped( $args['post_type'] ),
			'total_steps'   => count( $posts ) + count( $terms ) + 1,
		);
	}

	/**
	 * Run one import batch.
	 *
	 * @param string               $phase  site, posts, or terms.
	 * @param int                  $offset Offset within the phase.
	 * @param array<string, mixed> $args   Arguments: overwrite, post_type.
	 * @return array<string, mixed>
	 */
	public static function run_batch( $phase, $offset, array $args ) {
		$args     = self::args( $args );
		$imported = 0;
		$skipped  = 0;
		$notes    = array();
		$done     = 0;

		if ( 'site' === $phase ) {
			if ( '' === $args['post_type'] ) {
				$r        = self::apply_site( $args['overwrite'], true );
				$imported = $r['imported'];
				$skipped  = $r['skipped'];
				$notes    = $r['notes'];
			}
			return array(
				'phase'      => 'posts',
				'offset'     => 0,
				'done_steps' => 1,
				'imported'   => $imported,
				'skipped'    => $skipped,
				'notes'      => $notes,
				'finished'   => false,
			);
		}

		if ( 'posts' === $phase ) {
			$ids   = self::post_ids( $args['post_type'] );
			$slice = array_slice( $ids, $offset, self::BATCH );
			foreach ( $slice as $id ) {
				$f         = self::post_fields( $id );
				$r         = self::apply( 'post', $id, $f['fields'], $args['overwrite'], true );
				$imported += $r['imported'];
				$skipped  += $r['skipped'];
				$notes     = array_merge( $notes, $f['notes'] );
			}
			$done = count( $slice );
			$next = $offset + $done;
			$more = $next < count( $ids );
			return array(
				'phase'      => $more ? 'posts' : 'terms',
				'offset'     => $more ? $next : 0,
				'done_steps' => $done,
				'imported'   => $imported,
				'skipped'    => $skipped,
				'notes'      => $notes,
				'finished'   => false,
			);
		}

		$refs  = '' === $args['post_type'] ? self::term_refs() : array();
		$slice = array_slice( $refs, $offset, self::BATCH );
		foreach ( $slice as $ref ) {
			$f         = self::term_fields( $ref );
			$r         = self::apply( 'term', $ref['term_id'], $f['fields'], $args['overwrite'], true );
			$imported += $r['imported'];
			$skipped  += $r['skipped'];
			$notes     = array_merge( $notes, $f['notes'] );
		}
		$done = count( $slice );
		$next = $offset + $done;
		return array(
			'phase'      => 'terms',
			'offset'     => $next,
			'done_steps' => $done,
			'imported'   => $imported,
			'skipped'    => $skipped,
			'notes'      => $notes,
			'finished'   => $next >= count( $refs ),
		);
	}
}
