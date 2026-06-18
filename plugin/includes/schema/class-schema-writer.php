<?php
declare(strict_types=1);

namespace SeoAgent\Schema;

use SeoAgent\Adapters\Seo_Schema_Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orchestrates a single schema apply: provider resolution → before-capture →
 * adapter set_schema → History row insert. Returns a result row consumed by
 * the REST handler / chat agent UI.
 *
 * Closure DI mirrors History_Store::insert duck-typing — history_inserter
 * takes the row array and returns rows-affected (1 on success, 0 on failure),
 * insert_id_getter returns the last inserted id (typically $wpdb->insert_id).
 *
 * before_value / after_value are JSON-encoded strings in the
 * seoagent_history schema; the writer encodes before insert.
 */
final class Schema_Writer {

	private const SUPPORTED = array( 'Article', 'FAQPage', 'HowTo' );

	/** @var \Closure(string): ?Seo_Schema_Adapter */
	private \Closure $adapter_resolver;

	/** @var \Closure(array<string,mixed>): int  rows affected (1 on success) */
	private \Closure $history_inserter;

	/** @var \Closure(): int  last insert id */
	private \Closure $insert_id_getter;

	public function __construct( \Closure $adapter_resolver, \Closure $history_inserter, \Closure $insert_id_getter ) {
		$this->adapter_resolver = $adapter_resolver;
		$this->history_inserter = $history_inserter;
		$this->insert_id_getter = $insert_id_getter;
	}

	/**
	 * @param array<string,mixed> $jsonld
	 * @return array{status:'applied'|'skipped',reason?:string,history_id?:int,adapter:string,post_id:int,type:string}
	 */
	public function apply(
		string $provider,
		int $post_id,
		string $type,
		array $jsonld,
		bool $overwrite_existing,
		string $job_id,
		int $user_id
	): array {
		if ( ! in_array( $type, self::SUPPORTED, true ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
			throw new \InvalidArgumentException( sprintf( 'unsupported type: %s', $type ) );
		}

		$adapter = ( $this->adapter_resolver )( $provider );
		if ( ! $adapter instanceof Seo_Schema_Adapter ) {
			return array(
				'status'  => 'skipped',
				'reason'  => 'provider_unavailable',
				'adapter' => $provider,
				'post_id' => $post_id,
				'type'    => $type,
			);
		}

		$before = $adapter->get_schema( $post_id, $type );

		if ( $before !== null && ! $overwrite_existing ) {
			return array(
				'status'  => 'skipped',
				'reason'  => 'exists',
				'adapter' => $provider,
				'post_id' => $post_id,
				'type'    => $type,
			);
		}

		$adapter->set_schema( $post_id, $type, $jsonld );

		$affected = ( $this->history_inserter )(
			array(
				'target_type'  => 'schema',
				'target_key'   => "{$provider}:{$post_id}:{$type}",
				'post_id'      => $post_id,
				'job_id'       => $job_id,
				'field'        => "schema:{$type}",
				'before_value' => $before === null ? null : wp_json_encode( $before ),
				'after_value'  => wp_json_encode( $jsonld ),
				'status'       => 'applied',
				'reason'       => null,
				'user_id'      => $user_id,
			)
		);

		if ( $affected === 0 ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			error_log( sprintf( '[seoagent] Schema_Writer: history insert returned 0 affected for %s:%d:%s', $provider, $post_id, $type ) );
		}

		return array(
			'status'     => 'applied',
			'history_id' => ( $this->insert_id_getter )(),
			'adapter'    => $provider,
			'post_id'    => $post_id,
			'type'       => $type,
		);
	}
}
