<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\AIOSEO_Redirect_Source;

final class AIOSEORedirectSourceTest extends TestCase
{
    public function test_name(): void
    {
        $s = new AIOSEO_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn (): array => []
        );
        $this->assertSame('aioseo', $s->name());
    }

    public function test_unavailable_when_table_missing(): void
    {
        $s = new AIOSEO_Redirect_Source(
            table_exists_fn: static fn (): bool => false,
            get_rows_fn:     static fn (): array => []
        );
        $this->assertFalse($s->is_available());
        $this->assertSame([], $s->rules());
    }

    public function test_is_available_caches_result(): void
    {
        $calls = 0;
        $s = new AIOSEO_Redirect_Source(
            table_exists_fn: function () use (&$calls): bool { $calls++; return true; },
            get_rows_fn:     static fn (): array => []
        );
        $s->is_available();
        $s->is_available();
        $s->is_available();
        $this->assertSame(1, $calls, 'is_available() caches; closure invoked once per instance');
    }

    public function test_basic_row_emits_rule(): void
    {
        $rows = [
            (object) [
                'id'         => 10,
                'source_url' => '/old',
                'target_url' => '/new',
                'type'       => '301',
                'match_type' => 'exact',
                'enabled'    => 1,
                'deleted_at' => null,
            ],
        ];
        $s = new AIOSEO_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );

        $rules = $s->rules();
        $this->assertCount(1, $rules);
        $this->assertSame('/old', $rules[0]->source_url);
        $this->assertSame('/new', $rules[0]->target_url);
        $this->assertSame(301, $rules[0]->status_code);
        $this->assertSame('aioseo', $rules[0]->plugin_source);
        $this->assertSame(10, $rules[0]->raw_row_id);
        $this->assertTrue($rules[0]->enabled);
    }

    public function test_disabled_row_kept_with_enabled_false(): void
    {
        $rows = [
            (object) [
                'id'         => 11,
                'source_url' => '/x',
                'target_url' => '/y',
                'type'       => '302',
                'match_type' => 'exact',
                'enabled'    => 0,
                'deleted_at' => null,
            ],
        ];
        $s = new AIOSEO_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );

        $rules = $s->rules();
        $this->assertCount(1, $rules);
        $this->assertFalse($rules[0]->enabled);
    }

    public function test_soft_deleted_rows_skipped(): void
    {
        $rows = [
            (object) [
                'id'         => 12,
                'source_url' => '/a',
                'target_url' => '/b',
                'type'       => '301',
                'match_type' => 'exact',
                'enabled'    => 1,
                'deleted_at' => '2026-04-01 12:00:00',
            ],
        ];
        $s = new AIOSEO_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );
        $this->assertSame([], $s->rules());
    }

    public function test_non_exact_match_type_dropped(): void
    {
        foreach ( ['regex', 'contains', 'start', 'end', 'pattern'] as $mt ) {
            $rows = [
                (object) [
                    'id'         => 13,
                    'source_url' => '/a',
                    'target_url' => '/b',
                    'type'       => '301',
                    'match_type' => $mt,
                    'enabled'    => 1,
                    'deleted_at' => null,
                ],
            ];
            $s = new AIOSEO_Redirect_Source(
                table_exists_fn: static fn (): bool => true,
                get_rows_fn:     static fn () => $rows
            );
            $this->assertSame([], $s->rules(), "match_type {$mt} should be dropped");
        }
    }

    public function test_source_url_normalized(): void
    {
        $rows = [
            (object) [
                'id'         => 14,
                'source_url' => '/foo/',
                'target_url' => '/bar/',
                'type'       => '301',
                'match_type' => 'exact',
                'enabled'    => 1,
                'deleted_at' => null,
            ],
        ];
        $s = new AIOSEO_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );
        $rules = $s->rules();
        $this->assertSame('/foo', $rules[0]->source_url, 'source MUST be normalized');
        $this->assertSame('/bar/', $rules[0]->target_url, 'target stays verbatim');
    }
}
