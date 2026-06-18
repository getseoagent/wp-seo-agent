<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-hreflang-issue.php';
require_once __DIR__ . '/class-hreflang-cluster.php';
require_once __DIR__ . '/class-bcp47-validator.php';

/**
 * Pure classifier. Walks each crawl-set page's Hreflang_Cluster and
 * applies six independent rules — a single page may emit several issues
 * of different types (there is no precedence chain).
 *
 * Reciprocity (rule 2) and dead-alternate (rule 3) need the alternate's
 * own cluster; the auditor dual-fetches those. An alternate whose cluster
 * was never fetched (fetch cap) is treated as unverified — NOT an issue.
 */
final class Hreflang_Classifier {

	public function __construct(
		private readonly Bcp47_Validator $validator,
	) {}

	/**
	 * @param array<string, Hreflang_Cluster> $clusters   every fetched page, keyed by canonical URL
	 * @param list<string>                    $audit_urls crawl-set URLs to evaluate as audit subjects
	 * @return list<Hreflang_Issue>
	 */
	public function classify( array $clusters, array $audit_urls ): array {
		$issues = array();
		foreach ( $audit_urls as $url ) {
			$cluster = $clusters[ $url ] ?? null;
			if ( null === $cluster ) {
				continue;
			}
			foreach ( $this->classify_cluster( $cluster, $clusters ) as $issue ) {
				$issues[] = $issue;
			}
		}
		return $issues;
	}

	/**
	 * @param array<string, Hreflang_Cluster> $clusters
	 * @return list<Hreflang_Issue>
	 */
	private function classify_cluster( Hreflang_Cluster $cluster, array $clusters ): array {
		$tags = $cluster->tags;
		if ( array() === $tags ) {
			return array();
		}

		$page   = $cluster->page_url;
		$issues = array();

		// Rule 1 — invalid_locale.
		foreach ( $tags as $tag ) {
			if ( ! $this->validator->is_valid( $tag->locale ) ) {
				$issues[] = new Hreflang_Issue(
					issue_type:    'invalid_locale',
					page_url:      $page,
					locale:        $tag->locale,
					alternate_url: $tag->href,
					detail:        sprintf( "hreflang value '%s' is not valid BCP 47", $tag->locale ),
				);
			}
		}

		// Rule 4 — duplicate_hreflang.
		$by_locale = array();
		foreach ( $tags as $tag ) {
			$by_locale[ $tag->locale ][] = $tag->href;
		}
		foreach ( $by_locale as $locale => $hrefs ) {
			if ( count( $hrefs ) < 2 ) {
				continue;
			}
			$unique   = array_values( array_unique( $hrefs ) );
			$detail   = 1 === count( $unique )
				? sprintf( "locale '%s' declared %d times (redundant — same URL)", $locale, count( $hrefs ) )
				: sprintf( "locale '%s' declared with conflicting URLs: %s", $locale, implode( ', ', $unique ) );
			$issues[] = new Hreflang_Issue(
				issue_type:    'duplicate_hreflang',
				page_url:      $page,
				locale:        (string) $locale,
				alternate_url: null,
				detail:        $detail,
			);
		}

		// Rule 6 — hreflang_on_single_language: no tag points to a distinct alternate.
		$distinct_alternates = array();
		foreach ( $tags as $tag ) {
			if ( $tag->href !== $page ) {
				$distinct_alternates[ $tag->href ] = true;
			}
		}
		if ( array() === $distinct_alternates ) {
			$issues[] = new Hreflang_Issue(
				issue_type:    'hreflang_on_single_language',
				page_url:      $page,
				locale:        null,
				alternate_url: null,
				detail:        'page declares hreflang tags but none point to a distinct alternate URL',
			);
			return $issues; // Rules 2/3/5 are moot with no real alternates.
		}

		// Rule 5 — missing_x_default: >=2 distinct non-x-default locales, no x-default.
		$real_locales  = array();
		$has_x_default = false;
		foreach ( $tags as $tag ) {
			if ( 'x-default' === $tag->locale ) {
				$has_x_default = true;
			} else {
				$real_locales[ $tag->locale ] = true;
			}
		}
		if ( count( $real_locales ) >= 2 && ! $has_x_default ) {
			$issues[] = new Hreflang_Issue(
				issue_type:    'missing_x_default',
				page_url:      $page,
				locale:        null,
				alternate_url: null,
				detail:        'multilingual page (>=2 hreflang languages) has no x-default tag',
			);
		}

		// Rules 2 & 3 — per real alternate tag.
		foreach ( $tags as $tag ) {
			if ( 'x-default' === $tag->locale || $tag->href === $page ) {
				continue;
			}
			$alt = $clusters[ $tag->href ] ?? null;
			if ( null === $alt ) {
				continue; // Unverified — alternate never fetched.
			}

			// Rule 3 — dead_alternate.
			if ( $alt->http_status < 200 || $alt->http_status >= 300 ) {
				$issues[] = new Hreflang_Issue(
					issue_type:    'dead_alternate',
					page_url:      $page,
					locale:        $tag->locale,
					alternate_url: $tag->href,
					detail:        sprintf( 'alternate URL responded HTTP %d', $alt->http_status ),
				);
				continue; // Dead — return-tag check is moot.
			}

			// Rule 2 — missing_return_tag.
			$has_return = false;
			foreach ( $alt->tags as $alt_tag ) {
				if ( $alt_tag->href === $page ) {
					$has_return = true;
					break;
				}
			}
			if ( ! $has_return ) {
				$issues[] = new Hreflang_Issue(
					issue_type:    'missing_return_tag',
					page_url:      $page,
					locale:        $tag->locale,
					alternate_url: $tag->href,
					detail:        'alternate does not declare a return hreflang back to this page',
				);
			}
		}

		return $issues;
	}
}
