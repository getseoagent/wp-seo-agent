<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Collapse_Applier;
use SeoAgent\Redirects\Redirect_Graph;
use SeoAgent\Redirects\Redirect_Rule;

final class RedirectCollapseApplierTest extends TestCase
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
     * Build a Redirect_Collapse_Applier wired to in-memory fake sink + history
     * stores. The fakes capture every call so tests can assert on side-effects.
     *
     * @param array<int, array<string, mixed>>|null $sinkCalls       Captured update_target() calls.
     * @param array<int, array<string, mixed>>|null $historyInserts  Captured history rows.
     * @param bool                                  $sinkReturn      Boolean returned by update_target().
     * @param \Throwable|null                       $sinkThrow       Optional exception to throw on update.
     */
    private function buildApplier(
        Redirect_Graph $graph,
        ?array &$sinkCalls = null,
        ?array &$historyInserts = null,
        bool $sinkReturn = true,
        ?\Throwable $sinkThrow = null
    ): Redirect_Collapse_Applier {
        $sinkCalls      = [];
        $historyInserts = [];

        $sink_factory = new class($sinkCalls, $sinkReturn, $sinkThrow) {
            public function __construct(
                public array &$sinkCalls,
                public bool $sinkReturn,
                public ?\Throwable $sinkThrow
            ) {}

            public function for(string $plugin_source): ?object
            {
                if ($plugin_source === 'htaccess' || $plugin_source === 'seopress') {
                    return null;
                }
                return new class($plugin_source, $this->sinkCalls, $this->sinkReturn, $this->sinkThrow) {
                    public function __construct(
                        public string $ps,
                        public array &$captured,
                        public bool $ret,
                        public ?\Throwable $throw
                    ) {}

                    public function plugin_source(): string
                    {
                        return $this->ps;
                    }

                    public function update_target(int $id, string $target): bool
                    {
                        $this->captured[] = ['plugin' => $this->ps, 'id' => $id, 'target' => $target];
                        if ($this->throw !== null) {
                            throw $this->throw;
                        }
                        return $this->ret;
                    }
                };
            }
        };

        $store = new class($historyInserts) {
            public function __construct(public array &$historyInserts) {}

            public function insert(array $row): int
            {
                $this->historyInserts[] = $row;
                return 1;
            }
        };

        return new Redirect_Collapse_Applier(
            graph_builder: static fn (): Redirect_Graph => $graph,
            sink_factory:  $sink_factory,
            history_store: $store,
            job_id:        'job-x',
            user_id:       1,
        );
    }

    public function test_apply_writes_sink_and_records_history(): void
    {
        $graph = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
        ]);

        $applier = $this->buildApplier($graph, $sinkCalls, $historyInserts);

        $result = $applier->apply(['/a']);

        $this->assertTrue($result['ok']);
        $this->assertSame('job-x', $result['job_id']);
        $this->assertSame('redirect:chain:collapse', $result['field']);
        $this->assertSame(1, $result['summary']['requested']);
        $this->assertSame(1, $result['summary']['applied']);
        $this->assertSame(0, $result['summary']['skipped']);
        $this->assertSame(0, $result['summary']['failed']);
        $this->assertCount(1, $result['applied']);
        $this->assertSame('/a', $result['applied'][0]['chain_head']);
        $this->assertSame('/b', $result['applied'][0]['before_target']);
        $this->assertSame('/c', $result['applied'][0]['after_target']);
        $this->assertSame('redirection', $result['applied'][0]['plugin_source']);

        $this->assertCount(1, $sinkCalls);
        $this->assertSame('redirection', $sinkCalls[0]['plugin']);
        $this->assertSame('/c', $sinkCalls[0]['target']);

        $this->assertCount(1, $historyInserts);
        $this->assertSame('redirect', $historyInserts[0]['target_type']);
        $this->assertSame('/a', $historyInserts[0]['target_key']);
        $this->assertSame('redirect:chain:collapse', $historyInserts[0]['field']);
        $this->assertSame('job-x', $historyInserts[0]['job_id']);
        $this->assertSame('applied', $historyInserts[0]['status']);
        $this->assertSame(1, $historyInserts[0]['user_id']);
        $this->assertSame(0, $historyInserts[0]['post_id']);
    }

    public function test_skip_when_no_longer_a_chain(): void
    {
        // /a -> /end is in the graph (so /a is in collapse map).
        // '/already-terminal' is NOT in the graph at all → not in collapse map.
        $graph = new Redirect_Graph([
            $this->rule('/a', '/end'),
        ]);

        $applier = $this->buildApplier($graph, $sinkCalls, $historyInserts);

        $result = $applier->apply(['/already-terminal']);

        $this->assertSame(1, $result['summary']['requested']);
        $this->assertSame(0, $result['summary']['applied']);
        $this->assertSame(1, $result['summary']['skipped']);
        $this->assertSame(0, $result['summary']['failed']);
        $this->assertCount(1, $result['skipped']);
        $this->assertSame('no_longer_a_chain', $result['skipped'][0]['reason']);
        $this->assertSame('/already-terminal', $result['skipped'][0]['chain_head']);
        $this->assertSame([], $sinkCalls);
        $this->assertSame([], $historyInserts);
    }

    public function test_skip_when_chain_extends_into_htaccess(): void
    {
        $graph = new Redirect_Graph([
            $this->rule('/a', '/b', plugin: 'redirection'),
            $this->rule('/b', '/c', plugin: 'htaccess'),
        ]);

        $applier = $this->buildApplier($graph, $sinkCalls, $historyInserts);

        $result = $applier->apply(['/a']);

        $this->assertSame(1, $result['summary']['skipped']);
        $this->assertSame(0, $result['summary']['applied']);
        $this->assertSame('apply_blocked_htaccess', $result['skipped'][0]['reason']);
        $this->assertSame([], $sinkCalls);
        $this->assertSame([], $historyInserts);
    }

    public function test_skip_when_head_rule_disabled(): void
    {
        // /a -> /b is disabled → /a has no outgoing edges in the graph; collapse()
        // therefore does not include /a. Accept either skip reason.
        $graph = new Redirect_Graph([
            $this->rule('/a', '/b', enabled: false),
            $this->rule('/b', '/c'),
        ]);

        $applier = $this->buildApplier($graph, $sinkCalls, $historyInserts);

        $result = $applier->apply(['/a']);

        $this->assertSame(1, $result['summary']['skipped']);
        $this->assertSame(0, $result['summary']['applied']);
        $this->assertContains(
            $result['skipped'][0]['reason'],
            ['no_longer_a_chain', 'head_rule_now_disabled']
        );
        $this->assertSame([], $sinkCalls);
        $this->assertSame([], $historyInserts);
    }

    public function test_skip_when_plugin_source_unavailable(): void
    {
        // 'seopress' returns null from the fake sink_factory.
        $graph = new Redirect_Graph([
            $this->rule('/a', '/b', plugin: 'seopress'),
            $this->rule('/b', '/c'),
        ]);

        $applier = $this->buildApplier($graph, $sinkCalls, $historyInserts);

        $result = $applier->apply(['/a']);

        $this->assertSame(1, $result['summary']['skipped']);
        $this->assertSame(0, $result['summary']['applied']);
        $this->assertSame('plugin_source_unavailable', $result['skipped'][0]['reason']);
        $this->assertSame([], $sinkCalls);
        $this->assertSame([], $historyInserts);
    }

    public function test_failure_when_sink_returns_false(): void
    {
        $graph = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
        ]);

        $applier = $this->buildApplier($graph, $sinkCalls, $historyInserts, sinkReturn: false);

        $result = $applier->apply(['/a']);

        $this->assertSame(0, $result['summary']['applied']);
        $this->assertSame(0, $result['summary']['skipped']);
        $this->assertSame(1, $result['summary']['failed']);
        $this->assertCount(1, $result['failed']);
        $this->assertSame('wpdb_update_failed', $result['failed'][0]['reason']);
        $this->assertSame('/a', $result['failed'][0]['chain_head']);
        // Sink was called (and returned false). No history record because no real update.
        $this->assertCount(1, $sinkCalls);
        $this->assertSame([], $historyInserts);
    }

    public function test_apply_rejects_oversize_batch(): void
    {
        $graph   = new Redirect_Graph([]);
        $applier = $this->buildApplier($graph);

        $heads = [];
        for ($i = 0; $i < 501; $i++) {
            $heads[] = '/x' . $i;
        }

        $this->expectException(\InvalidArgumentException::class);
        $applier->apply($heads);
    }

    public function test_apply_with_empty_chain_heads_returns_zero_counts(): void
    {
        $graph   = new Redirect_Graph([
            $this->rule('/a', '/b'),
        ]);
        $applier = $this->buildApplier($graph, $sinkCalls, $historyInserts);

        $result = $applier->apply([]);

        $this->assertTrue($result['ok']);
        $this->assertSame(0, $result['summary']['requested']);
        $this->assertSame(0, $result['summary']['applied']);
        $this->assertSame(0, $result['summary']['skipped']);
        $this->assertSame(0, $result['summary']['failed']);
        $this->assertSame([], $result['applied']);
        $this->assertSame([], $result['skipped']);
        $this->assertSame([], $result['failed']);
        $this->assertSame([], $sinkCalls);
        $this->assertSame([], $historyInserts);
    }

    public function test_dry_run_does_not_write(): void
    {
        $graph = new Redirect_Graph([
            $this->rule('/a', '/b'),
            $this->rule('/b', '/c'),
        ]);

        $applier = $this->buildApplier($graph, $sinkCalls, $historyInserts);

        $result = $applier->apply(['/a'], dry_run: true);

        $this->assertSame(1, $result['summary']['applied']);
        $this->assertSame(0, $result['summary']['skipped']);
        $this->assertSame(0, $result['summary']['failed']);
        $this->assertTrue($result['applied'][0]['dry_run']);
        $this->assertSame('/a', $result['applied'][0]['chain_head']);
        $this->assertSame('/c', $result['applied'][0]['after_target']);
        $this->assertSame([], $sinkCalls, 'dry run must not write to sink');
        $this->assertSame([], $historyInserts, 'dry run must not record history');
    }
}
