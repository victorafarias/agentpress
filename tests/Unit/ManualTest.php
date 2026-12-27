<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Installer\Probe;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * As páginas do manual para quem cuida do site. O que elas citam precisa existir: nomes da tela, arquivos,
 * ferramentas e páginas. Os comandos dos blocos sh são executados sobre o pacote, em tools/pacote/conferir.mjs.
 */
final class ManualTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    /** Criados pelo sistema ou pela pessoa dentro da pasta de dados. */
    private const DATA = ['', '/config.php', '/storage/logs', '/storage/copias', '/atualizacao'];

    /** @return iterable<string, array{string, string}> */
    public static function pages(): iterable
    {
        foreach (['pt-BR', 'en'] as $l) {
            foreach (glob(self::ROOT . "/docs/manual/$l/*.md") ?: [] as $f) {
                yield $l . ' ' . basename($f) => [$l, $f];
            }
        }
    }

    #[DataProvider('pages')]
    public function testCitesOnlyWhatExists(string $locale, string $file): void
    {
        $text = (string) file_get_contents($file);
        self::assertStringNotContainsString('—', $text);
        $prose = (string) preg_replace('/^```.*?^```$/ms', '', $text);

        $labels = $this->labels($locale);
        preg_match_all('/\*\*(.+?)\*\*/', $prose, $m);
        self::assertSame([], array_values(array_diff($m[1], $labels)), 'em negrito, mas não é um nome da tela');

        preg_match_all('/\]\(([^)#]+)(#[^)]*)?\)/', $prose, $m);
        foreach ($m[1] as $link) {
            self::assertFileExists(dirname($file) . '/' . $link);
        }

        $code = '';
        foreach (['Tools', 'Mcp', 'Plugins'] as $d) {
            foreach (glob(self::ROOT . "/core/src/$d/*.php") ?: [] as $f) {
                $code .= file_get_contents($f);
            }
        }
        preg_match_all('/`([^`\n]+)`/', $prose, $m);
        foreach ($m[1] as $c) {
            if (preg_match('#^agentpress-dados(/.*)?$#D', $c, $x) === 1) {
                self::assertContains($x[1] ?? '', self::DATA, $c);
            } elseif (str_starts_with($c, 'agentpress/')) {
                self::assertFileExists(self::ROOT . '/' . substr($c, 11), $c);
            } elseif (preg_match('/^[a-z]+(_[a-z]+)+$/D', $c) === 1 && !in_array($c, Probe::EXTENSIONS, true) && $c !== 'public_html') {
                self::assertStringContainsString($c, $code, "$c não é ferramenta nem código de erro");
            }
        }
    }

    public function testBothLanguagesSayTheSame(): void
    {
        $names = static fn (string $l): array => array_map(basename(...), glob(self::ROOT . "/docs/manual/$l/*.md") ?: []);
        self::assertSame($names('en'), $names('pt-BR'));
        foreach ($names('en') as $n) {
            [$pt, $en] = array_map(static fn (string $l): string => (string) file_get_contents(self::ROOT . "/docs/manual/$l/$n"), ['pt-BR', 'en']);
            // Mesma estrutura: títulos, listas, tabelas e links na mesma ordem.
            $shape = static function (string $s): array {
                preg_match_all('/^(#+|- |\d+\. |\| |```\w*)|\]\(([^)]+)\)/m', $s, $m);

                return $m[0];
            };
            self::assertSame($shape($en), $shape($pt), $n);
            self::assertFileDoesNotExist(self::ROOT . "/docs/manual/en/agentes/$n", 'o guide_read acharia só um dos dois');
        }
        // Os comandos executados são os mesmos nos dois idiomas, fora o nome dado ao programa.
        $sh = static function (string $l) use ($names): array {
            $out = [];
            foreach ($names($l) as $n) {
                preg_match_all('/^```(?:sh|apache|toml|json)\n(.*?)^```$/ms', (string) file_get_contents(self::ROOT . "/docs/manual/$l/$n"), $m);
                $out = [...$out, ...str_replace(['meu-site', '"teste"'], ['my-site', '"test"'], $m[1])];
            }

            return $out;
        };
        self::assertNotSame([], $sh('en'));
        self::assertSame($sh('en'), $sh('pt-BR'));
    }

    public function testRequirementsAndFirewallRuleMatchTheCode(): void
    {
        $install = (string) file_get_contents(self::ROOT . '/docs/manual/en/install.md');
        preg_match('/with the extensions (.*)\./', $install, $m);
        preg_match_all('/`(\w+)`/', $m[1] ?? '', $x);
        self::assertSame([...Probe::EXTENSIONS, 'gd', 'imagick'], $x[1]);
        $rule = trim((string) preg_replace('/^#.*\n/m', '', (string) file_get_contents(self::ROOT . '/tools/firewall-excecao.conf')));
        self::assertStringContainsString($rule, (string) file_get_contents(self::ROOT . '/docs/manual/en/troubleshooting.md'));
    }

    /** @return list<string> */
    private function labels(string $locale): array
    {
        $out = [];
        foreach (['painel', 'ajustes', 'cookies', 'instalador', 'sistema'] as $f) {
            $texts = require self::ROOT . "/core/lang/$locale/$f.php";
            self::assertIsArray($texts);
            foreach ($texts as $t) {
                self::assertIsString($t);
                $out[] = $t;
            }
        }

        return $out;
    }
}
