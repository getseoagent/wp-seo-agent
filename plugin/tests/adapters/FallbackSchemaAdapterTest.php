<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Adapters;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\Fallback_Schema_Adapter;
use SeoAgent\Adapters\Seo_Schema_Adapter;

final class FallbackSchemaAdapterTest extends TestCase {

	use SchemaAdapterContractTrait;

	/** @var array<string,array<string,mixed>> */
	private array $store = [];

	protected function setUp(): void {
		$this->store = [];
	}

	protected function makeAdapter(): Seo_Schema_Adapter {
		$store =& $this->store;
		return new Fallback_Schema_Adapter(
			reader:  static function ( int $post_id, string $key ) use ( &$store ): ?array {
				return $store[ "{$post_id}:{$key}" ] ?? null;
			},
			writer:  static function ( int $post_id, string $key, array $value ) use ( &$store ): void {
				$store[ "{$post_id}:{$key}" ] = $value;
			},
			deleter: static function ( int $post_id, string $key ) use ( &$store ): void {
				unset( $store[ "{$post_id}:{$key}" ] );
			},
			keys_for_post: static function ( int $post_id ) use ( &$store ): array {
				$prefix = "{$post_id}:_seoagent_schema_";
				$result = [];
				foreach ( $store as $k => $_v ) {
					if ( str_starts_with( $k, $prefix ) ) {
						$result[] = substr( $k, strlen( $prefix ) );
					}
				}
				return $result;
			},
		);
	}

	public function test_rendered_natively_false_for_fallback(): void {
		$this->assertFalse( $this->makeAdapter()->rendered_natively() );
	}

	public function test_render_wp_head_emits_single_script(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 100, 'Article', $this->requiredFieldsFor( 'Article' ) );

		ob_start();
		$adapter->render_for_post( 100 );
		$out = ob_get_clean();

		$this->assertStringContainsString( '<script type="application/ld+json">', $out );
		$this->assertEquals( 1, substr_count( $out, '<script type="application/ld+json">' ) );
		// JSON_UNESCAPED_SLASHES leaves URLs readable.
		$this->assertStringContainsString( '"@context":"https://schema.org"', $out );
		$this->assertStringContainsString( '"@type":"Article"', $out );
	}

	public function test_render_escapes_script_break_attempts_in_string_fields(): void {
		// Critical: without JSON_HEX_TAG/JSON_HEX_AMP, a `</script>` substring in
		// any string field would break out of the LD+JSON block — XSS via post
		// title or AI-generated text.
		$adapter = $this->makeAdapter();
		$payload = array_merge(
			$this->requiredFieldsFor( 'Article' ),
			array( 'headline' => 'Hello</script><svg onload=alert(1)>World' )
		);
		$adapter->set_schema( 100, 'Article', $payload );

		ob_start();
		$adapter->render_for_post( 100 );
		$out = ob_get_clean();

		// Exactly one open and one close — no extra `</script>` from the payload.
		$this->assertEquals( 1, substr_count( $out, '<script type="application/ld+json">' ) );
		$this->assertEquals( 1, substr_count( $out, '</script>' ) );
		// Literal `<`/`>` must not appear inside the LD+JSON block.
		$open  = strpos( $out, '<script type="application/ld+json">' ) + strlen( '<script type="application/ld+json">' );
		$close = strrpos( $out, '</script>' );
		$inner = substr( $out, $open, $close - $open );
		$this->assertStringNotContainsString( '<', $inner, 'LD+JSON inner must not contain literal `<`' );
		$this->assertStringNotContainsString( '>', $inner, 'LD+JSON inner must not contain literal `>`' );
		// The escaped headline still round-trips via JSON decoding.
		$decoded = json_decode( $inner, true );
		$this->assertIsArray( $decoded );
		$this->assertSame( $payload['headline'], $decoded['headline'] );
	}

	public function test_render_emits_one_script_per_type(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 100, 'Article', $this->requiredFieldsFor( 'Article' ) );
		$adapter->set_schema( 100, 'FAQPage', $this->requiredFieldsFor( 'FAQPage' ) );

		ob_start();
		$adapter->render_for_post( 100 );
		$out = ob_get_clean();

		$this->assertEquals( 2, substr_count( $out, '<script type="application/ld+json">' ) );
	}

	public function test_render_emits_nothing_when_post_has_no_schema(): void {
		ob_start();
		$this->makeAdapter()->render_for_post( 999 );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_render_idempotent_on_double_call_within_same_request(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema( 100, 'Article', $this->requiredFieldsFor( 'Article' ) );

		ob_start();
		$adapter->render_for_post( 100 );
		$adapter->render_for_post( 100 );
		$out = ob_get_clean();

		$this->assertEquals( 1, substr_count( $out, '<script type="application/ld+json">' ) );
	}

	public function test_set_schema_idempotent_when_value_unchanged_default_writer(): void {
		// Regression for: update_post_meta returns false both on real failure
		// and on no-op (value unchanged). The default writer used to throw
		// RuntimeException in both cases, surfacing as HTTP 500 on re-apply
		// of the same payload. Hit by smoke 2026-05-25.
		$GLOBALS['_postmeta_store'] = [];
		$adapter = new Fallback_Schema_Adapter();
		$payload = $this->requiredFieldsFor( 'Article' );

		$adapter->set_schema( 100, 'Article', $payload );
		$adapter->set_schema( 100, 'Article', $payload ); // identical — no-op

		$this->assertSame( $payload, $GLOBALS['_postmeta_store'][100]['_seoagent_schema_Article'] );
	}
}
