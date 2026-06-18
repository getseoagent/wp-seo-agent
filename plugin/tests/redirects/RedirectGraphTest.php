<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Graph;
use SeoAgent\Redirects\Redirect_Rule;
use SeoAgent\URL_Status;
use SeoAgent\URL_Status_Checker;

final class RedirectGraphTest extends TestCase
{
    private function rule( string $from, string $to, string $plugin = 'redirection', bool $enabled = true, int $code = 301 ): Redirect_Rule {
        static $id = 1;
        return new Redirect_Rule(
            source_url:    $from,
            target_url:    $to,
            status_code:   $code,
            plugin_source: $plugin,
            raw_row_id:    $id++,
            enabled:       $enabled
        );
    }

    public function test_empty_graph_has_no_nodes(): void
    {
        $g = new Redirect_Graph([]);
        $this->assertSame([], $g->nodes());
    }

    public function test_nodes_unique_and_sorted(): void
    {
        $g = new Redirect_Graph([
            $this->rule('/b', '/c'),
            $this->rule('/a', '/b'),
        ]);
        // Both source and target URLs are nodes.
        $this->assertSame(['/a', '/b', '/c'], $g->nodes());
    }

    public function test_edges_from_returns_outgoing_rules(): void
    {
        $r = $this->rule('/a', '/b');
        $g = new Redirect_Graph([$r]);
        $this->assertSame([$r], $g->edges_from('/a'));
        $this->assertSame([], $g->edges_from('/b'));
        $this->assertSame([], $g->edges_from('/missing'));
    }

    public function test_disabled_rules_not_in_edges_from(): void
    {
        $disabled = $this->rule('/a', '/b', enabled: false);
        $g = new Redirect_Graph([$disabled]);
        $this->assertSame([], $g->edges_from('/a'));
    }

    public function test_disabled_source_still_appears_as_node(): void
    {
        // Useful for the eventual fixer UI: surface disabled rules in audit.
        $disabled = $this->rule('/a', '/b', enabled: false);
        $g = new Redirect_Graph([$disabled]);
        $this->assertContains('/a', $g->nodes());
        $this->assertContains('/b', $g->nodes());
    }

