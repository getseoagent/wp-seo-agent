<?php
declare(strict_types=1);

namespace SeoAgent\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure HTML extractor: parses raw post_content via DOMDocument, collects
 * <a href> URLs, absolutises relative + protocol-relative hrefs, skips
 * non-HTTP schemes and empty/fragment-only hrefs, and dedupes per-content
 * with occurrence counts.
 *
 * No DB, no HTTP. Closure-DI for site_url + URL normaliser to keep the
 * class hermetic in unit tests. In production wiring (Link_Auditor's
 * wire_with_wordpress()), site_url binds to site_url() and normalize_url
 * delegates to Redirect_Rule::normalize_url() — mirroring the lesson from
 * plan-14 Task 4 (hand-rolled normalizers cause graph-key drift).
 *
 * @phpstan-type ExtractedLink array{count:int, link_text:string}
 */
final class Link_Extractor {

	/**
	 * @param \Closure(): string         $site_url      function (): string
	 * @param \Closure(string): string   $normalize_url function (string $u): string
	 */
	public function __construct(
		private readonly \Closure $site_url,
		private readonly \Closure $normalize_url,
	) {}

	/**
	 * @return array<string, array{count:int, link_text:string}>  keyed by normalized URL
	 */
	public function extract( string $content ): array {
		if ( '' === trim( $content ) ) {
			return array();
		}

		$dom          = new \DOMDocument();
		$previous_use = libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="UTF-8"?><div>' . $content . '</div>', LIBXML_NOERROR | LIBXML_NOWARNING );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous_use );

		$anchors = $dom->getElementsByTagName( 'a' );
		$results = array();

		foreach ( $anchors as $a ) {
			$href = $a->getAttribute( 'href' );
			if ( '' === $href ) {
				continue;
			}

			$normalized = self::canonicalize( $href, $this->site_url, $this->normalize_url );
			if ( null === $normalized ) {
				continue;
			}

			if ( ! isset( $results[ $normalized ] ) ) {
				$results[ $normalized ] = array(
					'count'     => 0,
					// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOMNode property
					'link_text' => trim( $a->textContent ),
				);
			}
			++$results[ $normalized ]['count'];
		}

		return $results;
	}

	/**
	 * Single source of truth for "raw <a href> value → canonical comparison key".
	 *
	 * Used by both extract() (audit time) and Post_Content_Sink (apply time) so
	 * the two can never drift: an href that audits as an issue is the same href
	 * the sink will recognise and rewrite.
	 *
	 * Returns null for hrefs that are not internal/external page links
	 * (empty / fragment-only / mailto: / tel: / javascript: / data: / sms: / ftp:).
	 *
	 * @param string                   $href          raw href attribute value
	 * @param \Closure(): string       $site_url      function (): string
	 * @param \Closure(string): string $normalize_url function (string $u): string
	 */
	public static function canonicalize( string $href, \Closure $site_url, \Closure $normalize_url ): ?string {
		$href = trim( $href );

		if ( '' === $href || '#' === $href || str_starts_with( $href, '#' ) ) {
			return null;
		}
		if ( preg_match( '/^(mailto|tel|javascript|data|sms|ftp):/i', $href ) ) {
			return null;
		}

		if ( str_starts_with( $href, '//' ) ) {
			$resolved = 'https:' . $href;
		} elseif ( preg_match( '/^https?:\/\//i', $href ) ) {
			$resolved = $href;
		} else {
			$site     = rtrim( $site_url(), '/' );
			$resolved = str_starts_with( $href, '/' )
				? $site . $href
				: $site . '/' . $href;
		}

		return $normalize_url( $resolved );
	}
}
