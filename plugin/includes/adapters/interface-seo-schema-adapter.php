<?php
declare(strict_types=1);

namespace SeoAgent\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Per-provider JSON-LD storage + capability contract. Sibling to
 * Seo_Fields_Adapter (which handles meta title/desc/focus/og).
 *
 * $type is strictly one of 'Article' | 'FAQPage' | 'HowTo'. Implementations
 * must throw InvalidArgumentException on any other value.
 *
 * $jsonld is an associative PHP array WITHOUT '@context' or '@type' — adapters
 * prepend those in their to_provider_format() helper. Storing the canonical
 * Schema.org payload (not provider-specific shape) keeps the History before/
 * after values portable across adapters during inspection.
 *
 * rendered_natively() === true means the provider's own pipeline injects the
 * <script type="application/ld+json"> tag (RankMath/Yoast/AIOSEO/SEOPress).
 * false means the adapter itself hooks wp_head (Fallback only).
 */
interface Seo_Schema_Adapter {

	public function name(): string;

	/** @return array<string,mixed>|null */
	public function get_schema( int $post_id, string $type ): ?array;

	/** @return array<string,array<string,mixed>> map of type => jsonld */
	public function list_schemas( int $post_id ): array;

	public function has_any_schema( int $post_id ): bool;

	/** @param array<string,mixed> $jsonld */
	public function set_schema( int $post_id, string $type, array $jsonld ): void;

	public function remove_schema( int $post_id, string $type ): void;

	public function supports_schema( string $type ): bool;

	public function rendered_natively(): bool;
}
