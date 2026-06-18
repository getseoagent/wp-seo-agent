<?php
declare(strict_types=1);

namespace SeoAgent\Menus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-menu-item-sink.php';

/**
 * Sole writer for menu repairs. Accepts a list of {menu_item_id, action,
 * new_url?} actions and re-walks the live menu state at apply time to verify
 * each request still matches an outstanding issue — protecting against stale
 * audit results.
 *
 * Each row resolves to exactly one of six outcomes:
 *   applied   — sink succeeded; history row written
 *   skipped   — no_longer_an_issue | item_gone
 *   failed    — invalid_action | missing_new_url | sink_returned_false | exception
 *
 * MAX_ITEMS_PER_APPLY caps batches at 200 (lower than Redirect's 500 because
 * nav-menu writes invalidate object cache on every page render).
 *
 * History rows carry target_type='menu' and field='menu:item:repoint' or
 * 'menu:item:remove' so Menu_Repair_Reverter can replay them.
 */
final class Menu_Repair_Applier {

	public const MAX_ITEMS_PER_APPLY = 200;

	private const FIELD_REPOINT = 'menu:item:repoint';
	private const FIELD_REMOVE  = 'menu:item:remove';

	/**
	 * @param \Closure       $auditor_run   function(): list<array<string,mixed>>  — current live issues (compact form, matching Menu_Audit::issues)
	 * @param Menu_Item_Sink $sink
	 * @param object         $history_store Duck-typed: ->insert(array): int
	 */
	public function __construct(
		private readonly \Closure $auditor_run,
		private readonly Menu_Item_Sink $sink,
		private readonly object $history_store,
		private readonly string $job_id,
		private readonly int $user_id
	) {}

	/**
	 * @param list<array{menu_item_id:int, action:string, new_url?:string}> $actions
	 * @return array{
	 *   ok: true,
	 *   job_id: string,
	 *   summary: array{requested:int, applied:int, skipped:int, failed:int},
	 *   applied: list<array<string,mixed>>,
	 *   skipped: list<array<string,mixed>>,
	 *   failed:  list<array<string,mixed>>
	 * }
	 * @throws \InvalidArgumentException When the batch exceeds MAX_ITEMS_PER_APPLY.
	 */
	public function apply( array $actions, bool $dry_run = false ): array {
		if ( count( $actions ) > self::MAX_ITEMS_PER_APPLY ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal developer exception message, not output rendered to the user.
			throw new \InvalidArgumentException( sprintf( 'actions exceeds MAX_ITEMS_PER_APPLY (%d > %d)', count( $actions ), self::MAX_ITEMS_PER_APPLY ) );
		}

		$applied = array();
		$skipped = array();
		$failed  = array();

		if ( $actions === array() ) {
			return $this->envelope( 0, $applied, $skipped, $failed );
		}

		$issues_by_id = array();
		foreach ( ( $this->auditor_run )() as $issue ) {
			$issues_by_id[ (int) $issue['menu_item_id'] ] = $issue;
		}

		foreach ( $actions as $action ) {
			$id = (int) ( $action['menu_item_id'] ?? 0 );
			$op = (string) ( $action['action'] ?? '' );

			if ( ! in_array( $op, array( 'repoint', 'remove' ), true ) ) {
				$failed[] = array(
					'menu_item_id' => $id,
					'reason'       => 'invalid_action',
					'action'       => $op,
				);
				continue;
			}

			if ( ! isset( $issues_by_id[ $id ] ) ) {
				$skipped[] = array(
					'menu_item_id' => $id,
					'reason'       => 'item_gone',
				);
				continue;
			}

			$issue       = $issues_by_id[ $id ];
			$live_action = (string) ( $issue['suggested_action'] ?? '' );

			if ( $op !== $live_action ) {
				$skipped[] = array(
					'menu_item_id' => $id,
					'reason'       => 'no_longer_an_issue',
					'live_action'  => $live_action,
				);
				continue;
			}

			if ( $dry_run ) {
				$applied[] = array(
					'menu_item_id' => $id,
					'status'       => 'applied',
					'action'       => $op,
					'dry_run'      => true,
				);
				continue;
			}

			try {
				if ( $op === 'repoint' ) {
					$new_url = (string) ( $action['new_url'] ?? $issue['suggested_url'] ?? '' );
					if ( $new_url === '' ) {
						$failed[] = array(
							'menu_item_id' => $id,
							'reason'       => 'missing_new_url',
						);
						continue;
					}
					$ok = $this->sink->update_url( $id, $new_url );
				} else {
					$ok = $this->sink->remove( $id );
				}
			} catch ( \Throwable $e ) {
				$failed[] = array(
					'menu_item_id' => $id,
					'reason'       => 'exception',
					'message'      => $e->getMessage(),
				);
				continue;
			}

			if ( ! $ok ) {
				$failed[] = array(
					'menu_item_id' => $id,
					'reason'       => 'sink_returned_false',
				);
				continue;
			}

			$field        = $op === 'repoint' ? self::FIELD_REPOINT : self::FIELD_REMOVE;
			$before_value = wp_json_encode( $this->build_before_value( $issue ) );
			$after_value  = wp_json_encode( $this->build_after_value( $op, $issue, $action ) );

			$this->history_store->insert(
				array(
					'post_id'      => 0,
					'target_type'  => 'menu',
					'target_key'   => (string) $id,
					'job_id'       => $this->job_id,
					'field'        => $field,
					'before_value' => $before_value,
					'after_value'  => $after_value,
					'status'       => 'applied',
					'reason'       => null,
					'user_id'      => $this->user_id,
				)
			);

			$applied[] = array(
				'menu_item_id' => $id,
				'status'       => 'applied',
				'action'       => $op,
			);
		}

		return $this->envelope( count( $actions ), $applied, $skipped, $failed );
	}

