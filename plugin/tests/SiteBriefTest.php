<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Site_Brief;

final class SiteBriefTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store'] = [];
    }

    public function test_empty_by_default(): void
    {
        $this->assertSame([], Site_Brief::get());
        $this->assertTrue(Site_Brief::is_empty());
    }

    public function test_save_sanitizes_and_round_trips_short_fields(): void
    {
        $ok = Site_Brief::save(['niche' => '  CBD oils  ', 'tone' => 'friendly', 'audience' => '']);
        $this->assertTrue($ok);
        $b = Site_Brief::get();
        $this->assertSame('CBD oils', $b['niche']);
        $this->assertSame('friendly', $b['tone']);
        $this->assertArrayNotHasKey('audience', $b);
        $this->assertFalse(Site_Brief::is_empty());
    }

    public function test_list_fields_split_on_newlines_trim_and_cap(): void
    {
        $many = implode("\n", array_map(fn($i) => "term$i", range(1, 60)));
        $ok = Site_Brief::save(['preferred_terms' => "a\n\n  b ", 'banned_phrases' => $many]);
        $this->assertTrue($ok);
        $b = Site_Brief::get();
        $this->assertSame(['a', 'b'], $b['preferred_terms']);
        $this->assertCount(50, $b['banned_phrases']);
    }

    public function test_rejects_oversize_payload(): void
    {
        $huge = str_repeat('x', 300);
        $list = implode("\n", array_fill(0, 50, $huge)); // 50 * 300 well over 4 KB
        $ok = Site_Brief::save(['banned_phrases' => $list, 'notes' => str_repeat('y', 2000)]);
        $this->assertFalse($ok);
        // nothing persisted on rejection
        $this->assertTrue(Site_Brief::is_empty());
    }

    public function test_multibyte_cap_does_not_corrupt(): void
    {
        // 151 × 2-byte chars = 302 bytes, over the 300-byte cap → must cut on a
        // char boundary, stay valid UTF-8, and persist (save returns true).
        $long = str_repeat('ü', 151);
        $ok = Site_Brief::save(['niche' => $long]);
        $this->assertTrue($ok);
        $b = Site_Brief::get();
        $this->assertNotEmpty($b['niche']);
        $this->assertTrue(mb_check_encoding($b['niche'], 'UTF-8'));
    }
}
