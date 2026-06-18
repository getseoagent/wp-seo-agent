<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-redirect-rule.php';
require_once __DIR__ . '/../class-url-status-checker.php';

/**
 * Immutable directed graph of redirect rules unified across multiple sources.
 *
 * Nodes are URLs (normalized at Rule level). Edges are Redirect_Rule entries —
 * only the `enabled` ones carry weight in graph algorithms, but disabled rules
 * still contribute their source/target nodes so the audit UI can surface them.
 */
final class Redirect_Graph {

	/** @var list<Redirect_Rule> */
	private array $rules;

	/** @var array<string, list<Redirect_Rule>>  source_url => enabled rules */
	private array $outgoing;

	/** @var list<string>  sorted unique node URLs */
	private array $nodes;

	private const PLUGIN_PRECEDENCE = array(
		'redirection' => 0,
		'rankmath'    => 1,
		'aioseo'      => 2,
		'htaccess'    => 3,
	);

	/**
	 * Hard cap on chain length for both cycle DFS and terminal resolution.
	 * Real-world redirect chains are shallow; anything past this is treated
	 * as unresolved (same fate as a cycle) so the audit never proposes a
	 * "fix" for a chain too deep to safely verify.
	 */
	private const MAX_CHAIN_DEPTH = 64;

	/**
	 * @param list<Redirect_Rule> $rules
	 */
	public function __construct( array $rules ) {
		$this->rules    = $rules;
		$this->outgoing = array();
		$node_set       = array();
		foreach ( $rules as $r ) {
			$canonicalSource              = $r->canonical_source();
			$canonicalTarget              = $r->canonical_target();
			$node_set[ $canonicalSource ] = true;
			$node_set[ $canonicalTarget ] = true;
			if ( $r->enabled ) {
				$this->outgoing[ $canonicalSource ][] = $r;
			}
		}
		$this->nodes = array_keys( $node_set );
		sort( $this->nodes );
	}

	/** @return list<string> */
	public function nodes(): array {
		return $this->nodes;
	}

	/** @return list<Redirect_Rule> */
	public function edges_from( string $url ): array {
		return $this->outgoing[ $url ] ?? array();
	}

	/**
	 * @return array<string, list<Redirect_Rule>>  source_url => 2+ rules
	 */
	public function conflicts(): array {
		$out = array();
		foreach ( $this->outgoing as $source => $rules ) {
			if ( count( $rules ) >= 2 ) {
				$out[ $source ] = $rules;
			}
		}
		return $out;
	}

	/**
	 * Detect all cycles via iterative DFS. Each cycle is returned as the list
	 * of unique node URLs that participate. The same cycle is not reported
	 * twice even if multiple entry points reach it.
	 *
	 * @return list<list<string>>
	 */
	public function cycles(): array {
		$found      = array();
		$found_sigs = array(); // canonical sig string -> true
		$visited    = array(); // url -> true (fully processed)

		foreach ( $this->nodes as $start ) {
			if ( isset( $visited[ $start ] ) ) {
				continue;
			}
			$this->dfs_for_cycles( $start, $visited, $found, $found_sigs );
		}
		return $found;
	}

	/**
	 * Iterative DFS helper. Depth-capped via {@see self::MAX_CHAIN_DEPTH} to
	 * avoid stack blow-up on pathological inputs — real-world redirect
	 * chains are shallow.
	 *
	 * @param array<string, bool> &$visited
	 * @param list<list<string>>  &$found
	 * @param array<string, bool> &$found_sigs
	 */
	private function dfs_for_cycles(
		string $start,
		array &$visited,
		array &$found,
		array &$found_sigs
	): void {
		$on_stack_index           = array(); // url -> position in $path
		$path                     = array();
		$stack                    = array( array( $start, 0 ) );
		$on_stack_index[ $start ] = 0;
		$path[]                   = $start;

		while ( $stack !== array() ) {
			if ( count( $path ) > self::MAX_CHAIN_DEPTH ) {
				break;
			}
			$top   = &$stack[ count( $stack ) - 1 ];
			$node  = $top[0];
			$edges = $this->outgoing[ $node ] ?? array();
			$i     = &$top[1];

			if ( $i >= count( $edges ) ) {
				$visited[ $node ] = true;
				unset( $on_stack_index[ $node ] );
				array_pop( $path );
				array_pop( $stack );
				unset( $top, $i );
				continue;
			}

			$next = $edges[ $i ]->canonical_target();
			++$i;

			if ( isset( $on_stack_index[ $next ] ) ) {
				$cycle_start = $on_stack_index[ $next ];
				$cycle_nodes = array_slice( $path, $cycle_start );
				$sig         = $this->canonical_cycle_sig( $cycle_nodes );
				if ( ! isset( $found_sigs[ $sig ] ) ) {
					$found_sigs[ $sig ] = true;
					$found[]            = $cycle_nodes;
				}
				continue;
			}

			if ( isset( $visited[ $next ] ) ) {
				continue;
			}

			$on_stack_index[ $next ] = count( $path );
			$path[]                  = $next;
			$stack[]                 = array( $next, 0 );
		}
	}

