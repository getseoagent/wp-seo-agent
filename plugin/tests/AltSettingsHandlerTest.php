<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Admin_Page;
use SeoAgent\Alt_Settings;

final class AltSettingsHandlerTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']        = [];
        $GLOBALS['_seoagent_test_caps']     = true;
        $GLOBALS['_seoagent_test_redirect'] = null;
        $_POST = [];
    }

    public function test_handler_saves_settings_then_redirects(): void
    {
        $_POST['max_length'] = '9999';
        $_POST['language']   = '  ru  ';
        $_POST['style']      = 'playful';
        try {
            Admin_Page::handle_save_alt_settings();
            $this->fail('expected redirect to halt');
        } catch (\RuntimeException $e) {
        }
        $s = Alt_Settings::get();
        $this->assertSame(300, $s['max_length']);
        $this->assertSame('ru', $s['language']);
        $this->assertSame('playful', $s['style']);
        $this->assertStringContainsString('page=' . Admin_Page::SLUG, $GLOBALS['_seoagent_test_redirect']);
        $this->assertStringContainsString('alt_saved=1', $GLOBALS['_seoagent_test_redirect']);
    }

    public function test_handler_denies_non_admin(): void
    {
        $GLOBALS['_seoagent_test_caps'] = false;
        $this->expectException(\RuntimeException::class);
        Admin_Page::handle_save_alt_settings();
    }
}
