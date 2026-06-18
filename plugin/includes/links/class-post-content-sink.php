<?php
declare(strict_types=1);

namespace SeoAgent\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-link-sink.php';
require_once __DIR__ . '/class-link-extractor.php';

/**
 * Sole writer that rewrites <a href="OLD"> → <a href="NEW"> in
 * wp_posts.post_content. Uses preg_replace_callback (NOT raw str_replace)
 * so it never touches link text or surrounding HTML that happens to look
 * like the URL.
 *
 * Idempotent: a second call with the same args finds zero matches and
 * returns false (caller treats as "link_no_longer_present" outcome).
 *
 * Closure-DI for get_post / wp_update_post / esc_url. Production binds
 * via Link_Repair_Applier::wire_with_wordpress().
 */
final class Post_Content_Sink implements Link_Sink {

	/**
	 * Matches any opening <a> tag's href attribute. Group 1 is everything up to
	 * and including `href=`, group 2 is the opening quote, group 3 is the raw
	 * href value. The raw value is then canonicalised — never compared verbatim.
	 */
	private const HREF_PATTERN = '/(<a\b[^>]*\bhref=)(["\'])([^"\']*)\2/i';

	/**
	 * @param \Closure(int): ?object        $get_post
	 * @param \Closure(array): int          $update_post takes (array $args) and returns the post ID on success, 0 on failure
	 * @param \Closure(string): string      $esc_url
	 * @param \Closure(): string            $site_url      function (): string — same shape Link_Extractor uses
	 * @param \Closure(string): string      $normalize_url function (string $u): string — same shape Link_Extractor uses
	 */
	public function __construct(
		private readonly \Closure $get_post,
		private readonly \Closure $update_post,
		private readonly \Closure $esc_url,
		private readonly \Closure $site_url,
		private readonly \Closure $normalize_url,
	) {}

	public function replace_link( int $target_id, string $original_url, string $new_url ): bool {
		$post = ( $this->get_post )( $target_id );
		if ( null === $post ) {
			return false;
		}

		$content = (string) $post->post_content;

		// preg_replace_callback's own $count counts MATCHED anchors, not anchors
		// we actually rewrote — so track real replacements ourselves.
		$replacements = 0;

		$replaced = preg_replace_callback(
			self::HREF_PATTERN,
			function ( array $m ) use ( $original_url, $new_url, &$replacements ): string {
				$canon = Link_Extractor::canonicalize( $m[3], $this->site_url, $this->normalize_url );
				if ( null === $canon || $canon !== $original_url ) {
					return $m[0];
				}
				++$replacements;
				return $m[1] . $m[2] . ( $this->esc_url )( $new_url ) . $m[2];
			},
			$content
		);

		if ( null === $replaced || 0 === $replacements ) {
			return false;
		}

		$result = ( $this->update_post )(
			array(
				'ID'           => $target_id,
				'post_content' => $replaced,
			)
		);

		return $result === $target_id;
	}

	public function contains_link( int $target_id, string $original_url ): bool {
		$post = ( $this->get_post )( $target_id );
		if ( null === $post ) {
			return false;
		}

		$matches = array();
		preg_match_all( self::HREF_PATTERN, (string) $post->post_content, $matches );

		foreach ( $matches[3] as $raw_href ) {
			$canon = Link_Extractor::canonicalize( $raw_href, $this->site_url, $this->normalize_url );
			if ( null !== $canon && $canon === $original_url ) {
				return true;
			}
		}

		return false;
	}
}
