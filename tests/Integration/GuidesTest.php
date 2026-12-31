<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Security\Secrets;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tools\Guides;
use PHPUnit\Framework\Attributes\DataProvider;

/** Todo exemplo dos guias é executado, na ordem, como um agente faria. */
final class GuidesTest extends IntegrationTestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function guides(): iterable
    {
        foreach (['en', 'pt-BR'] as $l) {
            foreach (glob(__DIR__ . "/../../docs/manual/$l/agentes/*.md") ?: [] as $f) {
                yield $l . ' ' . basename($f, '.md') => [$l, basename($f, '.md')];
            }
        }
    }

    #[DataProvider('guides')]
    public function testExamplesWork(string $locale, string $topic): void
    {
        $text = self::$site->get(Guides::class)->read($topic, $locale) ?? '';
        self::assertStringNotContainsString('—', $text);
        self::assertGreaterThan(0, preg_match_all('/^```json ([a-z_]+)\n(.*?)^```$/ms', $text, $m, PREG_SET_ORDER));
        // O que só o proprietário faz no painel, e o guia de formulários manda pedir.
        self::$site->get(Settings::class)->set('forms.remote_hosts', 'api.example.com');
        self::$site->get(Settings::class)->set('fonts.provider', 'google');
        self::$site->get(Settings::class)->set('forms.turnstile_site_key', '0x4AAAexemplo');
        self::$site->get(Settings::class)->set('forms.turnstile_secret', 'segredo-de-teste');
        foreach (['CHAVE_CADASTRO', 'SIGNUP_KEY'] as $name) {
            self::$site->get(Secrets::class)->set($name, 'chave-de-teste-123');
        }
        $ids = [];
        // Os arquivos de um plugin aparecem um por bloco de código, com o caminho no lugar do nome da ferramenta.
        preg_match_all('/^```[a-z]+ ([a-zA-Z0-9_\/-]+\.[a-z]+)\n(.*?)^```$/ms', $text, $f, PREG_SET_ORDER);
        $files = array_map(static fn (array $x): array => ['path' => $x[1], 'text' => $x[2]], $f);
        $tools = array_column(Data::maps(['t' => array_map(static fn ($t): array => ['name' => $t->name], self::$site->get(\AgentPress\Mcp\ToolRegistry::class)->all())], 't'), 'name');
        foreach ($m as [, $tool, $json]) {
            self::assertContains($tool, $tools);
            foreach ($ids as $k => $v) {
                $json = str_replace('"' . $k . '"', '"' . $v . '"', $json);
            }
            self::assertJson($json, "$topic: $tool");
            $args = Json::map($json);
            if (($args['files'] ?? null) === 'EVERY_FILE_ABOVE') {
                $args['files'] = $files;
            }
            $r = self::$site->ok($tool, $args, str_starts_with($tool, 'member_') ? self::$site->agent('Recepção', ['content:read', 'inbox:read', 'people:manage']) : null);
            if ($tool === 'plugin_write') {
                self::assertSame(['ok' => true], $r['check'], 'o exemplo passa sem erros nem avisos');
            }
            foreach (['changeset_id', 'entry_id', 'form_id', 'job_id', 'plugin', 'revision'] as $k) {
                if (is_string($r[$k] ?? null)) {
                    $ids[strtoupper($k)] = $r[$k];
                }
            }
        }
    }

    public function testBothLanguagesHaveTheSameGuidesAndCalls(): void
    {
        $g = self::$site->get(Guides::class);
        $en = array_keys($g->topics('en'));
        self::assertSame($en, array_keys($g->topics('pt-BR')));
        foreach ($en as $t) {
            $calls = static function (string $l) use ($g, $t): array {
                preg_match_all('/^```json ([a-z_]+)$/m', (string) $g->read($t, $l), $m);

                return $m[1];
            };
            self::assertSame($calls('en'), $calls('pt-BR'), $t);
        }
        foreach ($g->topics('en') as $t => $summary) {
            self::assertNotSame('', $summary, $t);
            self::assertStringNotContainsString('#', $summary, $t);
        }
    }
}
