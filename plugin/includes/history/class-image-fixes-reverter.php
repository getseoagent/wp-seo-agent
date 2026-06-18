<?php
declare(strict_types=1);

namespace SeoAgent\History;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-history-reverter.php';

/**
 * Reverts content-plane image speed fixes (target_type=post_image): replaces
 * the stored after-fragment back with the before-fragment in post_content.
 * Idempotent: a fragment already reverted (or content edited since) yields
 * `failed` with an explicit reason, never a corrupting write.
 *
 * With duplicate IDENTICAL fragments, strpos-based revert restores the first
 * matching occurrence; identical fragments are interchangeable — accepted v1 behaviour.
 */
final class Image_Fixes_Reverter implements History_Reverter {

	/**
	 * @param \Closure(int): ?object $get_post
	 * @param \Closure(array): int   $update_post (array $args): int — post ID on success, 0 on failure
	 */
	public function __construct(
		private readonly \Closure $get_post,
		private readonly \Closure $update_post,
	) {}

	public function target_type(): string {
		return 'post_image';
	}

	/**
	 * @return array{status: 'rolled_back'|'failed', reason?: string, before_now?: mixed}
	 */
	public function revert( object $row ): array {
		$post_id = (int) ( $row->post_id ?? 0 );
		$before  = (string) ( $row->before_value ?? '' );
		$after   = (string) ( $row->after_value ?? '' );

		if ( 0 === $post_id || '' === $before || '' === $after ) {
			return array(
				'status' => 'failed',
				'reason' => 'incomplete history row',
			);
		}

		$post = ( $this->get_post )( $post_id );
		if ( null === $post ) {
			return array(
				'status' => 'failed',
				'reason' => 'post not found',
			);
		}

		$content = (string) $post->post_content;
		$pos     = strpos( $content, $after );
		if ( false === $pos ) {
			return array(
				'status' => 'failed',
				'reason' => 'fragment no longer present (content edited since apply)',
			);
		}

		$content = substr_replace( $content, $before, $pos, strlen( $after ) );
		$ok      = ( $this->update_post )(
			array(
				'ID'           => $post_id,
				'post_content' => $content,
			)
		);

		return 0 !== $ok
			? array(
				'status'     => 'rolled_back',
				'before_now' => null,
			)
			: array(
				'status' => 'failed',
				'reason' => 'wp_update_post failed',
			);
	}
}
