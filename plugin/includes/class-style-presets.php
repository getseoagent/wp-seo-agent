<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Style Presets (v1): named, reusable style-hint snippets stored as one JSON
 * wp_option. Plain (not encrypted) — site config, not a secret. Presets are
 * USED by passing their hints into the existing style_hints craft parameter;
 * this class never touches prompts itself, so it adds no new prompt surface.
 */
final class Style_Presets {

	private const NAME_MAX  = 64;
	private const HINTS_MAX = 1024;
	private const COUNT_MAX = 20;

	/** @return array<int,array{name:string,hints:string,updated_at:string}> */
	public static function get_all(): array {
		$raw = get_option( Options::STYLE_PRESETS, '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$out = array();
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['name'], $row['hints'] ) ) {
				continue;
			}
			$out[] = array(
				'name'       => (string) $row['name'],
				'hints'      => (string) $row['hints'],
				'updated_at' => (string) ( $row['updated_at'] ?? '' ),
			);
		}
		return $out;
	}

	/** @return array<int,string> */
	public static function names(): array {
		return array_map( static fn( array $p ): string => $p['name'], self::get_all() );
	}

	/**
	 * Save or overwrite (by case-insensitive name). Sanitizes + clamps.
	 *
	 * @return array{saved:array{name:string,hints:string,updated_at:string}}|array{error:string}
	 */
	public static function save_preset( string $name, string $hints ): array {
		$name  = self::cap( trim( sanitize_text_field( $name ) ), self::NAME_MAX );
		$hints = self::cap( trim( sanitize_textarea_field( $hints ) ), self::HINTS_MAX );
		if ( '' === $name ) {
			return array( 'error' => 'preset name is required' );
		}
		if ( '' === $hints ) {
			return array( 'error' => 'preset hints are required' );
		}

		$presets = self::get_all();
		$key     = mb_strtolower( $name );
		$found   = null;
		foreach ( $presets as $i => $p ) {
			if ( mb_strtolower( $p['name'] ) === $key ) {
				$found = $i;
				break;
			}
		}

		$entry = array(
			'name'       => $name,
			'hints'      => $hints,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);

		if ( null !== $found ) {
			$presets[ $found ] = $entry;
		} elseif ( count( $presets ) >= self::COUNT_MAX ) {
			return array( 'error' => sprintf( 'preset limit reached (%d) — delete one first', self::COUNT_MAX ) );
		} else {
			$presets[] = $entry;
		}

		if ( ! self::persist( $presets ) ) {
			return array( 'error' => 'could not persist presets' );
		}
		return array( 'saved' => $entry );
	}

	/** @return array{deleted:string}|array{error:string} */
	public static function delete_preset( string $name ): array {
		$key = mb_strtolower( trim( sanitize_text_field( $name ) ) );
		if ( '' === $key ) {
			return array( 'error' => 'preset name is required' );
		}
		$presets   = self::get_all();
		$canonical = '';
		$kept      = array();
		foreach ( $presets as $p ) {
			if ( mb_strtolower( $p['name'] ) === $key ) {
				$canonical = $p['name'];
			} else {
				$kept[] = $p;
			}
		}
		if ( '' === $canonical ) {
			$names = implode( '", "', self::names() );
			return array(
				'error' => '' === $names
					? 'no presets saved yet'
					: 'preset not found — available: "' . $names . '"',
			);
		}
		if ( ! self::persist( $kept ) ) {
			return array( 'error' => 'could not persist presets' );
		}
		return array( 'deleted' => $canonical );
	}

	/** @param array<int,array{name:string,hints:string,updated_at:string}> $presets */
	private static function persist( array $presets ): bool {
		if ( array() === $presets ) {
			delete_option( Options::STYLE_PRESETS );
			return true;
		}
		$json = wp_json_encode( $presets );
		if ( false === $json ) {
			return false;
		}
		update_option( Options::STYLE_PRESETS, $json );
		return true;
	}

	private static function cap( string $s, int $max ): string {
		return mb_strlen( $s ) > $max ? mb_substr( $s, 0, $max ) : $s;
	}
}
