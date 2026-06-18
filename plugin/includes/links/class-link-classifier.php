<?php
declare(strict_types=1);

namespace SeoAgent\Links;

use SeoAgent\Redirects\Redirect_Graph;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure classifier: (url, original_status, terminal_status, graph) → result row.
 *
 * Precedence: chain_url > broken_internal > broken_external > unprobed > ok.
 *
 * `ok` is returned when no issue is detected — the auditor filters those out
 * before constructing Link_Issue objects. We don't emit ok to the DTO because
 * Link_Issue is an issue type.
 *
 * Conservative bias: status=0 (network fail after retry) is always
 * broken_external, regardless of host match. Transient connectivity issues
 * shouldn't tempt the user to remove a same-host link that's actually fine.
 */
final class Link_Classifier {

	/**
	 * @param \Closure(): string $site_url
	 */
	public function __construct(
		private readonly \Closure $site_url,
	) {}

	/**
	 * @return array{classification: string, terminal_url: ?string}
	 */
	public function classify(
		string $url,
		?int $original_status,
		?int $terminal_status,
		Redirect_Graph $graph,
	): array {
		// 1. Chain detection takes precedence over status-based classification.
		//    Use collapse() which returns source => terminal for non-terminal nodes.
		$collapse = $graph->collapse();
		if ( isset( $collapse[ $url ] ) ) {
			$terminal = $collapse[ $url ];
			if ( null !== $terminal_status && $terminal_status >= 200 && $terminal_status < 300 ) {
				return array(
					'classification' => 'chain_url',
					'terminal_url'   => $terminal,
				);
			}
			return array(
				'classification' => 'broken_internal',
				'terminal_url'   => $terminal,
			);
		}

		// 2. Unprobed (cap hit before status learned).
		if ( null === $original_status ) {
			return array(
				'classification' => 'unprobed',
				'terminal_url'   => null,
			);
		}

		// 3. Network fail — conservative external classification.
		if ( 0 === $original_status ) {
			return array(
				'classification' => 'broken_external',
				'terminal_url'   => null,
			);
		}

		// 4. HTTP error.
		if ( $original_status >= 400 ) {
			$host_match = wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( ( $this->site_url )(), PHP_URL_HOST );
			return array(
				'classification' => $host_match ? 'broken_internal' : 'broken_external',
				'terminal_url'   => null,
			);
		}

		// 5. Healthy.
		return array(
			'classification' => 'ok',
			'terminal_url'   => null,
		);
	}
}
