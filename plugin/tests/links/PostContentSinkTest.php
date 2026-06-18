<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Links\Post_Content_Sink;
use SeoAgent\Redirects\Redirect_Rule;

final class PostContentSinkTest extends TestCase {

	/**
	 * @param array<int, object>          $posts          ID → object
	 * @param array<int, string>          &$updated_content captured by closure on update
	 * @param bool                        $update_succeeds make wp_update_post stub return success
	 * @param string                      $site_url        base site URL for relative-href resolution
	 */
	private function build_sink(
		array $posts,
		array &$updated_content,
		bool $update_succeeds = true,
		string $site_url = 'https://example.com',
	): Post_Content_Sink {
		$get_post = static function ( int $id ) use ( $posts ): ?object {
			return $posts[ $id ] ?? null;
		};
		$update_post = static function ( array $args ) use ( &$updated_content, $update_succeeds ): int {
			$updated_content[ (int) $args['ID'] ] = (string) $args['post_content'];
			return $update_succeeds ? (int) $args['ID'] : 0;
		};
		$esc_url = static fn ( string $u ): string => $u;  // identity for tests

		// Same closures production wires — exercise the REAL normalizer.
		return new Post_Content_Sink(
			get_post:      $get_post,
			update_post:   $update_post,
			esc_url:       $esc_url,
			site_url:      static fn (): string => $site_url,
			normalize_url: static fn ( string $u ): string => Redirect_Rule::normalize_url( $u ),
		);
	}

