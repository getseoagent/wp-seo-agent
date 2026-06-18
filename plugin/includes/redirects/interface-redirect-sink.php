<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes a new target URL to a single rule in its plugin-owned table.
 *
 * One concrete implementation per plugin source (Redirection, RankMath,
 * AIOSEO). .htaccess has no sink — Redirect_Sink_Factory::for('htaccess')
 * returns null and the applier short-circuits with apply_blocked_htaccess.
 */
interface Redirect_Sink {

	/** The plugin_source this sink writes to (e.g. 'redirection', 'rankmath', 'aioseo'). */
	public function plugin_source(): string;

	/**
	 * Update a rule's target_url. Returns true on successful UPDATE, false on
	 * failure (row not found, $wpdb error, etc.). Does NOT throw — callers
	 * inspect the boolean and route to the failed[] outcome.
	 */
	public function update_target( int $raw_row_id, string $new_target_url ): bool;
}
