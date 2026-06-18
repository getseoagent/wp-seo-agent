<?php
declare(strict_types=1);

namespace SeoAgent\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @phpstan-type Coverage_Row object{post_id:int,url:string,title:string,current:list<string>,candidates:list<string>}
 */
final class Schema_Coverage_Dto {

	/**
	 * @param list<object>                                                                          $posts
	 * @param array{total_scanned:int,with_any:int,with_recommended:int,gaps_total:int} $totals
	 */
	public function __construct(
		public readonly array $posts,
		public readonly ?string $next_cursor,
		public readonly array $totals,
	) {}
}
