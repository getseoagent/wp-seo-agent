<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\History_Store;

final class HistoryRecentTest extends TestCase
{
    public function test_find_recent_rewrites_returns_distinct_posts_most_recent_first(): void
    {
        $captured_sql = null;
        $db = self::fake_db(get_results: function (string $sql) use (&$captured_sql): array {
            $captured_sql = $sql;
            // Simulate the DB result: two distinct posts, newest first.
            return [
                (object) ['post_id' => 10, 'created_at' => '2026-04-05 10:00:00'],
                (object) ['post_id' => 20, 'created_at' => '2026-04-03 10:00:00'],
            ];
        });
        $store = new History_Store($db);

        $rows = $store->find_recent_rewrites(10);

        $ids = array_map(static fn($r) => (int) $r->post_id, $rows);
        $this->assertSame([10, 20], $ids);
        // SQL must filter on the right columns
        $this->assertNotNull($captured_sql);
        $this->assertStringContainsString("target_type = 'post'", $captured_sql);
        $this->assertStringContainsString("status = 'applied'", $captured_sql);
        $this->assertStringContainsString('rolled_back_at IS NULL', $captured_sql);
        $this->assertStringContainsString("'title'", $captured_sql);
        $this->assertStringContainsString("'description'", $captured_sql);
        $this->assertStringContainsString("'focus_keyword'", $captured_sql);
        $this->assertStringContainsString("'og_title'", $captured_sql);
        $this->assertStringContainsString('GROUP BY post_id', $captured_sql);
        $this->assertStringContainsString('ORDER BY created_at DESC', $captured_sql);
        $this->assertStringContainsString('LIMIT 10', $captured_sql);
    }

    public function test_find_recent_rewrites_clamps_limit(): void
    {
        $captured_sql = null;
        $db = self::fake_db(get_results: function (string $sql) use (&$captured_sql): array {
            $captured_sql = $sql;
            return [];
        });
        $store = new History_Store($db);

        $store->find_recent_rewrites(5);
        $this->assertStringContainsString('LIMIT 5', (string) $captured_sql);
    }

    private static function fake_db(
        ?\Closure $get_results = null,
    ): object {
        return new class($get_results) {
            public string $prefix = 'wp_';
            public function __construct(
                public readonly ?\Closure $get_results_fn,
            ) {}
            public function prepare(string $sql, ...$args): string {
                // Mimic wpdb->prepare: replace %d/%s with actual values
                return vsprintf(str_replace(['%d', '%s'], ['%d', "'%s'"], $sql), $args);
            }
            public function get_results(string $sql): array {
                return $this->get_results_fn ? ($this->get_results_fn)($sql) : [];
            }
        };
    }
}
