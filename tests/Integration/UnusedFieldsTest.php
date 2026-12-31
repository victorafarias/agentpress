<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Theme\ComponentCheck;
use AgentPress\Theme\Components;
use PHPUnit\Framework\Attributes\DataProvider;

/** Um campo que ninguém lê é preenchido por uma pessoa e não muda nada: quem fez o componente precisa saber. */
final class UnusedFieldsTest extends IntegrationTestCase
{
    private const TEXT = ['type' => 'string', 'title' => 'Texto'];

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $example
     *
     * @return array<string, mixed>
     */
    private static function save(string $template, array $fields, array $example): array
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Componente', 'reason' => 'Teste.']), 'changeset_id');
        $r = self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/oferta', 'label' => 'Oferta', 'description' => 'Teste.', 'schema' => ['type' => 'object', 'properties' => $fields], 'template' => $template, 'example' => $example]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        return $r;
    }

    /** @return list<mixed> */
    private static function diagnosed(): array
    {
        $d = self::$site->ok('site_diagnose');
        foreach (Data::maps($d, 'content') as $c) {
            if ($c['problem'] === 'component_fields_without_effect') {
                return array_values(Data::maps($c, 'items'));
            }
        }

        return [];
    }

    /** O teste de aceite pedido. */
    public function testAFieldThatTheTemplateNeverReadsIsNamed(): void
    {
        $fields = ['title' => self::TEXT, 'countdown' => ['type' => 'string', 'title' => 'Prazo']];
        $example = ['title' => 'Só hoje', 'countdown' => '2 horas'];
        $r = self::save('<h2>{{ props.title }}</h2>', $fields, $example);
        $w = Data::strings($r, 'warnings');
        self::assertCount(1, $w, Json::encode($r));
        self::assertStringContainsString('never reads them: countdown.', $w[0]);
        self::assertStringContainsString('{{ props.countdown }}', $w[0]);
        self::assertSame($w, self::$site->ok('component_get', ['component' => 'site/oferta'])['warnings']);
        self::assertSame([['component' => 'site/oferta', 'fields' => ['countdown']]], self::diagnosed());

        // Só um aviso: o componente foi gravado e aparece no catálogo.
        self::assertStringContainsString('site/oferta', Json::encode(self::$site->ok('component_list')));

        self::assertArrayNotHasKey('warnings', self::save('<h2>{{ props.title }}</h2><p>{{ props.countdown }}</p>', $fields, $example));
        self::assertArrayNotHasKey('warnings', self::$site->ok('component_get', ['component' => 'site/oferta']));
        self::assertSame([], self::diagnosed());
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function templates(): iterable
    {
        yield 'nada' => ['<p>fixo</p>', ['title', 'items', 'button']];
        yield 'nome entre colchetes' => ["{{ props['title'] }}{{ props.items|length }}{{ props.button.label }}{{ props.button.href }}", []];
        yield 'só dentro de um if' => ['{% if props.title %}a{% endif %}{% for i in props.items %}{{ i.name }}{% endfor %}{{ link(props.button.href) }}{{ props.button.label }}', ['items.price']];
        yield 'item com outro nome' => ['{% set all = props.items %}{% for i in all|slice(0, 3) %}{% set one = i %}{{ one.name }}{{ one.price }}{% endfor %}{{ props.title }}{{ props.button|join }}', []];
        yield 'primeiro item' => ['{{ (props.items|first).name }}{{ props.items[0].price }}{{ props.title }}', ['button']];
        yield 'campos por inteiro' => ['{% for k, v in props %}{{ k }}{{ v|join }}{% endfor %}', []];
        yield 'nome calculado' => ['{% set k = "ti" ~ "tle" %}{{ props[k] }}', []];
        yield 'cópia de todos' => ['{% set p = props %}{{ p.title }}', ['items', 'button']];
        yield 'dentro de valor padrão' => ['{{ props.title|default(props.button.label) }}', ['items', 'button.href']];
        yield 'usado antes de receber' => ['{% set last = null %}{% for i in props.items %}{% if last %}{{ last.price }}{% endif %}{{ i.name }}{% set last = i %}{% endfor %}{{ props.title }}{{ props.button|join }}', []];
        yield 'repetição calculada' => ['{% for i in props.items|merge([]) %}{{ i.name }}{% endfor %}{{ props.title }}{{ props.button|join }}', []];
        yield 'função de seta' => ['{{ props.items|sort((a, b) => a.price <=> b.price)|column("name")|join }}{{ props.title }}{{ props.button|join }}', []];
        yield 'nome igual em outro lugar' => ['{{ entry.title }}{{ site.items }}', ['title', 'items', 'button']];
        yield 'escolha' => ['{{ (props.title ? props.button : props.items[0]).name }}', []];
    }

    /** @param list<string> $unused */
    #[DataProvider('templates')]
    public function testWhatCountsAsRead(string $template, array $unused): void
    {
        $schema = ['type' => 'object', 'properties' => [
            'title' => self::TEXT,
            'items' => ['type' => 'array', 'title' => 'Itens', 'items' => ['type' => 'object', 'properties' => ['name' => self::TEXT, 'price' => self::TEXT]]],
            'button' => ['type' => 'object', 'title' => 'Botão', 'properties' => ['label' => self::TEXT, 'href' => self::TEXT]],
        ]];
        self::assertSame($unused, self::$site->get(ComponentCheck::class)->unused($template, $schema));
    }

    /** Os componentes que já vêm no sistema e nos plugins de exemplo não podem dar aviso. */
    public function testTheComponentsWeShipHaveNoFieldWithoutEffect(): void
    {
        $check = self::$site->get(ComponentCheck::class);
        foreach (self::$site->get(Components::class)->all() as $h => $c) {
            // core/html não usa template: o Renderer mostra o campo html direto.
            if ($h !== 'core/html' && Data::str($c, 'source') === 'core') {
                self::assertSame([], $check->unused(Data::str($c, 'template'), Data::map($c, 'schema')), $h);
            }
        }
    }

    /** @return iterable<string, array{string, bool}> */
    public static function code(): iterable
    {
        yield 'sem função de dados' => ['', true];
        yield 'função que não recebe os campos' => ['$r->component("vagas", static fn (Site $site): array => []);', true];
        yield 'função que lê o campo' => ['$r->component("vagas", static fn (Site $site, array $props): array => ["n" => $props["room"]]);', false];
        yield 'função que lê outro campo' => ['$r->component("vagas", static fn (Site $site, array $props): array => ["n" => $props["title"]]);', true];
        yield 'função que passa os campos adiante' => ['$r->component("vagas", static fn (array $props): array => busca($props));', false];
        yield 'função que não dá para ler' => ['$r->component("vagas", $outra);', false];
        yield 'nome calculado' => ['foreach ($nomes as $n) { $r->component($n, $f); }', false];
    }

    /** Em um plugin, quem lê o campo pode ser a função de dados do componente. */
    #[DataProvider('code')]
    public function testThePluginCodeCanBeTheOneThatReadsAField(string $register, bool $warns): void
    {
        $slug = 'pousada' . substr(md5($register), 0, 5);
        $files = [
            ['path' => 'plugin.json', 'text' => Json::encode(['name' => 'Pousada', 'version' => '1.0.0', 'api' => '1.0', 'description' => 'Teste.'])],
            ['path' => 'plugin.php', 'text' => "<?php\n\nnamespace Plugin\\" . ucfirst($slug) . ";\n\nuse AgentPress\\Plugin\\Plugin;\nuse AgentPress\\Plugin\\Registry;\nuse AgentPress\\Plugin\\Site;\n\nreturn new class implements Plugin {\n    public function register(Registry \$r): void\n    {\n        $register\n    }\n};\n"],
            ['path' => 'components/vagas/component.json', 'text' => Json::encode(['label' => 'Vagas', 'description' => 'Teste.', 'schema' => ['type' => 'object', 'properties' => ['title' => self::TEXT, 'room' => self::TEXT]], 'example' => ['title' => 'Vagas']])],
            ['path' => 'components/vagas/template.twig', 'text' => '<h2>{{ props.title }}</h2><p>{{ data.n }}</p>'],
        ];
        $w = Data::map(self::$site->ok('plugin_write', ['plugin' => $slug, 'files' => $files]), 'check');
        self::assertTrue($w['ok'], Json::encode($w));
        $codes = array_column(Data::maps($w, 'warnings'), 'code');
        self::assertSame($warns, in_array('component_unused_fields', $codes, true), Json::encode($w));
        if ($warns) {
            self::assertStringContainsString('room', Json::encode($w));
        }
    }

    public function testActivatingAPluginAlsoWarns(): void
    {
        $files = [];
        $root = dirname(__DIR__) . '/plugins/recados';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f instanceof \SplFileInfo) {
                $files[] = ['path' => substr($f->getPathname(), strlen($root) + 1), 'text' => (string) file_get_contents($f->getPathname())];
            }
        }
        self::$site->ok('plugin_write', ['plugin' => 'recados', 'files' => $files]);
        self::assertArrayNotHasKey('warnings', self::$site->ok('plugin_activate', ['plugin' => 'recados']));
        self::assertArrayNotHasKey('warnings', self::$site->ok('component_get', ['component' => 'recados/mural']));

        $c = Json::map((string) file_get_contents($root . '/components/mural/component.json'));
        $c['schema'] = ['type' => 'object', 'properties' => ['title' => self::TEXT, 'color' => self::TEXT]];
        self::$site->ok('plugin_write', ['plugin' => 'recados', 'files' => [['path' => 'components/mural/component.json', 'text' => Json::encode($c)]]]);
        $r = self::$site->ok('plugin_activate', ['plugin' => 'recados']);
        self::assertSame(['component_unused_fields'], array_column(Data::maps($r, 'warnings'), 'code'), Json::encode($r));
        self::assertStringContainsString('color', Json::encode($r['warnings']));
        self::assertStringContainsString('color', Json::encode(self::$site->ok('component_get', ['component' => 'recados/mural'])['warnings'] ?? null));
        self::assertSame([['component' => 'recados/mural', 'fields' => ['color']]], self::diagnosed());
        self::$site->ok('plugin_deactivate', ['plugin' => 'recados']);
        self::assertSame([], self::diagnosed());
    }
}
