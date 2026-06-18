<?php
declare(strict_types=1);

namespace SeoAgent\Tests;

use PHPUnit\Framework\TestCase;
use SeoAgent\REST_Controller;
use WP_REST_Request;

/**
 * Block 6 — REST surface for the broken-links audit + repair.
 *
 * Mirrors the Block 5 idiom in RestControllerWritesTest: the static
 * handle_* methods are exercised directly with array params + an injected
 * auditor/applier double, and the shared permission gate (permit_admin_or_jwt)
 * is asserted separately. There is no nonce mechanism in this controller —
 * apply endpoints are gated by permit_admin_or_jwt, same as Block 5's
 * menu/apply-repair and redirects/apply-collapse.
 *
 * @group rest
 */
final class RestControllerLinksTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['_seoagent_test_caps']    = false;
        $GLOBALS['_seoagent_test_headers'] = [];
    }

    /**
     * GET links/audit happy path — handler emits Link_Audit::to_array(),
     * which carries `summary` + `samples`.
     */
    public function test_handle_links_audit_returns_summary_and_samples(): void
    {
        $issue = new \SeoAgent\Links\Link_Issue(
            post_id:         11,
            post_title:      'Hello',
            original_url:    'https://example.test/old/',
            classification:  'chain_url',
            terminal_url:    'https://example.test/new/',
            original_status: 301,
            terminal_status: 200,
            link_text:       'old link',
        );

        $audit = new \SeoAgent\Links\Link_Audit(
            scanned_posts:      3,
            unique_urls:        7,
            cached_hits:        2,
            cold_probes:        5,
            probe_cap_hit:      false,
            issues:             [$issue],
            samples:            [$issue],
            errors:             [],
            remaining_uncached: 0,
        );

        $auditor = new class($audit) {
            public function __construct(private \SeoAgent\Links\Link_Audit $a) {}
            public function audit(array $post_types): \SeoAgent\Links\Link_Audit
            {
                return $this->a;
            }
        };

        $result = REST_Controller::handle_links_audit([], $auditor);

        $this->assertTrue($result['ok']);
        $this->assertArrayHasKey('summary', $result);
        $this->assertArrayHasKey('samples', $result);
        $this->assertSame(3, $result['summary']['scanned_posts']);
        $this->assertSame(1, $result['summary']['issues_by_type']['chain_url']);
        $this->assertCount(1, $result['samples']);
        $this->assertSame('chain_url', $result['samples'][0]['issue_type']);
    }

    public function test_handle_links_audit_returns_error_on_exception(): void
    {
        $auditor = new class {
            public function audit(array $post_types): \SeoAgent\Links\Link_Audit
            {
                throw new \RuntimeException('db boom');
            }
        };

        $result = REST_Controller::handle_links_audit([], $auditor);

        $this->assertFalse($result['ok']);
        $this->assertSame('audit_failed', $result['error']);
        $this->assertStringContainsString('db boom', $result['message']);
    }

    /**
     * The read-only audit endpoint is gated by permit_admin_or_jwt — with no
     * admin capability and no service JWT the request is rejected.
     */
    public function test_links_audit_rejected_without_admin_capability(): void
    {
        $GLOBALS['_seoagent_test_caps'] = false;
        $this->assertFalse(REST_Controller::permit_admin_or_jwt(new WP_REST_Request()));
    }

    /**
     * The apply endpoint shares the same gate — an anonymous request (no
     * admin cookie / capability, no bearer token) is rejected.
     */
    public function test_links_apply_repair_rejected_without_auth(): void
    {
        $GLOBALS['_seoagent_test_caps']    = false;
        $GLOBALS['_seoagent_test_headers'] = [];
        $this->assertFalse(REST_Controller::permit_admin_or_jwt(new WP_REST_Request()));
    }

    public function test_handle_links_apply_repair_rejects_unsupported_issue_type(): void
    {
        $result = REST_Controller::handle_links_apply_repair(
            ['issue_type' => 'broken_internal', 'scope' => 'all'],
        );

        $this->assertFalse($result['ok']);
        $this->assertSame('unsupported_issue_type', $result['error']);
    }

    public function test_handle_links_apply_repair_rejects_unsupported_scope(): void
    {
        $result = REST_Controller::handle_links_apply_repair(
            ['issue_type' => 'chain_url', 'scope' => 'changed'],
        );

        $this->assertFalse($result['ok']);
        $this->assertSame('unsupported_scope', $result['error']);
    }

    /**
     * Happy path — chain_url + all scope dispatches to the applier and
     * returns its envelope, which carries `applied` + `rows`.
     */
    public function test_handle_links_apply_repair_happy_path_returns_applied_and_rows(): void
    {
        $applier = new class {
            public function apply_all_chain_url(): array
            {
                return [
                    'ok'      => true,
                    'job_id'  => 'job-links-1',
                    'applied' => 2,
                    'skipped' => 0,
                    'failed'  => 0,
                    'rows'    => [
                        ['post_id' => 11, 'original_url' => 'https://o/', 'outcome' => 'applied', 'new_url' => 'https://n/'],
                        ['post_id' => 12, 'original_url' => 'https://o2/', 'outcome' => 'applied', 'new_url' => 'https://n2/'],
                    ],
                ];
            }
        };

        $result = REST_Controller::handle_links_apply_repair(
            ['issue_type' => 'chain_url', 'scope' => 'all'],
            $applier,
        );

        $this->assertTrue($result['ok']);
        $this->assertArrayHasKey('applied', $result);
        $this->assertArrayHasKey('rows', $result);
        $this->assertSame(2, $result['applied']);
        $this->assertCount(2, $result['rows']);
    }
}
