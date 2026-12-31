<?php
/**
 * Clean, native WordPress admin UI for WD SEO (Redirection style benchmark).
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings page, post meta box, and term edit fields.
 */
class WD_SEO_Admin {

	/**
	 * Register admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_settings_save' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );

		// Post meta box.
		add_action( 'add_meta_boxes', array( __CLASS__, 'register_meta_boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save_post_meta' ) );

		// Taxonomy term fields.
		add_action( 'admin_init', array( __CLASS__, 'register_term_hooks' ) );

		// Quick settings link on Plugins screen.
		add_filter( 'plugin_action_links_' . plugin_basename( WD_SEO_FILE ), array( __CLASS__, 'plugin_action_links' ) );
	}

	/**
	 * Add Settings link on Plugins list table.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public static function plugin_action_links( $links ) {
		$url = admin_url( 'options-general.php?page=wd-seo' );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'wd-seo' ) . '</a>' );
		return $links;
	}

	/**
	 * Register Settings -> WD SEO submenu page.
	 */
	public static function register_menu() {
		add_options_page(
			__( 'WD SEO', 'wd-seo' ),
			__( 'SEO', 'wd-seo' ),
			'manage_options',
			'wd-seo',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Enqueue minimal native CSS/JS only on WD SEO screens and post/term editors.
	 *
	 * @param string $hook Current admin screen hook.
	 */
	public static function enqueue_assets( $hook ) {
		$allowed = array( 'settings_page_wd-seo', 'post.php', 'post-new.php', 'term.php', 'edit-tags.php' );
		if ( ! in_array( $hook, $allowed, true ) ) {
			return;
		}
		// Append file modification times so CDN/browser caches refresh when assets change within a release.
		$css_ver = WD_SEO_VERSION . '.' . (string) @filemtime( WD_SEO_DIR . 'assets/admin.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$js_ver  = WD_SEO_VERSION . '.' . (string) @filemtime( WD_SEO_DIR . 'assets/admin.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_enqueue_style( 'wd-seo-admin', WD_SEO_URL . 'assets/admin.css', array(), $css_ver );
		wp_enqueue_script( 'wd-seo-admin', WD_SEO_URL . 'assets/admin.js', array(), $js_ver, true );
		wp_localize_script( 'wd-seo-admin', 'wdSeoTokens', self::token_script_data() );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		$is_audit = ( 'settings_page_wd-seo' === $hook && 'audit' === $tab );
		if ( 'settings_page_wd-seo' === $hook && 'ai' === $tab && current_user_can( 'manage_options' ) ) {
			$suggest_ver = WD_SEO_VERSION . '.' . (string) @filemtime( WD_SEO_DIR . 'assets/llms-suggest.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_enqueue_script( 'wd-seo-llms-suggest', WD_SEO_URL . 'assets/llms-suggest.js', array(), $suggest_ver, true );
			wp_localize_script(
				'wd-seo-llms-suggest',
				'wdSeoLlmsSuggest',
				array(
					'url'    => esc_url_raw( rest_url( 'wd-seo/v1/llms-suggest' ) ),
					'nonce'  => wp_create_nonce( 'wp_rest' ),
					'fields' => array( 'llms_blockquote', 'llms_intro', 'llms_featured_heading', 'llms_featured_items', 'llms_category_groups' ),
					'i18n'   => array(
						'confirm' => __( 'This will replace what\'s in this field. Nothing is saved until you click Save Changes.', 'wd-seo' ),
						'loading' => __( 'Generating suggestions…', 'wd-seo' ),
						'filled'  => __( 'Fields filled. Nothing is saved until you click Save Changes.', 'wd-seo' ),
						'partial' => __( 'Fields filled where suggestions were available. Nothing is saved until you click Save Changes.', 'wd-seo' ),
						'empty'   => __( 'No suggestion is available from your public content. The field was left unchanged.', 'wd-seo' ),
						'failed'  => __( 'Could not generate suggestions. Reload the page and try again.', 'wd-seo' ),
					),
				)
			);
		}

		if ( ! $is_audit ) {
			return;
		}

		if ( current_user_can( 'manage_options' ) && WD_SEO_Import_Yoast::has_yoast_data() ) {
			$import_js = WD_SEO_VERSION . '.' . (string) @filemtime( WD_SEO_DIR . 'assets/import-yoast.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			wp_enqueue_script( 'wd-seo-import-yoast', WD_SEO_URL . 'assets/import-yoast.js', array(), $import_js, true );
			wp_localize_script(
				'wd-seo-import-yoast',
				'wdSeoImportYoast',
				array(
					'root'  => esc_url_raw( rest_url( 'wd-seo/v1/import/yoast' ) ),
					'nonce' => wp_create_nonce( 'wp_rest' ),
					'i18n'  => array(
						'item'           => __( 'Item', 'wd-seo' ),
						'found'          => __( 'Found', 'wd-seo' ),
						'toImport'       => __( 'Fields to import', 'wd-seo' ),
						'skipped'        => __( 'Skipped (already set)', 'wd-seo' ),
						'posts'          => __( 'Posts', 'wd-seo' ),
						'terms'          => __( 'Terms', 'wd-seo' ),
						'site'           => __( 'Site settings', 'wd-seo' ),
						'unconvertible'  => __( 'Not imported because a Yoast variable cannot be converted', 'wd-seo' ),
						'unmapped'       => __( 'Not mapped', 'wd-seo' ),
						'nothingFlagged' => __( 'Nothing was flagged.', 'wd-seo' ),
						/* translators: 1: imported field count, 2: skipped field count */
						'done'           => __( 'Import complete. %1$s fields imported, %2$s skipped. Yoast data was not changed.', 'wd-seo' ),
						'failed'         => __( 'The Yoast import request failed.', 'wd-seo' ),
					),
				)
			);
		}

		$audit_js = WD_SEO_VERSION . '.' . (string) @filemtime( WD_SEO_DIR . 'assets/audit.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_enqueue_script( 'wd-seo-audit', WD_SEO_URL . 'assets/audit.js', array(), $audit_js, true );
		wp_localize_script(
			'wd-seo-audit',
			'wdSeoAudit',
			array(
				'root'  => esc_url_raw( rest_url( 'wd-seo/v1/audit' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					/* translators: 1: indexed count, 2: total count */
					'indexedOf'  => __( 'Indexed %1$s of %2$s', 'wd-seo' ),
					/* translators: %s: total count */
					'complete'   => __( 'Indexed %s items.', 'wd-seo' ),
					'rebuild'    => __( 'Rebuild Index', 'wd-seo' ),
					'rebuilding' => __( 'Rebuilding…', 'wd-seo' ),
					'failed'     => __( 'Audit index rebuild failed.', 'wd-seo' ),
				),
			)
		);

		if ( ! WD_SEO_PageSpeed::is_enabled() ) {
			return;
		}
		$psi_css = WD_SEO_VERSION . '.' . (string) @filemtime( WD_SEO_DIR . 'assets/pagespeed.css' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$psi_js  = WD_SEO_VERSION . '.' . (string) @filemtime( WD_SEO_DIR . 'assets/pagespeed.js' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		wp_enqueue_style( 'wd-seo-pagespeed', WD_SEO_URL . 'assets/pagespeed.css', array(), $psi_css );
		wp_enqueue_script( 'wd-seo-pagespeed', WD_SEO_URL . 'assets/pagespeed.js', array(), $psi_js, true );
		wp_localize_script(
			'wd-seo-pagespeed',
			'wdSeoSpeed',
			array(
				'root'  => esc_url_raw( rest_url( 'wd-seo/v1/speed' ) ),
				'nonce' => wp_create_nonce( 'wp_rest' ),
				'i18n'  => array(
					'running'        => __( 'Running…', 'wd-seo' ),
					'runningMobile'  => __( 'Running Mobile PageSpeed check (may take up to 60s)…', 'wd-seo' ),
					'runningDesktop' => __( 'Mobile done. Running Desktop PageSpeed check (may take up to 60s)…', 'wd-seo' ),
					'reloading'      => __( 'Done. Updating results…', 'wd-seo' ),
					'failed'         => __( 'The PageSpeed run failed.', 'wd-seo' ),
					'networkError'   => __( 'Network error contacting WordPress REST API:', 'wd-seo' ),
					'parseError'     => __( 'Unexpected non-JSON response from server (possible PHP error or proxy timeout)', 'wd-seo' ),
					'authError'      => __( 'Session expired or permission denied (REST nonce/auth). Reload the page and try again.', 'wd-seo' ),
					'routeError'     => __( 'PageSpeed REST endpoint not found (HTTP 404). Check permalinks and REST API.', 'wd-seo' ),
				),
			)
		);
	}

	/**
	 * Data for the token field component (labels, live separator, preview samples).
	 *
	 * @return array<string, mixed>
	 */
	private static function token_script_data() {
		$sep = WD_SEO_Options::get_separator_char();
		return array(
			'separator'   => $sep,
			'sitename'    => html_entity_decode( wp_strip_all_tags( get_bloginfo( 'name' ) ), ENT_QUOTES, 'UTF-8' ),
			'tagline'     => html_entity_decode( wp_strip_all_tags( get_bloginfo( 'description' ) ), ENT_QUOTES, 'UTF-8' ),
			'sampleTitle' => __( 'Sample post title', 'wd-seo' ),
			'sampleTerm'  => __( 'Sample term', 'wd-seo' ),
			'labels'      => array(
				'title'    => __( 'Title', 'wd-seo' ),
				'term'     => __( 'Term', 'wd-seo' ),
				'sitename' => __( 'Site name', 'wd-seo' ),
				'tagline'  => __( 'Tagline', 'wd-seo' ),
				'sep'      => $sep,
			),
			'names'       => array(
				'title'    => __( 'Title', 'wd-seo' ),
				'term'     => __( 'Term', 'wd-seo' ),
				'sitename' => __( 'Site name', 'wd-seo' ),
				'tagline'  => __( 'Tagline', 'wd-seo' ),
				/* translators: %s: the configured title separator character. */
				'sep'      => sprintf( __( 'Separator (%s)', 'wd-seo' ), $sep ),
			),
			'i18n'        => array(
				'field'        => __( 'Title template', 'wd-seo' ),
				'available'    => __( 'Available tokens', 'wd-seo' ),
				'insert'       => __( 'Insert:', 'wd-seo' ),
				/* translators: %s: token name. */
				'insertToken'  => __( 'Insert %s token', 'wd-seo' ),
				/* translators: %s: token name. */
				'tokenChip'    => __( '%s token', 'wd-seo' ),
				'removeHint'   => __( 'Press Backspace or Delete to remove', 'wd-seo' ),
				/* translators: %s: token name. */
				'removeToken'  => __( 'Remove %s token', 'wd-seo' ),
				'preview'      => __( 'Preview:', 'wd-seo' ),
				'emptyPreview' => __( '(empty)', 'wd-seo' ),
			),
		);
	}

	/**
	 * Extra attributes that turn a text input into a token field (progressive enhancement).
	 *
	 * The input keeps its name and %%token%% value, so saving is unchanged without JS.
	 *
	 * @param string[]              $tokens        Supported token names.
	 * @param string                $label         Accessible label for the editor.
	 * @param array<string, string> $sample        Sample values for the preview (title or term).
	 * @param string                $empty_preview Text shown in the preview when the field is empty.
	 * @return string Escaped attribute string.
	 */
	private static function token_attrs( array $tokens, $label, array $sample = array(), $empty_preview = '' ) {
		$attrs  = ' data-wd-seo-tokens="' . esc_attr( implode( ',', $tokens ) ) . '"';
		$attrs .= ' data-wd-seo-label="' . esc_attr( $label ) . '"';
		if ( ! empty( $sample ) ) {
			$attrs .= ' data-wd-seo-sample="' . esc_attr( (string) wp_json_encode( $sample ) ) . '"';
		}
		if ( '' !== $empty_preview ) {
			$attrs .= ' data-wd-seo-empty-preview="' . esc_attr( $empty_preview ) . '"';
		}
		return $attrs;
	}

	/**
	 * Register term edit/save hooks for all public taxonomies.
	 */
	public static function register_term_hooks() {
		foreach ( WD_SEO_Options::get_public_taxonomies() as $slug => $tax ) {
			add_action( "{$slug}_edit_form_fields", array( __CLASS__, 'render_term_fields' ), 20, 2 );
			add_action( "edited_{$slug}", array( __CLASS__, 'save_term_meta' ), 10, 1 );
		}
	}

	/**
	 * Handle tab-scoped settings POST save.
	 */
	public static function handle_settings_save() {
		if ( ! isset( $_POST['wd_seo_action'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$action = sanitize_key( wp_unslash( $_POST['wd_seo_action'] ) );

		if ( 'regenerate_llms' === $action ) {
			check_admin_referer( 'wd_seo_regenerate_llms', 'wd_seo_nonce' );
			WD_SEO_LLMS::regenerate();
			wp_safe_redirect( admin_url( 'options-general.php?page=wd-seo&tab=ai&updated=llms' ) );
			exit;
		}

		if ( 'save_settings' !== $action ) {
			return;
		}

		check_admin_referer( 'wd_seo_save_settings', 'wd_seo_nonce' );

		$tab     = isset( $_POST['wd_seo_tab'] ) ? sanitize_key( wp_unslash( $_POST['wd_seo_tab'] ) ) : 'general';
		$raw     = isset( $_POST['wd_seo'] ) && is_array( $_POST['wd_seo'] ) ? wp_unslash( $_POST['wd_seo'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$current = WD_SEO_Options::get_all();
		$updates = array();

		if ( 'general' === $tab ) {
			$updates['title_separator']  = isset( $raw['title_separator'] ) ? $raw['title_separator'] : 'hyphen';
			$updates['home_title']       = isset( $raw['home_title'] ) ? $raw['home_title'] : '';
			$updates['home_description'] = isset( $raw['home_description'] ) ? $raw['home_description'] : '';
			$updates['noindex_search']   = ! empty( $raw['noindex_search'] );
			$updates['noindex_author']   = ! empty( $raw['noindex_author'] );
			$updates['noindex_date']     = ! empty( $raw['noindex_date'] );
		} elseif ( 'titles' === $tab ) {
			$updates['post_type_templates'] = isset( $raw['post_type_templates'] ) && is_array( $raw['post_type_templates'] ) ? $raw['post_type_templates'] : array();
			$updates['taxonomy_templates']  = isset( $raw['taxonomy_templates'] ) && is_array( $raw['taxonomy_templates'] ) ? $raw['taxonomy_templates'] : array();
			$updates['noindex_post_types']  = isset( $raw['noindex_post_types'] ) && is_array( $raw['noindex_post_types'] ) ? $raw['noindex_post_types'] : array();
			$updates['noindex_taxonomies']  = isset( $raw['noindex_taxonomies'] ) && is_array( $raw['noindex_taxonomies'] ) ? $raw['noindex_taxonomies'] : array();
		} elseif ( 'social' === $tab ) {
			$updates['og_enabled']           = ! empty( $raw['og_enabled'] );
			$updates['twitter_enabled']      = ! empty( $raw['twitter_enabled'] );
			$updates['twitter_card']         = isset( $raw['twitter_card'] ) ? $raw['twitter_card'] : 'summary_large_image';
			$updates['twitter_site']         = isset( $raw['twitter_site'] ) ? $raw['twitter_site'] : '';
			$updates['default_social_image'] = isset( $raw['default_social_image'] ) ? $raw['default_social_image'] : '';
			$updates['schema_enabled']       = ! empty( $raw['schema_enabled'] );
			$updates['schema_type']          = isset( $raw['schema_type'] ) ? $raw['schema_type'] : 'Organization';
			$updates['schema_name']          = isset( $raw['schema_name'] ) ? $raw['schema_name'] : '';
			$updates['schema_url']           = isset( $raw['schema_url'] ) ? $raw['schema_url'] : '';
			$updates['schema_logo']          = isset( $raw['schema_logo'] ) ? $raw['schema_logo'] : '';
			$updates['schema_description']   = isset( $raw['schema_description'] ) ? $raw['schema_description'] : '';
			$updates['schema_same_as']       = isset( $raw['schema_same_as'] ) ? $raw['schema_same_as'] : '';
		} elseif ( 'sitemaps' === $tab ) {
			$updates['sitemap_enabled']            = ! empty( $raw['sitemap_enabled'] );
			$updates['sitemap_index_alias']        = ! empty( $raw['sitemap_index_alias'] );
			$updates['sitemap_exclude_users']      = ! empty( $raw['sitemap_exclude_users'] );
			$updates['sitemap_exclude_post_types'] = isset( $raw['sitemap_exclude_post_types'] ) && is_array( $raw['sitemap_exclude_post_types'] ) ? $raw['sitemap_exclude_post_types'] : array();
			$updates['sitemap_exclude_taxonomies'] = isset( $raw['sitemap_exclude_taxonomies'] ) && is_array( $raw['sitemap_exclude_taxonomies'] ) ? $raw['sitemap_exclude_taxonomies'] : array();
			$updates['sitemap_exclude_posts']      = isset( $raw['sitemap_exclude_posts'] ) ? $raw['sitemap_exclude_posts'] : '';
			$updates['sitemap_exclude_terms']      = isset( $raw['sitemap_exclude_terms'] ) ? $raw['sitemap_exclude_terms'] : '';
		} elseif ( 'audit' === $tab ) {
			$updates['pagespeed_enabled']  = ! empty( $raw['pagespeed_enabled'] );
			$updates['pagespeed_schedule'] = isset( $raw['pagespeed_schedule'] ) ? $raw['pagespeed_schedule'] : 'weekly';
			$key                           = isset( $_POST['wd_seo_pagespeed_key'] ) ? sanitize_text_field( wp_unslash( $_POST['wd_seo_pagespeed_key'] ) ) : '';
			$clear                         = ! empty( $_POST['wd_seo_pagespeed_key_clear'] );
			WD_SEO_PageSpeed::save_api_key( $key, $clear );
		} elseif ( 'ai' === $tab ) {
			$updates['llms_enabled']          = ! empty( $raw['llms_enabled'] );
			$updates['llms_full_enabled']     = ! empty( $raw['llms_full_enabled'] );
			$updates['markdown_enabled']      = ! empty( $raw['markdown_enabled'] );
			$updates['llms_cache_enabled']    = ! empty( $raw['llms_cache_enabled'] );
			$updates['llms_post_types']       = isset( $raw['llms_post_types'] ) && is_array( $raw['llms_post_types'] ) ? WD_SEO_Options::sanitize_llms_post_types( $raw['llms_post_types'] ) : array();
			$updates['markdown_post_types']   = isset( $raw['markdown_post_types'] ) && is_array( $raw['markdown_post_types'] ) ? $raw['markdown_post_types'] : array();
			$updates['llms_blockquote']       = isset( $raw['llms_blockquote'] ) ? $raw['llms_blockquote'] : '';
			$updates['llms_intro']            = isset( $raw['llms_intro'] ) ? $raw['llms_intro'] : '';
			$updates['llms_featured_heading'] = isset( $raw['llms_featured_heading'] ) ? $raw['llms_featured_heading'] : '';
			$updates['llms_featured_items']   = isset( $raw['llms_featured_items'] ) ? $raw['llms_featured_items'] : '';
			$updates['llms_category_groups']  = isset( $raw['llms_category_groups'] ) ? $raw['llms_category_groups'] : '';
			$updates['llms_optional_links']   = isset( $raw['llms_optional_links'] ) ? $raw['llms_optional_links'] : '';
			$updates['llms_sitemap_path']     = isset( $raw['llms_sitemap_path'] ) ? $raw['llms_sitemap_path'] : '/sitemap_index.xml';
			$updates['llms_max_items']        = isset( $raw['llms_max_items'] ) ? $raw['llms_max_items'] : 500;
			$updates['llms_full_max_items']   = isset( $raw['llms_full_max_items'] ) ? $raw['llms_full_max_items'] : 50;
		}

		WD_SEO_Options::update( array_merge( $current, $updates ) );

		wp_safe_redirect( admin_url( 'options-general.php?page=wd-seo&tab=' . $tab . '&updated=1' ) );
		exit;
	}

	/**
	 * Render Settings -> WD SEO page with clean Redirection-style horizontal tabs.
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs = array(
			'general'  => __( 'General', 'wd-seo' ),
			'titles'   => __( 'Titles & Meta', 'wd-seo' ),
			'social'   => __( 'Social & Schema', 'wd-seo' ),
			'sitemaps' => __( 'Sitemaps', 'wd-seo' ),
			'ai'       => __( 'AI & llms.txt', 'wd-seo' ),
			'audit'    => __( 'Audit', 'wd-seo' ),
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general';
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'general';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$updated = isset( $_GET['updated'] ) ? sanitize_key( wp_unslash( $_GET['updated'] ) ) : '';
		$opts    = WD_SEO_Options::get_all();
		?>
		<div class="wrap wd-seo-wrap">
			<h1><?php esc_html_e( 'WD SEO', 'wd-seo' ); ?> <span class="wd-seo-version">v<?php echo esc_html( WD_SEO_VERSION ); ?></span></h1>

			<?php if ( '1' === $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'wd-seo' ); ?></p></div>
			<?php elseif ( 'llms' === $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'llms.txt and llms-full.txt regenerated.', 'wd-seo' ); ?></p></div>
			<?php endif; ?>

			<nav class="nav-tab-wrapper wd-seo-tabs" aria-label="<?php esc_attr_e( 'SEO sections', 'wd-seo' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="<?php echo esc_url( admin_url( 'options-general.php?page=wd-seo&tab=' . $slug ) ); ?>" class="nav-tab <?php echo $tab === $slug ? 'nav-tab-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( 'audit' === $tab ) : ?>
				<?php self::render_audit_tab(); ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=wd-seo&tab=audit' ) ); ?>">
					<?php wp_nonce_field( 'wd_seo_save_settings', 'wd_seo_nonce' ); ?>
					<input type="hidden" name="wd_seo_action" value="save_settings" />
					<input type="hidden" name="wd_seo_tab" value="audit" />
					<?php self::render_pagespeed_settings( $opts ); ?>
					<?php submit_button(); ?>
				</form>
				<?php self::render_pagespeed_results(); ?>
				<?php self::render_import_yoast(); ?>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=wd-seo&tab=' . $tab ) ); ?>">
					<?php wp_nonce_field( 'wd_seo_save_settings', 'wd_seo_nonce' ); ?>
					<input type="hidden" name="wd_seo_action" value="save_settings" />
					<input type="hidden" name="wd_seo_tab" value="<?php echo esc_attr( $tab ); ?>" />

					<?php
					if ( 'general' === $tab ) {
						self::render_general_tab( $opts );
					} elseif ( 'titles' === $tab ) {
						self::render_titles_tab( $opts );
					} elseif ( 'social' === $tab ) {
						self::render_social_tab( $opts );
					} elseif ( 'sitemaps' === $tab ) {
						self::render_sitemaps_tab( $opts );
					} elseif ( 'ai' === $tab ) {
						self::render_ai_tab( $opts );
					}
					submit_button();
					?>
				</form>

				<?php if ( 'ai' === $tab ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'options-general.php?page=wd-seo&tab=ai' ) ); ?>" class="wd-seo-inline-form">
						<?php wp_nonce_field( 'wd_seo_regenerate_llms', 'wd_seo_nonce' ); ?>
						<input type="hidden" name="wd_seo_action" value="regenerate_llms" />
						<p>
							<?php submit_button( __( 'Regenerate llms.txt Cache', 'wd-seo' ), 'secondary', 'submit', false ); ?>
							<a class="button" href="<?php echo esc_url( home_url( '/llms.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open /llms.txt', 'wd-seo' ); ?></a>
							<a class="button" href="<?php echo esc_url( home_url( '/llms-full.txt' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open /llms-full.txt', 'wd-seo' ); ?></a>
						</p>
					</form>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render General tab.
	 *
	 * @param array<string, mixed> $opts Saved options.
	 */
	private static function render_general_tab( array $opts ) {
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="wd_seo_title_separator"><?php esc_html_e( 'Title Separator', 'wd-seo' ); ?></label></th>
				<td>
					<select name="wd_seo[title_separator]" id="wd_seo_title_separator">
						<?php foreach ( WD_SEO_Options::separators() as $key => $char ) : ?>
							<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $opts['title_separator'], $key ); ?>>
								<?php echo esc_html( $char . ' (' . $key . ')' ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_home_title"><?php esc_html_e( 'Homepage Title Override', 'wd-seo' ); ?></label></th>
				<td>
					<input type="text" class="large-text" name="wd_seo[home_title]" id="wd_seo_home_title" value="<?php echo esc_attr( (string) $opts['home_title'] ); ?>" data-wd-seo-count="60"<?php echo self::token_attrs( array( 'sitename', 'sep', 'tagline' ), __( 'Homepage title override', 'wd-seo' ), array(), WD_SEO_Meta::render_template( '%%sitename%% %%sep%% %%tagline%%' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in token_attrs(). ?> />
					<p class="description wd-seo-token-help"><?php esc_html_e( 'Leave blank to use Site Title + Separator + Tagline. Tokens: %%sitename%%, %%tagline%%, %%sep%%.', 'wd-seo' ); ?> <span class="wd-seo-counter"></span></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_home_description"><?php esc_html_e( 'Homepage Meta Description', 'wd-seo' ); ?></label></th>
				<td>
					<textarea class="large-text" rows="3" name="wd_seo[home_description]" id="wd_seo_home_description" data-wd-seo-count="160"><?php echo esc_textarea( (string) $opts['home_description'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Used on the front page when no page-level override is set.', 'wd-seo' ); ?> <span class="wd-seo-counter"></span></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Archive Robots Defaults', 'wd-seo' ); ?></th>
				<td>
					<fieldset class="wd-seo-checkbox-group wd-seo-checkbox-group--stacked">
						<label><input type="checkbox" name="wd_seo[noindex_search]" value="1" <?php checked( ! empty( $opts['noindex_search'] ) ); ?> /> <?php esc_html_e( 'Noindex search results', 'wd-seo' ); ?></label>
						<label><input type="checkbox" name="wd_seo[noindex_author]" value="1" <?php checked( ! empty( $opts['noindex_author'] ) ); ?> /> <?php esc_html_e( 'Noindex author archives', 'wd-seo' ); ?></label>
						<label><input type="checkbox" name="wd_seo[noindex_date]" value="1" <?php checked( ! empty( $opts['noindex_date'] ) ); ?> /> <?php esc_html_e( 'Noindex date archives', 'wd-seo' ); ?></label>
					</fieldset>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render Titles & Meta tab (post types and taxonomies).
	 *
	 * @param array<string, mixed> $opts Saved options.
	 */
	private static function render_titles_tab( array $opts ) {
		$post_types  = WD_SEO_Options::get_public_post_types( true );
		$taxonomies  = WD_SEO_Options::get_public_taxonomies();
		$pt_tpls     = (array) $opts['post_type_templates'];
		$tax_tpls    = (array) $opts['taxonomy_templates'];
		$noindex_pts = (array) $opts['noindex_post_types'];
		$noindex_tx  = (array) $opts['noindex_taxonomies'];
		?>
		<h2><?php esc_html_e( 'Post Types', 'wd-seo' ); ?></h2>
		<p class="description wd-seo-token-help"><?php esc_html_e( 'Click a token to insert it at the cursor, or drag it into the field. Available tokens: %%title%%, %%sitename%%, %%tagline%%, %%sep%%.', 'wd-seo' ); ?></p>
		<table class="form-table" role="presentation">
			<?php foreach ( $post_types as $slug => $obj ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $obj->labels->name ); ?> (<code><?php echo esc_html( $slug ); ?></code>)</th>
					<td>
						<div class="wd-seo-template-row">
							<input type="text" class="regular-text wd-seo-template-input" name="wd_seo[post_type_templates][<?php echo esc_attr( $slug ); ?>]" value="<?php echo esc_attr( isset( $pt_tpls[ $slug ] ) ? $pt_tpls[ $slug ] : '%%title%% %%sep%% %%sitename%%' ); ?>"<?php echo self::token_attrs( array( 'title', 'sep', 'sitename', 'tagline' ), sprintf( /* translators: %s: post type label. */ __( '%s title template', 'wd-seo' ), $obj->labels->name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in token_attrs(). ?> />
							<div class="wd-seo-checkbox-group wd-seo-checkbox-group--beside">
								<label class="wd-seo-check">
									<input type="checkbox" name="wd_seo[noindex_post_types][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $noindex_pts, true ) ); ?> />
									<?php esc_html_e( 'Default noindex', 'wd-seo' ); ?>
								</label>
							</div>
						</div>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>

		<h2><?php esc_html_e( 'Taxonomies', 'wd-seo' ); ?></h2>
		<p class="description wd-seo-token-help"><?php esc_html_e( 'Click a token to insert it at the cursor, or drag it into the field. Available tokens: %%term%%, %%sitename%%, %%tagline%%, %%sep%%.', 'wd-seo' ); ?></p>
		<table class="form-table" role="presentation">
			<?php foreach ( $taxonomies as $slug => $obj ) : ?>
				<tr>
					<th scope="row"><?php echo esc_html( $obj->labels->name ); ?> (<code><?php echo esc_html( $slug ); ?></code>)</th>
					<td>
						<div class="wd-seo-template-row">
							<input type="text" class="regular-text wd-seo-template-input" name="wd_seo[taxonomy_templates][<?php echo esc_attr( $slug ); ?>]" value="<?php echo esc_attr( isset( $tax_tpls[ $slug ] ) ? $tax_tpls[ $slug ] : '%%term%% %%sep%% %%sitename%%' ); ?>"<?php echo self::token_attrs( array( 'term', 'sep', 'sitename', 'tagline' ), sprintf( /* translators: %s: taxonomy label. */ __( '%s title template', 'wd-seo' ), $obj->labels->name ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in token_attrs(). ?> />
							<div class="wd-seo-checkbox-group wd-seo-checkbox-group--beside">
								<label class="wd-seo-check">
									<input type="checkbox" name="wd_seo[noindex_taxonomies][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $noindex_tx, true ) ); ?> />
									<?php esc_html_e( 'Default noindex', 'wd-seo' ); ?>
								</label>
							</div>
						</div>
					</td>
				</tr>
			<?php endforeach; ?>
		</table>
		<?php
	}

	/**
	 * Render Social & Schema tab.
	 *
	 * @param array<string, mixed> $opts Saved options.
	 */
	private static function render_social_tab( array $opts ) {
		?>
		<h2><?php esc_html_e( 'Open Graph & X / Twitter', 'wd-seo' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Social Meta Tags', 'wd-seo' ); ?></th>
				<td>
					<div class="wd-seo-checkbox-group wd-seo-checkbox-group--stacked">
						<label><input type="checkbox" name="wd_seo[og_enabled]" value="1" <?php checked( ! empty( $opts['og_enabled'] ) ); ?> /> <?php esc_html_e( 'Output Open Graph tags', 'wd-seo' ); ?></label>
						<label><input type="checkbox" name="wd_seo[twitter_enabled]" value="1" <?php checked( ! empty( $opts['twitter_enabled'] ) ); ?> /> <?php esc_html_e( 'Output X / Twitter card tags', 'wd-seo' ); ?></label>
					</div>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_twitter_card"><?php esc_html_e( 'X Card Type', 'wd-seo' ); ?></label></th>
				<td>
					<select name="wd_seo[twitter_card]" id="wd_seo_twitter_card">
						<option value="summary_large_image" <?php selected( $opts['twitter_card'], 'summary_large_image' ); ?>>summary_large_image</option>
						<option value="summary" <?php selected( $opts['twitter_card'], 'summary' ); ?>>summary</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_twitter_site"><?php esc_html_e( 'X Handle', 'wd-seo' ); ?></label></th>
				<td><input type="text" class="regular-text" name="wd_seo[twitter_site]" id="wd_seo_twitter_site" value="<?php echo esc_attr( (string) $opts['twitter_site'] ); ?>" placeholder="@handle" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_default_social_image"><?php esc_html_e( 'Default Social Image URL', 'wd-seo' ); ?></label></th>
				<td>
					<input type="url" class="large-text" name="wd_seo[default_social_image]" id="wd_seo_default_social_image" value="<?php echo esc_url( (string) $opts['default_social_image'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Fallback when a post has no featured image or custom OG image (otherwise falls back to Site Icon).', 'wd-seo' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'JSON-LD Schema Graph', 'wd-seo' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Structured Data', 'wd-seo' ); ?></th>
				<td><div class="wd-seo-checkbox-group wd-seo-checkbox-group--stacked"><label><input type="checkbox" name="wd_seo[schema_enabled]" value="1" <?php checked( ! empty( $opts['schema_enabled'] ) ); ?> /> <?php esc_html_e( 'Output lean JSON-LD @graph (WebSite, Organization/Person, WebPage, Article, BreadcrumbList)', 'wd-seo' ); ?></label></div></td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_schema_type"><?php esc_html_e( 'Publisher Type', 'wd-seo' ); ?></label></th>
				<td>
					<select name="wd_seo[schema_type]" id="wd_seo_schema_type">
						<option value="Organization" <?php selected( $opts['schema_type'], 'Organization' ); ?>>Organization</option>
						<option value="Person" <?php selected( $opts['schema_type'], 'Person' ); ?>>Person</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_schema_name"><?php esc_html_e( 'Publisher Name', 'wd-seo' ); ?></label></th>
				<td><input type="text" class="regular-text" name="wd_seo[schema_name]" id="wd_seo_schema_name" value="<?php echo esc_attr( (string) $opts['schema_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_schema_url"><?php esc_html_e( 'Publisher URL', 'wd-seo' ); ?></label></th>
				<td><input type="url" class="regular-text" name="wd_seo[schema_url]" id="wd_seo_schema_url" value="<?php echo esc_url( (string) $opts['schema_url'] ); ?>" placeholder="<?php echo esc_attr( home_url( '/' ) ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_schema_logo"><?php esc_html_e( 'Publisher Logo URL', 'wd-seo' ); ?></label></th>
				<td><input type="url" class="large-text" name="wd_seo[schema_logo]" id="wd_seo_schema_logo" value="<?php echo esc_url( (string) $opts['schema_logo'] ); ?>" /></td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_schema_description"><?php esc_html_e( 'Publisher Description', 'wd-seo' ); ?></label></th>
				<td><textarea class="large-text" rows="2" name="wd_seo[schema_description]" id="wd_seo_schema_description"><?php echo esc_textarea( (string) $opts['schema_description'] ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_schema_same_as"><?php esc_html_e( 'SameAs Profile URLs', 'wd-seo' ); ?></label></th>
				<td><textarea class="large-text" rows="3" name="wd_seo[schema_same_as]" id="wd_seo_schema_same_as" placeholder="One URL per line"><?php echo esc_textarea( (string) $opts['schema_same_as'] ); ?></textarea></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render Sitemaps tab.
	 *
	 * @param array<string, mixed> $opts Saved options.
	 */
	private static function render_sitemaps_tab( array $opts ) {
		$post_types = WD_SEO_Options::get_public_post_types( true );
		$taxonomies = WD_SEO_Options::get_public_taxonomies();
		$ex_pts     = (array) $opts['sitemap_exclude_post_types'];
		$ex_tax     = (array) $opts['sitemap_exclude_taxonomies'];
		?>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'XML Sitemap', 'wd-seo' ); ?></th>
				<td>
					<div class="wd-seo-checkbox-group wd-seo-checkbox-group--stacked">
						<label><input type="checkbox" name="wd_seo[sitemap_enabled]" value="1" <?php checked( ! empty( $opts['sitemap_enabled'] ) ); ?> /> <?php esc_html_e( 'Enable WordPress core XML sitemap (filtered by this plugin)', 'wd-seo' ); ?></label>
						<label><input type="checkbox" name="wd_seo[sitemap_index_alias]" value="1" <?php checked( ! empty( $opts['sitemap_index_alias'] ) ); ?> /> <?php esc_html_e( 'Redirect /sitemap_index.xml to /wp-sitemap.xml (301)', 'wd-seo' ); ?></label>
						<label><input type="checkbox" name="wd_seo[sitemap_exclude_users]" value="1" <?php checked( ! empty( $opts['sitemap_exclude_users'] ) ); ?> /> <?php esc_html_e( 'Exclude author/user sitemaps', 'wd-seo' ); ?></label>
					</div>
					<p class="description">
						<?php esc_html_e( 'Sitemap URL:', 'wd-seo' ); ?>
						<a href="<?php echo esc_url( home_url( '/wp-sitemap.xml' ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( home_url( '/wp-sitemap.xml' ) ); ?></a>
						<?php esc_html_e( '— noindex posts, noindex terms, and password-protected posts are excluded automatically.', 'wd-seo' ); ?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Exclude Post Types', 'wd-seo' ); ?></th>
				<td>
					<div class="wd-seo-checkbox-group">
						<?php foreach ( $post_types as $slug => $obj ) : ?>
							<label class="wd-seo-check">
								<input type="checkbox" name="wd_seo[sitemap_exclude_post_types][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $ex_pts, true ) ); ?> />
								<?php echo esc_html( $obj->labels->name ); ?> <code><?php echo esc_html( $slug ); ?></code>
							</label>
						<?php endforeach; ?>
					</div>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Exclude Taxonomies', 'wd-seo' ); ?></th>
				<td>
					<div class="wd-seo-checkbox-group">
						<?php foreach ( $taxonomies as $slug => $obj ) : ?>
							<label class="wd-seo-check">
								<input type="checkbox" name="wd_seo[sitemap_exclude_taxonomies][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $ex_tax, true ) ); ?> />
								<?php echo esc_html( $obj->labels->name ); ?> <code><?php echo esc_html( $slug ); ?></code>
							</label>
						<?php endforeach; ?>
					</div>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_sitemap_exclude_posts"><?php esc_html_e( 'Exclude Specific Post IDs', 'wd-seo' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" name="wd_seo[sitemap_exclude_posts]" id="wd_seo_sitemap_exclude_posts" value="<?php echo esc_attr( implode( ', ', (array) $opts['sitemap_exclude_posts'] ) ); ?>" placeholder="12, 45, 98" />
					<p class="description"><?php esc_html_e( 'Comma-separated post IDs. You can also exclude individual posts in their SEO panel.', 'wd-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_sitemap_exclude_terms"><?php esc_html_e( 'Exclude Specific Term IDs', 'wd-seo' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" name="wd_seo[sitemap_exclude_terms]" id="wd_seo_sitemap_exclude_terms" value="<?php echo esc_attr( implode( ', ', (array) $opts['sitemap_exclude_terms'] ) ); ?>" placeholder="3, 7" />
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render escaped help text with links to official documentation.
	 *
	 * @param string                         $template Translated help text with placeholders.
	 * @param array<int, array<int, string>> $links    Each link contains a URL and translated label.
	 * @param string[]                       $codes    Literal examples inserted before the links.
	 */
	private static function render_ai_help( $template, array $links, array $codes = array() ) {
		$values = array();
		foreach ( $codes as $code ) {
			$values[] = '<code>' . esc_html( $code ) . '</code>';
		}
		foreach ( $links as $link ) {
			$values[] = '<a href="' . esc_url( $link[0] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $link[1] )
				. '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'wd-seo' ) . '</span></a>';
		}
		echo wp_kses(
			vsprintf( esc_html( $template ), $values ),
			array(
				'a'    => array(
					'href'   => true,
					'target' => true,
					'rel'    => true,
				),
				'code' => array(),
				'span' => array( 'class' => true ),
			)
		);
	}

	/**
	 * Render AI & llms.txt tab.
	 *
	 * @param array<string, mixed> $opts Saved options.
	 */
	private static function render_ai_tab( array $opts ) {
		$post_types = WD_SEO_Options::get_public_post_types( false );
		$md_pts     = (array) $opts['markdown_post_types'];
		?>
		<p class="wd-seo-fill-all">
			<button type="button" class="button" data-wd-seo-fill="all"><?php esc_html_e( 'Fill all from site', 'wd-seo' ); ?></button>
			<span class="description" id="wd-seo-fill-status" role="status" aria-live="polite"></span>
		</p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'AI Endpoints', 'wd-seo' ); ?></th>
				<td>
					<div class="wd-seo-checkbox-group wd-seo-checkbox-group--stacked" role="group" aria-describedby="wd-seo-endpoints-help">
						<label><input type="checkbox" name="wd_seo[llms_enabled]" value="1" <?php checked( ! empty( $opts['llms_enabled'] ) ); ?> /> <?php esc_html_e( 'Serve /llms.txt and advertise via Link / <link rel="describedby">', 'wd-seo' ); ?></label>
						<label><input type="checkbox" name="wd_seo[llms_full_enabled]" value="1" <?php checked( ! empty( $opts['llms_full_enabled'] ) ); ?> /> <?php esc_html_e( 'Serve /llms-full.txt (full Markdown of all published posts and pages)', 'wd-seo' ); ?></label>
						<label><input type="checkbox" name="wd_seo[markdown_enabled]" value="1" <?php checked( ! empty( $opts['markdown_enabled'] ) ); ?> /> <?php esc_html_e( 'Serve Markdown copies (.md URLs, ?format=markdown, Accept: text/markdown)', 'wd-seo' ); ?></label>
						<label><input type="checkbox" name="wd_seo[llms_cache_enabled]" value="1" <?php checked( ! empty( $opts['llms_cache_enabled'] ) ); ?> /> <?php esc_html_e( 'Cache generated llms.txt / llms-full.txt in transients (12 hours, auto-flushed on publish)', 'wd-seo' ); ?></label>
					</div>
					<p class="description" id="wd-seo-endpoints-help">
						<?php
						self::render_ai_help(
							/* translators: 1: Link to the llms.txt proposal, 2: Link to Google Search Central. */
							__( '/llms.txt lists key content for AI tools; /llms-full.txt combines full content; Markdown copies serve single pages. Cache on large sites or if generation is slow (cleared on publish). See %1$s and %2$s.', 'wd-seo' ),
							array(
								array( 'https://llmstxt.org/#proposal', __( 'llms.txt proposal', 'wd-seo' ) ),
								array( 'https://developers.google.com/search/docs/fundamentals/ai-optimization-guide', __( 'Google Search Central', 'wd-seo' ) ),
							)
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row" id="wd-seo-llms-post-types-label"><?php esc_html_e( 'Include post types', 'wd-seo' ); ?></th>
				<td>
					<fieldset class="wd-seo-checkbox-group" aria-labelledby="wd-seo-llms-post-types-label" aria-describedby="wd-seo-llms-post-types-help">
						<?php
						$llms_pts = WD_SEO_Options::sanitize_llms_post_types( $opts['llms_post_types'] );
						foreach ( $post_types as $slug => $obj ) :
							?>
							<label class="wd-seo-check">
								<input type="checkbox" name="wd_seo[llms_post_types][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $llms_pts, true ) ); ?> />
								<span><?php echo esc_html( $obj->labels->name ); ?> <code><?php echo esc_html( $slug ); ?></code></span>
							</label>
						<?php endforeach; ?>
					</fieldset>
					<p class="description" id="wd-seo-llms-post-types-help">
						<?php
						self::render_ai_help(
							/* translators: Link text replaces %s. */
							__( 'Lists these post types in /llms.txt and /llms-full.txt. It does not enable individual Markdown copies; choose those below. See %s.', 'wd-seo' ),
							array(
								array( 'https://llmstxt.org/#format', __( 'llms.txt format', 'wd-seo' ) ),
							)
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Markdown Post Types', 'wd-seo' ); ?></th>
				<td>
					<div class="wd-seo-checkbox-group">
						<?php foreach ( $post_types as $slug => $obj ) : ?>
							<label class="wd-seo-check">
								<input type="checkbox" name="wd_seo[markdown_post_types][]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, $md_pts, true ) ); ?> />
								<?php echo esc_html( $obj->labels->name ); ?>
							</label>
						<?php endforeach; ?>
					</div>
					<p class="description" id="wd-seo-markdown-help">
						<?php
						self::render_ai_help(
							/* translators: Link text replaces %s. */
							__( 'Provides Markdown copies of individual items of these types. It does not add them to /llms.txt or /llms-full.txt. See %s.', 'wd-seo' ),
							array(
								array( 'https://llmstxt.org/#proposal', __( 'llms.txt proposal', 'wd-seo' ) ),
							)
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_blockquote"><?php esc_html_e( 'llms.txt Summary (> quote)', 'wd-seo' ); ?></label></th>
				<td>
					<textarea class="large-text" rows="3" name="wd_seo[llms_blockquote]" aria-describedby="wd-seo-llms_blockquote-help" id="wd_seo_llms_blockquote"><?php echo esc_textarea( (string) $opts['llms_blockquote'] ); ?></textarea>
					<p class="description" id="wd-seo-llms_blockquote-help">
						<?php
						self::render_ai_help(
							/* translators: Link text replaces %s. */
							__( 'Write one or two sentences on what the site is and who it is for. This becomes the > blockquote; leave blank to use your site tagline. See %s.', 'wd-seo' ),
							array(
								array( 'https://llmstxt.org/#format', __( 'llms.txt format', 'wd-seo' ) ),
							)
						);
						?>
					</p>
					<p class="wd-seo-fill"><button type="button" class="button-link" data-wd-seo-fill="llms_blockquote"><?php esc_html_e( 'Fill from site', 'wd-seo' ); ?><span class="screen-reader-text">: <?php esc_html_e( 'llms.txt Summary', 'wd-seo' ); ?></span></button></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_intro"><?php esc_html_e( 'llms.txt Intro Paragraphs', 'wd-seo' ); ?></label></th>
				<td>
					<textarea class="large-text" rows="4" name="wd_seo[llms_intro]" aria-describedby="wd-seo-llms_intro-help" id="wd_seo_llms_intro"><?php echo esc_textarea( (string) $opts['llms_intro'] ); ?></textarea>
					<p class="description" id="wd-seo-llms_intro-help">
						<?php
						self::render_ai_help(
							/* translators: Link text replaces %s. */
							__( 'Optional extra context after the summary, such as how to interpret your content. Write paragraphs without headings. See %s.', 'wd-seo' ),
							array(
								array( 'https://llmstxt.org/#format', __( 'llms.txt format', 'wd-seo' ) ),
							)
						);
						?>
					</p>
					<p class="wd-seo-fill"><button type="button" class="button-link" data-wd-seo-fill="llms_intro"><?php esc_html_e( 'Fill from site', 'wd-seo' ); ?><span class="screen-reader-text">: <?php esc_html_e( 'llms.txt Intro Paragraphs', 'wd-seo' ); ?></span></button></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_featured_heading"><?php esc_html_e( 'Featured Section Heading', 'wd-seo' ); ?></label></th>
				<td>
					<input type="text" class="large-text" name="wd_seo[llms_featured_heading]" aria-describedby="wd-seo-llms_featured_heading-help" id="wd_seo_llms_featured_heading" value="<?php echo esc_attr( (string) $opts['llms_featured_heading'] ); ?>" placeholder="## Start here" />
					<p class="description" id="wd-seo-llms_featured_heading-help">
						<?php
						self::render_ai_help(
							/* translators: Link text replaces %s. */
							__( 'Enter an H2 heading, such as ## Start here, for the section listing your start-here or cornerstone pages. See %s.', 'wd-seo' ),
							array(
								array( 'https://llmstxt.org/#format', __( 'llms.txt format', 'wd-seo' ) ),
							)
						);
						?>
					</p>
					<p class="wd-seo-fill"><button type="button" class="button-link" data-wd-seo-fill="llms_featured_heading"><?php esc_html_e( 'Fill from site', 'wd-seo' ); ?><span class="screen-reader-text">: <?php esc_html_e( 'Featured Section Heading', 'wd-seo' ); ?></span></button></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_featured_items"><?php esc_html_e( 'Featured Slugs', 'wd-seo' ); ?></label></th>
				<td>
					<textarea class="large-text code" rows="4" name="wd_seo[llms_featured_items]" aria-describedby="wd-seo-llms_featured_items-help" id="wd_seo_llms_featured_items" placeholder="slug | Optional custom description"><?php echo esc_textarea( (string) $opts['llms_featured_items'] ); ?></textarea>
					<p class="description" id="wd-seo-llms_featured_items-help">
						<?php
						self::render_ai_help(
							/* translators: 1: Example featured entry, 2: URL placeholder token, 3: Link to the llms.txt example. */
							__( 'Feature start-here or cornerstone pages, one slug | description per line, e.g. %1$s (supports %2$s). See %3$s.', 'wd-seo' ),
							array( array( 'https://llmstxt.org/#example', __( 'llms.txt example', 'wd-seo' ) ) ),
							array( 'about | Who we are and what we do', '%%permalink%%' )
						);
						?>
					</p>
					<p class="wd-seo-fill"><button type="button" class="button-link" data-wd-seo-fill="llms_featured_items"><?php esc_html_e( 'Fill from site', 'wd-seo' ); ?><span class="screen-reader-text">: <?php esc_html_e( 'Featured Slugs', 'wd-seo' ); ?></span></button></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_category_groups"><?php esc_html_e( 'Category Sections', 'wd-seo' ); ?></label></th>
				<td>
					<textarea class="large-text code" rows="3" name="wd_seo[llms_category_groups]" aria-describedby="wd-seo-llms_category_groups-help" id="wd_seo_llms_category_groups" placeholder="Category Name | ## Section Heading"><?php echo esc_textarea( (string) $opts['llms_category_groups'] ); ?></textarea>
					<p class="description" id="wd-seo-llms_category_groups-help">
						<?php
						self::render_ai_help(
							/* translators: Link text replaces %s. */
							__( 'Group posts by category, one Category Name | ## Section Heading per line, e.g. News | ## Latest news. Leave blank for a single ## Posts list. See %s.', 'wd-seo' ),
							array(
								array( 'https://llmstxt.org/#format', __( 'llms.txt format', 'wd-seo' ) ),
							)
						);
						?>
					</p>
					<p class="wd-seo-fill"><button type="button" class="button-link" data-wd-seo-fill="llms_category_groups"><?php esc_html_e( 'Fill from site', 'wd-seo' ); ?><span class="screen-reader-text">: <?php esc_html_e( 'Category Sections', 'wd-seo' ); ?></span></button></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_optional_links"><?php esc_html_e( 'Optional Section Links', 'wd-seo' ); ?></label></th>
				<td>
					<textarea class="large-text code" rows="4" name="wd_seo[llms_optional_links]" id="wd_seo_llms_optional_links" placeholder="[Label](https://example.com): short note"><?php echo esc_textarea( (string) $opts['llms_optional_links'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'One Markdown link per line under ## Optional (supports %%home_md%%). Other WD plugins can also append links via the wd_seo_llms_links filter.', 'wd-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_max_items"><?php esc_html_e( 'llms.txt Post Limit', 'wd-seo' ); ?></label></th>
				<td>
					<input type="number" class="small-text" min="1" max="5000" name="wd_seo[llms_max_items]" id="wd_seo_llms_max_items" value="<?php echo esc_attr( (string) (int) $opts['llms_max_items'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Maximum recent posts included in /llms.txt (default 500). Larger sites (> 100 items) auto-cache in transients.', 'wd-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_full_max_items"><?php esc_html_e( 'llms-full.txt Item Limit', 'wd-seo' ); ?></label></th>
				<td>
					<input type="number" class="small-text" min="1" max="1000" name="wd_seo[llms_full_max_items]" id="wd_seo_llms_full_max_items" value="<?php echo esc_attr( (string) (int) $opts['llms_full_max_items'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Maximum pages and recent posts rendered in /llms-full.txt (default 50) so large sites never time out.', 'wd-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_llms_sitemap_path"><?php esc_html_e( 'Sitemap Path in llms.txt', 'wd-seo' ); ?></label></th>
				<td><input type="text" class="regular-text code" name="wd_seo[llms_sitemap_path]" id="wd_seo_llms_sitemap_path" value="<?php echo esc_attr( (string) $opts['llms_sitemap_path'] ); ?>" /></td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Import from Yoast section on the Audit tab, shown only when Yoast data exists.
	 */
	private static function render_import_yoast() {
		if ( ! WD_SEO_Import_Yoast::has_yoast_data() ) {
			return;
		}
		?>
		<hr />
		<div class="wd-seo-import-yoast">
			<h2><?php esc_html_e( 'Import from Yoast SEO', 'wd-seo' ); ?></h2>
			<p><?php esc_html_e( 'Copy titles, descriptions, canonicals, robots, social overrides, and site settings from Yoast SEO into WD SEO. Yoast data is only read, never changed or deleted, so you can switch back to Yoast at any time.', 'wd-seo' ); ?></p>
			<p>
				<button type="button" class="button wd-seo-import-preview"><?php esc_html_e( 'Preview import', 'wd-seo' ); ?></button>
				<button type="button" class="button button-primary wd-seo-import-run"><?php esc_html_e( 'Import', 'wd-seo' ); ?></button>
			</p>
			<p>
				<label><input type="checkbox" class="wd-seo-import-overwrite" value="1" /> <?php esc_html_e( 'Overwrite WD SEO values that are already set', 'wd-seo' ); ?></label>
			</p>
			<div class="wd-seo-import-results" hidden></div>
			<div class="wd-seo-import-progress" hidden>
				<div class="wd-seo-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
					<div class="wd-seo-progress-fill" style="width:0%"></div>
				</div>
				<p class="wd-seo-progress-text" aria-live="polite"></p>
			</div>
			<p class="description"><?php esc_html_e( 'CLI equivalent: wp wd-seo import yoast --dry-run, then wp wd-seo import yoast', 'wd-seo' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Render Audit tab (live snapshot of missing/duplicate titles & descriptions).
	 */
	private static function render_audit_tab() {
		$report  = WD_SEO_Audit::run();
		$summary = $report['summary'];
		$index   = isset( $report['index'] ) ? $report['index'] : WD_SEO_Index::get_state();
		$status  = isset( $index['status'] ) ? (string) $index['status'] : 'idle';
		$total   = isset( $index['total'] ) ? (int) $index['total'] : 0;
		$indexed = isset( $index['indexed'] ) ? min( (int) $index['indexed'], max( $total, (int) $index['indexed'] ) ) : 0;
		$pct     = $total > 0 ? min( 100, (int) round( ( $indexed / $total ) * 100 ) ) : 0;
		$running = ( 'running' === $status );

		if ( $running ) {
			/* translators: 1: indexed count, 2: total count, 3: percent */
			$status_text = sprintf( __( 'Indexed %1$s of %2$s (%3$d%%)', 'wd-seo' ), number_format_i18n( $indexed ), number_format_i18n( $total ), $pct );
		} elseif ( 'complete' === $status && ! empty( $index['completed_at'] ) ) {
			$status_text = sprintf(
				/* translators: 1: total posts, 2: total terms, 3: time ago */
				__( 'Index up to date: %1$s posts and %2$s terms (built %3$s ago, updated automatically on edits).', 'wd-seo' ),
				number_format_i18n( (int) $report['total_posts'] ),
				number_format_i18n( (int) $report['total_terms'] ),
				human_time_diff( (int) $index['completed_at'], time() )
			);
		} else {
			$status_text = __( 'Audit index has not been built yet. Click Rebuild Index to scan published content in batches.', 'wd-seo' );
		}
		?>
		<div class="wd-seo-index-panel" data-status="<?php echo esc_attr( $status ); ?>">
			<div class="wd-seo-index-row">
				<div class="wd-seo-index-meta">
					<span class="wd-seo-progress-text" aria-live="polite"><?php echo esc_html( $status_text ); ?></span>
					<?php if ( ! empty( $index['stale'] ) && ! $running ) : ?>
						<span class="wd-seo-stale-badge"><?php esc_html_e( 'Templates changed — rebuild recommended', 'wd-seo' ); ?></span>
					<?php endif; ?>
				</div>
				<button type="button" class="button button-secondary wd-seo-index-rebuild" <?php disabled( $running ); ?>>
					<?php echo esc_html( $running ? __( 'Rebuilding…', 'wd-seo' ) : __( 'Rebuild Index', 'wd-seo' ) ); ?>
				</button>
			</div>
			<div class="wd-seo-progress" role="progressbar" aria-label="<?php esc_attr_e( 'Audit index progress', 'wd-seo' ); ?>" aria-valuemin="0" aria-valuemax="<?php echo esc_attr( (string) $total ); ?>" aria-valuenow="<?php echo esc_attr( (string) $indexed ); ?>"<?php echo $running ? '' : ' hidden'; ?>>
				<div class="wd-seo-progress-fill" style="width: <?php echo esc_attr( (string) $pct ); ?>%"></div>
			</div>
		</div>

		<div class="wd-seo-audit-summary">
			<div class="wd-seo-stat"><strong><?php echo esc_html( number_format_i18n( (int) $report['total_posts'] ) ); ?></strong><span><?php esc_html_e( 'Published Items', 'wd-seo' ); ?></span></div>
			<div class="wd-seo-stat"><strong><?php echo esc_html( number_format_i18n( (int) $summary['missing_titles'] ) ); ?></strong><span><?php esc_html_e( 'Missing Titles', 'wd-seo' ); ?></span></div>
			<div class="wd-seo-stat"><strong><?php echo esc_html( number_format_i18n( (int) $summary['missing_descriptions'] ) ); ?></strong><span><?php esc_html_e( 'Missing Descriptions', 'wd-seo' ); ?></span></div>
			<div class="wd-seo-stat"><strong><?php echo esc_html( number_format_i18n( (int) $summary['duplicate_titles'] ) ); ?></strong><span><?php esc_html_e( 'Duplicate Titles', 'wd-seo' ); ?></span></div>
			<div class="wd-seo-stat"><strong><?php echo esc_html( number_format_i18n( (int) $summary['duplicate_descriptions'] ) ); ?></strong><span><?php esc_html_e( 'Duplicate Descriptions', 'wd-seo' ); ?></span></div>
			<div class="wd-seo-stat"><strong><?php echo esc_html( number_format_i18n( (int) $summary['noindex_posts'] ) ); ?></strong><span><?php esc_html_e( 'Noindex Posts', 'wd-seo' ); ?></span></div>
		</div>

		<?php if ( ! empty( $report['missing_descriptions'] ) ) : ?>
			<h3><?php esc_html_e( 'Missing Descriptions', 'wd-seo' ); ?></h3>
			<ul class="ul-disc">
				<?php foreach ( $report['missing_descriptions'] as $item ) : ?>
					<li><a href="<?php echo esc_url( get_edit_post_link( $item['id'] ) ); ?>"><?php echo esc_html( $item['slug'] ); ?></a> (<code><?php echo esc_html( $item['post_type'] ); ?></code>)</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( ! empty( $report['duplicate_titles'] ) ) : ?>
			<h3><?php esc_html_e( 'Duplicate Titles', 'wd-seo' ); ?></h3>
			<ul class="ul-disc">
				<?php foreach ( $report['duplicate_titles'] as $dup ) : ?>
					<li>
						<strong><?php echo esc_html( $dup['title'] ); ?></strong> (<?php echo esc_html( (string) $dup['count'] ); ?>):
						<?php
						$links = array();
						foreach ( $dup['posts'] as $p ) {
							$links[] = '<a href="' . esc_url( get_edit_post_link( $p['id'] ) ) . '">#' . (int) $p['id'] . '</a>';
						}
						echo wp_kses_post( implode( ', ', $links ) );
						?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<?php if ( ! empty( $report['duplicate_descriptions'] ) ) : ?>
			<h3><?php esc_html_e( 'Duplicate Descriptions', 'wd-seo' ); ?></h3>
			<ul class="ul-disc">
				<?php foreach ( $report['duplicate_descriptions'] as $dup ) : ?>
					<li><strong><?php echo esc_html( $dup['description'] ); ?></strong> (<?php echo esc_html( (string) $dup['count'] ); ?>)</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<p class="description"><?php esc_html_e( 'CLI equivalent: wp wd-seo audit --format=json (add --rebuild to re-index with a progress bar)', 'wd-seo' ); ?></p>
		<?php
	}


	/**
	 * PageSpeed settings on the Audit tab.
	 *
	 * @param array<string, mixed> $opts Options.
	 */
	private static function render_pagespeed_settings( array $opts ) {
		$enabled  = ! empty( $opts['pagespeed_enabled'] );
		$schedule = isset( $opts['pagespeed_schedule'] ) ? (string) $opts['pagespeed_schedule'] : 'weekly';
		?>
		<h2><?php esc_html_e( 'Performance', 'wd-seo' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'PageSpeed scores', 'wd-seo' ); ?></th>
				<td>
					<div class="wd-seo-checkbox-group wd-seo-checkbox-group--stacked">
						<label><input type="checkbox" name="wd_seo[pagespeed_enabled]" value="1" <?php checked( $enabled ); ?> /> <?php esc_html_e( 'Enable PageSpeed Insights scores', 'wd-seo' ); ?></label>
					</div>
					<p class="description"><?php esc_html_e( 'Optional. Off by default. When enabled, homepage URLs are sent to Google PageSpeed Insights API on schedule or when you click Run.', 'wd-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_pagespeed_schedule"><?php esc_html_e( 'Schedule', 'wd-seo' ); ?></label></th>
				<td>
					<select id="wd_seo_pagespeed_schedule" name="wd_seo[pagespeed_schedule]">
						<option value="weekly" <?php selected( $schedule, 'weekly' ); ?>><?php esc_html_e( 'Weekly', 'wd-seo' ); ?></option>
						<option value="monthly" <?php selected( $schedule, 'monthly' ); ?>><?php esc_html_e( 'Monthly', 'wd-seo' ); ?></option>
						<option value="off" <?php selected( $schedule, 'off' ); ?>><?php esc_html_e( 'Off', 'wd-seo' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Checks the homepage on mobile and desktop. Weekly once enabled.', 'wd-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="wd_seo_pagespeed_key"><?php esc_html_e( 'API key', 'wd-seo' ); ?></label></th>
				<td>
					<?php
					$has_key     = WD_SEO_PageSpeed::has_api_key();
					$placeholder = $has_key ? WD_SEO_PageSpeed::masked_api_key() : '';
					?>
					<div class="wd-seo-key-row">
						<input type="password" id="wd_seo_pagespeed_key" name="wd_seo_pagespeed_key" class="regular-text" value="" autocomplete="new-password" placeholder="<?php echo esc_attr( $placeholder ); ?>" aria-describedby="<?php echo $has_key ? 'wd-seo-key-status wd-seo-key-help' : 'wd-seo-key-help'; ?>" />
						<?php if ( $has_key ) : ?>
							<span id="wd-seo-key-status" class="screen-reader-text"><?php esc_html_e( 'A key is saved.', 'wd-seo' ); ?></span>
							<label class="wd-seo-key-remove"><input type="checkbox" name="wd_seo_pagespeed_key_clear" value="1" /> <?php esc_html_e( 'Remove saved key', 'wd-seo' ); ?></label>
						<?php endif; ?>
					</div>
					<p class="description" id="wd-seo-key-help"><?php esc_html_e( 'Optional. Keyless requests share Google\'s quota and are often rate limited.', 'wd-seo' ); ?> <a href="https://developers.google.com/speed/docs/insights/v5/get-started#APIKey" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Get a free API key', 'wd-seo' ); ?></a></p>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Render stored PageSpeed results.
	 */
	private static function render_pagespeed_results() {
		if ( ! WD_SEO_PageSpeed::is_enabled() ) {
			return;
		}
		$status = WD_SEO_PageSpeed::status();
		?>
		<div class="wd-seo-speed">
			<?php foreach ( $status['results'] as $row ) : ?>
				<?php self::render_pagespeed_url( $row, __( 'Run again', 'wd-seo' ) ); ?>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Render one URL result block.
	 *
	 * @param array<string, mixed> $row    Status row.
	 * @param string               $button Button label.
	 */
	private static function render_pagespeed_url( array $row, $button ) {
		$url     = (string) $row['url'];
		$report  = 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $url );
		$pending = ! empty( $row['pending']['mobile'] ) || ! empty( $row['pending']['desktop'] );
		?>
		<div class="wd-seo-speed-url" data-wd-seo-speed-url="<?php echo esc_attr( $url ); ?>">
			<div class="wd-seo-speed-head">
				<a class="wd-seo-speed-link" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $url ); ?></a>
				<span class="wd-seo-speed-actions">
					<button type="button" class="button wd-seo-speed-run" <?php disabled( $pending ); ?>><?php echo esc_html( $pending ? __( 'Running…', 'wd-seo' ) : $button ); ?></button>
					<a class="wd-seo-speed-report" href="<?php echo esc_url( $report ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'View full report', 'wd-seo' ); ?></a>
				</span>
			</div>
			<div class="wd-seo-speed-strategies">
				<?php self::render_pagespeed_strategy( 'mobile', isset( $row['mobile'] ) ? $row['mobile'] : null, ! empty( $row['pending']['mobile'] ) ); ?>
				<?php self::render_pagespeed_strategy( 'desktop', isset( $row['desktop'] ) ? $row['desktop'] : null, ! empty( $row['pending']['desktop'] ) ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render one strategy result.
	 *
	 * @param string                    $strategy Strategy.
	 * @param array<string, mixed>|null $result   Latest result.
	 * @param bool                      $pending  Whether queued.
	 */
	private static function render_pagespeed_strategy( $strategy, $result, $pending ) {
		$label = 'desktop' === $strategy ? __( 'Desktop', 'wd-seo' ) : __( 'Mobile', 'wd-seo' );
		$names = array(
			'performance'    => __( 'Performance', 'wd-seo' ),
			'accessibility'  => __( 'Accessibility', 'wd-seo' ),
			'best-practices' => __( 'Best Practices', 'wd-seo' ),
			'seo'            => __( 'SEO', 'wd-seo' ),
		);
		?>
		<div class="wd-seo-speed-strategy" data-strategy="<?php echo esc_attr( $strategy ); ?>">
			<div class="wd-seo-speed-strategy-head">
				<strong><?php echo esc_html( $label ); ?></strong>
				<?php if ( $pending ) : ?>
					<span class="wd-seo-speed-pending"><?php esc_html_e( 'Pending', 'wd-seo' ); ?></span>
				<?php elseif ( is_array( $result ) && ! empty( $result['fetched'] ) ) : ?>
					<span class="wd-seo-speed-date"><?php echo esc_html( WD_SEO_PageSpeed::format_time( (int) $result['fetched'] ) ); ?></span>
				<?php else : ?>
					<span class="wd-seo-speed-date"><?php esc_html_e( 'Not run yet', 'wd-seo' ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( is_array( $result ) && ! empty( $result['error'] ) ) : ?>
				<p class="wd-seo-speed-error"><?php echo esc_html( (string) $result['error'] ); ?></p>
			<?php endif; ?>
			<div class="wd-seo-speed-badges">
				<?php foreach ( $names as $key => $name ) : ?>
					<?php
					$score = ( is_array( $result ) && isset( $result['scores'][ $key ] ) && null !== $result['scores'][ $key ] ) ? (int) $result['scores'][ $key ] : null;
					$band  = WD_SEO_PageSpeed::score_band( $score );
					$icon  = 'good' === $band ? '✓' : ( 'mid' === $band ? '!' : ( 'poor' === $band ? '×' : '–' ) );
					?>
					<span class="wd-seo-speed-badge is-<?php echo esc_attr( $band ); ?>">
						<span class="wd-seo-speed-icon" aria-hidden="true"><?php echo esc_html( $icon ); ?></span>
						<span class="wd-seo-speed-score"><?php echo null === $score ? '—' : esc_html( (string) $score ); ?></span>
						<span class="wd-seo-speed-name"><?php echo esc_html( $name ); ?></span>
					</span>
				<?php endforeach; ?>
			</div>
			<?php if ( is_array( $result ) && ! empty( $result['field'] ) && is_array( $result['field'] ) ) : ?>
				<p class="wd-seo-speed-crux">
					<?php
					$bits          = array();
					$metric_labels = array(
						'lcp' => 'LCP',
						'inp' => 'INP',
						'cls' => 'CLS',
					);
					foreach ( $metric_labels as $metric => $metric_label ) {
						if ( empty( $result['field'][ $metric ] ) || ! is_array( $result['field'][ $metric ] ) ) {
							continue;
						}
						$value = $result['field'][ $metric ]['value'];
						$cat   = isset( $result['field'][ $metric ]['category'] ) ? (string) $result['field'][ $metric ]['category'] : '';
						if ( null === $value ) {
							continue;
						}
						if ( 'cls' === $metric ) {
							$shown = (string) $value;
						} elseif ( 'lcp' === $metric ) {
							$shown = round( ( (float) $value ) / 1000, 2 ) . ' s';
						} else {
							$shown = (string) (int) $value . ' ms';
						}
						$bits[] = $metric_label . ' ' . $shown . ( '' !== $cat ? ' (' . $cat . ')' : '' );
					}
					echo esc_html( $bits ? 'CrUX: ' . implode( ' · ', $bits ) : '' );
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Small PageSpeed link in the post SEO meta box. Does not queue a run.
	 *
	 * @param WP_Post $post Post.
	 */
	private static function render_pagespeed_metabox( WP_Post $post ) {
		$url = get_permalink( $post );
		if ( ! $url ) {
			return;
		}
		if ( (int) get_option( 'page_on_front' ) === (int) $post->ID ) {
			$url = home_url( '/' );
		}
		$report = 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $url );
		?>
		<p class="wd-seo-speed-link-row">
			<a class="button button-secondary button-small" href="<?php echo esc_url( $report ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Check PageSpeed', 'wd-seo' ); ?></a>
		</p>
		<?php
	}

	/**
	 * Register post meta box on all public post types.
	 */
	public static function register_meta_boxes() {
		foreach ( array_keys( WD_SEO_Options::get_public_post_types( false ) ) as $pt ) {
			add_meta_box(
				'wd-seo-meta-box',
				__( 'SEO', 'wd-seo' ),
				array( __CLASS__, 'render_post_meta_box' ),
				$pt,
				'normal',
				'default'
			);
		}
	}

	/**
	 * Render post meta box.
	 *
	 * @param WP_Post $post Post object.
	 */
	public static function render_post_meta_box( WP_Post $post ) {
		wp_nonce_field( 'wd_seo_save_post_meta', 'wd_seo_post_nonce' );
		$seo           = WD_SEO_Meta::get_post_seo( $post->ID );
		$default_title = WD_SEO_Meta::resolve_post_title( $post );
		$default_desc  = WD_SEO_Meta::resolve_post_description( $post );
		$permalink     = (string) get_permalink( $post );
		?>
		<div class="wd-seo-metabox">
			<div class="wd-seo-preview" data-default-title="<?php echo esc_attr( $default_title ); ?>" data-default-desc="<?php echo esc_attr( $default_desc ); ?>">
				<div class="wd-seo-preview-url"><?php echo esc_html( $permalink ); ?></div>
				<div class="wd-seo-preview-title"><?php echo esc_html( $default_title ); ?></div>
				<div class="wd-seo-preview-desc"><?php echo esc_html( $default_desc ); ?></div>
			</div>

			<?php if ( WD_SEO_PageSpeed::is_enabled() ) : ?>
				<?php self::render_pagespeed_metabox( $post ); ?>
			<?php endif; ?>

			<div class="wd-seo-field">
				<label for="wd_seo_title"><?php esc_html_e( 'SEO Title', 'wd-seo' ); ?> <span class="wd-seo-counter"></span></label>
				<input type="text" id="wd_seo_title" aria-describedby="wd-seo-title-help" name="wd_seo_meta[title]" class="large-text" value="<?php echo esc_attr( (string) $seo['title'] ); ?>" placeholder="<?php echo esc_attr( $default_title ); ?>" data-wd-seo-count="60" data-wd-seo-preview="title"<?php echo self::token_attrs( array( 'title', 'sep', 'sitename', 'tagline' ), __( 'SEO Title', 'wd-seo' ), array( 'title' => WD_SEO_Meta::clean_post_title( $post ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in token_attrs(). ?> />
				<p class="description" id="wd-seo-title-help">
					<?php
					self::render_ai_help(
						/* translators: Link text replaces %s. */
						__( 'Title for this page in search results. Leave blank to use the default title template. See %s.', 'wd-seo' ),
						array(
							array( 'https://developers.google.com/search/docs/appearance/title-link', __( 'Google title links', 'wd-seo' ) ),
						)
					);
					?>
				</p>
			</div>

			<div class="wd-seo-field">
				<label for="wd_seo_description"><?php esc_html_e( 'Meta Description', 'wd-seo' ); ?> <span class="wd-seo-counter"></span></label>
				<textarea id="wd_seo_description" aria-describedby="wd-seo-description-help" name="wd_seo_meta[description]" class="large-text" rows="2" placeholder="<?php echo esc_attr( $default_desc ); ?>" data-wd-seo-count="160" data-wd-seo-preview="desc"><?php echo esc_textarea( (string) $seo['description'] ); ?></textarea>
				<p class="description" id="wd-seo-description-help">
					<?php
					self::render_ai_help(
						/* translators: Link text replaces %s. */
						__( 'Short summary search engines may show below the title in search results. Leave blank to use the default description. See %s.', 'wd-seo' ),
						array(
							array( 'https://developers.google.com/search/docs/appearance/snippet', __( 'Google snippets', 'wd-seo' ) ),
						)
					);
					?>
				</p>
			</div>

			<div class="wd-seo-field">
				<label for="wd_seo_canonical"><?php esc_html_e( 'Canonical URL', 'wd-seo' ); ?></label>
				<input type="url" id="wd_seo_canonical" aria-describedby="wd-seo-canonical-help" name="wd_seo_meta[canonical]" class="large-text" value="<?php echo esc_url( (string) $seo['canonical'] ); ?>" placeholder="<?php echo esc_attr( $permalink ); ?>" />
				<p class="description" id="wd-seo-canonical-help">
					<?php
					self::render_ai_help(
						/* translators: Link text replaces %s. */
						__( 'The main address search engines should use for this content. Leave blank to use this page\'s own URL; set it only when the content lives somewhere else first. See %s.', 'wd-seo' ),
						array(
							array( 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls', __( 'Google canonical URLs', 'wd-seo' ) ),
						)
					);
					?>
				</p>
			</div>

			<div class="wd-seo-field wd-seo-checks" role="group" aria-label="<?php esc_attr_e( 'Robots & Sitemap', 'wd-seo' ); ?>" aria-describedby="wd-seo-robots-help">
				<label><input type="checkbox" name="wd_seo_meta[noindex]" value="1" <?php checked( $seo['noindex'] ); ?> /> <?php esc_html_e( 'Noindex', 'wd-seo' ); ?></label>
				<label><input type="checkbox" name="wd_seo_meta[nofollow]" value="1" <?php checked( $seo['nofollow'] ); ?> /> <?php esc_html_e( 'Nofollow', 'wd-seo' ); ?></label>
				<label><input type="checkbox" name="wd_seo_meta[sitemap_exclude]" value="1" <?php checked( $seo['sitemap_exclude'] ); ?> /> <?php esc_html_e( 'Exclude from Sitemap', 'wd-seo' ); ?></label>
				<p class="description" id="wd-seo-robots-help">
					<?php
					self::render_ai_help(
						/* translators: 1: Link to Google robots meta tags, 2: Link to Google sitemaps. */
						__( 'Noindex asks search engines not to show this page; Nofollow asks them not to follow its links. Exclude from Sitemap removes it from the XML sitemap. See %1$s and %2$s.', 'wd-seo' ),
						array(
							array( 'https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag', __( 'Google robots meta tags', 'wd-seo' ) ),
							array( 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/overview', __( 'Google sitemaps', 'wd-seo' ) ),
						)
					);
					?>
				</p>
			</div>

			<details class="wd-seo-social-details">
				<summary><?php esc_html_e( 'Social Overrides (Open Graph)', 'wd-seo' ); ?></summary>
				<p class="description" id="wd-seo-social-help">
					<?php
					self::render_ai_help(
						/* translators: Link text replaces %s. */
						__( 'These fields control how the post looks when shared on Facebook, X, LinkedIn, Slack, and similar apps using the %s. Blank fields fall back to the SEO title, description, and featured image; fill them in only if you want a different share preview.', 'wd-seo' ),
						array(
							array( 'https://ogp.me/', __( 'Open Graph protocol', 'wd-seo' ) ),
						)
					);
					?>
				</p>
				<div class="wd-seo-field">
					<label for="wd_seo_og_title"><?php esc_html_e( 'Social Title', 'wd-seo' ); ?></label>
					<input type="text" id="wd_seo_og_title" name="wd_seo_meta[og_title]" class="large-text" value="<?php echo esc_attr( (string) $seo['og_title'] ); ?>" />
				</div>
				<div class="wd-seo-field">
					<label for="wd_seo_og_description"><?php esc_html_e( 'Social Description', 'wd-seo' ); ?></label>
					<textarea id="wd_seo_og_description" name="wd_seo_meta[og_description]" class="large-text" rows="2"><?php echo esc_textarea( (string) $seo['og_description'] ); ?></textarea>
				</div>
				<div class="wd-seo-field">
					<label for="wd_seo_og_image"><?php esc_html_e( 'Social Image URL', 'wd-seo' ); ?></label>
					<input type="url" id="wd_seo_og_image" name="wd_seo_meta[og_image]" class="large-text" value="<?php echo esc_url( (string) $seo['og_image'] ); ?>" />
				</div>
			</details>
		</div>
		<?php
	}

	/**
	 * Save post meta box fields.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function save_post_meta( $post_id ) {
		if ( ! isset( $_POST['wd_seo_post_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wd_seo_post_nonce'] ) ), 'wd_seo_save_post_meta' ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw = isset( $_POST['wd_seo_meta'] ) && is_array( $_POST['wd_seo_meta'] ) ? wp_unslash( $_POST['wd_seo_meta'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		WD_SEO_Meta::update_post_seo(
			$post_id,
			array(
				'title'           => isset( $raw['title'] ) ? $raw['title'] : '',
				'description'     => isset( $raw['description'] ) ? $raw['description'] : '',
				'canonical'       => isset( $raw['canonical'] ) ? $raw['canonical'] : '',
				'noindex'         => ! empty( $raw['noindex'] ),
				'nofollow'        => ! empty( $raw['nofollow'] ),
				'sitemap_exclude' => ! empty( $raw['sitemap_exclude'] ),
				'og_title'        => isset( $raw['og_title'] ) ? $raw['og_title'] : '',
				'og_description'  => isset( $raw['og_description'] ) ? $raw['og_description'] : '',
				'og_image'        => isset( $raw['og_image'] ) ? $raw['og_image'] : '',
			)
		);
	}

	/**
	 * Render taxonomy term edit fields.
	 *
	 * @param WP_Term $term     Term object.
	 * @param string  $taxonomy Taxonomy slug.
	 */
	public static function render_term_fields( WP_Term $term, $taxonomy ) {
		unset( $taxonomy );
		wp_nonce_field( 'wd_seo_save_term_meta', 'wd_seo_term_nonce' );
		$seo = WD_SEO_Meta::get_term_seo( $term->term_id );
		?>
		<tr class="form-field">
			<th scope="row" colspan="2"><h2 class="wd-seo-term-heading" id="wd-seo-term"><?php esc_html_e( 'SEO', 'wd-seo' ); ?></h2></th>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="wd_seo_term_title"><?php esc_html_e( 'SEO Title', 'wd-seo' ); ?></label></th>
			<td>
				<input type="text" id="wd_seo_term_title" aria-describedby="wd-seo-term-title-help" name="wd_seo_term[title]" value="<?php echo esc_attr( (string) $seo['title'] ); ?>" data-wd-seo-count="60"<?php echo self::token_attrs( array( 'term', 'sep', 'sitename', 'tagline' ), __( 'SEO Title', 'wd-seo' ), array( 'term' => html_entity_decode( wp_strip_all_tags( $term->name ), ENT_QUOTES, 'UTF-8' ) ), WD_SEO_Meta::resolve_term_title( $term ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in token_attrs(). ?> />
				<p class="description wd-seo-token-help" id="wd-seo-term-title-help">
					<?php
					self::render_ai_help(
						/* translators: Link text replaces %s. */
						__( 'Optional override for this term archive. Tokens: %%%%term%%%%, %%%%sitename%%%%, %%%%tagline%%%%, %%%%sep%%%%. See %s.', 'wd-seo' ),
						array(
							array( 'https://developers.google.com/search/docs/appearance/title-link', __( 'Google title links', 'wd-seo' ) ),
						)
					);
					?>
					<span class="wd-seo-counter"></span>
				</p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="wd_seo_term_description"><?php esc_html_e( 'Meta Description', 'wd-seo' ); ?></label></th>
			<td>
				<textarea id="wd_seo_term_description" aria-describedby="wd-seo-term-description-help" name="wd_seo_term[description]" rows="3" data-wd-seo-count="160"><?php echo esc_textarea( (string) $seo['description'] ); ?></textarea>
				<p class="description" id="wd-seo-term-description-help">
					<?php
					self::render_ai_help(
						/* translators: Link text replaces %s. */
						__( 'Short summary search engines may show for this term archive. Leave blank to use the default description. See %s.', 'wd-seo' ),
						array(
							array( 'https://developers.google.com/search/docs/appearance/snippet', __( 'Google snippets', 'wd-seo' ) ),
						)
					);
					?>
					<span class="wd-seo-counter"></span>
				</p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><label for="wd_seo_term_canonical"><?php esc_html_e( 'Canonical URL', 'wd-seo' ); ?></label></th>
			<td>
				<input type="url" id="wd_seo_term_canonical" aria-describedby="wd-seo-term-canonical-help" name="wd_seo_term[canonical]" value="<?php echo esc_url( (string) $seo['canonical'] ); ?>" />
				<p class="description" id="wd-seo-term-canonical-help">
					<?php
					self::render_ai_help(
						/* translators: Link text replaces %s. */
						__( 'The main address search engines should use for this content. Leave blank to use this page\'s own URL; set it only when the content lives somewhere else first. See %s.', 'wd-seo' ),
						array(
							array( 'https://developers.google.com/search/docs/crawling-indexing/consolidate-duplicate-urls', __( 'Google canonical URLs', 'wd-seo' ) ),
						)
					);
					?>
				</p>
			</td>
		</tr>
		<tr class="form-field">
			<th scope="row"><?php esc_html_e( 'Robots & Sitemap', 'wd-seo' ); ?></th>
			<td>
				<div class="wd-seo-checkbox-group" role="group" aria-label="<?php esc_attr_e( 'Robots & Sitemap', 'wd-seo' ); ?>" aria-describedby="wd-seo-term-robots-help">
					<label class="wd-seo-check"><input type="checkbox" name="wd_seo_term[noindex]" value="1" <?php checked( $seo['noindex'] ); ?> /> <?php esc_html_e( 'Noindex', 'wd-seo' ); ?></label>
					<label class="wd-seo-check"><input type="checkbox" name="wd_seo_term[nofollow]" value="1" <?php checked( $seo['nofollow'] ); ?> /> <?php esc_html_e( 'Nofollow', 'wd-seo' ); ?></label>
					<label class="wd-seo-check"><input type="checkbox" name="wd_seo_term[sitemap_exclude]" value="1" <?php checked( $seo['sitemap_exclude'] ); ?> /> <?php esc_html_e( 'Exclude from Sitemap', 'wd-seo' ); ?></label>
				</div>
				<p class="description" id="wd-seo-term-robots-help">
					<?php
					self::render_ai_help(
						/* translators: 1: Link to Google robots meta tags, 2: Link to Google sitemaps. */
						__( 'Noindex asks search engines not to show this page; Nofollow asks them not to follow its links. Exclude from Sitemap removes it from the XML sitemap. See %1$s and %2$s.', 'wd-seo' ),
						array(
							array( 'https://developers.google.com/search/docs/crawling-indexing/robots-meta-tag', __( 'Google robots meta tags', 'wd-seo' ) ),
							array( 'https://developers.google.com/search/docs/crawling-indexing/sitemaps/overview', __( 'Google sitemaps', 'wd-seo' ) ),
						)
					);
					?>
				</p>
			</td>
		</tr>
		<?php
	}

	/**
	 * Save taxonomy term SEO fields.
	 *
	 * @param int $term_id Term ID.
	 */
	public static function save_term_meta( $term_id ) {
		if ( ! isset( $_POST['wd_seo_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wd_seo_term_nonce'] ) ), 'wd_seo_save_term_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_term', $term_id ) ) {
			return;
		}

		$raw = isset( $_POST['wd_seo_term'] ) && is_array( $_POST['wd_seo_term'] ) ? wp_unslash( $_POST['wd_seo_term'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		WD_SEO_Meta::update_term_seo(
			$term_id,
			array(
				'title'           => isset( $raw['title'] ) ? $raw['title'] : '',
				'description'     => isset( $raw['description'] ) ? $raw['description'] : '',
				'canonical'       => isset( $raw['canonical'] ) ? $raw['canonical'] : '',
				'noindex'         => ! empty( $raw['noindex'] ),
				'nofollow'        => ! empty( $raw['nofollow'] ),
				'sitemap_exclude' => ! empty( $raw['sitemap_exclude'] ),
			)
		);
	}
}
