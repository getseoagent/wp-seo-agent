<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-redirect-source.php';
require_once __DIR__ . '/class-redirect-rule.php';

/**
 * Redirect source backed by AIOSEO's `{prefix}aioseo_redirects` table.
 *
 * Only `match_type === 'exact'` rows are imported; pattern-based match types
 * (regex, contains, start, end, etc.) are silently dropped because the graph
 * builder cannot reason about non-literal paths. Soft-deleted rows (non-null /
 * non-empty `deleted_at`) are skipped. Disabled rows (enabled = 0) are kept
 * but carry `enabled: false` so callers can distinguish live vs. inactive rules.
 */
final class AIOSEO_Redirect_Source implements Redirect_Source {

	private const TABLE = 'aioseo_redirects';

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
			$sql = 'SELECT id, source_url, target_url, type, match_type, enabled, deleted_at FROM `' . esc_sql( $full ) . '`';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $sql );
			return is_array( $rows ) ? $rows : array();
		};
	}

	public function name(): string {
		return 'aioseo';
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
			// Skip soft-deleted rows.
			if ( ! empty( $row->deleted_at ) ) {
				continue;
			}
			// Only static (exact) matches.
			if ( ( (string) $row->match_type ) !== 'exact' ) {
				continue;
			}
			$out[] = new Redirect_Rule(
				source_url:    Redirect_Rule::normalize_url( (string) $row->source_url ),
				target_url:    (string) $row->target_url,
				status_code:   (int) $row->type,
				plugin_source: 'aioseo',
				raw_row_id:    (int) $row->id,
				enabled:       (int) $row->enabled === 1
			);
		}
		return $out;
	}
}
