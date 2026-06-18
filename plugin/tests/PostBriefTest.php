<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Post_Brief;

final class PostBriefTest extends TestCase
{
    protected function setUp(): void
    {
        // Use the backing store that the bootstrap stubs actually read/write.
        $GLOBALS['_postmeta_store'] = [];
    }

    public function test_get_returns_empty_string_when_absent(): void
    {
        $this->assertSame('', Post_Brief::get(7));
    }

    public function test_set_then_get_roundtrips(): void
    {
        $this->assertTrue(Post_Brief::set(7, '  emphasize lab testing  '));
        $this->assertSame('emphasize lab testing', Post_Brief::get(7));
    }

    public function test_empty_instructions_deletes_and_returns_true(): void
    {
        Post_Brief::set(7, 'something');
        $this->assertTrue(Post_Brief::set(7, '   '));
        $this->assertSame('', Post_Brief::get(7));
    }

    public function test_over_budget_rejected_without_writing(): void
    {
        Post_Brief::set(7, 'keep me');
        $tooLong = str_repeat('a', 1501);
        $this->assertFalse(Post_Brief::set(7, $tooLong));
        $this->assertSame('keep me', Post_Brief::get(7)); // unchanged
    }

    public function test_clear_removes_meta(): void
    {
        Post_Brief::set(7, 'x');
        Post_Brief::clear(7);
        $this->assertSame('', Post_Brief::get(7));
    }

    public function test_get_clamps_oversized_stored_value_as_backstop(): void
    {
        $GLOBALS['_postmeta_store'][7][Post_Brief::META_KEY] = str_repeat('b', 2000);
        $this->assertSame(1500, strlen(Post_Brief::get(7)));
    }

    public function test_multibyte_over_budget_rejected(): void
    {
        // 1501 multibyte chars (each 3 bytes in UTF-8) — over the CHAR budget.
        $tooLong = str_repeat('あ', 1501);
        $this->assertFalse(Post_Brief::set(7, $tooLong));
        $this->assertSame('', Post_Brief::get(7));
    }

    public function test_clamp_backstop_is_mb_safe(): void
    {
        $GLOBALS['_postmeta_store'][7]['_seoagent_post_brief'] = str_repeat('あ', 2000);
        $clamped = Post_Brief::get(7);
        $this->assertSame(1500, mb_strlen($clamped));               // 1500 chars, not bytes
        $this->assertTrue(mb_check_encoding($clamped, 'UTF-8'));     // valid UTF-8, not split
    }
}
