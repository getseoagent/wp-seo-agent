<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-redirect-sink.php';

final class AIOSEO_Sink implements Redirect_Sink {

	public function __construct( private readonly object $db ) {}

	public function plugin_source(): string {
		return 'aioseo';
	}

	public function update_target( int $raw_row_id, string $new_target_url ): bool {
		$table   = $this->db->prefix . 'aioseo_redirects';
		$updated = $this->db->update(
			$table,
			array( 'target_url' => $new_target_url ),
			array( 'id' => $raw_row_id )
		);
		return $updated !== false && (int) $updated > 0;
	}
}
