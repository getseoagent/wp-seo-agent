<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Audit;
use SeoAgent\Hreflang\Hreflang_Issue;

final class HreflangAuditTest extends TestCase {

	public function test_empty_audit_shape(): void {
		$audit = new Hreflang_Audit(
			scanned_pages:       0,
			fetched_pages:       0,
			cached_hits:         0,
			cold_fetches:        0,
			fetch_cap_hit:       false,
			issues:              array(),
			samples:             array(),
			errors:              array(),
			remaining_unfetched: 0,
		);

		$shape = $audit->to_array();
		$this->assertTrue( $shape['ok'] );
		$this->assertSame( 0, $shape['summary']['scanned_pages'] );
		$this->assertSame(
			array(
				'invalid_locale'              => 0,
				'missing_return_tag'          => 0,
				'dead_alternate'              => 0,
				'duplicate_hreflang'          => 0,
				'missing_x_default'           => 0,
				'hreflang_on_single_language' => 0,
			),
			$shape['summary']['issues_by_type']
		);
		$this->assertSame( array(), $shape['samples'] );
		$this->assertArrayNotHasKey( 'fetch_continuation', $shape );
	}

	public function test_counts_issues_by_type(): void {
		$issues = array(
			$this->issue( 'invalid_locale' ),
			$this->issue( 'missing_return_tag' ),
			$this->issue( 'missing_return_tag' ),
			$this->issue( 'dead_alternate' ),
		);
		$audit = new Hreflang_Audit(
			scanned_pages:       8,
			fetched_pages:       8,
			cached_hits:         3,
			cold_fetches:        5,
			fetch_cap_hit:       false,
			issues:              $issues,
			samples:             array_slice( $issues, 0, 5 ),
			errors:              array(),
			remaining_unfetched: 0,
		);

		$shape = $audit->to_array();
		$this->assertSame( 1, $shape['summary']['issues_by_type']['invalid_locale'] );
		$this->assertSame( 2, $shape['summary']['issues_by_type']['missing_return_tag'] );
		$this->assertSame( 1, $shape['summary']['issues_by_type']['dead_alternate'] );
		$this->assertCount( 4, $shape['samples'] );
	}

	public function test_emits_fetch_continuation_when_cap_hit(): void {
		$audit = new Hreflang_Audit(
			scanned_pages:       80,
			fetched_pages:       30,
			cached_hits:         0,
			cold_fetches:        30,
			fetch_cap_hit:       true,
			issues:              array(),
			samples:             array(),
			errors:              array(),
			remaining_unfetched: 55,
		);

		$shape = $audit->to_array();
		$this->assertTrue( $shape['summary']['fetch_cap_hit'] );
		$this->assertSame( 55, $shape['fetch_continuation']['remaining_unfetched'] );
		$this->assertNotEmpty( $shape['fetch_continuation']['next_offset_hint'] );
	}

	public function test_emits_errors(): void {
		$audit = new Hreflang_Audit(
			scanned_pages:       2,
			fetched_pages:       1,
			cached_hits:         0,
			cold_fetches:        1,
			fetch_cap_hit:       false,
			issues:              array(),
			samples:             array(),
			errors:              array( 'page https://x/p: fetch failed (HTTP 0)' ),
			remaining_unfetched: 0,
		);
		$this->assertCount( 1, $audit->to_array()['summary']['errors'] );
	}

	private function issue( string $type ): Hreflang_Issue {
		return new Hreflang_Issue(
			issue_type:    $type,
			page_url:      'https://example.com/p',
			locale:        'fr',
			alternate_url: 'dead_alternate' === $type || 'missing_return_tag' === $type ? 'https://example.com/fr/p' : null,
			detail:        'x',
		);
	}
}
