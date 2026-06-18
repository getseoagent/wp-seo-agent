<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Style_Presets;

final class StylePresetsTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store'] = [];
    }

    public function test_empty_by_default(): void
    {
        $this->assertSame([], Style_Presets::get_all());
        $this->assertSame([], Style_Presets::names());
    }

    public function test_save_round_trips_and_trims(): void
    {
        $res = Style_Presets::save_preset('  Blog tone ', "  softer, no clichés\nno emojis  ");
        $this->assertArrayHasKey('saved', $res);
        $this->assertSame('Blog tone', $res['saved']['name']);
        $all = Style_Presets::get_all();
        $this->assertCount(1, $all);
        $this->assertSame('Blog tone', $all[0]['name']);
        $this->assertStringContainsString('no emojis', $all[0]['hints']);
        $this->assertNotSame('', $all[0]['updated_at']);
        $this->assertSame(['Blog tone'], Style_Presets::names());
    }

    public function test_empty_name_or_hints_rejected(): void
    {
        $this->assertArrayHasKey('error', Style_Presets::save_preset('', 'hints'));
        $this->assertArrayHasKey('error', Style_Presets::save_preset('name', '   '));
        $this->assertSame([], Style_Presets::get_all());
    }

    public function test_overwrite_by_name_is_case_insensitive(): void
    {
        Style_Presets::save_preset('Blog tone', 'v1');
        $res = Style_Presets::save_preset('BLOG TONE', 'v2');
        $this->assertArrayHasKey('saved', $res);
        $all = Style_Presets::get_all();
        $this->assertCount(1, $all);
        $this->assertSame('BLOG TONE', $all[0]['name']); // latest name casing wins
        $this->assertSame('v2', $all[0]['hints']);
    }

    public function test_count_cap_rejects_21st_but_allows_overwrite(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->assertArrayHasKey('saved', Style_Presets::save_preset("p$i", "hints $i"));
        }
        $this->assertArrayHasKey('error', Style_Presets::save_preset('p21', 'too many'));
        // Overwriting an existing one at the cap still works.
        $this->assertArrayHasKey('saved', Style_Presets::save_preset('p7', 'updated'));
        $this->assertCount(20, Style_Presets::get_all());
    }

    public function test_multibyte_clamp_does_not_corrupt(): void
    {
        $name  = str_repeat('ü', 70);   // over NAME_MAX=64 chars
        $hints = str_repeat('я', 1100); // over HINTS_MAX=1024 chars
        $res = Style_Presets::save_preset($name, $hints);
        $this->assertArrayHasKey('saved', $res);
        $saved = Style_Presets::get_all()[0];
        $this->assertSame(64, mb_strlen($saved['name']));
        $this->assertSame(1024, mb_strlen($saved['hints']));
        $this->assertTrue(mb_check_encoding($saved['name'], 'UTF-8'));
        $this->assertTrue(mb_check_encoding($saved['hints'], 'UTF-8'));
    }

    public function test_delete_removes_and_unknown_name_errors_with_list(): void
    {
        Style_Presets::save_preset('Blog tone', 'soft');
        $this->assertArrayHasKey('deleted', Style_Presets::delete_preset('blog TONE'));
        $this->assertSame([], Style_Presets::get_all());
        $err = Style_Presets::delete_preset('nope');
        $this->assertArrayHasKey('error', $err);

        // delete returns the canonical stored casing, not the caller's
        Style_Presets::save_preset('Blog tone', 'soft');
        $res = Style_Presets::delete_preset('blog TONE');
        $this->assertSame('Blog tone', $res['deleted']);
    }

    public function test_delete_unknown_lists_available_names(): void
    {
        Style_Presets::save_preset('a', 'x');
        Style_Presets::save_preset('b', 'y');
        $err = Style_Presets::delete_preset('zzz');
        $this->assertStringContainsString('a', $err['error']);
        $this->assertStringContainsString('b', $err['error']);
    }

    public function test_deleting_last_preset_removes_option(): void
    {
        Style_Presets::save_preset('only', 'one');
        Style_Presets::delete_preset('only');
        $this->assertArrayNotHasKey(\SeoAgent\Options::STYLE_PRESETS, $GLOBALS['wp_options_store']);
    }
}
