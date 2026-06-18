<?php
declare(strict_types=1);

namespace SeoAgent\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-link-sink.php';
require_once __DIR__ . '/class-link-issue.php';

/**
 * Sole writer for link repairs. Re-runs the audit at apply time (idempotency
 * guard — graph might have changed since the chat surfaced samples) and walks
 * the resulting chain_url issues through the injected Link_Sink, capping at
 * MAX_REPAIRS_PER_CALL=200 and recording every successful write in
 * History_Store with target_type='post_link' so Link_Repair_Reverter can
 * replay them.
 *
 * Each row resolves to one of six outcomes (matches Block 5 contract):
 *   applied   — sink returned true; history row written
 *   skipped   — url_no_longer_in_graph | post_not_found | link_no_longer_present
 *   failed    — sink_returned_false | missing_new_url
 *
 * History rows use field='link:internal:repoint', target_type='post_link',
 * target_key='{post_id}:{md5(original_url)}', before_value=original_url,
 * after_value=terminal_url, status='applied'.
 */
final class Link_Repair_Applier {

	public const MAX_REPAIRS_PER_CALL = 200;

	private const FIELD = 'link:internal:repoint';

	/**
	 * @param \Closure(): list<Link_Issue> $auditor_run
	 * @param \Closure(int): ?object       $get_post
	 * @param object                       $history_store duck-typed: ->insert(array): int
	 */
	public function __construct(
		private readonly \Closure $auditor_run,
		private readonly Link_Sink $sink,
		private readonly \Closure $get_post,
		private readonly object $history_store,
		private readonly string $job_id,
		private readonly int $user_id,
	) {}

	/**
	 * @return array{
	 *   ok: true,
	 *   job_id: string,
	 *   applied: int, skipped: int, failed: int,
	 *   rows: list<array<string, mixed>>
	 * }
	 */
	public function apply_all_chain_url(): array {
		$issues       = ( $this->auditor_run )();
		$chain_issues = array_values(
			array_filter(
				$issues,
				static fn ( Link_Issue $i ): bool => 'chain_url' === $i->classification
			)
		);

		$rows    = array();
		$applied = 0;
		$skipped = 0;
		$failed  = 0;
		$count   = 0;

		foreach ( $chain_issues as $issue ) {
			if ( $count >= self::MAX_REPAIRS_PER_CALL ) {
				break;
			}
			++$count;

			$row = array(
				'post_id'      => $issue->post_id,
				'original_url' => $issue->original_url,
			);

			if ( null === $issue->terminal_url ) {
				$row['outcome'] = 'failed';
				$row['reason']  = 'missing_new_url';
				++$failed;
				$rows[] = $row;
				continue;
			}

			$post = ( $this->get_post )( $issue->post_id );
			if ( null === $post ) {
				$row['outcome'] = 'skipped';
				$row['reason']  = 'post_not_found';
				++$skipped;
				$rows[] = $row;
				continue;
			}

			$link_present = $this->sink->contains_link( $issue->post_id, $issue->original_url );

			$ok = $this->sink->replace_link( $issue->post_id, $issue->original_url, $issue->terminal_url );

			if ( $ok ) {
				$row['outcome'] = 'applied';
				$row['new_url'] = $issue->terminal_url;
				++$applied;
				$rows[] = $row;

				$this->history_store->insert(
					array(
						'post_id'      => $issue->post_id,
						'job_id'       => $this->job_id,
						'user_id'      => $this->user_id,
						'target_type'  => 'post_link',
						'target_key'   => sprintf( '%d:%s', $issue->post_id, md5( $issue->original_url ) ),
						'field'        => self::FIELD,
						'before_value' => $issue->original_url,
						'after_value'  => $issue->terminal_url,
						'status'       => 'applied',
					)
				);
				continue;
			}

			// Sink returned false. Distinguish "link gone" (skipped) from "write failed" (failed).
			if ( ! $link_present ) {
				$row['outcome'] = 'skipped';
				$row['reason']  = 'link_no_longer_present';
				++$skipped;
			} else {
				$row['outcome'] = 'failed';
				$row['reason']  = 'sink_returned_false';
				++$failed;
			}
			$rows[] = $row;
		}

		return array(
			'ok'      => true,
			'job_id'  => $this->job_id,
			'applied' => $applied,
			'skipped' => $skipped,
			'failed'  => $failed,
			'rows'    => $rows,
		);
	}
}
