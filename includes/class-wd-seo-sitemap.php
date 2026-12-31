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
		add_filter( 'posts_where', array( __CLASS__, 'filter_posts_where' ), 10, 2 );
		add_filter( 'terms_clauses', array( __CLASS__, 'filter_terms_clauses' ), 10, 3 );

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
		unset( $enabled );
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
	 * Exclude individual posts, noindex posts, and password-protected posts without unbounded queries.
	 *
	 * @param array<string, mixed> $args      WP_Query args.
	 * @param string               $post_type Post type slug.
	 * @return array<string, mixed>
	 */
	public static function filter_posts_query_args( $args, $post_type ) {
		unset( $post_type );
		$excluded_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) WD_SEO_Options::get( 'sitemap_exclude_posts', array() ) ) ) ) );

		if ( ! empty( $excluded_ids ) ) {
			$existing             = isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array();
			$args['post__not_in'] = array_values( array_unique( array_merge( $existing, $excluded_ids ) ) );
		}

		$args['has_password']       = false;
		$args['wd_seo_sitemap_sql'] = true;

		return $args;
	}

	/**
	 * Add an indexed NOT EXISTS check for _wd_seo_noindex / _wd_seo_sitemap_exclude on sitemap queries.
	 *
	 * @param string   $where Existing WHERE clause.
	 * @param WP_Query $query Current query.
	 * @return string
	 */
	public static function filter_posts_where( $where, $query ) {
		if ( ! ( $query instanceof WP_Query ) || ! $query->get( 'wd_seo_sitemap_sql' ) ) {
			return $where;
		}
		global $wpdb;
		$where .= " AND NOT EXISTS (SELECT 1 FROM {$wpdb->postmeta} wdpm WHERE wdpm.post_id = {$wpdb->posts}.ID AND wdpm.meta_key IN ('_wd_seo_noindex','_wd_seo_sitemap_exclude') AND wdpm.meta_value = '1')";
		return $where;
	}

	/**
	 * Exclude individual terms and noindex terms without unbounded get_terms calls.
	 *
	 * @param array<string, mixed> $args     get_terms args.
	 * @param string               $taxonomy Taxonomy slug.
	 * @return array<string, mixed>
	 */
	public static function filter_taxonomies_query_args( $args, $taxonomy ) {
		unset( $taxonomy );
		$excluded_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) WD_SEO_Options::get( 'sitemap_exclude_terms', array() ) ) ) ) );

		if ( ! empty( $excluded_ids ) ) {
			$existing        = isset( $args['exclude'] ) ? (array) $args['exclude'] : array();
			$args['exclude'] = array_values( array_unique( array_merge( $existing, $excluded_ids ) ) );
		}

		$args['wd_seo_sitemap_sql'] = true;

		return $args;
	}

	/**
	 * Add an indexed NOT EXISTS check for term meta exclusions on sitemap term queries.
	 *
	 * @param array<string, string> $clauses    SQL clauses.
	 * @param string[]              $taxonomies Taxonomies.
	 * @param array<string, mixed>  $args       WP_Term_Query args.
	 * @return array<string, string>
	 */
	public static function filter_terms_clauses( $clauses, $taxonomies, $args ) {
		unset( $taxonomies );
		if ( empty( $args['wd_seo_sitemap_sql'] ) ) {
			return $clauses;
		}
		global $wpdb;
		$clauses['where'] .= " AND NOT EXISTS (SELECT 1 FROM {$wpdb->termmeta} wdtm WHERE wdtm.term_id = t.term_id AND wdtm.meta_key IN ('_wd_seo_noindex','_wd_seo_sitemap_exclude') AND wdtm.meta_value = '1')";
		return $clauses;
	}

	/**
	 * Redirect /sitemap_index.xml to /wp-sitemap.xml when enabled.
	 * Also redirect Yoast sub-sitemaps such as /post-sitemap.xml when Yoast is inactive.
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

		// Legacy Yoast sub-sitemaps, only once Yoast is no longer active.
		if ( defined( 'WPSEO_VERSION' ) || ! preg_match( '#^/([a-z0-9_-]+)-sitemap(\d*)\.xml$#i', $path, $m ) ) {
			return;
		}
		$name = strtolower( $m[1] );
		$page = '' !== $m[2] ? max( 1, (int) $m[2] ) : 1;
		if ( 'author' === $name ) {
			$target = '/wp-sitemap-users-' . $page . '.xml';
		} elseif ( post_type_exists( $name ) ) {
			$target = '/wp-sitemap-posts-' . $name . '-' . $page . '.xml';
		} elseif ( taxonomy_exists( $name ) ) {
			$target = '/wp-sitemap-taxonomies-' . $name . '-' . $page . '.xml';
		} else {
			return;
		}
		wp_safe_redirect( home_url( $target ), 301 );
		exit;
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
