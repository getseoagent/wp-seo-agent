<?php
declare(strict_types=1);
namespace SeoAgent\Tests\Schema;

use PHPUnit\Framework\TestCase;
use SeoAgent\Schema\Wp_Post_Facts;

final class WpPostFactsTest extends TestCase {

	public function test_maps_post_input_bundle(): void {
		$facts = Wp_Post_Facts::from_post_input( array(
			'title'         => 'My Title',
			'featuredImage' => 'https://x/feat.jpg',
			'publishedAt'   => '2026-01-01T00:00:00+00:00',
			'modifiedAt'    => '2026-01-02T00:00:00+00:00',
			'author'        => array( 'name' => 'Jane' ),
			'siteName'      => 'My Site',
			'siteLogo'      => 'https://x/logo.png',
		) );
		$this->assertSame( 'My Title', $facts->title );
		$this->assertSame( 'https://x/feat.jpg', $facts->image );
		$this->assertSame( '2026-01-01T00:00:00+00:00', $facts->date_published );
		$this->assertSame( '2026-01-02T00:00:00+00:00', $facts->date_modified );
		$this->assertSame( 'Jane', $facts->author_name );
		$this->assertSame( 'My Site', $facts->site_name );
		$this->assertSame( 'https://x/logo.png', $facts->logo_url );
	}

	public function test_missing_keys_become_empty_strings(): void {
		$facts = Wp_Post_Facts::from_post_input( array( 'title' => 'T' ) );
		$this->assertSame( 'T', $facts->title );
		$this->assertSame( '', $facts->image );
		$this->assertSame( '', $facts->logo_url );
		$this->assertSame( '', $facts->author_name );
	}
}
