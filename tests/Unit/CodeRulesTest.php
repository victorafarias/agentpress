<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Regras do projeto que uma revisão esquece e uma busca não. */
final class CodeRulesTest extends TestCase
{
    /** Sem o modificador D, "$" aceita uma quebra de linha no fim: "/caminho\n" passaria por endereço válido. */
    public function testChecksReachTheRealEndOfTheText(): void
    {
        $loose = [];
        foreach ($this->code() as $f => $code) {
            foreach (explode("\n", $code) as $n => $line) {
                if ((str_contains($line, 'preg_match(') || str_contains($line, "\$re = '")) && preg_match("/\\$[\\/#~](?![a-zA-Z]*D)[a-zA-Z]*'/", $line) === 1) {
                    $loose[] = $f . ':' . ($n + 1);
                }
            }
        }
        self::assertSame([], $loose, 'Acrescente o modificador D à expressão.');
    }

    /** Trocar de versão do protocolo ou de biblioteca não pode espalhar mudanças pelo sistema. */
    public function testTheMcpLibraryStaysBehindItsAdapter(): void
    {
        $out = [];
        foreach ($this->code() as $f => $code) {
            if (!str_starts_with($f, 'core/src/Mcp/Sdk/') && preg_match('/^use Mcp\\\\/m', $code) === 1) {
                $out[] = $f;
            }
        }
        self::assertSame([], $out);
    }

    /** @return iterable<string, string> */
    private function code(): iterable
    {
        $root = dirname(__DIR__, 2);
        foreach (['core/src', 'panel/src', 'installer/src'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS)) as $f) {
                $path = str_replace('\\', '/', (string) $f);
                if (str_ends_with($path, '.php')) {
                    yield substr($path, strlen(str_replace('\\', '/', $root)) + 1) => (string) file_get_contents($path);
                }
            }
        }
    }
}
