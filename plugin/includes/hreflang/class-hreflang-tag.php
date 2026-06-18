<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable DTO: one parsed <link rel="alternate" hreflang> link.
 *
 * `locale` is the raw hreflang attribute value (validated separately by
 * Bcp47_Validator). `href` is the alternate URL, already absolutised +
 * normalized via Link_Extractor::canonicalize() by Hreflang_Extractor —
 * so two tags are comparable by string equality.
 */
final readonly class Hreflang_Tag {

	public function __construct(
		public string $locale,
		public string $href,
	) {}

	/**
	 * @return array{locale: string, href: string}
	 */
	public function to_array(): array {
		return array(
			'locale' => $this->locale,
			'href'   => $this->href,
		);
	}
}
