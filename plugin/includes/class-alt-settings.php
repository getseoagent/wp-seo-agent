<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Persisted, user-editable alt-text generation settings (one WP option, JSON).
 * Mirrors Site_Brief's clamp/save approach. Not secret — stored as plain JSON.
 */
final class Alt_Settings {

	private const SHORT_MAX   = 300;
	private const LEN_MIN     = 20;
	private const LEN_MAX     = 300;
	private const DEFAULT_LEN = 125;

	/** @return array{max_length:int, language?:string, style?:string} */
	public static function get(): array {
		$raw  = get_option( Options::ALT_SETTINGS, '' );
		$data = is_string( $raw ) && $raw !== '' ? json_decode( $raw, true ) : array();
		$data = is_array( $data ) ? $data : array();
		return self::normalize( $data );
	}

	/**
	 * @param array<string,mixed> $input
	 * @return bool true on success.
	 */
	public static function save( array $input ): bool {
		$norm = self::normalize( $input );
		$json = wp_json_encode( $norm );
		if ( $json === false ) {
			return false;
		}
		update_option( Options::ALT_SETTINGS, $json );
		return true;
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array{max_length:int, language?:string, style?:string}
	 */
	private static function normalize( array $input ): array {
		$out = array( 'max_length' => self::DEFAULT_LEN );

		if ( isset( $input['max_length'] ) && is_numeric( $input['max_length'] ) ) {
			$len               = (int) $input['max_length'];
			$out['max_length'] = max( self::LEN_MIN, min( self::LEN_MAX, $len ) );
		}
		foreach ( array( 'language', 'style' ) as $field ) {
			if ( isset( $input[ $field ] ) ) {
				$val = trim( sanitize_text_field( (string) $input[ $field ] ) );
				if ( $val !== '' ) {
					$out[ $field ] = mb_substr( $val, 0, self::SHORT_MAX );
				}
			}
		}
		return $out;
	}
}
