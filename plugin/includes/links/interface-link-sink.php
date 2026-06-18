<?php
declare(strict_types=1);

namespace SeoAgent\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Symmetric to SeoAgent\Redirects\Redirect_Sink. Block 6 ships a single
 * concrete (Post_Content_Sink writing to wp_posts), but the interface keeps
 * the door open for future widget-text / footer-text writers without
 * refactoring Link_Repair_Applier.
 */
interface Link_Sink {

	/**
	 * Replace every occurrence of $original_url inside the link target of
	 * $target_id with $new_url. MUST be idempotent: calling twice with the
	 * same arguments is safe — the second call simply finds zero matches and
	 * returns false.
	 *
	 * @param int    $target_id    Post ID for Post_Content_Sink; opaque ID for future sinks.
	 * @param string $original_url URL to replace (exact match within href attribute).
	 * @param string $new_url      Replacement URL (caller is responsible for trust; sink escapes via esc_url()).
	 * @return bool true iff the underlying write succeeded AND at least one occurrence was replaced.
	 *              Returns false when the storage write fails OR when $original_url is absent
	 *              from the target (idempotent no-op). Never throws — callers inspect the bool.
	 */
	public function replace_link( int $target_id, string $original_url, string $new_url ): bool;

	/**
	 * True iff $target_id currently contains a link whose href canonicalises to
	 * $original_url. Used by Link_Repair_Applier to distinguish "link gone"
	 * (skipped) from "write failed" (failed) without a raw substring check.
	 *
	 * MUST use the same canonicalisation as replace_link so the two agree.
	 *
	 * @param int    $target_id    Post ID for Post_Content_Sink; opaque ID for future sinks.
	 * @param string $original_url canonical URL to look for.
	 * @return bool true iff some link in the target canonicalises to $original_url.
	 */
	public function contains_link( int $target_id, string $original_url ): bool;
}
