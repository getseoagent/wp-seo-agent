<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;
use WP_REST_Request;

/**
 * Block E (E2) — REST surface for POST /speed/apply.
 *
 * Thin wrapper over Speed_Fixes_Writer (covered by SpeedFixesWriterTest). Here we
 * exercise the handler-level concerns: empty-fixes short-circuit and the happy path
 * (writer applies a fix + records history) through the WP_REST_Response envelope.
 *
 * @group rest
 */
final class RestControllerSpeedApplyTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']    = [];
        $GLOBALS['_seoagent_test_body'] = '';
        $GLOBALS['_seoagent_test_user_id'] = 7;
        unset($GLOBALS['wpdb']);
    }

    public function test_empty_fixes_returns_empty_result(): void
    {
        $GLOBALS['_seoagent_test_body'] = json_encode(['fixes' => []]);
        $res = REST_Controller::handle_speed_apply(new WP_REST_Request());

        $this->assertSame(200, $res->get_status());
        $data = $res->get_data();
        $this->assertSame([], $data['applied']);
        $this->assertSame([], $data['history_ids']);
        $this->assertSame([], $data['skipped']);
    }

    public function test_happy_path_applies_fix_and_returns_history(): void
    {
        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public int $insert_id = 0;
            private int $next = 500;
            public function insert(string $table, array $data): int
            {
                $this->insert_id = $this->next++;
                return 1;
            }
        };

        $GLOBALS['_seoagent_test_body'] = json_encode([
            'fixes'          => [
                ['id' => 'flag_disable_emoji', 'target' => 'site_flag'],
            ],
            'template_scope' => 'single',
        ]);

        $res = REST_Controller::handle_speed_apply(new WP_REST_Request());

        $this->assertSame(200, $res->get_status());
        $data = $res->get_data();
        $this->assertCount(1, $data['applied']);
        $this->assertSame('flag_disable_emoji', $data['applied'][0]['id']);
        $this->assertCount(1, $data['history_ids']);
        $this->assertTrue((new \SeoAgent\Speed\Speed_Directive_Store())->get('global/flags/disable_emoji'));
    }
}
