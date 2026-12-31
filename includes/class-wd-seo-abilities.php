<?php
/**
 * WordPress Abilities API registrations for WD SEO (MCP Adapter 0.7.4 compatible).
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exposes WD SEO read and write operations via the core Abilities API.
 */
class WD_SEO_Abilities {

	/**
	 * Hook into the core Abilities API when available.
	 */
	public static function init() {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Register the wd-seo ability category.
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'wd-seo',
			array(
				'label'       => __( 'WD SEO', 'wd-seo' ),
				'description' => __( 'Manage site, post, term, sitemap, llms.txt, Markdown, and audit SEO settings.', 'wd-seo' ),
			)
		);
	}

	/**
	 * Register all WD SEO abilities with typed schemas, annotations, and capability checks.
	 */
	public static function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$readonly_meta = array(
			'annotations'  => array(
				'readonly'    => true,
				'destructive' => false,
				'idempotent'  => true,
			),
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true ),
		);

		$write_meta = array(
			'annotations'  => array(
				'readonly'    => false,
				'destructive' => false,
				'idempotent'  => true,
			),
			'public'       => true,
			'show_in_rest' => true,
			'mcp'          => array( 'public' => true ),
		);

		// 1. Get site settings.
		wp_register_ability(
			'wd-seo/get-site-settings',
			array(
				'label'               => __( 'Get WD SEO Site Settings', 'wd-seo' ),
				'description'         => __( 'Read global WD SEO settings (titles, social, schema, sitemaps, llms.txt).', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'key' => array(
							'type'        => 'string',
							'description' => 'Optional single option key to fetch.',
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'llms_post_types' => WD_SEO_Options::llms_post_types_schema(),
					),
				),
				'execute_callback'    => function ( $input = array() ) {
					$all = WD_SEO_Options::get_all();
					if ( is_array( $input ) && ! empty( $input['key'] ) ) {
						$k = sanitize_key( $input['key'] );
						if ( ! array_key_exists( $k, $all ) ) {
							return new WP_Error( 'wd_seo_unknown_key', 'Unknown setting key.' );
						}
						return array(
							'key'   => $k,
							'value' => $all[ $k ],
						);
					}
					return $all;
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => $readonly_meta,
			)
		);

		// 2. Update site settings.
		wp_register_ability(
			'wd-seo/update-site-settings',
			array(
				'label'               => __( 'Update WD SEO Site Settings', 'wd-seo' ),
				'description'         => __( 'Update one or more global WD SEO settings.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'       => 'object',
					'properties' => array(
						'settings' => array(
							'type'        => 'object',
							'description' => 'Key/value pairs of WD SEO options to update.',
							'properties'  => array(
								'llms_post_types' => WD_SEO_Options::llms_post_types_schema(),
							),
						),
					),
					'required'   => array( 'settings' ),
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input ) {
					if ( empty( $input['settings'] ) || ! is_array( $input['settings'] ) ) {
						return new WP_Error( 'wd_seo_invalid_input', 'Settings object is required.' );
					}
					if ( array_key_exists( 'llms_post_types', $input['settings'] ) ) {
						$types = $input['settings']['llms_post_types'];
						if ( ! is_array( $types ) || ! array_is_list( $types ) ) {
							return new WP_Error( 'wd_seo_invalid_post_types', 'llms_post_types must be a list of public post type slugs.' );
						}
						$clean = WD_SEO_Options::sanitize_llms_post_types( $types );
						foreach ( $types as $type ) {
							if ( ! is_string( $type ) || ! in_array( $type, $clean, true ) ) {
								return new WP_Error( 'wd_seo_invalid_post_types', 'llms_post_types may contain only registered public post types other than attachments.' );
							}
						}
						$input['settings']['llms_post_types'] = $clean;
					}
					return WD_SEO_Options::update( $input['settings'] );
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => $write_meta,
			)
		);

		// 3. Get post SEO.
		wp_register_ability(
			'wd-seo/get-post-seo',
			array(
				'label'               => __( 'Get Post SEO', 'wd-seo' ),
				'description'         => __( 'Read WD SEO metadata and resolved title/description for a post or page.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => array(
							'type'        => 'integer',
							'description' => 'Post ID.',
						),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input ) {
					$post = get_post( absint( $input['post_id'] ) );
					if ( ! ( $post instanceof WP_Post ) ) {
						return new WP_Error( 'wd_seo_not_found', 'Post not found.' );
					}
					$is_public = 'publish' === $post->post_status && '' === (string) $post->post_password && is_post_publicly_viewable( $post );
					if ( ! $is_public && ! current_user_can( 'edit_post', $post->ID ) ) {
						return new WP_Error( 'wd_seo_forbidden', 'You do not have permission to preview this post.' );
					}
					return array(
						'post_id'              => $post->ID,
						'post_type'            => $post->post_type,
						'meta'                 => WD_SEO_Meta::get_post_seo( $post->ID ),
						'resolved_title'       => WD_SEO_Meta::resolve_post_title( $post ),
						'resolved_description' => WD_SEO_Meta::resolve_post_description( $post ),
					);
				},
				'permission_callback' => function ( $input ) {
					$post_id = is_array( $input ) && isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
					return $post_id ? current_user_can( 'edit_post', $post_id ) : current_user_can( 'edit_posts' );
				},
				'meta'                => $readonly_meta,
			)
		);

		// 4. Update post SEO.
		wp_register_ability(
			'wd-seo/update-post-seo',
			array(
				'label'               => __( 'Update Post SEO', 'wd-seo' ),
				'description'         => __( 'Update SEO title, description, canonical, robots, Open Graph, or sitemap exclusion on a post.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id'         => array( 'type' => 'integer' ),
						'title'           => array( 'type' => 'string' ),
						'description'     => array( 'type' => 'string' ),
						'canonical'       => array( 'type' => 'string' ),
						'noindex'         => array( 'type' => 'boolean' ),
						'nofollow'        => array( 'type' => 'boolean' ),
						'og_title'        => array( 'type' => 'string' ),
						'og_description'  => array( 'type' => 'string' ),
						'og_image'        => array( 'type' => 'string' ),
						'sitemap_exclude' => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input ) {
					$post_id = absint( $input['post_id'] );
					$post    = get_post( $post_id );
					if ( ! ( $post instanceof WP_Post ) ) {
						return new WP_Error( 'wd_seo_not_found', 'Post not found.' );
					}
					unset( $input['post_id'] );
					return array(
						'post_id' => $post_id,
						'meta'    => WD_SEO_Meta::update_post_seo( $post_id, $input ),
					);
				},
				'permission_callback' => function ( $input ) {
					$post_id = is_array( $input ) && isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
					return $post_id ? current_user_can( 'edit_post', $post_id ) : false;
				},
				'meta'                => $write_meta,
			)
		);

		// 5. Get term SEO.
		wp_register_ability(
			'wd-seo/get-term-seo',
			array(
				'label'               => __( 'Get Term SEO', 'wd-seo' ),
				'description'         => __( 'Read WD SEO metadata and resolved title/description for a taxonomy term.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'term_id' => array( 'type' => 'integer' ),
					),
					'required'             => array( 'term_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input ) {
					$term = get_term( absint( $input['term_id'] ) );
					if ( ! ( $term instanceof WP_Term ) ) {
						return new WP_Error( 'wd_seo_not_found', 'Term not found.' );
					}
					return array(
						'term_id'              => $term->term_id,
						'taxonomy'             => $term->taxonomy,
						'meta'                 => WD_SEO_Meta::get_term_seo( $term->term_id ),
						'resolved_title'       => WD_SEO_Meta::resolve_term_title( $term ),
						'resolved_description' => WD_SEO_Meta::resolve_term_description( $term ),
					);
				},
				'permission_callback' => function ( $input ) {
					$term_id = is_array( $input ) && isset( $input['term_id'] ) ? absint( $input['term_id'] ) : 0;
					return $term_id ? current_user_can( 'edit_term', $term_id ) : current_user_can( 'manage_categories' );
				},
				'meta'                => $readonly_meta,
			)
		);

		// 6. Update term SEO.
		wp_register_ability(
			'wd-seo/update-term-seo',
			array(
				'label'               => __( 'Update Term SEO', 'wd-seo' ),
				'description'         => __( 'Update SEO metadata on a taxonomy term.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'term_id'         => array( 'type' => 'integer' ),
						'title'           => array( 'type' => 'string' ),
						'description'     => array( 'type' => 'string' ),
						'canonical'       => array( 'type' => 'string' ),
						'noindex'         => array( 'type' => 'boolean' ),
						'nofollow'        => array( 'type' => 'boolean' ),
						'og_title'        => array( 'type' => 'string' ),
						'og_description'  => array( 'type' => 'string' ),
						'og_image'        => array( 'type' => 'string' ),
						'sitemap_exclude' => array( 'type' => 'boolean' ),
					),
					'required'             => array( 'term_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input ) {
					$term_id = absint( $input['term_id'] );
					$term    = get_term( $term_id );
					if ( ! ( $term instanceof WP_Term ) ) {
						return new WP_Error( 'wd_seo_not_found', 'Term not found.' );
					}
					unset( $input['term_id'] );
					return array(
						'term_id' => $term_id,
						'meta'    => WD_SEO_Meta::update_term_seo( $term_id, $input ),
					);
				},
				'permission_callback' => function ( $input ) {
					$term_id = is_array( $input ) && isset( $input['term_id'] ) ? absint( $input['term_id'] ) : 0;
					return $term_id ? current_user_can( 'edit_term', $term_id ) : false;
				},
				'meta'                => $write_meta,
			)
		);

		// 7. Get sitemap config.
		wp_register_ability(
			'wd-seo/get-sitemap-config',
			array(
				'label'               => __( 'Get Sitemap Configuration', 'wd-seo' ),
				'description'         => __( 'Read WD SEO sitemap status and exclusions.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function () {
					return WD_SEO_Sitemap::get_config();
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => $readonly_meta,
			)
		);

		// 8. Update sitemap config.
		wp_register_ability(
			'wd-seo/update-sitemap-config',
			array(
				'label'               => __( 'Update Sitemap Configuration', 'wd-seo' ),
				'description'         => __( 'Update sitemap enablement or post type/taxonomy/post/term exclusions.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'sitemap_enabled'            => array( 'type' => 'boolean' ),
						'sitemap_exclude_users'      => array( 'type' => 'boolean' ),
						'sitemap_exclude_post_types' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'sitemap_exclude_taxonomies' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'sitemap_exclude_posts'      => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
						'sitemap_exclude_terms'      => array(
							'type'  => 'array',
							'items' => array( 'type' => 'integer' ),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input ) {
					$allowed_keys = array( 'sitemap_enabled', 'sitemap_index_alias', 'sitemap_exclude_post_types', 'sitemap_exclude_taxonomies', 'sitemap_exclude_posts', 'sitemap_exclude_terms' );
					$filtered     = is_array( $input ) ? array_intersect_key( $input, array_flip( $allowed_keys ) ) : array();
					WD_SEO_Options::update( $filtered );
					return WD_SEO_Sitemap::get_config();
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => $write_meta,
			)
		);

		// 9. Preview llms.txt / llms-full.txt.
		wp_register_ability(
			'wd-seo/preview-llms',
			array(
				'label'               => __( 'Preview llms.txt', 'wd-seo' ),
				'description'         => __( 'Preview the generated /llms.txt or /llms-full.txt output.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'full' => array(
							'type'        => 'boolean',
							'description' => 'Set true to preview llms-full.txt.',
							'default'     => false,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'file'    => array( 'type' => 'string' ),
						'bytes'   => array( 'type' => 'integer' ),
						'content' => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => function ( $input = array() ) {
					$full = is_array( $input ) && ! empty( $input['full'] );
					$text = $full ? WD_SEO_LLMS::generate_llms_full_txt( true ) : WD_SEO_LLMS::generate_llms_txt( true );
					return array(
						'file'    => $full ? '/llms-full.txt' : '/llms.txt',
						'bytes'   => strlen( $text ),
						'content' => $text,
					);
				},
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => $readonly_meta,
			)
		);

		// 10. Regenerate llms.txt caches.
		wp_register_ability(
			'wd-seo/regenerate-llms',
			array(
				'label'               => __( 'Regenerate llms.txt', 'wd-seo' ),
				'description'         => __( 'Flush and regenerate /llms.txt and /llms-full.txt caches.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'llms_bytes'      => array( 'type' => 'integer' ),
						'llms_full_bytes' => array( 'type' => 'integer' ),
					),
				),
				'execute_callback'    => function () {
					return WD_SEO_LLMS::regenerate();
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => $write_meta,
			)
		);

		// 11. Preview Markdown for a post/page.
		wp_register_ability(
			'wd-seo/preview-markdown',
			array(
				'label'               => __( 'Preview Post Markdown', 'wd-seo' ),
				'description'         => __( 'Preview the rendered Markdown document for a post or page by ID or slug.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_id' => array( 'type' => 'integer' ),
						'slug'    => array( 'type' => 'string' ),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'post_id'  => array( 'type' => 'integer' ),
						'md_url'   => array( 'type' => 'string' ),
						'markdown' => array( 'type' => 'string' ),
					),
				),
				'execute_callback'    => function ( $input ) {
					$post = null;
					if ( ! empty( $input['post_id'] ) ) {
						$post = get_post( absint( $input['post_id'] ) );
					} elseif ( ! empty( $input['slug'] ) ) {
						$post = WD_SEO_Markdown::find_by_slug( sanitize_text_field( $input['slug'] ) );
					}
					if ( ! ( $post instanceof WP_Post ) ) {
						return new WP_Error( 'wd_seo_not_found', 'Post not found.' );
					}
					return array(
						'post_id'  => $post->ID,
						'md_url'   => WD_SEO_Markdown::get_md_url( $post ),
						'markdown' => WD_SEO_Markdown::render_document( $post ),
					);
				},
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => $readonly_meta,
			)
		);

		// 12. Audit missing/duplicate titles and descriptions (reads from stored index).
		wp_register_ability(
			'wd-seo/audit',
			array(
				'label'               => __( 'Run WD SEO Audit', 'wd-seo' ),
				'description'         => __( 'Read stored SEO audit summary and duplicate/missing title & description reports from the WD SEO index.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_types' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'limit'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 500,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input = array() ) {
					$pts   = ( is_array( $input ) && ! empty( $input['post_types'] ) && is_array( $input['post_types'] ) ) ? $input['post_types'] : array();
					$limit = ( is_array( $input ) && ! empty( $input['limit'] ) ) ? absint( $input['limit'] ) : 50;
					return WD_SEO_Audit::run( $pts, $limit );
				},
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'meta'                => $readonly_meta,
			)
		);

		// 12b. Rebuild the stored SEO audit index.
		wp_register_ability(
			'wd-seo/audit-rebuild',
			array(
				'label'               => __( 'Rebuild WD SEO Audit Index', 'wd-seo' ),
				'description'         => __( 'Queue or run a batched rebuild of the stored WD SEO audit index.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'mode' => array(
							'type' => 'string',
							'enum' => array( 'queue', 'sync' ),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input = array() ) {
					$mode = ( is_array( $input ) && isset( $input['mode'] ) && 'sync' === $input['mode'] ) ? 'sync' : 'queue';
					if ( 'sync' === $mode ) {
						$state = WD_SEO_Index::start_rebuild( WD_SEO_Index::DEFAULT_BATCH, false );
						while ( 'running' === $state['status'] ) {
							$state = WD_SEO_Index::process_batch();
						}
						return $state;
					}
					return WD_SEO_Index::start_rebuild( WD_SEO_Index::DEFAULT_BATCH, true );
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => $write_meta,
			)
		);

		// PageSpeed status.
		wp_register_ability(
			'wd-seo/speed-status',
			array(
				'label'               => __( 'Get PageSpeed Status', 'wd-seo' ),
				'description'         => __( 'Read stored PageSpeed Insights scores, schedule, and pending runs.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'url' => array(
							'type'        => 'string',
							'description' => 'Optional URL to inspect.',
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input = array() ) {
					$url = ( is_array( $input ) && ! empty( $input['url'] ) ) ? (string) $input['url'] : '';
					return WD_SEO_PageSpeed::status( $url );
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => $readonly_meta,
			)
		);

		// PageSpeed run.
		wp_register_ability(
			'wd-seo/speed-run',
			array(
				'label'               => __( 'Run PageSpeed', 'wd-seo' ),
				'description'         => __( 'Run PageSpeed Insights for the homepage, or an optional URL, and store compact scores.', 'wd-seo' ),
				'category'            => 'wd-seo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'url'      => array(
							'type'        => 'string',
							'description' => 'URL to test. Omit to use the homepage.',
						),
						'strategy' => array(
							'type' => 'string',
							'enum' => array( 'mobile', 'desktop', 'both' ),
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => function ( $input = array() ) {
					if ( ! WD_SEO_PageSpeed::is_enabled() ) {
						return new WP_Error( 'wd_seo_speed_disabled', 'PageSpeed scores are disabled.' );
					}
					$input      = is_array( $input ) ? $input : array();
					$url        = ! empty( $input['url'] ) ? esc_url_raw( (string) $input['url'] ) : '';
					if ( '' !== $url ) {
						$validated = WD_SEO_PageSpeed::validate_url( $url );
						if ( is_wp_error( $validated ) ) {
							return $validated;
						}
						$url = $validated;
					}
					$strategy   = ! empty( $input['strategy'] ) ? sanitize_key( (string) $input['strategy'] ) : 'both';
					$strategies = 'both' === $strategy ? array( 'mobile', 'desktop' ) : array( WD_SEO_PageSpeed::sanitize_strategy( $strategy ) );
					$strategies = array_values( array_filter( $strategies ) );
					if ( ! $strategies ) {
						return new WP_Error( 'wd_seo_speed_invalid', 'Strategy must be mobile, desktop, or both.' );
					}
					$urls    = '' !== $url ? array( $url ) : WD_SEO_PageSpeed::urls();
					$results = array();
					foreach ( $urls as $item ) {
						foreach ( $strategies as $one ) {
							$results[] = WD_SEO_PageSpeed::run( $item, $one );
						}
					}
					return array( 'results' => $results );
				},
				'permission_callback' => function () {
					return current_user_can( 'manage_options' );
				},
				'meta'                => $write_meta,
			)
		);
	}
}
