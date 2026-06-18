<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site Brief (v1): site-level context (niche / audience / tone / preferred &
 * banned terms / language / notes) stored as one JSON wp_option. Plain (not
 * encrypted) — it's site config, not a secret. Injected into the /chat payload
 * by REST_Controller::proxy_chat. Budgets keep the per-request payload bounded.
 */
final class Site_Brief {

	private const SHORT_MAX = 300;
	private const NOTES_MAX = 2000;
	private const LIST_MAX  = 50;
	private const TOTAL_MAX = 4096;

	private const SHORT_FIELDS = array( 'niche', 'audience', 'tone', 'language' );
	private const LIST_FIELDS  = array( 'preferred_terms', 'banned_phrases' );

	/** @return array<string,mixed> Normalized brief; empty array when unset. */
	public static function get(): array {
		$raw = get_option( Options::SITE_BRIEF, '' );
		if ( ! is_string( $raw ) || $raw === '' ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? self::normalize( $decoded ) : array();
	}

	public static function is_empty(): bool {
		return self::get() === array();
	}

	/**
	 * Sanitize + clamp + persist. Returns false (and persists nothing) when the
	 * serialized result exceeds TOTAL_MAX.
	 *
	 * @param array<string,mixed> $input Raw form input. List fields may arrive
	 *                                   as newline-separated strings or arrays.
	 */
	public static function save( array $input ): bool {
		$brief = self::normalize( $input );
		if ( $brief === array() ) {
			delete_option( Options::SITE_BRIEF );
			return true;
		}
		$json = wp_json_encode( $brief );
		if ( $json === false || strlen( $json ) > self::TOTAL_MAX ) {
			return false;
		}
		update_option( Options::SITE_BRIEF, $json );
		return true;
	}

	/**
	 * @param array<string,mixed> $input
	 * @return array<string,mixed>
	 */
	private static function normalize( array $input ): array {
		$out = array();

		foreach ( self::SHORT_FIELDS as $field ) {
			$val = isset( $input[ $field ] ) ? sanitize_text_field( (string) $input[ $field ] ) : '';
			$val = trim( $val );
			if ( $val !== '' ) {
				$out[ $field ] = self::cap( $val, self::SHORT_MAX );
			}
		}

		if ( isset( $input['notes'] ) ) {
			$notes = trim( sanitize_textarea_field( (string) $input['notes'] ) );
			if ( $notes !== '' ) {
				$out['notes'] = self::cap( $notes, self::NOTES_MAX );
			}
		}

		foreach ( self::LIST_FIELDS as $field ) {
			$items = self::to_list( $input[ $field ] ?? null );
			if ( $items !== array() ) {
				$out[ $field ] = $items;
			}
		}

		return $out;
	}

	/**
	 * @param mixed $value
	 * @return array<int,string>
	 */
	private static function to_list( $value ): array {
		if ( is_string( $value ) ) {
			$parts = preg_split( '/\r\n|\r|\n/', $value ) ?: array();
		} elseif ( is_array( $value ) ) {
			$parts = $value;
		} else {
			return array();
		}
		$out = array();
		foreach ( $parts as $p ) {
			$s = trim( sanitize_text_field( (string) $p ) );
			if ( $s !== '' ) {
				$out[] = self::cap( $s, self::SHORT_MAX );
			}
			if ( count( $out ) >= self::LIST_MAX ) {
				break;
			}
		}
		return $out;
	}

	private static function cap( string $s, int $max ): string {
		return strlen( $s ) > $max ? mb_substr( $s, 0, $max ) : $s;
	}
}
