<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Adapters;

use SeoAgent\Adapters\Seo_Schema_Adapter;

/**
 * Shared contract assertions for Seo_Schema_Adapter implementations.
 *
 * Each concrete adapter test class:
 *  - extends PHPUnit\Framework\TestCase
 *  - uses this trait
 *  - implements makeAdapter(): Seo_Schema_Adapter that returns a fresh
 *    instance with in-memory closure DI (no real WP function calls).
 *
 * Round-trip equality is enforced ONLY on Google's required-fields subset
 * for the given type — adapters with lossy provider formats (RankMath,
 * AIOSEO) may drop non-required keys.
 */
trait SchemaAdapterContractTrait {

	abstract protected function makeAdapter(): Seo_Schema_Adapter;

	/** @return array<string,array<string,mixed>> */
	protected function requiredFieldsFor( string $type ): array {
		return match ( $type ) {
			'Article'  => [
				'headline'      => 'Top 10 React tools',
				'image'         => 'https://example.com/img.jpg',
				'datePublished' => '2026-05-24',
				'author'        => [ 'name' => 'Alice' ],
			],
			'FAQPage'  => [
				'mainEntity' => [
					[ 'name' => 'Q1', 'acceptedAnswer' => [ 'text' => 'A1' ] ],
					[ 'name' => 'Q2', 'acceptedAnswer' => [ 'text' => 'A2' ] ],
				],
			],
			'HowTo'    => [
				'name' => 'Deploy Next.js',
				'step' => [
					[ 'name' => 'Step 1', 'text' => 'Install' ],
					[ 'name' => 'Step 2', 'text' => 'Build' ],
					[ 'name' => 'Step 3', 'text' => 'Deploy' ],
				],
			],
		};
	}

	/** @return array<string,array{string}> */
	public static function provideTypes(): array {
		return [
			'Article' => [ 'Article' ],
			'FAQPage' => [ 'FAQPage' ],
			'HowTo'   => [ 'HowTo' ],
		];
	}

	/**
	 * @dataProvider provideTypes
	 */
	public function test_round_trip_required_fields( string $type ): void {
		$adapter = $this->makeAdapter();
		$payload = $this->requiredFieldsFor( $type );

		$adapter->set_schema( 42, $type, $payload );
		$read = $adapter->get_schema( 42, $type );

		$this->assertIsArray( $read );
		foreach ( $payload as $key => $expected ) {
			$this->assertArrayHasKey( $key, $read, "missing required key {$key} after round-trip" );
			$this->assertEquals( $expected, $read[ $key ], "lossy round-trip on required key {$key}" );
		}
	}

	public function test_list_schemas_returns_all_set_types(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 7, 'Article', $this->requiredFieldsFor( 'Article' ) );
		$adapter->set_schema( 7, 'FAQPage', $this->requiredFieldsFor( 'FAQPage' ) );

		$list = $adapter->list_schemas( 7 );

		$this->assertCount( 2, $list );
		$this->assertArrayHasKey( 'Article', $list );
		$this->assertArrayHasKey( 'FAQPage', $list );
	}

	public function test_has_any_schema_reflects_state(): void {
		$adapter = $this->makeAdapter();
		$this->assertFalse( $adapter->has_any_schema( 11 ) );
		$adapter->set_schema( 11, 'Article', $this->requiredFieldsFor( 'Article' ) );
		$this->assertTrue( $adapter->has_any_schema( 11 ) );
	}

	public function test_remove_schema_clears_slot(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 19, 'HowTo', $this->requiredFieldsFor( 'HowTo' ) );
		$this->assertNotNull( $adapter->get_schema( 19, 'HowTo' ) );

		$adapter->remove_schema( 19, 'HowTo' );

		$this->assertNull( $adapter->get_schema( 19, 'HowTo' ) );
		$this->assertFalse( $adapter->has_any_schema( 19 ) );
	}

	public function test_supports_schema_rejects_unknown_types(): void {
		$adapter = $this->makeAdapter();
		$this->assertTrue( $adapter->supports_schema( 'Article' ) );
		$this->assertTrue( $adapter->supports_schema( 'FAQPage' ) );
		$this->assertTrue( $adapter->supports_schema( 'HowTo' ) );
		$this->assertFalse( $adapter->supports_schema( 'Recipe' ) );
		$this->assertFalse( $adapter->supports_schema( '' ) );
	}

	public function test_set_schema_rejects_unsupported_type(): void {
		$adapter = $this->makeAdapter();
		$this->expectException( \InvalidArgumentException::class );
		$adapter->set_schema( 1, 'Recipe', [ 'name' => 'Pie' ] );
	}

	public function test_name_is_non_empty_string(): void {
		$adapter = $this->makeAdapter();
		$this->assertNotEmpty( $adapter->name() );
	}
}
