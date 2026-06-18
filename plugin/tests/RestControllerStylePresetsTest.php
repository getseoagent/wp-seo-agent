<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;
use SeoAgent\Style_Presets;

final class RestControllerStylePresetsTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']       = [];
        $GLOBALS['_seoagent_test_params']  = [];
    }

    public function test_get_returns_presets(): void
    {
        Style_Presets::save_preset('Blog tone', 'soft');
        $res = REST_Controller::handle_get_style_presets();
        $this->assertSame(200, $res->get_status());
        $data = $res->get_data();
        $this->assertCount(1, $data['presets']);
        $this->assertSame('Blog tone', $data['presets'][0]['name']);
    }

    public function test_save_persists_and_returns_entry(): void
    {
        $GLOBALS['_seoagent_test_params'] = ['name' => 'Cards', 'hints' => 'short, punchy'];
        $req = new WP_REST_Request();
        $res = REST_Controller::handle_save_style_preset($req);
        $this->assertSame(200, $res->get_status());
        $this->assertSame('Cards', $res->get_data()['saved']['name']);
        $this->assertSame(['Cards'], Style_Presets::names());
    }

    public function test_save_error_maps_to_400(): void
    {
        $GLOBALS['_seoagent_test_params'] = ['name' => '', 'hints' => 'x'];
        $req = new WP_REST_Request();
        $res = REST_Controller::handle_save_style_preset($req);
        $this->assertSame(400, $res->get_status());
        $this->assertArrayHasKey('error', $res->get_data());
    }

    public function test_delete_removes_and_unknown_is_400(): void
    {
        Style_Presets::save_preset('a', 'x');
        $GLOBALS['_seoagent_test_params'] = ['name' => 'a'];
        $req = new WP_REST_Request();
        $res = REST_Controller::handle_delete_style_preset($req);
        $this->assertSame(200, $res->get_status());
        $this->assertSame([], Style_Presets::get_all());

        $res2 = REST_Controller::handle_delete_style_preset($req);
        $this->assertSame(400, $res2->get_status());
    }

    public function test_chat_payload_includes_names_only_when_set(): void
    {
        $payload = REST_Controller::build_chat_payload('hi', 'sess-1');
        $this->assertArrayNotHasKey('style_preset_names', $payload);

        Style_Presets::save_preset('Blog tone', 'secret sauce hints');
        $payload = REST_Controller::build_chat_payload('hi', 'sess-1');
        $this->assertSame(['Blog tone'], $payload['style_preset_names']);
        // Names ONLY — bodies must not ride along on every chat turn.
        $this->assertStringNotContainsString('secret sauce', wp_json_encode($payload));
    }
}
