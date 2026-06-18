<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-redirect-graph.php';

/**
 * The sole writer for chain-collapse fixes. Given a list of chain heads from
 * the most recent audit, re-builds the graph at apply-time (so we never write
 * based on a stale snapshot — re-detection guard), then for each head produces
 * exactly one of six per-row outcomes:
 *
 *   - applied: sink wrote the new terminal target; history row recorded.
 *   - skipped: no_longer_a_chain          — head not in current collapse() map.
 *   - skipped: head_rule_now_disabled     — head has no enabled outgoing edge.
 *   - skipped: apply_blocked_htaccess     — chain walks through an htaccess edge.
 *   - skipped: plugin_source_unavailable  — sink factory returned null.
 *   - failed:  wpdb_update_failed         — sink->update_target() returned false.
 *   - failed:  exception                  — sink->update_target() threw.
 *
 * Graph walking strictly uses `Redirect_Rule::canonical_target()` so trailing-
 * slash variants don't desync chain reconstruction (the graph indexes nodes by
 * canonical form).
 *
 * MAX_CHAINS_PER_APPLY caps each batch at 500 — anything beyond throws so the
 * caller fragments large batches rather than holding a long write lock.
 *
 * Successful applies are recorded with `target_type='redirect'` and field
 * `redirect:chain:collapse` so Block 3 rollback semantics replay them.
 */
final class Redirect_Collapse_Applier {

	public const MAX_CHAINS_PER_APPLY = 500;

	private const FIELD    = 'redirect:chain:collapse';
	private const MAX_HOPS = 64;

	/**
	 * @param \Closure $graph_builder Returns a fresh Redirect_Graph on each call.
	 * @param object   $sink_factory  Duck-typed: ->for(string): ?object with
	 *                                update_target(int,string):bool and
	 *                                plugin_source():string.
	 * @param object   $history_store Duck-typed: ->insert(array): int.
	 */
	public function __construct(
		private readonly \Closure $graph_builder,
		private readonly object $sink_factory,
		private readonly object $history_store,
		private readonly string $job_id,
		private readonly int $user_id
	) {}

	/**
	 * Apply chain-collapse to each $chain_heads entry. Each head resolves to
	 * exactly one of applied / skipped / failed.
	 *
	 * @param list<string> $chain_heads
	 * @return array{
	 *   ok: true,
	 *   job_id: string,
	 *   field: string,
	 *   summary: array{requested:int, applied:int, skipped:int, failed:int},
	 *   applied: list<array<string,mixed>>,
	 *   skipped: list<array<string,mixed>>,
	 *   failed:  list<array<string,mixed>>
	 * }
	 * @throws \InvalidArgumentException When the batch exceeds MAX_CHAINS_PER_APPLY.
	 */
	public function apply( array $chain_heads, bool $dry_run = false ): array {
		$cap = self::MAX_CHAINS_PER_APPLY;
		if ( count( $chain_heads ) > $cap ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal developer exception message, not output rendered to the user.
			throw new \InvalidArgumentException( sprintf( 'chain_heads exceeds MAX_CHAINS_PER_APPLY (%d > %d)', count( $chain_heads ), $cap ) );
		}

		$applied = array();
		$skipped = array();
		$failed  = array();

		if ( $chain_heads === array() ) {
			return $this->envelope( count( $chain_heads ), $applied, $skipped, $failed );
		}

		// Re-build graph from current live state at apply-time. Audit may have
		// run minutes ago — the world might have changed underneath us.
		$graph    = ( $this->graph_builder )();
		$collapse = $graph->collapse();

		foreach ( $chain_heads as $head ) {
			if ( ! isset( $collapse[ $head ] ) ) {
				$skipped[] = array(
					'chain_head' => $head,
					'reason'     => 'no_longer_a_chain',
				);
				continue;
			}

			$edges     = $graph->edges_from( $head );
			$head_rule = $edges[0] ?? null;
			if ( $head_rule === null ) {
				$skipped[] = array(
					'chain_head' => $head,
					'reason'     => 'head_rule_now_disabled',
				);
				continue;
			}

			if ( $this->chain_touches_htaccess( $graph, $head ) ) {
				$skipped[] = array(
					'chain_head' => $head,
					'reason'     => 'apply_blocked_htaccess',
				);
				continue;
			}

			$sink = $this->sink_factory->for( $head_rule->plugin_source );
			if ( $sink === null ) {
				$skipped[] = array(
					'chain_head'    => $head,
					'reason'        => 'plugin_source_unavailable',
					'plugin_source' => $head_rule->plugin_source,
				);
				continue;
			}

			$terminal = $collapse[ $head ];

			if ( $dry_run ) {
				$applied[] = array(
					'chain_head'    => $head,
					'before_target' => $head_rule->target_url,
					'after_target'  => $terminal,
					'plugin_source' => $head_rule->plugin_source,
					'raw_row_id'    => $head_rule->raw_row_id,
					'dry_run'       => true,
				);
				continue;
			}

			try {
				$ok = $sink->update_target( (int) $head_rule->raw_row_id, $terminal );
			} catch ( \Throwable $e ) {
				$failed[] = array(
					'chain_head'    => $head,
					'reason'        => 'exception',
					'message'       => $e->getMessage(),
					'plugin_source' => $head_rule->plugin_source,
				);
				continue;
			}

			if ( $ok === false ) {
				$failed[] = array(
					'chain_head'    => $head,
					'reason'        => 'wpdb_update_failed',
					'plugin_source' => $head_rule->plugin_source,
					'raw_row_id'    => $head_rule->raw_row_id,
				);
				continue;
			}

			$this->history_store->insert(
				array(
					'post_id'      => 0,
					'target_type'  => 'redirect',
					'target_key'   => $head,
					'job_id'       => $this->job_id,
					'field'        => self::FIELD,
					'before_value' => wp_json_encode(
						array(
							'plugin_source' => $head_rule->plugin_source,
							'raw_row_id'    => $head_rule->raw_row_id,
							'target_url'    => $head_rule->target_url,
						)
					),
					'after_value'  => wp_json_encode( array( 'target_url' => $terminal ) ),
					'status'       => 'applied',
					'reason'       => null,
					'user_id'      => $this->user_id,
				)
			);

			$applied[] = array(
				'chain_head'    => $head,
				'before_target' => $head_rule->target_url,
				'after_target'  => $terminal,
				'plugin_source' => $head_rule->plugin_source,
				'raw_row_id'    => $head_rule->raw_row_id,
			);
		}

		return $this->envelope( count( $chain_heads ), $applied, $skipped, $failed );
	}

