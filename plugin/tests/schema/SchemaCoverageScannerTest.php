<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Schema;

use PHPUnit\Framework\TestCase;
use SeoAgent\Adapters\Fallback_Schema_Adapter;
use SeoAgent\Schema\Schema_Coverage_Scanner;

final class SchemaCoverageScannerTest extends TestCase {

	private function makePost( int $id, string $title, string $body ): object {
		return (object) array(
			'ID'           => $id,
			'post_title'   => $title,
			'post_content' => $body,
			'post_status'  => 'publish',
			'post_type'    => 'post',
		);
	}

	private function makeAdapter(): Fallback_Schema_Adapter {
		$store = array();
		return new Fallback_Schema_Adapter(
			reader:  static function ( int $id, string $k ) use ( &$store ): ?array {
				return $store[ "{$id}:{$k}" ] ?? null;
			},
			writer:  static function ( int $id, string $k, array $v ) use ( &$store ): void {
				$store[ "{$id}:{$k}" ] = $v;
			},
			deleter: static function ( int $id, string $k ) use ( &$store ): void {
				unset( $store[ "{$id}:{$k}" ] );
			},
			keys_for_post: static function ( int $id ) use ( &$store ): array {
				$prefix = "{$id}:_seoagent_schema_";
				$out    = array();
				foreach ( $store as $k => $_ ) {
					if ( str_starts_with( $k, $prefix ) ) {
						$out[] = substr( $k, strlen( $prefix ) );
					}
				}
				return $out;
			},
		);
	}

	public function test_empty_scan_returns_empty_dto(): void {
		$scanner = new Schema_Coverage_Scanner(
			query: static fn ( int $offset, int $limit ): array => array(),
			adapter: $this->makeAdapter(),
			permalink: static fn ( int $id ): string => "https://x/{$id}",
		);
		$dto     = $scanner->scan( post_type: 'post', limit: 50, cursor: null );

		$this->assertSame( array(), $dto->posts );
		$this->assertNull( $dto->next_cursor );
		$this->assertSame( 0, $dto->totals['total_scanned'] );
	}

	public function test_post_with_no_schema_yields_all_gaps(): void {
		$posts   = array( $this->makePost( 1, 'Hello', 'Body without questions.' ) );
		$scanner = new Schema_Coverage_Scanner(
			query: static fn ( int $o, int $l ) => $posts,
			adapter: $this->makeAdapter(),
			permalink: static fn ( int $id ): string => "https://x/{$id}",
		);
		$dto     = $scanner->scan( post_type: 'post', limit: 50, cursor: null );

		$this->assertCount( 1, $dto->posts );
		$row = $dto->posts[0];
		$this->assertSame( 1, $row->post_id );
		$this->assertSame( array(), $row->current );
		$this->assertContains( 'Article', $row->candidates );
		$this->assertNotContains( 'FAQPage', $row->candidates );
		$this->assertNotContains( 'HowTo', $row->candidates );
	}

	public function test_faq_heuristic_detects_two_question_h2s(): void {
		$body    = '<h2>What is foo?</h2><p>Foo is bar.</p><h2>Why bar?</h2><p>Because.</p>';
		$posts   = array( $this->makePost( 2, 'FAQ post', $body ) );
		$scanner = new Schema_Coverage_Scanner(
			query: static fn ( int $o, int $l ) => $posts,
			adapter: $this->makeAdapter(),
			permalink: static fn ( int $id ): string => "https://x/{$id}",
		);
		$dto     = $scanner->scan( post_type: 'post', limit: 50, cursor: null );

		$this->assertContains( 'FAQPage', $dto->posts[0]->candidates );
	}

