<?php
/**
 * WP-CLI commands for WD SEO (wp wd-seo ...).
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WP_CLI' ) ) {
	return;
}

/**
 * Manage WD SEO site settings, post/term/CPT SEO metadata, sitemaps, llms.txt, Markdown, and audits.
 */
class WD_SEO_CLI {

	/**
	 * Get or set site-level WD SEO settings.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : Action to perform: get or set.
	 *
	 * [<key>]
	 * : Option key (required for set; optional for get).
	 *
	 * [<value>]
	 * : Value to set (JSON supported for arrays/booleans).
	 *
	 * [--format=<format>]
	 * : Output format for get (json, table). Default: json.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wd-seo site get
	 *     wp wd-seo site get home_description
	 *     wp wd-seo site set home_description "Lean WordPress engineering notes."
	 *     wp wd-seo site get llms_post_types
	 *     wp wd-seo site set llms_post_types post,page,tpd_recipe
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function site( $args, $assoc_args ) {
		$action = isset( $args[0] ) ? $args[0] : 'get';
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'json';

		if ( 'get' === $action ) {
			$all = WD_SEO_Options::get_all();
			if ( isset( $args[1] ) ) {
				$key = sanitize_key( $args[1] );
				if ( ! array_key_exists( $key, $all ) ) {
					WP_CLI::error( "Unknown option key: {$key}" );
				}
				WP_CLI::line( wp_json_encode( $all[ $key ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
				return;
			}
			if ( 'table' === $format ) {
				$rows = array();
				foreach ( $all as $k => $v ) {
					$rows[] = array(
						'key'   => $k,
						'value' => is_scalar( $v ) ? ( is_bool( $v ) ? ( $v ? 'true' : 'false' ) : (string) $v ) : wp_json_encode( $v ),
					);
				}
				WP_CLI\Utils\format_items( 'table', $rows, array( 'key', 'value' ) );
			} else {
				WP_CLI::line( wp_json_encode( $all, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			}
			return;
		}

		if ( 'set' === $action ) {
			if ( count( $args ) < 3 ) {
				WP_CLI::error( 'Usage: wp wd-seo site set <key> <value>' );
			}
			$key      = sanitize_key( $args[1] );
			$defaults = WD_SEO_Options::defaults();
			if ( ! array_key_exists( $key, $defaults ) ) {
				WP_CLI::error( "Unknown option key: {$key}" );
			}
			$raw = $args[2];
			if ( is_bool( $defaults[ $key ] ) ) {
				$val = filter_var( $raw, FILTER_VALIDATE_BOOLEAN );
			} elseif ( is_array( $defaults[ $key ] ) ) {
				$decoded = json_decode( $raw, true );
				$val     = is_array( $decoded ) ? $decoded : array_map( 'trim', explode( ',', $raw ) );
			} else {
				$val = $raw;
			}
			if ( 'llms_post_types' === $key ) {
				$val = self::validate_llms_post_types( $val );
			}
			WD_SEO_Options::update( array( $key => $val ) );
			WP_CLI::success( "Updated site option '{$key}'." );
			return;
		}

		WP_CLI::error( "Unknown site action: {$action}. Use get or set." );
	}

	/**
	 * Validate an explicit list of llms post types.
	 *
	 * @param array $values Requested post types.
	 * @return string[]
	 */
	private static function validate_llms_post_types( array $values ) {
		$values = array_values(
			array_filter(
				$values,
				static function ( $v ) {
					return '' !== $v;
				}
			)
		);
		$clean  = WD_SEO_Options::sanitize_llms_post_types( $values );
		foreach ( $values as $v ) {
			if ( ! is_string( $v ) || ! in_array( trim( $v ), $clean, true ) ) {
				WP_CLI::error( 'Invalid llms post type: ' . ( is_scalar( $v ) ? (string) $v : wp_json_encode( $v ) ) . '. Available: ' . implode( ', ', array_keys( WD_SEO_Options::get_public_post_types( false ) ) ) );
			}
		}
		return $clean;
	}

