<?php
/**
 * Clean up WD SEO custom table and options on uninstall.
 *
 * @package WD_SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$table = $wpdb->prefix . 'wd_seo_index';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$table}" );

$options = array(
	'wd_seo_options',
	'wd_seo_version',
	'wd_seo_db_version',
	'wd_seo_index_state',
	'wd_seo_pagespeed_results',
	'wd_seo_pagespeed_key',
	'wd_seo_pagespeed_pending',
);
foreach ( $options as $opt ) {
	delete_option( $opt );
}

delete_transient( 'wd_seo_llms_txt' );
delete_transient( 'wd_seo_llms_full_txt' );
