<?php
declare(strict_types=1);

namespace SeoAgent\Tests\History;

use PHPUnit\Framework\TestCase;
use SeoAgent\History\Attachment_Alt_Reverter;

final class AttachmentAltReverterTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['_postmeta_store'] = [];
    }

    public function test_target_type(): void
    {
        $this->assertSame('attachment_alt', (new Attachment_Alt_Reverter())->target_type());
    }

    public function test_revert_restores_empty_alt_by_deleting_meta(): void
    {
        $id = 88;
        $GLOBALS['_postmeta_store'][$id]['_wp_attachment_image_alt'] = 'NEW';

        $row = (object) ['target_key' => (string) $id, 'before_value' => ''];
        $res = (new Attachment_Alt_Reverter())->revert($row);

        $this->assertSame('rolled_back', $res['status']);
        $this->assertSame('NEW', $res['before_now']);
        $this->assertSame('', get_post_meta($id, '_wp_attachment_image_alt', true));
        $this->assertArrayNotHasKey('_wp_attachment_image_alt', $GLOBALS['_postmeta_store'][$id] ?? []);
    }

    public function test_revert_restores_previous_non_empty_alt(): void
    {
        $id = 89;
        $GLOBALS['_postmeta_store'][$id]['_wp_attachment_image_alt'] = 'NEW';

        $row = (object) ['target_key' => (string) $id, 'before_value' => 'OLD'];
        $res = (new Attachment_Alt_Reverter())->revert($row);

        $this->assertSame('rolled_back', $res['status']);
        $this->assertSame('NEW', $res['before_now']);
        $this->assertSame('OLD', get_post_meta($id, '_wp_attachment_image_alt', true));
    }

    public function test_revert_skips_when_id_missing(): void
    {
        $res = (new Attachment_Alt_Reverter())->revert((object) ['target_key' => '0', 'before_value' => '']);
        $this->assertSame('skipped', $res['status']);
    }
}
