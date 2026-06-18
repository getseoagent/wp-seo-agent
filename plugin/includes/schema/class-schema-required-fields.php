<?php
declare(strict_types=1);

namespace SeoAgent\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Pure Schema.org required-property checker for the schema audit/repair path.
 *
 * The Article/FAQPage/HowTo CORE required set mirrors backend/src/lib/schema/validate.ts
 * (validateJsonLd). `dateModified` and `publisher`/Organization+logo are a deliberate,
 * documented SUPERSET beyond validate.ts: they are Google rich-result requirements that
 * the generator omits (it works per-post on content), and the repair path owns them as
 * site-level backfill. Keep this aligned with validate.ts when its core rules change.
 *
 * Adapters store the JSON-LD body WITHOUT top-level @context/@type, so all checks are
 * body-level (nested author/publisher carry their own @type).
 */
final class Schema_Required_Fields {

	/**
	 * @param array<string,mixed> $body
	 * @return list<array{field:string,defect:string,repairable:bool}>
	 */
	public function defects( string $type, array $body ): array {
		switch ( $type ) {
			case 'Article':
				return $this->article_defects( $body );
			case 'FAQPage':
				return $this->faqpage_defects( $body );
			case 'HowTo':
				return $this->howto_defects( $body );
			default:
				return array();
		}
	}

	/**
	 * @param array<string,mixed> $body
	 * @return list<array{field:string,defect:string,repairable:bool}>
	 */
	private function article_defects( array $body ): array {
		$defects = array();

		foreach ( array( 'headline', 'image', 'datePublished', 'dateModified' ) as $field ) {
			if ( $this->is_fillable_scalar( $body[ $field ] ?? null ) ) {
				$defects[] = array(
					'field'      => $field,
					'defect'     => 'missing_' . $this->snake( $field ),
					'repairable' => true,
				);
			}
		}

		$author = $body['author'] ?? null;
		if ( $this->is_absent( $author ) ) {
			$defects[] = array(
				'field'      => 'author',
				'defect'     => 'missing_author',
				'repairable' => true,
			);
		} elseif ( ! is_array( $author ) || $this->is_empty_string( $author['name'] ?? null ) ) {
			$defects[] = array(
				'field'      => 'author',
				'defect'     => 'invalid_author',
				'repairable' => false,
			);
		}

		$publisher = $body['publisher'] ?? null;
		if ( $this->is_absent( $publisher ) ) {
			$defects[] = array(
				'field'      => 'publisher',
				'defect'     => 'missing_publisher',
				'repairable' => true,
			);
		} elseif ( ! is_array( $publisher ) || $this->is_empty_string( $publisher['name'] ?? null ) ) {
			$defects[] = array(
				'field'      => 'publisher',
				'defect'     => 'invalid_publisher',
				'repairable' => false,
			);
		} elseif ( ! is_array( $publisher['logo'] ?? null ) || $this->is_empty_string( ( $publisher['logo']['url'] ?? null ) ) ) {
			$defects[] = array(
				'field'      => 'publisher',
				'defect'     => 'missing_publisher_logo',
				'repairable' => false,
			);
		}

		return $defects;
	}

	/**
	 * @param array<string,mixed> $body
	 * @return list<array{field:string,defect:string,repairable:bool}>
	 */
	private function faqpage_defects( array $body ): array {
		$main = $body['mainEntity'] ?? null;
		if ( ! is_array( $main ) || $main === array() ) {
			return array(
				array(
					'field'      => 'mainEntity',
					'defect'     => 'missing_main_entity',
					'repairable' => false,
				),
			);
		}
		foreach ( $main as $qa ) {
			if ( ! is_array( $qa ) || $this->is_empty_string( $qa['name'] ?? null )
				|| ! is_array( $qa['acceptedAnswer'] ?? null ) || $this->is_empty_string( ( $qa['acceptedAnswer']['text'] ?? null ) ) ) {
				return array(
					array(
						'field'      => 'mainEntity',
						'defect'     => 'invalid_qa_item',
						'repairable' => false,
					),
				);
			}
		}
		return array();
	}

	/**
	 * @param array<string,mixed> $body
	 * @return list<array{field:string,defect:string,repairable:bool}>
	 */
	private function howto_defects( array $body ): array {
		$defects = array();
		if ( $this->is_empty_string( $body['name'] ?? null ) ) {
			$defects[] = array(
				'field'      => 'name',
				'defect'     => 'missing_name',
				'repairable' => false,
			);
		}
		$steps = $body['step'] ?? null;
		if ( ! is_array( $steps ) || $steps === array() ) {
			$defects[] = array(
				'field'      => 'step',
				'defect'     => 'missing_steps',
				'repairable' => false,
			);
			return $defects;
		}
		foreach ( $steps as $s ) {
			if ( ! is_array( $s ) || $this->is_empty_string( $s['name'] ?? null ) || $this->is_empty_string( $s['text'] ?? null ) ) {
				$defects[] = array(
					'field'      => 'step',
					'defect'     => 'invalid_step',
					'repairable' => false,
				);
				break;
			}
		}
		return $defects;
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

	private function snake( string $field ): string {
		return strtolower( (string) preg_replace( '/([a-z])([A-Z])/', '$1_$2', $field ) );
	}
}
