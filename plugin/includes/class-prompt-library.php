<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prompt Library (v1): named, reusable TASK prompts stored as one JSON
 * wp_option. Plain (not encrypted) — site config, not a secret. Distinct from
 * Style_Presets: these are task instructions the chat agent executes with its
 * existing tools, NOT style hints fed into the rewrite engine.
 */
final class Prompt_Library {

	private const NAME_MAX   = 64;
	private const PROMPT_MAX = 2000;
	private const COUNT_MAX  = 30;

	/** @return array<int,array{name:string,prompt:string,updated_at:string}> */
	public static function get_all(): array {
		$raw = get_option( Options::PROMPT_LIBRARY, '' );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$out = array();
		foreach ( $decoded as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['name'], $row['prompt'] ) ) {
				continue;
			}
			$out[] = array(
				'name'       => (string) $row['name'],
				'prompt'     => (string) $row['prompt'],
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
	 * @return array{saved:array{name:string,prompt:string,updated_at:string}}|array{error:string}
	 */
	public static function save_prompt( string $name, string $prompt ): array {
		$name   = self::cap( trim( sanitize_text_field( $name ) ), self::NAME_MAX );
		$prompt = self::cap( trim( sanitize_textarea_field( $prompt ) ), self::PROMPT_MAX );
		if ( '' === $name ) {
			return array( 'error' => 'prompt name is required' );
		}
		if ( '' === $prompt ) {
			return array( 'error' => 'prompt body is required' );
		}

		$prompts = self::get_all();
		$key     = mb_strtolower( $name );
		$found   = null;
		foreach ( $prompts as $i => $p ) {
			if ( mb_strtolower( $p['name'] ) === $key ) {
				$found = $i;
				break;
			}
		}

		$entry = array(
			'name'       => $name,
			'prompt'     => $prompt,
			'updated_at' => gmdate( 'Y-m-d H:i:s' ),
		);

		if ( null !== $found ) {
			$prompts[ $found ] = $entry;
		} elseif ( count( $prompts ) >= self::COUNT_MAX ) {
			return array( 'error' => sprintf( 'prompt limit reached (%d) — delete one first', self::COUNT_MAX ) );
		} else {
			$prompts[] = $entry;
		}

		if ( ! self::persist( $prompts ) ) {
			return array( 'error' => 'could not persist prompts' );
		}
		return array( 'saved' => $entry );
	}

	/** @return array{deleted:string}|array{error:string} */
	public static function delete_prompt( string $name ): array {
		$key = mb_strtolower( trim( sanitize_text_field( $name ) ) );
		if ( '' === $key ) {
			return array( 'error' => 'prompt name is required' );
		}
		$prompts   = self::get_all();
		$canonical = '';
		$kept      = array();
		foreach ( $prompts as $p ) {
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
					? 'no prompts saved yet'
					: 'prompt not found — available: "' . $names . '"',
			);
		}
		if ( ! self::persist( $kept ) ) {
			return array( 'error' => 'could not persist prompts' );
		}
		return array( 'deleted' => $canonical );
	}

	/** @param array<int,array{name:string,prompt:string,updated_at:string}> $prompts */
	private static function persist( array $prompts ): bool {
		if ( array() === $prompts ) {
			delete_option( Options::PROMPT_LIBRARY );
			return true;
		}
		$json = wp_json_encode( $prompts );
		if ( false === $json ) {
			return false;
		}
		update_option( Options::PROMPT_LIBRARY, $json );
		return true;
	}

	private static function cap( string $s, int $max ): string {
		return mb_strlen( $s ) > $max ? mb_substr( $s, 0, $max ) : $s;
	}
}
