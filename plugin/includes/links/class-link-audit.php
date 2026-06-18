<?php
declare(strict_types=1);

namespace SeoAgent\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable audit-result DTO returned by Link_Auditor::audit(). Counts
 * are over all detected issues. `samples` holds up to 5 deterministically
 * picked Link_Issue objects (1 per type when possible, fallback proportional).
 *
 * to_array() emits the wire format consumed by the audit_broken_links
 * chat tool; the React LinkAuditCard binds against the same shape.
 */
final readonly class Link_Audit {

	/**
	 * @param list<Link_Issue> $issues
	 * @param list<Link_Issue> $samples
	 * @param list<string>     $errors
	 */
	public function __construct(
		public int $scanned_posts,
		public int $unique_urls,
		public int $cached_hits,
		public int $cold_probes,
		public bool $probe_cap_hit,
		public array $issues,
		public array $samples,
		public array $errors,
		public int $remaining_uncached,
	) {}

	/**
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$by_type = array(
			'chain_url'       => 0,
			'broken_internal' => 0,
			'broken_external' => 0,
			'unprobed'        => 0,
		);
		foreach ( $this->issues as $issue ) {
			++$by_type[ $issue->classification ];
		}

		$shape = array(
			'ok'      => true,
			'summary' => array(
				'scanned_posts'  => $this->scanned_posts,
				'unique_urls'    => $this->unique_urls,
				'cached_hits'    => $this->cached_hits,
				'cold_probes'    => $this->cold_probes,
				'probe_cap_hit'  => $this->probe_cap_hit,
				'issues_by_type' => $by_type,
				'errors'         => $this->errors,
			),
			'samples' => array_map( static fn ( Link_Issue $i ): array => $i->to_array(), $this->samples ),
		);

		if ( $this->probe_cap_hit ) {
			$shape['probe_continuation'] = array(
				'remaining_uncached_urls' => $this->remaining_uncached,
				'next_offset_hint'        => 'call audit_broken_links again — cache is warm now, will cover ~50 more',
			);
		}

		return $shape;
	}
}
