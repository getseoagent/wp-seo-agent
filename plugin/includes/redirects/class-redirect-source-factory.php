<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-redirect-source.php';
require_once __DIR__ . '/class-redirection-source.php';
require_once __DIR__ . '/class-rank-math-redirect-source.php';
require_once __DIR__ . '/class-aioseo-redirect-source.php';
require_once __DIR__ . '/class-htaccess-redirect-source.php';

final class Redirect_Source_Factory {

	private const TABLE_BY_SOURCE = array(
		'redirection' => 'redirection_items',
		'rankmath'    => 'rank_math_redirections',
		'aioseo'      => 'aioseo_redirects',
	);

	/**
	 * Return the list of detected redirect sources, in stable order.
	 *
	 * @param \Closure(string): bool|null $table_exists_fn    defaults to wpdb-based table-exists
	 * @param \Closure(): bool|null       $htaccess_exists_fn defaults to is_readable(ABSPATH/.htaccess)
	 * @return list<string>
	 */
	public static function detect(
		?\Closure $table_exists_fn = null,
		?\Closure $htaccess_exists_fn = null
	): array {
		$table_exists_fn    ??= static function ( string $unprefixed ): bool {
			global $wpdb;
			if ( ! $wpdb ) {
				return false;
			}
			$full = $wpdb->prefix . $unprefixed;
			return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) ) === $full;
		};
		$htaccess_exists_fn ??= static function (): bool {
			return defined( 'ABSPATH' ) && is_readable( ABSPATH . '.htaccess' );
		};

		$out = array();
		foreach ( self::TABLE_BY_SOURCE as $name => $table ) {
			if ( $table_exists_fn( $table ) ) {
				$out[] = $name;
			}
		}
		if ( $htaccess_exists_fn() ) {
			$out[] = 'htaccess';
		}
		return $out;
	}

	public static function make( string $name ): Redirect_Source {
		return match ( $name ) {
			'redirection' => new Redirection_Source(),
			'rankmath'    => new Rank_Math_Redirect_Source(),
			'aioseo'      => new AIOSEO_Redirect_Source(),
			'htaccess'    => new Htaccess_Redirect_Source(),
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- internal developer exception message, not output rendered to the user.
			default       => throw new \InvalidArgumentException( sprintf( 'Unknown redirect source: %s', $name ) ),
		};
	}

	/**
	 * @param list<string> $names
	 * @return list<Redirect_Source>
	 */
	public static function make_all( array $names ): array {
		return array_map( static fn ( string $n ): Redirect_Source => self::make( $n ), $names );
	}
}
