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
	const PENDING_TTL    = 900;
	const HTTP_TIMEOUT   = 60;

	/**
	 * Register cron, REST, and schedule sync hooks.
	 */
	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'cron_schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval
		add_action( self::TICK_HOOK, array( __CLASS__, 'queue_scheduled_runs' ) );
		add_action( self::JOB_HOOK, array( __CLASS__, 'run_job' ), 10, 2 );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'update_option_' . WD_SEO_OPTION_KEY, array( __CLASS__, 'sync_schedule' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ) );
		add_action( 'add_option_' . WD_SEO_OPTION_KEY, array( __CLASS__, 'sync_schedule' ) );
	}

	/**
	 * Add a monthly cron schedule. Weekly already exists in core.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing cron schedules.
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
	 * One-time cleanup for 0.3.1: drop per-URL jobs, non-home results, and the URL list.
	 */
	public static function maybe_upgrade() {
		$stored = (string) get_option( 'wd_seo_version', '' );
		if ( '' !== $stored && version_compare( $stored, '0.3.1', '>=' ) ) {
			return;
		}

		wp_unschedule_hook( self::JOB_HOOK );

		$pending = self::pending();
		if ( $pending ) {
			delete_option( self::PENDING_OPTION );
		}

		$results = get_option( self::RESULTS_OPTION, array() );
		if ( is_array( $results ) && $results ) {
			$home = self::normalize_url( self::homepage_url() );
			$kept = array();
			foreach ( $results as $url => $row ) {
				if ( self::normalize_url( (string) $url ) === $home ) {
					$kept[ $url ] = $row;
				}
			}
			if ( $kept !== $results ) {
				update_option( self::RESULTS_OPTION, $kept, false );
			}
		}

		$options = get_option( WD_SEO_OPTION_KEY, array() );
		if ( is_array( $options ) && array_key_exists( 'pagespeed_urls', $options ) ) {
			unset( $options['pagespeed_urls'] );
			update_option( WD_SEO_OPTION_KEY, $options, true );
		}

		update_option( 'wd_seo_version', WD_SEO_VERSION, false );
		self::sync_schedule();
	}

	/**
	 * Whether the PageSpeed feature is explicitly opted into.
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
	 * Homepage URL tracked on the schedule.
	 *
	 * @return string
	 */
	public static function homepage_url() {
		return home_url( '/' );
	}

	/**
	 * URLs tracked on the schedule. Homepage only.
	 *
	 * @return array<int, string>
	 */
	public static function urls() {
		return array( self::homepage_url() );
	}

	/**
	 * Normalize a URL for storage lookup.
	 *
	 * @param string $url URL to normalize.
	 * @return string
	 */
	public static function normalize_url( $url ) {
		return untrailingslashit( esc_url_raw( trim( (string) $url ) ) );
	}

	/**
	 * Validate that a target URL uses HTTP(S) and belongs to this site's host.
	 *
	 * Prevents using the PageSpeed endpoint to probe arbitrary external or internal URLs.
	 *
	 * @param string $url Candidate URL.
	 * @return string|WP_Error Validated URL or error.
	 */
	public static function validate_url( $url ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) );
		if ( '' === $url ) {
			return new WP_Error( 'wd_seo_speed_invalid_url', __( 'A valid http or https URL is required.', 'wd-seo' ), array( 'status' => 400 ) );
		}

		$target_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$site_host   = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );
		if ( '' === $target_host || $target_host !== $site_host ) {
			return new WP_Error( 'wd_seo_speed_invalid_host', __( 'PageSpeed checks are restricted to URLs on this site.', 'wd-seo' ), array( 'status' => 400 ) );
		}

		return $url;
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
	 * Masked placeholder for a saved API key. Only the last four characters are exposed.
	 *
	 * @return string
	 */
	public static function masked_api_key() {
		$key = (string) get_option( self::KEY_OPTION, '' );
		if ( '' === $key ) {
			return '';
		}
		$mask = '••••••••••••';
		if ( strlen( $key ) <= 4 ) {
			return $mask;
		}
		return $mask . substr( $key, -4 );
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
	 * Queue URL/strategy cron jobs.
	 *
	 * @param array<int, string> $urls       URLs to queue.
	 * @param array<int, string> $strategies Strategies to queue.
	 * @param int                $delay      Seconds before the first job.
	 * @return int Number of jobs queued.
	 */
	public static function queue_urls( array $urls, array $strategies, $delay = 5 ) {
		$queued  = 0;
		$offset  = max( 0, (int) $delay );
		$pending = self::pending();
		foreach ( $urls as $url ) {
			$validated = self::validate_url( $url );
			if ( is_wp_error( $validated ) ) {
				continue;
			}
			foreach ( $strategies as $strategy ) {
				$strategy = self::sanitize_strategy( $strategy );
				if ( '' === $strategy ) {
					continue;
				}
				if ( wp_next_scheduled( self::JOB_HOOK, array( $validated, $strategy ) ) ) {
					continue;
				}
				wp_schedule_single_event( time() + $offset, self::JOB_HOOK, array( $validated, $strategy ) );
				$pending[ self::pending_key( $validated, $strategy ) ] = time();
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
	 * @param string $url      Target URL.
	 * @param string $strategy Strategy (mobile or desktop).
	 */
	public static function run_job( $url, $strategy ) {
		self::run( (string) $url, (string) $strategy );
		self::clear_pending( (string) $url, (string) $strategy );
	}

	/**
	 * Write a structured diagnostic line when WP_DEBUG is enabled. Never logs API keys.
	 *
	 * @param string               $event   Short event identifier.
	 * @param array<string, mixed> $context Safe diagnostic metadata.
	 */
	private static function log( $event, array $context = array() ) {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
			return;
		}
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		error_log( '[WD SEO PageSpeed] ' . $event . ' ' . wp_json_encode( $context ) );
	}

	/**
	 * Classify a WP_Error from wp_safe_remote_get into a clear admin-facing error.
	 *
	 * @param WP_Error $error Transport error.
	 * @return array{type: string, message: string}
	 */
	private static function classify_wp_error( WP_Error $error ) {
		$code = (string) $error->get_error_code();
		$raw  = sanitize_text_field( (string) $error->get_error_message() );
		$low  = strtolower( $raw );

		if ( 'http_request_timed_out' === $code || false !== strpos( $low, 'timed out' ) || false !== strpos( $low, 'curl error 28' ) ) {
			return array(
				'type'    => 'timeout',
				'message' => sprintf(
					/* translators: %d: request timeout in seconds. */
					__( 'PageSpeed Insights timed out after %d seconds. Google can be slow under load; try again shortly.', 'wd-seo' ),
					self::HTTP_TIMEOUT
				),
			);
		}

		return array(
			'type'    => 'no_response',
			'message' => sprintf(
				/* translators: %s: transport error message. */
				__( 'No response from Google PageSpeed Insights (connection error): %s', 'wd-seo' ),
				$raw
			),
		);
	}

	/**
	 * Classify an HTTP or API error payload from Google PageSpeed Insights.
	 *
	 * @param int                       $code     HTTP status code.
	 * @param array<string, mixed>|null $body     Decoded JSON body, or null if invalid.
	 * @param string                    $raw_body Raw response body.
	 * @param bool                      $has_key  Whether an API key was sent.
	 * @return array{type: string, message: string}
	 */
	private static function classify_http_error( $code, $body, $raw_body, $has_key ) {
		if ( 0 === $code || '' === trim( $raw_body ) ) {
			return array(
				'type'    => 'no_response',
				'message' => __( 'PageSpeed Insights returned an empty response. Try again shortly.', 'wd-seo' ),
			);
		}

		if ( ! is_array( $body ) ) {
			return array(
				'type'    => 'invalid_json',
				'message' => sprintf(
					/* translators: %d: HTTP status code. */
					__( 'PageSpeed Insights returned an unreadable response (HTTP %d).', 'wd-seo' ),
					$code
				),
			);
		}

		$api_msg    = isset( $body['error']['message'] ) ? sanitize_text_field( (string) $body['error']['message'] ) : '';
		$api_status = isset( $body['error']['status'] ) ? strtoupper( (string) $body['error']['status'] ) : '';
		$reason     = '';
		if ( ! empty( $body['error']['details'] ) && is_array( $body['error']['details'] ) ) {
			foreach ( $body['error']['details'] as $detail ) {
				if ( is_array( $detail ) && ! empty( $detail['reason'] ) ) {
					$reason = strtoupper( (string) $detail['reason'] );
					break;
				}
			}
		}
		if ( '' === $reason && ! empty( $body['error']['errors'][0]['reason'] ) ) {
			$reason = strtoupper( (string) $body['error']['errors'][0]['reason'] );
		}

		if ( 429 === $code || 'RESOURCE_EXHAUSTED' === $api_status || in_array( $reason, array( 'RATELIMITEXCEEDED', 'DAILYLIMITEXCEEDED', 'QUOTAEXCEEDED' ), true ) ) {
			$hint = $has_key
				? __( 'Your Google Cloud project PageSpeed quota was reached.', 'wd-seo' )
				: __( 'Keyless requests share Google\'s public quota. Add a free PageSpeed Insights API key above to avoid rate limits.', 'wd-seo' );
			return array(
				'type'    => 'quota',
				'message' => trim( __( 'PageSpeed Insights quota exceeded (HTTP 429).', 'wd-seo' ) . ' ' . $hint ),
			);
		}

		if ( 403 === $code || 'PERMISSION_DENIED' === $api_status || in_array( $reason, array( 'ACCESS_DENIED', 'API_KEY_INVALID', 'SERVICE_DISABLED', 'FORBIDDEN' ), true ) ) {
			if ( $has_key ) {
				$msg = sprintf(
					/* translators: 1: HTTP status code, 2: API error message. */
					__( 'API key rejected (HTTP %1$d): %2$s Ensure the PageSpeed Insights API is enabled in Google Cloud and the key has no HTTP referrer restriction blocking server requests.', 'wd-seo' ),
					$code,
					'' !== $api_msg ? $api_msg : __( 'Permission denied.', 'wd-seo' )
				);
			} else {
				$msg = sprintf(
					/* translators: 1: HTTP status code, 2: API error message. */
					__( 'PageSpeed Insights denied the request (HTTP %1$d): %2$s', 'wd-seo' ),
					$code,
					'' !== $api_msg ? $api_msg : __( 'Permission denied.', 'wd-seo' )
				);
			}
			return array(
				'type'    => 'api_key',
				'message' => $msg,
			);
		}

		return array(
			'type'    => 'http_error',
			'message' => sprintf(
				/* translators: 1: HTTP status code, 2: API error message. */
				__( 'PageSpeed Insights error (HTTP %1$d): %2$s', 'wd-seo' ),
				$code,
				'' !== $api_msg ? $api_msg : __( 'Request failed.', 'wd-seo' )
			),
		);
	}

	/**
	 * Run PageSpeed Insights for one URL and strategy and store a compact result.
	 *
	 * Requires explicit opt-in via the pagespeed_enabled setting.
	 *
	 * @param string $url      Target URL on this site.
	 * @param string $strategy Strategy: mobile or desktop.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function run( $url, $strategy ) {
		if ( ! self::is_enabled() ) {
			return new WP_Error( 'wd_seo_speed_disabled', __( 'PageSpeed scores are disabled. Enable them in SEO Settings to run checks.', 'wd-seo' ), array( 'status' => 400 ) );
		}

		$validated = self::validate_url( $url );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		$url      = $validated;
		$strategy = self::sanitize_strategy( $strategy );
		if ( '' === $strategy ) {
			return new WP_Error( 'wd_seo_speed_invalid', __( 'Strategy must be mobile or desktop.', 'wd-seo' ), array( 'status' => 400 ) );
		}

		$key     = (string) get_option( self::KEY_OPTION, '' );
		$has_key = '' !== $key;
		$params  = array(
			'url'      => rawurlencode( $url ),
			'strategy' => $strategy,
		);
		if ( $has_key ) {
			$params['key'] = $key;
		}
		$endpoint = add_query_arg( $params, 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' );

		// Append repeated categories last: add_query_arg() collapses duplicate keys.
		foreach ( array( 'performance', 'accessibility', 'best-practices', 'seo' ) as $category ) {
			$endpoint .= '&category=' . rawurlencode( $category );
		}

		$started  = microtime( true );
		$response = wp_safe_remote_get(
			$endpoint,
			array(
				'timeout' => self::HTTP_TIMEOUT,
				'headers' => array( 'Accept' => 'application/json' ),
			)
		);
		$elapsed  = (int) round( ( microtime( true ) - $started ) * 1000 );

		if ( is_wp_error( $response ) ) {
			$classified = self::classify_wp_error( $response );
			self::log(
				'request_error',
				array(
					'url'         => $url,
					'strategy'    => $strategy,
					'has_key'     => $has_key,
					'duration_ms' => $elapsed,
					'error_type'  => $classified['type'],
					'wp_code'     => $response->get_error_code(),
					'message'     => $response->get_error_message(),
				)
			);
			$result = self::error_result( $url, $strategy, $classified['message'], 0, $classified['type'] );
			self::store( $result );
			return $result;
		}

		$code     = (int) wp_remote_retrieve_response_code( $response );
		$raw_body = (string) wp_remote_retrieve_body( $response );
		$body     = json_decode( $raw_body, true );
		if ( 200 !== $code || ! is_array( $body ) ) {
			$classified = self::classify_http_error( $code, is_array( $body ) ? $body : null, $raw_body, $has_key );
			self::log(
				'api_error',
				array(
					'url'         => $url,
					'strategy'    => $strategy,
					'has_key'     => $has_key,
					'duration_ms' => $elapsed,
					'http_status' => $code,
					'error_type'  => $classified['type'],
					'message'     => $classified['message'],
				)
			);
			$result = self::error_result( $url, $strategy, $classified['message'], $code, $classified['type'] );
			self::store( $result );
			return $result;
		}

		$result = self::compact_result( $url, $strategy, $body );
		self::log(
			'request_ok',
			array(
				'url'         => $url,
				'strategy'    => $strategy,
				'has_key'     => $has_key,
				'duration_ms' => $elapsed,
				'http_status' => $code,
				'scores'      => $result['scores'],
			)
		);
		self::store( $result );
		return $result;
	}

	/**
	 * Build a compact stored result from the PSI response.
	 *
	 * @param string               $url      Target URL.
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
			'url'        => $url,
			'strategy'   => $strategy,
			'fetched'    => time(),
			'scores'     => $scores,
			'field'      => self::field_data( $body ),
			'error'      => '',
			'error_type' => '',
			'status'     => 200,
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
	 * Build a compact error result.
	 *
	 * @param string $url        Target URL.
	 * @param string $strategy   Strategy.
	 * @param string $message    Error message.
	 * @param int    $code       HTTP status code.
	 * @param string $error_type Classified error type.
	 * @return array<string, mixed>
	 */
	private static function error_result( $url, $strategy, $message, $code = 0, $error_type = 'http_error' ) {
		return array(
			'url'        => $url,
			'strategy'   => $strategy,
			'fetched'    => time(),
			'scores'     => array(
				'performance'    => null,
				'accessibility'  => null,
				'best-practices' => null,
				'seo'            => null,
			),
			'field'      => null,
			'error'      => sanitize_text_field( $message ),
			'error_type' => sanitize_key( $error_type ),
			'status'     => (int) $code,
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
		$history                  = array_slice( $history, 0, self::HISTORY_LIMIT );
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
	 * @param string $url      Target URL.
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
			$row    = array(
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
	 * Pending map, pruned of entries older than PENDING_TTL.
	 *
	 * @return array<string, int>
	 */
	public static function pending() {
		$pending = get_option( self::PENDING_OPTION, array() );
		if ( ! is_array( $pending ) ) {
			return array();
		}
		$now   = time();
		$clean = array();
		foreach ( $pending as $key => $ts ) {
			if ( ( $now - (int) $ts ) < self::PENDING_TTL ) {
				$clean[ $key ] = (int) $ts;
			}
		}
		if ( count( $clean ) !== count( $pending ) ) {
			update_option( self::PENDING_OPTION, $clean, false );
		}
		return $clean;
	}

	/**
	 * Pending key for a URL and strategy.
	 *
	 * @param string $url      Target URL.
	 * @param string $strategy Strategy.
	 * @return string
	 */
	private static function pending_key( $url, $strategy ) {
		return self::normalize_url( $url ) . '|' . $strategy;
	}

	/**
	 * Whether a URL/strategy is queued.
	 *
	 * @param string $url      Target URL.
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
	 * @param string $url      Target URL.
	 * @param string $strategy Strategy.
	 */
	public static function clear_pending( $url, $strategy ) {
		$pending = self::pending();
		unset( $pending[ self::pending_key( $url, $strategy ) ] );
		update_option( self::PENDING_OPTION, $pending, false );
	}

	/**
	 * Sanitize strategy slug.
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
	 * Score band classification for badge styling.
	 *
	 * @param int|null $score Lighthouse score (0-100) or null.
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
					'sync'     => array(
						'type'    => 'boolean',
						'default' => true,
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
	 * Run or queue a PageSpeed check via REST.
	 *
	 * Manual admin runs default to synchronous execution (one strategy per HTTP request)
	 * so sites with DISABLE_WP_CRON receive results immediately instead of stalling on cron.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_run( $request ) {
		if ( ! self::is_enabled() ) {
			return new WP_Error( 'wd_seo_speed_disabled', __( 'PageSpeed scores are disabled.', 'wd-seo' ), array( 'status' => 400 ) );
		}
		$validated = self::validate_url( (string) $request->get_param( 'url' ) );
		if ( is_wp_error( $validated ) ) {
			return $validated;
		}
		$strategy   = (string) $request->get_param( 'strategy' );
		$strategies = ( '' === $strategy || 'both' === $strategy ) ? array( 'mobile', 'desktop' ) : array( self::sanitize_strategy( $strategy ) );
		$strategies = array_values( array_filter( $strategies ) );
		if ( ! $strategies ) {
			return new WP_Error( 'wd_seo_speed_invalid', __( 'Strategy must be mobile, desktop, or both.', 'wd-seo' ), array( 'status' => 400 ) );
		}

		$sync = $request->get_param( 'sync' );
		$sync = null === $sync ? true : (bool) $sync;

		if ( $sync ) {
			// Give PHP enough headroom for a single 60-second PSI call.
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( self::HTTP_TIMEOUT + 15 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,Squiz.PHP.DiscouragedFunctions.Discouraged
			}
			$ran = array();
			foreach ( $strategies as $strat ) {
				$res = self::run( $validated, $strat );
				self::clear_pending( $validated, $strat );
				if ( is_wp_error( $res ) ) {
					return $res;
				}
				$ran[ $strat ] = $res;
			}
			$payload        = self::status( $validated );
			$payload['ran'] = $ran;
			return rest_ensure_response( $payload );
		}

		self::queue_urls( array( $validated ), $strategies, 1 );
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron();
		}
		return rest_ensure_response( self::status( $validated ) );
	}

	/**
	 * REST status endpoint.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public static function rest_status( $request ) {
		$url = (string) $request->get_param( 'url' );
		return rest_ensure_response( self::status( $url ) );
	}
}
