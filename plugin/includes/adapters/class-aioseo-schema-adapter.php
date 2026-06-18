<?php
declare(strict_types=1);

namespace SeoAgent\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-seo-schema-adapter.php';

/**
 * Writes JSON-LD into AIOSEO's {prefix}aioseo_posts_schema table.
 * UNIQUE (post_id, schema_type) — upsert via $wpdb->replace() semantics.
 *
 * Stored row shape (matches AIOSEO's column layout):
 *   post_id     INT
 *   schema_type VARCHAR(64)  e.g. 'Article', 'FAQPage', 'HowTo'
 *   schema_json LONGTEXT     JSON-encoded payload (canonical, no @context/@type)
 *   created     DATETIME
 *   updated     DATETIME
 *
 * AIOSEO's renderer reads this table and emits the JSON-LD inside its
 * own <script type="application/ld+json"> graph.
 */
final class AIOSEO_Schema_Adapter implements Seo_Schema_Adapter {

	private const SUPPORTED = array( 'Article', 'FAQPage', 'HowTo' );

	/** @var \Closure(int,string): ?array<string,mixed> */
	private \Closure $query_one;

	/** @var \Closure(int): list<string> */
	private \Closure $query_types;

	/** @var \Closure(int,string,array<string,mixed>): void */
	private \Closure $upsert;

	/** @var \Closure(int,string): void */
	private \Closure $delete;

	public function __construct(
		?\Closure $query_one = null,
		?\Closure $query_types = null,
		?\Closure $upsert = null,
		?\Closure $delete = null
	) {
		$wpdb = $GLOBALS['wpdb'] ?? null;

		$this->query_one   = $query_one ?? static function ( int $post_id, string $type ) use ( $wpdb ): ?array {
			if ( ! is_object( $wpdb ) ) {
				return null;
			}
			$table = $wpdb->prefix . 'aioseo_posts_schema';
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table built from $wpdb->prefix + literal name, no user input.
			$row = $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE post_id = %d AND schema_type = %s", $post_id, $type ),
				ARRAY_A
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return is_array( $row ) ? $row : null;
		};
		$this->query_types = $query_types ?? static function ( int $post_id ) use ( $wpdb ): array {
			if ( ! is_object( $wpdb ) ) {
				return array();
			}
			$table = $wpdb->prefix . 'aioseo_posts_schema';
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table built from $wpdb->prefix + literal name, no user input.
			$rows = $wpdb->get_col(
				$wpdb->prepare( "SELECT schema_type FROM {$table} WHERE post_id = %d", $post_id )
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return is_array( $rows ) ? array_values( $rows ) : array();
		};
		$this->upsert      = $upsert ?? static function ( int $post_id, string $type, array $row ) use ( $wpdb ): void {
			if ( ! is_object( $wpdb ) ) {
				return;
			}
			$table = $wpdb->prefix . 'aioseo_posts_schema';
			$ok    = $wpdb->replace( $table, $row, array( '%d', '%s', '%s', '%s', '%s' ) );
			if ( $ok === false ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
				throw new \RuntimeException( sprintf( 'wpdb->replace failed for post %d / type %s', $post_id, $type ) );
			}
		};
		$this->delete      = $delete ?? static function ( int $post_id, string $type ) use ( $wpdb ): void {
			if ( ! is_object( $wpdb ) ) {
				return;
			}
			$table = $wpdb->prefix . 'aioseo_posts_schema';
			$wpdb->delete(
				$table,
				array(
					'post_id'     => $post_id,
					'schema_type' => $type,
				),
				array( '%d', '%s' )
			);
		};
	}

	public function name(): string {
		return 'aioseo';
	}

	public function rendered_natively(): bool {
		// AIOSEO stores schema in the aioseo_posts.schema JSON column (graphs[]),
		// and rendering injected custom graphs is a Pro-only feature whose native
		// format we cannot yet verify against source. Until a Pro-native writer
		// lands, report false so the caller routes AIOSEO schema through the
		// Fallback adapter (own <script type="application/ld+json"> on wp_head).
		return false;
	}

	public function supports_schema( string $type ): bool {
		return in_array( $type, self::SUPPORTED, true );
	}

	public function get_schema( int $post_id, string $type ): ?array {
		$this->assert_supported( $type );
		$row = ( $this->query_one )( $post_id, $type );
		if ( ! is_array( $row ) || ! isset( $row['schema_json'] ) ) {
			return null;
		}
		$decoded = json_decode( (string) $row['schema_json'], true );
		return is_array( $decoded ) ? $decoded : null;
	}

	public function list_schemas( int $post_id ): array {
		$out = array();
		foreach ( ( $this->query_types )( $post_id ) as $type ) {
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
		return ! empty( ( $this->query_types )( $post_id ) );
	}

	public function set_schema( int $post_id, string $type, array $jsonld ): void {
		$this->assert_supported( $type );
		$now = current_time( 'mysql' );
		( $this->upsert )(
			$post_id,
			$type,
			array(
				'post_id'     => $post_id,
				'schema_type' => $type,
				'schema_json' => (string) wp_json_encode( $jsonld, JSON_UNESCAPED_SLASHES ),
				'created'     => $now,
				'updated'     => $now,
			)
		);
	}

	public function remove_schema( int $post_id, string $type ): void {
		$this->assert_supported( $type );
		( $this->delete )( $post_id, $type );
	}

	private function assert_supported( string $type ): void {
		if ( ! $this->supports_schema( $type ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \InvalidArgumentException( sprintf( 'unsupported schema type: %s', $type ) );
		}
	}
}
