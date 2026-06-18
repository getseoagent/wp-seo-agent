<?php
declare(strict_types=1);

namespace SeoAgent\Hreflang;

require_once __DIR__ . '/class-bcp47-validator.php';

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure planner: given fetched clusters, compute the additive hreflang links each page
 * is missing (reciprocal return tags + x-default). No I/O.
 */
final class Hreflang_Repair_Planner {

	private Bcp47_Validator $validator;

	public function __construct( ?Bcp47_Validator $validator = null ) {
		// Same validator the auditor's Hreflang_Classifier uses for the
		// `invalid_locale` defect — so "valid locale" means exactly the same
		// thing on the audit and repair paths.
		$this->validator = $validator ?? new Bcp47_Validator();
	}

	/**
	 * @param list<Hreflang_Cluster> $clusters
	 * @param string                 $site_lang Two-letter WP site language (e.g. 'en').
	 * @return array{plans: array<string, list<array{hreflang:string,href:string}>>, conflicts: list<array{locale:string,reason:string}>}
	 */
	public function plan( array $clusters, string $site_lang ): array {
		// 1. Build union locale => href across all 2xx pages; detect conflicts
		//    and drop locales that are not valid BCP 47 (never propagate them).
		$union    = array();   // locale => href
		$conflict = array();   // locale => true
		$invalid  = array();   // locale => true (malformed hreflang values)
		foreach ( $clusters as $c ) {
			if ( $c->http_status < 200 || $c->http_status >= 300 ) {
				continue;
			}
			foreach ( $c->tags as $tag ) {
				if ( 'x-default' === $tag->locale ) {
					continue;
				}
				// Malformed hreflang value: report once as skipped, never add
				// it to the union so it can't be written onto sibling pages.
				if ( ! $this->validator->is_valid( $tag->locale ) ) {
					$invalid[ $tag->locale ] = true;
					continue;
				}
				if ( isset( $conflict[ $tag->locale ] ) ) {
					continue;
				}
				if ( ! isset( $union[ $tag->locale ] ) ) {
					$union[ $tag->locale ] = $tag->href;
				} elseif ( $union[ $tag->locale ] !== $tag->href ) {
					$conflict[ $tag->locale ] = true;
					unset( $union[ $tag->locale ] );
				}
			}
		}

		$x_default_href = $this->pick_x_default( $union, $site_lang );
		$plans          = array();

		// 2. Per page additions.
		foreach ( $clusters as $c ) {
			if ( $c->http_status < 200 || $c->http_status >= 300 ) {
				continue;
			}
			$present       = array();   // Keyed by locale and href joined with a pipe.
			$has_x_default = false;
			foreach ( $c->tags as $tag ) {
				$present[ $tag->locale . '|' . $tag->href ] = true;
				if ( 'x-default' === $tag->locale ) {
					$has_x_default = true;
				}
			}

			$adds = array();
			foreach ( $union as $locale => $href ) {
				if ( ! isset( $present[ $locale . '|' . $href ] ) ) {
					$adds[] = array(
						'hreflang' => (string) $locale,
						'href'     => $href,
					);
				}
			}
			if ( count( $union ) >= 2 && ! $has_x_default && null !== $x_default_href ) {
				$adds[] = array(
					'hreflang' => 'x-default',
					'href'     => $x_default_href,
				);
			}

			if ( array() !== $adds ) {
				$plans[ $c->page_url ] = $adds;
			}
		}

		$conflicts = array();
		foreach ( array_keys( $conflict ) as $locale ) {
			$conflicts[] = array(
				'locale' => (string) $locale,
				'reason' => 'conflict',
			);
		}
		foreach ( array_keys( $invalid ) as $locale ) {
			$conflicts[] = array(
				'locale' => (string) $locale,
				'reason' => 'invalid_locale',
			);
		}

		return array(
			'plans'     => $plans,
			'conflicts' => $conflicts,
		);
	}

	/**
	 * @param array<string,string> $union
	 * @return string|null
	 */
	private function pick_x_default( array $union, string $site_lang ): ?string {
		if ( count( $union ) < 2 ) {
			return null;
		}
		$site_lang = strtolower( substr( $site_lang, 0, 2 ) );
		$locales   = array_keys( $union );
		sort( $locales ); // Deterministic tie-break.
		foreach ( $locales as $locale ) {
			if ( strtolower( substr( (string) $locale, 0, 2 ) ) === $site_lang ) {
				return $union[ $locale ];
			}
		}
		return $union[ $locales[0] ];
	}
}
