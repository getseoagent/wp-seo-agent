<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirection_Source;

final class RedirectionSourceTest extends TestCase
{
    public function test_name_is_redirection(): void
    {
        $source = new Redirection_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn (): array => []
        );
        $this->assertSame('redirection', $source->name());
    }

    public function test_is_available_caches_result(): void
    {
        $calls = 0;
        $source = new Redirection_Source(
            table_exists_fn: function () use (&$calls): bool { $calls++; return true; },
            get_rows_fn:     static fn (): array => []
        );

        $source->is_available();
        $source->is_available();
        $source->is_available();

        $this->assertSame(1, $calls, 'is_available() caches; closure invoked once per instance');
    }

    public function test_unavailable_when_table_missing(): void
    {
        $source = new Redirection_Source(
            table_exists_fn: static fn (): bool => false,
            get_rows_fn:     static fn (): array => []
        );
        $this->assertFalse($source->is_available());
        $this->assertSame([], $source->rules());
    }

    public function test_rules_parses_action_data_json(): void
    {
        $rows = [
            (object) [
                'id'          => 1,
                'url'         => '/old',
                'action_data' => json_encode(['url' => '/new']),
                'action_code' => 301,
                'status'      => 'enabled',
            ],
        ];
        $source = new Redirection_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );

        $rules = $source->rules();
        $this->assertCount(1, $rules);
        $this->assertSame('/old', $rules[0]->source_url);
        $this->assertSame('/new', $rules[0]->target_url);
        $this->assertSame(301, $rules[0]->status_code);
        $this->assertSame('redirection', $rules[0]->plugin_source);
        $this->assertSame(1, $rules[0]->raw_row_id);
        $this->assertTrue($rules[0]->enabled);
    }

    public function test_disabled_rows_kept_with_enabled_false(): void
    {
        $rows = [
            (object) [
                'id'          => 2,
                'url'         => '/x',
                'action_data' => json_encode(['url' => '/y']),
                'action_code' => 302,
                'status'      => 'disabled',
            ],
        ];
        $source = new Redirection_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );

        $rules = $source->rules();
        $this->assertCount(1, $rules);
        $this->assertFalse($rules[0]->enabled);
    }

    public function test_malformed_action_data_skipped(): void
    {
        $rows = [
            (object) [
                'id'          => 3,
                'url'         => '/a',
                'action_data' => 'not-json',
                'action_code' => 301,
                'status'      => 'enabled',
            ],
            (object) [
                'id'          => 4,
                'url'         => '/b',
                'action_data' => json_encode(['no_url_key' => 'x']),
                'action_code' => 301,
                'status'      => 'enabled',
            ],
        ];
        $source = new Redirection_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );
        $this->assertSame([], $source->rules());
    }

    public function test_source_url_normalized(): void
    {
        $rows = [
            (object) [
                'id'          => 5,
                'url'         => '/foo/',
                'action_data' => json_encode(['url' => '/bar/']),
                'action_code' => 301,
                'status'      => 'enabled',
            ],
        ];
        $source = new Redirection_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );
        $rules = $source->rules();
        $this->assertSame('/foo', $rules[0]->source_url, 'source MUST be normalized');
        $this->assertSame('/bar/', $rules[0]->target_url, 'target stays verbatim');
    }

    public function test_regex_rule_excluded(): void
    {
        $rows = [
            (object) [
                'id'          => 1,
                'url'         => '/exact-old',
                'action_data' => json_encode(['url' => '/exact-new']),
                'action_code' => 301,
                'status'      => 'enabled',
                'regex'       => 0,
            ],
            (object) [
                'id'          => 2,
                'url'         => '^/regex/(.+)$',
                'action_data' => json_encode(['url' => '/$1']),
                'action_code' => 301,
                'status'      => 'enabled',
                'regex'       => 1,
            ],
        ];
        $source = new Redirection_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );

        $rules = $source->rules();

        $this->assertCount(1, $rules, 'regex rule must be excluded');
        $this->assertSame('/exact-old', $rules[0]->source_url);
    }

    public function test_default_sql_includes_regex_filter(): void
    {
        // Capture the SQL the default get_rows_fn builds against a fake $wpdb.
        $capturedSql = null;
        $fakeWpdb   = new class($capturedSql) {
            public string $prefix = 'wp_';
            public function __construct(public ?string &$capturedSql) {}
            public function get_results(string $sql): array {
                $this->capturedSql = $sql;
                return [];
            }
        };
        $previousWpdb     = $GLOBALS['wpdb'] ?? null;
        $GLOBALS['wpdb']  = $fakeWpdb;
        try {
            $source = new Redirection_Source(
                table_exists_fn: static fn (): bool => true
            );
            $source->rules();
            $this->assertNotNull($capturedSql, 'default closure must hit get_results');
            $this->assertStringContainsString('regex = 0', (string) $capturedSql);
        } finally {
            if ($previousWpdb === null) {
                unset($GLOBALS['wpdb']);
            } else {
                $GLOBALS['wpdb'] = $previousWpdb;
            }
        }
    }
}
