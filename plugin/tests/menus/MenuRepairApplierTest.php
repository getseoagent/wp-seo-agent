<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Menus\Menu_Repair_Applier;
use SeoAgent\Menus\Menu_Item_Sink;

final class MenuRepairApplierTest extends TestCase {

    private function build_sink( array $behavior = array() ): Menu_Item_Sink {
        return new class( $behavior ) implements Menu_Item_Sink {
            public array $calls = array();

            public function __construct( private array $behavior ) {}

            public function update_url( int $menu_item_id, string $new_url ): bool {
                $this->calls[] = array( 'op' => 'update_url', 'id' => $menu_item_id, 'url' => $new_url );
                $key           = "update_url:{$menu_item_id}";
                if ( isset( $this->behavior[ $key ] ) ) {
                    $b = $this->behavior[ $key ];
                    if ( $b instanceof \Throwable ) {
                        throw $b;
                    }
                    return (bool) $b;
                }
                return true;
            }

            public function remove( int $menu_item_id ): bool {
                $this->calls[] = array( 'op' => 'remove', 'id' => $menu_item_id );
                $key           = "remove:{$menu_item_id}";
                if ( isset( $this->behavior[ $key ] ) ) {
                    $b = $this->behavior[ $key ];
                    if ( $b instanceof \Throwable ) {
                        throw $b;
                    }
                    return (bool) $b;
                }
                return true;
            }

            public function restore( int $menu_id, array $payload ): int {
                $this->calls[] = array( 'op' => 'restore', 'menu_id' => $menu_id, 'payload' => $payload );
                return 999;
            }
        };
    }

    private function build_history_store(): object {
        return new class {
            public array $inserted = array();
            public function insert( array $row ): int {
                $this->inserted[] = $row;
                return count( $this->inserted );
            }
        };
    }

    private function build_applier(
        array $live_issues = array(),
        ?Menu_Item_Sink $sink = null,
        ?object $store = null,
    ): array {
        $sink   ??= $this->build_sink();
        $store  ??= $this->build_history_store();
        $applier  = new Menu_Repair_Applier(
            auditor_run: static function () use ( $live_issues ): array {
                return $live_issues;
            },
            sink:          $sink,
            history_store: $store,
            job_id:        'job-1',
            user_id:       1,
        );
        return array( $applier, $sink, $store );
    }

    public function test_empty_actions_returns_zero_envelope(): void {
        [$applier] = $this->build_applier();
        $result    = $applier->apply( array() );

        $this->assertTrue( $result['ok'] );
        $this->assertSame( 0, $result['summary']['requested'] );
        $this->assertSame( 0, $result['summary']['applied'] );
    }

    public function test_applied_repoint_writes_history(): void {
        $live_issues = array(
            array(
                'menu_item_id'     => 42,
                'menu_id'          => 1,
                'issue_type'       => 'chain_url',
                'item_type'        => 'custom',
                'current_url'      => 'https://example.test/old/',
                'current_label'    => 'Old',
                'suggested_action' => 'repoint',
                'suggested_url'    => 'https://example.test/new/',
            ),
        );
        [$applier, $sink, $store] = $this->build_applier( $live_issues );

        $result = $applier->apply( array( array( 'menu_item_id' => 42, 'action' => 'repoint' ) ) );

        $this->assertSame( 1, $result['summary']['applied'] );
        $this->assertSame( 0, $result['summary']['skipped'] );
        $this->assertSame( 0, $result['summary']['failed'] );
        $this->assertSame( 'applied', $result['applied'][0]['status'] );
        $this->assertSame( 'repoint', $result['applied'][0]['action'] );

        $this->assertCount( 1, $store->inserted );
        $this->assertSame( 'menu', $store->inserted[0]['target_type'] );
        $this->assertSame( '42', $store->inserted[0]['target_key'] );
        $this->assertSame( 'menu:item:repoint', $store->inserted[0]['field'] );
        $this->assertSame( 0, $store->inserted[0]['post_id'] );
        $this->assertSame( 'applied', $store->inserted[0]['status'] );
        $this->assertNull( $store->inserted[0]['reason'] );
        $this->assertSame( 1, $store->inserted[0]['user_id'] );
        $before = json_decode( $store->inserted[0]['before_value'], true );
        $this->assertSame( 42, $before['menu_item_id'] );
        $this->assertSame( 1, $before['menu_id'] );
        $this->assertSame( 'https://example.test/old/', $before['url'] );
        $this->assertSame( 'custom', $before['item_type'] );
        $after = json_decode( $store->inserted[0]['after_value'], true );
        $this->assertSame( array( 'url' => 'https://example.test/new/' ), $after );
    }

