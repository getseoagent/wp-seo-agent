<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Prompt_Library;

final class PromptLibraryTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store'] = [];
    }

    public function test_empty_by_default(): void
    {
        $this->assertSame([], Prompt_Library::get_all());
    }

    public function test_save_round_trips_and_trims(): void
    {
        $res = Prompt_Library::save_prompt('  E-E-A-T pass ', "  rewrite for expertise\nadd author credentials  ");
        $this->assertArrayHasKey('saved', $res);
        $this->assertSame('E-E-A-T pass', $res['saved']['name']);
        $all = Prompt_Library::get_all();
        $this->assertCount(1, $all);
        $this->assertSame('E-E-A-T pass', $all[0]['name']);
        $this->assertStringContainsString('author credentials', $all[0]['prompt']);
        $this->assertNotSame('', $all[0]['updated_at']);
    }

    public function test_empty_name_or_prompt_rejected(): void
    {
        $this->assertArrayHasKey('error', Prompt_Library::save_prompt('', 'do things'));
        $this->assertArrayHasKey('error', Prompt_Library::save_prompt('name', '   '));
        $this->assertSame([], Prompt_Library::get_all());
    }

    public function test_overwrite_by_name_is_case_insensitive(): void
    {
        Prompt_Library::save_prompt('FAQ Booster', 'v1');
        Prompt_Library::save_prompt('faq booster', 'v2');
        $all = Prompt_Library::get_all();
        $this->assertCount(1, $all);
        $this->assertSame('faq booster', $all[0]['name']); // last write wins, new casing
        $this->assertSame('v2', $all[0]['prompt']);
    }

    public function test_count_cap_rejected_without_writing(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->assertArrayHasKey('saved', Prompt_Library::save_prompt("p$i", "body $i"));
        }
        $res = Prompt_Library::save_prompt('overflow', 'nope');
        $this->assertArrayHasKey('error', $res);
        $this->assertCount(30, Prompt_Library::get_all());
    }

    public function test_prompt_capped_at_2000_chars(): void
    {
        Prompt_Library::save_prompt('big', str_repeat('a', 2500));
        $this->assertSame(2000, mb_strlen(Prompt_Library::get_all()[0]['prompt']));
    }

    public function test_delete_present_and_absent(): void
    {
        Prompt_Library::save_prompt('keep', 'x');
        Prompt_Library::save_prompt('drop', 'y');
        $this->assertSame(['deleted' => 'drop'], Prompt_Library::delete_prompt('DROP')); // case-insensitive
        $this->assertCount(1, Prompt_Library::get_all());
        $absent = Prompt_Library::delete_prompt('ghost');
        $this->assertArrayHasKey('error', $absent); // not-found error, lists available
    }
}
