<?php
/**
 * Options management and sanitization for WD SEO.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles reading, writing, and sanitizing plugin options.
 */
class WD_SEO_Options {

	/**
	 * Available title separators.
	 *
	 * @return array<string, string>
	 */
	public static function separators() {
		return array(
			'hyphen' => '-',
			'pipe'   => '|',
			'ndash'  => '–',
			'mdash'  => '—',
			'middot' => '·',
			'bull'   => '•',
			'raquo'  => '»',
		);
	}

	/**
	 * Default options array.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			// General / Titles.
			'title_separator'            => 'hyphen',
			'home_title'                 => '',
			'home_description'           => '',
			'post_type_templates'        => array(
				'post' => '%%title%% %%sep%% %%sitename%%',
				'page' => '%%title%% %%sep%% %%sitename%%',
			),
			'taxonomy_templates'         => array(
				'category' => '%%term%% %%sep%% %%sitename%%',
				'post_tag' => '%%term%% %%sep%% %%sitename%%',
			),
			'noindex_post_types'         => array( 'attachment' ),
			'noindex_taxonomies'         => array( 'post_format' ),
			'noindex_search'             => true,
			'noindex_author'             => false,
			'noindex_date'               => false,

			// Social & Schema.
			'og_enabled'                 => true,
			'twitter_enabled'            => true,
			'twitter_card'               => 'summary_large_image',
			'twitter_site'               => '',
			'default_social_image'       => '',
			'schema_enabled'             => true,
			'schema_type'                => 'Organization',
			'schema_name'                => '',
			'schema_url'                 => '',
			'schema_logo'                => '',
			'schema_description'         => '',
			'schema_same_as'             => '',

			// Sitemaps.
			'sitemap_enabled'            => true,
			'sitemap_index_alias'        => true,
			'sitemap_exclude_post_types' => array( 'attachment' ),
			'sitemap_exclude_taxonomies' => array( 'post_format' ),
			'sitemap_exclude_posts'      => array(),
			'sitemap_exclude_terms'      => array(),
			'sitemap_exclude_users'      => true,

			// AI & llms.txt.
			'llms_enabled'               => true,
			'llms_full_enabled'          => true,
			'markdown_enabled'           => true,
			'markdown_post_types'        => array( 'post', 'page' ),
			'llms_post_types'            => array( 'post', 'page' ),
			'llms_cache_enabled'         => false,
			'llms_max_items'             => 500,
			'llms_full_max_items'        => 50,
			'llms_blockquote'            => '',
			'llms_intro'                 => '',
			'llms_featured_heading'      => '',
			'llms_featured_items'        => '',
			'llms_category_groups'       => '',
			'llms_optional_links'        => '',
			'llms_sitemap_path'          => '/sitemap_index.xml',

			// Optional PageSpeed Insights.
			'pagespeed_enabled'          => false,
			'pagespeed_schedule'         => 'weekly',
		);
	}

	/**
	 * Get all options merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all() {
		$saved = get_option( WD_SEO_OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), $saved );
	}

	/**
	 * Get a single option value.
	 *
	 * @param string $key      Option key.
	 * @param mixed  $fallback Fallback value.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::get_all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		return $fallback;
	}

	/**
	 * Update one or more options with sanitization.
	 *
	 * @param array<string, mixed> $updates Partial or full options.
	 * @return array<string, mixed> Resulting saved options.
	 */
	public static function update( array $updates ) {
		$current   = self::get_all();
		$merged    = array_merge( $current, $updates );
		$sanitized = self::sanitize( $merged );
		update_option( WD_SEO_OPTION_KEY, $sanitized, true );
		WD_SEO_LLMS::flush_cache();
		return $sanitized;
	}

	/**
	 * Get the active title separator character.
	 *
	 * @return string
	 */
	public static function get_separator_char() {
		$seps = self::separators();
		$key  = self::get( 'title_separator', 'hyphen' );
		return isset( $seps[ $key ] ) ? $seps[ $key ] : '-';
	}

	/**
	 * Public post types relevant for SEO.
	 *
	 * @param bool $include_attachment Include attachment post type.
	 * @return array<string, WP_Post_Type>
	 */
	public static function get_public_post_types( $include_attachment = false ) {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		if ( ! $include_attachment ) {
			unset( $types['attachment'] );
		}
		return $types;
	}