    public function test_applied_remove_writes_history(): void {
        $live_issues = array(
            array(
                'menu_item_id'     => 50,
                'menu_id'          => 1,
                'issue_type'       => 'orphan_post',
                'item_type'        => 'post_type',
                'current_url'      => 'https://example.test/x/',
                'current_label'    => 'X',
                'suggested_action' => 'remove',
                'object_id'        => 99,
                'menu_order'       => 5,
                'menu_item_parent' => 0,
                'object'           => 'post',
            ),
        );
        [$applier, $sink, $store] = $this->build_applier( $live_issues );

        $result = $applier->apply( array( array( 'menu_item_id' => 50, 'action' => 'remove' ) ) );

        $this->assertSame( 1, $result['summary']['applied'] );
        $this->assertSame( 'menu:item:remove', $store->inserted[0]['field'] );
        $this->assertSame( 0, $store->inserted[0]['post_id'] );
        $this->assertSame( 'applied', $store->inserted[0]['status'] );
        $this->assertNull( $store->inserted[0]['reason'] );
        $this->assertSame( 1, $store->inserted[0]['user_id'] );
        $this->assertSame( '50', $store->inserted[0]['target_key'] );
        // before_value must carry enough to restore.
        $before = json_decode( $store->inserted[0]['before_value'], true );
        $this->assertSame( 50, $before['menu_item_id'] );
        $this->assertSame( 1, $before['menu_id'] );
        $this->assertSame( 'https://example.test/x/', $before['url'] );
        $after = json_decode( $store->inserted[0]['after_value'], true );
        $this->assertSame( array( 'removed' => true ), $after );
    }

    public function test_skipped_when_action_no_longer_matches(): void {
        // Live audit says menu_item 42 is orphan_post (suggested_action=remove),
        // but request asks for repoint. Mismatch -> skipped:no_longer_an_issue.
        $live_issues = array(
            array(
                'menu_item_id'     => 42,
                'menu_id'          => 1,
                'issue_type'       => 'orphan_post',
                'item_type'        => 'post_type',
                'suggested_action' => 'remove',
                'current_url'      => 'https://example.test/old/',
            ),
        );
        [$applier] = $this->build_applier( $live_issues );

        $result = $applier->apply( array( array( 'menu_item_id' => 42, 'action' => 'repoint', 'new_url' => 'https://example.test/x/' ) ) );

        $this->assertSame( 0, $result['summary']['applied'] );
        $this->assertSame( 1, $result['summary']['skipped'] );
        $this->assertSame( 'no_longer_an_issue', $result['skipped'][0]['reason'] );
    }

    public function test_skipped_when_item_gone(): void {
        // No live issue at all -> menu_item not present anymore.
        [$applier] = $this->build_applier( array() );

        $result = $applier->apply( array( array( 'menu_item_id' => 999, 'action' => 'remove' ) ) );

        $this->assertSame( 1, $result['summary']['skipped'] );
        $this->assertSame( 'item_gone', $result['skipped'][0]['reason'] );
    }

