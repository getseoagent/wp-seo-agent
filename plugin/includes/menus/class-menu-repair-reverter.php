<?php
declare(strict_types=1);

namespace SeoAgent\Menus;

use SeoAgent\History\History_Reverter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../history/interface-history-reverter.php';
require_once __DIR__ . '/interface-menu-item-sink.php';

/**
 * Reverts menu-scoped history rows. Dispatches by `field`:
 *   menu:item:repoint -> sink->update_url($id, $before->url)
 *   menu:item:remove  -> sink->restore($before->menu_id, mapped payload)
 *
 * Outcome contract mirrors Redirect_Collapse_Reverter:
 *   rolled_back / failed (with reason).
 */
final class Menu_Repair_Reverter implements History_Reverter {

	public function __construct(
		private readonly Menu_Item_Sink $sink,
	) {}

	public function target_type(): string {
		return 'menu';
	}

	/**
	 * @return array{status: string, reason?: string, before_now?: mixed}
	 */
	public function revert( object $row ): array {
		$raw    = (string) ( $row->before_value ?? '' );
		$before = json_decode( $raw, true );
		if ( ! is_array( $before ) ) {
			return array(
				'status' => 'failed',
				'reason' => 'invalid before_value JSON',
			);
		}

		$field = (string) ( $row->field ?? '' );
		return match ( $field ) {
			'menu:item:repoint' => $this->revert_repoint( $before ),
			'menu:item:remove'  => $this->revert_remove( $before ),
			default             => array(
				'status' => 'failed',
				'reason' => "unknown field '{$field}'",
			),
		};
	}

	/**
	 * @param array<string, mixed> $before
	 * @return array<string, mixed>
	 */
	private function revert_repoint( array $before ): array {
		$id  = (int) ( $before['menu_item_id'] ?? 0 );
		$url = (string) ( $before['url'] ?? '' );
		if ( $id === 0 || $url === '' ) {
			return array(
				'status' => 'failed',
				'reason' => 'missing menu_item_id or url',
			);
		}

		try {
			$ok = $this->sink->update_url( $id, $url );
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}

		return $ok
			? array(
				'status'     => 'rolled_back',
				'before_now' => null,
			)
			: array(
				'status' => 'failed',
				'reason' => 'sink update_url returned false',
			);
	}

	/**
	 * @param array<string, mixed> $before
	 * @return array<string, mixed>
	 */
	private function revert_remove( array $before ): array {
		$menu_id = (int) ( $before['menu_id'] ?? 0 );
		if ( $menu_id === 0 ) {
			return array(
				'status' => 'failed',
				'reason' => 'missing menu_id',
			);
		}

		$payload = array(
			'menu-item-title'     => (string) ( $before['title'] ?? '' ),
			'menu-item-url'       => (string) ( $before['url'] ?? '' ),
			'menu-item-type'      => (string) ( $before['item_type'] ?? 'custom' ),
			'menu-item-object'    => (string) ( $before['object'] ?? '' ),
			'menu-item-object-id' => (int) ( $before['object_id'] ?? 0 ),
			'menu-item-parent-id' => (int) ( $before['menu_item_parent'] ?? 0 ),
			'menu-item-position'  => (int) ( $before['menu_order'] ?? 0 ),
			'menu-item-status'    => 'publish',
		);

		try {
			$new_id = $this->sink->restore( $menu_id, $payload );
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}

		return $new_id > 0
			? array(
				'status'     => 'rolled_back',
				'before_now' => array( 'new_menu_item_id' => $new_id ),
			)
			: array(
				'status' => 'failed',
				'reason' => 'sink restore returned 0',
			);
	}
}