    public function test_conflicts_empty_when_one_rule_per_source(): void
    {
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/c', '/d'),
        ]);
        $this->assertSame([], $g->conflicts());
    }

    public function test_conflicts_when_two_enabled_rules_same_source(): void
    {
        $r1 = $this->rule('/a', '/b', plugin: 'redirection');
        $r2 = $this->rule('/a', '/x', plugin: 'rankmath');
        $g = new Redirect_Graph([$r1, $r2]);

        $conflicts = $g->conflicts();
        $this->assertArrayHasKey('/a', $conflicts);
        $this->assertCount(2, $conflicts['/a']);
    }

    public function test_disabled_rule_does_not_create_conflict(): void
    {
        $g = new Redirect_Graph([
            $this->rule('/a', '/b', plugin: 'redirection', enabled: true),
            $this->rule('/a', '/x', plugin: 'rankmath',    enabled: false),
        ]);
        $this->assertSame([], $g->conflicts());
    }

    public function test_cycles_empty_when_no_cycles(): void
    {
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
        ]);
        $this->assertSame([], $g->cycles());
    }

    public function test_cycles_detects_simple_2_node_cycle(): void
    {
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/a'),
        ]);
        $cycles = $g->cycles();
        $this->assertCount(1, $cycles);
        // Cycle members, order-independent
        $this->assertEqualsCanonicalizing(['/a', '/b'], $cycles[0]);
    }

    public function test_cycles_detects_3_node_cycle(): void
    {
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
            $this->rule('/c', '/a'),
        ]);
        $cycles = $g->cycles();
        $this->assertCount(1, $cycles);
        $this->assertEqualsCanonicalizing(['/a', '/b', '/c'], $cycles[0]);
    }

    public function test_cycles_detects_self_loop(): void
    {
        $g = new Redirect_Graph([
            $this->rule('/a', '/a'),
        ]);
        $cycles = $g->cycles();
        $this->assertSame([['/a']], $cycles);
    }

    public function test_cycles_does_not_double_count(): void
    {
        // Cycle /a->/b->/a, plus an outside chain /c->/a hitting the cycle.
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/a'),
            $this->rule('/c', '/a'),
        ]);
        $cycles = $g->cycles();
        $this->assertCount(1, $cycles);
    }

    public function test_cycles_disabled_edges_excluded(): void
    {
        $g = new Redirect_Graph([
            $this->rule('/a', '/b', enabled: true),
            $this->rule('/b', '/a', enabled: false), // breaks the cycle
        ]);
        $this->assertSame([], $g->cycles());
    }

    public function test_collapse_empty_graph(): void
    {
        $g = new Redirect_Graph([]);
        $this->assertSame([], $g->collapse());
    }

    public function test_collapse_single_redirect_passthrough(): void
    {
        // /a -> /b, /b is terminal. /a collapses to /b.
        $g = new Redirect_Graph([$this->rule('/a', '/b')]);
        $this->assertSame(['/a' => '/b'], $g->collapse());
    }

    public function test_collapse_chain_to_terminal(): void
    {
        // /a -> /b -> /c -> /d. Collapsed: a->d, b->d, c->d.
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
            $this->rule('/c', '/d'),
        ]);
        $result = $g->collapse();
        $this->assertSame('/d', $result['/a']);
        $this->assertSame('/d', $result['/b']);
        $this->assertSame('/d', $result['/c']);
        $this->assertArrayNotHasKey('/d', $result, 'terminal not in result');
    }

    public function test_collapse_skips_nodes_on_cycle(): void
    {
        // /a -> /b -> /c -> /b (cycle b<->c). /a chains into cycle → also skipped.
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
            $this->rule('/c', '/b'),
        ]);
        $this->assertSame([], $g->collapse(), 'chain into cycle yields no collapse');
    }

    public function test_collapse_picks_highest_precedence_plugin_on_conflict(): void
    {
        // /a has two enabled rules: redirection→/b, rankmath→/x. Redirection wins.
        $g = new Redirect_Graph([
            $this->rule('/a', '/b', plugin: 'redirection'),
            $this->rule('/a', '/x', plugin: 'rankmath'),
        ]);
        $this->assertSame(['/a' => '/b'], $g->collapse());
    }

    public function test_collapse_precedence_order(): void
    {
        // Targets /1 /2 /3 /4 across all four plugins → redirection wins (/1).
        $g = new Redirect_Graph([
            $this->rule('/a', '/4', plugin: 'htaccess'),
            $this->rule('/a', '/3', plugin: 'aioseo'),
            $this->rule('/a', '/2', plugin: 'rankmath'),
            $this->rule('/a', '/1', plugin: 'redirection'),
        ]);
        $this->assertSame('/1', $g->collapse()['/a']);
    }

    public function test_collapse_self_loop_excluded(): void
    {
        // /a -> /a is a degenerate cycle of length 1. Node must be excluded.
        $g = new Redirect_Graph([$this->rule('/a', '/a')]);
        $this->assertSame([], $g->collapse());
    }

    public function test_cross_slash_chain_collapses(): void
    {
        // /a -> /b/ + /b -> /c. Without canonicalization, the graph indexes
        // /b/ and /b as distinct nodes and the chain breaks. With it, /a
        // collapses to /c.
        $g = new Redirect_Graph([
            $this->rule('/a', '/b/'),
            $this->rule('/b', '/c'),
        ]);
        $result = $g->collapse();
        $this->assertSame('/c', $result['/a'], 'cross-slash chain collapses to terminal');
    }

    public function test_cross_slash_nodes_canonical(): void
    {
        // /a -> /b/ has one source (/a) and one target (/b/ canonicalized to /b).
        // Total unique nodes: 2.
        $g = new Redirect_Graph([$this->rule('/a', '/b/')]);
        $nodes = $g->nodes();
        $this->assertCount(2, $nodes);
        $this->assertContains('/a', $nodes);
        $this->assertContains('/b', $nodes, 'target /b/ canonicalized to /b in nodes set');
    }

    public function test_collapse_deep_chain_within_cap(): void
    {
        // 60-hop chain /n0 -> /n1 -> ... -> /n60 (terminal). Well under the
        // MAX_CHAIN_DEPTH=64 cap, so every non-terminal must collapse to /n60.
        $rules = [];
        for ($i = 0; $i < 60; $i++) {
            $rules[] = $this->rule("/n{$i}", '/n' . ($i + 1));
        }
        $g      = new Redirect_Graph($rules);
        $result = $g->collapse();
        $this->assertSame('/n60', $result['/n0'], 'head of chain collapses to terminal');
        $this->assertSame('/n60', $result['/n59'], 'last hop also collapses to terminal');
        $this->assertArrayNotHasKey('/n60', $result, 'terminal itself excluded');
    }

    public function test_collapse_chain_exceeding_cap_treated_as_unresolved(): void
    {
        // 80-hop chain /n0 -> ... -> /n80. Past MAX_CHAIN_DEPTH=64 — the audit
        // cannot safely vouch for resolution, so collapse() must omit every
        // node on the over-long prefix (matches cycle semantics, no stack
        // blow-up via iterative resolution).
        $rules = [];
        for ($i = 0; $i < 80; $i++) {
            $rules[] = $this->rule("/n{$i}", '/n' . ($i + 1));
        }
        $g      = new Redirect_Graph($rules);
        $result = $g->collapse();
        $this->assertArrayNotHasKey('/n0', $result, 'head over the cap is omitted');
        // Late-chain nodes that fit under the cap to /n80 *are* still resolved.
        $this->assertSame('/n80', $result['/n79'], 'tail still resolves to terminal');
    }

    public function test_terminal_check_probes_unique_terminals(): void
    {
        // /a -> /b -> /x and /c -> /x. Both chains terminate at /x; only one HEAD probe.
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/x'),
            $this->rule('/c', '/x'),
        ]);

        $checker = $this->recordingChecker($probed);
        $result  = $g->terminal_check($checker);

        $this->assertSame(['/x'], $probed, 'only the distinct terminal is probed');
        $this->assertArrayHasKey('/x', $result);
        $this->assertSame(200, $result['/x']->http_code);
    }

    public function test_terminal_check_empty_graph_returns_empty(): void
    {
        $g       = new Redirect_Graph([]);
        $checker = $this->recordingChecker($probed);

        $this->assertSame([], $g->terminal_check($checker));
        $this->assertSame([], $probed, 'no probes on an empty graph');
    }

    public function test_terminal_check_skips_chains_into_cycle(): void
    {
        // /a -> /b -> /c -> /b is a chain into a cycle. collapse() excludes
        // every node, so terminal_check() probes nothing.
        $g = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
            $this->rule('/c', '/b'),
        ]);
        $checker = $this->recordingChecker($probed);

        $this->assertSame([], $g->terminal_check($checker));
        $this->assertSame([], $probed);
    }

    /**
     * Build a real URL_Status_Checker wired to a recording HTTP closure and a
     * null cache. URL_Status_Checker is final, so we cannot subclass it — we
     * inject behaviour via the closure DI surface instead. $probed is filled
     * by reference with the URLs the checker probes.
     *
     * @param-out list<string> $probed
     */
    private function recordingChecker(?array &$probed): URL_Status_Checker
    {
        $probed = [];
        return new URL_Status_Checker(
            http: function (string $url, array $args) use (&$probed): array {
                $probed[] = $url;
                return ['response' => ['code' => 200]];
            },
            cache: [
                'get' => static fn (string $k): bool => false,
                'set' => static fn (string $k, mixed $v, int $t): bool => true,
            ],
            sleeper: static fn (int $ms): null => null,
        );
    }
}
