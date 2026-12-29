<?php
/**
 * SEO Audit engine backed by the stored {prefix}wd_seo_index table.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads instant audit summaries and duplicate reports from the stored SEO index.
 */
class WD_SEO_Audit {

	/**
	 * Read the SEO audit report from the stored index.
	 *
	 * @param string[] $post_types Optional list of post types to filter by.
	 * @param int      $limit      Max detail rows per section.
	 * @return array<string, mixed>
	 */
	public static function run( array $post_types = array(), $limit = 50 ) {
		return WD_SEO_Index::query_audit( $post_types, $limit );
	}
}
