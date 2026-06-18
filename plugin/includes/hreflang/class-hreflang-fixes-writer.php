<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

use SeoAgent\History_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Orchestrates hreflang repair: fetch clusters -> plan additions -> map URLs to posts ->
 * store added links + record history. Idempotent (already-present links skipped).
 */
final class Hreflang_Fixes_Writer {

	private Hreflang_Repair_Planner $planner;

	/** @param callable(array<int,string>):array<int,Hreflang_Cluster> $cluster_provider */
	public function __construct(
		private Hreflang_Fix_Store $store,
		private $cluster_provider,
		?Hreflang_Repair_Planner $planner = null
	) {
		$this->planner = $planner ?? new Hreflang_Repair_Planner();
	}

	/**
	 * @param list<string> $page_urls
	 * @return array{applied: list<array{post_id:int,url:string,additions:list<array{hreflang:string,href:string}>,history_ids:list<int>}>, skipped: list<array{url?:string,locale?:string,reason:string}>}
	 */
	public function apply( array $page_urls, int $user_id, string $job_id ): array {
		global $wpdb;
		$history = new History_Store( $wpdb );

		$clusters  = ( $this->cluster_provider )( $page_urls );
		$site_lang = function_exists( 'get_locale' ) ? (string) get_locale() : 'en';
		$result    = $this->planner->plan( $clusters, $site_lang );

		$applied = array();
		$skipped = array();

		// Conflicting locales the planner refused to add -> disclosure.
		foreach ( $result['conflicts'] as $conflict ) {
			$skipped[] = array(
				'locale' => $conflict['locale'],
				'reason' => $conflict['reason'],
			);
		}

		// Pages fetched but non-2xx -> fetch_failed disclosure.
		foreach ( $clusters as $cluster ) {
			if ( $cluster->http_status < 200 || $cluster->http_status >= 300 ) {
				$skipped[] = array(
					'url'    => $cluster->page_url,
					'reason' => 'fetch_failed',
				);
			}
		}

		foreach ( $result['plans'] as $url => $additions ) {
			$post_id = url_to_postid( (string) $url );
			if ( $post_id <= 0 ) {
				$skipped[] = array(
					'url'    => (string) $url,
					'reason' => 'not_singular',
				);
				continue;
			}
			$history_ids = array();
			$written     = array();
			foreach ( $additions as $add ) {
				$is_new = $this->store->add( $post_id, $add['hreflang'], $add['href'] );
				if ( ! $is_new ) {
					$skipped[] = array(
						'url'    => (string) $url,
						'reason' => 'already_present',
					);
					continue;
				}
				$history->insert(
					array(
						'post_id'      => $post_id,
						'target_type'  => 'hreflang_fix',
						'target_key'   => $post_id . ':' . $add['hreflang'],
						'job_id'       => $job_id,
						'field'        => 'hreflang',
						'before_value' => null,
						'after_value'  => (string) wp_json_encode( $add ),
						'status'       => 'applied',
						'reason'       => null,
						'user_id'      => $user_id,
					)
				);
				$history_ids[] = (int) $wpdb->insert_id;
				$written[]     = $add;
			}
			if ( array() !== $written ) {
				$applied[] = array(
					'post_id'     => $post_id,
					'url'         => (string) $url,
					'additions'   => $written,
					'history_ids' => $history_ids,
				);
			}
		}

		return array(
			'applied' => $applied,
			'skipped' => $skipped,
		);
	}
}
