<?php
declare(strict_types=1);

namespace SeoAgent\Links;

use SeoAgent\History\History_Reverter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-link-sink.php';
require_once __DIR__ . '/../history/interface-history-reverter.php';

/**
 * Restores a previously-repointed link by calling Link_Sink with the terminal
 * and original URLs swapped. Same sink as Link_Repair_Applier — symmetric
 * write path, idempotent on missing matches.
 *
 * Reads post_id / before_value / after_value straight off the history row
 * (the seoagent_history schema columns). Registered with
 * History_Reverter_Registry under target_type='post_link'.
 */
final class Link_Repair_Reverter implements History_Reverter {

	public function __construct(
		private readonly Link_Sink $sink,
	) {}

	public function target_type(): string {
		return 'post_link';
	}

	/**
	 * @return array{status: 'rolled_back'|'skipped'|'failed', reason?: string, before_now?: mixed}
	 */
	public function revert( object $row ): array {
		$post_id = (int) ( $row->post_id ?? 0 );
		$before  = (string) ( $row->before_value ?? '' );
		$after   = (string) ( $row->after_value ?? '' );

		if ( 0 === $post_id || '' === $before || '' === $after ) {
			return array(
				'status' => 'failed',
				'reason' => 'incomplete history row',
			);
		}

		// Swap: replace the terminal URL back with the original.
		try {
			$ok = $this->sink->replace_link( $post_id, $after, $before );
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}

		return true === $ok
			? array(
				'status'     => 'rolled_back',
				'before_now' => null,
			)
			: array(
				'status' => 'failed',
				'reason' => 'sink replace_link returned false',
			);
	}
}
