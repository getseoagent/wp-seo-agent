<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-redirect-graph.php';
require_once __DIR__ . '/class-redirect-audit.php';
require_once __DIR__ . '/class-redirect-chain-preview.php';
require_once __DIR__ . '/../class-url-status-checker.php';

/**
 * Orchestrates a full redirect audit: builds the graph, collapses chains,
 * detects cycles & conflicts, probes terminals, and assembles a `Redirect_Audit`
 * DTO with a deterministic sample-of-5 chain preview for the admin UI.
 *
 * The auditor is stateless across calls — pass a fresh graph builder closure
 * on each `run()` so it pulls fresh data from the live SEO plugins. Tests
 * inject a closure that returns a pre-built fake graph.
 *
 * Graph walking MUST use `Redirect_Rule::canonical_target()` (not the raw
 * `target_url`), because the graph indexes nodes by canonical form. Walking
 * by raw target_url silently breaks on trailing-slash variants.
 */
final class Redirect_Auditor {

	/**
	 * Plugin-source precedence (lower = higher precedence). Mirrors the
	 * Redirect_Graph internal map so chain reconstruction picks the same
	 * winner that collapse() walked.
	 */
	private const PLUGIN_PRECEDENCE = array(
		'redirection' => 0,
		'rankmath'    => 1,
		'aioseo'      => 2,
		'htaccess'    => 3,
	);

	private const CHAINS_CAP       = 50;
	private const CYCLES_CAP       = 20;
	private const DEAD_TARGETS_CAP = 30;
	private const SAMPLE_TARGET    = 5;
	private const MAX_HOPS         = 64;

	/**
	 * @param \Closure $graph_builder Returns a fresh Redirect_Graph on each call.
	 * @param \SeoAgent\URL_Status_Checker $status_checker Used to HEAD-probe terminals.
	 * @param list<string> $active_sources Plugin sources that contributed rules to this audit.
	 */
	public function __construct(
		private readonly \Closure $graph_builder,
		private readonly \SeoAgent\URL_Status_Checker $status_checker,
		private readonly array $active_sources
	) {}

	public function run(): Redirect_Audit {
		$graph     = ( $this->graph_builder )();
		$collapsed = $graph->collapse();
		$cycles    = $graph->cycles();
		$conflicts = $graph->conflicts();
		$probes    = $graph->terminal_check( $this->status_checker );

		// Build chain dicts (canonical internal form) for sampling + truncation.
		$chain_dicts = array();
		foreach ( $collapsed as $head => $terminal ) {
			$hops          = $this->reconstruct_hops( $graph, $head );
			$edges         = $graph->edges_from( $head );
			$head_rule     = $edges[0] ?? null;
			$apply_blocked = $this->chain_touches_htaccess( $graph, $head );
			$terminal_code = $this->terminal_status( $probes, $terminal );

			$chain_dicts[] = array(
				'chain_head'      => $head,
				'hops'            => $hops,
				'hops_count'      => count( $hops ) - 1,
				'terminal'        => $terminal,
				'terminal_status' => $terminal_code,
				'apply_blocked'   => $apply_blocked,
				'head_rule'       => $head_rule,
			);
		}

		// Stable order: hops_count DESC then chain_head ASC. This makes sample
		// selection deterministic and gives chains[] a useful default order.
		usort(
			$chain_dicts,
			static function ( array $a, array $b ): int {
				if ( $a['hops_count'] !== $b['hops_count'] ) {
					return $b['hops_count'] <=> $a['hops_count'];
				}
				return strcmp( $a['chain_head'], $b['chain_head'] );
			}
		);

		$samples = $this->pick_samples( $chain_dicts );

		$chains_compact = $this->compact_chains( $chain_dicts );
		$chains_more    = max( 0, count( $chains_compact ) - self::CHAINS_CAP );
		$chains_compact = array_slice( $chains_compact, 0, self::CHAINS_CAP );

		$cycles_compact = $this->compact_cycles( $cycles );
		$cycles_more    = max( 0, count( $cycles_compact ) - self::CYCLES_CAP );
		$cycles_compact = array_slice( $cycles_compact, 0, self::CYCLES_CAP );

		$dead_targets      = $this->collect_dead_targets( $probes );
		$dead_targets_more = max( 0, count( $dead_targets ) - self::DEAD_TARGETS_CAP );
		$dead_targets      = array_slice( $dead_targets, 0, self::DEAD_TARGETS_CAP );

		$conflicts_compact = $this->compact_conflicts( $conflicts );

		$total_rules = 0;
		foreach ( $graph->nodes() as $node ) {
			$total_rules += count( $graph->edges_from( $node ) );
		}

		$apply_blocked_count = 0;
		foreach ( $chain_dicts as $c ) {
			if ( $c['apply_blocked'] ) {
				++$apply_blocked_count;
			}
		}

		return new Redirect_Audit(
			total_rules:             $total_rules,
			active_sources:          array_values( $this->active_sources ),
			chain_count:             count( $chain_dicts ),
			cycle_count:             count( $cycles ),
			dead_target_count:       count( $dead_targets ) + $dead_targets_more,
			apply_blocked_count:     $apply_blocked_count,
			conflict_count:          count( $conflicts ),
			warnings:                array(),
			samples:                 $samples,
			chains:                  $chains_compact,
			chains_more_count:       $chains_more,
			cycles:                  $cycles_compact,
			cycles_more_count:       $cycles_more,
			dead_targets:            $dead_targets,
			dead_targets_more_count: $dead_targets_more,
			conflicts:               $conflicts_compact
		);
	}

