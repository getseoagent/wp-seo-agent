<?php
declare(strict_types=1);

namespace SeoAgent\Menus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-menu-item-issue.php';
require_once __DIR__ . '/class-menu-audit.php';
require_once __DIR__ . '/../redirects/class-redirect-graph.php';
require_once __DIR__ . '/../class-url-status-checker.php';

/**
 * Walks every WordPress nav menu and classifies each item into one of:
 *   orphan_post | orphan_term | chain_url | broken_url | duplicate
 *
 * Precedence (when multiple triggers apply): chain_url > orphan_* > broken_url > duplicate.
 *
 * All WordPress global functions are reached through closures so the auditor
 * stays unit-testable without `WP_Mock` or runtime-bootstrap. Production wires
 * via `wire_with_wordpress()`.
 */
final class Menu_Auditor {

	private const ISSUES_CAP    = 200;
	private const SAMPLE_TARGET = 5;

	/**
	 * @param \Closure $get_menus      function(): list<object{term_id:int,name:string}>
	 * @param \Closure $get_items      function(int $menu_id): list<object>  — nav_menu_item posts
	 * @param \Closure $get_post       function(int $id): ?object  — returns the WP_Post-shape or null
	 * @param \Closure $get_term       function(int $id, string $taxonomy): ?object
	 * @param \Closure $get_post_types function(): list<string>  — currently-registered post type slugs
	 * @param \Closure $graph_builder  function(): Redirect_Graph
	 */
	public function __construct(
		private readonly \Closure $get_menus,
		private readonly \Closure $get_items,
		private readonly \Closure $get_post,
		private readonly \Closure $get_term,
		private readonly \Closure $get_post_types,
		private readonly \Closure $graph_builder,
		private readonly \SeoAgent\URL_Status_Checker $status_checker
	) {}

	public static function wire_with_wordpress(
		\SeoAgent\URL_Status_Checker $checker,
		\SeoAgent\Redirects\Redirect_Graph_Builder $builder
	): self {
		return new self(
			get_menus:      static fn (): array => function_exists( 'wp_get_nav_menus' ) ? (array) wp_get_nav_menus() : array(),
			get_items:      static fn ( int $menu_id ): array => function_exists( 'wp_get_nav_menu_items' )
				? ( wp_get_nav_menu_items( $menu_id ) ?: array() )
				: array(),
			get_post:       static fn ( int $id ): ?object => function_exists( 'get_post' ) ? ( get_post( $id ) ?: null ) : null,
			get_term:       static function ( int $id, string $taxonomy ): ?object {
				if ( ! function_exists( 'get_term' ) ) {
					return null;
				}
				$term = get_term( $id, $taxonomy );
				if ( $term === null || ( function_exists( 'is_wp_error' ) && is_wp_error( $term ) ) ) {
					return null;
				}
				return $term;
			},
			get_post_types: static fn (): array => function_exists( 'get_post_types' )
				? array_values( (array) get_post_types( array(), 'names' ) )
				: array(),
			graph_builder:  static fn (): \SeoAgent\Redirects\Redirect_Graph => $builder->build(),
			status_checker: $checker,
		);
	}

	public function run(): Menu_Audit {
		$menus = ( $this->get_menus )();
		if ( $menus === array() ) {
			return new Menu_Audit(
				total_menus:       0,
				total_items:       0,
				orphan_post_count: 0,
				orphan_term_count: 0,
				chain_url_count:   0,
				broken_url_count:  0,
				duplicate_count:   0,
				warnings:          array(),
				samples:           array(),
				issues:            array(),
				issues_more_count: 0,
			);
		}

		$graph            = ( $this->graph_builder )();
		$collapse         = $graph->collapse();
		$registered_types = array_flip( ( $this->get_post_types )() );
		$issues           = array();
		$total_items      = 0;

		foreach ( $menus as $menu ) {
			$menu_id      = (int) ( $menu->term_id ?? 0 );
			$menu_name    = (string) ( $menu->name ?? '' );
			$items        = ( $this->get_items )( $menu_id );
			$total_items += count( $items );

			$url_counts = array();
			foreach ( $items as $it ) {
				$url = $this->canonical( (string) ( $it->url ?? '' ) );
				if ( $url === '' ) {
					continue;
				}
				$url_counts[ $url ] = ( $url_counts[ $url ] ?? 0 ) + 1;
			}

			$seen_dup = array();
			foreach ( $items as $item ) {
				$issue = $this->classify_item( $item, $menu_id, $menu_name, $collapse, $registered_types, $url_counts, $seen_dup );
				if ( $issue !== null ) {
					$issues[] = $issue;
				}
			}
		}

		return $this->assemble( count( $menus ), $total_items, $issues );
	}

