<?php
declare(strict_types=1);
namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Hreflang_Repair_Planner;
use SeoAgent\Hreflang\Hreflang_Cluster;
use SeoAgent\Hreflang\Hreflang_Tag;

final class HreflangRepairPlannerTest extends TestCase {
	/**
	 * @param list<array{0:string,1:string}> $tags
	 */
	private function cluster( string $url, int $status, array $tags ): Hreflang_Cluster {
		$objs = array();
		foreach ( $tags as $t ) {
			$objs[] = new Hreflang_Tag( $t[0], $t[1] );
		}
		return new Hreflang_Cluster( $url, $status, $objs );
	}

	public function test_adds_missing_return_tag_with_target_locale(): void {
		// A declares en→A, fr→B. B declares only fr→B. B is missing en→A.
		$clusters = array(
			$this->cluster( 'https://x/en', 200, array( array( 'en', 'https://x/en' ), array( 'fr', 'https://x/fr' ) ) ),
			$this->cluster( 'https://x/fr', 200, array( array( 'fr', 'https://x/fr' ) ) ),
		);
		$out      = ( new Hreflang_Repair_Planner() )->plan( $clusters, 'en' );
		// B gets en→A; plus x-default (>=2 locales, none present) → en (site lang) target.
		$this->assertArrayHasKey( 'https://x/fr', $out['plans'] );
		$adds = $out['plans']['https://x/fr'];
		$this->assertContains( array( 'hreflang' => 'en', 'href' => 'https://x/en' ), $adds );
		$this->assertContains( array( 'hreflang' => 'x-default', 'href' => 'https://x/en' ), $adds );
		// A already has both real locales but no x-default → only x-default added.
		$this->assertSame( array( array( 'hreflang' => 'x-default', 'href' => 'https://x/en' ) ), $out['plans']['https://x/en'] );
	}

	public function test_conflicting_locale_is_skipped_not_planned(): void {
		$clusters = array(
			$this->cluster( 'https://x/en', 200, array( array( 'en', 'https://x/en' ), array( 'de', 'https://x/de1' ) ) ),
			$this->cluster( 'https://x/de', 200, array( array( 'de', 'https://x/de2' ) ) ), // de → different url
		);
		$out      = ( new Hreflang_Repair_Planner() )->plan( $clusters, 'en' );
		$this->assertContains( 'de', array_map( static fn( $c ) => $c['locale'], $out['conflicts'] ) );
		// no plan adds a 'de' link (conflicted)
		foreach ( $out['plans'] as $adds ) {
			foreach ( $adds as $a ) {
				$this->assertNotSame( 'de', $a['hreflang'] );
			}
		}
	}

	public function test_invalid_locale_is_skipped_not_applied(): void {
		// A declares en→A and a malformed en_US→B (underscore, not BCP 47).
		// B declares only en→A. The invalid locale must never be propagated.
		$clusters = array(
			$this->cluster( 'https://x/en', 200, array( array( 'en', 'https://x/en' ), array( 'en_US', 'https://x/us' ) ) ),
			$this->cluster( 'https://x/us', 200, array( array( 'en', 'https://x/en' ) ) ),
		);
		$out      = ( new Hreflang_Repair_Planner() )->plan( $clusters, 'en' );

		// (a) No plan on ANY page adds the invalid locale.
		foreach ( $out['plans'] as $adds ) {
			foreach ( $adds as $a ) {
				$this->assertNotSame( 'en_US', $a['hreflang'] );
			}
		}

		// (b) The invalid locale is surfaced in conflicts with reason invalid_locale.
		$invalid = array_values(
			array_filter( $out['conflicts'], static fn( $c ) => 'invalid_locale' === $c['reason'] )
		);
		$this->assertSame( array( array( 'locale' => 'en_US', 'reason' => 'invalid_locale' ) ), $invalid );
	}

	public function test_single_locale_cluster_gets_no_x_default(): void {
		$clusters = array(
			$this->cluster( 'https://x/en', 200, array( array( 'en', 'https://x/en' ) ) ),
		);
		$out      = ( new Hreflang_Repair_Planner() )->plan( $clusters, 'en' );
		$this->assertSame( array(), $out['plans'] ); // nothing to add
	}

	public function test_non_2xx_pages_are_ignored_for_planning(): void {
		$clusters = array(
			$this->cluster( 'https://x/en', 200, array( array( 'en', 'https://x/en' ), array( 'fr', 'https://x/fr' ) ) ),
			$this->cluster( 'https://x/fr', 404, array() ),
		);
		$out      = ( new Hreflang_Repair_Planner() )->plan( $clusters, 'en' );
		$this->assertArrayNotHasKey( 'https://x/fr', $out['plans'] );
	}
}
