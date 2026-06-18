<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-redirect-sink.php';
require_once __DIR__ . '/class-redirection-sink.php';
require_once __DIR__ . '/class-rank-math-sink.php';
require_once __DIR__ . '/class-aioseo-sink.php';

final class Redirect_Sink_Factory {

	public function __construct( private readonly object $db ) {}

	public function for( string $plugin_source ): ?Redirect_Sink {
		return match ( $plugin_source ) {
			'redirection' => new Redirection_Sink( $this->db ),
			'rankmath'    => new Rank_Math_Sink( $this->db ),
			'aioseo'      => new AIOSEO_Sink( $this->db ),
			default       => null,
		};
	}
}
