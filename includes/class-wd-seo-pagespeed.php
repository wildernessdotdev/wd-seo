<?php
/**
 * Optional PageSpeed Insights scores for WD SEO.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fetches, stores, schedules, and exposes PageSpeed Insights results.
 */
class WD_SEO_PageSpeed {

	const RESULTS_OPTION = 'wd_seo_pagespeed_results';
	const KEY_OPTION     = 'wd_seo_pagespeed_key';
	const PENDING_OPTION = 'wd_seo_pagespeed_pending';
	const TICK_HOOK      = 'wd_seo_pagespeed_tick';
	const JOB_HOOK       = 'wd_seo_pagespeed_job';
	const HISTORY_LIMIT  = 6;
	const JOB_SPACING    = 90;

	/**
	 * Register cron, REST, and schedule sync.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::TICK_HOOK, array( __CLASS__, 'queue_scheduled_runs' ) );
		add_action( self::JOB_HOOK, array( __CLASS__, 'run_job' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'update_option_' . WD_SEO_OPTION_KEY, array( __CLASS__, 'sync_schedule' ) );
		add_action( 'add_option_' . WD_SEO_OPTION_KEY, array( __CLASS__, 'sync_schedule' ) );
	}

	/**
	 * Add a monthly cron schedule. Weekly already exists in core.
	 *
	 * @param array<string, array<string, mixed>> $schedules Schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function cron_schedules( $schedules ) {
		if ( ! isset( $schedules['monthly'] ) ) {
			$schedules['monthly'] = array(
				'interval' => 30 * DAY_IN_SECONDS,
				'display'  => __( 'Once Monthly', 'wd-seo' ),
			);
		}
		return $schedules;
	}

	/**
	 * Whether the PageSpeed feature is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) WD_SEO_Options::get( 'pagespeed_enabled', false );
	}

	/**
	 * Schedule choice: weekly, monthly, or off.
	 *
	 * @return string
	 */
	public static function schedule() {
		$schedule = (string) WD_SEO_Options::get( 'pagespeed_schedule', 'weekly' );
		return in_array( $schedule, array( 'weekly', 'monthly', 'off' ), true ) ? $schedule : 'weekly';
	}

	/**
	 * Keep the recurring event aligned with the feature toggle and schedule.
	 */
	public static function sync_schedule() {
		$wanted = '';
		if ( self::is_enabled() ) {
			$schedule = self::schedule();
			if ( 'weekly' === $schedule || 'monthly' === $schedule ) {
				$wanted = $schedule;
			}
		}

		$current = wp_get_schedule( self::TICK_HOOK );
		if ( '' === $wanted ) {
			self::clear_events();
			return;
		}
		if ( $current === $wanted ) {
			return;
		}
		wp_unschedule_hook( self::TICK_HOOK );
		wp_schedule_event( time() + HOUR_IN_SECONDS, $wanted, self::TICK_HOOK );
	}

	/**
	 * Remove recurring and queued PageSpeed events.
	 */
	public static function clear_events() {
		wp_unschedule_hook( self::TICK_HOOK );
		wp_unschedule_hook( self::JOB_HOOK );
		delete_option( self::PENDING_OPTION );
	}