	/**
	 * Walk from $head via canonical_target() and return true iff any edge in
	 * the chain has plugin_source 'htaccess'. Mirrors Redirect_Auditor's
	 * `chain_touches_htaccess` — collapse() would have walked the precedence
	 * winner at each hop, but we walk edges[0] since the graph already
	 * pre-ordered outgoing[] by insertion. For the applier, what matters is
	 * that ANY edge along ANY walk to terminal is htaccess: if the precedence
	 * winner at the head step is htaccess we'd already be blocked; checking
	 * the full walk catches multi-plugin chains where the deeper hop is
	 * htaccess (e.g. /a-redirection -> /b-htaccess).
	 */
	private function chain_touches_htaccess( Redirect_Graph $graph, string $head ): bool {
		$current = $head;
		$visited = array( $head => true );

		for ( $i = 0; $i < self::MAX_HOPS; $i++ ) {
			$edges = $graph->edges_from( $current );
			if ( $edges === array() ) {
				return false;
			}
			$winner = $edges[0];
			foreach ( $edges as $e ) {
				if ( $e->plugin_source === 'htaccess' ) {
					return true;
				}
			}
			$next = $winner->canonical_target();
			if ( isset( $visited[ $next ] ) ) {
				return false;
			}
			$visited[ $next ] = true;
			$current          = $next;
		}
		return false;
	}

	/**
	 * @param list<array<string,mixed>> $applied
	 * @param list<array<string,mixed>> $skipped
	 * @param list<array<string,mixed>> $failed
	 * @return array{
	 *   ok: true,
	 *   job_id: string,
	 *   field: string,
	 *   summary: array{requested:int, applied:int, skipped:int, failed:int},
	 *   applied: list<array<string,mixed>>,
	 *   skipped: list<array<string,mixed>>,
	 *   failed:  list<array<string,mixed>>
	 * }
	 */
	private function envelope( int $requested, array $applied, array $skipped, array $failed ): array {
		return array(
			'ok'      => true,
			'job_id'  => $this->job_id,
			'field'   => self::FIELD,
			'summary' => array(
				'requested' => $requested,
				'applied'   => count( $applied ),
				'skipped'   => count( $skipped ),
				'failed'    => count( $failed ),
			),
			'applied' => $applied,
			'skipped' => $skipped,
			'failed'  => $failed,
		);
	}
}
