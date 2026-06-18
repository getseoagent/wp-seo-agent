<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Rank_Math_Redirect_Source;

final class RankMathRedirectSourceTest extends TestCase
{
    public function test_name(): void
    {
        $s = new Rank_Math_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn (): array => []
        );
        $this->assertSame('rankmath', $s->name());
    }

    public function test_unavailable_when_table_missing(): void
    {
        $s = new Rank_Math_Redirect_Source(
            table_exists_fn: static fn (): bool => false,
            get_rows_fn:     static fn (): array => []
        );
        $this->assertFalse($s->is_available());
    }

    public function test_is_available_caches_result(): void
    {
        $calls = 0;
        $s = new Rank_Math_Redirect_Source(
            table_exists_fn: function () use (&$calls): bool { $calls++; return true; },
            get_rows_fn:     static fn (): array => []
        );
        $s->is_available();
        $s->is_available();
        $s->is_available();
        $this->assertSame(1, $calls, 'is_available() caches; closure invoked once per instance');
    }

    public function test_one_row_with_multiple_sources_emits_multiple_rules(): void
    {
        $rows = [
            (object) [
                'id'          => 7,
                'sources'     => serialize([
                    [ 'pattern' => '/a', 'comparison' => 'exact' ],
                    [ 'pattern' => '/b', 'comparison' => 'exact' ],
                ]),
                'url_to'      => '/landing',
                'header_code' => 301,
                'status'      => 'active',
            ],
        ];
        $s = new Rank_Math_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );

        $rules = $s->rules();
        $this->assertCount(2, $rules);
        $this->assertSame('/a', $rules[0]->source_url);
        $this->assertSame('/b', $rules[1]->source_url);
        $this->assertSame('/landing', $rules[0]->target_url);
        $this->assertSame(7, $rules[0]->raw_row_id);
        $this->assertSame('rankmath', $rules[0]->plugin_source);
        $this->assertTrue($rules[0]->enabled);
    }

    public function test_non_exact_comparisons_dropped(): void
    {
        $rows = [
            (object) [
                'id'          => 8,
                'sources'     => serialize([
                    [ 'pattern' => '/keep',  'comparison' => 'exact' ],
                    [ 'pattern' => '/skip1', 'comparison' => 'regex' ],
                    [ 'pattern' => '/skip2', 'comparison' => 'contains' ],
                    [ 'pattern' => '/skip3', 'comparison' => 'start' ],
                    [ 'pattern' => '/skip4', 'comparison' => 'end' ],
                ]),
                'url_to'      => '/x',
                'header_code' => 301,
                'status'      => 'active',
            ],
        ];
        $s = new Rank_Math_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );
        $rules = $s->rules();
        $this->assertCount(1, $rules);
        $this->assertSame('/keep', $rules[0]->source_url);
    }

    public function test_inactive_status_yields_enabled_false(): void
    {
        $rows = [
            (object) [
                'id'          => 9,
                'sources'     => serialize([[ 'pattern' => '/a', 'comparison' => 'exact' ]]),
                'url_to'      => '/b',
                'header_code' => 301,
                'status'      => 'inactive',
            ],
        ];
        $s = new Rank_Math_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );
        $this->assertFalse($s->rules()[0]->enabled);
    }

    public function test_malformed_sources_skipped(): void
    {
        $rows = [
            (object) [
                'id'          => 10,
                'sources'     => 'not-serialized',
                'url_to'      => '/x',
                'header_code' => 301,
                'status'      => 'active',
            ],
        ];
        $s = new Rank_Math_Redirect_Source(
            table_exists_fn: static fn (): bool => true,
            get_rows_fn:     static fn () => $rows
        );
        $this->assertSame([], $s->rules());
    }
}
