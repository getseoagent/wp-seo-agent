<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Emits stored per-post hreflang links on the front end. Read-only; empty store emits nothing. */
final class Hreflang_Directives {

	public function __construct( private Hreflang_Fix_Store $store ) {}

	public static function register( ?Hreflang_Fix_Store $store = null ): void {
		$self = new self( $store ?? new Hreflang_Fix_Store() );
		add_action( 'wp_head', array( $self, 'emit_head' ), 1 );
	}

	public function emit_head(): void {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = (int) get_the_ID();
		if ( $post_id <= 0 ) {
			return;
		}
		foreach ( $this->store->get( $post_id ) as $link ) {
			$hreflang = (string) ( $link['hreflang'] ?? '' );
			$href     = (string) ( $link['href'] ?? '' );
			if ( $hreflang === '' || $href === '' ) {
				continue;
			}
			echo '<link rel="alternate" hreflang="' . esc_attr( $hreflang ) . '" href="' . esc_url( $href ) . '">' . "\n";
		}
	}
}
