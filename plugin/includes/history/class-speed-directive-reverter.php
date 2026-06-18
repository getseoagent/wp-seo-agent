<?php
declare(strict_types=1);

namespace SeoAgent\History;

use SeoAgent\Speed\Speed_Directive_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Speed_Directive_Reverter implements History_Reverter {

	public function target_type(): string {
		return 'speed_directive';
	}

	public function revert( object $row ): array {
		$path = (string) ( $row->target_key ?? '' );
		if ( $path === '' ) {
			return array(
				'status' => 'skipped',
				'reason' => 'missing path',
			);
		}
		$store      = new Speed_Directive_Store();
		$now        = $store->get( $path );
		$raw_before = $row->before_value ?? null;
		$before     = ( $raw_before === null || $raw_before === '' ) ? null : json_decode( (string) $raw_before, true );
		try {
			$store->restore( $path, $before );
			return array(
				'status'     => 'rolled_back',
				'before_now' => $now === null ? null : (string) wp_json_encode( $now ),
			);
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}
	}
}
