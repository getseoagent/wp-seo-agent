<?php
declare(strict_types=1);

namespace SeoAgent\History;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-history-reverter.php';

final class History_Reverter_Registry {

	/** @var array<string, History_Reverter> */
	private array $reverters = array();

	public function register( History_Reverter $reverter ): void {
		$this->reverters[ $reverter->target_type() ] = $reverter;
	}

	public function for( string $target_type ): ?History_Reverter {
		return $this->reverters[ $target_type ] ?? null;
	}
}
