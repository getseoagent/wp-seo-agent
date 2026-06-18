<?php
declare(strict_types=1);

namespace SeoAgent\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-seo-schema-adapter.php';

/**
 * Default schema adapter when no SEO plugin is active. Stores the canonical
 * Schema.org JSON-LD in _seoagent_schema_<Type> post-meta and renders via
 * its own wp_head hook (priority 10, after WP core, before most themes).
 *
 * rendered_natively() === false. Caller (Schema_Writer) is responsible for
 * registering render_for_post() on the wp_head action — done in the plugin
 * bootstrap when Fallback is the primary schema adapter.
 *
 * Per-request idempotency: render_for_post() short-circuits if it has
 * already emitted output for that post_id during the current request.
 */
final class Fallback_Schema_Adapter implements Seo_Schema_Adapter {

	private const META_PREFIX = '_seoagent_schema_';
	private const SUPPORTED   = array( 'Article', 'FAQPage', 'HowTo' );

	/** @var \Closure(int,string): ?array<string,mixed> */
	private \Closure $reader;

	/** @var \Closure(int,string,array<string,mixed>): void */
	private \Closure $writer;

	/** @var \Closure(int,string): void */
	private \Closure $deleter;

	/** @var \Closure(int): list<string> */
	private \Closure $keys_for_post;

	/** @var array<int,bool> */
	private array $rendered_posts = array();

	public function __construct(
		?\Closure $reader = null,
		?\Closure $writer = null,
		?\Closure $deleter = null,
		?\Closure $keys_for_post = null
	) {
		$this->reader        = $reader ?? static function ( int $post_id, string $key ): ?array {
			$v = get_post_meta( $post_id, $key, true );
			return is_array( $v ) ? $v : null;
		};
		$this->writer        = $writer ?? static function ( int $post_id, string $key, array $value ): void {
			$ok = update_post_meta( $post_id, $key, $value );
			if ( $ok !== false ) {
				return;
			}
			// update_post_meta returns false on real failure AND on no-op (value unchanged).
			// Distinguish by reading back: if stored value matches, treat as success.
			$current = get_post_meta( $post_id, $key, true );
			if ( is_array( $current ) && $current === $value ) {
				return;
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \RuntimeException( sprintf( 'update_post_meta failed for post %d, key %s', $post_id, $key ) );
		};
		$this->deleter       = $deleter ?? static function ( int $post_id, string $key ): void {
			delete_post_meta( $post_id, $key );
		};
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
		return 'fallback';
	}

	public function supports_schema( string $type ): bool {
		return in_array( $type, self::SUPPORTED, true );
	}

	public function rendered_natively(): bool {
		return false;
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
	 * Renders all schemas for a post as <script type="application/ld+json">
	 * tags. Intended for wp_head priority 10. Idempotent within a request.
	 */
	public function render_for_post( int $post_id ): void {
		if ( isset( $this->rendered_posts[ $post_id ] ) ) {
			return;
		}
		$this->rendered_posts[ $post_id ] = true;

		foreach ( $this->list_schemas( $post_id ) as $type => $payload ) {
			$envelope = array_merge(
				array(
					'@context' => 'https://schema.org',
					'@type'    => $type,
				),
				$payload
			);
			// Escape `<`, `>`, `&` so a `</script>` substring in any string field
			// cannot break out of the LD+JSON block (XSS via post title or AI text).
			$json = wp_json_encode( $envelope, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( $json === false ) {
				continue;
			}
			echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	private function assert_supported( string $type ): void {
		if ( ! $this->supports_schema( $type ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \InvalidArgumentException( sprintf( 'unsupported schema type: %s', $type ) );
		}
	}
}
