<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-hreflang-tag.php';

/**
 * Immutable DTO: every hreflang tag found in one page's rendered <head>,
 * plus the page's own canonical URL and the HTTP status of the fetch.
 *
 * The unit Hreflang_Classifier reasons over. `http_status` is carried so
 * the classifier can flag dead alternates without a second request.
 */
final readonly class Hreflang_Cluster {

	/**
	 * @param list<Hreflang_Tag> $tags
	 */
	public function __construct(
		public string $page_url,
		public int $http_status,
		public array $tags,
	) {}
}
