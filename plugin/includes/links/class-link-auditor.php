<?php
declare(strict_types=1);

namespace SeoAgent\Links;

use SeoAgent\Redirects\Redirect_Graph;
use SeoAgent\Redirects\Redirect_Graph_Builder;
use SeoAgent\Redirects\Redirect_Rule;
use SeoAgent\URL_Status_Checker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-link-audit.php';
require_once __DIR__ . '/class-link-issue.php';
require_once __DIR__ . '/class-link-extractor.php';
require_once __DIR__ . '/class-link-classifier.php';
require_once __DIR__ . '/../redirects/class-redirect-graph.php';
require_once __DIR__ . '/../redirects/class-redirect-graph-builder.php';
require_once __DIR__ . '/../redirects/class-redirect-rule.php';
require_once __DIR__ . '/../class-url-status-checker.php';

/**
 * Orchestrator: walks published posts in `$post_types` ordered by
 * post_modified DESC, extracts URLs, dedupes globally, probes via the
 * injected URL_Status_Checker (with a cold-probe cap), classifies each
 * (post_id, url) pair, and assembles a Link_Audit.
 *
 * The cold-probe budget is shared across original-URL probes AND terminal
 * probes for graph-source URLs with non-self terminals. When the cap is
 * hit, every (post_id, url) pair we hadn't yet probed becomes an
 * `unprobed` issue so the React card can surface the continuation hint.
 *
 * Closure-DI for all WP globals (lesson from plan-14): the test seam is
 * one constructor call away.
 */
final class Link_Auditor {

	public const SAMPLE_CAP      = 5;
	public const MAX_COLD_PROBES = 50;

	/** @var list<string> */
	private const SAMPLE_PRIORITY = array( 'chain_url', 'broken_internal', 'broken_external', 'unprobed' );

	/**
	 * @param \Closure(array<int, string>): list<object> $get_posts      function(post_types) → posts (with ID, post_title, post_content, post_modified)
	 * @param \Closure(): Redirect_Graph                 $graph_builder  factory closure (cached upstream)
	 */
	public function __construct(
		private readonly \Closure $get_posts,
		private readonly Link_Extractor $extractor,
		private readonly Link_Classifier $classifier,
		private readonly URL_Status_Checker $status_checker,
		private readonly \Closure $graph_builder,
		private readonly int $cold_probe_cap = self::MAX_COLD_PROBES
	) {}

	/**
	 * @param list<string> $post_types
	 */
	public function audit( array $post_types ): Link_Audit {
		$posts = ( $this->get_posts )( $post_types );
		$graph = ( $this->graph_builder )();

		// Build the collapse map once — O(N) traversal, memoized inside the graph.
		// Used as a cheap "is this URL a non-terminal graph source?" lookup.
		$collapse_map = $graph->collapse();

		// 1. Extract per-post {url => {count, link_text}}.
		$per_post    = array();
		$post_titles = array();
		$errors      = array();
		foreach ( $posts as $post ) {
			$pid                 = (int) $post->ID;
			$post_titles[ $pid ] = (string) $post->post_title;
			try {
				$extracted = $this->extractor->extract( (string) $post->post_content );
			} catch ( \Throwable $e ) {
				$errors[]  = sprintf( 'post %d: %s', $pid, $e->getMessage() );
				$extracted = array();
			}
			$per_post[ $pid ] = $extracted;
		}

		// 2. Build unique URL set across all posts (order preserved by walk).
		$unique_urls = array();
		foreach ( $per_post as $urls ) {
			foreach ( $urls as $url => $_meta ) {
				$unique_urls[ $url ] = true;
			}
		}
		$unique_urls = array_keys( $unique_urls );

		// 3. Probe phase — track cache hits + cold probes against the shared budget.
		// $statuses is keyed by URL, value is the HTTP code (int) or null if unprobed.
		$statuses = array();
		$cold     = 0;
		$cached   = 0;
		$cap_hit  = false;
		// remaining_uncached counts DISTINCT urls left unprobed, not probe slots:
		// a url can leave both an original-probe AND a terminal-probe unfilled.
		$remaining_urls = array();

		foreach ( $unique_urls as $url ) {
			if ( $cap_hit ) {
				$statuses[ $url ]       = null;
				$remaining_urls[ $url ] = true;
				continue;
			}

			$cached_value = $this->status_checker->cached_status( $url );
			if ( null !== $cached_value ) {
				++$cached;
				$statuses[ $url ] = $cached_value;
				continue;
			}

			$status           = $this->status_checker->check_single( $url );
			$statuses[ $url ] = $status->http_code;
			++$cold;

			if ( $cold >= $this->cold_probe_cap ) {
				$cap_hit = true;
			}
		}

		// 4. Terminal probes for graph sources with non-self terminals — same shared budget.
		$terminal_statuses = array();
		foreach ( $unique_urls as $url ) {
			if ( ! isset( $collapse_map[ $url ] ) ) {
				continue;
			}
			$terminal = $collapse_map[ $url ];
			if ( $terminal === $url ) {
				continue;
			}

			if ( $cap_hit ) {
				$terminal_statuses[ $url ] = null;
				$remaining_urls[ $url ]    = true;
				continue;
			}

			$cached_value = $this->status_checker->cached_status( $terminal );
			if ( null !== $cached_value ) {
				++$cached;
				$terminal_statuses[ $url ] = $cached_value;
				continue;
			}

			$status                    = $this->status_checker->check_single( $terminal );
			$terminal_statuses[ $url ] = $status->http_code;
			++$cold;

			if ( $cold >= $this->cold_probe_cap ) {
				$cap_hit = true;
			}
		}

		// 5. Classify each (post_id, url) pair.
		$issues = array();
		foreach ( $per_post as $pid => $urls ) {
			foreach ( $urls as $url => $meta ) {
				$original_status = $statuses[ $url ] ?? null;
				$terminal_status = $terminal_statuses[ $url ] ?? null;

				$result = $this->classifier->classify(
					url:             $url,
					original_status: $original_status,
					terminal_status: $terminal_status,
					graph:           $graph,
				);

				if ( 'ok' === $result['classification'] ) {
					continue;
				}

				$issues[] = new Link_Issue(
					post_id:         $pid,
					post_title:      $post_titles[ $pid ],
					original_url:    $url,
					classification:  $result['classification'],
					terminal_url:    $result['terminal_url'],
					original_status: $original_status,
					terminal_status: $terminal_status,
					link_text:       (string) $meta['link_text'],
				);
			}
		}

		// 6. Sample selection — up to SAMPLE_CAP, prefer 1 per type then round-robin.
		$samples = $this->select_samples( $issues );

		return new Link_Audit(
			scanned_posts:      count( $posts ),
			unique_urls:        count( $unique_urls ),
			cached_hits:        $cached,
			cold_probes:        $cold,
			probe_cap_hit:      $cap_hit,
			issues:             $issues,
			samples:            $samples,
			errors:             $errors,
			remaining_uncached: count( $remaining_urls ),
		);
	}

