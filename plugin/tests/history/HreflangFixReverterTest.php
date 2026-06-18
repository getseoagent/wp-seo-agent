<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\History\Hreflang_Fix_Reverter;
use SeoAgent\Hreflang\Hreflang_Fix_Store;

final class HreflangFixReverterTest extends TestCase {
	protected function setUp(): void { $GLOBALS['wp_options_store'] = array(); }

	public function test_target_type(): void {
		$this->assertSame( 'hreflang_fix', ( new Hreflang_Fix_Reverter() )->target_type() );
	}

	public function test_revert_removes_the_added_link(): void {
		$store = new Hreflang_Fix_Store();
		$store->add( 7, 'en', 'https://x/en' );
		$store->add( 7, 'fr', 'https://x/fr' );
		$row = (object) array( 'post_id' => 7, 'after_value' => wp_json_encode( array( 'hreflang' => 'en', 'href' => 'https://x/en' ) ) );
		$res = ( new Hreflang_Fix_Reverter() )->revert( $row );
		$this->assertSame( 'rolled_back', $res['status'] );
		$this->assertSame( array( array( 'hreflang' => 'fr', 'href' => 'https://x/fr' ) ), $store->get( 7 ) );
		$this->assertArrayHasKey( 'before_now', $res );
		$decoded = json_decode( $res['before_now'], true );
		$this->assertContains( array( 'hreflang' => 'en', 'href' => 'https://x/en' ), $decoded );
	}

	public function test_revert_skips_when_post_id_zero(): void {
		$row = (object) array( 'post_id' => 0, 'after_value' => wp_json_encode( array( 'hreflang' => 'en', 'href' => 'https://x/en' ) ) );
		$res = ( new Hreflang_Fix_Reverter() )->revert( $row );
		$this->assertSame( 'skipped', $res['status'] );
		$this->assertNotEmpty( $res['reason'] );
	}
}
