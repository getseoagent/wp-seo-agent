<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use SeoAgent\Menus\Menu_Auditor;
use SeoAgent\Menus\Menu_Audit;
use SeoAgent\Menus\Menu_Item_Issue;
use SeoAgent\Redirects\Redirect_Graph;
use SeoAgent\Redirects\Redirect_Rule;
use SeoAgent\URL_Status_Checker;

final class MenuAuditorTest extends TestCase {

    /**
     * Build a Menu_Auditor with closure fakes. Defaults are no-ops so each
     * test can override only the fixtures it cares about.
     *
     * @param list<object>                $menus
     * @param array<int, list<object>>    $items_by_menu
     * @param array<int, object>          $posts
     * @param array<string, object>       $terms          keyed by "{id}:{taxonomy}"
     * @param list<string>                $registered_post_types
     */
    private function build_auditor(
        array $menus = array(),
        array $items_by_menu = array(),
        array $posts = array(),
        array $terms = array(),
        array $registered_post_types = array( 'post', 'page' ),
        ?Redirect_Graph $graph = null,
        ?URL_Status_Checker $checker = null
    ): Menu_Auditor {
        $graph   ??= new Redirect_Graph( array() );
        $checker ??= $this->build_checker( array() );

        return new Menu_Auditor(
            get_menus: static fn (): array => $menus,
            get_items: static function ( int $menu_id ) use ( $items_by_menu ): array {
                return $items_by_menu[ $menu_id ] ?? array();
            },
            get_post: static function ( int $id ) use ( $posts ): ?object {
                return $posts[ $id ] ?? null;
            },
            get_term: static function ( int $id, string $taxonomy ) use ( $terms ): ?object {
                $key = "{$id}:{$taxonomy}";
                return $terms[ $key ] ?? null;
            },
            get_post_types: static fn (): array => $registered_post_types,
            graph_builder:  static fn (): Redirect_Graph => $graph,
            status_checker: $checker,
        );
    }

    /**
     * @param array<string, int> $url_to_code
     */
    private function build_checker( array $url_to_code ): URL_Status_Checker {
        $http  = static function ( string $url, array $args ) use ( $url_to_code ): array {
            $code = $url_to_code[ $url ] ?? 200;
            return array( 'response' => array( 'code' => $code ), 'headers' => array(), 'body' => '' );
        };
        $cache = array(
            'get' => static fn ( string $key ): mixed => false,
            'set' => static fn ( string $key, mixed $value, int $ttl ): bool => true,
        );
        return new URL_Status_Checker( $http, $cache, static fn ( int $ms ): null => null );
    }

    private function nav_item(
        int $id,
        string $type,
        int $object_id,
        string $url,
        string $title = 'Item',
        int $menu_order = 0,
        int $parent = 0,
        string $object = '',
        string $tax = ''
    ): object {
        $o                   = new \stdClass();
        $o->ID               = $id;
        $o->type             = $type;       // 'post_type' | 'taxonomy' | 'custom' | 'post_type_archive'
        $o->object_id        = $object_id;
        $o->url              = $url;
        $o->title            = $title;
        $o->menu_order       = $menu_order;
        $o->menu_item_parent = $parent;
        $o->object           = $object;     // post type slug or taxonomy name
        $o->taxonomy         = $tax;
        return $o;
    }

    private function published_post( int $id ): object {
        $p              = new \stdClass();
        $p->ID          = $id;
        $p->post_status = 'publish';
        return $p;
    }

    private function trashed_post( int $id ): object {
        $p              = new \stdClass();
        $p->ID          = $id;
        $p->post_status = 'trash';
        return $p;
    }

    private function chain_rule( string $from, string $to ): Redirect_Rule {
        static $id = 1;
        // Normalize source URL to match what production Source classes do before
        // constructing a Redirect_Rule — graph keys are normalized (slash-stripped).
        return new Redirect_Rule(
            source_url:    Redirect_Rule::normalize_url( $from ),
            target_url:    $to,
            status_code:   301,
            plugin_source: 'redirection',
            raw_row_id:    $id++,
            enabled:       true
        );
    }

    public function test_empty_when_no_menus(): void {
        $auditor = $this->build_auditor();
        $audit   = $auditor->run();

        $this->assertInstanceOf( Menu_Audit::class, $audit );
        $this->assertSame( 0, $audit->total_menus );
        $this->assertSame( 0, $audit->total_items );
        $this->assertSame( array(), $audit->samples );
    }

