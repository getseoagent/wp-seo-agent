<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Fix_Store;
use SeoAgent\Hreflang\Hreflang_Directives;

final class HreflangDirectivesTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_options_store'] = array();
		$GLOBALS['_seoagent_test_cond'] = array();
	}

	public function test_emits_stored_links_for_current_singular_post(): void {
		$store = new Hreflang_Fix_Store();
		$store->add( 7, 'en', 'https://x/en' );
		$store->add( 7, 'x-default', 'https://x/en' );
		$GLOBALS['_seoagent_test_cond']['is_singular'] = true;
		$GLOBALS['_seoagent_test_current_post'] = 7;

		ob_start();
		( new Hreflang_Directives( $store ) )->emit_head();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'rel="alternate"', $html );
		$this->assertStringContainsString( 'hreflang="en"', $html );
		$this->assertStringContainsString( 'hreflang="x-default"', $html );
		$this->assertStringContainsString( 'https://x/en', $html );
	}

	public function test_emits_nothing_when_not_singular(): void {
		$store = new Hreflang_Fix_Store();
		$store->add( 7, 'en', 'https://x/en' );
		$GLOBALS['_seoagent_test_cond']['is_singular'] = false;
		ob_start();
		( new Hreflang_Directives( $store ) )->emit_head();
		$this->assertSame( '', ob_get_clean() );
	}
}
