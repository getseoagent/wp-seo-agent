<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Media_Alt;

final class MediaAltTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['_postmeta_store']                  = [];
        $GLOBALS['_seoagent_test_posts']             = [];
        $GLOBALS['_seoagent_test_attached_files']    = [];
        $GLOBALS['_seoagent_test_attachment_meta']   = [];
        $GLOBALS['_seoagent_test_image_src']         = [];
        $GLOBALS['_seoagent_test_parents']           = [];
        unset($GLOBALS['wpdb']);
    }

    public function test_set_alt_writes_meta_and_history(): void
    {
        $id = 55;
        $GLOBALS['_postmeta_store'][$id]['_wp_attachment_image_alt'] = '';

        $captured = null;
        $GLOBALS['wpdb'] = new class($captured) {
            public string $prefix = 'wp_';
            public int $insert_id = 777;
            /** @var array<string,mixed>|null */
            public $captured;
            public function __construct(&$captured)
            {
                $this->captured = &$captured;
            }
            public function insert(string $table, array $data): int
            {
                $this->captured = ['table' => $table, 'data' => $data];
                return 1;
            }
        };

        $res = Media_Alt::set_alt($id, 'A desc', 'job-1', 7);

        $this->assertSame('A desc', get_post_meta($id, '_wp_attachment_image_alt', true));
        $this->assertSame(777, $res['history_id']);

        $row = $GLOBALS['wpdb']->captured['data'];
        $this->assertSame('attachment_alt', $row['target_type']);
        $this->assertSame((string) $id, $row['target_key']);
        $this->assertSame('alt', $row['field']);
        $this->assertSame('', $row['before_value']);
        $this->assertSame('A desc', $row['after_value']);
        $this->assertSame($id, $row['post_id']);
        $this->assertSame('job-1', $row['job_id']);
        $this->assertSame(7, $row['user_id']);
    }

    public function test_get_image_returns_base64_and_alt_empty_flag(): void
    {
        $id = 60;
        $GLOBALS['_seoagent_test_posts'][$id] = (object) [
            'post_type'      => 'attachment',
            'post_mime_type' => 'image/jpeg',
        ];
        $file = tempnam(sys_get_temp_dir(), 'seoagent-alt-') . '.jpg';
        file_put_contents($file, 'JPEGBYTES');
        $GLOBALS['_seoagent_test_attached_files'][$id] = $file;
        $GLOBALS['_postmeta_store'][$id]['_wp_attachment_image_alt'] = '';

        $img = Media_Alt::get_image($id);

        $this->assertNotNull($img);
        $this->assertTrue($img['alt_empty']);
        $this->assertSame('image/jpeg', $img['media_type']);
        $this->assertNotEmpty($img['base64']);
        $this->assertSame('JPEGBYTES', base64_decode($img['base64']));

        unlink($file);
    }

    public function test_audit_returns_count_and_sample(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public string $posts = 'wp_posts';
            public string $postmeta = 'wp_postmeta';
            public function esc_like(string $text): string
            {
                return addcslashes($text, '_%\\');
            }
            public function prepare(string $sql, ...$args): string
            {
                return $sql;
            }
            public function get_col(string $sql): array
            {
                return [11, 12];
            }
        };
        $GLOBALS['_seoagent_test_attached_files'][11] = '/var/uploads/a.jpg';
        $GLOBALS['_seoagent_test_attached_files'][12] = '/var/uploads/b.png';
        $GLOBALS['_seoagent_test_image_src'][11] = ['https://test.example/a-150.jpg', 150, 150];
        $GLOBALS['_seoagent_test_image_src'][12] = ['https://test.example/b-150.png', 150, 150];

        $res = Media_Alt::audit();

        $this->assertSame(2, $res['count']);
        $this->assertCount(2, $res['sample']);
        $this->assertSame(11, $res['sample'][0]['attachment_id']);
        $this->assertSame('a.jpg', $res['sample'][0]['filename']);
        $this->assertSame('https://test.example/a-150.jpg', $res['sample'][0]['thumb_url']);
        $this->assertArrayHasKey('attachment_id', $res['sample'][1]);
        $this->assertArrayHasKey('filename', $res['sample'][1]);
        $this->assertArrayHasKey('thumb_url', $res['sample'][1]);
    }
}
