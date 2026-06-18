<?php
declare(strict_types=1);

namespace SeoAgent\Speed;

use SeoAgent\History_Store;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content-plane image speed fixes (plan-28): rewrites <img> tags inside
 * wp_posts.post_content for img_dim / img_lazy / img_picture_webp.
 *
 * Parsing is an anchored per-tag regex (NOT whole-document parsing) plus
 * closure-DI — the same risk profile and test strategy as Links\Post_Content_Sink.
 * Replacements are applied back-to-front by byte offset so earlier offsets
 * stay valid. Idempotent: a second run finds zero candidates.
 *
 * ## Known v1 parsing limits (review 2026-06-11)
 * - imgs inside HTML comments or <script> blocks are matched (harmless for lazy;
 *   a commented-out first img can absorb the LCP exclusion — accepted v1 limit).
 * - Unquoted attribute values are not read by attr(); Tasks 2–3 will mis-skip
 *   unquoted-src imgs as no_src — acceptable, they receive an honest skip.
 */
final class Image_Fixes_Writer {

	/** Matches one opening <img …> or <img … /> tag. */
	private const IMG_PATTERN = '/<img\b[^>]*\/?>/i';

	private const FIX_ORDER = array( 'img_dim', 'img_lazy', 'img_picture_webp' );

	/**
	 * @param \Closure(int): ?object               $get_post
	 * @param \Closure(array): int                 $update_post  (array $args): int — post ID on success, 0 on failure
	 * @param \Closure(string): ?array{int,int}    $resolve_attachment_dims  src URL → [width,height] or null
	 * @param \Closure(string): ?string            $webp_sibling src URL → webp URL when the sibling FILE exists, else null
	 * @param \Closure(): bool                     $webp_delivery_active true when an optimizer already serves WebP
	 * @param \Closure(string): string             $esc_url      sanitise a URL before injecting into HTML attributes
	 */
	public function __construct(
		private readonly \Closure $get_post,
		private readonly \Closure $update_post,
		private readonly \Closure $resolve_attachment_dims,
		private readonly \Closure $webp_sibling,
		private readonly \Closure $webp_delivery_active,
		private readonly \Closure $esc_url,
	) {}

	/**
	 * Compute (but do not persist) the edits for one post. Pure planning makes
	 * the per-fix logic unit-testable without touching apply/history.
	 *
	 * Passes run in fixed order; each pass re-scans the content as edited by
	 * earlier passes so a tag changed by img_dim is still seen by img_lazy.
	 * The fully-edited final string is returned as `content` so that
	 * apply_to_posts() can persist it directly — no second strpos pass that
	 * would mis-target duplicate identical tags (e.g. repeated logos).
	 *
	 * @param array<int,string> $fixes subset of FIX_ORDER, any order
	 * @return array{
	 *   content: string,
	 *   edits: array<int,array{fix:string,before:string,after:string}>,
	 *   skipped: array<int,array{fix:string,reason:string,src?:string}>
	 * }
	 */
	public function plan_post_edits( int $post_id, array $fixes ): array {
		$post = ( $this->get_post )( $post_id );
		if ( null === $post ) {
			return array(
				'content' => '',
				'edits'   => array(),
				'skipped' => array(
					array(
						'fix'    => implode( ',', $fixes ),
						'reason' => 'post_not_found',
					),
				),
			);
		}

		$content = (string) $post->post_content;
		$edits   = array();
		$skipped = array();

		// Passes run in fixed order; each pass re-scans the content as edited
		// by earlier passes so a tag changed by img_dim is still seen by img_lazy.
		foreach ( self::FIX_ORDER as $fix ) {
			if ( ! in_array( $fix, $fixes, true ) ) {
				continue;
			}
			$pass    = $this->plan_pass( $content, $fix );
			$content = $pass['content'];
			$edits   = array_merge( $edits, $pass['edits'] );
			$skipped = array_merge( $skipped, $pass['skipped'] );
		}

		return array(
			'content' => $content,
			'edits'   => $edits,
			'skipped' => $skipped,
		);
	}

