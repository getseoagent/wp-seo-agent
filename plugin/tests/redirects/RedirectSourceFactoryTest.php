<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Source_Factory;

final class RedirectSourceFactoryTest extends TestCase
{
    public function test_detect_returns_empty_when_nothing_present(): void
    {
        $detected = Redirect_Source_Factory::detect(
            table_exists_fn:    static fn (string $t): bool => false,
            htaccess_exists_fn: static fn (): bool => false
        );
        $this->assertSame([], $detected);
    }

    public function test_detect_lists_redirection_when_table_exists(): void
    {
        $detected = Redirect_Source_Factory::detect(
            table_exists_fn:    static fn (string $t): bool => $t === 'redirection_items',
            htaccess_exists_fn: static fn (): bool => false
        );
        $this->assertSame(['redirection'], $detected);
    }

    public function test_detect_orders_results_consistently(): void
    {
        // Order: redirection → rankmath → aioseo → htaccess
        $detected = Redirect_Source_Factory::detect(
            table_exists_fn: static fn (string $t): bool => in_array(
                $t,
                ['redirection_items', 'rank_math_redirections', 'aioseo_redirects'],
                true
            ),
            htaccess_exists_fn: static fn (): bool => true
        );
        $this->assertSame(['redirection', 'rankmath', 'aioseo', 'htaccess'], $detected);
    }

    public function test_make_all_returns_one_instance_per_detected(): void
    {
        $sources = Redirect_Source_Factory::make_all(['redirection', 'htaccess']);
        $this->assertCount(2, $sources);
        $this->assertSame('redirection', $sources[0]->name());
        $this->assertSame('htaccess', $sources[1]->name());
    }
}
