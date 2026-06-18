<?php
declare(strict_types=1);

namespace SeoAgent\Schema;

use SeoAgent\Adapters\Seo_Schema_Adapter;
use SeoAgent\History\History_Reverter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../history/interface-history-reverter.php';

/**
 * History_Reverter for target_type='schema'. target_key parses as
 * "{provider}:{post_id}:{type}". On revert, resolves the adapter by
 * provider name (Adapter_Factory::by_name_schema); when the provider is
 * no longer active (e.g. user removed Yoast) we return status='skipped'
 * with reason='adapter_unavailable: <name>' so the rollback handler can
 * surface a clear message to the UI without erroring.
 *
 * Stays in lock-step with Post_Reverter's shape: row is a raw stdClass
 * from $wpdb->get_row, before_value / after_value are JSON-encoded strings,
 * and the return value matches the History_Reverter interface
 * array{status, reason?, before_now?}.
 */
final class Schema_Reverter implements History_Reverter {

	/** @var \Closure(string): ?Seo_Schema_Adapter */
	private \Closure $adapter_resolver;

	public function __construct( \Closure $adapter_resolver ) {
		$this->adapter_resolver = $adapter_resolver;
	}

	public function target_type(): string {
		return 'schema';
	}

	public function revert( object $row ): array {
		$target_key = (string) ( $row->target_key ?? '' );
		$parts      = explode( ':', $target_key );
		if ( count( $parts ) !== 3 ) {
			return array(
				'status' => 'skipped',
				'reason' => sprintf( 'malformed target_key: %s', $target_key ),
			);
		}
		[ $provider, $post_id_str, $type ] = $parts;
		$post_id                           = (int) $post_id_str;

		$adapter = ( $this->adapter_resolver )( $provider );
		if ( ! $adapter instanceof Seo_Schema_Adapter ) {
			return array(
				'status' => 'skipped',
				'reason' => sprintf( 'adapter_unavailable: %s', $provider ),
			);
		}

		$before_json = $row->before_value ?? null;

		try {
			$live       = $adapter->get_schema( $post_id, $type );
			$before_now = $live === null ? null : (string) wp_json_encode( $live );

			if ( $before_json === null ) {
				$adapter->remove_schema( $post_id, $type );
			} else {
				$decoded = json_decode( (string) $before_json, true );
				if ( ! is_array( $decoded ) ) {
					return array(
						'status' => 'failed',
						'reason' => 'before_value not decodable as JSON object',
					);
				}
				$adapter->set_schema( $post_id, $type, $decoded );
			}
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}

		return array(
			'status'     => 'rolled_back',
			'before_now' => $before_now,
		);
	}
}
