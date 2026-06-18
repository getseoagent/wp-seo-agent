<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Links\Link_Extractor;

final class LinkExtractorTest extends TestCase {

	private function ex( string $site_url = 'https://example.com' ): Link_Extractor {
		return new Link_Extractor(
			site_url:        static fn (): string => $site_url,
			normalize_url:   static fn ( string $u ): string => rtrim( $u, '/' ),
		);
	}

	public function test_empty_content_returns_empty(): void {
		$this->assertSame( array(), $this->ex()->extract( '' ) );
	}

	public function test_extracts_single_link(): void {
		$result = $this->ex()->extract( '<p>See <a href="https://example.com/foo">foo</a></p>' );
		$this->assertCount( 1, $result );
		$this->assertArrayHasKey( 'https://example.com/foo', $result );
		$this->assertSame( 1, $result['https://example.com/foo']['count'] );
		$this->assertSame( 'foo', $result['https://example.com/foo']['link_text'] );
	}

	public function test_dedupes_same_url_with_count(): void {
		$result = $this->ex()->extract(
			'<a href="https://example.com/foo">one</a> and <a href="https://example.com/foo">two</a>'
		);
		$this->assertCount( 1, $result );
		$this->assertSame( 2, $result['https://example.com/foo']['count'] );
	}

	public function test_attribute_preservation_does_not_leak_attrs(): void {
		$result = $this->ex()->extract( '<a class="btn" rel="nofollow" href="https://example.com/x" target="_blank">click</a>' );
		$this->assertArrayHasKey( 'https://example.com/x', $result );
	}

	public function test_skips_mailto_tel_javascript_data_empty_hash(): void {
		$content = '<a href="mailto:a@b">m</a><a href="tel:+1">t</a><a href="javascript:alert(1)">j</a><a href="data:text/plain,x">d</a><a href="">e</a><a href="#">h</a><a href="#sec">a</a>';
		$this->assertSame( array(), $this->ex()->extract( $content ) );
	}

	public function test_protocol_relative_resolves_to_https(): void {
		$result = $this->ex()->extract( '<a href="//cdn.example.com/p">x</a>' );
		$this->assertArrayHasKey( 'https://cdn.example.com/p', $result );
	}

	public function test_relative_url_absolutized_via_site_url(): void {
		$result = $this->ex()->extract( '<a href="/about">about</a>' );
		$this->assertArrayHasKey( 'https://example.com/about', $result );
	}

	public function test_malformed_html_still_extracts_what_is_parseable(): void {
		$result = $this->ex()->extract( '<p>broken <a href="https://example.com/foo">foo' );
		$this->assertArrayHasKey( 'https://example.com/foo', $result );
	}

	public function test_mixed_quotes_both_work(): void {
		$result = $this->ex()->extract( "<a href='https://example.com/single'>s</a> <a href=\"https://example.com/double\">d</a>" );
		$this->assertCount( 2, $result );
	}

	public function test_libxml_warnings_suppressed(): void {
		$this->expectNotToPerformAssertions();
		set_error_handler( static function () {
			throw new \RuntimeException( 'libxml warning leaked' );
		} );
		try {
			$this->ex()->extract( '<div><a href="https://example.com/x">x</a><invalid attr=>broken</div>' );
		} finally {
			restore_error_handler();
		}
	}
}
