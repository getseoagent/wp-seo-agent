<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\AIOSEO_Sink;

final class AIOSEOSinkTest extends TestCase
{
    public function test_plugin_source_is_aioseo(): void
    {
        $captured = null;
        $sink = new AIOSEO_Sink($this->fakeDb($captured));
        $this->assertSame('aioseo', $sink->plugin_source());
    }

    public function test_update_target_writes_target_url_to_aioseo_redirects(): void
    {
        $captured = null;
        $sink = new AIOSEO_Sink($this->fakeDb($captured));

        $ok = $sink->update_target(7, '/new');

        $this->assertTrue($ok);
        $this->assertSame('wp_aioseo_redirects', $captured['table']);
        $this->assertSame(['target_url' => '/new'], $captured['data']);
        $this->assertSame(['id' => 7], $captured['where']);
    }

    public function test_update_target_returns_false_on_wpdb_failure(): void
    {
        $sink = new AIOSEO_Sink($this->failingDb());
        $this->assertFalse($sink->update_target(7, '/new'));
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
