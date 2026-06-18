<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Links\Link_Auditor;
use SeoAgent\Links\Link_Audit;
use SeoAgent\Links\Link_Extractor;
use SeoAgent\Links\Link_Classifier;
use SeoAgent\Redirects\Redirect_Graph;
use SeoAgent\Redirects\Redirect_Rule;
use SeoAgent\URL_Status_Checker;

final class LinkAuditorTest extends TestCase {

	/**
	 * @param list<object> $posts                       {ID, post_title, post_content, post_modified}
	 * @param array<string, int> $url_to_code           url => http code
	 * @param list<array{0:string, 1:string}> $graph_rules  list of [source, target]
	 */
	private function build_auditor(
		array $posts = array(),
		array $url_to_code = array(),
		array $graph_rules = array(),
		int $cold_probe_cap = 50,
		?int &$graph_builder_calls = null
	): Link_Auditor {
		$rules = array();
		foreach ( $graph_rules as $row ) {
			$rules[] = new Redirect_Rule(
				source_url:    $row[0],
				target_url:    $row[1],
				status_code:   301,
				plugin_source: 'redirection',
				raw_row_id:    null,
				enabled:       true,
			);
		}
		$graph = new Redirect_Graph( $rules );

		$http = static function ( string $url, array $args ) use ( $url_to_code ): array {
			$code = $url_to_code[ $url ] ?? 200;
			return array( 'response' => array( 'code' => $code ), 'headers' => array(), 'body' => '' );
		};
		$cache_store = array();
		$checker = new URL_Status_Checker(
			http: $http,
			cache: array(
				'get' => static function ( string $key ) use ( &$cache_store ) {
					return $cache_store[ $key ] ?? false;
				},
				'set' => static function ( string $key, $value, int $ttl ) use ( &$cache_store ) {
					$cache_store[ $key ] = $value;
					return true;
				},
			),
			sleeper: static fn ( int $ms ) => null,
		);

		$normalize = static fn ( string $u ): string => rtrim( $u, '/' );
		$site_url  = static fn (): string => 'https://example.com';

		$extractor  = new Link_Extractor( site_url: $site_url, normalize_url: $normalize );
		$classifier = new Link_Classifier( site_url: $site_url );

		if ( $graph_builder_calls === null ) {
			$dummy = 0;
			$graph_builder_calls = &$dummy;
		}
		$builder = static function () use ( $graph, &$graph_builder_calls ): Redirect_Graph {
			$graph_builder_calls++;
			return $graph;
		};

		return new Link_Auditor(
			get_posts:      static fn ( array $post_types ): array => $posts,
			extractor:      $extractor,
			classifier:     $classifier,
			status_checker: $checker,
			graph_builder:  $builder,
			cold_probe_cap: $cold_probe_cap,
		);
	}

