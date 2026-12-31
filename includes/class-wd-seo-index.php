<?php
/**
 * Stored SEO audit index table, batch indexer, and incremental sync.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic table name and IN (...) placeholder lists are safely constructed and passed to $wpdb->prepare().

/**
 * Maintains {prefix}wd_seo_index for instant audit summaries and O(log N) duplicate detection.
 */
class WD_SEO_Index {

	const DB_VERSION    = '1';
	const DB_VER_OPTION = 'wd_seo_db_version';
	const STATE_OPTION  = 'wd_seo_index_state';
	const BATCH_HOOK    = 'wd_seo_index_batch';
	const DEFAULT_BATCH = 150;
	const CRON_SPACING  = 5;

	/**
	 * Register table setup, incremental sync hooks, cron batch worker, and REST routes.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 5 );
		add_action( self::BATCH_HOOK, array( __CLASS__, 'cron_run_batch' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );

		// Incremental post updates.
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition_post_status' ), 20, 3 );
		add_action( 'deleted_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'trashed_post', array( __CLASS__, 'on_delete_post' ) );

		// Incremental term updates.
		add_action( 'created_term', array( __CLASS__, 'on_save_term' ), 20, 3 );
		add_action( 'edited_term', array( __CLASS__, 'on_save_term' ), 20, 3 );
		add_action( 'delete_term', array( __CLASS__, 'on_delete_term' ), 20, 3 );

		// Mark stale when global title templates or separator change.
		add_action( 'update_option_' . WD_SEO_OPTION_KEY, array( __CLASS__, 'on_options_updated' ), 10, 2 );
	}

	/**
	 * Full prefixed table name.
	 *
	 * @return string
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'wd_seo_index';
	}

	/**
	 * Create or update the index table when DB_VERSION changes.
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION === (string) get_option( self::DB_VER_OPTION, '' ) ) {
			return;
		}
		self::install();
	}

	/**
	 * Create the {prefix}wd_seo_index table using dbDelta.
	 */
	public static function install() {
		global $wpdb;

		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			object_type varchar(16) NOT NULL DEFAULT 'post',
			object_id bigint(20) unsigned NOT NULL,
			subtype varchar(64) NOT NULL DEFAULT '',
			slug varchar(200) NOT NULL DEFAULT '',
			title text NOT NULL,
			title_hash char(32) NOT NULL DEFAULT '',
			description text NOT NULL,
			desc_hash char(32) NOT NULL DEFAULT '',
			explicit_desc tinyint(1) NOT NULL DEFAULT 0,
			missing_title tinyint(1) NOT NULL DEFAULT 0,
			missing_desc tinyint(1) NOT NULL DEFAULT 0,
			noindex tinyint(1) NOT NULL DEFAULT 0,
			sitemap_exclude tinyint(1) NOT NULL DEFAULT 0,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY object_lookup (object_type, object_id),
			KEY type_subtype (object_type, subtype),
			KEY title_hash_idx (object_type, title_hash),
			KEY desc_hash_idx (object_type, desc_hash),
			KEY flags_idx (object_type, missing_title, missing_desc, noindex, sitemap_exclude)
		) {$charset_collate};";