	/**
	 * Keep only registered public post types other than attachments.
	 *
	 * @param mixed $values Array or comma-separated list of post type slugs.
	 * @return string[]
	 */
	public static function sanitize_llms_post_types( $values ) {
		if ( is_string( $values ) ) {
			$values = explode( ',', $values );
		}
		if ( ! is_array( $values ) ) {
			return array();
		}
		$public = self::get_public_post_types( false );
		$out    = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) ) {
				continue;
			}
			$value = trim( $value );
			if ( isset( $public[ $value ] ) && ! in_array( $value, $out, true ) ) {
				$out[] = $value;
			}
		}
		return $out;
	}

	/**
	 * JSON schema for the llms.txt post type selection.
	 *
	 * @return array<string, mixed>
	 */
	public static function llms_post_types_schema() {
		return array(
			'type'        => 'array',
			'description' => 'Public post types included in /llms.txt and /llms-full.txt. Defaults to post and page; other types must be selected. Attachments are excluded. An empty array includes no automatic content.',
			'items'       => array(
				'type' => 'string',
				'enum' => array_values( array_keys( self::get_public_post_types( false ) ) ),
			),
			'uniqueItems' => true,
			'default'     => array( 'post', 'page' ),
		);
	}

	/**
	 * Public taxonomies relevant for SEO.
	 *
	 * @return array<string, WP_Taxonomy>
	 */
	public static function get_public_taxonomies() {
		$taxes = get_taxonomies( array( 'public' => true ), 'objects' );
		unset( $taxes['post_format'] );
		return $taxes;
	}

	/**
	 * Sanitize the full options array.
	 *
	 * @param mixed $input Raw option input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ) {
		if ( ! is_array( $input ) ) {
			return self::defaults();
		}

		$defaults = self::defaults();
		$out      = array();

		$seps                   = self::separators();
		$sep                    = isset( $input['title_separator'] ) ? sanitize_key( $input['title_separator'] ) : $defaults['title_separator'];
		$out['title_separator'] = isset( $seps[ $sep ] ) ? $sep : 'hyphen';

		$out['home_title']       = isset( $input['home_title'] ) ? sanitize_text_field( $input['home_title'] ) : '';
		$out['home_description'] = isset( $input['home_description'] ) ? sanitize_textarea_field( $input['home_description'] ) : '';

		// Templates.
		$out['post_type_templates'] = array();
		if ( isset( $input['post_type_templates'] ) && is_array( $input['post_type_templates'] ) ) {
			foreach ( $input['post_type_templates'] as $pt => $tpl ) {
				$out['post_type_templates'][ sanitize_key( $pt ) ] = sanitize_text_field( $tpl );
			}
		}

		$out['taxonomy_templates'] = array();
		if ( isset( $input['taxonomy_templates'] ) && is_array( $input['taxonomy_templates'] ) ) {
			foreach ( $input['taxonomy_templates'] as $tax => $tpl ) {
				$out['taxonomy_templates'][ sanitize_key( $tax ) ] = sanitize_text_field( $tpl );
			}
		}

		// String list arrays.
		$slug_arrays = array(
			'noindex_post_types',
			'noindex_taxonomies',
			'sitemap_exclude_post_types',
			'sitemap_exclude_taxonomies',
			'markdown_post_types',
		);
		foreach ( $slug_arrays as $key ) {
			$vals        = isset( $input[ $key ] ) && is_array( $input[ $key ] ) ? $input[ $key ] : array();
			$out[ $key ] = array_values( array_unique( array_filter( array_map( 'sanitize_key', $vals ) ) ) );
		}

		// Int ID arrays.
		$int_arrays = array( 'sitemap_exclude_posts', 'sitemap_exclude_terms' );
		foreach ( $int_arrays as $key ) {
			$vals = isset( $input[ $key ] ) ? $input[ $key ] : array();
			if ( is_string( $vals ) ) {
				$vals = array_filter( array_map( 'trim', explode( ',', $vals ) ) );
			}
			if ( ! is_array( $vals ) ) {
				$vals = array();
			}
			$out[ $key ] = array_values( array_unique( array_filter( array_map( 'absint', $vals ) ) ) );
		}

		// Booleans.
		$bools = array(
			'noindex_search',
			'noindex_author',
			'noindex_date',
			'og_enabled',
			'twitter_enabled',
			'schema_enabled',
			'sitemap_enabled',
			'sitemap_index_alias',
			'sitemap_exclude_users',
			'llms_enabled',
			'llms_full_enabled',
			'markdown_enabled',
			'llms_cache_enabled',
		);
		foreach ( $bools as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] );
		}

		// Social & Schema strings.
		$card                = isset( $input['twitter_card'] ) ? sanitize_key( $input['twitter_card'] ) : 'summary_large_image';
		$out['twitter_card'] = in_array( $card, array( 'summary', 'summary_large_image' ), true ) ? $card : 'summary_large_image';

		$out['twitter_site']         = isset( $input['twitter_site'] ) ? sanitize_text_field( $input['twitter_site'] ) : '';
		$out['default_social_image'] = isset( $input['default_social_image'] ) ? esc_url_raw( $input['default_social_image'] ) : '';

		$schema_type        = isset( $input['schema_type'] ) ? sanitize_text_field( $input['schema_type'] ) : 'Organization';
		$out['schema_type'] = in_array( $schema_type, array( 'Organization', 'Person' ), true ) ? $schema_type : 'Organization';

		$out['schema_name']        = isset( $input['schema_name'] ) ? sanitize_text_field( $input['schema_name'] ) : '';
		$out['schema_url']         = isset( $input['schema_url'] ) ? esc_url_raw( $input['schema_url'] ) : '';
		$out['schema_logo']        = isset( $input['schema_logo'] ) ? esc_url_raw( $input['schema_logo'] ) : '';
		$out['schema_description'] = isset( $input['schema_description'] ) ? sanitize_textarea_field( $input['schema_description'] ) : '';
		$out['schema_same_as']     = isset( $input['schema_same_as'] ) ? sanitize_textarea_field( $input['schema_same_as'] ) : '';

		// AI & llms.txt text areas (preserve newlines & markdown formatting).
		$out['llms_blockquote']       = isset( $input['llms_blockquote'] ) ? trim( (string) wp_unslash( $input['llms_blockquote'] ) ) : '';
		$out['llms_intro']            = isset( $input['llms_intro'] ) ? trim( (string) wp_unslash( $input['llms_intro'] ) ) : '';
		$out['llms_featured_heading'] = isset( $input['llms_featured_heading'] ) ? sanitize_text_field( $input['llms_featured_heading'] ) : '';
		$out['llms_featured_items']   = isset( $input['llms_featured_items'] ) ? trim( (string) wp_unslash( $input['llms_featured_items'] ) ) : '';
		$out['llms_category_groups']  = isset( $input['llms_category_groups'] ) ? trim( (string) wp_unslash( $input['llms_category_groups'] ) ) : '';
		$out['llms_optional_links']   = isset( $input['llms_optional_links'] ) ? trim( (string) wp_unslash( $input['llms_optional_links'] ) ) : '';
		$out['llms_sitemap_path']     = isset( $input['llms_sitemap_path'] ) ? sanitize_text_field( $input['llms_sitemap_path'] ) : '/sitemap_index.xml';
		$out['llms_post_types']       = array_key_exists( 'llms_post_types', $input ) ? self::sanitize_llms_post_types( $input['llms_post_types'] ) : array( 'post', 'page' );
		$out['llms_max_items']        = isset( $input['llms_max_items'] ) ? max( 1, min( 5000, absint( $input['llms_max_items'] ) ) ) : 500;
		$out['llms_full_max_items']   = isset( $input['llms_full_max_items'] ) ? max( 1, min( 1000, absint( $input['llms_full_max_items'] ) ) ) : 50;

		$out['pagespeed_enabled']  = ! empty( $input['pagespeed_enabled'] );
		$schedule                  = isset( $input['pagespeed_schedule'] ) ? sanitize_key( $input['pagespeed_schedule'] ) : 'weekly';
		$out['pagespeed_schedule'] = in_array( $schedule, array( 'weekly', 'monthly', 'off' ), true ) ? $schedule : 'weekly';

		return $out;
	}
}
