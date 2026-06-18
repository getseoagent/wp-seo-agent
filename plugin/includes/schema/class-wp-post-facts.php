<?php
declare(strict_types=1);

namespace SeoAgent\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Deterministic WordPress-derived values used to backfill Article schema. Pure value object. */
final class Wp_Post_Facts {

	public function __construct(
		public readonly string $title,
		public readonly string $image,
		public readonly string $date_published,
		public readonly string $date_modified,
		public readonly string $author_name,
		public readonly string $site_name,
		public readonly string $logo_url
	) {}

	/** @param array<string,mixed> $input output of REST_Controller::handle_schema_post_input() */
	public static function from_post_input( array $input ): self {
		$author = $input['author'] ?? array();
		return new self(
			title:          (string) ( $input['title'] ?? '' ),
			image:          (string) ( $input['featuredImage'] ?? '' ),
			date_published: (string) ( $input['publishedAt'] ?? '' ),
			date_modified:  (string) ( $input['modifiedAt'] ?? '' ),
			author_name:    (string) ( is_array( $author ) ? ( $author['name'] ?? '' ) : '' ),
			site_name:      (string) ( $input['siteName'] ?? '' ),
			logo_url:       (string) ( $input['siteLogo'] ?? '' ),
		);
	}
}