	/**
	 * @param array<string, mixed> $issue
	 * @return array<string, mixed>
	 */
	private function build_before_value( array $issue ): array {
		return array(
			'menu_item_id'     => (int) $issue['menu_item_id'],
			'menu_id'          => (int) ( $issue['menu_id'] ?? 0 ),
			'item_type'        => (string) ( $issue['item_type'] ?? '' ),
			'object_id'        => (int) ( $issue['object_id'] ?? 0 ),
			'object'           => (string) ( $issue['object'] ?? '' ),
			'url'              => (string) ( $issue['current_url'] ?? '' ),
			'title'            => (string) ( $issue['current_label'] ?? '' ),
			'menu_order'       => (int) ( $issue['menu_order'] ?? 0 ),
			'menu_item_parent' => (int) ( $issue['menu_item_parent'] ?? 0 ),
		);
	}

	/**
	 * @param array<string, mixed> $issue
	 * @param array<string, mixed> $action
	 * @return array<string, mixed>
	 */
	private function build_after_value( string $op, array $issue, array $action ): array {
		if ( $op === 'repoint' ) {
			return array(
				'url' => (string) ( $action['new_url'] ?? $issue['suggested_url'] ?? '' ),
			);
		}
		return array( 'removed' => true );
	}

	/**
	 * @param list<array<string,mixed>> $applied
	 * @param list<array<string,mixed>> $skipped
	 * @param list<array<string,mixed>> $failed
	 * @return array<string, mixed>
	 */
	private function envelope( int $requested, array $applied, array $skipped, array $failed ): array {
		return array(
			'ok'      => true,
			'job_id'  => $this->job_id,
			'summary' => array(
				'requested' => $requested,
				'applied'   => count( $applied ),
				'skipped'   => count( $skipped ),
				'failed'    => count( $failed ),
			),
			'applied' => $applied,
			'skipped' => $skipped,
			'failed'  => $failed,
		);
	}
}
