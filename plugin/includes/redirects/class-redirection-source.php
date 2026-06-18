<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-redirect-source.php';
require_once __DIR__ . '/class-redirect-rule.php';

/**
 * Redirect source backed by the Redirection plugin's `{prefix}redirection_items` table.
 *
 * Only rows with `regex = 0` are imported; regex patterns (e.g. `^/old/(.+)$`) are
 * silently skipped because the graph builder cannot reason about non-literal paths.
 * Symmetric to Rank_Math_Redirect_Source (`comparison === 'exact'`) and
 * Aioseo_Redirect_Source (`match_type === 'exact'`).
 */
final class Redirection_Source implements Redirect_Source {

	private const TABLE = 'redirection_items';

	private ?bool $available_cache = null;

	/**
	 * @param \Closure(): bool|null      $table_exists_fn  defaults to wpdb-based check
	 * @param \Closure(): list<object>|null $get_rows_fn   defaults to wpdb->get_results
	 */
	public function __construct(
		private ?\Closure $table_exists_fn = null,
		private ?\Closure $get_rows_fn = null
	) {
		$this->table_exists_fn ??= static function (): bool {
			global $wpdb;
			if ( ! $wpdb ) {
				return false; }
			$full = $wpdb->prefix . self::TABLE;
			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) ) === $full;
		};
		$this->get_rows_fn     ??= static function (): array {
			global $wpdb;
			if ( ! $wpdb ) {
				return array(); }
			$full = $wpdb->prefix . self::TABLE;
			// Table name is an identifier — identifiers cannot be parameterized via prepare().
			$sql = 'SELECT id, url, action_data, action_code, status FROM `' . esc_sql( $full ) . '` WHERE regex = 0';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
			$rows = $wpdb->get_results( $sql );
			return is_array( $rows ) ? $rows : array();
		};
	}

	public function name(): string {
		return 'redirection';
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
			// Defense-in-depth: SQL already gates on `regex = 0`, but if the
			// row carries an explicit `regex` flag, honor it here too.
			if ( isset( $row->regex ) && (int) $row->regex !== 0 ) {
				continue;
			}
			$decoded = json_decode( (string) $row->action_data, true );
			if ( ! is_array( $decoded ) || ! isset( $decoded['url'] ) ) {
				continue;
			}
			$out[] = new Redirect_Rule(
				source_url:    Redirect_Rule::normalize_url( (string) $row->url ),
				target_url:    (string) $decoded['url'],
				status_code:   (int) $row->action_code,
				plugin_source: 'redirection',
				raw_row_id:    (int) $row->id,
				enabled:       ( (string) $row->status ) === 'enabled'
			);
		}
		return $out;
	}
}