	/**
	 * Plan + persist edits for a batch of posts. One wp_update_post per changed
	 * post; one history row per changed image; per-post failures never abort
	 * the batch.
	 *
	 * @param array<int,int>    $post_ids
	 * @param array<int,string> $fixes
	 * @return array{
	 *   posts: array<int,array{post_id:int, applied:array<int,array{fix:string,history_id:int}>, skipped:array<int,array{fix:string,reason:string,src?:string}>, error?:string}>,
	 *   history_ids: int[]
	 * }
	 */
	public function apply_to_posts( array $post_ids, array $fixes, int $user_id, string $job_id ): array {
		global $wpdb;
		$history = new History_Store( $wpdb );

		$posts       = array();
		$history_ids = array();

		foreach ( $post_ids as $post_id ) {
			$post_id = (int) $post_id;
			$plan    = $this->plan_post_edits( $post_id, $fixes );
			$result  = array(
				'post_id' => $post_id,
				'applied' => array(),
				'skipped' => $plan['skipped'],
			);

			if ( array() === $plan['edits'] ) {
				$posts[] = $result;
				continue;
			}

			// plan_post_edits() already built and held the fully-edited content
			// via back-to-front offset replacements inside each pass. Use it
			// directly — re-applying edits via strpos would mis-target duplicate
			// identical tags (e.g. repeated logos, gallery thumbs) and could
			// lazify the LCP image.
			$content = $plan['content'];

			$updated = ( $this->update_post )(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			);
			if ( 0 === $updated ) {
				$result['error'] = 'update_failed';
				$posts[]         = $result;
				continue;
			}

			// Collapse multi-pass edits on the same image into one record
			// (original → final) so a single revert restores the whole tag.
			// Chained by exact fragment match: a later pass's `before` equals an
			// earlier pass's `after` for the same image.
			// Accepted pathological edge: a pre-existing tag byte-identical to
			// another image's intermediate edited state would chain-merge wrongly;
			// requires content already matching our exact output — accepted.
			$records = array();
			foreach ( $plan['edits'] as $edit ) {
				$chained = false;
				foreach ( $records as &$r ) {
					if ( $r['after'] === $edit['before'] ) {
						$r['after']   = $edit['after'];
						$r['fixes'][] = $edit['fix'];
						$chained      = true;
						break;
					}
				}
				unset( $r );
				if ( ! $chained ) {
					$records[] = array(
						'before' => $edit['before'],
						'after'  => $edit['after'],
						'fixes'  => array( $edit['fix'] ),
					);
				}
			}

			foreach ( $records as $record ) {
				$history->insert(
					array(
						'post_id'      => $post_id,
						'target_type'  => 'post_image',
						'target_key'   => $post_id . ':' . md5( $record['before'] ),
						'job_id'       => $job_id,
						'field'        => 'speed:' . implode( '+', $record['fixes'] ),
						'before_value' => $record['before'],
						'after_value'  => $record['after'],
						'status'       => 'applied',
						'reason'       => null,
						'user_id'      => $user_id,
					)
				);
				$hid                 = (int) $wpdb->insert_id;
				$history_ids[]       = $hid;
				$result['applied'][] = array(
					'fix'        => implode( '+', $record['fixes'] ),
					'history_id' => $hid,
				);
			}

			$posts[] = $result;
		}

		return array(
			'posts'       => $posts,
			'history_ids' => $history_ids,
		);
	}