		dbDelta( $sql );
		update_option( self::DB_VER_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Unschedule any running batch cron events.
	 */
	public static function clear_events() {
		wp_unschedule_hook( self::BATCH_HOOK );
	}

	/**
	 * Public post types included in the audit index.
	 *
	 * @return string[]
	 */
	public static function indexed_post_types() {
		return array_keys( WD_SEO_Options::get_public_post_types( false ) );
	}

	/**
	 * Public taxonomies included in the audit index.
	 *
	 * @return string[]
	 */
	public static function indexed_taxonomies() {
		return array_keys( WD_SEO_Options::get_public_taxonomies() );
	}

	/**
	 * Read the current indexing state (non-autoloaded).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_state() {
		$defaults = array(
			'status'       => 'idle',
			'phase'        => 'done',
			'total'        => 0,
			'total_posts'  => 0,
			'total_terms'  => 0,
			'indexed'      => 0,
			'last_post_id' => 0,
			'last_term_id' => 0,
			'started_at'   => 0,
			'completed_at' => 0,
			'stale'        => false,
			'batch_size'   => self::DEFAULT_BATCH,
		);
		$saved    = get_option( self::STATE_OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( $defaults, $saved );
	}

	/**
	 * Persist indexing state with autoload off.
	 *
	 * @param array<string, mixed> $state State array.
	 */
	public static function save_state( array $state ) {
		if ( false === get_option( self::STATE_OPTION, false ) ) {
			add_option( self::STATE_OPTION, $state, '', false );
		} else {
			update_option( self::STATE_OPTION, $state, false );
		}
	}

	/**
	 * Count published posts and public terms that belong in the index.
	 *
	 * @return array{posts:int,terms:int,total:int}
	 */
	public static function count_indexable() {
		global $wpdb;

		$post_types = self::indexed_post_types();
		$posts      = 0;
		if ( ! empty( $post_types ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$posts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders})", $post_types ) );
		}

		$taxonomies = self::indexed_taxonomies();
		$terms      = 0;
		if ( ! empty( $taxonomies ) ) {
			$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$terms = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ({$placeholders})", $taxonomies ) );
		}

		return array(
			'posts' => $posts,
			'terms' => $terms,
			'total' => $posts + $terms,
		);
	}

	/**
	 * Begin a full index rebuild: truncate the table, initialize state, and schedule cron.
	 *
	 * @param int  $batch_size    Items per batch.
	 * @param bool $schedule_cron Whether to schedule the background WP-Cron tick.
	 * @return array<string, mixed> Initial state.
	 */
	public static function start_rebuild( $batch_size = self::DEFAULT_BATCH, $schedule_cron = true ) {
		global $wpdb;

		self::maybe_install();
		self::clear_events();

		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "TRUNCATE TABLE {$table}" );

		$counts     = self::count_indexable();
		$batch_size = max( 25, min( 500, (int) $batch_size ) );

		$state = array(
			'status'       => $counts['total'] > 0 ? 'running' : 'complete',
			'phase'        => $counts['posts'] > 0 ? 'posts' : ( $counts['terms'] > 0 ? 'terms' : 'done' ),
			'total'        => $counts['total'],
			'total_posts'  => $counts['posts'],
			'total_terms'  => $counts['terms'],
			'indexed'      => 0,
			'last_post_id' => 0,
			'last_term_id' => 0,
			'started_at'   => time(),
			'completed_at' => $counts['total'] > 0 ? 0 : time(),
			'stale'        => false,
			'batch_size'   => $batch_size,
		);

		self::save_state( $state );

		if ( $schedule_cron && 'running' === $state['status'] ) {
			wp_schedule_single_event( time() + self::CRON_SPACING, self::BATCH_HOOK );
		}

