<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-redirect-source.php';
require_once __DIR__ . '/class-redirect-rule.php';

/**
 * Redirect source backed by Rank Math's `{prefix}rank_math_redirections` table.
 *
 * One row can carry multiple source URLs via the `sources` column (PHP-serialized
 * array of `{pattern, comparison}` objects). Only `comparison === 'exact'` entries
 * are imported; regex / contains / start / end patterns are silently skipped because
 * the graph builder cannot reason about non-literal paths.
 */
final class Rank_Math_Redirect_Source implements Redirect_Source {

	private const TABLE = 'rank_math_redirections';

	private ?bool $available_cache = null;

	/**
	 * @param \Closure(): bool|null         $table_exists_fn  defaults to wpdb-based check
	 * @param \Closure(): list<object>|null $get_rows_fn      defaults to wpdb->get_results
	 */
	public function __construct(
		private ?\Closure $table_exists_fn = null,
		private ?\Closure $get_rows_fn = null
	) {
		$this->table_exists_fn ??= static function (): bool {
			global $wpdb;
			if ( ! $wpdb ) {
				return false;
			}
			$full = $wpdb->prefix . self::TABLE;
			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) ) === $full;
		};
		$this->get_rows_fn     ??= static function (): array {
			global $wpdb;
			if ( ! $wpdb ) {
				return array();
			}
			$full = $wpdb->prefix . self::TABLE;
			// Table name is an identifier — identifiers cannot be parameterized via prepare().
			$sql = 'SELECT id, sources, url_to, header_code, status FROM `' . esc_sql( $full ) . '`';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $sql );
			return is_array( $rows ) ? $rows : array();
		};
	}

	public function name(): string {
		return 'rankmath';
	}

	public function is_available(): bool {
		if ( $this->available_cache !== null ) {
			return $this->available_cache;
		}
		$this->available_cache = (bool) ( $this->table_exists_fn )();
		return $this->available_cache;
	}

	public function rules(): array {
		if ( ! $this->is_available() ) {
			return array();
		}
		$out = array();
		foreach ( ( $this->get_rows_fn )() as $row ) {
			// RankMath serializes the sources array with PHP serialize().
			// `allowed_classes: false` blocks PHP object injection via unserialize.
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- no alternative; guarded via allowed_classes
			$decoded = @unserialize( (string) $row->sources, array( 'allowed_classes' => false ) );
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			$enabled = ( (string) $row->status ) === 'active';
			foreach ( $decoded as $entry ) {
				if (
					! is_array( $entry )
					|| ! isset( $entry['pattern'], $entry['comparison'] )
					|| $entry['comparison'] !== 'exact'
				) {
					continue;
				}
				$out[] = new Redirect_Rule(
					source_url:    Redirect_Rule::normalize_url( (string) $entry['pattern'] ),
					target_url:    (string) $row->url_to,
					status_code:   (int) $row->header_code,
					plugin_source: 'rankmath',
					raw_row_id:    (int) $row->id,
					enabled:       $enabled
				);
			}
		}
		return $out;
	}
}