	public function test_single_post_with_chain_emits_one_issue(): void {
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 47, 'post_title' => 'Best', 'post_content' => '<a href="https://example.com/old">x</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array(
				'https://example.com/old' => 301,
				'https://example.com/new' => 200,
			),
			graph_rules: array( array( 'https://example.com/old', 'https://example.com/new' ) ),
		);

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertSame( 1, $audit->scanned_posts );
		$this->assertCount( 1, $audit->issues );
		$this->assertSame( 'chain_url', $audit->issues[0]->classification );
		$this->assertCount( 1, $audit->samples );
		$this->assertFalse( $audit->probe_cap_hit );
	}

	public function test_all_cached_no_cold_probes(): void {
		// Pre-seed cache by running audit once, then again — second run should be all cached.
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 1, 'post_title' => 't', 'post_content' => '<a href="https://example.com/a">x</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array( 'https://example.com/a' => 200 ),
		);
		$auditor->audit( array( 'post', 'page' ) );  // warms cache
		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertSame( 1, $audit->cached_hits );
		$this->assertSame( 0, $audit->cold_probes );
		$this->assertFalse( $audit->probe_cap_hit );
	}

	public function test_probe_cap_hit_marks_remaining_unprobed(): void {
		$posts = array();
		$url_to_code = array();
		for ( $i = 0; $i < 60; $i++ ) {
			$url = "https://example.com/p{$i}";
			$posts[] = (object) array( 'ID' => $i + 1, 'post_title' => "t{$i}", 'post_content' => "<a href=\"{$url}\">x</a>", 'post_modified' => '2026-05-01 00:00:00' );
			$url_to_code[ $url ] = 404;
		}
		$auditor = $this->build_auditor( posts: $posts, url_to_code: $url_to_code, cold_probe_cap: 50 );

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertTrue( $audit->probe_cap_hit );
		$this->assertSame( 50, $audit->cold_probes );
		$this->assertGreaterThan( 0, $audit->remaining_uncached );

		$unprobed_count = 0;
		foreach ( $audit->issues as $issue ) {
			if ( 'unprobed' === $issue->classification ) {
				$unprobed_count++;
			}
		}
		$this->assertGreaterThan( 0, $unprobed_count );
	}

	public function test_dedupe_across_posts_probed_once(): void {
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 1, 'post_title' => 'a', 'post_content' => '<a href="https://example.com/shared">x</a>', 'post_modified' => '2026-05-02 00:00:00' ),
				(object) array( 'ID' => 2, 'post_title' => 'b', 'post_content' => '<a href="https://example.com/shared">y</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array( 'https://example.com/shared' => 404 ),
		);

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertSame( 1, $audit->cold_probes );
		$this->assertSame( 1, $audit->unique_urls );
		$this->assertCount( 2, $audit->issues );  // one per post-occurrence
	}

	public function test_graph_builder_called_once_per_audit(): void {
		$calls = 0;
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 1, 'post_title' => 't', 'post_content' => '<a href="https://example.com/a">x</a><a href="https://example.com/b">y</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array( 'https://example.com/a' => 200, 'https://example.com/b' => 200 ),
			graph_builder_calls: $calls,
		);

		$auditor->audit( array( 'post', 'page' ) );

		$this->assertSame( 1, $calls );
	}

	public function test_dual_probe_for_graph_source_with_non_self_terminal(): void {
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 1, 'post_title' => 't', 'post_content' => '<a href="https://example.com/old">x</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array(
				'https://example.com/old' => 301,
				'https://example.com/new' => 200,
			),
			graph_rules: array( array( 'https://example.com/old', 'https://example.com/new' ) ),
		);

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertSame( 2, $audit->cold_probes );  // original + terminal both probed
	}

	public function test_single_probe_when_not_in_graph(): void {
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 1, 'post_title' => 't', 'post_content' => '<a href="https://example.com/x">x</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array( 'https://example.com/x' => 200 ),
		);

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertSame( 1, $audit->cold_probes );
	}

	public function test_sample_selection_one_per_type_when_possible(): void {
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 1, 'post_title' => 't', 'post_content' => '<a href="https://example.com/missing">a</a><a href="https://other.example/x">b</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array( 'https://example.com/missing' => 404, 'https://other.example/x' => 500 ),
		);

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertLessThanOrEqual( 5, count( $audit->samples ) );
		$types = array_map( static fn ( $i ) => $i->classification, $audit->samples );
		$this->assertContains( 'broken_internal', $types );
		$this->assertContains( 'broken_external', $types );
	}

	public function test_empty_post_list_returns_empty_audit(): void {
		$auditor = $this->build_auditor( posts: array() );

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertSame( 0, $audit->scanned_posts );
		$this->assertSame( array(), $audit->issues );
		$this->assertSame( array(), $audit->samples );
	}

	public function test_skips_ok_links_no_issue_emitted(): void {
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 1, 'post_title' => 't', 'post_content' => '<a href="https://example.com/healthy">x</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array( 'https://example.com/healthy' => 200 ),
		);

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertSame( array(), $audit->issues );
	}

	public function test_dom_fail_on_one_post_does_not_crash_audit(): void {
		// Malformed HTML on post 1 should still allow post 2 to be processed.
		$auditor = $this->build_auditor(
			posts: array(
				(object) array( 'ID' => 1, 'post_title' => 'bad', 'post_content' => "\x00\x01\x02 binary garbage", 'post_modified' => '2026-05-02 00:00:00' ),
				(object) array( 'ID' => 2, 'post_title' => 'good', 'post_content' => '<a href="https://example.com/good">x</a>', 'post_modified' => '2026-05-01 00:00:00' ),
			),
			url_to_code: array( 'https://example.com/good' => 404 ),
		);

		$audit = $auditor->audit( array( 'post', 'page' ) );

		$this->assertGreaterThanOrEqual( 1, count( $audit->issues ) );  // post 2 still classified
		$this->assertSame( 2, $audit->scanned_posts );
	}

	public function test_continuation_hint_populated_when_cap_hit(): void {
		$posts = array();
		for ( $i = 0; $i < 60; $i++ ) {
			$posts[] = (object) array( 'ID' => $i + 1, 'post_title' => 't', 'post_content' => "<a href=\"https://example.com/u{$i}\">x</a>", 'post_modified' => '2026-05-01 00:00:00' );
		}
		$auditor = $this->build_auditor( posts: $posts, cold_probe_cap: 50 );

		$audit = $auditor->audit( array( 'post', 'page' ) );
		$shape = $audit->to_array();

		$this->assertArrayHasKey( 'probe_continuation', $shape );
		$this->assertNotEmpty( $shape['probe_continuation']['next_offset_hint'] );
	}
}