	/**
	 * One fix-type pass over the content.
	 *
	 * @return array{content:string, edits:array<int,array{fix:string,before:string,after:string}>, skipped:array<int,array{fix:string,reason:string,src?:string}>}
	 */
	private function plan_pass( string $content, string $fix ): array {
		if ( ! preg_match_all( self::IMG_PATTERN, $content, $m, PREG_OFFSET_CAPTURE ) ) {
			return array(
				'content' => $content,
				'edits'   => array(),
				'skipped' => array(),
			);
		}

		$edits   = array();
		$skipped = array();
		$repl    = array(); // tuples of byte-offset, byte-length, replacement string

		foreach ( $m[0] as $index => $hit ) {
			list( $tag, $offset ) = $hit;

			// Guard: IMG_PATTERN stops at the first '>' which may sit inside a
			// quoted attribute value (e.g. alt="a > b"). An odd quote count means
			// the match is truncated — editing it would corrupt post_content.
			if ( ! self::is_parseable( $tag ) ) {
				$entry = array(
					'fix'    => $fix,
					'reason' => 'unparseable_tag',
				);
				$src   = self::attr( $tag, 'src' );
				if ( null !== $src ) {
					$entry['src'] = $src;
				}
				$skipped[] = $entry;
				continue;
			}

			$decision = $this->decide( $tag, $fix, 0 === $index, $content, (int) $offset );
			if ( isset( $decision['after'] ) ) {
				$edits[] = array(
					'fix'    => $fix,
					'before' => $tag,
					'after'  => $decision['after'],
				);
				$repl[]  = array( (int) $offset, strlen( $tag ), $decision['after'] );
			} elseif ( isset( $decision['reason'] ) ) {
				$entry = array(
					'fix'    => $fix,
					'reason' => $decision['reason'],
				);
				$src   = self::attr( $tag, 'src' );
				if ( null !== $src ) {
					$entry['src'] = $src;
				}
				$skipped[] = $entry;
			}
			// null decision (e.g. nothing to do, attr already fine) → silent.
		}

		// Apply back-to-front so earlier offsets stay valid.
		foreach ( array_reverse( $repl ) as $r ) {
			$content = substr_replace( $content, $r[2], $r[0], $r[1] );
		}

		return array(
			'content' => $content,
			'edits'   => $edits,
			'skipped' => $skipped,
		);
	}

	/**
	 * Per-tag decision for one fix.
	 *
	 * @return array{after?:string, reason?:string}|null null → silently not a candidate
	 */
	private function decide( string $tag, string $fix, bool $is_first, string $content, int $offset ): ?array {
		switch ( $fix ) {
			case 'img_lazy':
				if ( $is_first ) {
					return array( 'reason' => 'first_image_lcp_protection' );
				}
				if ( self::has_attr( $tag, 'loading' ) ) {
					return array( 'reason' => 'has_loading_attr' );
				}
				$add = ' loading="lazy"';
				if ( ! self::has_attr( $tag, 'decoding' ) ) {
					$add .= ' decoding="async"';
				}
				return array( 'after' => self::inject_attrs( $tag, $add ) );

			case 'img_dim':
				$has_w = self::has_attr( $tag, 'width' );
				$has_h = self::has_attr( $tag, 'height' );
				if ( $has_w && $has_h ) {
					return null; // already sized — not a candidate.
				}
				if ( $has_w || $has_h ) {
					return array( 'reason' => 'partial_dimensions' );
				}
				$src = self::attr( $tag, 'src' );
				if ( null === $src || '' === $src ) {
					return array( 'reason' => 'no_src' );
				}
				$dims = self::dims_from_filename( $src ) ?? ( $this->resolve_attachment_dims )( $src );
				if ( null === $dims ) {
					return array( 'reason' => 'unresolvable_dimensions' );
				}
				return array(
					'after' => self::inject_attrs( $tag, sprintf( ' width="%d" height="%d"', $dims[0], $dims[1] ) ),
				);

			case 'img_picture_webp':
				if ( ( $this->webp_delivery_active )() ) {
					return array( 'reason' => 'optimizer_webp_delivery_active' );
				}
				if ( self::inside_picture( $content, $offset ) ) {
					return array( 'reason' => 'already_in_picture' );
				}
				$src = self::attr( $tag, 'src' );
				if ( null === $src || '' === $src ) {
					return array( 'reason' => 'no_src' );
				}
				$webp = ( $this->webp_sibling )( $src );
				if ( null === $webp ) {
					return array( 'reason' => 'no_webp_sibling' );
				}
				// Build the <source> srcset — responsive if the img has its own srcset.
				$img_srcset = self::attr( $tag, 'srcset' );
				if ( null !== $img_srcset && '' !== $img_srcset ) {
					// Parse "url descriptor, url descriptor, …" — split on commas that
					// separate candidates (simple split is safe: real URLs don't contain
					// unencoded commas inside a srcset value).
					$candidates   = array_map( 'trim', explode( ',', $img_srcset ) );
					$source_parts = array();
					foreach ( $candidates as $candidate ) {
						if ( '' === $candidate ) {
							continue;
						}
						// Split into URL + optional descriptor (e.g. "300w", "2x").
						$pieces    = preg_split( '/\s+/', $candidate, 2 );
						$cand_url  = $pieces[0] ?? '';
						$cand_desc = isset( $pieces[1] ) ? $pieces[1] : '';
						if ( '' === $cand_url ) {
							continue;
						}
						$cand_webp = ( $this->webp_sibling )( $cand_url );
						if ( null === $cand_webp ) {
							continue; // drop candidate without a sibling
						}
						$escaped        = ( $this->esc_url )( $cand_webp );
						$source_parts[] = '' !== $cand_desc
							? $escaped . ' ' . $cand_desc
							: $escaped;
					}
					if ( ! empty( $source_parts ) ) {
						$source_srcset = implode( ', ', $source_parts );
					} else {
						// No candidate had a sibling — fall back to src-derived single.
						$source_srcset = ( $this->esc_url )( $webp );
					}
					// Copy sizes onto the <source> when present (required for w descriptors).
					$sizes_attr = self::attr( $tag, 'sizes' );
					$sizes_part = ( null !== $sizes_attr && '' !== $sizes_attr )
						? ' sizes="' . $sizes_attr . '"'
						: '';
					return array(
						'after' => '<picture><source type="image/webp" srcset="' . $source_srcset . '"' . $sizes_part . '>' . $tag . '</picture>',
					);
				}
				// No img srcset — single candidate from src.
				return array(
					'after' => '<picture><source type="image/webp" srcset="' . ( $this->esc_url )( $webp ) . '">' . $tag . '</picture>',
				);

			default:
				return null;
		}
	}