		return $state;
	}

	/**
	 * Process one batch of posts or terms using keyset pagination.
	 *
	 * @param int|null $batch_size Optional override for batch size.
	 * @return array<string, mixed> Updated state.
	 */
	public static function process_batch( $batch_size = null ) {
		global $wpdb;

		self::maybe_install();
		$state = self::get_state();
		if ( 'running' !== $state['status'] ) {
			return $state;
		}

		$limit = null !== $batch_size ? max( 25, min( 500, (int) $batch_size ) ) : (int) $state['batch_size'];
		if ( $limit < 25 ) {
			$limit = self::DEFAULT_BATCH;
		}

		$did_work = false;

		if ( 'posts' === $state['phase'] ) {
			$post_types = self::indexed_post_types();
			if ( empty( $post_types ) ) {
				$state['phase'] = 'terms';
			} else {
				$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
				$params       = array_merge( array( (int) $state['last_post_id'] ), $post_types, array( $limit ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->posts} WHERE ID > %d AND post_status = 'publish' AND post_type IN ({$placeholders}) ORDER BY ID ASC LIMIT %d",
						$params
					)
				);

				if ( empty( $rows ) ) {
					$state['phase'] = 'terms';
				} else {
					$ids   = array();
					$posts = array();
					foreach ( $rows as $row ) {
						$post    = new WP_Post( $row );
						$ids[]   = (int) $post->ID;
						$posts[] = $post;
						wp_cache_set( (int) $post->ID, $post, 'posts' );
					}
					update_meta_cache( 'post', $ids );

					$batch_rows = array();
					foreach ( $posts as $post ) {
						$batch_rows[]          = self::build_post_row( $post );
						$state['last_post_id'] = (int) $post->ID;
					}
					self::bulk_upsert( $batch_rows );
					foreach ( $ids as $pid ) {
						wp_cache_delete( $pid, 'posts' );
						wp_cache_delete( $pid, 'post_meta' );
					}
					$state['indexed'] += count( $batch_rows );
					$did_work          = true;

					if ( count( $rows ) < $limit ) {
						$state['phase'] = 'terms';
					}
				}
			}
		}

		if ( ! $did_work && 'terms' === $state['phase'] ) {
			$taxonomies = self::indexed_taxonomies();
			if ( empty( $taxonomies ) ) {
				$state['phase'] = 'done';
			} else {
				$placeholders = implode( ',', array_fill( 0, count( $taxonomies ), '%s' ) );
				$params       = array_merge( array( (int) $state['last_term_id'] ), $taxonomies, array( $limit ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$term_rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT t.term_id, t.name, t.slug, tt.taxonomy, tt.description FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON t.term_id = tt.term_id WHERE t.term_id > %d AND tt.taxonomy IN ({$placeholders}) ORDER BY t.term_id ASC LIMIT %d",
						$params
					)
				);

				if ( empty( $term_rows ) ) {
					$state['phase'] = 'done';
				} else {
					$tids = array_map(
						static function ( $r ) {
							return (int) $r->term_id;
						},
						$term_rows
					);
					update_meta_cache( 'term', $tids );

					$batch_rows = array();
					foreach ( $term_rows as $tr ) {
						$term                  = new WP_Term( $tr );
						$batch_rows[]          = self::build_term_row( $term );
						$state['last_term_id'] = (int) $tr->term_id;
					}
					self::bulk_upsert( $batch_rows );
					$state['indexed'] += count( $batch_rows );

					if ( count( $term_rows ) < $limit ) {
						$state['phase'] = 'done';
					}
				}
			}
		}

		if ( 'done' === $state['phase'] ) {
			$state['status']       = 'complete';
			$state['completed_at'] = time();
			$state['stale']        = false;
			if ( $state['indexed'] > $state['total'] ) {
				$state['total'] = $state['indexed'];
			}
			self::clear_events();
		}

		self::save_state( $state );
		return $state;
	}

	/**
	 * WP-Cron worker: run one batch and schedule the next if still running.
	 */
	public static function cron_run_batch() {
		$state = self::process_batch();
		if ( 'running' === $state['status'] && ! wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_single_event( time() + self::CRON_SPACING, self::BATCH_HOOK );
		}
	}

	/**
	 * Build a single index row for a post.
	 *
	 * @param WP_Post $post Post object.
	 * @return array<string, mixed>
	 */
	public static function build_post_row( WP_Post $post ) {
		$resolved_title = trim( WD_SEO_Meta::resolve_post_title( $post ) );
		$explicit_desc  = trim( (string) get_post_meta( $post->ID, '_wd_seo_description', true ) );
		$resolved_desc  = trim( WD_SEO_Meta::resolve_post_description( $post ) );
		$noindex        = (bool) get_post_meta( $post->ID, '_wd_seo_noindex', true );
		$sitemap_ex     = (bool) get_post_meta( $post->ID, '_wd_seo_sitemap_exclude', true );

		return array(
			'object_type'     => 'post',
			'object_id'       => (int) $post->ID,
			'subtype'         => (string) $post->post_type,
			'slug'            => (string) $post->post_name,
			'title'           => $resolved_title,
			'title_hash'      => '' !== $resolved_title ? md5( mb_strtolower( $resolved_title ) ) : '',
			'description'     => $resolved_desc,
			'desc_hash'       => '' !== $resolved_desc ? md5( mb_strtolower( $resolved_desc ) ) : '',
			'explicit_desc'   => '' !== $explicit_desc ? 1 : 0,
			'missing_title'   => '' === $resolved_title ? 1 : 0,
			'missing_desc'    => '' === $resolved_desc ? 1 : 0,
			'noindex'         => $noindex ? 1 : 0,
			'sitemap_exclude' => $sitemap_ex ? 1 : 0,
			'updated_at'      => current_time( 'mysql', true ),
		);
	}

	/**
	 * Build a single index row for a taxonomy term.
	 *
	 * @param WP_Term $term Term object.
	 * @return array<string, mixed>
	 */
	public static function build_term_row( WP_Term $term ) {
		$resolved_title = trim( WD_SEO_Meta::resolve_term_title( $term ) );
		$explicit_desc  = trim( (string) get_term_meta( $term->term_id, '_wd_seo_description', true ) );
		$resolved_desc  = trim( WD_SEO_Meta::resolve_term_description( $term ) );
		$noindex        = (bool) get_term_meta( $term->term_id, '_wd_seo_noindex', true );
		$sitemap_ex     = (bool) get_term_meta( $term->term_id, '_wd_seo_sitemap_exclude', true );

		return array(
			'object_type'     => 'term',
			'object_id'       => (int) $term->term_id,
			'subtype'         => (string) $term->taxonomy,
			'slug'            => (string) $term->slug,
			'title'           => $resolved_title,
			'title_hash'      => '' !== $resolved_title ? md5( mb_strtolower( $resolved_title ) ) : '',
			'description'     => $resolved_desc,
			'desc_hash'       => '' !== $resolved_desc ? md5( mb_strtolower( $resolved_desc ) ) : '',
			'explicit_desc'   => '' !== $explicit_desc ? 1 : 0,
			'missing_title'   => '' === $resolved_title ? 1 : 0,
			'missing_desc'    => '' === $resolved_desc ? 1 : 0,
			'noindex'         => $noindex ? 1 : 0,
			'sitemap_exclude' => $sitemap_ex ? 1 : 0,
			'updated_at'      => current_time( 'mysql', true ),
		);
	}

	/**
	 * Bulk insert or update index rows in a single SQL query.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows to upsert.
	 */
	public static function bulk_upsert( array $rows ) {
		global $wpdb;

		if ( empty( $rows ) ) {
			return;
		}

		$table  = self::table_name();
		$values = array();
		$params = array();

		foreach ( $rows as $r ) {
			$values[] = '(%s,%d,%s,%s,%s,%s,%s,%s,%d,%d,%d,%d,%d,%s)';
			$params[] = $r['object_type'];
			$params[] = $r['object_id'];
			$params[] = $r['subtype'];
			$params[] = $r['slug'];
			$params[] = $r['title'];
			$params[] = $r['title_hash'];
			$params[] = $r['description'];
			$params[] = $r['desc_hash'];
			$params[] = $r['explicit_desc'];
			$params[] = $r['missing_title'];
			$params[] = $r['missing_desc'];
			$params[] = $r['noindex'];
			$params[] = $r['sitemap_exclude'];
			$params[] = $r['updated_at'];
		}

		$sql = "INSERT INTO {$table}
			(object_type, object_id, subtype, slug, title, title_hash, description, desc_hash, explicit_desc, missing_title, missing_desc, noindex, sitemap_exclude, updated_at)
			VALUES " . implode( ',', $values ) . '
			ON DUPLICATE KEY UPDATE
				subtype = VALUES(subtype),
				slug = VALUES(slug),
				title = VALUES(title),
				title_hash = VALUES(title_hash),
				description = VALUES(description),
				desc_hash = VALUES(desc_hash),
				explicit_desc = VALUES(explicit_desc),
				missing_title = VALUES(missing_title),
				missing_desc = VALUES(missing_desc),
				noindex = VALUES(noindex),
				sitemap_exclude = VALUES(sitemap_exclude),
				updated_at = VALUES(updated_at)';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$wpdb->query( $wpdb->prepare( $sql, $params ) );
	}

	/**
	 * Delete a single object from the index.
	 *
	 * @param string $object_type 'post' or 'term'.
	 * @param int    $object_id   Object ID.
	 */
	public static function delete_object( $object_type, $object_id ) {
		global $wpdb;
		self::maybe_install();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete(
			self::table_name(),
			array(
				'object_type' => $object_type,
				'object_id'   => (int) $object_id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Incremental update on save_post.
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, self::indexed_post_types(), true ) ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			self::delete_object( 'post', $post_id );
			return;
		}
		self::maybe_install();
		self::bulk_upsert( array( self::build_post_row( $post ) ) );
	}

	/**
	 * Incremental update when post status changes.
	 *
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post object.
	 */
	public static function on_transition_post_status( $new_status, $old_status, $post ) {
		if ( $new_status === $old_status || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( ! in_array( $post->post_type, self::indexed_post_types(), true ) ) {
			return;
		}
		if ( 'publish' === $new_status ) {
			self::maybe_install();
			self::bulk_upsert( array( self::build_post_row( $post ) ) );
		} elseif ( 'publish' === $old_status ) {
			self::delete_object( 'post', $post->ID );
		}
	}

	/**
	 * Incremental delete on deleted_post / trashed_post.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function on_delete_post( $post_id ) {
		self::delete_object( 'post', (int) $post_id );
	}

	/**
	 * Incremental update on created_term / edited_term.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy slug.
	 */
	public static function on_save_term( $term_id, $tt_id, $taxonomy ) {
		if ( ! in_array( $taxonomy, self::indexed_taxonomies(), true ) ) {
			return;
		}
		$term = get_term( (int) $term_id, $taxonomy );
		if ( $term instanceof WP_Term ) {
			self::maybe_install();
			self::bulk_upsert( array( self::build_term_row( $term ) ) );
		}
	}

	/**
	 * Incremental delete on delete_term.
	 *
	 * @param int    $term_id  Term ID.
	 * @param int    $tt_id    Term taxonomy ID.
	 * @param string $taxonomy Taxonomy slug.
	 */
	public static function on_delete_term( $term_id, $tt_id, $taxonomy ) {
		unset( $tt_id, $taxonomy );
		self::delete_object( 'term', (int) $term_id );
	}

	/**
	 * Mark the index stale if global title templates or separator changed.
	 *
	 * @param mixed $old_value Previous options.
	 * @param mixed $new_value New options.
	 */
	public static function on_options_updated( $old_value, $new_value ) {
		if ( ! is_array( $old_value ) || ! is_array( $new_value ) ) {
			return;
		}
		$watch = array( 'title_separator', 'home_title', 'home_description', 'post_type_templates', 'taxonomy_templates' );
		foreach ( $watch as $key ) {
			$a = isset( $old_value[ $key ] ) ? $old_value[ $key ] : null;
			$b = isset( $new_value[ $key ] ) ? $new_value[ $key ] : null;
			if ( $a !== $b ) {
				$state = self::get_state();
				if ( 'complete' === $state['status'] ) {
					$state['stale'] = true;
					self::save_state( $state );
				}
				break;
			}
		}
	}

	/**
	 * Query the stored audit report directly from {prefix}wd_seo_index.
	 *
	 * @param string[] $post_types Optional post type filter.
	 * @param int      $limit      Max detail rows per section.
	 * @return array<string, mixed>
	 */
	public static function query_audit( array $post_types = array(), $limit = 50 ) {
		global $wpdb;

		self::maybe_install();

		if ( empty( $post_types ) ) {
			$post_types = self::indexed_post_types();
		} else {
			$post_types = array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) );
		}

		$table = self::table_name();
		$limit = max( 1, min( 500, (int) $limit ) );
		$state = self::get_state();

		if ( empty( $post_types ) ) {
			return self::empty_audit( $post_types, $state );
		}

		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$where        = "object_type = 'post' AND subtype IN ({$placeholders})";

		// 1. Summary counts in one fast aggregate query.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$agg = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					COUNT(*) AS total_posts,
					COALESCE(SUM(missing_title), 0) AS missing_titles,
					COALESCE(SUM(missing_desc), 0) AS missing_descriptions,
					COALESCE(SUM(noindex), 0) AS noindex_posts
				FROM {$table}
				WHERE {$where}",
				$post_types
			),
			ARRAY_A
		);

		// 2. Duplicate title group count + top duplicate groups via indexed title_hash.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dup_title_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM (
					SELECT title_hash FROM {$table}
					WHERE {$where} AND title_hash <> ''
					GROUP BY title_hash HAVING COUNT(*) > 1
				) dt",
				$post_types
			)
		);

		$dup_title_groups = array();
		if ( $dup_title_count > 0 ) {
			$params = array_merge( $post_types, array( $limit ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$hashes = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT title_hash, MIN(title) AS sample_title, COUNT(*) AS cnt
					FROM {$table}
					WHERE {$where} AND title_hash <> ''
					GROUP BY title_hash HAVING COUNT(*) > 1
					ORDER BY cnt DESC
					LIMIT %d",
					$params
				),
				ARRAY_A
			);
			if ( ! empty( $hashes ) ) {
				$hash_list = wp_list_pluck( $hashes, 'title_hash' );
				$h_ph      = implode( ',', array_fill( 0, count( $hash_list ), '%s' ) );
				$p_all     = array_merge( $post_types, $hash_list );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$members = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT object_id, subtype, slug, title, title_hash
						FROM {$table}
						WHERE {$where} AND title_hash IN ({$h_ph})
						ORDER BY object_id ASC",
						$p_all
					),
					ARRAY_A
				);
				$m_ids   = array_map( 'intval', wp_list_pluck( $members, 'object_id' ) );
				if ( ! empty( $m_ids ) ) {
					_prime_post_caches( $m_ids, false, false );
				}
				$by_hash = array();
				foreach ( $members as $m ) {
					$by_hash[ $m['title_hash'] ][] = array(
						'id'        => (int) $m['object_id'],
						'post_type' => $m['subtype'],
						'slug'      => $m['slug'],
						'url'       => get_permalink( (int) $m['object_id'] ),
						'title'     => $m['title'],
					);
				}
				foreach ( $hashes as $h ) {
					$dup_title_groups[] = array(
						'title' => $h['sample_title'],
						'count' => (int) $h['cnt'],
						'posts' => isset( $by_hash[ $h['title_hash'] ] ) ? array_slice( $by_hash[ $h['title_hash'] ], 0, 20 ) : array(),
					);
				}
			}
		}

		// 3. Duplicate description group count + top duplicate groups via indexed desc_hash.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$dup_desc_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM (
					SELECT desc_hash FROM {$table}
					WHERE {$where} AND desc_hash <> ''
					GROUP BY desc_hash HAVING COUNT(*) > 1
				) dd",
				$post_types
			)
		);

		$dup_desc_groups = array();
		if ( $dup_desc_count > 0 ) {
			$params = array_merge( $post_types, array( $limit ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$hashes = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT desc_hash, MIN(description) AS sample_desc, COUNT(*) AS cnt
					FROM {$table}
					WHERE {$where} AND desc_hash <> ''
					GROUP BY desc_hash HAVING COUNT(*) > 1
					ORDER BY cnt DESC
					LIMIT %d",
					$params
				),
				ARRAY_A
			);
			if ( ! empty( $hashes ) ) {
				$hash_list = wp_list_pluck( $hashes, 'desc_hash' );
				$h_ph      = implode( ',', array_fill( 0, count( $hash_list ), '%s' ) );
				$p_all     = array_merge( $post_types, $hash_list );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$members = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT object_id, subtype, slug, description, desc_hash
						FROM {$table}
						WHERE {$where} AND desc_hash IN ({$h_ph})
						ORDER BY object_id ASC",
						$p_all
					),
					ARRAY_A
				);
				$m_ids   = array_map( 'intval', wp_list_pluck( $members, 'object_id' ) );
				if ( ! empty( $m_ids ) ) {
					_prime_post_caches( $m_ids, false, false );
				}
				$by_hash = array();
				foreach ( $members as $m ) {
					$by_hash[ $m['desc_hash'] ][] = array(
						'id'          => (int) $m['object_id'],
						'post_type'   => $m['subtype'],
						'slug'        => $m['slug'],
						'url'         => get_permalink( (int) $m['object_id'] ),
						'description' => $m['description'],
					);
				}
				foreach ( $hashes as $h ) {
					$dup_desc_groups[] = array(
						'description' => $h['sample_desc'],
						'count'       => (int) $h['cnt'],
						'posts'       => isset( $by_hash[ $h['desc_hash'] ] ) ? array_slice( $by_hash[ $h['desc_hash'] ], 0, 20 ) : array(),
					);
				}
			}
		}

		// 4. Capped detail lists for missing titles, missing descriptions, and noindex posts.
		$missing_titles       = self::fetch_flagged_posts( $post_types, 'missing_title = 1', $limit );
		$missing_descriptions = self::fetch_flagged_posts( $post_types, 'missing_desc = 1', $limit, true );
		$noindex_posts        = self::fetch_flagged_posts( $post_types, 'noindex = 1', $limit );

		// Term index count for reference.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total_terms = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE object_type = 'term'" );

		return array(
			'indexed'                => (int) $agg['total_posts'] > 0 || 'complete' === $state['status'],
			'index_state'            => $state,
			'audited_post_types'     => $post_types,
			'total_posts'            => (int) $agg['total_posts'],
			'total_terms'            => $total_terms,
			'detail_limit'           => $limit,
			'summary'                => array(
				'missing_titles'         => (int) $agg['missing_titles'],
				'missing_descriptions'   => (int) $agg['missing_descriptions'],
				'duplicate_titles'       => $dup_title_count,
				'duplicate_descriptions' => $dup_desc_count,
				'noindex_posts'          => (int) $agg['noindex_posts'],
			),
			'missing_titles'         => $missing_titles,
			'missing_descriptions'   => $missing_descriptions,
			'duplicate_titles'       => $dup_title_groups,
			'duplicate_descriptions' => $dup_desc_groups,
			'noindex_posts'          => $noindex_posts,
		);
	}

	/**
	 * Fetch capped post rows matching a flag condition.
	 *
	 * @param string[] $post_types       Post types.
	 * @param string   $flag_sql         Trusted SQL flag clause.
	 * @param int      $limit            Max rows.
	 * @param bool     $include_explicit Include explicit_desc flag.
	 * @return array<int, array<string, mixed>>
	 */
	private static function fetch_flagged_posts( array $post_types, $flag_sql, $limit, $include_explicit = false ) {
		global $wpdb;

		$table        = self::table_name();
		$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
		$params       = array_merge( $post_types, array( $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT object_id, subtype, slug, explicit_desc
				FROM {$table}
				WHERE object_type = 'post' AND subtype IN ({$placeholders}) AND {$flag_sql}
				ORDER BY object_id DESC
				LIMIT %d",
				$params
			),
			ARRAY_A
		);

		$out = array();
		foreach ( (array) $rows as $r ) {
			$item = array(
				'id'        => (int) $r['object_id'],
				'post_type' => $r['subtype'],
				'slug'      => $r['slug'],
				'url'       => get_permalink( (int) $r['object_id'] ),
			);
			if ( $include_explicit ) {
				$item['explicit'] = (bool) $r['explicit_desc'];
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * Empty audit structure.
	 *
	 * @param string[]             $post_types Post types.
	 * @param array<string, mixed> $state      Index state.
	 * @return array<string, mixed>
	 */
	private static function empty_audit( array $post_types, array $state ) {
		return array(
			'indexed'                => false,
			'index_state'            => $state,
			'audited_post_types'     => $post_types,
			'total_posts'            => 0,
			'total_terms'            => 0,
			'detail_limit'           => 50,
			'summary'                => array(
				'missing_titles'         => 0,
				'missing_descriptions'   => 0,
				'duplicate_titles'       => 0,
				'duplicate_descriptions' => 0,
				'noindex_posts'          => 0,
			),
			'missing_titles'         => array(),
			'missing_descriptions'   => array(),
			'duplicate_titles'       => array(),
			'duplicate_descriptions' => array(),
			'noindex_posts'          => array(),
		);
	}

	/**
	 * Register REST endpoints for audit index rebuild, batch stepping, and status.
	 */
	public static function register_rest() {
		register_rest_route(
			'wd-seo/v1',
			'/audit/rebuild',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_rebuild' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
		register_rest_route(
			'wd-seo/v1',
			'/audit/batch',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'rest_batch' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
		register_rest_route(
			'wd-seo/v1',
			'/audit/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_status' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
	}

	/**
	 * REST permission callback.
	 *
	 * @return bool
	 */
	public static function rest_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Start a rebuild via REST and return the initial state.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_rebuild() {
		$state = self::start_rebuild( self::DEFAULT_BATCH, true );
		return rest_ensure_response( $state );
	}

	/**
	 * Process one batch via REST (used while the Audit page is open).
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_batch() {
		$state = self::process_batch();
		return rest_ensure_response( $state );
	}

	/**
	 * Read current index state via REST.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_status() {
		return rest_ensure_response( self::get_state() );
	}
}
// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
