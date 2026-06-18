<?php
declare(strict_types=1);

namespace SeoAgent\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reads each published post's existing schema (via adapter->list_schemas) and reports
 * required-property defects. Read-only. Mirrors Schema_Coverage_Scanner's injected-query
 * pattern so it is unit-testable without WordPress. The adapter only needs list_schemas().
 */
final class Schema_Auditor {

	private const SAMPLE_CAP = 5;

	/** @var \Closure(int,int,string): list<object> */
	private \Closure $query;

	/**
	 * @var \SeoAgent\Adapters\Seo_Schema_Adapter|object duck-typed; only list_schemas() is used
	 */
	private object $adapter;

	private Schema_Required_Fields $rules;

	public function __construct( ?\Closure $query, object $adapter, ?Schema_Required_Fields $rules = null ) {
		$this->query   = $query ?? static function ( int $offset, int $limit, string $post_type ): array {
			$q = new \WP_Query(
				array(
					'post_type'      => $post_type,
					'post_status'    => 'publish',
					'posts_per_page' => $limit,
					'offset'         => $offset,
					'orderby'        => 'ID',
					'order'          => 'ASC',
					'no_found_rows'  => true,
				)
			);
			return $q->posts ?? array();
		};
		$this->adapter = $adapter;
		$this->rules   = $rules ?? new Schema_Required_Fields();
	}

	/**
	 * @return array{summary: array{scanned:int,with_defects:int,repairable_posts:int,content_only_posts:int}, posts: list<array{post_id:int,title:string,schemas: list<array{type:string,defects: list<array{field:string,defect:string,repairable:bool}>}>}>, next_cursor: ?string, samples: list<array{post_id:int,type:string,defect:string}>}
	 */
	public function audit( string $post_type = 'post', int $limit = 50, ?string $cursor = null ): array {
		$offset = $cursor === null || $cursor === '' ? 0 : max( 0, (int) $cursor );
		$posts  = ( $this->query )( $offset, $limit, $post_type );

		$rows             = array();
		$with_defects     = 0;
		$repairable_posts = 0;
		$content_only     = 0;
		$samples          = array();

		foreach ( $posts as $post ) {
			$post_id  = (int) $post->ID;
			$schemas  = array();
			$post_has = false;
			$post_rep = false;
			foreach ( $this->adapter->list_schemas( $post_id ) as $type => $body ) {
				$defects = $this->rules->defects( (string) $type, is_array( $body ) ? $body : array() );
				if ( $defects === array() ) {
					continue;
				}
				$post_has  = true;
				$schemas[] = array(
					'type'    => (string) $type,
					'defects' => $defects,
				);
				foreach ( $defects as $d ) {
					if ( $d['repairable'] ) {
						$post_rep = true;
					}
					if ( count( $samples ) < self::SAMPLE_CAP ) {
						$samples[] = array(
							'post_id' => $post_id,
							'type'    => (string) $type,
							'defect'  => $d['defect'],
						);
					}
				}
			}
			if ( ! $post_has ) {
				continue;
			}
			++$with_defects;
			if ( $post_rep ) {
				++$repairable_posts;
			} else {
				++$content_only;
			}
			$rows[] = array(
				'post_id' => $post_id,
				'title'   => (string) ( $post->post_title ?? '' ),
				'schemas' => $schemas,
			);
		}

		$next_cursor = count( $posts ) === $limit ? (string) ( $offset + $limit ) : null;

		return array(
			'summary'     => array(
				'scanned'            => count( $posts ),
				'with_defects'       => $with_defects,
				'repairable_posts'   => $repairable_posts,
				'content_only_posts' => $content_only,
			),
			'posts'       => $rows,
			'next_cursor' => $next_cursor,
			'samples'     => $samples,
		);
	}
}