	/**
	 * Walk from $head via canonical_target() following the precedence winner
	 * at each step. Stops at a terminal node or when MAX_HOPS is exceeded
	 * (chain reconstruction must mirror Redirect_Graph::collapse() — anything
	 * deeper is unresolved and won't appear in collapse() anyway).
	 *
	 * @return list<string>
	 */
	private function reconstruct_hops( Redirect_Graph $graph, string $head ): array {
		$hops    = array( $head );
		$current = $head;
		$visited = array( $head => true );

		for ( $i = 0; $i < self::MAX_HOPS; $i++ ) {
			$edges = $graph->edges_from( $current );
			if ( $edges === array() ) {
				break;
			}
			$winner = $this->precedence_winner( $edges );
			$next   = $winner->canonical_target();
			$hops[] = $next;
			if ( isset( $visited[ $next ] ) ) {
				// Cycle — collapse() would have skipped this; defensive.
				break;
			}
			$visited[ $next ] = true;
			$current          = $next;
		}
		return $hops;
	}

	/**
	 * True iff any edge in the chain starting at $head has plugin_source 'htaccess'.
	 * Walks via canonical_target() so trailing-slash variants don't desync the lookup.
	 */
	private function chain_touches_htaccess( Redirect_Graph $graph, string $head ): bool {
		$current = $head;
		$visited = array( $head => true );

		for ( $i = 0; $i < self::MAX_HOPS; $i++ ) {
			$edges = $graph->edges_from( $current );
			if ( $edges === array() ) {
				return false;
			}
			$winner = $this->precedence_winner( $edges );
			if ( $winner->plugin_source === 'htaccess' ) {
				return true;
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
	 * Pick the precedence winner among $edges, matching Redirect_Graph's
	 * internal logic so chain reconstruction follows the same path collapse()
	 * walks.
	 *
	 * @param list<Redirect_Rule> $edges  Non-empty.
	 */
	private function precedence_winner( array $edges ): Redirect_Rule {
		$winner    = $edges[0];
		$best_rank = self::PLUGIN_PRECEDENCE[ $winner->plugin_source ] ?? PHP_INT_MAX;
		$count     = count( $edges );
		for ( $i = 1; $i < $count; $i++ ) {
			$rank = self::PLUGIN_PRECEDENCE[ $edges[ $i ]->plugin_source ] ?? PHP_INT_MAX;
			if ( $rank < $best_rank ) {
				$winner    = $edges[ $i ];
				$best_rank = $rank;
			}
		}
		return $winner;
	}

	/**
	 * Lookup terminal status from probes; defaults to 0 (unknown) when missing.
	 *
	 * @param array<string, \SeoAgent\URL_Status> $probes
	 */
	private function terminal_status( array $probes, string $terminal ): int {
		$status = $probes[ $terminal ] ?? null;
		if ( $status === null ) {
			return 0;
		}
		return $status->http_code ?? 0;
	}

	/**
	 * Sample-of-5 deterministic selection. All inputs already sorted by
	 * [hops_count DESC, chain_head ASC]. .htaccess-touching chains are
	 * excluded from the pool — they're surfaced in chains[] with
	 * apply_blocked=true but never proposed for collapse-apply.
	 *
	 * Slot 1: deepest (= first in sorted pool).
	 * Slot 2: shortest hops_count from remaining pool; tie-break chain_head ASC.
	 * Slot 3: first remaining whose head plugin_source is not yet in samples.
	 * Slot 4: first remaining with terminal_status != 200.
	 * Slot 5: median hops_count from remaining; tie-break chain_head ASC.
	 *
	 * @param list<array<string, mixed>> $chain_dicts
	 * @return list<Redirect_Chain_Preview>
	 */
	private function pick_samples( array $chain_dicts ): array {
		$pool = array_values(
			array_filter(
				$chain_dicts,
				static fn ( array $c ): bool => $c['apply_blocked'] === false
			)
		);

		$picked = array();

		$consume = static function ( int $index ) use ( &$pool, &$picked ): void {
			$picked[] = $pool[ $index ];
			array_splice( $pool, $index, 1 );
		};

		// Slot 1: deepest = first in sorted pool.
		if ( $pool !== array() ) {
			$consume( 0 );
		}

		// Slot 2: shortest hops_count, tie-break by chain_head ASC.
		if ( $pool !== array() && count( $picked ) < self::SAMPLE_TARGET ) {
			$shortest_index = 0;
			$shortest       = $pool[0];
			$pool_count     = count( $pool );
			for ( $i = 1; $i < $pool_count; $i++ ) {
				$cur = $pool[ $i ];
				if (
					$cur['hops_count'] < $shortest['hops_count']
					|| (
						$cur['hops_count'] === $shortest['hops_count']
						&& strcmp( $cur['chain_head'], $shortest['chain_head'] ) < 0
					)
				) {
					$shortest       = $cur;
					$shortest_index = $i;
				}
			}
			$consume( $shortest_index );
		}

		// Slot 3: first remaining whose head plugin_source isn't already represented.
		if ( $pool !== array() && count( $picked ) < self::SAMPLE_TARGET ) {
			$existing_plugins = array();
			foreach ( $picked as $p ) {
				$rule = $p['head_rule'];
				if ( $rule instanceof Redirect_Rule ) {
					$existing_plugins[ $rule->plugin_source ] = true;
				}
			}
			$found = -1;
			foreach ( $pool as $i => $c ) {
				$rule = $c['head_rule'];
				if ( ! $rule instanceof Redirect_Rule ) {
					continue;
				}
				if ( ! isset( $existing_plugins[ $rule->plugin_source ] ) ) {
					$found = $i;
					break;
				}
			}
			if ( $found !== -1 ) {
				$consume( $found );
			}
		}

		// Slot 4: first remaining with terminal_status != 200.
		if ( $pool !== array() && count( $picked ) < self::SAMPLE_TARGET ) {
			$found = -1;
			foreach ( $pool as $i => $c ) {
				if ( $c['terminal_status'] !== 200 ) {
					$found = $i;
					break;
				}
			}
			if ( $found !== -1 ) {
				$consume( $found );
			}
		}

		// Slot 5: median hops_count from remaining; tie-break chain_head ASC.
		if ( $pool !== array() && count( $picked ) < self::SAMPLE_TARGET ) {
			$sorted = $pool;
			usort(
				$sorted,
				static function ( array $a, array $b ): int {
					if ( $a['hops_count'] !== $b['hops_count'] ) {
						return $a['hops_count'] <=> $b['hops_count'];
					}
					return strcmp( $a['chain_head'], $b['chain_head'] );
				}
			);
			$median_idx     = intdiv( count( $sorted ) - 1, 2 );
			$median_chain   = $sorted[ $median_idx ];
			$original_index = -1;
			foreach ( $pool as $i => $c ) {
				if ( $c['chain_head'] === $median_chain['chain_head'] ) {
					$original_index = $i;
					break;
				}
			}
			if ( $original_index !== -1 ) {
				$consume( $original_index );
			}
		}

		// Convert chain dicts to Redirect_Chain_Preview objects.
		$out = array();
		foreach ( $picked as $c ) {
			$out[] = $this->chain_to_preview( $c );
		}
		return array_slice( $out, 0, self::SAMPLE_TARGET );
	}

	/**
	 * Convert an internal chain dict into the public Redirect_Chain_Preview DTO.
	 *
	 * @param array<string, mixed> $chain
	 */
	private function chain_to_preview( array $chain ): Redirect_Chain_Preview {
		$head_rule = $chain['head_rule'];
		if ( ! $head_rule instanceof Redirect_Rule ) {
			// Defensive: should not happen because collapse() only yields heads
			// that have edges, and a head with edges always has edges_from()[0].
			$head_plugin = '';
			$head_raw_id = 0;
			$head_source = $chain['chain_head'];
			$head_target = $chain['hops'][1] ?? $chain['terminal'];
			$head_code   = 0;
		} else {
			$head_plugin = $head_rule->plugin_source;
			$head_raw_id = $head_rule->raw_row_id ?? 0;
			$head_source = $head_rule->source_url;
			$head_target = $head_rule->target_url;
			$head_code   = $head_rule->status_code;
		}

		return new Redirect_Chain_Preview(
			chain_head:             $chain['chain_head'],
			hops:                   $chain['hops'],
			terminal:               $chain['terminal'],
			terminal_status:        $chain['terminal_status'],
			head_plugin_source:     $head_plugin,
			head_raw_row_id:        $head_raw_id,
			head_source_url:        $head_source,
			head_target_url_before: $head_target,
			head_status_code:       $head_code,
			after_target:           $chain['terminal'],
			apply_blocked:          $chain['apply_blocked']
		);
	}

	/**
	 * Compact chain dict form for the audit DTO (omits internal head_rule).
	 *
	 * @param list<array<string, mixed>> $chain_dicts
	 * @return list<array<string, mixed>>
	 */
	private function compact_chains( array $chain_dicts ): array {
		$out = array();
		foreach ( $chain_dicts as $c ) {
			$out[] = array(
				'chain_head'      => $c['chain_head'],
				'hops_count'      => $c['hops_count'],
				'terminal'        => $c['terminal'],
				'terminal_status' => $c['terminal_status'],
				'apply_blocked'   => $c['apply_blocked'],
			);
		}
		return $out;
	}

	/**
	 * @param list<list<string>> $cycles
	 * @return list<array<string, mixed>>
	 */
	private function compact_cycles( array $cycles ): array {
		$out = array();
		foreach ( $cycles as $nodes ) {
			$out[] = array(
				'nodes' => $nodes,
				'size'  => count( $nodes ),
			);
		}
		return $out;
	}

	/**
	 * Terminals whose probe came back non-2xx and non-3xx (i.e. unreachable
	 * or 4xx/5xx). Sorted by URL for deterministic output.
	 *
	 * @param array<string, \SeoAgent\URL_Status> $probes
	 * @return list<array<string, mixed>>
	 */
	private function collect_dead_targets( array $probes ): array {
		$out = array();
		foreach ( $probes as $url => $status ) {
			$code  = $status->http_code;
			$is_ok = $code !== null && $code >= 200 && $code < 400;
			if ( $is_ok ) {
				continue;
			}
			$out[] = array(
				'url'       => $url,
				'http_code' => $code,
				'error'     => $status->error,
			);
		}
		usort(
			$out,
			static fn ( array $a, array $b ): int => strcmp( (string) $a['url'], (string) $b['url'] )
		);
		return $out;
	}

	/**
	 * @param array<string, list<Redirect_Rule>> $conflicts
	 * @return list<array<string, mixed>>
	 */
	private function compact_conflicts( array $conflicts ): array {
		$out = array();
		foreach ( $conflicts as $source => $rules ) {
			$entries = array();
			foreach ( $rules as $r ) {
				$entries[] = array(
					'plugin_source' => $r->plugin_source,
					'target_url'    => $r->target_url,
					'status_code'   => $r->status_code,
					'raw_row_id'    => $r->raw_row_id,
				);
			}
			$out[] = array(
				'source_url' => $source,
				'rules'      => $entries,
			);
		}
		usort(
			$out,
			static fn ( array $a, array $b ): int => strcmp( (string) $a['source_url'], (string) $b['source_url'] )
		);
		return $out;
	}
}
