<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;
use SeoAgent\Schema\Schema_Coverage_Dto;

final class RestControllerSchemaTest extends TestCase {

	protected function setUp(): void {
		// Clean transient cache between runs — global store from bootstrap.php's get_transient stub.
		$GLOBALS['_transient_store'] = array();
	}

	/** Build a minimal scanner stub that returns a preset DTO. */
	private function makeScannerStub( Schema_Coverage_Dto $dto ): object {
		return new class( $dto ) {
			public function __construct( private Schema_Coverage_Dto $dto ) {}
			public function scan( string $post_type = 'post', int $limit = 50, ?string $cursor = null ): Schema_Coverage_Dto {
				return $this->dto;
			}
		};
	}

	public function test_handle_schema_coverage_returns_payload_shape(): void {
		$dto = new Schema_Coverage_Dto(
			posts: array(
				(object) array(
					'post_id'    => 1,
					'url'        => 'https://x/1',
					'title'      => 'P1',
					'current'    => array(),
					'candidates' => array( 'Article' ),
				),
			),
			next_cursor: '50',
			totals: array(
				'total_scanned'    => 1,
				'with_any'         => 0,
				'with_recommended' => 0,
				'gaps_total'       => 1,
			),
		);

		$result = REST_Controller::handle_schema_coverage(
			array(
				'post_type' => 'post',
				'limit'     => 50,
			),
			$this->makeScannerStub( $dto )
		);

		$this->assertArrayHasKey( 'posts', $result );
		$this->assertArrayHasKey( 'next_cursor', $result );
		$this->assertArrayHasKey( 'totals', $result );
		$this->assertSame( '50', $result['next_cursor'] );
		$this->assertSame( 1, $result['totals']['total_scanned'] );
		$this->assertCount( 1, $result['posts'] );
		$this->assertSame( 1, $result['posts'][0]->post_id );
	}

	public function test_handle_schema_coverage_caps_limit_at_200(): void {
		$captured_limit = null;
		$scanner        = new class( $captured_limit ) {
			public function __construct( public ?int &$captured_limit ) {}
			public function scan( string $post_type = 'post', int $limit = 50, ?string $cursor = null ): Schema_Coverage_Dto {
				$this->captured_limit = $limit;
				return new Schema_Coverage_Dto(
					posts: array(),
					next_cursor: null,
					totals: array(
						'total_scanned'    => 0,
						'with_any'         => 0,
						'with_recommended' => 0,
						'gaps_total'       => 0,
					),
				);
			}
		};

		REST_Controller::handle_schema_coverage(
			array(
				'limit' => 9999,
			),
			$scanner
		);
		$this->assertSame( 200, $captured_limit );
	}

	public function test_handle_schema_coverage_returns_error_envelope_on_scanner_throw(): void {
		$scanner = new class() {
			public function scan( string $post_type = 'post', int $limit = 50, ?string $cursor = null ): Schema_Coverage_Dto {
				throw new \RuntimeException( 'boom' );
			}
		};

		$result = REST_Controller::handle_schema_coverage( array(), $scanner );
		$this->assertFalse( $result['ok'] );
		$this->assertSame( 'scan_failed', $result['error'] );
		$this->assertSame( 'boom', $result['message'] );
	}
}
