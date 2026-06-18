<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Adapters;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\Seo_Schema_Adapter;
use SeoAgent\Adapters\Yoast_Schema_Adapter;

final class YoastSchemaAdapterTest extends TestCase {

	use SchemaAdapterContractTrait;

	/** @var array<string,array<string,mixed>> */
	private array $store = array();

	protected function setUp(): void {
		$this->store = array();
	}

	protected function makeAdapter(): Seo_Schema_Adapter {
		$store =& $this->store;
		return new Yoast_Schema_Adapter(
			reader:  static function ( int $id, string $k ) use ( &$store ): ?array {
				return $store[ "{$id}:{$k}" ] ?? null;
			},
			writer:  static function ( int $id, string $k, array $v ) use ( &$store ): void {
				$store[ "{$id}:{$k}" ] = $v;
			},
			deleter: static function ( int $id, string $k ) use ( &$store ): void {
				unset( $store[ "{$id}:{$k}" ] );
			},
			keys_for_post: static function ( int $post_id ) use ( &$store ): array {
				$prefix = "{$post_id}:_seoagent_yoast_schema_";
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

	public function test_name_is_yoast(): void {
		$this->assertSame( 'yoast', $this->makeAdapter()->name() );
	}

	public function test_rendered_natively_true(): void {
		$this->assertTrue( $this->makeAdapter()->rendered_natively() );
	}

	public function test_filter_graph_appends_our_nodes(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 60, 'FAQPage', $this->requiredFieldsFor( 'FAQPage' ) );

		// wpseo_schema_graph passes the final graph as an array of PLAIN arrays.
		$graph  = array( array( '@type' => 'WebPage' ) );
		$result = $adapter->filter_graph( $graph, 60 );

		$this->assertCount( 2, $result );
		$last = end( $result );
		$this->assertIsArray( $last );
		$this->assertSame( 'FAQPage', $last['@type'] ?? null );
		$this->assertSame( 'https://schema.org', $last['@context'] ?? null );
	}

	public function test_filter_graph_is_passthrough_when_no_schema_stored(): void {
		$graph = array( array( '@type' => 'WebPage' ) );
		$this->assertSame( $graph, $this->makeAdapter()->filter_graph( $graph, 999 ) );
	}
}
