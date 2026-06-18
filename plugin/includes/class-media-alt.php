<?php
declare(strict_types=1);

namespace SeoAgent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Media Library alt-text operations: audit empty-alt images, fetch a downscaled
 * image for vision, and write alt to the canonical meta with a history row.
 */
final class Media_Alt {

	private const ALT_META       = '_wp_attachment_image_alt';
	private const MAX_BYTES      = 5 * 1024 * 1024;   // cap base64 source per image
	private const SAMPLE_LIMIT   = 25;
	private const PREFERRED_SIZE = 'medium';          // ~768px; predictable vision cost

	/**
	 * Scan image attachments whose alt meta is empty/missing.
	 *
	 * @return array{count:int, sample: array<int, array{attachment_id:int, filename:string, thumb_url:string}>}
	 */
	public static function audit(): array {
		global $wpdb;
		// Image attachments with NULL or empty _wp_attachment_image_alt.
		$mime_like = $wpdb->esc_like( 'image/' ) . '%';
		$ids       = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s
				 WHERE p.post_type = 'attachment'
				   AND p.post_mime_type LIKE %s
				   AND ( m.meta_id IS NULL OR m.meta_value = '' )
				 ORDER BY p.ID DESC",
				self::ALT_META,
				$mime_like
			)
		);
		$ids       = array_map( 'intval', (array) $ids );

		$sample = array();
		foreach ( array_slice( $ids, 0, self::SAMPLE_LIMIT ) as $id ) {
			$src      = wp_get_attachment_image_src( $id, 'thumbnail' );
			$sample[] = array(
				'attachment_id' => $id,
				'filename'      => basename( (string) get_attached_file( $id ) ),
				'thumb_url'     => is_array( $src ) ? (string) $src[0] : '',
			);
		}
		return array(
			'count'  => count( $ids ),
			'sample' => $sample,
		);
	}

	/**
	 * Read a downscaled copy of the image for vision.
	 *
	 * @return array{alt_empty:bool, base64:string, media_type:string, filename:string, context:string}|null
	 */
	public static function get_image( int $id ): ?array {
		$post = get_post( $id );
		if ( ! $post || $post->post_type !== 'attachment' || strpos( (string) $post->post_mime_type, 'image/' ) !== 0 ) {
			return null;
		}
		$path = self::downscaled_path( $id );
		if ( $path === null || ! is_readable( $path ) ) {
			return null;
		}
		if ( (int) filesize( $path ) > self::MAX_BYTES ) {
			return null;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local downscaled image file inside the uploads dir; WP_Filesystem is overkill for a read-only byte fetch
		$bytes = file_get_contents( $path );
		if ( $bytes === false ) {
			return null;
		}
		$alt = (string) get_post_meta( $id, self::ALT_META, true );
		return array(
			'alt_empty'  => trim( $alt ) === '',
			'base64'     => base64_encode( $bytes ),
			'media_type' => (string) $post->post_mime_type,
			'filename'   => basename( (string) get_attached_file( $id ) ),
			'context'    => self::context_for( $id ),
		);
	}

	/**
	 * Write alt to the canonical meta and record a reversible history row.
	 *
	 * @return array{history_id:int}
	 */
	public static function set_alt( int $id, string $alt, string $job_id, int $user_id ): array {
		global $wpdb;
		$before = (string) get_post_meta( $id, self::ALT_META, true );
		update_post_meta( $id, self::ALT_META, $alt );

		$store = new History_Store( $wpdb );
		$store->insert(
			array(
				'post_id'      => $id,                 // attachment ID lives in post_id (schema NOT NULL)
				'target_type'  => 'attachment_alt',
				'target_key'   => (string) $id,
				'job_id'       => $job_id,
				'field'        => 'alt',
				'before_value' => $before,
				'after_value'  => $alt,
				'status'       => 'applied',
				'reason'       => null,
				'user_id'      => $user_id,
			)
		);
		return array( 'history_id' => (int) $wpdb->insert_id );
	}

	/** Resolve the file path of the preferred (downscaled) size, falling back to full. */
	private static function downscaled_path( int $id ): ?string {
		$full = get_attached_file( $id );
		if ( ! is_string( $full ) || $full === '' ) {
			return null;
		}
		$meta = wp_get_attachment_metadata( $id );
		if ( is_array( $meta ) && ! empty( $meta['sizes'][ self::PREFERRED_SIZE ]['file'] ) ) {
			return dirname( $full ) . '/' . $meta['sizes'][ self::PREFERRED_SIZE ]['file'];
		}
		return $full;
	}

	/** Best-effort surrounding context: the attachment's own title plus the parent post title if attached. */
	private static function context_for( int $id ): string {
		$parts = array();
		$title = get_the_title( $id );
		if ( $title !== '' ) {
			$parts[] = $title;
		}
		$parent = (int) wp_get_post_parent_id( $id );
		if ( $parent > 0 ) {
			$ptitle = get_the_title( $parent );
			if ( $ptitle !== '' ) {
				$parts[] = $ptitle;
			}
		}
		return implode( ' — ', $parts );
	}
}
