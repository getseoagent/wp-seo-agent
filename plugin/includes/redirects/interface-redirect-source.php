<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Contract for a source of redirect rules (plugin table or static file).
 */
interface Redirect_Source {

	/**
	 * Stable identifier — used as `plugin_source` on emitted Redirect_Rule
	 * entries and for conflict reporting. Values: 'redirection', 'rankmath',
	 * 'aioseo', 'htaccess'.
	 */
	public function name(): string;

	/**
	 * Is this source actually present on the site? Plugin sources check
	 * table existence; htaccess checks file readability.
	 */
	public function is_available(): bool;

	/**
	 * @return list<Redirect_Rule>
	 */
	public function rules(): array;
}
