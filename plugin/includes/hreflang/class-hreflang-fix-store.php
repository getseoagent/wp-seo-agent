<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

use SeoAgent\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Per-post store of hreflang links we add via wp_head. Option is JSON keyed by post_id. */
final class Hreflang_Fix_Store {

	/** @return array<string,mixed> */
	private function read(): array {
		$raw  = get_option( Options::HREFLANG_FIXES, '' );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
		return is_array( $data ) ? $data : array();
	}

	/** @param array<string,mixed> $data */
	private function write( array $data ): void {
		if ( array() === $data ) {
			delete_option( Options::HREFLANG_FIXES );
			return;
		}
		$json = wp_json_encode( $data );
		if ( false !== $json ) {
			update_option( Options::HREFLANG_FIXES, $json );
		}
	}

	/** @return array<int,array{hreflang:string,href:string}> */
	public function get( int $post_id ): array {
		$data = $this->read();
		$list = $data[ (string) $post_id ] ?? array();
		return is_array( $list ) ? array_values( $list ) : array();
	}

	/** Add a link; returns true if newly added, false if it was already present. */
	public function add( int $post_id, string $hreflang, string $href ): bool {
		$data = $this->read();
		$key  = (string) $post_id;
		$list = isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();
		foreach ( $list as $link ) {
			if ( ( $link['hreflang'] ?? null ) === $hreflang && ( $link['href'] ?? null ) === $href ) {
				return false;
			}
		}
		$list[]       = array(
			'hreflang' => $hreflang,
			'href'     => $href,
		);
		$data[ $key ] = array_values( $list );
		$this->write( $data );
		return true;
	}

	public function remove( int $post_id, string $hreflang, string $href ): void {
		$data = $this->read();
		$key  = (string) $post_id;
		if ( ! isset( $data[ $key ] ) || ! is_array( $data[ $key ] ) ) {
			return;
		}
		$data[ $key ] = array_values(
			array_filter(
				$data[ $key ],
				static fn ( $link ) => ! ( ( $link['hreflang'] ?? null ) === $hreflang && ( $link['href'] ?? null ) === $href )
			)
		);
		if ( array() === $data[ $key ] ) {
			unset( $data[ $key ] );
		}
		$this->write( $data );
	}
}
