<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Links\Link_Issue;

final class LinkIssueTest extends TestCase {

	public function test_constructs_chain_url_with_all_fields(): void {
		$issue = new Link_Issue(
			post_id:         47,
			post_title:      'Best of 2025',
			original_url:    'https://example.com/old/',
			classification: 'chain_url',
			terminal_url:    'https://example.com/new/',
			original_status: 301,
			terminal_status: 200,
			link_text:       'see details',
		);

		$this->assertSame( 47, $issue->post_id );
		$this->assertSame( 'Best of 2025', $issue->post_title );
		$this->assertSame( 'chain_url', $issue->classification );
		$this->assertSame( 'https://example.com/new/', $issue->terminal_url );
		$this->assertSame( 301, $issue->original_status );
		$this->assertSame( 200, $issue->terminal_status );
		$this->assertSame( 'see details', $issue->link_text );
		$this->assertTrue( $issue->is_repair_able() );
	}

	public function test_broken_external_has_null_terminal_fields(): void {
		$issue = new Link_Issue(
			post_id:         92,
			post_title:      'Reading list',
			original_url:    'https://defunct.example/p',
			classification: 'broken_external',
			terminal_url:    null,
			original_status: 404,
			terminal_status: null,
			link_text:       'great article',
		);

		$this->assertNull( $issue->terminal_url );
		$this->assertNull( $issue->terminal_status );
		$this->assertFalse( $issue->is_repair_able() );
	}

	public function test_unprobed_has_null_statuses(): void {
		$issue = new Link_Issue(
			post_id:         5,
			post_title:      'p',
			original_url:    'https://x.example/',
			classification: 'unprobed',
			terminal_url:    null,
			original_status: null,
			terminal_status: null,
			link_text:       '',
		);

		$this->assertNull( $issue->original_status );
		$this->assertFalse( $issue->is_repair_able() );
	}

	public function test_rejects_invalid_classification(): void {
		$this->expectException( \InvalidArgumentException::class );
		new Link_Issue(
			post_id:         1,
			post_title:      'x',
			original_url:    'https://x/',
			classification: 'not_a_real_type',
			terminal_url:    null,
			original_status: null,
			terminal_status: null,
			link_text:       '',
		);
	}

	public function test_to_array_round_trips_fields(): void {
		$issue = new Link_Issue(
			post_id:         47,
			post_title:      't',
			original_url:    'https://o/',
			classification: 'chain_url',
			terminal_url:    'https://n/',
			original_status: 301,
			terminal_status: 200,
			link_text:       'x',
		);

		$array = $issue->to_array();

		$this->assertSame( 47, $array['post_id'] );
		$this->assertSame( 'chain_url', $array['issue_type'] );
		$this->assertSame( 'https://n/', $array['terminal_url'] );
		$this->assertSame( 301, $array['original_status'] );
		$this->assertSame( 200, $array['terminal_status'] );
		$this->assertTrue( $array['repair_able'] );
	}
}
