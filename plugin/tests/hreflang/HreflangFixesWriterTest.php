<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Fixes_Writer;
use SeoAgent\Hreflang\Hreflang_Fix_Store;
use SeoAgent\Hreflang\Hreflang_Cluster;
use SeoAgent\Hreflang\Hreflang_Tag;

final class HreflangFixesWriterTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['wp_options_store']      = array();
		$GLOBALS['_seoagent_test_locale'] = 'en_US';
		$GLOBALS['_seoagent_test_url_map'] = array();
	}

	/** @param array<int,array> $rows */
	private function fake_db( array &$rows ): object {
		return new class( $rows ) {
			public int $insert_id = 0;
			private int $next     = 500;
			public string $prefix = 'wp_';
			/** @var array<int,array> */
			public $rows;
			public function __construct( array &$rows ) {
				$this->rows = &$rows;
			}
			public function insert( string $t, array $d ): int {
				$this->insert_id            = $this->next++;
				$this->rows[ $this->insert_id ] = $d;
				return 1;
			}
		};
	}

	public function test_writes_additions_for_singular_skips_non_post(): void {
		$rows            = array();
		$GLOBALS['wpdb'] = $this->fake_db( $rows );
		$GLOBALS['_seoagent_test_url_map'] = array( 'https://x/fr' => 7 ); // /en not a post

		$provider = static function ( array $urls ): array {
			return array(
				new Hreflang_Cluster( 'https://x/en', 200, array( new Hreflang_Tag( 'en', 'https://x/en' ), new Hreflang_Tag( 'fr', 'https://x/fr' ) ) ),
				new Hreflang_Cluster( 'https://x/fr', 200, array( new Hreflang_Tag( 'fr', 'https://x/fr' ) ) ),
			);
		};
		$writer = new Hreflang_Fixes_Writer( new Hreflang_Fix_Store(), $provider );
		$res    = $writer->apply( array( 'https://x/en', 'https://x/fr' ), 0, 'job-1' );

		// fr (post 7) got en->A + x-default; en page is not a post -> skipped not_singular
		$applied_urls = array_map( static fn( $a ) => $a['url'], $res['applied'] );
		$this->assertContains( 'https://x/fr', $applied_urls );
		$this->assertContains( 'not_singular', array_map( static fn( $s ) => $s['reason'], $res['skipped'] ) );

		$store = new Hreflang_Fix_Store();
		$links = $store->get( 7 );
		$this->assertContains( array( 'hreflang' => 'en', 'href' => 'https://x/en' ), $links );
		// one history row per added tag, namespaced
		$row = $rows[ array_key_first( $rows ) ];
		$this->assertSame( 'hreflang_fix', $row['target_type'] );
		$this->assertSame( 'hreflang', $row['field'] );
		$this->assertSame( 7, $row['post_id'] );
	}

	public function test_idempotent_already_present_writes_no_history(): void {
		$rows            = array();
		$GLOBALS['wpdb'] = $this->fake_db( $rows );
		$GLOBALS['_seoagent_test_url_map'] = array( 'https://x/fr' => 7 );
		$store = new Hreflang_Fix_Store();
		$store->add( 7, 'en', 'https://x/en' ); // pre-seed

		$provider = static fn ( array $urls ): array => array(
			new Hreflang_Cluster( 'https://x/en', 200, array( new Hreflang_Tag( 'en', 'https://x/en' ), new Hreflang_Tag( 'fr', 'https://x/fr' ) ) ),
			new Hreflang_Cluster( 'https://x/fr', 200, array( new Hreflang_Tag( 'fr', 'https://x/fr' ) ) ),
		);
		$writer = new Hreflang_Fixes_Writer( $store, $provider );
		$res    = $writer->apply( array( 'https://x/en', 'https://x/fr' ), 0, 'job-2' );

		// en->A was already present for post 7 -> reported skipped, not re-added.
		$skipped_reasons = array_map( static fn( $s ) => $s['reason'], $res['skipped'] );
		$this->assertContains( 'already_present', $skipped_reasons );

		// And NO history row records the (already-present) en->A addition.
		$en_a = array( 'hreflang' => 'en', 'href' => 'https://x/en' );
		foreach ( $rows as $r ) {
			if ( 'hreflang' === ( $r['field'] ?? null ) ) {
				$this->assertNotSame( $en_a, json_decode( (string) $r['after_value'], true ) );
			}
		}
	}

	public function test_invalid_locale_cluster_yields_skipped_entry(): void {
		$rows            = array();
		$GLOBALS['wpdb'] = $this->fake_db( $rows );
		$GLOBALS['_seoagent_test_url_map'] = array( 'https://x/us' => 7 );

		// /en carries a malformed en_US (underscore) tag — must be skipped, never applied.
		$provider = static fn ( array $urls ): array => array(
			new Hreflang_Cluster( 'https://x/en', 200, array( new Hreflang_Tag( 'en', 'https://x/en' ), new Hreflang_Tag( 'en_US', 'https://x/us' ) ) ),
			new Hreflang_Cluster( 'https://x/us', 200, array( new Hreflang_Tag( 'en', 'https://x/en' ) ) ),
		);
		$writer = new Hreflang_Fixes_Writer( new Hreflang_Fix_Store(), $provider );
		$res    = $writer->apply( array( 'https://x/en', 'https://x/us' ), 0, 'job-3' );

		$invalid = array_values(
			array_filter( $res['skipped'], static fn( $s ) => 'invalid_locale' === ( $s['reason'] ?? null ) )
		);
		$this->assertCount( 1, $invalid );
		$this->assertSame( 'en_US', $invalid[0]['locale'] );

		// And no applied addition uses the invalid locale.
		foreach ( $res['applied'] as $a ) {
			foreach ( $a['additions'] as $add ) {
				$this->assertNotSame( 'en_US', $add['hreflang'] );
			}
		}
	}
}
