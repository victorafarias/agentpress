<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** Mudar um valor em um texto longo, ou em dados estruturados, sem reenviar o resto. */
final class EditByPassageTest extends IntegrationTestCase
{
    private static function open(string $title = 'Trecho'): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => $title, 'reason' => 'Teste.']), 'changeset_id');
    }

    private static function publish(string $cs): void
    {
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    /** @param array<string, mixed> $in */
    private static function error(string $tool, array $in, string $code): string
    {
        $e = self::$site->call($tool, $in)->data;
        self::assertSame($code, Data::str($e, 'error.code'), Json::encode($e));

        return Json::encode($e);
    }

    /** CSS de verdade, com comentários, linhas em branco, acentos e espaços no fim das linhas: é o que não pode mudar. */
    private static function sheet(string $class, int $bytes): string
    {
        $out = "/* Ajustes do site: não apague */\n\n";
        for ($i = 0; strlen($out) < $bytes - 90; ++$i) {
            $out .= ".$class-$i {\n\tmargin: {$i}px;  \n\n  content: \"a  b, é $i\";\n}\n";
        }

        return $out . ".$class-preco { --lado: 20rem; }\n.$class-fim { color: inherit; }";
    }

    /** O teste de aceite pedido. */
    public function testOneValueChangesInALongSheetWithAShortCall(): void
    {
        $css = self::sheet('ajuste', 37_000);
        self::assertGreaterThan(36_900, strlen($css));
        $cs = self::open();
        $base = Data::str(self::$site->ok('theme_update', ['changeset_id' => $cs, 'custom_css' => $css, 'base_css' => self::sheet('base', 3000)]), 'revision');
        self::publish($cs);
        $t = self::$site->ok('theme_get');
        self::assertSame([$base, $css], [$t['revision'], Data::str($t, 'theme.custom_css')]);

        $cs = self::open();
        $call = ['changeset_id' => $cs, 'base_revision' => $base, 'css_edits' => [['sheet' => 'custom_css', 'old_text' => 'lado: 20rem', 'new_text' => 'lado: 18rem']]];
        self::assertLessThan(200, strlen(Json::encode($call)));
        $r = self::$site->ok('theme_update', $call);
        self::assertSame(strlen($css), $r['custom_css_bytes']);
        self::assertSame($css, Data::str(self::$site->ok('theme_get'), 'theme.custom_css'), 'o site ainda não mudou');
        $want = str_replace('lado: 20rem', 'lado: 18rem', $css);
        $t = self::$site->ok('theme_get', ['changeset_id' => $cs]);
        self::assertSame([$r['revision'], $want], [$t['revision'], Data::str($t, 'theme.custom_css')], 'o resto fica byte a byte igual');
        self::publish($cs);
        $t = self::$site->ok('theme_get');
        self::assertSame($want, Data::str($t, 'theme.custom_css'));
        self::assertSame(self::sheet('base', 3000), Data::str($t, 'theme.base_css'), 'a outra folha não muda');
    }

    public function testARepeatedOrMissingPassageSavesNothingAndSaysHowManyThereAre(): void
    {
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'custom_css' => ".a { margin: 1px; }\n.b { margin: 1px; }\n.c { padding: 2px; }"]);
        self::publish($cs);
        $base = Data::str(self::$site->ok('theme_get'), 'revision');
        $cs = self::open();
        $edit = static fn (array ...$e): array => ['changeset_id' => $cs, 'base_revision' => $base, 'css_edits' => array_map(static fn (array $x): array => ['sheet' => 'custom_css', 'old_text' => $x[0], 'new_text' => $x[1]], $e)];

        $e = self::error('theme_update', $edit(['margin: 1px', 'margin: 3px']), 'edit_text_mismatch');
        self::assertStringContainsString('aparece 2 vezes', $e);
        self::assertStringContainsString('"found":2,"lines":[1,2]', $e);
        $e = self::error('theme_update', $edit(['margin: 9px', 'margin: 3px']), 'edit_text_mismatch');
        self::assertStringContainsString('aparece 0 vezes', $e);
        // Uma edição boa não entra sozinha, e o erro fala de cada uma das outras.
        $e = self::error('theme_update', $edit(['padding: 2px', 'padding: 4px'], ['x-nada', 'y'], [': 1px', ': 2px']), 'edit_text_mismatch');
        self::assertStringContainsString('"edit":1,"field":"custom_css","found":0', $e);
        self::assertStringContainsString('"edit":2,"field":"custom_css","found":2', $e);
        self::assertSame([], Data::maps(self::$site->ok('changeset_get', ['changeset_id' => $cs]), 'items'));

        // Em ordem, uma sobre a outra, e nas duas folhas.
        self::error('theme_update', ['changeset_id' => $cs, 'css_edits' => [['sheet' => 'custom_css', 'old_text' => '.c', 'new_text' => '.d']]], 'base_revision_needed');
        self::error('theme_update', $edit(['.c', '.d']) + ['custom_css' => '.x { margin: 0; }'], 'invalid_theme');
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'base_css' => '.z { margin: 0; }']);
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'base_revision' => $base, 'css_edits' => [
            ['sheet' => 'custom_css', 'old_text' => '.a { margin: 1px; }', 'new_text' => '.a { margin: 5px; }'], ['sheet' => 'custom_css', 'old_text' => 'margin: 1px', 'new_text' => 'margin: 6px'],
            ['sheet' => 'base_css', 'old_text' => '.z', 'new_text' => '.y'],
        ]]);
        $t = Data::map(self::$site->ok('theme_get', ['changeset_id' => $cs]), 'theme');
        self::assertSame([".a { margin: 5px; }\n.b { margin: 6px; }\n.c { padding: 2px; }", '.y { margin: 0; }'], [$t['custom_css'], $t['base_css']]);
        // As regras de sempre valem para o resultado.
        self::assertStringContainsString('custom_css', self::error('theme_update', $edit(['padding: 2px', 'position: fixed']), 'invalid_theme'));

        // Outra pessoa publica antes: nada entra, mesmo que o trecho continue lá.
        $other = self::open('Outra pessoa');
        self::$site->ok('theme_update', ['changeset_id' => $other, 'custom_css' => ".c { padding: 2px; }\n.novo { margin: 0; }"]);
        self::publish($other);
        $e = self::error('theme_update', $edit(['padding: 2px', 'padding: 4px']), 'revision_conflict');
        self::assertStringContainsString('theme_get', $e);
        $now = Data::str(self::$site->ok('theme_get'), 'revision');
        self::assertStringContainsString('revision_conflict', self::error('theme_update', ['base_revision' => $now] + $edit(['padding: 2px', 'padding: 4px']), 'revision_conflict'), 'este pacote partiu da versão antiga');
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testTheCssOfATemplate(): void
    {
        $cs = self::open();
        $css = self::sheet('modelo', 4000);
        self::error('template_save', ['changeset_id' => $cs, 'name' => 'post', 'css_edits' => [['old_text' => 'a', 'new_text' => 'b']]], 'edit_text_mismatch');
        $r = self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'page', 'template' => '<article class="miolo modelo-1">{{ content() }}</article>', 'css' => $css]);
        self::assertSame('saved', $r['result']);
        self::assertArrayNotHasKey('css', self::$site->ok('template_save', ['name' => 'page']), 'no site ainda vale o do tema base');
        self::publish($cs);
        $now = self::$site->ok('template_save', ['name' => 'page']);
        self::assertSame([$css, $r['revision'], false], [$now['css'], $now['revision'], $now['saved']]);

        $cs = self::open();
        $edit = ['changeset_id' => $cs, 'name' => 'page', 'css_edits' => [['old_text' => 'lado: 20rem', 'new_text' => 'lado: 18rem']]];
        self::error('template_save', $edit, 'base_revision_needed');
        self::error('template_save', $edit + ['base_revision' => $cs], 'revision_not_found');
        self::error('template_save', $edit + ['base_revision' => $now['revision'], 'css' => 'a { margin: 0; }'], 'invalid_template');
        self::$site->ok('template_save', $edit + ['base_revision' => $now['revision']]);
        $t = self::$site->ok('template_save', ['name' => 'page', 'changeset_id' => $cs]);
        self::assertSame([str_replace('lado: 20rem', 'lado: 18rem', $css), $now['template'], false], [$t['css'], $t['template'], $t['saved']]);
        self::assertSame($css, self::$site->ok('template_save', ['name' => 'page'])['css']);
        self::assertStringContainsString('"found":0', self::error('template_save', $edit + ['base_revision' => $t['revision']], 'edit_text_mismatch'));
        self::publish($cs);
    }

    public function testOneValueOfTheStructuredData(): void
    {
        $offer = static fn (string $p): array => ['@type' => 'Offer', 'price' => $p, 'priceCurrency' => 'BRL'];
        $data = [['@type' => 'Product', 'name' => 'Curso', 'offers' => [$offer('49.00'), $offer('99.00')]]];
        $cs = self::open();
        $id = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Curso', 'path' => '/curso', 'seo' => ['description' => 'O curso.', 'structured_data' => $data]]), 'entry_id');
        self::publish($cs);
        $base = Data::str(self::$site->ok('content_get', ['entry_id' => $id]), 'revision');
        $read = static fn (string $cs = ''): array => Data::map(self::$site->ok('content_get', ['entry_id' => $id] + ($cs === '' ? [] : ['changeset_id' => $cs])), 'seo');

        $cs = self::open();
        $call = ['changeset_id' => $cs, 'entry_id' => $id, 'base_revision' => $base, 'structured_data_edits' => [['path' => 'offers.0.price', 'value' => '59.00']]];
        self::assertLessThan(200, strlen(Json::encode($call)));
        self::error('content_update', array_diff_key($call, ['base_revision' => 1]), 'base_revision_needed');
        self::$site->ok('content_update', $call);
        $want = $data;
        $want[0]['offers'][0]['price'] = '59.00';
        self::assertEquals(['description' => 'O curso.', 'structured_data' => $want], $read($cs), 'só esse valor muda');
        self::assertEquals($data, $read()['structured_data']);

        // Tirar, acrescentar e pôr uma propriedade nova, em ordem.
        self::$site->ok('content_update', ['structured_data_edits' => [['path' => 'offers.1', 'value' => null], ['path' => 'offers.1', 'value' => $offer('79.00')], ['path' => '0.brand', 'value' => ['@type' => 'Brand', 'name' => 'Casa']], ['path' => '1', 'value' => ['@type' => 'Course', 'name' => 'Aula']]]] + $call);
        $want[0]['offers'][1]['price'] = '79.00';
        $want[0]['brand'] = ['@type' => 'Brand', 'name' => 'Casa'];
        $want[] = ['@type' => 'Course', 'name' => 'Aula'];
        self::assertEquals($want, $read($cs)['structured_data']);

        $try = static fn (string $path, mixed $value = '1'): string => self::error('content_update', ['structured_data_edits' => [['path' => $path, 'value' => $value]]] + $call, 'invalid_content');
        self::assertStringContainsString('0 for Product, 1 for Course', $try('offers.0.price'), 'com dois itens, é preciso dizer qual');
        self::assertStringContainsString('the numbers 0 to 1', $try('0.offers.5.price'));
        self::assertStringContainsString('@type, price, priceCurrency', $try('0.offers.0.prise', null));
        self::assertStringContainsString('is one value', $try('0.name.x'));
        self::assertStringContainsString('without HTML', $try('0.name', '<b>x</b>'), 'as regras de sempre valem para o resultado');
        self::assertStringContainsString('@type', $try('0.@type', 'Nada'));
        self::assertStringContainsString('not both', self::error('content_update', $call + ['seo' => ['structured_data' => []]], 'invalid_content'));
        self::assertEquals($want, $read($cs)['structured_data'], 'nada disso foi gravado');
        self::publish($cs);
        self::assertStringContainsString('"price":"59.00"', (new Browser(self::$site->again()))->get('/curso')->body());

        // Outra pessoa publicou depois da leitura: o caminho pode apontar para outra coisa.
        $cs = self::open();
        self::error('content_update', ['changeset_id' => $cs] + $call, 'revision_conflict');
        // Sem dados próprios, não há o que mudar por caminho.
        $new = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Vazia']), 'entry_id');
        $rev = Data::str(self::$site->ok('content_get', ['entry_id' => $new, 'changeset_id' => $cs]), 'revision');
        self::assertStringContainsString('no structured data of its own', self::error('content_update', ['changeset_id' => $cs, 'entry_id' => $new, 'base_revision' => $rev, 'structured_data_edits' => [['path' => 'offers.0.price', 'value' => 1]]], 'invalid_content'));
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }
}
