<?php
declare(strict_types=1);

namespace SeoAgent\Links;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Immutable per-link audit issue. Emitted by Link_Auditor; consumed by
 * Link_Repair_Applier (chain_url only) and the React LinkAuditCard.
 *
 * `classification` is one of: chain_url, broken_internal, broken_external, unprobed
 * (validated at construction; see VALID_CLASSIFICATIONS):
 *  - chain_url       : URL is a Redirect_Graph source with non-self terminal whose terminal_status is 2xx (repair-able)
 *  - broken_internal : same host AND (original_status >= 400) OR (graph source whose terminal_status is not 2xx)
 *  - broken_external : different host AND (original_status >= 400 OR original_status == 0 after retry)
 *  - unprobed        : probe-cap hit before status was learned
 *
 * The 2xx-terminal invariant for chain_url is enforced upstream by Link_Classifier — this DTO
 * does not re-check it. `is_repair_able()` returns true whenever (classification === 'chain_url'
 * && terminal_url !== null), trusting the classifier's filter. Bypassing the classifier and
 * constructing a chain_url Link_Issue directly with a non-2xx terminal_status is a contract
 * violation at the call site, not here.
 */
final readonly class Link_Issue {

	private const VALID_CLASSIFICATIONS = array(
		'chain_url',
		'broken_internal',
		'broken_external',
		'unprobed',
	);

	public function __construct(
		public int $post_id,
		public string $post_title,
		public string $original_url,
		public string $classification,
		public ?string $terminal_url,
		public ?int $original_status,
		public ?int $terminal_status,
		public string $link_text,
	) {
		if ( ! in_array( $classification, self::VALID_CLASSIFICATIONS, true ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- developer-facing message.
			throw new \InvalidArgumentException( sprintf( 'invalid classification: %s', $classification ) );
		}
	}

	public function is_repair_able(): bool {
		return 'chain_url' === $this->classification && null !== $this->terminal_url;
	}

	/**
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'post_id'         => $this->post_id,
			'post_title'      => $this->post_title,
			'original_url'    => $this->original_url,
			'issue_type'      => $this->classification,
			'terminal_url'    => $this->terminal_url,
			'original_status' => $this->original_status,
			'terminal_status' => $this->terminal_status,
			'link_text'       => $this->link_text,
			'repair_able'     => $this->is_repair_able(),
		);
	}
}