	/**
	 * Deterministic sample picker. Sort issues by (post_id, original_url),
	 * then pull one of each type in priority order, then fill remaining
	 * slots via round-robin until SAMPLE_CAP or sources exhausted.
	 *
	 * @param  list<Link_Issue> $issues
	 * @return list<Link_Issue>
	 */
	private function select_samples( array $issues ): array {
		if ( $issues === array() ) {
			return array();
		}

		// Deterministic order: post_id ASC, original_url ASC.
		$sorted = $issues;
		usort(
			$sorted,
			static function ( Link_Issue $a, Link_Issue $b ): int {
				return array( $a->post_id, $a->original_url ) <=> array( $b->post_id, $b->original_url );
			}
		);

		$by_type = array(
			'chain_url'       => array(),
			'broken_internal' => array(),
			'broken_external' => array(),
			'unprobed'        => array(),
		);
		foreach ( $sorted as $issue ) {
			$by_type[ $issue->classification ][] = $issue;
		}

		$samples       = array();
		$samples_count = 0;
		// Pass 1: one per type, in priority order.
		foreach ( self::SAMPLE_PRIORITY as $type ) {
			if ( $samples_count >= self::SAMPLE_CAP ) {
				break;
			}
			if ( $by_type[ $type ] !== array() ) {
				$samples[] = array_shift( $by_type[ $type ] );
				++$samples_count;
			}
		}

		// Pass 2: round-robin fill remaining slots until cap reached or all sources exhausted.
		$keep_filling = $samples_count < self::SAMPLE_CAP;
		while ( $keep_filling ) {
			$picked = false;
			foreach ( self::SAMPLE_PRIORITY as $type ) {
				if ( $samples_count >= self::SAMPLE_CAP ) {
					break;
				}
				if ( $by_type[ $type ] !== array() ) {
					$samples[] = array_shift( $by_type[ $type ] );
					++$samples_count;
					$picked = true;
				}
			}
			$keep_filling = $picked && $samples_count < self::SAMPLE_CAP;
		}

		return $samples;
	}

	/**
	 * Production wiring: bind WP globals to closures.
	 *
	 * @param Redirect_Graph_Builder $builder         pre-wired graph builder (sources injected by caller)
	 * @param int                    $cold_probe_cap  shared probe budget per audit call
	 */
	public static function wire_with_wordpress(
		Redirect_Graph_Builder $builder,
		int $cold_probe_cap = self::MAX_COLD_PROBES
	): self {
		$site_url      = static fn (): string => function_exists( 'site_url' ) ? site_url() : '';
		$normalize_url = static fn ( string $u ): string => Redirect_Rule::normalize_url( $u );

		$extractor  = new Link_Extractor( site_url: $site_url, normalize_url: $normalize_url );
		$classifier = new Link_Classifier( site_url: $site_url );
		$checker    = URL_Status_Checker::wire_with_wordpress();
		$graph_fn   = static fn (): Redirect_Graph => $builder->build();
		$get_posts  = static function ( array $post_types ): array {
			global $wpdb;
			if ( $post_types === array() ) {
				return array();
			}
			$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
			// $wpdb->posts is a WP-managed identifier; $placeholders is a comma-joined list of '%s' tokens
			// whose count exactly matches the variadic args below — both are controlled inputs, not user data.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$query = "SELECT ID, post_title, post_content, post_modified FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders}) ORDER BY post_modified DESC";
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $wpdb->prepare( $query, ...$post_types ) );
			return is_array( $rows ) ? $rows : array();
		};

		return new self(
			get_posts:      $get_posts,
			extractor:      $extractor,
			classifier:     $classifier,
			status_checker: $checker,
			graph_builder:  $graph_fn,
			cold_probe_cap: $cold_probe_cap,
		);
	}
}
