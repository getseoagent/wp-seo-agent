<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Auditor;
use SeoAgent\Hreflang\Hreflang_Extractor;
use SeoAgent\Hreflang\Hreflang_Classifier;
use SeoAgent\Hreflang\Head_Fetcher;
use SeoAgent\Hreflang\Bcp47_Validator;

final class HreflangAuditorTest extends TestCase {

	/**
	 * @param list<array{url:string,title:string}> $pages
	 * @param array<string,string>                 $head_html  url => <head> HTML (200) ; absent => 200 empty head
	 * @param array<string,int>                    $statuses   url => HTTP status override
	 */
	private function auditor(
		array $pages,
		array $head_html = array(),
		array $statuses = array(),
		int $max_fetches = 30,
	): Hreflang_Auditor {
		$http = static function ( string $url, array $args ) use ( $head_html, $statuses ): array {
			$code = $statuses[ $url ] ?? 200;
			$head = $head_html[ $url ] ?? '';
			return array(
				'response' => array( 'code' => $code ),
				'body'     => '<html><head>' . $head . '</head><body></body></html>',
			);
		};
		$cache_store = array();
		$fetcher     = new Head_Fetcher(
			http:  $http,
			cache: array(
				'get' => static function ( string $k ) use ( &$cache_store ) {
					return $cache_store[ $k ] ?? false;
				},
				'set' => static function ( string $k, $v, int $ttl ) use ( &$cache_store ) {
					$cache_store[ $k ] = $v;
					return true;
				},
			),
		);

		$site_url      = static fn (): string => 'https://example.com';
		$normalize_url = static fn ( string $u ): string => rtrim( $u, '/' );
		$extractor     = new Hreflang_Extractor( site_url: $site_url, normalize_url: $normalize_url );
		$classifier    = new Hreflang_Classifier( new Bcp47_Validator() );

		$page_objs = array_map(
			static fn ( array $p ): object => (object) array( 'url' => $p['url'], 'title' => $p['title'] ),
			$pages
		);

		return new Hreflang_Auditor(
			get_pages:        static fn ( array $post_types ): array => $page_objs,
			fetcher:          $fetcher,
			extractor:        $extractor,
			classifier:       $classifier,
			max_page_fetches: $max_fetches,
		);
	}

	public function test_empty_site_returns_empty_audit(): void {
		$audit = $this->auditor( array() )->audit( array( 'post', 'page' ) );
		$this->assertSame( 0, $audit->scanned_pages );
		$this->assertSame( array(), $audit->issues );
	}

	public function test_single_page_no_hreflang_no_issues(): void {
		$audit = $this->auditor(
			array( array( 'url' => 'https://example.com/p', 'title' => 'P' ) )
		)->audit( array( 'post', 'page' ) );
		$this->assertSame( 1, $audit->scanned_pages );
		$this->assertSame( array(), $audit->issues );
	}

	public function test_detects_missing_return_tag_via_dual_fetch(): void {
		// A declares fr->B; B is NOT a crawl-set page but is dual-fetched; B omits the return tag.
		$audit = $this->auditor(
			pages:     array( array( 'url' => 'https://example.com/en', 'title' => 'EN' ) ),
			head_html: array(
				'https://example.com/en' => '<link rel="alternate" hreflang="en" href="https://example.com/en">'
					. '<link rel="alternate" hreflang="fr" href="https://example.com/fr">',
				'https://example.com/fr' => '<link rel="alternate" hreflang="fr" href="https://example.com/fr">',
			),
		)->audit( array( 'post', 'page' ) );

		$types = array_map( static fn ( $i ) => $i->issue_type, $audit->issues );
		$this->assertContains( 'missing_return_tag', $types );
		$this->assertSame( 2, $audit->fetched_pages ); // crawl-set page + dual-fetched alternate.
	}

	public function test_fetch_cap_marks_remaining(): void {
		$pages = array();
		$heads = array();
		for ( $i = 0; $i < 10; $i++ ) {
			$url            = "https://example.com/p{$i}";
			$pages[]        = array( 'url' => $url, 'title' => "P{$i}" );
			$heads[ $url ]  = '';
		}
		$audit = $this->auditor( pages: $pages, head_html: $heads, max_fetches: 4 )
			->audit( array( 'post', 'page' ) );

		$this->assertTrue( $audit->fetch_cap_hit );
		$this->assertSame( 4, $audit->cold_fetches );
		$this->assertGreaterThan( 0, $audit->remaining_unfetched );
	}

	public function test_cached_fetch_does_not_consume_budget(): void {
		$auditor = $this->auditor(
			array( array( 'url' => 'https://example.com/p', 'title' => 'P' ) )
		);
		$auditor->audit( array( 'post', 'page' ) );          // warms the Head_Fetcher cache
		$audit = $auditor->audit( array( 'post', 'page' ) ); // second run

		$this->assertSame( 0, $audit->cold_fetches );
		$this->assertSame( 1, $audit->cached_hits );
		$this->assertFalse( $audit->fetch_cap_hit );
	}

	public function test_dead_alternate_recorded_from_fetch_status(): void {
		$audit = $this->auditor(
			pages:     array( array( 'url' => 'https://example.com/en', 'title' => 'EN' ) ),
			head_html: array(
				'https://example.com/en' => '<link rel="alternate" hreflang="en" href="https://example.com/en">'
					. '<link rel="alternate" hreflang="fr" href="https://example.com/fr">',
			),
			statuses:  array( 'https://example.com/fr' => 404 ),
		)->audit( array( 'post', 'page' ) );

		$types = array_map( static fn ( $i ) => $i->issue_type, $audit->issues );
		$this->assertContains( 'dead_alternate', $types );
	}

	public function test_remaining_unfetched_counts_distinct_urls(): void {
		// 6 pages, cap 2 — remaining is distinct URLs, never double-counted.
		$pages = array();
		for ( $i = 0; $i < 6; $i++ ) {
			$pages[] = array( 'url' => "https://example.com/p{$i}", 'title' => "P{$i}" );
		}
		$audit = $this->auditor( pages: $pages, max_fetches: 2 )->audit( array( 'post', 'page' ) );
		$this->assertSame( 4, $audit->remaining_unfetched );
	}
}
