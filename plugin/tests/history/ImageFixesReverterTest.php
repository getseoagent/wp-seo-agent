<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\History\Image_Fixes_Reverter;

final class ImageFixesReverterTest extends TestCase
{
    /** @var array<int,object> */
    private array $posts = [];

    private function reverter(): Image_Fixes_Reverter
    {
        return new Image_Fixes_Reverter(
            get_post: fn(int $id): ?object => $this->posts[$id] ?? null,
            update_post: function (array $args): int {
                $this->posts[$args['ID']]->post_content = $args['post_content'];
                return $args['ID'];
            },
        );
    }

    private function row(int $post_id, string $before, string $after): object
    {
        return (object) [
            'post_id' => $post_id, 'target_type' => 'post_image',
            'before_value' => $before, 'after_value' => $after,
        ];
    }

    public function test_target_type(): void
    {
        $this->assertSame('post_image', $this->reverter()->target_type());
    }

    public function test_revert_swaps_after_back_to_before(): void
    {
        $this->posts[7] = (object) ['ID' => 7, 'post_content' => '<p>x</p><img src="b.jpg" loading="lazy" decoding="async">'];
        $res = $this->reverter()->revert($this->row(7, '<img src="b.jpg">', '<img src="b.jpg" loading="lazy" decoding="async">'));
        $this->assertSame('rolled_back', $res['status']);
        $this->assertSame('<p>x</p><img src="b.jpg">', $this->posts[7]->post_content);
    }

    public function test_revert_unwraps_picture(): void
    {
        $wrap = '<picture><source type="image/webp" srcset="a.webp"><img src="a.jpg"></picture>';
        $this->posts[7] = (object) ['ID' => 7, 'post_content' => $wrap];
        $res = $this->reverter()->revert($this->row(7, '<img src="a.jpg">', $wrap));
        $this->assertSame('rolled_back', $res['status']);
        $this->assertSame('<img src="a.jpg">', $this->posts[7]->post_content);
    }

    public function test_no_match_fails_with_reason(): void
    {
        $this->posts[7] = (object) ['ID' => 7, 'post_content' => 'content edited since'];
        $res = $this->reverter()->revert($this->row(7, '<img src="b.jpg">', '<img src="b.jpg" loading="lazy">'));
        $this->assertSame('failed', $res['status']);
        $this->assertSame('fragment no longer present (content edited since apply)', $res['reason']);
    }

    public function test_incomplete_row_fails(): void
    {
        $res = $this->reverter()->revert($this->row(0, '', ''));
        $this->assertSame('failed', $res['status']);
        $this->assertSame('incomplete history row', $res['reason']);
    }

    public function test_stacked_collapsed_row_reverts_fully(): void
    {
        $final = '<img src="https://ex.org/c-10x20.jpg" width="10" height="20" loading="lazy" decoding="async">';
        $this->posts[7] = (object) ['ID' => 7, 'post_content' => '<p>x</p>' . $final];
        $res = $this->reverter()->revert($this->row(7, '<img src="https://ex.org/c-10x20.jpg">', $final));
        $this->assertSame('rolled_back', $res['status']);
        $this->assertSame('<p>x</p><img src="https://ex.org/c-10x20.jpg">', $this->posts[7]->post_content);
    }
}
