<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Menus\Nav_Menu_Item_Sink;

final class NavMenuItemSinkTest extends TestCase {

    public function test_update_url_returns_true_on_success(): void {
        $captured = array();
        $update   = function ( int $menu_id, int $item_id, array $data, array $args = array() ) use ( &$captured ): int {
            $captured = compact( 'menu_id', 'item_id', 'data', 'args' );
            return $item_id;
        };

        $sink = new Nav_Menu_Item_Sink(
            update_nav_menu_item: $update,
            delete_post: static fn ( int $id, bool $force ): bool => true,
            get_nav_item: static function ( int $id ) {
                $o                      = new \stdClass();
                $o->ID                  = $id;
                $o->menu_item_parent    = 0;
                return $o;
            },
            menu_id_for_item: static fn ( int $id ): int => 7,
        );

        $ok = $sink->update_url( 42, 'https://example.test/new/' );
        $this->assertTrue( $ok );
        $this->assertSame( 7, $captured['menu_id'] );
        $this->assertSame( 42, $captured['item_id'] );
        $this->assertSame( 'https://example.test/new/', $captured['data']['menu-item-url'] );
    }

    public function test_update_url_returns_false_when_wp_returns_zero(): void {
        $sink = new Nav_Menu_Item_Sink(
            update_nav_menu_item: static fn (): int => 0,
            delete_post: static fn ( int $id, bool $force ): bool => true,
            get_nav_item: static function ( int $id ) {
                $o     = new \stdClass();
                $o->ID = $id;
                return $o;
            },
            menu_id_for_item: static fn ( int $id ): int => 7,
        );

        $this->assertFalse( $sink->update_url( 42, 'https://example.test/x/' ) );
    }

    public function test_remove_returns_true_on_delete_success(): void {
        $captured = array();
        $delete   = function ( int $id, bool $force ) use ( &$captured ): bool {
            $captured = array( 'id' => $id, 'force' => $force );
            return true;
        };

        $sink = new Nav_Menu_Item_Sink(
            update_nav_menu_item: static fn (): int => 0,
            delete_post: $delete,
            get_nav_item: static fn ( int $id ): ?object => null,
            menu_id_for_item: static fn ( int $id ): int => 0,
        );

        $this->assertTrue( $sink->remove( 42 ) );
        $this->assertSame( 42, $captured['id'] );
        $this->assertTrue( $captured['force'] );
    }

    public function test_restore_calls_update_with_zero_item_id(): void {
        $captured = array();
        $update   = function ( int $menu_id, int $item_id, array $data, array $args = array() ) use ( &$captured ): int {
            $captured = compact( 'menu_id', 'item_id', 'data' );
            return 101;
        };

        $sink = new Nav_Menu_Item_Sink(
            update_nav_menu_item: $update,
            delete_post: static fn ( int $id, bool $force ): bool => true,
            get_nav_item: static fn ( int $id ): ?object => null,
            menu_id_for_item: static fn ( int $id ): int => 0,
        );

        $new_id = $sink->restore( 7, array(
            'menu-item-title'   => 'Old',
            'menu-item-url'     => 'https://example.test/old/',
            'menu-item-type'    => 'custom',
            'menu-item-parent-id' => 0,
            'menu-item-position' => 3,
            'menu-item-status'   => 'publish',
        ) );

        $this->assertSame( 101, $new_id );
        $this->assertSame( 7, $captured['menu_id'] );
        $this->assertSame( 0, $captured['item_id'] );
        $this->assertSame( 'Old', $captured['data']['menu-item-title'] );
    }
}
