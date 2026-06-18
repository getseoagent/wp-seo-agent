<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;

/**
 * Mirrors RestControllerHreflangTest — the schema defect/repair handlers are
 * static and accept injected fakes ($auditor / $writer / $adapter) for
 * hermetic testing. handle_schema_post_input runs for real on top of the
 * bootstrap WP stubs (WP_Post, get_userdata, get_theme_mod, ...).
 */
final class RestControllerSchemaRepairTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['wp_options_store']            = array();
		$GLOBALS['_transient_store']            = array();
		$GLOBALS['_seoagent_test_posts']        = array();
		$GLOBALS['_seoagent_test_users']        = array();
		$GLOBALS['_seoagent_test_thumbnails']   = array();
		$GLOBALS['_seoagent_test_theme_mods']   = array();
		$GLOBALS['_seoagent_test_image_src']    = array();
		$GLOBALS['_seoagent_test_bloginfo']     = array();
		$GLOBALS['_seoagent_test_user_id']      = 5;
		unset( $GLOBALS['wpdb'] );
	}

	// ── handle_schema_defects (auditor seam) ────────────────────────────────

	public function test_handle_schema_defects_passes_audit_result_through(): void {
		$auditor = new class {
			public array $seen = array();
			public function audit( string $post_type, int $limit, ?string $cursor ): array {
				$this->seen = array( $post_type, $limit, $cursor );
				return array(
					'summary'     => array( 'scanned' => 2, 'with_defects' => 1, 'repairable_posts' => 1, 'content_only_posts' => 0 ),
					'posts'       => array( array( 'post_id' => 11, 'title' => 'P', 'schemas' => array() ) ),
					'next_cursor' => null,
					'samples'     => array( array( 'post_id' => 11, 'type' => 'Article', 'defect' => 'missing_required' ) ),
				);
			}
		};

		$result = REST_Controller::handle_schema_defects( array( 'post_type' => 'page', 'limit' => 999, 'cursor' => '50' ), $auditor );

		$this->assertSame( array( 'page', 200, '50' ), $auditor->seen ); // limit capped at 200
		$this->assertSame( 1, $result['summary']['with_defects'] );
		$this->assertSame( 11, $result['posts'][0]['post_id'] );
		$this->assertCount( 1, $result['samples'] );
	}

	public function test_handle_schema_defects_wraps_auditor_exception(): void {
		$auditor = new class {
			public function audit( string $post_type, int $limit, ?string $cursor ): array {
				throw new \RuntimeException( 'boom' );
			}
		};

		$result = REST_Controller::handle_schema_defects( array(), $auditor );

		$this->assertFalse( $result['ok'] );
		$this->assertSame( 'audit_failed', $result['error'] );
		$this->assertSame( 'boom', $result['message'] );
	}

	// ── handle_schema_repair (writer + adapter seams) ───────────────────────

	/** Seed a publishable post with full deterministic facts (author, logo, site name, dates). */
	private function seedPost( int $id, string $title = 'Hello World' ): void {
		$GLOBALS['_seoagent_test_posts'][ $id ]          = new \WP_Post( array(
			'ID'                => $id,
			'post_title'        => $title,
			'post_content'      => '<p>Body</p>',
			'post_author'       => 9,
			'post_date_gmt'     => '2026-01-01 00:00:00',
			'post_modified_gmt' => '2026-01-02 00:00:00',
		) );
		$GLOBALS['_seoagent_test_users'][9]              = (object) array( 'display_name' => 'Jane' );
		$GLOBALS['_seoagent_test_bloginfo']['name']      = 'Test Site';
		$GLOBALS['_seoagent_test_theme_mods']['custom_logo'] = 77;
		$GLOBALS['_seoagent_test_image_src'][77]         = array( 'https://test.example/logo.png', 100, 100 );
		$GLOBALS['_seoagent_test_thumbnails'][ $id ]     = 88;
		$GLOBALS['_seoagent_test_image_src'][88]         = array( 'https://test.example/featured.jpg', 1200, 630 );
	}

	/** @param array<int,array<string,array<string,mixed>>> $schemas post_id => [type => body] */
	private function makeAdapter( array $schemas ): object {
		return new class( $schemas ) {
			public function __construct( private array $schemas ) {}
			public function list_schemas( int $post_id ): array {
				return $this->schemas[ $post_id ] ?? array();
			}
			public function get_schema( int $post_id, string $type ): ?array {
				return $this->schemas[ $post_id ][ $type ] ?? null;
			}
		};
	}

	/** Fake writer recording every apply() call; returns applied by default. */
	private function makeWriter( array $result = array( 'status' => 'applied', 'history_id' => 321 ) ): object {
		return new class( $result ) {
			public array $calls = array();
			public function __construct( private array $result ) {}
			public function apply( string $provider, int $post_id, string $type, array $jsonld, bool $overwrite_existing, string $job_id, int $user_id ): array {
				$this->calls[] = compact( 'provider', 'post_id', 'type', 'jsonld', 'overwrite_existing', 'job_id', 'user_id' );
				return $this->result;
			}
		};
	}

	public function test_empty_post_ids_returns_empty_result(): void {
		$writer  = $this->makeWriter();
		$adapter = $this->makeAdapter( array() );

		$result = REST_Controller::handle_schema_repair( array( 'post_ids' => array() ), $writer, $adapter );
		$this->assertSame( array( 'applied' => array(), 'skipped' => array() ), $result );

		// Non-positive ids are filtered out, leaving an empty batch too.
		$result = REST_Controller::handle_schema_repair( array( 'post_ids' => array( 0, -3 ) ), $writer, $adapter );
		$this->assertSame( array( 'applied' => array(), 'skipped' => array() ), $result );
		$this->assertSame( array(), $writer->calls );
	}

	public function test_post_without_schema_is_skipped_no_schema(): void {
		$this->seedPost( 10 );
		$writer = $this->makeWriter();

		$result = REST_Controller::handle_schema_repair(
			array( 'post_ids' => array( 10 ) ),
			$writer,
			$this->makeAdapter( array() )
		);

		$this->assertSame( array(), $result['applied'] );
		$this->assertSame( array( array( 'post_id' => 10, 'reason' => 'no_schema' ) ), $result['skipped'] );
		$this->assertSame( array(), $writer->calls );
	}

	public function test_missing_post_is_skipped_post_not_found(): void {
		// Adapter says the post has Article schema, but get_post() finds nothing.
		$writer  = $this->makeWriter();
		$adapter = $this->makeAdapter( array( 99 => array( 'Article' => array() ) ) );

		$result = REST_Controller::handle_schema_repair( array( 'post_ids' => array( 99 ) ), $writer, $adapter );

		$this->assertSame( array(), $result['applied'] );
		$this->assertSame( array( array( 'post_id' => 99, 'reason' => 'post_not_found' ) ), $result['skipped'] );
		$this->assertSame( array(), $writer->calls );
	}

	public function test_non_article_schema_is_skipped_unsupported_type(): void {
		$this->seedPost( 10 );
		$writer  = $this->makeWriter();
		$adapter = $this->makeAdapter( array( 10 => array( 'FAQPage' => array( 'mainEntity' => array() ) ) ) );

		$result = REST_Controller::handle_schema_repair( array( 'post_ids' => array( 10 ) ), $writer, $adapter );

		$this->assertSame( array(), $result['applied'] );
		$this->assertSame(
			array( array( 'post_id' => 10, 'type' => 'FAQPage', 'reason' => 'unsupported_type' ) ),
			$result['skipped']
		);
		$this->assertSame( array(), $writer->calls );
	}

	public function test_already_valid_article_yields_no_write_and_already_valid_skip(): void {
		$this->seedPost( 10 );
		$writer  = $this->makeWriter();
		$body    = array(
			'headline'      => 'Existing headline',
			'image'         => 'https://test.example/existing.jpg',
			'datePublished' => '2025-12-31T00:00:00+00:00',
			'dateModified'  => '2026-01-01T00:00:00+00:00',
			'author'        => array( '@type' => 'Person', 'name' => 'Someone' ),
			'publisher'     => array(
				'@type' => 'Organization',
				'name'  => 'S',
				'logo'  => array( '@type' => 'ImageObject', 'url' => 'https://test.example/l.png' ),
			),
		);
		$adapter = $this->makeAdapter( array( 10 => array( 'Article' => $body ) ) );

		$result = REST_Controller::handle_schema_repair( array( 'post_ids' => array( 10 ) ), $writer, $adapter );

		$this->assertSame( array(), $result['applied'] );
		$this->assertSame(
			array( array( 'post_id' => 10, 'type' => 'Article', 'reason' => 'already_valid' ) ),
			$result['skipped']
		);
		$this->assertSame( array(), $writer->calls );
	}

	public function test_successful_apply_backfills_missing_fields_and_keeps_originals(): void {
		$this->seedPost( 10, 'Hello World' );
		$writer  = $this->makeWriter( array( 'status' => 'applied', 'history_id' => 321 ) );
		$body    = array(
			'description' => 'kept as-is',
			'author'      => array( '@type' => 'Person', 'name' => 'Existing Author' ),
		);
		$adapter = $this->makeAdapter( array( 10 => array( 'Article' => $body ) ) );

		$result = REST_Controller::handle_schema_repair( array( 'post_ids' => array( 10 ) ), $writer, $adapter );

		$this->assertCount( 1, $result['applied'] );
		$this->assertSame( 10, $result['applied'][0]['post_id'] );
		$this->assertSame( 'Article', $result['applied'][0]['type'] );
		$this->assertSame( 321, $result['applied'][0]['history_id'] );
		$this->assertEqualsCanonicalizing(
			array( 'headline', 'image', 'datePublished', 'dateModified', 'publisher' ),
			$result['applied'][0]['added_fields']
		);
		$this->assertSame( array(), $result['skipped'] );

		// The body handed to the writer is the merged one: originals + patch.
		$this->assertCount( 1, $writer->calls );
		$call = $writer->calls[0];
		$this->assertSame( 10, $call['post_id'] );
		$this->assertSame( 'Article', $call['type'] );
		$this->assertTrue( $call['overwrite_existing'] );
		$this->assertSame( 5, $call['user_id'] );
		$merged = $call['jsonld'];
		$this->assertSame( 'kept as-is', $merged['description'] );
		$this->assertSame( array( '@type' => 'Person', 'name' => 'Existing Author' ), $merged['author'] );
		$this->assertSame( 'Hello World', $merged['headline'] );
		$this->assertSame( 'https://test.example/featured.jpg', $merged['image'] );
		$this->assertSame(
			array(
				'@type' => 'Organization',
				'name'  => 'Test Site',
				'logo'  => array( '@type' => 'ImageObject', 'url' => 'https://test.example/logo.png' ),
			),
			$merged['publisher']
		);
	}

	public function test_writer_failure_reason_surfaces_in_skipped(): void {
		$this->seedPost( 10 );
		$writer  = $this->makeWriter( array( 'status' => 'skipped', 'reason' => 'no_adapter' ) );
		$adapter = $this->makeAdapter( array( 10 => array( 'Article' => array( 'description' => 'd' ) ) ) );

		$result = REST_Controller::handle_schema_repair( array( 'post_ids' => array( 10 ) ), $writer, $adapter );

		$this->assertSame( array(), $result['applied'] );
		$this->assertContains(
			array( 'post_id' => 10, 'type' => 'Article', 'reason' => 'no_adapter' ),
			$result['skipped']
		);
	}

	public function test_exception_in_one_post_does_not_stop_siblings(): void {
		$this->seedPost( 10 );
		$this->seedPost( 11 );
		$writer  = $this->makeWriter();
		$adapter = new class {
			public function list_schemas( int $post_id ): array {
				if ( $post_id === 10 ) {
					throw new \RuntimeException( 'adapter exploded' );
				}
				return array( 'Article' => array( 'description' => 'd' ) );
			}
			public function get_schema( int $post_id, string $type ): ?array {
				return array( 'description' => 'd' );
			}
		};

		$result = REST_Controller::handle_schema_repair( array( 'post_ids' => array( 10, 11 ) ), $writer, $adapter );

		$this->assertContains(
			array( 'post_id' => 10, 'reason' => 'exception', 'message' => 'adapter exploded' ),
			$result['skipped']
		);
		// Sibling post 11 was still repaired.
		$this->assertCount( 1, $result['applied'] );
		$this->assertSame( 11, $result['applied'][0]['post_id'] );
	}
}
