<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

use SeoAgent\Links\Link_Extractor;
use SeoAgent\Redirects\Redirect_Rule;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-hreflang-audit.php';
require_once __DIR__ . '/class-hreflang-issue.php';
require_once __DIR__ . '/class-hreflang-cluster.php';
require_once __DIR__ . '/class-hreflang-tag.php';
require_once __DIR__ . '/class-hreflang-extractor.php';
require_once __DIR__ . '/class-hreflang-classifier.php';
require_once __DIR__ . '/class-head-fetcher.php';
require_once __DIR__ . '/class-bcp47-validator.php';
require_once __DIR__ . '/../links/class-link-extractor.php';
require_once __DIR__ . '/../redirects/class-redirect-rule.php';

/**
 * Orchestrator: walks published post/page permalinks, fetches each
 * page's <head>, builds Hreflang_Cluster objects, dual-fetches declared
 * alternates not yet seen (shared MAX_PAGE_FETCHES budget), classifies,
 * and assembles a Hreflang_Audit.
 *
 * Closure-DI for all WP globals — hermetic in tests.
 */
final class Hreflang_Auditor {

	public const SAMPLE_CAP       = 5;
	public const MAX_PAGE_FETCHES = 30;

	/** @var list<string> */
	private const SAMPLE_PRIORITY = array(
		'invalid_locale',
		'missing_return_tag',
		'dead_alternate',
		'duplicate_hreflang',
		'missing_x_default',
		'hreflang_on_single_language',
	);

	/**
	 * @param \Closure(list<string>): list<object> $get_pages function(post_types) → list of {url, title}
	 */
	public function __construct(
		private readonly \Closure $get_pages,
		private readonly Head_Fetcher $fetcher,
		private readonly Hreflang_Extractor $extractor,
		private readonly Hreflang_Classifier $classifier,
		private readonly int $max_page_fetches = self::MAX_PAGE_FETCHES,
	) {}

	/**
	 * @param list<string> $post_types
	 */
	public function audit( array $post_types ): Hreflang_Audit {
		$pages = ( $this->get_pages )( $post_types );

		$clusters       = array(); // url => Hreflang_Cluster
		$errors         = array();
		$cold           = 0;
		$cached         = 0;
		$cap_hit        = false;
		$remaining_urls = array();

		// Phase 1 — fetch every crawl-set page.
		foreach ( $pages as $page ) {
			$url = (string) $page->url;
			if ( isset( $clusters[ $url ] ) ) {
				continue;
			}
			if ( $cap_hit ) {
				$remaining_urls[ $url ] = true;
				continue;
			}
			[ $cluster, $was_cold ] = $this->fetch_cluster( $url );
			$clusters[ $url ]       = $cluster;
			$was_cold ? ++$cold : ++$cached;
			if ( $cluster->http_status < 200 || $cluster->http_status >= 300 ) {
				$errors[] = sprintf( 'page %s: fetch failed (HTTP %d)', $url, $cluster->http_status );
			}
			if ( $cold >= $this->max_page_fetches ) {
				$cap_hit = true;
			}
		}

		// Phase 2 — dual-fetch declared alternates not already fetched.
		$alternate_urls = array();
		foreach ( $clusters as $cluster ) {
			foreach ( $cluster->tags as $tag ) {
				if ( ! isset( $clusters[ $tag->href ] ) ) {
					$alternate_urls[ $tag->href ] = true;
				}
			}
		}
		foreach ( array_keys( $alternate_urls ) as $url ) {
			if ( isset( $clusters[ $url ] ) ) {
				continue;
			}
			if ( $cap_hit ) {
				$remaining_urls[ $url ] = true;
				continue;
			}
			[ $cluster, $was_cold ] = $this->fetch_cluster( $url );
			$clusters[ $url ]       = $cluster;
			$was_cold ? ++$cold : ++$cached;
			if ( $cold >= $this->max_page_fetches ) {
				$cap_hit = true;
			}
		}

		// Classify — crawl-set pages are the audit subjects.
		$audit_urls = array();
		foreach ( $pages as $page ) {
			$audit_urls[] = (string) $page->url;
		}
		$issues  = $this->classifier->classify( $clusters, $audit_urls );
		$samples = $this->select_samples( $issues );

		return new Hreflang_Audit(
			scanned_pages:       count( $pages ),
			fetched_pages:       count( $clusters ),
			cached_hits:         $cached,
			cold_fetches:        $cold,
			fetch_cap_hit:       $cap_hit,
			issues:              $issues,
			samples:             $samples,
			errors:              $errors,
			remaining_unfetched: count( $remaining_urls ),
		);
	}

