<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Rank_Math_Sink;

final class RankMathSinkTest extends TestCase
{
    public function test_plugin_source_is_rankmath(): void
    {
        $captured = null;
        $sink = new Rank_Math_Sink($this->fakeDb($captured));
        $this->assertSame('rankmath', $sink->plugin_source());
    }

    public function test_update_target_writes_url_to_to_rank_math_redirections(): void
    {
        $captured = null;
        $sink = new Rank_Math_Sink($this->fakeDb($captured));

        $ok = $sink->update_target(99, '/new');

        $this->assertTrue($ok);
        $this->assertSame('wp_rank_math_redirections', $captured['table']);
        $this->assertSame(['url_to' => '/new'], $captured['data']);
        $this->assertSame(['id' => 99], $captured['where']);
    }

    public function test_update_target_returns_false_on_wpdb_failure(): void
    {
        $sink = new Rank_Math_Sink($this->failingDb());
        $this->assertFalse($sink->update_target(99, '/new'));
    }

    private function fakeDb(?array &$captured): object
    {
        return new class($captured) {
            public string $prefix = 'wp_';
            public function __construct(public &$captured) {}
            public function update(string $table, array $data, array $where): int
            {
                $this->captured = compact('table', 'data', 'where');
                return 1;
            }
        };
    }

    private function failingDb(): object
    {
        return new class {
            public string $prefix = 'wp_';
            public function update(string $table, array $data, array $where): bool { return false; }
        };
    }
}
