<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Auditor;
use SeoAgent\Redirects\Redirect_Chain_Preview;
use SeoAgent\Redirects\Redirect_Graph;
use SeoAgent\Redirects\Redirect_Rule;
use SeoAgent\URL_Status_Checker;

final class RedirectAuditorTest extends TestCase
{
    private function rule(
        string $from,
        string $to,
        string $plugin = 'redirection',
        bool $enabled = true,
        int $code = 301
    ): Redirect_Rule {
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

    /**
     * Build a real URL_Status_Checker whose HTTP closure returns 200 for every
     * probe and records each probed URL by reference.
     *
     * @param-out list<string> $probed
     */
    private function recordingChecker(?array &$probed): URL_Status_Checker
    {
        $probed = [];
        return new URL_Status_Checker(
            http: function (string $url, array $args) use (&$probed): array {
                $probed[] = $url;
                return ['response' => ['code' => 200], 'body' => ''];
            },
            cache: [
                'get' => static fn (string $k): mixed => null,
                'set' => static fn (string $k, mixed $v, int $t): bool => true,
            ],
            sleeper: static fn (int $ms): null => null,
        );
    }

    /**
     * Build a checker that returns a per-URL http_code map; missing URLs => 200.
     *
     * @param array<string, int> $map
     */
    private function mapChecker(array $map): URL_Status_Checker
    {
        return new URL_Status_Checker(
            http: function (string $url, array $args) use ($map): array {
                $code = $map[$url] ?? 200;
                return ['response' => ['code' => $code], 'body' => ''];
            },
            cache: [
                'get' => static fn (string $k): mixed => null,
                'set' => static fn (string $k, mixed $v, int $t): bool => true,
            ],
            sleeper: static fn (int $ms): null => null,
        );
    }

    public function test_run_with_empty_graph_returns_empty_audit(): void
    {
        $auditor = new Redirect_Auditor(
            graph_builder: static fn (): Redirect_Graph => new Redirect_Graph([]),
            status_checker: $this->recordingChecker($probed),
            active_sources: ['redirection'],
        );

        $audit = $auditor->run();

        $this->assertSame(0, $audit->total_rules);
        $this->assertSame(0, $audit->chain_count);
        $this->assertSame(0, $audit->cycle_count);
        $this->assertSame(0, $audit->dead_target_count);
        $this->assertSame(0, $audit->apply_blocked_count);
        $this->assertSame(0, $audit->conflict_count);
        $this->assertSame([], $audit->samples);
        $this->assertSame([], $audit->chains);
        $this->assertSame([], $audit->cycles);
        $this->assertSame([], $audit->dead_targets);
        $this->assertSame([], $audit->conflicts);
        $this->assertSame(['redirection'], $audit->active_sources);
    }

    public function test_run_collects_chains_cycles_dead_targets(): void
    {
        // Chain: /a -> /b -> /c (terminal /c, dead via 404 in probe map).
        // Cycle: /x <-> /y.
        $rules = [
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
            $this->rule('/x', '/y'),
            $this->rule('/y', '/x'),
        ];

        $auditor = new Redirect_Auditor(
            graph_builder: static fn () => new Redirect_Graph($rules),
            status_checker: $this->mapChecker(['/c' => 404]),
            active_sources: ['redirection'],
        );

        $audit = $auditor->run();

        $this->assertSame(4, $audit->total_rules);
        // collapse() produces /a => /c and /b => /c — 2 chain heads.
        $this->assertSame(2, $audit->chain_count);
        $this->assertSame(1, $audit->cycle_count);
        $this->assertSame(1, $audit->dead_target_count, 'terminal /c is 404');
        $this->assertSame(0, $audit->apply_blocked_count);
        $this->assertSame(0, $audit->conflict_count);
        $this->assertCount(2, $audit->chains);
        $this->assertCount(1, $audit->cycles);
        $this->assertCount(1, $audit->dead_targets);
    }

    public function test_samples_select_deepest_apply_able_chain_first(): void
    {
        // Three chains; depths 3, 2, 1. Slot 1 must be the longest.
        $rules = [
            // Depth-3 chain: /aaa -> /aaa1 -> /aaa2 -> /aaa3
            $this->rule('/aaa', '/aaa1'),
            $this->rule('/aaa1', '/aaa2'),
            $this->rule('/aaa2', '/aaa3'),
            // Depth-2 chain: /bbb -> /bbb1 -> /bbb2
            $this->rule('/bbb', '/bbb1'),
            $this->rule('/bbb1', '/bbb2'),
            // Depth-1 chain: /ccc -> /ccc1
            $this->rule('/ccc', '/ccc1'),
        ];

        $auditor = new Redirect_Auditor(
            graph_builder: static fn () => new Redirect_Graph($rules),
            status_checker: $this->recordingChecker($probed),
            active_sources: ['redirection'],
        );

        $audit = $auditor->run();

        $this->assertNotEmpty($audit->samples);
        $first = $audit->samples[0];
        $this->assertInstanceOf(Redirect_Chain_Preview::class, $first);
        $this->assertSame('/aaa', $first->chain_head, 'slot 1 = deepest chain head');
        $this->assertSame(3, count($first->hops) - 1, 'deepest chain has 3 hops');
    }

    public function test_samples_omit_apply_blocked_htaccess_chains(): void
    {
        // One pure-plugin chain, one purely-htaccess chain. The htaccess chain
        // is surfaced in chains[] with apply_blocked=true (so the admin can
        // see it) but is never selected for a sample slot.
        $rules = [
            // Pure: /a -> /b
            $this->rule('/a', '/b', plugin: 'redirection'),
            // Pure htaccess: /x -> /z
            $this->rule('/x', '/z', plugin: 'htaccess'),
        ];

        $auditor = new Redirect_Auditor(
            graph_builder: static fn () => new Redirect_Graph($rules),
            status_checker: $this->recordingChecker($probed),
            active_sources: ['redirection', 'htaccess'],
        );

        $audit = $auditor->run();

        $this->assertSame(2, $audit->chain_count, 'both chains surface in chains[]');
        $this->assertGreaterThan(0, $audit->apply_blocked_count, 'htaccess chain is blocked');
        $this->assertCount(1, $audit->samples, 'only the pure-plugin chain is sampled');
        $this->assertSame('/a', $audit->samples[0]->chain_head);
        $this->assertFalse($audit->samples[0]->apply_blocked);
    }

    public function test_samples_are_deterministic_across_runs(): void
    {
        $rulesFactory = function (): array {
            // Reset $id by rebuilding rules from scratch each call would create
            // duplicate ids — but Redirect_Auditor only cares about graph
            // shape, not raw_row_id values, so this is fine.
            return [
                $this->rule('/x', '/y', plugin: 'redirection'),
                $this->rule('/a', '/a1', plugin: 'redirection'),
                $this->rule('/a1', '/a2', plugin: 'redirection'),
                $this->rule('/a2', '/a3', plugin: 'redirection'),
                $this->rule('/b', '/b1', plugin: 'rankmath'),
                $this->rule('/b1', '/b2', plugin: 'rankmath'),
                $this->rule('/c', '/c1', plugin: 'aioseo'),
            ];
        };

        $auditor1 = new Redirect_Auditor(
            graph_builder: function () use ($rulesFactory): Redirect_Graph {
                return new Redirect_Graph($rulesFactory());
            },
            status_checker: $this->recordingChecker($probed1),
            active_sources: ['redirection', 'rankmath', 'aioseo'],
        );
        $auditor2 = new Redirect_Auditor(
            graph_builder: function () use ($rulesFactory): Redirect_Graph {
                return new Redirect_Graph($rulesFactory());
            },
            status_checker: $this->recordingChecker($probed2),
            active_sources: ['redirection', 'rankmath', 'aioseo'],
        );

        $audit1 = $auditor1->run();
        $audit2 = $auditor2->run();

        $heads1 = array_map(static fn ($s) => $s->chain_head, $audit1->samples);
        $heads2 = array_map(static fn ($s) => $s->chain_head, $audit2->samples);
        $this->assertSame($heads1, $heads2, 'same input → same sample ordering');
        $this->assertNotEmpty($heads1);
    }
}
