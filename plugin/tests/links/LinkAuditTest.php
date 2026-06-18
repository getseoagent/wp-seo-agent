<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Links\Link_Audit;
use SeoAgent\Links\Link_Issue;

final class LinkAuditTest extends TestCase {

	public function test_constructs_empty_audit(): void {
		$audit = new Link_Audit(
			scanned_posts:    0,
			unique_urls:      0,
			cached_hits:      0,
			cold_probes:      0,
			probe_cap_hit:    false,
			issues:           array(),
			samples:          array(),
			errors:           array(),
			remaining_uncached: 0,
		);

		$shape = $audit->to_array();
		$this->assertSame( 0, $shape['summary']['scanned_posts'] );
		$this->assertSame( array( 'chain_url' => 0, 'broken_internal' => 0, 'broken_external' => 0, 'unprobed' => 0 ), $shape['summary']['issues_by_type'] );
		$this->assertSame( array(), $shape['samples'] );
		$this->assertFalse( $shape['summary']['probe_cap_hit'] );
		$this->assertArrayNotHasKey( 'probe_continuation', $shape );
	}

	public function test_counts_issues_by_type(): void {
		$issues = array(
			$this->issue( 'chain_url' ),
			$this->issue( 'chain_url' ),
			$this->issue( 'broken_internal' ),
			$this->issue( 'broken_external' ),
			$this->issue( 'broken_external' ),
			$this->issue( 'broken_external' ),
		);

		$audit = new Link_Audit(
			scanned_posts:    10,
			unique_urls:      6,
			cached_hits:      4,
			cold_probes:      2,
			probe_cap_hit:    false,
			issues:           $issues,
			samples:          array_slice( $issues, 0, 5 ),
			errors:           array(),
			remaining_uncached: 0,
		);

		$shape = $audit->to_array();
		$this->assertSame( 2, $shape['summary']['issues_by_type']['chain_url'] );
		$this->assertSame( 1, $shape['summary']['issues_by_type']['broken_internal'] );
		$this->assertSame( 3, $shape['summary']['issues_by_type']['broken_external'] );
		$this->assertSame( 0, $shape['summary']['issues_by_type']['unprobed'] );
		$this->assertCount( 5, $shape['samples'] );
	}

	public function test_emits_probe_continuation_when_cap_hit(): void {
		$audit = new Link_Audit(
			scanned_posts:    50,
			unique_urls:      300,
			cached_hits:      100,
			cold_probes:      50,
			probe_cap_hit:    true,
			issues:           array(),
			samples:          array(),
			errors:           array(),
			remaining_uncached: 150,
		);

		$shape = $audit->to_array();
		$this->assertTrue( $shape['summary']['probe_cap_hit'] );
		$this->assertSame( 150, $shape['probe_continuation']['remaining_uncached_urls'] );
		$this->assertNotEmpty( $shape['probe_continuation']['next_offset_hint'] );
	}

	public function test_emits_errors_array(): void {
		$audit = new Link_Audit(
			scanned_posts:    5,
			unique_urls:      0,
			cached_hits:      0,
			cold_probes:      0,
			probe_cap_hit:    false,
			issues:           array(),
			samples:          array(),
			errors:           array( 'post 17: DOMDocument parse warning suppressed' ),
			remaining_uncached: 0,
		);

		$shape = $audit->to_array();
		$this->assertCount( 1, $shape['summary']['errors'] );
	}

	private function issue( string $classification ): Link_Issue {
		return new Link_Issue(
			post_id:         1,
			post_title:      't',
			original_url:    'https://o/',
			classification: $classification,
			terminal_url:    'chain_url' === $classification ? 'https://n/' : null,
			original_status: 'chain_url' === $classification ? 301 : 404,
			terminal_status: 'chain_url' === $classification ? 200 : null,
			link_text:       'x',
		);
	}
}
