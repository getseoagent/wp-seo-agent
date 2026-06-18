<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Menus\Menu_Item_Issue;

final class MenuItemIssueTest extends TestCase {

    public function test_constructs_with_all_fields(): void {
        $issue = new Menu_Item_Issue(
            menu_item_id:     42,
            menu_id:          7,
            menu_name:        'Primary',
            issue_type:       'orphan_post',
            item_type:        'post_type',
            object_id:        99,
            current_url:      'https://example.test/old/',
            current_label:    'About',
            suggested_action: 'remove',
            suggested_url:    null,
            reason:           'post 99 trashed',
            status_code:      null,
        );

        $this->assertSame( 42, $issue->menu_item_id );
        $this->assertSame( 'Primary', $issue->menu_name );
        $this->assertSame( 'orphan_post', $issue->issue_type );
        $this->assertSame( 'remove', $issue->suggested_action );
        $this->assertNull( $issue->suggested_url );
    }

    public function test_chain_url_carries_suggested_url(): void {
        $issue = new Menu_Item_Issue(
            menu_item_id:     12,
            menu_id:          1,
            menu_name:        'Footer',
            issue_type:       'chain_url',
            item_type:        'custom',
            object_id:        0,
            current_url:      'https://example.test/old-page/',
            current_label:    'Old',
            suggested_action: 'repoint',
            suggested_url:    'https://example.test/new-page/',
            reason:           'redirect chain head',
            status_code:      301,
        );

        $this->assertSame( 'repoint', $issue->suggested_action );
        $this->assertSame( 'https://example.test/new-page/', $issue->suggested_url );
    }
}
