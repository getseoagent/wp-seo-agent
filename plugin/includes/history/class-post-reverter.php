<?php
declare(strict_types=1);

namespace SeoAgent\History;

use SeoAgent\Adapters\Seo_Fields_Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-history-reverter.php';

/**
 * Reverts post-scoped history rows (SEO field writes) by replaying the
 * `before_value` through the active Seo_Fields_Adapter.
 *
 * Extracts the per-row body of Rest_Controller::handle_rollback() behind the
 * History_Reverter interface so non-post target_types (redirects, etc.) can
 * be wired alongside it via the registry.
 */
final class Post_Reverter implements History_Reverter {

	public function __construct( private readonly Seo_Fields_Adapter $adapter ) {}

	public function target_type(): string {
		return 'post';
	}

	public function revert( object $row ): array {
		$field = (string) ( $row->field ?? '' );
		if ( ! $this->adapter->supports( $field ) ) {
			return array(
				'status' => 'skipped',
				'reason' => 'adapter does not support field',
			);
		}
		$postId    = (int) ( $row->post_id ?? 0 );
		$beforeVal = (string) ( $row->before_value ?? '' );
		try {
			$beforeNow = $this->adapter_get( $field, $postId );
			$this->adapter_set( $field, $postId, $beforeVal );
			return array(
				'status'     => 'rolled_back',
				'before_now' => $beforeNow,
			);
		} catch ( \Throwable $e ) {
			return array(
				'status' => 'failed',
				'reason' => $e->getMessage(),
			);
		}
	}

	/**
	 * Mirrors Rest_Controller::adapter_get() — dispatches a generic field
	 * name to the typed Seo_Fields_Adapter getter.
	 */
	private function adapter_get( string $field, int $post_id ): ?string {
		return match ( $field ) {
			'title'         => $this->adapter->get_seo_title( $post_id ),
			'description'   => $this->adapter->get_seo_description( $post_id ),
			'focus_keyword' => $this->adapter->get_focus_keyword( $post_id ),
			'og_title'      => $this->adapter->get_og_title( $post_id ),
			default         => null,
		};
	}

	/**
	 * Mirrors Rest_Controller::adapter_set() — dispatches a generic field
	 * name to the typed Seo_Fields_Adapter setter.
	 */
	private function adapter_set( string $field, int $post_id, string $value ): void {
		match ( $field ) {
			'title'         => $this->adapter->set_seo_title( $post_id, $value ),
			'description'   => $this->adapter->set_seo_description( $post_id, $value ),
			'focus_keyword' => $this->adapter->set_focus_keyword( $post_id, $value ),
			'og_title'      => $this->adapter->set_og_title( $post_id, $value ),
			default         => null,
		};
	}
}
