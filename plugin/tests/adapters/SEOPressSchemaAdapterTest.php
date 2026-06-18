<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Adapters;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\Seo_Schema_Adapter;
use SeoAgent\Adapters\SEOPress_Schema_Adapter;

final class SEOPressSchemaAdapterTest extends TestCase {

	use SchemaAdapterContractTrait;

	/** @var array<int,array<int,array<string,mixed>>> Keyed by post_id, value = array of entries */
	private array $store = array();

	protected function setUp(): void {
		$this->store = array();
	}

	protected function makeAdapter(): Seo_Schema_Adapter {
		$store =& $this->store;
		return new SEOPress_Schema_Adapter(
			reader: static function ( int $post_id ) use ( &$store ): array {
				return $store[ $post_id ] ?? array();
			},
			writer: static function ( int $post_id, array $entries ) use ( &$store ): void {
				if ( empty( $entries ) ) {
					unset( $store[ $post_id ] );
				} else {
					$store[ $post_id ] = $entries;
				}
			},
		);
	}

	public function test_name_is_seopress(): void {
		$this->assertSame( 'seopress', $this->makeAdapter()->name() );
	}

	public function test_rendered_natively_false_until_pro(): void {
		// SEOPress free has no per-post manual-schema renderer; route to Fallback.
		$this->assertFalse( $this->makeAdapter()->rendered_natively() );
	}

	public function test_existing_user_entries_preserved_on_set(): void {
		$this->store[90] = array(
			array(
				'id'            => 'user_added_recipe_1',
				'manual_schema' => '{"@type":"Recipe"}',
			),
		);
		$adapter         = $this->makeAdapter();
		$adapter->set_schema( 90, 'Article', $this->requiredFieldsFor( 'Article' ) );

		$entries = $this->store[90];
		$this->assertCount( 2, $entries );
		$this->assertSame( 'user_added_recipe_1', $entries[0]['id'] );
		$this->assertSame( '_seoagent_Article', $entries[1]['id'] );
	}

	public function test_remove_schema_only_drops_our_entry(): void {
		$this->store[91] = array(
			array(
				'id'            => 'user_recipe',
				'manual_schema' => '{"@type":"Recipe"}',
			),
		);
		$adapter         = $this->makeAdapter();
		$adapter->set_schema( 91, 'Article', $this->requiredFieldsFor( 'Article' ) );
		$adapter->remove_schema( 91, 'Article' );

		$entries = $this->store[91];
		$this->assertCount( 1, $entries );
		$this->assertSame( 'user_recipe', $entries[0]['id'] );
	}
}
