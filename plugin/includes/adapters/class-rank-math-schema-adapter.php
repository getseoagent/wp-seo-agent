<?php
declare(strict_types=1);

namespace SeoAgent\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-seo-schema-adapter.php';

/**
 * Writes JSON-LD into RankMath's custom-schema post-meta slots
 * (rank_math_schema_<Type>). RankMath's renderer reads these and emits
 * <script type="application/ld+json"> inside its own @graph, so we never
 * touch wp_head directly here.
 *
 * RankMath stores schema as an array with a 'metadata' envelope:
 *   {
 *     'metadata' => ['type' => 'Article', 'isPrimary' => 1, ...],
 *     'headline' => '...', 'image' => '...', ...
 *   }
 * to_provider_format() / from_provider_format() translate to/from the
 * canonical Schema.org shape (no @context, no @type at top level).
 */
final class Rank_Math_Schema_Adapter implements Seo_Schema_Adapter {

	private const META_PREFIX = 'rank_math_schema_';
	private const SUPPORTED   = array( 'Article', 'FAQPage', 'HowTo' );

	/** @var \Closure(int,string): mixed */
	private \Closure $reader;

	/** @var \Closure(int,string,mixed): void */
	private \Closure $writer;

	/** @var \Closure(int,string): void */
	private \Closure $deleter;

	/** @var \Closure(int): list<string> */
	private \Closure $keys_for_post;

	public function __construct(
		?\Closure $reader = null,
		?\Closure $writer = null,
		?\Closure $deleter = null,
		?\Closure $keys_for_post = null
	) {
		$this->reader        = $reader ?? static fn ( int $id, string $k ): mixed => get_post_meta( $id, $k, true );
		$this->writer        = $writer ?? static function ( int $id, string $k, mixed $v ): void {
			$ok = update_post_meta( $id, $k, $v );
			if ( $ok === false ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				throw new \RuntimeException( sprintf( 'update_post_meta failed for post %d, key %s', $id, $k ) );
			}
		};
		$this->deleter       = $deleter ?? static fn ( int $id, string $k ): bool => delete_post_meta( $id, $k );
		$this->keys_for_post = $keys_for_post ?? static function ( int $post_id ): array {
			$all  = get_post_meta( $post_id );
			$keys = array();
			foreach ( array_keys( is_array( $all ) ? $all : array() ) as $k ) {
				if ( is_string( $k ) && str_starts_with( $k, self::META_PREFIX ) ) {
					$keys[] = substr( $k, strlen( self::META_PREFIX ) );
				}
			}
			return $keys;
		};
	}

	public function name(): string {
		return 'rank-math';
	}

	public function supports_schema( string $type ): bool {
		return in_array( $type, self::SUPPORTED, true );
	}

	public function rendered_natively(): bool {
		return true;
	}

	public function get_schema( int $post_id, string $type ): ?array {
		$this->assert_supported( $type );
		$raw = ( $this->reader )( $post_id, self::META_PREFIX . $type );
		return is_array( $raw ) ? self::from_provider_format( $raw ) : null;
	}

	public function list_schemas( int $post_id ): array {
		$out = array();
		foreach ( ( $this->keys_for_post )( $post_id ) as $type ) {
			if ( $this->supports_schema( $type ) ) {
				$payload = $this->get_schema( $post_id, $type );
				if ( $payload !== null ) {
					$out[ $type ] = $payload;
				}
			}
		}
		return $out;
	}

	public function has_any_schema( int $post_id ): bool {
		return ! empty( ( $this->keys_for_post )( $post_id ) );
	}

	public function set_schema( int $post_id, string $type, array $jsonld ): void {
		$this->assert_supported( $type );
		( $this->writer )( $post_id, self::META_PREFIX . $type, self::to_provider_format( $type, $jsonld ) );
	}

	public function remove_schema( int $post_id, string $type ): void {
		$this->assert_supported( $type );
		( $this->deleter )( $post_id, self::META_PREFIX . $type );
	}

	/** @param array<string,mixed> $jsonld */
	private static function to_provider_format( string $type, array $jsonld ): array {
		// RankMath's JsonLD reader (class-jsonld.php) types every graph entity
		// off a top-level @type and reads metadata.isPrimary to pick the primary
		// schema; metadata.type === 'template' marks a saved-template schema
		// (vs 'custom'). Omitting @type drops the entity from the @graph. The
		// metadata.shortcode RankMath writes on its own save path is consumed
		// only by the [rank_math_rich_snippet] inline shortcode, never by the
		// @graph render (DB::get_schemas keys entities by meta_id), so we omit
		// it rather than emit a non-deterministic uniqid() that would churn the
		// stored value on every re-apply.
		return array_merge(
			$jsonld,
			array(
				'metadata' => array(
					'title'     => $type,
					'type'      => 'template',
					'isPrimary' => 1,
				),
				'@type'    => $type,
			)
		);
	}

	/**
	 * @param array<string,mixed> $stored
	 * @return array<string,mixed>
	 */
	private static function from_provider_format( array $stored ): array {
		unset( $stored['metadata'], $stored['@type'] );
		return $stored;
	}

	private function assert_supported( string $type ): void {
		if ( ! $this->supports_schema( $type ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \InvalidArgumentException( sprintf( 'unsupported schema type: %s', $type ) );
		}
	}
}
