<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Adapters;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\Adapter_Factory;
use SeoAgent\Adapters\AIOSEO_Schema_Adapter;
use SeoAgent\Adapters\Fallback_Schema_Adapter;
use SeoAgent\Adapters\Rank_Math_Schema_Adapter;
use SeoAgent\Adapters\SEOPress_Schema_Adapter;
use SeoAgent\Adapters\Yoast_Schema_Adapter;

final class AdapterFactorySchemaTest extends TestCase {

	public function test_by_name_schema_returns_named_adapter(): void {
		$this->assertInstanceOf( Rank_Math_Schema_Adapter::class, Adapter_Factory::by_name_schema( 'rank-math' ) );
		$this->assertInstanceOf( Yoast_Schema_Adapter::class, Adapter_Factory::by_name_schema( 'yoast' ) );
		$this->assertInstanceOf( AIOSEO_Schema_Adapter::class, Adapter_Factory::by_name_schema( 'aioseo' ) );
		$this->assertInstanceOf( SEOPress_Schema_Adapter::class, Adapter_Factory::by_name_schema( 'seopress' ) );
		$this->assertInstanceOf( Fallback_Schema_Adapter::class, Adapter_Factory::by_name_schema( 'fallback' ) );
	}

	public function test_by_name_schema_returns_null_for_unknown(): void {
		$this->assertNull( Adapter_Factory::by_name_schema( 'unknown-plugin' ) );
		$this->assertNull( Adapter_Factory::by_name_schema( '' ) );
	}

	public function test_effective_schema_provider_keeps_native_renderers(): void {
		$this->assertSame( 'rank-math', Adapter_Factory::effective_schema_provider( array( 'rank-math', 'yoast' ) ) );
		$this->assertSame( 'yoast', Adapter_Factory::effective_schema_provider( array( 'yoast' ) ) );
	}

	public function test_effective_schema_provider_falls_back_for_non_native(): void {
		// AIOSEO no longer renders natively (Pro-only / unverified format) -> route to fallback.
		$this->assertSame( 'fallback', Adapter_Factory::effective_schema_provider( array( 'aioseo' ) ) );
		// SEOPress free has no per-post manual-schema renderer -> route to fallback.
		$this->assertSame( 'fallback', Adapter_Factory::effective_schema_provider( array( 'seopress' ) ) );
		// Nothing detected -> fallback.
		$this->assertSame( 'fallback', Adapter_Factory::effective_schema_provider( array() ) );
		// A non-native primary is bypassed even when later entries would render.
		$this->assertSame( 'fallback', Adapter_Factory::effective_schema_provider( array( 'aioseo', 'rank-math' ) ) );
	}
}
