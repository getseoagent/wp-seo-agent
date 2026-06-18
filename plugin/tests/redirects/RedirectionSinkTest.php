<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirection_Sink;

final class RedirectionSinkTest extends TestCase
{
    public function test_plugin_source_is_redirection(): void
    {
        $captured = null;
        $sink = new Redirection_Sink($this->fakeDb($captured));
        $this->assertSame('redirection', $sink->plugin_source());
    }

    public function test_update_target_writes_action_data_to_redirection_table(): void
    {
        $captured = null;
        $sink = new Redirection_Sink($this->fakeDb($captured));

        $ok = $sink->update_target(142, '/new-target');

        $this->assertTrue($ok);
        $this->assertSame('wp_redirection_items', $captured['table']);
        $this->assertSame(['action_data' => '/new-target'], $captured['data']);
        $this->assertSame(['id' => 142], $captured['where']);
    }

    public function test_update_target_returns_false_when_wpdb_update_fails(): void
    {
        $sink = new Redirection_Sink($this->failingDb());
        $this->assertFalse($sink->update_target(142, '/new-target'));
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
