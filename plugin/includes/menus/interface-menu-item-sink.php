<?php
declare(strict_types=1);

namespace SeoAgent\Menus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstracts the three WordPress-side mutations Menu_Repair_Applier and
 * Menu_Repair_Reverter need:
 *   update_url() repoints a custom-URL item
 *   remove()     deletes a nav-menu-item post (force=true)
 *   restore()    re-inserts a previously-removed item, returns new item_id
 *
 * Tests pass closures via the production class's ctor; production wiring
 * passes through to wp_update_nav_menu_item / wp_delete_post.
 */
interface Menu_Item_Sink {

	public function update_url( int $menu_item_id, string $new_url ): bool;

	public function remove( int $menu_item_id ): bool;

	/**
	 * @param array<string, mixed> $payload Same shape as wp_update_nav_menu_item()'s $menu_item_data.
	 * @return int  New menu_item_id (0 on failure).
	 */
	public function restore( int $menu_id, array $payload ): int;
}
