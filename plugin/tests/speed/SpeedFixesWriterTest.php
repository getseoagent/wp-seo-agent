<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Speed\Speed_Directive_Store;
use SeoAgent\Speed\Speed_Fixes_Writer;

final class SpeedFixesWriterTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_options_store'] = array();
	}

	/** @param array<int,array> $rows */
	private function fake_db( array &$rows ): object {
		return new class( $rows ) {
			public int $insert_id = 0;
			private int $next     = 100;
			public string $prefix = 'wp_';
			/** @var array<int,array> */
			public $rows;
			public function __construct( array &$rows ) {
				$this->rows = &$rows;
			}
			public function insert( string $table, array $data ): int {
				$this->insert_id              = $this->next++;
				$this->rows[ $this->insert_id ] = $data;
				return 1;
			}
		};
	}

	public function test_applies_config_fixes_writes_history_and_skips_unchanged(): void {
		$rows            = array();
		$GLOBALS['wpdb'] = $this->fake_db( $rows );
		$store           = new Speed_Directive_Store();
		$writer          = new Speed_Fixes_Writer( $store );

		$fixes = array(
			array(
				'id'      => 'head_preconnect',
				'target'  => 'head',
				'origins' => array( 'https://fonts.gstatic.com' ),
			),
			array(
				'id'      => 'head_preload_lcp',
				'target'  => 'head',
				'lcp_url' => 'https://x/hero.jpg',
			),
			array(
				'id'     => 'flag_disable_emoji',
				'target' => 'site_flag',
			),
		);
		$res = $writer->apply( $fixes, 'single', 7, 'job-1' );

		$this->assertCount( 3, $res['applied'] );
		$this->assertCount( 3, $res['history_ids'] );
		// preconnect is global; preload uses the passed scope
		$this->assertSame( array( 'https://fonts.gstatic.com' ), $store->get( 'global/preconnect' ) );
		$this->assertSame( array( array( 'url' => 'https://x/hero.jpg', 'as' => 'image' ) ), $store->get( 'single/preload' ) );
		$this->assertTrue( $store->get( 'global/flags/disable_emoji' ) );
		// a history row carries the speed:* field + target_type
		$row = $rows[ array_key_first( $rows ) ];
		$this->assertSame( 'speed_directive', $row['target_type'] );
		$this->assertStringStartsWith( 'speed:', $row['field'] );
		$this->assertSame( 0, $row['post_id'] );

		// re-apply preconnect with the same origin → unchanged, no new history
		$rows2           = array();
		$GLOBALS['wpdb'] = $this->fake_db( $rows2 );
		$store2          = new Speed_Directive_Store();   // reads persisted option
		$writer2         = new Speed_Fixes_Writer( $store2 );
		$res2            = $writer2->apply(
			array(
				array(
					'id'      => 'head_preconnect',
					'target'  => 'head',
					'origins' => array( 'https://fonts.gstatic.com' ),
				),
			),
			'global',
			7,
			'job-2'
		);
		$this->assertCount( 0, $res2['applied'] );
		$this->assertSame( 'unchanged', $res2['skipped'][0]['reason'] );
		$this->assertCount( 0, $rows2 );
	}
}
