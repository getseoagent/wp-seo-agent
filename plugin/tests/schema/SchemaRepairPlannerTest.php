<?php
declare(strict_types=1);
namespace SeoAgent\Tests\Schema;

use PHPUnit\Framework\TestCase;
use SeoAgent\Schema\Schema_Repair_Planner;
use SeoAgent\Schema\Wp_Post_Facts;

final class SchemaRepairPlannerTest extends TestCase {

	private function facts( array $over = array() ): Wp_Post_Facts {
		return Wp_Post_Facts::from_post_input( array_merge( array(
			'title' => 'T', 'featuredImage' => 'https://x/f.jpg',
			'publishedAt' => '2026-01-01T00:00:00+00:00', 'modifiedAt' => '2026-01-02T00:00:00+00:00',
			'author' => array( 'name' => 'Jane' ), 'siteName' => 'Site', 'siteLogo' => 'https://x/l.png',
		), $over ) );
	}

	public function test_fills_all_missing_article_fields(): void {
		$out = ( new Schema_Repair_Planner() )->plan( array(), $this->facts() );
		$this->assertEqualsCanonicalizing(
			array( 'headline', 'image', 'datePublished', 'dateModified', 'author', 'publisher' ),
			$out['added_fields']
		);
		$this->assertSame( 'T', $out['patch']['headline'] );
		$this->assertSame( 'https://x/f.jpg', $out['patch']['image'] );
		$this->assertSame( array( '@type' => 'Person', 'name' => 'Jane' ), $out['patch']['author'] );
		$this->assertSame(
			array( '@type' => 'Organization', 'name' => 'Site', 'logo' => array( '@type' => 'ImageObject', 'url' => 'https://x/l.png' ) ),
			$out['patch']['publisher']
		);
		$this->assertSame( array(), $out['skipped'] );
	}

	public function test_never_overwrites_present_fields(): void {
		$body = array( 'headline' => 'Kept', 'author' => array( '@type' => 'Person', 'name' => 'Existing' ) );
		$out  = ( new Schema_Repair_Planner() )->plan( $body, $this->facts() );
		$this->assertArrayNotHasKey( 'headline', $out['patch'] );
		$this->assertArrayNotHasKey( 'author', $out['patch'] );
		$this->assertNotContains( 'headline', $out['added_fields'] );
	}

	public function test_skips_headline_when_post_title_empty(): void {
		$out = ( new Schema_Repair_Planner() )->plan( array(), $this->facts( array( 'title' => '' ) ) );
		$this->assertArrayNotHasKey( 'headline', $out['patch'] );
		$this->assertNotContains( 'headline', $out['added_fields'] );
		$this->assertContains(
			array( 'field' => 'headline', 'reason' => 'no_title' ),
			$out['skipped']
		);
	}

	public function test_skips_image_when_no_featured_image(): void {
		$out = ( new Schema_Repair_Planner() )->plan( array(), $this->facts( array( 'featuredImage' => '' ) ) );
		$this->assertArrayNotHasKey( 'image', $out['patch'] );
		$this->assertContains(
			array( 'field' => 'image', 'reason' => 'no_featured_image' ),
			$out['skipped']
		);
	}

	public function test_skips_publisher_when_no_site_logo(): void {
		$out = ( new Schema_Repair_Planner() )->plan( array(), $this->facts( array( 'siteLogo' => '' ) ) );
		$this->assertArrayNotHasKey( 'publisher', $out['patch'] );
		$this->assertContains(
			array( 'field' => 'publisher', 'reason' => 'no_site_logo' ),
			$out['skipped']
		);
	}

	public function test_present_structured_image_is_not_overwritten(): void {
		$body = array( 'image' => array( '@type' => 'ImageObject', 'url' => 'https://orig/i.jpg' ) );
		$out  = ( new Schema_Repair_Planner() )->plan( $body, $this->facts() );
		$this->assertArrayNotHasKey( 'image', $out['patch'] );
		$this->assertNotContains( 'image', $out['added_fields'] );
		foreach ( $out['skipped'] as $s ) {
			$this->assertNotSame( 'image', $s['field'] );
		}
	}

	public function test_publisher_skip_reason_is_no_site_name_when_site_name_missing(): void {
		$out = ( new Schema_Repair_Planner() )->plan( array(), $this->facts( array( 'siteName' => '' ) ) );
		$this->assertContains(
			array( 'field' => 'publisher', 'reason' => 'no_site_name' ),
			$out['skipped']
		);
	}

	public function test_present_publisher_is_left_untouched(): void {
		$body = array( 'publisher' => array( '@type' => 'Organization', 'name' => 'S' ) ); // present, no logo
		$out  = ( new Schema_Repair_Planner() )->plan( $body, $this->facts() );
		$this->assertArrayNotHasKey( 'publisher', $out['patch'] );
		$this->assertContains(
			array( 'field' => 'publisher', 'reason' => 'present_invalid' ),
			$out['skipped']
		);
	}
}
