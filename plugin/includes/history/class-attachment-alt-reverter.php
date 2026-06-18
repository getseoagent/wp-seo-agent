<?php
declare(strict_types=1);

namespace SeoAgent\History;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-history-reverter.php';

/**
 * Reverts attachment alt-text history rows by restoring the captured
 * `before_value` to the canonical `_wp_attachment_image_alt` meta. When the
 * pre-write alt was empty, the meta is deleted so the attachment returns to its
 * original "no alt" state.
 */
final class Attachment_Alt_Reverter implements History_Reverter {

	private const ALT_META = '_wp_attachment_image_alt';

	public function target_type(): string {
		return 'attachment_alt';
	}

	public function revert( object $row ): array {
		$id = (int) ( $row->target_key ?? 0 );
		if ( $id <= 0 ) {
			return array(
				'status' => 'skipped',
				'reason' => 'missing attachment id',
			);
		}
		$before = (string) ( $row->before_value ?? '' );
		try {
			$now = (string) get_post_meta( $id, self::ALT_META, true );
			if ( $before === '' ) {
				delete_post_meta( $id, self::ALT_META );
			} else {
				update_post_meta( $id, self::ALT_META, $before );
			}
			return array(
				'status'     => 'rolled_back',
				'before_now' => $now,
			);
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}
	}
}
