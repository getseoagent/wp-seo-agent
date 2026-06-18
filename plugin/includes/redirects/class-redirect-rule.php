<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable redirect rule, normalized at construction.
 *
 * Source URLs always canonicalize through `normalize_url()` so chains link
 * up regardless of which plugin stored the rule. Target URLs are NOT
 * normalized — they may legitimately point at external sites or carry
 * trailing slashes the user explicitly typed.
 */
final class Redirect_Rule {

	public function __construct(
		public readonly string $source_url,
		public readonly string $target_url,
		public readonly int $status_code,
		public readonly string $plugin_source,
		public readonly ?int $raw_row_id,
		public readonly bool $enabled
	) {}

	/**
	 * Canonical form of source_url. Source URLs are pre-normalized by the
	 * Source classes before construction, so this is a passthrough — exposed
	 * as a method so graph code reads symmetrically next to canonical_target().
	 */
	public function canonical_source(): string {
		return $this->source_url;
	}

	/**
	 * Canonical form of target_url. The DTO stores the raw target (preserves
	 * user intent for write-back fidelity); the graph indexes by this
	 * normalized form so that chains like /a -> /b/ + /b -> /c link up.
	 */
	public function canonical_target(): string {
		return self::normalize_url( $this->target_url );
	}

	/**
	 * Canonicalize a URL for source-side comparison.
	 */
	public static function normalize_url( string $url ): string {
		$trimmed = trim( $url );
		if ( $trimmed === '' ) {
			return '/';
		}

		// Absolute? Lowercase scheme + host, keep the rest.
		if ( preg_match( '#^([a-zA-Z][a-zA-Z0-9+.-]*)://([^/]+)(/.*)?$#', $trimmed, $m ) ) {
			$scheme = strtolower( $m[1] );
			$host   = strtolower( $m[2] );
			$rest   = $m[3] ?? '/';
			return $scheme . '://' . $host . self::trim_path_only( $rest );
		}

		// Relative — ensure leading slash, then trim path.
		$with_slash = str_starts_with( $trimmed, '/' ) ? $trimmed : '/' . $trimmed;
		return self::trim_path_only( $with_slash );
	}

	private static function trim_path_only( string $path_qs_frag ): string {
		// Split off ?query and #fragment so we only trim the path portion.
		$qpos = strcspn( $path_qs_frag, '?#' );
		$path = substr( $path_qs_frag, 0, $qpos );
		$rest = substr( $path_qs_frag, $qpos );

		// Don't strip the slash if the path IS just '/'.
		if ( $path !== '/' && str_ends_with( $path, '/' ) ) {
			$path = rtrim( $path, '/' );
		}

		return $path . $rest;
	}
}
