<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Menus\Menu_Repair_Reverter;
use SeoAgent\Menus\Menu_Item_Sink;

final class MenuRepairReverterTest extends TestCase {

	private function fake_sink(): Menu_Item_Sink {
		return new class implements Menu_Item_Sink {
			public array $calls            = array();
			public bool $next_ok           = true;
			public int $next_restore_id    = 555;

			public function update_url( int $menu_item_id, string $new_url ): bool {
				$this->calls[] = array(
					'op'  => 'update_url',
					'id'  => $menu_item_id,
					'url' => $new_url,
				);
				return $this->next_ok;
			}
			public function remove( int $menu_item_id ): bool {
				$this->calls[] = array(
					'op' => 'remove',
					'id' => $menu_item_id,
				);
				return $this->next_ok;
			}
			public function restore( int $menu_id, array $payload ): int {
				$this->calls[] = array(
					'op'      => 'restore',
					'menu_id' => $menu_id,
					'payload' => $payload,
				);
				return $this->next_ok ? $this->next_restore_id : 0;
			}
		};
	}

	public function test_target_type_is_menu(): void {
		$r = new Menu_Repair_Reverter( $this->fake_sink() );
		$this->assertSame( 'menu', $r->target_type() );
	}

	public function test_revert_repoint_restores_url(): void {
		$sink = $this->fake_sink();
		$r    = new Menu_Repair_Reverter( $sink );

		$row               = new \stdClass();
		$row->field        = 'menu:item:repoint';
		$row->target_key   = '42';
		$row->before_value = json_encode(
			array(
				'menu_item_id' => 42,
				'url'          => 'https://example.test/orig/',
			)
		);

		$out = $r->revert( $row );
		$this->assertSame( 'rolled_back', $out['status'] );
		$this->assertSame( 'update_url', $sink->calls[0]['op'] );
		$this->assertSame( 42, $sink->calls[0]['id'] );
		$this->assertSame( 'https://example.test/orig/', $sink->calls[0]['url'] );
	}

	public function test_revert_remove_restores_via_sink_restore(): void {
		$sink = $this->fake_sink();
		$r    = new Menu_Repair_Reverter( $sink );

		$row               = new \stdClass();
		$row->field        = 'menu:item:remove';
		$row->target_key   = '50';
		$row->before_value = json_encode(
			array(
				'menu_item_id'     => 50,
				'menu_id'          => 1,
				'item_type'        => 'post_type',
				'object'           => 'post',
				'object_id'        => 99,
				'url'              => 'https://example.test/x/',
				'title'            => 'X',
				'menu_order'       => 5,
				'menu_item_parent' => 0,
			)
		);

		$out = $r->revert( $row );
		$this->assertSame( 'rolled_back', $out['status'] );
		$this->assertSame( 'restore', $sink->calls[0]['op'] );
		$this->assertSame( 1, $sink->calls[0]['menu_id'] );
		$this->assertSame( 99, $sink->calls[0]['payload']['menu-item-object-id'] );
		$this->assertSame( 'X', $sink->calls[0]['payload']['menu-item-title'] );
	}

	public function test_revert_fails_on_invalid_json(): void {
		$sink = $this->fake_sink();
		$r    = new Menu_Repair_Reverter( $sink );

		$row               = new \stdClass();
		$row->field        = 'menu:item:repoint';
		$row->before_value = 'not-json';

		$out = $r->revert( $row );
		$this->assertSame( 'failed', $out['status'] );
		$this->assertStringContainsString( 'before_value', $out['reason'] );
	}

	public function test_revert_fails_on_unknown_field(): void {
		$sink = $this->fake_sink();
		$r    = new Menu_Repair_Reverter( $sink );

		$row               = new \stdClass();
		$row->field        = 'menu:item:frobnicate';
		$row->before_value = json_encode( array( 'menu_item_id' => 1 ) );

		$out = $r->revert( $row );
		$this->assertSame( 'failed', $out['status'] );
		$this->assertStringContainsString( 'unknown field', $out['reason'] );
	}

	public function test_revert_repoint_failed_when_sink_returns_false(): void {
		$sink          = $this->fake_sink();
		$sink->next_ok = false;
		$r             = new Menu_Repair_Reverter( $sink );

		$row               = new \stdClass();
		$row->field        = 'menu:item:repoint';
		$row->before_value = json_encode(
			array(
				'menu_item_id' => 1,
				'url'          => 'https://example.test/x/',
			)
		);

		$out = $r->revert( $row );
		$this->assertSame( 'failed', $out['status'] );
	}

	public function test_revert_remove_failed_when_restore_returns_zero(): void {
		$sink                  = $this->fake_sink();
		$sink->next_restore_id = 0;
		$r                     = new Menu_Repair_Reverter( $sink );

		$row               = new \stdClass();
		$row->field        = 'menu:item:remove';
		$row->before_value = json_encode(
			array(
				'menu_item_id' => 1,
				'menu_id'      => 1,
				'url'          => 'https://example.test/x/',
			)
		);

		$out = $r->revert( $row );
		$this->assertSame( 'failed', $out['status'] );
	}
}
