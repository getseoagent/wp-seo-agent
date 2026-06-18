<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Extractor;

final class HreflangExtractorTest extends TestCase {

	private function extractor( string $site = 'https://example.com' ): Hreflang_Extractor {
		return new Hreflang_Extractor(
			site_url:      static fn (): string => $site,
			normalize_url: static fn ( string $u ): string => rtrim( $u, '/' ),
		);
	}

	public function test_empty_head_returns_empty(): void {
		$this->assertSame( array(), $this->extractor()->extract( '' ) );
	}

	public function test_extracts_alternate_hreflang_links(): void {
		$head = '<title>x</title>'
			. '<link rel="alternate" hreflang="en" href="https://example.com/en/p">'
			. '<link rel="alternate" hreflang="fr" href="https://example.com/fr/p">';
		$tags = $this->extractor()->extract( $head );

		$this->assertCount( 2, $tags );
		$this->assertSame( 'en', $tags[0]->locale );
		$this->assertSame( 'https://example.com/en/p', $tags[0]->href );
		$this->assertSame( 'fr', $tags[1]->locale );
	}

	public function test_ignores_non_alternate_and_non_hreflang_links(): void {
		$head = '<link rel="stylesheet" href="https://example.com/x.css">'
			. '<link rel="canonical" href="https://example.com/p">'
			. '<link rel="alternate" type="application/rss+xml" href="https://example.com/feed">';
		$this->assertSame( array(), $this->extractor()->extract( $head ) );
	}

	public function test_absolutises_relative_href(): void {
		$head = '<link rel="alternate" hreflang="de" href="/de/p">';
		$tags = $this->extractor()->extract( $head );
		$this->assertCount( 1, $tags );
		$this->assertSame( 'https://example.com/de/p', $tags[0]->href );
	}

	public function test_keeps_x_default(): void {
		$head = '<link rel="alternate" hreflang="x-default" href="https://example.com/">';
		$tags = $this->extractor()->extract( $head );
		$this->assertSame( 'x-default', $tags[0]->locale );
	}

	public function test_skips_link_with_empty_href(): void {
		$head = '<link rel="alternate" hreflang="en" href="">';
		$this->assertSame( array(), $this->extractor()->extract( $head ) );
	}

	public function test_malformed_head_does_not_throw(): void {
		$this->expectNotToPerformAssertions();
		$this->extractor()->extract( '<link rel="alternate" hreflang="en" href="https://example.com/p"><invalid attr=>' );
	}
}
