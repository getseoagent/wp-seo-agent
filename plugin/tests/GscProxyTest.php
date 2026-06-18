<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Backend_Client;

/**
 * Task 12: Backend_Client GSC methods + REST proxy routes.
 *
 * The test harness stubs wp_remote_get / wp_remote_post via globals.
 * SEO_AGENT_BACKEND_URL is set in setUp (mirrors BackendClientTest).
 */
final class GscProxyTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']       = [];
        $GLOBALS['_transient_store']       = [];
        $GLOBALS['_remote_post_handler']   = null;
        $GLOBALS['_last_remote_post']      = null;
        $GLOBALS['_remote_get_handler']    = null;
        $GLOBALS['_last_remote_get']       = null;
        $GLOBALS['_seoagent_test_home_url'] = 'https://shop.example';

        if (!defined('SEO_AGENT_BACKEND_URL')) {
            define('SEO_AGENT_BACKEND_URL', 'http://backend.test');
        }

        // Seed a valid cached JWT so gsc_connect_url() doesn't need a network mint.
        // License::cache_jwt stores via set_transient — already stubbed.
        \SeoAgent\License::cache_jwt('test.jwt.token', time() + 3600);
    }

    // -------------------------------------------------------------------------
    // Backend_Client::gsc_connect_url()
    // -------------------------------------------------------------------------

    public function test_gsc_connect_url_embeds_jwt_and_backend_base(): void
    {
        $url = Backend_Client::gsc_connect_url();
        $this->assertStringContainsString('/gsc/connect?token=', $url);
        $this->assertStringStartsWith(Backend_Client::backend_url(), $url);
        // The JWT must be URL-encoded in the query string.
        $this->assertStringContainsString(rawurlencode('test.jwt.token'), $url);
    }

    // -------------------------------------------------------------------------
    // Backend_Client::get_gsc_status()
    // -------------------------------------------------------------------------

    public function test_get_gsc_status_returns_decoded_body_on_200(): void
    {
        $GLOBALS['_remote_get_handler'] = static function (string $url, array $args): array {
            return [
                'response' => ['code' => 200],
                'body'     => json_encode(['state' => 'not_connected', 'property' => null]),
            ];
        };

        $result = Backend_Client::get_gsc_status();
        $this->assertIsArray($result);
        $this->assertSame('not_connected', $result['state']);

        $req = $GLOBALS['_last_remote_get'];
        $this->assertSame('http://backend.test/gsc/status', $req['url']);
        $this->assertSame('Bearer test.jwt.token', $req['args']['headers']['Authorization']);
    }

    public function test_get_gsc_status_returns_null_on_non_200(): void
    {
        $GLOBALS['_remote_get_handler'] = static function (): array {
            return ['response' => ['code' => 503], 'body' => '{"error":"gsc_not_configured"}'];
        };

        $this->assertNull(Backend_Client::get_gsc_status());
    }

    public function test_get_gsc_status_returns_null_on_wp_error(): void
    {
        $GLOBALS['_remote_get_handler'] = static function (): \WP_Error {
            return new \WP_Error('http_request_failed', 'connection refused');
        };

        $this->assertNull(Backend_Client::get_gsc_status());
    }

    // -------------------------------------------------------------------------
    // Backend_Client::gsc_select_property()
    // -------------------------------------------------------------------------

    public function test_gsc_select_property_posts_to_correct_endpoint(): void
    {
        $GLOBALS['_remote_post_handler'] = static function (string $url, array $args): array {
            // Ignore JWT-mint calls; only capture the gsc/select-property call.
            if (str_contains($url, '/gsc/select-property')) {
                return [
                    'response' => ['code' => 200],
                    'body'     => json_encode(['ok' => true]),
                ];
            }
            // auth/token fallback (should not be reached when JWT is cached)
            return ['response' => ['code' => 200], 'body' => json_encode(['token' => 'fallback', 'expires_at' => gmdate('c', time() + 3600)])];
        };

        $result = Backend_Client::gsc_select_property(['property' => 'sc-domain:example.com']);
        $this->assertIsArray($result);
        $this->assertTrue($result['ok']);

        $req = $GLOBALS['_last_remote_post'];
        $this->assertSame('http://backend.test/gsc/select-property', $req['url']);
        $this->assertSame('Bearer test.jwt.token', $req['args']['headers']['Authorization']);
        $decoded = json_decode($req['args']['body'], true);
        $this->assertSame('sc-domain:example.com', $decoded['property']);
    }

    public function test_gsc_select_property_returns_null_on_non_200(): void
    {
        $GLOBALS['_remote_post_handler'] = static function (string $url): array {
            if (str_contains($url, '/gsc/select-property')) {
                return ['response' => ['code' => 400], 'body' => '{"error":"bad"}'];
            }
            return ['response' => ['code' => 200], 'body' => json_encode(['token' => 'fallback', 'expires_at' => gmdate('c', time() + 3600)])];
        };

        $this->assertNull(Backend_Client::gsc_select_property(['property' => 'x']));
    }

    // -------------------------------------------------------------------------
    // Backend_Client::gsc_disconnect()
    // -------------------------------------------------------------------------

    public function test_gsc_disconnect_posts_to_correct_endpoint(): void
    {
        $GLOBALS['_remote_post_handler'] = static function (string $url): array {
            if (str_contains($url, '/gsc/disconnect')) {
                return ['response' => ['code' => 200], 'body' => json_encode(['ok' => true])];
            }
            return ['response' => ['code' => 200], 'body' => json_encode(['token' => 'fallback', 'expires_at' => gmdate('c', time() + 3600)])];
        };

        $result = Backend_Client::gsc_disconnect();
        $this->assertIsArray($result);
        $this->assertTrue($result['ok']);

        $req = $GLOBALS['_last_remote_post'];
        $this->assertSame('http://backend.test/gsc/disconnect', $req['url']);
        $this->assertSame('Bearer test.jwt.token', $req['args']['headers']['Authorization']);
    }

    public function test_gsc_disconnect_returns_null_on_wp_error(): void
    {
        $GLOBALS['_remote_post_handler'] = static function (string $url) {
            if (str_contains($url, '/gsc/disconnect')) {
                return new \WP_Error('http_request_failed', 'timeout');
            }
            return ['response' => ['code' => 200], 'body' => json_encode(['token' => 'fallback', 'expires_at' => gmdate('c', time() + 3600)])];
        };

        $this->assertNull(Backend_Client::gsc_disconnect());
    }
}
