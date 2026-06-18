<?php
declare(strict_types=1);

namespace SeoAgent\Menus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-menu-item-issue.php';

/**
 * Immutable audit-result DTO returned by Menu_Auditor::run().
 *
 * Counts are over all detected issues. `samples` holds at most 5
 * deterministically-picked Menu_Item_Issue objects for the chat-side
 * preview. `issues` holds the compact (non-DTO) representation for the
 * full list view, capped at ISSUES_CAP; `issues_more_count` records the
 * overflow.
 */
final readonly class Menu_Audit {

	/**
	 * @param list<string>              $warnings
	 * @param list<Menu_Item_Issue>     $samples
	 * @param list<array<string, mixed>> $issues
	 */
	public function __construct(
		public int $total_menus,
		public int $total_items,
		public int $orphan_post_count,
		public int $orphan_term_count,
		public int $chain_url_count,
		public int $broken_url_count,
		public int $duplicate_count,
		public array $warnings,
		public array $samples,
		public array $issues,
		public int $issues_more_count,
	) {}
}
