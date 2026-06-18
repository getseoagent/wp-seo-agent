<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Collapse_Reverter;

final class RedirectCollapseReverterTest extends TestCase
{
    public function test_target_type_is_redirect(): void
    {
        $factory = new class {
            public function for(string $plugin_source): ?object { return null; }
        };
        $reverter = new Redirect_Collapse_Reverter($factory);
        $this->assertSame('redirect', $reverter->target_type());
    }

    public function test_revert_writes_before_target_back_via_sink(): void
    {
        $captured = null;
        $factory = new class($captured) {
            public function __construct(public &$captured) {}
            public function for(string $plugin_source): ?object {
                $cap = &$this->captured;
                return new class($plugin_source, $cap) {
                    public function __construct(public string $ps, public &$cap) {}
                    public function plugin_source(): string { return $this->ps; }
                    public function update_target(int $id, string $target): bool {
                        $this->cap = compact('id', 'target');
                        return true;
                    }
                };
            }
        };

        $row = (object) [
            'before_value' => json_encode([
                'plugin_source' => 'redirection',
                'raw_row_id'    => 142,
                'target_url'    => '/old-target',
            ]),
            'after_value' => json_encode(['target_url' => '/new-target']),
        ];

        $reverter = new Redirect_Collapse_Reverter($factory);
        $result = $reverter->revert($row);

        $this->assertSame('rolled_back', $result['status']);
        $this->assertSame(142, $captured['id']);
        $this->assertSame('/old-target', $captured['target']);
    }

    public function test_revert_skipped_when_sink_unavailable(): void
    {
        $factory = new class {
            public function for(string $plugin_source): ?object { return null; }
        };
        $row = (object) [
            'before_value' => json_encode([
                'plugin_source' => 'unknown',
                'raw_row_id'    => 1,
                'target_url'    => '/x',
            ]),
        ];
        $reverter = new Redirect_Collapse_Reverter($factory);
        $result = $reverter->revert($row);

        $this->assertSame('skipped', $result['status']);
        $this->assertStringContainsString('sink_unavailable', $result['reason']);
    }

    public function test_revert_failed_when_before_value_invalid_json(): void
    {
        $factory = new class {
            public function for(string $plugin_source): ?object { return null; }
        };
        $row = (object) ['before_value' => 'not-json'];
        $reverter = new Redirect_Collapse_Reverter($factory);
        $result = $reverter->revert($row);

        $this->assertSame('failed', $result['status']);
        $this->assertStringContainsString('invalid before_value', $result['reason']);
    }

    public function test_revert_failed_when_sink_returns_false(): void
    {
        $factory = new class {
            public function for(string $plugin_source): ?object {
                return new class {
                    public function plugin_source(): string { return 'redirection'; }
                    public function update_target(int $id, string $target): bool { return false; }
                };
            }
        };
        $row = (object) [
            'before_value' => json_encode([
                'plugin_source' => 'redirection',
                'raw_row_id'    => 99,
                'target_url'    => '/old',
            ]),
        ];
        $reverter = new Redirect_Collapse_Reverter($factory);
        $result = $reverter->revert($row);

        $this->assertSame('failed', $result['status']);
        $this->assertSame('wpdb_update_failed', $result['reason']);
    }
}
