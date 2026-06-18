<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;
use WP_REST_Request;

/**
 * Block E (E4) — REST surface for the Media Library alt-text endpoints.
 *
 * The three handlers are thin wrappers over Media_Alt (covered by MediaAltTest);
 * here we exercise the handler-level concerns: the shared permission gate, the
 * set-alt request-body validation, and the set-alt happy path (which feeds the
 * same wpdb/postmeta fakes MediaAltTest uses and asserts the history_id round-trip
 * through the WP_REST_Response envelope).
 *
 * @group rest
 */
final class RestControllerMediaAltTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['_seoagent_test_caps']    = false;
        $GLOBALS['_seoagent_test_headers'] = [];
        $GLOBALS['_seoagent_test_body']    = '';
        $GLOBALS['_postmeta_store']        = [];
        unset($GLOBALS['wpdb']);
    }

    /** All three endpoints share permit_admin_or_jwt — anonymous is rejected. */
    public function test_media_routes_rejected_without_auth(): void
    {
        $GLOBALS['_seoagent_test_caps']    = false;
        $GLOBALS['_seoagent_test_headers'] = [];
        $this->assertFalse(REST_Controller::permit_admin_or_jwt(new WP_REST_Request()));
    }

    public function test_set_alt_rejects_missing_id(): void
    {
        $GLOBALS['_seoagent_test_body'] = json_encode(['id' => 0, 'alt' => 'A description']);
        $res = REST_Controller::handle_media_set_alt(new WP_REST_Request());
        $this->assertSame(400, $res->get_status());
        $this->assertSame('id and alt required', $res->get_data()['error']);
    }

    public function test_set_alt_rejects_empty_alt(): void
    {
        $GLOBALS['_seoagent_test_body'] = json_encode(['id' => 55, 'alt' => '']);
        $res = REST_Controller::handle_media_set_alt(new WP_REST_Request());
        $this->assertSame(400, $res->get_status());
        $this->assertSame('id and alt required', $res->get_data()['error']);
    }

    public function test_set_alt_happy_path_writes_meta_and_returns_history_id(): void
    {
        $id = 55;
        $GLOBALS['_postmeta_store'][$id]['_wp_attachment_image_alt'] = '';
        $GLOBALS['_seoagent_test_user_id'] = 7;

        $GLOBALS['wpdb'] = new class {
            public string $prefix = 'wp_';
            public int $insert_id = 777;
            public function insert(string $table, array $data): int
            {
                return 1;
            }
        };

        $GLOBALS['_seoagent_test_body'] = json_encode([
            'id'     => $id,
            'alt'    => 'A generated description',
            'job_id' => 'job-xyz',
        ]);

        $res = REST_Controller::handle_media_set_alt(new WP_REST_Request());

        $this->assertSame(200, $res->get_status());
        $this->assertSame(777, $res->get_data()['history_id']);
        $this->assertSame('A generated description', get_post_meta($id, '_wp_attachment_image_alt', true));
    }
}
