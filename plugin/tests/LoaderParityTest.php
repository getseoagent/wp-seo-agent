<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Guard against the production loader (seo-agent.php) drifting behind the test
 * bootstrap.
 *
 * Root cause of three separate prod incidents (v1.3.0 Site_Brief/Style_Presets,
 * v1.4.0 Image_Fixes_Reverter + Image_Fixes_Writer): a new class file was added
 * to tests/bootstrap.php but NOT require_once'd by seo-agent.php. CI stayed green
 * (bootstrap loaded the class) while production fatalled on the missing class.
 *
 * Invariant: every includes/ file the test bootstrap loads MUST also be reachable
 * from the prod loader — directly require_once'd by seo-agent.php OR transitively
 * pulled in by a file that is. If this test fails, add the missing require_once to
 * seo-agent.php.
 */
final class LoaderParityTest extends TestCase
{
    /**
     * Statically resolve the transitive set of includes/ files reachable from an
     * entry file via require/include of `SEO_AGENT_DIR . 'includes/…'` (root-relative)
     * and `__DIR__ . '/…'` (file-relative). No code is executed.
     *
     * @return list<string> includes/…​.php paths relative to the plugin root
     */
    private static function reachable_closure(string $entry, string $root): array
    {
        $seen  = [];
        $queue = [$entry];
        while ($queue !== []) {
            $abs = realpath((string) array_shift($queue));
            if ($abs === false || isset($seen[$abs])) {
                continue;
            }
            $seen[$abs] = true;
            $src = (string) file_get_contents($abs);
            $dir = dirname($abs);
            // SEO_AGENT_DIR . 'includes/…' — root-relative.
            if (preg_match_all("#SEO_AGENT_DIR\s*\.\s*'(includes/[^']+\.php)'#", $src, $m)) {
                foreach ($m[1] as $rel) {
                    $queue[] = $root . '/' . $rel;
                }
            }
            // __DIR__ . '/…' — relative to the requiring file's directory.
            if (preg_match_all("#__DIR__\s*\.\s*'(/[^']+\.php)'#", $src, $m2)) {
                foreach ($m2[1] as $rel) {
                    $queue[] = $dir . $rel;
                }
            }
        }
        $out = [];
        foreach (array_keys($seen) as $abs) {
            $rel = ltrim(str_replace($root, '', $abs), '/');
            if (str_starts_with($rel, 'includes/')) {
                $out[] = $rel;
            }
        }
        $out = array_values(array_unique($out));
        sort($out);
        return $out;
    }

    /**
     * includes/ paths a file references directly via require/include.
     *
     * @return list<string>
     */
    private static function direct_includes(string $file): array
    {
        $src = (string) file_get_contents($file);
        preg_match_all('#(?:require|include)(?:_once)?[^;]*?(includes/[A-Za-z0-9_/\-]+\.php)#', $src, $m);
        $paths = array_values(array_unique($m[1]));
        sort($paths);
        return $paths;
    }

    public function test_prod_loader_covers_every_class_the_test_bootstrap_loads(): void
    {
        $root = (string) realpath(dirname(__DIR__));
        $prod = self::reachable_closure($root . '/seo-agent.php', $root);
        $boot = self::direct_includes($root . '/tests/bootstrap.php');

        // Sanity: a broken regex (matching nothing) must not let the guard pass silently.
        $this->assertGreaterThan(20, count($prod), 'prod loader closure matched too few includes/ files — regex/closure likely broken');
        $this->assertGreaterThan(10, count($boot), 'test bootstrap matched too few includes/ requires — regex likely broken');

        $missing = array_values(array_diff($boot, $prod));

        $this->assertSame(
            [],
            $missing,
            "These includes/ files are loaded by tests/bootstrap.php but are NOT reachable from the prod "
            . "loader seo-agent.php (neither directly nor transitively). They will FATAL in production while "
            . "CI stays green. Add the missing require_once to seo-agent.php:\n  " . implode("\n  ", $missing)
        );
    }
}
