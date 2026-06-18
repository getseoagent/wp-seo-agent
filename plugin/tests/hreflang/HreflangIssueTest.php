<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Issue;

final class HreflangIssueTest extends TestCase {

	public function test_constructs_missing_return_tag(): void {
		$issue = new Hreflang_Issue(
			issue_type:    'missing_return_tag',
			page_url:      'https://example.com/en/p',
			locale:        'fr',
			alternate_url: 'https://example.com/fr/p',
			detail:        'alternate does not declare a return hreflang back to this page',
		);

		$this->assertSame( 'missing_return_tag', $issue->issue_type );
		$this->assertSame( 'fr', $issue->locale );
		$this->assertSame( 'https://example.com/fr/p', $issue->alternate_url );
	}

	public function test_constructs_with_null_locale_and_alternate(): void {
		$issue = new Hreflang_Issue(
			issue_type:    'missing_x_default',
			page_url:      'https://example.com/en/p',
			locale:        null,
			alternate_url: null,
			detail:        'multilingual page has no x-default tag',
		);
		$this->assertNull( $issue->locale );
		$this->assertNull( $issue->alternate_url );
	}

	public function test_rejects_invalid_issue_type(): void {
		$this->expectException( \InvalidArgumentException::class );
		new Hreflang_Issue(
			issue_type:    'not_a_real_type',
			page_url:      'https://x/',
			locale:        null,
			alternate_url: null,
			detail:        'x',
		);
	}

	public function test_to_array_emits_all_fields(): void {
		$issue = new Hreflang_Issue(
			issue_type:    'dead_alternate',
			page_url:      'https://example.com/en/p',
			locale:        'de',
			alternate_url: 'https://example.com/de/p',
			detail:        'alternate URL responded HTTP 404',
		);
		$array = $issue->to_array();
		$this->assertSame( 'dead_alternate', $array['issue_type'] );
		$this->assertSame( 'https://example.com/en/p', $array['page_url'] );
		$this->assertSame( 'de', $array['locale'] );
		$this->assertSame( 'https://example.com/de/p', $array['alternate_url'] );
		$this->assertSame( 'alternate URL responded HTTP 404', $array['detail'] );
	}
}
