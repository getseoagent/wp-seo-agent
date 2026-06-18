<?php
declare(strict_types=1);

namespace SeoAgent\Menus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-menu-item-sink.php';

final class Nav_Menu_Item_Sink implements Menu_Item_Sink {

	/**
	 * @param \Closure $update_nav_menu_item function(int $menu_id, int $item_id, array $data, array $args = []): int
	 * @param \Closure $delete_post          function(int $id, bool $force): bool
	 * @param \Closure $get_nav_item         function(int $id): ?object  — used to look up menu_item_parent on repoint
	 * @param \Closure $menu_id_for_item     function(int $id): int     — wp_get_post_terms('nav_menu')[0]->term_id
	 */
	public function __construct(
		private readonly \Closure $update_nav_menu_item,
		private readonly \Closure $delete_post,
		private readonly \Closure $get_nav_item,
		private readonly \Closure $menu_id_for_item,
	) {}

	public static function wire_with_wordpress(): self {
		return new self(
			update_nav_menu_item: static function ( int $menu_id, int $item_id, array $data, array $args = array() ): int {
				if ( ! function_exists( 'wp_update_nav_menu_item' ) ) {
					return 0;
				}
				$result = wp_update_nav_menu_item( $menu_id, $item_id, $data, $args );
				return is_int( $result ) ? $result : 0;
			},
			delete_post: static function ( int $id, bool $force ): bool {
				if ( ! function_exists( 'wp_delete_post' ) ) {
					return false;
				}
				$result = wp_delete_post( $id, $force );
				return $result !== false && $result !== null;
			},
			get_nav_item: static function ( int $id ): ?object {
				if ( ! function_exists( 'get_post' ) ) {
					return null;
				}
				$post = get_post( $id );
				return $post ?: null;
			},
			menu_id_for_item: static function ( int $id ): int {
				if ( ! function_exists( 'wp_get_post_terms' ) ) {
					return 0;
				}
				$terms = wp_get_post_terms( $id, 'nav_menu' );
				if ( ! is_array( $terms ) || $terms === array() ) {
					return 0;
				}
				return (int) ( $terms[0]->term_id ?? 0 );
			},
		);
	}

	public function update_url( int $menu_item_id, string $new_url ): bool {
		$menu_id = ( $this->menu_id_for_item )( $menu_item_id );
		$item    = ( $this->get_nav_item )( $menu_item_id );
		$parent  = $item === null ? 0 : (int) ( $item->menu_item_parent ?? 0 );

		$payload = array(
			'menu-item-url'       => $new_url,
			'menu-item-type'      => 'custom',
			'menu-item-parent-id' => $parent,
			'menu-item-status'    => 'publish',
		);

		$result = ( $this->update_nav_menu_item )( $menu_id, $menu_item_id, $payload );
		return is_int( $result ) && $result > 0;
	}

	public function remove( int $menu_item_id ): bool {
		return (bool) ( $this->delete_post )( $menu_item_id, true );
	}

	public function restore( int $menu_id, array $payload ): int {
		$result = ( $this->update_nav_menu_item )( $menu_id, 0, $payload );
		return is_int( $result ) ? $result : 0;
	}
}
