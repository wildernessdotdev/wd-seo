<?php
/**
 * XML Sitemap controls built on WordPress Core wp-sitemap.xml.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Enhances core wp-sitemap.xml with post type, taxonomy, post, term, and noindex exclusions.
 */
class WD_SEO_Sitemap {

	/**
	 * Register sitemap hooks.
	 */
	public static function init() {
		add_filter( 'wp_sitemaps_enabled', array( __CLASS__, 'filter_enabled' ) );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'filter_providers' ), 10, 2 );
		add_filter( 'wp_sitemaps_post_types', array( __CLASS__, 'filter_post_types' ) );
		add_filter( 'wp_sitemaps_taxonomies', array( __CLASS__, 'filter_taxonomies' ) );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'filter_posts_query_args' ), 10, 2 );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( __CLASS__, 'filter_taxonomies_query_args' ), 10, 2 );

		// Optional /sitemap_index.xml alias so legacy links & Search Console entries resolve cleanly.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect_sitemap_index' ), 0 );
	}

	/**
	 * Enable or disable core sitemaps.
	 *
	 * @param bool $enabled Current status.
	 * @return bool
	 */
	public static function filter_enabled( $enabled ) {
		return (bool) WD_SEO_Options::get( 'sitemap_enabled', true );
	}

	/**
	 * Optionally disable the users sitemap provider.
	 *
	 * @param WP_Sitemaps_Provider $provider Provider instance.
	 * @param string               $name     Provider name.
	 * @return WP_Sitemaps_Provider|false
	 */
	public static function filter_providers( $provider, $name ) {
		if ( 'users' === $name && WD_SEO_Options::get( 'sitemap_exclude_users', true ) ) {
			return false;
		}
		return $provider;
	}

	/**
	 * Exclude configured or noindex post types from sitemaps.
	 *
	 * @param array<string, WP_Post_Type> $post_types Registered post types.
	 * @return array<string, WP_Post_Type>
	 */
	public static function filter_post_types( $post_types ) {
		$excluded = array_unique(
			array_merge(
				(array) WD_SEO_Options::get( 'sitemap_exclude_post_types', array( 'attachment' ) ),
				(array) WD_SEO_Options::get( 'noindex_post_types', array( 'attachment' ) )
			)
		);
		foreach ( $excluded as $pt ) {
			unset( $post_types[ $pt ] );
		}
		return $post_types;
	}

	/**
	 * Exclude configured or noindex taxonomies from sitemaps.
	 *
	 * @param array<string, WP_Taxonomy> $taxonomies Registered taxonomies.
	 * @return array<string, WP_Taxonomy>
	 */
	public static function filter_taxonomies( $taxonomies ) {
		$excluded = array_unique(
			array_merge(
				(array) WD_SEO_Options::get( 'sitemap_exclude_taxonomies', array( 'post_format' ) ),
				(array) WD_SEO_Options::get( 'noindex_taxonomies', array( 'post_format' ) )
			)
		);
		foreach ( $excluded as $tax ) {
			unset( $taxonomies[ $tax ] );
		}
		return $taxonomies;
	}

	/**
	 * Exclude individual posts, noindex posts, and password-protected posts.
	 *
	 * @param array<string, mixed> $args      WP_Query args.
	 * @param string               $post_type Post type slug.
	 * @return array<string, mixed>
	 */
	public static function filter_posts_query_args( $args, $post_type ) {
		$excluded_ids = (array) WD_SEO_Options::get( 'sitemap_exclude_posts', array() );

		// Also exclude posts flagged with _wd_seo_noindex or _wd_seo_sitemap_exclude.
		$meta_excluded = get_posts(
			array(
				'post_type'      => $post_type,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'   => '_wd_seo_noindex',
						'value' => '1',
					),
					array(
						'key'   => '_wd_seo_sitemap_exclude',
						'value' => '1',
					),
				),
			)
		);

		$all_excluded = array_values( array_unique( array_filter( array_map( 'absint', array_merge( $excluded_ids, $meta_excluded ) ) ) ) );

		if ( ! empty( $all_excluded ) ) {
			$existing             = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $all_excluded ) ) );
		}

		$args['has_password'] = false;

		return $args;
	}

	/**
	 * Exclude individual terms and noindex terms.
	 *
	 * @param array<string, mixed> $args     get_terms args.
	 * @param string               $taxonomy Taxonomy slug.
	 * @return array<string, mixed>
	 */
	public static function filter_taxonomies_query_args( $args, $taxonomy ) {
		$excluded_ids = (array) WD_SEO_Options::get( 'sitemap_exclude_terms', array() );

		$meta_excluded = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
				'fields'     => 'ids',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'OR',
					array(
						'key'   => '_wd_seo_noindex',
						'value' => '1',
					),
					array(
						'key'   => '_wd_seo_sitemap_exclude',
						'value' => '1',
					),
				),
			)
		);

		if ( is_wp_error( $meta_excluded ) ) {
			$meta_excluded = array();
		}

		$all_excluded = array_values( array_unique( array_filter( array_map( 'absint', array_merge( $excluded_ids, $meta_excluded ) ) ) ) );

		if ( ! empty( $all_excluded ) ) {
			$existing        = isset( $args['exclude'] ) ? (array) $args['exclude'] : array();
			$args['exclude'] = array_values( array_unique( array_merge( $existing, $all_excluded ) ) );
		}

		return $args;
	}

	/**
	 * Redirect /sitemap_index.xml to /wp-sitemap.xml when enabled.
	 */
	public static function maybe_redirect_sitemap_index() {
		if ( ! WD_SEO_Options::get( 'sitemap_enabled', true ) || ! WD_SEO_Options::get( 'sitemap_index_alias', true ) ) {
			return;
		}
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		if ( '/sitemap_index.xml' === $path ) {
			wp_safe_redirect( home_url( '/wp-sitemap.xml' ), 301 );
			exit;
		}
	}

	/**
	 * Return current sitemap configuration summary (used by CLI & Abilities).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config() {
		return array(
			'enabled'            => (bool) WD_SEO_Options::get( 'sitemap_enabled', true ),
			'url'                => home_url( '/wp-sitemap.xml' ),
			'index_alias'        => (bool) WD_SEO_Options::get( 'sitemap_index_alias', true ),
			'exclude_users'      => (bool) WD_SEO_Options::get( 'sitemap_exclude_users', true ),
			'exclude_post_types' => (array) WD_SEO_Options::get( 'sitemap_exclude_post_types', array( 'attachment' ) ),
			'exclude_taxonomies' => (array) WD_SEO_Options::get( 'sitemap_exclude_taxonomies', array( 'post_format' ) ),
			'exclude_posts'      => (array) WD_SEO_Options::get( 'sitemap_exclude_posts', array() ),
			'exclude_terms'      => (array) WD_SEO_Options::get( 'sitemap_exclude_terms', array() ),
		);
	}
}
