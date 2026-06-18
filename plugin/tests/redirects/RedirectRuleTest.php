<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Rule;

final class RedirectRuleTest extends TestCase
{
    public function test_holds_fields_verbatim(): void
    {
        $rule = new Redirect_Rule(
            source_url:    '/old',
            target_url:    '/new',
            status_code:   301,
            plugin_source: 'redirection',
            raw_row_id:    42,
            enabled:       true
        );

        $this->assertSame('/old', $rule->source_url);
        $this->assertSame('/new', $rule->target_url);
        $this->assertSame(301, $rule->status_code);
        $this->assertSame('redirection', $rule->plugin_source);
        $this->assertSame(42, $rule->raw_row_id);
        $this->assertTrue($rule->enabled);
    }

    public function test_normalize_strips_trailing_slash(): void
    {
        $this->assertSame('/foo', Redirect_Rule::normalize_url('/foo/'));
        $this->assertSame('/foo/bar', Redirect_Rule::normalize_url('/foo/bar/'));
    }

    public function test_normalize_keeps_root(): void
    {
        $this->assertSame('/', Redirect_Rule::normalize_url('/'));
    }

    public function test_normalize_adds_leading_slash_for_relative(): void
    {
        $this->assertSame('/foo', Redirect_Rule::normalize_url('foo'));
    }

    public function test_normalize_lowercases_scheme_and_host(): void
    {
        $this->assertSame(
            'https://example.com/Path',
            Redirect_Rule::normalize_url('HTTPS://Example.COM/Path/')
        );
    }

    public function test_normalize_preserves_query_and_fragment(): void
    {
        $this->assertSame(
            '/foo?bar=baz#hash',
            Redirect_Rule::normalize_url('/foo/?bar=baz#hash')
        );
    }
}
