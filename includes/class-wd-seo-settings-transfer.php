<?php
/**
 * Settings export and import for WD SEO.
 *
 * @package WD_SEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exports and imports WD SEO settings as JSON, validated against the option schema.
 */
class WD_SEO_Settings_Transfer {

	const SCHEMA_VERSION = 1;

	/**
	 * Build the export payload. Secrets are never included.
	 *
	 * @return array<string, mixed>
	 */
	public static function export() {
		$all      = WD_SEO_Options::get_all();
		$settings = array();
		foreach ( array_keys( WD_SEO_Options::defaults() ) as $key ) {
			$settings[ $key ] = $all[ $key ];
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'plugin'         => 'wd-seo',
			'plugin_version' => WD_SEO_VERSION,
			'secrets_note'   => 'Secrets such as the PageSpeed Insights API key are not included.',
			'settings'       => $settings,
		);
	}

	/**
	 * Validate an import payload and compute the changes without writing.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return array{ok:bool,errors:string[],changes:array<int,array<string,mixed>>,accepted:array<string,mixed>}
	 */
	public static function plan( $data ) {
		$errors   = array();
		$changes  = array();
		$accepted = array();

		if ( ! is_array( $data ) ) {
			return array(
				'ok'       => false,
				'errors'   => array( 'The file is not a JSON object.' ),
				'changes'  => array(),
				'accepted' => array(),
			);
		}
		if ( ! isset( $data['schema_version'] ) || self::SCHEMA_VERSION !== (int) $data['schema_version'] || ! is_numeric( $data['schema_version'] ) ) {
			$errors[] = 'Unsupported or missing schema_version. This version of WD SEO reads schema_version ' . self::SCHEMA_VERSION . '.';
		}
		if ( ! isset( $data['settings'] ) || ! is_array( $data['settings'] ) ) {
			$errors[] = 'Missing "settings" object.';
			return array(
				'ok'       => false,
				'errors'   => $errors,
				'changes'  => array(),
				'accepted' => array(),
			);
		}

		$schema  = WD_SEO_Info::schema();
		$current = WD_SEO_Options::get_all();

		foreach ( $data['settings'] as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $schema[ $key ] ) ) {
				$errors[] = 'Unknown key skipped: ' . $key;
				continue;
			}
			$problem = self::check_value( $key, $value, $schema[ $key ] );
			if ( '' !== $problem ) {
				$errors[] = 'Invalid value skipped: ' . $key . ' (' . $problem . ')';
				continue;
			}
			$accepted[ $key ] = $value;
		}

		if ( $accepted ) {
			$merged = WD_SEO_Options::sanitize( array_merge( $current, $accepted ) );
			foreach ( $accepted as $key => $value ) {
				$new = $merged[ $key ];
				if ( $new !== $current[ $key ] ) {
					$changes[] = array(
						'key' => $key,
						'old' => $current[ $key ],
						'new' => $new,
					);
				}
				$accepted[ $key ] = $new;
			}
		}

		$fatal = false;
		foreach ( $errors as $error ) {
			if ( 0 === strpos( $error, 'Unsupported' ) || 0 === strpos( $error, 'Missing' ) ) {
				$fatal = true;
			}
		}

		return array(
			'ok'       => ! $fatal,
			'errors'   => $errors,
			'changes'  => $changes,
			'accepted' => $accepted,
		);
	}

	/**
	 * Check one value against its schema rule.
	 *
	 * @param string               $key   Option key.
	 * @param mixed                $value Value.
	 * @param array<string, mixed> $rule  Schema rule.
	 * @return string Problem description, or empty string when valid.
	 */
	private static function check_value( $key, $value, array $rule ) {
		unset( $key );
		switch ( $rule['type'] ) {
			case 'boolean':
				return is_bool( $value ) ? '' : 'expected true or false';
			case 'integer':
				if ( ! is_int( $value ) ) {
					return 'expected an integer';
				}
				if ( isset( $rule['min'] ) && ( $value < $rule['min'] || $value > $rule['max'] ) ) {
					return 'expected ' . $rule['min'] . ' to ' . $rule['max'];
				}
				return '';
			case 'string':
			case 'url':
				if ( ! is_string( $value ) ) {
					return 'expected a string';
				}
				if ( isset( $rule['allowed'] ) && ! in_array( $value, $rule['allowed'], true ) ) {
					return 'allowed: ' . implode( ', ', $rule['allowed'] );
				}
				if ( 'url' === $rule['type'] && '' !== $value && ! wp_http_validate_url( $value ) ) {
					return 'expected a URL';
				}
				return '';
			case 'array':
				if ( ! is_array( $value ) || ( $value && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) ) {
					return 'expected a list';
				}
				foreach ( $value as $item ) {
					if ( 'integer' === $rule['items'] ) {
						if ( ! is_int( $item ) || $item < 1 ) {
							return 'expected positive integer items';
						}
					} elseif ( ! is_string( $item ) || ! in_array( $item, $rule['items'], true ) ) {
						return 'unknown item ' . ( is_scalar( $item ) ? (string) $item : gettype( $item ) );
					}
				}
				return '';
			case 'object':
				if ( ! is_array( $value ) || ( $value && array_keys( $value ) === range( 0, count( $value ) - 1 ) ) ) {
					return 'expected an object of templates';
				}
				foreach ( $value as $slug => $tpl ) {
					if ( ! is_string( $tpl ) || ! is_string( $slug ) ) {
						return 'expected string templates';
					}
				}
				return '';
		}
		return 'unknown type';
	}

	/**
	 * Apply accepted settings.
	 *
	 * @param array<string, mixed> $accepted Accepted settings.
	 */
	public static function apply( array $accepted ) {
		if ( $accepted ) {
			WD_SEO_Options::update( $accepted );
		}
	}
}
