<?php
/**
 * Health checks for WD SEO.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Runs site health checks and serves GET wd-seo/v1/check.
 */
class WD_SEO_Check {

	const CACHE_KEY = 'wd_seo_check_public';
	const TIMEOUT   = 8;

	/**
	 * Homepage response shared by the title and duplicate checks during one run.
	 *
	 * @var array|WP_Error|null
	 */
	private static $home = null;

	/**
	 * Register the REST route.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	/**
	 * Register GET wd-seo/v1/check. Public callers get only id and status.
	 */
	public static function register_rest() {
		register_rest_route(
			'wd-seo/v1',
			'/check',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_check' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * REST callback.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_check() {
		if ( current_user_can( 'manage_options' ) ) {
			return rest_ensure_response( self::run() );
		}
		$cached = get_transient( self::CACHE_KEY );
		if ( ! is_array( $cached ) ) {
			$cached = array();
			foreach ( self::run() as $row ) {
				$cached[] = array(
					'id'     => $row['id'],
					'status' => $row['status'],
				);
			}
			set_transient( self::CACHE_KEY, $cached, 5 * MINUTE_IN_SECONDS );
		}
		return rest_ensure_response( $cached );
	}

	/**
	 * Run all checks.
	 *
	 * @return array<int, array{id:string,status:string,message:string,fix:string}>
	 */
	public static function run() {
		self::$home = self::fetch( home_url( '/' ) );
		$rows       = array(
			self::title_tag(),
			self::sitemap(),
			self::conflicts(),
			self::blog_public(),
			self::permalinks(),
			self::llms(),
			self::duplicates(),
			self::pagespeed(),
		);
		self::$home = null;
		return $rows;
	}

	/**
	 * Build a result row.
	 *
	 * @param string $id      Check id.
	 * @param string $status  pass, warn, or fail.
	 * @param string $message Message.
	 * @param string $fix     Fix hint.
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function row( $id, $status, $message, $fix = '' ) {
		return array(
			'id'      => $id,
			'status'  => $status,
			'message' => $message,
			'fix'     => $fix,
		);
	}

	/**
	 * Loopback GET.
	 *
	 * @param string $url URL.
	 * @return array|WP_Error
	 */
	private static function fetch( $url ) {
		$args     = array(
			'timeout'     => self::TIMEOUT,
			'redirection' => 3,
			'sslverify'   => false,
		);
		$response = wp_remote_get( $url, $args );
		if ( ! self::blocked( $response ) ) {
			return $response;
		}
		// A CDN or firewall may challenge loopback requests to the public host. Retry against the local server.
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return $response;
		}
		$port    = isset( $parts['port'] ) ? (int) $parts['port'] : ( isset( $parts['scheme'] ) && 'http' === $parts['scheme'] ? 80 : 443 );
		$resolve = $parts['host'] . ':' . $port . ':127.0.0.1';
		$hook    = static function ( $handle ) use ( $resolve ) {
			curl_setopt( $handle, CURLOPT_RESOLVE, array( $resolve ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt
		};
		add_action( 'http_api_curl', $hook );
		$retry = wp_remote_get( $url, $args );
		remove_action( 'http_api_curl', $hook );
		return self::blocked( $retry ) ? $response : $retry;
	}

	/**
	 * Whether a response is an error or a bot challenge.
	 *
	 * @param array|WP_Error $response Response.
	 * @return bool
	 */
	private static function blocked( $response ) {
		if ( is_wp_error( $response ) ) {
			return true;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		return in_array( $code, array( 401, 403 ), true ) || false !== strpos( $body, 'cf-mitigated' ) || false !== strpos( $body, 'Just a moment...' );
	}

	/**
	 * Theme title-tag support.
	 *
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function title_tag() {
		$fix = 'Use a block theme, or a theme that calls add_theme_support( "title-tag" ).';
		if ( null !== self::$home && ! is_wp_error( self::$home ) && 200 === (int) wp_remote_retrieve_response_code( self::$home ) ) {
			$body = (string) wp_remote_retrieve_body( self::$home );
			if ( preg_match( '/<head[^>]*>(.*?)<\/head>/is', $body, $m ) ) {
				$titles = preg_match_all( '/<title[\s>]/i', $m[1] );
				if ( 1 === $titles ) {
					return self::row( 'title_tag', 'pass', 'The homepage outputs exactly one title tag.' );
				}
				return self::row( 'title_tag', 'warn', sprintf( 'The homepage head outputs %d title tags; expected one.', $titles ), $fix );
			}
		}
		if ( wp_is_block_theme() || current_theme_supports( 'title-tag' ) ) {
			return self::row( 'title_tag', 'pass', 'The theme supports the WordPress document title.' );
		}
		return self::row( 'title_tag', 'warn', 'The theme does not declare title-tag support, so WD SEO cannot reliably set the document title.', $fix );
	}

	/**
	 * Core sitemap reachable.
	 *
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function sitemap() {
		if ( ! WD_SEO_Options::get( 'sitemap_enabled', true ) ) {
			return self::row( 'sitemap', 'warn', 'WD SEO sitemap handling is disabled.', 'Enable sitemaps under Settings > SEO > Sitemaps.' );
		}
		if ( ! get_option( 'blog_public' ) ) {
			// Core disables sitemaps when search engines are discouraged; still check reachability below.
			$note = ' Search engine visibility is off, and WordPress core disables its sitemaps in that case.';
		} else {
			$note = '';
		}
		$response = self::fetch( home_url( '/wp-sitemap.xml' ) );
		if ( is_wp_error( $response ) ) {
			return self::row( 'sitemap', 'warn', 'Could not request /wp-sitemap.xml: ' . $response->get_error_message(), 'Check that the site can make loopback requests.' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( 200 === $code && false !== strpos( $body, '<sitemap' ) ) {
			return self::row( 'sitemap', 'pass', 'The core sitemap /wp-sitemap.xml is reachable.' );
		}
		return self::row( 'sitemap', 'fail', 'The core sitemap /wp-sitemap.xml returned HTTP ' . $code . '.' . $note, 'Check permalinks, caching, and Settings > Reading > Search engine visibility.' );
	}

	/**
	 * Conflicting SEO plugins.
	 *
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function conflicts() {
		$known = array(
			'wordpress-seo/wp-seo.php'                    => 'Yoast SEO',
			'seo-by-rank-math/rank-math.php'              => 'Rank Math',
			'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'All in One SEO',
			'wp-seopress/seopress.php'                    => 'SEOPress',
			'autodescription/autodescription.php'         => 'The SEO Framework',
		);
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = array();
		foreach ( $known as $file => $label ) {
			if ( is_plugin_active( $file ) ) {
				$active[] = $label;
			}
		}
		if ( $active ) {
			return self::row( 'seo_plugin_conflict', 'fail', 'Another SEO plugin is active: ' . implode( ', ', $active ) . '.', 'Deactivate the other SEO plugin so titles and meta tags are not output twice.' );
		}
		return self::row( 'seo_plugin_conflict', 'pass', 'No conflicting SEO plugin is active.' );
	}

	/**
	 * Search engine visibility.
	 *
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function blog_public() {
		if ( get_option( 'blog_public' ) ) {
			return self::row( 'blog_public', 'pass', 'Search engines are allowed to index this site.' );
		}
		return self::row( 'blog_public', 'warn', 'Search engine visibility is off, so pages are noindex.', 'Uncheck Settings > Reading > Discourage search engines.' );
	}

	/**
	 * Pretty permalinks for llms.txt and Markdown URLs.
	 *
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function permalinks() {
		$needs = WD_SEO_Options::get( 'llms_enabled', true ) || WD_SEO_Options::get( 'markdown_enabled', true );
		if ( '' !== (string) get_option( 'permalink_structure' ) ) {
			return self::row( 'permalinks', 'pass', 'Pretty permalinks are enabled.' );
		}
		if ( ! $needs ) {
			return self::row( 'permalinks', 'pass', 'Plain permalinks are in use, and llms.txt and Markdown URLs are disabled.' );
		}
		return self::row( 'permalinks', 'fail', 'Plain permalinks are in use, so /llms.txt and .md URLs may not resolve.', 'Choose a permalink structure under Settings > Permalinks.' );
	}

	/**
	 * Llms.txt reachable when enabled.
	 *
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function llms() {
		if ( ! WD_SEO_Options::get( 'llms_enabled', true ) ) {
			return self::row( 'llms_txt', 'pass', 'llms.txt is disabled.' );
		}
		$response = self::fetch( home_url( '/llms.txt' ) );
		if ( is_wp_error( $response ) ) {
			return self::row( 'llms_txt', 'warn', 'Could not request /llms.txt: ' . $response->get_error_message(), 'Check that the site can make loopback requests.' );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 === $code ) {
			return self::row( 'llms_txt', 'pass', '/llms.txt is reachable.' );
		}
		return self::row( 'llms_txt', 'fail', '/llms.txt returned HTTP ' . $code . '.', 'Check pretty permalinks and regenerate with wp wd-seo llms regenerate.' );
	}

	/**
	 * Duplicate title or canonical tags on the homepage.
	 *
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function duplicates() {
		$response = null !== self::$home ? self::$home : self::fetch( home_url( '/' ) );
		if ( is_wp_error( $response ) ) {
			return self::row( 'duplicate_head_tags', 'warn', 'Could not request the homepage: ' . $response->get_error_message(), 'Check that the site can make loopback requests.' );
		}
		$body       = (string) wp_remote_retrieve_body( $response );
		$titles     = preg_match_all( '/<title[\s>]/i', $body );
		$canonicals = preg_match_all( '/<link[^>]+rel=["\']canonical["\']/i', $body );
		if ( $titles > 1 || $canonicals > 1 ) {
			return self::row( 'duplicate_head_tags', 'warn', sprintf( 'The homepage has %1$d title tags and %2$d canonical links.', $titles, $canonicals ), 'Remove duplicate title or canonical output from the theme or another plugin.' );
		}
		return self::row( 'duplicate_head_tags', 'pass', 'The homepage has one title tag and at most one canonical link.' );
	}

	/**
	 * PageSpeed configuration.
	 *
	 * @return array{id:string,status:string,message:string,fix:string}
	 */
	private static function pagespeed() {
		if ( ! WD_SEO_PageSpeed::is_enabled() ) {
			return self::row( 'pagespeed', 'pass', 'PageSpeed Insights is disabled.' );
		}
		if ( ! WD_SEO_PageSpeed::has_api_key() ) {
			return self::row( 'pagespeed', 'warn', 'PageSpeed Insights is enabled without an API key, so requests may be rate limited.', 'Add a PageSpeed API key under Settings > SEO > Audit.' );
		}
		return self::row( 'pagespeed', 'pass', 'PageSpeed Insights is enabled and an API key is saved.' );
	}
}
