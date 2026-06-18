<?php
declare(strict_types=1);

namespace SeoAgent\Schema;

use SeoAgent\Adapters\Seo_Schema_Adapter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Schema_Coverage_Scanner {

	private const SUPPORTED = array( 'Article', 'FAQPage', 'HowTo' );

	/** @var \Closure(int,int): list<object> */
	private \Closure $query;

	private Seo_Schema_Adapter $adapter;

	/** @var \Closure(int): string */
	private \Closure $permalink;

	/**
	 * @param \Closure(int,int): list<object>|null $query     (offset, limit) → WP posts
	 * @param \Closure(int): string|null           $permalink (post_id) → URL
	 */
	public function __construct(
		?\Closure $query = null,
		?Seo_Schema_Adapter $adapter = null,
		?\Closure $permalink = null
	) {
		$this->query = $query ?? static function ( int $offset, int $limit ): array {
			$q = new \WP_Query(
				array(
					'post_type'      => 'post',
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
		if ( $adapter === null ) {
			throw new \InvalidArgumentException( 'Schema_Coverage_Scanner requires an adapter' );
		}
		$this->adapter   = $adapter;
		$this->permalink = $permalink ?? static fn ( int $id ): string => (string) get_permalink( $id );
	}

	public function scan( string $post_type = 'post', int $limit = 50, ?string $cursor = null ): Schema_Coverage_Dto {
		$offset = $cursor === null ? 0 : max( 0, (int) $cursor );
		$posts  = ( $this->query )( $offset, $limit );

		$rows             = array();
		$with_any         = 0;
		$with_recommended = 0;
		$gaps_total       = 0;

		foreach ( $posts as $post ) {
			$post_id = (int) $post->ID;
			$has_any = $this->adapter->has_any_schema( $post_id );
			$current = $has_any ? array_keys( $this->adapter->list_schemas( $post_id ) ) : array();

			if ( $has_any ) {
				++$with_any;
			}
			$has_recommended = ! empty( array_intersect( $current, self::SUPPORTED ) );
			if ( $has_recommended ) {
				++$with_recommended;
			}

			$candidates  = $this->detect_candidates( $post->post_content ?? '', $current );
			$gaps_total += count( $candidates );

			$rows[] = (object) array(
				'post_id'    => $post_id,
				'url'        => ( $this->permalink )( $post_id ),
				'title'      => (string) ( $post->post_title ?? '' ),
				'current'    => array_values( $current ),
				'candidates' => $candidates,
			);
		}

		$next_cursor = count( $posts ) === $limit ? (string) ( $offset + $limit ) : null;

		return new Schema_Coverage_Dto(
			posts: $rows,
			next_cursor: $next_cursor,
			totals: array(
				'total_scanned'    => count( $rows ),
				'with_any'         => $with_any,
				'with_recommended' => $with_recommended,
				'gaps_total'       => $gaps_total,
			),
		);
	}

	/**
	 * @param list<string> $current
	 * @return list<string>
	 */
	private function detect_candidates( string $body, array $current ): array {
		$candidates = array();
		if ( ! in_array( 'Article', $current, true ) ) {
			$candidates[] = 'Article';
		}
		if ( ! in_array( 'FAQPage', $current, true ) && $this->looks_like_faq( $body ) ) {
			$candidates[] = 'FAQPage';
		}
		if ( ! in_array( 'HowTo', $current, true ) && $this->looks_like_howto( $body ) ) {
			$candidates[] = 'HowTo';
		}
		return $candidates;
	}

	private function looks_like_faq( string $body ): bool {
		preg_match_all( '#<h2[^>]*>[^<]*\?\s*</h2>#i', $body, $m );
		return count( $m[0] ) >= 2;
	}

	private function looks_like_howto( string $body ): bool {
		preg_match_all( '#<ol[^>]*>(.*?)</ol>#is', $body, $ol_matches );
		foreach ( $ol_matches[1] ?? array() as $ol_body ) {
			preg_match_all( '#<li[^>]*>#i', $ol_body, $li );
			if ( count( $li[0] ) >= 3 ) {
				return true;
			}
		}
		preg_match_all( '#<h3[^>]*>\s*step\b#i', $body, $steps );
		return count( $steps[0] ?? array() ) >= 3;
	}
}
