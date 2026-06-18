<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-redirect-chain-preview.php';

final readonly class Redirect_Audit {

	public function __construct(
		public int $total_rules,
		/** @var list<string> */
		public array $active_sources,
		public int $chain_count,
		public int $cycle_count,
		public int $dead_target_count,
		public int $apply_blocked_count,
		public int $conflict_count,
		/** @var list<string> */
		public array $warnings,
		/** @var list<Redirect_Chain_Preview> */
		public array $samples,
		/** @var list<array<string, mixed>> */
		public array $chains,
		public int $chains_more_count,
		/** @var list<array<string, mixed>> */
		public array $cycles,
		public int $cycles_more_count,
		/** @var list<array<string, mixed>> */
		public array $dead_targets,
		public int $dead_targets_more_count,
		/** @var list<array<string, mixed>> */
		public array $conflicts,
	) {}
}
