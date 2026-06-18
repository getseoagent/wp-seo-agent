<?php
declare(strict_types=1);

namespace SeoAgent\Redirects;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/interface-redirect-source.php';
require_once __DIR__ . '/class-redirect-graph.php';

/**
 * Orchestrates Redirect_Graph assembly from a heterogeneous list of sources.
 *
 * Sources that report `is_available() === false` are skipped without calling
 * `rules()` — relevant when a plugin is installed but not active, so we don't
 * pay the cost of a query against a table that won't be there.
 *
 * Block 4's REST controller will inject this builder via DI; tests can pass
 * any list of fakes implementing Redirect_Source.
 */
final class Redirect_Graph_Builder {

	/**
	 * @param list<Redirect_Source> $sources
	 */
	public function __construct(
		private readonly array $sources
	) {}

	public function build(): Redirect_Graph {
		$rules = array();
		foreach ( $this->sources as $source ) {
			if ( ! $source->is_available() ) {
				continue;
			}
			foreach ( $source->rules() as $rule ) {
				$rules[] = $rule;
			}
		}
		return new Redirect_Graph( $rules );
	}
}
