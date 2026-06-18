<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Audit;
use SeoAgent\Redirects\Redirect_Chain_Preview;

final class RedirectAuditTest extends TestCase
{
    public function test_audit_holds_summary_and_lists(): void
    {
        $sample = new Redirect_Chain_Preview(
            chain_head: '/a', hops: ['/a', '/b'], terminal: '/b',
            terminal_status: 200,
            head_plugin_source: 'redirection', head_raw_row_id: 1,
            head_source_url: '/a', head_target_url_before: '/b',
            head_status_code: 301, after_target: '/b', apply_blocked: false,
        );

        $audit = new Redirect_Audit(
            total_rules: 247,
            active_sources: ['redirection', 'rankmath'],
            chain_count: 47,
            cycle_count: 3,
            dead_target_count: 12,
            apply_blocked_count: 4,
            conflict_count: 2,
            warnings: ['htaccess_unreadable'],
            samples: [$sample],
            chains: [['chain_head' => '/a', 'hops_count' => 2, 'terminal' => '/b', 'terminal_status' => 200, 'apply_blocked' => false]],
            chains_more_count: 0,
            cycles: [],
            cycles_more_count: 0,
            dead_targets: [],
            dead_targets_more_count: 0,
            conflicts: [],
        );

        $this->assertSame(247, $audit->total_rules);
        $this->assertSame(47, $audit->chain_count);
        $this->assertSame(['htaccess_unreadable'], $audit->warnings);
        $this->assertSame($sample, $audit->samples[0]);
    }

    public function test_audit_is_readonly(): void
    {
        $audit = new Redirect_Audit(
            total_rules: 0, active_sources: [], chain_count: 0, cycle_count: 0,
            dead_target_count: 0, apply_blocked_count: 0, conflict_count: 0,
            warnings: [], samples: [], chains: [], chains_more_count: 0,
            cycles: [], cycles_more_count: 0, dead_targets: [], dead_targets_more_count: 0,
            conflicts: [],
        );
        $reflect = new \ReflectionClass($audit);
        $this->assertTrue($reflect->isReadOnly());
    }
}
