<?php
declare(strict_types=1);

namespace SeoAgent\Speed;

use SeoAgent\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Read/write the seoagent_head_directives option by dotted/slashed path.
 *
 * Lists (preload/preconnect/dns_prefetch/script_defer/script_dequeue) are arrays;
 * flags are booleans. The whole option is stored as a JSON string.
 */
final class Speed_Directive_Store {

	/** @return array<string,mixed> */
	private function read(): array {
		$raw  = get_option( Options::HEAD_DIRECTIVES, '' );
		$data = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : array();
		return is_array( $data ) ? $data : array();
	}

	/** @param array<string,mixed> $data */
	private function write( array $data ): void {
		if ( array() === $data ) {
			delete_option( Options::HEAD_DIRECTIVES );
			return;
		}
		$json = wp_json_encode( $data );
		if ( false !== $json ) {
			update_option( Options::HEAD_DIRECTIVES, $json );
		}
	}

	/** @return string[] */
	private function segments( string $path ): array {
		return array_values(
			array_filter(
				explode( '/', $path ),
				static fn( $s ) => '' !== $s
			)
		);
	}

	/**
	 * Read the value at a path, or null if absent.
	 *
	 * @return mixed
	 */
	public function get( string $path ) {
		$node = $this->read();
		foreach ( $this->segments( $path ) as $seg ) {
			if ( ! is_array( $node ) || ! array_key_exists( $seg, $node ) ) {
				return null;
			}
			$node = $node[ $seg ];
		}
		return $node;
	}

	/**
	 * The whole option tree (for the emitter).
	 *
	 * @return array<string,mixed>
	 */
	public function all(): array {
		return $this->read();
	}

	/**
	 * Set a scalar/bool at a path. Returns the previous value (null if absent).
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public function set( string $path, $value ) {
		$before = $this->get( $path );
		$data   = $this->read();
		$this->assign( $data, $this->segments( $path ), $value );
		$this->write( $data );
		return $before;
	}

	/**
	 * Append items to the list at a path (deduped, order-preserving).
	 * Returns the previous list (null if absent).
	 *
	 * @param array<int,mixed> $items
	 * @return array<int,mixed>|null
	 */
	public function merge_list( string $path, array $items ): ?array {
		$before  = $this->get( $path );
		$current = is_array( $before ) ? $before : array();
		$merged  = $current;
		foreach ( $items as $item ) {
			if ( ! in_array( $item, $merged, true ) ) {
				$merged[] = $item;
			}
		}
		$data = $this->read();
		$this->assign( $data, $this->segments( $path ), array_values( $merged ) );
		$this->write( $data );
		return is_array( $before ) ? $before : null;
	}

	/**
	 * Restore a path to a prior value; null/empty removes the key. Prunes empty parents.
	 *
	 * @param mixed $value
	 */
	public function restore( string $path, $value ): void {
		$data = $this->read();
		if ( null === $value || array() === $value ) {
			$this->unassign( $data, $this->segments( $path ) );
		} else {
			$this->assign( $data, $this->segments( $path ), $value );
		}
		$this->write( $data );
	}

	/**
	 * @param array<string,mixed> $node
	 * @param string[]            $segs
	 * @param mixed               $value
	 */
	private function assign( array &$node, array $segs, $value ): void {
		$key = array_shift( $segs );
		if ( null === $key ) {
			return;
		}
		if ( array() === $segs ) {
			$node[ $key ] = $value;
			return;
		}
		if ( ! isset( $node[ $key ] ) || ! is_array( $node[ $key ] ) ) {
			$node[ $key ] = array();
		}
		$this->assign( $node[ $key ], $segs, $value );
	}

	/**
	 * @param array<string,mixed> $node
	 * @param string[]            $segs
	 */
	private function unassign( array &$node, array $segs ): void {
		$key = array_shift( $segs );
		if ( null === $key || ! array_key_exists( $key, $node ) ) {
			return;
		}
		if ( array() === $segs ) {
			unset( $node[ $key ] );
			return;
		}
		if ( is_array( $node[ $key ] ) ) {
			$this->unassign( $node[ $key ], $segs );
			if ( array() === $node[ $key ] ) {
				unset( $node[ $key ] );
			}
		}
	}
}
