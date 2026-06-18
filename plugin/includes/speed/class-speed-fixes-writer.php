<?php
declare(strict_types=1);

namespace SeoAgent\Speed;

use SeoAgent\History_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Applies config-plane speed fixes by merging directives into the store and
 * recording one reversible history row per changed directive.
 *
 * Idempotent: a fix that does not change the stored state is returned in
 * `skipped` with reason `unchanged` and writes no history.
 */
final class Speed_Fixes_Writer {

	public function __construct( private Speed_Directive_Store $store ) {}

	/**
	 * @param array<int,array<string,mixed>> $fixes decoded SpeedFix objects (config-plane only)
	 * @return array{applied: array<int,array{scope:string,id:string,path:string,history_id:int}>, history_ids: int[], skipped: array<int,array{id:string,reason:string}>}
	 */
	public function apply( array $fixes, string $scope, int $user_id, string $job_id ): array {
		global $wpdb;
		$history = new History_Store( $wpdb );

		$applied     = array();
		$history_ids = array();
		$skipped     = array();

		foreach ( $fixes as $fix ) {
			$id   = (string) ( $fix['id'] ?? '' );
			$plan = self::plan_for( $id, $scope, $fix );
			if ( null === $plan ) {
				$skipped[] = array(
					'id'     => $id,
					'reason' => 'unsupported',
				);
				continue;
			}
			list( $path, $kind, $value ) = $plan;

			$before = $this->store->get( $path );

			if ( 'list' === $kind ) {
				if ( array() === $value ) {
					// Nothing valid to add (e.g. a fix with no usable origins/handles).
					$skipped[] = array(
						'id'     => $id,
						'reason' => 'empty',
					);
					continue;
				}
				$this->store->merge_list( $path, $value );
				$after = $this->store->get( $path );
			} else { // flag/scalar
				if ( $before === $value ) {
					$skipped[] = array(
						'id'     => $id,
						'reason' => 'unchanged',
					);
					continue;
				}
				$this->store->set( $path, $value );
				$after = $value;
			}

			// No-op detection (lists merge to the same effective state).
			if ( $after === $before ) {
				$skipped[] = array(
					'id'     => $id,
					'reason' => 'unchanged',
				);
				continue;
			}

			$hid           = $this->record( $history, $user_id, $job_id, $id, $path, $before, $after );
			$history_ids[] = $hid;
			$applied[]     = array(
				'scope'      => self::scope_of( $path ),
				'id'         => $id,
				'path'       => $path,
				'history_id' => $hid,
			);
		}

		return array(
			'applied'     => $applied,
			'history_ids' => $history_ids,
			'skipped'     => $skipped,
		);
	}

	/**
	 * Map a fix id to [path, kind('list'|'flag'), value].
	 *
	 * @param array<string,mixed> $fix
	 * @return array{0:string,1:string,2:mixed}|null
	 */
	private static function plan_for( string $id, string $scope, array $fix ): ?array {
		switch ( $id ) {
			case 'head_preload_lcp':
				$url = (string) ( $fix['lcp_url'] ?? '' );
				if ( '' === $url ) {
					return null;
				}
				$s = '' !== $scope ? $scope : 'global';
				return array(
					"{$s}/preload",
					'list',
					array(
						array(
							'url' => $url,
							'as'  => 'image',
						),
					),
				);
			case 'head_preconnect':
				return array( 'global/preconnect', 'list', self::strings( $fix['origins'] ?? array() ) );
			case 'head_dns_prefetch':
				return array( 'global/dns_prefetch', 'list', self::strings( $fix['origins'] ?? array() ) );
			case 'script_defer':
				return array( 'global/script_defer', 'list', self::strings( $fix['handles'] ?? array() ) );
			case 'script_dequeue':
				return array( 'global/script_dequeue', 'list', self::strings( $fix['handles'] ?? array() ) );
			case 'flag_disable_emoji':
				return array( 'global/flags/disable_emoji', 'flag', true );
			case 'flag_disable_dashicons_frontend':
				return array( 'global/flags/disable_dashicons_frontend', 'flag', true );
			case 'flag_disable_jquery_migrate':
				return array( 'global/flags/disable_jquery_migrate', 'flag', true );
			default:
				return null;
		}
	}

	/**
	 * @param mixed $v
	 * @return string[]
	 */
	private static function strings( $v ): array {
		return is_array( $v )
			? array_values(
				array_filter(
					array_map( 'strval', $v ),
					static fn( $s ) => '' !== $s
				)
			)
			: array();
	}

	private static function scope_of( string $path ): string {
		$parts = explode( '/', $path );
		return $parts[0] ?? 'global';
	}

	/**
	 * Record one history row for a changed directive.
	 *
	 * @param mixed $before
	 * @param mixed $after
	 */
	private function record( History_Store $history, int $user_id, string $job_id, string $id, string $path, $before, $after ): int {
		global $wpdb;
		$history->insert(
			array(
				'post_id'      => 0, // site-level directive; not tied to a post (matches redirect/menu appliers).
				'target_type'  => 'speed_directive',
				'target_key'   => $path,
				'job_id'       => $job_id,
				'field'        => 'speed:' . $id,
				'before_value' => null === $before ? null : (string) wp_json_encode( $before ),
				'after_value'  => (string) wp_json_encode( $after ),
				'status'       => 'applied',
				'reason'       => null,
				'user_id'      => $user_id,
			)
		);
		return (int) $wpdb->insert_id;
	}
}
