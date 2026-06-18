<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Cluster;
use SeoAgent\Hreflang\Hreflang_Tag;

final class HreflangClusterTest extends TestCase {

	public function test_constructs_with_tags(): void {
		$cluster = new Hreflang_Cluster(
			page_url:    'https://example.com/en/page',
			http_status: 200,
			tags:        array(
				new Hreflang_Tag( locale: 'en', href: 'https://example.com/en/page' ),
				new Hreflang_Tag( locale: 'fr', href: 'https://example.com/fr/page' ),
			),
		);

		$this->assertSame( 'https://example.com/en/page', $cluster->page_url );
		$this->assertSame( 200, $cluster->http_status );
		$this->assertCount( 2, $cluster->tags );
		$this->assertSame( 'fr', $cluster->tags[1]->locale );
	}

	public function test_constructs_empty(): void {
		$cluster = new Hreflang_Cluster( page_url: 'https://example.com/', http_status: 404, tags: array() );
		$this->assertSame( array(), $cluster->tags );
		$this->assertSame( 404, $cluster->http_status );
	}
}
