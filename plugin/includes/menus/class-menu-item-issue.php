<?php
declare(strict_types=1);

namespace SeoAgent\Menus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable per-menu-item finding from Menu_Auditor.
 *
 * One issue per item, one item per issue. The classification matrix is
 * documented at the plan level (Issue classification table) — this DTO is
 * a flat value object with no logic.
 */
final readonly class Menu_Item_Issue {

	/**
	 * @param string $issue_type       One of 'orphan_post', 'orphan_term', 'chain_url', 'broken_url', 'duplicate'.
	 * @param string $item_type        WP nav-menu item type: 'post_type', 'taxonomy', 'custom', 'post_type_archive'.
	 * @param string $suggested_action One of 'repoint', 'remove', 'manual'.
	 */
	public function __construct(
		public int $menu_item_id,
		public int $menu_id,
		public string $menu_name,
		public string $issue_type,
		public string $item_type,
		public int $object_id,
		public string $current_url,
		public string $current_label,
		public string $suggested_action,
		public ?string $suggested_url,
		public string $reason,
		public ?int $status_code,
	) {}
}
