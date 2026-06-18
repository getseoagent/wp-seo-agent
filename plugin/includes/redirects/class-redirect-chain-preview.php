<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final readonly class Redirect_Chain_Preview {

	public function __construct(
		public string $chain_head,
		/** @var list<string> */
		public array $hops,
		public string $terminal,
		public int $terminal_status,
		public string $head_plugin_source,
		public int $head_raw_row_id,
		public string $head_source_url,
		public string $head_target_url_before,
		public int $head_status_code,
		public string $after_target,
		public bool $apply_blocked,
	) {}
}
