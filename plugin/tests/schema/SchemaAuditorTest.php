<?php
declare(strict_types=1);
namespace SeoAgent\Tests\Schema;

use PHPUnit\Framework\TestCase;
use SeoAgent\Schema\Schema_Auditor;

final class SchemaAuditorTest extends TestCase {

	private function adapter( array $by_post ): object {
		// $by_post: post_id => array<type,body>
		return new class( $by_post ) {
			public function __construct( private array $by_post ) {}
			public function list_schemas( int $post_id ): array { return $this->by_post[ $post_id ] ?? array(); }
		};
	}

	public function test_reports_article_defects_and_counts(): void {
		$posts   = array(
			(object) array( 'ID' => 1, 'post_title' => 'Good' ),
			(object) array( 'ID' => 2, 'post_title' => 'Broken' ),
		);
		$adapter = $this->adapter( array(
			1 => array( 'Article' => array(
				'headline' => 'H', 'image' => 'https://x/i', 'datePublished' => 'd', 'dateModified' => 'm',
				'author' => array( 'name' => 'Jo' ),
				'publisher' => array( 'name' => 'S', 'logo' => array( 'url' => 'u' ) ),
			) ),
			2 => array( 'Article' => array( 'headline' => 'Only headline' ) ),
		) );
		$query   = static fn ( int $offset, int $limit ): array => $posts;

		$out = ( new Schema_Auditor( query: $query, adapter: $adapter ) )->audit();
		$this->assertSame( 2, $out['summary']['scanned'] );
		$this->assertSame( 1, $out['summary']['with_defects'] );
		$this->assertSame( 1, $out['summary']['repairable_posts'] );
		$this->assertSame( 0, $out['summary']['content_only_posts'] );
		$this->assertSame( 2, $out['posts'][0]['post_id'] ); // only the defective post listed
		$this->assertNotEmpty( $out['posts'][0]['schemas'][0]['defects'] );
	}

	public function test_content_only_post_counts_as_content_only(): void {
		$posts   = array( (object) array( 'ID' => 5, 'post_title' => 'FAQ' ) );
		$adapter = $this->adapter( array( 5 => array( 'FAQPage' => array( 'mainEntity' => array() ) ) ) );
		$out     = ( new Schema_Auditor( query: static fn ( $o, $l ) => $posts, adapter: $adapter ) )->audit();
		$this->assertSame( 0, $out['summary']['repairable_posts'] );
		$this->assertSame( 1, $out['summary']['content_only_posts'] );
	}

	public function test_mixed_repairable_and_content_defects_count_as_repairable(): void {
		$posts   = array( (object) array( 'ID' => 7, 'post_title' => 'Mixed' ) );
		$adapter = $this->adapter( array( 7 => array(
			'Article' => array( 'headline' => 'H', 'datePublished' => 'd', 'dateModified' => 'm', 'author' => array( 'name' => 'Jo' ), 'publisher' => array( 'name' => 'S', 'logo' => array( 'url' => 'u' ) ) ), // missing image → repairable
			'FAQPage' => array( 'mainEntity' => array() ), // content-only
		) ) );
		$out = ( new Schema_Auditor( query: static fn ( $o, $l ) => $posts, adapter: $adapter ) )->audit();
		$this->assertSame( 1, $out['summary']['repairable_posts'] );
		$this->assertSame( 0, $out['summary']['content_only_posts'] );
		$this->assertCount( 2, $out['posts'][0]['schemas'] );
	}
}
