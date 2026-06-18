<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;
use SeoAgent\Prompt_Library;

final class RestControllerPromptLibraryTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_options_store']      = [];
        $GLOBALS['_seoagent_test_params'] = [];
    }

    private function req(array $params): \WP_REST_Request
    {
        $GLOBALS['_seoagent_test_params'] = $params;
        return new \WP_REST_Request();
    }

    public function test_get_returns_prompts_key(): void
    {
        Prompt_Library::save_prompt('p1', 'body');
        $res  = REST_Controller::handle_get_prompt_library();
        $data = $res->get_data();
        $this->assertArrayHasKey('prompts', $data);
        $this->assertCount(1, $data['prompts']);
    }

    public function test_save_persists_and_returns_saved(): void
    {
        $res  = REST_Controller::handle_save_prompt($this->req(['name' => 'E-E-A-T', 'prompt' => 'rewrite for expertise']));
        $data = $res->get_data();
        $this->assertArrayHasKey('saved', $data);
        $this->assertSame(200, $res->get_status());
        $this->assertSame('E-E-A-T', Prompt_Library::get_all()[0]['name']);
    }

    public function test_save_empty_returns_400(): void
    {
        $res = REST_Controller::handle_save_prompt($this->req(['name' => '', 'prompt' => '']));
        $this->assertArrayHasKey('error', $res->get_data());
        $this->assertSame(400, $res->get_status());
    }

    public function test_delete_returns_deleted_and_400_on_absent(): void
    {
        Prompt_Library::save_prompt('drop', 'x');
        $ok = REST_Controller::handle_delete_prompt($this->req(['name' => 'drop']));
        $this->assertArrayHasKey('deleted', $ok->get_data());
        $this->assertSame(200, $ok->get_status());

        $absent = REST_Controller::handle_delete_prompt($this->req(['name' => 'ghost']));
        $this->assertArrayHasKey('error', $absent->get_data());
        $this->assertSame(400, $absent->get_status());
    }
}
