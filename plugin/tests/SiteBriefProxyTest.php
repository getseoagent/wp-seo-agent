<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;
use SeoAgent\Site_Brief;

final class SiteBriefProxyTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store'] = [];
    }

    public function test_payload_omits_brief_when_empty(): void
    {
        $payload = REST_Controller::build_chat_payload('hi', 'sess-1');
        $this->assertSame('hi', $payload['message']);
        $this->assertSame('sess-1', $payload['session_id']);
        $this->assertArrayNotHasKey('site_brief', $payload);
    }

    public function test_payload_includes_brief_when_set(): void
    {
        Site_Brief::save(['niche' => 'CBD', 'banned_phrases' => "miracle"]);
        $payload = REST_Controller::build_chat_payload('hi', 'sess-1');
        $this->assertArrayHasKey('site_brief', $payload);
        $this->assertSame('CBD', $payload['site_brief']['niche']);
        $this->assertSame(['miracle'], $payload['site_brief']['banned_phrases']);
    }
}
