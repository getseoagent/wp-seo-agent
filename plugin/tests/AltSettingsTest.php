<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\Alt_Settings;
use SeoAgent\Options;

final class AltSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store'] = [];
    }

    public function test_defaults_when_unset(): void
    {
        $s = Alt_Settings::get();
        $this->assertSame(125, $s['max_length']);
        $this->assertArrayNotHasKey('language', $s);
        $this->assertArrayNotHasKey('style', $s);
    }

    public function test_clamps_max_length(): void
    {
        Alt_Settings::save(['max_length' => '5']);
        $this->assertSame(20, Alt_Settings::get()['max_length']);

        Alt_Settings::save(['max_length' => '9999']);
        $this->assertSame(300, Alt_Settings::get()['max_length']);
    }

    public function test_trims_short_fields_and_drops_empty(): void
    {
        Alt_Settings::save(['language' => '  ru  ', 'style' => '']);
        $s = Alt_Settings::get();
        $this->assertSame('ru', $s['language']);
        $this->assertArrayNotHasKey('style', $s);
    }

    public function test_persists_via_option_store(): void
    {
        Alt_Settings::save(['max_length' => 80, 'style' => 'playful']);
        $this->assertIsString($GLOBALS['wp_options_store'][Options::ALT_SETTINGS]);
        $s = Alt_Settings::get();
        $this->assertSame(80, $s['max_length']);
        $this->assertSame('playful', $s['style']);
    }
}