	/**
	 * @param array<string, string> $collapse         chain_head => terminal
	 * @param array<string, int>    $registered_types
	 * @param array<string, int>    $url_counts
	 * @param array<string, bool>   $seen_dup         in/out — tracks first-occurrence per url
	 */
	private function classify_item(
		object $item,
		int $menu_id,
		string $menu_name,
		array $collapse,
		array $registered_types,
		array $url_counts,
		array &$seen_dup
	): ?Menu_Item_Issue {
		$type   = (string) ( $item->type ?? '' );
		$url    = (string) ( $item->url ?? '' );
		$obj_id = (int) ( $item->object_id ?? 0 );
		$title  = (string) ( $item->title ?? '' );
		$id     = (int) ( $item->ID ?? 0 );
		$canon  = $this->canonical( $url );

		// 1. chain_url — highest precedence.
		if ( $type === 'custom' && $canon !== '' && isset( $collapse[ $canon ] ) ) {
			return new Menu_Item_Issue(
				menu_item_id:     $id,
				menu_id:          $menu_id,
				menu_name:        $menu_name,
				issue_type:       'chain_url',
				item_type:        $type,
				object_id:        $obj_id,
				current_url:      $url,
				current_label:    $title,
				suggested_action: 'repoint',
				suggested_url:    $collapse[ $canon ],
				reason:           'redirect chain head — terminal known',
				status_code:      301,
			);
		}

		// 2. orphan_post (post_type) / orphan_post (post_type_archive) / orphan_term (taxonomy).
		if ( $type === 'post_type' || $type === 'post_type_archive' ) {
			$object_slug = (string) ( $item->object ?? '' );
			if ( $type === 'post_type_archive' && $object_slug !== '' && ! isset( $registered_types[ $object_slug ] ) ) {
				return new Menu_Item_Issue(
					menu_item_id:     $id,
					menu_id:          $menu_id,
					menu_name:        $menu_name,
					issue_type:       'orphan_post',
					item_type:        $type,
					object_id:        $obj_id,
					current_url:      $url,
					current_label:    $title,
					suggested_action: 'remove',
					suggested_url:    null,
					reason:           "post_type '{$object_slug}' no longer registered",
					status_code:      null,
				);
			}
			if ( $type === 'post_type' ) {
				$post   = ( $this->get_post )( $obj_id );
				$status = $post === null ? null : (string) ( $post->post_status ?? '' );
				if ( $post === null || in_array( $status, array( 'trash', 'draft', 'auto-draft', 'private' ), true ) ) {
					return new Menu_Item_Issue(
						menu_item_id:     $id,
						menu_id:          $menu_id,
						menu_name:        $menu_name,
						issue_type:       'orphan_post',
						item_type:        $type,
						object_id:        $obj_id,
						current_url:      $url,
						current_label:    $title,
						suggested_action: 'remove',
						suggested_url:    null,
						reason:           $post === null ? "post {$obj_id} missing" : "post {$obj_id} {$status}",
						status_code:      null,
					);
				}
			}
		}

		if ( $type === 'taxonomy' ) {
			$taxonomy = (string) ( $item->taxonomy ?? ( $item->object ?? '' ) );
			$term     = ( $this->get_term )( $obj_id, $taxonomy );
			if ( $term === null ) {
				return new Menu_Item_Issue(
					menu_item_id:     $id,
					menu_id:          $menu_id,
					menu_name:        $menu_name,
					issue_type:       'orphan_term',
					item_type:        $type,
					object_id:        $obj_id,
					current_url:      $url,
					current_label:    $title,
					suggested_action: 'remove',
					suggested_url:    null,
					reason:           "term {$obj_id} ({$taxonomy}) missing",
					status_code:      null,
				);
			}
		}

		// 3. broken_url — only for custom items, and only if not already a chain head.
		if ( $type === 'custom' && $canon !== '' ) {
			$status = $this->status_checker->check_single( $canon );
			$code   = $status->http_code;
			if ( $code !== null && ! ( $code >= 200 && $code < 400 ) ) {
				return new Menu_Item_Issue(
					menu_item_id:     $id,
					menu_id:          $menu_id,
					menu_name:        $menu_name,
					issue_type:       'broken_url',
					item_type:        $type,
					object_id:        $obj_id,
					current_url:      $url,
					current_label:    $title,
					suggested_action: 'manual',
					suggested_url:    null,
					reason:           "url returned {$code}",
					status_code:      $code,
				);
			}
		}

		// 4. duplicate — flag-only, mark all-but-first.
		if ( $canon !== '' && ( $url_counts[ $canon ] ?? 0 ) > 1 ) {
			if ( ! isset( $seen_dup[ $canon ] ) ) {
				$seen_dup[ $canon ] = true; // Canonical (first occurrence) — no issue.
				return null;
			}
			return new Menu_Item_Issue(
				menu_item_id:     $id,
				menu_id:          $menu_id,
				menu_name:        $menu_name,
				issue_type:       'duplicate',
				item_type:        $type,
				object_id:        $obj_id,
				current_url:      $url,
				current_label:    $title,
				suggested_action: 'manual',
				suggested_url:    null,
				reason:           'duplicate URL within menu',
				status_code:      null,
			);
		}

		return null;
	}

