<?php
/**
 * Plugin Name: WD SEO
 * Plugin URI:  https://wilderness.dev
 * Description: Lean, standard WordPress SEO by WD: titles, meta descriptions, canonicals, robots, Open Graph, JSON-LD schema, sitemap controls, /llms.txt, Markdown copies, WP-CLI, REST meta, and Abilities API.
 * Version: 0.8.0
 * Requires at least: 6.6
 * Requires PHP: 8.0
 * Author:      wilderness.dev
 * Author URI:  https://wilderness.dev
 * Text Domain: wd-seo
 * License:     GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

define( 'WD_SEO_VERSION', '0.8.0' );
define( 'WD_SEO_FILE', __FILE__ );
define( 'WD_SEO_DIR', plugin_dir_path( __FILE__ ) );
define( 'WD_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'WD_SEO_OPTION_KEY', 'wd_seo_options' );

require_once WD_SEO_DIR . 'includes/class-wd-seo-options.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-meta.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-head.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-sitemap.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-markdown.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-llms.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-llms-suggest.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-index.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-audit.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-pagespeed.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-admin-bar.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-import-yoast.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-info.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-settings-transfer.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-check.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-cleanup-yoast.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-admin.php';
require_once WD_SEO_DIR . 'includes/class-wd-seo-abilities.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once WD_SEO_DIR . 'includes/class-wd-seo-cli.php';
}

/**
 * Bootstrap WD SEO modules.
 */
function wd_seo_init() {
	WD_SEO_Meta::init();
	WD_SEO_Head::init();
	WD_SEO_Sitemap::init();
	WD_SEO_Markdown::init();
	WD_SEO_LLMS::init();
	WD_SEO_LLMS_Suggest::init();
	WD_SEO_Index::init();
	WD_SEO_Abilities::init();
	WD_SEO_PageSpeed::init();
	WD_SEO_Import_Yoast::init();
	WD_SEO_Info::init();
	WD_SEO_Check::init();
	WD_SEO_Admin_Bar::init();

	if ( is_admin() ) {
		WD_SEO_Admin::init();
	}
}
add_action( 'plugins_loaded', 'wd_seo_init' );

/**
 * Activation hook: ensure defaults exist and flush cache.
 */
function wd_seo_activate() {
	if ( false === get_option( WD_SEO_OPTION_KEY ) ) {
		add_option( WD_SEO_OPTION_KEY, wp_slash( WD_SEO_LLMS_Suggest::fill_empty( WD_SEO_Options::defaults() ) ), '', true );
	}
	WD_SEO_Index::install();
	WD_SEO_LLMS::flush_cache();
}
register_activation_hook( __FILE__, 'wd_seo_activate' );

/**
 * Deactivation hook: clear transient caches.
 */
function wd_seo_deactivate() {
	WD_SEO_LLMS::flush_cache();
	WD_SEO_PageSpeed::clear_events();
	WD_SEO_Index::clear_events();
}
register_deactivation_hook( __FILE__, 'wd_seo_deactivate' );
