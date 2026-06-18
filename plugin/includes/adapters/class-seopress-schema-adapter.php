<?php
declare(strict_types=1);

namespace SeoAgent\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-seo-schema-adapter.php';

/**
 * Writes JSON-LD into SEOPress Pro's _seopress_pro_schemas post-meta array.
 * Each entry has shape: { id: string, manual_schema: json-encoded-string }.
 *
 * Our entries are tagged with id "_seoagent_<Type>" so we can locate them
 * for read/update/remove without touching user-added custom schemas.
 *
 * Stored entries:
 *   [
 *     { id: 'user_added_recipe', manual_schema: '...' },                  // user's
 *     { id: '_seoagent_Article', manual_schema: '{"@context":...}' },      // ours
 *   ]
 *
 * SEOPress Pro's renderer iterates this array and emits each manual_schema
 * inside <script type="application/ld+json">. The free plugin has no such
 * renderer (and reads a different meta key), so this adapter reports
 * rendered_natively() === false and our schema is rendered via Fallback —
 * see the note on rendered_natively() below.
 */
final class SEOPress_Schema_Adapter implements Seo_Schema_Adapter {

	private const META_KEY   = '_seopress_pro_schemas';
	private const OUR_PREFIX = '_seoagent_';
	private const SUPPORTED  = array( 'Article', 'FAQPage', 'HowTo' );

	/** @var \Closure(int): array<int,array<string,mixed>> */
	private \Closure $reader;

	/** @var \Closure(int,array<int,array<string,mixed>>): void */
	private \Closure $writer;

	public function __construct( ?\Closure $reader = null, ?\Closure $writer = null ) {
		$this->reader = $reader ?? static function ( int $post_id ): array {
			$v = get_post_meta( $post_id, self::META_KEY, true );
			return is_array( $v ) ? array_values( $v ) : array();
		};
		$this->writer = $writer ?? static function ( int $post_id, array $entries ): void {
			if ( empty( $entries ) ) {
				delete_post_meta( $post_id, self::META_KEY );
				return;
			}
			$ok = update_post_meta( $post_id, self::META_KEY, $entries );
			if ( $ok === false ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				throw new \RuntimeException( sprintf( 'update_post_meta failed for post %d, key %s', $post_id, self::META_KEY ) );
			}
		};
	}

	public function name(): string {
		return 'seopress';
	}

	public function rendered_natively(): bool {
		// SEOPress renders per-post manual schema only on SEOPress PRO. The free
		// plugin has no frontend renderer for _seopress_pro_schemas* (its only
		// front schema output is the homepage Organization graph), and it reads
		// the _seopress_pro_schemas_manual meta key, not the _seopress_pro_schemas
		// key this adapter writes. Until a Pro-native writer is verified against
		// Pro source, report false so effective_schema_provider() routes SEOPress
		// schema through the Fallback adapter (own <script type="application/ld+json">
		// on wp_head).
		return false;
	}

	public function supports_schema( string $type ): bool {
		return in_array( $type, self::SUPPORTED, true );
	}

	public function get_schema( int $post_id, string $type ): ?array {
		$this->assert_supported( $type );
		foreach ( ( $this->reader )( $post_id ) as $entry ) {
			if ( ( $entry['id'] ?? '' ) === self::OUR_PREFIX . $type ) {
				$decoded = json_decode( (string) ( $entry['manual_schema'] ?? '' ), true );
				if ( is_array( $decoded ) ) {
					unset( $decoded['@context'], $decoded['@type'] );
					return $decoded;
				}
			}
		}
		return null;
	}

	public function list_schemas( int $post_id ): array {
		$out = array();
		foreach ( self::SUPPORTED as $type ) {
			$payload = $this->get_schema( $post_id, $type );
			if ( $payload !== null ) {
				$out[ $type ] = $payload;
			}
		}
		return $out;
	}

	public function has_any_schema( int $post_id ): bool {
		foreach ( ( $this->reader )( $post_id ) as $entry ) {
			$id = (string) ( $entry['id'] ?? '' );
			if ( str_starts_with( $id, self::OUR_PREFIX ) ) {
				return true;
			}
		}
		return false;
	}

	public function set_schema( int $post_id, string $type, array $jsonld ): void {
		$this->assert_supported( $type );
		$existing = ( $this->reader )( $post_id );
		$ours_id  = self::OUR_PREFIX . $type;
		$envelope = array_merge(
			array(
				'@context' => 'https://schema.org',
				'@type'    => $type,
			),
			$jsonld
		);
		$new      = array(
			'id'            => $ours_id,
			'manual_schema' => (string) wp_json_encode( $envelope, JSON_UNESCAPED_SLASHES ),
		);

		$replaced = false;
		foreach ( $existing as $idx => $entry ) {
			if ( ( $entry['id'] ?? '' ) === $ours_id ) {
				$existing[ $idx ] = $new;
				$replaced         = true;
				break;
			}
		}
		if ( ! $replaced ) {
			$existing[] = $new;
		}

		( $this->writer )( $post_id, array_values( $existing ) );
	}

	public function remove_schema( int $post_id, string $type ): void {
		$this->assert_supported( $type );
		$ours_id  = self::OUR_PREFIX . $type;
		$existing = ( $this->reader )( $post_id );
		$kept     = array_values(
			array_filter(
				$existing,
				static fn ( array $e ): bool => ( $e['id'] ?? '' ) !== $ours_id
			)
		);
		( $this->writer )( $post_id, $kept );
	}

	private function assert_supported( string $type ): void {
		if ( ! $this->supports_schema( $type ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \InvalidArgumentException( sprintf( 'unsupported schema type: %s', $type ) );
		}
	}
}
