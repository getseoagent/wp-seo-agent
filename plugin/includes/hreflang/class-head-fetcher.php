<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GETs a URL and returns its <head> HTML plus the HTTP status, with 24h
 * transient caching. Closure-DI for the HTTP call and the cache so tests
 * stay hermetic — mirrors URL_Status_Checker's pattern.
 *
 * URL_Status_Checker only reports status; the hreflang audit needs the
 * rendered <head>, hence this separate concern. Only the <head> substring
 * is kept (lighter to cache + parse than the whole document).
 *
 * @phpstan-type FetchResult array{status:int, head_html:?string, from_cache:bool}
 */
final class Head_Fetcher {

	private const TTL_SECONDS   = 86400; // 24h.
	private const CACHE_PREFIX  = 'seoagent_head_';
	private const USER_AGENT    = 'Mozilla/5.0 (compatible; SEOAgent/1.2; +https://getseoagent.app)';
	private const FETCH_TIMEOUT = 10;

	/**
	 * @param callable(string, array<string, mixed>): (array<string, mixed>|\WP_Error) $http
	 * @param array{get: callable(string): mixed, set: callable(string, mixed, int): bool} $cache
	 */
	public function __construct(
		private $http,
		private array $cache,
	) {}

	/**
	 * @return array{status:int, head_html:?string, from_cache:bool}
	 */
	public function fetch( string $url ): array {
		$key    = self::CACHE_PREFIX . md5( $url );
		$cached = ( $this->cache['get'] )( $key );
		if ( is_array( $cached ) && isset( $cached['status'] ) ) {
			return array(
				'status'     => (int) $cached['status'],
				'head_html'  => is_string( $cached['head_html'] ?? null ) ? $cached['head_html'] : null,
				'from_cache' => true,
			);
		}

		$response = ( $this->http )(
			$url,
			array(
				'timeout'     => self::FETCH_TIMEOUT,
				'redirection' => 5,
				'user-agent'  => self::USER_AGENT,
			)
		);

		if ( $response instanceof \WP_Error ) {
			$result = array(
				'status'    => 0,
				'head_html' => null,
			);
		} else {
			$status = (int) wp_remote_retrieve_response_code( $response );
			$body   = (string) wp_remote_retrieve_body( $response );
			$result = array(
				'status'    => $status,
				'head_html' => ( $status >= 200 && $status < 300 ) ? $this->slice_head( $body ) : null,
			);
		}

		( $this->cache['set'] )( $key, $result, self::TTL_SECONDS );

		return array(
			'status'     => $result['status'],
			'head_html'  => $result['head_html'],
			'from_cache' => false,
		);
	}

	/**
	 * Extract the inner HTML of the first <head>…</head>. Returns null when
	 * no <head> element is present.
	 */
	private function slice_head( string $html ): ?string {
		if ( preg_match( '/<head\b[^>]*>(.*?)<\/head>/is', $html, $m ) ) {
			return $m[1];
		}
		return null;
	}

	/**
	 * Production wiring: bind WordPress HTTP + transient cache.
	 */
	public static function wire_with_wordpress(): self {
		return new self(
			http:  static fn ( string $url, array $args ): array|\WP_Error => wp_remote_get( $url, $args ),
			cache: array(
				'get' => static fn ( string $key ): mixed => get_transient( $key ),
				'set' => static fn ( string $key, $value, int $ttl ): bool => (bool) set_transient( $key, $value, $ttl ),
			),
		);
	}
}
