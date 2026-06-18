<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Schema;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\Fallback_Schema_Adapter;
use SeoAgent\Adapters\Seo_Schema_Adapter;
use SeoAgent\Schema\Schema_Reverter;

final class SchemaReverterTest extends TestCase {

	/** @var array<string,array<string,mixed>> */
	private array $store = array();

	private function makeAdapter(): Seo_Schema_Adapter {
		$store =& $this->store;
		return new Fallback_Schema_Adapter(
			reader:  static function ( int $id, string $k ) use ( &$store ): ?array {
				return $store[ "{$id}:{$k}" ] ?? null;
			},
			writer:  static function ( int $id, string $k, array $v ) use ( &$store ): void {
				$store[ "{$id}:{$k}" ] = $v;
			},
			deleter: static function ( int $id, string $k ) use ( &$store ): void {
				unset( $store[ "{$id}:{$k}" ] );
			},
			keys_for_post: static function ( int $id ) use ( &$store ): array {
				$prefix = "{$id}:_seoagent_schema_";
				$out    = array();
				foreach ( $store as $k => $_ ) {
					if ( str_starts_with( $k, $prefix ) ) {
						$out[] = substr( $k, strlen( $prefix ) );
					}
				}
				return $out;
			},
		);
	}

	private function makeReverter( ?\Closure $resolver_override = null ): Schema_Reverter {
		$default_resolver = fn ( string $name ): ?Seo_Schema_Adapter => $this->makeAdapter();
		return new Schema_Reverter(
			adapter_resolver: $resolver_override ?? $default_resolver,
		);
	}

	/** Build the duck-typed row that History_Store returns. */
	private function makeRow( string $target_key, mixed $before, mixed $after ): object {
		return (object) array(
			'id'           => 1,
			'target_type'  => 'schema',
			'target_key'   => $target_key,
			'before_value' => is_array( $before ) ? wp_json_encode( $before ) : ( $before === null ? null : (string) $before ),
			'after_value'  => is_array( $after ) ? wp_json_encode( $after ) : ( $after === null ? null : (string) $after ),
			'created_at'   => '2026-05-24 12:00:00',
		);
	}

	public function test_target_type_is_schema(): void {
		$this->assertSame( 'schema', $this->makeReverter()->target_type() );
	}

	public function test_revert_restores_before_value(): void {
		$old                                          = array(
			'headline'      => 'old',
			'image'         => 'i',
			'datePublished' => 'd',
			'author'        => array( 'name' => 'a' ),
		);
		$new                                          = array_merge( $old, array( 'headline' => 'new' ) );
		$this->store['42:_seoagent_schema_Article'] = $new;

		$result = $this->makeReverter()->revert( $this->makeRow( 'fallback:42:Article', $old, $new ) );

		$this->assertSame( 'rolled_back', $result['status'] );
		$this->assertSame( 'old', $this->store['42:_seoagent_schema_Article']['headline'] );
		// before_now captures the value the row held at revert time — used by caller
		// to write the counter-history entry. We return the JSON-encoded form (matching
		// what the writer stored).
		$this->assertEquals( wp_json_encode( $new ), $result['before_now'] );
	}

	public function test_revert_removes_schema_when_before_is_null(): void {
		$this->store['42:_seoagent_schema_FAQPage'] = array( 'mainEntity' => array() );
		$row                                          = $this->makeRow( 'fallback:42:FAQPage', null, array( 'mainEntity' => array() ) );

		$result = $this->makeReverter()->revert( $row );

		$this->assertSame( 'rolled_back', $result['status'] );
		$this->assertArrayNotHasKey( '42:_seoagent_schema_FAQPage', $this->store );
	}

	public function test_revert_skips_when_adapter_unavailable(): void {
		$reverter = $this->makeReverter( resolver_override: static fn ( string $name ): ?Seo_Schema_Adapter => null );
		$row      = $this->makeRow( 'yoast:42:Article', null, array() );

		$result = $reverter->revert( $row );

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertStringContainsString( 'adapter_unavailable: yoast', $result['reason'] );
	}

	public function test_revert_skips_on_malformed_target_key(): void {
		$row    = $this->makeRow( 'malformed-no-colons', null, array() );
		$result = $this->makeReverter()->revert( $row );

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertStringContainsString( 'malformed target_key', $result['reason'] );
	}

	public function test_revert_fails_on_adapter_throw(): void {
		$old      = array(
			'headline'      => 'h',
			'image'         => 'i',
			'datePublished' => 'd',
			'author'        => array( 'name' => 'a' ),
		);
		$reverter = $this->makeReverter(
			resolver_override: static function () {
				return new class() implements Seo_Schema_Adapter {
					public function name(): string {
						return 'broken'; }
					public function supports_schema( string $type ): bool {
						return true; }
					public function rendered_natively(): bool {
						return false; }
					public function get_schema( int $i, string $t ): ?array {
						return null; }
					public function list_schemas( int $i ): array {
						return array(); }
					public function has_any_schema( int $i ): bool {
						return false; }
					public function set_schema( int $i, string $t, array $j ): void {
						throw new \RuntimeException( 'storage_error' ); }
					public function remove_schema( int $i, string $t ): void {}
				};
			}
		);

		$result = $reverter->revert( $this->makeRow( 'broken:42:Article', $old, $old ) );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertStringContainsString( 'storage_error', $result['reason'] );
	}

	public function test_before_now_reflects_live_store_not_recorded_after_value(): void {
		// Mid-stream mutation between apply and revert: row's after_value is stale.
		$old = array(
			'headline'      => 'old',
			'image'         => 'i',
			'datePublished' => 'd',
			'author'        => array( 'name' => 'a' ),
		);
		$recorded_after = array_merge( $old, array( 'headline' => 'recorded' ) );
		$live           = array_merge( $old, array( 'headline' => 'mutated-since-apply' ) );

		$this->store['42:_seoagent_schema_Article'] = $live;

		$result = $this->makeReverter()->revert(
			$this->makeRow( 'fallback:42:Article', $old, $recorded_after )
		);

		$this->assertSame( 'rolled_back', $result['status'] );
		$this->assertSame( 'old', $this->store['42:_seoagent_schema_Article']['headline'] );
		$this->assertSame( wp_json_encode( $live ), $result['before_now'] );
	}
}
