<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Hreflang\Head_Fetcher;

final class HeadFetcherTest extends TestCase {

	/**
	 * @param array<string, array<string, mixed>|\WP_Error> $responses url => wp_remote response
	 */
	private function fetcher( array $responses, ?array &$cache_store = null ): Head_Fetcher {
		$cache_store ??= array();
		$http = static function ( string $url, array $args ) use ( $responses ) {
			return $responses[ $url ] ?? array(
				'response' => array( 'code' => 200 ),
				'body'     => '<html><head></head><body></body></html>',
			);
		};
		return new Head_Fetcher(
			http:  $http,
			cache: array(
				'get' => static function ( string $key ) use ( &$cache_store ) {
					return $cache_store[ $key ] ?? false;
				},
				'set' => static function ( string $key, $value, int $ttl ) use ( &$cache_store ) {
					$cache_store[ $key ] = $value;
					return true;
				},
			),
		);
	}

	public function test_fetches_head_on_2xx(): void {
		$fetcher = $this->fetcher( array(
			'https://example.com/p' => array(
				'response' => array( 'code' => 200 ),
				'body'     => '<html><head><title>x</title><link rel="alternate" hreflang="fr" href="/fr/p"></head><body>y</body></html>',
			),
		) );

		$result = $fetcher->fetch( 'https://example.com/p' );

		$this->assertSame( 200, $result['status'] );
		$this->assertStringContainsString( 'hreflang="fr"', (string) $result['head_html'] );
		$this->assertStringNotContainsString( '<body>', (string) $result['head_html'] );
		$this->assertFalse( $result['from_cache'] );
	}

	public function test_head_html_null_on_non_2xx(): void {
		$fetcher = $this->fetcher( array(
			'https://example.com/gone' => array(
				'response' => array( 'code' => 404 ),
				'body'     => '<html><head></head></html>',
			),
		) );
		$result = $fetcher->fetch( 'https://example.com/gone' );
		$this->assertSame( 404, $result['status'] );
		$this->assertNull( $result['head_html'] );
	}

	public function test_status_zero_and_null_head_on_wp_error(): void {
		$fetcher = $this->fetcher( array(
			'https://example.com/timeout' => new \WP_Error( 'http_request_failed', 'timed out' ),
		) );
		$result = $fetcher->fetch( 'https://example.com/timeout' );
		$this->assertSame( 0, $result['status'] );
		$this->assertNull( $result['head_html'] );
	}

	public function test_second_fetch_is_served_from_cache(): void {
		$cache   = array();
		$fetcher = $this->fetcher(
			array(
				'https://example.com/p' => array(
					'response' => array( 'code' => 200 ),
					'body'     => '<html><head><title>x</title></head></html>',
				),
			),
			$cache
		);

		$first  = $fetcher->fetch( 'https://example.com/p' );
		$second = $fetcher->fetch( 'https://example.com/p' );

		$this->assertFalse( $first['from_cache'] );
		$this->assertTrue( $second['from_cache'] );
		$this->assertSame( $first['status'], $second['status'] );
	}

	public function test_head_html_null_when_no_head_element(): void {
		$fetcher = $this->fetcher( array(
			'https://example.com/weird' => array(
				'response' => array( 'code' => 200 ),
				'body'     => '<html><body>no head here</body></html>',
			),
		) );
		$result = $fetcher->fetch( 'https://example.com/weird' );
		$this->assertSame( 200, $result['status'] );
		$this->assertNull( $result['head_html'] );
	}
}