	/**
	 * Get or set SEO fields for a single post or page.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : get or set.
	 *
	 * <post_id>
	 * : Post ID.
	 *
	 * [--title=<title>]
	 * : Custom SEO title.
	 *
	 * [--description=<description>]
	 * : Custom meta description.
	 *
	 * [--canonical=<url>]
	 * : Custom canonical URL.
	 *
	 * [--noindex=<bool>]
	 * : Set noindex (0 or 1).
	 *
	 * [--nofollow=<bool>]
	 * : Set nofollow (0 or 1).
	 *
	 * [--og-title=<title>]
	 * : Custom Open Graph title.
	 *
	 * [--og-description=<description>]
	 * : Custom Open Graph description.
	 *
	 * [--og-image=<url>]
	 * : Custom Open Graph image URL.
	 *
	 * [--sitemap-exclude=<bool>]
	 * : Exclude from sitemap (0 or 1).
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function post( $args, $assoc_args ) {
		if ( count( $args ) < 2 ) {
			WP_CLI::error( 'Usage: wp wd-seo post <get|set> <post_id> [--field=value]' );
		}
		$action  = $args[0];
		$post_id = absint( $args[1] );
		$post    = get_post( $post_id );
		if ( ! ( $post instanceof WP_Post ) ) {
			WP_CLI::error( "Post {$post_id} not found." );
		}

		if ( 'get' === $action ) {
			$data = array(
				'id'                   => $post->ID,
				'post_type'            => $post->post_type,
				'meta'                 => WD_SEO_Meta::get_post_seo( $post->ID ),
				'resolved_title'       => WD_SEO_Meta::resolve_post_title( $post ),
				'resolved_description' => WD_SEO_Meta::resolve_post_description( $post ),
			);
			WP_CLI::line( wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		if ( 'set' === $action ) {
			$map     = array(
				'title'           => 'title',
				'description'     => 'description',
				'canonical'       => 'canonical',
				'noindex'         => 'noindex',
				'nofollow'        => 'nofollow',
				'og-title'        => 'og_title',
				'og-description'  => 'og_description',
				'og-image'        => 'og_image',
				'sitemap-exclude' => 'sitemap_exclude',
			);
			$updates = array();
			foreach ( $map as $flag => $field ) {
				if ( isset( $assoc_args[ $flag ] ) ) {
					$updates[ $field ] = $assoc_args[ $flag ];
				}
			}
			if ( empty( $updates ) ) {
				WP_CLI::error( 'No fields provided to update.' );
			}
			$updated = WD_SEO_Meta::update_post_seo( $post->ID, $updates );
			WP_CLI::success( "Updated SEO fields for post {$post->ID}." );
			WP_CLI::line( wp_json_encode( $updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		WP_CLI::error( "Unknown post action: {$action}. Use get or set." );
	}

	/**
	 * Get or set SEO fields for a taxonomy term.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : get or set.
	 *
	 * <term_id>
	 * : Term ID.
	 *
	 * [--title=<title>]
	 * : Custom SEO title.
	 *
	 * [--description=<description>]
	 * : Custom meta description.
	 *
	 * [--canonical=<url>]
	 * : Custom canonical URL.
	 *
	 * [--noindex=<bool>]
	 * : Set noindex (0 or 1).
	 *
	 * [--nofollow=<bool>]
	 * : Set nofollow (0 or 1).
	 *
	 * [--og-title=<title>]
	 * : Custom OG title.
	 *
	 * [--og-description=<description>]
	 * : Custom OG description.
	 *
	 * [--og-image=<url>]
	 * : Custom OG image URL.
	 *
	 * [--sitemap-exclude=<bool>]
	 * : Exclude from sitemap (0 or 1).
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function term( $args, $assoc_args ) {
		if ( count( $args ) < 2 ) {
			WP_CLI::error( 'Usage: wp wd-seo term <get|set> <term_id> [--field=value]' );
		}
		$action  = $args[0];
		$term_id = absint( $args[1] );
		$term    = get_term( $term_id );
		if ( ! ( $term instanceof WP_Term ) ) {
			WP_CLI::error( "Term {$term_id} not found." );
		}

		if ( 'get' === $action ) {
			$data = array(
				'term_id'              => $term->term_id,
				'taxonomy'             => $term->taxonomy,
				'meta'                 => WD_SEO_Meta::get_term_seo( $term->term_id ),
				'resolved_title'       => WD_SEO_Meta::resolve_term_title( $term ),
				'resolved_description' => WD_SEO_Meta::resolve_term_description( $term ),
			);
			WP_CLI::line( wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		if ( 'set' === $action ) {
			$map     = array(
				'title'           => 'title',
				'description'     => 'description',
				'canonical'       => 'canonical',
				'noindex'         => 'noindex',
				'nofollow'        => 'nofollow',
				'og-title'        => 'og_title',
				'og-description'  => 'og_description',
				'og-image'        => 'og_image',
				'sitemap-exclude' => 'sitemap_exclude',
			);
			$updates = array();
			foreach ( $map as $flag => $field ) {
				if ( isset( $assoc_args[ $flag ] ) ) {
					$updates[ $field ] = $assoc_args[ $flag ];
				}
			}
			if ( empty( $updates ) ) {
				WP_CLI::error( 'No fields provided to update.' );
			}
			$updated = WD_SEO_Meta::update_term_seo( $term->term_id, $updates );
			WP_CLI::success( "Updated SEO fields for term {$term->term_id}." );
			WP_CLI::line( wp_json_encode( $updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		WP_CLI::error( "Unknown term action: {$action}. Use get or set." );
	}

	/**
	 * Get or set defaults for a post type (including CPTs).
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : get or set.
	 *
	 * <post_type>
	 * : Post type slug.
	 *
	 * [--title-template=<template>]
	 * : Title template (e.g. "%%title%% %%sep%% %%sitename%%").
	 *
	 * [--noindex=<bool>]
	 * : Default noindex (0 or 1).
	 *
	 * [--sitemap-exclude=<bool>]
	 * : Exclude post type from sitemap (0 or 1).
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function cpt( $args, $assoc_args ) {
		if ( count( $args ) < 2 ) {
			WP_CLI::error( 'Usage: wp wd-seo cpt <get|set> <post_type>' );
		}
		$action = $args[0];
		$pt     = sanitize_key( $args[1] );
		if ( ! post_type_exists( $pt ) ) {
			WP_CLI::error( "Post type '{$pt}' does not exist." );
		}

		$templates = (array) WD_SEO_Options::get( 'post_type_templates', array() );
		$noindex   = (array) WD_SEO_Options::get( 'noindex_post_types', array() );
		$excluded  = (array) WD_SEO_Options::get( 'sitemap_exclude_post_types', array() );

		if ( 'get' === $action ) {
			$data = array(
				'post_type'       => $pt,
				'title_template'  => isset( $templates[ $pt ] ) ? $templates[ $pt ] : '%%title%% %%sep%% %%sitename%%',
				'noindex'         => in_array( $pt, $noindex, true ),
				'sitemap_exclude' => in_array( $pt, $excluded, true ),
			);
			WP_CLI::line( wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		if ( 'set' === $action ) {
			$updates = array();
			if ( isset( $assoc_args['title-template'] ) ) {
				$templates[ $pt ]               = sanitize_text_field( $assoc_args['title-template'] );
				$updates['post_type_templates'] = $templates;
			}
			if ( isset( $assoc_args['noindex'] ) ) {
				$flag = filter_var( $assoc_args['noindex'], FILTER_VALIDATE_BOOLEAN );
				if ( $flag ) {
					$noindex[] = $pt;
				} else {
					$noindex = array_diff( $noindex, array( $pt ) );
				}
				$updates['noindex_post_types'] = array_values( array_unique( $noindex ) );
			}
			if ( isset( $assoc_args['sitemap-exclude'] ) ) {
				$flag = filter_var( $assoc_args['sitemap-exclude'], FILTER_VALIDATE_BOOLEAN );
				if ( $flag ) {
					$excluded[] = $pt;
				} else {
					$excluded = array_diff( $excluded, array( $pt ) );
				}
				$updates['sitemap_exclude_post_types'] = array_values( array_unique( $excluded ) );
			}
			if ( empty( $updates ) ) {
				WP_CLI::error( 'No fields provided to update.' );
			}
			WD_SEO_Options::update( $updates );
			WP_CLI::success( "Updated CPT SEO settings for '{$pt}'." );
			return;
		}

		WP_CLI::error( "Unknown cpt action: {$action}. Use get or set." );
	}

	/**
	 * Inspect or modify sitemap include/exclude rules.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : status, include, or exclude.
	 *
	 * [<type>]
	 * : Target type for include/exclude: post, term, post_type, or taxonomy.
	 *
	 * [<target>]
	 * : Post ID, term ID, post type slug, or taxonomy slug.
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function sitemap( $args, $assoc_args ) {
		unset( $assoc_args );
		$action = isset( $args[0] ) ? $args[0] : 'status';

		if ( 'status' === $action ) {
			WP_CLI::line( wp_json_encode( WD_SEO_Sitemap::get_config(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		if ( ! in_array( $action, array( 'include', 'exclude' ), true ) || count( $args ) < 3 ) {
			WP_CLI::error( 'Usage: wp wd-seo sitemap <status|include|exclude> [post|term|post_type|taxonomy] [id_or_slug]' );
		}

		$type    = sanitize_key( $args[1] );
		$target  = $args[2];
		$exclude = ( 'exclude' === $action );

		if ( 'post' === $type ) {
			$id = absint( $target );
			WD_SEO_Meta::update_post_seo( $id, array( 'sitemap_exclude' => $exclude ) );
			WP_CLI::success( sprintf( 'Post %d %s sitemap.', $id, $exclude ? 'excluded from' : 'included in' ) );
			return;
		}
		if ( 'term' === $type ) {
			$id = absint( $target );
			WD_SEO_Meta::update_term_seo( $id, array( 'sitemap_exclude' => $exclude ) );
			WP_CLI::success( sprintf( 'Term %d %s sitemap.', $id, $exclude ? 'excluded from' : 'included in' ) );
			return;
		}
		if ( 'post_type' === $type ) {
			$list = (array) WD_SEO_Options::get( 'sitemap_exclude_post_types', array() );
			$slug = sanitize_key( $target );
			$list = $exclude ? array_unique( array_merge( $list, array( $slug ) ) ) : array_diff( $list, array( $slug ) );
			WD_SEO_Options::update( array( 'sitemap_exclude_post_types' => array_values( $list ) ) );
			WP_CLI::success( sprintf( "Post type '%s' %s sitemap.", $slug, $exclude ? 'excluded from' : 'included in' ) );
			return;
		}
		if ( 'taxonomy' === $type ) {
			$list = (array) WD_SEO_Options::get( 'sitemap_exclude_taxonomies', array() );
			$slug = sanitize_key( $target );
			$list = $exclude ? array_unique( array_merge( $list, array( $slug ) ) ) : array_diff( $list, array( $slug ) );
			WD_SEO_Options::update( array( 'sitemap_exclude_taxonomies' => array_values( $list ) ) );
			WP_CLI::success( sprintf( "Taxonomy '%s' %s sitemap.", $slug, $exclude ? 'excluded from' : 'included in' ) );
			return;
		}

		WP_CLI::error( "Unknown sitemap target type: {$type}." );
	}

	/**
	 * Regenerate or preview /llms.txt and /llms-full.txt.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : regenerate, preview, or types.
	 *
	 * [<types>]
	 * : With types: comma-separated public post types to include, or none. Omit to show the current selection.
	 *
	 * [--full]
	 * : Preview llms-full.txt instead of llms.txt.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wd-seo llms types
	 *     wp wd-seo llms types post,page,tpd_recipe
	 *     wp wd-seo llms types none
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function llms( $args, $assoc_args ) {
		$action = isset( $args[0] ) ? $args[0] : 'preview';

		if ( 'types' === $action ) {
			if ( isset( $args[1] ) ) {
				$values = 'none' === $args[1] ? array() : array_map( 'trim', explode( ',', $args[1] ) );
				WD_SEO_Options::update( array( 'llms_post_types' => self::validate_llms_post_types( $values ) ) );
			}
			WP_CLI::line( wp_json_encode( WD_SEO_Options::get( 'llms_post_types' ), JSON_UNESCAPED_SLASHES ) );
			return;
		}

		if ( 'regenerate' === $action ) {
			$stats = WD_SEO_LLMS::regenerate();
			WP_CLI::success( sprintf( 'Regenerated llms.txt (%d bytes) and llms-full.txt (%d bytes).', $stats['llms_bytes'], $stats['llms_full_bytes'] ) );
			return;
		}

		if ( 'preview' === $action ) {
			$full = isset( $assoc_args['full'] );
			$text = $full ? WD_SEO_LLMS::generate_llms_full_txt( true ) : WD_SEO_LLMS::generate_llms_txt( true );
			WP_CLI::line( $text );
			return;
		}

		WP_CLI::error( "Unknown llms action: {$action}. Use regenerate, preview, or types." );
	}

	/**
	 * Preview rendered Markdown for a post or page by ID or slug.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : preview.
	 *
	 * <id_or_slug>
	 * : Post ID or slug.
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function markdown( $args, $assoc_args ) {
		unset( $assoc_args );
		if ( count( $args ) < 2 || 'preview' !== $args[0] ) {
			WP_CLI::error( 'Usage: wp wd-seo markdown preview <id_or_slug>' );
		}
		$target = $args[1];
		$post   = is_numeric( $target ) ? get_post( absint( $target ) ) : WD_SEO_Markdown::find_by_slug( $target );
		if ( ! ( $post instanceof WP_Post ) ) {
			WP_CLI::error( "Post '{$target}' not found." );
		}
		WP_CLI::line( WD_SEO_Markdown::render_document( $post ) );
	}

	/**
	 * Audit published content for missing or duplicate titles and descriptions.
	 *
	 * ## OPTIONS
	 *
	 * [--post-type=<types>]
	 * : Comma-separated post types. Defaults to all public non-attachment post types.
	 *
	 * [--rebuild]
	 * : Rebuild the stored SEO audit index in batches with a progress bar before reporting.
	 *
	 * [--batch-size=<n>]
	 * : Items per batch when using --rebuild. Default: 150.
	 *
	 * [--limit=<n>]
	 * : Max detail rows per section. Default: 50.
	 *
	 * [--format=<format>]
	 * : Output format (json, summary). Default: json.
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function audit( $args, $assoc_args ) {
		unset( $args );
		if ( ! empty( $assoc_args['rebuild'] ) ) {
			$batch_size = isset( $assoc_args['batch-size'] ) ? max( 10, min( 1000, absint( $assoc_args['batch-size'] ) ) ) : WD_SEO_Index::DEFAULT_BATCH;
			$state      = WD_SEO_Index::start_rebuild( false );
			$total      = max( 1, (int) $state['total'] );
			$progress   = WP_CLI\Utils\make_progress_bar( 'Rebuilding WD SEO audit index', $total );
			$prev       = 0;
			while ( 'running' === $state['status'] ) {
				$state = WD_SEO_Index::process_batch( $batch_size );
				$delta = max( 0, (int) $state['indexed'] - $prev );
				if ( $delta > 0 ) {
					$progress->tick( $delta );
					$prev = (int) $state['indexed'];
				}
			}
			$progress->finish();
			WP_CLI::success( sprintf( 'Indexed %d items (%d posts, %d terms).', (int) $state['indexed'], (int) $state['total_posts'], (int) $state['total_terms'] ) );
		}

		$types  = isset( $assoc_args['post-type'] ) ? array_map( 'trim', explode( ',', $assoc_args['post-type'] ) ) : array();
		$limit  = isset( $assoc_args['limit'] ) ? max( 1, min( 500, absint( $assoc_args['limit'] ) ) ) : 50;
		$report = WD_SEO_Audit::run( $types, $limit );
		$format = isset( $assoc_args['format'] ) ? $assoc_args['format'] : 'json';

		if ( 'summary' === $format ) {
			$rows = array();
			foreach ( $report['summary'] as $metric => $count ) {
				$rows[] = array(
					'metric' => $metric,
					'count'  => $count,
				);
			}
			WP_CLI\Utils\format_items( 'table', $rows, array( 'metric', 'count' ) );
			return;
		}

		WP_CLI::line( wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Run or inspect PageSpeed Insights scores.
	 *
	 * ## OPTIONS
	 *
	 * <action>
	 * : run or status.
	 *
	 * [<url>]
	 * : URL to run or inspect. Omit to use the homepage. Pass a URL for an ad-hoc run.
	 *
	 * [--strategy=<strategy>]
	 * : mobile, desktop, or both. Default: both.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wd-seo speed status
	 *     wp wd-seo speed run https://example.com/ --strategy=mobile
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function speed( $args, $assoc_args ) {
		$action = isset( $args[0] ) ? sanitize_key( $args[0] ) : 'status';
		$url    = isset( $args[1] ) ? esc_url_raw( $args[1] ) : '';

		if ( 'status' === $action ) {
			WP_CLI::line( wp_json_encode( WD_SEO_PageSpeed::status( $url ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
			return;
		}

		if ( 'run' !== $action ) {
			WP_CLI::error( 'Unknown speed action. Use run or status.' );
		}

		$strategy = isset( $assoc_args['strategy'] ) ? sanitize_key( $assoc_args['strategy'] ) : 'both';
		if ( ! in_array( $strategy, array( 'mobile', 'desktop', 'both' ), true ) ) {
			WP_CLI::error( 'Strategy must be mobile, desktop, or both.' );
		}
		$strategies = 'both' === $strategy ? array( 'mobile', 'desktop' ) : array( $strategy );
		$urls       = '' !== $url ? array( $url ) : WD_SEO_PageSpeed::urls();
		$results    = array();
		foreach ( $urls as $item ) {
			foreach ( $strategies as $one ) {
				$results[] = WD_SEO_PageSpeed::run( $item, $one );
			}
		}
		WP_CLI::line( wp_json_encode( $results, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}
	/**
	 * Import SEO data from Yoast SEO.
	 *
	 * Yoast data is read only and never modified or deleted. Fields that already
	 * have a WD SEO value are skipped unless --overwrite is passed. Values that
	 * use Yoast variables WD SEO cannot render are not imported and are listed.
	 *
	 * ## OPTIONS
	 *
	 * <source>
	 * : Import source. Only "yoast" is supported.
	 *
	 * [--dry-run]
	 * : Show what would be imported without writing anything.
	 *
	 * [--overwrite]
	 * : Replace WD SEO values that are already set.
	 *
	 * [--post-type=<type>]
	 * : Import only posts of this post type. Site settings and terms are skipped.
	 *
	 * ## EXAMPLES
	 *
	 *     wp wd-seo import yoast --dry-run
	 *     wp wd-seo import yoast
	 *     wp wd-seo import yoast --overwrite --post-type=post
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Flag args.
	 */
	public function import( $args, $assoc_args ) {
		$source = isset( $args[0] ) ? strtolower( (string) $args[0] ) : '';
		if ( 'yoast' !== $source ) {
			WP_CLI::error( 'Unknown import source. Use: wp wd-seo import yoast' );
		}
		if ( ! WD_SEO_Import_Yoast::has_yoast_data() ) {
			WP_CLI::warning( 'No Yoast SEO data was found on this site.' );
			return;
		}

		$dry_run   = ! empty( $assoc_args['dry-run'] );
		$post_type = isset( $assoc_args['post-type'] ) ? sanitize_key( $assoc_args['post-type'] ) : '';
		if ( '' !== $post_type && ! post_type_exists( $post_type ) ) {
			WP_CLI::error( sprintf( 'Unknown post type "%s".', $post_type ) );
		}
		$import_args = array(
			'overwrite' => ! empty( $assoc_args['overwrite'] ),
			'post_type' => $post_type,
		);

		$preview = WD_SEO_Import_Yoast::preview( $import_args );
		$rows    = array(
			array(
				'item'    => 'Posts',
				'found'   => $preview['posts'],
				'fields'  => $preview['post_fields'],
				'skipped' => $preview['post_skipped'],
			),
			array(
				'item'    => 'Terms',
				'found'   => $preview['terms'],
				'fields'  => $preview['term_fields'],
				'skipped' => $preview['term_skipped'],
			),
			array(
				'item'    => 'Site settings',
				'found'   => '',
				'fields'  => $preview['site_fields'],
				'skipped' => $preview['site_skipped'],
			),
		);
		WP_CLI\Utils\format_items( 'table', $rows, array( 'item', 'found', 'fields', 'skipped' ) );

		foreach ( $preview['unconvertible'] as $note ) {
			WP_CLI::warning( 'Not imported, cannot convert: ' . $note );
		}
		foreach ( $preview['unmapped'] as $note ) {
			WP_CLI::log( 'Not mapped: ' . $note );
		}

		if ( $dry_run ) {
			WP_CLI::success( 'Dry run complete. Nothing was written. Yoast data was not changed.' );
			return;
		}

		$total    = max( 1, (int) $preview['total_steps'] );
		$progress = WP_CLI\Utils\make_progress_bar( 'Importing Yoast SEO data', $total );
		$phase    = 'site';
		$offset   = 0;
		$imported = 0;
		do {
			$batch     = WD_SEO_Import_Yoast::run_batch( $phase, $offset, $import_args );
			$imported += (int) $batch['imported'];
			$progress->tick( (int) $batch['done_steps'] );
			$phase  = $batch['phase'];
			$offset = (int) $batch['offset'];
		} while ( empty( $batch['finished'] ) );
		$progress->finish();

		WP_CLI::success( sprintf( 'Imported %d fields from Yoast SEO. Yoast data was not changed.', $imported ) );
	}
}

WP_CLI::add_command( 'wd-seo', 'WD_SEO_CLI' );