	/**
	 * Default URL list: homepage plus the 5 most recent published posts and pages.
	 *
	 * @return array<int, string>
	 */
	public static function default_urls() {
		$urls  = array( home_url( '/' ) );
		$posts = get_posts(
			array(
				'post_type'              => array( 'post', 'page' ),
				'post_status'            => 'publish',
				'posts_per_page'         => 5,
				'orderby'                => 'date',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);
		foreach ( $posts as $post ) {
			$link = get_permalink( $post );
			if ( $link ) {
				$urls[] = $link;
			}
		}
		return self::unique_urls( $urls );
	}

	/**
	 * URLs to test. An empty saved list means the default list.
	 *
	 * @return array<int, string>
	 */
	public static function urls() {
		$saved = trim( (string) WD_SEO_Options::get( 'pagespeed_urls', '' ) );
		if ( '' === $saved ) {
			return self::default_urls();
		}
		$lines = preg_split( '/\r\n|\r|\n/', $saved );
		$urls  = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line ) {
				$urls[] = $line;
			}
		}
		$urls = self::unique_urls( $urls );
		return $urls ? $urls : self::default_urls();
	}

	/**
	 * Sanitize a textarea of URLs.
	 *
	 * @param string $raw Raw textarea.
	 * @return string
	 */
	public static function sanitize_url_list( $raw ) {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $raw );
		$urls  = array();
		foreach ( (array) $lines as $line ) {
			$url = esc_url_raw( trim( (string) $line ) );
			if ( '' !== $url && preg_match( '#^https?://#i', $url ) ) {
				$urls[] = $url;
			}
		}
		return implode( "\n", self::unique_urls( $urls ) );
	}

	/**
	 * Normalize and deduplicate URLs.
	 *
	 * @param array<int, string> $urls URLs.
	 * @return array<int, string>
	 */
	public static function unique_urls( array $urls ) {
		$out = array();
		foreach ( $urls as $url ) {
			$url = esc_url_raw( trim( (string) $url ) );
			if ( '' === $url ) {
				continue;
			}
			$key = untrailingslashit( strtolower( $url ) );
			if ( ! isset( $out[ $key ] ) ) {
				$out[ $key ] = $url;
			}
		}
		return array_values( $out );
	}

	/**
	 * Normalize a URL for storage lookup.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		return untrailingslashit( esc_url_raw( trim( (string) $url ) ) );
	}

	/**
	 * Whether an API key is stored.
	 *
	 * @return bool
	 */
	public static function has_api_key() {
		return '' !== (string) get_option( self::KEY_OPTION, '' );
	}

	/**
	 * Store or clear the API key. Never returned to markup.
	 *
	 * @param string $key   New key, empty to leave unchanged.
	 * @param bool   $clear Whether to delete the stored key.
	 */
	public static function save_api_key( $key, $clear = false ) {
		if ( $clear ) {
			delete_option( self::KEY_OPTION );
			return;
		}
		$key = sanitize_text_field( (string) $key );
		if ( '' === $key ) {
			return;
		}
		update_option( self::KEY_OPTION, $key, false );
	}

	/**
	 * Queue one job per URL and strategy, spaced apart.
	 */
	public static function queue_scheduled_runs() {
		if ( ! self::is_enabled() || 'off' === self::schedule() ) {
			return;
		}
		self::queue_urls( self::urls(), array( 'mobile', 'desktop' ), 30 );
	}

	/**
	 * Queue URL/strategy jobs.
	 *
	 * @param array<int, string> $urls       URLs.
	 * @param array<int, string> $strategies Strategies.
	 * @param int                $delay      Seconds before the first job.
	 * @return int Number of jobs queued.
	 */
	public static function queue_urls( array $urls, array $strategies, $delay = 5 ) {
		$queued  = 0;
		$offset  = max( 0, (int) $delay );
		$pending = self::pending();
		foreach ( $urls as $url ) {
			foreach ( $strategies as $strategy ) {
				$strategy = self::sanitize_strategy( $strategy );
				if ( '' === $strategy ) {
					continue;
				}
				if ( wp_next_scheduled( self::JOB_HOOK, array( $url, $strategy ) ) ) {
					continue;
				}
				wp_schedule_single_event( time() + $offset, self::JOB_HOOK, array( $url, $strategy ) );
				$pending[ self::pending_key( $url, $strategy ) ] = time();
				$offset += self::JOB_SPACING;
				++$queued;
			}
		}
		update_option( self::PENDING_OPTION, $pending, false );
		return $queued;
	}

	/**
	 * Cron job: run one URL and strategy.
	 *
	 * @param string $url      URL.
	 * @param string $strategy Strategy.
	 */
	public static function run_job( $url, $strategy ) {
		self::run( (string) $url, (string) $strategy );
		self::clear_pending( (string) $url, (string) $strategy );
	}

	/**
	 * Run PageSpeed Insights for one URL and strategy and store a compact result.
	 *
	 * @param string $url      URL.
	 * @param string $strategy mobile|desktop.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function run( $url, $strategy ) {
		$url      = esc_url_raw( trim( (string) $url ) );
		$strategy = self::sanitize_strategy( $strategy );
		if ( '' === $url || '' === $strategy ) {
			return new WP_Error( 'wd_seo_speed_invalid', __( 'A URL and a strategy of mobile or desktop are required.', 'wd-seo' ) );
		}

		$endpoint = add_query_arg(
			array(
				'url'      => $url,
				'strategy' => $strategy,
			),
			'https://www.googleapis.com/pagespeedonline/v5/runPagespeed'
		);
		foreach ( array( 'performance', 'accessibility', 'best-practices', 'seo' ) as $category ) {
			$endpoint .= '&category=' . rawurlencode( $category );
		}
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( '' !== $key ) {
			$endpoint = add_query_arg( 'key', $key, $endpoint );
		}

		$response = wp_remote_get(
			$endpoint,
			array(
				'timeout' => 60,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			$result = self::error_result( $url, $strategy, $response->get_error_message() );
			self::store( $result );
			return $result;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			$message = __( 'PageSpeed Insights request failed.', 'wd-seo' );
			if ( is_array( $body ) && isset( $body['error']['message'] ) ) {
				$message = sanitize_text_field( (string) $body['error']['message'] );
			}
			if ( 429 === $code ) {
				$message = __( 'PageSpeed Insights rate limit reached.', 'wd-seo' ) . ' ' . $message;
			}
			$result = self::error_result( $url, $strategy, $message, $code );
			self::store( $result );
			return $result;
		}

		$result = self::compact_result( $url, $strategy, $body );
		self::store( $result );
		return $result;
	}

	/**
	 * Build a compact stored result from the PSI response.
	 *
	 * @param string               $url      URL.
	 * @param string               $strategy Strategy.
	 * @param array<string, mixed> $body     Decoded response.
	 * @return array<string, mixed>
	 */
	private static function compact_result( $url, $strategy, array $body ) {
		$categories = isset( $body['lighthouseResult']['categories'] ) && is_array( $body['lighthouseResult']['categories'] ) ? $body['lighthouseResult']['categories'] : array();
		$scores     = array();
		foreach ( array( 'performance', 'accessibility', 'best-practices', 'seo' ) as $category ) {
			$score = null;
			if ( isset( $categories[ $category ]['score'] ) && is_numeric( $categories[ $category ]['score'] ) ) {
				$score = (int) round( ( (float) $categories[ $category ]['score'] ) * 100 );
			}
			$scores[ $category ] = $score;
		}

		return array(
			'url'      => $url,
			'strategy' => $strategy,
			'fetched'  => time(),
			'scores'   => $scores,
			'field'    => self::field_data( $body ),
			'error'    => '',
		);
	}

	/**
	 * Extract CrUX field data when present.
	 *
	 * @param array<string, mixed> $body Decoded response.
	 * @return array<string, array<string, mixed>>|null
	 */
	private static function field_data( array $body ) {
		if ( empty( $body['loadingExperience']['metrics'] ) || ! is_array( $body['loadingExperience']['metrics'] ) ) {
			return null;
		}
		$map = array(
			'lcp' => 'LARGEST_CONTENTFUL_PAINT_MS',
			'inp' => 'INTERACTION_TO_NEXT_PAINT',
			'cls' => 'CUMULATIVE_LAYOUT_SHIFT_SCORE',
		);
		$out = array();
		foreach ( $map as $name => $metric ) {
			if ( ! isset( $body['loadingExperience']['metrics'][ $metric ] ) || ! is_array( $body['loadingExperience']['metrics'][ $metric ] ) ) {
				continue;
			}
			$row   = $body['loadingExperience']['metrics'][ $metric ];
			$value = isset( $row['percentile'] ) ? $row['percentile'] : null;
			if ( 'cls' === $name && is_numeric( $value ) ) {
				$value = round( ( (float) $value ) / 100, 3 );
			}
			$out[ $name ] = array(
				'value'    => is_numeric( $value ) ? $value + 0 : null,
				'category' => isset( $row['category'] ) ? sanitize_key( strtolower( (string) $row['category'] ) ) : '',
			);
		}
		return $out ? $out : null;
	}

	/**
	 * Error result.
	 *
	 * @param string $url      URL.
	 * @param string $strategy Strategy.
	 * @param string $message  Error message.
	 * @param int    $code     HTTP status.
	 * @return array<string, mixed>
	 */
	private static function error_result( $url, $strategy, $message, $code = 0 ) {
		return array(
			'url'      => $url,
			'strategy' => $strategy,
			'fetched'  => time(),
			'scores'   => array(
				'performance'    => null,
				'accessibility'  => null,
				'best-practices' => null,
				'seo'            => null,
			),
			'field'    => null,
			'error'    => sanitize_text_field( $message ),
			'status'   => (int) $code,
		);
	}

	/**
	 * Store latest result and keep the last 6 history entries.
	 *
	 * @param array<string, mixed> $result Compact result.
	 */
	private static function store( array $result ) {
		$all = get_option( self::RESULTS_OPTION, array() );
		if ( ! is_array( $all ) ) {
			$all = array();
		}
		$key      = self::normalize_url( $result['url'] );
		$strategy = $result['strategy'];
		if ( ! isset( $all[ $key ] ) || ! is_array( $all[ $key ] ) ) {
			$all[ $key ] = array();
		}
		$history = isset( $all[ $key ][ $strategy ]['history'] ) && is_array( $all[ $key ][ $strategy ]['history'] ) ? $all[ $key ][ $strategy ]['history'] : array();
		array_unshift( $history, $result );
		$history = array_slice( $history, 0, self::HISTORY_LIMIT );
		$all[ $key ][ $strategy ] = array(
			'latest'  => $result,
			'history' => $history,
		);
		if ( false === get_option( self::RESULTS_OPTION, false ) ) {
			add_option( self::RESULTS_OPTION, $all, '', false );
		} else {
			update_option( self::RESULTS_OPTION, $all, false );
		}
	}

	/**
	 * Latest stored result for a URL and strategy.
	 *
	 * @param string $url      URL.
	 * @param string $strategy Strategy.
	 * @return array<string, mixed>|null
	 */
	public static function latest( $url, $strategy ) {
		$all = get_option( self::RESULTS_OPTION, array() );
		$key = self::normalize_url( $url );
		if ( ! is_array( $all ) || empty( $all[ $key ][ $strategy ]['latest'] ) || ! is_array( $all[ $key ][ $strategy ]['latest'] ) ) {
			return null;
		}
		return $all[ $key ][ $strategy ]['latest'];
	}

	/**
	 * Status payload for CLI, abilities, and the admin UI.
	 *
	 * @param string $url Optional URL filter.
	 * @return array<string, mixed>
	 */
	public static function status( $url = '' ) {
		$urls = '' !== trim( (string) $url ) ? array( esc_url_raw( trim( (string) $url ) ) ) : self::urls();
		$rows = array();
		foreach ( $urls as $item ) {
			$row = array(
				'url'     => $item,
				'mobile'  => self::latest( $item, 'mobile' ),
				'desktop' => self::latest( $item, 'desktop' ),
				'pending' => array(
					'mobile'  => self::is_pending( $item, 'mobile' ),
					'desktop' => self::is_pending( $item, 'desktop' ),
				),
			);
			$rows[] = $row;
		}
		return array(
			'enabled'  => self::is_enabled(),
			'schedule' => self::schedule(),
			'api_key'  => self::has_api_key() ? 'saved' : 'none',
			'next_run' => wp_next_scheduled( self::TICK_HOOK ) ? (int) wp_next_scheduled( self::TICK_HOOK ) : null,
			'results'  => $rows,
		);
	}

	/**
	 * Pending map.
	 *
	 * @return array<string, int>
	 */
	public static function pending() {
		$pending = get_option( self::PENDING_OPTION, array() );
		return is_array( $pending ) ? $pending : array();
	}

	/**
	 * Pending key.
	 *
	 * @param string $url      URL.
	 * @param string $strategy Strategy.
	 * @return string
	 */
	private static function pending_key( $url, $strategy ) {
		return self::normalize_url( $url ) . '|' . $strategy;
	}

	/**
	 * Whether a URL/strategy is queued.
	 *
	 * @param string $url      URL.
	 * @param string $strategy Strategy.
	 * @return bool
	 */
	public static function is_pending( $url, $strategy ) {
		$pending = self::pending();
		return isset( $pending[ self::pending_key( $url, $strategy ) ] );
	}

	/**
	 * Clear one pending flag.
	 *
	 * @param string $url      URL.
	 * @param string $strategy Strategy.
	 */
	public static function clear_pending( $url, $strategy ) {
		$pending = self::pending();
		unset( $pending[ self::pending_key( $url, $strategy ) ] );
		update_option( self::PENDING_OPTION, $pending, false );
	}

	/**
	 * Sanitize strategy.
	 *
	 * @param string $strategy Strategy.
	 * @return string
	 */
	public static function sanitize_strategy( $strategy ) {
		$strategy = sanitize_key( (string) $strategy );
		return in_array( $strategy, array( 'mobile', 'desktop' ), true ) ? $strategy : '';
	}

	/**
	 * Format a timestamp in the site timezone.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	public static function format_time( $timestamp ) {
		$timestamp = (int) $timestamp;
		if ( $timestamp <= 0 ) {
			return '';
		}
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $timestamp );
	}

	/**
	 * Score band.
	 *
	 * @param int|null $score Score.
	 * @return string
	 */
	public static function score_band( $score ) {
		if ( null === $score || '' === $score ) {
			return 'none';
		}
		$score = (int) $score;
		if ( $score >= 90 ) {
			return 'good';
		}
		if ( $score >= 50 ) {
			return 'mid';
		}
		return 'poor';
	}

	/**
	 * Register REST routes used by Run again / Run now.
	 */
	public static function register_rest() {
		register_rest_route(
			'wd-seo/v1',
			'/speed/run',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_run' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
				'args'                => array(
					'url'      => array(
						'type'     => 'string',
						'required' => true,
					),
					'strategy' => array(
						'type' => 'string',
						'enum' => array( 'mobile', 'desktop', 'both' ),
					),
				),
			)
		);
		register_rest_route(
			'wd-seo/v1',
			'/speed/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_status' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
	}

	/**
	 * REST permission: users who can manage options. Cookie authentication requires the REST nonce.
	 *
	 * @return bool
	 */
	public static function rest_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Queue a run and return immediately.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_run( $request ) {
		if ( ! self::is_enabled() ) {
			return new WP_Error( 'wd_seo_speed_disabled', __( 'PageSpeed scores are disabled.', 'wd-seo' ), array( 'status' => 400 ) );
		}
		$url = esc_url_raw( (string) $request->get_param( 'url' ) );
		if ( '' === $url ) {
			return new WP_Error( 'wd_seo_speed_invalid', __( 'A URL is required.', 'wd-seo' ), array( 'status' => 400 ) );
		}
		$strategy = (string) $request->get_param( 'strategy' );
		$strategies = ( '' === $strategy || 'both' === $strategy ) ? array( 'mobile', 'desktop' ) : array( self::sanitize_strategy( $strategy ) );
		$strategies = array_values( array_filter( $strategies ) );
		if ( ! $strategies ) {
			return new WP_Error( 'wd_seo_speed_invalid', __( 'Strategy must be mobile, desktop, or both.', 'wd-seo' ), array( 'status' => 400 ) );
		}
		self::queue_urls( array( $url ), $strategies, 1 );
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
		return rest_ensure_response( self::status( $url ) );
	}

	/**
	 * REST status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function rest_status( $request ) {
		$url = (string) $request->get_param( 'url' );
		return rest_ensure_response( self::status( $url ) );
	}
}
