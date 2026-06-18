<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Admin_Page;
use SeoAgent\Site_Brief;

final class SiteBriefHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']        = [];
        $GLOBALS['_seoagent_test_caps']     = true;
        $GLOBALS['_seoagent_test_redirect'] = null;
        $_POST = [];
    }

    public function test_handler_saves_brief_then_redirects(): void
    {
        $_POST['niche']           = 'CBD oils';
        $_POST['banned_phrases']  = "miracle\ncure";
        try {
            Admin_Page::handle_save_site_brief();
            $this->fail('expected redirect to halt');
        } catch (\RuntimeException $e) {}
        $b = Site_Brief::get();
        $this->assertSame('CBD oils', $b['niche']);
        $this->assertSame(['miracle', 'cure'], $b['banned_phrases']);
        $this->assertStringContainsString('page=' . Admin_Page::SLUG, $GLOBALS['_seoagent_test_redirect']);
        // Distinguishes the success redirect from the brief_toobig failure redirect.
        $this->assertStringContainsString('brief_saved=1', $GLOBALS['_seoagent_test_redirect']);
    }

    public function test_handler_denies_non_admin(): void
    {
        $GLOBALS['_seoagent_test_caps'] = false;
        $this->expectException(\RuntimeException::class);
        Admin_Page::handle_save_site_brief();
    }
}
