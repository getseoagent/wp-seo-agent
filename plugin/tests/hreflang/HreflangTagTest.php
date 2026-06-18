<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Tag;

final class HreflangTagTest extends TestCase {

	public function test_constructs_and_exposes_fields(): void {
		$tag = new Hreflang_Tag( locale: 'en-US', href: 'https://example.com/page' );
		$this->assertSame( 'en-US', $tag->locale );
		$this->assertSame( 'https://example.com/page', $tag->href );
	}

	public function test_to_array_round_trips(): void {
		$tag   = new Hreflang_Tag( locale: 'x-default', href: 'https://example.com/' );
		$array = $tag->to_array();
		$this->assertSame( 'x-default', $array['locale'] );
		$this->assertSame( 'https://example.com/', $array['href'] );
	}
}
