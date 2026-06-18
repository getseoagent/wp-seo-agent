<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Fix_Store;

final class HreflangFixStoreTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_options_store'] = array();
	}

	public function test_add_is_idempotent_and_get_returns_links(): void {
		$s = new Hreflang_Fix_Store();
		$this->assertTrue( $s->add( 12, 'en', 'https://x/en' ) );   // new
		$this->assertFalse( $s->add( 12, 'en', 'https://x/en' ) );  // duplicate → false
		$this->assertTrue( $s->add( 12, 'x-default', 'https://x/en' ) );
		$this->assertSame(
			array(
				array( 'hreflang' => 'en', 'href' => 'https://x/en' ),
				array( 'hreflang' => 'x-default', 'href' => 'https://x/en' ),
			),
			$s->get( 12 )
		);
	}

	public function test_remove_prunes_empty_entry(): void {
		$s = new Hreflang_Fix_Store();
		$s->add( 5, 'fr', 'https://x/fr' );
		$s->remove( 5, 'fr', 'https://x/fr' );
		$this->assertSame( array(), $s->get( 5 ) );
		// option deleted when the whole map empties
		$this->assertSame( '', get_option( \SeoAgent\Options::HREFLANG_FIXES, '' ) );
	}
}
