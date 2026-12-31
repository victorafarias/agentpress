<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Mcp\ToolError;
use AgentPress\Support\TextEdits;
use PHPUnit\Framework\TestCase;

final class TextEditsTest extends TestCase
{
    public function testOnlyThePassageChanges(): void
    {
        $text = "a\r\n\tç  b \n$1 \\1 {x}\n";
        self::assertSame(['t' => "a\r\n\tç  \$0 \\2 \n$1 \\1 {x}\n"], TextEdits::apply(['t' => $text], [['old_text' => 'b', 'new_text' => '$0 \\2']], 'ler'), 'nada em new_text é interpretado');
        self::assertSame(['t' => "a\r\n\t\n"], TextEdits::apply(['t' => $text], [['old_text' => "ç  b \n$1 \\1 {x}", 'new_text' => '']], 'ler'));
        self::assertSame([], TextEdits::apply(['t' => $text], [], 'ler'), 'o que não mudou não volta');
    }

    public function testOverlappingPassagesAreMoreThanOne(): void
    {
        try {
            TextEdits::apply(['t' => "x\ncontent: \"---\""], [['old_text' => '--', 'new_text' => '+']], 'ler');
            self::fail('aceitou');
        } catch (ToolError $e) {
            self::assertSame(['edit' => 0, 'field' => 't', 'n' => 2, 'read' => 'ler'], $e->params);
            self::assertSame(['problems' => [['edit' => 0, 'field' => 't', 'found' => 2, 'lines' => [2, 2]]]], $e->details);
        }
    }
}
