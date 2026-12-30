<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Unit\DiffTest;

/** O que um pacote mostra a quem vai aprovar: em resumo, onde mudou; por inteiro, tudo que mudou. */
final class ReviewChangesetTest extends IntegrationTestCase
{
    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Revisão', 'reason' => 'Teste.']), 'changeset_id');
    }

    /** @return array<string, array<string, mixed>> por campo */
    private static function changes(string $cs, string $item, bool $full = false): array
    {
        $items = Data::maps(self::$site->ok('changeset_get', ['changeset_id' => $cs, 'item' => $item] + ($full ? ['full' => true] : [])), 'items');
        self::assertCount(1, $items);

        return array_column(Data::maps($items[0], 'changes'), null, 'field');
    }

    /** O teste de aceite pedido. */
    public function testTheLastLineOfALongSheet(): void
    {
        $css = '';
        for ($i = 0; strlen($css) < 30_000; ++$i) {
            $css .= ".cartao-$i {\n  margin: {$i}px;\n}\n\n";
        }
        $before = $css . '.preco { font-weight: 600; }';
        $after = $css . '.preco { font-weight: 700; }';
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'custom_css' => $before]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'custom_css' => $after]);

        $short = self::$site->ok('changeset_get', ['changeset_id' => $cs]);
        self::assertSame(['custom_css' => ['field' => 'custom_css', 'change' => 'changed', 'before' => '.preco { font-weight: 600; }', 'after' => '.preco { font-weight: 700; }', 'line' => substr_count($after, "\n") + 1]], self::changes($cs, 'theme:site'));
        self::assertLessThan(2000, strlen(Json::encode($short)), 'o resumo continua curto');

        $full = self::changes($cs, 'site', true);
        self::assertSame(['custom_css'], array_keys($full));
        $diff = Data::str($full['custom_css'], 'diff');
        self::assertSame($after, DiffTest::apply($before, $diff));
        self::assertLessThan(300, strlen($diff), 'só o trecho que mudou');
        self::assertArrayNotHasKey('before', $full['custom_css']);

        $h = (new Browser(self::$site))->login()->get('/painel/historico/' . $cs)->text();
        self::assertStringContainsString('font-weight: 700', $h, 'o painel mostra o mesmo pedaço');
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testWhatIsNewHasItsContent(): void
    {
        $cs = self::open();
        $template = "<article class=\"miolo\">\n  <h1>{{ entry.title }}</h1>\n  {{ content() }}\n</article>";
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'custom-novo', 'template' => $template, 'css' => ".miolo { margin: 0; }\n.x { margin: 0; }"]);
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/novo', 'label' => 'Novo', 'template' => '<p>{{ props.texto }}</p>', 'css' => 'p { margin: 0; }', 'schema' => ['type' => 'object', 'properties' => ['texto' => ['type' => 'string', 'title' => 'Texto']]], 'example' => ['texto' => 'Oi']]);
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Nova', 'path' => '/nova', 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>Um.</p><p>Dois.</p>']]]]), 'entry_id');
        self::$site->ok('redirect_save', ['changeset_id' => $cs, 'from' => '/velho', 'to' => '/nova']);

        self::assertSame('<article class="miolo"> <h1>{{ entry.title }}</h1> {{ content() }} </article>', self::changes($cs, 'template:custom-novo')['template']['after']);
        self::assertSame('<p>{{ props.texto }}</p>', self::changes($cs, 'site/novo')['template']['after']);
        self::assertSame([], self::changes($cs, $id), 'de uma página nova, o resumo diz só o título e o endereço');

        self::assertSame($template, DiffTest::apply('', Data::str(self::changes($cs, 'custom-novo', true)['template'], 'diff')));
        self::assertSame('added', self::changes($cs, 'custom-novo', true)['css']['change']);
        $page = self::changes($cs, $id, true);
        self::assertSame('Nova', $page['title']['after']);
        self::assertSame(['added'], array_values(array_unique(array_column($page, 'change'))));
        self::assertStringContainsString('<p>Um.</p><p>Dois.</p>', Json::encode($page));
        self::assertSame('/nova', self::changes($cs, 'redirect:/velho', true)['to']['after'], 'o que não tem versões também');

        $all = Data::maps(self::$site->ok('changeset_get', ['changeset_id' => $cs, 'full' => true]), 'items');
        self::assertCount(4, $all);
        self::assertCount(1, self::changes($cs, Data::str($all[0], 'revision'), true) === [] ? [] : [1]);
        $e = self::$site->call('changeset_get', ['changeset_id' => $cs, 'item' => 'nada'])->data;
        self::assertSame('changeset_item_not_found', Data::str($e, 'error.code'));
        self::assertStringContainsString('template:custom-novo', Json::encode($e));
    }

    public function testManyChangesAreCounted(): void
    {
        $cs = self::open();
        $blocks = array_map(static fn (int $n): array => ['component' => 'core/text', 'props' => ['html' => "<p>Parte $n.</p>"]], range(1, 30));
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Muitas', 'path' => '/muitas', 'blocks' => $blocks]), 'entry_id');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $cs = self::open();
        $now = Data::maps(self::$site->ok('content_get', ['entry_id' => $id]), 'blocks');
        self::$site->ok('content_patch_blocks', ['changeset_id' => $cs, 'entry_id' => $id, 'ops' => array_map(static fn (array $b): array => ['op' => 'set', 'block' => $b['id'], 'path' => 'props.html', 'value' => '<p>Outra parte.</p>'], $now)]);
        $i = Data::maps(self::$site->ok('changeset_get', ['changeset_id' => $cs]), 'items')[0];
        self::assertSame([20, 10], [count(Data::maps($i, 'changes')), $i['more_changes']]);
        self::assertCount(30, self::changes($cs, $id, true));
    }
}
