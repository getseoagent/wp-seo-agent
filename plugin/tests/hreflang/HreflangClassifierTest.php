<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Classifier;
use SeoAgent\Hreflang\Hreflang_Cluster;
use SeoAgent\Hreflang\Hreflang_Tag;
use SeoAgent\Hreflang\Bcp47_Validator;

final class HreflangClassifierTest extends TestCase {

	private Hreflang_Classifier $classifier;

	protected function setUp(): void {
		$this->classifier = new Hreflang_Classifier( new Bcp47_Validator() );
	}

	private function tag( string $locale, string $href ): Hreflang_Tag {
		return new Hreflang_Tag( locale: $locale, href: $href );
	}

	private function cluster( string $url, array $tags, int $status = 200 ): Hreflang_Cluster {
		return new Hreflang_Cluster( page_url: $url, http_status: $status, tags: $tags );
	}

	/** @param list<string> $types */
	private function types( array $issues ): array {
		return array_map( static fn ( $i ) => $i->issue_type, $issues );
	}

	public function test_clean_reciprocal_pair_yields_no_issues(): void {
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'fr', 'https://x/fr' ),
			$this->tag( 'x-default', 'https://x/en' ),
		) );
		$b = $this->cluster( 'https://x/fr', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'fr', 'https://x/fr' ),
			$this->tag( 'x-default', 'https://x/en' ),
		) );
		$issues = $this->classifier->classify(
			array( 'https://x/en' => $a, 'https://x/fr' => $b ),
			array( 'https://x/en', 'https://x/fr' )
		);
		$this->assertSame( array(), $issues );
	}

	public function test_invalid_locale_flagged(): void {
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'zz', 'https://x/zz' ),
		) );
		$issues = $this->classifier->classify( array( 'https://x/en' => $a ), array( 'https://x/en' ) );
		$this->assertContains( 'invalid_locale', $this->types( $issues ) );
	}

	public function test_missing_return_tag_flagged(): void {
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'fr', 'https://x/fr' ),
		) );
		// B does NOT point back to A.
		$b = $this->cluster( 'https://x/fr', array(
			$this->tag( 'fr', 'https://x/fr' ),
		) );
		$issues = $this->classifier->classify(
			array( 'https://x/en' => $a, 'https://x/fr' => $b ),
			array( 'https://x/en' )
		);
		$this->assertContains( 'missing_return_tag', $this->types( $issues ) );
	}

	public function test_alternate_outside_fetched_set_is_not_missing_return_tag(): void {
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'fr', 'https://x/fr' ),
		) );
		// B's cluster was never fetched — unverified, not an issue.
		$issues = $this->classifier->classify( array( 'https://x/en' => $a ), array( 'https://x/en' ) );
		$this->assertNotContains( 'missing_return_tag', $this->types( $issues ) );
	}

	public function test_dead_alternate_flagged(): void {
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'fr', 'https://x/fr' ),
		) );
		$b = $this->cluster( 'https://x/fr', array(), 404 );
		$issues = $this->classifier->classify(
			array( 'https://x/en' => $a, 'https://x/fr' => $b ),
			array( 'https://x/en' )
		);
		$this->assertContains( 'dead_alternate', $this->types( $issues ) );
		$this->assertNotContains( 'missing_return_tag', $this->types( $issues ) );
	}

	public function test_duplicate_hreflang_flagged(): void {
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'fr', 'https://x/fr' ),
			$this->tag( 'fr', 'https://x/fr-2' ),
		) );
		$issues = $this->classifier->classify( array( 'https://x/en' => $a ), array( 'https://x/en' ) );
		$this->assertContains( 'duplicate_hreflang', $this->types( $issues ) );
	}

	public function test_missing_x_default_flagged(): void {
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'fr', 'https://x/fr' ),
		) );
		$b = $this->cluster( 'https://x/fr', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'fr', 'https://x/fr' ),
		) );
		$issues = $this->classifier->classify(
			array( 'https://x/en' => $a, 'https://x/fr' => $b ),
			array( 'https://x/en' )
		);
		$this->assertContains( 'missing_x_default', $this->types( $issues ) );
	}

	public function test_single_distinct_language_does_not_trigger_missing_x_default(): void {
		// Only one real language + a self x-default — not "multilingual".
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'en-GB', 'https://x/en' ),
		) );
		$issues = $this->classifier->classify( array( 'https://x/en' => $a ), array( 'https://x/en' ) );
		$this->assertContains( 'hreflang_on_single_language', $this->types( $issues ) );
		$this->assertNotContains( 'missing_x_default', $this->types( $issues ) );
	}

	public function test_hreflang_on_single_language_flagged(): void {
		// All tags reference the page itself — theme/plugin bug.
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
		) );
		$issues = $this->classifier->classify( array( 'https://x/en' => $a ), array( 'https://x/en' ) );
		$this->assertSame( array( 'hreflang_on_single_language' ), $this->types( $issues ) );
	}

	public function test_page_with_no_hreflang_yields_no_issue(): void {
		$a = $this->cluster( 'https://x/en', array() );
		$issues = $this->classifier->classify( array( 'https://x/en' => $a ), array( 'https://x/en' ) );
		$this->assertSame( array(), $issues );
	}

	public function test_one_page_can_emit_multiple_issue_types(): void {
		// invalid_locale + duplicate_hreflang on the same page.
		$a = $this->cluster( 'https://x/en', array(
			$this->tag( 'en', 'https://x/en' ),
			$this->tag( 'zz', 'https://x/zz' ),
			$this->tag( 'zz', 'https://x/zz-2' ),
			$this->tag( 'fr', 'https://x/fr' ),
		) );
		$issues = $this->classifier->classify( array( 'https://x/en' => $a ), array( 'https://x/en' ) );
		$this->assertContains( 'invalid_locale', $this->types( $issues ) );
		$this->assertContains( 'duplicate_hreflang', $this->types( $issues ) );
	}
}
