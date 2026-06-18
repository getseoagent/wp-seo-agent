<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Speed\Image_Fixes_Writer;

final class ImageFixesWriterLazyTest extends TestCase
{
    /** @var array<int,object> */
    private array $posts = [];
    private array $updated = [];

    private function writer(): Image_Fixes_Writer
    {
        return new Image_Fixes_Writer(
            get_post: fn(int $id): ?object => $this->posts[$id] ?? null,
            update_post: function (array $args): int {
                $this->updated[] = $args;
                $this->posts[$args['ID']]->post_content = $args['post_content'];
                return $args['ID'];
            },
            resolve_attachment_dims: fn(string $src): ?array => null,
            webp_sibling: fn(string $src): ?string => null,
            webp_delivery_active: fn(): bool => false,
            esc_url: fn(string $u): string => $u,
        );
    }

    private function post(int $id, string $content): void
    {
        $this->posts[$id] = (object) ['ID' => $id, 'post_content' => $content];
    }

    public function test_adds_lazy_and_decoding_skipping_first_image(): void
    {
        $this->post(1, '<p>x</p><img src="a.jpg"><p>y</p><img src="b.jpg"><img src="c.jpg">');
        $res = $this->writer()->plan_post_edits(1, ['img_lazy']);
        // First image excluded (LCP protection) — only b and c edited.
        $this->assertCount(2, $res['edits']);
        $this->assertStringContainsString('loading="lazy"', $res['edits'][0]['after']);
        $this->assertStringContainsString('decoding="async"', $res['edits'][0]['after']);
        $this->assertSame('img_lazy', $res['edits'][0]['fix']);
        $this->assertCount(1, $res['skipped']); // the first image
        $this->assertSame('first_image_lcp_protection', $res['skipped'][0]['reason']);
    }

    public function test_existing_loading_attr_left_alone(): void
    {
        $this->post(1, '<img src="a.jpg"><img src="b.jpg" loading="eager"><img src="c.jpg" loading="lazy">');
        $res = $this->writer()->plan_post_edits(1, ['img_lazy']);
        $this->assertCount(0, $res['edits']);
        $reasons = array_column($res['skipped'], 'reason');
        $this->assertContains('has_loading_attr', $reasons);
    }

    public function test_decoding_not_duplicated(): void
    {
        $this->post(1, '<img src="a.jpg"><img src="b.jpg" decoding="async">');
        $res = $this->writer()->plan_post_edits(1, ['img_lazy']);
        $this->assertCount(1, $res['edits']);
        $this->assertSame(1, substr_count($res['edits'][0]['after'], 'decoding='));
    }

    public function test_self_closing_and_utf8_survive(): void
    {
        $this->post(1, "<p>текст ü</p><img src=\"a.jpg\" /><img src=\"б.jpg\" alt=\"картинка\"/>");
        $res = $this->writer()->plan_post_edits(1, ['img_lazy']);
        $this->assertCount(1, $res['edits']);
        $this->assertStringContainsString('alt="картинка"', $res['edits'][0]['after']);
        $this->assertStringEndsWith('/>', $res['edits'][0]['after']);
    }

    public function test_missing_post_reports_skip(): void
    {
        $res = $this->writer()->plan_post_edits(99, ['img_lazy']);
        $this->assertSame([], $res['edits']);
        $this->assertSame('post_not_found', $res['skipped'][0]['reason']);
    }

    public function test_apostrophe_in_double_quoted_attr_is_still_edited(): void
    {
        $this->post(1, '<img src="hero.jpg"><img src="a.jpg" alt="it\'s fine">');
        $res = $this->writer()->plan_post_edits(1, ['img_lazy']);
        $this->assertCount(1, $res['edits']);
        $this->assertStringContainsString('loading="lazy"', $res['edits'][0]['after']);
        $this->assertStringContainsString("alt=\"it's fine\"", $res['edits'][0]['after']);
        $reasons = array_column($res['skipped'], 'reason');
        $this->assertNotContains('unparseable_tag', $reasons);
    }

    public function test_gt_inside_attribute_value_is_skipped_not_corrupted(): void
    {
        $this->post(1, '<img src="first.jpg"><img src="a.jpg" alt="before > after">');
        $res = $this->writer()->plan_post_edits(1, ['img_lazy']);
        // The truncated match must be skipped, never edited.
        $this->assertCount(0, $res['edits']);
        $reasons = array_column($res['skipped'], 'reason');
        $this->assertContains('unparseable_tag', $reasons);
        // And nothing may inject inside the alt value under any future change.
        foreach ($res['edits'] as $e) {
            $this->assertStringNotContainsString('alt="before loading=', $e['after']);
        }
    }
}