    public function test_healthy_published_post_item_emits_no_issue(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item = $this->nav_item( 10, 'post_type', 100, 'https://example.test/healthy/', 'Healthy', 0, 0, 'post' );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            posts:         array( 100 => $this->published_post( 100 ) ),
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->total_menus );
        $this->assertSame( 1, $audit->total_items );
        $this->assertSame( 0, $audit->orphan_post_count );
        $this->assertSame( array(), $audit->samples );
    }

    public function test_orphan_post_when_object_missing(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item = $this->nav_item( 10, 'post_type', 999, 'https://example.test/gone/', 'Gone', 0, 0, 'post' );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            posts:         array(), // 999 returns null
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->orphan_post_count );
        $this->assertCount( 1, $audit->samples );
        $this->assertSame( 'orphan_post', $audit->samples[0]->issue_type );
        $this->assertSame( 'remove', $audit->samples[0]->suggested_action );
    }

    public function test_orphan_post_when_status_trashed(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item = $this->nav_item( 10, 'post_type', 50, 'https://example.test/x/', 'X', 0, 0, 'post' );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            posts:         array( 50 => $this->trashed_post( 50 ) ),
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->orphan_post_count );
        $this->assertStringContainsString( 'trash', $audit->samples[0]->reason );
    }

    public function test_chain_url_when_custom_url_is_chain_head(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item = $this->nav_item( 11, 'custom', 0, 'https://example.test/old/', 'Old' );

        $graph = new Redirect_Graph( array(
            $this->chain_rule( 'https://example.test/old/', 'https://example.test/new/' ),
        ) );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            graph:         $graph,
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->chain_url_count );
        $this->assertSame( 'chain_url', $audit->samples[0]->issue_type );
        $this->assertSame( 'repoint', $audit->samples[0]->suggested_action );
        // canonical_target() normalizes targets by stripping trailing slashes
        // (per Redirect_Rule::normalize_url), so collapse() emits "/new" not "/new/".
        $this->assertSame( 'https://example.test/new', $audit->samples[0]->suggested_url );
    }

    public function test_broken_url_when_custom_url_404(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item = $this->nav_item( 12, 'custom', 0, 'https://example.test/dead/', 'Dead' );

        // canonical() normalizes the URL (strips trailing slash) before passing to the checker.
        $checker = $this->build_checker( array( 'https://example.test/dead' => 404 ) );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            checker:       $checker,
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->broken_url_count );
        $this->assertSame( 'broken_url', $audit->samples[0]->issue_type );
        $this->assertSame( 'manual', $audit->samples[0]->suggested_action );
        $this->assertSame( 404, $audit->samples[0]->status_code );
    }

    public function test_duplicate_within_same_menu(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $a    = $this->nav_item( 20, 'custom', 0, 'https://example.test/dup/', 'Dup A' );
        $b    = $this->nav_item( 21, 'custom', 0, 'https://example.test/dup/', 'Dup B' );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $a, $b ) ),
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->duplicate_count );
        // The *second* occurrence is the one flagged (first is canonical).
        $this->assertSame( 21, $audit->samples[0]->menu_item_id );
        $this->assertSame( 'duplicate', $audit->samples[0]->issue_type );
    }

    public function test_chain_url_wins_over_broken_url_when_both_apply(): void {
        // Custom item whose URL is a redirect-chain head — even if it also
        // looks 404 on direct HEAD, the chain_url branch fires first.
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item = $this->nav_item( 30, 'custom', 0, 'https://example.test/legacy/', 'Legacy' );

        $graph = new Redirect_Graph( array(
            $this->chain_rule( 'https://example.test/legacy/', 'https://example.test/new/' ),
        ) );

        // Also a 404 status — but chain_url wins.
        $checker = $this->build_checker( array( 'https://example.test/legacy/' => 404 ) );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            graph:         $graph,
            checker:       $checker,
        );

        $audit = $auditor->run();
        $this->assertSame( 'chain_url', $audit->samples[0]->issue_type );
        $this->assertSame( 1, $audit->chain_url_count );
        $this->assertSame( 0, $audit->broken_url_count );
    }

    public function test_post_type_archive_orphan_when_post_type_unregistered(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item = $this->nav_item( 40, 'post_type_archive', 0, 'https://example.test/products/', 'Products', 0, 0, 'products' );

        $auditor = $this->build_auditor(
            menus:                 array( $menu ),
            items_by_menu:         array( 1 => array( $item ) ),
            registered_post_types: array( 'post', 'page' ), // 'products' is gone
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->orphan_post_count );
        $this->assertSame( 'orphan_post', $audit->samples[0]->issue_type );
        $this->assertStringContainsString( 'post_type', $audit->samples[0]->reason );
    }

    public function test_sample_caps_at_five(): void {
        $menu  = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $items = array();
        for ( $i = 0; $i < 8; $i++ ) {
            $items[] = $this->nav_item( 100 + $i, 'post_type', 1000 + $i, "https://example.test/orphan-{$i}/", "Orphan {$i}", 0, 0, 'post' );
        }

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => $items ),
            posts:         array(), // all orphans
        );

        $audit = $auditor->run();
        $this->assertSame( 8, $audit->orphan_post_count );
        $this->assertCount( 5, $audit->samples );
    }

    public function test_sample_diversity_picks_one_of_each_type_when_available(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );

        // 1 orphan + 1 chain_url + 1 broken_url + 1 duplicate-pair.
        $orphan = $this->nav_item( 1, 'post_type', 9999, 'https://example.test/orphan/', 'Orphan', 0, 0, 'post' );
        $chain  = $this->nav_item( 2, 'custom', 0, 'https://example.test/chain/', 'Chain' );
        $broken = $this->nav_item( 3, 'custom', 0, 'https://example.test/dead/', 'Dead' );
        $dup_a  = $this->nav_item( 4, 'custom', 0, 'https://example.test/dup/', 'A' );
        $dup_b  = $this->nav_item( 5, 'custom', 0, 'https://example.test/dup/', 'B' );

        $graph = new Redirect_Graph( array(
            $this->chain_rule( 'https://example.test/chain/', 'https://example.test/new/' ),
        ) );

        // canonical() normalizes the URL (strips trailing slash) before passing to the checker.
        $checker = $this->build_checker( array( 'https://example.test/dead' => 404 ) );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $orphan, $chain, $broken, $dup_a, $dup_b ) ),
            graph:         $graph,
            checker:       $checker,
        );

        $audit       = $auditor->run();
        $issue_types = array_map( static fn ( Menu_Item_Issue $i ): string => $i->issue_type, $audit->samples );
        $this->assertContains( 'orphan_post', $issue_types );
        $this->assertContains( 'chain_url', $issue_types );
        $this->assertContains( 'broken_url', $issue_types );
        $this->assertContains( 'duplicate', $issue_types );
    }

    /**
     * Proves that canonical() strips trailing slashes to match the graph's
     * normalized (slash-stripped) index — would have FAILED on the pre-fix
     * canonical() which preserved the slash in the lookup key.
     */
    public function test_chain_url_matches_trailing_slash_variant(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        // Menu item URL has trailing slash — as WordPress typically stores it.
        $item = $this->nav_item( 50, 'custom', 0, 'https://example.test/old/', 'Old' );

        // Graph is keyed by the normalized (slash-stripped) source URL.
        $norm_source = Redirect_Rule::normalize_url( 'https://example.test/old/' ); // => 'https://example.test/old'
        $graph       = new Redirect_Graph( array(
            new Redirect_Rule(
                source_url:    $norm_source,
                target_url:    'https://example.test/new',
                status_code:   301,
                plugin_source: 'redirection',
                raw_row_id:    9901,
                enabled:       true
            ),
        ) );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            graph:         $graph,
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->chain_url_count );
        $this->assertSame( 'chain_url', $audit->samples[0]->issue_type );
        $this->assertSame( 'https://example.test/new', $audit->samples[0]->suggested_url );
    }

    public function test_orphan_term_when_term_missing(): void {
        $menu = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        // taxonomy nav-menu item pointing to a term that does not exist.
        $item = $this->nav_item( 60, 'taxonomy', 99, 'https://example.test/cat/gone/', 'Gone', 0, 0, 'category', 'category' );

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            terms:         array(), // 99:category returns null
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->orphan_term_count );
        $this->assertCount( 1, $audit->samples );
        $this->assertSame( 'orphan_term', $audit->samples[0]->issue_type );
        $this->assertSame( 'remove', $audit->samples[0]->suggested_action );
    }

    public function test_orphan_post_when_status_draft(): void {
        $menu    = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item    = $this->nav_item( 70, 'post_type', 60, 'https://example.test/draft/', 'Draft', 0, 0, 'post' );
        $draft   = new \stdClass();
        $draft->ID          = 60;
        $draft->post_status = 'draft';

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            posts:         array( 60 => $draft ),
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->orphan_post_count );
        $this->assertSame( 'orphan_post', $audit->samples[0]->issue_type );
        $this->assertStringContainsString( 'draft', $audit->samples[0]->reason );
    }

    public function test_orphan_post_when_status_private(): void {
        $menu    = (object) array( 'term_id' => 1, 'name' => 'Primary' );
        $item    = $this->nav_item( 80, 'post_type', 70, 'https://example.test/private/', 'Private', 0, 0, 'post' );
        $private = new \stdClass();
        $private->ID          = 70;
        $private->post_status = 'private';

        $auditor = $this->build_auditor(
            menus:         array( $menu ),
            items_by_menu: array( 1 => array( $item ) ),
            posts:         array( 70 => $private ),
        );

        $audit = $auditor->run();
        $this->assertSame( 1, $audit->orphan_post_count );
        $this->assertSame( 'orphan_post', $audit->samples[0]->issue_type );
        $this->assertStringContainsString( 'private', $audit->samples[0]->reason );
    }
}
