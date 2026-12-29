<?php
/**
 * Front-end admin bar SEO node.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds a front-end SEO menu to the admin bar.
 */
class WD_SEO_Admin_Bar {

	/**
	 * Whether the node was added on this request.
	 *
	 * @var bool
	 */
	private static $rendered = false;

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'add_nodes' ), 80 );
		add_action( 'wp_footer', array( __CLASS__, 'print_styles' ), 5 );
	}

	/**
	 * Add the SEO node and its submenu on front-end views.
	 *
	 * @param WP_Admin_Bar $wp_admin_bar Admin bar.
	 */
	public static function add_nodes( $wp_admin_bar ) {
		if ( is_admin() || ! is_admin_bar_showing() || ! is_user_logged_in() ) {
			return;
		}

		/**
		 * Filter whether the front-end admin bar SEO node is shown.
		 *
		 * @param bool $enabled Whether to show the node.
		 */
		if ( ! apply_filters( 'wd_seo_admin_bar_enabled', true ) ) {
			return;
		}

		$context = self::context();
		if ( ! $context['show'] ) {
			return;
		}

		$icon  = 'core-admin/chart-bar';
		$title = '<span class="ab-icon dashicons dashicons-chart-bar" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'SEO', 'wd-seo' ) . '</span>';

		$wp_admin_bar->add_node(
			array(
				'id'    => 'wd-seo',
				'icon'  => $icon,
				'title' => $title,
				'href'  => $context['settings'] ? admin_url( 'options-general.php?page=wd-seo' ) : $context['report'],
				'meta'  => array(
					'class' => 'wd-seo-admin-bar',
				),
			)
		);

		$wp_admin_bar->add_node(
			array(
				'id'     => 'wd-seo-pagespeed',
				'parent' => 'wd-seo',
				'title'  => __( 'Check PageSpeed', 'wd-seo' ),
				'href'   => $context['report'],
				'meta'   => array(
					'target' => '_blank',
					'rel'    => 'noopener',
				),
			)
		);

		if ( $context['edit'] ) {
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wd-seo-edit',
					'parent' => 'wd-seo',
					'title'  => __( 'Edit SEO', 'wd-seo' ),
					'href'   => $context['edit'],
				)
			);
		}

		if ( $context['settings'] ) {
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wd-seo-settings',
					'parent' => 'wd-seo',
					'title'  => __( 'SEO settings', 'wd-seo' ),
					'href'   => admin_url( 'options-general.php?page=wd-seo' ),
				)
			);
		}

		self::$rendered = true;
	}

	/**
	 * Decide visibility and links for the current front-end view.
	 *
	 * @return array{show: bool, report: string, edit: string, settings: bool}
	 */
	private static function context() {
		$current = self::current_url();
		$report  = 'https://pagespeed.web.dev/analysis?url=' . rawurlencode( $current );
		$edit    = '';
		$show    = false;
		$admin   = current_user_can( 'manage_options' );

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof WP_Post && current_user_can( 'edit_post', $post->ID ) ) {
				$show = true;
				$link = get_edit_post_link( $post->ID, 'raw' );
				if ( $link ) {
					$edit = $link . '#wd-seo-meta-box';
				}
			}
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term && current_user_can( 'edit_term', $term->term_id ) ) {
				$show = true;
				$link = get_edit_term_link( $term->term_id, $term->taxonomy );
				if ( $link ) {
					$edit = $link . '#wd-seo-term';
				}
			}
		} elseif ( $admin ) {
			$show = true;
			if ( is_front_page() && 'page' === get_option( 'show_on_front' ) ) {
				$page_id = (int) get_option( 'page_on_front' );
				if ( $page_id && current_user_can( 'edit_post', $page_id ) ) {
					$link = get_edit_post_link( $page_id, 'raw' );
					if ( $link ) {
						$edit = $link . '#wd-seo-meta-box';
					}
				}
			}
		}

		return array(
			'show'     => $show,
			'report'   => $report,
			'edit'     => $edit,
			'settings' => $admin,
		);
	}

	/**
	 * Current front-end URL.
	 *
	 * @return string
	 */
	private static function current_url() {
		if ( is_singular() ) {
			$link = get_permalink( get_queried_object_id() );
			if ( $link ) {
				return $link;
			}
		}
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object();
			if ( $term instanceof WP_Term ) {
				$link = get_term_link( $term );
				if ( ! is_wp_error( $link ) ) {
					return $link;
				}
			}
		}
		if ( is_front_page() || is_home() ) {
			return home_url( '/' );
		}

		global $wp;
		$path = isset( $wp->request ) ? (string) $wp->request : '';
		return home_url( '/' . ltrim( $path, '/' ) );
	}

	/**
	 * Minimal CSS, only when the node rendered.
	 */
	public static function print_styles() {
		if ( ! self::$rendered ) {
			return;
		}
		echo '<style id="wd-seo-admin-bar-css">#wpadminbar #wp-admin-bar-wd-seo > .ab-item .ab-icon{display:inline-block;width:20px;height:20px;margin-right:5px;vertical-align:middle}#wpadminbar #wp-admin-bar-wd-seo > .ab-item .ab-label{vertical-align:middle}#wpadminbar #wp-admin-bar-wd-seo > .ab-item:has(.svg-icon) .dashicons{display:none}</style>';
	}
}
