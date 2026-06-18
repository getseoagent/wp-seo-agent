<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable per-defect audit issue. Emitted by Hreflang_Classifier,
 * consumed by Hreflang_Audit + the React HreflangAuditCard.
 *
 * issue_type is one of six:
 *  - invalid_locale              hreflang value is not valid BCP 47
 *  - missing_return_tag          declared alternate has no hreflang back
 *  - dead_alternate              alternate URL responded non-2xx
 *  - duplicate_hreflang          same locale declared 2+ times on one page
 *  - missing_x_default           >=2 hreflang languages, no x-default
 *  - hreflang_on_single_language hreflang tags reference only the page itself
 */
final readonly class Hreflang_Issue {

	private const VALID_TYPES = array(
		'invalid_locale',
		'missing_return_tag',
		'dead_alternate',
		'duplicate_hreflang',
		'missing_x_default',
		'hreflang_on_single_language',
	);

	public function __construct(
		public string $issue_type,
		public string $page_url,
		public ?string $locale,
		public ?string $alternate_url,
		public string $detail,
	) {
		if ( ! in_array( $issue_type, self::VALID_TYPES, true ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer-facing message.
			throw new \InvalidArgumentException( sprintf( 'invalid issue_type: %s', $issue_type ) );
		}
	}

	/**
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'issue_type'    => $this->issue_type,
			'page_url'      => $this->page_url,
			'locale'        => $this->locale,
			'alternate_url' => $this->alternate_url,
			'detail'        => $this->detail,
		);
	}
}
