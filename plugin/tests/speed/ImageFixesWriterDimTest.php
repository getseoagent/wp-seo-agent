<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Speed\Image_Fixes_Writer;

final class ImageFixesWriterDimTest extends TestCase
{
    /** @var array<int,object> */
    private array $posts = [];

    private function writer(?\Closure $dims = null): Image_Fixes_Writer
    {
        return new Image_Fixes_Writer(
            get_post: fn(int $id): ?object => $this->posts[$id] ?? null,
            update_post: fn(array $args): int => $args['ID'],
            resolve_attachment_dims: $dims ?? fn(string $src): ?array => null,
            webp_sibling: fn(string $src): ?string => null,
            webp_delivery_active: fn(): bool => false,
            esc_url: fn(string $u): string => $u,
        );
    }

    private function post(int $id, string $content): void
    {
        $this->posts[$id] = (object) ['ID' => $id, 'post_content' => $content];
    }

    public function test_dims_from_resized_filename(): void
    {
        $this->post(1, '<img src="https://ex.org/up/a-300x200.jpg" alt="">');
        $res = $this->writer()->plan_post_edits(1, ['img_dim']);
        $this->assertCount(1, $res['edits']);
        $this->assertStringContainsString('width="300"', $res['edits'][0]['after']);
        $this->assertStringContainsString('height="200"', $res['edits'][0]['after']);
    }

    public function test_dims_from_attachment_resolver(): void
    {
        $this->post(1, '<img src="https://ex.org/up/full.jpg">');
        $res = $this->writer(fn(string $src): ?array => [1024, 768])->plan_post_edits(1, ['img_dim']);
        $this->assertStringContainsString('width="1024"', $res['edits'][0]['after']);
        $this->assertStringContainsString('height="768"', $res['edits'][0]['after']);
    }

    public function test_unresolvable_external_image_skips_with_reason(): void
    {
        $this->post(1, '<img src="https://cdn.example.com/ext.jpg">');
        $res = $this->writer()->plan_post_edits(1, ['img_dim']);
        $this->assertSame([], $res['edits']);
        $this->assertSame('unresolvable_dimensions', $res['skipped'][0]['reason']);
        $this->assertSame('https://cdn.example.com/ext.jpg', $res['skipped'][0]['src']);
    }

    public function test_existing_both_dims_silent_partial_skipped(): void
    {
        $this->post(1, '<img src="a-10x10.jpg" width="10" height="10"><img src="b-20x20.jpg" width="20">');
        $res = $this->writer()->plan_post_edits(1, ['img_dim']);
        $this->assertSame([], $res['edits']);
        $this->assertCount(1, $res['skipped']);
        $this->assertSame('partial_dimensions', $res['skipped'][0]['reason']);
    }

    public function test_img_without_src_skipped(): void
    {
        $this->post(1, '<img alt="decorative">');
        $res = $this->writer()->plan_post_edits(1, ['img_dim']);
        $this->assertSame('no_src', $res['skipped'][0]['reason']);
    }

    public function test_dim_applies_to_first_image_too(): void
    {
        // LCP exclusion is img_lazy-only; dims HELP the LCP image (CLS).
        $this->post(1, '<img src="a-5x6.jpg">');
        $res = $this->writer()->plan_post_edits(1, ['img_dim']);
        $this->assertCount(1, $res['edits']);
    }

    public function test_zero_dims_in_filename_not_injected(): void
    {
        $this->post(1, '<img src="https://ex.org/up/spacer-0x0.jpg">');
        $res = $this->writer()->plan_post_edits(1, ['img_dim']);
        $this->assertSame([], $res['edits']);
        $this->assertSame('unresolvable_dimensions', $res['skipped'][0]['reason']);
    }

    public function test_data_uri_src_never_gets_filename_dims(): void
    {
        $this->post(1, '<img src="data:image/png;base64,iVBOR-12x12.png">');
        $res = $this->writer()->plan_post_edits(1, ['img_dim']);
        $this->assertSame([], $res['edits']);
        $this->assertSame('unresolvable_dimensions', $res['skipped'][0]['reason']);
    }

    public function test_query_string_after_size_suffix_still_resolves(): void
    {
        $this->post(1, '<img src="https://ex.org/up/a-300x200.jpg?ver=2">');
        $res = $this->writer()->plan_post_edits(1, ['img_dim']);
        $this->assertCount(1, $res['edits']);
        $this->assertStringContainsString('width="300"', $res['edits'][0]['after']);
    }
}
