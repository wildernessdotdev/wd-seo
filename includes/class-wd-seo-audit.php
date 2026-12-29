<?php
/**
 * SEO audit engine for missing/duplicate titles and descriptions.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Audits published content for missing or duplicate SEO titles and meta descriptions.
 */
class WD_SEO_Audit {

	/**
	 * Run an SEO audit across specified post types.
	 *
	 * @param string[] $post_types Post types to inspect. Defaults to public post types (excluding attachments).
	 * @return array<string, mixed> Structured audit report.
	 */
	public static function run( array $post_types = array() ) {
		if ( empty( $post_types ) ) {
			$post_types = array_keys( WD_SEO_Options::get_public_post_types( false ) );
		} else {
			$post_types = array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) );
		}

		$posts = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$missing_titles       = array();
		$missing_descriptions = array();
		$noindex_items        = array();
		$titles_map           = array();
		$descriptions_map     = array();

		foreach ( $posts as $post ) {
			$item = array(
				'id'        => $post->ID,
				'post_type' => $post->post_type,
				'slug'      => $post->post_name,
				'url'       => (string) get_permalink( $post ),
			);

			$resolved_title = WD_SEO_Meta::resolve_post_title( $post );
			$resolved_desc  = WD_SEO_Meta::resolve_post_description( $post, true );
			$explicit_desc  = trim( (string) get_post_meta( $post->ID, '_wd_seo_description', true ) );
			$noindex        = (bool) get_post_meta( $post->ID, '_wd_seo_noindex', true );

			if ( $noindex ) {
				$noindex_items[] = $item;
			}

			if ( '' === trim( $resolved_title ) ) {
				$missing_titles[] = $item;
			} else {
				$key                  = mb_strtolower( trim( $resolved_title ) );
				$titles_map[ $key ][] = array_merge( $item, array( 'title' => $resolved_title ) );
			}

			if ( '' === trim( $resolved_desc ) ) {
				$missing_descriptions[] = array_merge( $item, array( 'explicit' => '' !== $explicit_desc ) );
			} else {
				$key                        = mb_strtolower( trim( $resolved_desc ) );
				$descriptions_map[ $key ][] = array_merge( $item, array( 'description' => $resolved_desc ) );
			}
		}

		$duplicate_titles = array();
		foreach ( $titles_map as $group ) {
			if ( count( $group ) > 1 ) {
				$duplicate_titles[] = array(
					'title' => $group[0]['title'],
					'count' => count( $group ),
					'posts' => $group,
				);
			}
		}

		$duplicate_descriptions = array();
		foreach ( $descriptions_map as $group ) {
			if ( count( $group ) > 1 ) {
				$duplicate_descriptions[] = array(
					'description' => $group[0]['description'],
					'count'       => count( $group ),
					'posts'       => $group,
				);
			}
		}

		return array(
			'audited_post_types'     => $post_types,
			'total_posts'            => count( $posts ),
			'summary'                => array(
				'missing_titles'         => count( $missing_titles ),
				'missing_descriptions'   => count( $missing_descriptions ),
				'duplicate_titles'       => count( $duplicate_titles ),
				'duplicate_descriptions' => count( $duplicate_descriptions ),
				'noindex_posts'          => count( $noindex_items ),
			),
			'missing_titles'         => $missing_titles,
			'missing_descriptions'   => $missing_descriptions,
			'duplicate_titles'       => $duplicate_titles,
			'duplicate_descriptions' => $duplicate_descriptions,
			'noindex_posts'          => $noindex_items,
		);
	}
}
