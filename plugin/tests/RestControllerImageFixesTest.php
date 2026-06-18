<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;
use WP_REST_Request;

/**
 * Task 6 — REST surface for POST /speed/apply-content (plan-28).
 *
 * Tests the handler-level validation: exactly-one-target, fix whitelist,
 * unresolvable URL honest error, and post_ids cap. Happy-path persistence
 * is covered by ImageFixesWriterApplyTest.
 *
 * @group rest
 */
final class RestControllerImageFixesTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']         = [];
        $GLOBALS['_seoagent_test_params']    = [];
        $GLOBALS['_seoagent_test_url_map']   = [];
        $GLOBALS['_seoagent_test_posts']     = [];
        $GLOBALS['_seoagent_test_user_id']   = 0;

        // Minimal wpdb double so apply_to_posts doesn't blow up on the
        // happy-path branch. Only the validation tests exercise it; the
        // writer double never actually writes in the 400-path tests.
        $GLOBALS['wpdb'] = new class() {
            public string $prefix = 'wp_';
            public int $insert_id = 0;
            public array $rows = [];
            public function insert( string $table, array $row ): int
            {
                $this->rows[]     = $row;
                $this->insert_id  = count( $this->rows );
                return 1;
            }
        };
    }

    // -------------------------------------------------------------------------
    // Helper: build a WP_REST_Request by writing to the global params store.
    // -------------------------------------------------------------------------

    private function req( array $params ): WP_REST_Request
    {
        $GLOBALS['_seoagent_test_params'] = $params;
        return new WP_REST_Request();
    }

    // -------------------------------------------------------------------------
    // Test 1 — exactly-one-target guard
    // -------------------------------------------------------------------------

    public function test_requires_exactly_one_target(): void
    {
        // Neither url nor post_ids → 400.
        $res = REST_Controller::handle_speed_apply_content(
            $this->req( [ 'fixes' => [ 'img_lazy' ] ] )
        );
        $this->assertSame( 400, $res->get_status() );

        // Both url AND post_ids → 400.
        $res = REST_Controller::handle_speed_apply_content(
            $this->req( [
                'url'      => 'https://ex.org/post',
                'post_ids' => [ 7 ],
                'fixes'    => [ 'img_lazy' ],
            ] )
        );
        $this->assertSame( 400, $res->get_status() );
    }

    // -------------------------------------------------------------------------
    // Test 2 — unknown fix rejected
    // -------------------------------------------------------------------------

    public function test_unknown_fix_rejected(): void
    {
        $res = REST_Controller::handle_speed_apply_content(
            $this->req( [
                'post_ids' => [ 7 ],
                'fixes'    => [ 'rm_rf_slash' ],
            ] )
        );
        $this->assertSame( 400, $res->get_status() );
    }

    // -------------------------------------------------------------------------
    // Test 3 — unresolvable URL returns honest error mentioning "not a post/page"
    // -------------------------------------------------------------------------

    public function test_unresolvable_url_is_honest_error(): void
    {
        // url_to_postid stub returns 0 for any URL not in the map.
        $res = REST_Controller::handle_speed_apply_content(
            $this->req( [
                'url'   => 'https://ex.org/category/archive/',
                'fixes' => [ 'img_lazy' ],
            ] )
        );
        $this->assertSame( 400, $res->get_status() );
        $this->assertStringContainsString( 'not a post/page', $res->get_data()['error'] );
    }

    // -------------------------------------------------------------------------
    // Test 4 — post_ids cap of 200 enforced
    // -------------------------------------------------------------------------

    public function test_post_ids_cap(): void
    {
        $res = REST_Controller::handle_speed_apply_content(
            $this->req( [
                'post_ids' => range( 1, 201 ),
                'fixes'    => [ 'img_lazy' ],
            ] )
        );
        $this->assertSame( 400, $res->get_status() );
        $this->assertStringContainsString( '200', $res->get_data()['error'] );
    }
}
