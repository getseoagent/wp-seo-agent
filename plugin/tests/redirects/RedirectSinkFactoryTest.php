<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\AIOSEO_Sink;
use SeoAgent\Redirects\Rank_Math_Sink;
use SeoAgent\Redirects\Redirection_Sink;
use SeoAgent\Redirects\Redirect_Sink_Factory;

final class RedirectSinkFactoryTest extends TestCase
{
    public function test_for_redirection_returns_redirection_sink(): void
    {
        $factory = new Redirect_Sink_Factory($this->fakeDb());
        $this->assertInstanceOf(Redirection_Sink::class, $factory->for('redirection'));
    }

    public function test_for_rankmath_returns_rank_math_sink(): void
    {
        $factory = new Redirect_Sink_Factory($this->fakeDb());
        $this->assertInstanceOf(Rank_Math_Sink::class, $factory->for('rankmath'));
    }

    public function test_for_aioseo_returns_aioseo_sink(): void
    {
        $factory = new Redirect_Sink_Factory($this->fakeDb());
        $this->assertInstanceOf(AIOSEO_Sink::class, $factory->for('aioseo'));
    }

    public function test_for_htaccess_returns_null(): void
    {
        $factory = new Redirect_Sink_Factory($this->fakeDb());
        $this->assertNull($factory->for('htaccess'));
    }

    public function test_for_unknown_plugin_source_returns_null(): void
    {
        $factory = new Redirect_Sink_Factory($this->fakeDb());
        $this->assertNull($factory->for('seopress'));
    }

    private function fakeDb(): object
    {
        return new class { public string $prefix = 'wp_'; };
    }
}
