<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Speed\Image_Fixes_Writer;

final class ImageFixesWriterApplyTest extends TestCase
{
    /** @var array<int,object> */
    private array $posts = [];
    private array $updated = [];

    protected function setUp(): void
    {
        // Match SpeedFixesWriterTest's global $wpdb double: insert() captures
        // rows, insert_id increments. Copy the exact double used there.
        global $wpdb;
        $wpdb = new class() {
            public string $prefix = 'wp_';
            public int $insert_id = 0;
            public array $rows = [];
            public function insert(string $table, array $row): int
            {
                $this->rows[] = $row;
                $this->insert_id = count($this->rows);
                return 1;
            }
        };
    }

    private function writer(): Image_Fixes_Writer
    {
        return new Image_Fixes_Writer(
            get_post: fn(int $id): ?object => $this->posts[$id] ?? null,
            update_post: function (array $args): int {
                $this->updated[] = $args['ID'];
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

    public function test_applies_writes_history_per_image_with_real_post_id(): void
    {
        global $wpdb;
        $this->post(7, '<img src="a.jpg"><img src="b.jpg"><img src="c.jpg">');
        $res = $this->writer()->apply_to_posts([7], ['img_lazy'], 0, 'job-1');

        $this->assertSame([7], $this->updated); // ONE wp_update_post for the post
        $this->assertSame(7, $res['posts'][0]['post_id']);
        $this->assertCount(2, $res['posts'][0]['applied']); // first img excluded
        $this->assertCount(2, $wpdb->rows);

        $row = $wpdb->rows[0];
        $this->assertSame('post_image', $row['target_type']);
        $this->assertSame(7, $row['post_id']); // real post id, NOT 0
        $this->assertSame('speed:img_lazy', $row['field']);
        $this->assertSame('job-1', $row['job_id']);
        $this->assertSame('applied', $row['status']);
        $this->assertSame('7:' . md5('<img src="b.jpg">'), $row['target_key']);
        $this->assertSame('<img src="b.jpg">', $row['before_value']);
        $this->assertStringContainsString('loading="lazy"', $row['after_value']);
    }

    public function test_second_run_is_idempotent(): void
    {
        global $wpdb;
        $this->post(7, '<img src="a.jpg"><img src="b.jpg">');
        $this->writer()->apply_to_posts([7], ['img_lazy'], 0, 'job-1');
        $rows_after_first = count($wpdb->rows);

        $res = $this->writer()->apply_to_posts([7], ['img_lazy'], 0, 'job-2');
        $this->assertCount($rows_after_first, $wpdb->rows); // no new history
        $this->assertSame([], $res['posts'][0]['applied']);
        $this->assertSame([7], array_slice($this->updated, 0, 1)); // no second update either
        $this->assertCount(1, $this->updated);
    }

    public function test_update_failure_marks_post_failed_and_writes_no_history(): void
    {
        global $wpdb;
        $this->posts[7] = (object) ['ID' => 7, 'post_content' => '<img src="a.jpg"><img src="b.jpg">'];
        $w = new Image_Fixes_Writer(
            get_post: fn(int $id): ?object => $this->posts[$id] ?? null,
            update_post: fn(array $args): int => 0, // failure
            resolve_attachment_dims: fn(string $src): ?array => null,
            webp_sibling: fn(string $src): ?string => null,
            webp_delivery_active: fn(): bool => false,
            esc_url: fn(string $u): string => $u,
        );
        $res = $w->apply_to_posts([7], ['img_lazy'], 0, 'job-1');
        $this->assertSame('update_failed', $res['posts'][0]['error']);
        $this->assertSame([], $wpdb->rows);
    }

    public function test_per_post_failures_do_not_abort_batch(): void
    {
        $this->post(7, '<img src="a.jpg"><img src="b.jpg">');
        $res = $this->writer()->apply_to_posts([99, 7], ['img_lazy'], 0, 'job-1');
        $this->assertCount(2, $res['posts']);
        $this->assertSame('post_not_found', $res['posts'][0]['skipped'][0]['reason']);
        $this->assertCount(1, $res['posts'][1]['applied']);
    }

    public function test_duplicate_identical_tags_edit_correct_occurrence(): void
    {
        global $wpdb;
        $this->post(7, '<img src="dup.jpg"><img src="dup.jpg"><img src="dup.jpg">');
        $res = $this->writer()->apply_to_posts([7], ['img_lazy'], 0, 'job-1');

        $final = $this->posts[7]->post_content;
        // img #1 (LCP) must stay pristine; #2 and #3 get lazy.
        $this->assertStringStartsWith('<img src="dup.jpg"><img src="dup.jpg" loading="lazy"', $final);
        $this->assertSame(2, substr_count($final, 'loading="lazy"'));
        $this->assertCount(2, $res['posts'][0]['applied']);
        $this->assertCount(2, $wpdb->rows);
    }

    public function test_stacked_fixes_one_image_collapse_to_single_row(): void
    {
        global $wpdb;
        $this->post(7, '<p>x</p><img src="https://ex.org/b-300x200.jpg"><img src="https://ex.org/c-10x20.jpg">');
        $res = $this->writer()->apply_to_posts([7], ['img_dim', 'img_lazy'], 0, 'job-1');

        // Image b (first) gets dim only (LCP excluded from lazy); image c gets dim+lazy.
        $this->assertCount(2, $wpdb->rows);
        $fields = array_column($wpdb->rows, 'field');
        $this->assertContains('speed:img_dim', $fields);
        $this->assertContains('speed:img_dim+img_lazy', $fields);
        // The collapsed row spans original → final.
        foreach ($wpdb->rows as $row) {
            if ($row['field'] === 'speed:img_dim+img_lazy') {
                $this->assertSame('<img src="https://ex.org/c-10x20.jpg">', $row['before_value']);
                $this->assertStringContainsString('width="10"', $row['after_value']);
                $this->assertStringContainsString('loading="lazy"', $row['after_value']);
            }
        }
    }
}
