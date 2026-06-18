<?php
declare(strict_types=1);

namespace SeoAgent\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-seo-schema-adapter.php';

/**
 * Writes JSON-LD to our own _seoagent_yoast_schema_<Type> post-meta and
 * appends the stored nodes to Yoast's @graph via the wpseo_schema_graph
 * filter (the finished graph of plain arrays). Yoast then renders our
 * nodes alongside its own auto-Article / WebPage / Organization graph.
 *
 * We deliberately use wpseo_schema_graph and NOT wpseo_schema_graph_pieces:
 * the pieces filter expects Abstract_Schema_Piece objects and Yoast's
 * Schema_Generator calls get_class()/->is_needed() on every element, which
 * fatals on the plain arrays we emit.
 *
 * The filter callback is registered by the plugin bootstrap when Yoast
 * is the primary schema adapter. Adapter itself doesn't add_filter()
 * to keep the class testable in isolation.
 */
final class Yoast_Schema_Adapter implements Seo_Schema_Adapter {

	private const META_PREFIX = '_seoagent_yoast_schema_';
	private const SUPPORTED   = array( 'Article', 'FAQPage', 'HowTo' );

	/** @var \Closure(int,string): ?array<string,mixed> */
	private \Closure $reader;

	/** @var \Closure(int,string,array<string,mixed>): void */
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
		$this->reader        = $reader ?? static function ( int $id, string $k ): ?array {
			$v = get_post_meta( $id, $k, true );
			return is_array( $v ) ? $v : null;
		};
		$this->writer        = $writer ?? static function ( int $id, string $k, array $v ): void {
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
		return 'yoast';
	}

	public function rendered_natively(): bool {
		return true;
	}

	public function supports_schema( string $type ): bool {
		return in_array( $type, self::SUPPORTED, true );
	}

	public function get_schema( int $post_id, string $type ): ?array {
		$this->assert_supported( $type );
		return ( $this->reader )( $post_id, self::META_PREFIX . $type );
	}

	public function list_schemas( int $post_id ): array {
		$out = array();
		foreach ( ( $this->keys_for_post )( $post_id ) as $type ) {
			if ( $this->supports_schema( $type ) ) {
				$payload = ( $this->reader )( $post_id, self::META_PREFIX . $type );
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
		( $this->writer )( $post_id, self::META_PREFIX . $type, $jsonld );
	}

	public function remove_schema( int $post_id, string $type ): void {
		$this->assert_supported( $type );
		( $this->deleter )( $post_id, self::META_PREFIX . $type );
	}

	/**
	 * Yoast `wpseo_schema_graph` filter callback.
	 *
	 * Appends every stored schema for the given post as an additional node on
	 * Yoast's final @graph. Must hook `wpseo_schema_graph` (the finished graph,
	 * an array of plain associative arrays) — NOT `wpseo_schema_graph_pieces`,
	 * which expects Abstract_Schema_Piece objects and fatals on plain arrays
	 * (Schema_Generator calls get_class()/->is_needed() on every element).
	 * Existing nodes (from Yoast's own renderer) pass through unchanged.
	 *
	 * @param array<int,array<string,mixed>> $graph
	 * @return array<int,array<string,mixed>>
	 */
	public function filter_graph( array $graph, int $post_id ): array {
		foreach ( $this->list_schemas( $post_id ) as $type => $payload ) {
			$graph[] = array_merge(
				array(
					'@context' => 'https://schema.org',
					'@type'    => $type,
				),
				$payload
			);
		}
		return $graph;
	}

	private function assert_supported( string $type ): void {
		if ( ! $this->supports_schema( $type ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \InvalidArgumentException( sprintf( 'unsupported schema type: %s', $type ) );
		}
	}
}
