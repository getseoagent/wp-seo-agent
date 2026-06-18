<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Menus\Menu_Audit;
use SeoAgent\Menus\Menu_Item_Issue;

final class MenuAuditTest extends TestCase {

    public function test_constructs_with_summary_and_samples(): void {
        $issue = new Menu_Item_Issue(
            menu_item_id:     1,
            menu_id:          1,
            menu_name:        'Primary',
            issue_type:       'orphan_post',
            item_type:        'post_type',
            object_id:        99,
            current_url:      'https://example.test/',
            current_label:    'About',
            suggested_action: 'remove',
            suggested_url:    null,
            reason:           'post 99 trashed',
            status_code:      null,
        );

        $audit = new Menu_Audit(
            total_menus:           2,
            total_items:           14,
            orphan_post_count:     3,
            orphan_term_count:     1,
            chain_url_count:       2,
            broken_url_count:      4,
            duplicate_count:       1,
            warnings:              array(),
            samples:               array( $issue ),
            issues:                array(),
            issues_more_count:     0,
        );

        $this->assertSame( 2, $audit->total_menus );
        $this->assertSame( 14, $audit->total_items );
        $this->assertSame( 3, $audit->orphan_post_count );
        $this->assertCount( 1, $audit->samples );
        $this->assertInstanceOf( Menu_Item_Issue::class, $audit->samples[0] );
    }
}
