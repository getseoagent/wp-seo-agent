<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Adapters;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\AIOSEO_Schema_Adapter;
use SeoAgent\Adapters\Seo_Schema_Adapter;

final class AIOSEOSchemaAdapterTest extends TestCase {

	use SchemaAdapterContractTrait;

	/** @var array<string,array<string,mixed>> Keyed by "{post_id}:{schema_type}" */
	private array $table = array();

	protected function setUp(): void {
		$this->table = array();
	}

	protected function makeAdapter(): Seo_Schema_Adapter {
		$table =& $this->table;
		return new AIOSEO_Schema_Adapter(
			query_one:   static function ( int $post_id, string $type ) use ( &$table ): ?array {
				return $table[ "{$post_id}:{$type}" ] ?? null;
			},
			query_types: static function ( int $post_id ) use ( &$table ): array {
				$types = array();
				foreach ( $table as $k => $_ ) {
					[ $pid, $t ] = explode( ':', $k, 2 );
					if ( (int) $pid === $post_id ) {
						$types[] = $t;
					}
				}
				return $types;
			},
			upsert:      static function ( int $post_id, string $type, array $row ) use ( &$table ): void {
				$table[ "{$post_id}:{$type}" ] = $row;
			},
			delete:      static function ( int $post_id, string $type ) use ( &$table ): void {
				unset( $table[ "{$post_id}:{$type}" ] );
			},
		);
	}

	public function test_name_is_aioseo(): void {
		$this->assertSame( 'aioseo', $this->makeAdapter()->name() );
	}

	public function test_rendered_natively_false_until_pro(): void {
		// AIOSEO custom-schema render is Pro-only and the native storage format
		// is unverified; v1.2.0 routes AIOSEO schema through the Fallback adapter.
		$this->assertFalse( $this->makeAdapter()->rendered_natively() );
	}

	public function test_upsert_replaces_existing_row(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 70, 'Article', $this->requiredFieldsFor( 'Article' ) );
		$adapter->set_schema(
			70,
			'Article',
			array_merge(
				$this->requiredFieldsFor( 'Article' ),
				array( 'headline' => 'Updated headline' )
			)
		);

		$read = $adapter->get_schema( 70, 'Article' );
		$this->assertSame( 'Updated headline', $read['headline'] );
		$this->assertCount(
			1,
			array_filter(
				array_keys( $this->table ),
				static fn ( string $k ): bool => str_starts_with( $k, '70:Article' )
			)
		);
	}

	public function test_stored_row_has_aioseo_columns(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 80, 'HowTo', $this->requiredFieldsFor( 'HowTo' ) );

		$row = $this->table['80:HowTo'];
		$this->assertSame( 80, $row['post_id'] );
		$this->assertSame( 'HowTo', $row['schema_type'] );
		$this->assertIsString( $row['schema_json'] );
		$decoded = json_decode( $row['schema_json'], true );
		$this->assertSame( 'Deploy Next.js', $decoded['name'] );
	}
}
