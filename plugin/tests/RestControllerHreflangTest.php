<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Rest_Controller;

/**
 * Mirrors RestControllerLinksTest — the hreflang audit handler is static
 * and accepts an optional injected auditor for hermetic testing.
 */
final class RestControllerHreflangTest extends TestCase {

	public function test_handle_hreflang_audit_returns_audit_shape(): void {
		$auditor = new class {
			public function audit( array $post_types ): object {
				return new class {
					public function to_array(): array {
						return array(
							'ok'      => true,
							'summary' => array(
								'scanned_pages'  => 3,
								'issues_by_type' => array(),
							),
							'samples' => array(),
						);
					}
				};
			}
		};

		$result = Rest_Controller::handle_hreflang_audit( array(), $auditor );

		$this->assertTrue( $result['ok'] );
		$this->assertArrayHasKey( 'summary', $result );
		$this->assertArrayHasKey( 'samples', $result );
		$this->assertSame( 3, $result['summary']['scanned_pages'] );
	}

	public function test_handle_hreflang_audit_wraps_exception(): void {
		$auditor = new class {
			public function audit( array $post_types ): object {
				throw new \RuntimeException( 'boom' );
			}
		};

		$result = Rest_Controller::handle_hreflang_audit( array(), $auditor );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( 'audit_failed', $result['error'] );
	}

	public function test_handle_hreflang_audit_defaults_post_types(): void {
		$seen    = array();
		$auditor = new class( $seen ) {
			public array $seen;
			public function __construct( array &$seen ) {
				$this->seen = &$seen;
			}
			public function audit( array $post_types ): object {
				$this->seen = $post_types;
				return new class {
					public function to_array(): array {
						return array(
							'ok'      => true,
							'summary' => array(),
							'samples' => array(),
						);
					}
				};
			}
		};

		Rest_Controller::handle_hreflang_audit( array(), $auditor );
		$this->assertSame( array( 'post', 'page' ), $auditor->seen );
	}
}
