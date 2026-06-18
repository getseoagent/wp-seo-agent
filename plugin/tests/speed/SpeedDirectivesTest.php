<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Speed\Speed_Directive_Store;
use SeoAgent\Speed\Speed_Directives;

final class SpeedDirectivesTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_options_store']            = array();
		$GLOBALS['_seoagent_test_cond']         = array();
		$GLOBALS['_seoagent_test_dequeued']     = array();
		$GLOBALS['_seoagent_test_dequeued_styles'] = array();
	}

	public function test_head_emits_global_and_current_scope_links(): void {
		$store = new Speed_Directive_Store();
		$store->merge_list( 'global/preconnect', array( 'https://fonts.gstatic.com' ) );
		$store->merge_list( 'single/preload', array( array( 'url' => 'https://x/hero.jpg', 'as' => 'image' ) ) );
		$GLOBALS['_seoagent_test_cond']['is_singular'] = true;

		$d = new Speed_Directives( $store );
		ob_start();
		$d->emit_head();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'rel="preconnect"', $html );
		$this->assertStringContainsString( 'https://fonts.gstatic.com', $html );
		$this->assertStringContainsString( 'rel="preload"', $html );
		$this->assertStringContainsString( 'as="image"', $html );
		$this->assertStringContainsString( 'https://x/hero.jpg', $html );
	}

	public function test_script_loader_tag_adds_defer_for_matched_handle(): void {
		$store = new Speed_Directive_Store();
		$store->merge_list( 'global/script_defer', array( 'my-handle' ) );
		$d   = new Speed_Directives( $store );
		$tag = '<script src="x.js" id="my-handle-js"></script>';
		$out = $d->filter_script_tag( $tag, 'my-handle' );
		$this->assertStringContainsString( ' defer', $out );
		// unmatched handle untouched
		$this->assertSame( $tag, $d->filter_script_tag( $tag, 'other' ) );
	}

	public function test_flags_drive_dequeue(): void {
		$store = new Speed_Directive_Store();
		$store->set( 'global/flags/disable_dashicons_frontend', true );
		$GLOBALS['_seoagent_test_cond']['is_user_logged_in'] = false;
		$d = new Speed_Directives( $store );
		$d->apply_flags();
		$this->assertContains( 'dashicons', $GLOBALS['_seoagent_test_dequeued_styles'] ?? array() );
	}
}