	/**
	 * Canonical signature: sort cycle nodes lexicographically and join. Lets
	 * us dedupe cycles discovered from different entry points.
	 *
	 * @param list<string> $cycle_nodes
	 */
	private function canonical_cycle_sig( array $cycle_nodes ): string {
		$sorted = $cycle_nodes;
		sort( $sorted );
		return implode( '|', $sorted );
	}

	/**
	 * For each non-terminal node, return its terminal target after following
	 * the chain. Nodes whose chain enters a cycle are NOT included.
	 *
	 * @return array<string, string>
	 */
	public function collapse(): array {
		$memo = array();

		foreach ( $this->nodes as $node ) {
			$this->terminal_of( $node, $memo );
		}

		$out = array();
		foreach ( $memo as $source => $terminal ) {
			if ( $terminal === null ) {
				continue; // cycle or depth-cap — skip
			}
			if ( $terminal === $source ) {
				continue; // already a terminal
			}
			$out[ $source ] = $terminal;
		}
		return $out;
	}

	/**
	 * Iteratively resolve the terminal for a node. Returns null if the chain
	 * enters a cycle or exceeds {@see self::MAX_CHAIN_DEPTH} (parity with
	 * {@see self::dfs_for_cycles()}'s `$max_depth` — guards against stack
	 * blow-up and pathological inputs the audit can't safely vouch for).
	 * Memoizes every node on the resolved path.
	 *
	 * @param array<string, string|null> &$memo
	 */
	private function terminal_of( string $node, array &$memo ): ?string {
		if ( array_key_exists( $node, $memo ) ) {
			return $memo[ $node ];
		}

		$path    = array();
		$on_path = array();
		$current = $node;

		while ( true ) {
			if ( array_key_exists( $current, $memo ) ) {
				$resolved = $memo[ $current ];
				foreach ( $path as $n ) {
					$memo[ $n ] = $resolved;
				}
				return $resolved;
			}

			if ( isset( $on_path[ $current ] ) ) {
				foreach ( $path as $n ) {
					$memo[ $n ] = null;
				}
				return null;
			}

			if ( count( $path ) >= self::MAX_CHAIN_DEPTH ) {
				foreach ( $path as $n ) {
					$memo[ $n ] = null;
				}
				return null;
			}

			$edges = $this->outgoing[ $current ] ?? array();
			if ( $edges === array() ) {
				$memo[ $current ] = $current;
				foreach ( $path as $n ) {
					$memo[ $n ] = $current;
				}
				return $current;
			}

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

			$on_path[ $current ] = true;
			$path[]              = $current;
			$current             = $winner->canonical_target();
		}
	}

	/**
	 * HEAD-probe every distinct terminal URL across the collapsed graph.
	 *
	 * Only terminals that are actually reached via a chain (i.e. values in
	 * collapse()) are probed. Nodes that are terminals-in-isolation (no
	 * incoming edge) are skipped — there is no chain pointing at them to
	 * validate.
	 *
	 * @return array<string, \SeoAgent\URL_Status>  terminal_url => status
	 */
	public function terminal_check( \SeoAgent\URL_Status_Checker $checker ): array {
		$terminals = array();
		foreach ( $this->collapse() as $_source => $terminal ) {
			$terminals[ $terminal ] = true;
		}
		$out = array();
		foreach ( array_keys( $terminals ) as $url ) {
			$out[ $url ] = $checker->check_single( $url );
		}
		return $out;
	}
}
