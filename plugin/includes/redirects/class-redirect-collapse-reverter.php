<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

use SeoAgent\History\History_Reverter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../history/interface-history-reverter.php';
require_once __DIR__ . '/class-redirect-sink-factory.php';

/**
 * Reverts redirect-scoped history rows (chain-collapse writes) by replaying
 * the pre-collapse `target_url` through the matching Redirect_Sink.
 *
 * Each Block 4 Redirect_Collapse_Applier row carries a `before_value` JSON
 * blob shaped as {plugin_source, raw_row_id, target_url} — this reverter
 * decodes that blob, looks up the right sink, and re-writes the original
 * target. Outcomes mirror Post_Reverter's contract:
 *
 *   - rolled_back: sink->update_target() returned true
 *   - skipped:     sink factory returned null (plugin uninstalled since apply)
 *   - failed:      JSON malformed, sink->update_target() returned false,
 *                  or the sink threw
 */
final class Redirect_Collapse_Reverter implements History_Reverter {

	/**
	 * @param object $sink_factory Duck-typed: ->for(string $plugin_source): ?object
	 *                             with update_target(int, string): bool.
	 */
	public function __construct(
		private readonly object $sink_factory
	) {}

	public function target_type(): string {
		return 'redirect';
	}

	/**
	 * @return array{status: string, reason?: string, before_now?: mixed}
	 */
	public function revert( object $row ): array {
		$raw    = (string) ( $row->before_value ?? '' );
		$before = json_decode( $raw, true );
		if ( ! is_array( $before )
			|| ! isset( $before['plugin_source'], $before['raw_row_id'], $before['target_url'] ) ) {
			return array(
				'status' => 'failed',
				'reason' => 'invalid before_value JSON',
			);
		}

		$plugin_source = (string) $before['plugin_source'];
		$row_id        = (int) $before['raw_row_id'];
		$old_target    = (string) $before['target_url'];

		$sink = $this->sink_factory->for( $plugin_source );
		if ( $sink === null ) {
			return array(
				'status' => 'skipped',
				'reason' => "sink_unavailable for plugin_source '{$plugin_source}'",
			);
		}

		try {
			$ok = $sink->update_target( $row_id, $old_target );
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}

		if ( ! $ok ) {
			return array(
				'status' => 'failed',
				'reason' => 'wpdb_update_failed',
			);
		}

		return array(
			'status'     => 'rolled_back',
			'before_now' => null,
		);
	}
}
