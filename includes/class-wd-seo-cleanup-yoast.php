<?php
/**
 * Optional cleanup of leftover Yoast SEO data, with backup and restore.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Backs up and removes Yoast post meta, term meta, and options. Yoast tables are listed but not dropped.
 */
class WD_SEO_Cleanup_Yoast {

	const BACKUP_VERSION = 1;

	/**
	 * Whether Yoast SEO is active.
	 *
	 * @return bool
	 */
	public static function yoast_active() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return true;
		}
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		return is_plugin_active( 'wordpress-seo/wp-seo.php' );
	}

	/**
	 * Whether WD SEO has imported Yoast data.
	 *
	 * @return bool
	 */
	public static function wd_imported() {
		global $wpdb;
		$like = $wpdb->esc_like( '_wd_seo_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $like ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$terms = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $like ) );
		return ( $posts + $terms ) > 0;
	}

	/**
	 * Backup directory.
	 *
	 * @return string
	 */
	public static function backup_dir() {
		$uploads = wp_get_upload_dir();
		return trailingslashit( $uploads['basedir'] ) . 'wd-seo-backups';
	}

	/**
	 * Create the backup directory with guards.
	 *
	 * @return string|WP_Error
	 */
	private static function prepare_dir() {
		$dir = self::backup_dir();
		if ( ! wp_mkdir_p( $dir ) ) {
			return new WP_Error( 'wd_seo_backup_dir', 'Could not create ' . $dir );
		}
		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		$htaccess = $dir . '/.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			$rules = "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n";
			file_put_contents( $htaccess, $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * Collect Yoast data.
	 *
	 * @return array<string, mixed>
	 */
	public static function collect() {
		global $wpdb;
		$like = $wpdb->esc_like( '_yoast_wpseo_' ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$postmeta = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE meta_key LIKE %s ORDER BY meta_id ASC", $like ), ARRAY_A );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$termmeta = $wpdb->get_results( $wpdb->prepare( "SELECT meta_id, term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key LIKE %s ORDER BY meta_id ASC", $like ), ARRAY_A );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$option_names = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'wpseo%' OR option_name LIKE '\_yoast\_%' ORDER BY option_name ASC" );
		$options      = array();
		foreach ( $option_names as $name ) {
			// Read raw values so an empty string is not turned into null by the options cache.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$value            = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			$options[ $name ] = null === $value ? '' : $value;
		}

		return array(
			'postmeta' => $postmeta ? $postmeta : array(),
			'termmeta' => $termmeta ? $termmeta : array(),
			'options'  => $options,
			'tables'   => self::yoast_tables(),
		);
	}

	/**
	 * Yoast custom tables, listed only.
	 *
	 * @return array<int, array{table:string,rows:int}>
	 */
	public static function yoast_tables() {
		global $wpdb;
		$like = $wpdb->esc_like( $wpdb->prefix . 'yoast_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$names = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
		$out   = array();
		foreach ( $names as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$rows  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $name ) );
			$out[] = array(
				'table' => $name,
				'rows'  => $rows,
			);
		}
		return $out;
	}

	/**
	 * Counts for a collected dataset.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return array<string, int>
	 */
	public static function counts( array $data ) {
		return array(
			'postmeta' => count( $data['postmeta'] ),
			'termmeta' => count( $data['termmeta'] ),
			'options'  => count( $data['options'] ),
		);
	}

	/**
	 * Checksum of the data portion.
	 *
	 * @param array<string, mixed> $data     Data.
	 * @param bool                 $with_ids Include meta_id values, used to verify older backups.
	 * @return string
	 */
	public static function checksum( array $data, $with_ids = false ) {
		$strip = static function ( $rows ) use ( $with_ids ) {
			$out = array();
			foreach ( $rows as $row ) {
				if ( ! $with_ids ) {
					unset( $row['meta_id'] );
				}
				$out[] = $row;
			}
			return $out;
		};
		return hash( 'sha256', (string) wp_json_encode( array( $strip( $data['postmeta'] ), $strip( $data['termmeta'] ), $data['options'] ) ) );
	}

	/**
	 * Write and verify a backup.
	 *
	 * @param array<string, mixed> $data Data.
	 * @return string|WP_Error Backup path.
	 */
	public static function write_backup( array $data ) {
		$dir = self::prepare_dir();
		if ( is_wp_error( $dir ) ) {
			return $dir;
		}
		$payload = array(
			'backup_version' => self::BACKUP_VERSION,
			'plugin_version' => WD_SEO_VERSION,
			'created'        => gmdate( 'c' ),
			'counts'         => self::counts( $data ),
			'checksum'       => self::checksum( $data ),
			'data'           => $data,
		);
		$file    = trailingslashit( $dir ) . 'yoast-' . gmdate( 'Ymd-His' ) . '.json';
		$json    = wp_json_encode( $payload );
		if ( false === file_put_contents( $file, $json ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			return new WP_Error( 'wd_seo_backup_write', 'Could not write ' . $file );
		}

		$read = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $read ) || ! isset( $read['data'], $read['counts'], $read['checksum'] ) ) {
			return new WP_Error( 'wd_seo_backup_verify', 'Backup could not be re-read: ' . $file );
		}
		if ( self::counts( $read['data'] ) !== $read['counts'] || self::checksum( $read['data'] ) !== $read['checksum'] ) {
			return new WP_Error( 'wd_seo_backup_verify', 'Backup verification failed: ' . $file );
		}
		if ( self::counts( $data ) !== $read['counts'] || self::checksum( $data ) !== $read['checksum'] ) {
			return new WP_Error( 'wd_seo_backup_verify', 'Backup does not match the current Yoast data: ' . $file );
		}
		return $file;
	}

	/**
	 * Delete collected Yoast meta and options. Tables are left in place.
	 *
	 * @param array<string, mixed> $data Data that was backed up.
	 * @return array<string, int> Deleted counts.
	 */
	public static function delete( array $data ) {
		global $wpdb;
		$deleted = array(
			'postmeta' => 0,
			'termmeta' => 0,
			'options'  => 0,
		);
		foreach ( $data['postmeta'] as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted['postmeta'] += (int) $wpdb->delete( $wpdb->postmeta, array( 'meta_id' => (int) $row['meta_id'] ) );
		}
		foreach ( $data['termmeta'] as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$deleted['termmeta'] += (int) $wpdb->delete( $wpdb->termmeta, array( 'meta_id' => (int) $row['meta_id'] ) );
		}
		foreach ( array_keys( $data['options'] ) as $name ) {
			if ( delete_option( $name ) ) {
				++$deleted['options'];
			}
		}
		wp_cache_flush();
		return $deleted;
	}

	/**
	 * Restore a backup file.
	 *
	 * @param string $file Backup path.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function restore( $file ) {
		if ( ! is_readable( $file ) ) {
			return new WP_Error( 'wd_seo_restore_missing', 'Backup file not found: ' . $file );
		}
		$backup = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_array( $backup ) || empty( $backup['data'] ) || ! isset( $backup['checksum'] ) ) {
			return new WP_Error( 'wd_seo_restore_invalid', 'Not a WD SEO Yoast backup: ' . $file );
		}
		$data = $backup['data'];
		foreach ( $data['options'] as $name => $value ) {
			if ( null === $value ) {
				$data['options'][ $name ] = '';
			}
		}
		$stored_ok = self::checksum( $backup['data'] ) === $backup['checksum'] || self::checksum( $backup['data'], true ) === $backup['checksum'];
		if ( ! $stored_ok ) {
			return new WP_Error( 'wd_seo_restore_checksum', 'Backup checksum does not match its contents: ' . $file );
		}

		global $wpdb;
		$restored = array(
			'postmeta' => 0,
			'termmeta' => 0,
			'options'  => 0,
		);
		foreach ( $data['postmeta'] as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s AND meta_value = %s LIMIT 1", $row['post_id'], $row['meta_key'], $row['meta_value'] ) );
			if ( ! $exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				$wpdb->insert(
					$wpdb->postmeta,
					array(
						'post_id'    => (int) $row['post_id'],
						'meta_key'   => $row['meta_key'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						'meta_value' => $row['meta_value'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					)
				);
			}
			++$restored['postmeta'];
		}
		foreach ( $data['termmeta'] as $row ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->termmeta} WHERE term_id = %d AND meta_key = %s AND meta_value = %s LIMIT 1", $row['term_id'], $row['meta_key'], $row['meta_value'] ) );
			if ( ! $exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				$wpdb->insert(
					$wpdb->termmeta,
					array(
						'term_id'    => (int) $row['term_id'],
						'meta_key'   => $row['meta_key'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
						'meta_value' => $row['meta_value'], // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					)
				);
			}
			++$restored['termmeta'];
		}
		foreach ( $data['options'] as $name => $value ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$exists = $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( null === $exists ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				if ( null === $value ) {
					$value = '';
				}
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
					$wpdb->insert(
						$wpdb->options,
						array(
							'option_name'  => $name,
							'option_value' => $value,
							'autoload'     => 'no',
						)
					);
			}
			++$restored['options'];
		}
		wp_cache_flush();

		$now = self::collect();
		return array(
			'restored'       => $restored,
			'expected'       => self::counts( $data ),
			'current'        => self::counts( $now ),
			'checksum_match' => self::checksum( $now ) === self::checksum( $data ),
		);
	}
}
