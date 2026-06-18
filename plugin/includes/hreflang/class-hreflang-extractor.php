<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

use SeoAgent\Links\Link_Extractor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-hreflang-tag.php';
require_once __DIR__ . '/../links/class-link-extractor.php';

/**
 * Pure parser: <head> HTML → list<Hreflang_Tag>. Collects every
 * <link rel="alternate" hreflang="…" href="…">, absolutises + normalizes
 * the href through the shared Link_Extractor::canonicalize() (one source
 * of truth — the Block 6 normalizer-drift lesson), and drops links with
 * an empty/unresolvable href.
 *
 * Closure-DI for site_url + URL normaliser keeps the class hermetic.
 * libxml warnings are suppressed so malformed <head> can't crash an audit.
 */
final class Hreflang_Extractor {

	/**
	 * @param \Closure(): string       $site_url
	 * @param \Closure(string): string $normalize_url
	 */
	public function __construct(
		private readonly \Closure $site_url,
		private readonly \Closure $normalize_url,
	) {}

	/**
	 * @return list<Hreflang_Tag>
	 */
	public function extract( string $head_html ): array {
		if ( '' === trim( $head_html ) ) {
			return array();
		}

		$dom          = new \DOMDocument();
		$previous_use = libxml_use_internal_errors( true );
		$dom->loadHTML(
			'<?xml encoding="UTF-8"?><head>' . $head_html . '</head>',
			LIBXML_NOERROR | LIBXML_NOWARNING
		);
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_use );

		$tags = array();
		foreach ( $dom->getElementsByTagName( 'link' ) as $link ) {
			if ( 'alternate' !== strtolower( trim( $link->getAttribute( 'rel' ) ) ) ) {
				continue;
			}
			$locale = trim( $link->getAttribute( 'hreflang' ) );
			if ( '' === $locale ) {
				continue;
			}
			$href = trim( $link->getAttribute( 'href' ) );
			if ( '' === $href ) {
				continue;
			}
			$canonical = Link_Extractor::canonicalize( $href, $this->site_url, $this->normalize_url );
			if ( null === $canonical ) {
				continue;
			}
			$tags[] = new Hreflang_Tag( locale: $locale, href: $canonical );
		}

		return $tags;
	}
}
