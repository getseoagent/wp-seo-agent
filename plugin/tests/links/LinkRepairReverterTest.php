<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Links\Link_Repair_Reverter;
use SeoAgent\Links\Link_Sink;
use SeoAgent\History\History_Reverter_Registry;

final class LinkRepairReverterTest extends TestCase {

	private function reverter( Link_Sink $sink ): Link_Repair_Reverter {
		return new Link_Repair_Reverter( sink: $sink );
	}

	public function test_revert_calls_sink_with_swapped_urls(): void {
		$sink = new class implements Link_Sink {
			public array $calls = array();
			public function replace_link( int $tid, string $o, string $n ): bool {
				$this->calls[] = array( $tid, $o, $n );
				return true;
			}
			public function contains_link( int $tid, string $o ): bool { return true; }
		};
		$reverter = $this->reverter( $sink );

		$result = $reverter->revert( (object) array(
			'post_id'      => 47,
			'before_value' => 'https://o/',
			'after_value'  => 'https://n/',
		) );

		$this->assertSame( 'rolled_back', $result['status'] );
		// Sink called with terminal/original swapped: replace_link(post_id, after, before).
		$this->assertSame( array( array( 47, 'https://n/', 'https://o/' ) ), $sink->calls );
	}

	public function test_revert_returns_failure_when_sink_returns_false(): void {
		$sink = new class implements Link_Sink {
			public function replace_link( int $tid, string $o, string $n ): bool { return false; }
			public function contains_link( int $tid, string $o ): bool { return false; }
		};
		$reverter = $this->reverter( $sink );

		$result = $reverter->revert( (object) array(
			'post_id'      => 47,
			'before_value' => 'https://o/',
			'after_value'  => 'https://n/',
		) );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertSame( 'sink replace_link returned false', $result['reason'] );
	}

	public function test_revert_fails_on_incomplete_history_row(): void {
		$sink = new class implements Link_Sink {
			public function replace_link( int $tid, string $o, string $n ): bool { return true; }
			public function contains_link( int $tid, string $o ): bool { return true; }
		};
		$reverter = $this->reverter( $sink );

		$result = $reverter->revert( (object) array(
			'before_value' => 'https://o/',
			'after_value'  => 'https://n/',
		) );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertSame( 'incomplete history row', $result['reason'] );
	}

	public function test_registered_under_post_link_target_type(): void {
		$registry = new History_Reverter_Registry();
		$sink = new class implements Link_Sink {
			public function replace_link( int $tid, string $o, string $n ): bool { return true; }
			public function contains_link( int $tid, string $o ): bool { return true; }
		};
		$reverter = new Link_Repair_Reverter( sink: $sink );
		$registry->register( $reverter );

		$resolved = $registry->for( 'post_link' );

		$this->assertInstanceOf( Link_Repair_Reverter::class, $resolved );
	}
}
