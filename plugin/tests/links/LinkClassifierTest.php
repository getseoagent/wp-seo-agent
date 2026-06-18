<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Links\Link_Classifier;
use SeoAgent\Redirects\Redirect_Graph;
use SeoAgent\Redirects\Redirect_Rule;

final class LinkClassifierTest extends TestCase {

	private function classifier( string $site_url = 'https://example.com' ): Link_Classifier {
		return new Link_Classifier(
			site_url: static fn (): string => $site_url,
		);
	}

	private function graph( array $rules ): Redirect_Graph {
		$objs = array();
		foreach ( $rules as $row ) {
			$objs[] = new Redirect_Rule(
				source_url:  $row[0],
				target_url:  $row[1],
				status_code: 301,
				plugin_source: 'redirection',
				raw_row_id:  null,
				enabled:     true,
			);
		}
		return new Redirect_Graph( $objs );
	}

	public function test_chain_url_when_graph_redirects_to_2xx_terminal(): void {
		$result = $this->classifier()->classify(
			url:             'https://example.com/old',
			original_status: 301,
			terminal_status: 200,
			graph:           $this->graph( array( array( 'https://example.com/old', 'https://example.com/new' ) ) ),
		);
		$this->assertSame( 'chain_url', $result['classification'] );
		$this->assertSame( 'https://example.com/new', $result['terminal_url'] );
	}

	public function test_broken_internal_when_404_same_host(): void {
		$result = $this->classifier()->classify(
			url:             'https://example.com/missing',
			original_status: 404,
			terminal_status: null,
			graph:           $this->graph( array() ),
		);
		$this->assertSame( 'broken_internal', $result['classification'] );
		$this->assertNull( $result['terminal_url'] );
	}

	public function test_broken_internal_when_graph_terminal_is_non_2xx(): void {
		$result = $this->classifier()->classify(
			url:             'https://example.com/redirected',
			original_status: 301,
			terminal_status: 404,
			graph:           $this->graph( array( array( 'https://example.com/redirected', 'https://example.com/missing-target' ) ) ),
		);
		$this->assertSame( 'broken_internal', $result['classification'] );
	}

	public function test_broken_external_when_500_different_host(): void {
		$result = $this->classifier()->classify(
			url:             'https://other.example/x',
			original_status: 500,
			terminal_status: null,
			graph:           $this->graph( array() ),
		);
		$this->assertSame( 'broken_external', $result['classification'] );
	}

	public function test_unprobed_when_original_status_null(): void {
		$result = $this->classifier()->classify(
			url:             'https://example.com/unknown',
			original_status: null,
			terminal_status: null,
			graph:           $this->graph( array() ),
		);
		$this->assertSame( 'unprobed', $result['classification'] );
	}

	public function test_precedence_chain_url_wins_over_broken(): void {
		$result = $this->classifier()->classify(
			url:             'https://example.com/old',
			original_status: 404,
			terminal_status: 200,
			graph:           $this->graph( array( array( 'https://example.com/old', 'https://example.com/new' ) ) ),
		);
		$this->assertSame( 'chain_url', $result['classification'] );
	}

	public function test_status_zero_network_fail_treated_as_broken_external_conservative(): void {
		$result = $this->classifier()->classify(
			url:             'https://example.com/x',
			original_status: 0,
			terminal_status: null,
			graph:           $this->graph( array() ),
		);
		$this->assertSame( 'broken_external', $result['classification'] );
	}

	public function test_self_terminal_treated_as_not_a_chain(): void {
		$result = $this->classifier()->classify(
			url:             'https://example.com/self',
			original_status: 200,
			terminal_status: 200,
			graph:           $this->graph( array( array( 'https://example.com/self', 'https://example.com/self' ) ) ),
		);
		$this->assertSame( 'ok', $result['classification'] );
	}

	public function test_returns_ok_classification_when_no_issue(): void {
		$result = $this->classifier()->classify(
			url:             'https://example.com/healthy',
			original_status: 200,
			terminal_status: null,
			graph:           $this->graph( array() ),
		);
		$this->assertSame( 'ok', $result['classification'] );
	}
}
