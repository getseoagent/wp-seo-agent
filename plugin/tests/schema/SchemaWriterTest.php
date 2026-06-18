<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Schema;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\Fallback_Schema_Adapter;
use SeoAgent\Adapters\Seo_Schema_Adapter;
use SeoAgent\Schema\Schema_Writer;

final class SchemaWriterTest extends TestCase {

	/** @var array<string,array<string,mixed>> */
	private array $store = array();

	/** @var array<int,array<string,mixed>> */
	private array $history_rows = array();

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

	private function makeWriter(): Schema_Writer {
		$history =& $this->history_rows;
		return new Schema_Writer(
			adapter_resolver: fn ( string $name ): Seo_Schema_Adapter => $this->makeAdapter(),
			history_inserter: static function ( array $row ) use ( &$history ): int {
				$history[] = $row + array( 'insert_id' => count( $history ) + 1 );
				return 1;
			},
			insert_id_getter: static function () use ( &$history ): int {
				return count( $history );
			},
		);
	}

	public function test_apply_writes_via_adapter_and_records_history(): void {
		$writer  = $this->makeWriter();
		$payload = array(
			'headline'      => 'h',
			'image'         => 'i',
			'datePublished' => 'd',
			'author'        => array( 'name' => 'a' ),
		);

		$result = $writer->apply(
			provider: 'fallback',
			post_id:  42,
			type:     'Article',
			jsonld:   $payload,
			overwrite_existing: false,
			job_id:   'job-uuid-1',
			user_id:  7,
		);

		$this->assertSame( 'applied', $result['status'] );
		$this->assertSame( 1, $result['history_id'] );
		$this->assertSame( 'fallback', $result['adapter'] );
		$this->assertCount( 1, $this->history_rows );
		$row = $this->history_rows[0];
		$this->assertSame( 'schema', $row['target_type'] );
		$this->assertSame( 'fallback:42:Article', $row['target_key'] );
		$this->assertSame( 'job-uuid-1', $row['job_id'] );
		$this->assertSame( 'schema:Article', $row['field'] );
		$this->assertSame( 'applied', $row['status'] );
		$this->assertNull( $row['reason'] );
		$this->assertSame( 7, $row['user_id'] );
		$this->assertNull( $row['before_value'] );
		$decoded = json_decode( (string) $row['after_value'], true );
		$this->assertEquals( $payload, $decoded );
	}

	public function test_apply_history_row_includes_all_not_null_columns(): void {
		// Regression: NOT NULL columns job_id, field, status on seoagent_history.
		// Production wpdb->insert silently fails if any are missing; tests catch it
		// because the inserter stub asserts the keys are present.
		$required = array( 'target_type', 'target_key', 'post_id', 'job_id', 'field', 'status', 'before_value', 'after_value', 'reason', 'user_id' );

		$writer = $this->makeWriter();
		$writer->apply(
			provider: 'fallback',
			post_id:  1,
			type:     'Article',
			jsonld:   array( 'headline' => 'h', 'image' => 'i', 'datePublished' => 'd', 'author' => array( 'name' => 'a' ) ),
			overwrite_existing: false,
			job_id:   'job-uuid-2',
			user_id:  0,
		);

		$row = $this->history_rows[0];
		foreach ( $required as $col ) {
			$this->assertArrayHasKey( $col, $row, "history row missing required column: {$col}" );
		}
	}

	public function test_apply_skips_when_exists_and_overwrite_false(): void {
		$payload                                       = array(
			'headline'      => 'old',
			'image'         => 'i',
			'datePublished' => 'd',
			'author'        => array( 'name' => 'a' ),
		);
		$this->store['42:_seoagent_schema_Article'] = $payload;

		$writer = $this->makeWriter();
		$result = $writer->apply(
			provider: 'fallback',
			post_id:  42,
			type:     'Article',
			jsonld:   array_merge( $payload, array( 'headline' => 'new' ) ),
			overwrite_existing: false,
			job_id:   'job-uuid-3',
			user_id:  0,
		);

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertSame( 'exists', $result['reason'] );
		$this->assertCount( 0, $this->history_rows );
		$this->assertSame( 'old', $this->store['42:_seoagent_schema_Article']['headline'] );
	}

	public function test_apply_overwrites_when_flag_true_with_before_captured(): void {
		$old                                          = array(
			'headline'      => 'old',
			'image'         => 'i',
			'datePublished' => 'd',
			'author'        => array( 'name' => 'a' ),
		);
		$this->store['42:_seoagent_schema_Article'] = $old;

		$writer = $this->makeWriter();
		$result = $writer->apply(
			provider: 'fallback',
			post_id:  42,
			type:     'Article',
			jsonld:   array_merge( $old, array( 'headline' => 'new' ) ),
			overwrite_existing: true,
			job_id:   'job-uuid-4',
			user_id:  0,
		);

		$this->assertSame( 'applied', $result['status'] );
		$decoded_before = json_decode( (string) $this->history_rows[0]['before_value'], true );
		$decoded_after  = json_decode( (string) $this->history_rows[0]['after_value'], true );
		$this->assertEquals( $old, $decoded_before );
		$this->assertSame( 'new', $decoded_after['headline'] );
		$this->assertSame( 'new', $this->store['42:_seoagent_schema_Article']['headline'] );
	}

	public function test_apply_throws_when_unsupported_type(): void {
		$writer = $this->makeWriter();
		$this->expectException( \InvalidArgumentException::class );
		$writer->apply(
			provider: 'fallback',
			post_id:  42,
			type:     'Recipe',
			jsonld:   array( 'name' => 'Pie' ),
			overwrite_existing: false,
			job_id:   'job-uuid-5',
			user_id:  0,
		);
	}

	public function test_apply_returns_skipped_when_adapter_resolver_returns_null(): void {
		$writer = new Schema_Writer(
			adapter_resolver: static fn ( string $name ): ?Seo_Schema_Adapter => null,
			history_inserter: static fn ( array $row ): int => 0,
			insert_id_getter: static fn (): int => 0,
		);
		$result = $writer->apply(
			provider: 'unknown',
			post_id:  42,
			type:     'Article',
			jsonld:   array(),
			overwrite_existing: false,
			job_id:   'job-uuid-6',
			user_id:  0,
		);
		$this->assertSame( 'skipped', $result['status'] );
		$this->assertSame( 'provider_unavailable', $result['reason'] );
	}
}
