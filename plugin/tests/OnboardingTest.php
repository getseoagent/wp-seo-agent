<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Onboarding;

final class OnboardingTest extends TestCase
{
    /** @return array<string,mixed> */
    private function make_status(array $over = []): array
    {
        return array_merge([
            'api_key_set'      => false,
            'seo_plugin_label' => 'RankMath',
            'brief_filled'     => false,
            'has_change'       => false,
        ], $over);
    }

    public function test_steps_reflect_status_done_flags(): void
    {
        $steps = Onboarding::steps($this->make_status([
            'api_key_set'  => true,
            'brief_filled' => false,
            'has_change'   => true,
        ]));
        $by = [];
        foreach ($steps as $s) {
            $by[$s['key']] = $s;
        }
        $this->assertTrue($by['api_key']['done']);
        $this->assertTrue($by['seo_plugin']['done']);   // always done
        $this->assertFalse($by['site_brief']['done']);
        $this->assertTrue($by['first_change']['done']);
        $this->assertCount(4, $steps);
    }

    public function test_seo_plugin_step_carries_label_as_info(): void
    {
        $steps = Onboarding::steps($this->make_status(['seo_plugin_label' => 'Yoast SEO']));
        $info = '';
        foreach ($steps as $s) {
            if ('seo_plugin' === $s['key']) {
                $info = $s['info'];
            }
        }
        $this->assertStringContainsString('Yoast SEO', $info);
    }

    public function test_done_count_and_is_complete(): void
    {
        $this->assertSame(1, Onboarding::done_count($this->make_status())); // only seo_plugin
        $this->assertFalse(Onboarding::is_complete($this->make_status()));
        $all = $this->make_status(['api_key_set' => true, 'brief_filled' => true, 'has_change' => true]);
        $this->assertSame(4, Onboarding::done_count($all));
        $this->assertTrue(Onboarding::is_complete($all));
    }

    public function test_plugin_label_maps_known_slugs_and_falls_back(): void
    {
        $this->assertSame('RankMath', Onboarding::plugin_label('rank-math'));
        $this->assertStringContainsString('built-in', Onboarding::plugin_label('rankmath'));
        $this->assertSame('Yoast SEO', Onboarding::plugin_label('yoast'));
        $this->assertSame('All in One SEO', Onboarding::plugin_label('aioseo'));
        $this->assertSame('SEOPress', Onboarding::plugin_label('seopress'));
        $this->assertStringContainsString('built-in', Onboarding::plugin_label('none'));
        $this->assertStringContainsString('built-in', Onboarding::plugin_label('anything-else'));
    }

    public function test_render_panel_blank_when_complete(): void
    {
        $all = $this->make_status(['api_key_set' => true, 'brief_filled' => true, 'has_change' => true]);
        $this->assertSame('', Onboarding::render_panel($all, 'https://x/dismiss'));
    }

    public function test_render_panel_shows_count_steps_and_dismiss(): void
    {
        $html = Onboarding::render_panel($this->make_status(['api_key_set' => true]), 'https://x/dismiss');
        $this->assertNotSame('', $html);
        $this->assertStringContainsString('2 / 4', $html);                 // api_key + seo_plugin done
        $this->assertStringContainsString('https://x/dismiss', $html);     // dismiss link
        $this->assertStringContainsString('Fill your Site Brief', $html);  // a pending step label
        $this->assertStringContainsString('✓', $html);
        $this->assertStringContainsString('○', $html);
    }
}
