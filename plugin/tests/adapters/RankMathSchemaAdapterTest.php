<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Adapters;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\Rank_Math_Schema_Adapter;
use SeoAgent\Adapters\Seo_Schema_Adapter;

final class RankMathSchemaAdapterTest extends TestCase {

	use SchemaAdapterContractTrait;

	/** @var array<string,mixed> */
	private array $store = array();

	protected function setUp(): void {
		$this->store = array();
	}

	protected function makeAdapter(): Seo_Schema_Adapter {
		$store =& $this->store;
		return new Rank_Math_Schema_Adapter(
			reader:  static function ( int $post_id, string $key ) use ( &$store ): mixed {
				return $store[ "{$post_id}:{$key}" ] ?? null;
			},
			writer:  static function ( int $post_id, string $key, mixed $value ) use ( &$store ): void {
				$store[ "{$post_id}:{$key}" ] = $value;
			},
			deleter: static function ( int $post_id, string $key ) use ( &$store ): void {
				unset( $store[ "{$post_id}:{$key}" ] );
			},
			keys_for_post: static function ( int $post_id ) use ( &$store ): array {
				$prefix = "{$post_id}:rank_math_schema_";
				$keys   = array();
				foreach ( $store as $k => $_v ) {
					if ( str_starts_with( $k, $prefix ) ) {
						$keys[] = substr( $k, strlen( $prefix ) );
					}
				}
				return $keys;
			},
		);
	}

	public function test_rendered_natively_true_for_rank_math(): void {
		$this->assertTrue( $this->makeAdapter()->rendered_natively() );
	}

	public function test_stored_shape_has_rank_math_metadata_envelope(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 50, 'FAQPage', $this->requiredFieldsFor( 'FAQPage' ) );

		$raw = $this->store['50:rank_math_schema_FAQPage'];
		$this->assertIsArray( $raw );
		$this->assertArrayHasKey( 'metadata', $raw );
		// RankMath saved-schema templates carry metadata.type === 'template'
		// (the literal string), NOT the schema type — the schema type lives in
		// the top-level @type. metadata.type === 'custom' would flip isCustom.
		$this->assertSame( 'template', $raw['metadata']['type'] ?? null );
		$this->assertSame( 'FAQPage', $raw['metadata']['title'] ?? null );
		$this->assertArrayHasKey( 'mainEntity', $raw );
	}

	public function test_stored_shape_has_top_level_type_for_rendering(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 51, 'Article', $this->requiredFieldsFor( 'Article' ) );

		$raw = $this->store['51:rank_math_schema_Article'];
		// RankMath's JsonLD reader (class-jsonld.php) keys every entity off a
		// top-level @type; without it the schema is dropped from the @graph and
		// never rendered. This is the plan-19 #6 render bug.
		$this->assertSame( 'Article', $raw['@type'] ?? null );
		$this->assertSame( 'template', $raw['metadata']['type'] ?? null );
		$this->assertNotEmpty( $raw['metadata']['isPrimary'] ?? null );
		// No shortcode: it is admin/inline-shortcode-only (never read by the
		// @graph render) and a uniqid() would make set_schema non-idempotent.
		$this->assertArrayNotHasKey( 'shortcode', $raw['metadata'] );
	}

	public function test_get_schema_strips_rank_math_envelope_keys(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 52, 'Article', $this->requiredFieldsFor( 'Article' ) );

		$read = $adapter->get_schema( 52, 'Article' );
		$this->assertIsArray( $read );
		$this->assertArrayNotHasKey( 'metadata', $read );
		$this->assertArrayNotHasKey( '@type', $read );
		$this->assertSame( 'Top 10 React tools', $read['headline'] ?? null );
	}

	public function test_name_is_rank_math(): void {
		$this->assertSame( 'rank-math', $this->makeAdapter()->name() );
	}
}