    public function test_failed_when_invalid_action(): void {
        [$applier] = $this->build_applier();
        $result    = $applier->apply( array( array( 'menu_item_id' => 1, 'action' => 'frobnicate' ) ) );

        $this->assertSame( 1, $result['summary']['failed'] );
        $this->assertSame( 'invalid_action', $result['failed'][0]['reason'] );
    }

    public function test_failed_when_sink_returns_false(): void {
        $live_issues = array(
            array(
                'menu_item_id'     => 42,
                'menu_id'          => 1,
                'issue_type'       => 'chain_url',
                'item_type'        => 'custom',
                'current_url'      => 'https://example.test/old/',
                'suggested_action' => 'repoint',
                'suggested_url'    => 'https://example.test/new/',
            ),
        );
        $sink = $this->build_sink( array( 'update_url:42' => false ) );
        [$applier] = $this->build_applier( $live_issues, $sink );

        $result = $applier->apply( array( array( 'menu_item_id' => 42, 'action' => 'repoint' ) ) );

        $this->assertSame( 1, $result['summary']['failed'] );
        $this->assertSame( 'sink_returned_false', $result['failed'][0]['reason'] );
    }

    public function test_failed_when_sink_throws(): void {
        $live_issues = array(
            array(
                'menu_item_id'     => 42,
                'menu_id'          => 1,
                'issue_type'       => 'chain_url',
                'item_type'        => 'custom',
                'current_url'      => 'https://example.test/old/',
                'suggested_action' => 'repoint',
                'suggested_url'    => 'https://example.test/new/',
            ),
        );
        $sink = $this->build_sink( array( 'update_url:42' => new \RuntimeException( 'db boom' ) ) );
        [$applier] = $this->build_applier( $live_issues, $sink );

        $result = $applier->apply( array( array( 'menu_item_id' => 42, 'action' => 'repoint' ) ) );

        $this->assertSame( 1, $result['summary']['failed'] );
        $this->assertSame( 'exception', $result['failed'][0]['reason'] );
        $this->assertSame( 'db boom', $result['failed'][0]['message'] );
    }

    public function test_too_many_actions_throws(): void {
        [$applier] = $this->build_applier();
        $batch     = array_fill( 0, 201, array( 'menu_item_id' => 1, 'action' => 'remove' ) );

        $this->expectException( \InvalidArgumentException::class );
        $applier->apply( $batch );
    }

    public function test_failed_when_repoint_has_no_new_url_and_issue_has_no_suggestion(): void {
        $live_issues = array(
            array(
                'menu_item_id'     => 42,
                'menu_id'          => 1,
                'issue_type'       => 'broken_url',
                'item_type'        => 'custom',
                'current_url'      => 'https://example.test/x/',
                'suggested_action' => 'repoint',
                // no suggested_url key
            ),
        );
        [$applier] = $this->build_applier( $live_issues );

        $result = $applier->apply( array( array( 'menu_item_id' => 42, 'action' => 'repoint' ) ) );

        $this->assertSame( 1, $result['summary']['failed'] );
        $this->assertSame( 'missing_new_url', $result['failed'][0]['reason'] );
    }

    public function test_dry_run_does_not_write_history_or_call_sink(): void {
        $live_issues = array(
            array(
                'menu_item_id'     => 42,
                'menu_id'          => 1,
                'issue_type'       => 'chain_url',
                'item_type'        => 'custom',
                'current_url'      => 'https://example.test/old/',
                'suggested_action' => 'repoint',
                'suggested_url'    => 'https://example.test/new/',
            ),
        );
        [$applier, $sink, $store] = $this->build_applier( $live_issues );

        $result = $applier->apply(
            array( array( 'menu_item_id' => 42, 'action' => 'repoint' ) ),
            true,
        );

        $this->assertSame( 1, $result['summary']['applied'] );
        $this->assertTrue( $result['applied'][0]['dry_run'] );
        $this->assertSame( 0, count( $store->inserted ) );
        $this->assertSame( 0, count( $sink->calls ) );
    }
}
