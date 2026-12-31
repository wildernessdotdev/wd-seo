<?php
/**
 * Clean up WD SEO custom table, options, transients, and post/term meta on uninstall.
 *
 * @package WD_SEO
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

// Drop the custom SEO audit index table.
$wd_seo_table = $wpdb->prefix . 'wd_seo_index';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wd_seo_table ) );

// Remove all WD SEO plugin options.
$wd_seo_options = array(
	'wd_seo_options',
	'wd_seo_version',
	'wd_seo_db_version',
	'wd_seo_index_state',
	'wd_seo_pagespeed_results',
	'wd_seo_pagespeed_key',
	'wd_seo_pagespeed_pending',
);
foreach ( $wd_seo_options as $wd_seo_opt ) {
	delete_option( $wd_seo_opt );
}

// Remove cached llms.txt transients.
delete_transient( 'wd_seo_llms_txt' );
delete_transient( 'wd_seo_llms_full_txt' );

// Remove all WD SEO post meta and term meta entries.
$wd_seo_meta_like = $wpdb->esc_like( '_wd_seo_' ) . '%';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wd_seo_meta_like ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wd_seo_meta_like ) );
