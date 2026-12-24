<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Update\Swap;
use PHPUnit\Framework\TestCase;

/** A troca de versão convive com visitas que a desfazem no mesmo instante. */
final class SwapTest extends TestCase
{
    private string $public;

    protected function setUp(): void
    {
        $this->public = sys_get_temp_dir() . '/agentpress-troca-' . bin2hex(random_bytes(4));
        foreach (['a', 'b', 'c'] as $d) {
            mkdir($this->public . '/agentpress/' . $d, 0o755, true);
            file_put_contents($this->public . '/agentpress/' . $d . '/um.php', '<?php');
            file_put_contents($this->public . '/agentpress/' . $d . '/texto.txt', '');
        }
    }

    protected function tearDown(): void
    {
        Swap::remove($this->public . '/agentpress-nova');
        if (is_dir($this->public . '/agentpress')) {
            rename($this->public . '/agentpress', $this->public . '/agentpress-nova');
            Swap::remove($this->public . '/agentpress-nova');
        }
        rmdir($this->public);
    }

    public function testListsOnlyThePhpFiles(): void
    {
        $all = iterator_to_array(Swap::scripts($this->public . '/agentpress'), false);
        sort($all);
        self::assertSame(array_map(fn (string $d): string => $this->public . "/agentpress/$d/um.php", ['a', 'b', 'c']), $all);
    }

    public function testAVisitThatMovesTheFolderEndsTheListWithoutAnError(): void
    {
        $seen = 0;
        foreach (Swap::scripts($this->public . '/agentpress') as $f) {
            ++$seen;
            rename($this->public . '/agentpress', $this->public . '/agentpress-nova');
        }
        self::assertSame(1, $seen);
        self::assertSame([], iterator_to_array(Swap::scripts($this->public . '/agentpress'), false), 'entre as duas renomeações, a pasta nem existe');
    }
}
