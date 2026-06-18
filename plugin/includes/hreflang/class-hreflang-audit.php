<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-hreflang-issue.php';

/**
 * Immutable audit-result DTO returned by Hreflang_Auditor::audit().
 * `samples` holds up to 5 deterministically-picked Hreflang_Issue objects.
 * to_array() is the wire format the audit_hreflang chat tool returns and
 * the React HreflangAuditCard binds against.
 */
final readonly class Hreflang_Audit {

	/**
	 * @param list<Hreflang_Issue> $issues
	 * @param list<Hreflang_Issue> $samples
	 * @param list<string>         $errors
	 */
	public function __construct(
		public int $scanned_pages,
		public int $fetched_pages,
		public int $cached_hits,
		public int $cold_fetches,
		public bool $fetch_cap_hit,
		public array $issues,
		public array $samples,
		public array $errors,
		public int $remaining_unfetched,
	) {}

	/**
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$by_type = array(
			'invalid_locale'              => 0,
			'missing_return_tag'          => 0,
			'dead_alternate'              => 0,
			'duplicate_hreflang'          => 0,
			'missing_x_default'           => 0,
			'hreflang_on_single_language' => 0,
		);
		foreach ( $this->issues as $issue ) {
			++$by_type[ $issue->issue_type ];
		}

		$shape = array(
			'ok'      => true,
			'summary' => array(
				'scanned_pages'  => $this->scanned_pages,
				'fetched_pages'  => $this->fetched_pages,
				'cached_hits'    => $this->cached_hits,
				'cold_fetches'   => $this->cold_fetches,
				'fetch_cap_hit'  => $this->fetch_cap_hit,
				'issues_by_type' => $by_type,
				'errors'         => $this->errors,
			),
			'samples' => array_map(
				static fn ( Hreflang_Issue $i ): array => $i->to_array(),
				$this->samples
			),
		);

		if ( $this->fetch_cap_hit ) {
			$shape['fetch_continuation'] = array(
				'remaining_unfetched' => $this->remaining_unfetched,
				'next_offset_hint'    => 'call audit_hreflang again — the 24h cache is warm now, the next run covers more pages',
			);
		}

		return $shape;
	}
}
