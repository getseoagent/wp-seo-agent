<?php
declare(strict_types=1);

namespace SeoAgent\Tests\Redirects;

use PHPUnit\Framework\TestCase;
use SeoAgent\Redirects\Redirect_Chain_Preview;

final class RedirectChainPreviewTest extends TestCase
{
    public function test_chain_preview_holds_head_hops_terminal_and_head_rule_metadata(): void
    {
        $preview = new Redirect_Chain_Preview(
            chain_head: '/old-product',
            hops: ['/old-product', '/product-v2', '/product'],
            terminal: '/product',
            terminal_status: 200,
            head_plugin_source: 'redirection',
            head_raw_row_id: 142,
            head_source_url: '/old-product',
            head_target_url_before: '/product-v2',
            head_status_code: 301,
            after_target: '/product',
            apply_blocked: false,
        );

        $this->assertSame('/old-product', $preview->chain_head);
        $this->assertSame(['/old-product', '/product-v2', '/product'], $preview->hops);
        $this->assertSame('/product', $preview->terminal);
        $this->assertSame(200, $preview->terminal_status);
        $this->assertSame('redirection', $preview->head_plugin_source);
        $this->assertSame(142, $preview->head_raw_row_id);
        $this->assertSame('/product', $preview->after_target);
        $this->assertFalse($preview->apply_blocked);
    }

    public function test_chain_preview_is_immutable(): void
    {
        $preview = new Redirect_Chain_Preview(
            chain_head: '/a', hops: ['/a', '/b'], terminal: '/b',
            terminal_status: 200,
            head_plugin_source: 'rankmath', head_raw_row_id: 1,
            head_source_url: '/a', head_target_url_before: '/b',
            head_status_code: 301, after_target: '/b', apply_blocked: false,
        );
        $reflect = new \ReflectionClass($preview);
        $this->assertTrue($reflect->isReadOnly(), 'Chain_Preview must be readonly');
    }
}
