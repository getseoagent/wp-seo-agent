<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\History\Speed_Directive_Reverter;
use SeoAgent\Speed\Speed_Directive_Store;

final class SpeedDirectiveReverterTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_options_store'] = array();
	}

	public function test_target_type(): void {
		$this->assertSame( 'speed_directive', ( new Speed_Directive_Reverter() )->target_type() );
	}

	public function test_revert_restores_previous_list(): void {
		$store = new Speed_Directive_Store();
		$store->merge_list( 'global/preconnect', array( 'https://a', 'https://b' ) );
		// row says before was ['https://a'] (only b was added)
		$row = (object) array( 'target_key' => 'global/preconnect', 'before_value' => wp_json_encode( array( 'https://a' ) ) );
		$res = ( new Speed_Directive_Reverter() )->revert( $row );
		$this->assertSame( 'rolled_back', $res['status'] );
		$this->assertSame( array( 'https://a' ), $store->get( 'global/preconnect' ) );
	}

	public function test_revert_removes_when_before_null(): void {
		$store = new Speed_Directive_Store();
		$store->set( 'global/flags/disable_emoji', true );
		$row = (object) array( 'target_key' => 'global/flags/disable_emoji', 'before_value' => null );
		$res = ( new Speed_Directive_Reverter() )->revert( $row );
		$this->assertSame( 'rolled_back', $res['status'] );
		$this->assertNull( $store->get( 'global/flags/disable_emoji' ) );
	}
}