	public function test_replaces_single_occurrence(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 47 => (object) array( 'ID' => 47, 'post_content' => '<a href="https://old/">x</a>' ) ),
			updated_content: $captured,
		);
		$ok = $sink->replace_link( 47, 'https://old/', 'https://new/' );
		$this->assertTrue( $ok );
		$this->assertSame( '<a href="https://new/">x</a>', $captured[47] );
	}

	public function test_replaces_all_occurrences_in_same_post(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="https://o/">a</a> and <a href="https://o/">b</a>' ) ),
			updated_content: $captured,
		);
		$sink->replace_link( 1, 'https://o/', 'https://n/' );
		$this->assertSame( '<a href="https://n/">a</a> and <a href="https://n/">b</a>', $captured[1] );
	}

	public function test_preserves_other_attributes(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a class="btn" href="https://o/" rel="nofollow" target="_blank">x</a>' ) ),
			updated_content: $captured,
		);
		$sink->replace_link( 1, 'https://o/', 'https://n/' );
		$this->assertStringContainsString( 'class="btn"', $captured[1] );
		$this->assertStringContainsString( 'rel="nofollow"', $captured[1] );
		$this->assertStringContainsString( 'target="_blank"', $captured[1] );
		$this->assertStringContainsString( 'href="https://n/"', $captured[1] );
	}

	public function test_mixed_quotes_single_quote_href_works(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => "<a href='https://o/'>x</a>" ) ),
			updated_content: $captured,
		);
		$this->assertTrue( $sink->replace_link( 1, 'https://o/', 'https://n/' ) );
		$this->assertStringContainsString( "href='https://n/'", $captured[1] );
	}

	public function test_url_with_regex_special_chars(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="https://o/?q=a.b+c">x</a>' ) ),
			updated_content: $captured,
		);
		$this->assertTrue( $sink->replace_link( 1, 'https://o/?q=a.b+c', 'https://n/' ) );
		$this->assertSame( '<a href="https://n/">x</a>', $captured[1] );
	}

	public function test_count_zero_link_absent_returns_false(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="https://other/">x</a>' ) ),
			updated_content: $captured,
		);
		$this->assertFalse( $sink->replace_link( 1, 'https://o/', 'https://n/' ) );
		$this->assertSame( array(), $captured );  // wp_update_post not called
	}

	public function test_post_not_found_returns_false(): void {
		$captured = array();
		$sink = $this->build_sink( posts: array(), updated_content: $captured );
		$this->assertFalse( $sink->replace_link( 999, 'https://o/', 'https://n/' ) );
	}

	public function test_esc_url_applied_to_new_url(): void {
		$captured = array();
		$esc_url_called = false;
		$sink = new Post_Content_Sink(
			get_post:      static fn ( int $id ): ?object => (object) array( 'ID' => $id, 'post_content' => '<a href="https://o/">x</a>' ),
			update_post:   static function ( array $args ) use ( &$captured ): int {
				$captured[ (int) $args['ID'] ] = (string) $args['post_content'];
				return (int) $args['ID'];
			},
			esc_url:       static function ( string $u ) use ( &$esc_url_called ): string {
				$esc_url_called = true;
				return $u . '?escaped=1';
			},
			site_url:      static fn (): string => 'https://example.com',
			normalize_url: static fn ( string $u ): string => Redirect_Rule::normalize_url( $u ),
		);
		$sink->replace_link( 1, 'https://o/', 'https://n/' );
		$this->assertTrue( $esc_url_called );
		$this->assertStringContainsString( 'href="https://n/?escaped=1"', $captured[1] );
	}

	public function test_wp_update_post_fail_returns_false(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="https://o/">x</a>' ) ),
			updated_content: $captured,
			update_succeeds: false,
		);
		$this->assertFalse( $sink->replace_link( 1, 'https://o/', 'https://n/' ) );
	}

	public function test_case_insensitive_href_attribute(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a HREF="https://o/">x</a>' ) ),
			updated_content: $captured,
		);
		$this->assertTrue( $sink->replace_link( 1, 'https://o/', 'https://n/' ) );
		$this->assertStringContainsString( 'https://n/', $captured[1] );
	}

	// --- Canonicalization: the issue URL is canonical, the content href is NOT ---

	public function test_replaces_trailing_slash_href_against_canonical_issue_url(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="https://example.com/page/">x</a>' ) ),
			updated_content: $captured,
		);
		// WP permalink default has a trailing slash; the audit stored the slash-stripped form.
		$this->assertTrue( $sink->replace_link( 1, 'https://example.com/page', 'https://example.com/new' ) );
		$this->assertSame( '<a href="https://example.com/new">x</a>', $captured[1] );
	}

	public function test_replaces_mixed_case_scheme_host_href(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="HTTPS://Example.com/x">x</a>' ) ),
			updated_content: $captured,
		);
		$this->assertTrue( $sink->replace_link( 1, 'https://example.com/x', 'https://example.com/y' ) );
		$this->assertSame( '<a href="https://example.com/y">x</a>', $captured[1] );
	}

	public function test_replaces_relative_href(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="/about">x</a>' ) ),
			updated_content: $captured,
			site_url: 'https://example.com',
		);
		$this->assertTrue( $sink->replace_link( 1, 'https://example.com/about', 'https://example.com/team' ) );
		$this->assertSame( '<a href="https://example.com/team">x</a>', $captured[1] );
	}

	public function test_replaces_protocol_relative_href(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="//cdn.example.com/p">x</a>' ) ),
			updated_content: $captured,
		);
		$this->assertTrue( $sink->replace_link( 1, 'https://cdn.example.com/p', 'https://cdn.example.com/q' ) );
		$this->assertSame( '<a href="https://cdn.example.com/q">x</a>', $captured[1] );
	}

	public function test_non_matching_href_left_untouched_returns_false(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="https://example.com/other">x</a>' ) ),
			updated_content: $captured,
		);
		$this->assertFalse( $sink->replace_link( 1, 'https://example.com/page', 'https://example.com/new' ) );
		$this->assertSame( array(), $captured );  // nothing written
	}

	public function test_only_matching_anchor_rewritten_among_many(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array(
				1 => (object) array(
					'ID'           => 1,
					'post_content' => '<a href="https://example.com/keep">k</a> <a href="https://example.com/page/">p</a>',
				),
			),
			updated_content: $captured,
		);
		$this->assertTrue( $sink->replace_link( 1, 'https://example.com/page', 'https://example.com/new' ) );
		$this->assertSame(
			'<a href="https://example.com/keep">k</a> <a href="https://example.com/new">p</a>',
			$captured[1]
		);
	}

	// --- contains_link ---

	public function test_contains_link_true_for_canonical_trailing_slash_match(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="https://example.com/page/">x</a>' ) ),
			updated_content: $captured,
		);
		$this->assertTrue( $sink->contains_link( 1, 'https://example.com/page' ) );
	}

	public function test_contains_link_false_when_no_href_canonicalises_to_url(): void {
		$captured = array();
		$sink = $this->build_sink(
			posts: array( 1 => (object) array( 'ID' => 1, 'post_content' => '<a href="https://example.com/other">x</a>' ) ),
			updated_content: $captured,
		);
		$this->assertFalse( $sink->contains_link( 1, 'https://example.com/page' ) );
	}

	public function test_contains_link_false_for_missing_post(): void {
		$captured = array();
		$sink = $this->build_sink( posts: array(), updated_content: $captured );
		$this->assertFalse( $sink->contains_link( 999, 'https://example.com/page' ) );
	}
}
