<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Backend_Client;
use SeoAgent\REST_Controller;

final class AuditUploadTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']     = [];
        $GLOBALS['_transient_store']     = [];
        $GLOBALS['_remote_post_handler'] = null;
        $GLOBALS['_last_remote_post']    = null;
        if (!defined('SEO_AGENT_BACKEND_URL')) {
            define('SEO_AGENT_BACKEND_URL', 'http://backend.test');
        }
        \SeoAgent\License::cache_jwt('test.jwt.token', time() + 3600);
    }

    public function test_upload_audit_posts_csv_with_jwt_and_session(): void
    {
        $GLOBALS['_remote_post_handler'] = static function (string $url, array $args): array {
            return ['response' => ['code' => 200], 'body' => json_encode(['upload_id' => 7, 'tool' => 'screaming_frog', 'row_count' => 12])];
        };
        $res = Backend_Client::upload_audit("Address,Status Code,Indexability\nhttps://x,200,Indexable\n", 'sess-1');
        $this->assertSame(200, $res['status']);
        $this->assertSame(12, $res['data']['row_count']);

        $req = $GLOBALS['_last_remote_post'];
        $this->assertStringContainsString('/audit/upload', $req['url']);
        $this->assertStringContainsString('session_id=sess-1', $req['url']);
        $this->assertSame('Bearer test.jwt.token', $req['args']['headers']['Authorization']);
        $this->assertStringContainsString('Address,Status Code', $req['args']['body']);
    }

    public function test_upload_audit_relays_non_200_status_and_body(): void
    {
        $GLOBALS['_remote_post_handler'] = static fn() => ['response' => ['code' => 413], 'body' => '{"error":"file_too_large"}'];
        $res = Backend_Client::upload_audit("a,b\n1,2\n", 'sess-1');
        $this->assertSame(413, $res['status']);
        $this->assertSame('file_too_large', $res['data']['error']);
    }

    public function test_rest_rejects_oversize_file(): void
    {
        // 10 MB + 1 byte
        $size = 10 * 1024 * 1024 + 1;
        $resp = REST_Controller::audit_upload_guard($size, 'crawl.csv');
        $this->assertInstanceOf(\WP_Error::class, $resp);
        $this->assertSame('file_too_large', $resp->get_error_code());
    }

    public function test_rest_rejects_non_csv_extension(): void
    {
        $resp = REST_Controller::audit_upload_guard(1024, 'crawl.xlsx');
        $this->assertInstanceOf(\WP_Error::class, $resp);
        $this->assertSame('not_csv', $resp->get_error_code());
    }

    public function test_rest_guard_accepts_ok_file(): void
    {
        $this->assertNull(REST_Controller::audit_upload_guard(1024, 'crawl.csv'));
    }

    public function test_rest_guard_rejects_bad_mime(): void
    {
        $resp = REST_Controller::audit_upload_guard(1024, 'crawl.csv', 'image/png');
        $this->assertInstanceOf(\WP_Error::class, $resp);
        $this->assertSame('bad_mime', $resp->get_error_code());
    }

    public function test_rest_guard_accepts_empty_mime(): void
    {
        $this->assertNull(REST_Controller::audit_upload_guard(1024, 'crawl.csv', ''));
    }
}
