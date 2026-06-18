<?php
declare(strict_types=1);

namespace SeoAgent\History;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Replays a history row in reverse — restores the pre-write state.
 *
 * Each concrete implementation handles one `target_type` (e.g. 'post',
 * 'redirect'). The registry (class-history-reverter-registry.php) maps
 * target_type → concrete class.
 */
interface History_Reverter {

	/** The target_type this reverter handles (e.g. 'post', 'redirect'). */
	public function target_type(): string;

	/**
	 * Restore the state captured in $row->before_value.
	 *
	 * @param object $row History row from $wpdb->get_row() — all schema columns available.
	 * @return array{status: 'rolled_back'|'skipped'|'failed', reason?: string, before_now?: mixed}
	 *         - status:    outcome
	 *         - reason:    human-readable explanation when status != 'rolled_back'
	 *         - before_now: the value that was in place at revert time (for the new history row's `before_value`)
	 */
	public function revert( object $row ): array;
}
