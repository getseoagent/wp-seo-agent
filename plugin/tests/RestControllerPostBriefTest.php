<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;

final class RestControllerPostBriefTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['_postmeta_store'] = [];
    }

    private function existingPost(): \Closure
    {
        return static fn( int $id ): object => (object) [ 'ID' => $id, 'post_type' => 'post' ];
    }

    public function test_set_brief_handler_persists_and_echoes(): void
    {
        $res = REST_Controller::handle_set_post_brief(7, ['instructions' => 'emphasize lab testing'], $this->existingPost());
        $this->assertSame(['post_id' => 7, 'instructions' => 'emphasize lab testing', 'saved' => true], $res);
        $this->assertSame('emphasize lab testing', \SeoAgent\Post_Brief::get(7));
    }

    public function test_set_brief_over_budget_returns_error_shape(): void
    {
        $res = REST_Controller::handle_set_post_brief(7, ['instructions' => str_repeat('a', 1501)], $this->existingPost());
        $this->assertArrayHasKey('error', $res);
        $this->assertSame('', \SeoAgent\Post_Brief::get(7));
    }

    public function test_clear_brief_handler(): void
    {
        \SeoAgent\Post_Brief::set(7, 'x');
        $res = REST_Controller::handle_clear_post_brief(7, $this->existingPost());
        $this->assertSame(['post_id' => 7, 'cleared' => true], $res);
        $this->assertSame('', \SeoAgent\Post_Brief::get(7));
    }

    public function test_set_brief_with_missing_instructions_clears(): void
    {
        \SeoAgent\Post_Brief::set(7, 'pre-existing');
        $res = REST_Controller::handle_set_post_brief(7, [], $this->existingPost()); // no 'instructions' key
        $this->assertSame(['post_id' => 7, 'instructions' => '', 'saved' => true], $res);
        $this->assertSame('', \SeoAgent\Post_Brief::get(7));
    }

    public function test_set_brief_on_missing_post_returns_error(): void
    {
        $missing = static fn( int $id ): ?object => null;
        $res = REST_Controller::handle_set_post_brief(999, ['instructions' => 'x'], $missing);
        $this->assertArrayHasKey('error', $res);
        $this->assertSame('', \SeoAgent\Post_Brief::get(999));
    }

    public function test_clear_brief_on_missing_post_returns_error(): void
    {
        $missing = static fn( int $id ): ?object => null;
        $res = REST_Controller::handle_clear_post_brief(999, $missing);
        $this->assertArrayHasKey('error', $res);
    }

    public function test_summary_includes_brief(): void
    {
        \SeoAgent\Post_Brief::set(7, 'page note');
        $loader  = static fn( int $id ): object => (object) [
            'ID' => 7, 'post_title' => 'T', 'post_name' => 't', 'post_status' => 'publish',
            'post_modified' => '', 'post_content' => 'body',
        ];
        $adapter = new class implements \SeoAgent\Adapters\Seo_Fields_Adapter {
            public function get_seo_title(int $post_id): ?string       { return null; }
            public function get_seo_description(int $post_id): ?string { return null; }
            public function get_focus_keyword(int $post_id): ?string   { return null; }
            public function get_og_title(int $post_id): ?string        { return null; }
            public function name(): string { return 'none'; }
            public function set_seo_title(int $post_id, string $value): void {}
            public function set_seo_description(int $post_id, string $value): void {}
            public function set_focus_keyword(int $post_id, string $value): void {}
            public function set_og_title(int $post_id, string $value): void {}
            public function supports(string $field): bool { return false; }
        };
        $payload = REST_Controller::handle_get_post_summary(7, $loader, $adapter);
        $this->assertSame('page note', $payload['brief']);
    }
}
