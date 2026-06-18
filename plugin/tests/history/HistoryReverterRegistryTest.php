<?php
declare(strict_types=1);

namespace SeoAgent\Tests\History;

use PHPUnit\Framework\TestCase;
use SeoAgent\History\History_Reverter;
use SeoAgent\History\History_Reverter_Registry;

final class HistoryReverterRegistryTest extends TestCase
{
    public function test_register_and_resolve_by_target_type(): void
    {
        $registry = new History_Reverter_Registry();
        $reverter = new class implements History_Reverter {
            public function target_type(): string { return 'redirect'; }
            public function revert(object $row): array { return ['status' => 'rolled_back']; }
        };

        $registry->register($reverter);

        $this->assertSame($reverter, $registry->for('redirect'));
    }

    public function test_for_returns_null_when_unknown_target_type(): void
    {
        $registry = new History_Reverter_Registry();
        $this->assertNull($registry->for('menu'));
    }

    public function test_register_overrides_existing(): void
    {
        $registry = new History_Reverter_Registry();
        $a = new class implements History_Reverter {
            public function target_type(): string { return 'post'; }
            public function revert(object $row): array { return []; }
        };
        $b = new class implements History_Reverter {
            public function target_type(): string { return 'post'; }
            public function revert(object $row): array { return []; }
        };
        $registry->register($a);
        $registry->register($b);

        $this->assertSame($b, $registry->for('post'));
    }
}
