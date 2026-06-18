<?php
declare(strict_types=1);

namespace SeoAgent\Tests\History;

use PHPUnit\Framework\TestCase;
use SeoAgent\History\Post_Reverter;
use SeoAgent\Adapters\Seo_Fields_Adapter;

final class PostReverterTest extends TestCase
{
    public function test_target_type_is_post(): void
    {
        $adapter  = $this->createMock(Seo_Fields_Adapter::class);
        $reverter = new Post_Reverter($adapter);
        $this->assertSame('post', $reverter->target_type());
    }

    public function test_revert_writes_before_value_via_adapter_and_returns_rolled_back(): void
    {
        $row = (object) [
            'post_id'      => 42,
            'field'        => 'title',
            'before_value' => 'Old Title',
            'after_value'  => 'New Title',
        ];

        $adapter = $this->createMock(Seo_Fields_Adapter::class);
        $adapter->method('supports')->with('title')->willReturn(true);
        $adapter->method('get_seo_title')->with(42)->willReturn('New Title');
        $adapter->expects($this->once())->method('set_seo_title')->with(42, 'Old Title');

        $reverter = new Post_Reverter($adapter);
        $result   = $reverter->revert($row);

        $this->assertSame('rolled_back', $result['status']);
        $this->assertSame('New Title', $result['before_now']);
    }

    public function test_revert_skipped_when_adapter_does_not_support_field(): void
    {
        $row = (object) [
            'post_id'      => 42,
            'field'        => 'redirect:chain:collapse',
            'before_value' => 'x',
        ];

        $adapter = $this->createMock(Seo_Fields_Adapter::class);
        $adapter->method('supports')->willReturn(false);
        $adapter->expects($this->never())->method('set_seo_title');

        $reverter = new Post_Reverter($adapter);
        $result   = $reverter->revert($row);

        $this->assertSame('skipped', $result['status']);
        $this->assertSame('adapter does not support field', $result['reason']);
    }

    public function test_revert_failed_when_adapter_set_throws(): void
    {
        $row = (object) [
            'post_id'      => 42,
            'field'        => 'title',
            'before_value' => 'x',
        ];

        $adapter = $this->createMock(Seo_Fields_Adapter::class);
        $adapter->method('supports')->willReturn(true);
        $adapter->method('get_seo_title')->willReturn('y');
        $adapter->method('set_seo_title')->willThrowException(new \RuntimeException('write failed'));

        $reverter = new Post_Reverter($adapter);
        $result   = $reverter->revert($row);

        $this->assertSame('failed', $result['status']);
        $this->assertSame('write failed', $result['reason']);
    }
}
