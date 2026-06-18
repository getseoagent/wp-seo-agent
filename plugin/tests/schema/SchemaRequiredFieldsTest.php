<?php
declare(strict_types=1);
namespace SeoAgent\Tests\Schema;

use PHPUnit\Framework\TestCase;
use SeoAgent\Schema\Schema_Required_Fields;

final class SchemaRequiredFieldsTest extends TestCase {

	public function test_article_reports_each_missing_required_field_as_repairable(): void {
		$r = new Schema_Required_Fields();
		$defects = $r->defects( 'Article', array() ); // empty body
		$fields  = array_column( $defects, 'field' );
		$this->assertEqualsCanonicalizing(
			array( 'headline', 'image', 'datePublished', 'dateModified', 'author', 'publisher' ),
			$fields
		);
		foreach ( $defects as $d ) {
			$this->assertTrue( $d['repairable'], $d['field'] . ' should be repairable' );
		}

		// Assert exact defect strings to guard snake() conversion.
		$by_field = array_column( $defects, 'defect', 'field' );
		$this->assertSame( 'missing_headline', $by_field['headline'] );
		$this->assertSame( 'missing_date_published', $by_field['datePublished'] );
		$this->assertSame( 'missing_date_modified', $by_field['dateModified'] );
	}

	public function test_article_valid_body_has_no_defects(): void {
		$r    = new Schema_Required_Fields();
		$body = array(
			'headline'      => 'Hello',
			'image'         => 'https://x/i.jpg',
			'datePublished' => '2026-01-01T00:00:00+00:00',
			'dateModified'  => '2026-01-02T00:00:00+00:00',
			'author'        => array( '@type' => 'Person', 'name' => 'Jo' ),
			'publisher'     => array( '@type' => 'Organization', 'name' => 'Site', 'logo' => array( '@type' => 'ImageObject', 'url' => 'https://x/l.png' ) ),
		);
		$this->assertSame( array(), $r->defects( 'Article', $body ) );
	}

	public function test_present_but_invalid_author_is_not_repairable(): void {
		$r       = new Schema_Required_Fields();
		$body    = array(
			'headline' => 'H', 'image' => 'https://x/i', 'datePublished' => 'd', 'dateModified' => 'm',
			'author' => array( '@type' => 'Person', 'name' => '' ), // present but empty name
			'publisher' => array( '@type' => 'Organization', 'name' => 'S', 'logo' => array( 'url' => 'u' ) ),
		);
		$defects = $r->defects( 'Article', $body );
		$this->assertCount( 1, $defects );
		$this->assertSame( 'author', $defects[0]['field'] );
		$this->assertSame( 'invalid_author', $defects[0]['defect'] );
		$this->assertFalse( $defects[0]['repairable'] );
	}

	public function test_present_publisher_without_logo_is_not_repairable(): void {
		$r    = new Schema_Required_Fields();
		$body = array(
			'headline' => 'H', 'image' => 'https://x/i', 'datePublished' => 'd', 'dateModified' => 'm',
			'author' => array( '@type' => 'Person', 'name' => 'Jo' ),
			'publisher' => array( '@type' => 'Organization', 'name' => 'S' ), // no logo
		);
		$defects = $r->defects( 'Article', $body );
		$this->assertCount( 1, $defects );
		$this->assertSame( 'publisher', $defects[0]['field'] );
		$this->assertSame( 'missing_publisher_logo', $defects[0]['defect'] );
		$this->assertFalse( $defects[0]['repairable'] );
	}

	public function test_faqpage_defects_are_content_and_not_repairable(): void {
		$r       = new Schema_Required_Fields();
		$defects = $r->defects( 'FAQPage', array( 'mainEntity' => array() ) );
		$this->assertNotEmpty( $defects );
		foreach ( $defects as $d ) {
			$this->assertFalse( $d['repairable'] );
		}
	}

	public function test_faqpage_invalid_qa_item_reported(): void {
		$r    = new Schema_Required_Fields();
		$body = array(
			'mainEntity' => array(
				array(
					'name'           => 'Q?',
					'acceptedAnswer' => array( 'text' => '' ), // empty answer text
				),
			),
		);
		$defects = $r->defects( 'FAQPage', $body );
		$this->assertCount( 1, $defects );
		$this->assertSame( 'mainEntity', $defects[0]['field'] );
		$this->assertSame( 'invalid_qa_item', $defects[0]['defect'] );
		$this->assertFalse( $defects[0]['repairable'] );
	}

	public function test_present_publisher_with_empty_name_is_invalid(): void {
		$r    = new Schema_Required_Fields();
		$body = array(
			'headline'      => 'Hello',
			'image'         => 'https://x/i.jpg',
			'datePublished' => '2026-01-01T00:00:00+00:00',
			'dateModified'  => '2026-01-02T00:00:00+00:00',
			'author'        => array( '@type' => 'Person', 'name' => 'Jo' ),
			'publisher'     => array( '@type' => 'Organization', 'name' => '' ),
		);
		$defects = $r->defects( 'Article', $body );
		$this->assertCount( 1, $defects );
		$this->assertSame( 'publisher', $defects[0]['field'] );
		$this->assertSame( 'invalid_publisher', $defects[0]['defect'] );
		$this->assertFalse( $defects[0]['repairable'] );
	}

	public function test_howto_valid_body_has_no_defects(): void {
		$r    = new Schema_Required_Fields();
		$body = array(
			'name' => 'Make X',
			'step' => array(
				array( 'name' => 'S1', 'text' => 'do' ),
				array( 'name' => 'S2', 'text' => 'do' ),
			),
		);
		$this->assertSame( array(), $r->defects( 'HowTo', $body ) );
	}

	public function test_howto_missing_steps_reported_non_repairable(): void {
		$r       = new Schema_Required_Fields();
		$body    = array( 'name' => 'X' ); // no step key
		$defects = $r->defects( 'HowTo', $body );
		$this->assertCount( 1, $defects );
		$this->assertSame( 'step', $defects[0]['field'] );
		$this->assertSame( 'missing_steps', $defects[0]['defect'] );
		$this->assertFalse( $defects[0]['repairable'] );
	}

	public function test_present_structured_image_is_not_flagged_missing(): void {
		$r    = new Schema_Required_Fields();
		$body = array(
			'headline'      => 'Hello',
			'image'         => array( '@type' => 'ImageObject', 'url' => 'https://x/i.jpg' ),
			'datePublished' => '2026-01-01T00:00:00+00:00',
			'dateModified'  => '2026-01-02T00:00:00+00:00',
			'author'        => array( '@type' => 'Person', 'name' => 'Jo' ),
			'publisher'     => array( '@type' => 'Organization', 'name' => 'Site', 'logo' => array( '@type' => 'ImageObject', 'url' => 'https://x/l.png' ) ),
		);
		$fields = array_column( $r->defects( 'Article', $body ), 'field' );
		$this->assertNotContains( 'image', $fields );
	}

	public function test_howto_invalid_step_reported(): void {
		$r    = new Schema_Required_Fields();
		$body = array(
			'name' => 'X',
			'step' => array(
				array( 'name' => '', 'text' => '' ), // empty name+text
			),
		);
		$defects = $r->defects( 'HowTo', $body );
		$found   = false;
		foreach ( $defects as $d ) {
			if ( $d['field'] === 'step' && $d['defect'] === 'invalid_step' ) {
				$found = true;
				$this->assertFalse( $d['repairable'] );
			}
		}
		$this->assertTrue( $found, 'Expected a step/invalid_step defect' );
	}
}
