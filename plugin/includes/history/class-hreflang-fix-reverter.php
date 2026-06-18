<?php
declare(strict_types=1);

namespace SeoAgent\History;

use SeoAgent\Hreflang\Hreflang_Fix_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reverts a hreflang_fix row by removing the added link from Hreflang_Fix_Store (reads after_value). */
final class Hreflang_Fix_Reverter implements History_Reverter {

	public function target_type(): string {
		return 'hreflang_fix';
	}

	public function revert( object $row ): array {
		$post_id = (int) ( $row->post_id ?? 0 );
		$after   = json_decode( (string) ( $row->after_value ?? '' ), true );
		if ( $post_id <= 0 || ! is_array( $after ) || ! isset( $after['hreflang'], $after['href'] ) ) {
			return array(
				'status' => 'skipped',
				'reason' => 'missing link data',
			);
		}
		try {
			$store      = new Hreflang_Fix_Store();
			$before_now = $store->get( $post_id );
			$store->remove( $post_id, (string) $after['hreflang'], (string) $after['href'] );
			return array(
				'status'     => 'rolled_back',
				'before_now' => (string) wp_json_encode( $before_now ),
			);
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}
	}
}