	/**
	 * Mirrors `Redirect_Rule::normalize_url()` so menu URLs and chain heads
	 * compare equal. Scheme + host are lowercased, trailing slashes on
	 * non-root paths are stripped.
	 *
	 * Returns the URL unchanged for path-only forms (no scheme/host) —
	 * WordPress nav-menu items always store absolute URLs in practice.
	 */
	private function canonical( string $url ): string {
		if ( $url === '' ) {
			return '';
		}
		// Returns the URL unchanged for path-only forms (no scheme/host) —
		// WordPress nav-menu items always store absolute URLs in practice.
		return \SeoAgent\Redirects\Redirect_Rule::normalize_url( $url );
	}

	/**
	 * @param list<Menu_Item_Issue> $issues
	 */
	private function assemble( int $menu_count, int $total_items, array $issues ): Menu_Audit {
		$counts = array(
			'orphan_post' => 0,
			'orphan_term' => 0,
			'chain_url'   => 0,
			'broken_url'  => 0,
			'duplicate'   => 0,
		);
		foreach ( $issues as $i ) {
			if ( isset( $counts[ $i->issue_type ] ) ) {
				++$counts[ $i->issue_type ];
			}
		}

		$samples        = $this->pick_samples( $issues );
		$issues_compact = array();
		foreach ( $issues as $i ) {
			$issues_compact[] = array(
				'menu_item_id'     => $i->menu_item_id,
				'menu_id'          => $i->menu_id,
				'menu_name'        => $i->menu_name,
				'issue_type'       => $i->issue_type,
				'item_type'        => $i->item_type,
				'current_url'      => $i->current_url,
				'current_label'    => $i->current_label,
				'suggested_action' => $i->suggested_action,
				'suggested_url'    => $i->suggested_url,
				'reason'           => $i->reason,
				'status_code'      => $i->status_code,
			);
		}
		$more           = max( 0, count( $issues_compact ) - self::ISSUES_CAP );
		$issues_compact = array_slice( $issues_compact, 0, self::ISSUES_CAP );

		return new Menu_Audit(
			total_menus:       $menu_count,
			total_items:       $total_items,
			orphan_post_count: $counts['orphan_post'],
			orphan_term_count: $counts['orphan_term'],
			chain_url_count:   $counts['chain_url'],
			broken_url_count:  $counts['broken_url'],
			duplicate_count:   $counts['duplicate'],
			warnings:          array(),
			samples:           $samples,
			issues:            $issues_compact,
			issues_more_count: $more,
		);
	}

	/**
	 * Deterministic sample-of-5: first one of each issue_type in this order
	 * (chain_url, orphan_post, broken_url, duplicate, orphan_term), then
	 * fill remaining slots with the next un-picked items in deterministic
	 * order (sorted by menu_id ASC, menu_item_id ASC).
	 *
	 * @param list<Menu_Item_Issue> $issues
	 * @return list<Menu_Item_Issue>
	 */
	private function pick_samples( array $issues ): array {
		if ( $issues === array() ) {
			return array();
		}

		$sorted = $issues;
		usort(
			$sorted,
			static function ( Menu_Item_Issue $a, Menu_Item_Issue $b ): int {
				if ( $a->menu_id !== $b->menu_id ) {
					return $a->menu_id <=> $b->menu_id;
				}
				return $a->menu_item_id <=> $b->menu_item_id;
			}
		);

		$picked     = array();
		$picked_ids = array();
		$preference = array( 'chain_url', 'orphan_post', 'broken_url', 'duplicate', 'orphan_term' );

		foreach ( $preference as $type ) {
			if ( count( $picked ) >= self::SAMPLE_TARGET ) {
				break;
			}
			foreach ( $sorted as $i ) {
				if ( $i->issue_type === $type && ! isset( $picked_ids[ $i->menu_item_id ] ) ) {
					$picked[]                       = $i;
					$picked_ids[ $i->menu_item_id ] = true;
					break;
				}
			}
		}

		// Fill remaining slots.
		foreach ( $sorted as $i ) {
			if ( count( $picked ) >= self::SAMPLE_TARGET ) {
				break;
			}
			if ( ! isset( $picked_ids[ $i->menu_item_id ] ) ) {
				$picked[]                       = $i;
				$picked_ids[ $i->menu_item_id ] = true;
			}
		}

		return array_slice( $picked, 0, self::SAMPLE_TARGET );
	}
}
