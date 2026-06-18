<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Speed\Image_Fixes_Writer;

final class ImageFixesWriterWebpTest extends TestCase
{
    /** @var array<int,object> */
    private array $posts = [];

    private function writer(?\Closure $sibling = null, bool $delivery = false): Image_Fixes_Writer
    {
        return new Image_Fixes_Writer(
            get_post: fn(int $id): ?object => $this->posts[$id] ?? null,
            update_post: fn(array $args): int => $args['ID'],
            resolve_attachment_dims: fn(string $src): ?array => null,
            webp_sibling: $sibling ?? fn(string $src): ?string => null,
            webp_delivery_active: fn(): bool => $delivery,
            esc_url: fn(string $u): string => $u,
        );
    }

    private function post(int $id, string $content): void
    {
        $this->posts[$id] = (object) ['ID' => $id, 'post_content' => $content];
    }

    public function test_wraps_in_picture_with_webp_source(): void
    {
        $this->post(1, '<p>x</p><img src="https://ex.org/up/a.jpg" alt="z">');
        $sib = fn(string $src): ?string => preg_replace('/\.jpg$/', '.webp', $src);
        $res = $this->writer($sib)->plan_post_edits(1, ['img_picture_webp']);
        $this->assertCount(1, $res['edits']);
        $after = $res['edits'][0]['after'];
        $this->assertStringStartsWith('<picture>', $after);
        $this->assertStringContainsString('<source type="image/webp" srcset="https://ex.org/up/a.webp">', $after);
        $this->assertStringContainsString('<img src="https://ex.org/up/a.jpg" alt="z">', $after);
        $this->assertStringEndsWith('</picture>', $after);
    }

    public function test_skips_when_delivery_already_active(): void
    {
        $this->post(1, '<img src="a.jpg">');
        $sib = fn(string $src): ?string => 'a.webp';
        $res = $this->writer($sib, true)->plan_post_edits(1, ['img_picture_webp']);
        $this->assertSame([], $res['edits']);
        $this->assertSame('optimizer_webp_delivery_active', $res['skipped'][0]['reason']);
    }

    public function test_skips_when_no_sibling(): void
    {
        $this->post(1, '<img src="a.jpg">');
        $res = $this->writer()->plan_post_edits(1, ['img_picture_webp']);
        $this->assertSame('no_webp_sibling', $res['skipped'][0]['reason']);
    }

    public function test_skips_img_already_inside_picture(): void
    {
        $this->post(1, '<picture><source srcset="a.webp"><img src="a.jpg"></picture>');
        $sib = fn(string $src): ?string => 'a.webp';
        $res = $this->writer($sib)->plan_post_edits(1, ['img_picture_webp']);
        $this->assertSame([], $res['edits']);
        $this->assertSame('already_in_picture', $res['skipped'][0]['reason']);
    }

    public function test_webp_runs_last_so_wrap_contains_dim_and_lazy_edits(): void
    {
        $this->post(1, '<img src="x.jpg"><img src="https://ex.org/a-30x20.jpg">');
        $sib = fn(string $src): ?string => str_contains($src, 'a-30x20') ? 'https://ex.org/a-30x20.webp' : null;
        $res = $this->writer($sib)->plan_post_edits(1, ['img_dim', 'img_lazy', 'img_picture_webp']);
        $wrap = null;
        foreach ($res['edits'] as $e) {
            if ($e['fix'] === 'img_picture_webp') { $wrap = $e['after']; }
        }
        $this->assertNotNull($wrap);
        $this->assertStringContainsString('width="30"', $wrap);
        $this->assertStringContainsString('loading="lazy"', $wrap);
    }

    public function test_webp_url_goes_through_esc_url_closure(): void
    {
        $this->post(1, '<img src="https://ex.org/up/a.jpg">');
        $sib = fn(string $src): ?string => preg_replace('/\.jpg$/', '.webp', $src);
        // Writer constructed with an esc_url that uppercases — proves application.
        $w = new Image_Fixes_Writer(
            get_post: fn(int $id): ?object => $this->posts[$id] ?? null,
            update_post: fn(array $args): int => $args['ID'],
            resolve_attachment_dims: fn(string $src): ?array => null,
            webp_sibling: $sib,
            webp_delivery_active: fn(): bool => false,
            esc_url: fn(string $u): string => strtoupper($u),
        );
        $res = $w->plan_post_edits(1, ['img_picture_webp']);
        $this->assertStringContainsString('srcset="HTTPS://EX.ORG/UP/A.WEBP"', $res['edits'][0]['after']);
    }

    public function test_responsive_srcset_candidates_with_siblings_preserved(): void
    {
        $this->post(1, '<img src="https://ex.org/a.jpg" srcset="https://ex.org/a-300.jpg 300w, https://ex.org/a-600.jpg 600w, https://ex.org/nope.jpg 900w" sizes="(max-width: 600px) 100vw, 600px">');
        $sib = fn(string $src): ?string => str_contains($src, 'nope') ? null : preg_replace('/\.jpg$/', '.webp', $src);
        $res = $this->writer($sib)->plan_post_edits(1, ['img_picture_webp']);
        $after = $res['edits'][0]['after'];
        $this->assertStringContainsString('https://ex.org/a-300.webp 300w', $after);
        $this->assertStringContainsString('https://ex.org/a-600.webp 600w', $after);
        $this->assertStringNotContainsString('nope', substr($after, 0, strpos($after, '<img')));
        $this->assertStringContainsString('sizes="(max-width: 600px) 100vw, 600px"', $after);
    }

    public function test_picture_custom_element_not_confused_with_picture(): void
    {
        $this->post(1, '<picture-slider><img src="a.jpg"></picture-slider>');
        $sib = fn(string $src): ?string => 'a.webp';
        $res = $this->writer($sib)->plan_post_edits(1, ['img_picture_webp']);
        $this->assertCount(1, $res['edits']); // NOT skipped as already_in_picture
    }

    public function test_sizes_with_entity_not_double_escaped(): void
    {
        $this->post(1, '<img src="https://ex.org/a.jpg" srcset="https://ex.org/a-300.jpg 300w" sizes="calc(100vw &amp; 600px)">');
        $sib = fn(string $src): ?string => preg_replace('/\.jpg$/', '.webp', $src);
        $res = $this->writer($sib)->plan_post_edits(1, ['img_picture_webp']);
        $after = $res['edits'][0]['after'];
        $this->assertStringContainsString('sizes="calc(100vw &amp; 600px)"', $after);
        $this->assertStringNotContainsString('&amp;amp;', $after);
    }

    public function test_multiline_srcset_candidates_survive(): void
    {
        $this->post(1, "<img src=\"https://ex.org/a.jpg\" srcset=\"https://ex.org/a-300.jpg 300w,\nhttps://ex.org/a-600.jpg 600w\">");
        $sib = fn(string $src): ?string => preg_replace('/\.jpg$/', '.webp', $src);
        $res = $this->writer($sib)->plan_post_edits(1, ['img_picture_webp']);
        $after = $res['edits'][0]['after'];
        $this->assertStringContainsString('https://ex.org/a-300.webp 300w', $after);
        $this->assertStringContainsString('https://ex.org/a-600.webp 600w', $after);
    }
}