	/** @return ?array{int,int} dims parsed from a WP resized-variant filename `-WxH.ext` */
	private static function dims_from_filename( string $src ): ?array {
		if ( str_starts_with( $src, 'data:' ) ) {
			return null;
		}
		if ( preg_match( '/-(\d+)x(\d+)\.(?:jpe?g|png|gif|webp)(?:\?.*)?$/i', $src, $m ) ) {
			$w = (int) $m[1];
			$h = (int) $m[2];
			if ( $w > 0 && $h > 0 ) {
				return array( $w, $h );
			}
		}
		return null;
	}

	private static function has_attr( string $tag, string $name ): bool {
		return 1 === preg_match( '/\b' . preg_quote( $name, '/' ) . '\s*=/i', $tag );
	}

	/** @return ?string raw attribute value */
	private static function attr( string $tag, string $name ): ?string {
		if ( preg_match( '/\b' . preg_quote( $name, '/' ) . '\s*=\s*(["\'])(.*?)\1/is', $tag, $m ) ) {
			return $m[2];
		}
		return null;
	}

	/** Insert attributes before the closing `>` / `/>` of an img tag. */
	private static function inject_attrs( string $tag, string $attrs ): string {
		if ( str_ends_with( $tag, '/>' ) ) {
			return rtrim( substr( $tag, 0, -2 ) ) . $attrs . ' />';
		}
		return rtrim( substr( $tag, 0, -1 ) ) . $attrs . '>';
	}

	/** True when the tag at $offset is inside an unclosed <picture> element. */
	private static function inside_picture( string $content, int $offset ): bool {
		$before = substr( $content, 0, $offset );
		$opens  = preg_match_all( '/<picture[\s>]/i', $before );
		$closes = substr_count( strtolower( $before ), '</picture' );
		return $opens > $closes;
	}

	/**
	 * A truncated match (IMG_PATTERN stops at the first '>', which may sit
	 * inside a quoted attribute value) ends with an UNCLOSED quote. A complete
	 * tag may legitimately contain the other quote character inside a quoted
	 * value (e.g. alt="it's fine") — global parity would false-positive there,
	 * so track quote state instead.
	 */
	private static function is_parseable( string $tag ): bool {
		$in  = null;
		$len = strlen( $tag );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $tag[ $i ];
			if ( null === $in ) {
				if ( '"' === $c || "'" === $c ) {
					$in = $c;
				}
			} elseif ( $c === $in ) {
				$in = null;
			}
		}
		return null === $in;
	}
}
