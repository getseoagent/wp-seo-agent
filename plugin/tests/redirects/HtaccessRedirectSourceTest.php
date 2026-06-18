<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Htaccess_Redirect_Source;

final class HtaccessRedirectSourceTest extends TestCase
{
    public function test_name(): void
    {
        $s = new Htaccess_Redirect_Source(static fn (): ?string => null);
        $this->assertSame('htaccess', $s->name());
    }

    public function test_unavailable_when_read_returns_null(): void
    {
        $s = new Htaccess_Redirect_Source(static fn (): ?string => null);
        $this->assertFalse($s->is_available());
        $this->assertSame([], $s->rules());
    }

    public function test_is_available_caches_result(): void
    {
        $calls = 0;
        $s = new Htaccess_Redirect_Source(function () use (&$calls): ?string {
            $calls++;
            return "Redirect 301 /a /b\n";
        });
        $s->is_available();
        $s->is_available();
        $s->is_available();
        $this->assertSame(1, $calls, 'is_available() caches; read_fn invoked once per instance');
    }

    public function test_parses_redirect_with_explicit_code(): void
    {
        $s = new Htaccess_Redirect_Source(static fn (): ?string => "Redirect 301 /old /new\n");
        $rules = $s->rules();
        $this->assertCount(1, $rules);
        $this->assertSame('/old', $rules[0]->source_url);
        $this->assertSame('/new', $rules[0]->target_url);
        $this->assertSame(301, $rules[0]->status_code);
        $this->assertSame('htaccess', $rules[0]->plugin_source);
        $this->assertNull($rules[0]->raw_row_id);
        $this->assertTrue($rules[0]->enabled);
    }

    public function test_parses_redirect_with_keyword_code(): void
    {
        $content = "Redirect permanent /a /b\nRedirect temp /c /d\nRedirect seeother /e /f\n";
        $s = new Htaccess_Redirect_Source(static fn () => $content);
        $rules = $s->rules();
        $this->assertSame(301, $rules[0]->status_code, 'permanent → 301');
        $this->assertSame(302, $rules[1]->status_code, 'temp → 302');
        $this->assertSame(303, $rules[2]->status_code, 'seeother → 303');
    }

    public function test_redirect_without_code_defaults_to_302(): void
    {
        $s = new Htaccess_Redirect_Source(static fn () => "Redirect /a /b\n");
        $rules = $s->rules();
        $this->assertCount(1, $rules);
        $this->assertSame(302, $rules[0]->status_code);
    }

    public function test_redirectmatch_skipped(): void
    {
        $s = new Htaccess_Redirect_Source(static fn () => "RedirectMatch 301 ^/old(.*)$ /new\$1\n");
        $this->assertSame([], $s->rules());
    }

    public function test_rewriterule_skipped(): void
    {
        $s = new Htaccess_Redirect_Source(static fn () => "RewriteRule ^old/(.*)$ /new/\$1 [R=301,L]\n");
        $this->assertSame([], $s->rules());
    }

    public function test_comments_skipped(): void
    {
        $s = new Htaccess_Redirect_Source(static fn () => "# Redirect 301 /a /b\n  # Redirect 301 /c /d\n");
        $this->assertSame([], $s->rules());
    }

    public function test_absolute_url_target_kept_verbatim(): void
    {
        $s = new Htaccess_Redirect_Source(static fn () => "Redirect 301 /a https://example.com/b/\n");
        $rules = $s->rules();
        $this->assertSame('https://example.com/b/', $rules[0]->target_url);
    }

    public function test_multiple_rules_on_separate_lines(): void
    {
        $content = "Redirect 301 /a /b\nRedirect 302 /c /d\n";
        $s = new Htaccess_Redirect_Source(static fn () => $content);
        $this->assertCount(2, $s->rules());
    }

    public function test_leading_whitespace_tolerated(): void
    {
        $s = new Htaccess_Redirect_Source(static fn () => "    Redirect 301 /a /b\n");
        $this->assertCount(1, $s->rules());
    }
}
