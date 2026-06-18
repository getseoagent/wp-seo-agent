<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Graph_Builder;
use SeoAgent\Redirects\Redirect_Rule;
use SeoAgent\Redirects\Redirect_Source;

final class RedirectGraphBuilderTest extends TestCase
{
    public function test_build_from_empty_source_list(): void
    {
        $g = (new Redirect_Graph_Builder([]))->build();
        $this->assertSame([], $g->nodes());
    }

    public function test_build_merges_rules_from_multiple_sources(): void
    {
        $source_a = new class implements Redirect_Source {
            public function name(): string { return 'redirection'; }
            public function is_available(): bool { return true; }
            public function rules(): array {
                return [ new Redirect_Rule('/a', '/b', 301, 'redirection', 1, true) ];
            }
        };
        $source_b = new class implements Redirect_Source {
            public function name(): string { return 'htaccess'; }
            public function is_available(): bool { return true; }
            public function rules(): array {
                return [ new Redirect_Rule('/c', '/d', 301, 'htaccess', null, true) ];
            }
        };

        $g = (new Redirect_Graph_Builder([$source_a, $source_b]))->build();
        $this->assertSame(['/a', '/b', '/c', '/d'], $g->nodes());
    }

    public function test_build_skips_unavailable_sources(): void
    {
        $absent = new class implements Redirect_Source {
            public function name(): string { return 'redirection'; }
            public function is_available(): bool { return false; }
            public function rules(): array {
                throw new \RuntimeException('rules() should not be called when unavailable');
            }
        };
        $g = (new Redirect_Graph_Builder([$absent]))->build();
        $this->assertSame([], $g->nodes());
    }
}
