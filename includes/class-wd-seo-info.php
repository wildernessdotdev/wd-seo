<?php
/**
 * Machine-readable description of WD SEO commands, settings, and template variables.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the data returned by wp wd-seo info and GET wd-seo/v1/info.
 */
class WD_SEO_Info {

	const SCHEMA_VERSION = 1;

	/**
	 * Register the REST route.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
	}

	/**
	 * Register GET wd-seo/v1/info.
	 */
	public static function register_rest() {
		register_rest_route(
			'wd-seo/v1',
			'/info',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'rest_info' ),
				'permission_callback' => array( __CLASS__, 'rest_permission' ),
			)
		);
	}

	/**
	 * Administrators only.
	 *
	 * @return bool
	 */
	public static function rest_permission() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * REST callback.
	 *
	 * @return WP_REST_Response
	 */
	public static function rest_info() {
		return rest_ensure_response( self::get() );
	}

	/**
	 * Full description.
	 *
	 * @return array<string, mixed>
	 */
	public static function get() {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'plugin'         => 'wd-seo',
			'version'        => WD_SEO_VERSION,
			'commands'       => self::commands(),
			'settings'       => self::settings(),
			'secrets'        => array(
				array(
					'option' => WD_SEO_PageSpeed::KEY_OPTION,
					'note'   => 'PageSpeed Insights API key. Never exported or imported by wp wd-seo settings.',
				),
			),
			'variables'      => self::variables(),
		);
	}

	/**
	 * Every wd-seo command, read from the WP-CLI command tree when available,
	 * otherwise from the CLI class docblocks.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function commands() {
		$out = array();
		return self::commands_from_source();
	}

	/**
	 * Recursively collect subcommands.
	 *
	 * @param object                           $cmd  Command node.
	 * @param string                           $name Full command name.
	 * @param array<int, array<string, mixed>> $out  Collected commands.
	 */
	private static function walk( $cmd, $name, array &$out ) {
		$subs = method_exists( $cmd, 'get_subcommands' ) ? $cmd->get_subcommands() : array();
		if ( $subs ) {
			foreach ( $subs as $sub_name => $sub ) {
				self::walk( $sub, $name . ' ' . $sub_name, $out );
			}
			return;
		}
		$args = array();
		if ( method_exists( $cmd, 'get_synopsis' ) ) {
			foreach ( (array) $cmd->get_synopsis() as $syn ) {
				$syn   = (array) $syn;
				$type  = isset( $syn['type'] ) ? $syn['type'] : '';
				$entry = array(
					'name'     => isset( $syn['name'] ) ? $syn['name'] : '',
					'kind'     => 'assoc' === $type ? 'flag' : $type,
					'required' => ! empty( $syn['optional'] ) ? false : true,
				);
				if ( ! empty( $syn['value']['enum'] ) ) {
					$entry['allowed'] = array_values( (array) $syn['value']['enum'] );
				}
				if ( isset( $syn['value']['default'] ) ) {
					$entry['default'] = $syn['value']['default'];
				}
				$args[] = $entry;
			}
		}
		$short = method_exists( $cmd, 'get_shortdesc' ) ? (string) $cmd->get_shortdesc() : '';
		$out[] = array(
			'command'     => 'wp ' . $name,
			'description' => $short,
			'arguments'   => $args,
		);
	}

	/**
	 * Fallback command list parsed from the CLI source docblocks.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function commands_from_source() {
		$out  = array();
		$file = WD_SEO_DIR . 'includes/class-wd-seo-cli.php';
		if ( ! is_readable( $file ) ) {
			return $out;
		}
		$src = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! preg_match_all( '#/\*\*((?:(?!/\*\*).)*?)\*/\s*public function ([a-z_]+)\(#s', $src, $m, PREG_SET_ORDER ) ) {
			return $out;
		}
		foreach ( $m as $block ) {
			$doc  = $block[1];
			$name = str_replace( '_', '-', $block[2] );
			$desc = '';
			if ( preg_match( '/\*\s+([^\n@]+)/', $doc, $d ) ) {
				$desc = trim( $d[1] );
			}
			$args = array();
			if ( preg_match_all( '/^\s*\*\s+(<[^>]+>|\[[^\]]+\]|\[--[^\]]+\])\s*$/m', $doc, $am ) ) {
				foreach ( $am[1] as $token ) {
					$optional = '[' === $token[0];
					$inner    = trim( $token, '[]' );
					$flag     = 0 === strpos( $inner, '--' );
					$parts    = explode( '=', ltrim( $inner, '-' ), 2 );
					$args[]   = array(
						'name'     => $flag ? $parts[0] : trim( $parts[0], '<>' ),
						'kind'     => $flag ? 'flag' : 'positional',
						'required' => ! $optional,
					);
				}
			}
			$subs = array();
			if ( preg_match_all( '/wp wd-seo ' . preg_quote( $name, '/' ) . ' ([a-z-]+)/', $doc, $sm ) ) {
				$subs = array_values( array_unique( $sm[1] ) );
			}
			if ( $subs && in_array( $name, array( 'settings', 'cleanup' ), true ) ) {
				foreach ( $subs as $sub ) {
					$sub_args = $args;
					$sub_desc = $desc;
					if ( 'settings' === $name ) {
						$sub_args = array();
						foreach ( $args as $arg ) {
							if ( 'action' === $arg['name'] && 'positional' === $arg['kind'] ) {
								continue;
							}
							if ( 'export' === $sub ) {
								if ( 'file' === $arg['name'] && 'flag' === $arg['kind'] ) {
									$sub_args[] = $arg;
								}
							} elseif ( 'import' === $sub ) {
								if ( 'file' === $arg['name'] && 'positional' === $arg['kind'] ) {
									$arg['required'] = true;
									$sub_args[]      = $arg;
								} elseif ( 'dry-run' === $arg['name'] && 'flag' === $arg['kind'] ) {
									$sub_args[] = $arg;
								}
							}
						}
						$sub_desc = 'export' === $sub ? 'Export WD SEO settings as JSON.' : 'Import WD SEO settings from a JSON file.';
					}
					$out[] = array(
						'command'     => 'wp wd-seo ' . $name . ' ' . $sub,
						'description' => $sub_desc,
						'arguments'   => $sub_args,
					);
				}
				continue;
			}
			$out[] = array(
				'command'     => 'wp wd-seo ' . $name,
				'description' => $desc,
				'arguments'   => $args,
			);
		}
		return $out;
	}

	/**
	 * Setting schema derived from the option defaults and sanitizer rules.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function settings() {
		$defaults = WD_SEO_Options::defaults();
		$schema   = self::schema();
		$out      = array();
		foreach ( $defaults as $key => $default ) {
			$rule  = isset( $schema[ $key ] ) ? $schema[ $key ] : array( 'type' => gettype( $default ) );
			$entry = array(
				'key'     => $key,
				'type'    => $rule['type'],
				'default' => $default,
			);
			if ( isset( $rule['allowed'] ) ) {
				$entry['allowed'] = $rule['allowed'];
			}
			if ( isset( $rule['items'] ) ) {
				$entry['items'] = $rule['items'];
			}
			if ( isset( $rule['min'] ) ) {
				$entry['min'] = $rule['min'];
				$entry['max'] = $rule['max'];
			}
			$out[] = $entry;
		}
		return $out;
	}

	/**
	 * Type and allowed-value rules for each option, keyed like the defaults.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function schema() {
		$post_types = array_values( array_keys( WD_SEO_Options::get_public_post_types( true ) ) );
		$taxonomies = array_values( array_keys( get_taxonomies( array( 'public' => true ) ) ) );
		$schema     = array(
			'title_separator'            => array(
				'type'    => 'string',
				'allowed' => array_keys( WD_SEO_Options::separators() ),
			),
			'home_title'                 => array( 'type' => 'string' ),
			'home_description'           => array( 'type' => 'string' ),
			'post_type_templates'        => array(
				'type'  => 'object',
				'items' => 'string',
			),
			'taxonomy_templates'         => array(
				'type'  => 'object',
				'items' => 'string',
			),
			'noindex_post_types'         => array(
				'type'  => 'array',
				'items' => $post_types,
			),
			'noindex_taxonomies'         => array(
				'type'  => 'array',
				'items' => $taxonomies,
			),
			'sitemap_exclude_post_types' => array(
				'type'  => 'array',
				'items' => $post_types,
			),
			'sitemap_exclude_taxonomies' => array(
				'type'  => 'array',
				'items' => $taxonomies,
			),
			'sitemap_exclude_posts'      => array(
				'type'  => 'array',
				'items' => 'integer',
			),
			'sitemap_exclude_terms'      => array(
				'type'  => 'array',
				'items' => 'integer',
			),
			'markdown_post_types'        => array(
				'type'  => 'array',
				'items' => $post_types,
			),
			'llms_post_types'            => array(
				'type'  => 'array',
				'items' => array_values( array_keys( WD_SEO_Options::get_public_post_types( false ) ) ),
			),
			'twitter_card'               => array(
				'type'    => 'string',
				'allowed' => array( 'summary', 'summary_large_image' ),
			),
			'twitter_site'               => array( 'type' => 'string' ),
			'default_social_image'       => array( 'type' => 'url' ),
			'schema_type'                => array(
				'type'    => 'string',
				'allowed' => array( 'Organization', 'Person' ),
			),
			'schema_name'                => array( 'type' => 'string' ),
			'schema_url'                 => array( 'type' => 'url' ),
			'schema_logo'                => array( 'type' => 'url' ),
			'schema_description'         => array( 'type' => 'string' ),
			'schema_same_as'             => array( 'type' => 'string' ),
			'llms_max_items'             => array(
				'type' => 'integer',
				'min'  => 1,
				'max'  => 5000,
			),
			'llms_full_max_items'        => array(
				'type' => 'integer',
				'min'  => 1,
				'max'  => 1000,
			),
			'llms_blockquote'            => array( 'type' => 'string' ),
			'llms_intro'                 => array( 'type' => 'string' ),
			'llms_featured_heading'      => array( 'type' => 'string' ),
			'llms_featured_items'        => array( 'type' => 'string' ),
			'llms_category_groups'       => array( 'type' => 'string' ),
			'llms_optional_links'        => array( 'type' => 'string' ),
			'llms_sitemap_path'          => array( 'type' => 'string' ),
			'pagespeed_schedule'         => array(
				'type'    => 'string',
				'allowed' => array( 'weekly', 'monthly', 'off' ),
			),
		);
		foreach ( WD_SEO_Options::defaults() as $key => $default ) {
			if ( ! isset( $schema[ $key ] ) && is_bool( $default ) ) {
				$schema[ $key ] = array( 'type' => 'boolean' );
			}
		}
		return $schema;
	}

	/**
	 * Template variables, read from the replacement map in WD_SEO_Meta::render_template().
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function variables() {
		$notes = array(
			'sitename'       => 'Site title.',
			'tagline'        => 'Site tagline.',
			'sep'            => 'Configured title separator.',
			'title'          => 'Post or page title.',
			'term'           => 'Term name on taxonomy archives.',
			'term_hierarchy' => 'Term ancestors and the term, joined with the title separator, on taxonomy archives.',
			'archive'        => 'Always replaced with an empty string.',
			'page'           => 'Always replaced with an empty string.',
		);
		$names = array();
		$file  = WD_SEO_DIR . 'includes/class-wd-seo-meta.php';
		if ( is_readable( $file ) ) {
			$src = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( preg_match( '/function render_template.*?\$replacements = array_merge\(\s*array\((.*?)\),\s*\$vars/s', $src, $m ) ) {
				preg_match_all( "/'%%([a-z_]+)%%'/", $m[1], $vm );
				$names = $vm[1];
			}
		}
		$out = array();
		foreach ( $names as $name ) {
			$out[] = array(
				'variable'    => '%%' . $name . '%%',
				'description' => isset( $notes[ $name ] ) ? $notes[ $name ] : '',
			);
		}
		return $out;
	}
}
