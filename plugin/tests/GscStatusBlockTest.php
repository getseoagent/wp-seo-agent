<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Subscription_Page;

/**
 * Task 13: server-rendered GSC status block on the Subscription tab.
 *
 * render_gsc_block() mirrors the 8-state connection matrix from the spec.
 * Connect/Reconnect are plain links to the backend OAuth dance (JWT embedded);
 * select/recheck/disconnect are data-gsc-action buttons wired up in
 * subscription.js. A valid JWT is seeded so gsc_connect_url() needs no network.
 */
final class GscStatusBlockTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']         = [];
        $GLOBALS['_transient_store']         = [];
        $GLOBALS['_remote_post_handler']     = null;
        $GLOBALS['_remote_get_handler']      = null;
        $GLOBALS['_seoagent_test_home_url']  = 'https://shop.example';

        if (!defined('SEO_AGENT_BACKEND_URL')) {
            define('SEO_AGENT_BACKEND_URL', 'http://backend.test');
        }
        // Cached JWT so gsc_connect_url() resolves without minting over the network.
        \SeoAgent\License::cache_jwt('test.jwt.token', time() + 3600);
    }

    /** @param array<string,mixed> $status */
    private function render(array $status): string
    {
        ob_start();
        Subscription_Page::render_gsc_block($status);
        return (string) ob_get_clean();
    }

    public function test_not_connected_shows_connect_link_with_jwt(): void
    {
        $out = $this->render(['state' => 'not_connected', 'property' => null]);
        $this->assertStringContainsString('Connect', $out);
        $this->assertStringContainsString('/gsc/connect?token=', $out);
        $this->assertStringContainsString(rawurlencode('test.jwt.token'), $out);
    }

    public function test_connected_shows_property_and_disconnect(): void
    {
        $out = $this->render(['state' => 'connected', 'property' => 'sc-domain:x.com']);
        $this->assertStringContainsString('sc-domain:x.com', $out);
        $this->assertStringContainsString('data-gsc-action="disconnect"', $out);
        // No connect link once connected.
        $this->assertStringNotContainsString('/gsc/connect?token=', $out);
    }

    public function test_permission_restricted_shows_warning_and_property(): void
    {
        $out = $this->render(['state' => 'permission_restricted', 'property' => 'sc-domain:x.com']);
        $this->assertStringContainsString('sc-domain:x.com', $out);
        $this->assertStringContainsString('Restricted', $out);
        $this->assertStringContainsString('data-gsc-action="disconnect"', $out);
    }

    public function test_site_unverified_shows_recheck_and_console_link(): void
    {
        $out = $this->render(['state' => 'site_unverified', 'property' => null]);
        $this->assertStringContainsString('data-gsc-action="recheck"', $out);
        $this->assertStringContainsString('search.google.com/search-console', $out);
    }

    public function test_connected_no_gsc_shows_console_link(): void
    {
        $out = $this->render(['state' => 'connected_no_gsc', 'property' => null]);
        $this->assertStringContainsString('search.google.com/search-console', $out);
        $this->assertStringContainsString('data-gsc-action="recheck"', $out);
    }

    public function test_needs_reselect_renders_candidate_buttons(): void
    {
        $out = $this->render([
            'state'      => 'needs_reselect',
            'property'   => null,
            'candidates' => [
                ['siteUrl' => 'sc-domain:x.com', 'permissionLevel' => 'siteOwner'],
                ['siteUrl' => 'https://x.com/', 'permissionLevel' => 'siteOwner'],
            ],
        ]);
        $this->assertStringContainsString('data-gsc-action="select"', $out);
        $this->assertStringContainsString('data-gsc-property="sc-domain:x.com"', $out);
        $this->assertStringContainsString('data-gsc-property="https://x.com/"', $out);
        $this->assertStringContainsString('data-gsc-action="recheck"', $out);
    }

    public function test_site_not_in_gsc_lists_candidates(): void
    {
        $out = $this->render([
            'state'      => 'site_not_in_gsc',
            'property'   => null,
            'candidates' => [
                ['siteUrl' => 'sc-domain:other.com', 'permissionLevel' => 'siteOwner'],
            ],
        ]);
        $this->assertStringContainsString('data-gsc-property="sc-domain:other.com"', $out);
    }

    public function test_needs_reverify_shows_reconnect_link(): void
    {
        $out = $this->render(['state' => 'needs_reverify', 'property' => null]);
        $this->assertStringContainsString('Reconnect', $out);
        $this->assertStringContainsString('/gsc/connect?token=', $out);
    }

    public function test_candidate_site_url_is_attribute_escaped(): void
    {
        // A double-quote in a property must not break out of the attribute.
        $out = $this->render([
            'state'      => 'needs_reselect',
            'property'   => null,
            'candidates' => [
                ['siteUrl' => 'https://x.com/"onclick="alert(1)', 'permissionLevel' => 'siteOwner'],
            ],
        ]);
        $this->assertStringNotContainsString('"onclick="alert(1)', $out);
    }
}
