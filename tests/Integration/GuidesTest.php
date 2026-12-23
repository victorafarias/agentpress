<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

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
        $ids = [];
        $tools = array_column(Data::maps(['t' => array_map(static fn ($t): array => ['name' => $t->name], self::$site->get(\AgentPress\Mcp\ToolRegistry::class)->all())], 't'), 'name');
        foreach ($m as [, $tool, $json]) {
            self::assertContains($tool, $tools);
            foreach ($ids as $k => $v) {
                $json = str_replace('"' . $k . '"', '"' . $v . '"', $json);
            }
            self::assertJson($json, "$topic: $tool");
            $r = self::$site->ok($tool, Json::map($json), str_starts_with($tool, 'member_') ? self::$site->agent('Recepção', ['content:read', 'inbox:read', 'people:manage']) : null);
            foreach (['changeset_id', 'entry_id', 'form_id', 'job_id', 'plugin'] as $k) {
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
