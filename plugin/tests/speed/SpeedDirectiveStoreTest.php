<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Speed\Speed_Directive_Store;
use SeoAgent\Options;

final class SpeedDirectiveStoreTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_options_store'] = array();
	}

	public function test_get_returns_null_for_absent_path(): void {
		$s = new Speed_Directive_Store();
		$this->assertNull( $s->get( 'global/preconnect' ) );
	}

	public function test_merge_list_dedupes_and_persists(): void {
		$s      = new Speed_Directive_Store();
		$before = $s->merge_list( 'global/preconnect', array( 'https://a', 'https://b' ) );
		$this->assertNull( $before );
		$before2 = $s->merge_list( 'global/preconnect', array( 'https://b', 'https://c' ) );
		$this->assertSame( array( 'https://a', 'https://b' ), $before2 );
		$this->assertSame( array( 'https://a', 'https://b', 'https://c' ), $s->get( 'global/preconnect' ) );
		// persisted as JSON in the option
		$this->assertNotEmpty( get_option( Options::HEAD_DIRECTIVES ) );
	}

	public function test_set_flag_and_restore(): void {
		$s      = new Speed_Directive_Store();
		$before = $s->set( 'global/flags/disable_emoji', true );
		$this->assertNull( $before );
		$this->assertTrue( $s->get( 'global/flags/disable_emoji' ) );
		// restore to null removes the key
		$s->restore( 'global/flags/disable_emoji', null );
		$this->assertNull( $s->get( 'global/flags/disable_emoji' ) );
	}
}
