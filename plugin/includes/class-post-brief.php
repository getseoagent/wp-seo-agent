<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Page-Level Brief (v1): per-post free-text instructions the agent respects
 * when rewriting that post. Stored as a single hidden post_meta string (not
 * JSON — one field). Layered after the Site Brief in the craft prompt. Empty
 * instructions delete the meta. Budget keeps the per-post summary bounded.
 */
final class Post_Brief {

	public const META_KEY = '_seoagent_post_brief';
	private const MAX_LEN = 1500;

	/** Returns '' when unset; clamps on read as a backstop. */
	public static function get( int $post_id ): string {
		$raw = get_post_meta( $post_id, self::META_KEY, true );
		if ( ! is_string( $raw ) || $raw === '' ) {
			return '';
		}
		return self::clamp( $raw );
	}

	/**
	 * Sanitize + trim. Empty → delete (returns true). Over budget → returns
	 * false and writes nothing. Otherwise persists and returns true.
	 */
	public static function set( int $post_id, string $instructions ): bool {
		$clean = trim( sanitize_textarea_field( $instructions ) );
		if ( $clean === '' ) {
			delete_post_meta( $post_id, self::META_KEY );
			return true;
		}
		if ( mb_strlen( $clean ) > self::MAX_LEN ) {
			return false;
		}
		update_post_meta( $post_id, self::META_KEY, $clean );
		return true;
	}

	public static function clear( int $post_id ): void {
		delete_post_meta( $post_id, self::META_KEY );
	}

	private static function clamp( string $s ): string {
		return mb_strlen( $s ) > self::MAX_LEN ? mb_substr( $s, 0, self::MAX_LEN ) : $s;
	}
}
