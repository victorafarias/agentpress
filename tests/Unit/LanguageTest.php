<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use PHPUnit\Framework\TestCase;

/** Nenhum texto visível sem tradução: mesmas chaves e parâmetros nos dois idiomas, e nada fixo nos modelos. */
final class LanguageTest extends TestCase
{
    private const ROOT = __DIR__ . '/../..';

    public function testBothLanguagesHaveTheSameKeysAndParameters(): void
    {
        $pt = $this->load('pt-BR');
        $en = $this->load('en');
        self::assertSame([], array_values(array_diff(array_keys($pt), array_keys($en))), 'faltam em inglês');
        self::assertSame([], array_values(array_diff(array_keys($en), array_keys($pt))), 'faltam em português');
        foreach ($pt as $k => $text) {
            self::assertNotSame('', trim($text), $k);
            self::assertSame($this->params($text), $this->params($en[$k]), "parâmetros diferentes em $k");
            self::assertSame(substr_count($text, '|'), substr_count($en[$k], '|'), "plural diferente em $k");
            self::assertDoesNotMatchRegularExpression('/\{\w+,|\{#/', $text . $en[$k], "plural se escreve com barra: $k");
            self::assertStringNotContainsString('—', $text . $en[$k], $k);
        }
    }

    public function testEveryKeyUsedExists(): void
    {
        $keys = $this->load('pt-BR');
        $missing = [];
        foreach ($this->files(['core/src', 'panel/src', 'installer/src'], 'php') + $this->files(['panel/templates', 'installer/templates', 'themes'], 'twig') as $f => $code) {
            preg_match_all("/(?:\\bt\\(|->t\\(|estado\\('\\w+', |m\\.(?:vazio|campo)\\([^)]*?)'([a-z0-9_]+(?:\\.[a-z0-9_:-]+)+)'/", $code, $m);
            foreach ($m[1] as $k) {
                // Terminada em "_" ou ".": o resto vem de uma variável, então basta existir a família.
                $family = preg_match('/[_.]$/', $k) === 1 && array_filter(array_keys($keys), static fn (string $x): bool => str_starts_with($x, $k)) !== [];
                if (!isset($keys[$k]) && !$family) {
                    $missing[] = $f . ': ' . $k;
                }
            }
        }
        self::assertSame([], $missing);
    }

    /** Erro de ferramenta ensina: cada código tem o que houve e o próximo passo. Textos do tema também existem. */
    public function testEveryToolErrorTeachesAndEveryThemeTextExists(): void
    {
        $keys = $this->load('pt-BR');
        $missing = [];
        foreach ($this->files(['core/src'], 'php') as $f => $code) {
            preg_match_all("/new ToolError\\(\\s*'([a-z_]+)'/", $code, $m);
            // Terminado em "_": o resto do código vem de uma variável, então vale a família inteira.
            foreach ($m[1] as $k) {
                $codes = str_ends_with($k, '_') ? array_values(array_filter(array_keys($keys), static fn (string $x): bool => str_starts_with($x, "tool.$k") && !str_ends_with($x, '.next'))) : ["tool.$k"];
                self::assertNotSame([], $codes, $k);
                foreach (array_merge($codes, array_map(static fn (string $x): string => $x . '.next', $codes)) as $key) {
                    isset($keys[$key]) || $missing[] = "$f: $key";
                }
            }
        }
        foreach ($this->files(['themes'], 'twig') as $f => $code) {
            preg_match_all("/\\btext\\('([a-z_]+)'/", $code, $m);
            foreach ($m[1] as $k) {
                isset($keys["site.$k"]) || $missing[] = "$f: site.$k";
            }
        }
        self::assertSame([], $missing);
    }

    public function testTemplatesHaveNoFixedText(): void
    {
        $found = [];
        foreach ($this->files(['panel/templates', 'installer/templates', 'themes'], 'twig') as $f => $code) {
            $clean = (string) preg_replace(['/\{#.*?#\}/s', '/\{% block classe %\}.*?\{% endblock %\}/s', '/\{%.*?%\}/s', '/\{\{.*?\}\}/s', '#<(script|style|svg)\b.*?</\1>#s', '/<[^>]*>/s', '/&[a-z]+;/'], ' ', $code);
            if (preg_match_all('/[A-Za-zÀ-ú]{3,}/u', $clean, $m) > 0) {
                $words = array_diff($m[0], ['AgentPress', 'SMTP']);
                if ($words !== []) {
                    $found[] = $f . ': ' . implode(' ', $words);
                }
            }
            if (preg_match_all('/\b(?:alt|title|placeholder|aria-label)="([^"{]*[A-Za-zÀ-ú]{3,}[^"{]*)"/u', (string) preg_replace('/\{%.*?%\}/s', '', $code), $m) > 0) {
                $found[] = $f . ': ' . implode(' | ', $m[1]);
            }
        }
        self::assertSame([], $found);
    }

    public function testDatesAndNumbersFollowEachLanguage(): void
    {
        self::assertSame('1.234,5', Formatter::number(1234.5, 'pt-BR', 1));
        self::assertSame('1,234.5', Formatter::number(1234.5, 'en', 1));
        self::assertSame('9 de dezembro de 2026', Formatter::date('2026-12-09 12:00:00', 'pt-BR', 'UTC', 'long'));
        self::assertSame('December 9, 2026', Formatter::date('2026-12-09 12:00:00', 'en', 'UTC', 'long'));
        self::assertSame('8 dez, 22:30', Formatter::date('2026-12-09 01:30:00', 'pt-BR', 'America/Sao_Paulo', 'datetime'));
        $t = new Translator(self::ROOT . '/core/lang');
        self::assertSame('1 agente ativo', $t->t('agents.state_active', ['n' => 1]));
        self::assertSame('3 active agents', $t->t('agents.state_active', ['n' => 3], 'en'));
    }

    /** @return array<string, string> */
    private function load(string $locale): array
    {
        $all = [];
        foreach (glob(self::ROOT . "/core/lang/$locale/*.php") ?: [] as $f) {
            $part = require $f;
            self::assertIsArray($part);
            foreach ($part as $k => $v) {
                self::assertIsString($v);
                self::assertArrayNotHasKey($k, $all, "chave repetida: $k");
                $all[(string) $k] = $v;
            }
        }

        return $all;
    }

    /** @return list<string> */
    private function params(string $s): array
    {
        preg_match_all('/\{(\w+)\}/', $s, $m);
        $p = array_unique($m[1]);
        sort($p);

        return $p;
    }

    /**
     * @param list<string> $dirs
     *
     * @return array<string, string>
     */
    private function files(array $dirs, string $ext): array
    {
        $out = [];
        foreach ($dirs as $d) {
            if (!is_dir(self::ROOT . '/' . $d)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT . '/' . $d, \FilesystemIterator::SKIP_DOTS));
            /** @var \SplFileInfo $f */
            foreach ($it as $f) {
                if ($f->getExtension() === $ext) {
                    $out[substr($f->getPathname(), strlen(self::ROOT) + 1)] = (string) file_get_contents($f->getPathname());
                }
            }
        }

        return $out;
    }
}