	public function test_faq_heuristic_rejects_single_question_h2(): void {
		$body    = '<h2>What is foo?</h2><p>Foo is bar.</p>';
		$posts   = array( $this->makePost( 3, 'Article post', $body ) );
		$scanner = new Schema_Coverage_Scanner(
			query: static fn ( int $o, int $l ) => $posts,
			adapter: $this->makeAdapter(),
			permalink: static fn ( int $id ): string => "https://x/{$id}",
		);
		$dto     = $scanner->scan( post_type: 'post', limit: 50, cursor: null );

		$this->assertNotContains( 'FAQPage', $dto->posts[0]->candidates );
	}

	public function test_howto_heuristic_detects_ordered_list_three_items(): void {
		$body    = '<ol><li>First</li><li>Second</li><li>Third</li></ol>';
		$posts   = array( $this->makePost( 4, 'Guide', $body ) );
		$scanner = new Schema_Coverage_Scanner(
			query: static fn ( int $o, int $l ) => $posts,
			adapter: $this->makeAdapter(),
			permalink: static fn ( int $id ): string => "https://x/{$id}",
		);
		$dto     = $scanner->scan( post_type: 'post', limit: 50, cursor: null );

		$this->assertContains( 'HowTo', $dto->posts[0]->candidates );
	}

	public function test_cursor_pagination_returns_next_when_full_page(): void {
		$call  = 0;
		$query = function ( int $offset, int $limit ) use ( &$call ): array {
			++$call;
			if ( $call === 1 ) {
				$out = array();
				for ( $i = 1; $i <= 50; $i++ ) {
					$out[] = (object) array(
						'ID'           => $i,
						'post_title'   => "p{$i}",
						'post_content' => '',
						'post_status'  => 'publish',
						'post_type'    => 'post',
					);
				}
				return $out;
			}
			return array();
		};
		$scanner = new Schema_Coverage_Scanner(
			query: $query,
			adapter: $this->makeAdapter(),
			permalink: static fn ( int $id ): string => "https://x/{$id}",
		);
		$dto     = $scanner->scan( post_type: 'post', limit: 50, cursor: null );

		$this->assertCount( 50, $dto->posts );
		$this->assertNotNull( $dto->next_cursor );
		$this->assertSame( '50', $dto->next_cursor );
	}

	public function test_totals_count_with_any_and_with_recommended(): void {
		$adapter = $this->makeAdapter();
		$adapter->set_schema(
			10,
			'Article',
			array(
				'headline'      => 'h',
				'image'         => 'i',
				'datePublished' => 'd',
				'author'        => array( 'name' => 'a' ),
			)
		);

		$posts   = array(
			$this->makePost( 10, 'Has Article', '' ),
			$this->makePost( 11, 'No schema', '' ),
		);
		$scanner = new Schema_Coverage_Scanner(
			query: static fn ( int $o, int $l ) => $posts,
			adapter: $adapter,
			permalink: static fn ( int $id ): string => "https://x/{$id}",
		);
		$dto     = $scanner->scan( post_type: 'post', limit: 50, cursor: null );

		$this->assertSame( 2, $dto->totals['total_scanned'] );
		$this->assertSame( 1, $dto->totals['with_any'] );
		$this->assertSame( 1, $dto->totals['with_recommended'] );
	}

	public function test_scanner_short_circuits_adapter_when_has_any_false(): void {
		$listCalls = 0;
		$adapter   = new Fallback_Schema_Adapter(
			reader:  static fn ( int $id, string $k ): ?array => null,
			writer:  static function (): void {},
			deleter: static function (): void {},
			keys_for_post: function ( int $id ) use ( &$listCalls ): array {
				++$listCalls;
				return array();
			},
		);
		$posts     = array(
			$this->makePost( 20, 'x', '' ),
			$this->makePost( 21, 'y', '' ),
		);
		$scanner   = new Schema_Coverage_Scanner(
			query: static fn ( int $o, int $l ) => $posts,
			adapter: $adapter,
			permalink: static fn ( int $id ): string => "https://x/{$id}",
		);
		$scanner->scan( post_type: 'post', limit: 50, cursor: null );

		$this->assertSame( 2, $listCalls );
	}
}
