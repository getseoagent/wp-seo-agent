<?php
declare(strict_types=1);

namespace SeoAgent\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure planner: given an existing Article body + deterministic WP facts, compute the
 * additive patch (missing/empty top-level required fields only). Never overwrites a
 * present value; never edits a present nested object; skips a field when its WP source
 * is unavailable (honest disclosure).
 */
final class Schema_Repair_Planner {

	/**
	 * @param array<string,mixed> $body existing Article JSON-LD body (no @type)
	 * @return array{patch: array<string,mixed>, added_fields: list<string>, skipped: list<array{field:string,reason:string}>}
	 */
	public function plan( array $body, Wp_Post_Facts $facts ): array {
		$patch   = array();
		$added   = array();
		$skipped = array();

		if ( $this->is_fillable_scalar( $body['headline'] ?? null ) ) {
			if ( $facts->title !== '' ) {
				$patch['headline'] = $facts->title;
				$added[]           = 'headline';
			} else {
				$skipped[] = array(
					'field'  => 'headline',
					'reason' => 'no_title',
				);
			}
		}

		if ( $this->is_fillable_scalar( $body['image'] ?? null ) ) {
			if ( $facts->image !== '' ) {
				$patch['image'] = $facts->image;
				$added[]        = 'image';
			} else {
				$skipped[] = array(
					'field'  => 'image',
					'reason' => 'no_featured_image',
				);
			}
		}

		foreach ( array(
			'datePublished' => $facts->date_published,
			'dateModified'  => $facts->date_modified,
		) as $field => $value ) {
			if ( $this->is_fillable_scalar( $body[ $field ] ?? null ) ) {
				if ( $value !== '' ) {
					$patch[ $field ] = $value;
					$added[]         = $field;
				} else {
					$skipped[] = array(
						'field'  => $field,
						'reason' => 'no_post_date',
					);
				}
			}
		}

		$author = $body['author'] ?? null;
		if ( $this->is_absent( $author ) ) {
			if ( $facts->author_name !== '' ) {
				$patch['author'] = array(
					'@type' => 'Person',
					'name'  => $facts->author_name,
				);
				$added[]         = 'author';
			} else {
				$skipped[] = array(
					'field'  => 'author',
					'reason' => 'no_author_data',
				);
			}
		} elseif ( ! is_array( $author ) || $this->is_empty_string( $author['name'] ?? null ) ) {
			$skipped[] = array(
				'field'  => 'author',
				'reason' => 'present_invalid',
			);
		}

		$publisher = $body['publisher'] ?? null;
		if ( $this->is_absent( $publisher ) ) {
			if ( $facts->site_name !== '' && $facts->logo_url !== '' ) {
				$patch['publisher'] = array(
					'@type' => 'Organization',
					'name'  => $facts->site_name,
					'logo'  => array(
						'@type' => 'ImageObject',
						'url'   => $facts->logo_url,
					),
				);
				$added[]            = 'publisher';
			} else {
				$reason    = $facts->site_name === '' ? 'no_site_name' : 'no_site_logo';
				$skipped[] = array(
					'field'  => 'publisher',
					'reason' => $reason,
				);
			}
		} else {
			// Present publisher (even if missing logo) is never edited in v1 — additive only.
			$logo_ok = is_array( $publisher ) && is_array( $publisher['logo'] ?? null ) && ! $this->is_empty_string( $publisher['logo']['url'] ?? null );
			if ( ! $logo_ok ) {
				$skipped[] = array(
					'field'  => 'publisher',
					'reason' => 'present_invalid',
				);
			}
		}

		return array(
			'patch'        => $patch,
			'added_fields' => $added,
			'skipped'      => $skipped,
		);
	}

	private function is_empty_string( mixed $v ): bool {
		return ! is_string( $v ) || trim( $v ) === '';
	}

	/** A scalar field is fillable only when absent or an empty/whitespace string. A present non-string value is left untouched. */
	private function is_fillable_scalar( mixed $v ): bool {
		return $v === null || ( is_string( $v ) && trim( $v ) === '' );
	}

	private function is_absent( mixed $v ): bool {
		return $v === null || $v === '' || $v === array();
	}
}
