<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-redirect-source.php';
require_once __DIR__ . '/class-redirect-rule.php';

/**
 * Redirect source that parses static `Redirect` directives from ABSPATH/.htaccess.
 *
 * Grammar accepted:
 *   Redirect [code] /from /to-or-absolute-url
 *
 * `code` is optional and defaults to 302 (Apache default).
 * Numeric codes (301, 302, 303, 307, 308) and keywords (permanent → 301,
 * temp → 302, seeother → 303) are supported. Unknown keywords are skipped.
 *
 * Skipped:
 * - `RedirectMatch` (regex-based, cannot produce literal paths)
 * - `RewriteRule` (mod_rewrite, regex-based)
 * - Comment lines (starting with `#`)
 *
 * No `<IfModule>` awareness — every matching line is parsed regardless of
 * conditional guards. This is a documented v1 limitation.
 */
final class Htaccess_Redirect_Source implements Redirect_Source {

	private ?bool $available_cache = null;

	private const KEYWORD_CODES = array(
		'permanent' => 301,
		'temp'      => 302,
		'seeother'  => 303,
	);

	/**
	 * @param \Closure(): ?string|null $read_fn  Returns .htaccess contents or null if unreadable.
	 */
	public function __construct(
		private ?\Closure $read_fn = null
	) {
		$this->read_fn ??= static function (): ?string {
			if ( ! defined( 'ABSPATH' ) ) {
				return null;
			}
			$path = ABSPATH . '.htaccess';
			if ( ! is_readable( $path ) ) {
				return null;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local file inside the WP install root; WP_Filesystem is overkill for a read-only audit
			$contents = file_get_contents( $path );
			return $contents === false ? null : $contents;
		};
	}

	public function name(): string {
		return 'htaccess';
	}

	public function is_available(): bool {
		if ( $this->available_cache !== null ) {
			return $this->available_cache;
		}
		$this->available_cache = ( ( $this->read_fn )() !== null );
		return $this->available_cache;
	}

	/** @return list<Redirect_Rule> */
	public function rules(): array {
		$contents = ( $this->read_fn )();
		if ( $contents === null ) {
			return array();
		}
		$out = array();
		foreach ( preg_split( '/\R/', $contents ) ?: array() as $raw_line ) {
			$line = ltrim( $raw_line );
			if ( $line === '' || str_starts_with( $line, '#' ) ) {
				continue;
			}
			// Match `Redirect [code] /from /to-or-absolute` only.
			// `\b(?!Match)` excludes RedirectMatch while accepting Redirect.
			// RewriteRule is rejected by the leading `Redirect\b` anchor itself.
			if ( ! preg_match( '/^Redirect\b(?!Match)\s+(?:(\S+)\s+)?(\S+)\s+(\S+)\s*$/i', $line, $m ) ) {
				continue;
			}
			$code_token = $m[1];
			$from       = $m[2];
			$to         = $m[3];

			if ( $code_token === '' ) {
				$code = 302;
			} elseif ( is_numeric( $code_token ) ) {
				$code = (int) $code_token;
			} else {
				$key = strtolower( $code_token );
				if ( ! isset( self::KEYWORD_CODES[ $key ] ) ) {
					continue; // Unknown keyword — skip.
				}
				$code = self::KEYWORD_CODES[ $key ];
			}

			$out[] = new Redirect_Rule(
				source_url:    Redirect_Rule::normalize_url( $from ),
				target_url:    $to,
				status_code:   $code,
				plugin_source: 'htaccess',
				raw_row_id:    null,
				enabled:       true
			);
		}
		return $out;
	}
}