	/**
	 * @return array{0: Hreflang_Cluster, 1: bool}  cluster + was-cold flag
	 */
	private function fetch_cluster( string $url ): array {
		$result = $this->fetcher->fetch( $url );
		$tags   = array();
		if ( is_string( $result['head_html'] ) ) {
			$tags = $this->extractor->extract( $result['head_html'] );
		}
		$cluster = new Hreflang_Cluster(
			page_url:    $url,
			http_status: (int) $result['status'],
			tags:        $tags,
		);
		return array( $cluster, ! $result['from_cache'] );
	}

	/**
	 * Deterministic sample picker: sort by (issue_type priority, page_url),
	 * one per type then round-robin until SAMPLE_CAP.
	 *
	 * @param  list<Hreflang_Issue> $issues
	 * @return list<Hreflang_Issue>
	 */
	private function select_samples( array $issues ): array {
		if ( array() === $issues ) {
			return array();
		}

		$by_type = array();
		foreach ( self::SAMPLE_PRIORITY as $type ) {
			$by_type[ $type ] = array();
		}
		foreach ( $issues as $issue ) {
			$by_type[ $issue->issue_type ][] = $issue;
		}
		foreach ( $by_type as $type => $list ) {
			usort(
				$by_type[ $type ],
				static fn ( Hreflang_Issue $a, Hreflang_Issue $b ): int => $a->page_url <=> $b->page_url
			);
		}

		$samples = array();
		// Pass 1: one per type.
		foreach ( self::SAMPLE_PRIORITY as $type ) {
			if ( count( $samples ) >= self::SAMPLE_CAP ) {
				break;
			}
			if ( array() !== $by_type[ $type ] ) {
				$samples[] = array_shift( $by_type[ $type ] );
			}
		}
		// Pass 2: round-robin fill.
		$keep_filling = count( $samples ) < self::SAMPLE_CAP;
		while ( $keep_filling ) {
			$picked = false;
			foreach ( self::SAMPLE_PRIORITY as $type ) {
				if ( count( $samples ) >= self::SAMPLE_CAP ) {
					break;
				}
				if ( array() !== $by_type[ $type ] ) {
					$samples[] = array_shift( $by_type[ $type ] );
					$picked    = true;
				}
			}
			$keep_filling = $picked && count( $samples ) < self::SAMPLE_CAP;
		}

		return $samples;
	}

	/**
	 * Production wiring: bind WP globals to closures.
	 */
	public static function wire_with_wordpress( int $max_page_fetches = self::MAX_PAGE_FETCHES ): self {
		$site_url      = static fn (): string => function_exists( 'site_url' ) ? site_url() : '';
		$normalize_url = static fn ( string $u ): string => Redirect_Rule::normalize_url( $u );

		$extractor  = new Hreflang_Extractor( site_url: $site_url, normalize_url: $normalize_url );
		$classifier = new Hreflang_Classifier( new Bcp47_Validator() );
		$fetcher    = Head_Fetcher::wire_with_wordpress();

		$get_pages = static function ( array $post_types ) use ( $site_url, $normalize_url ): array {
			global $wpdb;
			if ( array() === $post_types ) {
				return array();
			}
			$placeholders = implode( ',', array_fill( 0, count( $post_types ), '%s' ) );
			// $wpdb->posts is a WP identifier; $placeholders is a controlled list of '%s' tokens.
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
			$query = "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders}) ORDER BY post_modified DESC";
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$rows  = $wpdb->get_results( $wpdb->prepare( $query, ...$post_types ) );
			$pages = array();
			foreach ( ( is_array( $rows ) ? $rows : array() ) as $row ) {
				$permalink = get_permalink( (int) $row->ID );
				if ( ! is_string( $permalink ) || '' === $permalink ) {
					continue;
				}
				$pages[] = (object) array(
					'url'   => Link_Extractor::canonicalize( $permalink, $site_url, $normalize_url ) ?? $normalize_url( $permalink ),
					'title' => (string) $row->post_title,
				);
			}
			return $pages;
		};

		return new self(
			get_pages:        $get_pages,
			fetcher:          $fetcher,
			extractor:        $extractor,
			classifier:       $classifier,
			max_page_fetches: $max_page_fetches,
		);
	}
}
